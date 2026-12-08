# Product Requirements Document (PRD) — Sistem Manajemen Inventaris Barang

**Versi Dokumen:** 1.0  
**Status:** Disetujui untuk Perancangan Teknis (`DATABASE_SCHEME.md`, `ARCHITECTURE.md`, `DESIGN.md`, `AGENTS.md`)  
**Proyek:** `aldo_inventory_management` (`Venom\AldoInventoryManagement\`)  
**Tumpukan Teknologi Target:** PHP 8+ Native MVC + PDO (PostgreSQL sebagai database utama, kompatibel penuh dengan MySQL)  
**Konteks Operasional:** Manajemen Inventaris Gudang & Aset Kantor Internal

---

## Daftar Isi

1. [Ringkasan Produk](#1-ringkasan-produk)
2. [Latar Belakang Masalah, Tujuan, dan Ruang Lingkup](#2-latar-belakang-masalah-tujuan-dan-ruang-lingkup)
3. [Profil Pengguna & Matriks Hak Akses (RBAC)](#3-profil-pengguna--matriks-hak-akses-rbac)
4. [Spesifikasi Fungsional per Modul](#4-spesifikasi-fungsional-per-modul)
5. [Pemetaan Kebutuhan ke 10 Tabel Inti](#5-pemetaan-kebutuhan-ke-10-tabel-inti)
6. [Aturan Bisnis Kunci](#6-aturan-bisnis-kunci)
7. [Kebutuhan Non-Fungsional](#7-kebutuhan-non-fungsional)
8. [Alur Pengguna Utama (User Flow)](#8-alur-pengguna-utama-user-flow)
9. [Kriteria Penerimaan (Acceptance Criteria)](#9-kriteria-penerimaan-acceptance-criteria)
10. [Referensi Silang Dokumen Perancangan](#10-referensi-silang-dokumen-perancangan)

---

## 1. Ringkasan Produk

**Sistem Manajemen Inventaris Barang** adalah aplikasi web internal untuk mengelola siklus pencatatan aset kantor, stok barang habis pakai, lokasi penyimpanan, data pemasok, transaksi barang masuk, transaksi barang keluar, serta pelaporan mutasi secara terpusat dan teraudit.

Aplikasi dibangun menggunakan **PHP 8+ Native MVC** kustom di direktori `src/` (namespace PSR-4 `Venom\AldoInventoryManagement\` via Composer dengan dependensi minimal, misalnya `vlucas/phpdotenv`), serta lapisan akses data berbasis **PDO** yang mendukung **PostgreSQL** sebagai target utama dan tetap berjalan penuh di **MySQL**. Antarmuka pengguna mengadopsi prinsip tata letak dan hierarki visual dari `DESIGN.md` serta `docs/ui-principal.png` sebagai referensi prinsip desain (bukan rancangan akhir yang kaku), disesuaikan sepenuhnya untuk alur kerja gudang dan inventaris kantor internal.

---

## 2. Latar Belakang Masalah, Tujuan, dan Ruang Lingkup

### 2.1 Latar Belakang Masalah

Operasional gudang dan pengelolaan aset kantor internal sering mengalami kendala ketika pencatatan masih dilakukan melalui lembar kerja terpisah atau formulir manual:

1. **Ketidaksinkronan stok aktual dan catatan:** Barang masuk dan keluar tidak langsung memperbarui saldo stok secara atomik sehingga berisiko menimbulkan selisih stok atau pengeluaran barang melebihi persediaan (*stok minus*).
2. **Kurangnya visibilitas lokasi dan kondisi aset:** Sulit melacak di rak/ruangan mana suatu barang atau aset disimpan, siapa pemasoknya, dan bagaimana kondisi terkini aset tersebut.
3. **Keterlambatan deteksi stok menipis:** Tidak ada indikator batas minimum stok (`stok_minimum`) yang memicu pemantauan pengisian ulang sebelum barang benar-benar habis.
4. **Lemahnya jejak audit & pemisahan wewenang:** Semua pihak memiliki akses yang sama atau tidak tercatat siapa yang menginput transaksi, kapan terjadi, dan untuk keperluan apa barang keluar.
5. **Keterbatasan pelaporan untuk manajemen:** Pimpinan memerlukan ringkasan kondisi inventaris, pergerakan stok, dan laporan yang dapat diekspor tanpa harus meminta rekap manual dari staf gudang.

### 2.2 Tujuan Produk & Indikator Keberhasilan

| Tujuan | Indikator Keberhasilan (Target MVP) |
|---|---|
| Menjaga akurasi saldo stok secara real-time | 100% transaksi barang masuk/keluar memperbarui stok secara atomik tanpa stok negatif |
| Mempercepat pencatatan mutasi multi-item | Satu transaksi masuk/keluar dapat memuat banyak baris barang dalam satu pengiriman formulir |
| Memisahkan wewenang operasional dan pengawasan | 3 peran (`Admin`, `Staff Gudang`, `Pimpinan`) terisolasi ketat pada lapisan UI dan server |
| Memudahkan pemantauan aset & stok kritis | Barang di bawah `stok_minimum` tampil otomatis di dashboard dan laporan stok kritis |
| Menjamin fleksibilitas infrastruktur database | Aplikasi beroperasi identik pada PostgreSQL (utama) dan MySQL tanpa mengubah logika bisnis |

### 2.3 Ruang Lingkup MVP (In-Scope & Out-of-Scope)

#### Termasuk dalam MVP (In-Scope)
- Autentikasi berbasis sesi (login/logout) dan kontrol akses berbasis peran (RBAC) untuk 3 peran: **Admin**, **Staff Gudang**, dan **Pimpinan**.
- Manajemen pengguna & penugasan peran oleh Admin.
- Dashboard ringkasan inventaris (KPI utama, grafik tren masuk vs keluar, daftar stok kritis/menipis, ringkasan mutasi terbaru).
- Pengelolaan Master Data: **Kategori Barang**, **Lokasi Penyimpanan**, **Pemasok**, dan **Barang/Aset** (termasuk SKU/kode barang, stok minimum, tipe item, dan kondisi aset).
- Pencatatan transaksi **Barang Masuk** (header + multi-item detail) dengan penambahan stok otomatis.
- Pencatatan transaksi **Barang Keluar** (header + multi-item detail) dengan validasi stok tidak boleh minus dan pengurangan stok otomatis.
- Pembatalan/koreksi transaksi yang aman dan teraudit sesuai aturan bisnis.
- **Laporan & Riwayat Mutasi** (kartu stok/mutasi, laporan stok saat ini & stok menipis, laporan barang masuk, laporan barang keluar, daftar kondisi aset) beserta fitur cetak/ekspor (CSV & tampilan siap cetak/PDF browser).
- Pencarian, penyaringan (filter), pengurutan, dan paginasi server-side pada seluruh daftar dan laporan.

#### Di Luar Ruang Lingkup MVP (Out-of-Scope)
- Integrasi perangkat keras pemindai barcode/RFID langsung dan pencetakan label barcode khusus.
- Manajemen multi-cabang/multi-gudang dengan alur *stock transfer* berjenjang antar cabang dan persetujuan lintas cabang (MVP menggunakan satu lingkup organisasi dengan banyak `lokasi` penyimpanan internal).
- Modul pembelian/pengadaan (*Purchase Order*, persetujuan anggaran, faktur pajak) serta modul penjualan/POS/pembayaran pelanggan.
- Pelacakan nomor seri (*serial number*) per unit fisik secara terpisah di tabel anak khusus untuk setiap unit aset identik.
- Notifikasi eksternal otomatis (email SMTP, WhatsApp, push notification) dan penjadwalan *cron* pihak ketiga.
- Prediksi stok berbasis AI/ML, paket berlangganan SaaS, atau integrasi API ERP eksternal (catatan: elemen demo SaaS/AI/penjualan pada gambar referensi visual awal `docs/ui-principal.png` seperti kartu promo *Upgrade* atau *AI Restock* tidak diimplementasikan sebagai fitur produk dan telah dikeluarkan dari `DESIGN.md`).

---

## 3. Profil Pengguna & Matriks Hak Akses (RBAC)

### 3.1 Profil Pengguna (`roles`)

1. **Admin (`admin`)**  
   Bertanggung jawab atas tata kelola sistem, pemeliharaan seluruh master data, manajemen akun pengguna serta peran, pengawasan transaksi, pembatalan transaksi bila diperlukan, dan pelaporan penuh.
2. **Staff Gudang (`staff_gudang`)**  
   Pengguna operasional harian yang memeriksa ketersediaan stok, mencatat transaksi barang masuk dari pemasok, mencatat transaksi barang keluar untuk kebutuhan unit/pemohon internal, memperbarui status/kondisi stok operasional harian sesuai kewenangan, serta meninjau riwayat mutasi.
3. **Pimpinan / Viewer (`pimpinan`)**  
   Pemangku kepentingan manajemen yang memantau ringkasan dashboard, posisi stok dan aset, riwayat transaksi masuk/keluar, serta mengunduh/mencetak laporan secara **read-only** tanpa kemampuan mengubah data.

### 3.2 Matriks Hak Akses (RBAC)

Keterangan simbol: **C** = Create (Tambah), **R** = Read (Lihat/Daftar/Detail), **U** = Update (Ubah), **D** = Delete/Nonaktifkan, **V** = Void/Batalkan Transaksi, **E** = Ekspor/Cetak, **—** = Tidak Diizinkan.

| Modul / Fitur | Admin | Staff Gudang | Pimpinan (Viewer) | Catatan Kewenangan |
|---|---|---|---|---|
| **Autentikasi & Profil Sendiri** (Login, Logout, Lihat/Ubah Password Sendiri) | R, U | R, U | R, U | Semua pengguna aktif dapat login, logout, dan mengganti kata sandi miliknya sendiri |
| **Manajemen Pengguna & Peran** (`users`, `roles`) | C, R, U, D | — | — | Hanya Admin yang dapat membuat/mengedit/menonaktifkan user dan menetapkan role |
| **Dashboard Ringkasan Inventaris** | R | R | R | Akses baca untuk semua peran; tombol aksi cepat tambah transaksi hanya tampil untuk Admin & Staff Gudang |
| **Master Kategori Barang** (`kategori_barang`) | C, R, U, D | R | R | Staff Gudang & Pimpinan hanya membaca daftar kategori sebagai referensi |
| **Master Lokasi Penyimpanan** (`lokasi`) | C, R, U, D | R | R | Staff Gudang & Pimpinan hanya melihat lokasi rak/ruangan |
| **Master Pemasok** (`pemasok`) | C, R, U, D | R | R | Staff Gudang memilih pemasok saat transaksi masuk; pengelolaan master oleh Admin |
| **Master Barang/Aset & Stok** (`barang`) | C, R, U, D | R, U* | R | *Staff Gudang dapat memperbarui informasi operasional harian (mis. lokasi penempatan, catatan/kondisi aset, penyesuaian operasional terbatas jika diaktifkan atau stok minimum tidak diubah sembarangan — lihat rincian pada Modul 4.6). Penghapusan/penonaktifan barang hanya oleh Admin |
| **Transaksi Barang Masuk** (`barang_masuk`, `detail_barang_masuk`) | C, R, V, E | C, R, E | R, E | Admin & Staff Gudang dapat mencatat transaksi masuk; pembatalan (*void*) transaksi hanya oleh Admin; semua peran dapat melihat & mengekspor sesuai modul laporan |
| **Transaksi Barang Keluar** (`barang_keluar`, `detail_barang_keluar`) | C, R, V, E | C, R, E | R, E | Admin & Staff Gudang dapat mencatat transaksi keluar dengan validasi stok; pembatalan (*void*) hanya oleh Admin |
| **Laporan & Riwayat Mutasi** | R, E | R, E* | R, E | *Staff Gudang dapat melihat riwayat mutasi & daftar stok untuk operasional; laporan ringkasan manajerial & ekspor penuh tersedia untuk Admin dan Pimpinan (serta cetak bukti transaksi untuk Staff Gudang) |

> **Prinsip Penegakan RBAC:** Pengecekan hak akses wajib dilakukan di **sisi server (middleware/controller guard)** pada setiap rute HTTP/aksi, bukan hanya menyembunyikan tombol di antarmuka. Permintaan yang tidak berwenang wajib ditolak dengan respons HTTP `403 Forbidden`.

---

## 4. Spesifikasi Fungsional per Modul

### 4.1 Autentikasi & Manajemen Pengguna/Peran (`users`, `roles`)

#### Tujuan
Mengamankan akses aplikasi dan memastikan setiap aktivitas operasional tercatat atas nama pengguna yang terautentikasi sesuai perannya.

#### Fitur & Kebutuhan Fungsional
1. **Login & Sesi:**
   - Pengguna masuk menggunakan `username` atau `email` dan `password`.
   - Sistem memverifikasi status akun aktif (`is_active`). Akun nonaktif tidak dapat masuk dan mendapat pesan informatif tanpa membocorkan detail kredensial.
   - Setelah login berhasil, sistem melakukan regenerasi session ID dan mengarahkan pengguna ke Dashboard.
2. **Logout & Manajemen Sesi:**
   - Logout menghancurkan sesi di server secara menyeluruh.
   - Sesi memiliki batas waktu kedaluwarsa (*session timeout*) saat idle.
3. **Manajemen Peran (`roles`):**
   - Menyediakan 3 peran baku sistem: `Admin`, `Staff Gudang`, dan `Pimpinan`.
   - Nama dan kode peran bersifat referensi tetap agar penegakan RBAC konsisten; Admin dapat melihat daftar peran beserta ringkasan hak akses dan jumlah pengguna pada tiap peran.
4. **Manajemen Pengguna (`users`) — Khusus Admin:**
   - Membuat akun pengguna baru (nama lengkap, username unik, email unik, password awal, pilihan peran dari `roles`, status aktif).
   - Memperbarui data pengguna, mengganti peran, mereset password pengguna, atau menonaktifkan akun (`is_active = false`) tanpa menghapus riwayat transaksi yang pernah dibuat pengguna tersebut.
   - Pencegahan *self-lockout*: Admin tidak dapat menonaktifkan akunnya sendiri atau menurunkan perannya sendiri apabila merupakan satu-satunya Admin aktif di sistem.

---

### 4.2 Dashboard Ringkasan Inventaris

#### Tujuan
Memberikan gambaran menyeluruh kondisi stok, nilai/status aset, tren pergerakan barang, dan peringatan dini dalam satu layar ringkas.

#### Fitur & Kebutuhan Fungsional
1. **Kartu KPI Utama (4 Kartu Ringkas):**
   - **Total Jenis Barang/Aset:** Jumlah SKU aktif yang terdaftar (dapat dirinci barang habis pakai vs aset).
   - **Total Stok Unit Tersedia:** Akumulasi jumlah stok aktif seluruh barang.
   - **Barang Stok Kritis / Habis:** Jumlah item yang memenuhi `stok <= stok_minimum` (termasuk yang `stok == 0`), disertai penanda peringatan visual dan tautan langsung ke daftar terfilter.
   - **Aktivitas Mutasi Periode Berjalan:** Ringkasan total transaksi/unit Barang Masuk vs Barang Keluar pada bulan berjalan (dengan indikator perubahan dibanding bulan sebelumnya bila tersedia).
   - *Catatan UI:* Mengikuti prinsip `DESIGN.md`, kartu KPI pertama tampil kontras gelap sebagai jangkar fokus utama, sementara kartu lain tampil terang dengan indikator warna semantik + teks/ikon.
2. **Grafik Tren Pergerakan Stok (Barang Masuk vs Barang Keluar):**
   - Grafik garis/area dua seri yang membandingkan volume **Barang Masuk** dan **Barang Keluar** per hari/minggu/bulan dengan pemilih periode (Mingguan / Bulanan / Tahunan) dan filter kategori opsional.
   - Menyediakan alternatif data tekstual/tabel ringkas agar tetap aksesibel.
3. **Daftar Peringatan Stok Minimum (Stok Menipis & Habis):**
   - Menampilkan item dengan kondisi `stok == 0` (Habis) dan `0 < stok <= stok_minimum` (Menipis), lengkap dengan SKU, nama barang, lokasi, stok saat ini, dan batas minimum.
4. **Ringkasan Transaksi Terbaru & Distribusi Inventaris:**
   - Tabel ringkas 5–10 transaksi masuk & keluar terbaru (nomor transaksi, tanggal, tipe masuk/keluar, jumlah item, pencatat).
   - Ringkasan sebaran barang berdasarkan **Kategori** atau **Kondisi Aset** (Baik, Rusak Ringan, Rusak Berat, Perbaikan).
5. **Aksi Cepat Berdasarkan Peran:**
   - Untuk `Admin` & `Staff Gudang`: tombol pintasan **Catat Barang Masuk**, **Catat Barang Keluar**, dan **Tambah Barang** (khusus Admin).
   - Untuk `Pimpinan`: tombol pintasan **Lihat Laporan** dan **Ekspor Ringkasan** (tanpa tombol ubah/tambah data).

---

### 4.3 Master Kategori Barang (`kategori_barang`)

#### Tujuan
Mengelompokkan barang dan aset secara terstruktur untuk memudahkan pencarian, penyaringan, dan rekapitulasi laporan.

#### Fitur & Kebutuhan Fungsional
- **Daftar & Pencarian:** Menampilkan kode kategori, nama kategori, deskripsi, jumlah item terdaftar, dan status aktif.
- **Tambah & Ubah (Admin):** Kode kategori unik (mis. `KAT-ELK`, `KAT-ATK`), nama kategori unik, deskripsi opsional, dan status aktif.
- **Hapus / Nonaktifkan (Admin):**
  - Kategori yang masih digunakan oleh satu atau lebih baris pada tabel `barang` **tidak boleh dihapus permanen** (*hard delete* ditolak oleh sistem dengan pesan yang jelas).
  - Admin dapat menonaktifkan kategori (`is_active = false`) agar tidak muncul di pilihan pembuatan barang baru, sementara data historis tetap utuh.

---

### 4.4 Master Lokasi Penyimpanan (`lokasi`)

#### Tujuan
Mencatat secara akurat titik fisik penyimpanan barang atau penempatan aset (gudang, rak, lemari, ruangan, atau lantai) untuk mempercepat pelacakan dan *stock opname*.

#### Fitur & Kebutuhan Fungsional
- **Daftar & Pencarian:** Menampilkan kode lokasi, nama lokasi, keterangan/area (mis. "Gedung A - Lantai 2 - Rak B3"), jumlah SKU di lokasi tersebut, dan status aktif.
- **Tambah & Ubah (Admin):** Kode lokasi unik (mis. `RAK-A01`, `R-IT-02`), nama lokasi, deskripsi/alamat internal, dan status aktif.
- **Hapus / Nonaktifkan (Admin):**
  - Lokasi yang masih direferensikan oleh data `barang` **tidak boleh dihapus permanen**. Admin dapat memindahkan barang ke lokasi lain terlebih dahulu atau menonaktifkan lokasi tersebut.

---

### 4.5 Master Pemasok (`pemasok`)

#### Tujuan
Menyimpan daftar vendor/rekanan pengadaan barang beserta kontak resminya sebagai referensi transaksi barang masuk dan pelacakan sumber barang.

#### Fitur & Kebutuhan Fungsional
- **Daftar & Pencarian:** Menampilkan kode pemasok, nama pemasok, nama kontak (PIC), nomor telepon, email, kota/alamat, dan status aktif.
- **Tambah & Ubah (Admin):** Kode pemasok unik, nama pemasok wajib, nomor telepon, email (validasi format email bila diisi), alamat lengkap, nama kontak PIC, dan catatan.
- **Hapus / Nonaktifkan (Admin):**
  - Pemasok yang sudah tercatat dalam transaksi `barang_masuk` **tidak boleh dihapus permanen** agar riwayat pengadaan tetap valid; gunakan status nonaktif (`is_active = false`).

---

### 4.6 Master Barang/Aset & Pemantauan Stok (`barang`)

#### Tujuan
Menjadi pusat data seluruh inventaris (baik barang habis pakai maupun aset tetap kantor) beserta saldo stok terkini, batas stok minimum, lokasi penyimpanan, dan kondisi aset.

#### Fitur & Kebutuhan Fungsional
1. **Atribut Inti Barang/Aset:**
   - **Kode Barang / SKU:** Unik, wajib diisi (atau otomatis berdasarkan pola jika diinginkan), digunakan untuk identifikasi cepat.
   - **Nama Barang:** Nama deskriptif barang/aset.
   - **Jenis Inventaris (`jenis_barang`):** Membedakan `habis_pakai` (ATK, tinta, komponen konsumsi) dan `aset` (laptop, meja, proyektor, mesin gudang).
   - **Kategori (`kategori_id`):** Relasi wajib ke `kategori_barang`.
   - **Lokasi Penyimpanan (`lokasi_id`):** Relasi wajib ke `lokasi`.
   - **Satuan (`satuan`):** Unit pengukuran (mis. `pcs`, `unit`, `box`, `rim`, `set`).
   - **Stok Saat Ini (`stok`):** Nilai numerik non-negatif (`>= 0`). Pada saat barang pertama dibuat, stok awal dapat diisi (`>= 0`), dan setelah itu perubahan stok dilakukan melalui transaksi `barang_masuk` / `barang_keluar` (atau koreksi teraudit).
   - **Stok Minimum (`stok_minimum`):** Ambang batas peringatan stok menipis (`>= 0`).
   - **Kondisi Barang/Aset (`kondisi`):** Status kondisi fisik (`baik`, `rusak_ringan`, `rusak_berat`, `dalam_perbaikan`), sangat penting untuk kategori `aset` maupun barang gudang yang terdampak kerusakan.
   - **Harga Satuan Referensi (opsional, `>= 0`):** Untuk estimasi nilai inventaris pada laporan manajerial.
   - **Keterangan & Status Aktif (`is_active`):** Catatan spesifikasi singkat dan penanda item aktif/arsip.
2. **Pemantauan Stok & Status Otomatis:**
   - Sistem menghitung status ketersediaan secara dinamis:
     - **Habis (`out_of_stock`):** `stok == 0`
     - **Stok Menipis (`low_stock`):** `0 < stok <= stok_minimum`
     - **Tersedia / Aman (`available`):** `stok > stok_minimum`
   - Tersedia filter cepat berdasarkan status stok (Semua, Tersedia, Menipis, Habis), kategori, lokasi, jenis (`aset` / `habis_pakai`), dan kondisi aset.
3. **Kewenangan Operasional Harian (Staff Gudang vs Admin):**
   - **Admin:** Penuh (tambah barang baru, ubah seluruh field termasuk SKU/stok minimum/harga referensi, nonaktifkan barang). Tidak boleh menghapus permanen barang yang sudah memiliki riwayat transaksi di `detail_barang_masuk` atau `detail_barang_keluar`.
   - **Staff Gudang:** Dapat melihat seluruh daftar & detail barang, serta memperbarui atribut operasional harian yang diizinkan (lokasi penyimpanan saat relokasi fisik, kondisi aset, dan catatan operasional; **tidak** mengubah saldo stok secara langsung tanpa transaksi dan tidak menghapus barang).
   - **Pimpinan:** Hanya melihat daftar, detail barang, status stok, dan kartu riwayat mutasi barang.
4. **Halaman Detail Barang & Kartu Mutasi:**
   - Menampilkan ringkasan profil barang, status stok, dan daftar kronologis seluruh transaksi `barang_masuk` dan `barang_keluar` yang melibatkan barang tersebut.

---

### 4.7 Transaksi Barang Masuk (`barang_masuk`, `detail_barang_masuk`)

#### Tujuan
Mencatat penerimaan barang dari pemasok (atau pengadaan masuk lainnya) dengan banyak item dalam satu dokumen transaksi dan langsung menambah saldo stok barang secara atomik.

#### Fitur & Kebutuhan Fungsional
1. **Data Header Transaksi (`barang_masuk`):**
   - **Nomor Transaksi (`kode_transaksi`):** Unik, dibuat otomatis oleh sistem (mis. `BM-YYYYMMDD-XXXX`) atau dapat disesuaikan mengikuti format standar.
   - **Tanggal Masuk (`tanggal_masuk`):** Tanggal penerimaan barang (default tanggal hari ini, tidak boleh melebihi batas wajar atau kosong).
   - **Pemasok (`pemasok_id`):** Relasi ke `pemasok` aktif (wajib dipilih, atau pemasok internal/pengembalian bila dimodelkan di master pemasok).
   - **Nomor Referensi / Surat Jalan (`no_referensi`):** Opsional, untuk mencocokkan nomor faktur/DO dari pemasok.
   - **Petugas Pencatat (`user_id`):** Diisi otomatis dari pengguna yang sedang login (`Admin` atau `Staff Gudang`).
   - **Status Transaksi (`status`):** `selesai` (default saat tersimpan) atau `dibatalkan` (jika di-void oleh Admin).
   - **Catatan:** Keterangan tambahan penerimaan.
2. **Data Detail Multi-Item (`detail_barang_masuk`):**
   - Satu transaksi wajib memiliki minimal **1 baris item** barang aktif.
   - Pengguna dapat menambah/menghapus baris item secara dinamis pada formulir sebelum menyimpan.
   - Setiap baris memuat:
     - **Barang (`barang_id`):** Dipilih dari daftar barang aktif (menampilkan SKU, nama, satuan, dan stok saat ini).
     - **Jumlah Masuk (`jumlah`):** Bilangan bulat positif (`>= 1`).
     - **Harga Beli Satuan (`harga_satuan`, opsional):** Bilangan desimal non-negatif (`>= 0`) untuk pencatatan biaya pengadaan.
     - **Catatan Baris (`keterangan`, opsional):** Misalnya kondisi kemasan atau catatan batch singkat.
   - Validasi duplikasi: sistem mencegah pemilihan `barang_id` yang sama pada dua baris terpisah dalam satu transaksi (atau menggabungkannya secara eksplisit dengan konfirmasi), agar data detail bersih dan mudah diaudit.
3. **Pembaruan Stok Otomatis:**
   - Saat transaksi disimpan dalam satu transaksi database ACID, setiap baris pada `detail_barang_masuk` secara otomatis menambah `barang.stok = barang.stok + detail_barang_masuk.jumlah`.
4. **Riwayat & Detail Transaksi:**
   - Daftar transaksi barang masuk dapat dicari berdasarkan nomor transaksi, nama pemasok, nomor referensi, atau rentang tanggal.
   - Halaman detail menampilkan informasi header, daftar item beserta jumlah & subtotal opsional, serta tombol **Cetak Bukti Penerimaan** (dan tombol **Batalkan Transaksi** khusus Admin).

---

### 4.8 Transaksi Barang Keluar (`barang_keluar`, `detail_barang_keluar`)

#### Tujuan
Mencatat pengeluaran atau distribusi barang/aset ke pemohon atau unit kerja internal dengan banyak item dalam satu dokumen, menjamin stok tidak pernah minus, dan langsung mengurangi saldo stok secara atomik.

#### Fitur & Kebutuhan Fungsional
1. **Data Header Transaksi (`barang_keluar`):**
   - **Nomor Transaksi (`kode_transaksi`):** Unik, dibuat otomatis oleh sistem (mis. `BK-YYYYMMDD-XXXX`).
   - **Tanggal Keluar (`tanggal_keluar`):** Tanggal pengeluaran barang.
   - **Penerima / Unit Tujuan (`penerima` / `tujuan`):** Nama pegawai, departemen, atau unit kerja internal penerima barang (wajib diisi).
   - **Petugas Pencatat (`user_id`):** Diisi otomatis dari pengguna yang sedang login (`Admin` atau `Staff Gudang`).
   - **Status Transaksi (`status`):** `selesai` (default) atau `dibatalkan`.
   - **Catatan / Keperluan:** Alasan atau proyek penggunaan barang.
2. **Data Detail Multi-Item (`detail_barang_keluar`):**
   - Satu transaksi wajib memiliki minimal **1 baris item** barang aktif.
   - Setiap baris memuat:
     - **Barang (`barang_id`):** Menampilkan SKU, nama, satuan, dan **stok tersedia saat ini** secara jelas.
     - **Jumlah Keluar (`jumlah`):** Bilangan bulat positif (`>= 1`) dan `<= stok tersedia`.
     - **Catatan Baris (`keterangan`, opsional):** Keterangan penggunaan spesifik.
   - Validasi duplikasi: satu `barang_id` tidak boleh muncul ganda pada baris terpisah dalam satu dokumen transaksi keluar (mencegah lolosnya validasi stok akibat pemecahan baris).
3. **Validasi Stok Tidak Boleh Minus & Pembaruan Stok Otomatis:**
   - Validasi di UI: memberikan peringatan instan jika pengguna mengetik jumlah melebihi stok tersedia.
   - Validasi **wajib di sisi server dalam transaksi database (ACID)**: mengunci baris `barang` terkait (atau pembaruan bersyarat `stok >= jumlah`), memverifikasi seluruh item memiliki stok cukup sebelum melakukan pengurangan. Jika ada 1 item saja yang stoknya tidak mencukupi (misalnya akibat transaksi bersamaan oleh pengguna lain), **seluruh transaksi dibatalkan (ROLLBACK)** dan mengembalikan pesan error spesifik item mana yang stoknya kurang.
   - Jika seluruh item valid, `barang.stok = barang.stok - detail_barang_keluar.jumlah` dijalankan secara atomik.
4. **Riwayat & Detail Transaksi:**
   - Daftar transaksi keluar dapat dicari berdasarkan nomor transaksi, nama penerima/unit tujuan, atau rentang tanggal.
   - Halaman detail menampilkan informasi header, seluruh item keluar, dan tombol **Cetak Bukti Pengeluaran** (serta tombol **Batalkan Transaksi** khusus Admin).

---

### 4.9 Laporan & Riwayat Mutasi

#### Tujuan
Menyediakan visibilitas audit menyeluruh bagi operasional maupun pimpinan, lengkap dengan kemampuan filter dan ekspor data.

#### Fitur & Kebutuhan Fungsional
1. **Riwayat Mutasi Terpadu (Kartu Stok):**
   - Menggabungkan peristiwa `barang_masuk` (+) dan `barang_keluar` (-) secara kronologis (hanya transaksi berstatus `selesai`, atau menampilkan penanda jelas bila ada pembatalan).
   - Dapat difilter berdasarkan **rentang tanggal**, **barang/SKU**, **kategori**, **lokasi**, dan **jenis mutasi** (Masuk / Keluar).
   - Menampilkan kolom: Tanggal, Kode Transaksi, Jenis Mutasi, SKU & Nama Barang, Lokasi, Jumlah (+/-), Pemasok / Penerima, Petugas Pencatat.
2. **Laporan Posisi Stok & Stok Kritis:**
   - Menampilkan seluruh barang beserta kategori, lokasi, stok saat ini, stok minimum, status stok (`Tersedia`, `Menipis`, `Habis`), dan estimasi nilai stok bila harga referensi diisi.
   - Preset filter cepat untuk **"Hanya Stok Menipis & Habis"**.
3. **Laporan Rekapitulasi Barang Masuk & Barang Keluar:**
   - Ringkasan per periode (harian/bulanan/rentang kustom), dikelompokkan atau difilter berdasarkan pemasok (untuk Barang Masuk) atau penerima/unit (untuk Barang Keluar) dan kategori barang.
4. **Laporan Daftar & Kondisi Aset:**
   - Daftar khusus item berjenis `aset` yang menampilkan kode SKU, nama aset, lokasi penempatan, jumlah, dan kondisi fisik (`baik`, `rusak_ringan`, `rusak_berat`, `dalam_perbaikan`).
5. **Ekspor & Cetak:**
   - **Ekspor CSV:** Mengunduh hasil tabel laporan yang sedang difilter (menggunakan encoding UTF-8 yang ramah Excel/LibreOffice dan sanitasi CSV injection).
   - **Cetak Laporan / Print View:** Tata letak cetak bersih (tanpa sidebar/tombol navigasi) untuk dicetak atau disimpan sebagai PDF melalui browser.

---

## 5. Pemetaan Kebutuhan ke 10 Tabel Inti

Sistem wajib mengakomodasi seluruh kebutuhan fungsional di atas menggunakan **10 tabel inti** berikut (rincian tipe kolom fisik, indeks, dan DDL PostgreSQL + MySQL akan dirinci dalam `DATABASE_SCHEME.md`):

| No | Nama Tabel | Peran dalam Sistem | Modul Terkait | Atribut Bisnis Utama (Konseptual) | Relasi Kunci |
|---|---|---|---|---|---|
| 1 | `roles` | Menyimpan daftar peran akses sistem (`Admin`, `Staff Gudang`, `Pimpinan`) | M1 Autentikasi & RBAC | `id`, `nama_role` / `kode_role`, `deskripsi` | Direferensikan oleh `users` (`1:N`) |
| 2 | `users` | Menyimpan akun pengguna internal, kredensial ter-hash, dan status aktif | M1, M2, M7, M8, M9 | `id`, `role_id`, `nama_lengkap`, `username`, `email`, `password_hash`, `is_active`, timestamps | `users.role_id -> roles.id`; direferensikan oleh `barang_masuk` & `barang_keluar` |
| 3 | `kategori_barang` | Mengelompokkan barang dan aset berdasarkan kategori | M3, M6, M9 | `id`, `kode_kategori`, `nama_kategori`, `deskripsi`, `is_active`, timestamps | Direferensikan oleh `barang` (`1:N`) |
| 4 | `lokasi` | Mencatat gudang, ruangan, atau rak penyimpanan fisik | M4, M6, M9 | `id`, `kode_lokasi`, `nama_lokasi`, `keterangan`, `is_active`, timestamps | Direferensikan oleh `barang` (`1:N`) |
| 5 | `pemasok` | Menyimpan data vendor/pemasok barang masuk | M5, M7, M9 | `id`, `kode_pemasok`, `nama_pemasok`, `kontak_pic`, `telepon`, `email`, `alamat`, `is_active`, timestamps | Direferensikan oleh `barang_masuk` (`1:N`) |
| 6 | `barang` | Menyimpan master barang/aset, stok terkini, stok minimum, dan kondisi aset | M2, M6, M7, M8, M9 | `id`, `kategori_id`, `lokasi_id`, `kode_barang` (SKU), `nama_barang`, `jenis_barang` (`habis_pakai`/`aset`), `satuan`, `stok`, `stok_minimum`, `kondisi`, `harga_satuan`, `keterangan`, `is_active`, timestamps | `barang.kategori_id -> kategori_barang.id`; `barang.lokasi_id -> lokasi.id`; direferensikan oleh `detail_barang_masuk` & `detail_barang_keluar` |
| 7 | `barang_masuk` | Menyimpan header dokumen transaksi penerimaan barang | M2, M7, M9 | `id`, `kode_transaksi`, `tanggal_masuk`, `pemasok_id`, `user_id`, `no_referensi`, `status`, `catatan`, info pembatalan opsional (`dibatalkan_oleh`, `dibatalkan_pada`, `alasan_batal`), timestamps | `barang_masuk.pemasok_id -> pemasok.id`; `barang_masuk.user_id -> users.id`; memiliki banyak `detail_barang_masuk` (`1:N`) |
| 8 | `detail_barang_masuk` | Menyimpan baris item barang pada transaksi barang masuk | M7, M9 | `id`, `barang_masuk_id`, `barang_id`, `jumlah`, `harga_satuan`, `keterangan` | `detail_barang_masuk.barang_masuk_id -> barang_masuk.id`; `detail_barang_masuk.barang_id -> barang.id` |
| 9 | `barang_keluar` | Menyimpan header dokumen transaksi pengeluaran/distribusi barang | M2, M8, M9 | `id`, `kode_transaksi`, `tanggal_keluar`, `user_id`, `penerima`, `status`, `catatan`, info pembatalan opsional (`dibatalkan_oleh`, `dibatalkan_pada`, `alasan_batal`), timestamps | `barang_keluar.user_id -> users.id`; memiliki banyak `detail_barang_keluar` (`1:N`) |
| 10 | `detail_barang_keluar` | Menyimpan baris item barang pada transaksi barang keluar | M8, M9 | `id`, `barang_keluar_id`, `barang_id`, `jumlah`, `keterangan` | `detail_barang_keluar.barang_keluar_id -> barang_keluar.id`; `detail_barang_keluar.barang_id -> barang.id` |

> **Catatan Konsistensi Lintas Dokumen:** Seluruh 10 nama tabel (`users`, `roles`, `kategori_barang`, `barang`, `lokasi`, `pemasok`, `barang_masuk`, `detail_barang_masuk`, `barang_keluar`, `detail_barang_keluar`) wajib dipertahankan persis sama pada `DATABASE_SCHEME.md` dan model di `ARCHITECTURE.md`. Tidak ada tabel inti tambahan di luar 10 tabel ini kecuali tabel pendukung teknis migrasi/sesi bila diperlukan arsitektur (dan tidak mengganggu cakupan 10 tabel inti).

---

## 6. Aturan Bisnis Kunci

### 6.1 Integritas Stok Atomik & Pencegahan Race Condition
1. Setiap pencatatan `barang_masuk` maupun `barang_keluar` **wajib dibungkus dalam satu database transaction (`BEGIN` ... `COMMIT` / `ROLLBACK`)**.
2. Pada **Barang Keluar**, sebelum mengurangi stok, sistem wajib mengunci baris barang terkait di level database (`SELECT stok FROM barang WHERE id = :id FOR UPDATE`, didukung oleh PostgreSQL maupun MySQL InnoDB) atau menerapkan pembaruan bersyarat atomik (`UPDATE barang SET stok = stok - :qty WHERE id = :id AND stok >= :qty`).
3. Jika ada **satu saja** item dalam transaksi multi-item yang gagal validasi (`stok < jumlah`, barang tidak aktif, atau jumlah `<= 0`), seluruh transaksi di-`ROLLBACK` sehingga tidak ada header, detail, ataupun perubahan stok parsial yang tersimpan.
4. Saldo `barang.stok` tidak pernah boleh bernilai negatif (`stok >= 0` di level logika aplikasi dan constraint database).

### 6.2 Kebijakan Pembatalan & Koreksi Transaksi (Audit-Safe)
1. **Transaksi Bersifat Tidak Dapat Diedit Diam-Diam (*Immutable Lines*):** Setelah transaksi `barang_masuk` atau `barang_keluar` berstatus `selesai`, nominal jumlah atau daftar item pada transaksi tersebut **tidak boleh diedit langsung atau dihapus permanen** (*hard delete*), agar jejak audit stok selalu dapat ditelusuri.
2. **Mekanisme Pembatalan (*Void*) oleh Admin:**
   - Apabila terjadi kesalahan input, hanya **Admin** yang dapat melakukan **Pembatalan (`dibatalkan`)** dengan wajib mengisi **alasan pembatalan**.
   - **Pembatalan Barang Masuk:** Hanya diizinkan jika untuk seluruh item di dalam dokumen tersebut, saldo stok saat ini masih mencukupi untuk ditarik kembali (`barang.stok >= detail_barang_masuk.jumlah`). Jika sebagian barang sudah telanjur dikeluarkan lewat `barang_keluar`, pembatalan **ditolak** (pencegahan stok minus) dan Admin harus mencatat penyesuaian manual atau membatalkan transaksi keluar terkait lebih dahulu. Jika valid, stok dikurangi kembali secara atomik dan status transaksi berubah menjadi `dibatalkan`.
   - **Pembatalan Barang Keluar:** Mengembalikan stok seluruh item (`barang.stok = barang.stok + detail_barang_keluar.jumlah`) secara atomik dalam satu transaksi database dan mengubah status header menjadi `dibatalkan`.
   - Transaksi yang sudah berstatus `dibatalkan` tidak dapat dibatalkan ulang (mencegah pembalikan stok ganda).

### 6.3 Pencatatan Barang Habis Pakai vs Aset Tetap
1. Keduanya disimpan secara terpadu di tabel `barang` dan dibedakan oleh atribut `jenis_barang` (`habis_pakai` vs `aset`).
2. **Barang Habis Pakai (`habis_pakai`):** Fokus pada pemantauan kuantitas stok, batas `stok_minimum`, dan kelancaran sirkulasi masuk/keluar operasional.
3. **Aset (`aset`):** Selain jumlah unit stok dan lokasi penyimpanan (`lokasi`), sistem mencatat `kondisi` (`baik`, `rusak_ringan`, `rusak_berat`, `dalam_perbaikan`). Saat aset dikeluarkan untuk peminjaman/penempatan unit internal melalui `barang_keluar` atau dipindahkan antar ruangan melalui pembaruan lokasi/kondisi, jejak pencatatan tetap terdokumentasi di riwayat mutasi maupun atribut aset.

### 6.4 Integritas Referensial Master Data
- Entitas pada `roles`, `users`, `kategori_barang`, `lokasi`, `pemasok`, dan `barang` yang sudah pernah direferensikan oleh entitas anak atau transaksi historis **tidak boleh dihapus permanen**. Penonaktifan dilakukan menggunakan penanda `is_active = false` sehingga tidak lagi muncul pada dropdown input transaksi baru, namun tetap tampil utuh pada laporan dan riwayat transaksi lama.

### 6.5 Pencarian, Filter, Pengurutan, dan Paginasi
- Semua tabel daftar (Barang/Aset, Pemasok, Kategori, Lokasi, Barang Masuk, Barang Keluar, Riwayat Mutasi, Pengguna) mendukung:
  - Pencarian kata kunci (*case-insensitive*, di PostgreSQL dan MySQL secara konsisten melalui helper query yang tepat).
  - Filter atribut relevan (status stok, kategori, lokasi, rentang tanggal, status transaksi, peran).
  - Paginasi server-side (mis. 10, 25, 50 baris per halaman) agar performa tetap stabil saat data bertambah besar.

---

## 7. Kebutuhan Non-Fungsional

### 7.1 Keamanan
- **Kata Sandi:** Wajib di-hash menggunakan `password_hash()` (Bcrypt atau Argon2id) dan diverifikasi dengan `password_verify()`.
- **Proteksi CSRF:** Setiap request mutasi (`POST`, `PUT`/`PATCH`, `DELETE`) wajib membawa token CSRF sesi yang valid.
- **Anti SQL Injection:** 100% kueri database menggunakan **PDO Prepared Statements** dengan *parameter binding* (tanpa interpolasi string langsung pada nilai input).
- **Anti XSS:** Seluruh output HTML yang berasal dari input pengguna atau database wajib di-escape (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
- **Keamanan Sesi:** Cookie sesi menggunakan flag `HttpOnly`, `SameSite=Lax` (atau `Strict`), dan `Secure` (saat HTTPS aktif); regenerasi session ID saat login berhasil.
- **Keamanan Ekspor CSV:** Nilai sel yang diawali karakter berbahaya (`=`, `+`, `-`, `@`) harus disanitasi agar tidak memicu *CSV Formula Injection* saat dibuka di aplikasi spreadsheet.

### 7.2 Portabilitas Database (PostgreSQL Utama & MySQL)
- Konfigurasi driver dipilih secara dinamis melalui variabel lingkungan (`.env` via `vlucas/phpdotenv`, menggunakan `DB_DRIVER=pgsql` atau `mysql`, dengan dukungan fallback `DB_CONNECTION`).
- Kueri SQL di repository/model harus kompatibel lintas PostgreSQL dan MySQL atau diabstraksikan melalui adapter PDO khusus driver pada hal-hal yang berbeda sintaks:
  - Pengambilan ID hasil `INSERT` (`lastInsertId` vs `RETURNING id`).
  - Pencarian *case-insensitive* (`ILIKE` di PgSQL vs `LIKE` case-insensitive di MySQL / fungsi `LOWER()` terstandar).
  - Tipe boolean (`TRUE`/`FALSE` vs `1`/`0`), penamaan identifier tanpa backtick MySQL-only atau double-quote yang tidak konsisten.
  - Penguncian baris (`SELECT ... FOR UPDATE`) di dalam transaksi PDO.

### 7.3 Performa
- Waktu muat halaman daftar standar dengan paginasi (hingga 10.000 baris barang/mutasi) di jaringan lokal/internal ditargetkan **< 500 ms**.
- Kolom yang sering difilter/di-join (`kode_barang`, `kode_transaksi`, `tanggal_masuk`, `tanggal_keluar`, `kategori_id`, `lokasi_id`, `pemasok_id`, `barang_id`) wajib terindeks di database.
- Tidak ada masalah kueri N+1 pada daftar transaksi maupun halaman laporan.

### 7.4 Antarmuka Pengguna & Responsivitas
- Mengadopsi sistem visual dari `DESIGN.md` (sidebar gelap `#333237` / `#28272C`, kanvas terang `#F5F5F5`, kartu putih `#FFFFFF`, aksen lime `#F1FF74` untuk fokus aktif pada permukaan gelap/grafik, pill geometry, dan warna semantik berpasangan dengan label teks).
- Tata letak responsif:
  - **Desktop (`>= 1024px`):** Sidebar permanen di kiri, grid KPI 4 kolom, tabel lebar penuh dengan aksi cepat.
  - **Tablet & Mobile (`< 1024px`):** Sidebar dapat diciutkan (*collapsible drawer*), kartu KPI menyesuaikan menjadi 2 kolom atau 1 kolom, tabel dapat digulir secara horizontal tanpa merusak tata letak halaman, dan form multi-item tetap nyaman diisi pada layar tablet gudang.

### 7.5 Aksesibilitas
- Kontras warna teks memenuhi standar minimal **WCAG 2.1 AA** (teks sekunder/muted tidak terlalu pucat pada latar putih — gunakan `#6B6B72` atau lebih gelap untuk teks baca ukuran kecil sesuai catatan aksesibilitas di `DESIGN.md`; aksen lime tidak digunakan sebagai teks di atas putih).
- Setiap indikator status warna (Stok Aman/Menipis/Habis, Kondisi Aset, Status Transaksi) selalu disertai **label teks atau ikon**, bukan warna semata.
- Navigasi keyboard penuh (`Tab`, `Enter`, `Esc`) dengan indikator fokus (`focus-visible`) yang jelas pada seluruh tombol, tautan, dan input.

---

## 8. Alur Pengguna Utama (User Flow)

### 8.1 Alur Autentikasi & Pengarahan Peran
```mermaid
flowchart LR
    A[Buka Aplikasi] --> B{Sudah Login?}
    B -- Tidak --> C[Halaman Login]
    C --> D[Submit Username/Email + Password]
    D --> E{Valid & Akun Aktif?}
    E -- Tidak --> F[Tampilkan Error Autentikasi]
    F --> C
    E -- Ya --> G[Regenerasi Sesi & Muat Role]
    B -- Ya --> G
    G --> H[Dashboard Ringkasan Inventaris]
    H --> I{Cek Role di Menu & Rute}
    I -- Admin --> J[Akses Penuh: Master, Users, Transaksi, Void, Laporan]
    I -- Staff Gudang --> K[Operasional: Stok, Masuk, Keluar, Riwayat]
    I -- Pimpinan --> L[Read-Only: Dashboard, Stok/Aset, Riwayat, Laporan & Ekspor]
```

### 8.2 Alur Transaksi Barang Masuk (Multi-Item)
```mermaid
flowchart TD
    A[Admin / Staff Gudang buka Menu Barang Masuk] --> B[Klik Catat Barang Masuk]
    B --> C[Isi Header: Tanggal, Pemasok, No Referensi, Catatan]
    C --> D[Tambah 1..N Baris Item: Pilih Barang & Jumlah >= 1]
    D --> E[Submit Form + Token CSRF]
    E --> F{Validasi Server & Duplikasi Item OK?}
    F -- Tidak --> G[Tampilkan Pesan Validasi tanpa Simpan]
    G --> D
    F -- Ya --> H[BEGIN DB Transaction]
    H --> I[Insert barang_masuk + detail_barang_masuk]
    I --> J[Update barang.stok += jumlah untuk tiap item]
    J --> K{Semua Query Berhasil?}
    K -- Tidak --> L[ROLLBACK & Tampilkan Error]
    K -- Ya --> M[COMMIT & Redirect ke Detail Transaksi]
```

### 8.3 Alur Transaksi Barang Keluar (Multi-Item dengan Validasi Stok)
```mermaid
flowchart TD
    A[Admin / Staff Gudang buka Menu Barang Keluar] --> B[Klik Catat Barang Keluar]
    B --> C[Isi Header: Tanggal, Penerima/Unit, Keperluan]
    C --> D[Tambah 1..N Baris Item: Pilih Barang & Jumlah <= Stok]
    D --> E[Submit Form + Token CSRF]
    E --> F[BEGIN DB Transaction]
    F --> G[Kunci Baris barang terkait FOR UPDATE]
    G --> H{Semua Item Aktif & stok >= jumlah?}
    H -- Tidak --> I[ROLLBACK & Tampilkan Item Mana yang Stoknya Kurang]
    I --> D
    H -- Ya --> J[Insert barang_keluar + detail_barang_keluar]
    J --> K[Update barang.stok -= jumlah untuk tiap item]
    K --> L[COMMIT & Redirect ke Detail Transaksi]
```

---

## 9. Kriteria Penerimaan (Acceptance Criteria)

### Modul M1 — Autentikasi & Manajemen Pengguna/Peran
- **AC-M1-01:** Pengguna dengan kredensial valid dan `is_active = true` berhasil masuk dan diarahkan ke Dashboard; password di database tersimpan dalam bentuk hash (`password_hash`), tidak pernah plaintext.
- **AC-M1-02:** Pengguna dengan password salah atau akun `is_active = false` ditolak login dengan pesan error generik/aman tanpa membuat sesi terautentikasi.
- **AC-M1-03:** Pengguna `Staff Gudang` atau `Pimpinan` yang mengakses URL manajemen user (`/users/*`) secara langsung ditolak dengan status HTTP `403`.
- **AC-M1-04:** Admin dapat membuat user baru, menetapkan salah satu dari 3 peran (`Admin`, `Staff Gudang`, `Pimpinan`), mengedit peran, dan menonaktifkan user lain, namun sistem menolak jika Admin mencoba menonaktifkan dirinya sendiri.

### Modul M2 — Dashboard Ringkasan Inventaris
- **AC-M2-01:** Seluruh 4 metrik KPI (Total Jenis Barang, Total Unit Stok, Jumlah Barang Stok Kritis/Habis, Ringkasan Mutasi Periode) menghitung data aktual dari tabel `barang`, `barang_masuk`, dan `barang_keluar` (tidak menghitung transaksi berstatus `dibatalkan`).
- **AC-M2-02:** Daftar peringatan stok menipis menampilkan seluruh barang aktif yang memenuhi `stok <= stok_minimum`.
- **AC-M2-03:** Pengguna `Pimpinan` dapat melihat seluruh grafik dan KPI Dashboard, namun tidak melihat dan tidak dapat memicu aksi tulis (tambah barang / catat transaksi).

### Modul M3 — Master Kategori Barang
- **AC-M3-01:** Admin dapat membuat, mengubah, mencari, dan menonaktifkan kategori barang dengan validasi kode & nama kategori unik.
- **AC-M3-02:** Penghapusan permanen kategori yang masih memiliki relasi pada `barang` ditolak oleh sistem dengan pesan informatif; penonaktifan (`is_active = false`) berhasil tanpa merusak data barang yang sudah ada.
- **AC-M3-03:** `Staff Gudang` dan `Pimpinan` hanya dapat melihat daftar kategori (HTTP `403` untuk POST/PUT/DELETE).

### Modul M4 — Master Lokasi Penyimpanan
- **AC-M4-01:** Admin dapat membuat, mengubah, mencari, dan menonaktifkan lokasi penyimpanan dengan kode lokasi unik.
- **AC-M4-02:** Lokasi yang masih digunakan oleh baris pada tabel `barang` tidak dapat dihapus permanen.
- **AC-M4-03:** `Staff Gudang` dan `Pimpinan` hanya memiliki akses baca pada modul lokasi.

### Modul M5 — Master Pemasok
- **AC-M5-01:** Admin dapat membuat, mengubah, mencari, dan menonaktifkan data pemasok dengan validasi nama pemasok wajib dan format email valid (jika diisi).
- **AC-M5-02:** Pemasok yang sudah dipakai pada transaksi `barang_masuk` tidak dapat dihapus permanen, namun dapat dinonaktifkan sehingga tidak tampil pada form barang masuk baru.
- **AC-M5-03:** `Staff Gudang` dapat melihat daftar pemasok dan memilih pemasok aktif pada transaksi barang masuk, namun tidak dapat mengubah/menghapus master pemasok.

### Modul M6 — Master Barang/Aset & Pemantauan Stok
- **AC-M6-01:** Admin dapat mendaftarkan barang/aset baru dengan kode SKU unik, kategori, lokasi, jenis (`habis_pakai`/`aset`), satuan, stok awal (`>= 0`), stok minimum (`>= 0`), dan kondisi aset.
- **AC-M6-02:** Sistem secara otomatis melabeli status stok: `Habis` bila `stok == 0`, `Menipis` bila `0 < stok <= stok_minimum`, dan `Tersedia` bila `stok > stok_minimum`.
- **AC-M6-03:** Daftar barang mendukung pencarian berdasarkan SKU/nama dan filter berdasarkan kategori, lokasi, jenis, kondisi aset, serta status stok dengan paginasi server-side.
- **AC-M6-04:** `Staff Gudang` dapat memperbarui lokasi penempatan dan kondisi aset operasional tanpa bisa mengubah saldo `stok` secara langsung; `Pimpinan` hanya dapat melihat daftar, detail, dan kartu mutasi barang.

### Modul M7 — Transaksi Barang Masuk
- **AC-M7-01:** Admin dan Staff Gudang dapat membuat satu transaksi `barang_masuk` yang berisi header dan minimal 1 hingga banyak baris `detail_barang_masuk` dalam satu kali simpan.
- **AC-M7-02:** Jika transaksi berisi 3 item dengan jumlah masing-masing `10`, `5`, dan `2`, setelah simpan berhasil seluruh 3 item di tabel `barang` bertambah tepat `+10`, `+5`, dan `+2` dalam satu transaksi database atomik.
- **AC-M7-03:** Input jumlah `<= 0`, item ganda pada header yang sama, atau pemasok/barang tidak aktif ditolak validasi tanpa menyimpan data parsial.
- **AC-M7-04:** Admin dapat membatalkan (*void*) transaksi masuk hanya jika stok saat ini cukup untuk dikurangi kembali; jika gagal, transaksi tetap `selesai` dan stok tidak berubah.

### Modul M8 — Transaksi Barang Keluar
- **AC-M8-01:** Admin dan Staff Gudang dapat membuat satu transaksi `barang_keluar` dengan header (tanggal, penerima/unit, catatan) dan minimal 1 hingga banyak baris `detail_barang_keluar`.
- **AC-M8-02:** Jika dalam satu transaksi multi-item terdapat 1 item dengan `jumlah > barang.stok`, seluruh transaksi ditolak (`ROLLBACK`), tidak ada baris di `barang_keluar`/`detail_barang_keluar` yang tersimpan, dan stok item lain pada transaksi tersebut tidak berkurang.
- **AC-M8-03:** Dua permintaan pengeluaran bersamaan (*concurrent requests*) untuk barang yang sama tidak pernah menyebabkan `barang.stok` menjadi `< 0`.
- **AC-M8-04:** Pembatalan transaksi keluar oleh Admin mengembalikan seluruh jumlah keluar ke `barang.stok` secara atomik dan menandai transaksi sebagai `dibatalkan`.

### Modul M9 — Laporan & Riwayat Mutasi
- **AC-M9-01:** Halaman Riwayat Mutasi menampilkan seluruh mutasi masuk dan keluar secara kronologis dan akurat sesuai filter tanggal, barang, kategori, lokasi, dan jenis mutasi.
- **AC-M9-02:** Admin dan Pimpinan dapat melihat serta mengekspor laporan (CSV dengan sanitasi formula injection dan tampilan cetak bersih) untuk Laporan Posisi Stok/Kritis, Laporan Barang Masuk, Laporan Barang Keluar, dan Laporan Kondisi Aset.
- **AC-M9-03:** Data yang diekspor ke CSV mencerminkan hasil filter aktif secara akurat dengan encoding UTF-8.

### Kriteria Lintas-Fitur (Keamanan & Portabilitas Multi-DB)
- **AC-SYS-01:** Seluruh alur CRUD dan transaksi di atas (M1–M9) berjalan penuh dengan hasil fungsional identik ketika `DB_DRIVER` (atau `DB_CONNECTION`) diarahkan ke **PostgreSQL** maupun ke **MySQL**.
- **AC-SYS-02:** Semua form mutasi menolak permintaan tanpa token CSRF yang valid (HTTP `403`/`419`), dan seluruh output aman dari injeksi XSS serta SQL injection.

---

## 10. Referensi Silang Dokumen Perancangan

Dokumen `PRD.md` ini menjadi acuan utama bagi dokumen perancangan berikutnya dalam rangkaian misi `#1`:

1. **`DATABASE_SCHEME.md`:** Merancang ERD Mermaid serta DDL siap eksekusi untuk **PostgreSQL (utama)** dan **MySQL** bagi ke-10 tabel inti (`users`, `roles`, `kategori_barang`, `barang`, `lokasi`, `pemasok`, `barang_masuk`, `detail_barang_masuk`, `barang_keluar`, `detail_barang_keluar`), lengkap dengan constraint `stok >= 0`, foreign key `RESTRICT` untuk integritas audit, dan indeks performa.
2. **`ARCHITECTURE.md`:** Merancang struktur PHP 8+ Native MVC di `src/` (`Venom\AldoInventoryManagement\`), mekanisme koneksi PDO dinamis PgSQL/MySQL, middleware autentikasi & RBAC untuk 3 peran, layanan transaksi atomik (`BarangMasukService` & `BarangKeluarService` melalui `TransactionManager`), proteksi CSRF/XSS, dan penanganan ekspor CSV.
3. **`DESIGN.md`:** Memperbarui panduan UI/UX dari referensi awal *Vault* menjadi panduan spesifik **Sistem Manajemen Inventaris Barang** berbasis prinsip visual `docs/ui-principal.png`, menyesuaikan komponen dengan modul M1–M9 dan aksesibilitas WCAG AA.
4. **`AGENTS.md`:** Menyusun konvensi kode, aturan kerja lintas driver PDO, standar pengujian, dan panduan agen pengembang selama implementasi.
