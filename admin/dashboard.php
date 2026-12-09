<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../include.php';

require_login('../login.php');

$userId      = (int) ($_SESSION['user_id'] ?? 0);
$userNama    = $_SESSION['nama_lengkap'] ?? 'Admin';
$userInisial = $_SESSION['inisial'] ?? 'AD';
$userRole    = $_SESSION['role'] ?? 'Pengguna';

if ($userRole !== 'Admin') {
    header('Location: ../beranda.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$alertType = '';
$alertMsg  = '';

// ==========================================
// PROSES POST AKSI ADMIN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $alertType = 'error';
        $alertMsg  = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $action = $_POST['action'] ?? '';

        // 1. VERIFIKASI KLAIM
        if ($action === 'verify_claim') {
            $idKlaim   = (int) ($_POST['id_klaim'] ?? 0);
            $keputusan = $_POST['keputusan'] ?? '';
            $alasan    = trim($_POST['alasan_penolakan'] ?? '');

            if ($idKlaim <= 0 || !in_array($keputusan, ['Disetujui', 'Ditolak'], true)) {
                $alertType = 'error';
                $alertMsg  = 'Data verifikasi klaim tidak valid.';
            } elseif ($keputusan === 'Ditolak' && $alasan === '') {
                $alertType = 'error';
                $alertMsg  = 'Alasan penolakan wajib diisi jika klaim ditolak.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmtGet = $pdo->prepare("
                        SELECT k.id_klaim, k.id_barang, k.id_user, b.nama_barang, b.status AS status_barang
                        FROM klaim k
                        INNER JOIN barang b ON k.id_barang = b.id_barang
                        WHERE k.id_klaim = :idk
                        LIMIT 1
                    ");
                    $stmtGet->execute([':idk' => $idKlaim]);
                    $klaimData = $stmtGet->fetch();

                    if (!$klaimData) {
                        $pdo->rollBack();
                        $alertType = 'error';
                        $alertMsg  = 'Data klaim tidak ditemukan.';
                    } else {
                        $stmtUpdKlaim = $pdo->prepare("
                            UPDATE klaim
                            SET status = :st,
                                id_admin_verifikator = :adm,
                                alasan_penolakan = :alasan,
                                tgl_verifikasi = NOW()
                            WHERE id_klaim = :idk
                        ");
                        $stmtUpdKlaim->execute([
                            ':st'     => $keputusan,
                            ':adm'    => $userId,
                            ':alasan' => $keputusan === 'Ditolak' ? $alasan : null,
                            ':idk'    => $idKlaim,
                        ]);

                        if ($keputusan === 'Disetujui') {
                            $stmtUpdBrg = $pdo->prepare("
                                UPDATE barang SET status = 'Dalam Klaim' WHERE id_barang = :idb
                            ");
                            $stmtUpdBrg->execute([':idb' => (int) $klaimData['id_barang']]);

                            $stmtRiw = $pdo->prepare("
                                INSERT INTO riwayat_status_barang (id_barang, diubah_oleh, status_lama, status_baru, catatan)
                                VALUES (:idb, :adm, :lama, 'Dalam Klaim', :cat)
                            ");
                            $stmtRiw->execute([
                                ':idb'  => (int) $klaimData['id_barang'],
                                ':adm'  => $userId,
                                ':lama' => $klaimData['status_barang'],
                                ':cat'  => 'Klaim #' . $idKlaim . ' disetujui oleh admin.',
                            ]);
                        }

                        $pesanNotif = $keputusan === 'Disetujui'
                            ? 'Klaim kamu untuk "' . $klaimData['nama_barang'] . '" telah DISETUJUI admin.'
                            : 'Klaim kamu untuk "' . $klaimData['nama_barang'] . '" DITOLAK. Alasan: ' . $alasan;

                        $stmtNotif = $pdo->prepare("
                            INSERT INTO notifikasi (id_user, pesan) VALUES (:uid, :pesan)
                        ");
                        $stmtNotif->execute([
                            ':uid'   => (int) $klaimData['id_user'],
                            ':pesan' => $pesanNotif,
                        ]);

                        $pdo->commit();
                        $alertType = 'success';
                        $alertMsg  = 'Klaim #' . $idKlaim . ' berhasil diperbarui menjadi ' . $keputusan . '.';
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $alertType = 'error';
                    $alertMsg  = 'Gagal memproses verifikasi klaim.';
                }
            }
        }

        // 2. PENCATATAN SERAH TERIMA BARANG
        elseif ($action === 'record_handover') {
            $idKlaim      = (int) ($_POST['id_klaim'] ?? 0);
            $namaPenerima = trim($_POST['nama_penerima'] ?? '');

            if ($idKlaim <= 0 || $namaPenerima === '') {
                $alertType = 'error';
                $alertMsg  = 'Pilih klaim dan isi nama lengkap penerima barang.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmtK = $pdo->prepare("
                        SELECT k.id_klaim, k.id_barang, k.id_user, b.nama_barang, b.status AS status_barang
                        FROM klaim k
                        INNER JOIN barang b ON k.id_barang = b.id_barang
                        WHERE k.id_klaim = :idk
                        LIMIT 1
                    ");
                    $stmtK->execute([':idk' => $idKlaim]);
                    $kRow = $stmtK->fetch();

                    if (!$kRow) {
                        $pdo->rollBack();
                        $alertType = 'error';
                        $alertMsg  = 'Data klaim tidak ditemukan.';
                    } else {
                        $stmtSt = $pdo->prepare("
                            INSERT INTO serah_terima (id_klaim, id_admin, nama_penerima)
                            VALUES (:idk, :adm, :penerima)
                        ");
                        $stmtSt->execute([
                            ':idk'      => $idKlaim,
                            ':adm'      => $userId,
                            ':penerima' => $namaPenerima,
                        ]);

                        $stmtUpdK = $pdo->prepare("
                            UPDATE klaim
                            SET status = 'Disetujui',
                                id_admin_verifikator = :adm,
                                tgl_verifikasi = COALESCE(tgl_verifikasi, NOW())
                            WHERE id_klaim = :idk
                        ");
                        $stmtUpdK->execute([':adm' => $userId, ':idk' => $idKlaim]);

                        $stmtUpdB = $pdo->prepare("
                            UPDATE barang SET status = 'Dikembalikan' WHERE id_barang = :idb
                        ");
                        $stmtUpdB->execute([':idb' => (int) $kRow['id_barang']]);

                        $stmtRiw = $pdo->prepare("
                            INSERT INTO riwayat_status_barang (id_barang, diubah_oleh, status_lama, status_baru, catatan)
                            VALUES (:idb, :adm, :lama, 'Dikembalikan', :cat)
                        ");
                        $stmtRiw->execute([
                            ':idb'  => (int) $kRow['id_barang'],
                            ':adm'  => $userId,
                            ':lama' => $kRow['status_barang'],
                            ':cat'  => 'Serah terima dicatat oleh admin untuk penerima: ' . $namaPenerima . '.',
                        ]);

                        $stmtNotif = $pdo->prepare("
                            INSERT INTO notifikasi (id_user, pesan) VALUES (:uid, :pesan)
                        ");
                        $stmtNotif->execute([
                            ':uid'   => (int) $kRow['id_user'],
                            ':pesan' => 'Serah terima barang "' . $kRow['nama_barang'] . '" telah dicatat atas nama ' . $namaPenerima . '.',
                        ]);

                        $pdo->commit();
                        $alertType = 'success';
                        $alertMsg  = 'Serah terima barang "' . $kRow['nama_barang'] . '" berhasil dicatat.';
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $alertType = 'error';
                    $alertMsg  = 'Gagal mencatat serah terima (pastikan klaim belum pernah diserahterimakan).';
                }
            }
        }

        // 3. UPDATE STATUS KECOCOKAN (SMART MATCHING)
        elseif ($action === 'update_match') {
            $idKecocokan = (int) ($_POST['id_kecocokan'] ?? 0);
            $statusCocok = $_POST['status_kecocokan'] ?? '';

            if ($idKecocokan <= 0 || !in_array($statusCocok, ['Dilihat', 'Diabaikan'], true)) {
                $alertType = 'error';
                $alertMsg  = 'Data kecocokan tidak valid.';
            } else {
                try {
                    $stmtMatchUpd = $pdo->prepare("
                        UPDATE kecocokan SET status = :st WHERE id_kecocokan = :id
                    ");
                    $stmtMatchUpd->execute([
                        ':st' => $statusCocok,
                        ':id' => $idKecocokan,
                    ]);
                    $alertType = 'success';
                    $alertMsg  = 'Status kecocokan #' . $idKecocokan . ' diperbarui menjadi ' . $statusCocok . '.';
                } catch (PDOException $e) {
                    $alertType = 'error';
                    $alertMsg  = 'Gagal memperbarui status kecocokan.';
                }
            }
        }

        // 4. TAMBAH KATEGORI BARU
        elseif ($action === 'add_category') {
            $namaKategori = trim($_POST['nama_kategori'] ?? '');
            if ($namaKategori === '') {
                $alertType = 'error';
                $alertMsg  = 'Nama kategori tidak boleh kosong.';
            } else {
                try {
                    $stmtCat = $pdo->prepare("INSERT INTO kategori (nama_kategori) VALUES (:nama)");
                    $stmtCat->execute([':nama' => $namaKategori]);
                    $alertType = 'success';
                    $alertMsg  = 'Kategori "' . $namaKategori . '" berhasil ditambahkan.';
                } catch (PDOException $e) {
                    $alertType = 'error';
                    $alertMsg  = 'Gagal menambah kategori (mungkin nama kategori sudah ada).';
                }
            }
        }

        // 5. HAPUS KATEGORI
        elseif ($action === 'delete_category') {
            $idKategori = (int) ($_POST['id_kategori'] ?? 0);
            if ($idKategori <= 0) {
                $alertType = 'error';
                $alertMsg  = 'Kategori tidak valid.';
            } else {
                try {
                    $stmtDelCat = $pdo->prepare("DELETE FROM kategori WHERE id_kategori = :id");
                    $stmtDelCat->execute([':id' => $idKategori]);
                    $alertType = 'success';
                    $alertMsg  = 'Kategori berhasil dihapus.';
                } catch (PDOException $e) {
                    $alertType = 'error';
                    $alertMsg  = 'Kategori tidak dapat dihapus karena masih digunakan oleh laporan barang.';
                }
            }
        }
    }
}

// ==========================================
// AMBIL DATA UNTUK DASHBOARD
// ==========================================
$stats = [
    'total_barang'        => 0,
    'klaim_menunggu'      => 0,
    'barang_dikembalikan' => 0,
    'kecocokan_baru'      => 0,
];

try {
    $stats['total_barang']        = (int) $pdo->query("SELECT COUNT(*) FROM barang")->fetchColumn();
    $stats['klaim_menunggu']      = (int) $pdo->query("SELECT COUNT(*) FROM klaim WHERE status = 'Menunggu Verifikasi'")->fetchColumn();
    $stats['barang_dikembalikan'] = (int) $pdo->query("SELECT COUNT(*) FROM barang WHERE status = 'Dikembalikan'")->fetchColumn();
    $stats['kecocokan_baru']      = (int) $pdo->query("SELECT COUNT(*) FROM kecocokan WHERE status = 'Baru'")->fetchColumn();
} catch (PDOException $e) {
}

// Daftar klaim + info apakah sudah serah terima
$claims = [];
try {
    $stmtClaims = $pdo->query("
        SELECT k.id_klaim, k.id_barang, k.deskripsi_ciri, k.bukti, k.status, k.alasan_penolakan, k.tgl_klaim,
               b.nama_barang, u.nama_lengkap AS nama_pengaju, u.nim_nip,
               st.id_serah_terima, st.nama_penerima, st.tgl_serah
        FROM klaim k
        INNER JOIN barang b ON k.id_barang = b.id_barang
        INNER JOIN users u ON k.id_user = u.id_user
        LEFT JOIN serah_terima st ON st.id_klaim = k.id_klaim
        ORDER BY FIELD(k.status, 'Menunggu Verifikasi', 'Disetujui', 'Ditolak'), k.tgl_klaim DESC
        LIMIT 30
    ");
    $claims = $stmtClaims->fetchAll();
} catch (PDOException $e) {
    $claims = [];
}

// Daftar kecocokan otomatis (Smart Matching)
$matches = [];
try {
    $stmtMatches = $pdo->query("
        SELECT kc.id_kecocokan, kc.skor, kc.status, kc.created_at,
               bh.id_barang AS id_hilang, bh.nama_barang AS nama_hilang, bh.lokasi AS lokasi_hilang,
               bt.id_barang AS id_temuan, bt.nama_barang AS nama_temuan, bt.lokasi AS lokasi_temuan
        FROM kecocokan kc
        INNER JOIN barang bh ON kc.id_barang_hilang = bh.id_barang
        INNER JOIN barang bt ON kc.id_barang_temuan = bt.id_barang
        ORDER BY FIELD(kc.status, 'Baru', 'Dilihat', 'Diabaikan'), kc.skor DESC
        LIMIT 20
    ");
    $matches = $stmtMatches->fetchAll();
} catch (PDOException $e) {
    $matches = [];
}

// Daftar kategori + jumlah barang
$categories = [];
try {
    $stmtCats = $pdo->query("
        SELECT k.id_kategori, k.nama_kategori, COUNT(b.id_barang) AS total_item
        FROM kategori k
        LEFT JOIN barang b ON b.id_kategori = k.id_kategori
        GROUP BY k.id_kategori, k.nama_kategori
        ORDER BY k.id_kategori ASC
    ");
    $categories = $stmtCats->fetchAll();
} catch (PDOException $e) {
    $categories = [];
}

// Filter & daftar laporan barang
$filterStatus = trim($_GET['status'] ?? '');
$allowedFilter = ['Hilang', 'Ditemukan', 'Dalam Klaim', 'Dikembalikan', 'Ditutup'];
$recentItems = [];
try {
    if ($filterStatus !== '' && in_array($filterStatus, $allowedFilter, true)) {
        $stmtItems = $pdo->prepare("
            SELECT b.id_barang, b.jenis_laporan, b.nama_barang, b.lokasi, b.tanggal_kejadian, b.status,
                   k.nama_kategori, u.nama_lengkap AS nama_pelapor
            FROM barang b
            LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
            LEFT JOIN users u ON b.id_user = u.id_user
            WHERE b.status = :st
            ORDER BY b.created_at DESC
            LIMIT 30
        ");
        $stmtItems->execute([':st' => $filterStatus]);
    } else {
        $stmtItems = $pdo->query("
            SELECT b.id_barang, b.jenis_laporan, b.nama_barang, b.lokasi, b.tanggal_kejadian, b.status,
                   k.nama_kategori, u.nama_lengkap AS nama_pelapor
            FROM barang b
            LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
            LEFT JOIN users u ON b.id_user = u.id_user
            ORDER BY b.created_at DESC
            LIMIT 30
        ");
    }
    $recentItems = $stmtItems->fetchAll();
} catch (PDOException $e) {
    $recentItems = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Smart Lost & Found Polmed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; color: #1e293b; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen">

    <!-- NAVBAR ADMIN -->
    <header class="bg-white border-b border-slate-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-20 flex items-center justify-between gap-2">
            <a href="../index.php" class="flex items-center gap-3 min-w-0">
                <img src="../logo.jpg" onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');" alt="Logo" class="w-10 h-10 rounded-full object-cover border border-slate-200 flex-shrink-0">
                <div class="hidden w-10 h-10 rounded-full bg-blue-600 text-white font-bold text-sm flex items-center justify-center flex-shrink-0">SLF</div>
                <div class="truncate">
                    <h1 class="font-bold text-slate-900 leading-tight text-sm sm:text-base truncate">Panel Admin Smart Lost & Found</h1>
                    <p class="text-[10px] sm:text-xs text-slate-500 truncate">Politeknik Negeri Medan</p>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600">
                <a href="../beranda.php" class="hover:text-blue-600 transition">Beranda</a>
                <a href="../laporan_saya.php" class="hover:text-blue-600 transition">Laporan Saya</a>
                <a href="../chat.php" class="hover:text-blue-600 transition">Pesan</a>
                <a href="dashboard.php" class="text-blue-600 font-bold border-b-2 border-blue-600 py-1">Admin</a>
            </nav>

            <div class="flex items-center gap-3">
                <span title="<?= e($userNama) ?>" class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center"><?= e($userInisial) ?></span>
                <a href="../logout.php" class="text-xs font-semibold text-rose-600 hover:underline">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Dashboard Admin</h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">Verifikasi klaim kepemilikan, catat serah terima, pantau kecocokan, dan kelola kategori.</p>
            </div>
            <a href="../beranda.php" class="inline-block bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 font-semibold px-4 py-2.5 rounded-xl text-xs transition">
                ← Ke Beranda Publik
            </a>
        </div>

        <?php if ($alertMsg !== ''): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium <?= $alertType === 'success'
                ? 'bg-emerald-50 border border-emerald-200 text-emerald-800'
                : 'bg-rose-50 border border-rose-200 text-rose-700' ?>">
                <?= e($alertMsg) ?>
            </div>
        <?php endif; ?>

        <!-- 1. KARTU STATISTIK -->
        <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80">
                <p class="text-xs text-slate-400 font-semibold">Total Laporan Barang</p>
                <p class="text-2xl font-extrabold text-slate-900 mt-1"><?= (int) $stats['total_barang'] ?></p>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80">
                <p class="text-xs text-slate-400 font-semibold">Klaim Menunggu Verifikasi</p>
                <p class="text-2xl font-extrabold text-amber-600 mt-1"><?= (int) $stats['klaim_menunggu'] ?></p>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80">
                <p class="text-xs text-slate-400 font-semibold">Barang Dikembalikan</p>
                <p class="text-2xl font-extrabold text-emerald-600 mt-1"><?= (int) $stats['barang_dikembalikan'] ?></p>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80">
                <p class="text-xs text-slate-400 font-semibold">Kecocokan Baru</p>
                <p class="text-2xl font-extrabold text-blue-600 mt-1"><?= (int) $stats['kecocokan_baru'] ?></p>
            </div>
        </section>

        <!-- 2. VERIFIKASI KLAIM KEPEMILIKAN -->
        <section class="bg-white p-6 rounded-2xl border border-slate-200/80 space-y-4">
            <h3 class="font-bold text-slate-900 text-base">🛡️ Verifikasi Klaim Kepemilikan</h3>

            <?php if (empty($claims)): ?>
                <p class="text-xs text-slate-500">Belum ada pengajuan klaim.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-400 uppercase">
                                <th class="py-2.5 pr-4">Barang</th>
                                <th class="py-2.5 pr-4">Pengaju</th>
                                <th class="py-2.5 pr-4">Ciri Khusus</th>
                                <th class="py-2.5 pr-4">Bukti</th>
                                <th class="py-2.5 pr-4">Status</th>
                                <th class="py-2.5">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($claims as $cl): ?>
                                <tr>
                                    <td class="py-3 pr-4 font-semibold text-slate-900">
                                        <a href="../detail.php?id=<?= (int) $cl['id_barang'] ?>" class="hover:text-blue-600 underline">
                                            <?= e($cl['nama_barang']) ?>
                                        </a>
                                    </td>
                                    <td class="py-3 pr-4 text-slate-600"><?= e($cl['nama_pengaju']) ?> (<?= e($cl['nim_nip']) ?>)</td>
                                    <td class="py-3 pr-4 text-slate-600 max-w-xs"><?= e($cl['deskripsi_ciri']) ?></td>
                                    <td class="py-3 pr-4">
                                        <?php if (!empty($cl['bukti'])): ?>
                                            <a href="../uploads/klaim/<?= e($cl['bukti']) ?>" target="_blank" class="text-blue-600 hover:underline font-semibold">Lihat Bukti</a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <span class="font-bold <?= $cl['status'] === 'Disetujui' ? 'text-emerald-600' : ($cl['status'] === 'Ditolak' ? 'text-rose-600' : 'text-amber-600') ?>">
                                            <?= e($cl['status']) ?>
                                        </span>
                                        <?php if (!empty($cl['nama_penerima'])): ?>
                                            <p class="text-[11px] text-slate-400">Diterima: <?= e($cl['nama_penerima']) ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3">
                                        <?php if ($cl['status'] === 'Menunggu Verifikasi'): ?>
                                            <form method="POST" action="dashboard.php" class="flex flex-wrap items-center gap-1.5">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="verify_claim">
                                                <input type="hidden" name="id_klaim" value="<?= (int) $cl['id_klaim'] ?>">
                                                <input type="text" name="alasan_penolakan" placeholder="Alasan jika tolak..." class="border border-slate-200 rounded-lg px-2 py-1 text-[11px] w-36">
                                                <button type="submit" name="keputusan" value="Disetujui" class="bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1 rounded-lg font-semibold">Setujui</button>
                                                <button type="submit" name="keputusan" value="Ditolak" class="bg-rose-600 hover:bg-rose-700 text-white px-2.5 py-1 rounded-lg font-semibold">Tolak</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-slate-400">Selesai</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- 3. PENCATATAN SERAH TERIMA -->
        <section class="bg-white p-6 rounded-2xl border border-slate-200/80 space-y-4">
            <h3 class="font-bold text-slate-900 text-base">🤝 Catat Serah Terima Barang</h3>
            <form method="POST" action="dashboard.php" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="record_handover">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Klaim (Belum Serah Terima)</label>
                    <select name="id_klaim" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <option value="">-- Pilih Klaim --</option>
                        <?php foreach ($claims as $cl): ?>
                            <?php if (empty($cl['id_serah_terima']) && $cl['status'] !== 'Ditolak'): ?>
                                <option value="<?= (int) $cl['id_klaim'] ?>">
                                    #<?= (int) $cl['id_klaim'] ?> - <?= e($cl['nama_barang']) ?> (<?= e($cl['nama_pengaju']) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Penerima Barang</label>
                    <input type="text" name="nama_penerima" required placeholder="Nama lengkap penerima..." class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                </div>
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2 rounded-xl text-xs transition">
                    Simpan Serah Terima
                </button>
            </form>
        </section>

        <!-- 4. SMART MATCHING & MANAJEMEN KATEGORI -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Smart Matching -->
            <section class="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200/80 space-y-4">
                <h3 class="font-bold text-slate-900 text-base">✨ Pantauan Smart Matching</h3>
                <?php if (empty($matches)): ?>
                    <p class="text-xs text-slate-500">Belum ada data kecocokan otomatis.</p>
                <?php else: ?>
                    <div class="divide-y divide-slate-100 text-xs">
                        <?php foreach ($matches as $m): ?>
                            <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="space-y-0.5">
                                    <div class="flex items-center gap-2">
                                        <span class="bg-blue-100 text-blue-700 font-bold px-2 py-0.5 rounded-full text-[10px]">
                                            Skor <?= (int) round((float) $m['skor']) ?>%
                                        </span>
                                        <span class="text-slate-400 font-semibold"><?= e($m['status']) ?></span>
                                    </div>
                                    <p class="font-semibold text-slate-900">
                                        Hilang: <a href="../detail.php?id=<?= (int) $m['id_hilang'] ?>" class="underline hover:text-blue-600"><?= e($m['nama_hilang']) ?></a>
                                        ↔ Temuan: <a href="../detail.php?id=<?= (int) $m['id_temuan'] ?>" class="underline hover:text-blue-600"><?= e($m['nama_temuan']) ?></a>
                                    </p>
                                </div>
                                <?php if ($m['status'] === 'Baru'): ?>
                                    <form method="POST" action="dashboard.php" class="flex items-center gap-1.5 flex-shrink-0">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="update_match">
                                        <input type="hidden" name="id_kecocokan" value="<?= (int) $m['id_kecocokan'] ?>">
                                        <button type="submit" name="status_kecocokan" value="Dilihat" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-lg font-semibold">Tandai Dilihat</button>
                                        <button type="submit" name="status_kecocokan" value="Diabaikan" class="bg-rose-50 hover:bg-rose-100 text-rose-600 px-2.5 py-1 rounded-lg font-semibold">Abaikan</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Manajemen Kategori -->
            <section class="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200/80 space-y-4">
                <h3 class="font-bold text-slate-900 text-base">🏷️ Kategori Barang</h3>

                <form method="POST" action="dashboard.php" class="flex items-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="add_category">
                    <input type="text" name="nama_kategori" required placeholder="Nama kategori baru..." class="flex-grow border border-slate-200 rounded-xl px-3 py-2 text-xs">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-3.5 py-2 rounded-xl text-xs">Tambah</button>
                </form>

                <div class="divide-y divide-slate-100 text-xs">
                    <?php foreach ($categories as $cat): ?>
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold text-slate-800"><?= e($cat['nama_kategori']) ?></span>
                                <span class="text-slate-400 ml-1">(<?= (int) $cat['total_item'] ?> laporan)</span>
                            </div>
                            <?php if ((int) $cat['total_item'] === 0): ?>
                                <form method="POST" action="dashboard.php" onsubmit="return confirm('Hapus kategori ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="delete_category">
                                    <input type="hidden" name="id_kategori" value="<?= (int) $cat['id_kategori'] ?>">
                                    <button type="submit" class="text-rose-600 hover:underline font-semibold">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <!-- 5. DAFTAR LAPORAN BARANG -->
        <section class="bg-white p-6 rounded-2xl border border-slate-200/80 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="font-bold text-slate-900 text-base">📦 Laporan Barang Terbaru</h3>
                <form method="GET" action="dashboard.php" class="flex items-center gap-2 text-xs">
                    <select name="status" onchange="this.form.submit()" class="border border-slate-200 rounded-xl px-3 py-1.5">
                        <option value="">Semua Status</option>
                        <?php foreach ($allowedFilter as $stOpt): ?>
                            <option value="<?= e($stOpt) ?>" <?= $filterStatus === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if (empty($recentItems)): ?>
                <p class="text-xs text-slate-500">Belum ada data laporan barang.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-400 uppercase">
                                <th class="py-2.5 pr-4">Barang</th>
                                <th class="py-2.5 pr-4">Jenis</th>
                                <th class="py-2.5 pr-4">Pelapor</th>
                                <th class="py-2.5 pr-4">Lokasi</th>
                                <th class="py-2.5 pr-4">Status</th>
                                <th class="py-2.5">Detail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($recentItems as $it): ?>
                                <tr>
                                    <td class="py-3 pr-4 font-semibold text-slate-900"><?= e($it['nama_barang']) ?></td>
                                    <td class="py-3 pr-4 text-slate-600"><?= e($it['jenis_laporan']) ?></td>
                                    <td class="py-3 pr-4 text-slate-600"><?= e($it['nama_pelapor'] ?? '-') ?></td>
                                    <td class="py-3 pr-4 text-slate-600"><?= e($it['lokasi']) ?></td>
                                    <td class="py-3 pr-4 font-bold"><?= e($it['status']) ?></td>
                                    <td class="py-3">
                                        <a href="../detail.php?id=<?= (int) $it['id_barang'] ?>" class="text-blue-600 hover:underline font-semibold">Buka</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>