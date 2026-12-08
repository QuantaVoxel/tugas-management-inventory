<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Database\Seeds;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;

/**
 * Seeder idempoten data master contoh: kategori_barang, lokasi, pemasok, dan barang (habis_pakai & aset).
 */
final class MasterDataSeeder
{
    /** @var list<array{kode_kategori: string, nama_kategori: string, deskripsi: string}> */
    private const KATEGORI = [
        [
            'kode_kategori' => 'KAT-ATK',
            'nama_kategori' => 'Alat Tulis Kantor',
            'deskripsi' => 'Kertas, pulpen, map, tinta printer, dan perlengkapan habis pakai kantor.',
        ],
        [
            'kode_kategori' => 'KAT-ELK',
            'nama_kategori' => 'Perangkat Elektronik & IT',
            'deskripsi' => 'Laptop, monitor, proyektor, router, dan perangkat pendukung TI.',
        ],
        [
            'kode_kategori' => 'KAT-FRN',
            'nama_kategori' => 'Furnitur Kantor',
            'deskripsi' => 'Meja kerja, kursi ergonomis, lemari arsip, dan rak penyimpanan.',
        ],
        [
            'kode_kategori' => 'KAT-GDG',
            'nama_kategori' => 'Perlengkapan Gudang',
            'deskripsi' => 'Troli barang, palet, lakban kemasan, dan alat bantu operasional gudang.',
        ],
    ];

    /** @var list<array{kode_lokasi: string, nama_lokasi: string, keterangan: string}> */
    private const LOKASI = [
        [
            'kode_lokasi' => 'GDG-A-R01',
            'nama_lokasi' => 'Gudang Utama - Rak A01',
            'keterangan' => 'Area penyimpanan barang habis pakai dan stok ATK reguler.',
        ],
        [
            'kode_lokasi' => 'GDG-A-R02',
            'nama_lokasi' => 'Gudang Utama - Rak A02',
            'keterangan' => 'Area penyimpanan perlengkapan kemasan dan alat operasional gudang.',
        ],
        [
            'kode_lokasi' => 'R-IT-01',
            'nama_lokasi' => 'Ruang Penyimpanan IT',
            'keterangan' => 'Ruangan terkunci khusus perangkat elektronik dan cadangan aset TI.',
        ],
        [
            'kode_lokasi' => 'KTR-LT2',
            'nama_lokasi' => 'Area Operasional Lantai 2',
            'keterangan' => 'Penempatan aset furnitur dan perangkat kerja ruang operasional lantai 2.',
        ],
    ];

    /** @var list<array{kode_pemasok: string, nama_pemasok: string, kontak_pic: string, telepon: string, email: string, alamat: string, catatan: ?string}> */
    private const PEMASOK = [
        [
            'kode_pemasok' => 'SUP-001',
            'nama_pemasok' => 'PT Nusantara Jaya Office',
            'kontak_pic' => 'Rina Kartika',
            'telepon' => '021-5550111',
            'email' => 'sales@nusantarajaya.example',
            'alamat' => 'Jl. Merdeka No. 45, Jakarta Pusat',
            'catatan' => 'Pemasok utama perlengkapan ATK dan kertas operasional.',
        ],
        [
            'kode_pemasok' => 'SUP-002',
            'nama_pemasok' => 'CV Teknologi Mandiri',
            'kontak_pic' => 'Andi Wijaya',
            'telepon' => '021-5550222',
            'email' => 'pengadaan@tekmandiri.example',
            'alamat' => 'Kawasan Niaga Blok C-12, Jakarta Selatan',
            'catatan' => 'Pemasok perangkat IT, laptop, dan scanner gudang.',
        ],
        [
            'kode_pemasok' => 'SUP-003',
            'nama_pemasok' => 'PT Sentosa Logistik Perkasa',
            'kontak_pic' => 'Dedi Kurniawan',
            'telepon' => '021-5550333',
            'email' => 'cs@sentosalogistik.example',
            'alamat' => 'Jl. Industri Raya Kav. 8, Bekasi',
            'catatan' => 'Pemasok perlengkapan kemasan, palet, dan furnitur.',
        ],
    ];

    /**
     * Contoh item barang meliputi jenis habis_pakai & aset serta kondisi stok aman, menipis, dan habis.
     *
     * @var list<array{
     *     kode_barang: string,
     *     nama_barang: string,
     *     kode_kategori: string,
     *     kode_lokasi: string,
     *     jenis_barang: string,
     *     satuan: string,
     *     stok: int,
     *     stok_minimum: int,
     *     kondisi: string,
     *     harga_satuan: string,
     *     keterangan: string
     * }>
     */
    private const BARANG = [
        [
            'kode_barang' => 'BRG-ATK-001',
            'nama_barang' => 'Kertas HVS A4 80gsm',
            'kode_kategori' => 'KAT-ATK',
            'kode_lokasi' => 'GDG-A-R01',
            'jenis_barang' => 'habis_pakai',
            'satuan' => 'rim',
            'stok' => 45,
            'stok_minimum' => 10,
            'kondisi' => 'baik',
            'harga_satuan' => '58000.00',
            'keterangan' => 'Stok aman untuk kebutuhan cetak operasional bulanan.',
        ],
        [
            'kode_barang' => 'BRG-ATK-002',
            'nama_barang' => 'Tinta Printer Hitam Original',
            'kode_kategori' => 'KAT-ATK',
            'kode_lokasi' => 'GDG-A-R01',
            'jenis_barang' => 'habis_pakai',
            'satuan' => 'botol',
            'stok' => 4,
            'stok_minimum' => 5,
            'kondisi' => 'baik',
            'harga_satuan' => '125000.00',
            'keterangan' => 'Kondisi stok menipis, perlu pengadaan ulang.',
        ],
        [
            'kode_barang' => 'BRG-GDG-001',
            'nama_barang' => 'Lakban Bening 48mm',
            'kode_kategori' => 'KAT-GDG',
            'kode_lokasi' => 'GDG-A-R02',
            'jenis_barang' => 'habis_pakai',
            'satuan' => 'roll',
            'stok' => 0,
            'stok_minimum' => 12,
            'kondisi' => 'baik',
            'harga_satuan' => '14500.00',
            'keterangan' => 'Stok habis setelah pengepakan pengiriman terakhir.',
        ],
        [
            'kode_barang' => 'BRG-ELK-001',
            'nama_barang' => 'Laptop Operasional 14 Inci',
            'kode_kategori' => 'KAT-ELK',
            'kode_lokasi' => 'R-IT-01',
            'jenis_barang' => 'aset',
            'satuan' => 'unit',
            'stok' => 8,
            'stok_minimum' => 2,
            'kondisi' => 'baik',
            'harga_satuan' => '11500000.00',
            'keterangan' => 'Unit cadangan siap pakai untuk staf operasional baru.',
        ],
        [
            'kode_barang' => 'BRG-ELK-002',
            'nama_barang' => 'Scanner Barcode Gudang',
            'kode_kategori' => 'KAT-ELK',
            'kode_lokasi' => 'R-IT-01',
            'jenis_barang' => 'aset',
            'satuan' => 'unit',
            'stok' => 1,
            'stok_minimum' => 2,
            'kondisi' => 'dalam_perbaikan',
            'harga_satuan' => '1850000.00',
            'keterangan' => 'Stok menipis; 1 unit sedang dalam kalibrasi sensor.',
        ],
        [
            'kode_barang' => 'BRG-FRN-001',
            'nama_barang' => 'Kursi Kerja Ergonomis',
            'kode_kategori' => 'KAT-FRN',
            'kode_lokasi' => 'KTR-LT2',
            'jenis_barang' => 'aset',
            'satuan' => 'unit',
            'stok' => 12,
            'stok_minimum' => 3,
            'kondisi' => 'rusak_ringan',
            'harga_satuan' => '1450000.00',
            'keterangan' => 'Sebagian sandaran lengan perlu pengencangan baut.',
        ],
    ];

    public function __construct(
        private readonly DatabaseConnection $connection,
    ) {
    }

    /**
     * @return array{
     *     kategori_barang: array{inserted: int, skipped: int},
     *     lokasi: array{inserted: int, skipped: int},
     *     pemasok: array{inserted: int, skipped: int},
     *     barang: array{inserted: int, skipped: int}
     * }
     */
    public function run(): array
    {
        $tx = new TransactionManager($this->connection);
        $now = (new DateTimeImmutable('now', new DateTimeZone($this->connection->timezone())))
            ->format('Y-m-d H:i:s');

        return $tx->run(function (PDO $pdo) use ($now): array {
            $kategoriStats = $this->seedKategori($pdo, $now);
            $lokasiStats = $this->seedLokasi($pdo, $now);
            $pemasokStats = $this->seedPemasok($pdo, $now);
            $barangStats = $this->seedBarang($pdo, $now);

            return [
                'kategori_barang' => $kategoriStats,
                'lokasi' => $lokasiStats,
                'pemasok' => $pemasokStats,
                'barang' => $barangStats,
            ];
        });
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    private function seedKategori(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare(
            'SELECT id FROM kategori_barang WHERE kode_kategori = :kode_kategori LIMIT 1'
        );
        $insertStmt = $pdo->prepare(
            'INSERT INTO kategori_barang (kode_kategori, nama_kategori, deskripsi, is_active, created_at, updated_at)
             VALUES (:kode_kategori, :nama_kategori, :deskripsi, :is_active, :created_at, :updated_at)'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::KATEGORI as $item) {
            $kode = strtoupper($item['kode_kategori']);
            $checkStmt->execute([':kode_kategori' => $kode]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $insertStmt->bindValue(':kode_kategori', $kode, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_kategori', $item['nama_kategori'], PDO::PARAM_STR);
            $insertStmt->bindValue(':deskripsi', $item['deskripsi'], PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', true);
            $insertStmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $insertStmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
            $insertStmt->execute();
            $inserted++;
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    private function seedLokasi(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM lokasi WHERE kode_lokasi = :kode_lokasi LIMIT 1');
        $insertStmt = $pdo->prepare(
            'INSERT INTO lokasi (kode_lokasi, nama_lokasi, keterangan, is_active, created_at, updated_at)
             VALUES (:kode_lokasi, :nama_lokasi, :keterangan, :is_active, :created_at, :updated_at)'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::LOKASI as $item) {
            $kode = strtoupper($item['kode_lokasi']);
            $checkStmt->execute([':kode_lokasi' => $kode]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $insertStmt->bindValue(':kode_lokasi', $kode, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_lokasi', $item['nama_lokasi'], PDO::PARAM_STR);
            $insertStmt->bindValue(':keterangan', $item['keterangan'], PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', true);
            $insertStmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $insertStmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
            $insertStmt->execute();
            $inserted++;
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    private function seedPemasok(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM pemasok WHERE kode_pemasok = :kode_pemasok LIMIT 1');
        $insertStmt = $pdo->prepare(
            'INSERT INTO pemasok (
                kode_pemasok, nama_pemasok, kontak_pic, telepon, email, alamat, catatan, is_active, created_at, updated_at
             ) VALUES (
                :kode_pemasok, :nama_pemasok, :kontak_pic, :telepon, :email, :alamat, :catatan, :is_active, :created_at, :updated_at
             )'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::PEMASOK as $item) {
            $kode = strtoupper($item['kode_pemasok']);
            $checkStmt->execute([':kode_pemasok' => $kode]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $insertStmt->bindValue(':kode_pemasok', $kode, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_pemasok', $item['nama_pemasok'], PDO::PARAM_STR);
            $insertStmt->bindValue(':kontak_pic', $item['kontak_pic'], PDO::PARAM_STR);
            $insertStmt->bindValue(':telepon', $item['telepon'], PDO::PARAM_STR);
            $insertStmt->bindValue(':email', strtolower($item['email']), PDO::PARAM_STR);
            $insertStmt->bindValue(':alamat', $item['alamat'], PDO::PARAM_STR);
            $insertStmt->bindValue(
                ':catatan',
                $item['catatan'],
                $item['catatan'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );
            $dialect->bindBool($insertStmt, ':is_active', true);
            $insertStmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $insertStmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
            $insertStmt->execute();
            $inserted++;
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    private function seedBarang(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM barang WHERE kode_barang = :kode_barang LIMIT 1');
        $kategoriLookup = $pdo->prepare('SELECT id FROM kategori_barang WHERE kode_kategori = :kode LIMIT 1');
        $lokasiLookup = $pdo->prepare('SELECT id FROM lokasi WHERE kode_lokasi = :kode LIMIT 1');
        $insertStmt = $pdo->prepare(
            'INSERT INTO barang (
                kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang,
                satuan, stok, stok_minimum, kondisi, harga_satuan, keterangan,
                is_active, created_at, updated_at
             ) VALUES (
                :kategori_id, :lokasi_id, :kode_barang, :nama_barang, :jenis_barang,
                :satuan, :stok, :stok_minimum, :kondisi, :harga_satuan, :keterangan,
                :is_active, :created_at, :updated_at
             )'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::BARANG as $item) {
            $kodeBarang = strtoupper($item['kode_barang']);
            $checkStmt->execute([':kode_barang' => $kodeBarang]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $kategoriLookup->execute([':kode' => strtoupper($item['kode_kategori'])]);
            $kategoriId = $kategoriLookup->fetchColumn();
            if ($kategoriId === false) {
                throw new RuntimeException(
                    sprintf("Kategori '%s' tidak ditemukan saat seed barang.", $item['kode_kategori'])
                );
            }

            $lokasiLookup->execute([':kode' => strtoupper($item['kode_lokasi'])]);
            $lokasiId = $lokasiLookup->fetchColumn();
            if ($lokasiId === false) {
                throw new RuntimeException(
                    sprintf("Lokasi '%s' tidak ditemukan saat seed barang.", $item['kode_lokasi'])
                );
            }

            $insertStmt->bindValue(':kategori_id', (int) $kategoriId, PDO::PARAM_INT);
            $insertStmt->bindValue(':lokasi_id', (int) $lokasiId, PDO::PARAM_INT);
            $insertStmt->bindValue(':kode_barang', $kodeBarang, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_barang', $item['nama_barang'], PDO::PARAM_STR);
            $insertStmt->bindValue(':jenis_barang', $item['jenis_barang'], PDO::PARAM_STR);
            $insertStmt->bindValue(':satuan', $item['satuan'], PDO::PARAM_STR);
            $insertStmt->bindValue(':stok', $item['stok'], PDO::PARAM_INT);
            $insertStmt->bindValue(':stok_minimum', $item['stok_minimum'], PDO::PARAM_INT);
            $insertStmt->bindValue(':kondisi', $item['kondisi'], PDO::PARAM_STR);
            $insertStmt->bindValue(':harga_satuan', $item['harga_satuan'], PDO::PARAM_STR);
            $insertStmt->bindValue(':keterangan', $item['keterangan'], PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', true);
            $insertStmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $insertStmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
            $insertStmt->execute();
            $inserted++;
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }
}
