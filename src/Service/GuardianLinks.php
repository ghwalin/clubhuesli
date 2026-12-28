<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Throwable;

/**
 * Records who linked and who confirmed a guardian, asks the office to confirm a link entered by a coach and tells
 * the guardians the child already has.
 */
final class GuardianLinks
{
    public function __construct(
        private readonly PersonDao $persons,
        private readonly UserDao $users,
        private readonly AuditLogDao $auditLog,
        private readonly MailQueueDao $queue,
    ) {
    }

    /**
     * @param NaturalPerson $child     The child.
     * @param NaturalPerson $guardian  The newly linked guardian.
     * @param User          $actor     Who linked them.
     * @param bool          $confirmed Whether the link is confirmed already.
     */
    public function linked(NaturalPerson $child, NaturalPerson $guardian, User $actor, bool $confirmed): void
    {
        $this->auditLog->logGuardianship('guardian_linked', (string) $child->getId(), $actor->getPersonId(), $guardian->getDisplayName());
        if ($confirmed) {
            return;
        }
        try {
            $mails = [];
            $office = $this->users->findByRole(Role::OFFICE) ?: $this->users->findByRole(Role::ADMIN);
            foreach ($office as $user) {
                $mails[strtolower((string) $user->getEmail())] = $this->mail(
                    (string) $user->getEmail(),
                    'Erziehungsberechtigte bestätigen',
                    $user->getDisplayName(),
                    sprintf(
                        "%s hat %s (%s) als erziehungsberechtigte Person von %s erfasst.\n\nBitte prüfe das, am besten bei den Eltern über einen Kontakt, den nicht diese Person erfasst hat, und bestätige oder entferne die Verknüpfung im Formular von %s.",
                        $actor->getDisplayName(),
                        $guardian->getDisplayName(),
                        $guardian->getEmail(),
                        $child->getDisplayName(),
                        $child->getDisplayName()
                    )
                );
            }
            $waiting = $this->persons->findUnconfirmedGuardianIds((string) $child->getId());
            foreach ($this->persons->findGuardiansOf((string) $child->getId()) as $known) {
                $to = (string) $known->getEmail();
                if ($to === '' || $known->getId() === $guardian->getId() || in_array(strtolower((string) $known->getId()), $waiting, true)) {
                    continue;
                }
                $mails[strtolower($to)] ??= $this->mail(
                    $to,
                    'Neue erziehungsberechtigte Person',
                    $known->getDisplayName(),
                    sprintf(
                        "%s hat %s als erziehungsberechtigte Person von %s erfasst. Die Geschäftsstelle prüft das.\n\nStimmt das nicht? Dann melde dich bei der Geschäftsstelle.",
                        $actor->getDisplayName(),
                        $guardian->getDisplayName(),
                        $child->getDisplayName()
                    )
                );
            }
            unset($mails['']);
            if ($mails !== []) {
                $this->queue->enqueue(array_values($mails));
            }
        } catch (Throwable $exception) {
            // The link is stored; the person form shows that it waits for a confirmation.
            error_log('Benachrichtigung zur Verknüpfung nicht vorgemerkt: ' . $exception->getMessage());
        }
    }

    public function confirmed(NaturalPerson $child, NaturalPerson $guardian, User $actor): void
    {
        $this->auditLog->logGuardianship('guardian_confirmed', (string) $child->getId(), $actor->getPersonId(), $guardian->getDisplayName());
    }

    /** @return array{to: string, subject: string, body: string} */
    private function mail(string $to, string $subject, string $name, string $text): array
    {
        return ['to' => $to, 'subject' => 'Clubhüsli: ' . $subject, 'body' => "Hallo {$name}\n\n{$text}\n\nClubhüsli"];
    }
}
