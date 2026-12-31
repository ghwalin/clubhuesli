<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\InvalidEmailDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Validation\ValidationException;

/**
 * The e-mail addresses of all persons and their mark «ungültig», for communication, office and admin. Only names and
 * addresses are disclosed.
 */
final class EmailAddressController
{
    /**
     * @param PersonDao       $personDao Persons.
     * @param InvalidEmailDao $invalid   The marks.
     * @param Session         $session   Session of the current request.
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly InvalidEmailDao $invalid,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the addresses: `GET /api/email-addresses`.
     *
     * @return Response Every address once with the persons that have it, ordered by the first name shown.
     */
    public function index(): Response
    {
        $this->requireEditor();

        return Response::ok(['addresses' => $this->addresses()]);
    }

    /**
     * Sets or removes the mark: `PUT /api/email-addresses`.
     *
     * @param Request $request Request with `address` and `invalid` (boolean).
     *
     * @return Response 200.
     *
     * @throws ValidationException When `invalid` is no boolean.
     * @throws HttpException       When no person has the address.
     */
    public function update(Request $request): Response
    {
        $user    = $this->requireEditor();
        $body    = $request->getBody();
        $address = is_string($body['address'] ?? null) ? mb_strtolower(trim($body['address'])) : '';
        if (!is_bool($body['invalid'] ?? null)) {
            throw new ValidationException('invalid', 'Bitte angeben, ob die Adresse ungültig ist');
        }
        if (!in_array($address, array_map(static fn (array $row): string => mb_strtolower($row['address']), $this->addresses()), true)) {
            throw HttpException::notFound('E-Mail-Adresse nicht gefunden');
        }
        if ($body['invalid']) {
            $this->invalid->mark($address, (string) $user->getPersonId());
        } else {
            $this->invalid->unmark($address);
        }

        return Response::ok(['address' => $address, 'invalid' => $body['invalid']]);
    }

    /**
     * @return array<int, array{address: string, invalid: bool, persons: array<int, array{id: string, name: string}>}> The addresses.
     */
    private function addresses(): array
    {
        $marked = $this->invalid->all();
        $rows   = [];
        foreach ($this->personDao->findAll() as $person) {
            foreach ([$person->getEmail(), $person->getContactEmail()] as $address) {
                if ($address === null || $address === '') {
                    continue;
                }
                $key = mb_strtolower($address);
                $rows[$key] ??= ['address' => $address, 'invalid' => isset($marked[$key]), 'persons' => []];
                $rows[$key]['persons'][(string) $person->getId()] = ['id' => (string) $person->getId(), 'name' => $person->getDisplayName()];
            }
        }
        $rows = array_map(static fn (array $row): array => ['persons' => array_values($row['persons'])] + $row, array_values($rows));
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a['persons'][0]['name'], $b['persons'][0]['name']));

        return $rows;
    }

    /**
     * @return User The logged-in person.
     *
     * @throws HttpException Without the right to mark addresses.
     */
    private function requireEditor(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::OFFICE, Role::COMMUNICATION]);
    }
}
