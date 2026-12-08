<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Exceptions;

use Throwable;

/**
 * Exception ketika stok barang tidak mencukupi untuk pengeluaran atau pembatalan masuk.
 */
final class InsufficientStockException extends AppException
{
    /**
     * @param list<array{
     *     barang_id: int,
     *     kode_barang: string,
     *     nama_barang: string,
     *     tersedia: int,
     *     diminta: int
     * }> $shortages
     */
    public function __construct(
        private readonly array $shortages = [],
        string $message = 'Stok barang tidak mencukupi untuk memproses transaksi.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 422, ['shortages' => $shortages], 0, $previous);
    }

    /**
     * @return list<array{
     *     barang_id: int,
     *     kode_barang: string,
     *     nama_barang: string,
     *     tersedia: int,
     *     diminta: int
     * }>
     */
    public function shortages(): array
    {
        return $this->shortages;
    }

    /**
     * Mengubah daftar kekurangan stok menjadi pesan terstruktur untuk flash/validasi.
     *
     * @return list<string>
     */
    public function messages(): array
    {
        if ($this->shortages === []) {
            return [$this->getMessage()];
        }

        $result = [];
        foreach ($this->shortages as $item) {
            $result[] = sprintf(
                '%s (%s): stok tersedia %d, diminta %d.',
                $item['nama_barang'],
                $item['kode_barang'],
                $item['tersedia'],
                $item['diminta']
            );
        }

        return $result;
    }
}
