
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

$namaAdmin = $_SESSION['nama'] ?? 'Admin';

/* =====================================================
   FUNGSI
===================================================== */

function kategoriAman($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_kategori'])) {
    $_SESSION['csrf_kategori'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_kategori'];

/* =====================================================
   FLASH MESSAGE
===================================================== */

$pesanSukses = $_SESSION['flash_kategori_sukses'] ?? '';
unset($_SESSION['flash_kategori_sukses']);

$pesanError = '';
$bukaModal = false;

$formData = [
    'id' => '',
    'nama_kategori' => '',
    'deskripsi' => ''
];

/* =====================================================
   PROSES TAMBAH, EDIT, DAN HAPUS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {

        $pesanError = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } elseif ($aksi === 'simpan') {

        $bukaModal = true;

        $id = trim($_POST['id'] ?? '');
        $namaKategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        $formData = [
            'id' => $id,
            'nama_kategori' => $namaKategori,
            'deskripsi' => $deskripsi
        ];

        if ($namaKategori === '') {

            $pesanError = 'Nama kategori wajib diisi.';

        } elseif (mb_strlen($namaKategori) > 100) {

            $pesanError = 'Nama kategori maksimal 100 karakter.';

        } else {

            try {

                // Cek nama kategori agar tidak duplikat
                if ($id !== '') {

                    if (!ctype_digit($id) || (int)$id < 1) {
                        throw new Exception('ID kategori tidak valid.');
                    }

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM kategori
                        WHERE nama_kategori = ?
                        AND id != ?
                    ");

                    $stmt->execute([$namaKategori, $id]);

                } else {

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM kategori
                        WHERE nama_kategori = ?
                    ");

                    $stmt->execute([$namaKategori]);
                }

                if ($stmt->fetch()) {
                    throw new Exception('Nama kategori sudah digunakan.');
                }

                // EDIT KATEGORI
                if ($id !== '') {

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM kategori
                        WHERE id = ?
                    ");

                    $stmt->execute([$id]);

                    if (!$stmt->fetch()) {
                        throw new Exception('Kategori tidak ditemukan.');
                    }

                    $stmt = $pdo->prepare("
                        UPDATE kategori
                        SET
                            nama_kategori = ?,
                            deskripsi = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $namaKategori,
                        $deskripsi !== '' ? $deskripsi : null,
                        $id
                    ]);

                    $_SESSION['flash_kategori_sukses'] =
                        'Kategori berhasil diperbarui.';

                }

                // TAMBAH KATEGORI
                else {

                    $stmt = $pdo->prepare("
                        INSERT INTO kategori
                        (nama_kategori, deskripsi)
                        VALUES (?, ?)
                    ");

                    $stmt->execute([
                        $namaKategori,
                        $deskripsi !== '' ? $deskripsi : null
                    ]);

                    $_SESSION['flash_kategori_sukses'] =
                        'Kategori baru berhasil ditambahkan.';
                }

                header('Location: kategori.php');
                exit;

            } catch (PDOException $e) {

                $pesanError = 'Terjadi kesalahan saat menyimpan kategori.';

            } catch (Exception $e) {

                $pesanError = $e->getMessage();

            }
        }

    } elseif ($aksi === 'hapus') {

        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

        if (!$id || $id < 1) {

            $pesanError = 'ID kategori tidak valid.';

        } else {

            try {

                $stmt = $pdo->prepare("
                    SELECT nama_kategori
                    FROM kategori
                    WHERE id = ?
                ");

                $stmt->execute([$id]);

                $kategori = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$kategori) {

                    $pesanError = 'Kategori tidak ditemukan.';

                } else {

                    $stmt = $pdo->prepare("
                        DELETE FROM kategori
                        WHERE id = ?
                    ");

                    $stmt->execute([$id]);

                    $_SESSION['flash_kategori_sukses'] =
                        'Kategori berhasil dihapus. Produk terkait tetap tersimpan.';

                    header('Location: kategori.php');
                    exit;
                }

            } catch (PDOException $e) {

                $pesanError = 'Kategori gagal dihapus. Silakan coba kembali.';

            }
        }
    }
}

/* =====================================================
   MODE EDIT
===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {

    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM kategori
            WHERE id = ?
        ");

        $stmt->execute([$editId]);

        $kategoriEdit = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($kategoriEdit) {

            $formData = $kategoriEdit;
            $bukaModal = true;

        } else {

            $pesanError = 'Kategori tidak ditemukan.';
        }
    }
}

/* =====================================================
   PENCARIAN
===================================================== */

$cari = trim($_GET['cari'] ?? '');

$sql = "
    SELECT
        k.id,
        k.nama_kategori,
        k.deskripsi,
        k.created_at,
        COUNT(p.id) AS jumlah_produk
    FROM kategori k
    LEFT JOIN produk p ON p.kategori_id = k.id
    WHERE 1=1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND k.nama_kategori LIKE ?";
    $params[] = '%' . $cari . '%';
}

$sql .= "
    GROUP BY
        k.id,
        k.nama_kategori,
        k.deskripsi,
        k.created_at
    ORDER BY k.nama_kategori ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$kategoriList = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   STATISTIK
===================================================== */

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM kategori
");

$totalKategori = (int)$stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM produk
");

$totalProduk = (int)$stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(DISTINCT kategori_id)
    FROM produk
    WHERE kategori_id IS NOT NULL
");

$kategoriTerpakai = (int)$stmt->fetchColumn();

$kategoriBelumDipakai = max(0, $totalKategori - $kategoriTerpakai);

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Kategori | Warkop Terrace</title>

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

button, input, textarea {
    font-family: inherit;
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

/* ================= PAGE HEADING ================= */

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

.btn-primary {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    padding: 13px 19px;
    border: none;
    border-radius: 9px;
    background: linear-gradient(110deg, #d3a66f, #a87948);
    color: #21150f;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: .25s;
    white-space: nowrap;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(201,155,100,.18);
}

/* ================= STATISTIK ================= */

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 27px;
}

.stat-card {
    padding: 19px 21px;
    border-radius: 13px;
    border: 1px solid var(--border);
    background: linear-gradient(145deg, #35241b, #291c15);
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

/* ================= TOOLBAR ================= */

.toolbar {
    padding: 17px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: linear-gradient(145deg, #302119, #281b14);
    margin-bottom: 24px;
}

.toolbar form {
    display: flex;
    gap: 10px;
}

.search-box {
    position: relative;
    flex: 1;
}

.search-box i {
    position: absolute;
    top: 50%;
    left: 14px;
    transform: translateY(-50%);
    color: #9f8469;
    font-size: 12px;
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

.search-box .control {
    padding-left: 36px;
}

.control:focus {
    border-color: var(--gold);
    box-shadow: 0 0 0 3px rgba(201,155,100,.08);
}

.control::placeholder {
    color: #8d7762;
}

.control option {
    background: #211610;
    color: #ead8c4;
}

.btn-search,
.btn-reset {
    min-height: 42px;
    padding: 0 17px;
    border-radius: 8px;
    border: 1px solid var(--border);
    cursor: pointer;
    font-size: 10px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
}

.btn-search {
    background: #65472f;
    color: #f4dfc5;
}

.btn-search:hover {
    background: #805b3b;
}

.btn-reset {
    background: transparent;
    color: #bca58e;
}

.btn-reset:hover {
    background: rgba(255,255,255,.05);
    color: var(--gold-light);
}

/* ================= CATEGORY GRID ================= */

.section-head {
    display: flex;
    justify-content: space-between;
    align-items: end;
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

.result-count {
    color: var(--gold-light);
    font-size: 10px;
}

.category-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
}

.category-card {
    position: relative;
    min-width: 0;
    padding: 21px;
    border-radius: 14px;
    border: 1px solid var(--border);
    background: linear-gradient(145deg, #35241b, #261a13);
    transition: .25s;
    overflow: hidden;
}

.category-card:hover {
    transform: translateY(-4px);
    border-color: rgba(201,155,100,.4);
    box-shadow: 0 12px 30px rgba(0,0,0,.14);
}

.category-card::after {
    content: "";
    position: absolute;
    width: 130px;
    height: 130px;
    right: -55px;
    bottom: -65px;
    border-radius: 50%;
    background: rgba(201,155,100,.06);
    pointer-events: none;
}

.category-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    position: relative;
    z-index: 1;
}

.category-icon {
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: rgba(201,155,100,.14);
    color: var(--gold-light);
    font-size: 19px;
}

.category-actions {
    display: flex;
    gap: 7px;
}

.action-btn {
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #3a281e;
    color: #d6b58d;
    cursor: pointer;
    transition: .2s;
    font-size: 11px;
}

.action-btn:hover {
    background: #60432e;
    color: white;
}

.action-btn.delete:hover {
    background: #6a342c;
    border-color: #9d5548;
}

.category-name {
    position: relative;
    z-index: 1;
    margin-top: 20px;
    color: #f3e4d2;
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 500;
    overflow-wrap: anywhere;
}

.category-description {
    position: relative;
    z-index: 1;
    color: #a99178;
    font-size: 10px;
    line-height: 1.7;
    min-height: 35px;
    margin-top: 8px;
    overflow-wrap: anywhere;
}

.category-footer {
    position: relative;
    z-index: 1;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    border-top: 1px solid var(--border);
    padding-top: 15px;
    margin-top: 17px;
}

.product-count {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #d6b58d;
    font-size: 10px;
}

.product-count i {
    color: var(--gold);
}

.category-date {
    color: #8f7862;
    font-size: 9px;
}

/* ================= EMPTY STATE ================= */

.empty-state {
    padding: 65px 20px;
    text-align: center;
    border: 1px dashed rgba(218,179,132,.22);
    border-radius: 14px;
    background: rgba(48,33,25,.5);
}

.empty-icon {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    background: rgba(201,155,100,.12);
    color: var(--gold-light);
    display: grid;
    place-items: center;
    margin: 0 auto 17px;
    font-size: 23px;
}

.empty-state h3 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 500;
    color: #f0dfcc;
}

.empty-state p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 8px;
}

/* ================= ALERT ================= */

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 11px;
}

.alert.success {
    background: rgba(92,122,70,.15);
    border: 1px solid rgba(169,187,145,.25);
    color: #c4d5ac;
}

.alert.error {
    background: rgba(153,65,52,.15);
    border: 1px solid rgba(214,141,123,.25);
    color: #e8ad9e;
}

/* ================= MODAL ================= */

.modal {
    position: fixed;
    inset: 0;
    z-index: 200;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(0,0,0,.72);
    backdrop-filter: blur(5px);
}

.modal.show {
    display: flex;
}

.modal-content {
    width: 100%;
    max-width: 550px;
    max-height: 90vh;
    overflow-y: auto;
    border-radius: 15px;
    border: 1px solid rgba(218,179,132,.2);
    background: linear-gradient(145deg, #35241b, #211610);
    box-shadow: 0 25px 70px rgba(0,0,0,.45);
    animation: modalMasuk .25s ease;
}

@keyframes modalMasuk {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    padding: 22px 25px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    font-weight: 500;
    color: #f1e1cf;
}

.modal-header p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

.close-modal {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #2a1b13;
    color: #c9a984;
    cursor: pointer;
}

.close-modal:hover {
    background: #523729;
    color: white;
}

.modal-body {
    padding: 24px 25px;
}

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    color: #d5bea3;
    font-size: 10px;
    font-weight: 600;
    margin-bottom: 8px;
}

.form-group label span {
    color: var(--red);
}

.form-group textarea {
    min-height: 115px;
    resize: vertical;
    line-height: 1.6;
}

.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding-top: 20px;
    margin-top: 20px;
    border-top: 1px solid var(--border);
}

.btn-cancel {
    padding: 12px 17px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: transparent;
    color: #c5ad94;
    font-size: 10px;
    cursor: pointer;
}

.btn-cancel:hover {
    background: rgba(255,255,255,.05);
}

.btn-save {
    padding: 12px 19px;
    border: none;
    border-radius: 8px;
    background: linear-gradient(110deg, #d3a66f, #a87948);
    color: #21150f;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.btn-save:hover {
    filter: brightness(1.1);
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
    .category-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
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

    .stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .toolbar form {
        flex-direction: column;
    }

    .category-grid {
        grid-template-columns: 1fr;
    }

    .section-head {
        align-items: flex-start;
        flex-direction: column;
        gap: 8px;
    }
}

</style>
</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay"
     onclick="toggleSidebar()"></div>

<!-- =================================================
     SIDEBAR
================================================== -->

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

        <a href="kategori.php" class="active">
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

<!-- =================================================
     MAIN CONTENT
================================================== -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div style="display:flex;align-items:center;gap:13px">

            <button class="mobile-toggle" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="breadcrumb">
                Warkop Terrace / <span>Kategori</span>
            </div>

        </div>

        <div class="top-right">

            <div class="date-pill">
                <i class="fa-regular fa-calendar"></i>
                <?= date('d F Y') ?>
            </div>

            <div class="profile">

                <div class="avatar">
                    <?= kategoriAman(strtoupper(substr($namaAdmin, 0, 1))) ?>
                </div>

                <div>
                    <div class="profile-name">
                        <?= kategoriAman($namaAdmin) ?>
                    </div>

                    <div class="profile-role">
                        Administrator
                    </div>
                </div>

            </div>

        </div>

    </header>

    <!-- PAGE HEADING -->

    <section class="page-heading">

        <div>

            <div class="heading-kicker">
                WARKOP TERRACE MANAGEMENT
            </div>

            <h1>Categories</h1>

            <p>
                Atur dan kelompokkan berbagai menu
                agar pengelolaan produk lebih mudah.
            </p>

        </div>

        <button class="btn-primary" onclick="bukaTambah()">
            <i class="fa-solid fa-plus"></i>
            Tambah Kategori
        </button>

    </section>

    <!-- ALERT -->

    <?php if ($pesanSukses): ?>

        <div class="alert success">
            <i class="fa-solid fa-circle-check"></i>
            <?= kategoriAman($pesanSukses) ?>
        </div>

    <?php endif; ?>

    <?php if ($pesanError): ?>

        <div class="alert error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= kategoriAman($pesanError) ?>
        </div>

    <?php endif; ?>

    <!-- STATISTIK -->

    <section class="stats">

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-layer-group"></i>
            </div>

            <div>
                <div class="stat-label">Total Kategori</div>

                <div class="stat-value">
                    <?= number_format($totalKategori, 0, ',', '.') ?>
                </div>
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-mug-hot"></i>
            </div>

            <div>
                <div class="stat-label">Kategori Digunakan</div>

                <div class="stat-value">
                    <?= number_format($kategoriTerpakai, 0, ',', '.') ?>
                </div>
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-box-open"></i>
            </div>

            <div>
                <div class="stat-label">Total Produk</div>

                <div class="stat-value">
                    <?= number_format($totalProduk, 0, ',', '.') ?>
                </div>
            </div>

        </div>

    </section>

    <!-- PENCARIAN -->

    <section class="toolbar">

        <form action="kategori.php" method="GET">

            <div class="search-box">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input
                    type="text"
                    name="cari"
                    class="control"
                    placeholder="Cari nama kategori..."
                    value="<?= kategoriAman($cari) ?>"
                >

            </div>

            <button type="submit" class="btn-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                Cari Kategori
            </button>

            <a href="kategori.php" class="btn-reset">
                <i class="fa-solid fa-rotate-left"></i>
                Reset
            </a>

        </form>

    </section>

    <!-- DAFTAR KATEGORI -->

    <section>

        <div class="section-head">

            <div>
                <h2>Category Collection</h2>

                <p>
                    Daftar kategori menu Warkop Terrace
                </p>
            </div>

            <div class="result-count">
                <?= count($kategoriList) ?> kategori ditemukan
            </div>

        </div>

        <?php if (count($kategoriList) > 0): ?>

            <div class="category-grid">

                <?php foreach ($kategoriList as $kategori): ?>

                    <article class="category-card">

                        <div class="category-top">

                            <div class="category-icon">
                                <i class="fa-solid fa-layer-group"></i>
                            </div>

                            <div class="category-actions">

                                <a
                                    href="kategori.php?edit=<?= (int)$kategori['id'] ?>"
                                    class="action-btn"
                                    title="Edit Kategori"
                                >
                                    <i class="fa-solid fa-pen"></i>
                                </a>

                                <form
                                    action="kategori.php"
                                    method="POST"
                                    onsubmit="return confirm('Yakin ingin menghapus kategori <?= kategoriAman($kategori['nama_kategori']) ?>? Produk terkait tidak akan ikut terhapus.')"
                                >

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="hapus"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$kategori['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= kategoriAman($csrfToken) ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="action-btn delete"
                                        title="Hapus Kategori"
                                    >
                                        <i class="fa-solid fa-trash"></i>
                                    </button>

                                </form>

                            </div>

                        </div>

                        <h3 class="category-name">
                            <?= kategoriAman($kategori['nama_kategori']) ?>
                        </h3>

                        <p class="category-description">
                            <?= kategoriAman(
                                $kategori['deskripsi'] ?: 'Belum ada deskripsi kategori.'
                            ) ?>
                        </p>

                        <div class="category-footer">

                            <div class="product-count">
                                <i class="fa-solid fa-mug-hot"></i>

                                <?= (int)$kategori['jumlah_produk'] ?> Produk
                            </div>

                            <div class="category-date">

                                <?= !empty($kategori['created_at'])
                                    ? date('d M Y', strtotime($kategori['created_at']))
                                    : '-' ?>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-layer-group"></i>
                </div>

                <h3>Belum Ada Kategori</h3>

                <p>
                    Tambahkan kategori pertama untuk mengelompokkan
                    produk Warkop Terrace.
                </p>

            </div>

        <?php endif; ?>

    </section>

</main>

<!-- =================================================
     MODAL TAMBAH / EDIT KATEGORI
================================================== -->

<div class="modal <?= $bukaModal ? 'show' : '' ?>" id="kategoriModal">

    <div class="modal-content">

        <div class="modal-header">

            <div>

                <h2>
                    <?= !empty($formData['id'])
                        ? 'Edit Category'
                        : 'Add New Category' ?>
                </h2>

                <p>
                    Lengkapi informasi kategori menu.
                </p>

            </div>

            <button
                type="button"
                class="close-modal"
                onclick="tutupModal()"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <div class="modal-body">

            <form action="kategori.php" method="POST">

                <input type="hidden" name="aksi" value="simpan">

                <input
                    type="hidden"
                    name="id"
                    value="<?= kategoriAman($formData['id'] ?? '') ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= kategoriAman($csrfToken) ?>"
                >

                <div class="form-group">

                    <label>
                        Nama Kategori <span>*</span>
                    </label>

                    <input
                        type="text"
                        name="nama_kategori"
                        class="control"
                        placeholder="Contoh: Coffee"
                        maxlength="100"
                        required
                        value="<?= kategoriAman($formData['nama_kategori'] ?? '') ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Deskripsi Kategori</label>

                    <textarea
                        name="deskripsi"
                        class="control"
                        placeholder="Tuliskan keterangan kategori..."
                    ><?= kategoriAman($formData['deskripsi'] ?? '') ?></textarea>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn-cancel"
                        onclick="tutupModal()"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn-save">

                        <i class="fa-solid fa-floppy-disk"></i>

                        <?= !empty($formData['id'])
                            ? 'Simpan Perubahan'
                            : 'Simpan Kategori' ?>

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script>

/* SIDEBAR */

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}

/* MODAL */

const kategoriModal = document.getElementById('kategoriModal');

function bukaTambah() {
    window.location.href = 'kategori.php?tambah=1';
}

function tutupModal() {
    kategoriModal.classList.remove('show');

    if (
        window.location.search.includes('edit=') ||
        window.location.search.includes('tambah=')
    ) {
        window.location.href = 'kategori.php';
    }
}

/* KLIK DI LUAR MODAL */

kategoriModal.addEventListener('click', function(e) {
    if (e.target === kategoriModal) {
        tutupModal();
    }
});

/* TOMBOL ESCAPE */

document.addEventListener('keydown', function(e) {
    if (
        e.key === 'Escape' &&
        kategoriModal.classList.contains('show')
    ) {
        tutupModal();
    }
});

/* MODAL TAMBAH */

<?php if (isset($_GET['tambah']) && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
kategoriModal.classList.add('show');
<?php endif; ?>

</script>

</body>
</html>
