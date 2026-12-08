-- 10. Tabel detail_barang_keluar (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE detail_barang_keluar (
    id BIGINT NOT NULL AUTO_INCREMENT,
    barang_keluar_id BIGINT NOT NULL,
    barang_id BIGINT NOT NULL,
    jumlah INT NOT NULL,
    keterangan TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_detail_barang_keluar PRIMARY KEY (id),
    CONSTRAINT fk_detail_keluar_header FOREIGN KEY (barang_keluar_id)
        REFERENCES barang_keluar (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_detail_keluar_barang FOREIGN KEY (barang_id)
        REFERENCES barang (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_detail_keluar_header_barang UNIQUE (barang_keluar_id, barang_id),
    CONSTRAINT ck_detail_keluar_jumlah_pos CHECK (jumlah >= 1),
    INDEX idx_detail_keluar_barang (barang_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
