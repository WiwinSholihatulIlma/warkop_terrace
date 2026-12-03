
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

wajibPeran('admin');

date_default_timezone_set('Asia/Jakarta');

$namaAdmin = $_SESSION['nama'] ?? 'Admin';

/* =====================================================
   FUNGSI
===================================================== */

function produkAman($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function produkRupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function produkRedirect() {
    header('Location: produk.php');
    exit;
}

function produkHapusGambar($gambar, $uploadDir) {
    if (empty($gambar)) return;

    $namaFile = basename(str_replace('\\', '/', $gambar));
    $path = $uploadDir . $namaFile;

    if (is_file($path)) {
        unlink($path);
    }
}

/* =====================================================
   CSRF
===================================================== */

if (empty($_SESSION['csrf_produk'])) {
    $_SESSION['csrf_produk'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_produk'];

/* =====================================================
   DIREKTORI GAMBAR
===================================================== */

$uploadDir = __DIR__ . '/../assets/images/produk/';
$uploadUrl = '../assets/images/produk/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

/* =====================================================
   FLASH MESSAGE
===================================================== */

$pesanSukses = $_SESSION['flash_produk_sukses'] ?? '';
unset($_SESSION['flash_produk_sukses']);

$pesanError = '';

/* =====================================================
   DATA FORM DEFAULT
===================================================== */

$formData = [
    'id' => '',
    'nama_produk' => '',
    'kategori_id' => '',
    'deskripsi' => '',
    'harga' => '',
    'jenis_produk' => 'biasa',
    'tersedia' => 1,
    'gambar' => ''
];

$formVariasi = [
    ['nama_variasi' => 'Small', 'harga' => ''],
    ['nama_variasi' => 'Jumbo', 'harga' => '']
];

$formKomponen = [
    ['produk_id' => '', 'jumlah' => 1],
    ['produk_id' => '', 'jumlah' => 1]
];

$bukaModal = false;

/* =====================================================
   PROSES HAPUS PRODUK
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'hapus'
) {
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($csrfToken, $token)) {
        $pesanError = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

        if (!$id || $id < 1) {
            $pesanError = 'ID produk tidak valid.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    SELECT gambar
                    FROM produk
                    WHERE id = ?
                ");
                $stmt->execute([$id]);

                $produkHapus = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$produkHapus) {
                    throw new Exception('Produk tidak ditemukan.');
                }

                $stmt = $pdo->prepare("
                    DELETE FROM produk
                    WHERE id = ?
                ");
                $stmt->execute([$id]);

                produkHapusGambar($produkHapus['gambar'], $uploadDir);

                $_SESSION['flash_produk_sukses'] = 'Produk berhasil dihapus.';
                produkRedirect();

            } catch (Throwable $e) {
                error_log('Hapus produk: ' . $e->getMessage());

                $pesanError = $e instanceof PDOException
                    ? 'Produk gagal dihapus. Produk mungkin masih digunakan dalam data lain.'
                    : $e->getMessage();
            }
        }
    }
}

/* =====================================================
   PROSES TAMBAH DAN EDIT PRODUK
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'simpan'
) {
    $bukaModal = true;

    $id = trim($_POST['id'] ?? '');

    $jenisProduk = $_POST['jenis_produk'] ?? 'biasa';

    $formData = [
        'id' => $id,
        'nama_produk' => trim($_POST['nama_produk'] ?? ''),
        'kategori_id' => trim($_POST['kategori_id'] ?? ''),
        'deskripsi' => trim($_POST['deskripsi'] ?? ''),
        'harga' => trim($_POST['harga'] ?? ''),
        'jenis_produk' => $jenisProduk,
        'tersedia' => isset($_POST['tersedia'])
            ? (int)$_POST['tersedia']
            : 0,
        'gambar' => ''
    ];

    $namaVariasi = $_POST['variasi_nama'] ?? [];
    $hargaVariasi = $_POST['variasi_harga'] ?? [];

    $komponenId = $_POST['komponen_id'] ?? [];
    $komponenJumlah = $_POST['komponen_jumlah'] ?? [];

    $formVariasi = [];

    if (is_array($namaVariasi) && is_array($hargaVariasi)) {
        foreach ($namaVariasi as $i => $nama) {
            $formVariasi[] = [
                'nama_variasi' => trim((string)$nama),
                'harga' => trim((string)($hargaVariasi[$i] ?? ''))
            ];
        }
    }

    $formKomponen = [];

    if (is_array($komponenId) && is_array($komponenJumlah)) {
        foreach ($komponenId as $i => $produkId) {
            $formKomponen[] = [
                'produk_id' => (string)$produkId,
                'jumlah' => (string)($komponenJumlah[$i] ?? 1)
            ];
        }
    }

    $gambarBaru = null;
    $gambarDatabase = null;
    $produkLama = null;

    try {
        /* Validasi CSRF */

        if (!is_string($_POST['csrf_token'] ?? null) ||
            !hash_equals($csrfToken, $_POST['csrf_token'])) {
            throw new Exception('Permintaan tidak valid. Silakan muat ulang halaman.');
        }

        /* Validasi umum */

        if ($formData['nama_produk'] === '') {
            throw new Exception('Nama produk wajib diisi.');
        }

        if (mb_strlen($formData['nama_produk']) > 150) {
            throw new Exception('Nama produk maksimal 150 karakter.');
        }

        if (!in_array($jenisProduk, ['biasa', 'variasi', 'combo'], true)) {
            throw new Exception('Jenis produk tidak valid.');
        }

        if (!in_array($formData['tersedia'], [0, 1], true)) {
            throw new Exception('Status produk tidak valid.');
        }

        if ($formData['kategori_id'] !== '' &&
            !ctype_digit($formData['kategori_id'])) {
            throw new Exception('Kategori yang dipilih tidak valid.');
        }

        if (mb_strlen($formData['deskripsi']) > 5000) {
            throw new Exception('Deskripsi produk terlalu panjang.');
        }

        /* Validasi harga dasar */

        if (
            $jenisProduk !== 'variasi' &&
            (
                $formData['harga'] === '' ||
                !is_numeric($formData['harga']) ||
                (float)$formData['harga'] < 0 ||
                (float)$formData['harga'] > 9999999999.99
            )
        ) {
            throw new Exception('Harga produk tidak valid.');
        }

        /* Validasi kategori */

        $kategoriId = null;

        if ($formData['kategori_id'] !== '') {
            $stmt = $pdo->prepare("
                SELECT id
                FROM kategori
                WHERE id = ?
            ");
            $stmt->execute([$formData['kategori_id']]);

            $kategoriId = $stmt->fetchColumn();

            if (!$kategoriId) {
                throw new Exception('Kategori tidak ditemukan.');
            }

            $kategoriId = (int)$kategoriId;
        }

        /* Ambil produk lama ketika edit */

        if ($id !== '') {
            if (!ctype_digit($id) || (int)$id < 1) {
                throw new Exception('ID produk tidak valid.');
            }

            $stmt = $pdo->prepare("
                SELECT *
                FROM produk
                WHERE id = ?
            ");
            $stmt->execute([$id]);

            $produkLama = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$produkLama) {
                throw new Exception('Produk yang ingin diedit tidak ditemukan.');
            }

            $gambarDatabase = $produkLama['gambar'];
        }

        /* =================================================
           VALIDASI PRODUK VARIASI
        ================================================= */

        $dataVariasi = [];
        $hargaDasar = 0;

        if ($jenisProduk === 'variasi') {
            if (!is_array($namaVariasi) || !is_array($hargaVariasi)) {
                throw new Exception('Data variasi tidak valid.');
            }

            if (count($namaVariasi) < 2) {
                throw new Exception('Produk variasi minimal memiliki dua pilihan.');
            }

            $namaTerpakai = [];

            foreach ($namaVariasi as $i => $nama) {
                $nama = trim((string)$nama);
                $harga = trim((string)($hargaVariasi[$i] ?? ''));

                if ($nama === '') {
                    throw new Exception('Nama setiap variasi wajib diisi.');
                }

                if (mb_strlen($nama) > 50) {
                    throw new Exception('Nama variasi maksimal 50 karakter.');
                }

                if (
                    $harga === '' ||
                    !is_numeric($harga) ||
                    (float)$harga < 0 ||
                    (float)$harga > 9999999999.99
                ) {
                    throw new Exception('Harga variasi ' . $nama . ' tidak valid.');
                }

                $kunciNama = mb_strtolower($nama);

                if (in_array($kunciNama, $namaTerpakai, true)) {
                    throw new Exception('Nama variasi tidak boleh sama.');
                }

                $namaTerpakai[] = $kunciNama;

                $dataVariasi[] = [
                    'nama_variasi' => $nama,
                    'harga' => (float)$harga
                ];
            }

            $hargaDasar = min(array_column($dataVariasi, 'harga'));
        }

        /* =================================================
           VALIDASI PRODUK COMBO
        ================================================= */

        $dataKomponen = [];

        if ($jenisProduk === 'combo') {
            if (
                !is_array($komponenId) ||
                !is_array($komponenJumlah) ||
                count($komponenId) !== 2
            ) {
                throw new Exception('Produk Combo harus memiliki tepat dua komponen.');
            }

            $idTerpakai = [];

            foreach ($komponenId as $i => $produkKomponen) {
                $produkKomponen = trim((string)$produkKomponen);
                $jumlah = $komponenJumlah[$i] ?? '';

                if (!ctype_digit($produkKomponen) || (int)$produkKomponen < 1) {
                    throw new Exception('Pilih kedua produk penyusun Combo.');
                }

                if (
                    !is_scalar($jumlah) ||
                    !preg_match('/^[1-9][0-9]*$/', (string)$jumlah) ||
                    (int)$jumlah > 9999
                ) {
                    throw new Exception('Jumlah komponen Combo harus lebih dari nol.');
                }

                if (in_array((int)$produkKomponen, $idTerpakai, true)) {
                    throw new Exception('Pilih dua produk penyusun yang berbeda.');
                }

                if ($id !== '' && (int)$produkKomponen === (int)$id) {
                    throw new Exception('Produk Combo tidak boleh menjadi komponennya sendiri.');
                }

                $idTerpakai[] = (int)$produkKomponen;

                $dataKomponen[] = [
                    'produk_id' => (int)$produkKomponen,
                    'jumlah' => (int)$jumlah
                ];
            }

            $stmt = $pdo->prepare("
                SELECT id, nama_produk
                FROM produk
                WHERE id IN (?, ?)
                  AND jenis_produk = 'biasa'
            ");
            $stmt->execute([
                $dataKomponen[0]['produk_id'],
                $dataKomponen[1]['produk_id']
            ]);

            $produkKomponenValid = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (count($produkKomponenValid) !== 2) {
                throw new Exception(
                    'Komponen Combo harus berupa produk biasa yang sudah terdaftar.'
                );
            }
        }

        /* =================================================
           UPLOAD GAMBAR
        ================================================= */

        if (
            isset($_FILES['gambar']) &&
            $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE
        ) {
            if ($_FILES['gambar']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('Upload gambar gagal.');
            }

            if ($_FILES['gambar']['size'] > 4 * 1024 * 1024) {
                throw new Exception('Ukuran gambar maksimal 4 MB.');
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['gambar']['tmp_name']);

            $formatDiizinkan = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($formatDiizinkan[$mime])) {
                throw new Exception('Format gambar harus JPG, PNG, atau WEBP.');
            }

            $namaFile = 'produk_' . bin2hex(random_bytes(12)) .
                '.' . $formatDiizinkan[$mime];

            if (!move_uploaded_file(
                $_FILES['gambar']['tmp_name'],
                $uploadDir . $namaFile
            )) {
                throw new Exception('Gambar gagal disimpan.');
            }

            $gambarBaru = $namaFile;
            $gambarDatabase = 'produk/' . $namaFile;
        }

        /* =================================================
           SIMPAN KE DATABASE
        ================================================= */

        $pdo->beginTransaction();

        if ($id !== '') {
            $stmt = $pdo->prepare("
                UPDATE produk
                SET
                    kategori_id = ?,
                    jenis_produk = ?,
                    nama_produk = ?,
                    deskripsi = ?,
                    harga = ?,
                    gambar = ?,
                    tersedia = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");

            $stmt->execute([
                $kategoriId,
                $jenisProduk,
                $formData['nama_produk'],
                $formData['deskripsi'] !== '' ? $formData['deskripsi'] : null,
                $jenisProduk === 'variasi' ? $hargaDasar : $formData['harga'],
                $gambarDatabase,
                $formData['tersedia'],
                $id
            ]);

            $produkIdTersimpan = (int)$id;

        } else {
            $stmt = $pdo->prepare("
                INSERT INTO produk (
                    kategori_id,
                    jenis_produk,
                    nama_produk,
                    deskripsi,
                    harga,
                    gambar,
                    tersedia
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $kategoriId,
                $jenisProduk,
                $formData['nama_produk'],
                $formData['deskripsi'] !== '' ? $formData['deskripsi'] : null,
                $jenisProduk === 'variasi' ? $hargaDasar : $formData['harga'],
                $gambarDatabase,
                $formData['tersedia']
            ]);

            $produkIdTersimpan = (int)$pdo->lastInsertId();
        }

        /* Bersihkan data variasi dan komponen lama */

        $stmt = $pdo->prepare("
            DELETE FROM produk_variasi
            WHERE produk_id = ?
        ");
        $stmt->execute([$produkIdTersimpan]);

        $stmt = $pdo->prepare("
            DELETE FROM produk_combo_detail
            WHERE produk_combo_id = ?
        ");
        $stmt->execute([$produkIdTersimpan]);

        /* Simpan variasi */

        if ($jenisProduk === 'variasi') {
            $stmtVariasi = $pdo->prepare("
                INSERT INTO produk_variasi (
                    produk_id,
                    nama_variasi,
                    harga
                )
                VALUES (?, ?, ?)
            ");

            foreach ($dataVariasi as $variasi) {
                $stmtVariasi->execute([
                    $produkIdTersimpan,
                    $variasi['nama_variasi'],
                    $variasi['harga']
                ]);
            }
        }

        /* Simpan komponen Combo */

        if ($jenisProduk === 'combo') {
            $stmtKomponen = $pdo->prepare("
                INSERT INTO produk_combo_detail (
                    produk_combo_id,
                    produk_id,
                    jumlah
                )
                VALUES (?, ?, ?)
            ");

            foreach ($dataKomponen as $komponen) {
                $stmtKomponen->execute([
                    $produkIdTersimpan,
                    $komponen['produk_id'],
                    $komponen['jumlah']
                ]);
            }
        }

        $pdo->commit();

        /* Hapus gambar lama setelah transaksi berhasil */

        if (
            $gambarBaru &&
            $produkLama &&
            !empty($produkLama['gambar'])
        ) {
            produkHapusGambar($produkLama['gambar'], $uploadDir);
        }

        $_SESSION['flash_produk_sukses'] = $id !== ''
            ? 'Produk berhasil diperbarui.'
            : 'Produk baru berhasil ditambahkan.';

        produkRedirect();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($gambarBaru) {
            produkHapusGambar('produk/' . $gambarBaru, $uploadDir);
        }

        error_log('Simpan produk: ' . $e->getMessage());

        $pesanError = $e instanceof PDOException
            ? 'Terjadi kesalahan database saat menyimpan produk. Periksa data dan struktur tabel.'
            : $e->getMessage();
    }
}

/* =====================================================
   DATA KATEGORI
===================================================== */

$stmt = $pdo->query("
    SELECT id, nama_kategori
    FROM kategori
    ORDER BY nama_kategori ASC
");

$kategoriList = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DATA PRODUK BIASA UNTUK KOMPONEN COMBO
===================================================== */

$produkKomponenList = $pdo->query("
    SELECT id, nama_produk
    FROM produk
    WHERE jenis_produk = 'biasa'
    ORDER BY nama_produk ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   MODE EDIT
===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM produk
            WHERE id = ?
        ");
        $stmt->execute([$editId]);

        $produkEdit = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($produkEdit) {
            $formData = $produkEdit;

            if (empty($formData['jenis_produk'])) {
                $formData['jenis_produk'] = 'biasa';
            }

            if ($formData['jenis_produk'] === 'variasi') {
                $stmt = $pdo->prepare("
                    SELECT nama_variasi, harga
                    FROM produk_variasi
                    WHERE produk_id = ?
                    ORDER BY id ASC
                ");
                $stmt->execute([$editId]);

                $formVariasi = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!$formVariasi) {
                    $formVariasi = [
                        ['nama_variasi' => 'Small', 'harga' => ''],
                        ['nama_variasi' => 'Jumbo', 'harga' => '']
                    ];
                }
            }

            if ($formData['jenis_produk'] === 'combo') {
                $stmt = $pdo->prepare("
                    SELECT produk_id, jumlah
                    FROM produk_combo_detail
                    WHERE produk_combo_id = ?
                    ORDER BY id ASC
                ");
                $stmt->execute([$editId]);

                $formKomponen = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!$formKomponen) {
                    $formKomponen = [
                        ['produk_id' => '', 'jumlah' => 1],
                        ['produk_id' => '', 'jumlah' => 1]
                    ];
                }
            }

            $bukaModal = true;
        }
    }
}

/* =====================================================
   PENCARIAN DAN FILTER
===================================================== */

$cari = trim($_GET['cari'] ?? '');
$filterKategori = trim($_GET['kategori'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterJenis = trim($_GET['jenis'] ?? '');

$sql = "
    SELECT
        p.*,
        k.nama_kategori
    FROM produk p
    LEFT JOIN kategori k ON p.kategori_id = k.id
    WHERE 1 = 1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND p.nama_produk LIKE ?";
    $params[] = '%' . $cari . '%';
}

if ($filterKategori !== '' && ctype_digit($filterKategori)) {
    $sql .= " AND p.kategori_id = ?";
    $params[] = (int)$filterKategori;
}

if ($filterStatus === 'tersedia') {
    $sql .= " AND p.tersedia = 1";
} elseif ($filterStatus === 'tidak') {
    $sql .= " AND p.tersedia = 0";
}

if (in_array($filterJenis, ['biasa', 'variasi', 'combo'], true)) {
    $sql .= " AND p.jenis_produk = ?";
    $params[] = $filterJenis;
}

$sql .= " ORDER BY p.created_at DESC, p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$produkList = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   AMBIL VARIASI DAN KOMBO UNTUK KARTU PRODUK
===================================================== */

foreach ($produkList as &$produk) {
    $produk['variasi'] = [];
    $produk['komponen'] = [];

    if ($produk['jenis_produk'] === 'variasi') {
        $stmt = $pdo->prepare("
            SELECT nama_variasi, harga
            FROM produk_variasi
            WHERE produk_id = ?
            ORDER BY id ASC
        ");
        $stmt->execute([$produk['id']]);

        $produk['variasi'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($produk['jenis_produk'] === 'combo') {
        $stmt = $pdo->prepare("
            SELECT
                p.nama_produk,
                d.jumlah
            FROM produk_combo_detail d
            JOIN produk p ON p.id = d.produk_id
            WHERE d.produk_combo_id = ?
            ORDER BY d.id ASC
        ");
        $stmt->execute([$produk['id']]);

        $produk['komponen'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
unset($produk);

/* =====================================================
   STATISTIK
===================================================== */

$statistik = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN tersedia = 1 THEN 1 ELSE 0 END) AS tersedia,
        SUM(CASE WHEN tersedia = 0 THEN 1 ELSE 0 END) AS tidak_tersedia
    FROM produk
")->fetch(PDO::FETCH_ASSOC);

$totalProduk = (int)($statistik['total'] ?? 0);
$totalTersedia = (int)($statistik['tersedia'] ?? 0);
$totalTidakTersedia = (int)($statistik['tidak_tersedia'] ?? 0);

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Produk | Warkop Terrace</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
:root {
    --bg:#1c130f;
    --sidebar:#160f0b;
    --panel:#291c15;
    --panel2:#33231a;
    --panel3:#3a281e;
    --gold:#c99b64;
    --gold-light:#e6c397;
    --cream:#f1e4d4;
    --muted:#a99178;
    --border:rgba(218,179,132,.13);
    --green:#a9bb91;
    --red:#d68d7b;
    --yellow:#dfb66f;
}

*{margin:0;padding:0;box-sizing:border-box}
body{background:var(--bg);color:var(--cream);font-family:'DM Sans',sans-serif}
a{color:inherit;text-decoration:none}
button,input,select,textarea{font-family:inherit}

.sidebar{
    position:fixed;top:0;left:0;z-index:100;
    width:255px;height:100vh;height:100dvh;
    background:var(--sidebar);border-right:1px solid var(--border);
    display:flex;flex-direction:column;padding:24px 17px;
    overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;
    scrollbar-width:thin;scrollbar-color:#75553a #160f0b
}
.sidebar::-webkit-scrollbar{width:5px}
.sidebar::-webkit-scrollbar-track{background:#160f0b}
.sidebar::-webkit-scrollbar-thumb{background:#75553a;border-radius:10px}
.sidebar::-webkit-scrollbar-thumb:hover{background:var(--gold)}
.brand{display:flex;align-items:center;gap:12px;padding:0 5px 24px;border-bottom:1px solid var(--border);flex-shrink:0}
.brand img{width:57px;height:57px;object-fit:contain}
.brand-name{font-family:'Playfair Display',serif;font-size:19px;color:var(--gold-light)}
.brand-sub{font-size:9px;letter-spacing:2px;color:#9d8165;margin-top:5px}
.menu-label{font-size:9px;font-weight:700;letter-spacing:2px;color:#846a53;margin:27px 11px 12px;flex-shrink:0}
.menu{display:flex;flex-direction:column;gap:6px;flex-shrink:0}
.menu a{display:flex;align-items:center;gap:13px;padding:13px 14px;border-radius:9px;color:#b6a28e;font-size:12px;transition:.25s}
.menu a i{width:18px;text-align:center;font-size:14px}
.menu a:hover{color:var(--gold-light);background:rgba(255,255,255,.05)}
.menu a.active{color:#f1d3a9;background:linear-gradient(100deg,#61452f,#39271d);box-shadow:inset 3px 0 var(--gold)}
.sidebar-bottom{margin-top:auto;padding-top:25px;flex-shrink:0}
.quote-card{padding:17px;border-radius:12px;border:1px solid var(--border);background:linear-gradient(145deg,#38271e,#241811);margin-bottom:15px}
.quote-card i{color:var(--gold);font-size:19px;margin-bottom:10px}
.quote-card p{font-family:'Playfair Display',serif;font-size:15px;line-height:1.5;color:#f0e0ce}
.quote-card small{display:block;color:#a88b6e;font-size:9px;letter-spacing:1.5px;margin-top:10px}

.main{margin-left:255px;padding:27px 35px 45px;min-height:100vh}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:32px}
.breadcrumb{font-size:11px;color:#927d68}
.breadcrumb span{color:var(--gold-light)}
.top-right{display:flex;align-items:center;gap:22px}
.date-pill{background:#261a13;border:1px solid var(--border);color:#c6ad91;border-radius:30px;padding:10px 15px;font-size:10px}
.date-pill i{color:var(--gold);margin-right:7px}
.profile{display:flex;align-items:center;gap:10px}
.avatar{width:39px;height:39px;border-radius:50%;background:linear-gradient(135deg,#c99b64,#68452c);display:grid;place-items:center;color:white;font-family:'Playfair Display',serif}
.profile-name{font-size:11px;font-weight:600}
.profile-role{color:var(--muted);font-size:9px;margin-top:4px}

.page-heading{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:26px}
.heading-kicker{color:var(--gold);font-size:9px;letter-spacing:3px;font-weight:700;margin-bottom:10px}
.page-heading h1{font-family:'Playfair Display',serif;font-size:34px;font-weight:500;color:#f3e4d2}
.page-heading p{color:var(--muted);font-size:11px;margin-top:8px;line-height:1.7}
.btn-primary{display:inline-flex;justify-content:center;align-items:center;gap:9px;padding:13px 19px;border:0;border-radius:9px;background:linear-gradient(110deg,#d3a66f,#a87948);color:#21150f;font-size:11px;font-weight:700;cursor:pointer;transition:.25s;white-space:nowrap}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(201,155,100,.18)}

.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px;margin-bottom:27px}
.stat-card{padding:19px 21px;border-radius:13px;border:1px solid var(--border);background:linear-gradient(145deg,#35241b,#291c15);display:flex;align-items:center;gap:15px;transition:.25s}
.stat-card:hover{transform:translateY(-3px);border-color:rgba(201,155,100,.35)}
.stat-icon{width:45px;height:45px;border-radius:11px;background:rgba(201,155,100,.14);display:grid;place-items:center;color:var(--gold-light);font-size:16px;flex-shrink:0}
.stat-label{color:#b59e87;font-size:10px}
.stat-value{color:#f5e7d7;font-family:'Playfair Display',serif;font-size:24px;font-weight:600;margin-top:5px}

.toolbar{padding:17px;border:1px solid var(--border);border-radius:13px;background:linear-gradient(145deg,#302119,#281b14);margin-bottom:22px}
.toolbar form{display:grid;grid-template-columns:minmax(180px,1.5fr) minmax(150px,1fr) minmax(140px,.8fr) minmax(130px,.8fr) auto auto;gap:10px}
.search-box{position:relative}
.search-box i{position:absolute;top:50%;left:14px;transform:translateY(-50%);color:#9f8469;font-size:12px}
.control{width:100%;min-height:42px;border:1px solid rgba(218,179,132,.15);border-radius:8px;outline:none;background:#211610;color:#ead8c4;padding:11px 13px;font-size:10px;transition:.2s}
.search-box .control{padding-left:36px}
.control:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(201,155,100,.08)}
.control::placeholder{color:#8d7762}
.control option{background:#211610;color:#ead8c4}
.btn-search,.btn-reset{min-height:42px;padding:0 16px;border-radius:8px;border:1px solid var(--border);cursor:pointer;font-size:10px;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:7px;transition:.2s}
.btn-search{background:#65472f;color:#f4dfc5}
.btn-search:hover{background:#805b3b}
.btn-reset{background:transparent;color:#bca58e}
.btn-reset:hover{background:rgba(255,255,255,.05);color:var(--gold-light)}

.product-section-head{display:flex;justify-content:space-between;align-items:end;margin-bottom:17px}
.product-section-head h2{font-family:'Playfair Display',serif;font-size:21px;font-weight:500;color:#f1e1cf}
.product-section-head p{font-size:10px;color:var(--muted);margin-top:5px}
.result-count{color:var(--gold-light);font-size:10px}
.product-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.product-card{min-width:0;overflow:hidden;border-radius:14px;border:1px solid var(--border);background:linear-gradient(145deg,#35241b,#261a13);transition:.25s}
.product-card:hover{transform:translateY(-4px);border-color:rgba(201,155,100,.4);box-shadow:0 12px 30px rgba(0,0,0,.14)}
.product-image{height:190px;position:relative;overflow:hidden;background:#211610}
.product-image img{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.product-card:hover .product-image img{transform:scale(1.05)}
.product-placeholder{width:100%;height:100%;display:grid;place-items:center;color:#76583e;font-size:38px;background:radial-gradient(circle at center,#493326,#211610)}
.status{position:absolute;top:12px;right:12px;padding:6px 10px;border-radius:20px;font-size:8px;font-weight:700;backdrop-filter:blur(10px)}
.status.available{color:#d0dfb9;background:rgba(51,77,43,.85)}
.status.unavailable{color:#f1c0b3;background:rgba(104,49,39,.9)}
.product-content{padding:17px}
.product-category{color:var(--gold);font-size:9px;letter-spacing:1.2px;text-transform:uppercase;margin-bottom:8px}
.product-name{color:#f3e4d2;font-family:'Playfair Display',serif;font-size:18px;font-weight:500;line-height:1.35;overflow-wrap:anywhere}
.product-description{color:#a99178;font-size:10px;line-height:1.6;margin-top:8px;min-height:32px;overflow-wrap:anywhere}
.product-type{display:inline-block;margin-top:10px;padding:5px 8px;border-radius:20px;background:rgba(201,155,100,.12);color:var(--gold-light);font-size:9px}
.product-detail{margin-top:10px;color:#c7ad91;font-size:10px;line-height:1.7}
.product-bottom{display:flex;justify-content:space-between;align-items:center;gap:10px;padding-top:15px;margin-top:13px;border-top:1px solid var(--border)}
.product-price{color:var(--gold-light);font-family:'Playfair Display',serif;font-size:17px;font-weight:600}
.product-actions{display:flex;gap:7px}
.action-btn{width:32px;height:32px;display:grid;place-items:center;border:1px solid var(--border);border-radius:8px;background:#3a281e;color:#d6b58d;cursor:pointer;transition:.2s;font-size:11px}
.action-btn:hover{background:#60432e;color:white}
.action-btn.delete:hover{background:#6a342c;border-color:#9d5548}

.empty-state{padding:65px 20px;text-align:center;border:1px dashed rgba(218,179,132,.22);border-radius:14px;background:rgba(48,33,25,.5)}
.empty-icon{width:65px;height:65px;border-radius:50%;background:rgba(201,155,100,.12);color:var(--gold-light);display:grid;place-items:center;margin:0 auto 17px;font-size:23px}
.empty-state h3{font-family:'Playfair Display',serif;font-size:21px;font-weight:500;color:#f0dfcc}
.empty-state p{color:var(--muted);font-size:10px;margin-top:8px}

.alert{padding:13px 16px;border-radius:9px;margin-bottom:18px;display:flex;align-items:center;gap:10px;font-size:11px}
.alert.success{background:rgba(92,122,70,.15);border:1px solid rgba(169,187,145,.25);color:#c4d5ac}
.alert.error{background:rgba(153,65,52,.15);border:1px solid rgba(214,141,123,.25);color:#e8ad9e}

.modal{position:fixed;inset:0;z-index:200;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(0,0,0,.72);backdrop-filter:blur(5px)}
.modal.show{display:flex}
.modal-content{width:100%;max-width:680px;max-height:90vh;overflow-y:auto;border-radius:15px;border:1px solid rgba(218,179,132,.2);background:linear-gradient(145deg,#35241b,#211610);box-shadow:0 25px 70px rgba(0,0,0,.45);animation:modalMasuk .25s ease}
@keyframes modalMasuk{from{opacity:0;transform:translateY(15px)}to{opacity:1;transform:translateY(0)}}
.modal-header{padding:22px 25px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
.modal-header h2{font-family:'Playfair Display',serif;font-size:23px;font-weight:500;color:#f1e1cf}
.modal-header p{color:var(--muted);font-size:10px;margin-top:5px}
.close-modal{width:34px;height:34px;display:grid;place-items:center;border:1px solid var(--border);border-radius:8px;background:#2a1b13;color:#c9a984;cursor:pointer}
.close-modal:hover{background:#523729;color:white}
.modal-body{padding:24px 25px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:17px}
.form-group{min-width:0}
.form-group.full{grid-column:1/-1}
.form-group label{display:block;color:#d5bea3;font-size:10px;font-weight:600;margin-bottom:8px}
.form-group label span{color:#d68d7b}
.form-group textarea{resize:vertical;min-height:90px}
.form-group input[type=file]{padding:9px}
.form-hint{color:#8f7862;font-size:9px;margin-top:7px;line-height:1.5}
.current-image{width:95px;height:75px;border-radius:8px;object-fit:cover;margin-top:10px;border:1px solid var(--border)}
.modal-footer{display:flex;justify-content:flex-end;gap:10px;padding-top:22px;margin-top:22px;border-top:1px solid var(--border)}
.btn-cancel{padding:12px 17px;border:1px solid var(--border);border-radius:8px;background:transparent;color:#c5ad94;font-size:10px;cursor:pointer}
.btn-cancel:hover{background:rgba(255,255,255,.05)}
.btn-save{padding:12px 19px;border:0;border-radius:8px;background:linear-gradient(110deg,#d3a66f,#a87948);color:#21150f;font-size:10px;font-weight:700;cursor:pointer}
.btn-save:hover{filter:brightness(1.1)}

.dynamic-section{display:none;grid-column:1/-1;padding:16px;border:1px solid var(--border);border-radius:11px;background:rgba(28,19,15,.55)}
.dynamic-section.show{display:block}
.dynamic-title{font-family:'Playfair Display',serif;color:var(--gold-light);font-size:16px;margin-bottom:7px}
.dynamic-help{font-size:10px;color:var(--muted);line-height:1.6;margin-bottom:14px}
.dynamic-row{display:grid;grid-template-columns:1fr 1fr auto;gap:9px;align-items:end;margin-bottom:10px}
.dynamic-row.combo-row{grid-template-columns:1.5fr .7fr}
.dynamic-row .remove-row{height:42px;width:42px;border:1px solid rgba(214,141,123,.25);border-radius:8px;background:rgba(214,141,123,.1);color:#e4a294;cursor:pointer}
.add-row{border:1px solid var(--border);border-radius:8px;background:#3a281e;color:var(--gold-light);padding:10px 13px;font-size:10px;cursor:pointer;margin-top:5px}
.add-row:hover{background:#503727}
.price-preview{color:var(--gold-light);font-size:10px;margin-top:10px}

.mobile-toggle{display:none;padding:9px 12px;border:1px solid var(--border);border-radius:8px;color:var(--gold-light);background:var(--panel2);cursor:pointer}
.sidebar-overlay{display:none}

@media(max-width:1350px){
    .product-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    .toolbar form{grid-template-columns:repeat(3,minmax(0,1fr))}
    .search-box{grid-column:span 2}
}
@media(max-width:1050px){
    .main{padding:24px}
    .stats{grid-template-columns:repeat(3,minmax(0,1fr))}
}
@media(max-width:760px){
    .sidebar{transform:translateX(-100%);transition:transform .3s ease}
    .sidebar.open{transform:translateX(0)}
    .sidebar-overlay.show{display:block;position:fixed;inset:0;z-index:90;background:rgba(0,0,0,.65)}
    .main{margin-left:0;padding:18px 14px 30px}
    .mobile-toggle{display:block}
    .topbar{gap:10px;margin-bottom:27px}
    .top-right{gap:10px}
    .date-pill{display:none}
    .page-heading{align-items:flex-start;flex-direction:column}
    .page-heading h1{font-size:30px}
    .stats{grid-template-columns:1fr;gap:10px}
    .product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
    .product-image{height:150px}
    .product-content{padding:13px}
    .product-name{font-size:16px}
    .product-price{font-size:14px}
    .toolbar form{grid-template-columns:1fr 1fr}
    .search-box{grid-column:1/-1}
}
@media(max-width:480px){
    .product-grid{grid-template-columns:1fr}
    .product-image{height:200px}
    .toolbar form{grid-template-columns:1fr}
    .search-box{grid-column:auto}
    .form-grid{grid-template-columns:1fr}
    .form-group.full{grid-column:auto}
    .modal{padding:10px}
    .modal-body{padding:18px}
    .modal-header{padding:18px}
    .product-section-head{align-items:flex-start;flex-direction:column;gap:8px}
    .dynamic-row{grid-template-columns:1fr 1fr}
    .dynamic-row .remove-row{grid-column:1/-1;width:100%}
}
</style>
</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<aside class="sidebar" id="sidebar">
    <div class="brand">
        <img src="../assets/images/logo-warkop-terrace.png" alt="Warkop Terrace">
        <div>
            <div class="brand-name">Warkop Terrace</div>
            <div class="brand-sub">COFFEE & EATERY</div>
        </div>
    </div>

    <div class="menu-label">MAIN MENU</div>
    <nav class="menu">
        <a href="dashboard.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a href="transaksi.php"><i class="fa-solid fa-receipt"></i>Transaksi</a>
        <a href="produk.php" class="active"><i class="fa-solid fa-mug-hot"></i>Produk</a>
        <a href="kategori.php"><i class="fa-solid fa-layer-group"></i>Kategori</a>
        <a href="stok.php"><i class="fa-solid fa-boxes-stacked"></i>Manajemen Stok</a>
    </nav>

    <div class="menu-label">MANAGEMENT</div>
    <nav class="menu">
        <a href="laporan.php"><i class="fa-solid fa-chart-line"></i>Laporan</a>
        <a href="pengguna.php"><i class="fa-solid fa-users"></i>Pengguna</a>
        <a href="pengaturan.php"><i class="fa-solid fa-gear"></i>Pengaturan</a>
    </nav>

    <div class="sidebar-bottom">
        <div class="quote-card">
            <i class="fa-solid fa-mug-hot"></i>
            <p>Good coffee,<br>good mood,<br>good day.</p>
            <small>YOUR DAILY COFFEE MOMENT</small>
        </div>
        <nav class="menu">
            <a href="../auth/logout.php" onclick="return confirm('Yakin ingin keluar?')">
                <i class="fa-solid fa-right-from-bracket"></i>Keluar
            </a>
        </nav>
    </div>
</aside>

<main class="main">

    <header class="topbar">
        <div style="display:flex;align-items:center;gap:13px">
            <button class="mobile-toggle" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="breadcrumb">Warkop Terrace / <span>Produk</span></div>
        </div>

        <div class="top-right">
            <div class="date-pill">
                <i class="fa-regular fa-calendar"></i>
                <?= date('d F Y') ?>
            </div>
            <div class="profile">
                <div class="avatar">
                    <?= produkAman(strtoupper(substr($namaAdmin, 0, 1))) ?>
                </div>
                <div>
                    <div class="profile-name"><?= produkAman($namaAdmin) ?></div>
                    <div class="profile-role">Administrator</div>
                </div>
            </div>
        </div>
    </header>

    <section class="page-heading">
        <div>
            <div class="heading-kicker">WARKOP TERRACE MANAGEMENT</div>
            <h1>Our Products</h1>
            <p>Kelola menu dan produk terbaik Warkop Terrace dengan mudah dalam satu tempat.</p>
        </div>

        <button class="btn-primary" onclick="bukaTambah()">
            <i class="fa-solid fa-plus"></i>Tambah Produk
        </button>
    </section>

    <?php if ($pesanSukses): ?>
        <div class="alert success">
            <i class="fa-solid fa-circle-check"></i>
            <?= produkAman($pesanSukses) ?>
        </div>
    <?php endif; ?>

    <?php if ($pesanError): ?>
        <div class="alert error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= produkAman($pesanError) ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-mug-hot"></i></div>
            <div>
                <div class="stat-label">Total Produk</div>
                <div class="stat-value"><?= number_format($totalProduk, 0, ',', '.') ?></div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
            <div>
                <div class="stat-label">Produk Tersedia</div>
                <div class="stat-value"><?= number_format($totalTersedia, 0, ',', '.') ?></div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-circle-xmark"></i></div>
            <div>
                <div class="stat-label">Tidak Tersedia</div>
                <div class="stat-value"><?= number_format($totalTidakTersedia, 0, ',', '.') ?></div>
            </div>
        </div>
    </section>

    <section class="toolbar">
        <form action="produk.php" method="GET">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" name="cari" class="control"
                       placeholder="Cari nama produk..."
                       value="<?= produkAman($cari) ?>">
            </div>

            <select name="kategori" class="control">
                <option value="">Semua Kategori</option>
                <?php foreach ($kategoriList as $kategori): ?>
                    <option value="<?= (int)$kategori['id'] ?>"
                        <?= $filterKategori == $kategori['id'] ? 'selected' : '' ?>>
                        <?= produkAman($kategori['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status" class="control">
                <option value="">Semua Status</option>
                <option value="tersedia" <?= $filterStatus === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                <option value="tidak" <?= $filterStatus === 'tidak' ? 'selected' : '' ?>>Tidak Tersedia</option>
            </select>

            <select name="jenis" class="control">
                <option value="">Semua Jenis</option>
                <option value="biasa" <?= $filterJenis === 'biasa' ? 'selected' : '' ?>>Produk Biasa</option>
                <option value="variasi" <?= $filterJenis === 'variasi' ? 'selected' : '' ?>>Produk Variasi</option>
                <option value="combo" <?= $filterJenis === 'combo' ? 'selected' : '' ?>>Produk Combo</option>
            </select>

            <button type="submit" class="btn-search">
                <i class="fa-solid fa-filter"></i>Filter
            </button>

            <a href="produk.php" class="btn-reset">
                <i class="fa-solid fa-rotate-left"></i>Reset
            </a>
        </form>
    </section>

    <section>
        <div class="product-section-head">
            <div>
                <h2>Product Collection</h2>
                <p>Daftar menu yang tersedia di Warkop Terrace</p>
            </div>
            <div class="result-count"><?= count($produkList) ?> produk ditemukan</div>
        </div>

        <?php if (count($produkList) > 0): ?>
            <div class="product-grid">

                <?php foreach ($produkList as $produk): ?>
                    <?php
                    $gambar = '';

                    if (!empty($produk['gambar'])) {
                        $namaGambar = basename(str_replace('\\', '/', $produk['gambar']));
                        if (is_file($uploadDir . $namaGambar)) {
                            $gambar = $uploadUrl . rawurlencode($namaGambar);
                        }
                    }

                    $jenisLabel = [
                        'biasa' => 'Produk Biasa',
                        'variasi' => 'Produk Variasi',
                        'combo' => 'Produk Combo'
                    ][$produk['jenis_produk']] ?? 'Produk';
                    ?>

                    <article class="product-card">
                        <div class="product-image">
                            <?php if ($gambar): ?>
                                <img src="<?= produkAman($gambar) ?>"
                                     alt="<?= produkAman($produk['nama_produk']) ?>"
                                     loading="lazy">
                            <?php else: ?>
                                <div class="product-placeholder">
                                    <i class="fa-solid fa-mug-hot"></i>
                                </div>
                            <?php endif; ?>

                            <?php if ((int)$produk['tersedia'] === 1): ?>
                                <span class="status available">
                                    <i class="fa-solid fa-circle-check"></i> Tersedia
                                </span>
                            <?php else: ?>
                                <span class="status unavailable">
                                    <i class="fa-solid fa-circle-xmark"></i> Tidak Tersedia
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="product-content">
                            <div class="product-category">
                                <?= produkAman($produk['nama_kategori'] ?? 'Tanpa Kategori') ?>
                            </div>

                            <h3 class="product-name">
                                <?= produkAman($produk['nama_produk']) ?>
                            </h3>

                            <p class="product-description">
                                <?= produkAman($produk['deskripsi'] ?: 'Belum ada deskripsi produk.') ?>
                            </p>

                            <span class="product-type"><?= produkAman($jenisLabel) ?></span>

                            <?php if ($produk['jenis_produk'] === 'variasi'): ?>
                                <div class="product-detail">
                                    <?php foreach ($produk['variasi'] as $variasi): ?>
                                        <div>
                                            <?= produkAman($variasi['nama_variasi']) ?>:
                                            <strong><?= produkRupiah($variasi['harga']) ?></strong>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                            <?php elseif ($produk['jenis_produk'] === 'combo'): ?>
                                <div class="product-detail">
                                    <strong>Isi paket:</strong>
                                    <?php foreach ($produk['komponen'] as $komponen): ?>
                                        <div>
                                            <?= (int)$komponen['jumlah'] ?>x
                                            <?= produkAman($komponen['nama_produk']) ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="product-bottom">
                                <div class="product-price">
                                    <?php if ($produk['jenis_produk'] === 'variasi' && count($produk['variasi']) > 0): ?>
                                        Mulai <?= produkRupiah(min(array_column($produk['variasi'], 'harga'))) ?>
                                    <?php else: ?>
                                        <?= produkRupiah($produk['harga']) ?>
                                    <?php endif; ?>
                                </div>

                                <div class="product-actions">
                                    <a href="produk.php?edit=<?= (int)$produk['id'] ?>"
                                       class="action-btn" title="Edit Produk">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>

                                    <form method="POST" action="produk.php"
                                          onsubmit="return confirm('Yakin ingin menghapus produk ini?')">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id" value="<?= (int)$produk['id'] ?>">
                                        <input type="hidden" name="csrf_token" value="<?= produkAman($csrfToken) ?>">

                                        <button type="submit" class="action-btn delete" title="Hapus Produk">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>

            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-mug-hot"></i></div>
                <h3>Belum Ada Produk</h3>
                <p>Produk yang kamu cari belum tersedia. Coba tambahkan produk baru atau ubah filter pencarian.</p>
            </div>
        <?php endif; ?>
    </section>

</main>

<!-- =====================================================
     MODAL TAMBAH / EDIT PRODUK
===================================================== -->

<div class="modal <?= $bukaModal || isset($_GET['tambah']) ? 'show' : '' ?>" id="produkModal">
    <div class="modal-content">

        <div class="modal-header">
            <div>
                <h2><?= !empty($formData['id']) ? 'Edit Product' : 'Add New Product' ?></h2>
                <p>Lengkapi informasi produk Warkop Terrace.</p>
            </div>

            <button type="button" class="close-modal" onclick="tutupModal()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="modal-body">
            <form action="produk.php" method="POST" enctype="multipart/form-data">

                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id" value="<?= produkAman($formData['id'] ?? '') ?>">
                <input type="hidden" name="csrf_token" value="<?= produkAman($csrfToken) ?>">

                <div class="form-grid">

                    <div class="form-group full">
                        <label>Nama Produk <span>*</span></label>
                        <input type="text" name="nama_produk" class="control"
                               placeholder="Contoh: Caramel Latte"
                               maxlength="150" required
                               value="<?= produkAman($formData['nama_produk'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Kategori Produk</label>
                        <select name="kategori_id" class="control">
                            <option value="">Pilih Kategori</option>
                            <?php foreach ($kategoriList as $kategori): ?>
                                <option value="<?= (int)$kategori['id'] ?>"
                                    <?= ($formData['kategori_id'] ?? '') == $kategori['id'] ? 'selected' : '' ?>>
                                    <?= produkAman($kategori['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <?php if (count($kategoriList) === 0): ?>
                            <p class="form-hint">
                                Belum ada kategori.
                                <a href="kategori.php" style="color:var(--gold-light)">Tambahkan kategori.</a>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label>Jenis Produk <span>*</span></label>
                        <select name="jenis_produk" id="jenisProduk" class="control"
                                onchange="aturJenisProduk()" required>
                            <option value="biasa" <?= ($formData['jenis_produk'] ?? 'biasa') === 'biasa' ? 'selected' : '' ?>>Produk Biasa</option>
                            <option value="variasi" <?= ($formData['jenis_produk'] ?? '') === 'variasi' ? 'selected' : '' ?>>Produk Variasi</option>
                            <option value="combo" <?= ($formData['jenis_produk'] ?? '') === 'combo' ? 'selected' : '' ?>>Produk Combo</option>
                        </select>
                    </div>

                    <div class="form-group full" id="hargaBiasa">
                        <label id="labelHarga">Harga Produk <span>*</span></label>
                        <input type="number" name="harga" id="inputHarga" class="control"
                               placeholder="Contoh: 18000"
                               min="0" max="9999999999.99" step="0.01"
                               value="<?= produkAman($formData['harga'] ?? '') ?>">
                        <p class="form-hint" id="bantuanHarga">Masukkan harga jual produk.</p>
                    </div>

                    <!-- BAGIAN VARIASI -->

                    <div class="dynamic-section" id="bagianVariasi">
                        <div class="dynamic-title">
                            <i class="fa-solid fa-sliders"></i> Pilihan Variasi Produk
                        </div>

                        <p class="dynamic-help">
                            Tambahkan pilihan ukuran atau variasi beserta harga masing-masing.
                            Contoh: Small dan Jumbo. Stok menggunakan stok produk induk yang sama.
                        </p>

                        <div id="daftarVariasi">
                            <?php foreach ($formVariasi as $variasi): ?>
                                <div class="dynamic-row">
                                    <div class="form-group">
                                        <label>Nama Variasi</label>
                                        <input type="text" name="variasi_nama[]" class="control"
                                               maxlength="50"
                                               placeholder="Contoh: Small"
                                               value="<?= produkAman($variasi['nama_variasi'] ?? '') ?>">
                                    </div>

                                    <div class="form-group">
                                        <label>Harga Variasi</label>
                                        <input type="number" name="variasi_harga[]" class="control"
                                               min="0" step="0.01"
                                               placeholder="Contoh: 15000"
                                               value="<?= produkAman($variasi['harga'] ?? '') ?>">
                                    </div>

                                    <button type="button" class="remove-row"
                                            onclick="hapusBaris(this)" title="Hapus variasi">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="button" class="add-row" onclick="tambahVariasi()">
                            <i class="fa-solid fa-plus"></i> Tambah Variasi
                        </button>
                    </div>

                    <!-- BAGIAN COMBO -->

                    <div class="dynamic-section" id="bagianCombo">
                        <div class="dynamic-title">
                            <i class="fa-solid fa-box-open"></i> Komponen Paket Combo
                        </div>

                        <p class="dynamic-help">
                            Pilih tepat dua produk biasa sebagai isi paket Combo.
                            Jumlah menunjukkan berapa unit produk yang digunakan untuk satu paket.
                        </p>

                        <div id="daftarKomponen">
                            <?php foreach ($formKomponen as $komponen): ?>
                                <div class="dynamic-row combo-row">
                                    <div class="form-group">
                                        <label>Produk Penyusun</label>
                                        <select name="komponen_id[]" class="control">
                                            <option value="">Pilih Produk</option>
                                            <?php foreach ($produkKomponenList as $pilihan): ?>
                                                <option value="<?= (int)$pilihan['id'] ?>"
                                                    <?= ($komponen['produk_id'] ?? '') == $pilihan['id'] ? 'selected' : '' ?>>
                                                    <?= produkAman($pilihan['nama_produk']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label>Jumlah per Paket</label>
                                        <input type="number" name="komponen_jumlah[]" class="control"
                                               min="1" max="9999" step="1"
                                               value="<?= produkAman($komponen['jumlah'] ?? 1) ?>">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <p class="form-hint">
                            Untuk saat ini Combo menggunakan dua produk penyusun tetap.
                            Produk penyusun harus berupa produk biasa, bukan Combo atau variasi.
                        </p>
                    </div>

                    <div class="form-group full">
                        <label>Deskripsi Produk</label>
                        <textarea name="deskripsi" class="control"
                                  placeholder="Ceritakan sedikit tentang produk ini..."><?= produkAman($formData['deskripsi'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group full">
                        <label>Foto Produk</label>
                        <input type="file" name="gambar" class="control"
                               accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">

                        <p class="form-hint">
                            Format JPG, PNG, atau WEBP. Maksimal 4 MB.
                            Kosongkan jika tidak ingin mengganti foto.
                        </p>

                        <?php if (!empty($formData['gambar'])): ?>
                            <?php
                            $gambarLama = basename(str_replace('\\', '/', $formData['gambar']));
                            $pathGambarLama = $uploadDir . $gambarLama;
                            ?>
                            <?php if (is_file($pathGambarLama)): ?>
                                <img src="<?= produkAman($uploadUrl . rawurlencode($gambarLama)) ?>"
                                     alt="Foto produk sebelumnya" class="current-image">
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="form-group full">
                        <label>Status Produk</label>
                        <select name="tersedia" class="control">
                            <option value="1" <?= (int)($formData['tersedia'] ?? 1) === 1 ? 'selected' : '' ?>>Tersedia</option>
                            <option value="0" <?= (int)($formData['tersedia'] ?? 1) === 0 ? 'selected' : '' ?>>Tidak Tersedia</option>
                        </select>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-cancel" onclick="tutupModal()">Batal</button>
                    <button type="submit" class="btn-save">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <?= !empty($formData['id']) ? 'Simpan Perubahan' : 'Simpan Produk' ?>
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

const produkModal = document.getElementById('produkModal');

function bukaTambah() {
    window.location.href = 'produk.php?tambah=1';
}

function tutupModal() {
    produkModal.classList.remove('show');

    if (
        window.location.search.includes('edit=') ||
        window.location.search.includes('tambah=')
    ) {
        window.location.href = 'produk.php';
    }
}

produkModal.addEventListener('click', function(e) {
    if (e.target === produkModal) {
        tutupModal();
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && produkModal.classList.contains('show')) {
        tutupModal();
    }
});

/* JENIS PRODUK */

function aturJenisProduk() {
    const jenis = document.getElementById('jenisProduk').value;

    const bagianHarga = document.getElementById('hargaBiasa');
    const bagianVariasi = document.getElementById('bagianVariasi');
    const bagianCombo = document.getElementById('bagianCombo');

    const inputHarga = document.getElementById('inputHarga');

    bagianHarga.style.display = jenis === 'variasi' ? 'none' : 'block';
    bagianVariasi.classList.toggle('show', jenis === 'variasi');
    bagianCombo.classList.toggle('show', jenis === 'combo');

    inputHarga.required = jenis !== 'variasi';

    if (jenis === 'combo') {
        document.getElementById('labelHarga').innerHTML =
            'Harga Paket Combo <span>*</span>';

        document.getElementById('bantuanHarga').textContent =
            'Masukkan harga jual untuk satu paket Combo.';
    } else {
        document.getElementById('labelHarga').innerHTML =
            'Harga Produk <span>*</span>';

        document.getElementById('bantuanHarga').textContent =
            'Masukkan harga jual produk.';
    }

    aturValidasiBagian();
}

/* VALIDASI FIELD BAGIAN DINAMIS */

function aturValidasiBagian() {
    const jenis = document.getElementById('jenisProduk').value;

    document.querySelectorAll('#bagianVariasi input').forEach(input => {
        input.required = jenis === 'variasi';
        input.disabled = jenis !== 'variasi';
    });

    document.querySelectorAll('#bagianCombo select, #bagianCombo input').forEach(input => {
        input.required = jenis === 'combo';
        input.disabled = jenis !== 'combo';
    });
}

/* TAMBAH VARIASI */

function tambahVariasi() {
    const container = document.getElementById('daftarVariasi');

    const row = document.createElement('div');
    row.className = 'dynamic-row';

    row.innerHTML = `
        <div class="form-group">
            <label>Nama Variasi</label>
            <input type="text" name="variasi_nama[]" class="control"
                   maxlength="50" placeholder="Contoh: Extra Large" required>
        </div>

        <div class="form-group">
            <label>Harga Variasi</label>
            <input type="number" name="variasi_harga[]" class="control"
                   min="0" step="0.01" placeholder="Contoh: 20000" required>
        </div>

        <button type="button" class="remove-row"
                onclick="hapusBaris(this)" title="Hapus variasi">
            <i class="fa-solid fa-trash"></i>
        </button>
    `;

    container.appendChild(row);
    aturValidasiBagian();
}

/* HAPUS BARIS */

function hapusBaris(button) {
    const row = button.closest('.dynamic-row');
    const container = row.parentElement;

    if (container.children.length <= 2) {
        alert('Minimal harus ada dua variasi atau dua komponen Combo.');
        return;
    }

    row.remove();
}

/* INIT */

aturJenisProduk();

<?php if (isset($_GET['tambah']) && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
produkModal.classList.add('show');
<?php endif; ?>

</script>

</body>
</html>
