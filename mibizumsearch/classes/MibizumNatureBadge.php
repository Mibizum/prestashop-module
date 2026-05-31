<?php
/**
 * Nature (category) badge ObjectModel.
 *
 * One badge per "nature" (a label with a look) linked to one or more catalog
 * categories. A product gets the badge of the lowest sort_priority among the
 * badges whose categories it belongs to. The category links live in the bridge
 * table and are managed by the admin controller.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class MibizumNatureBadge extends ObjectModel
{
    /** @var int */
    public $id_nature_badge;
    /** @var string */
    public $label;
    /** @var string */
    public $slug;
    /** @var string */
    public $color_hex = '#1E9C3C';
    /** @var string */
    public $text_color_hex;
    /** @var string */
    public $icon_url;
    /** @var string */
    public $display_mode = 'icon_and_text';
    /** @var string */
    public $position = 'bottom_left';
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
        'table' => 'mibizum_nature_badge',
        'primary' => 'id_nature_badge',
        'fields' => array(
            'label' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 64),
            'slug' => array('type' => self::TYPE_STRING, 'validate' => 'isLinkRewrite', 'required' => true, 'size' => 64),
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
     * Category ids linked to this badge.
     *
     * @return array
     */
    public function getCategoryIds()
    {
        if (!$this->id) {
            return array();
        }
        $rows = Db::getInstance()->executeS(
            'SELECT id_category FROM `' . _DB_PREFIX_ . 'mibizum_nature_badge_category` WHERE id_nature_badge = ' . (int) $this->id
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
     * Replace the category links for this badge.
     *
     * @param array $categoryIds
     * @return void
     */
    public function setCategoryIds(array $categoryIds)
    {
        if (!$this->id) {
            return;
        }
        $db = Db::getInstance();
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'mibizum_nature_badge_category` WHERE id_nature_badge = ' . (int) $this->id);
        foreach (array_unique(array_map('intval', $categoryIds)) as $idCategory) {
            if ($idCategory > 0) {
                $db->insert('mibizum_nature_badge_category', array(
                    'id_nature_badge' => (int) $this->id,
                    'id_category' => $idCategory,
                ));
            }
        }
    }

    /**
     * Remove category links when the badge is deleted.
     *
     * @return bool
     */
    public function delete()
    {
        if ($this->id) {
            Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'mibizum_nature_badge_category` WHERE id_nature_badge = ' . (int) $this->id);
        }
        return parent::delete();
    }
}
