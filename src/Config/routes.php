<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Controllers\AuthController;
use Venom\AldoInventoryManagement\Controllers\BarangController;
use Venom\AldoInventoryManagement\Controllers\BarangKeluarController;
use Venom\AldoInventoryManagement\Controllers\BarangMasukController;
use Venom\AldoInventoryManagement\Controllers\DashboardController;
use Venom\AldoInventoryManagement\Controllers\KategoriController;
use Venom\AldoInventoryManagement\Controllers\LaporanController;
use Venom\AldoInventoryManagement\Controllers\LokasiController;
use Venom\AldoInventoryManagement\Controllers\PemasokController;
use Venom\AldoInventoryManagement\Controllers\UserController;
use Venom\AldoInventoryManagement\Core\Router;

/**
 * Definisi rute aplikasi beserta grup middleware autentikasi, CSRF, dan RBAC 3 peran.
 */
return static function (Router $router): void {
    // Rute Publik / Tamu
    $router->group(['middleware' => ['guest']], static function (Router $r): void {
        $r->get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
        $r->post('/login', [AuthController::class, 'login'])->name('auth.attempt')->middleware('csrf');
    });

    // Rute Terautentikasi (Semua 3 Peran: admin, staff_gudang, pimpinan)
    $router->group(['middleware' => ['auth']], static function (Router $r): void {
        // Logout & Profil Sendiri
        $r->post('/logout', [AuthController::class, 'logout'])->name('auth.logout')->middleware('csrf');
        $r->get('/profil', [AuthController::class, 'profile'])->name('profile.show');
        $r->put('/profil/password', [AuthController::class, 'updatePassword'])->name('profile.password')->middleware('csrf');

        // Dashboard
        $r->get('/', [DashboardController::class, 'index'])->name('home');
        $r->get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');

        // Manajemen Pengguna & Peran (Khusus Admin)
        $r->group(['prefix' => '/users', 'middleware' => ['role:admin']], static function (Router $u): void {
            $u->get('/', [UserController::class, 'index'])->name('users.index');
            $u->get('/create', [UserController::class, 'create'])->name('users.create');
            $u->post('/', [UserController::class, 'store'])->name('users.store')->middleware('csrf');
            $u->get('/{id:[0-9]+}/edit', [UserController::class, 'edit'])->name('users.edit');
            $u->put('/{id:[0-9]+}', [UserController::class, 'update'])->name('users.update')->middleware('csrf');
            $u->patch('/{id:[0-9]+}/toggle', [UserController::class, 'toggle'])->name('users.toggle')->middleware('csrf');
        });

        // Master Kategori Barang
        $r->get('/kategori', [KategoriController::class, 'index'])->name('kategori.index');
        $r->group(['prefix' => '/kategori', 'middleware' => ['role:admin']], static function (Router $k): void {
            $k->get('/create', [KategoriController::class, 'create'])->name('kategori.create');
            $k->post('/', [KategoriController::class, 'store'])->name('kategori.store')->middleware('csrf');
            $k->get('/{id:[0-9]+}/edit', [KategoriController::class, 'edit'])->name('kategori.edit');
            $k->put('/{id:[0-9]+}', [KategoriController::class, 'update'])->name('kategori.update')->middleware('csrf');
            $k->patch('/{id:[0-9]+}/toggle', [KategoriController::class, 'toggle'])->name('kategori.toggle')->middleware('csrf');
            $k->delete('/{id:[0-9]+}', [KategoriController::class, 'destroy'])->name('kategori.destroy')->middleware('csrf');
        });

        // Master Lokasi Penyimpanan
        $r->get('/lokasi', [LokasiController::class, 'index'])->name('lokasi.index');
        $r->group(['prefix' => '/lokasi', 'middleware' => ['role:admin']], static function (Router $l): void {
            $l->get('/create', [LokasiController::class, 'create'])->name('lokasi.create');
            $l->post('/', [LokasiController::class, 'store'])->name('lokasi.store')->middleware('csrf');
            $l->get('/{id:[0-9]+}/edit', [LokasiController::class, 'edit'])->name('lokasi.edit');
            $l->put('/{id:[0-9]+}', [LokasiController::class, 'update'])->name('lokasi.update')->middleware('csrf');
            $l->patch('/{id:[0-9]+}/toggle', [LokasiController::class, 'toggle'])->name('lokasi.toggle')->middleware('csrf');
            $l->delete('/{id:[0-9]+}', [LokasiController::class, 'destroy'])->name('lokasi.destroy')->middleware('csrf');
        });

        // Master Pemasok
        $r->get('/pemasok', [PemasokController::class, 'index'])->name('pemasok.index');
        $r->group(['prefix' => '/pemasok', 'middleware' => ['role:admin']], static function (Router $p): void {
            $p->get('/create', [PemasokController::class, 'create'])->name('pemasok.create');
            $p->post('/', [PemasokController::class, 'store'])->name('pemasok.store')->middleware('csrf');
            $p->get('/{id:[0-9]+}/edit', [PemasokController::class, 'edit'])->name('pemasok.edit');
            $p->put('/{id:[0-9]+}', [PemasokController::class, 'update'])->name('pemasok.update')->middleware('csrf');
            $p->patch('/{id:[0-9]+}/toggle', [PemasokController::class, 'toggle'])->name('pemasok.toggle')->middleware('csrf');
            $p->delete('/{id:[0-9]+}', [PemasokController::class, 'destroy'])->name('pemasok.destroy')->middleware('csrf');
        });

        // Master Barang & Aset
        $r->get('/barang', [BarangController::class, 'index'])->name('barang.index');
        $r->group(['prefix' => '/barang', 'middleware' => ['role:admin']], static function (Router $b): void {
            $b->get('/create', [BarangController::class, 'create'])->name('barang.create');
            $b->post('/', [BarangController::class, 'store'])->name('barang.store')->middleware('csrf');
            $b->get('/{id:[0-9]+}/edit', [BarangController::class, 'edit'])->name('barang.edit');
            $b->put('/{id:[0-9]+}', [BarangController::class, 'update'])->name('barang.update')->middleware('csrf');
            $b->patch('/{id:[0-9]+}/toggle', [BarangController::class, 'toggle'])->name('barang.toggle')->middleware('csrf');
            $b->delete('/{id:[0-9]+}', [BarangController::class, 'destroy'])->name('barang.destroy')->middleware('csrf');
        });
        $r->group(['prefix' => '/barang', 'middleware' => ['role:admin,staff_gudang']], static function (Router $b): void {
            $b->get('/{id:[0-9]+}/operasional', [BarangController::class, 'editOperational'])->name('barang.operational.edit');
            $b->patch('/{id:[0-9]+}/operasional', [BarangController::class, 'updateOperational'])->name('barang.operational.update')->middleware('csrf');
        });
        $r->get('/barang/{id:[0-9]+}', [BarangController::class, 'show'])->name('barang.show');

        // Transaksi Barang Masuk
        $r->get('/barang-masuk', [BarangMasukController::class, 'index'])->name('barang_masuk.index');
        $r->group(['prefix' => '/barang-masuk', 'middleware' => ['role:admin,staff_gudang']], static function (Router $bm): void {
            $bm->get('/create', [BarangMasukController::class, 'create'])->name('barang_masuk.create');
            $bm->post('/', [BarangMasukController::class, 'store'])->name('barang_masuk.store')->middleware('csrf');
        });
        $r->get('/barang-masuk/{id:[0-9]+}', [BarangMasukController::class, 'show'])->name('barang_masuk.show');
        $r->get('/barang-masuk/{id:[0-9]+}/print', [BarangMasukController::class, 'print'])->name('barang_masuk.print');
        $r->post('/barang-masuk/{id:[0-9]+}/void', [BarangMasukController::class, 'void'])
            ->name('barang_masuk.void')
            ->middleware(['role:admin', 'csrf']);

        // Transaksi Barang Keluar
        $r->get('/barang-keluar', [BarangKeluarController::class, 'index'])->name('barang_keluar.index');
        $r->group(['prefix' => '/barang-keluar', 'middleware' => ['role:admin,staff_gudang']], static function (Router $bk): void {
            $bk->get('/create', [BarangKeluarController::class, 'create'])->name('barang_keluar.create');
            $bk->post('/', [BarangKeluarController::class, 'store'])->name('barang_keluar.store')->middleware('csrf');
        });
        $r->get('/barang-keluar/{id:[0-9]+}', [BarangKeluarController::class, 'show'])->name('barang_keluar.show');
        $r->get('/barang-keluar/{id:[0-9]+}/print', [BarangKeluarController::class, 'print'])->name('barang_keluar.print');
        $r->post('/barang-keluar/{id:[0-9]+}/void', [BarangKeluarController::class, 'void'])
            ->name('barang_keluar.void')
            ->middleware(['role:admin', 'csrf']);

        // Laporan Operasional (Semua Peran Terautentikasi)
        $r->get('/laporan/mutasi', [LaporanController::class, 'mutasi'])->name('laporan.mutasi');
        $r->get('/laporan/stok', [LaporanController::class, 'stok'])->name('laporan.stok');
        $r->get('/laporan/print', [LaporanController::class, 'print'])->name('laporan.print');

        // Laporan Manajerial & Ekspor CSV (Khusus Admin & Pimpinan)
        $r->group(['prefix' => '/laporan', 'middleware' => ['role:admin,pimpinan']], static function (Router $lap): void {
            $lap->get('/masuk', [LaporanController::class, 'masuk'])->name('laporan.masuk');
            $lap->get('/keluar', [LaporanController::class, 'keluar'])->name('laporan.keluar');
            $lap->get('/aset', [LaporanController::class, 'aset'])->name('laporan.aset');
            $lap->get('/export', [LaporanController::class, 'export'])->name('laporan.export');
        });
    });
};
