<?php
/**
 * First run install wizard.
 *
 * Native shell (this controller + its template) plus a hosted iframe at
 * app.mibizum.io/onboarding/prestashop for account creation and key provisioning.
 * The iframe hands the issued keys back to the parent with window.postMessage; the
 * parent posts them here (ajaxProcessSaveKeys), where they are stored ENCRYPTED
 * and the connection is enabled. The indexing step is native (enqueue + poll).
 *
 * The widget is NOT part of the wizard (the widget snippet is a manual
 * configuration step). The wizard never blocks: if the SaaS is unreachable it
 * offers a "Configure manually" link.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../../src/autoload.php';

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Indexer\Queue;
use Mibizum\PrestaShop\Indexer\Worker;
use Mibizum\PrestaShop\Indexer\Scheduler;
use Mibizum\PrestaShop\Http\Search_Client;

class AdminMibizumWizardController extends ModuleAdminController
{
    const ONBOARDING_URL = 'https://app.mibizum.io/onboarding/prestashop';
    const ONBOARDING_ORIGIN = 'https://app.mibizum.io';

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->context = Context::getContext();
        parent::__construct();
    }

    /**
     * @return Settings
     */
    private function settings()
    {
        return new Settings();
    }

    public function initContent()
    {
        parent::initContent();

        $settings = $this->settings();
        $idShop = (int) $this->context->shop->id;
        $iso = $this->context->language->iso_code;
        $domain = Tools::getShopDomainSsl(false);
        $adminOrigin = Tools::getShopDomainSsl(true);

        $iframeUrl = self::ONBOARDING_URL . '?' . http_build_query(array(
            'origin' => $adminOrigin,
            'domain' => $domain,
            'lang' => $iso,
        ));

        $this->context->smarty->assign(array(
            'mibizum_iframe_url' => $iframeUrl,
            'mibizum_origin' => self::ONBOARDING_ORIGIN,
            'mibizum_ajax_url' => $this->context->link->getAdminLink('AdminMibizumWizard'),
            'mibizum_config_url' => $this->context->link->getAdminLink('AdminModules') . '&configure=' . $this->module->name,
            'mibizum_state' => $settings->getWizardState(),
            'mibizum_domain' => $domain,
            'mibizum_connected' => $settings->isEnabled($idShop) ? 1 : 0,
        ));

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'mibizumsearch/views/templates/admin/wizard.tpl'
        );
        $this->context->smarty->assign('content', $this->content);
    }

    /**
     * Write back the keys issued by the SaaS: store them encrypted, enable the
     * connection, and move to the indexing step. Never logs key values.
     *
     * @return void
     */
    public function ajaxProcessSaveKeys()
    {
        $settings = $this->settings();
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;

        $indexer = trim((string) Tools::getValue('indexer_key'));
        $search = trim((string) Tools::getValue('search_key'));
        $slug = trim((string) Tools::getValue('data_source_slug'));

        if ($indexer === '' && $search === '') {
            $this->respond(false, $this->l('No keys received from Mibizum.'));
            return;
        }

        try {
            if ($indexer !== '') {
                $settings->setIndexerKey($indexer, $idShop);
            }
            if ($search !== '') {
                $settings->setSearchKey($search, $idShop);
            }
            if ($slug !== '') {
                $settings->set(Settings::DATA_SOURCE_SLUG, $slug, $idShop, $idLang);
            }
            $settings->set(Settings::ENABLED, 1, $idShop);
            $settings->setWizardState('indexing');
            $this->respond(true, $this->l('Connection saved.'), array('state' => 'indexing'));
        } catch (Exception $e) {
            $this->respond(false, $this->l('Could not save the connection.'));
        }
    }

    /**
     * Start the first full reindex (native).
     *
     * @return void
     */
    public function ajaxProcessStartIndex()
    {
        try {
            $settings = $this->settings();
            $enqueued = (new Worker($settings))->enqueueAllProducts();
            (new Scheduler($settings))->drainQueue();
            $this->respond(true, '', array('enqueued' => (int) $enqueued));
        } catch (Exception $e) {
            $this->respond(false, $this->l('Indexing could not start.'));
        }
    }

    /**
     * Index/queue counters for the progress bar.
     *
     * @return void
     */
    public function ajaxProcessStats()
    {
        $settings = $this->settings();
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;

        $pending = (int) (new Queue())->countPending();
        $indexed = null;
        try {
            if ($settings->isSearchEnabled($idShop)) {
                $host = Tools::getShopDomain(false, true);
                $client = new Search_Client(
                    $settings->getApiUrl($idShop),
                    $settings->getSearchKey($idShop),
                    $settings->getTimeoutSeconds(),
                    $host ? 'https://' . $host : null
                );
                $res = $client->search('*', 1, 0, $settings->getDataSourceSlug($idShop, $idLang));
                $indexed = isset($res['totalHits']) ? (int) $res['totalHits'] : null;
            }
        } catch (Exception $e) {
            $indexed = null;
        }
        $this->respond(true, '', array('indexed' => $indexed, 'pending' => $pending));
    }

    /**
     * Persist a wizard state (whitelisted).
     *
     * @return void
     */
    public function ajaxProcessSetState()
    {
        $allowed = array('pending', 'intro', 'account', 'indexing', 'done', 'dismissed');
        $state = (string) Tools::getValue('state');
        if (!in_array($state, $allowed, true)) {
            $this->respond(false, 'invalid state');
            return;
        }
        $this->settings()->setWizardState($state);
        $this->respond(true, '', array('state' => $state));
    }

    /**
     * @param bool   $success
     * @param string $message
     * @param array  $extra
     * @return void
     */
    private function respond($success, $message = '', array $extra = array())
    {
        header('Content-Type: application/json; charset=UTF-8');
        $payload = array_merge(array('success' => (bool) $success, 'message' => (string) $message), $extra);
        echo json_encode($payload);
        exit;
    }
}
