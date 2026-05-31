<?php
/**
 * Webcron drain endpoint.
 *
 * Token protected front controller that drains the index queue in the background,
 * so the web request that changed a product is never blocked. Wire it to the
 * official PrestaShop "Cron tasks" module or any system webcron.
 *
 *   index.php?fc=module&module=mibizumsearch&controller=cron&token=YOUR_TOKEN
 *   add &full=1 to enqueue a full reindex first.
 *
 * The token is the secret generated on install (shown in the reindex panel).
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../../src/autoload.php';

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Indexer\Scheduler;
use Mibizum\PrestaShop\Support\Logger;

class MibizumsearchCronModuleFrontController extends ModuleFrontController
{
    /** No customer authentication for this endpoint. */
    public $auth = false;

    /**
     * Run the drain and return a small JSON payload. Never renders the theme.
     *
     * @return void
     */
    public function initContent()
    {
        $this->ajax = true;

        $settings = new Settings();
        $expected = $settings->getCronToken();
        $token = (string) Tools::getValue('token');

        if ($expected === '' || !hash_equals($expected, $token)) {
            header('HTTP/1.1 403 Forbidden');
            $this->respond(array('ok' => false, 'error' => 'invalid token'));
            return;
        }

        $logger = new Logger();
        $scheduler = new Scheduler($settings, $logger);
        $full = (int) Tools::getValue('full') === 1;

        try {
            $result = $full ? $scheduler->fullReindex() : $scheduler->drainQueue();
            $this->respond(array('ok' => true, 'result' => $result));
        } catch (\Exception $e) {
            header('HTTP/1.1 500 Internal Server Error');
            $logger->error('webcron drain failed: ' . $e->getMessage());
            $this->respond(array('ok' => false, 'error' => 'drain failed'));
        }
    }

    /**
     * @param array $payload
     * @return void
     */
    private function respond(array $payload)
    {
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }
}
