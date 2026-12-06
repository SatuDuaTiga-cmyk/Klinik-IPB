<?php
require_once 'db.php';

$idRaw = $_GET['id'] ?? $_POST['idpasien'] ?? '';
if ($idRaw === '' || !ctype_digit((string)$idRaw)) {
    header("Location: index.php?status=edit_gagal&msg=" . urlencode("ID pasien tidak valid."));
    exit;
}

$idpasien = (int)$idRaw;
$errorMsg = '';

$panjangWajib = [
    'mahasiswa' => 11,
    'pegawai'   => 18,
    'umum'      => 16,
];

// Ambil data pasien saat ini beserta kategori & nomor identitasnya
$sqlAmbil = "
    SELECT
        p.idpasien,
        p.nama,
        p.jeniskelamin,
        p.tanggallahir,
        p.alamat,
        p.notelepon,
        m.nim,
        pg.nip,
        mu.nik
    FROM pasien p
    LEFT JOIN mahasiswa m ON p.idpasien = m.idpasien
    LEFT JOIN pegawai pg ON p.idpasien = pg.idpasien
    LEFT JOIN masyarakat_umum mu ON p.idpasien = mu.idpasien
    WHERE p.idpasien = $1
";
$resAmbil = pg_query_params($conn, $sqlAmbil, [$idpasien]);
if (!$resAmbil || pg_num_rows($resAmbil) === 0) {
    header("Location: index.php?status=edit_gagal&msg=" . urlencode("Data pasien tidak ditemukan."));
    exit;
}

$data = pg_fetch_assoc($resAmbil);

$kategoriAwal = 'umum';
$identitasAwal = '';
if (!empty($data['nim'])) {
    $kategoriAwal = 'mahasiswa';
    $identitasAwal = $data['nim'];
} elseif (!empty($data['nip'])) {
    $kategoriAwal = 'pegawai';
    $identitasAwal = $data['nip'];
} elseif (!empty($data['nik'])) {
    $kategoriAwal = 'umum';
    $identitasAwal = $data['nik'];
}

$namaVal      = $data['nama'] ?? '';
$jkVal        = $data['jeniskelamin'] ?? 'L';
$kategoriVal  = $kategoriAwal;
$identitasVal = $identitasAwal;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $namaVal      = trim($_POST['nama'] ?? '');
    $jkVal        = trim($_POST['jeniskelamin'] ?? '');
    $kategoriVal  = trim($_POST['kategori'] ?? '');
    $identitasVal = trim($_POST['no_identitas'] ?? '');

    if ($namaVal === '') {
        $errorMsg = "Nama pasien wajib diisi.";
    } elseif (!in_array($jkVal, ['L', 'P'], true)) {
        $errorMsg = "Jenis kelamin tidak valid.";
    } elseif (!isset($panjangWajib[$kategoriVal])) {
        $errorMsg = "Kategori pasien tidak valid.";
    } elseif (mb_strlen($identitasVal) !== $panjangWajib[$kategoriVal]) {
        $errorMsg = "Nomor identitas untuk kategori " . htmlspecialchars($kategoriVal)
                  . " harus tepat " . $panjangWajib[$kategoriVal] . " karakter.";
    } else {
        pg_query($conn, "BEGIN");

        $updPasien = @pg_query_params(
            $conn,
            "UPDATE pasien SET nama = $1, jeniskelamin = $2 WHERE idpasien = $3",
            [$namaVal, $jkVal, $idpasien]
        );

        if (!$updPasien) {
            $err = pg_last_error($conn);
            pg_query($conn, "ROLLBACK");
            $errorMsg = "Gagal memperbarui data pasien: " . htmlspecialchars($err);
        } else {
            // Bersihkan entri kategori lama agar tidak ada duplikasi kategori
            $delMhs  = @pg_query_params($conn, "DELETE FROM mahasiswa WHERE idpasien = $1", [$idpasien]);
            $delPeg  = @pg_query_params($conn, "DELETE FROM pegawai WHERE idpasien = $1", [$idpasien]);
            $delUmum = @pg_query_params($conn, "DELETE FROM masyarakat_umum WHERE idpasien = $1", [$idpasien]);

            if (!$delMhs || !$delPeg || !$delUmum) {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $errorMsg = "Gagal mereset kategori lama pasien: " . htmlspecialchars($err);
            } else {
                $insKat = false;
                if ($kategoriVal === 'mahasiswa') {
                    $insKat = @pg_query_params(
                        $conn,
                        "INSERT INTO mahasiswa (idpasien, nim) VALUES ($1, $2)",
                        [$idpasien, $identitasVal]
                    );
                } elseif ($kategoriVal === 'pegawai') {
                    $insKat = @pg_query_params(
                        $conn,
                        "INSERT INTO pegawai (idpasien, nip) VALUES ($1, $2)",
                        [$idpasien, $identitasVal]
                    );
                } elseif ($kategoriVal === 'umum') {
                    $insKat = @pg_query_params(
                        $conn,
                        "INSERT INTO masyarakat_umum (idpasien, nik) VALUES ($1, $2)",
                        [$idpasien, $identitasVal]
                    );
                }

                if (!$insKat) {
                    $err = pg_last_error($conn);
                    pg_query($conn, "ROLLBACK");
                    $errorMsg = "Gagal menyimpan nomor identitas / kategori: " . htmlspecialchars($err);
                } else {
                    pg_query($conn, "COMMIT");
                    header("Location: index.php?status=edit_sukses");
                    exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Edit Pasien - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Edit Data Pasien (ID #<?= htmlspecialchars((string)$idpasien) ?>)</h3>
            <a href="index.php" class="btn btn-secondary">Kembali ke Daftar Pasien</a>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger"><?= $errorMsg ?></div>
        <?php endif; ?>

        <div class="card p-4 shadow-sm">
            <form method="POST" class="row g-3">
                <input type="hidden" name="idpasien" value="<?= htmlspecialchars((string)$idpasien) ?>">

                <div class="col-md-6">
                    <label class="form-label">Nama Pasien</label>
                    <input
                        type="text"
                        name="nama"
                        class="form-control"
                        value="<?= htmlspecialchars($namaVal) ?>"
                        required
                    >
                </div>

                <div class="col-md-6">
                    <label class="form-label">Jenis Kelamin</label>
                    <select name="jeniskelamin" class="form-select" required>
                        <option value="L" <?= $jkVal === 'L' ? 'selected' : '' ?>>Laki-laki (L)</option>
                        <option value="P" <?= $jkVal === 'P' ? 'selected' : '' ?>>Perempuan (P)</option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Kategori Pasien</label>
                    <select name="kategori" id="kategoriSelect" class="form-select" required>
                        <option value="mahasiswa" <?= $kategoriVal === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa IPB (NIM - 11 digit)</option>
                        <option value="pegawai" <?= $kategoriVal === 'pegawai' ? 'selected' : '' ?>>Pegawai IPB (NIP - 18 digit)</option>
                        <option value="umum" <?= $kategoriVal === 'umum' ? 'selected' : '' ?>>Masyarakat Umum (NIK - 16 digit)</option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" id="labelIdentitas">Nomor Identitas (NIM / NIP / NIK)</label>
                    <input
                        type="text"
                        name="no_identitas"
                        id="inputIdentitas"
                        class="form-control"
                        value="<?= htmlspecialchars($identitasVal) ?>"
                        required
                    >
                    <div class="form-text" id="hintIdentitas"></div>
                </div>

                <div class="col-12 mt-3">
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    <a href="index.php" class="btn btn-outline-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        const selectKat = document.getElementById('kategoriSelect');
        const inputId = document.getElementById('inputIdentitas');
        const hintId = document.getElementById('hintIdentitas');
        const labelId = document.getElementById('labelIdentitas');

        function sinkronInfoIdentitas() {
            const kat = selectKat.value;
            if (kat === 'mahasiswa') {
                labelId.textContent = 'NIM Mahasiswa IPB';
                inputId.maxLength = 11;
                hintId.textContent = 'Wajib tepat 11 karakter (contoh: M0403251192).';
            } else if (kat === 'pegawai') {
                labelId.textContent = 'NIP Pegawai IPB';
                inputId.maxLength = 18;
                hintId.textContent = 'Wajib tepat 18 karakter.';
            } else {
                labelId.textContent = 'NIK Masyarakat Umum';
                inputId.maxLength = 16;
                hintId.textContent = 'Wajib tepat 16 karakter.';
            }
        }

        selectKat.addEventListener('change', sinkronInfoIdentitas);
        sinkronInfoIdentitas();
    </script>
</body>
</html>