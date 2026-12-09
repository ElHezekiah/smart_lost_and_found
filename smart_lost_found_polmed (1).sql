-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 09 Des 2026 pada 03.29
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `smart_lost_found_polmed`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `barang`
--

CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `jenis_laporan` enum('Hilang','Temuan') NOT NULL,
  `nama_barang` varchar(120) NOT NULL,
  `id_kategori` int(11) NOT NULL,
  `ciri_ciri` text NOT NULL,
  `lokasi` varchar(120) NOT NULL,
  `tanggal_kejadian` date NOT NULL,
  `waktu_kejadian` time DEFAULT NULL,
  `lokasi_penyimpanan` varchar(120) DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `ikon` varchar(16) DEFAULT '?',
  `status` enum('Hilang','Ditemukan','Dalam Klaim','Dikembalikan','Ditutup') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `kategori`
--

CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL,
  `nama_kategori` varchar(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`) VALUES
(5, 'Aksesori'),
(2, 'Dokumen'),
(4, 'Dompet'),
(1, 'Elektronik'),
(3, 'Kunci'),
(7, 'Lainnya'),
(6, 'Perlengkapan');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kecocokan`
--

CREATE TABLE `kecocokan` (
  `id_kecocokan` int(11) NOT NULL,
  `id_barang_hilang` int(11) NOT NULL,
  `id_barang_temuan` int(11) NOT NULL,
  `skor` decimal(5,2) NOT NULL,
  `status` enum('Baru','Dilihat','Diabaikan') NOT NULL DEFAULT 'Baru',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `klaim`
--

CREATE TABLE `klaim` (
  `id_klaim` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_admin_verifikator` int(11) DEFAULT NULL,
  `jenis_klaim` enum('Klaim','Pengembalian','Penemuan') NOT NULL DEFAULT 'Klaim',
  `deskripsi_ciri` text NOT NULL,
  `bukti` varchar(255) NOT NULL,
  `status` enum('Menunggu Verifikasi','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu Verifikasi',
  `alasan_penolakan` text DEFAULT NULL,
  `tgl_klaim` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_verifikasi` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `notifikasi`
--

CREATE TABLE `notifikasi` (
  `id_notifikasi` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `pesan` text NOT NULL,
  `dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `tgl` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pesan`
--

CREATE TABLE `pesan` (
  `id_pesan` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_pengirim` int(11) NOT NULL,
  `id_penerima` int(11) NOT NULL,
  `isi_pesan` text NOT NULL,
  `iv` varchar(64) DEFAULT NULL,
  `is_encrypted` tinyint(1) NOT NULL DEFAULT 0,
  `dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `dikirim_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `riwayat_status_barang`
--

CREATE TABLE `riwayat_status_barang` (
  `id_riwayat` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `diubah_oleh` int(11) NOT NULL,
  `status_lama` varchar(30) DEFAULT NULL,
  `status_baru` enum('Hilang','Ditemukan','Dalam Klaim','Dikembalikan','Ditutup') NOT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `diubah_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `serah_terima`
--

CREATE TABLE `serah_terima` (
  `id_serah_terima` int(11) NOT NULL,
  `id_klaim` int(11) NOT NULL,
  `id_admin` int(11) NOT NULL,
  `nama_penerima` varchar(100) NOT NULL,
  `tgl_serah` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `nim_nip` varchar(30) NOT NULL,
  `no_hp` varchar(20) NOT NULL,
  `role` enum('Admin','Pengguna') NOT NULL DEFAULT 'Pengguna',
  `public_key` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id_user`, `username`, `password`, `nama_lengkap`, `nim_nip`, `no_hp`, `role`, `public_key`, `created_at`) VALUES
(4, '2505112083', '$2y$10$ahvvy/zAGavdz8a67Mi9gOC2J1kVu.P7ntEj1jiujTPeBhJjim3Sa', 'Mikael Jordan Simanjuntak', '2505112083', '082294191447', 'Admin', '{\"crv\":\"P-256\",\"ext\":true,\"key_ops\":[],\"kty\":\"EC\",\"x\":\"ajd1DUUUU5d5srXlIIRww0yNUmtnqII1snBcrWwrYa8\",\"y\":\"hmJbHzzb163GkFMVN7ajBGDMRxYRu-RKXaXqz5P5gXE\"}', '2026-11-25 01:16:50'),
(5, '2505112077', '$2y$10$NzCR44MkGxq11iHCV1TYEuUMC5G0F0Rm1t4K/Lju0wJAs78DacvtG', 'Nur Anisyah', '2505112077', '082274991767', 'Admin', '{\"crv\":\"P-256\",\"ext\":true,\"key_ops\":[],\"kty\":\"EC\",\"x\":\"Nz-dvWko_OK2LJHI8VzvbTmDTgJEOORvYoY34ANymVs\",\"y\":\"Iosl7_mJSoc8hjobqEqYEU-FNXT1dhlLkkKpnrf03qg\"}', '2026-11-25 01:16:50'),
(6, '2505112058', '$2y$10$dAaYaS4HDWtcmsNNvH8jz.CpheyKqpU0Zsvk.5IfmfXx4Gg1mdTa6', 'Daniel Santana Pangaribuan', '2505112058', '08388334740', 'Admin', NULL, '2026-11-25 01:16:50'),
(7, 'abdul23', '$2y$10$HCzkxzDVlWR3vljD6BgV4eAGzZmZVt1tA3/eHEMvORPJUFmP3ygGe', 'Abdullah', '2505112088', '082234567890', 'Pengguna', '{\"crv\":\"P-256\",\"ext\":true,\"key_ops\":[],\"kty\":\"EC\",\"x\":\"A67bN9UWk4lkelGyVczAlPCEqDnWDmOVU7c41OvtIdE\",\"y\":\"tDFsBolE0VcGKWA-WoCEaMM2B-6P9d-OdlLFicKmE1w\"}', '2026-11-25 01:26:31'),
(8, 'jesika', '$2y$10$1BpkV3UsKcxjgxE12mArX.que6oFFShm0zRKUx0RYrzllHNYuBSnW', 'jesika', '25656', 'eurfjdjcncm', 'Pengguna', NULL, '2026-12-02 01:04:53');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`),
  ADD KEY `fk_barang_user` (`id_user`),
  ADD KEY `fk_barang_kategori` (`id_kategori`);

--
-- Indeks untuk tabel `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `nama_kategori` (`nama_kategori`);

--
-- Indeks untuk tabel `kecocokan`
--
ALTER TABLE `kecocokan`
  ADD PRIMARY KEY (`id_kecocokan`),
  ADD UNIQUE KEY `uq_pasangan_cocok` (`id_barang_hilang`,`id_barang_temuan`),
  ADD KEY `fk_cocok_temuan` (`id_barang_temuan`);

--
-- Indeks untuk tabel `klaim`
--
ALTER TABLE `klaim`
  ADD PRIMARY KEY (`id_klaim`),
  ADD KEY `fk_klaim_barang` (`id_barang`),
  ADD KEY `fk_klaim_user` (`id_user`),
  ADD KEY `fk_klaim_admin` (`id_admin_verifikator`);

--
-- Indeks untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id_notifikasi`),
  ADD KEY `fk_notif_user` (`id_user`);

--
-- Indeks untuk tabel `pesan`
--
ALTER TABLE `pesan`
  ADD PRIMARY KEY (`id_pesan`),
  ADD KEY `fk_pesan_barang` (`id_barang`),
  ADD KEY `fk_pesan_pengirim` (`id_pengirim`),
  ADD KEY `fk_pesan_penerima` (`id_penerima`);

--
-- Indeks untuk tabel `riwayat_status_barang`
--
ALTER TABLE `riwayat_status_barang`
  ADD PRIMARY KEY (`id_riwayat`),
  ADD KEY `fk_riwayat_barang` (`id_barang`),
  ADD KEY `fk_riwayat_user` (`diubah_oleh`);

--
-- Indeks untuk tabel `serah_terima`
--
ALTER TABLE `serah_terima`
  ADD PRIMARY KEY (`id_serah_terima`),
  ADD UNIQUE KEY `id_klaim` (`id_klaim`),
  ADD KEY `fk_st_admin` (`id_admin`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `nim_nip` (`nim_nip`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `barang`
--
ALTER TABLE `barang`
  MODIFY `id_barang` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT untuk tabel `kecocokan`
--
ALTER TABLE `kecocokan`
  MODIFY `id_kecocokan` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `klaim`
--
ALTER TABLE `klaim`
  MODIFY `id_klaim` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  MODIFY `id_notifikasi` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pesan`
--
ALTER TABLE `pesan`
  MODIFY `id_pesan` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `riwayat_status_barang`
--
ALTER TABLE `riwayat_status_barang`
  MODIFY `id_riwayat` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `serah_terima`
--
ALTER TABLE `serah_terima`
  MODIFY `id_serah_terima` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `barang`
--
ALTER TABLE `barang`
  ADD CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_barang_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `kecocokan`
--
ALTER TABLE `kecocokan`
  ADD CONSTRAINT `fk_cocok_hilang` FOREIGN KEY (`id_barang_hilang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cocok_temuan` FOREIGN KEY (`id_barang_temuan`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `klaim`
--
ALTER TABLE `klaim`
  ADD CONSTRAINT `fk_klaim_admin` FOREIGN KEY (`id_admin_verifikator`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_klaim_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_klaim_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD CONSTRAINT `fk_notif_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pesan`
--
ALTER TABLE `pesan`
  ADD CONSTRAINT `fk_pesan_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pesan_penerima` FOREIGN KEY (`id_penerima`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pesan_pengirim` FOREIGN KEY (`id_pengirim`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `riwayat_status_barang`
--
ALTER TABLE `riwayat_status_barang`
  ADD CONSTRAINT `fk_riwayat_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_riwayat_user` FOREIGN KEY (`diubah_oleh`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `serah_terima`
--
ALTER TABLE `serah_terima`
  ADD CONSTRAINT `fk_st_admin` FOREIGN KEY (`id_admin`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_st_klaim` FOREIGN KEY (`id_klaim`) REFERENCES `klaim` (`id_klaim`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
