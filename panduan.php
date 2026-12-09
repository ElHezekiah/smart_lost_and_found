<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

$isLoggedIn  = is_logged_in();
$userNama    = $_SESSION['nama_lengkap'] ?? '';
$userInisial = $_SESSION['inisial'] ?? '';
$userRole    = $_SESSION['role'] ?? '';

$laporHref = $isLoggedIn ? 'lapor.php' : 'login.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instruksi Pengguna - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .step-card { transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .step-card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.06); }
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
                    <a href="beranda.php" class="hover:text-blue-600 transition">Cari Barang</a>
                    <a href="panduan.php" class="text-blue-600 font-bold border-b-2 border-blue-600 py-1">Panduan</a>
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
                    <a href="panduan.php" class="text-blue-600 font-bold border-b-2 border-blue-600 py-1">Panduan</a>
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
    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-12 space-y-10 flex-grow w-full">

        <!-- HEADER INSTRUKSI -->
        <section class="text-center max-w-2xl mx-auto space-y-3">
            <span class="inline-flex items-center gap-2 px-3 py-1 bg-blue-50 border border-blue-100 text-blue-700 rounded-full text-xs font-bold uppercase tracking-wider">
                📖 Instruksi Pengguna
            </span>
            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900">Cara Menggunakan Smart Lost & Found Polmed</h2>
            <p class="text-xs sm:text-sm text-slate-500 leading-relaxed">
                Pilih peran Anda di bawah ini untuk melihat langkah demi langkah pencarian barang hilang atau pelaporan barang temuan di lingkungan kampus.
            </p>
        </section>

        <!-- TAB PILIHAN PERAN PENGGUNA -->
        <div class="flex justify-center relative z-10">
            <div class="inline-flex bg-slate-200/70 p-1.5 rounded-2xl gap-1">
                <button type="button" id="tab-pencari" class="cursor-pointer bg-white text-blue-600 font-bold px-5 py-2.5 rounded-xl text-xs sm:text-sm shadow-sm transition">
                    🔍 Saya Kehilangan Barang
                </button>
                <button type="button" id="tab-penemu" class="cursor-pointer text-slate-600 hover:text-slate-900 font-semibold px-5 py-2.5 rounded-xl text-xs sm:text-sm transition">
                    📦 Saya Menemukan Barang
                </button>
            </div>
        </div>

        <!-- ALUR 1: UNTUK PENCARI BARANG (KEHILANGAN) -->
        <section id="guide-pencari" style="display: grid;" class="grid-cols-1 md:grid-cols-2 gap-6">
            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-blue-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 1</span>
                    <span class="text-2xl">🔍</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Cari di Daftar Barang (Tanpa Login)</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Buka menu <strong>Cari Barang</strong>, ketik nama barang di kolom pencarian, lalu saring berdasarkan <strong>Kategori</strong> atau <strong>Lokasi Kampus</strong> (Gedung U201, Lab, Bengkel, Pendopo).
                </p>
            </div>

            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-blue-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 2</span>
                    <span class="text-2xl">🔐</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Login untuk Melihat Detail</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Jika melihat barang yang mirip milikmu, klik tombol <strong>Login untuk Lihat Detail</strong>. Masuk menggunakan akun civitas Polmed (atau klik <em>Register</em> jika belum punya akun).
                </p>
            </div>

            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-blue-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 3</span>
                    <span class="text-2xl">💬</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Ajukan Klaim & Verifikasi via Chat</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Pada halaman detail, klik <strong>Ajukan Klaim / Pengembalian</strong>. Sebutkan ciri khusus barang yang hanya kamu ketahui dan unggah bukti kepemilikan untuk terhubung ke <strong>Webchat</strong> dengan pelapor.
                </p>
            </div>

            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 4</span>
                    <span class="text-2xl">🤝</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Bertemu di Kampus & Selesai</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Sepakati lokasi serah terima di area ramai kampus (seperti Pendopo atau Pos Satpam). Jika barang belum ada di daftar, klik <strong>+ Buat Laporan</strong> dan pilih jenis <em>Barang Hilang</em>.
                </p>
            </div>
        </section>

        <!-- ALUR 2: UNTUK PENEMU BARANG (MENEMUKAN) -->
        <section id="guide-penemu" style="display: none;" class="grid-cols-1 md:grid-cols-2 gap-6">
            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 1</span>
                    <span class="text-2xl">🔐</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Login ke Akun Civitas Polmed</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Klik tombol <strong>Login</strong> atau <strong>+ Buat Laporan</strong> di pojok kanan atas untuk masuk ke portal pelaporan.
                </p>
            </div>

            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 2</span>
                    <span class="text-2xl">📝</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Isi Formulir Barang Ditemukan</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Pilih jenis laporan <strong>Barang Ditemukan</strong>, unggah foto barang (JPG/PNG maks 2 MB), pilih lokasi penemuan, dan cantumkan posisi penyimpanan barang (disimpan sendiri atau dititipkan ke Pos Satpam).
                </p>
            </div>

            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 3</span>
                    <span class="text-2xl">🔒</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Simpan Ciri Rahasia untuk Verifikasi</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Tulis ciri khusus barang di kolom <strong>Ciri Rahasia</strong> (tidak ditampilkan ke publik). Gunakan ciri ini saat menguji pengaju klaim di <strong>Webchat</strong> agar barang tidak salah orang.
                </p>
            </div>

            <div class="step-card bg-white p-6 rounded-2xl border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full">Langkah 4</span>
                    <span class="text-2xl">✅</span>
                </div>
                <h3 class="font-bold text-slate-900 text-base">Konfirmasi Status Dikembalikan</h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Setelah barang diserahkan langsung kepada pemiliknya, tekan tombol <strong>Konfirmasi Barang Dikembalikan</strong> di halaman Chat atau ubah status melalui menu <strong>Laporan Saya</strong>.
                </p>
            </div>
        </section>

        <!-- ATURAN KEAMANAN & PRIVASI -->
        <section class="bg-emerald-50 border border-emerald-200/80 rounded-2xl p-6 space-y-4">
            <h3 class="font-bold text-emerald-950 text-base flex items-center gap-2">
                <span>🛡️</span> Aturan Keamanan Penggunaan
            </h3>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs text-emerald-900">
                <div class="bg-white/80 p-4 rounded-xl border border-emerald-100 space-y-1">
                    <p class="font-bold">1. Jaga Data Sensitif</p>
                    <p class="text-emerald-800">Jangan pernah membagikan kata sandi, kode OTP, atau foto KTP/KTM secara penuh di kolom chat.</p>
                </div>
                <div class="bg-white/80 p-4 rounded-xl border border-emerald-100 space-y-1">
                    <p class="font-bold">2. Cocokkan Ciri Khusus</p>
                    <p class="text-emerald-800">Pastikan pengaju klaim mampu menyebutkan ciri rahasia atau isi barang sebelum serah terima.</p>
                </div>
                <div class="bg-white/80 p-4 rounded-xl border border-emerald-100 space-y-1">
                    <p class="font-bold">3. Area Publik Kampus</p>
                    <p class="text-emerald-800">Lakukan pengembalian barang di tempat terbuka pada jam kuliah, seperti Pendopo atau Pos Satpam.</p>
                </div>
            </div>
        </section>

        <!-- TOMBOL AKSI CEPAT -->
        <div class="flex flex-wrap justify-center gap-3 pt-2">
            <a href="beranda.php" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-6 py-3 rounded-xl text-xs sm:text-sm transition shadow-sm">
                🔍 Mulai Cari Barang
            </a>
            <a href="<?= e($laporHref) ?>" class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-6 py-3 rounded-xl text-xs sm:text-sm transition shadow-sm">
                + Buat Laporan
            </a>
            <a href="index.php" class="bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 font-semibold px-6 py-3 rounded-xl text-xs sm:text-sm transition">
                ← Kembali ke Halaman Utama
            </a>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="bg-white border-t border-slate-100 py-6 mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 flex flex-col sm:flex-row justify-between items-center gap-4 text-xs text-slate-400">
            <p>© 2026 Smart Lost & Found Polmed</p>
            <p>Satu kampus, saling menjaga.</p>
        </div>
    </footer>

    <script>
        function switchGuideTab(role) {
            const tabPencari = document.getElementById("tab-pencari");
            const tabPenemu = document.getElementById("tab-penemu");
            const guidePencari = document.getElementById("guide-pencari");
            const guidePenemu = document.getElementById("guide-penemu");

            if (role === "pencari") {
                tabPencari.className = "cursor-pointer bg-white text-blue-600 font-bold px-5 py-2.5 rounded-xl text-xs sm:text-sm shadow-sm transition";
                tabPenemu.className = "cursor-pointer text-slate-600 hover:text-slate-900 font-semibold px-5 py-2.5 rounded-xl text-xs sm:text-sm transition";
                guidePencari.style.display = "grid";
                guidePenemu.style.display = "none";
            } else {
                tabPenemu.className = "cursor-pointer bg-white text-emerald-600 font-bold px-5 py-2.5 rounded-xl text-xs sm:text-sm shadow-sm transition";
                tabPencari.className = "cursor-pointer text-slate-600 hover:text-slate-900 font-semibold px-5 py-2.5 rounded-xl text-xs sm:text-sm transition";
                guidePenemu.style.display = "grid";
                guidePencari.style.display = "none";
            }
        }

        document.addEventListener("DOMContentLoaded", function () {
            const tabPencari = document.getElementById("tab-pencari");
            const tabPenemu = document.getElementById("tab-penemu");

            if (tabPencari) {
                tabPencari.addEventListener("click", function () {
                    switchGuideTab("pencari");
                });
            }
            if (tabPenemu) {
                tabPenemu.addEventListener("click", function () {
                    switchGuideTab("penemu");
                });
            }
        });
    </script>

    <?php require_once __DIR__ . '/floating_chat.php'; ?>
    
</body>
</html>