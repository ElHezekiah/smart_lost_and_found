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

$idBarang = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$alertType = '';
$alertMsg  = '';

// Ambil detail barang dari database (tanpa fallback dummy)
function fetchBarang(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT b.*, k.nama_kategori, u.nama_lengkap AS nama_pelapor
        FROM barang b
        LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
        LEFT JOIN users u ON b.id_user = u.id_user
        WHERE b.id_barang = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$item = null;
try {
    $item = fetchBarang($pdo, $idBarang);
} catch (PDOException $e) {
    $item = null;
}

// Proses POST (Ubah Status atau Ajukan Klaim) jika barang ada
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $item !== null) {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $alertType = 'error';
        $alertMsg  = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = $_POST['action'] ?? '';

        // ==========================================
        // 1. UBAH STATUS BARANG (Pemilik Laporan / Admin)
        // ==========================================
        if ($action === 'update_status') {
            $isOwnerOrAdmin = ((int) $item['id_user'] === $userId) || ($userRole === 'Admin');
            $statusBaru     = trim($_POST['status_barang'] ?? '');
            $allowedStatus  = ['Hilang', 'Ditemukan', 'Dalam Klaim', 'Dikembalikan', 'Ditutup'];

            if (!$isOwnerOrAdmin) {
                $alertType = 'error';
                $alertMsg  = 'Anda tidak memiliki izin mengubah status laporan ini.';
            } elseif (!in_array($statusBaru, $allowedStatus, true)) {
                $alertType = 'error';
                $alertMsg  = 'Status barang tidak valid.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmtUpd = $pdo->prepare("UPDATE barang SET status = :st WHERE id_barang = :id");
                    $stmtUpd->execute([
                        ':st' => $statusBaru,
                        ':id' => $idBarang,
                    ]);

                    $stmtRiw = $pdo->prepare("
                        INSERT INTO riwayat_status_barang (id_barang, diubah_oleh, status_lama, status_baru, catatan)
                        VALUES (:id_barang, :oleh, :lama, :baru, :catatan)
                    ");
                    $stmtRiw->execute([
                        ':id_barang' => $idBarang,
                        ':oleh'      => $userId,
                        ':lama'      => $item['status'],
                        ':baru'      => $statusBaru,
                        ':catatan'   => 'Status diperbarui melalui halaman detail barang.',
                    ]);

                    $pdo->commit();

                    $item = fetchBarang($pdo, $idBarang);
                    $alertType = 'success';
                    $alertMsg  = 'Status laporan berhasil diperbarui menjadi ' . $statusBaru . '.';
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $alertType = 'error';
                    $alertMsg  = 'Gagal memperbarui status barang.';
                }
            }
        }

        // ==========================================
        // 2. AJUKAN KLAIM KEPEMILIKAN
        // ==========================================
        elseif ($action === 'submit_claim') {
            $deskripsiCiri = trim($_POST['deskripsi_ciri'] ?? '');
            $adaBukti = isset($_FILES['bukti_klaim']) && ($_FILES['bukti_klaim']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($deskripsiCiri === '') {
                $alertType = 'error';
                $alertMsg  = 'Deskripsi ciri khusus barang wajib diisi.';
            } elseif (!$adaBukti) {
                $alertType = 'error';
                $alertMsg  = 'Bukti kepemilikan wajib diunggah.';
            } else {
                $fileErr  = $_FILES['bukti_klaim']['error'];
                $fileTmp  = $_FILES['bukti_klaim']['tmp_name'];
                $fileSize = (int) ($_FILES['bukti_klaim']['size'] ?? 0);

                if ($fileErr !== UPLOAD_ERR_OK) {
                    $alertType = 'error';
                    $alertMsg  = 'Terjadi kesalahan saat mengunggah bukti.';
                } elseif ($fileSize > 2 * 1024 * 1024) {
                    $alertType = 'error';
                    $alertMsg  = 'Ukuran file bukti melebihi batas maksimal 2 MB.';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = $finfo->file($fileTmp);
                    $allowedMime = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                    ];

                    if (!isset($allowedMime[$mime])) {
                        $alertType = 'error';
                        $alertMsg  = 'Format file bukti harus JPG atau PNG.';
                    } else {
                        $uploadDir = __DIR__ . '/uploads/klaim';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0775, true);
                        }
                        $namaFileBukti = 'klaim_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $allowedMime[$mime];
                        $destPath = $uploadDir . '/' . $namaFileBukti;

                        if (!move_uploaded_file($fileTmp, $destPath)) {
                            $alertType = 'error';
                            $alertMsg  = 'Gagal menyimpan file bukti ke server.';
                        } else {
                            try {
                                $pdo->beginTransaction();

                                $stmtKlaim = $pdo->prepare("
                                    INSERT INTO klaim (id_barang, id_user, jenis_klaim, deskripsi_ciri, bukti, status)
                                    VALUES (:id_barang, :id_user, 'Klaim', :ciri, :bukti, 'Menunggu Verifikasi')
                                ");
                                $stmtKlaim->execute([
                                    ':id_barang' => $idBarang,
                                    ':id_user'   => $userId,
                                    ':ciri'      => $deskripsiCiri,
                                    ':bukti'     => $namaFileBukti,
                                ]);

                                $stmtNotif = $pdo->prepare("
                                    INSERT INTO notifikasi (id_user, pesan)
                                    VALUES (:target_user, :pesan)
                                ");
                                $stmtNotif->execute([
                                    ':target_user' => (int) $item['id_user'],
                                    ':pesan'       => 'Ada pengajuan klaim baru untuk laporan "' . $item['nama_barang'] . '".',
                                ]);

                                $pdo->commit();

                                header('Location: chat.php?id_barang=' . $idBarang);
                                exit;
                            } catch (PDOException $e) {
                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }
                                if (file_exists($destPath)) {
                                    @unlink($destPath);
                                }
                                $alertType = 'error';
                                $alertMsg  = 'Gagal menyimpan pengajuan klaim.';
                            }
                        }
                    }
                }
            }
        }
    }
}

// Helper tampilan
$pelaporInisial = 'PL';
if ($item && !empty($item['nama_pelapor'])) {
    $parts = preg_split('/[\s._-]+/', trim($item['nama_pelapor']));
    $pelaporInisial = count($parts) >= 2
        ? strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1))
        : strtoupper(mb_substr($item['nama_pelapor'], 0, 2));
}

$badgeClass = 'bg-amber-100 text-amber-800';
if ($item) {
    if ($item['status'] === 'Hilang') {
        $badgeClass = 'bg-red-100 text-red-800';
    } elseif ($item['status'] === 'Dikembalikan') {
        $badgeClass = 'bg-emerald-100 text-emerald-800';
    } elseif ($item['status'] === 'Ditutup') {
        $badgeClass = 'bg-slate-200 text-slate-700';
    }
}

$canManageStatus = $item && (((int) $item['id_user'] === $userId) || ($userRole === 'Admin'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Barang - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .modal-backdrop { backdrop-filter: blur(2px); }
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
                <a href="lapor.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold">+ Buat Laporan</a>
                <a href="logout.php" class="text-xs font-semibold text-rose-600 hover:underline">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">
        <div class="flex items-center justify-between text-xs text-slate-500">
            <div class="flex items-center gap-2">
                <a href="beranda.php" class="hover:text-blue-600">🏠 Beranda</a>
                <span>›</span>
                <span class="text-blue-600 font-semibold">Detail barang</span>
            </div>
            <?php if ($item): ?>
                <span class="font-mono text-slate-400">#LF-<?= str_pad((string) $item['id_barang'], 4, '0', STR_PAD_LEFT) ?></span>
            <?php endif; ?>
        </div>

        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Detail Barang</h2>

        <?php if ($alertMsg !== ''): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium <?= $alertType === 'success'
                ? 'bg-emerald-50 border border-emerald-200 text-emerald-800'
                : 'bg-rose-50 border border-rose-200 text-rose-700' ?>">
                <?= e($alertMsg) ?>
            </div>
        <?php endif; ?>

        <?php if ($item === null): ?>
            <!-- TAMPILAN KOSONG JIKA BARANG BELUM ADA / TIDAK DITEMUKAN -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-12 text-center space-y-3 shadow-sm">
                <p class="text-4xl">📭</p>
                <h3 class="font-bold text-slate-900 text-lg">Detail barang belum tersedia</h3>
                <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
                    Data barang tidak ditemukan atau belum ada laporan barang di database.
                </p>
                <div class="pt-2">
                    <a href="beranda.php" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-semibold px-5 py-2.5 rounded-xl text-xs transition">
                        ← Kembali ke Beranda
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- KOLOM KIRI: FOTO & SPESIFIKASI -->
                <div class="lg:col-span-7 space-y-6">
                    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 space-y-3">
                        <?php if (!empty($item['foto']) && file_exists(__DIR__ . '/uploads/barang/' . $item['foto'])): ?>
                            <div class="w-full h-72 sm:h-96 bg-slate-100 rounded-xl overflow-hidden flex items-center justify-center">
                                <img src="uploads/barang/<?= e($item['foto']) ?>" alt="<?= e($item['nama_barang']) ?>" class="w-full h-full object-contain">
                            </div>
                        <?php else: ?>
                            <div class="w-full h-72 sm:h-96 bg-slate-100 rounded-xl flex items-center justify-center text-6xl">
                                <?= e($item['ikon'] ?: '📦') ?>
                            </div>
                        <?php endif; ?>
                        <p class="text-[11px] text-slate-400">Foto asli dari pelapor • Ciri rahasia disembunyikan untuk verifikasi</p>
                    </div>

                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 space-y-4">
                        <h3 class="font-bold text-slate-900 text-base">Deskripsi & spesifikasi</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Jenis laporan: <strong><?= e($item['jenis_laporan']) ?></strong> · Lokasi kejadian di <strong><?= e($item['lokasi']) ?></strong>.
                        </p>
                        <div class="border-t border-slate-100 pt-4 grid grid-cols-2 gap-y-3 text-xs">
                            <span class="text-slate-400">Kategori</span>
                            <span class="font-semibold text-slate-800"><?= e($item['nama_kategori'] ?? '-') ?></span>
                            <span class="text-slate-400">Lokasi penyimpanan</span>
                            <span class="font-semibold text-slate-800"><?= e($item['lokasi_penyimpanan'] ?: 'Belum ditentukan') ?></span>
                            <?php if ($canManageStatus && !empty($item['ciri_ciri']) && $item['ciri_ciri'] !== '-'): ?>
                                <span class="text-amber-700 font-medium">🔒 Ciri rahasia (Khusus Anda/Admin)</span>
                                <span class="font-semibold text-amber-900"><?= e($item['ciri_ciri']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- KOLOM KANAN: INFO UTAMA, KLAIM & UBAH STATUS -->
                <div class="lg:col-span-5 space-y-5">
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 space-y-5">
                        <div class="flex items-center justify-between">
                            <span class="<?= $badgeClass ?> text-[11px] font-bold px-3 py-1 rounded-full uppercase">● <?= e($item['status']) ?></span>
                            <span class="text-xs text-slate-400 font-medium"><?= e($item['nama_kategori'] ?? '-') ?></span>
                        </div>

                        <h3 class="text-2xl font-extrabold text-slate-900"><?= e($item['nama_barang']) ?></h3>

                        <div class="space-y-3 text-xs">
                            <div class="flex items-start gap-3">
                                <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0">📍</span>
                                <div>
                                    <p class="font-bold text-slate-800"><?= e($item['lokasi']) ?></p>
                                    <p class="text-slate-500">Area Kampus Politeknik Negeri Medan</p>
                                </div>
                            </div>
                            <div class="flex items-start gap-3">
                                <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0">📅</span>
                                <div>
                                    <p class="font-bold text-slate-800">
                                        <?= e(date('d-m-Y', strtotime($item['tanggal_kejadian']))) ?><?= !empty($item['waktu_kejadian']) ? ', ' . e(substr($item['waktu_kejadian'], 0, 5)) . ' WIB' : '' ?>
                                    </p>
                                    <p class="text-slate-500">Waktu kejadian dilaporkan</p>
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-slate-100 pt-4 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center"><?= e($pelaporInisial) ?></div>
                                <div>
                                    <p class="text-[10px] text-slate-400 uppercase font-bold">Dilaporkan oleh</p>
                                    <p class="text-xs font-bold text-slate-800"><?= e($item['nama_pelapor'] ?? 'Civitas Polmed') ?></p>
                                </div>
                            </div>
                            <span class="text-emerald-600 text-xs font-semibold">✓ Terverifikasi</span>
                        </div>

                        <?php if ((int) $item['id_user'] !== $userId && !in_array($item['status'], ['Dikembalikan', 'Ditutup'], true)): ?>
                            <button type="button" onclick="openClaimModal()" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3.5 px-4 rounded-xl text-sm transition shadow-sm flex items-center justify-center gap-2">
                                <span>💬</span><span>Ajukan Klaim / Pengembalian</span>
                            </button>
                            <p class="text-[11px] text-center text-slate-400">Lanjutkan ke chat dengan pelapor untuk verifikasi kepemilikan.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Reminder Box -->
                    <div class="bg-emerald-50 border border-emerald-100 p-4 rounded-2xl text-xs space-y-1">
                        <p class="font-bold text-emerald-900">🛡️ Barang ini milikmu?</p>
                        <p class="text-emerald-800 leading-relaxed">Siapkan bukti kepemilikan atau ciri khusus yang hanya kamu tahu. Hindari mengirim kata sandi dan data sensitif.</p>
                    </div>

                    <!-- Panel Khusus Pemilik Laporan -->
                    <?php if ($canManageStatus): ?>
                        <form method="POST" action="detail.php?id=<?= (int) $item['id_barang'] ?>" class="bg-white p-5 rounded-2xl border border-slate-200/80 space-y-4">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="update_status">

                            <div>
                                <span class="text-[10px] font-bold text-blue-600 uppercase tracking-wider">Khusus Pemilik Laporan</span>
                                <h4 class="font-bold text-slate-900 text-sm">Ubah Status Barang</h4>
                                <p class="text-[11px] text-slate-500">Perbarui setelah proses pengembalian selesai.</p>
                            </div>

                            <div class="grid grid-cols-2 gap-3 text-xs">
                                <label class="border border-blue-200 bg-blue-50/40 p-3 rounded-xl cursor-pointer flex items-start gap-2">
                                    <input type="radio" name="status_barang" value="Ditemukan" <?= $item['status'] === 'Ditemukan' ? 'checked' : '' ?> class="mt-0.5 text-blue-600">
                                    <div>
                                        <p class="font-bold text-slate-800">Ditemukan</p>
                                        <p class="text-[10px] text-slate-500">Masih disimpan pelapor</p>
                                    </div>
                                </label>
                                <label class="border border-slate-200 p-3 rounded-xl cursor-pointer flex items-start gap-2">
                                    <input type="radio" name="status_barang" value="Dikembalikan" <?= $item['status'] === 'Dikembalikan' ? 'checked' : '' ?> class="mt-0.5 text-blue-600">
                                    <div>
                                        <p class="font-bold text-slate-800">Dikembalikan</p>
                                        <p class="text-[10px] text-slate-500">Sudah diterima pemilik</p>
                                    </div>
                                </label>
                            </div>

                            <button type="submit" class="bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold px-4 py-2.5 rounded-xl text-xs transition">
                                Simpan Status
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <?php if ($item !== null): ?>
        <!-- MODAL PENGAJUAN KLAIM -->
        <div id="claim-modal" class="hidden modal-backdrop fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white w-full max-w-md rounded-2xl p-6 space-y-4 shadow-xl">
                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-lg">Ajukan Klaim Kepemilikan</h3>
                    <button type="button" onclick="closeClaimModal()" class="text-slate-400 hover:text-slate-600 text-lg">✕</button>
                </div>
                <p class="text-xs text-slate-500">Isi ciri khusus dan unggah bukti kepemilikan (foto kotak, nota, atau foto lama) untuk membuka Webchat dengan pelapor.</p>

                <form method="POST" action="detail.php?id=<?= (int) $item['id_barang'] ?>" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="submit_claim">

                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Deskripsi ciri khusus barang *</label>
                        <textarea name="deskripsi_ciri" required rows="3" placeholder="Sebutkan ciri khusus yang tidak tertulis di laporan..." class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs focus:outline-none focus:border-blue-500"></textarea>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Bukti kepemilikan (JPG/PNG, maks 2 MB) *</label>
                        <input type="file" name="bukti_klaim" accept="image/jpeg, image/png" required class="w-full text-xs text-slate-600 border border-slate-200 rounded-xl p-2">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" onclick="closeClaimModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Batal</button>
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Ajukan & Buka Chat</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <script>
        function openClaimModal() {
            const modal = document.getElementById("claim-modal");
            if (modal) modal.classList.remove("hidden");
        }

        function closeClaimModal() {
            const modal = document.getElementById("claim-modal");
            if (modal) modal.classList.add("hidden");
        }
    </script>

    <!-- TOMBOL PANDUAN MELAYANG -->
    <a href="panduan.php" title="Buka Halaman Instruksi Pengguna" class="fixed bottom-5 right-5 z-40 bg-blue-600 hover:bg-blue-700 text-white font-bold px-4 py-3 rounded-full shadow-lg flex items-center gap-2 text-xs transition">
        <span class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-extrabold">?</span>
        <span>Panduan</span>
    </a>

    <?php require_once __DIR__ . '/floating_chat.php'; ?>
    
</body>
</html>