<?php
namespace Plugins\Radiologi;

use Systems\AdminModule;
use Systems\Lib\QRCode;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class Admin extends AdminModule
{
  protected array $assign = [];

  public function navigation()
  {
    return [
      'Kelola' => 'manage',
      'Laporan Radiologi PACS' => 'laporanradiologipacs',
    ];
  }

  public function anyLaporanradiologipacs()
  {
    redirect(url([ADMIN, 'laporan', 'laporanradiologipacs']));
    exit();
  }

  public function apiList()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $draw = $_GET['draw'] ?? 0;
    $start = $_GET['start'] ?? 0;
    $length = $_GET['length'] ?? 10;
    $columnIndex = $_GET['order'][0]['column'] ?? 0;
    $columnName = $_GET['columns'][$columnIndex]['data'] ?? 'no_rawat';
    $columnSortOrder = strtolower($_GET['order'][0]['dir'] ?? 'asc');

    $allowedColumns = ['no_reg', 'jam_reg', 'no_rkm_medis', 'kd_poli', 'kd_dokter', 'stts', 'status_bayar', 'kd_pj', 'nm_pasien', 'nm_dokter', 'nm_poli', 'png_jawab', 'no_rawat'];
    if (!in_array($columnName, $allowedColumns)) {
      $columnName = 'no_rawat';
    }
    if (!in_array($columnSortOrder, ['asc', 'desc'])) {
      $columnSortOrder = 'asc';
    }

    $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

    $tgl_kunjungan = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_kunjungan_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');
    $status_periksa = $_GET['status_periksa'] ?? '';
    $type = $_GET['type'] ?? 'ralan';
    $status_bayar = $_GET['status_bayar'] ?? '';

    $params = [];
    if ($type == 'permintaan') {
      $sql = "SELECT permintaan_radiologi.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_radiologi 
                    JOIN reg_periksa ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_radiologi.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_radiologi.tgl_permintaan BETWEEN ? AND ?";
      $params[] = $tgl_kunjungan;
      $params[] = $tgl_kunjungan_akhir;

      if ($status_periksa != '') {
        $sql .= " AND permintaan_radiologi.status = ?";
        $params[] = ucfirst(strtolower($status_periksa));
      }
    } elseif ($type == 'ranap') {
      $sql = "SELECT kamar_inap.*, reg_periksa.*, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM kamar_inap 
                    JOIN reg_periksa ON kamar_inap.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN kamar ON kamar_inap.kd_kamar = kamar.kd_kamar 
                    JOIN bangsal ON kamar.kd_bangsal = bangsal.kd_bangsal 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    LEFT JOIN dpjp_ranap ON dpjp_ranap.no_rawat = kamar_inap.no_rawat 
                    LEFT JOIN dokter ON dokter.kd_dokter = dpjp_ranap.kd_dokter 
                    LEFT JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
                    WHERE 1=1";

      if ($status_periksa == '') {
        $sql .= " AND kamar_inap.stts_pulang = '-'";
      }
      if ($status_periksa == 'belum') {
        $sql .= " AND kamar_inap.stts_pulang = '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'selesai') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'lunas') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_keluar BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'belum_lengkap_rad') {
        $sql .= " AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
    } else {
      $sql = "SELECT reg_periksa.*, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM reg_periksa 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE reg_periksa.tgl_registrasi BETWEEN ? AND ?";
      $params[] = $tgl_kunjungan;
      $params[] = $tgl_kunjungan_akhir;

      if ($status_periksa == 'belum') {
        $sql .= " AND reg_periksa.stts = 'Belum'";
      }
      if ($status_periksa == 'selesai') {
        $sql .= " AND reg_periksa.stts = 'Sudah'";
      }
      if ($status_periksa == 'lunas') {
        $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
      }
    }

    if (!empty($searchValue)) {
      $sql .= " AND (reg_periksa.no_rawat LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR dokter.nm_dokter LIKE ?)";
      $params[] = "%$searchValue%";
      $params[] = "%$searchValue%";
      $params[] = "%$searchValue%";
      $params[] = "%$searchValue%";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $totalRecords = $stmt->rowCount();

    $sql .= " ORDER BY (SELECT COUNT(noorder) FROM permintaan_radiologi WHERE no_rawat = reg_periksa.no_rawat AND tgl_hasil < '2000-01-01') DESC, $columnName $columnSortOrder LIMIT $start, $length";

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
      foreach ($row as $key => $value) {
        if (is_string($value)) {
          $row[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
      }
      if ($type == 'ranap') {
        $dpjp_ranap = $this->db('dpjp_ranap')
          ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
          ->where('no_rawat', $row['no_rawat'])
          ->toArray();
        $row['dokter'] = htmlspecialchars_array($dpjp_ranap);
      }
    }
    unset($row);

    return [
      "status" => "success",
      "data" => $rows,
      "meta" => [
        "page" => floor($start / $length) + 1,
        "per_page" => intval($length),
        "total" => $totalRecords
      ]
    ];
  }

  public function apiShow($no_rawat = null)
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }
    $no_rawat = revertNoRawat($no_rawat);
    $row = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    if ($row) {
      return ['status' => 'success', 'data' => htmlspecialchars_array($row)];
    } else {
      return ['status' => 'error', 'message' => 'Not found'];
    }
  }

  public function apiSave()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['no_rkm_medis'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    $input['tgl_registrasi'] = $input['tgl_registrasi'] ?? date('Y-m-d');
    $input['jam_reg'] = $input['jam_reg'] ?? date('H:i:s');
    $input['kd_dokter'] = $input['kd_dokter'] ?? $this->settings->get('settings.pj_radiologi');

    try {
      if (!$this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->oneArray()) {
        $input['status_lanjut'] = 'Ralan';
        $input['stts'] = 'Belum';
        $input['status_bayar'] = 'Belum Bayar';
        $input['p_jawab'] = $input['p_jawab'] ?? '-';
        $input['almt_pj'] = $input['almt_pj'] ?? '-';
        $input['hubunganpj'] = $input['hubunganpj'] ?? '-';

        $poliklinik = $this->db('poliklinik')->where('kd_poli', $this->settings('settings', 'radiologi'))->oneArray();
        $input['biaya_reg'] = $poliklinik['registrasi'];

        $pasien = $this->db('pasien')->where('no_rkm_medis', $input['no_rkm_medis'])->oneArray();

        $birthDate = new \DateTime($pasien['tgl_lahir']);
        $today = new \DateTime("today");
        $umur_daftar = "0";
        $status_umur = 'Hr';
        if ($birthDate < $today) {
          $y = $today->diff($birthDate)->y;
          $m = $today->diff($birthDate)->m;
          $d = $today->diff($birthDate)->d;
          $umur_daftar = $d;
          $status_umur = "Hr";
          if ($y != '0') {
            $umur_daftar = $y;
            $status_umur = "Th";
          }
          if ($y == '0' && $m != '0') {
            $umur_daftar = $m;
            $status_umur = "Bl";
          }
        }

        $input['umurdaftar'] = $umur_daftar;
        $input['sttsumur'] = $status_umur;
        $input['status_poli'] = 'Lama';
        $input['kd_poli'] = $this->settings('settings', 'radiologi');

        unset($input['kat']);
        $this->db('reg_periksa')->save($input);
        return ['status' => 'created', 'data' => htmlspecialchars_array($input)];
      } else {
        $updateData = [];
        if (isset($input['kd_dokter']))
          $updateData['kd_dokter'] = $input['kd_dokter'];
        if (isset($input['kd_pj']))
          $updateData['kd_pj'] = $input['kd_pj'];

        $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->update($updateData);
        return ['status' => 'updated', 'data' => htmlspecialchars_array($updateData)];
      }
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiUpdate($no_rawat = null)
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }

    $no_rawat = revertNoRawat($no_rawat);

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    try {
      $this->db('reg_periksa')->where('no_rawat', $no_rawat)->update($input);
      return ['status' => 'updated', 'data' => htmlspecialchars_array($input)];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiDelete($no_rawat = null)
  {
    $username = $this->core->checkAuth('DELETE');
    if (!$this->core->checkPermission($username, 'can_delete', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }
    $no_rawat = revertNoRawat($no_rawat);

    if (!$this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray()) {
      return ['status' => 'error', 'message' => 'No rawat not found'];
    }

    try {
      $this->db('reg_periksa')->where('no_rawat', $no_rawat)->delete();
      return ['status' => 'deleted', 'no_rawat' => $no_rawat];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiSaveDetail()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['kat']) || empty($input['no_rawat']) || empty($input['kd_jenis_prw'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    try {
      if ($input['kat'] == 'radiologi') {
        $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $input['kd_jenis_prw'])->oneArray();
        $this->db('periksa_radiologi')
          ->save([
            'no_rawat' => $input['no_rawat'],
            'nip' => $input['nip'] ?? $this->core->getUserInfo('username', null, true),
            'kd_jenis_prw' => $input['kd_jenis_prw'],
            'tgl_periksa' => $input['tgl_perawatan'],
            'jam' => $input['jam_rawat'],
            'dokter_perujuk' => $input['kode_provider'],
            'bagian_rs' => $jns_perawatan['bagian_rs'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
            'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
            'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya' => $jns_perawatan['total_byr'],
            'kd_dokter' => $input['kd_dokter'] ?? $this->settings->get('settings.pj_radiologi'),
            'status' => $input['status'],
            'proyeksi' => '',
            'kV' => '',
            'mAS' => '',
            'FFD' => '',
            'BSF' => '',
            'inak' => '',
            'jml_penyinaran' => '',
            'dosis' => ''
          ]);
        return ['status' => 'success', 'message' => 'Detail saved'];
      } else {
        return ['status' => 'error', 'message' => 'Category not supported'];
      }
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiDeleteDetail()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_delete', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['no_rawat']) || empty($input['kd_jenis_prw']) || empty($input['tgl_perawatan']) || empty($input['jam_rawat'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    try {
      $this->db('periksa_radiologi')
        ->where('no_rawat', $input['no_rawat'])
        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
        ->where('tgl_periksa', $input['tgl_perawatan'])
        ->where('jam', $input['jam_rawat'])
        ->where('status', 'Ralan')
        ->delete();

      return ['status' => 'success', 'message' => 'Detail deleted'];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiSaveValidasi()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['no_rawat']) || empty($input['noorder']) || empty($input['tgl_permintaan']) || empty($input['jam_permintaan'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    try {
      $permintaan_radiologi = $this->db('permintaan_radiologi')->where('no_rawat', $input['no_rawat'])->where('noorder', $input['noorder'])->oneArray();
      $this->db('permintaan_radiologi')->where('no_rawat', $input['no_rawat'])->where('noorder', $input['noorder'])->save(['tgl_sampel' => date('Y-m-d'), 'jam_sampel' => date('H:i:s')]);
      $permintaan_pemeriksaan_radiologi = $this->db('permintaan_pemeriksaan_radiologi')->where('noorder', $input['noorder'])->toArray();
      foreach ($permintaan_pemeriksaan_radiologi as $row) {
        $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
        $this->db('periksa_radiologi')
          ->save([
            'no_rawat' => $input['no_rawat'],
            'nip' => $this->core->getUserInfo('username', null, true),
            'kd_jenis_prw' => $row['kd_jenis_prw'],
            'tgl_periksa' => $input['tgl_permintaan'],
            'jam' => $input['jam_permintaan'],
            'dokter_perujuk' => $permintaan_radiologi['dokter_perujuk'],
            'bagian_rs' => $jns_perawatan['bagian_rs'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
            'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
            'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya' => $jns_perawatan['total_byr'],
            'kd_dokter' => $this->settings->get('settings.pj_radiologi'),
            'status' => $input['status'] ?? 'Ralan',
            'proyeksi' => '',
            'kV' => '',
            'mAS' => '',
            'FFD' => '',
            'BSF' => '',
            'inak' => '',
            'jml_penyinaran' => '',
            'dosis' => ''
          ]);
      }
      return ['status' => 'success', 'message' => 'Permintaan validated'];
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiShowDetail($status = null, $no_rawat = null, $noorder = null)
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_read', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rawat) {
      return ['status' => 'error', 'message' => 'No rawat missing'];
    }
    $no_rawat = revertNorawat($no_rawat);
    $status = trim($status);

    $pasien = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    $patient_info = [
      'nm_pasien' => $pasien['nm_pasien'] ?? '',
      'no_rkm_medis' => $pasien['no_rkm_medis'] ?? ''
    ];

    try {
      $query = $this->db('permintaan_radiologi')
        ->join('permintaan_pemeriksaan_radiologi', 'permintaan_pemeriksaan_radiologi.noorder = permintaan_radiologi.noorder')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('permintaan_radiologi.no_rawat', $no_rawat);

      if ($noorder) {
        $query->where('permintaan_radiologi.noorder', $noorder);
      }

      $permintaan_radiologi = $query->toArray();

      return [
        'status' => 'success',
        'patient' => $patient_info,
        'data' => [
          'permintaan_radiologi' => htmlspecialchars_array($permintaan_radiologi)
        ]
      ];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function apiSaveHasil()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }
    if (!$this->canInputHasilForUsername((string) $username)) {
      return ['status' => 'error', 'message' => 'Hanya dr. JANE, Sp.Rad yang diperbolehkan menginput atau mengubah hasil expertise radiologi.'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    try {
      $hasil = $this->db('hasil_radiologi')
        ->save([
          'no_rawat' => $input['no_rawat'],
          'tgl_periksa' => $input['tgl_periksa'],
          'jam' => $input['jam'],
          'hasil' => $input['hasil']
        ]);

      if ($hasil) {
        return ['status' => 'success', 'message' => 'Hasil saved'];
      }
      return ['status' => 'error', 'message' => 'Failed to save hasil'];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function apiDeleteHasil()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_delete', 'radiologi')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    try {
      $this->db('hasil_radiologi')
        ->where('no_rawat', $input['no_rawat'])
        ->where('tgl_periksa', $input['tgl_perawatan'])
        ->where('jam', $input['jam_rawat'])
        ->delete();
      $this->db('gambar_radiologi')
        ->where('no_rawat', $input['no_rawat'])
        ->where('tgl_periksa', $input['tgl_perawatan'])
        ->where('jam', $input['jam_rawat'])
        ->delete();
      return ['status' => 'success', 'message' => 'Hasil deleted'];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function anyManage($type = "ralan")
  {
    $tgl_kunjungan = date('Y-m-d');
    $tgl_kunjungan_akhir = date('Y-m-d');
    $status_periksa = '';
    $status_bayar = '';
    $status_pulang = '';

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
    $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_pulang, $status_bayar, $type);
    return $this->draw('manage.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'type' => $type, 'no_rawat_baru' => '', 'no_reg_baru' => '']);
  }

  public function anyDisplay()
  {
    $tgl_kunjungan = date('Y-m-d');
    $tgl_kunjungan_akhir = date('Y-m-d');
    $status_periksa = '';
    $status_bayar = '';
    $status_pulang = '';
    $type = htmlspecialchars(isset_or($_POST['status'], ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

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
    $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_pulang, $status_bayar, $type);
    echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'type' => $type, 'no_rawat_baru' => '', 'no_reg_baru' => '']);
    exit();
  }

  public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa = '', $status_pulang = '', $status_bayar = '', $type = '')
  {
    $this->_addHeaderFiles();

    $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
    $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
    $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
    $this->assign['no_rawat'] = '';
    $this->assign['no_reg'] = '';
    $this->assign['no_rawat_baru'] = '';
    $this->assign['no_reg_baru'] = '';
    $this->assign['tgl_kunjungan'] = $tgl_kunjungan;
    $this->assign['tgl_kunjungan_akhir'] = $tgl_kunjungan_akhir;
    $this->assign['post_no_rawat'] = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
    $this->assign['tgl_registrasi'] = date('Y-m-d');
    $this->assign['jam_reg'] = date('H:i:s');

    $params = [];
    $sql = "SELECT reg_periksa.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM reg_periksa, pasien, dokter, poliklinik, penjab
          WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj
          AND (reg_periksa.no_rawat IN (SELECT no_rawat FROM permintaan_radiologi) OR reg_periksa.kd_poli = '" . $this->settings('settings', 'radiologi') . "')";
    $params[] = $tgl_kunjungan;
    $params[] = $tgl_kunjungan_akhir;

    if ($status_periksa == 'belum') {
      $sql .= " AND reg_periksa.stts = 'Belum'";
    }
    if ($status_periksa == 'selesai') {
      $sql .= " AND reg_periksa.stts = 'Sudah'";
    }
    if ($status_periksa == 'lunas') {
      $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
    }

    if ($type == 'permintaan') {
      $sql = "SELECT permintaan_radiologi.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_radiologi 
                    JOIN reg_periksa ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_radiologi.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_radiologi.tgl_permintaan BETWEEN ? AND ?";
      $params[] = $tgl_kunjungan;
      $params[] = $tgl_kunjungan_akhir;

      if ($status_periksa != '') {
        $sql .= " AND permintaan_radiologi.status = ?";
        $params[] = ucfirst(strtolower($status_periksa));
      }
    } elseif ($type == 'ranap') {
      $sql = "SELECT
              kamar_inap.*,
              reg_periksa.*,
              pasien.*,
              kamar.*,
              bangsal.*,
              penjab.*
            FROM
              kamar_inap,
              reg_periksa,
              pasien,
              kamar,
              bangsal,
              penjab
            WHERE
              kamar_inap.no_rawat=reg_periksa.no_rawat
            AND
              reg_periksa.no_rkm_medis=pasien.no_rkm_medis
            AND
              kamar_inap.kd_kamar=kamar.kd_kamar
            AND
              bangsal.kd_bangsal=kamar.kd_bangsal
            AND
              reg_periksa.kd_pj=penjab.kd_pj";
      $params = []; // Reset params for new query

      if ($status_periksa == '') {
        $sql .= " AND kamar_inap.stts_pulang = '-'";
      }
      if ($status_periksa == 'belum') {
        $sql .= " AND kamar_inap.stts_pulang = '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'selesai') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'lunas') {
        $sql .= " AND kamar_inap.stts_pulang != '-' AND kamar_inap.tgl_keluar BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }
      if ($status_periksa == 'belum_lengkap_rad') {
        $sql .= " AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;
      }

    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Batch lookup kesiapan SATUSEHAT Radiologi (expertise hasil_radiologi, DICOM Mini PACS, mapping LOINC)
    $radNoRawats = [];
    foreach ($rows as $r) {
      if (!empty($r['no_rawat'])) {
        $radNoRawats[$r['no_rawat']] = $r['no_rawat'];
      }
    }
    $radNoRawatVals = array_values($radNoRawats);
    $radHasPeriksa = [];
    $radHasHasil = [];
    $radHasDicom = [];
    $radUnmapped = [];
    if (!empty($radNoRawatVals)) {
      $pdoRad = $this->db()->pdo();
      foreach (array_chunk($radNoRawatVals, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        try {
          $stP = $pdoRad->prepare("SELECT DISTINCT no_rawat FROM periksa_radiologi WHERE no_rawat IN ($ph)");
          $stP->execute($chunk);
          foreach ($stP->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
            $radHasPeriksa[$nr] = true;
          }
        } catch (\Throwable $e) {
        }
        try {
          $stH = $pdoRad->prepare("SELECT DISTINCT no_rawat FROM hasil_radiologi WHERE no_rawat IN ($ph) AND TRIM(COALESCE(hasil, '')) != ''");
          $stH->execute($chunk);
          foreach ($stH->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
            $radHasHasil[$nr] = true;
          }
        } catch (\Throwable $e) {
        }
        try {
          $stD = $pdoRad->prepare("SELECT DISTINCT no_rawat FROM mlite_mini_pacs_study WHERE no_rawat IN ($ph)");
          $stD->execute($chunk);
          foreach ($stD->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
            $radHasDicom[$nr] = true;
          }
        } catch (\Throwable $e) {
        }
        try {
          $stSs = $pdoRad->prepare("SELECT DISTINCT no_rawat FROM mlite_satu_sehat_response WHERE no_rawat IN ($ph) AND COALESCE(id_imaging_study, '') != ''");
          $stSs->execute($chunk);
          foreach ($stSs->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
            $radHasDicom[$nr] = true;
          }
        } catch (\Throwable $e) {
        }
        try {
          $stM = $pdoRad->prepare(
            "SELECT DISTINCT pr.no_rawat
             FROM permintaan_radiologi pr
             JOIN permintaan_pemeriksaan_radiologi ppr ON ppr.noorder = pr.noorder
             LEFT JOIN mlite_satu_sehat_mapping_rad mr ON mr.kd_jenis_prw = ppr.kd_jenis_prw AND COALESCE(mr.code, '') != ''
             WHERE pr.no_rawat IN ($ph) AND mr.kd_jenis_prw IS NULL"
          );
          $stM->execute($chunk);
          foreach ($stM->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
            $radUnmapped[$nr] = true;
          }
        } catch (\Throwable $e) {
        }
      }
    }

    $radBelumExpertiseCount = 0;
    $radBelumDicomCount = 0;
    $radUnmappedCount = 0;
    $radBelumLengkapCount = 0;

    $this->assign['list'] = [];
    foreach ($rows as $row) {
      $dpjp_ranap = $this->db('dpjp_ranap')
        ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();
      $row['dokter'] = $dpjp_ranap;
      
      $cek_permintaan = $this->db('permintaan_radiologi')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();
      
      // Status radiologi per no_rawat (mirip tampilan status apotek):
      // 3 = Order Baru (ada permintaan belum divalidasi / tgl_sampel kosong)
      // 2 = Diproses (sudah divalidasi, hasil belum keluar)
      // 1 = Selesai (semua permintaan sudah ada tgl_hasil)
      // 0 = Belum ada permintaan
      $status_rad = '-';
      $status_prioritas = 0;
      $status_warna = 'default';
      if (!empty($cek_permintaan)) {
          $status_rad = 'Selesai';
          $status_prioritas = 1;
          $status_warna = 'success';
          foreach ($cek_permintaan as $p) {
              if (!empty($p['tgl_hasil']) && $p['tgl_hasil'] >= '2000-01-01') {
                  continue;
              }
              if ($p['tgl_sampel'] == '0000-00-00' || $p['tgl_sampel'] < '2000-01-01') {
                  $status_rad = 'Order Baru';
                  $status_prioritas = 3;
                  $status_warna = 'danger';
                  break;
              }
              $status_rad = 'Diproses';
              $status_prioritas = 2;
              $status_warna = 'warning';
          }
      }
      
      $row['status_radiologi'] = $status_rad;
      $row['status_radiologi_prioritas'] = $status_prioritas;
      $row['status_radiologi_warna'] = $status_warna;

      $nr = $row['no_rawat'];
      $hasRadActivity = !empty($cek_permintaan) || !empty($radHasPeriksa[$nr]);
      $hasExp = !empty($radHasHasil[$nr]);
      $hasDcm = !empty($radHasDicom[$nr]);
      $isUnmap = !empty($radUnmapped[$nr]);
      $radBelumLengkap = ($hasRadActivity && ($row['stts'] ?? '') !== 'Batal' && (!$hasExp || !$hasDcm || $isUnmap));

      $row['ss_rad_active'] = $hasRadActivity ? '1' : '0';
      $row['ss_rad_expertise'] = $hasExp ? '1' : '0';
      $row['ss_rad_dicom'] = $hasDcm ? '1' : '0';
      $row['ss_rad_unmapped'] = $isUnmap ? '1' : '0';
      if ($hasRadActivity && ($row['stts'] ?? '') !== 'Batal') {
        if (!$hasExp) $radBelumExpertiseCount++;
        if (!$hasDcm) $radBelumDicomCount++;
        if ($isUnmap) $radUnmappedCount++;
        if ($radBelumLengkap) $radBelumLengkapCount++;
      }

      if ($status_periksa == 'belum_lengkap_rad' && !$radBelumLengkap) {
        continue;
      }
      
      $this->assign['list'][] = $row;
    }

    $this->assign['ss_rad_belum_expertise'] = $radBelumExpertiseCount;
    $this->assign['ss_rad_belum_dicom'] = $radBelumDicomCount;
    $this->assign['ss_rad_unmapped'] = $radUnmappedCount;
    $this->assign['ss_rad_belum_lengkap_count'] = $radBelumLengkapCount;
    $this->assign['status_periksa_aktif'] = $status_periksa;

    usort($this->assign['list'], function ($a, $b) {
      $pa = isset($a['status_radiologi_prioritas']) ? $a['status_radiologi_prioritas'] : 0;
      $pb = isset($b['status_radiologi_prioritas']) ? $b['status_radiologi_prioritas'] : 0;
      if ($pa != $pb) {
        return $pb - $pa;
      }
      return strcmp(isset($b['tgl_registrasi']) ? $b['tgl_registrasi'] : '', isset($a['tgl_registrasi']) ? $a['tgl_registrasi'] : '');
    });

    if (isset($_POST['no_rawat'])) {
      $this->assign['reg_periksa'] = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->where('no_rawat', $_POST['no_rawat'])
        ->oneArray();
      if ($type == 'permintaan') {
        $sql = "SELECT permintaan_radiologi.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_radiologi 
                    JOIN reg_periksa ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_radiologi.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_radiologi.tgl_permintaan BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;

        if ($status_periksa != '') {
          $sql .= " AND permintaan_radiologi.status = ?";
          $params[] = ucfirst(strtolower($status_periksa));
        }
      } elseif ($type == 'ranap') {
        $this->assign['kamar_inap'] = $this->db('kamar_inap')
          ->join('reg_periksa', 'reg_periksa.no_rawat=kamar_inap.no_rawat')
          ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
          ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
          ->join('dpjp_ranap', 'dpjp_ranap.no_rawat=kamar_inap.no_rawat')
          ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->where('kamar_inap.no_rawat', $_POST['no_rawat'])
          ->oneArray();
      }
    } else {
      $this->assign['reg_periksa'] = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_reg' => '',
        'no_rawat' => '',
        'tgl_registrasi' => '',
        'jam_reg' => '',
        'kd_dokter' => '',
        'no_rm' => '',
        'kd_poli' => '',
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
        'nm_pasien' => '',
        'tgl_lahir' => '',
        'jk' => '',
        'alamat' => '',
        'no_tlp' => '',
        'pekerjaan' => ''
      ];
      if ($type == 'permintaan') {
        $sql = "SELECT permintaan_radiologi.*, reg_periksa.no_rkm_medis, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM permintaan_radiologi 
                    JOIN reg_periksa ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON permintaan_radiologi.dokter_perujuk = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
                    WHERE permintaan_radiologi.tgl_permintaan BETWEEN ? AND ?";
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;

        if ($status_periksa != '') {
          $sql .= " AND permintaan_radiologi.status = ?";
          $params[] = ucfirst(strtolower($status_periksa));
        }
      } elseif ($type == 'ranap') {
        $this->assign['reg_periksa'] = [
          'tgl_masuk' => date('Y-m-d'),
          'jam_masuk' => date('H:i:s'),
          'tgl_keluar' => date('Y-m-d'),
          'jam_keluar' => date('H:i:s'),
          'no_rkm_medis' => '',
          'nm_pasien' => '',
          'tgl_lahir' => '',
          'jk' => '',
          'alamat' => '',
          'no_tlp' => '',
          'no_rawat' => '',
          'no_reg' => '',
          'kd_dokter' => '',
          'kd_kamar' => '',
          'kd_pj' => '',
          'diagnosa_awal' => '',
          'diagnosa_akhir' => '',
          'stts_pulang' => '',
          'lama' => ''
        ];
      }
    }
  }

  public function anyForm()
  {

    $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
    $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
    $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
    $this->assign['no_rawat'] = '';
    $this->assign['no_reg'] = '';
    $this->assign['no_rawat_baru'] = '';
    $this->assign['no_reg_baru'] = '';
    $this->assign['tgl_registrasi'] = date('Y-m-d');
    $this->assign['jam_reg'] = date('H:i:s');
    if (isset($_POST['no_rawat'])) {
      $no_rawat = htmlspecialchars($_POST['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $this->assign['reg_periksa'] = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      echo $this->draw('form.html', [
        'rawat_jalan' => htmlspecialchars_array($this->assign),
        'no_rawat_baru' => '',
        'no_reg_baru' => ''
      ]);
    } else {
      $this->assign['reg_periksa'] = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_reg' => '',
        'no_rawat' => '',
        'tgl_registrasi' => '',
        'jam_reg' => '',
        'kd_dokter' => '',
        'no_rm' => '',
        'kd_poli' => '',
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
        'nm_pasien' => '',
        'tgl_lahir' => '',
        'jk' => '',
        'alamat' => '',
        'no_tlp' => '',
        'pekerjaan' => ''
      ];
      echo $this->draw('form.html', [
        'rawat_jalan' => htmlspecialchars_array($this->assign),
        'no_rawat_baru' => '',
        'no_reg_baru' => ''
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
        $bg_status = 'text-danger';
      } else {
        $result = $this->db('reg_periksa')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        if ($result >= 1) {
          $stts_daftar = 'Lama';
          $bg_status = 'text-info';
          $stts_daftar_hidden = $stts_daftar;
        } else {
          $stts_daftar = 'Baru';
          $bg_status = 'text-success';
          $stts_daftar_hidden = $stts_daftar;
        }
      }
      echo $this->draw('stts.daftar.html', ['stts_daftar' => htmlspecialchars($stts_daftar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'stts_daftar_hidden' => htmlspecialchars($stts_daftar_hidden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'bg_status' => htmlspecialchars($bg_status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
    } else {
      $no_rawat = htmlspecialchars($_POST['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $rawat = $this->db('reg_periksa')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      echo $this->draw('stts.daftar.html', [
        'stts_daftar' => htmlspecialchars($rawat['stts_daftar'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'stts_daftar_hidden' => htmlspecialchars($rawat['stts_daftar'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'bg_status' => ''
      ]);
    }
    exit();
  }

  public function postSave()
  {
    if (!$this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {

      $_POST['status_lanjut'] = 'Ralan';
      $_POST['stts'] = 'Belum';
      $_POST['status_bayar'] = 'Belum Bayar';
      $_POST['p_jawab'] = '-';
      $_POST['almt_pj'] = '-';
      $_POST['hubunganpj'] = '-';

      $poliklinik = $this->db('poliklinik')->where('kd_poli', $this->settings('settings', 'radiologi'))->oneArray();

      $_POST['biaya_reg'] = $poliklinik['registrasi'];

      $pasien = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();

      $birthDate = new \DateTime($pasien['tgl_lahir']);
      $today = new \DateTime("today");
      $umur_daftar = "0";
      $status_umur = 'Hr';
      if ($birthDate < $today) {
        $y = $today->diff($birthDate)->y;
        $m = $today->diff($birthDate)->m;
        $d = $today->diff($birthDate)->d;
        $umur_daftar = $d;
        $status_umur = "Hr";
        if ($y != '0') {
          $umur_daftar = $y;
          $status_umur = "Th";
        }
        if ($y == '0' && $m != '0') {
          $umur_daftar = $m;
          $status_umur = "Bl";
        }
      }

      $_POST['umurdaftar'] = $umur_daftar;
      $_POST['sttsumur'] = $status_umur;
      $_POST['status_poli'] = 'Lama';
      $_POST['kd_poli'] = $this->settings('settings', 'radiologi');

      $query = $this->db('reg_periksa')->save($_POST);
    } else {
      $query = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
        'kd_dokter' => $_POST['kd_dokter'],
        'kd_pj' => $_POST['kd_pj']
      ]);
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
        ->limit(5)
        ->toArray();
    }
    echo $this->draw('pasien.html', ['pasien' => htmlspecialchars_array($pasien)]);
    exit();
  }

  public function getAntrian()
  {
    $settings = $this->settings('settings');
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
    $no_rawat = htmlspecialchars($_GET['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $rawat_jalan = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rawat', $no_rawat)
      ->oneArray();
    echo $this->draw('antrian.html', ['rawat_jalan' => htmlspecialchars_array($rawat_jalan)]);
    exit();
  }

  private function prepareCetakData(): array
  {
    /* =======================
     * SETTINGS & DATA DASAR
     * ======================= */
    $settings = $this->settings('settings');
    $this->tpl->set(
      'settings',
      $this->tpl->noParse_array(htmlspecialchars_array($settings))
    );

    $no_rawat = $_GET['no_rawat'] ?? '';
    $tgl = $_GET['tgl_periksa'] ?? '';
    $jam = $_GET['jam'] ?? '';
    $status = $_GET['status'] ?? '';
    $is_all = (empty($jam) || $jam === 'all');

    /* =======================
     * PJ RADIOLOGI + QR
     * ======================= */
    $pj_radiologi = $this->db('dokter')
      ->where('kd_dokter', $this->settings->get('settings.pj_radiologi'))
      ->oneArray();

    if ($is_all) {
      $ref_id = 'radiologi_' . str_replace('/', '', $no_rawat);
      try {
          $signature = $this->db('mlite_esignatures')
            ->where('ref_type', 'radiologi_hasil')
            ->like('ref_id', $ref_id . '%')
            ->desc('id')
            ->oneArray();
      } catch (\Throwable $e) {
          $signature = null;
      }
    } else {
      $ref_id = 'radiologi_' . str_replace('/', '', $no_rawat) . '_' . $tgl . '_' . str_replace(':', '', $jam);
      $ref_id_visit = 'radiologi_' . str_replace('/', '', $no_rawat);
      try {
          $signature = $this->db('mlite_esignatures')
            ->where('ref_type', 'radiologi_hasil')
            ->where('ref_id', $ref_id)
            ->oneArray();
          if (!$signature) {
            $signature = $this->db('mlite_esignatures')
              ->where('ref_type', 'radiologi_hasil')
              ->like('ref_id', $ref_id_visit . '%')
              ->desc('id')
              ->oneArray();
          }
      } catch (\Throwable $e) {
          $signature = null;
      }
    }

    $instansiRad = (string)($this->settings->get('settings.nama_instansi') ?: 'RSGM Gusti Hasan Aman');
    if ($signature) {
        $qrPayloadRad = \Systems\Lib\TteQrHelper::buildMetadataPayload($signature, $instansiRad);
    } else {
        $qrPayloadRad = $pj_radiologi['nm_dokter'] ?? 'Dokter Radiologi';
    }
    $qrPath = BASE_DIR . '/' . ADMIN . '/tmp/qrcode.png';
    \Systems\Lib\TteQrHelper::buildQrPngFile($qrPayloadRad, $qrPath, 4, 4);

    $qrCode = url() . '/' . ADMIN . '/tmp/qrcode.png?t=' . time();

    /* =======================
     * DATA PASIEN
     * ======================= */
    $pasien = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    /* =======================
     * PERIKSA RADIOLOGI & DOKTER PERUJUK
     * ======================= */
    if ($is_all) {
      $dokter_perujuk = $this->db('periksa_radiologi')
        ->join('pegawai', 'pegawai.nik=periksa_radiologi.dokter_perujuk')
        ->where('no_rawat', $no_rawat)
        ->oneArray();

      if (!$dokter_perujuk) {
        $dokter_perujuk = $this->db('reg_periksa')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->where('no_rawat', $no_rawat)
          ->select(['dokter.nm_dokter as nama', 'reg_periksa.no_rawat', 'reg_periksa.tgl_registrasi as tgl_periksa', 'reg_periksa.kd_poli'])
          ->oneArray();
      }

      $rowsQuery = $this->db('periksa_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
        ->join('reg_periksa', 'reg_periksa.no_rawat=periksa_radiologi.no_rawat')
        ->join('dokter', 'dokter.kd_dokter=periksa_radiologi.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->join('petugas', 'petugas.nip=periksa_radiologi.nip')
        ->where('periksa_radiologi.no_rawat', $no_rawat);

      if (!empty($status)) {
        $rowsQuery = $rowsQuery->where('periksa_radiologi.status', $status);
      }
      if (!empty($tgl)) {
        $rowsQuery = $rowsQuery->where('periksa_radiologi.tgl_periksa', $tgl);
      }
      $rows = $rowsQuery->toArray();

      if (empty($rows)) {
        $rows = $this->db('periksa_radiologi')
          ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
          ->join('reg_periksa', 'reg_periksa.no_rawat=periksa_radiologi.no_rawat')
          ->join('dokter', 'dokter.kd_dokter=periksa_radiologi.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->join('petugas', 'petugas.nip=periksa_radiologi.nip')
          ->where('periksa_radiologi.no_rawat', $no_rawat)
          ->toArray();
      }

      $hasilQuery = $this->db('hasil_radiologi')->where('no_rawat', $no_rawat);
      if (!empty($tgl)) {
        $hasilQuery = $hasilQuery->where('tgl_periksa', $tgl);
      }
      $hasil_radiologi = $hasilQuery->toArray();

      $gambarQuery = $this->db('gambar_radiologi')->where('no_rawat', $no_rawat);
      if (!empty($tgl)) {
        $gambarQuery = $gambarQuery->where('tgl_periksa', $tgl);
      }
      $gambar_radiologi = $gambarQuery->toArray();

    } else {
      $dokter_perujuk = $this->db('periksa_radiologi')
        ->join('pegawai', 'pegawai.nik=periksa_radiologi.dokter_perujuk')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_periksa', $tgl)
        ->where('jam', $jam)
        ->oneArray();

      if (!$dokter_perujuk) {
        $dokter_perujuk = $this->db('reg_periksa')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->where('no_rawat', $no_rawat)
          ->select(['dokter.nm_dokter as nama', 'reg_periksa.no_rawat', 'reg_periksa.tgl_registrasi as tgl_periksa', 'reg_periksa.kd_poli'])
          ->oneArray();
      }

      $rowsQuery = $this->db('periksa_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
        ->join('reg_periksa', 'reg_periksa.no_rawat=periksa_radiologi.no_rawat')
        ->join('dokter', 'dokter.kd_dokter=periksa_radiologi.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->join('petugas', 'petugas.nip=periksa_radiologi.nip')
        ->where('periksa_radiologi.no_rawat', $no_rawat)
        ->where('periksa_radiologi.tgl_periksa', $tgl)
        ->where('periksa_radiologi.jam', $jam);

      if (!empty($status)) {
        $rowsQuery = $rowsQuery->where('periksa_radiologi.status', ucfirst(strtolower($status)));
      }
      $rows = $rowsQuery->toArray();

      if (empty($rows)) {
        $rows = $this->db('periksa_radiologi')
          ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
          ->join('reg_periksa', 'reg_periksa.no_rawat=periksa_radiologi.no_rawat')
          ->join('dokter', 'dokter.kd_dokter=periksa_radiologi.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->join('petugas', 'petugas.nip=periksa_radiologi.nip')
          ->where('periksa_radiologi.no_rawat', $no_rawat)
          ->where('periksa_radiologi.jam', $jam)
          ->toArray();
      }

      $hasil_radiologi = $this->db('hasil_radiologi')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_periksa', $tgl)
        ->where('jam', $jam)
        ->toArray();

      $gambar_radiologi = $this->db('gambar_radiologi')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_periksa', $tgl)
        ->where('jam', $jam)
        ->toArray();
    }

    $periksa_radiologi = [];
    $jumlah_total_radiologi = 0;
    $no = 1;

    foreach ($rows as $row) {
      $jumlah_total_radiologi += $row['biaya'];
      $row['nomor'] = $no++;
      $row['status_periksa'] = !empty($row['status']) ? $row['status'] : $status;
      $periksa_radiologi[] = $row;
    }

    foreach ($hasil_radiologi as &$h) {
      $matched = $this->db('periksa_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
        ->where('periksa_radiologi.no_rawat', $no_rawat)
        ->where('periksa_radiologi.tgl_periksa', $h['tgl_periksa'])
        ->where('periksa_radiologi.jam', $h['jam'])
        ->oneArray();
      $h['nm_perawatan'] = $matched['nm_perawatan'] ?? '';
      $h['formatted_html'] = $this->formatExpertiseHtml((string) ($h['hasil'] ?? ''));
    }
    unset($h);

    foreach ($gambar_radiologi as &$g) {
      $matched = $this->db('periksa_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
        ->where('periksa_radiologi.no_rawat', $no_rawat)
        ->where('periksa_radiologi.tgl_periksa', $g['tgl_periksa'])
        ->where('periksa_radiologi.jam', $g['jam'])
        ->oneArray();
      $g['nm_perawatan'] = $matched['nm_perawatan'] ?? '';
    }
    unset($g);

    $examNames = [];
    foreach ($periksa_radiologi as $pr) {
      if (!empty($pr['nm_perawatan'])) {
        $examNames[$pr['nm_perawatan']] = $pr['nm_perawatan'];
      }
    }
    $nama_pemeriksaan = !empty($examNames) ? implode(', ', array_values($examNames)) : '-';

    $tgl_periksa_raw = $tgl ?: ($hasil_radiologi[0]['tgl_periksa'] ?? ($periksa_radiologi[0]['tgl_periksa'] ?? ($pasien['tgl_registrasi'] ?? '')));
    $tanggal_pemeriksaan_indo = $this->formatTanggalIndo($tgl_periksa_raw);
    $nama_dokter_ttd = !empty($pj_radiologi['nm_dokter'])
      ? $pj_radiologi['nm_dokter']
      : ($periksa_radiologi[0]['nm_dokter'] ?? '-');

    if ($is_all) {
      $filename = convertNorawat($no_rawat) . '_SEMUA_RADIOLOGI_' . ($tgl ?: date('Y-m-d'));
    } else {
      $filename = convertNorawat($dokter_perujuk['no_rawat'] ?? $no_rawat)
        . '_' . ($dokter_perujuk['kd_jenis_prw'] ?? 'RAD')
        . '_' . ($dokter_perujuk['tgl_periksa'] ?? ($tgl ?: date('Y-m-d')));
    }

    return [
      'no_rawat' => $no_rawat,
      'is_all' => $is_all,
      'pasien' => $pasien,
      'pj_radiologi' => $pj_radiologi,
      'dokter_perujuk' => $dokter_perujuk,
      'periksa_radiologi' => $periksa_radiologi,
      'hasil_radiologi' => $hasil_radiologi,
      'gambar_radiologi' => $gambar_radiologi,
      'jumlah_total_radiologi' => $jumlah_total_radiologi,
      'qrCode' => $qrCode,
      'qrPath' => $qrPath,
      'signature' => $signature,
      'nama_pemeriksaan' => $nama_pemeriksaan,
      'tanggal_pemeriksaan_indo' => $tanggal_pemeriksaan_indo,
      'nama_dokter_ttd' => $nama_dokter_ttd,
      'filename' => $filename,
    ];
  }

  public function getCetakHasil()
  {
    $data = $this->prepareCetakData();
    $no_rawat = $data['no_rawat'];
    $filename = $data['filename'];

    if (!is_dir(UPLOADS . '/radiologi')) {
      mkdir(UPLOADS . '/radiologi', 0777, true);
    }

    $pdfPath = UPLOADS . '/radiologi/' . $filename . '.pdf';
    if (file_exists($pdfPath)) {
      unlink($pdfPath);
    }

    if (!isset($_GET['action']) || $_GET['action'] != 'pdf') {
        echo $this->draw('cetakhasil.html', [
            'periksa_radiologi' => $data['periksa_radiologi'],
            'hasil_radiologi' => $data['hasil_radiologi'],
            'gambar_radiologi' => $data['gambar_radiologi'],
            'jumlah_total_radiologi' => $data['jumlah_total_radiologi'],
            'qrCode' => $data['qrCode'],
            'pj_radiologi' => $data['pj_radiologi']['nm_dokter'] ?? '',
            'dokter_perujuk' => htmlspecialchars_array($data['dokter_perujuk'])['nama'] ?? ($data['dokter_perujuk']['nm_dokter'] ?? '-'),
            'pasien' => $data['pasien'],
            'filename' => $filename,
            'is_all' => $data['is_all'],
            'no_rawat' => htmlspecialchars((string) ($_GET['no_rawat'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'wagateway' => $this->settings->get('wagateway'),
            'signature' => $data['signature']
        ]);
        exit;
    }

    $this->tpl->set('periksa_radiologi', $data['periksa_radiologi']);
    $this->tpl->set('hasil_radiologi', $data['hasil_radiologi']);
    $this->tpl->set('gambar_radiologi', $data['gambar_radiologi']);
    $this->tpl->set('jumlah_total_radiologi', $data['jumlah_total_radiologi']);
    $this->tpl->set('qrCode', $data['qrCode']);
    $this->tpl->set('pj_radiologi', $data['pj_radiologi']['nm_dokter'] ?? '');
    $this->tpl->set('dokter_perujuk', $data['dokter_perujuk']['nama'] ?? ($data['dokter_perujuk']['nm_dokter'] ?? '-'));
    $this->tpl->set('pasien', $data['pasien']);
    $this->tpl->set('is_all', $data['is_all']);
    $this->tpl->set('filename', $filename);
    $this->tpl->set('no_rawat', $no_rawat);
    $this->tpl->set('wagateway', $this->settings->get('wagateway'));
    $this->tpl->set('signature', $data['signature']);

    $html = $this->draw('cetakhasil.html');

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        $size = ob_get_length();
        if ($size !== false) {
            header("Content-Length: $size");
            header('Connection: close');
            ob_end_flush();
            @ob_flush();
            flush();
        }
    }

    try {
      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'orientation' => 'P'
      ]);

      $mpdf->SetHTMLHeader($this->core->setPrintHeader());
      $mpdf->SetHTMLFooter($this->core->setPrintFooter());

      $css = '
              del { display:none; }
              table { padding-top:1cm; padding-bottom:1cm; }
              td, th { border-bottom:1px solid #ddd; padding:5px; }
          ';

      $mpdf->WriteHTML(
        $this->core->setPrintCss(),
        \Mpdf\HTMLParserMode::HEADER_CSS
      );
      $mpdf->WriteHTML('<style>' . $css . '</style>');
      $mpdf->WriteHTML($html);

      $mpdf->Output($pdfPath, 'F');
    } catch (\Exception $e) {
      echo "<pre>mPDF Error: " . $e->getMessage() . "</pre>";
    }
    exit;
  }

  public function getCetakExpertise()
  {
    $data = $this->prepareCetakData();

    $this->tpl->set('periksa_radiologi', $data['periksa_radiologi']);
    $this->tpl->set('hasil_radiologi', $data['hasil_radiologi']);
    $this->tpl->set('qrCode', $data['qrPath']);
    $this->tpl->set('kopSrc', BASE_DIR . '/assets/img/KOP-SURAT.png');
    $this->tpl->set('nama_dokter_ttd', $data['nama_dokter_ttd']);
    $this->tpl->set('nama_pemeriksaan', $data['nama_pemeriksaan']);
    $this->tpl->set('tanggal_pemeriksaan_indo', $data['tanggal_pemeriksaan_indo']);
    $this->tpl->set('pasien', $data['pasien']);
    $this->tpl->set('signature', $data['signature']);

    $html = $this->draw('cetakexpertise.html');

    if (session_status() === PHP_SESSION_ACTIVE) {
      session_write_close();
    }

    try {
      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'orientation' => 'P',
        'margin_left' => 15,
        'margin_right' => 15,
        'margin_top' => 12,
        'margin_bottom' => 15
      ]);

      $mpdf->WriteHTML($html);

      while (ob_get_level() > 0) {
        ob_end_clean();
      }
      $mpdf->Output($data['filename'] . '_EXPERTISE.pdf', 'I');
    } catch (\Exception $e) {
      echo "<pre>mPDF Error: " . $e->getMessage() . "</pre>";
    }
    exit;
  }

  private function formatTanggalIndo(?string $tgl): string
  {
    $tgl = trim((string) $tgl);
    if ($tgl === '' || $tgl === '0000-00-00') {
      return '-';
    }
    $parts = explode('-', substr($tgl, 0, 10));
    if (count($parts) !== 3) {
      return $tgl;
    }
    $bulan = [
      '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
      '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
      '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
    ];
    return $parts[2] . ' ' . ($bulan[$parts[1]] ?? $parts[1]) . ' ' . $parts[0];
  }

  private function formatExpertiseHtml(string $text): string
  {
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($text));
    if ($normalized === '') {
      return '';
    }

    $lines = explode("\n", $normalized);
    $html = [];
    $inKesan = false;
    $sawHeader = false;

    foreach ($lines as $rawLine) {
      $trimmed = trim($rawLine);
      if ($trimmed === '') {
        $html[] = '<div style="height: 8px;"></div>';
        continue;
      }

      $escaped = htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      if (preg_match('/^Teman Sejawat,?\s*$/i', $trimmed)) {
        $html[] = '<div style="font-style: italic; margin-bottom: 4px;">' . $escaped . '</div>';
      } elseif (preg_match('/^Kesan\s*:?\s*$/i', $trimmed)) {
        $inKesan = true;
        $html[] = '<div style="font-weight: bold; margin-top: 12px; margin-bottom: 4px;">' . $escaped . '</div>';
      } elseif ($inKesan) {
        $html[] = '<div style="font-weight: bold; line-height: 1.6;">' . $escaped . '</div>';
      } elseif (!$sawHeader && !preg_match('/^[-*•\d]/', $trimmed) && preg_match('/View$/i', $trimmed)) {
        $sawHeader = true;
        $html[] = '<div style="font-weight: bold; margin-bottom: 6px;">' . $escaped . '</div>';
      } else {
        $sawHeader = true;
        $html[] = '<div style="line-height: 1.65;">' . $escaped . '</div>';
      }
    }

    return implode("\n", $html);
  }

  public function getCetakPermintaan()
  {
    $settings = $this->settings('settings');
    $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
    $pj_radiologi = $this->db('dokter')->where('kd_dokter', $this->settings->get('settings.pj_radiologi'))->oneArray();

    $qr = QRCode::getMinimumQRCode($pj_radiologi['nm_dokter'], QR_ERROR_CORRECT_LEVEL_L);
    $im = $qr->createImage(4, 4);
    imagepng($im, BASE_DIR . '/' . ADMIN . '/tmp/qrcode.png');
    imagedestroy($im);
    $qrCode = url() . "/" . ADMIN . "/tmp/qrcode.png";

    $pasien = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('no_rawat', $_GET['no_rawat'])
      ->oneArray();
    $dokter_perujuk = $this->db('permintaan_radiologi')
      ->join('pegawai', 'pegawai.nik=permintaan_radiologi.dokter_perujuk')
      ->where('no_rawat', $_GET['no_rawat'])
      ->where('permintaan_radiologi.status', strtolower($_GET['status']))
      ->group('no_rawat')
      ->oneArray();

    $status_cetak = isset($_GET['status']) ? strtolower($_GET['status']) : '';
    $fallback_periksa = $this->db('periksa_radiologi')
      ->where('no_rawat', $_GET['no_rawat'] ?? '')
      ->toArray();
    $permintaan_radiologi = $this->buildPermintaanRadiologiList(
      (string) ($_GET['no_rawat'] ?? ''),
      $status_cetak,
      $fallback_periksa
    );

    echo $this->draw('cetakpermintaan.html', [
      'permintaan_radiologi' => htmlspecialchars_array($permintaan_radiologi),
      'qrCode' => htmlspecialchars($qrCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      'pj_radiologi' => htmlspecialchars($pj_radiologi['nm_dokter'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      'dokter_perujuk' => htmlspecialchars($dokter_perujuk['nama'] ?? ($permintaan_radiologi[0]['nm_dokter'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      'pasien' => htmlspecialchars_array($pasien),
      'no_rawat' => htmlspecialchars($_GET['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    ]);
    exit();
  }

  public function postHapus()
  {
    $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->delete();
    exit();
  }

  public function postSaveDetail()
  {
    $no_rawat = trim($_POST['no_rawat'] ?? '');
    if (empty($no_rawat)) {
      exit();
    }

    $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    $dokter_perujuk = !empty($_POST['kode_provider'])
      ? trim((string) $_POST['kode_provider'])
      : ($reg_periksa['kd_dokter'] ?? $this->settings->get('settings.pj_radiologi'));
    $tgl_perawatan = $_POST['tgl_perawatan'] ?? date('Y-m-d');
    $jam_rawat = $_POST['jam_rawat'] ?? date('H:i:s');
    $status_layanan = $_POST['status'] ?? 'Ralan';
    $kd_jenis_prw = trim((string) ($_POST['kd_jenis_prw'] ?? ''));
    $has_radiologi_item = (($_POST['kat'] ?? '') == 'radiologi' && $kd_jenis_prw !== '');

    // 1. Simpan tindakan radiologi jika dipilih
    if ($has_radiologi_item) {
      $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $kd_jenis_prw)->oneArray();
      if ($jns_perawatan) {
        $this->db('periksa_radiologi')
          ->save([
            'no_rawat' => $no_rawat,
            'nip' => $this->core->getUserInfo('username', null, true),
            'kd_jenis_prw' => $kd_jenis_prw,
            'tgl_periksa' => $tgl_perawatan,
            'jam' => $jam_rawat,
            'dokter_perujuk' => $dokter_perujuk,
            'bagian_rs' => $jns_perawatan['bagian_rs'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
            'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
            'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya' => $jns_perawatan['total_byr'],
            'kd_dokter' => $this->settings->get('settings.pj_radiologi'),
            'status' => $status_layanan,
            'proyeksi' => '',
            'kV' => '',
            'mAS' => '',
            'FFD' => '',
            'BSF' => '',
            'inak' => '',
            'jml_penyinaran' => '',
            'dosis' => ''
          ]);
      }
    }

    // 2. Pastikan order permintaan_radiologi + catatan klinis tersimpan (termasuk pasien umum / tanpa catatan)
    $informasi_tambahan = trim($_POST['informasi_tambahan'] ?? '');
    $diagnosa_klinis = trim($_POST['diagnosa_klinis'] ?? '');

    if ($has_radiologi_item || !empty($informasi_tambahan) || !empty($diagnosa_klinis)) {
      $cekPermintaan = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->desc('tgl_permintaan')
        ->desc('jam_permintaan')
        ->oneArray();

      $stts_bayar_item = (($reg_periksa['status_bayar'] ?? '') === 'Sudah Bayar') ? 'Sudah' : 'Belum';

      if (!$cekPermintaan) {
        $prefix_rad = 'PR' . date('Ymd');
        $urut = $this->db('permintaan_radiologi')
          ->like('noorder', $prefix_rad . '%')
          ->nextRightNumber('noorder', 4);
        $noorder = $prefix_rad . sprintf('%04d', $urut);

        $this->db('permintaan_radiologi')->save([
          'noorder' => $noorder,
          'no_rawat' => $no_rawat,
          'tgl_permintaan' => $tgl_perawatan,
          'jam_permintaan' => $jam_rawat,
          'tgl_sampel' => $tgl_perawatan,
          'jam_sampel' => $jam_rawat,
          'tgl_hasil' => '0000-00-00',
          'jam_hasil' => '00:00:00',
          'dokter_perujuk' => $dokter_perujuk,
          'status' => strtolower($status_layanan),
          'informasi_tambahan' => $informasi_tambahan,
          'diagnosa_klinis' => $diagnosa_klinis
        ]);

        if ($kd_jenis_prw !== '') {
          $this->db('permintaan_pemeriksaan_radiologi')->save([
            'noorder' => $noorder,
            'kd_jenis_prw' => $kd_jenis_prw,
            'stts_bayar' => $stts_bayar_item
          ]);
        }
      } else {
        $updateData = [];
        if (!empty($informasi_tambahan)) {
          $updateData['informasi_tambahan'] = $informasi_tambahan;
        }
        if (!empty($diagnosa_klinis)) {
          $updateData['diagnosa_klinis'] = $diagnosa_klinis;
        }
        if (!empty($updateData)) {
          $this->db('permintaan_radiologi')
            ->where('no_rawat', $no_rawat)
            ->where('noorder', $cekPermintaan['noorder'])
            ->update($updateData);
        }
        if ($kd_jenis_prw !== '') {
          $sudah_item = $this->db('permintaan_pemeriksaan_radiologi')
            ->where('noorder', $cekPermintaan['noorder'])
            ->where('kd_jenis_prw', $kd_jenis_prw)
            ->oneArray();
          if (!$sudah_item) {
            $this->db('permintaan_pemeriksaan_radiologi')->save([
              'noorder' => $cekPermintaan['noorder'],
              'kd_jenis_prw' => $kd_jenis_prw,
              'stts_bayar' => $stts_bayar_item
            ]);
          }
        }
      }
    }

    exit();
  }

  public function postHapusCatatan()
  {
    $no_rawat = trim($_POST['no_rawat'] ?? '');
    $noorder = trim($_POST['noorder'] ?? '');

    if (!empty($no_rawat)) {
      $query = $this->db('permintaan_radiologi')->where('no_rawat', $no_rawat);
      if (!empty($noorder)) {
        $query = $query->where('noorder', $noorder);
      }
      $query->update(['informasi_tambahan' => '']);
    }
    echo json_encode(['status' => 'success']);
    exit();
  }

  public function postHapusRadiologi()
  {
    $this->db('periksa_radiologi')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
      ->where('tgl_periksa', $_POST['tgl_perawatan'])
      ->where('jam', $_POST['jam_rawat'])
      ->where('status', 'Ralan')
      ->delete();
    exit();
  }

  public function postHapusHasilRadiologi()
  {
    $this->db('hasil_radiologi')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('tgl_periksa', $_POST['tgl_perawatan'])
      ->where('jam', $_POST['jam_rawat'])
      ->delete();
    $this->db('gambar_radiologi')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('tgl_periksa', $_POST['tgl_perawatan'])
      ->where('jam', $_POST['jam_rawat'])
      ->delete();
    exit();
  }

  private function buildPermintaanRadiologiList(string $no_rawat, string $status_filter = '', array $fallback_periksa = []): array
  {
    if ($no_rawat === '') {
      return [];
    }

    $query = $this->db('permintaan_radiologi')
      ->select(['permintaan_radiologi.*', 'dokter.nm_dokter'])
      ->leftJoin('dokter', 'dokter.kd_dokter=permintaan_radiologi.dokter_perujuk')
      ->where('permintaan_radiologi.no_rawat', $no_rawat);
    if ($status_filter !== '') {
      $query = $query->where('permintaan_radiologi.status', strtolower($status_filter));
    }
    $rows = $query->toArray();

    // Fallback jika tidak ditemukan dengan filter status (misal status mismatch ralan/ranap)
    if (empty($rows)) {
      $rows = $this->db('permintaan_radiologi')
        ->select(['permintaan_radiologi.*', 'dokter.nm_dokter'])
        ->leftJoin('dokter', 'dokter.kd_dokter=permintaan_radiologi.dokter_perujuk')
        ->where('permintaan_radiologi.no_rawat', $no_rawat)
        ->toArray();
    }

    $radiologi = [];
    foreach ($rows as $row) {
      $rows2 = $this->db('permintaan_pemeriksaan_radiologi')
        ->select([
          'permintaan_pemeriksaan_radiologi.noorder',
          'permintaan_pemeriksaan_radiologi.kd_jenis_prw',
          'permintaan_pemeriksaan_radiologi.stts_bayar',
          'jns_perawatan_radiologi.nm_perawatan',
          'jns_perawatan_radiologi.kd_pj',
          'jns_perawatan_radiologi.status',
          'jns_perawatan_radiologi.kelas'
        ])
        ->leftJoin('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('permintaan_pemeriksaan_radiologi.noorder', $row['noorder'])
        ->toArray();
      $row['permintaan_pemeriksaan_radiologi'] = [];
      foreach ($rows2 as $row2) {
        $row2['nm_perawatan'] = $row2['nm_perawatan'] ?? $row2['kd_jenis_prw'];
        $row['permintaan_pemeriksaan_radiologi'][] = $row2;
      }
      $row['nm_dokter'] = $row['nm_dokter'] ?: '-';
      $radiologi[] = $row;
    }

    // Fallback untuk kunjungan (umum / langsung di Radiologi) yang sudah ada periksa_radiologi tanpa permintaan_radiologi
    if (empty($radiologi) && !empty($fallback_periksa)) {
      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
      $first = $fallback_periksa[0];
      $kd_perujuk = !empty($first['dokter_perujuk']) ? $first['dokter_perujuk'] : ($reg_periksa['kd_dokter'] ?? ($first['kd_dokter'] ?? ''));
      $dok_perujuk = $kd_perujuk ? $this->db('dokter')->where('kd_dokter', $kd_perujuk)->oneArray() : null;
      $stts_bayar = (($reg_periksa['status_bayar'] ?? '') === 'Sudah Bayar') ? 'Sudah' : 'Belum';
      $autoNoorder = 'AUTO-' . convertNorawat($no_rawat);

      $items = [];
      $seen = [];
      foreach ($fallback_periksa as $fp) {
        $kd = $fp['kd_jenis_prw'] ?? '';
        if ($kd === '' || isset($seen[$kd])) {
          continue;
        }
        $seen[$kd] = true;
        $jns = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $kd)->oneArray();
        $items[] = [
          'noorder' => $autoNoorder,
          'kd_jenis_prw' => $kd,
          'stts_bayar' => $stts_bayar,
          'nm_perawatan' => $jns['nm_perawatan'] ?? $kd,
          'kd_pj' => $jns['kd_pj'] ?? '',
          'status' => $jns['status'] ?? '',
          'kelas' => $jns['kelas'] ?? ''
        ];
      }

      if (!empty($items)) {
        $radiologi[] = [
          'noorder' => $autoNoorder,
          'no_rawat' => $no_rawat,
          'tgl_permintaan' => $first['tgl_periksa'] ?? ($reg_periksa['tgl_registrasi'] ?? date('Y-m-d')),
          'jam_permintaan' => $first['jam'] ?? ($reg_periksa['jam_reg'] ?? date('H:i:s')),
          'tgl_sampel' => $first['tgl_periksa'] ?? date('Y-m-d'),
          'jam_sampel' => $first['jam'] ?? date('H:i:s'),
          'tgl_hasil' => '0000-00-00',
          'jam_hasil' => '00:00:00',
          'dokter_perujuk' => $kd_perujuk,
          'nm_dokter' => $dok_perujuk['nm_dokter'] ?? ($first['nm_dokter'] ?? '-'),
          'status' => strtolower($first['status'] ?? 'ralan'),
          'informasi_tambahan' => '',
          'diagnosa_klinis' => '',
          'permintaan_pemeriksaan_radiologi' => $items
        ];
      }
    }

    return $radiologi;
  }

  public function anyRincian()
  {
    $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
    $status_input = isset($_POST['status']) && $_POST['status'] !== '' ? $_POST['status'] : 'Ralan';
    $status_lower = strtolower($status_input);

    $periksa_fallback = !empty($no_rawat)
      ? $this->db('periksa_radiologi')->where('no_rawat', $no_rawat)->toArray()
      : [];
    $radiologi = $this->buildPermintaanRadiologiList($no_rawat, $status_lower, $periksa_fallback);

    $periksaQuery = $this->db('periksa_radiologi')
      ->select([
        'periksa_radiologi.no_rawat',
        'periksa_radiologi.tgl_periksa',
        'periksa_radiologi.jam',
        'periksa_radiologi.nip',
        'periksa_radiologi.kd_dokter',
        'periksa_radiologi.kd_jenis_prw',
        'periksa_radiologi.dokter_perujuk',
        'periksa_radiologi.status',
        'dokter.nm_dokter',
        'penjab.png_jawab',
        'petugas.nama as nama_petugas'
      ])
      ->join('reg_periksa', 'reg_periksa.no_rawat=periksa_radiologi.no_rawat')
      ->join('dokter', 'dokter.kd_dokter=periksa_radiologi.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->join('petugas', 'petugas.nip=periksa_radiologi.nip')
      ->where('periksa_radiologi.no_rawat', $no_rawat);
    if (!empty($status_input)) {
      $periksaQuery = $periksaQuery->where('periksa_radiologi.status', $status_input);
    }
    $rows_periksa_radiologi = $periksaQuery
      ->group('periksa_radiologi.no_rawat')
      ->group('periksa_radiologi.tgl_periksa')
      ->group('periksa_radiologi.jam')
      ->group('periksa_radiologi.nip')
      ->group('periksa_radiologi.kd_dokter')
      ->group('periksa_radiologi.kd_jenis_prw')
      ->group('periksa_radiologi.dokter_perujuk')
      ->group('periksa_radiologi.status')
      ->group('dokter.nm_dokter')
      ->group('penjab.png_jawab')
      ->group('petugas.nama')
      ->toArray();

    if (empty($rows_periksa_radiologi) && !empty($no_rawat)) {
      $rows_periksa_radiologi = $this->db('periksa_radiologi')
        ->select([
          'periksa_radiologi.no_rawat',
          'periksa_radiologi.tgl_periksa',
          'periksa_radiologi.jam',
          'periksa_radiologi.nip',
          'periksa_radiologi.kd_dokter',
          'periksa_radiologi.kd_jenis_prw',
          'periksa_radiologi.dokter_perujuk',
          'periksa_radiologi.status',
          'dokter.nm_dokter',
          'penjab.png_jawab',
          'petugas.nama as nama_petugas'
        ])
        ->join('reg_periksa', 'reg_periksa.no_rawat=periksa_radiologi.no_rawat')
        ->join('dokter', 'dokter.kd_dokter=periksa_radiologi.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->join('petugas', 'petugas.nip=periksa_radiologi.nip')
        ->where('periksa_radiologi.no_rawat', $no_rawat)
        ->group('periksa_radiologi.no_rawat')
        ->group('periksa_radiologi.tgl_periksa')
        ->group('periksa_radiologi.jam')
        ->group('periksa_radiologi.nip')
        ->group('periksa_radiologi.kd_dokter')
        ->group('periksa_radiologi.kd_jenis_prw')
        ->group('periksa_radiologi.dokter_perujuk')
        ->group('periksa_radiologi.status')
        ->group('dokter.nm_dokter')
        ->group('penjab.png_jawab')
        ->group('petugas.nama')
        ->toArray();
    }

    $periksa_radiologi = [];
    $jumlah_total_radiologi = 0;
    $no_radiologi = 1;
    foreach ($rows_periksa_radiologi as $row) {
      $row['nomor'] = $no_radiologi++;
      $row['status_periksa'] = $_POST['status'];
      $row['periksa_radiologi'] = $this->db('periksa_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
        ->where('periksa_radiologi.status', $_POST['status'])
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_periksa', $row['tgl_periksa'])
        ->where('jam', $row['jam'])
        ->where('periksa_radiologi.kd_jenis_prw', $row['kd_jenis_prw'])
        ->toArray();
        
      foreach ($row['periksa_radiologi'] as $detail) {
          $jumlah_total_radiologi += $detail['biaya'];
      }
      $row['hasil_radiologi'] = $this->db('hasil_radiologi')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_periksa', $row['tgl_periksa'])
        ->where('jam', $row['jam'])
        ->toArray();
      $row['gambar_radiologi'] = $this->db('gambar_radiologi')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_periksa', $row['tgl_periksa'])
        // ->where('jam', $row['jam'])
        ->toArray();

      $ref_id = 'radiologi_' . str_replace('/', '', $_POST['no_rawat']) . '_' . $row['tgl_periksa'] . '_' . str_replace(':', '', $row['jam']);
      $row['ref_id'] = $ref_id;
      try {
          $row['signature'] = $this->db('mlite_esignatures')
            ->where('ref_type', 'radiologi_hasil')
            ->where('ref_id', $ref_id)
            ->oneArray();
      } catch (\Throwable $e) {
          $row['signature'] = null;
      }

      $periksa_radiologi[] = $row;
    }

    $mini_pacs = [];
    try {
      $mini_pacs = $this->db('mlite_mini_pacs_study')->where('no_rawat', $no_rawat)->toArray();
      foreach ($mini_pacs as &$mp) {
        $series = $this->db('mlite_mini_pacs_series')->where('study_id', $mp['id'])->toArray();
        foreach ($series as &$s) {
          $s['instances'] = $this->db('mlite_mini_pacs_instance')->where('series_id', $s['id'])->toArray();
        }
        $mp['series'] = $series;
      }
      unset($mp);
    } catch (\Throwable $e) {
      $mini_pacs = [];
    }

    $ref_id_all = 'radiologi_' . str_replace('/', '', $no_rawat);
    $signature_all = null;
    try {
      $signature_all = $this->db('mlite_esignatures')
        ->where('ref_type', 'radiologi_hasil')
        ->like('ref_id', $ref_id_all . '%')
        ->desc('id')
        ->oneArray();
      if (is_array($signature_all) && !empty($signature_all['signature_hash'])) {
        $instansiRadAll = (string)($this->settings->get('settings.nama_instansi') ?: 'RSGM Gusti Hasan Aman');
        $signature_all['qr_payload'] = \Systems\Lib\TteQrHelper::buildMetadataPayload($signature_all, $instansiRadAll);
      }
    } catch (\Throwable $e) {
      $signature_all = null;
    }

    $current_username = (string) $this->core->getUserInfo('username', null, true);

    echo $this->draw('rincian.html', [
      'periksa_radiologi' => htmlspecialchars_array($periksa_radiologi), 
      'jumlah_total_radiologi' => $jumlah_total_radiologi, 
      'no_rawat' => htmlspecialchars($_POST['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
      'radiologi' => htmlspecialchars_array($radiologi),
      'mini_pacs' => htmlspecialchars_array($mini_pacs),
      'current_user' => $current_username,
      'current_user_name' => $this->core->getUserInfo('fullname'),
      'pj_radiologi' => $this->settings->get('settings.pj_radiologi'),
      'can_input_hasil' => $this->canInputHasilForUsername($current_username),
      'ref_id_all' => $ref_id_all,
      'signature_all' => htmlspecialchars_array($signature_all ?: [])
    ]);
    exit();
  }

  public function postValidasiPermintaanRadiologi()
  {
    $permintaan_radiologi = $this->db('permintaan_radiologi')->where('no_rawat', $_POST['no_rawat'])->where('noorder', $_POST['noorder'])->oneArray();
    $validasi_permintaan = $this->db('permintaan_radiologi')->where('no_rawat', $_POST['no_rawat'])->where('noorder', $_POST['noorder'])->save(['tgl_sampel' => date('Y-m-d'), 'jam_sampel' => date('H:i:s')]);
    $permintaan_pemeriksaan_radiologi = $this->db('permintaan_pemeriksaan_radiologi')->where('noorder', $_POST['noorder'])->toArray();
    foreach ($permintaan_pemeriksaan_radiologi as $row) {
      $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
      $periksa_radiologi = $this->db('periksa_radiologi')
        ->save([
          'no_rawat' => $_POST['no_rawat'],
          'nip' => $this->core->getUserInfo('username', null, true),
          'kd_jenis_prw' => $row['kd_jenis_prw'],
          'tgl_periksa' => $_POST['tgl_permintaan'],
          'jam' => $_POST['jam_permintaan'],
          'dokter_perujuk' => $permintaan_radiologi['dokter_perujuk'],
          'bagian_rs' => $jns_perawatan['bagian_rs'],
          'bhp' => $jns_perawatan['bhp'],
          'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
          'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
          'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
          'kso' => $jns_perawatan['kso'],
          'menejemen' => $jns_perawatan['menejemen'],
          'biaya' => $jns_perawatan['total_byr'],
          'kd_dokter' => $this->settings->get('settings.pj_radiologi'),
          'status' => $_POST['status'],
          'proyeksi' => '',
          'kV' => '',
          'mAS' => '',
          'FFD' => '',
          'BSF' => '',
          'inak' => '',
          'jml_penyinaran' => '',
          'dosis' => ''
        ]);
    }
    exit();
  }

  public function postValidasiHasilRadiologi()
  {
    $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
    $noorder = trim((string) ($_POST['noorder'] ?? ''));
    if ($no_rawat === '') {
      exit();
    }

    if (strpos($noorder, 'AUTO-') === 0) {
      $periksa_rows = $this->db('periksa_radiologi')->where('no_rawat', $no_rawat)->toArray();
      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
      if (!empty($periksa_rows)) {
        $first = $periksa_rows[0];
        $prefix_rad = 'PR' . date('Ymd');
        $urut = $this->db('permintaan_radiologi')
          ->like('noorder', $prefix_rad . '%')
          ->nextRightNumber('noorder', 4);
        $new_noorder = $prefix_rad . sprintf('%04d', $urut);
        $dok_perujuk = !empty($first['dokter_perujuk']) ? $first['dokter_perujuk'] : ($reg_periksa['kd_dokter'] ?? $this->settings->get('settings.pj_radiologi'));
        $stts_bayar = (($reg_periksa['status_bayar'] ?? '') === 'Sudah Bayar') ? 'Sudah' : 'Belum';

        $this->db('permintaan_radiologi')->save([
          'noorder' => $new_noorder,
          'no_rawat' => $no_rawat,
          'tgl_permintaan' => $first['tgl_periksa'] ?? date('Y-m-d'),
          'jam_permintaan' => $first['jam'] ?? date('H:i:s'),
          'tgl_sampel' => $first['tgl_periksa'] ?? date('Y-m-d'),
          'jam_sampel' => $first['jam'] ?? date('H:i:s'),
          'tgl_hasil' => date('Y-m-d'),
          'jam_hasil' => date('H:i:s'),
          'dokter_perujuk' => $dok_perujuk,
          'status' => strtolower($first['status'] ?? 'ralan'),
          'informasi_tambahan' => '',
          'diagnosa_klinis' => ''
        ]);

        $seen = [];
        foreach ($periksa_rows as $pr) {
          $kd = $pr['kd_jenis_prw'] ?? '';
          if ($kd !== '' && !isset($seen[$kd])) {
            $seen[$kd] = true;
            $this->db('permintaan_pemeriksaan_radiologi')->save([
              'noorder' => $new_noorder,
              'kd_jenis_prw' => $kd,
              'stts_bayar' => $stts_bayar
            ]);
          }
        }
      }
      exit();
    }

    $this->db('permintaan_radiologi')->where('no_rawat', $no_rawat)->where('noorder', $noorder)->save(['tgl_hasil' => date('Y-m-d'), 'jam_hasil' => date('H:i:s')]);
    exit();
  }


  public function anyLayananRadiologi()
  {
    $layanan = $this->db('jns_perawatan_radiologi')
      ->where('status', '1')
      ->like('nm_perawatan', '%' . htmlspecialchars($_POST['layanan'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '%')
      ->limit(10)
      ->toArray();
    echo $this->draw('layanan.html', ['layanan' => htmlspecialchars_array($layanan)]);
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

  public function postMaxid()
  {
    $urut = $this->db('reg_periksa')
      ->where('kd_poli', $this->settings->get('settings.radiologi'))
      ->where('tgl_registrasi', date('Y-m-d'))
      ->nextRightNumber('no_rawat', 6);

    $next_no_rawat = date('Y/m/d') . '/' . $urut;
    echo $next_no_rawat;
    exit();
  }

  public function postMaxAntrian()
  {
    $urut = $this->db('reg_periksa')
      ->where('kd_poli', $this->settings->get('settings.radiologi'))
      ->where('tgl_registrasi', date('Y-m-d'))
      ->nextRightNumber('no_reg', 3);

    echo sprintf('%03d', $urut);
    exit();
  }

  private function canInputHasilForUsername(string $username): bool
  {
    $username = trim($username);
    if ($username === '') {
      return false;
    }
    $pj_radiologi = trim((string) $this->settings->get('settings.pj_radiologi'));
    $allowed_username = $pj_radiologi !== '' ? $pj_radiologi : '198201192020122001';
    return ($username === $allowed_username);
  }

  public function postSaveHasil()
  {
    $current_username = (string) $this->core->getUserInfo('username', null, true);
    if (!$this->canInputHasilForUsername($current_username)) {
      header('Content-type: application/json');
      http_response_code(403);
      echo json_encode(['status' => 'error', 'message' => 'Hanya dr. JANE, Sp.Rad yang diperbolehkan menginput atau mengubah hasil expertise radiologi.']);
      exit();
    }

    $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
    $tgl_periksa = trim((string) ($_POST['tgl_periksa'] ?? ''));
    $jam_periksa = trim((string) ($_POST['jam_periksa'] ?? ''));
    $hasil = (string) ($_POST['hasil'] ?? '');

    if ($no_rawat === '' || $tgl_periksa === '' || $jam_periksa === '') {
      http_response_code(400);
      echo json_encode(['status' => 'error', 'message' => 'Parameter pemeriksaan tidak lengkap.']);
      exit();
    }

    $existing = $this->db('hasil_radiologi')
      ->where('no_rawat', $no_rawat)
      ->where('tgl_periksa', $tgl_periksa)
      ->where('jam', $jam_periksa)
      ->oneArray();

    if ($existing) {
      $result = $this->db('hasil_radiologi')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_periksa', $tgl_periksa)
        ->where('jam', $jam_periksa)
        ->save([
          'hasil' => $hasil
        ]);
    } else {
      $result = $this->db('hasil_radiologi')
        ->save([
          'no_rawat' => $no_rawat,
          'tgl_periksa' => $tgl_periksa,
          'jam' => $jam_periksa,
          'hasil' => $hasil
        ]);
    }

    if ($result !== false && !empty($_POST['noorder'])) {
      $this->db('permintaan_radiologi')->where('no_rawat', $no_rawat)->where('noorder', $_POST['noorder'])->save(['tgl_hasil' => date('Y-m-d'), 'jam_hasil' => date('H:i:s')]);
    }
    exit();
  }
  public function postUploadHasil()
  {
    header('Content-type: application/json');
    $dir = WEBAPPS_PATH . '/radiologi/pages/upload';
    $error = null;

    if (!file_exists($dir)) {
      mkdir(WEBAPPS_PATH . "/radiologi", 0777);
      mkdir(WEBAPPS_PATH . "/radiologi/pages", 0777);
      mkdir(WEBAPPS_PATH . "/radiologi/pages/upload", 0777);
      mkdir($dir, 0777, true);
    }

    if (isset($_FILES['file']['tmp_name'])) {
      $img = new \Systems\Lib\Image;

      if ($img->load($_FILES['file']['tmp_name'])) {
        $imgPath = $dir . '/' . time() . '.' . $img->getInfos('type');
        $img->save($imgPath);
        $result = $this->db('gambar_radiologi')
          ->save([
            'no_rawat' => $_POST['no_rawat'],
            'tgl_periksa' => $_POST['tgl_periksa'],
            'jam' => $_POST['jam_periksa'],
            'lokasi_gambar' => 'pages/upload/' . time() . '.' . $img->getInfos('type')
          ]);
        echo json_encode(['status' => 'success', 'result' => url($imgPath)]);
      } else {
        $error = "Upload gagal";
      }

      if ($error) {
        echo json_encode(['status' => 'failure', 'result' => $error]);
      }
    }
    exit();
  }

  public function postKirimEmail()
  {
    $email = $_POST['email'];
    $nama_lengkap = $_POST['receiver'];
    $file = $_POST['file'];
    $this->sendEmail($email, $nama_lengkap, $file);
    exit();
  }

  private function sendEmail($email, $receiver, $file)
  {
    $binary_content = file_get_contents($file);

    if ($binary_content === false) {
      throw new \Exception("Could not fetch remote content from: '$file'");
    }

    $mail = new PHPMailer(true);
    $temp = @file_get_contents(MODULES . "/radiologi/email/email.send.html");

    $temp = str_replace("{SITENAME}", $this->core->settings->get('settings.nama_instansi'), $temp);
    $temp = str_replace("{ADDRESS}", $this->core->settings->get('settings.alamat') . " - " . $this->core->settings->get('settings.kota'), $temp);
    $temp = str_replace("{TELP}", $this->core->settings->get('settings.nomor_telepon'), $temp);
    //$temp  = str_replace("{NUMBER}", $number, $temp);

    //$mail->SMTPDebug = SMTP::DEBUG_SERVER; // for detailed debug output
    $mail->isSMTP();
    $mail->Host = $this->settings->get('api.apam_smtp_host');
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $this->settings->get('api.apam_smtp_port');

    $mail->Username = $this->settings->get('api.apam_smtp_username');
    $mail->Password = $this->settings->get('api.apam_smtp_password');

    // Sender and recipient settings
    $mail->setFrom($this->core->settings->get('settings.email'), $this->core->settings->get('settings.nama_instansi'));
    $mail->addAddress($email, $receiver);
    $mail->AddStringAttachment($binary_content, "hasil_radiologi.pdf", $encoding = 'base64', $type = 'application/pdf');

    // Setting the email content
    $mail->IsHTML(true);
    $mail->Subject = "Hasil pemeriksaan radiologi anda di " . $this->core->settings->get('settings.nama_instansi');
    $mail->Body = $temp;

    $mail->send();

    if (!$mail->send()) {
      echo 'Error: ' . $mail->ErrorInfo;
    } else {
      echo 'Pesan email telah dikirim.';
    }

  }

  public function postCekWaktu()
  {
    echo date('H:i:s');
    exit();
  }

  public function getJavascript()
  {
    header('Content-type: text/javascript');
    $this->assign['websocket'] = $this->settings->get('settings.websocket');
    $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
    echo $this->draw(MODULES . '/radiologi/js/admin/radiologi.js', ['mlite' => htmlspecialchars_array($this->assign)]);
    exit();
  }

  private function _addHeaderFiles()
  {
    $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
    $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
    $this->core->addJS(url([ADMIN, 'radiologi', 'javascript']), 'footer');
  }

}
