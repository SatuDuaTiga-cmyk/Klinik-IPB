<?php
require_once 'db.php';

$pesan = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idpasien       = $_POST['idpasien'] ?? '';
    $tanggal        = $_POST['tanggalpendaftaran'] ?? '';
    $waktu          = $_POST['waktupendaftaran'] ?? '';
    $jeniskunjungan = $_POST['jeniskunjungan'] ?? '';
    $politujuan     = $_POST['politujuan'] ?? '';

    $sqlInsert = "
        INSERT INTO pendaftaran (waktupendaftaran, tanggalpendaftaran, jeniskunjungan, politujuan, idpasien)
        VALUES ($1, $2, $3, $4, $5)
    ";
    $res = pg_query_params($conn, $sqlInsert, [$waktu, $tanggal, $jeniskunjungan, $politujuan, $idpasien]);

    if ($res) {
        header("Location: pendaftaran.php?sukses=1");
        exit;
    } else {
        $pesan = "Gagal mendaftarkan kunjungan: " . htmlspecialchars(pg_last_error($conn));
    }
}

$listPasien = pg_query($conn, "SELECT idpasien, nama FROM pasien ORDER BY idpasien DESC");

$listDaftar = pg_query($conn, "
    SELECT d.idpendaftaran, d.tanggalpendaftaran, d.waktupendaftaran, d.jeniskunjungan, d.politujuan, p.nama AS namapasien
    FROM pendaftaran d
    JOIN pasien p ON d.idpasien = p.idpasien
    ORDER BY d.idpendaftaran DESC
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pendaftaran Poli - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <h3 class="mb-3">Loket Pendaftaran Kunjungan Poli</h3>

        <?php if (isset($_GET['sukses'])): ?>
            <div class="alert alert-success">Pendaftaran kunjungan berhasil dicatat.</div>
        <?php endif; ?>
        <?php if ($pesan !== ''): ?>
            <div class="alert alert-danger"><?= $pesan ?></div>
        <?php endif; ?>

        <div class="card p-4 shadow-sm mb-4">
            <h5 class="mb-3">Daftarkan Pasien ke Poli</h5>
            <form method="POST" class="row g-3">
                <div class="col-md-5">
                    <label class="form-label">Pilih Pasien</label>
                    <select name="idpasien" class="form-select" required>
                        <option value="">-- Pilih Pasien --</option>
                        <?php while ($p = pg_fetch_assoc($listPasien)): ?>
                            <option value="<?= htmlspecialchars($p['idpasien']) ?>"><?= htmlspecialchars($p['nama']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Poli Tujuan</label>
                    <select name="politujuan" class="form-select" required>
                        <option value="Poli Umum">Poli Umum</option>
                        <option value="Poli Gigi">Poli Gigi</option>
                        <option value="Poli Penyakit Dalam">Poli Penyakit Dalam</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jenis Kunjungan</label>
                    <select name="jeniskunjungan" class="form-select" required>
                        <option value="Rawat Jalan">Rawat Jalan</option>
                        <option value="Kontrol">Kontrol</option>
                        <option value="Darurat">Darurat</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal</label>
                    <input type="date" name="tanggalpendaftaran" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jam</label>
                    <input type="time" name="waktupendaftaran" class="form-control" value="<?= date('H:i') ?>" required>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-success">+ Daftarkan Kunjungan</button>
                </div>
            </form>
        </div>

        <div class="card p-4 shadow-sm">
            <h5 class="mb-3">Antrean & Riwayat Pendaftaran</h5>
            <table class="table table-bordered table-striped mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Tanggal & Jam</th>
                        <th>Nama Pasien</th>
                        <th>Poli Tujuan</th>
                        <th>Jenis Kunjungan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = pg_fetch_assoc($listDaftar)): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['idpendaftaran']) ?></td>
                            <td><?= htmlspecialchars($row['tanggalpendaftaran'] . ' ' . $row['waktupendaftaran']) ?></td>
                            <td><?= htmlspecialchars($row['namapasien']) ?></td>
                            <td><span class="badge bg-primary"><?= htmlspecialchars($row['politujuan']) ?></span></td>
                            <td><?= htmlspecialchars($row['jeniskunjungan']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>