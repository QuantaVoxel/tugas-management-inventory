<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;

/**
 * Layanan bisnis Master Barang/Aset & Pemantauan Stok (M6).
 */
final class BarangService
{
    private const MAX_KODE_LENGTH = 50;
    private const MAX_NAMA_LENGTH = 180;
    private const MAX_SATUAN_LENGTH = 30;

    public function __construct(
        private readonly BarangRepository $barangRepo,
        private readonly KategoriBarangRepository $kategoriRepo,
        private readonly LokasiRepository $lokasiRepo,
    ) {
    }

    /**
     * @param array{
     *     search?: string,
     *     status_stok?: string|null,
     *     kategori_id?: int|string|null,
     *     lokasi_id?: int|string|null,
     *     jenis_barang?: string|null,
     *     kondisi?: string|null,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<Barang>,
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
        string $sort = 'nama_barang',
        string $dir = 'ASC',
    ): array {
        return $this->barangRepo->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @return array{semua: int, tersedia: int, menipis: int, habis: int, kritis: int}
     */
    public function stockStatusSummary(?bool $onlyActive = null): array
    {
        return $this->barangRepo->countByStockStatus($onlyActive);
    }

    /**
     * @return list<Barang>
     */
    public function listActive(): array
    {
        return $this->barangRepo->allActive();
    }

    /**
     * @return list<KategoriBarang>
     */
    public function listActiveCategories(): array
    {
        return $this->kategoriRepo->allActive();
    }

    /**
     * @return list<Lokasi>
     */
    public function listActiveLocations(): array
    {
        return $this->lokasiRepo->allActive();
    }

    public function determineStockStatus(int $stok, int $stokMinimum): string
    {
        return Barang::computeStockStatus($stok, $stokMinimum);
    }

    /**
     * @throws NotFoundException
     */
    public function findOrFail(int $id): Barang
    {
        $barang = $this->barangRepo->findById($id);
        if ($barang === null) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        return $barang;
    }

    /**
     * Mengambil profil detail barang beserta kartu riwayat mutasi masuk/keluar terpaginasi.
     *
     * @return array{
     *     barang: Barang,
     *     mutations: array{
     *         items: list<array{
     *             jenis_mutasi: string,
     *             transaksi_id: int,
     *             kode_transaksi: string,
     *             tanggal_transaksi: string,
     *             pihak_terkait: string,
     *             jumlah: int,
     *             harga_satuan: ?string,
     *             status: string,
     *             petugas: string,
     *             keterangan: ?string,
     *             created_at: string
     *         }>,
     *         total: int,
     *         page: int,
     *         per_page: int,
     *         total_pages: int
     *     }
     * }
     * @throws NotFoundException
     */
    public function getDetailWithMutations(int $id, int $page = 1, int $perPage = 10): array
    {
        $barang = $this->findOrFail($id);
        $mutations = $this->barangRepo->getMutationHistory($id, $page, $perPage);

        return [
            'barang' => $barang,
            'mutations' => $mutations,
        ];
    }

    /**
     * Mendaftarkan barang/aset baru (khusus Admin) termasuk stok awal (>= 0).
     *
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public function create(array $input): int
    {
        $errors = [];

        $kode = $this->validateKode($input['kode_barang'] ?? '', null, $errors);
        $nama = $this->validateNama($input['nama_barang'] ?? '', $errors);
        $kategoriId = $this->validateKategoriId($input['kategori_id'] ?? null, null, $errors);
        $lokasiId = $this->validateLokasiId($input['lokasi_id'] ?? null, null, $errors);
        $jenis = $this->validateJenis($input['jenis_barang'] ?? Barang::JENIS_HABIS_PAKAI, $errors);
        $satuan = $this->validateSatuan($input['satuan'] ?? '', $errors);
        $stok = $this->validateNonNegativeInt($input['stok'] ?? 0, 'stok', 'Stok awal', $errors);
        $stokMinimum = $this->validateNonNegativeInt($input['stok_minimum'] ?? 0, 'stok_minimum', 'Stok minimum', $errors);
        $kondisi = $this->validateKondisi($input['kondisi'] ?? Barang::KONDISI_BAIK, $errors);
        $hargaSatuan = $this->validateHargaSatuan($input['harga_satuan'] ?? null, $errors);
        $keterangan = $this->normalizeOptionalText($input['keterangan'] ?? null);
        $isActive = $this->parseBoolInput($input['is_active'] ?? true, true);

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data barang/aset tidak valid.'));
        }

        return $this->barangRepo->create([
            'kategori_id' => $kategoriId,
            'lokasi_id' => $lokasiId,
            'kode_barang' => $kode,
            'nama_barang' => $nama,
            'jenis_barang' => $jenis,
            'satuan' => $satuan,
            'stok' => $stok,
            'stok_minimum' => $stokMinimum,
            'kondisi' => $kondisi,
            'harga_satuan' => $hargaSatuan,
            'keterangan' => $keterangan,
            'is_active' => $isActive,
        ]);
    }

    /**
     * Memperbarui seluruh atribut master barang (khusus Admin) tanpa mengubah saldo stok langsung.
     *
     * @param array<string, mixed> $input
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function update(int $id, array $input): void
    {
        $existing = $this->findOrFail($id);
        $errors = [];

        $kode = $this->validateKode($input['kode_barang'] ?? '', $id, $errors);
        $nama = $this->validateNama($input['nama_barang'] ?? '', $errors);
        $kategoriId = $this->validateKategoriId($input['kategori_id'] ?? null, $existing->kategoriId, $errors);
        $lokasiId = $this->validateLokasiId($input['lokasi_id'] ?? null, $existing->lokasiId, $errors);
        $jenis = $this->validateJenis($input['jenis_barang'] ?? $existing->jenisBarang, $errors);
        $satuan = $this->validateSatuan($input['satuan'] ?? '', $errors);
        $stokMinimum = $this->validateNonNegativeInt($input['stok_minimum'] ?? 0, 'stok_minimum', 'Stok minimum', $errors);
        $kondisi = $this->validateKondisi($input['kondisi'] ?? $existing->kondisi, $errors);
        $hargaSatuan = $this->validateHargaSatuan($input['harga_satuan'] ?? null, $errors);
        $keterangan = $this->normalizeOptionalText($input['keterangan'] ?? null);
        $isActive = array_key_exists('is_active', $input)
            ? $this->parseBoolInput($input['is_active'], $existing->isActive)
            : $existing->isActive;

        if ($errors !== []) {
            throw new ValidationException($errors, (string) (reset($errors) ?: 'Data barang/aset tidak valid.'));
        }

        $this->barangRepo->update($id, [
            'kategori_id' => $kategoriId,
            'lokasi_id' => $lokasiId,
            'kode_barang' => $kode,
            'nama_barang' => $nama,
            'jenis_barang' => $jenis,
            'satuan' => $satuan,
            'stok_minimum' => $stokMinimum,
            'kondisi' => $kondisi,
            'harga_satuan' => $hargaSatuan,
            'keterangan' => $keterangan,
            'is_active' => $isActive,
        ]);
    }

    /**
     * Pembaruan informasi operasional harian (khusus Staff Gudang / Admin):
     * ketat hanya mengubah lokasi_id, kondisi, dan keterangan; menolak/mengabaikan perubahan stok atau stok_minimum.
     *
     * @param array<string, mixed> $input
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function updateOperationalInfo(int $id, array $input): void
    {
        $existing = $this->findOrFail($id);
        $errors = [];

        $lokasiId = $this->validateLokasiId($input['lokasi_id'] ?? null, $existing->lokasiId, $errors);
        $kondisi = $this->validateKondisi($input['kondisi'] ?? $existing->kondisi, $errors);
        $keterangan = $this->normalizeOptionalText($input['keterangan'] ?? null);

        if ($errors !== []) {
            throw new ValidationException(
                $errors,
                (string) (reset($errors) ?: 'Data pembaruan operasional barang tidak valid.')
            );
        }

        $this->barangRepo->updateOperationalInfo($id, [
            'lokasi_id' => $lokasiId,
            'kondisi' => $kondisi,
            'keterangan' => $keterangan,
        ]);
    }

    /**
     * @throws NotFoundException
     */
    public function toggleActive(int $id): bool
    {
        $existing = $this->findOrFail($id);
        $newState = !$existing->isActive;
        $this->barangRepo->setActive($id, $newState);

        return $newState;
    }

    /**
     * Menghapus permanen barang hanya jika belum memiliki riwayat transaksi masuk/keluar.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function delete(int $id): void
    {
        $this->findOrFail($id);

        $refCount = $this->barangRepo->countTransactionReferences($id);
        if ($refCount > 0) {
            $message = sprintf(
                'Barang tidak dapat dihapus permanen karena sudah memiliki %d riwayat transaksi masuk/keluar. '
                . 'Silakan nonaktifkan barang (is_active = false) sebagai gantinya.',
                $refCount
            );

            throw new ValidationException(['delete' => $message], $message);
        }

        $this->barangRepo->delete($id);
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateKode(mixed $raw, ?int $excludeId, array &$errors): string
    {
        $kode = strtoupper(trim((string) $raw));

        if ($kode === '') {
            $errors['kode_barang'] = 'Kode barang / SKU wajib diisi.';
            return $kode;
        }

        if (strlen($kode) > self::MAX_KODE_LENGTH) {
            $errors['kode_barang'] = sprintf('Kode barang / SKU maksimal %d karakter.', self::MAX_KODE_LENGTH);
            return $kode;
        }

        if (preg_match('/^[A-Z0-9._-]+$/', $kode) !== 1) {
            $errors['kode_barang'] = 'Kode barang hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
            return $kode;
        }

        if ($this->barangRepo->existsByKode($kode, $excludeId)) {
            $errors['kode_barang'] = 'Kode barang / SKU sudah digunakan.';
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
            $errors['nama_barang'] = 'Nama barang wajib diisi.';
            return $nama;
        }

        if (mb_strlen($nama, 'UTF-8') > self::MAX_NAMA_LENGTH) {
            $errors['nama_barang'] = sprintf('Nama barang maksimal %d karakter.', self::MAX_NAMA_LENGTH);
        }

        return $nama;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateKategoriId(mixed $raw, ?int $currentKategoriId, array &$errors): int
    {
        if (!is_numeric($raw) || (int) $raw <= 0) {
            $errors['kategori_id'] = 'Kategori barang wajib dipilih.';
            return 0;
        }

        $kategoriId = (int) $raw;
        $kategori = $this->kategoriRepo->findById($kategoriId);
        if ($kategori === null) {
            $errors['kategori_id'] = 'Kategori barang tidak ditemukan.';
            return 0;
        }

        if (!$kategori->isActive && $kategoriId !== $currentKategoriId) {
            $errors['kategori_id'] = 'Kategori barang yang dipilih sedang nonaktif.';
            return 0;
        }

        return $kategoriId;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateLokasiId(mixed $raw, ?int $currentLokasiId, array &$errors): int
    {
        if (!is_numeric($raw) || (int) $raw <= 0) {
            $errors['lokasi_id'] = 'Lokasi penyimpanan wajib dipilih.';
            return 0;
        }

        $lokasiId = (int) $raw;
        $lokasi = $this->lokasiRepo->findById($lokasiId);
        if ($lokasi === null) {
            $errors['lokasi_id'] = 'Lokasi penyimpanan tidak ditemukan.';
            return 0;
        }

        if (!$lokasi->isActive && $lokasiId !== $currentLokasiId) {
            $errors['lokasi_id'] = 'Lokasi penyimpanan yang dipilih sedang nonaktif.';
            return 0;
        }

        return $lokasiId;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateJenis(mixed $raw, array &$errors): string
    {
        $jenis = strtolower(trim((string) $raw));
        if (!in_array($jenis, Barang::JENIS_OPTIONS, true)) {
            $errors['jenis_barang'] = 'Jenis barang harus habis_pakai atau aset.';
            return Barang::JENIS_HABIS_PAKAI;
        }

        return $jenis;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateSatuan(mixed $raw, array &$errors): string
    {
        $satuan = trim((string) $raw);
        if ($satuan === '') {
            $errors['satuan'] = 'Satuan barang wajib diisi.';
            return $satuan;
        }

        if (mb_strlen($satuan, 'UTF-8') > self::MAX_SATUAN_LENGTH) {
            $errors['satuan'] = sprintf('Satuan barang maksimal %d karakter.', self::MAX_SATUAN_LENGTH);
        }

        return $satuan;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateNonNegativeInt(mixed $raw, string $field, string $label, array &$errors): int
    {
        if ($raw === '' || $raw === null) {
            return 0;
        }

        if (is_int($raw)) {
            if ($raw < 0) {
                $errors[$field] = sprintf('%s tidak boleh bernilai negatif.', $label);
                return 0;
            }

            return $raw;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return 0;
            }

            if (preg_match('/^-?\d+$/', $trimmed) !== 1) {
                $errors[$field] = sprintf('%s harus berupa bilangan bulat.', $label);
                return 0;
            }

            $value = (int) $trimmed;
            if ($value < 0) {
                $errors[$field] = sprintf('%s tidak boleh bernilai negatif.', $label);
                return 0;
            }

            return $value;
        }

        $errors[$field] = sprintf('%s harus berupa bilangan bulat.', $label);

        return 0;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateKondisi(mixed $raw, array &$errors): string
    {
        $kondisi = strtolower(trim((string) $raw));
        if (!in_array($kondisi, Barang::KONDISI_OPTIONS, true)) {
            $errors['kondisi'] = 'Kondisi barang tidak valid (pilih: baik, rusak_ringan, rusak_berat, atau dalam_perbaikan).';
            return Barang::KONDISI_BAIK;
        }

        return $kondisi;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateHargaSatuan(mixed $raw, array &$errors): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $trimmed) !== 1) {
            $errors['harga_satuan'] = 'Harga satuan harus berupa angka desimal yang valid.';
            return null;
        }

        if (str_starts_with($trimmed, '-')) {
            $errors['harga_satuan'] = 'Harga satuan tidak boleh bernilai negatif.';
            return null;
        }

        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $trimmed) !== 1) {
            $errors['harga_satuan'] = 'Harga satuan maksimal 13 digit bulat dan 2 angka di belakang koma.';
            return null;
        }

        return number_format((float) $trimmed, 2, '.', '');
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
