<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/include.php';

require_login('login.php');

$userId      = (int) $_SESSION['user_id'];
$userNama    = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$userInisial = $_SESSION['inisial'] ?? 'PG';
$userRole    = $_SESSION['role'] ?? 'Pengguna';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil daftar kategori dari database
$kategoriList = [];
try {
    $stmtKat = $pdo->query("SELECT id_kategori, nama_kategori FROM kategori ORDER BY id_kategori ASC");
    $kategoriList = $stmtKat->fetchAll();
} catch (PDOException $e) {
    $kategoriList = [];
}

$allowedLokasi = ['Gedung U201', 'Lab', 'Bengkel', 'Pendopo'];
$ikonMap = [
    'Elektronik'   => '🔌',
    'Dokumen'      => '🪪',
    'Kunci'        => '🔑',
    'Dompet'       => '👛',
    'Aksesori'     => '🧴',
    'Perlengkapan' => '🎒',
    'Lainnya'      => '📦',
];

$errorMsg   = '';
$successMsg = '';

// Nilai default form (tetap kosong/netral agar tidak mengandalkan data dummy)
$jenisForm   = $_POST['jenis_laporan'] ?? 'Temuan';
if (!in_array($jenisForm, ['Hilang', 'Temuan'], true)) {
    $jenisForm = 'Temuan';
}
$namaBarang   = trim($_POST['nama_barang'] ?? '');
$idKategori   = (int) ($_POST['id_kategori'] ?? 0);
$ciriRahasia  = trim($_POST['ciri_rahasia'] ?? '');
$lokasiPolmed = trim($_POST['lokasi_polmed'] ?? 'Gedung U201');
if (!in_array($lokasiPolmed, $allowedLokasi, true)) {
    $lokasiPolmed = 'Gedung U201';
}
$lokasiSimpan = trim($_POST['lokasi_simpan'] ?? '');
$tglKejadian  = trim($_POST['tanggal_kejadian'] ?? '');
$wktKejadian  = trim($_POST['waktu_kejadian'] ?? '');
$namaPelapor  = trim($_POST['nama_pelapor'] ?? $userNama);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errorMsg = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $isTemuan = ($jenisForm === 'Temuan');
        $adaFoto  = isset($_FILES['foto_barang']) && ($_FILES['foto_barang']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($namaBarang === '') {
            $errorMsg = 'Nama barang wajib diisi.';
        } elseif ($idKategori <= 0) {
            $errorMsg = 'Kategori barang wajib dipilih.';
        } elseif ($isTemuan && !$adaFoto) {
            $errorMsg = 'Foto barang wajib diunggah untuk laporan Barang Ditemukan.';
        } elseif ($isTemuan && $lokasiSimpan === '') {
            $errorMsg = 'Lokasi penyimpanan barang wajib diisi untuk Barang Ditemukan.';
        } elseif ($tglKejadian === '') {
            $errorMsg = 'Tanggal kejadian wajib diisi.';
        } elseif (!isset($_POST['konfirmasi_benar'])) {
            $errorMsg = 'Centang pernyataan kebenaran informasi sebelum mengirim laporan.';
        } else {
            // Pastikan id_kategori valid di tabel kategori
            $stmtCekKat = $pdo->prepare("SELECT id_kategori, nama_kategori FROM kategori WHERE id_kategori = :id LIMIT 1");
            $stmtCekKat->execute([':id' => $idKategori]);
            $katRow = $stmtCekKat->fetch();

            if (!$katRow) {
                $errorMsg = 'Kategori yang dipilih tidak valid.';
            } else {
                $namaFileFoto = null;

                // Proses unggah foto jika ada
                if ($adaFoto) {
                    $fileErr  = $_FILES['foto_barang']['error'];
                    $fileTmp  = $_FILES['foto_barang']['tmp_name'];
                    $fileSize = (int) ($_FILES['foto_barang']['size'] ?? 0);

                    if ($fileErr !== UPLOAD_ERR_OK) {
                        $errorMsg = 'Terjadi kesalahan saat mengunggah foto.';
                    } elseif ($fileSize > 2 * 1024 * 1024) {
                        $errorMsg = 'Ukuran foto melebihi batas maksimal 2 MB.';
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime  = $finfo->file($fileTmp);
                        $allowedMime = [
                            'image/jpeg' => 'jpg',
                            'image/png'  => 'png',
                        ];

                        if (!isset($allowedMime[$mime])) {
                            $errorMsg = 'Format foto tidak didukung. Harap unggah file JPG atau PNG.';
                        } else {
                            $uploadDir = __DIR__ . '/uploads/barang';
                            if (!is_dir($uploadDir)) {
                                mkdir($uploadDir, 0775, true);
                            }
                            $ext = $allowedMime[$mime];
                            $namaFileFoto = 'barang_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                            $destPath = $uploadDir . '/' . $namaFileFoto;

                            if (!move_uploaded_file($fileTmp, $destPath)) {
                                $errorMsg = 'Gagal menyimpan file foto ke server.';
                            }
                        }
                    }
                }

                if ($errorMsg === '') {
                    $statusAwal  = $isTemuan ? 'Ditemukan' : 'Hilang';
                    $ikonBarang  = $ikonMap[$katRow['nama_kategori']] ?? '📦';
                    $simpanFinal = $isTemuan ? $lokasiSimpan : null;
                    $waktuFinal  = ($wktKejadian !== '') ? $wktKejadian : null;

                    try {
                        $pdo->beginTransaction();

                        $stmtInsert = $pdo->prepare("
                            INSERT INTO barang (
                                id_user, jenis_laporan, nama_barang, id_kategori,
                                ciri_ciri, lokasi, tanggal_kejadian, waktu_kejadian,
                                lokasi_penyimpanan, foto, ikon, status
                            ) VALUES (
                                :id_user, :jenis, :nama, :id_kat,
                                :ciri, :lokasi, :tgl, :waktu,
                                :simpan, :foto, :ikon, :status
                            )
                        ");

                        $stmtInsert->execute([
                            ':id_user' => $userId,
                            ':jenis'   => $jenisForm,
                            ':nama'    => $namaBarang,
                            ':id_kat'  => $idKategori,
                            ':ciri'    => $ciriRahasia !== '' ? $ciriRahasia : '-',
                            ':lokasi'  => $lokasiPolmed,
                            ':tgl'     => $tglKejadian,
                            ':waktu'   => $waktuFinal,
                            ':simpan'  => $simpanFinal,
                            ':foto'    => $namaFileFoto,
                            ':ikon'    => $ikonBarang,
                            ':status'  => $statusAwal,
                        ]);

                        $idBarangBaru = (int) $pdo->lastInsertId();

                        $stmtRiwayat = $pdo->prepare("
                            INSERT INTO riwayat_status_barang (
                                id_barang, diubah_oleh, status_lama, status_baru, catatan
                            ) VALUES (
                                :id_barang, :oleh, NULL, :status_baru, :catatan
                            )
                        ");
                        $stmtRiwayat->execute([
                            ':id_barang'   => $idBarangBaru,
                            ':oleh'        => $userId,
                            ':status_baru' => $statusAwal,
                            ':catatan'     => 'Laporan awal dibuat oleh ' . ($namaPelapor !== '' ? $namaPelapor : $userNama),
                        ]);

                        $pdo->commit();

                        header('Location: laporan_saya.php?created=1');
                        exit;
                    } catch (PDOException $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        if ($namaFileFoto !== null && file_exists(__DIR__ . '/uploads/barang/' . $namaFileFoto)) {
                            @unlink(__DIR__ . '/uploads/barang/' . $namaFileFoto);
                        }
                        $errorMsg = 'Gagal menyimpan laporan ke database. Silakan coba lagi.';
                    }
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
    <title>Laporkan Barang - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .upload-zone:hover { background-color: #eff6ff; border-color: #3b82f6; }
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
                <a href="laporan_saya.php" class="hover:text-blue-600 transition">Laporan Saya</a>
                <a href="chat.php" class="hover:text-blue-600 transition">Pesan</a>
                <?php if ($userRole === 'Admin'): ?>
                    <a href="admin/dashboard.php" class="hover:text-blue-600 transition">Admin</a>
                <?php endif; ?>
            </nav>

            <div class="flex items-center gap-3">
                <a href="laporan_saya.php" title="<?= e($userNama) ?>" class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center"><?= e($userInisial) ?></a>
                <a href="logout.php" class="text-xs font-semibold text-rose-600 hover:underline">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">
        <div class="text-xs text-slate-500 flex items-center gap-2">
            <a href="beranda.php" class="hover:text-blue-600">🏠 Beranda</a>
            <span>›</span>
            <span class="text-blue-600 font-semibold">Laporkan barang</span>
        </div>

        <div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Laporkan Barang</h2>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">Satu laporan bisa membantu barang kembali ke pemiliknya.</p>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs sm:text-sm font-medium">
                <?= e($errorMsg) ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <!-- FORMULIR UTAMA -->
            <form id="form-laporan" method="POST" action="lapor.php" enctype="multipart/form-data" class="lg:col-span-8 bg-white p-5 sm:p-8 rounded-2xl border border-slate-200/80 shadow-sm space-y-6">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <!-- 1. Jenis Laporan -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Jenis laporan *</label>
                    <div class="grid grid-cols-2 gap-3">
                        <button type="button" id="btn-jenis-hilang" onclick="setReportType('Hilang')"
                                class="<?= $jenisForm === 'Hilang' ? 'border-blue-600 bg-blue-600 text-white shadow-sm' : 'border-slate-200 bg-slate-50 text-slate-700' ?> border font-semibold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition">
                            <span>🔍</span><span>Barang Hilang</span>
                        </button>
                        <button type="button" id="btn-jenis-temuan" onclick="setReportType('Temuan')"
                                class="<?= $jenisForm === 'Temuan' ? 'border-blue-600 bg-blue-600 text-white shadow-sm' : 'border-slate-200 bg-slate-50 text-slate-700' ?> border font-semibold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition">
                            <span>📦</span><span>Barang Ditemukan</span>
                        </button>
                    </div>
                    <input type="hidden" id="jenis-laporan" name="jenis_laporan" value="<?= e($jenisForm) ?>">
                    <p id="jenis-hint" class="text-[11px] text-slate-400">Pilih "Barang Ditemukan" jika barang sedang kamu simpan atau dititipkan.</p>
                </div>

                <hr class="border-slate-100">

                <!-- 2. Informasi Barang -->
                <div class="space-y-4">
                    <h3 class="font-bold text-slate-900 text-base">Informasi barang</h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label for="nama-barang" class="block text-xs font-semibold text-slate-700">Nama barang *</label>
                            <input type="text" id="nama-barang" name="nama_barang" required value="<?= e($namaBarang) ?>" placeholder="Masukkan nama barang" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                        </div>
                        <div class="space-y-1.5">
                            <label for="kategori-barang" class="block text-xs font-semibold text-slate-700">Kategori *</label>
                            <select id="kategori-barang" name="id_kategori" required class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm bg-white focus:outline-none focus:border-blue-500">
                                <?php if (!empty($kategoriList)): ?>
                                    <?php foreach ($kategoriList as $kat): ?>
                                        <option value="<?= (int) $kat['id_kategori'] ?>" <?= $idKategori === (int) $kat['id_kategori'] ? 'selected' : '' ?>>
                                            <?= e($kat['nama_kategori']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Unggah Foto -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-700">Foto barang <span id="foto-wajib-label"><?= $jenisForm === 'Temuan' ? '*' : '(Opsional)' ?></span></label>
                        <label for="foto-barang" class="upload-zone border-2 border-dashed border-slate-200 rounded-2xl p-6 flex flex-col items-center justify-center text-center cursor-pointer transition bg-slate-50/50">
                            <span class="text-2xl mb-1">☁️</span>
                            <span class="text-xs font-bold text-blue-600">Tarik foto ke sini atau pilih dari perangkat</span>
                            <span class="text-[11px] text-slate-400 mt-1">Format JPG / PNG • Maksimal 2 MB</span>
                            <input type="file" id="foto-barang" name="foto_barang" accept="image/jpeg, image/png" onchange="previewPhoto(event)" class="hidden">
                        </label>
                        <div id="foto-preview-box" class="hidden flex items-center justify-between bg-emerald-50 border border-emerald-200 p-3 rounded-xl text-xs">
                            <div class="flex items-center gap-3">
                                <img id="foto-preview-img" src="" alt="Preview" class="w-12 h-12 rounded-lg object-cover border border-emerald-200">
                                <div>
                                    <p id="foto-preview-name" class="font-bold text-slate-800"></p>
                                    <p id="foto-preview-size" class="text-emerald-700"></p>
                                </div>
                            </div>
                            <button type="button" onclick="clearPhoto()" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                        </div>
                    </div>

                    <!-- Deskripsi Publik -->
                    <div class="space-y-1.5">
                        <label for="deskripsi-publik" class="block text-xs font-semibold text-slate-700">Deskripsi / spesifikasi umum *</label>
                        <textarea id="deskripsi-publik" name="deskripsi_publik" rows="3" required placeholder="Tuliskan deskripsi umum barang (warna, jenis, kondisi)..." class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500"><?= e($_POST['deskripsi_publik'] ?? '') ?></textarea>
                        <p class="text-[11px] text-slate-400">Jangan tulis ciri rahasia di kolom ini karena akan tampil di halaman publik.</p>
                    </div>

                    <!-- Ciri Khusus / Rahasia -->
                    <div class="space-y-1.5 bg-amber-50/60 border border-amber-200/80 p-4 rounded-xl">
                        <label for="ciri-rahasia" class="block text-xs font-bold text-amber-900">🔒 Ciri khusus / rahasia (Tidak ditampilkan publik)</label>
                        <input type="text" id="ciri-rahasia" name="ciri_rahasia" value="<?= e($ciriRahasia) ?>" placeholder="Tuliskan ciri khusus untuk verifikasi kepemilikan" class="w-full bg-white border border-amber-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-amber-500">
                        <p class="text-[11px] text-amber-800">Digunakan sebagai acuan verifikasi kepemilikan saat ada yang mengajukan klaim.</p>
                    </div>
                </div>

                <hr class="border-slate-100">

                <!-- 3. Lokasi & Waktu -->
                <div class="space-y-4">
                    <h3 class="font-bold text-slate-900 text-base">Lokasi & waktu</h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label for="lokasi-polmed" class="block text-xs font-semibold text-slate-700">Lokasi Polmed *</label>
                            <select id="lokasi-polmed" name="lokasi_polmed" required class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm bg-white focus:outline-none focus:border-blue-500">
                                <?php foreach ($allowedLokasi as $lok): ?>
                                    <option value="<?= e($lok) ?>" <?= $lokasiPolmed === $lok ? 'selected' : '' ?>><?= e($lok) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="box-lokasi-simpan" class="<?= $jenisForm === 'Temuan' ? '' : 'hidden' ?> space-y-1.5">
                            <label for="lokasi-simpan" class="block text-xs font-semibold text-slate-700">Lokasi penyimpanan barang *</label>
                            <input type="text" id="lokasi-simpan" name="lokasi_simpan" <?= $jenisForm === 'Temuan' ? 'required' : '' ?> value="<?= e($lokasiSimpan) ?>" placeholder="Lokasi penyimpanan atau penitipan barang" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label for="tanggal-kejadian" class="block text-xs font-semibold text-slate-700">Tanggal kejadian *</label>
                            <input type="date" id="tanggal-kejadian" name="tanggal_kejadian" required value="<?= e($tglKejadian) ?>" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                        </div>
                        <div class="space-y-1.5">
                            <label for="waktu-kejadian" class="block text-xs font-semibold text-slate-700">Waktu (WIB)</label>
                            <input type="time" id="waktu-kejadian" name="waktu_kejadian" value="<?= e($wktKejadian) ?>" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500">
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label for="nama-pelapor" class="block text-xs font-semibold text-slate-700">Nama pelapor *</label>
                        <input type="text" id="nama-pelapor" name="nama_pelapor" value="<?= e($namaPelapor) ?>" required class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm bg-slate-50 focus:bg-white focus:outline-none focus:border-blue-500">
                    </div>

                    <label class="flex items-center gap-2.5 text-xs text-slate-600 pt-2 cursor-pointer">
                        <input type="checkbox" name="konfirmasi_benar" required class="rounded border-slate-300 text-blue-600">
                        <span>Saya memastikan informasi ini benar dan bersedia membantu proses pengembalian barang.</span>
                    </label>
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-6 py-3 rounded-xl text-sm transition shadow-sm">
                        ✈️ Kirim Laporan
                    </button>
                    <a href="beranda.php" class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-semibold px-5 py-3 rounded-xl text-sm transition">
                        Batal
                    </a>
                </div>
            </form>

            <!-- SIDEBAR PANDUAN -->
            <aside class="lg:col-span-4 space-y-4">
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 space-y-4">
                    <h4 class="font-bold text-slate-900 text-sm flex items-center gap-2">💡 Laporan yang membantu</h4>
                    <div class="space-y-3 text-xs">
                        <div class="flex gap-3">
                            <span class="w-6 h-6 rounded-full bg-blue-50 text-blue-600 font-bold flex items-center justify-center flex-shrink-0">1</span>
                            <div>
                                <p class="font-bold text-slate-800">Foto yang jelas</p>
                                <p class="text-slate-500">Tampilkan bentuk dan kondisi barang dengan pencahayaan baik.</p>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <span class="w-6 h-6 rounded-full bg-blue-50 text-blue-600 font-bold flex items-center justify-center flex-shrink-0">2</span>
                            <div>
                                <p class="font-bold text-slate-800">Lokasi yang spesifik</p>
                                <p class="text-slate-500">Sebutkan ruangan atau titik terakhir barang terlihat.</p>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <span class="w-6 h-6 rounded-full bg-blue-50 text-blue-600 font-bold flex items-center justify-center flex-shrink-0">3</span>
                            <div>
                                <p class="font-bold text-slate-800">Simpan ciri khusus</p>
                                <p class="text-slate-500">Gunakan ciri rahasia untuk memverifikasi pemilik asli saat klaim.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-emerald-50 border border-emerald-100 p-5 rounded-2xl space-y-1.5 text-xs">
                    <h4 class="font-bold text-emerald-900">🛡️ Data pribadi tetap aman</h4>
                    <p class="text-emerald-800 leading-relaxed">Nomor telepon dan identitas lengkap tidak dipublikasikan. Koordinasi klaim dilakukan lewat Webchat portal.</p>
                </div>
            </aside>
        </div>
    </main>

    <script>
        function setReportType(type) {
            const hiddenInput = document.getElementById("jenis-laporan");
            const btnHilang = document.getElementById("btn-jenis-hilang");
            const btnTemuan = document.getElementById("btn-jenis-temuan");
            const boxSimpan = document.getElementById("box-lokasi-simpan");
            const inputSimpan = document.getElementById("lokasi-simpan");
            const fotoWajibLabel = document.getElementById("foto-wajib-label");

            hiddenInput.value = type;

            if (type === "Hilang") {
                btnHilang.className = "border border-blue-600 bg-blue-600 text-white font-semibold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition shadow-sm";
                btnTemuan.className = "border border-slate-200 bg-slate-50 text-slate-700 font-semibold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition";
                boxSimpan.classList.add("hidden");
                inputSimpan.removeAttribute("required");
                fotoWajibLabel.textContent = "(Opsional)";
            } else {
                btnTemuan.className = "border border-blue-600 bg-blue-600 text-white font-semibold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition shadow-sm";
                btnHilang.className = "border border-slate-200 bg-slate-50 text-slate-700 font-semibold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition";
                boxSimpan.classList.remove("hidden");
                inputSimpan.setAttribute("required", "required");
                fotoWajibLabel.textContent = "*";
            }
        }

        function previewPhoto(event) {
            const file = event.target.files[0];
            if (!file) return;

            const validTypes = ["image/jpeg", "image/png"];
            if (!validTypes.includes(file.type)) {
                alert("Format file tidak didukung. Harap unggah gambar JPG atau PNG.");
                event.target.value = "";
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                alert("Ukuran file melebihi batas maksimal 2 MB.");
                event.target.value = "";
                return;
            }

            const reader = new FileReader();
            reader.onload = function (e) {
                document.getElementById("foto-preview-img").src = e.target.result;
                document.getElementById("foto-preview-name").textContent = file.name;
                document.getElementById("foto-preview-size").textContent = `${(file.size / 1024).toFixed(0)} KB • Siap diunggah`;
                document.getElementById("foto-preview-box").classList.remove("hidden");
            };
            reader.readAsDataURL(file);
        }

        function clearPhoto() {
            document.getElementById("foto-barang").value = "";
            document.getElementById("foto-preview-box").classList.add("hidden");
        }
    </script>

    <!-- TOMBOL PANDUAN MELAYANG (MENGARAH KE HALAMAN INSTRUKSI PENGGUNA) -->
    <a href="panduan.php" title="Buka Halaman Instruksi Pengguna" class="fixed bottom-5 right-5 z-40 bg-blue-600 hover:bg-blue-700 text-white font-bold px-4 py-3 rounded-full shadow-lg flex items-center gap-2 text-xs transition">
        <span class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-extrabold">?</span>
        <span>Panduan</span>
    </a>

    <?php require_once __DIR__ . '/floating_chat.php'; ?>
    
</body>
</html>