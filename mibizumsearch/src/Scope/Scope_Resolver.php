<?php
/**
 * Scope resolver.
 *
 * PrestaShop is natively multishop and multilang. Each shop+language pair maps to
 * one Mibizum data source. This resolver lists the connected destinations across
 * all shops and languages, deduplicated by destination signature (API URL + key +
 * slug): two scopes that share the same signature are literally the same data
 * source, so the product is mapped and pushed once for them.
 *
 * A merchant separates languages by giving each one a distinct data source slug
 * (the configuration form has a per-language slug field). If two languages share
 * the same slug and key, they intentionally point at the same data source.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Scope;

use Mibizum\PrestaShop\Config\Settings;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Scope_Resolver
{
    /** @var Settings */
    private $settings;

    /**
     * @param Settings $settings
     */
    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Connected destinations, deduplicated by signature. Each entry:
     *   array(
     *     'sig'    => string,
     *     'apiUrl' => string,
     *     'apiKey' => string,
     *     'slug'   => string|null,
     *     'idShop' => int,   // representative scope, used for mapping context
     *     'idLang' => int,
     *   )
     *
     * @return array
     */
    public function connectedDestinations()
    {
        $destinations = array();
        $seen = array();

        foreach ($this->shopIds() as $idShop) {
            $idShop = (int) $idShop;
            if (!$this->settings->isEnabled($idShop)) {
                continue;
            }
            $apiUrl = $this->settings->getApiUrl($idShop);
            $apiKey = $this->settings->getIndexerKey($idShop);
            if ($apiKey === '') {
                continue;
            }
            foreach ($this->langIds($idShop) as $idLang) {
                $idLang = (int) $idLang;
                $slug = $this->settings->getDataSourceSlug($idShop, $idLang);
                $sig = md5($apiUrl . '|' . $apiKey . '|' . (string) $slug);
                if (isset($seen[$sig])) {
                    continue;
                }
                $seen[$sig] = true;
                $destinations[] = array(
                    'sig' => $sig,
                    'apiUrl' => $apiUrl,
                    'apiKey' => $apiKey,
                    'slug' => $slug,
                    'idShop' => $idShop,
                    'idLang' => $idLang,
                );
            }
        }

        return $destinations;
    }

    /**
     * @return bool
     */
    public function hasAnyDestination()
    {
        $destinations = $this->connectedDestinations();
        return !empty($destinations);
    }

    /**
     * @return array Shop ids.
     */
    private function shopIds()
    {
        if (class_exists('Shop')) {
            $ids = \Shop::getShops(true, null, true);
            if (is_array($ids) && !empty($ids)) {
                return $ids;
            }
        }
        return array((int) \Configuration::get('PS_SHOP_DEFAULT'));
    }

    /**
     * @param int $idShop
     * @return array Active language ids in that shop.
     */
    private function langIds($idShop)
    {
        $ids = array();
        $langs = \Language::getLanguages(true, $idShop);
        if (is_array($langs)) {
            foreach ($langs as $lang) {
                $ids[] = (int) $lang['id_lang'];
            }
        }
        if (empty($ids)) {
            $ids[] = (int) \Configuration::get('PS_LANG_DEFAULT');
        }
        return $ids;
    }
}
