-- 9. Tabel barang_keluar (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE barang_keluar (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kode_transaksi VARCHAR(50) NOT NULL,
    tanggal_keluar DATE NOT NULL,
    user_id BIGINT NOT NULL,
    penerima VARCHAR(150) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'selesai',
    catatan TEXT NULL,
    dibatalkan_oleh BIGINT NULL,
    dibatalkan_pada DATETIME NULL,
    alasan_batal TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_barang_keluar PRIMARY KEY (id),
    CONSTRAINT uq_barang_keluar_kode UNIQUE (kode_transaksi),
    CONSTRAINT fk_barang_keluar_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_barang_keluar_dibatalkan_oleh FOREIGN KEY (dibatalkan_oleh)
        REFERENCES users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_barang_keluar_status CHECK (status IN ('selesai', 'dibatalkan')),
    CONSTRAINT ck_barang_keluar_batal_audit CHECK (
        status = 'selesai'
        OR (dibatalkan_oleh IS NOT NULL AND dibatalkan_pada IS NOT NULL AND alasan_batal IS NOT NULL)
    ),
    INDEX idx_barang_keluar_tanggal_status (tanggal_keluar, status),
    INDEX idx_barang_keluar_penerima (penerima),
    INDEX idx_barang_keluar_user (user_id),
    INDEX idx_barang_keluar_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
