<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

/**
 * The incoming HTTP request: method, path, query parameters and JSON body.
 */
final class Request
{
    /**
     * @param string               $method Upper-case HTTP method.
     * @param string               $path   Path below the API root, e.g. `/persons/5`.
     * @param array<string, mixed> $query  Query parameters.
     * @param array<string, mixed> $body   Decoded JSON body.
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly ?string $authorization = null,
        private readonly array $cookies = [],
        private readonly array $headers = [],
    ) {
    }

    /**
     * Builds the request from the PHP superglobals.
     *
     * @return self The current request.
     *
     * @throws HttpException When the body is not valid JSON.
     */
    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path   = self::resolvePath();
        $body   = [];

        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw HttpException::badRequest('Ungültiger JSON-Inhalt');
            }
            $body = $decoded;
        }

        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if ($authorization === null && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strtolower((string) $name) === 'authorization') {
                    $authorization = $value;
                }
            }
        }

        return new self($method, $path, $_GET, $body, is_string($authorization) ? $authorization : null, $_COOKIE, self::serverHeaders());
    }

    /**
     * Builds a request by hand (used by tests).
     *
     * @param string               $method HTTP method.
     * @param string               $path   Path below the API root.
     * @param array<string, mixed> $body   Request body.
     * @param array<string, mixed> $query  Query parameters.
     * @param string|null          $authorization Value of the `Authorization` header.
     * @param array<string, string> $cookies Cookies of the request.
     * @param array<string, string> $headers Other headers of the request by name.
     *
     * @return self The request.
     */
    public static function create(string $method, string $path, array $body = [], array $query = [], ?string $authorization = null, array $cookies = [], array $headers = []): self
    {
        return new self(strtoupper($method), '/' . trim($path, '/'), $query, $body, $authorization, $cookies, array_change_key_case($headers));
    }

    /**
     * Returns a header of the request (not `Authorization`, see {@see self::getBearerToken()}).
     *
     * @param string $name Name of the header, any case.
     *
     * @return string|null The value, or null when the header is missing.
     */
    public function getHeader(string $name): ?string
    {
        $value = $this->headers[strtolower($name)] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Collects the headers of the superglobals (`HTTP_*`) by lower-case name.
     *
     * @return array<string, string> The headers.
     */
    private static function serverHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($value) && str_starts_with((string) $key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = $value;
            }
        }

        return $headers;
    }

    /**
     * Returns a cookie of the request.
     *
     * @param string $name Name of the cookie.
     *
     * @return string|null The value, or null when the cookie is missing.
     */
    public function getCookie(string $name): ?string
    {
        return is_string($this->cookies[$name] ?? null) ? $this->cookies[$name] : null;
    }

    /**
     * Returns the access token of the header `Authorization: Bearer <token>`.
     *
     * @return string|null The token, or null when the header is missing or not a bearer one.
     */
    public function getBearerToken(): ?string
    {
        if ($this->authorization !== null && preg_match('/^Bearer\s+(\S+)$/i', trim($this->authorization), $match) === 1) {
            return $match[1];
        }

        return null;
    }

    /**
     * Returns the HTTP method.
     *
     * @return string The upper-case method.
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * Returns the path below the API root.
     *
     * @return string The path, always starting with a slash.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Returns the path split into segments.
     *
     * @return array<int, string> The non-empty segments.
     */
    public function getSegments(): array
    {
        return array_values(array_filter(explode('/', $this->getPath()), static fn (string $s): bool => $s !== ''));
    }

    /**
     * Returns a query parameter.
     *
     * @param string      $key     Name of the parameter.
     * @param string|null $default Value returned when the parameter is absent.
     *
     * @return string|null The value.
     */
    public function getQueryParam(string $key, ?string $default = null): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    /**
     * Returns the decoded JSON body.
     *
     * @return array<string, mixed> The body.
     */
    public function getBody(): array
    {
        return $this->body;
    }

    /**
     * Determines the path below the API root from the server variables.
     *
     * Works both with a rewrite to `/api/index.php` and with the built-in PHP
     * development server.
     *
     * @return string The path, always starting with a slash.
     */
    private static function resolvePath(): string
    {
        $pathInfo = (string) ($_SERVER['PATH_INFO'] ?? '');
        if ($pathInfo === '') {
            $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            $path = parse_url($uri, PHP_URL_PATH);
            $path = is_string($path) ? $path : '/';
            // Cut everything up to and including the API root, so the app also
            // works in a subdirectory such as /clubhuesli/public/api/persons.
            // The redirect address registered at Microsoft lives outside /api
            // (`/auth/microsoft/callback`).
            $pathInfo = preg_match('#^.*?/api(/.*)?$#', $path, $matches) === 1
                ? ($matches[1] ?? '/')
                : (preg_match('#(/auth/microsoft/(?:login|callback))$#', $path, $matches) === 1 ? $matches[1]
                    : (preg_match('#(/calendar/[^/]+\.ics)$#', $path, $matches) === 1 ? $matches[1] : $path));
            $pathInfo = preg_replace('#^/index\.php#', '', $pathInfo) ?? $pathInfo;
        }

        return '/' . trim($pathInfo, '/');
    }
}
