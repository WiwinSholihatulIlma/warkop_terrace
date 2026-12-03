CREATE DATABASE IF NOT EXISTS warkop_terrace_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE warkop_terrace_db;

-- Tabel akun Admin dan Kasir
CREATE TABLE IF NOT EXISTS pengguna (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    nama_pengguna VARCHAR(50) NOT NULL UNIQUE,
    kata_sandi VARCHAR(255) NOT NULL,
    peran ENUM('admin', 'kasir', 'pemilik')
        NOT NULL DEFAULT 'kasir',
    status ENUM('aktif', 'nonaktif')
        NOT NULL DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabel kategori
CREATE TABLE IF NOT EXISTS kategori (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(100) NOT NULL UNIQUE,
    deskripsi TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tabel produk
CREATE TABLE IF NOT EXISTS produk (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kategori_id INT UNSIGNED NULL,
    nama_produk VARCHAR(150) NOT NULL,
    deskripsi TEXT NULL,
    harga DECIMAL(12,2) NOT NULL DEFAULT 0,
    gambar VARCHAR(255) NULL,
    tersedia TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (kategori_id)
        REFERENCES kategori(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Tabel transaksi
CREATE TABLE IF NOT EXISTS transaksi (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_transaksi VARCHAR(40) NOT NULL UNIQUE,
    pengguna_id INT UNSIGNED NULL,
    tipe_pesanan ENUM('Dine in', 'Take away', 'Delivery')
        NOT NULL DEFAULT 'Dine in',
    metode_pembayaran ENUM('Cash', 'QRIS', 'Transfer')
        NOT NULL DEFAULT 'Cash',
    status_pembayaran ENUM(
        'Belum Dibayar', 'Lunas', 'Dibatalkan'
    ) NOT NULL DEFAULT 'Lunas',
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    uang_diterima DECIMAL(12,2) NOT NULL DEFAULT 0,
    kembalian DECIMAL(12,2) NOT NULL DEFAULT 0,
    catatan TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id)
        REFERENCES pengguna(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Tabel detail transaksi
CREATE TABLE IF NOT EXISTS detail_transaksi (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaksi_id BIGINT UNSIGNED NOT NULL,
    produk_id INT UNSIGNED NULL,
    nama_produk VARCHAR(150) NOT NULL,
    harga DECIMAL(12,2) NOT NULL DEFAULT 0,
    jumlah INT UNSIGNED NOT NULL DEFAULT 1,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (transaksi_id)
        REFERENCES transaksi(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    FOREIGN KEY (produk_id)
        REFERENCES produk(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- TABEL LAPORAN HARIAN
CREATE TABLE IF NOT EXISTS laporan_harian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tanggal DATE NOT NULL UNIQUE,
    jumlah_transaksi INT NOT NULL DEFAULT 0,
    total_subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    total_pendapatan DECIMAL(15,2) NOT NULL DEFAULT 0
);

-- TABEL LAPORAN BULANAN
CREATE TABLE IF NOT EXISTS laporan_bulanan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tahun INT NOT NULL,
    bulan INT NOT NULL,
    jumlah_transaksi INT NOT NULL DEFAULT 0,
    total_subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    total_pendapatan DECIMAL(15,2) NOT NULL DEFAULT 0,
    UNIQUE KEY unik_bulan (tahun, bulan)
);

-- TABEL LAPORAN TAHUNAN
CREATE TABLE IF NOT EXISTS laporan_tahunan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tahun INT NOT NULL UNIQUE,
    jumlah_transaksi INT NOT NULL DEFAULT 0,
    total_subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    total_pendapatan DECIMAL(15,2) NOT NULL DEFAULT 0
);

-- Data kategori awal
INSERT INTO kategori (nama_kategori)
VALUES
    ('Snack / Food'),
    ('Based Coffee'),
    ('Flavour Milk'),
    ('Others'),
    ('Tea Series'),
    ('Combo Menu');

INSERT INTO laporan_harian
(tanggal, jumlah_transaksi, total_subtotal, total_pendapatan)
SELECT
    DATE(created_at),
    COUNT(*),
    COALESCE(SUM(subtotal), 0),
    COALESCE(SUM(total), 0)
FROM transaksi
WHERE status_pembayaran = 'Lunas'
GROUP BY DATE(created_at)
ON DUPLICATE KEY UPDATE
    jumlah_transaksi = VALUES(jumlah_transaksi),
    total_subtotal = VALUES(total_subtotal),
    total_pendapatan = VALUES(total_pendapatan);