<?php $halaman = basename($_SERVER['PHP_SELF']); ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-success mb-4 shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">Klinik Pratama IPB</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navKlinik">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navKlinik">
            <div class="navbar-nav">
                <a class="nav-link <?= ($halaman == 'index.php' || $halaman == 'tambah_pasien.php') ? 'active fw-bold' : '' ?>" href="index.php">Pasien</a>
                <a class="nav-link <?= ($halaman == 'pendaftaran.php') ? 'active fw-bold' : '' ?>" href="pendaftaran.php">Pendaftaran Poli</a>
                <a class="nav-link <?= ($halaman == 'rekam_medis.php') ? 'active fw-bold' : '' ?>" href="rekam_medis.php">Rekam Medis</a>
                <a class="nav-link <?= ($halaman == 'resep_lab.php') ? 'active fw-bold' : '' ?>" href="resep_lab.php">Farmasi & Lab</a>
                <a class="nav-link <?= ($halaman == 'tagihan.php') ? 'active fw-bold' : '' ?>" href="tagihan.php">Kasir & Tagihan</a>
            </div>
        </div>
    </div>
</nav>