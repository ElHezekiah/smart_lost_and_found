<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

$isLoggedIn  = is_logged_in();
$userNama    = $_SESSION['nama_lengkap'] ?? '';
$userInisial = $_SESSION['inisial'] ?? '';
$userRole    = $_SESSION['role'] ?? '';

// Ambil statistik real dari database (hasilnya 0 jika tabel barang masih kosong)
$totalLaporan = 0;
$totalDikembalikan = 0;

try {
    $stmtTotal = $pdo->query("SELECT COUNT(*) AS jml FROM barang");
    $rowTotal = $stmtTotal->fetch();
    $totalLaporan = (int) ($rowTotal['jml'] ?? 0);

    $stmtKembali = $pdo->prepare("SELECT COUNT(*) AS jml FROM barang WHERE status = :st");
    $stmtKembali->execute([':st' => 'Dikembalikan']);
    $rowKembali = $stmtKembali->fetch();
    $totalDikembalikan = (int) ($rowKembali['jml'] ?? 0);
} catch (PDOException $e) {
    // Jika query gagal, biarkan nilai default 0
}

$laporHref = $isLoggedIn ? 'lapor.php' : 'login.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .card-hover { transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .card-hover:hover { transform: translateY(-2px); box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.06); }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">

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
                    <a href="#tentang" class="hover:text-blue-600 transition">Tentang</a>
                    <a href="#cara-kerja" class="hover:text-blue-600 transition">Cara kerja</a>
                    <a href="#laporan-terbaru" class="hover:text-blue-600 transition">Laporan terbaru</a>
                    <a href="#faq" class="hover:text-blue-600 transition">FAQ</a>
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
                    <a href="beranda.php" class="hover:text-blue-600 transition">Beranda</a>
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
                    <a href="logout.php" class="text-xs font-semibold text-rose-600 hover:bg-rose-50 px-2.5 py-2 rounded-lg transition">
                        Logout
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- MAIN CONTENT -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8 sm:py-12 space-y-12 sm:space-y-20">

        <!-- HERO SECTION -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
            <div class="lg:col-span-7 space-y-4 sm:space-y-6">
                <div class="inline-flex items-center gap-2 px-3 py-1 bg-emerald-50 border border-emerald-100 text-emerald-700 rounded-full text-[10px] sm:text-xs font-semibold uppercase tracking-wider">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    Untuk Seluruh Civitas Polmed
                </div>
                <h2 class="text-3xl sm:text-4xl md:text-5xl font-extrabold text-slate-900 leading-tight">
                    Barang boleh hilang. <br>
                    <span class="text-blue-600">Harapan jangan.</span>
                </h2>
                <p class="text-slate-600 text-sm sm:text-base md:text-lg max-w-xl">
                    Smart Lost & Found Polmed menghubungkan barang yang hilang dengan orang yang peduli. Cari, laporkan, dan bantu kembalikan barang di lingkungan kampus.
                </p>
                <div class="flex flex-wrap items-center gap-3 sm:gap-4 pt-2">
                    <a href="beranda.php" class="w-full sm:w-auto text-center bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl font-semibold transition shadow-md shadow-blue-500/20 text-sm">
                        Cari Barang
                    </a>
                    <a href="<?= e($laporHref) ?>" class="w-full sm:w-auto text-center bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 px-6 py-3 rounded-xl font-semibold transition text-sm">
                        + Buat Laporan
                    </a>
                </div>
                <form action="beranda.php" method="GET" class="relative">
                    <input type="text" name="q" placeholder="Cari barang di lingkungan Polmed (tekan Enter)" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                </form>
                <p class="text-[11px] sm:text-xs text-slate-400">Cari barang tanpa login. Login diperlukan untuk melihat detail barang, melapor, dan chat.</p>
            </div>

            <!-- Right Card Widget (Barang dikosongkan) -->
            <div class="lg:col-span-5">
                <div class="bg-blue-50/60 border border-blue-100 p-5 sm:p-6 rounded-3xl space-y-4">
                    <div class="flex justify-between items-center text-xs font-bold text-blue-600 uppercase tracking-wider">
                        <span>Saling Bantu di Kampus</span>
                        <span>🎓</span>
                    </div>

                    <form action="beranda.php" method="GET" class="relative">
                        <input type="text" name="q" placeholder="Cari barang di lingkungan Polmed" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                    </form>

                    <div class="bg-white p-5 rounded-2xl border border-slate-100 shadow-sm text-center space-y-1.5">
                        <p class="text-2xl">📦</p>
                        <h4 class="font-bold text-slate-900 text-sm">Belum ada sorotan barang</h4>
                        <p class="text-xs text-slate-500">Data barang akan tampil otomatis setelah laporan ditambahkan.</p>
                    </div>

                    <div class="bg-white/80 p-3 rounded-xl border border-blue-100 flex items-center gap-3 text-xs text-slate-600">
                        <span class="text-emerald-500 font-bold text-base">🛡️</span>
                        <div>
                            <p class="font-bold text-slate-800">Satu laporan, satu harapan.</p>
                            <p class="text-slate-500">Bantu barang kembali ke pemiliknya.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- STATISTIK BAR -->
        <section class="bg-slate-900 text-white rounded-2xl p-6 sm:p-8 md:p-10 grid grid-cols-2 md:grid-cols-4 gap-6 sm:gap-8 items-center">
            <div class="col-span-2 md:col-span-1 text-center md:text-left">
                <h3 class="text-lg sm:text-xl font-bold">Barang kembali, kuliah lebih tenang.</h3>
                <p class="text-xs text-slate-400 mt-1">Kepedulian kecil, berarti besar untuk teman sekampus.</p>
            </div>
            <div class="text-center md:border-l border-slate-800">
                <span class="text-2xl sm:text-3xl font-extrabold text-blue-400"><?= $totalLaporan ?></span>
                <p class="text-xs text-slate-400 mt-1">Laporan kampus</p>
            </div>
            <div class="text-center md:border-l border-slate-800">
                <span class="text-2xl sm:text-3xl font-extrabold text-blue-400"><?= $totalDikembalikan ?></span>
                <p class="text-xs text-slate-400 mt-1">Dikembalikan</p>
            </div>
            <div class="col-span-2 md:col-span-1 text-center md:border-l border-slate-800">
                <span class="text-2xl sm:text-3xl font-extrabold text-blue-400">4</span>
                <p class="text-xs text-slate-400 mt-1">Area kampus</p>
            </div>
        </section>

        <!-- VALUE PROPOSITION / TENTANG -->
        <section id="tentang" class="space-y-6 sm:space-y-8">
            <div class="space-y-2">
                <span class="text-xs font-bold text-blue-600 uppercase tracking-wider">Saling Jaga, Lebih Mudah</span>
                <h3 class="text-2xl md:text-3xl font-bold text-slate-900">Satu kampus, satu tempat untuk saling bantu.</h3>
                <p class="text-xs sm:text-sm text-slate-500">Tak perlu mencari kabar di banyak tempat. Mulai dari portal barang kampus kita.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6">
                <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-100 shadow-sm space-y-3 card-hover">
                    <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center font-bold">🔍</div>
                    <h4 class="font-bold text-slate-900">Pencarian lebih terarah</h4>
                    <p class="text-xs text-slate-500 leading-relaxed">Telusuri kategori dan lokasi, dari Gedung U201, Lab, Bengkel, hingga Pendopo.</p>
                </div>
                <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-100 shadow-sm space-y-3 card-hover">
                    <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center font-bold">💬</div>
                    <h4 class="font-bold text-slate-900">Koordinasi dalam satu tempat</h4>
                    <p class="text-xs text-slate-500 leading-relaxed">Hubungi pelapor lewat chat untuk mencocokkan ciri barang dan mengatur pertemuan.</p>
                </div>
                <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-100 shadow-sm space-y-3 card-hover">
                    <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center font-bold">🛡️</div>
                    <h4 class="font-bold text-slate-900">Status yang mudah dipantau</h4>
                    <p class="text-xs text-slate-500 leading-relaxed">Ikuti perkembangan laporan dari hilang, ditemukan, hingga kembali ke pemiliknya.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6 pt-2 sm:pt-4">
                <div class="bg-blue-50/50 border border-blue-100 p-5 sm:p-6 rounded-2xl space-y-3">
                    <h4 class="font-bold text-slate-900 flex items-center gap-2"><span>🔍</span> Kehilangan barang?</h4>
                    <p class="text-xs text-slate-600 leading-relaxed">Cek laporan barang ditemukan terlebih dahulu. Belum ada yang cocok? Buat laporan barang hilang.</p>
                    <a href="beranda.php" class="inline-block bg-white hover:bg-slate-50 border border-slate-200 text-blue-600 font-semibold px-4 py-2 rounded-lg text-xs transition">Cari Barang</a>
                </div>
                <div class="bg-emerald-50/50 border border-emerald-100 p-5 sm:p-6 rounded-2xl space-y-3">
                    <h4 class="font-bold text-slate-900 flex items-center gap-2"><span>📦</span> Menemukan barang?</h4>
                    <p class="text-xs text-slate-600 leading-relaxed">Simpan barang dengan baik dan buat laporan barang ditemukan agar pemiliknya bisa menghubungi kamu.</p>
                    <a href="<?= e($laporHref) ?>" class="inline-block bg-white hover:bg-slate-50 border border-slate-200 text-emerald-600 font-semibold px-4 py-2 rounded-lg text-xs transition">Laporkan Temuan</a>
                </div>
            </div>
        </section>

        <!-- CARA KERJA -->
        <section id="cara-kerja" class="space-y-6 sm:space-y-8">
            <div class="space-y-2">
                <span class="text-xs font-bold text-blue-600 uppercase tracking-wider">Cara Kerja</span>
                <h3 class="text-2xl md:text-3xl font-bold text-slate-900">Dari laporan sampai kembali ke tanganmu.</h3>
                <p class="text-xs sm:text-sm text-slate-500">Tiga langkah sederhana untuk pengembalian yang lebih teratur.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 sm:gap-8">
                <div class="space-y-3 bg-white p-5 rounded-2xl border border-slate-100 md:bg-transparent md:p-0 md:border-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-blue-600 bg-blue-50 border border-blue-100 px-3 py-1 rounded-full">01</span>
                        <span class="text-slate-400">📋</span>
                    </div>
                    <h4 class="font-bold text-slate-900">Cari atau buat laporan</h4>
                    <p class="text-xs text-slate-500 leading-relaxed">Isi ciri barang, lokasi, serta waktu kejadian. Simpan ciri khusus untuk verifikasi.</p>
                </div>
                <div class="space-y-3 bg-white p-5 rounded-2xl border border-slate-100 md:bg-transparent md:p-0 md:border-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-blue-600 bg-blue-50 border border-blue-100 px-3 py-1 rounded-full">02</span>
                        <span class="text-slate-400">💬</span>
                    </div>
                    <h4 class="font-bold text-slate-900">Cocokkan lewat chat</h4>
                    <p class="text-xs text-slate-500 leading-relaxed">Login, buka detail barang, ajukan klaim, lalu cocokkan bukti kepemilikan dengan pelapor.</p>
                </div>
                <div class="space-y-3 bg-white p-5 rounded-2xl border border-slate-100 md:bg-transparent md:p-0 md:border-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-blue-600 bg-blue-50 border border-blue-100 px-3 py-1 rounded-full">03</span>
                        <span class="text-slate-400">🤝</span>
                    </div>
                    <h4 class="font-bold text-slate-900">Temui & kembalikan</h4>
                    <p class="text-xs text-slate-500 leading-relaxed">Sepakati pertemuan di kampus. Setelah barang diterima, konfirmasi pengembalian.</p>
                </div>
            </div>
        </section>

        <!-- LAPORAN TERBARU (DIKOSONGKAN) -->
        <section id="laporan-terbaru" class="space-y-6 sm:space-y-8">
            <div class="flex justify-between items-end">
                <div class="space-y-2">
                    <span class="text-xs font-bold text-blue-600 uppercase tracking-wider">Kabar Dari Kampus</span>
                    <h3 class="text-2xl md:text-3xl font-bold text-slate-900">Laporan terbaru</h3>
                    <p class="text-xs sm:text-sm text-slate-500">Mungkin barang yang kamu cari sudah dilaporkan teman kampus.</p>
                </div>
                <a href="beranda.php" class="hidden md:inline-block bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold px-4 py-2 rounded-lg text-xs transition">
                    Lihat Semua Laporan
                </a>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 p-10 text-center space-y-2 shadow-sm">
                <p class="text-3xl">📭</p>
                <h4 class="font-bold text-slate-900 text-base">Belum ada laporan barang</h4>
                <p class="text-xs text-slate-500">Daftar laporan barang terbaru masih kosong.</p>
            </div>

            <div class="text-center md:hidden pt-2">
                <a href="beranda.php" class="inline-block bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold px-6 py-2.5 rounded-xl text-xs transition w-full">
                    Lihat Semua Laporan
                </a>
            </div>
        </section>

        <!-- FAQ SECTION -->
        <section id="faq" class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
            <div class="lg:col-span-4 space-y-3">
                <span class="text-xs font-bold text-blue-600 uppercase tracking-wider">Tanya Jawab</span>
                <h3 class="text-2xl font-bold text-slate-900">Sebelum kamu mulai.</h3>
                <p class="text-xs text-slate-500 leading-relaxed">Hal-hal yang perlu diketahui tentang laporan dan pengembalian barang.</p>
            </div>

            <div class="lg:col-span-8 space-y-4">
                <div class="bg-white border border-slate-100 rounded-xl p-4 sm:p-5 space-y-2">
                    <div class="flex justify-between items-center font-bold text-slate-900 text-sm">
                        <span>Apakah saya perlu login?</span>
                        <span class="text-slate-400">-</span>
                    </div>
                    <p class="text-xs text-slate-500 leading-relaxed">Pencarian dan daftar barang dapat dilihat tanpa login. Login atau register diperlukan untuk melihat detail barang, membuat laporan, mengonfirmasi kepemilikan, dan menggunakan chat.</p>
                </div>
            </div>
        </section>

        <!-- BOTTOM CTA -->
        <section class="bg-blue-900 text-white rounded-3xl p-6 sm:p-8 md:p-12 flex flex-col md:flex-row justify-between items-center gap-6">
            <div class="space-y-2 text-center md:text-left">
                <h3 class="text-xl sm:text-2xl md:text-3xl font-bold">Satu laporanmu bisa sangat berarti.</h3>
                <p class="text-xs text-blue-200">Temukan barangmu atau bantu barang milik teman kembali pulang. Mulai dari langkah kecil hari ini.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-center gap-3 w-full sm:w-auto">
                <a href="<?= e($laporHref) ?>" class="w-full sm:w-auto text-center bg-white hover:bg-slate-100 text-blue-900 font-semibold px-6 py-3 rounded-xl text-xs transition">+ Buat Laporan</a>
                <a href="beranda.php" class="w-full sm:w-auto text-center text-white hover:underline font-semibold px-4 py-3 text-xs flex items-center justify-center gap-1">Cari Barang →</a>
            </div>
        </section>

    </main>

    <!-- FOOTER -->
    <footer class="bg-white border-t border-slate-100 py-8 sm:py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-4 flex flex-col sm:flex-row justify-between items-center gap-2 text-[11px] text-slate-400 text-center sm:text-left">
            <p>© 2026 Smart Lost & Found Polmed</p>
            <p>Satu kampus, saling menjaga.</p>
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