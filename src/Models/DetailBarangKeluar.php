<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO baris detail transaksi barang keluar (`detail_barang_keluar`).
 */
final class DetailBarangKeluar
{
    public function __construct(
        public readonly int $id,
        public readonly int $barangKeluarId,
        public readonly int $barangId,
        public readonly int $jumlah,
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
            barangKeluarId: (int) ($row['barang_keluar_id'] ?? 0),
            barangId: (int) ($row['barang_id'] ?? 0),
            jumlah: (int) ($row['jumlah'] ?? 0),
            keterangan: self::nullableString($row['keterangan'] ?? null),
            createdAt: (string) ($row['created_at'] ?? ''),
            kodeBarang: (string) ($row['kode_barang'] ?? ''),
            namaBarang: (string) ($row['nama_barang'] ?? ''),
            satuan: (string) ($row['satuan'] ?? ''),
            stokSaatIni: (int) ($row['stok_saat_ini'] ?? $row['stok'] ?? 0),
            namaLokasi: (string) ($row['nama_lokasi'] ?? ''),
        );
    }

    /**
     * @return array{
     *     id: int,
     *     barang_keluar_id: int,
     *     barang_id: int,
     *     jumlah: int,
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
            'barang_keluar_id' => $this->barangKeluarId,
            'barang_id' => $this->barangId,
            'jumlah' => $this->jumlah,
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
}
