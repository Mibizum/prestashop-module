<?php
/**
 * Database schema for the module.
 *
 * Owns the index queue table and the badge tables:
 *   - nature (category) badges + their category links
 *   - attribute (feature) badges + their category scope links
 *   - system badge visual overrides (5 fixed kinds)
 *
 * Created on install, dropped on uninstall.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Schema
{
    const QUEUE_TABLE = 'mibizum_index_queue';
    const NATURE_TABLE = 'mibizum_nature_badge';
    const NATURE_CATEGORY_TABLE = 'mibizum_nature_badge_category';
    const ATTRIBUTE_TABLE = 'mibizum_attribute_badge';
    const ATTRIBUTE_CATEGORY_TABLE = 'mibizum_attribute_badge_category';
    const SYSTEM_TABLE = 'mibizum_system_badge';

    /** The five fixed system badge kinds. */
    public static function systemKinds()
    {
        return array('stock_out', 'stock_low', 'in_offer', 'new', 'featured');
    }

    /**
     * @param string $name
     * @return string
     */
    public static function table($name)
    {
        return _DB_PREFIX_ . $name;
    }

    /**
     * @return string
     */
    public static function queueTable()
    {
        return self::table(self::QUEUE_TABLE);
    }

    /**
     * Create the module tables and seed the system badge visuals.
     *
     * @return bool
     */
    public static function install()
    {
        $engine = _MYSQL_ENGINE_;
        $statements = array();

        $statements[] = 'CREATE TABLE IF NOT EXISTS `' . self::table(self::QUEUE_TABLE) . '` (
            `id_queue` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `operation` VARCHAR(10) NOT NULL,
            `id_product` INT UNSIGNED NOT NULL,
            `reason` VARCHAR(40) NOT NULL DEFAULT "",
            `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            `locked_at` DATETIME NULL,
            `locked_by` VARCHAR(64) NULL,
            `last_error` TEXT NULL,
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`id_queue`),
            UNIQUE KEY `product_op` (`id_product`, `operation`),
            KEY `locked_at` (`locked_at`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        $statements[] = 'CREATE TABLE IF NOT EXISTS `' . self::table(self::NATURE_TABLE) . '` (
            `id_nature_badge` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `label` VARCHAR(64) NOT NULL,
            `slug` VARCHAR(64) NOT NULL,
            `color_hex` VARCHAR(7) NOT NULL DEFAULT "#1E9C3C",
            `text_color_hex` VARCHAR(7) NULL,
            `icon_url` VARCHAR(255) NULL,
            `display_mode` VARCHAR(16) NOT NULL DEFAULT "icon_and_text",
            `position` VARCHAR(20) NOT NULL DEFAULT "bottom_left",
            `shape` VARCHAR(16) NOT NULL DEFAULT "pill",
            `sort_priority` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NULL,
            PRIMARY KEY (`id_nature_badge`),
            UNIQUE KEY `slug` (`slug`),
            KEY `active` (`active`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        $statements[] = 'CREATE TABLE IF NOT EXISTS `' . self::table(self::NATURE_CATEGORY_TABLE) . '` (
            `id_nature_badge` INT UNSIGNED NOT NULL,
            `id_category` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`id_nature_badge`, `id_category`),
            KEY `id_category` (`id_category`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        $statements[] = 'CREATE TABLE IF NOT EXISTS `' . self::table(self::ATTRIBUTE_TABLE) . '` (
            `id_attribute_badge` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_feature` INT UNSIGNED NOT NULL,
            `label_fallback` VARCHAR(64) NULL,
            `color_hex` VARCHAR(7) NOT NULL DEFAULT "#1E9C3C",
            `text_color_hex` VARCHAR(7) NULL,
            `icon_url` VARCHAR(255) NULL,
            `display_mode` VARCHAR(16) NOT NULL DEFAULT "icon_and_text",
            `position` VARCHAR(20) NOT NULL DEFAULT "top_right",
            `shape` VARCHAR(16) NOT NULL DEFAULT "pill",
            `sort_priority` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NULL,
            PRIMARY KEY (`id_attribute_badge`),
            KEY `active` (`active`),
            KEY `id_feature` (`id_feature`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        $statements[] = 'CREATE TABLE IF NOT EXISTS `' . self::table(self::ATTRIBUTE_CATEGORY_TABLE) . '` (
            `id_attribute_badge` INT UNSIGNED NOT NULL,
            `id_category` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`id_attribute_badge`, `id_category`),
            KEY `id_category` (`id_category`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        $statements[] = 'CREATE TABLE IF NOT EXISTS `' . self::table(self::SYSTEM_TABLE) . '` (
            `id_system_badge` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `kind` VARCHAR(24) NOT NULL,
            `color_hex` VARCHAR(7) NOT NULL DEFAULT "#1E9C3C",
            `text_color_hex` VARCHAR(7) NULL,
            `icon_url` VARCHAR(255) NULL,
            `display_mode` VARCHAR(16) NOT NULL DEFAULT "icon_and_text",
            `position` VARCHAR(20) NOT NULL DEFAULT "top_left",
            `shape` VARCHAR(16) NOT NULL DEFAULT "pill",
            `date_upd` DATETIME NULL,
            PRIMARY KEY (`id_system_badge`),
            UNIQUE KEY `kind` (`kind`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8;';

        $db = \Db::getInstance();
        foreach ($statements as $sql) {
            if (!$db->execute($sql)) {
                return false;
            }
        }

        self::seedSystemBadges();
        return true;
    }

    /**
     * Seed one visual row per system badge kind (idempotent).
     *
     * @return void
     */
    public static function seedSystemBadges()
    {
        $defaults = array(
            'stock_out' => array('color' => '#9E1E1E', 'position' => 'top_left'),
            'stock_low' => array('color' => '#C77700', 'position' => 'top_left'),
            'in_offer' => array('color' => '#1E9C3C', 'position' => 'top_right'),
            'new' => array('color' => '#1E5F9C', 'position' => 'top_right'),
            'featured' => array('color' => '#6A1E9C', 'position' => 'bottom_right'),
        );
        $db = \Db::getInstance();
        $table = self::table(self::SYSTEM_TABLE);
        foreach ($defaults as $kind => $cfg) {
            $exists = (int) $db->getValue('SELECT COUNT(*) FROM `' . $table . '` WHERE kind = "' . pSQL($kind) . '"');
            if ($exists === 0) {
                $db->insert(self::SYSTEM_TABLE, array(
                    'kind' => pSQL($kind),
                    'color_hex' => pSQL($cfg['color']),
                    'position' => pSQL($cfg['position']),
                    'date_upd' => date('Y-m-d H:i:s'),
                ));
            }
        }
    }

    /**
     * Drop the module tables.
     *
     * @return bool
     */
    public static function uninstall()
    {
        $db = \Db::getInstance();
        $ok = true;
        $tables = array(
            self::QUEUE_TABLE,
            self::NATURE_CATEGORY_TABLE,
            self::NATURE_TABLE,
            self::ATTRIBUTE_CATEGORY_TABLE,
            self::ATTRIBUTE_TABLE,
            self::SYSTEM_TABLE,
        );
        foreach ($tables as $name) {
            $ok = $db->execute('DROP TABLE IF EXISTS `' . self::table($name) . '`;') && $ok;
        }
        return $ok;
    }
}
