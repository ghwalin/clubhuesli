<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\HelperCalloutDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\Role;
use Clubhuesli\Service\HelperCalloutService;
use Clubhuesli\Service\HelperSignupService;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints for the callouts (Ausschreibungen) of the open assignments: preview of the recipients, protocol and history.
 *
 * A callout queues the mail for every recipient and stores the protocol; `bin/send_mails.php` (cron) sends the queued mails in packages.
 */
final class HelperCalloutController
{
    /**
     * @param HelperCalloutService $service  Recipients and mail text.
     * @param HelperCalloutDao     $callouts Protocol.
     * @param HelperEventDao       $events   Helper events.
     * @param HelperSignupService  $signup   The clock.
     * @param Session              $session  Session of the current request.
     * @param MailQueueDao         $queue    Queue of the outgoing mails.
     */
    public function __construct(
        private readonly HelperCalloutService $service,
        private readonly HelperCalloutDao $callouts,
        private readonly HelperEventDao $events,
        private readonly HelperSignupService $signup,
        private readonly Session $session,
        private readonly MailQueueDao $queue,
    ) {
    }

    /**
     * Shows the recipients and the mail: `GET /api/helper/events/{id}/callouts/preview`.
     *
     * Query: `mode` (1-3), `includeConflicts`, `copyCoaches`, `overrideInterval` (`1`), `exclude` (person ids separated by commas), `message`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with `id`.
     *
     * @return Response Recipients, excluded persons with reason, unreachable persons, coaches, number of open assignments and mail.
     */
    public function preview(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event   = $this->event($parameters['id']);
        $options = $this->options([
            'recipientMode'    => $request->getQueryParam('mode'),
            'includeConflicts' => $request->getQueryParam('includeConflicts') === '1',
            'copyCoaches'      => $request->getQueryParam('copyCoaches') === '1',
            'overrideInterval' => $request->getQueryParam('overrideInterval') === '1',
            'exclude'          => array_values(array_filter(explode(',', (string) $request->getQueryParam('exclude')))),
            'message'          => $request->getQueryParam('message'),
        ]);

        return Response::ok($this->describe($event, $options));
    }

    /**
     * Queues the mails of a callout and records it: `POST /api/helper/events/{id}/callouts`.
     *
     * @param Request               $request    Request with the same options as the preview (`recipientMode`, `exclude` as list, `message`)
     *                                          and `confirmNoOpen`.
     * @param array<string, string> $parameters Route parameters with `id`.
     *
     * @return Response The callout with `recipientCount`, `queued` (mails, with the copies for the coaches) and `sent` (always false: the cron job sends).
     *
     * @throws HttpException       When the event is cancelled, nothing is open without confirmation, or nobody is addressed.
     * @throws ValidationException When an option is invalid.
     */
    public function store(Request $request, array $parameters): Response
    {
        $user    = $this->requireManager();
        $event   = $this->event($parameters['id']);
        $body    = $request->getBody();
        $options = $this->options($body);
        if ($event->getStatus() === HelperEventStatus::CANCELLED) {
            throw new HttpException(409, 'Der Anlass wurde abgesagt; Ausschreibungen sind nicht möglich');
        }
        if ($this->service->openCount($event) === 0 && ($body['confirmNoOpen'] ?? false) !== true) {
            throw new HttpException(409, 'Für diesen Anlass sind alle Einsätze besetzt');
        }
        $result = $this->service->recipients($event, $options, $this->signup->now());
        if ($result['recipients'] === []) {
            throw new HttpException(409, 'Keine Empfänger für diesen Modus; bitte einen anderen Modus wählen');
        }

        $mail   = $this->service->mail($event, $options['message']);
        $rows   = [];
        $queued = [];
        foreach ($result['recipients'] as $recipient) {
            $rows[]   = ['personId' => $recipient['personId'], 'email' => $recipient['email'], 'excluded' => false, 'reason' => null];
            $queued[] = ['to' => $recipient['email'], 'subject' => $mail['subject'], 'body' => $mail['body']];
        }
        if ($options['copyCoaches']) {
            foreach ($result['coaches'] as $coach) {
                $queued[] = ['to' => $coach['email'], 'subject' => 'Kopie: ' . $mail['subject'], 'body' => $mail['body']];
            }
        }
        foreach ($result['excluded'] as $excluded) {
            $rows[] = ['personId' => $excluded['personId'], 'email' => null, 'excluded' => true, 'reason' => $excluded['type'] === 'interval' ? 'Mindestabstand' : $excluded['type']];
        }
        $id = $this->callouts->save([
            'eventId' => (string) $event->getId(), 'recipientMode' => $options['mode'], 'includeConflicts' => $options['includeConflicts'],
            'copyCoaches' => $options['copyCoaches'], 'overrideMinInterval' => $options['overrideInterval'], 'message' => $options['message'],
            'sentAt' => gmdate('Y-m-d H:i:s'), 'sentBy' => $user->getPersonId(),
        ], $rows);
        $this->queue->enqueue($queued, $id);

        return Response::created(['callout' => ['id' => $id, 'recipientCount' => count($result['recipients']), 'queued' => count($queued), 'sent' => false]]);
    }

    /**
     * Lists the callouts of an event: `GET /api/helper/events/{id}/callouts`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with `id`.
     *
     * @return Response The callouts, the latest first, with `pending`, `sent` and `failed` mails.
     */
    public function index(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event = $this->event($parameters['id']);

        $callouts = $this->callouts->findByEvent((string) $event->getId());
        $status   = $this->queue->statusByCallout(array_column($callouts, 'id'));

        return Response::ok(['callouts' => array_map(static fn (array $callout): array => $callout + $status[$callout['id']], $callouts)]);
    }

    /**
     * Builds the preview.
     *
     * @param HelperEvent          $event   The event.
     * @param array<string, mixed> $options The options.
     *
     * @return array<string, mixed> The preview.
     */
    private function describe(HelperEvent $event, array $options): array
    {
        $result = $this->service->recipients($event, $options, $this->signup->now());

        return $result + [
            'recipientCount' => count($result['recipients']),
            'openCount'      => $this->service->openCount($event),
            'cancelled'      => $event->getStatus() === HelperEventStatus::CANCELLED,
            'mail'           => $this->service->mail($event, $options['message']),
        ];
    }

    /**
     * Validates the options of a callout.
     *
     * @param array<string, mixed> $data Request data.
     *
     * @return array<string, mixed> mode, includeConflicts, copyCoaches, overrideInterval, exclude, message.
     *
     * @throws ValidationException When the mode or the message is invalid.
     */
    private function options(array $data): array
    {
        $mode = $data['recipientMode'] ?? null;
        $mode = is_numeric($mode) ? (int) $mode : 0;
        if ($mode < 1 || $mode > 3) {
            throw new ValidationException('recipientMode', 'Bitte einen Empfängermodus wählen');
        }
        $message = is_scalar($data['message'] ?? null) ? trim((string) $data['message']) : '';
        if (mb_strlen($message) > 2000) {
            throw new ValidationException('message', 'Der Begleittext darf höchstens 2000 Zeichen lang sein');
        }

        return [
            'mode'             => $mode,
            'includeConflicts' => ($data['includeConflicts'] ?? false) === true,
            'copyCoaches'      => ($data['copyCoaches'] ?? false) === true,
            'overrideInterval' => ($data['overrideInterval'] ?? false) === true,
            'exclude'          => is_array($data['exclude'] ?? null) ? array_map('strval', $data['exclude']) : [],
            'message'          => $message === '' ? null : $message,
        ];
    }

    /**
     * Loads an event.
     *
     * @param string $id Id of the event.
     *
     * @return HelperEvent The event.
     *
     * @throws HttpException When it does not exist.
     */
    private function event(string $id): HelperEvent
    {
        return $this->events->find($id) ?? throw HttpException::notFound('Anlass nicht gefunden');
    }

    /**
     * Requires the helper coordinator or the admin.
     *
     * @return \Clubhuesli\Model\User The account.
     */
    private function requireManager(): \Clubhuesli\Model\User
    {
        return $this->session->requireRole([Role::ADMIN, Role::HELPER_COORDINATOR]);
    }
}
