<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

// Kalau sudah login, langsung arahkan sesuai peran
if (is_logged_in()) {
    if (($_SESSION['role'] ?? '') === 'Admin') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: beranda.php');
    }
    exit;
}

// Buat CSRF token sederhana
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$activeTab = 'login';
$alertType = ''; // 'error' | 'success'
$alertMsg  = '';

// Cek pesan dari redirect (misal baru logout atau sesi habis 30 menit)
if (isset($_GET['logout'])) {
    $alertType = 'success';
    $alertMsg  = 'Anda telah berhasil logout.';
} elseif (isset($_GET['timeout'])) {
    $alertType = 'error';
    $alertMsg  = 'Sesi berakhir otomatis karena tidak aktif selama 30 menit. Silakan login kembali.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $alertType = 'error';
        $alertMsg  = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = $_POST['action'] ?? '';

        // ==========================================
        // PROSES REGISTER (FR-01 & FR-01a)
        // ==========================================
        if ($action === 'register') {
            $activeTab = 'register';
            $nama      = trim($_POST['nama_lengkap'] ?? '');
            $nimNip    = trim($_POST['nim_nip'] ?? '');
            $noHp      = trim($_POST['no_hp'] ?? '');
            $username  = trim($_POST['username'] ?? '');
            $password  = $_POST['password'] ?? '';
            $consent   = isset($_POST['consent']);

            if ($nama === '' || $nimNip === '' || $noHp === '' || $username === '' || $password === '') {
                $alertType = 'error';
                $alertMsg  = 'Semua kolom wajib diisi.';
            } elseif (strlen($username) < 3 || strlen($username) > 50 || !preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
                $alertType = 'error';
                $alertMsg  = 'Username 3–50 karakter dan hanya boleh huruf, angka, titik, garis bawah, atau strip.';
            } elseif (strlen($password) < 6) {
                $alertType = 'error';
                $alertMsg  = 'Password minimal 6 karakter.';
            } elseif (!$consent) {
                $alertType = 'error';
                $alertMsg  = 'Anda harus menyetujui kebijakan pelindungan data pribadi.';
            } else {
                // Cek apakah username atau NIM/NIP sudah terdaftar
                $stmtCek = $pdo->prepare('SELECT id_user FROM users WHERE username = :u OR nim_nip = :n LIMIT 1');
                $stmtCek->execute([':u' => $username, ':n' => $nimNip]);

                if ($stmtCek->fetch()) {
                    $alertType = 'error';
                    $alertMsg  = 'Username atau NIM/NIP sudah terdaftar. Silakan gunakan yang lain.';
                } else {
                    $hashPassword = password_hash($password, PASSWORD_DEFAULT);

                    $stmtInsert = $pdo->prepare(
                        'INSERT INTO users (username, password, nama_lengkap, nim_nip, no_hp, role)
                         VALUES (:u, :p, :nama, :nim, :hp, :role)'
                    );
                    $stmtInsert->execute([
                        ':u'    => $username,
                        ':p'    => $hashPassword,
                        ':nama' => $nama,
                        ':nim'  => $nimNip,
                        ':hp'   => $noHp,
                        ':role' => 'Pengguna',
                    ]);

                    $activeTab = 'login';
                    $alertType = 'success';
                    $alertMsg  = 'Registrasi berhasil! Silakan login menggunakan username dan password baru Anda.';
                }
            }
        }

        // ==========================================
        // PROSES LOGIN (FR-02 & FR-02a)
        // ==========================================
        elseif ($action === 'login') {
            $activeTab = 'login';
            $username  = trim($_POST['username'] ?? '');
            $password  = $_POST['password'] ?? '';

            if ($username === '' || $password === '') {
                $alertType = 'error';
                $alertMsg  = 'Username dan password wajib diisi.';
            } else {
                $stmt = $pdo->prepare('SELECT id_user, username, password, nama_lengkap, role FROM users WHERE username = :u LIMIT 1');
                $stmt->execute([':u' => $username]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);

                    // Buat inisial nama untuk avatar di navbar
                    $parts = preg_split('/[\s._-]+/', trim($user['nama_lengkap']));
                    $inisial = count($parts) >= 2
                        ? strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1))
                        : strtoupper(mb_substr($user['nama_lengkap'], 0, 2));

                    $_SESSION['user_id']       = (int) $user['id_user'];
                    $_SESSION['username']      = $user['username'];
                    $_SESSION['nama_lengkap']  = $user['nama_lengkap'];
                    $_SESSION['inisial']       = $inisial;
                    $_SESSION['role']          = $user['role'];
                    $_SESSION['last_activity'] = time();

                    if ($user['role'] === 'Admin') {
                        header('Location: admin/dashboard.php');
                    } else {
                        header('Location: beranda.php');
                    }
                    exit;
                } else {
                    // FR-02a: Jangan sebutkan bagian mana yang salah
                    $alertType = 'error';
                    $alertMsg  = 'Username atau kata sandi salah.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login & Register - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .campus-panel { background: linear-gradient(160deg, #0B3B8C 0%, #082B66 100%); }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col lg:flex-row">

    <!-- KOLOM KIRI: IDENTITAS, LOGO & FOTO GEDUNG POLMED -->
    <aside class="lg:w-5/12 campus-panel text-white p-6 sm:p-10 lg:p-12 flex flex-col justify-between">
        <div class="space-y-6">
            <div class="flex items-center gap-3">
                <img src="logo.jpg"
                     onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');"
                     alt="Logo Smart Lost & Found Polmed"
                     class="w-10 h-10 rounded-xl object-cover bg-slate-900 border border-blue-400/30 flex-shrink-0">
                <div class="hidden w-10 h-10 rounded-xl bg-blue-700 text-white font-bold text-sm flex items-center justify-center flex-shrink-0">SLF</div>
                <div>
                    <h1 class="font-bold text-base leading-tight">Smart Lost & Found Polmed</h1>
                    <p class="text-xs text-blue-200">Politeknik Negeri Medan</p>
                </div>
            </div>

            <div class="space-y-3 pt-2">
                <span class="inline-flex items-center gap-1.5 text-blue-200 text-[11px] font-semibold uppercase tracking-wider">
                    🎓 KOMUNITAS POLMED
                </span>
                <h2 class="text-3xl sm:text-4xl font-extrabold leading-tight">
                    Satu kampus, saling menjaga.
                </h2>
                <p class="text-sm text-blue-100 leading-relaxed">
                    Temukan barang yang tertinggal dan bantu barang milik teman kembali pulang.
                </p>
            </div>

            <!-- Foto Gedung Polmed + Lencana -->
            <div class="relative pb-3">
                <div class="w-full aspect-video rounded-xl overflow-hidden border-2 border-white/25 shadow-lg bg-blue-950 flex items-center justify-center">
                    <img src="gedung-polmed.jpeg"
                         onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');"
                         alt="Gedung Politeknik Negeri Medan"
                         class="w-full h-full object-cover">
                    <div class="hidden text-center p-4 text-xs text-blue-200">
                        <p class="text-2xl mb-1">🏫</p>
                        <p class="font-semibold">Foto Gedung Polmed</p>
                        <p class="text-[11px] opacity-80">Simpan foto sebagai gedung-polmed.jpeg</p>
                    </div>
                </div>
                <div class="inline-flex items-center gap-1.5 bg-slate-900/90 backdrop-blur-sm text-white text-[11px] font-medium px-3 py-1.5 rounded-full border border-white/15 shadow-md -mt-4 ml-3 relative z-10">
                    <span class="text-blue-400">📍</span>
                    <span>Untuk seluruh Civitas Polmed</span>
                </div>
            </div>

            <div class="bg-white/10 border border-white/15 p-4 rounded-2xl flex items-center gap-3.5">
                <div class="w-10 h-10 rounded-xl bg-white/10 flex items-center justify-center text-xl flex-shrink-0">🤝</div>
                <div>
                    <p class="font-bold text-sm">Semua barang akan berhasil dikembalikan</p>
                    <p class="text-xs text-blue-200">Berkat kepedulian komunitas kampus.</p>
                </div>
            </div>
        </div>

        <p class="text-xs text-blue-300/80 pt-8 hidden lg:block">Politeknik Negeri Medan · Smart Campus Initiative</p>
    </aside>

    <!-- KOLOM KANAN: FORMULIR LOGIN & REGISTER -->
    <main class="lg:w-7/12 flex-1 flex items-center justify-center p-6 sm:p-10 lg:p-14 bg-white">
        <div class="w-full max-w-md space-y-6">
            <a href="index.php" class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 hover:underline">
                ← Kembali ke Beranda
            </a>

            <div class="space-y-1">
                <h2 id="auth-heading" class="text-2xl sm:text-3xl font-extrabold text-slate-900">
                    <?= $activeTab === 'register' ? 'Buat akun civitas Polmed' : 'Selamat datang kembali' ?>
                </h2>
                <p id="auth-subtext" class="text-xs sm:text-sm text-slate-500">
                    <?= $activeTab === 'register'
                        ? 'Daftar menggunakan identitas kampus untuk mulai melaporkan atau mengklaim barang.'
                        : 'Login untuk membuat laporan, mengajukan klaim, dan terhubung lewat chat.' ?>
                </p>
            </div>

            <!-- Tab Switcher Login / Register -->
            <div class="grid grid-cols-2 bg-slate-100 p-1 rounded-xl">
                <button type="button" id="tab-login" onclick="switchAuthTab('login')"
                        class="<?= $activeTab === 'login' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' ?> font-semibold py-2.5 rounded-lg text-sm transition">
                    Login
                </button>
                <button type="button" id="tab-register" onclick="switchAuthTab('register')"
                        class="<?= $activeTab === 'register' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' ?> font-semibold py-2.5 rounded-lg text-sm transition">
                    Register
                </button>
            </div>

            <!-- Alert Pesan Validasi dari Server PHP -->
            <?php if ($alertMsg !== ''): ?>
                <div id="auth-alert" class="p-3.5 rounded-xl text-xs font-medium <?= $alertType === 'success'
                    ? 'bg-emerald-50 border border-emerald-200 text-emerald-800'
                    : 'bg-rose-50 border border-rose-200 text-rose-700' ?>">
                    <?= e($alertMsg) ?>
                </div>
            <?php else: ?>
                <div id="auth-alert" class="hidden p-3.5 rounded-xl text-xs font-medium"></div>
            <?php endif; ?>

            <!-- FORM LOGIN -->
            <form id="form-login" method="POST" action="login.php" class="<?= $activeTab === 'login' ? '' : 'hidden' ?> space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="login">

                <div class="space-y-1.5">
                    <label for="login-username" class="block text-xs font-semibold text-slate-700">Username</label>
                    <input type="text" id="login-username" name="username" required
                           value="<?= $activeTab === 'login' ? e($_POST['username'] ?? '') : '' ?>"
                           placeholder="Contoh: rizky.ananda"
                           class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                </div>

                <div class="space-y-1.5">
                    <label for="login-password" class="block text-xs font-semibold text-slate-700">Password</label>
                    <div class="relative">
                        <input type="password" id="login-password" name="password" required placeholder="Masukkan password"
                               class="w-full border border-slate-200 rounded-xl px-4 py-3 pr-11 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                        <button type="button" onclick="togglePassword('login-password')" class="absolute right-3 top-3 text-slate-400 hover:text-slate-600 text-sm">👁️</button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-xs">
                    <label class="inline-flex items-center gap-2 text-slate-600 cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span>Ingat saya</span>
                    </label>
                </div>

                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-xl text-sm transition shadow-sm">
                    → Login
                </button>

                <p class="text-center text-xs text-slate-500 pt-1">
                    Belum punya akun? <button type="button" onclick="switchAuthTab('register')" class="text-blue-600 font-bold hover:underline">Register sekarang</button>
                </p>
            </form>

            <!-- FORM REGISTER -->
            <form id="form-register" method="POST" action="login.php" class="<?= $activeTab === 'register' ? '' : 'hidden' ?> space-y-3.5">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="register">

                <div class="space-y-1">
                    <label for="reg-nama" class="block text-xs font-semibold text-slate-700">Nama Lengkap *</label>
                    <input type="text" id="reg-nama" name="nama_lengkap" required
                           value="<?= $activeTab === 'register' ? e($_POST['nama_lengkap'] ?? '') : '' ?>"
                           placeholder="Sesuai KTM / Identitas Polmed"
                           class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="reg-nim" class="block text-xs font-semibold text-slate-700">NIM / NIP *</label>
                        <input type="text" id="reg-nim" name="nim_nip" required
                               value="<?= $activeTab === 'register' ? e($_POST['nim_nip'] ?? '') : '' ?>"
                               placeholder="Contoh: 2505112077"
                               class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                    </div>
                    <div class="space-y-1">
                        <label for="reg-hp" class="block text-xs font-semibold text-slate-700">Nomor HP / WA *</label>
                        <input type="tel" id="reg-hp" name="no_hp" required
                               value="<?= $activeTab === 'register' ? e($_POST['no_hp'] ?? '') : '' ?>"
                               placeholder="08xxxxxxxxxx"
                               class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                    </div>
                </div>

                <div class="space-y-1">
                    <label for="reg-username" class="block text-xs font-semibold text-slate-700">Username *</label>
                    <input type="text" id="reg-username" name="username" required
                           value="<?= $activeTab === 'register' ? e($_POST['username'] ?? '') : '' ?>"
                           placeholder="Buat username unik"
                           class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                </div>

                <div class="space-y-1">
                    <label for="reg-password" class="block text-xs font-semibold text-slate-700">Password *</label>
                    <div class="relative">
                        <input type="password" id="reg-password" name="password" required minlength="6" placeholder="Minimal 6 karakter"
                               class="w-full border border-slate-200 rounded-xl px-4 py-2.5 pr-11 text-sm focus:outline-none focus:border-blue-500">
                        <button type="button" onclick="togglePassword('reg-password')" class="absolute right-3 top-2.5 text-slate-400 hover:text-slate-600 text-sm">👁️</button>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 text-[11px] text-slate-600 pt-1 cursor-pointer">
                    <input type="checkbox" id="reg-consent" name="consent" required class="mt-0.5 rounded border-slate-300 text-blue-600">
                    <span>Saya menyetujui pengelolaan data pribadi sesuai kebijakan Politeknik Negeri Medan dan UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.</span>
                </label>

                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-xl text-sm transition shadow-sm">
                    Daftar Akun
                </button>
            </form>

            <div class="bg-emerald-50 border border-emerald-100 p-3.5 rounded-xl flex items-center gap-2.5 text-xs text-emerald-800">
                <span>🛡️</span>
                <span>Gunakan akun pribadimu. Jangan bagikan password kepada pengguna lain.</span>
            </div>
        </div>
    </main>

    <script>
        function switchAuthTab(mode) {
            const formLogin = document.getElementById("form-login");
            const formRegister = document.getElementById("form-register");
            const tabLogin = document.getElementById("tab-login");
            const tabRegister = document.getElementById("tab-register");
            const heading = document.getElementById("auth-heading");
            const subtext = document.getElementById("auth-subtext");
            const alertBox = document.getElementById("auth-alert");

            if (alertBox) alertBox.classList.add("hidden");

            if (mode === "login") {
                formLogin.classList.remove("hidden");
                formRegister.classList.add("hidden");
                tabLogin.className = "bg-white text-slate-900 font-semibold py-2.5 rounded-lg shadow-sm text-sm transition";
                tabRegister.className = "text-slate-500 hover:text-slate-800 font-semibold py-2.5 rounded-lg text-sm transition";
                heading.textContent = "Selamat datang kembali";
                subtext.textContent = "Login untuk membuat laporan, mengajukan klaim, dan terhubung lewat chat.";
            } else {
                formRegister.classList.remove("hidden");
                formLogin.classList.add("hidden");
                tabRegister.className = "bg-white text-slate-900 font-semibold py-2.5 rounded-lg shadow-sm text-sm transition";
                tabLogin.className = "text-slate-500 hover:text-slate-800 font-semibold py-2.5 rounded-lg text-sm transition";
                heading.textContent = "Buat akun civitas Polmed";
                subtext.textContent = "Daftar menggunakan identitas kampus untuk mulai melaporkan atau mengklaim barang.";
            }
        }

        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            input.type = input.type === "password" ? "text" : "password";
        }
    </script>
</body>
</html>