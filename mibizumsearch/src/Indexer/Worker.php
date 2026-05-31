<?php
/**
 * Queue worker.
 *
 * Drains claimed queue entries to every connected destination (shop+language data
 * source). For each destination the product is mapped in that shop context and
 * pushed in chunks. A product that is no longer indexable (mapper returns null) is
 * removed from that destination, so deactivated products leave the index instead
 * of going stale.
 *
 * A queue entry is completed only when every destination accepted it; otherwise it
 * is released for retry (with the error stored), and dead lettered after the
 * attempt limit. Nothing here ever throws to the caller: failures are recorded in
 * the queue.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Indexer;

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Scope\Scope_Resolver;
use Mibizum\PrestaShop\Http\Index_Client;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Worker
{
    /** Documents per POST (backend caps a request at 500). */
    const PUSH_CHUNK = 50;

    /** @var Settings */
    private $settings;
    /** @var Queue */
    private $queue;
    /** @var Product_Mapper */
    private $mapper;
    /** @var Scope_Resolver */
    private $resolver;
    /** @var object|null */
    private $logger;
    /** @var array|null */
    private $prevShopContext;
    /** @var int Throwaway cart id created to give pricing a usable context. */
    private $tempCartId = 0;

    /**
     * @param Settings $settings
     * @param object|null $logger
     */
    public function __construct(Settings $settings, $logger = null)
    {
        $this->settings = $settings;
        $this->logger = $logger;
        $this->queue = new Queue();
        $this->mapper = new Product_Mapper($settings);
        $this->resolver = new Scope_Resolver($settings);
    }

    /**
     * Drain up to $batchSize entries.
     *
     * @param int $batchSize
     * @return array Stats.
     */
    public function drain($batchSize)
    {
        $destinations = $this->resolver->connectedDestinations();
        if (empty($destinations)) {
            return array('claimed' => 0, 'pushed' => 0, 'deleted' => 0, 'failed' => 0, 'note' => 'no destinations');
        }

        $token = $this->workerToken();
        $entries = $this->queue->claimBatch($batchSize, $token);
        if (empty($entries)) {
            return array('claimed' => 0, 'pushed' => 0, 'deleted' => 0, 'failed' => 0);
        }

        $this->ensurePricingContext();

        $upserts = array();
        $deletes = array();
        foreach ($entries as $entry) {
            $qid = (int) $entry['id_queue'];
            $pid = (int) $entry['id_product'];
            if ($entry['operation'] === Queue::OP_DELETE) {
                $deletes[$pid] = $qid;
            } else {
                $upserts[$pid] = $qid;
            }
        }

        $maxAttempts = $this->settings->getMaxAttempts();
        $timeout = $this->settings->getTimeoutSeconds();
        $entryFailed = array();
        $lastError = '';
        $pushed = 0;
        $deleted = 0;

        foreach ($destinations as $dest) {
            $client = new Index_Client($dest['apiUrl'], $dest['apiKey'], $timeout, $this->logger);
            $slug = $dest['slug'];

            // Map upserts in this destination's shop context.
            $docsByQid = array();
            $skipDelete = array();
            if (!empty($upserts)) {
                $this->enterShopContext($dest['idShop']);
                foreach ($upserts as $pid => $qid) {
                    $doc = $this->mapper->map($pid, $dest['idShop'], $dest['idLang']);
                    if ($doc !== null) {
                        $docsByQid[$qid] = $doc;
                    } else {
                        $skipDelete[$qid] = (string) $pid;
                    }
                }
                $this->restoreShopContext();
            }

            // Push the upsert documents in chunks.
            $chunk = array();
            $chunkQids = array();
            foreach ($docsByQid as $qid => $doc) {
                $chunk[] = $doc;
                $chunkQids[] = $qid;
                if (count($chunk) >= self::PUSH_CHUNK) {
                    $pushed += $this->pushChunk($client, $chunk, $slug, $chunkQids, $entryFailed, $lastError);
                    $chunk = array();
                    $chunkQids = array();
                }
            }
            if (!empty($chunk)) {
                $pushed += $this->pushChunk($client, $chunk, $slug, $chunkQids, $entryFailed, $lastError);
            }

            // Remove products that are no longer indexable.
            if (!empty($skipDelete)) {
                $deleted += $this->deleteSet($client, array_values($skipDelete), $slug, array_keys($skipDelete), $entryFailed, $lastError);
            }

            // Explicit deletes.
            if (!empty($deletes)) {
                $ids = array_map('strval', array_keys($deletes));
                $deleted += $this->deleteSet($client, $ids, $slug, array_values($deletes), $entryFailed, $lastError);
            }
        }

        $okIds = array();
        $failIds = array();
        foreach ($entries as $entry) {
            $qid = (int) $entry['id_queue'];
            if (isset($entryFailed[$qid])) {
                $failIds[] = $qid;
            } else {
                $okIds[] = $qid;
            }
        }

        if (!empty($okIds)) {
            $this->queue->complete($okIds);
        }
        if (!empty($failIds)) {
            $this->queue->fail($failIds, $lastError !== '' ? $lastError : 'push failed', $maxAttempts);
        }

        $this->cleanupPricingContext();

        return array(
            'claimed' => count($entries),
            'pushed' => $pushed,
            'deleted' => $deleted,
            'failed' => count($failIds),
        );
    }

    /**
     * Give the request a usable pricing context. Product::getPriceStatic needs a
     * loaded cart (or an admin employee) to resolve prices; a webcron or CLI run
     * has neither, so we create a throwaway cart for the drain.
     *
     * @return void
     */
    private function ensurePricingContext()
    {
        if (!class_exists('Context')) {
            return;
        }
        $ctx = \Context::getContext();
        if (!is_object($ctx)) {
            return;
        }
        if (!isset($ctx->currency) || !\Validate::isLoadedObject($ctx->currency)) {
            $ctx->currency = new \Currency((int) \Configuration::get('PS_CURRENCY_DEFAULT'));
        }
        if (!isset($ctx->customer) || !is_object($ctx->customer)) {
            $ctx->customer = new \Customer();
        }
        if (!\Validate::isLoadedObject($ctx->cart)) {
            try {
                $cart = new \Cart();
                $cart->id_lang = (int) \Configuration::get('PS_LANG_DEFAULT');
                $cart->id_currency = (int) \Configuration::get('PS_CURRENCY_DEFAULT');
                $cart->id_shop = is_object($ctx->shop) ? (int) $ctx->shop->id : (int) \Configuration::get('PS_SHOP_DEFAULT');
                $cart->add();
                $ctx->cart = $cart;
                $this->tempCartId = (int) $cart->id;
            } catch (\Exception $e) {
                // Best effort: the mapper falls back to a 0 price if needed.
            }
        }
    }

    /**
     * Remove the throwaway cart created by ensurePricingContext.
     *
     * @return void
     */
    private function cleanupPricingContext()
    {
        if ($this->tempCartId > 0) {
            try {
                $cart = new \Cart($this->tempCartId);
                if (\Validate::isLoadedObject($cart)) {
                    $cart->delete();
                }
            } catch (\Exception $e) {
                // ignore
            }
            $this->tempCartId = 0;
        }
    }

    /**
     * Enqueue every active product for a full reindex. Drained by the webcron.
     *
     * @return int Number enqueued.
     */
    public function enqueueAllProducts()
    {
        $count = 0;
        $rows = \Db::getInstance()->executeS('SELECT id_product FROM `' . _DB_PREFIX_ . 'product` WHERE active = 1');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $this->queue->enqueueUpsert((int) $row['id_product'], 'full_reindex');
                $count++;
            }
        }
        return $count;
    }

    /**
     * @return int Documents accepted by this chunk.
     */
    private function pushChunk($client, array $docs, $slug, array $qids, array &$entryFailed, &$lastError)
    {
        try {
            $res = $client->indexDocuments($docs, $slug);
            return isset($res['accepted']) ? (int) $res['accepted'] : count($docs);
        } catch (\Exception $e) {
            $lastError = $e->getMessage();
            foreach ($qids as $qid) {
                $entryFailed[$qid] = true;
            }
            return 0;
        }
    }

    /**
     * @return int Documents deleted.
     */
    private function deleteSet($client, array $ids, $slug, array $qids, array &$entryFailed, &$lastError)
    {
        try {
            return (int) $client->deleteDocuments($ids, $slug);
        } catch (\Exception $e) {
            $lastError = $e->getMessage();
            foreach ($qids as $qid) {
                $entryFailed[$qid] = true;
            }
            return 0;
        }
    }

    /**
     * @param int $idShop
     * @return void
     */
    private function enterShopContext($idShop)
    {
        if (class_exists('Shop')) {
            $this->prevShopContext = array(\Shop::getContext(), \Shop::getContextShopID());
            \Shop::setContext(\Shop::CONTEXT_SHOP, (int) $idShop);
        }
    }

    /**
     * @return void
     */
    private function restoreShopContext()
    {
        if (class_exists('Shop') && is_array($this->prevShopContext)) {
            $context = $this->prevShopContext;
            if ($context[0] == \Shop::CONTEXT_SHOP && $context[1]) {
                \Shop::setContext(\Shop::CONTEXT_SHOP, (int) $context[1]);
            } else {
                \Shop::setContext($context[0]);
            }
            $this->prevShopContext = null;
        }
    }

    /**
     * @return string
     */
    private function workerToken()
    {
        $host = function_exists('gethostname') ? (string) gethostname() : 'host';
        return substr(md5(getmypid() . '|' . $host . '|' . microtime(true)), 0, 32);
    }
}
