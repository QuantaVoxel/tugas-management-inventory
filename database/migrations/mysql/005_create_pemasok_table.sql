-- 5. Tabel pemasok (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE pemasok (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kode_pemasok VARCHAR(30) NOT NULL,
    nama_pemasok VARCHAR(150) NOT NULL,
    kontak_pic VARCHAR(100) NULL,
    telepon VARCHAR(30) NULL,
    email VARCHAR(150) NULL,
    alamat TEXT NULL,
    catatan TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_pemasok PRIMARY KEY (id),
    CONSTRAINT uq_pemasok_kode UNIQUE (kode_pemasok),
    INDEX idx_pemasok_active_nama (is_active, nama_pemasok)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
