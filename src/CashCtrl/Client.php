<?php

declare(strict_types=1);

namespace Clubhuesli\CashCtrl;

use Closure;

/**
 * The part of the CashCtrl REST API the synchronisation of the persons needs. There is deliberately no
 * method that deletes anything.
 *
 * @see https://app.cashctrl.com/static/help/en/api/index.html
 */
final class Client
{
    /** Entries per page of the person list. */
    private const PAGE_SIZE = 100;

    /** Attempts when CashCtrl answers «too many requests». */
    private const ATTEMPTS = 4;

    /** @var Closure(int): void Waits the given seconds. */
    private readonly Closure $wait;

    /** @var Transport|(Closure(): ?Transport)|null HTTP access, or how to get it when it is first needed. */
    private Transport|Closure|null $transport;

    /**
     * @param Transport|(Closure(): ?Transport)|null $transport HTTP access; null when CashCtrl is not configured.
     * @param (Closure(int): void)|null $wait Waits between the attempts; replaced by tests.
     */
    public function __construct(Transport|Closure|null $transport, ?Closure $wait = null)
    {
        $this->transport = $transport;
        $this->wait = $wait ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    /**
     * Returns every contact, active and inactive. The entries carry the main address and the e-mail
     * addresses as flat fields, not the lists `addresses` and `contacts`.
     *
     * @return array<int, array<string, mixed>> Contacts by their CashCtrl id.
     */
    public function persons(): array
    {
        $persons = [];
        $start   = 0;
        do {
            $answer = $this->call('GET', 'person/list.json', ['start' => (string) $start, 'limit' => (string) self::PAGE_SIZE]);
            $page   = is_array($answer['data'] ?? null) ? $answer['data'] : throw self::unexpected();
            foreach ($page as $person) {
                $persons[(int) $person['id']] = $person;
            }
            $start += self::PAGE_SIZE;
        } while (count($page) === self::PAGE_SIZE && $start < (int) ($answer['total'] ?? PHP_INT_MAX));

        return $persons;
    }

    /**
     * @param int $id CashCtrl id.
     *
     * @return array<string, mixed> The whole contact.
     */
    public function person(int $id): array
    {
        $data = $this->call('GET', 'person/read.json', ['id' => (string) $id])['data'] ?? null;

        return is_array($data) ? $data : throw self::unexpected();
    }

    /**
     * @param array<string, string> $params Fields of the contact.
     *
     * @return int CashCtrl id of the new contact.
     */
    public function createPerson(array $params): int
    {
        $id = (int) ($this->call('POST', 'person/create.json', $params)['insertId'] ?? 0);

        return $id > 0 ? $id : throw self::unexpected();
    }

    /**
     * Replaces a contact: every field that is not sent is cleared by CashCtrl.
     *
     * @param array<string, string> $params Id and all fields of the contact.
     */
    public function updatePerson(array $params): void
    {
        $this->call('POST', 'person/update.json', $params);
    }

    /**
     * @return array<int, array{id: int, name: string, parentId: int|null}> The person categories, sorted by name.
     */
    public function categories(): array
    {
        $categories = [];
        foreach ($this->call('GET', 'person/category/list.json', [])['data'] ?? throw self::unexpected() as $category) {
            $name = (string) ($category['name'] ?? '');
            // Names can be localised: <values><de>…</de><en>…</en></values>
            if (preg_match('#<de>(.*?)</de>#s', $name, $match) === 1) {
                $name = html_entity_decode($match[1], ENT_QUOTES | ENT_XML1);
            }
            $parentId     = (int) ($category['parentId'] ?? 0);
            $categories[] = ['id' => (int) $category['id'], 'name' => $name, 'parentId' => $parentId ?: null];
        }
        usort($categories, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $categories;
    }

    /**
     * @param array<string, string> $params Query or form fields.
     *
     * @return array<string, mixed> The decoded answer.
     *
     * @throws CashCtrlException When CashCtrl is not configured, not reachable or refuses the request.
     */
    private function call(string $method, string $endpoint, array $params): array
    {
        if ($this->transport instanceof Closure) {
            $this->transport = ($this->transport)();
        }
        if ($this->transport === null) {
            throw new CashCtrlException('CashCtrl ist nicht eingerichtet (Organisation und API-Key in den Einstellungen)');
        }
        for ($attempt = 1; ; ++$attempt) {
            [$status, $body] = $this->transport->send($method, $endpoint, $params);
            if ($status !== 429 || $attempt === self::ATTEMPTS) {
                break;
            }
            ($this->wait)(2 ** ($attempt - 1));
        }
        if ($status === 0) {
            throw new CashCtrlException('CashCtrl ist nicht erreichbar');
        }
        if ($status === 401 || $status === 403) {
            throw new CashCtrlException('CashCtrl lehnt den API-Key ab oder ihm fehlt die Berechtigung');
        }
        if ($status === 429) {
            throw new CashCtrlException('CashCtrl erhält zu viele Anfragen, bitte später erneut versuchen');
        }
        $answer = json_decode($body, true);
        if ($status >= 300 || !is_array($answer)) {
            throw new CashCtrlException("CashCtrl meldet einen Fehler (HTTP {$status})");
        }
        // Validation errors come with HTTP 200.
        if (($answer['success'] ?? true) === false) {
            $errors = [];
            foreach ((array) ($answer['errors'] ?? []) as $error) {
                $errors[] = trim((string) ($error['field'] ?? '') . ': ' . (string) ($error['message'] ?? ''), ': ');
            }
            $detail = implode('; ', array_filter($errors)) ?: (string) ($answer['message'] ?? 'unbekannter Fehler');
            throw new CashCtrlException('CashCtrl lehnt die Anfrage ab – ' . $detail);
        }

        return $answer;
    }

    private static function unexpected(): CashCtrlException
    {
        return new CashCtrlException('CashCtrl hat eine unerwartete Antwort geschickt');
    }
}
