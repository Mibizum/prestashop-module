<?php
/**
 * Configuration access.
 *
 * Centralizes every option read and write. Mirrors the Magento helper: it owns
 * the "is the module connected" logic, the two API keys (encrypted), the data
 * source slug, the widget snippet, the badge toggles, the sync tuning, and the
 * wizard state.
 *
 * Scope model (PrestaShop native multistore and multilang):
 *   - Connection fields (enabled, API URL, indexer key, search key, widget
 *     switch) are stored per shop. PrestaShop falls back a shop value to the
 *     global value automatically.
 *   - The data source slug and the widget snippet are stored per shop AND per
 *     language, so each shop+language pair maps to its own Mibizum data source.
 *
 * Every getter accepts an optional shop id and language id. When null, the
 * current context is used.
 *
 * Written for the PrestaShop 1.6 PHP floor (5.6) through PHP 8.x: no scalar type
 * declarations, no null coalescing operator.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Config;

use Mibizum\PrestaShop\Support\Crypto;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Settings
{
    // Connection (per shop).
    const ENABLED = 'MIBIZUM_ENABLED';
    const API_URL = 'MIBIZUM_API_URL';
    const API_KEY = 'MIBIZUM_API_KEY';
    const SEARCH_API_KEY = 'MIBIZUM_SEARCH_API_KEY';
    const WIDGET_ENABLED = 'MIBIZUM_WIDGET_ENABLED';

    // Connection (per shop + language).
    const DATA_SOURCE_SLUG = 'MIBIZUM_DS_SLUG';
    const WIDGET_SNIPPET = 'MIBIZUM_WIDGET_SNIPPET';

    // Sync tuning.
    const BATCH_SIZE = 'MIBIZUM_BATCH_SIZE';
    const MAX_ATTEMPTS = 'MIBIZUM_MAX_ATTEMPTS';
    const TIMEOUT = 'MIBIZUM_TIMEOUT';

    // Badge master toggles.
    const BADGE_SYSTEM = 'MIBIZUM_BADGE_SYSTEM';
    const BADGE_CATEGORY = 'MIBIZUM_BADGE_CATEGORY';
    const BADGE_ATTRIBUTE = 'MIBIZUM_BADGE_ATTRIBUTE';

    // System badge configuration.
    const BADGE_OOS_ENABLED = 'MIBIZUM_BADGE_OOS_EN';
    const BADGE_OOS_LABEL = 'MIBIZUM_BADGE_OOS_LB';
    const BADGE_OFFER_ENABLED = 'MIBIZUM_BADGE_OFFER_EN';
    const BADGE_OFFER_LABEL = 'MIBIZUM_BADGE_OFFER_LB';
    const BADGE_LOW_ENABLED = 'MIBIZUM_BADGE_LOW_EN';
    const BADGE_LOW_LABEL = 'MIBIZUM_BADGE_LOW_LB';
    const BADGE_LOW_THRESHOLD = 'MIBIZUM_BADGE_LOW_TH';
    const BADGE_NEW_ENABLED = 'MIBIZUM_BADGE_NEW_EN';
    const BADGE_NEW_LABEL = 'MIBIZUM_BADGE_NEW_LB';
    const BADGE_NEW_DAYS = 'MIBIZUM_BADGE_NEW_DAYS';
    const BADGE_FEATURED_ENABLED = 'MIBIZUM_BADGE_FEAT_EN';
    const BADGE_FEATURED_LABEL = 'MIBIZUM_BADGE_FEAT_LB';

    // Internal state.
    const WIZARD_STATE = 'MIBIZUM_WIZARD_STATE';
    const CRON_TOKEN = 'MIBIZUM_CRON_TOKEN';
    const FINGERPRINT = 'MIBIZUM_FINGERPRINT';

    const DEFAULT_API_URL = 'https://app.mibizum.io';

    /** Wizard states (see the install wizard, built last). */
    const WIZARD_PENDING = 'pending';
    const WIZARD_DISMISSED = 'dismissed';
    const WIZARD_DONE = 'done';

    /** @var bool|null Per-request cache for isEnabledAnywhere(). */
    private $enabledAnywhereCache = null;

    /**
     * Read a configuration value with optional shop and language scope.
     *
     * @param string   $key
     * @param mixed    $default
     * @param int|null $idShop
     * @param int|null $idLang
     * @return mixed
     */
    public function get($key, $default = null, $idShop = null, $idLang = null)
    {
        // Configuration::get applies PrestaShop's own scope fallback
        // (shop, then shop group, then global). Do NOT gate on hasKey: it checks
        // a single exact scope and would miss a value stored globally when read
        // with an explicit shop id (the common single shop case).
        $value = \Configuration::get($key, $idLang, null, $idShop);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return $value;
    }

    /**
     * Write a configuration value with optional shop and language scope.
     *
     * @param string   $key
     * @param mixed    $value
     * @param int|null $idShop
     * @param int|null $idLang  When set, the value is stored for that language.
     * @param bool     $html    Allow HTML (the widget snippet).
     * @return void
     */
    public function set($key, $value, $idShop = null, $idLang = null, $html = false)
    {
        if ($idLang !== null) {
            \Configuration::updateValue($key, array((int) $idLang => $value), $html, null, $idShop);
            return;
        }
        \Configuration::updateValue($key, $value, $html, null, $idShop);
    }

    // --- Connection ------------------------------------------------------

    /**
     * Connection on AND minimally configured (indexer key present).
     *
     * @param int|null $idShop
     * @return bool
     */
    public function isEnabled($idShop = null)
    {
        return (bool) $this->get(self::ENABLED, false, $idShop)
            && $this->getIndexerKey($idShop) !== ''
            && $this->getApiUrl($idShop) !== '';
    }

    /**
     * Server side search usable: connection on plus SEARCH key. Does NOT require
     * the indexer key, so a merchant can route the results page through the
     * engine without indexing the catalog from PrestaShop.
     *
     * @param int|null $idShop
     * @return bool
     */
    public function isSearchEnabled($idShop = null)
    {
        return (bool) $this->get(self::ENABLED, false, $idShop)
            && $this->getSearchKey($idShop) !== ''
            && $this->getApiUrl($idShop) !== '';
    }

    /**
     * Connected in the current shop OR any other shop. Lifecycle hooks use this:
     * a merchant may enable the module only in one shop, so changes still get
     * enqueued.
     *
     * @return bool
     */
    public function isEnabledAnywhere()
    {
        if ($this->enabledAnywhereCache !== null) {
            return $this->enabledAnywhereCache;
        }

        $result = false;
        if ($this->isEnabled()) {
            $result = true;
        } elseif (class_exists('Shop')) {
            $ids = \Shop::getShops(true, null, true);
            if (is_array($ids)) {
                foreach ($ids as $idShop) {
                    if ($this->isEnabled((int) $idShop)) {
                        $result = true;
                        break;
                    }
                }
            }
        }

        $this->enabledAnywhereCache = $result;
        return $result;
    }

    /**
     * @param int|null $idShop
     * @return string Trailing slash trimmed; defaults to DEFAULT_API_URL.
     */
    public function getApiUrl($idShop = null)
    {
        $url = rtrim(trim((string) $this->get(self::API_URL, '', $idShop)), '/');
        return $url !== '' ? $url : self::DEFAULT_API_URL;
    }

    /**
     * Indexer key (write scope). Decrypted on read. Never exposed to the browser.
     *
     * @param int|null $idShop
     * @return string
     */
    public function getIndexerKey($idShop = null)
    {
        return Crypto::decrypt((string) $this->get(self::API_KEY, '', $idShop));
    }

    /**
     * Search key (read scope).
     *
     * @param int|null $idShop
     * @return string
     */
    public function getSearchKey($idShop = null)
    {
        return Crypto::decrypt((string) $this->get(self::SEARCH_API_KEY, '', $idShop));
    }

    /**
     * Store the indexer key encrypted. Empty input clears it.
     *
     * @param string   $plain
     * @param int|null $idShop
     * @return void
     */
    public function setIndexerKey($plain, $idShop = null)
    {
        $this->set(self::API_KEY, Crypto::encrypt((string) $plain), $idShop);
    }

    /**
     * @param string   $plain
     * @param int|null $idShop
     * @return void
     */
    public function setSearchKey($plain, $idShop = null)
    {
        $this->set(self::SEARCH_API_KEY, Crypto::encrypt((string) $plain), $idShop);
    }

    /**
     * Data source slug for a shop+language. Null when unset.
     *
     * @param int|null $idShop
     * @param int|null $idLang
     * @return string|null
     */
    public function getDataSourceSlug($idShop = null, $idLang = null)
    {
        $slug = trim((string) $this->get(self::DATA_SOURCE_SLUG, '', $idShop, $idLang));
        return $slug !== '' ? $slug : null;
    }

    /**
     * Widget JS snippet pasted from the Mibizum panel. Injected verbatim.
     *
     * @param int|null $idShop
     * @param int|null $idLang
     * @return string
     */
    public function getWidgetSnippet($idShop = null, $idLang = null)
    {
        return trim((string) $this->get(self::WIDGET_SNIPPET, '', $idShop, $idLang));
    }

    /**
     * Storefront widget master switch (independent of the connection switch).
     *
     * @param int|null $idShop
     * @return bool
     */
    public function isWidgetEnabled($idShop = null)
    {
        return (bool) $this->get(self::WIDGET_ENABLED, false, $idShop);
    }

    // --- Sync tuning -----------------------------------------------------

    /** @return int 1..500, default 100. */
    public function getBatchSize()
    {
        $n = (int) $this->get(self::BATCH_SIZE, 100);
        if ($n < 1) {
            $n = 100;
        }
        return min($n, 500);
    }

    /** @return int default 10. */
    public function getMaxAttempts()
    {
        $n = (int) $this->get(self::MAX_ATTEMPTS, 10);
        return $n < 1 ? 10 : $n;
    }

    /** @return int seconds, default 15. */
    public function getTimeoutSeconds()
    {
        $n = (int) $this->get(self::TIMEOUT, 15);
        return $n < 1 ? 15 : $n;
    }

    // --- Badge master toggles -------------------------------------------

    /** @return bool */
    public function showSystemBadges()
    {
        return (bool) $this->get(self::BADGE_SYSTEM, true);
    }

    /** @return bool */
    public function showCategoryBadges()
    {
        return (bool) $this->get(self::BADGE_CATEGORY, true);
    }

    /** @return bool */
    public function showAttributeBadges()
    {
        return (bool) $this->get(self::BADGE_ATTRIBUTE, true);
    }

    /**
     * System badge configuration. Labels fall back to an English default when
     * empty (the merchant can localize them in the form).
     *
     * @return array
     */
    public function getSystemBadgesConfig()
    {
        $on = $this->showSystemBadges();

        $label = $this->get(self::BADGE_OOS_LABEL, '');
        $oosLabel = trim((string) $label) !== '' ? $label : 'Out of stock';
        $label = $this->get(self::BADGE_OFFER_LABEL, '');
        $offerLabel = trim((string) $label) !== '' ? $label : 'On sale';
        $label = $this->get(self::BADGE_LOW_LABEL, '');
        $lowLabel = trim((string) $label) !== '' ? $label : 'Last units';
        $label = $this->get(self::BADGE_NEW_LABEL, '');
        $newLabel = trim((string) $label) !== '' ? $label : 'New';
        $label = $this->get(self::BADGE_FEATURED_LABEL, '');
        $featuredLabel = trim((string) $label) !== '' ? $label : 'Featured';

        return array(
            'out_of_stock' => array(
                'enabled' => $on && (bool) $this->get(self::BADGE_OOS_ENABLED, true),
                'label' => $oosLabel,
            ),
            'in_offer' => array(
                'enabled' => $on && (bool) $this->get(self::BADGE_OFFER_ENABLED, true),
                'label' => $offerLabel,
            ),
            'low_stock' => array(
                'enabled' => $on && (bool) $this->get(self::BADGE_LOW_ENABLED, true),
                'label' => $lowLabel,
                'threshold' => (int) $this->get(self::BADGE_LOW_THRESHOLD, 5),
            ),
            'new' => array(
                'enabled' => $on && (bool) $this->get(self::BADGE_NEW_ENABLED, false),
                'label' => $newLabel,
                'days' => (int) $this->get(self::BADGE_NEW_DAYS, 30),
            ),
            'featured' => array(
                'enabled' => $on && (bool) $this->get(self::BADGE_FEATURED_ENABLED, false),
                'label' => $featuredLabel,
            ),
        );
    }

    // --- Wizard + cron ---------------------------------------------------

    /** @return string */
    public function getWizardState()
    {
        $state = trim((string) $this->get(self::WIZARD_STATE, ''));
        return $state !== '' ? $state : self::WIZARD_PENDING;
    }

    /**
     * @param string $state
     * @return void
     */
    public function setWizardState($state)
    {
        $this->set(self::WIZARD_STATE, (string) $state);
    }

    /**
     * Secret token guarding the webcron drain endpoint. Generated at install.
     *
     * @return string
     */
    public function getCronToken()
    {
        return (string) $this->get(self::CRON_TOKEN, '');
    }

    // --- Install / uninstall --------------------------------------------

    /**
     * Seed safe defaults. Off by default: the shop keeps native search until the
     * merchant connects and provides the keys. Existing values are preserved.
     *
     * @return void
     */
    public function installDefaults()
    {
        $defaults = array(
            self::ENABLED => 0,
            self::API_URL => self::DEFAULT_API_URL,
            self::WIDGET_ENABLED => 0,
            self::BATCH_SIZE => 100,
            self::MAX_ATTEMPTS => 10,
            self::TIMEOUT => 15,
            self::BADGE_SYSTEM => 1,
            self::BADGE_CATEGORY => 1,
            self::BADGE_ATTRIBUTE => 1,
            self::BADGE_OOS_ENABLED => 1,
            self::BADGE_OFFER_ENABLED => 1,
            self::BADGE_LOW_ENABLED => 1,
            self::BADGE_LOW_THRESHOLD => 5,
            self::BADGE_NEW_ENABLED => 0,
            self::BADGE_NEW_DAYS => 30,
            self::BADGE_FEATURED_ENABLED => 0,
            self::WIZARD_STATE => self::WIZARD_PENDING,
        );
        foreach ($defaults as $key => $value) {
            if (!\Configuration::hasKey($key)) {
                \Configuration::updateValue($key, $value);
            }
        }
        if (!$this->getCronToken()) {
            \Configuration::updateValue(self::CRON_TOKEN, bin2hex(openssl_random_pseudo_bytes(16)));
        }
    }

    /**
     * Every configuration key the module owns (for uninstall cleanup).
     *
     * @return array
     */
    public static function allKeys()
    {
        return array(
            self::ENABLED, self::API_URL, self::API_KEY, self::SEARCH_API_KEY,
            self::WIDGET_ENABLED, self::DATA_SOURCE_SLUG, self::WIDGET_SNIPPET,
            self::BATCH_SIZE, self::MAX_ATTEMPTS, self::TIMEOUT,
            self::BADGE_SYSTEM, self::BADGE_CATEGORY, self::BADGE_ATTRIBUTE,
            self::BADGE_OOS_ENABLED, self::BADGE_OOS_LABEL,
            self::BADGE_OFFER_ENABLED, self::BADGE_OFFER_LABEL,
            self::BADGE_LOW_ENABLED, self::BADGE_LOW_LABEL, self::BADGE_LOW_THRESHOLD,
            self::BADGE_NEW_ENABLED, self::BADGE_NEW_LABEL, self::BADGE_NEW_DAYS,
            self::BADGE_FEATURED_ENABLED, self::BADGE_FEATURED_LABEL,
            self::WIZARD_STATE, self::CRON_TOKEN, self::FINGERPRINT,
            Crypto::SALT_KEY,
        );
    }

    /**
     * Remove all of the module's configuration.
     *
     * @return void
     */
    public function deleteAll()
    {
        foreach (self::allKeys() as $key) {
            \Configuration::deleteByName($key);
        }
    }
}
