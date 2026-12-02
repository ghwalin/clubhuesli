<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Auth\Cbor;
use Clubhuesli\Auth\MicrosoftOAuth;
use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Tests\Fake\FakeAuthenticator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Registration and sign-in with passkeys, checked with a software authenticator.
 */
final class WebAuthnTest extends TestCase
{
    private const USER = '018f0000-0000-7000-8000-000000000001';

    private WebAuthn $server;

    private FakeAuthenticator $device;

    protected function setUp(): void
    {
        $this->server = new WebAuthn('localhost', 'http://localhost');
        $this->device = new FakeAuthenticator('localhost', 'http://localhost');
    }

    public function testRegistrationReturnsTheCredentialAndAUsablePublicKey(): void
    {
        $challenge  = WebAuthn::newChallenge();
        $options    = $this->server->creationOptions($challenge, self::USER, 'anna@muster.ch', 'Anna Muster', []);
        $credential = $this->device->register($options);

        $result = $this->server->verifyRegistration($credential, $challenge);

        self::assertSame(WebAuthn::credentialId($credential), $result['credentialId']);
        self::assertStringStartsWith('-----BEGIN PUBLIC KEY-----', $result['publicKey']);
        self::assertSame(0, $result['signCount']);
    }

    public function testCreationOptionsAskForADiscoverableCredentialAndExcludeKnownOnes(): void
    {
        $options = $this->server->creationOptions('abc', self::USER, 'anna@muster.ch', 'Anna Muster', ['AAAA']);

        self::assertSame('localhost', $options['rp']['id']);
        self::assertSame('required', $options['authenticatorSelection']['residentKey']);
        self::assertSame([['type' => 'public-key', 'id' => 'AAAA']], $options['excludeCredentials']);
        self::assertSame(16, strlen((string) MicrosoftOAuth::base64UrlDecode($options['user']['id'])));
    }

    public function testRegistrationWithAWrongChallengeIsRefused(): void
    {
        $options = $this->server->creationOptions('right', self::USER, 'a@b.ch', 'A B', []);

        $this->expectException(RuntimeException::class);
        $this->server->verifyRegistration($this->device->register($options), 'wrong');
    }

    public function testRegistrationFromAnotherOriginIsRefused(): void
    {
        $options = $this->server->creationOptions('c', self::USER, 'a@b.ch', 'A B', []);

        $this->expectException(RuntimeException::class);
        $this->server->verifyRegistration($this->device->register($options, 'https://evil.example'), 'c');
    }

    public function testRegistrationForAnotherRelyingPartyIsRefused(): void
    {
        $other   = new FakeAuthenticator('evil.example', 'http://localhost');
        $options = $this->server->creationOptions('c', self::USER, 'a@b.ch', 'A B', []);

        $this->expectException(RuntimeException::class);
        $this->server->verifyRegistration($other->register($options), 'c');
    }

    public function testSignInWithTheRegisteredPasskey(): void
    {
        $registered = $this->register();
        $challenge  = WebAuthn::newChallenge();
        $assertion  = $this->device->sign($this->server->requestOptions($challenge));

        $count = $this->server->verifyAssertion($assertion, $challenge, $registered['publicKey'], $registered['signCount']);

        self::assertSame(1, $count);
        self::assertSame(self::USER, WebAuthn::userHandle($assertion));
    }

    public function testSignInWithAnotherKeyIsRefused(): void
    {
        $registered = $this->register();
        $challenge  = WebAuthn::newChallenge();
        $stranger   = new FakeAuthenticator();

        $this->expectException(RuntimeException::class);
        $this->server->verifyAssertion($stranger->sign($this->server->requestOptions($challenge)), $challenge, $registered['publicKey'], 0);
    }

    public function testSignInWithAWrongChallengeIsRefused(): void
    {
        $registered = $this->register();
        $assertion  = $this->device->sign($this->server->requestOptions('issued'));

        $this->expectException(RuntimeException::class);
        $this->server->verifyAssertion($assertion, 'other', $registered['publicKey'], 0);
    }

    public function testACounterThatDoesNotGrowIsRefused(): void
    {
        $registered = $this->register();
        $challenge  = WebAuthn::newChallenge();
        $first      = $this->device->sign($this->server->requestOptions($challenge));
        $count      = $this->server->verifyAssertion($first, $challenge, $registered['publicKey'], 0);

        $again = $this->device->sign($this->server->requestOptions($challenge), false);

        $this->expectException(RuntimeException::class);
        $this->server->verifyAssertion($again, $challenge, $registered['publicKey'], $count);
    }

    public function testCborDecodesTheTypesOfWebAuthn(): void
    {
        // {1: 2, -2: h'0102', "a": [true, null]}
        $data = hex2bin(str_replace(' ', '', 'a3 01 02 21 42 01 02 61 61 82 f5 f6'));

        self::assertSame([1 => 2, -2 => "\x01\x02", 'a' => [true, null]], Cbor::decode((string) $data));
    }

    public function testTruncatedCborIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        Cbor::decode("\x58\x10abc");
    }

    /**
     * Registers the device and returns what the server stores.
     *
     * @return array{credentialId: string, publicKey: string, signCount: int}
     */
    private function register(): array
    {
        $challenge = WebAuthn::newChallenge();
        $options   = $this->server->creationOptions($challenge, self::USER, 'anna@muster.ch', 'Anna Muster', []);

        return $this->server->verifyRegistration($this->device->register($options), $challenge);
    }
}
