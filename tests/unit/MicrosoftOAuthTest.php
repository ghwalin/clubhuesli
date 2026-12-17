<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Auth\MicrosoftOAuth;
use Clubhuesli\Config;
use Clubhuesli\Controller\AuthController;
use Clubhuesli\Http\Jwt;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Session;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Sign-in with Microsoft: ID token validation and the callback of the controller.
 */
final class MicrosoftOAuthTest extends TestCase
{
    private const CONFIG = [
        'tenant_id'     => 'tenant-1',
        'client_id'     => 'client-1',
        'client_secret' => 'secret',
        'redirect_uri'  => 'http://localhost/clubhuesli/public/auth/microsoft/callback',
    ];

    private const SECRET = 'abcdefghijklmnopqrstuvwxyz0123456789';

    private OpenSSLAsymmetricKey $key;

    /** @var string|null Value of the cookie of the attempt that the next callback sends. */
    private ?string $cookie = null;

    protected function setUp(): void
    {
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        Config::set(['oauth' => ['microsoft' => self::CONFIG]]);
        $this->cookie = null;
    }

    protected function tearDown(): void
    {
        Config::set(null);
    }

    public function testAuthorizeUrlContainsPkceStateAndNonce(): void
    {
        $attempt = MicrosoftOAuth::newAttempt();
        $url     = (new MicrosoftOAuth(self::CONFIG))->authorizeUrl($attempt);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://login.microsoftonline.com/tenant-1/oauth2/v2.0/authorize?', $url);
        self::assertSame('code', $query['response_type']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame($attempt['state'], $query['state']);
        self::assertSame($attempt['nonce'], $query['nonce']);
        self::assertSame(MicrosoftOAuth::base64Url(hash('sha256', $attempt['verifier'], true)), $query['code_challenge']);
    }

    public function testIdentifyReturnsTheVerifiedEmail(): void
    {
        $attempt  = MicrosoftOAuth::newAttempt();
        $identity = $this->client($this->token(['nonce' => $attempt['nonce'], 'email' => 'Admin@Example.org', 'oid' => 'o-1']))
            ->identify('code', $attempt);

        self::assertSame('admin@example.org', $identity['email']);
        self::assertSame('o-1', $identity['oid']);
    }

    public function testEmailFallsBackToPreferredUsername(): void
    {
        $attempt  = MicrosoftOAuth::newAttempt();
        $identity = $this->client($this->token(['nonce' => $attempt['nonce'], 'preferred_username' => 'a@b.ch']))
            ->identify('code', $attempt);

        self::assertSame('a@b.ch', $identity['email']);
    }

    /**
     * @param array<string, mixed> $override Claims that make the token invalid.
     */
    #[DataProvider('invalidClaims')]
    public function testInvalidTokensAreRejected(array $override): void
    {
        $attempt = MicrosoftOAuth::newAttempt();
        $this->expectException(RuntimeException::class);
        $this->client($this->token($override + ['nonce' => $attempt['nonce']]))->identify('code', $attempt);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidClaims(): array
    {
        return [
            'wrong issuer'   => [['iss' => 'https://login.microsoftonline.com/other/v2.0']],
            'wrong audience' => [['aud' => 'other-client']],
            'expired'        => [['exp' => time() - 3600]],
            'wrong nonce'    => [['nonce' => 'other']],
        ];
    }

    public function testATokenSignedWithAnotherKeyIsRejected(): void
    {
        $attempt = MicrosoftOAuth::newAttempt();
        $other   = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->expectException(RuntimeException::class);
        $this->client($this->token(['nonce' => $attempt['nonce']], $other))->identify('code', $attempt);
    }

    public function testCallbackLogsInTheAccountWithTheEmail(): void
    {
        [$controller, $session, $attempt] = $this->controller('admin@example.org');

        $response = $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => $attempt['state'],
        ]));

        self::assertSame('http://localhost/clubhuesli/public/', $response->getLocation());
        self::assertSame('admin@example.org', $session->getCurrentUser()?->getEmail());
    }

    public function testCallbackRefusesAnUnknownEmail(): void
    {
        [$controller, $session, $attempt] = $this->controller('fremd@example.org');

        $response = $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => $attempt['state'],
        ]));

        self::assertStringContainsString('login_error=microsoft_unknown', (string) $response->getLocation());
        self::assertNull($session->getCurrentUser());
    }

    public function testFirstMicrosoftLoginLinksTheObjectId(): void
    {
        $userDao = new InMemoryUserDao();
        [$controller, , $attempt] = $this->controller('admin@example.org', 'oid-1', $userDao);

        $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => $attempt['state'],
        ]));

        self::assertSame('oid-1', $userDao->find((string) $userDao->getUser()->getId())?->getExternalId());
    }

    public function testALinkedAccountIsFoundByObjectIdEvenWithAnotherEmail(): void
    {
        $userDao = new InMemoryUserDao();
        $userDao->getUser()->setExternalId('oid-1');
        [$controller, $session, $attempt] = $this->controller('neu@example.org', 'oid-1', $userDao);

        $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => $attempt['state'],
        ]));

        self::assertSame('admin@example.org', $session->getCurrentUser()?->getEmail());
    }

    public function testAnotherMicrosoftAccountCannotTakeOverALinkedAccount(): void
    {
        $userDao = new InMemoryUserDao();
        $userDao->getUser()->setExternalId('oid-1');
        [$controller, $session, $attempt] = $this->controller('admin@example.org', 'oid-2', $userDao);

        $response = $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => $attempt['state'],
        ]));

        self::assertStringContainsString('login_error=microsoft_unknown', (string) $response->getLocation());
        self::assertNull($session->getCurrentUser());
    }

    public function testASharedEmailAddressIsNotUsedForTheFirstMicrosoftLogin(): void
    {
        $userDao = new InMemoryUserDao('familie@muster.ch', 'geheimes-pw-1234', \Clubhuesli\Model\Role::OFFICE, 'Peter', 'Muster');
        $userDao->add('familie@muster.ch', 'geheimes-pw-1234', \Clubhuesli\Model\Role::OFFICE, 'Lea', 'Muster');
        [$controller, $session, $attempt] = $this->controller('familie@muster.ch', 'oid-9', $userDao);

        $response = $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => $attempt['state'],
        ]));

        self::assertStringContainsString('login_error=microsoft_unknown', (string) $response->getLocation());
        self::assertNull($session->getCurrentUser());
    }

    public function testCallbackRefusesAWrongState(): void
    {
        [$controller, $session] = $this->controller('admin@example.org');

        $response = $controller->microsoftCallback($this->callbackRequest([
            'code' => 'c', 'state' => 'manipuliert',
        ]));

        self::assertStringContainsString('login_error=microsoft_failed', (string) $response->getLocation());
        self::assertNull($session->getCurrentUser());
    }

    public function testLoginRedirectsToMicrosoftAndRemembersTheAttempt(): void
    {
        $userDao    = new InMemoryUserDao();
        $controller = new AuthController($userDao, new Session($userDao), jwt: new Jwt(self::SECRET), auditLog: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(), registrations: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao());

        $response = $controller->microsoftLogin();

        self::assertStringStartsWith('https://login.microsoftonline.com/tenant-1/', (string) $response->getLocation());
        $cookie = $response->getCookies()['ms_attempt'];
        $claims = (new Jwt(self::SECRET))->decode($cookie['value']);
        parse_str((string) parse_url((string) $response->getLocation(), PHP_URL_QUERY), $query);

        self::assertSame($query['state'], $claims['state']);
        self::assertSame($query['nonce'], $claims['nonce']);
        self::assertGreaterThan(time(), $cookie['expires']);
        self::assertSame('/auth/microsoft', $cookie['path']);
    }

    public function testTheCallbackDeletesTheCookie(): void
    {
        [$controller, , $attempt] = $this->controller('admin@example.org');

        $cookie = $controller->microsoftCallback($this->callbackRequest(['code' => 'c', 'state' => $attempt['state']]))->getCookies()['ms_attempt'];

        self::assertSame('', $cookie['value']);
    }

    public function testTheCallbackWithoutOrWithAForgedCookieFails(): void
    {
        [$controller, $session, $attempt] = $this->controller('admin@example.org');
        $query = ['code' => 'c', 'state' => $attempt['state']];

        foreach ([null, 'kein-token', (new Jwt(strrev(self::SECRET)))->encode($attempt + ['purpose' => 'microsoft', 'exp' => time() + 60])] as $cookie) {
            $this->cookie = $cookie;
            $response     = $controller->microsoftCallback($this->callbackRequest($query));

            self::assertStringContainsString('login_error=microsoft_failed', (string) $response->getLocation());
        }
        self::assertNull($session->getCurrentUser());
    }

    public function testAnExpiredAttemptFails(): void
    {
        [$controller, $session, $attempt] = $this->controller('admin@example.org');
        $this->cookie = (new Jwt(self::SECRET))->encode($attempt + ['purpose' => 'microsoft', 'exp' => time() - 1]);

        $response = $controller->microsoftCallback($this->callbackRequest(['code' => 'c', 'state' => $attempt['state']]));

        self::assertStringContainsString('login_error=microsoft_failed', (string) $response->getLocation());
        self::assertNull($session->getCurrentUser());
    }

    /**
     * Builds the callback request with the cookie of the attempt.
     *
     * @param array<string, string> $query Query of Microsoft's redirect.
     */
    private function callbackRequest(array $query): Request
    {
        return Request::create('GET', '/auth/microsoft/callback', [], $query, null, $this->cookie === null ? [] : ['ms_attempt' => $this->cookie]);
    }

    /**
     * Builds a controller whose Microsoft client returns a token for the given e-mail address.
     *
     * @param string               $email   E-mail address in the ID token.
     * @param string|null          $oid     Object id in the ID token.
     * @param InMemoryUserDao|null $userDao Accounts; a default one when null.
     *
     * @return array{0: AuthController, 1: Session, 2: array{state: string, nonce: string, verifier: string}}
     */
    private function controller(string $email, ?string $oid = null, ?InMemoryUserDao $userDao = null): array
    {
        $userDao = $userDao ?? new InMemoryUserDao();
        $session = new Session($userDao);
        $attempt = MicrosoftOAuth::newAttempt();
        $this->cookie = (new Jwt(self::SECRET))->encode($attempt + ['purpose' => 'microsoft', 'exp' => time() + 600]);
        $client = $this->client($this->token(['nonce' => $attempt['nonce'], 'email' => $email, 'oid' => $oid]));

        return [new AuthController($userDao, $session, $client, jwt: new Jwt(self::SECRET), auditLog: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(), registrations: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao()), $session, $attempt];
    }

    /**
     * Builds a client whose HTTP calls return the given ID token and the public key of the test key.
     *
     * @param string $idToken The ID token.
     */
    private function client(string $idToken): MicrosoftOAuth
    {
        $details = openssl_pkey_get_details($this->key);
        $jwks    = ['keys' => [[
            'kty' => 'RSA',
            'kid' => 'key-1',
            'n'   => MicrosoftOAuth::base64Url($details['rsa']['n']),
            'e'   => MicrosoftOAuth::base64Url($details['rsa']['e']),
        ]]];

        return new MicrosoftOAuth(self::CONFIG, static fn (string $method, string $url): array => $method === 'POST'
            ? [200, (string) json_encode(['id_token' => $idToken])]
            : [200, (string) json_encode($jwks)]);
    }

    /**
     * Signs an ID token.
     *
     * @param array<string, mixed>   $claims Claims that replace the defaults.
     * @param OpenSSLAsymmetricKey|null $key    Signing key, the test key by default.
     */
    private function token(array $claims, ?OpenSSLAsymmetricKey $key = null): string
    {
        $encode  = static fn (array $data): string => MicrosoftOAuth::base64Url((string) json_encode($data));
        $payload = $encode($claims + [
            'iss' => 'https://login.microsoftonline.com/tenant-1/v2.0',
            'aud' => 'client-1',
            'exp' => time() + 3600,
        ]);
        $header = $encode(['alg' => 'RS256', 'kid' => 'key-1']);
        openssl_sign($header . '.' . $payload, $signature, $key ?? $this->key, OPENSSL_ALGO_SHA256);

        return $header . '.' . $payload . '.' . MicrosoftOAuth::base64Url($signature);
    }
}
