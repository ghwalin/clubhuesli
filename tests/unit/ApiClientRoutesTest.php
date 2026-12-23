<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Every literal path the browser client calls must be a route of the API; otherwise a renamed route
 * only shows up as a 404 in the browser.
 */
final class ApiClientRoutesTest extends TestCase
{
    /**
     * Compares the calls in `public/js/api.js` with the routes of the kernel.
     */
    public function testEveryPathOfTheClientIsARoute(): void
    {
        $root = dirname(__DIR__, 2);
        preg_match_all("/add\\(\\s*'\\w+',\\s*'([^']+)'/", (string) file_get_contents($root . '/src/Http/ApiKernel.php'), $routes);
        preg_match_all('/(?<![.\\w])request\\(\\s*([`\'])(.*?)\\1/', (string) file_get_contents($root . '/public/js/api.js'), $calls);
        self::assertGreaterThan(50, count($calls[2]));

        $unknown = [];
        foreach ($calls[2] as $call) {
            // The query is not part of the route; a placeholder at the start of a segment stands for an id.
            $path    = '/' . explode('?', preg_replace('/(?<=\\/)\\$\\{[^}]*\\}(?=[\\/.?]|$)/', '{}', $call))[0];
            $path    = preg_replace('/\\$\\{.*$/', '', $path);
            $pattern = '#^' . str_replace('\\{\\}', '[^/]+', preg_quote($path, '#')) . '$#';
            foreach ($routes[1] as $route) {
                if (preg_match($pattern, preg_replace('/\\{[^}]+\\}/', 'x', $route)) === 1) {
                    continue 2;
                }
            }
            $unknown[] = $call;
        }

        self::assertSame([], $unknown);
    }
}
