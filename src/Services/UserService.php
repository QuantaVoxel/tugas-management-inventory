<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Role;
use Venom\AldoInventoryManagement\Models\User;
use Venom\AldoInventoryManagement\Repositories\RoleRepository;
use Venom\AldoInventoryManagement\Repositories\UserRepository;

/**
 * Layanan manajemen pengguna & peran khusus Admin beserta perlindungan anti self-lockout.
 */
final class UserService
{
    private const MAX_NAME_LENGTH = 150;
    private const MIN_USERNAME_LENGTH = 3;
    private const MAX_USERNAME_LENGTH = 60;
    private const MAX_EMAIL_LENGTH = 150;

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly AuthConfig $authConfig = new AuthConfig(),
    ) {
    }

    /**
     * @param array{
     *     search?: string,
     *     role_id?: int|string|null,
     *     role_kode?: string|null,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<User>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function listUsers(
        array $filters = [],
        int $page = 1,
        int $perPage = 10,
        string $sort = 'nama_lengkap',
        string $dir = 'ASC',
    ): array {
        return $this->users->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @return list<Role>
     */
    public function listRolesWithCounts(): array
    {
        return $this->roles->allWithUserCounts();
    }

    /**
     * @return list<Role>
     */
    public function listRoles(): array
    {
        return $this->roles->all();
    }

    /**
     * @throws NotFoundException
     */
    public function findUserOrFail(int $id): User
    {
        $user = $this->users->findById($id);
        if ($user === null) {
            throw new NotFoundException('Akun pengguna tidak ditemukan.');
        }

        return $user;
    }

    /**
     * Membuat akun pengguna baru oleh Admin.
     *
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public function createUser(array $input): int
    {
        $errors = [];

        $namaLengkap = $this->validateNamaLengkap($input['nama_lengkap'] ?? '', $errors);
        $username = $this->validateUsername($input['username'] ?? '', null, $errors);
        $email = $this->validateEmail($input['email'] ?? '', null, $errors);
        $role = $this->validateRole($input['role_id'] ?? null, $errors);
        $password = $this->validatePassword(
            $input['password'] ?? '',
            array_key_exists('password_confirmation', $input) ? (string) ($input['password_confirmation'] ?? '') : null,
            true,
            $errors
        );
        $isActive = $this->parseBoolInput($input['is_active'] ?? true, true);

        if ($errors !== [] || $role === null || $password === null) {
            throw new ValidationException($errors);
        }

        return $this->users->create([
            'role_id' => $role->id,
            'nama_lengkap' => $namaLengkap,
            'username' => $username,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_active' => $isActive,
        ]);
    }

    /**
     * Memperbarui data pengguna oleh Admin dengan proteksi anti self-lockout dan Admin aktif terakhir.
     *
     * @param array<string, mixed> $input
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function updateUser(int $id, array $input, int $actorUserId): void
    {
        $existing = $this->findUserOrFail($id);
        $errors = [];

        $namaLengkap = $this->validateNamaLengkap($input['nama_lengkap'] ?? '', $errors);
        $username = $this->validateUsername($input['username'] ?? '', $id, $errors);
        $email = $this->validateEmail($input['email'] ?? '', $id, $errors);
        $role = $this->validateRole($input['role_id'] ?? null, $errors);

        $rawPassword = (string) ($input['password'] ?? '');
        $hasConfirmation = array_key_exists('password_confirmation', $input);
        $password = $this->validatePassword(
            $rawPassword,
            $hasConfirmation ? (string) ($input['password_confirmation'] ?? '') : null,
            false,
            $errors
        );

        $isActive = array_key_exists('is_active', $input)
            ? $this->parseBoolInput($input['is_active'], $existing->isActive)
            : $existing->isActive;

        if ($id === $actorUserId && !$isActive) {
            $errors['is_active'] = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
        }

        if ($role !== null && $existing->isAdmin() && $existing->isActive) {
            $isDemotingRole = $role->kodeRole !== AuthConfig::ROLE_ADMIN;
            $isDeactivating = !$isActive;

            if (($isDemotingRole || $isDeactivating) && $this->users->countActiveAdmins($id) === 0) {
                if ($isDemotingRole) {
                    $errors['role_id'] = 'Tidak dapat menurunkan peran satu-satunya Admin aktif di sistem.';
                } elseif (!isset($errors['is_active'])) {
                    $errors['is_active'] = 'Tidak dapat menonaktifkan satu-satunya akun Admin aktif di sistem.';
                }
            }
        }

        if ($errors !== [] || $role === null) {
            $firstMessage = reset($errors);
            throw new ValidationException(
                $errors,
                is_string($firstMessage) ? $firstMessage : 'Data yang dikirim tidak valid.'
            );
        }

        $payload = [
            'role_id' => $role->id,
            'nama_lengkap' => $namaLengkap,
            'username' => $username,
            'email' => $email,
            'is_active' => $isActive,
        ];

        if ($password !== null) {
            $payload['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $this->users->update($id, $payload);
    }

    /**
     * Mengubah status aktif/nonaktif pengguna (toggle) dengan proteksi anti self-lockout.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function toggleActive(int $id, int $actorUserId): bool
    {
        $existing = $this->findUserOrFail($id);
        $newState = !$existing->isActive;

        if (!$newState) {
            if ($id === $actorUserId) {
                throw new ValidationException(
                    ['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'],
                    'Anda tidak dapat menonaktifkan akun Anda sendiri.'
                );
            }

            if ($existing->isAdmin() && $this->users->countActiveAdmins($id) === 0) {
                throw new ValidationException(
                    ['is_active' => 'Tidak dapat menonaktifkan satu-satunya akun Admin aktif di sistem.'],
                    'Tidak dapat menonaktifkan satu-satunya akun Admin aktif di sistem.'
                );
            }
        }

        $this->users->setActive($id, $newState);

        return $newState;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateNamaLengkap(mixed $raw, array &$errors): string
    {
        $nama = trim((string) $raw);

        if ($nama === '') {
            $errors['nama_lengkap'] = 'Nama lengkap wajib diisi.';
        } elseif (mb_strlen($nama, 'UTF-8') > self::MAX_NAME_LENGTH) {
            $errors['nama_lengkap'] = sprintf('Nama lengkap maksimal %d karakter.', self::MAX_NAME_LENGTH);
        }

        return $nama;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateUsername(mixed $raw, ?int $excludeUserId, array &$errors): string
    {
        $username = strtolower(trim((string) $raw));

        if ($username === '') {
            $errors['username'] = 'Username wajib diisi.';
            return $username;
        }

        $len = strlen($username);
        if ($len < self::MIN_USERNAME_LENGTH || $len > self::MAX_USERNAME_LENGTH) {
            $errors['username'] = sprintf(
                'Username harus terdiri dari %d hingga %d karakter.',
                self::MIN_USERNAME_LENGTH,
                self::MAX_USERNAME_LENGTH
            );
            return $username;
        }

        if (preg_match('/^[a-z0-9._-]+$/', $username) !== 1) {
            $errors['username'] = 'Username hanya boleh berisi huruf kecil, angka, titik, garis bawah, atau tanda hubung.';
            return $username;
        }

        if ($this->users->existsByUsername($username, $excludeUserId)) {
            $errors['username'] = 'Username sudah digunakan oleh pengguna lain.';
        }

        return $username;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateEmail(mixed $raw, ?int $excludeUserId, array &$errors): string
    {
        $email = strtolower(trim((string) $raw));

        if ($email === '') {
            $errors['email'] = 'Email wajib diisi.';
            return $email;
        }

        if (mb_strlen($email, 'UTF-8') > self::MAX_EMAIL_LENGTH) {
            $errors['email'] = sprintf('Email maksimal %d karakter.', self::MAX_EMAIL_LENGTH);
            return $email;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format alamat email tidak valid.';
            return $email;
        }

        if ($this->users->existsByEmail($email, $excludeUserId)) {
            $errors['email'] = 'Alamat email sudah digunakan oleh pengguna lain.';
        }

        return $email;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateRole(mixed $rawRoleId, array &$errors): ?Role
    {
        if (!is_numeric($rawRoleId) || (int) $rawRoleId <= 0) {
            $errors['role_id'] = 'Peran pengguna wajib dipilih.';
            return null;
        }

        $role = $this->roles->findById((int) $rawRoleId);
        if ($role === null || !AuthConfig::isValidRole($role->kodeRole)) {
            $errors['role_id'] = 'Peran yang dipilih tidak valid.';
            return null;
        }

        return $role;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validatePassword(
        string $password,
        ?string $confirmation,
        bool $required,
        array &$errors,
    ): ?string {
        if ($password === '') {
            if ($required) {
                $errors['password'] = 'Kata sandi wajib diisi.';
            }

            return null;
        }

        $minLength = $this->authConfig->passwordMinLength;
        if (mb_strlen($password, 'UTF-8') < $minLength) {
            $errors['password'] = sprintf('Kata sandi minimal %d karakter.', $minLength);
            return null;
        }

        if ($confirmation !== null && $password !== $confirmation) {
            $errors['password_confirmation'] = 'Konfirmasi kata sandi tidak cocok.';
            return null;
        }

        return $password;
    }

    private function parseBoolInput(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'on', 'aktif'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'no', 'off', 'nonaktif'], true)) {
                return false;
            }
        }

        return $default;
    }
}
