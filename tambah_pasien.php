<?php
require_once 'db.php';

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama         = trim($_POST['nama'] ?? '');
    $tgl_lahir    = $_POST['tanggallahir'] ?? '';
    $alamat       = trim($_POST['alamat'] ?? '');
    $telepon      = trim($_POST['notelepon'] ?? '');
    $jk           = $_POST['jeniskelamin'] ?? '';
    $kategori     = $_POST['kategori'] ?? '';
    $no_identitas = trim($_POST['no_identitas'] ?? '');

    $panjangWajib = [
        'mahasiswa' => 11,
        'pegawai'   => 18,
        'umum'      => 16,
    ];

    if (!isset($panjangWajib[$kategori])) {
        $errorMsg = "Kategori pasien tidak valid.";
    } elseif (mb_strlen($no_identitas) !== $panjangWajib[$kategori]) {
        $errorMsg = "Nomor identitas untuk kategori " . htmlspecialchars($kategori) .
                    " harus tepat " . $panjangWajib[$kategori] . " karakter.";
    } else {
        pg_query($conn, "BEGIN");

        $sqlPasien = "
            INSERT INTO pasien (nama, tanggallahir, alamat, notelepon, jeniskelamin)
            VALUES ($1, $2, $3, $4, $5)
            RETURNING idpasien
        ";
        $resPasien = pg_query_params($conn, $sqlPasien, [
            $nama,
            $tgl_lahir,
            $alamat !== '' ? $alamat : null,
            $telepon !== '' ? $telepon : null,
            $jk
        ]);

        if (!$resPasien) {
            $err = pg_last_error($conn);
            pg_query($conn, "ROLLBACK");
            $errorMsg = "Gagal menyimpan data pasien: " . htmlspecialchars($err);
        } else {
            $idPasienBaru = pg_fetch_result($resPasien, 0, 'idpasien');

            if ($kategori === 'mahasiswa') {
                $sqlSub = "INSERT INTO mahasiswa (nim, idpasien) VALUES ($1, $2)";
            } elseif ($kategori === 'pegawai') {
                $sqlSub = "INSERT INTO pegawai (nip, idpasien) VALUES ($1, $2)";
            } else {
                $sqlSub = "INSERT INTO masyarakat_umum (nik, idpasien) VALUES ($1, $2)";
            }

            $resSub = pg_query_params($conn, $sqlSub, [$no_identitas, $idPasienBaru]);

            if (!$resSub) {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $errorMsg = "Gagal menyimpan data kategori pasien: " . htmlspecialchars($err);
            } else {
                pg_query($conn, "COMMIT");
                header("Location: index.php?status=sukses");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Pasien - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2>Tambah Pasien Baru</h2>
            <a href="index.php" class="btn btn-secondary">Kembali ke Daftar</a>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger"><?= $errorMsg ?></div>
        <?php endif; ?>

        <form action="tambah_pasien.php" method="POST" class="card p-4 shadow-sm">
            <div class="mb-3">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama ?? '') ?>" required>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Tanggal Lahir</label>
                    <input type="date" name="tanggallahir" class="form-control" value="<?= htmlspecialchars($tgl_lahir ?? '') ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Jenis Kelamin</label>
                    <select name="jeniskelamin" class="form-select" required>
                        <option value="">-- Pilih --</option>
                        <option value="L" <?= (($jk ?? '') === 'L') ? 'selected' : '' ?>>Laki-laki (L)</option>
                        <option value="P" <?= (($jk ?? '') === 'P') ? 'selected' : '' ?>>Perempuan (P)</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Alamat</label>
                <input type="text" name="alamat" class="form-control" value="<?= htmlspecialchars($alamat ?? '') ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">No. Telepon</label>
                <input type="text" name="notelepon" class="form-control" value="<?= htmlspecialchars($telepon ?? '') ?>">
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Kategori Pasien</label>
                    <select name="kategori" id="kategori" class="form-select" required onchange="updateHint()">
                        <option value="">-- Pilih Kategori --</option>
                        <option value="mahasiswa" <?= (($kategori ?? '') === 'mahasiswa') ? 'selected' : '' ?>>Mahasiswa IPB (NIM 11 karakter)</option>
                        <option value="pegawai" <?= (($kategori ?? '') === 'pegawai') ? 'selected' : '' ?>>Pegawai IPB (NIP 18 karakter)</option>
                        <option value="umum" <?= (($kategori ?? '') === 'umum') ? 'selected' : '' ?>>Masyarakat Umum (NIK 16 karakter)</option>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Nomor Identitas (NIM / NIP / NIK)</label>
                    <input type="text" name="no_identitas" id="no_identitas" class="form-control" value="<?= htmlspecialchars($no_identitas ?? '') ?>" required>
                    <small id="hint_identitas" class="text-muted">Pilih kategori untuk melihat panjang karakter wajib.</small>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Simpan Data Pasien</button>
        </form>
    </div>

    <script>
        function updateHint() {
            const kat = document.getElementById('kategori').value;
            const input = document.getElementById('no_identitas');
            const hint = document.getElementById('hint_identitas');

            if (kat === 'mahasiswa') {
                input.maxLength = 11;
                hint.textContent = 'Wajib tepat 11 karakter (contoh: M0403251192).';
            } else if (kat === 'pegawai') {
                input.maxLength = 18;
                hint.textContent = 'Wajib tepat 18 karakter.';
            } else if (kat === 'umum') {
                input.maxLength = 16;
                hint.textContent = 'Wajib tepat 16 karakter.';
            } else {
                input.removeAttribute('maxLength');
                hint.textContent = 'Pilih kategori untuk melihat panjang karakter wajib.';
            }
        }
        updateHint();
    </script>
</body>
</html>