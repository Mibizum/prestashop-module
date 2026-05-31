<?php
/**
 * HTTP client against the Mibizum index API.
 *
 * Mirrors the Magento adapter: there is no direct engine access, everything goes
 * through the SaaS index endpoints with the INDEXER key (write scope).
 *
 *   indexDocuments(array $documents, $source)  ->  POST   /api/v1/index
 *   deleteDocuments(array $ids, $source)       ->  DELETE /api/v1/index/{id} (per id)
 *
 * Idempotent upsert by document `id`. The backend caps a POST at 500 documents;
 * the worker splits before calling. There is no batch delete in v1, so deletes
 * iterate.
 *
 * The credentials (URL, key, timeout) are passed in by the worker, which resolves
 * them per destination so one product can fan out to several shop+language data
 * sources.
 *
 * Dependency free (native cURL) and PHP 5.6 through 8.x compatible.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Http;

use Mibizum\PrestaShop\Support\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Index_Client
{
    const MAX_BATCH_SIZE = 500;
    const USER_AGENT = 'Mibizum-Search-PrestaShop/0.1.0';

    /** @var string */
    private $apiUrl;
    /** @var string */
    private $apiKey;
    /** @var int */
    private $timeout;
    /** @var Logger|null */
    private $logger;

    /**
     * @param string      $apiUrl  Base URL, no trailing slash.
     * @param string      $apiKey  Indexer key (write scope).
     * @param int         $timeout Seconds.
     * @param Logger|null $logger
     */
    public function __construct($apiUrl, $apiKey, $timeout, $logger = null)
    {
        $this->apiUrl = rtrim((string) $apiUrl, '/');
        $this->apiKey = (string) $apiKey;
        $this->timeout = (int) $timeout > 0 ? (int) $timeout : 15;
        $this->logger = $logger;
    }

    /**
     * Publish documents (idempotent upsert by `id`).
     *
     * @param array       $documents Each a JSON-serializable array with an `id`.
     * @param string|null $source    Data source slug.
     * @return array {accepted, taskUid}
     * @throws \Exception on HTTP != 2xx, network failure, or oversized batch.
     */
    public function indexDocuments(array $documents, $source = null)
    {
        if (empty($documents)) {
            return array('accepted' => 0, 'taskUid' => null);
        }
        if (count($documents) > self::MAX_BATCH_SIZE) {
            throw new \Exception(sprintf(
                'indexDocuments: batch too large (%d > %d), the caller must split it.',
                count($documents),
                self::MAX_BATCH_SIZE
            ));
        }

        $payload = array('documents' => array_values($documents));
        if ($source) {
            $payload['source'] = $source;
        }

        $res = $this->request('POST', $this->apiUrl . '/api/v1/index', json_encode($payload));
        $code = $res[0];
        $body = $res[1];

        if ($code === 200 || $code === 202) {
            $json = json_decode((string) $body, true);
            return array(
                'accepted' => isset($json['accepted']) ? (int) $json['accepted'] : count($documents),
                'taskUid' => isset($json['taskUid']) ? $json['taskUid'] : null,
            );
        }

        throw new \Exception(sprintf(
            'indexDocuments: backend responded HTTP %d - %s',
            $code,
            substr((string) $body, 0, 300)
        ));
    }

    /**
     * Delete documents by id. Idempotent (deleting a missing id does not fail).
     * Returns the number of successful deletes. Throws only if ALL fail, so the
     * queue retries the batch with backoff.
     *
     * @param array       $ids
     * @param string|null $source
     * @return int
     * @throws \Exception if every delete fails.
     */
    public function deleteDocuments(array $ids, $source = null)
    {
        if (empty($ids)) {
            return 0;
        }

        $ok = 0;
        $errors = array();
        foreach ($ids as $id) {
            $idStr = (string) $id;
            if ($idStr === '') {
                continue;
            }
            $url = $this->apiUrl . '/api/v1/index/' . rawurlencode($idStr);
            if ($source) {
                $url .= '?source=' . rawurlencode($source);
            }
            try {
                $res = $this->request('DELETE', $url, null);
                if ($res[0] === 200 || $res[0] === 202 || $res[0] === 404) {
                    $ok++;
                } else {
                    $errors[] = 'id=' . $idStr . ': HTTP ' . $res[0];
                }
            } catch (\Exception $e) {
                $errors[] = 'id=' . $idStr . ': ' . $e->getMessage();
            }
        }

        if ($ok === 0 && !empty($errors)) {
            throw new \Exception('deleteDocuments: ALL failed - ' . implode(' | ', array_slice($errors, 0, 5)));
        }
        if (!empty($errors) && $this->logger) {
            $this->logger->warning('deleteDocuments: ' . $ok . ' ok, ' . count($errors) . ' failed');
        }
        return $ok;
    }

    /**
     * Make a request. Returns [code, body]. Throws on a NETWORK error only; the
     * caller decides what to do with each status code.
     *
     * @param string      $method
     * @param string      $url
     * @param string|null $body
     * @return array [int, string]
     * @throws \Exception
     */
    private function request($method, $url, $body)
    {
        if ($this->apiKey === '') {
            throw new \Exception('Index_Client: API key not configured');
        }

        $headers = array(
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
            'User-Agent: ' . self::USER_AGENT,
        );
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => max(2, (int) ($this->timeout / 3)),
            CURLOPT_HTTPHEADER => $headers,
        ));
        // Defense in depth: only ever speak HTTP/HTTPS, so a misconfigured API
        // URL cannot reach file://, gopher:// or other schemes.
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $netError = curl_error($ch);
        curl_close($ch);

        if ($code === 0) {
            throw new \Exception('Network error: ' . ($netError !== '' ? $netError : 'unknown'));
        }
        return array($code, (string) $resp);
    }
}
