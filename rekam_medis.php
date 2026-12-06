<?php
require_once 'db.php';

$pesan = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idpendaftaran  = $_POST['idpendaftaran'] ?? '';
    $idtenagamedis = $_POST['idtenagamedis'] ?? '';
    $keluhan        = trim($_POST['keluhan'] ?? '');
    $diagnosis      = trim($_POST['diagnosis'] ?? '');
    $tindakan       = trim($_POST['tindakan'] ?? '');

    // Coba insert; jika kolom tindakan tidak ada, fallback tanpa tindakan
    $sqlInsert = "
        INSERT INTO rekam_medis (keluhan, diagnosis, tindakan, idpendaftaran, idtenagamedis)
        VALUES ($1, $2, $3, $4, $5)
    ";
    $res = @pg_query_params($conn, $sqlInsert, [
        $keluhan,
        $diagnosis,
        $tindakan !== '' ? $tindakan : null,
        $idpendaftaran,
        $idtenagamedis
    ]);

    if (!$res) {
        $sqlInsertFallback = "
            INSERT INTO rekam_medis (keluhan, diagnosis, idpendaftaran, idtenagamedis)
            VALUES ($1, $2, $3, $4)
        ";
        $res = pg_query_params($conn, $sqlInsertFallback, [
            $keluhan,
            $diagnosis,
            $idpendaftaran,
            $idtenagamedis
        ]);
    }

    if ($res) {
        header("Location: rekam_medis.php?sukses=1");
        exit;
    } else {
        $pesan = "Gagal menyimpan rekam medis: " . htmlspecialchars(pg_last_error($conn));
    }
}

$listKunjungan = pg_query($conn, "
    SELECT d.idpendaftaran, d.tanggalpendaftaran, d.politujuan, p.nama AS namapasien
    FROM pendaftaran d
    JOIN pasien p ON d.idpasien = p.idpasien
    ORDER BY d.idpendaftaran DESC
");

$listNakes = pg_query($conn, "
    SELECT tm.idtenagamedis, tm.nama
    FROM tenaga_medis tm
    ORDER BY tm.nama ASC
");

$listRM = pg_query($conn, "
    SELECT 
        rm.*,
        d.tanggalpendaftaran,
        p.nama AS namapasien,
        d.politujuan,
        tm.nama AS namadokter
    FROM rekam_medis rm
    JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
    JOIN pasien p ON d.idpasien = p.idpasien
    JOIN tenaga_medis tm ON rm.idtenagamedis = tm.idtenagamedis
    ORDER BY rm.idrekammedis DESC
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekam Medis - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <h3 class="mb-3">Pemeriksaan & Rekam Medis Elektronik</h3>

        <?php if (isset($_GET['sukses'])): ?>
            <div class="alert alert-success">Data rekam medis berhasil disimpan.</div>
        <?php endif; ?>
        <?php if ($pesan !== ''): ?>
            <div class="alert alert-danger"><?= $pesan ?></div>
        <?php endif; ?>

        <div class="card p-4 shadow-sm mb-4">
            <h5 class="mb-3">Catat Hasil Pemeriksaan</h5>
            <form method="POST" class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Kunjungan Pasien (Pendaftaran)</label>
                    <select name="idpendaftaran" class="form-select" required>
                        <option value="">-- Pilih Kunjungan --</option>
                        <?php while ($k = pg_fetch_assoc($listKunjungan)): ?>
                            <option value="<?= htmlspecialchars($k['idpendaftaran']) ?>">
                                #<?= htmlspecialchars($k['idpendaftaran']) ?> - <?= htmlspecialchars($k['namapasien']) ?> (<?= htmlspecialchars($k['politujuan']) ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Dokter / Tenaga Medis</label>
                    <select name="idtenagamedis" class="form-select" required>
                        <option value="">-- Pilih Tenaga Medis --</option>
                        <?php while ($n = pg_fetch_assoc($listNakes)): ?>
                            <option value="<?= htmlspecialchars($n['idtenagamedis']) ?>">
                                <?= htmlspecialchars($n['nama']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Keluhan</label>
                    <input type="text" name="keluhan" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Diagnosis</label>
                    <input type="text" name="diagnosis" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tindakan Medis</label>
                    <input type="text" name="tindakan" class="form-control">
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-success">+ Simpan Rekam Medis</button>
                </div>
            </form>
        </div>

        <div class="card p-4 shadow-sm">
            <h5 class="mb-3">Riwayat Rekam Medis</h5>
            <?php if (!$listRM): ?>
                <div class="alert alert-warning mb-0">
                    Query riwayat rekam medis perlu disesuaikan: <?= htmlspecialchars(pg_last_error($conn)) ?>
                </div>
            <?php else: ?>
                <table class="table table-bordered table-striped mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Tanggal Kunjungan</th>
                            <th>Pasien</th>
                            <th>Poli</th>
                            <th>Dokter</th>
                            <th>Keluhan</th>
                            <th>Diagnosis</th>
                            <th>Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = pg_fetch_assoc($listRM)): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['idrekammedis'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['tanggalpendaftaran'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['namapasien'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['politujuan'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['namadokter'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['keluhan'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['diagnosis'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['tindakan'] ?? '-') ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>