<?php
namespace Plugins\Oral_Diagnostic;

use Systems\AdminModule;
use Systems\Lib\BpjsService;
use Systems\Lib\KuotaDokterService;
use LZCompressor\LZString;

class Admin extends AdminModule
{
  protected $oral_diagnostic;
  protected $oral_diagnostic_integrasi;
  protected $consid;
  protected $secretkey;
  protected $user_key;
  protected $api_url;
  protected $assign = [];
  private $_uploads = WEBAPPS_PATH . '/berkasrawat/pages/upload';
  private $odiPoliEnsured = false;

  public function init()
  {
    $this->oral_diagnostic = 'OD';
    $this->oral_diagnostic_integrasi = 'ODI';
    $this->consid = $this->settings->get('settings.BpjsConsID');
    $this->secretkey = $this->settings->get('settings.BpjsSecretKey');
    $this->user_key = $this->settings->get('settings.BpjsUserKey');
    $this->api_url = $this->settings->get('settings.BpjsApiUrl');
  }

  /**
   * Pastikan poliklinik OD Integrasi (Coass) dengan kode 'ODI' tersedia di tabel poliklinik.
   * Tarif registrasi awal 0 (dapat diubah sewaktu-waktu di menu Master -> Poliklinik).
   */
  private function _ensureOdIntegrasiPoli()
  {
    if ($this->odiPoliEnsured) {
      return;
    }
    $this->odiPoliEnsured = true;
    try {
      $exists = $this->db('poliklinik')->where('kd_poli', $this->oral_diagnostic_integrasi)->oneArray();
      if (!$exists) {
        $this->db('poliklinik')->save([
          'kd_poli' => $this->oral_diagnostic_integrasi,
          'nm_poli' => 'Oral Diagnostic Integrasi',
          'registrasi' => 0,
          'registrasilama' => 0,
          'status' => '1',
        ]);
      }
    } catch (\Throwable $e) {
    }
  }

  /**
   * Normalisasi pilihan unit OD: 'OD' (OD Utama), 'ODI' (OD Integrasi / Coass), atau 'ALL' (opsional).
   */
  private function _normalizeOdUnit($raw, $allowAll = false)
  {
    $val = strtoupper(trim((string) $raw));
    if ($val === $this->oral_diagnostic_integrasi) {
      return $this->oral_diagnostic_integrasi;
    }
    if ($allowAll && $val === 'ALL') {
      return 'ALL';
    }
    return $this->oral_diagnostic;
  }

  private function _isOdPoli($kd_poli)
  {
    $code = strtoupper(trim((string) $kd_poli));
    return ($code === $this->oral_diagnostic || $code === $this->oral_diagnostic_integrasi);
  }

  /**
   * Tentukan unit OD yang boleh diakses akun aktif berdasarkan hak akses unit (mlite_users.cap).
   * - Role admin / rekammedis: selalu bebas mengakses OD & ODI.
   * - Role lain dengan cap hanya 'OD': terkunci ke ['OD'].
   * - Role lain dengan cap hanya 'ODI': terkunci ke ['ODI'].
   * - Role lain dengan cap 'OD' + 'ODI' atau belum mencantumkan keduanya: bebas mengakses ['OD', 'ODI'].
   *
   * @return array<int, string>
   */
  private function _resolveAllowedOdUnits()
  {
    $role = strtolower(trim((string) $this->core->getUserInfo('role', null, true)));
    if ($role === 'admin' || $role === 'rekammedis') {
      return [$this->oral_diagnostic, $this->oral_diagnostic_integrasi];
    }

    $capRaw = (string) $this->core->getUserInfo('cap', null, true);
    $caps = array_values(array_filter(array_map(function ($item) {
      return strtoupper(trim((string) $item));
    }, explode(',', $capRaw))));

    $hasOd = in_array($this->oral_diagnostic, $caps, true);
    $hasOdi = in_array($this->oral_diagnostic_integrasi, $caps, true);

    if ($hasOd && !$hasOdi) {
      return [$this->oral_diagnostic];
    }
    if ($hasOdi && !$hasOd) {
      return [$this->oral_diagnostic_integrasi];
    }

    return [$this->oral_diagnostic, $this->oral_diagnostic_integrasi];
  }

  private function _enforceOdUnitAccess($requestedUnit, $allowAll = false)
  {
    $allowed = $this->_resolveAllowedOdUnits();
    if (count($allowed) === 1) {
      return $allowed[0];
    }
    return $this->_normalizeOdUnit($requestedUnit, $allowAll);
  }

  public function navigation()
  {
    return [
      'Kelola' => 'manage',
    ];
  }

  public function anyManage()
  {
    $this->_ensureOdIntegrasiPoli();
    $tgl_kunjungan = date('Y-m-d');
    $tgl_kunjungan_akhir = date('Y-m-d');
    $status_periksa = '';
    $status_bayar = '';
    $unit_od = $this->_enforceOdUnitAccess($_POST['unit_od'] ?? ($_GET['unit_od'] ?? 'OD'), true);
    $poli_integrasi = trim((string) ($_POST['poli_integrasi'] ?? ($_GET['poli_integrasi'] ?? '')));

    if (isset($_POST['periode_rawat_jalan'])) {
      $tgl_kunjungan = $_POST['periode_rawat_jalan'];
    }
    if (isset($_POST['periode_rawat_jalan_akhir'])) {
      $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
    }
    if (isset($_POST['status_periksa'])) {
      $status_periksa = $_POST['status_periksa'];
    }
    if (isset($_POST['status_bayar'])) {
      $status_bayar = $_POST['status_bayar'];
    }
    $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
    $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
    $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_bayar, $unit_od, $poli_integrasi);
    return $this->draw('manage.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
  }

  public function anyDisplay()
  {
    $this->_ensureOdIntegrasiPoli();
    $tgl_kunjungan = date('Y-m-d');
    $tgl_kunjungan_akhir = date('Y-m-d');
    $status_periksa = '';
    $unit_od = $this->_enforceOdUnitAccess($_POST['unit_od'] ?? ($_GET['unit_od'] ?? 'OD'), true);
    $poli_integrasi = trim((string) ($_POST['poli_integrasi'] ?? ($_GET['poli_integrasi'] ?? '')));

    if (isset($_POST['periode_rawat_jalan'])) {
      $tgl_kunjungan = $_POST['periode_rawat_jalan'];
    }
    if (isset($_POST['periode_rawat_jalan_akhir'])) {
      $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
    }
    if (isset($_POST['status_periksa'])) {
      $status_periksa = $_POST['status_periksa'];
    }
    $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
    $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, '', $unit_od, $poli_integrasi);
    echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
    exit();
  }

  public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa = '', $status_bayar = '', $unit_od = 'OD', $poli_integrasi = '')
  {
    $this->_ensureOdIntegrasiPoli();
    $this->_addHeaderFiles();
    $allowedUnits = $this->_resolveAllowedOdUnits();
    $unit_od = $this->_enforceOdUnitAccess($unit_od, true);
    $poli_integrasi = ($unit_od === $this->oral_diagnostic) ? '' : trim((string) $poli_integrasi);

    $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
    $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
    $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
    $poliIntegrasiList = [];
    foreach ($this->assign['poliklinik'] as $pRow) {
      $kdP = strtoupper(trim((string) ($pRow['kd_poli'] ?? '')));
      $nmP = trim((string) ($pRow['nm_poli'] ?? ''));
      if ($kdP === '' || $kdP === $this->oral_diagnostic || $kdP === $this->oral_diagnostic_integrasi) {
        continue;
      }
      if (stripos($nmP, 'integrasi') !== false || stripos($nmP, 'coass') !== false || stripos($nmP, 'koas') !== false || preg_match('/^INT/i', $kdP)) {
        $poliIntegrasiList[] = [
          'kd_poli' => (string) ($pRow['kd_poli'] ?? ''),
          'nm_poli' => $nmP,
        ];
      }
    }
    usort($poliIntegrasiList, function ($a, $b) {
      return strnatcasecmp($a['nm_poli'], $b['nm_poli']);
    });
    $this->assign['poli_integrasi_list'] = $poliIntegrasiList;
    $this->assign['filter_poli_integrasi'] = $poli_integrasi;
    $this->assign['unit_od'] = $unit_od;
    $this->assign['od_unit_locked'] = (count($allowedUnits) === 1) ? '1' : '0';
    $this->assign['od_locked_label'] = ($unit_od === $this->oral_diagnostic_integrasi)
      ? 'OD Integrasi / Coass (ODI)'
      : 'OD Utama (OD)';
    $this->assign['no_rawat'] = '';
    $this->assign['no_reg'] = '';
    $this->assign['tgl_registrasi'] = date('Y-m-d');
    $this->assign['jam_reg'] = date('H:i:s');

    if ($unit_od === 'ALL') {
      $poliFilterSql = "mlite_pendaftaran_oral_diagnostic.kd_poli IN ('{$this->oral_diagnostic}', '{$this->oral_diagnostic_integrasi}')";
    } else {
      $poliFilterSql = "mlite_pendaftaran_oral_diagnostic.kd_poli = '{$unit_od}'";
    }

    $sql = "SELECT mlite_pendaftaran_oral_diagnostic.*,
            pasien.*,
            pasien.tgl_lahir AS tgl_lahir_pasien,
            pasien.jk AS jk_pasien,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM mlite_pendaftaran_oral_diagnostic, pasien, dokter, poliklinik, penjab
          WHERE mlite_pendaftaran_oral_diagnostic.no_rkm_medis = pasien.no_rkm_medis
          AND {$poliFilterSql}
          AND mlite_pendaftaran_oral_diagnostic.tgl_registrasi BETWEEN '$tgl_kunjungan' AND '$tgl_kunjungan_akhir'
          AND mlite_pendaftaran_oral_diagnostic.kd_dokter = dokter.kd_dokter
          AND mlite_pendaftaran_oral_diagnostic.kd_poli = poliklinik.kd_poli
          AND mlite_pendaftaran_oral_diagnostic.kd_pj = penjab.kd_pj";

    if ($status_periksa == 'belum') {
      $sql .= " AND mlite_pendaftaran_oral_diagnostic.stts = 'Belum'";
    }
    if ($status_periksa == 'selesai') {
      $sql .= " AND mlite_pendaftaran_oral_diagnostic.stts = 'Sudah'";
    }
    if ($status_periksa == 'lunas') {
      $sql .= " AND mlite_pendaftaran_oral_diagnostic.status_bayar = 'Sudah Bayar'";
    }
    if ($status_periksa == 'belum_rme') {
      $sql .= " AND mlite_pendaftaran_oral_diagnostic.stts != 'Batal' AND (NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = mlite_pendaftaran_oral_diagnostic.no_rawat AND (TRIM(COALESCE(pr.tensi,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.nadi,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.suhu_tubuh,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.respirasi,'')) NOT IN ('','-'))))";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Batch lookup status SOAP/TTV untuk penanda RME/SATUSEHAT di OD/ODI
    $odNoRawats = [];
    foreach ($rows as $r) {
      if (!empty($r['no_rawat'])) {
        $odNoRawats[$r['no_rawat']] = $r['no_rawat'];
      }
    }
    $odSoapSet = [];
    $odTtvSet = [];
    if (!empty($odNoRawats)) {
      $pdoOd = $this->db()->pdo();
      foreach (array_chunk(array_values($odNoRawats), 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        try {
          $stS = $pdoOd->prepare(
            "SELECT no_rawat,
                    MAX(CASE WHEN TRIM(COALESCE(tensi,'')) NOT IN ('','-') OR TRIM(COALESCE(nadi,'')) NOT IN ('','-') OR TRIM(COALESCE(suhu_tubuh,'')) NOT IN ('','-') OR TRIM(COALESCE(respirasi,'')) NOT IN ('','-') OR TRIM(COALESCE(spo2,'')) NOT IN ('','-') THEN 1 ELSE 0 END) AS has_ttv
             FROM pemeriksaan_ralan WHERE no_rawat IN ($ph) GROUP BY no_rawat"
          );
          $stS->execute($chunk);
          foreach ($stS->fetchAll(\PDO::FETCH_ASSOC) as $sr) {
            $odSoapSet[$sr['no_rawat']] = true;
            if (!empty($sr['has_ttv'])) {
              $odTtvSet[$sr['no_rawat']] = true;
            }
          }
        } catch (\Throwable $e) {
        }
      }
    }

    $odBelumTtvCount = 0;
    $odNikInvalidCount = 0;

    $this->assign['list'] = [];
    foreach ($rows as $row) {
      $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $row['no_rawat'])->oneArray();
      $row['no_sep'] = isset_or($bridging_sep['no_sep']);

      // Penanda jika pasien sudah dirujuk ke poli lain (dari fitur Set Poli Tujuan atau rujukan internal)
      $row['is_referred'] = false;
      $row['poli_rujukan'] = '';
      $row['kd_poli_rujukan'] = '';
      $row['kd_dokter_rujukan'] = '';
      $row['dokter_rujukan'] = '';

      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $row['no_rawat'])->oneArray();
      $rujukan_internal = $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $row['no_rawat'])->oneArray();
      $linked_target_nr = $this->_extractLinkedTargetNoRawat($rujukan_internal);
      $row['no_rawat_rujukan'] = $linked_target_nr;
      $target_reg = ($linked_target_nr !== '')
        ? $this->db('reg_periksa')->where('no_rawat', $linked_target_nr)->where('stts', '!=', 'Batal')->oneArray()
        : null;

      if (empty($bridging_sep) && $linked_target_nr !== '') {
        $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $linked_target_nr)->oneArray();
        $row['no_sep'] = isset_or($bridging_sep['no_sep']);
      }

      // 1. Cek dari kunjungan rujukan (no_rawat baru) atau reg_periksa lama jika poli/dokter sudah diupdate
      $source_target_reg = $target_reg ?: $reg_periksa;
      if ($source_target_reg) {
        if ($source_target_reg['kd_poli'] != $row['kd_poli']) {
          $row['is_referred'] = true;
          $row['kd_poli_rujukan'] = $source_target_reg['kd_poli'];
          $poli_tujuan = $this->db('poliklinik')->where('kd_poli', $source_target_reg['kd_poli'])->oneArray();
          $row['poli_rujukan'] = $poli_tujuan ? $poli_tujuan['nm_poli'] : '';
        }
        if (!empty($source_target_reg['kd_dokter']) && ($target_reg || ($source_target_reg['kd_dokter'] != $row['kd_dokter'] && $source_target_reg['kd_dokter'] != '199403032202201'))) {
          $row['kd_dokter_rujukan'] = $source_target_reg['kd_dokter'];
          $dok_tujuan = $this->db('dokter')->where('kd_dokter', $source_target_reg['kd_dokter'])->oneArray();
          $row['dokter_rujukan'] = $dok_tujuan ? $dok_tujuan['nm_dokter'] : '';
        }
      }

      // 2. Cek rujukan internal poli jika dokter atau poli belum didapat dari reg_periksa
      if ($rujukan_internal) {
        if (empty($row['kd_poli_rujukan']) && !empty($rujukan_internal['kd_poli']) && $rujukan_internal['kd_poli'] != $row['kd_poli']) {
          $row['is_referred'] = true;
          $row['kd_poli_rujukan'] = $rujukan_internal['kd_poli'];
          $poli_tujuan = $this->db('poliklinik')->where('kd_poli', $rujukan_internal['kd_poli'])->oneArray();
          $row['poli_rujukan'] = $poli_tujuan ? $poli_tujuan['nm_poli'] : '';
        }
        if (empty($row['kd_dokter_rujukan']) && !empty($rujukan_internal['kd_dokter']) && $rujukan_internal['kd_dokter'] != $row['kd_dokter'] && $rujukan_internal['kd_dokter'] != '199403032202201') {
          $row['kd_dokter_rujukan'] = $rujukan_internal['kd_dokter'];
          $dok_tujuan = $this->db('dokter')->where('kd_dokter', $rujukan_internal['kd_dokter'])->oneArray();
          $row['dokter_rujukan'] = $dok_tujuan ? $dok_tujuan['nm_dokter'] : '';
        }
      }

      // 3. Fallback jika dokter/poli rujukan belum tersimpan di reg_periksa/rujukan_internal tapi di SEP sudah ada:
      // SELALU petakan dulu kode/nama BPJS ke master SIMRS (maping_poli_bpjs -> poliklinik, maping_dokter_dpjpvclaim -> dokter)
      if ($bridging_sep) {
        if (empty($row['dokter_rujukan']) || empty($row['kd_dokter_rujukan'])) {
          $kddokBpjs = trim((string)(!empty($bridging_sep['kddpjppelayanan']) ? $bridging_sep['kddpjppelayanan'] : (!empty($bridging_sep['kddpdjp']) ? $bridging_sep['kddpdjp'] : '')));
          $nmdokBpjs = trim((string)(!empty($bridging_sep['nmdpjppelayanan']) ? $bridging_sep['nmdpjppelayanan'] : (!empty($bridging_sep['nmdpdjp']) ? $bridging_sep['nmdpdjp'] : '')));
          $resolvedKdDok = '';
          $resolvedNmDok = '';
          if ($kddokBpjs !== '') {
            try {
              $mapDokSep = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kddokBpjs)->oneArray();
              if ($mapDokSep && !empty($mapDokSep['kd_dokter'])) {
                $dokRsSep = $this->db('dokter')->where('kd_dokter', $mapDokSep['kd_dokter'])->oneArray();
                if ($dokRsSep) {
                  $resolvedKdDok = (string)$dokRsSep['kd_dokter'];
                  $resolvedNmDok = (string)$dokRsSep['nm_dokter'];
                }
              }
            } catch (\Throwable $eMapD) {
            }
          }
          if ($resolvedNmDok !== '') {
            if (empty($row['dokter_rujukan'])) $row['dokter_rujukan'] = $resolvedNmDok;
            if (empty($row['kd_dokter_rujukan'])) $row['kd_dokter_rujukan'] = $resolvedKdDok;
          } elseif ($nmdokBpjs !== '' && empty($row['dokter_rujukan'])) {
            $row['dokter_rujukan'] = $nmdokBpjs;
          }
        }

        if (empty($row['poli_rujukan']) || empty($row['kd_poli_rujukan'])) {
          $kdPoliBpjsSep = trim((string)($bridging_sep['kdpolitujuan'] ?? ''));
          $nmPoliBpjsSep = trim((string)($bridging_sep['nmpolitujuan'] ?? ''));
          $resolvedKdPoli = '';
          $resolvedNmPoli = '';
          if ($kdPoliBpjsSep !== '') {
            try {
              $rowsMapPoliSep = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kdPoliBpjsSep)->toArray();
              foreach ($rowsMapPoliSep as $mpSep) {
                $kdRsCand = trim((string)($mpSep['kd_poli_rs'] ?? ''));
                if ($kdRsCand !== '' && !$this->_isOdPoli($kdRsCand)) {
                  $poliRsSep = $this->db('poliklinik')->where('kd_poli', $kdRsCand)->oneArray();
                  if ($poliRsSep) {
                    $resolvedKdPoli = (string)$poliRsSep['kd_poli'];
                    $resolvedNmPoli = (string)$poliRsSep['nm_poli'];
                    break;
                  }
                }
              }
            } catch (\Throwable $eMapP) {
            }
          }
          if ($resolvedNmPoli !== '') {
            $row['poli_rujukan'] = $resolvedNmPoli;
            $row['kd_poli_rujukan'] = $resolvedKdPoli;
          } elseif ($nmPoliBpjsSep !== '' && empty($row['poli_rujukan'])) {
            $row['poli_rujukan'] = $nmPoliBpjsSep;
          }
        }
      }

      // 4. Sinkronisasi kode & nama poli BPJS dari mapping + info kunci SEP (Opsi B)
      $row['kd_poli_bpjs'] = '';
      $row['nm_poli_bpjs'] = '';
      $target_poli_for_map = !empty($row['kd_poli_rujukan']) ? $row['kd_poli_rujukan'] : $row['kd_poli'];
      if (!empty($target_poli_for_map)) {
        $mapPoli = $this->db('maping_poli_bpjs')
          ->where('kd_poli_rs', $target_poli_for_map)
          ->orWhere('kd_poli_bpjs', $target_poli_for_map)
          ->oneArray();
        if ($mapPoli) {
          $row['kd_poli_bpjs'] = $mapPoli['kd_poli_bpjs'];
          $row['nm_poli_bpjs'] = $mapPoli['nm_poli_bpjs'];
        }
      }

      $sepLockInfo = $this->_resolveSepLockInfo($bridging_sep);
      $row['sep_locked'] = $sepLockInfo['locked'] ? '1' : '0';
      $row['sep_kd_poli_rs'] = $sepLockInfo['kd_poli_rs_default'];
      $row['sep_kd_poli_rs_list'] = implode(',', $sepLockInfo['kd_poli_rs_list']);
      $row['sep_nm_poli'] = $sepLockInfo['nm_poli_bpjs'];
      $row['sep_kd_dokter_rs'] = $sepLockInfo['kd_dokter_rs_default'];

      $tgl_kunjungan = new \DateTime($row['tgl_registrasi']);
      $tgl_lahir = new \DateTime($row['tgl_lahir_pasien']);
      $diff = $tgl_lahir->diff($tgl_kunjungan);
      $row['umur_kunjungan'] = $diff->y . ' Tahun ' . $diff->m . ' Bulan ' . $diff->d . ' Hari';

      $antrian_loket = $this->db('mlite_antrian_loket')
        ->where('no_rkm_medis', $row['no_rkm_medis'])
        ->where('postdate', $row['tgl_registrasi'])
        ->oneArray();
      $row['checkin_time'] = '';
      if ($antrian_loket) {
        $row['checkin_time'] = !empty($antrian_loket['end_time']) ? $antrian_loket['end_time'] : $antrian_loket['start_time'];
      }

      $targetDisplayPoli = !empty($row['kd_poli_rujukan']) ? (string)$row['kd_poli_rujukan'] : (string)$row['kd_poli'];
      $displayNoRegVal = ($target_reg && !empty($target_reg['no_reg'])) ? (string)$target_reg['no_reg'] : (string)$row['no_reg'];
      $row['no_reg_display'] = KuotaDokterService::formatNomorAntrean($this->db()->pdo(), $targetDisplayPoli, $displayNoRegVal, (string)$row['kd_poli_bpjs']);
      $row['is_od_integrasi'] = (strtoupper(trim((string)($row['kd_poli'] ?? ''))) === $this->oral_diagnostic_integrasi) ? '1' : '0';

      // Filter berdasarkan Poli Integrasi tujuan (khusus tab ODI / Semua OD)
      if ($poli_integrasi !== '') {
        $kdRujukanNorm = strtoupper(trim((string) ($row['kd_poli_rujukan'] ?? '')));
        if ($poli_integrasi === '__BELUM__') {
          if ($kdRujukanNorm !== '') {
            continue;
          }
        } elseif ($poli_integrasi === '__SUDAH__') {
          if ($kdRujukanNorm === '') {
            continue;
          }
        } else {
          if ($kdRujukanNorm !== strtoupper($poli_integrasi)) {
            continue;
          }
        }
      }

      $nr = $row['no_rawat'];
      $hasSoap = !empty($odSoapSet[$nr]);
      $hasTtv = !empty($odTtvSet[$nr]);
      $nikDigits = preg_replace('/\D+/', '', (string) isset_or($row['no_ktp'], ''));
      $nikOk = (strlen($nikDigits) === 16);
      $row['rme_soap'] = $hasSoap ? '1' : '0';
      $row['rme_ttv'] = $hasTtv ? '1' : '0';
      $row['rme_nik_ok'] = $nikOk ? '1' : '0';
      if (($row['stts'] ?? '') !== 'Batal') {
        if (!$hasTtv) $odBelumTtvCount++;
        if (!$nikOk) $odNikInvalidCount++;
      }

      $this->assign['list'][] = $row;
    }

    $this->assign['rme_belum_ttv_count'] = $odBelumTtvCount;
    $this->assign['rme_nik_invalid_count'] = $odNikInvalidCount;
    $this->assign['status_periksa_aktif'] = $status_periksa;

    if (isset($_POST['no_rawat'])) {
      $this->assign['mlite_pendaftaran_oral_diagnostic'] = $this->db('mlite_pendaftaran_oral_diagnostic')
        ->join('pasien', 'pasien.no_rkm_medis=mlite_pendaftaran_oral_diagnostic.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=mlite_pendaftaran_oral_diagnostic.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=mlite_pendaftaran_oral_diagnostic.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=mlite_pendaftaran_oral_diagnostic.kd_pj')
        ->where('no_rawat', $_POST['no_rawat'])
        ->oneArray();
    } else {
      $this->assign['mlite_pendaftaran_oral_diagnostic'] = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_reg' => '',
        'no_rawat' => '',
        'tgl_registrasi' => '',
        'jam_reg' => '',
        'kd_dokter' => '',
        'no_rm' => '',
        'kd_poli' => ($unit_od === $this->oral_diagnostic_integrasi ? $this->oral_diagnostic_integrasi : $this->oral_diagnostic),
        'p_jawab' => '',
        'almt_pj' => '',
        'hubunganpj' => '',
        'biaya_reg' => '',
        'stts' => '',
        'stts_daftar' => '',
        'status_lanjut' => '',
        'kd_pj' => '',
        'umurdaftar' => '',
        'sttsumur' => '',
        'status_bayar' => '',
        'status_poli' => '',
        'tgl_lahir' => '',
        'jk' => '',
        'alamat' => '',
        'no_tlp' => '',
        'pekerjaan' => ''
      ];
    }

    $login_nip = $this->core->getUserInfo('username', null, true);
    $petugas_login = $login_nip
      ? $this->db('petugas')->where('nip', $login_nip)->where('status', '1')->oneArray()
      : null;
    $this->assign['petugas_login'] = $petugas_login ?: ['nip' => '', 'nama' => ''];
  }

  public function anyForm()
  {
    $this->_ensureOdIntegrasiPoli();
    $allowedUnits = $this->_resolveAllowedOdUnits();
    $defaultUnit = $this->_enforceOdUnitAccess($_POST['unit_od'] ?? ($_GET['unit_od'] ?? 'OD'), false);
    $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
    $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
    $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
    $this->assign['unit_od'] = $defaultUnit;
    $this->assign['od_unit_locked'] = (count($allowedUnits) === 1) ? '1' : '0';
    $this->assign['no_rawat'] = '';
    $this->assign['no_reg'] = '';
    $this->assign['tgl_registrasi'] = date('Y-m-d');
    $this->assign['jam_reg'] = date('H:i:s');
    if (isset($_POST['no_rawat'])) {
      $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $this->assign['mlite_pendaftaran_oral_diagnostic'] = $this->db('mlite_pendaftaran_oral_diagnostic')
        ->select('pasien.no_rkm_medis')
        ->select('pasien.nm_pasien')
        ->select('pasien.tgl_lahir')
        ->select('pasien.jk')
        ->select('pasien.no_tlp')
        ->select('mlite_pendaftaran_oral_diagnostic.tgl_registrasi')
        ->select('mlite_pendaftaran_oral_diagnostic.jam_reg')
        ->select('mlite_pendaftaran_oral_diagnostic.no_rawat')
        ->select('mlite_pendaftaran_oral_diagnostic.no_reg')
        ->select('poliklinik.kd_poli')
        ->select('dokter.kd_dokter')
        ->select('penjab.kd_pj')
        ->join('pasien', 'pasien.no_rkm_medis=mlite_pendaftaran_oral_diagnostic.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=mlite_pendaftaran_oral_diagnostic.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=mlite_pendaftaran_oral_diagnostic.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=mlite_pendaftaran_oral_diagnostic.kd_pj')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!empty($this->assign['mlite_pendaftaran_oral_diagnostic']['kd_poli'])) {
        $this->assign['unit_od'] = $this->_normalizeOdUnit($this->assign['mlite_pendaftaran_oral_diagnostic']['kd_poli'], false);
      }
      echo $this->draw('form.html', [
        'rawat_jalan' => $this->assign
      ]);
    } else {
      $this->assign['mlite_pendaftaran_oral_diagnostic'] = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_reg' => '',
        'no_rawat' => '',
        'tgl_registrasi' => '',
        'jam_reg' => '',
        'kd_dokter' => '',
        'no_rm' => '',
        'kd_poli' => $defaultUnit,
        'p_jawab' => '',
        'almt_pj' => '',
        'hubunganpj' => '',
        'biaya_reg' => '',
        'stts' => '',
        'stts_daftar' => '',
        'status_lanjut' => '',
        'kd_pj' => '',
        'umurdaftar' => '',
        'sttsumur' => '',
        'status_bayar' => '',
        'status_poli' => '',
        'tgl_lahir' => '',
        'jk' => '',
        'alamat' => '',
        'no_tlp' => '',
        'pekerjaan' => ''
      ];
      echo $this->draw('form.html', [
        'rawat_jalan' => $this->assign
      ]);
    }
    exit();
  }

  public function anyStatusDaftar()
  {
    if (isset($_POST['no_rkm_medis'])) {
      $no_rkm_medis = htmlspecialchars($_POST['no_rkm_medis'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $rawat = $this->db('reg_periksa')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->where('status_bayar', 'Belum Bayar')
        ->limit(1)
        ->oneArray();
      if ($rawat) {
        $stts_daftar = "Transaksi tanggal " . date('Y-m-d', strtotime($rawat['tgl_registrasi'])) . " belum diselesaikan";
        $stts_daftar_hidden = $stts_daftar;
        if ($this->settings->get('settings.cekstatusbayar') == 'false') {
          $stts_daftar_hidden = 'Lama';
        }
        $bg_status = 'has-error';
      } else {
        $result = $this->db('reg_periksa')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        if (!empty($result['no_rawat'])) {
          $stts_daftar = 'Lama';
          $bg_status = 'has-info';
          $stts_daftar_hidden = $stts_daftar;
        } else {
          $stts_daftar = 'Baru';
          $bg_status = 'has-success';
          $stts_daftar_hidden = $stts_daftar;
        }
      }
      echo $this->draw('stts.daftar.html', ['stts_daftar' => htmlspecialchars($stts_daftar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'stts_daftar_hidden' => htmlspecialchars($stts_daftar_hidden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'bg_status' => htmlspecialchars($bg_status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
    } else {
      $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $rawat = $this->db('reg_periksa')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      echo $this->draw('stts.daftar.html', ['stts_daftar' => htmlspecialchars($rawat['stts_daftar'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
    }
    exit();
  }

  /**
   * Generate nomor rawat berikutnya secara aman dengan mengecek MAX nomor urut
   * pada KEDUA tabel: reg_periksa dan mlite_pendaftaran_oral_diagnostic.
   */
  private function _generateNextOdNoRawat(\PDO $pdo, string $tglReg): string
  {
    $ts = strtotime($tglReg);
    $dateNorm = ($ts !== false) ? date('Y-m-d', $ts) : date('Y-m-d');
    $prefix = date('Y/m/d', strtotime($dateNorm)) . '/';
    $maxNum = 0;
    $forUpdateSql = ($pdo->inTransaction() && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql')
      ? ' FOR UPDATE'
      : '';

    foreach (['reg_periksa', 'mlite_pendaftaran_oral_diagnostic'] as $tbl) {
      try {
        $st = $pdo->prepare("SELECT no_rawat FROM `{$tbl}` WHERE (tgl_registrasi = ? OR no_rawat LIKE ?)" . $forUpdateSql);
        $st->execute([$dateNorm, $prefix . '%']);
        while ($nr = $st->fetchColumn()) {
          $nrStr = (string)$nr;
          if (strpos($nrStr, $prefix) === 0) {
            $suffix = substr($nrStr, strlen($prefix));
            if (ctype_digit($suffix)) {
              $num = (int)$suffix;
              if ($num > $maxNum) {
                $maxNum = $num;
              }
            }
          }
        }
      } catch (\Throwable $e) {
      }
    }

    return $prefix . sprintf('%06d', $maxNum + 1);
  }

  /**
   * Generate nomor antrean (no_reg) berikutnya secara aman untuk unit OD/ODI pada tanggal tertentu
   * dengan mengecek reg_periksa dan mlite_pendaftaran_oral_diagnostic.
   */
  private function _generateNextOdNoReg(\PDO $pdo, string $kdPoli, string $tglReg): string
  {
    $ts = strtotime($tglReg);
    $dateNorm = ($ts !== false) ? date('Y-m-d', $ts) : date('Y-m-d');
    $maxReg = 0;

    foreach (['reg_periksa', 'mlite_pendaftaran_oral_diagnostic'] as $tbl) {
      try {
        $st = $pdo->prepare("SELECT no_reg FROM `{$tbl}` WHERE kd_poli = ? AND tgl_registrasi = ?");
        $st->execute([$kdPoli, $dateNorm]);
        while ($rg = $st->fetchColumn()) {
          $digits = preg_replace('/\D+/', '', (string)$rg);
          if ($digits !== '') {
            $num = (int)$digits;
            if ($num > $maxReg) {
              $maxReg = $num;
            }
          }
        }
      } catch (\Throwable $e) {
      }
    }

    return sprintf('%03d', $maxReg + 1);
  }

  public function postSave()
  {
    header('Content-Type: application/json; charset=utf-8');
    $this->_ensureOdIntegrasiPoli();
    $pdo = $this->db()->pdo();
    $targetOdPoli = $this->_enforceOdUnitAccess($_POST['kd_poli'] ?? '', false);

    $noRawatPost = trim((string)($_POST['no_rawat'] ?? ''));
    $noRegPost   = trim((string)($_POST['no_reg'] ?? ''));
    $tglRegRaw   = trim((string)($_POST['tgl_registrasi'] ?? ''));
    $tglReg      = ($tglRegRaw !== '' && strtotime($tglRegRaw) !== false) ? date('Y-m-d', strtotime($tglRegRaw)) : date('Y-m-d');
    $jamRegRaw   = trim((string)($_POST['jam_reg'] ?? ''));
    $jamReg      = ($jamRegRaw !== '') ? $jamRegRaw : date('H:i:s');
    $noRm        = trim((string)($_POST['no_rkm_medis'] ?? ''));
    $kdDokter    = trim((string)($_POST['kd_dokter'] ?? ''));
    $kdPj        = trim((string)($_POST['kd_pj'] ?? ''));
    $isEditReq   = (($_POST['is_edit'] ?? '0') === '1');

    if ($noRm === '') {
      echo json_encode(['status' => 'error', 'msg' => 'Data pasien (No. RM) masih kosong. Silakan pilih pasien terlebih dahulu.']);
      exit();
    }
    if ($kdDokter === '') {
      echo json_encode(['status' => 'error', 'msg' => 'Dokter belum dipilih. Silakan pilih dokter terlebih dahulu.']);
      exit();
    }
    if ($kdPj === '') {
      echo json_encode(['status' => 'error', 'msg' => 'Penjamin belum dipilih. Silakan pilih penjamin terlebih dahulu.']);
      exit();
    }

    $poliklinik = $this->db('poliklinik')->where('kd_poli', $targetOdPoli)->oneArray();
    if (!$poliklinik) {
      echo json_encode(['status' => 'error', 'msg' => 'Data poliklinik (' . $targetOdPoli . ') belum tersedia di master poliklinik.']);
      exit();
    }

    // Cek mode edit secara akurat agar bentrok no_rawat dari loket lain TIDAK pernah salah masuk mode edit
    $existingOdRow = ($noRawatPost !== '')
      ? $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $noRawatPost)->oneArray()
      : null;
    $isEditMode = $isEditReq || ($existingOdRow && strcasecmp((string)($existingOdRow['no_rkm_medis'] ?? ''), $noRm) === 0);

    if ($isEditMode) {
      if (!$existingOdRow) {
        echo json_encode(['status' => 'error', 'msg' => 'Data pendaftaran Oral Diagnostic dengan No. Rawat tersebut tidak ditemukan untuk diubah.']);
        exit();
      }
      try {
        $pdo->beginTransaction();
        $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $noRawatPost)->save([
          'kd_poli'   => $targetOdPoli,
          'kd_dokter' => $kdDokter,
          'kd_pj'     => $kdPj,
        ]);
        $currRegEdit = $this->db('reg_periksa')->where('no_rawat', $noRawatPost)->oneArray();
        if ($currRegEdit) {
          $regUpd = [
            'kd_dokter' => $kdDokter,
            'kd_pj'     => $kdPj,
          ];
          if ($this->_isOdPoli($currRegEdit['kd_poli'] ?? '')) {
            $regUpd['kd_poli'] = $targetOdPoli;
          }
          $this->db('reg_periksa')->where('no_rawat', $noRawatPost)->save($regUpd);
        }
        $pdo->commit();
        echo json_encode(['status' => 'success', 'no_rawat' => $noRawatPost, 'no_reg' => (string)($existingOdRow['no_reg'] ?? $noRegPost)]);
      } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'msg' => 'Gagal memperbarui pendaftaran OD: ' . $e->getMessage()]);
      }
      exit();
    }

    // Mode pendaftaran baru: validasi pasien, status daftar, dan simpan atomik dengan auto-retry saat bentrok no_rawat
    $pasien = $this->db('pasien')->where('no_rkm_medis', $noRm)->oneArray();
    if (!$pasien) {
      echo json_encode(['status' => 'error', 'msg' => 'Data master pasien dengan No. RM ' . $noRm . ' tidak ditemukan.']);
      exit();
    }

    $rawSttsDaftar = trim((string)($_POST['stts_daftar'] ?? ''));
    if ($rawSttsDaftar !== '' && !in_array($rawSttsDaftar, ['-', 'Lama', 'Baru'], true)) {
      if (stripos($rawSttsDaftar, 'Transaksi tanggal') === 0 && $this->settings->get('settings.cekstatusbayar') != 'false') {
        echo json_encode(['status' => 'error', 'msg' => $rawSttsDaftar]);
        exit();
      }
      $rawSttsDaftar = '';
    }
    if ($rawSttsDaftar === '') {
      $prevReg = $this->db('reg_periksa')->where('no_rkm_medis', $noRm)->limit(1)->oneArray();
      $rawSttsDaftar = !empty($prevReg['no_rawat']) ? 'Lama' : 'Baru';
    }

    $umur_daftar = 0;
    $status_umur = 'Hr';
    $tglLahirRaw = trim((string)($pasien['tgl_lahir'] ?? ''));
    if ($tglLahirRaw !== '' && $tglLahirRaw !== '0000-00-00') {
      try {
        $birthDate = new \DateTime($tglLahirRaw);
        $today = new \DateTime('today');
        if ($birthDate < $today) {
          $diff = $today->diff($birthDate);
          $umur_daftar = (int)$diff->d;
          $status_umur = 'Hr';
          if ($diff->y > 0) {
            $umur_daftar = (int)$diff->y;
            $status_umur = 'Th';
          } elseif ($diff->m > 0) {
            $umur_daftar = (int)$diff->m;
            $status_umur = 'Bl';
          }
        }
      } catch (\Throwable $eDob) {
      }
    }

    $biayaReg = isset($poliklinik['registrasi']) ? $poliklinik['registrasi'] : 0;
    $lockKey = KuotaDokterService::acquireLock(
      $pdo,
      'mlite_od_reg_' . substr(md5($tglReg . '|' . $targetOdPoli), 0, 20),
      10
    );

    $maxRetries = 5;
    $retryCount = 0;
    $saved = false;
    $lastError = '';
    $finalNoRawat = $noRawatPost;
    $finalNoReg   = $noRegPost;

    try {
      while ($retryCount < $maxRetries && !$saved) {
        $pdo->beginTransaction();
        try {
          // Cek apakah no_rawat kosong atau sudah dipakai di reg_periksa / mlite_pendaftaran_oral_diagnostic
          $needNewNoRawat = ($retryCount > 0 || $finalNoRawat === '');
          if (!$needNewNoRawat) {
            $stCekReg = $pdo->prepare("SELECT 1 FROM reg_periksa WHERE no_rawat = ? LIMIT 1");
            $stCekReg->execute([$finalNoRawat]);
            $stCekOd = $pdo->prepare("SELECT 1 FROM mlite_pendaftaran_oral_diagnostic WHERE no_rawat = ? LIMIT 1");
            $stCekOd->execute([$finalNoRawat]);
            if ($stCekReg->fetchColumn() !== false || $stCekOd->fetchColumn() !== false) {
              $needNewNoRawat = true;
            }
          }
          if ($needNewNoRawat) {
            $finalNoRawat = $this->_generateNextOdNoRawat($pdo, $tglReg);
          }

          // Cek apakah no_reg kosong atau sudah terpakai pada poli & tanggal yang sama
          $needNewNoReg = ($retryCount > 0 || $finalNoReg === '');
          if (!$needNewNoReg) {
            $stCekRg1 = $pdo->prepare("SELECT 1 FROM reg_periksa WHERE kd_poli = ? AND tgl_registrasi = ? AND no_reg = ? LIMIT 1");
            $stCekRg1->execute([$targetOdPoli, $tglReg, $finalNoReg]);
            $stCekRg2 = $pdo->prepare("SELECT 1 FROM mlite_pendaftaran_oral_diagnostic WHERE kd_poli = ? AND tgl_registrasi = ? AND no_reg = ? LIMIT 1");
            $stCekRg2->execute([$targetOdPoli, $tglReg, $finalNoReg]);
            if ($stCekRg1->fetchColumn() !== false || $stCekRg2->fetchColumn() !== false) {
              $needNewNoReg = true;
            }
          }
          if ($needNewNoReg) {
            $finalNoReg = $this->_generateNextOdNoReg($pdo, $targetOdPoli, $tglReg);
          }

          $insertData = [
            'no_reg'         => $finalNoReg,
            'no_rawat'       => $finalNoRawat,
            'tgl_registrasi' => $tglReg,
            'jam_reg'        => $jamReg,
            'kd_dokter'      => $kdDokter,
            'no_rkm_medis'   => $noRm,
            'kd_poli'        => $targetOdPoli,
            'p_jawab'        => '-',
            'almt_pj'        => '-',
            'hubunganpj'     => '-',
            'biaya_reg'      => $biayaReg,
            'stts'           => 'Belum',
            'stts_daftar'    => $rawSttsDaftar,
            'status_lanjut'  => 'Ralan',
            'kd_pj'          => $kdPj,
            'umurdaftar'     => $umur_daftar,
            'sttsumur'       => $status_umur,
            'status_bayar'   => 'Belum Bayar',
            'status_poli'    => 'Lama',
          ];

          $qOd = $this->db('mlite_pendaftaran_oral_diagnostic')->save($insertData);
          if (!$qOd) {
            throw new \RuntimeException('Gagal menyimpan ke tabel pendaftaran Oral Diagnostic.');
          }
          $qReg = $this->db('reg_periksa')->save($insertData);
          if (!$qReg) {
            throw new \RuntimeException('Gagal menyimpan ke tabel reg_periksa.');
          }

          $pdo->commit();
          $saved = true;
        } catch (\Throwable $e) {
          if ($pdo->inTransaction()) {
            $pdo->rollBack();
          }
          $code = (string)$e->getCode();
          $msgLow = strtolower($e->getMessage());
          if (($code === '23000' || strpos($msgLow, 'duplicate entry') !== false) && strpos($msgLow, 'foreign key') === false) {
            $retryCount++;
            $finalNoRawat = '';
            $finalNoReg = '';
            usleep(100000);
            continue;
          }
          $lastError = $e->getMessage();
          break;
        }
      }
    } finally {
      KuotaDokterService::releaseLock($pdo, $lockKey);
    }

    if ($saved) {
      try {
        KuotaDokterService::syncStagingPasienBaruByOfficialRm(
          $pdo,
          $noRm,
          '',
          '',
          (string)$this->core->getUserInfo('username', null, true),
          true
        );
      } catch (\Throwable $eStg) {
      }
      try {
        KuotaDokterService::logPendaftaran($pdo, [
          'tanggal_periksa' => $tglReg,
          'no_rawat'        => $finalNoRawat,
          'no_rkm_medis'    => $noRm,
          'kd_poli'         => (string)$targetOdPoli,
          'kd_dokter'       => $kdDokter,
          'sumber'          => ($targetOdPoli === $this->oral_diagnostic_integrasi ? 'Loket OD Integrasi (Coass)' : 'Loket Oral Diagnostic'),
          'username'        => (string)$this->core->getUserInfo('username', null, true),
          'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
        ]);
      } catch (\Throwable $eLog) {
      }
      echo json_encode([
        'status'   => 'success',
        'no_rawat' => $finalNoRawat,
        'no_reg'   => $finalNoReg,
      ]);
    } else {
      echo json_encode([
        'status' => 'error',
        'msg'    => htmlspecialchars($lastError ?: 'Gagal menyimpan data pendaftaran Oral Diagnostic.', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      ]);
    }

    exit();
  }

  public function postStatusRawat()
  {
    $datetime = date('Y-m-d H:i:s');
    $no_rawat = $_POST['no_rawat'] ?? '';
    if (strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    $stts = $_POST['stts'] ?? '';

    if (empty($no_rawat) || empty($stts)) {
      exit();
    }

    $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    $tgl_reg = $reg['tgl_registrasi'] ?? date('Y-m-d');
    $rm = $reg['no_rkm_medis'] ?? '';

    $antrian_loket = $this->db('mlite_antrian_loket')
      ->where('no_rkm_medis', $rm)
      ->where('postdate', $tgl_reg)
      ->oneArray();

    $is_hadir = $antrian_loket && (!empty($antrian_loket['end_time']) || !empty($antrian_loket['start_time']));

    // Jika belum hadir di pendaftaran, hanya status Batal atau Berkas Dikirim yang diizinkan
    if (!$is_hadir && !in_array($stts, ['Batal', 'Berkas Dikirim'])) {
      header('HTTP/1.1 400 Bad Request');
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 'error',
        'message' => 'Status rawat tidak dapat diubah karena pasien belum ditandai Hadir di pendaftaran.'
      ]);
      exit();
    }

    $cek = $this->db('mutasi_berkas')->where('no_rawat', $no_rawat)->oneArray();
    if ($stts == 'Berkas Dikirim') {
      if (!$cek) {
        $this->db('mutasi_berkas')->save([
          'no_rawat' => htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'status' => 'Sudah Dikirim',
          'dikirim' => $datetime,
          'diterima' => '1900-01-01 00:00:00',
          'kembali' => '1900-01-01 00:00:00',
          'tidakada' => '1900-01-01 00:00:00',
          'ranap' => '1900-01-01 00:00:00'
        ]);
      } else {
        $this->db('mutasi_berkas')->where('no_rawat', $no_rawat)->save([
          'status' => 'Sudah Dikirim',
          'dikirim' => $datetime
        ]);
      }
      if ($reg && $reg['stts'] == 'Berkas Diterima') {
        $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => 'Belum']);
        $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->save(['stts' => 'Belum']);
      }
    } else if ($stts == 'Berkas Diterima') {
      if (!$cek) {
        $this->db('mutasi_berkas')->save([
          'no_rawat' => htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'status' => 'Sudah Diterima',
          'dikirim' => '1900-01-01 00:00:00',
          'diterima' => $datetime,
          'kembali' => '1900-01-01 00:00:00',
          'tidakada' => '1900-01-01 00:00:00',
          'ranap' => '1900-01-01 00:00:00'
        ]);
      } else {
        $this->db('mutasi_berkas')->where('no_rawat', $no_rawat)->save([
          'status' => 'Sudah Diterima',
          'diterima' => $datetime
        ]);
      }
      $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => 'Berkas Diterima']);
      $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->save(['stts' => 'Berkas Diterima']);
    } else {
      $allowed_stts = ['Belum', 'Sudah', 'Batal', 'Berkas Diterima', 'Dirujuk', 'Meninggal', 'Dirawat', 'Pulang Paksa'];
      if (in_array($stts, $allowed_stts)) {
        $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => $stts]);
        $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->save(['stts' => $stts]);
      }
    }
    exit();
  }

  public function postStatusLanjut()
  {
    $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
      'status_lanjut' => $_POST['status_lanjut']
    ]);
    $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $_POST['no_rawat'])->save([
      'status_lanjut' => $_POST['status_lanjut']
    ]);
    exit();
  }

  public function postUbahDokter()
  {
    $role = $this->core->getUserInfo('role');
    if ($role != 'admin' && $role != 'paramedis') {
      echo json_encode(['status' => 'error', 'message' => 'Role Anda tidak diizinkan mengubah dokter']);
      exit();
    }

    $no_rawat = $_POST['no_rawat'] ?? '';
    $kd_dokter = $_POST['kd_dokter'] ?? '';

    if (empty($no_rawat) || empty($kd_dokter)) {
      echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap']);
      exit();
    }

    // Check if data exists
    $count1 = $this->db('rawat_jl_dr')->where('no_rawat', $no_rawat)->count();
    $count2 = $this->db('rawat_jl_pr')->where('no_rawat', $no_rawat)->count();
    $count3 = $this->db('rawat_jl_drpr')->where('no_rawat', $no_rawat)->count();
    $count4 = $this->db('pemeriksaan_ralan')->where('no_rawat', $no_rawat)->count();
    $count5 = $this->db('resep_obat')->where('no_rawat', $no_rawat)->count();

    if (($count1 + $count2 + $count3 + $count4 + $count5) > 0) {
      echo json_encode(['status' => 'error', 'message' => 'Kunjungan sudah memiliki rincian tindakan atau data lainnya. Dokter tidak dapat diubah.']);
      exit();
    }

    $regPreview = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    if (!$regPreview) {
      echo json_encode(['status' => 'error', 'message' => 'Data kunjungan tidak ditemukan.']);
      exit();
    }

    $pdo = $this->db()->pdo();
    if (($_POST['override_kuota'] ?? '') === '1') {
      KuotaDokterService::ensureLogTable($pdo);
    }

    $lockKey = KuotaDokterService::acquireLock(
      $pdo,
      KuotaDokterService::buildLockKey($pdo, [
        'kd_dokter' => $kd_dokter,
        'kd_poli'   => $regPreview['kd_poli'] ?? '',
        'tanggal'   => $regPreview['tgl_registrasi'] ?? date('Y-m-d'),
      ])
    );
    if ($lockKey === null && KuotaDokterService::wasLockTimedOut()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'code' => 'LOCK_BUSY', 'message' => 'Sedang memproses pendaftaran lain pada jadwal dokter ini. Silakan coba beberapa detik lagi.']);
      exit();
    }

    $pdo->beginTransaction();
    try {
      $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
      $pendingOverride = null;
      $perDokter = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');
      $newNoReg = $reg ? (string)($reg['no_reg'] ?? '') : '';
      if ($reg && ($reg['kd_dokter'] ?? '') !== $kd_dokter) {
        $cekKuota = KuotaDokterService::cek($pdo, [
          'kd_dokter'        => $kd_dokter,
          'kd_poli'          => $reg['kd_poli'] ?? '',
          'tanggal'          => $reg['tgl_registrasi'] ?? date('Y-m-d'),
          'no_rkm_medis'     => $reg['no_rkm_medis'] ?? '',
          'exclude_no_rawat' => $no_rawat,
          'kd_pj'            => (string)($reg['kd_pj'] ?? ''),
          'per_dokter'       => true,
        ]);
        if (!empty($cekKuota['dibatasi']) && empty($cekKuota['boleh'])) {
          $isOverride = (($_POST['override_kuota'] ?? '') === '1');
          $alasanOverride = trim((string)($_POST['override_alasan'] ?? ''));
          $canOverrideRole = KuotaDokterService::canOverrideRole($role);
          if ($isOverride && $alasanOverride !== '') {
            if (!$canOverrideRole) {
              $pdo->rollBack();
              KuotaDokterService::releaseLock($pdo, $lockKey);
              echo json_encode([
                'status'       => 'error',
                'code'         => 'OVERRIDE_FORBIDDEN',
                'can_override' => false,
                'message'      => 'Hanya akun Role Admin atau Medis/Dokter yang berhak melakukan Override Kuota Cito.',
              ]);
              exit();
            }
            $pendingOverride = [
              'modul'               => 'oral_diagnostic',
              'aksi'                => 'ubah_dokter',
              'tanggal_periksa'     => $reg['tgl_registrasi'] ?? date('Y-m-d'),
              'kd_poli'             => $reg['kd_poli'] ?? '',
              'kd_dokter'           => $kd_dokter,
              'no_rawat'            => $no_rawat,
              'no_rkm_medis'        => $reg['no_rkm_medis'] ?? '',
              'kuota_jadwal'        => (int)($cekKuota['kuota'] ?? 0),
              'terpakai_sebelumnya' => (int)($cekKuota['terpakai'] ?? 0),
              'alasan'              => $alasanOverride,
              'username'            => (string)$this->core->getUserInfo('username', null, true),
            ];
          } else {
            $pdo->rollBack();
            KuotaDokterService::releaseLock($pdo, $lockKey);
            echo json_encode([
              'status'       => 'error',
              'code'         => 'QUOTA_FULL',
              'can_override' => $canOverrideRole,
              'message'      => $cekKuota['pesan'],
              'kuota_info'   => $cekKuota,
            ]);
            exit();
          }
        }
      }

      $od = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->oneArray();
      if ($od) {
        $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->save(['kd_dokter' => $kd_dokter]);
      }

      if ($reg) {
        if (($reg['kd_dokter'] ?? '') !== $kd_dokter) {
          $newNoReg = KuotaDokterService::resolveNoRegOnUpdate(
            $pdo,
            (string)($reg['kd_dokter'] ?? ''),
            (string)($reg['kd_poli'] ?? ''),
            $kd_dokter,
            (string)($reg['kd_poli'] ?? ''),
            (string)($reg['tgl_registrasi'] ?? date('Y-m-d')),
            (string)($reg['no_reg'] ?? ''),
            $perDokter,
            $no_rawat,
            (string)($reg['no_rkm_medis'] ?? '')
          );
        }
        $regSave = ['kd_dokter' => $kd_dokter];
        $bkSave  = ['kd_dokter' => $kd_dokter];
        if ($newNoReg !== '' && $newNoReg !== (string)($reg['no_reg'] ?? '')) {
          $regSave['no_reg'] = $newNoReg;
          $bkSave['no_reg']  = $newNoReg;
        }
        $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save($regSave);

        if (isset($reg['no_rkm_medis']) && isset($reg['tgl_registrasi'])) {
          $this->db('booking_registrasi')
            ->where('no_rkm_medis', $reg['no_rkm_medis'])
            ->where('tanggal_periksa', $reg['tgl_registrasi'])
            ->save($bkSave);
        }
      }

      if ($pendingOverride !== null) {
        KuotaDokterService::logOverride($pdo, $pendingOverride);
      }
      $pdo->commit();
      if ($reg) {
        KuotaDokterService::logPendaftaran($pdo, [
          'tanggal_periksa' => (string)($reg['tgl_registrasi'] ?? date('Y-m-d')),
          'no_rawat'        => $no_rawat,
          'no_rkm_medis'    => (string)($reg['no_rkm_medis'] ?? ''),
          'kd_poli'         => (string)($reg['kd_poli'] ?? ''),
          'kd_dokter'       => $kd_dokter,
          'sumber'          => 'Oral Diagnostic (Ubah Dokter)',
          'username'        => (string)$this->core->getUserInfo('username', null, true),
          'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
        ]);
      }
      echo json_encode(['status' => 'success', 'message' => 'Dokter berhasil diubah']);
    } catch (\Throwable $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      echo json_encode(['status' => 'error', 'message' => 'Gagal mengubah dokter: ' . $e->getMessage()]);
    } finally {
      KuotaDokterService::releaseLock($pdo, $lockKey);
    }
    exit();
  }

  public function postCheckinPasien()
  {
    $no_rawat = $_POST['no_rawat'] ?? '';
    if (strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tgl_registrasi = $_POST['tgl_registrasi'] ?? date('Y-m-d');
    $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();

    if (empty($no_rawat) || empty($no_rkm_medis)) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Data nomor rawat atau no RM tidak lengkap']);
      exit();
    }

    $now_time = date('H:i:s');
    $no_reg = !empty($reg['no_reg']) ? $reg['no_reg'] : '1';

    $cek = $this->db('mlite_antrian_loket')
      ->where('no_rkm_medis', $no_rkm_medis)
      ->where('postdate', $tgl_registrasi)
      ->oneArray();

    if (!$cek) {
      $this->db('mlite_antrian_loket')->save([
        'type' => 'Poli',
        'noantrian' => $no_reg,
        'postdate' => $tgl_registrasi,
        'start_time' => $now_time,
        'end_time' => $now_time,
        'no_rkm_medis' => $no_rkm_medis,
        'status' => 2
      ]);
    } else {
      $this->db('mlite_antrian_loket')
        ->where('kd', $cek['kd'])
        ->save([
          'start_time' => (!empty($cek['start_time']) && $cek['start_time'] != '00:00:00') ? $cek['start_time'] : $now_time,
          'end_time' => $now_time,
          'status' => 2
        ]);
    }

    // Jika ada mlite_antrian_referensi, simpan langsung Task 1 dan Task 2
    $antrol = $this->db('mlite_antrian_referensi')
      ->where('tanggal_periksa', $tgl_registrasi)
      ->where('no_rkm_medis', $no_rkm_medis)
      ->oneArray();

    if (!$antrol) {
      $p = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
      if ($p && !empty($p['no_peserta'])) {
        $antrol = $this->db('mlite_antrian_referensi')
          ->where('tanggal_periksa', $tgl_registrasi)
          ->where('nomor_kartu', $p['no_peserta'])
          ->oneArray();
      }
    }

    if ($antrol && !empty($antrol['kodebooking'])) {
      $kb = $antrol['kodebooking'];
      $checkinMs = strtotime($tgl_registrasi . ' ' . $now_time) * 1000;
      $t3 = $this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kb)->where('taskid', '3')->oneArray();
      if (!$t3) {
        $this->db('mlite_antrian_referensi_taskid')->save([
          'tanggal_periksa' => $tgl_registrasi,
          'nomor_referensi' => $kb,
          'taskid' => 3,
          'waktu' => $checkinMs,
          'status' => 'Belum',
          'keterangan' => 'Check-In Hadir'
        ]);
      } elseif ($t3['status'] != 'Sudah') {
        $this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kb)->where('taskid', '3')->save([
          'waktu' => $checkinMs
        ]);
      }
    }

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 'success',
      'message' => 'Pasien berhasil di-check-in hadir pada jam ' . $now_time,
      'checkin_time' => $now_time
    ]);
    exit();
  }

  public function postBatalCheckinPasien()
  {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tgl_registrasi = $_POST['tgl_registrasi'] ?? date('Y-m-d');

    if (!empty($no_rkm_medis)) {
      $cek = $this->db('mlite_antrian_loket')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->where('postdate', $tgl_registrasi)
        ->oneArray();
      if ($cek) {
        if ($cek['type'] === 'Poli') {
          $this->db('mlite_antrian_loket')->where('kd', $cek['kd'])->delete();
        } else {
          $this->db('mlite_antrian_loket')->where('kd', $cek['kd'])->save([
            'status' => 0,
            'end_time' => '00:00:00'
          ]);
        }
      }

      $antrol = $this->db('mlite_antrian_referensi')
        ->where('tanggal_periksa', $tgl_registrasi)
        ->where('no_rkm_medis', $no_rkm_medis)
        ->oneArray();

      if (!$antrol) {
        $p = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        if ($p && !empty($p['no_peserta'])) {
          $antrol = $this->db('mlite_antrian_referensi')
            ->where('tanggal_periksa', $tgl_registrasi)
            ->where('nomor_kartu', $p['no_peserta'])
            ->oneArray();
        }
      }

      if ($antrol && !empty($antrol['kodebooking'])) {
        $kb = $antrol['kodebooking'];
        $this->db('mlite_antrian_referensi_taskid')
          ->where('nomor_referensi', $kb)
          ->where('taskid', '1')
          ->where('status', '!=', 'Sudah')
          ->delete();
        $this->db('mlite_antrian_referensi_taskid')
          ->where('nomor_referensi', $kb)
          ->where('taskid', '2')
          ->where('status', '!=', 'Sudah')
          ->delete();
        $this->db('mlite_antrian_referensi_taskid')
          ->where('nomor_referensi', $kb)
          ->where('taskid', '3')
          ->where('status', '!=', 'Sudah')
          ->delete();
      }
    }

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 'success',
      'message' => 'Status kehadiran / check-in pasien berhasil dibatalkan'
    ]);
    exit();
  }

  public function postPanggilPasien()
  {
    $no_rawat = $_POST['no_rawat'] ?? '';
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $kd_poli = $_POST['kd_poli'] ?? '';
    $kd_dokter = $_POST['kd_dokter'] ?? '';
    $no_reg = $_POST['no_reg'] ?? '';
    $nm_pasien = $_POST['nm_pasien'] ?? '';
    $nm_poli = $_POST['nm_poli'] ?? '';
    $now_time = date('H:i:s');
    $tgl = date('Y-m-d');

    if (!empty($no_rawat)) {
      $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
      if ($reg) {
        $tgl = $reg['tgl_registrasi'];
        if ($reg['stts'] == 'Belum') {
          $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => 'Berkas Diterima']);
        }
      }
    }

    // Update state panggilan untuk Display TV Poliklinik
    $display_fields = [
      'panggil_poli_nomor' => $no_reg,
      'panggil_poli_nama' => $nm_pasien,
      'panggil_poli_tujuan' => $nm_poli,
      'panggil_poli_kd_poli' => $kd_poli,
      'panggil_poli_waktu' => (string)time()
    ];
    foreach ($display_fields as $fld => $fval) {
      $check_setting = $this->db('mlite_settings')->where('module', 'anjungan')->where('field', $fld)->oneArray();
      if ($check_setting) {
        $this->db('mlite_settings')->where('module', 'anjungan')->where('field', $fld)->save(['value' => $fval]);
      } else {
        $this->db('mlite_settings')->save(['module' => 'anjungan', 'field' => $fld, 'value' => $fval]);
      }
    }

    // Catat Task ID 4 untuk BPJS Antrean
    if (!empty($no_rkm_medis)) {
      $antrol = $this->db('mlite_antrian_referensi')
        ->where('tanggal_periksa', $tgl)
        ->where('no_rkm_medis', $no_rkm_medis)
        ->oneArray();

      if (!$antrol) {
        $p = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        if ($p && !empty($p['no_peserta'])) {
          $antrol = $this->db('mlite_antrian_referensi')
            ->where('tanggal_periksa', $tgl)
            ->where('nomor_kartu', $p['no_peserta'])
            ->oneArray();
        }
      }

      if ($antrol && !empty($antrol['kodebooking'])) {
        $kb = $antrol['kodebooking'];
        $nowMs = time() * 1000;
        $t4 = $this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kb)->where('taskid', '4')->oneArray();
        if (!$t4) {
          $this->db('mlite_antrian_referensi_taskid')->save([
            'tanggal_periksa' => $tgl,
            'nomor_referensi' => $kb,
            'taskid' => 4,
            'waktu' => $nowMs,
            'status' => 'Belum',
            'keterangan' => ''
          ]);
        }
      }
    }

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 'success',
      'message' => 'Panggilan pasien nomor ' . $no_reg . ' (' . $nm_pasien . ') berhasil dikirim ke layar antrean.'
    ]);
    exit();
  }

  private function _generateNextNoRawat($tgl_registrasi)
  {
    return $this->_generateNextOdNoRawat($this->db()->pdo(), (string)$tgl_registrasi);
  }

  private function _extractLinkedTargetNoRawat($rujukanRow): string
  {
    if (!is_array($rujukanRow) || empty($rujukanRow['isi_rujukan'])) {
      return '';
    }
    if (preg_match('/\[NR:(20\d{2}\/\d{2}\/\d{2}\/\d+)\]/', (string)$rujukanRow['isi_rujukan'], $m)) {
      return trim((string)$m[1]);
    }
    return '';
  }

  private function _hasVisitActivity(\PDO $pdo, string $targetNoRawat): bool
  {
    if ($targetNoRawat === '') {
      return false;
    }
    try {
      $stBayar = $pdo->prepare("SELECT status_bayar FROM reg_periksa WHERE no_rawat = ? LIMIT 1");
      $stBayar->execute([$targetNoRawat]);
      if ((string)$stBayar->fetchColumn() === 'Sudah Bayar') {
        return true;
      }
      $tables = [
        'mlite_billing',
        'rawat_jl_dr',
        'rawat_jl_pr',
        'rawat_jl_drpr',
        'resep_obat',
        'detail_pemberian_obat',
        'periksa_lab',
        'periksa_radiologi',
      ];
      foreach ($tables as $tbl) {
        try {
          $st = $pdo->prepare("SELECT 1 FROM `{$tbl}` WHERE no_rawat = ? LIMIT 1");
          $st->execute([$targetNoRawat]);
          if ($st->fetchColumn() !== false) {
            return true;
          }
        } catch (\Throwable $eTbl) {
        }
      }
    } catch (\Throwable $e) {
    }
    return false;
  }

  private function _resolveSepLockInfo($sep): array
  {
    $out = [
      'locked'              => false,
      'no_sep'              => '',
      'kd_poli_bpjs'        => '',
      'nm_poli_bpjs'        => '',
      'kd_poli_rs_list'     => [],
      'kd_poli_rs_default'  => '',
      'kd_dokter_rs_default'=> '',
    ];
    if (!is_array($sep) || empty($sep['no_sep'])) {
      return $out;
    }
    $sepPoliBpjs = strtoupper(trim((string)($sep['kdpolitujuan'] ?? '')));
    if ($sepPoliBpjs === '') {
      return $out;
    }

    $odPoliBpjs = '';
    try {
      $mapOd = $this->db('maping_poli_bpjs')->where('kd_poli_rs', $this->oral_diagnostic)->oneArray();
      if ($mapOd && !empty($mapOd['kd_poli_bpjs'])) {
        $odPoliBpjs = strtoupper(trim((string)$mapOd['kd_poli_bpjs']));
      }
    } catch (\Throwable $e) {
    }
    if ($odPoliBpjs !== '' && $sepPoliBpjs === $odPoliBpjs) {
      return $out;
    }

    $mappedPolis = [];
    $nmPoliDisplay = trim((string)($sep['nmpolitujuan'] ?? ''));
    try {
      $rowsMap = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $sepPoliBpjs)->toArray();
      foreach ($rowsMap as $mp) {
        $kdRs = trim((string)($mp['kd_poli_rs'] ?? ''));
        if ($kdRs !== '' && $kdRs !== (string)$this->oral_diagnostic && !in_array($kdRs, $mappedPolis, true)) {
          $mappedPolis[] = $kdRs;
        }
        if ($nmPoliDisplay === '' && !empty($mp['nm_poli_bpjs'])) {
          $nmPoliDisplay = trim((string)$mp['nm_poli_bpjs']);
        }
      }
    } catch (\Throwable $e) {
    }
    if (empty($mappedPolis)) {
      return $out;
    }

    $kdDokterRsDefault = '';
    $kdDokterBpjs = trim((string)(!empty($sep['kddpjppelayanan']) ? $sep['kddpjppelayanan'] : ($sep['kddpdjp'] ?? '')));
    if ($kdDokterBpjs !== '') {
      try {
        $mapDok = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kdDokterBpjs)->oneArray();
        if ($mapDok && !empty($mapDok['kd_dokter'])) {
          $kdDokterRsDefault = trim((string)$mapDok['kd_dokter']);
        }
      } catch (\Throwable $e) {
      }
    }

    $nmPoliRsDefault = '';
    try {
      $pRowDef = $this->db('poliklinik')->where('kd_poli', $mappedPolis[0])->oneArray();
      if ($pRowDef && !empty($pRowDef['nm_poli'])) {
        $nmPoliRsDefault = trim((string)$pRowDef['nm_poli']);
      }
    } catch (\Throwable $e) {
    }

    $out['locked'] = true;
    $out['no_sep'] = trim((string)$sep['no_sep']);
    $out['kd_poli_bpjs'] = $sepPoliBpjs;
    $out['nm_poli_bpjs'] = $nmPoliRsDefault !== '' ? $nmPoliRsDefault : ($nmPoliDisplay !== '' ? $nmPoliDisplay : $sepPoliBpjs);
    $out['kd_poli_rs_list'] = $mappedPolis;
    $out['kd_poli_rs_default'] = $mappedPolis[0];
    $out['kd_dokter_rs_default'] = $kdDokterRsDefault;
    return $out;
  }

  private function _transferSepToTargetNoRawat(\PDO $pdo, string $odNoRawat, string $targetNoRawat, string $targetKdPoli): void
  {
    if ($odNoRawat === '' || $targetNoRawat === '' || $odNoRawat === $targetNoRawat) {
      return;
    }
    try {
      $sep = $this->db('bridging_sep')->where('no_rawat', $odNoRawat)->oneArray();
      if (!$sep || empty($sep['no_sep'])) {
        return;
      }
      $odPoliBpjs = '';
      $mapOd = $this->db('maping_poli_bpjs')->where('kd_poli_rs', $this->oral_diagnostic)->oneArray();
      if ($mapOd && !empty($mapOd['kd_poli_bpjs'])) {
        $odPoliBpjs = strtoupper(trim((string)$mapOd['kd_poli_bpjs']));
      }
      $sepPoli = strtoupper(trim((string)($sep['kdpolitujuan'] ?? '')));
      // Pindahkan SEP ke no_rawat poli spesialis tujuan bila SEP memang ditujukan ke poli spesialis (bukan poli OD)
      if ($sepPoli === '' || $odPoliBpjs === '' || $sepPoli !== $odPoliBpjs) {
        $stUpdSep = $pdo->prepare("UPDATE bridging_sep SET no_rawat = ? WHERE no_rawat = ?");
        $stUpdSep->execute([$targetNoRawat, $odNoRawat]);
        try {
          $stUpdSepInt = $pdo->prepare("UPDATE bridging_sep_internal SET no_rawat = ? WHERE no_rawat = ?");
          $stUpdSepInt->execute([$targetNoRawat, $odNoRawat]);
        } catch (\Throwable $eInt) {
        }
      }
    } catch (\Throwable $e) {
    }
  }

  public function postSetPoliTujuan()
  {
    $no_rawat = trim((string)($_POST['no_rawat'] ?? ''));
    $kd_poli = trim((string)($_POST['kd_poli'] ?? ''));
    $kd_dokter = trim((string)($_POST['kd_dokter'] ?? ''));

    if (!empty($no_rawat) && !empty($kd_poli)) {
      $pdo = $this->db()->pdo();

      // Pastikan kode poli & dokter yang diterima adalah kode master SIMRS (bukan kode BPJS)
      if (!$this->db('poliklinik')->where('kd_poli', $kd_poli)->oneArray()) {
        try {
          $mpFix = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->toArray();
          foreach ($mpFix as $mpr) {
            $kRs = trim((string)($mpr['kd_poli_rs'] ?? ''));
            if ($kRs !== '' && !$this->_isOdPoli($kRs) && $this->db('poliklinik')->where('kd_poli', $kRs)->oneArray()) {
              $kd_poli = $kRs;
              break;
            }
          }
        } catch (\Throwable $eMpFix) {
        }
      }
      if ($kd_dokter !== '' && !$this->db('dokter')->where('kd_dokter', $kd_dokter)->oneArray()) {
        try {
          $mdFix = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
          if ($mdFix && !empty($mdFix['kd_dokter']) && $this->db('dokter')->where('kd_dokter', $mdFix['kd_dokter'])->oneArray()) {
            $kd_dokter = trim((string)$mdFix['kd_dokter']);
          }
        } catch (\Throwable $eMdFix) {
        }
      }

      $curr_preview = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
      if (!$curr_preview) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Data registrasi Oral Diagnostic tidak ditemukan.']);
        exit();
      }
      $tglReg = (string)($curr_preview['tgl_registrasi'] ?? date('Y-m-d'));
      $targetDokterPreview = !empty($kd_dokter) ? $kd_dokter : ($curr_preview['kd_dokter'] ?? '');
      if (($_POST['override_kuota'] ?? '') === '1') {
        KuotaDokterService::ensureLogTable($pdo);
      }

      $lockKey = KuotaDokterService::acquireLock(
        $pdo,
        KuotaDokterService::buildLockKey($pdo, [
          'kd_dokter' => $targetDokterPreview,
          'kd_poli'   => $kd_poli,
          'tanggal'   => $tglReg,
        ])
      );
      if ($lockKey === null && KuotaDokterService::wasLockTimedOut()) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'code' => 'LOCK_BUSY', 'message' => 'Sedang memproses pendaftaran lain pada jadwal dokter ini. Silakan coba beberapa detik lagi.']);
        exit();
      }

      $pdo->beginTransaction();
      try {
        $curr_reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
        $targetDokter = !empty($kd_dokter) ? $kd_dokter : ($curr_reg['kd_dokter'] ?? '');
        $noRm = (string)($curr_reg['no_rkm_medis'] ?? '');
        $perDokter = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');

        // Cek apakah kunjungan OD ini sudah pernah dirujuk ke no_rawat poli tujuan sebelumnya (anti-dobel bila petugas koreksi poli/dokter)
        $cek_rujukan = $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $no_rawat)->oneArray();
        $existingTargetNr = $this->_extractLinkedTargetNoRawat($cek_rujukan);
        $existingTargetReg = ($existingTargetNr !== '')
          ? $this->db('reg_periksa')->where('no_rawat', $existingTargetNr)->where('stts', '!=', 'Batal')->oneArray()
          : null;

        // Kunci keras poli tujuan sesuai SEP jika SEP BPJS sudah terbit untuk poli spesialis (Opsi B)
        $activeSep = $this->db('bridging_sep')->where('no_rawat', $no_rawat)->oneArray();
        if (empty($activeSep) && $existingTargetNr !== '') {
          $activeSep = $this->db('bridging_sep')->where('no_rawat', $existingTargetNr)->oneArray();
        }
        $sepLock = $this->_resolveSepLockInfo($activeSep);
        if ($sepLock['locked'] && !empty($sepLock['kd_poli_rs_list']) && !in_array($kd_poli, $sepLock['kd_poli_rs_list'], true)) {
          $pdo->rollBack();
          KuotaDokterService::releaseLock($pdo, $lockKey);
          header('Content-Type: application/json');
          echo json_encode([
            'status'  => 'error',
            'code'    => 'SEP_POLI_LOCKED',
            'message' => 'Poli tujuan dikunci sesuai SEP (' . $sepLock['no_sep'] . ' — ' . $sepLock['nm_poli_bpjs'] . '). Jika ingin merujuk ke poli lain, ubah atau hapus SEP di menu VClaim terlebih dahulu.',
          ]);
          exit();
        }

        $odRowOrigin = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->oneArray();
        $odOriginPoli = $this->_normalizeOdUnit(
          ($odRowOrigin['kd_poli'] ?? '') !== '' ? $odRowOrigin['kd_poli'] : ($curr_reg['kd_poli'] ?? ''),
          false
        );

        // Pengaman 1 (Staging MJKN): bila pasien hari ini sudah terlanjur punya reg_periksa aktif di poli tujuan (mis. dari verifikasi staging)
        $preExistingPoliReg = null;
        if (empty($existingTargetReg) && !$this->_isOdPoli($kd_poli) && $noRm !== '') {
          $preExistingPoliReg = $this->db('reg_periksa')
            ->where('no_rkm_medis', $noRm)
            ->where('tgl_registrasi', $tglReg)
            ->where('kd_poli', $kd_poli)
            ->where('no_rawat', '!=', $no_rawat)
            ->where('stts', '!=', 'Batal')
            ->oneArray();
        }

        // Pengaman 2 (Data legacy sebelum deploy): bila no_rawat OD dulu sudah terlanjur ditimpa ke poli lain (tanpa tag [NR:...])
        $isLegacyAlreadyMoved = (
          empty($existingTargetReg)
          && empty($preExistingPoliReg)
          && !$this->_isOdPoli($curr_reg['kd_poli'] ?? '')
        );

        // Bila target poli adalah poli OD asal sendiri, cukup perbarui dokter pada no_rawat OD (tidak perlu membuat kunjungan kedua ke OD)
        $isSameAsOdPoli = ($kd_poli === $odOriginPoli);
        $canReuseExistingTarget = (
          !$isSameAsOdPoli
          && !empty($existingTargetReg)
          && (
            (($existingTargetReg['kd_poli'] ?? '') === $kd_poli && ($existingTargetReg['kd_dokter'] ?? '') === $targetDokter)
            || !$this->_hasVisitActivity($pdo, $existingTargetNr)
          )
        );

        $compareReg = $canReuseExistingTarget
          ? $existingTargetReg
          : (!empty($preExistingPoliReg) ? $preExistingPoliReg : ($isLegacyAlreadyMoved ? $curr_reg : null));
        $isChangedTarget = !$compareReg
          || (($compareReg['kd_poli'] ?? '') !== $kd_poli)
          || (($compareReg['kd_dokter'] ?? '') !== $targetDokter);

        $pendingOverride = null;
        if (!$isSameAsOdPoli && $isChangedTarget && !empty($targetDokter)) {
          $cekKuota = KuotaDokterService::cek($pdo, [
            'kd_dokter'        => $targetDokter,
            'kd_poli'          => $kd_poli,
            'tanggal'          => $tglReg,
            'no_rkm_medis'     => $noRm,
            'exclude_no_rawat' => $canReuseExistingTarget ? $existingTargetNr : (!empty($preExistingPoliReg) ? (string)$preExistingPoliReg['no_rawat'] : $no_rawat),
            'kd_pj'            => (string)($curr_reg['kd_pj'] ?? ''),
            'per_dokter'       => true,
          ]);
          if (!empty($cekKuota['dibatasi']) && empty($cekKuota['boleh'])) {
            $isOverride = (($_POST['override_kuota'] ?? '') === '1');
            $alasanOverride = trim((string)($_POST['override_alasan'] ?? ''));
            $canOverrideRole = KuotaDokterService::canOverrideRole($this->core->getUserInfo('role', null, true));
            if ($isOverride && $alasanOverride !== '') {
              if (!$canOverrideRole) {
                $pdo->rollBack();
                KuotaDokterService::releaseLock($pdo, $lockKey);
                header('Content-Type: application/json');
                echo json_encode([
                  'status'       => 'error',
                  'code'         => 'OVERRIDE_FORBIDDEN',
                  'can_override' => false,
                  'message'      => 'Hanya akun Role Admin atau Medis/Dokter yang berhak melakukan Override Kuota Cito.',
                ]);
                exit();
              }
              $pendingOverride = [
                'modul'               => 'oral_diagnostic',
                'aksi'                => 'set_poli_tujuan',
                'tanggal_periksa'     => $tglReg,
                'kd_poli'             => $kd_poli,
                'kd_dokter'           => $targetDokter,
                'no_rawat'            => $no_rawat,
                'no_rkm_medis'        => $noRm,
                'kuota_jadwal'        => (int)($cekKuota['kuota'] ?? 0),
                'terpakai_sebelumnya' => (int)($cekKuota['terpakai'] ?? 0),
                'alasan'              => $alasanOverride,
                'username'            => (string)$this->core->getUserInfo('username', null, true),
              ];
            } else {
              $pdo->rollBack();
              KuotaDokterService::releaseLock($pdo, $lockKey);
              header('Content-Type: application/json');
              echo json_encode([
                'status'       => 'error',
                'code'         => 'QUOTA_FULL',
                'can_override' => $canOverrideRole,
                'message'      => $cekKuota['pesan'],
                'kuota_info'   => $cekKuota,
              ]);
              exit();
            }
          }
        }

        $targetNoRawat = $no_rawat;
        $targetNoReg = (string)($curr_reg['no_reg'] ?? '');

        if ($isSameAsOdPoli) {
          if (!empty($kd_dokter)) {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['kd_dokter' => $kd_dokter]);
            $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->save(['kd_dokter' => $kd_dokter]);
          }
        } elseif ($isLegacyAlreadyMoved) {
          // Kunjungan legacy sebelum deploy: update di tempat agar tidak menduplikasi no_rawat spesialis
          $updLegacy = ['kd_poli' => $kd_poli];
          if (!empty($kd_dokter)) {
            $updLegacy['kd_dokter'] = $kd_dokter;
          }
          if ($isChangedTarget) {
            $newNoRegLegacy = KuotaDokterService::resolveNoRegOnUpdate(
              $pdo,
              (string)($curr_reg['kd_dokter'] ?? ''),
              (string)($curr_reg['kd_poli'] ?? ''),
              $targetDokter,
              $kd_poli,
              $tglReg,
              $targetNoReg,
              $perDokter,
              $no_rawat,
              $noRm
            );
            if ($newNoRegLegacy !== '' && $newNoRegLegacy !== $targetNoReg) {
              $updLegacy['no_reg'] = $newNoRegLegacy;
              $targetNoReg = $newNoRegLegacy;
            }
          }
          $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save($updLegacy);
        } elseif (!empty($preExistingPoliReg)) {
          // Tautkan ke reg_periksa poli tujuan yang sudah ada hari ini (mis. dari verifikasi staging MJKN) agar tidak dobel
          $targetNoRawat = (string)$preExistingPoliReg['no_rawat'];
          $targetNoReg = (string)($preExistingPoliReg['no_reg'] ?? '');
          $updPre = [];
          if (!empty($kd_dokter) && ($preExistingPoliReg['kd_dokter'] ?? '') !== $kd_dokter) {
            $updPre['kd_dokter'] = $kd_dokter;
            $newNoRegPre = KuotaDokterService::resolveNoRegOnUpdate(
              $pdo,
              (string)($preExistingPoliReg['kd_dokter'] ?? ''),
              (string)($preExistingPoliReg['kd_poli'] ?? ''),
              $targetDokter,
              $kd_poli,
              $tglReg,
              $targetNoReg,
              $perDokter,
              $targetNoRawat,
              $noRm
            );
            if ($newNoRegPre !== '' && $newNoRegPre !== $targetNoReg) {
              $updPre['no_reg'] = $newNoRegPre;
              $targetNoReg = $newNoRegPre;
            }
          }
          if (($preExistingPoliReg['status_bayar'] ?? '') !== 'Sudah Bayar' && floatval($preExistingPoliReg['biaya_reg'] ?? 0) > 0) {
            $updPre['biaya_reg'] = 0;
          }
          if (!empty($updPre)) {
            $this->db('reg_periksa')->where('no_rawat', $targetNoRawat)->save($updPre);
          }
          $odCurrStts = (string)($curr_reg['stts'] ?? 'Belum');
          if (in_array($odCurrStts, ['Belum', 'Berkas Diterima'], true)) {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => 'Dirujuk']);
          }
        } elseif ($canReuseExistingTarget) {
          // Perbarui no_rawat poli tujuan yang sudah ada (belum ada tindakan/pembayaran) agar tidak terduplikasi
          $targetNoRawat = $existingTargetNr;
          $targetNoReg = (string)($existingTargetReg['no_reg'] ?? '');
          if ($isChangedTarget) {
            $updTarget = ['kd_poli' => $kd_poli, 'kd_dokter' => $targetDokter];
            $newNoRegTarget = KuotaDokterService::resolveNoRegOnUpdate(
              $pdo,
              (string)($existingTargetReg['kd_dokter'] ?? ''),
              (string)($existingTargetReg['kd_poli'] ?? ''),
              $targetDokter,
              $kd_poli,
              $tglReg,
              $targetNoReg,
              $perDokter,
              $targetNoRawat,
              $noRm
            );
            if ($newNoRegTarget !== '' && $newNoRegTarget !== $targetNoReg) {
              $updTarget['no_reg'] = $newNoRegTarget;
              $targetNoReg = $newNoRegTarget;
            }
            $this->db('reg_periksa')->where('no_rawat', $targetNoRawat)->save($updTarget);
          }
        } else {
          // Buat no_rawat baru terpisah untuk poli rujukan tujuan (biaya_reg = 0, kunjungan OD lama tetap utuh)
          $reservedNoReg = ($noRm !== '' && $noRm !== '-')
            ? KuotaDokterService::resolveExistingPatientNoReg($pdo, $targetDokter, $kd_poli, $tglReg, $noRm, $perDokter)
            : null;
          $targetNoReg = $reservedNoReg ?: KuotaDokterService::nextNoRegTerpadu($pdo, $targetDokter, $kd_poli, $tglReg, $perDokter);

          $insertedTarget = false;
          $newNoRawat = '';
          $lastInsErr = '';
          $sttsDaftarSafe = trim((string)($curr_reg['stts_daftar'] ?? 'Lama'));
          if (!in_array($sttsDaftarSafe, ['-', 'Lama', 'Baru'], true)) {
            $sttsDaftarSafe = 'Lama';
          }
          $sttsUmurSafe = trim((string)($curr_reg['sttsumur'] ?? 'Th'));
          if (!in_array($sttsUmurSafe, ['Th', 'Bl', 'Hr'], true)) {
            $sttsUmurSafe = 'Th';
          }
          $tsTgl = strtotime($tglReg);
          $nrPrefix = date('Y/m/d', $tsTgl !== false ? $tsTgl : time()) . '/';
          $lastAttemptNum = 0;

          for ($attempt = 0; $attempt < 10; $attempt++) {
            $candNr = $this->_generateNextNoRawat($tglReg);
            $candSuffix = (strpos($candNr, $nrPrefix) === 0) ? substr($candNr, strlen($nrPrefix)) : '';
            $candNum = ctype_digit($candSuffix) ? (int)$candSuffix : 1;
            if ($candNum <= $lastAttemptNum) {
              $candNum = $lastAttemptNum + 1;
            }
            $lastAttemptNum = $candNum;
            $newNoRawat = $nrPrefix . sprintf('%06d', $candNum);

            try {
              $savedNew = $this->db('reg_periksa')->save([
                'no_reg'        => $targetNoReg,
                'no_rawat'      => $newNoRawat,
                'tgl_registrasi'=> $tglReg,
                'jam_reg'       => date('H:i:s'),
                'kd_dokter'     => $targetDokter,
                'no_rkm_medis'  => $noRm,
                'kd_poli'       => $kd_poli,
                'p_jawab'       => (string)($curr_reg['p_jawab'] ?? '-'),
                'almt_pj'       => (string)($curr_reg['almt_pj'] ?? '-'),
                'hubunganpj'    => (string)($curr_reg['hubunganpj'] ?? '-'),
                'biaya_reg'     => 0,
                'stts'          => 'Belum',
                'stts_daftar'   => $sttsDaftarSafe,
                'status_lanjut' => 'Ralan',
                'kd_pj'         => (string)($curr_reg['kd_pj'] ?? ''),
                'umurdaftar'    => (int)($curr_reg['umurdaftar'] ?? 0),
                'sttsumur'      => $sttsUmurSafe,
                'status_bayar'  => 'Belum Bayar',
                'status_poli'   => 'Lama',
              ]);
              if ($savedNew) {
                $insertedTarget = true;
                break;
              }
            } catch (\Throwable $eIns) {
              $lastInsErr = $eIns->getMessage();
              $errLow = strtolower($lastInsErr);
              $isDupKey = (
                ((string)$eIns->getCode() === '23000' && strpos($errLow, 'foreign key') === false)
                || strpos($errLow, 'duplicate entry') !== false
                || strpos($errLow, 'unique constraint') !== false
              );
              if ($isDupKey) {
                usleep(50000);
                continue;
              }
              throw $eIns;
            }
          }
          if (!$insertedTarget || $newNoRawat === '') {
            throw new \RuntimeException('Gagal membuat nomor rawat baru untuk poli tujuan.' . ($lastInsErr !== '' ? ' Detail: ' . $lastInsErr : ''));
          }
          $targetNoRawat = $newNoRawat;

          // Kunjungan OD lama tetap utuh pada poli OD dengan status Dirujuk
          $odCurrStts = (string)($curr_reg['stts'] ?? 'Belum');
          if (in_array($odCurrStts, ['Belum', 'Berkas Diterima'], true)) {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => 'Dirujuk']);
          }
        }

        // Sinkronkan booking_registrasi (Mobile JKN) ke poli, dokter, & nomor antrean kunjungan tujuan
        if (!$isSameAsOdPoli && $noRm !== '' && $tglReg !== '') {
          $bkUpdate = ['kd_poli' => $kd_poli, 'status' => 'Terdaftar'];
          if (!empty($targetDokter)) {
            $bkUpdate['kd_dokter'] = $targetDokter;
          }
          if ($targetNoReg !== '') {
            $bkUpdate['no_reg'] = $targetNoReg;
          }
          $this->db('booking_registrasi')
            ->where('no_rkm_medis', $noRm)
            ->where('tanggal_periksa', $tglReg)
            ->where('status', '!=', 'Batal')
            ->save($bkUpdate);
        }

        // Pindahkan tautan SEP BPJS bila SEP poli spesialis terlanjur terbit di no_rawat OD
        if (!$isSameAsOdPoli && $targetNoRawat !== $no_rawat) {
          $this->_transferSepToTargetNoRawat($pdo, $no_rawat, $targetNoRawat, $kd_poli);
        }

        // Catat rujukan internal poli beserta tautan [NR:<no_rawat_tujuan>] untuk badge OD & agregasi tarif klaim Vedika
        if (!$isSameAsOdPoli) {
          try {
            if (!empty($targetDokter)) {
              $rujukPrefix = ($odOriginPoli === $this->oral_diagnostic_integrasi) ? 'Rujukan dari OD Integrasi' : 'Rujukan dari Oral Diagnostic';
              $isiRujukan = ($targetNoRawat !== $no_rawat)
                ? ($rujukPrefix . ' [NR:' . $targetNoRawat . ']')
                : $rujukPrefix;
              $rujukan_data = [
                'no_rawat'    => $no_rawat,
                'kd_poli'     => $kd_poli,
                'kd_dokter'   => $targetDokter,
                'isi_rujukan' => $isiRujukan
              ];
              if (!$cek_rujukan) {
                $this->db('mlite_rujukan_internal_poli')->save($rujukan_data);
              } else {
                $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $no_rawat)->save($rujukan_data);
              }
            }
          } catch (\Throwable $e) {
          }
          $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->save(['stts' => 'Sudah']);
        }

        if ($pendingOverride !== null) {
          $pendingOverride['no_rawat'] = $targetNoRawat;
          KuotaDokterService::logOverride($pdo, $pendingOverride);
        }
        $pdo->commit();
        // Catat mutasi_berkas.dikirim & Task ID 3 (waktu riil) pada kunjungan Poli Spesialis tujuan agar tidak bolong sebelum Task 4
        if (!$isSameAsOdPoli && $targetNoRawat !== '') {
          try {
            $nowDt = date('Y-m-d H:i:s');
            $cekMbTarget = $this->db('mutasi_berkas')->where('no_rawat', $targetNoRawat)->oneArray();
            if (!$cekMbTarget) {
              $this->db('mutasi_berkas')->save([
                'no_rawat'   => $targetNoRawat,
                'status'     => 'Sudah Dikirim',
                'dikirim'    => $nowDt,
                'diterima'   => '0000-00-00 00:00:00',
                'kembali'    => '0000-00-00 00:00:00',
                'tidakada'   => '0000-00-00 00:00:00',
                'ranap'      => '0000-00-00 00:00:00',
              ]);
            } elseif (empty($cekMbTarget['dikirim']) || $cekMbTarget['dikirim'] <= '1970-01-01 00:00:00') {
              $this->db('mutasi_berkas')->where('no_rawat', $targetNoRawat)->save([
                'status'  => 'Sudah Dikirim',
                'dikirim' => $nowDt,
              ]);
            }
            if ($noRm !== '' && $tglReg !== '') {
              $antrolT3 = $this->db('mlite_antrian_referensi')
                ->where('tanggal_periksa', $tglReg)
                ->where('no_rkm_medis', $noRm)
                ->oneArray();
              if ($antrolT3 && !empty($antrolT3['kodebooking'])) {
                $kbT3 = $antrolT3['kodebooking'];
                $existT3 = $this->db('mlite_antrian_referensi_taskid')
                  ->where('nomor_referensi', $kbT3)
                  ->where('taskid', '3')
                  ->oneArray();
                if (!$existT3) {
                  $this->db('mlite_antrian_referensi_taskid')->save([
                    'tanggal_periksa' => $tglReg,
                    'nomor_referensi' => $kbT3,
                    'taskid'          => 3,
                    'waktu'           => (int) round(microtime(true) * 1000),
                    'status'          => 'Belum',
                    'keterangan'      => 'Rujukan OD ke Poli Tujuan',
                  ]);
                }
              }
            }
          } catch (\Throwable $eT3) {
          }
        }
        KuotaDokterService::logPendaftaran($pdo, [
          'tanggal_periksa' => $tglReg,
          'no_rawat'        => $targetNoRawat,
          'no_rkm_medis'    => $noRm,
          'kd_poli'         => $kd_poli,
          'kd_dokter'       => $targetDokter,
          'sumber'          => ($odOriginPoli === $this->oral_diagnostic_integrasi ? 'OD Integrasi (Rujuk Poli)' : 'Oral Diagnostic (Rujuk Poli)'),
          'username'        => (string)$this->core->getUserInfo('username', null, true),
          'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
        ]);
        header('Content-Type: application/json');
        $msgResp = ($targetNoRawat !== $no_rawat)
          ? ('Poli tujuan pelayanan berhasil disimpan (No. Rawat baru: ' . $targetNoRawat . ').')
          : 'Poli tujuan pelayanan berhasil disimpan.';
        echo json_encode([
          'status'          => 'success',
          'message'         => $msgResp,
          'no_rawat_tujuan' => $targetNoRawat,
        ]);
      } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan Poli Tujuan Pelayanan: ' . $e->getMessage()]);
      } finally {
        KuotaDokterService::releaseLock($pdo, $lockKey);
      }
    } else {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Poliklinik tujuan tidak boleh kosong.']);
    }

    exit();
  }

  public function anyPasien()
  {
    if (isset($_POST['cari'])) {
      $cari = htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $pasien = $this->db('pasien')
        ->like('no_rkm_medis', '%' . $cari . '%')
        ->orLike('nm_pasien', '%' . $cari . '%')
        ->asc('no_rkm_medis')
        ->limit(10)
        ->toArray();
      $pasien = array_slice(\Systems\Lib\PasienMergeService::filterOutMergedRows($this->db()->pdo(), $pasien), 0, 5);
    }
    echo $this->draw('pasien.html', ['pasien' => htmlspecialchars_array($pasien ?? [])]);
    exit();
  }

  public function getAntrian()
  {
    $settings = $this->settings('settings');
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
    $rawat_jalan = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rawat', htmlspecialchars($_GET['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
      ->oneArray();
    if ($rawat_jalan) {
      $rawat_jalan['no_reg_display'] = KuotaDokterService::formatNomorAntrean($this->db()->pdo(), (string)$rawat_jalan['kd_poli'], (string)$rawat_jalan['no_reg']);
    }
    echo $this->draw('antrian.html', ['rawat_jalan' => htmlspecialchars_array($rawat_jalan)]);
    exit();
  }

  public function postHapus()
  {
    $no_rawat = $_POST['no_rawat'] ?? '';
    if (empty($no_rawat)) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'No rawat tidak ditemukan']);
      exit();
    }

    // Tabel yang tidak punya ON DELETE CASCADE — harus dihapus manual dulu
    $checkTables = [
      'rawat_jl_dr' => 'Tindakan Dokter Rawat Jalan',
      'rawat_jl_pr' => 'Tindakan Paramedis Rawat Jalan',
      'rawat_jl_drpr' => 'Tindakan Dokter & Paramedis Rawat Jalan',
      'rawat_inap_dr' => 'Tindakan Dokter Rawat Inap',
      'rawat_inap_pr' => 'Tindakan Paramedis Rawat Inap',
      'rawat_inap_drpr' => 'Tindakan Dokter & Paramedis Rawat Inap',
      'resep_obat' => 'Resep Obat',
      'resep_pulang' => 'Resep Pulang',
      'obat_racikan' => 'Obat Racikan',
      'operasi' => 'Data Operasi',
      'periksa_lab' => 'Pemeriksaan Laboratorium',
      'periksa_radiologi' => 'Pemeriksaan Radiologi',
      'permintaan_lab' => 'Permintaan Laboratorium',
      'tambahan_biaya' => 'Tambahan Biaya',
      'bridging_sep' => 'SEP / Bridging BPJS',
      'nota_inap' => 'Nota Rawat Inap',
      'nota_jalan' => 'Nota Rawat Jalan',
    ];

    $blocked = [];
    $pdo = $this->db()->pdo();
    foreach ($checkTables as $table => $label) {
      try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE no_rawat = ?");
        $stmt->execute([$no_rawat]);
        $count = (int) $stmt->fetchColumn();
        if ($count > 0) {
          $blocked[] = "$label ($count data)";
        }
      } catch (\Exception $e) {
        // tabel tidak ada, skip
      }
    }

    if (!empty($blocked)) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 'blocked',
        'message' => 'Data kunjungan ini tidak dapat dihapus karena masih memiliki data terkait',
        'data' => $blocked,
      ]);
      exit();
    }

    // Tidak ada data terkait — aman untuk dihapus
    try {
      // Hapus child records spesifik oral diagnostic
      $stmt = $pdo->prepare("DELETE FROM mlite_pendaftaran_oral_diagnostic WHERE no_rawat = ?");
      $stmt->execute([$no_rawat]);

      // Hapus data utama
      $stmt = $pdo->prepare("DELETE FROM reg_periksa WHERE no_rawat = ?");
      $stmt->execute([$no_rawat]);
      $deleted = $stmt->rowCount();

      header('Content-Type: application/json');
      if ($deleted > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Data berhasil dihapus']);
      } else {
        echo json_encode(['status' => 'error', 'message' => 'Data tidak ditemukan atau sudah dihapus']);
      }
    } catch (\Exception $e) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus: ' . $e->getMessage()]);
    }
    exit();
  }

  public function postSaveDetail()
  {
    if (($_POST['kat'] ?? '') == 'tindakan') {
      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $kd_jenis_prw = trim((string) ($_POST['kd_jenis_prw'] ?? ''));
      $provider = trim((string) ($_POST['provider'] ?? ''));
      $kode_provider = trim((string) ($_POST['kode_provider'] ?? ''));
      $kode_provider2 = trim((string) ($_POST['kode_provider2'] ?? ''));

      if ($no_rawat === '' || $kd_jenis_prw === '') {
        echo json_encode(['status' => 'error', 'message' => 'Nomor rawat atau tindakan belum dipilih.']);
        exit();
      }

      $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $kd_jenis_prw)->oneArray();
      if (!$jns_perawatan) {
        echo json_encode(['status' => 'error', 'message' => 'Data tindakan tidak ditemukan.']);
        exit();
      }

      if (!in_array($provider, ['rawat_jl_dr', 'rawat_jl_pr', 'rawat_jl_drpr'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Silakan pilih Jenis Provider terlebih dahulu.']);
        exit();
      }

      if (($provider === 'rawat_jl_dr' || $provider === 'rawat_jl_drpr') && $kode_provider === '') {
        $kunj = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->oneArray();
        if (empty($kunj['kd_dokter'])) {
          $kunj = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
        }
        $kode_provider = trim((string) ($kunj['kd_dokter'] ?? ''));
        if ($kode_provider === '') {
          echo json_encode(['status' => 'error', 'message' => 'Silakan pilih Nama Dokter terlebih dahulu.']);
          exit();
        }
      }

      if (($provider === 'rawat_jl_pr' || $provider === 'rawat_jl_drpr') && $kode_provider2 === '') {
        $login_nip = trim((string) $this->core->getUserInfo('username', null, true));
        if ($login_nip !== '' && $this->db('petugas')->where('nip', $login_nip)->where('status', '1')->oneArray()) {
          $kode_provider2 = $login_nip;
        } else {
          echo json_encode(['status' => 'error', 'message' => 'Silakan pilih Nama Perawat/Petugas terlebih dahulu.']);
          exit();
        }
      }

      try {
        if ($provider == 'rawat_jl_dr') {
          $this->db('rawat_jl_dr')->save([
            'no_rawat' => $no_rawat,
            'kd_jenis_prw' => $kd_jenis_prw,
            'kd_dokter' => $kode_provider,
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam_rawat' => $_POST['jam_rawat'],
            'material' => $jns_perawatan['material'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_tindakandr' => $jns_perawatan['tarif_tindakandr'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya_rawat' => $jns_perawatan['total_byrdr'],
            'stts_bayar' => 'Belum'
          ]);
        }
        if ($provider == 'rawat_jl_pr') {
          $this->db('rawat_jl_pr')->save([
            'no_rawat' => $no_rawat,
            'kd_jenis_prw' => $kd_jenis_prw,
            'nip' => $kode_provider2,
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam_rawat' => $_POST['jam_rawat'],
            'material' => $jns_perawatan['material'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_tindakanpr' => $jns_perawatan['tarif_tindakanpr'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya_rawat' => $jns_perawatan['total_byrpr'],
            'stts_bayar' => 'Belum'
          ]);
        }
        if ($provider == 'rawat_jl_drpr') {
          $this->db('rawat_jl_drpr')->save([
            'no_rawat' => $no_rawat,
            'kd_jenis_prw' => $kd_jenis_prw,
            'kd_dokter' => $kode_provider,
            'nip' => $kode_provider2,
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam_rawat' => $_POST['jam_rawat'],
            'material' => $jns_perawatan['material'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_tindakandr' => $jns_perawatan['tarif_tindakandr'],
            'tarif_tindakanpr' => $jns_perawatan['tarif_tindakanpr'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya_rawat' => $jns_perawatan['total_byrdrpr'],
            'stts_bayar' => 'Belum'
          ]);
        }
      } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan tindakan: ' . $e->getMessage()]);
        exit();
      }
    }
    if ($_POST['kat'] == 'radiologi') {
      $maxRetries = 5;
      $retryCount = 0;
      $success = false;
      $lastRadError = null;

      while ($retryCount < $maxRetries && !$success) {
        $this->db()->pdo()->beginTransaction();
        try {
          $cek_rad_all = $this->db('permintaan_radiologi')->where('no_rawat', $_POST['no_rawat'])->where('tgl_permintaan', date('Y-m-d'))->where('tgl_sampel', '=', '0000-00-00')->where('status', 'ralan')->toArray();
          $target_noorder = false;
          if (!empty($cek_rad_all)) {
            foreach ($cek_rad_all as $rad) {
              $sudah_ada = $this->db('permintaan_pemeriksaan_radiologi')->where('noorder', $rad['noorder'])->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
              if (!$sudah_ada) {
                $target_noorder = $rad['noorder'];
                break;
              }
            }
          }

          if (!$target_noorder) {
            $prefix_rad = 'PR' . date('Ymd');
            $urut = $this->db('permintaan_radiologi')
              ->like('noorder', $prefix_rad . '%')
              ->nextRightNumber('noorder', 4);
            $noorder = $prefix_rad . sprintf('%04d', $urut + $retryCount);

            $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
            $dokter_perujuk = !empty($_POST['kode_provider']) ? $_POST['kode_provider'] : $reg_periksa['kd_dokter'];

            $permintaan_rad = $this->db('permintaan_radiologi')
              ->save([
                'noorder' => $noorder,
                'no_rawat' => $_POST['no_rawat'],
                'tgl_permintaan' => $_POST['tgl_perawatan'],
                'jam_permintaan' => $_POST['jam_rawat'],
                'tgl_sampel' => '0000-00-00',
                'jam_sampel' => '00:00:00',
                'tgl_hasil' => '0000-00-00',
                'jam_hasil' => '00:00:00',
                'dokter_perujuk' => $dokter_perujuk,
                'status' => 'ralan',
                'informasi_tambahan' => $_POST['informasi_tambahan'] ?? '',
                'diagnosa_klinis' => $_POST['diagnosa_klinis'] ?? ''
              ]);
            $this->db('permintaan_pemeriksaan_radiologi')
              ->save([
                'noorder' => $noorder,
                'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                'stts_bayar' => 'Belum'
              ]);

          } else {
            $this->db('permintaan_pemeriksaan_radiologi')
              ->save([
                'noorder' => $target_noorder,
                'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                'stts_bayar' => 'Belum'
              ]);
          }
          $this->db()->pdo()->commit();
          $success = true;
        } catch (\Exception $e) {
          $this->db()->pdo()->rollBack();
          if ($e->getCode() == '23000') {
            $lastRadError = $e;
            $retryCount++;
            usleep(100000);
            continue;
          }
          throw $e;
        }
      }
      if (!$success) {
        $detail = $lastRadError ? $lastRadError->getMessage() : 'data sudah ada pada order dan tidak dapat ditambahkan ulang.';
        echo json_encode([
          'status' => 'error',
          'message' => 'Gagal menyimpan permintaan radiologi: ' . $detail
        ]);
        exit();
      }
    }
    exit();
  }

  public function postHapusDetail()
  {
    if ($_POST['provider'] == 'rawat_jl_dr') {
      $this->db('rawat_jl_dr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
    }
    if ($_POST['provider'] == 'rawat_jl_pr') {
      $this->db('rawat_jl_pr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
    }
    if ($_POST['provider'] == 'rawat_jl_drpr') {
      $this->db('rawat_jl_drpr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
    }
    exit();
  }

  public function postHapusPermintaanRad()
  {
    $this->db('permintaan_radiologi')
      ->where('noorder', $_POST['noorder'])
      ->where('no_rawat', $_POST['no_rawat'])
      ->delete();
    exit();
  }

  public function anyRincian()
  {
    $rows_rawat_jl_dr = $this->db('rawat_jl_dr')->where('no_rawat', $_POST['no_rawat'])->toArray();
    $rows_rawat_jl_pr = $this->db('rawat_jl_pr')->where('no_rawat', $_POST['no_rawat'])->toArray();
    $rows_rawat_jl_drpr = $this->db('rawat_jl_drpr')->where('no_rawat', $_POST['no_rawat'])->toArray();

    $jumlah_total = 0;
    $rawat_jl_dr = [];
    $rawat_jl_pr = [];
    $rawat_jl_drpr = [];
    $i = 1;

    if ($rows_rawat_jl_dr) {
      foreach ($rows_rawat_jl_dr as $row) {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
        $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
        $jumlah_total = $jumlah_total + $row['biaya_rawat'];
        $row['provider'] = 'rawat_jl_dr';
        $rawat_jl_dr[] = $row;
      }
    }

    if ($rows_rawat_jl_pr) {
      foreach ($rows_rawat_jl_pr as $row) {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
        $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
        $jumlah_total = $jumlah_total + $row['biaya_rawat'];
        $row['provider'] = 'rawat_jl_pr';
        $rawat_jl_pr[] = $row;
      }
    }

    if ($rows_rawat_jl_drpr) {
      foreach ($rows_rawat_jl_drpr as $row) {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
        $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
        $jumlah_total = $jumlah_total + $row['biaya_rawat'];
        $row['provider'] = 'rawat_jl_drpr';
        $rawat_jl_drpr[] = $row;
      }
    }

    $rows_radiologi = $this->db('permintaan_radiologi')
      ->join('permintaan_pemeriksaan_radiologi', 'permintaan_pemeriksaan_radiologi.noorder=permintaan_radiologi.noorder')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('permintaan_radiologi.status', 'ralan')
      ->toArray();
    $jumlah_total_rad = 0;
    $radiologi = [];

    if ($rows_radiologi) {
      foreach ($rows_radiologi as $row) {
        $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
        $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
        $row['kelas'] = $jns_perawatan['kelas'];
        $row['total_byr'] = $jns_perawatan['total_byr'];
        $jumlah_total_rad += $jns_perawatan['total_byr'];
        $radiologi[] = $row;
      }
    }
    echo $this->draw('rincian.html', ['rawat_jl_dr' => $rawat_jl_dr, 'rawat_jl_pr' => $rawat_jl_pr, 'rawat_jl_drpr' => $rawat_jl_drpr, 'jumlah_total' => $jumlah_total, 'jumlah_total_rad' => $jumlah_total_rad, 'radiologi' => htmlspecialchars_array($radiologi), 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
    exit();
  }

  public function anySoap()
  {

    $prosedurs = $this->db('prosedur_pasien')
      ->where('no_rawat', $_POST['no_rawat'])
      ->asc('prioritas')
      ->toArray();
    $prosedur = [];
    foreach ($prosedurs as $row) {
      $icd9 = $this->db('icd9')->where('kode', $row['kode'])->oneArray();
      $row['nama'] = $icd9['deskripsi_panjang'];
      $prosedur[] = $row;
    }
    $diagnosas = $this->db('diagnosa_pasien')
      ->where('no_rawat', $_POST['no_rawat'])
      ->asc('prioritas')
      ->toArray();
    $diagnosa = [];
    foreach ($diagnosas as $row) {
      $icd10 = $this->db('penyakit')->where('kd_penyakit', $row['kd_penyakit'])->oneArray();
      $row['nama'] = $icd10['nm_penyakit'];
      $diagnosa[] = $row;
    }

    $rows = $this->db('pemeriksaan_ralan')
      ->where('no_rawat', $_POST['no_rawat'])
      ->toArray();
    $od_reg = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $_POST['no_rawat'])->oneArray();
    if (empty($od_reg)) {
      $od_reg = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
    }
    $i = 1;
    $row['nama_petugas'] = '';
    $row['departemen_petugas'] = '';
    $result = [];
    $is_dokter_cache = [];
    $check_dokter = function ($nip) use (&$is_dokter_cache) {
      if (!isset($is_dokter_cache[$nip])) {
        $dok = $this->db('dokter')->where('kd_dokter', $nip)->oneArray();
        $is_dokter_cache[$nip] = !empty($dok);
      }
      return $is_dokter_cache[$nip];
    };

    foreach ($rows as $row) {
      $row['nomor'] = $i++;
      $row['nama_petugas'] = $this->core->getPegawaiInfo('nama', $row['nip']);
      $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen', $row['nip']));
      $row['stts_daftar'] = $od_reg['stts_daftar'] ?? 'Lama';
      if (empty($row['kasus_poli'])) {
        $row['kasus_poli'] = $od_reg['status_poli'] ?? 'Lama';
      }
      $row['status_poli'] = $row['kasus_poli'];
      $row['is_dokter'] = $check_dokter($row['nip']);

      $ref_id = str_replace('/', '', $row['no_rawat']) . str_replace('-', '', $row['tgl_perawatan']) . str_replace(':', '', $row['jam_rawat']);
      $row['sign_ref_id'] = $ref_id;
      try {
        $sig = $this->db('mlite_esignatures')->where('ref_type', 'soap_ralan')->where('ref_id', $ref_id)->desc('id')->oneArray();
        if ($sig) {
          $row['is_signed'] = true;
          $row['signature_hash'] = $sig['signature_hash'];
        } else {
          $row['is_signed'] = false;
        }
      } catch (\Throwable $e) {
        $row['is_signed'] = false;
      }

      $result[] = $row;
    }

    $rows_ranap = $this->db('pemeriksaan_ranap')
      ->where('no_rawat', $_POST['no_rawat'])
      ->toArray();
    $result_ranap = [];
    foreach ($rows_ranap as $row) {
      $row['nomor'] = $i++;
      $row['nama_petugas'] = $this->core->getPegawaiInfo('nama', $row['nip']);
      $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen', $row['nip']));
      $row['stts_daftar'] = $od_reg['stts_daftar'] ?? 'Lama';
      $row['status_poli'] = $od_reg['status_poli'] ?? 'Lama';

      $ref_id = str_replace('/', '', $row['no_rawat']) . str_replace('-', '', $row['tgl_perawatan']) . str_replace(':', '', $row['jam_rawat']);
      $row['sign_ref_id'] = $ref_id;
      try {
        $sig = $this->db('mlite_esignatures')->where('ref_type', 'soap_ranap')->where('ref_id', $ref_id)->desc('id')->oneArray();
        if ($sig) {
          $row['is_signed'] = true;
          $row['signature_hash'] = $sig['signature_hash'];
        } else {
          $row['is_signed'] = false;
        }
      } catch (\Throwable $e) {
        $row['is_signed'] = false;
      }

      $result_ranap[] = $row;
    }

    echo $this->draw('soap.html', [
      'pemeriksaan' => htmlspecialchars_array($result),
      'pemeriksaan_ranap' => htmlspecialchars_array($result_ranap),
      'diagnosa' => htmlspecialchars_array($diagnosa),
      'prosedur' => htmlspecialchars_array($prosedur),
      'admin_mode' => $this->settings->get('settings.admin_mode'),
      'current_user' => $this->core->getUserInfo('username')
    ]);
    exit();
  }

  public function postSaveSOAP()
  {
    $_POST['nip'] = $this->core->getUserInfo('username', null, true);

    // Simpan kasus_poli ke tabel pemeriksaan_ralan, dan status_poli ke tabel reg_periksa
    $kasus_poli = 'Lama';
    if (isset($_POST['kasus_poli']) && !empty($_POST['kasus_poli'])) {
      $kasus_poli = $_POST['kasus_poli'];
    } elseif (isset($_POST['status_poli']) && !empty($_POST['status_poli'])) {
      $kasus_poli = $_POST['status_poli'];
    }

    // Fail-safe jika tabel pemeriksaan_ralan di database belum di-ALTER kasus_poli
    static $has_kasus_poli = null;
    if ($has_kasus_poli === null) {
      try {
        $col = $this->db()->pdo()->query("SHOW COLUMNS FROM `pemeriksaan_ralan` LIKE 'kasus_poli'")->fetch();
        $has_kasus_poli = !empty($col);
      } catch (\Throwable $e) {
        $has_kasus_poli = false;
      }
    }

    if ($has_kasus_poli) {
      $_POST['kasus_poli'] = $kasus_poli;
    } else {
      unset($_POST['kasus_poli']);
    }

    $status_poli = $kasus_poli;
    unset($_POST['status_poli']);

    $stts_daftar = '';
    if (isset($_POST['stts_daftar'])) {
      $stts_daftar = $_POST['stts_daftar'];
      unset($_POST['stts_daftar']);
    }

    // Sanitize fields to prevent MySQL strict mode errors (Data truncated / NOT NULL)
    $valid_kesadaran = ['Compos Mentis', 'Somnolence', 'Sopor', 'Coma'];
    if (empty($_POST['kesadaran']) || !in_array($_POST['kesadaran'], $valid_kesadaran)) {
      $_POST['kesadaran'] = 'Compos Mentis';
    }
    if (empty($_POST['tensi']))
      $_POST['tensi'] = '-';
    if (empty($_POST['spo2']))
      $_POST['spo2'] = '-';
    if (empty($_POST['lingkar_perut']))
      $_POST['lingkar_perut'] = '-';
    if (empty($_POST['gcs']))
      $_POST['gcs'] = '-';
    if (empty($_POST['penilaian']))
      $_POST['penilaian'] = '-';
    if (empty($_POST['rtl']))
      $_POST['rtl'] = '-';
    if (empty($_POST['instruksi']))
      $_POST['instruksi'] = '-';
    if (empty($_POST['evaluasi']))
      $_POST['evaluasi'] = '-';

    $cek = $this->db('pemeriksaan_ralan')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('tgl_perawatan', $_POST['tgl_perawatan'])
      ->where('jam_rawat', $_POST['jam_rawat'])
      ->oneArray();

    if (!$cek) {
      $this->db('pemeriksaan_ralan')->save($_POST);
    } else {
      $this->db('pemeriksaan_ralan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->save($_POST);
    }

    $save_reg = [];
    if ($status_poli != '')
      $save_reg['status_poli'] = $status_poli;
    if ($stts_daftar != '')
      $save_reg['stts_daftar'] = $stts_daftar;
    if (!empty($save_reg)) {
      $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save($save_reg);
      $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $_POST['no_rawat'])->save($save_reg);
    }

    exit();
  }

  public function postAutofillpemeriksaan()
  {
    $no_rawat = $_POST['no_rawat'] ?? '';
    $reg = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $no_rawat)->oneArray();
    if (empty($reg)) {
      $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    }

    if (empty($reg)) {
      header('Content-Type: application/json');
      echo json_encode([]);
      exit();
    }

    $mapPemeriksaan = function ($row) {
      return [
        'tensi' => $row['tensi'] ?? '-',
        'suhu_tubuh' => $row['suhu_tubuh'] ?? '',
        'nadi' => $row['nadi'] ?? '',
        'respirasi' => $row['respirasi'] ?? '',
        'tinggi' => $row['tinggi'] ?? '',
        'berat' => $row['berat'] ?? '',
        'kesadaran' => !empty($row['kesadaran']) ? $row['kesadaran'] : 'Compos Mentis',
        'spo2' => $row['spo2'] ?? '',
        'gcs' => $row['gcs'] ?? '',
        'alergi' => $row['alergi'] ?? '',
        'lingkar_perut' => $row['lingkar_perut'] ?? '-',
        'keluhan' => $row['keluhan'] ?? '',
        'pemeriksaan' => $row['pemeriksaan'] ?? '',
        'penilaian' => $row['penilaian'] ?? '',
        'rtl' => $row['rtl'] ?? '',
        'kasus_poli' => $row['kasus_poli'] ?? 'Lama'
      ];
    };

    $current = $this->db('pemeriksaan_ralan')
      ->where('no_rawat', $no_rawat)
      ->desc('tgl_perawatan')
      ->desc('jam_rawat')
      ->oneArray();

    $data = [];
    if ($current) {
      $data = $mapPemeriksaan($current);
      $data['source_info'] = 'Diisi otomatis dari pemeriksaan terakhir pada kunjungan ini';
    }
    $data['stts_daftar'] = $reg['stts_daftar'] ?? 'Lama';
    if (!isset($data['kasus_poli']) || empty($data['kasus_poli'])) {
      $data['kasus_poli'] = $reg['status_poli'] ?? 'Lama';
    }
    $data['status_poli'] = $data['kasus_poli'];

    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
  }

  public function postHapusSOAP()
  {
    $this->db('pemeriksaan_ralan')->where('no_rawat', $_POST['no_rawat'])->where('tgl_perawatan', $_POST['tgl_perawatan'])->where('jam_rawat', $_POST['jam_rawat'])->delete();
    exit();
  }

  public function anyLayanan()
  {
    $poliklinik = $this->db('poliklinik')->select('kd_poli')->where('status', '1')->toArray();
    $poliklinik = array_column($poliklinik, 'kd_poli');
    if ($this->core->getUserInfo('role', null, true) != 'admin') {
      $poliklinik = array_values(array_filter(array_map('trim', explode(',', (string) $this->core->getUserInfo('cap', null, true)))));
    }
    if (empty($poliklinik)) {
      echo $this->draw('layanan.html', ['layanan' => []]);
      exit();
    }
    $layanan = $this->db('jns_perawatan')
      ->where('status', '1')
      ->like('nm_perawatan', '%' . htmlspecialchars($_POST['layanan'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '%')
      ->in('kd_poli', $poliklinik)
      ->asc('nm_perawatan')
      ->limit(50)
      ->toArray();
    echo $this->draw('layanan.html', ['layanan' => htmlspecialchars_array($layanan)]);
    exit();
  }

  public function postGetLayanan()
  {
    $layanan = $this->db('jns_perawatan')
      ->where('status', '1')
      ->where('kd_jenis_prw', $_POST['layanan'])
      ->oneArray();
    echo json_encode(htmlspecialchars_array($layanan));
    exit();
  }

  public function anyRadiologi()
  {
    $search = htmlspecialchars($_POST['radiologi'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $query = $this->db('jns_perawatan_radiologi')->where('status', '1');
    if (!empty($search)) {
      $query = $query->like('nm_perawatan', '%' . $search . '%');
    }
    $radiologi = $query->asc('nm_perawatan')->limit(100)->toArray();
    echo $this->draw('radiologi.html', ['radiologi' => htmlspecialchars_array($radiologi)]);
    exit();
  }

  public function postAturanPakai()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('master_aturan_pakai')->like('aturan', $key)->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["aturan"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      }
      echo $output;
    }

    exit();

  }

  public function anyBerkasDigital()
  {
    $berkas_digital = $this->db('berkas_digital_perawatan')->where('no_rawat', $_POST['no_rawat'])->toArray();
    echo $this->draw('berkasdigital.html', ['berkas_digital' => htmlspecialchars_array($berkas_digital)]);
    exit();
  }

  public function postSaveBerkasDigital()
  {

    if (MULTI_APP) {

      $curl = curl_init();
      $filePath = $_FILES['file']['tmp_name'];

      curl_setopt_array($curl, array(
        CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')) . '/api/berkasdigital',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => array('file' => new \CURLFILE($filePath), 'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
        CURLOPT_HTTPHEADER => array(),
      ));

      $response = curl_exec($curl);

      curl_close($curl);
      $json = json_decode($response, true);
      if ($json['status'] == 'Success') {
        echo '<br><img src="' . WEBAPPS_URL . '/berkasrawat/' . $json['msg'] . '" width="150" />';
      } else {
        echo 'Gagal menambahkan gambar';
      }

    } else {

      $dir = $this->_uploads;
      $cntr = 0;

      $image = $_FILES['file']['tmp_name'];
      $img = new \Systems\Lib\Image();
      $id = convertNorawat($_POST['no_rawat']);
      if ($img->load($image)) {
        $imgName = time() . $cntr++;
        $imgPath = $dir . '/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
        $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
        $img->save($imgPath);
        $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
        if ($query) {
          echo '<br><img src="' . WEBAPPS_URL . '/berkasrawat/' . $lokasi_file . '" width="150" />';
        }
      }
    }
    exit();

  }

  public function postProviderList()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('dokter')->like('nm_dokter', $key)->where('status', '1')->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_dokter"] . ': ' . $row["nm_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      }
      echo $output;
    }

    exit();

  }

  public function postProviderList2()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('petugas')->like('nama', $key)->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["nip"] . ': ' . $row["nama"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      }
      echo $output;
    }

    exit();

  }

  public function postCekWaktu()
  {
    echo date('H:i:s');
    exit();
  }

  public function postMaxid()
  {
    $tgl_registrasi = !empty($_POST['tgl_registrasi']) ? (string)$_POST['tgl_registrasi'] : date('Y-m-d');
    echo $this->_generateNextOdNoRawat($this->db()->pdo(), $tgl_registrasi);
    exit();
  }

  public function postMaxAntrian()
  {
    $this->_ensureOdIntegrasiPoli();
    $tgl_registrasi = !empty($_POST['tgl_registrasi']) ? (string)$_POST['tgl_registrasi'] : date('Y-m-d');
    $targetOdPoli = $this->_enforceOdUnitAccess($_POST['kd_poli'] ?? '', false);
    echo $this->_generateNextOdNoReg($this->db()->pdo(), $targetOdPoli, $tgl_registrasi);
    exit();
  }

  public function convertNorawat($text)
  {
    setlocale(LC_ALL, 'en_EN');
    $text = str_replace('/', '', trim($text));
    return $text;
  }

  public function getSepDetail($no_sep = '')
  {
    if (empty($no_sep)) {
      echo '<div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Detail SEP</h4></div><div class="modal-body"><div class="alert alert-danger">Nomor SEP tidak ditemukan atau belum dibuat.</div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button></div>';
      exit();
    }
    $sep = $this->db('bridging_sep')->where('no_sep', $no_sep)->oneArray();
    if (!$sep) {
      echo '<div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Detail SEP</h4></div><div class="modal-body"><div class="alert alert-warning">Data SEP dengan nomor <strong>' . htmlspecialchars($no_sep) . '</strong> tidak ditemukan di database lokal SIMRS. Silakan periksa kembali di menu Bridging VClaim.</div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button></div>';
      exit();
    }
    $this->tpl->set('sep', $this->tpl->noParse_array(htmlspecialchars_array($sep)));

    $potensi_prb = $this->db('bpjs_prb')->where('no_sep', $no_sep)->oneArray();
    $data_sep['potensi_prb'] = $potensi_prb['prb'] ?? null;

    $batas_rujukan = !empty($sep['tglrujukan']) ? date('Y-m-d', strtotime('+90 days', strtotime($sep['tglrujukan']))) : '-';
    $this->tpl->set('print_sep', ['batas_rujukan' => $batas_rujukan]);

    echo $this->draw('sep.detail.html', ['data_sep' => htmlspecialchars_array($data_sep)]);
    exit();
  }

  public function postSaveICD10()
  {
    $_POST['status_penyakit'] = 'Baru';
    unset($_POST['nama']);
    $this->db('diagnosa_pasien')->save($_POST);
    exit();
  }

  public function postHapusICD10()
  {
    $this->db('diagnosa_pasien')->where('no_rawat', $_POST['no_rawat'])->where('prioritas', $_POST['prioritas'])->delete();
    exit();
  }

  public function postICD10()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('penyakit')->like('kd_penyakit', $key)->orLike('nm_penyakit', $key)->asc('kd_penyakit')->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_penyakit"] . ': ' . $row["nm_penyakit"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      } else {
        $output .= '<li class="list-group-item link-class">Tidak ada yang cocok.</li>';
      }
      echo $output;
    }

    exit();

  }

  public function postSaveICD9()
  {
    unset($_POST['nama']);
    $this->db('prosedur_pasien')->save($_POST);
    exit();
  }

  public function postHapusICD9()
  {
    $this->db('prosedur_pasien')->where('no_rawat', $_POST['no_rawat'])->where('prioritas', $_POST['prioritas'])->delete();
    exit();
  }

  public function postICD9()
  {

    if (isset($_POST["query"])) {
      $output = '';
      $key = "%" . $_POST["query"] . "%";
      $rows = $this->db('icd9')->like('kode', $key)->orLike('deskripsi_panjang', $key)->asc('kode')->limit(10)->toArray();
      $output = '';
      if (count($rows)) {
        foreach ($rows as $row) {
          $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kode"] . ': ' . $row["deskripsi_panjang"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }
      } else {
        $output .= '<li class="list-group-item link-class">Tidak ada yang cocok.</li>';
      }
      echo $output;
    }

    exit();

  }

  public function getDisplayICD()
  {
    $no_rawat = $_GET['no_rawat'];
    $prosedurs = $this->db('prosedur_pasien')
      ->where('no_rawat', $no_rawat)
      ->asc('prioritas')
      ->toArray();
    $prosedur = [];
    foreach ($prosedurs as $row_prosedur) {
      $icd9 = $this->db('icd9')->where('kode', $row_prosedur['kode'])->oneArray();
      $row_prosedur['nama'] = $icd9['deskripsi_panjang'];
      $prosedur[] = $row_prosedur;
    }

    $diagnosas = $this->db('diagnosa_pasien')
      ->where('no_rawat', $no_rawat)
      ->asc('prioritas')
      ->toArray();
    $diagnosa = [];
    foreach ($diagnosas as $row_diagnosa) {
      $icd10 = $this->db('penyakit')->where('kd_penyakit', $row_diagnosa['kd_penyakit'])->oneArray();
      $row_diagnosa['nama'] = $icd10['nm_penyakit'];
      $diagnosa[] = $row_diagnosa;
    }

    echo $this->draw('display.icd.html', ['diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur)]);
    exit();
  }

  public function getSuratRujukan($no_rawat)
  {
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', revertNoRawat($no_rawat));
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
    $pasien = $this->db('pasien')
      ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
      ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
      ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
      ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
      ->where('no_rkm_medis', $no_rkm_medis)
      ->oneArray();
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $sip_dokter = $this->core->getDokterInfo('no_ijn_praktek', $kd_dokter);
    $this->tpl->set('pasien', $this->tpl->noParse_array(htmlspecialchars_array($pasien)));
    $this->tpl->set('nm_dokter', $nm_dokter);
    $this->tpl->set('sip_dokter', $sip_dokter);
    $this->tpl->set('no_rawat', revertNoRawat($no_rawat));
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($this->settings('settings'))));
    $this->tpl->set('surat', $this->db('mlite_surat_rujukan')->where('no_rawat', revertNoRawat($no_rawat))->oneArray());
    echo $this->tpl->draw(MODULES . '/oral_diagnostic/view/admin/surat.rujukan.html', true);
    exit();
  }

  public function getSuratSehat($no_rawat)
  {
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', revertNoRawat($no_rawat));
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
    $pasien = $this->db('pasien')
      ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
      ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
      ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
      ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
      ->where('no_rkm_medis', $no_rkm_medis)
      ->oneArray();
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $sip_dokter = $this->core->getDokterInfo('no_ijn_praktek', $kd_dokter);
    $this->tpl->set('pasien', $this->tpl->noParse_array(htmlspecialchars_array($pasien)));
    $this->tpl->set('nm_dokter', $nm_dokter);
    $this->tpl->set('sip_dokter', $sip_dokter);
    $this->tpl->set('no_rawat', revertNoRawat($no_rawat));
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($this->settings('settings'))));
    $this->tpl->set('surat', $this->db('mlite_surat_sehat')->where('no_rawat', revertNoRawat($no_rawat))->oneArray());
    echo $this->tpl->draw(MODULES . '/oral_diagnostic/view/admin/surat.sehat.html', true);
    exit();
  }

  public function getSuratSakit($no_rawat)
  {
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', revertNoRawat($no_rawat));
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
    $pasien = $this->db('pasien')
      ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
      ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
      ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
      ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
      ->where('no_rkm_medis', $no_rkm_medis)
      ->oneArray();
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $sip_dokter = $this->core->getDokterInfo('no_ijn_praktek', $kd_dokter);
    $this->tpl->set('pasien', $this->tpl->noParse_array(htmlspecialchars_array($pasien)));
    $this->tpl->set('nm_dokter', $nm_dokter);
    $this->tpl->set('sip_dokter', $sip_dokter);
    $this->tpl->set('no_rawat', revertNoRawat($no_rawat));
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($this->settings('settings'))));
    $this->tpl->set('surat', $this->db('mlite_surat_sakit')->where('no_rawat', revertNoRawat($no_rawat))->oneArray());
    echo $this->tpl->draw(MODULES . '/oral_diagnostic/view/admin/surat.sakit.html', true);
    exit();
  }

  public function postSimpanSuratSakit()
  {
    $query = $this->db('mlite_surat_sakit')->save([
      'nomor_surat' => $_POST['nomor_surat'],
      'no_rawat' => $_POST['no_rawat'],
      'no_rkm_medis' => $_POST['no_rkm_medis'],
      'nm_pasien' => $_POST['nm_pasien'],
      'tgl_lahir' => $_POST['tgl_lahir'],
      'umur' => $_POST['umur'],
      'jk' => $_POST['jk'],
      'alamat' => $_POST['alamat'],
      'keadaan' => $_POST['keadaan'],
      'diagnosa' => $_POST['diagnosa'],
      'lama_angka' => $_POST['lama_angka'],
      'lama_huruf' => $_POST['lama_huruf'],
      'tanggal_mulai' => $_POST['tanggal_mulai'],
      'tanggal_selesai' => $_POST['tanggal_selesai'],
      'dokter' => $_POST['dokter'],
      'petugas' => $_POST['petugas']
    ]);

    if ($query) {
      $data['status'] = 'success';
      echo json_encode(htmlspecialchars_array($data));
    } else {
      $data['status'] = 'error';
      $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      echo json_encode(htmlspecialchars_array($data));
    }

    exit();
  }

  public function postSimpanSuratSehat()
  {
    $query = $this->db('mlite_surat_sehat')->save([
      'nomor_surat' => $_POST['nomor_surat'],
      'no_rawat' => $_POST['no_rawat'],
      'no_rkm_medis' => $_POST['no_rkm_medis'],
      'nm_pasien' => $_POST['nm_pasien'],
      'tgl_lahir' => $_POST['tgl_lahir'],
      'umur' => $_POST['umur'],
      'jk' => $_POST['jk'],
      'alamat' => $_POST['alamat'],
      'tanggal' => $_POST['tanggal'],
      'berat_badan' => $_POST['berat_badan'],
      'tinggi_badan' => $_POST['tinggi_badan'],
      'tensi' => $_POST['tensi'],
      'gol_darah' => $_POST['gol_darah'],
      'riwayat_penyakit' => $_POST['riwayat_penyakit'],
      'keperluan' => $_POST['keperluan'],
      'dokter' => $_POST['dokter'],
      'petugas' => $_POST['petugas']
    ]);

    if ($query) {
      $data['status'] = 'success';
      echo json_encode(htmlspecialchars_array($data));
    } else {
      $data['status'] = 'error';
      $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      echo json_encode(htmlspecialchars_array($data));
    }

    exit();
  }

  public function postSimpanSuratRujukan()
  {
    $query = $this->db('mlite_surat_rujukan')->save([
      'nomor_surat' => $_POST['nomor_surat'],
      'no_rawat' => $_POST['no_rawat'],
      'no_rkm_medis' => $_POST['no_rkm_medis'],
      'nm_pasien' => $_POST['nm_pasien'],
      'tgl_lahir' => $_POST['tgl_lahir'],
      'umur' => $_POST['umur'],
      'jk' => $_POST['jk'],
      'alamat' => $_POST['alamat'],
      'kepada' => $_POST['kepada'],
      'di' => $_POST['di'],
      'anamnesa' => $_POST['anamnesa'],
      'pemeriksaan_fisik' => $_POST['pemeriksaan_fisik'],
      'pemeriksaan_penunjang' => $_POST['pemeriksaan_penunjang'],
      'diagnosa' => $_POST['diagnosa'],
      'terapi' => $_POST['terapi'],
      'alasan_dirujuk' => $_POST['alasan_dirujuk'],
      'dokter' => $_POST['dokter'],
      'petugas' => $_POST['petugas']
    ]);

    if ($query) {
      $data['status'] = 'success';
      echo json_encode(htmlspecialchars_array($data));
    } else {
      $data['status'] = 'error';
      $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      echo json_encode(htmlspecialchars_array($data));
    }

    exit();
  }

  public function postCetak()
  {
    $this->_ensureOdIntegrasiPoli();
    $this->db()->pdo()->exec("DELETE FROM `mlite_temporary`");

    $tgl_awal = $_POST['tgl_awal'];
    $tgl_akhir = $_POST['tgl_akhir'];
    $unit_od = $this->_enforceOdUnitAccess($_POST['unit_od'] ?? 'OD', true);
    $poli_integrasi = ($unit_od === $this->oral_diagnostic) ? '' : trim((string) ($_POST['poli_integrasi'] ?? ''));
    $poliWhere = ($unit_od === 'ALL')
      ? "`kd_poli` IN ('{$this->oral_diagnostic}', '{$this->oral_diagnostic_integrasi}')"
      : "`kd_poli` = '{$unit_od}'";

    $extraWhere = '';
    $params = [$tgl_awal, $tgl_akhir];
    if ($poli_integrasi === '__BELUM__') {
      $extraWhere = " AND NOT EXISTS (SELECT 1 FROM `mlite_rujukan_internal_poli` rj WHERE rj.`no_rawat` = `mlite_pendaftaran_oral_diagnostic`.`no_rawat` AND rj.`kd_poli` != `mlite_pendaftaran_oral_diagnostic`.`kd_poli`)";
    } elseif ($poli_integrasi === '__SUDAH__') {
      $extraWhere = " AND EXISTS (SELECT 1 FROM `mlite_rujukan_internal_poli` rj WHERE rj.`no_rawat` = `mlite_pendaftaran_oral_diagnostic`.`no_rawat` AND rj.`kd_poli` != `mlite_pendaftaran_oral_diagnostic`.`kd_poli`)";
    } elseif ($poli_integrasi !== '') {
      $extraWhere = " AND (EXISTS (SELECT 1 FROM `mlite_rujukan_internal_poli` rj WHERE rj.`no_rawat` = `mlite_pendaftaran_oral_diagnostic`.`no_rawat` AND UPPER(rj.`kd_poli`) = UPPER(?)) OR EXISTS (SELECT 1 FROM `reg_periksa` rp WHERE rp.`no_rawat` = `mlite_pendaftaran_oral_diagnostic`.`no_rawat` AND UPPER(rp.`kd_poli`) = UPPER(?)))";
      $params[] = $poli_integrasi;
      $params[] = $poli_integrasi;
    }

    $stCetak = $this->db()->pdo()->prepare("
            INSERT INTO `mlite_temporary` (
                `temp1`,`temp2`,`temp3`,`temp4`,`temp5`,`temp6`,`temp7`,
                `temp8`,`temp9`,`temp10`,`temp11`,`temp12`,`temp13`,
                `temp14`,`temp15`,`temp16`,`temp17`,`temp18`,`temp19`
            )
            SELECT *
            FROM `mlite_pendaftaran_oral_diagnostic`
            WHERE {$poliWhere}
            AND `tgl_registrasi` BETWEEN ? AND ?{$extraWhere}
        ");
    $stCetak->execute($params);

    $cetak = $this->db('mlite_temporary')->toArray();

    echo $this->draw('cetak.oral_diagnostic.html', [
      'cetak' => $cetak,
      'tgl_awal' => htmlspecialchars($tgl_awal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      'tgl_akhir' => htmlspecialchars($tgl_akhir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    ]);

    exit;
  }

  public function getCetakPdf()
  {
    $cetak = $this->db('mlite_temporary')->toArray();

    /* ===============================
     * INJECT DATA KE TEMPLATE
     * =============================== */
    $this->tpl->set('cetak', $cetak);

    /* ===============================
     * RENDER HTML SEKALI
     * =============================== */
    $html = $this->draw('cetak.oral_diagnostic.html');

    /* ===============================
     * GENERATE PDF
     * =============================== */
    $mpdf = new \Mpdf\Mpdf([
      'mode' => 'utf-8',
      'orientation' => 'L'
    ]);

    $mpdf->SetHTMLHeader($this->core->setPrintHeader());
    $mpdf->SetHTMLFooter($this->core->setPrintFooter());

    $mpdf->WriteHTML(
      $this->core->setPrintCss(),
      \Mpdf\HTMLParserMode::HEADER_CSS
    );
    $mpdf->WriteHTML(
      $html,
      \Mpdf\HTMLParserMode::HTML_BODY
    );

    $mpdf->Output();
    exit;
  }


  public function getLokalis()
  {
    echo $this->draw('lokalis.html');
    exit();
  }

  public function getOdontogram($no_rkm_medis)
  {
    $no_rawat = isset($_GET['no_rawat']) ? $_GET['no_rawat'] : '';
    if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    $peta_mukosa_gambar = '';
    if (!empty($no_rawat)) {
      $peta_mukosa = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
      if ($peta_mukosa && !empty($peta_mukosa['gambar'])) {
        $peta_mukosa_gambar = $peta_mukosa['gambar'];
      }
    }
    if (empty($peta_mukosa_gambar)) {
      $peta_mukosa_terakhir = $this->db('mlite_peta_mukosa_rongga_mulut')
        ->join('reg_periksa', 'reg_periksa.no_rawat=mlite_peta_mukosa_rongga_mulut.no_rawat')
        ->where('reg_periksa.no_rkm_medis', $no_rkm_medis)
        ->where('mlite_peta_mukosa_rongga_mulut.gambar', '!=', '')
        ->where('mlite_peta_mukosa_rongga_mulut.gambar', '!=', '{}')
        ->desc('mlite_peta_mukosa_rongga_mulut.tanggal')
        ->oneArray();
      if ($peta_mukosa_terakhir && !empty($peta_mukosa_terakhir['gambar'])) {
        $peta_mukosa_gambar = $peta_mukosa_terakhir['gambar'];
      }
    }
    echo $this->draw('odontogram.html', [
      'no_rkm_medis' => $no_rkm_medis,
      'no_rawat' => $no_rawat,
      'odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->asc('tgl_input')->toArray()),
      'ohis' => htmlspecialchars_array($this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->toArray()),
      'peta_mukosa_gambar' => $peta_mukosa_gambar
    ]);
    exit();
  }

  public function getOdontogramTampil($no_rkm_medis)
  {
    echo $this->draw('odontogram.tampil.html', ['odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->toArray())]);
    exit();
  }

  public function postOdontogramSave()
  {
    $_POST['id_user'] = $this->core->getUserInfo('id');
    $_POST['tgl_input'] = date('Y-m-d');
    $query = $this->db('mlite_odontogram')->save($_POST);
    exit();
  }

  public function postOdontogramUpdateCatatan()
  {
    $data = ['catatan' => isset($_POST['catatan']) ? $_POST['catatan'] : ''];
    if (!empty($_POST['kondisi_baru'])) {
      $data['kondisi'] = $_POST['kondisi_baru'];
    }
    $query = $this->db('mlite_odontogram')
      ->where('no_rkm_medis', $_POST['no_rkm_medis'])
      ->where('pemeriksaan', $_POST['pemeriksaan'])
      ->where('kondisi', $_POST['kondisi'])
      ->where('tgl_input', $_POST['tgl_input'])
      ->save($data);
    exit();
  }

  public function postOdontogramDelete()
  {
    $query = $this->db('mlite_odontogram')->where('no_rkm_medis', $_POST['no_rkm_medis']);

    if (!empty($_POST['id'])) {
      $query = $query->where('id', $_POST['id']);
    } else {
      $_POST['id_user'] = $this->core->getUserInfo('id');
      if (!empty($_POST['pemeriksaan'])) {
        $query = $query->where('pemeriksaan', $_POST['pemeriksaan']);
      }
      if (!empty($_POST['kondisi'])) {
        $query = $query->where('kondisi', $_POST['kondisi']);
      }
      if (!empty($_POST['catatan'])) {
        $query = $query->where('catatan', $_POST['catatan']);
      }
      if (!empty($_POST['tgl_input'])) {
        $query = $query->where('tgl_input', $_POST['tgl_input']);
      }
      $query = $query->where('id_user', $_POST['id_user']);
    }

    $query->delete();
    exit();
  }

  public function postPetaMukosaSave()
  {
    $username = $this->core->getUserInfo('username', null, true);
    $no_rawat = htmlspecialchars($_POST['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    if (empty($no_rawat)) {
      echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
      exit();
    }

    $nip = '';
    $petugas = $this->db('petugas')->where('nip', $username)->oneArray();
    if ($petugas && !empty($petugas['nip'])) {
      $nip = $petugas['nip'];
    } else {
      $dokter = $this->db('dokter')->where('kd_dokter', $username)->oneArray();
      if ($dokter && !empty($dokter['kd_dokter'])) {
        $nip = $dokter['kd_dokter'];
      } else {
        $pegawai = $this->db('pegawai')->where('nik', $username)->oneArray();
        if ($pegawai && !empty($pegawai['nik'])) {
          $nip = $pegawai['nik'];
        } else {
          $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
          if ($reg && !empty($reg['kd_dokter'])) {
            $nip = $reg['kd_dokter'];
          } else {
            $nip = $username ?: '-';
          }
        }
      }
    }

    $regio_names = [];
    if (!empty($_POST['gambar']) && $_POST['gambar'] !== '{}') {
      $decoded = json_decode($_POST['gambar'], true);
      if (is_array($decoded)) {
        $mukosa_names = [
          '1' => 'Sudut mulut dextra',
          '2' => 'Mukosa bukal dextra',
          '3' => 'Sudut mulut sinistra',
          '4' => 'Mukosa bukal sinistra',
          '5' => 'Bibir atas',
          '6' => 'Bibir bawah',
          '7' => 'Gingiva labial / bukal RA',
          '8' => 'Gingiva labial / bukal RB',
          '9' => 'Gingiva palatinal RA',
          '10' => 'Gingiva lingual RB',
          '11' => 'Palatum durum',
          '12' => 'Palatum mole',
          '13' => 'Dorsum lidah',
          '14' => 'Dasar mulut',
          '15' => 'Frenulum labii superior',
          '16' => 'Frenulum labii inferior',
          '17' => 'Frenulum linguae',
          '18' => 'Trigonum retromolar dextra',
          '19' => 'Trigonum retromolar sinistra',
          '20' => 'Lateral lidah dextra',
          '21' => 'Lateral lidah sinistra',
          '22' => 'Ventral lidah',
          '23' => 'Uvula',
          '24' => 'Orofaring / Arkus faring'
        ];
        foreach (array_keys($decoded) as $regId) {
          if (isset($mukosa_names[$regId])) {
            $regio_names[] = $mukosa_names[$regId];
          }
        }
      }
    }
    $regio_str = !empty($regio_names) ? implode(', ', $regio_names) : '';

    $existing = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
    $data = [
      'no_rawat' => $no_rawat,
      'tanggal' => date('Y-m-d H:i:s'),
      'kelainan' => isset($_POST['kelainan']) ? $_POST['kelainan'] : '',
      'gambar' => isset($_POST['gambar']) ? $_POST['gambar'] : '{}',
      'regio' => $regio_str,
      'nip' => $nip
    ];
    if (isset($_POST['catatan'])) {
      $data['catatan'] = $_POST['catatan'];
    } elseif ($existing && isset($existing['catatan'])) {
      $data['catatan'] = $existing['catatan'];
    }

    try {
      if ($existing && !empty($existing['no_rawat'])) {
        $query = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->save($data);
      } else {
        $query = $this->db('mlite_peta_mukosa_rongga_mulut')->save($data);
      }
      echo json_encode(['status' => $query ? 'success' : 'error']);
    } catch (\Exception $e) {
      echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
  }

  public function postPetaMukosaReset()
  {
    $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
    if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    if (empty($no_rawat)) {
      echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
      exit();
    }
    $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->delete();
    echo json_encode(['status' => 'success']);
    exit();
  }

  public function postPetaMukosaUpdateCatatan()
  {
    $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
    if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    if (empty($no_rawat)) {
      echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
      exit();
    }
    $catatan = isset($_POST['catatan']) ? $_POST['catatan'] : '';

    $existing = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
    if ($existing && !empty($existing['no_rawat'])) {
      $query = $this->db('mlite_peta_mukosa_rongga_mulut')
        ->where('no_rawat', $no_rawat)
        ->save(['catatan' => $catatan]);
    } else {
      $username = $this->core->getUserInfo('username', null, true);
      $nip = $username ?: '-';
      $query = $this->db('mlite_peta_mukosa_rongga_mulut')->save([
        'no_rawat' => $no_rawat,
        'tanggal' => date('Y-m-d H:i:s'),
        'kelainan' => 'Dalam Batas Normal (DBN)',
        'catatan' => $catatan,
        'gambar' => '{}',
        'regio' => '',
        'nip' => $nip
      ]);
    }
    echo json_encode(['status' => $query ? 'success' : 'error']);
    exit();
  }

  public function getPetaMukosaTampil($no_rkm_medis)
  {
    $riwayat = $this->db('mlite_peta_mukosa_rongga_mulut')
      ->select([
        'tgl_registrasi' => 'reg_periksa.tgl_registrasi',
        'no_rawat' => 'mlite_peta_mukosa_rongga_mulut.no_rawat',
        'tanggal' => 'mlite_peta_mukosa_rongga_mulut.tanggal',
        'kelainan' => 'mlite_peta_mukosa_rongga_mulut.kelainan',
        'catatan' => 'mlite_peta_mukosa_rongga_mulut.catatan',
        'gambar' => 'mlite_peta_mukosa_rongga_mulut.gambar',
        'regio' => 'mlite_peta_mukosa_rongga_mulut.regio',
        'nip' => 'mlite_peta_mukosa_rongga_mulut.nip',
        'nm_dokter' => 'dokter.nm_dokter'
      ])
      ->join('reg_periksa', 'reg_periksa.no_rawat=mlite_peta_mukosa_rongga_mulut.no_rawat')
      ->leftJoin('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->where('reg_periksa.no_rkm_medis', $no_rkm_medis)
      ->desc('mlite_peta_mukosa_rongga_mulut.tanggal')
      ->toArray();

    foreach ($riwayat as &$r) {
      if (empty($r['nm_dokter']) && !empty($r['nip'])) {
        $dok = $this->db('dokter')->where('kd_dokter', $r['nip'])->oneArray();
        if ($dok) {
          $r['nm_dokter'] = $dok['nm_dokter'];
        } else {
          $pet = $this->db('petugas')->where('nip', $r['nip'])->oneArray();
          if ($pet) {
            $r['nm_dokter'] = $pet['nama'];
          }
        }
      }
    }
    unset($r);

    echo $this->draw('petamukosa.tampil.html', ['riwayat' => htmlspecialchars_array($riwayat)]);
    exit();
  }

  public function getOhisTampil($no_rkm_medis)
  {
    echo $this->draw('ohis.tampil.html', ['ohis' => htmlspecialchars_array($this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->toArray())]);
    exit();
  }

  public function postOhisSave()
  {
    $_POST['id_user'] = $this->core->getUserInfo('id');
    $_POST['tgl_input'] = date('Y-m-d');
    $_POST['debris'] = ($_POST['d_16'] + $_POST['d_11'] + $_POST['d_26'] + $_POST['d_36'] + $_POST['d_31'] + $_POST['d_46']) / 6;
    $_POST['debris'] = ceil($_POST['debris'] * 100) / 100;
    $_POST['calculus'] = ($_POST['c_16'] + $_POST['c_11'] + $_POST['c_26'] + $_POST['c_36'] + $_POST['c_31'] + $_POST['c_46']) / 6;
    $_POST['calculus'] = ceil($_POST['calculus'] * 100) / 100;
    $_POST['nilai'] = $_POST['debris'] + $_POST['calculus'];
    if ($_POST['nilai'] >= '0' && $_POST['nilai'] <= '1,2') {
      $_POST['kriteria'] = 'Baik';
    } elseif ($_POST['nilai'] >= '1,3' && $_POST['nilai'] <= '3') {
      $_POST['kriteria'] = 'Sedang';
    } elseif ($_POST['nilai'] > '3') {
      $_POST['kriteria'] = 'Buruk';
    }
    $query = $this->db('mlite_ohis')->save($_POST);
    exit();
  }

  public function getPersetujuanUmum($no_rkm_medis)
  {
    http_response_code(410);
    header('Content-Type: text/html; charset=utf-8');
    $rmeUrl = htmlspecialchars(url([ADMIN, 'form_rme', 'persetujuanumummanage']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Persetujuan Umum Dinonaktifkan</title></head>'
       . '<body style="font-family:Arial,sans-serif;padding:32px;background:#f8fafc;color:#0f172a;">'
       . '<div style="max-width:560px;margin:40px auto;background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:24px;">'
       . '<h3 style="margin-top:0;color:#b91c1c;">Persetujuan Umum Bawaan mLITE Dinonaktifkan</h3>'
       . '<p>Formulir Persetujuan Umum bawaan mLITE telah dinonaktifkan. Silakan gunakan <strong>RM.RJ 02 - Formulir Persetujuan Umum (General Consent)</strong> melalui modul <strong>Form RME</strong>.</p>'
       . '<a href="' . $rmeUrl . '" style="display:inline-block;margin-top:8px;padding:8px 14px;background:#2563eb;color:#fff;text-decoration:none;border-radius:6px;font-weight:bold;">Buka Form RME Persetujuan Umum</a>'
       . '</div></body></html>';
    exit();
  }

  public function getAssessment($no_rawat)
  {
    $no_rawat_reverted = revertNoRawat($no_rawat);

    // Cek apakah data assessment sudah ada
    $existing_assessment = $this->db('penilaian_awal_keperawatan_ralan')
      ->where('no_rawat', $no_rawat_reverted)
      ->oneArray();

    $penilaian_awal_keperawatan_ralan = null;

    if ($existing_assessment) {
      // Jika data assessment sudah ada, ambil dengan join petugas
      $penilaian_awal_keperawatan_ralan = $this->db('penilaian_awal_keperawatan_ralan')
        ->where('no_rawat', $no_rawat_reverted)
        ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_ralan.nip')
        ->oneArray();
    } else {
      // Jika belum ada, ambil data dari pemeriksaan_ralan sebagai fallback
      $pemeriksaan_data = $this->db('pemeriksaan_ralan')
        ->where('no_rawat', $no_rawat_reverted)
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->oneArray();

      if ($pemeriksaan_data) {
        // Map data dari pemeriksaan_ralan ke format penilaian_awal_keperawatan_ralan
        $penilaian_awal_keperawatan_ralan = [
          'no_rawat' => $pemeriksaan_data['no_rawat'],
          'tanggal' => $pemeriksaan_data['tgl_perawatan'] . 'T' . substr($pemeriksaan_data['jam_rawat'], 0, 5),
          'informasi' => 'Autoanamnesis', // default
          'td' => $pemeriksaan_data['tensi'] ?? '',
          'nadi' => $pemeriksaan_data['nadi'] ?? '',
          'rr' => $pemeriksaan_data['respirasi'] ?? '',
          'suhu' => $pemeriksaan_data['suhu_tubuh'] ?? '',
          'gcs' => $pemeriksaan_data['gcs'] ?? '',
          'bb' => $pemeriksaan_data['berat'] ?? '',
          'tb' => $pemeriksaan_data['tinggi'] ?? '',
          'bmi' => '', // akan dihitung otomatis jika bb dan tb ada
          'keluhan_utama' => $pemeriksaan_data['keluhan'] ?? '',
          'rpd' => '',
          'rpk' => '',
          'rpo' => '',
          'alergi' => $pemeriksaan_data['alergi'] ?? '',
          'alat_bantu' => 'Tidak',
          'ket_bantu' => '',
          'prothesa' => 'Tidak',
          'ket_pro' => '',
          'adl' => 'Mandiri',
          'status_psiko' => 'Tenang',
          'ket_psiko' => '',
          'hub_keluarga' => 'Baik',
          'tinggal_dengan' => 'Keluarga',
          'ket_tinggal' => '',
          'ekonomi' => 'Cukup',
          'budaya' => 'Tidak Ada',
          'ket_budaya' => '',
          'edukasi' => 'Pasien',
          'ket_edukasi' => '',
          'berjalan_a' => 'Tidak',
          'berjalan_b' => 'Tidak',
          'berjalan_c' => 'Tidak',
          'hasil' => 'Rendah',
          'lapor' => 'Tidak',
          'ket_lapor' => '',
          'sg1' => 'Tidak',
          'nilai1' => '0',
          'sg2' => 'Tidak',
          'nilai2' => '0',
          'total_hasil' => 0,
          'nyeri' => 'Tidak',
          'provokes' => 'Aktivitas',
          'ket_provokes' => '',
          'quality' => 'Seperti Tertusuk',
          'ket_quality' => '',
          'lokasi' => '',
          'menyebar' => 'Tidak',
          'skala_nyeri' => '0',
          'durasi' => '',
          'nyeri_hilang' => 'Istirahat',
          'ket_nyeri' => '',
          'pada_dokter' => 'Tidak',
          'ket_dokter' => '',
          'rencana' => '',
          'nip' => $this->core->getUserInfo('username') ?? ''
        ];

        // Hitung BMI jika bb dan tb tersedia
        if (!empty($penilaian_awal_keperawatan_ralan['bb']) && !empty($penilaian_awal_keperawatan_ralan['tb'])) {
          $bb = floatval($penilaian_awal_keperawatan_ralan['bb']);
          $tb = floatval($penilaian_awal_keperawatan_ralan['tb']) / 100; // convert cm to m
          if ($tb > 0) {
            $bmi = $bb / ($tb * $tb);
            $penilaian_awal_keperawatan_ralan['bmi'] = number_format($bmi, 2);
          }
        }
      }
    }

    $data_assessment['penilaian_awal_keperawatan_ralan'] = $existing_assessment;

    echo $this->draw('assesment.html', [
      'reg_periksa' => $this->db('reg_periksa')->where('no_rawat', $no_rawat_reverted)->oneArray(),
      'penilaian_awal_keperawatan_ralan' => $penilaian_awal_keperawatan_ralan,
      'pasien' => $this->db('pasien')->where('no_rawat', $no_rawat_reverted)->join('reg_periksa', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')->oneArray(),
      'petugas' => $existing_assessment ? $this->db('petugas')->where('no_rawat', $no_rawat_reverted)->join('penilaian_awal_keperawatan_ralan', 'petugas.nip=penilaian_awal_keperawatan_ralan.nip')->oneArray() : [],
      'data_assessment' => $data_assessment
    ]);
    exit();
  }

  public function postAssessmentsave()
  {
    // Trim semua input POST untuk menghilangkan whitespace
    foreach ($_POST as $key => $value) {
      if (is_string($value)) {
        $_POST[$key] = trim($value);
      }
    }

    // Log untuk debugging
    error_log('POST data received: ' . print_r($_POST, true));

    // Debug khusus untuk field GCS
    error_log('GCS field debug - isset: ' . (isset($_POST['gcs']) ? 'true' : 'false') . ', value: "' . (isset($_POST['gcs']) ? $_POST['gcs'] : 'NOT_SET') . '"');

    // Validasi input required
    $required_fields = ['no_rawat', 'tanggal', 'informasi', 'rr', 'gcs', 'bmi', 'rpk', 'rpo', 'ket_pro', 'ket_psiko', 'ket_tinggal', 'ket_budaya', 'ket_edukasi', 'ket_lapor', 'ket_provokes', 'ket_quality', 'lokasi', 'durasi', 'ket_nyeri', 'ket_dokter', 'rencana', 'nip'];

    foreach ($required_fields as $field) {
      $value = isset($_POST[$field]) ? $_POST[$field] : '';
      $trimmed_value = is_string($value) ? trim($value) : $value;

      // Log detail untuk setiap field
      error_log('Field validation - ' . $field . ': isset=' . (isset($_POST[$field]) ? 'true' : 'false') . ', original="' . $value . '", trimmed="' . $trimmed_value . '", empty=' . (empty($trimmed_value) ? 'true' : 'false'));

      if (empty($trimmed_value) || $trimmed_value === '') {
        error_log('Validation failed for field: ' . $field . ', value: "' . $value . '"');
        echo json_encode([
          'status' => 'error',
          'message' => 'Field ' . htmlspecialchars($field, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' harus diisi',
          'field' => htmlspecialchars($field, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'value' => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'trimmed_value' => htmlspecialchars($trimmed_value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'debug_info' => [
            'isset' => isset($_POST[$field]),
            'original_value' => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'trimmed_value' => htmlspecialchars($trimmed_value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'is_empty' => empty($trimmed_value)
          ]
        ]);
        exit();
      }
    }

    // Cek apakah data sudah ada
    $existing = $this->db('penilaian_awal_keperawatan_ralan')
      ->where('no_rawat', $_POST['no_rawat'])
      ->oneArray();

    $data = [
      'no_rawat' => $_POST['no_rawat'],
      'tanggal' => $_POST['tanggal'],
      'informasi' => $_POST['informasi'],
      'td' => $_POST['td'] ?? '',
      'nadi' => $_POST['nadi'] ?? '',
      'rr' => $_POST['rr'],
      'suhu' => $_POST['suhu'] ?? '',
      'gcs' => $_POST['gcs'],
      'bb' => $_POST['bb'] ?? '',
      'tb' => $_POST['tb'] ?? '',
      'bmi' => $_POST['bmi'],
      'keluhan_utama' => $_POST['keluhan_utama'] ?? '',
      'rpd' => $_POST['rpd'] ?? '',
      'rpk' => $_POST['rpk'],
      'rpo' => $_POST['rpo'],
      'alergi' => $_POST['alergi'] ?? '',
      'alat_bantu' => $_POST['alat_bantu'],
      'ket_bantu' => $_POST['ket_bantu'] ?? '',
      'prothesa' => $_POST['prothesa'],
      'ket_pro' => $_POST['ket_pro'],
      'adl' => $_POST['adl'],
      'status_psiko' => $_POST['status_psiko'],
      'ket_psiko' => $_POST['ket_psiko'],
      'hub_keluarga' => $_POST['hub_keluarga'],
      'tinggal_dengan' => $_POST['tinggal_dengan'],
      'ket_tinggal' => $_POST['ket_tinggal'],
      'ekonomi' => $_POST['ekonomi'],
      'budaya' => $_POST['budaya'],
      'ket_budaya' => $_POST['ket_budaya'],
      'edukasi' => $_POST['edukasi'],
      'ket_edukasi' => $_POST['ket_edukasi'],
      'berjalan_a' => $_POST['berjalan_a'],
      'berjalan_b' => $_POST['berjalan_b'],
      'berjalan_c' => $_POST['berjalan_c'],
      'hasil' => $_POST['hasil'],
      'lapor' => $_POST['lapor'],
      'ket_lapor' => $_POST['ket_lapor'],
      'sg1' => $_POST['sg1'],
      'nilai1' => $_POST['nilai1'],
      'sg2' => $_POST['sg2'],
      'nilai2' => $_POST['nilai2'],
      'total_hasil' => (int) $_POST['total_hasil'],
      'nyeri' => $_POST['nyeri'],
      'provokes' => $_POST['provokes'],
      'ket_provokes' => $_POST['ket_provokes'],
      'quality' => $_POST['quality'],
      'ket_quality' => $_POST['ket_quality'],
      'lokasi' => $_POST['lokasi'],
      'menyebar' => $_POST['menyebar'],
      'skala_nyeri' => $_POST['skala_nyeri'],
      'durasi' => $_POST['durasi'],
      'nyeri_hilang' => $_POST['nyeri_hilang'],
      'ket_nyeri' => $_POST['ket_nyeri'],
      'pada_dokter' => $_POST['pada_dokter'],
      'ket_dokter' => $_POST['ket_dokter'],
      'rencana' => $_POST['rencana'],
      'nip' => $_POST['nip']
    ];

    try {
      if ($existing) {
        // Update data yang sudah ada
        $query = $this->db('penilaian_awal_keperawatan_ralan')
          ->where('no_rawat', $_POST['no_rawat'])
          ->save($data);
      } else {
        // Insert data baru
        $query = $this->db('penilaian_awal_keperawatan_ralan')->save($data);
      }

      if ($query) {
        echo json_encode(['status' => 'success', 'message' => 'Data assessment berhasil disimpan']);
      } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data assessment']);
      }
    } catch (\Exception $e) {
      echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
  }

  public function getAssessmenttampil($no_rawat)
  {
    $no_rawat = revertNorawat($no_rawat);
    $penilaian_awal_keperawatan_ralan = $this->db('penilaian_awal_keperawatan_ralan')
      ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_ralan.nip')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    if ($penilaian_awal_keperawatan_ralan) {
      $penilaian_awal_keperawatan_ralan['nm_petugas'] = $penilaian_awal_keperawatan_ralan['nama'];
    }

    echo $this->draw('assesment.tampil.html', ['penilaian_awal_keperawatan_ralan' => $penilaian_awal_keperawatan_ralan]);
    exit();
  }

  public function postAssessmentdelete()
  {
    try {
      $query = $this->db('penilaian_awal_keperawatan_ralan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->delete();

      if ($query) {
        echo json_encode(['status' => 'success', 'message' => 'Data assessment berhasil dihapus']);
      } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data assessment']);
      }
    } catch (\Exception $e) {
      echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
  }

  public function anyKontrol()
  {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $skdpList = $this->db('skdp_bpjs')
      ->leftJoin('dokter', 'dokter.kd_dokter = skdp_bpjs.kd_dokter')
      ->where('skdp_bpjs.no_rkm_medis', $no_rkm_medis)
      ->desc('skdp_bpjs.tanggal_datang')
      ->toArray();

    $result = [];
    $i = 1;

    if (!empty($skdpList)) {
      foreach ($skdpList as $sk) {
        $bk = $this->db('booking_registrasi')
          ->leftJoin('poliklinik', 'poliklinik.kd_poli = booking_registrasi.kd_poli')
          ->leftJoin('penjab', 'penjab.kd_pj = booking_registrasi.kd_pj')
          ->where('booking_registrasi.no_rkm_medis', $no_rkm_medis)
          ->where('booking_registrasi.tanggal_periksa', $sk['tanggal_datang'])
          ->oneArray();

        $stts = 'Belum Daftar (Mandiri JKN)';
        if ($bk) {
          $stts = ($bk['status'] === 'Terdaftar') ? 'Terdaftar' : 'Sudah Booking (' . $bk['status'] . ')';
        }

        $result[] = [
          'nomor' => $i++,
          'tanggal_periksa' => $sk['tanggal_datang'],
          'no_reg' => !empty($bk['no_reg']) ? $bk['no_reg'] : $sk['no_antrian'],
          'nm_poli' => !empty($bk['nm_poli']) ? $bk['nm_poli'] : '-',
          'nm_dokter' => !empty($sk['nm_dokter']) ? $sk['nm_dokter'] : ($bk['nm_dokter'] ?? '-'),
          'png_jawab' => !empty($bk['png_jawab']) ? $bk['png_jawab'] : 'BPJS Kesehatan',
          'status' => $stts,
          'kd_dokter' => $sk['kd_dokter'],
          'kd_poli' => !empty($bk['kd_poli']) ? $bk['kd_poli'] : ''
        ];
      }
    } else {
      $rows = $this->db('booking_registrasi')
        ->join('poliklinik', 'poliklinik.kd_poli=booking_registrasi.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=booking_registrasi.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=booking_registrasi.kd_pj')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->toArray();
      foreach ($rows as $row) {
        $row['nomor'] = $i++;
        $result[] = $row;
      }
    }

    echo $this->draw('kontrol.html', ['booking_registrasi' => htmlspecialchars_array($result)]);
    exit();
  }

  public function postSaveKontrol()
  {
    $no_rawat = $_POST['no_rawat'] ?? '';
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $tanggal_datang = trim((string)($_POST['tanggal_datang'] ?? ''));
    $no_rkm_medis = trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat)));
    $pdo = $this->db()->pdo();
    $lockKeySkdp = null;
    if ($tanggal_datang !== '') {
      $lockKeySkdp = KuotaDokterService::acquireLock(
        $pdo,
        KuotaDokterService::buildLockKey($pdo, [
          'kd_dokter'  => $kd_dokter,
          'kd_poli'    => $kd_poli,
          'tanggal'    => $tanggal_datang,
          'per_dokter' => true,
        ])
      );
      if ($lockKeySkdp === null && KuotaDokterService::wasLockTimedOut()) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'code' => 'LOCK_BUSY', 'message' => 'Sedang memproses pendaftaran lain pada jadwal dokter ini. Silakan coba lagi sesaat lagi.']);
        exit();
      }
    }

    try {
      if ($tanggal_datang !== '') {
        $cekKuota = KuotaDokterService::cek($pdo, [
          'kd_dokter'    => $kd_dokter,
          'kd_poli'      => $kd_poli,
          'tanggal'      => $tanggal_datang,
          'no_rkm_medis' => $no_rkm_medis,
          'per_dokter'   => true,
        ]);
        if (!empty($cekKuota['dibatasi']) && empty($cekKuota['boleh'])) {
          header('Content-Type: application/json');
          echo json_encode(['status' => 'error', 'code' => 'QUOTA_FULL', 'message' => $cekKuota['pesan'], 'kuota_info' => $cekKuota]);
          exit();
        }
      }

      $query = $this->db('skdp_bpjs')->save([
        'tahun' => date('Y'),
        'no_rkm_medis' => $_POST['no_rkm_medis'],
        'diagnosa' => mb_substr(trim((string)($_POST['diagnosa'] ?? '')), 0, 50, 'UTF-8'),
        'terapi' => mb_substr(trim((string)($_POST['terapi'] ?? '')), 0, 50, 'UTF-8'),
        'alasan1' => mb_substr(trim((string)($_POST['alasan1'] ?? '')), 0, 50, 'UTF-8'),
        'alasan2' => '',
        'rtl1' => mb_substr(trim((string)($_POST['rtl1'] ?? '')), 0, 50, 'UTF-8'),
        'rtl2' => '',
        'tanggal_datang' => $_POST['tanggal_datang'],
        'tanggal_rujukan' => $_POST['tanggal_rujukan'],
        'no_antrian' => $this->core->setNoSKDP(),
        'kd_dokter' => $kd_dokter,
        'status' => 'Menunggu'
      ]);

      // Pasien mendaftar mandiri via aplikasi Mobile JKN BPJS (tidak didaftarkan otomatis ke booking_registrasi)
      if ($query && !empty($_POST['no_rkm_medis']) && !empty($_POST['tanggal_datang'])) {
        KuotaDokterService::bersihkanBookingMandiri($pdo, (string)$_POST['no_rkm_medis'], (string)$_POST['tanggal_datang']);
      }
    } finally {
      KuotaDokterService::releaseLock($pdo, $lockKeySkdp);
    }

    exit();
  }

  public function postSaveKontrolBPJS()
  {
    $origTzOd = date_default_timezone_get();
    date_default_timezone_set('UTC');
    $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
    $key = $this->consid . $this->secretkey . $tStamp;
    $_POST['sep_user']  = $this->core->getUserInfo('fullname', null, true);

    $kd_dokter_reg = $this->core->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']);
    $kd_poli_reg = $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']);
    $maping_dokter_dpjpvclaim = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $kd_dokter_reg)->oneArray();
    $maping_poli_bpjs = $this->db('maping_poli_bpjs')->where('kd_poli_rs', $kd_poli_reg)->oneArray();
    $get_sep = $this->db('bridging_sep')->where('no_rawat', $_POST['no_rawat'])->oneArray();
    $_POST['no_sep'] = $get_sep['no_sep'];
    $get_sep_internal = $this->db('bridging_sep_internal')->where('no_rawat', $_POST['no_rawat'])->oneArray();

    if(empty($get_sep['no_sep'])) {
      $_POST['no_sep'] = $get_sep_internal['no_sep'];
    }

    $tanggal_datang = trim((string)($_POST['tanggal_datang'] ?? ''));
    $lockKeyOd = KuotaDokterService::acquireLock(
      $this->db()->pdo(),
      KuotaDokterService::buildLockKey($this->db()->pdo(), [
        'kd_dokter'      => $kd_dokter_reg,
        'kd_poli'        => $kd_poli_reg,
        'kd_dokter_bpjs' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'] ?? '',
        'kd_poli_bpjs'   => $maping_poli_bpjs['kd_poli_bpjs'] ?? '',
        'tanggal'        => $tanggal_datang,
        'per_dokter'     => true,
      ])
    );
    if ($lockKeyOd === null && KuotaDokterService::wasLockTimedOut()) {
      date_default_timezone_set($origTzOd);
      header('Content-Type: application/json');
      echo json_encode(['status' => 'error', 'code' => 'LOCK_BUSY', 'message' => 'Sedang memproses surat kontrol lain untuk dokter & tanggal ini. Silakan coba beberapa detik lagi.']);
      exit();
    }
    try {
      $cekKuota = KuotaDokterService::cek($this->db()->pdo(), [
        'kd_dokter'      => $kd_dokter_reg,
        'kd_poli'        => $kd_poli_reg,
        'kd_dokter_bpjs' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'] ?? '',
        'kd_poli_bpjs'   => $maping_poli_bpjs['kd_poli_bpjs'] ?? '',
        'tanggal'        => $tanggal_datang,
        'no_sep'         => (string)($_POST['no_sep'] ?? ''),
        'no_rkm_medis'   => trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))),
        'per_dokter'     => true,
      ]);
      if (!empty($cekKuota['dibatasi']) && empty($cekKuota['boleh'])) {
        date_default_timezone_set($origTzOd);
        KuotaDokterService::releaseLock($this->db()->pdo(), $lockKeyOd);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'code' => 'QUOTA_FULL', 'message' => $cekKuota['pesan'], 'kuota_info' => $cekKuota]);
        exit();
      }

      $data = [
        'request' => [
          'noSEP' => $_POST['no_sep'],
          'kodeDokter' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'],
          'poliKontrol' => $maping_poli_bpjs['kd_poli_bpjs'],
          'tglRencanaKontrol' => $_POST['tanggal_datang'],
          'user' => $_POST['sep_user']
        ]
      ];
      $statusUrl = 'insert';
      $method = 'post';

      $data = json_encode($data);

      $url = $this->api_url . 'RencanaKontrol/' . $statusUrl;
      $output = BpjsService::$method($url, $data, $this->consid, $this->secretkey, $this->user_key, $tStamp);
      date_default_timezone_set($origTzOd);
      $data = json_decode($output, true);
      header('Content-Type: application/json');
      if ($data == NULL) {
        echo json_encode(['status' => 'error', 'message' => 'Koneksi ke server BPJS terputus. Silahkan ulangi beberapa saat lagi!']);
      } else if (isset($data['metaData']['code']) && $data['metaData']['code'] == 200) {
        $stringDecrypt = stringDecrypt($key, $data['response']);
        $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
        $spri = json_decode($decompress, true);

        $this->db('bridging_surat_kontrol_bpjs')->save([
          'no_sep' => $_POST['no_sep'],
          'tgl_surat' => $_POST['tanggal_rujukan'],
          'no_surat' => $spri['noSuratKontrol'],
          'tgl_rencana' => $_POST['tanggal_datang'],
          'kd_dokter_bpjs' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'],
          'nm_dokter_bpjs' => $maping_dokter_dpjpvclaim['nm_dokter_bpjs'],
          'kd_poli_bpjs' => $maping_poli_bpjs['kd_poli_bpjs'],
          'nm_poli_bpjs' => $maping_poli_bpjs['nm_poli_bpjs']
        ]);

        $noRmSkdpOd = trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat'])));
        KuotaDokterService::simpanSkdpInternalIdempoten($this->db()->pdo(), [
          'no_rkm_medis'    => $noRmSkdpOd,
          'tanggal_datang'  => $tanggal_datang,
          'tanggal_rujukan' => $_POST['tanggal_rujukan'] ?? date('Y-m-d'),
          'kd_dokter'       => $kd_dokter_reg,
          'diagnosa'        => $_POST['diagnosa'] ?? '-',
          'terapi'          => $_POST['terapi'] ?? '-',
          'alasan1'         => $_POST['alasan1'] ?? '-',
          'rtl1'            => $_POST['rtl1'] ?? '-',
          'no_antrian'      => $this->core->setNoSKDP(),
        ]);

        $modeAntreanOd = strtolower(trim((string)($_POST['mode_antrean'] ?? 'otomatis')));
        $msgOd = 'Data surat kontrol BPJS telah disimpan: ' . $spri['noSuratKontrol'];
        $antreanResOd = null;
        if ($modeAntreanOd === 'otomatis') {
          $antreanResOd = KuotaDokterService::daftarkanAntreanKontrolBPJS($this->db()->pdo(), $this->settings, [
            'no_surat'       => $spri['noSuratKontrol'],
            'no_sep'         => $_POST['no_sep'],
            'no_rkm_medis'   => trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))),
            'kd_dokter'      => $kd_dokter_reg,
            'kd_poli'        => $kd_poli_reg,
            'kd_dokter_bpjs' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'] ?? '',
            'kd_poli_bpjs'   => $maping_poli_bpjs['kd_poli_bpjs'] ?? '',
            'tanggal'        => $tanggal_datang,
          ]);
          if (!empty($antreanResOd['ok'])) {
            $msgOd .= '. Tiket antrean Mobile JKN otomatis terdaftar (Nomor Antrean: ' . $antreanResOd['nomorantrean'] . ').';
          } elseif (!empty($antreanResOd['nomorantrean'])) {
            $msgOd .= '. Nomor antrean SIMRS: ' . $antreanResOd['nomorantrean'] . ' (Sinkronisasi BPJS tertunda).';
          }
        } else {
          $noRmMandiriOd = trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat'])));
          KuotaDokterService::bersihkanBookingMandiri($this->db()->pdo(), $noRmMandiriOd, $tanggal_datang);
          $msgOd .= '. Pasien dapat mengambil antrean secara mandiri via Mobile JKN sebelum kuota dokter penuh.';
        }

        KuotaDokterService::logPendaftaran($this->db()->pdo(), [
          'tanggal_periksa' => $tanggal_datang,
          'no_rawat'        => '',
          'no_rkm_medis'    => trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))),
          'kodebooking'     => (string)($antreanResOd['kodebooking'] ?? $spri['noSuratKontrol']),
          'kd_poli'         => (string)$kd_poli_reg,
          'kd_dokter'       => (string)$kd_dokter_reg,
          'sumber'          => $modeAntreanOd === 'otomatis' ? 'Surat Kontrol BPJS (Oral Diagnostic / Otomatis)' : 'Surat Kontrol BPJS (Oral Diagnostic / Mandiri)',
          'username'        => (string)$this->core->getUserInfo('username', null, true),
          'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
        ]);

        echo json_encode([
          'status'       => 'success',
          'no_surat'     => $spri['noSuratKontrol'],
          'nomorantrean' => $antreanResOd['nomorantrean'] ?? '',
          'message'      => $msgOd,
        ]);
      } else {
        echo json_encode(['status' => 'error', 'message' => $data['metaData']['message'] ?? 'Gagal menerbitkan Surat Kontrol BPJS']);
      }
    } finally {
      date_default_timezone_set($origTzOd);
      KuotaDokterService::releaseLock($this->db()->pdo(), $lockKeyOd);
    }

    exit();
  }

  public function postCekKuota()
  {
    header('Content-Type: application/json');
    $no_rawat = trim((string)($_POST['no_rawat'] ?? $_GET['no_rawat'] ?? ''));
    $tanggal = trim((string)($_POST['tanggal'] ?? $_GET['tanggal'] ?? ''));
    $no_rkm_medis = trim((string)($_POST['no_rkm_medis'] ?? $_GET['no_rkm_medis'] ?? ''));
    $cek = KuotaDokterService::cekByNoRawat($this->db()->pdo(), $no_rawat, $tanggal, $no_rkm_medis);
    echo json_encode($cek);
    exit();
  }

  public function postAutofillKontrol()
  {
    header('Content-Type: application/json');
    $no_rawat = trim((string)($_POST['no_rawat'] ?? $_GET['no_rawat'] ?? ''));
    echo json_encode(KuotaDokterService::getAutofillKontrol($this->db()->pdo(), $no_rawat));
    exit();
  }

  public function postHapusKontrol()
  {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $kd_dokter = $_POST['kd_dokter'] ?? '';

    // Batalkan juga di BPJS Antrean Mobile JKN jika ada mapping referensi
    if (!empty($no_rkm_medis) && !empty($tanggal_periksa)) {
      $ref = $this->db('mlite_antrian_referensi')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->where('tanggal_periksa', $tanggal_periksa)
        ->oneArray();
      if ($ref && !empty($ref['kodebooking'])) {
        $bpjsUrl = $this->settings->get('jkn_mobile.BpjsAntrianUrl');
        $consId = $this->settings->get('jkn_mobile.BpjsConsID');
        $secretKey = $this->settings->get('jkn_mobile.BpjsSecretKey');
        $userKey = $this->settings->get('jkn_mobile.BpjsUserKey');
        if (!empty($bpjsUrl) && !empty($consId) && !empty($secretKey)) {
          date_default_timezone_set('UTC');
          $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
          $payload = json_encode([
            'kodebooking' => $ref['kodebooking'],
            'keterangan' => 'Dibatalkan oleh petugas di SIMRS Oral Diagnostic'
          ]);
          try {
            \Plugins\JKN_Mobile\BpjsService::post($bpjsUrl . 'antrean/batal', $payload, $consId, $secretKey, $userKey, $tStamp);
          } catch (\Throwable $e) {}
        }
        $this->db('mlite_antrian_referensi_batal')->save([
          'tanggal_batal' => date('Y-m-d'),
          'nomor_referensi' => $ref['nomor_referensi'] ?? '-',
          'kodebooking' => $ref['kodebooking'],
          'keterangan' => 'Dibatalkan oleh petugas di SIMRS Oral Diagnostic'
        ]);
        $this->db('mlite_antrian_referensi')->where('kodebooking', $ref['kodebooking'])->delete();
      }
    }

    $this->db('booking_registrasi')->where('kd_dokter', $kd_dokter)->where('no_rkm_medis', $no_rkm_medis)->where('tanggal_periksa', $tanggal_periksa)->where('status', 'Belum')->delete();
    $this->db('skdp_bpjs')->where('kd_dokter', $kd_dokter)->where('no_rkm_medis', $no_rkm_medis)->where('tanggal_datang', $tanggal_periksa)->where('status', 'Menunggu')->delete();
    exit();
  }

  public function getJavascript()
  {
    header('Content-type: text/javascript');
    $cek_pegawai = $this->db('pegawai')->where('nik', $this->core->getUserInfo('username', $_SESSION['mlite_user']))->oneArray();
    $cek_role = '';
    if ($cek_pegawai || $this->core->getUserInfo('role', null, true) == 'admin') {
      $cek_role = $this->core->getUserInfo('username', $_SESSION['mlite_user']);
    }
    $this->assign['websocket'] = $this->settings->get('settings.websocket');
    $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
    echo $this->draw(MODULES . '/oral_diagnostic/js/admin/oral_diagnostic.js', ['cek_role' => $cek_role, 'mlite' => htmlspecialchars_array($this->assign)]);
    exit();
  }

  private function _addHeaderFiles()
  {
    $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
    $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));
    $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
    $this->core->addJS(url([ADMIN, 'oral_diagnostic', 'javascript']), 'footer');
  }

}
