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
                Hydrator::originFor($context)
            );

            $response = $client->search($string, $limit, $offset, $settings->getDataSourceSlug($idShop, $idLang));

            $ids = Hydrator::productIds(isset($response['hits']) ? $response['hits'] : array());
            if (empty($ids)) {
                // Empty result: fall back to native search rather than show an
                // empty page (safer when the index is new or misconfigured).
                return null;
            }

            $rows = Hydrator::rows($idLang, $idShop, $ids);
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
}
