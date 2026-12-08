# Arsitektur Sistem (`ARCHITECTURE.md`) — Sistem Manajemen Inventaris Barang

**Versi Dokumen:** 1.0  
**Status:** Disetujui sebagai Acuan Implementasi Kode & Panduan Desain UI/UX (`DESIGN.md`)  
**Proyek:** `aldo_inventory_management` (`Venom\AldoInventoryManagement\`)  
**Tumpukan Teknologi:** PHP 8.2+ Native MVC + PDO (`pgsql` Utama & `mysql` 8+ Kompatibel Penuh)  
**Acuan Terkait:** [`PRD.md`](PRD.md) · [`DATABASE_SCHEME.md`](DATABASE_SCHEME.md) · [`composer.json`](composer.json)

---

## Daftar Isi

1. [Gambaran Umum Arsitektur & Alur Permintaan](#1-gambaran-umum-arsitektur--alur-permintaan)
2. [Struktur Direktori Proyek & Pemetaan PSR-4](#2-struktur-direktori-proyek--pemetaan-psr-4)
3. [Rincian Komponen MVC Kustom](#3-rincian-komponen-mvc-kustom)
4. [Desain Lapisan Database Dinamis PostgreSQL & MySQL](#4-desain-lapisan-database-dinamis-postgresql--mysql)
5. [Desain Lapisan Bisnis (Service Layer) & Transaksi Atomik](#5-desain-lapisan-bisnis-service-layer--transaksi-atomik)
6. [Arsitektur Autentikasi, Sesi, dan Otorisasi RBAC (3 Peran)](#6-arsitektur-autentikasi-sesi-dan-otorisasi-rbac-3-peran)
7. [Arsitektur Keamanan Menyeluruh](#7-arsitektur-keamanan-menyeluruh)
8. [Strategi Pengujian & Panduan Deployment Dasar](#8-strategi-pengujian--panduan-deployment-dasar)

---

## 1. Gambaran Umum Arsitektur & Alur Permintaan

**Sistem Manajemen Inventaris Barang** dirancang menggunakan pola **PHP 8.2+ Native MVC berlapis (Layered MVC)** dengan ketergantungan eksternal seminimal mungkin. Seluruh kode aplikasi berada di bawah namespace PSR-4 `Venom\AldoInventoryManagement\` pada direktori `src/` sesuai [`composer.json`](composer.json).

### 1.1 Prinsip Arsitektur Utama

1. **Tanpa Framework Berat (*Lightweight Native MVC*):** Seluruh siklus HTTP (Front Controller, Router, Middleware, Controller, View Engine, Session/Flash) ditulis secara eksplisit di `src/Core/` sehingga ringan, transparan, mudah diaudit, dan bebas *magic* tersembunyi.
2. **Paket Composer Minimal:** Hanya mengandalkan `vlucas/phpdotenv` untuk pembacaan konfigurasi `.env` pada runtime produksi, serta `phpunit/phpunit` pada `require-dev` untuk pengujian otomatis.
3. **Pemisahan Tanggung Jawab Ketat (*Thin Controller, Rich Service, Pure Repository*):**
   - **Controller** hanya menangani parsing `Request`, memanggil `Service`, menyiapkan data tampilan, dan mengembalikan `Response` (HTML view, redirect + flash, atau unduhan CSV). Tidak boleh ada query SQL atau logika bisnis transaksi di Controller.
   - **Service** mengorkestrasi aturan bisnis, validasi domain, batas wewenang operasional, dan **transaksi database atomik (`BEGIN`/`COMMIT`/`ROLLBACK`)**.
   - **Repository** membungkus seluruh query **PDO Prepared Statements** untuk 10 tabel inti (`roles`, `users`, `kategori_barang`, `lokasi`, `pemasok`, `barang`, `barang_masuk`, `detail_barang_masuk`, `barang_keluar`, `detail_barang_keluar`) beserta adapter dialek PgSQL/MySQL.
4. **PostgreSQL-First, Dual-Driver Portable:** Aplikasi berjalan identik pada **PostgreSQL 15+** (`DB_DRIVER=pgsql`) sebagai target utama maupun **MySQL 8.0.16+** (`DB_DRIVER=mysql`) tanpa mengubah satu baris pun di Controller, Service, ataupun View.
5. **Audit-Safe & Fail-Closed:** Mutasi stok selalu atomik dengan penguncian baris (`SELECT ... FOR UPDATE`), otorisasi RBAC ditegakkan di sisi server via Middleware, dan semua permintaan mutasi wajib melewati validasi token CSRF.

### 1.2 Diagram Alur Permintaan (*Request Lifecycle*)

```mermaid
flowchart TD
    A[HTTP Request dari Browser] --> B[public/index.php<br/>Front Controller]
    B --> C[Bootstrap Aplikasi<br/>Composer Autoload + Dotenv .env + Timezone + Error Handler]
    C --> D[SessionManager::start<br/>Cookie Aman & Cek Idle Timeout]
    D --> E[Router::dispatch<br/>Cocokkan HTTP Method + Method Override + URI]
    E -- Rute Tidak Ditemukan --> F[Response 404<br/>View errors/404.php]
    E -- Rute Cocok + Route Params --> G[Pipeline Middleware]

    G --> G1[Guest / AuthMiddleware<br/>Verifikasi Sesi & Status User Aktif]
    G1 -- Belum Login --> R1[Redirect ke /login]
    G1 -- Lolos --> G2[CsrfMiddleware<br/>Validasi Token pada POST/PUT/PATCH/DELETE]
    G2 -- Token Tidak Valid --> R2[Response 419/403<br/>Tolak Permintaan]
    G2 -- Lolos --> G3[RoleMiddleware<br/>Cek RBAC: admin / staff_gudang / pimpinan]
    G3 -- Tidak Berwenang --> R3[Response 403<br/>View errors/403.php]

    G3 -- Lolos --> H[Controller Action<br/>Terima Request & Parameter]
    H --> I[Service Layer<br/>Validasi Bisnis + Aturan Stok + TransactionManager]
    I --> J[Repository Layer<br/>Query Terparameterisasi + DatabaseDialect]
    J --> K[DatabaseConnection<br/>PDO Singleton/Factory]
    K --> L[(Database Aktif via .env<br/>PostgreSQL / MySQL 8+)]
    L --> J
    J --> I
    I -- Sukses / Gagal Bisnis --> H

    H -- Render Halaman --> M[View Engine PHP Native<br/>Layout + Partials + Helper Escape e&#40;&#41;]
    H -- Mutasi Selesai / Error Form --> N[FlashMessage + Redirect PRG<br/>Post-Redirect-Get]
    H -- Unduh Laporan --> O[Response::csvDownload<br/>UTF-8 + Sanitasi CSV Injection]
    M --> P[HTTP Response ke Browser]
    N --> P
    O --> P
```

---

## 2. Struktur Direktori Proyek & Pemetaan PSR-4

### 2.1 Pemetaan Composer & Namespace PSR-4

Sesuai [`composer.json`](composer.json), namespace akar proyek adalah **`Venom\AldoInventoryManagement\`** yang dipetakan ke `src/`. Penambahan dependensi minimal saat fase implementasi mengikuti rancangan berikut:

- `require`:
  - `"php": "^8.2"`
  - `"ext-pdo": "*"`
  - `"vlucas/phpdotenv": "^5.6"`
- `require-dev`:
  - `"phpunit/phpunit": "^11.0"`
- `autoload.psr-4`: `"Venom\\AldoInventoryManagement\\": "src/"`
- `autoload-dev.psr-4`: `"Venom\\AldoInventoryManagement\\Tests\\": "tests/"`

### 2.2 Pohon Direktori Lengkap

```text
aldo_inventory_management/
├── .env.example                      # Contoh variabel lingkungan (APP_*, DB_DRIVER, SESSION_*)
├── .gitignore                        # Abaikan .env, vendor/, storage/logs/*.log, public/uploads/*
├── composer.json                     # PSR-4 Venom\AldoInventoryManagement\ -> src/
├── phpunit.xml.dist                  # Konfigurasi PHPUnit (Unit & Integration test suites)
├── PRD.md                            # Dokumen kebutuhan produk
├── DATABASE_SCHEME.md                # Skema 10 tabel & DDL PostgreSQL + MySQL
├── ARCHITECTURE.md                   # Dokumen arsitektur sistem ini
├── DESIGN.md                         # Panduan sistem desain UI/UX
├── AGENTS.md                         # Konvensi kode & panduan agen pengembang
│
├── bin/                              # Skrip CLI operasional
│   ├── migrate.php                   # Runner migrasi DDL dinamis membaca DB_DRIVER
│   └── seed.php                      # Runner seeder data awal idempoten lintas driver
│
├── public/                           # SATU-SATUNYA Document Root web server (Apache/Nginx)
│   ├── index.php                     # Front Controller (entry point tunggal HTTP)
│   ├── .htaccess                     # Rewrite URL ke index.php untuk Apache
│   ├── assets/
│   │   ├── css/
│   │   │   └── app.css               # Stylesheet berbasis token desain DESIGN.md
│   │   ├── fonts/                    # (Opsional) Font lokal Outfit / Plus Jakarta Sans (patuh CSP 'self')
│   │   └── js/
│   │       ├── app.js                # Interaksi UI ringan (sidebar drawer, konfirmasi, chart)
│   │       └── transaction-items.js  # Baris item dinamis form Barang Masuk & Barang Keluar
│   └── uploads/                      # (Opsional masa depan) Foto barang; PHP eksekusi dinonaktifkan
│
├── database/
│   ├── migrations/
│   │   ├── pgsql/                    # Skrip migrasi DDL khusus PostgreSQL (urutan bernomor)
│   │   │   ├── 001_create_roles_table.sql
│   │   │   ├── 002_create_users_table.sql
│   │   │   ├── 003_create_kategori_barang_table.sql
│   │   │   ├── 004_create_lokasi_table.sql
│   │   │   ├── 005_create_pemasok_table.sql
│   │   │   ├── 006_create_barang_table.sql
│   │   │   ├── 007_create_barang_masuk_table.sql
│   │   │   ├── 008_create_detail_barang_masuk_table.sql
│   │   │   ├── 009_create_barang_keluar_table.sql
│   │   │   └── 010_create_detail_barang_keluar_table.sql
│   │   └── mysql/                    # Skrip migrasi DDL khusus MySQL 8+ InnoDB utf8mb4
│   │       ├── 001_create_roles_table.sql
│   │       └── ... (002 s.d. 010 setara PostgreSQL)
│   └── seeds/                        # Seeder PHP portabel berbasis PDO
│       ├── RoleSeeder.php            # 3 peran baku: admin, staff_gudang, pimpinan
│       ├── AdminUserSeeder.php       # Akun admin awal via password_hash()
│       └── MasterDataSeeder.php      # Contoh kategori_barang & lokasi dari DATABASE_SCHEME.md
│
├── storage/
│   └── logs/                         # Log error aplikasi (app.log), tidak dapat diakses via HTTP
│
├── src/                              # Namespace: Venom\AldoInventoryManagement\
│   ├── Config/
│   │   ├── AppConfig.php             # APP_ENV, APP_DEBUG, APP_URL, APP_TIMEZONE
│   │   ├── DatabaseConfig.php        # Pembaca konfigurasi DB_DRIVER, host, port, db, user, pass
│   │   ├── AuthConfig.php            # Pengaturan sesi, idle timeout, dan peta izin peran RBAC
│   │   └── routes.php                # Definisi seluruh rute ter-nama & middleware-nya
│   │
│   ├── Core/
│   │   ├── Application.php           # Bootstrapper aplikasi, error handler, dan runner HTTP
│   │   ├── Container.php             # Service container / factory sederhana untuk injeksi dependensi
│   │   ├── Router.php                # Pencocokan metode HTTP, parameter dinamis, named routes
│   │   ├── Request.php               # Pembungkus $_GET, $_POST, $_FILES, header, method override
│   │   ├── Response.php              # Pembungkus HTTP status, HTML, JSON, Redirect, dan CSV Download
│   │   ├── View.php                  # View engine PHP native (layout + partials + data injection)
│   │   ├── ViewHelpers.php           # Fungsi helper template: e(), csrf_field(), route(), old()
│   │   ├── SessionManager.php        # Manajemen sesi aman, cookie flags, regenerasi ID, timeout
│   │   ├── FlashMessage.php          # Pesan kilat sukses/peringatan/error & old input PRG
│   │   ├── CsrfTokenManager.php      # Generator & validator token CSRF per sesi
│   │   ├── Logger.php                # Pencatat error file ke storage/logs/
│   │   └── Database/
│   │       ├── DatabaseConnection.php      # Singleton/Factory PDO dengan opsi keamanan wajib
│   │       ├── DatabaseDialectInterface.php# Kontrak abstraksi perbedaan PgSQL vs MySQL
│   │       ├── PgsqlDialect.php            # Implementasi dialek PostgreSQL
│   │       ├── MysqlDialect.php            # Implementasi dialek MySQL 8+
│   │       ├── TransactionManager.php      # Helper transaksi PDO atomik (begin/commit/rollBack)
│   │       └── Migrator.php                # Engine pembaca DB_DRIVER untuk migrasi & tracking
│   │
│   ├── Exceptions/                   # Exception domain & HTTP terstruktur
│   │   ├── AppException.php
│   │   ├── ValidationException.php   # Membawa array errors per field/baris item
│   │   ├── InsufficientStockException.php # Detail item yang stoknya kurang
│   │   ├── AuthorizationException.php# Memicu respons HTTP 403
│   │   ├── NotFoundException.php     # Memicu respons HTTP 404
│   │   └── CsrfMismatchException.php # Memicu respons HTTP 419/403
│   │
│   ├── Middleware/
│   │   ├── MiddlewareInterface.php   # Kontrak handle(Request $request, callable $next): Response
│   │   ├── AuthMiddleware.php        # Pastikan pengguna login & users.is_active === true
│   │   ├── GuestMiddleware.php       # Arahkan user yang sudah login dari /login ke /dashboard
│   │   ├── CsrfMiddleware.php        # Wajib token CSRF valid pada semua request mutasi
│   │   └── RoleMiddleware.php        # Penegakan RBAC untuk admin / staff_gudang / pimpinan
│   │
│   ├── Models/                       # Entitas/DTO terstruktur mewakili 10 tabel inti (opsional ringan)
│   │   ├── Role.php
│   │   ├── User.php
│   │   ├── KategoriBarang.php
│   │   ├── Lokasi.php
│   │   ├── Pemasok.php
│   │   ├── Barang.php
│   │   ├── BarangMasuk.php
│   │   ├── DetailBarangMasuk.php
│   │   ├── BarangKeluar.php
│   │   └── DetailBarangKeluar.php
│   │
│   ├── Repositories/                 # Lapisan akses data PDO + SQL portabel lintas driver
│   │   ├── BaseRepository.php        # Helper paginasi, whitelist ORDER BY, binding boolean/like
│   │   ├── RoleRepository.php
│   │   ├── UserRepository.php
│   │   ├── KategoriBarangRepository.php
│   │   ├── LokasiRepository.php
│   │   ├── PemasokRepository.php
│   │   ├── BarangRepository.php      # Termasuk lockByIdsForUpdate() & decrementStockGuarded()
│   │   ├── BarangMasukRepository.php
│   │   ├── BarangKeluarRepository.php
│   │   └── LaporanRepository.php     # Query mutasi gabungan (UNION ALL), KPI, tren dashboard
│   │
│   ├── Services/                     # Lapisan aturan bisnis & transaksi ACID
│   │   ├── AuthService.php           # Login, verifikasi password, ganti password, update last_login_at
│   │   ├── UserService.php           # CRUD user + pencegahan self-lockout Admin aktif terakhir
│   │   ├── KategoriBarangService.php # CRUD kategori + blokir hard-delete jika dipakai barang
│   │   ├── LokasiService.php         # CRUD lokasi + blokir hard-delete jika dipakai barang
│   │   ├── PemasokService.php        # CRUD pemasok + blokir hard-delete jika ada transaksi masuk
│   │   ├── BarangService.php         # CRUD barang, batas wewenang Staff Gudang, status stok dinamis
│   │   ├── BarangMasukService.php    # Transaksi masuk multi-item atomik + void oleh Admin
│   │   ├── BarangKeluarService.php   # Transaksi keluar atomik (FOR UPDATE) + void oleh Admin
│   │   ├── DashboardService.php      # Agregasi 4 KPI, data grafik tren, stok kritis, mutasi terbaru
│   │   ├── LaporanService.php        # Query laporan terfilter + generator CSV anti formula injection
│   │   └── UploadService.php         # (Opsional jika foto barang diaktifkan) Validasi & simpan aman
│   │
│   ├── Controllers/                  # Thin controllers: parsing Request -> Service -> View/Response
│   │   ├── AuthController.php
│   │   ├── DashboardController.php
│   │   ├── UserController.php
│   │   ├── KategoriController.php
│   │   ├── LokasiController.php
│   │   ├── PemasokController.php
│   │   ├── BarangController.php
│   │   ├── BarangMasukController.php
│   │   ├── BarangKeluarController.php
│   │   └── LaporanController.php
│   │
│   └── Views/                        # Template PHP native dengan auto-escape helper e()
│       ├── layouts/
│       │   ├── app.php               # Shell utama: sidebar gelap + topbar + konten + flash
│       │   ├── auth.php              # Layout halaman login
│       │   └── print.php             # Layout bersih siap cetak/PDF browser
│       ├── partials/
│       │   ├── sidebar.php           # Navigasi dinamis berdasarkan role pengguna
│       │   ├── topbar.php            # Judul halaman, pencarian global, profil & logout
│       │   ├── flash.php             # Alert pesan sukses / error / validasi
│       │   ├── pagination.php        # Kontrol paginasi server-side mempertahankan query filter
│       │   └── stock_badge.php       # Badge status stok (Tersedia / Menipis / Habis)
│       ├── auth/
│       │   ├── login.php
│       │   └── profile.php           # Profil sendiri & form ubah password sendiri
│       ├── dashboard/
│       │   └── index.php
│       ├── users/
│       │   ├── index.php
│       │   └── form.php
│       ├── kategori/
│       │   ├── index.php
│       │   └── form.php
│       ├── lokasi/
│       │   ├── index.php
│       │   └── form.php
│       ├── pemasok/
│       │   ├── index.php
│       │   └── form.php
│       ├── barang/
│       │   ├── index.php
│       │   ├── form.php              # Form tambah/edit penuh (Admin) & mode update operasional (Staff Gudang)
│       │   └── show.php              # Detail barang & kartu riwayat mutasi item
│       ├── barang_masuk/
│       │   ├── index.php
│       │   ├── create.php            # Form multi-item penerimaan barang
│       │   ├── show.php              # Detail, modal/form void (Admin), tombol cetak bukti
│       │   └── print.php
│       ├── barang_keluar/
│       │   ├── index.php
│       │   ├── create.php            # Form multi-item pengeluaran barang dengan info stok live
│       │   ├── show.php              # Detail, modal/form void (Admin), tombol cetak bukti
│       │   └── print.php
│       ├── laporan/
│       │   ├── mutasi.php            # Riwayat mutasi terpadu (kartu stok)
│       │   ├── stok.php              # Posisi stok & preset stok kritis
│       │   ├── masuk.php             # Rekapitulasi barang masuk
│       │   ├── keluar.php            # Rekapitulasi barang keluar
│       │   ├── aset.php              # Daftar & kondisi aset
│       │   └── print.php             # Tampilan cetak laporan terfilter
│       └── errors/
│           ├── 403.php
│           ├── 404.php
│           └── 500.php
│
└── tests/                            # Namespace: Venom\AldoInventoryManagement\Tests\
    ├── Unit/
    │   ├── Core/
    │   │   ├── RouterTest.php
    │   │   ├── CsrfTokenManagerTest.php
    │   │   └── PgsqlMysqlDialectTest.php
    │   └── Services/
    │       ├── BarangMasukServiceTest.php
    │       ├── BarangKeluarServiceTest.php
    │       ├── BarangServiceTest.php
    │       ├── UserServiceTest.php
    │       └── LaporanCsvSanitizerTest.php
    └── Integration/
        ├── DatabaseTestCase.php      # Setup koneksi test dari DB_DRIVER + rollback/cleanup
        ├── BarangRepositoryTest.php
        ├── BarangMasukTransactionTest.php
        └── BarangKeluarConcurrencyTest.php
```

> **Catatan tentang `Models/` vs `Repositories/`:** Proyek memilih pemisahan eksplisit antara `Models/` (kelas DTO/Entitas ringan yang menampung properti bertipe kuat dan helper domain seperti status stok `habis`/`menipis`/`tersedia`) dan `Repositories/` (kelas akses PDO SQL). Dengan pola ini, tidak ada pola *Active Record* yang mencampur koneksi PDO ke dalam entitas tampilan.

---

## 3. Rincian Komponen MVC Kustom

### 3.1 Front Controller (`public/index.php` & `Core\Application`)

`public/index.php` adalah titik masuk tunggal seluruh permintaan web. Tugasnya ringkas dan deterministik:
1. Memuat `vendor/autoload.php`.
2. Memuat `.env` menggunakan `Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad()`.
3. Mengatur `date_default_timezone_set()` dari `APP_TIMEZONE` (default `Asia/Jakarta` sesuai konfigurasi aplikasi).
4. Mendaftarkan *global exception & error handler* (menampilkan detail lengkap saat `APP_DEBUG=true`, dan log terstruktur + halaman `500.php` aman saat `APP_ENV=production`).
5. Memulai `SessionManager`, membangun `Request::fromGlobals()`, menjalankan `Router::dispatch($request)` melalui `Container`, dan mengirim `Response::send()`.

### 3.2 Router (`Core\Router`)

Router mendukung rute RESTful standar HTML maupun aksi spesifik domain tanpa dependensi eksternal:
- **Metode HTTP & Method Override:** Mendukung `GET`, `POST`, `PUT`, `PATCH`, `DELETE`. Karena form HTML hanya mendukung `GET` dan `POST`, `Request` membaca field tersembunyi `_method` (mis. `PUT` atau `DELETE`) saat permintaan datang melalui `POST` — **hanya setelah validasi CSRF lolos**.
- **Parameter Rute Dinamis:** Mendukung segmen berparameter seperti `/barang/{id}` atau `/barang-keluar/{id}/void` yang dikompilasi ke regex terikat (`(?P<id>[0-9]+)` atau slug aman) dan disuntikkan ke argumen metode Controller.
- **Named Routes & URL Helper:** Setiap rute dapat diberi nama unik (mis. `->name('barang.show')`) dan group middleware. Helper `route('barang.show', ['id' => 12])` menghasilkan URL relatif terstandar dengan dukungan query string opsional (`route('barang.index', [], ['status_stok' => 'menipis'])`).
- **Route Grouping:** Mendukung pengelompokan prefiks URI dan daftar middleware bersama, misalnya grup `['auth']` untuk seluruh modul internal dan grup `['auth', 'role:admin']` untuk modul pengguna/master data.

#### Peta Rute Inti Aplikasi (`src/Config/routes.php`)

| Grup / Modul | Metode & URI | Named Route | Middleware | Kewenangan Peran |
|---|---|---|---|---|
| **Autentikasi** | `GET /login`, `POST /login` | `auth.login`, `auth.attempt` | `guest` (POST + `csrf`) | Publik (belum login) |
| **Logout & Profil** | `POST /logout`, `GET /profil`, `PUT /profil/password` | `auth.logout`, `profile.show`, `profile.password` | `auth`, `csrf` (mutasi) | `admin`, `staff_gudang`, `pimpinan` |
| **Dashboard** | `GET /`, `GET /dashboard` | `dashboard.index` | `auth` | `admin`, `staff_gudang`, `pimpinan` |
| **Pengguna** | `GET /users`, `GET /users/create`, `POST /users`, `GET /users/{id}/edit`, `PUT /users/{id}`, `PATCH /users/{id}/toggle` | `users.*` | `auth`, `role:admin`, `csrf` | `admin` |
| **Kategori / Lokasi / Pemasok** | `GET /{modul}`, `GET /{modul}/create`, `POST /{modul}`, `GET /{modul}/{id}/edit`, `PUT /{modul}/{id}`, `PATCH /{modul}/{id}/toggle` | `kategori.*`, `lokasi.*`, `pemasok.*` | `GET`: `auth`; Mutasi: `auth`, `role:admin`, `csrf` | Baca: semua; Ubah: `admin` |
| **Master Barang/Aset** | `GET /barang`, `GET /barang/{id}` | `barang.index`, `barang.show` | `auth` | `admin`, `staff_gudang`, `pimpinan` |
| **Master Barang (Admin)** | `GET /barang/create`, `POST /barang`, `GET /barang/{id}/edit`, `PUT /barang/{id}`, `PATCH /barang/{id}/toggle` | `barang.create`, `barang.store`, `barang.edit`, `barang.update`, `barang.toggle` | `auth`, `role:admin`, `csrf` | `admin` |
| **Update Operasional Barang** | `GET /barang/{id}/operasional`, `PATCH /barang/{id}/operasional` | `barang.operational.edit`, `barang.operational.update` | `auth`, `role:admin,staff_gudang`, `csrf` | `admin`, `staff_gudang` *(hanya lokasi, kondisi, catatan)* |
| **Barang Masuk & Keluar** | `GET /barang-masuk`, `GET /barang-masuk/{id}`, `GET /barang-masuk/{id}/print` *(identik untuk `/barang-keluar`)* | `barang_masuk.index`, `.show`, `.print` | `auth` | `admin`, `staff_gudang`, `pimpinan` |
| **Catat Transaksi** | `GET /barang-masuk/create`, `POST /barang-masuk`, `GET /barang-keluar/create`, `POST /barang-keluar` | `barang_masuk.create`, `.store`, `barang_keluar.create`, `.store` | `auth`, `role:admin,staff_gudang`, `csrf` | `admin`, `staff_gudang` |
| **Void Transaksi** | `POST /barang-masuk/{id}/void`, `POST /barang-keluar/{id}/void` | `barang_masuk.void`, `barang_keluar.void` | `auth`, `role:admin`, `csrf` | `admin` |
| **Laporan Operasional** | `GET /laporan/mutasi`, `/laporan/stok`, `/laporan/print` | `laporan.mutasi`, `.stok`, `.print` | `auth` | `admin`, `staff_gudang`, `pimpinan` |
| **Laporan Manajerial & Ekspor CSV** | `GET /laporan/masuk`, `/laporan/keluar`, `/laporan/aset`, `/laporan/export` | `laporan.masuk`, `.keluar`, `.aset`, `.export` | `auth`, `role:admin,pimpinan` | `admin`, `pimpinan` (`staff_gudang` ditolak `403`) |

### 3.3 `Request` dan `Response` Helper

- **`Core\Request`:**
  - Membungkus superglobal (`$_GET`, `$_POST`, `$_FILES`, `$_SERVER`) tanpa modifikasi global langsung di Controller.
  - Menyediakan `query(string $key, mixed $default = null)`, `input(string $key, mixed $default = null)`, `all(): array`, `file(string $key)`, `method(): string` (sudah mempertimbangkan `_method`), `path(): string`, `header(string $name)`, `isAjax(): bool`, dan `ip(): string`.
  - Helper `validatedPagination(): array` menormalkan `page >= 1` dan `per_page` pada daftar nilai aman (mis. `[10, 25, 50]`, default `10`).
- **`Core\Response`:**
  - `Response::html(string $body, int $status = 200, array $headers = [])`: mengirim halaman HTML lengkap beserta header keamanan standar.
  - `Response::json(array $data, int $status = 200)`: untuk endpoint bantu (mis. JSON data grafik/pencarian dinamis jika dibutuhkan).
  - `Response::redirect(string $url, int $status = 302)`: mendukung pola **Post-Redirect-Get (PRG)** sehingga refresh browser tidak mengirim ulang transaksi stok.
  - `Response::csvDownload(string $filename, array $headers, iterable $rows)`: mengalirkan CSV UTF-8 (dengan BOM `\xEF\xBB\xBF` agar rapi di Excel/LibreOffice) dan menerapkan sanitasi *CSV Formula Injection* pada setiap sel.

### 3.4 View Engine PHP Native (`Core\View` & `Core\ViewHelpers`)

View Engine menggunakan PHP murni tanpa kompilator template tambahan:
- **Mekanisme Render Bertingkat:**
  1. `View::render(string $template, array $data = [], string $layout = 'layouts/app')` merender file tampilan utama ke output buffer (`ob_start()` / `ob_get_clean()`), menyisipkan `$content` ke dalam file layout yang dipilih (`layouts/app`, `layouts/auth`, atau `layouts/print`).
  2. Variabel di-ekstrak menggunakan `extract($data, EXTR_SKIP)` dalam cakupan tertutup metode `renderFile()` agar variabel internal engine tidak tertimpa.
  3. Mendukung penyertaan komponen berulang lewat `$this->partial('partials/pagination', [...])`.
- **Helper Auto-Escape & Utilitas Template (`ViewHelpers.php`):**
  - `e(mixed $value): string` — membungkus `htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. Wajib dipakai pada **semua** pencetakan data dinamis.
  - `csrf_field(): string` — menghasilkan `<input type="hidden" name="_token" value="...">`.
  - `method_field(string $method): string` — menghasilkan `<input type="hidden" name="_method" value="PUT|PATCH|DELETE">`.
  - `old(string $key, mixed $default = ''): string` — mengambil input form sebelumnya yang sudah di-escape saat validasi gagal.
  - `route(string $name, array $params = [], array $query = []): string` — membangun URL dari *named route*.
  - `can(string ...$roles): bool` — mengecek peran user aktif di tampilan untuk menyembunyikan tombol/menu yang tidak relevan (tetap disertai penegakan server di Middleware).

### 3.5 Flash Message & Session Manager

- **`Core\SessionManager`:** Menginisialisasi sesi dengan parameter cookie yang diperkeras, menyimpan struktur terstandar di `$_SESSION`:
  - `_auth`: `user_id`, `role_kode`, `role_nama`, `nama_lengkap`, `last_activity_at`, `logged_in_at`.
  - `_csrf_token`: token CSRF aktif sesi.
  - `_flash`: pesan sementara (`success`, `error`, `warning`, `info`) serta `_old` (input form) dan `_errors` (kesalahan validasi per field).
- **`Core\FlashMessage`:**
  - `set(string $type, string $message)` dan `withInput(array $input, array $errors = [])` menyimpan data untuk tepat satu request berikutnya.
  - `consume()` membaca lalu langsung menghapus data dari `$_SESSION` sehingga pesan tidak muncul berulang saat navigasi atau refresh berikutnya.

---

## 4. Desain Lapisan Database Dinamis PostgreSQL & MySQL

Lapisan database dirancang agar aplikasi dapat berpindah antara **PostgreSQL (utama)** dan **MySQL 8+ (InnoDB)** cukup dengan mengganti nilai variabel lingkungan di `.env`, selaras penuh dengan aturan portabilitas pada [`DATABASE_SCHEME.md`](DATABASE_SCHEME.md).

### 4.1 Konfigurasi `.env` dan `.env.example`

```dotenv
# Aplikasi
APP_NAME="Sistem Manajemen Inventaris Barang"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
APP_TIMEZONE=Asia/Jakarta

# Koneksi Database Dinamis ('pgsql' atau 'mysql')
DB_DRIVER=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=aldo_inventory
DB_USERNAME=postgres
DB_PASSWORD=
DB_CHARSET=utf8mb4

# Sesi & Keamanan
SESSION_NAME=aldo_inv_session
SESSION_LIFETIME_MINUTES=120
SESSION_SECURE_COOKIE=false
```

> **Catatan Konsistensi Kunci Konfigurasi:** Kunci kanonik yang dibaca oleh `DatabaseConfig` adalah `DB_DRIVER` (`pgsql` atau `mysql`). Untuk kompatibilitas jika lingkungan tertentu masih memakai `DB_CONNECTION`, `DatabaseConfig` membaca `$_ENV['DB_DRIVER'] ?? $_ENV['DB_CONNECTION'] ?? 'pgsql'` dan melakukan validasi ketat (menolak nilai selain `pgsql` atau `mysql`). Port default otomatis disesuaikan bila `DB_PORT` kosong (`5432` untuk `pgsql`, `3306` untuk `mysql`).

### 4.2 `DatabaseConnection` (PDO Singleton/Factory) & Opsi Wajib

`Venom\AldoInventoryManagement\Core\Database\DatabaseConnection` bertanggung jawab membangun dan membagikan satu instans `PDO` per siklus request (singleton terkelola atau via `Container` agar mudah diganti saat pengujian):

- **Pembangunan DSN Dinamis:**
  - Jika `DB_DRIVER === 'pgsql'`:
    `pgsql:host={$host};port={$port};dbname={$database}`
  - Jika `DB_DRIVER === 'mysql'`:
    `mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4`
- **Opsi PDO Wajib (Berlaku untuk Kedua Driver):**
  ```php
  [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES   => false,
      PDO::ATTR_STRINGIFY_FETCHES  => false,
  ]
  ```
- **Inisialisasi Sesi Koneksi per Driver (segera setelah `new PDO(...)`):**
  - **PostgreSQL:** `SET client_encoding = 'UTF8';` dan `SET TIME ZONE '{$timezone}';`
  - **MySQL:** `SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;` dan `SET time_zone = '{$offset}';` (serta memastikan `sql_mode` mendukung `STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`).

### 4.3 `DatabaseDialect` — Abstraksi Perbedaan PgSQL & MySQL

Alih-alih membangun ORM penuh, perbedaan kecil antar SQL dialek ditangani oleh kontrak `DatabaseDialectInterface` dengan dua implementasi ringan: `PgsqlDialect` dan `MysqlDialect`.

| Aspek Perbedaan | Kontrak `DatabaseDialectInterface` | `PgsqlDialect` (`pgsql`) | `MysqlDialect` (`mysql`) |
|---|---|---|---|
| **Quoting Identifier** *(khusus kolom dinamis ter-whitelist)* | `quoteIdentifier(string $identifier): string` | `"$identifier"` | `` `$identifier` `` |
| **Mengambil ID hasil `INSERT`** | `insertAndGetId(PDO $pdo, string $sql, array $params, string $table): int` | Menambahkan `RETURNING id` pada statement `INSERT` dan memanggil `$stmt->fetchColumn()`, atau fallback `$pdo->lastInsertId("{$table}_id_seq")` | Menjalankan `$stmt->execute($params)` lalu mengembalikan `(int) $pdo->lastInsertId()` |
| **Pencarian *Case-Insensitive*** | `likeOperator(): string` / `caseInsensitiveLikeExpr(string $col, string $param): string` | `{$col} ILIKE {$param}` | `{$col} LIKE {$param}` *(atau seragam `LOWER({$col}) LIKE LOWER({$param})`)* |
| **Binding Nilai Boolean (`is_active`)** | `bindBool(PDOStatement $stmt, string $param, bool $value): void` | `bindValue($param, $value, PDO::PARAM_BOOL)` | `bindValue($param, $value ? 1 : 0, PDO::PARAM_INT)` |
| **Agregasi Periode Grafik Tren** | `dateFormatPeriod(string $column, string $granularity): string` | `TO_CHAR({$column}, 'YYYY-MM')` / `'YYYY-MM-DD'` / `'IYYY-"W"IW'` | `DATE_FORMAT({$column}, '%Y-%m')` / `'%Y-%m-%d'` / `'%x-W%v'` |
| **Locking Baris Konkuren** | `forUpdateClause(): string` | `FOR UPDATE` | `FOR UPDATE` *(InnoDB)* |
| **Ekspresi Timestamp Aplikasi** | Dihasilkan di PHP (`DateTimeImmutable`) dengan format `Y-m-d H:i:s` sesuai `APP_TIMEZONE` | Tersimpan bersih ke `TIMESTAMP(0)` | Tersimpan bersih ke `DATETIME` |

> **Aturan Penulisan SQL di Repository:** Seluruh nama tabel dan kolom sudah `snake_case` huruf kecil tanpa kata kunci cadangan sehingga query SQL standar tidak memerlukan tanda kutip. `quoteIdentifier()` hanya dipakai untuk pengaman tambahan pada nama kolom `ORDER BY` yang sudah lolos *whitelist* di `BaseRepository`.

### 4.4 Pemetaan 10 Tabel Inti ke Repository & Model

| No | Tabel (`DATABASE_SCHEME.md`) | Kelas Model (`src/Models/`) | Kelas Repository (`src/Repositories/`) | Tanggung Jawab Data Utama |
|---|---|---|---|---|
| 1 | `roles` | `Role` | `RoleRepository` | Lookup `admin`, `staff_gudang`, `pimpinan` & jumlah user per peran |
| 2 | `users` | `User` | `UserRepository` | Lookup username/email lowercase, CRUD user, hitung admin aktif |
| 3 | `kategori_barang` | `KategoriBarang` | `KategoriBarangRepository` | Daftar paginasi, pencarian, dropdown aktif, cek relasi `barang` |
| 4 | `lokasi` | `Lokasi` | `LokasiRepository` | Daftar paginasi, pencarian, dropdown aktif, cek relasi `barang` |
| 5 | `pemasok` | `Pemasok` | `PemasokRepository` | Daftar paginasi, pencarian, dropdown aktif, cek relasi `barang_masuk` |
| 6 | `barang` | `Barang` | `BarangRepository` | Filter multi-kriteria, update operasional, `lockByIdsForUpdate()`, `incrementStock()`, `decrementStockGuarded()` |
| 7 | `barang_masuk` | `BarangMasuk` | `BarangMasukRepository` | Header transaksi masuk, generate/cek nomor transaksi, lock header & update status void |
| 8 | `detail_barang_masuk` | `DetailBarangMasuk` | *(dikelola lewat `BarangMasukRepository`)* | Batch insert baris detail masuk & fetch detail join barang |
| 9 | `barang_keluar` | `BarangKeluar` | `BarangKeluarRepository` | Header transaksi keluar, generate/cek nomor transaksi, lock header & update status void |
| 10 | `detail_barang_keluar` | `DetailBarangKeluar` | *(dikelola lewat `BarangKeluarRepository`)* | Batch insert baris detail keluar & fetch detail join barang |

*(Query lintas tabel seperti Riwayat Mutasi `UNION ALL` antara `barang_masuk` + `barang_keluar`, ringkasan KPI Dashboard, dan dataset Laporan berada di `LaporanRepository`.)*

### 4.5 Mekanisme Migrasi & Seeder CLI Berbasis PHP (`DB_DRIVER`)

Karena DDL PostgreSQL dan MySQL memiliki perbedaan tipe (`BIGINT GENERATED BY DEFAULT AS IDENTITY` vs `AUTO_INCREMENT`, `BOOLEAN` vs `TINYINT(1)`, `TIMESTAMP(0)` vs `DATETIME`, serta indeks fungsional `LOWER(...)` khusus PostgreSQL), migrasi dipisahkan ke dua direktori paralel namun diorkestrasi oleh satu CLI PHP:

1. **Tabel Teknis Pelacakan (`schema_migrations`):**
   - Dibuat otomatis oleh `Core\Database\Migrator` saat migrator pertama kali dijalankan (bukan tabel domain bisnis; tidak memengaruhi 10 tabel inti):
     - PgSQL: `id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY, migration VARCHAR(255) NOT NULL UNIQUE, executed_at TIMESTAMP(0) NOT NULL DEFAULT CURRENT_TIMESTAMP`
     - MySQL: `id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL UNIQUE, executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
2. **Alur `php bin/migrate.php`:**
   - Memuat `.env` -> membaca `DB_DRIVER` (`pgsql` atau `mysql`).
   - Memindai direktori `database/migrations/{$driver}/*.sql` secara berurutan (`001_...` s.d. `010_...`).
   - Membandingkan daftar file dengan isi `schema_migrations`.
   - Menjalankan file SQL yang belum tereksekusi secara berurutan; mencatat nama file ke `schema_migrations` setelah sukses.
   - Mendukung argumen CLI:
     - `php bin/migrate.php` — menjalankan migrasi yang tertunda.
     - `php bin/migrate.php --status` — menampilkan daftar migrasi `SUDAH` / `BELUM`.
     - `php bin/migrate.php --fresh` — khusus `APP_ENV=local` / `testing`: menjatuhkan tabel dalam urutan terbalik FK lalu menjalankan ulang seluruh migrasi.
3. **Alur `php bin/seed.php`:**
   - Menjalankan seeder PHP portabel di `database/seeds/` dalam satu transaksi PDO:
     - `RoleSeeder`: memastikan 3 peran baku (`admin`, `staff_gudang`, `pimpinan`) ada (cek keberadaan via `SELECT id FROM roles WHERE kode_role = :kode` sebelum `INSERT` agar **100% idempoten** lintas PgSQL & MySQL).
     - `AdminUserSeeder`: membuat akun admin awal (mengambil password awal dari `.env` `SEED_ADMIN_PASSWORD` atau prompt CLI interaktif/aman, lalu di-hash dengan `password_hash(..., PASSWORD_DEFAULT)` — **tidak ada password plaintext statis di repositori**).
     - `MasterDataSeeder` (opsional / flag `--with-sample`): mengisi contoh `kategori_barang` dan `lokasi` sesuai bagian 8.2 [`DATABASE_SCHEME.md`](DATABASE_SCHEME.md).

---

## 5. Desain Lapisan Bisnis (Service Layer) & Transaksi Atomik

### 5.1 Peta Layanan Bisnis (`src/Services/`)

- **`AuthService`:** Verifikasi login (`username` atau `email` dinormalisasi ke huruf kecil), cek `is_active`, verifikasi hash `password_verify()`, pembaruan `last_login_at`, dan ubah kata sandi pengguna saat ini (verifikasi kata sandi lama + rehash).
- **`UserService`:** Pembuatan dan pembaruan akun pengguna oleh Admin, validasi keunikan `username`/`email` lowercase, hashing password, serta **pencegahan self-lockout** (menolak jika Admin mencoba menonaktifkan dirinya sendiri atau menurunkan perannya sendiri ketika ia adalah satu-satunya Admin aktif).
- **`KategoriBarangService`, `LokasiService`, `PemasokService`:** Validasi kode unik (dinormalisasi ke huruf kapital `strtoupper`), validasi format email pemasok, dan penolakan *hard delete* apabila masih direferensikan oleh tabel anak — mengarahkan ke penonaktifan (`is_active = false`).
- **`BarangService`:** Validasi SKU unik, `stok >= 0` saat awal dibuat, `stok_minimum >= 0`, `jenis_barang` (`habis_pakai`/`aset`), `kondisi` (`baik`, `rusak_ringan`, `rusak_berat`, `dalam_perbaikan`), perhitungan label status stok (`Habis`, `Menipis`, `Tersedia`), serta pembatasan metode **`updateOperationalInfo()`** khusus `Staff Gudang` (hanya mengizinkan ubah `lokasi_id`, `kondisi`, dan `keterangan`, tanpa pernah menerima perubahan `stok` langsung).
- **`BarangMasukService` & `BarangKeluarService`:** Menangani pencatatan transaksi multi-item dan pembatalan (*void*) secara atomik.
- **`DashboardService` & `LaporanService`:** Menghitung 4 kartu KPI, tren masuk vs keluar (mengabaikan transaksi berstatus `dibatalkan`), daftar stok kritis (`stok <= stok_minimum`), dan menyusun ekspor CSV terfilter.

### 5.2 Pola `TransactionManager`

`Core\Database\TransactionManager` membungkus pola transaksi PDO atomik untuk digunakan seluruh Service:

```php
// Pola konseptual penggunaan TransactionManager di lapisan Service
$transaksiId = $this->tx->run(function (PDO $pdo) use ($headerData, $items, $actorId): int {
    // Seluruh query repository dieksekusi dalam satu transaksi PDO.
    // Jika terjadi Throwable / ValidationException / InsufficientStockException,
    // TransactionManager otomatis memanggil $pdo->rollBack() dan melempar ulang exception.
});
```

Aturan penting:
- Jika `$pdo->inTransaction()` sudah aktif (misalnya dalam test suite integrasi yang membungkus test dengan `beginTransaction()`/`rollBack()`), `TransactionManager` menggunakan `SAVEPOINT` atau melacak kedalaman transaksi (*nested transaction guard*) agar tidak memicu error `There is already an active transaction`.

### 5.3 Alur Transaksi Atomik `BarangMasukService`

#### A. Pencatatan Barang Masuk (`create(array $header, array $items, int $userId): int`)
1. **Validasi Pra-Transaksi (Sebelum `BEGIN`):**
   - Pastikan `tanggal_masuk` valid, `pemasok_id` terisi, minimal 1 baris item, setiap `jumlah` bilangan bulat `>= 1`, dan `harga_satuan` (jika diisi) `>= 0`.
   - Periksa **tidak ada `barang_id` ganda** di array `$items` (mengantisipasi pelanggaran `uq_detail_masuk_header_barang` dan memberi pesan validasi ramah pengguna).
2. **Eksekusi Dalam Transaksi PDO (`TransactionManager::run`):**
   - Verifikasi `pemasok` ada dan berstatus `is_active = true`.
   - Urutkan daftar unik `barang_id` secara menaik (`sort($barangIds, SORT_NUMERIC)`) lalu kunci baris terkait:
     `SELECT id, kode_barang, nama_barang, stok, is_active FROM barang WHERE id IN (...) ORDER BY id ASC FOR UPDATE`
   - Pastikan seluruh `barang_id` ditemukan dan `is_active = true`. Jika tidak, lempar `ValidationException` -> otomatis `ROLLBACK`.
   - Hasilkan `kode_transaksi` unik berformat `BM-YYYYMMDD-XXXX` (ditambah retry aman bila terjadi tabrakan unik konkuren).
   - `INSERT` header ke `barang_masuk` dengan `status = 'selesai'`, `user_id = $userId`.
   - Untuk setiap item:
     - `INSERT` baris ke `detail_barang_masuk`.
     - Jalankan `UPDATE barang SET stok = stok + :jumlah, updated_at = :now WHERE id = :barang_id`.
   - `COMMIT` transaksi dan kembalikan ID transaksi.

#### B. Pembatalan (*Void*) Barang Masuk (`void(int $id, int $adminId, string $alasan): void`)
1. Pastikan `$alasan` tidak kosong (wajib audit).
2. Di dalam transaksi PDO:
   - Kunci header `SELECT id, status FROM barang_masuk WHERE id = :id FOR UPDATE`. Pastikan ditemukan dan `status === 'selesai'` (menolak void ganda).
   - Ambil seluruh detail dari `detail_barang_masuk` terurut `barang_id ASC`, lalu kunci baris `barang` terkait dengan `SELECT id, nama_barang, stok FROM barang WHERE id IN (...) ORDER BY id ASC FOR UPDATE`.
   - **Validasi Anti-Stok Minus:** Untuk **setiap** baris item, periksa `barang.stok >= detail.jumlah`. Jika ada 1 item yang stoknya tidak mencukupi (karena sudah terlanjur keluar via `barang_keluar`), **batalkan (`ROLLBACK`)** dan kembalikan pesan error spesifik item mana yang stoknya tidak cukup untuk ditarik.
   - Jika seluruhnya valid, kurangi `barang.stok` secara atomik dengan guard `WHERE id = :id AND stok >= :jumlah` (`rowCount() === 1`), lalu perbarui `barang_masuk`: `status = 'dibatalkan'`, `dibatalkan_oleh = $adminId`, `dibatalkan_pada = $now`, `alasan_batal = $alasan`, `updated_at = $now`.
   - `COMMIT`.

### 5.4 Alur Transaksi Atomik `BarangKeluarService` (Anti-Minus & Anti-Deadlock)

```mermaid
sequenceDiagram
    autonumber
    actor User as Admin / Staff Gudang
    participant Ctrl as BarangKeluarController
    participant Svc as BarangKeluarService
    participant Tx as TransactionManager (PDO)
    participant Repo as Barang & Keluar Repository
    participant DB as PostgreSQL / MySQL InnoDB

    User->>Ctrl: POST /barang-keluar (Header + N Item + CSRF)
    Ctrl->>Svc: create($header, $items, $userId)
    Svc->>Svc: Validasi Pra-Transaksi<br/>(min 1 item, jumlah >= 1, tidak ada duplikat barang_id)

    Svc->>Tx: run(callback)
    Tx->>DB: BEGIN TRANSACTION
    Svc->>Svc: Urutkan barang_id ASC (cegah deadlock)
    Svc->>Repo: lockByIdsForUpdate($sortedBarangIds)
    Repo->>DB: SELECT id, kode_barang, nama_barang, stok, is_active<br/>FROM barang WHERE id IN (...) ORDER BY id ASC FOR UPDATE
    DB-->>Repo: Baris Terkunci & Stok Terkini

    Svc->>Svc: Validasi semua item aktif & stok_db >= jumlah_diminta
    alt Ada 1+ item tidak aktif atau stok_db < jumlah_diminta
        Svc-->>Tx: Throw InsufficientStockException / ValidationException
        Tx->>DB: ROLLBACK (tidak ada data/stok parsial tersimpan)
        Svc-->>Ctrl: Daftar item bermasalah (nama, stok tersedia, diminta)
        Ctrl-->>User: Redirect kembali ke form + Flash Error + Old Input
    else Seluruh item valid & stok mencukupi
        Svc->>Repo: insertHeader($header, 'selesai')
        Repo->>DB: INSERT INTO barang_keluar (...)
        loop Setiap baris item
            Svc->>Repo: insertDetail($keluarId, $item)
            Repo->>DB: INSERT INTO detail_barang_keluar (...)
            Svc->>Repo: decrementStockGuarded($barangId, $jumlah, $now)
            Repo->>DB: UPDATE barang SET stok = stok - :qty, updated_at = :now<br/>WHERE id = :id AND stok >= :qty
            DB-->>Repo: rowCount === 1
        end
        Tx->>DB: COMMIT
        Svc-->>Ctrl: $keluarId
        Ctrl-->>User: Redirect ke /barang-keluar/{id} + Flash Sukses
    end
```

#### Ringkasan 3 Lapis Pertahanan Anti-Stok Negatif pada `BarangKeluarService`
1. **Lapis 1 (`SELECT ... FOR UPDATE` dengan `ORDER BY id ASC`):** Mengunci seluruh baris barang yang terlibat dalam urutan deterministik menaik sehingga dua permintaan bersamaan dari petugas berbeda terantre aman tanpa *deadlock* dan selalu membaca saldo stok paling mutakhir.
2. **Lapis 2 (Pembaruan Bersyarat Atomik):** `UPDATE barang SET stok = stok - :qty, updated_at = :now WHERE id = :id AND stok >= :qty` disertai verifikasi `$stmt->rowCount() === 1`. Jika `rowCount() === 0`, transaksi langsung di-`ROLLBACK`.
3. **Lapis 3 (Database Constraint):** Constraint `ck_barang_stok_nonneg CHECK (stok >= 0)` pada PostgreSQL dan MySQL 8+ menolak mutasi apa pun yang mencoba menurunkan `stok` di bawah `0`.

#### Pembatalan (*Void*) Barang Keluar (`void(int $id, int $adminId, string $alasan): void`)
1. Di dalam transaksi PDO:
   - Kunci header `SELECT id, status FROM barang_keluar WHERE id = :id FOR UPDATE`. Pastikan `status === 'selesai'`.
   - Ambil seluruh item dari `detail_barang_keluar` terurut `barang_id ASC` dan kunci baris `barang` terkait dengan `FOR UPDATE`.
   - Tambahkan kembali stok `UPDATE barang SET stok = stok + :qty, updated_at = :now WHERE id = :id` untuk seluruh item.
   - Perbarui header `barang_keluar` menjadi `status = 'dibatalkan'`, `dibatalkan_oleh`, `dibatalkan_pada`, `alasan_batal`, `updated_at`.
   - `COMMIT`.

---

## 6. Arsitektur Autentikasi, Sesi, dan Otorisasi RBAC (3 Peran)

### 6.1 Alur Autentikasi

1. **Login (`POST /login`):**
   - Pengguna mengirim `identifier` (`username` atau `email`) dan `password` beserta `_token` CSRF.
   - `AuthService` menormalisasi `identifier` dengan `strtolower(trim($identifier))`.
   - `UserRepository::findByUsernameOrEmail($identifier)` mengambil data user join `roles` untuk mendapatkan `roles.kode_role` dan `roles.nama_role`.
   - Sistem memverifikasi `password_verify($password, $user['password_hash'])` **dan** `$user['is_active'] === true`.
   - Jika gagal (password salah, akun tidak ada, atau nonaktif), sistem mengembalikan pesan error generik/aman tanpa membocorkan apakah `username` atau `password` yang keliru (khusus akun nonaktif dapat diberi pesan umum `"Kredensial tidak valid atau akun telah dinonaktifkan"`).
   - Jika berhasil:
     - Panggil `SessionManager::regenerate()` (`session_regenerate_id(true)`).
     - Jika `password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)` bernilai `true`, perbarui hash secara diam-diam.
     - Perbarui `users.last_login_at` ke waktu sekarang.
     - Simpan payload sesi minimal (`user_id`, `role_kode`, `nama_lengkap`, `last_activity_at`).
2. **Logout (`POST /logout`):**
   - Wajib metode `POST` + token CSRF valid (mencegah *login/logout CSRF*).
   - Kosongkan `$_SESSION`, hapus cookie sesi pada browser (`setcookie` expired), dan panggil `session_destroy()`.

### 6.2 Pipeline Middleware

Setiap permintaan yang cocok dengan rute melewati rantai middleware secara berurutan:

1. **`GuestMiddleware`:** Hanya untuk `/login`. Jika sesi terautentikasi aktif, redirect ke `/dashboard`.
2. **`AuthMiddleware`:**
   - Memeriksa keberadaan `$_SESSION['_auth']['user_id']` dan memeriksa *idle timeout* (`time() - last_activity_at > SESSION_LIFETIME_MINUTES * 60`).
   - Melakukan verifikasi ulang ringan ke database (atau cache status aktif dalam request) bahwa akun masih `is_active = true` dan memuat `role_kode` terbaru (sehingga jika Admin menonaktifkan akun atau mengganti peran pengguna yang sedang login, perubahan langsung berlaku pada request berikutnya).
   - Jika tidak valid, bersihkan sesi dan redirect ke `/login`.
3. **`CsrfMiddleware`:** Aktif pada seluruh rute `POST`, `PUT`, `PATCH`, `DELETE`. Memverifikasi header `X-CSRF-TOKEN` atau field body `_token` dengan `CsrfTokenManager::verify()`. Gagal -> `419`/`403`.
4. **`RoleMiddleware`:** Menerima daftar peran yang diizinkan pada definisi rute (mis. `role:admin` atau `role:admin,staff_gudang`). Mencocokkan `$request->user()->roleKode` terhadap daftar yang diizinkan. Jika tidak cocok -> lempar `AuthorizationException` yang merender **HTTP `403 Forbidden`** (`Views/errors/403.php`).

### 6.3 Matriks Otorisasi RBAC di Lapisan Server

| Kapabilitas / Sumber Daya | `admin` (`Admin`) | `staff_gudang` (`Staff Gudang`) | `pimpinan` (`Pimpinan`) | Penegakan Middleware |
|---|---|---|---|---|
| **Login, Logout, Ubah Password Sendiri** | Ya | Ya | Ya | `auth` |
| **Dashboard Ringkasan Inventaris** | Ya | Ya | Ya (Read-Only) | `auth` |
| **Manajemen Users & Roles** | Penuh (C, R, U, Nonaktif) | Ditolak (`403`) | Ditolak (`403`) | `auth`, `role:admin` |
| **Master Kategori, Lokasi, Pemasok** | Penuh (C, R, U, Nonaktif) | Lihat saja (`GET`) | Lihat saja (`GET`) | Baca: `auth`; Mutasi: `role:admin` |
| **Master Barang/Aset (Tambah, Edit Penuh, Nonaktif)** | Penuh | Ditolak (`403`) | Ditolak (`403`) | `auth`, `role:admin` |
| **Update Operasional Barang (Lokasi, Kondisi, Catatan)** | Ya | Ya *(tanpa ubah `stok`)* | Ditolak (`403`) | `auth`, `role:admin,staff_gudang` |
| **Catat Transaksi Barang Masuk & Keluar** | Ya | Ya | Ditolak (`403`) | `auth`, `role:admin,staff_gudang` |
| **Lihat Detail & Cetak Bukti Transaksi** | Ya | Ya | Ya | `auth` |
| **Pembatalan (*Void*) Transaksi** | Ya | Ditolak (`403`) | Ditolak (`403`) | `auth`, `role:admin` |
| **Laporan Operasional (Mutasi, Stok, Cetak)** | Ya | Ya | Ya | `auth` |
| **Laporan Manajerial (Masuk, Keluar, Aset) & Ekspor CSV** | Penuh | Ditolak (`403`) | Penuh (Read-Only + Ekspor) | `auth`, `role:admin,pimpinan` |

---

## 7. Arsitektur Keamanan Menyeluruh

### 7.1 Anti SQL Injection (PDO Prepared Statements & Whitelist Identifier)
- 100% query ke database wajib memakai *prepared statements* (`$pdo->prepare(...)` + `execute($params)`) dengan `PDO::ATTR_EMULATE_PREPARES => false`.
- Pencarian kata kunci (`LIKE`/`ILIKE`) hanya mengikat nilai parameter (`:keyword`), dan karakter wildcard literal `%` / `_` pada input pencarian di-escape terlebih dahulu.
- Parameter pengurutan (`sort` dan `dir`) pada tabel daftar **tidak pernah** disisipkan langsung ke SQL; `BaseRepository` mencocokkannya terhadap *whitelist* eksplisit kolom yang diizinkan dan hanya menerima `'ASC'` atau `'DESC'`.

### 7.2 Proteksi CSRF Token
- Setiap sesi menghasilkan token acak kriptografis 64 karakter hex: `bin2hex(random_bytes(32))`.
- Seluruh form mutasi (`POST`, `PUT`, `PATCH`, `DELETE`) wajib menyertakan `<?= csrf_field() ?>`.
- Validasi menggunakan perbandingan *constant-time* `hash_equals($sessionToken, $submittedToken)` untuk mencegah serangan *timing*. Permintaan mutasi tanpa token valid ditolak dengan status HTTP `403` (atau `419` sesuai preferensi handler) dan tidak mengeksekusi Controller.

### 7.3 Anti XSS & Security Headers
- Seluruh nilai string dari database, query parameter, flash message, atau old input wajib dilewatkan melalui `e($value)` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`) di View.
- `Response` menyertakan header pertahanan standar:
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: SAMEORIGIN`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Content-Security-Policy`: membatasi sumber script dan style ke `'self'` (serta aset lokal terverifikasi) tanpa *inline script* bebas.

### 7.4 Keamanan Kata Sandi & Sesi
- **Password Hashing:** `password_hash($password, PASSWORD_DEFAULT)` (menggunakan Bcrypt / Argon2id sesuai dukungan runtime PHP 8.2+) dan verifikasi via `password_verify()`. Panjang kata sandi minimum (mis. 8 karakter) ditegakkan di `UserService` dan `AuthService`.
- **Konfigurasi Sesi PHP Aman:**
  - `session.use_only_cookies = 1`
  - `session.use_strict_mode = 1`
  - Cookie flags: `httponly = true`, `samesite = 'Lax'`, `secure = true` ketika HTTPS aktif (`APP_ENV=production` / `SESSION_SECURE_COOKIE=true`).
  - `session_regenerate_id(true)` wajib dipanggil setiap kali login berhasil dan saat penggantian password.

### 7.5 Proteksi Upload File (Jika Fitur Foto Barang Diaktifkan)
Meskipun 10 tabel inti MVP belum mewajibkan kolom foto barang, apabila modul foto barang ditambahkan atau diaktifkan pada `barang`, `UploadService` wajib menerapkan kontrol berikut:
1. Periksa error upload PHP (`UPLOAD_ERR_OK`) dan batas ukuran maksimum (mis. `<= 2 MB`).
2. Validasi tipe MIME aktual menggunakan `finfo_file()` (`FILEINFO_MIME_TYPE`), **bukan** dari `$_FILES['type']` atau ekstensi nama file saja. Hanya izinkan `image/jpeg`, `image/png`, `image/webp`.
3. Validasi integritas gambar (`getimagesize()`) dan ekstensi ter-whitelist.
4. Bangkitkan nama file baru acak (`bin2hex(random_bytes(16)) . '.' . $ext`) — **jangan pernah** memakai nama file asli dari pengguna.
5. Simpan di direktori khusus (`storage/uploads/` disajikan via controller aman, atau `public/uploads/barang/` dengan konfigurasi Nginx/Apache yang menonaktifkan eksekusi script PHP di folder upload).

### 7.6 Keamanan Ekspor CSV
- Sebelum menulis nilai sel melalui `fputcsv()`, `LaporanService` memeriksa apakah string diawali karakter berbahaya spreadsheet (`=`, `+`, `-`, `@`, `\t`, `\r`). Jika ya, tambahkan awalan kutip tunggal (`'`) agar Excel/LibreOffice/Google Sheets tidak mengeksekusinya sebagai formula (*CSV Formula Injection*).

### 7.7 Penanganan Error & Logging (`local` vs `production`)

| Aspek | Mode Pengembangan (`APP_ENV=local`, `APP_DEBUG=true`) | Mode Produksi (`APP_ENV=production`, `APP_DEBUG=false`) |
|---|---|---|
| **Tampilan Error Tak Terduga (500)** | Menampilkan pesan exception, file, baris, dan stack trace untuk mempercepat debugging | Merender halaman bersih `Views/errors/500.php` dengan kode referensi error unik tanpa detail SQL/stack trace |
| **Pencatatan Log (`storage/logs/app.log`)** | Mencatat level `DEBUG`/`INFO`/`ERROR` lengkap | Mencatat `ERROR`/`CRITICAL` beserta timestamp, URI, `user_id` (jika ada), dan pesan exception; **dilarang** mencatat password, token CSRF, atau DSN kredensial DB |
| **Error Bisnis (`ValidationException`, `InsufficientStockException`)** | Redirect kembali dengan pesan validasi terstruktur per field/baris item | Sama: pesan ramah pengguna yang jelas (mis. nama barang & sisa stok) tanpa detail teknis DB |

---

## 8. Strategi Pengujian & Panduan Deployment Dasar

### 8.1 Strategi Pengujian (`tests/` dengan PHPUnit)

Pengujian dibagi menjadi dua lapisan agar logika bisnis cepat diverifikasi sekaligus portabilitas PostgreSQL & MySQL terjamin nyata:

1. **Unit Tests (`tests/Unit/`) — Tanpa Koneksi Database Nyata:**
   - Menguji `RouterTest` (pencocokan rute, parameter, `_method` override, named routes).
   - Menguji `CsrfTokenManagerTest` dan `LaporanCsvSanitizerTest` (formula injection `=SUM(...)`, `+cmd`, `-1+1`, `@SUM`).
   - Menguji `PgsqlMysqlDialectTest` (perbedaan `lastInsertId`, `likeOperator`, ekspresi periode grafik).
   - Menguji `BarangMasukServiceTest`, `BarangKeluarServiceTest`, `UserServiceTest` menggunakan *mock/in-memory repository* dan *stub transaction manager*:
     - Validasi item duplikat pada satu transaksi.
     - Validasi jumlah `<= 0` dan harga `< 0`.
     - Penolakan `void` ganda atau `void` barang masuk ketika stok tidak cukup.
     - Pencegahan *self-lockout* Admin aktif terakhir.
2. **Integration Tests (`tests/Integration/`) — Lintas `pgsql` dan `mysql`:**
   - Membaca konfigurasi uji dari `.env.testing` atau environment variable PHPUnit sehingga suite yang sama dapat dijalankan dua kali:
     - `DB_DRIVER=pgsql vendor/bin/phpunit --testsuite Integration`
     - `DB_DRIVER=mysql vendor/bin/phpunit --testsuite Integration`
   - Setiap test case diisolasi menggunakan database test khusus (menjalankan `Migrator` + `RoleSeeder` sebelum suite dan membersihkan/rollback antar test).
   - **Skenario Integrasi Kritis:**
     - **Transaksi Multi-Item Atomik (`BarangKeluarTransactionTest`):** Transaksi 3 item dengan item ke-3 melebihi stok wajib melakukan `ROLLBACK` total (stok item 1 & 2 tetap utuh, header & detail keluar = 0 baris).
     - **Kepatuhan Constraint Database:** Memverifikasi `CHECK (stok >= 0)`, `UNIQUE (header_id, barang_id)`, dan `ON DELETE RESTRICT` bekerja identik pada PostgreSQL dan MySQL 8+.
     - **Kesetaraan Query Laporan & Pencarian:** Memverifikasi pencarian *case-insensitive* (`ILIKE` vs `LIKE`), binding boolean `is_active`, dan agregasi grafik tren menghasilkan struktur output yang sama pada kedua driver.

### 8.2 Panduan Deployment Dasar

#### A. Prasyarat Infrastruktur
- **PHP:** `>= 8.2` dengan ekstensi `pdo`, `pdo_pgsql` (untuk PostgreSQL), `pdo_mysql` (untuk MySQL), `mbstring`, `fileinfo`, `openssl`, `session`.
- **Database:** PostgreSQL `15+` (target utama) atau MySQL `8.0.16+` (wajib engine InnoDB & dukungan `CHECK` constraint).
- **Web Server:** Nginx + PHP-FPM atau Apache 2.4 (`mod_rewrite` aktif).

#### B. Langkah Instalasi & Migrasi Produksi
1. Clone repositori ke direktori server (mis. `/var/www/aldo_inventory_management`).
2. Pasang dependensi produksi tanpa paket dev:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Salin `.env.example` menjadi `.env`, isi kredensial DB (`DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), lalu atur:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `SESSION_SECURE_COOKIE=true` (jika memakai HTTPS)
4. Pastikan izin direktori `storage/logs/` dapat ditulis oleh user web server (`www-data`), sementara file `.env`, `src/`, `database/`, dan `vendor/` berada **di luar document root**.
5. Jalankan migrasi dan seed awal melalui CLI:
   ```bash
   php bin/migrate.php
   php bin/seed.php
   ```

#### C. Konfigurasi Web Server (Document Root Wajib ke `public/`)

> **Aturan Keamanan Kritis:** `DocumentRoot` / `root` web server **wajib** diarahkan ke subdirektori `public/`, **bukan** ke root repositori, agar berkas `.env`, kode sumber `src/`, log `storage/`, dan `vendor/` tidak pernah dapat diunduh melalui HTTP.

**Contoh Blok Server Nginx:**
```nginx
server {
    listen 80;
    server_name inventaris.internal.local;
    root /var/www/aldo_inventory_management/public;
    index index.php;

    client_max_body_size 4M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    # Matikan eksekusi PHP di folder uploads jika ada
    location ^~ /uploads/ {
        location ~ \.php$ { return 403; }
    }

    location ~ /\. {
        deny all;
    }
}
```

**Contoh VirtualHost Apache & `public/.htaccess`:**
```apache
<VirtualHost *:80>
    ServerName inventaris.internal.local
    DocumentRoot /var/www/aldo_inventory_management/public

    <Directory /var/www/aldo_inventory_management/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Isi `public/.htaccess`:
```apache
Options -Indexes
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [QSA,L]
```
