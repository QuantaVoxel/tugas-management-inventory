<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use InvalidArgumentException;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;

/**
 * View Engine PHP Native dengan isolasi cakupan render, layout, dan partials.
 */
final class View
{
    public function __construct(
        private readonly string $viewsPath,
        private readonly ?CsrfTokenManager $csrf = null,
        private readonly ?FlashMessage $flash = null,
        private readonly ?Router $router = null,
        private readonly ?AppConfig $appConfig = null,
        private readonly ?DatabaseConfig $databaseConfig = null,
    ) {
        ViewHelpers::registerGlobalFunctions();
    }

    /**
     * Merender template utama beserta layout pembungkus opsional.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $user = $data['authUser'] ?? ViewHelpers::authUser();
        ViewHelpers::bind(
            csrf: $this->csrf,
            flash: $this->flash,
            router: $this->router,
            user: $user instanceof AuthUser ? $user : null,
        );

        $flashPayload = $this->flash?->consume() ?? [
            'messages' => [],
            'old' => [],
            'errors' => [],
        ];

        $sharedData = array_merge([
            'appConfig' => $this->appConfig,
            'databaseConfig' => $this->databaseConfig,
            'authUser' => $user instanceof AuthUser ? $user : null,
            'flashMessages' => $flashPayload['messages'],
            'validationErrors' => $flashPayload['errors'],
            'oldInput' => $flashPayload['old'],
            'view' => $this,
        ], $data);

        $content = $this->renderFile($template, $sharedData);

        if ($layout === null || trim($layout) === '') {
            return $content;
        }

        $layoutData = array_merge($sharedData, ['content' => $content]);

        return $this->renderFile($layout, $layoutData);
    }

    /**
     * Merender partial tanpa layout.
     *
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        return $this->renderFile($template, array_merge(['view' => $this], $data));
    }

    public function exists(string $template): bool
    {
        $path = $this->resolveTemplatePath($template);

        return is_file($path);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $template, array $data): string
    {
        $filePath = $this->resolveTemplatePath($template);
        if (!is_file($filePath)) {
            throw new RuntimeException(sprintf("File view tidak ditemukan: '%s'.", $template));
        }

        $renderer = function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
                $output = ob_get_clean();

                return is_string($output) ? $output : '';
            } catch (\Throwable $e) {
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }
                throw $e;
            }
        };

        return $renderer($filePath, $data);
    }

    private function resolveTemplatePath(string $template): string
    {
        $normalized = str_replace('\\', '/', trim($template));
        $normalized = ltrim($normalized, '/');

        if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            throw new InvalidArgumentException(sprintf("Path template tidak valid: '%s'.", $template));
        }

        if (!str_ends_with($normalized, '.php')) {
            $normalized .= '.php';
        }

        return rtrim($this->viewsPath, '/') . '/' . $normalized;
    }
}
