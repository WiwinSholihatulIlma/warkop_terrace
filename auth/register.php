
<?php
session_start();

require_once '../config/database.php';

// Jika pengguna sudah login, arahkan ke dashboard
if (isset($_SESSION['pengguna_id'], $_SESSION['peran'])) {
    if ($_SESSION['peran'] === 'admin') {
        header('Location: ../admin/dashboard.php');
        exit;
    }

    if ($_SESSION['peran'] === 'kasir') {
        header('Location: ../kasir/dashboard.php');
        exit;
    }
}

$errors = [];

$nama = '';
$username = '';
$peran = 'kasir';

// Periksa apakah akun Admin sudah tersedia
function adminSudahAda($pdo)
{
    $query = $pdo->query("
        SELECT COUNT(*)
        FROM pengguna
        WHERE peran = 'admin'
    ");

    return (int) $query->fetchColumn() > 0;
}

$adminSudahAda = adminSudahAda($pdo);

// Token keamanan
if (empty($_SESSION['csrf_register'])) {
    $_SESSION['csrf_register'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';
    $peran = $_POST['peran'] ?? 'kasir';
    $csrf = $_POST['csrf_token'] ?? '';

    // Validasi token
    if (
        !isset($_SESSION['csrf_register']) ||
        !hash_equals($_SESSION['csrf_register'], $csrf)
    ) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    }

    // Validasi nama
    if ($nama === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($nama) > 100) {
        $errors[] = 'Nama maksimal 100 karakter.';
    }

    // Validasi username
    if ($username === '') {
        $errors[] = 'Username wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)) {
        $errors[] = 'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    }

    // Validasi password
    if (strlen($password) < 8) {
        $errors[] = 'Password minimal 8 karakter.';
    }

    if ($password !== $konfirmasi) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    // Validasi peran
    if (!in_array($peran, ['admin', 'kasir'], true)) {
        $errors[] = 'Jenis akun tidak valid.';
    }

    // Jika Admin sudah ada, pendaftaran Admin ditolak
    if ($peran === 'admin' && adminSudahAda($pdo)) {
        $errors[] = 'Akun Admin sudah tersedia. Silakan daftar sebagai Kasir.';
    }

    if (empty($errors)) {
        try {
            // Periksa username
            $cek = $pdo->prepare("
                SELECT id
                FROM pengguna
                WHERE nama_pengguna = :username
                LIMIT 1
            ");

            $cek->execute([
                'username' => $username
            ]);

            if ($cek->fetch()) {
                $errors[] = 'Username sudah digunakan. Silakan gunakan username lain.';
            } else {

                $hashPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Simpan akun
                if ($peran === 'admin') {
                    // Kunci tabel untuk mencegah dua pendaftaran Admin pertama bersamaan
                    $pdo->beginTransaction();

                    $cekAdmin = $pdo->query("
                        SELECT id
                        FROM pengguna
                        WHERE peran = 'admin'
                        LIMIT 1
                        FOR UPDATE
                    ");

                    if ($cekAdmin->fetch()) {
                        $pdo->rollBack();
                        $errors[] = 'Akun Admin sudah tersedia. Silakan daftar sebagai Kasir.';
                    } else {
                        $simpan = $pdo->prepare("
                            INSERT INTO pengguna
                                (nama, nama_pengguna, kata_sandi, peran, status)
                            VALUES
                                (:nama, :username, :password, 'admin', 'aktif')
                        ");

                        $simpan->execute([
                            'nama' => $nama,
                            'username' => $username,
                            'password' => $hashPassword
                        ]);

                        $pdo->commit();
                    }
                } else {
                    $simpan = $pdo->prepare("
                        INSERT INTO pengguna
                            (nama, nama_pengguna, kata_sandi, peran, status)
                        VALUES
                            (:nama, :username, :password, 'kasir', 'aktif')
                    ");

                    $simpan->execute([
                        'nama' => $nama,
                        'username' => $username,
                        'password' => $hashPassword
                    ]);
                }

                if (empty($errors)) {
                    unset($_SESSION['csrf_register']);

                    $_SESSION['pesan_sukses'] =
                        'Pendaftaran berhasil! Akun Anda sudah aktif. Silakan login.';

                    header('Location: login.php');
                    exit;
                }
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Pendaftaran gagal. Silakan coba kembali.';
        }
    }
}

// Perbarui status Admin setelah proses
$adminSudahAda = adminSudahAda($pdo);

if ($adminSudahAda && $peran === 'admin') {
    $peran = 'kasir';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Buat Akun | Warkop Terrace</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 25px;

            background:
                radial-gradient(circle at top left, #38251a, transparent 40%),
                #1c130f;

            font-family: 'DM Sans', sans-serif;
            color: #f1e4d4;
        }

        .register-container {
            width: 100%;
            max-width: 460px;
            padding: 35px;

            background: #291c15;
            border: 1px solid rgba(218,179,132,.15);
            border-radius: 20px;

            box-shadow: 0 20px 60px rgba(0,0,0,.35);
        }

        .brand {
            text-align: center;
            margin-bottom: 25px;
        }

        .brand img {
            width: 85px;
            height: 85px;
            object-fit: contain;
            margin-bottom: 9px;
        }

        .brand h1 {
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            color: #e6c397;
        }

        .brand p {
            margin-top: 6px;
            font-size: 9px;
            letter-spacing: 3px;
            color: #a99178;
        }

        .heading {
            margin-bottom: 22px;
        }

        .heading h2 {
            font-size: 20px;
            margin-bottom: 7px;
        }

        .heading p {
            font-size: 12px;
            color: #a99178;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            color: #d9c5af;
            margin-bottom: 8px;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap > i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #a99178;
            font-size: 13px;
        }

        .input-wrap input,
        .input-wrap select {
            width: 100%;
            padding: 13px 43px;

            border: 1px solid rgba(218,179,132,.17);
            border-radius: 9px;
            outline: none;

            background: #1c130f;
            color: #f1e4d4;

            font-family: inherit;
            font-size: 12px;
        }

        .input-wrap input:focus,
        .input-wrap select:focus {
            border-color: #c99b64;
        }

        .input-wrap select {
            appearance: none;
            cursor: pointer;
        }

        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);

            background: none;
            border: none;
            color: #a99178;
            cursor: pointer;
        }

        .alert {
            padding: 12px 14px;
            border-radius: 8px;
            margin-bottom: 18px;

            background: rgba(180,65,50,.13);
            border: 1px solid rgba(180,65,50,.25);
            color: #ffc1b8;

            font-size: 12px;
            line-height: 1.7;
        }

        .info-role {
            display: flex;
            align-items: center;
            gap: 12px;

            padding: 13px;
            margin-bottom: 19px;

            border: 1px solid rgba(201,155,100,.2);
            background: rgba(201,155,100,.07);
            border-radius: 9px;
        }

        .info-role i {
            color: #c99b64;
            font-size: 18px;
        }

        .info-role strong {
            display: block;
            font-size: 12px;
            color: #e6c397;
        }

        .info-role small {
            display: block;
            margin-top: 4px;
            font-size: 10px;
            color: #a99178;
        }

        .btn-register {
            width: 100%;
            padding: 14px;
            margin-top: 5px;

            border: none;
            border-radius: 9px;

            background: linear-gradient(100deg, #c99b64, #e6c397);
            color: #24170f;

            font-family: inherit;
            font-size: 13px;
            font-weight: 700;

            cursor: pointer;
            transition: .25s;
        }

        .btn-register:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .login-link {
            margin-top: 22px;
            text-align: center;
            color: #a99178;
            font-size: 12px;
        }

        .login-link a {
            color: #e6c397;
            font-weight: 700;
            text-decoration: none;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        .footer {
            text-align: center;
            margin-top: 25px;
            font-size: 10px;
            color: #755f4c;
        }

        @media (max-width: 480px) {
            .register-container {
                padding: 26px 21px;
            }
        }
    </style>
</head>

<body>

<div class="register-container">

    <div class="brand">
        <img src="../assets/images/logo-warkop-terrace.png"
             alt="Warkop Terrace">

        <h1>Warkop Terrace</h1>
        <p>COFFEE & EATERY</p>
    </div>

    <div class="heading">
        <h2>Buat Akun Baru</h2>
        <p>Silakan lengkapi data berikut untuk mulai menggunakan sistem Warkop Terrace.</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert">
            <i class="fa-solid fa-circle-exclamation"></i>

            <ul style="padding-left:20px; margin-top:5px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="info-role">
        <i class="fa-solid fa-user-shield"></i>

        <div>
            <strong>
                <?= $adminSudahAda ? 'Pendaftaran Akun Kasir' : 'Pendaftaran Akun' ?>
            </strong>

            <small>
                <?= $adminSudahAda
                    ? 'Akun Admin sudah tersedia. Anda dapat mendaftar sebagai Kasir.'
                    : 'Silakan pilih jenis akun yang ingin dibuat.'
                ?>
            </small>
        </div>
    </div>

    <form method="POST" action="">

        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_register']) ?>">

        <div class="form-group">
            <label>Nama Lengkap</label>

            <div class="input-wrap">
                <i class="fa-solid fa-user"></i>

                <input
                    type="text"
                    name="nama"
                    placeholder="Masukkan nama lengkap"
                    value="<?= htmlspecialchars($nama) ?>"
                    maxlength="100"
                    autocomplete="name"
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label>Username</label>

            <div class="input-wrap">
                <i class="fa-solid fa-at"></i>

                <input
                    type="text"
                    name="username"
                    placeholder="Buat username"
                    value="<?= htmlspecialchars($username) ?>"
                    minlength="3"
                    maxlength="30"
                    autocomplete="username"
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label>Jenis Akun</label>

            <div class="input-wrap">
                <i class="fa-solid fa-users"></i>

                <select name="peran" required>
                    <?php if (!$adminSudahAda): ?>
                        <option value="admin"
                            <?= $peran === 'admin' ? 'selected' : '' ?>>
                            Admin
                        </option>
                    <?php endif; ?>

                    <option value="kasir"
                        <?= $peran === 'kasir' ? 'selected' : '' ?>>
                        Kasir
                    </option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label>Password</label>

            <div class="input-wrap">
                <i class="fa-solid fa-lock"></i>

                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Minimal 8 karakter"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    onclick="togglePassword('password', this)"
                    aria-label="Tampilkan password"
                >
                    <i class="fa-solid fa-eye"></i>
                </button>
            </div>
        </div>

        <div class="form-group">
            <label>Konfirmasi Password</label>

            <div class="input-wrap">
                <i class="fa-solid fa-shield-halved"></i>

                <input
                    type="password"
                    name="konfirmasi_password"
                    id="konfirmasi_password"
                    placeholder="Ulangi password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    onclick="togglePassword('konfirmasi_password', this)"
                    aria-label="Tampilkan konfirmasi password"
                >
                    <i class="fa-solid fa-eye"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn-register">
            BUAT AKUN <i class="fa-solid fa-arrow-right"></i>
        </button>

    </form>

    <div class="login-link">
        Sudah memiliki akun?
        <a href="login.php">Login di sini</a>
    </div>

    <div class="footer">
        &copy; <?= date('Y') ?> Warkop Terrace. All Rights Reserved.
    </div>

</div>

<script>
function togglePassword(id, button) {
    const input = document.getElementById(id);
    const icon = button.querySelector('i');

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}
</script>

</body>
</html>
