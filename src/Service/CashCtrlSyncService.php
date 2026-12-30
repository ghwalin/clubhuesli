<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\CashCtrl\Client;
use Clubhuesli\CashCtrl\ContactMapper;
use Clubhuesli\Dao\CashCtrlLinkDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\LegalPerson;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;
use Closure;

/**
 * Compares the persons with the contacts in CashCtrl and writes what a user has confirmed, one person at a
 * time. Clubhüsli leads; nothing is written without a confirmation and nothing is ever deleted in CashCtrl.
 *
 * A person is active when it belongs to a group in the current season. Compared are the active persons and
 * the persons that are linked to a contact already. The kinds of a difference are:
 * `new` (no contact), `match` (no link, but contacts that may be this person), `changed`, `inactive` and
 * `reactivated`.
 */
final class CashCtrlSyncService
{
    /**
     * @param (Closure(): ?int)|null $sequenceNumberId CashCtrl number range for new contacts without person number.
     */
    public function __construct(
        private readonly Client $client,
        private readonly CashCtrlLinkDao $linkDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly ?Closure $sequenceNumberId = null,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>> One row per person with a difference, sorted by name.
     */
    public function differences(): array
    {
        $active   = $this->activeIds();
        $links    = $this->linkDao->findAll();
        $contacts = $this->client->persons();
        $persons  = [];
        foreach ($this->personDao->findAll() as $person) {
            $persons[(string) $person->getId()] = $person;
        }

        $rows = [];
        // Persons that exist, then the links of deleted persons.
        foreach (array_unique([...array_keys($persons), ...array_keys($links)]) as $id) {
            $row = $this->row((string) $id, $persons[$id] ?? null, isset($active[$id]), $links, $contacts);
            if ($row !== null) {
                // Shown to the user only; groups are not written to CashCtrl.
                $rows[] = $row + ['groups' => $active[$id] ?? []];
            }
        }
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * Carries out what the user confirmed for one person.
     *
     * @param string      $personId   Id of the person.
     * @param string      $action     `create`, `link` or `apply`.
     * @param string      $signature  Signature of the row the user has seen.
     * @param int|null    $contactId  `link`: the chosen contact.
     * @param int|null    $categoryId `create`: the chosen category.
     *
     * @return array{row: array<string, mixed>|null, warnings: string[]} What is left to do for the person.
     *
     * @throws HttpException       When the row has changed since the user saw it.
     * @throws ValidationException When the choice is not possible.
     */
    public function confirm(string $personId, string $action, string $signature, ?int $contactId = null, ?int $categoryId = null): array
    {
        $links    = $this->linkDao->findAll();
        $contacts = $this->client->persons();
        $person   = $this->personDao->find($personId);
        $row      = $this->row($personId, $person, isset($this->activeIds()[$personId]), $links, $contacts);
        if ($row === null || !hash_equals($row['signature'], $signature)) {
            throw new HttpException(409, 'Die Angaben haben sich inzwischen geändert. Bitte die Ansicht neu laden und erneut prüfen.');
        }
        $allowed = match ($row['kind']) {
            'new'   => ['create'],
            'match' => ['create', 'link'],
            default => ['apply'],
        };
        if (!in_array($action, $allowed, true)) {
            throw HttpException::badRequest('Diese Aktion passt nicht zur Anpassung');
        }

        $warnings = match ($action) {
            'create' => $this->create($person, $categoryId, $contacts),
            'link'   => $this->link($person, $row, $contactId, $contacts),
            'apply'  => $this->apply($personId, $person, $links[$personId], $row['kind'], $contacts),
        };

        $links = $this->linkDao->findAll();
        $active = $this->activeIds();
        $left   = $this->row($personId, $this->personDao->find($personId), isset($active[$personId]), $links, $this->client->persons());
        if ($left !== null) {
            $left['groups'] = $active[$personId] ?? [];
        }

        return ['row' => $left, 'warnings' => $warnings];
    }

    /**
     * @return array<string, mixed> Ids of the active persons as keys.
     *
     * @throws HttpException When there is no current season: everybody would look inactive.
     */
    private function activeIds(): array
    {
        if ($this->reader->currentSeason() === null) {
            throw new HttpException(422, 'Es gibt keine aktuelle Saison. Ohne sie lässt sich nicht abgleichen.');
        }

        return $this->reader->groupNamesByPerson();
    }

    /**
     * @param array<string, int>                $links    Contact ids by person id.
     * @param array<int, array<string, mixed>>  $contacts Entries of the person list by contact id.
     *
     * @return array<string, mixed>|null The row of a person, or null when there is nothing to do.
     */
    private function row(string $id, ?AbstractPerson $person, bool $active, array $links, array $contacts): ?array
    {
        $contactId = $links[$id] ?? null;
        $contact   = $contactId === null ? null : ($contacts[$contactId] ?? null);

        if ($person === null) {
            // Deleted in Clubhüsli: only the flag is left to set.
            if ($contact === null || self::isInactive($contact)) {
                return null;
            }

            return self::build($id, self::contactName($contact) . ' (in Clubhüsli gelöscht)', 'inactive', [self::statusChange(true)]);
        }

        $desired = ContactMapper::desired($person);
        if ($contact === null) {
            if (!$active) {
                return null;
            }
            if ($contactId !== null) {
                $desired['warnings'][] = 'Der verknüpfte Kontakt fehlt in CashCtrl';
            }
            $candidates = $contactId === null ? $this->candidates($person, $desired, $links, $contacts) : [];

            return self::build(
                $id,
                $person->getDisplayName(),
                $candidates === [] ? 'new' : 'match',
                ContactMapper::newValues($desired),
                $desired['warnings'],
                $candidates
            );
        }

        $flagDiffers = self::isInactive($contact) === $active;
        if (!$flagDiffers && ContactMapper::differencesToEntry($desired, $contact) === []) {
            return null;
        }
        // The list has flat fields only; the whole contact decides.
        $changes = ContactMapper::differencesToContact($desired, $this->client->person((int) $contactId));
        if ($flagDiffers) {
            $changes[] = self::statusChange(!$active);
        }
        if ($changes === []) {
            return null;
        }
        $kind = !$flagDiffers ? 'changed' : ($active ? 'reactivated' : 'inactive');

        return self::build($id, $person->getDisplayName(), $kind, $changes, $desired['warnings']);
    }

    /**
     * Contacts that may be this person: same person number, e-mail address or name, and not linked yet.
     *
     * @param array<string, mixed>             $desired
     * @param array<string, int>               $links
     * @param array<int, array<string, mixed>> $contacts
     *
     * @return array<int, array<string, mixed>> The best matches first.
     */
    private function candidates(AbstractPerson $person, array $desired, array $links, array $contacts): array
    {
        $taken = array_flip($links);
        $same  = static fn (mixed $a, ?string $b): bool => $b !== null && trim($b) !== ''
            && mb_strtolower(trim((string) $a)) === mb_strtolower(trim($b));
        $found = [];
        foreach ($contacts as $contactId => $contact) {
            if (isset($taken[$contactId])) {
                continue;
            }
            $by = [];
            if ($same($contact['nr'] ?? '', $person->getPersonNumber())) {
                $by[] = 'Personennummer';
            }
            foreach (['emailInvoice', 'emailWork', 'emailPrivate'] as $field) {
                if ($same($contact[$field] ?? '', $person->getEmail())) {
                    $by[] = 'E-Mail';
                    break;
                }
            }
            $sameName = $person instanceof LegalPerson
                ? $same($contact['company'] ?? '', $desired['names']['company'])
                : $person instanceof NaturalPerson && $same($contact['firstName'] ?? '', $person->getFirstName())
                    && $same($contact['lastName'] ?? '', $person->getLastName());
            if ($sameName) {
                $by[] = 'Name';
            }
            if ($by === []) {
                continue;
            }
            $number = trim((string) ($contact['nr'] ?? ''));
            $holder = $number === '' ? null : $this->personDao->findByPersonNumber($number);
            $found[] = [
                'id'           => (int) $contactId,
                'name'         => self::contactName($contact),
                'address'      => ContactMapper::addressLine($contact),
                'email'        => (string) ($contact['emailInvoice'] ?? '') ?: (string) ($contact['emailPrivate'] ?? '') ?: (string) ($contact['emailWork'] ?? ''),
                'number'       => $number,
                'matchedBy'    => $by,
                'inactive'     => self::isInactive($contact),
                'numberChange' => $number === '' || $number === $person->getPersonNumber() ? null : ['old' => (string) $person->getPersonNumber(), 'new' => $number],
                'numberHolder' => $holder === null || $holder->getId() === $person->getId() ? null : $holder->getDisplayName(),
            ];
        }
        $strength = static fn (array $c): int => (in_array('Personennummer', $c['matchedBy'], true) ? 4 : 0)
            + (in_array('Name', $c['matchedBy'], true) ? 2 : 0) + (in_array('E-Mail', $c['matchedBy'], true) ? 1 : 0);
        usort($found, static fn (array $a, array $b): int => $strength($b) <=> $strength($a));

        return $found;
    }

    /**
     * @param array<int, array<string, mixed>> $contacts
     *
     * @return string[] Warnings.
     */
    private function create(AbstractPerson $person, ?int $categoryId, array $contacts): array
    {
        if ($categoryId === null || !in_array($categoryId, array_column($this->client->categories(), 'id'), true)) {
            throw new ValidationException('categoryId', 'Bitte eine Kategorie wählen');
        }
        $desired = ContactMapper::desired($person);
        $params  = ContactMapper::createParams($desired) + ['categoryId' => (string) $categoryId];
        $number  = $person->getPersonNumber();
        // A number another contact has already is left to CashCtrl.
        if ($number !== null && !in_array($number, array_map(static fn (array $c): string => (string) ($c['nr'] ?? ''), $contacts), true)) {
            $params['nr'] = $number;
        } elseif (($range = $this->sequenceNumberId === null ? null : ($this->sequenceNumberId)()) !== null) {
            $params['sequenceNumberId'] = (string) $range;
        }
        $contactId = $this->client->createPerson($params);
        // Stored at once, so that a later error cannot lead to a second contact.
        $this->linkDao->save((string) $person->getId(), $contactId);

        $assigned = (string) ($this->client->person($contactId)['nr'] ?? '');
        if ($assigned === '') {
            return ['CashCtrl hat dem Kontakt keine Nummer vergeben'];
        }

        return $this->adoptNumber($person, $assigned);
    }

    /**
     * @param array<string, mixed>             $row
     * @param array<int, array<string, mixed>> $contacts
     *
     * @return string[] Warnings.
     */
    private function link(AbstractPerson $person, array $row, ?int $contactId, array $contacts): array
    {
        if ($contactId === null || !in_array($contactId, array_column($row['candidates'], 'id'), true)) {
            throw new ValidationException('contactId', 'Bitte einen der vorgeschlagenen Kontakte wählen');
        }
        $number = trim((string) ($contacts[$contactId]['nr'] ?? ''));
        $holder = $number === '' ? null : $this->personDao->findByPersonNumber($number);
        if ($holder !== null && $holder->getId() !== $person->getId()) {
            throw new ValidationException('contactId', "Die Personennummer {$number} ist bereits bei {$holder->getDisplayName()} erfasst: nicht verknüpft");
        }
        $this->linkDao->save((string) $person->getId(), $contactId);

        return $number === '' ? [] : $this->adoptNumber($person, $number);
    }

    /**
     * Takes over the number of the contact as person number. A number that does not fit is reported, never cut.
     *
     * @return string[] Warnings.
     */
    private function adoptNumber(AbstractPerson $person, string $number): array
    {
        if ($number === $person->getPersonNumber()) {
            return [];
        }
        try {
            Validator::optionalPersonNumber($number);
        } catch (ValidationException) {
            return ["Die Nummer «{$number}» aus CashCtrl passt nicht als Personennummer und wurde nicht übernommen"];
        }
        $holder = $this->personDao->findByPersonNumber($number);
        if ($holder !== null && $holder->getId() !== $person->getId()) {
            return ["Die Nummer «{$number}» ist bereits bei {$holder->getDisplayName()} erfasst und wurde nicht übernommen"];
        }
        $this->personDao->updatePersonNumber((string) $person->getId(), $number);

        return [];
    }

    /**
     * Writes the differences of a linked contact.
     *
     * @param array<int, array<string, mixed>> $contacts
     *
     * @return string[] Warnings.
     */
    private function apply(string $personId, ?AbstractPerson $person, int $contactId, string $kind, array $contacts): array
    {
        $before   = $this->client->person($contactId);
        $desired  = $person === null ? null : ContactMapper::desired($person);
        $inactive = $person === null || !isset($this->activeIds()[$personId]);
        $this->client->updatePerson(ContactMapper::updateParams($before, $desired, $inactive));

        if ($person === null) {
            $this->linkDao->delete($personId);
        } else {
            $this->linkDao->save($personId, $contactId);
        }
        $lost = ContactMapper::unexpectedChanges($before, $this->client->person($contactId), array_keys($desired['names'] ?? []));

        return $lost === [] ? [] : ['In CashCtrl haben sich weitere Angaben geändert, bitte prüfen: ' . implode(', ', $lost)];
    }

    /**
     * @param array<int, array{field: string, old: string, new: string}> $changes
     * @param string[]                                                  $warnings
     * @param array<int, array<string, mixed>>                          $candidates
     *
     * @return array<string, mixed>
     */
    private static function build(string $id, string $name, string $kind, array $changes, array $warnings = [], array $candidates = []): array
    {
        return [
            'personId'   => $id,
            'name'       => $name,
            'kind'       => $kind,
            'changes'    => $changes,
            'warnings'   => $warnings,
            'candidates' => $candidates,
            // What the user confirms must still be what is written.
            'signature'  => hash('sha256', (string) json_encode([$kind, $changes, $candidates])),
        ];
    }

    /** @return array{field: string, old: string, new: string} */
    private static function statusChange(bool $inactive): array
    {
        return ['field' => 'Status', 'old' => $inactive ? 'aktiv' : 'inaktiv', 'new' => $inactive ? 'inaktiv' : 'aktiv'];
    }

    /** @param array<string, mixed> $contact */
    private static function isInactive(array $contact): bool
    {
        return filter_var($contact['isInactive'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** @param array<string, mixed> $contact */
    private static function contactName(array $contact): string
    {
        $company = trim((string) ($contact['company'] ?? ''));

        return $company !== '' ? $company : trim(($contact['firstName'] ?? '') . ' ' . ($contact['lastName'] ?? ''));
    }
}
