<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core\Database;

use InvalidArgumentException;

/**
 * Logika validasi bersama untuk implementasi dialek SQL PostgreSQL dan MySQL.
 */
abstract class AbstractSqlDialect implements DatabaseDialectInterface
{
    /** @var list<string> */
    protected const SUPPORTED_GRANULARITIES = ['day', 'week', 'month', 'year'];

    public function forUpdateClause(): string
    {
        return 'FOR UPDATE';
    }

    public function caseInsensitiveLikeExpr(string $column, string $param): string
    {
        $safeColumn = $this->assertValidIdentifier($column);
        $safeParam = $this->assertValidParam($param);

        return sprintf('%s %s %s', $safeColumn, $this->likeOperator(), $safeParam);
    }

    /**
     * Memecah dan memvalidasi identifier SQL ('kolom' atau 'tabel.kolom').
     *
     * @return list<string>
     */
    protected function parseIdentifierSegments(string $identifier): array
    {
        $trimmed = trim($identifier);
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                sprintf("Identifier SQL tidak valid: '%s'.", $identifier)
            );
        }

        return explode('.', $trimmed);
    }

    protected function assertValidIdentifier(string $identifier): string
    {
        return implode('.', $this->parseIdentifierSegments($identifier));
    }

    protected function assertValidParam(string $param): string
    {
        $trimmed = trim($param);
        if (preg_match('/^(:[a-zA-Z_][a-zA-Z0-9_]*|\?)$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                sprintf("Placeholder parameter PDO tidak valid: '%s'.", $param)
            );
        }

        return $trimmed;
    }

    protected function normalizeGranularity(string $granularity): string
    {
        $normalized = strtolower(trim($granularity));
        if (!in_array($normalized, self::SUPPORTED_GRANULARITIES, true)) {
            throw new InvalidArgumentException(
                sprintf(
                    "Granularitas periode tidak didukung: '%s'. Nilai yang diizinkan: %s.",
                    $granularity,
                    implode(', ', self::SUPPORTED_GRANULARITIES)
                )
            );
        }

        return $normalized;
    }
}
