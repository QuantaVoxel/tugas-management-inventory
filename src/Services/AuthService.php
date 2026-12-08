<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\SessionManager;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\User;
use Venom\AldoInventoryManagement\Repositories\UserRepository;

/**
 * Layanan autentikasi sesi, login/logout, dan pembaruan kata sandi mandiri.
 */
final class AuthService
{
    public const GENERIC_LOGIN_ERROR = 'Username/email atau kata sandi tidak valid, atau akun Anda sedang dinonaktifkan.';

    /** Hash bcrypt dummy untuk menjaga waktu verifikasi tetap seragam saat akun tidak ditemukan. */
    private const DUMMY_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(
        private readonly UserRepository $users,
        private readonly SessionManager $session,
        private readonly AuthConfig $authConfig = new AuthConfig(),
    ) {
    }

    /**
     * Memverifikasi kredensial login (username atau email) dan membangun sesi terautentikasi.
     *
     * @throws ValidationException
     */
    public function attemptLogin(string $identifier, string $password): User
    {
        $normalizedIdentifier = strtolower(trim($identifier));
        $errors = [];

        if ($normalizedIdentifier === '') {
            $errors['identifier'] = 'Username atau email wajib diisi.';
        }

        if ($password === '') {
            $errors['password'] = 'Kata sandi wajib diisi.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors, 'Username/email dan kata sandi wajib diisi.');
        }

        $user = $this->users->findByUsernameOrEmail($normalizedIdentifier);
        $hashToVerify = $user !== null && $user->passwordHash !== '' ? $user->passwordHash : self::DUMMY_HASH;
        $passwordValid = password_verify($password, $hashToVerify);

        if ($user === null || !$user->isActive || !$passwordValid) {
            throw new ValidationException(
                ['identifier' => self::GENERIC_LOGIN_ERROR],
                self::GENERIC_LOGIN_ERROR,
                401
            );
        }

        if (password_needs_rehash($user->passwordHash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $this->users->updatePasswordHash($user->id, $newHash);
        }

        $this->users->updateLastLoginAt($user->id);

        $this->session->regenerate();
        $this->session->setAuth([
            'user_id' => $user->id,
            'role_kode' => $user->roleKode,
            'role_nama' => $user->roleNama !== '' ? $user->roleNama : AuthConfig::roleLabel($user->roleKode),
            'nama_lengkap' => $user->namaLengkap,
            'username' => $user->username,
        ]);

        return $user;
    }

    public function logout(): void
    {
        $this->session->destroy();
    }

    /**
     * @throws NotFoundException
     */
    public function getProfile(int $userId): User
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw new NotFoundException('Akun pengguna tidak ditemukan.');
        }

        return $user;
    }

    /**
     * Mengubah kata sandi milik pengguna yang sedang login setelah verifikasi sandi lama.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function changeOwnPassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $newPasswordConfirmation,
    ): void {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw new NotFoundException('Akun pengguna tidak ditemukan.');
        }

        $errors = [];

        if ($currentPassword === '') {
            $errors['current_password'] = 'Kata sandi lama wajib diisi.';
        } elseif (!password_verify($currentPassword, $user->passwordHash)) {
            $errors['current_password'] = 'Kata sandi lama tidak sesuai.';
        }

        $minLength = $this->authConfig->passwordMinLength;
        if (mb_strlen($newPassword, 'UTF-8') < $minLength) {
            $errors['new_password'] = sprintf('Kata sandi baru minimal %d karakter.', $minLength);
        } elseif ($currentPassword !== '' && $newPassword === $currentPassword) {
            $errors['new_password'] = 'Kata sandi baru harus berbeda dari kata sandi lama.';
        }

        if ($newPasswordConfirmation === '') {
            $errors['new_password_confirmation'] = 'Konfirmasi kata sandi baru wajib diisi.';
        } elseif ($newPassword !== $newPasswordConfirmation) {
            $errors['new_password_confirmation'] = 'Konfirmasi kata sandi baru tidak cocok.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors, 'Gagal memperbarui kata sandi. Periksa kembali isian Anda.');
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->users->updatePasswordHash($user->id, $newHash);
        $this->session->regenerate();
    }
}
