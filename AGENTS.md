# Panduan Agen & Konvensi Pengembangan (`AGENTS.md`) — Sistem Manajemen Inventaris Barang

**Versi Dokumen:** 1.0  
**Proyek:** `aldo_inventory_management` (`Venom\AldoInventoryManagement\`)  
**Tumpukan Teknologi:** PHP 8.2+ Native MVC + PDO (PostgreSQL 15+ Utama & MySQL 8.0.16+ Kompatibel Penuh) + Vanilla CSS/JS  
**Status:** Buku Pegangan Tunggal Agen & Pengembang

Dokumen ini adalah acuan kerja wajib bagi setiap agen AI maupun pengembang manusia yang bekerja di repositori **Sistem Manajemen Inventaris Barang**. Setiap perubahan kode, skema basis data, maupun antarmuka pengguna wajib mematuhi konvensi dan batasan yang ditetapkan di sini.

---

## Daftar Isi

1. [Ringkasan Proyek & Peta Dokumen Acuan](#1-ringkasan-proyek--peta-dokumen-acuan)
2. [Konvensi Struktur & Kode PHP 8+ MVC](#2-konvensi-struktur--kode-php-8-mvc)
3. [Aturan Kompatibilitas Database Ganda (PostgreSQL & MySQL)](#3-aturan-kompatibilitas-database-ganda-postgresql--mysql)
4. [Aturan Implementasi UI/UX Mengacu pada `DESIGN.md`](#4-aturan-implementasi-uiux-mengacu-pada-designmd)
5. [Checklist Keamanan & Otorisasi RBAC Wajib](#5-checklist-keamanan--otorisasi-rbac-wajib)
6. [Alur Kerja Pengembangan, Standar Commit/PR, Verifikasi, & Definition of Done](#6-alur-kerja-pengembangan-standar-commitpr-verifikasi--definition-of-done)

---

## 1. Ringkasan Proyek & Peta Dokumen Acuan

### 1.1 Ringkasan Proyek
**Sistem Manajemen Inventaris Barang** adalah aplikasi web operasional gudang dan aset kantor internal untuk mencatat, memantau, dan mengaudit:
- Data master: **Kategori Barang** (`kategori_barang`), **Lokasi Penyimpanan** (`lokasi`), **Pemasok** (`pemasok`), **Barang/Aset** (`barang`, membedakan `habis_pakai` dan `aset`), serta **Pengguna & Peran** (`users`, `roles`).
- Transaksi mutasi stok multi-item secara atomik: **Barang Masuk** (`barang_masuk`, `detail_barang_masuk`) dan **Barang Keluar** (`barang_keluar`, `detail_barang_keluar`).
- **Dashboard Ringkasan** (4 KPI, tren masuk vs keluar, daftar stok menipis/habis, transaksi terbaru) dan **Laporan & Riwayat Mutasi** (5 tab laporan, cetak bersih, ekspor CSV aman).
- Kontrol akses ketat **3 peran baku**: `admin` (**Admin**), `staff_gudang` (**Staff Gudang**), dan `pimpinan` (**Pimpinan** — *read-only*).

### 1.2 Peta Dokumen Acuan & Urutan Membaca Wajib
Sebelum menulis atau mengubah kode, agen **wajib** membaca dokumen acuan sesuai urutan berikut agar memahami konteks bisnis, skema data, arsitektur teknis, dan desain antarmuka secara utuh:

| Urutan | Dokumen | Peran & Isi Utama | Kapan Harus Dirujuk Ulang |
|---|---|---|---|
| **1** | [`AGENTS.md`](AGENTS.md) *(dokumen ini)* | Aturan kerja, konvensi PHP 8+ MVC, portabilitas PgSQL/MySQL, keamanan, dan DoD | Sebelum memulai setiap tugas dan sebelum menyatakan tugas selesai |
| **2** | [`PRD.md`](PRD.md) | Kebutuhan produk (Modul M1–M9), ruang lingkup MVP vs non-MVP, matriks RBAC 3 peran, aturan bisnis stok & pembatalan (*void*), kriteria penerimaan (`AC-*`) | Saat merancang fitur baru, validasi domain, izin peran, atau kasus tepi bisnis |
| **3** | [`DATABASE_SCHEME.md`](DATABASE_SCHEME.md) | ERD Mermaid 10 tabel inti, kamus data, aturan portabilitas tipe & SQL PgSQL/MySQL, alur penguncian atomik `FOR UPDATE`, DDL lengkap PgSQL & MySQL, serta seed data standar | Saat menulis query SQL di Repository, membuat migrasi, atau memeriksa nama kolom & constraint |
| **4** | [`ARCHITECTURE.md`](ARCHITECTURE.md) | Struktur direktori proyek, `Core/` MVC kustom, rute `src/Config/routes.php`, `DatabaseConnection` & `DatabaseDialect`, `TransactionManager`, Service & Repository, Middleware, Security, PHPUnit & Deployment | Saat membuat kelas baru, menaruh logika di lapisan yang tepat, atau menulis tes |
| **5** | [`DESIGN.md`](DESIGN.md) | Panduan UI/UX berbasis [`docs/ui-principal.png`](docs/ui-principal.png): token warna WCAG 2.1 AA, tipografi, navigasi 3 peran, wireframe ASCII layar inti, katalog komponen, responsivitas, mode cetak, dan starter `app.css` | Saat membuat atau mengubah `src/Views/` dan `public/assets/` |
| **6** | [`composer.json`](composer.json) | Definisi proyek `venom/aldo_inventory_management` dan pemetaan autoload PSR-4 `Venom\AldoInventoryManagement\` ke `src/` | Sebelum menambah kelas baru atau memeriksa dependensi terpasang |

### 1.3 Catatan Status Repositori & Penyelarasan Antar-Dokumen
1. **Kondisi Awal Repositori (Fase Perancangan):** Pada tahap perancangan awal, direktori `src/` masih kosong dan `composer.json` baru mendefinisikan `autoload.psr-4` (`"Venom\\AldoInventoryManagement\\": "src/"`) dengan `"require": {}`. Saat fase implementasi dimulai, lengkapi dependensi minimal sesuai `ARCHITECTURE.md` §2.1 (`php: ^8.2`, `ext-pdo: *`, `vlucas/phpdotenv: ^5.6`, dan `require-dev` `phpunit/phpunit: ^11.0` + `autoload-dev` `"Venom\\AldoInventoryManagement\\Tests\\": "tests/"`).
2. **Penyelarasan Kunci Konfigurasi DB:** Kunci kanonik `.env` yang dipakai `DatabaseConfig` adalah `DB_DRIVER` (`pgsql` atau `mysql`) sesuai `ARCHITECTURE.md` §4.1. Untuk kompatibilitas mundur dengan penyebutan `DB_CONNECTION` di `PRD.md`, `DatabaseConfig` membaca `$_ENV['DB_DRIVER'] ?? $_ENV['DB_CONNECTION'] ?? 'pgsql'` dan menolak nilai selain `pgsql` atau `mysql`.
3. **Penyelarasan Nama Layanan Transaksi:** Layanan transaksi stok atomik pada `PRD.md` §10 dan `ARCHITECTURE.md` §5.2–5.4 diimplementasikan sebagai **`BarangMasukService`** dan **`BarangKeluarService`** yang memanfaatkan **`Core\Database\TransactionManager`**.
4. **Penyelarasan Urutan KPI Dashboard:** Urutan kartu KPI pada halaman Dashboard mengikuti spesifikasi visual `DESIGN.md` §6.3 (1. Total Jenis Barang/Aset [Hero Dark], 2. Total Stok Tersedia, 3. Barang Masuk Bulan Ini, 4. Stok Menipis/Habis), yang seluruhnya tetap memenuhi metrik pada `PRD.md` §4.2.

---

## 2. Konvensi Struktur & Kode PHP 8+ MVC

### 2.1 Standar Bahasa & Autoloading PHP 8.2+
- **Versi PHP:** Target minimum **PHP 8.2+** (gunakan *constructor property promotion*, `readonly` bila cocok, *union/intersection types*, `match`, dan *named arguments* secara wajar untuk kejelasan).
- **Namespace & PSR-4:** Seluruh kode aplikasi berada di `src/` dengan namespace akar `Venom\AldoInventoryManagement\` sesuai [`composer.json`](composer.json). Pengujian berada di `tests/` dengan namespace `Venom\AldoInventoryManagement\Tests\`. Satu file hanya mendefinisikan satu kelas/interface/trait dengan nama file persis sama dengan nama kelas.
- **Gaya Kode PSR-12:** Wajib mengikuti **PSR-12** (4 spasi indentasi tanpa tab, baris maksimal 120 karakter sebagai pedoman rapi, kurung kurawal kelas/metode pada baris baru, `use` terurut dan dikelompokkan rapi, tanpa penutup `?>` pada file PHP murni non-template).
- **Strict Types Wajib:** Setiap file PHP di `src/`, `bin/`, `public/`, `database/seeds/`, dan `tests/` **wajib** mendeklarasikan pada baris paling awal setelah `<?php`:
  ```php
  <?php

  declare(strict_types=1);
  ```
- **Type Hints Penuh:** Seluruh parameter metode/fungsi, tipe kembalian (`return type` termasuk `: void`, `: never`, `: static`), dan properti kelas **wajib** diberi deklarasi tipe eksplisit. Hindari `mixed` kecuali pada utilitas generik seperti `ViewHelpers::e(mixed $value)` atau `Request::input(string $key, mixed $default = null)`.
- **Kualitas Kode & Kebersihan Fungsi:**
  - Jangan menduplikasi logika validasi, query, atau pemformatan — ekstrak menjadi metode/helper terpusat.
  - Jaga fungsi tetap pendek, fokus tunggal, dengan nesting dangkal (*early return*).
  - Tambahkan docblock PHPDoc ringkas untuk kelas/metode baru (terutama bentuk array DTO/struktur error jika berguna) dan beri komentar hanya pada alasan keputusan non-trivial (*why*), bukan mengulang isi baris kode (*what*).
- **Pembatasan Paket Eksternal:** Dilarang menambah framework PHP (Laravel, Symfony, Slim, CodeIgniter), ORM berat (Eloquent, Doctrine), atau paket Composer baru tanpa persetujuan eksplisit. Pertahankan tumpukan minimal (`vlucas/phpdotenv`, `phpunit/phpunit`, ekstensi standar PHP + `ext-pdo`).

### 2.2 Konvensi Penamaan
- **Kelas, Interface, Exception:** `PascalCase` (mis. `BarangKeluarService`, `DatabaseDialectInterface`, `InsufficientStockException`).
- **Metode, Fungsi, Properti, Variabel:** `camelCase` (mis. `lockByIdsForUpdate()`, `decrementStockGuarded()`).
- **Konstanta Kelas:** `UPPER_SNAKE_CASE` (mis. `ROLE_ADMIN`, `STATUS_SELESAI`).
- **Tabel, Kolom, Indeks, Constraint, Parameter Query/Form, Named Route:** `snake_case` huruf kecil ASCII (`barang_masuk`, `stok_minimum`, `kode_transaksi`; named route memakai notasi titik seperti `barang_keluar.store`).
- **Bahasa Antarmuka & Pesan Bisnis:** Seluruh label UI, pesan error validasi pengguna, pesan flash, dan dokumentasi proyek ditulis dalam **Bahasa Indonesia** yang jelas dan konsisten.

### 2.3 Struktur Direktori Baku
Mengacu pada `ARCHITECTURE.md` §2.2:
- `public/` — **Satu-satunya Document Root** web server (`index.php` Front Controller, `.htaccess`, `assets/css/`, `assets/js/`, `uploads/`).
- `bin/` — Skrip CLI operasional (`migrate.php`, `seed.php`).
- `database/migrations/pgsql/` & `database/migrations/mysql/` — Migrasi DDL bernomor urut (`001_...` s.d. `010_...`) yang harus selalu paralel.
- `database/seeds/` — Seeder PHP berbasis PDO yang idempoten (`RoleSeeder.php`, `AdminUserSeeder.php`, `MasterDataSeeder.php`).
- `src/Config/` — Konfigurasi aplikasi (`AppConfig`, `DatabaseConfig`, `AuthConfig`, `routes.php`).
- `src/Core/` — Mesin MVC kustom (`Application`, `Container`, `Router`, `Request`, `Response`, `View`, `ViewHelpers`, `SessionManager`, `FlashMessage`, `CsrfTokenManager`, `Logger`) dan `src/Core/Database/` (`DatabaseConnection`, `DatabaseDialectInterface`, `PgsqlDialect`, `MysqlDialect`, `TransactionManager`, `Migrator`).
- `src/Exceptions/` — Exception domain & HTTP (`AppException`, `ValidationException`, `InsufficientStockException`, `AuthorizationException`, `NotFoundException`, `CsrfMismatchException`).
- `src/Middleware/` — Pipeline middleware (`MiddlewareInterface`, `AuthMiddleware`, `GuestMiddleware`, `CsrfMiddleware`, `RoleMiddleware`).
- `src/Models/` — Entitas/DTO ringan bertipe kuat mewakili 10 tabel inti.
- `src/Repositories/` — Lapisan akses data PDO + `BaseRepository` (`LaporanRepository` untuk mutasi gabungan `UNION ALL` dan agregasi dashboard/laporan).
- `src/Services/` — Lapisan aturan bisnis & transaksi ACID.
- `src/Controllers/` — Thin controllers.
- `src/Views/` — Template PHP native (`layouts/`, `partials/`, folder per modul, dan `errors/`).
- `storage/logs/` — Log aplikasi (di luar document root, diabaikan oleh `.gitignore`).
- `tests/Unit/` & `tests/Integration/` — Suite pengujian PHPUnit.

### 2.4 Batas Tanggung Jawab Ketat MVC (Wajib Dipatuhi)

Pelanggaran batas lapisan di bawah ini merupakan alasan penolakan ulasan kode (*code review*):

| Lapisan | Tanggung Jawab yang Diizinkan | Yang Dilarang Keras |
|---|---|---|
| **Controller** (`src/Controllers/`) | Membaca input dari `Core\Request` (termasuk paginasi & filter), memanggil `Service`, menangkap exception domain untuk dikonversi menjadi `FlashMessage` + `old()` input + `Response::redirect()` (pola **PRG**), atau mengembalikan `View::render()` / `Response::json()` / `Response::csvDownload()`. | Menulis query SQL, menyuntikkan atau memanggil `PDO` / `Repository` langsung untuk mutasi bisnis, menaruh perhitungan stok/validasi domain, mengakses `$_GET`/`$_POST`/`$_SESSION` mentah secara langsung. |
| **Service** (`src/Services/`) | Mengorkestrasi aturan bisnis (mis. blokir *hard delete* master terpakai, cegah *self-lockout* Admin, batasi `updateOperationalInfo()` khusus `staff_gudang`), melakukan validasi domain, normalisasi kode (`strtoupper`) dan username/email (`strtolower`), menghasilkan `kode_transaksi`, serta membungkus mutasi dalam `TransactionManager::run()`. | Mengakses superglobal HTTP (`$_POST`, `$_GET`, `$_FILES`, `$_SESSION`), merender HTML, atau mengembalikan objek `Response` HTTP. |
| **Repository & Model** (`src/Repositories/`, `src/Models/`) | **Repository:** Menjalankan query PDO terparameterisasi + `DatabaseDialectInterface`, pemetaan baris hasil ke array/Model DTO, validasi `ORDER BY` via *whitelist* di `BaseRepository`, serta operasi lock `SELECT ... FOR UPDATE` / `decrementStockGuarded()`. **Model:** DTO/entitas bertipe kuat + helper domain murni (seperti label status stok). | **Repository:** Menentukan keputusan bisnis/RBAC atau mengabaikan prepared statements. **Model:** Pola *Active Record* yang memegang koneksi `PDO` atau menjalankan query sendiri. |
| **View** (`src/Views/`) | Merender markup HTML, menyusun layout/partial, memanggil helper `e()`, `csrf_field()`, `method_field()`, `old()`, `route()`, `can()`, dan menampilkan flash/validasi. | Menjalankan query database, memanggil `Service`/`Repository`, melakukan logika mutasi stok, atau mencetak variabel dinamis tanpa `e()`. |

---

## 3. Aturan Kompatibilitas Database Ganda (PostgreSQL & MySQL)

Aplikasi bersifat **PostgreSQL-first, Dual-Driver Portable**: seluruh fitur wajib berjalan identik di **PostgreSQL 15+** (`DB_DRIVER=pgsql`) dan **MySQL 8.0.16+** (`DB_DRIVER=mysql`, engine `InnoDB`, charset `utf8mb4`).

### 3.1 Konfigurasi PDO Wajib (`DatabaseConnection`)
Setiap koneksi PDO untuk kedua driver **wajib** mengaktifkan opsi berikut (`ARCHITECTURE.md` §4.2):
```php
[
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_STRINGIFY_FETCHES  => false,
]
```
Selain itu, segera setelah instansiasi `PDO`, `DatabaseConnection` mengeksekusi pengaturan sesi per driver:
- **PostgreSQL:** `SET client_encoding = 'UTF8';` dan `SET TIME ZONE '...';`
- **MySQL:** `SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;`, `SET time_zone = '...';`, dan mode SQL ketat (`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`).

### 3.2 Aturan Wajib Prepared Statements
- **100% Query Terparameterisasi:** Seluruh kueri SQL wajib menggunakan `$pdo->prepare(...)` + parameter binding (`execute($params)` atau `bindValue()`).
- **Dilarang Interpolasi String SQL:** Jangan pernah menyisipkan variabel PHP (baik input pengguna, ID, tanggal, maupun string filter) ke dalam string SQL melalui konkatenasi `.` atau interpolasi `"{$var}"`.
- **Pencarian `LIKE`/`ILIKE`:** Karakter wildcard literal `%`, `_`, dan `\` pada input pencarian pengguna wajib di-escape sebelum dibungkus `%{$escaped}%` lalu dikirim sebagai parameter terikat `:keyword`.
- **`ORDER BY` Dinamis:** Nama kolom pengurutan tidak bisa diikat sebagai parameter PDO, sehingga **wajib** dicocokkan terhadap *whitelist* eksplisit per Repository di `BaseRepository`, divalidasi arahnya hanya `'ASC'` atau `'DESC'`, dan dibungkus melalui `DatabaseDialectInterface::quoteIdentifier()`.

### 3.3 Matriks Fitur SQL yang BOLEH vs DILARANG

| Aspek SQL | Yang **BOLEH** (Wajib Dipakai) | Yang **DILARANG** (Pemicu Bug PgSQL/MySQL) |
|---|---|---|
| **Boolean (`is_active`)** | DDL: `BOOLEAN` (PgSQL) / `TINYINT(1)` (MySQL). Literal SQL statis: `TRUE` / `FALSE`. Binding PDO via `DatabaseDialectInterface::bindBool()` (`PDO::PARAM_BOOL` di PgSQL, `PDO::PARAM_INT` `1`/`0` di MySQL). Normalisasi hasil baca ke `(bool)` di PHP. | Membandingkan boolean dengan string `'t'`/`'f'`, mengirim `bool` PHP mentah tanpa `bindBool()` (berisiko gagal/berubah di MySQL dengan `EMULATE_PREPARES=false`), atau memakai `is_active = '1'`. |
| **Timestamp & Tanggal** | DDL: `TIMESTAMP(0)` (PgSQL) / `DATETIME` (MySQL) untuk audit waktu, dan `DATE` untuk `tanggal_masuk`/`tanggal_keluar`. Nilai `created_at`, `updated_at`, `last_login_at`, `dibatalkan_pada` dibangkitkan dari PHP (`DateTimeImmutable` format `Y-m-d H:i:s` sesuai `APP_TIMEZONE`). Agregasi periode grafik wajib lewat `DatabaseDialectInterface::dateFormatPeriod()`. | Memakai tipe `TIMESTAMP` MySQL (kena batas tahun 2038 dan auto-update implisit), `ON UPDATE CURRENT_TIMESTAMP`, trigger waktu DB, atau memanggil fungsi format tanggal vendor (`TO_CHAR` / `DATE_FORMAT` / `DATE_TRUNC` / `YEAR()`) langsung di Repository. |
| **Pagination** | Sintaks standar ANSI: `LIMIT :limit OFFSET :offset` dengan binding eksplisit `PDO::PARAM_INT` untuk `:limit` dan `:offset`. | Sintaks `LIMIT :offset, :limit` (khusus MySQL, error di PostgreSQL) atau interpolasi angka paginasi langsung ke string SQL. |
| **Pencarian *Case-Insensitive*** | Memanggil helper `DatabaseDialectInterface::caseInsensitiveLikeExpr($col, $param)` (`ILIKE` di `PgsqlDialect`, `LIKE` di `MysqlDialect`), atau ekspresi seragam `LOWER(kolom) LIKE LOWER(:param)` jika sesuai indeks. | Menulis `ILIKE` langsung dalam query Repository (error di MySQL) atau memakai `kolom LIKE :kw` di PgSQL sambil mengasumsikan *case-insensitive* (PgSQL `LIKE` bersifat *case-sensitive*!). |
| **Normalisasi Unik** | Menormalisasi `username` & `email` ke `strtolower()` dan `kode_*` (SKU, kategori, lokasi, pemasok, transaksi) ke `strtoupper()` di Service sebelum cek unik/simpan. | Mengandalkan kolasi database untuk menegakkan keunikan *case-insensitive* tanpa normalisasi aplikasi (PgSQL peka huruf besar/kecil secara default). |
| **Pengambilan ID `INSERT`** | Memanggil `DatabaseDialectInterface::insertAndGetId($pdo, $sql, $params, $table)` (`RETURNING id` / `fetchColumn()` pada `PgsqlDialect` vs `lastInsertId()` pada `MysqlDialect`). | Memanggil `$pdo->lastInsertId()` mentah tanpa nama sequence atau menaruh `RETURNING id` langsung di SQL Repository (error di MySQL). |
| **Row Locking Konkuren** | Di dalam `TransactionManager::run()`, mengunci baris dengan `SELECT ... FROM barang WHERE id IN (...) ORDER BY id ASC FOR UPDATE` (plus guard `WHERE id = :id AND stok >= :qty`). | `LOCK TABLES` (MySQL-only), query baca-lalu-kurangi stok tanpa `FOR UPDATE`, atau mengunci beberapa `barang_id` tanpa `ORDER BY id ASC` (berisiko *deadlock*). |
| **Enumerasi Nilai** | `VARCHAR(20)`/`VARCHAR(30)` + `CHECK (kolom IN (...))` pada kedua DBMS. | Tipe `ENUM(...)` MySQL atau `CREATE TYPE ... AS ENUM` PostgreSQL. |
| **Upsert / Seeder Idempoten** | Pola portabel cek keberadaan dulu (`SELECT id FROM ... WHERE kunci = :kunci`) sebelum `INSERT` di dalam transaksi PDO. | `INSERT ... ON CONFLICT DO NOTHING` (PgSQL-only), `INSERT IGNORE`, atau `ON DUPLICATE KEY UPDATE` (MySQL-only). |
| **Quoting Identifier** | Menulis nama tabel/kolom `snake_case` tanpa tanda kutip dalam query tetap; gunakan `DatabaseDialectInterface::quoteIdentifier()` hanya untuk kolom `ORDER BY` ter-whitelist. | Menulis backtick `` `kolom` `` (error di PgSQL) atau double-quote `"kolom"` sembarangan (error di MySQL non-ANSI mode). |
| **Agregasi & `GROUP BY`** | Cantumkan seluruh kolom non-agregat pada `SELECT` ke dalam klausa `GROUP BY` agar lolos PostgreSQL maupun `ONLY_FULL_GROUP_BY` MySQL. | `SELECT a, b, SUM(c) ... GROUP BY a` (akan gagal di PgSQL dan MySQL 8 strict). |
| **Nilai Moneter** | `NUMERIC(15, 2)` (PgSQL) / `DECIMAL(15, 2)` (MySQL) di DDL; validasi presisi non-negatif di PHP. | `FLOAT` atau `DOUBLE` (risiko galat pembulatan). |

### 3.4 Aturan Ketat Pembaruan Skema & Migrasi
1. **Sinkronisasi Ganda Wajib (PgSQL + MySQL + Dokumen):** Setiap penambahan atau perubahan skema database **wajib** dilakukan secara bersamaan di **tiga tempat** dalam satu paket perubahan:
   - `database/migrations/pgsql/NNN_<deskripsi>.sql`
   - `database/migrations/mysql/NNN_<deskripsi>.sql`
   - `DATABASE_SCHEME.md` (perbarui bagian Kamus Data, ERD Mermaid bila relasi/kolom berubah, serta skrip DDL PostgreSQL dan MySQL).
2. **Konvensi Penamaan Constraint & Indeks Unik Global:** Seluruh nama constraint wajib berawalan nama tabel (`pk_<table>`, `fk_<table>_<target>`, `uq_<table>_<col>`, `ck_<table>_<rule>`, `idx_<table>_<col>`) agar tidak bertabrakan di level skema MySQL maupun PostgreSQL.
3. **Batas 10 Tabel Inti:** Jangan menambah tabel domain bisnis baru di luar 10 tabel inti (`roles`, `users`, `kategori_barang`, `lokasi`, `pemasok`, `barang`, `barang_masuk`, `detail_barang_masuk`, `barang_keluar`, `detail_barang_keluar`) tanpa keputusan arsitektur/produk eksplisit. Tabel teknis runner migrasi (`schema_migrations`) adalah pengecualian infrastruktur yang dikelola `Core\Database\Migrator`.
4. **Integritas Referensial (`ON DELETE RESTRICT`):** Seluruh Foreign Key wajib mempertahankan `ON DELETE RESTRICT` (umumnya `ON UPDATE CASCADE`; khusus kolom FK yang juga ikut dalam `CHECK` constraint seperti `dibatalkan_oleh` wajib `ON UPDATE RESTRICT` agar valid di MySQL 8.0.16+). Jangan mengganti FK ke `ON DELETE CASCADE` pada transaksi atau master data karena akan merusak jejak audit stok.
5. **Tidak Ada Trigger/Stored Procedure Bisnis:** Pembaruan `barang.stok` dan `updated_at` selalu dikelola di lapisan Service PHP melalui `TransactionManager`, tidak pernah via trigger database.

---

## 4. Aturan Implementasi UI/UX Mengacu pada `DESIGN.md`

Seluruh tampilan berada di `src/Views/` dengan stylesheet tunggal `public/assets/css/app.css` dan script ringan `public/assets/js/app.js` serta `public/assets/js/transaction-items.js`.

### 4.1 Larangan Framework Frontend Berat
- **Dilarang keras** menambahkan React, Vue, Svelte, Angular, Bootstrap, Tailwind CSS, jQuery, atau bundler/CDN eksternal tanpa persetujuan eksplisit.
- Ikon menggunakan **SVG inline** gaya garis seragam (`stroke-width: 1.75` atau `1.5`, `stroke-linecap="round"`, `stroke-linejoin="round"`) melalui partial/helper PHP tanpa library ikon eksternal berbasis JS.
- Font (`Outfit` / `Plus Jakarta Sans`) disajikan lokal dari `public/assets/fonts/` dengan fallback bersih ke `system-ui` agar patuh terhadap kebijakan `Content-Security-Policy: 'self'`.

### 4.2 Penggunaan Token Desain CSS (`DESIGN.md` §2 & §9)
Wajib menggunakan CSS Custom Properties dari `:root` di `public/assets/css/app.css` — **jangan hardcode warna hex berulang** di file view atau inline `style=""`:
- **Bingkai & Permukaan:** `--ink-900` (`#18181A`), `--ink-800` (`#28272C`), `--ink-700` (`#333237`), `--canvas` (`#F5F5F5`), `--surface` (`#FFFFFF`), `--surface-hover` (`#FAFAFB`), `--border-subtle` (`#ECECEF`), `--border-control` (`#D8D8DF`).
- **Aksen Acid-Lime Terkendali:** `--lime-400` (`#F1FF74`), `--lime-300` (`#E8FD7E`), `--lime-brand` (`#E3F63A`), `--lime-wash` (`#F1F5DA`), `--chart-in-stroke` (`#849B00`).
- **Semantik Status:** `--positive-bg`/`--positive-fg` (`#D2FDE1` / `#166534`), `--positive-on-dark-bg`/`--positive-on-dark-fg` (`#2E4734` / `#7BE0A0`), `--warning-bg`/`--warning-fg` (`#F4E5CE` / `#8A4B08`), `--danger-bg`/`--danger-fg` (`#F2DEDD` / `#B4232C`), `--info-bg`/`--info-fg` (`#E6EEFA` / `#1E40AF`).
- **Tipografi & Angka:** Gunakan skala `--fs-title` s.d. `--fs-overline`, bobot terbatas `400`/`500`/`600`, dan terapkan kelas `.tabular-nums` (`font-variant-numeric: tabular-nums`) pada **semua** angka KPI, kolom `stok`, `stok_minimum`, `jumlah`, dan harga.

### 4.3 Prinsip Aksesibilitas Wajib (WCAG 2.1 AA)
1. **Kontras Warna Minimal 4.5:1:**
   - Wajib gunakan `--text-muted` (`#6B6B72`), bukan abu pucat (`#8C8C92`).
   - **Dilarang keras** menggunakan `--lime-400` (`#F1FF74`) atau `--lime-brand` (`#E3F63A`) sebagai warna teks di atas latar putih/terang (`#FFFFFF` / `#F5F5F5`).
2. **Jangan Andalkan Warna Saja:** Setiap badge status stok (`● Tersedia`, `▲ Menipis`, `✕ Habis`), kondisi aset (`Baik`, `Rusak Ringan`, `Dalam Perbaikan`, `Rusak Berat`), jenis mutasi (`+ Masuk`, `- Keluar`), dan status transaksi (`✓ Selesai`, `✕ Dibatalkan`) wajib memiliki **label teks dan/atau ikon**.
3. **Navigasi Keyboard & Fokus:**
   - Layout `app.php` wajib memiliki tautan `.skip-link` (*Lewati ke konten utama*).
   - Seluruh tombol, tautan, chip, dan input wajib mempertahankan `:focus-visible` (`2px solid #18181A` di permukaan terang; `2px solid #F1FF74` di permukaan gelap).
   - Modal konfirmasi memakai elemen `<dialog>` HTML5 native agar pengelolaan fokus dan tombol `Esc` bekerja bawaan browser.
4. **Screen Reader & Live Regions:**
   - Flash pesan `error`/`warning` memakai `role="alert"`; pesan `success`/`info` memakai `role="status"`.
   - **Pesan error validasi transaksi tidak boleh auto-dismiss** (petugas harus sempat membaca item mana yang bermasalah).
   - Validasi stok real-time di `transaction-items.js` memperbarui wadah `aria-live="polite"`.
   - Grafik tren Dashboard wajib disertai alternatif tabel HTML aksesibel (mis. lewat toggle/elemen `<details>`).

### 4.4 Konsistensi Komponen, Layar, & Kebersihan Domain
- **Shell & KPI Hero:** Pertahankan tepat **1 kartu KPI gelap (`.card--dark`)** di posisi pertama baris KPI Dashboard; kartu lainnya datar putih (`.card`, tanpa bayangan berat).
- **Tabel Data (`.data-table`):** Tanpa *zebra striping* dan tanpa border vertikal berat; bungkus dengan `.table-wrap` agar responsif di tablet/mobile.
- **Form Halaman Penuh vs Dialog:** Gunakan halaman terpisah (`create.php`, `edit.php`) dengan pola **Post-Redirect-Get (PRG)** + `old()` untuk CRUD dan transaksi multi-item. Gunakan `<dialog>` hanya untuk konfirmasi nonaktif/aktif dan konfirmasi **Pembatalan (Void)** transaksi dengan kolom wajib `alasan_batal`.
- **Form Barang Keluar:** Tampilkan `stok tersedia` + `satuan` secara jelas di setiap baris, cegah duplikasi `barang_id` lintas baris, tampilkan estimasi sisa stok, dan nonaktifkan tombol simpan saat submit (*anti double-submit*).
- **Mode Responsif & Cetak:** Dukung breakpoint Desktop (`>= 1024px`), Tablet (`768px–1023px` dengan drawer sidebar dan target sentuh `40px–44px`), Mobile (`< 768px` dengan baris item form bertumpuk), dan `layouts/print.php` + `@media print` bersih tanpa sidebar/tombol navigasi.
- **Larangan Elemen Demo Lama:** Dilarang memunculkan elemen referensi lama *Vault* seperti kartu promo *"Look For Pro ?"*, *"AI Restock Recommendation"*, *"Still Not Arrived"*, atau menu *Shipment / Customers / Store*.

---

## 5. Checklist Keamanan & Otorisasi RBAC Wajib

Setiap pull request atau fitur yang menyentuh rute, form, query, atau tampilan wajib lolos seluruh poin checklist keamanan berikut:

- [ ] **Penegakan RBAC 3 Peran di Server (`RoleMiddleware`):**
  - Setiap rute sensitif wajib diproteksi `AuthMiddleware` dan `RoleMiddleware` sesuai matriks pada `PRD.md` §3.2 dan `ARCHITECTURE.md` §6.3:
    - `admin`: Akses penuh seluruh modul, manajemen `users`/`roles`, CRUD master data, transaksi masuk/keluar, dan hak eksklusif **Pembatalan (*Void*)** transaksi.
    - `staff_gudang`: Catat & lihat transaksi masuk/keluar, lihat master data, ubah **hanya** info operasional barang (`lokasi_id`, `kondisi`, `keterangan`) lewat `/barang/{id}/operasional` **tanpa bisa mengubah `stok`/`stok_minimum`**, lihat laporan operasional (`/laporan/mutasi`, `/laporan/stok`, `/laporan/print`) & cetak bukti transaksi; **ditolak (`403`)** pada `/users/*`, mutasi master kategori/lokasi/pemasok, tambah/edit penuh/nonaktif barang, endpoint `void`, serta laporan manajerial & ekspor CSV (`/laporan/masuk`, `/laporan/keluar`, `/laporan/aset`, `/laporan/export`).
    - `pimpinan`: Akses **100% read-only** pada dashboard, daftar/detail barang, daftar/detail transaksi, cetak bukti, serta laporan penuh + ekspor CSV; **ditolak (`403`)** pada seluruh aksi tulis/mutasi kecuali ubah password profil sendiri dan logout.
  - Menyembunyikan tombol via `can()` di View **bukanlah** kontrol keamanan; penegakan server (respons HTTP `403`) adalah wajib.
- [ ] **Proteksi CSRF pada Semua Mutasi (`CsrfMiddleware`):**
  - Seluruh permintaan `POST`, `PUT`, `PATCH`, dan `DELETE` (termasuk `POST /login` dan `POST /logout`) wajib divalidasi tokennya via `CsrfTokenManager::verify()` menggunakan perbandingan *constant-time* `hash_equals()`.
  - Semua form HTML mutasi wajib menyertakan `<?= csrf_field() ?>`.
  - Pembacaan `_method` override (`PUT`/`PATCH`/`DELETE`) hanya boleh diproses **setelah** validasi CSRF lolos.
- [ ] **Output Escaping Anti-XSS & Security Headers:**
  - 100% data dinamis dari database, query string, flash message, atau `old()` wajib dicetak dengan `<?= e($value) ?>` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
  - `Response` mengirim header `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, dan `Content-Security-Policy` `'self'` tanpa inline script bebas.
- [ ] **Keamanan Autentikasi, Password, & Sesi:**
  - Password wajib di-hash dengan `password_hash($password, PASSWORD_DEFAULT)` (Bcrypt/Argon2id), diverifikasi via `password_verify()`, dan dicek `password_needs_rehash()`. Minimal 8 karakter ditegakkan di `AuthService` dan `UserService`.
  - **Jangan pernah** menyimpan password plaintext di database, log, maupun file seeder/migrasi (`AdminUserSeeder` membaca env `SEED_ADMIN_PASSWORD` atau input aman).
  - Login wajib memverifikasi `users.is_active === true`, menampilkan pesan error generik tanpa membocorkan mana yang salah, dan memanggil `session_regenerate_id(true)` saat login serta saat ganti password.
  - Cookie sesi wajib `HttpOnly`, `SameSite=Lax`, `Secure` (di produksi/HTTPS), dengan `session.use_only_cookies = 1`, `session.use_strict_mode = 1`, dan pemeriksaan *idle timeout* di `AuthMiddleware` (plus re-cek `is_active` & `role_kode` terbaru dari DB).
  - **Anti Self-Lockout Admin:** `UserService` menolak penonaktifan diri sendiri atau penurunan peran Admin aktif terakhir.
- [ ] **Validasi Input Server-Side & Integritas Data:**
  - Jangan pernah percaya validasi JavaScript saja. Semua tipe data, panjang teks, format email, keunikan kode/username/email, nilai enum (`jenis_barang`, `kondisi`, `status`), dan rentang numerik wajib divalidasi ulang di `Service`.
  - Master data yang sudah direferensikan (`kategori_barang`, `lokasi`, `pemasok`, `barang`, `users`) dilarang dihapus permanen — arahkan ke penonaktifan (`is_active = false`).
- [ ] **Pencegahan Stok Negatif (Pertahanan 3 Lapis):**
  - Validasi pra-transaksi (min. 1 item, `jumlah >= 1`, tidak ada `barang_id` duplikat).
  - Lapis 1: `SELECT ... FROM barang WHERE id IN (...) ORDER BY id ASC FOR UPDATE` di dalam `TransactionManager::run()`.
  - Lapis 2: `UPDATE barang SET stok = stok - :qty, updated_at = :now WHERE id = :id AND stok >= :qty` dengan verifikasi `$stmt->rowCount() === 1` (jika gagal, `ROLLBACK` total seluruh transaksi).
  - Lapis 3: Constraint database `CHECK (stok >= 0)` (`ck_barang_stok_nonneg`).
  - Pada **Pembatalan (*Void*) Barang Masuk**, wajib verifikasi seluruh item masih memiliki `barang.stok >= detail_barang_masuk.jumlah` dalam lock sebelum mengurangi stok; jika tidak cukup, `ROLLBACK` dan tolak pembatalan.
- [ ] **Keamanan Ekspor CSV, File Upload, Document Root, & Logging:**
  - `Response::csvDownload()` wajib menyertakan BOM UTF-8 bila diperlukan dan men-sanitasi sel yang diawali `=`, `+`, `-`, `@`, `\t`, `\r` dengan awalan `'` (*anti CSV Formula Injection*).
  - Jika fitur foto barang diaktifkan, `UploadService` wajib memeriksa `UPLOAD_ERR_OK`, batas ukuran, `finfo_file()` (`image/jpeg`, `image/png`, `image/webp`), `getimagesize()`, serta memberi nama acak `bin2hex(random_bytes(16))` di folder tanpa eksekusi PHP.
  - Web server Document Root **wajib** mengarah ke `public/` agar `.env`, `src/`, `database/`, `storage/`, dan `vendor/` tertutup dari akses HTTP langsung.
  - `Logger` dan halaman error produksi (`APP_DEBUG=false`) **dilarang** menampilkan atau mencatat stack trace DB ke pengguna akhir serta dilarang menulis password, token CSRF, atau kredensial DB ke `storage/logs/app.log`.

---

## 6. Alur Kerja Pengembangan, Standar Commit/PR, Verifikasi, & Definition of Done

### 6.1 Alur Kerja Implementasi per Tugas
1. **Pahami Tugas & Acuan:** Baca deskripsi tiket serta bagian terkait di `PRD.md`, `DATABASE_SCHEME.md`, `ARCHITECTURE.md`, dan `DESIGN.md`.
2. **Periksa Dampak Skema:** Jika menyentuh tabel/kolom, pastikan migrasi `pgsql/` & `mysql/` serta `DATABASE_SCHEME.md` tetap sinkron.
3. **Implementasi Lapisan dari Dalam ke Luar:**
   - Model DTO (`src/Models/`) & Repository PDO portabel (`src/Repositories/`).
   - Service bisnis + transaksi atomik (`src/Services/`) beserta Exception domain (`src/Exceptions/`).
   - Rute & Middleware (`src/Config/routes.php`, `src/Middleware/`) + Controller tipis (`src/Controllers/`).
   - View PHP native + escaping + CSS/JS ringan (`src/Views/`, `public/assets/`) sesuai `DESIGN.md`.
4. **Tulis/Perbarui Pengujian:** Tambahkan Unit Test (`tests/Unit/`) untuk aturan bisnis/validasi dan Integration Test (`tests/Integration/`) bila menyentuh query/transaksi database.
5. **Verifikasi Menyeluruh:** Jalankan linting, migrasi & pengujian pada **PostgreSQL dan MySQL**, serta pemeriksaan tampilan browser sebelum menutup tugas.

### 6.2 Standar Penulisan Commit & Pull Request (PR)
- **Format Commit (Conventional Commits):**
  ```text
  <tipe>(<lingkup>): <ringkasan singkat imperatif maksimal 72 karakter>

  [opsional: penjelasan mengapa perubahan dilakukan dan dampak PgSQL/MySQL]
  ```
  Tipe baku yang digunakan:
  - `feat`: penambahan fitur baru (mis. `feat(barang-keluar): tambah transaksi keluar atomik multi-item`)
  - `fix`: perbaikan bug (mis. `fix(laporan): sanitasi karakter awal formula pada ekspor csv`)
  - `refactor`: restrukturisasi kode tanpa mengubah perilaku eksternal
  - `docs`: pembaruan dokumentasi (`PRD.md`, `DATABASE_SCHEME.md`, `ARCHITECTURE.md`, `DESIGN.md`, `AGENTS.md`)
  - `test`: penambahan atau perbaikan unit/integration tests
  - `style`: penyesuaian CSS/UI tanpa mengubah logika bisnis
  - `security`: penguatan RBAC, CSRF, XSS, atau konfigurasi sesi
  - `chore`: pembaruan konfigurasi `composer.json`, `.env.example`, atau skrip `bin/`
- **Aturan Commit Atomik:** Satu commit fokus pada satu perubahan logis yang utuh dan lolos `php -l`. Jangan pernah mencampur perubahan eksperimental, kredensial `.env`, atau file log ke dalam commit.
- **Standar Deskripsi PR:** Setiap PR wajib mencantumkan:
  1. Ringkasan perubahan & referensi tiket/modul PRD.
  2. Daftar perubahan skema/migrasi (atau pernyataan *"Tidak ada perubahan skema"*).
  3. Bukti verifikasi: hasil `php -l`, hasil PHPUnit Unit + Integration pada **PostgreSQL (`pgsql`)** dan **MySQL (`mysql`)**, serta catatan uji tampilan/RBAC di browser.

### 6.3 Prosedur Verifikasi Wajib
Saat kode aplikasi sudah tersedia di repositori, jalankan pemeriksaan berikut setelah suntingan terakhir:

1. **Verifikasi Sintaks PHP (Linting) & Autoload PSR-4:**
   ```bash
   find src bin public tests database/seeds -type f -name '*.php' -print0 | xargs -0 -n1 php -l
   composer dump-autoload --strict-psr
   ```
2. **Verifikasi Migrasi & Seeder pada Kedua Database:**
   - Uji dengan konfigurasi PostgreSQL (`DB_DRIVER=pgsql`):
     ```bash
     DB_DRIVER=pgsql php bin/migrate.php --status
     DB_DRIVER=pgsql php bin/migrate.php
     DB_DRIVER=pgsql php bin/seed.php
     ```
   - Uji dengan konfigurasi MySQL 8+ (`DB_DRIVER=mysql`):
     ```bash
     DB_DRIVER=mysql php bin/migrate.php --status
     DB_DRIVER=mysql php bin/migrate.php
     DB_DRIVER=mysql php bin/seed.php
     ```
3. **Verifikasi Pengujian Otomatis (PHPUnit):**
   ```bash
   vendor/bin/phpunit --testsuite Unit
   DB_DRIVER=pgsql vendor/bin/phpunit --testsuite Integration
   DB_DRIVER=mysql vendor/bin/phpunit --testsuite Integration
   ```
   *(Jika salah satu server DBMS belum tersedia di lingkungan lokal saat itu, catat dengan jujur cakupan yang dijalankan dan tandai keterbatasan pengujian driver yang belum teruji.)*
4. **Verifikasi Tampilan Browser & Aksesibilitas:**
   - Buka halaman yang terdampak melalui web server yang Document Root-nya diarahkan ke `public/` (atau server dev `php -S 127.0.0.1:8000 -t public`).
   - Periksa tata letak pada **Desktop (`>= 1024px`)**, **Tablet (`768px–1023px`)**, **Mobile (`< 768px`)**, serta mode cetak (`@media print` / route `/print`) jika relevan.
   - Uji navigasi keyboard (`Tab`, `Enter`, `Esc`, terlihatnya `skip-link` dan `:focus-visible`), tidak ada error di console browser maupun `storage/logs/app.log`, dan uji kontrol akses untuk ketiga peran (`admin`, `staff_gudang`, `pimpinan`) termasuk memastikan akses langsung URL tanpa wewenang membalas **HTTP `403`**.

### 6.4 Definition of Done (DoD)
Sebuah tugas implementasi dinyatakan **SELESAI** hanya apabila seluruh butir berikut terpenuhi:
1. **Kesesuaian Spesifikasi:** Seluruh acceptance criteria modul terkait di `PRD.md` dan desain UI di `DESIGN.md` terpenuhi tanpa fitur fiktif di luar cakupan.
2. **Kualitas Kode & Batas MVC:** Semua file PHP baru/diubah memakai `declare(strict_types=1);`, type hints penuh, standar PSR-12 & PSR-4 `Venom\AldoInventoryManagement\`, serta tidak melanggar pemisahan Controller / Service / Repository / View.
3. **Kompatibilitas PostgreSQL & MySQL:** Tidak ada SQL spesifik satu vendor; query memakai PDO prepared statements + `DatabaseDialectInterface`; bila ada perubahan skema, file migrasi `pgsql/`, `mysql/`, dan `DATABASE_SCHEME.md` diperbarui serentak.
4. **Keamanan Terverifikasi:** RBAC 3 peran ditegakkan di server (`RoleMiddleware`), semua form mutasi dilindungi CSRF, semua output di-escape dengan `e()`, input divalidasi di server, dan tidak ada jalur yang memungkinkan `barang.stok < 0`.
5. **Pengujian & Linting Lulus:** `php -l` bersih tanpa error; Unit Test & Integration Test relevan lulus pada `pgsql` dan `mysql`; pemeriksaan browser bebas error HTTP 500, error console JS, dan pelanggaran kontras/layout.
6. **Kebersihan Repositori:** Tidak ada `.env` berisi rahasia, dump debug (`var_dump`/`dd`), file sementara, atau perubahan di luar cakupan tugas yang tertinggal di `git status`.
