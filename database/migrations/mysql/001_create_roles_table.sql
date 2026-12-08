-- 1. Tabel roles (MySQL 8+ InnoDB, utf8mb4)
CREATE TABLE roles (
    id BIGINT NOT NULL AUTO_INCREMENT,
    kode_role VARCHAR(50) NOT NULL,
    nama_role VARCHAR(100) NOT NULL,
    deskripsi TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_roles PRIMARY KEY (id),
    CONSTRAINT uq_roles_kode_role UNIQUE (kode_role),
    CONSTRAINT uq_roles_nama_role UNIQUE (nama_role),
    CONSTRAINT ck_roles_kode_role CHECK (kode_role IN ('admin', 'staff_gudang', 'pimpinan'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
