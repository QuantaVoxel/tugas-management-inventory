<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use DateTimeImmutable;
use Throwable;

/**
 * Pencatat log aplikasi terstruktur ke storage/logs/app.log dengan redaksi data sensitif.
 */
final class Logger
{
    /** @var list<string> */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'pwd',
        'secret',
        'token',
        'csrf',
        'authorization',
        'cookie',
        'session',
        'dsn',
        'credential',
        'api_key',
        'apikey',
        'private_key',
    ];

    public function __construct(
        private readonly string $logFilePath,
    ) {
    }

    public static function default(string $basePath): self
    {
        return new self(rtrim($basePath, '/') . '/storage/logs/app.log');
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = []): void
    {
        $this->log('DEBUG', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('INFO', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('WARNING', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('ERROR', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function critical(string $message, array $context = []): void
    {
        $this->log('CRITICAL', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        $timestamp = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $safeLevel = strtoupper(trim($level));
        $safeMessage = self::redactString($message);
        $safeContext = self::redactContext($context);

        $line = sprintf('[%s] [%s] %s', $timestamp, $safeLevel, $safeMessage);
        if ($safeContext !== []) {
            $encoded = json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded !== false) {
                $line .= ' ' . $encoded;
            }
        }
        $line .= PHP_EOL;

        $dir = dirname($this->logFilePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($this->logFilePath, $line, FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * @param array<mixed> $context
     * @return array<mixed>
     */
    public static function redactContext(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            $keyString = is_string($key) ? $key : (string) $key;

            if (self::isSensitiveKey($keyString)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::redactContext($value);
                continue;
            }

            if ($value instanceof Throwable) {
                $sanitized[$key] = [
                    'exception' => $value::class,
                    'message' => self::redactString($value->getMessage()),
                    'file' => $value->getFile(),
                    'line' => $value->getLine(),
                ];
                continue;
            }

            if (is_string($value)) {
                $sanitized[$key] = self::redactString($value);
                continue;
            }

            if (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
                continue;
            }

            $sanitized[$key] = '[OBJECT:' . get_debug_type($value) . ']';
        }

        return $sanitized;
    }

    public static function redactString(string $text): string
    {
        $patterns = [
            '/((?:password|passwd|pwd|secret|token|_token|csrf|api_key)\s*[=:]\s*)([^\s;,&"\']+)/i' => '$1[REDACTED]',
            '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i' => '$1[REDACTED]',
            '/((?:pgsql|mysql):\/\/[^:\s\/]+:)([^@\s\/]+)(@)/i' => '$1[REDACTED]$3',
        ];

        $result = $text;
        foreach ($patterns as $pattern => $replacement) {
            $replaced = preg_replace($pattern, $replacement, $result);
            if ($replaced !== null) {
                $result = $replaced;
            }
        }

        return $result;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
