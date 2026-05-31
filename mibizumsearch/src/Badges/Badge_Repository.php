<?php
/**
 * Badge repository.
 *
 * Loads the configured badges so the mapper can attach them to a product
 * document. Two kinds travel in the document:
 *   - nature (category) badge: at most one per product, the lowest sort_priority
 *     among the badges whose categories the product belongs to.
 *   - attribute (feature) badges: zero or more, one per configured feature whose
 *     value becomes the label.
 *
 * Results are cached per request (a full reindex maps thousands of products).
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Badges;

use Mibizum\PrestaShop\Install\Schema;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Badge_Repository
{
    /** @var array|null */
    private $natureIndex = null;
    /** @var array|null */
    private $attributeBadges = null;

    /**
     * Map of category id to the best matching nature badge (lowest sort_priority).
     *
     * @return array
     */
    public function natureBadgeIndex()
    {
        if ($this->natureIndex !== null) {
            return $this->natureIndex;
        }
        $index = array();
        $rows = \Db::getInstance()->executeS(
            'SELECT b.*, l.id_category FROM `' . Schema::table(Schema::NATURE_TABLE) . '` b '
            . 'INNER JOIN `' . Schema::table(Schema::NATURE_CATEGORY_TABLE) . '` l '
            . 'ON l.id_nature_badge = b.id_nature_badge WHERE b.active = 1'
        );
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $cid = (int) $row['id_category'];
                $priority = (int) $row['sort_priority'];
                if (!isset($index[$cid]) || $priority < (int) $index[$cid]['sort_priority']) {
                    $index[$cid] = $this->visual($row);
                }
            }
        }
        $this->natureIndex = $index;
        return $index;
    }

    /**
     * Active attribute badges, ordered by priority, each with its category filter.
     *
     * @return array
     */
    public function attributeBadges()
    {
        if ($this->attributeBadges !== null) {
            return $this->attributeBadges;
        }
        $list = array();
        $db = \Db::getInstance();
        $rows = $db->executeS(
            'SELECT * FROM `' . Schema::table(Schema::ATTRIBUTE_TABLE) . '` WHERE active = 1 ORDER BY sort_priority ASC'
        );
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $id = (int) $row['id_attribute_badge'];
                $catRows = $db->executeS(
                    'SELECT id_category FROM `' . Schema::table(Schema::ATTRIBUTE_CATEGORY_TABLE) . '` WHERE id_attribute_badge = ' . $id
                );
                $categoryFilter = array();
                if (is_array($catRows)) {
                    foreach ($catRows as $catRow) {
                        $categoryFilter[] = (int) $catRow['id_category'];
                    }
                }
                $badge = $this->visual($row);
                $badge['id_feature'] = (int) $row['id_feature'];
                $badge['label_fallback'] = isset($row['label_fallback']) ? (string) $row['label_fallback'] : '';
                $badge['category_filter'] = $categoryFilter;
                $list[] = $badge;
            }
        }
        $this->attributeBadges = $list;
        return $list;
    }

    /**
     * Extract the shared visual fields from a badge row.
     *
     * @param array $row
     * @return array
     */
    private function visual($row)
    {
        return array(
            'label' => isset($row['label']) ? (string) $row['label'] : '',
            'color_hex' => isset($row['color_hex']) ? (string) $row['color_hex'] : '#1E9C3C',
            'text_color_hex' => (isset($row['text_color_hex']) && $row['text_color_hex'] !== '') ? (string) $row['text_color_hex'] : null,
            'icon_url' => (isset($row['icon_url']) && $row['icon_url'] !== '') ? (string) $row['icon_url'] : null,
            'display_mode' => isset($row['display_mode']) ? (string) $row['display_mode'] : 'icon_and_text',
            'position' => isset($row['position']) ? (string) $row['position'] : 'top_left',
            'shape' => isset($row['shape']) ? (string) $row['shape'] : 'pill',
            'sort_priority' => isset($row['sort_priority']) ? (int) $row['sort_priority'] : 100,
        );
    }
}
