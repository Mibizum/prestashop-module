<?php
/**
 * Attribute (feature) badge ObjectModel.
 *
 * Each badge maps to a PrestaShop feature. The product's value for that feature
 * becomes the badge label (or the fallback when the product has no value). An
 * optional category filter limits the badge to products in those categories.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class MibizumAttributeBadge extends ObjectModel
{
    /** @var int */
    public $id_attribute_badge;
    /** @var int */
    public $id_feature;
    /** @var string */
    public $label_fallback;
    /** @var string */
    public $color_hex = '#1E9C3C';
    /** @var string */
    public $text_color_hex;
    /** @var string */
    public $icon_url;
    /** @var string */
    public $display_mode = 'icon_and_text';
    /** @var string */
    public $position = 'top_right';
    /** @var string */
    public $shape = 'pill';
    /** @var int */
    public $sort_priority = 100;
    /** @var bool */
    public $active = true;
    /** @var string */
    public $date_add;
    /** @var string */
    public $date_upd;

    public static $definition = array(
        'table' => 'mibizum_attribute_badge',
        'primary' => 'id_attribute_badge',
        'fields' => array(
            'id_feature' => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true),
            'label_fallback' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 64),
            'color_hex' => array('type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 7),
            'text_color_hex' => array('type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 7),
            'icon_url' => array('type' => self::TYPE_STRING, 'validate' => 'isUrl', 'size' => 255),
            'display_mode' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 16),
            'position' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 20),
            'shape' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 16),
            'sort_priority' => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'),
            'active' => array('type' => self::TYPE_BOOL, 'validate' => 'isBool'),
            'date_add' => array('type' => self::TYPE_DATE, 'validate' => 'isDate'),
            'date_upd' => array('type' => self::TYPE_DATE, 'validate' => 'isDate'),
        ),
    );

    /**
     * @return array
     */
    public function getCategoryIds()
    {
        if (!$this->id) {
            return array();
        }
        $rows = Db::getInstance()->executeS(
            'SELECT id_category FROM `' . _DB_PREFIX_ . 'mibizum_attribute_badge_category` WHERE id_attribute_badge = ' . (int) $this->id
        );
        $ids = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $ids[] = (int) $row['id_category'];
            }
        }
        return $ids;
    }

    /**
     * @param array $categoryIds
     * @return void
     */
    public function setCategoryIds(array $categoryIds)
    {
        if (!$this->id) {
            return;
        }
        $db = Db::getInstance();
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'mibizum_attribute_badge_category` WHERE id_attribute_badge = ' . (int) $this->id);
        foreach (array_unique(array_map('intval', $categoryIds)) as $idCategory) {
            if ($idCategory > 0) {
                $db->insert('mibizum_attribute_badge_category', array(
                    'id_attribute_badge' => (int) $this->id,
                    'id_category' => $idCategory,
                ));
            }
        }
    }

    /**
     * @return bool
     */
    public function delete()
    {
        if ($this->id) {
            Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'mibizum_attribute_badge_category` WHERE id_attribute_badge = ' . (int) $this->id);
        }
        return parent::delete();
    }
}
