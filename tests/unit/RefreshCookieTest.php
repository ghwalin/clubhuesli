<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Unit;

use Clubhuesli\Config;
use Clubhuesli\Http\RefreshCookie;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The cookie path must match the address the browser uses, otherwise a reload signs the person out.
 */
final class RefreshCookieTest extends TestCase
{
    /** @var array<mixed> The server variables before the test. */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        // Without `auth.cookie_path` the path is derived from the request.
        Config::set([]);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        Config::set(null);
    }

    /**
     * @return array<string, array{string, string, string}> Script path, requested address and expected cookie path.
     */
    public static function addresses(): array
    {
        $script = '/clubhuesli/public/api/index.php';

        return [
            'address with public/' => [$script, '/clubhuesli/public/api/auth/login', '/clubhuesli/public/api/auth'],
            'rewritten to public/' => [$script, '/clubhuesli/api/auth/login', '/clubhuesli/api/auth'],
            'rewritten, sign-in with Microsoft' => [$script, '/clubhuesli/auth/microsoft/callback?code=1', '/clubhuesli/api/auth'],
            'public/ is the web root' => ['/api/index.php', '/api/auth/login', '/api/auth'],
            'public/ rewritten at the root' => ['/public/api/index.php', '/api/auth/login', '/api/auth'],
        ];
    }

    #[DataProvider('addresses')]
    public function testCookiePath(string $script, string $uri, string $expected): void
    {
        $_SERVER['SCRIPT_NAME'] = $script;
        $_SERVER['REQUEST_URI'] = $uri;

        self::assertSame($expected, RefreshCookie::path());
    }
}
