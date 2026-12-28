<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;

/**
 * Shows the audit log (sign-ins and role changes). Only admins may read it, not the office.
 */
final class AuditLogController
{
    /**
     * @param AuditLogDao $auditLog  Data access for the log.
     * @param PersonDao   $personDao Data access for persons (names).
     * @param Session     $session   Session of the request.
     */
    public function __construct(
        private readonly AuditLogDao $auditLog,
        private readonly PersonDao $personDao,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the newest entries: `GET /api/auth/log`.
     *
     * @param Request $request Request with the optional filters `person` (id), `result` (`ok`, `wrong`, `locked`, `rejected`),
     *                         `kind` (`login`, `role_assigned`, `role_removed`, `token_reuse`, `logout_all`, `js_reopened`, `sensitive_changed`,
     * `guardian_linked`, `guardian_confirmed`) and `limit` (default 200, at most 500).
     *
     * @return Response The `entries` with the names of the persons.
     *
     * @throws ValidationException When a filter is invalid.
     */
    public function index(Request $request): Response
    {
        $this->session->requireRole([Role::ADMIN]);

        $person = $request->getQueryParam('person');
        $result = $request->getQueryParam('result');
        $kind   = $request->getQueryParam('kind');
        if ($person !== null && $person !== '' && !Uuid::isValid((string) $person)) {
            throw new ValidationException('person', 'Ungültige Person');
        }
        if ($result !== null && $result !== '' && !in_array($result, ['ok', 'wrong', 'locked', 'rejected'], true)) {
            throw new ValidationException('result', 'Ungültiges Ergebnis');
        }
        if ($kind !== null && $kind !== '' && !in_array($kind, ['login', 'role_assigned', 'role_removed', 'token_reuse', 'logout_all', 'js_reopened', 'sensitive_changed', 'guardian_linked', 'guardian_confirmed'], true)) {
            throw new ValidationException('kind', 'Ungültige Art');
        }
        $limit = (int) ($request->getQueryParam('limit') ?? 200);

        $names   = [];
        $nameOf  = function (?string $id) use (&$names): ?string {
            if ($id === null) {
                return null;
            }

            return $names[$id] ??= $this->personDao->find($id)?->getDisplayName();
        };
        $entries = [];
        foreach ($this->auditLog->find(
            $person === null || $person === '' ? null : (string) $person,
            $result === null || $result === '' ? null : (string) $result,
            $kind === null || $kind === '' ? null : (string) $kind,
            $limit > 0 ? $limit : 200
        ) as $entry) {
            $entries[] = $entry + ['personName' => $nameOf($entry['personId']), 'actorName' => $nameOf($entry['actorId'])];
        }

        return Response::ok(['entries' => $entries]);
    }
}
