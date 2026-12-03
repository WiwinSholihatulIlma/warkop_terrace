
<?php

// Konfigurasi database Warkop Terrace
$host = 'localhost';
$port = '3306';
$dbname = 'warkop_terrace_db';
$username = 'root';
$password = '';

try {

    // Membuat koneksi PDO
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    // Catat detail error di log server
    error_log('Database Warkop Terrace: ' . $e->getMessage());

    // Tampilkan pesan umum
    http_response_code(500);
    exit('Koneksi database gagal. Periksa konfigurasi database.');
}
