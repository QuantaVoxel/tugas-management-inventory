<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core\Database;

use PDO;
use Throwable;

/**
 * Pengelola transaksi PDO atomik dengan guard nested transaction berbasis SAVEPOINT.
 */
final class TransactionManager
{
    private readonly PDO $pdo;
    private int $savepointDepth = 0;

    public function __construct(PDO|DatabaseConnection $connection)
    {
        $this->pdo = $connection instanceof DatabaseConnection
            ? $connection->pdo()
            : $connection;
    }

    /**
     * Menjalankan closure di dalam satu transaksi ACID.
     * Jika transaksi sudah aktif (mis. wrapper integration test), memakai SAVEPOINT.
     *
     * @template T
     * @param callable(PDO): T $fn
     * @return T
     */
    public function run(callable $fn): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $this->runWithSavepoint($fn);
        }

        $this->pdo->beginTransaction();

        try {
            $result = $fn($this->pdo);

            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @template T
     * @param callable(PDO): T $fn
     * @return T
     */
    private function runWithSavepoint(callable $fn): mixed
    {
        $depth = ++$this->savepointDepth;
        $savepoint = 'sp_tx_' . $depth;

        $this->pdo->exec('SAVEPOINT ' . $savepoint);

        try {
            $result = $fn($this->pdo);

            if ($this->pdo->inTransaction()) {
                $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }

            throw $exception;
        } finally {
            $this->savepointDepth = max(0, $this->savepointDepth - 1);
        }
    }
}
