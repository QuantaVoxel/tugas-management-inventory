<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Database\Seeds;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\EnvReader;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Core\Database\DatabaseDialectInterface;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;

/**
 * Seeder demo idempoten untuk melengkapi seluruh 10 tabel inti:
 * pengguna tambahan (termasuk nonaktif), master data kaya (kategori, lokasi, pemasok, barang/aset),
 * transaksi barang_masuk & barang_keluar multi-item lintas periode (termasuk status dibatalkan/void),
 * serta sinkronisasi stok barang.stok secara atomik & konsisten secara matematis.
 */
final class DemoDataSeeder
{
    private const MIN_PASSWORD_LENGTH = 8;

    /**
     * @var list<array{
     *     role_kode: string,
     *     username: string,
     *     email: string,
     *     nama_lengkap: string,
     *     is_active: bool
     * }>
     */
    private const DEMO_USERS = [
        [
            'role_kode' => 'staff_gudang',
            'username' => 'staff_gudang2',
            'email' => 'agus.pratama@inventaris.local',
            'nama_lengkap' => 'Agus Pratama',
            'is_active' => true,
        ],
        [
            'role_kode' => 'staff_gudang',
            'username' => 'staff_gudang3',
            'email' => 'dewi.lestari@inventaris.local',
            'nama_lengkap' => 'Dewi Lestari',
            'is_active' => true,
        ],
        [
            'role_kode' => 'staff_gudang',
            'username' => 'staff_nonaktif',
            'email' => 'rino.permana@inventaris.local',
            'nama_lengkap' => 'Rino Permana',
            'is_active' => false,
        ],
    ];

    /**
     * @var list<array{
     *     kode_kategori: string,
     *     nama_kategori: string,
     *     deskripsi: string,
     *     is_active: bool
     * }>
     */
    private const DEMO_KATEGORI = [
        [
            'kode_kategori' => 'KAT-KBR',
            'nama_kategori' => 'Kebersihan & Pantry',
            'deskripsi' => 'Tisu, sabun, cairan disinfektan, dan perlengkapan kebersihan area kerja.',
            'is_active' => true,
        ],
        [
            'kode_kategori' => 'KAT-KMN',
            'nama_kategori' => 'Keamanan & K3',
            'deskripsi' => 'APAR, kotak P3K, helm keselamatan, dan perlengkapan tanggap darurat gudang.',
            'is_active' => true,
        ],
        [
            'kode_kategori' => 'KAT-ARC',
            'nama_kategori' => 'Perlengkapan Arsip Lama',
            'deskripsi' => 'Kategori arsip nonaktif untuk pengelompokan media penyimpanan lama.',
            'is_active' => false,
        ],
    ];

    /**
     * @var list<array{
     *     kode_lokasi: string,
     *     nama_lokasi: string,
     *     keterangan: string,
     *     is_active: bool
     * }>
     */
    private const DEMO_LOKASI = [
        [
            'kode_lokasi' => 'GDG-B-R01',
            'nama_lokasi' => 'Gudang Sekunder - Rak B01',
            'keterangan' => 'Penyimpanan stok kebersihan, pantry, dan perlengkapan K3.',
            'is_active' => true,
        ],
        [
            'kode_lokasi' => 'KTR-LT1',
            'nama_lokasi' => 'Area Lobby & Resepsionis Lantai 1',
            'keterangan' => 'Penempatan aset ruang tamu, lemari arsip resepsionis, dan layanan depan.',
            'is_active' => true,
        ],
        [
            'kode_lokasi' => 'GDG-LAMA',
            'nama_lokasi' => 'Gudang Transit Lama (Arsip)',
            'keterangan' => 'Lokasi gudang transit lama yang sudah dinonaktifkan.',
            'is_active' => false,
        ],
    ];

    /**
     * @var list<array{
     *     kode_pemasok: string,
     *     nama_pemasok: string,
     *     kontak_pic: string,
     *     telepon: string,
     *     email: string,
     *     alamat: string,
     *     catatan: ?string,
     *     is_active: bool
     * }>
     */
    private const DEMO_PEMASOK = [
        [
            'kode_pemasok' => 'SUP-004',
            'nama_pemasok' => 'PT Mitra K3 Indonesia',
            'kontak_pic' => 'Hendra Gunawan',
            'telepon' => '021-5550444',
            'email' => 'order@mitrak3.example',
            'alamat' => 'Jl. Raya Cikarang Km. 28, Kab. Bekasi',
            'catatan' => 'Pemasok perangkat keselamatan kerja dan APAR bersertifikat.',
            'is_active' => true,
        ],
        [
            'kode_pemasok' => 'SUP-005',
            'nama_pemasok' => 'CV Prima Stationery & Pantry',
            'kontak_pic' => 'Maya Kusuma',
            'telepon' => '021-5550555',
            'email' => 'halo@primapantry.example',
            'alamat' => 'Jl. Kebon Sirih No. 19, Jakarta Pusat',
            'catatan' => 'Pemasok kebutuhan kebersihan, disinfektan, dan tisu operasional.',
            'is_active' => true,
        ],
        [
            'kode_pemasok' => 'SUP-006',
            'nama_pemasok' => 'UD Sumber Arsip Mandiri',
            'kontak_pic' => 'Bambang Hermawan',
            'telepon' => '021-5550666',
            'email' => 'arsip@sumbermandiri.example',
            'alamat' => 'Jl. Mangga Dua Selatan No. 3, Jakarta Utara',
            'catatan' => 'Pemasok lama (status nonaktif untuk kebutuhan arsip).',
            'is_active' => false,
        ],
    ];

    /**
     * Item demo dimulai dengan stok = 0 lalu dibentuk murni melalui mutasi masuk & keluar status 'selesai'
     * agar saldo akhir barang.stok 100% selaras dengan Kartu Riwayat Mutasi.
     *
     * @var list<array{
     *     kode_barang: string,
     *     nama_barang: string,
     *     kode_kategori: string,
     *     kode_lokasi: string,
     *     jenis_barang: string,
     *     satuan: string,
     *     stok_minimum: int,
     *     kondisi: string,
     *     harga_satuan: string,
     *     keterangan: string,
     *     is_active: bool
     * }>
     */
    private const DEMO_BARANG = [
        [
            'kode_barang' => 'BRG-ATK-003',
            'nama_barang' => 'Spidol Whiteboard Hitam',
            'kode_kategori' => 'KAT-ATK',
            'kode_lokasi' => 'GDG-A-R01',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'pack',
            'stok_minimum' => 6,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '72000.00',
            'keterangan' => 'Spidol papan tulis untuk ruang rapat dan papan kontrol gudang.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-ATK-004',
            'nama_barang' => 'Map Dokumen Plastik A4',
            'kode_kategori' => 'KAT-ATK',
            'kode_lokasi' => 'GDG-A-R01',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'pack',
            'stok_minimum' => 8,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '35000.00',
            'keterangan' => 'Stok menipis menjelang tutup buku bulanan.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-KBR-001',
            'nama_barang' => 'Tisu Lipat Hand Towel',
            'kode_kategori' => 'KAT-KBR',
            'kode_lokasi' => 'GDG-B-R01',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'dus',
            'stok_minimum' => 5,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '165000.00',
            'keterangan' => 'Kebutuhan rutin pantry dan area sanitasi kantor.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-KBR-002',
            'nama_barang' => 'Cairan Disinfektan 5 Liter',
            'kode_kategori' => 'KAT-KBR',
            'kode_lokasi' => 'GDG-B-R01',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'jerigen',
            'stok_minimum' => 4,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '98000.00',
            'keterangan' => 'Stok habis setelah distribusi sanitasi gedung hari ini.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-GDG-002',
            'nama_barang' => 'Stretch Film Wrapping 50cm',
            'kode_kategori' => 'KAT-GDG',
            'kode_lokasi' => 'GDG-A-R02',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'roll',
            'stok_minimum' => 10,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '85000.00',
            'keterangan' => 'Stok menipis karena lonjakan pengemasan palet.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-ELK-003',
            'nama_barang' => 'Monitor LED 24 Inci IPS',
            'kode_kategori' => 'KAT-ELK',
            'kode_lokasi' => 'R-IT-01',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'unit',
            'stok_minimum' => 2,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '2350000.00',
            'keterangan' => 'Monitor kerja operasional dengan dukungan port HDMI & DisplayPort.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-ELK-004',
            'nama_barang' => 'Printer Thermal Label Gudang',
            'kode_kategori' => 'KAT-ELK',
            'kode_lokasi' => 'R-IT-01',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'unit',
            'stok_minimum' => 2,
            'kondisi' => Barang::KONDISI_DALAM_PERBAIKAN,
            'harga_satuan' => '2150000.00',
            'keterangan' => 'Stok menipis; unit sedang kalibrasi pemanas head cetak.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-ELK-005',
            'nama_barang' => 'UPS Rackmount 1500VA',
            'kode_kategori' => 'KAT-ELK',
            'kode_lokasi' => 'R-IT-01',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'unit',
            'stok_minimum' => 1,
            'kondisi' => Barang::KONDISI_RUSAK_BERAT,
            'harga_satuan' => '3800000.00',
            'keterangan' => 'Modul baterai mengalami kerusakan berat dan menunggu penghapusan aset.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-FRN-002',
            'nama_barang' => 'Meja Kerja Staf 120cm',
            'kode_kategori' => 'KAT-FRN',
            'kode_lokasi' => 'KTR-LT2',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'unit',
            'stok_minimum' => 2,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '1950000.00',
            'keterangan' => 'Meja kerja rangka besi untuk workstation lantai 2.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-FRN-003',
            'nama_barang' => 'Lemari Arsip Besi 2 Pintu',
            'kode_kategori' => 'KAT-FRN',
            'kode_lokasi' => 'KTR-LT1',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'unit',
            'stok_minimum' => 1,
            'kondisi' => Barang::KONDISI_RUSAK_RINGAN,
            'harga_satuan' => '2750000.00',
            'keterangan' => 'Engsel pintu kanan perlu pelumasan ringan.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-KMN-001',
            'nama_barang' => 'APAR Powder 3 Kg',
            'kode_kategori' => 'KAT-KMN',
            'kode_lokasi' => 'GDG-B-R01',
            'jenis_barang' => Barang::JENIS_ASET,
            'satuan' => 'tabung',
            'stok_minimum' => 3,
            'kondisi' => Barang::KONDISI_BAIK,
            'harga_satuan' => '420000.00',
            'keterangan' => 'Tabung pemadam api ringan siap pakai di koridor gudang.',
            'is_active' => true,
        ],
        [
            'kode_barang' => 'BRG-ARC-001',
            'nama_barang' => 'Kaset Backup Tape LTO-4 (Arsip)',
            'kode_kategori' => 'KAT-ATK',
            'kode_lokasi' => 'GDG-A-R01',
            'jenis_barang' => Barang::JENIS_HABIS_PAKAI,
            'satuan' => 'box',
            'stok_minimum' => 2,
            'kondisi' => Barang::KONDISI_RUSAK_BERAT,
            'harga_satuan' => '45000.00',
            'keterangan' => 'Item arsip nonaktif yang sudah tidak digunakan dalam operasional.',
            'is_active' => false,
        ],
    ];

    /**
     * @param array<string, mixed>|null $env
     */
    public function __construct(
        private readonly DatabaseConnection $connection,
        private readonly ?array $env = null,
        private readonly bool $allowInteractivePrompt = true,
    ) {
    }

    /**
     * Menjalankan seluruh seeder demo 10 tabel secara atomik dan idempoten.
     *
     * @return array{
     *     users: array{inserted: int, skipped: int},
     *     kategori_barang: array{inserted: int, skipped: int},
     *     lokasi: array{inserted: int, skipped: int},
     *     pemasok: array{inserted: int, skipped: int},
     *     barang: array{inserted: int, skipped: int},
     *     barang_masuk: array{inserted: int, skipped: int},
     *     detail_barang_masuk: array{inserted: int, skipped: int},
     *     barang_keluar: array{inserted: int, skipped: int},
     *     detail_barang_keluar: array{inserted: int, skipped: int}
     * }
     */
    public function run(?DateTimeImmutable $referenceDate = null): array
    {
        $pdo = $this->connection->pdo();
        $tz = new DateTimeZone($this->connection->timezone());
        $ref = ($referenceDate ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
        $now = $ref->format('Y-m-d H:i:s');

        $missingUsers = $this->findMissingUsers($pdo);
        $demoPassword = $missingUsers !== [] ? $this->resolveDemoPassword() : null;

        $tx = new TransactionManager($this->connection);

        return $tx->run(function (PDO $db) use ($ref, $now, $demoPassword): array {
            $userStats = $this->seedDemoUsers($db, $now, $demoPassword);
            $kategoriStats = $this->seedDemoKategori($db, $now);
            $lokasiStats = $this->seedDemoLokasi($db, $now);
            $pemasokStats = $this->seedDemoPemasok($db, $now);
            $barangStats = $this->seedDemoBarang($db, $now);

            $userIds = $this->loadIdMap($db, 'users', 'username');
            $pemasokIds = $this->loadIdMap($db, 'pemasok', 'kode_pemasok');
            $barangIds = $this->loadIdMap($db, 'barang', 'kode_barang');

            $barangRepo = new BarangRepository(
                $db,
                $this->connection->dialect(),
                new AppConfig(timezone: $this->connection->timezone())
            );

            $masukResult = $this->seedBarangMasuk($db, $barangRepo, $ref, $userIds, $pemasokIds, $barangIds);
            $keluarResult = $this->seedBarangKeluar($db, $barangRepo, $ref, $userIds, $barangIds);

            return [
                'users' => $userStats,
                'kategori_barang' => $kategoriStats,
                'lokasi' => $lokasiStats,
                'pemasok' => $pemasokStats,
                'barang' => $barangStats,
                'barang_masuk' => $masukResult['header'],
                'detail_barang_masuk' => $masukResult['detail'],
                'barang_keluar' => $keluarResult['header'],
                'detail_barang_keluar' => $keluarResult['detail'],
            ];
        });
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    private function seedDemoUsers(PDO $pdo, string $now, ?string $demoPassword): array
    {
        $dialect = $this->connection->dialect();
        $roleStmt = $pdo->prepare('SELECT id FROM roles WHERE kode_role = :kode_role LIMIT 1');
        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1');
        $insertStmt = $pdo->prepare(
            'INSERT INTO users (
                role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at
             ) VALUES (
                :role_id, :nama_lengkap, :username, :email, :password_hash, :is_active, :created_at, :updated_at
             )'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::DEMO_USERS as $user) {
            $username = strtolower($user['username']);
            $email = strtolower($user['email']);

            $checkStmt->execute([
                ':username' => $username,
                ':email' => $email,
            ]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $roleStmt->execute([':kode_role' => $user['role_kode']]);
            $roleId = $roleStmt->fetchColumn();
            if ($roleId === false) {
                throw new RuntimeException(
                    sprintf("Role '%s' belum tersedia. Jalankan RoleSeeder terlebih dahulu.", $user['role_kode'])
                );
            }

            if ($demoPassword === null) {
                throw new RuntimeException('Password demo gagal diresolusi untuk penyisipan akun pengguna baru.');
            }

            $hash = password_hash($demoPassword, PASSWORD_DEFAULT);

            $insertStmt->bindValue(':role_id', (int) $roleId, PDO::PARAM_INT);
            $insertStmt->bindValue(':nama_lengkap', $user['nama_lengkap'], PDO::PARAM_STR);
            $insertStmt->bindValue(':username', $username, PDO::PARAM_STR);
            $insertStmt->bindValue(':email', $email, PDO::PARAM_STR);
            $insertStmt->bindValue(':password_hash', $hash, PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', $user['is_active']);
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
    private function seedDemoKategori(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare(
            'SELECT id FROM kategori_barang WHERE kode_kategori = :kode OR nama_kategori = :nama LIMIT 1'
        );
        $insertStmt = $pdo->prepare(
            'INSERT INTO kategori_barang (kode_kategori, nama_kategori, deskripsi, is_active, created_at, updated_at)
             VALUES (:kode_kategori, :nama_kategori, :deskripsi, :is_active, :created_at, :updated_at)'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::DEMO_KATEGORI as $item) {
            $kode = strtoupper($item['kode_kategori']);
            $checkStmt->execute([
                ':kode' => $kode,
                ':nama' => $item['nama_kategori'],
            ]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $insertStmt->bindValue(':kode_kategori', $kode, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_kategori', $item['nama_kategori'], PDO::PARAM_STR);
            $insertStmt->bindValue(':deskripsi', $item['deskripsi'], PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', $item['is_active']);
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
    private function seedDemoLokasi(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM lokasi WHERE kode_lokasi = :kode LIMIT 1');
        $insertStmt = $pdo->prepare(
            'INSERT INTO lokasi (kode_lokasi, nama_lokasi, keterangan, is_active, created_at, updated_at)
             VALUES (:kode_lokasi, :nama_lokasi, :keterangan, :is_active, :created_at, :updated_at)'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::DEMO_LOKASI as $item) {
            $kode = strtoupper($item['kode_lokasi']);
            $checkStmt->execute([':kode' => $kode]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $insertStmt->bindValue(':kode_lokasi', $kode, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_lokasi', $item['nama_lokasi'], PDO::PARAM_STR);
            $insertStmt->bindValue(':keterangan', $item['keterangan'], PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', $item['is_active']);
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
    private function seedDemoPemasok(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM pemasok WHERE kode_pemasok = :kode LIMIT 1');
        $insertStmt = $pdo->prepare(
            'INSERT INTO pemasok (
                kode_pemasok, nama_pemasok, kontak_pic, telepon, email, alamat, catatan, is_active, created_at, updated_at
             ) VALUES (
                :kode_pemasok, :nama_pemasok, :kontak_pic, :telepon, :email, :alamat, :catatan, :is_active, :created_at, :updated_at
             )'
        );

        $inserted = 0;
        $skipped = 0;

        foreach (self::DEMO_PEMASOK as $item) {
            $kode = strtoupper($item['kode_pemasok']);
            $checkStmt->execute([':kode' => $kode]);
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
            $dialect->bindBool($insertStmt, ':is_active', $item['is_active']);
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
    private function seedDemoBarang(PDO $pdo, string $now): array
    {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM barang WHERE kode_barang = :kode LIMIT 1');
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

        foreach (self::DEMO_BARANG as $item) {
            $kodeBarang = strtoupper($item['kode_barang']);
            $checkStmt->execute([':kode' => $kodeBarang]);
            if ($checkStmt->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            $kategoriLookup->execute([':kode' => strtoupper($item['kode_kategori'])]);
            $kategoriId = $kategoriLookup->fetchColumn();
            if ($kategoriId === false) {
                throw new RuntimeException(
                    sprintf("Kategori '%s' tidak ditemukan saat seed demo barang.", $item['kode_kategori'])
                );
            }

            $lokasiLookup->execute([':kode' => strtoupper($item['kode_lokasi'])]);
            $lokasiId = $lokasiLookup->fetchColumn();
            if ($lokasiId === false) {
                throw new RuntimeException(
                    sprintf("Lokasi '%s' tidak ditemukan saat seed demo barang.", $item['kode_lokasi'])
                );
            }

            $insertStmt->bindValue(':kategori_id', (int) $kategoriId, PDO::PARAM_INT);
            $insertStmt->bindValue(':lokasi_id', (int) $lokasiId, PDO::PARAM_INT);
            $insertStmt->bindValue(':kode_barang', $kodeBarang, PDO::PARAM_STR);
            $insertStmt->bindValue(':nama_barang', $item['nama_barang'], PDO::PARAM_STR);
            $insertStmt->bindValue(':jenis_barang', $item['jenis_barang'], PDO::PARAM_STR);
            $insertStmt->bindValue(':satuan', $item['satuan'], PDO::PARAM_STR);
            $insertStmt->bindValue(':stok', 0, PDO::PARAM_INT);
            $insertStmt->bindValue(':stok_minimum', $item['stok_minimum'], PDO::PARAM_INT);
            $insertStmt->bindValue(':kondisi', $item['kondisi'], PDO::PARAM_STR);
            $insertStmt->bindValue(':harga_satuan', $item['harga_satuan'], PDO::PARAM_STR);
            $insertStmt->bindValue(':keterangan', $item['keterangan'], PDO::PARAM_STR);
            $dialect->bindBool($insertStmt, ':is_active', $item['is_active']);
            $insertStmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $insertStmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
            $insertStmt->execute();
            $inserted++;
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    /**
     * @param array<string, int> $userIds
     * @param array<string, int> $pemasokIds
     * @param array<string, int> $barangIds
     * @return array{
     *     header: array{inserted: int, skipped: int},
     *     detail: array{inserted: int, skipped: int}
     * }
     */
    private function seedBarangMasuk(
        PDO $pdo,
        BarangRepository $barangRepo,
        DateTimeImmutable $ref,
        array $userIds,
        array $pemasokIds,
        array $barangIds,
    ): array {
        $dialect = $this->connection->dialect();
        $checkStmt = $pdo->prepare('SELECT id FROM barang_masuk WHERE no_referensi = :no_referensi LIMIT 1');

        $headerSql = 'INSERT INTO barang_masuk (
                          kode_transaksi, tanggal_masuk, pemasok_id, user_id, no_referensi,
                          status, catatan, dibatalkan_oleh, dibatalkan_pada, alasan_batal,
                          created_at, updated_at
                      ) VALUES (
                          :kode_transaksi, :tanggal_masuk, :pemasok_id, :user_id, :no_referensi,
                          :status, :catatan, :dibatalkan_oleh, :dibatalkan_pada, :alasan_batal,
                          :created_at, :updated_at
                      )';

        $detailStmt = $pdo->prepare(
            'INSERT INTO detail_barang_masuk (
                barang_masuk_id, barang_id, jumlah, harga_satuan, keterangan, created_at
             ) VALUES (
                :barang_masuk_id, :barang_id, :jumlah, :harga_satuan, :keterangan, :created_at
             )'
        );

        $headerInserted = 0;
        $headerSkipped = 0;
        $detailInserted = 0;
        $detailSkipped = 0;

        foreach ($this->buildBarangMasukBlueprints($ref) as $entry) {
            $checkStmt->execute([':no_referensi' => $entry['no_referensi']]);
            if ($checkStmt->fetchColumn() !== false) {
                $headerSkipped++;
                $detailSkipped += count($entry['items']);
                continue;
            }

            $pemasokId = $this->requireId($pemasokIds, strtoupper($entry['pemasok']), 'pemasok');
            $userId = $this->requireId($userIds, strtolower($entry['user']), 'user');

            $isVoid = $entry['status'] === BarangMasuk::STATUS_DIBATALKAN;
            $voidBy = $isVoid ? $this->requireId($userIds, 'admin', 'admin void') : null;
            $tanggalStr = $entry['tanggal']->format('Y-m-d');
            $createdAt = $tanggalStr . ' ' . $entry['jam'];
            $voidAt = $isVoid ? $tanggalStr . ' 16:20:00' : null;
            $updatedAt = $voidAt ?? $createdAt;

            $kodeTransaksi = $this->nextTransactionCode(
                $pdo,
                'barang_masuk',
                'BM',
                $entry['tanggal']->format('Ymd')
            );

            $headerId = $dialect->insertAndGetId($pdo, $headerSql, [
                ':kode_transaksi' => $kodeTransaksi,
                ':tanggal_masuk' => $tanggalStr,
                ':pemasok_id' => $pemasokId,
                ':user_id' => $userId,
                ':no_referensi' => $entry['no_referensi'],
                ':status' => $entry['status'],
                ':catatan' => $entry['catatan'],
                ':dibatalkan_oleh' => $voidBy,
                ':dibatalkan_pada' => $voidAt,
                ':alasan_batal' => $entry['alasan_batal'],
                ':created_at' => $createdAt,
                ':updated_at' => $updatedAt,
            ], 'barang_masuk');
            $headerInserted++;

            $itemUpdates = [];
            foreach ($entry['items'] as $item) {
                $barangId = $this->requireId($barangIds, strtoupper($item['kode_barang']), 'barang');

                $detailStmt->bindValue(':barang_masuk_id', $headerId, PDO::PARAM_INT);
                $detailStmt->bindValue(':barang_id', $barangId, PDO::PARAM_INT);
                $detailStmt->bindValue(':jumlah', $item['jumlah'], PDO::PARAM_INT);
                $detailStmt->bindValue(':harga_satuan', $item['harga_satuan'], PDO::PARAM_STR);
                $detailStmt->bindValue(':keterangan', $item['keterangan'], PDO::PARAM_STR);
                $detailStmt->bindValue(':created_at', $createdAt, PDO::PARAM_STR);
                $detailStmt->execute();
                $detailInserted++;

                $itemUpdates[$barangId] = ($itemUpdates[$barangId] ?? 0) + $item['jumlah'];
            }

            if ($entry['status'] === BarangMasuk::STATUS_SELESAI) {
                $sortedIds = array_keys($itemUpdates);
                sort($sortedIds, SORT_NUMERIC);
                $barangRepo->lockByIdsForUpdate($sortedIds);

                foreach ($sortedIds as $barangId) {
                    $barangRepo->incrementStock($barangId, $itemUpdates[$barangId]);
                }
            }
        }

        return [
            'header' => ['inserted' => $headerInserted, 'skipped' => $headerSkipped],
            'detail' => ['inserted' => $detailInserted, 'skipped' => $detailSkipped],
        ];
    }

    /**
     * @param array<string, int> $userIds
     * @param array<string, int> $barangIds
     * @return array{
     *     header: array{inserted: int, skipped: int},
     *     detail: array{inserted: int, skipped: int}
     * }
     */
    private function seedBarangKeluar(
        PDO $pdo,
        BarangRepository $barangRepo,
        DateTimeImmutable $ref,
        array $userIds,
        array $barangIds,
    ): array {
        $dialect = $this->connection->dialect();
        $likeExpr = $dialect->caseInsensitiveLikeExpr('catatan', ':marker');
        $checkStmt = $pdo->prepare("SELECT id FROM barang_keluar WHERE {$likeExpr} LIMIT 1");

        $headerSql = 'INSERT INTO barang_keluar (
                          kode_transaksi, tanggal_keluar, user_id, penerima,
                          status, catatan, dibatalkan_oleh, dibatalkan_pada, alasan_batal,
                          created_at, updated_at
                      ) VALUES (
                          :kode_transaksi, :tanggal_keluar, :user_id, :penerima,
                          :status, :catatan, :dibatalkan_oleh, :dibatalkan_pada, :alasan_batal,
                          :created_at, :updated_at
                      )';

        $detailStmt = $pdo->prepare(
            'INSERT INTO detail_barang_keluar (
                barang_keluar_id, barang_id, jumlah, keterangan, created_at
             ) VALUES (
                :barang_keluar_id, :barang_id, :jumlah, :keterangan, :created_at
             )'
        );

        $headerInserted = 0;
        $headerSkipped = 0;
        $detailInserted = 0;
        $detailSkipped = 0;

        foreach ($this->buildBarangKeluarBlueprints($ref) as $entry) {
            $markerPattern = '%' . $this->escapeLike($entry['marker']) . '%';
            $checkStmt->execute([':marker' => $markerPattern]);
            if ($checkStmt->fetchColumn() !== false) {
                $headerSkipped++;
                $detailSkipped += count($entry['items']);
                continue;
            }

            $userId = $this->requireId($userIds, strtolower($entry['user']), 'user');

            $isVoid = $entry['status'] === BarangKeluar::STATUS_DIBATALKAN;
            $voidBy = $isVoid ? $this->requireId($userIds, 'admin', 'admin void') : null;
            $tanggalStr = $entry['tanggal']->format('Y-m-d');
            $createdAt = $tanggalStr . ' ' . $entry['jam'];
            $voidAt = $isVoid ? $tanggalStr . ' 15:40:00' : null;
            $updatedAt = $voidAt ?? $createdAt;

            $kodeTransaksi = $this->nextTransactionCode(
                $pdo,
                'barang_keluar',
                'BK',
                $entry['tanggal']->format('Ymd')
            );

            $headerId = $dialect->insertAndGetId($pdo, $headerSql, [
                ':kode_transaksi' => $kodeTransaksi,
                ':tanggal_keluar' => $tanggalStr,
                ':user_id' => $userId,
                ':penerima' => $entry['penerima'],
                ':status' => $entry['status'],
                ':catatan' => $entry['catatan'],
                ':dibatalkan_oleh' => $voidBy,
                ':dibatalkan_pada' => $voidAt,
                ':alasan_batal' => $entry['alasan_batal'],
                ':created_at' => $createdAt,
                ':updated_at' => $updatedAt,
            ], 'barang_keluar');
            $headerInserted++;

            $itemUpdates = [];
            foreach ($entry['items'] as $item) {
                $barangId = $this->requireId($barangIds, strtoupper($item['kode_barang']), 'barang');

                $detailStmt->bindValue(':barang_keluar_id', $headerId, PDO::PARAM_INT);
                $detailStmt->bindValue(':barang_id', $barangId, PDO::PARAM_INT);
                $detailStmt->bindValue(':jumlah', $item['jumlah'], PDO::PARAM_INT);
                $detailStmt->bindValue(':keterangan', $item['keterangan'], PDO::PARAM_STR);
                $detailStmt->bindValue(':created_at', $createdAt, PDO::PARAM_STR);
                $detailStmt->execute();
                $detailInserted++;

                $itemUpdates[$barangId] = ($itemUpdates[$barangId] ?? 0) + $item['jumlah'];
            }

            if ($entry['status'] === BarangKeluar::STATUS_SELESAI) {
                $sortedIds = array_keys($itemUpdates);
                sort($sortedIds, SORT_NUMERIC);
                $barangRepo->lockByIdsForUpdate($sortedIds);

                foreach ($sortedIds as $barangId) {
                    $qty = $itemUpdates[$barangId];
                    if (!$barangRepo->decrementStockGuarded($barangId, $qty)) {
                        throw new RuntimeException(
                            sprintf(
                                "Gagal mengurangi stok barang #%d sebesar %d saat seed '%s'.",
                                $barangId,
                                $qty,
                                $kodeTransaksi
                            )
                        );
                    }
                }
            }
        }

        return [
            'header' => ['inserted' => $headerInserted, 'skipped' => $headerSkipped],
            'detail' => ['inserted' => $detailInserted, 'skipped' => $detailSkipped],
        ];
    }

    /**
     * 12 dokumen barang masuk (11 selesai, 1 dibatalkan) tersebar dari tahun lalu, 6 bulan terakhir,
     * bulan lalu, bulan berjalan, hingga 7 hari terakhir.
     *
     * @return list<array{
     *     no_referensi: string,
     *     tanggal: DateTimeImmutable,
     *     jam: string,
     *     pemasok: string,
     *     user: string,
     *     status: string,
     *     catatan: string,
     *     alasan_batal: ?string,
     *     items: list<array{kode_barang: string, jumlah: int, harga_satuan: string, keterangan: string}>
     * }>
     */
    private function buildBarangMasukBlueprints(DateTimeImmutable $ref): array
    {
        $firstOfThisMonth = $ref->modify('first day of this month');
        $lastYear = $firstOfThisMonth->modify('-1 year')->modify('+3 days');
        $m5a = $firstOfThisMonth->modify('-5 months')->modify('+4 days');
        $m5b = $firstOfThisMonth->modify('-5 months')->modify('+17 days');
        $m4a = $firstOfThisMonth->modify('-4 months')->modify('+6 days');
        $m3a = $firstOfThisMonth->modify('-3 months')->modify('+8 days');
        $m2a = $firstOfThisMonth->modify('-2 months')->modify('+5 days');
        $m1a = $firstOfThisMonth->modify('-1 month')->modify('+5 days');
        $m1b = $firstOfThisMonth->modify('-1 month')->modify('+19 days');
        $d4 = $ref->modify('-4 days');

        return [
            [
                'no_referensi' => 'PO-DEMO-2026-000',
                'tanggal' => $lastYear,
                'jam' => '09:00:00',
                'pemasok' => 'SUP-001',
                'user' => 'staff_gudang',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Pengadaan stok tahunan awal periode operasional.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 12, 'harga_satuan' => '70000.00', 'keterangan' => 'Stok awal tahun'],
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 8, 'harga_satuan' => '160000.00', 'keterangan' => 'Tisu hand towel batch awal'],
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 4, 'harga_satuan' => '1900000.00', 'keterangan' => 'Meja kerja ekspansi divisi'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-001',
                'tanggal' => $m5a,
                'jam' => '09:15:00',
                'pemasok' => 'SUP-001',
                'user' => 'staff_gudang',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Pengadaan ATK triwulan dan media arsip lama.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 20, 'harga_satuan' => '72000.00', 'keterangan' => 'Spidol papan tulis batch 1'],
                    ['kode_barang' => 'BRG-ATK-004', 'jumlah' => 15, 'harga_satuan' => '35000.00', 'keterangan' => 'Map plastik arsip'],
                    ['kode_barang' => 'BRG-ARC-001', 'jumlah' => 5, 'harga_satuan' => '45000.00', 'keterangan' => 'Media backup arsip lama'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-002',
                'tanggal' => $m5b,
                'jam' => '10:30:00',
                'pemasok' => 'SUP-002',
                'user' => 'admin',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Pengadaan perangkat elektronik IT dan dukungan daya server.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 6, 'harga_satuan' => '2350000.00', 'keterangan' => 'Monitor 24 inci IPS'],
                    ['kode_barang' => 'BRG-ELK-004', 'jumlah' => 3, 'harga_satuan' => '2150000.00', 'keterangan' => 'Printer label barcode'],
                    ['kode_barang' => 'BRG-ELK-005', 'jumlah' => 2, 'harga_satuan' => '3800000.00', 'keterangan' => 'UPS cadangan rack IT'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-003',
                'tanggal' => $m4a,
                'jam' => '11:00:00',
                'pemasok' => 'SUP-003',
                'user' => 'staff_gudang2',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Pengadaan furnitur kantor & perlengkapan packing gudang.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 8, 'harga_satuan' => '1950000.00', 'keterangan' => 'Meja staf lantai 2'],
                    ['kode_barang' => 'BRG-FRN-003', 'jumlah' => 4, 'harga_satuan' => '2750000.00', 'keterangan' => 'Lemari arsip besi'],
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 16, 'harga_satuan' => '85000.00', 'keterangan' => 'Stretch film palet'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-004',
                'tanggal' => $m3a,
                'jam' => '13:45:00',
                'pemasok' => 'SUP-005',
                'user' => 'staff_gudang',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Restock kebutuhan kebersihan dan sanitasi berkala.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 12, 'harga_satuan' => '165000.00', 'keterangan' => 'Tisu hand towel 12 dus'],
                    ['kode_barang' => 'BRG-KBR-002', 'jumlah' => 6, 'harga_satuan' => '98000.00', 'keterangan' => 'Disinfektan 5L'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-005',
                'tanggal' => $m2a,
                'jam' => '09:40:00',
                'pemasok' => 'SUP-004',
                'user' => 'staff_gudang3',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Penambahan unit APAR dan bahan kemasan gudang.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-KMN-001', 'jumlah' => 6, 'harga_satuan' => '420000.00', 'keterangan' => 'APAR Powder 3 Kg'],
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 10, 'harga_satuan' => '85000.00', 'keterangan' => 'Stretch film tambahan'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-006',
                'tanggal' => $m1a,
                'jam' => '10:10:00',
                'pemasok' => 'SUP-002',
                'user' => 'staff_gudang',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Pengadaan perangkat elektronik IT bulan lalu tahap 1.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 4, 'harga_satuan' => '2350000.00', 'keterangan' => 'Tambahan monitor divisi'],
                    ['kode_barang' => 'BRG-ELK-004', 'jumlah' => 2, 'harga_satuan' => '2150000.00', 'keterangan' => 'Printer thermal cadangan'],
                    ['kode_barang' => 'BRG-ELK-005', 'jumlah' => 1, 'harga_satuan' => '3800000.00', 'keterangan' => 'UPS cadangan ruang server'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-007',
                'tanggal' => $m1b,
                'jam' => '14:20:00',
                'pemasok' => 'SUP-001',
                'user' => 'staff_gudang2',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Pengadaan rutin ATK dan perlengkapan pantry bulan lalu.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 10, 'harga_satuan' => '72000.00', 'keterangan' => 'Restock spidol'],
                    ['kode_barang' => 'BRG-ATK-004', 'jumlah' => 8, 'harga_satuan' => '35000.00', 'keterangan' => 'Restock map dokumen'],
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 6, 'harga_satuan' => '165000.00', 'keterangan' => 'Restock tisu kantor'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-008',
                'tanggal' => $m1b,
                'jam' => '09:30:00',
                'pemasok' => 'SUP-003',
                'user' => 'staff_gudang',
                'status' => BarangMasuk::STATUS_DIBATALKAN,
                'catatan' => 'Penerimaan duplikat yang dibatalkan untuk audit pembatalan.',
                'alasan_batal' => 'Kesalahan input nomor PO pemasok dan duplikasi surat jalan pengiriman.',
                'items' => [
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 10, 'harga_satuan' => '1950000.00', 'keterangan' => 'Entri dibatalkan (void)'],
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 25, 'harga_satuan' => '72000.00', 'keterangan' => 'Entri dibatalkan (void)'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-009',
                'tanggal' => $firstOfThisMonth,
                'jam' => '08:45:00',
                'pemasok' => 'SUP-003',
                'user' => 'staff_gudang',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Penerimaan awal bulan berjalan untuk furnitur dan wrapping.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 6, 'harga_satuan' => '1950000.00', 'keterangan' => 'Meja kerja tim baru'],
                    ['kode_barang' => 'BRG-FRN-003', 'jumlah' => 2, 'harga_satuan' => '2750000.00', 'keterangan' => 'Lemari arsip lobby'],
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 10, 'harga_satuan' => '85000.00', 'keterangan' => 'Stok stretch film awal bulan'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-010',
                'tanggal' => $d4,
                'jam' => '11:20:00',
                'pemasok' => 'SUP-005',
                'user' => 'staff_gudang2',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Penerimaan kebutuhan sanitasi dan ATK dalam 7 hari terakhir.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 6, 'harga_satuan' => '165000.00', 'keterangan' => 'Tisu hand towel mingguan'],
                    ['kode_barang' => 'BRG-KBR-002', 'jumlah' => 6, 'harga_satuan' => '98000.00', 'keterangan' => 'Disinfektan 5L tambahan'],
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 10, 'harga_satuan' => '72000.00', 'keterangan' => 'Spidol whiteboard'],
                ],
            ],
            [
                'no_referensi' => 'PO-DEMO-2026-011',
                'tanggal' => $ref,
                'jam' => '09:05:00',
                'pemasok' => 'SUP-004',
                'user' => 'admin',
                'status' => BarangMasuk::STATUS_SELESAI,
                'catatan' => 'Penerimaan hari ini untuk perangkat K3, monitor, dan map dokumen.',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-KMN-001', 'jumlah' => 4, 'harga_satuan' => '420000.00', 'keterangan' => 'Penambahan APAR zona gudang B'],
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 2, 'harga_satuan' => '2350000.00', 'keterangan' => 'Monitor LED cadangan'],
                    ['kode_barang' => 'BRG-ATK-004', 'jumlah' => 7, 'harga_satuan' => '35000.00', 'keterangan' => 'Map plastik A4'],
                ],
            ],
        ];
    }

    /**
     * 12 dokumen barang keluar (11 selesai, 1 dibatalkan) ke berbagai unit penerima
     * yang menjaga saldo akhir setiap item demo >= 0 dan konsisten 100%.
     *
     * @return list<array{
     *     marker: string,
     *     tanggal: DateTimeImmutable,
     *     jam: string,
     *     user: string,
     *     penerima: string,
     *     status: string,
     *     catatan: string,
     *     alasan_batal: ?string,
     *     items: list<array{kode_barang: string, jumlah: int, keterangan: string}>
     * }>
     */
    private function buildBarangKeluarBlueprints(DateTimeImmutable $ref): array
    {
        $firstOfThisMonth = $ref->modify('first day of this month');
        $lastYearOut = $firstOfThisMonth->modify('-1 year')->modify('+10 days');
        $m5c = $firstOfThisMonth->modify('-5 months')->modify('+19 days');
        $m4b = $firstOfThisMonth->modify('-4 months')->modify('+21 days');
        $m3b = $firstOfThisMonth->modify('-3 months')->modify('+20 days');
        $m2b = $firstOfThisMonth->modify('-2 months')->modify('+18 days');
        $m1c = $firstOfThisMonth->modify('-1 month')->modify('+8 days');
        $m1d = $firstOfThisMonth->modify('-1 month')->modify('+21 days');
        $w5 = $ref->modify('-18 days');
        $w3 = $ref->modify('-11 days');
        $d6 = $ref->modify('-6 days');
        $d3 = $ref->modify('-3 days');

        return [
            [
                'marker' => 'DEMO-BK-00',
                'tanggal' => $lastYearOut,
                'jam' => '14:15:00',
                'user' => 'staff_gudang',
                'penerima' => 'Operasional Gudang',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Distribusi stok awal tahun untuk operasional divisi (Ref: DEMO-BK-00).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 12, 'keterangan' => 'Pemakaian spidol tahun lalu'],
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 8, 'keterangan' => 'Distribusi pantry tahun lalu'],
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 4, 'keterangan' => 'Penempatan meja ruang staf'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-01',
                'tanggal' => $m5c,
                'jam' => '10:20:00',
                'user' => 'staff_gudang',
                'penerima' => 'Divisi Keuangan',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Permintaan perlengkapan administrasi & monitor kerja (Ref: DEMO-BK-01).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 5, 'keterangan' => 'Kebutuhan ruang rapat keuangan'],
                    ['kode_barang' => 'BRG-ATK-004', 'jumlah' => 4, 'keterangan' => 'Arsip laporan pajak'],
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 1, 'keterangan' => 'Monitor analis akuntansi'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-02',
                'tanggal' => $m4b,
                'jam' => '13:30:00',
                'user' => 'staff_gudang2',
                'penerima' => 'Tim IT & Infrastruktur',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Penarikan media arsip lama & perangkat ruang server (Ref: DEMO-BK-02).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ARC-001', 'jumlah' => 5, 'keterangan' => 'Retensi & penarikan media arsip lama'],
                    ['kode_barang' => 'BRG-ELK-004', 'jumlah' => 1, 'keterangan' => 'Printer barcode meja penerimaan'],
                    ['kode_barang' => 'BRG-ELK-005', 'jumlah' => 1, 'keterangan' => 'Pemasangan UPS rack utama'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-03',
                'tanggal' => $m3b,
                'jam' => '15:00:00',
                'user' => 'staff_gudang',
                'penerima' => 'Operasional Gudang',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Kebutuhan packing pengiriman & penataan ruang kerja (Ref: DEMO-BK-03).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 10, 'keterangan' => 'Wrapping pengiriman kuartal'],
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 3, 'keterangan' => 'Meja admin gudang'],
                    ['kode_barang' => 'BRG-FRN-003', 'jumlah' => 1, 'keterangan' => 'Lemari dokumen surat jalan'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-04',
                'tanggal' => $m2b,
                'jam' => '11:10:00',
                'user' => 'staff_gudang3',
                'penerima' => 'HRD & Umum',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Distribusi perlengkapan kebersihan & keselamatan lantai 1-2 (Ref: DEMO-BK-04).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 5, 'keterangan' => 'Kebutuhan bulanan pantry'],
                    ['kode_barang' => 'BRG-KBR-002', 'jumlah' => 4, 'keterangan' => 'Sterilisasi area lobby'],
                    ['kode_barang' => 'BRG-KMN-001', 'jumlah' => 2, 'keterangan' => 'Penempatan APAR koridor HRD'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-05',
                'tanggal' => $m1c,
                'jam' => '09:50:00',
                'user' => 'staff_gudang2',
                'penerima' => 'Tim Marketing',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Dukungan materi presentasi dan workstation kampanye (Ref: DEMO-BK-05).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 6, 'keterangan' => 'Workshop produk klien'],
                    ['kode_barang' => 'BRG-ATK-004', 'jumlah' => 7, 'keterangan' => 'Proposal penawaran klien'],
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 2, 'keterangan' => 'Monitor tim desain'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-06',
                'tanggal' => $m1d,
                'jam' => '16:05:00',
                'user' => 'staff_gudang',
                'penerima' => 'Operasional Gudang',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Pemakaian wrapping reguler dan printer label line B (Ref: DEMO-BK-06).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 8, 'keterangan' => 'Pengemasan pengiriman akhir bulan lalu'],
                    ['kode_barang' => 'BRG-ELK-004', 'jumlah' => 2, 'keterangan' => 'Penempatan di pos sortir B'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-07',
                'tanggal' => $w5,
                'jam' => '10:40:00',
                'user' => 'staff_gudang3',
                'penerima' => 'Divisi Keuangan',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Permintaan rutin ATK & tisu area keuangan (Ref: DEMO-BK-07).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 4, 'keterangan' => 'Spidol papan jadwal audit'],
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 2, 'keterangan' => 'Kebutuhan ruang arsip keuangan'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-08',
                'tanggal' => $w3,
                'jam' => '10:15:00',
                'user' => 'staff_gudang',
                'penerima' => 'HRD & Umum',
                'status' => BarangKeluar::STATUS_DIBATALKAN,
                'catatan' => 'Permintaan pengeluaran aset ruang kerja yang dibatalkan (Ref: DEMO-BK-08).',
                'alasan_batal' => 'Permintaan pengeluaran ditunda karena perubahan jadwal renovasi ruang kerja.',
                'items' => [
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 4, 'keterangan' => 'Entri dibatalkan (void)'],
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 5, 'keterangan' => 'Entri dibatalkan (void)'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-09',
                'tanggal' => $d6,
                'jam' => '14:00:00',
                'user' => 'staff_gudang2',
                'penerima' => 'Operasional Gudang',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Penataan workstation dan packing pengiriman mingguan (Ref: DEMO-BK-09).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 5, 'keterangan' => 'Packing palet keluar'],
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 2, 'keterangan' => 'Meja staf baru lantai 2'],
                    ['kode_barang' => 'BRG-FRN-003', 'jumlah' => 1, 'keterangan' => 'Lemari dokumen resepsionis'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-10',
                'tanggal' => $d3,
                'jam' => '11:45:00',
                'user' => 'staff_gudang',
                'penerima' => 'Tim IT & Infrastruktur',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Distribusi perangkat kerja dan perlengkapan ruang IT (Ref: DEMO-BK-10).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-003', 'jumlah' => 3, 'keterangan' => 'Spidol papan sprint IT'],
                    ['kode_barang' => 'BRG-ELK-003', 'jumlah' => 2, 'keterangan' => 'Monitor dual-screen developer'],
                    ['kode_barang' => 'BRG-KBR-001', 'jumlah' => 3, 'keterangan' => 'Kebutuhan ruang server & lab'],
                ],
            ],
            [
                'marker' => 'DEMO-BK-11',
                'tanggal' => $ref,
                'jam' => '13:15:00',
                'user' => 'admin',
                'penerima' => 'Tim Marketing',
                'status' => BarangKeluar::STATUS_SELESAI,
                'catatan' => 'Pengeluaran perlengkapan event, sanitasi, dan K3 hari ini (Ref: DEMO-BK-11).',
                'alasan_batal' => null,
                'items' => [
                    ['kode_barang' => 'BRG-ATK-004', 'jumlah' => 14, 'keterangan' => 'Kit dokumen pameran klien'],
                    ['kode_barang' => 'BRG-KBR-002', 'jumlah' => 8, 'keterangan' => 'Sanitasi area pameran & gedung'],
                    ['kode_barang' => 'BRG-GDG-002', 'jumlah' => 5, 'keterangan' => 'Pengemasan materi pameran'],
                    ['kode_barang' => 'BRG-FRN-002', 'jumlah' => 1, 'keterangan' => 'Meja display registrasi'],
                    ['kode_barang' => 'BRG-KMN-001', 'jumlah' => 2, 'keterangan' => 'APAR siaga area pameran'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function loadIdMap(PDO $pdo, string $table, string $keyColumn): array
    {
        $dialect = $this->connection->dialect();
        $quotedTable = $dialect->quoteIdentifier($table);
        $quotedCol = $dialect->quoteIdentifier($keyColumn);

        $stmt = $pdo->query("SELECT id, {$quotedCol} AS map_key FROM {$quotedTable}");
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string) $row['map_key'];
            $map[$key] = (int) $row['id'];
            $map[strtoupper($key)] = (int) $row['id'];
            $map[strtolower($key)] = (int) $row['id'];
        }

        return $map;
    }

    /**
     * @param array<string, int> $map
     */
    private function requireId(array $map, string $key, string $label): int
    {
        if (!isset($map[$key])) {
            throw new RuntimeException(
                sprintf("Data referensi %s '%s' tidak ditemukan saat seed demo.", $label, $key)
            );
        }

        return $map[$key];
    }

    private function nextTransactionCode(PDO $pdo, string $table, string $prefix, string $datePart): string
    {
        $dialect = $this->connection->dialect();
        $quotedTable = $dialect->quoteIdentifier($table);
        $fullPrefix = $prefix . '-' . $datePart . '-';

        $stmt = $pdo->prepare("SELECT kode_transaksi FROM {$quotedTable} WHERE kode_transaksi LIKE :prefix");
        $stmt->bindValue(':prefix', $this->escapeLike($fullPrefix) . '%', PDO::PARAM_STR);
        $stmt->execute();

        $maxSeq = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $existing) {
            $codeStr = (string) $existing;
            if (str_starts_with($codeStr, $fullPrefix)) {
                $suffix = substr($codeStr, strlen($fullPrefix));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }
        }

        return sprintf('%s%04d', $fullPrefix, $maxSeq + 1);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @return list<array{role_kode: string, username: string, email: string, nama_lengkap: string, is_active: bool}>
     */
    private function findMissingUsers(PDO $pdo): array
    {
        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1');
        $missing = [];

        foreach (self::DEMO_USERS as $user) {
            $checkStmt->execute([
                ':username' => strtolower($user['username']),
                ':email' => strtolower($user['email']),
            ]);
            if ($checkStmt->fetchColumn() === false) {
                $missing[] = $user;
            }
        }

        return $missing;
    }

    private function resolveDemoPassword(): string
    {
        $fromEnv = EnvReader::nonEmpty('SEED_DEMO_PASSWORD', $this->env);
        if ($fromEnv !== null) {
            $this->assertStrongEnough($fromEnv, 'SEED_DEMO_PASSWORD');

            return $fromEnv;
        }

        if ($this->isInteractiveTty()) {
            $prompted = $this->promptHiddenInput(
                'Masukkan password demo untuk akun operasional tambahan (min. 8 karakter): '
            );
            $this->assertStrongEnough($prompted, 'SEED_DEMO_PASSWORD');

            return $prompted;
        }

        throw new RuntimeException(
            sprintf(
                "Variabel lingkungan 'SEED_DEMO_PASSWORD' belum diisi dan sesi CLI bukan terminal interaktif. "
                . "Tetapkan 'SEED_DEMO_PASSWORD' minimal %d karakter pada .env atau environment sebelum menjalankan seeder.",
                self::MIN_PASSWORD_LENGTH
            )
        );
    }

    private function assertStrongEnough(string $password, string $source): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new RuntimeException(
                sprintf(
                    "Password dari '%s' terlalu pendek: wajib minimal %d karakter.",
                    $source,
                    self::MIN_PASSWORD_LENGTH
                )
            );
        }
    }

    private function isInteractiveTty(): bool
    {
        if (!$this->allowInteractivePrompt || PHP_SAPI !== 'cli') {
            return false;
        }

        return function_exists('stream_isatty') && stream_isatty(STDIN);
    }

    private function promptHiddenInput(string $prompt): string
    {
        fwrite(STDOUT, $prompt);

        $sttyMode = null;
        if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
            $sttyMode = trim((string) shell_exec('stty -g 2>/dev/null'));
            if ($sttyMode !== '') {
                @shell_exec('stty -echo 2>/dev/null');
            }
        }

        try {
            $line = fgets(STDIN);
        } finally {
            if ($sttyMode !== null && $sttyMode !== '' && function_exists('shell_exec')) {
                @shell_exec('stty ' . escapeshellarg($sttyMode) . ' 2>/dev/null');
                fwrite(STDOUT, PHP_EOL);
            }
        }

        if ($line === false) {
            throw new RuntimeException('Gagal membaca input password dari STDIN.');
        }

        return rtrim($line, "\r\n");
    }
}
