<?php

declare(strict_types=1);

namespace Clubhuesli\CashCtrl;

use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\LegalPerson;
use Clubhuesli\Model\NaturalPerson;

/**
 * Maps a person to a CashCtrl contact. Clubhüsli manages the names, the main address, the e-mail address for
 * invoices and the inactive flag; everything else of a contact belongs to CashCtrl and is sent back unchanged.
 */
final class ContactMapper
{
    /** CashCtrl limit of the company name. */
    private const COMPANY_LENGTH = 100;

    /** Single values `person/update.json` accepts; whatever is not sent is cleared. */
    private const SCALARS = [
        'firstName', 'lastName', 'company', 'altName', 'bankData', 'categoryId', 'certificateTemplateId', 'color', 'custom',
        'dateBirth', 'department', 'discountPercentage', 'industry', 'insuranceMemberNr', 'insuranceNr',
        'isAutoFillResponsiblePerson', 'isCustomer', 'isEmployee', 'isFamily', 'isInactive', 'isInsurance', 'isVendor',
        'language', 'locationId', 'notes', 'nr', 'position', 'sequenceNumberId', 'ssn', 'superiorId', 'titleId', 'userId',
        'vatUid',
    ];

    /** Lists `person/update.json` accepts as JSON. */
    private const LISTS = [
        'addresses', 'contacts', 'bankAccounts', 'attachments', 'servicePeriods', 'children', 'insuranceContracts',
        'certificateValues',
    ];

    /** Writable keys of the list entries whose format is known. */
    private const ITEM_KEYS = [
        'addresses'    => ['type', 'address', 'zip', 'city', 'canton', 'country', 'company', 'firstName', 'lastName', 'isHideCompany', 'isHideName'],
        'contacts'     => ['type', 'address', 'notes'],
        'bankAccounts' => ['type', 'iban', 'bic', 'notes'],
        'attachments'  => ['fileId'],
    ];

    /** Keys of list entries CashCtrl sets itself. */
    private const SERVER_KEYS = ['id', 'personId', 'pos', 'created', 'createdBy', 'lastUpdated', 'lastUpdatedBy'];

    /**
     * Returns the values Clubhüsli wants a contact to have. A value it does not know (incomplete address, no
     * e-mail) is null: it neither counts as a difference nor removes anything.
     *
     * @return array{names: array<string, string>, address: array<string, string>|null, email: string|null, warnings: string[]}
     */
    public static function desired(AbstractPerson $person): array
    {
        $warnings = [];
        $names    = [];
        if ($person instanceof LegalPerson) {
            $name = (string) $person->getName();
            if (mb_strlen($name) > self::COMPANY_LENGTH) {
                $name       = trim(mb_substr($name, 0, self::COMPANY_LENGTH));
                $warnings[] = 'Der Firmenname wird auf ' . self::COMPANY_LENGTH . ' Zeichen gekürzt';
            }
            $names = [
                'company'   => $name,
                'firstName' => (string) $person->getContactFirstName(),
                'lastName'  => (string) $person->getContactLastName(),
            ];
        } elseif ($person instanceof NaturalPerson) {
            $names = ['firstName' => (string) $person->getFirstName(), 'lastName' => (string) $person->getLastName()];
        }

        $address = null;
        if ($person->hasCompleteAddress()) {
            $country = CountryCodes::alpha3($person->getCountry());
            if ($country === null) {
                $warnings[] = 'Unbekannter Ländercode «' . $person->getCountry() . '»: die Adresse wird nicht übertragen';
            } else {
                $address = [
                    'address' => (string) $person->getAddress(),
                    'zip'     => (string) $person->getZip(),
                    'city'    => (string) $person->getCity(),
                    'country' => $country,
                ];
            }
        }

        return ['names' => $names, 'address' => $address, 'email' => $person->getEmail(), 'warnings' => $warnings];
    }

    /**
     * Compares with an entry of the person list, which has the main address and the invoice e-mail as flat fields.
     *
     * @param array<string, mixed> $desired Result of {@see desired()}.
     * @param array<string, mixed> $entry   Entry of `person/list.json`.
     *
     * @return array<int, array{field: string, old: string, new: string}> The differences.
     */
    public static function differencesToEntry(array $desired, array $entry): array
    {
        return self::differences($desired, $entry, $entry, (string) ($entry['emailInvoice'] ?? ''));
    }

    /**
     * Compares with a whole contact.
     *
     * @param array<string, mixed> $desired Result of {@see desired()}.
     * @param array<string, mixed> $contact Data of `person/read.json`.
     *
     * @return array<int, array{field: string, old: string, new: string}> The differences.
     */
    public static function differencesToContact(array $desired, array $contact): array
    {
        return self::differences(
            $desired,
            $contact,
            self::firstOfType($contact['addresses'] ?? [], 'MAIN') ?? [],
            (string) (self::firstOfType($contact['contacts'] ?? [], 'EMAIL_INVOICE')['address'] ?? '')
        );
    }

    /**
     * Returns everything a new contact gets, as field changes for the preview.
     *
     * @param array<string, mixed> $desired Result of {@see desired()}.
     *
     * @return array<int, array{field: string, old: string, new: string}> The values.
     */
    public static function newValues(array $desired): array
    {
        return self::differences($desired, [], [], '');
    }

    /**
     * @param array<string, mixed> $desired Result of {@see desired()}.
     *
     * @return array<string, string> Fields of `person/create.json` (without category and number).
     */
    public static function createParams(array $desired): array
    {
        $params = $desired['names'] + ['company' => '', 'firstName' => '', 'lastName' => ''];
        if ($desired['address'] !== null) {
            $params['addresses'] = self::json([['type' => 'MAIN'] + $desired['address']]);
        }
        if ($desired['email'] !== null) {
            $params['contacts'] = self::json([['type' => 'EMAIL_INVOICE', 'address' => $desired['email']]]);
        }

        return $params;
    }

    /**
     * Builds the complete update of a contact: its current data with the managed values replaced. CashCtrl
     * treats a missing field as empty, so every writable field is sent.
     *
     * @param array<string, mixed> $contact Data of `person/read.json`.
     * @param array<string, mixed>|null $desired Result of {@see desired()}; null changes the flag only.
     * @param bool                 $inactive Whether the contact is marked inactive.
     *
     * @return array<string, string> Fields of `person/update.json`.
     */
    public static function updateParams(array $contact, ?array $desired, bool $inactive): array
    {
        $params = ['id' => (string) $contact['id']];
        foreach (self::SCALARS as $key) {
            $value = self::scalar($contact, $key);
            if ($value !== null) {
                $params[$key] = $value;
            }
        }
        $lists = [];
        foreach (self::LISTS as $key) {
            $lists[$key] = self::items($contact, $key);
        }
        if ($desired !== null) {
            $params = array_merge($params, $desired['names']);
            if ($desired['address'] !== null) {
                $lists['addresses'] = self::replace($lists['addresses'], 'MAIN', $desired['address']);
            }
            if ($desired['email'] !== null) {
                $lists['contacts'] = self::replace($lists['contacts'], 'EMAIL_INVOICE', ['address' => $desired['email']]);
            }
        }
        foreach ($lists as $key => $items) {
            if ($items !== []) {
                $params[$key] = self::json($items);
            }
        }
        $params['isInactive'] = $inactive ? 'true' : 'false';
        // Marked mandatory by CashCtrl, even when empty.
        $params += ['company' => '', 'firstName' => '', 'lastName' => ''];

        return $params;
    }

    /**
     * Safety net after an update: names the data of CashCtrl that changed although Clubhüsli does not manage it.
     *
     * @param array<string, mixed> $before  Contact before the update.
     * @param array<string, mixed> $after   Contact after the update.
     * @param string[]             $managed Name fields Clubhüsli has written.
     *
     * @return string[] Names of the changed fields.
     */
    public static function unexpectedChanges(array $before, array $after, array $managed): array
    {
        $changed = [];
        foreach (array_diff(self::SCALARS, $managed, ['isInactive', 'sequenceNumberId']) as $key) {
            if (self::scalar($before, $key) !== self::scalar($after, $key)) {
                $changed[] = $key;
            }
        }
        foreach (self::LISTS as $key) {
            $others = static function (array $contact) use ($key): array {
                $items = self::items($contact, $key);
                $own   = ['addresses' => 'MAIN', 'contacts' => 'EMAIL_INVOICE'][$key] ?? null;
                if ($own !== null) {
                    foreach ($items as $index => $item) {
                        if (($item['type'] ?? null) === $own) {
                            unset($items[$index]);
                            break;
                        }
                    }
                }

                return array_values($items);
            };
            if ($others($before) != $others($after)) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    /**
     * Formats an address on one line.
     *
     * @param array<string, mixed> $address Keys `address`, `zip`, `city`, `country`.
     */
    public static function addressLine(array $address): string
    {
        $street  = str_replace(["\r\n", "\n"], ', ', trim((string) ($address['address'] ?? '')));
        $city    = trim(($address['zip'] ?? '') . ' ' . ($address['city'] ?? ''));
        $country = (string) ($address['country'] ?? '');

        return implode(', ', array_filter([$street, $city, $country === 'CHE' ? '' : $country]));
    }

    /**
     * @param array<string, mixed> $desired Result of {@see desired()}.
     * @param array<string, mixed> $names   Contact with the name fields.
     * @param array<string, mixed> $address Its main address.
     * @param string               $email   Its invoice e-mail address.
     *
     * @return array<int, array{field: string, old: string, new: string}>
     */
    private static function differences(array $desired, array $names, array $address, string $email): array
    {
        $labels  = ['company' => 'Firma', 'firstName' => 'Vorname', 'lastName' => 'Nachname'];
        $changes = [];
        foreach ($desired['names'] as $key => $value) {
            $old = (string) ($names[$key] ?? '');
            if (trim($old) !== trim($value)) {
                $changes[] = ['field' => $labels[$key], 'old' => $old, 'new' => $value];
            }
        }
        if ($desired['address'] !== null) {
            foreach ($desired['address'] as $key => $value) {
                if (str_replace("\r\n", "\n", trim((string) ($address[$key] ?? ''))) !== $value) {
                    $changes[] = ['field' => 'Adresse', 'old' => self::addressLine($address), 'new' => self::addressLine($desired['address'])];
                    break;
                }
            }
        }
        if ($desired['email'] !== null && strcasecmp($email, $desired['email']) !== 0) {
            $changes[] = ['field' => 'E-Mail', 'old' => $email, 'new' => $desired['email']];
        }

        return $changes;
    }

    /** @return array<string, mixed>|null */
    private static function firstOfType(mixed $items, string $type): ?array
    {
        foreach (is_array($items) ? $items : [] as $item) {
            if (($item['type'] ?? null) === $type) {
                return $item;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $contact */
    private static function scalar(array $contact, string $key): ?string
    {
        $value = $contact[$key] ?? null;
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        // Dates are read with a time, but written without.
        return $key === 'dateBirth' ? substr((string) $value, 0, 10) : (string) $value;
    }

    /**
     * @param array<string, mixed> $contact
     *
     * @return array<int|string, mixed> The entries of a list, reduced to what can be written.
     */
    private static function items(array $contact, string $key): array
    {
        $items = $contact[$key] ?? [];
        if (!is_array($items)) {
            return [];
        }
        if ($key === 'certificateValues') {
            return $items;
        }

        return array_values(array_map(static function (mixed $item) use ($key): mixed {
            if (!is_array($item)) {
                return $item;
            }
            $item = isset(self::ITEM_KEYS[$key])
                ? array_intersect_key($item, array_flip(self::ITEM_KEYS[$key]))
                : array_diff_key($item, array_flip(self::SERVER_KEYS));

            return array_filter($item, static fn (mixed $value): bool => $value !== null);
        }, $items));
    }

    /**
     * Changes the first entry of a type, or adds one.
     *
     * @param array<int, mixed>     $items
     * @param array<string, string> $values
     *
     * @return array<int, mixed>
     */
    private static function replace(array $items, string $type, array $values): array
    {
        foreach ($items as $index => $item) {
            if (($item['type'] ?? null) === $type) {
                // The canton belongs to the old postal code.
                if (isset($values['zip']) && ($item['zip'] ?? null) !== $values['zip']) {
                    unset($item['canton']);
                }
                $items[$index] = array_merge($item, $values);

                return $items;
            }
        }
        $items[] = ['type' => $type] + $values;

        return $items;
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
