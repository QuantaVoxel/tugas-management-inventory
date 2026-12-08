<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO baris detail transaksi barang masuk (`detail_barang_masuk`).
 */
final class DetailBarangMasuk
{
    public function __construct(
        public readonly int $id,
        public readonly int $barangMasukId,
        public readonly int $barangId,
        public readonly int $jumlah,
        public readonly ?string $hargaSatuan = null,
        public readonly ?string $keterangan = null,
        public readonly string $createdAt = '',
        public readonly string $kodeBarang = '',
        public readonly string $namaBarang = '',
        public readonly string $satuan = '',
        public readonly int $stokSaatIni = 0,
        public readonly string $namaLokasi = '',
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            barangMasukId: (int) ($row['barang_masuk_id'] ?? 0),
            barangId: (int) ($row['barang_id'] ?? 0),
            jumlah: (int) ($row['jumlah'] ?? 0),
            hargaSatuan: self::normalizeDecimal($row['harga_satuan'] ?? null),
            keterangan: self::nullableString($row['keterangan'] ?? null),
            createdAt: (string) ($row['created_at'] ?? ''),
            kodeBarang: (string) ($row['kode_barang'] ?? ''),
            namaBarang: (string) ($row['nama_barang'] ?? ''),
            satuan: (string) ($row['satuan'] ?? ''),
            stokSaatIni: (int) ($row['stok_saat_ini'] ?? $row['stok'] ?? 0),
            namaLokasi: (string) ($row['nama_lokasi'] ?? ''),
        );
    }

    public function subtotal(): ?string
    {
        if ($this->hargaSatuan === null) {
            return null;
        }

        return number_format(((float) $this->hargaSatuan) * $this->jumlah, 2, '.', '');
    }

    /**
     * @return array{
     *     id: int,
     *     barang_masuk_id: int,
     *     barang_id: int,
     *     jumlah: int,
     *     harga_satuan: ?string,
     *     subtotal: ?string,
     *     keterangan: ?string,
     *     created_at: string,
     *     kode_barang: string,
     *     nama_barang: string,
     *     satuan: string,
     *     stok_saat_ini: int,
     *     nama_lokasi: string
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'barang_masuk_id' => $this->barangMasukId,
            'barang_id' => $this->barangId,
            'jumlah' => $this->jumlah,
            'harga_satuan' => $this->hargaSatuan,
            'subtotal' => $this->subtotal(),
            'keterangan' => $this->keterangan,
            'created_at' => $this->createdAt,
            'kode_barang' => $this->kodeBarang,
            'nama_barang' => $this->namaBarang,
            'satuan' => $this->satuan,
            'stok_saat_ini' => $this->stokSaatIni,
            'nama_lokasi' => $this->namaLokasi,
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

    private static function normalizeDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        return (string) $value;
    }
}
