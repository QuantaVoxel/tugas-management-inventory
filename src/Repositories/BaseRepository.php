<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Core\Database\DatabaseDialectInterface;

/**
 * Kelas dasar Repository PDO yang menyediakan utilitas portabel PostgreSQL & MySQL 8+.
 */
abstract class BaseRepository
{
    protected readonly string $timezone;

    public function __construct(
        protected readonly PDO $pdo,
        protected readonly DatabaseDialectInterface $dialect,
        ?AppConfig $appConfig = null,
    ) {
        $this->timezone = $appConfig?->timezone ?? AppConfig::DEFAULT_TIMEZONE;
    }

    /**
     * Menghasilkan timestamp aplikasi saat ini (Y-m-d H:i:s) sesuai APP_TIMEZONE.
     */
    protected function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($this->timezone)))->format('Y-m-d H:i:s');
    }

    /**
     * Melakukan escape wildcard LIKE/ILIKE (\, %, _) sebelum dikirim sebagai parameter terikat.
     */
    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Membentuk pola pencarian substring LIKE/ILIKE yang aman terhadap wildcard literal.
     */
    protected function likePattern(string $keyword): string
    {
        return '%' . $this->escapeLike(trim($keyword)) . '%';
    }

    /**
     * Membentuk ekspresi pencarian case-insensitive lintas dialek (ILIKE vs LIKE).
     */
    protected function caseInsensitiveLikeExpr(string $column, string $param): string
    {
        return $this->dialect->caseInsensitiveLikeExpr($column, $param);
    }

    /**
     * Mengikat parameter boolean secara portabel sesuai dialek aktif.
     */
    protected function bindBool(PDOStatement $stmt, string|int $param, bool $value): void
    {
        $this->dialect->bindBool($stmt, $param, $value);
    }

    /**
     * Mengikat parameter paginasi :limit dan :offset secara eksplisit sebagai integer.
     */
    protected function bindPagination(PDOStatement $stmt, int $limit, int $offset): void
    {
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    }

    /**
     * Mengembalikan klausa paginasi ANSI standar yang kompatibel di PostgreSQL dan MySQL.
     */
    protected function paginationClause(): string
    {
        return 'LIMIT :limit OFFSET :offset';
    }

    /**
     * Memvalidasi kolom pengurutan terhadap whitelist dan menghasilkan klausa kolom + arah aman.
     *
     * @param array<string, string>|list<string> $allowedColumns Peta [alias => kolom_sql] atau daftar kolom
     */
    protected function resolveOrderBy(
        string $sort,
        string $dir,
        array $allowedColumns,
        string $defaultSort,
        string $defaultDir = 'ASC',
    ): string {
        $normalizedSort = strtolower(trim($sort));
        $normalizedDir = strtoupper(trim($dir));
        $fallbackDir = strtoupper(trim($defaultDir)) === 'DESC' ? 'DESC' : 'ASC';

        $safeDir = in_array($normalizedDir, ['ASC', 'DESC'], true) ? $normalizedDir : $fallbackDir;

        if (array_is_list($allowedColumns)) {
            $column = in_array($normalizedSort, $allowedColumns, true)
                ? $normalizedSort
                : $defaultSort;
        } else {
            $column = $allowedColumns[$normalizedSort]
                ?? $allowedColumns[$defaultSort]
                ?? $defaultSort;
        }

        return $this->dialect->quoteIdentifier($column) . ' ' . $safeDir;
    }

    /**
     * Mengikat kumpulan parameter ke statement PDO dengan tipe data yang tepat.
     *
     * @param array<string, mixed> $params
     */
    protected function bindTypedValues(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $param => $value) {
            if (is_bool($value)) {
                $this->bindBool($stmt, $param, $value);
                continue;
            }

            if (is_int($value)) {
                $stmt->bindValue($param, $value, PDO::PARAM_INT);
                continue;
            }

            if ($value === null) {
                $stmt->bindValue($param, null, PDO::PARAM_NULL);
                continue;
            }

            $stmt->bindValue($param, (string) $value, PDO::PARAM_STR);
        }
    }

    /**
     * Menjalankan INSERT portabel dan mengembalikan ID baru.
     * Nilai boolean dikonversi ke 1/0 agar aman di PgSQL BOOLEAN maupun MySQL TINYINT(1).
     *
     * @param array<string, mixed> $params
     */
    protected function insertAndGetId(string $sql, array $params, string $table): int
    {
        $normalized = [];
        foreach ($params as $key => $value) {
            $normalized[$key] = is_bool($value) ? ($value ? 1 : 0) : $value;
        }

        return $this->dialect->insertAndGetId($this->pdo, $sql, $normalized, $table);
    }

    /**
     * Menormalkan batas halaman dan menghitung metadata paginasi.
     *
     * @return array{total: int, page: int, per_page: int, total_pages: int, offset: int}
     */
    protected function normalizePagination(int $page, int $perPage, int $total): array
    {
        $safeTotal = max(0, $total);
        $safePerPage = max(1, $perPage);
        $totalPages = max(1, (int) ceil($safeTotal / $safePerPage));
        $safePage = max(1, min($page, $totalPages));

        return [
            'total' => $safeTotal,
            'page' => $safePage,
            'per_page' => $safePerPage,
            'total_pages' => $totalPages,
            'offset' => ($safePage - 1) * $safePerPage,
        ];
    }

    protected function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 't', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    /**
     * Menormalkan filter status aktif/nonaktif dari query string ('aktif', 'nonaktif', '1', '0', bool).
     */
    protected function normalizeBooleanFilter(mixed $raw): ?bool
    {
        if (is_bool($raw)) {
            return $raw;
        }

        if ($raw === null) {
            return null;
        }

        $normalized = strtolower(trim((string) $raw));
        if ($normalized === '' || $normalized === 'all' || $normalized === 'semua') {
            return null;
        }

        if (in_array($normalized, ['1', 'true', 'active', 'aktif'], true)) {
            return true;
        }

        if (in_array($normalized, ['0', 'false', 'inactive', 'nonaktif'], true)) {
            return false;
        }

        return null;
    }
}
