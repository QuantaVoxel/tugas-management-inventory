-- 4. Tabel lokasi (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE lokasi (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kode_lokasi VARCHAR(30) NOT NULL,
    nama_lokasi VARCHAR(120) NOT NULL,
    keterangan TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_lokasi PRIMARY KEY (id),
    CONSTRAINT uq_lokasi_kode UNIQUE (kode_lokasi),
    INDEX idx_lokasi_active_nama (is_active, nama_lokasi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
