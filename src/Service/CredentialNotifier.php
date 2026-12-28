<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\User;
use Throwable;

/**
 * Tells a person by mail that something changed at its ways to log in (a passkey was added or removed, the
 * password was changed or reset). The mail goes to the login address of the account through the mail queue; it
 * never contains a password, a token or a link with a token.
 *
 * A mail that cannot be queued never prevents the change itself: it is only written to the error log.
 */
final class CredentialNotifier
{
    /** A passkey was added. */
    public const PASSKEY_ADDED = 'passkey_added';

    /** A passkey was removed. */
    public const PASSKEY_REMOVED = 'passkey_removed';

    /** The password was changed in the profile. */
    public const PASSWORD_CHANGED = 'password_changed';

    /** The password was reset with the link of «Zugang vergessen». */
    public const PASSWORD_RESET = 'password_reset';

    /** An admin reset the access of the account (passkeys and password removed, new invitation link). */
    public const ACCESS_RESET = 'access_reset';

    /** The e-mail address of the login was changed; the mail goes to the former address. */
    public const EMAIL_CHANGED = 'email_changed';

    /** Personal data was changed in the profile (only the guardians of a minor are told). */
    public const PERSONAL_DATA_CHANGED = 'personal_data_changed';

    /** What a guardian reads, by event; a password reset is not a change in the profile and is not reported to them. */
    private const GUARDIAN_TEXTS = [
        self::PASSKEY_ADDED          => 'hat zum Konto einen Passkey hinzugefügt',
        self::PASSKEY_REMOVED        => 'hat vom Konto einen Passkey entfernt',
        self::PASSWORD_CHANGED       => 'hat das Passwort des Kontos geändert',
        self::EMAIL_CHANGED          => 'hat die E-Mail-Adresse des Kontos geändert',
        self::PERSONAL_DATA_CHANGED  => 'hat im Profil folgende Angaben geändert: %s',
    ];

    /** What happened, by event, as it is written into the mail. */
    private const TEXTS = [
        self::PASSKEY_ADDED    => ['Passkey hinzugefügt', 'Zu deinem Konto wurde ein Passkey hinzugefügt%s.'],
        self::PASSKEY_REMOVED  => ['Passkey entfernt', 'Von deinem Konto wurde ein Passkey entfernt%s.'],
        self::PASSWORD_CHANGED => ['Passwort geändert', 'Das Passwort deines Kontos wurde geändert. Alle anderen Sitzungen wurden beendet.'],
        self::EMAIL_CHANGED    => ['E-Mail-Adresse geändert', 'Die E-Mail-Adresse deines Kontos wurde geändert%s. Diese Nachricht geht an die bisherige Adresse.'],
        self::ACCESS_RESET     => ['Zugang zurückgesetzt', 'Ein Admin hat den Zugang deines Kontos zurückgesetzt. Passwort und Passkeys wurden entfernt und alle Sitzungen beendet. Einen neuen Einladungslink erhältst du von der Geschäftsstelle.'],
        self::PASSWORD_RESET   => ['Passwort zurückgesetzt', 'Das Passwort deines Kontos wurde über «Zugang vergessen» zurückgesetzt. Alle Sitzungen wurden beendet.'],
    ];

    /**
     * @param MailQueueDao   $queue   The mail queue.
     * @param PersonDao|null $persons Persons, to find the guardians of a minor.
     */
    public function __construct(private readonly MailQueueDao $queue, private readonly ?PersonDao $persons = null)
    {
    }

    /**
     * Queues the mail about a change: to the person (not for personal data) and, for a minor, to its guardians.
     *
     * @param User        $user    The account that changed.
     * @param string      $event   One of the constants of this class.
     * @param string|null $label   Name of the passkey, the new address (masked) or the changed fields, depending on the event.
     * @param string|null $address Address to write to instead of the login address (the former address after a change).
     * @param string|null $actorName Who made the change, when it was not the person itself (a guardian).
     */
    public function notify(User $user, string $event, ?string $label = null, ?string $address = null, ?string $actorName = null): void
    {
        try {
            $this->notifyPerson($user, $event, $label, $address);
            $this->notifyGuardians($user, $event, $label, $actorName);
        } catch (Throwable $exception) {
            error_log('Benachrichtigung über die Änderung am Konto nicht vorgemerkt: ' . $exception->getMessage());
        }
    }

    /**
     * Tells a person, and the guardians of a minor, that sensitive data changed. The mail names the fields, never
     * the values.
     *
     * @param NaturalPerson $person    The person whose data changed.
     * @param string        $fields    Names of the changed fields.
     * @param string|null   $actorName Who changed it; null when the person did it.
     */
    public function sensitiveDataChanged(NaturalPerson $person, string $fields, ?string $actorName): void
    {
        try {
            $guardians = $person->isMinor() ? $this->confirmedGuardians((string) $person->getId()) : [];
            $mails     = [];
            foreach ([$person, ...$guardians] as $recipient) {
                $to = $recipient->getEmail();
                if ($to === null || $to === '' || isset($mails[strtolower($to)])) {
                    continue;
                }
                $mails[strtolower($to)] = [
                    'to'      => $to,
                    'subject' => 'Clubhüsli: Sensible Daten geändert',
                    'body'    => sprintf(
                        "Hallo %s\n\nBei %s wurden folgende Angaben geändert%s: %s.\n\nStimmt das nicht? Dann melde dich bei der Geschäftsstelle.\n\nClubhüsli",
                        $recipient->getDisplayName(),
                        $person->getDisplayName(),
                        $actorName === null ? '' : ' (durch ' . $actorName . ')',
                        $fields
                    ),
                ];
            }
            if ($mails !== []) {
                $this->queue->enqueue(array_values($mails));
            }
        } catch (Throwable $exception) {
            error_log('Benachrichtigung über geänderte Daten nicht vorgemerkt: ' . $exception->getMessage());
        }
    }

    /**
     * @return array<int, NaturalPerson> The guardians who may see the profile of the child.
     */
    private function confirmedGuardians(string $childId): array
    {
        if ($this->persons === null) {
            return [];
        }
        $waiting = $this->persons->findUnconfirmedGuardianIds($childId);

        return array_values(array_filter(
            $this->persons->findGuardiansOf($childId),
            static fn (NaturalPerson $guardian): bool => !in_array(strtolower((string) $guardian->getId()), $waiting, true)
        ));
    }

    /**
     * Masks an address for a mail that goes to somebody else: `a***@example.org`.
     *
     * @param string $email The address.
     *
     * @return string The masked address.
     */
    public static function mask(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false || $at < 1 ? '***' : substr($email, 0, 1) . '***' . substr($email, $at);
    }

    /**
     * Queues the mail to the person itself.
     *
     * @param User        $user    The account.
     * @param string      $event   The event.
     * @param string|null $label   Detail of the event.
     * @param string|null $address Address to write to instead of the login address.
     */
    private function notifyPerson(User $user, string $event, ?string $label, ?string $address): void
    {
        $to = $address ?? $user->getEmail();
        if ($to === null || $to === '' || !isset(self::TEXTS[$event])) {
            return;
        }
        [$subject, $text] = self::TEXTS[$event];
        $text = sprintf($text, $label === null || $label === '' ? '' : ($event === self::EMAIL_CHANGED ? ' (neu: ' . $label . ')' : ' («' . $label . '»)'));

        $body = sprintf(
            "Hallo %s\n\n%s\n\nWarst du das nicht? Dann setze dein Passwort über «Zugang vergessen» auf der Anmeldeseite"
            . " zurück und melde dich bei der Geschäftsstelle.\n\nClubhüsli",
            $user->getDisplayName(),
            $text
        );
        $this->queue->enqueue([['to' => $to, 'subject' => 'Clubhüsli: ' . $subject, 'body' => $body]]);
    }

    /**
     * Queues the mails to the guardians when the person is a minor. The mail names what was changed, never the values.
     *
     * @param User        $user  The account.
     * @param string      $event The event.
     * @param string|null $label The changed fields for personal data.
     */
    private function notifyGuardians(User $user, string $event, ?string $label, ?string $actorName): void
    {
        if ($this->persons === null || !isset(self::GUARDIAN_TEXTS[$event])) {
            return;
        }
        $person = $this->persons->find((string) $user->getId());
        if (!$person instanceof NaturalPerson || !$person->isMinor()) {
            return;
        }
        $what  = $actorName === null
            ? sprintf(self::GUARDIAN_TEXTS[$event], (string) $label)
            : sprintf('hat neue Angaben im Profil: %s', (string) $label);
        $mails = [];
        foreach ($this->confirmedGuardians((string) $person->getId()) as $guardian) {
            $to = $guardian->getEmail();
            if ($to === null || $to === '' || isset($mails[strtolower($to)])) {
                continue;
            }
            $mails[strtolower($to)] = [
                'to'      => $to,
                'subject' => 'Clubhüsli: Änderung am Profil von ' . $person->getDisplayName(),
                'body'    => sprintf("Hallo %s\n\n%s %s.%s\n\nDu erhältst diese Nachricht als erziehungsberechtigte Person.\n\nClubhüsli", $guardian->getDisplayName(), $person->getDisplayName(), $what, $actorName === null ? '' : ' Geändert durch ' . $actorName . '.'),
            ];
        }
        if ($mails !== []) {
            $this->queue->enqueue(array_values($mails));
        }
    }
}
