<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Models\Pemasok;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;
use Venom\AldoInventoryManagement\Services\KategoriBarangService;
use Venom\AldoInventoryManagement\Services\LokasiService;
use Venom\AldoInventoryManagement\Services\PemasokService;

/**
 * Pengujian unit Service Master Data: Kategori (M3), Lokasi (M4), dan Pemasok (M5).
 */
final class MasterDataServiceTest extends TestCase
{
    public function testKategoriServiceNormalizesCodeValidatesUniquenessAndBlocksReferencedDelete(): void
    {
        /** @var KategoriBarangRepository&MockObject $repo */
        $repo = $this->createMock(KategoriBarangRepository::class);
        $service = new KategoriBarangService($repo);

        $repo->expects(self::once())->method('existsByKode')->with('KAT-IT', null)->willReturn(false);
        $repo->expects(self::once())->method('existsByNama')->with('Perangkat IT', null)->willReturn(false);
        $repo->expects(self::once())->method('create')
            ->with(self::callback(static function (array $payload): bool {
                self::assertSame('KAT-IT', $payload['kode_kategori']);
                self::assertSame('Perangkat IT', $payload['nama_kategori']);
                self::assertTrue($payload['is_active']);

                return true;
            }))
            ->willReturn(3);

        self::assertSame(3, $service->create([
            'kode_kategori' => ' kat-it ',
            'nama_kategori' => ' Perangkat IT ',
        ]));

        // Anti-hard delete jika dipakai barang
        $repo->method('findById')->with(3)->willReturn(
            new KategoriBarang(id: 3, kodeKategori: 'KAT-IT', namaKategori: 'Perangkat IT', isActive: true)
        );
        $repo->expects(self::once())->method('countReferencedBarang')->with(3)->willReturn(2);
        $repo->expects(self::never())->method('delete');

        try {
            $service->delete(3);
            self::fail('Seharusnya menolak hard delete kategori yang direferensikan barang.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('delete', $exception->errors());
        }
    }

    public function testLokasiServiceNormalizesCodeAndRejectsReferencedDelete(): void
    {
        /** @var LokasiRepository&MockObject $repo */
        $repo = $this->createMock(LokasiRepository::class);
        $service = new LokasiService($repo);

        $repo->expects(self::once())->method('existsByKode')->with('RAK-B02', null)->willReturn(false);
        $repo->expects(self::once())->method('create')->willReturn(5);

        self::assertSame(5, $service->create([
            'kode_lokasi' => ' rak-b02 ',
            'nama_lokasi' => 'Rak B02',
            'keterangan' => 'Gudang B Lantai 1',
        ]));

        $repo->method('findById')->with(5)->willReturn(
            new Lokasi(id: 5, kodeLokasi: 'RAK-B02', namaLokasi: 'Rak B02', isActive: true)
        );
        $repo->expects(self::once())->method('countReferencedBarang')->with(5)->willReturn(1);
        $repo->expects(self::never())->method('delete');

        $this->expectException(ValidationException::class);
        $service->delete(5);
    }

    public function testPemasokServiceValidatesEmailFormatAndRejectsReferencedDelete(): void
    {
        /** @var PemasokRepository&MockObject $repo */
        $repo = $this->createMock(PemasokRepository::class);
        $service = new PemasokService($repo);

        $repo->method('existsByKode')->willReturn(false);
        $repo->expects(self::never())->method('create');

        try {
            $service->create([
                'kode_pemasok' => 'sup-99',
                'nama_pemasok' => 'PT Uji Coba',
                'email' => 'email-bukan-valid',
            ]);
            self::fail('Seharusnya menolak format email pemasok yang tidak valid.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('email', $exception->errors());
        }

        // Email kosong diperbolehkan (opsional), dan relasi barang_masuk memblokir hard delete
        $repo2 = $this->createMock(PemasokRepository::class);
        $service2 = new PemasokService($repo2);
        $repo2->method('existsByKode')->with('SUP-99', null)->willReturn(false);
        $repo2->expects(self::once())->method('create')
            ->with(self::callback(static function (array $payload): bool {
                self::assertSame('SUP-99', $payload['kode_pemasok']);
                self::assertNull($payload['email']);

                return true;
            }))
            ->willReturn(7);

        self::assertSame(7, $service2->create([
            'kode_pemasok' => 'sup-99',
            'nama_pemasok' => 'PT Tanpa Email',
            'email' => '   ',
        ]));

        $repo2->method('findById')->with(7)->willReturn(
            new Pemasok(id: 7, kodePemasok: 'SUP-99', namaPemasok: 'PT Tanpa Email', isActive: true)
        );
        $repo2->expects(self::once())->method('countReferencedBarangMasuk')->with(7)->willReturn(3);
        $repo2->expects(self::never())->method('delete');

        $this->expectException(ValidationException::class);
        $service2->delete(7);
    }
}
