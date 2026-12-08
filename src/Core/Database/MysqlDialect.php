<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core\Database;

use PDO;
use PDOStatement;

/**
 * Implementasi dialek SQL khusus MySQL 8.0.16+ (InnoDB, utf8mb4).
 */
final class MysqlDialect extends AbstractSqlDialect
{
    public function driver(): string
    {
        return 'mysql';
    }

    public function quoteIdentifier(string $identifier): string
    {
        $segments = $this->parseIdentifierSegments($identifier);

        return implode(
            '.',
            array_map(static fn (string $segment): string => '`' . $segment . '`', $segments)
        );
    }

    public function insertAndGetId(PDO $pdo, string $sql, array $params, string $table): int
    {
        $this->assertValidIdentifier($table);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $pdo->lastInsertId();
    }

    public function likeOperator(): string
    {
        return 'LIKE';
    }

    public function bindBool(PDOStatement $stmt, string|int $param, bool $value): void
    {
        $stmt->bindValue($param, $value ? 1 : 0, PDO::PARAM_INT);
    }

    public function dateFormatPeriod(string $column, string $granularity): string
    {
        $safeColumn = $this->assertValidIdentifier($column);
        $period = $this->normalizeGranularity($granularity);

        $format = match ($period) {
            'day' => '%Y-%m-%d',
            'week' => '%x-W%v',
            'month' => '%Y-%m',
            'year' => '%Y',
        };

        return sprintf("DATE_FORMAT(%s, '%s')", $safeColumn, $format);
    }
}
