<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

/**
 * Pembungkus superglobal HTTP yang aman untuk Controller dan Middleware.
 */
final class Request
{
    /** @var list<string> */
    private const ALLOWED_METHOD_OVERRIDES = ['PUT', 'PATCH', 'DELETE'];

    /** @var list<string> */
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private ?string $overriddenMethod = null;
    private bool $csrfVerified = false;
    private ?AuthUser $user = null;

    /** @var array<string, string> */
    private array $normalizedHeaders = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     * @param array<string, mixed> $cookies
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $server = [],
        private readonly array $files = [],
        private readonly array $cookies = [],
        array $headers = [],
        private readonly ?string $rawBody = null,
    ) {
        $this->normalizedHeaders = $this->extractHeaders($server, $headers);
    }

    public static function fromGlobals(): self
    {
        $rawBody = file_get_contents('php://input');
        $post = $_POST;

        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        if ($post === [] && str_contains(strtolower($contentType), 'application/json') && is_string($rawBody) && $rawBody !== '') {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $post = $decoded;
            }
        }

        return new self(
            query: $_GET,
            post: $post,
            server: $_SERVER,
            files: $_FILES,
            cookies: $_COOKIE,
            rawBody: is_string($rawBody) ? $rawBody : null,
        );
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function queryAll(): array
    {
        return $this->query;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }

        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }

        return $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->post);
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $all = $this->all();
        $result = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $result[$key] = $all[$key];
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) ? $file : null;
    }

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    public function rawBody(): ?string
    {
        return $this->rawBody;
    }

    public function rawMethod(): string
    {
        $method = strtoupper(trim((string) ($this->server['REQUEST_METHOD'] ?? 'GET')));

        return $method !== '' ? $method : 'GET';
    }

    public function method(): string
    {
        return $this->overriddenMethod ?? $this->rawMethod();
    }

    public function isMutatingMethod(): bool
    {
        return in_array($this->rawMethod(), self::MUTATING_METHODS, true)
            || in_array($this->method(), self::MUTATING_METHODS, true);
    }

    public function markCsrfVerified(): void
    {
        $this->csrfVerified = true;
    }

    public function isCsrfVerified(): bool
    {
        return $this->csrfVerified;
    }

    /**
     * Menerapkan _method override (PUT/PATCH/DELETE) HANYA setelah CSRF tervalidasi.
     */
    public function applyMethodOverride(): string
    {
        if (!$this->csrfVerified || $this->rawMethod() !== 'POST') {
            return $this->method();
        }

        $candidate = $this->post['_method'] ?? null;
        if (!is_string($candidate)) {
            return $this->method();
        }

        $normalized = strtoupper(trim($candidate));
        if (in_array($normalized, self::ALLOWED_METHOD_OVERRIDES, true)) {
            $this->overriddenMethod = $normalized;
        }

        return $this->method();
    }

    public function path(): string
    {
        $requestUri = (string) ($this->server['REQUEST_URI'] ?? '/');
        $parsedPath = parse_url($requestUri, PHP_URL_PATH);
        $path = is_string($parsedPath) ? $parsedPath : '/';

        $trimmed = '/' . trim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }

    public function uri(): string
    {
        return (string) ($this->server['REQUEST_URI'] ?? '/');
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $key = strtolower(trim($name));

        return $this->normalizedHeaders[$key] ?? $default;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->normalizedHeaders;
    }

    public function isAjax(): bool
    {
        $requestedWith = strtolower((string) ($this->header('X-Requested-With') ?? ''));
        if ($requestedWith === 'xmlhttprequest') {
            return true;
        }

        $accept = strtolower((string) ($this->header('Accept') ?? ''));

        return str_contains($accept, 'application/json') && !str_contains($accept, 'text/html');
    }

    public function ip(): string
    {
        $ip = trim((string) ($this->server['REMOTE_ADDR'] ?? ''));

        return $ip !== '' ? $ip : '127.0.0.1';
    }

    /**
     * Menormalkan parameter paginasi dari query string.
     *
     * @param list<int> $allowedPerPage
     * @return array{page: int, per_page: int, offset: int}
     */
    public function validatedPagination(int $defaultPerPage = 10, array $allowedPerPage = [10, 25, 50]): array
    {
        $rawPage = $this->query('page', 1);
        $page = is_numeric($rawPage) ? (int) $rawPage : 1;
        if ($page < 1) {
            $page = 1;
        }

        $rawPerPage = $this->query('per_page', $defaultPerPage);
        $perPage = is_numeric($rawPerPage) ? (int) $rawPerPage : $defaultPerPage;
        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = $defaultPerPage;
        }

        return [
            'page' => $page,
            'per_page' => $perPage,
            'offset' => ($page - 1) * $perPage,
        ];
    }

    public function user(): ?AuthUser
    {
        return $this->user;
    }

    public function setUser(?AuthUser $user): void
    {
        $this->user = $user;
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, string> $explicitHeaders
     * @return array<string, string>
     */
    private function extractHeaders(array $server, array $explicitHeaders): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] = (string) $value;
            }
        }

        foreach ($explicitHeaders as $name => $value) {
            $headers[strtolower(trim($name))] = $value;
        }

        return $headers;
    }
}
