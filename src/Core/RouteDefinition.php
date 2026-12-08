<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use Closure;
use Venom\AldoInventoryManagement\Middleware\MiddlewareInterface;

/**
 * Definisi satu rute HTTP beserta metadata nama dan daftar middleware.
 */
final class RouteDefinition
{
    private ?string $name = null;

    /** @var list<string|MiddlewareInterface|callable> */
    private array $middlewares = [];

    private ?Closure $onNamed = null;

    /**
     * @param callable|array{0: class-string, 1: string}|string $handler
     * @param list<string|MiddlewareInterface|callable> $middlewares
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly mixed $handler,
        array $middlewares = [],
        ?callable $onNamed = null,
    ) {
        $this->middlewares = $middlewares;
        $this->onNamed = $onNamed !== null ? Closure::fromCallable($onNamed) : null;
    }

    public function name(string $name): self
    {
        $trimmed = trim($name);
        $this->name = $trimmed;

        if ($this->onNamed !== null && $trimmed !== '') {
            ($this->onNamed)($trimmed, $this);
        }

        return $this;
    }

    /**
     * @param string|MiddlewareInterface|callable|list<string|MiddlewareInterface|callable> $middleware
     */
    public function middleware(string|MiddlewareInterface|callable|array $middleware): self
    {
        $items = is_array($middleware) ? $middleware : [$middleware];

        foreach ($items as $item) {
            $this->middlewares[] = $item;
        }

        return $this;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @return callable|array{0: class-string, 1: string}|string
     */
    public function getHandler(): mixed
    {
        return $this->handler;
    }

    /**
     * @return list<string|MiddlewareInterface|callable>
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    public function getName(): ?string
    {
        return $this->name;
    }
}
