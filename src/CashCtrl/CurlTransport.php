<?php

declare(strict_types=1);

namespace Clubhuesli\CashCtrl;

/**
 * HTTP access to the CashCtrl API with cURL: basic authentication with the API key as user and no password.
 */
final class CurlTransport implements Transport
{
    /**
     * @param string $baseUrl API root, e.g. `https://myorg.cashctrl.com/api/v1`.
     * @param string $apiKey  API key.
     */
    public function __construct(private readonly string $baseUrl, private readonly string $apiKey)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function send(string $method, string $endpoint, array $params): array
    {
        $url = rtrim($this->baseUrl, '/') . '/' . $endpoint;
        if ($method === 'GET' && $params !== []) {
            $url .= '?' . http_build_query($params);
        }
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_USERPWD        => $this->apiKey . ':',
        ]);
        if ($method === 'POST') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $body   = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return [$status, is_string($body) ? $body : ''];
    }
}
