
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

$namaAdmin = $_SESSION['nama'] ?? 'Admin';

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function aman($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ================= STATISTIK =================

// Pendapatan keseluruhan
$stmt = $pdo->query("
    SELECT COALESCE(SUM(total), 0)
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
");
$totalPendapatan = $stmt->fetchColumn();

// Jumlah transaksi
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
");
$totalTransaksi = $stmt->fetchColumn();

// Produk tersedia
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM produk
    WHERE tersedia = 1
");
$totalProduk = $stmt->fetchColumn();

// Pengguna aktif
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM pengguna
    WHERE status = 'aktif'
");
$totalPengguna = $stmt->fetchColumn();

// Transaksi hari ini
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
    AND DATE(created_at) = CURDATE()
");
$transaksiHariIni = $stmt->fetchColumn();

// Pendapatan hari ini
$stmt = $pdo->query("
    SELECT COALESCE(SUM(total), 0)
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
    AND DATE(created_at) = CURDATE()
");
$pendapatanHariIni = $stmt->fetchColumn();

// Pembayaran Cash
$stmt = $pdo->query("
    SELECT COALESCE(SUM(total), 0)
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
    AND metode_pembayaran = 'Cash'
    AND DATE(created_at) = CURDATE()
");
$pendapatanCash = $stmt->fetchColumn();

// Pembayaran QRIS
$stmt = $pdo->query("
    SELECT COALESCE(SUM(total), 0)
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
    AND metode_pembayaran = 'QRIS'
    AND DATE(created_at) = CURDATE()
");
$pendapatanQris = $stmt->fetchColumn();

// ================= GRAFIK 7 HARI =================

$stmt = $pdo->query("
    SELECT DATE(created_at) AS tanggal, SUM(total) AS pendapatan
    FROM transaksi
    WHERE status_pembayaran = 'Lunas'
    AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
    ORDER BY tanggal ASC
");

$dataGrafik = $stmt->fetchAll(PDO::FETCH_ASSOC);

$labelGrafik = [];
$nilaiGrafik = [];

for ($i = 6; $i >= 0; $i--) {
    $tanggal = date('Y-m-d', strtotime("-$i days"));
    $labelGrafik[] = date('d M', strtotime($tanggal));
    $nilaiGrafik[$tanggal] = 0;
}

foreach ($dataGrafik as $item) {
    if (isset($nilaiGrafik[$item['tanggal']])) {
        $nilaiGrafik[$item['tanggal']] = (float)$item['pendapatan'];
    }
}

$nilaiGrafik = array_values($nilaiGrafik);

// ================= TRANSAKSI TERBARU =================

$stmt = $pdo->query("
    SELECT
        t.kode_transaksi,
        t.total,
        t.metode_pembayaran,
        t.created_at,
        p.nama AS nama_kasir
    FROM transaksi t
    LEFT JOIN pengguna p ON t.pengguna_id = p.id
    WHERE t.status_pembayaran = 'Lunas'
    ORDER BY t.created_at DESC
    LIMIT 6
");

$transaksiTerbaru = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard | Warkop Terrace</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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

/* ================= SIDEBAR ================= */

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

    /* SIDEBAR BISA DI-SCROLL */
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

/* ================= MAIN ================= */

.main {
    margin-left: 255px;
    padding: 27px 35px 35px;
    min-height: 100vh;
    background: var(--bg);
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 27px;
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

/* ================= HERO ================= */

.hero {
    position: relative;
    min-height: 310px;
    border-radius: 15px;
    overflow: hidden;
    isolation: isolate;

    display: flex;
    align-items: center;

    margin-bottom: 32px;
    background: #211711;
}

.hero-photo {
    position: absolute;
    inset: 0;
    z-index: -2;
}

.hero-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 55%;
}

.hero::after {
    content: "";
    position: absolute;
    inset: 0;
    z-index: -1;

    background:
        linear-gradient(
            90deg,
            #1c130f 0%,
            rgba(28,19,15,.98) 27%,
            rgba(28,19,15,.84) 48%,
            rgba(28,19,15,.35) 78%,
            rgba(28,19,15,.12) 100%
        ),
        linear-gradient(
            0deg,
            rgba(28,19,15,.45),
            transparent 65%
        );
}

.hero-content {
    padding: 42px;
    max-width: 570px;
}

.hero-kicker {
    color: var(--gold);
    font-size: 10px;
    letter-spacing: 3px;
    font-weight: 700;
    margin-bottom: 17px;
}

.hero h1 {
    font-family: 'Playfair Display', serif;
    font-weight: 500;
    font-size: clamp(35px, 4vw, 49px);
    line-height: 1.15;
    color: #f5e8d8;
}

.hero h1 em {
    color: var(--gold-light);
}

.hero-desc {
    color: #c3ad96;
    font-size: 12px;
    line-height: 1.9;
    max-width: 385px;
    margin-top: 15px;
}

.hero-caption {
    color: #d1a875;
    font-size: 9px;
    letter-spacing: 2px;
    margin-top: 23px;
}

/* ================= SECTION ================= */

.section-title {
    display: flex;
    justify-content: space-between;
    align-items: end;
    margin-bottom: 16px;
}

.section-title h2 {
    font-family: 'Playfair Display', serif;
    font-size: 22px;
    font-weight: 500;
    color: #f1e1cf;
}

.section-title p {
    font-size: 10px;
    color: var(--muted);
    margin-top: 5px;
}

/* ================= STAT CARDS ================= */

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    padding: 20px;
    border-radius: 13px;
    border: 1px solid var(--border);
    background: linear-gradient(145deg, #35241b, #291c15);
    transition: .25s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(201,155,100,.4);
}

.stat-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: rgba(201,155,100,.14);
    display: grid;
    place-items: center;
    color: var(--gold-light);
}

.stat-badge {
    color: #b6c69c;
    background: rgba(169,187,145,.1);
    padding: 5px 8px;
    border-radius: 20px;
    font-size: 8px;
}

.stat-label {
    color: #b59e87;
    font-size: 10px;
}

.stat-value {
    color: #f5e7d7;
    font-family: 'Playfair Display', serif;
    font-size: clamp(18px, 2vw, 24px);
    font-weight: 600;
    margin-top: 8px;
    overflow-wrap: anywhere;
}

/* ================= CONTENT PANELS ================= */

.content-grid {
    display: grid;
    grid-template-columns: 1.45fr 1fr;
    gap: 17px;
    margin-bottom: 23px;
}

.panel {
    min-width: 0;
    padding: 22px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: linear-gradient(145deg, #302119, #281b14);
}

.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 22px;
}

.panel-head h3 {
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    font-weight: 500;
    color: #f1e1cf;
}

.panel-head p {
    color: #a78e75;
    font-size: 10px;
    margin-top: 5px;
}

.panel-head span {
    color: var(--gold);
    font-size: 10px;
    white-space: nowrap;
}

.chart-wrap {
    height: 230px;
}

/* ================= PAYMENT ================= */

.payment-list {
    display: flex;
    flex-direction: column;
    gap: 21px;
    margin-top: 27px;
}

.payment-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.payment-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.payment-icon {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: #493326;
    color: var(--gold-light);
}

.payment-name {
    color: #f1e2d0;
    font-size: 11px;
    font-weight: 600;
}

.payment-desc {
    color: #a58d75;
    font-size: 9px;
    margin-top: 4px;
}

.payment-value {
    color: #e8c99d;
    font-size: 11px;
    font-weight: 700;
    text-align: right;
}

.payment-total {
    border-top: 1px solid var(--border);
    padding-top: 17px;
    margin-top: 24px;
    display: flex;
    justify-content: space-between;
    gap: 8px;
    color: #b49c82;
    font-size: 10px;
}

.payment-total strong {
    color: var(--gold-light);
}

/* ================= TABLE ================= */

.table-panel {
    background: linear-gradient(145deg, #302119, #281b14);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 22px;
    overflow: hidden;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 590px;
    border-collapse: collapse;
}

th {
    text-align: left;
    color: #aa9075;
    font-size: 9px;
    letter-spacing: 1px;
    padding: 14px 12px;
    border-bottom: 1px solid var(--border);
}

td {
    color: #d9c7b4;
    font-size: 10px;
    padding: 16px 12px;
    border-bottom: 1px solid rgba(220,183,137,.07);
}

tbody tr:hover {
    background: rgba(255,255,255,.025);
}

tbody tr:last-child td {
    border-bottom: none;
}

.code-transaksi {
    color: #e6bd88;
    font-weight: 700;
}

.method {
    display: inline-block;
    padding: 5px 9px;
    color: #e5c18f;
    background: rgba(200,154,98,.12);
    border-radius: 20px;
    font-size: 9px;
}

.empty {
    text-align: center;
    padding: 30px;
    color: var(--muted);
}

/* ================= BANNER ================= */

.banner {
    min-height: 125px;
    padding: 22px 27px;
    margin-top: 22px;
    border-radius: 14px;
    border: 1px solid var(--border);

    background: linear-gradient(100deg, #38271e, #211711);

    display: flex;
    justify-content: space-between;
    align-items: center;
    overflow: hidden;
}

.banner-kicker {
    color: var(--gold);
    font-size: 9px;
    letter-spacing: 2px;
    margin-bottom: 8px;
}

.banner h3 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 500;
    color: #f2e3d0;
}

.banner p {
    color: #b9a087;
    font-size: 10px;
    margin-top: 7px;
}

.banner img {
    width: 155px;
    height: 95px;
    object-fit: cover;
    border-radius: 10px;
    opacity: .9;
}

/* ================= MOBILE ================= */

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
    .main {
        padding: 24px;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .content-grid {
        grid-template-columns: 1fr;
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
        padding: 18px 14px 25px;
    }

    .mobile-toggle {
        display: block;
    }

    .topbar {
        gap: 10px;
        margin-bottom: 22px;
    }

    .top-right {
        gap: 10px;
    }

    .date-pill {
        display: none;
    }

    .hero {
        min-height: 275px;
    }

    .hero-content {
        padding: 28px 23px;
    }

    .hero h1 {
        font-size: 34px;
    }

    .hero::after {
        background: linear-gradient(
            90deg,
            rgba(28,19,15,.98),
            rgba(28,19,15,.82) 70%,
            rgba(28,19,15,.45)
        );
    }

    .panel,
    .table-panel {
        padding: 16px;
    }

    .banner {
        padding: 17px;
    }

    .banner img {
        width: 105px;
        height: 85px;
    }
}

@media(max-width: 390px) {
    .stats {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay"
     onclick="toggleSidebar()"></div>

<!-- SIDEBAR -->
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
        <a href="dashboard.php" class="active">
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

<!-- MAIN CONTENT -->
<main class="main">

    <header class="topbar">

        <div style="display:flex;align-items:center;gap:13px">
            <button class="mobile-toggle" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="breadcrumb">
                Warkop Terrace / <span>Dashboard</span>
            </div>
        </div>

        <div class="top-right">

            <div class="date-pill">
                <i class="fa-regular fa-calendar"></i>
                <?= date('d F Y') ?>
            </div>

            <div class="profile">
                <div class="avatar">
                    <?= aman(strtoupper(substr($namaAdmin, 0, 1))) ?>
                </div>

                <div>
                    <div class="profile-name"><?= aman($namaAdmin) ?></div>
                    <div class="profile-role">Administrator</div>
                </div>
            </div>

        </div>

    </header>

    <!-- HERO -->
    <section class="hero">

        <div class="hero-photo">
            <img src="../assets/images/hero-coffee.jpg"
                 alt="Coffee Warkop Terrace">
        </div>

        <div class="hero-content">

            <div class="hero-kicker">
                WELCOME TO WARKOP TERRACE
            </div>

            <h1>
                Good day,<br>
                <em><?= aman($namaAdmin) ?>!</em>
            </h1>

            <p class="hero-desc">
                Selamat datang kembali di Warkop Terrace.
                Kelola aktivitas usaha dan ciptakan pengalaman
                kopi terbaik untuk setiap pelanggan.
            </p>

            <div class="hero-caption">
                <i class="fa-solid fa-mug-hot"></i>
                &nbsp; MADE WITH LOVE & COFFEE
            </div>

        </div>

    </section>

    <!-- STATISTIK -->
    <div class="section-title">
        <div>
            <h2>Overview Dashboard</h2>
            <p>Ringkasan aktivitas Warkop Terrace</p>
        </div>
    </div>

    <section class="stats">

        <div class="stat-card">
            <div class="stat-head">
                <div class="stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <span class="stat-badge">Keseluruhan</span>
            </div>
            <div class="stat-label">Total Pendapatan</div>
            <div class="stat-value"><?= rupiah($totalPendapatan) ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-head">
                <div class="stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <span class="stat-badge">Lunas</span>
            </div>
            <div class="stat-label">Total Transaksi</div>
            <div class="stat-value">
                <?= number_format($totalTransaksi, 0, ',', '.') ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-head">
                <div class="stat-icon">
                    <i class="fa-solid fa-mug-hot"></i>
                </div>
                <span class="stat-badge">Aktif</span>
            </div>
            <div class="stat-label">Produk Tersedia</div>
            <div class="stat-value">
                <?= number_format($totalProduk, 0, ',', '.') ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-head">
                <div class="stat-icon">
                    <i class="fa-solid fa-users"></i>
                </div>
                <span class="stat-badge">Aktif</span>
            </div>
            <div class="stat-label">Total Pengguna</div>
            <div class="stat-value">
                <?= number_format($totalPengguna, 0, ',', '.') ?>
            </div>
        </div>

    </section>

    <!-- GRAFIK DAN PEMBAYARAN -->
    <section class="content-grid">

        <div class="panel">

            <div class="panel-head">
                <div>
                    <h3>Sales Overview</h3>
                    <p>Performa pendapatan tujuh hari terakhir</p>
                </div>
                <span><i class="fa-solid fa-chart-line"></i> Weekly</span>
            </div>

            <div class="chart-wrap">
                <canvas id="salesChart"></canvas>
            </div>

        </div>

        <div class="panel">

            <div class="panel-head">
                <div>
                    <h3>Today's Payment</h3>
                    <p>Ringkasan pembayaran hari ini</p>
                </div>
                <span><?= $transaksiHariIni ?> transaksi</span>
            </div>

            <div class="payment-list">

                <div class="payment-item">
                    <div class="payment-info">
                        <div class="payment-icon">
                            <i class="fa-solid fa-money-bill-wave"></i>
                        </div>
                        <div>
                            <div class="payment-name">Cash Payment</div>
                            <div class="payment-desc">Pembayaran tunai</div>
                        </div>
                    </div>
                    <div class="payment-value">
                        <?= rupiah($pendapatanCash) ?>
                    </div>
                </div>

                <div class="payment-item">
                    <div class="payment-info">
                        <div class="payment-icon">
                            <i class="fa-solid fa-qrcode"></i>
                        </div>
                        <div>
                            <div class="payment-name">QRIS Payment</div>
                            <div class="payment-desc">Pembayaran digital</div>
                        </div>
                    </div>
                    <div class="payment-value">
                        <?= rupiah($pendapatanQris) ?>
                    </div>
                </div>

            </div>

            <div class="payment-total">
                <span>Total pendapatan hari ini</span>
                <strong><?= rupiah($pendapatanHariIni) ?></strong>
            </div>

        </div>

    </section>

    <!-- TRANSAKSI TERBARU -->
    <section class="table-panel">

        <div class="panel-head">
            <div>
                <h3>Recent Transactions</h3>
                <p>Aktivitas transaksi terbaru Warkop Terrace</p>
            </div>
            <span>Last 6 transactions</span>
        </div>

        <div class="table-scroll">

            <table>
                <thead>
                    <tr>
                        <th>KODE TRANSAKSI</th>
                        <th>KASIR</th>
                        <th>WAKTU</th>
                        <th>PEMBAYARAN</th>
                        <th>TOTAL</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($transaksiTerbaru): ?>

                    <?php foreach ($transaksiTerbaru as $trx): ?>
                    <tr>
                        <td class="code-transaksi">
                            <?= aman($trx['kode_transaksi']) ?>
                        </td>

                        <td>
                            <?= aman($trx['nama_kasir'] ?? 'Pengguna') ?>
                        </td>

                        <td>
                            <?= date('d/m/Y H:i', strtotime($trx['created_at'])) ?>
                        </td>

                        <td>
                            <span class="method">
                                <?= aman($trx['metode_pembayaran']) ?>
                            </span>
                        </td>

                        <td>
                            <strong><?= rupiah($trx['total']) ?></strong>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            <i class="fa-solid fa-mug-hot"></i>
                            <br><br>
                            Belum ada transaksi yang tercatat.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

    <!-- BANNER -->
    <section class="banner">

        <div>
            <div class="banner-kicker">
                A LITTLE MOMENT OF HAPPINESS
            </div>

            <h3>Every cup tells a story.</h3>

            <p>Thank you for being part of Warkop Terrace.</p>
        </div>

        <img src="../assets/images/iced-coffee.jpg"
             alt="Iced Coffee">

    </section>

</main>

<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

// GRAFIK PENJUALAN
const labels = <?= json_encode($labelGrafik) ?>;
const values = <?= json_encode($nilaiGrafik) ?>;

const canvas = document.getElementById('salesChart');
const ctx = canvas.getContext('2d');

const gradient = ctx.createLinearGradient(0, 0, 0, 230);
gradient.addColorStop(0, 'rgba(201,155,100,.30)');
gradient.addColorStop(1, 'rgba(201,155,100,.01)');

new Chart(ctx, {
    type: 'line',

    data: {
        labels: labels,
        datasets: [{
            label: 'Pendapatan',
            data: values,
            borderColor: '#c99b64',
            backgroundColor: gradient,
            fill: true,
            tension: .4,
            borderWidth: 2.5,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBackgroundColor: '#e6c397',
            pointBorderColor: '#302119',
            pointBorderWidth: 2
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: false
            },

            tooltip: {
                backgroundColor: '#160f0b',
                titleColor: '#e6c397',
                bodyColor: '#f1e4d4',
                padding: 12,

                callbacks: {
                    label: function(context) {
                        return ' Rp ' +
                            context.parsed.y.toLocaleString('id-ID');
                    }
                }
            }
        },

        scales: {
            x: {
                grid: {
                    display: false
                },
                ticks: {
                    color: '#a99178',
                    font: {
                        family: 'DM Sans',
                        size: 10
                    }
                },
                border: {
                    display: false
                }
            },

            y: {
                beginAtZero: true,
                grid: {
                    color: 'rgba(218,179,132,.09)'
                },
                ticks: {
                    color: '#a99178',
                    font: {
                        family: 'DM Sans',
                        size: 9
                    },
                    callback: function(value) {
                        return 'Rp ' +
                            value.toLocaleString('id-ID');
                    }
                },
                border: {
                    display: false
                }
            }
        }
    }
});
</script>

</body>
</html>