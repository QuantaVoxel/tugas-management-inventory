<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use RuntimeException;

/**
 * Pembungkus HTTP Response beserta security headers dan ekspor CSV aman anti formula injection.
 */
final class Response
{
    public const UTF8_BOM = "\xEF\xBB\xBF";

    public const DEFAULT_CSP = "default-src 'self'; script-src 'self'; style-src 'self'; "
        . "img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'self'; "
        . "frame-ancestors 'self'; form-action 'self'";

    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly string $body = '',
        private readonly int $statusCode = 200,
        array $headers = [],
    ) {
        $this->headers = $headers;
    }

    /**
     * @param array<string, string> $headers
     */
    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        $mergedHeaders = array_merge(
            self::baseSecurityHeaders(),
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Security-Policy' => self::DEFAULT_CSP,
            ],
            $headers
        );

        return new self($body, $status, $mergedHeaders);
    }

    /**
     * @param array<mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('Gagal mengkodekan respons JSON.');
        }

        $mergedHeaders = array_merge(
            self::baseSecurityHeaders(),
            ['Content-Type' => 'application/json; charset=UTF-8'],
            $headers
        );

        return new self($encoded, $status, $mergedHeaders);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function redirect(string $url, int $status = 302, array $headers = []): self
    {
        $safeUrl = str_replace(["\r", "\n", "\0"], '', trim($url));
        if ($safeUrl === '') {
            $safeUrl = '/';
        }

        $mergedHeaders = array_merge(
            self::baseSecurityHeaders(),
            ['Location' => $safeUrl],
            $headers
        );

        return new self('', $status, $mergedHeaders);
    }

    /**
     * Menghasilkan unduhan CSV UTF-8 dengan BOM dan sanitasi anti CSV Formula Injection.
     *
     * @param list<string> $headers
     * @param iterable<array<int|string, mixed>> $rows
     */
    public static function csvDownload(string $filename, array $headers, iterable $rows): self
    {
        $safeFilename = self::sanitizeFilename($filename);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Gagal membuka stream sementara untuk ekspor CSV.');
        }

        fwrite($stream, self::UTF8_BOM);

        if ($headers !== []) {
            $sanitizedHeaders = array_map(
                static fn (mixed $cell): string => self::sanitizeCsvCell($cell),
                $headers
            );
            fputcsv($stream, $sanitizedHeaders, ',', '"', '');
        }

        foreach ($rows as $row) {
            $sanitizedRow = [];
            foreach ($row as $cell) {
                $sanitizedRow[] = self::sanitizeCsvCell($cell);
            }
            fputcsv($stream, $sanitizedRow, ',', '"', '');
        }

        rewind($stream);
        $csvContent = stream_get_contents($stream);
        fclose($stream);

        if ($csvContent === false) {
            throw new RuntimeException('Gagal membaca konten CSV dari stream sementara.');
        }

        return new self(
            $csvContent,
            200,
            array_merge(
                self::baseSecurityHeaders(),
                [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => sprintf('attachment; filename="%s"', $safeFilename),
                    'Cache-Control' => 'no-store, no-cache, must-revalidate',
                    'Pragma' => 'no-cache',
                ]
            )
        );
    }

    /**
     * Men-sanitasi sel CSV agar karakter awal berbahaya (=, +, -, @, \t, \r) tidak dieksekusi spreadsheet.
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (
            preg_match('/^[=+\-@\t\r]/', $str) === 1
            || preg_match('/^[ ]+[=+\-@]/', $str) === 1
        ) {
            return "'" . $str;
        }

        return $str;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        $needle = strtolower(trim($name));

        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $needle) {
                return $value;
            }
        }

        return null;
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = $this->headers;
        $headers[$name] = $value;

        return new self($this->body, $this->statusCode, $headers);
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                $safeName = str_replace(["\r", "\n"], '', $name);
                $safeValue = str_replace(["\r", "\n"], '', $value);
                header($safeName . ': ' . $safeValue);
            }
        }

        echo $this->body;
    }

    /**
     * @return array<string, string>
     */
    private static function baseSecurityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
    }

    private static function sanitizeFilename(string $filename): string
    {
        $basename = basename(str_replace(['\\', "\0", "\r", "\n", '"'], '', trim($filename)));
        $cleaned = preg_replace('/[^A-Za-z0-9._-]/', '_', $basename) ?? 'laporan.csv';
        $cleaned = ltrim($cleaned, '.');

        if ($cleaned === '') {
            $cleaned = 'laporan.csv';
        }

        if (!str_ends_with(strtolower($cleaned), '.csv')) {
            $cleaned .= '.csv';
        }

        return $cleaned;
    }
}
