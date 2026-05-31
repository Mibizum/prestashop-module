<?php
/**
 * Dependency free PSR-4 autoloader for the Mibizum\PrestaShop namespace.
 *
 * Mibizum\PrestaShop\Indexer\Queue  ->  src/Indexer/Queue.php
 *
 * The module ships without Composer so the .zip has no runtime dependencies and
 * installs the same way on PrestaShop 1.6, 1.7 and 8.x.
 *
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

spl_autoload_register(function ($class) {
    $prefix = 'Mibizum\\PrestaShop\\';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative = substr($class, $len);
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require $path;
    }
});
