
<?php
session_start();

require_once '../config/database.php';

// Jika pengguna sudah login, arahkan sesuai perannya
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

// Variabel halaman
$error = '';
$success = $_SESSION['pesan_sukses'] ?? '';

unset($_SESSION['pesan_sukses']);

// Token keamanan form
if (empty($_SESSION['csrf_login'])) {
    $_SESSION['csrf_login'] = bin2hex(random_bytes(32));
}

// Proses login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    // Validasi token
    if (
        !isset($_SESSION['csrf_login']) ||
        !hash_equals($_SESSION['csrf_login'], $csrf)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {

        try {
            // Ambil data pengguna berdasarkan username
            $query = $pdo->prepare("
                SELECT
                    id,
                    nama,
                    nama_pengguna,
                    kata_sandi,
                    peran,
                    status
                FROM pengguna
                WHERE nama_pengguna = :username
                LIMIT 1
            ");

            $query->execute([
                'username' => $username
            ]);

            $pengguna = $query->fetch(PDO::FETCH_ASSOC);

            // Verifikasi akun dan password
            if (
                $pengguna &&
                password_verify($password, $pengguna['kata_sandi']) &&
                $pengguna['status'] === 'aktif' &&
                in_array($pengguna['peran'], ['admin', 'kasir'], true)
            ) {

                // Perbarui session ID untuk keamanan
                session_regenerate_id(true);

                // Simpan informasi pengguna ke session
                $_SESSION['pengguna_id'] = $pengguna['id'];
                $_SESSION['nama'] = $pengguna['nama'];
                $_SESSION['nama_pengguna'] = $pengguna['nama_pengguna'];
                $_SESSION['peran'] = $pengguna['peran'];

                // Hapus token login
                unset($_SESSION['csrf_login']);

                // Arahkan sesuai peran
                if ($pengguna['peran'] === 'admin') {
                    header('Location: ../admin/dashboard.php');
                    exit;
                }

                if ($pengguna['peran'] === 'kasir') {
                    header('Location: ../kasir/dashboard.php');
                    exit;
                }

            } else {
                $error = 'Username atau password salah, atau akun tidak aktif.';
            }

        } catch (PDOException $e) {
            $error = 'Terjadi kesalahan saat mengakses database. Silakan coba kembali.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Warkop Terrace</title>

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
            align-items: center;
            justify-content: center;
            padding: 25px;

            background:
                radial-gradient(circle at top left, #38251a, transparent 40%),
                #1c130f;

            font-family: 'DM Sans', sans-serif;
            color: #f1e4d4;
        }

        .login-container {
            width: 100%;
            max-width: 430px;
            padding: 38px;

            background: #291c15;
            border: 1px solid rgba(218,179,132,.15);
            border-radius: 20px;

            box-shadow: 0 20px 60px rgba(0,0,0,.35);
        }

        .brand {
            text-align: center;
            margin-bottom: 32px;
        }

        .brand img {
            width: 105px;
            height: 105px;
            object-fit: contain;
            margin-bottom: 12px;
        }

        .brand h1 {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            color: #e6c397;
        }

        .brand p {
            margin-top: 7px;
            font-size: 10px;
            letter-spacing: 3px;
            color: #a99178;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h2 {
            font-size: 20px;
            margin-bottom: 7px;
        }

        .heading p {
            color: #a99178;
            font-size: 13px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 19px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            color: #d9c5af;
            margin-bottom: 9px;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap > i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #a99178;
            font-size: 14px;
        }

        .input-wrap input {
            width: 100%;
            padding: 14px 43px;

            border: 1px solid rgba(218,179,132,.17);
            border-radius: 9px;
            outline: none;

            background: #1c130f;
            color: #f1e4d4;

            font-family: inherit;
            font-size: 13px;
            transition: .25s;
        }

        .input-wrap input:focus {
            border-color: #c99b64;
            box-shadow: 0 0 0 3px rgba(201,155,100,.08);
        }

        .input-wrap input::placeholder {
            color: #755f4c;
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
            font-size: 14px;
        }

        .toggle-password:hover {
            color: #e6c397;
        }

        .alert {
            padding: 12px 14px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 12px;
            line-height: 1.5;
        }

        .alert.error {
            color: #ffc1b8;
            background: rgba(180,65,50,.13);
            border: 1px solid rgba(180,65,50,.25);
        }

        .alert.success {
            color: #c8e0a8;
            background: rgba(120,160,90,.12);
            border: 1px solid rgba(120,160,90,.25);
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            margin-top: 5px;

            border: none;
            border-radius: 9px;

            background: linear-gradient(100deg, #c99b64, #e6c397);
            color: #24170f;

            font-family: inherit;
            font-weight: 700;
            font-size: 13px;

            cursor: pointer;
            transition: .25s;
        }

        .btn-login:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .register-link {
            text-align: center;
            margin-top: 23px;
            font-size: 12px;
            color: #a99178;
        }

        .register-link a {
            color: #e6c397;
            font-weight: 700;
            text-decoration: none;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        .footer {
            text-align: center;
            margin-top: 28px;
            font-size: 10px;
            color: #755f4c;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 27px 22px;
            }
        }
    </style>
</head>

<body>

<div class="login-container">

    <div class="brand">
        <img src="../assets/images/logo-warkop-terrace.png"
             alt="Warkop Terrace">

        <h1>Warkop Terrace</h1>
        <p>COFFEE & EATERY</p>
    </div>

    <div class="heading">
        <h2>Selamat Datang!</h2>
        <p>Silakan masuk menggunakan akun Admin atau Kasir Anda.</p>
    </div>

    <?php if ($error): ?>
        <div class="alert error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert success">
            <i class="fa-solid fa-circle-check"></i>
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_login']) ?>"
        >

        <div class="form-group">
            <label>Username</label>

            <div class="input-wrap">
                <i class="fa-solid fa-user"></i>

                <input
                    type="text"
                    name="username"
                    placeholder="Masukkan username"
                    value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                    autocomplete="username"
                    required
                >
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
                    placeholder="Masukkan password"
                    autocomplete="current-password"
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

        <button type="submit" class="btn-login">
            MASUK <i class="fa-solid fa-arrow-right"></i>
        </button>

    </form>

    <div class="register-link">
        Belum memiliki akun?
        <a href="register.php">Buat Akun</a>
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
