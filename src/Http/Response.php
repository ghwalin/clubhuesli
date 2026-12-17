<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

/**
 * A JSON response of the API.
 */
final class Response
{
    /**
     * @param int        $status HTTP status code.
     * @param mixed|null $data   Payload; null sends an empty body.
     */
    private function __construct(
        private readonly int $status,
        private readonly mixed $data = null,
        private readonly ?string $location = null,
        private readonly ?string $contentType = null,
        private readonly array $headers = [],
        private readonly array $cookies = [],
    ) {
    }

    /**
     * Creates a response with a text body that is no JSON (e.g. a calendar file).
     *
     * @param string                $body        The body.
     * @param string                $contentType Value of the `Content-Type` header.
     * @param array<string, string> $headers     More headers by name.
     * @param int                   $status      HTTP status code; 304 sends no body.
     *
     * @return self The response.
     */
    public static function text(string $body, string $contentType, array $headers = [], int $status = 200): self
    {
        return new self($status, $body, null, $contentType, $headers);
    }

    /**
     * Returns the headers that were set with {@see self::text()}.
     *
     * @return array<string, string> The headers by name, with the content type.
     */
    public function getHeaders(): array
    {
        return $this->contentType === null ? [] : ['Content-Type' => $this->contentType] + $this->headers;
    }

    /**
     * Returns a copy of the response that also sets a cookie.
     *
     * @param string $name    Name of the cookie.
     * @param string $value   Value; an empty value deletes the cookie.
     * @param int    $expires Expiry (Unix seconds); 0 for a session cookie.
     * @param string $path    Path of the cookie.
     * @param string $sameSite `Lax` or `Strict`.
     *
     * @return self The response with the cookie.
     */
    public function withCookie(string $name, string $value, int $expires, string $path, string $sameSite = 'Lax'): self
    {
        $cookies          = $this->cookies;
        $cookies[$name]   = ['value' => $value, 'expires' => $expires, 'path' => $path, 'samesite' => $sameSite];

        return new self($this->status, $this->data, $this->location, $this->contentType, $this->headers, $cookies);
    }

    /**
     * Returns a copy of the response whose JSON object has more entries.
     *
     * @param array<string, mixed> $extra Entries to add.
     *
     * @return self The response; unchanged when the payload is no object.
     */
    public function withAdded(array $extra): self
    {
        if (!is_array($this->data)) {
            return $this;
        }

        return new self($this->status, $extra + $this->data, $this->location, $this->contentType, $this->headers, $this->cookies);
    }

    /**
     * Returns the cookies of the response.
     *
     * @return array<string, array{value: string, expires: int, path: string, samesite: string}> The cookies by name.
     */
    public function getCookies(): array
    {
        return $this->cookies;
    }

    /**
     * Creates a redirect (`302 Found`).
     *
     * @param string $location Address to send the browser to.
     *
     * @return self The response.
     */
    public static function redirect(string $location): self
    {
        return new self(302, null, $location);
    }

    /**
     * Returns the address of a redirect.
     *
     * @return string|null The address, or null when the response is no redirect.
     */
    public function getLocation(): ?string
    {
        return $this->location;
    }

    /**
     * Creates a «200 OK» response.
     *
     * @param mixed $data Payload.
     *
     * @return self The response.
     */
    public static function ok(mixed $data): self
    {
        return new self(200, $data);
    }

    /**
     * Creates a «201 Created» response.
     *
     * @param mixed $data Payload.
     *
     * @return self The response.
     */
    public static function created(mixed $data): self
    {
        return new self(201, $data);
    }

    /**
     * Creates a «204 No Content» response.
     *
     * @return self The response.
     */
    public static function noContent(): self
    {
        return new self(204);
    }

    /**
     * Creates an error response.
     *
     * @param int                                               $status  HTTP status code.
     * @param string                                            $message Message shown to the user.
     * @param array<int, array{field: string, message: string}> $errors  Field errors, if any.
     *
     * @return self The response.
     */
    public static function error(int $status, string $message, array $errors = []): self
    {
        $data = ['error' => $message];
        if ($errors !== []) {
            $data['errors'] = $errors;
        }

        return new self($status, $data);
    }

    /**
     * Returns the HTTP status code.
     *
     * @return int The status code.
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * Returns the payload.
     *
     * @return mixed The payload.
     */
    public function getData(): mixed
    {
        return $this->data;
    }

    /**
     * Sends status, headers and body to the client.
     */
    public function send(): void
    {
        http_response_code($this->getStatus());
        foreach ($this->cookies as $name => $cookie) {
            setcookie($name, $cookie['value'], [
                'expires'  => $cookie['expires'],
                'path'     => $cookie['path'],
                'httponly' => true,
                'samesite' => $cookie['samesite'],
                // Some servers pass HTTPS=off for plain HTTP, which must not set Secure.
                'secure'   => !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['', 'off'], true),
            ]);
        }
        if ($this->location !== null) {
            header('Location: ' . $this->location);

            return;
        }
        foreach ($this->getHeaders() as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->getStatus() === 204 || $this->getStatus() === 304 || $this->getData() === null) {
            return;
        }
        if ($this->contentType !== null) {
            echo (string) $this->getData();

            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->getData(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
