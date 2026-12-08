<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;

/**
 * Layanan bisnis Master Kategori Barang (M3).
 */
final class KategoriBarangService
{
    private const MAX_KODE_LENGTH = 30;
    private const MAX_NAMA_LENGTH = 100;

    public function __construct(
        private readonly KategoriBarangRepository $kategoriRepo,
    ) {
    }

    /**
     * @param array{
     *     search?: string,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<KategoriBarang>,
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
        string $sort = 'nama_kategori',
        string $dir = 'ASC',
    ): array {
        return $this->kategoriRepo->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @return list<KategoriBarang>
     */
    public function listActive(): array
    {
        return $this->kategoriRepo->allActive();
    }

    /**
     * @throws NotFoundException
     */
    public function findOrFail(int $id): KategoriBarang
    {
        $kategori = $this->kategoriRepo->findById($id);
        if ($kategori === null) {
            throw new NotFoundException('Kategori barang tidak ditemukan.');
        }

        return $kategori;
    }

    /**
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public function create(array $input): int
    {
        $errors = [];
        $kode = $this->validateKode($input['kode_kategori'] ?? '', null, $errors);
        $nama = $this->validateNama($input['nama_kategori'] ?? '', null, $errors);
        $deskripsi = $this->normalizeOptionalText($input['deskripsi'] ?? null);
        $isActive = $this->parseBoolInput($input['is_active'] ?? true, true);

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data kategori tidak valid.'));
        }

        return $this->kategoriRepo->create([
            'kode_kategori' => $kode,
            'nama_kategori' => $nama,
            'deskripsi' => $deskripsi,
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

        $kode = $this->validateKode($input['kode_kategori'] ?? '', $id, $errors);
        $nama = $this->validateNama($input['nama_kategori'] ?? '', $id, $errors);
        $deskripsi = $this->normalizeOptionalText($input['deskripsi'] ?? null);
        $isActive = array_key_exists('is_active', $input)
            ? $this->parseBoolInput($input['is_active'], $existing->isActive)
            : $existing->isActive;

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data kategori tidak valid.'));
        }

        $this->kategoriRepo->update($id, [
            'kode_kategori' => $kode,
            'nama_kategori' => $nama,
            'deskripsi' => $deskripsi,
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
        $this->kategoriRepo->setActive($id, $newState);

        return $newState;
    }

    /**
     * Menghapus permanen kategori hanya jika belum digunakan barang; jika sudah terpakai, tolak & arahkan nonaktifkan.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function delete(int $id): void
    {
        $this->findOrFail($id);

        $referencedCount = $this->kategoriRepo->countReferencedBarang($id);
        if ($referencedCount > 0) {
            $message = sprintf(
                'Kategori tidak dapat dihapus permanen karena masih digunakan oleh %d data barang. '
                . 'Silakan nonaktifkan kategori (is_active = false) sebagai gantinya.',
                $referencedCount
            );

            throw new ValidationException(['delete' => $message], $message);
        }

        $this->kategoriRepo->delete($id);
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateKode(mixed $raw, ?int $excludeId, array &$errors): string
    {
        $kode = strtoupper(trim((string) $raw));

        if ($kode === '') {
            $errors['kode_kategori'] = 'Kode kategori wajib diisi.';
            return $kode;
        }

        if (strlen($kode) > self::MAX_KODE_LENGTH) {
            $errors['kode_kategori'] = sprintf('Kode kategori maksimal %d karakter.', self::MAX_KODE_LENGTH);
            return $kode;
        }

        if (preg_match('/^[A-Z0-9._-]+$/', $kode) !== 1) {
            $errors['kode_kategori'] = 'Kode kategori hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
            return $kode;
        }

        if ($this->kategoriRepo->existsByKode($kode, $excludeId)) {
            $errors['kode_kategori'] = 'Kode kategori sudah digunakan.';
        }

        return $kode;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateNama(mixed $raw, ?int $excludeId, array &$errors): string
    {
        $nama = trim((string) $raw);

        if ($nama === '') {
            $errors['nama_kategori'] = 'Nama kategori wajib diisi.';
            return $nama;
        }

        if (mb_strlen($nama, 'UTF-8') > self::MAX_NAMA_LENGTH) {
            $errors['nama_kategori'] = sprintf('Nama kategori maksimal %d karakter.', self::MAX_NAMA_LENGTH);
            return $nama;
        }

        if ($this->kategoriRepo->existsByNama($nama, $excludeId)) {
            $errors['nama_kategori'] = 'Nama kategori sudah digunakan.';
        }

        return $nama;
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
