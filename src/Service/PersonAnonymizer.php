<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\AccountTokenDao;
use Clubhuesli\Dao\CalendarFeedDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\RefreshTokenDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\TeamMember;

/**
 * Deletes the personal data and the access of a natural person. The record stays, so that assignments, memberships and
 * bookings remain without a name.
 */
final class PersonAnonymizer
{
    /**
     * @param PersonDao            $personDao     Persons.
     * @param UserDao              $userDao       Accounts.
     * @param PasskeyDao           $passkeyDao    Passkeys.
     * @param CalendarFeedDao|null $calendarFeeds Calendar subscriptions.
     * @param AccountTokenDao|null $accountTokens Open invitation and reset links.
     * @param RefreshTokenDao|null $refreshTokens Sessions.
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly UserDao $userDao,
        private readonly PasskeyDao $passkeyDao,
        private readonly ?CalendarFeedDao $calendarFeeds = null,
        private readonly ?AccountTokenDao $accountTokens = null,
        private readonly ?RefreshTokenDao $refreshTokens = null,
    ) {
    }

    /**
     * @param string $personId Id of the person.
     * @param string $lastName Last name the record gets; the first name is «Gelöscht».
     */
    public function anonymize(string $personId, string $lastName = 'Person'): void
    {
        $person = $this->personDao->find($personId);
        if ($person instanceof NaturalPerson) {
            $person->setFirstName('Gelöscht');
            $person->setLastName($lastName);
            $person->setBirthDate(null);
            foreach (['setEmail', 'setContactEmail', 'setPhone', 'setAddress', 'setZip', 'setCity', 'setNote'] as $setter) {
                $person->$setter(null);
            }
            if ($person instanceof TeamMember) {
                foreach (['setAhvNumber', 'setSex', 'setNationality', 'setMotherTongue', 'setJsNumber', 'setLicenseNumber', 'setLicense'] as $setter) {
                    $person->$setter(null);
                }
                $person->setPhotoConsent(false);
                $person->setGuardians([]);
            }
            $this->personDao->save($person);
        }
        // As guardian of others (grown up children).
        foreach ($this->personDao->findChildrenOf($personId) as $child) {
            $childPerson = $this->personDao->find($child['id']);
            if ($childPerson instanceof TeamMember) {
                $childPerson->setGuardians(array_values(array_filter(
                    $childPerson->getGuardians(),
                    static fn (NaturalPerson $guardian): bool => strcasecmp((string) $guardian->getId(), $personId) !== 0
                )));
                $this->personDao->save($childPerson);
            }
        }
        $user = $this->userDao->findPerson($personId);
        if ($user !== null) {
            $user->setPasswordHash(null);
            $user->setExternalId(null);
            $user->setActive(false);
            $this->userDao->save($user);
        }
        $this->passkeyDao->deleteAllOf($personId);
        $this->calendarFeeds?->delete($personId);
        $this->accountTokens?->discardOpen($personId, 'invitation');
        $this->accountTokens?->discardOpen($personId, 'reset');
        $this->refreshTokens?->revokeAllOf($personId, time());
    }
}
