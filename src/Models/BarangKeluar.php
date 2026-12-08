<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO header transaksi barang keluar (`barang_keluar`) beserta daftar detail item.
 */
final class BarangKeluar
{
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_DIBATALKAN = 'dibatalkan';

    /** @var list<string> */
    public const STATUS_OPTIONS = [
        self::STATUS_SELESAI,
        self::STATUS_DIBATALKAN,
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_SELESAI => 'Selesai',
        self::STATUS_DIBATALKAN => 'Dibatalkan',
    ];

    /**
     * @param list<DetailBarangKeluar> $details
     */
    public function __construct(
        public readonly int $id,
        public readonly string $kodeTransaksi,
        public readonly string $tanggalKeluar,
        public readonly int $userId,
        public readonly string $penerima,
        public readonly string $status = self::STATUS_SELESAI,
        public readonly ?string $catatan = null,
        public readonly ?int $dibatalkanOleh = null,
        public readonly ?string $dibatalkanPada = null,
        public readonly ?string $alasanBatal = null,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly string $petugasNama = '',
        public readonly ?string $dibatalkanOlehNama = null,
        public readonly int $totalItems = 0,
        public readonly int $totalUnit = 0,
        public readonly array $details = [],
    ) {
    }

    public static function statusLabelFor(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<DetailBarangKeluar> $details
     */
    public static function fromArray(array $row, array $details = []): self
    {
        $totalItems = isset($row['total_items']) ? (int) $row['total_items'] : count($details);
        $totalUnit = isset($row['total_unit'])
            ? (int) $row['total_unit']
            : array_sum(array_map(static fn (DetailBarangKeluar $d): int => $d->jumlah, $details));

        return new self(
            id: (int) ($row['id'] ?? 0),
            kodeTransaksi: (string) ($row['kode_transaksi'] ?? ''),
            tanggalKeluar: (string) ($row['tanggal_keluar'] ?? ''),
            userId: (int) ($row['user_id'] ?? 0),
            penerima: (string) ($row['penerima'] ?? ''),
            status: (string) ($row['status'] ?? self::STATUS_SELESAI),
            catatan: self::nullableString($row['catatan'] ?? null),
            dibatalkanOleh: isset($row['dibatalkan_oleh']) && $row['dibatalkan_oleh'] !== ''
                ? (int) $row['dibatalkan_oleh']
                : null,
            dibatalkanPada: self::nullableString($row['dibatalkan_pada'] ?? null),
            alasanBatal: self::nullableString($row['alasan_batal'] ?? null),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            petugasNama: (string) ($row['petugas_nama'] ?? ''),
            dibatalkanOlehNama: self::nullableString($row['dibatalkan_oleh_nama'] ?? null),
            totalItems: $totalItems,
            totalUnit: $totalUnit,
            details: $details,
        );
    }

    /**
     * @param list<DetailBarangKeluar> $details
     */
    public function withDetails(array $details): self
    {
        $totalUnit = 0;
        foreach ($details as $detail) {
            $totalUnit += $detail->jumlah;
        }

        return new self(
            id: $this->id,
            kodeTransaksi: $this->kodeTransaksi,
            tanggalKeluar: $this->tanggalKeluar,
            userId: $this->userId,
            penerima: $this->penerima,
            status: $this->status,
            catatan: $this->catatan,
            dibatalkanOleh: $this->dibatalkanOleh,
            dibatalkanPada: $this->dibatalkanPada,
            alasanBatal: $this->alasanBatal,
            createdAt: $this->createdAt,
            updatedAt: $this->updatedAt,
            petugasNama: $this->petugasNama,
            dibatalkanOlehNama: $this->dibatalkanOlehNama,
            totalItems: count($details),
            totalUnit: $totalUnit,
            details: $details,
        );
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_SELESAI;
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_DIBATALKAN;
    }

    public function statusLabel(): string
    {
        return self::statusLabelFor($this->status);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kode_transaksi' => $this->kodeTransaksi,
            'tanggal_keluar' => $this->tanggalKeluar,
            'user_id' => $this->userId,
            'penerima' => $this->penerima,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'catatan' => $this->catatan,
            'dibatalkan_oleh' => $this->dibatalkanOleh,
            'dibatalkan_pada' => $this->dibatalkanPada,
            'alasan_batal' => $this->alasanBatal,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'petugas_nama' => $this->petugasNama,
            'dibatalkan_oleh_nama' => $this->dibatalkanOlehNama,
            'total_items' => $this->totalItems,
            'total_unit' => $this->totalUnit,
            'details' => array_map(
                static fn (DetailBarangKeluar $detail): array => $detail->toArray(),
                $this->details
            ),
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
