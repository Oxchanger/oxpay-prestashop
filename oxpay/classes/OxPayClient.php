<?php
/**
 * OxPay REST API and HMAC-SHA256 Webhook Client for PrestaShop.
 *
 * @author    OxWallet / OxLabs
 * @copyright 2026 OxWallet / OxLabs
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OxPayClient
{
    /** @var string */
    protected $apiUrl;

    /** @var string */
    protected $apiKey;

    /**
     * @param string $apiUrl
     * @param string $apiKey
     */
    public function __construct($apiUrl, $apiKey)
    {
        $url          = trim((string) $apiUrl);
        $this->apiUrl = rtrim('' !== $url ? $url : 'https://oxwallet.app', '/');
        $this->apiKey = trim((string) $apiKey);
    }

    /**
     * Create an invoice via POST /v1/pay/invoices.
     *
     * @param array $payload
     * @return array
     * @throws RuntimeException
     */
    public function createInvoice(array $payload)
    {
        return $this->request('POST', '/v1/pay/invoices', $payload);
    }

    /**
     * Fetch an invoice via GET /v1/pay/invoices/{invoiceCode}.
     *
     * @param string $invoiceCode
     * @return array
     * @throws RuntimeException
     */
    public function getInvoice($invoiceCode)
    {
        return $this->request('GET', '/v1/pay/invoices/' . rawurlencode((string) $invoiceCode));
    }

    /**
     * Execute an HTTP request against the OxPay REST API.
     *
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     * @return array
     * @throws RuntimeException
     */
    protected function request($method, $path, array $body = null)
    {
        if ('' === $this->apiKey) {
            throw new RuntimeException('OxPay API Key is not configured.');
        }

        $url = $this->apiUrl . $path;
        $ch  = curl_init($url);
        if (false === $ch) {
            throw new RuntimeException('Unable to initialize cURL session.');
        }

        $headers = [
            'Accept: application/json',
            'X-OxPay-Key: ' . $this->apiKey,
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if (null !== $body) {
            $jsonBody                  = json_encode($body);
            $headers[]                 = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = $jsonBody;
        }

        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);

        $rawResponse = curl_exec($ch);
        $curlError   = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (false === $rawResponse) {
            throw new RuntimeException('OxPay connection error: ' . $curlError);
        }

        $decoded = json_decode($rawResponse, true);
        if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
            $err = (is_array($decoded) && !empty($decoded['error']))
                ? (string) $decoded['error']
                : ('OxPay API returned HTTP ' . $httpCode);
            throw new RuntimeException($err);
        }

        return $decoded;
    }

    /**
     * Verify HMAC-SHA256 webhook signature and optional replay window.
     *
     * @param string $rawBody
     * @param string $timestamp
     * @param string $signature
     * @param string $secret
     * @param bool   $checkReplay
     * @param int    $tolerance
     * @return array [bool $ok, string $error]
     */
    public static function verifyWebhook($rawBody, $timestamp, $signature, $secret, $checkReplay = true, $tolerance = 300)
    {
        if ($checkReplay && '' !== $timestamp) {
            if (!ctype_digit($timestamp)) {
                return [false, 'Invalid webhook timestamp'];
            }
            $tsInt = (int) $timestamp;
            if ($tsInt > 9999999999) {
                $tsInt = (int) floor($tsInt / 1000);
            }
            if (abs(time() - $tsInt) > max(60, (int) $tolerance)) {
                return [false, 'Webhook timestamp expired'];
            }
        }

        if ('' === trim((string) $secret)) {
            return [false, 'Webhook secret is not configured'];
        }
        if ('' === $signature || '' === $timestamp) {
            return [false, 'Missing HMAC signature or timestamp'];
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        if (!hash_equals($expected, $signature)) {
            return [false, 'Invalid HMAC signature'];
        }

        return [true, ''];
    }
}
