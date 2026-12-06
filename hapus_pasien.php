<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

$idpasien = trim($_POST['idpasien'] ?? '');

if ($idpasien === '' || !ctype_digit($idpasien)) {
    header("Location: index.php?status=hapus_gagal&msg=" . urlencode("ID pasien tidak valid."));
    exit;
}

$idInt = (int)$idpasien;

// Pastikan pasien ada
$cekPasien = @pg_query_params($conn, "SELECT idpasien, nama FROM pasien WHERE idpasien = $1", [$idInt]);
if (!$cekPasien || pg_num_rows($cekPasien) === 0) {
    header("Location: index.php?status=hapus_gagal&msg=" . urlencode("Data pasien tidak ditemukan."));
    exit;
}

pg_query($conn, "BEGIN");

$queries = [
    // Hapus pembayaran -> tagihan terkait pendaftaran pasien
    [
        "DELETE FROM pembayaran WHERE idtagihan IN (
            SELECT t.idtagihan FROM tagihan t
            JOIN pendaftaran d ON t.idpendaftaran = d.idpendaftaran
            WHERE d.idpasien = $1
        )",
        [$idInt]
    ],
    [
        "DELETE FROM tagihan WHERE idpendaftaran IN (
            SELECT idpendaftaran FROM pendaftaran WHERE idpasien = $1
        )",
        [$idInt]
    ],
    // Hapus detail_resep, resep, hasil_lab -> rekam_medis terkait pendaftaran pasien
    [
        "DELETE FROM detail_resep WHERE idresep IN (
            SELECT r.idresep FROM resep r
            JOIN rekam_medis rm ON r.idrekammedis = rm.idrekammedis
            JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
            WHERE d.idpasien = $1
        )",
        [$idInt]
    ],
    [
        "DELETE FROM resep WHERE idrekammedis IN (
            SELECT rm.idrekammedis FROM rekam_medis rm
            JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
            WHERE d.idpasien = $1
        )",
        [$idInt]
    ],
    [
        "DELETE FROM hasil_lab WHERE idrekammedis IN (
            SELECT rm.idrekammedis FROM rekam_medis rm
            JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
            WHERE d.idpasien = $1
        )",
        [$idInt]
    ],
    [
        "DELETE FROM rekam_medis WHERE idpendaftaran IN (
            SELECT idpendaftaran FROM pendaftaran WHERE idpasien = $1
        )",
        [$idInt]
    ],
    // Hapus pendaftaran & subtipe kategori pasien
    ["DELETE FROM pendaftaran WHERE idpasien = $1", [$idInt]],
    ["DELETE FROM mahasiswa WHERE idpasien = $1", [$idInt]],
    ["DELETE FROM pegawai WHERE idpasien = $1", [$idInt]],
    ["DELETE FROM masyarakat_umum WHERE idpasien = $1", [$idInt]],
    // Terakhir hapus baris utama pasien
    ["DELETE FROM pasien WHERE idpasien = $1", [$idInt]],
];

foreach ($queries as [$sql, $params]) {
    $res = @pg_query_params($conn, $sql, $params);
    if (!$res) {
        $err = pg_last_error($conn);
        pg_query($conn, "ROLLBACK");
        header("Location: index.php?status=hapus_gagal&msg=" . urlencode("Gagal menghapus data: " . $err));
        exit;
    }
}

// Sinkronkan sequence idpasien ke MAX(idpasien) saat ini
@pg_query($conn, "
    SELECT setval(
        pg_get_serial_sequence('klinik_ipb.pasien', 'idpasien'),
        COALESCE((SELECT MAX(idpasien) FROM klinik_ipb.pasien), 1),
        true
    )
");

pg_query($conn, "COMMIT");
header("Location: index.php?status=hapus_sukses");
exit;