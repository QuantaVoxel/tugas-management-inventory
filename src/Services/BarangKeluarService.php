<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use InvalidArgumentException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Core\Database\TransactionManager;
use Venom\AldoInventoryManagement\Exceptions\InsufficientStockException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Repositories\BarangKeluarRepository;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;

/**
 * Layanan bisnis transaksi Barang Keluar multi-item atomik dengan 3 lapis anti-stok negatif & void Admin (M8).
 */
final class BarangKeluarService extends AbstractTransactionService
{
    private const MAX_PENERIMA_LENGTH = 150;

    public function __construct(
        TransactionManager $tx,
        private readonly BarangKeluarRepository $keluarRepo,
        private readonly BarangRepository $barangRepo,
        ?AppConfig $appConfig = null,
    ) {
        parent::__construct($tx, $appConfig);
    }

    /**
     * @param array{
     *     search?: string,
     *     penerima?: string,
     *     tanggal_dari?: string|null,
     *     tanggal_sampai?: string|null,
     *     status?: string|null
     * } $filters
     * @return array{
     *     items: list<BarangKeluar>,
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
        string $sort = 'tanggal_keluar',
        string $dir = 'DESC',
    ): array {
        return $this->keluarRepo->paginate($filters, $page, $perPage, $sort, $dir);
    }

    /**
     * @throws NotFoundException
     */
    public function findOrFail(int $id): BarangKeluar
    {
        $transaksi = $this->keluarRepo->findByIdWithDetails($id);
        if ($transaksi === null) {
            throw new NotFoundException('Transaksi barang keluar tidak ditemukan.');
        }

        return $transaksi;
    }

    /**
     * @return list<Barang>
     */
    public function listActiveBarang(): array
    {
        return $this->barangRepo->allActive();
    }

    /**
     * Mencatat transaksi barang keluar multi-item secara atomik dengan 3 lapis pertahanan anti-stok negatif.
     *
     * @param array<string, mixed> $header
     * @param array<int|string, mixed> $items
     * @throws ValidationException
     * @throws InsufficientStockException
     */
    public function create(array $header, array $items, int $userId): int
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('ID petugas pencatat harus lebih dari 0.');
        }

        $errors = [];

        $tanggalKeluar = $this->validateDate($header['tanggal_keluar'] ?? '', 'tanggal_keluar', 'Tanggal keluar', $errors);
        $penerima = $this->validatePenerima($header['penerima'] ?? '', $errors);
        $catatan = $this->normalizeOptionalText($header['catatan'] ?? null);
        $normalizedItems = $this->validateAndNormalizeItems($items, $errors);

        if ($errors !== []) {
            throw new ValidationException(
                $errors,
                (string) (reset($errors) ?: 'Data transaksi barang keluar tidak valid.')
            );
        }

        return $this->tx->run(function () use (
            $tanggalKeluar,
            $penerima,
            $catatan,
            $normalizedItems,
            $userId
        ): int {
            // Lapis 1: Kunci seluruh baris barang terurut id ASC (anti-deadlock) dan baca stok mutakhir
            $sortedIds = $this->sortedUniqueBarangIds($normalizedItems);
            $lockedBarang = $this->barangRepo->lockByIdsForUpdate($sortedIds);

            $itemErrors = [];
            $shortages = [];

            foreach ($normalizedItems as $item) {
                $rowKey = $item['row_key'];
                $barangId = $item['barang_id'];
                $barang = $lockedBarang[$barangId] ?? null;

                if ($barang === null) {
                    $itemErrors["items.{$rowKey}.barang_id"] = sprintf('Barang #%d tidak ditemukan.', $barangId);
                    continue;
                }

                if (!$barang->isActive) {
                    $itemErrors["items.{$rowKey}.barang_id"] = sprintf(
                        'Barang "%s" (%s) sedang nonaktif dan tidak dapat dikeluarkan.',
                        $barang->namaBarang,
                        $barang->kodeBarang
                    );
                    continue;
                }

                if ($barang->stok < $item['jumlah']) {
                    $shortages[] = [
                        'barang_id' => $barang->id,
                        'kode_barang' => $barang->kodeBarang,
                        'nama_barang' => $barang->namaBarang,
                        'tersedia' => $barang->stok,
                        'diminta' => $item['jumlah'],
                    ];
                }
            }

            if ($itemErrors !== []) {
                throw new ValidationException(
                    $itemErrors,
                    (string) (reset($itemErrors) ?: 'Terdapat barang yang tidak valid pada transaksi keluar.')
                );
            }

            if ($shortages !== []) {
                throw new InsufficientStockException(
                    $shortages,
                    'Stok barang tidak mencukupi untuk memproses transaksi pengeluaran barang.'
                );
            }

            $headerId = $this->insertHeaderWithCollisionRetry(function (int $attempt) use (
                $tanggalKeluar,
                $userId,
                $penerima,
                $catatan
            ): int {
                $kodeTransaksi = $this->keluarRepo->generateKodeTransaksi($tanggalKeluar, $attempt);

                return $this->keluarRepo->insertHeader([
                    'kode_transaksi' => $kodeTransaksi,
                    'tanggal_keluar' => $tanggalKeluar,
                    'user_id' => $userId,
                    'penerima' => $penerima,
                    'status' => BarangKeluar::STATUS_SELESAI,
                    'catatan' => $catatan,
                ]);
            });

            $detailPayload = array_map(
                static fn (array $item): array => [
                    'barang_id' => $item['barang_id'],
                    'jumlah' => $item['jumlah'],
                    'keterangan' => $item['keterangan'],
                ],
                $normalizedItems
            );
            $this->keluarRepo->insertDetails($headerId, $detailPayload);

            // Lapis 2: Pembaruan bersyarat WHERE id = :id AND stok >= :qty + verifikasi rowCount() === 1
            // Lapis 3: Constraint database CHECK (stok >= 0)
            $sortedItems = $normalizedItems;
            usort(
                $sortedItems,
                static fn (array $a, array $b): int => $a['barang_id'] <=> $b['barang_id']
            );

            foreach ($sortedItems as $item) {
                $decremented = $this->barangRepo->decrementStockGuarded($item['barang_id'], $item['jumlah']);
                if (!$decremented) {
                    $barang = $lockedBarang[$item['barang_id']] ?? null;

                    throw new InsufficientStockException(
                        [[
                            'barang_id' => $item['barang_id'],
                            'kode_barang' => $barang?->kodeBarang ?? '',
                            'nama_barang' => $barang?->namaBarang ?? ('Barang #' . $item['barang_id']),
                            'tersedia' => $barang?->stok ?? 0,
                            'diminta' => $item['jumlah'],
                        ]],
                        'Stok barang tidak mencukupi saat pengurangan atomik (transaksi dibatalkan).'
                    );
                }
            }

            return $headerId;
        });
    }

    /**
     * Pembatalan (void) transaksi barang keluar oleh Admin untuk mengembalikan stok secara atomik.
     *
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function void(int $id, int $adminId, string $alasan): void
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang keluar tidak ditemukan.');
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
            $header = $this->keluarRepo->lockHeaderForUpdate($id);
            if ($header === null) {
                throw new NotFoundException('Transaksi barang keluar tidak ditemukan.');
            }

            if ($header->status !== BarangKeluar::STATUS_SELESAI) {
                throw new ValidationException(
                    ['status' => 'Transaksi barang keluar sudah dibatalkan sebelumnya.'],
                    'Transaksi barang keluar sudah dibatalkan sebelumnya.'
                );
            }

            $details = $this->keluarRepo->findDetailsOrderedByBarangId($id);
            if ($details === []) {
                throw new ValidationException(
                    ['items' => 'Detail transaksi barang keluar tidak ditemukan.'],
                    'Detail transaksi barang keluar tidak ditemukan.'
                );
            }

            $sortedIds = array_values(array_unique(array_map(
                static fn ($detail): int => $detail->barangId,
                $details
            )));
            sort($sortedIds, SORT_NUMERIC);

            $lockedBarang = $this->barangRepo->lockByIdsForUpdate($sortedIds);

            foreach ($details as $detail) {
                if (!isset($lockedBarang[$detail->barangId])) {
                    throw new NotFoundException(
                        sprintf('Barang #%d pada detail transaksi keluar tidak ditemukan.', $detail->barangId)
                    );
                }

                $incremented = $this->barangRepo->incrementStock($detail->barangId, $detail->jumlah);
                if (!$incremented) {
                    throw new ValidationException(
                        ['items' => sprintf('Gagal mengembalikan stok barang #%d.', $detail->barangId)],
                        'Gagal mengembalikan stok barang saat pembatalan.'
                    );
                }
            }

            $voided = $this->keluarRepo->markVoided($id, $adminId, $trimmedAlasan, $this->nowTimestamp());
            if (!$voided) {
                throw new ValidationException(
                    ['status' => 'Transaksi barang keluar sudah dibatalkan sebelumnya.'],
                    'Transaksi barang keluar sudah dibatalkan sebelumnya.'
                );
            }
        });
    }

    /**
     * @param array<string, mixed> $errors
     */
    private function validatePenerima(mixed $raw, array &$errors): string
    {
        $penerima = trim((string) ($raw ?? ''));
        if ($penerima === '') {
            $errors['penerima'] = 'Penerima / unit tujuan wajib diisi.';

            return '';
        }

        if (mb_strlen($penerima, 'UTF-8') > self::MAX_PENERIMA_LENGTH) {
            $errors['penerima'] = sprintf('Penerima / unit tujuan maksimal %d karakter.', self::MAX_PENERIMA_LENGTH);
        }

        return $penerima;
    }

    /**
     * @param array<int|string, mixed> $items
     * @param array<string, mixed> $errors
     * @return list<array{
     *     row_key: string,
     *     barang_id: int,
     *     jumlah: int,
     *     keterangan: ?string
     * }>
     */
    private function validateAndNormalizeItems(array $items, array &$errors): array
    {
        if ($items === []) {
            $errors['items'] = 'Transaksi barang keluar wajib memiliki minimal 1 baris item barang.';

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
                $errors['items'] ??= 'Terdapat barang ganda pada daftar item transaksi keluar.';
            } else {
                $seenBarangIds[$barangId] = true;
            }

            $jumlah = $this->validatePositiveInt(
                $rawItem['jumlah'] ?? null,
                "items.{$rowKey}.jumlah",
                'Jumlah keluar',
                $errors
            );

            $keterangan = $this->normalizeOptionalText($rawItem['keterangan'] ?? null);

            $normalized[] = [
                'row_key' => $rowKey,
                'barang_id' => $barangId,
                'jumlah' => $jumlah,
                'keterangan' => $keterangan,
            ];
        }

        return $normalized;
    }
}
