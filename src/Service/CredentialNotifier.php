<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\MailQueueDao;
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

    /** What happened, by event, as it is written into the mail. */
    private const TEXTS = [
        self::PASSKEY_ADDED    => ['Passkey hinzugefügt', 'Zu deinem Konto wurde ein Passkey hinzugefügt%s.'],
        self::PASSKEY_REMOVED  => ['Passkey entfernt', 'Von deinem Konto wurde ein Passkey entfernt%s.'],
        self::PASSWORD_CHANGED => ['Passwort geändert', 'Das Passwort deines Kontos wurde geändert. Alle anderen Sitzungen wurden beendet.'],
        self::PASSWORD_RESET   => ['Passwort zurückgesetzt', 'Das Passwort deines Kontos wurde über «Zugang vergessen» zurückgesetzt. Alle Sitzungen wurden beendet.'],
    ];

    /**
     * @param MailQueueDao $queue The mail queue.
     */
    public function __construct(private readonly MailQueueDao $queue)
    {
    }

    /**
     * Queues the mail about a change.
     *
     * @param User        $user  The account that changed.
     * @param string      $event One of the constants of this class.
     * @param string|null $label Name of the passkey, if the change concerns one.
     */
    public function notify(User $user, string $event, ?string $label = null): void
    {
        $address = $user->getEmail();
        if ($address === null || $address === '' || !isset(self::TEXTS[$event])) {
            return;
        }
        [$subject, $text] = self::TEXTS[$event];
        $text = sprintf($text, $label === null || $label === '' ? '' : ' («' . $label . '»)');

        $body = sprintf(
            "Hallo %s\n\n%s\n\nWarst du das nicht? Dann setze dein Passwort über «Zugang vergessen» auf der Anmeldeseite"
            . " zurück und melde dich bei der Geschäftsstelle.\n\nClubhüsli",
            $user->getDisplayName(),
            $text
        );
        try {
            $this->queue->enqueue([['to' => $address, 'subject' => 'Clubhüsli: ' . $subject, 'body' => $body]]);
        } catch (Throwable $exception) {
            error_log('Benachrichtigung über die Änderung der Anmeldemethoden nicht vorgemerkt: ' . $exception->getMessage());
        }
    }
}
