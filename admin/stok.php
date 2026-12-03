<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

/* =====================================================
   FUNGSI
===================================================== */

function stok_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function stok_rp($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function stok_redirect($pesan, $jenis = 'success')
{
    $_SESSION['pesan_stok'] = $pesan;
    $_SESSION['jenis_pesan_stok'] = $jenis;

    header('Location: stok.php');
    exit;
}

function status_stok($stok, $minimum)
{
    $stok = (int)$stok;
    $minimum = (int)$minimum;

    if ($stok <= 0) {
        return ['Habis', 'status-habis'];
    }

    if ($stok <= $minimum) {
        return ['Menipis', 'status-menipis'];
    }

    return ['Aman', 'status-aman'];
}

function jenis_stok($jenis)
{
    $data = [
        'masuk' => ['Stok Masuk', 'masuk'],
        'keluar' => ['Stok Keluar', 'keluar'],
        'penyesuaian' => ['Penyesuaian', 'penyesuaian'],
        'penjualan' => ['Penjualan', 'penjualan'],
        'pembatalan' => ['Pembatalan', 'pembatalan']
    ];

    return $data[$jenis] ?? [$jenis, ''];
}

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_stok'])) {
    $_SESSION['csrf_stok'] = bin2hex(random_bytes(32));
}

/* =====================================================
   PROSES PERUBAHAN STOK
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_stok'], $token)
    ) {
        stok_redirect('Permintaan tidak valid. Silakan coba lagi.', 'error');
    }

    $produkId = filter_var(
        $_POST['produk_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $jenis = $_POST['jenis'] ?? '';
    $jumlahInput = $_POST['jumlah'] ?? '';
    $stokMinimum = filter_var(
        $_POST['stok_minimum'] ?? '',
        FILTER_VALIDATE_INT
    );

    $keterangan = trim($_POST['keterangan'] ?? '');
    $penggunaId = (int)($_SESSION['pengguna_id'] ?? 0);

    $jenisDiizinkan = [
        'masuk',
        'keluar',
        'penyesuaian'
    ];

    if (!$produkId || $produkId < 1) {
        stok_redirect('Produk tidak valid.', 'error');
    }

    if (!in_array($jenis, $jenisDiizinkan, true)) {
        stok_redirect('Jenis perubahan stok tidak valid.', 'error');
    }

    if (
        !is_scalar($jumlahInput) ||
        !preg_match('/^\d+$/', (string)$jumlahInput)
    ) {
        stok_redirect('Jumlah stok harus berupa angka bulat positif atau nol.', 'error');
    }

    $jumlah = (int)$jumlahInput;

    if ($stokMinimum === false || $stokMinimum < 0) {
        stok_redirect('Stok minimum tidak valid.', 'error');
    }

    if ($jenis !== 'penyesuaian' && $jumlah <= 0) {
        stok_redirect('Jumlah stok harus lebih dari nol.', 'error');
    }

    if ($jenis === 'penyesuaian' && $jumlah < 0) {
        stok_redirect('Stok akhir tidak boleh negatif.', 'error');
    }

    if (mb_strlen($keterangan) > 1000) {
        stok_redirect('Keterangan maksimal 1000 karakter.', 'error');
    }

    try {

        $pdo->beginTransaction();

        /* Ambil produk dan kunci baris */

        $stmt = $pdo->prepare("
            SELECT
                id,
                nama_produk,
                stok
            FROM produk
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$produkId]);

        $produk = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$produk) {
            throw new Exception('Produk tidak ditemukan.');
        }

        $stokSebelum = (int)$produk['stok'];

        /* Hitung stok akhir */

        if ($jenis === 'masuk') {

            $stokSesudah = $stokSebelum + $jumlah;

        } elseif ($jenis === 'keluar') {

            if ($jumlah > $stokSebelum) {
                throw new Exception(
                    'Stok keluar melebihi jumlah stok yang tersedia.'
                );
            }

            $stokSesudah = $stokSebelum - $jumlah;

        } else {

            $stokSesudah = $jumlah;

            $jumlah = abs($stokSesudah - $stokSebelum);
        }

        /* Update stok produk */

        $update = $pdo->prepare("
            UPDATE produk
            SET
                stok = ?,
                stok_minimum = ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $update->execute([
            $stokSesudah,
            $stokMinimum,
            $produkId
        ]);

        /* Simpan riwayat stok */

        $riwayat = $pdo->prepare("
            INSERT INTO riwayat_stok (
                produk_id,
                pengguna_id,
                jenis,
                jumlah,
                stok_sebelum,
                stok_sesudah,
                keterangan
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $riwayat->execute([
            $produkId,
            $penggunaId ?: null,
            $jenis,
            $jumlah,
            $stokSebelum,
            $stokSesudah,
            $keterangan !== '' ? $keterangan : null
        ]);

        $pdo->commit();

        stok_redirect(
            'Stok produk ' . $produk['nama_produk'] . ' berhasil diperbarui.'
        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Kesalahan manajemen stok: ' . $e->getMessage());

        if ($e instanceof PDOException) {
            stok_redirect(
                'Terjadi kesalahan database saat memperbarui stok.',
                'error'
            );
        }

        stok_redirect($e->getMessage(), 'error');
    }
}

/* =====================================================
   PENCARIAN DAN FILTER PRODUK
===================================================== */

$keyword = trim($_GET['cari'] ?? '');
$filterStok = $_GET['filter'] ?? 'semua';

$filterDiizinkan = [
    'semua',
    'aman',
    'menipis',
    'habis'
];

if (!in_array($filterStok, $filterDiizinkan, true)) {
    $filterStok = 'semua';
}

$sql = "
    SELECT
        p.id,
        p.nama_produk,
        p.harga,
        p.stok,
        p.stok_minimum,
        p.gambar,
        p.tersedia,
        k.nama_kategori
    FROM produk p
    LEFT JOIN kategori k
        ON k.id = p.kategori_id
    WHERE 1 = 1
";

$params = [];

if ($keyword !== '') {

    $sql .= "
        AND (
            p.nama_produk LIKE ?
            OR k.nama_kategori LIKE ?
        )
    ";

    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
}

if ($filterStok === 'menipis') {

    $sql .= "
        AND p.stok > 0
        AND p.stok <= p.stok_minimum
    ";

} elseif ($filterStok === 'habis') {

    $sql .= " AND p.stok = 0 ";

} elseif ($filterStok === 'aman') {

    $sql .= " AND p.stok > p.stok_minimum ";
}

$sql .= " ORDER BY p.nama_produk ASC";

$stmtProduk = $pdo->prepare($sql);
$stmtProduk->execute($params);

$daftarProduk = $stmtProduk->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   RINGKASAN STOK
===================================================== */

$ringkasan = $pdo->query("
    SELECT
        COUNT(*) AS total_produk,

        COALESCE(SUM(stok), 0) AS total_stok,

        COALESCE(
            SUM(
                CASE
                    WHEN stok = 0 THEN 1
                    ELSE 0
                END
            ), 0
        ) AS stok_habis,

        COALESCE(
            SUM(
                CASE
                    WHEN stok > 0
                    AND stok <= stok_minimum
                    THEN 1
                    ELSE 0
                END
            ), 0
        ) AS stok_menipis

    FROM produk
")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   RIWAYAT STOK
===================================================== */

$stmtRiwayat = $pdo->query("
    SELECT
        r.*,
        p.nama_produk,
        u.nama AS nama_pengguna

    FROM riwayat_stok r

    LEFT JOIN produk p
        ON p.id = r.produk_id

    LEFT JOIN pengguna u
        ON u.id = r.pengguna_id

    ORDER BY
        r.created_at DESC,
        r.id DESC

    LIMIT 30
");

$riwayatStok = $stmtRiwayat->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DATA ADMIN
===================================================== */

$stmtAdmin = $pdo->prepare("
    SELECT nama
    FROM pengguna
    WHERE id = ?
    LIMIT 1
");

$stmtAdmin->execute([
    $_SESSION['pengguna_id'] ?? 0
]);

$dataAdmin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

$namaAdmin = $dataAdmin['nama'] ?? 'Admin';

/* =====================================================
   NOTIFIKASI
===================================================== */

$pesan = $_SESSION['pesan_stok'] ?? '';
$jenisPesan = $_SESSION['jenis_pesan_stok'] ?? 'success';

unset(
    $_SESSION['pesan_stok'],
    $_SESSION['jenis_pesan_stok']
);

?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manajemen Stok | Warkop Terrace</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

:root {
    --bg: #1c130f;
    --sidebar: #160f0b;
    --panel: #291c15;
    --panel2: #33231a;
    --panel3: #3a281e;

    --gold: #c99b64;
    --gold-light: #e6c397;
    --cream: #f1e4d4;
    --muted: #a99178;

    --border: rgba(218,179,132,.13);
    --green: #a9bb91;
    --red: #d68d7b;
    --yellow: #dfb66f;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--bg);
    color: var(--cream);
    font-family: 'DM Sans', sans-serif;
    min-height: 100vh;
}

a {
    color: inherit;
    text-decoration: none;
}

button,
input,
select,
textarea {
    font-family: inherit;
}

/* =====================================================
   SIDEBAR - SAMA DENGAN KATEGORI.PHP
===================================================== */

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    z-index: 100;

    width: 255px;
    height: 100vh;
    height: 100dvh;

    background: var(--sidebar);
    border-right: 1px solid var(--border);

    display: flex;
    flex-direction: column;

    padding: 24px 17px;

    overflow-y: auto;
    overflow-x: hidden;

    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: #75553a #160f0b;
}

.sidebar::-webkit-scrollbar {
    width: 5px;
}

.sidebar::-webkit-scrollbar-track {
    background: #160f0b;
}

.sidebar::-webkit-scrollbar-thumb {
    background: #75553a;
    border-radius: 10px;
}

.sidebar::-webkit-scrollbar-thumb:hover {
    background: var(--gold);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;

    padding: 0 5px 24px;

    border-bottom: 1px solid var(--border);

    flex-shrink: 0;
}

.brand img {
    width: 57px;
    height: 57px;
    object-fit: contain;
}

.brand-name {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    color: var(--gold-light);
}

.brand-sub {
    font-size: 9px;
    letter-spacing: 2px;
    color: #9d8165;
    margin-top: 5px;
}

.menu-label {
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 2px;
    color: #846a53;

    margin: 27px 11px 12px;

    flex-shrink: 0;
}

.menu {
    display: flex;
    flex-direction: column;
    gap: 6px;

    flex-shrink: 0;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 13px;

    padding: 13px 14px;

    border-radius: 9px;

    color: #b6a28e;
    font-size: 12px;

    transition: .25s;
}

.menu a i {
    width: 18px;
    text-align: center;
    font-size: 14px;
}

.menu a:hover {
    color: var(--gold-light);
    background: rgba(255,255,255,.05);
}

.menu a.active {
    color: #f1d3a9;

    background: linear-gradient(
        100deg,
        #61452f,
        #39271d
    );

    box-shadow: inset 3px 0 var(--gold);
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 25px;

    flex-shrink: 0;
}

.quote-card {
    padding: 17px;

    border-radius: 12px;
    border: 1px solid var(--border);

    background: linear-gradient(
        145deg,
        #38271e,
        #241811
    );

    margin-bottom: 15px;
}

.quote-card i {
    color: var(--gold);
    font-size: 19px;
    margin-bottom: 10px;
}

.quote-card p {
    font-family: 'Playfair Display', serif;
    font-size: 15px;
    line-height: 1.5;
    color: #f0e0ce;
}

.quote-card small {
    display: block;
    color: #a88b6e;
    font-size: 9px;
    letter-spacing: 1.5px;
    margin-top: 10px;
}

/* =====================================================
   SIDEBAR MOBILE
===================================================== */

.sidebar-overlay {
    display: none;
}

.mobile-toggle {
    display: none;

    width: 40px;
    height: 40px;

    border: 1px solid var(--border);
    border-radius: 9px;

    background: var(--panel2);
    color: var(--gold-light);

    cursor: pointer;
    flex-shrink: 0;
}

/* =====================================================
   MAIN
===================================================== */

.main {
    margin-left: 255px;
    padding: 27px 35px 45px;
    min-height: 100vh;
    background: var(--bg);
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 20px;
    margin-bottom: 32px;
}

.breadcrumb {
    font-size: 11px;
    color: #927d68;
}

.breadcrumb span {
    color: var(--gold-light);
}

.top-right {
    display: flex;
    align-items: center;
    gap: 22px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
}

.avatar {
    width: 39px;
    height: 39px;

    border-radius: 50%;

    background: linear-gradient(
        135deg,
        #c99b64,
        #68452c
    );

    display: grid;
    place-items: center;

    color: white;
    font-family: 'Playfair Display', serif;
}

.profile-name {
    font-size: 11px;
    font-weight: 600;
}

.profile-role {
    color: var(--muted);
    font-size: 9px;
    margin-top: 4px;
}

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 20px;
    margin-bottom: 27px;
}

.heading-kicker {
    color: var(--gold);
    font-size: 9px;
    letter-spacing: 3px;
    font-weight: 700;
    margin-bottom: 10px;
}

.page-heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 500;
    color: #f3e4d2;
}

.page-heading p {
    color: var(--muted);
    font-size: 11px;
    margin-top: 8px;
    line-height: 1.7;
}

/* =====================================================
   NOTIFIKASI
===================================================== */

.flash {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 22px;
    font-size: 11px;
}

.flash.success {
    background: rgba(169,187,145,.1);
    border: 1px solid rgba(169,187,145,.25);
    color: var(--green);
}

.flash.error {
    background: rgba(217,130,114,.1);
    border: 1px solid rgba(217,130,114,.25);
    color: #e9a091;
}

/* =====================================================
   SECTION
===================================================== */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: end;

    margin-bottom: 17px;
}

.section-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 500;
    color: #f1e1cf;
}

.section-heading p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* =====================================================
   STATISTIK
===================================================== */

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 27px;
}

.stat-card {
    padding: 19px 21px;

    border-radius: 13px;
    border: 1px solid var(--border);

    background: linear-gradient(
        145deg,
        #35241b,
        #291c15
    );

    display: flex;
    align-items: center;
    gap: 15px;

    transition: .25s;
}

.stat-card:hover {
    transform: translateY(-3px);
    border-color: rgba(201,155,100,.35);
}

.stat-icon {
    width: 45px;
    height: 45px;

    border-radius: 11px;

    background: rgba(201,155,100,.14);

    display: grid;
    place-items: center;

    color: var(--gold-light);
    font-size: 16px;

    flex-shrink: 0;
}

.stat-card:nth-child(2) .stat-icon {
    background: rgba(169,187,145,.12);
    color: var(--green);
}

.stat-card:nth-child(3) .stat-icon {
    background: rgba(223,182,111,.12);
    color: var(--yellow);
}

.stat-card:nth-child(4) .stat-icon {
    background: rgba(214,141,123,.12);
    color: var(--red);
}

.stat-label {
    color: #b59e87;
    font-size: 10px;
}

.stat-value {
    color: #f5e7d7;

    font-family: 'Playfair Display', serif;
    font-size: 24px;
    font-weight: 600;

    margin-top: 5px;
}

.stat-note {
    color: var(--muted);
    font-size: 9px;
    margin-top: 5px;
}

/* =====================================================
   ALERT
===================================================== */

.alert-box {
    display: flex;
    align-items: flex-start;
    gap: 13px;

    background: rgba(217,130,114,.09);
    border: 1px solid rgba(217,130,114,.2);

    border-radius: 11px;
    padding: 15px 17px;

    margin-bottom: 25px;
}

.alert-box i {
    color: var(--red);
    font-size: 17px;
    margin-top: 2px;
}

.alert-box strong {
    color: #e9a091;
    font-size: 12px;
}

.alert-box p {
    color: var(--muted);
    font-size: 11px;
    margin-top: 5px;
    line-height: 1.6;
}

/* =====================================================
   CONTENT CARD
===================================================== */

.content-card {
    background: linear-gradient(
        145deg,
        #302119,
        #291c15
    );

    border: 1px solid var(--border);
    border-radius: 14px;

    padding: 22px;
    margin-bottom: 27px;
}

/* =====================================================
   TOOLBAR
===================================================== */

.toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 12px;
    flex-wrap: wrap;

    margin-bottom: 18px;
}

.search-form {
    display: flex;
    gap: 9px;

    flex: 1;
    max-width: 550px;
}

.search-input,
.filter-select {
    background: #211610;
    border: 1px solid var(--border);

    color: var(--cream);
    border-radius: 8px;

    padding: 11px 13px;
    font-size: 11px;

    outline: none;
}

.search-input {
    flex: 1;
    min-width: 100px;
}

.search-input:focus,
.filter-select:focus,
.form-control:focus {
    border-color: var(--gold);
}

.filter-select option {
    background: #211610;
    color: var(--cream);
}

.btn {
    border: none;
    border-radius: 8px;

    padding: 10px 15px;

    cursor: pointer;

    font-size: 10px;
    font-weight: 700;

    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;

    transition: .2s;
}

.btn-gold {
    background: linear-gradient(
        110deg,
        #d3a66f,
        #a87948
    );

    color: #21150d;
}

.btn-gold:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(201,155,100,.18);
}

.btn-soft {
    background: #3a281e;
    color: var(--gold-light);
    border: 1px solid var(--border);
}

.btn-soft:hover {
    background: #493326;
}

/* =====================================================
   TABLE
===================================================== */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th {
    text-align: left;

    padding: 13px 12px;

    color: #b59e87;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .7px;

    border-bottom: 1px solid var(--border);

    white-space: nowrap;
}

td {
    padding: 14px 12px;

    border-bottom: 1px solid rgba(218,179,132,.07);

    font-size: 11px;
    color: var(--cream);

    vertical-align: middle;
}

tbody tr:hover {
    background: rgba(201,155,100,.035);
}

.product-name {
    font-size: 12px;
    font-weight: 700;
}

.product-category {
    color: var(--muted);
    font-size: 10px;
    margin-top: 4px;
}

.stock-number {
    font-size: 15px;
    font-weight: 700;
}

.stock-min {
    color: var(--muted);
    font-size: 10px;
    margin-top: 3px;
}

.status {
    display: inline-block;

    padding: 5px 9px;

    border-radius: 20px;

    font-size: 9px;
    font-weight: 700;
}

.status-aman {
    color: var(--green);
    background: rgba(169,187,145,.12);
}

.status-menipis {
    color: var(--yellow);
    background: rgba(223,182,111,.12);
}

.status-habis {
    color: var(--red);
    background: rgba(217,130,114,.12);
}

.action-btn {
    color: var(--gold-light);

    background: rgba(201,155,100,.12);
    border: 1px solid rgba(201,155,100,.15);

    padding: 8px 10px;
    border-radius: 7px;

    cursor: pointer;

    font-size: 10px;
    font-weight: 700;
}

.action-btn:hover {
    background: rgba(201,155,100,.22);
}

/* =====================================================
   RIWAYAT
===================================================== */

.history-type {
    font-size: 9px;
    font-weight: 700;

    padding: 5px 8px;
    border-radius: 20px;
}

.history-type.masuk,
.history-type.pembatalan {
    background: rgba(169,187,145,.12);
    color: var(--green);
}

.history-type.keluar,
.history-type.penjualan {
    background: rgba(217,130,114,.12);
    color: var(--red);
}

.history-type.penyesuaian {
    background: rgba(223,182,111,.12);
    color: var(--yellow);
}

/* =====================================================
   EMPTY STATE
===================================================== */

.empty-state {
    padding: 45px 15px;
    text-align: center;
    color: var(--muted);
    font-size: 11px;
}

.empty-state i {
    font-size: 27px;
    margin-bottom: 12px;
    color: var(--gold);
    display: block;
}

/* =====================================================
   MODAL
===================================================== */

.modal {
    display: none;

    position: fixed;
    inset: 0;

    z-index: 200;

    background: rgba(0,0,0,.75);

    align-items: center;
    justify-content: center;

    padding: 18px;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: #291c15;

    border: 1px solid var(--border);
    border-radius: 15px;

    width: 100%;
    max-width: 480px;

    padding: 25px;

    max-height: 90vh;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    margin-bottom: 22px;
}

.modal-header h3 {
    font-family: 'Playfair Display', serif;
    color: var(--gold-light);
    font-size: 20px;
}

.close-modal {
    border: none;
    background: transparent;

    color: var(--muted);
    font-size: 23px;

    cursor: pointer;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;

    font-size: 11px;
    color: var(--muted);

    margin-bottom: 8px;
    font-weight: 600;
}

.form-control {
    width: 100%;

    background: #1c130f;
    border: 1px solid var(--border);
    border-radius: 8px;

    color: var(--cream);

    padding: 11px 12px;

    outline: none;
    font-size: 12px;
}

.form-control option {
    background: #1c130f;
}

.form-help {
    color: var(--muted);
    font-size: 10px;

    margin-top: 6px;
    line-height: 1.5;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;

    gap: 9px;
    margin-top: 22px;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media(max-width: 1150px) {

    .main {
        padding: 24px;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 760px) {

    .sidebar {
        transform: translateX(-100%);
        transition: transform .3s ease;
    }

    .sidebar.open {
        transform: translateX(0);
    }

    .sidebar-overlay.show {
        display: block;

        position: fixed;
        inset: 0;

        z-index: 90;

        background: rgba(0,0,0,.65);
    }

    .main {
        margin-left: 0;
        padding: 18px 14px 30px;
    }

    .mobile-toggle {
        display: grid;
        place-items: center;
    }

    .topbar {
        align-items: flex-start;
    }

    .top-right {
        display: none;
    }

    .page-heading h1 {
        font-size: 28px;
    }

    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
        gap: 10px;
    }

    .stat-value {
        font-size: 21px;
    }

    .stat-icon {
        width: 38px;
        height: 38px;
    }

    .content-card {
        padding: 15px;
    }

    .search-form {
        max-width: none;
        width: 100%;
    }

    .filter-select {
        width: 100%;
    }

    .toolbar form:last-child {
        width: 100%;
    }
}

@media(max-width: 400px) {

    .stats {
        grid-template-columns: 1fr 1fr;
    }

    .stat-card {
        align-items: flex-start;
        flex-direction: column;
    }

    .stat-value {
        font-size: 20px;
    }
}

</style>

</head>

<body>

<!-- =====================================================
     SIDEBAR OVERLAY
===================================================== -->

<div class="sidebar-overlay"
     id="sidebarOverlay"
     onclick="toggleSidebar()"></div>

<!-- =====================================================
     SIDEBAR - STRUKTUR SAMA DENGAN KATEGORI.PHP
===================================================== -->

<aside class="sidebar" id="sidebar">

    <div class="brand">

        <img src="../assets/images/logo-warkop-terrace.png"
             alt="Warkop Terrace">

        <div>
            <div class="brand-name">Warkop Terrace</div>
            <div class="brand-sub">COFFEE & EATERY</div>
        </div>

    </div>

    <div class="menu-label">MAIN MENU</div>

    <nav class="menu">

        <a href="dashboard.php">
            <i class="fa-solid fa-house"></i>
            Dashboard
        </a>

        <a href="transaksi.php">
            <i class="fa-solid fa-receipt"></i>
            Transaksi
        </a>

        <a href="produk.php">
            <i class="fa-solid fa-mug-hot"></i>
            Produk
        </a>

        <a href="kategori.php">
            <i class="fa-solid fa-layer-group"></i>
            Kategori
        </a>

        <a href="stok.php" class="active">
            <i class="fa-solid fa-boxes-stacked"></i>
            Manajemen Stok
        </a>

    </nav>

    <div class="menu-label">MANAGEMENT</div>

    <nav class="menu">

        <a href="laporan.php">
            <i class="fa-solid fa-chart-line"></i>
            Laporan
        </a>

        <a href="pengguna.php">
            <i class="fa-solid fa-users"></i>
            Pengguna
        </a>

        <a href="pengaturan.php">
            <i class="fa-solid fa-gear"></i>
            Pengaturan
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="quote-card">

            <i class="fa-solid fa-mug-hot"></i>

            <p>
                Good coffee,<br>
                good mood,<br>
                good day.
            </p>

            <small>YOUR DAILY COFFEE MOMENT</small>

        </div>

        <nav class="menu">

            <a href="../auth/logout.php"
               onclick="return confirm('Yakin ingin keluar?')">

                <i class="fa-solid fa-right-from-bracket"></i>
                Keluar

            </a>

        </nav>

    </div>

</aside>

<!-- =====================================================
     MAIN CONTENT
===================================================== -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div style="display:flex;align-items:center;gap:13px">

            <button class="mobile-toggle"
                    type="button"
                    onclick="toggleSidebar()">

                <i class="fa-solid fa-bars"></i>

            </button>

            <div class="breadcrumb">
                Warkop Terrace / <span>Manajemen Stok</span>
            </div>

        </div>

        <div class="top-right">

            <div class="profile">

                <div class="avatar">
                    <i class="fa-solid fa-user"></i>
                </div>

                <div>

                    <div class="profile-name">
                        <?= stok_h($namaAdmin) ?>
                    </div>

                    <div class="profile-role">
                        Administrator
                    </div>

                </div>

            </div>

        </div>

    </header>

    <!-- JUDUL HALAMAN -->

    <div class="page-heading">

        <div>

            <div class="heading-kicker">
                INVENTORY MANAGEMENT
            </div>

            <h1>Manajemen Stok</h1>

            <p>
                Pantau dan kelola persediaan produk Warkop Terrace.
            </p>

        </div>

    </div>

    <!-- NOTIFIKASI -->

    <?php if ($pesan !== ''): ?>

        <div class="flash <?= $jenisPesan === 'error' ? 'error' : 'success' ?>">

            <i class="fa-solid <?= $jenisPesan === 'error'
                ? 'fa-circle-exclamation'
                : 'fa-circle-check' ?>"></i>

            <?= stok_h($pesan) ?>

        </div>

    <?php endif; ?>

    <!-- =================================================
         RINGKASAN STOK
    ================================================== -->

    <div class="section-heading">

        <div>

            <h2>Ringkasan Persediaan</h2>

            <p>
                Informasi kondisi stok seluruh produk.
            </p>

        </div>

    </div>

    <section class="stats">

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-box"></i>
            </div>

            <div>

                <div class="stat-label">
                    Total Produk
                </div>

                <div class="stat-value">
                    <?= number_format((int)$ringkasan['total_produk']) ?>
                </div>

                <div class="stat-note">
                    Produk terdaftar
                </div>

            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>

            <div>

                <div class="stat-label">
                    Total Stok
                </div>

                <div class="stat-value">
                    <?= number_format((int)$ringkasan['total_stok']) ?>
                </div>

                <div class="stat-note">
                    Jumlah seluruh persediaan
                </div>

            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>

            <div>

                <div class="stat-label">
                    Stok Menipis
                </div>

                <div class="stat-value">
                    <?= number_format((int)$ringkasan['stok_menipis']) ?>
                </div>

                <div class="stat-note">
                    Perlu segera diperhatikan
                </div>

            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>

            <div>

                <div class="stat-label">
                    Stok Habis
                </div>

                <div class="stat-value">
                    <?= number_format((int)$ringkasan['stok_habis']) ?>
                </div>

                <div class="stat-note">
                    Produk tanpa persediaan
                </div>

            </div>

        </div>

    </section>

    <!-- =================================================
         PERINGATAN STOK
    ================================================== -->

    <?php if (
        (int)$ringkasan['stok_menipis'] > 0 ||
        (int)$ringkasan['stok_habis'] > 0
    ): ?>

        <div class="alert-box">

            <i class="fa-solid fa-triangle-exclamation"></i>

            <div>

                <strong>
                    Perhatian! Ada stok produk yang perlu diperiksa.
                </strong>

                <p>

                    Terdapat
                    <?= (int)$ringkasan['stok_menipis'] ?>
                    produk dengan stok menipis dan

                    <?= (int)$ringkasan['stok_habis'] ?>
                    produk yang stoknya habis.

                    Segera lakukan penambahan persediaan.

                </p>

            </div>

        </div>

    <?php endif; ?>

    <!-- =================================================
         DAFTAR PRODUK
    ================================================== -->

    <div class="content-card">

        <div class="section-heading">

            <div>

                <h2>Daftar Persediaan Produk</h2>

                <p>
                    Kelola jumlah stok dan batas minimum setiap produk.
                </p>

            </div>

        </div>

        <!-- PENCARIAN DAN FILTER -->

        <div class="toolbar">

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="cari"
                    class="search-input"
                    placeholder="Cari nama produk atau kategori..."
                    value="<?= stok_h($keyword) ?>"
                >

                <input
                    type="hidden"
                    name="filter"
                    value="<?= stok_h($filterStok) ?>"
                >

                <button type="submit" class="btn btn-gold">

                    <i class="fa-solid fa-magnifying-glass"></i>
                    Cari

                </button>

            </form>

            <form method="GET">

                <input
                    type="hidden"
                    name="cari"
                    value="<?= stok_h($keyword) ?>"
                >

                <select
                    name="filter"
                    class="filter-select"
                    onchange="this.form.submit()"
                >

                    <option value="semua"
                        <?= $filterStok === 'semua' ? 'selected' : '' ?>>
                        Semua Stok
                    </option>

                    <option value="aman"
                        <?= $filterStok === 'aman' ? 'selected' : '' ?>>
                        Stok Aman
                    </option>

                    <option value="menipis"
                        <?= $filterStok === 'menipis' ? 'selected' : '' ?>>
                        Stok Menipis
                    </option>

                    <option value="habis"
                        <?= $filterStok === 'habis' ? 'selected' : '' ?>>
                        Stok Habis
                    </option>

                </select>

            </form>

        </div>

        <!-- TABEL PRODUK -->

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>NO</th>
                        <th>NAMA PRODUK</th>
                        <th>HARGA</th>
                        <th>STOK TERSEDIA</th>
                        <th>STOK MINIMUM</th>
                        <th>STATUS</th>
                        <th>AKSI</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($daftarProduk) > 0): ?>

                    <?php foreach ($daftarProduk as $index => $produk): ?>

                        <?php

                        [$labelStatus, $classStatus] = status_stok(
                            $produk['stok'],
                            $produk['stok_minimum']
                        );

                        ?>

                        <tr>

                            <td>
                                <?= $index + 1 ?>
                            </td>

                            <td>

                                <div class="product-name">
                                    <?= stok_h($produk['nama_produk']) ?>
                                </div>

                                <div class="product-category">
                                    <?= stok_h(
                                        $produk['nama_kategori'] ?? 'Tanpa kategori'
                                    ) ?>
                                </div>

                            </td>

                            <td>
                                <?= stok_rp($produk['harga']) ?>
                            </td>

                            <td>

                                <div class="stock-number">
                                    <?= number_format((int)$produk['stok']) ?>
                                </div>

                                <div class="stock-min">
                                    Unit
                                </div>

                            </td>

                            <td>
                                <?= number_format((int)$produk['stok_minimum']) ?>
                                Unit
                            </td>

                            <td>

                                <span class="status <?= $classStatus ?>">
                                    <?= stok_h($labelStatus) ?>
                                </span>

                            </td>

                            <td>

                                <button
                                    type="button"
                                    class="action-btn"
                                    onclick="bukaModal(
                                        <?= (int)$produk['id'] ?>,
                                        <?= htmlspecialchars(
                                            json_encode(
                                                $produk['nama_produk'],
                                                JSON_HEX_APOS |
                                                JSON_HEX_QUOT |
                                                JSON_HEX_TAG |
                                                JSON_HEX_AMP
                                            ),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>,
                                        <?= (int)$produk['stok'] ?>,
                                        <?= (int)$produk['stok_minimum'] ?>
                                    )"
                                >

                                    <i class="fa-solid fa-pen-to-square"></i>
                                    Kelola

                                </button>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="7">

                            <div class="empty-state">

                                <i class="fa-solid fa-box-open"></i>

                                Produk tidak ditemukan.

                            </div>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- =================================================
         RIWAYAT STOK
    ================================================== -->

    <div class="content-card">

        <div class="section-heading">

            <div>

                <h2>Riwayat Perubahan Stok</h2>

                <p>
                    30 aktivitas perubahan stok terakhir.
                </p>

            </div>

        </div>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>WAKTU</th>
                        <th>PRODUK</th>
                        <th>JENIS AKTIVITAS</th>
                        <th>JUMLAH</th>
                        <th>STOK SEBELUM</th>
                        <th>STOK SESUDAH</th>
                        <th>DICATAT OLEH</th>
                        <th>KETERANGAN</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($riwayatStok) > 0): ?>

                    <?php foreach ($riwayatStok as $riwayat): ?>

                        <?php

                        [$labelJenis, $classJenis] = jenis_stok(
                            $riwayat['jenis']
                        );

                        ?>

                        <tr>

                            <td>
                                <?= date(
                                    'd/m/Y H:i',
                                    strtotime($riwayat['created_at'])
                                ) ?>
                            </td>

                            <td>
                                <?= stok_h(
                                    $riwayat['nama_produk'] ?? 'Produk dihapus'
                                ) ?>
                            </td>

                            <td>

                                <span class="history-type <?= stok_h($classJenis) ?>">
                                    <?= stok_h($labelJenis) ?>
                                </span>

                            </td>

                            <td>
                                <?= number_format((int)$riwayat['jumlah']) ?>
                            </td>

                            <td>
                                <?= number_format((int)$riwayat['stok_sebelum']) ?>
                            </td>

                            <td>
                                <?= number_format((int)$riwayat['stok_sesudah']) ?>
                            </td>

                            <td>
                                <?= stok_h(
                                    $riwayat['nama_pengguna'] ?? 'Pengguna dihapus'
                                ) ?>
                            </td>

                            <td>
                                <?= stok_h($riwayat['keterangan'] ?: '-') ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="8">

                            <div class="empty-state">

                                <i class="fa-solid fa-clock-rotate-left"></i>

                                Belum ada riwayat perubahan stok.

                            </div>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<!-- =====================================================
     MODAL KELOLA STOK
===================================================== -->

<div class="modal" id="modalStok">

    <div class="modal-content">

        <div class="modal-header">

            <h3>Kelola Persediaan</h3>

            <button
                type="button"
                class="close-modal"
                onclick="tutupModal()"
            >
                &times;
            </button>

        </div>

        <form method="POST" id="formStok">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= stok_h($_SESSION['csrf_stok']) ?>"
            >

            <input
                type="hidden"
                name="produk_id"
                id="produkId"
            >

            <div class="form-group">

                <label>Nama Produk</label>

                <input
                    type="text"
                    class="form-control"
                    id="namaProduk"
                    readonly
                >

            </div>

            <div class="form-group">

                <label>Jenis Perubahan Stok</label>

                <select
                    name="jenis"
                    class="form-control"
                    id="jenisStok"
                    onchange="ubahPetunjuk()"
                    required
                >

                    <option value="masuk">
                        Stok Masuk
                    </option>

                    <option value="keluar">
                        Stok Keluar
                    </option>

                    <option value="penyesuaian">
                        Penyesuaian Stok
                    </option>

                </select>

            </div>

            <div class="form-group">

                <label id="labelJumlah">
                    Jumlah Stok Masuk
                </label>

                <input
                    type="number"
                    name="jumlah"
                    id="jumlahStok"
                    class="form-control"
                    min="1"
                    step="1"
                    value="1"
                    required
                >

                <div class="form-help" id="petunjukJumlah">
                    Masukkan jumlah stok yang akan ditambahkan.
                </div>

            </div>

            <div class="form-group">

                <label>Stok Minimum</label>

                <input
                    type="number"
                    name="stok_minimum"
                    id="stokMinimum"
                    class="form-control"
                    min="0"
                    step="1"
                    value="5"
                    required
                >

                <div class="form-help">
                    Sistem memberikan peringatan ketika stok mencapai
                    batas minimum ini.
                </div>

            </div>

            <div class="form-group">

                <label>Keterangan</label>

                <textarea
                    name="keterangan"
                    class="form-control"
                    rows="3"
                    maxlength="1000"
                    placeholder="Contoh: Pembelian persediaan dari supplier..."
                ></textarea>

            </div>

            <div class="modal-actions">

                <button
                    type="button"
                    class="btn btn-soft"
                    onclick="tutupModal()"
                >
                    Batal
                </button>

                <button type="submit" class="btn btn-gold">

                    <i class="fa-solid fa-floppy-disk"></i>
                    Simpan Perubahan

                </button>

            </div>

        </form>

    </div>

</div>

<script>

/* =====================================================
   SIDEBAR
===================================================== */

function toggleSidebar() {

    document.getElementById('sidebar').classList.toggle('open');

    document.getElementById('sidebarOverlay').classList.toggle('show');

}

/* =====================================================
   MODAL STOK
===================================================== */

function bukaModal(id, nama, stok, minimum) {

    document.getElementById('produkId').value = id;

    document.getElementById('namaProduk').value = nama;

    document.getElementById('stokMinimum').value = minimum;

    document.getElementById('jenisStok').value = 'masuk';

    document.getElementById('jumlahStok').value = 1;

    document.getElementById('jumlahStok').min = 1;

    document.getElementById('modalStok').classList.add('show');

    ubahPetunjuk();

}

function tutupModal() {

    document.getElementById('modalStok').classList.remove('show');

}

/* =====================================================
   PETUNJUK INPUT STOK
===================================================== */

function ubahPetunjuk() {

    const jenis = document.getElementById('jenisStok').value;

    const label = document.getElementById('labelJumlah');

    const petunjuk = document.getElementById('petunjukJumlah');

    const jumlah = document.getElementById('jumlahStok');

    if (jenis === 'masuk') {

        label.textContent = 'Jumlah Stok Masuk';

        petunjuk.textContent =
            'Masukkan jumlah stok yang akan ditambahkan.';

        jumlah.min = 1;

        jumlah.value = 1;

    } else if (jenis === 'keluar') {

        label.textContent = 'Jumlah Stok Keluar';

        petunjuk.textContent =
            'Masukkan jumlah stok yang akan dikeluarkan.';

        jumlah.min = 1;

        jumlah.value = 1;

    } else {

        label.textContent = 'Jumlah Stok Akhir';

        petunjuk.textContent =
            'Masukkan jumlah stok akhir yang sebenarnya. Angka nol diperbolehkan.';

        jumlah.min = 0;

        jumlah.value = 0;

    }

}

/* =====================================================
   TUTUP MODAL
===================================================== */

document.getElementById('modalStok').addEventListener(
    'click',
    function(e) {

        if (e.target === this) {
            tutupModal();
        }

    }
);

document.addEventListener('keydown', function(e) {

    if (e.key === 'Escape') {
        tutupModal();
    }

});

</script>

</body>
</html>