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
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Repositories\BarangMasukRepository;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;
use Venom\AldoInventoryManagement\Services\BarangMasukService;

/**
 * Pengujian unit BarangMasukService (M7): multi-item atomik, duplikasi, locking ASC, dan void Admin.
 */
final class BarangMasukServiceTest extends TestCase
{
    private PDO $pdo;
    private BarangMasukService $service;
    private int $userId;
    private int $adminId;
    private int $pemasokAktifId;
    private int $pemasokNonaktifId;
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
        $this->service = new BarangMasukService(
            tx: new TransactionManager($this->pdo),
            masukRepo: new BarangMasukRepository($this->pdo, $dialect),
            barangRepo: new BarangRepository($this->pdo, $dialect),
            pemasokRepo: new PemasokRepository($this->pdo, $dialect),
        );
    }

    public function testCreateMultiItemUpdatesAllStocksAtomicallyAndGeneratesCode(): void
    {
        // Kirim item dengan urutan ID terbalik (3, 1, 2) untuk menguji konsistensi penuh
        $transaksiId = $this->service->create(
            header: [
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => $this->pemasokAktifId,
                'no_referensi' => 'SJ-2026-001',
                'catatan' => 'Pengadaan triwulan 4',
            ],
            items: [
                ['barang_id' => $this->barang3Id, 'jumlah' => 2, 'harga_satuan' => '150000', 'keterangan' => 'Batch C'],
                ['barang_id' => $this->barang1Id, 'jumlah' => 10, 'harga_satuan' => '45000.50', 'keterangan' => 'Batch A'],
                ['barang_id' => $this->barang2Id, 'jumlah' => 5, 'harga_satuan' => '', 'keterangan' => null],
            ],
            userId: $this->userId,
        );

        self::assertGreaterThan(0, $transaksiId);

        $saved = $this->service->findOrFail($transaksiId);
        self::assertSame('BM-20261209-0001', $saved->kodeTransaksi);
        self::assertSame(BarangMasuk::STATUS_SELESAI, $saved->status);
        self::assertSame('SJ-2026-001', $saved->noReferensi);
        self::assertCount(3, $saved->details);
        self::assertSame(17, $saved->totalUnit);
        self::assertSame('750005.00', $saved->totalNilai);

        // Verifikasi stok awal (5, 0, 8) + (10, 5, 2) = (15, 5, 10)
        self::assertSame(15, $this->fetchStock($this->barang1Id));
        self::assertSame(5, $this->fetchStock($this->barang2Id));
        self::assertSame(10, $this->fetchStock($this->barang3Id));

        // Transaksi kedua di tanggal sama otomatis menjadi -0002
        $secondId = $this->service->create(
            header: [
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => $this->pemasokAktifId,
            ],
            items: [
                ['barang_id' => $this->barang1Id, 'jumlah' => 1],
            ],
            userId: $this->userId,
        );
        self::assertSame('BM-20261209-0002', $this->service->findOrFail($secondId)->kodeTransaksi);
    }

    public function testCreateRejectsDuplicateItemsInvalidValuesAndInactiveMasterWithoutPartialSave(): void
    {
        try {
            $this->service->create(
                header: [
                    'tanggal_masuk' => '2026-02-30',
                    'pemasok_id' => $this->pemasokAktifId,
                ],
                items: [
                    ['barang_id' => $this->barang1Id, 'jumlah' => 0, 'harga_satuan' => '-10'],
                    ['barang_id' => $this->barang1Id, 'jumlah' => 3, 'harga_satuan' => 'abc'],
                ],
                userId: $this->userId,
            );
            self::fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            self::assertArrayHasKey('tanggal_masuk', $errors);
            self::assertArrayHasKey('items.0.jumlah', $errors);
            self::assertArrayHasKey('items.0.harga_satuan', $errors);
            self::assertArrayHasKey('items.1.barang_id', $errors);
            self::assertArrayHasKey('items.1.harga_satuan', $errors);
        }

        // Pemasok nonaktif ditolak + rollback
        try {
            $this->service->create(
                header: [
                    'tanggal_masuk' => '2026-12-09',
                    'pemasok_id' => $this->pemasokNonaktifId,
                ],
                items: [
                    ['barang_id' => $this->barang1Id, 'jumlah' => 4],
                ],
                userId: $this->userId,
            );
            self::fail('Seharusnya menolak pemasok nonaktif.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('pemasok_id', $exception->errors());
        }

        // Barang nonaktif ditolak + rollback tanpa menyentuh stok barang lain
        try {
            $this->service->create(
                header: [
                    'tanggal_masuk' => '2026-12-09',
                    'pemasok_id' => $this->pemasokAktifId,
                ],
                items: [
                    ['barang_id' => $this->barang1Id, 'jumlah' => 4],
                    ['barang_id' => $this->barangNonaktifId, 'jumlah' => 2],
                ],
                userId: $this->userId,
            );
            self::fail('Seharusnya menolak barang nonaktif.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('items.1.barang_id', $exception->errors());
        }

        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM barang_masuk')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM detail_barang_masuk')->fetchColumn());
        self::assertSame(5, $this->fetchStock($this->barang1Id));
    }

    public function testCreateLocksBarangInAscendingOrderToPreventDeadlock(): void
    {
        $barangRepo = $this->createMock(BarangRepository::class);
        $masukRepo = $this->createMock(BarangMasukRepository::class);
        $pemasokRepo = $this->createMock(PemasokRepository::class);

        $pemasok = new \Venom\AldoInventoryManagement\Models\Pemasok(
            id: 1,
            kodePemasok: 'SUP-01',
            namaPemasok: 'PT Uji',
            isActive: true
        );
        $b1 = new \Venom\AldoInventoryManagement\Models\Barang(
            id: 2,
            kategoriId: 1,
            lokasiId: 1,
            kodeBarang: 'B-02',
            namaBarang: 'Barang 2',
            jenisBarang: 'habis_pakai',
            satuan: 'pcs',
            stok: 5,
            stokMinimum: 1,
            kondisi: 'baik',
            isActive: true
        );
        $b2 = new \Venom\AldoInventoryManagement\Models\Barang(
            id: 9,
            kategoriId: 1,
            lokasiId: 1,
            kodeBarang: 'B-09',
            namaBarang: 'Barang 9',
            jenisBarang: 'habis_pakai',
            satuan: 'pcs',
            stok: 5,
            stokMinimum: 1,
            kondisi: 'baik',
            isActive: true
        );

        $pemasokRepo->method('findById')->with(1)->willReturn($pemasok);
        $barangRepo->expects(self::once())
            ->method('lockByIdsForUpdate')
            ->with([2, 9]) // Wajib terurut ASC meskipun input [9, 2]
            ->willReturn([2 => $b1, 9 => $b2]);
        $masukRepo->method('generateKodeTransaksi')->willReturn('BM-20261209-0001');
        $masukRepo->method('insertHeader')->willReturn(55);
        $masukRepo->expects(self::once())->method('insertDetails');
        $barangRepo->expects(self::exactly(2))->method('incrementStock')->willReturn(true);

        $svc = new BarangMasukService(
            new TransactionManager($this->pdo),
            $masukRepo,
            $barangRepo,
            $pemasokRepo
        );

        $id = $svc->create(
            ['tanggal_masuk' => '2026-12-09', 'pemasok_id' => 1],
            [
                ['barang_id' => 9, 'jumlah' => 2],
                ['barang_id' => 2, 'jumlah' => 3],
            ],
            1
        );

        self::assertSame(55, $id);
    }

    public function testVoidSuccessAndPreventsDoubleVoid(): void
    {
        $id = $this->service->create(
            header: ['tanggal_masuk' => '2026-12-09', 'pemasok_id' => $this->pemasokAktifId],
            items: [
                ['barang_id' => $this->barang1Id, 'jumlah' => 10],
                ['barang_id' => $this->barang2Id, 'jumlah' => 4],
            ],
            userId: $this->userId,
        );

        self::assertSame(15, $this->fetchStock($this->barang1Id));
        self::assertSame(4, $this->fetchStock($this->barang2Id));

        // Alasan kosong ditolak
        try {
            $this->service->void($id, $this->adminId, '   ');
            self::fail('Seharusnya mewajibkan alasan pembatalan.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('alasan_batal', $exception->errors());
        }

        // Void oleh Admin berhasil -> stok kembali seperti semula & status dibatalkan
        $this->service->void($id, $this->adminId, 'Salah input surat jalan pemasok');

        self::assertSame(5, $this->fetchStock($this->barang1Id));
        self::assertSame(0, $this->fetchStock($this->barang2Id));

        $voided = $this->service->findOrFail($id);
        self::assertSame(BarangMasuk::STATUS_DIBATALKAN, $voided->status);
        self::assertSame($this->adminId, $voided->dibatalkanOleh);
        self::assertNotNull($voided->dibatalkanPada);
        self::assertSame('Salah input surat jalan pemasok', $voided->alasanBatal);

        // Void ganda ditolak
        try {
            $this->service->void($id, $this->adminId, 'Ulang void');
            self::fail('Seharusnya menolak void ganda.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('status', $exception->errors());
        }
    }

    public function testVoidFailsAndRollsBackWhenAnyItemHasInsufficientCurrentStock(): void
    {
        $id = $this->service->create(
            header: ['tanggal_masuk' => '2026-12-09', 'pemasok_id' => $this->pemasokAktifId],
            items: [
                ['barang_id' => $this->barang1Id, 'jumlah' => 10], // stok jadi 15
                ['barang_id' => $this->barang2Id, 'jumlah' => 6],  // stok jadi 6
            ],
            userId: $this->userId,
        );

        // Simulasikan sebagian barang2 sudah keluar (tersisa 2, kurang dari 6)
        $this->pdo->exec("UPDATE barang SET stok = 2 WHERE id = {$this->barang2Id}");

        try {
            $this->service->void($id, $this->adminId, 'Ingin membatalkan transaksi');
            self::fail('Seharusnya menolak void karena stok barang2 tidak cukup.');
        } catch (InsufficientStockException $exception) {
            $shortages = $exception->shortages();
            self::assertCount(1, $shortages);
            self::assertSame($this->barang2Id, $shortages[0]['barang_id']);
            self::assertSame(2, $shortages[0]['tersedia']);
            self::assertSame(6, $shortages[0]['diminta']);
        }

        // Pastikan ROLLBACK penuh: barang1 tetap 15, barang2 tetap 2, header tetap 'selesai'
        self::assertSame(15, $this->fetchStock($this->barang1Id));
        self::assertSame(2, $this->fetchStock($this->barang2Id));
        $header = $this->service->findOrFail($id);
        self::assertSame(BarangMasuk::STATUS_SELESAI, $header->status);
        self::assertNull($header->dibatalkanOleh);
    }

    public function testFindOrFailThrowsNotFoundWhenMissing(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->findOrFail(9999);
    }

    public function testListSupportsSearchDateRangeAndStatusFilters(): void
    {
        $id1 = $this->service->create(
            header: [
                'tanggal_masuk' => '2026-12-01',
                'pemasok_id' => $this->pemasokAktifId,
                'no_referensi' => 'SJ-DES-01',
            ],
            items: [['barang_id' => $this->barang1Id, 'jumlah' => 2, 'harga_satuan' => '10000']],
            userId: $this->userId,
        );
        $id2 = $this->service->create(
            header: [
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => $this->pemasokAktifId,
                'no_referensi' => 'SJ-DES-02',
            ],
            items: [['barang_id' => $this->barang2Id, 'jumlah' => 3]],
            userId: $this->userId,
        );
        $this->service->void($id2, $this->adminId, 'Batal uji filter');

        $all = $this->service->list([], 1, 10, 'tanggal_masuk', 'DESC');
        self::assertSame(2, $all['total']);
        self::assertCount(2, $all['items']);

        $bySearch = $this->service->list(['search' => 'SJ-DES-01']);
        self::assertSame(1, $bySearch['total']);
        self::assertSame($id1, $bySearch['items'][0]->id);
        self::assertSame('20000.00', $bySearch['items'][0]->totalNilai);

        $byDateAndStatus = $this->service->list([
            'tanggal_dari' => '2026-12-05',
            'tanggal_sampai' => '2026-12-10',
            'status' => BarangMasuk::STATUS_DIBATALKAN,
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
        $this->pdo->exec('CREATE TABLE pemasok (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_pemasok TEXT NOT NULL UNIQUE, nama_pemasok TEXT NOT NULL, kontak_pic TEXT NULL, telepon TEXT NULL, email TEXT NULL, alamat TEXT NULL, catatan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kategori_id INTEGER NOT NULL, lokasi_id INTEGER NOT NULL, kode_barang TEXT NOT NULL UNIQUE, nama_barang TEXT NOT NULL, jenis_barang TEXT NOT NULL, satuan TEXT NOT NULL, stok INTEGER NOT NULL DEFAULT 0 CHECK (stok >= 0), stok_minimum INTEGER NOT NULL DEFAULT 0, kondisi TEXT NOT NULL DEFAULT "baik", harga_satuan NUMERIC NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_masuk TEXT NOT NULL, pemasok_id INTEGER NOT NULL, user_id INTEGER NOT NULL, no_referensi TEXT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE detail_barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_masuk_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL CHECK (jumlah >= 1), harga_satuan NUMERIC NULL, keterangan TEXT NULL, created_at TEXT NOT NULL, UNIQUE (barang_masuk_id, barang_id))');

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

        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-01', 'PT Sumber Makmur', 1, '{$now}', '{$now}')");
        $this->pemasokAktifId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-02', 'CV Arsip Lama', 0, '{$now}', '{$now}')");
        $this->pemasokNonaktifId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 5, 2, 'baik', 1, '{$now}', '{$now}')");
        $this->barang1Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-002', 'Tinta Hitam', 'habis_pakai', 'botol', 0, 2, 'baik', 1, '{$now}', '{$now}')");
        $this->barang2Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-003', 'Proyektor', 'aset', 'unit', 8, 1, 'baik', 1, '{$now}', '{$now}')");
        $this->barang3Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-OLD', 'Barang Nonaktif', 'habis_pakai', 'pcs', 4, 1, 'baik', 0, '{$now}', '{$now}')");
        $this->barangNonaktifId = (int) $this->pdo->lastInsertId();
    }
}
