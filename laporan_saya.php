<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

require_login('login.php');

$userId      = (int) $_SESSION['user_id'];
$userNama    = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$userInisial = $_SESSION['inisial'] ?? 'PG';
$userRole    = $_SESSION['role'] ?? 'Pengguna';

$createdSuccess = isset($_GET['created']);

// 1. Saran Kecocokan Otomatis milik user (kosong jika belum ada data)
$matches = [];
try {
    $stmtMatch = $pdo->prepare("
        SELECT
            kc.id_kecocokan,
            kc.skor,
            CASE WHEN bh.id_user = :uid1 THEN bt.id_barang ELSE bh.id_barang END AS id_barang_lawan,
            CASE WHEN bh.id_user = :uid2 THEN bt.jenis_laporan ELSE bh.jenis_laporan END AS jenis_lawan,
            CASE WHEN bh.id_user = :uid3 THEN bt.nama_barang ELSE bh.nama_barang END AS nama_lawan,
            CASE WHEN bh.id_user = :uid4 THEN bt.lokasi ELSE bh.lokasi END AS lokasi_lawan,
            CASE WHEN bh.id_user = :uid5 THEN bt.tanggal_kejadian ELSE bh.tanggal_kejadian END AS tgl_lawan,
            CASE WHEN bh.id_user = :uid6 THEN ut.nama_lengkap ELSE uh.nama_lengkap END AS pelapor_lawan,
            k.nama_kategori
        FROM kecocokan kc
        INNER JOIN barang bh ON kc.id_barang_hilang = bh.id_barang
        INNER JOIN barang bt ON kc.id_barang_temuan = bt.id_barang
        LEFT JOIN kategori k ON bh.id_kategori = k.id_kategori
        LEFT JOIN users uh ON bh.id_user = uh.id_user
        LEFT JOIN users ut ON bt.id_user = ut.id_user
        WHERE (bh.id_user = :uid7 OR bt.id_user = :uid8)
          AND kc.status <> 'Diabaikan'
        ORDER BY kc.skor DESC, kc.created_at DESC
    ");
    $stmtMatch->execute([
        ':uid1' => $userId,
        ':uid2' => $userId,
        ':uid3' => $userId,
        ':uid4' => $userId,
        ':uid5' => $userId,
        ':uid6' => $userId,
        ':uid7' => $userId,
        ':uid8' => $userId,
    ]);
    $matches = $stmtMatch->fetchAll();
} catch (PDOException $e) {
    $matches = [];
}

// 2. Notifikasi Terbaru milik user (kosong jika belum ada data)
$notifikasi = [];
try {
    $stmtNotif = $pdo->prepare("
        SELECT id_notifikasi, pesan, dibaca, tgl
        FROM notifikasi
        WHERE id_user = :uid
        ORDER BY tgl DESC
        LIMIT 10
    ");
    $stmtNotif->execute([':uid' => $userId]);
    $notifikasi = $stmtNotif->fetchAll();
} catch (PDOException $e) {
    $notifikasi = [];
}

// 3. Daftar Laporan yang dibuat oleh user (kosong jika belum ada data)
$myReports = [];
try {
    $stmtReports = $pdo->prepare("
        SELECT b.id_barang, b.jenis_laporan, b.nama_barang, b.lokasi,
               b.tanggal_kejadian, b.status, b.ikon, k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
        WHERE b.id_user = :uid
        ORDER BY b.created_at DESC
    ");
    $stmtReports->execute([':uid' => $userId]);
    $myReports = $stmtReports->fetchAll();
} catch (PDOException $e) {
    $myReports = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Saya - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 pb-20 md:pb-0">

    <!-- NAVBAR -->
    <header class="bg-white border-b border-slate-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-20 flex items-center justify-between gap-2">
            <a href="index.php" class="flex items-center gap-3 min-w-0">
                <img src="logo.jpg" onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');" alt="Logo" class="w-10 h-10 rounded-full object-cover border border-slate-200 flex-shrink-0">
                <div class="hidden w-10 h-10 rounded-full bg-blue-600 text-white font-bold text-sm flex items-center justify-center flex-shrink-0">SLF</div>
                <div class="truncate">
                    <h1 class="font-bold text-slate-900 leading-tight text-sm sm:text-base truncate">Smart Lost & Found Polmed</h1>
                    <p class="text-[10px] sm:text-xs text-slate-500 truncate">Politeknik Negeri Medan</p>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600">
                <a href="beranda.php" class="hover:text-blue-600 transition">Beranda</a>
                <a href="laporan_saya.php" class="text-blue-600 font-semibold">Laporan Saya</a>
                <a href="chat.php" class="hover:text-blue-600 transition">Pesan</a>
                <?php if ($userRole === 'Admin'): ?>
                    <a href="admin/dashboard.php" class="hover:text-blue-600 transition">Admin</a>
                <?php endif; ?>
            </nav>

            <div class="flex items-center gap-3">
                <span title="<?= e($userNama) ?>" class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center"><?= e($userInisial) ?></span>
                <a href="logout.php" class="text-xs text-rose-600 font-semibold hover:underline">Logout</a>
                <a href="lapor.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold">+ Buat Laporan</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-8">
        <div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Dashboard Laporan Saya</h2>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">Pantau riwayat laporan, saran kecocokan otomatis, dan notifikasi klaim.</p>
        </div>

        <?php if ($createdSuccess): ?>
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-medium">
                Laporan berhasil disimpan! Sistem menjalankan pencocokan otomatis (Smart Matching).
            </div>
        <?php endif; ?>

        <!-- SARAN KECOCOKAN OTOMATIS -->
        <section class="bg-blue-50/80 border border-blue-200 rounded-2xl p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-lg">✨</span>
                    <h3 class="font-bold text-slate-900 text-base">Saran Kecocokan Otomatis (Smart Matching)</h3>
                </div>
                <?php if (!empty($matches)): ?>
                    <span class="bg-blue-600 text-white text-[11px] font-bold px-3 py-1 rounded-full">
                        Skor Kemiripan <?= (int) round((float) $matches[0]['skor']) ?>%
                    </span>
                <?php endif; ?>
            </div>

            <?php if (empty($matches)): ?>
                <div class="bg-white/90 p-5 rounded-xl border border-blue-100 text-center space-y-1">
                    <p class="text-xs font-semibold text-slate-700">Belum ada saran kecocokan otomatis</p>
                    <p class="text-[11px] text-slate-500">Saran kecocokan akan muncul di sini saat sistem menemukan laporan yang mirip.</p>
                </div>
            <?php else: ?>
                <?php foreach ($matches as $m): ?>
                    <p class="text-xs text-slate-600">
                        Sistem menemukan laporan lawan yang cocok berdasarkan kategori <strong><?= e($m['nama_kategori'] ?? '-') ?></strong>, lokasi <strong><?= e($m['lokasi_lawan']) ?></strong>, dan kata kunci (Skor <?= (int) round((float) $m['skor']) ?>%).
                    </p>
                    <div class="bg-white p-4 rounded-xl border border-blue-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <span class="<?= $m['jenis_lawan'] === 'Hilang' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' ?> text-[10px] font-bold px-2 py-0.5 rounded uppercase">
                                Laporan <?= e($m['jenis_lawan']) ?>
                            </span>
                            <h4 class="font-bold text-slate-900 text-sm mt-1"><?= e($m['nama_lawan']) ?></h4>
                            <p class="text-xs text-slate-500">
                                Dilaporkan oleh <?= e($m['pelapor_lawan'] ?? 'Civitas Polmed') ?> • <?= e(date('d-m-Y', strtotime($m['tgl_lawan']))) ?>
                            </p>
                        </div>
                        <a href="detail.php?id=<?= (int) $m['id_barang_lawan'] ?>" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2.5 rounded-xl text-xs text-center transition">
                            Lihat & Hubungi →
                        </a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <!-- NOTIFIKASI TERBARU -->
        <section class="bg-white border border-slate-200/80 rounded-2xl p-5 sm:p-6 space-y-3">
            <h3 class="font-bold text-slate-900 text-base">🔔 Notifikasi Terbaru</h3>
            <?php if (empty($notifikasi)): ?>
                <p class="text-xs text-slate-500 py-3">Belum ada notifikasi baru.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-100 text-xs">
                    <?php foreach ($notifikasi as $notif): ?>
                        <div class="py-3 flex items-center justify-between gap-4">
                            <p class="text-slate-700"><?= e($notif['pesan']) ?></p>
                            <span class="text-slate-400 flex-shrink-0"><?= e(date('H:i', strtotime($notif['tgl']))) ?> WIB</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- DAFTAR LAPORAN MILIK PENGGUNA -->
        <section class="space-y-4">
            <h3 class="font-bold text-slate-900 text-lg">Daftar Laporan yang Saya Buat</h3>

            <?php if (empty($myReports)): ?>
                <div class="bg-white p-10 rounded-2xl border border-slate-200/80 text-center space-y-2">
                    <p class="text-3xl">📭</p>
                    <h4 class="font-bold text-slate-900 text-base">Belum ada laporan yang Anda buat</h4>
                    <p class="text-xs text-slate-500">Klik tombol "+ Buat Laporan" untuk melaporkan barang hilang atau ditemukan.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <?php foreach ($myReports as $rep): ?>
                        <?php
                            $badgeClass = 'bg-amber-100 text-amber-800';
                            if ($rep['status'] === 'Hilang') {
                                $badgeClass = 'bg-rose-100 text-rose-800';
                            } elseif ($rep['status'] === 'Dikembalikan') {
                                $badgeClass = 'bg-emerald-100 text-emerald-800';
                            } elseif ($rep['status'] === 'Ditutup') {
                                $badgeClass = 'bg-slate-200 text-slate-700';
                            }
                        ?>
                        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 flex items-center justify-between gap-4">
                            <div class="space-y-1">
                                <span class="<?= $badgeClass ?> text-[10px] font-bold px-2.5 py-0.5 rounded uppercase"><?= e($rep['status']) ?></span>
                                <h4 class="font-bold text-slate-900 text-base"><?= e($rep['nama_barang']) ?></h4>
                                <p class="text-xs text-slate-500">📍 <?= e($rep['lokasi']) ?> • <?= e(date('d-m-Y', strtotime($rep['tanggal_kejadian']))) ?></p>
                            </div>
                            <a href="detail.php?id=<?= (int) $rep['id_barang'] ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold px-4 py-2.5 rounded-xl text-xs transition">
                                Kelola / Ubah Status
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <!-- TOMBOL PANDUAN MELAYANG (MENGARAH KE HALAMAN INSTRUKSI PENGGUNA) -->
    <a href="panduan.php" title="Buka Halaman Instruksi Pengguna" class="fixed bottom-5 right-5 z-40 bg-blue-600 hover:bg-blue-700 text-white font-bold px-4 py-3 rounded-full shadow-lg flex items-center gap-2 text-xs transition">
        <span class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-extrabold">?</span>
        <span>Panduan</span>
    </a>

    <?php require_once __DIR__ . '/floating_chat.php'; ?>
    
</body>
</html>