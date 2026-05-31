<?php
/**
 * Legacy search override for PrestaShop 1.6.
 *
 * PrestaShop 1.6 has no product search provider (that arrived in 1.7), so the
 * Mibizum engine is wired in by overriding the static Search::find that the
 * core SearchController calls. This override is installed only on 1.6 (the
 * module skips installOverrides on 1.7+, where the productSearchProvider hook
 * serves search instead).
 *
 * It stays intentionally tiny and safe: only the full results page (non ajax)
 * is considered, the work is delegated to MibizumLegacySearch::run, and any
 * null, error, or non array reply falls straight through to the native
 * parent::find. The shop never breaks; with the connection off it is a no-op.
 *
 * @license MIT
 */

class Search extends SearchCore
{
    /**
     * @param int          $id_lang
     * @param string       $expr
     * @param int          $page_number
     * @param int          $page_size
     * @param string       $order_by
     * @param string       $order_way
     * @param bool         $ajax
     * @param bool         $use_cookie
     * @param Context|null $context
     * @return array
     */
    public static function find($id_lang, $expr, $page_number = 1, $page_size = 1, $order_by = 'position', $order_way = 'desc', $ajax = false, $use_cookie = true, Context $context = null)
    {
        if (!$ajax && defined('_PS_MODULE_DIR_')) {
            $bridge = _PS_MODULE_DIR_ . 'mibizumsearch/classes/MibizumLegacySearch.php';
            if (is_file($bridge)) {
                require_once $bridge;
                $engine = MibizumLegacySearch::run($id_lang, $expr, $page_number, $page_size, $context);
                if (is_array($engine)) {
                    return $engine;
                }
            }
        }

        return parent::find($id_lang, $expr, $page_number, $page_size, $order_by, $order_way, $ajax, $use_cookie, $context);
    }
}
