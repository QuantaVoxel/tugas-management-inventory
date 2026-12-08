-- 3. Tabel kategori_barang (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE kategori_barang (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kode_kategori VARCHAR(30) NOT NULL,
    nama_kategori VARCHAR(100) NOT NULL,
    deskripsi TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_kategori_barang PRIMARY KEY (id),
    CONSTRAINT uq_kategori_barang_kode UNIQUE (kode_kategori),
    CONSTRAINT uq_kategori_barang_nama UNIQUE (nama_kategori),
    INDEX idx_kategori_barang_active (is_active, nama_kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
