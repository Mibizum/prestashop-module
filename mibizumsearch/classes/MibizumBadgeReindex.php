<?php
/**
 * Triggers a catalog reindex after a badge change so the new badges propagate to
 * the documents. Enqueues every product (the webcron drains it); no-op when the
 * shop is not connected, so the queue does not fill up for nothing.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class MibizumBadgeReindex
{
    /**
     * @return void
     */
    public static function enqueue()
    {
        try {
            require_once dirname(__FILE__) . '/../src/autoload.php';
            $settings = new \Mibizum\PrestaShop\Config\Settings();
            if (!$settings->isEnabledAnywhere()) {
                return;
            }
            $worker = new \Mibizum\PrestaShop\Indexer\Worker($settings);
            $worker->enqueueAllProducts();
        } catch (\Exception $e) {
            // A reindex trigger failure must not block saving a badge.
        }
    }
}
