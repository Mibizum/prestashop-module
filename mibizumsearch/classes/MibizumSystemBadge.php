<?php
/**
 * System badge visual ObjectModel.
 *
 * One row per fixed kind (stock_out, stock_low, in_offer, new, featured). Holds
 * only the look (color, shape, position, icon). The behavior (enabled, label,
 * threshold, days) lives in the module configuration. Rows are seeded on install
 * and only edited, never added or deleted, from the admin.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class MibizumSystemBadge extends ObjectModel
{
    /** @var int */
    public $id_system_badge;
    /** @var string */
    public $kind;
    /** @var string */
    public $color_hex = '#1E9C3C';
    /** @var string */
    public $text_color_hex;
    /** @var string */
    public $icon_url;
    /** @var string */
    public $display_mode = 'icon_and_text';
    /** @var string */
    public $position = 'top_left';
    /** @var string */
    public $shape = 'pill';
    /** @var string */
    public $date_upd;

    public static $definition = array(
        'table' => 'mibizum_system_badge',
        'primary' => 'id_system_badge',
        'fields' => array(
            'kind' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 24),
            'color_hex' => array('type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 7),
            'text_color_hex' => array('type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 7),
            'icon_url' => array('type' => self::TYPE_STRING, 'validate' => 'isUrl', 'size' => 255),
            'display_mode' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 16),
            'position' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 20),
            'shape' => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 16),
            'date_upd' => array('type' => self::TYPE_DATE, 'validate' => 'isDate'),
        ),
    );
}
