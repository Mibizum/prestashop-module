<?php
/**
 * Logger.
 *
 * Thin wrapper over PrestaShopLogger (the back office "Logs" page) with a file
 * fallback. Never logs secret values (API keys); callers must not pass keys in
 * the context. Mirrors the Magento helper log.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Logger
{
    /** PrestaShopLogger severities. */
    const INFO = 1;
    const WARNING = 2;
    const ERROR = 3;

    /**
     * @param string $message
     * @param int    $severity One of the severity constants.
     * @param array  $context  Optional structured context. Must not contain keys.
     * @return void
     */
    public function log($message, $severity = self::INFO, array $context = array())
    {
        $text = '[mibizumsearch] ' . (string) $message;
        if (!empty($context)) {
            $text .= ' ' . @json_encode($context);
        }

        if (class_exists('PrestaShopLogger')) {
            \PrestaShopLogger::addLog($text, (int) $severity, null, 'Mibizumsearch');
            return;
        }
        // Fallback when the PrestaShop logger is unavailable (early boot, CLI).
        error_log($text);
    }

    /**
     * @param string $message
     * @param array  $context
     * @return void
     */
    public function error($message, array $context = array())
    {
        $this->log($message, self::ERROR, $context);
    }

    /**
     * @param string $message
     * @param array  $context
     * @return void
     */
    public function warning($message, array $context = array())
    {
        $this->log($message, self::WARNING, $context);
    }

    /**
     * @param string $message
     * @param array  $context
     * @return void
     */
    public function info($message, array $context = array())
    {
        $this->log($message, self::INFO, $context);
    }
}
