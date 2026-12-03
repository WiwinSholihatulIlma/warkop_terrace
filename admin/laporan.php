
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

date_default_timezone_set('Asia/Jakarta');

$namaAdmin = $_SESSION['nama'] ?? 'Admin';

/* =====================================================
   FUNGSI
===================================================== */

function laporanAman($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function laporanRupiah($value) {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function laporanTanggal($value) {
    if (!$value) return '-';

    return date('d M Y H:i', strtotime($value));
}

/* =====================================================
   FILTER LAPORAN
===================================================== */

$tanggalAwal = trim($_GET['tanggal_awal'] ?? '');
$tanggalAkhir = trim($_GET['tanggal_akhir'] ?? '');
$metode = $_GET['metode'] ?? 'Semua';

$periodeDipilih = filter_var(
    $_GET['periode_id'] ?? 0,
    FILTER_VALIDATE_INT
);

if (!$periodeDipilih || $periodeDipilih < 0) {
    $periodeDipilih = 0;
}

if ($tanggalAwal !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAwal)) {
    $tanggalAwal = '';
}

if ($tanggalAkhir !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAkhir)) {
    $tanggalAkhir = '';
}

if (!in_array($metode, ['Semua', 'Cash', 'QRIS'], true)) {
    $metode = 'Semua';
}

if ($tanggalAwal !== '' && $tanggalAkhir !== '' &&
    $tanggalAwal > $tanggalAkhir) {
    $tanggalSementara = $tanggalAwal;
    $tanggalAwal = $tanggalAkhir;
    $tanggalAkhir = $tanggalSementara;
}

/* =====================================================
   KONDISI FILTER
===================================================== */

$where = [];
$params = [];

if ($tanggalAwal !== '') {
    $where[] = 'DATE(p.waktu_buka) >= :tanggal_awal';
    $params[':tanggal_awal'] = $tanggalAwal;
}

if ($tanggalAkhir !== '') {
    $where[] = 'DATE(p.waktu_buka) <= :tanggal_akhir';
    $params[':tanggal_akhir'] = $tanggalAkhir;
}

$whereSQL = '';

if (!empty($where)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $where);
}

$filterMetodeSQL = '';
$filterMetodeDetailSQL = '';

if ($metode !== 'Semua') {
    $filterMetodeSQL = "
        AND t.metode_pembayaran = :metode
    ";

    $params[':metode'] = $metode;

    $filterMetodeDetailSQL = "
        AND t.metode_pembayaran = :metode
    ";
}

/* =====================================================
   AMBIL DATA PERIODE OPERASIONAL
===================================================== */

$sqlPeriode = "
    SELECT
        p.id,
        p.modal_awal,
        p.waktu_buka,
        p.waktu_tutup,
        p.status,
        p.uang_seharusnya,
        p.uang_aktual,
        p.selisih,

        COUNT(t.id) AS jumlah_transaksi,

        COALESCE(SUM(t.subtotal), 0) AS total_subtotal,

        COALESCE(SUM(t.total), 0) AS total_pendapatan,

        COALESCE(
            SUM(
                CASE
                    WHEN t.metode_pembayaran = 'Cash'
                    THEN t.total
                    ELSE 0
                END
            ), 0
        ) AS total_cash,

        COALESCE(
            SUM(
                CASE
                    WHEN t.metode_pembayaran = 'QRIS'
                    THEN t.total
                    ELSE 0
                END
            ), 0
        ) AS total_qris

    FROM periode_operasional p

    LEFT JOIN transaksi t
        ON t.periode_id = p.id
        AND t.status_pembayaran = 'Lunas'
        $filterMetodeSQL

    $whereSQL

    GROUP BY
        p.id,
        p.modal_awal,
        p.waktu_buka,
        p.waktu_tutup,
        p.status,
        p.uang_seharusnya,
        p.uang_aktual,
        p.selisih

    ORDER BY p.waktu_buka DESC
";

$stmt = $pdo->prepare($sqlPeriode);
$stmt->execute($params);

$daftarPeriode = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   RINGKASAN
===================================================== */

$totalPeriode = count($daftarPeriode);
$totalTransaksi = 0;
$totalPendapatan = 0;
$totalCash = 0;
$totalQris = 0;
$totalSubtotal = 0;

foreach ($daftarPeriode as $periode) {
    $totalTransaksi += (int)$periode['jumlah_transaksi'];
    $totalPendapatan += (float)$periode['total_pendapatan'];
    $totalCash += (float)$periode['total_cash'];
    $totalQris += (float)$periode['total_qris'];
    $totalSubtotal += (float)$periode['total_subtotal'];
}

/* =====================================================
   PERIODE YANG DIPILIH
===================================================== */

$periodeAktif = null;

if ($periodeDipilih > 0) {
    foreach ($daftarPeriode as $item) {
        if ((int)$item['id'] === $periodeDipilih) {
            $periodeAktif = $item;
            break;
        }
    }
}

if (!$periodeAktif && !empty($daftarPeriode)) {
    $periodeAktif = $daftarPeriode[0];
    $periodeDipilih = (int)$periodeAktif['id'];
}

/* =====================================================
   DETAIL TRANSAKSI
===================================================== */

$detailTransaksi = [];

if ($periodeAktif) {

    $sqlDetail = "
        SELECT
            t.id,
            t.kode_transaksi,
            t.tipe_pesanan,
            t.metode_pembayaran,
            t.status_pembayaran,
            t.subtotal,
            t.total,
            t.uang_diterima,
            t.kembalian,
            t.created_at,
            u.nama AS nama_pengguna

        FROM transaksi t

        LEFT JOIN pengguna u
            ON u.id = t.pengguna_id

        WHERE t.periode_id = :periode_id
        AND t.status_pembayaran = 'Lunas'

        $filterMetodeDetailSQL

        ORDER BY t.created_at DESC
    ";

    $paramsDetail = [
        ':periode_id' => $periodeDipilih
    ];

    if ($metode !== 'Semua') {
        $paramsDetail[':metode'] = $metode;
    }

    $stmtDetail = $pdo->prepare($sqlDetail);
    $stmtDetail->execute($paramsDetail);

    $detailTransaksi = $stmtDetail->fetchAll(PDO::FETCH_ASSOC);
}

/* =====================================================
   URL FILTER
===================================================== */

$queryFilter = [
    'tanggal_awal' => $tanggalAwal,
    'tanggal_akhir' => $tanggalAkhir,
    'metode' => $metode
];

?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Laporan | Warkop Terrace</title>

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
}

a {
    color: inherit;
    text-decoration: none;
}

button, input, select {
    font-family: inherit;
}

/* =====================================================
   SIDEBAR - SAMA PERSIS DENGAN KATEGORI.PHP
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
    background: linear-gradient(100deg, #61452f, #39271d);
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
    background: linear-gradient(145deg, #38271e, #241811);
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
   MAIN CONTENT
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

.date-pill {
    background: #261a13;
    border: 1px solid var(--border);
    color: #c6ad91;
    border-radius: 30px;
    padding: 10px 15px;
    font-size: 10px;
}

.date-pill i {
    color: var(--gold);
    margin-right: 7px;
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
    background: linear-gradient(135deg, #c99b64, #68452c);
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

/* =====================================================
   JUDUL HALAMAN
===================================================== */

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
   BUTTON
===================================================== */

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    padding: 12px 17px;
    border: none;
    border-radius: 9px;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: .25s;
    white-space: nowrap;
}

.btn-primary {
    background: linear-gradient(110deg, #d3a66f, #a87948);
    color: #21150f;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(201,155,100,.18);
}

.btn-secondary {
    background: #3a281e;
    color: #d8c1a6;
    border: 1px solid var(--border);
}

.btn-secondary:hover {
    background: #503827;
}

/* =====================================================
   ALERT
===================================================== */

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 11px;
    display: flex;
    align-items: center;
    gap: 9px;
}

.alert.error {
    background: rgba(153,65,52,.15);
    border: 1px solid rgba(214,141,123,.25);
    color: #e8ad9e;
}

/* =====================================================
   SECTION
===================================================== */

.section-head {
    display: flex;
    justify-content: space-between;
    align-items: end;
    gap: 15px;
    margin-bottom: 17px;
}

.section-head h2 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 500;
    color: #f1e1cf;
}

.section-head p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* =====================================================
   FILTER
===================================================== */

.filter-card {
    padding: 19px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: linear-gradient(145deg, #302119, #281b14);
    margin-bottom: 27px;
}

.filter-grid {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr auto;
    gap: 12px;
    align-items: end;
}

.form-group label {
    display: block;
    color: #d5bea3;
    font-size: 10px;
    font-weight: 600;
    margin-bottom: 8px;
}

.control {
    width: 100%;
    min-height: 42px;
    border: 1px solid rgba(218,179,132,.15);
    border-radius: 8px;
    outline: none;
    background: #211610;
    color: #ead8c4;
    padding: 11px 13px;
    font-size: 10px;
    transition: .2s;
}

.control:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(201,155,100,.08);
}

.control option {
    background: #211610;
    color: #ead8c4;
}

.filter-actions {
    display: flex;
    gap: 8px;
}

/* =====================================================
   STATISTIK
===================================================== */

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    padding: 19px;
    border-radius: 13px;
    border: 1px solid var(--border);
    background: linear-gradient(145deg, #35241b, #291c15);
    transition: .25s;
    min-width: 0;
}

.stat-card:hover {
    transform: translateY(-3px);
    border-color: rgba(201,155,100,.35);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.stat-label {
    color: #b59e87;
    font-size: 10px;
}

.stat-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: rgba(201,155,100,.14);
    display: grid;
    place-items: center;
    color: var(--gold-light);
    font-size: 14px;
}

.stat-icon.cash {
    color: var(--green);
    background: rgba(169,187,145,.12);
}

.stat-icon.qris {
    color: #91b8d5;
    background: rgba(145,184,213,.12);
}

.stat-value {
    color: #f5e7d7;
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.stat-note {
    color: var(--muted);
    font-size: 9px;
    margin-top: 7px;
}

/* =====================================================
   INFORMASI PEMBAYARAN
===================================================== */

.payment-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    margin-bottom: 28px;
}

.payment-card {
    padding: 19px 21px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: linear-gradient(145deg, #35241b, #291c15);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.payment-card small {
    color: var(--muted);
    font-size: 10px;
}

.payment-card h3 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    color: var(--cream);
    margin-top: 8px;
}

.payment-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    color: var(--green);
    background: rgba(169,187,145,.12);
    font-size: 17px;
}

.payment-card.qris .payment-icon {
    color: #91b8d5;
    background: rgba(145,184,213,.12);
}

/* =====================================================
   TABEL
===================================================== */

.table-card {
    border: 1px solid var(--border);
    border-radius: 13px;
    background: linear-gradient(145deg, #302119, #281b14);
    overflow: hidden;
    margin-bottom: 27px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

thead {
    background: #211610;
}

th {
    padding: 15px 14px;
    color: #a99178;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .7px;
    text-align: left;
    white-space: nowrap;
}

td {
    padding: 15px 14px;
    color: #e2d2c1;
    font-size: 10px;
    border-top: 1px solid var(--border);
    white-space: nowrap;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: rgba(255,255,255,.025);
}

.code {
    color: var(--gold-light);
    font-weight: 700;
}

.amount {
    color: #f0dfcc;
    font-weight: 700;
}

.badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 700;
}

.badge-open {
    color: #e5c18c;
    background: rgba(201,155,100,.13);
}

.badge-closed {
    color: var(--green);
    background: rgba(169,187,145,.12);
}

.badge-cash {
    color: var(--green);
    background: rgba(169,187,145,.12);
}

.badge-qris {
    color: #91b8d5;
    background: rgba(145,184,213,.12);
}

.detail-link {
    color: var(--gold-light);
    font-size: 10px;
    font-weight: 700;
}

.detail-link:hover {
    color: white;
}

/* =====================================================
   DETAIL PERIODE
===================================================== */

.period-box {
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 21px;
    background: linear-gradient(120deg, #38271d, #251911);
    margin-bottom: 17px;
}

.period-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.period-top h3 {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
    font-weight: 500;
    color: var(--gold-light);
}

.period-top p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 6px;
}

.period-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
}

.period-item {
    padding: 14px;
    border-radius: 9px;
    background: rgba(0,0,0,.16);
}

.period-item small {
    display: block;
    color: var(--muted);
    font-size: 9px;
    margin-bottom: 8px;
}

.period-item strong {
    color: var(--cream);
    font-size: 12px;
    overflow-wrap: anywhere;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.empty-state {
    padding: 55px 20px;
    text-align: center;
    color: var(--muted);
}

.empty-state i {
    font-size: 29px;
    color: #846044;
    margin-bottom: 13px;
}

.empty-state h3 {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    font-weight: 500;
    color: #e8d7c4;
}

.empty-state p {
    font-size: 10px;
    margin-top: 8px;
}

/* =====================================================
   FOOTER
===================================================== */

.footer-note {
    text-align: center;
    color: #806c59;
    font-size: 9px;
    line-height: 1.8;
    margin-top: 30px;
}

/* =====================================================
   MOBILE
===================================================== */

.mobile-toggle {
    display: none;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--gold-light);
    background: var(--panel2);
    cursor: pointer;
}

.sidebar-overlay {
    display: none;
}

@media(max-width: 1150px) {
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .filter-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .period-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .main {
        padding: 24px;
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
        display: block;
    }

    .topbar {
        gap: 10px;
        margin-bottom: 27px;
    }

    .top-right {
        gap: 10px;
    }

    .date-pill {
        display: none;
    }

    .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .page-heading h1 {
        font-size: 30px;
    }

    .payment-grid {
        grid-template-columns: 1fr;
    }

    .section-head {
        align-items: flex-start;
        flex-direction: column;
        gap: 8px;
    }
}

@media(max-width: 480px) {

    .filter-grid {
        grid-template-columns: 1fr;
    }

    .filter-actions {
        width: 100%;
    }

    .filter-actions .btn {
        flex: 1;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-value {
        font-size: 16px;
    }

    .period-grid {
        grid-template-columns: 1fr 1fr;
    }

    .period-top {
        align-items: flex-start;
        flex-direction: column;
    }
}

/* =====================================================
   CETAK LAPORAN
===================================================== */

@media print {

    @page {
        size: A4 landscape;
        margin: 12mm;
    }

    body {
        background: white !important;
        color: #222 !important;
        font-family: Arial, sans-serif;
    }

    .sidebar,
    .sidebar-overlay,
    .mobile-toggle,
    .top-right,
    .filter-card,
    .no-print,
    .footer-note {
        display: none !important;
    }

    .main {
        margin: 0 !important;
        padding: 0 !important;
        background: white !important;
    }

    .page-heading h1,
    .section-head h2,
    .stat-value,
    .payment-card h3,
    .period-top h3,
    .period-item strong {
        color: #222 !important;
    }

    .page-heading p,
    .stat-label,
    .stat-note,
    .payment-card small,
    .period-top p,
    .period-item small {
        color: #555 !important;
    }

    .stats,
    .payment-grid,
    .period-box,
    .table-card {
        break-inside: avoid;
    }

    .stat-card,
    .payment-card,
    .period-box,
    .period-item,
    .table-card {
        background: white !important;
        border: 1px solid #ccc !important;
    }

    .table-wrapper {
        overflow: visible;
    }

    table {
        min-width: 0;
    }

    th {
        background: #eee !important;
        color: #333 !important;
    }

    td {
        color: #222 !important;
    }

    th, td {
        border: 1px solid #ccc !important;
    }

    .detail-link {
        display: none;
    }
}

</style>
</head>

<body>

<!-- =====================================================
     SIDEBAR
     STRUKTUR SAMA DENGAN KATEGORI.PHP
===================================================== -->

<div class="sidebar-overlay" id="sidebarOverlay"
     onclick="toggleSidebar()"></div>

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

        <a href="stok.php">
            <i class="fa-solid fa-boxes-stacked"></i>
            Manajemen Stok
        </a>

    </nav>

    <div class="menu-label">MANAGEMENT</div>

    <nav class="menu">

        <a href="laporan.php" class="active">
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

            <button class="mobile-toggle" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="breadcrumb">
                Warkop Terrace / <span>Laporan</span>
            </div>

        </div>

        <div class="top-right">

            <div class="date-pill">
                <i class="fa-regular fa-calendar"></i>
                <?= date('d F Y') ?>
            </div>

            <div class="profile">

                <div class="avatar">
                    <?= laporanAman(strtoupper(substr($namaAdmin, 0, 1))) ?>
                </div>

                <div>
                    <div class="profile-name">
                        <?= laporanAman($namaAdmin) ?>
                    </div>

                    <div class="profile-role">
                        Administrator
                    </div>
                </div>

            </div>

        </div>

    </header>

    <!-- JUDUL HALAMAN -->

    <section class="page-heading">

        <div>

            <div class="heading-kicker">
                WARKOP TERRACE MANAGEMENT
            </div>

            <h1>Sales Report</h1>

            <p>
                Pantau hasil penjualan dan aktivitas transaksi
                Warkop Terrace berdasarkan periode operasional.
            </p>

        </div>

        <button onclick="window.print()" class="btn btn-primary no-print">
            <i class="fa-solid fa-print"></i>
            Cetak Laporan
        </button>

    </section>

    <!-- FILTER -->

    <div class="section-head">

        <div>
            <h2>Filter Laporan</h2>
            <p>Atur rentang tanggal dan metode pembayaran.</p>
        </div>

    </div>

    <form method="GET" action="laporan.php" class="filter-card">

        <div class="filter-grid">

            <div class="form-group">

                <label>Tanggal Mulai</label>

                <input
                    type="date"
                    name="tanggal_awal"
                    class="control"
                    value="<?= laporanAman($tanggalAwal) ?>"
                >

            </div>

            <div class="form-group">

                <label>Tanggal Akhir</label>

                <input
                    type="date"
                    name="tanggal_akhir"
                    class="control"
                    value="<?= laporanAman($tanggalAkhir) ?>"
                >

            </div>

            <div class="form-group">

                <label>Metode Pembayaran</label>

                <select name="metode" class="control">

                    <option value="Semua"
                        <?= $metode === 'Semua' ? 'selected' : '' ?>>
                        Semua Metode
                    </option>

                    <option value="Cash"
                        <?= $metode === 'Cash' ? 'selected' : '' ?>>
                        Cash
                    </option>

                    <option value="QRIS"
                        <?= $metode === 'QRIS' ? 'selected' : '' ?>>
                        QRIS
                    </option>

                </select>

            </div>

            <div class="filter-actions">

                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-filter"></i>
                    Terapkan
                </button>

                <a href="laporan.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset
                </a>

            </div>

        </div>

    </form>

    <!-- RINGKASAN -->

    <div class="section-head">

        <div>
            <h2>Sales Overview</h2>
            <p>Ringkasan penjualan dari seluruh periode yang ditampilkan.</p>
        </div>

    </div>

    <section class="stats">

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-label">Total Pendapatan</div>

                <div class="stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>

            <div class="stat-value">
                <?= laporanRupiah($totalPendapatan) ?>
            </div>

            <div class="stat-note">
                Total transaksi lunas
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-label">Jumlah Transaksi</div>

                <div class="stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
            </div>

            <div class="stat-value">
                <?= number_format($totalTransaksi, 0, ',', '.') ?>
            </div>

            <div class="stat-note">
                Transaksi berhasil
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-label">Pendapatan Cash</div>

                <div class="stat-icon cash">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </div>
            </div>

            <div class="stat-value">
                <?= laporanRupiah($totalCash) ?>
            </div>

            <div class="stat-note">
                Pembayaran tunai
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-label">Pendapatan QRIS</div>

                <div class="stat-icon qris">
                    <i class="fa-solid fa-qrcode"></i>
                </div>
            </div>

            <div class="stat-value">
                <?= laporanRupiah($totalQris) ?>
            </div>

            <div class="stat-note">
                Pembayaran digital
            </div>

        </div>

    </section>

    <!-- PEMBAYARAN -->

    <div class="section-head">

        <div>
            <h2>Payment Overview</h2>
            <p>Perbandingan pendapatan berdasarkan metode pembayaran.</p>
        </div>

    </div>

    <section class="payment-grid">

        <div class="payment-card">

            <div>
                <small>Total Pembayaran Cash</small>

                <h3><?= laporanRupiah($totalCash) ?></h3>
            </div>

            <div class="payment-icon">
                <i class="fa-solid fa-money-bill-wave"></i>
            </div>

        </div>

        <div class="payment-card qris">

            <div>
                <small>Total Pembayaran QRIS</small>

                <h3><?= laporanRupiah($totalQris) ?></h3>
            </div>

            <div class="payment-icon">
                <i class="fa-solid fa-qrcode"></i>
            </div>

        </div>

    </section>

    <!-- RIWAYAT PERIODE -->

    <div class="section-head">

        <div>
            <h2>Operational History</h2>
            <p>
                Riwayat buka dan tutup kasir berdasarkan satu periode operasional.
            </p>
        </div>

        <div class="result-count">
            <?= $totalPeriode ?> periode ditemukan
        </div>

    </div>

    <div class="table-card">

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>NO</th>
                        <th>KODE PERIODE</th>
                        <th>WAKTU BUKA</th>
                        <th>WAKTU TUTUP</th>
                        <th>TRANSAKSI</th>
                        <th>TOTAL CASH</th>
                        <th>TOTAL QRIS</th>
                        <th>PENDAPATAN</th>
                        <th>STATUS</th>
                        <th>DETAIL</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($daftarPeriode)): ?>

                    <?php foreach ($daftarPeriode as $index => $periode): ?>

                        <tr>

                            <td><?= $index + 1 ?></td>

                            <td class="code">
                                OP-<?= str_pad(
                                    (int)$periode['id'],
                                    4,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>
                            </td>

                            <td>
                                <?= laporanTanggal($periode['waktu_buka']) ?>
                            </td>

                            <td>
                                <?= laporanTanggal($periode['waktu_tutup']) ?>
                            </td>

                            <td>
                                <?= number_format(
                                    (int)$periode['jumlah_transaksi'],
                                    0,
                                    ',',
                                    '.'
                                ) ?>
                            </td>

                            <td>
                                <?= laporanRupiah($periode['total_cash']) ?>
                            </td>

                            <td>
                                <?= laporanRupiah($periode['total_qris']) ?>
                            </td>

                            <td class="amount">
                                <?= laporanRupiah($periode['total_pendapatan']) ?>
                            </td>

                            <td>

                                <?php if ($periode['status'] === 'Terbuka'): ?>

                                    <span class="badge badge-open">
                                        Sedang Berjalan
                                    </span>

                                <?php else: ?>

                                    <span class="badge badge-closed">
                                        Ditutup
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <a
                                    class="detail-link"
                                    href="laporan.php?<?= laporanAman(http_build_query(array_merge(
                                        $queryFilter,
                                        ['periode_id' => $periode['id']]
                                    ))) ?>"
                                >
                                    Lihat Detail
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="10">

                            <div class="empty-state">
                                <i class="fa-solid fa-chart-column"></i>

                                <h3>Belum Ada Data Laporan</h3>

                                <p>
                                    Belum terdapat periode operasional
                                    pada rentang tanggal yang dipilih.
                                </p>
                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- DETAIL PERIODE -->

    <?php if ($periodeAktif): ?>

        <div class="section-head">

            <div>
                <h2>Detail Periode Operasional</h2>

                <p>
                    Rincian transaksi berdasarkan periode yang dipilih.
                </p>
            </div>

        </div>

        <div class="period-box">

            <div class="period-top">

                <div>

                    <h3>
                        OP-<?= str_pad(
                            (int)$periodeAktif['id'],
                            4,
                            '0',
                            STR_PAD_LEFT
                        ) ?>
                    </h3>

                    <p>
                        <?= laporanTanggal($periodeAktif['waktu_buka']) ?>
                        sampai
                        <?= laporanTanggal($periodeAktif['waktu_tutup']) ?>
                    </p>

                </div>

                <?php if ($periodeAktif['status'] === 'Terbuka'): ?>

                    <span class="badge badge-open">
                        Sedang Berjalan
                    </span>

                <?php else: ?>

                    <span class="badge badge-closed">
                        Ditutup
                    </span>

                <?php endif; ?>

            </div>

            <div class="period-grid">

                <div class="period-item">
                    <small>Modal Awal</small>

                    <strong>
                        <?= laporanRupiah($periodeAktif['modal_awal']) ?>
                    </strong>
                </div>

                <div class="period-item">
                    <small>Total Pendapatan</small>

                    <strong>
                        <?= laporanRupiah($periodeAktif['total_pendapatan']) ?>
                    </strong>
                </div>

                <div class="period-item">
                    <small>Uang Seharusnya</small>

                    <strong>
                        <?= $periodeAktif['status'] === 'Ditutup'
                            ? laporanRupiah($periodeAktif['uang_seharusnya'])
                            : 'Belum ditutup' ?>
                    </strong>
                </div>

                <div class="period-item">
                    <small>Uang Aktual</small>

                    <strong>
                        <?= $periodeAktif['status'] === 'Ditutup'
                            ? laporanRupiah($periodeAktif['uang_aktual'])
                            : 'Belum ditutup' ?>
                    </strong>
                </div>

            </div>

        </div>

        <!-- TABEL DETAIL TRANSAKSI -->

        <div class="section-head">

            <div>
                <h2>Transaction Details</h2>

                <p>
                    Daftar transaksi yang tercatat pada periode ini.
                </p>
            </div>

            <div class="result-count">
                <?= count($detailTransaksi) ?> transaksi
            </div>

        </div>

        <div class="table-card">

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>KODE TRANSAKSI</th>
                            <th>WAKTU</th>
                            <th>KASIR</th>
                            <th>TIPE PESANAN</th>
                            <th>METODE PEMBAYARAN</th>
                            <th>SUBTOTAL</th>
                            <th>TOTAL</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($detailTransaksi)): ?>

                        <?php foreach ($detailTransaksi as $index => $transaksi): ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td class="code">
                                    <?= laporanAman($transaksi['kode_transaksi']) ?>
                                </td>

                                <td>
                                    <?= laporanTanggal($transaksi['created_at']) ?>
                                </td>

                                <td>
                                    <?= laporanAman($transaksi['nama_pengguna'] ?? '-') ?>
                                </td>

                                <td>
                                    <?= laporanAman($transaksi['tipe_pesanan']) ?>
                                </td>

                                <td>

                                    <?php if ($transaksi['metode_pembayaran'] === 'Cash'): ?>

                                        <span class="badge badge-cash">
                                            Cash
                                        </span>

                                    <?php else: ?>

                                        <span class="badge badge-qris">
                                            QRIS
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= laporanRupiah($transaksi['subtotal']) ?>
                                </td>

                                <td class="amount">
                                    <?= laporanRupiah($transaksi['total']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8">

                                <div class="empty-state">
                                    <i class="fa-solid fa-receipt"></i>

                                    <h3>Belum Ada Transaksi</h3>

                                    <p>
                                        Belum ada transaksi lunas pada periode ini.
                                    </p>
                                </div>

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>

    <div class="footer-note">
        Warkop Terrace | Coffee & Eatery
        <br>
        Laporan dibuat pada <?= date('d F Y, H:i') ?> WIB
    </div>

</main>

<script>

/* =====================================================
   SIDEBAR MOBILE
===================================================== */

function toggleSidebar() {

    document.getElementById('sidebar').classList.toggle('open');

    document.getElementById('sidebarOverlay').classList.toggle('show');

}

</script>

</body>
</html>