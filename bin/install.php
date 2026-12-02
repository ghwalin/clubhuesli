<?php
/**
 * Creates the first account: a natural person that gets a role and a password.
 *
 * The schema must already exist: the application's database user has no
 * CREATE TABLE privilege, so an administrator loads database/schema.sql
 * directly on the database server (see README, installation).
 *
 * Usage: php bin/install.php <e-mail> <first name> <last name> <password> [roles]
 * Roles: admin, office or both separated by a comma (default: admin).
 * An existing natural person with this e-mail address and name gets the account.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Config;
use Clubhuesli\Dao\Database;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\NaturalPerson;

/** @var list<string> The tables of database/schema.sql; keep in sync with that file. */
const REQUIRED_TABLES = ['person', 'natural_person', 'team_member', 'legal_person', 'guardianship'];

/**
 * Makes sure the schema is loaded before the script touches a table.
 *
 * The application's database user may not create tables, so a missing schema
 * is a setup step the administrator still has to do, not an error this script
 * can fix.
 *
 * @param PDO $connection The connection to check.
 *
 * @throws RuntimeException When tables of database/schema.sql are missing.
 */
function assertSchemaLoaded(PDO $connection): void
{
    $statement = $connection->query('SHOW TABLES');
    $existing  = $statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN);

    $missing = array_values(array_diff(REQUIRED_TABLES, $existing));
    if ($missing === []) {
        return;
    }

    /** @var array{name?: string} $db */
    $db       = Config::get('db', []);
    $database = $db['name'] ?? 'clubhuesli';

    throw new RuntimeException(
        'das Schema ist nicht geladen, es fehlen die Tabellen: ' . implode(', ', $missing) . '.'
        . PHP_EOL . 'Bitte zuerst Schritt 3 der Installation ausführen (als DB-Administrator):'
        . PHP_EOL . '  mysql -u root -p ' . $database . ' < database/schema.sql'
    );
}

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This script runs on the command line only.\n";
    exit(1);
}

$email     = $argv[1] ?? null;
$firstName = $argv[2] ?? null;
$lastName  = $argv[3] ?? null;
$password  = $argv[4] ?? null;
$role      = $argv[5] ?? Role::ADMIN->value;

if ($email === null || $firstName === null || $lastName === null || $password === null) {
    echo "Usage: php bin/install.php <e-mail> <first name> <last name> <password> [roles]\n";
    exit(1);
}

try {
    $connection = Database::connection();
    assertSchemaLoaded($connection);

    $userDao = new UserDao($connection);
    $account = null;
    foreach ($userDao->findByEmail($email) as $existing) {
        if ($existing->hasName($firstName, $lastName)) {
            $account = $existing;
        }
    }
    if ($account !== null) {
        echo "Konto {$email} ({$firstName} {$lastName}) existiert bereits – unverändert gelassen.\n";
        exit(0);
    }

    // Reuse the person when it exists without an account, otherwise create it.
    $personDao = new PersonDao($connection);
    $personId  = null;
    foreach ($personDao->findAll($lastName) as $candidate) {
        if ($candidate instanceof NaturalPerson && $candidate->getEmail() === mb_strtolower(trim($email))
            && mb_strtolower($candidate->getFirstName() . ' ' . $candidate->getLastName()) === mb_strtolower("{$firstName} {$lastName}")) {
            $personId = $candidate->getId();
        }
    }
    if ($personId === null) {
        $person = new NaturalPerson();
        $person->setFirstName($firstName);
        $person->setLastName($lastName);
        $person->setEmail($email);
        $personId = $personDao->save($person);
    }

    $user = $userDao->findPerson((string) $personId);
    $user->setPassword($password);
    $user->setRoles(explode(',', $role));
    $userDao->save($user);

    echo "Konto {$email} für {$firstName} {$lastName} mit der Rolle {$role} angelegt.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Installation fehlgeschlagen: ' . $exception->getMessage() . "\n");
    exit(1);
}
