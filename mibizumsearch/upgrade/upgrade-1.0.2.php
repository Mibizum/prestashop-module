<?php
/**
 * 1.0.2 upgrade: register the `actionWatermark` hook.
 *
 * When the merchant regenerates thumbnails (Design > Image Settings) the
 * 'home_default' derivative the index stores as image_url is rewritten, so the
 * indexed link goes stale until a reindex. Hooking actionWatermark enqueues an
 * upsert for each affected product. Fresh installs register it in install();
 * existing installs need it registered here.
 *
 * @author    Mibizum
 * @copyright Mibizum
 * @license   Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Mibizumsearch $module
 * @return bool
 */
function upgrade_module_1_0_2($module)
{
    return (bool) $module->registerHook('actionWatermark');
}
