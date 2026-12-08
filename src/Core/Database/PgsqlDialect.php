<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core\Database;

use PDO;
use PDOStatement;

/**
 * Implementasi dialek SQL khusus PostgreSQL 15+.
 */
final class PgsqlDialect extends AbstractSqlDialect
{
    public function driver(): string
    {
        return 'pgsql';
    }

    public function quoteIdentifier(string $identifier): string
    {
        $segments = $this->parseIdentifierSegments($identifier);

        return implode(
            '.',
            array_map(static fn (string $segment): string => '"' . $segment . '"', $segments)
        );
    }

    public function insertAndGetId(PDO $pdo, string $sql, array $params, string $table): int
    {
        $safeTable = $this->assertValidIdentifier($table);
        $normalizedSql = rtrim(trim($sql), ';');

        if (preg_match('/\bRETURNING\b/i', $normalizedSql) !== 1) {
            $normalizedSql .= ' RETURNING id';
        }

        $stmt = $pdo->prepare($normalizedSql);
        $stmt->execute($params);

        $id = $stmt->fetchColumn();
        if ($id === false || $id === null) {
            return (int) $pdo->lastInsertId($safeTable . '_id_seq');
        }

        return (int) $id;
    }

    public function likeOperator(): string
    {
        return 'ILIKE';
    }

    public function bindBool(PDOStatement $stmt, string|int $param, bool $value): void
    {
        $stmt->bindValue($param, $value, PDO::PARAM_BOOL);
    }

    public function dateFormatPeriod(string $column, string $granularity): string
    {
        $safeColumn = $this->assertValidIdentifier($column);
        $period = $this->normalizeGranularity($granularity);

        $format = match ($period) {
            'day' => 'YYYY-MM-DD',
            'week' => 'IYYY-"W"IW',
            'month' => 'YYYY-MM',
            'year' => 'YYYY',
        };

        return sprintf("TO_CHAR(%s, '%s')", $safeColumn, $format);
    }
}
