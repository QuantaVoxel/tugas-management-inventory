<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use ErrorException;
use Throwable;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Exceptions\AppException;
use Venom\AldoInventoryManagement\Exceptions\AuthorizationException;
use Venom\AldoInventoryManagement\Exceptions\CsrfMismatchException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;

/**
 * Bootstrapper utama aplikasi HTTP PHP 8.2+ Native MVC.
 */
final class Application
{
    public function __construct(
        private readonly string $basePath,
        private readonly Container $container,
    ) {
    }

    public static function boot(
        string $basePath,
        ?Container $container = null,
        bool $registerErrorHandlers = true,
    ): self {
        $resolvedContainer = $container ?? Container::createDefault($basePath);

        /** @var AppConfig $appConfig */
        $appConfig = $resolvedContainer->get(AppConfig::class);
        date_default_timezone_set($appConfig->timezone);

        $app = new self(rtrim($basePath, '/'), $resolvedContainer);
        if ($registerErrorHandlers) {
            $app->configureErrorHandling($appConfig);
        }
        $app->loadRoutes();

        return $app;
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function router(): Router
    {
        /** @var Router */
        return $this->container->get(Router::class);
    }

    public function run(?Request $request = null): Response
    {
        /** @var SessionManager $session */
        $session = $this->container->get(SessionManager::class);
        $session->start();

        $httpRequest = $request ?? Request::fromGlobals();

        try {
            return $this->router()->dispatch($httpRequest);
        } catch (Throwable $exception) {
            return $this->handleException($exception, $httpRequest);
        }
    }

    public function handleException(Throwable $exception, Request $request): Response
    {
        /** @var AppConfig $appConfig */
        $appConfig = $this->container->get(AppConfig::class);
        /** @var Logger $logger */
        $logger = $this->container->get(Logger::class);

        $status = $exception instanceof AppException ? $exception->getHttpStatus() : 500;
        $refCode = strtoupper(bin2hex(random_bytes(4)));

        if ($status >= 500) {
            $logger->error($exception->getMessage(), [
                'ref' => $refCode,
                'status' => $status,
                'method' => $request->rawMethod(),
                'path' => $request->path(),
                'user_id' => $request->user()?->id,
                'exception' => $exception,
            ]);
        } else {
            $logger->warning($exception->getMessage(), [
                'status' => $status,
                'method' => $request->rawMethod(),
                'path' => $request->path(),
                'user_id' => $request->user()?->id,
                'exception_class' => $exception::class,
            ]);
        }

        if ($request->isAjax()) {
            $payload = [
                'error' => true,
                'status' => $status,
                'message' => $this->publicErrorMessage($exception, $status, $appConfig),
            ];

            if ($status >= 500 && $appConfig->debug && !$appConfig->isProduction()) {
                $payload['debug'] = [
                    'exception' => $exception::class,
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                ];
            } elseif ($status >= 500) {
                $payload['reference'] = $refCode;
            }

            return Response::json($payload, $status);
        }

        if ($status === 403 || $exception instanceof AuthorizationException) {
            return $this->renderErrorView('errors/403', 403, [
                'title' => 'Akses Ditolak (403)',
                'message' => $exception->getMessage(),
            ]);
        }

        if ($status === 404 || $exception instanceof NotFoundException) {
            return $this->renderErrorView('errors/404', 404, [
                'title' => 'Halaman Tidak Ditemukan (404)',
                'message' => $exception->getMessage(),
            ]);
        }

        if ($status === 419 || $exception instanceof CsrfMismatchException) {
            return $this->renderErrorView('errors/419', 419, [
                'title' => 'Sesi Formulir Kedaluwarsa (419)',
                'message' => $exception->getMessage(),
            ]);
        }

        if ($appConfig->debug && !$appConfig->isProduction()) {
            return Response::html($this->renderDebugExceptionPage($exception, $status), $status);
        }

        return $this->renderErrorView('errors/500', $status, [
            'title' => 'Kesalahan Server Internal (500)',
            'message' => 'Terjadi kesalahan sistem yang tidak terduga. Silakan hubungi administrator.',
            'referenceCode' => $refCode,
        ]);
    }

    private function configureErrorHandling(AppConfig $appConfig): void
    {
        if ($appConfig->debug && !$appConfig->isProduction()) {
            ini_set('display_errors', '1');
            error_reporting(E_ALL);
        } else {
            ini_set('display_errors', '0');
            error_reporting(E_ALL & ~E_DEPRECATED);
        }

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }

            throw new ErrorException($message, 0, $severity, $file, $line);
        });
    }

    private function loadRoutes(): void
    {
        $routesFile = $this->basePath . '/src/Config/routes.php';
        if (!is_file($routesFile)) {
            return;
        }

        $registrar = require $routesFile;
        if (is_callable($registrar)) {
            $registrar($this->router());
        }
    }

    private function publicErrorMessage(Throwable $exception, int $status, AppConfig $appConfig): string
    {
        if ($status < 500) {
            return $exception->getMessage();
        }

        if ($appConfig->debug && !$appConfig->isProduction()) {
            return $exception->getMessage();
        }

        return 'Terjadi kesalahan server internal.';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderErrorView(string $template, int $status, array $data): Response
    {
        /** @var View $view */
        $view = $this->container->get(View::class);

        if ($view->exists($template)) {
            $layout = $view->exists('layouts/auth') ? 'layouts/auth' : null;
            $html = $view->render($template, $data, $layout);

            return Response::html($html, $status);
        }

        $title = ViewHelpers::e($data['title'] ?? 'Kesalahan');
        $message = ViewHelpers::e($data['message'] ?? '');
        $ref = isset($data['referenceCode'])
            ? '<p class="ref">Kode Referensi: <strong>' . ViewHelpers::e($data['referenceCode']) . '</strong></p>'
            : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$title}</title>
</head>
<body>
    <main>
        <h1>{$title}</h1>
        <p>{$message}</p>
        {$ref}
    </main>
</body>
</html>
HTML;

        return Response::html($html, $status);
    }

    private function renderDebugExceptionPage(Throwable $exception, int $status): string
    {
        $class = ViewHelpers::e($exception::class);
        $message = ViewHelpers::e(Logger::redactString($exception->getMessage()));
        $file = ViewHelpers::e($exception->getFile());
        $line = $exception->getLine();
        $trace = ViewHelpers::e(Logger::redactString($exception->getTraceAsString()));

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Debug Error ({$status}) — {$class}</title>
</head>
<body>
    <main>
        <h1>[{$status}] {$class}</h1>
        <p>{$message}</p>
        <p><strong>Lokasi:</strong> {$file}:{$line}</p>
        <pre>{$trace}</pre>
    </main>
</body>
</html>
HTML;
    }
}
