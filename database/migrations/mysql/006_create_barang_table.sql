-- 6. Tabel barang (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE barang (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kategori_id BIGINT NOT NULL,
    lokasi_id BIGINT NOT NULL,
    kode_barang VARCHAR(50) NOT NULL,
    nama_barang VARCHAR(180) NOT NULL,
    jenis_barang VARCHAR(20) NOT NULL DEFAULT 'habis_pakai',
    satuan VARCHAR(30) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    stok_minimum INT NOT NULL DEFAULT 0,
    kondisi VARCHAR(30) NOT NULL DEFAULT 'baik',
    harga_satuan DECIMAL(15, 2) NULL,
    keterangan TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_barang PRIMARY KEY (id),
    CONSTRAINT fk_barang_kategori FOREIGN KEY (kategori_id)
        REFERENCES kategori_barang (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_barang_lokasi FOREIGN KEY (lokasi_id)
        REFERENCES lokasi (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_barang_kode UNIQUE (kode_barang),
    CONSTRAINT ck_barang_jenis CHECK (jenis_barang IN ('habis_pakai', 'aset')),
    CONSTRAINT ck_barang_stok_nonneg CHECK (stok >= 0),
    CONSTRAINT ck_barang_stok_min_nonneg CHECK (stok_minimum >= 0),
    CONSTRAINT ck_barang_kondisi CHECK (kondisi IN ('baik', 'rusak_ringan', 'rusak_berat', 'dalam_perbaikan')),
    CONSTRAINT ck_barang_harga_nonneg CHECK (harga_satuan IS NULL OR harga_satuan >= 0),
    INDEX idx_barang_kategori (kategori_id),
    INDEX idx_barang_lokasi (lokasi_id),
    INDEX idx_barang_active_stok (is_active, stok, stok_minimum),
    INDEX idx_barang_jenis_kondisi (jenis_barang, kondisi),
    INDEX idx_barang_nama (nama_barang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
