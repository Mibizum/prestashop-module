<?php
/**
 * Index queue.
 *
 * Captures product changes (upsert and delete) without blocking the web request,
 * and hands them to the worker in locked batches. Mirrors the Magento queue:
 * dedup per (product, operation), optimistic locking with expiry recycling, and
 * retry with a dead letter after too many attempts.
 *
 * A product cannot be both an upsert and a delete at once: enqueuing one removes
 * the opposite pending row.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Indexer;

use Mibizum\PrestaShop\Install\Schema;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Queue
{
    const OP_UPSERT = 'upsert';
    const OP_DELETE = 'delete';

    /** Seconds after which a held lock is considered stale and recycled. */
    const LOCK_TTL = 300;

    /**
     * @return string
     */
    private function table()
    {
        return Schema::queueTable();
    }

    /**
     * Enqueue (or refresh) an upsert for a product. Clears any pending delete.
     *
     * @param int    $idProduct
     * @param string $reason
     * @return void
     */
    public function enqueueUpsert($idProduct, $reason)
    {
        $idProduct = (int) $idProduct;
        if ($idProduct <= 0) {
            return;
        }
        $db = \Db::getInstance();
        $table = $this->table();
        $reason = pSQL($reason);

        $db->execute('DELETE FROM `' . $table . '` WHERE id_product = ' . $idProduct . ' AND operation = "' . self::OP_DELETE . '"');
        $db->execute(
            'INSERT INTO `' . $table . '` (operation, id_product, reason, attempts, date_add) '
            . 'VALUES ("' . self::OP_UPSERT . '", ' . $idProduct . ', "' . $reason . '", 0, NOW()) '
            . 'ON DUPLICATE KEY UPDATE reason = VALUES(reason), date_add = NOW(), attempts = 0, '
            . 'locked_at = NULL, locked_by = NULL, last_error = NULL'
        );
    }

    /**
     * Enqueue (or refresh) a delete for a product. Clears any pending upsert.
     *
     * @param int    $idProduct
     * @param string $reason
     * @return void
     */
    public function enqueueDelete($idProduct, $reason)
    {
        $idProduct = (int) $idProduct;
        if ($idProduct <= 0) {
            return;
        }
        $db = \Db::getInstance();
        $table = $this->table();
        $reason = pSQL($reason);

        $db->execute('DELETE FROM `' . $table . '` WHERE id_product = ' . $idProduct . ' AND operation = "' . self::OP_UPSERT . '"');
        $db->execute(
            'INSERT INTO `' . $table . '` (operation, id_product, reason, attempts, date_add) '
            . 'VALUES ("' . self::OP_DELETE . '", ' . $idProduct . ', "' . $reason . '", 0, NOW()) '
            . 'ON DUPLICATE KEY UPDATE reason = VALUES(reason), date_add = NOW(), attempts = 0, '
            . 'locked_at = NULL, locked_by = NULL, last_error = NULL'
        );
    }

    /**
     * Claim up to $size unlocked entries, locking them for this worker. Recycles
     * locks older than LOCK_TTL first. Increments attempts as part of the claim.
     *
     * @param int    $size
     * @param string $token Unique worker token.
     * @return array Array of associative rows.
     */
    public function claimBatch($size, $token)
    {
        $db = \Db::getInstance();
        $table = $this->table();
        $size = max(1, (int) $size);
        $token = pSQL($token);

        // Recycle stale locks.
        $db->execute(
            'UPDATE `' . $table . '` SET locked_at = NULL, locked_by = NULL '
            . 'WHERE locked_at IS NOT NULL AND locked_at < (NOW() - INTERVAL ' . self::LOCK_TTL . ' SECOND)'
        );

        $rows = $db->executeS('SELECT id_queue FROM `' . $table . '` WHERE locked_at IS NULL ORDER BY date_add ASC LIMIT ' . $size);
        if (empty($rows)) {
            return array();
        }
        $ids = array();
        foreach ($rows as $row) {
            $ids[] = (int) $row['id_queue'];
        }
        $idList = implode(',', $ids);

        $db->execute(
            'UPDATE `' . $table . '` SET locked_at = NOW(), locked_by = "' . $token . '", attempts = attempts + 1 '
            . 'WHERE id_queue IN (' . $idList . ') AND locked_at IS NULL'
        );

        $claimed = $db->executeS('SELECT * FROM `' . $table . '` WHERE id_queue IN (' . $idList . ') AND locked_by = "' . $token . '"');
        return empty($claimed) ? array() : $claimed;
    }

    /**
     * Remove entries that were processed successfully.
     *
     * @param array $queueIds
     * @return void
     */
    public function complete(array $queueIds)
    {
        $ids = $this->intList($queueIds);
        if ($ids === '') {
            return;
        }
        \Db::getInstance()->execute('DELETE FROM `' . $this->table() . '` WHERE id_queue IN (' . $ids . ')');
    }

    /**
     * Mark entries as failed. Entries past the attempt limit are dead lettered
     * (removed). The survivors are left LOCKED on purpose: the lock acts as a
     * backoff, so a failing entry is not re-claimed again in the same drain run,
     * and the lock recycler (LOCK_TTL) makes it eligible again on a later webcron
     * run. This prevents a transient backend outage from burning every attempt at
     * once and dead lettering products immediately.
     *
     * @param array  $queueIds
     * @param string $error
     * @param int    $maxAttempts
     * @return void
     */
    public function fail(array $queueIds, $error, $maxAttempts)
    {
        $ids = $this->intList($queueIds);
        if ($ids === '') {
            return;
        }
        $db = \Db::getInstance();
        $table = $this->table();
        $maxAttempts = max(1, (int) $maxAttempts);
        $error = pSQL(substr((string) $error, 0, 1000));

        // Dead letter: drop entries that exhausted their attempts.
        $db->execute('DELETE FROM `' . $table . '` WHERE id_queue IN (' . $ids . ') AND attempts >= ' . $maxAttempts);
        // Record the error on the survivors but keep them locked (backoff).
        $db->execute('UPDATE `' . $table . '` SET last_error = "' . $error . '" WHERE id_queue IN (' . $ids . ')');
    }

    /**
     * Number of entries waiting in the queue.
     *
     * @return int
     */
    public function countPending()
    {
        $count = \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . $this->table() . '`');
        return (int) $count;
    }

    /**
     * Sanitize a list of ids into a comma separated string of positive ints.
     *
     * @param array $ids
     * @return string
     */
    private function intList(array $ids)
    {
        $clean = array();
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $clean[] = $id;
            }
        }
        return implode(',', $clean);
    }
}
