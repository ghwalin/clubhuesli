<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Config;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Service\DataCheckService;
use Clubhuesli\Validation\ValidationException;

/**
 * The yearly data check: the page of the office and, without login, the page behind the link of a mail.
 */
final class DataCheckController
{
    /**
     * @param DataCheckService $service   The data check.
     * @param Session          $session   Session of the current request.
     */
    public function __construct(
        private readonly DataCheckService $service,
        private readonly Session $session,
    ) {
    }

    /** `GET /api/data-checks`: the persons concerned and the log. */
    public function index(): Response
    {
        $this->requireOffice();

        return Response::ok(['persons' => $this->service->overview(), 'log' => $this->service->log()]);
    }

    /** `POST /api/data-checks/start`: writes to everybody not written to this year. */
    public function start(): Response
    {
        $this->requireOffice();

        return Response::ok(['sent' => $this->service->start()]);
    }

    /**
     * `POST /api/data-checks/{personId}/{action}` with `send`, `anonymize` or `reject`.
     *
     * @param array<string, string> $parameters Route parameters `personId` and `action`.
     *
     * @throws HttpException When the person is not in the state for this action.
     */
    public function act(array $parameters): Response
    {
        $user     = $this->requireOffice();
        $personId = strtolower((string) $parameters['personId']);
        $done     = match ((string) $parameters['action']) {
            'send'      => $this->service->sendTo($personId),
            'anonymize' => $this->service->anonymize($personId, (string) $user->getPersonId()),
            'reject'    => $this->service->reject($personId),
            default     => throw HttpException::notFound('Unbekannte Aktion'),
        };
        if (!$done) {
            throw new HttpException(409, 'Das ist für diese Person zurzeit nicht möglich');
        }

        return Response::ok(['done' => true]);
    }

    /** `POST /api/data-check/view` with `token`: the contact data behind a link, read only, without login. */
    public function view(Request $request): Response
    {
        $person = $this->openLink($request)['person'];

        return Response::ok([
            'data' => [
                'name'    => $person->getDisplayName(),
                'address' => trim($person->getAddress() . "\n" . trim($person->getZip() . ' ' . $person->getCity())),
                'phone'   => (string) $person->getPhone(),
                'email'   => implode("\n", array_unique(array_filter([$person->getEmail(), $person->getContactEmail()]))),
            ],
            'contact' => DataCheckService::contactAddress(),
        ]);
    }

    /**
     * `POST /api/data-check/answer` with `token` and `answer`: `confirmed`, `change` (the person sends the new data by
     * e-mail) or `delete`. Without login; no data can be changed here.
     *
     * @throws ValidationException When the answer is invalid.
     */
    public function answer(Request $request): Response
    {
        $open   = $this->openLink($request);
        $answer = $request->getBody()['answer'] ?? null;
        if (!in_array($answer, ['confirmed', 'change', 'delete'], true)) {
            throw new ValidationException('answer', 'Bitte eine Antwort wählen');
        }
        // «corrected» is the stored value for an announced change.
        $this->service->answer($open['row'], $answer === 'change' ? 'corrected' : $answer);

        return Response::ok(['answer' => $answer]);
    }

    /**
     * @return array<string, mixed> What {@see DataCheckService::open()} returns.
     *
     * @throws HttpException When the link is invalid, used or expired.
     */
    private function openLink(Request $request): array
    {
        $token = $request->getBody()['token'] ?? '';

        return $this->service->open(is_string($token) ? trim($token) : '')
            ?? throw new HttpException(410, 'Dieser Link ist ungültig, abgelaufen oder wurde bereits verwendet.');
    }

    private function requireOffice(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
    }
}
