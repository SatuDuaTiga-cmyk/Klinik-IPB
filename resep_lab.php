<?php
require_once 'db.php';

$pesanObat = '';
$tipePesanObat = 'success';

$pesanResep = '';
$tipePesanResep = 'success';

$pesanLab = '';
$tipePesanLab = 'success';

// Deteksi nama kolom tabel obat
$sampleRes = @pg_query($conn, "SELECT * FROM obat LIMIT 1");
$columnsObat = [];
if ($sampleRes) {
    $sampleRow = pg_fetch_assoc($sampleRes) ?: [];
    $columnsObat = array_keys($sampleRow);
}
if (empty($columnsObat)) {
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
}

$colIdObat = null;
foreach (['idobat', 'id_obat', 'kodeobat', 'kode_obat', 'id'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colIdObat = $cand;
        break;
    }
}
if ($colIdObat === null && !empty($columnsObat)) {
    $colIdObat = $columnsObat[0];
}

$colHargaObat = null;
foreach (['hargasatuan', 'harga_satuan', 'harga', 'tarif'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colHargaObat = $cand;
        break;
    }
}

$colNamaObat = null;
foreach (['namaobat', 'nama_obat', 'nama'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colNamaObat = $cand;
        break;
    }
}

$colStokObat = null;
foreach (['stok', 'jumlah_stok', 'qty'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colStokObat = $cand;
        break;
    }
}

$colSatuanObat = null;
foreach (['satuan', 'unit'] as $cand) {
    if (in_array($cand, $columnsObat, true)) {
        $colSatuanObat = $cand;
        break;
    }
}

$idIsInt = false;
if ($colIdObat !== null) {
    $typeRes = @pg_query_params($conn, "
        SELECT data_type
        FROM information_schema.columns
        WHERE table_schema = 'klinik_ipb' AND table_name = 'obat' AND column_name = $1
    ", [$colIdObat]);
    if ($typeRes && ($tRow = pg_fetch_assoc($typeRes))) {
        $dt = strtolower((string)$tRow['data_type']);
        $idIsInt = in_array($dt, ['integer', 'bigint', 'smallint', 'numeric', 'decimal'], true);
    }
}

// Helper deteksi kolom & sinkronisasi sequence untuk resep, detail_resep, dan hasil_lab
function ambilKolomTabel($conn, $namaTabel) {
    $cols = [];
    $res = @pg_query_params($conn, "
        SELECT column_name
        FROM information_schema.columns
        WHERE table_schema = 'klinik_ipb' AND table_name = $1
        ORDER BY ordinal_position
    ", [$namaTabel]);
    if ($res) {
        while ($r = pg_fetch_assoc($res)) {
            $cols[] = $r['column_name'];
        }
    }
    if (empty($cols)) {
        $sRes = @pg_query($conn, "SELECT * FROM {$namaTabel} LIMIT 1");
        if ($sRes) {
            $sRow = pg_fetch_assoc($sRes) ?: [];
            $cols = array_keys($sRow);
        }
    }
    return $cols;
}

function cariKolom(array $cols, array $kandidat, $fallbackPertama = false) {
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return ($fallbackPertama && !empty($cols)) ? $cols[0] : null;
}

function sinkronSeq($conn, $namaTabel, $namaKolom) {
    if ($namaTabel === null || $namaKolom === null) {
        return;
    }
    @pg_query($conn, "
        SELECT setval(
            pg_get_serial_sequence('klinik_ipb.{$namaTabel}', '{$namaKolom}'),
            COALESCE((SELECT MAX({$namaKolom}) FROM klinik_ipb.{$namaTabel}), 1),
            true
        )
    ");
}

$colsResep       = ambilKolomTabel($conn, 'resep');
$colIdResep      = cariKolom($colsResep, ['idresep', 'id_resep', 'id'], true);
$colRmResep      = cariKolom($colsResep, ['idrekammedis', 'id_rekam_medis']);
$colTglResep     = cariKolom($colsResep, ['tanggalresep', 'tanggal_resep', 'tanggal']);

$colsDetail      = ambilKolomTabel($conn, 'detail_resep');
$colIdDetail     = cariKolom($colsDetail, ['iddetailresep', 'id_detail_resep', 'iddetail', 'id']);
$colResepDetail  = cariKolom($colsDetail, ['idresep', 'id_resep']);
$colObatDetail   = cariKolom($colsDetail, ['idobat', 'id_obat']);
$colJmlDetail    = cariKolom($colsDetail, ['jumlah', 'qty', 'jumlahobat', 'jumlah_obat']);
$colAturanDetail = cariKolom($colsDetail, ['aturanpakai', 'aturan_pakai', 'dosis', 'instruksi']);

$colsLab         = ambilKolomTabel($conn, 'hasil_lab');
$colIdLab        = cariKolom($colsLab, ['idhasillab', 'id_hasil_lab', 'idlab', 'id_lab', 'id'], true);
$colRmLab        = cariKolom($colsLab, ['idrekammedis', 'id_rekam_medis']);
$colJenisLab     = cariKolom($colsLab, ['jenispemeriksaan', 'jenis_pemeriksaan', 'namapemeriksaan', 'nama_pemeriksaan', 'jenis']);
$colHasilLab     = cariKolom($colsLab, ['hasil', 'nilaiterukur', 'nilai_terukur', 'nilai']);
$colKetLab       = cariKolom($colsLab, ['keterangan', 'status', 'catatan']);
$colTglLab       = cariKolom($colsLab, ['tanggalpemeriksaan', 'tanggal_pemeriksaan', 'tanggal']);

// Proses POST obat: tambah, update, atau hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $colIdObat !== null && $colHargaObat !== null) {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah_obat' && $colNamaObat !== null) {
        $idInput   = trim($_POST['id_obat'] ?? '');
        $namaBaru  = trim($_POST['nama_obat'] ?? '');
        $hargaRaw  = str_replace(',', '.', trim($_POST['harga_baru'] ?? ''));
        $stokRaw   = trim($_POST['stok'] ?? '0');
        $satuanVal = trim($_POST['satuan'] ?? '');

        if ($namaBaru === '' || $hargaRaw === '' || !is_numeric($hargaRaw) || (float)$hargaRaw < 0) {
            $pesanObat = "Nama obat dan harga wajib diisi dengan nilai valid.";
            $tipePesanObat = 'danger';
        } elseif ($idIsInt && $idInput !== '' && !ctype_digit($idInput)) {
            $pesanObat = "ID obat harus berupa angka bulat.";
            $tipePesanObat = 'danger';
        } elseif (!$idIsInt && $idInput === '') {
            $pesanObat = "ID / Kode obat wajib diisi.";
            $tipePesanObat = 'danger';
        } else {
            pg_query($conn, "BEGIN");

            if ($idIsInt && $idInput === '') {
                @pg_query($conn, "
                    SELECT setval(
                        pg_get_serial_sequence('klinik_ipb.obat', '{$colIdObat}'),
                        COALESCE((SELECT MAX({$colIdObat}) FROM klinik_ipb.obat), 1),
                        true
                    )
                ");
            }

            $colsIns = [];
            $valsIns = [];
            $paramsIns = [];

            if ($idInput !== '') {
                $colsIns[] = $colIdObat;
                $paramsIns[] = $idIsInt ? (int)$idInput : $idInput;
                $valsIns[] = '$' . count($paramsIns);
            }

            $colsIns[] = $colNamaObat;
            $paramsIns[] = $namaBaru;
            $valsIns[] = '$' . count($paramsIns);

            $colsIns[] = $colHargaObat;
            $paramsIns[] = (float)$hargaRaw;
            $valsIns[] = '$' . count($paramsIns);

            $validIns = true;
            if ($colStokObat !== null && $stokRaw !== '') {
                if (!is_numeric($stokRaw) || (int)$stokRaw < 0) {
                    $validIns = false;
                    $pesanObat = "Stok obat tidak valid.";
                    $tipePesanObat = 'danger';
                } else {
                    $colsIns[] = $colStokObat;
                    $paramsIns[] = (int)$stokRaw;
                    $valsIns[] = '$' . count($paramsIns);
                }
            }

            if ($validIns && $colSatuanObat !== null && $satuanVal !== '') {
                $colsIns[] = $colSatuanObat;
                $paramsIns[] = $satuanVal;
                $valsIns[] = '$' . count($paramsIns);
            }

            if (!$validIns) {
                pg_query($conn, "ROLLBACK");
            } else {
                $sqlIns = "INSERT INTO obat (" . implode(', ', $colsIns) . ") VALUES (" . implode(', ', $valsIns) . ")";
                $resIns = @pg_query_params($conn, $sqlIns, $paramsIns);
                if ($resIns) {
                    if ($idIsInt) {
                        @pg_query($conn, "
                            SELECT setval(
                                pg_get_serial_sequence('klinik_ipb.obat', '{$colIdObat}'),
                                COALESCE((SELECT MAX({$colIdObat}) FROM klinik_ipb.obat), 1),
                                true
                            )
                        ");
                    }
                    pg_query($conn, "COMMIT");
                    header("Location: resep_lab.php?obat_sukses=tambah");
                    exit;
                } else {
                    $err = pg_last_error($conn);
                    pg_query($conn, "ROLLBACK");
                    $pesanObat = "Gagal menambah obat: " . htmlspecialchars($err);
                    $tipePesanObat = 'danger';
                }
            }
        }
    } elseif ($aksi === 'update_obat') {
        $idObat       = trim($_POST['idobat'] ?? '');
        $namaBaru     = trim($_POST['nama_obat'] ?? '');
        $hargaBaruRaw = str_replace(',', '.', trim($_POST['harga_baru'] ?? ''));
        $stokRaw      = trim($_POST['stok'] ?? '');
        $satuanVal    = trim($_POST['satuan'] ?? '');

        if ($idObat === '' || $hargaBaruRaw === '' || !is_numeric($hargaBaruRaw) || (float)$hargaBaruRaw < 0) {
            $pesanObat = "Input harga obat tidak valid.";
            $tipePesanObat = 'danger';
        } elseif ($colNamaObat !== null && $namaBaru === '') {
            $pesanObat = "Nama obat wajib diisi.";
            $tipePesanObat = 'danger';
        } else {
            $idParam = ($idIsInt && ctype_digit($idObat)) ? (int)$idObat : $idObat;
            $sets = ["{$colHargaObat} = $1"];
            $paramsUpd = [(float)$hargaBaruRaw];
            $validUpd = true;

            if ($colNamaObat !== null) {
                $paramsUpd[] = $namaBaru;
                $sets[] = "{$colNamaObat} = $" . count($paramsUpd);
            }

            if ($colStokObat !== null && $stokRaw !== '') {
                if (!is_numeric($stokRaw) || (int)$stokRaw < 0) {
                    $validUpd = false;
                    $pesanObat = "Stok obat tidak valid.";
                    $tipePesanObat = 'danger';
                } else {
                    $paramsUpd[] = (int)$stokRaw;
                    $sets[] = "{$colStokObat} = $" . count($paramsUpd);
                }
            }

            if ($validUpd && $colSatuanObat !== null) {
                $paramsUpd[] = $satuanVal;
                $sets[] = "{$colSatuanObat} = $" . count($paramsUpd);
            }

            if ($validUpd) {
                $paramsUpd[] = $idParam;
                $whereParam = '$' . count($paramsUpd);
                $sqlUpdObat = "UPDATE obat SET " . implode(', ', $sets) . " WHERE {$colIdObat} = {$whereParam}";
                $resUpdObat = @pg_query_params($conn, $sqlUpdObat, $paramsUpd);

                if ($resUpdObat) {
                    header("Location: resep_lab.php?obat_sukses=1");
                    exit;
                } else {
                    $pesanObat = "Gagal mengubah data obat: " . htmlspecialchars(pg_last_error($conn));
                    $tipePesanObat = 'danger';
                }
            }
        }
    } elseif ($aksi === 'hapus_obat') {
        $idObat = trim($_POST['idobat'] ?? '');

        if ($idObat === '') {
            $pesanObat = "ID obat tidak valid untuk dihapus.";
            $tipePesanObat = 'danger';
        } else {
            $idParam = ($idIsInt && ctype_digit($idObat)) ? (int)$idObat : $idObat;
            pg_query($conn, "BEGIN");

            $delDetail = @pg_query_params($conn, "DELETE FROM detail_resep WHERE idobat = $1", [$idParam]);
            if (!$delDetail) {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $pesanObat = "Gagal menghapus rincian resep terkait obat: " . htmlspecialchars($err);
                $tipePesanObat = 'danger';
            } else {
                $delObat = @pg_query_params($conn, "DELETE FROM obat WHERE {$colIdObat} = $1", [$idParam]);
                if (!$delObat) {
                    $err = pg_last_error($conn);
                    pg_query($conn, "ROLLBACK");
                    $pesanObat = "Gagal menghapus obat: " . htmlspecialchars($err);
                    $tipePesanObat = 'danger';
                } else {
                    if ($idIsInt) {
                        @pg_query($conn, "
                            SELECT setval(
                                pg_get_serial_sequence('klinik_ipb.obat', '{$colIdObat}'),
                                COALESCE((SELECT MAX({$colIdObat}) FROM klinik_ipb.obat), 1),
                                true
                            )
                        ");
                    }
                    pg_query($conn, "COMMIT");
                    header("Location: resep_lab.php?obat_sukses=hapus");
                    exit;
                }
            }
        }
    }
}

// Proses POST resep & hasil lab: tambah, edit/simpan, atau hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah_resep') {
        $idRmInp  = trim($_POST['idrekammedis'] ?? '');
        $idObatInp = trim($_POST['idobat'] ?? '');
        $jmlInp   = trim($_POST['jumlah'] ?? '1');
        $atrInp   = trim($_POST['aturanpakai'] ?? '');

        if ($idRmInp === '' || !ctype_digit($idRmInp)) {
            $pesanResep = "Rekam medis wajib dipilih.";
            $tipePesanResep = 'danger';
        } elseif ($colObatDetail !== null && $idObatInp === '') {
            $pesanResep = "Obat wajib dipilih.";
            $tipePesanResep = 'danger';
        } elseif ($colJmlDetail !== null && (!is_numeric($jmlInp) || (int)$jmlInp <= 0)) {
            $pesanResep = "Jumlah obat harus lebih dari 0.";
            $tipePesanResep = 'danger';
        } else {
            pg_query($conn, "BEGIN");
            sinkronSeq($conn, 'resep', $colIdResep);

            $rCols = [];
            $rVals = [];
            $rParams = [];

            if ($colRmResep !== null) {
                $rCols[] = $colRmResep;
                $rParams[] = (int)$idRmInp;
                $rVals[] = '$' . count($rParams);
            }
            if ($colTglResep !== null) {
                $rCols[] = $colTglResep;
                $rVals[] = 'CURRENT_DATE';
            }

            $sqlInsR = "INSERT INTO resep (" . implode(', ', $rCols) . ") VALUES (" . implode(', ', $rVals) . ") RETURNING {$colIdResep}";
            $resInsR = @pg_query_params($conn, $sqlInsR, $rParams);
            if (!$resInsR || !($rowR = pg_fetch_assoc($resInsR))) {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $pesanResep = "Gagal membuat resep: " . htmlspecialchars($err);
                $tipePesanResep = 'danger';
            } else {
                $idResepBaru = (int)$rowR[$colIdResep];
                sinkronSeq($conn, 'resep', $colIdResep);

                $dCols = [];
                $dVals = [];
                $dParams = [];

                if ($colIdDetail !== null) {
                    sinkronSeq($conn, 'detail_resep', $colIdDetail);
                }
                if ($colResepDetail !== null) {
                    $dCols[] = $colResepDetail;
                    $dParams[] = $idResepBaru;
                    $dVals[] = '$' . count($dParams);
                }
                if ($colObatDetail !== null) {
                    $dCols[] = $colObatDetail;
                    $dParams[] = ($idIsInt && ctype_digit($idObatInp)) ? (int)$idObatInp : $idObatInp;
                    $dVals[] = '$' . count($dParams);
                }
                if ($colJmlDetail !== null) {
                    $dCols[] = $colJmlDetail;
                    $dParams[] = (int)$jmlInp;
                    $dVals[] = '$' . count($dParams);
                }
                if ($colAturanDetail !== null) {
                    $dCols[] = $colAturanDetail;
                    $dParams[] = $atrInp !== '' ? $atrInp : '-';
                    $dVals[] = '$' . count($dParams);
                }

                $sqlInsD = "INSERT INTO detail_resep (" . implode(', ', $dCols) . ") VALUES (" . implode(', ', $dVals) . ")";
                if (@pg_query_params($conn, $sqlInsD, $dParams)) {
                    if ($colIdDetail !== null) {
                        sinkronSeq($conn, 'detail_resep', $colIdDetail);
                    }
                    pg_query($conn, "COMMIT");
                    header("Location: resep_lab.php?resep_sukses=tambah");
                    exit;
                } else {
                    $err = pg_last_error($conn);
                    pg_query($conn, "ROLLBACK");
                    $pesanResep = "Gagal menyimpan rincian resep: " . htmlspecialchars($err);
                    $tipePesanResep = 'danger';
                }
            }
        }
    } elseif ($aksi === 'update_resep') {
        $idResepInp  = trim($_POST['idresep'] ?? '');
        $idDetailInp = trim($_POST['iddetailresep'] ?? '');
        $idObatInp   = trim($_POST['idobat'] ?? '');
        $jmlInp      = trim($_POST['jumlah'] ?? '');
        $atrInp      = trim($_POST['aturanpakai'] ?? '');

        if ($idResepInp === '' || !ctype_digit($idResepInp)) {
            $pesanResep = "ID resep tidak valid.";
            $tipePesanResep = 'danger';
        } elseif ($colJmlDetail !== null && ($jmlInp === '' || !is_numeric($jmlInp) || (int)$jmlInp <= 0)) {
            $pesanResep = "Jumlah obat harus lebih dari 0.";
            $tipePesanResep = 'danger';
        } else {
            $sets = [];
            $params = [];

            if ($colObatDetail !== null && $idObatInp !== '') {
                $params[] = ($idIsInt && ctype_digit($idObatInp)) ? (int)$idObatInp : $idObatInp;
                $sets[] = "{$colObatDetail} = $" . count($params);
            }
            if ($colJmlDetail !== null) {
                $params[] = (int)$jmlInp;
                $sets[] = "{$colJmlDetail} = $" . count($params);
            }
            if ($colAturanDetail !== null) {
                $params[] = $atrInp;
                $sets[] = "{$colAturanDetail} = $" . count($params);
            }

            if (!empty($sets)) {
                if ($colIdDetail !== null && $idDetailInp !== '' && ctype_digit($idDetailInp)) {
                    $params[] = (int)$idDetailInp;
                    $sqlUpdR = "UPDATE detail_resep SET " . implode(', ', $sets) . " WHERE {$colIdDetail} = $" . count($params);
                } elseif ($colResepDetail !== null) {
                    $params[] = (int)$idResepInp;
                    $sqlUpdR = "UPDATE detail_resep SET " . implode(', ', $sets) . " WHERE {$colResepDetail} = $" . count($params);
                } else {
                    $sqlUpdR = '';
                }

                if ($sqlUpdR !== '' && @pg_query_params($conn, $sqlUpdR, $params)) {
                    header("Location: resep_lab.php?resep_sukses=update");
                    exit;
                } else {
                    $pesanResep = "Gagal mengubah data resep: " . htmlspecialchars(pg_last_error($conn));
                    $tipePesanResep = 'danger';
                }
            }
        }
    } elseif ($aksi === 'hapus_resep') {
        $idResepInp  = trim($_POST['idresep'] ?? '');
        $idDetailInp = trim($_POST['iddetailresep'] ?? '');

        if ($idResepInp === '' || !ctype_digit($idResepInp)) {
            $pesanResep = "ID resep tidak valid untuk dihapus.";
            $tipePesanResep = 'danger';
        } else {
            pg_query($conn, "BEGIN");
            $ok = true;

            if ($colIdDetail !== null && $idDetailInp !== '' && ctype_digit($idDetailInp)) {
                if (!@pg_query_params($conn, "DELETE FROM detail_resep WHERE {$colIdDetail} = $1", [(int)$idDetailInp])) {
                    $ok = false;
                    $pesanResep = "Gagal menghapus rincian resep: " . htmlspecialchars(pg_last_error($conn));
                    $tipePesanResep = 'danger';
                }
                if ($ok && $colResepDetail !== null) {
                    $cekSisa = @pg_query_params($conn, "SELECT COUNT(*) AS jml FROM detail_resep WHERE {$colResepDetail} = $1", [(int)$idResepInp]);
                    $sisa = $cekSisa ? pg_fetch_assoc($cekSisa) : null;
                    if ($sisa && (int)$sisa['jml'] === 0) {
                        @pg_query_params($conn, "DELETE FROM resep WHERE {$colIdResep} = $1", [(int)$idResepInp]);
                    }
                }
            } else {
                if ($colResepDetail !== null) {
                    if (!@pg_query_params($conn, "DELETE FROM detail_resep WHERE {$colResepDetail} = $1", [(int)$idResepInp])) {
                        $ok = false;
                        $pesanResep = "Gagal menghapus rincian resep: " . htmlspecialchars(pg_last_error($conn));
                        $tipePesanResep = 'danger';
                    }
                }
                if ($ok && !@pg_query_params($conn, "DELETE FROM resep WHERE {$colIdResep} = $1", [(int)$idResepInp])) {
                    $ok = false;
                    $pesanResep = "Gagal menghapus resep: " . htmlspecialchars(pg_last_error($conn));
                    $tipePesanResep = 'danger';
                }
            }

            if ($ok) {
                if ($colIdDetail !== null) {
                    sinkronSeq($conn, 'detail_resep', $colIdDetail);
                }
                sinkronSeq($conn, 'resep', $colIdResep);
                pg_query($conn, "COMMIT");
                header("Location: resep_lab.php?resep_sukses=hapus");
                exit;
            } else {
                pg_query($conn, "ROLLBACK");
            }
        }
    } elseif ($aksi === 'tambah_lab') {
        $idRmLabInp  = trim($_POST['idrekammedis'] ?? '');
        $jenisLabInp = trim($_POST['jenis_pemeriksaan'] ?? '');
        $hasilLabInp = trim($_POST['hasil_lab'] ?? '');
        $ketLabInp   = trim($_POST['ket_lab'] ?? '');

        if ($idRmLabInp === '' || !ctype_digit($idRmLabInp) || $jenisLabInp === '' || $hasilLabInp === '') {
            $pesanLab = "Rekam medis, jenis pemeriksaan, dan hasil lab wajib diisi.";
            $tipePesanLab = 'danger';
        } else {
            pg_query($conn, "BEGIN");
            sinkronSeq($conn, 'hasil_lab', $colIdLab);

            $lCols = [];
            $lVals = [];
            $lParams = [];

            if ($colRmLab !== null) {
                $lCols[] = $colRmLab;
                $lParams[] = (int)$idRmLabInp;
                $lVals[] = '$' . count($lParams);
            }
            if ($colJenisLab !== null) {
                $lCols[] = $colJenisLab;
                $lParams[] = $jenisLabInp;
                $lVals[] = '$' . count($lParams);
            }
            if ($colHasilLab !== null) {
                $lCols[] = $colHasilLab;
                $lParams[] = $hasilLabInp;
                $lVals[] = '$' . count($lParams);
            }
            if ($colKetLab !== null) {
                $lCols[] = $colKetLab;
                $lParams[] = $ketLabInp !== '' ? $ketLabInp : '-';
                $lVals[] = '$' . count($lParams);
            }
            if ($colTglLab !== null) {
                $lCols[] = $colTglLab;
                $lVals[] = 'CURRENT_DATE';
            }

            $sqlInsL = "INSERT INTO hasil_lab (" . implode(', ', $lCols) . ") VALUES (" . implode(', ', $lVals) . ")";
            if (@pg_query_params($conn, $sqlInsL, $lParams)) {
                sinkronSeq($conn, 'hasil_lab', $colIdLab);
                pg_query($conn, "COMMIT");
                header("Location: resep_lab.php?lab_sukses=tambah");
                exit;
            } else {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $pesanLab = "Gagal menambah hasil lab: " . htmlspecialchars($err);
                $tipePesanLab = 'danger';
            }
        }
    } elseif ($aksi === 'update_lab') {
        $idLabInp    = trim($_POST['idlab'] ?? '');
        $jenisLabInp = trim($_POST['jenis_pemeriksaan'] ?? '');
        $hasilLabInp = trim($_POST['hasil_lab'] ?? '');
        $ketLabInp   = trim($_POST['ket_lab'] ?? '');

        if ($idLabInp === '' || !ctype_digit($idLabInp) || $jenisLabInp === '' || $hasilLabInp === '') {
            $pesanLab = "Data perubahan hasil lab tidak valid.";
            $tipePesanLab = 'danger';
        } else {
            $sets = [];
            $params = [];

            if ($colJenisLab !== null) {
                $params[] = $jenisLabInp;
                $sets[] = "{$colJenisLab} = $" . count($params);
            }
            if ($colHasilLab !== null) {
                $params[] = $hasilLabInp;
                $sets[] = "{$colHasilLab} = $" . count($params);
            }
            if ($colKetLab !== null) {
                $params[] = $ketLabInp;
                $sets[] = "{$colKetLab} = $" . count($params);
            }

            if (!empty($sets)) {
                $params[] = (int)$idLabInp;
                $sqlUpdL = "UPDATE hasil_lab SET " . implode(', ', $sets) . " WHERE {$colIdLab} = $" . count($params);
                if (@pg_query_params($conn, $sqlUpdL, $params)) {
                    header("Location: resep_lab.php?lab_sukses=update");
                    exit;
                } else {
                    $pesanLab = "Gagal mengubah hasil lab: " . htmlspecialchars(pg_last_error($conn));
                    $tipePesanLab = 'danger';
                }
            }
        }
    } elseif ($aksi === 'hapus_lab') {
        $idLabInp = trim($_POST['idlab'] ?? '');
        if ($idLabInp === '' || !ctype_digit($idLabInp)) {
            $pesanLab = "ID hasil lab tidak valid untuk dihapus.";
            $tipePesanLab = 'danger';
        } else {
            pg_query($conn, "BEGIN");
            if (@pg_query_params($conn, "DELETE FROM hasil_lab WHERE {$colIdLab} = $1", [(int)$idLabInp])) {
                sinkronSeq($conn, 'hasil_lab', $colIdLab);
                pg_query($conn, "COMMIT");
                header("Location: resep_lab.php?lab_sukses=hapus");
                exit;
            } else {
                $err = pg_last_error($conn);
                pg_query($conn, "ROLLBACK");
                $pesanLab = "Gagal menghapus hasil lab: " . htmlspecialchars($err);
                $tipePesanLab = 'danger';
            }
        }
    }
}

// Ambil data obat
$listObat = @pg_query($conn, "SELECT * FROM obat ORDER BY 1 ASC");
$rowsObat = [];
if ($listObat) {
    while ($r = pg_fetch_assoc($listObat)) {
        $rowsObat[] = $r;
    }
}

// Ambil daftar rekam medis untuk pilihan tambah resep / hasil lab
$listRm = @pg_query($conn, "
    SELECT rm.idrekammedis, rm.diagnosis, p.nama AS namapasien
    FROM rekam_medis rm
    JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
    JOIN pasien p ON d.idpasien = p.idpasien
    ORDER BY rm.idrekammedis DESC
");
$rowsRm = [];
if ($listRm) {
    while ($rmRow = pg_fetch_assoc($listRm)) {
        $rowsRm[] = $rmRow;
    }
}

// Ambil data resep + detail resep + obat
$queryResep = "
    SELECT 
        r.*,
        dr.*,
        o.*,
        p.nama AS namapasien,
        rm.diagnosis
    FROM resep r
    JOIN rekam_medis rm ON r.idrekammedis = rm.idrekammedis
    JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
    JOIN pasien p ON d.idpasien = p.idpasien
    LEFT JOIN detail_resep dr ON dr.idresep = r.idresep
    LEFT JOIN obat o ON dr.idobat = o.idobat
    ORDER BY r.idresep DESC
";
$resResep = @pg_query($conn, $queryResep);
if (!$resResep) {
    $resResep = @pg_query($conn, "SELECT * FROM resep ORDER BY 1 DESC");
}

// Ambil data hasil lab
$resLab = @pg_query($conn, "
    SELECT 
        hl.*,
        p.nama AS namapasien,
        rm.diagnosis
    FROM hasil_lab hl
    JOIN rekam_medis rm ON hl.idrekammedis = rm.idrekammedis
    JOIN pendaftaran d ON rm.idpendaftaran = d.idpendaftaran
    JOIN pasien p ON d.idpasien = p.idpasien
    ORDER BY 1 DESC
");
if (!$resLab) {
    $resLab = @pg_query($conn, "SELECT * FROM hasil_lab ORDER BY 1 DESC");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Farmasi & Lab - Klinik Pratama IPB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'navbar.php'; ?>

    <div class="container pb-5">
        <h3 class="mb-4">Farmasi (Resep Obat & Harga Obat) & Laboratorium</h3>

        <?php if (isset($_GET['obat_sukses'])): ?>
            <?php if ($_GET['obat_sukses'] === 'tambah'): ?>
                <div class="alert alert-success">Obat baru berhasil ditambahkan.</div>
            <?php elseif ($_GET['obat_sukses'] === 'hapus'): ?>
                <div class="alert alert-success">Data obat berhasil dihapus.</div>
            <?php else: ?>
                <div class="alert alert-success">Data obat berhasil diperbarui.</div>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($pesanObat !== ''): ?>
            <div class="alert alert-<?= $tipePesanObat ?>"><?= $pesanObat ?></div>
        <?php endif; ?>

        <!-- Bagian Kelola, Tambah, Update & Hapus Obat -->
        <div class="card p-4 shadow-sm mb-4">
            <h5 class="mb-3">Kelola & Sesuaikan Harga Obat</h5>

            <?php if ($colNamaObat !== null && $colHargaObat !== null && $colIdObat !== null): ?>
                <form method="POST" class="row g-2 align-items-end mb-4">
                    <input type="hidden" name="aksi" value="tambah_obat">

                    <?php if (!$idIsInt): ?>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">ID / Kode Obat</label>
                            <input type="text" name="id_obat" class="form-control form-control-sm" required>
                        </div>
                    <?php endif; ?>

                    <div class="<?= $idIsInt ? 'col-md-4' : 'col-md-3' ?>">
                        <label class="form-label small mb-1">Nama Obat Baru</label>
                        <input type="text" name="nama_obat" class="form-control form-control-sm" placeholder="Contoh: Paracetamol 500mg" required>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small mb-1">Harga Satuan (Rp)</label>
                        <input type="number" step="any" min="0" name="harga_baru" class="form-control form-control-sm" placeholder="10000" required>
                    </div>

                    <?php if ($colStokObat !== null): ?>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Stok</label>
                            <input type="number" min="0" name="stok" class="form-control form-control-sm" value="0">
                        </div>
                    <?php endif; ?>

                    <?php if ($colSatuanObat !== null): ?>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Satuan</label>
                            <input type="text" name="satuan" class="form-control form-control-sm" placeholder="Tablet / Strip">
                        </div>
                    <?php endif; ?>

                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sm btn-success w-100">+ Tambah Obat</button>
                    </div>
                </form>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table table-bordered table-striped mb-0 align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Nama Obat</th>
                            <th>Harga Saat Ini</th>
                            <?php if ($colStokObat !== null): ?>
                                <th>Stok</th>
                            <?php endif; ?>
                            <?php if ($colSatuanObat !== null): ?>
                                <th>Satuan</th>
                            <?php endif; ?>
                            <th>Sesuaikan Harga & Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rowsObat as $o): ?>
                            <?php
                            $idVal = ($colIdObat !== null && isset($o[$colIdObat])) ? $o[$colIdObat] : '-';
                            $namaVal = ($colNamaObat !== null && isset($o[$colNamaObat])) ? $o[$colNamaObat] : '-';
                            $hargaVal = ($colHargaObat !== null && isset($o[$colHargaObat])) ? $o[$colHargaObat] : null;
                            $stokVal = ($colStokObat !== null && isset($o[$colStokObat])) ? (string)$o[$colStokObat] : '0';
                            $satuanVal = ($colSatuanObat !== null && isset($o[$colSatuanObat])) ? (string)$o[$colSatuanObat] : '';
                            $formId = 'form-obat-' . preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$idVal);
                            ?>
                            <tr>
                                <td><?= htmlspecialchars((string)$idVal) ?></td>
                                <td>
                                    <?php if ($colNamaObat !== null && $colIdObat !== null): ?>
                                        <input
                                            type="text"
                                            name="nama_obat"
                                            form="<?= $formId ?>"
                                            class="form-control form-control-sm"
                                            value="<?= htmlspecialchars((string)$namaVal) ?>"
                                            required
                                        >
                                    <?php else: ?>
                                        <?= htmlspecialchars((string)$namaVal) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= ($hargaVal !== null && $hargaVal !== '') ? 'Rp ' . number_format((float)$hargaVal, 0, ',', '.') : '-' ?></td>
                                <?php if ($colStokObat !== null): ?>
                                    <td>
                                        <input
                                            type="number"
                                            min="0"
                                            name="stok"
                                            form="<?= $formId ?>"
                                            class="form-control form-control-sm"
                                            style="width: 90px;"
                                            value="<?= htmlspecialchars($stokVal) ?>"
                                        >
                                    </td>
                                <?php endif; ?>
                                <?php if ($colSatuanObat !== null): ?>
                                    <td>
                                        <input
                                            type="text"
                                            name="satuan"
                                            form="<?= $formId ?>"
                                            class="form-control form-control-sm"
                                            style="width: 110px;"
                                            value="<?= htmlspecialchars($satuanVal) ?>"
                                            placeholder="Satuan"
                                        >
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <?php if ($colHargaObat !== null && $colIdObat !== null): ?>
                                        <div class="d-flex gap-2 align-items-center flex-wrap">
                                            <form id="<?= $formId ?>" method="POST" class="d-flex gap-2 align-items-center m-0">
                                                <input type="hidden" name="aksi" value="update_obat">
                                                <input type="hidden" name="idobat" value="<?= htmlspecialchars((string)$idVal) ?>">
                                                <input
                                                    type="number"
                                                    step="any"
                                                    min="0"
                                                    name="harga_baru"
                                                    class="form-control form-control-sm"
                                                    style="width: 150px;"
                                                    value="<?= htmlspecialchars((string)($hargaVal ?? 0)) ?>"
                                                    required
                                                >
                                                <button type="submit" class="btn btn-sm btn-primary">Simpan Harga</button>
                                            </form>
                                            <form method="POST" class="m-0" onsubmit="return confirm('Yakin ingin menghapus obat <?= htmlspecialchars(addslashes((string)$namaVal)) ?>?');">
                                                <input type="hidden" name="aksi" value="hapus_obat">
                                                <input type="hidden" name="idobat" value="<?= htmlspecialchars((string)$idVal) ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bagian Resep Obat (Tambah, Edit & Hapus) -->
        <div class="card p-4 shadow-sm mb-4">
            <h5 class="mb-3">Daftar Resep & Rincian Obat</h5>

            <?php if (isset($_GET['resep_sukses'])): ?>
                <?php if ($_GET['resep_sukses'] === 'tambah'): ?>
                    <div class="alert alert-success">Data resep & rincian obat berhasil ditambahkan.</div>
                <?php elseif ($_GET['resep_sukses'] === 'hapus'): ?>
                    <div class="alert alert-success">Data resep & rincian obat berhasil dihapus.</div>
                <?php else: ?>
                    <div class="alert alert-success">Data resep & rincian obat berhasil diperbarui.</div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($pesanResep !== ''): ?>
                <div class="alert alert-<?= $tipePesanResep ?>"><?= $pesanResep ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-2 align-items-end mb-4">
                <input type="hidden" name="aksi" value="tambah_resep">

                <div class="col-md-3">
                    <label class="form-label small mb-1">Rekam Medis / Pasien</label>
                    <select name="idrekammedis" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Rekam Medis --</option>
                        <?php foreach ($rowsRm as $rm): ?>
                            <option value="<?= htmlspecialchars((string)$rm['idrekammedis']) ?>">
                                #<?= htmlspecialchars((string)$rm['idrekammedis']) ?> - <?= htmlspecialchars((string)$rm['namapasien']) ?> (<?= htmlspecialchars((string)$rm['diagnosis']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label small mb-1">Obat</label>
                    <select name="idobat" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Obat --</option>
                        <?php foreach ($rowsObat as $o): ?>
                            <?php
                            $oid = ($colIdObat !== null && isset($o[$colIdObat])) ? $o[$colIdObat] : '';
                            $onama = ($colNamaObat !== null && isset($o[$colNamaObat])) ? $o[$colNamaObat] : ('Obat #' . $oid);
                            ?>
                            <option value="<?= htmlspecialchars((string)$oid) ?>">
                                <?= htmlspecialchars((string)$onama) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label small mb-1">Jumlah</label>
                    <input type="number" min="1" name="jumlah" class="form-control form-control-sm" value="1" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label small mb-1">Aturan Pakai</label>
                    <input type="text" name="aturanpakai" class="form-control form-control-sm" placeholder="3x1 sesudah makan">
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-success w-100">+ Tambah Resep</button>
                </div>
            </form>

            <?php if (!$resResep): ?>
                <div class="alert alert-warning mb-0">
                    Tidak dapat memuat data resep: <?= htmlspecialchars(pg_last_error($conn)) ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-0 align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>ID Resep</th>
                                <th>Pasien</th>
                                <th>Diagnosis</th>
                                <th>Obat</th>
                                <th>Jumlah</th>
                                <th>Aturan Pakai</th>
                                <th>Harga Satuan</th>
                                <th style="width: 165px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $adaResep = false;
                            $idxResep = 0;
                            while ($row = pg_fetch_assoc($resResep)):
                                $adaResep = true;
                                $idxResep++;
                                $idResepRow = (string)($row[$colIdResep] ?? $row['idresep'] ?? '');
                                $idDetailRow = ($colIdDetail !== null && isset($row[$colIdDetail])) ? (string)$row[$colIdDetail] : (string)($row['iddetailresep'] ?? '');
                                $idObatRow = ($colObatDetail !== null && isset($row[$colObatDetail])) ? (string)$row[$colObatDetail] : (string)($row['idobat'] ?? '');
                                $namaObat = $row['namaobat'] ?? $row['nama_obat'] ?? $row['nama'] ?? '-';
                                $jumlah = $row['jumlah'] ?? $row['qty'] ?? '-';
                                $aturan = $row['aturanpakai'] ?? $row['aturan_pakai'] ?? $row['dosis'] ?? '-';
                                $harga = $row['hargasatuan'] ?? $row['harga_satuan'] ?? $row['harga'] ?? null;
                                $rFormId = 'form-resep-' . $idxResep;
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($idResepRow !== '' ? $idResepRow : '-') ?></td>
                                    <td><?= htmlspecialchars($row['namapasien'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['diagnosis'] ?? '-') ?></td>
                                    <td>
                                        <select name="idobat" form="<?= $rFormId ?>" class="form-select form-select-sm">
                                            <?php foreach ($rowsObat as $o): ?>
                                                <?php
                                                $oid = ($colIdObat !== null && isset($o[$colIdObat])) ? (string)$o[$colIdObat] : '';
                                                $onama = ($colNamaObat !== null && isset($o[$colNamaObat])) ? (string)$o[$colNamaObat] : $namaObat;
                                                ?>
                                                <option value="<?= htmlspecialchars($oid) ?>" <?= ($oid === $idObatRow) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($onama) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input
                                            type="number"
                                            min="1"
                                            name="jumlah"
                                            form="<?= $rFormId ?>"
                                            class="form-control form-control-sm"
                                            style="width: 80px;"
                                            value="<?= htmlspecialchars((string)($jumlah !== '-' ? $jumlah : 1)) ?>"
                                        >
                                    </td>
                                    <td>
                                        <input
                                            type="text"
                                            name="aturanpakai"
                                            form="<?= $rFormId ?>"
                                            class="form-control form-control-sm"
                                            value="<?= htmlspecialchars((string)($aturan !== '-' ? $aturan : '')) ?>"
                                        >
                                    </td>
                                    <td><?= ($harga !== null && $harga !== '') ? 'Rp ' . number_format((float)$harga, 0, ',', '.') : '-' ?></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <form id="<?= $rFormId ?>" method="POST" class="m-0">
                                                <input type="hidden" name="aksi" value="update_resep">
                                                <input type="hidden" name="idresep" value="<?= htmlspecialchars($idResepRow) ?>">
                                                <input type="hidden" name="iddetailresep" value="<?= htmlspecialchars($idDetailRow) ?>">
                                                <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                            </form>
                                            <form method="POST" class="m-0" onsubmit="return confirm('Yakin ingin menghapus data resep ini?');">
                                                <input type="hidden" name="aksi" value="hapus_resep">
                                                <input type="hidden" name="idresep" value="<?= htmlspecialchars($idResepRow) ?>">
                                                <input type="hidden" name="iddetailresep" value="<?= htmlspecialchars($idDetailRow) ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                            <?php if (!$adaResep): ?>
                                <tr><td colspan="8" class="text-center text-muted">Belum ada data resep.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Bagian Hasil Lab (Tambah, Edit & Hapus) -->
        <div class="card p-4 shadow-sm">
            <h5 class="mb-3">Hasil Pemeriksaan Laboratorium</h5>

            <?php if (isset($_GET['lab_sukses'])): ?>
                <?php if ($_GET['lab_sukses'] === 'tambah'): ?>
                    <div class="alert alert-success">Hasil pemeriksaan lab berhasil ditambahkan.</div>
                <?php elseif ($_GET['lab_sukses'] === 'hapus'): ?>
                    <div class="alert alert-success">Data hasil lab berhasil dihapus.</div>
                <?php else: ?>
                    <div class="alert alert-success">Data hasil lab berhasil diperbarui.</div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($pesanLab !== ''): ?>
                <div class="alert alert-<?= $tipePesanLab ?>"><?= $pesanLab ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-2 align-items-end mb-4">
                <input type="hidden" name="aksi" value="tambah_lab">

                <div class="col-md-3">
                    <label class="form-label small mb-1">Rekam Medis / Pasien</label>
                    <select name="idrekammedis" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Rekam Medis --</option>
                        <?php foreach ($rowsRm as $rm): ?>
                            <option value="<?= htmlspecialchars((string)$rm['idrekammedis']) ?>">
                                #<?= htmlspecialchars((string)$rm['idrekammedis']) ?> - <?= htmlspecialchars((string)$rm['namapasien']) ?> (<?= htmlspecialchars((string)$rm['diagnosis']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label small mb-1">Jenis Pemeriksaan</label>
                    <input type="text" name="jenis_pemeriksaan" class="form-control form-control-sm" placeholder="Contoh: Darah Lengkap" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label small mb-1">Hasil</label>
                    <input type="text" name="hasil_lab" class="form-control form-control-sm" placeholder="Contoh: Normal" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label small mb-1">Keterangan</label>
                    <input type="text" name="ket_lab" class="form-control form-control-sm" placeholder="Catatan">
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-success w-100">+ Tambah Lab</button>
                </div>
            </form>

            <?php if (!$resLab): ?>
                <div class="alert alert-warning mb-0">
                    Tidak dapat memuat data hasil lab: <?= htmlspecialchars(pg_last_error($conn)) ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-0 align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>ID Lab</th>
                                <th>Pasien</th>
                                <th>Diagnosis</th>
                                <th>Jenis Pemeriksaan</th>
                                <th>Hasil</th>
                                <th>Keterangan</th>
                                <th style="width: 165px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $adaLab = false;
                            $idxLab = 0;
                            while ($lab = pg_fetch_assoc($resLab)):
                                $adaLab = true;
                                $idxLab++;
                                $idLab = (string)($lab[$colIdLab] ?? $lab['idhasillab'] ?? $lab['id_hasil_lab'] ?? $lab['idlab'] ?? '');
                                $jenis = (string)($lab[$colJenisLab] ?? $lab['jenispemeriksaan'] ?? $lab['jenis_pemeriksaan'] ?? $lab['namapemeriksaan'] ?? '');
                                $hasil = (string)($lab[$colHasilLab] ?? $lab['hasil'] ?? $lab['nilaiterukur'] ?? '');
                                $ket   = (string)($lab[$colKetLab] ?? $lab['keterangan'] ?? $lab['status'] ?? $lab['catatan'] ?? '');
                                $lFormId = 'form-lab-' . $idxLab;
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($idLab !== '' ? $idLab : '-') ?></td>
                                    <td><?= htmlspecialchars($lab['namapasien'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($lab['diagnosis'] ?? '-') ?></td>
                                    <td>
                                        <input
                                            type="text"
                                            name="jenis_pemeriksaan"
                                            form="<?= $lFormId ?>"
                                            class="form-control form-control-sm"
                                            value="<?= htmlspecialchars($jenis) ?>"
                                            required
                                        >
                                    </td>
                                    <td>
                                        <input
                                            type="text"
                                            name="hasil_lab"
                                            form="<?= $lFormId ?>"
                                            class="form-control form-control-sm"
                                            value="<?= htmlspecialchars($hasil) ?>"
                                            required
                                        >
                                    </td>
                                    <td>
                                        <input
                                            type="text"
                                            name="ket_lab"
                                            form="<?= $lFormId ?>"
                                            class="form-control form-control-sm"
                                            value="<?= htmlspecialchars($ket) ?>"
                                        >
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <form id="<?= $lFormId ?>" method="POST" class="m-0">
                                                <input type="hidden" name="aksi" value="update_lab">
                                                <input type="hidden" name="idlab" value="<?= htmlspecialchars($idLab) ?>">
                                                <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                            </form>
                                            <form method="POST" class="m-0" onsubmit="return confirm('Yakin ingin menghapus hasil lab ini?');">
                                                <input type="hidden" name="aksi" value="hapus_lab">
                                                <input type="hidden" name="idlab" value="<?= htmlspecialchars($idLab) ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                            <?php if (!$adaLab): ?>
                                <tr><td colspan="7" class="text-center text-muted">Belum ada data hasil lab.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>