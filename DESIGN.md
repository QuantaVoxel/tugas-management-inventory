# Panduan Sistem Desain UI/UX (`DESIGN.md`) — Sistem Manajemen Inventaris Barang

**Versi Dokumen:** 2.0  
**Status:** Disetujui sebagai Acuan Antarmuka Implementasi PHP Native MVC (`src/Views/` & `public/assets/`)  
**Proyek:** `aldo_inventory_management` (`Venom\AldoInventoryManagement\`)  
**Tumpukan Antarmuka:** View PHP Native + CSS Custom Properties (`app.css`) + Vanilla JS Ringan (`app.js`, `transaction-items.js`) tanpa ketergantungan framework JS berat  
**Acuan Terkait:** [`PRD.md`](PRD.md) · [`DATABASE_SCHEME.md`](DATABASE_SCHEME.md) · [`ARCHITECTURE.md`](ARCHITECTURE.md) · [`docs/ui-principal.png`](docs/ui-principal.png)

---

## Daftar Isi

1. [Ringkasan & Adaptasi Prinsip Referensi](#1-ringkasan--adaptasi-prinsip-referensi)
2. [Sistem Warna & Kepatuhan Aksesibilitas (WCAG 2.1 AA)](#2-sistem-warna--kepatuhan-aksesibilitas-wcag-21-aa)
3. [Tipografi, Skala, dan Ikonografi](#3-tipografi-skala-dan-ikonografi)
4. [Bentuk, Garis Tepi, dan Elevasi](#4-bentuk-garis-tepi-dan-elevasi)
5. [Arsitektur Informasi & Navigasi Sidebar Berbasis 3 Peran](#5-arsitektur-informasi--navigasi-sidebar-berbasis-3-peran)
6. [Rancangan Tata Letak (Wireframe ASCII) & Spesifikasi UX Layar Inti](#6-rancangan-tata-letak-wireframe-ascii--spesifikasi-ux-layar-inti)
7. [Katalog Komponen & Pola Interaksi](#7-katalog-komponen--pola-interaksi)
8. [Panduan Responsivitas & Mode Cetak](#8-panduan-responsivitas--mode-cetak)
9. [Starter CSS Custom Properties & Komponen Dasar (`app.css`)](#9-starter-css-custom-properties--komponen-dasar-appcss)
10. [Daftar Do / Don't UI/UX Sistem Manajemen Inventaris Barang](#10-daftar-do--dont-uiux-sistem-manajemen-inventaris-barang)

---

## 1. Ringkasan & Adaptasi Prinsip Referensi

**Sistem Manajemen Inventaris Barang** adalah aplikasi web operasional gudang dan aset kantor internal untuk mengelola **barang habis pakai**, **aset tetap**, **kategori barang**, **lokasi penyimpanan**, **pemasok**, **transaksi barang masuk**, **transaksi barang keluar**, **laporan mutasi**, serta **pengguna & peran**.

Dokumen ini mengadopsi **prinsip bahasa visual** dari gambar referensi [`docs/ui-principal.png`](docs/ui-principal.png), namun **disesuaikan 100%** dengan kebutuhan nyata alur kerja inventaris pada [`PRD.md`](PRD.md) dan [`ARCHITECTURE.md`](ARCHITECTURE.md).

### 1.1 Prinsip Visual yang Dipertahankan

1. **Bingkai Gelap, Kanvas Terang (*Dark Frame, Light Canvas*):** Navigasi sidebar dan satu kartu KPI utama (*hero card*) menggunakan permukaan gelap (`#18181A` / `#28272C` / `#333237`), sementara seluruh area kerja, tabel, formulir, dan pembacaan data mendalam berada di atas panel kanvas terang (`#F5F5F5`) dengan kartu putih (`#FFFFFF`).
2. **Satu Kartu Hero Gelap per Baris KPI:** Pada baris ringkasan KPI Dashboard, kartu pertama diinversi gelap (`#28272C`) sebagai jangkar fokus visual, sedangkan tiga kartu KPI lainnya berwarna putih.
3. **Aksen Acid-Lime Bermakna:** Warna lime (`#F1FF74` / `#E3F63A`) digunakan secara hemat sebagai penanda fokus aktif (item sidebar aktif, lingkaran ikon pada latar gelap/kontras, indikator garis utama grafik Barang Masuk), bukan sekadar hiasan.
4. **Geometri Pill & Sudut Lembut:** Elemen interaktif (tombol, chip filter, tab, badge status, kotak pencarian) berbentuk pill penuh (`999px`), avatar/thumbnail berbentuk lingkaran (`50%`), sedangkan kartu dan wadah data menggunakan sudut membulat lembut (`12px–14px`).
5. **Padat namun Lega (*Dense but Breathable*):** Banyak informasi operasional tampil sekaligus tanpa terasa sesak berkat padding kartu konsisten, jarak antar-kartu terukur, dan tabel bersih tanpa garis batas berat maupun *zebra striping*.

### 1.2 Penyesuaian Konteks dari Referensi Awal

Elemen demo SaaS/penjualan yang terdapat pada gambar referensi `docs/ui-principal.png` **dihapus seluruhnya** dan diganti dengan fitur operasional inventaris:

| Elemen Referensi Lama (Tidak Dipakai) | Pengganti di Sistem Manajemen Inventaris Barang |
|---|---|
| Brand demo *"Vault"* & menu *Shipment / Customers / Store* | Brand **Aldo Inventaris** dengan menu: *Dashboard, Barang & Aset, Kategori Barang, Lokasi Penyimpanan, Pemasok, Barang Masuk, Barang Keluar, Laporan, Pengguna & Peran, Profil & Keluar* |
| Kartu promo *"Look For Pro ? / Upgrade Now"* di sidebar | **Panel Info Peran & Status Sistem** (badge peran aktif: `Admin` / `Staff Gudang` / `Pimpinan`, indikator lingkungan/driver DB aktif atau tautan cepat stok kritis) |
| KPI *Total Orders / Already Delivered / Product Return / Turnover Rate* | 4 KPI Inventaris: **Total Jenis Barang/Aset** (Hero Dark), **Total Stok Tersedia**, **Barang Masuk Bulan Ini**, **Stok Menipis / Habis** |
| Grafik *$ Stock Volume vs Consume Rate* (nilai mata uang penjualan) | **Tren Barang Masuk vs Barang Keluar** (satuan unit/transaksi per hari/minggu/bulan, dengan tabel alternatif aksesibel) |
| Kartu *"AI Restock Recommendation"* & *"Still Not Arrived"* | Daftar **Stok Menipis & Perlu Restock** (berdasarkan `stok <= stok_minimum`) dan **Ringkasan Kondisi Aset / Transaksi Terbaru** |
| Tabel *"Sales & Order"* dan *"Custom Tags & Labels"* | Tabel **Transaksi Terbaru** (gabungan `barang_masuk` & `barang_keluar`) dan tabel master **Barang & Aset** dengan filter kategori, lokasi, serta status stok |

---

## 2. Sistem Warna & Kepatuhan Aksesibilitas (WCAG 2.1 AA)

### 2.1 Palet Inti (*Core Palette*)

| Token CSS | Nilai Hex | Penggunaan Utama |
|---|---|---|
| `--ink-900` | `#18181A` | Latar luar bingkai aplikasi, halaman login (panel aksen/luar), teks paling tegas |
| `--ink-800` | `#28272C` | Kartu KPI Hero gelap, tombol utama gelap, pill filter aktif, tooltip grafik, modal header gelap opsional |
| `--ink-700` | `#333237` | Permukaan sidebar navigasi (sedikit lebih terang dari bingkai luar `#18181A`) |
| `--canvas` | `#F5F5F5` | Latar panel workspace utama di sisi kanan sidebar, isian input pencarian & kontrol ringan |
| `--surface` | `#FFFFFF` | Permukaan kartu data, tabel, panel formulir, modal dialog |
| `--lime-400` | `#F1FF74` | Aksen utama: indikator aktif sidebar, lingkaran ikon KPI pada latar gelap/kontras, titik penanda fokus grafik, ring fokus keyboard di latar gelap |
| `--lime-300` | `#E8FD7E` | Sorotan area/kurva grafik Barang Masuk |
| `--lime-brand` | `#E3F63A` | Latar mark logo aplikasi di sudut kiri atas sidebar (dipasangkan dengan ikon `#18181A`) |
| `--lime-wash` | `#F1F5DA` | Isi area gradien lembut di bawah garis grafik Barang Masuk (memudar ke `#FFFFFF`) |

### 2.2 Warna Semantik Inventaris (Diperbaiki untuk Kontras AA)

> **Catatan Perbaikan Aksesibilitas:** Warna teks semantik pada referensi awal (seperti `#2FA865` di atas `#D2FDE1` atau `#E0A030` di atas `#F4E5CE`) memiliki rasio kontras di bawah 4.5:1 untuk teks badge berukuran kecil (`11–12px`). Oleh karena itu, nilai teks foreground berikut **digelapkan secara terukur** agar tetap serasi secara visual namun lolos **WCAG 2.1 Level AA (>= 4.5:1)**.

| Token CSS | Latar (`--*-bg`) | Teks (`--*-fg`) | Rasio Perkiraan | Penggunaan Domain Inventaris |
|---|---|---|---|---|
| `--positive-*` | `#D2FDE1` | `#166534` | ~7.1:1 (Lolos AA) | Stok **Tersedia / Aman** (`stok > stok_minimum`), Kondisi **Baik**, Status Transaksi **Selesai**, Akun/Master **Aktif**, delta positif |
| `--positive-on-dark-*` | `#2E4734` | `#7BE0A0` | ~5.8:1 (Lolos AA) | Chip delta positif atau sub-indikator sehat di atas kartu Hero gelap `#28272C` |
| `--warning-*` | `#F4E5CE` | `#8A4B08` | ~5.5:1 (Lolos AA) | **Stok Menipis** (`0 < stok <= stok_minimum`), Kondisi **Rusak Ringan** / **Dalam Perbaikan**, peringatan validasi non-fatal |
| `--danger-*` | `#F2DEDD` | `#B4232C` | ~5.4:1 (Lolos AA) | **Stok Habis** (`stok == 0`), Kondisi **Rusak Berat**, Transaksi **Dibatalkan (Void)**, error validasi stok minus, delta penurunan |
| `--info-*` | `#E6EEFA` | `#1E40AF` | ~7.4:1 (Lolos AA) | Badge pembeda **Aset Tetap** (`aset`), informasi sistem netral, peran **Pimpinan** |
| `--pink-400` / `--pink-200` | `#F28B8B` (garis) / `#FDECEC` (area) | `#B4232C` | — | Seri garis kedua pada grafik (**Barang Keluar**) dan indikator tren pengeluaran |
| `--chart-in-stroke` | `#849B00` (garis di atas putih) + `--lime-400` (titik/area) | `#18181A` | — | Garis grafik **Barang Masuk** di atas latar putih agar tetap terbaca tajam dibanding lime murni |

### 2.3 Netral untuk Teks & Garis

| Token CSS | Nilai Hex | Rasio di `#FFFFFF` | Penggunaan |
|---|---|---|---|
| `--text-strong` | `#18181A` | ~17.7:1 | Judul halaman, angka KPI, nama barang utama, header modal |
| `--text-default` | `#3A3A3F` | ~11.2:1 | Isi sel tabel, label formulir, paragraf deskripsi |
| `--text-muted` | **`#6B6B72`** | **~5.2:1 (Lolos AA)** | *Perbaikan dari `#8C8C92` (3.3:1)*. Dipakai untuk SKU, caption, label sumbu grafik, placeholder, metadata tanggal |
| `--text-on-dark` | `#FFFFFF` | ~17.7:1 (di `#18181A`) | Teks utama di sidebar aktif, kartu KPI hero, tombol gelap, tooltip |
| `--text-on-dark-muted` | `#B3B3BA` | ~7.3:1 (di `#333237`) | Item navigasi sidebar tidak aktif, label grup sidebar, subteks di kartu gelap |
| `--border-subtle` | `#ECECEF` | — | Border 1 px kartu putih, pembatas baris tabel (*hairline*), border input standar |
| `--border-control` | `#D8D8DF` | — | Border input formulir saat normal agar batas kolom input mudah dikenali pengguna |
| `--border-dark-subtle` | `rgba(255, 255, 255, 0.10)` | — | Garis pemisah tipis antara kelompok menu sidebar |

### 2.4 Aturan Penggunaan Warna

1. **Dilarang memakai lime (`#F1FF74` / `#E3F63A`) sebagai teks di atas latar putih/abu terang** karena kontrasnya sangat rendah (`~1.1:1`). Gunakan lime hanya untuk latar ikon berikon gelap (`#18181A`), indikator aktif di permukaan gelap, isi area grafik, atau cincin fokus di latar gelap.
2. **Jangan mengandalkan warna saja:** Setiap status stok, kondisi aset, tipe transaksi (`Masuk` / `Keluar`), dan status transaksi (`Selesai` / `Dibatalkan`) **wajib** menyertakan **teks label** dan/atau **ikon** (misalnya `+12`, `-5`, ikon peringatan untuk stok menipis, ikon silang untuk stok habis).
3. **Gradien dibatasi ketat:** Hanya dipakai untuk isi area bawah kurva grafik (`--lime-wash` memudar transparan) atau busur indikator (*gauge* opsional). Kartu, tombol, dan sidebar selalu berwarna datar (*flat*).

---

## 3. Tipografi, Skala, dan Ikonografi

### 3.1 Keluarga Huruf (*Font Stack*)

Menggunakan satu keluarga huruf geometris modern yang ramah dan jelas untuk angka maupun label tabel:

```css
--font-sans: "Outfit", "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
--font-mono: ui-monospace, "JetBrains Mono", "Cascadia Code", Consolas, monospace;
```

- **Aturan Hosting Font:** Sesuai kebijakan keamanan CSP (`ARCHITECTURE.md` §7.3), berkas font (`Outfit` atau `Plus Jakarta Sans` format `.woff2`) idealnya disajikan secara lokal dari `public/assets/fonts/` (fallback bersih ke `system-ui` jika offline/tanpa font eksternal).
- **`--font-mono` (opsional ringan):** Hanya boleh dipakai untuk kode teknis opsional seperti nomor SKU/kode transaksi jika ingin disejajarkan ketat, namun standar utama tetap `--font-sans` dengan `font-variant-numeric: tabular-nums`.

### 3.2 Skala Tipografi Aplikasi Nyata (`1rem = 16px`)

| Peran Tipografi | Token CSS | Ukuran | Ketebalan | Line Height | Catatan Penggunaan |
|---|---|---|---|---|---|
| **Judul Halaman** | `--fs-title` | `28px` (`1.75rem`) | `600` | `1.2` | Tracking `-0.02em`. Contoh: *"Dashboard Inventaris"*, *"Barang & Aset"* |
| **Nilai KPI Utama** | `--fs-kpi` | `28px` (`1.75rem`) | `600` | `1.15` | Wajib `font-variant-numeric: tabular-nums` |
| **Judul Sub-Halaman / Form** | `--fs-heading` | `20px` (`1.25rem`) | `600` | `1.3` | Header halaman detail atau form transaksi multi-item |
| **Judul Kartu / Bagian** | `--fs-card-title` | `16px` (`1rem`) | `600` | `1.35` | Header kartu grafik, kartu daftar stok menipis, panel filter |
| **Teks Utama & Sel Tabel** | `--fs-body` | `14px` (`0.875rem`) | `400` / `500` | `1.5` | Nama barang (`500`), input formulir (`14px` mencegah zoom iOS), isi pesan |
| **Label Tombol & Tab** | `--fs-control` | `13px` (`0.8125rem`) | `500` / `600` | `1.2` | Tombol aksi, item menu sidebar (`13.5px`), header tabel (`12.5px`) |
| **Caption, SKU, Badge, Delta** | `--fs-caption` | `12px` (`0.75rem`) | `400` / `500` | `1.4` | SKU di bawah nama barang, chip status, sumbu grafik, metadata waktu |
| **Label Grup Sidebar** | `--fs-overline` | `11px` (`0.6875rem`) | `600` | `1.2` | Huruf kapital semua (`MENU UTAMA`, `PENGATURAN`), tracking `+0.08em` |

### 3.3 Aturan Tipografi

1. **Angka Memimpin Kartu:** Nilai KPI harus menjadi elemen terbesar dan paling tegas di dalam kartunya.
2. **Angka Sejajar (*Tabular Figures*):** Seluruh kolom kuantitas (`stok`, `stok_minimum`, `jumlah`), kode transaksi, dan nilai estimasi harga wajib memakai `font-variant-numeric: tabular-nums` agar kolom angka sejajar vertikal.
3. **Hierarki Ketebalan Terbatas:** Hanya gunakan bobot `400`, `500`, dan `600`. Hindari bobot `700`/`800` berlebihan kecuali pada mark logo.
4. **Huruf Kapital Semua (*All-Caps*):** Hanya digunakan untuk label grup sidebar (`MENU UTAMA`, `PENGATURAN`) dan tidak dipakai pada header tabel atau isi data panjang.

### 3.4 Ikonografi

- **Gaya Ikon:** Garis (*outline/stroke*) seragam dengan ketebalan `1.75px` (atau `1.5px` pada ukuran 16px), `stroke-linecap="round"`, `stroke-linejoin="round"`.
- **Implementasi Tanpa Dependensi Berat:** Gunakan SVG inline terstandar (mengikuti gaya **Lucide** / **Phosphor Regular**) melalui helper partial PHP atau sprite SVG lokal agar tidak membutuhkan bundler JS.
- **Ukuran Standar:**
  - Ikon navigasi sidebar & tombol: `18px × 18px`
  - Ikon dalam lingkaran KPI: `20px × 20px` (di dalam lingkaran `38px–42px`)
  - Ikon aksi tabel (lihat detail, edit, nonaktifkan, cetak): `16px × 16px`
  - Ikon badge/status kecil: `14px × 14px`

---

## 4. Bentuk, Garis Tepi, dan Elevasi

| Elemen UI | Radius Sudut (`border-radius`) | Garis Tepi (*Border*) | Elevasi / Bayangan |
|---|---|---|---|
| **Bingkai Luar / Panel Workspace** | `16px` (desktop), `0px` (mobile) | Tidak ada | Datar; kontras `#F5F5F5` di dalam `#18181A` |
| **Kartu Konten Putih** | `14px` | `1px solid #ECECEF` | Datar (`box-shadow: none`); terpisah oleh kontras putih di atas `#F5F5F5` |
| **Kartu Hero KPI Gelap** | `14px` | `1px solid transparent` | Datar; latar `#28272C` |
| **Kotak Input Form Standar** | `10px` (form multipanel) atau `999px` (search bar) | `1px solid #D8D8DF` | Datar; focus ring jelas saat aktif |
| **Tombol, Chip Filter, Badge Status, Tab** | `999px` (pill penuh) | `1px solid` pada varian outline/chip tidak aktif | Datar |
| **Tombol Ikon Persegi (Filter / Collapse)** | `10px` | `1px solid #ECECEF` | Datar |
| **Tombol Panah Kartu KPI (`↗`) & Avatar** | `50%` (lingkaran penuh) | `1px solid #ECECEF` | Datar |
| **Tooltip Grafik, Dropdown, Modal Dialog** | `12px–14px` | `1px solid #ECECEF` (atau `#3A3A3F` pada tooltip gelap) | Bayangan halus hanya untuk elemen mengambang: `0 10px 30px rgba(24, 24, 26, 0.14)` |

---

## 5. Arsitektur Informasi & Navigasi Sidebar Berbasis 3 Peran

Sistem memiliki **3 peran baku** pada tabel `roles` (`admin`, `staff_gudang`, `pimpinan`) sebagaimana diatur dalam [`PRD.md`](PRD.md) §3 dan [`ARCHITECTURE.md`](ARCHITECTURE.md) §6.3.

### 5.1 Struktur Navigasi Sidebar

```text
┌────────────────────────────────────┐
│  [■] AldoInv            [«]        │  <- Mark lime #E3F63A + wordmark putih + toggle ciutkan
├────────────────────────────────────┤
│  MENU UTAMA                        │
│  | [o] Dashboard                   │  <- Bar lime vertikal di kiri + ikon lime + teks putih (aktif)
│    [□] Barang & Aset               │
│    [⊞] Kategori Barang             │
│    [⌖] Lokasi Penyimpanan          │
│    [⇄] Pemasok                     │
│    [↓] Barang Masuk                │
│    [↑] Barang Keluar               │
│    [▤] Laporan                     │
├────────────────────────────────────┤
│  PENGATURAN                        │
│    [👥] Pengguna & Peran           │  <- HANYA tampil untuk peran Admin
│    [⚙] Profil & Keluar             │
├────────────────────────────────────┤
│  ┌──────────────────────────────┐  │
│  │ Peran: Admin                 │  │  <- Kartu info ringkas (pengganti kartu promo SaaS)
│  │ Driver: PostgreSQL · Aktif   │  │
│  │ [!] 6 Item Stok Kritis   ↗   │  │  <- Pintasan cepat ke /barang?status_stok=kritis
│  └──────────────────────────────┘  │
├────────────────────────────────────┤
│  (AS) Andi Saputra                 │  <- Avatar inisial lingkaran + nama lengkap
│       Admin · Profil     [Keluar]  │  <- Peran + tombol POST /logout (dengan CSRF)
└────────────────────────────────────┘
```

### 5.2 Matriks Visibilitas Menu & Aksi UI per Peran

> **Prinsip Keamanan Wajib:** Menyembunyikan menu atau tombol di View (`can('admin')`) **hanya** untuk kenyamanan UX. Penegakan otorisasi sesungguhnya wajib berjalan di server via `RoleMiddleware` (respons HTTP `403 Forbidden` jika diakses langsung melalui URL).

| Menu Sidebar & Rute Utama | `Admin` (`admin`) | `Staff Gudang` (`staff_gudang`) | `Pimpinan` (`pimpinan`) |
|---|---|---|---|
| **Dashboard** (`/dashboard`) | Tampil · CTA cepat *Catat Masuk*, *Catat Keluar*, *Tambah Barang* | Tampil · CTA cepat *Catat Masuk*, *Catat Keluar* | Tampil (*Read-Only*) · CTA cepat *Lihat Laporan* |
| **Barang & Aset** (`/barang`) | Tampil · Tambah, Edit Penuh, Nonaktifkan, Detail & Kartu Mutasi | Tampil · Lihat, Detail & Update Operasional (*Lokasi, Kondisi, Catatan* — tanpa ubah `stok` langsung) | Tampil · Lihat daftar, detail & kartu mutasi saja (*Read-Only*) |
| **Kategori Barang** (`/kategori`) | Tampil · Tambah, Edit, Nonaktifkan | Tampil · Lihat & cari saja (*tanpa tombol tambah/edit*) | Tampil · Lihat & cari saja (*Read-Only*) |
| **Lokasi Penyimpanan** (`/lokasi`) | Tampil · Tambah, Edit, Nonaktifkan | Tampil · Lihat & cari saja | Tampil · Lihat & cari saja (*Read-Only*) |
| **Pemasok** (`/pemasok`) | Tampil · Tambah, Edit, Nonaktifkan | Tampil · Lihat & cari saja | Tampil · Lihat & cari saja (*Read-Only*) |
| **Barang Masuk** (`/barang-masuk`) | Tampil · Catat Baru, Detail, Cetak Bukti, **Batalkan (Void)** | Tampil · Catat Baru, Detail, Cetak Bukti *(tanpa tombol Void)* | Tampil · Lihat Daftar, Detail, Cetak Bukti (*Read-Only*) |
| **Barang Keluar** (`/barang-keluar`) | Tampil · Catat Baru, Detail, Cetak Bukti, **Batalkan (Void)** | Tampil · Catat Baru, Detail, Cetak Bukti *(tanpa tombol Void)* | Tampil · Lihat Daftar, Detail, Cetak Bukti (*Read-Only*) |
| **Laporan** (`/laporan/*`) | Tampil penuh (Mutasi, Stok, Masuk, Keluar, Aset) + Ekspor CSV & Cetak | Tampil operasional (Riwayat Mutasi, Posisi Stok & Kritis, Cetak) | Tampil penuh (Mutasi, Stok, Masuk, Keluar, Aset) + Ekspor CSV & Cetak |
| **Pengguna & Peran** (`/users`) | **Tampil** · Kelola akun, peran & status aktif *(cegah self-lockout)* | **Disembunyikan** *(Server `403`)* | **Disembunyikan** *(Server `403`)* |
| **Profil & Keluar** (`/profil`, `POST /logout`) | Tampil · Ubah kata sandi sendiri & keluar sesi | Tampil · Ubah kata sandi sendiri & keluar sesi | Tampil · Ubah kata sandi sendiri & keluar sesi |

### 5.3 Kartu Status Operasional Sidebar (Pengganti Kartu Promo)

Di posisi bawah sidebar (di atas footer profil), tampilkan kartu ringkas gelap-terangkat (`#28272C` dengan border `rgba(255,255,255,0.08)` atau kartu terang kontras rapi) yang berisi informasi operasional nyata:
1. **Badge Peran Aktif:** Menunjukkan mode kewenangan saat ini (`Admin — Akses Penuh`, `Staff Gudang — Operasional`, atau `Pimpinan — Mode Baca-Saja`).
2. **Indikator Koneksi & Lingkungan Singkat:** Misalnya `DB: PostgreSQL` (atau `MySQL`) + label lingkungan jika non-produksi (`LOCAL` / `STAGING`).
3. **Ringkasan Stok Kritis:** Menampilkan jumlah item yang `stok <= stok_minimum` (contoh: `6 Barang Stok Kritis ↗`), berfungsi sebagai tautan langsung ke `/barang?status_stok=kritis`.

---

## 6. Rancangan Tata Letak (Wireframe ASCII) & Spesifikasi UX Layar Inti

### 6.1 Shell Aplikasi Utama (`Views/layouts/app.php`)

```text
+---------------------------------------------------------------------------------+
| BINGKAI GELAP (#18181A)                                                         |
| +---------------+ +-----------------------------------------------------------+ |
| | SIDEBAR       | | PANEL WORKSPACE (#F5F5F5, radius 16px)                    | |
| | (#333237)     | | +-------------------------------------------------------+ | |
| |               | | | TOPBAR: [≡] Judul Halaman    [Cari cepat...] [Aksi +] | | |
| | Logo & Brand  | | +-------------------------------------------------------+ | |
| |               | | | FLASH NOTIFICATION (jika ada pesan sukses/error/info) | | |
| | MENU UTAMA    | | +-------------------------------------------------------+ | |
| |               | | |                                                       | | |
| | PENGATURAN    | | | KONTEN UTAMA (Kartu #FFFFFF, border 1px #ECECEF)      | | |
| |               | | |                                                       | | |
| | Status & Info | | |                                                       | | |
| | Profil/Keluar | | |                                                       | | |
| +---------------+ +-----------------------------------------------------------+ |
+---------------------------------------------------------------------------------+
```

- **Topbar (`partials/topbar.php`):**
  - Kiri: Tombol hamburger `[≡]` (hanya tampil pada viewport `< 1024px`), **Judul Halaman** (`<h1>`), dan *breadcrumb* tipis di bawah/atas judul untuk halaman detail atau form (mis. `Barang & Aset / Tambah Barang`).
  - Kanan: Kotak pencarian cepat kontekstual (opsional per halaman atau mengarah ke `/barang?q=...`), ikon notifikasi stok kritis dengan titik indikator merah `#B4232C` jika ada barang stok kritis/habis, dan **tombol CTA utama** sesuai halaman & peran (mis. `+ Tambah Barang`, `+ Catat Barang Masuk`, `+ Catat Barang Keluar`, atau `Ekspor CSV`).

---

### 6.2 Halaman Login (`Views/layouts/auth.php` & `Views/auth/login.php` — `GET /login`)

#### Wireframe ASCII (Desktop 2 Panel / Mobile 1 Kolom)

```text
+-----------------------------------------------------------------------------+
| LATAR GELAP (#18181A)                                                       |
|   +-----------------------------------+---------------------------------+   |
|   | PANEL IDENTITAS (#28272C)         | PANEL FORM (#FFFFFF)            |   |
|   |                                   |                                 |   |
|   |  [■] AldoInv                      |  Masuk ke Sistem                |   |
|   |  (mark lime #E3F63A)              |  Silakan masuk menggunakan akun |   |
|   |                                   |  internal yang terdaftar.       |   |
|   |  Sistem Manajemen                 |                                 |   |
|   |  Inventaris Barang                |  [!] Alert Error (jika gagal)   |   |
|   |                                   |                                 |   |
|   |  Pencatatan aset, stok gudang,    |  Username atau Email            |   |
|   |  barang masuk & keluar teraudit   |  [___________________________]  |   |
|   |  secara real-time.                |                                 |   |
|   |                                   |  Kata Sandi                     |   |
|   |  • Stok atomik anti-minus         |  [____________________] [Lihat] |   |
|   |  • 3 peran: Admin, Gudang,        |                                 |   |
|   |    Pimpinan                       |  (   Masuk ke Dashboard  ->  )  |   |
|   |                                   |                                 |   |
|   |  v1.0 · Operasional Internal      |  Lupa sandi? Hubungi Admin.     |   |
|   +-----------------------------------+---------------------------------+   |
+-----------------------------------------------------------------------------+
```

#### Spesifikasi UX Halaman Login
- **Keselarasan Visual:** Mengikuti tema bingkai gelap `#18181A` + kartu `#28272C` dengan aksen mark lime `#E3F63A` di sisi kiri, dan panel form putih bersih `#FFFFFF` di sisi kanan. Pada layar `< 768px`, panel identitas disederhanakan menjadi header kompak di atas kartu form.
- **Keamanan & Aksesibilitas:**
  - Wajib menyertakan `csrf_field()`.
  - Input `identifier` menerima `username` atau `email` (`autocomplete="username"`, `autofocus`).
  - Input `password` memiliki tombol toggle **Lihat / Sembunyikan** (`aria-pressed`, tipe berganti `password`/`text`) dengan kontrol tinggi minimal `42px`.
  - Pesan gagal login harus **generik dan aman** (`"Username/email atau kata sandi tidak valid, atau akun Anda sedang dinonaktifkan."`) tanpa membocorkan mana yang keliru, serta mempertahankan nilai `old('identifier')` (tanpa pernah mengisi ulang `password`).
  - Tidak ada tautan pendaftaran mandiri (*self-signup*), karena akun dikelola oleh **Admin**.

---

### 6.3 Dashboard Inventaris (`Views/dashboard/index.php` — `GET /dashboard`)

#### Wireframe ASCII (Grid 12 Kolom Desktop)

```text
┌──────────────────────────────────────────────────────────────────────────────────┐
│ Dashboard Inventaris                   [Cari barang/SKU...]  [+ Masuk] [+ Keluar]│
├──────────────────┬──────────────────┬──────────────────┬─────────────────────────┤
│ (●) HERO DARK ↗  │ (●) PUTIH      ↗ │ (●) PUTIH      ↗ │ (●) PUTIH             ↗ │
│ #28272C          │ #FFFFFF          │ #FFFFFF          │ #FFFFFF                 │
│ Total Jenis      │ Total Stok       │ Barang Masuk     │ Stok Menipis / Habis    │
│ Barang / Aset    │ Tersedia         │ Bulan Ini        │                         │
│ 428 SKU          │ 12.840 Unit      │ 1.450 Unit       │ 14 Item                 │
│ [290 HP · 138 As]│ [Aktif di 8 Lok] │ [+12% vs bln lalu│ [4 Habis · 10 Menipis]  │
├──────────────────┴──────────────────┴────────┬─────────┴─────────────────────────┤
│ Tren Barang Masuk vs Barang Keluar           │ Stok Menipis & Perlu Restock      │
│ Legenda: ● Masuk   ● Keluar   [Bulanan v]    │ Batas stok <= stok_minimum   [↗]  │
│                                              ├───────────────────────────────────┤
│  Unit                                        │ [Habis] Toner Printer HP 85A      │
│  600 ┤          ╭─╮  Tooltip (#28272C):      │ SKU-ATK-014 · Gudang A · 0 / 5    │
│  400 ┤    ╭──╮  │ │  Masuk: 420 Unit         │                         [+ Masuk] │
│  200 ┤───╯  ╰──╯ ╰─  Keluar: 315 Unit        ├───────────────────────────────────┤
│    0 └─────────────────────────────          │ [Menipis] Kertas A4 80gr          │
│      Mei  Jun  Jul  Agu  Sep  Okt            │ SKU-ATK-001 · Rak B2 · 8 / 20     │
│  [Lihat Ringkasan Tabel Grafik] (Aksesibel)  │                         [+ Masuk] │
├──────────────────────────────────────────────┴───────────────────────────────────┤
│ Transaksi Terbaru (Masuk & Keluar)          [Semua v]  [Lihat Semua Mutasi ->]   │
│ Kode Transaksi │ Tanggal    │ Tipe     │ Pemasok / Penerima │ Item │ Petugas │St │
│ BM-20261209-04 │ 09 Des 26  │ [↓ Masuk]| PT Mitra Abadi     │ 4    │ Budi S. │ ✓ │
│ BK-20261209-03 │ 09 Des 26  │ [↑ Keluar] Divisi Keuangan    │ 2    │ Budi S. │ ✓ │
│ BM-20261208-11 │ 08 Des 26  │ [↓ Masuk]| CV Sinar Jaya      │ 6    │ Admin   │ ✕ │
└──────────────────────────────────────────────────────────────────────────────────┘
```

#### Spesifikasi UX Dashboard
1. **4 Kartu KPI Utama (Baris 1):**
   - **Kartu 1 — Total Jenis Barang/Aset (Hero Dark `#28272C`):** Ikon dalam lingkaran lime `#F1FF74` + ikon gelap `#18181A`, angka jumlah SKU aktif besar berwarna putih, sub-info chip gelap `#2E4734` teks `#7BE0A0` (mis. rincian `Habis Pakai` vs `Aset`), panah `↗` menuju `/barang`.
   - **Kartu 2 — Total Stok Tersedia (Putih):** Akumulasi unit `SUM(stok)` barang aktif, sub-info jumlah lokasi penyimpanan aktif, panah `↗` menuju `/laporan/stok`.
   - **Kartu 3 — Barang Masuk Bulan Ini (Putih):** Total unit (dan jumlah dokumen) dari `barang_masuk` berstatus `selesai` bulan berjalan, disertai perbandingan/delta vs bulan lalu (dan ringkasan unit keluar bulan berjalan sebagai pembanding cepat), panah `↗` menuju `/barang-masuk`.
   - **Kartu 4 — Stok Menipis / Habis (Putih):** Jumlah item aktif dengan `stok <= stok_minimum`, dengan rincian badge `X Habis` (merah) dan `Y Menipis` (kuning), panah `↗` menuju `/barang?status_stok=kritis`.
2. **Grafik Tren Barang Masuk vs Barang Keluar (Baris 2 Kiri):**
   - Mengambil data agregat dari `LaporanRepository` / `DashboardService` (hanya status `selesai`, mengabaikan `dibatalkan`).
   - Pemilih periode pill/dropdown: `Mingguan`, `Bulanan`, `Tahunan` (dan filter kategori opsional).
   - Tooltip gelap `#28272C` menampilkan tanggal/periode + angka **Barang Masuk** dan **Barang Keluar**.
   - **Alternatif Aksesibel:** Menyediakan tombol/tautan ringkas *"Tampilkan sebagai tabel"* atau `<details>` yang memuat tabel HTML data grafik untuk pembaca layar dan pengguna keyboard.
3. **Daftar Stok Menipis & Perlu Restock (Baris 2 Kanan):**
   - Diurutkan dari `stok == 0` paling atas (*Habis*), lalu rasio `stok / stok_minimum` terkecil (*Menipis*).
   - Menampilkan badge status, nama barang, SKU, lokasi, `stok saat ini / stok minimum`, dan tombol cepat `+ Masuk` (mengarah ke `/barang-masuk/create?barang_id=...`) khusus `Admin` dan `Staff Gudang`.
4. **Tabel Transaksi Terbaru & Ringkasan Sebaran (Baris 3):**
   - Menampilkan 5–10 transaksi terbaru gabungan `barang_masuk` dan `barang_keluar` (`UNION ALL`), termasuk status `Selesai` (hijau) atau `Dibatalkan` (merah) agar jejak audit langsung terlihat.
   - Disertai ringkasan sebaran **Kategori** atau **Kondisi Aset** (`Baik`, `Rusak Ringan`, `Rusak Berat`, `Dalam Perbaikan`) sebagai chip/kartu ringkas di bawah atau samping daftar stok menipis (selaras dengan `PRD.md` §4.2).
   - Tombol CTA cepat di Topbar disesuaikan per peran: `Admin` & `Staff Gudang` melihat `+ Catat Masuk` / `+ Catat Keluar`; `Pimpinan` melihat `Lihat Laporan` (tanpa tombol tulis).

---

### 6.4 Halaman Daftar & Form Master Data (`Barang`, `Kategori`, `Lokasi`, `Pemasok`, `Pengguna`)

#### Wireframe ASCII — Daftar Barang & Aset (`/barang`)

```text
┌──────────────────────────────────────────────────────────────────────────────────┐
│ Barang & Aset                  [Cari SKU atau nama barang...]  [+ Tambah Barang] │
├──────────────────────────────────────────────────────────────────────────────────┤
│ Status Stok: (Semua 428)  (Tersedia 414)  (Menipis 10)  (Habis 4)                │
│ Filter: [Kategori: Semua v] [Lokasi: Semua v] [Jenis: Semua v] [Kondisi: Semua v]│
├──────────────────────────────────────────────────────────────────────────────────┤
│ SKU / Kode     │ Nama Barang & Satuan │ Kategori   │ Lokasi   │ Stok / Min│Kondisi│
│ BRG-ELK-001    │ Laptop Dell Latitude │ Elektronik │ R-IT-01  │ 12 / 3    │ Baik  │
│                │ unit · Aset          │            │          │ [Tersedia]│       │
│ BRG-ATK-014    │ Toner Printer HP 85A │ ATK        │ GDG-A-R01│ 0 / 5     │ Baik  │
│                │ pcs · Habis Pakai    │            │          │ [Habis]   │       │
│ BRG-FRN-008    │ Kursi Kerja Ergonomis│ Furnitur   │ KTR-LT2  │ 3 / 5     │ Rusak │
│                │ unit · Aset          │            │          │ [Menipis] │ Ringan│
├──────────────────────────────────────────────────────────────────────────────────┤
│ Menampilkan 1–10 dari 428 barang    Baris: [10 v]        [<] [1] [2] [3] ... [>] │
└──────────────────────────────────────────────────────────────────────────────────┘
```

#### Spesifikasi UX Layar Master Data
1. **Pencarian, Filter Chip, & Paginasi Server-Side:**
   - Pencarian kata kunci (`GET ?q=...`) mempertahankan semua parameter filter aktif saat berpindah halaman paginasi (`page`, `per_page`).
   - Filter chip pill untuk status stok pada `/barang`: `Semua`, `Tersedia`, `Menipis`, `Habis` (chip aktif memakai `#28272C` teks `#FFFFFF`).
   - Dropdown filter tambahan (`Kategori`, `Lokasi`, `Jenis`, `Kondisi`, `Status Aktif/Arsip`) dan tombol `Reset Filter` yang muncul bila ada filter aktif.
2. **Aksi Per Baris Berdasarkan Peran pada `/barang`:**
   - **Semua peran:** Klik nama barang atau ikon mata (`Detail`) menuju `/barang/{id}` (Detail Barang + Kartu Riwayat Mutasi Item).
   - **Admin:** `Edit` (`/barang/{id}/edit`) dan `Nonaktifkan` / `Aktifkan` (`PATCH /barang/{id}/toggle` via konfirmasi dialog — bukan hapus permanen jika sudah ada riwayat transaksi).
   - **Staff Gudang:** `Update Info` (`/barang/{id}/operasional` — hanya mengubah `lokasi_id`, `kondisi`, dan `keterangan`, dengan kolom `stok` dan `stok_minimum` tampil **read-only** terkunci disertai keterangan *"Perubahan stok hanya melalui Barang Masuk / Barang Keluar"*).
   - **Pimpinan:** Hanya ikon `Detail` (*Read-Only*).
3. **Variasi Halaman Daftar Master Lainnya (Mengikuti Pola Shell & Tabel yang Sama):**
   - **Kategori Barang (`/kategori`):** Kolom Kode Kategori (`KAT-ATK`), Nama Kategori, Deskripsi singkat, Jumlah SKU, Status (`Aktif`/`Nonaktif`), Aksi (Admin).
   - **Lokasi Penyimpanan (`/lokasi`):** Kolom Kode Lokasi (`GDG-A-R01`), Nama Lokasi, Keterangan Area, Jumlah SKU, Status, Aksi (Admin).
   - **Pemasok (`/pemasok`):** Kolom Kode (`SUP-001`), Nama Pemasok, Kontak PIC, Telepon & Email, Status, Aksi (Admin).
   - **Pengguna & Peran (`/users` — Khusus Admin):**
     - Di atas tabel daftar pengguna, tampilkan **3 kartu ringkas peran** (`Admin`, `Staff Gudang`, `Pimpinan`) berisi deskripsi singkat hak akses dan jumlah pengguna aktif pada masing-masing peran.
     - Tabel pengguna menampilkan Nama Lengkap, Username, Email, Badge Peran, Status (`Aktif`/`Nonaktif`), Login Terakhir, dan Aksi (`Edit`, `Nonaktifkan`/`Aktifkan`).
     - **Pencegahan Self-Lockout di UI:** Pada baris akun Admin yang sedang login sendiri, tombol `Nonaktifkan` dinonaktifkan (*disabled*) dengan tooltip/teks bantu *"Anda tidak dapat menonaktifkan akun sendiri"*.
4. **Empty State (Dua Varian Wajib):**
   - **Belum Ada Data:** Ikon ilustrasi garis sederhana, judul *"Belum ada data barang"*, penjelasan singkat, dan tombol CTA `+ Tambah Barang Pertama` (hanya jika pengguna berwenang membuat data).
   - **Hasil Pencarian/Filter Kosong:** Judul *"Tidak ada hasil yang cocok"*, ringkasan kata kunci/filter aktif, dan tombol pill `Reset Semua Filter`.

---

### 6.5 Halaman Transaksi Barang Masuk & Barang Keluar (Daftar, Form Multi-Item, Detail, Cetak)

#### A. Halaman Daftar Transaksi (`/barang-masuk` & `/barang-keluar`)
- Menampilkan filter rentang tanggal (`Dari Tanggal` – `Sampai Tanggal`), pencarian `Kode Transaksi` / `No Referensi` / `Pemasok` (untuk Masuk) atau `Penerima/Unit` (untuk Keluar), serta filter chip status (`Semua`, `Selesai`, `Dibatalkan`).
- Kolom tabel: `Kode Transaksi`, `Tanggal`, `Pemasok / Penerima`, `Jumlah Jenis Item`, `Total Unit`, `Petugas Pencatat`, `Status` (`Selesai` / `Dibatalkan`), dan `Aksi` (`Detail`, `Cetak`).
- CTA Topbar: `+ Catat Barang Masuk` / `+ Catat Barang Keluar` (hanya untuk `Admin` dan `Staff Gudang`).

#### B. Wireframe ASCII — Form Multi-Item Dinamis (`/barang-masuk/create` & `/barang-keluar/create`)

```text
┌──────────────────────────────────────────────────────────────────────────────────┐
│ <- Kembali ke Daftar       Catat Barang Keluar (Multi-Item)                      │
├──────────────────────────────────────────────────────────────────────────────────┤
│ 1. INFORMASI DOKUMEN (Header barang_keluar)                                      │
│ +------------------------------------------------------------------------------+ │
│ | Nomor Transaksi (Otomatis)        Tanggal Keluar *                           | │
│ | [BK-20261209-XXXX (Pratinjau)]    [ 2026-12-09 ]                             | │
│ |                                                                              | │
│ | Penerima / Unit Tujuan *          Catatan / Keperluan                        | │
│ | [ Divisi Operasional Lt. 2     ]  [ Kebutuhan cetak laporan bulanan        ] | │
│ +------------------------------------------------------------------------------+ │
│                                                                                  │
│ 2. DAFTAR BARANG YANG DIKELUARKAN (detail_barang_keluar)                         │
│ +------------------------------------------------------------------------------+ │
│ | # │ Pilih Barang (Aktif)         │ Stok Sedia │ Jumlah * │ Sisa │ Ket. │Hapus| │
│ |---┼------------------------------┼────────────┼──────────┼──────┼──────┼-----| │
│ | 1 │ [BRG-ATK-001 - Kertas A4 v]  │ 20 rim     │ [  5  ]  │  15  │ [...]│ [🗑] | │
│ | 2 │ [BRG-ATK-014 - Toner 85A v]  │  2 pcs     │ [  4  ]  │ [-2!]│ [...]│ [🗑] | │
│ |   │                              │            │  ^ ERROR: Melebihi stok (2)  | │
│ +------------------------------------------------------------------------------+ │
│ | [+ Tambah Baris Item]                                                        | │
│ +------------------------------------------------------------------------------+ │
│                                                                                  │
│ 3. RINGKASAN & KONFIRMASI                                                        │
│ +------------------------------------------------------------------------------+ │
│ | Total Jenis Item: 2 item   |   Total Kuantitas Keluar: 9 unit                | │
│ |                                              ( Batal )  ( Simpan Transaksi ) | │
│ +------------------------------------------------------------------------------+ │
└──────────────────────────────────────────────────────────────────────────────────┘
```

#### Spesifikasi UX Form Multi-Item (Barang Masuk & Barang Keluar)
1. **Perbedaan Field Header:**
   - **Barang Masuk:** `Tanggal Masuk *`, `Pemasok *` (hanya pemasok `is_active = true`), `No. Referensi / Surat Jalan` (opsional), `Catatan`.
   - **Barang Keluar:** `Tanggal Keluar *`, `Penerima / Unit Tujuan *`, `Catatan / Keperluan`.
2. **Perbedaan Kolom Baris Item:**
   - **Barang Masuk (`detail_barang_masuk`):** `Barang *` (tampilkan `SKU - Nama (Stok saat ini: X satuan)`), `Jumlah Masuk *` (`>= 1`), `Harga Satuan` (opsional, `>= 0`), `Subtotal` (kalkulasi otomatis di UI), `Catatan Baris`.
   - **Barang Keluar (`detail_barang_keluar`):** `Barang *` (hanya barang aktif berstok `> 0` atau tampilkan status habis non-pilih), **`Stok Tersedia`**, `Jumlah Keluar *` (`>= 1` dan `<= stok`), **`Estimasi Sisa Stok`**, `Catatan Baris`.
3. **Validasi Real-Time di Client & Rekonstruksi Error dari Server (`transaction-items.js`):**
   - **Anti-Duplikasi Item:** Jika suatu `barang_id` sudah dipilih di baris 1, opsi tersebut ditandai *(Sudah dipilih)* / dinonaktifkan pada baris lain agar mencegah pelanggaran constraint `UNIQUE (header_id, barang_id)` sebelum submit.
   - **Validasi Stok Real-Time (Barang Keluar):** Saat petugas mengetik `jumlah > stok_tersedia`, input langsung mendapat border merah `#B4232C`, badge sisa stok berubah merah (`Melebihi stok! Maks: X`), dan tombol `Simpan Transaksi` dicegah mengirim data tidak valid (disertai pesan jelas untuk pembaca layar via `aria-live="polite"`).
   - **Pencegahan Double-Submit:** Saat tombol `Simpan Transaksi` diklik dan validasi lolos, tombol berubah menjadi `Menyimpan...` dan dinonaktifkan hingga respons server (PRG redirect) kembali.
   - **Pemulihan Old Input Saat Server Rollback:** Apabila terjadi *race condition* antar-petugas sehingga server melakukan `ROLLBACK` (`InsufficientStockException`), seluruh baris item yang sudah diisi pengguna dipulihkan otomatis dari `old('items')` beserta highlight baris item mana yang stoknya kurang.

#### C. Halaman Detail Transaksi, Pembatalan (Void), & Cetak Bukti (`/barang-masuk/{id}` & `/barang-keluar/{id}`)
- **Header Dokumen:** Nomor transaksi besar (`BM-...` / `BK-...`), badge status `Selesai` (hijau) atau `Dibatalkan` (merah), tanggal, pemasok/penerima, no referensi, nama petugas pencatat, dan waktu pencatatan.
- **Banner Audit Pembatalan:** Jika `status === 'dibatalkan'`, tampilkan banner peringatan/merah lembut di bagian atas kartu yang memuat nama Admin pembatal, stempel waktu `dibatalkan_pada`, dan `alasan_batal`.
- **Tabel Rincian Item:** Menampilkan urutan, SKU, nama barang, lokasi, jumlah, satuan, (harga satuan & subtotal untuk Barang Masuk), serta catatan baris.
- **Aksi Dokumen:**
  - `Cetak Bukti` -> membuka `/barang-masuk/{id}/print` atau `/barang-keluar/{id}/print` (`Views/layouts/print.php`) yang bersih tanpa sidebar dengan blok tanda tangan petugas/penerima.
  - `Batalkan Transaksi (Void)` -> **hanya tampil untuk Admin** dan hanya bila `status === 'selesai'`. Membuka dialog konfirmasi modal dengan field **wajib `Alasan Pembatalan`** + peringatan eksplisit mengenai dampak pengembalian/penarikan stok.

---

### 6.6 Halaman Laporan Inventaris (`Views/laporan/*` — `/laporan/*`)

#### Wireframe ASCII

```text
┌──────────────────────────────────────────────────────────────────────────────────┐
│ Laporan & Riwayat Mutasi                           [Ekspor CSV]  [Cetak Laporan] │
├──────────────────────────────────────────────────────────────────────────────────┤
│ Tab: (Riwayat Mutasi) (Posisi Stok) (Rekap Masuk) (Rekap Keluar) (Kondisi Aset)  │
├──────────────────────────────────────────────────────────────────────────────────┤
│ PANEL FILTER                                                                     │
│ Dari: [2026-12-01]  Sampai: [2026-12-09]  Kategori: [Semua v]  Lokasi: [Semua v] │
│ Jenis Mutasi: [Semua v]   Barang: [Semua / Cari SKU...]       [Terapkan] [Reset] │
│ Preset Cepat (Tab Posisi Stok): [ ] Hanya tampilkan Stok Menipis & Habis         │
├──────────────────────────────────────────────────────────────────────────────────┤
│ RINGKASAN HASIL FILTER                                                           │
│ [Total Baris: 128]   [Total Masuk: +1.450 Unit]   [Total Keluar: -890 Unit]      │
├──────────────────────────────────────────────────────────────────────────────────┤
│ Tanggal    │ Kode Transaksi │ Mutasi  │ SKU & Nama Barang │ Lokasi │ Qty │ Pihak │
│ 09 Des 26  │ BM-20261209-04 │ [Masuk] │ BRG-ATK-001 ...   │ GDG-A  │ +50 │ PT M..│
│ 09 Des 26  │ BK-20261209-03 │ [Keluar]| BRG-ATK-001 ...   │ GDG-A  │ -10 │ Keu.  │
├──────────────────────────────────────────────────────────────────────────────────┤
│ Menampilkan 1–25 dari 128 mutasi                         [<] [1] [2] [3] ... [>] │
└──────────────────────────────────────────────────────────────────────────────────┘
```

#### Spesifikasi UX Halaman Laporan
- **Navigasi Sub-Tab Pill:** Lima tab laporan selaras dengan `ARCHITECTURE.md` §3.2:
  1. `Riwayat Mutasi` (`/laporan/mutasi`) — kartu stok kronologis gabungan masuk (+) & keluar (-).
  2. `Posisi Stok & Kritis` (`/laporan/stok`) — stok saat ini, stok minimum, status stok, estimasi nilai stok, dan preset cepat *"Hanya Stok Menipis & Habis"*.
  3. `Rekap Barang Masuk` (`/laporan/masuk`) — filter pemasok, total qty, dan estimasi total nilai pembelian.
  4. `Rekap Barang Keluar` (`/laporan/keluar`) — filter penerima/unit tujuan dan total qty keluar.
  5. `Daftar & Kondisi Aset` (`/laporan/aset`) — khusus `jenis_barang = 'aset'` dengan status kondisi fisik (`Baik`, `Rusak Ringan`, `Rusak Berat`, `Dalam Perbaikan`).
- **Konsistensi Filter & Ekspor:** Tombol `Ekspor CSV` dan `Cetak Laporan` wajib membawa seluruh parameter query filter aktif (`tanggal_dari`, `tanggal_sampai`, `kategori_id`, `lokasi_id`, `status_stok`, dll.) agar hasil unduhan/cetakan persis sama dengan tabel di layar.
- **Catatan Peran `Staff Gudang`:** Selaras dengan `PRD.md` §3.2 & `ARCHITECTURE.md` §3.2/§6.3, untuk `Staff Gudang` hanya tab operasional (`Riwayat Mutasi`, `Posisi Stok & Kritis`) dan tombol `Cetak Laporan` operasional (`/laporan/print`) serta cetak bukti transaksi yang ditampilkan; tab manajerial (`Rekap Barang Masuk`, `Rekap Barang Keluar`, `Daftar & Kondisi Aset`) dan tombol `Ekspor CSV` (`/laporan/export`) disembunyikan di UI dan ditolak dengan `HTTP 403` oleh `RoleMiddleware` (`role:admin,pimpinan`).

---

### 6.7 Halaman Profil Sendiri (`/profil`) & Halaman Error (`403`, `404`, `500`)

- **Profil & Ubah Kata Sandi (`/profil`):** Menampilkan kartu info akun aktif (Nama Lengkap, Username, Email, Badge Peran, Waktu Login Terakhir) secara *read-only*, berdampingan dengan kartu formulir **Ubah Kata Sandi** (`Kata Sandi Lama *`, `Kata Sandi Baru *` min. 8 karakter, `Konfirmasi Kata Sandi Baru *`).
- **Halaman Error (`403.php`, `404.php`, `500.php`):** Menggunakan kartu bersih di tengah layar dengan kode status tegas, penjelasan ramah Bahasa Indonesia (mis. `403 — Akses Ditolak: Anda tidak memiliki izin untuk membuka halaman ini`), dan tombol pill gelap `Kembali ke Dashboard`.

---

## 7. Katalog Komponen & Pola Interaksi

### 7.1 Kartu KPI (`kpi-card`)

- **Varian Gelap (Hero — Maksimal 1 per baris):** Latar `#28272C`, teks `#FFFFFF`, lingkaran ikon `#F1FF74` dengan glyph `#18181A`, tombol panah `↗` lingkaran ber-border `rgba(255,255,255,0.2)`, sub-chip `#2E4734` / `#7BE0A0`.
- **Varian Putih (Standar):** Latar `#FFFFFF`, border `1px solid #ECECEF`, lingkaran ikon bertint lembut (`#F1F5DA`, `#D2FDE1`, `#F4E5CE`, atau `#F2DEDD`) dengan ikon gelap/semantik, nilai angka `#18181A` (`tabular-nums`), tombol panah `↗` lingkaran ber-border `#ECECEF`.
- **Interaksi:** Seluruh tombol panah `↗` memiliki label aksesibel (mis. `aria-label="Lihat daftar barang stok menipis"`).

### 7.2 Tabel Data (`data-table`)

- **Tanpa Zebra Striping & Tanpa Border Vertikal Berat:** Baris dipisahkan oleh padding vertikal `12px–14px` dan garis bawah `1px solid #ECECEF`.
- **Header Tabel:** Latar transparan atau `#FAFAFB`, teks `12.5px` bobot `500`, warna `#6B6B72`. Kolom yang dapat diurutkan menampilkan ikon panah urut halus.
- **Perataan Konten:** Teks rata kiri; kolom numerik (`Stok`, `Stok Min`, `Jumlah`, `Harga`) rata kanan atau kiri-konsisten dengan header-nya menggunakan `tabular-nums`; kolom aksi rata kanan.
- **Hover Baris:** Perubahan latar sangat halus ke `#FAFAFB` agar mata mudah melacak baris panjang.

### 7.3 Status Badge & Chip (`badge`, `chip`)

| Kategori Status | Nilai Sistem (`DATABASE_SCHEME.md`) | Label UI | Gaya Visual |
|---|---|---|---|
| **Status Stok** | `stok > stok_minimum` | `● Tersedia` | Latar `#D2FDE1`, teks `#166534`, pill |
| **Status Stok** | `0 < stok <= stok_minimum` | `▲ Menipis` | Latar `#F4E5CE`, teks `#8A4B08`, pill |
| **Status Stok** | `stok == 0` | `✕ Habis` | Latar `#F2DEDD`, teks `#B4232C`, pill |
| **Jenis Barang** | `habis_pakai` / `aset` | `Habis Pakai` / `Aset` | Netral `#F5F5F5` teks `#3A3A3F` / Info `#E6EEFA` teks `#1E40AF` |
| **Kondisi Aset** | `baik` | `Baik` | Latar `#D2FDE1`, teks `#166534` |
| **Kondisi Aset** | `rusak_ringan` | `Rusak Ringan` | Latar `#F4E5CE`, teks `#8A4B08` |
| **Kondisi Aset** | `dalam_perbaikan` | `Dalam Perbaikan` | Latar `#E6EEFA`, teks `#1E40AF` |
| **Kondisi Aset** | `rusak_berat` | `Rusak Berat` | Latar `#F2DEDD`, teks `#B4232C` |
| **Status Transaksi** | `selesai` / `dibatalkan` | `✓ Selesai` / `✕ Dibatalkan` | Hijau positif / Merah danger |
| **Status Aktif** | `is_active = true` / `false` | `Aktif` / `Nonaktif` | Hijau positif / Netral abu `#ECECEF` teks `#6B6B72` |

### 7.4 Modal/Dialog vs Halaman Form Penuh

Untuk menjaga kesederhanaan PHP Native MVC dan kenyamanan input gudang:
- **Gunakan Halaman Form Penuh (`create.php`, `edit.php`):** Untuk seluruh form CRUD master (`barang`, `kategori`, `lokasi`, `pemasok`, `users`) dan form transaksi multi-item (`barang_masuk/create`, `barang_keluar/create`). Pola ini mendukung validasi server Post-Redirect-Get (PRG), `old()` input, dan URL yang jelas tanpa logika state modal yang rapuh.
- **Gunakan Dialog Konfirmasi Ringan (`<dialog>` HTML5 Native):** Khusus untuk aksi destruktif/audit berisiko tinggi:
  1. Konfirmasi **Nonaktifkan / Aktifkan** entitas master atau akun pengguna (`PATCH ...`).
  2. Konfirmasi **Pembatalan (Void) Transaksi** oleh Admin, yang di dalamnya berisi `<textarea required name="alasan_batal">` dan token CSRF.

### 7.5 Flash & Toast Notification (`partials/flash.php`)

- Ditampilkan di bagian atas area konten utama tepat di bawah Topbar.
- Empat tipe pesan (`success`, `warning`, `error`, `info`), masing-masing memiliki:
  - Garis aksen atau latar semantik lembut sesuai §2.2.
  - Ikon status di kiri, pesan teks jelas (atau daftar poin error validasi per field), dan tombol tutup `×` (`aria-label="Tutup notifikasi"`).
  - Atribut ARIA: `role="alert"` untuk `error`/`warning` dan `role="status"` untuk `success`/`info`.
- Flash sukses dapat menutup otomatis opsional setelah `6 detik` (hanya jika tidak sedang di-hover/difokus), sementara **pesan error tidak boleh hilang otomatis** agar petugas sempat membaca item mana yang gagal validasi stok.

### 7.6 Tombol, Fokus Keyboard, & Aksesibilitas

| Varian Tombol | Kelas CSS | Tampilan |
|---|---|---|
| **Primary Dark** | `.btn.btn--dark` | Latar `#28272C`, teks `#FFFFFF`, pill `999px`, tinggi `38px` |
| **Secondary Outline** | `.btn.btn--outline` | Latar `#FFFFFF`, border `1px solid #D8D8DF`, teks `#18181A`, pill |
| **Danger / Void** | `.btn.btn--danger` | Latar `#B4232C`, teks `#FFFFFF`, pill (untuk tombol konfirmasi pembatalan transaksi) |
| **Danger Outline** | `.btn.btn--danger-outline` | Latar `#FFFFFF`, border `#F2DEDD` / `#B4232C`, teks `#B4232C` |
| **Icon Button** | `.btn-icon` | Persegi `38px × 38px`, radius `10px`, border `1px solid #ECECEF` |
| **Disabled State** | `:disabled` | Opasitas `0.5`, `cursor: not-allowed`, tidak merespons klik |

**Aturan Fokus & Keyboard:**
- Wajib menyertakan tautan `Skip to content` (*Lewati ke konten utama*) yang muncul saat tombol `Tab` pertama ditekan.
- Seluruh elemen interaktif wajib menampilkan `:focus-visible`:
  - Di atas permukaan terang (`#FFFFFF` / `#F5F5F5`): `outline: 2px solid #18181A; outline-offset: 2px;`
  - Di atas permukaan gelap (`#333237` / `#28272C`): `outline: 2px solid #F1FF74; outline-offset: 2px;`
- Modal `<dialog>` native otomatis mengelola fokus dan dapat ditutup dengan tombol `Esc`.

---

## 8. Panduan Responsivitas & Mode Cetak

### 8.1 Breakpoint Standar

| Breakpoint | Rentang Layar | Tata Letak Sidebar | Grid KPI Dashboard | Grid Konten & Tabel |
|---|---|---|---|---|
| **Desktop** | `>= 1024px` | Sidebar tetap di kiri (`240px`), dapat diciutkan opsional ke ikon (`76px`) dengan preferensi tersimpan di `localStorage` | 4 kolom sejajar (`1fr 1fr 1fr 1fr`) | Grid 12 kolom (Grafik 7–8 col + Stok Kritis 4–5 col); tabel tampil penuh |
| **Tablet (Perangkat Gudang)** | `768px – 1023px` | Sidebar berubah menjadi *slide-over drawer* tersembunyi, dibuka lewat tombol `[≡]` di Topbar + backdrop gelap | 2 kolom × 2 baris (`repeat(2, 1fr)`) | Modul bertumpuk atau 2 kolom; tabel dibungkus `.table-wrap` (*horizontal scroll*) |
| **Mobile** | `< 768px` | Drawer penuh (`max-width: 280px`), bingkai luar `#18181A` padding dihilangkan (`0px`) agar ruang layar maksimal | 1 kolom (atau 2 kolom kompak bila layar `>= 480px`) | Chip filter dapat digulir horizontal (`overflow-x: auto`); baris form bertumpuk vertikal; tombol aksi form lebar penuh (`100%`) |

### 8.2 Ergonomi Layar Sentuh untuk Operasional Gudang

- Target sentuh minimum tombol aksi, input jumlah barang, dan tautan navigasi pada tablet/mobile adalah **`40px–44px`** tingginya.
- Pada form **Barang Masuk / Barang Keluar**, di layar `< 768px`, tabel baris item dinamis berubah menjadi kartu baris bertumpuk (*stacked item cards*) sehingga petugas gudang mudah memilih barang dan mengetik kuantitas tanpa harus menggeser tabel ke kiri-kanan terus-menerus.

### 8.3 Mode Cetak (`layouts/print.php` & `@media print`)

Digunakan pada `/barang-masuk/{id}/print`, `/barang-keluar/{id}/print`, dan `/laporan/print`:
- Menghilangkan sidebar, topbar, tombol filter, banner flash, dan tombol navigasi.
- Mengubah seluruh latar menjadi putih murni `#FFFFFF`, teks `#000000` / `#18181A`, serta garis tabel abu gelap tajam (`#CBD5E1` / `#94A3B8`) agar hasil cetak hitam-putih tetap terbaca jelas.
- Menyertakan kop dokumen ringkas (Nama Sistem/Instansi, Judul Dokumen, Tanggal Cetak, Nama Pencetak) serta kolom tanda tangan untuk bukti serah terima barang masuk/keluar.

---

## 9. Starter CSS Custom Properties & Komponen Dasar (`app.css`)

Kode CSS berikut dirancang siap pakai untuk `public/assets/css/app.css` dan `src/Views/` tanpa memerlukan Tailwind, Bootstrap, atau preprocessor SCSS:

```css
/* ==========================================================================
   Sistem Manajemen Inventaris Barang — Design Tokens & Base Styles
   Acuan: DESIGN.md v2.0 (WCAG 2.1 AA Compliant)
   ========================================================================== */

:root {
  /* 1. Palet Inti (Dark Frame + Light Canvas) */
  --ink-900: #18181A;
  --ink-800: #28272C;
  --ink-700: #333237;
  --canvas: #F5F5F5;
  --surface: #FFFFFF;
  --surface-hover: #FAFAFB;

  /* 2. Aksen Acid-Lime (Hanya untuk permukaan gelap, grafik, dan indikator non-teks) */
  --lime-400: #F1FF74;
  --lime-300: #E8FD7E;
  --lime-brand: #E3F63A;
  --lime-wash: #F1F5DA;
  --chart-in-stroke: #849B00;

  /* 3. Warna Semantik (Lolos kontras teks >= 4.5:1) */
  --positive-bg: #D2FDE1;
  --positive-fg: #166534;
  --positive-on-dark-bg: #2E4734;
  --positive-on-dark-fg: #7BE0A0;

  --warning-bg: #F4E5CE;
  --warning-fg: #8A4B08;

  --danger-bg: #F2DEDD;
  --danger-fg: #B4232C;

  --info-bg: #E6EEFA;
  --info-fg: #1E40AF;

  --pink-200: #EFC9C8;
  --pink-400: #F28B8B;

  /* 4. Teks & Garis Netral */
  --text-strong: #18181A;
  --text-default: #3A3A3F;
  --text-muted: #6B6B72;         /* Diperbaiki dari #8C8C92 agar lolos WCAG AA (~5.2:1) */
  --text-on-dark: #FFFFFF;
  --text-on-dark-muted: #B3B3BA;
  --border-subtle: #ECECEF;
  --border-control: #D8D8DF;
  --border-dark-subtle: rgba(255, 255, 255, 0.1);

  /* 5. Tipografi */
  --font-sans: "Outfit", "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", sans-serif;
  --font-mono: ui-monospace, "JetBrains Mono", Consolas, monospace;

  --fs-title: 1.75rem;      /* 28px */
  --fs-kpi: 1.75rem;        /* 28px */
  --fs-heading: 1.25rem;    /* 20px */
  --fs-card-title: 1rem;    /* 16px */
  --fs-body: 0.875rem;      /* 14px */
  --fs-control: 0.8125rem;  /* 13px */
  --fs-caption: 0.75rem;    /* 12px */
  --fs-overline: 0.6875rem; /* 11px */

  /* 6. Geometri & Elevasi */
  --radius-frame: 16px;
  --radius-card: 14px;
  --radius-control: 10px;
  --radius-pill: 999px;
  --shadow-float: 0 10px 30px rgba(24, 24, 26, 0.14);

  /* 7. Skala Spasi & Tata Letak */
  --space-1: 4px;
  --space-2: 8px;
  --space-3: 12px;
  --space-4: 16px;
  --space-5: 20px;
  --space-6: 24px;
  --space-8: 32px;

  --sidebar-w: 240px;
  --sidebar-collapsed-w: 76px;
  --gutter: 16px;
  --transition-fast: 160ms ease;
}

/* Reset Ringan & Aksesibilitas Dasar */
*, *::before, *::after {
  box-sizing: border-box;
}

body {
  margin: 0;
  font-family: var(--font-sans);
  font-size: var(--fs-body);
  line-height: 1.5;
  color: var(--text-default);
  background: var(--ink-900);
  -webkit-font-smoothing: antialiased;
}

.tabular-nums {
  font-variant-numeric: tabular-nums;
}

.skip-link {
  position: absolute;
  left: -9999px;
  top: var(--space-3);
  z-index: 1000;
  padding: var(--space-2) var(--space-4);
  border-radius: var(--radius-pill);
  background: var(--lime-400);
  color: var(--ink-900);
  font-weight: 600;
  text-decoration: none;
}

.skip-link:focus {
  left: var(--space-4);
}

:focus-visible {
  outline: 2px solid var(--ink-900);
  outline-offset: 2px;
}

.sidebar :focus-visible,
.card--dark :focus-visible {
  outline: 2px solid var(--lime-400);
  outline-offset: 2px;
}

/* Application Shell */
.app-shell {
  display: flex;
  min-height: 100vh;
  background: var(--ink-900);
  padding: var(--space-3);
  gap: var(--space-3);
}

.sidebar {
  width: var(--sidebar-w);
  flex-shrink: 0;
  background: var(--ink-700);
  color: var(--text-on-dark);
  border-radius: var(--radius-frame);
  display: flex;
  flex-direction: column;
  padding: var(--space-4) var(--space-3);
}

.workspace {
  flex: 1;
  min-width: 0;
  background: var(--canvas);
  border-radius: var(--radius-frame);
  padding: var(--space-6);
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
}

/* Navigasi Sidebar */
.nav-group-label {
  font-size: var(--fs-overline);
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--text-on-dark-muted);
  padding: var(--space-3) var(--space-3) var(--space-2);
}

.nav-item {
  position: relative;
  display: flex;
  align-items: center;
  gap: var(--space-3);
  min-height: 40px;
  padding: 0 var(--space-3);
  border-radius: var(--radius-control);
  color: var(--text-on-dark-muted);
  text-decoration: none;
  font-size: var(--fs-control);
  font-weight: 500;
  transition: color var(--transition-fast), background-color var(--transition-fast);
}

.nav-item:hover {
  color: var(--text-on-dark);
  background: rgba(255, 255, 255, 0.06);
}

.nav-item.is-active {
  color: var(--text-on-dark);
  font-weight: 600;
  background: rgba(255, 255, 255, 0.08);
}

.nav-item.is-active::before {
  content: "";
  position: absolute;
  left: calc(var(--space-3) * -1);
  top: 8px;
  bottom: 8px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: var(--lime-400);
}

.nav-item.is-active .nav-icon {
  color: var(--lime-400);
}

/* Kartu & Grid */
.kpi-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--gutter);
}

.card {
  background: var(--surface);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-card);
  padding: var(--space-5);
}

.card--dark {
  background: var(--ink-800);
  color: var(--text-on-dark);
  border-color: transparent;
}

.kpi-value {
  font-size: var(--fs-kpi);
  font-weight: 600;
  line-height: 1.15;
  color: var(--text-strong);
  font-variant-numeric: tabular-nums;
}

.card--dark .kpi-value {
  color: var(--text-on-dark);
}

/* Tombol & Chip Pill */
.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-2);
  height: 38px;
  padding: 0 var(--space-4);
  border-radius: var(--radius-pill);
  border: 1px solid transparent;
  font-family: var(--font-sans);
  font-size: var(--fs-control);
  font-weight: 500;
  text-decoration: none;
  cursor: pointer;
  transition: background-color var(--transition-fast), border-color var(--transition-fast);
}

.btn--dark {
  background: var(--ink-800);
  color: var(--text-on-dark);
}

.btn--dark:hover {
  background: var(--ink-900);
}

.btn--outline {
  background: var(--surface);
  border-color: var(--border-control);
  color: var(--text-strong);
}

.btn--outline:hover {
  background: var(--canvas);
}

.btn--danger {
  background: var(--danger-fg);
  color: var(--text-on-dark);
}

.btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 var(--space-3);
  border-radius: var(--radius-pill);
  border: 1px solid var(--border-subtle);
  background: var(--surface);
  color: var(--text-muted);
  font-size: var(--fs-caption);
  font-weight: 500;
  text-decoration: none;
  cursor: pointer;
}

.chip.is-active {
  background: var(--ink-800);
  border-color: var(--ink-800);
  color: var(--text-on-dark);
}

/* Badge Status Semantik */
.badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px;
  border-radius: var(--radius-pill);
  font-size: var(--fs-caption);
  font-weight: 600;
  line-height: 1.3;
  white-space: nowrap;
}

.badge--positive { background: var(--positive-bg); color: var(--positive-fg); }
.badge--warning  { background: var(--warning-bg);  color: var(--warning-fg); }
.badge--danger   { background: var(--danger-bg);   color: var(--danger-fg); }
.badge--info     { background: var(--info-bg);     color: var(--info-fg); }
.badge--neutral  { background: var(--canvas);      color: var(--text-muted); }

/* Tabel Data */
.table-wrap {
  width: 100%;
  overflow-x: auto;
}

.data-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
}

.data-table th {
  padding: var(--space-3) var(--space-3);
  font-size: var(--fs-caption);
  font-weight: 500;
  color: var(--text-muted);
  border-bottom: 1px solid var(--border-subtle);
  white-space: nowrap;
}

.data-table td {
  padding: var(--space-3) var(--space-3);
  font-size: var(--fs-body);
  color: var(--text-default);
  border-bottom: 1px solid var(--border-subtle);
  vertical-align: middle;
}

.data-table tbody tr:hover {
  background: var(--surface-hover);
}

/* Formulir & Validasi */
.form-control {
  width: 100%;
  min-height: 40px;
  padding: 8px 12px;
  border: 1px solid var(--border-control);
  border-radius: var(--radius-control);
  background: var(--surface);
  color: var(--text-strong);
  font-family: var(--font-sans);
  font-size: var(--fs-body);
}

.form-control--search {
  border-radius: var(--radius-pill);
  background: var(--canvas);
  border-color: var(--border-subtle);
  padding-left: 36px;
}

.form-control.is-invalid {
  border-color: var(--danger-fg);
  background: #FFF9F9;
}

.field-error {
  margin-top: 4px;
  font-size: var(--fs-caption);
  color: var(--danger-fg);
  font-weight: 500;
}

/* Responsif Tablet & Mobile */
@media (max-width: 1023px) {
  .kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .sidebar {
    position: fixed;
    left: 0;
    top: 0;
    bottom: 0;
    z-index: 50;
    border-radius: 0 var(--radius-frame) var(--radius-frame) 0;
    transform: translateX(-100%);
    transition: transform 200ms ease;
  }

  .sidebar.is-open {
    transform: translateX(0);
  }
}

@media (max-width: 767px) {
  .app-shell {
    padding: 0;
  }

  .workspace {
    border-radius: 0;
    padding: var(--space-4);
  }

  .kpi-grid {
    grid-template-columns: 1fr;
  }
}

/* Mode Cetak Bersih */
@media print {
  body { background: #FFFFFF; color: #000000; }
  .app-shell { display: block; padding: 0; background: #FFFFFF; }
  .sidebar, .topbar-actions, .no-print { display: none !important; }
  .workspace { padding: 0; background: #FFFFFF; border-radius: 0; }
  .card { border-color: #CBD5E1; break-inside: avoid; }
}
```

---

## 10. Daftar Do / Don't UI/UX Sistem Manajemen Inventaris Barang

### Yang Harus Dilakukan (*Do*)

1. **Pertahankan tepat 1 kartu KPI gelap (`#28272C`)** di posisi pertama baris KPI Dashboard sebagai jangkar visual, sementara kartu lain tetap putih bersih.
2. **Tampilkan stok tersedia + satuan (`pcs`, `unit`, `rim`) secara eksplisit** pada setiap pilihan barang di form **Barang Keluar** agar petugas gudang tidak perlu membuka tab lain untuk mengecek saldo.
3. **Berikan validasi stok langsung di UI sekaligus menjaga validasi atomik di server:** Peringatkan segera bila `jumlah > stok` atau ada barang ganda pada baris form yang sama.
4. **Pasangkan setiap warna semantik dengan ikon dan label teks** (`● Tersedia`, `▲ Menipis`, `✕ Habis`, `✓ Selesai`, `✕ Dibatalkan`) demi aksesibilitas penyandang buta warna.
5. **Sesuaikan kontrol aksi dengan 3 peran (`Admin`, `Staff Gudang`, `Pimpinan`):** Sembunyikan tombol tulis untuk `Pimpinan` dan tombol manajemen pengguna/void untuk `Staff Gudang`, lalu tegakkan `403` di server.
6. **Gunakan dialog konfirmasi khusus dengan kolom alasan wajib** saat Admin membatalkan (*void*) transaksi atau menonaktifkan entitas master yang sudah bertransaksi.
7. **Sediakan alternatif tabel data untuk grafik tren** serta mempertahankan parameter filter aktif pada setiap tautan paginasi, Ekspor CSV, dan Cetak Laporan.

### Yang Tidak Boleh Dilakukan (*Don't*)

1. **Jangan memasukkan elemen demo "Vault" yang tidak relevan:** Dilarang menampilkan kartu promo/langganan berbayar (*"Look For Pro ?"*), rekomendasi AI fiktif, atau istilah penjualan/pelanggan/pengiriman (*Shipment, Customers, Store*).
2. **Jangan menaruh teks warna lime di atas latar putih atau kanvas abu terang** karena melanggar kontras keterbacaan.
3. **Jangan menggunakan `--text-muted` terlalu pucat (`#8C8C92`)** untuk teks baca kecil; selalu gunakan `#6B6B72` atau lebih gelap.
4. **Jangan menambahkan drop shadow tebal pada kartu** maupun *zebra striping* / garis tabel vertikal berat yang membuat kepadatan data gudang terasa melelahkan.
5. **Jangan menyediakan input ubah saldo `stok` langsung pada form Edit Operasional Staff Gudang:** Perubahan stok setelah item terdaftar hanya boleh terjadi melalui transaksi `Barang Masuk` atau `Barang Keluar`.
6. **Jangan menaruh ketergantungan framework frontend berat (React, Vue, Tailwind CDN, dll.):** Gunakan PHP Native View partials (`src/Views/`) dengan CSS tokens dan Vanilla JS ringan yang kompatibel penuh dengan kebijakan CSP `'self'`.
7. **Jangan biarkan pesan error validasi transaksi hilang otomatis (*auto-dismiss*):** Petugas harus tetap melihat item mana yang bermasalah hingga diperbaiki.
