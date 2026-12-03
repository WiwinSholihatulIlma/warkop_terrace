
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$namaAdmin = $_SESSION['nama'] ?? 'Admin';

function pengaturanEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function pengaturanRedirect($pesan, $jenis = 'success')
{
    $_SESSION['flash_pengaturan'] = [
        'pesan' => $pesan,
        'jenis' => $jenis
    ];

    header('Location: pengaturan.php');
    exit;
}

$flash = $_SESSION['flash_pengaturan'] ?? null;
unset($_SESSION['flash_pengaturan']);

/* AMBIL DATA PENGATURAN */

try {
    $stmt = $pdo->query("
        SELECT *
        FROM pengaturan
        WHERE id = 1
        LIMIT 1
    ");

    $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pengaturan) {
        $pdo->exec("
            INSERT INTO pengaturan (id, nama_usaha)
            VALUES (1, 'Warkop Terrace')
        ");

        $stmt = $pdo->query("
            SELECT *
            FROM pengaturan
            WHERE id = 1
            LIMIT 1
        ");

        $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    error_log($e->getMessage());

    die('Tabel pengaturan belum tersedia. Jalankan SQL pembuatan tabel terlebih dahulu.');
}

/* SIMPAN PENGATURAN */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $namaUsaha = trim($_POST['nama_usaha'] ?? '');
        $deskripsi = trim($_POST['deskripsi_usaha'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $telepon = trim($_POST['nomor_telepon'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $jamBuka = trim($_POST['jam_buka'] ?? '');
        $jamTutup = trim($_POST['jam_tutup'] ?? '');

        if ($namaUsaha === '') {
            pengaturanRedirect('Nama usaha tidak boleh kosong.', 'error');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            pengaturanRedirect('Format email tidak valid.', 'error');
        }

        $jamBukaDB = $jamBuka !== '' ? $jamBuka : null;
        $jamTutupDB = $jamTutup !== '' ? $jamTutup : null;

        $stmt = $pdo->prepare("
            UPDATE pengaturan
            SET
                nama_usaha = ?,
                deskripsi_usaha = ?,
                alamat = ?,
                nomor_telepon = ?,
                email = ?,
                jam_buka = ?,
                jam_tutup = ?
            WHERE id = 1
        ");

        $stmt->execute([
            $namaUsaha,
            $deskripsi,
            $alamat,
            $telepon,
            $email,
            $jamBukaDB,
            $jamTutupDB
        ]);

        pengaturanRedirect('Pengaturan berhasil disimpan.');

    } catch (PDOException $e) {
        error_log($e->getMessage());
        pengaturanRedirect('Gagal menyimpan pengaturan.', 'error');
    }
}

/* AMBIL ULANG DATA */

$stmt = $pdo->query("
    SELECT *
    FROM pengaturan
    WHERE id = 1
    LIMIT 1
");

$pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pengaturan | Warkop Terrace</title>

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
            --red: #d68d7b;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--cream);
            min-height: 100vh;
        }

        a {
            text-decoration: none;
        }

        button,
        input,
        textarea {
            font-family: inherit;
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

        /* MAIN */

        .main {
            margin-left: 255px;
            padding: 30px 35px 45px;
            min-height: 100vh;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 35px;
            gap: 15px;
        }

        .breadcrumb {
            font-size: 11px;
            color: var(--muted);
        }

        .breadcrumb span {
            color: var(--gold-light);
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .admin-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(145deg, #c99b64, #765035);
            color: #21150e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
        }

        .admin-name {
            font-size: 12px;
            font-weight: 600;
            color: var(--cream);
        }

        .admin-role {
            font-size: 10px;
            color: var(--muted);
            margin-top: 3px;
        }

        .page-heading {
            margin-bottom: 28px;
        }

        .eyebrow {
            color: var(--gold);
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 2.5px;
            margin-bottom: 9px;
        }

        .page-heading h1 {
            font-family: 'Playfair Display', serif;
            font-size: 31px;
            font-weight: 600;
            color: var(--cream);
        }

        .page-heading p {
            font-size: 12px;
            color: var(--muted);
            margin-top: 8px;
        }

        .alert {
            padding: 13px 16px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert.success {
            background: rgba(169,187,145,.10);
            border: 1px solid rgba(169,187,145,.25);
            color: var(--green);
        }

        .alert.error {
            background: rgba(214,141,123,.10);
            border: 1px solid rgba(214,141,123,.25);
            color: var(--red);
        }

        /* LAYOUT PENGATURAN */

        .settings-layout {
            display: grid;
            grid-template-columns: 230px minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }

        .settings-nav {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 12px;
            position: sticky;
            top: 20px;
        }

        .settings-nav-title {
            color: #846a53;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.7px;
            padding: 10px 10px 13px;
        }

        .settings-nav a {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 12px 11px;
            border-radius: 8px;
            color: var(--muted);
            font-size: 11px;
            transition: .2s;
        }

        .settings-nav a i {
            width: 17px;
            text-align: center;
            font-size: 13px;
        }

        .settings-nav a.active,
        .settings-nav a:hover {
            color: var(--gold-light);
            background: rgba(201,155,100,.10);
        }

        .settings-content {
            display: flex;
            flex-direction: column;
            gap: 20px;
            min-width: 0;
        }

        .settings-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
            overflow: hidden;
        }

        .settings-card-header {
            padding: 21px 23px;
            border-bottom: 1px solid var(--border);
        }

        .settings-card-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 18px;
            color: var(--cream);
        }

        .settings-card-header p {
            color: var(--muted);
            font-size: 10px;
            margin-top: 6px;
            line-height: 1.6;
        }

        .settings-card-body {
            padding: 23px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            color: #c8b39e;
            font-size: 10px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-control {
            width: 100%;
            background: #1d130e;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 12px 13px;
            color: var(--cream);
            outline: none;
            font-size: 11px;
            transition: .2s;
        }

        .form-control:focus {
            border-color: var(--gold);
        }

        .form-control::placeholder {
            color: #806c59;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-hint {
            display: block;
            color: #8f7964;
            font-size: 9px;
            margin-top: 6px;
        }

        .save-area {
            display: flex;
            justify-content: flex-end;
            padding-top: 5px;
        }

        .btn-save {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 12px 19px;
            background: linear-gradient(110deg, #d4a875, #a8794c);
            color: #24170f;
            border: none;
            border-radius: 9px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 20px rgba(201,155,100,.18);
        }

        /* INFO SYSTEM */

        .info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            padding: 14px 0;
            border-bottom: 1px solid var(--border);
            font-size: 11px;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: var(--muted);
        }

        .info-value {
            color: var(--cream);
            font-weight: 600;
            text-align: right;
        }

        .status-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            background: var(--green);
            border-radius: 50%;
            margin-right: 6px;
        }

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

        @media(max-width: 1100px) {
            .main {
                padding: 25px 22px;
            }

            .settings-layout {
                grid-template-columns: 190px minmax(0, 1fr);
            }
        }

        @media(max-width: 850px) {
            .settings-layout {
                grid-template-columns: 1fr;
            }

            .settings-nav {
                position: static;
                display: flex;
                flex-wrap: wrap;
                gap: 5px;
            }

            .settings-nav-title {
                width: 100%;
            }

            .settings-nav a {
                flex: 1;
                min-width: 130px;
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
                margin-bottom: 25px;
            }

            .page-heading h1 {
                font-size: 26px;
            }
        }

        @media(max-width: 520px) {
            .form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .settings-card-body {
                padding: 17px;
            }

            .settings-card-header {
                padding: 18px;
            }

            .settings-nav a {
                min-width: 100%;
            }

            .admin-name {
                font-size: 10px;
            }

            .admin-role {
                font-size: 9px;
            }

            .save-area .btn-save {
                width: 100%;
                justify-content: center;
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

        <a href="laporan.php">
            <i class="fa-solid fa-chart-line"></i>
            Laporan
        </a>

        <a href="pengguna.php">
            <i class="fa-solid fa-users"></i>
            Pengguna
        </a>

        <a href="pengaturan.php" class="active">
            <i class="fa-solid fa-gear"></i>
            Pengaturan
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="quote-card">
            <i class="fa-solid fa-mug-hot"></i>
            <p>Good coffee,<br>good mood,<br>good day.</p>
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

    <div class="topbar">

        <div style="display:flex;align-items:center;gap:13px;">
            <button class="mobile-toggle" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="breadcrumb">
                Dashboard / <span>Pengaturan</span>
            </div>
        </div>

        <div class="admin-info">
            <div class="admin-avatar">
                <?= strtoupper(substr($namaAdmin, 0, 1)); ?>
            </div>

            <div>
                <div class="admin-name">
                    <?= pengaturanEscape($namaAdmin); ?>
                </div>
                <div class="admin-role">Administrator</div>
            </div>
        </div>

    </div>

    <div class="page-heading">
        <div class="eyebrow">SYSTEM PREFERENCES</div>
        <h1>Pengaturan</h1>
        <p>Atur informasi usaha dan operasional Warkop Terrace.</p>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= pengaturanEscape($flash['jenis']); ?>">
            <i class="fa-solid <?= $flash['jenis'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
            <?= pengaturanEscape($flash['pesan']); ?>
        </div>
    <?php endif; ?>

    <div class="settings-layout">

        <!-- NAVIGASI PENGATURAN -->
        <aside class="settings-nav">

            <div class="settings-nav-title">
                PREFERENSI
            </div>

            <a href="#identitas" class="active">
                <i class="fa-solid fa-store"></i>
                Identitas Usaha
            </a>

            <a href="#kontak">
                <i class="fa-solid fa-address-book"></i>
                Kontak dan Alamat
            </a>

            <a href="#operasional">
                <i class="fa-solid fa-clock"></i>
                Jam Operasional
            </a>

            <a href="#sistem">
                <i class="fa-solid fa-circle-info"></i>
                Informasi Sistem
            </a>

        </aside>

        <!-- FORM PENGATURAN -->
        <div class="settings-content">

            <form method="POST" action="pengaturan.php">

                <!-- IDENTITAS USAHA -->
                <section class="settings-card" id="identitas">

                    <div class="settings-card-header">
                        <h2>Identitas Usaha</h2>
                        <p>Informasi dasar mengenai identitas Warkop Terrace.</p>
                    </div>

                    <div class="settings-card-body">

                        <div class="form-group">
                            <label for="nama_usaha">Nama Usaha</label>

                            <input
                                type="text"
                                id="nama_usaha"
                                name="nama_usaha"
                                class="form-control"
                                value="<?= pengaturanEscape($pengaturan['nama_usaha']); ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="deskripsi_usaha">Deskripsi Usaha</label>

                            <textarea
                                id="deskripsi_usaha"
                                name="deskripsi_usaha"
                                class="form-control"
                                placeholder="Ceritakan sedikit tentang Warkop Terrace..."
                            ><?= pengaturanEscape($pengaturan['deskripsi_usaha']); ?></textarea>

                            <small class="form-hint">
                                Deskripsi singkat mengenai usaha.
                            </small>
                        </div>

                    </div>

                </section>

                <!-- KONTAK DAN ALAMAT -->
                <section class="settings-card" id="kontak">

                    <div class="settings-card-header">
                        <h2>Kontak dan Alamat</h2>
                        <p>Informasi yang dapat digunakan pelanggan untuk menghubungi usaha.</p>
                    </div>

                    <div class="settings-card-body">

                        <div class="form-grid">

                            <div class="form-group">
                                <label for="nomor_telepon">Nomor Telepon</label>

                                <input
                                    type="text"
                                    id="nomor_telepon"
                                    name="nomor_telepon"
                                    class="form-control"
                                    value="<?= pengaturanEscape($pengaturan['nomor_telepon']); ?>"
                                    placeholder="08xxxxxxxxxx"
                                    maxlength="30"
                                >
                            </div>

                            <div class="form-group">
                                <label for="email">Email</label>

                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    class="form-control"
                                    value="<?= pengaturanEscape($pengaturan['email']); ?>"
                                    placeholder="contoh@email.com"
                                    maxlength="150"
                                >
                            </div>

                            <div class="form-group full">
                                <label for="alamat">Alamat Usaha</label>

                                <textarea
                                    id="alamat"
                                    name="alamat"
                                    class="form-control"
                                    placeholder="Masukkan alamat lengkap Warkop Terrace..."
                                ><?= pengaturanEscape($pengaturan['alamat']); ?></textarea>
                            </div>

                        </div>

                    </div>

                </section>

                <!-- OPERASIONAL -->
                <section class="settings-card" id="operasional">

                    <div class="settings-card-header">
                        <h2>Jam Operasional</h2>
                        <p>Atur informasi jam buka dan tutup usaha.</p>
                    </div>

                    <div class="settings-card-body">

                        <div class="form-grid">

                            <div class="form-group">
                                <label for="jam_buka">Jam Buka</label>

                                <input
                                    type="time"
                                    id="jam_buka"
                                    name="jam_buka"
                                    class="form-control"
                                    value="<?= pengaturanEscape(substr((string)$pengaturan['jam_buka'], 0, 5)); ?>"
                                >
                            </div>

                            <div class="form-group">
                                <label for="jam_tutup">Jam Tutup</label>

                                <input
                                    type="time"
                                    id="jam_tutup"
                                    name="jam_tutup"
                                    class="form-control"
                                    value="<?= pengaturanEscape(substr((string)$pengaturan['jam_tutup'], 0, 5)); ?>"
                                >

                                <small class="form-hint">
                                    Contoh: buka pukul 14.00 dan tutup pukul 03.00.
                                </small>
                            </div>

                        </div>

                    </div>

                </section>

                <div class="save-area">
                    <button type="submit" class="btn-save">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Simpan Pengaturan
                    </button>
                </div>

            </form>

            <!-- INFORMASI SISTEM -->
            <section class="settings-card" id="sistem">

                <div class="settings-card-header">
                    <h2>Informasi Sistem</h2>
                    <p>Informasi aplikasi kasir Warkop Terrace.</p>
                </div>

                <div class="settings-card-body">

                    <div class="info-row">
                        <span class="info-label">Nama Aplikasi</span>
                        <span class="info-value">Warkop Terrace POS</span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Versi Aplikasi</span>
                        <span class="info-value">1.0.0</span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Zona Waktu</span>
                        <span class="info-value">WIB (Asia/Jakarta)</span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Status Sistem</span>
                        <span class="info-value">
                            <span class="status-dot"></span>
                            Aktif
                        </span>
                    </div>

                    <div class="info-row">
                        <span class="info-label">Tahun</span>
                        <span class="info-value"><?= date('Y'); ?></span>
                    </div>

                </div>

            </section>

        </div>

    </div>

</main>

<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
        document.getElementById('sidebarOverlay').classList.toggle('show');
    }

    document.querySelectorAll('.settings-nav a').forEach(function(link) {
        link.addEventListener('click', function() {
            document.querySelectorAll('.settings-nav a').forEach(function(item) {
                item.classList.remove('active');
            });

            this.classList.add('active');
        });
    });
</script>

</body>
</html>
