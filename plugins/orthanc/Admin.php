<?php
namespace Plugins\Orthanc;

use Systems\AdminModule;

class Admin extends AdminModule
{

    public function navigation()
    {
        return [
            'Manage' => 'manage',
            'Worklist Radiologi' => 'worklist',
            'Studies' => 'studies',
            'Pengaturan' => 'settings',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Worklist Radiologi', 'url' => url([ADMIN, 'orthanc', 'worklist']), 'icon' => 'list-alt', 'desc' => 'Antrean order radiologi, sinkronisasi Orthanc & foto belum tertaut'],
        ['name' => 'Studies', 'url' => url([ADMIN, 'orthanc', 'studies']), 'icon' => 'cubes', 'desc' => 'Data studies'],
        ['name' => 'Settings', 'url' => url([ADMIN, 'orthanc', 'settings']), 'icon' => 'cubes', 'desc' => 'Pengaturan Orthanc'],
      ];
      return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function getSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'orthanc', 'studies']));
        }
        $orthanc['server'] = $this->settings->get('orthanc.server');
      $orthanc['username'] = $this->settings->get('orthanc.username');
      $orthanc['password'] = $this->settings->get('orthanc.password');
      $orthanc['ai_api_key'] = $this->settings->get('orthanc.ai_api_key');
      $orthanc['ai_api_url'] = $this->settings->get('orthanc.ai_api_url');
      return $this->draw('settings.html', ['orthanc' => $orthanc]);
    }

    public function postSaveSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'orthanc', 'studies']));
        }
        foreach ($_POST['orthanc'] as $key => $val) {
            $this->settings('orthanc', $key, $val);
        }

        $orthanc['server'] = $this->settings->get('orthanc.server');
        $orthanc['username'] = $this->settings->get('orthanc.username');
        $orthanc['password'] = $this->settings->get('orthanc.password');
        $this->notify('success', 'Pengaturan telah disimpan');
        redirect(url([ADMIN, 'orthanc', 'manage']));
    }

    private function isSafeUrl($url, $allow_local = false) {
        $parsed = parse_url($url);
        
        // Always require http or https
        if (!$parsed || !isset($parsed['scheme']) || !in_array(strtolower($parsed['scheme']), ['http', 'https'])) {
            return false;
        }
        
        // If not explicitly allowing local, enforce HTTPS only
        if (!$allow_local && strtolower($parsed['scheme']) !== 'https') {
            return false;
        }

        $host = $parsed['host'] ?? '';
        $ips = gethostbynamel($host);
        
        if (!$ips) {
            return false;
        }
        
        foreach ($ips as $ip) {
            // Check if IP is private/reserved
            $is_private = !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            
            // If it's private and we don't allow local, reject it
            if ($is_private && !$allow_local) {
                return false;
            }
        }
        
        return true;
    }

    public function postTestOpenai()
    {
      $orthanc['ai_api_key'] = $_POST['api_key'];
      $orthanc['ai_api_url'] = $_POST['api_url'];
      if($orthanc['ai_api_key'] != "" && $orthanc['ai_api_url'] != "") {
        $result = true;
      } else {
        $result = false;
      }

      if($result) {
        // SSRF protection: validate ai_api_url is a public https URL
        if (!$this->isSafeUrl($orthanc['ai_api_url'])) {
             $output = array('message' => 'error', 'code' => '400', 'desc' => 'Invalid or insecure API URL');
             echo json_encode(htmlspecialchars_array($output));
             exit();
        }

        $curl = curl_init();
        curl_setopt ($curl, CURLOPT_URL, $orthanc['ai_api_url']);
        curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array(
          'Content-Type: application/json',
          'Authorization: Bearer ' . $orthanc['ai_api_key']
        ));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $resp = curl_exec($curl);
        curl_close($curl);
        $response = json_decode($resp, true);

        if(isset($response['error'])) {
          $message = 'error';
          $code = '401';
        } else {
          $message = 'sukses';
          $code = '200';
        }
      } else {
        $message = 'error';
        $code = '201';
      }
      $output = array(
       'message' => $message,
       'code'  => $code
      );
      echo json_encode(htmlspecialchars_array($output));
      exit();
    }

    private function _orthancCfg()
    {
      return [
        'server' => rtrim(trim((string) $this->settings->get('orthanc.server')), '/'),
        'username' => (string) $this->settings->get('orthanc.username'),
        'password' => (string) $this->settings->get('orthanc.password'),
      ];
    }

    private function _orthancApi($orthanc, $method, $path, $body = null, array $headers = [], $timeout = 12, $connectTimeout = 4)
    {
      static $offlineServers = [];

      if (empty($orthanc['server'])) {
        return ['ok' => false, 'http' => 0, 'body' => '', 'json' => null, 'error' => 'Server Orthanc belum diatur di Orthanc -> Settings.'];
      }
      $srv = rtrim($orthanc['server'], '/');
      if (!empty($offlineServers[$srv])) {
        return ['ok' => false, 'http' => 0, 'body' => '', 'json' => null, 'error' => 'Server Orthanc tidak terjangkau: ' . $srv];
      }

      $url = $srv . '/' . ltrim($path, '/');
      $options = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_TIMEOUT => (int) $timeout,
        CURLOPT_CONNECTTIMEOUT => max(1, (int) $connectTimeout),
      ];
      if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = $body;
      }
      if (!empty($headers)) {
        $options[CURLOPT_HTTPHEADER] = $headers;
      }
      $curl = $this->setupCurl($url, $orthanc, $options);
      $resp = curl_exec($curl);
      $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
      $curlErrno = curl_errno($curl);
      $curlError = curl_error($curl);
      curl_close($curl);

      if ($curlErrno !== 0) {
        $offlineServers[$srv] = true;
        $errInfo = $this->getCurlErrorMessage($curlErrno, $curlError);
        return ['ok' => false, 'http' => 0, 'body' => '', 'json' => null, 'error' => $errInfo['message']];
      }

      $respStr = is_string($resp) ? $resp : '';
      $decoded = json_decode($respStr, true);
      if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'http' => $httpCode, 'body' => $respStr, 'json' => is_array($decoded) ? $decoded : null, 'error' => ''];
      }
      $httpErr = $this->getHttpErrorMessage($httpCode, $respStr);
      $errMsg = $httpErr['message'];
      if (is_array($decoded)) {
        $detail = trim((string) ($decoded['Details'] ?? $decoded['Message'] ?? ''));
        if ($detail !== '') {
          $errMsg .= ' (' . $detail . ')';
        }
      }
      return ['ok' => false, 'http' => $httpCode, 'body' => $respStr, 'json' => is_array($decoded) ? $decoded : null, 'error' => $errMsg];
    }

    private function _normalizeNoRawat($no_rawat)
    {
      $s = trim((string) $no_rawat);
      if ($s === '') {
        return '';
      }
      if (strpos($s, '/') !== false) {
        return $s;
      }
      if (function_exists('revertNorawat')) {
        return revertNorawat($s);
      }
      if (preg_match('/^(\d{4})(\d{2})(\d{2})(\d{6})$/', $s, $m)) {
        return $m[1] . '/' . $m[2] . '/' . $m[3] . '/' . $m[4];
      }
      return $s;
    }

    private function _formatOrthancStudySummary(array $study, $matchReason = '')
    {
      $main = isset($study['MainDicomTags']) && is_array($study['MainDicomTags']) ? $study['MainDicomTags'] : [];
      $pat = isset($study['PatientMainDicomTags']) && is_array($study['PatientMainDicomTags']) ? $study['PatientMainDicomTags'] : [];
      $rawMod = $study['ModalitiesInStudy'] ?? ($main['ModalitiesInStudy'] ?? []);
      $modality = is_array($rawMod) ? implode(', ', array_filter($rawMod)) : str_replace('\\', ', ', (string) $rawMod);
      $rawDate = (string) ($main['StudyDate'] ?? '');
      $rawTime = (string) ($main['StudyTime'] ?? '');

      return [
        'ID' => (string) ($study['ID'] ?? ''),
        'PatientID' => (string) ($pat['PatientID'] ?? '-'),
        'PatientName' => (string) ($pat['PatientName'] ?? '-'),
        'AccessionNumber' => trim((string) ($main['AccessionNumber'] ?? '')),
        'StudyInstanceUID' => (string) ($main['StudyInstanceUID'] ?? ''),
        'RawStudyDate' => $rawDate,
        'StudyDate' => $this->formatDicomDate($rawDate),
        'StudyTime' => $this->formatDicomTime($rawTime),
        'SortKey' => $rawDate . str_pad(preg_replace('/[^0-9]/', '', $rawTime), 6, '0'),
        'StudyDescription' => (string) ($main['StudyDescription'] ?? 'Radiografi DICOM'),
        'Modality' => $modality !== '' ? $modality : 'DX',
        'Series' => isset($study['Series']) && is_array($study['Series']) ? $study['Series'] : [],
        'SeriesCount' => count($study['Series'] ?? []),
        'match_reason' => $matchReason,
      ];
    }

    private function _findOrthancStudies($orthanc, array $query, $limit = 20)
    {
      $payload = [
        'Level' => 'Study',
        'Expand' => true,
        'Query' => $query === [] ? new \stdClass() : $query,
        'Limit' => (int) $limit,
      ];
      $res = $this->_orthancApi($orthanc, 'POST', '/tools/find', json_encode($payload), ['Content-Type: application/json']);
      if (!$res['ok'] && $query === []) {
        $res = $this->_orthancApi($orthanc, 'GET', '/studies?expand&limit=' . (int) $limit);
      }
      if (!$res['ok'] || !is_array($res['json'])) {
        return ['ok' => $res['ok'], 'error' => $res['error'], 'studies' => []];
      }
      $list = [];
      foreach ($res['json'] as $st) {
        if (is_array($st) && !empty($st['ID'])) {
          $list[] = $st;
        }
      }
      return ['ok' => true, 'error' => '', 'studies' => $list];
    }

    private function _findOrthancPatientById($orthanc, $patientId)
    {
      $patientId = trim((string) $patientId);
      if ($patientId === '') {
        return null;
      }

      $payload = json_encode([
        'Level' => 'Patient',
        'Expand' => true,
        'Query' => ['PatientID' => $patientId],
        'Limit' => 10,
      ]);
      $res = $this->_orthancApi($orthanc, 'POST', '/tools/find', $payload, ['Content-Type: application/json'], 8);
      if (!$res['ok'] || !is_array($res['json'])) {
        return null;
      }

      foreach ($res['json'] as $pat) {
        if (!is_array($pat)) {
          continue;
        }
        $tags = $pat['MainDicomTags'] ?? [];
        if (trim((string) ($tags['PatientID'] ?? '')) === $patientId) {
          return $pat;
        }
      }

      return null;
    }

    private function _modifyOrthancStudyIdentity($orthanc, $studyId, $patientId, $patientName, $accessionNumber)
    {
      $targetPid = trim((string) $patientId);
      $targetName = strtoupper(trim((string) $patientName));
      $targetAcsn = trim((string) $accessionNumber);

      $curMain = [];
      $curPat = [];
      $curPid = '';
      $curName = '';
      $curAcsn = '';

      $curStudyRes = $this->_orthancApi($orthanc, 'GET', '/studies/' . rawurlencode((string) $studyId), null, [], 8);
      if ($curStudyRes['ok'] && is_array($curStudyRes['json'])) {
        $curMain = is_array($curStudyRes['json']['MainDicomTags'] ?? null) ? $curStudyRes['json']['MainDicomTags'] : [];
        $curPat = is_array($curStudyRes['json']['PatientMainDicomTags'] ?? null) ? $curStudyRes['json']['PatientMainDicomTags'] : [];
        $curPid = trim((string) ($curPat['PatientID'] ?? ''));
        $curName = strtoupper(trim((string) ($curPat['PatientName'] ?? '')));
        $curAcsn = trim((string) ($curMain['AccessionNumber'] ?? ''));

        $pidSame = ($targetPid === '' || $curPid === $targetPid);
        $nameSame = ($targetName === '' || $curName === $targetName);
        $acsnSame = ($targetAcsn === '' || $curAcsn === $targetAcsn);
        if ($pidSame && $nameSame && $acsnSame) {
          return ['ok' => true, 'studyId' => $studyId, 'error' => '', 'unchanged' => true];
        }
      }

      $replace = [];
      $remove = [];

      if ($targetPid === '' || $curPid === $targetPid) {
        // Case 1: Studi sudah berada di PatientID target — hindari menimpa tag pasien agar Orthanc 1.13+ tidak menolak studi ganda
        if ($targetName !== '' && $curName !== $targetName && $targetPid !== '') {
          $existingPat = $this->_findOrthancPatientById($orthanc, $targetPid);
          $studyCount = is_array($existingPat) ? count((array) ($existingPat['Studies'] ?? [])) : 0;
          if ($studyCount <= 1) {
            $replace['PatientID'] = $targetPid;
            $replace['PatientName'] = $targetName;
          }
        }
        if ($targetAcsn !== '' && $curAcsn !== $targetAcsn) {
          $replace['AccessionNumber'] = $targetAcsn;
        }
        if (empty($replace)) {
          return ['ok' => true, 'studyId' => $studyId, 'error' => '', 'unchanged' => true];
        }
      } else {
        // Case 2: Studi dipindahkan ke PatientID berbeda — samakan seluruh PatientMainDicomTags jika pasien target sudah ada di Orthanc
        $existingPat = $this->_findOrthancPatientById($orthanc, $targetPid);
        if (is_array($existingPat)) {
          $patTags = is_array($existingPat['MainDicomTags'] ?? null) ? $existingPat['MainDicomTags'] : [];
          foreach ($patTags as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
              $replace[$k] = (string) $v;
            }
          }
          $replace['PatientID'] = $targetPid;
          foreach ($curPat as $ck => $cv) {
            if (is_string($ck) && !array_key_exists($ck, $patTags)) {
              $remove[] = $ck;
            }
          }
        } else {
          $replace['PatientID'] = $targetPid;
          if ($targetName !== '') {
            $replace['PatientName'] = $targetName;
          }
        }

        if ($targetAcsn !== '') {
          $replace['AccessionNumber'] = $targetAcsn;
        }
      }

      if (empty($replace)) {
        return ['ok' => false, 'studyId' => $studyId, 'error' => 'Tidak ada tag yang diisi.'];
      }

      // Jangan pakai Keep Study/Series/SOP UID bersamaan dengan KeepSource=false agar Orthanc 1.13+ tidak menghapus satu-satunya salinan studi
      $payload = [
        'Replace' => $replace,
        'KeepSource' => true,
        'Force' => true,
      ];
      if (!empty($remove)) {
        $payload['Remove'] = array_values(array_unique($remove));
      }
      $body = json_encode($payload);
      $res = $this->_orthancApi($orthanc, 'POST', '/studies/' . rawurlencode($studyId) . '/modify', $body, ['Content-Type: application/json'], 25);

      if (!$res['ok']) {
        return ['ok' => false, 'studyId' => $studyId, 'error' => $res['error'] ?: 'Gagal memperbarui tag studi di Orthanc.'];
      }

      $newId = (is_array($res['json']) && !empty($res['json']['ID'])) ? (string) $res['json']['ID'] : '';
      if ($newId === '') {
        return ['ok' => false, 'studyId' => $studyId, 'error' => 'Orthanc tidak mengembalikan Study ID baru setelah modifikasi.'];
      }

      $verify = $this->_orthancApi($orthanc, 'GET', '/studies/' . rawurlencode($newId), null, [], 8);
      if (!$verify['ok'] || !is_array($verify['json']) || empty($verify['json']['Series'])) {
        return ['ok' => false, 'studyId' => $studyId, 'error' => 'Studi hasil modifikasi tidak terverifikasi di Orthanc; studi asli tetap dipertahankan.'];
      }

      if ($newId !== $studyId) {
        $this->_orthancApi($orthanc, 'DELETE', '/studies/' . rawurlencode($studyId), null, [], 10);
      }

      return ['ok' => true, 'studyId' => $newId, 'error' => ''];
    }

    private function _resolveRadiologyTimestamp($no_rawat, $tgl_periksa = '', $jam_periksa = '')
    {
      $tgl = trim((string) $tgl_periksa);
      $jam = trim((string) $jam_periksa);

      if ($tgl === '' || $tgl === '0000-00-00' || $jam === '' || $jam === '00:00:00') {
        $pr = $this->db('periksa_radiologi')
          ->where('no_rawat', $no_rawat)
          ->desc('tgl_periksa')
          ->desc('jam')
          ->oneArray();
        if (is_array($pr) && !empty($pr['tgl_periksa'])) {
          if ($tgl === '' || $tgl === '0000-00-00') {
            $tgl = (string) $pr['tgl_periksa'];
          }
          if ($jam === '' || $jam === '00:00:00') {
            $jam = (string) ($pr['jam'] ?? '');
          }
        }
      }

      if ($tgl === '' || $tgl === '0000-00-00' || $jam === '' || $jam === '00:00:00') {
        $ord = $this->db('permintaan_radiologi')
          ->where('no_rawat', $no_rawat)
          ->desc('tgl_permintaan')
          ->desc('jam_permintaan')
          ->oneArray();
        if (is_array($ord) && !empty($ord['tgl_permintaan'])) {
          if ($tgl === '' || $tgl === '0000-00-00') {
            $tgl = (string) $ord['tgl_permintaan'];
          }
          if ($jam === '' || $jam === '00:00:00') {
            $jam = (string) ($ord['jam_permintaan'] ?? '');
          }
        }
      }

      if ($tgl === '' || $tgl === '0000-00-00') {
        $tgl = date('Y-m-d');
      }
      if ($jam === '' || $jam === '00:00:00') {
        $jam = date('H:i:s');
      }

      return [$tgl, $jam];
    }

    private function _saveOrthancInstanceToSimrs($orthanc, $instanceId, $no_rawat, $tgl_periksa = '', $jam_periksa = '')
    {
      if (!preg_match('/^[a-f0-9-]+$/i', (string) $instanceId)) {
        return ['ok' => false, 'skipped' => false, 'message' => 'ID instance Orthanc tidak valid.', 'image' => ''];
      }

      $no_rawat = $this->_normalizeNoRawat($no_rawat);
      if ($no_rawat === '') {
        return ['ok' => false, 'skipped' => false, 'message' => 'No. Rawat tidak valid.', 'image' => ''];
      }

      list($tgl_periksa, $jam_periksa) = $this->_resolveRadiologyTimestamp($no_rawat, $tgl_periksa, $jam_periksa);

      $dir = WEBAPPS_PATH . '/radiologi/pages/upload';
      if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
      }
      $cleanNr = preg_replace('/[^0-9A-Za-z]/', '', (string) $no_rawat);
      $shortInst = substr(preg_replace('/[^a-f0-9]/i', '', (string) $instanceId), 0, 16);
      $filename = 'orth_' . ($cleanNr !== '' ? $cleanNr . '_' : '') . $shortInst . '.png';
      $relPath = 'pages/upload/' . $filename;
      $new_image_path = $dir . '/' . $filename;

      $existing = $this->db('gambar_radiologi')
        ->where('no_rawat', $no_rawat)
        ->where('lokasi_gambar', $relPath)
        ->oneArray();
      if (is_array($existing) && !empty($existing) && is_file($new_image_path)) {
        return [
          'ok' => true,
          'skipped' => true,
          'message' => 'Gambar ini sudah pernah disimpan ke SIMRS.',
          'image' => $relPath
        ];
      }

      $imgRes = $this->_orthancApi($orthanc, 'GET', '/instances/' . rawurlencode($instanceId) . '/rendered', null, [], 20);
      if (!$imgRes['ok'] || $imgRes['body'] === '') {
        $imgRes = $this->_orthancApi($orthanc, 'GET', '/instances/' . rawurlencode($instanceId) . '/preview', null, [], 20);
      }
      if (!$imgRes['ok'] || $imgRes['body'] === '') {
        return ['ok' => false, 'skipped' => false, 'message' => 'Gagal mengunduh gambar dari Orthanc: ' . $imgRes['error'], 'image' => ''];
      }

      if (!is_file($new_image_path) && file_put_contents($new_image_path, $imgRes['body']) === false) {
        return ['ok' => false, 'skipped' => false, 'message' => 'Gagal menulis file PNG ke folder ' . $dir, 'image' => ''];
      }

      if (!is_array($existing) || empty($existing)) {
        try {
          $this->db('gambar_radiologi')->save([
            'no_rawat' => $no_rawat,
            'tgl_periksa' => $tgl_periksa,
            'jam' => $jam_periksa,
            'lokasi_gambar' => $relPath
          ]);
        } catch (\Throwable $e) {
          $recheck = $this->db('gambar_radiologi')
            ->where('no_rawat', $no_rawat)
            ->where('lokasi_gambar', $relPath)
            ->oneArray();
          if (is_array($recheck) && !empty($recheck)) {
            return [
              'ok' => true,
              'skipped' => true,
              'message' => 'Gambar ini sudah tersimpan di SIMRS.',
              'image' => $relPath
            ];
          }
          return ['ok' => false, 'skipped' => false, 'message' => 'Gagal menyimpan record gambar_radiologi: ' . $e->getMessage(), 'image' => ''];
        }
      }

      return [
        'ok' => true,
        'skipped' => false,
        'message' => 'Hasil PACS telah disimpan ke server SIMRS',
        'image' => $relPath
      ];
    }

    private function _saveOrthancStudyAllSeriesToSimrs($orthanc, $studyId, $no_rawat, $tgl_periksa = '', $jam_periksa = '')
    {
      if (!preg_match('/^[a-f0-9-]+$/i', (string) $studyId)) {
        return ['ok' => false, 'saved_count' => 0, 'skipped_count' => 0, 'errors' => ['Study ID tidak valid'], 'message' => 'Study ID tidak valid.'];
      }

      $stRes = $this->_orthancApi($orthanc, 'GET', '/studies/' . rawurlencode($studyId));
      if (!$stRes['ok'] || !is_array($stRes['json']['Series'] ?? null)) {
        return ['ok' => false, 'saved_count' => 0, 'skipped_count' => 0, 'errors' => [$stRes['error'] ?: 'Series tidak ditemukan'], 'message' => 'Gagal memuat series studi Orthanc: ' . ($stRes['error'] ?: 'kosong')];
      }

      $saved = 0;
      $skipped = 0;
      $errors = [];

      foreach ($stRes['json']['Series'] as $serId) {
        $serRes = $this->_orthancApi($orthanc, 'GET', '/series/' . rawurlencode((string) $serId));
        if (!$serRes['ok'] || !is_array($serRes['json']['Instances'] ?? null)) {
          continue;
        }
        $instances = array_values(array_filter($serRes['json']['Instances'], 'is_string'));
        $cnt = count($instances);
        if ($cnt === 0) {
          continue;
        }

        // Guard CBCT / CT 3D multi-slice (> 10 instance): ambil 1 slice tengah agar tidak membanjiri RME
        if ($cnt > 10) {
          $targets = [$instances[(int) floor($cnt / 2)]];
        } else {
          $targets = $instances;
        }

        foreach ($targets as $instId) {
          $sv = $this->_saveOrthancInstanceToSimrs($orthanc, $instId, $no_rawat, $tgl_periksa, $jam_periksa);
          if (!empty($sv['ok'])) {
            if (!empty($sv['skipped'])) {
              $skipped++;
            } else {
              $saved++;
            }
          } else {
            $errors[] = $sv['message'] ?? 'Gagal simpan instance';
          }
        }
      }

      $ok = ($saved > 0 || $skipped > 0);
      if ($saved > 0 && $skipped > 0) {
        $msg = "{$saved} citra baru disimpan ke SIMRS ({$skipped} sudah ada sebelumnya).";
      } elseif ($saved > 0) {
        $msg = "{$saved} citra berhasil disimpan ke SIMRS.";
      } elseif ($skipped > 0) {
        $msg = "Seluruh {$skipped} citra pada studi ini sudah tersimpan sebelumnya di SIMRS.";
      } else {
        $msg = 'Tidak ada citra yang berhasil disimpan' . (!empty($errors) ? ': ' . $errors[0] : '.');
      }

      return [
        'ok' => $ok,
        'saved_count' => $saved,
        'skipped_count' => $skipped,
        'errors' => $errors,
        'message' => $msg,
      ];
    }

    public function getBridgingOrthanc($no_rawat, $status='', $tgl_periksa='', $jam='')
    {
      $this->_addHeaderFiles();

      $orthancCfg = $this->_orthancCfg();
      $orthanc = $orthancCfg['server'];
      $no_rawat_raw = $this->_normalizeNoRawat($no_rawat);
      $no_rawat_conv = convertNorawat($no_rawat_raw);
      $no_rkm_medis = (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat_raw);
      $nm_pasien = (string) $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);

      $orders = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat_raw)
        ->desc('tgl_permintaan')
        ->desc('jam_permintaan')
        ->toArray();
      if (!is_array($orders)) {
        $orders = [];
      }
      $defaultNoorder = !empty($orders[0]['noorder']) ? (string) $orders[0]['noorder'] : '';

      $pacs = [
        'data' => $no_rkm_medis,
        'patientUUID' => '',
        'Studies' => '',
        'Series' => '',
        'Instances' => [],
      ];

      $orthancOnline = false;
      $orthancError = '';
      $matchedStudiesMap = [];
      $recentStudies = [];

      $sysRes = $this->_orthancApi($orthancCfg, 'GET', '/system', null, [], 5);
      if (!$sysRes['ok']) {
        $orthancError = $sysRes['error'];
      } else {
        $orthancOnline = true;

        // 1. Cari studi berdasarkan AccessionNumber = noorder permintaan radiologi
        foreach ($orders as $ord) {
          $noo = trim((string) ($ord['noorder'] ?? ''));
          if ($noo === '') {
            continue;
          }
          $byOrder = $this->_findOrthancStudies($orthancCfg, ['AccessionNumber' => $noo], 10);
          foreach ($byOrder['studies'] as $st) {
            $row = $this->_formatOrthancStudySummary($st, 'Cocok No. Order (' . $noo . ')');
            $matchedStudiesMap[$row['ID']] = $row;
          }
        }

        // 1b. Cari juga berdasarkan No. Rawat (kebiasaan Mini PACS) di AccessionNumber atau PatientID
        foreach (array_values(array_unique(array_filter([$no_rawat_raw, $no_rawat_conv]))) as $nrKey) {
          foreach (['AccessionNumber', 'PatientID'] as $nrField) {
            $byNr = $this->_findOrthancStudies($orthancCfg, [$nrField => $nrKey], 10);
            foreach ($byNr['studies'] as $st) {
              $id = (string) ($st['ID'] ?? '');
              if ($id !== '' && !isset($matchedStudiesMap[$id])) {
                $matchedStudiesMap[$id] = $this->_formatOrthancStudySummary($st, 'Cocok No. Rawat (' . $nrKey . ')');
              }
            }
          }
        }

        // 2. Cari studi berdasarkan PatientID (No. RM)
        if ($no_rkm_medis !== '') {
          $pidCands = array_values(array_unique(array_filter([
            $no_rkm_medis,
            ltrim($no_rkm_medis, '0'),
            str_pad($no_rkm_medis, 6, '0', STR_PAD_LEFT),
          ])));
          foreach ($pidCands as $pid) {
            $byPat = $this->_findOrthancStudies($orthancCfg, ['PatientID' => $pid], 15);
            foreach ($byPat['studies'] as $st) {
              $id = (string) ($st['ID'] ?? '');
              if ($id === '') {
                continue;
              }
              if (isset($matchedStudiesMap[$id])) {
                $matchedStudiesMap[$id]['match_reason'] = 'Cocok No. Order & No. RM';
              } else {
                $matchedStudiesMap[$id] = $this->_formatOrthancStudySummary($st, 'Cocok No. RM');
              }
            }
          }
        }

        // 3. Muat daftar studi terbaru di Orthanc untuk penautan manual (seperti PacsBrowser)
        $recentRes = $this->_findOrthancStudies($orthancCfg, [], 20);
        foreach ($recentRes['studies'] as $st) {
          $summary = $this->_formatOrthancStudySummary($st, '');
          $summary['is_matched'] = isset($matchedStudiesMap[$summary['ID']]);
          $firstInst = '';
          if (!empty($summary['Series'][0])) {
            $serRes = $this->_orthancApi($orthancCfg, 'GET', '/series/' . rawurlencode((string) $summary['Series'][0]), null, [], 5, 2);
            if ($serRes['ok'] && !empty($serRes['json']['Instances'][0])) {
              $firstInst = (string) $serRes['json']['Instances'][0];
            }
          }
          $summary['first_instance_id'] = $firstInst;
          $recentStudies[] = $summary;
        }
        usort($recentStudies, function ($a, $b) {
          return strcmp($b['SortKey'], $a['SortKey']);
        });
      }

      $matchedStudies = array_values($matchedStudiesMap);
      usort($matchedStudies, function ($a, $b) {
        return strcmp($b['SortKey'], $a['SortKey']);
      });

      $requestedStudy = isset($_GET['study']) ? trim((string) $_GET['study']) : '';
      $activeStudyId = '';
      if ($requestedStudy !== '' && preg_match('/^[a-f0-9-]+$/i', $requestedStudy)) {
        $activeStudyId = $requestedStudy;
      } elseif (!empty($matchedStudies[0]['ID'])) {
        $activeStudyId = $matchedStudies[0]['ID'];
      }

      if ($activeStudyId !== '' && $orthancOnline) {
        $pacs['Studies'] = $activeStudyId;
        $stRes = $this->_orthancApi($orthancCfg, 'GET', '/studies/' . rawurlencode($activeStudyId));
        if ($stRes['ok'] && is_array($stRes['json']['Series'] ?? null)) {
          $pacs['Series'] = json_encode($stRes['json']['Series']);
          foreach ($stRes['json']['Series'] as $serId) {
            $serRes = $this->_orthancApi($orthancCfg, 'GET', '/series/' . rawurlencode((string) $serId));
            if ($serRes['ok'] && is_array($serRes['json'])) {
              $pacs['Instances'][] = $serRes['json'];
            }
          }
        }
      }

      $ssResp = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat_raw)->oneArray();
      $idImagingStudy = isset_or($ssResp['id_imaging_study'], '');

      $this->tpl->set('pacs', $pacs);
      $this->tpl->set('orthanc', $orthanc);
      $this->tpl->set('orthanc_online', $orthancOnline);
      $this->tpl->set('orthanc_error', $orthancError);
      $this->tpl->set('no_rawat', $no_rawat_raw);
      $this->tpl->set('no_rawat_conv', $no_rawat_conv);
      $this->tpl->set('no_rkm_medis', $no_rkm_medis);
      $this->tpl->set('nm_pasien', $nm_pasien);
      $this->tpl->set('orders', $orders);
      $this->tpl->set('default_noorder', $defaultNoorder);
      $this->tpl->set('matched_studies', $matchedStudies);
      $this->tpl->set('recent_studies', $recentStudies);
      $this->tpl->set('active_study_id', $activeStudyId);
      $this->tpl->set('id_imaging_study', $idImagingStudy);
      $this->tpl->set('satusehat_imaging_mode', (string) ($this->settings->get('satu_sehat.imaging') ?: 'orthanc'));
      $this->tpl->set('status', $status);
      $this->tpl->set('tgl_periksa', $tgl_periksa);
      $this->tpl->set('jam', $jam);

      echo $this->tpl->draw(MODULES.'/orthanc/view/admin/orthanc.html', true);
      exit();
    }

    public function postLinkStudyToOrder()
    {
      header('Content-Type: application/json');
      $studyId = trim((string) ($_POST['study_id'] ?? ''));
      $no_rawat = $this->_normalizeNoRawat($_POST['no_rawat'] ?? '');
      $noorder = trim((string) ($_POST['noorder'] ?? ''));
      $savePreview = ($_POST['save_preview'] ?? '0') === '1';
      $tgl_periksa = trim((string) ($_POST['tgl_periksa'] ?? ''));
      $jam_periksa = trim((string) ($_POST['jam_periksa'] ?? ''));

      if (!preg_match('/^[a-f0-9-]+$/i', $studyId) || $no_rawat === '') {
        echo json_encode(['success' => false, 'message' => 'Study ID atau No. Rawat tidak valid.']);
        exit();
      }

      $no_rkm_medis = (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = (string) $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      if ($noorder === '') {
        $ord = $this->db('permintaan_radiologi')->where('no_rawat', $no_rawat)->desc('tgl_permintaan')->oneArray();
        $noorder = trim((string) ($ord['noorder'] ?? ''));
      }
      $acsnTag = $noorder !== '' ? $noorder : $no_rawat;

      $orthanc = $this->_orthancCfg();
      $mod = $this->_modifyOrthancStudyIdentity($orthanc, $studyId, $no_rkm_medis, $nm_pasien, $acsnTag);
      if (!$mod['ok']) {
        echo json_encode(['success' => false, 'message' => $mod['error']]);
        exit();
      }

      $newStudyId = $mod['studyId'];
      $previewMsg = '';
      if ($savePreview) {
        $svAll = $this->_saveOrthancStudyAllSeriesToSimrs($orthanc, $newStudyId, $no_rawat, $tgl_periksa, $jam_periksa);
        $previewMsg = $svAll['ok'] ? (' & ' . $svAll['message']) : (' (' . $svAll['message'] . ')');
      }

      echo json_encode([
        'success' => true,
        'studyId' => $newStudyId,
        'noorder' => $noorder,
        'message' => 'Studi DICOM berhasil ditautkan ke ' . $nm_pasien . ' (RM ' . $no_rkm_medis . ($noorder !== '' ? ', Order ' . $noorder : '') . ')' . $previewMsg,
      ]);
      exit();
    }

    public function postSaveStudyAllToSimrs()
    {
      header('Content-Type: application/json');
      $studyId = trim((string) ($_POST['study_id'] ?? ''));
      $no_rawat = $this->_normalizeNoRawat($_POST['no_rawat'] ?? '');
      $tgl_periksa = trim((string) ($_POST['tgl_periksa'] ?? ''));
      $jam_periksa = trim((string) ($_POST['jam_periksa'] ?? ''));

      if (!preg_match('/^[a-f0-9-]+$/i', $studyId) || $no_rawat === '') {
        echo json_encode(['success' => false, 'message' => 'Study ID atau No. Rawat tidak valid.']);
        exit();
      }

      $res = $this->_saveOrthancStudyAllSeriesToSimrs($this->_orthancCfg(), $studyId, $no_rawat, $tgl_periksa, $jam_periksa);
      echo json_encode([
        'success' => $res['ok'],
        'saved_count' => $res['saved_count'],
        'skipped_count' => $res['skipped_count'],
        'message' => $res['message'],
      ]);
      exit();
    }

    public function postUploadDicom()
    {
      header('Content-Type: application/json');
      $files = [];
      if (!empty($_FILES['dicom_files']) && is_array($_FILES['dicom_files']['name'] ?? null)) {
        $cnt = count($_FILES['dicom_files']['name']);
        for ($i = 0; $i < $cnt; $i++) {
          $files[] = [
            'name' => $_FILES['dicom_files']['name'][$i] ?? '',
            'tmp_name' => $_FILES['dicom_files']['tmp_name'][$i] ?? '',
            'error' => $_FILES['dicom_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $_FILES['dicom_files']['size'][$i] ?? 0,
          ];
        }
      } elseif (!empty($_FILES['dicom_file']) && isset($_FILES['dicom_file']['tmp_name'])) {
        $files[] = $_FILES['dicom_file'];
      }

      if (empty($files)) {
        echo json_encode(['success' => false, 'message' => 'Pilih file DICOM (.dcm) terlebih dahulu.']);
        exit();
      }

      $orthanc = $this->_orthancCfg();
      $no_rawat = $this->_normalizeNoRawat($_POST['no_rawat'] ?? '');
      $noorder = trim((string) ($_POST['noorder'] ?? ''));
      $autoTag = ($_POST['auto_tag'] ?? '1') === '1';
      $savePreview = ($_POST['save_preview'] ?? '0') === '1';
      $tgl_periksa = trim((string) ($_POST['tgl_periksa'] ?? ''));
      $jam_periksa = trim((string) ($_POST['jam_periksa'] ?? ''));

      $uploadedCount = 0;
      $failedCount = 0;
      $errors = [];
      $studyIds = [];
      $lastInstanceId = '';

      foreach ($files as $file) {
        $fname = (string) ($file['name'] ?? 'dicom');
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
          $failedCount++;
          $errors[] = $fname . ': upload error kode ' . (int) ($file['error'] ?? -1);
          continue;
        }
        if ((int) ($file['size'] ?? 0) > 52428800) {
          $failedCount++;
          $errors[] = $fname . ': ukuran melebihi 50 MB';
          continue;
        }
        $binary = @file_get_contents((string) ($file['tmp_name'] ?? ''));
        if ($binary === false || $binary === '') {
          $failedCount++;
          $errors[] = $fname . ': file kosong atau tidak dapat dibaca';
          continue;
        }
        $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
        $hasDicmMagic = (strlen($binary) > 132 && substr($binary, 128, 4) === 'DICM');
        if ($ext !== 'dcm' && !$hasDicmMagic) {
          $failedCount++;
          $errors[] = $fname . ': bukan format DICOM (.dcm) yang valid';
          continue;
        }

        $upRes = $this->_orthancApi($orthanc, 'POST', '/instances', $binary, ['Content-Type: application/dicom'], 45);
        if (!$upRes['ok'] || !is_array($upRes['json'])) {
          $failedCount++;
          $errors[] = $fname . ': ' . ($upRes['error'] ?: substr(strip_tags($upRes['body']), 0, 150));
          continue;
        }

        $uploadedCount++;
        $lastInstanceId = (string) ($upRes['json']['ID'] ?? '');
        $parentStudy = (string) ($upRes['json']['ParentStudy'] ?? '');
        if ($parentStudy !== '') {
          $studyIds[$parentStudy] = $parentStudy;
        }
      }

      if ($uploadedCount === 0) {
        echo json_encode([
          'success' => false,
          'uploaded_count' => 0,
          'failed_count' => $failedCount,
          'errors' => $errors,
          'message' => !empty($errors) ? $errors[0] : 'Gagal mengunggah file DICOM.',
        ]);
        exit();
      }

      $finalStudyIds = [];
      if ($autoTag && $no_rawat !== '' && !empty($studyIds)) {
        $no_rkm_medis = (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
        $nm_pasien = (string) $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
        if ($noorder === '') {
          $ord = $this->db('permintaan_radiologi')->where('no_rawat', $no_rawat)->desc('tgl_permintaan')->oneArray();
          $noorder = trim((string) ($ord['noorder'] ?? ''));
        }
        foreach ($studyIds as $sid) {
          $mod = $this->_modifyOrthancStudyIdentity($orthanc, $sid, $no_rkm_medis, $nm_pasien, $noorder);
          $finalStudyIds[] = $mod['ok'] ? $mod['studyId'] : $sid;
        }
      } else {
        $finalStudyIds = array_values($studyIds);
      }

      $previewNote = '';
      if ($savePreview && $no_rawat !== '' && !empty($finalStudyIds)) {
        $savedSum = 0;
        foreach (array_unique($finalStudyIds) as $fsid) {
          $svAll = $this->_saveOrthancStudyAllSeriesToSimrs($orthanc, $fsid, $no_rawat, $tgl_periksa, $jam_periksa);
          $savedSum += (int) ($svAll['saved_count'] ?? 0);
        }
        if ($savedSum > 0) {
          $previewNote = " ({$savedSum} preview disimpan ke SIMRS)";
        }
      }

      $firstStudy = $finalStudyIds[0] ?? '';
      echo json_encode([
        'success' => true,
        'uploaded_count' => $uploadedCount,
        'failed_count' => $failedCount,
        'studyId' => $firstStudy,
        'instanceId' => $lastInstanceId,
        'noorder' => $noorder,
        'errors' => $errors,
        'message' => "{$uploadedCount} file DICOM berhasil diunggah ke Orthanc"
          . ($autoTag && $no_rawat !== '' ? ' & ditautkan ke pasien' : '')
          . $previewNote
          . ($failedCount > 0 ? " ({$failedCount} gagal)" : '.'),
      ]);
      exit();
    }

    private function _indexOrthancStudiesBulk($orthanc)
    {
      $sys = $this->_orthancApi($orthanc, 'GET', '/system', null, [], 5, 2);
      if (!$sys['ok']) {
        return ['online' => false, 'error' => $sys['error'], 'system' => null, 'byAcsn' => [], 'byPid' => [], 'all' => []];
      }

      $found = $this->_findOrthancStudies($orthanc, [], 150);
      $byAcsn = [];
      $byPid = [];
      $all = [];

      foreach ($found['studies'] as $st) {
        $sum = $this->_formatOrthancStudySummary($st, '');
        $all[] = $sum;

        $acsnKey = strtoupper(trim((string) ($sum['AccessionNumber'] ?? '')));
        if ($acsnKey !== '') {
          $byAcsn[$acsnKey][] = $sum;
          $acsnCompact = preg_replace('/[^0-9A-Z]/', '', $acsnKey);
          if ($acsnCompact !== '' && $acsnCompact !== $acsnKey) {
            $byAcsn[$acsnCompact][] = $sum;
          }
        }

        $pidRaw = trim((string) ($sum['PatientID'] ?? ''));
        if ($pidRaw !== '' && $pidRaw !== '-') {
          $pidTrim = ltrim($pidRaw, '0');
          $pidPad = str_pad($pidRaw, 6, '0', STR_PAD_LEFT);
          $pidCompact = preg_replace('/[^0-9A-Za-z]/', '', $pidRaw);
          foreach (array_unique([$pidRaw, strtoupper($pidRaw), $pidTrim, $pidPad, $pidCompact, strtoupper($pidCompact)]) as $pk) {
            if ($pk !== '') {
              $byPid[$pk][] = $sum;
            }
          }
        }
      }

      usort($all, function ($a, $b) {
        return strcmp($b['SortKey'], $a['SortKey']);
      });

      return [
        'online' => true,
        'error' => '',
        'system' => $sys['json'],
        'byAcsn' => $byAcsn,
        'byPid' => $byPid,
        'all' => $all,
      ];
    }

    private function _matchOrderToOrthancStudies(array $ord, array $byAcsn, array $byPid, array $excludeIds = [])
    {
      $matched = [];
      $seen = [];

      $noorder = strtoupper(trim((string) ($ord['noorder'] ?? '')));
      if ($noorder !== '' && !empty($byAcsn[$noorder])) {
        foreach ($byAcsn[$noorder] as $st) {
          $sid = (string) ($st['ID'] ?? '');
          if ($sid !== '' && !isset($seen[$sid])) {
            $st['match_reason'] = 'Cocok No. Order';
            $matched[] = $st;
            $seen[$sid] = true;
          }
        }
        if (!empty($matched)) {
          return $matched;
        }
      }

      $nrRaw = strtoupper(trim((string) ($ord['no_rawat'] ?? '')));
      $nrCompact = preg_replace('/[^0-9A-Z]/', '', $nrRaw);
      foreach (array_unique(array_filter([$nrRaw, $nrCompact])) as $nrKey) {
        foreach (($byAcsn[$nrKey] ?? []) as $st) {
          $sid = (string) ($st['ID'] ?? '');
          if ($sid !== '' && !isset($seen[$sid]) && !isset($excludeIds[$sid])) {
            $st['match_reason'] = 'Cocok No. Rawat';
            $matched[] = $st;
            $seen[$sid] = true;
          }
        }
        foreach (($byPid[$nrKey] ?? []) as $st) {
          $sid = (string) ($st['ID'] ?? '');
          if ($sid !== '' && !isset($seen[$sid]) && !isset($excludeIds[$sid])) {
            $st['match_reason'] = 'Cocok No. Rawat (PatientID)';
            $matched[] = $st;
            $seen[$sid] = true;
          }
        }
      }
      if (!empty($matched)) {
        return $matched;
      }

      $rm = trim((string) ($ord['no_rkm_medis'] ?? ''));
      if ($rm !== '') {
        $cands = [];
        foreach (array_unique([$rm, ltrim($rm, '0'), str_pad($rm, 6, '0', STR_PAD_LEFT)]) as $rk) {
          foreach (($byPid[$rk] ?? []) as $st) {
            $sid = (string) ($st['ID'] ?? '');
            if ($sid !== '' && !isset($excludeIds[$sid])) {
              $cands[$sid] = $st;
            }
          }
        }
        if (!empty($cands)) {
          $tglOrd = trim((string) ($ord['tgl_permintaan'] ?? $ord['tgl_registrasi'] ?? ''));
          $targetTs = ($tglOrd !== '' && $tglOrd !== '0000-00-00') ? strtotime(substr($tglOrd, 0, 10)) : false;
          if ($targetTs !== false) {
            $best = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($cands as $st) {
              $rawDt = (string) ($st['RawStudyDate'] ?? '');
              if (preg_match('/^\d{8}$/', $rawDt)) {
                $stTs = strtotime(substr($rawDt, 0, 4) . '-' . substr($rawDt, 4, 2) . '-' . substr($rawDt, 6, 2));
                $diff = (int) round(abs($targetTs - $stTs) / 86400);
                if ($diff <= 3 && $diff < $bestDiff) {
                  $bestDiff = $diff;
                  $best = $st;
                }
              }
            }
            if ($best !== null) {
              $best['match_reason'] = 'Cocok No. RM (±3 hari)';
              return [$best];
            }
          } elseif (count($cands) === 1) {
            $one = array_values($cands)[0];
            $one['match_reason'] = 'Cocok No. RM';
            return [$one];
          }
        }
      }

      return [];
    }

    private function _matchOrderToOrthancStudy(array $ord, array $byAcsn, array $byPid, array $excludeIds = [])
    {
      $all = $this->_matchOrderToOrthancStudies($ord, $byAcsn, $byPid, $excludeIds);
      return $all[0] ?? null;
    }

    public function findStudiesForVisit($no_rawat, array $orders = [])
    {
      $orthanc = $this->_orthancCfg();
      if (empty($orthanc['server'])) {
        return ['online' => false, 'studies' => []];
      }

      $sys = $this->_orthancApi($orthanc, 'GET', '/system', null, [], 4, 2);
      if (!$sys['ok']) {
        return ['online' => false, 'studies' => []];
      }

      $no_rawat = $this->_normalizeNoRawat($no_rawat);
      $no_rkm_medis = (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $tgl_reg = (string) $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
      if (empty($orders) && $no_rawat !== '') {
        $orders = $this->db('permintaan_radiologi')
          ->where('no_rawat', $no_rawat)
          ->desc('tgl_permintaan')
          ->toArray();
        if (!is_array($orders)) {
          $orders = [];
        }
      }

      $matchedMap = [];
      $anchorDates = [];
      foreach ($orders as $ord) {
        $noo = trim((string) ($ord['noorder'] ?? ''));
        $tOrd = trim((string) ($ord['tgl_permintaan'] ?? ''));
        if ($tOrd !== '' && $tOrd !== '0000-00-00') {
          $anchorDates[] = strtotime(substr($tOrd, 0, 10));
        }
        if ($noo !== '') {
          $resOrd = $this->_findOrthancStudies($orthanc, ['AccessionNumber' => $noo], 10);
          foreach ($resOrd['studies'] as $st) {
            $sum = $this->_formatOrthancStudySummary($st, 'Cocok No. Order (' . $noo . ')');
            $matchedMap[$sum['ID']] = $sum;
          }
        }
      }

      if (empty($anchorDates) && $tgl_reg !== '' && $tgl_reg !== '0000-00-00') {
        $anchorDates[] = strtotime(substr($tgl_reg, 0, 10));
      }

      $no_rawat_conv = convertNorawat($no_rawat);
      foreach (array_unique(array_filter([$no_rawat, $no_rawat_conv])) as $nrKey) {
        foreach (['AccessionNumber', 'PatientID'] as $nrField) {
          $resNr = $this->_findOrthancStudies($orthanc, [$nrField => $nrKey], 10);
          foreach ($resNr['studies'] as $st) {
            $sum = $this->_formatOrthancStudySummary($st, 'Cocok No. Rawat (' . $nrKey . ')');
            if (!isset($matchedMap[$sum['ID']])) {
              $matchedMap[$sum['ID']] = $sum;
            }
          }
        }
      }

      if ($no_rkm_medis !== '') {
        foreach (array_unique(array_filter([$no_rkm_medis, ltrim($no_rkm_medis, '0'), str_pad($no_rkm_medis, 6, '0', STR_PAD_LEFT)])) as $pid) {
          $resPat = $this->_findOrthancStudies($orthanc, ['PatientID' => $pid], 15);
          foreach ($resPat['studies'] as $st) {
            $sum = $this->_formatOrthancStudySummary($st, 'Cocok No. RM');
            if (isset($matchedMap[$sum['ID']])) {
              continue;
            }
            $rawDt = (string) ($sum['RawStudyDate'] ?? '');
            $withinWindow = empty($anchorDates);
            if (!$withinWindow && preg_match('/^\d{8}$/', $rawDt)) {
              $stTs = strtotime(substr($rawDt, 0, 4) . '-' . substr($rawDt, 4, 2) . '-' . substr($rawDt, 6, 2));
              foreach ($anchorDates as $anc) {
                if ((int) round(abs($anc - $stTs) / 86400) <= 3) {
                  $withinWindow = true;
                  break;
                }
              }
            }
            if ($withinWindow) {
              $matchedMap[$sum['ID']] = $sum;
            }
          }
        }
      }

      $studies = array_values($matchedMap);
      usort($studies, function ($a, $b) {
        return strcmp($b['SortKey'], $a['SortKey']);
      });
      $studies = array_slice($studies, 0, 5);

      foreach ($studies as &$st) {
        $st['series_items'] = [];
        foreach (array_slice((array) ($st['Series'] ?? []), 0, 8) as $serId) {
          $serRes = $this->_orthancApi($orthanc, 'GET', '/series/' . rawurlencode((string) $serId), null, [], 5, 2);
          if (!$serRes['ok'] || !is_array($serRes['json'])) {
            continue;
          }
          $insts = array_values(array_filter((array) ($serRes['json']['Instances'] ?? []), 'is_string'));
          if (empty($insts)) {
            continue;
          }
          $midInst = count($insts) > 10 ? $insts[(int) floor(count($insts) / 2)] : $insts[0];
          $tags = $serRes['json']['MainDicomTags'] ?? [];
          $st['series_items'][] = [
            'series_id' => (string) $serId,
            'series_desc' => (string) ($tags['SeriesDescription'] ?? ($tags['Modality'] ?? 'DICOM')),
            'instances_count' => count($insts),
            'first_instance_id' => $midInst,
          ];
        }
      }
      unset($st);

      return ['online' => true, 'studies' => $studies];
    }

    public function getWorklist()
    {
      $this->_addHeaderFiles();
      $orthanc = $this->_orthancCfg();
      return $this->draw('worklist.html', [
        'tgl_awal' => date('Y-m-d'),
        'tgl_akhir' => date('Y-m-d'),
        'orthanc_server' => $orthanc['server'],
        'satusehat_imaging_mode' => (string) ($this->settings->get('satu_sehat.imaging') ?: 'orthanc'),
      ]);
    }

    private function _fetchWorklistOrders($tgl_awal, $tgl_akhir, $search = '')
    {
      $sql = "SELECT pr.noorder, pr.no_rawat, pr.tgl_permintaan, pr.jam_permintaan, pr.tgl_sampel, pr.jam_sampel,
                     pr.tgl_hasil, pr.jam_hasil, pr.status, pr.informasi_tambahan, pr.diagnosa_klinis,
                     rp.no_rkm_medis, rp.tgl_registrasi, p.nm_pasien, p.no_ktp,
                     d.nm_dokter AS dokter_perujuk_nama, pol.nm_poli
              FROM permintaan_radiologi pr
              JOIN reg_periksa rp ON rp.no_rawat = pr.no_rawat
              JOIN pasien p ON p.no_rkm_medis = rp.no_rkm_medis
              LEFT JOIN dokter d ON d.kd_dokter = pr.dokter_perujuk
              LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
              WHERE pr.tgl_permintaan >= :tgl_awal AND pr.tgl_permintaan <= :tgl_akhir
                AND rp.stts != 'Batal'";
      $params = [':tgl_awal' => $tgl_awal, ':tgl_akhir' => $tgl_akhir];

      if ($search !== '') {
        $sql .= " AND (pr.noorder LIKE :q1 OR pr.no_rawat LIKE :q2 OR rp.no_rkm_medis LIKE :q3 OR p.nm_pasien LIKE :q4)";
        $like = '%' . $search . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
      }
      $sql .= " ORDER BY pr.tgl_permintaan DESC, pr.jam_permintaan DESC LIMIT 200";

      $pdo = $this->core->db()->pdo();
      $stmt = $pdo->prepare($sql);
      $stmt->execute($params);
      $orders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      if (!is_array($orders) || empty($orders)) {
        return [];
      }

      $noorders = array_values(array_unique(array_column($orders, 'noorder')));
      $norawats = array_values(array_unique(array_column($orders, 'no_rawat')));

      $itemsByOrder = [];
      if (!empty($noorders)) {
        $ph = implode(',', array_fill(0, count($noorders), '?'));
        $stItems = $pdo->prepare("SELECT ppl.noorder, jpr.nm_perawatan
                                  FROM permintaan_pemeriksaan_radiologi ppl
                                  JOIN jns_perawatan_radiologi jpr ON jpr.kd_jenis_prw = ppl.kd_jenis_prw
                                  WHERE ppl.noorder IN ($ph)");
        $stItems->execute($noorders);
        foreach ($stItems->fetchAll(\PDO::FETCH_ASSOC) as $it) {
          $itemsByOrder[$it['noorder']][] = $it['nm_perawatan'];
        }
      }

      $periksaByNr = [];
      $gambarCountByNr = [];
      $hasilCountByNr = [];
      $ssByNr = [];
      if (!empty($norawats)) {
        $phNr = implode(',', array_fill(0, count($norawats), '?'));

        $stPer = $pdo->prepare("SELECT no_rawat, tgl_periksa, jam, status FROM periksa_radiologi WHERE no_rawat IN ($phNr) ORDER BY tgl_periksa DESC, jam DESC");
        $stPer->execute($norawats);
        foreach ($stPer->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
          if (!isset($periksaByNr[$pr['no_rawat']])) {
            $periksaByNr[$pr['no_rawat']] = $pr;
          }
        }

        $stGam = $pdo->prepare("SELECT no_rawat, COUNT(*) AS cnt FROM gambar_radiologi WHERE no_rawat IN ($phNr) GROUP BY no_rawat");
        $stGam->execute($norawats);
        foreach ($stGam->fetchAll(\PDO::FETCH_ASSOC) as $g) {
          $gambarCountByNr[$g['no_rawat']] = (int) $g['cnt'];
        }

        $stHas = $pdo->prepare("SELECT no_rawat, COUNT(*) AS cnt FROM hasil_radiologi WHERE no_rawat IN ($phNr) AND TRIM(IFNULL(hasil, '')) != '' GROUP BY no_rawat");
        $stHas->execute($norawats);
        foreach ($stHas->fetchAll(\PDO::FETCH_ASSOC) as $h) {
          $hasilCountByNr[$h['no_rawat']] = (int) $h['cnt'];
        }

        try {
          $stSs = $pdo->prepare("SELECT no_rawat, id_imaging_study, id_rad_diagnostic FROM mlite_satu_sehat_response WHERE no_rawat IN ($phNr)");
          $stSs->execute($norawats);
          foreach ($stSs->fetchAll(\PDO::FETCH_ASSOC) as $s) {
            $ssByNr[$s['no_rawat']] = $s;
          }
        } catch (\Throwable $e) {
        }
      }

      foreach ($orders as &$ord) {
        $nr = $ord['no_rawat'];
        $ord['no_rawat_conv'] = convertNorawat($nr);
        $ord['exam_names'] = $itemsByOrder[$ord['noorder']] ?? [];
        $per = $periksaByNr[$nr] ?? null;
        $ord['tgl_periksa_eff'] = $per['tgl_periksa'] ?? $ord['tgl_permintaan'];
        $ord['jam_periksa_eff'] = $per['jam'] ?? $ord['jam_permintaan'];
        $ord['status_lanjut_eff'] = strtolower((string) ($per['status'] ?? $ord['status'] ?? 'ralan'));
        $ord['gambar_count'] = $gambarCountByNr[$nr] ?? 0;
        $ord['hasil_count'] = $hasilCountByNr[$nr] ?? 0;
        $ord['id_imaging_study'] = (string) ($ssByNr[$nr]['id_imaging_study'] ?? '');
        $ord['id_rad_diagnostic'] = (string) ($ssByNr[$nr]['id_rad_diagnostic'] ?? '');
      }
      unset($ord);

      return $orders;
    }

    public function postWorklistData()
    {
      header('Content-Type: application/json');
      $tgl_awal = trim((string) ($_POST['tgl_awal'] ?? $_GET['tgl_awal'] ?? date('Y-m-d')));
      $tgl_akhir = trim((string) ($_POST['tgl_akhir'] ?? $_GET['tgl_akhir'] ?? date('Y-m-d')));
      $search = trim((string) ($_POST['search'] ?? $_GET['search'] ?? ''));

      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_awal)) {
        $tgl_awal = date('Y-m-d');
      }
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_akhir)) {
        $tgl_akhir = $tgl_awal;
      }
      if ($tgl_awal > $tgl_akhir) {
        $tmp = $tgl_awal;
        $tgl_awal = $tgl_akhir;
        $tgl_akhir = $tmp;
      }

      try {
        $orders = $this->_fetchWorklistOrders($tgl_awal, $tgl_akhir, $search);
      } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Gagal memuat antrean radiologi: ' . $e->getMessage()]);
        exit();
      }

      $orthancCfg = $this->_orthancCfg();
      $idx = $this->_indexOrthancStudiesBulk($orthancCfg);

      $counts = [
        'total' => count($orders),
        'waiting' => 0,
        'in_orthanc' => 0,
        'waiting_expertise' => 0,
        'completed' => 0,
        'unlinked' => 0,
      ];

      $matchedStudyIds = [];
      $matchedByIndex = [];
      if ($idx['online']) {
        // Pass 1: Cocokkan No. Order / No. Rawat secara presisi terlebih dahulu
        foreach ($orders as $k => $ord) {
          $list = $this->_matchOrderToOrthancStudies($ord, $idx['byAcsn'], $idx['byPid'], []);
          if (!empty($list) && strpos((string) ($list[0]['match_reason'] ?? ''), 'Cocok No. RM') !== 0) {
            $matchedByIndex[$k] = $list;
            foreach ($list as $st) {
              $matchedStudyIds[$st['ID']] = true;
            }
          }
        }
        // Pass 2: Untuk order yang belum punya tag Order/Rawat, pasangkan studi RM-only yang belum diklaim order lain
        foreach ($orders as $k => $ord) {
          if (isset($matchedByIndex[$k])) {
            continue;
          }
          $list = $this->_matchOrderToOrthancStudies($ord, [], $idx['byPid'], $matchedStudyIds);
          if (!empty($list)) {
            $matchedByIndex[$k] = $list;
            foreach ($list as $st) {
              $matchedStudyIds[$st['ID']] = true;
            }
          }
        }
      }

      foreach ($orders as $k => &$ord) {
        $list = $matchedByIndex[$k] ?? [];
        $first = $list[0] ?? null;
        $seriesSum = 0;
        $studyIds = [];
        foreach ($list as $st) {
          $studyIds[] = $st['ID'];
          $seriesSum += (int) ($st['SeriesCount'] ?? 0);
        }
        $ord['orthanc_study_id'] = $first ? $first['ID'] : '';
        $ord['orthanc_study_ids'] = $studyIds;
        $ord['orthanc_study_count'] = count($list);
        $ord['orthanc_modality'] = $first ? $first['Modality'] : '';
        $ord['orthanc_series_count'] = $seriesSum;
        $ord['orthanc_match_reason'] = $first ? (string) ($first['match_reason'] ?? '') : '';

        if ($ord['gambar_count'] > 0 && $ord['hasil_count'] > 0) {
          $wf = 'completed';
          $counts['completed']++;
        } elseif ($ord['gambar_count'] > 0) {
          $wf = 'waiting_expertise';
          $counts['waiting_expertise']++;
        } elseif ($ord['orthanc_study_id'] !== '') {
          $wf = 'in_orthanc';
          $counts['in_orthanc']++;
        } else {
          $wf = 'waiting';
          $counts['waiting']++;
        }
        $ord['workflow_status'] = $wf;
      }
      unset($ord);

      // Cari studi Orthanc yang AccessionNumber-nya belum cocok order/no_rawat mana pun di DB
      $unlinked = [];
      if ($idx['online'] && !empty($idx['all'])) {
        $acsnSet = [];
        foreach ($idx['all'] as $st) {
          $a = trim((string) ($st['AccessionNumber'] ?? ''));
          if ($a !== '') {
            $acsnSet[$a] = true;
            $nrm = $this->_normalizeNoRawat($a);
            if ($nrm !== '' && $nrm !== $a) {
              $acsnSet[$nrm] = true;
            }
          }
        }
        $knownOrders = [];
        if (!empty($acsnSet)) {
          $vals = array_keys($acsnSet);
          $ph = implode(',', array_fill(0, count($vals), '?'));
          $stKnown = $this->core->db()->pdo()->prepare("SELECT noorder, no_rawat FROM permintaan_radiologi WHERE noorder IN ($ph) OR no_rawat IN ($ph)");
          $stKnown->execute(array_merge($vals, $vals));
          foreach ($stKnown->fetchAll(\PDO::FETCH_ASSOC) as $kRow) {
            if (!empty($kRow['noorder'])) {
              $knownOrders[strtoupper(trim((string) $kRow['noorder']))] = true;
            }
            if (!empty($kRow['no_rawat'])) {
              $nrUp = strtoupper(trim((string) $kRow['no_rawat']));
              $knownOrders[$nrUp] = true;
              $knownOrders[preg_replace('/[^0-9A-Z]/', '', $nrUp)] = true;
            }
          }
        }
        foreach ($idx['all'] as $st) {
          if (isset($matchedStudyIds[$st['ID']])) {
            continue;
          }
          $aUp = strtoupper(trim((string) ($st['AccessionNumber'] ?? '')));
          $aComp = preg_replace('/[^0-9A-Z]/', '', $aUp);
          if ($aUp === '' || (!isset($knownOrders[$aUp]) && !isset($knownOrders[$aComp]))) {
            $firstInst = '';
            if (count($unlinked) < 30 && !empty($st['Series'][0])) {
              $serRes = $this->_orthancApi($orthancCfg, 'GET', '/series/' . rawurlencode((string) $st['Series'][0]), null, [], 5, 2);
              if ($serRes['ok'] && !empty($serRes['json']['Instances'][0])) {
                $firstInst = (string) $serRes['json']['Instances'][0];
              }
            }
            $st['first_instance_id'] = $firstInst;
            $unlinked[] = $st;
            if (count($unlinked) >= 50) {
              break;
            }
          }
        }
      }
      $counts['unlinked'] = count($unlinked);

      echo json_encode([
        'success' => true,
        'orthanc' => [
          'online' => $idx['online'],
          'error' => $idx['error'],
          'name' => $idx['system']['Name'] ?? 'Orthanc',
          'version' => $idx['system']['Version'] ?? '',
          'server' => $orthancCfg['server'],
        ],
        'counts' => $counts,
        'orders' => $orders,
        'unlinked_studies' => $unlinked,
      ]);
      exit();
    }

    public function postSyncAllFromOrthanc()
    {
      header('Content-Type: application/json');
      $tgl_awal = trim((string) ($_POST['tgl_awal'] ?? date('Y-m-d')));
      $tgl_akhir = trim((string) ($_POST['tgl_akhir'] ?? date('Y-m-d')));
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_awal)) {
        $tgl_awal = date('Y-m-d');
      }
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_akhir)) {
        $tgl_akhir = $tgl_awal;
      }
      if ($tgl_awal > $tgl_akhir) {
        $tmp = $tgl_awal;
        $tgl_awal = $tgl_akhir;
        $tgl_akhir = $tmp;
      }

      $orthancCfg = $this->_orthancCfg();
      $idx = $this->_indexOrthancStudiesBulk($orthancCfg);
      if (!$idx['online']) {
        echo json_encode(['success' => false, 'message' => 'Server Orthanc tidak terjangkau: ' . $idx['error']]);
        exit();
      }

      $orders = $this->_fetchWorklistOrders($tgl_awal, $tgl_akhir, '');
      $syncedOrders = 0;
      $savedImages = 0;
      $skippedImages = 0;
      $failedOrders = 0;
      $details = [];

      $syncMatchedIds = [];
      $syncByIdx = [];
      foreach ($orders as $k => $ord) {
        $list = $this->_matchOrderToOrthancStudies($ord, $idx['byAcsn'], $idx['byPid'], []);
        if (!empty($list) && strpos((string) ($list[0]['match_reason'] ?? ''), 'Cocok No. RM') !== 0) {
          $syncByIdx[$k] = $list;
          foreach ($list as $st) {
            $syncMatchedIds[$st['ID']] = true;
          }
        }
      }
      foreach ($orders as $k => $ord) {
        if (isset($syncByIdx[$k])) {
          continue;
        }
        $list = $this->_matchOrderToOrthancStudies($ord, [], $idx['byPid'], $syncMatchedIds);
        if (!empty($list)) {
          $syncByIdx[$k] = $list;
          foreach ($list as $st) {
            $syncMatchedIds[$st['ID']] = true;
          }
        }
      }

      foreach ($orders as $k => $ord) {
        $matchedList = $syncByIdx[$k] ?? [];
        if (empty($matchedList)) {
          continue;
        }
        $ordOk = false;
        $ordSaved = 0;
        $ordSkipped = 0;
        $ordMsgs = [];
        foreach ($matchedList as $st) {
          $sv = $this->_saveOrthancStudyAllSeriesToSimrs(
            $orthancCfg,
            $st['ID'],
            $ord['no_rawat'],
            $ord['tgl_periksa_eff'],
            $ord['jam_periksa_eff']
          );
          if ($sv['ok']) {
            $ordOk = true;
            $ordSaved += (int) $sv['saved_count'];
            $ordSkipped += (int) $sv['skipped_count'];
          }
          $ordMsgs[] = $sv['message'];
        }
        if ($ordOk) {
          $syncedOrders++;
          $savedImages += $ordSaved;
          $skippedImages += $ordSkipped;
        } else {
          $failedOrders++;
        }
        $details[] = [
          'noorder' => $ord['noorder'],
          'no_rawat' => $ord['no_rawat'],
          'nm_pasien' => $ord['nm_pasien'],
          'message' => implode(' | ', $ordMsgs),
        ];
      }

      echo json_encode([
        'success' => true,
        'synced_orders' => $syncedOrders,
        'saved_images' => $savedImages,
        'skipped_images' => $skippedImages,
        'failed_orders' => $failedOrders,
        'details' => $details,
        'message' => "Sinkronisasi selesai: {$syncedOrders} order diproses, {$savedImages} citra baru disimpan ke SIMRS, {$skippedImages} sudah ada sebelumnya" . ($failedOrders > 0 ? ", {$failedOrders} gagal." : '.'),
      ]);
      exit();
    }

    public function postSavePACS()
    {
        header('Content-Type: application/json');
        $orthanc = $this->_orthancCfg();
        $instanceId = trim((string) ($_POST['instance_id'] ?? ''));
        $url = trim((string) ($_POST['image_url'] ?? ''));

        if ($instanceId !== '' && preg_match('/^[a-f0-9-]+$/i', $instanceId)) {
          $sv = $this->_saveOrthancInstanceToSimrs($orthanc, $instanceId, $_POST['no_rawat'] ?? '', $_POST['tgl_periksa'] ?? '', $_POST['jam_periksa'] ?? '');
          echo json_encode(htmlspecialchars_array(['success' => $sv['ok'], 'message' => $sv['message'], 'image' => $sv['image']]));
          exit();
        }

        if ($url !== '') {
            $message = '';
            $image = '';
            $success = false;
            $valid = false;

            if ($this->isSafeUrl($url, true)) {
                $parts = parse_url($url);
                $orthanc_parts = parse_url($orthanc['server']);
                if (isset($parts['host']) && isset($orthanc_parts['host']) &&
                    strtolower($parts['host']) === strtolower($orthanc_parts['host'])) {
                    $valid = true;
                }
            }

            if ($valid) {
                $auth = base64_encode($orthanc['username'] . ':' . $orthanc['password']);
                $curlHandle = curl_init();
                curl_setopt($curlHandle, CURLOPT_URL, $url);
                curl_setopt($curlHandle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS | CURLPROTO_HTTP);
                curl_setopt($curlHandle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS | CURLPROTO_HTTP);
                curl_setopt($curlHandle, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($curlHandle, CURLOPT_TIMEOUT, 20);
                curl_setopt($curlHandle, CURLOPT_HTTPHEADER, ["Authorization: Basic $auth"]);
                $image_data = curl_exec($curlHandle);
                $httpCode = (int) curl_getinfo($curlHandle, CURLINFO_HTTP_CODE);
                curl_close($curlHandle);

                if ($image_data !== false && $image_data !== '' && $httpCode >= 200 && $httpCode < 300) {
                    $dir = WEBAPPS_PATH . '/radiologi/pages/upload';
                    if (!is_dir($dir)) {
                      @mkdir($dir, 0775, true);
                    }
                    $filename = time() . '_' . mt_rand(100, 999) . '.png';
                    $new_image_path = $dir . '/' . $filename;
                    file_put_contents($new_image_path, $image_data);

                    $success = true;
                    $message = 'Hasil PACS telah disimpan ke server SIMRS';
                    $image = 'pages/upload/' . $filename;

                    $this->db('gambar_radiologi')->save([
                        'no_rawat'      => $_POST['no_rawat'],
                        'tgl_periksa'   => $_POST['tgl_periksa'],
                        'jam'           => $_POST['jam_periksa'],
                        'lokasi_gambar' => $image
                    ]);
                } else {
                    $message = 'Gagal mengambil gambar PACS (HTTP ' . $httpCode . ')';
                }
            } else {
                $message = 'Invalid Url';
            }

            echo json_encode(htmlspecialchars_array([
                'success' => $success,
                'message' => $message,
                'image'   => $image
            ]));
        }
        exit();
    }


    public function postSaveHasilBaca()
    {
      if(isset($_POST['hasil']) && $_POST['hasil'] != '') {
        $result = $this->db('hasil_radiologi')
          ->save([
            'no_rawat' => $_POST['no_rawat'],
            'tgl_periksa' => $_POST['tgl_periksa'],
            'jam' => $_POST['jam_periksa'],
            'hasil' => $_POST['hasil']
          ]);
        if($result) {
          $message = 'sukses';
          $code = '200';
        } else {
          $message = 'error';
          $code = '201';
        }
      } else {
        $message = 'error';
        $code = '201';
      }
      $output = array(
       'message' => $message,
       'code'  => $code
      );
      echo json_encode(htmlspecialchars_array($output));
      exit();
    }

    public function getStudies()
    {
        // Ambil konfigurasi Orthanc
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validasi konfigurasi
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            $error = $configError;
            $studies = [];
            return $this->draw('studies.html', ['orthanc' => $orthanc]);
        }
        
        // Ambil parameter dari GET request
        $studyDate = $_GET['StudyDate'] ?? date('Ymd'); // Default hari ini
        $limit = intval($_GET['limit'] ?? 50); // Default 50 studies per page
        $offset = intval($_GET['since'] ?? 0); // Default offset 0
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;
        
        // Validasi dan format parameter
        if ($limit <= 0) $limit = 50;
        if ($limit > 200) $limit = 200; // Maksimal 200 untuk performa
        if ($offset < 0) $offset = 0;
        
        // Format date range jika ada
        if ($fromDate && $toDate) {
            // Convert dari format YYYY-MM-DD ke YYYYMMDD
            $fromDateFormatted = str_replace('-', '', $fromDate);
            $toDateFormatted = str_replace('-', '', $toDate);
            $studyDate = $fromDateFormatted . '-' . $toDateFormatted;
        } elseif ($fromDate) {
            $studyDate = str_replace('-', '', $fromDate);
        } elseif ($toDate) {
            $studyDate = str_replace('-', '', $toDate);
        }
        
        // Ambil daftar studies dari Orthanc
        $studies = [];
        $error = null;
        $totalStudies = 0;
        
        try {
            // Buat URL dengan query parameters
            $queryParams = [
                'StudyDate' => $studyDate,
                'limit' => $limit,
                'since' => $offset,
                'expand' => 'true'
            ];
            
            $url = $orthanc['server'] . '/studies?' . http_build_query($queryParams);
            
            $curl = $this->setupCurl($url, $orthanc);
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                $error = 'Koneksi gagal: ' . $errorMessage['message'];
            } elseif ($httpCode === 200) {
                $studiesData = json_decode($resp, true);
                
                if (is_array($studiesData)) {
                    foreach ($studiesData as $study) {
                        // Jika expand=true, data sudah lengkap
                        if (isset($study['MainDicomTags'])) {
                            $studies[] = [
                                'ID' => $study['ID'],
                                'MainDicomTags' => $study['MainDicomTags'] ?? [],
                                'PatientMainDicomTags' => $study['PatientMainDicomTags'] ?? [],
                                'Series' => $study['Series'] ?? [],
                                'Instances' => $study['Instances'] ?? [],
                                'SeriesCount' => count($study['Series'] ?? []),
                                'InstancesCount' => count($study['Instances'] ?? []),
                                'StudyDate' => $this->formatDicomDate($study['MainDicomTags']['StudyDate'] ?? ''),
                                'StudyTime' => $this->formatDicomTime($study['MainDicomTags']['StudyTime'] ?? ''),
                                'PatientName' => $study['PatientMainDicomTags']['PatientName'] ?? 'Unknown',
                                'PatientID' => $study['PatientMainDicomTags']['PatientID'] ?? 'Unknown',
                                'StudyDescription' => $study['MainDicomTags']['StudyDescription'] ?? 'No Description',
                                'Modality' => $this->getStudyModality($study, $orthanc)
                            ];
                        } else {
                            // Fallback jika expand tidak bekerja
                            $studyDetail = $this->getStudyDetail($study, $orthanc);
                            if ($studyDetail) {
                                $studies[] = $studyDetail;
                            }
                        }
                    }
                    
                    $totalStudies = count($studies);
                    
                    // Urutkan berdasarkan tanggal study (terbaru dulu)
                    usort($studies, function($a, $b) {
                        $dateA = $a['MainDicomTags']['StudyDate'] ?? '19700101';
                        $dateB = $b['MainDicomTags']['StudyDate'] ?? '19700101';
                        return strcmp($dateB, $dateA);
                    });
                }
            } else {
                $errorMessage = $this->getHttpErrorMessage($httpCode, $resp);
                $error = 'Server error: ' . $errorMessage['message'];
            }
        } catch (\Exception $e) {
            $error = 'Error: ' . $e->getMessage();
        }
        
        // Hitung pagination info
        $currentPage = floor($offset / $limit) + 1;
        $hasNextPage = count($studies) >= $limit;
        $hasPrevPage = $offset > 0;
        
        $pagination = [
            'current_page' => $currentPage,
            'limit' => $limit,
            'offset' => $offset,
            'has_next' => $hasNextPage,
            'has_prev' => $hasPrevPage,
            'next_offset' => $hasNextPage ? $offset + $limit : null,
            'prev_offset' => $hasPrevPage ? max(0, $offset - $limit) : null,
            'study_date' => $studyDate,
            'from_date' => $fromDate,
            'to_date' => $toDate
        ];
        
        $this->tpl->set('studies', $studies);
        $this->tpl->set('error', $error);
        $this->tpl->set('total_studies', $totalStudies);
        $this->tpl->set('pagination', $pagination);
        
        return $this->draw('studies.html', [
            'orthanc' => $orthanc, 
            'baseUrl' => url().'/'.ADMIN.'/orthanc',
            'pagination' => $pagination
        ]);
    }
    
    /**
     * Helper function untuk mendapatkan modality dari study
     * Dengan fallback ke series pertama jika tidak ada di study level
     */
    private function getStudyModality($study, $orthanc)
    {
        // Cek ModalitiesInStudy di study level
        if (!empty($study['MainDicomTags']['ModalitiesInStudy'])) {
            return $study['MainDicomTags']['ModalitiesInStudy'];
        }
        
        // Fallback: ambil dari series pertama
        if (!empty($study['Series'])) {
            $firstSeriesId = $study['Series'][0];
            $seriesDetail = $this->getSeriesDetail($firstSeriesId, $orthanc);
            if ($seriesDetail && !empty($seriesDetail['Modality'])) {
                return $seriesDetail['Modality'];
            }
        }
        
        return 'Unknown';
    }

    private function getStudyDetail($studyId, $orthanc)
    {
        try {
            $curl = $this->setupCurl($orthanc['server'] . '/studies/' . $studyId, $orthanc);
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            if ($httpCode === 200) {
                $study = json_decode($resp, true);
                
                // Format data untuk template
                return [
                    'ID' => $studyId,
                    'MainDicomTags' => $study['MainDicomTags'] ?? [],
                    'PatientMainDicomTags' => $study['PatientMainDicomTags'] ?? [],
                    'Series' => $study['Series'] ?? [],
                    'Instances' => $study['Instances'] ?? [],
                    'SeriesCount' => count($study['Series'] ?? []),
                    'InstancesCount' => count($study['Instances'] ?? []),
                    'StudyDate' => $this->formatDicomDate($study['MainDicomTags']['StudyDate'] ?? ''),
                    'StudyTime' => $this->formatDicomTime($study['MainDicomTags']['StudyTime'] ?? ''),
                    'PatientName' => $study['PatientMainDicomTags']['PatientName'] ?? 'Unknown',
                    'PatientID' => $study['PatientMainDicomTags']['PatientID'] ?? 'Unknown',
                    'StudyDescription' => $study['MainDicomTags']['StudyDescription'] ?? 'No Description',
                    'Modality' => $this->getStudyModality($study, $orthanc)
                ];
            }
        } catch (\Exception $e) {
            // Log error tapi jangan stop proses
            error_log('Error getting study detail for ' . $studyId . ': ' . $e->getMessage());
        }
        
        return null;
    }

    public function getSeries($studyId = null)
    {
        // Ambil konfigurasi Orthanc
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validasi parameter studyId
        if (!$studyId) {
            $studyId = $_GET['study'] ?? null;
        }
        
        if (!$studyId) {
            $this->tpl->set('error', 'Study ID tidak ditemukan');
            $this->tpl->set('series', []);
            return $this->draw('series.html', ['orthanc' => $orthanc]);
        }
        
        // Validasi konfigurasi Orthanc
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            $this->tpl->set('error', $configError);
            $this->tpl->set('series', []);
            return $this->draw('series.html', ['orthanc' => $orthanc]);
        }
        
        // Ambil daftar series dari study
        $series = [];
        $error = null;
        $studyInfo = null;
        
        try {
            // Ambil informasi study terlebih dahulu
            $studyInfo = $this->getStudyDetail($studyId, $orthanc);
            
            if ($studyInfo && !empty($studyInfo['Series'])) {
                foreach ($studyInfo['Series'] as $seriesId) {
                    $seriesDetail = $this->getSeriesDetail($seriesId, $orthanc);
                    if ($seriesDetail) {
                        $series[] = $seriesDetail;
                    }
                }
                
                // Urutkan berdasarkan series number
                usort($series, function($a, $b) {
                    $numA = intval($a['SeriesNumber'] ?? 0);
                    $numB = intval($b['SeriesNumber'] ?? 0);
                    return $numA - $numB;
                });
            } else {
                $error = 'Study tidak ditemukan atau tidak memiliki series';
            }
            
        } catch (\Exception $e) {
            $error = 'Error: ' . $e->getMessage();
        }
        
        $this->tpl->set('series', $series);
        $this->tpl->set('error', $error);
        $this->tpl->set('studyInfo', $studyInfo);
        $this->tpl->set('studyId', $studyId);
        $this->tpl->set('total_series', count($series));
        
        return $this->draw('series.html', ['orthanc' => $orthanc, 'baseUrl' => url().'/'.ADMIN.'/orthanc']);
    }
    
    private function getSeriesDetail($seriesId, $orthanc)
    {
        try {
            $curl = $this->setupCurl($orthanc['server'] . '/series/' . $seriesId, $orthanc);
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            if ($httpCode === 200) {
                $series = json_decode($resp, true);
                
                return [
                    'ID' => $seriesId,
                    'MainDicomTags' => $series['MainDicomTags'] ?? [],
                    'Instances' => $series['Instances'] ?? [],
                    'InstancesCount' => count($series['Instances'] ?? []),
                    'SeriesNumber' => $series['MainDicomTags']['SeriesNumber'] ?? 'N/A',
                    'SeriesDescription' => $series['MainDicomTags']['SeriesDescription'] ?? 'No Description',
                    'Modality' => $series['MainDicomTags']['Modality'] ?? 'Unknown',
                    'SeriesDate' => $this->formatDicomDate($series['MainDicomTags']['SeriesDate'] ?? ''),
                    'SeriesTime' => $this->formatDicomTime($series['MainDicomTags']['SeriesTime'] ?? ''),
                    'BodyPartExamined' => $series['MainDicomTags']['BodyPartExamined'] ?? 'N/A',
                    'SliceThickness' => $series['MainDicomTags']['SliceThickness'] ?? 'N/A'
                ];
            }
        } catch (\Exception $e) {
            error_log('Error getting series detail for ' . $seriesId . ': ' . $e->getMessage());
        }
        
        return null;
    }

    public function getViewer()
    {
      $this->core->addJS(url([ADMIN, 'orthanc', 'javascript']), 'footer');
      echo $this->draw('viewer.html', ['baseUrl' => url().'/plugins/orthanc']);
      exit();
    }

    private function formatDicomDate($dicomDate)
    {
        if (empty($dicomDate) || strlen($dicomDate) < 8) {
            return '-';
        }
        
        $year = substr($dicomDate, 0, 4);
        $month = substr($dicomDate, 4, 2);
        $day = substr($dicomDate, 6, 2);
        
        return $day . '/' . $month . '/' . $year;
    }
    
    private function formatDicomTime($dicomTime)
    {
        if (empty($dicomTime) || strlen($dicomTime) < 6) {
            return '-';
        }
        
        $hour = substr($dicomTime, 0, 2);
        $minute = substr($dicomTime, 2, 2);
        $second = substr($dicomTime, 4, 2);
        
        return $hour . ':' . $minute . ':' . $second;
    }

    public function postTestConnection()
    {
        // Gunakan parameter dari form jika ada, jika tidak gunakan dari settings
        $orthanc = [
            'server' => isset($_POST['server']) ? $_POST['server'] : $this->settings->get('orthanc.server'),
            'username' => isset($_POST['username']) ? $_POST['username'] : $this->settings->get('orthanc.username'),
            'password' => isset($_POST['password']) ? $_POST['password'] : $this->settings->get('orthanc.password')
        ];
        
        // Validasi konfigurasi
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars($configError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
            exit();
        }
        
        // Test koneksi dengan endpoint system
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $orthanc['server'] . '/system');
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_USERPWD, $orthanc['username'].":".$orthanc['password']);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        
        $resp = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        $curlErrno = curl_errno($curl);
        curl_close($curl);
        
        if ($curlErrno !== 0) {
            $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
            echo json_encode([
                'success' => false,
                'message' => 'Koneksi gagal: ' . $errorMessage['message'],
                'troubleshooting' => $errorMessage['troubleshooting']
            ]);
        } elseif ($httpCode === 200) {
            $system = json_decode($resp, TRUE);
            echo json_encode([
                'success' => true,
                'message' => 'Koneksi berhasil',
                'data' => [
                    'version' => $system['Version'] ?? 'Unknown',
                    'name' => $system['Name'] ?? 'Orthanc'
                ]
            ]);
        } else {
            $errorMessage = $this->getHttpErrorMessage($httpCode, $resp);
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Server error: ' . $errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'troubleshooting' => $errorMessage['troubleshooting']
            ]);
        }
        exit();
    }
    
    private function validateOrthancConfig($orthanc)
    {
        if (empty($orthanc['server'])) {
            return 'Server Orthanc belum dikonfigurasi';
        }
        
        if (empty($orthanc['username']) || empty($orthanc['password'])) {
            return 'Username atau password Orthanc belum dikonfigurasi';
        }
        
        $url = $orthanc['server'];

        // Validasi format URL standar
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            // Fallback untuk docker container name
            $parts = parse_url($url);
            if (
                empty($parts['scheme']) || 
                empty($parts['host'])   || 
                !preg_match('/^[a-zA-Z0-9\-_]+$/', $parts['host'])
            ) {
                return 'Format URL server tidak valid. Contoh: http://localhost:8042 atau http://orthanc:8042';
            }
        }
        
        return null;
    }
    
    private function getCurlErrorMessage($errno, $error)
    {
        $messages = [
            CURLE_COULDNT_CONNECT => [
                'message' => 'Tidak dapat terhubung ke server Orthanc',
                'troubleshooting' => 'Periksa apakah server Orthanc berjalan dan URL sudah benar'
            ],
            CURLE_OPERATION_TIMEDOUT => [
                'message' => 'Koneksi timeout',
                'troubleshooting' => 'Server terlalu lama merespons, periksa koneksi jaringan'
            ],
            CURLE_COULDNT_RESOLVE_HOST => [
                'message' => 'Tidak dapat menemukan host server',
                'troubleshooting' => 'Periksa URL server dan koneksi DNS'
            ],
            CURLE_SSL_CONNECT_ERROR => [
                'message' => 'Error koneksi SSL',
                'troubleshooting' => 'Periksa konfigurasi SSL server Orthanc'
            ]
        ];
        
        return $messages[$errno] ?? [
            'message' => 'Error koneksi: ' . $error,
            'troubleshooting' => 'Periksa konfigurasi server dan jaringan'
        ];
    }
    
    private function getHttpErrorMessage($httpCode, $response)
    {
        $messages = [
            401 => [
                'message' => 'Autentikasi gagal',
                'troubleshooting' => 'Periksa username dan password Orthanc'
            ],
            403 => [
                'message' => 'Akses ditolak',
                'troubleshooting' => 'User tidak memiliki permission untuk mengakses resource'
            ],
            404 => [
                'message' => 'Endpoint tidak ditemukan',
                'troubleshooting' => 'Periksa versi Orthanc, mungkin endpoint tidak tersedia'
            ],
            500 => [
                'message' => 'Internal server error',
                'troubleshooting' => 'Periksa log server Orthanc untuk detail error'
            ],
            503 => [
                'message' => 'Service unavailable',
                'troubleshooting' => 'Server Orthanc sedang overload atau maintenance'
            ]
        ];
        
        return $messages[$httpCode] ?? [
            'message' => 'HTTP Error ' . $httpCode,
            'troubleshooting' => 'Periksa status server Orthanc dan konfigurasi'
        ];
    }

    private function setupCurl($url, $orthanc, $options = [])
    {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_USERPWD, $orthanc['username'].":".$orthanc['password']);
        curl_setopt($curl, CURLOPT_TIMEOUT, 30);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        
        // Apply additional options
        foreach ($options as $option => $value) {
            curl_setopt($curl, $option, $value);
        }
        
        return $curl;
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/orthanc/js/admin/scripts.js');
        exit();
    }

    public function getApi()
    {
        // Get the API path from URL
        $path = $_GET['path'] ?? '';
        
        if (empty($path)) {
            http_response_code(400);
            echo json_encode(['error' => 'API path is required']);
            exit();
        }
        
        // Get Orthanc configuration
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validate configuration
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            http_response_code(500);
            echo json_encode(['error' => $configError]);
            exit();
        }
        
        // Make request to Orthanc
        $url = rtrim($orthanc['server'], '/') . '/' . ltrim($path, '/');
        $curl = $this->setupCurl($url, $orthanc);
        
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
        $curlError = curl_error($curl);
        $curlErrno = curl_errno($curl);
        curl_close($curl);
        
        if ($curlErrno !== 0) {
            http_response_code(500);
            echo json_encode(['error' => 'Connection failed: ' . htmlspecialchars($curlError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
            exit();
        }
        
        // Set appropriate content type
        if (strpos($contentType, 'application/json') !== false) {
            header('Content-Type: application/json');
        } elseif (strpos($contentType, 'application/dicom') !== false) {
            header('Content-Type: application/dicom');
            header('Content-Disposition: attachment; filename="dicom.dcm"');
        } else {
            header('Content-Type: ' . $contentType);
        }
        
        http_response_code($httpCode);
        echo $response;
        exit();
    }

    public function getJavascriptTools()
    {
        header('Content-type: text/javascript');
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        echo $this->draw(MODULES.'/orthanc/js/admin/tools.js', ['orthanc' => $orthanc]);
        exit();
    }

    public function postGetstudydetails()
    {
        header('Content-Type: application/json');
        // Validate token
        if (!isset($_POST['token']) || $_POST['token'] !== $_SESSION['token']) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid token'
            ]);
            exit();
        }
        
        // Validate studyId
        if (!isset($_POST['studyId']) || empty($_POST['studyId'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Study ID is required'
            ]);
            exit();
        }
        
        $studyId = $_POST['studyId'];
        
        // Get Orthanc configuration
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validate configuration
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => $configError
            ]);
            exit();
        }
        
        try {
            // Get study details from Orthanc
            $curl = $this->setupCurl($orthanc['server'] . '/studies/' . $studyId, $orthanc);
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                echo json_encode([
                    'success' => false,
                    'message' => 'Connection failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode === 200) {
                $studyData = json_decode($resp, true);
                
                if ($studyData) {
                    echo json_encode([
                        'success' => true,
                        'data' => $studyData
                    ]);
                } else {
                    echo json_encode([
                        'success' => false,
                        'message' => 'Invalid response from Orthanc server'
                    ]);
                }
            } elseif ($httpCode === 404) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Study not found'
                ]);
            } else {
                $errorMessage = $this->getHttpErrorMessage($httpCode, $resp);
                echo json_encode([
                    'success' => false,
                    'message' => 'Server error: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
            }
            
        } catch (\Exception $e) {
            // Clean any output buffers before JSON response
            if (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Error: ' . $e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
        }
        
        exit();
    }
    
    public function postModifystudytags()
    {
        header('Content-Type: application/json');
        // Validate token
        if (!isset($_POST['token']) || $_POST['token'] !== $_SESSION['token']) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid token'
            ]);
            exit();
        }
        
        // Validate studyId
        if (!isset($_POST['studyId']) || empty($_POST['studyId'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Study ID is required'
            ]);
            exit();
        }
        
        $studyId = $_POST['studyId'];
        $modifyOption = $_POST['modifyOption'] ?? 'generate_new_uids';
        $tags = $_POST['tags'] ?? [];
        
        // Validate modifyOption
        $validOptions = ['generate_new_uids', 'keep_original_uids', 'create_copy'];
        if (!in_array($modifyOption, $validOptions)) {
            error_log('Invalid modifyOption received: ' . $modifyOption);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid modify option: ' . $modifyOption
            ]);
            exit();
        }
        
        // Debug logging
        error_log('Received modifyOption: ' . $modifyOption);
        error_log('Received tags: ' . json_encode($tags));
        
        // Get Orthanc configuration
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validate configuration
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            echo json_encode([
                'success' => false,
                'message' => $configError
            ]);
            exit();
        }
        
        try {
            // Prepare modification request
            $modifyRequest = [
                'Replace' => [],
                'Remove' => [],
                'RemovePrivateTags' => false,
                'Force' => true
            ];
            
            // Map form field names to DICOM tags
            $tagMapping = [
                'PatientID' => '0010,0020',
                'PatientName' => '0010,0010',
                'PatientBirthDate' => '0010,0030',
                'PatientSex' => '0010,0040',
                'AccessionNumber' => '0008,0050',
                'InstitutionName' => '0008,0080',
                'ReferringPhysicianName' => '0008,0090',
                'RequestingPhysician' => '0032,1032',
                'RequestedProcedureDescription' => '0032,1060',
                'StudyDate' => '0008,0020',
                'StudyTime' => '0008,0030',
                'StudyID' => '0020,0010',
                'StudyDescription' => '0008,1030',
                'StudyInstanceUID' => '0020,000D'
            ];
            
            // Process tags
            foreach ($tags as $fieldName => $value) {
                if (!empty($value)) {
                    // Check if it's a direct DICOM tag (like "0008,0020") or a field name
                    if (preg_match('/^[0-9A-Fa-f]{4},[0-9A-Fa-f]{4}$/', $fieldName)) {
                        // Direct DICOM tag
                        $modifyRequest['Replace'][$fieldName] = $value;
                    } elseif (isset($tagMapping[$fieldName])) {
                        // Mapped field name
                        $modifyRequest['Replace'][$tagMapping[$fieldName]] = $value;
                    }
                }
            }
            
            // Set modification options based on modifyOption
            if ($modifyOption === 'keep_original_uids') {
                // Keep original UIDs - this modifies in place without generating new UIDs
                $modifyRequest['Keep'] = ['StudyInstanceUID', 'SeriesInstanceUID'];
                $modifyRequest['Force'] = true;
            } elseif ($modifyOption === 'create_copy') {
                // Create a copy with new UIDs - use different endpoint
                $modifyRequest['Force'] = true;
                // Don't set Keep parameter - let Orthanc generate new UIDs
            } else {
                // Default: generate_new_uids - modify original with new UIDs
                $modifyRequest['Force'] = true;
                // Don't set Keep parameter - let Orthanc generate new UIDs
            }
            
            // Debug logging
            error_log('ModifyOption: ' . $modifyOption);
            error_log('ModifyRequest: ' . json_encode($modifyRequest));
            
            // Determine the correct endpoint based on modify option
            if ($modifyOption === 'create_copy') {
                // For creating a copy, we still use modify but the response will be different
                $endpoint = '/studies/' . $studyId . '/modify';
            } else {
                // For in-place modification (both keep_original_uids and generate_new_uids)
                $endpoint = '/studies/' . $studyId . '/modify';
            }
            
            $curl = $this->setupCurl($orthanc['server'] . $endpoint, $orthanc, [
                CURLOPT_POST => 1,
                CURLOPT_POSTFIELDS => json_encode($modifyRequest),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json']
            ]);
            
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                echo json_encode([
                    'success' => false,
                    'message' => 'Connection failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode === 200) {
                $result = json_decode($resp, true);
                
                // Create appropriate success message based on modify option
                $successMessage = '';
                switch ($modifyOption) {
                    case 'keep_original_uids':
                        $successMessage = 'Study tags modified successfully (keeping original DICOM UIDs)';
                        break;
                    case 'create_copy':
                        $successMessage = 'Study copy created successfully with modified tags';
                        break;
                    default:
                        $successMessage = 'Study tags modified successfully (with new DICOM UIDs)';
                        break;
                }
                
                echo json_encode([
                    'success' => true,
                    'message' => $successMessage,
                    'data' => htmlspecialchars_array($result),
                    'modifyOption' => $modifyOption
                ]);
            } else {
                $errorMessage = $this->getHttpErrorMessage($httpCode, $resp);
                echo json_encode([
                    'success' => false,
                    'message' => htmlspecialchars('Modification failed: ' . $errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
            }
            
        } catch (\Exception $e) {
            error_log('Orthanc Download Exception: ' . $e->getMessage());
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Error: ' . $e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'debug' => [
                    'exception_trace' => $e->getTraceAsString()
                ]
            ]);
        }
        
        exit();
    }
    
    // Alternative download method using streaming
    private function downloadSeriesStream($seriesId, $orthanc)
    {
        $downloadEndpoint = '/series/' . $seriesId . '/archive';
        $fullUrl = rtrim($orthanc['server'], '/') . $downloadEndpoint;
        
        // Create a temporary file to store the download
        $tempFile = tempnam(sys_get_temp_dir(), 'orthanc_series_');
        $fp = fopen($tempFile, 'w+');
        
        if (!$fp) {
            return ['success' => false, 'message' => 'Cannot create temporary file'];
        }
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $fullUrl);
        curl_setopt($curl, CURLOPT_USERPWD, $orthanc['username'].":".$orthanc['password']);
        curl_setopt($curl, CURLOPT_FILE, $fp);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, 300);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        
        $result = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        $curlErrno = curl_errno($curl);
        curl_close($curl);
        fclose($fp);
        
        if ($curlErrno !== 0 || $httpCode !== 200) {
            unlink($tempFile);
            return [
                'success' => false, 
                'message' => 'Stream download failed',
                'debug' => [
                    'curl_errno' => $curlErrno,
                    'curl_error' => $curlError,
                    'http_code' => $httpCode
                ]
            ];
        }
        
        $fileSize = filesize($tempFile);
        if ($fileSize < 100) {
            unlink($tempFile);
            return ['success' => false, 'message' => 'Downloaded file too small'];
        }
        
        // Validate ZIP file
        $handle = fopen($tempFile, 'r');
        $header = fread($handle, 4);
        fclose($handle);
        
        if (substr($header, 0, 2) !== 'PK') {
            unlink($tempFile);
            return ['success' => false, 'message' => 'Invalid ZIP file format'];
        }
        
        // Stream the file to browser
        $filename = 'series_' . $seriesId . '_' . date('Y-m-d_H-i-s') . '.zip';
        
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . $fileSize);
        header('Cache-Control: no-cache, must-revalidate');
        header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
        header('Pragma: public');
        
        readfile($tempFile);
        unlink($tempFile);
        
        return ['success' => true];
    }

    public function postDownloadstudy()
    {
        // Validate token
        if (!isset($_POST['token']) || $_POST['token'] !== $_SESSION['token']) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid token'
            ]);
            exit();
        }
        
        // Validate studyId
        if (!isset($_POST['studyId']) || empty($_POST['studyId'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Study ID is required'
            ]);
            exit();
        }
        
        $studyId = $_POST['studyId'];
        
        // Get Orthanc configuration
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validate configuration
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            echo json_encode([
                'success' => false,
                'message' => $configError
            ]);
            exit();
        }
        
        try {
            // First, verify the study exists
            $verifyEndpoint = '/studies/' . $studyId;
            $curl = $this->setupCurl($orthanc['server'] . $verifyEndpoint, $orthanc);
            
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                echo json_encode([
                    'success' => false,
                    'message' => 'Connection failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode !== 200) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Study not found or access denied'
                ]);
                exit();
            }
            
            // Get study archive (ZIP file)
            $downloadEndpoint = '/studies/' . $studyId . '/archive';
            $curl = $this->setupCurl($orthanc['server'] . $downloadEndpoint, $orthanc, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => 300 // 5 minutes timeout for large files
            ]);
            
            $archiveData = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                // Clean any output buffers before JSON response
                if (ob_get_level()) {
                    ob_end_clean();
                }
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Download failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode === 200 && !empty($archiveData)) {
                // Generate filename
                $filename = 'study_' . $studyId . '_' . date('Y-m-d_H-i-s') . '.zip';
                
                // Set headers for file download
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . strlen($archiveData));
                header('Cache-Control: no-cache, must-revalidate');
                header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
                
                // Output the file data
                echo $archiveData;
                exit();
                
            } else {
                $errorMessage = $this->getHttpErrorMessage($httpCode, $archiveData);
                // Clean any output buffers before JSON response
                if (ob_get_level()) {
                    ob_end_clean();
                }
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Download failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
            }
            
        } catch (\Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Error: ' . $e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
        }
        
        exit();
    }

    public function postDownloadseries()
    {
        // Validate token
        if (!isset($_POST['token']) || $_POST['token'] !== $_SESSION['token']) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Invalid token'
            ]);
            exit();
        }
        
        // Validate seriesId
        if (!isset($_POST['seriesId']) || empty($_POST['seriesId'])) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Series ID is required'
            ]);
            exit();
        }
        
        $seriesId = $_POST['seriesId'];
        $verifyOnly = isset($_POST['verify_only']) && $_POST['verify_only'] === '1';
        
        // Get Orthanc configuration
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validate configuration
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            echo json_encode([
                'success' => false,
                'message' => $configError
            ]);
            exit();
        }
        
        try {
            // First, verify the series exists
            $verifyEndpoint = '/series/' . $seriesId;
            $curl = $this->setupCurl($orthanc['server'] . $verifyEndpoint, $orthanc);
            
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Connection failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode !== 200) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Series not found or access denied'
                ]);
                exit();
            }
            
            // If this is just a verification request, return success
            if ($verifyOnly) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => 'Series exists and is accessible',
                    'seriesId' => $seriesId
                ]);
                exit();
            }
            
            // Get series archive (ZIP file)
            $downloadEndpoint = '/series/' . $seriesId . '/archive';
            $fullUrl = rtrim($orthanc['server'], '/') . $downloadEndpoint;
            
            // Log the full URL for debugging
            error_log('Orthanc Download Debug - Full URL: ' . $fullUrl);
            
            $curl = $this->setupCurl($fullUrl, $orthanc, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => 300, // 5 minutes timeout for large files
                CURLOPT_HTTPHEADER => [
                    'Accept: application/zip, application/octet-stream, */*',
                    'User-Agent: MLite-Orthanc-Client/1.0'
                ]
            ]);
            
            $archiveData = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
            $contentLength = curl_getinfo($curl, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            // Debug logging
            error_log('Orthanc Download Debug - Series ID: ' . $seriesId);
            error_log('Orthanc Download Debug - HTTP Code: ' . $httpCode);
            error_log('Orthanc Download Debug - Content Type: ' . $contentType);
            error_log('Orthanc Download Debug - Content Length: ' . $contentLength);
            error_log('Orthanc Download Debug - Data Size: ' . strlen($archiveData));
            error_log('Orthanc Download Debug - First 100 chars: ' . substr($archiveData, 0, 100));
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Download failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'debug' => [
                        'curl_errno' => $curlErrno,
                        'curl_error' => $curlError,
                        'endpoint' => $orthanc['server'] . $downloadEndpoint
                    ]
                ]);
                exit();
            }
            
            // Check if response is actually JSON error instead of binary ZIP
            if (strpos($contentType, 'application/json') !== false || 
                (strlen($archiveData) > 0 && $archiveData[0] === '{')) {
                $jsonResponse = json_decode($archiveData, true);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Orthanc returned error instead of ZIP file',
                    'orthanc_error' => $jsonResponse,
                    'debug' => [
                        'http_code' => $httpCode,
                        'content_type' => $contentType,
                        'data_size' => strlen($archiveData)
                    ]
                ]);
                exit();
            }
            
            if ($httpCode === 200 && !empty($archiveData) && strlen($archiveData) > 100) {
                // Validate ZIP file by checking magic bytes
                $isValidZip = (strlen($archiveData) >= 4 && 
                              (substr($archiveData, 0, 2) === 'PK' || 
                               substr($archiveData, 0, 4) === "\x50\x4b\x03\x04" ||
                               substr($archiveData, 0, 4) === "\x50\x4b\x05\x06"));
                
                if (!$isValidZip) {
                    error_log('Orthanc Download Debug - Invalid ZIP magic bytes: ' . bin2hex(substr($archiveData, 0, 10)));
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'message' => 'Received data is not a valid ZIP file',
                        'debug' => [
                            'data_size' => strlen($archiveData),
                            'first_bytes' => bin2hex(substr($archiveData, 0, 10)),
                            'content_type' => $contentType
                        ]
                    ]);
                    exit();
                }
                
                // Generate filename
                $filename = 'series_' . $seriesId . '_' . date('Y-m-d_H-i-s') . '.zip';
                
                // Calculate exact content length for binary safety
                $contentLength = mb_strlen($archiveData, '8bit');
                
                // Log exact sizes for debugging
                error_log('Orthanc Download Debug - Archive data length: ' . strlen($archiveData));
                error_log('Orthanc Download Debug - Binary safe length: ' . $contentLength);
                
                // Clean all output buffers completely
                while (ob_get_level()) {
                    ob_end_clean();
                }
                
                // Set minimal required headers for clean download
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . $contentLength);
                header('Cache-Control: no-cache');
                
                // Flush headers before binary output
                flush();
                
                // Output the file data directly without any interference
                echo $archiveData;
                exit();
                
            } else {
                // Try alternative streaming method as fallback
                error_log('Orthanc Download Debug - Primary method failed, trying streaming method');
                
                $streamResult = $this->downloadSeriesStream($seriesId, $orthanc);
                
                if ($streamResult['success']) {
                    // Streaming method succeeded, file already sent to browser
                    exit();
                } else {
                    // Both methods failed, return detailed error
                    $dataPreview = strlen($archiveData) > 0 ? substr($archiveData, 0, 200) : 'No data received';
                    $errorMessage = $this->getHttpErrorMessage($httpCode, $archiveData);
                    
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'message' => 'Both download methods failed: ' . $errorMessage['message'],
                        'debug' => [
                            'primary_method' => [
                                'http_code' => $httpCode,
                                'content_type' => $contentType,
                                'content_length' => $contentLength,
                                'data_size' => strlen($archiveData),
                                'data_preview' => $dataPreview,
                                'endpoint' => $fullUrl,
                                'series_id' => $seriesId
                            ],
                            'streaming_method' => $streamResult
                        ]
                    ]);
                }
            }
            
        } catch (\Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Error: ' . $e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
        }
        
        exit();
    }

    public function postDeletestudy()
    {
        // Validate token
        if (!isset($_POST['token']) || $_POST['token'] !== $_SESSION['token']) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid token'
            ]);
            exit();
        }
        
        // Validate studyId
        if (!isset($_POST['studyId']) || empty($_POST['studyId'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Study ID is required'
            ]);
            exit();
        }
        
        $studyId = $_POST['studyId'];
        
        // Get Orthanc configuration
        $orthanc = [
            'server' => $this->settings->get('orthanc.server'),
            'username' => $this->settings->get('orthanc.username'),
            'password' => $this->settings->get('orthanc.password')
        ];
        
        // Validate configuration
        $configError = $this->validateOrthancConfig($orthanc);
        if ($configError) {
            echo json_encode([
                'success' => false,
                'message' => $configError
            ]);
            exit();
        }
        
        try {
            // First, verify the study exists
            $verifyEndpoint = '/studies/' . $studyId;
            $curl = $this->setupCurl($orthanc['server'] . $verifyEndpoint, $orthanc);
            
            $resp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                echo json_encode([
                    'success' => false,
                    'message' => 'Connection failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode !== 200) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Study not found or access denied'
                ]);
                exit();
            }
            
            // Get study info before deletion for logging
            $studyInfo = json_decode($resp, true);
            
            // Delete the study using DELETE method
            $deleteEndpoint = '/studies/' . $studyId;
            $curl = $this->setupCurl($orthanc['server'] . $deleteEndpoint, $orthanc, [
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_TIMEOUT => 60 // 1 minute timeout for deletion
            ]);
            
            $deleteResp = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_error($curl);
            $curlErrno = curl_errno($curl);
            curl_close($curl);
            
            if ($curlErrno !== 0) {
                $errorMessage = $this->getCurlErrorMessage($curlErrno, $curlError);
                echo json_encode([
                    'success' => false,
                    'message' => 'Delete operation failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }
            
            if ($httpCode === 200) {
                // Log the deletion for audit purposes
                error_log('Orthanc Study Deleted: ' . htmlspecialchars($studyId) . ' by user: ' . htmlspecialchars($_SESSION['username'] ?? 'unknown'));
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Study deleted successfully from Orthanc server',
                    'studyId' => htmlspecialchars($studyId)
                ]);
            } else {
                $errorMessage = $this->getHttpErrorMessage($httpCode, $deleteResp);
                echo json_encode([
                    'success' => false,
                    'message' => 'Delete failed: ' . htmlspecialchars($errorMessage['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'httpCode' => $httpCode
                ]);
            }
            
        } catch (\Exception $e) {
            error_log('Orthanc Delete Study Error: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Error: ' . $e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
        }
        
        exit();
    }

    public function getRender($id, $width = 512)
    {
        $id = trim((string) $id);
        if ($id === '') {
            http_response_code(400);
            echo "Invalid instance ID";
            exit;
        }

        $server = rtrim((string) $this->settings->get('orthanc.server'), '/');
        $username = $this->settings->get('orthanc.username');
        $password = $this->settings->get('orthanc.password');

        if ($width === 'full' || $width === '0' || $width === 0) {
            $renderedUrl = $server . "/instances/$id/rendered";
        } else {
            $w = (int) $width;
            if ($w <= 0) {
                $w = 512;
            }
            if ($w < 120) {
                $w = 120;
            }
            if ($w > 2400) {
                $w = 2400;
            }
            $renderedUrl = $server . "/instances/$id/rendered?width=$w";
        }

        $fetchImage = function ($targetUrl) use ($username, $password) {
            $ch = curl_init($targetUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERPWD, "$username:$password");
            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);

            $data = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);

            return [
                'data' => $data,
                'err' => $err,
                'code' => $code,
                'contentType' => $contentType
            ];
        };

        $res = $fetchImage($renderedUrl);

        if ($res['data'] === false || $res['err'] || $res['code'] < 200 || $res['code'] >= 300 || $res['data'] === '') {
            $fallback = $fetchImage($server . "/instances/$id/preview");
            if ($fallback['data'] !== false && !$fallback['err'] && $fallback['code'] >= 200 && $fallback['code'] < 300 && $fallback['data'] !== '') {
                $res = $fallback;
            }
        }

        if ($res['data'] === false || $res['err']) {
            http_response_code(500);
            echo "Error fetching image: " . ($res['err'] ?: 'unknown error');
            exit;
        }

        if ($res['code'] < 200 || $res['code'] >= 300) {
            http_response_code($res['code']);
            echo "Orthanc returned HTTP status " . $res['code'];
            exit;
        }

        header('Content-Type: ' . ($res['contentType'] ?: 'image/png'));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $res['data'];
        exit();
    }

    public function postAiinterpretasi()
    {
        // Validate token
        if (!isset($_POST['token']) || $_POST['token'] !== $_SESSION['token']) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid token'
            ]);
            exit();
        }

        // Validate image data
        if (!isset($_POST['imageData']) || empty($_POST['imageData'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Image data is required'
            ]);
            exit();
        }

        $imageData = $_POST['imageData'];

        // Remove data URL prefix if present
        if (strpos($imageData, 'data:image/png;base64,') === 0) {
            $imageData = substr($imageData, 22);
        }

        try {
            // OpenAI API configuration dari settings (orthanc.ai_*)
            $apiKey = $this->settings->get('orthanc.ai_api_key');
            $apiUrl = $this->settings->get('orthanc.ai_api_url');
            if (empty($apiUrl)) {
                $apiUrl = 'https://api.openai.com/v1/chat/completions';
            }
            if (empty($apiKey)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'OpenAI API Key belum dikonfigurasi'
                ]);
                exit();
            }

            // Prepare the request payload
            $payload = [
                'model' => 'gpt-4o',
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'Anda adalah asisten radiologi. Analisis gambar radiografi yang dilampirkan dan lakukan hal berikut:

1) Identifikasi jenis pemeriksaan/region utama (mis. toraks, abdomen, pelvis, ekstremitas: humerus/antebrachii/femur/tibia-fibula/tangan/kaki, tulang belakang: servikal/torakal/lumbal, kepala/kranium, dll) serta proyeksi (PA/AP/lateral/oblique/dll) bila relevan.
2) Gunakan hasil identifikasi untuk membuat judul: "## ✅ Interpretasi Radiografi {{REGION}} ({{PROYEKSI}})". Jika proyeksi tidak relevan atau tidak dapat ditentukan, hilangkan bagian "({{PROYEKSI}})".
3) Susun bagian-bagian temuan secara DINAMIS sesuai jenis gambar yang teridentifikasi. Contoh pedoman:
   - Toraks: Paru-paru; Jantung & Mediastinum; Pleura; Skeletal/Tulang.
   - Abdomen: Usus & pola gas; Organ padat yang tampak (hati, limpa); Soft tissue; Skeletal yang tampak (pelvis/vertebra).
   - Ekstremitas/tulang: Tulang; Sendi; Alignment; Soft tissue; Temuan khusus (fraktur, dislokasi, lesi).
   - Tulang belakang: Alignment; Korpus & diskus; Proses spinosus/faset; Kanal; Soft tissue paravertebral.
   - Kepala/kranium: Tulang kranium/wajah; Sinus; Soft tissue; Temuan khusus.
4) Tulis "## 🔎 Kesimpulan Sementara" yang merangkum temuan kunci.
5) Tulis "## 📌 Saran" berisi rekomendasi pemeriksaan lanjutan atau korelasi klinis.

Instruksi format:
- Bahasa Indonesia formal, gunakan Markdown.
- Ganti {{REGION}} dan {{PROYEKSI}} dengan hasil identifikasi; jangan tampilkan placeholder.
- Sertakan hanya bagian yang relevan untuk gambar; jangan tampilkan bagian yang tidak relevan.
- Gunakan poin-poin singkat dan jelas; jika suatu temuan tidak tampak, nyatakan tegas: "Tidak tampak ...".
- Hindari diagnosis pasti; sarankan korelasi klinis dan pertimbangan pemeriksaan penunjang.'
                            ],
                            [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => 'data:image/png;base64,' . $imageData
                                ]
                            ]
                        ]
                    ]
                ],
                'max_tokens' => 1200
            ];

            // Make API request to OpenAI
            $ch = curl_init($apiUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey
            ]);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            $curlErrno = curl_errno($ch);
            curl_close($ch);

            if ($curlErrno !== 0) {
                echo json_encode([
                    'success' => false,
                    'message' => htmlspecialchars('Connection failed: ' . $curlError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ]);
                exit();
            }

            if ($httpCode === 200) {
                $result = json_decode($response, true);
                $interpretation = $result['choices'][0]['message']['content'] ?? 'Tidak ada interpretasi yang dihasilkan';

                echo json_encode([
                    'success' => true,
                    'interpretation' => $interpretation
                ]);
            } else {
                $errorMessage = 'API Error: HTTP ' . $httpCode;
                if ($response) {
                    $errorData = json_decode($response, true);
                    $errorMessage .= ' - ' . ($errorData['error']['message'] ?? 'Unknown error');
                }

                echo json_encode([
                    'success' => false,
                    'message' => $errorMessage
                ]);
            }

        } catch (\Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => htmlspecialchars('Error: ' . $e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
        }

        exit();
    }

    private function _addHeaderFiles()
    {
        // CSS
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
        $this->core->addJS(url([ADMIN, 'orthanc', 'javascript']), 'footer');
    }

}
