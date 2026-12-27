<?php

declare(strict_types=1);

namespace Clubhuesli\CashCtrl;

/**
 * Sends one request to the CashCtrl API. Tests replace it, so that they never reach CashCtrl.
 */
interface Transport
{
    /**
     * @param string                $method   `GET` or `POST`.
     * @param string                $endpoint Path below the API root, e.g. `person/list.json`.
     * @param array<string, string> $params   Query (GET) or form fields (POST).
     *
     * @return array{0: int, 1: string} HTTP status (0 when the server was not reached) and body.
     */
    public function send(string $method, string $endpoint, array $params): array;
}
