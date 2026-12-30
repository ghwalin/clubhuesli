<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\CashDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;

/**
 * Rules of the team cash (stories «Teamkasse verwalten» and «Stornieren, Erinnern und Übernehmen»): who sees what, the
 * accounts of the players, the bookings and their cancellation, reminders and the takeover from SpielerPlus.
 * All sums are calculated in cents and leave the service in francs.
 */
final class CashService
{
    /** Allowed payment methods. */
    public const METHODS = ['cash', 'twint', 'bank_transfer'];

    /** Reason of the entries taken over from SpielerPlus. */
    public const CARRIED_OVER = 'Anfangsbestand';

    /** Highest amount of a single entry in cents (CHF 100'000). */
    private const MAX_CENTS = 10_000_000;

    public function __construct(
        private readonly CashDao $cash,
        private readonly MembershipReader $reader,
        private readonly PersonDao $personDao,
        private readonly GuardianshipService $guardianship,
        private readonly TeamEventDao $events,
        private readonly MailQueueDao $queue,
    ) {
    }

    /**
     * What a person may do with the cash of a team.
     *
     * @return array{member: bool, coach: bool, treasurer: bool, subjects: array<int, string>} `subjects` are the
     *         persons whose account the person may see without being treasurer: itself and its minor children, as far
     *         as they belong to the team or have entries.
     *
     * With `$coachesAll` (sports manager) the person counts as coach and member of every team.
     */
    public function accessOf(string $teamId, string $personId, bool $coachesAll = false): array
    {
        $members = $this->memberIds($teamId);
        $season  = $this->reader->currentSeason()?->getId();
        $member  = $coachesAll || in_array($personId, $members, true);
        $own     = [$personId, ...array_column($this->guardianship->childrenOf($personId), 'id')];
        $booked  = $this->bookedIds($teamId);

        return [
            'member'    => $member,
            'coach'     => $coachesAll || in_array($personId, $this->reader->currentCoachIds($teamId), true),
            'treasurer' => $member && $season !== null && in_array($personId, $this->cash->treasurerIds($teamId, $season), true),
            'subjects'  => array_values(array_filter($own, static fn (string $id): bool => in_array($id, $members, true) || in_array($id, $booked, true))),
        ];
    }

    /**
     * @param string            $personId Id of the person.
     * @param array<int, string> $alsoTeamIds Teams that are open to the person anyway (sports manager).
     *
     * @return array<int, string> Ids of the teams whose cash a person may open.
     */
    public function teamIdsFor(string $personId, array $alsoTeamIds = []): array
    {
        $ids = array_fill_keys($alsoTeamIds, true);
        foreach ([$personId, ...array_column($this->guardianship->childrenOf($personId), 'id')] as $id) {
            foreach ([...$this->reader->playedTeamIds($id), ...$this->reader->coachedTeamIds($id), ...$this->cash->teamIdsOfPerson($id)] as $teamId) {
                $ids[$teamId] = true;
            }
        }

        return array_keys($ids);
    }

    /** @return array<string, mixed> The cash of a team as far as the person may see it. */
    public function overview(string $teamId, string $personId, bool $coachesAll = false): array
    {
        $access   = $this->accessOf($teamId, $personId, $coachesAll);
        $fines    = $this->cash->fines($teamId);
        $payments = $this->cash->payments($teamId);
        $members  = $this->memberIds($teamId);

        $visible = $access['subjects'];
        if ($access['treasurer']) {
            // Also those who left and are settled: their entries belong to the history.
            $visible = array_unique([...$members, ...$this->bookedIds($teamId)]);
        }
        $accounts = [];
        foreach ($visible as $id) {
            $accounts[] = $this->account($id, $fines, $payments) + ['self' => $id === $personId];
        }
        usort($accounts, static fn (array $a, array $b): int => strcoll($a['name'], $b['name']));

        $view = [
            'canManage'          => $access['treasurer'],
            'canAssignTreasurer' => $access['coach'],
            'paymentInfo'        => $this->cash->paymentInfo($teamId),
            'accounts'           => $accounts,
        ];
        if ($access['member']) {
            $view['balance']  = self::francs($this->balanceCents($teamId));
            $view['catalog']  = array_values(array_map(
                static fn (array $type): array => ['amount' => self::francs($type['amount'])] + $type,
                array_filter($this->cash->fineTypes($teamId), static fn (array $type): bool => $access['treasurer'] || $type['status'] === 'active')
            ));
            $view['expenses'] = self::inFrancs($this->cash->expenses($teamId));
        }
        if ($access['coach'] || $access['treasurer']) {
            $season     = $this->reader->currentSeason()?->getId();
            $treasurers = $season === null ? [] : $this->cash->treasurerIds($teamId, $season);
            $view['members'] = array_map(fn (string $id): array => [
                'personId' => $id, 'name' => $this->nameOf($id), 'treasurer' => in_array($id, $treasurers, true),
            ], $members);
            usort($view['members'], static fn (array $a, array $b): int => strcoll($a['name'], $b['name']));
        }
        if ($access['treasurer']) {
            $opening           = $this->cash->opening($teamId);
            $view['opening']   = ['balance' => self::francs($opening['balance']), 'date' => $opening['date']];
            $view['openTotal'] = self::francs(array_sum(array_map(static fn (int $cents): int => max(0, $cents), $this->openCents($fines, $payments))));
            $anonymous         = static fn (array $row): bool => $row['personId'] === null;
            $view['deletedPersons'] = [
                'fines'    => self::inFrancs(array_values(array_filter($fines, $anonymous))),
                'payments' => self::inFrancs(array_values(array_filter($payments, $anonymous))),
            ];
            $today          = new DateTimeImmutable('today');
            $view['events'] = array_map(static fn ($event): array => $event->toArray(), $this->events->findByTeam(
                $teamId,
                $today->modify('-60 days')->format('Y-m-d'),
                $today->modify('+30 days')->format('Y-m-d')
            ));
        }

        return $view;
    }

    /** Gives or takes the role of the treasurer for the current season. */
    public function setTreasurer(string $teamId, string $personId, bool $treasurer): void
    {
        $season = $this->reader->currentSeason()?->getId();
        if ($season === null || !in_array($personId, $this->memberIds($teamId), true)) {
            throw new ValidationException('personId', 'Bitte ein Mitglied des Teams wählen');
        }
        $this->cash->setTreasurer($teamId, $season, $personId, $treasurer);
    }

    /** @param array<string, mixed> $body `paymentInfo`. */
    public function savePaymentInfo(string $teamId, array $body): void
    {
        $this->cash->savePaymentInfo($teamId, $this->text($body, 'paymentInfo', 'Die Zahlungsinfos', 500, false));
    }

    /**
     * Creates or changes an entry of the catalogue; missing attributes of an existing entry stay.
     *
     * @param array<string, mixed> $body `label`, `amount`, `status`.
     *
     * @return bool False when the entry to change does not exist.
     */
    public function saveFineType(string $teamId, ?string $typeId, array $body): bool
    {
        $types = array_column($this->cash->fineTypes($teamId), null, 'id');
        if ($typeId !== null && !isset($types[$typeId])) {
            return false;
        }
        $type = $typeId === null ? ['id' => Uuid::generate(), 'label' => null, 'amount' => null, 'status' => 'active'] : $types[$typeId];
        if ($typeId === null || array_key_exists('label', $body)) {
            $type['label'] = $this->text($body, 'label', 'Die Bezeichnung', 100, true);
        }
        if ($typeId === null || array_key_exists('amount', $body)) {
            $type['amount'] = $this->cents($body['amount'] ?? null);
        }
        if (array_key_exists('status', $body)) {
            if (!in_array($body['status'], ['active', 'inactive'], true)) {
                throw new ValidationException('status', 'Erlaubt sind «active» und «inactive»');
            }
            $type['status'] = $body['status'];
        }
        foreach ($types as $other) {
            if ($other['id'] !== $type['id'] && mb_strtolower($other['label']) === mb_strtolower($type['label'])) {
                throw new ValidationException('label', 'Diese Bezeichnung gibt es im Strafenkatalog schon');
            }
        }
        $this->cash->saveFineType($teamId, $type);

        return true;
    }

    /**
     * Fines one or several members and informs them (and the guardians of minors) by mail.
     *
     * @param array<string, mixed> $body `personIds`, either `fineTypeId` or `reason` and `amount`; optional `date`,
     *                                   `eventId`, `comment`.
     */
    public function fine(string $teamId, string $teamName, string $createdBy, array $body): void
    {
        $members = $this->memberIds($teamId);
        $persons = is_array($body['personIds'] ?? null) ? array_values(array_unique(array_filter($body['personIds'], 'is_string'))) : [];
        if ($persons === [] || array_diff($persons, $members) !== []) {
            throw new ValidationException('personIds', 'Bitte mindestens ein Mitglied des Teams wählen');
        }
        $typeId = $body['fineTypeId'] ?? null;
        if ($typeId !== null && $typeId !== '') {
            $type = array_column($this->cash->fineTypes($teamId), null, 'id')[is_string($typeId) ? $typeId : ''] ?? null;
            if ($type === null || $type['status'] !== 'active') {
                throw new ValidationException('fineTypeId', 'Bitte eine aktive Strafe aus dem Katalog wählen');
            }
            [$typeId, $reason, $cents] = [$type['id'], $type['label'], $type['amount']];
        } else {
            [$typeId, $reason, $cents] = [null, $this->text($body, 'reason', 'Der Grund', 100, true), $this->cents($body['amount'] ?? null)];
        }
        $eventId = $body['eventId'] ?? null;
        $eventId = $eventId === '' ? null : $eventId;
        if ($eventId !== null && (!is_string($eventId) || !Uuid::isValid($eventId) || $this->events->find($eventId)?->getTeamId() !== $teamId)) {
            throw new ValidationException('eventId', 'Bitte einen Termin des Teams wählen');
        }
        $date    = $this->date($body, 'date');
        $comment = $this->text($body, 'comment', 'Der Kommentar', 250, false);

        foreach ($persons as $person) {
            $this->cash->addFine($teamId, [
                'id' => Uuid::generate(), 'personId' => $person, 'fineTypeId' => $typeId, 'reason' => $reason, 'amount' => $cents,
                'date' => $date, 'eventId' => $eventId, 'comment' => $comment,
            ], $createdBy);
            $this->notify($person, $teamId, $teamName, $reason, $cents, $comment);
        }
    }

    /**
     * Books a payment; with `all` over the whole open amount.
     *
     * @param array<string, mixed> $body `personId`, `method`, either `amount` or `all`; optional `date`.
     */
    public function pay(string $teamId, string $createdBy, array $body): void
    {
        $person = is_string($body['personId'] ?? null) ? $body['personId'] : '';
        if (!in_array($person, [...$this->memberIds($teamId), ...$this->bookedIds($teamId)], true)) {
            throw new ValidationException('personId', 'Bitte eine Person dieser Teamkasse wählen');
        }
        $method = $this->method($body);
        if (($body['all'] ?? false) === true) {
            $cents = $this->openCents($this->cash->fines($teamId), $this->cash->payments($teamId))[$person] ?? 0;
            if ($cents <= 0) {
                throw new ValidationException('amount', 'Es ist nichts offen');
            }
        } else {
            $cents = $this->cents($body['amount'] ?? null);
        }
        $this->cash->addPayment($teamId, [
            'id' => Uuid::generate(), 'personId' => $person, 'amount' => $cents, 'date' => $this->date($body, 'date'), 'method' => $method,
        ], $createdBy);
    }

    /**
     * Books an expense. It may exceed the balance (the client warns before).
     *
     * @param array<string, mixed> $body `purpose`, `amount`, `method`; optional `date`, `comment`.
     */
    public function spend(string $teamId, string $createdBy, array $body): void
    {
        $this->cash->addExpense($teamId, [
            'id'      => Uuid::generate(),
            'purpose' => $this->text($body, 'purpose', 'Der Zweck', 100, true),
            'amount'  => $this->cents($body['amount'] ?? null),
            'method'  => $this->method($body),
            'date'    => $this->date($body, 'date'),
            'comment' => $this->text($body, 'comment', 'Der Kommentar', 250, false),
        ], $createdBy);
    }

    /**
     * Cancels a fine, payment or expense. The entry stays visible but no longer counts.
     *
     * @param 'fines'|'payments'|'expenses' $kind Kind of the entry.
     * @param array<string, mixed>          $body `reason`.
     *
     * @return bool False when the entry does not exist in this cash.
     */
    public function cancel(string $teamId, string $teamName, string $kind, string $entryId, string $cancelledBy, array $body): bool
    {
        $rows  = match ($kind) {
            'fines'    => $this->cash->fines($teamId),
            'payments' => $this->cash->payments($teamId),
            default    => $this->cash->expenses($teamId),
        };
        $entry = array_column($rows, null, 'id')[$entryId] ?? null;
        if ($entry === null) {
            return false;
        }
        if ($entry['cancelled']) {
            throw new ValidationException('reason', 'Der Eintrag ist schon storniert');
        }
        $reason = $this->text($body, 'reason', 'Der Grund', 250, true);
        $this->cash->cancel($kind, $teamId, $entryId, $cancelledBy, $reason);

        // Entries of the takeover are corrected silently, like the takeover itself.
        if ($kind !== 'expenses' && $entry['personId'] !== null && !$entry['carriedOver']) {
            $what = $kind === 'fines' ? "Strafe «{$entry['reason']}»" : 'Zahlung';
            $this->mail(
                $entry['personId'],
                $teamId,
                "Teamkasse {$teamName}: {$what} storniert",
                "In der Teamkasse «{$teamName}» wurde eine {$what} über " . self::money($entry['amount']) . " storniert.\n\nGrund: {$reason}\n"
            );
        }

        return true;
    }

    /**
     * Reminds persons with an open amount by mail.
     *
     * @param array<string, mixed> $body `personIds`, or `all` for everybody with an open amount.
     *
     * @return array{reminded: int, unreachable: array<int, string>} Number of persons and the names without an address.
     */
    public function remind(string $teamId, string $teamName, array $body): array
    {
        $open = array_filter(
            $this->openCents($this->cash->fines($teamId), $this->cash->payments($teamId)),
            static fn (int $cents): bool => $cents > 0
        );
        if (($body['all'] ?? false) !== true) {
            $wanted = is_array($body['personIds'] ?? null) ? array_filter($body['personIds'], 'is_string') : [];
            $open   = array_intersect_key($open, array_flip($wanted));
        }
        if ($open === []) {
            throw new ValidationException('personIds', 'Es ist nichts offen');
        }
        $info        = $this->cash->paymentInfo($teamId);
        $reminded    = 0;
        $unreachable = [];
        foreach ($open as $personId => $cents) {
            $sent = $this->mail(
                $personId,
                $teamId,
                "Teamkasse {$teamName}: " . self::money($cents) . ' offen',
                "{$this->nameOf($personId)} hat in der Teamkasse «{$teamName}» " . self::money($cents) . " offen.\n"
                    . ($info === null ? '' : "\nBezahlen an:\n{$info}\n")
            );
            if ($sent) {
                $reminded++;
            } else {
                $unreachable[] = $this->nameOf($personId);
            }
        }

        return ['reminded' => $reminded, 'unreachable' => $unreachable];
    }

    /**
     * Takes over the state of SpielerPlus: the balance at a day and the open amounts (negative = credit) per person.
     * Balance and day can be saved again; a person gets a second entry only after the first one was cancelled.
     * Nobody is informed.
     *
     * @param array<string, mixed> $body `date`, `balance`, `accounts` (list of `personId` and `amount`).
     */
    public function takeOver(string $teamId, string $createdBy, array $body): void
    {
        if (($body['date'] ?? '') === '') {
            throw new ValidationException('date', 'Der Stichtag ist erforderlich');
        }
        $date    = $this->date($body, 'date');
        $balance = $this->signedCents($body['balance'] ?? null, 'balance');
        $members = [...$this->memberIds($teamId), ...$this->bookedIds($teamId)];
        $taken   = [];
        foreach ([...$this->cash->fines($teamId), ...$this->cash->payments($teamId)] as $row) {
            if ($row['carriedOver'] && !$row['cancelled']) {
                $taken[(string) $row['personId']] = true;
            }
        }

        // Check everything first, so that nothing is stored when one value is wrong.
        $amounts = [];
        foreach (is_array($body['accounts'] ?? null) ? $body['accounts'] : [] as $account) {
            $person = is_string($account['personId'] ?? null) ? $account['personId'] : '';
            if (($account['amount'] ?? '') === '') {
                continue;
            }
            $cents = $this->signedCents($account['amount'], 'accounts');
            if ($cents === 0) {
                continue;
            }
            if (!in_array($person, $members, true)) {
                throw new ValidationException('accounts', 'Bitte nur Personen dieser Teamkasse erfassen');
            }
            if (isset($taken[$person]) || isset($amounts[$person])) {
                throw new ValidationException('accounts', "Für {$this->nameOf($person)} gibt es schon einen Anfangsbestand. Bitte zuerst stornieren.");
            }
            $amounts[$person] = $cents;
        }

        $this->cash->saveOpening($teamId, $balance, $date);
        foreach ($amounts as $person => $cents) {
            $entry = ['id' => Uuid::generate(), 'personId' => $person, 'amount' => abs($cents), 'date' => $date, 'carriedOver' => true];
            if ($cents > 0) {
                $this->cash->addFine($teamId, $entry + [
                    'fineTypeId' => null, 'reason' => self::CARRIED_OVER, 'eventId' => null, 'comment' => null,
                ], $createdBy);
            } else {
                $this->cash->addPayment($teamId, $entry + ['method' => null], $createdBy);
            }
        }
    }

    private function balanceCents(string $teamId): int
    {
        $payments = array_filter($this->cash->payments($teamId), static fn (array $row): bool => !$row['cancelled'] && !$row['carriedOver']);
        $expenses = array_filter($this->cash->expenses($teamId), static fn (array $row): bool => !$row['cancelled']);

        return $this->cash->opening($teamId)['balance']
            + array_sum(array_column($payments, 'amount'))
            - array_sum(array_column($expenses, 'amount'));
    }

    /** @return array<string, int> Open cents per person (negative = credit). */
    private function openCents(array $fines, array $payments): array
    {
        $open = [];
        foreach ([[$fines, 1], [$payments, -1]] as [$rows, $sign]) {
            foreach ($rows as $row) {
                if ($row['personId'] !== null && !$row['cancelled']) {
                    $open[$row['personId']] = ($open[$row['personId']] ?? 0) + $sign * $row['amount'];
                }
            }
        }

        return $open;
    }

    /** @return array<string, mixed> The account of one person. */
    private function account(string $personId, array $fines, array $payments): array
    {
        $own = static fn (array $row): bool => $row['personId'] === $personId;

        return [
            'personId' => $personId,
            'name'     => $this->nameOf($personId),
            'open'     => self::francs($this->openCents($fines, $payments)[$personId] ?? 0),
            'fines'    => self::inFrancs(array_values(array_filter($fines, $own))),
            'payments' => self::inFrancs(array_values(array_filter($payments, $own))),
        ];
    }

    /** @return array<int, string> Players and coaches of a team in the current season. */
    private function memberIds(string $teamId): array
    {
        return array_values(array_unique([...$this->reader->currentPlayerIds($teamId), ...$this->reader->currentCoachIds($teamId)]));
    }

    /** @return array<int, string> Persons with a fine or a payment in this cash. */
    private function bookedIds(string $teamId): array
    {
        $ids = [...array_column($this->cash->fines($teamId), 'personId'), ...array_column($this->cash->payments($teamId), 'personId')];

        return array_values(array_unique(array_filter($ids)));
    }

    private function nameOf(string $personId): string
    {
        return (string) $this->personDao->find($personId)?->getDisplayName();
    }

    private function notify(string $personId, string $teamId, string $teamName, string $reason, int $cents, ?string $comment): void
    {
        $amount = self::money($cents);
        $this->mail(
            $personId,
            $teamId,
            "Teamkasse {$teamName}: {$reason} ({$amount})",
            "{$this->nameOf($personId)} hat in der Teamkasse «{$teamName}» eine Strafe erhalten.\n\n"
                . "Grund: {$reason}\nBetrag: {$amount}\n" . ($comment === null ? '' : "Kommentar: {$comment}\n")
        );
    }

    /**
     * Queues a mail about an account to the person and, for a minor, the guardians; a link to the cash is added.
     *
     * @return bool False when nobody has an address.
     */
    private function mail(string $personId, string $teamId, string $subject, string $body): bool
    {
        $addresses = [];
        foreach ([$this->personDao->find($personId), ...$this->guardianship->guardiansOfMinor($personId)] as $recipient) {
            $email = (string) $recipient?->getEmail();
            if ($email !== '') {
                $addresses[strtolower($email)] = $email;
            }
        }
        $base = rtrim((string) Config::get('app.url', ''), '/');
        $body .= "\nZur Teamkasse:\n" . ($base === '' ? '' : $base . '/') . "#/cash/{$teamId}\n";
        $this->queue->enqueue(array_map(
            static fn (string $address): array => ['to' => $address, 'subject' => $subject, 'body' => $body],
            array_values($addresses)
        ));

        return $addresses !== [];
    }

    private static function money(int $cents): string
    {
        return 'CHF ' . number_format($cents / 100, 2, '.', "'");
    }

    /** Reads an amount with sign (negative or zero allowed) and returns cents. */
    private function signedCents(mixed $value, string $field): int
    {
        $text = is_int($value) || is_float($value) || is_string($value) ? trim((string) $value) : '';
        if (preg_match('/^-?\d{1,6}(\.\d{1,2})?$/', $text) !== 1) {
            throw new ValidationException($field, 'Bitte einen Betrag mit höchstens zwei Nachkommastellen eingeben');
        }

        return (int) round((float) $text * 100);
    }

    /** Reads a positive amount with at most two decimals and returns cents. */
    private function cents(mixed $value): int
    {
        $text = is_int($value) || is_float($value) || is_string($value) ? trim((string) $value) : '';
        if (preg_match('/^\d{1,6}(\.\d{1,2})?$/', $text) !== 1 || (float) $text <= 0 || round((float) $text * 100) > self::MAX_CENTS) {
            throw new ValidationException('amount', 'Der Betrag muss grösser als 0 sein und höchstens zwei Nachkommastellen haben');
        }

        return (int) round((float) $text * 100);
    }

    private function text(array $body, string $field, string $label, int $max, bool $required): ?string
    {
        $value = is_scalar($body[$field] ?? null) ? trim((string) $body[$field]) : '';
        if ($value === '' && $required) {
            throw new ValidationException($field, "{$label} ist erforderlich");
        }
        if (mb_strlen($value) > $max) {
            throw new ValidationException($field, "{$label} darf höchstens {$max} Zeichen lang sein");
        }

        return $value === '' ? null : $value;
    }

    private function method(array $body): string
    {
        if (!in_array($body['method'] ?? null, self::METHODS, true)) {
            throw new ValidationException('method', 'Bitte die Zahlungsart wählen');
        }

        return $body['method'];
    }

    /** Reads a date `YYYY-MM-DD`; without one it is today. */
    private function date(array $body, string $field): string
    {
        $value = $body[$field] ?? '';
        if ($value === '' || $value === null) {
            return (new DateTimeImmutable('today'))->format('Y-m-d');
        }
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new ValidationException($field, 'Bitte ein gültiges Datum eingeben');
        }

        return $value;
    }

    private static function francs(int $cents): float
    {
        return $cents / 100;
    }

    private static function inFrancs(array $rows): array
    {
        return array_map(static fn (array $row): array => ['amount' => self::francs($row['amount'])] + $row, $rows);
    }
}
