<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Core\Response;

/**
 * Pengujian unit untuk Response::csvDownload() (UTF-8 BOM & anti CSV Formula Injection).
 */
final class LaporanCsvSanitizerTest extends TestCase
{
    public function testCsvDownloadPrependsUtf8BomAndSetsSafeHeaders(): void
    {
        $response = Response::csvDownload(
            '../../laporan mutasi;2026',
            ['Kode', 'Nama Barang', 'Stok'],
            [
                ['ATK-001', 'Kertas A4 80gr', 25],
            ]
        );

        self::assertSame(200, $response->statusCode());
        self::assertSame('text/csv; charset=UTF-8', $response->header('Content-Type'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertSame(
            'attachment; filename="laporan_mutasi_2026.csv"',
            $response->header('Content-Disposition')
        );
        self::assertStringStartsWith(Response::UTF8_BOM, $response->body());
    }

    public function testCsvDownloadSanitizesDangerousFormulaPrefixes(): void
    {
        $response = Response::csvDownload(
            'laporan.csv',
            ['Kolom', 'Nilai'],
            [
                ['Formula =', '=SUM(A1:A10)'],
                ['Plus +', '+cmd|\' /C calc\'!A0'],
                ['Minus -', '-1+1'],
                ['At @', '@SUM(1+1)*cmd'],
                ['Tab', "\t=1+1"],
                ['CR', "\r=1+1"],
                ['Leading space formula', ' =HYPERLINK("http://evil.example")'],
                ['Normal', 'Laptop Lenovo ThinkPad'],
                ['Angka positif', 150],
            ]
        );

        $bodyWithoutBom = substr($response->body(), strlen(Response::UTF8_BOM));
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $bodyWithoutBom);
        rewind($stream);

        $parsedAll = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $parsedAll[] = $row;
        }
        fclose($stream);

        self::assertCount(10, $parsedAll);
        $parsedRows = array_slice($parsedAll, 1);

        self::assertSame("'=SUM(A1:A10)", $parsedRows[0][1]);
        self::assertSame("'+cmd|' /C calc'!A0", $parsedRows[1][1]);
        self::assertSame("'-1+1", $parsedRows[2][1]);
        self::assertSame("'@SUM(1+1)*cmd", $parsedRows[3][1]);
        self::assertSame("'\t=1+1", $parsedRows[4][1]);
        self::assertSame("'\r=1+1", $parsedRows[5][1]);
        self::assertSame("' =HYPERLINK(\"http://evil.example\")", $parsedRows[6][1]);
        self::assertSame('Laptop Lenovo ThinkPad', $parsedRows[7][1]);
        self::assertSame('150', $parsedRows[8][1]);
    }
}
