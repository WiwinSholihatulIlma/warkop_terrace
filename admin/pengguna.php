
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$namaAdmin = $_SESSION['nama'] ?? 'Admin';
$idLogin = (int) ($_SESSION['pengguna_id'] ?? 0);

function penggunaEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function penggunaRedirect($pesan, $jenis = 'success')
{
    $_SESSION['flash_pengguna'] = [
        'pesan' => $pesan,
        'jenis' => $jenis
    ];

    header('Location: pengguna.php');
    exit;
}

$flash = $_SESSION['flash_pengguna'] ?? null;
unset($_SESSION['flash_pengguna']);

/* ==========================================
   PROSES TAMBAH, EDIT, STATUS, DAN HAPUS
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $aksi = $_POST['aksi'] ?? '';

        if ($aksi === 'tambah') {
            $nama = trim($_POST['nama'] ?? '');
            $username = trim($_POST['nama_pengguna'] ?? '');
            $password = $_POST['kata_sandi'] ?? '';
            $konfirmasi = $_POST['konfirmasi_sandi'] ?? '';
            $peran = $_POST['peran'] ?? 'kasir';

            if ($nama === '' || $username === '' || $password === '') {
                penggunaRedirect('Semua data wajib diisi.', 'error');
            }

            if (!in_array($peran, ['admin', 'kasir'], true)) {
                penggunaRedirect('Peran pengguna tidak valid.', 'error');
            }

            if (strlen($username) < 3) {
                penggunaRedirect('Username minimal 3 karakter.', 'error');
            }

            if (strlen($password) < 6) {
                penggunaRedirect('Password minimal 6 karakter.', 'error');
            }

            if ($password !== $konfirmasi) {
                penggunaRedirect('Konfirmasi password tidak sesuai.', 'error');
            }

            $cek = $pdo->prepare(
                "SELECT id FROM pengguna WHERE nama_pengguna = ? LIMIT 1"
            );
            $cek->execute([$username]);

            if ($cek->fetch()) {
                penggunaRedirect('Username sudah digunakan.', 'error');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO pengguna
                    (nama, nama_pengguna, kata_sandi, peran, status)
                VALUES
                    (?, ?, ?, ?, 'aktif')
            ");

            $stmt->execute([
                $nama,
                $username,
                $hash,
                $peran
            ]);

            penggunaRedirect('Pengguna berhasil ditambahkan.');
        }

        if ($aksi === 'edit') {
            $id = (int) ($_POST['id'] ?? 0);
            $nama = trim($_POST['nama'] ?? '');
            $username = trim($_POST['nama_pengguna'] ?? '');
            $password = $_POST['kata_sandi'] ?? '';
            $konfirmasi = $_POST['konfirmasi_sandi'] ?? '';
            $peran = $_POST['peran'] ?? 'kasir';

            if ($id <= 0 || $nama === '' || $username === '') {
                penggunaRedirect('Data pengguna tidak lengkap.', 'error');
            }

            if (!in_array($peran, ['admin', 'kasir'], true)) {
                penggunaRedirect('Peran pengguna tidak valid.', 'error');
            }

            if (strlen($username) < 3) {
                penggunaRedirect('Username minimal 3 karakter.', 'error');
            }

            $cek = $pdo->prepare("
                SELECT id
                FROM pengguna
                WHERE nama_pengguna = ?
                  AND id != ?
                LIMIT 1
            ");
            $cek->execute([$username, $id]);

            if ($cek->fetch()) {
                penggunaRedirect('Username sudah digunakan pengguna lain.', 'error');
            }

            $cekUser = $pdo->prepare("
                SELECT id, peran, status
                FROM pengguna
                WHERE id = ?
                LIMIT 1
            ");
            $cekUser->execute([$id]);
            $userLama = $cekUser->fetch(PDO::FETCH_ASSOC);

            if (!$userLama) {
                penggunaRedirect('Pengguna tidak ditemukan.', 'error');
            }

            if ($id === $idLogin && $peran !== 'admin') {
                penggunaRedirect('Peran akun yang sedang digunakan tidak dapat diubah.', 'error');
            }

            if ($password !== '') {
                if (strlen($password) < 6) {
                    penggunaRedirect('Password minimal 6 karakter.', 'error');
                }

                if ($password !== $konfirmasi) {
                    penggunaRedirect('Konfirmasi password tidak sesuai.', 'error');
                }

                $hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    UPDATE pengguna
                    SET nama = ?,
                        nama_pengguna = ?,
                        kata_sandi = ?,
                        peran = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $nama,
                    $username,
                    $hash,
                    $peran,
                    $id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE pengguna
                    SET nama = ?,
                        nama_pengguna = ?,
                        peran = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $nama,
                    $username,
                    $peran,
                    $id
                ]);
            }

            penggunaRedirect('Data pengguna berhasil diperbarui.');
        }

        if ($aksi === 'status') {
            $id = (int) ($_POST['id'] ?? 0);
            $statusBaru = $_POST['status'] ?? '';

            if ($id <= 0 || !in_array($statusBaru, ['aktif', 'nonaktif'], true)) {
                penggunaRedirect('Permintaan tidak valid.', 'error');
            }

            if ($id === $idLogin && $statusBaru === 'nonaktif') {
                penggunaRedirect('Akun yang sedang digunakan tidak dapat dinonaktifkan.', 'error');
            }

            $stmtUser = $pdo->prepare("
                SELECT id, peran, status
                FROM pengguna
                WHERE id = ?
                LIMIT 1
            ");
            $stmtUser->execute([$id]);
            $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                penggunaRedirect('Pengguna tidak ditemukan.', 'error');
            }

            if (
                $user['peran'] === 'admin' &&
                $user['status'] === 'aktif' &&
                $statusBaru === 'nonaktif'
            ) {
                $cekAdmin = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM pengguna
                    WHERE peran = 'admin'
                      AND status = 'aktif'
                ");
                $cekAdmin->execute();

                if ((int) $cekAdmin->fetchColumn() <= 1) {
                    penggunaRedirect('Tidak bisa menonaktifkan satu-satunya Admin aktif.', 'error');
                }
            }

            $stmt = $pdo->prepare("
                UPDATE pengguna
                SET status = ?
                WHERE id = ?
            ");
            $stmt->execute([$statusBaru, $id]);

            penggunaRedirect(
                $statusBaru === 'aktif'
                    ? 'Akun berhasil diaktifkan.'
                    : 'Akun berhasil dinonaktifkan.'
            );
        }

        if ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);

            if ($id <= 0) {
                penggunaRedirect('Pengguna tidak valid.', 'error');
            }

            if ($id === $idLogin) {
                penggunaRedirect('Akun yang sedang digunakan tidak dapat dihapus.', 'error');
            }

            $cekUser = $pdo->prepare("
                SELECT id, peran, status
                FROM pengguna
                WHERE id = ?
                LIMIT 1
            ");
            $cekUser->execute([$id]);
            $user = $cekUser->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                penggunaRedirect('Pengguna tidak ditemukan.', 'error');
            }

            if (
                $user['peran'] === 'admin' &&
                $user['status'] === 'aktif'
            ) {
                $cekAdmin = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM pengguna
                    WHERE peran = 'admin'
                      AND status = 'aktif'
                ");
                $cekAdmin->execute();

                if ((int) $cekAdmin->fetchColumn() <= 1) {
                    penggunaRedirect('Admin aktif terakhir tidak dapat dihapus.', 'error');
                }
            }

            $stmt = $pdo->prepare("
                DELETE FROM pengguna
                WHERE id = ?
            ");
            $stmt->execute([$id]);

            penggunaRedirect('Pengguna berhasil dihapus.');
        }

        penggunaRedirect('Aksi tidak dikenali.', 'error');

    } catch (PDOException $e) {
        error_log($e->getMessage());

        if ($e->getCode() === '23000') {
            penggunaRedirect('Username sudah digunakan atau data masih terhubung dengan data lain.', 'error');
        }

        penggunaRedirect('Terjadi kesalahan saat memproses data pengguna.', 'error');
    }
}

/* ==========================================
   PENCARIAN DAN FILTER PENGGUNA
========================================== */

$cari = trim($_GET['cari'] ?? '');
$filterPeran = $_GET['peran'] ?? 'semua';
$filterStatus = $_GET['status'] ?? 'semua';

$sql = "
    SELECT
        id,
        nama,
        nama_pengguna,
        peran,
        status,
        created_at
    FROM pengguna
    WHERE 1 = 1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND (nama LIKE ? OR nama_pengguna LIKE ?)";
    $params[] = '%' . $cari . '%';
    $params[] = '%' . $cari . '%';
}

if (in_array($filterPeran, ['admin', 'kasir', 'pemilik'], true)) {
    $sql .= " AND peran = ?";
    $params[] = $filterPeran;
}

if (in_array($filterStatus, ['aktif', 'nonaktif'], true)) {
    $sql .= " AND status = ?";
    $params[] = $filterStatus;
}

$sql .= " ORDER BY
    CASE WHEN peran = 'admin' THEN 1
         WHEN peran = 'kasir' THEN 2
         ELSE 3
    END,
    created_at DESC
";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $daftarPengguna = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalPengguna = (int) $pdo->query("
        SELECT COUNT(*) FROM pengguna
    ")->fetchColumn();

    $totalAdmin = (int) $pdo->query("
        SELECT COUNT(*) FROM pengguna
        WHERE peran = 'admin'
    ")->fetchColumn();

    $totalKasir = (int) $pdo->query("
        SELECT COUNT(*) FROM pengguna
        WHERE peran = 'kasir'
    ")->fetchColumn();

    $totalAktif = (int) $pdo->query("
        SELECT COUNT(*) FROM pengguna
        WHERE status = 'aktif'
    ")->fetchColumn();

} catch (PDOException $e) {
    error_log($e->getMessage());

    $daftarPengguna = [];
    $totalPengguna = 0;
    $totalAdmin = 0;
    $totalKasir = 0;
    $totalAktif = 0;

    $flash = [
        'pesan' => 'Data pengguna gagal dimuat. Periksa koneksi database.',
        'jenis' => 'error'
    ];
}

function tanggalPengguna($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    return date('d M Y', strtotime($tanggal));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengguna | Warkop Terrace</title>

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
        select {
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
            align-items: center;
            justify-content: space-between;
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
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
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

        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            border: none;
            border-radius: 9px;
            padding: 12px 17px;
            background: linear-gradient(110deg, #d4a875, #a8794c);
            color: #24170f;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition: .25s;
            white-space: nowrap;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 20px rgba(201,155,100,.18);
        }

        /* FLASH MESSAGE */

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

        /* STATISTIK */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 19px;
            position: relative;
            overflow: hidden;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 17px;
        }

        .stat-icon {
            width: 37px;
            height: 37px;
            border-radius: 10px;
            background: rgba(201,155,100,.12);
            color: var(--gold-light);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
        }

        .stat-card h3 {
            font-size: 25px;
            font-weight: 700;
            color: var(--cream);
        }

        .stat-card p {
            color: var(--muted);
            font-size: 11px;
            margin-top: 5px;
        }

        /* CONTENT */

        .content-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
        }

        .card-header {
            padding: 21px 23px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .card-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 19px;
            color: var(--cream);
        }

        .card-header p {
            color: var(--muted);
            font-size: 10px;
            margin-top: 5px;
        }

        .filter-form {
            display: flex;
            align-items: center;
            gap: 9px;
            flex-wrap: wrap;
            padding: 17px 23px;
            border-bottom: 1px solid var(--border);
        }

        .search-box {
            position: relative;
            flex: 1;
            min-width: 190px;
        }

        .search-box i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted);
            font-size: 12px;
        }

        .search-box input {
            width: 100%;
            padding: 10px 12px 10px 35px;
        }

        .filter-form input,
        .filter-form select {
            background: #21160f;
            border: 1px solid var(--border);
            color: var(--cream);
            border-radius: 8px;
            outline: none;
            font-size: 11px;
        }

        .filter-form select {
            padding: 10px 12px;
            min-width: 120px;
        }

        .filter-form input:focus,
        .filter-form select:focus,
        .form-control:focus {
            border-color: var(--gold);
        }

        .btn-filter {
            padding: 10px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--gold-light);
            background: var(--panel2);
            font-size: 11px;
            cursor: pointer;
        }

        .btn-reset {
            padding: 10px 13px;
            border-radius: 8px;
            color: var(--muted);
            font-size: 11px;
            border: 1px solid var(--border);
        }

        /* TABLE */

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
            padding: 14px 18px;
            background: rgba(255,255,255,.018);
            color: #a99178;
            font-size: 9px;
            letter-spacing: 1px;
            font-weight: 700;
            text-transform: uppercase;
            white-space: nowrap;
        }

        td {
            padding: 16px 18px;
            border-top: 1px solid var(--border);
            font-size: 11px;
            color: #d9c7b5;
            vertical-align: middle;
        }

        tbody tr {
            transition: .2s;
        }

        tbody tr:hover {
            background: rgba(255,255,255,.025);
        }

        .user-cell {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(145deg, #62452f, #342219);
            color: var(--gold-light);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            flex-shrink: 0;
        }

        .user-name {
            font-weight: 600;
            color: var(--cream);
            font-size: 11px;
        }

        .user-username {
            color: var(--muted);
            font-size: 10px;
            margin-top: 4px;
        }

        .badge-role,
        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 700;
        }

        .badge-role.admin {
            color: var(--gold-light);
            background: rgba(201,155,100,.13);
        }

        .badge-role.kasir {
            color: #a9c5d1;
            background: rgba(119,164,184,.13);
        }

        .badge-role.pemilik {
            color: #c9b1dc;
            background: rgba(164,127,194,.13);
        }

        .badge-status.aktif {
            color: var(--green);
            background: rgba(169,187,145,.12);
        }

        .badge-status.nonaktif {
            color: var(--red);
            background: rgba(214,141,123,.12);
        }

        .actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .action-btn {
            width: 31px;
            height: 31px;
            border: 1px solid var(--border);
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            background: var(--panel2);
            color: var(--gold-light);
            font-size: 11px;
            transition: .2s;
        }

        .action-btn:hover {
            background: var(--panel3);
            border-color: var(--gold);
        }

        .action-btn.danger {
            color: var(--red);
        }

        .action-btn.success {
            color: var(--green);
        }

        .empty-state {
            text-align: center;
            padding: 55px 20px;
            color: var(--muted);
        }

        .empty-state i {
            font-size: 35px;
            color: #75553a;
            margin-bottom: 15px;
        }

        .empty-state h3 {
            color: var(--cream);
            font-family: 'Playfair Display', serif;
            font-size: 18px;
            margin-bottom: 7px;
        }

        .empty-state p {
            font-size: 11px;
        }

        .table-footer {
            padding: 15px 22px;
            border-top: 1px solid var(--border);
            color: var(--muted);
            font-size: 10px;
        }

        /* MODAL */

        .modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 300;
            background: rgba(0,0,0,.72);
            align-items: center;
            justify-content: center;
            padding: 20px;
            overflow-y: auto;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            width: 100%;
            max-width: 480px;
            background: #291c15;
            border: 1px solid rgba(218,179,132,.2);
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 20px 70px rgba(0,0,0,.4);
            margin: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 23px;
        }

        .modal-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 21px;
            color: var(--cream);
        }

        .modal-header p {
            color: var(--muted);
            font-size: 10px;
            margin-top: 6px;
        }

        .close-modal {
            width: 30px;
            height: 30px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--panel2);
            color: var(--muted);
            cursor: pointer;
        }

        .form-group {
            margin-bottom: 16px;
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

        .form-control::placeholder {
            color: #806c59;
        }

        .form-control option {
            background: #21160f;
        }

        .form-hint {
            display: block;
            color: #8f7964;
            font-size: 9px;
            margin-top: 6px;
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input {
            padding-right: 42px;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted);
            background: none;
            border: none;
            cursor: pointer;
            font-size: 12px;
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            margin-top: 23px;
        }

        .btn-cancel {
            padding: 11px 16px;
            background: transparent;
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--muted);
            cursor: pointer;
            font-size: 11px;
        }

        .btn-submit {
            padding: 11px 18px;
            background: linear-gradient(110deg, #d4a875, #a8794c);
            border: none;
            border-radius: 8px;
            color: #24170f;
            font-weight: 700;
            cursor: pointer;
            font-size: 11px;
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
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .main {
                padding: 25px 22px;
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

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .page-heading h1 {
                font-size: 26px;
            }

            .card-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .filter-form {
                padding: 15px;
            }

            .search-box {
                flex-basis: 100%;
            }
        }

        @media(max-width: 480px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card h3 {
                font-size: 21px;
            }

            .stat-card p {
                font-size: 10px;
            }

            .admin-name {
                font-size: 10px;
            }

            .admin-role {
                font-size: 9px;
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
            <i class="fa-solid fa-house"></i>Dashboard
        </a>

        <a href="transaksi.php">
            <i class="fa-solid fa-receipt"></i>Transaksi
        </a>

        <a href="produk.php">
            <i class="fa-solid fa-mug-hot"></i>Produk
        </a>

        <a href="kategori.php">
            <i class="fa-solid fa-layer-group"></i>Kategori
        </a>

        <a href="stok.php">
            <i class="fa-solid fa-boxes-stacked"></i>Manajemen Stok
        </a>
    </nav>

    <div class="menu-label">MANAGEMENT</div>

    <nav class="menu">
        <a href="laporan.php">
            <i class="fa-solid fa-chart-line"></i>Laporan
        </a>

        <a href="pengguna.php" class="active">
            <i class="fa-solid fa-users"></i>Pengguna
        </a>

        <a href="pengaturan.php">
            <i class="fa-solid fa-gear"></i>Pengaturan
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
                Dashboard / <span>Pengguna</span>
            </div>
        </div>

        <div class="admin-info">
            <div class="admin-avatar">
                <?= strtoupper(substr($namaAdmin, 0, 1)); ?>
            </div>

            <div>
                <div class="admin-name">
                    <?= penggunaEscape($namaAdmin); ?>
                </div>
                <div class="admin-role">Administrator</div>
            </div>
        </div>

    </div>

    <div class="page-heading">

        <div>
            <div class="eyebrow">MANAGEMENT SYSTEM</div>
            <h1>Manajemen Pengguna</h1>
            <p>Kelola akun Admin dan Kasir Warkop Terrace.</p>
        </div>

        <button class="btn-primary" onclick="bukaModalTambah()">
            <i class="fa-solid fa-plus"></i>
            Tambah Pengguna
        </button>

    </div>

    <?php if ($flash): ?>
        <div class="alert <?= penggunaEscape($flash['jenis']); ?>">
            <i class="fa-solid <?= $flash['jenis'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
            <?= penggunaEscape($flash['pesan']); ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="stats">

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-users"></i>
                </div>
            </div>
            <h3><?= number_format($totalPengguna); ?></h3>
            <p>Total Pengguna</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-user-shield"></i>
                </div>
            </div>
            <h3><?= number_format($totalAdmin); ?></h3>
            <p>Administrator</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-user-tie"></i>
                </div>
            </div>
            <h3><?= number_format($totalKasir); ?></h3>
            <p>Kasir</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-user-check"></i>
                </div>
            </div>
            <h3><?= number_format($totalAktif); ?></h3>
            <p>Pengguna Aktif</p>
        </div>

    </div>

    <!-- DAFTAR PENGGUNA -->
    <section class="content-card">

        <div class="card-header">
            <div>
                <h2>Daftar Pengguna</h2>
                <p>Informasi akun yang terdaftar pada sistem.</p>
            </div>
        </div>

        <!-- FILTER -->
        <form action="" method="GET" class="filter-form">

            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                    type="text"
                    name="cari"
                    placeholder="Cari nama atau username..."
                    value="<?= penggunaEscape($cari); ?>"
                >
            </div>

            <select name="peran">
                <option value="semua">Semua Peran</option>
                <option value="admin" <?= $filterPeran === 'admin' ? 'selected' : ''; ?>>
                    Admin
                </option>
                <option value="kasir" <?= $filterPeran === 'kasir' ? 'selected' : ''; ?>>
                    Kasir
                </option>
                <option value="pemilik" <?= $filterPeran === 'pemilik' ? 'selected' : ''; ?>>
                    Pemilik
                </option>
            </select>

            <select name="status">
                <option value="semua">Semua Status</option>
                <option value="aktif" <?= $filterStatus === 'aktif' ? 'selected' : ''; ?>>
                    Aktif
                </option>
                <option value="nonaktif" <?= $filterStatus === 'nonaktif' ? 'selected' : ''; ?>>
                    Nonaktif
                </option>
            </select>

            <button type="submit" class="btn-filter">
                <i class="fa-solid fa-filter"></i> Filter
            </button>

            <a href="pengguna.php" class="btn-reset">
                Reset
            </a>

        </form>

        <!-- TABEL -->
        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Pengguna</th>
                        <th>Peran</th>
                        <th>Status</th>
                        <th>Tanggal Bergabung</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($daftarPengguna) > 0): ?>

                    <?php foreach ($daftarPengguna as $index => $user): ?>

                        <tr>
                            <td><?= $index + 1; ?></td>

                            <td>
                                <div class="user-cell">

                                    <div class="user-avatar">
                                        <?= strtoupper(substr($user['nama'], 0, 1)); ?>
                                    </div>

                                    <div>
                                        <div class="user-name">
                                            <?= penggunaEscape($user['nama']); ?>
                                            <?php if ((int)$user['id'] === $idLogin): ?>
                                                <span style="color:var(--gold);font-size:9px;">(Anda)</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="user-username">
                                            @<?= penggunaEscape($user['nama_pengguna']); ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <span class="badge-role <?= penggunaEscape($user['peran']); ?>">
                                    <?php if ($user['peran'] === 'admin'): ?>
                                        <i class="fa-solid fa-shield-halved"></i>
                                        Admin
                                    <?php elseif ($user['peran'] === 'kasir'): ?>
                                        <i class="fa-solid fa-user-tie"></i>
                                        Kasir
                                    <?php else: ?>
                                        <i class="fa-solid fa-crown"></i>
                                        Pemilik
                                    <?php endif; ?>
                                </span>
                            </td>

                            <td>
                                <span class="badge-status <?= penggunaEscape($user['status']); ?>">
                                    <i class="fa-solid fa-circle" style="font-size:6px;"></i>
                                    <?= ucfirst(penggunaEscape($user['status'])); ?>
                                </span>
                            </td>

                            <td>
                                <?= tanggalPengguna($user['created_at']); ?>
                            </td>

                            <td>
                                <div class="actions">

                                    <?php if ($user['peran'] !== 'pemilik'): ?>

                                        <button
                                            type="button"
                                            class="action-btn"
                                            title="Edit pengguna"
                                            onclick='bukaModalEdit(<?= json_encode([
                                                'id' => (int)$user['id'],
                                                'nama' => $user['nama'],
                                                'username' => $user['nama_pengguna'],
                                                'peran' => $user['peran']
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>)'
                                        >
                                            <i class="fa-solid fa-pen"></i>
                                        </button>

                                        <?php if ((int)$user['id'] !== $idLogin): ?>

                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="aksi" value="status">
                                                <input type="hidden" name="id" value="<?= (int)$user['id']; ?>">
                                                <input
                                                    type="hidden"
                                                    name="status"
                                                    value="<?= $user['status'] === 'aktif' ? 'nonaktif' : 'aktif'; ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="action-btn <?= $user['status'] === 'aktif' ? 'danger' : 'success'; ?>"
                                                    title="<?= $user['status'] === 'aktif' ? 'Nonaktifkan akun' : 'Aktifkan akun'; ?>"
                                                    onclick="return confirm('<?= $user['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan'; ?> akun ini?')"
                                                >
                                                    <i class="fa-solid <?= $user['status'] === 'aktif' ? 'fa-user-slash' : 'fa-user-check'; ?>"></i>
                                                </button>
                                            </form>

                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="id" value="<?= (int)$user['id']; ?>">

                                                <button
                                                    type="submit"
                                                    class="action-btn danger"
                                                    title="Hapus pengguna"
                                                    onclick="return confirm('Yakin ingin menghapus akun <?= penggunaEscape($user['nama']); ?>? Tindakan ini tidak dapat dibatalkan.')"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>

                                        <?php endif; ?>

                                    <?php else: ?>

                                        <span style="color:var(--muted);font-size:10px;">
                                            Akun khusus
                                        </span>

                                    <?php endif; ?>

                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <i class="fa-solid fa-users"></i>
                                <h3>Belum Ada Pengguna</h3>
                                <p>Data pengguna yang sesuai pencarian tidak ditemukan.</p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

        <div class="table-footer">
            Menampilkan <?= count($daftarPengguna); ?> pengguna
            dari <?= number_format($totalPengguna); ?> pengguna terdaftar.
        </div>

    </section>

</main>

<!-- MODAL TAMBAH / EDIT -->
<div class="modal" id="modalPengguna">

    <div class="modal-content">

        <div class="modal-header">
            <div>
                <h2 id="judulModal">Tambah Pengguna</h2>
                <p id="deskripsiModal">Masukkan informasi akun pengguna baru.</p>
            </div>

            <button class="close-modal" type="button" onclick="tutupModal()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" id="formPengguna">

            <input type="hidden" name="aksi" id="aksiForm" value="tambah">
            <input type="hidden" name="id" id="idPengguna">

            <div class="form-group">
                <label for="nama">Nama Lengkap</label>
                <input
                    type="text"
                    name="nama"
                    id="nama"
                    class="form-control"
                    placeholder="Masukkan nama lengkap"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label for="nama_pengguna">Username</label>
                <input
                    type="text"
                    name="nama_pengguna"
                    id="nama_pengguna"
                    class="form-control"
                    placeholder="Contoh: kasir01"
                    maxlength="50"
                    required
                >
            </div>

            <div class="form-group">
                <label for="peran">Peran Pengguna</label>
                <select name="peran" id="peran" class="form-control" required>
                    <option value="admin">Admin</option>
                    <option value="kasir" selected>Kasir</option>
                </select>
            </div>

            <div class="form-group">
                <label for="kata_sandi">Password</label>

                <div class="password-wrap">
                    <input
                        type="password"
                        name="kata_sandi"
                        id="kata_sandi"
                        class="form-control"
                        placeholder="Masukkan password"
                        minlength="6"
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        onclick="togglePassword('kata_sandi', this)"
                    >
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>

                <small class="form-hint" id="hintPassword">
                    Password minimal 6 karakter.
                </small>
            </div>

            <div class="form-group">
                <label for="konfirmasi_sandi">Konfirmasi Password</label>

                <div class="password-wrap">
                    <input
                        type="password"
                        name="konfirmasi_sandi"
                        id="konfirmasi_sandi"
                        class="form-control"
                        placeholder="Ulangi password"
                        minlength="6"
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        onclick="togglePassword('konfirmasi_sandi', this)"
                    >
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>

                <small class="form-hint" id="hintKonfirmasi">
                    Masukkan ulang password yang sama.
                </small>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="tutupModal()">
                    Batal
                </button>

                <button type="submit" class="btn-submit" id="tombolSimpan">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Simpan Pengguna
                </button>
            </div>

        </form>

    </div>

</div>

<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
        document.getElementById('sidebarOverlay').classList.toggle('show');
    }

    const modal = document.getElementById('modalPengguna');

    function bukaModalTambah() {
        document.getElementById('formPengguna').reset();

        document.getElementById('aksiForm').value = 'tambah';
        document.getElementById('idPengguna').value = '';

        document.getElementById('judulModal').textContent = 'Tambah Pengguna';
        document.getElementById('deskripsiModal').textContent =
            'Masukkan informasi akun pengguna baru.';

        document.getElementById('tombolSimpan').innerHTML =
            '<i class="fa-solid fa-floppy-disk"></i> Simpan Pengguna';

        document.getElementById('kata_sandi').required = true;
        document.getElementById('konfirmasi_sandi').required = true;

        document.getElementById('hintPassword').textContent =
            'Password minimal 6 karakter.';

        document.getElementById('hintKonfirmasi').textContent =
            'Masukkan ulang password yang sama.';

        document.getElementById('kata_sandi').placeholder =
            'Masukkan password';

        document.getElementById('konfirmasi_sandi').placeholder =
            'Ulangi password';

        modal.classList.add('show');
    }

    function bukaModalEdit(user) {
        document.getElementById('formPengguna').reset();

        document.getElementById('aksiForm').value = 'edit';
        document.getElementById('idPengguna').value = user.id;

        document.getElementById('nama').value = user.nama;
        document.getElementById('nama_pengguna').value = user.username;
        document.getElementById('peran').value = user.peran;

        document.getElementById('judulModal').textContent = 'Edit Pengguna';
        document.getElementById('deskripsiModal').textContent =
            'Perbarui informasi akun pengguna.';

        document.getElementById('tombolSimpan').innerHTML =
            '<i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan';

        document.getElementById('kata_sandi').required = false;
        document.getElementById('konfirmasi_sandi').required = false;

        document.getElementById('hintPassword').textContent =
            'Kosongkan jika tidak ingin mengganti password.';

        document.getElementById('hintKonfirmasi').textContent =
            'Isi hanya jika ingin mengganti password.';

        document.getElementById('kata_sandi').placeholder =
            'Password baru (opsional)';

        document.getElementById('konfirmasi_sandi').placeholder =
            'Konfirmasi password baru';

        modal.classList.add('show');
    }

    function tutupModal() {
        modal.classList.remove('show');
    }

    function togglePassword(id, tombol) {
        const input = document.getElementById(id);
        const icon = tombol.querySelector('i');

        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    modal.addEventListener('click', function(event) {
        if (event.target === modal) {
            tutupModal();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            tutupModal();
        }
    });
</script>

</body>
</html>
