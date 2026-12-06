<?php
require_once 'db.php';

$pesan = '';
$tipePesan = 'success';

// Deteksi kolom tabel tagihan
$sampleTagihan = pg_fetch_assoc(@pg_query($conn, "SELECT * FROM tagihan LIMIT 1")) ?: [];
$colsTagihan = array_keys($sampleTagihan);
if (empty($colsTagihan)) {
    $resColT = @pg_query($conn, "
        SELECT column_name FROM information_schema.columns
        WHERE table_schema = 'klinik_ipb' AND table_name = 'tagihan'
        ORDER BY ordinal_position
    ");
    if ($resColT) {
        while ($c = pg_fetch_assoc($resColT)) {
            $colsTagihan[] = $c['column_name'];
        }
    }
}

$colIdTagihan = null;
foreach (['idtagihan', 'id_tagihan', 'id'] as $cand) {
    if (in_array($cand, $colsTagihan, true)) {
        $colIdTagihan = $cand;
        break;
    }
}
if ($colIdTagihan === null && !empty($colsTagihan)) {
    $colIdTagihan = $colsTagihan[0];
}

$colStatusTagihan = null;
foreach (['statustagihan', 'status_tagihan', 'status'] as $cand) {
    if (in_array($cand, $colsTagihan, true)) {
        $colStatusTagihan = $cand;
        break;
    }
}

$colTotalTagihan = null;
foreach (['totaltagihan', 'total_tagihan', 'totalbiaya', 'total_biaya', 'jumlah'] as $cand) {
    if (in_array($cand, $colsTagihan, true)) {
        $colTotalTagihan = $cand;
        break;
    }
}

// Deteksi kolom tabel pembayaran
$sampleBayar = pg_fetch_assoc(@pg_query($conn, "SELECT * FROM pembayaran LIMIT 1")) ?: [];
$colsBayar = array_keys($sampleBayar);
if (empty($colsBayar)) {
    $resColB = @pg_query($conn, "
        SELECT column_name FROM information_schema.columns
        WHERE table_schema = 'klinik_ipb' AND table_name = 'pembayaran'
        ORDER BY ordinal_position
    ");
    if ($resColB) {
        while ($c = pg_fetch_assoc($resColB)) {
            $colsBayar[] = $c['column_name'];
        }
    }
}

// Proses ubah status tagihan (Lunas <-> Belum Lunas) kapan saja
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'ubah_status') {
    $idTarget   = trim($_POST['idtagihan'] ?? '');
    $statusBaru = trim($_POST['status_baru'] ?? '');
    $metode     = trim($_POST['metode'] ?? 'QRIS');
    $nominal    = (float)($_POST['nominal'] ?? 0);

    if ($idTarget === '' || $colIdTagihan === null || $colStatusTagihan === null) {
        $pesan = "Data tagihan atau kolom status tidak ditemukan.";
        $tipePesan = 'danger';
    } elseif (!in_array($statusBaru, ['Lunas', 'Belum Lunas'], true)) {
        $pesan = "Status tujuan tidak valid.";
        $tipePesan = 'danger';
    } else {
        pg_query($conn, "BEGIN");

        $sqlUpd = "UPDATE tagihan SET {$colStatusTagihan} = $1 WHERE {$colIdTagihan} = $2";
        $resUpd = pg_query_params($conn, $sqlUpd, [$statusBaru, $idTarget]);

        if (!$resUpd) {
            $err = pg_last_error($conn);
            pg_query($conn, "ROLLBACK");
            $pesan = "Gagal mengubah status tagihan: " . htmlspecialchars($err);
            $tipePesan = 'danger';
        } else {
            $prosesOk = true;

            if ($statusBaru === 'Lunas') {
                $adaPembayaran = false;
                if (in_array('idtagihan', $colsBayar, true)) {
                    $cekB = @pg_query_params($conn, "SELECT 1 FROM pembayaran WHERE idtagihan = $1 LIMIT 1", [$idTarget]);
                    if ($cekB && pg_num_rows($cekB) > 0) {
                        $adaPembayaran = true;
                    }
                }

                if ($adaPembayaran && in_array('idtagihan', $colsBayar, true) && in_array('statuspembayaran', $colsBayar, true)) {
                    if (in_array('metodepembayaran', $colsBayar, true)) {
                        $resSetB = @pg_query_params(
                            $conn,
                            "UPDATE pembayaran SET statuspembayaran = 'Berhasil', metodepembayaran = $1 WHERE idtagihan = $2",
                            [$metode, $idTarget]
                        );
                    } else {
                        $resSetB = @pg_query_params(
                            $conn,
                            "UPDATE pembayaran SET statuspembayaran = 'Berhasil' WHERE idtagihan = $1",
                            [$idTarget]
                        );
                    }

                    if (!$resSetB) {
                        $errB = pg_last_error($conn);
                        pg_query($conn, "ROLLBACK");
                        $pesan = "Gagal memperbarui data pembayaran: " . htmlspecialchars($errB);
                        $tipePesan = 'danger';
                        $prosesOk = false;
                    }
                } elseif (!$adaPembayaran && !empty($colsBayar)) {
                    $insertCols = [];
                    $insertVals = [];
                    $params = [];
                    $idx = 1;

                    if (in_array('tanggalpembayaran', $colsBayar, true)) {
                        $insertCols[] = 'tanggalpembayaran';
                        $insertVals[] = '$' . $idx++;
                        $params[] = date('Y-m-d');
                    }
                    if (in_array('jumlahdibayar', $colsBayar, true)) {
                        $insertCols[] = 'jumlahdibayar';
                        $insertVals[] = '$' . $idx++;
                        $params[] = $nominal;
                    }
                    if (in_array('metodepembayaran', $colsBayar, true)) {
                        $insertCols[] = 'metodepembayaran';
                        $insertVals[] = '$' . $idx++;
                        $params[] = $metode;
                    }
                    if (in_array('statuspembayaran', $colsBayar, true)) {
                        $insertCols[] = 'statuspembayaran';
                        $insertVals[] = '$' . $idx++;
                        $params[] = 'Berhasil';
                    }
                    if (in_array('idtagihan', $colsBayar, true)) {
                        $insertCols[] = 'idtagihan';
                        $insertVals[] = '$' . $idx++;
                        $params[] = $idTarget;
                    }

                    if (!empty($insertCols)) {
                        $sqlInsB = "INSERT INTO pembayaran (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertVals) . ")";
                        $resInsB = @pg_query_params($conn, $sqlInsB, $params);
                        if (!$resInsB) {
                            $errB = pg_last_error($conn);
                            pg_query($conn, "ROLLBACK");
                            $pesan = "Status tagihan gagal disimpan karena insert pembayaran bermasalah: " . htmlspecialchars($errB);
                            $tipePesan = 'danger';
                            $prosesOk = false;
                        }
                    }
                }
            } else {
                if (in_array('idtagihan', $colsBayar, true) && in_array('statuspembayaran', $colsBayar, true)) {
                    $resRevB = @pg_query_params(
                        $conn,
                        "UPDATE pembayaran SET statuspembayaran = 'Pending' WHERE idtagihan = $1",
                        [$idTarget]
                    );
                    if (!$resRevB) {
                        $errB = pg_last_error($conn);
                        pg_query($conn, "ROLLBACK");
                        $pesan = "Gagal memperbarui status pembayaran: " . htmlspecialchars($errB);
                        $tipePesan = 'danger';
                        $prosesOk = false;
                    }
                }
            }

            if ($prosesOk) {
                pg_query($conn, "COMMIT");
                header("Location: tagihan.php?updated=1");
                exit;
            }
        }
    }
}

$queryTagihan = "
    SELECT 
        t.*,
        p.nama AS namapasien,
        d.politujuan,
        d.tanggalpendaftaran
    FROM tagihan t
    JOIN pendaftaran d ON t.idpendaftaran = d.idpendaftaran
    JOIN pasien p ON d.idpasien = p.idpasien
    ORDER BY 1 DESC
";
$resTagihan = @pg_query($conn, $queryTagihan);
if (!$resTagihan) {
    $resTagihan = @pg_query($conn, "SELECT * FROM tagihan ORDER BY 1 DESC");
}

$queryBayar = "
    SELECT 
        pb.*,
        p.nama AS namapasien
    FROM pembayaran pb
    LEFT JOIN tagihan t ON pb.idtagihan = t.idtagihan
    LEFT JOIN pendaftaran d ON t.idpendaftaran = d.idpendaftaran
    LEFT JOIN pasien p ON d.idpasien = p.idpasien
    ORDER BY 1 DESC
";
$resBayar = @pg_query($conn, $queryBayar);
if (!$resBayar) {
    $resBayar = @pg_query($conn, "SELECT * FROM pembayaran ORDER BY 1 DESC");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kasir & Tagihan - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <h3 class="mb-4">Kasir, Tagihan & Pembayaran</h3>

        <?php if (isset($_GET['updated'])): ?>
            <div class="alert alert-success">Status tagihan berhasil diperbarui.</div>
        <?php endif; ?>
        <?php if ($pesan !== ''): ?>
            <div class="alert alert-<?= $tipePesan ?>"><?= $pesan ?></div>
        <?php endif; ?>

        <div class="card p-4 shadow-sm mb-4">
            <h5 class="mb-3">Daftar Tagihan Pasien</h5>
            <?php if (!$resTagihan): ?>
                <div class="alert alert-warning mb-0">
                    Tidak dapat memuat data tagihan: <?= htmlspecialchars(pg_last_error($conn)) ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-0 align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>ID Tagihan</th>
                                <th>Pasien</th>
                                <th>Poli</th>
                                <th>Total Tagihan</th>
                                <th>Status</th>
                                <th>Ubah Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $adaTagihan = false;
                            while ($t = pg_fetch_assoc($resTagihan)):
                                $adaTagihan = true;
                                $idTagihan = $t[$colIdTagihan] ?? $t['idtagihan'] ?? $t['id_tagihan'] ?? '-';
                                $total = ($colTotalTagihan !== null && isset($t[$colTotalTagihan])) ? $t[$colTotalTagihan] : ($t['totaltagihan'] ?? $t['total_tagihan'] ?? $t['totalbiaya'] ?? $t['jumlah'] ?? null);
                                $status = ($colStatusTagihan !== null && isset($t[$colStatusTagihan])) ? $t[$colStatusTagihan] : ($t['statustagihan'] ?? $t['status_tagihan'] ?? $t['status'] ?? '-');
                                $sudahLunas = (strtolower(trim((string)$status)) === 'lunas');
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars((string)$idTagihan) ?></td>
                                    <td><?= htmlspecialchars($t['namapasien'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($t['politujuan'] ?? '-') ?></td>
                                    <td><?= ($total !== null && $total !== '') ? 'Rp ' . number_format((float)$total, 0, ',', '.') : '-' ?></td>
                                    <td>
                                        <?php if ($sudahLunas): ?>
                                            <span class="badge bg-success">Lunas</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark"><?= htmlspecialchars((string)$status) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" class="d-flex gap-2 align-items-center m-0 flex-wrap">
                                            <input type="hidden" name="aksi" value="ubah_status">
                                            <input type="hidden" name="idtagihan" value="<?= htmlspecialchars((string)$idTagihan) ?>">
                                            <input type="hidden" name="nominal" value="<?= htmlspecialchars((string)((float)($total ?? 0))) ?>">
                                            <select name="status_baru" class="form-select form-select-sm" style="width: 135px;">
                                                <option value="Belum Lunas" <?= !$sudahLunas ? 'selected' : '' ?>>Belum Lunas</option>
                                                <option value="Lunas" <?= $sudahLunas ? 'selected' : '' ?>>Lunas</option>
                                            </select>
                                            <select name="metode" class="form-select form-select-sm" style="width: 150px;">
                                                <option value="QRIS">QRIS</option>
                                                <option value="Tunai">Tunai</option>
                                                <option value="Debit Bank">Debit Bank</option>
                                                <option value="Transfer Bank">Transfer Bank</option>
                                                <option value="Klaim Subsidi IPB">Klaim Subsidi IPB</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primary">Simpan Status</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                            <?php if (!$adaTagihan): ?>
                                <tr><td colspan="6" class="text-center text-muted">Belum ada data tagihan.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card p-4 shadow-sm">
            <h5 class="mb-3">Riwayat Pembayaran</h5>
            <?php if (!$resBayar): ?>
                <div class="alert alert-warning mb-0">
                    Tidak dapat memuat data pembayaran: <?= htmlspecialchars(pg_last_error($conn)) ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>ID Bayar</th>
                                <th>Pasien</th>
                                <th>Tanggal</th>
                                <th>Jumlah Dibayar</th>
                                <th>Metode</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $adaBayar = false;
                            while ($b = pg_fetch_assoc($resBayar)):
                                $adaBayar = true;
                                $idBayar = $b['idpembayaran'] ?? $b['id_pembayaran'] ?? '-';
                                $tglBayar = $b['tanggalpembayaran'] ?? $b['tanggal_pembayaran'] ?? $b['tanggal'] ?? '-';
                                $jmlBayar = $b['jumlahdibayar'] ?? $b['jumlah_dibayar'] ?? $b['jumlah'] ?? null;
                                $metode = $b['metodepembayaran'] ?? $b['metode_pembayaran'] ?? $b['metode'] ?? '-';
                                $stBayar = $b['statuspembayaran'] ?? $b['status_pembayaran'] ?? $b['status'] ?? '-';
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars((string)$idBayar) ?></td>
                                    <td><?= htmlspecialchars($b['namapasien'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars((string)$tglBayar) ?></td>
                                    <td><?= ($jmlBayar !== null && $jmlBayar !== '') ? 'Rp ' . number_format((float)$jmlBayar, 0, ',', '.') : '-' ?></td>
                                    <td><?= htmlspecialchars((string)$metode) ?></td>
                                    <td><?= htmlspecialchars((string)$stBayar) ?></td>
                                </tr>
                            <?php endwhile; ?>
                            <?php if (!$adaBayar): ?>
                                <tr><td colspan="6" class="text-center text-muted">Belum ada data pembayaran.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>