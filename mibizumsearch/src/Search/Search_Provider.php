<?php
/**
 * Search results provider for PrestaShop 1.7 and 8.x.
 *
 * Implements the core ProductSearchProviderInterface, returned from the module's
 * productSearchProvider hook for search queries. It fetches the matching product
 * ids from the Mibizum engine, hydrates them into the product rows PrestaShop
 * expects (mirroring the native Search::find assembly so the product tiles render
 * the same), and returns them in the engine ranking.
 *
 * Fallback is automatic and total: the factory does ALL the risky work (engine
 * call and hydration) and returns null on any error, on a timeout, on an empty
 * query, or when the engine returns nothing. A null from the hook tells
 * PrestaShop to use the next provider, which is the native search. runQuery only
 * returns the result that was already built, so it can never fail mid render.
 *
 * This file is only ever loaded on PrestaShop 1.7+ (the hook does not fire on 1.6,
 * and the module guards on the interface), so referencing the core search classes
 * here is safe.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Search;

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Http\Search_Client;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchContext;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Search_Provider implements ProductSearchProviderInterface
{
    /** @var ProductSearchResult */
    private $result;

    /**
     * @param ProductSearchResult $result A fully built result.
     */
    public function __construct(ProductSearchResult $result)
    {
        $this->result = $result;
    }

    /**
     * Build a provider for the given search query, or null to fall back to the
     * native search. Performs the engine call and the row hydration; any failure
     * returns null.
     *
     * @param ProductSearchQuery $query
     * @param Settings           $settings
     * @param object|null        $logger
     * @return Search_Provider|null
     */
    public static function create($query, $settings, $logger = null)
    {
        try {
            $string = trim((string) $query->getSearchString());
            if ($string === '') {
                return null; // not a search (category listing etc.)
            }

            $context = \Context::getContext();
            $idShop = (int) $context->shop->id;
            $idLang = (int) $context->language->id;

            if (!$settings->isSearchEnabled($idShop)) {
                return null;
            }

            $perPage = max(1, (int) $query->getResultsPerPage());
            $page = max(1, (int) $query->getPage());
            $limit = min($perPage, Search_Client::MAX_LIMIT);
            $offset = ($page - 1) * $perPage;

            $client = new Search_Client(
                $settings->getApiUrl($idShop),
                $settings->getSearchKey($idShop),
                $settings->getTimeoutSeconds(),
                self::originFor($context)
            );

            $response = $client->search($string, $limit, $offset, $settings->getDataSourceSlug($idShop, $idLang));

            $ids = self::productIds(isset($response['hits']) ? $response['hits'] : array());
            if (empty($ids)) {
                // Empty result: fall back to native search rather than show an
                // empty page (safer when the index is new or misconfigured).
                return null;
            }

            $rows = self::hydrate($idLang, $idShop, $ids);
            if (empty($rows)) {
                return null; // ids are stale in the catalog; let native handle it.
            }

            $result = new ProductSearchResult();
            $result->setProducts($rows);
            $result->setTotalProductsCount((int) $response['totalHits']);

            return new self($result);
        } catch (\Exception $e) {
            if (is_object($logger) && method_exists($logger, 'warning')) {
                $logger->warning('search provider fell back to native: ' . $e->getMessage());
            }
            return null;
        }
    }

    /**
     * {@inheritdoc}
     *
     * @param ProductSearchContext $context
     * @param ProductSearchQuery   $query
     * @return ProductSearchResult
     */
    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        return $this->result;
    }

    /**
     * Extract ordered, unique, positive product ids from the engine hits.
     *
     * @param array $hits
     * @return array
     */
    private static function productIds(array $hits)
    {
        $ids = array();
        $seen = array();
        foreach ($hits as $hit) {
            $id = 0;
            if (isset($hit['product_id'])) {
                $id = (int) $hit['product_id'];
            } elseif (isset($hit['id']) && is_numeric($hit['id'])) {
                $id = (int) $hit['id'];
            }
            if ($id > 0 && !isset($seen[$id])) {
                $seen[$id] = true;
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Build the product rows for the given ids, in that order, mirroring the
     * native Search::find assembly so the theme renders identical tiles.
     *
     * @param int   $idLang
     * @param int   $idShop
     * @param array $ids
     * @return array
     */
    private static function hydrate($idLang, $idShop, array $ids)
    {
        $idLang = (int) $idLang;
        $idShop = (int) $idShop;
        $idList = implode(',', array_map('intval', $ids));
        if ($idList === '') {
            return array();
        }

        $newDays = \Validate::isUnsignedInt(\Configuration::get('PS_NB_DAYS_NEW_PRODUCT'))
            ? (int) \Configuration::get('PS_NB_DAYS_NEW_PRODUCT')
            : 20;
        $hasCombinations = \Combination::isFeatureActive();

        $sql = 'SELECT p.*, product_shop.*, stock.out_of_stock, IFNULL(stock.quantity, 0) AS quantity,
                pl.`description_short`, pl.`available_now`, pl.`available_later`, pl.`link_rewrite`, pl.`name`,
                image_shop.`id_image` id_image, il.`legend`, m.`name` manufacturer_name,
                DATEDIFF(p.`date_add`, DATE_SUB("' . date('Y-m-d') . ' 00:00:00", INTERVAL ' . $newDays . ' DAY)) > 0 new'
            . ($hasCombinations
                ? ', product_attribute_shop.minimal_quantity AS product_attribute_minimal_quantity, IFNULL(product_attribute_shop.`id_product_attribute`, 0) id_product_attribute'
                : '') . '
            FROM `' . _DB_PREFIX_ . 'product` p
            ' . \Shop::addSqlAssociation('product', 'p') . '
            INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (
                p.`id_product` = pl.`id_product`
                AND pl.`id_lang` = ' . $idLang . \Shop::addSqlRestrictionOnLang('pl') . '
            )
            ' . ($hasCombinations
                ? 'LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute_shop` product_attribute_shop
                    ON (p.`id_product` = product_attribute_shop.`id_product` AND product_attribute_shop.`default_on` = 1 AND product_attribute_shop.id_shop = ' . $idShop . ')'
                : '') . '
            ' . \Product::sqlStock('p', 0) . '
            LEFT JOIN `' . _DB_PREFIX_ . 'manufacturer` m ON m.`id_manufacturer` = p.`id_manufacturer`
            LEFT JOIN `' . _DB_PREFIX_ . 'image_shop` image_shop
                ON (image_shop.`id_product` = p.`id_product` AND image_shop.cover = 1 AND image_shop.id_shop = ' . $idShop . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'image_lang` il ON (image_shop.`id_image` = il.`id_image` AND il.`id_lang` = ' . $idLang . ')
            WHERE p.`id_product` IN (' . $idList . ')
            GROUP BY product_shop.id_product
            ORDER BY FIELD(p.id_product, ' . $idList . ')';

        $rows = \Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS($sql, true, false);
        if (!$rows) {
            return array();
        }
        return \Product::getProductsProperties($idLang, $rows);
    }

    /**
     * @param \Context $context
     * @return string|null
     */
    private static function originFor($context)
    {
        try {
            $host = \Tools::getShopDomain(false, true);
            if ($host) {
                return 'https://' . $host;
            }
        } catch (\Exception $e) {
            // ignore
        }
        return null;
    }
}
