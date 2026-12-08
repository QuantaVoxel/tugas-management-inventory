<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Database\Seeds;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\EnvReader;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;

/**
 * Seeder idempoten akun awal admin dan akun operasional demo (staff_gudang, pimpinan).
 * Password dibaca dari env (SEED_ADMIN_PASSWORD / SEED_DEMO_PASSWORD) atau prompt CLI aman.
 */
final class AdminUserSeeder
{
    private const MIN_PASSWORD_LENGTH = 8;

    /** @var list<array{role_kode: string, username: string, email: string, nama_lengkap: string, env_key: string}> */
    private const SEED_USERS = [
        [
            'role_kode' => 'admin',
            'username' => 'admin',
            'email' => 'admin@inventaris.local',
            'nama_lengkap' => 'Administrator Sistem',
            'env_key' => 'SEED_ADMIN_PASSWORD',
        ],
        [
            'role_kode' => 'staff_gudang',
            'username' => 'staff_gudang',
            'email' => 'staff@inventaris.local',
            'nama_lengkap' => 'Budi Santoso',
            'env_key' => 'SEED_DEMO_PASSWORD',
        ],
        [
            'role_kode' => 'pimpinan',
            'username' => 'pimpinan',
            'email' => 'pimpinan@inventaris.local',
            'nama_lengkap' => 'Siti Rahayu',
            'env_key' => 'SEED_DEMO_PASSWORD',
        ],
    ];

    /**
     * @param array<string, mixed>|null $env
     */
    public function __construct(
        private readonly DatabaseConnection $connection,
        private readonly ?array $env = null,
    ) {
    }

    /**
     * @return array{inserted: int, skipped: int}
     */
    public function run(): array
    {
        $pdo = $this->connection->pdo();
        $dialect = $this->connection->dialect();
        $now = (new DateTimeImmutable('now', new DateTimeZone($this->connection->timezone())))
            ->format('Y-m-d H:i:s');

        // Resolusi akun yang belum ada dan kumpulkan password sebelum membuka transaksi.
        $pendingUsers = $this->findMissingUsers($pdo);
        $resolvedPasswords = $this->resolvePasswordsForPendingUsers($pendingUsers);

        $tx = new TransactionManager($this->connection);

        return $tx->run(function (PDO $db) use ($dialect, $now, $resolvedPasswords): array {
            $roleStmt = $db->prepare('SELECT id FROM roles WHERE kode_role = :kode_role LIMIT 1');
            $checkStmt = $db->prepare(
                'SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1'
            );
            $insertStmt = $db->prepare(
                'INSERT INTO users (
                    role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at
                 ) VALUES (
                    :role_id, :nama_lengkap, :username, :email, :password_hash, :is_active, :created_at, :updated_at
                 )'
            );

            $inserted = 0;
            $skipped = 0;

            foreach (self::SEED_USERS as $user) {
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
                        sprintf(
                            "Role '%s' belum tersedia di tabel roles. Jalankan RoleSeeder terlebih dahulu.",
                            $user['role_kode']
                        )
                    );
                }

                $plainPassword = $resolvedPasswords[$user['env_key']] ?? null;
                if ($plainPassword === null) {
                    throw new RuntimeException(
                        sprintf("Password untuk akun '%s' gagal diresolusi.", $username)
                    );
                }

                $hash = password_hash($plainPassword, PASSWORD_DEFAULT);

                $insertStmt->bindValue(':role_id', (int) $roleId, PDO::PARAM_INT);
                $insertStmt->bindValue(':nama_lengkap', $user['nama_lengkap'], PDO::PARAM_STR);
                $insertStmt->bindValue(':username', $username, PDO::PARAM_STR);
                $insertStmt->bindValue(':email', $email, PDO::PARAM_STR);
                $insertStmt->bindValue(':password_hash', $hash, PDO::PARAM_STR);
                $dialect->bindBool($insertStmt, ':is_active', true);
                $insertStmt->bindValue(':created_at', $now, PDO::PARAM_STR);
                $insertStmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
                $insertStmt->execute();

                $inserted++;
            }

            return ['inserted' => $inserted, 'skipped' => $skipped];
        });
    }

    /**
     * @return list<array{role_kode: string, username: string, email: string, nama_lengkap: string, env_key: string}>
     */
    private function findMissingUsers(PDO $pdo): array
    {
        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1');
        $missing = [];

        foreach (self::SEED_USERS as $user) {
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

    /**
     * @param list<array{role_kode: string, username: string, email: string, nama_lengkap: string, env_key: string}> $pendingUsers
     * @return array<string, string>
     */
    private function resolvePasswordsForPendingUsers(array $pendingUsers): array
    {
        $passwords = [];

        foreach ($pendingUsers as $user) {
            $envKey = $user['env_key'];
            if (isset($passwords[$envKey])) {
                continue;
            }

            $fromEnv = EnvReader::nonEmpty($envKey, $this->env);
            if ($fromEnv !== null) {
                $this->assertStrongEnough($fromEnv, $envKey);
                $passwords[$envKey] = $fromEnv;
                continue;
            }

            if ($this->isInteractiveTty()) {
                $label = $envKey === 'SEED_ADMIN_PASSWORD'
                    ? 'Masukkan password awal akun admin (min. 8 karakter): '
                    : 'Masukkan password demo untuk akun staff_gudang & pimpinan (min. 8 karakter): ';
                $prompted = $this->promptHiddenInput($label);
                $this->assertStrongEnough($prompted, $envKey);
                $passwords[$envKey] = $prompted;
                continue;
            }

            throw new RuntimeException(
                sprintf(
                    "Variabel lingkungan '%s' belum diisi dan sesi CLI bukan terminal interaktif. "
                    . "Tetapkan '%s' minimal %d karakter pada .env atau environment sebelum menjalankan seeder.",
                    $envKey,
                    $envKey,
                    self::MIN_PASSWORD_LENGTH
                )
            );
        }

        return $passwords;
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
        if (PHP_SAPI !== 'cli') {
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
