-- 7. Tabel barang_masuk (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE barang_masuk (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kode_transaksi VARCHAR(50) NOT NULL,
    tanggal_masuk DATE NOT NULL,
    pemasok_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    no_referensi VARCHAR(100) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'selesai',
    catatan TEXT NULL,
    dibatalkan_oleh BIGINT NULL,
    dibatalkan_pada DATETIME NULL,
    alasan_batal TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_barang_masuk PRIMARY KEY (id),
    CONSTRAINT uq_barang_masuk_kode UNIQUE (kode_transaksi),
    CONSTRAINT fk_barang_masuk_pemasok FOREIGN KEY (pemasok_id)
        REFERENCES pemasok (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_barang_masuk_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_barang_masuk_dibatalkan_oleh FOREIGN KEY (dibatalkan_oleh)
        REFERENCES users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_barang_masuk_status CHECK (status IN ('selesai', 'dibatalkan')),
    CONSTRAINT ck_barang_masuk_batal_audit CHECK (
        status = 'selesai'
        OR (dibatalkan_oleh IS NOT NULL AND dibatalkan_pada IS NOT NULL AND alasan_batal IS NOT NULL)
    ),
    INDEX idx_barang_masuk_tanggal_status (tanggal_masuk, status),
    INDEX idx_barang_masuk_pemasok (pemasok_id),
    INDEX idx_barang_masuk_user (user_id),
    INDEX idx_barang_masuk_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
