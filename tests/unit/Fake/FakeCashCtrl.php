<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\CashCtrl\Transport;

/**
 * Stand-in for CashCtrl, used by the unit tests and by the stand-in server of the browser tests. It keeps the
 * two traits that matter: an update replaces the whole contact, and validation errors come with HTTP 200.
 * It is built from the documentation and an unofficial specification, not from recorded answers of CashCtrl.
 */
final class FakeCashCtrl implements Transport
{
    private const LISTS = ['addresses', 'contacts', 'bankAccounts'];

    /** @var array<int, array<string, mixed>> Contacts by id. */
    public array $contacts = [];

    /** @var array<int, array{id: int, name: string, parentId?: int}> */
    public array $categories = [['id' => 1, 'name' => 'Mitglieder'], ['id' => 2, 'name' => 'Sponsoren']];

    /** @var string[] Endpoints of all requests that were sent. */
    public array $requests = [];

    /** @var array<string, string> Fields of the last write. */
    public array $lastWrite = [];

    /** @var int|null HTTP status every request answers with instead (outage). */
    public ?int $failWith = null;

    public int $nextId = 100;

    /**
     * Adds a contact and returns its id.
     *
     * @param array<string, mixed> $data
     */
    public function add(array $data): int
    {
        $id                  = $this->nextId++;
        $this->contacts[$id] = ['id' => $id] + $data + [
            'firstName' => '', 'lastName' => '', 'company' => '', 'nr' => '', 'isInactive' => false,
            'addresses' => [], 'contacts' => [], 'bankAccounts' => [],
        ];

        return $id;
    }

    public function send(string $method, string $endpoint, array $params): array
    {
        $this->requests[] = $endpoint;
        if ($this->failWith !== null) {
            return [$this->failWith, ''];
        }
        $answer = match ($endpoint) {
            'person/list.json' => [
                'total' => count($this->contacts),
                'data'  => array_map($this->entry(...), array_slice(array_values($this->contacts), (int) $params['start'], (int) $params['limit'])),
            ],
            'person/read.json'          => ['success' => true, 'data' => $this->contacts[(int) $params['id']]],
            'person/category/list.json' => ['data' => $this->categories],
            'person/create.json'        => $this->write($this->nextId, $params),
            'person/update.json'        => $this->write((int) $params['id'], $params),
            default                     => ['success' => false, 'message' => 'unknown endpoint ' . $endpoint],
        };

        return [200, (string) json_encode($answer)];
    }

    /**
     * @param array<string, string> $params
     *
     * @return array<string, mixed>
     */
    private function write(int $id, array $params): array
    {
        $this->lastWrite = $params;
        if (($params['firstName'] ?? '') . ($params['lastName'] ?? '') . ($params['company'] ?? '') === '') {
            return ['success' => false, 'errors' => [['field' => 'lastName', 'message' => 'This field cannot be empty.']]];
        }
        $data = [];
        foreach ($params as $key => $value) {
            $data[$key] = match (true) {
                in_array($key, self::LISTS, true)    => json_decode($value, true),
                $value === 'true' || $value === 'false' => $value === 'true',
                default                              => $value,
            };
        }
        unset($data['id'], $data['sequenceNumberId']);
        if (isset($this->contacts[$id])) {
            // Full replacement: what was not sent is gone.
            $this->contacts[$id] = ['id' => $id] + $data + [
                'firstName' => '', 'lastName' => '', 'company' => '', 'nr' => '', 'isInactive' => false,
                'addresses' => [], 'contacts' => [], 'bankAccounts' => [],
            ];

            return ['success' => true];
        }
        $data['nr'] ??= 'P-' . $id;

        return ['success' => true, 'insertId' => $this->add($data)];
    }

    /**
     * @param array<string, mixed> $contact
     *
     * @return array<string, mixed> Entry of the list: flat fields instead of the lists.
     */
    private function entry(array $contact): array
    {
        $first = static function (array $items, string $type): array {
            foreach ($items as $item) {
                if ($item['type'] === $type) {
                    return $item;
                }
            }

            return [];
        };
        $address = $first($contact['addresses'], 'MAIN');
        $entry   = array_diff_key($contact, array_flip(self::LISTS));
        foreach (['address', 'zip', 'city', 'country'] as $key) {
            $entry[$key] = $address[$key] ?? null;
        }
        foreach (['emailInvoice' => 'EMAIL_INVOICE', 'emailWork' => 'EMAIL_WORK', 'emailPrivate' => 'EMAIL_PRIVATE'] as $field => $type) {
            $entry[$field] = $first($contact['contacts'], $type)['address'] ?? null;
        }

        return $entry;
    }
}
