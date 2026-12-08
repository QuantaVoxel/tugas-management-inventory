<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Core;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Core\Database\DatabaseDialectInterface;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Core\Database\PgsqlDialect;

/**
 * Pengujian kontrak dialek SQL PostgreSQL vs MySQL 8+ dan factory dialek koneksi.
 */
final class PgsqlMysqlDialectTest extends TestCase
{
    public function testCreateDialectResolvesPgsqlAndMysql(): void
    {
        $pgsql = DatabaseConnection::createDialect(DatabaseConfig::DRIVER_PGSQL);
        $mysql = DatabaseConnection::createDialect(DatabaseConfig::DRIVER_MYSQL);

        self::assertInstanceOf(DatabaseDialectInterface::class, $pgsql);
        self::assertInstanceOf(PgsqlDialect::class, $pgsql);
        self::assertSame('pgsql', $pgsql->driver());

        self::assertInstanceOf(DatabaseDialectInterface::class, $mysql);
        self::assertInstanceOf(MysqlDialect::class, $mysql);
        self::assertSame('mysql', $mysql->driver());
    }

    public function testCreateDialectRejectsUnsupportedDriver(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DatabaseConnection::createDialect('sqlite');
    }

    public function testQuoteIdentifierHandlesSimpleAndQualifiedNames(): void
    {
        $pgsql = new PgsqlDialect();
        $mysql = new MysqlDialect();

        self::assertSame('"nama_barang"', $pgsql->quoteIdentifier('nama_barang'));
        self::assertSame('`nama_barang`', $mysql->quoteIdentifier('nama_barang'));

        self::assertSame('"b"."stok_minimum"', $pgsql->quoteIdentifier('b.stok_minimum'));
        self::assertSame('`b`.`stok_minimum`', $mysql->quoteIdentifier('b.stok_minimum'));
    }

    public function testQuoteIdentifierRejectsUnsafeCharacters(): void
    {
        $pgsql = new PgsqlDialect();

        $this->expectException(InvalidArgumentException::class);
        $pgsql->quoteIdentifier('nama_barang; DROP TABLE barang');
    }

    public function testCaseInsensitiveLikeExpressionAndOperator(): void
    {
        $pgsql = new PgsqlDialect();
        $mysql = new MysqlDialect();

        self::assertSame('ILIKE', $pgsql->likeOperator());
        self::assertSame('LIKE', $mysql->likeOperator());

        self::assertSame('b.nama_barang ILIKE :keyword', $pgsql->caseInsensitiveLikeExpr('b.nama_barang', ':keyword'));
        self::assertSame('b.nama_barang LIKE :keyword', $mysql->caseInsensitiveLikeExpr('b.nama_barang', ':keyword'));
        self::assertSame('kode_barang ILIKE ?', $pgsql->caseInsensitiveLikeExpr('kode_barang', '?'));
    }

    public function testCaseInsensitiveLikeRejectsInvalidPlaceholder(): void
    {
        $mysql = new MysqlDialect();

        $this->expectException(InvalidArgumentException::class);
        $mysql->caseInsensitiveLikeExpr('nama_barang', 'literal_without_colon');
    }

    public function testBindBoolUsesNativeBoolForPgsqlAndTinyIntForMysql(): void
    {
        $pgsql = new PgsqlDialect();
        $mysql = new MysqlDialect();

        $pgStmt = $this->createMock(PDOStatement::class);
        $pgStmt->expects(self::exactly(2))
            ->method('bindValue')
            ->willReturnCallback(static function (string|int $param, mixed $val, int $type): bool {
                if ($param === ':aktif') {
                    self::assertTrue($val);
                    self::assertSame(PDO::PARAM_BOOL, $type);
                } else {
                    self::assertSame(':nonaktif', $param);
                    self::assertFalse($val);
                    self::assertSame(PDO::PARAM_BOOL, $type);
                }

                return true;
            });

        $pgsql->bindBool($pgStmt, ':aktif', true);
        $pgsql->bindBool($pgStmt, ':nonaktif', false);

        $myStmt = $this->createMock(PDOStatement::class);
        $myStmt->expects(self::exactly(2))
            ->method('bindValue')
            ->willReturnCallback(static function (string|int $param, mixed $val, int $type): bool {
                if ($param === ':aktif') {
                    self::assertSame(1, $val);
                    self::assertSame(PDO::PARAM_INT, $type);
                } else {
                    self::assertSame(':nonaktif', $param);
                    self::assertSame(0, $val);
                    self::assertSame(PDO::PARAM_INT, $type);
                }

                return true;
            });

        $mysql->bindBool($myStmt, ':aktif', true);
        $mysql->bindBool($myStmt, ':nonaktif', false);
    }

    public function testDateFormatPeriodSupportsDayWeekMonthAndYear(): void
    {
        $pgsql = new PgsqlDialect();
        $mysql = new MysqlDialect();

        self::assertSame("TO_CHAR(tanggal_masuk, 'YYYY-MM-DD')", $pgsql->dateFormatPeriod('tanggal_masuk', 'day'));
        self::assertSame("TO_CHAR(tanggal_masuk, 'IYYY-\"W\"IW')", $pgsql->dateFormatPeriod('tanggal_masuk', 'week'));
        self::assertSame("TO_CHAR(bm.tanggal_masuk, 'YYYY-MM')", $pgsql->dateFormatPeriod('bm.tanggal_masuk', 'month'));
        self::assertSame("TO_CHAR(created_at, 'YYYY')", $pgsql->dateFormatPeriod('created_at', 'year'));

        self::assertSame("DATE_FORMAT(tanggal_masuk, '%Y-%m-%d')", $mysql->dateFormatPeriod('tanggal_masuk', 'day'));
        self::assertSame("DATE_FORMAT(tanggal_masuk, '%x-W%v')", $mysql->dateFormatPeriod('tanggal_masuk', 'week'));
        self::assertSame("DATE_FORMAT(bm.tanggal_masuk, '%Y-%m')", $mysql->dateFormatPeriod('bm.tanggal_masuk', 'month'));
        self::assertSame("DATE_FORMAT(created_at, '%Y')", $mysql->dateFormatPeriod('created_at', 'year'));
    }

    public function testDateFormatPeriodRejectsUnsupportedGranularity(): void
    {
        $pgsql = new PgsqlDialect();

        $this->expectException(InvalidArgumentException::class);
        $pgsql->dateFormatPeriod('tanggal_masuk', 'quarter');
    }

    public function testForUpdateClauseIsConsistentAcrossDialects(): void
    {
        self::assertSame('FOR UPDATE', (new PgsqlDialect())->forUpdateClause());
        self::assertSame('FOR UPDATE', (new MysqlDialect())->forUpdateClause());
    }

    public function testPgsqlInsertAndGetIdAppendsReturningIdAndReadsScalar(): void
    {
        $pgsql = new PgsqlDialect();
        $sql = 'INSERT INTO kategori_barang (kode_kategori, nama_kategori) VALUES (:kode, :nama)';
        $params = [':kode' => 'KAT-TEST', ':nama' => 'Kategori Uji'];

        $stmt = $this->createMock(PDOStatement::class);
        $stmt->expects(self::once())
            ->method('execute')
            ->with($params)
            ->willReturn(true);
        $stmt->expects(self::once())
            ->method('fetchColumn')
            ->willReturn('42');

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())
            ->method('prepare')
            ->with($sql . ' RETURNING id')
            ->willReturn($stmt);

        $id = $pgsql->insertAndGetId($pdo, $sql, $params, 'kategori_barang');

        self::assertSame(42, $id);
    }

    public function testPgsqlInsertAndGetIdPreservesExistingReturningAndFallsBackToSequence(): void
    {
        $pgsql = new PgsqlDialect();
        $sql = 'INSERT INTO roles (kode_role, nama_role) VALUES (:kode, :nama) RETURNING id';
        $params = [':kode' => 'admin', ':nama' => 'Admin'];

        $stmt = $this->createMock(PDOStatement::class);
        $stmt->expects(self::once())
            ->method('execute')
            ->with($params)
            ->willReturn(true);
        $stmt->expects(self::once())
            ->method('fetchColumn')
            ->willReturn(false);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())
            ->method('prepare')
            ->with($sql)
            ->willReturn($stmt);
        $pdo->expects(self::once())
            ->method('lastInsertId')
            ->with('roles_id_seq')
            ->willReturn('7');

        $id = $pgsql->insertAndGetId($pdo, $sql, $params, 'roles');

        self::assertSame(7, $id);
    }

    public function testMysqlInsertAndGetIdExecutesStatementAndReadsLastInsertId(): void
    {
        $mysql = new MysqlDialect();
        $sql = 'INSERT INTO kategori_barang (kode_kategori, nama_kategori) VALUES (:kode, :nama)';
        $params = [':kode' => 'KAT-TEST', ':nama' => 'Kategori Uji'];

        $stmt = $this->createMock(PDOStatement::class);
        $stmt->expects(self::once())
            ->method('execute')
            ->with($params)
            ->willReturn(true);

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())
            ->method('prepare')
            ->with($sql)
            ->willReturn($stmt);
        $pdo->expects(self::once())
            ->method('lastInsertId')
            ->willReturn('19');

        $id = $mysql->insertAndGetId($pdo, $sql, $params, 'kategori_barang');

        self::assertSame(19, $id);
    }

    public function testDatabaseConnectionEnforcesMandatoryPdoSecurityOptions(): void
    {
        self::assertSame(PDO::ERRMODE_EXCEPTION, DatabaseConnection::REQUIRED_PDO_OPTIONS[PDO::ATTR_ERRMODE]);
        self::assertSame(PDO::FETCH_ASSOC, DatabaseConnection::REQUIRED_PDO_OPTIONS[PDO::ATTR_DEFAULT_FETCH_MODE]);
        self::assertFalse(DatabaseConnection::REQUIRED_PDO_OPTIONS[PDO::ATTR_EMULATE_PREPARES]);
        self::assertFalse(DatabaseConnection::REQUIRED_PDO_OPTIONS[PDO::ATTR_STRINGIFY_FETCHES]);
    }
}
