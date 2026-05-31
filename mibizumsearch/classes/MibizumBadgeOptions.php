<?php
/**
 * Shared option lists for the badge admin forms (display, position, shape).
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class MibizumBadgeOptions
{
    /**
     * @return array
     */
    public static function displayModes()
    {
        return array(
            array('id' => 'icon_and_text', 'name' => 'Icon and text'),
            array('id' => 'icon_only', 'name' => 'Icon only'),
            array('id' => 'text_only', 'name' => 'Text only'),
        );
    }

    /**
     * @return array
     */
    public static function positions()
    {
        return array(
            array('id' => 'top_left', 'name' => 'Top left'),
            array('id' => 'top_right', 'name' => 'Top right'),
            array('id' => 'bottom_left', 'name' => 'Bottom left'),
            array('id' => 'bottom_right', 'name' => 'Bottom right'),
        );
    }

    /**
     * @return array
     */
    public static function shapes()
    {
        return array(
            array('id' => 'pill', 'name' => 'Pill'),
            array('id' => 'circle', 'name' => 'Circle'),
            array('id' => 'square_rounded', 'name' => 'Rounded square'),
        );
    }
}
