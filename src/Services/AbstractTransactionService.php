<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;

/**
 * Helper dasar untuk validasi & kontrol transaksi atomik BarangMasukService dan BarangKeluarService.
 */
abstract class AbstractTransactionService
{
    protected readonly string $timezone;

    public function __construct(
        protected readonly TransactionManager $tx,
        ?AppConfig $appConfig = null,
    ) {
        $this->timezone = $appConfig?->timezone ?? AppConfig::DEFAULT_TIMEZONE;
    }

    public function todayDate(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($this->timezone)))->format('Y-m-d');
    }

    protected function nowTimestamp(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($this->timezone)))->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $errors
     */
    protected function validateDate(mixed $raw, string $field, string $label, array &$errors): string
    {
        $value = trim((string) ($raw ?? ''));
        if ($value === '') {
            $errors[$field] = sprintf('%s wajib diisi.', $label);

            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            $errors[$field] = sprintf('%s harus berformat YYYY-MM-DD yang valid.', $label);

            return '';
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            $errors[$field] = sprintf('%s bukan tanggal kalender yang valid.', $label);

            return '';
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $errors
     */
    protected function validatePositiveInt(mixed $raw, string $field, string $label, array &$errors): int
    {
        if (is_int($raw)) {
            if ($raw < 1) {
                $errors[$field] = sprintf('%s minimal bernilai 1.', $label);

                return 0;
            }

            return $raw;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || preg_match('/^-?\d+$/', $trimmed) !== 1) {
                $errors[$field] = sprintf('%s harus berupa bilangan bulat positif.', $label);

                return 0;
            }

            $value = (int) $trimmed;
            if ($value < 1) {
                $errors[$field] = sprintf('%s minimal bernilai 1.', $label);

                return 0;
            }

            return $value;
        }

        $errors[$field] = sprintf('%s harus berupa bilangan bulat positif.', $label);

        return 0;
    }

    /**
     * @param array<string, mixed> $errors
     */
    protected function validateOptionalPrice(mixed $raw, string $field, array &$errors): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $trimmed) !== 1) {
            $errors[$field] = 'Harga satuan harus berupa angka desimal yang valid.';

            return null;
        }

        if (str_starts_with($trimmed, '-')) {
            $errors[$field] = 'Harga satuan tidak boleh bernilai negatif.';

            return null;
        }

        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $trimmed) !== 1) {
            $errors[$field] = 'Harga satuan maksimal 13 digit bulat dan 2 angka di belakang koma.';

            return null;
        }

        return number_format((float) $trimmed, 2, '.', '');
    }

    /**
     * @param array<string, mixed> $errors
     */
    protected function validateOptionalStringMax(mixed $raw, string $field, string $label, int $maxLength, array &$errors): ?string
    {
        $normalized = $this->normalizeOptionalText($raw);
        if ($normalized === null) {
            return null;
        }

        if (mb_strlen($normalized, 'UTF-8') > $maxLength) {
            $errors[$field] = sprintf('%s maksimal %d karakter.', $label, $maxLength);
        }

        return $normalized;
    }

    protected function normalizeOptionalText(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim((string) $raw);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * Mengurutkan ID barang unik secara numerik menaik agar penguncian FOR UPDATE bebas deadlock.
     *
     * @param list<array{barang_id: int}> $items
     * @return list<int>
     */
    protected function sortedUniqueBarangIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $id = (int) $item['barang_id'];
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        $sorted = array_values($ids);
        sort($sorted, SORT_NUMERIC);

        return $sorted;
    }

    /**
     * Menyisipkan header transaksi dengan retry aman savepoint bila kode_transaksi bertabrakan saat konkuren.
     *
     * @param callable(int): int $inserter Callback menerima attempt offset (0..maxAttempts-1) dan mengembalikan header ID
     */
    protected function insertHeaderWithCollisionRetry(callable $inserter, int $maxAttempts = 5): int
    {
        $lastException = null;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            try {
                // Gunakan SAVEPOINT agar PostgreSQL tidak meracuni transaksi luar bila terjadi 23505
                return $this->tx->run(static fn (): int => $inserter($attempt));
            } catch (PDOException $exception) {
                if ($this->isUniqueConstraintViolation($exception)) {
                    $lastException = $exception;
                    continue;
                }

                throw $exception;
            }
        }

        throw new RuntimeException(
            'Gagal menghasilkan kode transaksi unik setelah beberapa percobaan.',
            0,
            $lastException
        );
    }

    protected function isUniqueConstraintViolation(PDOException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState === '23505') {
            return true;
        }

        if ($sqlState === '23000') {
            $driverCode = (int) ($exception->errorInfo[1] ?? 0);
            if ($driverCode === 1062 || $driverCode === 19 || str_contains(strtoupper($exception->getMessage()), 'UNIQUE')) {
                return true;
            }
        }

        return false;
    }
}
