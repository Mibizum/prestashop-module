<?php
/**
 * Secret storage helper.
 *
 * PrestaShop has no built-in encrypted configuration store, so the API keys are
 * encrypted at rest with AES-256-CBC plus an HMAC-SHA256 (encrypt then MAC). The
 * key material is derived from the shop secret `_COOKIE_KEY_` when available, and
 * from a per-install random salt otherwise.
 *
 * This is hardening, not absolute secrecy: a dump of both the database AND the
 * shop secret defeats it. The indexer key is the sensitive one (write scope); the
 * search key is read scope and also travels in the public widget snippet by
 * design.
 *
 * Tokens carry a version prefix, so a value stored in cleartext by mistake is
 * tolerated (returned as is), mirroring the Magento helper.
 *
 * AES-256-CBC (not GCM) and openssl_random_pseudo_bytes (not random_bytes) keep
 * this working on the PrestaShop 1.6 PHP floor (5.6) through PHP 8.x.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Crypto
{
    const CIPHER = 'aes-256-cbc';
    const PREFIX = 'v1:';
    const MAC_LEN = 32;

    /** Configuration key holding the per-install fallback salt. */
    const SALT_KEY = 'MIBIZUM_CRYPT_SALT';

    /**
     * Encrypt a cleartext secret into a base64 token (prefix + iv + mac + ct).
     *
     * @param string $plain
     * @return string '' for empty input.
     */
    public static function encrypt($plain)
    {
        $plain = (string) $plain;
        if ($plain === '') {
            return '';
        }
        if (!function_exists('openssl_encrypt')) {
            // Last resort: store reversibly encoded so it is not human readable.
            return self::PREFIX . 'b64:' . base64_encode($plain);
        }

        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        $iv = openssl_random_pseudo_bytes($ivLen);
        $cipher = openssl_encrypt($plain, self::CIPHER, self::encKey(), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            return '';
        }
        $mac = hash_hmac('sha256', $iv . $cipher, self::macKey(), true);

        return self::PREFIX . base64_encode($iv . $mac . $cipher);
    }

    /**
     * Decrypt a token produced by encrypt(). Returns '' on any failure so the
     * caller treats it as "not configured" rather than throwing. A value without
     * our prefix is assumed to be cleartext and returned as is.
     *
     * @param string $token
     * @return string
     */
    public static function decrypt($token)
    {
        $token = (string) $token;
        if ($token === '') {
            return '';
        }
        if (strpos($token, self::PREFIX) !== 0) {
            return $token; // tolerate cleartext stored by mistake.
        }
        $payload = substr($token, strlen(self::PREFIX));

        if (strpos($payload, 'b64:') === 0) {
            $decoded = base64_decode(substr($payload, 4), true);
            return $decoded === false ? '' : $decoded;
        }
        if (!function_exists('openssl_decrypt')) {
            return '';
        }

        $raw = base64_decode($payload, true);
        if ($raw === false) {
            return '';
        }
        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        if (strlen($raw) < $ivLen + self::MAC_LEN + 1) {
            return '';
        }
        $iv = substr($raw, 0, $ivLen);
        $mac = substr($raw, $ivLen, self::MAC_LEN);
        $cipher = substr($raw, $ivLen + self::MAC_LEN);

        $expected = hash_hmac('sha256', $iv . $cipher, self::macKey(), true);
        if (!hash_equals($expected, $mac)) {
            return '';
        }

        $plain = openssl_decrypt($cipher, self::CIPHER, self::encKey(), OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }

    /**
     * 32 byte key for the cipher.
     *
     * @return string
     */
    private static function encKey()
    {
        return hash('sha256', 'enc:' . self::material(), true);
    }

    /**
     * 32 byte key for the MAC (domain separated from the cipher key).
     *
     * @return string
     */
    private static function macKey()
    {
        return hash('sha256', 'mac:' . self::material(), true);
    }

    /**
     * Key derivation material. Prefers the shop secret; falls back to a per
     * install random salt stored in configuration.
     *
     * @return string
     */
    private static function material()
    {
        if (defined('_COOKIE_KEY_') && _COOKIE_KEY_ !== '') {
            return _COOKIE_KEY_;
        }
        $salt = \Configuration::get(self::SALT_KEY);
        if ($salt === false || $salt === null || $salt === '') {
            $salt = bin2hex(openssl_random_pseudo_bytes(32));
            \Configuration::updateValue(self::SALT_KEY, $salt);
        }
        return $salt;
    }
}
