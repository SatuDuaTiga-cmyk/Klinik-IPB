<?php
require_once 'db.php';

$pesan = '';
$tipePesan = 'success';

// Deteksi nama kolom pada tabel obat
$columnsObat = [];
$colRes = @pg_query($conn, "
    SELECT column_name
    FROM information_schema.columns
    WHERE table_schema = 'klinik_ipb' AND table_name = 'obat'
    ORDER BY ordinal_position
");
if ($colRes) {
    while ($c = pg_fetch_assoc($colRes)) {
        $columnsObat[] = $c['column_name'];
    }
}

$colId = null;
foreach (['idobat', 'id_obat', 'kodeobat', 'kode_obat', 'id'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colId = $cand;
        break;
    }
}
if ($colId === null && !empty($columnsObat)) {
    $colId = $columnsObat[0];
}

$colNama = null;
foreach (['namaobat', 'nama_obat', 'nama'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colNama = $cand;
        break;
    }
}

$colHarga = null;
foreach (['hargasatuan', 'harga_satuan', 'harga', 'tarif'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colHarga = $cand;
        break;
    }
}

$colStok = null;
foreach (['stok', 'jumlah_stok', 'qty'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colStok = $cand;
        break;
    }
}

$colSatuan = null;
foreach (['satuan', 'unit'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colSatuan = $cand;
        break;
    }
}

// Cek apakah kolom ID bertipe integer/serial atau string/kode
$idIsInt = false;
$typeRes = @pg_query_params($conn, "
    SELECT data_type
    FROM information_schema.columns
    WHERE table_schema = 'klinik_ipb' AND table_name = 'obat' AND column_name = $1
", [$colId]);
if ($typeRes && ($tRow = pg_fetch_assoc($typeRes))) {
    $dt = strtolower((string)$tRow['data_type']);
    $idIsInt = in_array($dt, ['integer', 'bigint', 'smallint', 'numeric', 'decimal'], true);
}

// Proses POST: tambah, update, atau hapus obat
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $colId !== null && $colNama !== null && $colHarga !== null) {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $idInput   = trim($_POST['id_obat'] ?? '');
        $namaObat  = trim($_POST['nama_obat'] ?? '');
        $hargaRaw  = str_replace(',', '.', trim($_POST['harga'] ?? ''));
        $stokRaw   = trim($_POST['stok'] ?? '0');
        $satuanVal = trim($_POST['satuan'] ?? '');

        if ($namaObat === '' || $hargaRaw === '' || !is_numeric($hargaRaw) || (float)$hargaRaw < 0) {
            $pesan = "Nama obat dan harga satuan wajib diisi dengan nilai valid.";
            $tipePesan = 'danger';
        } elseif ($idIsInt && $idInput !== '' && !ctype_digit($idInput)) {
            $pesan = "ID obat harus berupa angka bulat.";
            $tipePesan = 'danger';
        } elseif (!$idIsInt && $idInput === '') {
            $pesan = "ID / Kode obat wajib diisi.";
            $tipePesan = 'danger';
        } else {
            pg_query($conn, "BEGIN");

            if ($idIsInt && $idInput === '') {
                @pg_query($conn, "
                    SELECT setval(
                        pg_get_serial_sequence('klinik_ipb.obat', '{$colId}'),
                        COALESCE((SELECT MAX({$colId}) FROM klinik_ipb.obat), 1),
                        true
                    )
                ");
            }

            $colsIns = [];
            $valsIns = [];
            $paramsIns = [];

            if ($idInput !== '') {
                $colsIns[] = $colId;
                $paramsIns[] = $idIsInt ? (int)$idInput : $idInput;
                $valsIns[] = '$' . count($paramsIns);
            }

            $colsIns[] = $colNama;
            $paramsIns[] = $namaObat;
            $valsIns[] = '$' . count($paramsIns);

            $colsIns[] = $colHarga;
            $paramsIns[] = (float)$hargaRaw;
            $valsIns[] = '$' . count($paramsIns);

            if ($colStok !== null && $stokRaw !== '') {
                if (!is_numeric($stokRaw) || (int)$stokRaw < 0) {
                    pg_query($conn, "ROLLBACK");
                    $pesan = "Stok obat tidak valid.";
                    $tipePesan = 'danger';
                    $colsIns = [];
                } else {
                    $colsIns[] = $colStok;
                    $paramsIns[] = (int)$stokRaw;
                    $valsIns[] = '$' . count($paramsIns);
                }
            }

            if (!empty($colsIns) && $colSatuan !== null && $satuanVal !== '') {
                $colsIns[] = $colSatuan;
                $paramsIns[] = $satuanVal;
                $valsIns[] = '$' . count($paramsIns);
            }

            if (!empty($colsIns)) {
                $sqlIns = "INSERT INTO obat (" . implode(', ', $colsIns) . ") VALUES (" . implode(', ', $valsIns) . ")";
                $resIns = @pg_query_params($conn, $sqlIns, $paramsIns);
                if ($resIns) {
                    if ($idIsInt) {
                        @pg_query($conn, "
                            SELECT setval(
                                pg_get_serial_sequence('klinik_ipb.obat', '{$colId}'),
                                COALESCE((SELECT MAX({$colId}) FROM klinik_ipb.obat), 1),
                                true
                            )
                        ");
                    }
                    pg_query($conn, "COMMIT");
                    header("Location: obat.php?status=tambah_sukses");
                    exit;
                } else {
                    $err = pg_last_error($conn);
                    pg_query($conn, "ROLLBACK");
                    $pesan = "Gagal menambah obat: " . htmlspecialchars($err);
                    $tipePesan = 'danger';
                }
            }
        }
    } elseif ($aksi === 'update') {
        $idObat    = trim($_POST['id_obat'] ?? '');
        $namaObat  = trim($_POST['nama_obat'] ?? '');
        $hargaRaw  = str_replace(',', '.', trim($_POST['harga'] ?? ''));
        $stokRaw   = trim($_POST['stok'] ?? '');
        $satuanVal = trim($_POST['satuan'] ?? '');

        if ($idObat === '' || $namaObat === '' || $hargaRaw === '' || !is_numeric($hargaRaw) || (float)$hargaRaw < 0) {
            $pesan = "Data perubahan obat tidak valid.";
            $tipePesan = 'danger';
        } elseif ($idIsInt && !ctype_digit($idObat)) {
            $pesan = "ID obat tidak valid.";
            $tipePesan = 'danger';
        } else {
            $sets = [
                "{$colNama} = $1",
                "{$colHarga} = $2",
            ];
            $paramsUpd = [
                $namaObat,
                (float)$hargaRaw,
            ];

            if ($colStok !== null && $stokRaw !== '') {
                if (!is_numeric($stokRaw) || (int)$stokRaw < 0) {
                    $pesan = "Stok obat tidak valid.";
                    $tipePesan = 'danger';
                    $sets = [];
                } else {
                    $paramsUpd[] = (int)$stokRaw;
                    $sets[] = "{$colStok} = $" . count($paramsUpd);
                }
            }

            if (!empty($sets) && $colSatuan !== null) {
                $paramsUpd[] = $satuanVal;
                $sets[] = "{$colSatuan} = $" . count($paramsUpd);
            }

            if (!empty($sets)) {
                $paramsUpd[] = $idIsInt ? (int)$idObat : $idObat;
                $whereParam = '$' . count($paramsUpd);
                $sqlUpd = "UPDATE obat SET " . implode(', ', $sets) . " WHERE {$colId} = {$whereParam}";
                $resUpd = @pg_query_params($conn, $sqlUpd, $paramsUpd);

                if ($resUpd) {
                    header("Location: obat.php?status=update_sukses");
                    exit;
                } else {
                    $pesan = "Gagal mengubah data obat: " . htmlspecialchars(pg_last_error($conn));
                    $tipePesan = 'danger';
                }
            }
        }
    } elseif ($aksi === 'hapus') {
        $idObat = trim($_POST['id_obat'] ?? '');

        if ($idObat === '' || ($idIsInt && !ctype_digit($idObat))) {
            $pesan = "ID obat tidak valid untuk dihapus.";
            $tipePesan = 'danger';
        } else {
            $idParam = $idIsInt ? (int)$idObat : $idObat;
            pg_query($conn, "BEGIN");

            // Bersihkan referensi di detail_resep jika ada, lalu hapus dari obat
            $delDetail = @pg_query_params($conn, "DELETE FROM detail_resep WHERE idobat = $1", [$idParam]);
            if (!$delDetail) {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $pesan = "Gagal menghapus rincian resep terkait obat: " . htmlspecialchars($err);
                $tipePesan = 'danger';
            } else {
                $delObat = @pg_query_params($conn, "DELETE FROM obat WHERE {$colId} = $1", [$idParam]);
                if (!$delObat) {
                    $err = pg_last_error($conn);
                    pg_query($conn, "ROLLBACK");
                    $pesan = "Gagal menghapus obat: " . htmlspecialchars($err);
                    $tipePesan = 'danger';
                } else {
                    if ($idIsInt) {
                        @pg_query($conn, "
                            SELECT setval(
                                pg_get_serial_sequence('klinik_ipb.obat', '{$colId}'),
                                COALESCE((SELECT MAX({$colId}) FROM klinik_ipb.obat), 1),
                                true
                            )
                        ");
                    }
                    pg_query($conn, "COMMIT");
                    header("Location: obat.php?status=hapus_sukses");
                    exit;
                }
            }
        }
    }
}

// Ambil daftar obat
$rowsObat = [];
if ($colId !== null) {
    $resList = @pg_query($conn, "SELECT * FROM obat ORDER BY {$colId} ASC");
    if ($resList) {
        while ($r = pg_fetch_assoc($resList)) {
            $rowsObat[] = $r;
        }
    }
}

// Mode edit per baris jika ?edit=... diklik
$editId = trim($_GET['edit'] ?? '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kelola Obat - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Manajemen Data Obat (Tambah, Update & Hapus)</h3>
            <a href="resep_lab.php" class="btn btn-outline-secondary btn-sm">Ke Farmasi & Lab</a>
        </div>

        <?php if (isset($_GET['status']) && $_GET['status'] === 'tambah_sukses'): ?>
            <div class="alert alert-success">Obat baru berhasil ditambahkan.</div>
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'update_sukses'): ?>
            <div class="alert alert-success">Data obat berhasil diperbarui.</div>
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'hapus_sukses'): ?>
            <div class="alert alert-success">Data obat berhasil dihapus.</div>
        <?php endif; ?>

        <?php if ($pesan !== ''): ?>
            <div class="alert alert-<?= $tipePesan ?>"><?= $pesan ?></div>
        <?php endif; ?>

        <!-- Form Tambah Obat -->
        <div class="card p-4 shadow-sm mb-4">
            <h5 class="mb-3">Tambah Obat Baru</h5>
            <form method="POST" class="row g-3 align-items-end">
                <input type="hidden" name="aksi" value="tambah">

                <?php if (!$idIsInt): ?>
                    <div class="col-md-2">
                        <label class="form-label">ID / Kode Obat</label>
                        <input type="text" name="id_obat" class="form-control" required>
                    </div>
                <?php endif; ?>

                <div class="<?= $idIsInt ? 'col-md-4' : 'col-md-3' ?>">
                    <label class="form-label">Nama Obat</label>
                    <input type="text" name="nama_obat" class="form-control" placeholder="Contoh: Paracetamol 500mg" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Harga Satuan (Rp)</label>
                    <input type="number" step="any" min="0" name="harga" class="form-control" placeholder="10000" required>
                </div>

                <?php if ($colStok !== null): ?>
                    <div class="col-md-2">
                        <label class="form-label">Stok</label>
                        <input type="number" min="0" name="stok" class="form-control" value="0">
                    </div>
                <?php endif; ?>

                <?php if ($colSatuan !== null): ?>
                    <div class="col-md-2">
                        <label class="form-label">Satuan</label>
                        <input type="text" name="satuan" class="form-control" placeholder="Tablet / Strip">
                    </div>
                <?php endif; ?>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-success w-100">+ Tambah Obat</button>
                </div>
            </form>
        </div>

        <!-- Tabel Daftar Obat + Update & Hapus -->
        <div class="card p-4 shadow-sm">
            <h5 class="mb-3">Daftar Obat</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Nama Obat</th>
                            <th>Harga Satuan</th>
                            <?php if ($colStok !== null): ?>
                                <th>Stok</th>
                            <?php endif; ?>
                            <?php if ($colSatuan !== null): ?>
                                <th>Satuan</th>
                            <?php endif; ?>
                            <th style="width: 170px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rowsObat)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted">Belum ada data obat.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rowsObat as $o): ?>
                                <?php
                                $idVal     = ($colId !== null && isset($o[$colId])) ? (string)$o[$colId] : '-';
                                $namaVal   = ($colNama !== null && isset($o[$colNama])) ? (string)$o[$colNama] : '-';
                                $hargaVal  = ($colHarga !== null && isset($o[$colHarga])) ? $o[$colHarga] : 0;
                                $stokVal   = ($colStok !== null && isset($o[$colStok])) ? $o[$colStok] : 0;
                                $satuanVal = ($colSatuan !== null && isset($o[$colSatuan])) ? (string)$o[$colSatuan] : '';
                                $sedangEdit = ($editId !== '' && $editId === $idVal);
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($idVal) ?></td>
                                    <?php if ($sedangEdit): ?>
                                        <td colspan="<?= 1 + ($colStok !== null ? 1 : 0) + ($colSatuan !== null ? 1 : 0) ?>">
                                            <form method="POST" class="row g-2 align-items-center m-0">
                                                <input type="hidden" name="aksi" value="update">
                                                <input type="hidden" name="id_obat" value="<?= htmlspecialchars($idVal) ?>">
                                                <div class="col-md-4">
                                                    <input type="text" name="nama_obat" class="form-control form-control-sm" value="<?= htmlspecialchars($namaVal) ?>" required>
                                                </div>
                                                <div class="col-md-3">
                                                    <input type="number" step="any" min="0" name="harga" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$hargaVal) ?>" required>
                                                </div>
                                                <?php if ($colStok !== null): ?>
                                                    <div class="col-md-2">
                                                        <input type="number" min="0" name="stok" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$stokVal) ?>">
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($colSatuan !== null): ?>
                                                    <div class="col-md-3">
                                                        <input type="text" name="satuan" class="form-control form-control-sm" value="<?= htmlspecialchars($satuanVal) ?>" placeholder="Satuan">
                                                    </div>
                                                <?php endif; ?>
                                        </td>
                                        <td>
                                                <div class="d-flex gap-1">
                                                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                                    <a href="obat.php" class="btn btn-sm btn-secondary">Batal</a>
                                                </div>
                                            </form>
                                        </td>
                                    <?php else: ?>
                                        <td><?= htmlspecialchars($namaVal) ?></td>
                                        <td>Rp <?= number_format((float)$hargaVal, 0, ',', '.') ?></td>
                                        <?php if ($colStok !== null): ?>
                                            <td><?= htmlspecialchars((string)$stokVal) ?></td>
                                        <?php endif; ?>
                                        <?php if ($colSatuan !== null): ?>
                                            <td><?= htmlspecialchars($satuanVal !== '' ? $satuanVal : '-') ?></td>
                                        <?php endif; ?>
                                        <td>
                                            <div class="d-flex gap-1">
                                                <a href="obat.php?edit=<?= urlencode($idVal) ?>" class="btn btn-sm btn-warning">Update</a>
                                                <form method="POST" class="m-0" onsubmit="return confirm('Yakin ingin menghapus obat <?= htmlspecialchars(addslashes($namaVal)) ?>?');">
                                                    <input type="hidden" name="aksi" value="hapus">
                                                    <input type="hidden" name="id_obat" value="<?= htmlspecialchars($idVal) ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                                </form>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>