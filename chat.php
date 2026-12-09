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

function buat_inisial(string $nama): string
{
    $nama = trim($nama);
    if ($nama === '') {
        return 'PG';
    }
    $parts = preg_split('/[\s._-]+/', $nama);
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($nama, 0, 2));
}

$alertType = '';
$alertMsg  = '';

$reqIdBarang = isset($_REQUEST['id_barang']) ? (int) $_REQUEST['id_barang'] : 0;
$reqPartner  = isset($_REQUEST['partner']) ? (int) $_REQUEST['partner'] : 0;

// ==========================================
// PROSES POST: KIRIM PESAN E2EE / KONFIRMASI DIKEMBALIKAN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $alertType = 'error';
        $alertMsg  = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action   = $_POST['action'] ?? '';
        $idBarang = (int) ($_POST['id_barang'] ?? 0);
        $idLawan  = (int) ($_POST['id_lawan'] ?? 0);

        if ($idBarang <= 0) {
            $alertType = 'error';
            $alertMsg  = 'Barang obrolan tidak valid.';
        } else {
            try {
                $stmtBrg = $pdo->prepare("
                    SELECT id_barang, id_user, nama_barang, status
                    FROM barang
                    WHERE id_barang = :id
                    LIMIT 1
                ");
                $stmtBrg->execute([':id' => $idBarang]);
                $brgRow = $stmtBrg->fetch();

                if (!$brgRow) {
                    $alertType = 'error';
                    $alertMsg  = 'Data barang tidak ditemukan.';
                } elseif ($action === 'send_message') {
                    $isiPesan    = trim($_POST['isi_pesan'] ?? '');
                    $ivBase64    = trim($_POST['iv'] ?? '');
                    $isEncrypted = ((int) ($_POST['is_encrypted'] ?? 0)) === 1 ? 1 : 0;

                    if ($isiPesan === '' || ($isEncrypted === 1 && $ivBase64 === '')) {
                        $alertType = 'error';
                        $alertMsg  = 'Pesan terenkripsi tidak lengkap atau kosong.';
                    } elseif ($idLawan <= 0 || $idLawan === $userId) {
                        $alertType = 'error';
                        $alertMsg  = 'Tujuan penerima pesan tidak valid.';
                    } else {
                        $stmtPesan = $pdo->prepare("
                            INSERT INTO pesan (id_barang, id_pengirim, id_penerima, isi_pesan, iv, is_encrypted)
                            VALUES (:brg, :pengirim, :penerima, :isi, :iv, :enc)
                        ");
                        $stmtPesan->execute([
                            ':brg'      => $idBarang,
                            ':pengirim' => $userId,
                            ':penerima' => $idLawan,
                            ':isi'      => $isiPesan,
                            ':iv'       => $isEncrypted === 1 ? $ivBase64 : null,
                            ':enc'      => $isEncrypted,
                        ]);

                        header('Location: chat.php?id_barang=' . $idBarang . '&partner=' . $idLawan);
                        exit;
                    }
                } elseif ($action === 'confirm_return') {
                    $isOwnerOrAdmin = ((int) $brgRow['id_user'] === $userId) || ($userRole === 'Admin');
                    if (!$isOwnerOrAdmin) {
                        $alertType = 'error';
                        $alertMsg  = 'Hanya pemilik laporan atau admin yang dapat mengonfirmasi pengembalian barang.';
                    } else {
                        $pdo->beginTransaction();

                        $statusLama = $brgRow['status'];
                        $stmtUpd = $pdo->prepare("UPDATE barang SET status = 'Dikembalikan' WHERE id_barang = :id");
                        $stmtUpd->execute([':id' => $idBarang]);

                        $stmtRiw = $pdo->prepare("
                            INSERT INTO riwayat_status_barang (id_barang, diubah_oleh, status_lama, status_baru, catatan)
                            VALUES (:id_barang, :oleh, :lama, 'Dikembalikan', :catatan)
                        ");
                        $stmtRiw->execute([
                            ':id_barang' => $idBarang,
                            ':oleh'      => $userId,
                            ':lama'      => $statusLama,
                            ':catatan'   => 'Dikonfirmasi Dikembalikan melalui halaman Pesan.',
                        ]);

                        if ($idLawan > 0 && $idLawan !== $userId) {
                            $stmtAutoMsg = $pdo->prepare("
                                INSERT INTO pesan (id_barang, id_pengirim, id_penerima, isi_pesan, iv, is_encrypted)
                                VALUES (:brg, :pengirim, :penerima, :isi, NULL, 0)
                            ");
                            $stmtAutoMsg->execute([
                                ':brg'      => $idBarang,
                                ':pengirim' => $userId,
                                ':penerima' => $idLawan,
                                ':isi'      => '✅ Status laporan "' . $brgRow['nama_barang'] . '" telah diperbarui menjadi DIKEMBALIKAN. Terima kasih sudah saling membantu!',
                            ]);

                            $stmtNotif = $pdo->prepare("
                                INSERT INTO notifikasi (id_user, pesan)
                                VALUES (:uid, :pesan)
                            ");
                            $stmtNotif->execute([
                                ':uid'   => $idLawan,
                                ':pesan' => 'Status barang "' . $brgRow['nama_barang'] . '" telah diperbarui menjadi Dikembalikan.',
                            ]);
                        }

                        $pdo->commit();

                        header('Location: chat.php?id_barang=' . $idBarang . ($idLawan > 0 ? '&partner=' . $idLawan : '') . '&returned=1');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $alertType = 'error';
                $alertMsg  = 'Terjadi kesalahan saat memproses permintaan.';
            }
        }
    }
}

if (isset($_GET['returned'])) {
    $alertType = 'success';
    $alertMsg  = 'Status barang berhasil dikonfirmasi menjadi Dikembalikan.';
}

// Ambil public_key milik user sendiri
$myPublicKey = '';
try {
    $stmtMyPk = $pdo->prepare("SELECT public_key FROM users WHERE id_user = :uid LIMIT 1");
    $stmtMyPk->execute([':uid' => $userId]);
    $myPublicKey = (string) ($stmtMyPk->fetchColumn() ?: '');
} catch (PDOException $e) {
    $myPublicKey = '';
}

// ==========================================
// AMBIL DAFTAR KONTAK CHAT DARI TABEL PESAN
// ==========================================
$threads = [];
$threadMap = [];

try {
    $stmtThreads = $pdo->prepare("
        SELECT
            b.id_barang,
            b.nama_barang,
            b.status AS status_barang,
            b.id_user AS id_pemilik_laporan,
            CASE WHEN p.id_pengirim = :u1 THEN p.id_penerima ELSE p.id_pengirim END AS id_lawan,
            u.nama_lengkap AS nama_lawan,
            u.public_key AS pk_lawan,
            MAX(p.id_pesan) AS last_id_pesan,
            MAX(p.dikirim_pada) AS last_waktu
        FROM pesan p
        INNER JOIN barang b ON p.id_barang = b.id_barang
        INNER JOIN users u ON u.id_user = CASE WHEN p.id_pengirim = :u2 THEN p.id_penerima ELSE p.id_pengirim END
        WHERE p.id_pengirim = :u3 OR p.id_penerima = :u4
        GROUP BY b.id_barang, b.nama_barang, b.status, b.id_user, id_lawan, u.nama_lengkap, u.public_key
        ORDER BY last_waktu DESC
    ");
    $stmtThreads->execute([
        ':u1' => $userId,
        ':u2' => $userId,
        ':u3' => $userId,
        ':u4' => $userId,
    ]);
    $rawThreads = $stmtThreads->fetchAll();

    foreach ($rawThreads as $rt) {
        $key = (int) $rt['id_barang'] . ':' . (int) $rt['id_lawan'];
        $lastText = '';
        $lastEnc  = 0;
        if (!empty($rt['last_id_pesan'])) {
            $stmtLast = $pdo->prepare("SELECT isi_pesan, is_encrypted FROM pesan WHERE id_pesan = :pid LIMIT 1");
            $stmtLast->execute([':pid' => (int) $rt['last_id_pesan']]);
            $lastRow = $stmtLast->fetch();
            if ($lastRow) {
                $lastEnc  = (int) ($lastRow['is_encrypted'] ?? 0);
                $lastText = $lastEnc === 1 ? '🔒 Pesan terenkripsi E2EE' : (string) ($lastRow['isi_pesan'] ?? '');
            }
        }
        $threadMap[$key] = [
            'id_barang'          => (int) $rt['id_barang'],
            'nama_barang'        => $rt['nama_barang'],
            'status_barang'      => $rt['status_barang'],
            'id_pemilik_laporan' => (int) $rt['id_pemilik_laporan'],
            'id_lawan'           => (int) $rt['id_lawan'],
            'nama_lawan'         => $rt['nama_lawan'],
            'pk_lawan'           => (string) ($rt['pk_lawan'] ?? ''),
            'inisial_lawan'      => buat_inisial($rt['nama_lawan']),
            'last_pesan'         => $lastText,
            'last_waktu'         => $rt['last_waktu'],
        ];
    }

    if ($reqIdBarang > 0) {
        $stmtTargetBrg = $pdo->prepare("
            SELECT b.id_barang, b.nama_barang, b.status AS status_barang, b.id_user AS id_pemilik_laporan,
                   u.nama_lengkap AS nama_pemilik, u.public_key AS pk_pemilik
            FROM barang b
            INNER JOIN users u ON b.id_user = u.id_user
            WHERE b.id_barang = :id
            LIMIT 1
        ");
        $stmtTargetBrg->execute([':id' => $reqIdBarang]);
        $tBrg = $stmtTargetBrg->fetch();

        if ($tBrg) {
            $targetLawanId = $reqPartner > 0 ? $reqPartner : (int) $tBrg['id_pemilik_laporan'];
            if ($targetLawanId > 0 && $targetLawanId !== $userId) {
                $key = (int) $tBrg['id_barang'] . ':' . $targetLawanId;
                if (!isset($threadMap[$key])) {
                    $namaLawanTarget = $tBrg['nama_pemilik'];
                    $pkLawanTarget   = (string) ($tBrg['pk_pemilik'] ?? '');
                    if ($targetLawanId !== (int) $tBrg['id_pemilik_laporan']) {
                        $stmtUserLawan = $pdo->prepare("SELECT nama_lengkap, public_key FROM users WHERE id_user = :uid LIMIT 1");
                        $stmtUserLawan->execute([':uid' => $targetLawanId]);
                        $uLawan = $stmtUserLawan->fetch();
                        if ($uLawan) {
                            $namaLawanTarget = $uLawan['nama_lengkap'];
                            $pkLawanTarget   = (string) ($uLawan['public_key'] ?? '');
                        }
                    }

                    $threadMap[$key] = [
                        'id_barang'          => (int) $tBrg['id_barang'],
                        'nama_barang'        => $tBrg['nama_barang'],
                        'status_barang'      => $tBrg['status_barang'],
                        'id_pemilik_laporan' => (int) $tBrg['id_pemilik_laporan'],
                        'id_lawan'           => $targetLawanId,
                        'nama_lawan'         => $namaLawanTarget,
                        'pk_lawan'           => $pkLawanTarget,
                        'inisial_lawan'      => buat_inisial($namaLawanTarget),
                        'last_pesan'         => 'Mulai percakapan mengenai barang ini.',
                        'last_waktu'         => date('Y-m-d H:i:s'),
                    ];
                }
            }
        }
    }

    $threads = array_values($threadMap);
} catch (PDOException $e) {
    $threads = [];
}

// Tentukan obrolan aktif
$activeThread = null;
if (!empty($threads)) {
    foreach ($threads as $th) {
        if ($reqIdBarang > 0 && $th['id_barang'] === $reqIdBarang) {
            if ($reqPartner <= 0 || $th['id_lawan'] === $reqPartner) {
                $activeThread = $th;
                break;
            }
        }
    }
    if ($activeThread === null) {
        $activeThread = $threads[0];
    }
}

// Ambil isi pesan obrolan aktif & tandai pesan masuk sebagai dibaca
$messages = [];
if ($activeThread !== null) {
    try {
        $stmtMsgs = $pdo->prepare("
            SELECT id_pesan, id_pengirim, id_penerima, isi_pesan, iv, is_encrypted, dikirim_pada
            FROM pesan
            WHERE id_barang = :brg
              AND ((id_pengirim = :u1 AND id_penerima = :u2) OR (id_pengirim = :u3 AND id_penerima = :u4))
            ORDER BY dikirim_pada ASC, id_pesan ASC
        ");
        $stmtMsgs->execute([
            ':brg' => $activeThread['id_barang'],
            ':u1'  => $userId,
            ':u2'  => $activeThread['id_lawan'],
            ':u3'  => $activeThread['id_lawan'],
            ':u4'  => $userId,
        ]);
        $messages = $stmtMsgs->fetchAll();

        $stmtRead = $pdo->prepare("
            UPDATE pesan
            SET dibaca = 1
            WHERE id_barang = :brg
              AND id_pengirim = :lawan
              AND id_penerima = :me
              AND dibaca = 0
        ");
        $stmtRead->execute([
            ':brg'   => $activeThread['id_barang'],
            ':lawan' => $activeThread['id_lawan'],
            ':me'    => $userId,
        ]);
    } catch (PDOException $e) {
        $messages = [];
    }
}

$canConfirmReturn = $activeThread
    && (($activeThread['id_pemilik_laporan'] === $userId) || ($userRole === 'Admin'))
    && ($activeThread['status_barang'] !== 'Dikembalikan');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesan & Verifikasi - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
        .chat-scroll::-webkit-scrollbar { width: 6px; }
        .chat-scroll::-webkit-scrollbar-track { background: #f1f5f9; }
        .chat-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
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

            <nav class="hidden md:flex items-center gap-8 text-sm font-medium text-slate-600">
                <a href="beranda.php" class="hover:text-blue-600 transition">Beranda</a>
                <a href="laporan_saya.php" class="hover:text-blue-600 transition">Laporan saya</a>
                <a href="chat.php" class="text-blue-600 font-bold border-b-2 border-blue-600 py-1">Pesan</a>
                <a href="panduan.php" class="hover:text-blue-600 transition">Panduan</a>
                <?php if ($userRole === 'Admin'): ?>
                    <a href="admin/dashboard.php" class="hover:text-blue-600 transition">Admin</a>
                <?php endif; ?>
            </nav>

            <div class="flex items-center gap-2 sm:gap-3">
                <a href="laporan_saya.php" title="<?= e($userNama) ?>" class="flex items-center gap-2 bg-slate-50 hover:bg-slate-100 border border-slate-200 px-2.5 py-1.5 rounded-full transition">
                    <span class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center"><?= e($userInisial) ?></span>
                    <span class="hidden lg:inline text-xs font-semibold text-slate-700 max-w-[110px] truncate"><?= e($userNama) ?></span>
                </a>
                <a href="lapor.php" class="bg-blue-600 hover:bg-blue-700 text-white px-3 sm:px-4 py-2.5 rounded-lg flex items-center gap-1.5 transition shadow-sm text-xs sm:text-sm font-semibold">
                    <span>+</span>
                    <span class="hidden sm:inline">Buat Laporan</span>
                </a>
                <a href="logout.php" class="text-xs font-semibold text-rose-600 hover:bg-rose-50 px-2.5 py-2 rounded-lg transition">Logout</a>
            </div>
        </div>
    </header>

    <!-- MAIN CHAT CONTAINER -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-6 flex-grow w-full space-y-4">
        <?php if ($alertMsg !== ''): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium <?= $alertType === 'success'
                ? 'bg-emerald-50 border border-emerald-200 text-emerald-800'
                : 'bg-rose-50 border border-rose-200 text-rose-700' ?>">
                <?= e($alertMsg) ?>
            </div>
        <?php endif; ?>

        <div id="e2ee-banner" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs"></div>

        <div class="bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden grid grid-cols-1 lg:grid-cols-12 min-h-[560px]">

            <!-- KOLOM KIRI: DAFTAR OBROLAN -->
            <aside class="lg:col-span-4 border-b lg:border-b-0 lg:border-r border-slate-100 flex flex-col">
                <div class="p-4 border-b border-slate-100">
                    <h2 class="font-bold text-slate-900 text-base">Pesan & Verifikasi</h2>
                    <p class="text-xs text-slate-500">Koordinasi pengembalian barang kampus</p>
                </div>

                <div class="divide-y divide-slate-100 overflow-y-auto">
                    <?php if (empty($threads)): ?>
                        <div class="p-8 text-center space-y-1.5">
                            <p class="text-2xl">💬</p>
                            <p class="text-xs font-semibold text-slate-700">Belum ada percakapan</p>
                            <p class="text-[11px] text-slate-400">Ajukan klaim pada detail barang untuk memulai obrolan.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($threads as $th): ?>
                            <?php
                                $isSelected = $activeThread
                                    && $th['id_barang'] === $activeThread['id_barang']
                                    && $th['id_lawan'] === $activeThread['id_lawan'];
                                $hrefThread = 'chat.php?id_barang=' . $th['id_barang'] . '&partner=' . $th['id_lawan'];
                                $waktuSingkat = !empty($th['last_waktu']) ? date('d/m H:i', strtotime($th['last_waktu'])) : '';
                            ?>
                            <a href="<?= e($hrefThread) ?>"
                               class="w-full text-left p-4 transition flex items-start gap-3 <?= $isSelected ? 'bg-blue-50/70' : 'hover:bg-slate-50' ?>">
                                <div class="w-10 h-10 rounded-full bg-blue-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
                                    <?= e($th['inisial_lawan']) ?>
                                </div>
                                <div class="min-w-0 flex-grow">
                                    <div class="flex justify-between items-center gap-2">
                                        <p class="font-bold text-slate-900 text-xs truncate"><?= e($th['nama_lawan']) ?></p>
                                        <span class="text-[10px] text-slate-400 flex-shrink-0"><?= e($waktuSingkat) ?></span>
                                    </div>
                                    <p class="text-[11px] font-semibold text-blue-600 truncate"><?= e($th['nama_barang']) ?></p>
                                    <p class="text-xs text-slate-500 truncate mt-0.5"><?= e($th['last_pesan'] ?: 'Belum ada pesan') ?></p>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </aside>

            <!-- KOLOM KANAN: RUANG OBROLAN AKTIF -->
            <section class="lg:col-span-8 flex flex-col justify-between bg-slate-50/40">
                <?php if ($activeThread === null): ?>
                    <div class="flex-grow flex flex-col items-center justify-center p-10 text-center space-y-2">
                        <p class="text-4xl">📭</p>
                        <h3 class="font-bold text-slate-900 text-base">Daftar chat masih kosong</h3>
                        <p class="text-xs text-slate-500 max-w-sm">
                            Kamu belum pernah memulai percakapan. Cari barang di beranda dan buka halaman detail barang untuk mulai chat dengan pelapor.
                        </p>
                        <div class="pt-2">
                            <a href="beranda.php" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2.5 rounded-xl text-xs transition">
                                Cari Barang
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <?php
                        $statusBadgeClass = 'bg-amber-100 text-amber-800';
                        if ($activeThread['status_barang'] === 'Hilang') {
                            $statusBadgeClass = 'bg-rose-100 text-rose-800';
                        } elseif ($activeThread['status_barang'] === 'Dikembalikan') {
                            $statusBadgeClass = 'bg-emerald-100 text-emerald-800';
                        } elseif ($activeThread['status_barang'] === 'Ditutup') {
                            $statusBadgeClass = 'bg-slate-200 text-slate-700';
                        }
                    ?>

                    <!-- Header Chat -->
                    <div class="bg-white p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-blue-600 text-white font-bold text-xs flex items-center justify-center">
                                <?= e($activeThread['inisial_lawan']) ?>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="font-bold text-slate-900 text-sm"><?= e($activeThread['nama_lawan']) ?></h3>
                                    <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold px-2 py-0.5 rounded-full">
                                        🔒 E2EE
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500">
                                    Barang:
                                    <a href="detail.php?id=<?= (int) $activeThread['id_barang'] ?>" class="font-semibold text-slate-700 hover:text-blue-600 underline">
                                        <?= e($activeThread['nama_barang']) ?>
                                    </a>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span class="<?= $statusBadgeClass ?> text-[10px] font-bold px-2.5 py-1 rounded-full uppercase">
                                ● <?= e($activeThread['status_barang']) ?>
                            </span>

                            <?php if ($canConfirmReturn): ?>
                                <form method="POST" action="chat.php" onsubmit="return confirm('Konfirmasi bahwa barang ini telah diserahkan dan diterima pemiliknya?');">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="confirm_return">
                                    <input type="hidden" name="id_barang" value="<?= (int) $activeThread['id_barang'] ?>">
                                    <input type="hidden" name="id_lawan" value="<?= (int) $activeThread['id_lawan'] ?>">
                                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3.5 py-2 rounded-xl transition shadow-sm">
                                        ✓ Konfirmasi Dikembalikan
                                    </button>
                                </form>
                            <?php elseif ($activeThread['status_barang'] === 'Dikembalikan'): ?>
                                <span class="bg-slate-200 text-slate-600 text-xs font-semibold px-3.5 py-2 rounded-xl">
                                    ✓ Sudah Dikembalikan
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Peringatan Keamanan -->
                    <div class="bg-amber-50/80 border-b border-amber-100 px-4 py-2 text-[11px] text-amber-900 flex items-center gap-2">
                        <span>🛡️</span>
                        <span>Pesan dilindungi enkripsi End-to-End (E2EE). Tetap jaga privasi dan sepakati pertemuan di area publik kampus.</span>
                    </div>

                    <!-- Area Pesan -->
                    <div id="chat-messages" class="p-4 sm:p-6 space-y-4 overflow-y-auto chat-scroll flex-grow max-h-[360px]">
                        <?php if (empty($messages)): ?>
                            <div class="text-center py-10 text-xs text-slate-400">
                                Belum ada pesan di obrolan ini. Mulai kirim pesan untuk mencocokkan ciri barang atau jadwal bertemu.
                            </div>
                        <?php else: ?>
                            <?php foreach ($messages as $msg): ?>
                                <?php
                                    $isMe     = ((int) $msg['id_pengirim'] === $userId);
                                    $isEnc    = ((int) ($msg['is_encrypted'] ?? 0)) === 1;
                                    $jamKirim = !empty($msg['dikirim_pada']) ? date('H:i', strtotime($msg['dikirim_pada'])) : '';
                                ?>
                                <div class="flex <?= $isMe ? 'justify-end' : 'justify-start' ?>">
                                    <div class="max-w-xs sm:max-w-md px-4 py-2.5 rounded-2xl text-xs sm:text-sm space-y-1 <?= $isMe
                                        ? 'bg-blue-600 text-white rounded-br-sm'
                                        : 'bg-white border border-slate-200 text-slate-800 rounded-bl-sm shadow-2xs' ?>">
                                        <?php if ($isEnc): ?>
                                            <p class="leading-relaxed e2ee-msg"
                                               data-encrypted="1"
                                               data-iv="<?= e((string) ($msg['iv'] ?? '')) ?>"
                                               data-cipher="<?= e((string) $msg['isi_pesan']) ?>">
                                                🔓 Mendekripsi pesan...
                                            </p>
                                        <?php else: ?>
                                            <p class="leading-relaxed"><?= nl2br(e($msg['isi_pesan'])) ?></p>
                                        <?php endif; ?>
                                        <p class="text-[10px] text-right <?= $isMe ? 'text-blue-100' : 'text-slate-400' ?>"><?= e($jamKirim) ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Form Kirim Pesan E2EE -->
                    <?php if (empty($activeThread['pk_lawan'])): ?>
                        <div class="bg-amber-50 p-4 border-t border-amber-200 text-xs text-amber-900">
                            ⚠️ <strong><?= e($activeThread['nama_lawan']) ?></strong> belum mengaktifkan kunci enkripsi E2EE (belum membuka halaman Pesan). Minta lawan bicara membuka halaman <strong>Pesan</strong> sekali agar obrolan terenkripsi dapat dimulai.
                        </div>
                    <?php else: ?>
                        <form id="chat-e2ee-form" method="POST" action="chat.php" class="bg-white p-3 sm:p-4 border-t border-slate-100 flex items-center gap-2">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="send_message">
                            <input type="hidden" name="id_barang" value="<?= (int) $activeThread['id_barang'] ?>">
                            <input type="hidden" name="id_lawan" value="<?= (int) $activeThread['id_lawan'] ?>">
                            <input type="hidden" name="isi_pesan" id="hidden-cipher">
                            <input type="hidden" name="iv" id="hidden-iv">
                            <input type="hidden" name="is_encrypted" value="1">

                            <input type="text" id="plain-message-input" placeholder="Tulis pesan terenkripsi E2EE..." required autocomplete="off" class="flex-grow bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                            <button type="submit" id="btn-send-e2ee" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-5 py-2.5 rounded-xl text-xs sm:text-sm transition flex-shrink-0">
                                Kirim 🔒
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

        </div>
    </main>

    <!-- TOMBOL PANDUAN MELAYANG -->
    <a href="panduan.php" title="Buka Halaman Instruksi Pengguna" class="fixed bottom-5 right-5 z-40 bg-blue-600 hover:bg-blue-700 text-white font-bold px-4 py-3 rounded-full shadow-lg flex items-center gap-2 text-xs transition">
        <span class="w-5 h-5 rounded-full bg-white text-blue-600 flex items-center justify-center font-extrabold">?</span>
        <span>Panduan</span>
    </a>

    <script>
        const MY_USER_ID = <?= json_encode($userId) ?>;
        const CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token']) ?>;
        const SERVER_HAS_MY_PK = <?= json_encode($myPublicKey !== '') ?>;
        const PARTNER_PUBLIC_KEY = <?= json_encode($activeThread['pk_lawan'] ?? '') ?>;

        const DB_NAME = "slf_e2ee_db";
        const STORE_NAME = "keys";

        function showE2eeError(msg) {
            const banner = document.getElementById("e2ee-banner");
            if (banner) {
                banner.textContent = msg;
                banner.classList.remove("hidden");
            }
        }

        function openKeyDb() {
            return new Promise((resolve, reject) => {
                const req = indexedDB.open(DB_NAME, 1);
                req.onupgradeneeded = () => {
                    req.result.createObjectStore(STORE_NAME);
                };
                req.onsuccess = () => resolve(req.result);
                req.onerror = () => reject(req.error);
            });
        }

        async function saveKeyRecord(keyName, value) {
            const db = await openKeyDb();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(STORE_NAME, "readwrite");
                tx.objectStore(STORE_NAME).put(value, keyName);
                tx.oncomplete = () => resolve();
                tx.onerror = () => reject(tx.error);
            });
        }

        async function loadKeyRecord(keyName) {
            const db = await openKeyDb();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(STORE_NAME, "readonly");
                const req = tx.objectStore(STORE_NAME).get(keyName);
                req.onsuccess = () => resolve(req.result || null);
                req.onerror = () => reject(req.error);
            });
        }

        async function ensureUserKeyPair() {
            if (!window.crypto || !window.crypto.subtle) {
                showE2eeError("Web Crypto API tidak tersedia. Pastikan halaman diakses melalui HTTPS atau http://localhost.");
                return;
            }

            let privJwk = await loadKeyRecord(`priv_${MY_USER_ID}`);
            let pubJwkStr = await loadKeyRecord(`pub_${MY_USER_ID}`);

            if (!privJwk || !pubJwkStr) {
                const pair = await crypto.subtle.generateKey(
                    { name: "ECDH", namedCurve: "P-256" },
                    true,
                    ["deriveKey"]
                );
                privJwk = await crypto.subtle.exportKey("jwk", pair.privateKey);
                const pubJwk = await crypto.subtle.exportKey("jwk", pair.publicKey);
                pubJwkStr = JSON.stringify(pubJwk);

                await saveKeyRecord(`priv_${MY_USER_ID}`, privJwk);
                await saveKeyRecord(`pub_${MY_USER_ID}`, pubJwkStr);
                await uploadPublicKey(pubJwkStr);
            } else if (!SERVER_HAS_MY_PK) {
                await uploadPublicKey(pubJwkStr);
            }
        }

        async function uploadPublicKey(pubJwkStr) {
            const res = await fetch("e2ee_key.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    csrf_token: CSRF_TOKEN,
                    public_key: pubJwkStr
                })
            });
            if (!res.ok) {
                throw new Error("Gagal mendaftarkan kunci publik E2EE ke server.");
            }
        }

        async function deriveSharedAesKey(partnerPublicKeyJson) {
            const privJwk = await loadKeyRecord(`priv_${MY_USER_ID}`);
            if (!privJwk || !partnerPublicKeyJson) {
                throw new Error("Kunci E2EE tidak tersedia.");
            }

            const privateKey = await crypto.subtle.importKey(
                "jwk",
                privJwk,
                { name: "ECDH", namedCurve: "P-256" },
                false,
                ["deriveKey"]
            );

            const publicKey = await crypto.subtle.importKey(
                "jwk",
                JSON.parse(partnerPublicKeyJson),
                { name: "ECDH", namedCurve: "P-256" },
                false,
                []
            );

            return crypto.subtle.deriveKey(
                { name: "ECDH", public: publicKey },
                privateKey,
                { name: "AES-GCM", length: 256 },
                false,
                ["encrypt", "decrypt"]
            );
        }

        function bytesToBase64(buf) {
            const bytes = new Uint8Array(buf);
            let bin = "";
            for (let i = 0; i < bytes.byteLength; i++) {
                bin += String.fromCharCode(bytes[i]);
            }
            return btoa(bin);
        }

        function base64ToBytes(b64) {
            const bin = atob(b64);
            const bytes = new Uint8Array(bin.length);
            for (let i = 0; i < bin.length; i++) {
                bytes[i] = bin.charCodeAt(i);
            }
            return bytes;
        }

        async function encryptText(plainText) {
            const aesKey = await deriveSharedAesKey(PARTNER_PUBLIC_KEY);
            const iv = crypto.getRandomValues(new Uint8Array(12));
            const encoded = new TextEncoder().encode(plainText);

            const cipherBuf = await crypto.subtle.encrypt(
                { name: "AES-GCM", iv },
                aesKey,
                encoded
            );

            return {
                iv: bytesToBase64(iv),
                ciphertext: bytesToBase64(cipherBuf)
            };
        }

        async function decryptText(ivBase64, cipherBase64) {
            const aesKey = await deriveSharedAesKey(PARTNER_PUBLIC_KEY);
            const iv = base64ToBytes(ivBase64);
            const cipherBytes = base64ToBytes(cipherBase64);

            const plainBuf = await crypto.subtle.decrypt(
                { name: "AES-GCM", iv },
                aesKey,
                cipherBytes
            );

            return new TextDecoder().decode(plainBuf);
        }

        async function decryptAllMessages() {
            const nodes = document.querySelectorAll('.e2ee-msg[data-encrypted="1"]');
            for (const el of nodes) {
                const iv = el.dataset.iv || "";
                const cipher = el.dataset.cipher || "";
                try {
                    const plain = await decryptText(iv, cipher);
                    el.textContent = plain;
                } catch (err) {
                    el.textContent = "⚠️ Pesan tidak dapat didekripsi di perangkat ini.";
                }
            }
        }

        document.addEventListener("DOMContentLoaded", async () => {
            try {
                await ensureUserKeyPair();
                await decryptAllMessages();
            } catch (err) {
                showE2eeError(err.message || "Gagal menginisialisasi E2EE.");
            }

            const box = document.getElementById("chat-messages");
            if (box) {
                box.scrollTop = box.scrollHeight;
            }

            const form = document.getElementById("chat-e2ee-form");
            if (form) {
                form.addEventListener("submit", async (e) => {
                    e.preventDefault();
                    const plainInput = document.getElementById("plain-message-input");
                    const cipherInput = document.getElementById("hidden-cipher");
                    const ivInput = document.getElementById("hidden-iv");
                    const btnSend = document.getElementById("btn-send-e2ee");

                    const plainText = plainInput.value.trim();
                    if (!plainText) return;

                    btnSend.disabled = true;
                    try {
                        const encrypted = await encryptText(plainText);
                        cipherInput.value = encrypted.ciphertext;
                        ivInput.value = encrypted.iv;
                        plainInput.value = "";
                        form.submit();
                    } catch (err) {
                        btnSend.disabled = false;
                        showE2eeError("Gagal mengenkripsi pesan: " + (err.message || "Error"));
                    }
                });
            }
        });
    </script>

    <?php require_once __DIR__ . '/floating_chat.php'; ?>

</body>
</html>