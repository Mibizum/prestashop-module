<?php
/**
 * HTTP client against the Mibizum search API.
 *
 *   search($q, $limit, $offset, $source)  ->  GET /api/v1/search
 *
 * Read scope: authenticated with the SEARCH key (never the indexer key). Sends an
 * Origin header so the backend can validate it against the key's allowed origins.
 * The backend caps a request at 50 results.
 *
 * Hit shape consumed by the provider: hit.product_id (numeric) is the join key;
 * hit.id is the document id. If id is numeric it can be used as the product id.
 *
 * Dependency free (native cURL), PHP 5.6 through 8.x.
 *
 * @license MIT
 */

namespace Mibizum\PrestaShop\Http;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Search_Client
{
    const MAX_LIMIT = 50;
    const USER_AGENT = 'Mibizum-Search-PrestaShop/0.1.0';

    /** @var string */
    private $apiUrl;
    /** @var string */
    private $apiKey;
    /** @var int */
    private $timeout;
    /** @var string|null */
    private $origin;

    /**
     * @param string      $apiUrl
     * @param string      $apiKey  Search key (read scope).
     * @param int         $timeout Seconds.
     * @param string|null $origin  Origin header value (the shop URL).
     */
    public function __construct($apiUrl, $apiKey, $timeout, $origin = null)
    {
        $this->apiUrl = rtrim((string) $apiUrl, '/');
        $this->apiKey = (string) $apiKey;
        $this->timeout = (int) $timeout > 0 ? (int) $timeout : 15;
        $this->origin = $origin;
    }

    /**
     * Run a search.
     *
     * @param string      $q
     * @param int         $limit
     * @param int         $offset
     * @param string|null $source
     * @return array {hits, totalHits, query, processingMs}
     * @throws \Exception on HTTP != 200, invalid key, or network failure.
     */
    public function search($q, $limit, $offset, $source = null)
    {
        $q = (string) $q;
        if ($q === '') {
            return array('hits' => array(), 'totalHits' => 0, 'query' => '', 'processingMs' => 0);
        }
        if ($this->apiKey === '') {
            throw new \Exception('Search_Client: search key not configured');
        }

        $limit = min(max(1, (int) $limit), self::MAX_LIMIT);
        $offset = max(0, (int) $offset);

        $params = array('q' => $q, 'limit' => $limit, 'offset' => $offset, 'strategy' => 'auto');
        if ($source) {
            $params['source'] = $source;
        }
        $url = $this->apiUrl . '/api/v1/search?' . http_build_query($params);

        $res = $this->request('GET', $url);
        if ($res[0] === 200) {
            $json = json_decode((string) $res[1], true);
            if (!is_array($json)) {
                throw new \Exception('Search_Client: response is not JSON');
            }
            return array(
                'hits' => isset($json['hits']) ? $json['hits'] : array(),
                'totalHits' => isset($json['totalHits']) ? (int) $json['totalHits'] : 0,
                'query' => isset($json['query']) ? (string) $json['query'] : $q,
                'processingMs' => isset($json['processingMs']) ? (int) $json['processingMs'] : 0,
            );
        }

        throw new \Exception(sprintf(
            'Search_Client: backend HTTP %d - %s',
            $res[0],
            substr((string) $res[1], 0, 300)
        ));
    }

    /**
     * @param string $method
     * @param string $url
     * @return array [int code, string body]
     * @throws \Exception on a network error.
     */
    private function request($method, $url)
    {
        $headers = array(
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
            'User-Agent: ' . self::USER_AGENT,
        );
        if ($this->origin) {
            $headers[] = 'Origin: ' . $this->origin;
        }

        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => $headers,
        ));
        // Defense in depth: only ever speak HTTP/HTTPS.
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $netError = curl_error($ch);
        curl_close($ch);

        if ($code === 0) {
            throw new \Exception('Search_Client: network error - ' . ($netError !== '' ? $netError : 'unknown'));
        }
        return array($code, (string) $body);
    }
}
