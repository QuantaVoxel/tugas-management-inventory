<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use PDO;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;
use Venom\AldoInventoryManagement\Exceptions\InsufficientStockException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Repositories\BarangKeluarRepository;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Services\BarangKeluarService;

/**
 * Pengujian unit BarangKeluarService (M8): 3 lapis anti-stok negatif, rollback multi-item, duplikasi, dan void Admin.
 */
final class BarangKeluarServiceTest extends TestCase
{
    private PDO $pdo;
    private BarangKeluarService $service;
    private int $userId;
    private int $adminId;
    private int $barang1Id;
    private int $barang2Id;
    private int $barang3Id;
    private int $barangNonaktifId;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        $this->createSchemaAndSeed();

        $dialect = new MysqlDialect();
        $this->service = new BarangKeluarService(
            tx: new TransactionManager($this->pdo),
            keluarRepo: new BarangKeluarRepository($this->pdo, $dialect),
            barangRepo: new BarangRepository($this->pdo, $dialect),
        );
    }

    public function testCreateMultiItemDecrementsAllStocksAtomically(): void
    {
        $id = $this->service->create(
            header: [
                'tanggal_keluar' => '2026-12-09',
                'penerima' => 'Divisi Keuangan',
                'catatan' => 'Kebutuhan operasional Desember',
            ],
            items: [
                ['barang_id' => $this->barang3Id, 'jumlah' => 2, 'keterangan' => 'Ruang Rapat'],
                ['barang_id' => $this->barang1Id, 'jumlah' => 7, 'keterangan' => 'Staf Finance'],
                ['barang_id' => $this->barang2Id, 'jumlah' => 4],
            ],
            userId: $this->userId,
        );

        $saved = $this->service->findOrFail($id);
        self::assertSame('BK-20261209-0001', $saved->kodeTransaksi);
        self::assertSame('Divisi Keuangan', $saved->penerima);
        self::assertSame(BarangKeluar::STATUS_SELESAI, $saved->status);
        self::assertCount(3, $saved->details);
        self::assertSame(13, $saved->totalUnit);

        // Stok awal (10, 4, 5) - (7, 4, 2) = (3, 0, 3)
        self::assertSame(3, $this->fetchStock($this->barang1Id));
        self::assertSame(0, $this->fetchStock($this->barang2Id));
        self::assertSame(3, $this->fetchStock($this->barang3Id));
    }

    public function testCreateRollsBackCompletelyWhenOneItemLacksStock(): void
    {
        try {
            $this->service->create(
                header: [
                    'tanggal_keluar' => '2026-12-09',
                    'penerima' => 'Unit Operasional',
                ],
                items: [
                    ['barang_id' => $this->barang1Id, 'jumlah' => 5], // Cukup (stok 10)
                    ['barang_id' => $this->barang2Id, 'jumlah' => 6], // Kurang (stok 4)
                    ['barang_id' => $this->barang3Id, 'jumlah' => 9], // Kurang (stok 5)
                ],
                userId: $this->userId,
            );
            self::fail('Seharusnya melempar InsufficientStockException.');
        } catch (InsufficientStockException $exception) {
            $shortages = $exception->shortages();
            self::assertCount(2, $shortages);
            self::assertSame($this->barang2Id, $shortages[0]['barang_id']);
            self::assertSame(4, $shortages[0]['tersedia']);
            self::assertSame(6, $shortages[0]['diminta']);
            self::assertSame($this->barang3Id, $shortages[1]['barang_id']);
            self::assertSame(5, $shortages[1]['tersedia']);
            self::assertSame(9, $shortages[1]['diminta']);
        }

        // Tidak ada header, detail, atau pengurangan stok parsial yang tersimpan (AC-M8-02)
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM barang_keluar')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM detail_barang_keluar')->fetchColumn());
        self::assertSame(10, $this->fetchStock($this->barang1Id));
        self::assertSame(4, $this->fetchStock($this->barang2Id));
        self::assertSame(5, $this->fetchStock($this->barang3Id));
    }

    public function testCreateRejectsDuplicateBarangEmptyRecipientAndInactiveItem(): void
    {
        try {
            $this->service->create(
                header: [
                    'tanggal_keluar' => '2026-12-09',
                    'penerima' => '   ',
                ],
                items: [
                    ['barang_id' => $this->barang1Id, 'jumlah' => 6],
                    ['barang_id' => $this->barang1Id, 'jumlah' => 6], // duplikat agar tidak memecah validasi stok
                ],
                userId: $this->userId,
            );
            self::fail('Seharusnya menolak duplikasi item & penerima kosong.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            self::assertArrayHasKey('penerima', $errors);
            self::assertArrayHasKey('items.1.barang_id', $errors);
        }

        try {
            $this->service->create(
                header: [
                    'tanggal_keluar' => '2026-12-09',
                    'penerima' => 'Tim Gudang',
                ],
                items: [
                    ['barang_id' => $this->barangNonaktifId, 'jumlah' => 1],
                ],
                userId: $this->userId,
            );
            self::fail('Seharusnya menolak barang nonaktif.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items.0.barang_id', $exception->errors());
        }

        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM barang_keluar')->fetchColumn());
    }

    public function testLayer2GuardedDecrementFailureTriggersRollbackAndInsufficientStockException(): void
    {
        $barangRepo = $this->createMock(BarangRepository::class);
        $keluarRepo = $this->createMock(BarangKeluarRepository::class);

        $b1 = new Barang(
            id: 2,
            kategoriId: 1,
            lokasiId: 1,
            kodeBarang: 'BRG-02',
            namaBarang: 'Item 2',
            jenisBarang: 'habis_pakai',
            satuan: 'pcs',
            stok: 10,
            stokMinimum: 1,
            kondisi: 'baik',
            isActive: true
        );
        $b2 = new Barang(
            id: 7,
            kategoriId: 1,
            lokasiId: 1,
            kodeBarang: 'BRG-07',
            namaBarang: 'Item 7',
            jenisBarang: 'habis_pakai',
            satuan: 'pcs',
            stok: 5,
            stokMinimum: 1,
            kondisi: 'baik',
            isActive: true
        );

        $barangRepo->expects(self::once())
            ->method('lockByIdsForUpdate')
            ->with([2, 7]) // Urutan deterministik ASC
            ->willReturn([2 => $b1, 7 => $b2]);
        $keluarRepo->method('generateKodeTransaksi')->willReturn('BK-20261209-0001');
        $keluarRepo->method('insertHeader')->willReturn(90);
        $keluarRepo->expects(self::once())->method('insertDetails');

        // Simulasikan item 2 sukses namun item 7 gagal guard stok >= qty
        $barangRepo->expects(self::exactly(2))
            ->method('decrementStockGuarded')
            ->willReturnOnConsecutiveCalls(true, false);

        $svc = new BarangKeluarService(
            new TransactionManager($this->pdo),
            $keluarRepo,
            $barangRepo,
        );

        $this->expectException(InsufficientStockException::class);
        $svc->create(
            ['tanggal_keluar' => '2026-12-09', 'penerima' => 'Divisi IT'],
            [
                ['barang_id' => 7, 'jumlah' => 2],
                ['barang_id' => 2, 'jumlah' => 3],
            ],
            1
        );
    }

    public function testVoidRestoresStockAtomicallyAndRejectsDoubleVoid(): void
    {
        $id = $this->service->create(
            header: ['tanggal_keluar' => '2026-12-09', 'penerima' => 'Divisi Umum'],
            items: [
                ['barang_id' => $this->barang1Id, 'jumlah' => 6],
                ['barang_id' => $this->barang2Id, 'jumlah' => 4],
            ],
            userId: $this->userId,
        );

        self::assertSame(4, $this->fetchStock($this->barang1Id));
        self::assertSame(0, $this->fetchStock($this->barang2Id));

        // Alasan kosong ditolak
        try {
            $this->service->void($id, $this->adminId, '');
            self::fail('Seharusnya mewajibkan alasan batal.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('alasan_batal', $exception->errors());
        }

        // Void oleh Admin mengembalikan stok
        $this->service->void($id, $this->adminId, 'Permintaan dibatalkan oleh pemohon');

        self::assertSame(10, $this->fetchStock($this->barang1Id));
        self::assertSame(4, $this->fetchStock($this->barang2Id));

        $voided = $this->service->findOrFail($id);
        self::assertSame(BarangKeluar::STATUS_DIBATALKAN, $voided->status);
        self::assertSame($this->adminId, $voided->dibatalkanOleh);
        self::assertSame('Permintaan dibatalkan oleh pemohon', $voided->alasanBatal);
        self::assertNotNull($voided->dibatalkanPada);

        // Void ganda ditolak dan tidak menambah stok dua kali
        try {
            $this->service->void($id, $this->adminId, 'Void kedua');
            self::fail('Seharusnya menolak void ganda.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('status', $exception->errors());
        }

        self::assertSame(10, $this->fetchStock($this->barang1Id));
        self::assertSame(4, $this->fetchStock($this->barang2Id));
    }

    public function testFindOrFailThrowsNotFoundWhenMissing(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->findOrFail(9999);
    }

    public function testListSupportsSearchRecipientDateRangeAndStatusFilters(): void
    {
        $id1 = $this->service->create(
            header: ['tanggal_keluar' => '2026-12-02', 'penerima' => 'Divisi HRD'],
            items: [['barang_id' => $this->barang1Id, 'jumlah' => 2]],
            userId: $this->userId,
        );
        $id2 = $this->service->create(
            header: ['tanggal_keluar' => '2026-12-09', 'penerima' => 'Divisi IT'],
            items: [['barang_id' => $this->barang2Id, 'jumlah' => 1]],
            userId: $this->userId,
        );
        $this->service->void($id2, $this->adminId, 'Batal uji filter keluar');

        $bySearch = $this->service->list(['search' => 'HRD']);
        self::assertSame(1, $bySearch['total']);
        self::assertSame($id1, $bySearch['items'][0]->id);

        $byDateAndStatus = $this->service->list([
            'tanggal_dari' => '2026-12-08',
            'tanggal_sampai' => '2026-12-10',
            'status' => BarangKeluar::STATUS_DIBATALKAN,
            'penerima' => 'IT',
        ]);
        self::assertSame(1, $byDateAndStatus['total']);
        self::assertSame($id2, $byDateAndStatus['items'][0]->id);
    }

    private function fetchStock(int $barangId): int
    {
        return (int) $this->pdo->query("SELECT stok FROM barang WHERE id = {$barangId}")->fetchColumn();
    }

    private function createSchemaAndSeed(): void
    {
        $this->pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_role TEXT NOT NULL UNIQUE, nama_role TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, role_id INTEGER NOT NULL, nama_lengkap TEXT NOT NULL, username TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, last_login_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE kategori_barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_kategori TEXT NOT NULL UNIQUE, nama_kategori TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE lokasi (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_lokasi TEXT NOT NULL UNIQUE, nama_lokasi TEXT NOT NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kategori_id INTEGER NOT NULL, lokasi_id INTEGER NOT NULL, kode_barang TEXT NOT NULL UNIQUE, nama_barang TEXT NOT NULL, jenis_barang TEXT NOT NULL, satuan TEXT NOT NULL, stok INTEGER NOT NULL DEFAULT 0 CHECK (stok >= 0), stok_minimum INTEGER NOT NULL DEFAULT 0, kondisi TEXT NOT NULL DEFAULT "baik", harga_satuan NUMERIC NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_keluar TEXT NOT NULL, user_id INTEGER NOT NULL, penerima TEXT NOT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE detail_barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_keluar_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL CHECK (jumlah >= 1), keterangan TEXT NULL, created_at TEXT NOT NULL, UNIQUE (barang_keluar_id, barang_id))');

        $now = '2026-12-09 06:00:00';
        $this->pdo->exec("INSERT INTO roles (id, kode_role, nama_role, created_at, updated_at) VALUES (1, 'admin', 'Admin', '{$now}', '{$now}'), (2, 'staff_gudang', 'Staff Gudang', '{$now}', '{$now}')");
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (1, 'Admin', 'admin', 'admin@local', 'hash', 1, '{$now}', '{$now}')");
        $this->adminId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (2, 'Staff Gudang', 'staff', 'staff@local', 'hash', 1, '{$now}', '{$now}')");
        $this->userId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO kategori_barang (kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES ('KAT-ATK', 'ATK', 1, '{$now}', '{$now}')");
        $katId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('RAK-01', 'Rak Utama', 1, '{$now}', '{$now}')");
        $lokId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 10, 2, 'baik', 1, '{$now}', '{$now}')");
        $this->barang1Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-002', 'Tinta Hitam', 'habis_pakai', 'botol', 4, 1, 'baik', 1, '{$now}', '{$now}')");
        $this->barang2Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-003', 'Proyektor', 'aset', 'unit', 5, 1, 'baik', 1, '{$now}', '{$now}')");
        $this->barang3Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-OLD', 'Barang Nonaktif', 'habis_pakai', 'pcs', 9, 1, 'baik', 0, '{$now}', '{$now}')");
        $this->barangNonaktifId = (int) $this->pdo->lastInsertId();
    }
}
