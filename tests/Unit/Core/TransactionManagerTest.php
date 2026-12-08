<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Core;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;

/**
 * Pengujian TransactionManager termasuk rollback otomatis dan nested transaction SAVEPOINT.
 */
final class TransactionManagerTest extends TestCase
{
    private function createInMemoryPdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('CREATE TABLE test_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');

        return $pdo;
    }

    public function testRunCommitsOnSuccessAndRollsBackOnException(): void
    {
        $pdo = $this->createInMemoryPdo();
        $tx = new TransactionManager($pdo);

        $insertedId = $tx->run(function (PDO $db): int {
            $db->exec("INSERT INTO test_items (name) VALUES ('sukses')");

            return (int) $db->lastInsertId();
        });

        self::assertSame(1, $insertedId);
        self::assertFalse($pdo->inTransaction());

        try {
            $tx->run(function (PDO $db): void {
                $db->exec("INSERT INTO test_items (name) VALUES ('gagal')");
                throw new RuntimeException('Simulasi kegagalan');
            });
            self::fail('Seharusnya melempar RuntimeException.');
        } catch (RuntimeException) {
            // Diharapkan
        }

        self::assertFalse($pdo->inTransaction());
        $count = (int) $pdo->query('SELECT COUNT(*) FROM test_items')->fetchColumn();
        self::assertSame(1, $count);
    }

    public function testNestedRunUsesSavepointWhenTransactionAlreadyActive(): void
    {
        $pdo = $this->createInMemoryPdo();
        $tx = new TransactionManager($pdo);

        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO test_items (name) VALUES ('outer')");

        try {
            $tx->run(function (PDO $db): void {
                $db->exec("INSERT INTO test_items (name) VALUES ('inner_fail')");
                throw new RuntimeException('Inner gagal');
            });
            self::fail('Seharusnya melempar RuntimeException.');
        } catch (RuntimeException) {
            // Savepoint rollback seharusnya hanya membatalkan inner_fail
        }

        $tx->run(function (PDO $db): void {
            $db->exec("INSERT INTO test_items (name) VALUES ('inner_ok')");
        });

        self::assertTrue($pdo->inTransaction());
        $pdo->commit();

        $names = $pdo->query('SELECT name FROM test_items ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['outer', 'inner_ok'], $names);
    }
}
