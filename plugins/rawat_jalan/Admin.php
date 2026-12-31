<?php
namespace Plugins\Rawat_Jalan;

use Systems\AdminModule;
use Systems\Lib\ApsService;
use Systems\Lib\BpjsService;
use Systems\Lib\KuotaDokterService;
use LZCompressor\LZString;

class Admin extends AdminModule
{

    protected $consid;
    protected $secretkey;
    protected $user_key;
    protected $api_url;
    protected array $assign = [];
    
    public function init()
    {
      $this->consid = $this->settings->get('settings.BpjsConsID');
      $this->secretkey = $this->settings->get('settings.BpjsSecretKey');
      $this->user_key = $this->settings->get('settings.BpjsUserKey');
      $this->api_url = $this->settings->get('settings.BpjsApiUrl');
    }
    private $_uploads = WEBAPPS_PATH.'/berkasrawat/pages/upload';
    public function navigation()
    {
        return [
            'Kelola'              => 'index',
            'Rawat Jalan'         => 'manage',
            'Booking Registrasi'  => 'booking',
            'Booking Periksa'     => 'bookingperiksa',
            'Jadwal Dokter'       => 'jadwal',
            'Monitor Kuota'       => 'monitorkuota'
        ];
    }

    public function apiList()
    {

        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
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

        $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
        $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');
        $status_periksa = $_GET['status_periksa'] ?? '';
        $status_bayar = $_GET['status_bayar'] ?? '';
        $rujukan_internal = $_GET['rujukan_internal'] ?? false;
        $semua_poli = $_GET['semua_poli'] ?? false;

        $user_id = $this->db('mlite_users')->where('username', $username)->oneArray()['id'];
        $poliklinik = str_replace(",","','", (string)$this->core->getUserInfo('cap', $user_id, true));
        $igd = $this->settings('settings', 'igd');

        // Base Query
        $params = [];
        if ($tgl_awal > date('Y-m-d')) {
            $sql = "SELECT booking_registrasi.no_reg, booking_registrasi.jam_booking as jam_reg, 
                booking_registrasi.no_rkm_medis, booking_registrasi.kd_poli, booking_registrasi.kd_dokter,
                booking_registrasi.status as stts, 'Belum Bayar' as status_bayar, booking_registrasi.kd_pj,
                pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab,
                concat(date_format(booking_registrasi.tanggal_periksa, '%Y/%m/%d'), '/', lpad(booking_registrasi.no_reg, 6, '0')) as no_rawat 
                FROM booking_registrasi 
                JOIN pasien ON booking_registrasi.no_rkm_medis = pasien.no_rkm_medis 
                JOIN dokter ON booking_registrasi.kd_dokter = dokter.kd_dokter 
                JOIN poliklinik ON booking_registrasi.kd_poli = poliklinik.kd_poli 
                JOIN penjab ON booking_registrasi.kd_pj = penjab.kd_pj 
                WHERE booking_registrasi.kd_poli != ? 
                AND booking_registrasi.tanggal_periksa BETWEEN ? AND ?";
            $params[] = $igd;
            $params[] = $tgl_awal;
            $params[] = $tgl_akhir;

            if ($this->core->getUserInfo('role', $user_id, true) != 'admin' && !$semua_poli) {
                $sql .= " AND booking_registrasi.kd_poli IN ('$poliklinik')";
            }
            if($status_periksa == 'belum') {
                $sql .= " AND booking_registrasi.status = 'Belum'";
            }
            if($status_periksa == 'selesai') {
                $sql .= " AND booking_registrasi.status = 'Sudah'";
            }

            // Search
            if (!empty($searchValue)) {
                $sql .= " AND (booking_registrasi.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
            }
        } else {
            $sql = "SELECT reg_periksa.*, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM reg_periksa 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj ";

            if($rujukan_internal) {
                $sql .= " JOIN mlite_rujukan_internal_poli ON reg_periksa.no_rawat = mlite_rujukan_internal_poli.no_rawat ";
            }
            
            $sql .= " WHERE reg_periksa.kd_poli != ? 
                    AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";
            $params[] = $igd;
            $params[] = $tgl_awal;
            $params[] = $tgl_akhir;

            if ($this->core->getUserInfo('role', $user_id, true) != 'admin' && !$semua_poli) {
                $sql .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
            }
            if($status_periksa == 'belum') {
                $sql .= " AND reg_periksa.stts = 'Belum'";
            }
            if($status_periksa == 'selesai') {
                $sql .= " AND reg_periksa.stts = 'Sudah'";
            }
            if($status_periksa == 'lunas') {
                $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
            }

            // Search
            if (!empty($searchValue)) {
                $sql .= " AND (reg_periksa.no_rawat LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
            }
        }

        // Count Total (filtered)
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $totalRecords = $stmt->rowCount();

        // Order and Limit
        $sql .= " ORDER BY $columnName $columnSortOrder LIMIT $start, $length";

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // XSS Prevention: Sanitize output
        foreach ($rows as &$row) {
            foreach ($row as $key => $value) {
                if (is_string($value)) {
                    $row[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                }
            }
        }
        unset($row);

        $data = [];
        foreach ($rows as $row) {
            $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $row['no_rawat'])->oneArray();
            $row['no_sep'] = isset_or($bridging_sep['no_sep']);
            $data[] = $row;
        }

        return [
            "status" => "success",
            "data" => $data,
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
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        if(!$no_rawat) {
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
            
        if($row) {
            return ['status' => 'success', 'data' => $row];
        } else {
            return ['status' => 'error', 'message' => 'Not found'];
        }
    }

    public function apiCreate()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        if (empty($input['no_rkm_medis']) || empty($input['kd_poli']) || empty($input['kd_dokter'])) {
            return ['status' => 'error', 'message' => 'Data incomplete'];
        }

        $input['tgl_registrasi'] = $input['tgl_registrasi'] ?? date('Y-m-d');
        $input['jam_reg'] = $input['jam_reg'] ?? date('H:i:s');

        $maxRetries = 5;
        $retryCount = 0;
        $success = false;
        $lastError = '';
        $pdoApi = $this->db()->pdo();
        $perDokterApi = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');
        $lockKeyApi = KuotaDokterService::acquireLock(
            $pdoApi,
            KuotaDokterService::buildLockKey($pdoApi, [
                'kd_dokter'  => $input['kd_dokter'],
                'kd_poli'    => $input['kd_poli'],
                'tanggal'    => $input['tgl_registrasi'],
                'per_dokter' => true,
            ])
        );

        try {
        while ($retryCount < $maxRetries && !$success) {
            $pdoApi->beginTransaction();
            try {
                $cekKuotaApi = KuotaDokterService::cek($pdoApi, [
                    'kd_dokter'    => $input['kd_dokter'],
                    'kd_poli'      => $input['kd_poli'],
                    'tanggal'      => $input['tgl_registrasi'],
                    'no_rkm_medis' => $input['no_rkm_medis'],
                    'kd_pj'        => (string)($input['kd_pj'] ?? ''),
                    'per_dokter'   => true,
                ]);
                if (!empty($cekKuotaApi['dibatasi']) && empty($cekKuotaApi['boleh'])) {
                    $pdoApi->rollBack();
                    return ['status' => 'error', 'code' => 'QUOTA_FULL', 'message' => $cekKuotaApi['pesan']];
                }

                if ($input['tgl_registrasi'] > date('Y-m-d')) {
                    $input['no_reg'] = KuotaDokterService::nextNoRegTerpadu($pdoApi, $input['kd_dokter'], $input['kd_poli'], $input['tgl_registrasi'], $perDokterApi);
                    $booking = [
                        'tanggal_booking' => date('Y-m-d'),
                        'jam_booking' => date('H:i:s'),
                        'no_rkm_medis' => $input['no_rkm_medis'],
                        'tanggal_periksa' => $input['tgl_registrasi'],
                        'kd_dokter' => $input['kd_dokter'],
                        'kd_poli' => $input['kd_poli'],
                        'no_reg' => $input['no_reg'],
                        'kd_pj' => $input['kd_pj'] ?? '-',
                        'limit_reg' => '0',
                        'waktu_kunjungan' => $input['tgl_registrasi'] . ' ' . $input['jam_reg'],
                        'status' => 'Belum'
                    ];
                    $this->db('booking_registrasi')->save($booking);
                    $pdoApi->commit();
                    KuotaDokterService::logPendaftaran($pdoApi, [
                        'tanggal_periksa' => $input['tgl_registrasi'],
                        'no_rkm_medis'    => $input['no_rkm_medis'],
                        'kd_poli'         => $input['kd_poli'],
                        'kd_dokter'       => $input['kd_dokter'],
                        'sumber'          => 'Booking Rawat Jalan (API)',
                        'username'        => (string)$username,
                    ]);
                    return ['status' => 'created', 'data' => $booking];
                }

                $dupRegApi = $this->db('reg_periksa')
                    ->where('no_rkm_medis', $input['no_rkm_medis'])
                    ->where('tgl_registrasi', $input['tgl_registrasi'])
                    ->where('kd_poli', $input['kd_poli'])
                    ->where('stts', '!=', 'Batal')
                    ->oneArray();
                if ($dupRegApi) {
                    $pdoApi->rollBack();
                    return ['status' => 'error', 'message' => 'Pasien sudah terdaftar pada poli & tanggal yang sama.'];
                }

                $input['no_rawat'] = $this->setNoRawat($input['tgl_registrasi']);
                
                // Calculate No Reg (Queue Number) terpadu lintas booking & registrasi
                $tgl_registrasi = $input['tgl_registrasi'];
                $input['no_reg'] = KuotaDokterService::nextNoRegTerpadu($pdoApi, $input['kd_dokter'], $input['kd_poli'], $tgl_registrasi, $perDokterApi);

                $input['status_lanjut'] = 'Ralan';
                $input['stts'] = 'Belum';
                $input['status_bayar'] = 'Belum Bayar';
                $input['p_jawab'] = $input['p_jawab'] ?? '-';
                $input['almt_pj'] = $input['almt_pj'] ?? '-';
                $input['hubunganpj'] = $input['hubunganpj'] ?? '-';

                $poliklinik = $this->db('poliklinik')->where('kd_poli', $input['kd_poli'])->oneArray();
                $input['biaya_reg'] = $poliklinik['registrasi'];

                $pasien = $this->db('pasien')->where('no_rkm_medis', $input['no_rkm_medis'])->oneArray();
                
                // Calculate Age
                $birthDate = new \DateTime($pasien['tgl_lahir']);
                $today = new \DateTime("today");
                $y = $today->diff($birthDate)->y;
                $m = $today->diff($birthDate)->m;
                $d = $today->diff($birthDate)->d;
                $input['umurdaftar'] = $d;
                $input['sttsumur'] = "Hr";
                if($y !='0'){
                    $input['umurdaftar'] = $y;
                    $sttsUmur = "Th";
                    $input['sttsumur'] = $sttsUmur;
                }
                if($y =='0' && $m !='0'){
                    $input['umurdaftar'] = $m;
                    $input['sttsumur'] = "Bl";
                }
                $input['status_poli'] = 'Lama';

                $this->db('reg_periksa')->save($input);
                $this->db('booking_registrasi')
                    ->where('no_rkm_medis', $input['no_rkm_medis'])
                    ->where('tanggal_periksa', $tgl_registrasi)
                    ->where('status', 'Belum')
                    ->update(['status' => 'Terdaftar']);
                $pdoApi->commit();
                KuotaDokterService::logPendaftaran($pdoApi, [
                    'tanggal_periksa' => $tgl_registrasi,
                    'no_rawat'        => $input['no_rawat'],
                    'no_rkm_medis'    => $input['no_rkm_medis'],
                    'kd_poli'         => $input['kd_poli'],
                    'kd_dokter'       => $input['kd_dokter'],
                    'sumber'          => 'Loket Rawat Jalan (API)',
                    'username'        => (string)$username,
                ]);
                $success = true;
                return ['status' => 'created', 'data' => $input];

            } catch (\Exception $e) {
                if ($pdoApi->inTransaction()) {
                    $pdoApi->rollBack();
                }
                if ($e->getCode() == '23000') {
                    $retryCount++;
                    usleep(100000);
                    continue;
                }
                $lastError = $e->getMessage();
                break;
            }
        }
        } finally {
            KuotaDokterService::releaseLock($pdoApi, $lockKeyApi);
        }

        return ['status' => 'error', 'message' => htmlspecialchars($lastError ?: 'Terjadi kesalahan sistem.', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')];
    }

    public function apiUpdate($no_rawat = null)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_update', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        if(!$no_rawat) {
             return ['status' => 'error', 'message' => 'No rawat missing'];
        }
        
        $no_rawat = revertNoRawat($no_rawat);
        
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $parts = explode('/', $no_rawat);
        if (count($parts) == 4) {
            $date = $parts[0] . '-' . $parts[1] . '-' . $parts[2];
            if ($date > date('Y-m-d')) {
                 $no_reg = substr($parts[3], -3);
                 $booking = $this->db('booking_registrasi')
                    ->where('tanggal_periksa', $date)
                    ->where('no_reg', $no_reg)
                    ->oneArray();
                 
                 if ($booking) {
                     if(isset($input['stts'])) {
                        $input['status'] = $input['stts'];
                        unset($input['stts']);
                     }

                     if ($input['status'] == 'Terdaftar') {
                        $pasien = $this->db('pasien')->where('no_rkm_medis', $booking['no_rkm_medis'])->oneArray();
                        $poliklinik = $this->db('poliklinik')->where('kd_poli', $booking['kd_poli'])->oneArray();
                        
                        $birthDate = new \DateTime($pasien['tgl_lahir']);
                        $today = new \DateTime($booking['tanggal_periksa']);
                        $y = $today->diff($birthDate)->y;
                        $m = $today->diff($birthDate)->m;
                        $d = $today->diff($birthDate)->d;
                        $umurdaftar = $d;
                        $sttsumur = "Hr";
                        if($y !='0'){
                            $umurdaftar = $y;
                            $sttsumur = "Th";
                        }
                        if($y =='0' && $m !='0'){
                            $umurdaftar = $m;
                            $sttsumur = "Bl";
                        }

                        $reg_data = [
                            'no_reg' => $booking['no_reg'],
                            'no_rawat' => $this->setNoRawat($booking['tanggal_periksa']),
                            'tgl_registrasi' => $booking['tanggal_periksa'],
                            'jam_reg' => date('H:i:s'),
                            'kd_dokter' => $booking['kd_dokter'],
                            'no_rkm_medis' => $booking['no_rkm_medis'],
                            'kd_poli' => $booking['kd_poli'],
                            'p_jawab' => $pasien['namakeluarga'] ?? '-',
                            'almt_pj' => $pasien['alamatpj'] ?? '-',
                            'hubunganpj' => $pasien['keluarga'] ?? '-',
                            'biaya_reg' => $poliklinik['registrasi'],
                            'stts' => 'Belum',
                            'status_lanjut' => 'Ralan',
                            'kd_pj' => $booking['kd_pj'],
                            'umurdaftar' => $umurdaftar,
                            'sttsumur' => $sttsumur,
                            'status_bayar' => 'Belum Bayar',
                            'status_poli' => 'Lama'
                        ];
                        
                        if(!$this->db('reg_periksa')->where('no_rkm_medis', $booking['no_rkm_medis'])->where('tgl_registrasi', $booking['tanggal_periksa'])->oneArray()) {
                            $this->db('reg_periksa')->save($reg_data);
                        }
                     }

                     try {
                        $this->db('booking_registrasi')
                            ->where('tanggal_periksa', $date)
                            ->where('no_reg', $no_reg)
                            ->save($input);
                        return ['status' => 'updated', 'data' => $input];
                     } catch (\PDOException $e) {
                        $message = $e->getMessage();
                        $message = preg_replace('/`[^`]+`\./', '', $message);
                        return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
                     }
                 }
            }
        }

        try {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save($input);
            return ['status' => 'updated', 'data' => $input];
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiDelete($no_rawat = null)
    {
        $username = $this->core->checkAuth('DELETE');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        if(!$no_rawat) {
             return ['status' => 'error', 'message' => 'No rawat missing'];
        }
        $no_rawat = revertNoRawat($no_rawat);

        $parts = explode('/', $no_rawat);
        if (count($parts) == 4) {
            $date = $parts[0] . '-' . $parts[1] . '-' . $parts[2];
            if ($date > date('Y-m-d')) {
                 $no_reg = substr($parts[3], -3);
                 $booking = $this->db('booking_registrasi')
                    ->where('tanggal_periksa', $date)
                    ->where('no_reg', $no_reg)
                    ->oneArray();
                 
                 if ($booking) {
                     $this->db('booking_registrasi')
                        ->where('tanggal_periksa', $date)
                        ->where('no_reg', $no_reg)
                        ->delete();
                     return ['status' => 'deleted', 'no_rawat' => $no_rawat];
                 }
            }
        }

        if(!$this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray()) {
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
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        
        file_put_contents(BASE_DIR . '/uploads/input_biaya_log.txt', print_r($input, true));
        file_put_contents(BASE_DIR . '/uploads/debug_biaya.txt', date('Y-m-d H:i:s') . " - Received biaya: " . (isset($input['biaya']) ? $input['biaya'] : 'NOT SET') . " | kat: " . $input['kat'] . "\n", FILE_APPEND);

        $kategori = trim($input['kat']);

        if (empty($kategori) || empty($input['no_rawat']) || empty($input['kd_jenis_prw'])) {
            return ['status' => 'error', 'message' => 'Data incomplete'];
        }

        try {
            if($kategori == 'tindakan') {
                if (empty($input['provider'])) {
                    return ['status' => 'error', 'message' => 'Provider missing for tindakan'];
                }
                $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $input['kd_jenis_prw'])->oneArray();
                if(!$jns_perawatan) {
                    return ['status' => 'error', 'message' => 'Jenis perawatan not found'];
                }

                if($input['provider'] == 'rawat_jl_dr') {
                    for ($i = 0; $i < $input['jml_tindakan']; $i++) {          
                        $biaya_input = isset($input['biaya']) ? ($input['biaya'] === '' ? 0 : $input['biaya']) : false;
                        $is_override = ($biaya_input !== false && $biaya_input != $jns_perawatan['total_byrdr']);
                        $this->db('rawat_jl_dr')->save([
                            'no_rawat' => $input['no_rawat'],
                            'kd_jenis_prw' => $input['kd_jenis_prw'],
                            'kd_dokter' => $input['kode_provider'],
                            'tgl_perawatan' => $input['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($input['jam_rawat']. ' +'.$i.'0 seconds')),
                            'material' => $is_override ? 0 : $jns_perawatan['material'],
                            'bhp' => $is_override ? 0 : $jns_perawatan['bhp'],
                            'tarif_tindakandr' => $is_override ? $biaya_input : $jns_perawatan['tarif_tindakandr'],
                            'kso' => $is_override ? 0 : $jns_perawatan['kso'],
                            'menejemen' => $is_override ? 0 : $jns_perawatan['menejemen'],
                            'biaya_rawat' => $is_override ? $biaya_input : $jns_perawatan['total_byrdr'],
                            'stts_bayar' => 'Belum'
                        ]);
                    }
                }
                if($input['provider'] == 'rawat_jl_pr') {
                    for ($i = 0; $i < $input['jml_tindakan']; $i++) {          
                        $biaya_input = isset($input['biaya']) ? ($input['biaya'] === '' ? 0 : $input['biaya']) : false;
                        $is_override = ($biaya_input !== false && $biaya_input != $jns_perawatan['total_byrpr']);
                        $this->db('rawat_jl_pr')->save([
                            'no_rawat' => $input['no_rawat'],
                            'kd_jenis_prw' => $input['kd_jenis_prw'],
                            'nip' => $input['kode_provider2'],
                            'tgl_perawatan' => $input['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($input['jam_rawat']. ' +'.$i.'0 seconds')),
                            'material' => $is_override ? 0 : $jns_perawatan['material'],
                            'bhp' => $is_override ? 0 : $jns_perawatan['bhp'],
                            'tarif_tindakanpr' => $is_override ? $biaya_input : $jns_perawatan['tarif_tindakanpr'],
                            'kso' => $is_override ? 0 : $jns_perawatan['kso'],
                            'menejemen' => $is_override ? 0 : $jns_perawatan['menejemen'],
                            'biaya_rawat' => $is_override ? $biaya_input : $jns_perawatan['total_byrpr'],
                            'stts_bayar' => 'Belum'
                        ]);
                    }
                }
                if($input['provider'] == 'rawat_jl_drpr') {
                    for ($i = 0; $i < $input['jml_tindakan']; $i++) {          
                        $biaya_input = isset($input['biaya']) ? ($input['biaya'] === '' ? 0 : $input['biaya']) : false;
                        $is_override = ($biaya_input !== false && $biaya_input != $jns_perawatan['total_byrdrpr']);
                        $this->db('rawat_jl_drpr')->save([
                            'no_rawat' => $input['no_rawat'],
                            'kd_jenis_prw' => $input['kd_jenis_prw'],
                            'kd_dokter' => $input['kode_provider'],
                            'nip' => $input['kode_provider2'],
                            'tgl_perawatan' => $input['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($input['jam_rawat']. ' +'.$i.'0 seconds')),
                            'material' => $is_override ? 0 : $jns_perawatan['material'],
                            'bhp' => $is_override ? 0 : $jns_perawatan['bhp'],
                            'tarif_tindakandr' => $is_override ? 0 : $jns_perawatan['tarif_tindakandr'],
                            'tarif_tindakanpr' => $is_override ? $biaya_input : $jns_perawatan['tarif_tindakanpr'],
                            'kso' => $is_override ? 0 : $jns_perawatan['kso'],
                            'menejemen' => $is_override ? 0 : $jns_perawatan['menejemen'],
                            'biaya_rawat' => $is_override ? $biaya_input : $jns_perawatan['total_byrdrpr'],
                            'stts_bayar' => 'Belum'
                        ]);
                    }
                }
                
                return ['status' => 'success', 'message' => 'Detail saved'];
            } elseif ($kategori == 'obat') {
                $no_resep = $this->core->setNoResep($input['tgl_perawatan']);
                $cek_resep = $this->db('resep_obat')->where('no_rawat', $input['no_rawat'])->where('tgl_peresepan', $input['tgl_perawatan'])->where('tgl_perawatan', '0000-00-00')->where('status', 'ralan')->oneArray();

                if (empty($cek_resep)) {
                    $this->db('resep_obat')
                        ->save([
                            'no_resep' => $no_resep,
                            'tgl_perawatan' => '0000-00-00',
                            'jam' => '00:00:00',
                            'no_rawat' => $input['no_rawat'],
                            'kd_dokter' => $input['kode_provider'] ?? $username,
                            'tgl_peresepan' => $input['tgl_perawatan'],
                            'jam_peresepan' => $input['jam_rawat'],
                            'status' => 'ralan',
                            'tgl_penyerahan' => '0000-00-00',
                            'jam_penyerahan' => '00:00:00'
                        ]);

                    if ($this->db('resep_obat')->where('no_resep', $no_resep)->oneArray()) {
                        $this->db('resep_dokter')
                            ->save([
                                'no_resep' => $no_resep,
                                'kode_brng' => $input['kd_jenis_prw'],
                                'jml' => $input['jml'],
                                'aturan_pakai' => $input['aturan_pakai']
                            ]);
                    }
                } else {
                    $no_resep = $cek_resep['no_resep'];
                    $this->db('resep_dokter')
                        ->save([
                            'no_resep' => $no_resep,
                            'kode_brng' => $input['kd_jenis_prw'],
                            'jml' => $input['jml'],
                            'aturan_pakai' => $input['aturan_pakai']
                        ]);
                }
                return ['status' => 'success', 'message' => 'Obat saved'];
            } elseif ($kategori == 'racikan') {
                $no_resep = $this->core->setNoResep($input['tgl_perawatan']);
                $cek_resep = $this->db('resep_obat')->where('no_rawat', $input['no_rawat'])->where('tgl_peresepan', $input['tgl_perawatan'])->where('tgl_perawatan', '0000-00-00')->where('status', 'ralan')->oneArray();
                
                $jam_rawat = $input['jam_rawat'] ?? date('H:i:s');

                if (empty($cek_resep)) {
                    $this->db('resep_obat')
                        ->save([
                            'no_resep' => $no_resep,
                            'tgl_perawatan' => '0000-00-00',
                            'jam' => '00:00:00',
                            'no_rawat' => $input['no_rawat'],
                            'kd_dokter' => $input['kode_provider'] ?? $username,
                            'tgl_peresepan' => $input['tgl_perawatan'],
                            'jam_peresepan' => $jam_rawat,
                            'status' => 'ralan',
                            'tgl_penyerahan' => '0000-00-00',
                            'jam_penyerahan' => '00:00:00'
                        ]);

                    if ($this->db('resep_obat')->where('no_resep', $no_resep)->oneArray()) {
                        $no_racik = $this->db('resep_dokter_racikan')->where('no_resep', $no_resep)->count();
                        $no_racik = $no_racik + 1;
                        $this->db('resep_dokter_racikan')
                            ->save([
                                'no_resep' => $no_resep,
                                'no_racik' => $no_racik,
                                'nama_racik' => $input['nama_racik'],
                                'kd_racik' => $input['kd_jenis_prw'],
                                'jml_dr' => $input['jml'],
                                'aturan_pakai' => $input['aturan_pakai'],
                                'keterangan' => $input['keterangan']
                            ]);
                        
                        $kode_brng_list = is_string($input['kode_brng']) ? json_decode($input['kode_brng'], true) : $input['kode_brng'];
                        $kandungan_list = is_string($input['kandungan']) ? json_decode($input['kandungan'], true) : $input['kandungan'];
                        
                        $kode_brng_count = count($kode_brng_list);
                        for ($i = 0; $i < $kode_brng_count; $i++) {
                            $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng_list[$i]['value'])->oneArray();
                            $jml = $input['jml'] * $kandungan_list[$i]['value'];
                            if ($kapasitas['kapasitas'] > 0) {
                                $jml = round(($jml / $kapasitas['kapasitas']), 1);
                            }
                            $this->db('resep_dokter_racikan_detail')
                                ->save([
                                    'no_resep' => $no_resep,
                                    'no_racik' => $no_racik,
                                    'kode_brng' => $kode_brng_list[$i]['value'],
                                    'p1' => '1',
                                    'p2' => '1',
                                    'kandungan' => $kandungan_list[$i]['value'],
                                    'jml' => $jml
                                ]);
                        }
                    }
                } else {
                    $no_resep = $cek_resep['no_resep'];
                    $no_racik = $this->db('resep_dokter_racikan')->where('no_resep', $no_resep)->count();
                    $no_racik = $no_racik + 1;
                    $this->db('resep_dokter_racikan')
                        ->save([
                            'no_resep' => $no_resep,
                            'no_racik' => $no_racik,
                            'nama_racik' => $input['nama_racik'],
                            'kd_racik' => $input['kd_jenis_prw'],
                            'jml_dr' => $input['jml'],
                            'aturan_pakai' => $input['aturan_pakai'],
                            'keterangan' => $input['keterangan']
                        ]);

                    $kode_brng_list = is_string($input['kode_brng']) ? json_decode($input['kode_brng'], true) : $input['kode_brng'];
                    $kandungan_list = is_string($input['kandungan']) ? json_decode($input['kandungan'], true) : $input['kandungan'];

                    $kode_brng_count = count($kode_brng_list);
                    for ($i = 0; $i < $kode_brng_count; $i++) {
                        $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng_list[$i]['value'])->oneArray();
                        $jml = $input['jml'] * $kandungan_list[$i]['value'];
                        if ($kapasitas['kapasitas'] > 0) {
                             $jml = round(($jml / $kapasitas['kapasitas']), 1);
                        }
                        $this->db('resep_dokter_racikan_detail')
                            ->save([
                                'no_resep' => $no_resep,
                                'no_racik' => $no_racik,
                                'kode_brng' => $kode_brng_list[$i]['value'],
                                'p1' => '1',
                                'p2' => '1',
                                'kandungan' => $kandungan_list[$i]['value'],
                                'jml' => $jml
                            ]);
                    }
                }
                return ['status' => 'success', 'message' => 'Racikan saved'];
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
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        
        $kategori = trim($input['kat']);

        if (empty($kategori) || empty($input['no_rawat']) || empty($input['kd_jenis_prw']) || empty($input['provider']) || empty($input['tgl_perawatan']) || empty($input['jam_rawat'])) {
            return ['status' => 'error', 'message' => 'Data incomplete'];
        }

        try {
            if($kategori == 'tindakan') {
                if($input['provider'] == 'rawat_jl_dr') {
                    $this->db('rawat_jl_dr')
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
                        ->where('tgl_perawatan', $input['tgl_perawatan'])
                        ->where('jam_rawat', $input['jam_rawat'])
                        ->delete();
                }
                if($input['provider'] == 'rawat_jl_pr') {
                    $this->db('rawat_jl_pr')
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
                        ->where('tgl_perawatan', $input['tgl_perawatan'])
                        ->where('jam_rawat', $input['jam_rawat'])
                        ->delete();
                }
                if($input['provider'] == 'rawat_jl_drpr') {
                    $this->db('rawat_jl_drpr')
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
                        ->where('tgl_perawatan', $input['tgl_perawatan'])
                        ->where('jam_rawat', $input['jam_rawat'])
                        ->delete();
                }
                
                return ['status' => 'success', 'message' => 'Detail deleted'];
            } elseif ($kategori == 'obat') {
                if(isset($input['kd_jenis_prw'])) {
                    $this->db('resep_dokter')
                        ->where('no_resep', $input['no_resep'])
                        ->where('kode_brng', $input['kd_jenis_prw'])
                        ->delete();
                } else {
                    $this->db('resep_obat')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('tgl_peresepan', $input['tgl_peresepan'])
                        ->where('jam_peresepan', $input['jam_peresepan'])
                        ->delete();
                }
                return ['status' => 'success', 'message' => 'Resep deleted'];
            } elseif ($kategori == 'racikan') {
                if(isset($input['kd_jenis_prw']) && isset($input['no_racik'])) {
                    $this->db('resep_dokter_racikan_detail')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_racik', $input['no_racik'])
                        ->where('kode_brng', $input['kd_jenis_prw'])
                        ->delete();
                } elseif (isset($input['no_racik'])) {
                    $this->db('resep_dokter_racikan')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_racik', $input['no_racik'])
                        ->delete();
                    $this->db('resep_dokter_racikan_detail')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_racik', $input['no_racik'])
                        ->delete();
                }
                return ['status' => 'success', 'message' => 'Racikan deleted'];
            } else {
                return ['status' => 'error', 'message' => 'Category not supported'];
            }
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiShowDetail($kategori, $no_rawat)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $no_rawat = revertNorawat($no_rawat);
        $kategori = trim($kategori);
        $no_resep = isset($_GET['no_resep']) ? $_GET['no_resep'] : null;

        $pasien = $this->db('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->where('no_rawat', $no_rawat)
            ->oneArray();

        $patient_info = [
            'nm_pasien' => $pasien['nm_pasien'] ?? '',
            'no_rkm_medis' => $pasien['no_rkm_medis'] ?? ''
        ];

        try {
            if ($kategori == 'tindakan') {
                $rawat_jl_dr = $this->db('rawat_jl_dr')
                    ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_dr.kd_jenis_prw')
                    ->join('dokter', 'dokter.kd_dokter = rawat_jl_dr.kd_dokter')
                    ->where('no_rawat', $no_rawat)
                    ->toArray();

                $rawat_jl_pr = $this->db('rawat_jl_pr')
                    ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_pr.kd_jenis_prw')
                    ->join('petugas', 'petugas.nip = rawat_jl_pr.nip')
                    ->where('no_rawat', $no_rawat)
                    ->toArray();

                $rawat_jl_drpr = $this->db('rawat_jl_drpr')
                    ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_drpr.kd_jenis_prw')
                    ->join('dokter', 'dokter.kd_dokter = rawat_jl_drpr.kd_dokter')
                    ->join('petugas', 'petugas.nip = rawat_jl_drpr.nip')
                    ->where('no_rawat', $no_rawat)
                    ->toArray();

                return [
                    'status' => 'success',
                    'patient' => $patient_info,
                    'data' => [
                        'rawat_jl_dr' => $rawat_jl_dr,
                        'rawat_jl_pr' => htmlspecialchars_array($rawat_jl_pr),
                        'rawat_jl_drpr' => htmlspecialchars_array($rawat_jl_drpr)
                    ]
                ];
            } elseif ($kategori == 'obat') {
                $query = $this->db('resep_dokter')
                    ->join('resep_obat', 'resep_obat.no_resep = resep_dokter.no_resep')
                    ->join('databarang', 'databarang.kode_brng = resep_dokter.kode_brng')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where('resep_obat.status', 'ralan');

                if ($no_resep) {
                    $query->where('resep_obat.no_resep', $no_resep);
                }

                $resep_dokter = $query->toArray();

                return [
                    'status' => 'success',
                    'patient' => $patient_info,
                    'data' => $resep_dokter
                ];
            } elseif ($kategori == 'racikan') {
                $query = $this->db('resep_dokter_racikan')
                    ->join('resep_obat', 'resep_obat.no_resep = resep_dokter_racikan.no_resep')
                    ->join('metode_racik', 'metode_racik.kd_racik = resep_dokter_racikan.kd_racik')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where('resep_obat.status', 'ralan');

                if ($no_resep) {
                    $query->where('resep_obat.no_resep', $no_resep);
                }

                $resep_racikan = $query->toArray();

                foreach ($resep_racikan as &$racikan) {
                    $racikan['detail'] = $this->db('resep_dokter_racikan_detail')
                        ->join('databarang', 'databarang.kode_brng = resep_dokter_racikan_detail.kode_brng')
                        ->where('no_resep', $racikan['no_resep'])
                        ->where('no_racik', $racikan['no_racik'])
                        ->toArray();
                }

                return [
                    'status' => 'success',
                    'patient' => $patient_info,
                    'data' => htmlspecialchars_array($resep_racikan)
                ];
            } else {
                return ['status' => 'error', 'message' => 'Category not supported: ' . $kategori];
            }
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiShowSoap($no_rawat)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $no_rawat = revertNorawat($no_rawat);

        try {
            $pemeriksaan = $this->db('pemeriksaan_ralan')
                ->where('no_rawat', $no_rawat)
                ->toArray();

            return ['status' => 'success', 'data' => $pemeriksaan];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function getIndex()
    {
      $sub_modules = [
        ['name' => 'Rawat Jalan', 'url' => url([ADMIN, 'rawat_jalan', 'manage']), 'icon' => 'wheelchair', 'desc' => 'Pendaftaran pasien rawat jalan'],
        ['name' => 'Booking Registrasi', 'url' => url([ADMIN, 'rawat_jalan', 'booking']), 'icon' => 'file-o', 'desc' => 'Pendaftaran pasien booking rawat jalan'],
        ['name' => 'Booking Periksa', 'url' => url([ADMIN, 'rawat_jalan', 'bookingperiksa']), 'icon' => 'file-o', 'desc' => 'Booking periksa pasien rawat jalan via Online'],
        ['name' => 'Jadwal Dokter', 'url' => url([ADMIN, 'rawat_jalan', 'jadwal']), 'icon' => 'user-md', 'desc' => 'Jadwal dokter rawat jalan'],
        ['name' => 'Monitor Kuota', 'url' => url([ADMIN, 'rawat_jalan', 'monitorkuota']), 'icon' => 'shield', 'desc' => 'Monitoring over-kuota jadwal dokter dan riwayat audit override Cito'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyManage()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';
        $status_bayar = '';

        $waapitoken =  $this->settings->get('wagateway.token');
        $waapiphonenumber =  $this->settings->get('wagateway.phonenumber');
        $nama_instansi =  $this->settings->get('settings.nama_instansi');

        if(isset($_POST['periode_rawat_jalan'])) {
          $tgl_kunjungan = $_POST['periode_rawat_jalan'];
        }
        if(isset($_POST['periode_rawat_jalan_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        if(isset($_POST['status_bayar'])) {
          $status_bayar = $_POST['status_bayar'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();
        $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
        $responsivevoice =  $this->settings->get('settings.responsivevoice');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_bayar);
        return $this->draw('manage.html',
          [
            'rawat_jalan' => htmlspecialchars_array($this->assign),
            'cek_vclaim' => htmlspecialchars_array($cek_vclaim),
            'cek_pcare' => $cek_pcare,
            'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital),
            'responsivevoice' => $responsivevoice,
            'admin_mode' => $this->settings->get('settings.admin_mode'),
            'waapitoken' => $waapitoken,
            'waapiphonenumber' => $waapiphonenumber,
            'nama_instansi' => $nama_instansi, 
            'username_fp' => $this->settings->get('settings.username_fp'), 
            'password_fp' => $this->settings->get('settings.password_fp'), 
            'username_frista' => $this->settings->get('settings.username_frista'), 
            'password_frista' => $this->settings->get('settings.password_frista')
          ]
        );
    }

    public function anyDisplay()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';
        $status_bayar = '';

        $waapitoken =  $this->settings->get('wagateway.token');
        $waapiphonenumber =  $this->settings->get('wagateway.phonenumber');
        $nama_instansi =  $this->settings->get('settings.nama_instansi');

        if(isset($_POST['periode_rawat_jalan'])) {
          $tgl_kunjungan = $_POST['periode_rawat_jalan'];
        }
        if(isset($_POST['periode_rawat_jalan_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        if(isset($_POST['status_bayar'])) {
          $status_bayar = $_POST['status_bayar'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();
        $responsivevoice =  $this->settings->get('settings.responsivevoice');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_bayar);
        echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'cek_pcare' => $cek_pcare, 'responsivevoice' => $responsivevoice, 'admin_mode' => $this->settings->get('settings.admin_mode'), 'waapitoken' => $waapitoken, 'waapiphonenumber' => $waapiphonenumber, 'nama_instansi' => $nama_instansi]);
        exit();
    }

    public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa='', $status_bayar='')
    {

        if($this->settings->get('settings.responsivevoice') == 'true') {
          $this->core->addJS(url('assets/jscripts/responsivevoice.js'));
        }
        $this->_addHeaderFiles();

        $this->assign['poliklinik']     = $this->db('poliklinik')->where('status', '1')->where('kd_poli', '<>', $this->settings->get('settings.igd'))->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';
        $this->assign['no_reg']     = '';
        $this->assign['tgl_registrasi']= date('Y-m-d');
        $this->assign['jam_reg']= date('H:i:s');

        $poliklinik = str_replace(",","','", (string)$this->core->getUserInfo('cap', null, true));
        $igd = $this->settings('settings', 'igd');

        $sql = "SELECT reg_periksa.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM reg_periksa, pasien, dokter, poliklinik, penjab
          WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.kd_poli != '$igd'
          AND reg_periksa.tgl_registrasi BETWEEN '$tgl_kunjungan' AND '$tgl_kunjungan_akhir'
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj";

        if ($this->core->getUserInfo('role') != 'admin') {
          $sql .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
        }
        if($status_periksa == 'belum') {
          $sql .= " AND reg_periksa.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $sql .= " AND reg_periksa.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
        }
        $penunjangExcludeSql = \Systems\Lib\RmePoliHelper::buildExcludeSql($this->db()->pdo(), 'reg_periksa.kd_poli');
        if($status_periksa == 'belum_rme') {
          $sql .= " AND reg_periksa.stts != 'Batal'{$penunjangExcludeSql} AND (NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = reg_periksa.no_rawat AND (TRIM(COALESCE(pr.tensi,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.nadi,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.suhu_tubuh,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.respirasi,'')) NOT IN ('','-'))))";
        }

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        // Batch lookup status SOAP/TTV untuk penanda RME/SATUSEHAT (hindari N+1)
        $rjNoRawats = [];
        foreach ($rows as $r) {
          if (!empty($r['no_rawat'])) {
            $rjNoRawats[$r['no_rawat']] = $r['no_rawat'];
          }
        }
        $rjSoapSet = [];
        $rjTtvSet = [];
        if (!empty($rjNoRawats)) {
          $pdoRj = $this->db()->pdo();
          foreach (array_chunk(array_values($rjNoRawats), 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            try {
              $stS = $pdoRj->prepare(
                "SELECT no_rawat,
                        MAX(CASE WHEN TRIM(COALESCE(tensi,'')) NOT IN ('','-') OR TRIM(COALESCE(nadi,'')) NOT IN ('','-') OR TRIM(COALESCE(suhu_tubuh,'')) NOT IN ('','-') OR TRIM(COALESCE(respirasi,'')) NOT IN ('','-') OR TRIM(COALESCE(spo2,'')) NOT IN ('','-') THEN 1 ELSE 0 END) AS has_ttv
                 FROM pemeriksaan_ralan WHERE no_rawat IN ($ph) GROUP BY no_rawat"
              );
              $stS->execute($chunk);
              foreach ($stS->fetchAll(\PDO::FETCH_ASSOC) as $sr) {
                $rjSoapSet[$sr['no_rawat']] = true;
                if (!empty($sr['has_ttv'])) {
                  $rjTtvSet[$sr['no_rawat']] = true;
                }
              }
            } catch (\Throwable $e) {
            }
          }
        }

        $rjBelumTtvCount = 0;
        $rjNikInvalidCount = 0;

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $row['no_rawat'])->oneArray();
          $row['no_sep'] = isset_or($bridging_sep['no_sep']);

          // Cek kehadiran / check-in pasien
          $antrian_loket = $this->db('mlite_antrian_loket')
            ->where('no_rkm_medis', $row['no_rkm_medis'])
            ->where('postdate', $row['tgl_registrasi'])
            ->oneArray();
          $row['checkin_time'] = '';
          if ($antrian_loket) {
            $row['checkin_time'] = !empty($antrian_loket['end_time']) ? $antrian_loket['end_time'] : $antrian_loket['start_time'];
          }

          $nr = $row['no_rawat'];
          $isPenunjang = \Systems\Lib\RmePoliHelper::isPenunjangPoli((string)($row['kd_poli'] ?? ''), (string)($row['nm_poli'] ?? ''));
          $hasSoap = !empty($rjSoapSet[$nr]);
          $hasTtv = !empty($rjTtvSet[$nr]);
          $nikDigits = preg_replace('/\D+/', '', (string) isset_or($row['no_ktp'], ''));
          $nikOk = (strlen($nikDigits) === 16);
          $row['rme_penunjang'] = $isPenunjang ? '1' : '0';
          $row['rme_soap'] = $hasSoap ? '1' : '0';
          $row['rme_ttv'] = $hasTtv ? '1' : '0';
          $row['rme_nik_ok'] = $nikOk ? '1' : '0';
          if (($row['stts'] ?? '') !== 'Batal') {
            if (!$isPenunjang && !$hasTtv) $rjBelumTtvCount++;
            if (!$nikOk) $rjNikInvalidCount++;
          }

          $row['no_reg_display'] = KuotaDokterService::formatNomorAntrean($this->db()->pdo(), (string)$row['kd_poli'], (string)$row['no_reg']);
          $this->assign['list'][] = $row;
        }
        $this->assign['rme_belum_ttv_count'] = $rjBelumTtvCount;
        $this->assign['rme_nik_invalid_count'] = $rjNikInvalidCount;
        $this->assign['status_periksa_aktif'] = $status_periksa;

        $sql_rujukan_internal = "SELECT 
            reg_periksa.no_rkm_medis,
            pasien.nm_pasien,
            reg_periksa.no_rawat,
            p1.nm_poli as poli_asal,
            reg_periksa.kd_poli as kd_poli_asal,
            p2.nm_poli as poli_tujuan,
            mlite_rujukan_internal_poli.kd_poli as kd_poli_tujuan, 
            d1.nm_dokter as dokter_perujuk,
            reg_periksa.kd_dokter as kd_dokter_perujuk, 
            d2.nm_dokter as dokter_tujuan,
            mlite_rujukan_internal_poli.kd_dokter as kd_dokter_tujuan, 
            reg_periksa.tgl_registrasi as tgl_rujukan,
            mlite_rujukan_internal_poli.isi_rujukan as keterangan,
            mlite_rujukan_internal_poli.jawab_rujukan as keterangan_jawab 
          FROM mlite_rujukan_internal_poli
          INNER JOIN reg_periksa ON mlite_rujukan_internal_poli.no_rawat = reg_periksa.no_rawat
          INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          INNER JOIN poliklinik p1 ON reg_periksa.kd_poli = p1.kd_poli
          INNER JOIN poliklinik p2 ON mlite_rujukan_internal_poli.kd_poli = p2.kd_poli
          INNER JOIN dokter d1 ON reg_periksa.kd_dokter = d1.kd_dokter
          INNER JOIN dokter d2 ON mlite_rujukan_internal_poli.kd_dokter = d2.kd_dokter
          INNER JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj
          WHERE reg_periksa.kd_poli != '$igd'
          AND reg_periksa.tgl_registrasi BETWEEN '$tgl_kunjungan' AND '$tgl_kunjungan_akhir'";

        if ($this->core->getUserInfo('role') != 'admin') {
          $sql_rujukan_internal .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
        }
        if($status_periksa == 'belum') {
          $sql_rujukan_internal .= " AND reg_periksa.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $sql_rujukan_internal .= " AND reg_periksa.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $sql_rujukan_internal .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
        }

        $stmt = $this->db()->pdo()->prepare($sql_rujukan_internal);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $this->assign['list_rujukan_internal'] = [];
        foreach ($rows as $row) {
          $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $row['no_rawat'])->oneArray();
          $row['no_sep'] = isset_or($bridging_sep['no_sep']);
          $this->assign['list_rujukan_internal'][] = $row;  
        }

        if (isset($_POST['no_rawat'])){
          $this->assign['reg_periksa'] = $this->db('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
            ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
            ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
            ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
            ->where('no_rawat', $_POST['no_rawat'])
            ->oneArray();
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
            'tgl_lahir' => '',
            'jk' => '',
            'alamat' => '',
            'no_tlp' => '',
            'pekerjaan' => ''
          ];
        }
    }

    public function anyForm()
    {

      $this->assign['poliklinik'] = $this->db('poliklinik')->where('kd_poli', '<>', $this->settings->get('settings.igd'))->where('status', '1')->toArray();
      $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
      $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
      $date = date('Y-m-d');
      $jam = date('H:i:s');
      if (isset($_POST['no_rawat'])){
        $this->assign['reg_periksa'] = $this->db('reg_periksa')
          ->select('pasien.no_rkm_medis')
          ->select('pasien.nm_pasien')
          ->select('pasien.tgl_lahir')
          ->select('pasien.jk')
          ->select('pasien.no_tlp')
          ->select('reg_periksa.tgl_registrasi')
          ->select('reg_periksa.jam_reg')
          ->select('reg_periksa.no_rawat')
          ->select('reg_periksa.no_reg')
          ->select('poliklinik.kd_poli')
          ->select('dokter.kd_dokter')
          ->select('penjab.kd_pj')
          ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->where('no_rawat', $_POST['no_rawat'])
          ->oneArray();
        echo $this->draw('form.html', [
          'rawat_jalan' => $this->assign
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
      if(isset($_POST['no_rkm_medis'])) {
        $rawat = $this->db('reg_periksa')
          ->where('no_rkm_medis', $_POST['no_rkm_medis'])
          ->where('status_bayar', 'Belum Bayar')
          ->limit(1)
          ->oneArray();
          if($rawat) {
            $stts_daftar = "Transaksi tanggal ".date('Y-m-d', strtotime($rawat['tgl_registrasi']))." belum diselesaikan" ;
            $stts_daftar_hidden = $stts_daftar;
            if($this->settings->get('settings.cekstatusbayar') == 'false'){
              $stts_daftar_hidden = 'Lama';
            }
            $bg_status = 'has-error';
          } else {
            $result = $this->db('reg_periksa')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();
            if(!empty($result['no_rawat'])) {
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
        $rawat = $this->db('reg_periksa')
          ->where('no_rawat', $_POST['no_rawat'])
          ->oneArray();
        echo $this->draw('stts.daftar.html', [
          'stts_daftar' => htmlspecialchars($rawat['stts_daftar'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'stts_daftar_hidden' => htmlspecialchars($rawat['stts_daftar'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'bg_status' => ''
        ]);
      }
      exit();
    }

    public function postSave()
    {
      header('Content-Type: application/json; charset=utf-8');
      $maxRetries = 5;
      $retryCount = 0;
      $success = false;
      $lastError = '';
      $query = false;
      $savedNoRawat = '';
      $savedNoReg = '';
      $pdo = $this->db()->pdo();
      $perDokter = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');
      $userRole = (string)$this->core->getUserInfo('role', null, true);
      $canOverrideRole = KuotaDokterService::canOverrideRole($userRole);

      $tglRegInit   = trim((string)($_POST['tgl_registrasi'] ?? ''));
      $tglRegInit   = ($tglRegInit !== '' && strtotime($tglRegInit) !== false) ? date('Y-m-d', strtotime($tglRegInit)) : date('Y-m-d');
      $jamRegInit   = trim((string)($_POST['jam_reg'] ?? '')) ?: date('H:i:s');
      $kdPoliInit   = trim((string)($_POST['kd_poli'] ?? ''));
      $kdDokterInit = trim((string)($_POST['kd_dokter'] ?? ''));
      $kdPjInit     = trim((string)($_POST['kd_pj'] ?? ''));
      $noRmInit     = trim((string)($_POST['no_rkm_medis'] ?? ''));
      $isEditReq    = (($_POST['is_edit'] ?? '0') === '1');

      if ($noRmInit === '') {
        echo json_encode(['status' => 'error', 'msg' => 'Data pasien (No. RM) masih kosong. Silakan pilih pasien terlebih dahulu.']);
        exit();
      }
      if ($kdPoliInit === '' || $kdPoliInit === '-') {
        echo json_encode(['status' => 'error', 'msg' => 'Poliklinik belum dipilih. Silakan pilih poliklinik terlebih dahulu.']);
        exit();
      }
      if ($kdDokterInit === '' || $kdDokterInit === '-') {
        echo json_encode(['status' => 'error', 'msg' => 'Dokter belum dipilih. Silakan pilih dokter terlebih dahulu.']);
        exit();
      }
      if ($kdPjInit === '') {
        echo json_encode(['status' => 'error', 'msg' => 'Penjamin belum dipilih. Silakan pilih penjamin terlebih dahulu.']);
        exit();
      }

      if (($_POST['override_kuota'] ?? '') === '1') {
        KuotaDokterService::ensureLogTable($pdo);
      }

      $lockKey = KuotaDokterService::acquireLock(
        $pdo,
        KuotaDokterService::buildLockKey($pdo, [
          'kd_dokter'  => $kdDokterInit,
          'kd_poli'    => $kdPoliInit,
          'tanggal'    => $tglRegInit,
          'per_dokter' => true,
        ])
      );
      if ($lockKey === null && KuotaDokterService::wasLockTimedOut()) {
        echo json_encode(['status' => 'error', 'code' => 'LOCK_BUSY', 'msg' => 'Sedang memproses pendaftaran lain pada jadwal dokter ini. Silakan coba lagi sesaat lagi.']);
        exit();
      }

      try {
      while ($retryCount < $maxRetries && !$success) {
        $pdo->beginTransaction();
        try {
          $tglReg = $tglRegInit;
          $jamReg = $jamRegInit;
          $kdPoliPost = $kdPoliInit;
          $kdDokterPost = $kdDokterInit;
          $kdPjPost = $kdPjInit;
          $noRmPost = $noRmInit;
          $noRawatPost = trim((string)($_POST['no_rawat'] ?? ''));

          $isFutureBooking = ($tglReg > date('Y-m-d'));
          $existingRegCandidate = (!$isFutureBooking && $noRawatPost !== '')
            ? $this->db('reg_periksa')->where('no_rawat', $noRawatPost)->oneArray()
            : null;
          // Bedakan mode edit vs bentrok no_rawat dari loket lain (hindari menimpa pasien lain!)
          $existingReg = null;
          if ($existingRegCandidate && ($isEditReq || strcasecmp((string)($existingRegCandidate['no_rkm_medis'] ?? ''), $noRmPost) === 0)) {
            $existingReg = $existingRegCandidate;
          }

          // GUARD CUTI/LIBUR: pendaftaran baru (BPJS maupun umum) pada tanggal cuti dokter
          // harus ditolak agar tidak terjadi pelayanan tanpa dokter.
          // Pasien yang sudah terdaftar / sedang diedit tetap boleh diproses.
          $sudahTerdaftarHariItu = ($existingReg !== null);
          if (!$sudahTerdaftarHariItu && $noRmPost !== '' && $noRmPost !== '-') {
            try {
              $stRegCek = $pdo->prepare("SELECT 1 FROM reg_periksa WHERE no_rkm_medis = ? AND tgl_registrasi = ? AND stts != 'Batal' LIMIT 1");
              $stRegCek->execute([$noRmPost, $tglReg]);
              $sudahTerdaftarHariItu = (bool) $stRegCek->fetchColumn();
            } catch (\Throwable $e) {
              $sudahTerdaftarHariItu = false;
            }
          }
          if (!$sudahTerdaftarHariItu) {
            $guardCtx = KuotaDokterService::resolveMapping($pdo, [
              'kd_dokter' => $kdDokterPost,
              'kd_poli'   => $kdPoliPost,
            ]);
            $guardCuti = null;
            if (method_exists(KuotaDokterService::class, 'getCutiAktif')) {
              $guardCuti = KuotaDokterService::getCutiAktif($pdo, $guardCtx, $tglReg);
            } else {
              try {
                $dokBpjsList = array_values(array_filter(array_map('trim', (array)($guardCtx['dokter_bpjs_list'] ?? []))));
                $poliBpjsList = array_values(array_filter(array_map('trim', (array)($guardCtx['poli_bpjs_list'] ?? []))));
                if (!empty($dokBpjsList) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglReg)) {
                  $inDok = implode(',', array_fill(0, count($dokBpjsList), '?'));
                  $sqlCuti = "SELECT id, kd_dokter_bpjs, kd_poli_bpjs, alasan, tgl_mulai, tgl_selesai
                              FROM mlite_bridging_hfis_cuti
                              WHERE status = 'aktif' AND ada_pengganti = '0'
                                AND tgl_mulai <= ? AND tgl_selesai >= ?
                                AND kd_dokter_bpjs IN ($inDok)";
                  $prmCuti = array_merge([$tglReg, $tglReg], $dokBpjsList);
                  if (!empty($poliBpjsList)) {
                    $inPoli = implode(',', array_fill(0, count($poliBpjsList), '?'));
                    $sqlCuti .= " AND kd_poli_bpjs IN ($inPoli)";
                    $prmCuti = array_merge($prmCuti, $poliBpjsList);
                  }
                  $sqlCuti .= " ORDER BY id DESC LIMIT 1";
                  $stCuti = $pdo->prepare($sqlCuti);
                  $stCuti->execute($prmCuti);
                  $guardCuti = $stCuti->fetch(\PDO::FETCH_ASSOC) ?: null;
                }
              } catch (\Throwable $eCuti) {
                $guardCuti = null;
              }
            }
            if ($guardCuti !== null) {
              if ($pdo->inTransaction()) {
                $pdo->rollBack();
              }
              KuotaDokterService::releaseLock($pdo, $lockKey);
              $alasanCuti = trim((string)($guardCuti['alasan'] ?? ''));
              $nmDokterCuti = $guardCtx['nm_dokter'] !== '' ? $guardCtx['nm_dokter'] : $kdDokterPost;
              echo json_encode([
                'status' => 'error',
                'code'   => 'DOKTER_CUTI',
                'msg'    => sprintf(
                  '%s sedang CUTI/LIBUR%s pada %s. Pendaftaran pasien ditolak agar tidak terjadi pelayanan tanpa dokter. Silakan pilih tanggal atau dokter lain.',
                  $nmDokterCuti,
                  $alasanCuti !== '' ? ' (' . $alasanCuti . ')' : '',
                  $tglReg
                ),
              ]);
              exit();
            }
          }

          $pendingOverride = null;

          $isEditChangedTarget = false;
          if ($existingReg) {
            $isEditChangedTarget = (($existingReg['kd_poli'] ?? '') !== $kdPoliPost) || (($existingReg['kd_dokter'] ?? '') !== $kdDokterPost);
          }

          if ($isFutureBooking) {
            $savedNoReg = KuotaDokterService::nextNoRegTerpadu($pdo, $kdDokterPost, $kdPoliPost, $tglReg, $perDokter);
            $this->db('booking_registrasi')->save([
              'tanggal_booking' => date('Y-m-d'),
              'jam_booking' => date('H:i:s'),
              'no_rkm_medis' => $noRmPost,
              'tanggal_periksa' => $tglReg,
              'kd_dokter' => $kdDokterPost,
              'kd_poli' => $kdPoliPost,
              'no_reg' => $savedNoReg,
              'kd_pj' => $kdPjPost,
              'limit_reg' => '0',
              'waktu_kunjungan' => $tglReg . ' ' . $jamReg,
              'status' => 'Belum'
            ]);
            if ($pendingOverride !== null) {
              KuotaDokterService::logOverride($pdo, $pendingOverride);
            }
            $pdo->commit();
            try {
              KuotaDokterService::logPendaftaran($pdo, [
                'tanggal_periksa' => $tglReg,
                'no_rkm_medis'    => $noRmPost,
                'kd_poli'         => $kdPoliPost,
                'kd_dokter'       => $kdDokterPost,
                'sumber'          => 'Booking Rawat Jalan',
                'username'        => (string)$this->core->getUserInfo('username', null, true),
                'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
              ]);
            } catch (\Throwable $eLogBk) {
            }
            $success = true;
            $query = true;
          } else if (!$existingReg) {
            // Validasi status tunggakan & normalisasi stts_daftar agar tidak pernah crash ENUM MySQL
            $rawSttsDaftar = trim((string)($_POST['stts_daftar'] ?? ''));
            if ($rawSttsDaftar !== '' && !in_array($rawSttsDaftar, ['-', 'Lama', 'Baru'], true)) {
              if (stripos($rawSttsDaftar, 'Transaksi tanggal') === 0 && $this->settings->get('settings.cekstatusbayar') != 'false') {
                if ($pdo->inTransaction()) {
                  $pdo->rollBack();
                }
                KuotaDokterService::releaseLock($pdo, $lockKey);
                echo json_encode(['status' => 'error', 'msg' => $rawSttsDaftar]);
                exit();
              }
              $rawSttsDaftar = '';
            }
            if ($rawSttsDaftar === '') {
              if ($this->settings->get('settings.cekstatusbayar') != 'false') {
                $unpaidReg = $this->db('reg_periksa')
                  ->where('no_rkm_medis', $noRmPost)
                  ->where('status_bayar', 'Belum Bayar')
                  ->limit(1)
                  ->oneArray();
                if ($unpaidReg) {
                  if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                  }
                  KuotaDokterService::releaseLock($pdo, $lockKey);
                  echo json_encode([
                    'status' => 'error',
                    'msg'    => 'Transaksi tanggal ' . date('Y-m-d', strtotime($unpaidReg['tgl_registrasi'])) . ' belum diselesaikan. Silakan hubungi kasir atau admin.',
                  ]);
                  exit();
                }
              }
              $prevRegCheck = $this->db('reg_periksa')->where('no_rkm_medis', $noRmPost)->limit(1)->oneArray();
              $rawSttsDaftar = !empty($prevRegCheck['no_rawat']) ? 'Lama' : 'Baru';
            }

            // Cegah klik ganda sesaat (<= 10 detik) pada pasien, poli, dan dokter yang sama
            $dupRecent = null;
            $stDupReg = $pdo->prepare(
              "SELECT no_rawat, tgl_registrasi, jam_reg
               FROM reg_periksa
               WHERE no_rkm_medis = ? AND tgl_registrasi = ? AND kd_poli = ? AND kd_dokter = ? AND stts != 'Batal'
               ORDER BY no_rawat DESC LIMIT 1"
            );
            $stDupReg->execute([$noRmPost, $tglReg, $kdPoliPost, $kdDokterPost]);
            $lastSameReg = $stDupReg->fetch(\PDO::FETCH_ASSOC);
            if ($lastSameReg) {
              $lastRegTs = strtotime(($lastSameReg['tgl_registrasi'] ?? '') . ' ' . ($lastSameReg['jam_reg'] ?? ''));
              if ($tglReg === date('Y-m-d') && $lastRegTs !== false && abs(time() - $lastRegTs) <= 10) {
                $dupRecent = $lastSameReg['no_rawat'] ?? '';
              } else {
                try {
                  $cutoff10s = date('Y-m-d H:i:s', time() - 10);
                  $stDupLog = $pdo->prepare(
                    "SELECT no_rawat FROM mlite_pendaftaran_log
                     WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND kd_poli = ? AND kd_dokter = ? AND created_at >= ?
                     ORDER BY id DESC LIMIT 1"
                  );
                  $stDupLog->execute([$noRmPost, $tglReg, $kdPoliPost, $kdDokterPost, $cutoff10s]);
                  $recentLogNr = $stDupLog->fetchColumn();
                  if ($recentLogNr !== false) {
                    $dupRecent = (string)($recentLogNr ?: ($lastSameReg['no_rawat'] ?? ''));
                  }
                } catch (\Throwable $eDupLog) {
                }
              }
            }
            if ($dupRecent !== null) {
              $pdo->rollBack();
              KuotaDokterService::releaseLock($pdo, $lockKey);
              echo json_encode([
                'status' => 'error',
                'msg'    => 'Pendaftaran identik baru saja disimpan beberapa detik lalu (No. Rawat: ' . $dupRecent . '). Silakan tunggu beberapa detik jika memang ingin mendaftarkan kunjungan kedua.',
              ]);
              exit();
            }

            $poliklinik = $this->db('poliklinik')->where('kd_poli', $kdPoliPost)->oneArray();
            if (!$poliklinik) {
              throw new \RuntimeException('Data poliklinik (' . $kdPoliPost . ') tidak ditemukan.');
            }
            $pasien = $this->db('pasien')->where('no_rkm_medis', $noRmPost)->oneArray();
            if (!$pasien) {
              throw new \RuntimeException('Data master pasien dengan No. RM ' . $noRmPost . ' tidak ditemukan.');
            }

            $savedNoRawat = $this->setNoRawat($tglReg);
            $reservedNoReg = ($noRmPost !== '' && $noRmPost !== '-')
              ? KuotaDokterService::resolveExistingPatientNoReg($pdo, $kdDokterPost, $kdPoliPost, $tglReg, $noRmPost, $perDokter)
              : null;
            $savedNoReg = $reservedNoReg ?: KuotaDokterService::nextNoRegTerpadu($pdo, $kdDokterPost, $kdPoliPost, $tglReg, $perDokter);

            $umur_daftar = 0;
            $status_umur = 'Hr';
            $tglLahirRaw = trim((string)($pasien['tgl_lahir'] ?? ''));
            if ($tglLahirRaw !== '' && $tglLahirRaw !== '0000-00-00') {
              try {
                $birthDate = new \DateTime($tglLahirRaw);
                $today = new \DateTime("today");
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

            $insertData = [
              'no_reg'         => $savedNoReg,
              'no_rawat'       => $savedNoRawat,
              'tgl_registrasi' => $tglReg,
              'jam_reg'        => $jamReg,
              'kd_dokter'      => $kdDokterPost,
              'no_rkm_medis'   => $noRmPost,
              'kd_poli'        => $kdPoliPost,
              'p_jawab'        => '-',
              'almt_pj'        => '-',
              'hubunganpj'     => '-',
              'biaya_reg'      => isset($poliklinik['registrasi']) ? $poliklinik['registrasi'] : 0,
              'stts'           => 'Belum',
              'stts_daftar'    => $rawSttsDaftar,
              'status_lanjut'  => 'Ralan',
              'kd_pj'          => $kdPjPost,
              'umurdaftar'     => $umur_daftar,
              'sttsumur'       => $status_umur,
              'status_bayar'   => 'Belum Bayar',
              'status_poli'    => 'Lama',
            ];
            $query = $this->db('reg_periksa')->save($insertData);
            if ($query) {
              // Sinkronkan status booking_registrasi & staging pasien baru M-JKN jika pasien sudah punya booking pada tanggal tsb
              $this->db('booking_registrasi')
                ->where('no_rkm_medis', $noRmPost)
                ->where('tanggal_periksa', $tglReg)
                ->where('status', 'Belum')
                ->update(['status' => 'Terdaftar']);

              try {
                // Sinkronkan status booking staging tanpa CROSS-TABLE JOIN pasien agar bebas collation error
                $stSyncStg = $pdo->prepare(
                  "UPDATE mlite_jkn_booking_baru b
                   INNER JOIN mlite_jkn_pasien_baru jp ON jp.temp_norm = b.temp_norm
                   SET b.status = 'Terdaftar'
                   WHERE b.tanggal_periksa = ? AND b.status = 'Belum'
                     AND jp.no_rkm_medis_resmi = ?"
                );
                $stSyncStg->execute([$tglReg, $noRmPost]);
              } catch (\Throwable $eStg) {
              }

              if ($pendingOverride !== null) {
                $pendingOverride['no_rawat'] = $savedNoRawat;
                KuotaDokterService::logOverride($pdo, $pendingOverride);
              }
            }
            $pdo->commit();
            if ($query) {
              try {
                KuotaDokterService::syncStagingPasienBaruByOfficialRm(
                  $pdo,
                  $noRmPost,
                  '',
                  '',
                  (string)$this->core->getUserInfo('username', null, true),
                  true
                );
              } catch (\Throwable $eStgSync) {
              }
              try {
                KuotaDokterService::logPendaftaran($pdo, [
                  'tanggal_periksa' => $tglReg,
                  'no_rawat'        => $savedNoRawat,
                  'no_rkm_medis'    => $noRmPost,
                  'kd_poli'         => $kdPoliPost,
                  'kd_dokter'       => $kdDokterPost,
                  'sumber'          => 'Loket Rawat Jalan',
                  'username'        => (string)$this->core->getUserInfo('username', null, true),
                  'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
                ]);
              } catch (\Throwable $eLogRj) {
              }
            }
            $success = true;
          } else {
            $savedNoRawat = (string)$existingReg['no_rawat'];
            $editSave = [
              'kd_poli' => $kdPoliPost,
              'kd_dokter' => $kdDokterPost,
              'kd_pj' => $kdPjPost
            ];
            $newNoRegEdit = (string)($existingReg['no_reg'] ?? '');
            if ($isEditChangedTarget) {
              $newNoRegEdit = KuotaDokterService::resolveNoRegOnUpdate(
                $pdo,
                (string)($existingReg['kd_dokter'] ?? ''),
                (string)($existingReg['kd_poli'] ?? ''),
                $kdDokterPost,
                $kdPoliPost,
                (string)($existingReg['tgl_registrasi'] ?? $tglReg),
                $newNoRegEdit,
                $perDokter,
                $savedNoRawat,
                (string)($existingReg['no_rkm_medis'] ?? '')
              );
              if ($newNoRegEdit !== (string)($existingReg['no_reg'] ?? '')) {
                $editSave['no_reg'] = $newNoRegEdit;
              }
            }
            $savedNoReg = $newNoRegEdit;
            $query = $this->db('reg_periksa')->where('no_rawat', $savedNoRawat)->save($editSave);
            if ($query) {
              $bkEditSave = [
                'kd_poli' => $kdPoliPost,
                'kd_dokter' => $kdDokterPost
              ];
              if (isset($editSave['no_reg'])) {
                $bkEditSave['no_reg'] = $editSave['no_reg'];
              }
              $this->db('booking_registrasi')
                ->where('no_rkm_medis', $existingReg['no_rkm_medis'])
                ->where('tanggal_periksa', $existingReg['tgl_registrasi'])
                ->save($bkEditSave);
              if ($pendingOverride !== null) {
                KuotaDokterService::logOverride($pdo, $pendingOverride);
              }
            }
            $pdo->commit();
            if ($query && $isEditChangedTarget) {
              try {
                KuotaDokterService::logPendaftaran($pdo, [
                  'tanggal_periksa' => (string)($existingReg['tgl_registrasi'] ?? $tglReg),
                  'no_rawat'        => $savedNoRawat,
                  'no_rkm_medis'    => (string)($existingReg['no_rkm_medis'] ?? $noRmPost),
                  'kd_poli'         => $kdPoliPost,
                  'kd_dokter'       => $kdDokterPost,
                  'sumber'          => 'Edit Rawat Jalan',
                  'username'        => (string)$this->core->getUserInfo('username', null, true),
                  'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
                ]);
              } catch (\Throwable $eLogEdit) {
              }
            }
            $success = true;
          }
        } catch (\Throwable $e) {
          if ($pdo->inTransaction()) {
            $pdo->rollBack();
          }
          $code = (string)$e->getCode();
          $msgLow = strtolower($e->getMessage());
          if (($code === '23000' || strpos($msgLow, 'duplicate entry') !== false) && strpos($msgLow, 'foreign key') === false) {
            $retryCount++;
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

      if (!empty($query)) {
        echo json_encode([
          'status'   => 'success',
          'no_rawat' => $savedNoRawat,
          'no_reg'   => $savedNoReg,
        ]);
      } else {
        $errMsg = is_object($query) && method_exists($query, 'errorInfo') ? ($query->errorInfo()['2'] ?? 'Gagal menyimpan data') : ($lastError ?: 'Gagal menyimpan data');
        echo json_encode([
          'status' => 'error',
          'msg'    => htmlspecialchars((string)$errMsg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);
      }
      exit();
    }

    public function anyBooking($page = 1)
    {

      $this->core->addCSS(url('assets/css/jquery-ui.css'));
      $this->core->addCSS(url('assets/css/jquery.timepicker.css'));

      // JS
      $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
      $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');

      $waapitoken =  $this->settings->get('wagateway.token');
      $waapiphonenumber =  $this->settings->get('wagateway.phonenumber');
      $nama_instansi =  $this->settings->get('settings.nama_instansi');

      if (isset($_POST['valid'])) {
          if (isset($_POST['no_rkm_medis']) && !empty($_POST['no_rkm_medis'])) {
              foreach ($_POST['no_rkm_medis'] as $item) {

                  $row = $this->db('booking_registrasi')->where('no_rkm_medis', $item)->where('tanggal_periksa', date('Y-m-d'))->oneArray();

                  $cek_stts_daftar = $this->db('reg_periksa')->where('no_rkm_medis', $item)->count();
                  $_POST['stts_daftar'] = 'Baru';
                  if($cek_stts_daftar > 0) {
                    $_POST['stts_daftar'] = 'Lama';
                  }

                  $biaya_reg = $this->db('poliklinik')->where('kd_poli', $row['kd_poli'])->oneArray();
                  $_POST['biaya_reg'] = $biaya_reg['registrasi'];
                  if($_POST['stts_daftar'] == 'Lama') {
                    $_POST['biaya_reg'] = $biaya_reg['registrasilama'];
                  }

                  $cek_status_poli = $this->db('reg_periksa')->where('no_rkm_medis', $item)->where('kd_poli', $row['kd_poli'])->count();
                  $_POST['status_poli'] = 'Baru';
                  if($cek_status_poli > 0) {
                    $_POST['status_poli'] = 'Lama';
                  }

                  // set umur
                  $tanggal = new \DateTime($this->getPasienInfo('tgl_lahir', $item));
                  $today = new \DateTime(date('Y-m-d'));
                  $y = $today->diff($tanggal)->y;
                  $m = $today->diff($tanggal)->m;
                  $d = $today->diff($tanggal)->d;

                  $umur="0";
                  $sttsumur="Th";
                  if($y>0){
                      $umur=$y;
                      $sttsumur="Th";
                  }else if($y==0){
                      if($m>0){
                          $umur=$m;
                          $sttsumur="Bl";
                      }else if($m==0){
                          $umur=$d;
                          $sttsumur="Hr";
                      }
                  }

                  if($row['status'] == 'Belum') {
                    $maxRetriesInner = 5;
                    $retryCountInner = 0;
                    $successInner = false;
                    while ($retryCountInner < $maxRetriesInner && !$successInner) {
                      $this->db()->pdo()->beginTransaction();
                      try {
                        $no_rawat = $this->setNoRawat();
                        $insert = $this->db('reg_periksa')
                          ->save([
                            'no_reg' => $row['no_reg'],
                            'no_rawat' => $no_rawat,
                            'tgl_registrasi' => date('Y-m-d'),
                            'jam_reg' => date('H:i:s'),
                            'kd_dokter' => $row['kd_dokter'],
                            'no_rkm_medis' => $item,
                            'kd_poli' => $row['kd_poli'],
                            'p_jawab' => $this->getPasienInfo('namakeluarga', $item),
                            'almt_pj' => $this->getPasienInfo('alamatpj', $item),
                            'hubunganpj' => $this->getPasienInfo('keluarga', $item),
                            'biaya_reg' => $_POST['biaya_reg'],
                            'stts' => 'Belum',
                            'stts_daftar' => $_POST['stts_daftar'],
                            'status_lanjut' => 'Ralan',
                            'kd_pj' => $row['kd_pj'],
                            'umurdaftar' => $umur,
                            'sttsumur' => $sttsumur,
                            'status_bayar' => 'Belum Bayar',
                            'status_poli' => $_POST['status_poli']
                          ]);

                        if ($insert) {
                          $this->db('booking_registrasi')->where('no_rkm_medis', $item)->where('tanggal_periksa', date('Y-m-d'))->update('status', 'Terdaftar');
                        }
                        $this->db()->pdo()->commit();
                        $successInner = true;
                      } catch (\Exception $e) {
                        $this->db()->pdo()->rollBack();
                        if ($e->getCode() == '23000') {
                          $retryCountInner++;
                          usleep(100000);
                          continue;
                        }
                        break;
                      }
                    }

                    if ($successInner) {
                        $this->notify('success', 'Validasi sukses');
                    } else {
                        $this->notify('failure', 'Validasi gagal');
                    }
                  }
              }

              redirect(url([ADMIN, 'rawat_jalan', 'booking']));
          }
      }

      $this->_addHeaderFiles();
      $start_date = date('Y-m-d');
      if(isset($_GET['start_date']) && $_GET['start_date'] !='')
        $start_date = $_GET['start_date'];
      $end_date = date('Y-m-d');
      if(isset($_GET['end_date']) && $_GET['end_date'] !='')
        $end_date = $_GET['end_date'];
      $perpage = '10';
      $phrase = '';
      if(isset($_GET['s']))
        $phrase = $_GET['s'];

      // pagination
      $totalRecords = $this->db()->pdo()->prepare("SELECT booking_registrasi.no_rkm_medis FROM booking_registrasi, pasien WHERE booking_registrasi.no_rkm_medis = pasien.no_rkm_medis AND (booking_registrasi.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ?) AND booking_registrasi.tanggal_periksa BETWEEN ? AND ?");
      $totalRecords->execute(['%'.$phrase.'%', '%'.$phrase.'%', $start_date, $end_date]);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'rawat_jalan', 'booking', '%d?s='.urlencode($phrase).'&start_date='.urlencode($start_date).'&end_date='.urlencode($end_date)]));
      $paginationHtml = $pagination->nav('pagination','5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT booking_registrasi.*, pasien.nm_pasien, pasien.alamat, pasien.no_tlp, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, pasien.no_peserta FROM booking_registrasi, pasien, dokter, poliklinik, penjab WHERE booking_registrasi.no_rkm_medis = pasien.no_rkm_medis AND booking_registrasi.kd_dokter = dokter.kd_dokter AND booking_registrasi.kd_poli = poliklinik.kd_poli AND booking_registrasi.kd_pj = penjab.kd_pj AND (booking_registrasi.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ?) AND booking_registrasi.tanggal_periksa BETWEEN ? AND ? LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute(['%'.$phrase.'%', '%'.$phrase.'%', $start_date, $end_date]);
      $rows = $query->fetchAll();

      $this->assign['list'] = [];
      if (count($rows)) {
          foreach ($rows as $row) {
              $row = htmlspecialchars_array($row);
              $row['no_reg_display'] = KuotaDokterService::formatNomorAntrean($this->db()->pdo(), (string)$row['kd_poli'], (string)$row['no_reg']);
          $this->assign['list'][] = $row;
          }
      }

      $this->assign['searchUrl'] = htmlspecialchars(url([ADMIN, 'rawat_jalan', 'booking', $page.'?s='.urlencode($phrase).'&start_date='.urlencode($start_date).'&end_date='.urlencode($end_date)]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $this->assign['pagination'] = $paginationHtml;
      return $this->draw('booking.html', [
        'booking' => $this->assign,
        'waapitoken' => htmlspecialchars((string)$waapitoken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'waapiphonenumber' => htmlspecialchars((string)$waapiphonenumber, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'nama_instansi' => htmlspecialchars((string)$nama_instansi, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
      ]);

    }

    public function getBookingPeriksa()
    {
        $date = date('Y-m-d');
        $text = 'Booking Periksa';

        // CSS
        $this->core->addCSS(url('assets/css/jquery-ui.css'));
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'), 'footer');

        return $this->draw('booking.periksa.html',
          [
            'text' => $text,
            'waapitoken' => $this->settings->get('wagateway.token'),
            'waapiphonenumber' => $this->settings->get('wagateway.phonenumber'),
            'nama_instansi' => $this->settings->get('settings.nama_instansi'),
            'booking' => $this->db('booking_periksa')
              ->select([
                'no_booking' => 'booking_periksa.no_booking',
                'tanggal' => 'booking_periksa.tanggal',
                'nama' => 'booking_periksa.nama',
                'no_telp' => 'booking_periksa.no_telp',
                'alamat' => 'booking_periksa.alamat',
                'email' => 'booking_periksa.email',
                'nm_poli' => 'poliklinik.nm_poli',
                'status' => 'booking_periksa.status',
                'tanggal_booking' => 'booking_periksa.tanggal_booking'
              ])
              ->join('poliklinik', 'poliklinik.kd_poli = booking_periksa.kd_poli')
              //->where('tambahan_pesan', 'jkn_mobile')
              ->toArray()
          ]
        );
    }

    public function postSaveBookingPeriksa()
    {
      $this->db('booking_periksa')->where('no_booking', $_POST['no_booking'])->save(['status' => $_POST['status']]);
      $this->db('booking_periksa_balasan')
      ->save([
        'no_booking' => $_POST['no_booking'],
        'balasan' => $_POST['message']
      ]);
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
      $origTzRj = date_default_timezone_get();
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
      $lockKeyRj = KuotaDokterService::acquireLock(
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
      if ($lockKeyRj === null && KuotaDokterService::wasLockTimedOut()) {
        date_default_timezone_set($origTzRj);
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
          date_default_timezone_set($origTzRj);
          KuotaDokterService::releaseLock($this->db()->pdo(), $lockKeyRj);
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
        date_default_timezone_set($origTzRj);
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

          $noRmSkdpRj = trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat'])));
          KuotaDokterService::simpanSkdpInternalIdempoten($this->db()->pdo(), [
            'no_rkm_medis'    => $noRmSkdpRj,
            'tanggal_datang'  => $tanggal_datang,
            'tanggal_rujukan' => $_POST['tanggal_rujukan'] ?? date('Y-m-d'),
            'kd_dokter'       => $kd_dokter_reg,
            'diagnosa'        => $_POST['diagnosa'] ?? '-',
            'terapi'          => $_POST['terapi'] ?? '-',
            'alasan1'         => $_POST['alasan1'] ?? '-',
            'rtl1'            => $_POST['rtl1'] ?? '-',
            'no_antrian'      => $this->core->setNoSKDP(),
          ]);

          $modeAntreanRj = strtolower(trim((string)($_POST['mode_antrean'] ?? 'mandiri')));
          $msgRj = 'Data surat kontrol BPJS telah disimpan: ' . $spri['noSuratKontrol'];
          $antreanResRj = null;
          if ($modeAntreanRj === 'otomatis') {
            $antreanResRj = KuotaDokterService::daftarkanAntreanKontrolBPJS($this->db()->pdo(), $this->settings, [
              'no_surat'       => $spri['noSuratKontrol'],
              'no_sep'         => $_POST['no_sep'],
              'no_rkm_medis'   => trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))),
              'kd_dokter'      => $kd_dokter_reg,
              'kd_poli'        => $kd_poli_reg,
              'kd_dokter_bpjs' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'] ?? '',
              'kd_poli_bpjs'   => $maping_poli_bpjs['kd_poli_bpjs'] ?? '',
              'tanggal'        => $tanggal_datang,
            ]);
            if (!empty($antreanResRj['ok'])) {
              $msgRj .= '. Tiket antrean Mobile JKN otomatis terdaftar (Nomor Antrean: ' . $antreanResRj['nomorantrean'] . ').';
            } elseif (!empty($antreanResRj['nomorantrean'])) {
              $msgRj .= '. Nomor antrean SIMRS: ' . $antreanResRj['nomorantrean'] . ' (Sinkronisasi BPJS tertunda).';
            }
          } else {
            $noRmMandiriRj = trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat'])));
            KuotaDokterService::bersihkanBookingMandiri($this->db()->pdo(), $noRmMandiriRj, $tanggal_datang);
            $msgRj .= '. Pasien dapat mendaftar antrean secara mandiri via Mobile JKN sebelum kuota dokter penuh.';
          }

          KuotaDokterService::logPendaftaran($this->db()->pdo(), [
            'tanggal_periksa' => $tanggal_datang,
            'no_rawat'        => '',
            'no_rkm_medis'    => trim((string)($_POST['no_rkm_medis'] ?? $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))),
            'kodebooking'     => (string)($antreanResRj['kodebooking'] ?? $spri['noSuratKontrol']),
            'kd_poli'         => (string)$kd_poli_reg,
            'kd_dokter'       => (string)$kd_dokter_reg,
            'sumber'          => $modeAntreanRj === 'otomatis' ? 'Surat Kontrol BPJS (Rawat Jalan / Otomatis)' : 'Surat Kontrol BPJS (Rawat Jalan / Mandiri)',
            'username'        => (string)$this->core->getUserInfo('username', null, true),
            'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
          ]);

          echo json_encode([
            'status'       => 'success',
            'no_surat'     => $spri['noSuratKontrol'],
            'nomorantrean' => $antreanResRj['nomorantrean'] ?? '',
            'message'      => $msgRj,
          ]);
        } else {
          echo json_encode(['status' => 'error', 'message' => $data['metaData']['message'] ?? 'Gagal menerbitkan Surat Kontrol BPJS']);
        }
      } finally {
        date_default_timezone_set($origTzRj);
        KuotaDokterService::releaseLock($this->db()->pdo(), $lockKeyRj);
      }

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
              'keterangan' => 'Dibatalkan oleh petugas di SIMRS Rawat Jalan'
            ]);
            try {
              \Plugins\JKN_Mobile\BpjsService::post($bpjsUrl . 'antrean/batal', $payload, $consId, $secretKey, $userKey, $tStamp);
            } catch (\Throwable $e) {}
          }
          $this->db('mlite_antrian_referensi_batal')->save([
            'tanggal_batal' => date('Y-m-d'),
            'nomor_referensi' => $ref['nomor_referensi'] ?? '-',
            'kodebooking' => $ref['kodebooking'],
            'keterangan' => 'Dibatalkan oleh petugas di SIMRS Rawat Jalan'
          ]);
          $this->db('mlite_antrian_referensi')->where('kodebooking', $ref['kodebooking'])->delete();
        }
      }

      $this->db('booking_registrasi')->where('kd_dokter', $kd_dokter)->where('no_rkm_medis', $no_rkm_medis)->where('tanggal_periksa', $tanggal_periksa)->where('status', 'Belum')->delete();
      $this->db('skdp_bpjs')->where('kd_dokter', $kd_dokter)->where('no_rkm_medis', $no_rkm_medis)->where('tanggal_datang', $tanggal_periksa)->where('status', 'Menunggu')->delete();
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

    public function getJadwal()
    {
        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');
        $this->_addHeaderFiles();
        $rows = $this->db('jadwal')
            ->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')
            ->asc('dokter.nm_dokter')
            ->asc('jadwal.hari_kerja')
            ->asc('jadwal.jam_mulai')
            ->toArray();
        $this->assign['jadwal'] = [];
        foreach ($rows as $row) {
            $row['delURL'] = url([ADMIN, 'rawat_jalan', 'jadwaldel', $row['kd_dokter'], $row['hari_kerja'], rawurlencode($row['jam_mulai'])]);
            $row['editURL'] = url([ADMIN, 'rawat_jalan', 'jadwaledit', $row['kd_dokter'], $row['hari_kerja'], rawurlencode($row['jam_mulai'])]);
            $this->assign['jadwal'][] = $row;
        }

        return $this->draw('jadwal.html', ['pendaftaran' => htmlspecialchars_array($this->assign)]);
    }

    public function getJadwalDel($kd_dokter, $hari_kerja, $jam_mulai = null)
    {
        $q = $this->db('jadwal')->where('kd_dokter', $kd_dokter)->where('hari_kerja', $hari_kerja);
        if ($jam_mulai) {
            $q->where('jam_mulai', urldecode($jam_mulai));
        }
        if ($pendaftaran = $q->oneArray()) {
            $del = $this->db('jadwal')->where('kd_dokter', $kd_dokter)->where('hari_kerja', $hari_kerja);
            if ($jam_mulai) {
                $del->where('jam_mulai', urldecode($jam_mulai));
            }
            if ($del->delete()) {
                $this->notify('success', 'Jadwal dokter berhasil dihapus');
            } else {
                $this->notify('failure', 'Gagal menghapus jadwal dokter');
            }
        }
        redirect(url([ADMIN, 'rawat_jalan', 'jadwal']));
    }

    public function getJadwalAdd()
    {
        $this->core->addCSS(url('assets/css/jquery-ui.css'));
        $this->core->addCSS(url('assets/css/jquery.timepicker.css'));

        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_STRING);
        } else {
            $this->assign['form'] = [
              'kd_dokter' => '',
              'hari_kerja' => 'SENIN',
              'jam_mulai' => '08:00:00',
              'jam_selesai' => '12:00:00',
              'kd_poli' => '',
              'kuota' => '25'
            ];
        }
        $this->assign['title'] = 'Tambah Jadwal Dokter';
        $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->asc('nm_dokter')->toArray();
        $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->asc('nm_poli')->toArray();
        $this->assign['hari_kerja'] = $this->core->getEnum('jadwal', 'hari_kerja');
        $this->assign['postUrl'] = url([ADMIN, 'rawat_jalan', 'jadwalsave']);
        return $this->draw('jadwal.form.html', ['pendaftaran' => htmlspecialchars_array($this->assign)]);
    }

    public function getJadwalEdit($id, $hari_kerja, $jam_mulai = null)
    {
        $this->core->addCSS(url('assets/css/jquery-ui.css'));
        $this->core->addCSS(url('assets/css/jquery.timepicker.css'));

        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');
        $this->_addHeaderFiles();
        $q = $this->db('jadwal')->where('kd_dokter', $id)->where('hari_kerja', $hari_kerja);
        if ($jam_mulai) {
            $q->where('jam_mulai', urldecode($jam_mulai));
        }
        $row = $q->oneArray();
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['title'] = 'Edit Jadwal Dokter';
            $this->assign['hari_kerja'] = $this->core->getEnum('jadwal', 'hari_kerja');
            $this->assign['dokter'] = $this->db('dokter')->asc('nm_dokter')->toArray();
            $this->assign['poliklinik'] = $this->db('poliklinik')->asc('nm_poli')->toArray();

            $this->assign['postUrl'] = url([ADMIN, 'rawat_jalan', 'jadwalsave', $row['kd_dokter'], $row['hari_kerja'], rawurlencode($row['jam_mulai'])]);
            return $this->draw('jadwal.form.html', ['pendaftaran' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'rawat_jalan', 'jadwal']));
        }
    }

    public function postJadwalSave($id = null, $hari_kerja = null, $jam_mulai = null)
    {
        $location = url([ADMIN, 'rawat_jalan', 'jadwal']);

        if (checkEmptyFields(['kd_dokter', 'hari_kerja', 'kd_poli'], $_POST)) {
            $this->notify('failure', 'Mohon lengkapi dokter, hari kerja, dan poliklinik!');
            $redirectUrl = $id ? url([ADMIN, 'rawat_jalan', 'jadwaledit', $id, $hari_kerja]) : url([ADMIN, 'rawat_jalan', 'jadwaladd']);
            redirect($redirectUrl, $_POST);
        }

        unset($_POST['save']);
        if (empty($_POST['kuota'])) {
            $_POST['kuota'] = 0;
        }

        if (!$id) {    // new
            $query = $this->db('jadwal')->save($_POST);
        } else {        // edit
            $q = $this->db('jadwal')->where('kd_dokter', $id)->where('hari_kerja', $hari_kerja);
            if ($jam_mulai) {
                $q->where('jam_mulai', urldecode($jam_mulai));
            }
            $query = $q->save($_POST);
        }

        if ($query) {
            $this->notify('success', 'Jadwal dokter berhasil disimpan');
        } else {
            $this->notify('failure', 'Gagal menyimpan jadwal dokter');
        }

        redirect($location);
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
      if($stts == 'Berkas Dikirim') {
          if(!$cek) {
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
          }
      } else if ($stts == 'Berkas Diterima') {
          if(!$cek) {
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
      } else {
          $allowed_stts = ['Belum', 'Sudah', 'Batal', 'Berkas Diterima', 'Dirujuk', 'Meninggal', 'Dirawat', 'Pulang Paksa'];
          if (in_array($stts, $allowed_stts)) {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => $stts]);
            if ($stts === 'Batal' && !empty($rm)) {
              // Sinkronkan pembatalan ke booking_registrasi dan antrean BPJS jika ada
              $this->db('booking_registrasi')
                ->where('no_rkm_medis', $rm)
                ->where('tanggal_periksa', $tgl_reg)
                ->where('status', '!=', 'Batal')
                ->save(['status' => 'Batal']);

              $refBatal = $this->db('mlite_antrian_referensi')
                ->where('no_rkm_medis', $rm)
                ->where('tanggal_periksa', $tgl_reg)
                ->oneArray();
              if ($refBatal && !empty($refBatal['kodebooking'])) {
                $bpjsUrl = $this->settings->get('jkn_mobile.BpjsAntrianUrl');
                $consId = $this->settings->get('jkn_mobile.BpjsConsID');
                $secretKey = $this->settings->get('jkn_mobile.BpjsSecretKey');
                $userKey = $this->settings->get('jkn_mobile.BpjsUserKey');
                if (!empty($bpjsUrl) && !empty($consId) && !empty($secretKey)) {
                  $origTzB = date_default_timezone_get();
                  date_default_timezone_set('UTC');
                  $tStampB = strval(time() - strtotime("1970-01-01 00:00:00"));
                  $payloadB = json_encode([
                    'kodebooking' => $refBatal['kodebooking'],
                    'keterangan'  => 'Dibatalkan oleh petugas di Rawat Jalan'
                  ]);
                  try {
                    \Plugins\JKN_Mobile\BpjsService::post($bpjsUrl . 'antrean/batal', $payloadB, $consId, $secretKey, $userKey, $tStampB);
                  } catch (\Throwable $e) {
                  }
                  date_default_timezone_set($origTzB);
                }
                $this->db('mlite_antrian_referensi')
                  ->where('kodebooking', $refBatal['kodebooking'])
                  ->save(['status_kirim' => 'Batal', 'keterangan' => 'Dibatalkan di Rawat Jalan']);
              }
            }
          }
      }
      exit();
    }

    public function postStatusLanjut()
    {
      $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
        'status_lanjut' => $_POST['status_lanjut']
      ]);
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
      $now_ms = time() * 1000;

      if (!empty($no_rawat)) {
        $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
        if ($reg) {
          $tgl = $reg['tgl_registrasi'];
          if ($reg['stts'] == 'Belum') {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save(['stts' => 'Berkas Diterima']);
          }
        }
      }

      // Update state panggilan untuk Display TV Poliklinik (Auto-create jika belum ada di database server)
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

          // Catat Task ID 4 (Mulai pelayanan poli) sesuai waktu panggilan riil
          $t4 = $this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kb)->where('taskid', '4')->oneArray();
          if (!$t4) {
            $this->db('mlite_antrian_referensi_taskid')->save([
              'tanggal_periksa' => $tgl,
              'nomor_referensi' => $kb,
              'taskid' => 4,
              'waktu' => $now_ms,
              'status' => 'Belum',
              'keterangan' => 'Mulai pelayanan poli ' . $nm_poli
            ]);
          }
        }
      }

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 'success',
        'message' => 'Pasien ' . $nm_pasien . ' (No. ' . $no_reg . ') berhasil dipanggil ke ' . $nm_poli,
        'panggil_time' => $now_time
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

    public function anyPasien()
    {
      if(isset($_POST['cari'])) {
        $pasien = $this->db('pasien')
          ->like('no_rkm_medis', '%'.htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
          ->orLike('nm_pasien', '%'.htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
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
        ->where('no_rawat', $_GET['no_rawat'])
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
        'rawat_jl_dr'       => 'Tindakan Dokter Rawat Jalan',
        'rawat_jl_pr'       => 'Tindakan Paramedis Rawat Jalan',
        'rawat_jl_drpr'     => 'Tindakan Dokter & Paramedis Rawat Jalan',
        'rawat_inap_dr'     => 'Tindakan Dokter Rawat Inap',
        'rawat_inap_pr'     => 'Tindakan Paramedis Rawat Inap',
        'rawat_inap_drpr'   => 'Tindakan Dokter & Paramedis Rawat Inap',
        'resep_obat'        => 'Resep Obat',
        'resep_pulang'      => 'Resep Pulang',
        'obat_racikan'      => 'Obat Racikan',
        'operasi'           => 'Data Operasi',
        'periksa_lab'       => 'Pemeriksaan Laboratorium',
        'periksa_radiologi' => 'Pemeriksaan Radiologi',
        'permintaan_lab'    => 'Permintaan Laboratorium',
        'tambahan_biaya'    => 'Tambahan Biaya',
        'bridging_sep'      => 'SEP / Bridging BPJS',
        'nota_inap'         => 'Nota Rawat Inap',
        'nota_jalan'        => 'Nota Rawat Jalan',
      ];

      $blocked = [];
      $pdo = $this->db()->pdo();
      foreach ($checkTables as $table => $label) {
        try {
          $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE no_rawat = ?");
          $stmt->execute([$no_rawat]);
          $count = (int)$stmt->fetchColumn();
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
          'status'  => 'blocked',
          'message' => 'Data kunjungan ini tidak dapat dihapus karena masih memiliki data terkait',
          'data'    => $blocked,
        ]);
        exit();
      }

      // Tidak ada data terkait — aman untuk dihapus
      try {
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
      if($_POST['kat'] == 'tindakan') {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        if($_POST['provider'] == 'rawat_jl_dr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {          
            $biaya_input = isset($_POST['biaya']) ? ($_POST['biaya'] === '' ? 0 : $_POST['biaya']) : false;
            $is_override = ($biaya_input !== false && $biaya_input != $jns_perawatan['total_byrdr']);
            $this->db('rawat_jl_dr')->save([
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
              'kd_jenis_prw' => $_POST['kd_jenis_prw'],
              'kd_dokter' => $_POST['kode_provider'],
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam_rawat' => date('H:i:s', strtotime($_POST['jam_rawat']. ' +'.$i.'0 seconds')),
              'material' => $is_override ? 0 : $jns_perawatan['material'],
              'bhp' => $is_override ? 0 : $jns_perawatan['bhp'],
              'tarif_tindakandr' => $is_override ? $biaya_input : $jns_perawatan['tarif_tindakandr'],
              'kso' => $is_override ? 0 : $jns_perawatan['kso'],
              'menejemen' => $is_override ? 0 : $jns_perawatan['menejemen'],
              'biaya_rawat' => $is_override ? $biaya_input : $jns_perawatan['total_byrdr'],
              'stts_bayar' => 'Belum'
            ]);
          }
        }
        if($_POST['provider'] == 'rawat_jl_pr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {          
            $biaya_input = isset($_POST['biaya']) ? ($_POST['biaya'] === '' ? 0 : $_POST['biaya']) : false;
            $is_override = ($biaya_input !== false && $biaya_input != $jns_perawatan['total_byrpr']);
            $this->db('rawat_jl_pr')->save([
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
              'kd_jenis_prw' => $_POST['kd_jenis_prw'],
              'nip' => $_POST['kode_provider2'],
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam_rawat' => date('H:i:s', strtotime($_POST['jam_rawat']. ' +'.$i.'0 seconds')),
              'material' => $is_override ? 0 : $jns_perawatan['material'],
              'bhp' => $is_override ? 0 : $jns_perawatan['bhp'],
              'tarif_tindakanpr' => $is_override ? $biaya_input : $jns_perawatan['tarif_tindakanpr'],
              'kso' => $is_override ? 0 : $jns_perawatan['kso'],
              'menejemen' => $is_override ? 0 : $jns_perawatan['menejemen'],
              'biaya_rawat' => $is_override ? $biaya_input : $jns_perawatan['total_byrpr'],
              'stts_bayar' => 'Belum'
            ]);
          }
        }
        if($_POST['provider'] == 'rawat_jl_drpr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {          
            $biaya_input = isset($_POST['biaya']) ? ($_POST['biaya'] === '' ? 0 : $_POST['biaya']) : false;
            $is_override = ($biaya_input !== false && $biaya_input != $jns_perawatan['total_byrdrpr']);
            $this->db('rawat_jl_drpr')->save([
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
              'kd_jenis_prw' => $_POST['kd_jenis_prw'],
              'kd_dokter' => $_POST['kode_provider'],
              'nip' => $_POST['kode_provider2'],
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam_rawat' => date('H:i:s', strtotime($_POST['jam_rawat']. ' +'.$i.'0 seconds')),
              'material' => $is_override ? 0 : $jns_perawatan['material'],
              'bhp' => $is_override ? 0 : $jns_perawatan['bhp'],
              'tarif_tindakandr' => $is_override ? 0 : $jns_perawatan['tarif_tindakandr'],
              'tarif_tindakanpr' => $is_override ? $biaya_input : $jns_perawatan['tarif_tindakanpr'],
              'kso' => $is_override ? 0 : $jns_perawatan['kso'],
              'menejemen' => $is_override ? 0 : $jns_perawatan['menejemen'],
              'biaya_rawat' => $is_override ? $biaya_input : $jns_perawatan['total_byrdrpr'],
              'stts_bayar' => 'Belum'
            ]);
          }
        }
      }
      exit();
    }

    public function postHapusDetail()
    {
      if($_POST['provider'] == 'rawat_jl_dr') {
        $this->db('rawat_jl_dr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
      }
      if($_POST['provider'] == 'rawat_jl_pr') {
        $this->db('rawat_jl_pr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
      }
      if($_POST['provider'] == 'rawat_jl_drpr') {
        $this->db('rawat_jl_drpr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
      }
      exit();
    }

    public function postHapusSemuaDetail()
    {
      if ($this->core->getUserInfo('role') != 'admin') {
          exit();
      }

      if(isset($_POST['no_rawat']) && !empty($_POST['no_rawat'])) {
        $this->db('rawat_jl_dr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->delete();
        
        $this->db('rawat_jl_pr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->delete();
        
        $this->db('rawat_jl_drpr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->delete();
      }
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
            echo json_encode(['status' => 'error', 'message' => 'Data kunjungan tidak ditemukan']);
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

        $pdo->beginTransaction();
        try {
            $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
            $pendingOverride = null;
            $perDokter = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');
            $newNoReg = (string)($reg['no_reg'] ?? '');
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
                    'sumber'          => 'Ubah Dokter Rawat Jalan',
                    'username'        => (string)$this->core->getUserInfo('username', null, true),
                    'nama_user'       => (string)$this->core->getUserInfo('fullname', null, true),
                ]);
            }
            $msg = 'Dokter berhasil diubah';
            if ($reg && isset($regSave['no_reg'])) {
                $dispNoReg = KuotaDokterService::formatNomorAntrean($pdo, (string)($reg['kd_poli'] ?? ''), (string)$regSave['no_reg']);
                $msg .= ' (No. Antrean diperbarui menjadi ' . $dispNoReg . ')';
            }
            echo json_encode(['status' => 'success', 'message' => $msg]);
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

      if($rows_rawat_jl_dr) {
        foreach ($rows_rawat_jl_dr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'rawat_jl_dr';
          $rawat_jl_dr[] = $row;
        }
      }

      if($rows_rawat_jl_pr) {
        foreach ($rows_rawat_jl_pr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'rawat_jl_pr';
          $rawat_jl_pr[] = $row;
        }
      }

      if($rows_rawat_jl_drpr) {
        foreach ($rows_rawat_jl_drpr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'rawat_jl_drpr';
          $rawat_jl_drpr[] = $row;
        }
      }

      $is_admin = $this->core->getUserInfo('role') == 'admin';
      echo $this->draw('rincian.html', ['is_admin' => $is_admin, 'rawat_jl_dr' => htmlspecialchars_array($rawat_jl_dr), 'rawat_jl_pr' => htmlspecialchars_array($rawat_jl_pr), 'rawat_jl_drpr' => htmlspecialchars_array($rawat_jl_drpr), 'jumlah_total' => $jumlah_total, 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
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

      $rows = \Systems\Lib\SoapRevision::fetchSoapRows($this->db()->pdo(), 'pemeriksaan_ralan', $_POST['no_rawat'], true, 'ASC');
      $reg = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $stts_daftar = $reg['stts_daftar'] ?? '-';
      $status_poli_reg = $reg['status_poli'] ?? '-';

      $i = 1;
      $row['nama_petugas'] = '';
      $row['departemen_petugas'] = '';
      $result = [];
      $is_dokter_cache = [];
      $check_dokter = function($nip) use (&$is_dokter_cache) {
          if (!isset($is_dokter_cache[$nip])) {
              $dok = $this->db('dokter')->where('kd_dokter', $nip)->oneArray();
              $is_dokter_cache[$nip] = !empty($dok);
          }
          return $is_dokter_cache[$nip];
      };

      foreach ($rows as $row) {
        $row['nomor'] = $i++;
        $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
        $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));
        $row['stts_daftar'] = $stts_daftar;
        $row['kasus_poli'] = !empty($row['kasus_poli']) ? $row['kasus_poli'] : $status_poli_reg;
        $row['status_poli'] = $row['kasus_poli'];
        $row['is_dokter'] = $check_dokter($row['nip']);
        
        $ref_id = str_replace('/','',$row['no_rawat']) . str_replace('-','',$row['tgl_perawatan']) . str_replace(':','',$row['jam_rawat']);
        $row['sign_ref_id'] = $ref_id;
        try {
            $sig = $this->db('mlite_esignatures')->where('ref_type', 'soap_ralan')->where('ref_id', $ref_id)->desc('id')->oneArray();
            if ($sig) {
                $row['is_signed'] = true;
                $row['signature_hash'] = $sig['signature_hash'];
                $instansiSoap = (string)($this->settings->get('settings.nama_instansi') ?: 'RSGM Gusti Hasan Aman');
                $row['tte_qr_payload'] = \Systems\Lib\TteQrHelper::buildMetadataPayload($sig, $instansiSoap);
            } else {
                $row['is_signed'] = false;
                $row['tte_qr_payload'] = '';
            }
        } catch (\Throwable $e) {
            // Tabel mlite_esignatures belum ada (modul esignature belum diinstall)
            $row['is_signed'] = false;
            $row['tte_qr_payload'] = '';
        }

        $result[] = $row;
      }

      $result = \Systems\Lib\SoapRevision::enrichRows($this->core, 'pemeriksaan_ralan', $result);
      $void_count = count(array_filter($result, function($r) { return !empty($r['is_voided']); }));

      $result_ranap = [];

      $rows_ranap = \Systems\Lib\SoapRevision::fetchSoapRows($this->db()->pdo(), 'pemeriksaan_ranap', $_POST['no_rawat'], true, 'ASC');
      foreach ($rows_ranap as $row) {
        $row['nomor'] = $i++;
        $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
        $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));

        $ref_id = str_replace('/','',$row['no_rawat']) . str_replace('-','',$row['tgl_perawatan']) . str_replace(':','',$row['jam_rawat']);
        $row['sign_ref_id'] = $ref_id;
        try {
            $sig = $this->db('mlite_esignatures')->where('ref_type', 'soap_ranap')->where('ref_id', $ref_id)->desc('id')->oneArray();
            if ($sig) {
                $row['is_signed'] = true;
                $row['signature_hash'] = $sig['signature_hash'];
                $instansiSoap = (string)($this->settings->get('settings.nama_instansi') ?: 'RSGM Gusti Hasan Aman');
                $row['tte_qr_payload'] = \Systems\Lib\TteQrHelper::buildMetadataPayload($sig, $instansiSoap);
            } else {
                $row['is_signed'] = false;
                $row['tte_qr_payload'] = '';
            }
        } catch (\Throwable $e) {
            // Tabel mlite_esignatures belum ada (modul esignature belum diinstall)
            $row['is_signed'] = false;
            $row['tte_qr_payload'] = '';
        }

        $result_ranap[] = $row;
      }

      $result_ranap = \Systems\Lib\SoapRevision::enrichRows($this->core, 'pemeriksaan_ranap', $result_ranap);
      $void_ranap_count = count(array_filter($result_ranap, function($r) { return !empty($r['is_voided']); }));

      $foto_klinis_data = $this->_getFotoKlinisGrouped((string)($_POST['no_rawat'] ?? ''));

      echo $this->draw('soap.html', [
        'no_rawat' => htmlspecialchars((string)($_POST['no_rawat'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'pemeriksaan' => htmlspecialchars_array($result),
        'pemeriksaan_ranap' => htmlspecialchars_array($result_ranap),
        'void_count' => $void_count,
        'void_ranap_count' => $void_ranap_count,
        'diagnosa' => htmlspecialchars_array($diagnosa),
        'prosedur' => htmlspecialchars_array($prosedur),
        'foto_klinis' => $foto_klinis_data,
        'admin_mode' => $this->settings->get('settings.admin_mode'),
        'current_user' => $this->core->getUserInfo('username')
      ]);
      exit();
    }

    public function anySoapHistory()
    {
      \Systems\Lib\SoapRevision::outputHistoryJson($this->core);
    }

    public function apiSaveSOAP()
    {
        $username = $this->core->checkAuth('POST');

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $required = ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'suhu_tubuh', 'tensi', 'nadi', 'respirasi', 'tinggi', 'berat', 'gcs', 'keluhan', 'pemeriksaan', 'alergi', 'lingkar_perut', 'rtl', 'penilaian', 'instruksi', 'evaluasi', 'nip'];
        
        foreach($required as $field) {
            if(!isset($input[$field])) {
                return ['status' => 'error', 'message' => 'Field '.$field.' missing'];
            }
        }

        try {
            if(!$this->db('pemeriksaan_ralan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tgl_perawatan', $input['tgl_perawatan'])
                ->where('jam_rawat', $input['jam_rawat'])
                ->where('nip', $input['nip'])
                ->oneArray()) {

                if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
                    return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
                }
            } else {

                if (!$this->core->checkPermission($username, 'can_update', 'rawat_jalan')) {
                    return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
                }
            }
            $res = \Systems\Lib\SoapRevision::saveSoap($this->core, 'rawat_jalan', 'pemeriksaan_ralan', $input, [
                'actor_username' => $username,
            ]);
            return $res;
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiDeleteSOAP()
    {
        $username = $this->core->checkAuth('DELETE');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_REQUEST;

        if(empty($input['no_rawat']) || empty($input['tgl_perawatan']) || empty($input['jam_rawat'])) {
            return ['status' => 'error', 'message' => 'Parameters incomplete'];
        }

        try {
            $reason = trim((string)($input['void_reason'] ?? $input['reason'] ?? ''));
            return \Systems\Lib\SoapRevision::voidSoap(
                $this->core,
                'rawat_jalan',
                'pemeriksaan_ralan',
                $input['no_rawat'],
                $input['tgl_perawatan'],
                $input['jam_rawat'],
                $reason,
                $username
            );
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function postSaveSOAP()
    {
      $_POST['nip'] = $this->core->getUserInfo('username', null, true);

      // Simpan kasus_poli ke tabel pemeriksaan_ralan, dan status_poli ke tabel reg_periksa
      $kasus_poli = 'Lama';
      if(isset($_POST['kasus_poli']) && !empty($_POST['kasus_poli'])) {
          $kasus_poli = $_POST['kasus_poli'];
      } elseif(isset($_POST['status_poli']) && !empty($_POST['status_poli'])) {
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
      if(isset($_POST['stts_daftar'])) {
          $stts_daftar = $_POST['stts_daftar'];
          unset($_POST['stts_daftar']);
      }

      $res = \Systems\Lib\SoapRevision::saveSoap($this->core, 'rawat_jalan', 'pemeriksaan_ralan', $_POST);

      if ($res['status'] === 'success') {
          $save_reg = [];
          if($status_poli != '') $save_reg['status_poli'] = $status_poli;
          if($stts_daftar != '') $save_reg['stts_daftar'] = $stts_daftar;
          if(!empty($save_reg)) {
              $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save($save_reg);
          }
      }

      // Catat Task ID 5 untuk Antrean BPJS (Selesai Pelayanan Poli)
      if ($res['status'] === 'success' && !empty($_POST['no_rawat'])) {
        try {
          $reg_p = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
          if ($reg_p) {
            $antrol = $this->db('mlite_antrian_referensi')->where('tanggal_periksa', $reg_p['tgl_registrasi'])->where('no_rkm_medis', $reg_p['no_rkm_medis'])->oneArray();
            if ($antrol && !empty($antrol['kodebooking'])) {
              $kb = $antrol['kodebooking'];
              $t5 = $this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kb)->where('taskid', '5')->oneArray();
              if (!$t5) {
                $this->db('mlite_antrian_referensi_taskid')->save([
                  'tanggal_periksa' => $reg_p['tgl_registrasi'],
                  'nomor_referensi' => $kb,
                  'taskid' => 5,
                  'waktu' => time() * 1000,
                  'status' => 'Belum',
                  'keterangan' => 'Selesai pelayanan dokter poli'
                ]);
              }
            }
          }
        } catch (\Throwable $e) {
          // Jangan ganggu respons JSON SOAP jika pencatatan Task ID BPJS terkendala
        }
      }

      header('Content-Type: application/json; charset=utf-8');
      echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      exit();
    }

    public function postHapusSOAP()
    {
      $reason = trim((string)($_POST['void_reason'] ?? $_POST['reason'] ?? ''));
      $res = \Systems\Lib\SoapRevision::voidSoap(
          $this->core,
          'rawat_jalan',
          'pemeriksaan_ralan',
          $_POST['no_rawat'] ?? '',
          $_POST['tgl_perawatan'] ?? '',
          $_POST['jam_rawat'] ?? '',
          $reason
      );
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      exit();
    }

    public function postAutofillpemeriksaan()
    {
      $no_rawat = $_POST['no_rawat'];
      $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();

      if (empty($reg)) {
        header('Content-Type: application/json');
        echo json_encode([]);
        exit();
      }

      $no_rkm_medis = $reg['no_rkm_medis'];
      $status_poli = $reg['status_poli'];
      $data = [];

      $source = 'none';
      $source_info = '';

      $mapPemeriksaan = function ($row) {
        return [
          'tensi' => $row['tensi'] ?? '',
          'suhu_tubuh' => $row['suhu_tubuh'] ?? '',
          'nadi' => $row['nadi'] ?? '',
          'respirasi' => $row['respirasi'] ?? '',
          'tinggi' => $row['tinggi'] ?? '',
          'berat' => $row['berat'] ?? '',
          'kesadaran' => $row['kesadaran'] ?? '',
          'spo2' => $row['spo2'] ?? '',
          'gcs' => $row['gcs'] ?? '',
          'alergi' => $row['alergi'] ?? '',
          'lingkar_perut' => $row['lingkar_perut'] ?? '-',
          'keluhan' => $row['keluhan'] ?? '',
          'pemeriksaan' => $row['pemeriksaan'] ?? '',
          'penilaian' => $row['penilaian'] ?? '',
          'rtl' => $row['rtl'] ?? ''
        ];
      };

      $namaPegawai = function ($nip) {
        if (empty($nip)) return '';
        return $this->core->getPegawaiInfo('nama', $nip) ?: '';
      };

      // 1. Sudah ada record untuk no_rawat saat ini -> ambil record terbaru milik no_rawat itu
      $role = $this->core->getUserInfo('role');
      $is_dokter = function($nip) {
          $dok = $this->db('dokter')->where('kd_dokter', $nip)->oneArray();
          return !empty($dok);
      };

      $all_current = $this->db('pemeriksaan_ralan')
        ->where('no_rawat', $no_rawat)
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();

      $current = null;
      foreach ($all_current as $c) {
          $creator_is_dokter = $is_dokter($c['nip']);
          if ($role == 'medis' && $creator_is_dokter) {
              $current = $c;
              break;
          } elseif ($role == 'paramedis' && !$creator_is_dokter) {
              $current = $c;
              break;
          } elseif ($role == 'admin') {
              $current = $c;
              break;
          }
      }
      if (empty($current) && !empty($all_current)) {
          $current = $all_current[0];
      }

      if (!empty($current)) {
        $data = $mapPemeriksaan($current);
        $source = 'today';
        $tgl = date('d/m/Y', strtotime($current['tgl_perawatan']));
        $jam = $current['jam_rawat'] ?? '';
        $nama = $namaPegawai($current['nip'] ?? '');
        $source_info = "Data diambil dari pemeriksaan hari ini (" . trim($tgl . ' ' . $jam) . ")";
        if (!empty($nama)) {
          $source_info .= " oleh " . $nama;
        }
      } else {
        // 1B. Belum ada record pada no_rawat ini -> cek pemeriksaan hari ini dari no_rawat lain (terutama Oral Diagnosa OD/ODI)
        // Berlaku untuk pasien Baru maupun Lama karena alur OD sekarang membuat no_rawat terpisah untuk poli tujuan.
        $tglRegVisit = !empty($reg['tgl_registrasi']) ? (string)$reg['tgl_registrasi'] : date('Y-m-d');
        $todayOther = null;
        try {
          $sqlTodayOd = "SELECT p.tensi, p.suhu_tubuh, p.nadi, p.respirasi, p.tinggi, p.berat, p.kesadaran, p.spo2, p.gcs, p.alergi, p.lingkar_perut, p.keluhan, p.pemeriksaan, p.penilaian, p.rtl, p.tgl_perawatan, p.jam_rawat, p.no_rawat, p.nip, r.kd_poli
                         FROM pemeriksaan_ralan p
                         INNER JOIN reg_periksa r ON p.no_rawat = r.no_rawat
                         WHERE r.no_rkm_medis = ?
                           AND p.no_rawat != ?
                           AND (r.tgl_registrasi = ? OR p.tgl_perawatan = ?)
                         ORDER BY CASE WHEN r.kd_poli IN ('OD', 'ODI') THEN 0 ELSE 1 END ASC,
                                  p.tgl_perawatan DESC, p.jam_rawat DESC
                         LIMIT 1";
          $stTodayOd = $this->db()->pdo()->prepare($sqlTodayOd);
          $stTodayOd->execute([$no_rkm_medis, $no_rawat, $tglRegVisit, $tglRegVisit]);
          $todayOther = $stTodayOd->fetch(\PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $eTodayOd) {
          $todayOther = null;
        }

        if (!empty($todayOther)) {
          $data = $mapPemeriksaan($todayOther);
          $isFromOd = in_array(strtoupper(trim((string)($todayOther['kd_poli'] ?? ''))), ['OD', 'ODI'], true);
          $source = $isFromOd ? 'today_od' : 'today_other';
          $tgl = date('d/m/Y', strtotime($todayOther['tgl_perawatan']));
          $jam = $todayOther['jam_rawat'] ?? '';
          $nama = $namaPegawai($todayOther['nip'] ?? '');
          $source_info = $isFromOd
            ? ("Data diambil dari pemeriksaan Oral Diagnosa hari ini (" . trim($tgl . ' ' . $jam) . ")")
            : ("Data diambil dari pemeriksaan hari ini (" . trim($tgl . ' ' . $jam) . ")");
          if (!empty($nama)) {
            $source_info .= " oleh " . $nama;
          }
        } elseif ($status_poli == 'Lama') {
          // 2. Belum ada pemeriksaan hari ini -> pasien lama ambil data terakhir dari kunjungan sebelumnya
          $role_condition = "";
          if ($role == 'medis') {
              $role_condition = " AND p.nip IN (SELECT kd_dokter FROM dokter)";
          } elseif ($role == 'paramedis') {
              $role_condition = " AND p.nip NOT IN (SELECT kd_dokter FROM dokter)";
          }

          $sql = "SELECT p.tensi, p.suhu_tubuh, p.nadi, p.respirasi, p.tinggi, p.berat, p.kesadaran, p.spo2, p.gcs, p.alergi, p.lingkar_perut, p.keluhan, p.pemeriksaan, p.penilaian, p.rtl, p.tgl_perawatan, p.jam_rawat, p.no_rawat, p.nip
                  FROM pemeriksaan_ralan p
                  INNER JOIN reg_periksa r ON p.no_rawat = r.no_rawat
                  WHERE r.no_rkm_medis = ? AND p.no_rawat != ?" . $role_condition . "
                  ORDER BY p.tgl_perawatan DESC, p.jam_rawat DESC
                  LIMIT 1";
          $stmt = $this->db()->pdo()->prepare($sql);
          $stmt->execute([$no_rkm_medis, $no_rawat]);
          $last = $stmt->fetch(\PDO::FETCH_ASSOC);

          if (!empty($last)) {
            $data = $mapPemeriksaan($last);
            $source = 'previous';
            $tgl = date('d/m/Y', strtotime($last['tgl_perawatan']));
            $jam = $last['jam_rawat'] ?? '';
            $nama = $namaPegawai($last['nip'] ?? '');
            $source_info = "Data diambil dari perawatan sebelumnya (no rawat: " . $last['no_rawat'] . ", " . trim($tgl . ' ' . $jam) . ")";
            if (!empty($nama)) {
              $source_info .= " oleh " . $nama;
            }
          }
        } else {
          // Pasien baru -> ambil dari assessment (Penilaian Awal Medis Dokter)
          $assessment = $this->db('penilaian_medis_ralan')
            ->where('no_rawat', $no_rawat)
            ->oneArray();

          if (!empty($assessment)) {
            $data = [
              'tensi' => $assessment['td'] ?? '',
              'suhu_tubuh' => $assessment['suhu'] ?? '',
              'nadi' => $assessment['nadi'] ?? '',
              'respirasi' => $assessment['rr'] ?? '',
              'tinggi' => $assessment['tb'] ?? '',
              'berat' => $assessment['bb'] ?? '',
              'kesadaran' => $assessment['kesadaran'] ?? '',
              'spo2' => $assessment['spo'] ?? '',
              'gcs' => $assessment['gcs'] ?? '',
              'alergi' => $assessment['alergi'] ?? '',
              'lingkar_perut' => '-',
              'keluhan' => $assessment['keluhan_utama'] ?? '',
              'pemeriksaan' => $assessment['ket_fisik'] ?? '',
              'penilaian' => $assessment['diagnosis'] ?? '',
              'rtl' => $assessment['tata'] ?? ''
            ];
            $source = 'assessment';
            $source_info = "Data diambil dari Penilaian Awal Medis Dokter";
          }
        }
      }

      $data['stts_daftar'] = $reg['stts_daftar'] ?? 'Lama';
      $data['kasus_poli'] = $reg['status_poli'] ?? 'Lama';
      $data['status_poli'] = $data['kasus_poli'];
      $data['source'] = $source;
      $data['source_info'] = $source_info;

      header('Content-Type: application/json');
      echo json_encode($data);
      exit();
    }

    public function anyLayanan()
    {
      $poliklinik = $this->db('poliklinik')->select('kd_poli')->where('status', '1')->toArray();
      $poliklinik = implode(",", array_column($poliklinik, 'kd_poli'));
      $poliklinik = explode(',', $poliklinik);
      if($this->core->getUserInfo('role', null, true) != 'admin') {
        $poliklinik = explode(',', $this->core->getUserInfo('cap', null, true));
      }
      $layanan = $this->db('jns_perawatan')
        ->where('status', '1')
        ->like('nm_perawatan', '%'.$_POST['layanan'].'%')
        ->in('kd_poli', $poliklinik)
        ->limit(10)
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

    public function anyBerkasDigital()
    {
      $berkas_digital = $this->db('berkas_digital_perawatan')->where('no_rawat', $_POST['no_rawat'])->toArray();
      echo $this->draw('berkasdigital.html', ['berkas_digital' => htmlspecialchars_array($berkas_digital)]);
      exit();
    }

    public function postSaveBerkasDigital()
    {

      if(MULTI_APP) {

        $curl = curl_init();
        $filePath = isset($_FILES['file']['tmp_name']) ? $_FILES['file']['tmp_name'] : '';
        if (empty($filePath) || !file_exists($filePath)) {
          echo 'Gagal menambahkan gambar: berkas tidak ditemukan';
          exit();
        }

        curl_setopt_array($curl, array(
          CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'kode' => $_POST['kode']),
          CURLOPT_HTTPHEADER => array(),
        ));

        $response = curl_exec($curl);

        curl_close($curl);
        $json = is_string($response) ? json_decode($response, true) : null;
        if(is_array($json) && isset($json['status']) && $json['status'] == 'Success' && isset($json['msg'])) {
          echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
        } else {
          echo 'Gagal menambahkan gambar';
        }

      } else {      
        $dir    = $this->_uploads;
        $cntr   = 0;

        $image = $_FILES['file']['tmp_name'];
        $img = new \Systems\Lib\Image();
        $id = convertNorawat($_POST['no_rawat']);
        if ($img->load($image)) {
            $imgName = time().$cntr++;
            $imgPath = $dir.'/'.$id.'_'.$imgName.'.'.$img->getInfos('type');
            $lokasi_file = 'pages/upload/'.$id.'_'.$imgName.'.'.$img->getInfos('type');
            $img->save($imgPath);
            $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
            if($query) {
              echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$lokasi_file.'" width="150" />';
            }
        }
      }
      exit();

    }

    public function postProviderList()
    {

      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('dokter')->like('nm_dokter', $key)->where('status', '1')->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.$row["kd_dokter"].': '.$row["nm_dokter"].'</li>';
          }
        }
        echo $output;
      }

      exit();

    }

    public function postProviderList2()
    {

      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('petugas')->like('nama', $key)->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.$row["nip"].': '.$row["nama"].'</li>';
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
      echo $this->setNoRawat($tgl_registrasi);
      exit();
    }

    public function postMaxAntrian()
    {
      if(!empty($_POST['tgl_registrasi'])) {
        $tgl_registrasi = trim((string)$_POST['tgl_registrasi']);
      } else {
        $tgl_registrasi = date('Y-m-d');
      }

      $kd_poli = trim((string)($_POST['kd_poli'] ?? ''));
      $kd_dokter = trim((string)($_POST['kd_dokter'] ?? ''));
      $no_rkm_medis = trim((string)($_POST['no_rkm_medis'] ?? ''));
      $perDokter = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');

      // Form pendaftaran loket SIMRS Rawat Jalan bebas dari blokir kuota dokter
      // agar petugas leluasa menginput kunjungan pemeriksaan tanpa mengirim ke BPJS.
      $reservedNoReg = ($no_rkm_medis !== '' && $no_rkm_medis !== '-')
        ? KuotaDokterService::resolveExistingPatientNoReg($this->db()->pdo(), $kd_dokter, $kd_poli, $tgl_registrasi, $no_rkm_medis, $perDokter)
        : null;
      $_next_no_reg = $reservedNoReg ?: KuotaDokterService::nextNoRegTerpadu($this->db()->pdo(), $kd_dokter, $kd_poli, $tgl_registrasi, $perDokter);

      echo $_next_no_reg;
      exit();
    }

    public function anyMonitorKuota()
    {
      $this->_addHeaderFiles();
      $start = trim((string)($_REQUEST['start'] ?? date('Y-m-d')));
      $end   = trim((string)($_REQUEST['end'] ?? date('Y-m-d', strtotime('+30 days'))));
      $pdo   = $this->db()->pdo();
      $overKuota = KuotaDokterService::getDaftarOverKuota($pdo, $start, $end, true);
      $overrideLogs = KuotaDokterService::getOverrideLogs($pdo, 100);
      return $this->draw('monitor.kuota.html', [
        'start'         => htmlspecialchars($start, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'end'           => htmlspecialchars($end, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'over_kuota'    => htmlspecialchars_array($overKuota),
        'override_logs' => htmlspecialchars_array($overrideLogs),
      ]);
    }

    public function getOverKuota()
    {
      header('Content-Type: application/json');
      $start = trim((string)($_GET['start'] ?? date('Y-m-d')));
      $end   = trim((string)($_GET['end'] ?? date('Y-m-d', strtotime('+30 days'))));
      $rows  = KuotaDokterService::getDaftarOverKuota($this->db()->pdo(), $start, $end);
      echo json_encode(['status' => 'success', 'start' => $start, 'end' => $end, 'data' => $rows]);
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

    public function getPasienInfo($field, $no_rkm_medis)
    {
        $row = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        return $row[$field];
    }

    public function getRegPeriksaInfo($field, $no_rawat)
    {
        $row = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
        return $row[$field];
    }

    public function setNoRawat($date = null)
    {
        $ts = $date ? strtotime((string)$date) : false;
        $dateNorm = ($ts !== false) ? date('Y-m-d', $ts) : date('Y-m-d');
        $prefix = str_replace('-', '/', $dateNorm) . '/';
        $maxNum = 0;
        $pdo = $this->db()->pdo();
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

    public function postCetak()
    {
        $this->db()->pdo()->exec("DELETE FROM mlite_temporary");

        $cari      = $_POST['cari'];
        $tgl_awal  = $_POST['tgl_awal'];
        $tgl_akhir = $_POST['tgl_akhir'];
        $igd       = $this->settings->get('settings.igd');

        $this->db()->pdo()->exec("
            INSERT INTO mlite_temporary (
              `temp1`,
              `temp2`,
              `temp3`,
              `temp4`,
              `temp5`,
              `temp6`,
              `temp7`,
              `temp8`,
              `temp9`,
              `temp10`,
              `temp11`,
              `temp12`,
              `temp13`,
              `temp14`,
              `temp15`,
              `temp16`,
              `temp17`,
              `temp18`,
              `temp19`
            )
            SELECT *
            FROM reg_periksa
            WHERE kd_poli <> '$igd'
            AND tgl_registrasi BETWEEN '$tgl_awal' AND '$tgl_akhir'
        ");

        exit;
    }


    public function getCetakPdf()
    {
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'orientation' => 'L'
        ]);

        $mpdf->SetHTMLHeader($this->core->setPrintHeader());
        $mpdf->SetHTMLFooter($this->core->setPrintFooter());

        // ambil data
        $cetak = $this->db('mlite_temporary')->toArray();

        // inject ke template
        $this->tpl->set('cetak', $cetak);

        // render template (PATH BENAR)
        $html = $this->draw('cetak.rawat_jalan.html');

        // CSS
        $mpdf->WriteHTML(
            $this->core->setPrintCss(),
            \Mpdf\HTMLParserMode::HEADER_CSS
        );

        // BODY
        $mpdf->WriteHTML(
            $html,
            \Mpdf\HTMLParserMode::HTML_BODY
        );

        $mpdf->Output();
        exit;
    }

    public function getExcel()
    {
      $file = "data.pasien.rawat.jalan.xls";
      $fileTmp = BASE_DIR . '/admin/tmp/cetak.rawat_jalan.html';
      $html = file_exists($fileTmp) ? file_get_contents($fileTmp) : '';
      header("Content-type: application/vnd-ms-excel");
      header("Content-Disposition: attachment; filename=$file");
      echo "<!DOCTYPE html><html><head></head><body>";
      echo $html;
      echo "</body></html>";
      exit();
    }
    
    public function postObatKronis()
    {
      if (isset($_POST['no_rawat']) && $_POST['no_rawat'] !='') {
        $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
        $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $_POST['no_rawat'])->oneArray();
        if(!$bridging_sep) {
          $bridging_sep['no_sep'] = '';
        }
        $this->db('mlite_veronisa')->save([
          'tanggal' => date('Y-m-d'),
          'no_rkm_medis' => $reg_periksa['no_rkm_medis'],
          'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'tgl_registrasi' => $reg_periksa['tgl_registrasi'],
          'nosep' => $bridging_sep['no_sep'],
          'status' => 'Belum',
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      }
      exit();
    }

    public function postKPS()
    {
      if (isset($_POST['no_rawat']) && $_POST['no_rawat'] !='') {
        $this->db('catatan_perawatan')->save([
          'tanggal' => date('Y-m-d'),
          'jam' => date('H:i:s'),
          'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'kd_dokter' => $_POST['kd_dokter'],
          'catatan' => 'KPS'
        ]);
      }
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

    private function resolveDentalInputNoRawat($no_rkm_medis)
    {
      if (!empty($_POST['no_rawat'])) {
        return $_POST['no_rawat'];
      }
      $v = $this->db('reg_periksa')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->where('stts', '!=', 'Batal')
        ->where('tgl_registrasi', '=', date('Y-m-d'))
        ->desc('jam_reg')
        ->limit(1)
        ->oneArray();
      return $v ? $v['no_rawat'] : '';
    }

    public function postOdontogramSave()
    {
      $_POST['id_user']	= $this->core->getUserInfo('id');
      $_POST['tgl_input'] = date('Y-m-d');
      $nr = $this->resolveDentalInputNoRawat($_POST['no_rkm_medis']);
      if ($nr !== '') {
        $_POST['no_rawat'] = $nr;
      }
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

      if(!empty($_POST['id'])) {
        $query = $query->where('id', $_POST['id']);
      } else {
        $_POST['id_user']	= $this->core->getUserInfo('id');
        if(!empty($_POST['pemeriksaan'])) {
          $query = $query->where('pemeriksaan', $_POST['pemeriksaan']);
        }
        if(!empty($_POST['kondisi'])) {
          $query = $query->where('kondisi', $_POST['kondisi']);
        }
        if(!empty($_POST['catatan'])) {
          $query = $query->where('catatan', $_POST['catatan']);
        }
        if(!empty($_POST['tgl_input'])) {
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
      $_POST['id_user']	= $this->core->getUserInfo('id');
      $_POST['tgl_input'] = date('Y-m-d');
      $_POST['debris'] = ($_POST['d_16']+$_POST['d_11']+$_POST['d_26']+$_POST['d_36']+$_POST['d_31']+$_POST['d_46'])/6;
      $_POST['debris'] = ceil($_POST['debris']*100)/100;
      $_POST['calculus'] = ($_POST['c_16']+$_POST['c_11']+$_POST['c_26']+$_POST['c_36']+$_POST['c_31']+$_POST['c_46'])/6;
      $_POST['calculus'] = ceil($_POST['calculus']*100)/100;
      $_POST['nilai'] = $_POST['debris']+$_POST['calculus'];
      if($_POST['nilai'] >= '0' && $_POST['nilai'] <= '1,2') {
        $_POST['kriteria'] = 'Baik';
      } elseif($_POST['nilai'] >= '1,3' && $_POST['nilai'] <= '3') {
        $_POST['kriteria'] = 'Sedang';
      } elseif($_POST['nilai'] > '3') {
        $_POST['kriteria'] = 'Buruk';
      } else {
        $_POST['kriteria'] = '';
      }
      $nr = $this->resolveDentalInputNoRawat($_POST['no_rkm_medis']);
      if ($nr !== '') {
        $_POST['no_rawat'] = $nr;
      }
      $query = $this->db('mlite_ohis')->save($_POST);
      exit();
    }

    public function postOhisDelete()
    {
      $_POST['id_user']	= $this->core->getUserInfo('id');
      $query = $this->db('mlite_ohis')
      ->where('no_rkm_medis', $_POST['no_rkm_medis'])
      ->where('tgl_input', $_POST['tgl_input'])
      ->where('id_user', $_POST['id_user'])
      ->delete();
      exit();
    }

    public function getSepDetail($no_sep)
    {
      $sep = $this->db('bridging_sep')->where('no_sep', $no_sep)->oneArray();
      $this->tpl->set('sep', $this->tpl->noParse_array(htmlspecialchars_array($sep)));

      $potensi_prb = $this->db('bpjs_prb')->where('no_sep', $no_sep)->oneArray();
      $data_sep['potensi_prb'] = $potensi_prb['prb'] ?? null;
      echo $this->draw('sep.detail.html', ['data_sep' => htmlspecialchars_array($data_sep)]);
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.rujukan.html', true);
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.sehat.html', true);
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.sakit.html', true);
        exit();
    }

    public function postSimpanSuratSakit()
    {
      $query = $this->db('mlite_surat_sakit')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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

      if($query) {
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratSehat()
    {
      $query = $this->db('mlite_surat_sehat')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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

      if($query) {
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratRujukan()
    {
      $query = $this->db('mlite_surat_rujukan')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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

      if($query) {
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }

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
  
      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('penyakit')->like('kd_penyakit', $key)->orLike('nm_penyakit', $key)->asc('kd_penyakit')->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.$row["kd_penyakit"].': '.$row["nm_penyakit"].'</li>';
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
  
      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('icd9')->like('kode', $key)->orLike('deskripsi_panjang', $key)->asc('kode')->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.$row["kode"].': '.$row["deskripsi_panjang"].'</li>';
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

    public function getAssessment($no_rawat)
    {
        $no_rawat_reverted = revertNoRawat($no_rawat);
        
        // Cek apakah data assessment sudah ada
        $existing_assessment = $this->db('penilaian_awal_keperawatan_ralan')
            ->where('no_rawat', $no_rawat_reverted)
            ->oneArray();
        
        $penilaian_awal_keperawatan_ralan = null;
        
        if($existing_assessment) {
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
            
            if($pemeriksaan_data) {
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
                if(!empty($penilaian_awal_keperawatan_ralan['bb']) && !empty($penilaian_awal_keperawatan_ralan['tb'])) {
                    $bb = floatval($penilaian_awal_keperawatan_ralan['bb']);
                    $tb = floatval($penilaian_awal_keperawatan_ralan['tb']) / 100; // convert cm to m
                    if($tb > 0) {
                        $bmi = $bb / ($tb * $tb);
                        $penilaian_awal_keperawatan_ralan['bmi'] = number_format($bmi, 2);
                    }
                }
            }
        }
        
        $data_assessment['penilaian_awal_keperawatan_ralan'] = $existing_assessment;
        $data_petugas = $this->db('petugas')->select('nip, nama')->where('status', '1')->toArray();
        echo $this->draw('assesment.html', [
            'reg_periksa' => $this->db('reg_periksa')->where('no_rawat', $no_rawat_reverted)->oneArray(),
            'penilaian_awal_keperawatan_ralan' => htmlspecialchars_array($penilaian_awal_keperawatan_ralan),
            'pasien' => $this->db('pasien')->where('no_rawat', $no_rawat_reverted)->join('reg_periksa','pasien.no_rkm_medis=reg_periksa.no_rkm_medis')->oneArray(),
            'petugas' => $existing_assessment ? $this->db('petugas')->where('no_rawat', $no_rawat_reverted)->join('penilaian_awal_keperawatan_ralan','petugas.nip=penilaian_awal_keperawatan_ralan.nip')->oneArray() : [],
            'data_assessment' => $data_assessment, 
            'petugas_list' => $data_petugas 
        ]);
        exit();
    }

    public function postAssessmentsave()
    {
        // Trim semua input POST untuk menghilangkan whitespace
        foreach($_POST as $key => $value) {
            if(is_string($value)) {
                $_POST[$key] = trim($value);
            }
        }
        
        // Log untuk debugging
        error_log('POST data received: ' . print_r($_POST, true));
        
        // Debug khusus untuk field GCS
        error_log('GCS field debug - isset: ' . (isset($_POST['gcs']) ? 'true' : 'false') . ', value: "' . (isset($_POST['gcs']) ? $_POST['gcs'] : 'NOT_SET') . '"');
        
        // Validasi input required
        $required_fields = ['no_rawat', 'tanggal', 'informasi', 'rr', 'gcs', 'bmi', 'rpk', 'rpo', 'ket_pro', 'ket_psiko', 'ket_tinggal', 'ket_budaya', 'ket_edukasi', 'ket_lapor', 'ket_provokes', 'ket_quality', 'lokasi', 'durasi', 'ket_nyeri', 'ket_dokter', 'rencana', 'nip'];
        
        foreach($required_fields as $field) {
            $value = isset($_POST[$field]) ? $_POST[$field] : '';
            $trimmed_value = is_string($value) ? trim($value) : $value;
            
            // Log detail untuk setiap field
            error_log('Field validation - ' . $field . ': isset=' . (isset($_POST[$field]) ? 'true' : 'false') . ', original="' . $value . '", trimmed="' . $trimmed_value . '", empty=' . (empty($trimmed_value) ? 'true' : 'false'));
            
            if(empty($trimmed_value) || $trimmed_value === '') {
                error_log('Validation failed for field: ' . $field . ', value: "' . $value . '"');
                echo json_encode([
                    'status' => 'error', 
                    'message' => 'Field ' . $field . ' harus diisi',
                    'field' => $field,
                    'value' => $value,
                    'trimmed_value' => $trimmed_value,
                    'debug_info' => [
                        'isset' => isset($_POST[$field]),
                        'original_value' => $value,
                        'trimmed_value' => $trimmed_value,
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
            'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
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
            'total_hasil' => (int)$_POST['total_hasil'],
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
            if($existing) {
                // Update data yang sudah ada
                $query = $this->db('penilaian_awal_keperawatan_ralan')
                    ->where('no_rawat', $_POST['no_rawat'])
                    ->save($data);
            } else {
                // Insert data baru
                $query = $this->db('penilaian_awal_keperawatan_ralan')->save($data);
            }

            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data assessment berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data assessment']);
            }
        } catch(\Exception $e) {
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
        
        if($penilaian_awal_keperawatan_ralan) {
            $penilaian_awal_keperawatan_ralan['nm_petugas'] = $penilaian_awal_keperawatan_ralan['nama'];
        }
        
        echo $this->draw('assesment.tampil.html', ['penilaian_awal_keperawatan_ralan' => htmlspecialchars_array($penilaian_awal_keperawatan_ralan)]);
        exit();
    }

    public function postAssessmentdelete()
    {
        try {
            $query = $this->db('penilaian_awal_keperawatan_ralan')
                ->where('no_rawat', $_POST['no_rawat'])
                ->delete();
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data assessment berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data assessment']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function postRujukanInternal()
    {
        try {
            $query = $this->db('mlite_rujukan_internal_poli')
                ->save([
                    'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'kd_poli' => $_POST['kd_poli'],
                    'kd_dokter' => $_POST['kd_dokter'], 
                    'isi_rujukan' => $_POST['isi_rujukan']
                ]);
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data rujukan internal berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data rujukan internal']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function postGetRujukanInternal()
    {
        $rujukan = $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $_POST['no_rawat'])->oneArray();
        echo json_encode(htmlspecialchars_array($rujukan));
        exit();
    }

    public function postHapusrujukaninternal()
    {
        try {
            // Get POST data
            $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';

            if (empty($no_rawat)) {
                echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
                exit();
            }

            // Delete rujukan internal
            $result = $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $no_rawat)->delete();

            if ($result) {
                echo json_encode(['status' => 'success', 'message' => 'Rujukan internal berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus rujukan internal atau data tidak ditemukan']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function postEditrujukaninternal()
    {
        try {
            // Get POST data
            $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
            $jawab_rujukan = isset($_POST['jawab_rujukan']) ? $_POST['jawab_rujukan'] : '';

            if (empty($jawab_rujukan)) {
                echo json_encode(['status' => 'error', 'message' => 'Jawaban rujukan tidak boleh kosong']);
                exit();
            }

            // Update rujukan internal
            $data = [
                'jawab_rujukan' => $jawab_rujukan
            ];

            $result = $this->db('mlite_rujukan_internal_poli')
                ->where('no_rawat', $no_rawat)
                ->save($data);

            if ($result) {
                echo json_encode(['status' => 'success', 'message' => 'Rujukan internal berhasil diupdate']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal mengupdate rujukan internal']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        $cek_pegawai = $this->db('pegawai')->where('nik', $this->core->getUserInfo('username', $_SESSION['mlite_user']))->oneArray();
        $cek_role = '';
        if($cek_pegawai) {
          $cek_role = $this->core->getPegawaiInfo('nik', $this->core->getUserInfo('username', $_SESSION['mlite_user']));
        }
        $poliklinik = $this->db('poliklinik')->where('status', '1')->toArray();
        $dokter = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['poliklinik'] = $poliklinik;
        $this->assign['dokter'] = $dokter;
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        echo $this->draw(MODULES.'/rawat_jalan/js/admin/rawat_jalan.js', ['cek_role' => $cek_role, 'mlite' => htmlspecialchars_array($this->assign)]);
        exit();
    }

    public function anyDataTb()
    {
        try {
            // Add debugging
            error_log('anyDataTb called with POST: ' . print_r($_POST, true));
            
            // Validate POST data
            if(empty($_POST['no_rawat'])) {
                throw new \Exception('No rawat tidak ditemukan');
            }
            
            $no_rawat = $_POST['no_rawat'];
            $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
            $nm_pasien = $_POST['nm_pasien'] ?? '';
            
            // Get patient data from reg_periksa and pasien tables
            $patient_data = $this->db('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                ->where('reg_periksa.no_rawat', $no_rawat)
                ->oneArray();
            
            $tgl_lahir = '';
            $jk = '';
            $alamat = '';
            $no_tlp = '';
            $umur = '';
            
            if($patient_data) {
                $tgl_lahir = $patient_data['tgl_lahir'] ?? '';
                $jk = $patient_data['jk'] ?? '';
                $alamat = $patient_data['alamat'] ?? '';
                $no_tlp = $patient_data['no_tlp'] ?? '';
                
                // Calculate age
                if(!empty($patient_data['tgl_lahir'])) {
                    $birth_date = new \DateTime($patient_data['tgl_lahir']);
                    $current_date = new \DateTime();
                    $age = $current_date->diff($birth_date)->y;
                    $umur = $age;
                }
            }
            
            try {
                $data_tb = $this->db('data_tb')->where('no_rawat', $no_rawat)->oneArray();
                if(!$data_tb) {
                    $data_tb = $this->getDefaultDataTb($no_rawat);
                }
            } catch(\Exception $e) {
                error_log('Error querying data_tb: ' . $e->getMessage());
                $data_tb = $this->getDefaultDataTb($no_rawat);
            }
            
            // Add patient data to data_tb array for template access
            $data_tb['tgl_lahir'] = $tgl_lahir;
            $data_tb['jk'] = $jk;
            $data_tb['alamat'] = $alamat;
            $data_tb['no_tlp'] = $no_tlp;
            $data_tb['umur'] = $umur;
            
            $html = $this->draw('form.data_tb.html', [
                'data_tb' => $data_tb,
                'no_rawat' => $no_rawat,
                'no_rkm_medis' => $no_rkm_medis,
                'nm_pasien' => $nm_pasien
            ]);
            
            error_log('anyDataTb HTML length: ' . strlen($html));
            echo $html;
            
        } catch(\Exception $e) {
            error_log('anyDataTb error: ' . $e->getMessage());
            echo '<div class="modal-header">';
            echo '<button type="button" class="close" data-dismiss="modal">&times;</button>';
            echo '<h4 class="modal-title">Error - Data TB</h4>';
            echo '</div>';
            echo '<div class="modal-body">';
            echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
            echo '<p>Silakan hubungi administrator sistem.</p>';
            echo '</div>';
        }
        exit();
    }

    private function getDefaultDataTb($no_rawat) {
        return [
            'no_rawat' => $no_rawat,
            'id_tb_03' => '',
            'id_periode_laporan' => '',
            'tanggal_buat_laporan' => '',
            'tahun_buat_laporan' => date('Y'),
            'kd_wasor' => '',
            'noregkab' => '',
            'id_propinsi' => '',
            'kd_kabupaten' => '',
            'id_kecamatan' => '',
            'id_kelurahan' => '',
            'nama_rujukan' => '',
            'sebutkan1' => '',
            'tipe_diagnosis' => '',
            'klasifikasi_lokasi_anatomi' => '',
            'klasifikasi_riwayat_pengobatan' => '',
            'klasifikasi_status_hiv' => '',
            'total_skoring_anak' => '',
            'konfirmasiSkoring5' => '',
            'konfirmasiSkoring6' => '',
            'tanggal_mulai_pengobatan' => '',
            'paduan_oat' => '',
            'sumber_obat' => '',
            'sebutkan' => '',
            'sebelum_pengobatan_hasil_mikroskopis' => '',
            'sebelum_pengobatan_hasil_tes_cepat' => '',
            'sebelum_pengobatan_hasil_biakan' => '',
            'noreglab_bulan_2' => '',
            'hasil_mikroskopis_bulan_2' => '',
            'noreglab_bulan_3' => '',
            'hasil_mikroskopis_bulan_3' => '',
            'noreglab_bulan_5' => '',
            'hasil_mikroskopis_bulan_5' => '',
            'akhir_pengobatan_noreglab' => '',
            'akhir_pengobatan_hasil_mikroskopis' => '',
            'tanggal_hasil_akhir_pengobatan' => '',
            'hasil_akhir_pengobatan' => '',
            'tanggal_dianjurkan_tes' => '',
            'tanggal_tes_hiv' => '',
            'hasil_tes_hiv' => '',
            'ppk' => '',
            'art' => '',
            'tb_dm' => '',
            'terapi_dm' => '',
            'pindah_ro' => '',
            'status_pengobatan' => '',
            'foto_toraks' => '',
            'toraks_tdk_dilakukan' => '',
            'keterangan' => '',
            'kode_icd_x' => '',
            // Additional fields found in template
            'tanggal_daftar' => '',
            'tanggal_mulai_berobat' => '',
            'tipe_diagnosis_tb' => '',
            'lokasi_anatomi' => '',
            'klasifikasi_tb' => '',
            'klasifikasi_kasus' => '',
            'sebutkan2' => '',
            'skoring_kontak_tb' => '',
            'skoring_uji_tuberkulin' => '',
            'skoring_status_gizi' => '',
            'skoring_demam_tanpa_sebab' => '',
            'skoring_batuk_kronik' => '',
            'skoring_pembesaran_kelenjar_limfe' => '',
            'skoring_pembengkakan_tulang_sendi' => '',
            'skoring_foto_toraks' => '',
            'skoring_total_skor' => ''
        ];
    }

    public function postDataTbSave()
    {
        try {
            // Validasi input
            if(empty($_POST['no_rawat'])) {
                echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
                exit();
            }

            // Cek apakah data sudah ada
            $existing = $this->db('data_tb')->where('no_rawat', $_POST['no_rawat'])->oneArray();

            // Siapkan data untuk disimpan
            $data = [
                'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'id_tb_03' => isset($_POST['id_tb_03']) ? $_POST['id_tb_03'] : null,
                'id_periode_laporan' => isset($_POST['id_periode_laporan']) ? $_POST['id_periode_laporan'] : null,
                'tanggal_buat_laporan' => isset($_POST['tanggal_buat_laporan']) && !empty($_POST['tanggal_buat_laporan']) ? $_POST['tanggal_buat_laporan'] : null,
                'tahun_buat_laporan' => isset($_POST['tahun_buat_laporan']) && !empty($_POST['tahun_buat_laporan']) ? (int)$_POST['tahun_buat_laporan'] : null,
                'kd_wasor' => isset($_POST['kd_wasor']) && !empty($_POST['kd_wasor']) ? (int)$_POST['kd_wasor'] : null,
                'noregkab' => isset($_POST['noregkab']) && !empty($_POST['noregkab']) ? (int)$_POST['noregkab'] : null,
                'id_propinsi' => isset($_POST['id_propinsi']) ? $_POST['id_propinsi'] : null,
                'kd_kabupaten' => isset($_POST['kd_kabupaten']) ? $_POST['kd_kabupaten'] : null,
                'id_kecamatan' => isset($_POST['id_kecamatan']) ? $_POST['id_kecamatan'] : null,
                'id_kelurahan' => isset($_POST['id_kelurahan']) ? $_POST['id_kelurahan'] : null,
                'nama_rujukan' => isset($_POST['nama_rujukan']) ? $_POST['nama_rujukan'] : null,
                'sebutkan1' => isset($_POST['sebutkan1']) ? $_POST['sebutkan1'] : null,
                'tipe_diagnosis' => isset($_POST['tipe_diagnosis']) ? $_POST['tipe_diagnosis'] : null,
                'klasifikasi_lokasi_anatomi' => isset($_POST['klasifikasi_lokasi_anatomi']) ? $_POST['klasifikasi_lokasi_anatomi'] : null,
                'klasifikasi_riwayat_pengobatan' => isset($_POST['klasifikasi_riwayat_pengobatan']) ? $_POST['klasifikasi_riwayat_pengobatan'] : null,
                'klasifikasi_status_hiv' => isset($_POST['klasifikasi_status_hiv']) ? $_POST['klasifikasi_status_hiv'] : null,
                'total_skoring_anak' => isset($_POST['total_skoring_anak']) ? $_POST['total_skoring_anak'] : null,
                'konfirmasiSkoring5' => isset($_POST['konfirmasiSkoring5']) ? $_POST['konfirmasiSkoring5'] : null,
                'konfirmasiSkoring6' => isset($_POST['konfirmasiSkoring6']) ? $_POST['konfirmasiSkoring6'] : null,
                'tanggal_mulai_pengobatan' => isset($_POST['tanggal_mulai_pengobatan']) && !empty($_POST['tanggal_mulai_pengobatan']) ? $_POST['tanggal_mulai_pengobatan'] : null,
                'paduan_oat' => isset($_POST['paduan_oat']) ? $_POST['paduan_oat'] : null,
                'sumber_obat' => isset($_POST['sumber_obat']) ? $_POST['sumber_obat'] : null,
                'sebutkan' => isset($_POST['sebutkan']) ? $_POST['sebutkan'] : null,
                'sebelum_pengobatan_hasil_mikroskopis' => isset($_POST['sebelum_pengobatan_hasil_mikroskopis']) ? $_POST['sebelum_pengobatan_hasil_mikroskopis'] : null,
                'sebelum_pengobatan_hasil_tes_cepat' => isset($_POST['sebelum_pengobatan_hasil_tes_cepat']) ? $_POST['sebelum_pengobatan_hasil_tes_cepat'] : null,
                'sebelum_pengobatan_hasil_biakan' => isset($_POST['sebelum_pengobatan_hasil_biakan']) ? $_POST['sebelum_pengobatan_hasil_biakan'] : null,
                'noreglab_bulan_2' => isset($_POST['noreglab_bulan_2']) ? $_POST['noreglab_bulan_2'] : null,
                'hasil_mikroskopis_bulan_2' => isset($_POST['hasil_mikroskopis_bulan_2']) ? $_POST['hasil_mikroskopis_bulan_2'] : null,
                'noreglab_bulan_3' => isset($_POST['noreglab_bulan_3']) ? $_POST['noreglab_bulan_3'] : null,
                'hasil_mikroskopis_bulan_3' => isset($_POST['hasil_mikroskopis_bulan_3']) ? $_POST['hasil_mikroskopis_bulan_3'] : null,
                'noreglab_bulan_5' => isset($_POST['noreglab_bulan_5']) ? $_POST['noreglab_bulan_5'] : null,
                'hasil_mikroskopis_bulan_5' => isset($_POST['hasil_mikroskopis_bulan_5']) ? $_POST['hasil_mikroskopis_bulan_5'] : null,
                'akhir_pengobatan_noreglab' => isset($_POST['akhir_pengobatan_noreglab']) ? $_POST['akhir_pengobatan_noreglab'] : null,
                'akhir_pengobatan_hasil_mikroskopis' => isset($_POST['akhir_pengobatan_hasil_mikroskopis']) ? $_POST['akhir_pengobatan_hasil_mikroskopis'] : null,
                'tanggal_hasil_akhir_pengobatan' => isset($_POST['tanggal_hasil_akhir_pengobatan']) && !empty($_POST['tanggal_hasil_akhir_pengobatan']) ? $_POST['tanggal_hasil_akhir_pengobatan'] : null,
                'hasil_akhir_pengobatan' => isset($_POST['hasil_akhir_pengobatan']) ? $_POST['hasil_akhir_pengobatan'] : null,
                'tanggal_dianjurkan_tes' => isset($_POST['tanggal_dianjurkan_tes']) && !empty($_POST['tanggal_dianjurkan_tes']) ? $_POST['tanggal_dianjurkan_tes'] : null,
                'tanggal_tes_hiv' => isset($_POST['tanggal_tes_hiv']) && !empty($_POST['tanggal_tes_hiv']) ? $_POST['tanggal_tes_hiv'] : null,
                'hasil_tes_hiv' => isset($_POST['hasil_tes_hiv']) ? $_POST['hasil_tes_hiv'] : null,
                'ppk' => isset($_POST['ppk']) ? $_POST['ppk'] : null,
                'art' => isset($_POST['art']) ? $_POST['art'] : null,
                'tb_dm' => isset($_POST['tb_dm']) ? $_POST['tb_dm'] : null,
                'terapi_dm' => isset($_POST['terapi_dm']) ? $_POST['terapi_dm'] : null,
                'pindah_ro' => isset($_POST['pindah_ro']) ? $_POST['pindah_ro'] : null,
                'status_pengobatan' => isset($_POST['status_pengobatan']) ? $_POST['status_pengobatan'] : null,
                'foto_toraks' => isset($_POST['foto_toraks']) ? $_POST['foto_toraks'] : null,
                'toraks_tdk_dilakukan' => isset($_POST['toraks_tdk_dilakukan']) ? $_POST['toraks_tdk_dilakukan'] : null,
                'keterangan' => isset($_POST['keterangan']) ? $_POST['keterangan'] : null,
                'kode_icd_x' => isset($_POST['kode_icd_x']) ? $_POST['kode_icd_x'] : null
            ];

            if($existing) {
                // Update data yang sudah ada
                $query = $this->db('data_tb')
                    ->where('no_rawat', $_POST['no_rawat'])
                    ->save($data);
            } else {
                // Insert data baru
                $query = $this->db('data_tb')->save($data);
            }

            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data TB berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data TB']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function getDataTbView($no_rawat)
    {
        $no_rawat = revertNorawat($no_rawat);
        $data_tb = $this->db('data_tb')
            ->where('no_rawat', $no_rawat)
            ->oneArray();
        
        if(!$data_tb) {
            echo json_encode(['status' => 'error', 'message' => 'Data TB tidak ditemukan']);
            exit();
        }
        
        // Format tanggal untuk tampilan
        if($data_tb['tanggal_buat_laporan']) {
            $data_tb['tanggal_buat_laporan_formatted'] = date('d/m/Y H:i', strtotime($data_tb['tanggal_buat_laporan']));
        }
        if($data_tb['tanggal_mulai_pengobatan']) {
            $data_tb['tanggal_mulai_pengobatan_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_mulai_pengobatan']));
        }
        if($data_tb['tanggal_hasil_akhir_pengobatan']) {
            $data_tb['tanggal_hasil_akhir_pengobatan_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_hasil_akhir_pengobatan']));
        }
        if($data_tb['tanggal_dianjurkan_tes']) {
            $data_tb['tanggal_dianjurkan_tes_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_dianjurkan_tes']));
        }
        if($data_tb['tanggal_tes_hiv']) {
            $data_tb['tanggal_tes_hiv_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_tes_hiv']));
        }
        
        echo $this->draw('view.data_tb.html', ['data_tb' => htmlspecialchars_array($data_tb)]);
        exit();
    }

    public function postDataTbHapus()
    {
        try {
            if(empty($_POST['no_rawat'])) {
                echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
                exit();
            }

            $query = $this->db('data_tb')
                ->where('no_rawat', $_POST['no_rawat'])
                ->delete();
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data TB berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data TB atau data tidak ditemukan']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function apiSaveDiagnosa()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kd_penyakit' => $input['kd_penyakit'],
            'status' => $input['status'] ?? 'Ralan',
            'prioritas' => $input['prioritas'],
            'status_penyakit' => 'Baru'
        ];

        try {
            $this->db('diagnosa_pasien')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteDiagnosa()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('diagnosa_pasien')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kd_penyakit', $input['kd_penyakit'])
                ->where('prioritas', $input['prioritas'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveProsedur()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kode' => $input['kode'],
            'status' => $input['status'] ?? 'Ralan',
            'prioritas' => $input['prioritas']
        ];

        try {
            $this->db('prosedur_pasien')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteProsedur()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('prosedur_pasien')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kode', $input['kode'])
                ->where('prioritas', $input['prioritas'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveCatatan()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $input['no_rawat']);

        $data = [
            'tanggal' => date('Y-m-d'),
            'jam' => date('H:i:s'),
            'no_rawat' => $input['no_rawat'],
            'kd_dokter' => $kd_dokter,
            'catatan' => $input['catatan']
        ];

        try {
            $this->db('catatan_perawatan')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteCatatan()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('catatan_perawatan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tanggal', $input['tanggal'])
                ->where('jam', $input['jam'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveBerkas()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kode' => $input['judul'] ?? '',
            'lokasi_file' => $input['deskripsi'] ?? ''
        ];

        try {
            $this->db('berkas_digital_perawatan')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteBerkas()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('berkas_digital_perawatan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kode', $input['judul'] ?? $input['kode'])
                ->where('lokasi_file', $input['deskripsi'] ?? $input['lokasi_file'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveResume()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $input['no_rawat']);

        // Check if exists
        $exists = $this->db('resume_pasien')->where('no_rawat', $input['no_rawat'])->oneArray();

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kd_dokter' => $kd_dokter,
            'diagnosa_utama' => $input['diagnosa_utama'] ?? '',
            'diagnosa_sekunder' => $input['diagnosa_sekunder'] ?? '',
            'jalannya_penyakit' => $input['jalannya_penyakit'] ?? '',
            'obat_pulang' => $input['terapi'] ?? '',
            'kondisi_pulang' => $input['kondisi_pulang'] ?? 'Hidup',
            // Default required fields
            'keluhan_utama' => '',
            'pemeriksaan_penunjang' => '',
            'hasil_laborat' => '',
            'kd_diagnosa_utama' => '',
            'kd_diagnosa_sekunder' => '',
            'diagnosa_sekunder2' => '',
            'kd_diagnosa_sekunder2' => '',
            'diagnosa_sekunder3' => '',
            'kd_diagnosa_sekunder3' => '',
            'diagnosa_sekunder4' => '',
            'kd_diagnosa_sekunder4' => '',
            'prosedur_utama' => '',
            'kd_prosedur_utama' => '',
            'prosedur_sekunder' => '',
            'kd_prosedur_sekunder' => '',
            'prosedur_sekunder2' => '',
            'kd_prosedur_sekunder2' => '',
            'prosedur_sekunder3' => '',
            'kd_prosedur_sekunder3' => ''
        ];

        try {
            if ($exists) {
                $this->db('resume_pasien')->where('no_rawat', $input['no_rawat'])->save($data);
            } else {
                $this->db('resume_pasien')->save($data);
            }
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteResume()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            if (!isset($input['no_rawat']) || !isset($input['kd_dokter'])) {
                return ['status' => 'error', 'message' => 'Missing required parameters: no_rawat or kd_dokter'];
            }

            $this->db('resume_pasien')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kd_dokter', $input['kd_dokter'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveRujukanInternal()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kd_poli' => $input['kd_poli'],
            'kd_dokter' => $input['kd_dokter'],
            'isi_rujukan' => $input['catatan'] ?? ''
        ];

        try {
            $this->db('mlite_rujukan_internal_poli')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteRujukanInternal()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_inap')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('mlite_rujukan_internal_poli')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kd_poli', $input['kd_poli'])
                ->where('kd_dokter', $input['kd_dokter'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveLaporanOperasi()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'tanggal' => $input['tanggal'] . ' ' . $input['jam'],
            'operator' => $input['operator'],
            'laporan_operasi' => $input['laporan'] ?? '',
            // Defaults
            'operator2' => '-', 'operator3' => '-', 'asisten_operator1' => '-', 'asisten_operator2' => '-', 'asisten_operator3' => '-',
            'instrumen' => '-', 'dokter_anak' => '-', 'perawat_resusitas' => '-', 'dokter_anestesi' => '-', 'asisten_anestesi' => '-',
            'bidan' => '-', 'perawat_luar' => '-', 'omloop' => '-', 'omloop2' => '-', 'omloop3' => '-', 'omloop4' => '-', 'omloop5' => '-'
        ];

        try {
            $this->db('laporan_operasi')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteLaporanOperasi()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_inap')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $tanggal = $input['tanggal'];
            if(isset($input['jam'])) {
                $tanggal .= ' ' . $input['jam'];
            }

            $this->db('laporan_operasi')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tanggal', $tanggal)
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }    

    // ADIME Gizi Methods
    public function postSaveadimegizi()
    {
        $data = [
            'no_rawat' => $_POST['no_rawat'],
            'tanggal' => $_POST['tanggal'],
            'asesmen' => $_POST['asesmen'] ?? null,
            'diagnosis' => $_POST['diagnosis'] ?? null,
            'intervensi' => $_POST['intervensi'] ?? null,
            'monitoring' => $_POST['monitoring'] ?? null,
            'evaluasi' => $_POST['evaluasi'] ?? null,
            'instruksi' => $_POST['instruksi'] ?? null,
            'nip' => $this->core->getUserInfo('username', null, true)
        ];
        
        // Cek apakah sudah ada data dengan no_rawat dan tanggal yang sama
        $existing = $this->db('catatan_adime_gizi')
            ->where('no_rawat', $data['no_rawat'])
            ->where('tanggal', $data['tanggal'])
            ->oneArray();
        
        try {
            if($existing) {
                // Update data yang sudah ada
                $query = $this->db('catatan_adime_gizi')
                    ->where('no_rawat', $data['no_rawat'])
                    ->where('tanggal', $data['tanggal'])
                    ->save($data);
            } else {
                // Insert data baru
                $query = $this->db('catatan_adime_gizi')->save($data);
            }
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data ADIME Gizi berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data ADIME Gizi']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        
        exit();
    }
    
    public function postGetadimegizi()
    {
        $no_rawat = $_POST['no_rawat'];
        
        try {
            $data = $this->db('catatan_adime_gizi')
                ->join('petugas', 'petugas.nip=catatan_adime_gizi.nip')
                ->select([
                    'catatan_adime_gizi.no_rawat',
                    'catatan_adime_gizi.tanggal',
                    'catatan_adime_gizi.asesmen',
                    'catatan_adime_gizi.diagnosis',
                    'catatan_adime_gizi.intervensi',
                    'catatan_adime_gizi.monitoring',
                    'catatan_adime_gizi.evaluasi',
                    'catatan_adime_gizi.instruksi',
                    'petugas.nama as nama_petugas'
                ])
                ->where('catatan_adime_gizi.no_rawat', $no_rawat)
                ->desc('catatan_adime_gizi.tanggal')
                ->toArray();
            
            echo json_encode(htmlspecialchars_array($data));
        } catch (\Exception $e) {
            echo json_encode([]);
        }
        
        exit();
    }
    
    public function postGetadimegizidetail()
    {
        $no_rawat = $_POST['no_rawat'];
        $tanggal = $_POST['tanggal'];
        
        try {
            $data = $this->db('catatan_adime_gizi')
                ->where('no_rawat', $no_rawat)
                ->where('tanggal', $tanggal)
                ->oneArray();
            
            echo json_encode(htmlspecialchars_array($data));
        } catch (\Exception $e) {
            echo json_encode(null);
        }
        
        exit();
    }
    
    public function postDeleteadimegizi()
    {
        $no_rawat = $_POST['no_rawat'];
        $tanggal = $_POST['tanggal'];
        
        try {
            $query = $this->db('catatan_adime_gizi')
                ->where('no_rawat', $no_rawat)
                ->where('tanggal', $tanggal)
                ->delete();
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data ADIME Gizi berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data ADIME Gizi']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        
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
        $this->core->addJS(url([ADMIN, 'rawat_jalan', 'javascript']), 'footer');
    }

    /* =========================================================================
     * MENU APS CSU / CSSD & LAUNDRY (DI BAWAH MENU LAYANAN -> APS)
     * ========================================================================= */

    private function hasCsulApsAccess(): bool
    {
        $role = (string)$this->core->getUserInfo('role', null, true);
        $access = (string)$this->core->getUserInfo('access', null, true);
        if ($role === 'admin' || $access === 'all') {
            return true;
        }
        $capRaw = (string)$this->core->getUserInfo('cap', null, true);
        $caps = array_map('trim', explode(',', $capRaw));
        return in_array('CSUL', $caps, true);
    }

    private function renderApsPenunjangPage(string $unit)
    {
        if (!$this->hasCsulApsAccess()) {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk layanan APS CSU / Laundry.');
            redirect(url([ADMIN, 'rawat_jalan', 'manage']));
        }
        $pdo = $this->db()->pdo();
        ApsService::ensureSchema($pdo);
        $this->_addHeaderFiles();

        $tarifList = ApsService::getMasterTarifUnit($pdo, $unit);
        $isLaundry = ($unit === 'laundry');

        return $this->draw('aps.penunjang.html', [
            'aps_unit' => $unit,
            'aps_title' => $isLaundry ? 'APS Laundry (Tanpa Nomor RM)' : 'APS CSU / CSSD (Tanpa Nomor RM)',
            'aps_icon' => $isLaundry ? 'fa-tint' : 'fa-shield',
            'aps_item_label' => $isLaundry ? 'Layanan Laundry' : 'Layanan CSU / Sterilisasi',
            'tgl_hari_ini' => date('Y-m-d'),
            'tarif_list' => htmlspecialchars_array($tarifList),
        ]);
    }

    public function anyApsCsu()
    {
        return $this->renderApsPenunjangPage('csu');
    }

    public function anyApsLaundry()
    {
        return $this->renderApsPenunjangPage('laundry');
    }

    public function getApsPenunjangData()
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $unit = ($_GET['unit'] ?? '') === 'laundry' ? 'laundry' : 'csu';
            $rows = ApsService::listTransaksi($this->db()->pdo(), [
                'unit' => $unit,
                'tgl_awal' => trim((string)($_GET['tgl_awal'] ?? date('Y-m-d'))),
                'tgl_akhir' => trim((string)($_GET['tgl_akhir'] ?? date('Y-m-d'))),
                'status_bayar' => trim((string)($_GET['status_bayar'] ?? '')),
                'q' => trim((string)($_GET['q'] ?? '')),
            ]);
            echo json_encode(['status' => 'success', 'data' => $rows]);
        } catch (\Throwable $e) {
            error_log('[rawat_jalan:apsPenunjangData] ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Gagal memuat data APS.']);
        }
        exit();
    }

    public function getApsPenunjangDetail($no_aps = '')
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $noAps = trim((string)($no_aps ?: ($_GET['no_aps'] ?? '')));
            $pdo = $this->db()->pdo();
            $trx = ApsService::getTransaksi($pdo, $noAps);
            if (!$trx || !in_array($trx['unit'], ['csu', 'laundry'], true)) {
                echo json_encode(['status' => 'error', 'message' => 'Transaksi APS tidak ditemukan.']);
                exit();
            }
            $items = ApsService::getGenericLayananDetails($pdo, $noAps);
            echo json_encode(['status' => 'success', 'trx' => $trx, 'items' => $items]);
        } catch (\Throwable $e) {
            error_log('[rawat_jalan:apsPenunjangDetail] ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Gagal memuat rincian transaksi.']);
        }
        exit();
    }

    public function postApsPenunjangCreate()
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $unit = ($_POST['unit'] ?? '') === 'laundry' ? 'laundry' : 'csu';
            $petugas = (string)$this->core->getUserInfo('fullname', null, true);
            $trx = ApsService::createTransaksi($this->db()->pdo(), [
                'unit' => $unit,
                'nama_pasien' => $_POST['nama_pasien'] ?? '',
                'jk' => $_POST['jk'] ?? 'L',
                'tgl_lahir' => $_POST['tgl_lahir'] ?? '',
                'umur_tahun' => $_POST['umur_tahun'] ?? 0,
                'no_tlp' => $_POST['no_tlp'] ?? '',
                'alamat' => $_POST['alamat'] ?? '',
                'dokter_pengirim' => $_POST['dokter_pengirim'] ?? '',
                'catatan' => $_POST['catatan'] ?? '',
                'petugas_unit' => $petugas,
            ]);
            echo json_encode(['status' => 'success', 'message' => 'Transaksi ' . ApsService::getUnitLabel($unit) . ' berhasil dibuat.', 'trx' => $trx]);
        } catch (\Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit();
    }

    public function postApsPenunjangAddItem()
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $noAps = trim((string)($_POST['no_aps'] ?? ''));
            $kdJenisPrw = trim((string)($_POST['kd_jenis_prw'] ?? ''));
            $qty = (float)str_replace(',', '.', (string)($_POST['qty'] ?? '1'));
            $ket = trim((string)($_POST['keterangan'] ?? ''));
            $res = ApsService::addGenericLayananItem($this->db()->pdo(), $noAps, $kdJenisPrw, $qty, $ket);
            echo json_encode(['status' => 'success', 'message' => 'Item layanan ditambahkan.', 'result' => $res]);
        } catch (\Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit();
    }

    public function postApsPenunjangDeleteItem()
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $id = (int)($_POST['id'] ?? 0);
            $total = ApsService::deleteGenericLayananItem($this->db()->pdo(), $id);
            echo json_encode(['status' => 'success', 'message' => 'Item berhasil dihapus.', 'total_bayar' => $total]);
        } catch (\Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit();
    }

    public function postApsPenunjangCancel()
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $noAps = trim((string)($_POST['no_aps'] ?? ''));
            $petugas = (string)$this->core->getUserInfo('fullname', null, true);
            ApsService::cancelTransaksi($this->db()->pdo(), $noAps, $petugas);
            echo json_encode(['status' => 'success', 'message' => 'Transaksi APS berhasil dibatalkan.']);
        } catch (\Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit();
    }

    public function getApsPenunjangCetakKuitansi($no_aps = '')
    {
        if (!$this->hasCsulApsAccess()) {
            echo "<div style='text-align:center;padding:40px;font-family:sans-serif;'><h3>Tidak memiliki hak akses.</h3></div>";
            exit();
        }
        $noAps = trim((string)($no_aps ?: ($_GET['no_aps'] ?? '')));
        $kotaRs = trim((string)$this->settings->get('settings.kota')) ?: 'Banjarmasin';
        $payload = ApsService::buildKuitansiPayload($this->db()->pdo(), $noAps, $kotaRs);
        if (!$payload || !in_array($payload['trx']['unit'] ?? '', ['csu', 'laundry'], true)) {
            echo "<div style='text-align:center;padding:40px;font-family:sans-serif;'><h3>Data kuitansi APS tidak ditemukan.</h3></div>";
            exit();
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        echo $this->draw(MODULES . '/kasir_rawat_jalan/view/admin/cetak.kuitansi.aps.html', htmlspecialchars_array($payload));
        exit();
    }

    public function anyApsPenunjangRekap($unit = '')
    {
        if (!$this->hasCsulApsAccess()) {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk layanan APS CSU / Laundry.');
            redirect(url([ADMIN, 'rawat_jalan', 'manage']));
        }
        ApsService::ensureSchema($this->db()->pdo());
        $this->_addHeaderFiles();

        $rawUnit = strtolower(trim((string)($unit ?: ($_GET['unit'] ?? 'csu'))));
        $cleanUnit = $rawUnit === 'laundry' ? 'laundry' : 'csu';

        return $this->draw(MODULES . '/kasir_rawat_jalan/view/admin/aps.rekap.html', [
            'rekap_title' => $cleanUnit === 'laundry' ? 'Rekapitulasi APS Laundry' : 'Rekapitulasi APS CSU / CSSD',
            'tgl_awal' => date('Y-m-01'),
            'tgl_akhir' => date('Y-m-d'),
            'locked_unit' => $cleanUnit,
            'selected_unit' => $cleanUnit,
            'url_data' => url([ADMIN, 'rawat_jalan', 'apspenunjangrekapdata', $cleanUnit]),
            'url_export' => url([ADMIN, 'rawat_jalan', 'apspenunjangrekapexport', $cleanUnit]),
            'url_back' => url([ADMIN, 'rawat_jalan', $cleanUnit === 'laundry' ? 'apslaundry' : 'apscsu']),
            'url_kuitansi' => url([ADMIN, 'rawat_jalan', 'apspenunjangcetakkuitansi']),
        ]);
    }

    public function getApsPenunjangRekapData($unit = '')
    {
        header('Content-Type: application/json');
        if (!$this->hasCsulApsAccess()) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak memiliki hak akses.']);
            exit();
        }
        try {
            $uRaw = trim((string)($unit ?: ($_GET['unit'] ?? 'csu')));
            $cleanUnit = $uRaw === 'laundry' ? 'laundry' : 'csu';
            $report = ApsService::buildRekapReport($this->db()->pdo(), [
                'tgl_awal' => trim((string)($_GET['tgl_awal'] ?? date('Y-m-01'))),
                'tgl_akhir' => trim((string)($_GET['tgl_akhir'] ?? date('Y-m-d'))),
                'unit' => $cleanUnit,
                'status_bayar' => trim((string)($_GET['status_bayar'] ?? '')),
            ]);
            echo json_encode(['status' => 'success', 'report' => $report]);
        } catch (\Throwable $e) {
            error_log('[rawat_jalan:apsPenunjangRekapData] ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Gagal memuat laporan rekap APS.']);
        }
        exit();
    }

    public function getApsPenunjangRekapExport($unit = '')
    {
        if (!$this->hasCsulApsAccess()) {
            echo "<div style='text-align:center;padding:40px;font-family:sans-serif;'><h3>Tidak memiliki hak akses.</h3></div>";
            exit();
        }
        $uRaw = trim((string)($unit ?: ($_GET['unit'] ?? 'csu')));
        $cleanUnit = $uRaw === 'laundry' ? 'laundry' : 'csu';
        $report = ApsService::buildRekapReport($this->db()->pdo(), [
            'tgl_awal' => trim((string)($_GET['tgl_awal'] ?? date('Y-m-01'))),
            'tgl_akhir' => trim((string)($_GET['tgl_akhir'] ?? date('Y-m-d'))),
            'unit' => $cleanUnit,
            'status_bayar' => trim((string)($_GET['status_bayar'] ?? '')),
        ]);
        $filename = 'rekap_aps_' . $cleanUnit . '_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo ApsService::renderRekapCsv($report);
        exit();
    }

    // =========================================================================
    // FOTO KLINIS PASIEN RAWAT JALAN (Intra Oral, Ekstra Oral, Lain-lain)
    // =========================================================================

    private function _fotoKlinisCategories()
    {
        return [
            'intra_oral'  => 'Intra Oral',
            'ekstra_oral' => 'Ekstra Oral',
            'lain_lain'   => 'Lain-lain (Penunjang)',
        ];
    }

    private function _ensureFotoKlinisTable()
    {
        static $checkedPdos = [];
        $pdo = $this->db()->pdo();
        $pdoKey = spl_object_hash($pdo);
        if (!empty($checkedPdos[$pdoKey])) {
            return;
        }
        $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mlite_foto_klinis (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                no_rawat VARCHAR(17) NOT NULL,
                no_rkm_medis VARCHAR(15) NOT NULL DEFAULT '',
                kategori VARCHAR(30) NOT NULL,
                nama_file_asli VARCHAR(255) NOT NULL DEFAULT '',
                lokasi_file VARCHAR(255) NOT NULL,
                mime_type VARCHAR(100) NOT NULL DEFAULT '',
                ukuran_file INTEGER NOT NULL DEFAULT 0,
                keterangan VARCHAR(255) NOT NULL DEFAULT '',
                uploaded_by VARCHAR(50) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `mlite_foto_klinis` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `no_rawat` VARCHAR(17) NOT NULL,
                `no_rkm_medis` VARCHAR(15) NOT NULL DEFAULT '',
                `kategori` VARCHAR(30) NOT NULL,
                `nama_file_asli` VARCHAR(255) NOT NULL DEFAULT '',
                `lokasi_file` VARCHAR(255) NOT NULL,
                `mime_type` VARCHAR(100) NOT NULL DEFAULT '',
                `ukuran_file` INT NOT NULL DEFAULT 0,
                `keterangan` VARCHAR(255) NOT NULL DEFAULT '',
                `uploaded_by` VARCHAR(50) NOT NULL DEFAULT '',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_fk_no_rawat_kat` (`no_rawat`, `kategori`),
                KEY `idx_fk_norm` (`no_rkm_medis`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        $checkedPdos[$pdoKey] = true;
    }

    private function _formatFotoKlinisSize($bytes)
    {
        $bytes = (int)$bytes;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0) . ' KB';
        }
        return $bytes . ' B';
    }

    private function _getFotoKlinisGrouped($no_rawat)
    {
        $categories = $this->_fotoKlinisCategories();
        $grouped = [
            'intra_oral'  => [],
            'ekstra_oral' => [],
            'lain_lain'   => [],
            'total'       => 0,
            'max_files'   => 5,
            'max_size_mb' => 5,
        ];
        $no_rawat = trim((string)$no_rawat);
        if ($no_rawat === '') {
            return $grouped;
        }
        try {
            $this->_ensureFotoKlinisTable();
            $stmt = $this->db()->pdo()->prepare(
                "SELECT id, no_rawat, no_rkm_medis, kategori, nama_file_asli, lokasi_file, mime_type, ukuran_file, keterangan, uploaded_by, created_at
                 FROM mlite_foto_klinis
                 WHERE no_rawat = ?
                 ORDER BY id ASC"
            );
            $stmt->execute([$no_rawat]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $baseUrl = rtrim((string)WEBAPPS_URL, '/');
            $uploaderCache = [];
            foreach ($rows as $r) {
                $kat = (string)($r['kategori'] ?? '');
                if (!isset($categories[$kat])) {
                    continue;
                }
                $uCode = (string)($r['uploaded_by'] ?? '');
                if ($uCode !== '' && !isset($uploaderCache[$uCode])) {
                    $pegName = '';
                    try {
                        $pegName = (string)$this->core->getPegawaiInfo('nama', $uCode);
                    } catch (\Throwable $e) {
                        $pegName = '';
                    }
                    $uploaderCache[$uCode] = $pegName !== '' ? $pegName : $uCode;
                }
                $mime = strtolower((string)($r['mime_type'] ?? ''));
                $item = [
                    'id'             => (int)$r['id'],
                    'no_rawat'       => (string)$r['no_rawat'],
                    'no_rkm_medis'   => (string)($r['no_rkm_medis'] ?? ''),
                    'kategori'       => $kat,
                    'kategori_label' => $categories[$kat],
                    'nama_file_asli' => (string)($r['nama_file_asli'] ?? ''),
                    'lokasi_file'    => (string)($r['lokasi_file'] ?? ''),
                    'url'            => $baseUrl . '/' . ltrim((string)($r['lokasi_file'] ?? ''), '/'),
                    'mime_type'      => $mime,
                    'is_pdf'         => ($mime === 'application/pdf' || substr(strtolower((string)($r['lokasi_file'] ?? '')), -4) === '.pdf'),
                    'ukuran_file'    => (int)($r['ukuran_file'] ?? 0),
                    'ukuran_label'   => $this->_formatFotoKlinisSize($r['ukuran_file'] ?? 0),
                    'keterangan'     => (string)($r['keterangan'] ?? ''),
                    'uploaded_by'    => $uCode,
                    'uploader_name'  => $uploaderCache[$uCode] ?? '-',
                    'created_at'     => (string)($r['created_at'] ?? ''),
                ];
                $grouped[$kat][] = $item;
                $grouped['total']++;
            }
        } catch (\Throwable $e) {
            error_log('[rawat_jalan:_getFotoKlinisGrouped] ' . $e->getMessage());
        }
        return $grouped;
    }

    private function _prepareFotoKlinisDir()
    {
        $rootDir = rtrim((string)UPLOADS, '/\\') . DIRECTORY_SEPARATOR . 'foto_klinis';
        if (!is_dir($rootDir)) {
            @mkdir($rootDir, 0755, true);
        }
        $indexFile = $rootDir . DIRECTORY_SEPARATOR . 'index.html';
        if (is_dir($rootDir) && !file_exists($indexFile)) {
            @file_put_contents($indexFile, '');
        }
        $htaccessFile = $rootDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_dir($rootDir) && !file_exists($htaccessFile)) {
            @file_put_contents(
                $htaccessFile,
                "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phar)$\">\n    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n"
            );
        }
        $subRel = date('Y') . '/' . date('m');
        $targetDir = $rootDir . DIRECTORY_SEPARATOR . date('Y') . DIRECTORY_SEPARATOR . date('m');
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        return [$targetDir, 'foto_klinis/' . $subRel];
    }

    public function postFotoKlinisList()
    {
        header('Content-Type: application/json; charset=utf-8');
        $no_rawat = trim((string)($_POST['no_rawat'] ?? $_GET['no_rawat'] ?? ''));
        if ($no_rawat === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nomor rawat tidak ditemukan.']);
            exit();
        }
        $data = $this->_getFotoKlinisGrouped($no_rawat);
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit();
    }

    public function postFotoKlinisUpload()
    {
        header('Content-Type: application/json; charset=utf-8');
        $maxFiles = 5;
        $maxBytes = 5 * 1024 * 1024; // 5 MB
        $categories = $this->_fotoKlinisCategories();

        $no_rawat = trim((string)($_POST['no_rawat'] ?? ''));
        $kategori = trim((string)($_POST['kategori'] ?? ''));
        $keterangan = trim((string)($_POST['keterangan'] ?? ''));
        if (mb_strlen($keterangan, 'UTF-8') > 255) {
            $keterangan = mb_substr($keterangan, 0, 255, 'UTF-8');
        }

        if ($no_rawat === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nomor rawat kosong atau ukuran total unggahan melebihi batas server.']);
            exit();
        }
        if (!isset($categories[$kategori])) {
            echo json_encode(['status' => 'error', 'message' => 'Kategori foto klinis tidak valid.']);
            exit();
        }
        if (empty($_FILES['files']) || empty($_FILES['files']['name'])) {
            echo json_encode(['status' => 'error', 'message' => 'Pilih minimal satu file untuk diunggah.']);
            exit();
        }

        try {
            $this->_ensureFotoKlinisTable();
            $pdo = $this->db()->pdo();

            // Normalisasi struktur $_FILES['files'] (mendukung single & multiple)
            $rawFiles = $_FILES['files'];
            $fileList = [];
            if (is_array($rawFiles['name'])) {
                $countRaw = count($rawFiles['name']);
                for ($i = 0; $i < $countRaw; $i++) {
                    if ($rawFiles['name'][$i] === '' && (int)$rawFiles['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    $fileList[] = [
                        'name'     => (string)$rawFiles['name'][$i],
                        'type'     => (string)($rawFiles['type'][$i] ?? ''),
                        'tmp_name' => (string)($rawFiles['tmp_name'][$i] ?? ''),
                        'error'    => (int)($rawFiles['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                        'size'     => (int)($rawFiles['size'][$i] ?? 0),
                    ];
                }
            } else {
                if ($rawFiles['name'] !== '' || (int)$rawFiles['error'] !== UPLOAD_ERR_NO_FILE) {
                    $fileList[] = [
                        'name'     => (string)$rawFiles['name'],
                        'type'     => (string)($rawFiles['type'] ?? ''),
                        'tmp_name' => (string)($rawFiles['tmp_name'] ?? ''),
                        'error'    => (int)($rawFiles['error'] ?? UPLOAD_ERR_NO_FILE),
                        'size'     => (int)($rawFiles['size'] ?? 0),
                    ];
                }
            }

            if (empty($fileList)) {
                echo json_encode(['status' => 'error', 'message' => 'Tidak ada file yang dipilih.']);
                exit();
            }

            // Hitung jumlah file eksisting pada kategori & no_rawat ini
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM mlite_foto_klinis WHERE no_rawat = ? AND kategori = ?");
            $stmtCount->execute([$no_rawat, $kategori]);
            $existingCount = (int)$stmtCount->fetchColumn();
            $remaining = max(0, $maxFiles - $existingCount);

            if ($remaining <= 0) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Batas maksimal ' . $maxFiles . ' file untuk kategori ' . $categories[$kategori] . ' sudah tercapai.',
                    'data'    => $this->_getFotoKlinisGrouped($no_rawat),
                ]);
                exit();
            }
            if (count($fileList) > $remaining) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Maksimal ' . $maxFiles . ' file untuk ' . $categories[$kategori] . ' (tersisa ' . $remaining . ' slot lagi).',
                    'data'    => $this->_getFotoKlinisGrouped($no_rawat),
                ]);
                exit();
            }

            // Ambil no_rkm_medis dari reg_periksa
            $reg = $this->db('reg_periksa')->select(['no_rkm_medis'])->where('no_rawat', $no_rawat)->oneArray();
            $no_rkm_medis = (string)($reg['no_rkm_medis'] ?? '');
            $uploadedBy = (string)$this->core->getUserInfo('username');

            $allowedMime = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            if ($kategori === 'lain_lain') {
                $allowedMime['application/pdf'] = 'pdf';
            }

            list($targetDir, $relDir) = $this->_prepareFotoKlinisDir();
            if (!is_dir($targetDir) || !is_writable($targetDir)) {
                echo json_encode(['status' => 'error', 'message' => 'Direktori penyimpanan foto klinis tidak dapat ditulis oleh server.']);
                exit();
            }

            $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
            $safeNoRawat = preg_replace('/[^A-Za-z0-9]/', '', $no_rawat);
            $uploadedCount = 0;
            $errors = [];

            $stmtIns = $pdo->prepare(
                "INSERT INTO mlite_foto_klinis
                    (no_rawat, no_rkm_medis, kategori, nama_file_asli, lokasi_file, mime_type, ukuran_file, keterangan, uploaded_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            foreach ($fileList as $f) {
                $origName = basename((string)$f['name']);
                $cleanOrigName = preg_replace('/[\r\n\t]+/', ' ', $origName);
                if (mb_strlen($cleanOrigName, 'UTF-8') > 200) {
                    $cleanOrigName = mb_substr($cleanOrigName, 0, 200, 'UTF-8');
                }

                if ($f['error'] !== UPLOAD_ERR_OK) {
                    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
                        $errors[] = $cleanOrigName . ': ukuran file melebihi batas 5 MB.';
                    } else {
                        $errors[] = $cleanOrigName . ': gagal diunggah (kode error ' . $f['error'] . ').';
                    }
                    continue;
                }

                if ($f['size'] <= 0) {
                    $errors[] = $cleanOrigName . ': file kosong.';
                    continue;
                }

                if ($f['size'] > $maxBytes) {
                    $errors[] = $cleanOrigName . ': ukuran file melebihi batas maksimal 5 MB (' . $this->_formatFotoKlinisSize($f['size']) . ').';
                    continue;
                }

                if ($f['tmp_name'] === '' || !file_exists($f['tmp_name'])) {
                    $errors[] = $cleanOrigName . ': file sementara tidak ditemukan.';
                    continue;
                }

                $detectedMime = '';
                if ($finfo) {
                    $detectedMime = strtolower((string)@finfo_file($finfo, $f['tmp_name']));
                } elseif (function_exists('mime_content_type')) {
                    $detectedMime = strtolower((string)@mime_content_type($f['tmp_name']));
                }

                if ($detectedMime === 'image/jpg' || $detectedMime === 'image/pjpeg') {
                    $detectedMime = 'image/jpeg';
                }

                if (!isset($allowedMime[$detectedMime])) {
                    $allowedLabel = ($kategori === 'lain_lain') ? 'JPG, PNG, WEBP, atau PDF' : 'JPG, PNG, atau WEBP';
                    $errors[] = $cleanOrigName . ': format file tidak didukung (gunakan ' . $allowedLabel . ').';
                    continue;
                }

                $ext = $allowedMime[$detectedMime];
                if ($ext !== 'pdf') {
                    $imgInfo = @getimagesize($f['tmp_name']);
                    if ($imgInfo === false) {
                        $errors[] = $cleanOrigName . ': berkas gambar rusak atau tidak valid.';
                        continue;
                    }
                }

                try {
                    $randHex = bin2hex(random_bytes(4));
                } catch (\Throwable $e) {
                    $randHex = substr(md5(uniqid('', true)), 0, 8);
                }
                $newFilename = $safeNoRawat . '_' . $kategori . '_' . time() . '_' . $randHex . '.' . $ext;
                $destPath = $targetDir . DIRECTORY_SEPARATOR . $newFilename;
                $relPath = $relDir . '/' . $newFilename;

                $moved = is_uploaded_file($f['tmp_name'])
                    ? @move_uploaded_file($f['tmp_name'], $destPath)
                    : @rename($f['tmp_name'], $destPath);

                if (!$moved && file_exists($f['tmp_name'])) {
                    $moved = @copy($f['tmp_name'], $destPath);
                    if ($moved) {
                        @unlink($f['tmp_name']);
                    }
                }

                if (!$moved || !file_exists($destPath)) {
                    $errors[] = $cleanOrigName . ': gagal menyimpan file ke server.';
                    continue;
                }

                $stmtIns->execute([
                    $no_rawat,
                    $no_rkm_medis,
                    $kategori,
                    $cleanOrigName,
                    $relPath,
                    $detectedMime,
                    (int)$f['size'],
                    $keterangan,
                    $uploadedBy,
                    date('Y-m-d H:i:s'),
                ]);
                $uploadedCount++;
            }

            if ($finfo) {
                @finfo_close($finfo);
            }

            $grouped = $this->_getFotoKlinisGrouped($no_rawat);
            if ($uploadedCount > 0) {
                $msg = $uploadedCount . ' file berhasil diunggah ke ' . $categories[$kategori] . '.';
                if (!empty($errors)) {
                    $msg .= ' Sebagian gagal: ' . implode(' | ', $errors);
                }
                echo json_encode([
                    'status'   => 'success',
                    'message'  => $msg,
                    'warnings' => $errors,
                    'data'     => $grouped,
                ]);
            } else {
                echo json_encode([
                    'status'  => 'error',
                    'message' => !empty($errors) ? implode(' ', $errors) : 'Gagal mengunggah file.',
                    'data'    => $grouped,
                ]);
            }
        } catch (\Throwable $e) {
            error_log('[rawat_jalan:postFotoKlinisUpload] ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Terjadi kesalahan saat mengunggah foto klinis.']);
        }
        exit();
    }

    public function postFotoKlinisDelete()
    {
        header('Content-Type: application/json; charset=utf-8');
        $id = (int)($_POST['id'] ?? 0);
        $no_rawat = trim((string)($_POST['no_rawat'] ?? ''));

        if ($id <= 0 || $no_rawat === '') {
            echo json_encode(['status' => 'error', 'message' => 'Parameter penghapusan tidak valid.']);
            exit();
        }

        try {
            $this->_ensureFotoKlinisTable();
            $pdo = $this->db()->pdo();
            $stmt = $pdo->prepare("SELECT id, no_rawat, kategori, lokasi_file, uploaded_by FROM mlite_foto_klinis WHERE id = ? AND no_rawat = ?");
            $stmt->execute([$id, $no_rawat]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$row) {
                echo json_encode(['status' => 'error', 'message' => 'Data foto klinis tidak ditemukan.']);
                exit();
            }

            $del = $pdo->prepare("DELETE FROM mlite_foto_klinis WHERE id = ? AND no_rawat = ?");
            $del->execute([$id, $no_rawat]);

            // Hapus file fisik secara aman hanya di dalam folder uploads/foto_klinis
            $rootReal = realpath(rtrim((string)UPLOADS, '/\\') . DIRECTORY_SEPARATOR . 'foto_klinis');
            $lokasi = ltrim((string)($row['lokasi_file'] ?? ''), '/\\');
            if ($rootReal !== false && $lokasi !== '') {
                $fullPath = rtrim((string)UPLOADS, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $lokasi);
                $fileReal = realpath($fullPath);
                if ($fileReal !== false && strpos($fileReal, $rootReal . DIRECTORY_SEPARATOR) === 0 && is_file($fileReal)) {
                    @unlink($fileReal);
                }
            }

            echo json_encode([
                'status'  => 'success',
                'message' => 'Foto klinis berhasil dihapus.',
                'data'    => $this->_getFotoKlinisGrouped($no_rawat),
            ]);
        } catch (\Throwable $e) {
            error_log('[rawat_jalan:postFotoKlinisDelete] ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus foto klinis.']);
        }
        exit();
    }

}
