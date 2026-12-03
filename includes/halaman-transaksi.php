<?php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo->exec("SET time_zone = '+07:00'");

$userId = (int)($_SESSION['pengguna_id'] ?? 0);
$role = $_SESSION['peran'] ?? '';

if (!$userId || !in_array($role, ['admin', 'kasir'], true)) {
    http_response_code(403);
    exit('Akses ditolak.');
}

function wt_h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function wt_rp($v) {
    return 'Rp ' . number_format((float)$v, 0, ',', '.');
}

if (empty($_SESSION['csrf_wt'])) {
    $_SESSION['csrf_wt'] = bin2hex(random_bytes(32));
}

$error = '';
$flash = $_SESSION['flash_wt'] ?? null;
unset($_SESSION['flash_wt']);

function wt_active_period($pdo) {
    $stmt = $pdo->query("
        SELECT p.*, u.nama AS nama_pembuka
        FROM kontrol_operasional k
        LEFT JOIN periode_operasional p
            ON p.id = k.periode_aktif_id
        LEFT JOIN pengguna u
            ON u.id = p.dibuka_oleh
        WHERE k.id = 1
          AND p.status = 'Terbuka'
        LIMIT 1
    ");

    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/* =====================================================
   PROSES FORM
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals(
            $_SESSION['csrf_wt'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new RuntimeException('Token keamanan tidak valid.');
        }

        $action = $_POST['action'] ?? '';

        /* BUKA OPERASIONAL */
        if ($action === 'open_period') {
            $modal = filter_var(
                $_POST['modal_awal'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            if ($modal === false || $modal < 0) {
                throw new RuntimeException('Modal awal tidak valid.');
            }

            $pdo->beginTransaction();

            $control = $pdo->query("
                SELECT periode_aktif_id
                FROM kontrol_operasional
                WHERE id = 1
                FOR UPDATE
            ")->fetch(PDO::FETCH_ASSOC);

            if (!$control) {
                throw new RuntimeException(
                    'Kontrol operasional belum tersedia.'
                );
            }

            if (!empty($control['periode_aktif_id'])) {
                throw new RuntimeException(
                    'Operasional sebelumnya belum ditutup.'
                );
            }

            $stmt = $pdo->prepare("
                INSERT INTO periode_operasional
                (dibuka_oleh, modal_awal, waktu_buka, status)
                VALUES (?, ?, NOW(), 'Terbuka')
            ");

            $stmt->execute([$userId, $modal]);

            $periodeId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare("
                UPDATE kontrol_operasional
                SET periode_aktif_id = ?
                WHERE id = 1
            ");

            $stmt->execute([$periodeId]);

            $pdo->commit();

            $_SESSION['flash_wt'] = [
                'type' => 'success',
                'message' => 'Operasional berhasil dibuka.'
            ];

            header('Location: transaksi.php');
            exit;
        }

        /* CLOSING OPERASIONAL */
        if ($action === 'close_period') {
            $actual = filter_var(
                $_POST['uang_aktual'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            if ($actual === false || $actual < 0) {
                throw new RuntimeException('Uang aktual tidak valid.');
            }

            $pdo->beginTransaction();

            $control = $pdo->query("
                SELECT periode_aktif_id
                FROM kontrol_operasional
                WHERE id = 1
                FOR UPDATE
            ")->fetch(PDO::FETCH_ASSOC);

            $periodeId = (int)($control['periode_aktif_id'] ?? 0);

            if ($periodeId < 1) {
                throw new RuntimeException(
                    'Tidak ada operasional aktif.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT *
                FROM periode_operasional
                WHERE id = ?
                  AND status = 'Terbuka'
                FOR UPDATE
            ");

            $stmt->execute([$periodeId]);
            $periode = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$periode) {
                throw new RuntimeException(
                    'Periode operasional tidak ditemukan.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT
                    COALESCE(SUM(
                        CASE
                            WHEN metode_pembayaran = 'Cash'
                             AND status_pembayaran = 'Lunas'
                            THEN total ELSE 0
                        END
                    ), 0) AS total_cash,

                    COALESCE(SUM(
                        CASE
                            WHEN metode_pembayaran = 'QRIS'
                             AND status_pembayaran = 'Lunas'
                            THEN total ELSE 0
                        END
                    ), 0) AS total_qris

                FROM transaksi
                WHERE periode_id = ?
            ");

            $stmt->execute([$periodeId]);
            $total = $stmt->fetch(PDO::FETCH_ASSOC);

            $cash = (float)$total['total_cash'];
            $qris = (float)$total['total_qris'];
            $modal = (float)$periode['modal_awal'];

            // Uang fisik laci hanya modal awal + penjualan Cash.
            $expected = $modal + $cash;
            $difference = $actual - $expected;

            $stmt = $pdo->prepare("
                UPDATE periode_operasional
                SET
                    ditutup_oleh = ?,
                    total_cash = ?,
                    total_qris = ?,
                    uang_seharusnya = ?,
                    uang_aktual = ?,
                    selisih = ?,
                    waktu_tutup = NOW(),
                    status = 'Ditutup'
                WHERE id = ?
            ");

            $stmt->execute([
                $userId,
                $cash,
                $qris,
                $expected,
                $actual,
                $difference,
                $periodeId
            ]);

            $stmt = $pdo->prepare("
                UPDATE kontrol_operasional
                SET periode_aktif_id = NULL
                WHERE id = 1
            ");

            $stmt->execute();
            $pdo->commit();

            $_SESSION['flash_wt'] = [
                'type' => 'success',
                'message' => 'Closing berhasil. Selisih: ' .
                    wt_rp($difference)
            ];

            header('Location: transaksi.php');
            exit;
        }

        /* SIMPAN TRANSAKSI */
        if ($action === 'save_transaction') {
            $payment = $_POST['metode_pembayaran'] ?? '';

            if (!in_array($payment, ['Cash', 'QRIS'], true)) {
                throw new RuntimeException(
                    'Metode pembayaran tidak valid.'
                );
            }

            if (
                $payment === 'QRIS' &&
                empty($_POST['qris_confirmed'])
            ) {
                throw new RuntimeException(
                    'Konfirmasi pembayaran QRIS terlebih dahulu.'
                );
            }

            $type = $_POST['tipe_pesanan'] ?? 'Dine in';

            if (!in_array(
                $type,
                ['Dine in', 'Take away', 'Delivery'],
                true
            )) {
                $type = 'Dine in';
            }

            $ids = $_POST['produk_id'] ?? [];
            $qtys = $_POST['jumlah'] ?? [];

            if (
                !is_array($ids) ||
                !is_array($qtys) ||
                count($ids) === 0 ||
                count($ids) !== count($qtys)
            ) {
                throw new RuntimeException('Keranjang masih kosong.');
            }

            $pdo->beginTransaction();

            // Mengunci periode agar transaksi tidak bersamaan dengan closing.
            $control = $pdo->query("
                SELECT periode_aktif_id
                FROM kontrol_operasional
                WHERE id = 1
                FOR UPDATE
            ")->fetch(PDO::FETCH_ASSOC);

            $periodeId = (int)($control['periode_aktif_id'] ?? 0);

            if ($periodeId < 1) {
                throw new RuntimeException(
                    'Operasional belum dibuka atau sudah ditutup.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT *
                FROM periode_operasional
                WHERE id = ?
                  AND status = 'Terbuka'
                FOR UPDATE
            ");

            $stmt->execute([$periodeId]);

            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException(
                    'Periode operasional tidak aktif.'
                );
            }

            $items = [];
            $subtotal = 0;

            $productQuery = $pdo->prepare("
                SELECT id, nama_produk, harga, tersedia
                FROM produk
                WHERE id = ?
                LIMIT 1
            ");

            foreach ($ids as $i => $rawId) {
                $productId = filter_var(
                    $rawId,
                    FILTER_VALIDATE_INT
                );

                $qty = filter_var(
                    $qtys[$i],
                    FILTER_VALIDATE_INT
                );

                if (
                    !$productId ||
                    !$qty ||
                    $qty < 1 ||
                    $qty > 999
                ) {
                    throw new RuntimeException(
                        'Produk atau jumlah tidak valid.'
                    );
                }

                $productQuery->execute([$productId]);
                $product = $productQuery->fetch(PDO::FETCH_ASSOC);

                if (
                    !$product ||
                    (int)$product['tersedia'] !== 1
                ) {
                    throw new RuntimeException(
                        'Produk tidak tersedia.'
                    );
                }

                $lineTotal = (float)$product['harga'] * $qty;
                $subtotal += $lineTotal;

                $items[] = [
                    'id' => $productId,
                    'name' => $product['nama_produk'],
                    'price' => (float)$product['harga'],
                    'qty' => $qty,
                    'subtotal' => $lineTotal
                ];
            }

            $received = 0;
            $change = 0;

            if ($payment === 'Cash') {
                $received = filter_var(
                    $_POST['uang_diterima'] ?? null,
                    FILTER_VALIDATE_FLOAT
                );

                if ($received === false || $received < $subtotal) {
                    throw new RuntimeException(
                        'Uang pelanggan tidak mencukupi.'
                    );
                }

                $change = $received - $subtotal;
            } else {
                $received = $subtotal;
            }

            $code = 'WT-' . date('ymdHis') . '-' .
                strtoupper(bin2hex(random_bytes(2)));

            $stmt = $pdo->prepare("
                INSERT INTO transaksi (
                    kode_transaksi,
                    pengguna_id,
                    periode_id,
                    tipe_pesanan,
                    metode_pembayaran,
                    status_pembayaran,
                    subtotal,
                    total,
                    uang_diterima,
                    kembalian,
                    catatan,
                    created_at
                ) VALUES (
                    ?, ?, ?, ?, ?, 'Lunas',
                    ?, ?, ?, ?, ?, NOW()
                )
            ");

            $stmt->execute([
                $code,
                $userId,
                $periodeId,
                $type,
                $payment,
                $subtotal,
                $subtotal,
                $received,
                $change,
                trim($_POST['catatan'] ?? '') ?: null
            ]);

            $transactionId = (int)$pdo->lastInsertId();

            $detail = $pdo->prepare("
                INSERT INTO detail_transaksi (
                    transaksi_id,
                    produk_id,
                    nama_produk,
                    harga,
                    jumlah,
                    subtotal
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($items as $item) {
                $detail->execute([
                    $transactionId,
                    $item['id'],
                    $item['name'],
                    $item['price'],
                    $item['qty'],
                    $item['subtotal']
                ]);
            }

            $pdo->commit();

            header(
                'Location: transaksi.php?struk=' . $transactionId
            );
            exit;
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e instanceof PDOException
            ? 'Terjadi kesalahan database. Periksa kembali struktur tabel.'
            : $e->getMessage();
    }
}

/* =====================================================
   DATA HALAMAN
===================================================== */

$periode = wt_active_period($pdo);

$categories = $pdo->query("
    SELECT id, nama_kategori
    FROM kategori
    ORDER BY nama_kategori
")->fetchAll(PDO::FETCH_ASSOC);

$products = $pdo->query("
    SELECT
        p.id,
        p.nama_produk,
        p.harga,
        p.gambar,
        p.tersedia,
        k.nama_kategori
    FROM produk p
    LEFT JOIN kategori k ON k.id = p.kategori_id
    WHERE p.tersedia = 1
    ORDER BY p.nama_produk
")->fetchAll(PDO::FETCH_ASSOC);

$ringkasan = null;
$history = [];

if ($periode) {
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(
                CASE
                    WHEN metode_pembayaran = 'Cash'
                    AND status_pembayaran = 'Lunas'
                    THEN total ELSE 0
                END
            ), 0) AS cash,

            COALESCE(SUM(
                CASE
                    WHEN metode_pembayaran = 'QRIS'
                    AND status_pembayaran = 'Lunas'
                    THEN total ELSE 0
                END
            ), 0) AS qris,

            COUNT(*) AS jumlah
        FROM transaksi
        WHERE periode_id = ?
    ");

    $stmt->execute([$periode['id']]);
    $ringkasan = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT id, kode_transaksi, total,
               metode_pembayaran, created_at
        FROM transaksi
        WHERE periode_id = ?
        ORDER BY id DESC
        LIMIT 10
    ");

    $stmt->execute([$periode['id']]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* DATA STRUK */
$receipt = null;
$receiptItems = [];

if (isset($_GET['struk'])) {
    $receiptId = filter_var(
        $_GET['struk'],
        FILTER_VALIDATE_INT
    );

    if ($receiptId) {
        $stmt = $pdo->prepare("
            SELECT t.*, u.nama AS nama_kasir
            FROM transaksi t
            LEFT JOIN pengguna u ON u.id = t.pengguna_id
            WHERE t.id = ?
        ");

        $stmt->execute([$receiptId]);
        $receipt = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($receipt) {
            $stmt = $pdo->prepare("
                SELECT *
                FROM detail_transaksi
                WHERE transaksi_id = ?
            ");

            $stmt->execute([$receiptId]);
            $receiptItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

$dashboardUrl = $role === 'admin'
    ? 'dashboard.php'
    : '../kasir/dashboard.php';

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Transaksi | Warkop Terrace</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
:root {
    --bg:#1c130f;
    --sidebar:#160f0b;
    --panel:#291c15;
    --panel2:#33231a;
    --gold:#c99b64;
    --gold-light:#e6c397;
    --cream:#f1e4d4;
    --muted:#a99178;
    --border:rgba(218,179,132,.13);
    --green:#a9bb91;
    --red:#d98e7c;
}

* {
    box-sizing:border-box;
}

body {
    margin:0;
    background:var(--bg);
    color:var(--cream);
    font-family:'DM Sans',sans-serif;
}

/* SIDEBAR MENYESUAIKAN KATEGORI.PHP */

.sidebar {
    position:fixed;
    top:0;
    left:0;
    z-index:100;
    width:255px;
    height:100vh;
    height:100dvh;
    background:var(--sidebar);
    border-right:1px solid var(--border);
    display:flex;
    flex-direction:column;
    padding:24px 17px;
    overflow-y:auto;
    overflow-x:hidden;
    overscroll-behavior:contain;
    scrollbar-width:thin;
    scrollbar-color:#75553a #160f0b;
}

.sidebar::-webkit-scrollbar {
    width:5px;
}

.sidebar::-webkit-scrollbar-track {
    background:#160f0b;
}

.sidebar::-webkit-scrollbar-thumb {
    background:#75553a;
    border-radius:10px;
}

.sidebar::-webkit-scrollbar-thumb:hover {
    background:var(--gold);
}

.brand {
    display:flex;
    align-items:center;
    gap:12px;
    padding:0 5px 24px;
    border-bottom:1px solid var(--border);
    flex-shrink:0;
}

.brand img {
    width:57px;
    height:57px;
    object-fit:contain;
}

.brand-name {
    font-family:'Playfair Display',serif;
    font-size:19px;
    color:var(--gold-light);
}

.brand-sub {
    font-size:9px;
    letter-spacing:2px;
    color:#9d8165;
    margin-top:5px;
}

.menu-label {
    font-size:9px;
    font-weight:700;
    letter-spacing:2px;
    color:#846a53;
    margin:27px 11px 12px;
    flex-shrink:0;
}

.menu {
    display:flex;
    flex-direction:column;
    gap:6px;
    flex-shrink:0;
}

.menu a {
    display:flex;
    align-items:center;
    gap:13px;
    padding:13px 14px;
    border-radius:9px;
    color:#b6a28e;
    font-size:12px;
    text-decoration:none;
    transition:.25s;
}

.menu a i {
    width:18px;
    text-align:center;
    font-size:14px;
}

.menu a:hover {
    color:var(--gold-light);
    background:rgba(255,255,255,.05);
}

.menu a.active {
    color:#f1d3a9;
    background:linear-gradient(100deg,#61452f,#39271d);
    box-shadow:inset 3px 0 var(--gold);
}

.sidebar-bottom {
    margin-top:auto;
    padding-top:25px;
    flex-shrink:0;
}

.quote-card {
    padding:17px;
    border-radius:12px;
    border:1px solid var(--border);
    background:linear-gradient(145deg,#38271e,#241811);
    margin-bottom:15px;
}

.quote-card i {
    color:var(--gold);
    font-size:19px;
    margin-bottom:10px;
}

.quote-card p {
    font-family:'Playfair Display',serif;
    font-size:15px;
    line-height:1.5;
    color:#f0e0ce;
}

.quote-card small {
    display:block;
    color:#a88b6e;
    font-size:9px;
    letter-spacing:1.5px;
    margin-top:10px;
}

.mobile-toggle {
    display:none;
    padding:9px 12px;
    border:1px solid var(--border);
    border-radius:8px;
    color:var(--gold-light);
    background:var(--panel2);
    cursor:pointer;
    margin-bottom:18px;
}

.sidebar-overlay {
    display:none;
}

/* MAIN CONTENT */

.main {
    margin-left:255px;
    padding:28px;
    max-width:1500px;
}

.heading small {
    color:var(--gold);
    letter-spacing:2px;
    font-size:10px;
}

.heading h1 {
    font:600 30px 'Playfair Display',serif;
    margin:8px 0;
}

.heading p {
    font-size:12px;
    color:var(--muted);
    margin-bottom:23px;
}

.panel {
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:15px;
    padding:20px;
    margin-bottom:18px;
}

.panel h2 {
    font:600 19px 'Playfair Display',serif;
    margin:0 0 7px;
}

.muted {
    font-size:11px;
    color:var(--muted);
}

.alert {
    padding:12px 14px;
    border-radius:9px;
    background:rgba(217,142,124,.1);
    color:var(--red);
    font-size:12px;
    margin-bottom:15px;
}

.alert.success {
    background:rgba(169,187,145,.1);
    color:var(--green);
}

.status {
    padding:14px;
    border-radius:10px;
    background:rgba(169,187,145,.08);
    border:1px solid rgba(169,187,145,.2);
    margin:14px 0;
}

.status.closed {
    background:rgba(217,142,124,.08);
    border-color:rgba(217,142,124,.2);
}

.status b {
    font-size:12px;
}

.status p {
    font-size:11px;
    color:var(--muted);
    margin:6px 0 0;
}

.btn {
    border:0;
    border-radius:9px;
    padding:11px 15px;
    background:linear-gradient(110deg,var(--gold),var(--gold-light));
    color:#24170f;
    font-weight:700;
    font-size:11px;
    cursor:pointer;
    transition:.2s;
}

.btn:hover {
    filter:brightness(1.1);
    transform:translateY(-1px);
}

.btn.red {
    background:#7e493c;
    color:white;
}

input,
select,
textarea {
    width:100%;
    background:var(--panel2);
    border:1px solid var(--border);
    border-radius:8px;
    padding:11px;
    color:var(--cream);
    outline:none;
    font:12px 'DM Sans',sans-serif;
}

input:focus,
select:focus,
textarea:focus {
    border-color:var(--gold);
}

input::placeholder,
textarea::placeholder {
    color:#806d5b;
}

select option {
    background:#211710;
    color:var(--cream);
}

label {
    display:block;
    font-size:11px;
    color:var(--muted);
    margin:0 0 7px;
}

.field {
    margin:13px 0;
}

.summary-grid {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(150px,1fr));
    gap:10px;
}

.summary-card {
    padding:15px;
    border-radius:10px;
    background:var(--panel2);
    border:1px solid var(--border);
}

.summary-card span {
    font-size:10px;
    color:var(--muted);
}

.summary-card strong {
    display:block;
    color:var(--gold-light);
    font-size:17px;
    margin-top:8px;
}

/* PRODUK */

.menu-grid {
    display:grid;
    grid-template-columns:repeat(auto-fill,minmax(155px,1fr));
    gap:12px;
    margin-top:17px;
}

.product {
    background:var(--panel2);
    border:1px solid var(--border);
    border-radius:12px;
    overflow:hidden;
}

.product img {
    width:100%;
    height:110px;
    object-fit:cover;
    background:#211710;
}

.product-info {
    padding:11px;
}

.product-info b {
    font-size:12px;
    display:block;
}

.product-info small {
    color:var(--muted);
    font-size:10px;
}

.product-info strong {
    display:block;
    color:var(--gold-light);
    font-size:12px;
    margin:8px 0;
}

.product-info .btn {
    width:100%;
}

/* KERANJANG */

.cart-row {
    display:grid;
    grid-template-columns:1fr 85px 95px 30px;
    gap:9px;
    align-items:center;
    padding:10px 0;
    border-bottom:1px solid var(--border);
    font-size:11px;
}

.cart-row input {
    padding:8px;
}

.remove {
    background:none;
    border:0;
    color:var(--red);
    cursor:pointer;
}

.total {
    display:flex;
    justify-content:space-between;
    font-size:13px;
    padding:13px 0;
    color:var(--muted);
}

.total b {
    font-size:20px;
    color:var(--gold-light);
}

/* QRIS */

.qris-box {
    display:none;
    text-align:center;
    background:white;
    border-radius:12px;
    padding:14px;
    margin-top:12px;
}

.qris-box img {
    max-width:230px;
    width:100%;
    height:auto;
}

.qris-box p {
    color:#333;
    font-size:11px;
}

/* TABEL */

.table-wrap {
    overflow-x:auto;
}

table {
    width:100%;
    border-collapse:collapse;
    min-width:540px;
}

th,td {
    text-align:left;
    padding:11px 9px;
    border-bottom:1px solid var(--border);
    font-size:10px;
}

th {
    color:var(--muted);
    font-size:9px;
    letter-spacing:1px;
}

.table-wrap a {
    color:var(--gold-light);
    text-decoration:none;
}

/* STRUK */

.receipt {
    max-width:80mm;
    width:80mm;
    margin:25px auto;
    background:white;
    color:#111;
    padding:3mm;
    font-family:Arial,sans-serif;
}

.receipt img {
    width:65px;
    height:65px;
    object-fit:contain;
    display:block;
    margin:auto;
}

.receipt h2,
.receipt p {
    text-align:center;
}

.receipt h2 {
    font-size:17px;
    margin:6px 0;
}

.receipt p {
    font-size:10px;
    margin:3px;
}

.receipt table {
    min-width:0;
}

.receipt td {
    color:#111;
    border-bottom:1px dashed #aaa;
    padding:7px 2px;
    font-size:10px;
}

.receipt .sum {
    text-align:right;
    font-weight:bold;
    font-size:12px;
    margin-top:10px;
}

/* RESPONSIVE */

@media(max-width:1150px) {
    .main {
        padding:24px;
    }
}

@media(max-width:760px) {
    .sidebar {
        transform:translateX(-100%);
        transition:transform .3s ease;
    }

    .sidebar.open {
        transform:translateX(0);
    }

    .sidebar-overlay.show {
        display:block;
        position:fixed;
        inset:0;
        z-index:90;
        background:rgba(0,0,0,.65);
    }

    .main {
        margin-left:0;
        padding:18px 14px 30px;
        width:100%;
    }

    .mobile-toggle {
        display:block;
    }

    .menu-grid {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    .cart-row {
        grid-template-columns:1fr 65px 75px 25px;
    }
}

/* CETAK */

@media print {
    body {
        background:white;
    }

    .sidebar,
    .main,
    .no-print {
        display:none !important;
    }

    .receipt {
        display:block !important;
        margin:0 auto;
        width:80mm;
        max-width:80mm;
        padding:3mm;
    }
}
</style>
</head>

<body>

<?php if ($receipt): ?>

<section class="receipt">

    <img src="../assets/images/logo-warkop-terrace.png" alt="Logo">

    <h2>WARKOP TERRACE</h2>
    <p>COFFEE & EATERY</p>

    <hr>

    <p><?=wt_h($receipt['kode_transaksi'])?></p>

    <p>
        <?=date('d/m/Y H:i', strtotime($receipt['created_at']))?>
        WIB
    </p>

    <p>Kasir: <?=wt_h($receipt['nama_kasir'] ?? '-')?></p>

    <p><?=wt_h($receipt['tipe_pesanan'])?></p>

    <hr>

    <table>
        <tbody>
        <?php foreach ($receiptItems as $item): ?>
            <tr>
                <td>
                    <?=wt_h($item['nama_produk'])?><br>
                    <?=wt_rp($item['harga'])?> x
                    <?= (int)$item['jumlah'] ?>
                </td>

                <td style="text-align:right">
                    <?=wt_rp($item['subtotal'])?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="sum">
        TOTAL: <?=wt_rp($receipt['total'])?>
    </div>

    <p style="text-align:left">
        Pembayaran: <?=wt_h($receipt['metode_pembayaran'])?>
    </p>

    <?php if ($receipt['metode_pembayaran'] === 'Cash'): ?>
        <p style="text-align:left">
            Diterima: <?=wt_rp($receipt['uang_diterima'])?>
        </p>

        <p style="text-align:left">
            Kembalian: <?=wt_rp($receipt['kembalian'])?>
        </p>
    <?php else: ?>
        <p style="text-align:left">Status QRIS: Lunas</p>
    <?php endif; ?>

    <hr>

    <p>Terima kasih telah berkunjung!</p>

    <button class="btn no-print"
            onclick="window.print()"
            style="width:100%;margin-top:15px">
        Cetak Struk 80 mm
    </button>

</section>

<?php else: ?>

<div class="sidebar-overlay"
     id="sidebarOverlay"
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

        <a href="<?=wt_h($dashboardUrl)?>">
            <i class="fa-solid fa-house"></i>
            Dashboard
        </a>

        <a href="transaksi.php" class="active">
            <i class="fa-solid fa-receipt"></i>
            Transaksi
        </a>

        <?php if ($role === 'admin'): ?>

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

        <?php endif; ?>

    </nav>

    <?php if ($role === 'admin'): ?>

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

    <?php endif; ?>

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

<main class="main">

    <button type="button"
            class="mobile-toggle"
            onclick="toggleSidebar()">

        <i class="fa-solid fa-bars"></i>
        Menu

    </button>

    <header class="heading">

        <small>POINT OF SALE</small>

        <h1>Transaksi</h1>

        <p>Kelola pesanan dan pembayaran Warkop Terrace.</p>

    </header>

    <?php if ($flash): ?>
        <div class="alert success">
            <?=wt_h($flash['message'])?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert">
            <?=wt_h($error)?>
        </div>
    <?php endif; ?>


    <!-- OPERASIONAL KASIR -->

    <section class="panel">

        <h2>Operasional Kasir</h2>

        <?php if ($periode): ?>

            <div class="status">

                <b>
                    <i class="fa-solid fa-circle-check"></i>
                    Operasional sedang berjalan
                </b>

                <p>
                    Periode #<?= (int)$periode['id'] ?>
                    · Dibuka
                    <?=date('d/m/Y H:i', strtotime($periode['waktu_buka']))?>
                    WIB
                    oleh <?=wt_h($periode['nama_pembuka'] ?? '-')?>
                </p>

                <p>
                    Pergantian tanggal pukul 00.00 tidak membuat laporan baru.
                    Semua transaksi tetap masuk ke periode ini sampai closing dilakukan.
                </p>

            </div>

            <div class="summary-grid">

                <div class="summary-card">
                    <span>Modal Awal</span>
                    <strong><?=wt_rp($periode['modal_awal'])?></strong>
                </div>

                <div class="summary-card">
                    <span>Total Penjualan Cash</span>
                    <strong><?=wt_rp($ringkasan['cash'])?></strong>
                </div>

                <div class="summary-card">
                    <span>Total Penjualan QRIS</span>
                    <strong><?=wt_rp($ringkasan['qris'])?></strong>
                </div>

                <div class="summary-card">
                    <span>Jumlah Transaksi</span>
                    <strong><?= (int)$ringkasan['jumlah'] ?></strong>
                </div>

                <div class="summary-card">
                    <span>Uang Cash Seharusnya</span>
                    <strong>
                        <?=wt_rp(
                            (float)$periode['modal_awal']
                            + (float)$ringkasan['cash']
                        )?>
                    </strong>
                </div>

            </div>

            <form method="POST"
                  onsubmit="return confirm('Yakin ingin melakukan closing operasional?')">

                <input type="hidden"
                       name="csrf_token"
                       value="<?=wt_h($_SESSION['csrf_wt'])?>">

                <input type="hidden"
                       name="action"
                       value="close_period">

                <div class="field">

                    <label>Uang Cash Aktual di Laci (Rp)</label>

                    <input type="number"
                           name="uang_aktual"
                           min="0"
                           step="1"
                           required
                           placeholder="Masukkan hasil hitung uang fisik">

                </div>

                <button class="btn red" type="submit">
                    <i class="fa-solid fa-lock"></i>
                    Closing Operasional
                </button>

            </form>

        <?php else: ?>

            <div class="status closed">

                <b>
                    <i class="fa-solid fa-lock"></i>
                    Operasional belum dibuka
                </b>

                <p>
                    Buka operasional sebelum menerima transaksi.
                    Periode akan berakhir saat closing dilakukan.
                </p>

            </div>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?=wt_h($_SESSION['csrf_wt'])?>">

                <input type="hidden"
                       name="action"
                       value="open_period">

                <div class="field">

                    <label>Modal Awal Kasir (Rp)</label>

                    <input type="number"
                           name="modal_awal"
                           min="0"
                           step="1"
                           required
                           placeholder="Contoh: 200000">

                </div>

                <button class="btn" type="submit">
                    <i class="fa-solid fa-lock-open"></i>
                    Buka Operasional
                </button>

            </form>

        <?php endif; ?>

    </section>


    <?php if ($periode): ?>

    <!-- FORM TRANSAKSI -->

    <form method="POST" id="transactionForm">

        <input type="hidden"
               name="csrf_token"
               value="<?=wt_h($_SESSION['csrf_wt'])?>">

        <input type="hidden"
               name="action"
               value="save_transaction">


        <!-- PILIH MENU -->

        <section class="panel">

            <h2>Pilih Menu</h2>

            <p class="muted">
                Pilih produk terlebih dahulu. Keranjang berada di bawah menu.
            </p>

            <div class="field">

                <label>Filter Kategori</label>

                <select id="categoryFilter">

                    <option value="">Semua Kategori</option>

                    <?php foreach ($categories as $cat): ?>

                        <option value="<?=wt_h($cat['nama_kategori'])?>">
                            <?=wt_h($cat['nama_kategori'])?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="menu-grid">

                <?php foreach ($products as $product): ?>

                    <article class="product"
                        data-category="<?=wt_h($product['nama_kategori'] ?? '')?>"
                        data-id="<?=$product['id']?>"
                        data-name="<?=wt_h($product['nama_produk'])?>"
                        data-price="<?=$product['harga']?>">

                        <?php if (!empty($product['gambar'])): ?>

                            <img
                                src="../<?=wt_h(ltrim($product['gambar'], '/'))?>"
                                alt="<?=wt_h($product['nama_produk'])?>"
                                onerror="this.style.display='none'">

                        <?php else: ?>

                            <div style="height:110px;background:#211710;display:grid;place-items:center">
                                <i class="fa-solid fa-mug-hot fa-2x"></i>
                            </div>

                        <?php endif; ?>

                        <div class="product-info">

                            <b><?=wt_h($product['nama_produk'])?></b>

                            <small>
                                <?=wt_h($product['nama_kategori'] ?? 'Tanpa kategori')?>
                            </small>

                            <strong><?=wt_rp($product['harga'])?></strong>

                            <button class="btn"
                                    type="button"
                                    onclick="addProduct(this)">
                                Tambah
                            </button>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>


        <!-- KERANJANG -->

        <section class="panel">

            <h2>Keranjang Pesanan</h2>

            <p class="muted">
                Atur jumlah produk sebelum menyimpan transaksi.
            </p>

            <div id="cart">
                <p class="muted">Belum ada produk dipilih.</p>
            </div>

            <div class="total">

                <span>Total Pembayaran</span>

                <b id="grandTotal">Rp 0</b>

            </div>

            <div class="field">

                <label>Tipe Pesanan</label>

                <select name="tipe_pesanan">
                    <option value="Dine in">Dine in</option>
                    <option value="Take away">Take away</option>
                    <option value="Delivery">Delivery</option>
                </select>

            </div>

            <div class="field">

                <label>Metode Pembayaran</label>

                <select name="metode_pembayaran" id="paymentMethod">
                    <option value="Cash">Cash</option>
                    <option value="QRIS">QRIS</option>
                </select>

            </div>

            <div class="field" id="cashField">

                <label>Uang Diterima (Rp)</label>

                <input type="number"
                       name="uang_diterima"
                       id="cashReceived"
                       min="0"
                       step="1"
                       placeholder="Masukkan uang dari pelanggan">

            </div>

            <!-- QRIS -->

            <div class="qris-box" id="qrisBox">

                <img
                    src="../assets/images/qris-warkop-terrace.jpg"
                    alt="QRIS Warkop Terrace">

                <p>
                    Pastikan pembayaran sudah masuk ke aplikasi merchant.
                </p>

                <label style="color:#333">

                    <input type="checkbox"
                           name="qris_confirmed"
                           value="1"
                           style="width:auto">

                    Pembayaran QRIS sudah diterima.

                </label>

            </div>

            <div class="field">

                <label>Catatan (Opsional)</label>

                <textarea name="catatan"
                          rows="2"
                          placeholder="Catatan pesanan"></textarea>

            </div>

            <button class="btn"
                    type="submit"
                    style="width:100%;margin-top:10px">

                <i class="fa-solid fa-check"></i>
                Simpan Transaksi

            </button>

        </section>

    </form>


    <!-- RIWAYAT TRANSAKSI -->

    <section class="panel">

        <h2>Transaksi Terbaru Periode Ini</h2>

        <?php if (!$history): ?>

            <p class="muted">Belum ada transaksi.</p>

        <?php else: ?>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>KODE</th>
                            <th>WAKTU</th>
                            <th>PEMBAYARAN</th>
                            <th>TOTAL</th>
                            <th>STRUK</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($history as $item): ?>

                            <tr>

                                <td>
                                    <?=wt_h($item['kode_transaksi'])?>
                                </td>

                                <td>
                                    <?=date('d/m H:i', strtotime($item['created_at']))?>
                                </td>

                                <td>
                                    <?=wt_h($item['metode_pembayaran'])?>
                                </td>

                                <td>
                                    <?=wt_rp($item['total'])?>
                                </td>

                                <td>
                                    <a href="transaksi.php?struk=<?=(int)$item['id']?>">
                                        Cetak
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

    <?php endif; ?>

</main>

<?php endif; ?>


<script>

/* SIDEBAR MOBILE */

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}


/* KERANJANG */

const cartItems = new Map();

function money(value) {
    return 'Rp ' + Number(value).toLocaleString('id-ID');
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function(char) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char];
    });
}

function addProduct(button) {
    const card = button.closest('.product');
    const id = card.dataset.id;

    if (cartItems.has(id)) {
        cartItems.get(id).qty++;
    } else {
        cartItems.set(id, {
            id:id,
            name:card.dataset.name,
            price:Number(card.dataset.price),
            qty:1
        });
    }

    renderCart();
}

function renderCart() {
    const cart = document.getElementById('cart');

    if (!cart) return;

    if (cartItems.size === 0) {
        cart.innerHTML =
            '<p class="muted">Belum ada produk dipilih.</p>';

        document.getElementById('grandTotal').textContent = money(0);
        return;
    }

    let total = 0;
    let html = '';

    cartItems.forEach(item => {
        const subtotal = item.price * item.qty;
        total += subtotal;

        html += `
            <div class="cart-row">

                <div>
                    <b>${escapeHtml(item.name)}</b>
                    <br>
                    <small>${money(item.price)}</small>

                    <input type="hidden"
                           name="produk_id[]"
                           value="${item.id}">
                </div>

                <input type="number"
                       name="jumlah[]"
                       min="1"
                       max="999"
                       value="${item.qty}"
                       onchange="changeQty('${item.id}',this.value)">

                <b>${money(subtotal)}</b>

                <button type="button"
                        class="remove"
                        onclick="removeItem('${item.id}')">
                    <i class="fa-solid fa-trash"></i>
                </button>

            </div>
        `;
    });

    cart.innerHTML = html;
    document.getElementById('grandTotal').textContent = money(total);
}

function changeQty(id, value) {
    const qty = Math.max(
        1,
        Math.min(999, parseInt(value) || 1)
    );

    cartItems.get(id).qty = qty;
    renderCart();
}

function removeItem(id) {
    cartItems.delete(id);
    renderCart();
}


/* FILTER KATEGORI */

const categoryFilter = document.getElementById('categoryFilter');

if (categoryFilter) {
    categoryFilter.addEventListener('change', function() {
        document.querySelectorAll('.product').forEach(product => {
            product.style.display =
                !this.value ||
                product.dataset.category === this.value
                ? ''
                : 'none';
        });
    });
}


/* METODE PEMBAYARAN */

const paymentMethod = document.getElementById('paymentMethod');

function updatePayment() {
    if (!paymentMethod) return;

    const isQris = paymentMethod.value === 'QRIS';

    document.getElementById('qrisBox').style.display =
        isQris ? 'block' : 'none';

    document.getElementById('cashField').style.display =
        isQris ? 'none' : 'block';

    document.getElementById('cashReceived').required =
        !isQris;
}

if (paymentMethod) {
    paymentMethod.addEventListener('change', updatePayment);
    updatePayment();
}


/* VALIDASI TRANSAKSI */

const form = document.getElementById('transactionForm');

if (form) {
    form.addEventListener('submit', function(event) {

        if (cartItems.size === 0) {
            event.preventDefault();
            alert('Keranjang masih kosong.');
            return;
        }

        if (
            paymentMethod.value === 'QRIS' &&
            !form.querySelector('[name="qris_confirmed"]').checked
        ) {
            event.preventDefault();
            alert('Konfirmasi pembayaran QRIS terlebih dahulu.');
        }

    });
}

</script>

</body>
</html>