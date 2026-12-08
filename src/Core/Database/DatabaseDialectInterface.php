<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core\Database;

use PDO;
use PDOStatement;

/**
 * Kontrak abstraksi perbedaan sintaks SQL antara PostgreSQL dan MySQL 8+.
 */
interface DatabaseDialectInterface
{
    /**
     * Mengembalikan nama driver dialek aktif ('pgsql' atau 'mysql').
     */
    public function driver(): string;

    /**
     * Mengutip identifier SQL (kolom atau tabel.kolom) secara aman sesuai dialek.
     */
    public function quoteIdentifier(string $identifier): string;

    /**
     * Menjalankan statement INSERT dan mengembalikan ID primary key yang baru dibuat.
     *
     * @param array<int|string, mixed> $params
     */
    public function insertAndGetId(PDO $pdo, string $sql, array $params, string $table): int;

    /**
     * Mengembalikan operator LIKE yang bersifat case-insensitive.
     */
    public function likeOperator(): string;

    /**
     * Membentuk ekspresi pencarian case-insensitive antara kolom dan placeholder parameter.
     */
    public function caseInsensitiveLikeExpr(string $column, string $param): string;

    /**
     * Mengikat parameter boolean secara portabel sesuai perilaku driver PDO.
     */
    public function bindBool(PDOStatement $stmt, string|int $param, bool $value): void;

    /**
     * Membentuk ekspresi SQL pemformatan periode tanggal/waktu untuk agregasi laporan & grafik.
     */
    public function dateFormatPeriod(string $column, string $granularity): string;

    /**
     * Mengembalikan klausa penguncian baris konkuren (FOR UPDATE).
     */
    public function forUpdateClause(): string;
}
