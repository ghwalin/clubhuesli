<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\GroupMailDao;
use Clubhuesli\Http\Request;
use Clubhuesli\Service\MailQueueSender;
use RuntimeException;

/**
 * Steps of the story «Gruppen-Mails versenden».
 */
trait GroupMailSteps
{
    /** @var GroupMailDao Sent group mails of the scenario. */
    private GroupMailDao $groupMailDao;

    /** @var array<int, array<string, mixed>>|null Mails handed to the transport; null until the queue has run. */
    private ?array $deliveredMails = null;

    /**
     * Stores the contact address of a person.
     */
    #[Given('/^"([^"]*)" hat die Kontakt-E-Mail "([^"]*)"$/')]
    public function thePersonHasTheContactAddress(string $name, string $address): void
    {
        $person = $this->personDao->find($this->idOf($name));
        $person->setContactEmail($address);
        $this->personDao->save($person);
    }

    /**
     * Sends a mail to a group, optionally with a file of the given size.
     */
    #[When('/^ich an die Gruppen? ("[^"]*"(?: und "[^"]*")*) eine Mail mit dem Betreff "([^"]*)" und dem Text \'([^\']*)\' versende(?: mit dem Anhang "([^"]*)" von (\d+) KB)?$/')]
    public function iSendAGroupMail(string $groups, string $subject, string $html, ?string $file = null, ?string $kilobytes = null): void
    {
        $this->deliveredMails = null;
        $this->response       = $this->kernel->handle(Request::create('POST', '/group-mails', [
            'groupIds'    => $this->groupIds($groups),
            'subject'     => $subject,
            'html'        => $html,
            'attachments' => $file === null ? [] : [['name' => $file, 'type' => 'application/pdf', 'content' => base64_encode(str_repeat('x', (int) $kilobytes * 1024))]],
        ]));
    }

    /**
     * Opens the preview of the recipients.
     */
    #[When('/^ich die Empfänger der Gruppen? ("[^"]*"(?: und "[^"]*")*) ansehe$/')]
    public function iPreviewTheRecipients(string $groups): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/group-mails/recipients', ['groupIds' => $this->groupIds($groups)]));
    }

    /**
     * Records the exit date of a membership, relative to today.
     */
    #[Given('/^"([^"]*)" hat im Team "([^"]*)" das Enddatum "([^"]*)"$/')]
    public function theMembershipEnds(string $name, string $group, string $when): void
    {
        foreach ($this->membershipDao->findByPerson($this->idOf($name)) as $membership) {
            if ($membership->getGroupId() === $this->groupId($group)) {
                $membership->setExitDate(new \DateTimeImmutable($when . ' midnight'));
                $this->membershipDao->save($membership);
            }
        }
    }

    /**
     * Opens the preview including the members who have left.
     */
    #[When('/^ich die Empfänger der Gruppe ("[^"]*") mit den Ehemaligen ansehe$/')]
    public function iPreviewWithFormerMembers(string $groups): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/group-mails/recipients', [
            'groupIds' => $this->groupIds($groups), 'includeFormer' => true,
        ]));
    }

    /**
     * Checks the exit date shown for a recipient.
     */
    #[Then('/^zeigt die Vorschau bei "([^"]*)" das Enddatum "([^"]*)"$/')]
    public function thePreviewShowsTheExitDate(string $name, string $when): void
    {
        $expected = (new \DateTimeImmutable($when))->format('Y-m-d');
        foreach ($this->responseData()['recipients'] as $recipient) {
            $index = array_search($name, $recipient['names'], true);
            if ($index !== false && $recipient['exitDates'][$index] === $expected) {
                return;
            }
        }
        throw new RuntimeException('Vorschau: ' . json_encode($this->responseData()['recipients'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Sends a mail after unchecking recipients in the preview.
     */
    #[When('/^ich an die Gruppe ("[^"]*") eine Mail ohne "([^"]*)" versende$/')]
    public function iSendWithoutSomeRecipients(string $groups, string $names): void
    {
        $this->iPreviewTheRecipients($groups);
        $unchecked = array_map('trim', explode(',', $names));
        $excluded  = [];
        foreach ($this->responseData()['recipients'] as $recipient) {
            if (array_intersect($recipient['names'], $unchecked) !== []) {
                $excluded[] = $recipient['key'];
            }
        }
        $this->deliveredMails = null;
        $this->response       = $this->kernel->handle(Request::create('POST', '/group-mails', [
            'groupIds' => $this->groupIds($groups), 'subject' => 'Info', 'html' => '<p>Hallo</p>', 'excluded' => $excluded,
        ]));
    }

    /**
     * Checks the preview.
     */
    #[Then('/^zeigt die Vorschau die Empfänger "([^"]*)" und ohne Adresse "([^"]*)"$/')]
    public function thePreviewShows(string $recipients, string $unreachable): void
    {
        $data   = $this->responseData();
        $names  = implode(', ', array_merge(...array_column($data['recipients'], 'names') ?: [[]]));
        $others = implode(', ', $data['unreachable']);
        if ($names !== $recipients || $others !== $unreachable) {
            throw new RuntimeException("Vorschau: Empfänger «{$names}», ohne Adresse «{$others}»");
        }
    }

    /**
     * Runs the queue and checks who got the mail.
     */
    #[Then('/^erhalten genau "([^"]*)" die Gruppen-Mail$/')]
    public function exactlyTheseReceiveTheMail(string $addresses): void
    {
        $expected = array_map('trim', explode(',', $addresses));
        $actual   = array_column($this->deliver(), 'to');
        sort($expected);
        sort($actual);
        if ($actual !== $expected) {
            throw new RuntimeException('Gruppen-Mail ging an: ' . implode(', ', $actual));
        }
    }

    /**
     * Checks formatting, plain text and attachment of the delivered mail.
     */
    #[Then('/^hat die Gruppen-Mail das HTML \'([^\']*)\', den Text "([^"]*)" und den Anhang "([^"]*)"$/')]
    public function theMailLooksLike(string $html, string $text, string $attachment): void
    {
        $mail    = $this->deliver()[0] ?? throw new RuntimeException('Keine Mail versendet');
        $options = $mail['options'];
        $plain   = str_replace("\n", '\n', $mail['body']);
        $files   = implode(', ', array_column($options->attachments, 'name'));
        if ($options->html !== $html || $plain !== $text || $files !== $attachment) {
            throw new RuntimeException("HTML «{$options->html}», Text «{$plain}», Anhänge «{$files}»");
        }
    }

    /**
     * Checks sender name and answer address of the delivered mail.
     */
    #[Then('/^hat die Gruppen-Mail den Absendernamen "([^"]*)" und die Antwortadresse "([^"]*)"$/')]
    public function theMailHasTheSender(string $name, string $replyTo): void
    {
        $options = ($this->deliver()[0] ?? throw new RuntimeException('Keine Mail versendet'))['options'];
        if ($options->fromName !== $name || $options->replyTo !== $replyTo) {
            throw new RuntimeException("Absender «{$options->fromName}», Antwort an «{$options->replyTo}»");
        }
    }

    /**
     * Opens the log and checks the subjects and delivery status.
     */
    #[Then('/^zeigt das Mail-Protokoll "([^"]*)"$/')]
    public function theLogShows(string $entries): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/group-mails'));
        $actual         = implode('; ', array_map(
            static fn (array $mail): string => "{$mail['senderName']}, {$mail['groupName']}, {$mail['subject']}: {$mail['delivery']['sent']} gesendet, {$mail['delivery']['pending']} wartend",
            $this->responseData()['mails']
        ));
        if ($actual !== $entries) {
            throw new RuntimeException("Protokoll: «{$actual}»");
        }
    }

    /**
     * Runs the queue and then the cleanup of sent mails.
     */
    #[When('/^die versendeten Mails nach (\d+) Tagen gelöscht werden$/')]
    public function sentMailsArePurged(string $days): void
    {
        $this->deliver();
        $this->mailQueueDao->purgeSent((int) $days);
    }

    /**
     * Runs the queue and then the cleanup of failed mails.
     */
    #[When('/^die fehlgeschlagenen Mails nach (\d+) Tagen gelöscht werden$/')]
    public function failedMailsArePurged(string $days): void
    {
        $this->deliver();
        $this->mailQueueDao->purgeFailed((int) $days);
    }

    /**
     * Checks the number of failed mails of the only entry of the log.
     */
    #[Then('/^zeigt das Mail-Protokoll (\d+) fehlgeschlagene Mails?$/')]
    public function theLogShowsFailed(string $number): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/group-mails'));
        $actual         = $this->responseData()['mails'][0]['delivery']['failed'];
        if ($actual !== (int) $number) {
            throw new RuntimeException("{$actual} fehlgeschlagen");
        }
    }

    /**
     * Marks an address as invalid through the API.
     */
    #[When('/^ich die Adresse "([^"]*)" als ungültig markiere$/')]
    public function iMarkTheAddress(string $address): void
    {
        $this->response = $this->kernel->handle(Request::create('PUT', '/email-addresses', ['address' => $address, 'invalid' => true]));
    }

    /**
     * Corrects the address of a person.
     */
    #[When('/^"([^"]*)" bekommt die E-Mail-Adresse "([^"]*)"$/')]
    public function thePersonGetsTheAddress(string $name, string $address): void
    {
        $person = $this->personDao->find($this->idOf($name));
        $person->setEmail($address);
        $this->personDao->save($person);
    }

    /**
     * Checks that no address is marked any more.
     */
    #[Then('/^ist keine Adresse als ungültig markiert$/')]
    public function noAddressIsMarked(): void
    {
        if ($this->invalidEmailDao->all() !== []) {
            throw new RuntimeException('Noch markiert: ' . implode(', ', array_keys($this->invalidEmailDao->all())));
        }
    }

    /**
     * @param string $groups Quoted names, joined with «und».
     *
     * @return array<int, string> Ids of the groups.
     */
    private function groupIds(string $groups): array
    {
        preg_match_all('/"([^"]*)"/', $groups, $names);

        return array_map($this->groupId(...), $names[1]);
    }

    /**
     * Runs the queue once per sent mail.
     *
     * @return array<int, array<string, mixed>> The mails handed to the transport.
     */
    private function deliver(): array
    {
        if ($this->deliveredMails === null) {
            $this->mails->sent = [];
            (new MailQueueSender($this->mailQueueDao, $this->mails, $this->groupMailDao, $this->invalidEmailDao))->run(100);
            $this->deliveredMails = array_values(array_filter($this->mails->sent, static fn (array $mail): bool => isset($mail['options'])));
        }

        return $this->deliveredMails;
    }
}
