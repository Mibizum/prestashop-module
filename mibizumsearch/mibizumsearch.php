<?php
/**
 * Mibizum Search for PrestaShop.
 *
 * Privacy first search for PrestaShop. Connects a shop to the Mibizum search
 * engine: it indexes the catalog in the background, replaces the native product
 * search with engine results (with an automatic fallback to native search), and
 * adds an instant search widget.
 *
 * Design principle #1: never break the shop. Disabling the module, leaving it
 * unconfigured, or any engine error always falls back to the native PrestaShop
 * search. Nothing is published until the connection is enabled and the keys are
 * present.
 *
 * Two API keys are used:
 *   - PRIVATE key (write, indexing): server side secret, stored encrypted, never
 *     exposed to the browser.
 *   - PUBLIC key (read, search): used by the server side search override and
 *     embedded by the merchant in the widget snippet. The only key that reaches
 *     the browser.
 *
 * Compatible with PrestaShop 1.6, 1.7 and 8.x.
 *
 * Indexes the catalog to Mibizum, overrides the storefront search (with an
 * automatic fallback to native search), injects the instant-search widget and
 * renders badges. Includes a back office configuration form and an install
 * wizard. Safe by design: if disabled or unconfigured, the storefront falls
 * back to native search.
 *
 * @author    Mibizum
 * @copyright 2026 Mibizum
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/src/autoload.php';

// PrestaShop's class autoloader does not index a module's classes/ directory, so
// the ObjectModels and admin helpers (global namespace) are loaded explicitly.
require_once __DIR__ . '/classes/MibizumBadgeOptions.php';
require_once __DIR__ . '/classes/MibizumBadgeReindex.php';
require_once __DIR__ . '/classes/MibizumNatureBadge.php';
require_once __DIR__ . '/classes/MibizumAttributeBadge.php';
require_once __DIR__ . '/classes/MibizumSystemBadge.php';
require_once __DIR__ . '/classes/MibizumLegacySearch.php';

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Install\Schema;
use Mibizum\PrestaShop\Indexer\Queue;
use Mibizum\PrestaShop\Indexer\Worker;
use Mibizum\PrestaShop\Indexer\Scheduler;
use Mibizum\PrestaShop\Http\Search_Client;

class Mibizumsearch extends Module
{
    /** @var Settings|null Lazily built configuration accessor. */
    private $settingsAccessor;

    public function __construct()
    {
        $this->name = 'mibizumsearch';
        $this->tab = 'search_filter';
        $this->version = '1.0.2';
        $this->author = 'Mibizum';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.6.0.0', 'max' => '8.99.99');

        parent::__construct();

        $this->displayName = $this->l('Mibizum Search');
        $this->description = $this->l(
            'Privacy first search: background indexing, an instant search widget, '
            . 'and a native search override with automatic fallback to native search.'
        );
        $this->confirmUninstall = $this->l(
            'Are you sure? The module will stop indexing and the shop will fall '
            . 'back to native PrestaShop search. Your products are not affected.'
        );
    }

    /**
     * Install the module: register the indexing hooks, create the queue table,
     * and seed safe defaults. The module installs off, so even with the hooks
     * registered nothing is published until the merchant enables the connection
     * and provides the keys (the hooks short circuit while disabled).
     *
     * @return bool
     */
    public function install()
    {
        if (!parent::install()) {
            return false;
        }
        if (!$this->registerHook('actionProductSave')
            || !$this->registerHook('actionProductDelete')
            || !$this->registerHook('actionUpdateQuantity')
            || !$this->registerHook('productSearchProvider')
            || !$this->registerHook('displayHeader')
            || !$this->registerHook('actionWatermark')
        ) {
            return false;
        }
        if (!Schema::install()) {
            return false;
        }
        $this->getSettings()->installDefaults();
        $this->installTabs();
        return true;
    }

    /**
     * Install the class overrides.
     *
     * The legacy Search override is only meaningful on PrestaShop 1.6, which has
     * no product search provider. On 1.7 and 8.x the registered
     * productSearchProvider hook serves search instead, and the core Search::find
     * signature differs, so the override is skipped there to avoid shadowing it.
     * The override itself is also inert unless the connection is enabled with a
     * public key, so search keeps falling back to native PrestaShop search.
     *
     * @return bool
     */
    public function installOverrides()
    {
        if (version_compare(_PS_VERSION_, '1.7.0.0', '>=')) {
            return true;
        }
        return parent::installOverrides();
    }

    /**
     * Admin controllers exposed by the module (the badge editors).
     *
     * @return array
     */
    private function adminTabs()
    {
        return array(
            'AdminMibizumNatureBadge' => $this->l('Mibizum category badges'),
            'AdminMibizumAttributeBadge' => $this->l('Mibizum feature badges'),
            'AdminMibizumSystemBadge' => $this->l('Mibizum system badges'),
        );
    }

    /**
     * Install the badge editor tabs under the Modules section.
     *
     * @return bool
     */
    private function installTabs()
    {
        $idParent = (int) Tab::getIdFromClassName('AdminParentModulesSf');
        foreach ($this->adminTabs() as $className => $name) {
            $this->installTab($className, $name, $idParent);
        }
        // The wizard controller is hidden from the menu (id_parent = -1), reached
        // from the first run banner. It still needs a tab for the access token.
        $this->installTab('AdminMibizumWizard', $this->l('Mibizum setup'), -1);
        return true;
    }

    /**
     * Install one admin tab.
     *
     * @param string $className
     * @param string $name
     * @param int    $idParent
     * @return void
     */
    private function installTab($className, $name, $idParent)
    {
        if (Tab::getIdFromClassName($className)) {
            return;
        }
        $tab = new Tab();
        $tab->class_name = $className;
        $tab->module = $this->name;
        $tab->id_parent = $idParent;
        $tab->active = 1;
        $tab->name = array();
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = $name;
        }
        $tab->add();
    }

    /**
     * Remove the module's admin tabs.
     *
     * @return void
     */
    private function uninstallTabs()
    {
        $classNames = array_keys($this->adminTabs());
        $classNames[] = 'AdminMibizumWizard';
        foreach ($classNames as $className) {
            $id = (int) Tab::getIdFromClassName($className);
            if ($id) {
                $tab = new Tab($id);
                $tab->delete();
            }
        }
    }

    /**
     * Uninstall the module: remove its configuration and drop its table. The shop
     * falls back to native search with nothing left behind.
     *
     * @return bool
     */
    public function uninstall()
    {
        $this->uninstallTabs();
        $this->getSettings()->deleteAll();
        Schema::uninstall();
        return parent::uninstall();
    }

    /**
     * A product was created or updated: enqueue an upsert.
     *
     * @param array $params
     * @return void
     */
    public function hookActionProductSave($params)
    {
        $this->enqueueFromHook($params, Queue::OP_UPSERT, 'product_save');
    }

    /**
     * Stock changed for a product: enqueue an upsert so the new quantity and the
     * stock badges are republished.
     *
     * @param array $params
     * @return void
     */
    public function hookActionUpdateQuantity($params)
    {
        $this->enqueueFromHook($params, Queue::OP_UPSERT, 'stock_change');
    }

    /**
     * A product was deleted: enqueue a delete.
     *
     * @param array $params
     * @return void
     */
    public function hookActionProductDelete($params)
    {
        $this->enqueueFromHook($params, Queue::OP_DELETE, 'product_delete');
    }

    /**
     * Thumbnails were (re)generated for a product image -- Design > Image Settings
     * "Regenerate thumbnails", or AdminImages. The module indexes the 'home_default'
     * derivative as image_url; regeneration rewrites that file, so the indexed link
     * goes stale until a reindex. Enqueue an upsert for the affected product.
     * PrestaShop fires this once per image with id_product in $params, and the queue
     * coalesces per product (ON DUPLICATE KEY), so a full regeneration never storms.
     *
     * @param array $params id_image, id_product
     * @return void
     */
    public function hookActionWatermark($params)
    {
        $this->enqueueFromHook($params, Queue::OP_UPSERT, 'image_regen');
    }

    /**
     * Shared hook body. Enqueues the change without ever blocking or breaking the
     * merchant's request: if the module is disabled it returns immediately, and
     * any error is swallowed so a product save is never interrupted.
     *
     * @param array  $params
     * @param string $operation
     * @param string $reason
     * @return void
     */
    private function enqueueFromHook($params, $operation, $reason)
    {
        try {
            if (!$this->getSettings()->isEnabledAnywhere()) {
                return;
            }
            $idProduct = 0;
            if (isset($params['id_product'])) {
                $idProduct = (int) $params['id_product'];
            } elseif (isset($params['product']) && is_object($params['product'])) {
                $idProduct = (int) $params['product']->id;
            }
            if ($idProduct <= 0) {
                return;
            }
            $queue = new Queue();
            if ($operation === Queue::OP_DELETE) {
                $queue->enqueueDelete($idProduct, $reason);
            } else {
                $queue->enqueueUpsert($idProduct, $reason);
            }
        } catch (\Exception $e) {
            // Never break the merchant's product save, delete or stock update.
        }
    }

    /**
     * Lazily built configuration accessor.
     *
     * @return Settings
     */
    private function getSettings()
    {
        if ($this->settingsAccessor === null) {
            $this->settingsAccessor = new Settings();
        }
        return $this->settingsAccessor;
    }

    /**
     * Inject the storefront widget snippet into the page head. The merchant
     * pastes the snippet from the Mibizum panel (it loads the SDK and wires the
     * search box); this hook prints it verbatim, like the other Mibizum modules.
     * The module does not build the snippet, so the panel can change the SDK
     * version or options without a module update.
     *
     * Gated: nothing is injected when the widget is off or no snippet is set.
     * Per shop and language, so each scope can carry its own snippet. The snippet
     * holds only the PUBLIC key (read scope), the only key meant for the browser.
     *
     * @param array $params
     * @return string
     */
    public function hookDisplayHeader($params)
    {
        try {
            $idShop = (int) $this->context->shop->id;
            if (!$this->getSettings()->isWidgetEnabled($idShop)) {
                return '';
            }
            $idLang = (int) $this->context->language->id;
            $snippet = $this->getSettings()->getWidgetSnippet($idShop, $idLang);
            if ($snippet === '') {
                return '';
            }

            // Trusted admin input, printed verbatim because it is a script loader.
            return "\n<!-- Mibizum Search widget -->\n" . $snippet . "\n";
        } catch (\Exception $e) {
            // Never break the storefront head.
            return '';
        }
    }

    /**
     * Return the Mibizum search results provider for a search query (PrestaShop
     * 1.7 and 8.x). Returning null tells PrestaShop to use the native search, so
     * this is the automatic fallback: it returns null when the module is
     * disabled, when this is not a search (a category listing has no search
     * string), or when the engine errors, times out or returns nothing. The
     * search page is never broken.
     *
     * @param array $params
     * @return \Mibizum\PrestaShop\Search\Search_Provider|null
     */
    public function hookProductSearchProvider($params)
    {
        // The provider interface only exists on PrestaShop 1.7+; on 1.6 the
        // legacy override handles the engine, and native search handles the rest.
        if (!interface_exists('PrestaShop\\PrestaShop\\Core\\Product\\Search\\ProductSearchProviderInterface')) {
            return null;
        }
        try {
            if (!isset($params['query'])) {
                return null;
            }
            if (!$this->getSettings()->isSearchEnabled((int) $this->context->shop->id)) {
                return null;
            }
            return \Mibizum\PrestaShop\Search\Search_Provider::create(
                $params['query'],
                $this->getSettings(),
                new \Mibizum\PrestaShop\Support\Logger()
            );
        } catch (\Exception $e) {
            // Never break search.
            return null;
        }
    }

    /**
     * Configuration screen. Renders the settings form and saves it on submit.
     * The install wizard is built in a later phase. Until the connection is
     * enabled with valid keys, the shop keeps using native PrestaShop search.
     *
     * @return string
     */
    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submitMibizumsearch')) {
            $output .= $this->postProcess();
        }
        $output .= $this->handleReindexActions();
        return $output . $this->renderWizardBanner() . $this->renderReindexPanel() . $this->renderBadgeLinks() . $this->renderConfigForm();
    }

    /**
     * First run banner pointing to the install wizard. Shown only while the shop
     * is not connected and the wizard was not finished or dismissed.
     *
     * @return string
     */
    private function renderWizardBanner()
    {
        $settings = $this->getSettings();
        $state = $settings->getWizardState();
        if ($settings->isEnabledAnywhere()
            || $state === Settings::WIZARD_DONE
            || $state === Settings::WIZARD_DISMISSED
        ) {
            return '';
        }
        $url = $this->context->link->getAdminLink('AdminMibizumWizard');

        return '<div class="alert alert-info">'
            . '<strong>' . $this->l('Welcome to Mibizum Search.') . '</strong> '
            . $this->l('Run the setup wizard to connect your store, or fill in the connection below.') . ' '
            . '<a class="btn btn-primary btn-sm" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . $this->l('Start setup') . '</a>'
            . '</div>';
    }

    /**
     * Handle the reindex panel buttons (Resync all, Drain now). Both run through
     * the same gated worker and scheduler used by the webcron, so a disconnected
     * shop does nothing.
     *
     * @return string
     */
    private function handleReindexActions()
    {
        $output = '';
        if (Tools::isSubmit('submitMibizumResync')) {
            try {
                $enqueued = (new Worker($this->getSettings()))->enqueueAllProducts();
                $result = (new Scheduler($this->getSettings()))->drainQueue();
                $sent = isset($result['pushed']) ? (int) $result['pushed'] : 0;
                $output .= $this->displayConfirmation(sprintf(
                    $this->l('Resync started: %1$d products queued, %2$d sent in this pass. The rest drain via the cron.'),
                    (int) $enqueued,
                    $sent
                ));
            } catch (Exception $e) {
                $output .= $this->displayWarning($this->l('Resync could not run. Check the connection and keys.'));
            }
        }
        if (Tools::isSubmit('submitMibizumDrain')) {
            try {
                $result = (new Scheduler($this->getSettings()))->drainQueue();
                $output .= $this->displayConfirmation(sprintf(
                    $this->l('Drain done: %1$d sent, %2$d deleted, %3$d failed.'),
                    isset($result['pushed']) ? (int) $result['pushed'] : 0,
                    isset($result['deleted']) ? (int) $result['deleted'] : 0,
                    isset($result['failed']) ? (int) $result['failed'] : 0
                ));
            } catch (Exception $e) {
                $output .= $this->displayWarning($this->l('Drain failed.'));
            }
        }
        return $output;
    }

    /**
     * The reindex panel: index/queue counters, action buttons, the webcron URL
     * and the connected data sources per shop and language.
     *
     * @return string
     */
    private function renderReindexPanel()
    {
        $settings = $this->getSettings();
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;

        $pending = (int) (new Queue())->countPending();
        $indexed = $this->indexedCount($idShop, $idLang);
        $indexedText = $indexed === null ? '-' : (string) (int) $indexed;

        $action = AdminController::$currentIndex . '&' . http_build_query(array('configure' => $this->name))
            . '&token=' . Tools::getAdminTokenLite('AdminModules');
        $cronUrl = $this->context->link->getModuleLink($this->name, 'cron', array('token' => $settings->getCronToken()), true);

        $rows = '';
        $shops = Shop::getShops(true);
        if (is_array($shops)) {
            foreach ($shops as $shop) {
                $shopId = (int) $shop['id_shop'];
                $connected = $settings->isEnabled($shopId);
                $languages = Language::getLanguages(true, $shopId);
                if (!is_array($languages)) {
                    $languages = array();
                }
                foreach ($languages as $lang) {
                    $slug = $settings->getDataSourceSlug($shopId, (int) $lang['id_lang']);
                    $rows .= '<tr>'
                        . '<td>' . htmlspecialchars($shop['name'], ENT_QUOTES, 'UTF-8') . '</td>'
                        . '<td>' . htmlspecialchars($lang['name'], ENT_QUOTES, 'UTF-8') . '</td>'
                        . '<td>' . htmlspecialchars($slug !== null ? $slug : '-', ENT_QUOTES, 'UTF-8') . '</td>'
                        . '<td>' . ($connected
                            ? '<span class="label label-success">' . $this->l('Connected') . '</span>'
                            : '<span class="label label-default">' . $this->l('Not configured') . '</span>')
                        . '</td>'
                        . '</tr>';
                }
            }
        }

        return '<div class="panel">'
            . '<h3><i class="icon-refresh"></i> ' . $this->l('Indexing') . '</h3>'
            . '<p><strong>' . $this->l('Products in the index:') . '</strong> ' . $indexedText
            . ' &nbsp; <strong>' . $this->l('Pending in queue:') . '</strong> ' . $pending . '</p>'
            . '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;margin-right:8px;">'
            . '<button type="submit" name="submitMibizumResync" class="btn btn-primary"><i class="icon-refresh"></i> ' . $this->l('Resync all products') . '</button>'
            . '</form>'
            . '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;">'
            . '<button type="submit" name="submitMibizumDrain" class="btn btn-default"><i class="icon-play"></i> ' . $this->l('Drain queue now') . '</button>'
            . '</form>'
            . '<hr/>'
            . '<p><strong>' . $this->l('Webcron URL:') . '</strong><br/><code>' . htmlspecialchars($cronUrl, ENT_QUOTES, 'UTF-8') . '</code><br/>'
            . '<small>' . $this->l('Wire this to the Cron tasks module or a system cron. Add &full=1 for a full reindex.') . '</small></p>'
            . '<h4>' . $this->l('Connected data sources') . '</h4>'
            . '<table class="table"><thead><tr>'
            . '<th>' . $this->l('Shop') . '</th><th>' . $this->l('Language') . '</th>'
            . '<th>' . $this->l('Data source slug') . '</th><th>' . $this->l('Status') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '</div>';
    }

    /**
     * Approximate count of documents in the index (match-all search totalHits).
     * Null when search is not configured or the engine does not answer.
     *
     * @param int $idShop
     * @param int $idLang
     * @return int|null
     */
    private function indexedCount($idShop, $idLang)
    {
        try {
            $settings = $this->getSettings();
            if (!$settings->isSearchEnabled($idShop)) {
                return null;
            }
            $host = Tools::getShopDomain(false, true);
            $origin = $host ? 'https://' . $host : null;
            $client = new Search_Client(
                $settings->getApiUrl($idShop),
                $settings->getSearchKey($idShop),
                $settings->getTimeoutSeconds(),
                $origin
            );
            $result = $client->search('*', 1, 0, $settings->getDataSourceSlug($idShop, $idLang));
            return isset($result['totalHits']) ? (int) $result['totalHits'] : null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Quick links from the configuration page to the badge editors.
     *
     * @return string
     */
    private function renderBadgeLinks()
    {
        $link = $this->context->link;
        $nature = $link->getAdminLink('AdminMibizumNatureBadge');
        $attribute = $link->getAdminLink('AdminMibizumAttributeBadge');
        $system = $link->getAdminLink('AdminMibizumSystemBadge');

        return '<div class="panel">'
            . '<h3><i class="icon-tags"></i> ' . $this->l('Badges') . '</h3>'
            . '<p>' . $this->l('Manage the badges shown over the search results and on the storefront widget.') . '</p>'
            . '<a class="btn btn-default" href="' . htmlspecialchars($nature, ENT_QUOTES, 'UTF-8') . '"><i class="icon-folder"></i> ' . $this->l('Category badges') . '</a> '
            . '<a class="btn btn-default" href="' . htmlspecialchars($attribute, ENT_QUOTES, 'UTF-8') . '"><i class="icon-list"></i> ' . $this->l('Feature badges') . '</a> '
            . '<a class="btn btn-default" href="' . htmlspecialchars($system, ENT_QUOTES, 'UTF-8') . '"><i class="icon-star"></i> ' . $this->l('System badges') . '</a>'
            . '</div>';
    }

    /**
     * Persist the submitted settings for the current shop context. Keys are only
     * updated when a new value is provided, so a blank key field keeps the
     * existing key. The data source slug and the widget snippet are saved per
     * language.
     *
     * @return string Confirmation HTML.
     */
    private function postProcess()
    {
        $settings = $this->getSettings();
        $idShop = (int) $this->context->shop->id;

        $settings->set(Settings::ENABLED, (int) Tools::getValue(Settings::ENABLED), $idShop);
        $settings->set(Settings::API_URL, trim((string) Tools::getValue(Settings::API_URL)), $idShop);
        $settings->set(Settings::WIDGET_ENABLED, (int) Tools::getValue(Settings::WIDGET_ENABLED), $idShop);

        $indexer = trim((string) Tools::getValue(Settings::API_KEY));
        if ($indexer !== '') {
            $settings->setIndexerKey($indexer, $idShop);
        }
        $search = trim((string) Tools::getValue(Settings::SEARCH_API_KEY));
        if ($search !== '') {
            $settings->setSearchKey($search, $idShop);
        }

        $settings->set(Settings::BATCH_SIZE, (int) Tools::getValue(Settings::BATCH_SIZE), $idShop);
        $settings->set(Settings::MAX_ATTEMPTS, (int) Tools::getValue(Settings::MAX_ATTEMPTS), $idShop);
        $settings->set(Settings::TIMEOUT, (int) Tools::getValue(Settings::TIMEOUT), $idShop);

        $settings->set(Settings::BADGE_SYSTEM, (int) Tools::getValue(Settings::BADGE_SYSTEM), $idShop);
        $settings->set(Settings::BADGE_CATEGORY, (int) Tools::getValue(Settings::BADGE_CATEGORY), $idShop);
        $settings->set(Settings::BADGE_ATTRIBUTE, (int) Tools::getValue(Settings::BADGE_ATTRIBUTE), $idShop);

        $settings->set(Settings::BADGE_OOS_ENABLED, (int) Tools::getValue(Settings::BADGE_OOS_ENABLED), $idShop);
        $settings->set(Settings::BADGE_OOS_LABEL, trim((string) Tools::getValue(Settings::BADGE_OOS_LABEL)), $idShop);
        $settings->set(Settings::BADGE_OFFER_ENABLED, (int) Tools::getValue(Settings::BADGE_OFFER_ENABLED), $idShop);
        $settings->set(Settings::BADGE_OFFER_LABEL, trim((string) Tools::getValue(Settings::BADGE_OFFER_LABEL)), $idShop);
        $settings->set(Settings::BADGE_LOW_ENABLED, (int) Tools::getValue(Settings::BADGE_LOW_ENABLED), $idShop);
        $settings->set(Settings::BADGE_LOW_LABEL, trim((string) Tools::getValue(Settings::BADGE_LOW_LABEL)), $idShop);
        $settings->set(Settings::BADGE_LOW_THRESHOLD, (int) Tools::getValue(Settings::BADGE_LOW_THRESHOLD), $idShop);
        $settings->set(Settings::BADGE_NEW_ENABLED, (int) Tools::getValue(Settings::BADGE_NEW_ENABLED), $idShop);
        $settings->set(Settings::BADGE_NEW_LABEL, trim((string) Tools::getValue(Settings::BADGE_NEW_LABEL)), $idShop);
        $settings->set(Settings::BADGE_NEW_DAYS, (int) Tools::getValue(Settings::BADGE_NEW_DAYS), $idShop);
        $settings->set(Settings::BADGE_FEATURED_ENABLED, (int) Tools::getValue(Settings::BADGE_FEATURED_ENABLED), $idShop);
        $settings->set(Settings::BADGE_FEATURED_LABEL, trim((string) Tools::getValue(Settings::BADGE_FEATURED_LABEL)), $idShop);

        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $slug = trim((string) Tools::getValue(Settings::DATA_SOURCE_SLUG . '_' . $idLang));
            $settings->set(Settings::DATA_SOURCE_SLUG, $slug, $idShop, $idLang);
            $snippet = (string) Tools::getValue(Settings::WIDGET_SNIPPET . '_' . $idLang);
            $settings->set(Settings::WIDGET_SNIPPET, $snippet, $idShop, $idLang, true);
        }

        return $this->displayConfirmation(
            $this->l('Settings updated. The shop falls back to native search until the connection is enabled with valid keys.')
        );
    }

    /**
     * Build and render the HelperForm.
     *
     * @return string
     */
    private function renderConfigForm()
    {
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitMibizumsearch';
        $helper->currentIndex = AdminController::$currentIndex . '&' . http_build_query(array('configure' => $this->name));
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = array(
            'fields_value' => $this->getConfigFormValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => (int) $this->context->language->id,
        );

        return $helper->generateForm($this->getConfigForm());
    }

    /**
     * Yes/no switch input descriptor.
     *
     * @param string $name
     * @param string $label
     * @param string $desc
     * @return array
     */
    private function switchInput($name, $label, $desc = '')
    {
        return array(
            'type' => 'switch',
            'label' => $label,
            'name' => $name,
            'is_bool' => true,
            'desc' => $desc,
            'values' => array(
                array('id' => $name . '_on', 'value' => 1, 'label' => $this->l('Yes')),
                array('id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')),
            ),
        );
    }

    /**
     * The form definition (connection, widget, indexing, badges).
     *
     * @return array
     */
    private function getConfigForm()
    {
        $save = array('title' => $this->l('Save'), 'class' => 'btn btn-default pull-right');

        $connection = array('form' => array(
            'legend' => array('title' => $this->l('Connection'), 'icon' => 'icon-plug'),
            'input' => array(
                $this->switchInput(Settings::ENABLED, $this->l('Enable Mibizum')),
                array(
                    'type' => 'text',
                    'label' => $this->l('API URL'),
                    'name' => Settings::API_URL,
                    'desc' => $this->l('Default: https://app.mibizum.io'),
                ),
                array(
                    'type' => 'password',
                    'label' => $this->l('Private API key'),
                    'name' => Settings::API_KEY,
                    'desc' => $this->l('Write scope (indexing). Stored encrypted, never sent to the browser. If it is ever exposed, regenerate it in the Mibizum panel. Leave blank to keep the current key.'),
                ),
                array(
                    'type' => 'password',
                    'label' => $this->l('Public API key'),
                    'name' => Settings::SEARCH_API_KEY,
                    'desc' => $this->l('Read scope (search). Used by the search override and the widget snippet, so it is safe to expose. Leave blank to keep the current key.'),
                ),
                array(
                    'type' => 'text',
                    'label' => $this->l('Data source slug'),
                    'name' => Settings::DATA_SOURCE_SLUG,
                    'lang' => true,
                    'desc' => $this->l('One Mibizum data source per shop and language.'),
                ),
            ),
            'submit' => $save,
        ));

        $widget = array('form' => array(
            'legend' => array('title' => $this->l('Storefront widget'), 'icon' => 'icon-search'),
            'input' => array(
                $this->switchInput(Settings::WIDGET_ENABLED, $this->l('Show the instant search widget')),
                array(
                    'type' => 'textarea',
                    'label' => $this->l('Widget snippet'),
                    'name' => Settings::WIDGET_SNIPPET,
                    'lang' => true,
                    'rows' => 6,
                    'desc' => $this->l('Paste the snippet from the Mibizum panel. It is injected verbatim in the page head.'),
                ),
            ),
            'submit' => $save,
        ));

        $sync = array('form' => array(
            'legend' => array('title' => $this->l('Indexing'), 'icon' => 'icon-refresh'),
            'input' => array(
                array('type' => 'text', 'label' => $this->l('Batch size'), 'name' => Settings::BATCH_SIZE, 'desc' => $this->l('Products per drain cycle (1 to 500).')),
                array('type' => 'text', 'label' => $this->l('Max attempts'), 'name' => Settings::MAX_ATTEMPTS, 'desc' => $this->l('Retries before a queued item is dropped.')),
                array('type' => 'text', 'label' => $this->l('Timeout (seconds)'), 'name' => Settings::TIMEOUT, 'desc' => $this->l('HTTP timeout per request.')),
            ),
            'submit' => $save,
        ));

        $badges = array('form' => array(
            'legend' => array('title' => $this->l('Badges'), 'icon' => 'icon-tags'),
            'input' => array(
                $this->switchInput(Settings::BADGE_SYSTEM, $this->l('System badges')),
                $this->switchInput(Settings::BADGE_CATEGORY, $this->l('Category badges')),
                $this->switchInput(Settings::BADGE_ATTRIBUTE, $this->l('Feature and attribute badges')),
                $this->switchInput(Settings::BADGE_OOS_ENABLED, $this->l('Out of stock badge')),
                array('type' => 'text', 'label' => $this->l('Out of stock label'), 'name' => Settings::BADGE_OOS_LABEL),
                $this->switchInput(Settings::BADGE_OFFER_ENABLED, $this->l('On sale badge')),
                array('type' => 'text', 'label' => $this->l('On sale label'), 'name' => Settings::BADGE_OFFER_LABEL),
                $this->switchInput(Settings::BADGE_LOW_ENABLED, $this->l('Last units badge')),
                array('type' => 'text', 'label' => $this->l('Last units label'), 'name' => Settings::BADGE_LOW_LABEL),
                array('type' => 'text', 'label' => $this->l('Last units threshold'), 'name' => Settings::BADGE_LOW_THRESHOLD),
                $this->switchInput(Settings::BADGE_NEW_ENABLED, $this->l('New badge')),
                array('type' => 'text', 'label' => $this->l('New label'), 'name' => Settings::BADGE_NEW_LABEL),
                array('type' => 'text', 'label' => $this->l('New for how many days'), 'name' => Settings::BADGE_NEW_DAYS),
                $this->switchInput(Settings::BADGE_FEATURED_ENABLED, $this->l('Featured badge')),
                array('type' => 'text', 'label' => $this->l('Featured label'), 'name' => Settings::BADGE_FEATURED_LABEL),
            ),
            'submit' => $save,
        ));

        return array($connection, $widget, $sync, $badges);
    }

    /**
     * Current values for the form. Secret keys are never prefilled.
     *
     * @return array
     */
    private function getConfigFormValues()
    {
        $settings = $this->getSettings();
        $idShop = (int) $this->context->shop->id;

        $values = array(
            Settings::ENABLED => (int) $settings->get(Settings::ENABLED, 0, $idShop),
            Settings::API_URL => $settings->getApiUrl($idShop),
            Settings::API_KEY => '',
            Settings::SEARCH_API_KEY => '',
            Settings::WIDGET_ENABLED => (int) $settings->get(Settings::WIDGET_ENABLED, 0, $idShop),
            Settings::BATCH_SIZE => $settings->getBatchSize(),
            Settings::MAX_ATTEMPTS => $settings->getMaxAttempts(),
            Settings::TIMEOUT => $settings->getTimeoutSeconds(),
            Settings::BADGE_SYSTEM => (int) $settings->showSystemBadges(),
            Settings::BADGE_CATEGORY => (int) $settings->showCategoryBadges(),
            Settings::BADGE_ATTRIBUTE => (int) $settings->showAttributeBadges(),
            Settings::BADGE_OOS_ENABLED => (int) $settings->get(Settings::BADGE_OOS_ENABLED, 1, $idShop),
            Settings::BADGE_OOS_LABEL => (string) $settings->get(Settings::BADGE_OOS_LABEL, '', $idShop),
            Settings::BADGE_OFFER_ENABLED => (int) $settings->get(Settings::BADGE_OFFER_ENABLED, 1, $idShop),
            Settings::BADGE_OFFER_LABEL => (string) $settings->get(Settings::BADGE_OFFER_LABEL, '', $idShop),
            Settings::BADGE_LOW_ENABLED => (int) $settings->get(Settings::BADGE_LOW_ENABLED, 1, $idShop),
            Settings::BADGE_LOW_LABEL => (string) $settings->get(Settings::BADGE_LOW_LABEL, '', $idShop),
            Settings::BADGE_LOW_THRESHOLD => (int) $settings->get(Settings::BADGE_LOW_THRESHOLD, 5, $idShop),
            Settings::BADGE_NEW_ENABLED => (int) $settings->get(Settings::BADGE_NEW_ENABLED, 0, $idShop),
            Settings::BADGE_NEW_LABEL => (string) $settings->get(Settings::BADGE_NEW_LABEL, '', $idShop),
            Settings::BADGE_NEW_DAYS => (int) $settings->get(Settings::BADGE_NEW_DAYS, 30, $idShop),
            Settings::BADGE_FEATURED_ENABLED => (int) $settings->get(Settings::BADGE_FEATURED_ENABLED, 0, $idShop),
            Settings::BADGE_FEATURED_LABEL => (string) $settings->get(Settings::BADGE_FEATURED_LABEL, '', $idShop),
        );

        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $values[Settings::DATA_SOURCE_SLUG][$idLang] = (string) $settings->get(Settings::DATA_SOURCE_SLUG, '', $idShop, $idLang);
            $values[Settings::WIDGET_SNIPPET][$idLang] = (string) $settings->get(Settings::WIDGET_SNIPPET, '', $idShop, $idLang);
        }

        return $values;
    }
}
