<?php
/**
 * Shared search hydration for every PrestaShop version.
 *
 * Turns the engine hits into the product rows PrestaShop expects, mirroring the
 * native Search::find assembly so the theme renders identical tiles. It is used
 * by both the 1.7 / 8.x product search provider and the 1.6 legacy Search
 * override, so it deliberately references only core classes that exist on every
 * supported version (no ProductSearchProviderInterface, no 1.7 only types). That
 * keeps this file safe to load on PrestaShop 1.6.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Search;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Hydrator
{
    /**
     * Extract ordered, unique, positive product ids from the engine hits.
     *
     * @param array $hits
     * @return array
     */
    public static function productIds(array $hits)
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
     * native Search::find assembly. Returns rows already passed through
     * Product::getProductsProperties, ready for the theme.
     *
     * @param int   $idLang
     * @param int   $idShop
     * @param array $ids
     * @return array
     */
    public static function rows($idLang, $idShop, array $ids)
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
     * Best effort Origin header value for the engine call.
     *
     * @param \Context $context
     * @return string|null
     */
    public static function originFor($context)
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
