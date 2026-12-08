<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;

/**
 * Layanan bisnis Master Lokasi Penyimpanan (M4).
 */
final class LokasiService
{
    private const MAX_KODE_LENGTH = 30;
    private const MAX_NAMA_LENGTH = 120;

    public function __construct(
        private readonly LokasiRepository $lokasiRepo,
    ) {
    }

    /**
     * @param array{
     *     search?: string,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<Lokasi>,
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
        string $sort = 'nama_lokasi',
        string $dir = 'ASC',
    ): array {
        return $this->lokasiRepo->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @return list<Lokasi>
     */
    public function listActive(): array
    {
        return $this->lokasiRepo->allActive();
    }

    /**
     * @throws NotFoundException
     */
    public function findOrFail(int $id): Lokasi
    {
        $lokasi = $this->lokasiRepo->findById($id);
        if ($lokasi === null) {
            throw new NotFoundException('Lokasi penyimpanan tidak ditemukan.');
        }

        return $lokasi;
    }

    /**
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public function create(array $input): int
    {
        $errors = [];
        $kode = $this->validateKode($input['kode_lokasi'] ?? '', null, $errors);
        $nama = $this->validateNama($input['nama_lokasi'] ?? '', $errors);
        $keterangan = $this->normalizeOptionalText($input['keterangan'] ?? null);
        $isActive = $this->parseBoolInput($input['is_active'] ?? true, true);

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data lokasi tidak valid.'));
        }

        return $this->lokasiRepo->create([
            'kode_lokasi' => $kode,
            'nama_lokasi' => $nama,
            'keterangan' => $keterangan,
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

        $kode = $this->validateKode($input['kode_lokasi'] ?? '', $id, $errors);
        $nama = $this->validateNama($input['nama_lokasi'] ?? '', $errors);
        $keterangan = $this->normalizeOptionalText($input['keterangan'] ?? null);
        $isActive = array_key_exists('is_active', $input)
            ? $this->parseBoolInput($input['is_active'], $existing->isActive)
            : $existing->isActive;

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data lokasi tidak valid.'));
        }

        $this->lokasiRepo->update($id, [
            'kode_lokasi' => $kode,
            'nama_lokasi' => $nama,
            'keterangan' => $keterangan,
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
        $this->lokasiRepo->setActive($id, $newState);

        return $newState;
    }

    /**
     * Menghapus permanen lokasi hanya jika belum direferensikan barang; jika masih digunakan, tolak & arahkan nonaktifkan.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function delete(int $id): void
    {
        $this->findOrFail($id);

        $referencedCount = $this->lokasiRepo->countReferencedBarang($id);
        if ($referencedCount > 0) {
            $message = sprintf(
                'Lokasi tidak dapat dihapus permanen karena masih digunakan oleh %d data barang. '
                . 'Pindahkan barang terlebih dahulu atau nonaktifkan lokasi (is_active = false).',
                $referencedCount
            );

            throw new ValidationException(['delete' => $message], $message);
        }

        $this->lokasiRepo->delete($id);
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateKode(mixed $raw, ?int $excludeId, array &$errors): string
    {
        $kode = strtoupper(trim((string) $raw));

        if ($kode === '') {
            $errors['kode_lokasi'] = 'Kode lokasi wajib diisi.';
            return $kode;
        }

        if (strlen($kode) > self::MAX_KODE_LENGTH) {
            $errors['kode_lokasi'] = sprintf('Kode lokasi maksimal %d karakter.', self::MAX_KODE_LENGTH);
            return $kode;
        }

        if (preg_match('/^[A-Z0-9._-]+$/', $kode) !== 1) {
            $errors['kode_lokasi'] = 'Kode lokasi hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
            return $kode;
        }

        if ($this->lokasiRepo->existsByKode($kode, $excludeId)) {
            $errors['kode_lokasi'] = 'Kode lokasi sudah digunakan.';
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
            $errors['nama_lokasi'] = 'Nama lokasi wajib diisi.';
            return $nama;
        }

        if (mb_strlen($nama, 'UTF-8') > self::MAX_NAMA_LENGTH) {
            $errors['nama_lokasi'] = sprintf('Nama lokasi maksimal %d karakter.', self::MAX_NAMA_LENGTH);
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
