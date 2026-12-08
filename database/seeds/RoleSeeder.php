<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Database\Seeds;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;

/**
 * Seeder idempoten untuk 3 peran baku sistem: admin, staff_gudang, dan pimpinan.
 */
final class RoleSeeder
{
    /** @var list<array{kode_role: string, nama_role: string, deskripsi: string}> */
    private const DEFAULT_ROLES = [
        [
            'kode_role' => 'admin',
            'nama_role' => 'Admin',
            'deskripsi' => 'Pengelola penuh sistem, master data, pengguna/peran, pembatalan transaksi, dan laporan.',
        ],
        [
            'kode_role' => 'staff_gudang',
            'nama_role' => 'Staff Gudang',
            'deskripsi' => 'Petugas operasional harian untuk mencatat transaksi barang masuk, barang keluar, dan pembaruan lokasi/kondisi operasional.',
        ],
        [
            'kode_role' => 'pimpinan',
            'nama_role' => 'Pimpinan',
            'deskripsi' => 'Pemangku kepentingan read-only untuk memantau dashboard, posisi stok/aset, riwayat mutasi, dan ekspor laporan.',
        ],
    ];

    public function __construct(
        private readonly DatabaseConnection $connection,
    ) {
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    public function run(): array
    {
        $tx = new TransactionManager($this->connection);
        $now = (new DateTimeImmutable('now', new DateTimeZone($this->connection->timezone())))
            ->format('Y-m-d H:i:s');

        return $tx->run(function (PDO $pdo) use ($now): array {
            $checkStmt = $pdo->prepare('SELECT id FROM roles WHERE kode_role = :kode_role LIMIT 1');
            $insertStmt = $pdo->prepare(
                'INSERT INTO roles (kode_role, nama_role, deskripsi, created_at, updated_at)
                 VALUES (:kode_role, :nama_role, :deskripsi, :created_at, :updated_at)'
            );

            $inserted = 0;
            $skipped = 0;

            foreach (self::DEFAULT_ROLES as $role) {
                $checkStmt->execute([':kode_role' => $role['kode_role']]);
                if ($checkStmt->fetchColumn() !== false) {
                    $skipped++;
                    continue;
                }

                $insertStmt->execute([
                    ':kode_role' => $role['kode_role'],
                    ':nama_role' => $role['nama_role'],
                    ':deskripsi' => $role['deskripsi'],
                    ':created_at' => $now,
                    ':updated_at' => $now,
                ]);
                $inserted++;
            }

            return ['inserted' => $inserted, 'skipped' => $skipped];
        });
    }
}
