<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use InvalidArgumentException;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;
use Venom\AldoInventoryManagement\Exceptions\InsufficientStockException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Models\Pemasok;
use Venom\AldoInventoryManagement\Repositories\BarangMasukRepository;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;

/**
 * Layanan bisnis transaksi Barang Masuk multi-item atomik dan pembatalan (void) Admin (M7).
 */
final class BarangMasukService extends AbstractTransactionService
{
    private const MAX_NO_REFERENSI_LENGTH = 100;

    public function __construct(
        TransactionManager $tx,
        private readonly BarangMasukRepository $masukRepo,
        private readonly BarangRepository $barangRepo,
        private readonly PemasokRepository $pemasokRepo,
        ?AppConfig $appConfig = null,
    ) {
        parent::__construct($tx, $appConfig);
    }

    /**
     * @param array{
     *     search?: string,
     *     tanggal_dari?: string|null,
     *     tanggal_sampai?: string|null,
     *     pemasok_id?: int|string|null,
     *     status?: string|null
     * } $filters
     * @return array{
     *     items: list<BarangMasuk>,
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
        string $sort = 'tanggal_masuk',
        string $dir = 'DESC',
    ): array {
        return $this->masukRepo->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @throws NotFoundException
     */
    public function findOrFail(int $id): BarangMasuk
    {
        $transaksi = $this->masukRepo->findByIdWithDetails($id);
        if ($transaksi === null) {
            throw new NotFoundException('Transaksi barang masuk tidak ditemukan.');
        }

        return $transaksi;
    }

    /**
     * @return list<Pemasok>
     */
    public function listActivePemasok(): array
    {
        return $this->pemasokRepo->allActive();
    }

    /**
     * @return list<Barang>
     */
    public function listActiveBarang(): array
    {
        return $this->barangRepo->allActive();
    }

    /**
     * Mencatat transaksi barang masuk multi-item secara atomik dalam satu transaksi PDO.
     *
     * @param array<string, mixed> $header
     * @param array<int|string, mixed> $items
     * @throws ValidationException
     */
    public function create(array $header, array $items, int $userId): int
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('ID petugas pencatat harus lebih dari 0.');
        }

        $errors = [];

        $tanggalMasuk = $this->validateDate($header['tanggal_masuk'] ?? '', 'tanggal_masuk', 'Tanggal masuk', $errors);
        $pemasokId = $this->validatePemasokIdInput($header['pemasok_id'] ?? null, $errors);
        $noReferensi = $this->validateOptionalStringMax(
            $header['no_referensi'] ?? null,
            'no_referensi',
            'Nomor referensi',
            self::MAX_NO_REFERENSI_LENGTH,
            $errors
        );
        $catatan = $this->normalizeOptionalText($header['catatan'] ?? null);
        $normalizedItems = $this->validateAndNormalizeItems($items, $errors);

        if ($errors !== []) {
            throw new ValidationException(
                $errors,
                (string) (reset($errors) ?: 'Data transaksi barang masuk tidak valid.')
            );
        }

        return $this->tx->run(function () use (
            $tanggalMasuk,
            $pemasokId,
            $noReferensi,
            $catatan,
            $normalizedItems,
            $userId
        ): int {
            $pemasok = $this->pemasokRepo->findById($pemasokId);
            if ($pemasok === null) {
                throw new ValidationException(
                    ['pemasok_id' => 'Pemasok yang dipilih tidak ditemukan.'],
                    'Pemasok yang dipilih tidak ditemukan.'
                );
            }

            if (!$pemasok->isActive) {
                throw new ValidationException(
                    ['pemasok_id' => 'Pemasok yang dipilih sedang nonaktif dan tidak dapat digunakan.'],
                    'Pemasok yang dipilih sedang nonaktif dan tidak dapat digunakan.'
                );
            }

            $sortedIds = $this->sortedUniqueBarangIds($normalizedItems);
            $lockedBarang = $this->barangRepo->lockByIdsForUpdate($sortedIds);

            $lockErrors = [];
            foreach ($normalizedItems as $item) {
                $rowKey = $item['row_key'];
                $barangId = $item['barang_id'];
                $barang = $lockedBarang[$barangId] ?? null;

                if ($barang === null) {
                    $lockErrors["items.{$rowKey}.barang_id"] = sprintf('Barang #%d tidak ditemukan.', $barangId);
                    continue;
                }

                if (!$barang->isActive) {
                    $lockErrors["items.{$rowKey}.barang_id"] = sprintf(
                        'Barang "%s" (%s) sedang nonaktif dan tidak dapat ditransaksikan.',
                        $barang->namaBarang,
                        $barang->kodeBarang
                    );
                }
            }

            if ($lockErrors !== []) {
                throw new ValidationException(
                    $lockErrors,
                    (string) (reset($lockErrors) ?: 'Terdapat barang yang tidak valid pada transaksi masuk.')
                );
            }

            $headerId = $this->insertHeaderWithCollisionRetry(function (int $attempt) use (
                $tanggalMasuk,
                $pemasokId,
                $userId,
                $noReferensi,
                $catatan
            ): int {
                $kodeTransaksi = $this->masukRepo->generateKodeTransaksi($tanggalMasuk, $attempt);

                return $this->masukRepo->insertHeader([
                    'kode_transaksi' => $kodeTransaksi,
                    'tanggal_masuk' => $tanggalMasuk,
                    'pemasok_id' => $pemasokId,
                    'user_id' => $userId,
                    'no_referensi' => $noReferensi,
                    'status' => BarangMasuk::STATUS_SELESAI,
                    'catatan' => $catatan,
                ]);
            });

            $detailPayload = array_map(
                static fn (array $item): array => [
                    'barang_id' => $item['barang_id'],
                    'jumlah' => $item['jumlah'],
                    'harga_satuan' => $item['harga_satuan'],
                    'keterangan' => $item['keterangan'],
                ],
                $normalizedItems
            );
            $this->masukRepo->insertDetails($headerId, $detailPayload);

            $sortedItems = $normalizedItems;
            usort(
                $sortedItems,
                static fn (array $a, array $b): int => $a['barang_id'] <=> $b['barang_id']
            );

            foreach ($sortedItems as $item) {
                $incremented = $this->barangRepo->incrementStock($item['barang_id'], $item['jumlah']);
                if (!$incremented) {
                    throw new RuntimeException(
                        sprintf('Gagal menambah stok barang ID #%d.', $item['barang_id'])
                    );
                }
            }

            return $headerId;
        });
    }

    /**
     * Pembatalan (void) transaksi barang masuk oleh Admin dengan validasi anti-stok minus.
     *
     * @throws NotFoundException
     * @throws ValidationException
     * @throws InsufficientStockException
     */
    public function void(int $id, int $adminId, string $alasan): void
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang masuk tidak ditemukan.');
        }

        if ($adminId <= 0) {
            throw new InvalidArgumentException('ID Admin pembatal harus lebih dari 0.');
        }

        $trimmedAlasan = trim($alasan);
        if ($trimmedAlasan === '') {
            throw new ValidationException(
                ['alasan_batal' => 'Alasan pembatalan transaksi wajib diisi.'],
                'Alasan pembatalan transaksi wajib diisi.'
            );
        }

        $this->tx->run(function () use ($id, $adminId, $trimmedAlasan): void {
            $header = $this->masukRepo->lockHeaderForUpdate($id);
            if ($header === null) {
                throw new NotFoundException('Transaksi barang masuk tidak ditemukan.');
            }

            if ($header->status !== BarangMasuk::STATUS_SELESAI) {
                throw new ValidationException(
                    ['status' => 'Transaksi barang masuk sudah dibatalkan sebelumnya.'],
                    'Transaksi barang masuk sudah dibatalkan sebelumnya.'
                );
            }

            $details = $this->masukRepo->findDetailsOrderedByBarangId($id);
            if ($details === []) {
                throw new ValidationException(
                    ['items' => 'Detail transaksi barang masuk tidak ditemukan.'],
                    'Detail transaksi barang masuk tidak ditemukan.'
                );
            }

            $sortedIds = array_values(array_unique(array_map(
                static fn ($detail): int => $detail->barangId,
                $details
            )));
            sort($sortedIds, SORT_NUMERIC);

            $lockedBarang = $this->barangRepo->lockByIdsForUpdate($sortedIds);

            $shortages = [];
            foreach ($details as $detail) {
                $barang = $lockedBarang[$detail->barangId] ?? null;
                $stokSaatIni = $barang?->stok ?? 0;

                if ($barang === null || $stokSaatIni < $detail->jumlah) {
                    $shortages[] = [
                        'barang_id' => $detail->barangId,
                        'kode_barang' => $barang?->kodeBarang ?? $detail->kodeBarang,
                        'nama_barang' => $barang?->namaBarang ?? $detail->namaBarang,
                        'tersedia' => $stokSaatIni,
                        'diminta' => $detail->jumlah,
                    ];
                }
            }

            if ($shortages !== []) {
                throw new InsufficientStockException(
                    $shortages,
                    'Pembatalan barang masuk ditolak karena stok saat ini tidak mencukupi untuk ditarik kembali.'
                );
            }

            foreach ($details as $detail) {
                $decremented = $this->barangRepo->decrementStockGuarded($detail->barangId, $detail->jumlah);
                if (!$decremented) {
                    $barang = $lockedBarang[$detail->barangId] ?? null;

                    throw new InsufficientStockException(
                        [[
                            'barang_id' => $detail->barangId,
                            'kode_barang' => $barang?->kodeBarang ?? $detail->kodeBarang,
                            'nama_barang' => $barang?->namaBarang ?? $detail->namaBarang,
                            'tersedia' => $barang?->stok ?? 0,
                            'diminta' => $detail->jumlah,
                        ]],
                        'Pembatalan barang masuk gagal karena stok barang berubah dan tidak mencukupi.'
                    );
                }
            }

            $voided = $this->masukRepo->markVoided($id, $adminId, $trimmedAlasan, $this->nowTimestamp());
            if (!$voided) {
                throw new ValidationException(
                    ['status' => 'Transaksi barang masuk sudah dibatalkan sebelumnya.'],
                    'Transaksi barang masuk sudah dibatalkan sebelumnya.'
                );
            }
        });
    }

    /**
     * @param array<string, mixed> $errors
     */
    private function validatePemasokIdInput(mixed $raw, array &$errors): int
    {
        if (!is_numeric($raw) || (int) $raw <= 0) {
            $errors['pemasok_id'] = 'Pemasok wajib dipilih.';

            return 0;
        }

        return (int) $raw;
    }

    /**
     * @param array<int|string, mixed> $items
     * @param array<string, mixed> $errors
     * @return list<array{
     *     row_key: string,
     *     barang_id: int,
     *     jumlah: int,
     *     harga_satuan: ?string,
     *     keterangan: ?string
     * }>
     */
    private function validateAndNormalizeItems(array $items, array &$errors): array
    {
        if ($items === []) {
            $errors['items'] = 'Transaksi barang masuk wajib memiliki minimal 1 baris item barang.';

            return [];
        }

        $normalized = [];
        $seenBarangIds = [];

        foreach ($items as $key => $rawItem) {
            $rowKey = (string) $key;
            if (!is_array($rawItem)) {
                $errors["items.{$rowKey}.barang_id"] = 'Format baris item tidak valid.';
                continue;
            }

            $rawBarangId = $rawItem['barang_id'] ?? null;
            $barangId = is_numeric($rawBarangId) && (int) $rawBarangId > 0 ? (int) $rawBarangId : 0;
            if ($barangId <= 0) {
                $errors["items.{$rowKey}.barang_id"] = 'Barang wajib dipilih.';
            } elseif (isset($seenBarangIds[$barangId])) {
                $errors["items.{$rowKey}.barang_id"] = 'Barang yang sama tidak boleh dipilih ganda pada satu transaksi.';
                $errors['items'] ??= 'Terdapat barang ganda pada daftar item transaksi masuk.';
            } else {
                $seenBarangIds[$barangId] = true;
            }

            $jumlah = $this->validatePositiveInt(
                $rawItem['jumlah'] ?? null,
                "items.{$rowKey}.jumlah",
                'Jumlah masuk',
                $errors
            );

            $hargaSatuan = $this->validateOptionalPrice(
                $rawItem['harga_satuan'] ?? null,
                "items.{$rowKey}.harga_satuan",
                $errors
            );

            $keterangan = $this->normalizeOptionalText($rawItem['keterangan'] ?? null);

            $normalized[] = [
                'row_key' => $rowKey,
                'barang_id' => $barangId,
                'jumlah' => $jumlah,
                'harga_satuan' => $hargaSatuan,
                'keterangan' => $keterangan,
            ];
        }

        return $normalized;
    }
}
