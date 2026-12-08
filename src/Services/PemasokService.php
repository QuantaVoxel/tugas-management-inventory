<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Pemasok;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;

/**
 * Layanan bisnis Master Pemasok (M5).
 */
final class PemasokService
{
    private const MAX_KODE_LENGTH = 30;
    private const MAX_NAMA_LENGTH = 150;
    private const MAX_PIC_LENGTH = 100;
    private const MAX_TELEPON_LENGTH = 30;
    private const MAX_EMAIL_LENGTH = 150;

    public function __construct(
        private readonly PemasokRepository $pemasokRepo,
    ) {
    }

    /**
     * @param array{
     *     search?: string,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<Pemasok>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function list(
        array $filters = [],
        int $page = 1,
        int $perPage = 10,
        string $sort = 'nama_pemasok',
        string $dir = 'ASC',
    ): array {
        return $this->pemasokRepo->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @return list<Pemasok>
     */
    public function listActive(): array
    {
        return $this->pemasokRepo->allActive();
    }

    /**
     * @throws NotFoundException
     */
    public function findOrFail(int $id): Pemasok
    {
        $pemasok = $this->pemasokRepo->findById($id);
        if ($pemasok === null) {
            throw new NotFoundException('Data pemasok tidak ditemukan.');
        }

        return $pemasok;
    }

    /**
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public function create(array $input): int
    {
        $errors = [];

        $kode = $this->validateKode($input['kode_pemasok'] ?? '', null, $errors);
        $nama = $this->validateNama($input['nama_pemasok'] ?? '', $errors);
        $kontakPic = $this->validateOptionalLength($input['kontak_pic'] ?? null, 'kontak_pic', 'Nama kontak PIC', self::MAX_PIC_LENGTH, $errors);
        $telepon = $this->validateOptionalLength($input['telepon'] ?? null, 'telepon', 'Nomor telepon', self::MAX_TELEPON_LENGTH, $errors);
        $email = $this->validateOptionalEmail($input['email'] ?? null, $errors);
        $alamat = $this->normalizeOptionalText($input['alamat'] ?? null);
        $catatan = $this->normalizeOptionalText($input['catatan'] ?? null);
        $isActive = $this->parseBoolInput($input['is_active'] ?? true, true);

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data pemasok tidak valid.'));
        }

        return $this->pemasokRepo->create([
            'kode_pemasok' => $kode,
            'nama_pemasok' => $nama,
            'kontak_pic' => $kontakPic,
            'telepon' => $telepon,
            'email' => $email,
            'alamat' => $alamat,
            'catatan' => $catatan,
            'is_active' => $isActive,
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function update(int $id, array $input): void
    {
        $existing = $this->findOrFail($id);
        $errors = [];

        $kode = $this->validateKode($input['kode_pemasok'] ?? '', $id, $errors);
        $nama = $this->validateNama($input['nama_pemasok'] ?? '', $errors);
        $kontakPic = $this->validateOptionalLength($input['kontak_pic'] ?? null, 'kontak_pic', 'Nama kontak PIC', self::MAX_PIC_LENGTH, $errors);
        $telepon = $this->validateOptionalLength($input['telepon'] ?? null, 'telepon', 'Nomor telepon', self::MAX_TELEPON_LENGTH, $errors);
        $email = $this->validateOptionalEmail($input['email'] ?? null, $errors);
        $alamat = $this->normalizeOptionalText($input['alamat'] ?? null);
        $catatan = $this->normalizeOptionalText($input['catatan'] ?? null);
        $isActive = array_key_exists('is_active', $input)
            ? $this->parseBoolInput($input['is_active'], $existing->isActive)
            : $existing->isActive;

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data pemasok tidak valid.'));
        }

        $this->pemasokRepo->update($id, [
            'kode_pemasok' => $kode,
            'nama_pemasok' => $nama,
            'kontak_pic' => $kontakPic,
            'telepon' => $telepon,
            'email' => $email,
            'alamat' => $alamat,
            'catatan' => $catatan,
            'is_active' => $isActive,
        ]);
    }

    /**
     * @throws NotFoundException
     */
    public function toggleActive(int $id): bool
    {
        $existing = $this->findOrFail($id);
        $newState = !$existing->isActive;
        $this->pemasokRepo->setActive($id, $newState);

        return $newState;
    }

    /**
     * Menghapus permanen pemasok hanya jika belum tercatat di barang_masuk; jika sudah dipakai, arahkan ke nonaktif.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function delete(int $id): void
    {
        $this->findOrFail($id);

        $referencedCount = $this->pemasokRepo->countReferencedBarangMasuk($id);
        if ($referencedCount > 0) {
            $message = sprintf(
                'Pemasok tidak dapat dihapus permanen karena sudah tercatat pada %d transaksi barang masuk. '
                . 'Silakan nonaktifkan pemasok (is_active = false) agar riwayat pengadaan tetap valid.',
                $referencedCount
            );

            throw new ValidationException(['delete' => $message], $message);
        }

        $this->pemasokRepo->delete($id);
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateKode(mixed $raw, ?int $excludeId, array &$errors): string
    {
        $kode = strtoupper(trim((string) $raw));

        if ($kode === '') {
            $errors['kode_pemasok'] = 'Kode pemasok wajib diisi.';
            return $kode;
        }

        if (strlen($kode) > self::MAX_KODE_LENGTH) {
            $errors['kode_pemasok'] = sprintf('Kode pemasok maksimal %d karakter.', self::MAX_KODE_LENGTH);
            return $kode;
        }

        if (preg_match('/^[A-Z0-9._-]+$/', $kode) !== 1) {
            $errors['kode_pemasok'] = 'Kode pemasok hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
            return $kode;
        }

        if ($this->pemasokRepo->existsByKode($kode, $excludeId)) {
            $errors['kode_pemasok'] = 'Kode pemasok sudah digunakan.';
        }

        return $kode;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateNama(mixed $raw, array &$errors): string
    {
        $nama = trim((string) $raw);

        if ($nama === '') {
            $errors['nama_pemasok'] = 'Nama pemasok wajib diisi.';
            return $nama;
        }

        if (mb_strlen($nama, 'UTF-8') > self::MAX_NAMA_LENGTH) {
            $errors['nama_pemasok'] = sprintf('Nama pemasok maksimal %d karakter.', self::MAX_NAMA_LENGTH);
        }

        return $nama;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateOptionalLength(
        mixed $raw,
        string $field,
        string $label,
        int $maxLength,
        array &$errors,
    ): ?string {
        $value = $this->normalizeOptionalText($raw);
        if ($value === null) {
            return null;
        }

        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $errors[$field] = sprintf('%s maksimal %d karakter.', $label, $maxLength);
        }

        return $value;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateOptionalEmail(mixed $raw, array &$errors): ?string
    {
        $email = $this->normalizeOptionalText($raw);
        if ($email === null) {
            return null;
        }

        $normalized = strtolower($email);
        if (mb_strlen($normalized, 'UTF-8') > self::MAX_EMAIL_LENGTH) {
            $errors['email'] = sprintf('Email pemasok maksimal %d karakter.', self::MAX_EMAIL_LENGTH);
            return $normalized;
        }

        if (filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format email pemasok tidak valid.';
        }

        return $normalized;
    }

    private function normalizeOptionalText(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim((string) $raw);

        return $trimmed !== '' ? $trimmed : null;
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
