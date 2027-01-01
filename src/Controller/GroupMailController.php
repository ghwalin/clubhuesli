<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Config;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\GroupMailDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Mail\HtmlSanitizer;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Service\GroupMailService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Mails to groups. Admin, office, helper coordinator and communication may write to every group, a coach to the teams coached in the
 * current season. Admin and office see the whole log, everybody else the own mails.
 */
final class GroupMailController
{
    /** Largest size of all attachments together. */
    public const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

    /** Largest number of attachments. */
    public const MAX_ATTACHMENTS = 10;

    /** Longest subject. */
    private const MAX_SUBJECT = 150;

    /** Longest text (plain version). */
    private const MAX_TEXT = 20000;

    /**
     * @param GroupDao         $groupDao  Groups.
     * @param PersonDao        $personDao Persons (answer address of the sender).
     * @param MembershipReader $reader    Coached teams.
     * @param GroupMailService $service   Recipients.
     * @param GroupMailDao     $mails     Sent mails.
     * @param MailQueueDao     $queue     Queue of the outgoing mails.
     * @param Session          $session   Session of the current request.
     * @param HtmlSanitizer    $sanitizer Cleans the text.
     */
    public function __construct(
        private readonly GroupDao $groupDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly GroupMailService $service,
        private readonly GroupMailDao $mails,
        private readonly MailQueueDao $queue,
        private readonly Session $session,
        private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer(),
    ) {
    }

    /**
     * Lists the groups the person may write to: `GET /api/group-mails/groups`.
     *
     * @return Response The active groups with id, name and the ids of their child groups, ordered by name. Only
     *                  groups of the list are named as children.
     */
    public function groups(): Response
    {
        $user    = $this->requireSender();
        $allowed = $this->allowedGroupIds($user);
        $groups  = [];
        foreach ($this->groupDao->findAll() as $group) {
            if ($group->getStatus()->value !== 'ACTIVE' || ($allowed !== null && !in_array(strtolower((string) $group->getId()), $allowed, true))) {
                continue;
            }
            $groups[(string) $group->getId()] = ['id' => (string) $group->getId(), 'name' => $group->getName()];
        }
        $hierarchy = $this->reader->hierarchy();
        foreach ($groups as $id => $group) {
            $groups[$id]['childIds'] = array_values(array_filter(
                $hierarchy->childrenOf($id),
                static fn (string $childId): bool => isset($groups[$childId])
            ));
        }
        usort($groups, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));

        return Response::ok(['groups' => $groups]);
    }

    /**
     * Shows who would receive a mail: `POST /api/group-mails/recipients`. The addresses are not disclosed.
     *
     * @param Request $request Request with `groupIds` and `includeFormer`.
     *
     * @return Response Per address a key, the names and their exit dates; and the members without an address.
     */
    public function preview(Request $request): Response
    {
        $groups = $this->groupsFor($this->requireSender(), $request->getBody()['groupIds'] ?? null);
        $result = $this->service->recipientsOf(array_keys($groups), ($request->getBody()['includeFormer'] ?? null) === true);

        return Response::ok([
            'recipients'  => array_map(fn (array $recipient): array => [
                'key'       => $this->recipientKey($recipient['address']),
                'names'     => $recipient['names'],
                'exitDates' => $recipient['exitDates'],
            ], $result['recipients']),
            'unreachable' => $result['unreachable'],
        ]);
    }

    /**
     * Queues a mail to one or more groups: `POST /api/group-mails`. Every address gets it once.
     *
     * @param Request $request Request with `groupIds`, `subject`, `html`, `attachments` (`name`, `type`, `content` as base64),
     *                         `includeFormer` and `excluded` (keys of the recipients of the preview that get no mail).
     *
     * @return Response 201 with the number of recipients.
     *
     * @throws ValidationException When groups, subject, text, attachments or recipients are missing or too large.
     */
    public function send(Request $request): Response
    {
        $user   = $this->requireSender();
        $body   = $request->getBody();
        $groups = $this->groupsFor($user, $body['groupIds'] ?? null);

        $subject = is_string($body['subject'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $body['subject'])) : '';
        if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT) {
            throw new ValidationException('subject', 'Bitte einen Betreff mit höchstens ' . self::MAX_SUBJECT . ' Zeichen eingeben');
        }
        $content = $this->sanitizer->clean(is_string($body['html'] ?? null) ? $body['html'] : '');
        if ($content['text'] === '' || mb_strlen($content['text']) > self::MAX_TEXT) {
            throw new ValidationException('html', 'Bitte einen Text mit höchstens ' . self::MAX_TEXT . ' Zeichen eingeben');
        }
        $attachments = $this->attachments($body['attachments'] ?? []);
        $recipients  = $this->service->recipientsOf(array_keys($groups), ($body['includeFormer'] ?? null) === true)['recipients'];
        if ($recipients === []) {
            throw new ValidationException('groupIds', 'Die gewählten Gruppen haben keine Empfänger mit E-Mail-Adresse');
        }
        $excluded   = is_array($body['excluded'] ?? null) ? $body['excluded'] : [];
        $recipients = array_values(array_filter(
            $recipients,
            fn (array $recipient): bool => !in_array($this->recipientKey($recipient['address']), $excluded, true)
        ));
        if ($recipients === []) {
            throw new ValidationException('groupIds', 'Bitte mindestens einen Empfänger auswählen');
        }

        $personId = (string) $user->getPersonId();
        $named    = $this->topGroups($groups);
        $id       = $this->mails->save([
            'groupId'    => count($named) === 1 ? (string) array_key_first($named) : null,
            'groupName'  => implode(', ', $named),
            'senderId'   => $personId,
            'senderName' => $user->getDisplayName(),
            'replyTo'    => $this->replyAddress($personId) ?? $user->getEmail(),
            'subject'    => $subject,
            'html'       => $content['html'],
            'sentAt'     => (new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich')))->format('Y-m-d H:i:s'),
        ], $attachments);
        $this->queue->enqueue(array_map(
            static fn (array $recipient): array => ['to' => $recipient['address'], 'subject' => $subject, 'body' => $content['text']],
            $recipients
        ), null, $id);

        return Response::created(['id' => $id, 'recipients' => count($recipients)]);
    }

    /**
     * The log: `GET /api/group-mails`.
     *
     * @return Response The mails with their delivery status, the newest first.
     */
    public function index(): Response
    {
        $user  = $this->requireSender();
        $mails = $this->mails->findAll($this->seesAll($user) ? null : (string) $user->getPersonId());
        $status = $this->queue->statusByGroupMail(array_column($mails, 'id'));

        return Response::ok(['mails' => array_map(static fn (array $mail): array => [
            'id'         => $mail['id'],
            'sentAt'     => $mail['sentAt'],
            'senderName' => $mail['senderName'],
            'groupName'  => $mail['groupName'],
            'subject'    => $mail['subject'],
            'delivery'   => $status[$mail['id']],
        ], $mails)]);
    }

    /**
     * One entry of the log with its text: `GET /api/group-mails/{id}`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The mail.
     *
     * @throws HttpException When the mail does not exist or belongs to somebody else.
     */
    public function show(array $parameters): Response
    {
        $user = $this->requireSender();
        $mail = $this->mails->find((string) $parameters['id']);
        if ($mail === null) {
            throw HttpException::notFound('Mail nicht gefunden');
        }
        if (!$this->seesAll($user) && $mail['senderId'] !== (string) $user->getPersonId()) {
            throw HttpException::forbidden();
        }

        return Response::ok(['mail' => [
            'id'          => $mail['id'],
            'sentAt'      => $mail['sentAt'],
            'senderName'  => $mail['senderName'],
            'groupName'   => $mail['groupName'],
            'subject'     => $mail['subject'],
            'html'        => $mail['html'],
            'attachments' => $this->mails->attachmentNamesOf($mail['id']),
            'delivery'    => $this->queue->statusByGroupMail([$mail['id']])[$mail['id']],
        ]]);
    }

    /**
     * @param string $address Address of a recipient.
     *
     * @return string Key that stands for the address in the browser, which does not get the address itself.
     */
    private function recipientKey(string $address): string
    {
        return hash_hmac('sha256', 'group-mail-recipient:' . mb_strtolower($address), (string) Config::get('jwt.secret', ''));
    }

    /**
     * @param mixed $input The attachments of the request.
     *
     * @return array<int, array{name: string, type: string, content: string}> The files with their raw content.
     *
     * @throws ValidationException When a file is invalid or all together are too large.
     */
    private function attachments(mixed $input): array
    {
        if (!is_array($input) || count($input) > self::MAX_ATTACHMENTS) {
            throw new ValidationException('attachments', 'Höchstens ' . self::MAX_ATTACHMENTS . ' Anhänge');
        }
        $files = [];
        $size  = 0;
        foreach ($input as $item) {
            $name    = is_array($item) && is_string($item['name'] ?? null) ? trim(basename(str_replace('\\', '/', $item['name']))) : '';
            $content = is_array($item) && is_string($item['content'] ?? null) ? base64_decode($item['content'], true) : false;
            if ($name === '' || mb_strlen($name) > 150 || $content === false || $content === '') {
                throw new ValidationException('attachments', 'Ein Anhang ist leer oder ungültig');
            }
            $size += strlen($content);
            if ($size > self::MAX_ATTACHMENT_BYTES) {
                throw new ValidationException('attachments', 'Die Anhänge dürfen zusammen höchstens 5 MB gross sein');
            }
            $type    = is_string($item['type'] ?? null) && preg_match('#^[\w.+-]{1,50}/[\w.+-]{1,49}$#', $item['type']) === 1
                ? $item['type'] : 'application/octet-stream';
            $files[] = ['name' => $name, 'type' => $type, 'content' => $content];
        }

        return $files;
    }

    /**
     * @param string $personId Id of the sender.
     *
     * @return string|null Address of the sender that is not marked as invalid.
     */
    private function replyAddress(string $personId): ?string
    {
        $person = $this->personDao->find($personId);

        return $person === null ? null : $this->service->usableAddress($person);
    }

    /**
     * @return User The logged-in person, when it may write to some group.
     *
     * @throws HttpException Without the right to write to any group.
     */
    private function requireSender(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::OFFICE, Role::HELPER_COORDINATOR, Role::COMMUNICATION, Role::COACH]);
    }

    /**
     * @param User $user The person.
     *
     * @return array<int, string>|null Ids (lower case) of the groups the person may write to; null for every group.
     */
    private function allowedGroupIds(User $user): ?array
    {
        return $user->hasAnyRole([Role::ADMIN, Role::OFFICE, Role::HELPER_COORDINATOR, Role::COMMUNICATION])
            ? null
            : array_map('strtolower', $this->reader->teamIdsCoachedBy($user));
    }

    /**
     * @param User  $user     The person.
     * @param mixed $groupIds The chosen groups of the request.
     *
     * @return array<string, Group> The groups by id, each once, when the person may write to all of them.
     *
     * @throws ValidationException When no group is chosen.
     * @throws HttpException       When one of them is forbidden or does not exist.
     */
    private function groupsFor(User $user, mixed $groupIds): array
    {
        if (!is_array($groupIds) || $groupIds === []) {
            throw new ValidationException('groupIds', 'Bitte mindestens eine Gruppe wählen');
        }
        $allowed = $this->allowedGroupIds($user);
        $groups  = [];
        foreach ($groupIds as $groupId) {
            $groupId = is_string($groupId) ? strtolower($groupId) : '';
            if ($allowed !== null && !in_array($groupId, $allowed, true)) {
                throw HttpException::forbidden();
            }
            $group = $this->groupDao->find($groupId) ?? throw HttpException::notFound('Gruppe nicht gefunden');
            $groups[(string) $group->getId()] = $group;
        }

        return $groups;
    }

    /**
     * @param array<string, Group> $groups The chosen groups by id.
     *
     * @return array<string, string> Names by id of the groups that are not below another chosen group, ordered by name.
     *                               They stand for the whole choice in the log.
     */
    private function topGroups(array $groups): array
    {
        $hierarchy = $this->reader->hierarchy();
        $names     = [];
        foreach ($groups as $id => $group) {
            if (array_intersect($hierarchy->ancestorsOf($id), array_keys($groups)) === []) {
                $names[$id] = (string) $group->getName();
            }
        }
        natcasesort($names);

        return $names;
    }

    /**
     * @param User $user The person.
     *
     * @return bool Whether the person sees the mails of everybody.
     */
    private function seesAll(User $user): bool
    {
        return $user->hasAnyRole([Role::ADMIN, Role::OFFICE]);
    }
}
