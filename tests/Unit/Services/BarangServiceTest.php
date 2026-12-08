<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;
use Venom\AldoInventoryManagement\Services\BarangService;

/**
 * Pengujian unit BarangService: status stok otomatis, validasi domain, pembatasan updateOperationalInfo, dan anti-hard delete.
 */
final class BarangServiceTest extends TestCase
{
    private BarangRepository&MockObject $barangRepo;
    private KategoriBarangRepository&MockObject $kategoriRepo;
    private LokasiRepository&MockObject $lokasiRepo;
    private BarangService $service;

    protected function setUp(): void
    {
        $this->barangRepo = $this->createMock(BarangRepository::class);
        $this->kategoriRepo = $this->createMock(KategoriBarangRepository::class);
        $this->lokasiRepo = $this->createMock(LokasiRepository::class);

        $this->service = new BarangService(
            $this->barangRepo,
            $this->kategoriRepo,
            $this->lokasiRepo,
        );
    }

    public function testAutomaticStockStatusClassification(): void
    {
        self::assertSame(Barang::STATUS_STOK_HABIS, Barang::computeStockStatus(0, 10));
        self::assertSame(Barang::STATUS_STOK_HABIS, Barang::computeStockStatus(0, 0));
        self::assertSame(Barang::STATUS_STOK_MENIPIS, Barang::computeStockStatus(1, 5));
        self::assertSame(Barang::STATUS_STOK_MENIPIS, Barang::computeStockStatus(5, 5));
        self::assertSame(Barang::STATUS_STOK_TERSEDIA, Barang::computeStockStatus(6, 5));
        self::assertSame(Barang::STATUS_STOK_TERSEDIA, $this->service->determineStockStatus(15, 3));

        $habis = $this->makeBarang(stok: 0, stokMinimum: 5);
        self::assertSame('habis', $habis->stockStatus());
        self::assertSame('Habis', $habis->stockStatusLabel());
        self::assertTrue($habis->isCriticalStock());

        $menipis = $this->makeBarang(stok: 5, stokMinimum: 5);
        self::assertSame('menipis', $menipis->stockStatus());
        self::assertSame('Menipis', $menipis->stockStatusLabel());
        self::assertTrue($menipis->isCriticalStock());

        $tersedia = $this->makeBarang(stok: 6, stokMinimum: 5);
        self::assertSame('tersedia', $tersedia->stockStatus());
        self::assertSame('Tersedia', $tersedia->stockStatusLabel());
        self::assertFalse($tersedia->isCriticalStock());
    }

    public function testCreateBarangNormalizesSkuAndValidatesDomainRules(): void
    {
        $kategori = new KategoriBarang(id: 1, kodeKategori: 'KAT-ATK', namaKategori: 'ATK', isActive: true);
        $lokasi = new Lokasi(id: 2, kodeLokasi: 'GDG-A-R01', namaLokasi: 'Rak A01', isActive: true);

        $this->barangRepo->expects(self::once())
            ->method('existsByKode')
            ->with('BRG-ATK-009', null)
            ->willReturn(false);
        $this->kategoriRepo->expects(self::once())->method('findById')->with(1)->willReturn($kategori);
        $this->lokasiRepo->expects(self::once())->method('findById')->with(2)->willReturn($lokasi);

        $this->barangRepo->expects(self::once())
            ->method('create')
            ->with(self::callback(static function (array $payload): bool {
                self::assertSame('BRG-ATK-009', $payload['kode_barang']);
                self::assertSame('Kertas HVS A4', $payload['nama_barang']);
                self::assertSame(1, $payload['kategori_id']);
                self::assertSame(2, $payload['lokasi_id']);
                self::assertSame('habis_pakai', $payload['jenis_barang']);
                self::assertSame('rim', $payload['satuan']);
                self::assertSame(25, $payload['stok']);
                self::assertSame(5, $payload['stok_minimum']);
                self::assertSame('baik', $payload['kondisi']);
                self::assertSame('58000.00', $payload['harga_satuan']);
                self::assertTrue($payload['is_active']);

                return true;
            }))
            ->willReturn(10);

        $id = $this->service->create([
            'kode_barang' => '  brg-atk-009 ',
            'nama_barang' => '  Kertas HVS A4  ',
            'kategori_id' => '1',
            'lokasi_id' => '2',
            'jenis_barang' => 'habis_pakai',
            'satuan' => ' rim ',
            'stok' => '25',
            'stok_minimum' => '5',
            'kondisi' => 'baik',
            'harga_satuan' => '58000',
            'is_active' => '1',
        ]);

        self::assertSame(10, $id);
    }

    public function testCreateBarangRejectsInvalidNumbersEnumsAndInactiveRelations(): void
    {
        $inactiveKat = new KategoriBarang(id: 1, kodeKategori: 'KAT-OLD', namaKategori: 'Lama', isActive: false);
        $this->barangRepo->method('existsByKode')->willReturn(true);
        $this->kategoriRepo->method('findById')->with(1)->willReturn($inactiveKat);
        $this->lokasiRepo->method('findById')->with(99)->willReturn(null);
        $this->barangRepo->expects(self::never())->method('create');

        try {
            $this->service->create([
                'kode_barang' => 'BRG-DUP',
                'nama_barang' => '',
                'kategori_id' => 1,
                'lokasi_id' => 99,
                'jenis_barang' => 'elektronik',
                'satuan' => '',
                'stok' => -5,
                'stok_minimum' => -1,
                'kondisi' => 'hilang',
                'harga_satuan' => '-1000',
            ]);
            self::fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            self::assertArrayHasKey('kode_barang', $errors);
            self::assertArrayHasKey('nama_barang', $errors);
            self::assertArrayHasKey('kategori_id', $errors);
            self::assertArrayHasKey('lokasi_id', $errors);
            self::assertArrayHasKey('jenis_barang', $errors);
            self::assertArrayHasKey('satuan', $errors);
            self::assertArrayHasKey('stok', $errors);
            self::assertArrayHasKey('stok_minimum', $errors);
            self::assertArrayHasKey('kondisi', $errors);
            self::assertArrayHasKey('harga_satuan', $errors);
        }
    }

    public function testUpdateOperationalInfoStrictlyUpdatesLocationConditionAndNotesWithoutTouchingStock(): void
    {
        $existing = $this->makeBarang(stok: 12, stokMinimum: 3, lokasiId: 1);
        $targetLokasi = new Lokasi(id: 3, kodeLokasi: 'R-IT-01', namaLokasi: 'Ruang IT', isActive: true);

        $this->barangRepo->method('findById')->with(1)->willReturn($existing);
        $this->lokasiRepo->method('findById')->with(3)->willReturn($targetLokasi);

        $this->barangRepo->expects(self::once())
            ->method('updateOperationalInfo')
            ->with(1, self::callback(static function (array $payload): bool {
                self::assertSame(['lokasi_id', 'kondisi', 'keterangan'], array_keys($payload));
                self::assertSame(3, $payload['lokasi_id']);
                self::assertSame(Barang::KONDISI_RUSAK_RINGAN, $payload['kondisi']);
                self::assertSame('Dipindahkan ke ruang IT untuk pengecekan.', $payload['keterangan']);
                self::assertArrayNotHasKey('stok', $payload);
                self::assertArrayNotHasKey('stok_minimum', $payload);

                return true;
            }))
            ->willReturn(true);

        $this->barangRepo->expects(self::never())->method('update');
        $this->barangRepo->expects(self::never())->method('incrementStock');
        $this->barangRepo->expects(self::never())->method('decrementStockGuarded');

        // Simulasi input dengan mencoba menyusupkan stok dan stok_minimum
        $this->service->updateOperationalInfo(1, [
            'lokasi_id' => '3',
            'kondisi' => Barang::KONDISI_RUSAK_RINGAN,
            'keterangan' => '  Dipindahkan ke ruang IT untuk pengecekan. ',
            'stok' => 999,
            'stok_minimum' => 100,
        ]);
    }

    public function testUpdateOperationalInfoValidatesLokasiAndKondisi(): void
    {
        $existing = $this->makeBarang(stok: 12, stokMinimum: 3, lokasiId: 1);
        $inactiveLokasi = new Lokasi(id: 4, kodeLokasi: 'GDG-OLD', namaLokasi: 'Gudang Lama', isActive: false);

        $this->barangRepo->method('findById')->with(1)->willReturn($existing);
        $this->lokasiRepo->method('findById')->with(4)->willReturn($inactiveLokasi);
        $this->barangRepo->expects(self::never())->method('updateOperationalInfo');

        try {
            $this->service->updateOperationalInfo(1, [
                'lokasi_id' => 4,
                'kondisi' => 'kondisi_tidak_sah',
                'keterangan' => 'Catatan',
            ]);
            self::fail('Seharusnya menolak lokasi nonaktif dan kondisi invalid.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            self::assertArrayHasKey('lokasi_id', $errors);
            self::assertArrayHasKey('kondisi', $errors);
        }
    }

    public function testDeleteRejectsItemWithTransactionHistoryAndAllowsUnreferencedItem(): void
    {
        $barang = $this->makeBarang(stok: 5, stokMinimum: 2);
        $this->barangRepo->method('findById')->with(1)->willReturn($barang);

        $this->barangRepo->expects(self::exactly(2))
            ->method('countTransactionReferences')
            ->with(1)
            ->willReturnOnConsecutiveCalls(4, 0);

        $this->barangRepo->expects(self::once())
            ->method('delete')
            ->with(1)
            ->willReturn(true);

        try {
            $this->service->delete(1);
            self::fail('Seharusnya menolak hard delete barang yang memiliki riwayat transaksi.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('delete', $exception->errors());
            self::assertStringContainsString('nonaktifkan', strtolower($exception->getMessage()));
        }

        // Ketika referensi 0, hapus permanen diizinkan
        $this->service->delete(1);
    }

    public function testFindOrFailThrowsNotFoundWhenMissing(): void
    {
        $this->barangRepo->method('findById')->with(404)->willReturn(null);

        $this->expectException(NotFoundException::class);
        $this->service->findOrFail(404);
    }

    private function makeBarang(int $stok, int $stokMinimum, int $lokasiId = 1): Barang
    {
        return new Barang(
            id: 1,
            kategoriId: 1,
            lokasiId: $lokasiId,
            kodeBarang: 'BRG-TEST-001',
            namaBarang: 'Barang Uji',
            jenisBarang: Barang::JENIS_ASET,
            satuan: 'unit',
            stok: $stok,
            stokMinimum: $stokMinimum,
            kondisi: Barang::KONDISI_BAIK,
            hargaSatuan: '100000.00',
            isActive: true,
        );
    }
}
