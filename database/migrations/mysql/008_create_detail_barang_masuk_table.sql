-- 8. Tabel detail_barang_masuk (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE detail_barang_masuk (
    id BIGINT NOT NULL AUTO_INCREMENT,
    barang_masuk_id BIGINT NOT NULL,
    barang_id BIGINT NOT NULL,
    jumlah INT NOT NULL,
    harga_satuan DECIMAL(15, 2) NULL,
    keterangan TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_detail_barang_masuk PRIMARY KEY (id),
    CONSTRAINT fk_detail_masuk_header FOREIGN KEY (barang_masuk_id)
        REFERENCES barang_masuk (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_detail_masuk_barang FOREIGN KEY (barang_id)
        REFERENCES barang (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_detail_masuk_header_barang UNIQUE (barang_masuk_id, barang_id),
    CONSTRAINT ck_detail_masuk_jumlah_pos CHECK (jumlah >= 1),
    CONSTRAINT ck_detail_masuk_harga_nonneg CHECK (harga_satuan IS NULL OR harga_satuan >= 0),
    INDEX idx_detail_masuk_barang (barang_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
