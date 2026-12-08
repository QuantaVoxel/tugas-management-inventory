<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Repositories;

use PDO;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;

/**
 * Pengujian Repository M3-M6: paginasi, pencarian, filter multi-kriteria, riwayat mutasi UNION ALL, dan atomic stock guards.
 */
final class MasterDataRepositoryTest extends TestCase
{
    private PDO $pdo;
    private KategoriBarangRepository $kategoriRepo;
    private LokasiRepository $lokasiRepo;
    private PemasokRepository $pemasokRepo;
    private BarangRepository $barangRepo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        $this->createSchema();

        $dialect = new MysqlDialect();
        $this->kategoriRepo = new KategoriBarangRepository($this->pdo, $dialect);
        $this->lokasiRepo = new LokasiRepository($this->pdo, $dialect);
        $this->pemasokRepo = new PemasokRepository($this->pdo, $dialect);
        $this->barangRepo = new BarangRepository($this->pdo, $dialect);
    }

    public function testMasterRepositoriesCrudSearchAndReferenceCounting(): void
    {
        $katId = $this->kategoriRepo->create([
            'kode_kategori' => 'kat-atk',
            'nama_kategori' => 'Alat Tulis Kantor',
            'deskripsi' => 'Kebutuhan kertas dan pena',
            'is_active' => true,
        ]);
        $lokId = $this->lokasiRepo->create([
            'kode_lokasi' => 'gdg-r01',
            'nama_lokasi' => 'Rak A01',
            'keterangan' => 'Gudang Utama',
            'is_active' => true,
        ]);
        $supId = $this->pemasokRepo->create([
            'kode_pemasok' => 'sup-001',
            'nama_pemasok' => 'PT Nusantara Jaya',
            'kontak_pic' => 'Rina',
            'telepon' => '021-5550111',
            'email' => 'SALES@NUSANTARA.EXAMPLE',
            'alamat' => 'Jakarta Pusat',
            'catatan' => null,
            'is_active' => true,
        ]);

        self::assertSame('KAT-ATK', $this->kategoriRepo->findById($katId)?->kodeKategori);
        self::assertSame('GDG-R01', $this->lokasiRepo->findById($lokId)?->kodeLokasi);
        self::assertSame('sales@nusantara.example', $this->pemasokRepo->findById($supId)?->email);

        $katSearch = $this->kategoriRepo->paginate(['search' => 'tulis'], 1, 10);
        self::assertSame(1, $katSearch['total']);

        $lokSearch = $this->lokasiRepo->paginate(['search' => 'gudang'], 1, 10);
        self::assertSame(1, $lokSearch['total']);

        $supSearch = $this->pemasokRepo->paginate(['search' => 'rina'], 1, 10);
        self::assertSame(1, $supSearch['total']);
    }

    public function testBarangFiltersStockSummaryAtomicStockOpsAndMutationHistory(): void
    {
        $katAtk = $this->kategoriRepo->create([
            'kode_kategori' => 'KAT-ATK',
            'nama_kategori' => 'ATK',
            'deskripsi' => null,
            'is_active' => true,
        ]);
        $katEl = $this->kategoriRepo->create([
            'kode_kategori' => 'KAT-ELK',
            'nama_kategori' => 'Elektronik',
            'deskripsi' => null,
            'is_active' => true,
        ]);
        $lok1 = $this->lokasiRepo->create([
            'kode_lokasi' => 'GDG-01',
            'nama_lokasi' => 'Gudang 1',
            'keterangan' => null,
            'is_active' => true,
        ]);
        $lok2 = $this->lokasiRepo->create([
            'kode_lokasi' => 'R-IT-01',
            'nama_lokasi' => 'Ruang IT',
            'keterangan' => null,
            'is_active' => true,
        ]);
        $supId = $this->pemasokRepo->create([
            'kode_pemasok' => 'SUP-01',
            'nama_pemasok' => 'PT Pemasok',
            'kontak_pic' => null,
            'telepon' => null,
            'email' => null,
            'alamat' => null,
            'catatan' => null,
            'is_active' => true,
        ]);

        // 1. Tersedia (stok 20 > min 5)
        $b1 = $this->barangRepo->create([
            'kategori_id' => $katAtk,
            'lokasi_id' => $lok1,
            'kode_barang' => 'BRG-001',
            'nama_barang' => 'Kertas HVS A4',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'rim',
            'stok' => 20,
            'stok_minimum' => 5,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '55000.00',
            'keterangan' => null,
            'is_active' => true,
        ]);
        // 2. Menipis (0 < stok 3 <= min 5)
        $b2 = $this->barangRepo->create([
            'kategori_id' => $katEl,
            'lokasi_id' => $lok2,
            'kode_barang' => 'BRG-002',
            'nama_barang' => 'Scanner Gudang',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'unit',
            'stok' => 3,
            'stok_minimum' => 5,
            'kondisi' => Barang::KONDISI_DALAM_PERBAIKAN,
            'harga_satuan' => '1500000.00',
            'keterangan' => null,
            'is_active' => true,
        ]);
        // 3. Habis (stok 0)
        $b3 = $this->barangRepo->create([
            'kategori_id' => $katAtk,
            'lokasi_id' => $lok1,
            'kode_barang' => 'BRG-003',
            'nama_barang' => 'Tinta Hitam',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'botol',
            'stok' => 0,
            'stok_minimum' => 4,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '120000.00',
            'keterangan' => null,
            'is_active' => true,
        ]);

        $summary = $this->barangRepo->countByStockStatus();
        self::assertSame(['semua' => 3, 'tersedia' => 1, 'menipis' => 1, 'habis' => 1, 'kritis' => 2], $summary);

        self::assertSame(2, $this->barangRepo->paginate(['status_stok' => 'kritis'])['total']);
        self::assertSame(1, $this->barangRepo->paginate(['status_stok' => 'habis'])['total']);
        self::assertSame(1, $this->barangRepo->paginate(['status_stok' => 'menipis'])['total']);
        self::assertSame(1, $this->barangRepo->paginate(['status_stok' => 'tersedia'])['total']);
        self::assertSame(1, $this->barangRepo->paginate(['jenis_barang' => 'aset', 'kondisi' => 'dalam_perbaikan'])['total']);
        self::assertSame(1, $this->barangRepo->paginate(['search' => 'scanner'])['total']);

        // Lock deterministik terurut ID ASC
        $locked = $this->barangRepo->lockByIdsForUpdate([$b3, $b1, $b1]);
        self::assertSame([$b1, $b3], array_keys($locked));

        // Increment & Decrement Guarded
        self::assertTrue($this->barangRepo->incrementStock($b2, 4));
        self::assertSame(7, $this->barangRepo->findById($b2)?->stok);

        self::assertFalse($this->barangRepo->decrementStockGuarded($b2, 10));
        self::assertSame(7, $this->barangRepo->findById($b2)?->stok);

        self::assertTrue($this->barangRepo->decrementStockGuarded($b2, 5));
        self::assertSame(2, $this->barangRepo->findById($b2)?->stok);

        // Update operasional hanya ubah lokasi, kondisi, keterangan
        self::assertTrue($this->barangRepo->updateOperationalInfo($b2, [
            'lokasi_id' => $lok1,
            'kondisi' => Barang::KONDISI_BAIK,
            'keterangan' => 'Selesai dikalibrasi',
        ]));
        $afterOp = $this->barangRepo->findById($b2);
        self::assertNotNull($afterOp);
        self::assertSame($lok1, $afterOp->lokasiId);
        self::assertSame(Barang::KONDISI_BAIK, $afterOp->kondisi);
        self::assertSame(2, $afterOp->stok);

        // Simulasi riwayat transaksi masuk & keluar pada $b1
        $now = '2026-12-09 06:00:00';
        $this->pdo->exec("INSERT INTO users (id, nama_lengkap) VALUES (1, 'Budi Staff')");
        $this->pdo->exec("INSERT INTO barang_masuk (kode_transaksi, tanggal_masuk, pemasok_id, user_id, status, created_at, updated_at) VALUES ('BM-20261209-0001', '2026-12-08', {$supId}, 1, 'selesai', '{$now}', '{$now}')");
        $bmId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, keterangan, created_at) VALUES ({$bmId}, {$b1}, 10, 55000.00, 'Pengadaan awal', '{$now}')");

        $this->pdo->exec("INSERT INTO barang_keluar (kode_transaksi, tanggal_keluar, user_id, penerima, status, created_at, updated_at) VALUES ('BK-20261209-0001', '2026-12-09', 1, 'Divisi Operasional', 'selesai', '{$now}', '{$now}')");
        $bkId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO detail_barang_keluar (barang_keluar_id, barang_id, jumlah, keterangan, created_at) VALUES ({$bkId}, {$b1}, 3, 'Pemakaian rutin', '{$now}')");

        self::assertSame(2, $this->barangRepo->countTransactionReferences($b1));
        self::assertSame(1, $this->pemasokRepo->countReferencedBarangMasuk($supId));

        $history = $this->barangRepo->getMutationHistory($b1, 1, 10);
        self::assertSame(2, $history['total']);
        self::assertSame('keluar', $history['items'][0]['jenis_mutasi']);
        self::assertSame('BK-20261209-0001', $history['items'][0]['kode_transaksi']);
        self::assertSame('masuk', $history['items'][1]['jenis_mutasi']);
        self::assertSame('BM-20261209-0001', $history['items'][1]['kode_transaksi']);
    }

    private function createSchema(): void
    {
        $this->pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama_lengkap TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE kategori_barang (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_kategori TEXT NOT NULL UNIQUE,
                nama_kategori TEXT NOT NULL UNIQUE,
                deskripsi TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE lokasi (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_lokasi TEXT NOT NULL UNIQUE,
                nama_lokasi TEXT NOT NULL,
                keterangan TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE pemasok (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_pemasok TEXT NOT NULL UNIQUE,
                nama_pemasok TEXT NOT NULL,
                kontak_pic TEXT NULL,
                telepon TEXT NULL,
                email TEXT NULL,
                alamat TEXT NULL,
                catatan TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE barang (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kategori_id INTEGER NOT NULL,
                lokasi_id INTEGER NOT NULL,
                kode_barang TEXT NOT NULL UNIQUE,
                nama_barang TEXT NOT NULL,
                jenis_barang TEXT NOT NULL,
                satuan TEXT NOT NULL,
                stok INTEGER NOT NULL DEFAULT 0,
                stok_minimum INTEGER NOT NULL DEFAULT 0,
                kondisi TEXT NOT NULL DEFAULT "baik",
                harga_satuan NUMERIC NULL,
                keterangan TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE barang_masuk (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_transaksi TEXT NOT NULL UNIQUE,
                tanggal_masuk TEXT NOT NULL,
                pemasok_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                no_referensi TEXT NULL,
                status TEXT NOT NULL DEFAULT "selesai",
                catatan TEXT NULL,
                dibatalkan_oleh INTEGER NULL,
                dibatalkan_pada TEXT NULL,
                alasan_batal TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE detail_barang_masuk (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                barang_masuk_id INTEGER NOT NULL,
                barang_id INTEGER NOT NULL,
                jumlah INTEGER NOT NULL,
                harga_satuan NUMERIC NULL,
                keterangan TEXT NULL,
                created_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE barang_keluar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_transaksi TEXT NOT NULL UNIQUE,
                tanggal_keluar TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                penerima TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT "selesai",
                catatan TEXT NULL,
                dibatalkan_oleh INTEGER NULL,
                dibatalkan_pada TEXT NULL,
                alasan_batal TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE detail_barang_keluar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                barang_keluar_id INTEGER NOT NULL,
                barang_id INTEGER NOT NULL,
                jumlah INTEGER NOT NULL,
                keterangan TEXT NULL,
                created_at TEXT NOT NULL
            )'
        );
    }
}
