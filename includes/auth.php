
<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function wajibLogin(): void
{
    if (empty($_SESSION['pengguna_id'])) {
        header('Location: ../auth/login.php');
        exit;
    }
}

function wajibPeran(string $peran): void
{
    wajibLogin();

    if (($_SESSION['peran'] ?? '') !== $peran) {
        http_response_code(403);
        exit('Akses ditolak. Kamu tidak memiliki izin membuka halaman ini.');
    }
}
