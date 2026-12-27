<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\CashCtrl\CashCtrlException;
use Clubhuesli\CashCtrl\Client;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Service\CashCtrlSyncService;

/**
 * REST endpoints of the CashCtrl synchronisation, for finance and admin.
 */
final class CashCtrlController
{
    public function __construct(
        private readonly CashCtrlSyncService $sync,
        private readonly Client $client,
        private readonly Session $session,
    ) {
    }

    /**
     * Returns the differences and the categories for new contacts: `GET /api/cashctrl`.
     * Changes nothing.
     */
    public function index(): Response
    {
        $this->requireAccess();

        return $this->guard(fn (): Response => Response::ok([
            'rows'       => $this->sync->differences(),
            'categories' => $this->client->categories(),
        ]));
    }

    /**
     * Confirms the difference of one person: `POST /api/cashctrl/persons/{id}` with `action`
     * (`create`, `link`, `apply`), `signature` and, depending on the action, `contactId` or `categoryId`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     */
    public function confirm(Request $request, array $parameters): Response
    {
        $this->requireAccess();
        $body    = $request->getBody();
        $integer = static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;

        return $this->guard(fn (): Response => Response::ok($this->sync->confirm(
            strtolower((string) $parameters['id']),
            is_string($body['action'] ?? null) ? $body['action'] : '',
            is_string($body['signature'] ?? null) ? $body['signature'] : '',
            $integer($body['contactId'] ?? null),
            $integer($body['categoryId'] ?? null)
        )));
    }

    private function requireAccess(): void
    {
        $this->session->requireRole([Role::ADMIN, Role::FINANCE]);
    }

    /**
     * @param callable(): Response $action
     */
    private function guard(callable $action): Response
    {
        try {
            return $action();
        } catch (CashCtrlException $exception) {
            throw new HttpException(502, $exception->getMessage());
        }
    }
}
