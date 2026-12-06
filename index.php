<?php
require_once 'db.php';

$sql = "
    SELECT 
        p.idpasien,
        p.nama AS namapasien,
        p.jeniskelamin,
        CASE
            WHEN m.nim IS NOT NULL THEN 'Mahasiswa IPB'
            WHEN pg.nip IS NOT NULL THEN 'Pegawai IPB'
            WHEN mu.nik IS NOT NULL THEN 'Masyarakat Umum'
            ELSE 'Tidak Diketahui'
        END AS kategoripasien,
        COALESCE(m.nim, pg.nip, mu.nik) AS nomoridentitas
    FROM pasien p
    LEFT JOIN mahasiswa m ON p.idpasien = m.idpasien
    LEFT JOIN pegawai pg ON p.idpasien = pg.idpasien
    LEFT JOIN masyarakat_umum mu ON p.idpasien = mu.idpasien
    ORDER BY p.idpasien ASC
";

$result = pg_query($conn, $sql);
if (!$result) {
    die("Query gagal: " . pg_last_error($conn));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Klinik Pratama IPB - Daftar Pasien</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <?php if (isset($_GET['status']) && $_GET['status'] === 'sukses'): ?>
            <div class="alert alert-success">Data pasien baru berhasil disimpan.</div>
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'edit_sukses'): ?>
            <div class="alert alert-success">Data pasien berhasil diperbarui.</div>
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'edit_gagal'): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($_GET['msg'] ?? 'Gagal memperbarui data pasien.') ?></div>
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'hapus_sukses'): ?>
            <div class="alert alert-success">Data pasien dan relasi terkait berhasil dihapus.</div>
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'hapus_gagal'): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($_GET['msg'] ?? 'Gagal menghapus pasien.') ?></div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2>Daftar Pasien Klinik Pratama IPB</h2>
            <a href="tambah_pasien.php" class="btn btn-primary">+ Tambah Pasien</a>
        </div>

        <table class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nama Pasien</th>
                    <th>L/P</th>
                    <th>Kategori</th>
                    <th>NIM / NIP / NIK</th>
                    <th style="width: 155px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = pg_fetch_assoc($result)): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['idpasien']) ?></td>
                        <td><?= htmlspecialchars($row['namapasien']) ?></td>
                        <td><?= htmlspecialchars($row['jeniskelamin']) ?></td>
                        <td><?= htmlspecialchars($row['kategoripasien']) ?></td>
                        <td><?= htmlspecialchars($row['nomoridentitas'] ?? '-') ?></td>
                        <td>
                            <div class="d-flex gap-1">
                                <a href="edit_pasien.php?id=<?= urlencode((string)$row['idpasien']) ?>" class="btn btn-sm btn-warning">Edit</a>
                                <form method="POST" action="hapus_pasien.php" class="m-0" onsubmit="return confirm('Yakin ingin menghapus pasien <?= htmlspecialchars(addslashes($row['namapasien'])) ?> (ID <?= htmlspecialchars($row['idpasien']) ?>)?');">
                                    <input type="hidden" name="idpasien" value="<?= htmlspecialchars($row['idpasien']) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</body>
</html>