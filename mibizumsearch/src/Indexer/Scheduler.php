<?php
/**
 * Scheduler.
 *
 * Orchestrates the background work triggered by the webcron endpoint: draining
 * the queue, and a full reindex (enqueue every product, then drain). Gated: it
 * does nothing when there is no connected destination.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Indexer;

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Scope\Scope_Resolver;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Scheduler
{
    /** Safety bound on drain cycles per webcron hit. */
    const MAX_CYCLES = 20;

    /** @var Settings */
    private $settings;
    /** @var object|null */
    private $logger;

    /**
     * @param Settings $settings
     * @param object|null $logger
     */
    public function __construct(Settings $settings, $logger = null)
    {
        $this->settings = $settings;
        $this->logger = $logger;
    }

    /**
     * Drain the queue in bounded cycles until it is empty or the bound is hit.
     *
     * @return array Totals.
     */
    public function drainQueue()
    {
        if (!$this->hasDestinations()) {
            return array('note' => 'disabled', 'claimed' => 0, 'pushed' => 0, 'deleted' => 0, 'failed' => 0);
        }

        $worker = new Worker($this->settings, $this->logger);
        $batch = $this->settings->getBatchSize();
        $totals = array('claimed' => 0, 'pushed' => 0, 'deleted' => 0, 'failed' => 0, 'cycles' => 0);

        for ($i = 0; $i < self::MAX_CYCLES; $i++) {
            $stats = $worker->drain($batch);
            $totals['cycles']++;
            $totals['claimed'] += (int) $stats['claimed'];
            $totals['pushed'] += (int) $stats['pushed'];
            $totals['deleted'] += (int) $stats['deleted'];
            $totals['failed'] += (int) $stats['failed'];
            if ((int) $stats['claimed'] === 0) {
                break;
            }
        }

        return $totals;
    }

    /**
     * Enqueue every active product, then drain.
     *
     * @return array Totals (with enqueued count).
     */
    public function fullReindex()
    {
        if (!$this->hasDestinations()) {
            return array('note' => 'disabled', 'enqueued' => 0);
        }

        $worker = new Worker($this->settings, $this->logger);
        $enqueued = $worker->enqueueAllProducts();
        $totals = $this->drainQueue();
        $totals['enqueued'] = $enqueued;
        return $totals;
    }

    /**
     * @return bool
     */
    private function hasDestinations()
    {
        $resolver = new Scope_Resolver($this->settings);
        return $resolver->hasAnyDestination();
    }
}
