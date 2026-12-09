<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

$isLoggedIn  = is_logged_in();
$userNama    = $_SESSION['nama_lengkap'] ?? '';
$userInisial = $_SESSION['inisial'] ?? '';
$userRole    = $_SESSION['role'] ?? '';

// Ambil parameter filter/pencarian dari GET dengan aman
$q        = trim($_GET['q'] ?? '');
$kategori = trim($_GET['kategori'] ?? 'Semua');
$lokasi   = trim($_GET['lokasi'] ?? 'Semua');
$status   = trim($_GET['status'] ?? 'Semua');

// Whitelist nilai yang diizinkan
$allowedLokasi = ['Semua', 'Gedung U201', 'Lab', 'Bengkel', 'Pendopo'];
if (!in_array($lokasi, $allowedLokasi, true)) {
    $lokasi = 'Semua';
}

$allowedStatus = ['Semua', 'Hilang', 'Ditemukan', 'Dikembalikan'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'Semua';
}

// Ambil daftar kategori dari database (fallback jika kosong)
$kategoriList = [];
try {
    $stmtKat = $pdo->query("SELECT id_kategori, nama_kategori FROM kategori ORDER BY id_kategori ASC");
    $kategoriList = $stmtKat->fetchAll();
} catch (PDOException $e) {
    $kategoriList = [];
}

// Statistik real dari tabel barang (0 jika kosong)
$totalLaporan = 0;
$totalHilang = 0;
$totalDitemukan = 0;
$totalDikembalikan = 0;

try {
    $stmtStat = $pdo->query("
        SELECT
            COUNT(*) AS total_semua,
            SUM(CASE WHEN status = 'Hilang' THEN 1 ELSE 0 END) AS jml_hilang,
            SUM(CASE WHEN status IN ('Ditemukan', 'Dalam Klaim') THEN 1 ELSE 0 END) AS jml_ditemukan,
            SUM(CASE WHEN status = 'Dikembalikan' THEN 1 ELSE 0 END) AS jml_dikembalikan
        FROM barang
    ");
    $rowStat = $stmtStat->fetch();
    if ($rowStat) {
        $totalLaporan      = (int) ($rowStat['total_semua'] ?? 0);
        $totalHilang       = (int) ($rowStat['jml_hilang'] ?? 0);
        $totalDitemukan    = (int) ($rowStat['jml_ditemukan'] ?? 0);
        $totalDikembalikan = (int) ($rowStat['jml_dikembalikan'] ?? 0);
    }
} catch (PDOException $e) {
    // Biarkan 0 jika query gagal
}

// Query daftar barang (dikosongkan dengan LIMIT 0 agar daftar barang kosong dulu)
$items = [];
try {
    $sql = "
        SELECT b.id_barang, b.nama_barang, b.lokasi, b.tanggal_kejadian, b.status, b.ikon, b.foto,
               k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
        WHERE 1=1
    ";
    $params = [];

    if ($q !== '') {
        $sql .= " AND (b.nama_barang LIKE :q OR b.lokasi LIKE :q2)";
        $params[':q']  = '%' . $q . '%';
        $params[':q2'] = '%' . $q . '%';
    }

    if ($kategori !== '' && $kategori !== 'Semua') {
        $sql .= " AND k.nama_kategori = :kategori";
        $params[':kategori'] = $kategori;
    }

    if ($lokasi !== 'Semua') {
        $sql .= " AND b.lokasi = :lokasi";
        $params[':lokasi'] = $lokasi;
    }

    if ($status !== 'Semua') {
        $sql .= " AND b.status = :status";
        $params[':status'] = $status;
    }

    $sql .= " ORDER BY b.created_at DESC LIMIT 0";

    $stmtItems = $pdo->prepare($sql);
    $stmtItems->execute($params);
    $items = $stmtItems->fetchAll();
} catch (PDOException $e) {
    $items = [];
}

$laporHref = $isLoggedIn ? 'lapor.php' : 'login.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cari Barang - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .item-card { transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .item-card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.06); }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex flex-col min-h-screen">

    <!-- NAVBAR -->
    <header class="bg-white border-b border-slate-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-20 flex items-center justify-between gap-2">
            <a href="index.php" class="flex items-center gap-3 min-w-0">
                <img src="logo.jpg" onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');" alt="Logo Smart Lost & Found Polmed" class="w-10 h-10 rounded-full object-cover border border-slate-200 flex-shrink-0">
                <div class="hidden w-10 h-10 rounded-full bg-blue-600 text-white font-bold text-sm flex items-center justify-center flex-shrink-0">SLF</div>
                <div class="truncate">
                    <h1 class="font-bold text-slate-900 leading-tight text-sm sm:text-base truncate">Smart Lost & Found Polmed</h1>
                    <p class="text-[10px] sm:text-xs text-slate-500 truncate">Politeknik Negeri Medan</p>
                </div>
            </a>

            <?php if (!$isLoggedIn): ?>
                <!-- Menu Tengah Sebelum Login -->
                <nav class="hidden md:flex items-center gap-8 text-sm font-medium text-slate-600">
                    <a href="index.php" class="hover:text-blue-600 transition">Halaman Utama</a>
                    <a href="beranda.php" class="text-blue-600 font-bold border-b-2 border-blue-600 py-1">Cari Barang</a>
                </nav>

                <!-- Tombol Auth Sebelum Login -->
                <div class="flex items-center gap-2 sm:gap-4 text-sm font-semibold flex-shrink-0">
                    <a href="login.php" class="text-blue-600 hover:text-blue-700 px-2 py-2 text-xs sm:text-sm">Login</a>
                    <a href="login.php" class="bg-blue-600 hover:bg-blue-700 text-white px-3 sm:px-5 py-2.5 rounded-lg flex items-center gap-1.5 transition shadow-sm text-xs sm:text-sm">
                        <span>+</span>
                        <span class="hidden sm:inline">Buat Laporan</span>
                    </a>
                </div>
            <?php else: ?>
                <!-- Menu Tengah Sesudah Login -->
                <nav class="hidden md:flex items-center gap-8 text-sm font-medium text-slate-600">
                    <a href="beranda.php" class="text-blue-600 font-bold border-b-2 border-blue-600 py-1">Beranda</a>
                    <a href="laporan_saya.php" class="hover:text-blue-600 transition">Laporan saya</a>
                    <a href="chat.php" class="hover:text-blue-600 transition">Pesan</a>
                    <?php if ($userRole === 'Admin'): ?>
                        <a href="admin/dashboard.php" class="hover:text-blue-600 transition">Admin</a>
                    <?php endif; ?>
                </nav>

                <!-- Profil & Logout Sesudah Login -->
                <div class="flex items-center gap-2 sm:gap-3">
                    <a href="laporan_saya.php" title="Lihat Profil & Laporan Saya" class="flex items-center gap-2 bg-slate-50 hover:bg-slate-100 border border-slate-200 px-2.5 py-1.5 rounded-full transition">
                        <span class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center"><?= e($userInisial) ?></span>
                        <span class="hidden lg:inline text-xs font-semibold text-slate-700 max-w-[110px] truncate"><?= e($userNama) ?></span>
                    </a>
                    <a href="lapor.php" class="bg-blue-600 hover:bg-blue-700 text-white px-3 sm:px-4 py-2.5 rounded-lg flex items-center gap-1.5 transition shadow-sm text-xs sm:text-sm">
                        <span>+</span>
                        <span class="hidden sm:inline">Buat Laporan</span>
                    </a>
                    <a href="logout.php" class="text-xs font-semibold text-rose-600 hover:bg-rose-50 px-2.5 py-2 rounded-lg transition">Logout</a>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- MAIN CONTENT -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6 flex-grow w-full">

        <!-- HEADER & STATISTIK (TAMPIL SAAT SUDAH LOGIN) -->
        <?php if ($isLoggedIn): ?>
            <div class="space-y-6">
                <section class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div class="space-y-1">
                        <span class="text-[11px] font-bold text-blue-600 uppercase tracking-wider">Portal Barang Kampus</span>
                        <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900">Temukan barangmu</h2>
                        <p class="text-xs sm:text-sm text-slate-500">Cari, laporkan, dan kembalikan barang di lingkungan Polmed.</p>
                    </div>
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-emerald-50 border border-emerald-100 text-emerald-700 rounded-full text-xs font-semibold">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        Terhubung untuk warga Polmed
                    </div>
                </section>

                <section class="bg-slate-900 text-white rounded-2xl p-6 sm:p-8 grid grid-cols-2 md:grid-cols-4 gap-6 items-center shadow-sm">
                    <div class="col-span-2 md:col-span-1 text-center md:text-left">
                        <h3 class="text-base sm:text-lg font-bold leading-snug">Barang kembali, kuliah lebih tenang.</h3>
                        <p class="text-[11px] text-slate-400 mt-1"><?= $totalLaporan ?> laporan terhubung dengan komunitas kampus.</p>
                    </div>
                    <div class="text-center md:border-l border-slate-800">
                        <span class="text-2xl sm:text-3xl font-extrabold text-white"><?= $totalHilang ?></span>
                        <p class="text-xs text-red-400 font-semibold mt-1">● Hilang</p>
                    </div>
                    <div class="text-center md:border-l border-slate-800">
                        <span class="text-2xl sm:text-3xl font-extrabold text-white"><?= $totalDitemukan ?></span>
                        <p class="text-xs text-amber-400 font-semibold mt-1">● Ditemukan</p>
                    </div>
                    <div class="col-span-2 md:col-span-1 text-center md:border-l border-slate-800">
                        <span class="text-2xl sm:text-3xl font-extrabold text-white"><?= $totalDikembalikan ?></span>
                        <p class="text-xs text-emerald-400 font-semibold mt-1">● Dikembalikan</p>
                    </div>
                </section>
            </div>
        <?php endif; ?>

        <!-- 1. KOLOM PENCARIAN & FILTER -->
        <form method="GET" action="beranda.php" class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-100 shadow-sm space-y-4">
            <input type="hidden" name="lokasi" value="<?= e($lokasi) ?>">
            <input type="hidden" name="status" value="<?= e($status) ?>">

            <div class="flex flex-col md:flex-row gap-3">
                <div class="relative flex-grow">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400">🔍</span>
                    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau ciri-ciri barang..." class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-11 pr-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                </div>

                <div class="flex gap-3">
                    <select name="kategori" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500/20 w-full md:w-auto">
                        <option value="Semua" <?= $kategori === 'Semua' ? 'selected' : '' ?>>Semua kategori</option>
                        <?php if (!empty($kategoriList)): ?>
                            <?php foreach ($kategoriList as $kat): ?>
                                <option value="<?= e($kat['nama_kategori']) ?>" <?= $kategori === $kat['nama_kategori'] ? 'selected' : '' ?>>
                                    <?= e($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="Elektronik" <?= $kategori === 'Elektronik' ? 'selected' : '' ?>>Elektronik</option>
                            <option value="Aksesori" <?= $kategori === 'Aksesori' ? 'selected' : '' ?>>Aksesori</option>
                            <option value="Kunci" <?= $kategori === 'Kunci' ? 'selected' : '' ?>>Kunci</option>
                            <option value="Dompet" <?= $kategori === 'Dompet' ? 'selected' : '' ?>>Dompet</option>
                            <option value="Dokumen" <?= $kategori === 'Dokumen' ? 'selected' : '' ?>>Dokumen</option>
                            <option value="Perlengkapan" <?= $kategori === 'Perlengkapan' ? 'selected' : '' ?>>Perlengkapan</option>
                        <?php endif; ?>
                    </select>

                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-6 py-3 rounded-xl text-sm flex items-center justify-center gap-2 transition flex-shrink-0 shadow-md shadow-blue-500/10">
                        <span>🔍</span> Cari Barang
                    </button>
                </div>
            </div>

            <!-- Filter Lokasi Kampus -->
            <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 text-xs">
                <span class="text-slate-400 font-medium mr-2">Lokasi kampus:</span>
                <?php foreach ($allowedLokasi as $lok): ?>
                    <?php
                        $linkLok = 'beranda.php?q=' . urlencode($q)
                            . '&kategori=' . urlencode($kategori)
                            . '&lokasi=' . urlencode($lok)
                            . '&status=' . urlencode($status);
                        $isActiveLok = ($lokasi === $lok);
                        $labelLok = ($lok === 'Semua') ? 'Semua lokasi' : $lok;
                    ?>
                    <a href="<?= e($linkLok) ?>"
                       class="<?= $isActiveLok ? 'bg-blue-600 text-white font-semibold' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 font-medium' ?> px-3 py-1.5 rounded-lg transition">
                        <?= e($labelLok) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </form>

        <!-- 2. DAFTAR BARANG & TAB STATUS -->
        <section class="space-y-6">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 border-b border-slate-200 pb-4">
                <div>
                    <h3 class="text-xl sm:text-2xl font-bold text-slate-900">Daftar Barang</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Menampilkan <?= count($items) ?> laporan</p>
                </div>

                <!-- Status Tabs -->
                <div class="flex items-center gap-1 sm:gap-2 text-xs sm:text-sm font-semibold bg-slate-100 p-1 rounded-xl">
                    <?php foreach ($allowedStatus as $st): ?>
                        <?php
                            $linkSt = 'beranda.php?q=' . urlencode($q)
                                . '&kategori=' . urlencode($kategori)
                                . '&lokasi=' . urlencode($lokasi)
                                . '&status=' . urlencode($st);
                            $isActiveSt = ($status === $st);
                        ?>
                        <a href="<?= e($linkSt) ?>"
                           class="<?= $isActiveSt ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' ?> px-3 py-1.5 rounded-lg transition">
                            <?= e($st) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Kosongan / Belum Ada Barang -->
            <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-2">
                <p class="text-3xl">📭</p>
                <h4 class="font-bold text-slate-900 text-base">Belum ada data barang</h4>
                <p class="text-xs text-slate-500">Daftar barang masih kosong. Silakan tambahkan laporan barang hilang atau ditemukan.</p>
            </div>
        </section>

    </main>

    <!-- FOOTER -->
    <footer class="bg-white border-t border-slate-100 py-6 mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 flex flex-col sm:flex-row justify-between items-center gap-4 text-xs text-slate-400">
            <p>© 2026 Smart Lost & Found Polmed</p>
            <div class="flex gap-6">
                <a href="index.php#cara-kerja" class="hover:text-blue-600 transition">Panduan</a>
                <a href="index.php#faq" class="hover:text-blue-600 transition">Privasi</a>
                <a href="mailto:pengelola@polmed.ac.id" class="hover:text-blue-600 transition">Bantuan</a>
            </div>
        </div>
    </footer>

    <!-- TOMBOL PANDUAN MELAYANG (MENGARAH KE HALAMAN INSTRUKSI PENGGUNA) -->
    <a href="panduan.php" title="Buka Halaman Instruksi Pengguna" class="fixed bottom-5 right-5 z-40 bg-blue-600 hover:bg-blue-700 text-white font-bold px-4 py-3 rounded-full shadow-lg flex items-center gap-2 text-xs transition">
        <span class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-extrabold">?</span>
        <span>Panduan</span>
    </a>

    <?php require_once __DIR__ . '/floating_chat.php'; ?>
    
</body>
</html>