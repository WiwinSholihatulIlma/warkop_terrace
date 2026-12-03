
<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

wajibPeran('kasir');

$namaKasir = $_SESSION['nama'] ?? 'Kasir';

function wt_kasir_h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function wt_kasir_rp($angka) {
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

$periodeAktif = null;
$totalTransaksi = 0;
$totalPendapatan = 0;
$totalCash = 0;
$totalQRIS = 0;
$transaksiTerbaru = [];
$statusDatabase = true;

date_default_timezone_set('Asia/Jakarta');

try {
    $queryPeriode = $pdo->query("
        SELECT
            po.id,
            po.modal_awal,
            po.waktu_buka,
            po.status
        FROM kontrol_operasional ko
        LEFT JOIN periode_operasional po
            ON po.id = ko.periode_aktif_id
        WHERE ko.id = 1
        LIMIT 1
    ");

    $periodeAktif = $queryPeriode->fetch(PDO::FETCH_ASSOC);

    if (
        $periodeAktif &&
        !empty($periodeAktif['id']) &&
        $periodeAktif['status'] === 'Terbuka'
    ) {
        $periodeId = (int) $periodeAktif['id'];

        $queryRingkasan = $pdo->prepare("
            SELECT
                COUNT(*) AS jumlah_transaksi,
                COALESCE(SUM(total), 0) AS total_pendapatan,
                COALESCE(SUM(
                    CASE WHEN metode_pembayaran = 'Cash'
                    THEN total ELSE 0 END
                ), 0) AS total_cash,
                COALESCE(SUM(
                    CASE WHEN metode_pembayaran = 'QRIS'
                    THEN total ELSE 0 END
                ), 0) AS total_qris
            FROM transaksi
            WHERE periode_id = :periode_id
              AND status_pembayaran = 'Lunas'
        ");

        $queryRingkasan->execute([
            'periode_id' => $periodeId
        ]);

        $ringkasan = $queryRingkasan->fetch(PDO::FETCH_ASSOC);

        if ($ringkasan) {
            $totalTransaksi = (int) $ringkasan['jumlah_transaksi'];
            $totalPendapatan = (float) $ringkasan['total_pendapatan'];
            $totalCash = (float) $ringkasan['total_cash'];
            $totalQRIS = (float) $ringkasan['total_qris'];
        }

        $queryTerbaru = $pdo->prepare("
            SELECT
                kode_transaksi,
                total,
                metode_pembayaran,
                created_at
            FROM transaksi
            WHERE periode_id = :periode_id
              AND status_pembayaran = 'Lunas'
            ORDER BY created_at DESC
            LIMIT 5
        ");

        $queryTerbaru->execute([
            'periode_id' => $periodeId
        ]);

        $transaksiTerbaru = $queryTerbaru->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $statusDatabase = false;
}

$tanggalHariIni = date('d F Y');
$jamSekarang = date('H:i');

$operasionalTerbuka = (
    $periodeAktif &&
    !empty($periodeAktif['id']) &&
    $periodeAktif['status'] === 'Terbuka'
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Kasir | Warkop Terrace</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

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
            --red: #d78e7d;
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
            text-decoration: none;
            color: inherit;
        }

        /* SIDEBAR */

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
            background: linear-gradient(100deg,#61452f,#39271d);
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
            background: linear-gradient(145deg,#38271e,#241811);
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

        /* MAIN */

        .main-content {
            margin-left: 255px;
            padding: 30px 35px 45px;
            min-height: 100vh;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 27px;
        }

        .page-title h1 {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            color: var(--cream);
            font-weight: 600;
        }

        .page-title p {
            color: var(--muted);
            font-size: 12px;
            margin-top: 6px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .date-info {
            color: var(--muted);
            font-size: 11px;
            text-align: right;
            line-height: 1.7;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 13px;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: var(--panel);
        }

        .avatar {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg,#c99b64,#765035);
            color: #24170f;
            border-radius: 50%;
            font-weight: 700;
        }

        .user-info strong {
            display: block;
            font-size: 11px;
            color: var(--cream);
        }

        .user-info small {
            color: var(--muted);
            font-size: 10px;
        }

        /* HERO */

        .welcome-hero {
            position: relative;
            overflow: hidden;
            min-height: 225px;
            padding: 35px;
            border-radius: 17px;
            border: 1px solid var(--border);
            background:
                linear-gradient(90deg,rgba(25,15,10,.97),rgba(25,15,10,.78),rgba(25,15,10,.22)),
                url('../assets/images/hero-coffe.jpg') center 48% / cover;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 25px;
        }

        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 530px;
        }

        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: var(--gold-light);
            font-size: 10px;
            letter-spacing: 2px;
            margin-bottom: 13px;
        }

        .hero-content h2 {
            font-family: 'Playfair Display', serif;
            font-size: 30px;
            line-height: 1.3;
            margin-bottom: 11px;
            color: #f7eadb;
        }

        .hero-content p {
            color: #c6b09a;
            font-size: 12px;
            line-height: 1.8;
            max-width: 420px;
        }

        .hero-decoration {
            position: absolute;
            right: 40px;
            bottom: -35px;
            width: 210px;
            opacity: .20;
            pointer-events: none;
        }

        /* SECTION */

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 27px 0 15px;
        }

        .section-heading h3 {
            font-family: 'Playfair Display', serif;
            font-size: 18px;
            color: var(--cream);
        }

        .section-heading span {
            font-size: 10px;
            color: var(--muted);
        }

        /* OPERATIONAL STATUS */

        .operational-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 19px 22px;
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
        }

        .operational-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .operational-icon {
            width: 47px;
            height: 47px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: rgba(169,187,145,.11);
            color: var(--green);
            font-size: 19px;
        }

        .operational-icon.closed {
            color: var(--red);
            background: rgba(215,142,125,.10);
        }

        .operational-info strong {
            display: block;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .operational-info small {
            color: var(--muted);
            font-size: 11px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 12px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 700;
            background: rgba(169,187,145,.12);
            color: var(--green);
        }

        .status-badge.closed {
            color: var(--red);
            background: rgba(215,142,125,.10);
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        .stat-card {
            padding: 20px;
            border: 1px solid var(--border);
            background: linear-gradient(145deg,#302117,#241811);
            border-radius: 13px;
            min-width: 0;
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 19px;
        }

        .stat-icon {
            width: 39px;
            height: 39px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: rgba(201,155,100,.12);
            color: var(--gold);
            font-size: 15px;
        }

        .stat-card h4 {
            font-size: 10px;
            color: var(--muted);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .stat-card .value {
            font-size: 19px;
            font-weight: 700;
            color: var(--cream);
            overflow-wrap: anywhere;
        }

        .stat-card .note {
            display: block;
            font-size: 10px;
            color: #8e7965;
            margin-top: 8px;
        }

        /* CONTENT */

        .content-grid {
            display: grid;
            grid-template-columns: 1.4fr 1fr;
            gap: 17px;
            margin-top: 25px;
        }

        .content-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 21px;
            min-width: 0;
        }

        .card-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .card-heading h3 {
            font-family: 'Playfair Display', serif;
            font-size: 17px;
            color: var(--cream);
        }

        .card-heading i {
            color: var(--gold);
        }

        .transaction-table {
            width: 100%;
            border-collapse: collapse;
        }

        .transaction-table th {
            color: #947b62;
            font-size: 10px;
            font-weight: 600;
            text-align: left;
            padding: 11px 8px;
            border-bottom: 1px solid var(--border);
        }

        .transaction-table td {
            font-size: 11px;
            color: #d8c5b1;
            padding: 14px 8px;
            border-bottom: 1px solid rgba(218,179,132,.07);
        }

        .transaction-table tr:last-child td {
            border-bottom: none;
        }

        .payment-label {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 5px;
            font-size: 9px;
            color: var(--gold-light);
            background: rgba(201,155,100,.10);
        }

        .empty-data {
            padding: 30px 10px;
            text-align: center;
            color: var(--muted);
            font-size: 12px;
        }

        .empty-data i {
            display: block;
            color: #755f4c;
            font-size: 25px;
            margin-bottom: 12px;
        }

        /* PAYMENT */

        .payment-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 0;
            border-bottom: 1px solid var(--border);
        }

        .payment-item:last-child {
            border-bottom: none;
        }

        .payment-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .payment-icon {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            background: rgba(201,155,100,.10);
            color: var(--gold);
        }

        .payment-left strong {
            display: block;
            font-size: 12px;
        }

        .payment-left small {
            display: block;
            color: var(--muted);
            font-size: 10px;
            margin-top: 4px;
        }

        .payment-amount {
            font-size: 12px;
            font-weight: 700;
            color: var(--cream);
        }

        .total-payment {
            margin-top: 15px;
            padding: 15px;
            background: var(--panel2);
            border-radius: 9px;
        }

        .total-payment small {
            color: var(--muted);
            font-size: 10px;
        }

        .total-payment strong {
            display: block;
            color: var(--gold-light);
            font-size: 20px;
            margin-top: 6px;
        }

        /* QUICK ACTION */

        .quick-action {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            padding: 20px 22px;
            margin-top: 22px;
            border: 1px solid rgba(201,155,100,.18);
            border-radius: 13px;
            background: linear-gradient(110deg,#39271c,#251810);
        }

        .quick-action h3 {
            font-family: 'Playfair Display', serif;
            font-size: 17px;
            color: var(--gold-light);
            margin-bottom: 6px;
        }

        .quick-action p {
            color: var(--muted);
            font-size: 11px;
        }

        .btn-transaction {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 12px 17px;
            border-radius: 8px;
            background: linear-gradient(100deg,#c99b64,#e6c397);
            color: #24170f;
            font-size: 11px;
            font-weight: 700;
            transition: .25s;
            white-space: nowrap;
        }

        .btn-transaction:hover {
            transform: translateY(-2px);
            filter: brightness(1.08);
        }

        .menu-toggle {
            display: none;
            width: 38px;
            height: 38px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--panel);
            color: var(--gold-light);
            cursor: pointer;
        }

        .sidebar-overlay {
            display: none;
        }

        .database-warning {
            margin-bottom: 20px;
            padding: 13px 15px;
            border: 1px solid rgba(215,142,125,.25);
            background: rgba(215,142,125,.08);
            color: #e7b4a8;
            border-radius: 9px;
            font-size: 11px;
            line-height: 1.6;
        }

        /* RESPONSIVE */

        @media(max-width: 1150px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 850px) {
            .sidebar {
                transform: translateX(-100%);
                transition: .3s;
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .sidebar-overlay.show {
                display: block;
                position: fixed;
                inset: 0;
                z-index: 90;
                background: rgba(0,0,0,.65);
            }

            .main-content {
                margin-left: 0;
                padding: 25px 20px 35px;
            }

            .menu-toggle {
                display: block;
            }

            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 600px) {
            .topbar {
                align-items: flex-start;
            }

            .page-title h1 {
                font-size: 22px;
            }

            .topbar-right {
                gap: 8px;
            }

            .date-info {
                display: none;
            }

            .user-profile {
                padding: 6px;
            }

            .user-info {
                display: none;
            }

            .welcome-hero {
                min-height: 220px;
                padding: 25px;
            }

            .hero-content h2 {
                font-size: 24px;
            }

            .hero-decoration {
                width: 140px;
                right: 5px;
            }

            .stats-grid {
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-card .value {
                font-size: 16px;
            }

            .operational-card {
                align-items: flex-start;
                flex-direction: column;
            }

            .quick-action {
                align-items: flex-start;
                flex-direction: column;
            }

            .transaction-table th,
            .transaction-table td {
                padding: 11px 5px;
                font-size: 9px;
            }

            .content-card {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<!-- SIDEBAR OVERLAY -->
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

    <!-- HANYA MAIN MENU, TANPA ACCOUNT -->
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
    </nav>

    <!-- BAGIAN BAWAH SIDEBAR -->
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
               onclick="return confirm('Yakin ingin keluar dari akun?')">
                <i class="fa-solid fa-right-from-bracket"></i>
                Keluar
            </a>
        </nav>

    </div>

</aside>

<!-- MAIN CONTENT -->
<main class="main-content">

    <header class="topbar">

        <div style="display:flex;align-items:center;gap:13px;">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="page-title">
                <h1>Dashboard Kasir</h1>
                <p>Selamat bekerja dan semoga harimu menyenangkan.</p>
            </div>
        </div>

        <div class="topbar-right">

            <div class="date-info">
                <div><?= wt_kasir_h($tanggalHariIni) ?></div>
                <div><?= wt_kasir_h($jamSekarang) ?> WIB</div>
            </div>

            <div class="user-profile">
                <div class="avatar">
                    <?= strtoupper(substr($namaKasir, 0, 1)) ?>
                </div>

                <div class="user-info">
                    <strong><?= wt_kasir_h($namaKasir) ?></strong>
                    <small>Kasir Warkop Terrace</small>
                </div>
            </div>

        </div>

    </header>

    <?php if (!$statusDatabase): ?>
        <div class="database-warning">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Data operasional belum dapat ditampilkan. Periksa tabel
            kontrol_operasional, periode_operasional, dan kolom
            transaksi.periode_id.
        </div>
    <?php endif; ?>

    <!-- HERO -->
    <section class="welcome-hero">

        <div class="hero-content">

            <div class="hero-label">
                <i class="fa-solid fa-mug-hot"></i>
                WARKOP TERRACE · COFFEE & EATERY
            </div>

            <h2>
                Halo, <?= wt_kasir_h($namaKasir) ?>!
                <br>
                Selamat Bertugas.
            </h2>

            <p>
                Siap melayani pelanggan dengan sepenuh hati.
                Semoga setiap cangkir kopi membawa kebahagiaan
                untuk hari ini.
            </p>

        </div>

        <img src="../assets/images/coffe-decoration.png"
             class="hero-decoration"
             alt=""
             onerror="this.style.display='none'">

    </section>

    <!-- STATUS OPERASIONAL -->
    <div class="section-heading">
        <h3>Status Operasional</h3>
        <span>Informasi periode kasir</span>
    </div>

    <div class="operational-card">

        <div class="operational-info">

            <div class="operational-icon <?= !$operasionalTerbuka ? 'closed' : '' ?>">
                <i class="fa-solid fa-cash-register"></i>
            </div>

            <div>
                <strong>
                    <?= $operasionalTerbuka
                        ? 'Operasional Sedang Berjalan'
                        : 'Belum Ada Operasional Aktif'
                    ?>
                </strong>

                <small>
                    <?php if ($operasionalTerbuka): ?>
                        Dibuka pada
                        <?= wt_kasir_h(date('d-m-Y H:i', strtotime($periodeAktif['waktu_buka']))) ?>
                        WIB
                    <?php else: ?>
                        Silakan buka kasir melalui halaman transaksi.
                    <?php endif; ?>
                </small>
            </div>

        </div>

        <span class="status-badge <?= !$operasionalTerbuka ? 'closed' : '' ?>">
            <i class="fa-solid fa-circle"></i>
            <?= $operasionalTerbuka ? 'TERBUKA' : 'BELUM DIBUKA' ?>
        </span>

    </div>

    <!-- STATISTIK -->
    <div class="section-heading">
        <h3>Ringkasan Penjualan</h3>
        <span>
            <?= $operasionalTerbuka ? 'Periode operasional aktif' : 'Belum ada periode aktif' ?>
        </span>
    </div>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
            </div>
            <h4>Total Transaksi</h4>
            <div class="value">
                <?= number_format($totalTransaksi, 0, ',', '.') ?>
            </div>
            <span class="note">Transaksi berhasil</span>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
            <h4>Total Pendapatan</h4>
            <div class="value">
                <?= wt_kasir_rp($totalPendapatan) ?>
            </div>
            <span class="note">Seluruh pembayaran lunas</span>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </div>
            </div>
            <h4>Pendapatan Cash</h4>
            <div class="value">
                <?= wt_kasir_rp($totalCash) ?>
            </div>
            <span class="note">Pembayaran tunai</span>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-qrcode"></i>
                </div>
            </div>
            <h4>Pendapatan QRIS</h4>
            <div class="value">
                <?= wt_kasir_rp($totalQRIS) ?>
            </div>
            <span class="note">Pembayaran QRIS</span>
        </div>

    </section>

    <!-- TRANSAKSI DAN PEMBAYARAN -->
    <section class="content-grid">

        <div class="content-card">

            <div class="card-heading">
                <h3>Transaksi Terbaru</h3>
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>

            <?php if (!empty($transaksiTerbaru)): ?>

                <div style="overflow-x:auto;">
                    <table class="transaction-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Waktu</th>
                                <th>Metode</th>
                                <th>Total</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($transaksiTerbaru as $transaksi): ?>
                                <tr>
                                    <td><?= wt_kasir_h($transaksi['kode_transaksi']) ?></td>
                                    <td><?= wt_kasir_h(date('H:i', strtotime($transaksi['created_at']))) ?></td>
                                    <td>
                                        <span class="payment-label">
                                            <?= wt_kasir_h($transaksi['metode_pembayaran']) ?>
                                        </span>
                                    </td>
                                    <td><?= wt_kasir_rp($transaksi['total']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>

                <div class="empty-data">
                    <i class="fa-solid fa-receipt"></i>
                    Belum ada transaksi pada periode ini.
                </div>

            <?php endif; ?>

        </div>

        <div class="content-card">

            <div class="card-heading">
                <h3>Ringkasan Pembayaran</h3>
                <i class="fa-solid fa-wallet"></i>
            </div>

            <div class="payment-item">
                <div class="payment-left">
                    <div class="payment-icon">
                        <i class="fa-solid fa-money-bill-wave"></i>
                    </div>
                    <div>
                        <strong>Cash</strong>
                        <small>Pembayaran tunai</small>
                    </div>
                </div>

                <div class="payment-amount">
                    <?= wt_kasir_rp($totalCash) ?>
                </div>
            </div>

            <div class="payment-item">
                <div class="payment-left">
                    <div class="payment-icon">
                        <i class="fa-solid fa-qrcode"></i>
                    </div>
                    <div>
                        <strong>QRIS</strong>
                        <small>Pembayaran digital</small>
                    </div>
                </div>

                <div class="payment-amount">
                    <?= wt_kasir_rp($totalQRIS) ?>
                </div>
            </div>

            <div class="total-payment">
                <small>Total seluruh pembayaran</small>
                <strong><?= wt_kasir_rp($totalPendapatan) ?></strong>
            </div>

        </div>

    </section>

    <!-- AKSI TRANSAKSI -->
    <section class="quick-action">

        <div>
            <h3>Mulai Melayani Pelanggan</h3>
            <p>
                Buka halaman transaksi untuk mencatat pesanan
                dan melakukan pembayaran pelanggan.
            </p>
        </div>

        <a href="transaksi.php" class="btn-transaction">
            <i class="fa-solid fa-cart-shopping"></i>
            Buka Transaksi
        </a>

    </section>

</main>

<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}
</script>

</body>
</html>
