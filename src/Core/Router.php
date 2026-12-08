<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use Closure;
use InvalidArgumentException;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;
use Venom\AldoInventoryManagement\Exceptions\CsrfMismatchException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Middleware\AuthMiddleware;
use Venom\AldoInventoryManagement\Middleware\CsrfMiddleware;
use Venom\AldoInventoryManagement\Middleware\GuestMiddleware;
use Venom\AldoInventoryManagement\Middleware\MiddlewareInterface;
use Venom\AldoInventoryManagement\Middleware\RoleMiddleware;

/**
 * Router HTTP kustom dengan parameter dinamis, named routes, route group, dan pipeline middleware.
 */
final class Router
{
    /** @var list<RouteDefinition> */
    private array $routes = [];

    /** @var array<string, RouteDefinition> */
    private array $namedRoutes = [];

    /** @var list<array{prefix: string, middleware: list<string|MiddlewareInterface|callable>}> */
    private array $groupStack = [];

    public function __construct(
        private readonly ?Container $container = null,
        private readonly ?CsrfTokenManager $csrf = null,
    ) {
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     */
    public function get(string $path, mixed $handler): RouteDefinition
    {
        return $this->addRoute('GET', $path, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     */
    public function post(string $path, mixed $handler): RouteDefinition
    {
        return $this->addRoute('POST', $path, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     */
    public function put(string $path, mixed $handler): RouteDefinition
    {
        return $this->addRoute('PUT', $path, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     */
    public function patch(string $path, mixed $handler): RouteDefinition
    {
        return $this->addRoute('PATCH', $path, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     */
    public function delete(string $path, mixed $handler): RouteDefinition
    {
        return $this->addRoute('DELETE', $path, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     */
    public function addRoute(string $method, string $path, mixed $handler): RouteDefinition
    {
        $normalizedMethod = strtoupper(trim($method));
        $fullPath = $this->applyGroupPrefix($path);
        $groupMiddlewares = $this->currentGroupMiddlewares();

        $route = new RouteDefinition(
            method: $normalizedMethod,
            path: $fullPath,
            handler: $handler,
            middlewares: $groupMiddlewares,
            onNamed: function (string $name, RouteDefinition $definition): void {
                $this->namedRoutes[$name] = $definition;
            }
        );

        $this->routes[] = $route;

        return $route;
    }

    /**
     * Mengelompokkan rute dengan prefix URI dan/atau daftar middleware bersama.
     *
     * @param array{prefix?: string, middleware?: string|MiddlewareInterface|callable|list<string|MiddlewareInterface|callable>} $attributes
     */
    public function group(array $attributes, callable $callback): void
    {
        $prefix = isset($attributes['prefix']) ? trim((string) $attributes['prefix']) : '';
        $rawMiddleware = $attributes['middleware'] ?? [];
        $middlewareList = is_array($rawMiddleware) ? array_values($rawMiddleware) : [$rawMiddleware];

        $this->groupStack[] = [
            'prefix' => $prefix,
            'middleware' => $middlewareList,
        ];

        try {
            $callback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * Membangun URL dari named route beserta parameter jalur dan query string opsional.
     *
     * @param array<string, scalar> $params
     * @param array<string, mixed> $query
     */
    public function route(string $name, array $params = [], array $query = []): string
    {
        $definition = $this->namedRoutes[$name] ?? null;
        if ($definition === null) {
            throw new InvalidArgumentException(sprintf("Named route tidak ditemukan: '%s'.", $name));
        }

        $path = $definition->getPath();

        $resolvedPath = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)(?::[^}]+)?\}/',
            static function (array $matches) use ($params, $name): string {
                $paramName = $matches[1];
                if (!array_key_exists($paramName, $params)) {
                    throw new InvalidArgumentException(
                        sprintf("Parameter '%s' wajib diisi untuk route '%s'.", $paramName, $name)
                    );
                }

                return rawurlencode((string) $params[$paramName]);
            },
            $path
        );

        if ($resolvedPath === null) {
            throw new RuntimeException(sprintf("Gagal menyusun URL untuk route '%s'.", $name));
        }

        if ($query !== []) {
            $qs = http_build_query($query);
            if ($qs !== '') {
                $resolvedPath .= '?' . $qs;
            }
        }

        return $resolvedPath;
    }

    public function hasNamedRoute(string $name): bool
    {
        return isset($this->namedRoutes[$name]);
    }

    /**
     * Mencocokkan permintaan HTTP ke rute terdaftar, memvalidasi CSRF sebelum _method override,
     * dan menjalankan pipeline middleware -> controller -> Response.
     */
    public function dispatch(Request $request): Response
    {
        $this->handleMethodOverrideSafely($request);

        $match = $this->match($request->method(), $request->path());
        if ($match === null) {
            throw new NotFoundException('Halaman atau endpoint yang diminta tidak ditemukan.');
        }

        ['route' => $route, 'params' => $params] = $match;

        $coreHandler = fn (Request $req): Response => $this->invokeHandler($route->getHandler(), $req, $params);
        $pipeline = $this->buildPipeline($route->getMiddlewares(), $coreHandler);

        return $pipeline($request);
    }

    /**
     * @return list<RouteDefinition>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    /**
     * Memastikan _method override hanya dijalankan setelah CSRF valid.
     */
    private function handleMethodOverrideSafely(Request $request): void
    {
        if ($request->rawMethod() !== 'POST') {
            return;
        }

        $override = $request->post('_method');
        if (!is_string($override) || trim($override) === '') {
            return;
        }

        if ($this->csrf !== null) {
            $submittedToken = $request->header('X-CSRF-TOKEN') ?? $request->post('_token');
            if (!$this->csrf->verify(is_string($submittedToken) ? $submittedToken : null)) {
                throw new CsrfMismatchException();
            }

            $request->markCsrfVerified();
            $request->applyMethodOverride();
            return;
        }

        if ($request->isCsrfVerified()) {
            $request->applyMethodOverride();
        }
    }

    /**
     * @return array{route: RouteDefinition, params: array<string, string>}|null
     */
    private function match(string $method, string $path): ?array
    {
        $normalizedMethod = strtoupper(trim($method));
        $normalizedPath = $this->normalizePath($path);

        foreach ($this->routes as $route) {
            if ($route->getMethod() !== $normalizedMethod) {
                continue;
            }

            $regex = $this->compilePathToRegex($route->getPath());
            if (preg_match($regex, $normalizedPath, $matches) !== 1) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            return [
                'route' => $route,
                'params' => $params,
            ];
        }

        return null;
    }

    private function compilePathToRegex(string $routePath): string
    {
        $normalized = $this->normalizePath($routePath);
        if ($normalized === '/') {
            return '#^/$#';
        }

        $segments = explode('/', ltrim($normalized, '/'));
        $regexParts = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)(?::([^}]+))?\}$/', $segment, $match) === 1) {
                $paramName = $match[1];
                $constraint = $match[2] ?? '[^/]+';
                $regexParts[] = '(?P<' . $paramName . '>' . $constraint . ')';
            } else {
                $regexParts[] = preg_quote($segment, '#');
            }
        }

        return '#^/' . implode('/', $regexParts) . '$#';
    }

    /**
     * @param list<string|MiddlewareInterface|callable> $middlewares
     */
    private function buildPipeline(array $middlewares, Closure $destination): Closure
    {
        $pipeline = $destination;

        foreach (array_reverse($middlewares) as $middleware) {
            $resolved = $this->resolveMiddleware($middleware);
            $next = $pipeline;

            $pipeline = static function (Request $request) use ($resolved, $next): Response {
                if ($resolved instanceof MiddlewareInterface) {
                    return $resolved->handle($request, $next);
                }

                return $resolved($request, $next);
            };
        }

        return $pipeline;
    }

    /**
     * @param string|MiddlewareInterface|callable $middleware
     * @return MiddlewareInterface|callable
     */
    private function resolveMiddleware(string|MiddlewareInterface|callable $middleware): MiddlewareInterface|callable
    {
        if ($middleware instanceof MiddlewareInterface || is_callable($middleware)) {
            return $middleware;
        }

        $trimmed = trim($middleware);
        if ($trimmed === 'auth') {
            return $this->resolveClass(AuthMiddleware::class);
        }

        if ($trimmed === 'guest') {
            return $this->resolveClass(GuestMiddleware::class);
        }

        if ($trimmed === 'csrf') {
            return $this->resolveClass(CsrfMiddleware::class);
        }

        if (str_starts_with($trimmed, 'role:')) {
            $rolesPart = substr($trimmed, 5);
            $roles = array_values(array_filter(array_map('trim', explode(',', $rolesPart)), static fn (string $r): bool => $r !== ''));

            return new RoleMiddleware($roles);
        }

        if (class_exists($trimmed)) {
            $instance = $this->resolveClass($trimmed);
            if (!$instance instanceof MiddlewareInterface) {
                throw new RuntimeException(sprintf("Middleware '%s' harus mengimplementasikan MiddlewareInterface.", $trimmed));
            }

            return $instance;
        }

        throw new RuntimeException(sprintf("Middleware tidak dikenali: '%s'.", $trimmed));
    }

    private function resolveClass(string $className): object
    {
        if ($this->container !== null) {
            $resolved = $this->container->get($className);
            if (is_object($resolved)) {
                return $resolved;
            }
        }

        if (!class_exists($className)) {
            throw new RuntimeException(sprintf("Kelas target tidak ditemukan: '%s'.", $className));
        }

        return new $className();
    }

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     * @param array<string, string> $params
     */
    private function invokeHandler(mixed $handler, Request $request, array $params): Response
    {
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0]) && is_string($handler[1])) {
            [$controllerClass, $method] = $handler;
            if (!class_exists($controllerClass)) {
                throw new NotFoundException(sprintf("Controller untuk rute ini belum tersedia: '%s'.", $controllerClass));
            }

            $controller = $this->resolveClass($controllerClass);
            if (!method_exists($controller, $method)) {
                throw new RuntimeException(sprintf("Metode '%s::%s' tidak ditemukan.", $controllerClass, $method));
            }

            $reflection = new ReflectionMethod($controller, $method);
            $args = $this->resolveCallArguments($reflection->getParameters(), $request, $params);
            $result = $reflection->invokeArgs($controller, $args);

            return $this->normalizeResponse($result);
        }

        if (is_callable($handler)) {
            $closure = Closure::fromCallable($handler);
            $reflection = new ReflectionFunction($closure);
            $args = $this->resolveCallArguments($reflection->getParameters(), $request, $params);
            $result = $closure(...$args);

            return $this->normalizeResponse($result);
        }

        throw new RuntimeException('Handler rute tidak valid.');
    }

    /**
     * @param list<\ReflectionParameter> $parameters
     * @param array<string, string> $routeParams
     * @return list<mixed>
     */
    private function resolveCallArguments(array $parameters, Request $request, array $routeParams): array
    {
        $args = [];

        foreach ($parameters as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();
                if ($typeName === Request::class) {
                    $args[] = $request;
                    continue;
                }

                if ($this->container !== null && $this->container->has($typeName)) {
                    $args[] = $this->container->get($typeName);
                    continue;
                }
            }

            $paramName = $param->getName();
            if (array_key_exists($paramName, $routeParams)) {
                $rawValue = $routeParams[$paramName];
                if ($type instanceof ReflectionNamedType && $type->getName() === 'int' && ctype_digit($rawValue)) {
                    $args[] = (int) $rawValue;
                } else {
                    $args[] = $rawValue;
                }
                continue;
            }

            if ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
                continue;
            }

            if ($type !== null && $type->allowsNull()) {
                $args[] = null;
                continue;
            }

            throw new RuntimeException(sprintf("Parameter '%s' pada handler rute tidak dapat di-resolve.", $paramName));
        }

        return $args;
    }

    private function normalizeResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if (is_string($result)) {
            return Response::html($result);
        }

        if (is_array($result)) {
            return Response::json($result);
        }

        throw new RuntimeException('Handler rute harus mengembalikan objek Response.');
    }

    private function applyGroupPrefix(string $path): string
    {
        $segments = [];
        foreach ($this->groupStack as $group) {
            $trimmedPrefix = trim($group['prefix'], '/');
            if ($trimmedPrefix !== '') {
                $segments[] = $trimmedPrefix;
            }
        }

        $trimmedPath = trim($path, '/');
        if ($trimmedPath !== '') {
            $segments[] = $trimmedPath;
        }

        return $segments === [] ? '/' : '/' . implode('/', $segments);
    }

    /**
     * @return list<string|MiddlewareInterface|callable>
     */
    private function currentGroupMiddlewares(): array
    {
        $middlewares = [];
        foreach ($this->groupStack as $group) {
            foreach ($group['middleware'] as $middleware) {
                $middlewares[] = $middleware;
            }
        }

        return $middlewares;
    }

    private function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }
}
