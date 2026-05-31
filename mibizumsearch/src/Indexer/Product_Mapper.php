<?php
/**
 * Product mapper.
 *
 * Builds the indexed document for one product in a given shop+language context.
 * Returns null when the product should not be indexed (skip rules), mirroring the
 * Magento mapper.
 *
 * Document id: PrestaShop product references are optional and not always unique,
 * so the document primary key is the product id (stable and unique within a data
 * source). The numeric product id is also the join key the search override uses,
 * and the reference travels as `sku`.
 *
 * The caller (worker) sets the shop context before mapping so prices, stock and
 * links resolve for that shop.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Indexer;

use Mibizum\PrestaShop\Config\Settings;
use Mibizum\PrestaShop\Badges\Badge_Repository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Product_Mapper
{
    /** @var Settings */
    private $settings;
    /** @var Badge_Repository|null */
    private $badges;

    /**
     * @param Settings $settings
     */
    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * @return Badge_Repository
     */
    private function badges()
    {
        if ($this->badges === null) {
            $this->badges = new Badge_Repository();
        }
        return $this->badges;
    }

    /**
     * Map a product to a document, or null to skip it.
     *
     * @param int $idProduct
     * @param int $idShop
     * @param int $idLang
     * @return array|null
     */
    public function map($idProduct, $idShop, $idLang)
    {
        $idProduct = (int) $idProduct;
        $idShop = (int) $idShop;
        $idLang = (int) $idLang;
        if ($idProduct <= 0) {
            return null;
        }

        try {
            $product = new \Product($idProduct, true, $idLang, $idShop);
            if (!\Validate::isLoadedObject($product)) {
                return null;
            }
            // Skip: inactive, not associated to this shop, or not searchable.
            if (!$product->active) {
                return null;
            }
            if (method_exists($product, 'isAssociatedToShop') && !$product->isAssociatedToShop($idShop)) {
                return null;
            }
            $visibility = isset($product->visibility) ? (string) $product->visibility : 'both';
            if ($visibility !== 'both' && $visibility !== 'search') {
                return null;
            }
            $reference = (string) $product->reference;
            $name = is_array($product->name) ? '' : (string) $product->name;
            if (trim($name) === '') {
                return null;
            }

            $priceFinal = $this->safePrice($idProduct, true);
            $priceOrig = $this->safePrice($idProduct, false);
            $inOffer = $priceFinal < $priceOrig - 0.0001;

            $stockQty = (int) \StockAvailable::getQuantityAvailableByProduct($idProduct, 0, $idShop);
            $inStock = $stockQty > 0;

            $link = new \Link();
            $url = '';
            try {
                $url = (string) $link->getProductLink($product, null, null, null, $idLang, $idShop);
            } catch (\Exception $e) {
                $url = '';
            }

            $imageUrl = $this->coverImageUrl($product, $idLang, $link);
            $categories = $this->categoryNames($idProduct, $idLang);
            $featured = $this->isFeatured($idProduct);

            $createdAt = (string) $product->date_add;
            $createdTs = $createdAt !== '' ? strtotime($createdAt) : 0;

            $doc = array(
                'id' => (string) $idProduct,
                'doc_type' => 'product',
                'product_id' => $idProduct,
                'sku' => $reference,
                'name' => $name,
                'description' => $this->stripText(is_array($product->description) ? '' : $product->description),
                'short_description' => $this->stripText(is_array($product->description_short) ? '' : $product->description_short),
                'url' => $url,
                'image_url' => $imageUrl,
                'price' => round($priceFinal, 2),
                'price_orig' => round($priceOrig, 2),
                'in_offer' => $inOffer,
                'in_stock' => $inStock,
                'stock_qty' => $stockQty,
                'featured' => $featured,
                'visibility' => $visibility,
                // Reaching here means active, associated to the shop and search
                // visible, so the document is search visible.
                'is_visible' => true,
                'created_at' => $createdTs ? date('c', $createdTs) : null,
                'created_at_ts' => $createdTs ? (int) $createdTs : null,
                'categories' => $categories,
            );

            // Badges travel inside the document. A badge error must not drop the
            // product, so it is isolated from the rest of the mapping.
            try {
                if ($this->settings->showCategoryBadges()) {
                    $nature = $this->natureBadge($idProduct);
                    if ($nature !== null) {
                        $doc['nature_badge'] = $nature;
                    }
                }
                if ($this->settings->showAttributeBadges()) {
                    $attributeBadges = $this->attributeBadges($idProduct, $idLang);
                    if (!empty($attributeBadges)) {
                        $doc['attribute_badges'] = $attributeBadges;
                    }
                }
            } catch (\Exception $e) {
                // Index the product without badges rather than skip it.
            }

            return $doc;
        } catch (\Exception $e) {
            // Never let a mapping error break the drain; skip this product.
            return null;
        }
    }

    /**
     * Resolve the single nature (category) badge for a product: the lowest
     * sort_priority among the badges whose categories the product is in.
     *
     * @param int $idProduct
     * @return array|null
     */
    private function natureBadge($idProduct)
    {
        $index = $this->badges()->natureBadgeIndex();
        if (empty($index)) {
            return null;
        }
        $categories = \Product::getProductCategories((int) $idProduct);
        if (!is_array($categories) || empty($categories)) {
            return null;
        }
        $best = null;
        foreach ($categories as $idCategory) {
            $idCategory = (int) $idCategory;
            if (isset($index[$idCategory])) {
                if ($best === null || $index[$idCategory]['sort_priority'] < $best['sort_priority']) {
                    $best = $index[$idCategory];
                }
            }
        }
        if ($best === null) {
            return null;
        }
        return $this->publicBadge($best);
    }

    /**
     * Resolve the attribute (feature) badges for a product. Each badge maps to a
     * PrestaShop feature; the product's value for that feature becomes the label
     * (or the configured fallback when the product has no value).
     *
     * @param int $idProduct
     * @param int $idLang
     * @return array
     */
    private function attributeBadges($idProduct, $idLang)
    {
        $badges = $this->badges()->attributeBadges();
        if (empty($badges)) {
            return array();
        }

        $valuesByFeature = $this->featureValues($idProduct, $idLang);
        $productCategories = null;
        $out = array();

        foreach ($badges as $badge) {
            if (!empty($badge['category_filter'])) {
                if ($productCategories === null) {
                    $cats = \Product::getProductCategories((int) $idProduct);
                    $productCategories = is_array($cats) ? array_map('intval', $cats) : array();
                }
                if (!array_intersect($productCategories, $badge['category_filter'])) {
                    continue;
                }
            }

            $idFeature = (int) $badge['id_feature'];
            $label = (isset($valuesByFeature[$idFeature]) && $valuesByFeature[$idFeature] !== '')
                ? $valuesByFeature[$idFeature]
                : (string) $badge['label_fallback'];
            if ($label === '') {
                continue;
            }

            $public = $this->publicBadge($badge);
            $public['attribute_code'] = (string) $idFeature;
            $public['label'] = $label;
            $out[] = $public;
        }

        return $out;
    }

    /**
     * Product feature values resolved to their language label, keyed by feature id.
     *
     * @param int $idProduct
     * @param int $idLang
     * @return array
     */
    private function featureValues($idProduct, $idLang)
    {
        $map = array();
        try {
            $features = \Product::getFeaturesStatic((int) $idProduct);
            if (is_array($features)) {
                foreach ($features as $feature) {
                    $idFeature = (int) $feature['id_feature'];
                    $idValue = (int) $feature['id_feature_value'];
                    if ($idValue <= 0) {
                        continue;
                    }
                    $featureValue = new \FeatureValue($idValue, (int) $idLang);
                    if (\Validate::isLoadedObject($featureValue)) {
                        $value = is_array($featureValue->value) ? '' : (string) $featureValue->value;
                        $map[$idFeature] = trim($value);
                    }
                }
            }
        } catch (\Exception $e) {
            // ignore, return whatever resolved
        }
        return $map;
    }

    /**
     * Shape a badge for the document (the visual fields the widget needs).
     *
     * @param array $badge
     * @return array
     */
    private function publicBadge($badge)
    {
        return array(
            'label' => isset($badge['label']) ? $badge['label'] : '',
            'color_hex' => $badge['color_hex'],
            'text_color_hex' => $badge['text_color_hex'],
            'icon_url' => $badge['icon_url'],
            'display_mode' => $badge['display_mode'],
            'position' => $badge['position'],
            'shape' => $badge['shape'],
        );
    }

    /**
     * Compute a product price defensively. Pricing needs a usable context (cart
     * or employee); the worker sets one up, but if anything still goes wrong we
     * return 0 rather than dropping the product from the index.
     *
     * @param int  $idProduct
     * @param bool $useReduction
     * @return float
     */
    private function safePrice($idProduct, $useReduction)
    {
        try {
            $spec = null;
            return (float) \Product::getPriceStatic(
                (int) $idProduct,
                true,
                null,
                6,
                null,
                false,
                $useReduction,
                1,
                false,
                null,
                null,
                null,
                $spec
            );
        } catch (\Exception $e) {
            return 0.0;
        }
    }

    /**
     * @param \Product $product
     * @param int      $idLang
     * @param \Link    $link
     * @return string
     */
    private function coverImageUrl($product, $idLang, $link)
    {
        try {
            $cover = \Product::getCover((int) $product->id);
            if (!$cover || !isset($cover['id_image'])) {
                return '';
            }
            $rewrite = is_array($product->link_rewrite)
                ? (isset($product->link_rewrite[$idLang]) ? $product->link_rewrite[$idLang] : '')
                : (string) $product->link_rewrite;
            return (string) $link->getImageLink($rewrite, (int) $cover['id_image'], 'home_default');
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * @param int $idProduct
     * @param int $idLang
     * @return array
     */
    private function categoryNames($idProduct, $idLang)
    {
        $names = array();
        try {
            $rows = \Product::getProductCategoriesFull($idProduct, $idLang);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (isset($row['name']) && $row['name'] !== '') {
                        $names[] = (string) $row['name'];
                    }
                }
            }
        } catch (\Exception $e) {
            // ignore
        }
        return array_values(array_unique($names));
    }

    /**
     * Best effort "featured" flag: product is in the shop home category.
     *
     * @param int $idProduct
     * @return bool
     */
    private function isFeatured($idProduct)
    {
        try {
            $home = (int) \Configuration::get('PS_HOME_CATEGORY');
            if ($home <= 0) {
                return false;
            }
            $cats = \Product::getProductCategories($idProduct);
            return is_array($cats) && in_array($home, array_map('intval', $cats), true);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Strip HTML and collapse whitespace.
     *
     * @param string $html
     * @return string
     */
    private function stripText($html)
    {
        $text = strip_tags((string) $html);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim((string) $text);
    }
}
