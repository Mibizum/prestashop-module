<?php
/**
 * Bridge between the legacy Search override (PrestaShop 1.6) and the Mibizum
 * engine.
 *
 * PrestaShop 1.6 has no product search provider, so search is served by
 * overriding the static Search::find. That override stays tiny and delegates
 * here. This class loads the module's namespaced code on demand (the override
 * runs in a front controller context where the module may not be instantiated),
 * calls the engine and hydrates the rows in the native Search::find shape.
 *
 * Fallback is automatic and total: run() returns null on a disabled connection,
 * a missing search key, an empty query, any error, or an empty engine result.
 * A null tells the override to defer to the native parent::find, so the shop
 * keeps working no matter what.
 *
 * Lives in the global namespace (like the other classes/ helpers) so the
 * override can reach it without namespace juggling.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class MibizumLegacySearch
{
    /**
     * Serve a search from the engine, or null to fall back to native search.
     *
     * @param int          $idLang
     * @param string       $expr        The raw search expression.
     * @param int          $pageNumber  1 based page.
     * @param int          $pageSize    Results per page.
     * @param Context|null $context
     * @return array|null  array('total' => int, 'result' => array) or null.
     */
    public static function run($idLang, $expr, $pageNumber, $pageSize, $context = null)
    {
        try {
            require_once dirname(__FILE__) . '/../src/autoload.php';

            if (!class_exists('Mibizum\\PrestaShop\\Config\\Settings')) {
                return null;
            }

            $expr = trim((string) $expr);
            if ($expr === '') {
                return null;
            }

            if ($context === null) {
                $context = Context::getContext();
            }
            $idShop = (int) $context->shop->id;
            $idLang = (int) $idLang;

            $settings = new Mibizum\PrestaShop\Config\Settings();
            if (!$settings->isSearchEnabled($idShop)) {
                return null;
            }

            $perPage = max(1, (int) $pageSize);
            $page = max(1, (int) $pageNumber);
            $limit = min($perPage, Mibizum\PrestaShop\Http\Search_Client::MAX_LIMIT);
            $offset = ($page - 1) * $perPage;

            $client = new Mibizum\PrestaShop\Http\Search_Client(
                $settings->getApiUrl($idShop),
                $settings->getSearchKey($idShop),
                $settings->getTimeoutSeconds(),
                Mibizum\PrestaShop\Search\Hydrator::originFor($context)
            );

            $response = $client->search($expr, $limit, $offset, $settings->getDataSourceSlug($idShop, $idLang));

            $hits = isset($response['hits']) ? $response['hits'] : array();
            $ids = Mibizum\PrestaShop\Search\Hydrator::productIds($hits);
            if (empty($ids)) {
                return null;
            }

            $rows = Mibizum\PrestaShop\Search\Hydrator::rows($idLang, $idShop, $ids);
            if (empty($rows)) {
                return null;
            }

            return array(
                'total' => isset($response['totalHits']) ? (int) $response['totalHits'] : count($rows),
                'result' => $rows,
            );
        } catch (Exception $e) {
            return null;
        }
    }
}
