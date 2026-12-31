<?php

namespace Plugins\Satu_Sehat;

use SatuSehat\Src\CarePlan;
use Systems\AdminModule;
use Throwable;
use SatuSehat\Src\ClinicalImpression;
use SatuSehat\Src\Composition;
use SatuSehat\Src\Condition;
use SatuSehat\Src\DiagnosticReport;
use SatuSehat\Src\Respiratory;
use SatuSehat\Src\Observation;
use SatuSehat\Src\Medication;
use SatuSehat\Src\MedicationDispense;
use SatuSehat\Src\MedicationRequest;
use SatuSehat\Src\Procedure;
use SatuSehat\Src\QuestionareMedication;
use SatuSehat\Src\ServiceRequest;
use SatuSehat\Src\Temperature;
use SatuSehat\Src\Specimen;
use SatuSehat\Src\Xlsx;

class Admin extends AdminModule
{

  private $authurl;
  private $fhirurl;
  private $clientid;
  private $secretkey;
  private $organizationid;
  private $clinicalDetailTablesEnsured = false;

  public function init()
  {
    $this->authurl = $this->settings->get('satu_sehat.authurl');
    $this->fhirurl = $this->settings->get('satu_sehat.fhirurl');
    $this->clientid = $this->settings->get('satu_sehat.clientid');
    $this->secretkey = $this->settings->get('satu_sehat.secretkey');
    $this->organizationid = $this->settings->get('satu_sehat.organizationid');
  }

  /**
   * Menentukan judul Composition (Resume Medis) berdasarkan unit layanan (IGD / Ranap / Rajal).
   */
  private function resolveJudulResumeMedis($kd_poli, $status_lanjut)
  {
    $igd = $this->settings->get('settings.igd') ?: 'UGD';
    if ((string) $kd_poli === (string) $igd) {
      return 'Resume Medis Gawat Darurat';
    }
    if ((string) $status_lanjut === 'Ranap') {
      return 'Resume Medis Rawat Inap';
    }
    return 'Resume Medis Rawat Jalan';
  }

  /**
   * Membaca data pemeriksaan klinis & TTV pasien sesuai acuan standar (pemeriksaan_ralan,
   * atau pemeriksaan_ranap untuk pasien Rawat Inap). Tidak mengambil dari sumber lain agar
   * data yang belum diisi di SOAP tetap terdeteksi kosong.
   */
  private function resolvePemeriksaanPasien($no_rawat, $status_lanjut = '', $kd_poli = '')
  {
    if ($status_lanjut === '') {
      $status_lanjut = (string) $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    }

    $pemeriksaan = $this->db('pemeriksaan_ralan')
      ->where('no_rawat', $no_rawat)
      ->limit(1)
      ->desc('tgl_perawatan')
      ->oneArray();
    if (!is_array($pemeriksaan)) {
      $pemeriksaan = [];
    }

    if ($status_lanjut === 'Ranap' || empty($pemeriksaan)) {
      $pemeriksaan_ranap = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $no_rawat)
        ->limit(1)
        ->desc('tgl_perawatan')
        ->oneArray();
      if (is_array($pemeriksaan_ranap) && !empty($pemeriksaan_ranap)) {
        $pemeriksaan = $pemeriksaan_ranap;
      }
    }

    return $pemeriksaan;
  }

  public function getObatByCode($code)
  {
    if ($this->getAccessToken() === '') {
      return ['error' => 'Gagal mendapatkan access token'];
    }

    $url = $this->settings->get('satu_sehat.authurl');
    $parsed = parse_url($url);
    $baseUrl = $parsed['scheme'] . '://' . $parsed['host'];

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl . '/kfa-v2/products?identifier=kfa&code=' . urlencode($code),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $this->getAccessToken(),
        'Accept: application/json'
      ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode($response, true);
  }

  public function navigation()
  {
    return [
      'Kelola' => 'manage',
      'Referensi Praktisi' => 'praktisi',
      'Referensi Pasien' => 'pasien',
      'Mapping Departemen' => 'departemen',
      'Mapping Lokasi' => 'lokasi',
      'Mapping Praktisi' => 'mappingpraktisi',
      'Mapping Obat' => 'mappingobat',
      'Mapping Laboratorium' => 'mappinglab',
      'Mapping Radiologi' => 'mappingrad',
      'Data Response' => 'response',
      'Statistik Pengiriman' => 'statistik',
      'Monitoring Auto-Send' => 'monitoringautosend',
      'Verifikasi KYC' => 'kyc',
      'Pengaturan' => 'settings',
    ];
  }

  public function getManage()
  {
    $sub_modules = [
      ['name' => 'Referensi Praktisi', 'url' => url([ADMIN, 'satu_sehat', 'praktisi']), 'icon' => 'heart', 'desc' => 'Referensi praktisi satu sehat'],
      ['name' => 'Referensi Pasien', 'url' => url([ADMIN, 'satu_sehat', 'pasien']), 'icon' => 'heart', 'desc' => 'Referensi pasien satu sehat'],
      ['name' => 'Mapping Departemen', 'url' => url([ADMIN, 'satu_sehat', 'departemen']), 'icon' => 'heart', 'desc' => 'Mapping departemen satu sehat'],
      ['name' => 'Mapping Lokasi', 'url' => url([ADMIN, 'satu_sehat', 'lokasi']), 'icon' => 'heart', 'desc' => 'Mapping lokasi satu sehat'],
      ['name' => 'Mapping Praktisi', 'url' => url([ADMIN, 'satu_sehat', 'mappingpraktisi']), 'icon' => 'heart', 'desc' => 'Mapping praktisi satu sehat'],
      ['name' => 'Mapping Obat', 'url' => url([ADMIN, 'satu_sehat', 'mappingobat']), 'icon' => 'heart', 'desc' => 'Mapping obat satu sehat'],
      ['name' => 'Mapping Laboratorium', 'url' => url([ADMIN, 'satu_sehat', 'mappinglab']), 'icon' => 'heart', 'desc' => 'Mapping laboratorium satu sehat'],
      ['name' => 'Mapping Radiologi', 'url' => url([ADMIN, 'satu_sehat', 'mappingrad']), 'icon' => 'heart', 'desc' => 'Mapping radiologi satu sehat'],
      ['name' => 'Data Response', 'url' => url([ADMIN, 'satu_sehat', 'response']), 'icon' => 'heart', 'desc' => 'Data encounter satu sehat'],
      ['name' => 'Statistik Pengiriman', 'url' => url([ADMIN, 'satu_sehat', 'statistik']), 'icon' => 'heartbeat', 'desc' => 'Statistik pengiriman data satu sehat'],
      ['name' => 'Monitoring Auto-Send', 'url' => url([ADMIN, 'satu_sehat', 'monitoringautosend']), 'icon' => 'clock-o', 'desc' => 'Monitoring pengiriman otomatis ke SATUSEHAT'],
      ['name' => 'Verifikasi KYC', 'url' => url([ADMIN, 'satu_sehat', 'kyc']), 'icon' => 'heart', 'desc' => 'Verifikasi KYC satu sehat'],
      ['name' => 'Pengaturan', 'url' => url([ADMIN, 'satu_sehat', 'settings']), 'icon' => 'heart', 'desc' => 'Pengaturan satu sehat'],
    ];
    return $this->draw('manage.html', ['sub_modules' => $sub_modules]);
  }

  public function getToken()
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->settings->get('satu_sehat.authurl') . '/accesstoken?grant_type=client_credentials',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => 'client_id=' . $this->clientid . '&client_secret=' . $this->secretkey,
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;    
    // exit();
  }

  private static $cachedToken = null;
  private static $cachedTokenExpire = 0;

  private function getAccessToken(): string
  {
    $now = time();

    if (self::$cachedToken !== null && (self::$cachedTokenExpire - $now) > 300) {
      return self::$cachedToken;
    }

    $storedToken = $this->settings->get('satu_sehat', 'token');
    $storedExpire = intval($this->settings->get('satu_sehat', 'token_expire'));
    if (is_string($storedToken) && $storedToken !== '' && ($storedExpire - $now) > 300) {
      self::$cachedToken = $storedToken;
      self::$cachedTokenExpire = $storedExpire;
      return $storedToken;
    }

    $raw = $this->getToken();
    $obj = json_decode($raw);
    if (is_object($obj) && isset($obj->access_token) && is_string($obj->access_token) && $obj->access_token !== '') {
      $durasi = 3600;
      if (isset($obj->expires_in) && is_numeric($obj->expires_in) && intval($obj->expires_in) > 0) {
        $durasi = intval($obj->expires_in);
      }
      $expired = $now + $durasi;
      try {
        $this->settings->set('satu_sehat', 'token', $obj->access_token);
        $this->settings->set('satu_sehat', 'token_expire', (string) $expired);
      } catch (\Throwable $e) {
      }
      self::$cachedToken = $obj->access_token;
      self::$cachedTokenExpire = $expired;
      return $obj->access_token;
    }
    return '';
  }

  public function getPractitioner($nik_dokter)
  {
    $nik_dokter = trim((string) $nik_dokter);

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Practitioner?identifier=https://fhir.kemkes.go.id/id/nik|' . $nik_dokter,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;
    // exit();

  }

  public function getDicomRouter()
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => 'https://api-satusehat.kemkes.go.id/dicom-router',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo '<pre>' . $response . '</pre>';
    exit();

  }

  public function getPractitionerID($nik_dokter)
  {
    echo json_decode($this->getPractitioner($nik_dokter))->entry[0]->resource->id;
    exit();
  }

  public function getPractitionerByID($id_dokter)
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Practitioner/' . $id_dokter,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'GET',
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getPatient($nik_pasien)
  {
    $nik_pasien = trim((string) $nik_pasien);

    $cacheKey = 'patient:' . $nik_pasien;
    $cached = $this->settings->get('satu_sehat', $cacheKey);
    if (is_string($cached) && $cached !== '') {
      return $cached;
    }

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Patient?identifier=https://fhir.kemkes.go.id/id/nik|' . $nik_pasien,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));

    $response = curl_exec($curl);

    curl_close($curl);

    $obj = json_decode($response);
    if (is_object($obj) && isset($obj->entry) && is_array($obj->entry) && isset($obj->entry[0]) && isset($obj->entry[0]->resource) && isset($obj->entry[0]->resource->id)) {
      try {
        $this->settings->set(
          'satu_sehat',
          $cacheKey,
          json_encode(array('entry' => array(array('resource' => array('id' => $obj->entry[0]->resource->id)))))
        );
      } catch (\Throwable $e) {
      }
    }
    return $response;
    // echo $response;
    // exit();

  }

  public function getPatientID($nik_pasien)
  {
    echo json_decode($this->getPatient($nik_pasien))->entry[0]->resource->id;
    exit();
  }

  public function getPatientByID($id_pasien)
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Patient/' . $id_pasien,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'GET',
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getOrganization($kode_departemen, $kode_organization = '')
  {
    $partOf = $this->organizationid;
    $nameResource = $this->core->getDepartemenInfo($kode_departemen);
    if ($kode_organization != '') {
      $partOf = $kode_organization;
      $nameResource = $this->core->getPoliklinikInfo('nm_poli', $kode_departemen);
    }
    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Organization",
        "active": true,
        "identifier": [
            {
                "use": "official",
                "system": "http://sys-ids.kemkes.go.id/organization/' . $this->organizationid . '",
                "value": "' . $kode_departemen . '"
            }
        ],
        "type": [
            {
                "coding": [
                    {
                        "system": "http://terminology.hl7.org/CodeSystem/organization-type",
                        "code": "dept",
                        "display": "Hospital Department"
                    }
                ]
            }
        ],
        "name": "' . $nameResource . '",
        "telecom": [
            {
                "system": "phone",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "email",
                "value": "' . $this->settings->get('settings.email') . '",
                "use": "work"
            },
            {
                "system": "url",
                "value": "www.' . $this->settings->get('settings.email') . '",
                "use": "work"
            }
        ],
        "address": [
            {
                "use": "work",
                "type": "both",
                "line": [
                    "' . $this->settings->get('settings.alamat') . '"
                ],
                "city": "' . $this->settings->get('settings.kota') . '",
                "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
                "country": "ID",
                "extension": [
                    {
                        "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                        "extension": [
                            {
                                "url": "province",
                                "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                            },
                            {
                                "url": "city",
                                "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                            },
                            {
                                "url": "district",
                                "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                            },
                            {
                                "url": "village",
                                "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                            }
                        ]
                    }
                ]
            }
        ],
        "partOf": {
            "reference": "Organization/' . $partOf . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;
    // exit();    
  }

  public function getOrganizationById($kode_departemen)
  {

    $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization/' . $mlite_satu_sehat_departemen['id_organisasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getOrganizationByPart($kode_departemen)
  {

    $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization?partof=' . $this->organizationid,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getOrganizationUpdate($kode_departemen)
  {

    $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization/' . $mlite_satu_sehat_departemen['id_organisasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'PUT',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Organization",
        "id":"' . $mlite_satu_sehat_departemen['id_organisasi_satusehat'] . '",
        "active": true,
        "identifier": [
            {
                "use": "official",
                "system": "http://sys-ids.kemkes.go.id/organization/' . $this->organizationid . '",
                "value": "' . $kode_departemen . '"
            }
        ],
        "type": [
            {
                "coding": [
                    {
                        "system": "http://terminology.hl7.org/CodeSystem/organization-type",
                        "code": "dept",
                        "display": "Hospital Department"
                    }
                ]
            }
        ],
        "name": "' . $this->core->getDepartemenInfo($kode_departemen) . '",
        "telecom": [
            {
                "system": "phone",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "email",
                "value": "' . $this->settings->get('settings.email') . '",
                "use": "work"
            },
            {
                "system": "url",
                "value": "www.' . $this->settings->get('settings.email') . '",
                "use": "work"
            }
        ],
        "address": [
            {
                "use": "work",
                "type": "both",
                "line": [
                    "' . $this->settings->get('settings.alamat') . '"
                ],
                "city": "' . $this->settings->get('settings.kota') . '",
                "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
                "country": "ID",
                "extension": [
                    {
                        "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                        "extension": [
                            {
                                "url": "province",
                                "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                            },
                            {
                                "url": "city",
                                "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                            },
                            {
                                "url": "district",
                                "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                            },
                            {
                                "url": "village",
                                "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                            }
                        ]
                    }
                ]
            }
        ],
        "partOf": {
            "reference": "Organization/' . $this->settings->get('satu_sehat.organizationid') . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getLocation($kode, $kode_organization = '')
  {
    $lokasi = '';
    if (!empty($this->core->getPoliklinikInfo('nm_poli', $kode))) {
      $lokasi = $this->core->getPoliklinikInfo('nm_poli', $kode);
    } else {
      $lokasi = $this->core->getBangsalInfo('nm_bangsal', $kode);
    }

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Location',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Location",
        "identifier": [
            {
                "system": "http://sys-ids.kemkes.go.id/location/' . $this->organizationid . '",
                "value": "' . $kode . '"
            }
        ],
        "status": "active",
        "name": "' . $lokasi . '",
        "description": "' . $kode . ' - ' . $lokasi . '",
        "mode": "instance",
        "telecom": [
          {
              "system": "phone",
              "value": "' . $this->settings->get('settings.nomor_telepon') . '",
              "use": "work"
          },
          {
              "system": "email",
              "value": "' . $this->settings->get('settings.email') . '",
              "use": "work"
          },
          {
              "system": "url",
              "value": "www.' . $this->settings->get('settings.email') . '",
              "use": "work"
          }
        ],
        "address": {
            "use": "work",
            "line": [
                "' . $this->settings->get('settings.alamat') . '"
            ],
            "city": "' . $this->settings->get('settings.kota') . '",
            "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
            "country": "ID",
            "extension": [
                {
                    "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                    "extension": [
                        {
                            "url": "province",
                            "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                        },
                        {
                            "url": "city",
                            "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                        },
                        {
                            "url": "district",
                            "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                        },
                        {
                            "url": "village",
                            "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                        },
                        {
                            "url": "rt",
                            "valueCode": "1"
                        },
                        {
                            "url": "rw",
                            "valueCode": "2"
                        }
                    ]
                }
            ]
        },
        "physicalType": {
            "coding": [
                {
                    "system": "http://terminology.hl7.org/CodeSystem/location-physical-type",
                    "code": "ro",
                    "display": "Room"
                }
            ]
        },
        "position": {
            "longitude": ' . $this->settings->get('satu_sehat.longitude') . ',
            "latitude": ' . $this->settings->get('satu_sehat.latitude') . ',
            "altitude": 0
      },
        "managingOrganization": {
            "reference": "Organization/' . $kode_organization . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    if (json_decode($response)->issue[0]->code == 'duplicate') {
      $curl = curl_init();
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->settings->get('satu_sehat.fhirurl') . '/Location?organization=' . $kode_organization,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'GET',
      ));

      $response = curl_exec($curl);
    }

    curl_close($curl);

    return $response;
    // echo $response;
  }

  public function getLocationByOrgId($kode_departemen)
  {

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Location?organization=' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getLocationUpdate($kode_departemen)
  {

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Location/' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'PUT',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Location",
        "id": "' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] . '",
        "identifier": [
            {
                "system": "http://sys-ids.kemkes.go.id/location/' . $this->organizationid . '",
                "value": "' . $mlite_satu_sehat_lokasi['kode'] . '"
            }
        ],
        "status": "inactive",
        "name": "' . $mlite_satu_sehat_lokasi['lokasi'] . '",
        "description": "' . $mlite_satu_sehat_lokasi['kode'] . ' - ' . $mlite_satu_sehat_lokasi['lokasi'] . '",
        "mode": "instance",
        "telecom": [
            {
                "system": "phone",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "fax",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "email",
                "value": "' . $this->settings->get('settings.email') . '"
            },
            {
                "system": "url",
                "value": "' . $this->settings->get('settings.website') . '",
                "use": "work"
            }
        ],
        "address": {
            "use": "work",
            "line": [
                "' . $this->settings->get('settings.alamat') . '"
            ],
            "city": "' . $this->settings->get('settings.kota') . '",
            "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
            "country": "ID",
            "extension": [
                {
                    "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                    "extension": [
                        {
                            "url": "province",
                            "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                        },
                        {
                            "url": "city",
                            "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                        },
                        {
                            "url": "district",
                            "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                        },
                        {
                            "url": "village",
                            "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                        },
                        {
                            "url": "rt",
                            "valueCode": "1"
                        },
                        {
                            "url": "rw",
                            "valueCode": "2"
                        }
                    ]
                }
            ]
        },
        "physicalType": {
            "coding": [
                {
                    "system": "http://terminology.hl7.org/CodeSystem/location-physical-type",
                    "code": "ro",
                    "display": "Room"
                }
            ]
        },
        "position": {
            "longitude": -6.23115426275766,
            "latitude": 106.83239885393944,
            "altitude": 0
        },
        "managingOrganization": {
            "reference": "Organization/' . $this->settings->get('satu_sehat.organizationid') . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getEncounter($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $existing_enc = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    if (isset_or($existing_enc['id_encounter'], '') !== '') {
      $resp = json_encode([
        'pesan' => 'sudah terkirim',
        'id_encounter' => $existing_enc['id_encounter']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('encounter.html', ['pesan' => 'Data Encounter sudah pernah terkirim (id_encounter terisi).', 'response' => $resp, 'json' => '']);
      } else {
        echo $resp;
      }
      exit();
    }

    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $endTime = date("H:i:s", strtotime('+10 minutes', strtotime($jam_reg)));

    $igd = $this->settings->get('settings.igd') ?: 'UGD';
    $code = 'AMB';
    $display = 'ambulatory';
    if ($kd_poli == $igd) {
      $code = 'EMER';
      $display = 'emergency';
    } elseif ($status_lanjut == 'Ranap') {
      $kd_kamar = $this->core->getKamarInapInfo('kd_kamar', $no_rawat);
      $kd_bangsal = $this->core->getKamarInfo('kd_bangsal', $kd_kamar);
      $nm_bangsal = $this->core->getBangsalInfo('nm_bangsal', $kd_bangsal);
      $kd_poli = !empty($kd_kamar) ? $kd_kamar : $kd_poli;
      $nm_poli = !empty($nm_bangsal) ? $nm_bangsal : $nm_poli;
      $code = 'IMP';
      $display = 'inpatient encounter';
    }

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();
    if (!$mlite_satu_sehat_lokasi && $status_lanjut == 'Ranap') {
      if (!empty($kd_bangsal)) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_bangsal)->oneArray();
      }
      if (!$mlite_satu_sehat_lokasi) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', 'RANAP')->oneArray();
      }
    }
    $praktisi_id = isset($no_ktp_dokter['practitioner_id']) ? $no_ktp_dokter['practitioner_id'] : '';
    $lokasi_id = isset($mlite_satu_sehat_lokasi['id_lokasi_satusehat']) ? $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] : '';

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $curl = curl_init();
    $json = [
      "resourceType" => "Encounter",
      "status" => "arrived",
      "class" => [
        "system" => "http://terminology.hl7.org/CodeSystem/v3-ActCode",
        "code" => $code,
        "display" => $display
      ],
      "subject" => [
        "reference" => "Patient/" . $ihs_patient,
        "display" => $nama_pasien
      ],
      "participant" => [
        [
          "type" => [
            [
              "coding" => [
                [
                  "system" => "http://terminology.hl7.org/CodeSystem/v3-ParticipationType",
                  "code" => "ATND",
                  "display" => "attender"
                ]
              ]
            ]
          ],
          "individual" => [
            "reference" => "Practitioner/" . $praktisi_id,
            "display" => $nama_dokter
          ]
        ]
      ],
      "period" => [
        "start" => $tgl_registrasi . 'T' . $jam_reg . $zonawaktu
      ],
      "location" => [
        [
          "location" => [
            "reference" => "Location/" . $lokasi_id,
            "display" => ($status_lanjut == 'Ranap' && !empty($mlite_satu_sehat_lokasi['lokasi'])) ? $mlite_satu_sehat_lokasi['lokasi'] : ($kd_poli . ' ' . $nm_poli)
          ]
        ]
      ],
      "statusHistory" => [
        [
          "status" => "arrived",
          "period" => [
            "start" => $tgl_registrasi . 'T' . $jam_reg . $zonawaktu,
            "end" => $tgl_registrasi . 'T' . $endTime . $zonawaktu
          ]
        ]
      ],
      "serviceProvider" => [
        "reference" => "Organization/" . $this->organizationid
      ],
      "identifier" => [
        [
          "system" => "http://sys-ids.kemkes.go.id/encounter/" . $this->organizationid,
          "value" => $no_rawat
        ]
      ]
    ];
    $json = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Encounter',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $json,
    ));

    $response = curl_exec($curl);

    $decoded = json_decode($response);
    $id_encounter = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim encounter platform Satu Sehat!!';
    if ($id_encounter) {
      $existing = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($existing) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save(['id_encounter' => $id_encounter]);
      } else {
        $this->db('mlite_satu_sehat_response')->save([
          'no_rawat' => $no_rawat,
          'id_encounter' => $id_encounter
        ]);
      }
      $pesan = 'Sukses mengirim encounter platform Satu Sehat!!';
    }

    curl_close($curl);
    if ($render) {
      echo $this->draw('encounter.html', ['pesan' => $pesan, 'response' => $response, 'json' => $json]);
    } else {
      $data = json_decode($response);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response;
    }
    exit();
  }

  /**
   * Pastikan tabel bantu tracking status Encounter (finished) & multi-item Condition/Procedure tersedia.
   */
  private function _ensureClinicalDetailTables()
  {
    if ($this->clinicalDetailTablesEnsured) {
      return true;
    }
    try {
      $pdo = $this->core->db()->pdo();
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_encounter_status` (
          `no_rawat` varchar(30) NOT NULL,
          `id_encounter` varchar(100) NOT NULL DEFAULT '',
          `encounter_status` varchar(30) NOT NULL DEFAULT '',
          `encounter_class` varchar(20) NOT NULL DEFAULT '',
          `updated_at` datetime DEFAULT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `idx_enc_status` (`encounter_status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
      );
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_condition_response` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(30) NOT NULL,
          `kd_penyakit` varchar(20) NOT NULL,
          `prioritas` tinyint(4) NOT NULL DEFAULT 1,
          `id_condition` varchar(100) NOT NULL,
          `created_at` datetime DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_nr_kd` (`no_rawat`, `kd_penyakit`),
          KEY `idx_nr` (`no_rawat`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
      );
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_procedure_response` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(30) NOT NULL,
          `kode` varchar(20) NOT NULL,
          `prioritas` tinyint(4) NOT NULL DEFAULT 1,
          `id_procedure` varchar(100) NOT NULL,
          `created_at` datetime DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_nr_kode` (`no_rawat`, `kode`),
          KEY `idx_nr` (`no_rawat`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
      );
      $this->clinicalDetailTablesEnsured = true;
      return true;
    } catch (\Throwable $e) {
      return false;
    }
  }

  private function _getEncounterStatusTrack($no_rawat)
  {
    try {
      $stmt = $this->core->db()->pdo()->prepare(
        "SELECT `no_rawat`, `id_encounter`, `encounter_status`, `encounter_class`, `updated_at`
         FROM `mlite_satu_sehat_encounter_status` WHERE `no_rawat` = ? LIMIT 1"
      );
      $stmt->execute([$no_rawat]);
      $row = $stmt->fetch(\PDO::FETCH_ASSOC);
      return is_array($row) ? $row : null;
    } catch (\Throwable $e) {
      return null;
    }
  }

  private function _saveEncounterStatusTrack($no_rawat, $id_encounter, $status, $class)
  {
    if (!$this->_ensureClinicalDetailTables()) {
      return false;
    }
    try {
      $stmt = $this->core->db()->pdo()->prepare(
        "INSERT INTO `mlite_satu_sehat_encounter_status`
         (`no_rawat`, `id_encounter`, `encounter_status`, `encounter_class`, `updated_at`)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           `id_encounter` = VALUES(`id_encounter`),
           `encounter_status` = VALUES(`encounter_status`),
           `encounter_class` = VALUES(`encounter_class`),
           `updated_at` = VALUES(`updated_at`)"
      );
      return $stmt->execute([$no_rawat, $id_encounter, $status, $class, date('Y-m-d H:i:s')]);
    } catch (\Throwable $e) {
      return false;
    }
  }

  private function _getSentConditionsMap($no_rawat)
  {
    $map = [];
    try {
      $stmt = $this->core->db()->pdo()->prepare(
        "SELECT `kd_penyakit`, `prioritas`, `id_condition`
         FROM `mlite_satu_sehat_condition_response`
         WHERE `no_rawat` = ? AND `id_condition` != ''
         ORDER BY `prioritas` ASC, `id` ASC"
      );
      $stmt->execute([$no_rawat]);
      foreach ((array) $stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $kd = trim((string) ($r['kd_penyakit'] ?? ''));
        $id = trim((string) ($r['id_condition'] ?? ''));
        if ($kd !== '' && $id !== '') {
          $map[$kd] = $id;
        }
      }
    } catch (\Throwable $e) {
    }
    return $map;
  }

  private function _saveConditionResponseItem($no_rawat, $kd_penyakit, $prioritas, $id_condition)
  {
    if (!$this->_ensureClinicalDetailTables()) {
      return false;
    }
    try {
      $stmt = $this->core->db()->pdo()->prepare(
        "INSERT INTO `mlite_satu_sehat_condition_response`
         (`no_rawat`, `kd_penyakit`, `prioritas`, `id_condition`, `created_at`)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           `prioritas` = VALUES(`prioritas`),
           `id_condition` = VALUES(`id_condition`)"
      );
      return $stmt->execute([$no_rawat, $kd_penyakit, (int) $prioritas, $id_condition, date('Y-m-d H:i:s')]);
    } catch (\Throwable $e) {
      return false;
    }
  }

  private function _getSentProceduresMap($no_rawat)
  {
    $map = [];
    try {
      $stmt = $this->core->db()->pdo()->prepare(
        "SELECT `kode`, `prioritas`, `id_procedure`
         FROM `mlite_satu_sehat_procedure_response`
         WHERE `no_rawat` = ? AND `id_procedure` != ''
         ORDER BY `prioritas` ASC, `id` ASC"
      );
      $stmt->execute([$no_rawat]);
      foreach ((array) $stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $kode = trim((string) ($r['kode'] ?? ''));
        $id = trim((string) ($r['id_procedure'] ?? ''));
        if ($kode !== '' && $id !== '') {
          $map[$kode] = $id;
        }
      }
    } catch (\Throwable $e) {
    }
    return $map;
  }

  private function _saveProcedureResponseItem($no_rawat, $kode, $prioritas, $id_procedure)
  {
    if (!$this->_ensureClinicalDetailTables()) {
      return false;
    }
    try {
      $stmt = $this->core->db()->pdo()->prepare(
        "INSERT INTO `mlite_satu_sehat_procedure_response`
         (`no_rawat`, `kode`, `prioritas`, `id_procedure`, `created_at`)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           `prioritas` = VALUES(`prioritas`),
           `id_procedure` = VALUES(`id_procedure`)"
      );
      return $stmt->execute([$no_rawat, $kode, (int) $prioritas, $id_procedure, date('Y-m-d H:i:s')]);
    } catch (\Throwable $e) {
      return false;
    }
  }

  private function _getAllDiagnosaRows($no_rawat, $status_lanjut)
  {
    $rows = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
      ->where('diagnosa_pasien.no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $status_lanjut)
      ->asc('diagnosa_pasien.prioritas')
      ->toArray();
    if (empty($rows)) {
      $rows = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
        ->where('diagnosa_pasien.no_rawat', $no_rawat)
        ->asc('diagnosa_pasien.prioritas')
        ->toArray();
    }
    $dedup = [];
    $seen = [];
    foreach ((array) $rows as $r) {
      $kd = trim((string) ($r['kd_penyakit'] ?? ''));
      $nm = trim((string) ($r['nm_penyakit'] ?? ''));
      if ($kd === '' || $nm === '' || isset($seen[$kd])) {
        continue;
      }
      $seen[$kd] = true;
      $dedup[] = $r;
    }
    return $dedup;
  }

  private function _getAllProsedurRows($no_rawat, $status_lanjut)
  {
    $rows = $this->db('prosedur_pasien')
      ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
      ->where('prosedur_pasien.no_rawat', $no_rawat)
      ->where('prosedur_pasien.status', $status_lanjut)
      ->asc('prosedur_pasien.prioritas')
      ->toArray();
    if (empty($rows)) {
      $rows = $this->db('prosedur_pasien')
        ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
        ->where('prosedur_pasien.no_rawat', $no_rawat)
        ->asc('prosedur_pasien.prioritas')
        ->toArray();
    }
    $dedup = [];
    $seen = [];
    foreach ((array) $rows as $r) {
      $kode = trim((string) ($r['kode'] ?? ''));
      $desk = trim((string) ($r['deskripsi_panjang'] ?? ''));
      if ($kode === '' || $desk === '' || isset($seen[$kode])) {
        continue;
      }
      $seen[$kode] = true;
      $dedup[] = $r;
    }
    return $dedup;
  }

  /**
   * Sinkronisasi PUT /Encounter/{id_encounter} ke SatuSehat (mis. memperbaiki class AMB -> EMER
   * untuk kunjungan IGD/UGD yang telanjur terkirim sebagai Rawat Jalan, serta melengkapi status finished).
   */
  private function syncEncounterClassAndStatus($no_rawat)
  {
    $no_rawat = revertNoRawat($no_rawat);
    $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    if (!$reg) {
      return ['status' => 'error', 'no_rawat' => $no_rawat, 'message' => 'Data reg_periksa tidak ditemukan.'];
    }

    $respRow = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $id_encounter = is_array($respRow) ? trim((string) ($respRow['id_encounter'] ?? '')) : '';
    if ($id_encounter === '') {
      return ['status' => 'error', 'no_rawat' => $no_rawat, 'message' => 'ID Encounter belum ada. Kirim Encounter terlebih dahulu.'];
    }

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    } elseif ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }

    $kd_poli = (string) $reg['kd_poli'];
    $nm_poli = (string) $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = (string) $reg['kd_dokter'];
    $status_lanjut = (string) $reg['status_lanjut'];
    $tgl_registrasi = (string) $reg['tgl_registrasi'];
    $jam_reg = (string) $reg['jam_reg'];

    $igd = $this->settings->get('settings.igd') ?: 'UGD';
    $code = 'AMB';
    $display = 'ambulatory';
    if ($kd_poli == $igd) {
      $code = 'EMER';
      $display = 'emergency';
    } elseif ($status_lanjut == 'Ranap') {
      $kd_kamar = $this->core->getKamarInapInfo('kd_kamar', $no_rawat);
      $kd_bangsal = $this->core->getKamarInfo('kd_bangsal', $kd_kamar);
      $nm_bangsal = $this->core->getBangsalInfo('nm_bangsal', $kd_bangsal);
      $kd_poli = !empty($kd_kamar) ? $kd_kamar : $kd_poli;
      $nm_poli = !empty($nm_bangsal) ? $nm_bangsal : $nm_poli;
      $code = 'IMP';
      $display = 'inpatient encounter';
    }

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();
    if (!$mlite_satu_sehat_lokasi && $status_lanjut == 'Ranap') {
      if (!empty($kd_bangsal)) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_bangsal)->oneArray();
      }
      if (!$mlite_satu_sehat_lokasi) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', 'RANAP')->oneArray();
      }
    }
    $lokasi_id = isset($mlite_satu_sehat_lokasi['id_lokasi_satusehat']) ? trim((string) $mlite_satu_sehat_lokasi['id_lokasi_satusehat']) : '';
    $lokasi_display = ($status_lanjut == 'Ranap' && !empty($mlite_satu_sehat_lokasi['lokasi']))
      ? $mlite_satu_sehat_lokasi['lokasi']
      : trim($kd_poli . ' ' . $nm_poli);

    // Fast-path idempoten: jika status finished + class sudah tercatat cocok di DB lokal, tidak perlu panggil SATUSEHAT ulang.
    $trackedEnc = $this->_getEncounterStatusTrack($no_rawat);
    if (
      is_array($trackedEnc)
      && trim((string) ($trackedEnc['id_encounter'] ?? '')) === $id_encounter
      && trim((string) ($trackedEnc['encounter_status'] ?? '')) === 'finished'
      && trim((string) ($trackedEnc['encounter_class'] ?? '')) === $code
    ) {
      return [
        'status' => 'already_finished',
        'no_rawat' => $no_rawat,
        'id_encounter' => $id_encounter,
        'old_class' => $code,
        'new_class' => $code,
        'encounter_status' => 'finished',
        'message' => 'Encounter sudah berstatus finished (' . $code . ').',
        'raw_response' => ['id' => $id_encounter, 'status' => 'finished', 'class' => $code]
      ];
    }

    $token = $this->getAccessToken();
    if ($token === '') {
      return ['status' => 'error', 'no_rawat' => $no_rawat, 'id_encounter' => $id_encounter, 'message' => 'Gagal mendapatkan access token SatuSehat.'];
    }

    // 1. Ambil resource Encounter saat ini dari SatuSehat agar subject/participant/meta tetap konsisten
    $chGet = curl_init();
    curl_setopt_array($chGet, [
      CURLOPT_URL => $this->fhirurl . '/Encounter/' . rawurlencode($id_encounter),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 30,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $token],
      CURLOPT_CUSTOMREQUEST => 'GET',
    ]);
    $rawExisting = curl_exec($chGet);
    curl_close($chGet);
    $existingEnc = json_decode((string) $rawExisting, true);

    $oldClass = (is_array($existingEnc) && isset($existingEnc['class']['code'])) ? (string) $existingEnc['class']['code'] : '';
    $oldStatus = (is_array($existingEnc) && isset($existingEnc['status'])) ? (string) $existingEnc['status'] : '';

    $id_condition = is_array($respRow) ? trim((string) ($respRow['id_condition'] ?? '')) : '';
    if ($oldClass === $code && ($oldStatus === 'finished' || $id_condition === '')) {
      if ($oldStatus === 'finished') {
        $this->_saveEncounterStatusTrack($no_rawat, $id_encounter, 'finished', $code);
      }
      return [
        'status' => 'already_emer',
        'no_rawat' => $no_rawat,
        'id_encounter' => $id_encounter,
        'old_class' => $oldClass,
        'new_class' => $code,
        'encounter_status' => $oldStatus,
        'message' => 'Encounter sudah bertipe ' . $code . ' (' . $oldStatus . ').',
        'raw_response' => is_array($existingEnc) ? $existingEnc : ['id' => $id_encounter, 'class' => $code]
      ];
    }

    // Siapkan komponen waktu & klinis untuk upgrade ke finished bila Condition sudah ada
    $pemeriksaan = $this->resolvePemeriksaanPasien($no_rawat, $status_lanjut, (string) $reg['kd_poli']);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();

    $startTs = strtotime($tgl_registrasi . ' ' . $jam_reg);
    if (!$startTs) {
      $startTs = time();
    }
    $inProgDate = !empty($pemeriksaan['tgl_perawatan']) ? $pemeriksaan['tgl_perawatan'] : $tgl_registrasi;
    $inProgTime = !empty($pemeriksaan['jam_rawat']) ? $pemeriksaan['jam_rawat'] : $jam_reg;
    $inProgTs = strtotime($inProgDate . ' ' . $inProgTime);
    if (!$inProgTs || $inProgTs < $startTs) {
      $inProgTs = $startTs;
    }

    $endDate = $mlite_billing['tgl_billing'] ?? '';
    $endTime = $mlite_billing['jam_billing'] ?? '';
    if (empty($endDate) || $endDate === '0000-00-00') {
      $endDate = $inProgDate;
      $endTime = !empty($pemeriksaan['jam_rawat']) ? $pemeriksaan['jam_rawat'] : date('H:i:s', $inProgTs + 600);
    }
    $endTs = strtotime($endDate . ' ' . $endTime);
    if (!$endTs || $endTs < $inProgTs) {
      $endTs = $inProgTs + 300;
    }

    $isoStart = date('Y-m-d\TH:i:s', $startTs) . $zonawaktu;
    $isoInProg = date('Y-m-d\TH:i:s', $inProgTs) . $zonawaktu;
    $isoEnd = date('Y-m-d\TH:i:s', $endTs) . $zonawaktu;

    // Bangun base payload dari existing Encounter (jika valid) atau dari DB lokal
    if (is_array($existingEnc) && ($existingEnc['resourceType'] ?? '') === 'Encounter') {
      $payload = $existingEnc;
    } else {
      $no_rkm_medis = (string) $reg['no_rkm_medis'];
      $no_ktp_pasien = (string) $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $nama_pasien = (string) $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $nama_dokter = (string) $this->core->getPegawaiInfo('nama', $kd_dokter);
      $mapPrak = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
      $praktisi_id = isset($mapPrak['practitioner_id']) ? trim((string) $mapPrak['practitioner_id']) : '';

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $ihs_patient = '';
      if (is_object($__patientJson) && isset($__patientJson->entry[0]->resource->id)) {
        $ihs_patient = $__patientJson->entry[0]->resource->id;
      }
      if ($ihs_patient === '' || $praktisi_id === '' || $lokasi_id === '') {
        return ['status' => 'error', 'no_rawat' => $no_rawat, 'id_encounter' => $id_encounter, 'message' => 'Data IHS pasien / praktisi / lokasi tidak lengkap untuk PUT Encounter.'];
      }
      $payload = [
        'resourceType' => 'Encounter',
        'id' => $id_encounter,
        'status' => 'arrived',
        'subject' => ['reference' => 'Patient/' . $ihs_patient, 'display' => $nama_pasien],
        'participant' => [[
          'type' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType', 'code' => 'ATND', 'display' => 'attender']]]],
          'individual' => ['reference' => 'Practitioner/' . $praktisi_id, 'display' => $nama_dokter]
        ]],
        'period' => ['start' => $isoStart],
        'statusHistory' => [['status' => 'arrived', 'period' => ['start' => $isoStart, 'end' => $isoEnd]]],
        'serviceProvider' => ['reference' => 'Organization/' . $this->organizationid],
        'identifier' => [['system' => 'http://sys-ids.kemkes.go.id/encounter/' . $this->organizationid, 'value' => $no_rawat]]
      ];
    }

    $payload['id'] = $id_encounter;
    $payload['class'] = [
      'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
      'code' => $code,
      'display' => $display
    ];
    if ($lokasi_id !== '') {
      $payload['location'] = [[
        'location' => [
          'reference' => 'Location/' . $lokasi_id,
          'display' => $lokasi_display
        ]
      ]];
    }

    // Jika id_condition sudah ada, lengkapi ke finished + seluruh diagnosis yang sudah terkirim agar siklus Encounter tuntas
    $fullPayload = $payload;
    if ($id_condition !== '') {
      $allDiagRows = $this->_getAllDiagnosaRows($no_rawat, $status_lanjut);
      $sentCondMap = $this->_getSentConditionsMap($no_rawat);
      $diagnosisEntries = [];
      $addedCondIds = [];
      $rank = 1;

      foreach ($allDiagRows as $idxDiag => $dRow) {
        $kdP = trim((string) ($dRow['kd_penyakit'] ?? ''));
        $nmP = trim((string) ($dRow['nm_penyakit'] ?? ''));
        $cid = $sentCondMap[$kdP] ?? (($idxDiag === 0) ? $id_condition : '');
        if ($cid === '' || isset($addedCondIds[$cid])) {
          continue;
        }
        $addedCondIds[$cid] = true;
        $diagnosisEntries[] = [
          'condition' => [
            'reference' => 'Condition/' . $cid,
            'display' => $nmP !== '' ? $nmP : 'Diagnosis'
          ],
          'use' => [
            'coding' => [[
              'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
              'code' => 'DD',
              'display' => 'Discharge diagnosis'
            ]]
          ],
          'rank' => $rank++
        ];
      }
      if (empty($diagnosisEntries)) {
        $diagnosisEntries[] = [
          'condition' => [
            'reference' => 'Condition/' . $id_condition,
            'display' => 'Diagnosis'
          ],
          'use' => [
            'coding' => [[
              'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
              'code' => 'DD',
              'display' => 'Discharge diagnosis'
            ]]
          ],
          'rank' => 1
        ];
      }

      $fullPayload['status'] = 'finished';
      $fullPayload['period'] = ['start' => $isoStart, 'end' => $isoEnd];
      $fullPayload['diagnosis'] = $diagnosisEntries;
      $fullPayload['statusHistory'] = [
        ['status' => 'arrived', 'period' => ['start' => $isoStart, 'end' => $isoInProg]],
        ['status' => 'in-progress', 'period' => ['start' => $isoInProg, 'end' => $isoEnd]],
        ['status' => 'finished', 'period' => ['start' => $isoEnd, 'end' => $isoEnd]]
      ];
    }

    $sendPut = function (array $body) use ($id_encounter, $token) {
      $ch = curl_init();
      curl_setopt_array($ch, [
        CURLOPT_URL => $this->fhirurl . '/Encounter/' . rawurlencode($id_encounter),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
      ]);
      $resp = curl_exec($ch);
      curl_close($ch);
      return $resp;
    };

    $putRespRaw = $sendPut($fullPayload);
    $putDecoded = json_decode((string) $putRespRaw, true);

    // Fallback: bila upgrade ke finished ditolak validator (mis. constraint waktu/condition lama),
    // tetap lakukan PUT minimal untuk mengubah class ke EMER & lokasi UGD.
    if ((!is_array($putDecoded) || ($putDecoded['resourceType'] ?? '') !== 'Encounter') && $id_condition !== '') {
      $putRespRaw = $sendPut($payload);
      $putDecoded = json_decode((string) $putRespRaw, true);
    }

    if (is_array($putDecoded) && ($putDecoded['resourceType'] ?? '') === 'Encounter' && !empty($putDecoded['id'])) {
      $newClass = (string) ($putDecoded['class']['code'] ?? $code);
      $newStatus = (string) ($putDecoded['status'] ?? '');
      if ($newStatus === 'finished') {
        $this->_saveEncounterStatusTrack($no_rawat, $id_encounter, 'finished', $newClass);
      }
      return [
        'status' => 'updated',
        'no_rawat' => $no_rawat,
        'id_encounter' => $id_encounter,
        'old_class' => $oldClass ?: '-',
        'new_class' => $newClass,
        'encounter_status' => $newStatus,
        'message' => 'Berhasil update Encounter (' . ($oldClass ?: '?') . ' -> ' . $newClass . ', status: ' . $newStatus . ').',
        'raw_response' => $putDecoded
      ];
    }

    $errText = 'Gagal melakukan PUT Encounter ke SatuSehat.';
    if (is_array($putDecoded) && isset($putDecoded['issue'][0]['details']['text'])) {
      $errText = (string) $putDecoded['issue'][0]['details']['text'];
    } elseif (is_array($putDecoded) && isset($putDecoded['issue'][0]['diagnostics'])) {
      $errText = (string) $putDecoded['issue'][0]['diagnostics'];
    }
    return [
      'status' => 'error',
      'no_rawat' => $no_rawat,
      'id_encounter' => $id_encounter,
      'old_class' => $oldClass ?: '-',
      'new_class' => $code,
      'message' => $errText,
      'raw_response' => $putDecoded ?: ['raw' => (string) $putRespRaw]
    ];
  }

  public function getUpdateEncounter($no_rawat, $render = true)
  {
    $res = $this->syncEncounterClassAndStatus($no_rawat);
    $responseJson = json_encode($res['raw_response'] ?? $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $pesan = $res['message'] ?? 'Sinkronisasi Encounter selesai.';
    if ($render) {
      echo $this->draw('encounter.html', ['pesan' => $pesan, 'response' => $responseJson]);
    } else {
      header('Content-Type: application/json');
      if (($res['status'] ?? '') === 'error') {
        $res['error'] = $pesan;
      } else {
        $res['pesan'] = $pesan;
      }
      echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    exit();
  }

  public function postListSyncIgd()
  {
    header('Content-Type: application/json');
    $start = isset($_POST['tanggal_awal']) ? trim((string) $_POST['tanggal_awal']) : date('Y-m-d');
    $end = isset($_POST['tanggal_akhir']) ? trim((string) $_POST['tanggal_akhir']) : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
      echo json_encode(['status' => 'error', 'message' => 'Format tanggal tidak valid.']);
      exit();
    }
    if ($start > $end) {
      $tmp = $start;
      $start = $end;
      $end = $tmp;
    }

    $igd = $this->settings->get('settings.igd') ?: 'UGD';
    $rows = $this->db('reg_periksa')
      ->select([
        'no_rawat' => 'reg_periksa.no_rawat',
        'tgl_registrasi' => 'reg_periksa.tgl_registrasi',
        'no_rkm_medis' => 'reg_periksa.no_rkm_medis',
        'nm_pasien' => 'pasien.nm_pasien',
        'id_encounter' => 'mlite_satu_sehat_response.id_encounter'
      ])
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->leftJoin('mlite_satu_sehat_response', 'mlite_satu_sehat_response.no_rawat=reg_periksa.no_rawat')
      ->where('reg_periksa.kd_poli', $igd)
      ->where('reg_periksa.stts', '!=', 'Batal')
      ->where('reg_periksa.tgl_registrasi', '>=', $start)
      ->where('reg_periksa.tgl_registrasi', '<=', $end)
      ->asc('reg_periksa.tgl_registrasi')
      ->toArray();

    $sentList = [];
    $unsentCount = 0;
    foreach ((array) $rows as $r) {
      $idEnc = trim((string) ($r['id_encounter'] ?? ''));
      if ($idEnc !== '') {
        $sentList[] = [
          'no_rawat' => (string) $r['no_rawat'],
          'tgl_registrasi' => (string) $r['tgl_registrasi'],
          'nm_pasien' => (string) ($r['nm_pasien'] ?? ''),
          'id_encounter' => $idEnc
        ];
      } else {
        $unsentCount++;
      }
    }

    echo json_encode([
      'status' => 'ok',
      'kd_poli_igd' => $igd,
      'total_igd' => count($rows),
      'total_syncable' => count($sentList),
      'total_unsent' => $unsentCount,
      'items' => $sentList
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
  }

  public function postSyncIgdItem()
  {
    header('Content-Type: application/json');
    $no_rawat = isset($_POST['no_rawat']) ? trim((string) $_POST['no_rawat']) : '';
    if ($no_rawat === '' || !preg_match('/^[0-9\/A-Za-z_-]{5,30}$/', $no_rawat)) {
      echo json_encode(['status' => 'error', 'message' => 'Nomor rawat tidak valid.']);
      exit();
    }
    $res = $this->syncEncounterClassAndStatus($no_rawat);
    unset($res['raw_response']);
    echo json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
  }

  public function getEncounterById($encounter_id, $type)
  {
    if ($type == '') {
      $type = 'ClinicalImpression';
    }
    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/' . $type . '?encounter=' . $encounter_id,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);

    $result = json_decode($response, true);

    echo $result['entry'][0]['resource']['id'] ?? null;
    exit();
  }

  public function getEncounterBundle($no_rawat, $param = '')
  {

    $zonawaktu = '+00:00';

    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $rawInProg = $this->resolvePemeriksaanPasien($no_rawat, $status_lanjut, $kd_poli);
    $inProg = [
      'tgl' => $rawInProg['tgl_perawatan'] ?? '',
      'jam' => $rawInProg['jam_rawat'] ?? '',
      'respirasi' => $rawInProg['respirasi'] ?? '',
      'suhu' => $rawInProg['suhu_tubuh'] ?? '',
      'tensi' => $rawInProg['tensi'] ?? '',
      'nadi' => $rawInProg['nadi'] ?? '',
      'penilaian' => $rawInProg['penilaian'] ?? '',
      'keluhan' => $rawInProg['keluhan'] ?? '',
    ];
    $diagnosa_pasien = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $status_lanjut)
      ->where('prioritas', '1')
      ->oneArray();
    if (!$diagnosa_pasien) {
      $diagnosa_pasien = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
    }
    $_prosedure_pasien = $this->db('prosedur_pasien')->select(['deskripsi_pendek' => 'icd9.deskripsi_pendek', 'kode' => 'icd9.kode'])->join('icd9', 'icd9.kode = prosedur_pasien.kode')->where('prosedur_pasien.no_rawat', $no_rawat)->where('prosedur_pasien.status', $status_lanjut)->where('prosedur_pasien.prioritas', '1')->oneArray();
    if (!$_prosedure_pasien) {
      $_prosedure_pasien = $this->db('prosedur_pasien')->select(['deskripsi_pendek' => 'icd9.deskripsi_pendek', 'kode' => 'icd9.kode'])->join('icd9', 'icd9.kode = prosedur_pasien.kode')->where('prosedur_pasien.no_rawat', $no_rawat)->oneArray();
    }
    $prosedure_pasien = $_prosedure_pasien['deskripsi_pendek'] ?? '';
    $kode_prosedure_pasien = $_prosedure_pasien['kode'] ?? '';
    // Harden: avoid deprecated calls with null and only mutate when safe
    if ($kode_prosedure_pasien !== '' && strpos($kode_prosedure_pasien, '.') === false && strlen($kode_prosedure_pasien) >= 2) {
      $kode_prosedure_pasien = substr_replace($kode_prosedure_pasien, '.', 2, 0);
    }

    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $igd = $this->settings->get('settings.igd') ?: 'UGD';
    $code = 'AMB';
    $display = 'ambulatory';
    if ($kd_poli == $igd) {
      $code = 'EMER';
      $display = 'emergency';
    } elseif ($status_lanjut == 'Ranap') {
      $kd_kamar = $this->core->getKamarInapInfo('kd_kamar', $no_rawat);
      $kd_bangsal = $this->core->getKamarInfo('kd_bangsal', $kd_kamar);
      $nm_bangsal = $this->core->getBangsalInfo('nm_bangsal', $kd_bangsal);
      $kd_poli = !empty($kd_kamar) ? $kd_kamar : $kd_poli;
      $nm_poli = !empty($nm_bangsal) ? $nm_bangsal : $nm_poli;
      $code = 'IMP';
      $display = 'inpatient encounter';
    }

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();
    if (!$mlite_satu_sehat_lokasi && $status_lanjut == 'Ranap') {
      if (!empty($kd_bangsal)) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_bangsal)->oneArray();
      }
      if (!$mlite_satu_sehat_lokasi) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', 'RANAP')->oneArray();
      }
    }

    $respiratory = '';
    $suhu = '';
    $diastole = '';
    $sistole = '';
    $nadi = '';
    $procedure = '';
    $uuid_encounter = $this->gen_uuid();
    $uuid_condition = $this->gen_uuid();
    $uuid_respiration = $this->gen_uuid();
    $uuid_suhu = $this->gen_uuid();
    $uuid_sistolik = $this->gen_uuid();
    $uuid_diastolik = $this->gen_uuid();
    $uuid_nadi = $this->gen_uuid();
    $uuid_procedure = $this->gen_uuid();
    $uuid_composition = $this->gen_uuid();
    $uuid_clinical_impression_history = $this->gen_uuid();
    $uuid_clinical_impression_prognosis = $this->gen_uuid();
    // $cek_ihs = $this->core->getPasienInfo('nip',$no_rkm_medis);
    // $ihs_patient = $cek_ihs;
    // if ($ihs_patient == '' || $ihs_patient == '-') {
    $ihs_patient = '';
    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }
    // $this->db('pasien')->where('no_rkm_medis',$no_rkm_medis)->update('nip',$ihs_patient);
    // }

    $nilai_sistole = strtok($inProg['tensi'], '/');
    $nilai_diastole = substr($inProg['tensi'], strpos($inProg['tensi'], '/') + 1);

    $diastole_json = [];
    $sistole_json = [];
    if ($inProg['tensi'] != '') {
      $diastole_json = [
        "fullUrl" => "urn:uuid:" . $uuid_diastolik,
        "resource" => [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "vital-signs",
                            "display" => "Vital Signs"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "8462-4",
                        "display" => "Diastolic blood pressure"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/" . $ihs_patient
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/" . $no_ktp_dokter['practitioner_id']
                ]
            ],
            "encounter" => [
                "reference" => "urn:uuid:" . $uuid_encounter,
                "display" => "Pemeriksaan Fisik Diastolik " . $nama_pasien . " di " . $tgl_registrasi
            ],
            "effectiveDateTime" => $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . $zonawaktu,
            "issued" => $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . $zonawaktu,
            "bodySite" => [
                "coding" => [
                    [
                        "system" => "http://snomed.info/sct",
                        "code" => "368209003",
                        "display" => "Right arm"
                    ]
                ]
            ],
            "valueQuantity" => [
                "value" => (float) $nilai_diastole,
                "unit" => "mm[Hg]",
                "system" => "http://unitsofmeasure.org",
                "code" => "mm[Hg]"
            ],
            "interpretation" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation",
                            "code" => "L",
                            "display" => "low"
                        ]
                    ],
                    "text" => "Di bawah nilai referensi"
                ]
            ]
        ],
        "request" => [
            "method" => "POST",
            "url" => "Observation"
        ]
      ];
      $sistole_json = [
        "fullUrl" => "urn:uuid:" . $uuid_sistolik,
        "resource" => [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "vital-signs",
                            "display" => "Vital Signs"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "8480-6",
                        "display" => "Systolic blood pressure"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/" . $ihs_patient
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/" . $no_ktp_dokter['practitioner_id']
                ]
            ],
            "encounter" => [
                "reference" => "urn:uuid:" . $uuid_encounter,
                "display" => "Pemeriksaan Fisik Sistole " . $nama_pasien . " di " . $tgl_registrasi
            ],
            "effectiveDateTime" => $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . $zonawaktu,
            "issued" => $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . $zonawaktu,
            "valueQuantity" => [
                "value" => (float) $nilai_sistole,
                "unit" => "mm[Hg]",
                "system" => "http://unitsofmeasure.org",
                "code" => "mm[Hg]"
            ]
        ],
        "request" => [
            "method" => "POST",
            "url" => "Observation"
        ]
      ];
    }

    $composition_json = [];
    $display_composition = "Kunjungan " . $nama_pasien . " di tanggal " . $tgl_registrasi;
    $compDateSrc = (!empty($mlite_billing['tgl_billing']) && !empty($mlite_billing['jam_billing']))
      ? ($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing'])
      : ((!empty($inProg['tgl']) && !empty($inProg['jam'])) ? ($inProg['tgl'] . ' ' . $inProg['jam']) : ($tgl_registrasi . ' ' . $jam_reg));
    $zonaWaktu_composition = $this->convertTimeSatset($compDateSrc) . '' . $zonawaktu;
    $judul_resume = $this->resolveJudulResumeMedis($this->core->getRegPeriksaInfo('kd_poli', $no_rawat), $status_lanjut);
    $composition = new Composition(
      $uuid_encounter,
      $uuid_composition,
      $ihs_patient,
      $no_ktp_dokter['practitioner_id'],
      $nama_pasien,
      $nama_dokter,
      $no_rawat,
      $this->organizationid,
      $display_composition,
      $zonaWaktu_composition,
      $judul_resume
    );
    $composition_json = $composition->toJson();

    $respiratory_json = [];
    if (!in_array($inProg['respirasi'], ['', '-'])) {
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $display_respiratory = "Pemeriksaan Fisik Pernafasan " . $nama_pasien . " di " . $tgl_registrasi;
      $respiratory = new Respiratory(
        $uuid_encounter,
        $uuid_respiration,
        $ihs_patient,
        $no_ktp_dokter['practitioner_id'],
        $inProg['respirasi'],
        $zonaWaktu,
        $display_respiratory
      );
      $respiratory_json = $respiratory->toJson();
    }

    $temperatur_json = [];
    if ($inProg['suhu'] != '') {
      $value_temp = 'N';
      $display_temp = 'Normal';
      $text_temp = 'antara';
      if ($inProg['suhu'] > 37) {
        $value_temp = 'H';
        $display_temp = 'High';
        $text_temp = 'atas';
      }
      if ($inProg['suhu'] < 36) {
        $value_temp = 'L';
        $display_temp = 'Low';
        $text_temp = 'bawah';
      }
      $display_encounter_temp = "Pemeriksaan Fisik Suhu " . $nama_pasien . " di " . $tgl_registrasi;
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $suhu = new Temperature(
        $uuid_encounter,
        $uuid_suhu,
        $ihs_patient,
        $no_ktp_dokter['practitioner_id'],
        str_replace(',', '.', $inProg['suhu']),
        $display_encounter_temp,
        $value_temp,
        $display_temp,
        $text_temp,
        $zonaWaktu
      );
      $temperatur_json = $suhu->toJson();
    }

    $heart_rate_json = [];
    if (!in_array($inProg['nadi'], ['', '-'])) {
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $display_nadi = "Pemeriksaan Fisik Nadi " . $nama_pasien . " di " . $tgl_registrasi;
      $nadi = new Observation($uuid_encounter, $uuid_nadi, $ihs_patient, $no_ktp_dokter['practitioner_id'], $inProg['nadi'], $zonaWaktu, $display_nadi, 'nadi');
      $heart_rate_json = $nadi->toJsonBundle();
    }

    $condition_json = [];
    if ($diagnosa_pasien['kd_penyakit'] != '') {
      $display_condition = $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi;
      $condition = new Condition(
        $uuid_encounter,
        $uuid_condition,
        $diagnosa_pasien['kd_penyakit'],
        $diagnosa_pasien['nm_penyakit'],
        $ihs_patient,
        $nama_pasien,
        $display_condition
      );
      $condition_json = $condition->toJson();
    }

    $procedure_json = [];
    if ($prosedure_pasien) {
      $display_procedure = "Tindakan pada " . $nama_pasien . " di tanggal " . $tgl_registrasi;
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $procedure = new Procedure(
        $uuid_encounter,
        $uuid_procedure,
        $kode_prosedure_pasien,
        $prosedure_pasien,
        $ihs_patient,
        $nama_pasien,
        $display_procedure,
        $zonaWaktu,
        $no_ktp_dokter['practitioner_id'],
        $nama_dokter,
        $diagnosa_pasien['kd_penyakit'],
        $diagnosa_pasien['nm_penyakit']
      );
      $procedure_json = $procedure->toJson();
    }

    $careplan_json = [];
    $cek_ranap = $this->db('kamar_inap')->where('no_rawat', $no_rawat)->oneArray();
    if ($cek_ranap) {
      $uuid_careplan = $this->gen_uuid();
      $careplan = new CarePlan($ihs_patient, $uuid_encounter, $uuid_careplan, "Pasien Dirawat Inapkan", "Rawat Inap", $no_ktp_dokter['practitioner_id']);
      $careplan_json = $careplan->toJsonBundle();
    }

    $medicationforrequest_json = [];
    $medicationrequest_json = [];
    // map of MedicationRequest UUIDs by drug code for later linking
    $medicationrequest_ids = [];
    $no = 1;
    $cek_resep = $this->db('resep_dokter')->join('resep_obat', 'resep_obat.no_resep = resep_dokter.no_resep')->where('no_rawat', $no_rawat)->where('status', 'ralan')->toArray();
    foreach ($cek_resep as $value) {
      $cek_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $value['kode_brng'])->oneArray();
      if ($cek_obat) {
        $uuid_medication = $this->gen_uuid();
        $uuid_medicationrequest = $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if ($cek_obat['satuan_den'] == '385057009' || $cek_obat['satuan_den'] == '421366001') {
          $system_cek = 'http://snomed.info/sct';
        }

        $medication = new Medication(
          $uuid_medication,
          $this->organizationid,
          $no_rawat,
          $cek_obat['kode_kfa'],
          $cek_obat['nama_kfa'],
          $cek_obat['kode_sediaan'],
          $cek_obat['nama_sediaan'],
          $cek_obat['kode_bahan'],
          $cek_obat['nama_bahan'],
          $cek_obat['satuan_num'],
          $cek_obat['numerator'],
          $cek_obat['satuan_den'],
          $system_cek,
          $value['jml'],
          $no . $this->ran_char()
        );
        $medicationforrequest_json[] = $medication->toJson();

        $time_authored = $this->convertTimeSatset($value['tgl_peresepan'] . ' ' . $value['jam_peresepan']) . $zonawaktu;
        $medicationrequest = new MedicationRequest(
          $uuid_medication,
          $uuid_medicationrequest,
          $this->organizationid,
          $value['no_resep'],
          $cek_obat['nama_kfa'],
          $ihs_patient,
          $nama_pasien,
          $time_authored,
          $no_ktp_dokter['practitioner_id'],
          $nama_dokter,
          $uuid_condition,
          $uuid_encounter,
          $diagnosa_pasien['nm_penyakit'],
          $value['aturan_pakai'],
          $cek_obat['kode_route'],
          $cek_obat['nama_route'],
          $value['jml'],
          $cek_obat['satuan_den'],
          $system_cek,
          $cek_obat['satuan_den'],
          $no . $this->ran_char()
        );
        $medicationrequest_json[] = $medicationrequest->toJson();
        // store MR id by drug code for linking in dispense section
        if (!empty($value['kode_brng'])) {
          $medicationrequest_ids[$value['kode_brng']] = $uuid_medicationrequest;
        }

        $no++;
      }
    }

    $medicationfordispense_json = [];
    $medicationdispense_json = [];
    $no = 1;
    $cek_detail = $this->db('detail_pemberian_obat')->where('no_rawat', $no_rawat)->toArray();
    $praktisi_apoteker = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id', 'kd_dokter')->where('jenis_praktisi', 'Apoteker')->toArray();
    // Guard against empty practitioner list
    if (!is_array($praktisi_apoteker) || empty($praktisi_apoteker)) {
      // Fallback: attempt to use prescribing doctor as pharmacist context
      $id_praktisi_apoteker = [
        'practitioner_id' => $no_ktp_dokter['practitioner_id'] ?? ($no_ktp_dokter['practitioner_id'] ?? ''),
        'kd_dokter' => $kd_dokter
      ];
    } else {
      $id_praktisi_apoteker = $praktisi_apoteker[array_rand($praktisi_apoteker)];
    }
    $nama_praktisi_apoteker = $this->core->getPegawaiInfo('nama', $id_praktisi_apoteker['kd_dokter'] ?? $kd_dokter);
    foreach ($cek_detail as $value) {
      $cek_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $value['kode_brng'])->oneArray();
      $cek_aturan_pakai = $this->db('aturan_pakai')->where('no_rawat', $no_rawat)->where('kode_brng', $value['kode_brng'])->where('jam', $value['jam'])->oneArray();
      if ($cek_obat && $cek_aturan_pakai) {
        $uuid_medication_for_dispense = $this->gen_uuid();
        $uuid_medication_dispense = $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if ($cek_obat['satuan_den'] == '385057009' || $cek_obat['satuan_den'] == '421366001') {
          $system_cek = 'http://snomed.info/sct';
        }

        $medication_for_dispense = new Medication(
          $uuid_medication_for_dispense,
          $this->organizationid,
          $no_rawat,
          $cek_obat['kode_kfa'],
          $cek_obat['nama_kfa'],
          $cek_obat['kode_sediaan'],
          $cek_obat['nama_sediaan'],
          $cek_obat['kode_bahan'],
          $cek_obat['nama_bahan'],
          $cek_obat['satuan_num'],
          $cek_obat['numerator'],
          $cek_obat['satuan_den'],
          $system_cek,
          $value['jml'],
          $no . $this->ran_char()
        );
        $medicationfordispense_json[] = $medication_for_dispense->toJson();

        $time_prepared_handed = $this->convertTimeSatset($value['tgl_perawatan'] . ' ' . $value['jam']) . $zonawaktu;
        // find matching MedicationRequest id by drug code; fallback to new UUID
        $mr_uuid_for_dispense = $medicationrequest_ids[$value['kode_brng']] ?? $this->gen_uuid();
        $medication_dispense = new MedicationDispense(
          $uuid_medication_dispense,
          $this->organizationid,
          $no_rawat,
          $uuid_medication_for_dispense,
          $cek_obat['nama_kfa'],
          $ihs_patient,
          $nama_pasien,
          $uuid_encounter,
          $id_praktisi_apoteker['practitioner_id'],
          $nama_praktisi_apoteker,
          $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
          $mr_uuid_for_dispense,
          $time_prepared_handed,
          $time_prepared_handed,
          $cek_aturan_pakai['aturan'],
          $value['jml'],
          $cek_obat['satuan_den'],
          $system_cek,
          $cek_obat['satuan_den'],
          $no . $this->ran_char()
        );
        $medicationdispense_json[] = $medication_dispense->toJson();

        $no++;
      }
    }

    $questionare_json = [];
    $careplan_medication_json = [];
    if ($medicationdispense_json) {
      $uuid_questionare = $this->gen_uuid();
      $questionare = new QuestionareMedication($uuid_questionare, $uuid_encounter, $ihs_patient, $nama_pasien, $id_praktisi_apoteker['practitioner_id'], $nama_praktisi_apoteker);
      $questionare_json = $questionare->toJson();

      $uuid_careplan = $this->gen_uuid();
      $careplan = new CarePlan($ihs_patient, $uuid_encounter, $uuid_careplan, "Pasien Mendapatkan Resep Obat", "Resep Obat", $no_ktp_dokter['practitioner_id']);
      $careplan_medication_json = $careplan->toJsonBundle();
    }

    $clinical_impression_json_history = [];
    if ($inProg['keluhan'] != '') {
      $clinicalimpression_history = new ClinicalImpression(
        $this->organizationid,
        $uuid_clinical_impression_history,
        $no_rawat,
        $ihs_patient,
        $nama_pasien,
        $uuid_encounter,
        $inProg['keluhan'],
        "in-progress"
      );
      $clinical_impression_json_history = $clinicalimpression_history->toJsonBundle();
    }

    $clinical_impression_json_prognosis = [];
    if ($inProg['penilaian'] != '') {
      $clinicalimpression = new ClinicalImpression(
        $this->organizationid,
        $uuid_clinical_impression_prognosis,
        $no_rawat,
        $ihs_patient,
        $nama_pasien,
        $uuid_encounter,
        $inProg['penilaian'],
        "completed"
      );
      $clinical_impression_json_prognosis = $clinicalimpression->toJsonBundle();
    }

    $service_request_lab_json = [];
    $specimen_json = [];
    $observation_lab_json = [];
    $diagnostic_report_json = [];
    $permintaan_lab = $this->db('permintaan_lab')->join('permintaan_pemeriksaan_lab', 'permintaan_lab.noorder = permintaan_pemeriksaan_lab.noorder')->where('no_rawat', $no_rawat)->toArray();
    $lab_items_built = [];
    foreach ($permintaan_lab as $value) {
      $check_mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $value['kd_jenis_prw'])->oneArray();
      if ($check_mapping_lab && $check_mapping_lab['id_template'] != '' && $check_mapping_lab['jenis_pemeriksaan'] == 'tunggal') {
        $lab_items_built[] = ['kd_jenis_prw' => $value['kd_jenis_prw'], 'noorder' => $value['noorder']];
        $praktisi_lab = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id', 'kd_dokter')->where('jenis_praktisi', 'Laboratorium')->toArray();
        if (!is_array($praktisi_lab) || empty($praktisi_lab)) {
          $id_praktisi_lab = ['practitioner_id' => $no_ktp_dokter['practitioner_id'] ?? '', 'kd_dokter' => $kd_dokter];
        } else {
          $id_praktisi_lab = $praktisi_lab[array_rand($praktisi_lab)];
        }
        $nama_praktisi_lab = $this->core->getPegawaiInfo('nama', $id_praktisi_lab['kd_dokter'] ?? $kd_dokter);
        $no_ktp_dokter_perujuk = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $value['dokter_perujuk'])->oneArray();
        $nama_dokter_perujuk = $this->core->getPegawaiInfo('nama', $value['dokter_perujuk']);
        $nama_tindakan = $this->db('jns_perawatan_lab')->select('nm_perawatan')->where('kd_jenis_prw', $value['kd_jenis_prw'])->oneArray();
        $time_sampled = $this->convertTimeSatset($value['tgl_sample'] . ' ' . $value['jam_sample']) . $zonawaktu;
        $time_result = $this->convertTimeSatset($value['tgl_hasil'] . ' ' . $value['jam_hasil']) . $zonawaktu;

        $uuid_service_request_lab = $this->gen_uuid();
        $uuid_specimen_lab = $this->gen_uuid();
        $uuid_observation_lab = $this->gen_uuid();
        $uuid_diagnostic_report = $this->gen_uuid();

        $identifier_value_lab = $value['noorder'] . '-' . $value['kd_jenis_prw'];

        $service_request_lab = new ServiceRequest(
          $uuid_service_request_lab,
          $this->organizationid,
          $no_rawat,
          $ihs_patient,
          $uuid_encounter,
          $no_ktp_dokter_perujuk['practitioner_id'] ?? '',
          $nama_dokter_perujuk,
          $check_mapping_lab['code'],
          $check_mapping_lab['display'],
          $check_mapping_lab['code'],
          $check_mapping_lab['display'],
          $nama_tindakan['nm_perawatan'],
          null,
          $identifier_value_lab
        );
        $service_request_lab_json[] = $service_request_lab->toJsonBundle();

        $specimen_lab = new Specimen($uuid_specimen_lab, $this->organizationid, $ihs_patient, $nama_pasien, $uuid_service_request_lab, $no_rawat, $time_sampled, $identifier_value_lab);
        $specimen_json[] = $specimen_lab->toJsonBundle();

        $lab_hasil_resolved = $this->_resolveDetailPeriksaLabHasil($no_rawat, $value['kd_jenis_prw'], $value);
        $cek_hasil_lab = ['nilai' => $lab_hasil_resolved ? $lab_hasil_resolved['nilai'] : ''];
        $observation_lab = new Observation(
          $uuid_encounter,
          $uuid_observation_lab,
          $ihs_patient,
          $id_praktisi_lab['practitioner_id'] ?? '',
          $cek_hasil_lab['nilai'],
          $time_result,
          "",
          "lab",
          $uuid_specimen_lab,
          $uuid_service_request_lab,
          $check_mapping_lab['code'],
          $check_mapping_lab['display']
        );
        $observation_lab_json[] = $observation_lab->toJsonBundle();

        $diagnostic_report_lab = new DiagnosticReport(
          $uuid_diagnostic_report,
          $uuid_specimen_lab,
          $uuid_encounter,
          $uuid_service_request_lab,
          $uuid_observation_lab,
          $id_praktisi_lab['practitioner_id'] ?? '',
          $ihs_patient,
          $check_mapping_lab['code'],
          $check_mapping_lab['display'],
          $time_result
        );
        $diagnostic_report_json[] = $diagnostic_report_lab->toJsonBundle();
      }
    }
    $careplan_service_request_lab_json = [];
    if (!empty($service_request_lab_json)) {
      $uuid_careplan = $this->gen_uuid();
      $careplan = new CarePlan($ihs_patient, $uuid_encounter, $uuid_careplan, "Pasien Mendapatkan Pemeriksaan Laboratorium", "Pemeriksaan Laboratorium", $no_ktp_dokter['practitioner_id']);
      $careplan_service_request_lab_json = $careplan->toJsonBundle();
    }

    $tgl_selesai = $mlite_billing['tgl_billing'] ?? '';
    $jam_selesai = $mlite_billing['jam_billing'] ?? '';
    if (empty($tgl_selesai) && $status_lanjut == 'Ranap') {
      $kamar_inap = $this->db('kamar_inap')->where('no_rawat', $no_rawat)->desc('tgl_keluar')->oneArray();
      if ($kamar_inap && !empty($kamar_inap['tgl_keluar']) && $kamar_inap['tgl_keluar'] != '0000-00-00') {
        $tgl_selesai = $kamar_inap['tgl_keluar'];
        $jam_selesai = !empty($kamar_inap['jam_keluar']) ? $kamar_inap['jam_keluar'] : '12:00:00';
      }
    }
    if (empty($tgl_selesai)) {
      $tgl_selesai = $inProg['tgl'] ?? $tgl_registrasi;
      $jam_selesai = $inProg['jam'] ?? $jam_reg;
    }

    // Bundle dari sini ----------------------------------------------------------------------
    $entry = [];
    $entry[] = [
      "fullUrl" => "urn:uuid:" . $uuid_encounter,
      "resource" => [
        "resourceType" => "Encounter",
        "status" => "finished",
        "class" => [
          "system" => "http://terminology.hl7.org/CodeSystem/v3-ActCode",
          "code" => $code,
          "display" => $display
        ],
        "subject" => [
          "reference" => "Patient/" . $ihs_patient,
          "display" => $nama_pasien
        ],
        "participant" => [
          [
            "type" => [
              [
                "coding" => [
                  [
                    "system" => "http://terminology.hl7.org/CodeSystem/v3-ParticipationType",
                    "code" => "ATND",
                    "display" => "attender"
                  ]
                ]
              ]
            ],
            "individual" => [
              "reference" => "Practitioner/" . $no_ktp_dokter['practitioner_id'],
              "display" => $nama_dokter
            ]
          ]
        ],
        "period" => [
          "start" => $this->convertTimeSatset($tgl_registrasi . ' ' . $jam_reg) . $zonawaktu,
          "end" => $this->convertTimeSatset($tgl_selesai . ' ' . $jam_selesai) . $zonawaktu
        ],
        "location" => [
          [
            "location" => [
              "reference" => "Location/" . ($mlite_satu_sehat_lokasi['id_lokasi_satusehat'] ?? ''),
              "display" => ($status_lanjut == 'Ranap' && !empty($mlite_satu_sehat_lokasi['lokasi'])) ? $mlite_satu_sehat_lokasi['lokasi'] : ($kd_poli . ' ' . $nm_poli)
            ]
          ]
        ],
        "diagnosis" => [
          [
            "condition" => [
              "reference" => "urn:uuid:" . $uuid_condition,
              "display" => $diagnosa_pasien['nm_penyakit']
            ],
            "use" => [
              "coding" => [
                [
                  "system" => "http://terminology.hl7.org/CodeSystem/diagnosis-role",
                  "code" => "DD",
                  "display" => "Discharge diagnosis"
                ]
              ]
            ],
            "rank" => 1
          ]
        ],
        "statusHistory" => [
          [
            "status" => "arrived",
            "period" => [
              "start" => $this->convertTimeSatset($tgl_registrasi . ' ' . $jam_reg) . $zonawaktu,
              "end" => $this->convertTimeSatset(($inProg['tgl'] ?? $tgl_registrasi) . ' ' . ($inProg['jam'] ?? $jam_reg)) . $zonawaktu
            ]
          ],
          [
            "status" => "in-progress",
            "period" => [
              "start" => $this->convertTimeSatset(($inProg['tgl'] ?? $tgl_registrasi) . ' ' . ($inProg['jam'] ?? $jam_reg)) . $zonawaktu,
              "end" => $this->convertTimeSatset($tgl_selesai . ' ' . $jam_selesai) . $zonawaktu
            ]
          ],
          [
            "status" => "finished",
            "period" => [
              "start" => $this->convertTimeSatset($tgl_selesai . ' ' . $jam_selesai) . $zonawaktu,
              "end" => $this->convertTimeSatset($tgl_selesai . ' ' . $jam_selesai) . $zonawaktu
            ]
          ]
        ],
        "serviceProvider" => [
          "reference" => "Organization/" . $this->organizationid
        ],
        "identifier" => [
          [
            "system" => "http://sys-ids.kemkes.go.id/encounter/" . $this->organizationid,
            "value" => $no_rawat
          ]
        ]
      ],
      "request" => [
        "method" => "POST",
        "url" => "Encounter"
      ]
    ];

    foreach (array_merge(
      [$sistole_json, $diastole_json, $respiratory_json, $temperatur_json, $heart_rate_json, $clinical_impression_json_history, $careplan_json, $careplan_service_request_lab_json],
      $service_request_lab_json,
      $specimen_json,
      $observation_lab_json,
      $diagnostic_report_json,
      [$condition_json, $procedure_json, $careplan_medication_json],
      $medicationforrequest_json,
      $medicationrequest_json,
      [$questionare_json],
      $medicationfordispense_json,
      $medicationdispense_json,
      [$clinical_impression_json_prognosis, $composition_json]
    ) as $entry_data) {
      if ($entry_data) {
        $entry[] = $entry_data;
      }
    }

    $json_bundle = json_encode([
      "resourceType" => "Bundle",
      "type" => "transaction",
      "entry" => $entry
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $json_bundle,
    ));

    $response = curl_exec($curl);
    $id_encounter = '';
    $id_condition = '';
    $id_observation_respiratory = NULL;
    $id_observation_temp = NULL;
    $id_observation_nadi = NULL;
    $id_procedure = NULL;
    $id_composition = NULL;
    $id_medication_for_request = NULL;
    $id_medication_request = NULL;
    $id_medication_dispense = NULL;
    $id_clinical_impression = NULL;
    $id_service_request_lab = NULL;
    $id_specimen_lab = NULL;
    $id_observation_lab = NULL;
    $id_diagnostic_report_lab = NULL;
    $id_careplan = NULL;
    $lab_ids_service_request = [];
    $lab_ids_specimen = [];
    $lab_ids_observation = [];
    $lab_ids_diagnostic = [];

    $decodedResponse = json_decode($response);
    $entry = (is_object($decodedResponse) && isset($decodedResponse->entry) && is_array($decodedResponse->entry)) ? $decodedResponse->entry : [];
    $index = '';
    foreach ((array) $entry as $key => $value) {
      $resourceType = (isset($value->response) && isset($value->response->resourceType)) ? $value->response->resourceType : null;
      if ($resourceType === null) {
        continue;
      }
      $index = $index . ' { ' . $key . '. ' . $resourceType . ' } ';
      if ($resourceType == 'Encounter') {
        $id_encounter = $value->response->resourceID;
      }
      if ($resourceType == 'Condition') {
        $id_condition = $value->response->resourceID;
      }
      if ($resourceType == 'Observation') {
        if (!empty($respiratory_json && $temperatur_json && $heart_rate_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_temp = $value->response->resourceID;
          }
          if ($key == '3') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
        if (!empty($respiratory_json && $temperatur_json) && empty($heart_rate_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_temp = $value->response->resourceID;
          }
        }
        if (!empty($respiratory_json && $heart_rate_json) && empty($temperatur_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
        if (!empty($temperatur_json && $heart_rate_json) && empty($respiratory_json)) {
          if ($key == '1') {
            $id_observation_temp = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
        if (!empty($respiratory_json) && empty($temperatur_json && $heart_rate_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
        }
        if (!empty($temperatur_json) && empty($respiratory_json && $heart_rate_json)) {
          if ($key == '1') {
            $id_observation_temp = $value->response->resourceID;
          }
        }
        if (!empty($heart_rate_json) && empty($respiratory_json && $temperatur_json)) {
          if ($key == '1') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
      }
      if ($resourceType == 'Procedure') {
        $id_procedure = $value->response->resourceID;
      }
      if ($resourceType == 'Composition') {
        $id_composition = $value->response->resourceID;
      }
      if ($resourceType == 'Medication') {
        $id_medication_for_request = $value->response->resourceID;
      }
      if ($resourceType == 'MedicationRequest') {
        $id_medication_request = $value->response->resourceID;
      }
      if ($resourceType == 'MedicationDispense') {
        $id_medication_dispense = $value->response->resourceID;
      }
      if ($resourceType == 'ClinicalImpression') {
        $id_clinical_impression = $value->response->resourceID;
      }
      if ($resourceType == 'ServiceRequest') {
        $id_service_request_lab = $value->response->resourceID;
        $lab_ids_service_request[] = $value->response->resourceID;
      }
      if ($resourceType == 'Specimen') {
        $id_specimen_lab = $value->response->resourceID;
        $lab_ids_specimen[] = $value->response->resourceID;
      }
      if ($resourceType == 'Observation' && !empty($lab_ids_service_request) && !empty($observation_lab_json)) {
        $id_observation_lab = $value->response->resourceID;
        $lab_ids_observation[] = $value->response->resourceID;
      }
      if ($resourceType == 'DiagnosticReport') {
        $id_diagnostic_report_lab = $value->response->resourceID;
        $lab_ids_diagnostic[] = $value->response->resourceID;
      }
      if ($resourceType == 'CarePlan') {
        $id_careplan = $value->response->resourceID;
      }
    }

    $pesan = 'Gagal mengirim pasien dengan No Rawat : ' . $no_rawat . ' ke platform Satu Sehat!!';
    if ($id_encounter) {
      $existing_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $bundleResponseData = [
        'id_encounter' => $id_encounter,
        'id_condition' => $id_condition,
        'id_observation_ttvrespirasi' => $id_observation_respiratory,
        'id_observation_ttvsuhu' => $id_observation_temp,
        'id_observation_ttvnadi' => $id_observation_nadi,
        'id_procedure' => $id_procedure,
        'id_composition' => $id_composition,
        'id_medication_request' => $id_medication_request,
        'id_medication_dispense' => $id_medication_dispense,
        'id_clinical_impression' => $id_clinical_impression,
        'id_lab_pk_request' => $id_service_request_lab,
        'id_lab_pk_specimen' => $id_specimen_lab,
        'id_lab_pk_observation' => $id_observation_lab,
        'id_lab_pk_diagnostic' => $id_diagnostic_report_lab,
        'id_careplan' => $id_careplan,
      ];
      if ($existing_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save($bundleResponseData);
      } else {
        $bundleResponseData['no_rawat'] = $no_rawat;
        $this->db('mlite_satu_sehat_response')->save($bundleResponseData);
      }

      // Simpan ID resource lab per item pemeriksaan ke tabel detail
      if (!empty($lab_items_built)) {
        try {
          foreach ($lab_items_built as $i => $item_lab) {
          $kd_jenis_prw = $item_lab['kd_jenis_prw'];
          $noorder_lab = isset_or($item_lab['noorder'], '');
          $id_sr   = isset_or($lab_ids_service_request[$i], '');
          $id_spec = isset_or($lab_ids_specimen[$i], '');
          $id_obs  = isset_or($lab_ids_observation[$i], '');
          $id_diag = isset_or($lab_ids_diagnostic[$i], '');
          if ($id_sr === '' && $id_spec === '' && $id_obs === '' && $id_diag === '') {
            continue;
          }
          $data_item = [
            'status'       => ($id_sr !== '' && $id_spec !== '' && $id_obs !== '' && $id_diag !== '') ? 'sent' : 'partial',
            'raw_response' => $response,
            'tgl_kirim'    => date('Y-m-d H:i:s'),
          ];
          if ($id_sr !== '')   { $data_item['id_service_request'] = $id_sr; }
          if ($id_spec !== '') { $data_item['id_specimen'] = $id_spec; }
          if ($id_obs !== '')  { $data_item['id_observation'] = $id_obs; }
          if ($id_diag !== '') { $data_item['id_diagnostic'] = $id_diag; }

          $ada_lab = $this->db('mlite_satu_sehat_lab_response')
            ->where('no_rawat', $no_rawat)
            ->where('noorder', $noorder_lab)
            ->where('kd_jenis_prw', $kd_jenis_prw)
            ->oneArray();
          if (!empty($ada_lab)) {
            $this->db('mlite_satu_sehat_lab_response')
              ->where('no_rawat', $no_rawat)
              ->where('noorder', $noorder_lab)
              ->where('kd_jenis_prw', $kd_jenis_prw)
              ->save($data_item);
          } else {
            $this->db('mlite_satu_sehat_lab_response')->save(array_merge([
              'no_rawat'     => $no_rawat,
              'noorder'      => $noorder_lab,
              'kd_jenis_prw' => $kd_jenis_prw,
            ], $data_item));
          }
        }
      } catch (Throwable $e) {
        // Abaikan jika tabel detail lab belum ada di database
      }
      }

      $pesan = 'Sukses mengirim pasien dengan No Rawat : ' . $no_rawat . ' ' . $index . ' ke platform Satu Sehat!! ';
    }

    curl_close($curl);

    if ($param == "all") {
      return json_decode($response);
    } else {
      echo $this->draw('encounter.html', ['pesan' => $pesan, 'response' => $response]);
      exit();
    }
  }

  public function getCondition($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $diagnosa_list = $this->_getAllDiagnosaRows($no_rawat, $status_lanjut);
    $diagnosa_pasien = !empty($diagnosa_list) ? $diagnosa_list[0] : null;

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $kd_penyakit = $diagnosa_pasien['kd_penyakit'] ?? null;
    $nm_penyakit = $diagnosa_pasien['nm_penyakit'] ?? null;
    $encounter_id = trim((string) ($mlite_satu_sehat_response['id_encounter'] ?? ''));

    // Cek item yang sudah terkirim (termasuk backward-compatibility seed dari id_condition lama untuk P1)
    $this->_ensureClinicalDetailTables();
    $sentMap = $this->_getSentConditionsMap($no_rawat);
    $existingPrimaryId = trim((string) ($mlite_satu_sehat_response['id_condition'] ?? ''));
    if ($existingPrimaryId !== '' && $kd_penyakit && !isset($sentMap[$kd_penyakit])) {
      $primaryPrio = (int) ($diagnosa_pasien['prioritas'] ?? 1);
      $this->_saveConditionResponseItem($no_rawat, $kd_penyakit, $primaryPrio, $existingPrimaryId);
      $sentMap[$kd_penyakit] = $existingPrimaryId;
    }

    $pendingDiagnosa = [];
    foreach ($diagnosa_list as $dRow) {
      $dKd = trim((string) ($dRow['kd_penyakit'] ?? ''));
      if ($dKd !== '' && !isset($sentMap[$dKd])) {
        $pendingDiagnosa[] = $dRow;
      }
    }

    if (!empty($diagnosa_list) && empty($pendingDiagnosa)) {
      $alreadyResp = json_encode([
        'pesan' => 'sudah terkirim',
        'id_condition' => $existingPrimaryId !== '' ? $existingPrimaryId : reset($sentMap),
        'total' => count($diagnosa_list),
        'sukses' => count($diagnosa_list),
        'gagal' => 0,
        'detail' => ['sukses' => $sentMap, 'gagal' => []]
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      if ($render) {
        echo $this->draw('condition.html', ['pesan' => 'Semua diagnosa (ICD-10) sudah terkirim ke Satu Sehat.', 'response' => $alreadyResp]);
      } else {
        echo $alreadyResp;
      }
      exit();
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    if ($ihs_patient === '' || !$kd_penyakit || !$nm_penyakit || $encounter_id === '') {
      $error = [
        'error' => 'Data tidak lengkap untuk Condition',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'kd_penyakit' => !$kd_penyakit ? 'missing' : 'ok',
          'nm_penyakit' => !$nm_penyakit ? 'missing' : 'ok',
          'id_encounter' => $encounter_id === '' ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('condition.html', ['pesan' => 'Gagal mengirim condition platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $accessToken = $this->getAccessToken();
    $primarySavedId = $existingPrimaryId;
    $suksesDetail = [];
    $gagalDetail = [];
    $lastRawResponse = '';

    foreach ($pendingDiagnosa as $dRow) {
      $dKd = trim((string) $dRow['kd_penyakit']);
      $dNm = trim((string) $dRow['nm_penyakit']);
      $dPrio = (int) ($dRow['prioritas'] ?? 1);

      $payload = [
        "resourceType" => "Condition",
        "clinicalStatus" => [
          "coding" => [
            [
              "system" => "http://terminology.hl7.org/CodeSystem/condition-clinical",
              "code" => "active",
              "display" => "Active"
            ]
          ]
        ],
        "category" => [
          [
            "coding" => [
              [
                "system" => "http://terminology.hl7.org/CodeSystem/condition-category",
                "code" => "encounter-diagnosis",
                "display" => "Encounter Diagnosis"
              ]
            ]
          ]
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://hl7.org/fhir/sid/icd-10",
              "code" => $dKd,
              "display" => $dNm
            ]
          ]
        ],
        "subject" => [
          "reference" => "Patient/" . $ihs_patient,
          "display" => $nama_pasien
        ],
        "encounter" => [
          "reference" => "Encounter/" . $encounter_id,
          "display" => $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi
        ]
      ];
      $jsonPayload = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

      $curl = curl_init();
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Condition',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $accessToken),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $jsonPayload,
      ));
      $rawResp = curl_exec($curl);
      $curlErr = curl_error($curl);
      curl_close($curl);

      $lastRawResponse = (string) $rawResp;
      $decoded = json_decode((string) $rawResp);
      $id_condition = (is_object($decoded) && isset($decoded->id)) ? (string) $decoded->id : '';

      if ($id_condition !== '') {
        $this->_saveConditionResponseItem($no_rawat, $dKd, $dPrio, $id_condition);
        $sentMap[$dKd] = $id_condition;
        $suksesDetail[$dKd] = $id_condition;
        if ($primarySavedId === '' || $dKd === $kd_penyakit) {
          $primarySavedId = $id_condition;
        }
      } else {
        $errMsg = $curlErr !== '' ? $curlErr : 'Gagal kirim ICD-10 ' . $dKd;
        if (is_object($decoded) && isset($decoded->issue[0]->details->text)) {
          $errMsg = $dKd . ': ' . (string) $decoded->issue[0]->details->text;
        } elseif (is_object($decoded) && isset($decoded->issue[0]->diagnostics)) {
          $errMsg = $dKd . ': ' . (string) $decoded->issue[0]->diagnostics;
        }
        $gagalDetail[] = $errMsg;
      }
    }

    if ($primarySavedId !== '' && $primarySavedId !== $existingPrimaryId) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_condition' => $primarySavedId
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_condition' => $primarySavedId
          ]);
      }
    }

    $suksesCount = count($suksesDetail);
    $gagalCount = count($gagalDetail);
    $summaryPayload = [
      'id' => $primarySavedId !== '' ? $primarySavedId : null,
      'pesan' => $suksesCount > 0
        ? ('Sukses mengirim ' . $suksesCount . ' condition (' . implode(', ', array_keys($suksesDetail)) . ')' . ($gagalCount > 0 ? ', gagal ' . $gagalCount : ''))
        : 'Gagal mengirim condition platform Satu Sehat!!',
      'total' => count($diagnosa_list),
      'sukses' => $suksesCount,
      'gagal' => $gagalCount,
      'detail' => [
        'sukses' => $suksesDetail,
        'gagal' => $gagalDetail,
        'semua_terkirim' => $sentMap
      ]
    ];
    if ($suksesCount === 0 && $gagalCount > 0) {
      $summaryPayload['error'] = implode('; ', $gagalDetail);
    }

    $pesan = $summaryPayload['pesan'];
    $responseOut = (count($pendingDiagnosa) === 1 && $suksesCount === 1 && $lastRawResponse !== '')
      ? $lastRawResponse
      : json_encode($summaryPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($render) {
      echo $this->draw('condition.html', ['pesan' => $pesan, 'response' => $responseOut]);
    } else {
      $data = json_decode($responseOut);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $responseOut;
    }
    exit();
  }

  public function getObservation($no_rawat, $ttv, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }
    $mapPraktisiObs = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $practitioner_id = isset($mapPraktisiObs['practitioner_id']) ? trim((string) $mapPraktisiObs['practitioner_id']) : '';
    if ($practitioner_id === '' && $no_ktp_dokter !== '') {
      $__pracResp = $this->getPractitioner($no_ktp_dokter);
      $__pracJson = json_decode($__pracResp);
      if (is_object($__pracJson) && isset($__pracJson->entry) && is_array($__pracJson->entry) && isset($__pracJson->entry[0]) && isset($__pracJson->entry[0]->resource) && isset($__pracJson->entry[0]->resource->id)) {
        $practitioner_id = $__pracJson->entry[0]->resource->id;
      }
    }
    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    $pemeriksaan = $this->resolvePemeriksaanPasien($no_rawat, $status_lanjut, $kd_poli);
    if (empty($pemeriksaan['tgl_perawatan'])) {
      $pemeriksaan['tgl_perawatan'] = $tgl_registrasi;
    }
    if (empty($pemeriksaan['jam_rawat'])) {
      $pemeriksaan['jam_rawat'] = $jam_reg;
    }

    $ttv_hl7_code = '';
    $ttv_hl7_display = '';
    $ttv_loinc_code = '';
    $ttv_loinc_display = '';
    $ttv_unitsofmeasure_value = '';
    $ttv_unitsofmeasure_unit = '';
    $ttv_unitsofmeasure_code = '';

    if ($ttv == 'nadi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8867-4';
      $ttv_loinc_display = 'Heart rate';
      $val = isset($pemeriksaan['nadi']) ? trim((string) $pemeriksaan['nadi']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['nadi' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'beats/minute';
      $ttv_unitsofmeasure_code = '/min';
    }

    if ($ttv == 'respirasi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '9279-1';
      $ttv_loinc_display = 'Respiratory rate';
      $val = isset($pemeriksaan['respirasi']) ? trim((string) $pemeriksaan['respirasi']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['respirasi' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'breaths/minute';
      $ttv_unitsofmeasure_code = '/min';
    }

    if ($ttv == 'suhu') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8310-5';
      $ttv_loinc_display = 'Body temperature';
      $val = isset($pemeriksaan['suhu_tubuh']) ? trim((string) $pemeriksaan['suhu_tubuh']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['suhu_tubuh' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'degree Celsius';
      $ttv_unitsofmeasure_code = 'Cel';
    }

    if ($ttv == 'spo2') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '59408-5';
      $ttv_loinc_display = 'Oxygen saturation';
      $val = isset($pemeriksaan['spo2']) ? trim((string) $pemeriksaan['spo2']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['spo2' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'percent saturation';
      $ttv_unitsofmeasure_code = '%';
    }

    if ($ttv == 'gcs') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '9269-2';
      $ttv_loinc_display = 'Glasgow coma score total';
      $val = isset($pemeriksaan['gcs']) ? trim((string) $pemeriksaan['gcs']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['gcs' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_code = '{score}';
    }

    if ($ttv == 'tinggi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8302-2';
      $ttv_loinc_display = 'Body height';
      $val = isset($pemeriksaan['tinggi']) ? trim((string) $pemeriksaan['tinggi']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['tinggi' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'centimeter';
      $ttv_unitsofmeasure_code = 'cm';
    }

    if ($ttv == 'berat') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '29463-7';
      $ttv_loinc_display = 'Body weight';
      $val = isset($pemeriksaan['berat']) ? trim((string) $pemeriksaan['berat']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['berat' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'kilogram';
      $ttv_unitsofmeasure_code = 'kg';
    }

    if ($ttv == 'perut') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8280-0';
      $ttv_loinc_display = 'Waist Circumference at umbilicus by Tape measure';
      $val = isset($pemeriksaan['lingkar_perut']) ? trim((string) $pemeriksaan['lingkar_perut']) : '';
      if ($this->_isEmptyTtvValue($val, true)) {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['lingkar_perut' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'centimeter';
      $ttv_unitsofmeasure_code = 'cm';
    }

    if ($ttv == 'tensi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '35094-2';
      $ttv_loinc_display = 'Blood pressure panel';
      $bp = isset($pemeriksaan['tensi']) ? trim((string) $pemeriksaan['tensi']) : '';
      if ($bp === '' || strpos($bp, '/') === false) {
        $error = [
          'error' => 'Data tidak lengkap untuk Observation',
          'missing' => [
            'tensi' => 'missing'
          ]
        ];
        $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $sistole = strtok($bp, '/');
      $diastole = substr($bp, strpos($bp, '/') + 1);
      $ttv_unitsofmeasure_unit = 'mmHg';
      $ttv_unitsofmeasure_code = 'mm[Hg]';
    }

    if ($ttv == 'kesadaran') {
      $ttv_hl7_code = 'exam';
      $ttv_hl7_display = 'Exam';
      $val = isset($pemeriksaan['kesadaran']) ? trim((string) $pemeriksaan['kesadaran']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['kesadaran' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      if ($val === 'Somnolence' || $val === 'Somnolen') {
        $ttv_unitsofmeasure_value = 'Voice';
      } elseif ($val === 'Apatis' || $val === 'Delirium') {
        $ttv_unitsofmeasure_value = 'Confusion';
      } elseif ($val === 'Sopor') {
        $ttv_unitsofmeasure_value = 'Pain';
      } elseif ($val === 'Compos Mentis') {
        $ttv_unitsofmeasure_value = 'Alert';
      } elseif ($val === 'Coma' || $val === 'Koma') {
        $ttv_unitsofmeasure_value = 'Unresponsive';
      }
    }

    if ($ihs_patient === '' || !$encounter_id || $practitioner_id === '') {
      $error = [
        'error' => 'Data tidak lengkap untuk Observation',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok',
          'practitioner_id' => $practitioner_id === '' ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $curl = curl_init();

    if ($ttv == 'kesadaran') {
      $data_observation = [
        "resourceType" => "Observation",
        "status" => "final",
        "category" => [
          [
            "coding" => [
              [
                "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                "code" => $ttv_hl7_code,
                "display" => $ttv_hl7_display
              ]
            ]
          ]
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://snomed.info/sct",
              "code" => "1104441000000107",
              "display" => "ACVPU (Alert Confusion Voice Pain Unresponsive) scale score"
            ]
          ]
        ],
        "subject" => [
          "reference" => "Patient/" . $ihs_patient
        ],
        "performer" => [
          [
            "reference" => "Practitioner/" . $practitioner_id
          ]
        ],
        "encounter" => [
          "reference" => "Encounter/" . $encounter_id,
          "display" => "Pemeriksaan fisik " . $ttv . ' ' . $nama_pasien . ' tanggal ' . $tgl_registrasi
        ],
        "effectiveDateTime" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
        "issued" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
        "valueCodeableConcept" => [
          "text" => $ttv_unitsofmeasure_value
        ]
      ];
      $data_observation = json_encode($data_observation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Observation',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data_observation,
      ));
    } elseif ($ttv == 'tensi') {
      $data_observation = [
        "resourceType" => "Observation",
        "status" => "final",
        "category" => [
          [
            "coding" => [
              [
                "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                "code" => $ttv_hl7_code,
                "display" => $ttv_hl7_display
              ]
            ]
          ]
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://loinc.org",
              "code" => $ttv_loinc_code,
              "display" => $ttv_loinc_display
            ]
          ],
          "text" => "Blood pressure systolic & diastolic"
        ],
        "subject" => [
          "reference" => "Patient/" . $ihs_patient
        ],
        "performer" => [
          [
            "reference" => "Practitioner/" . $practitioner_id
          ]
        ],
        "encounter" => [
          "reference" => "Encounter/" . $encounter_id,
          "display" => "Pemeriksaan fisik " . $ttv . ' ' . $nama_pasien . ' tanggal ' . $tgl_registrasi
        ],
        "effectiveDateTime" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
        "issued" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
        "component" => [
          [
            "code" => [
              "coding" => [
                [
                  "system" => "http://loinc.org",
                  "code" => "8480-6",
                  "display" => "Systolic blood pressure"
                ]
              ]
            ],
            "valueQuantity" => [
              "value" => intval($sistole),
              "unit" => $ttv_unitsofmeasure_unit,
              "system" => "http://unitsofmeasure.org",
              "code" => $ttv_unitsofmeasure_code
            ]
          ],
          [
            "code" => [
              "coding" => [
                [
                  "system" => "http://loinc.org",
                  "code" => "8462-4",
                  "display" => "Diastolic blood pressure"
                ]
              ]
            ],
            "valueQuantity" => [
              "value" => intval($diastole),
              "unit" => $ttv_unitsofmeasure_unit,
              "system" => "http://unitsofmeasure.org",
              "code" => $ttv_unitsofmeasure_code
            ]
          ]
        ]
      ];
      $data_observation = json_encode($data_observation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Observation',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data_observation,
      ));
    } else {
      $data_observation = [
        "resourceType" => "Observation",
        "status" => "final",
        "category" => [
          [
            "coding" => [
              [
                "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                "code" => $ttv_hl7_code,
                "display" => $ttv_hl7_display
              ]
            ]
          ]
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://loinc.org",
              "code" => $ttv_loinc_code,
              "display" => $ttv_loinc_display
            ]
          ]
        ],
        "subject" => [
          "reference" => "Patient/" . $ihs_patient
        ],
        "performer" => [
          [
            "reference" => "Practitioner/" . $practitioner_id
          ]
        ],
        "encounter" => [
          "reference" => "Encounter/" . $encounter_id,
          "display" => "Pemeriksaan fisik " . $ttv . ' ' . $nama_pasien . ' tanggal ' . $tgl_registrasi
        ],
        "effectiveDateTime" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
        "issued" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
        "valueQuantity" => [
          "value" => ($ttv === 'gcs') ? intval($ttv_unitsofmeasure_value) : $this->_parseTtvNumericValue($ttv_unitsofmeasure_value),
          "unit" => $ttv_unitsofmeasure_unit,
          "system" => "http://unitsofmeasure.org",
          "code" => $ttv_unitsofmeasure_code
        ]
      ];
      $data_observation = json_encode($data_observation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Observation',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data_observation,
      ));
    }

    $response = curl_exec($curl);


    $decoded = json_decode($response);
    $id_observation = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!';
    if ($id_observation) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_observation_ttv' . $ttv . '' => $id_observation
          ]);
        $pesan = 'Sukses mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!';
      }
    }

    curl_close($curl);
    if ($render) {
      echo $this->draw('observation.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      $data = json_decode($response);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response;
    }
    exit();
  }

  private function _dentalFdiMap()
  {
    return [
      '11' => ['422653006', 'Structure of permanent maxillary right central incisor tooth'],
      '12' => ['424877001', 'Structure of permanent maxillary right lateral incisor tooth'],
      '13' => ['860767006', 'Structure of permanent maxillary right canine tooth'],
      '14' => ['57826002', 'Structure of permanent maxillary right first premolar tooth'],
      '15' => ['36492000', 'Structure of permanent maxillary right second premolar tooth'],
      '16' => ['865995000', 'Structure of permanent maxillary right first molar tooth'],
      '17' => ['863902006', 'Structure of permanent maxillary right second molar tooth'],
      '18' => ['68085002', 'Structure of permanent maxillary right third molar tooth'],
      '21' => ['424399000', 'Structure of permanent maxillary left central incisor tooth'],
      '22' => ['423185002', 'Structure of permanent maxillary left lateral incisor tooth'],
      '23' => ['860780009', 'Structure of permanent maxillary left canine tooth'],
      '24' => ['61897005', 'Structure of permanent maxillary left first premolar tooth'],
      '25' => ['23226009', 'Structure of permanent maxillary left second premolar tooth'],
      '26' => ['865988009', 'Structure of permanent maxillary left first molar tooth'],
      '27' => ['863901004', 'Structure of permanent maxillary left second molar tooth'],
      '28' => ['87704003', 'Structure of permanent maxillary left third molar tooth'],
      '31' => ['425106001', 'Structure of permanent mandibular left central incisor tooth'],
      '32' => ['423331005', 'Structure of permanent mandibular left lateral incisor tooth'],
      '33' => ['860782001', 'Structure of permanent mandibular left canine tooth'],
      '34' => ['2400006', 'Structure of permanent mandibular left first premolar tooth'],
      '35' => ['24573005', 'Structure of permanent mandibular left second premolar tooth'],
      '36' => ['866006002', 'Structure of permanent mandibular left first molar tooth'],
      '37' => ['863898000', 'Structure of permanent mandibular left second molar tooth'],
      '38' => ['74344005', 'Structure of permanent mandibular left third molar tooth'],
      '41' => ['424575004', 'Structure of permanent mandibular right central incisor tooth'],
      '42' => ['423937004', 'Structure of permanent mandibular right lateral incisor tooth'],
      '43' => ['860785004', 'Structure of permanent mandibular right canine tooth'],
      '44' => ['80140008', 'Structure of permanent mandibular right first premolar tooth'],
      '45' => ['8873007', 'Structure of permanent mandibular right second premolar tooth'],
      '46' => ['866005003', 'Structure of permanent mandibular right first molar tooth'],
      '47' => ['863899008', 'Structure of permanent mandibular right second molar tooth'],
      '48' => ['38994002', 'Structure of permanent mandibular right third molar tooth'],
      '51' => ['88824007', 'Structure of deciduous maxillary right central incisor tooth'],
      '52' => ['65624003', 'Structure of deciduous maxillary right lateral incisor tooth'],
      '53' => ['30618001', 'Structure of deciduous maxillary right canine tooth'],
      '54' => ['17505006', 'Structure of deciduous maxillary right first molar tooth'],
      '55' => ['27855007', 'Structure of deciduous maxillary right second molar tooth'],
      '61' => ['51678005', 'Structure of deciduous maxillary left central incisor tooth'],
      '62' => ['43622005', 'Structure of deciduous maxillary left lateral incisor tooth'],
      '63' => ['73937000', 'Structure of deciduous maxillary left canine tooth'],
      '64' => ['45234009', 'Structure of deciduous maxillary left first molar tooth'],
      '65' => ['51943008', 'Structure of deciduous maxillary left second molar tooth'],
      '71' => ['89552004', 'Structure of deciduous mandibular left central incisor tooth'],
      '72' => ['14770005', 'Structure of deciduous mandibular left lateral incisor tooth'],
      '73' => ['43281008', 'Structure of deciduous mandibular left canine tooth'],
      '74' => ['38896004', 'Structure of deciduous mandibular left first molar tooth'],
      '75' => ['49330006', 'Structure of deciduous mandibular left second molar tooth'],
      '81' => ['67834006', 'Structure of deciduous mandibular right central incisor tooth'],
      '82' => ['22445006', 'Structure of deciduous mandibular right lateral incisor tooth'],
      '83' => ['6062009', 'Structure of deciduous mandibular right canine tooth'],
      '84' => ['58646007', 'Structure of deciduous mandibular right first molar tooth'],
      '85' => ['61868007', 'Structure of deciduous mandibular right second molar tooth'],
    ];
  }

  private function _dentalKondisiToL5($kondisi)
  {
    $k = trim((string) $kondisi);
    if ($k === '') {
      return null;
    }
    $lk = strtolower($k);
    $sct = 'http://snomed.info/sct';
    $term = 'http://terminology.kemkes.go.id/CodeSystem/clinical-term';
    $map = [
      'karies' => [$sct, '80967001', 'Dental caries'],
      'car' => [$sct, '80967001', 'Dental caries'],
      'sisa akar' => [$term, 'OV000093', 'Sisa Akar'],
      'sisak akar' => [$term, 'OV000093', 'Sisa Akar'],
      'akar' => [$term, 'OV000093', 'Sisa Akar'],
      'rrx' => [$term, 'OV000093', 'Sisa Akar'],
      'tumpat' => [$sct, '287451003', 'Tooth cavity drilled and filled'],
      'tumpatan' => [$sct, '287451003', 'Tooth cavity drilled and filled'],
      'cof' => [$sct, '287451003', 'Tooth cavity drilled and filled'],
      'amf' => [$sct, '287451003', 'Tooth cavity drilled and filled'],
      'gif' => [$sct, '287451003', 'Tooth cavity drilled and filled'],
      'tanggal' => [$sct, '234948008', 'Tooth absent'],
      'gigi hilang' => [$sct, '234948008', 'Tooth absent'],
      'hilang' => [$sct, '234948008', 'Tooth absent'],
      'mis' => [$sct, '234948008', 'Tooth absent'],
      'erupsi' => [$sct, '397797004', 'Tooth erupted'],
      'impaksi' => [$sct, '129263008', 'Impacted tooth'],
      'imv' => [$sct, '129263008', 'Impacted tooth'],
      'fraktur mahkota' => [$sct, '278590005', 'Fractured dental crown'],
      'fraktur' => [$sct, '278590005', 'Fractured dental crown'],
      'cfr' => [$sct, '278590005', 'Fractured dental crown'],
      'sehat' => [$sct, '162005007', 'No tooth problem'],
      'sou' => [$sct, '162005007', 'No tooth problem'],
      'normal' => [$sct, '162005007', 'No tooth problem'],
    ];
    if (isset($map[$lk])) {
      return $map[$lk];
    }
    foreach ($map as $key => $val) {
      if (strpos($lk, $key) !== false) {
        return $val;
      }
    }
    return null;
  }

  private function _dentalPostObservation($payload)
  {
    $data_observation = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Observation',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data_observation,
    ));
    $response = curl_exec($curl);
    $decoded = json_decode($response);
    $id = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    curl_close($curl);
    return [$id, $response];
  }

  private function _dentalSaveItem($no_rawat, $item, $id, $response)
  {
    $existing = $this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', $no_rawat)->where('item', $item)->oneArray();
    $data = [
      'no_rawat' => $no_rawat,
      'item' => $item,
      'id_observation' => $id,
      'status' => $id ? 'sent' : 'failed',
      'raw_response' => $response,
      'tgl_kirim' => $id ? date('Y-m-d H:i:s') : null,
    ];
    if ($existing) {
      $this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', $no_rawat)->where('item', $item)->save($data);
    } else {
      $this->db('mlite_satu_sehat_gigi_response')->save($data);
    }
  }

  // Diagnostik khusus jalur dental: mencari tahu kenapa lookup Patient/Practitioner kosong.
  // Sengaja memakai curl sendiri (bukan mengubah getPatient/getPractitioner) supaya
  // modul lain yang memakai fungsi tersebut tidak ikut terpengaruh.
  private function _dentalLookup($resource, $nik, $token = null)
  {
    $out = ['resource' => $resource, 'nik' => (string) $nik, 'http_code' => 0, 'curl_error' => '', 'body' => '', 'id' => ''];
    if ($token === null) {
      $token = $this->getAccessToken();
    }

    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/' . $resource . '?identifier=https://fhir.kemkes.go.id/id/nik|' . $nik,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 30,
      CURLOPT_CONNECTTIMEOUT => 15,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $token),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));
    $response = curl_exec($curl);
    $out['http_code'] = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $out['curl_error'] = (string) curl_error($curl);
    curl_close($curl);

    $body = is_string($response) ? $response : '';
    $out['body'] = substr($body, 0, 300);
    $obj = json_decode($body);
    if (is_object($obj) && isset($obj->entry) && is_array($obj->entry) && isset($obj->entry[0]) && isset($obj->entry[0]->resource) && isset($obj->entry[0]->resource->id)) {
      $out['id'] = $obj->entry[0]->resource->id;
    }
    return $out;
  }

  // Mengubah hasil probe menjadi kalimat yang bisa dibaca user.
  private function _dentalExplain($resource, $nik)
  {
    $label = ($resource === 'Patient') ? 'pasien' : 'praktisi (dokter)';
    $nik = trim((string) $nik);
    if ($nik === '') {
      return 'NIK ' . $label . ' belum terisi di master data.';
    }

    if ($this->getAccessToken() === '') {
      return 'Gagal memperoleh access token SATUSEHAT. Periksa Client ID, Secret Key, dan URL SATUSEHAT pada menu Pengaturan.';
    }

    $probe = $this->_dentalLookup($resource, $nik);
    if ($probe['http_code'] === 401) {
      // Token ditolak: ambil token baru sekali lalu coba ulang.
      $fresh = json_decode($this->getToken());
      if (is_object($fresh) && isset($fresh->access_token) && $fresh->access_token !== '') {
        $probe = $this->_dentalLookup($resource, $nik, $fresh->access_token);
      }
    }

    $code = $probe['http_code'];
    if ($probe['curl_error'] !== '') {
      return 'Tidak dapat menghubungi server SATUSEHAT saat mencari ' . $label . ': ' . $probe['curl_error'] . ' (kode HTTP ' . $code . ').';
    }
    if ($code === 401 || $code === 403) {
      return 'Server SATUSEHAT menolak token (HTTP ' . $code . '). Periksa Client ID / Secret Key / URL SATUSEHAT pada menu Pengaturan.';
    }
    if ($code === 404) {
      return 'Endpoint SATUSEHAT tidak ditemukan (HTTP 404). Periksa kembali URL SATUSEHAT pada menu Pengaturan.';
    }
    if ($code >= 500) {
      return 'Server SATUSEHAT sedang bermasalah (HTTP ' . $code . '). Coba lagi beberapa saat lagi.';
    }
    if ($code === 0) {
      return 'Tidak ada respons dari server SATUSEHAT saat mencari ' . $label . '. Periksa koneksi internet server.';
    }
    if ($probe['id'] !== '') {
      return $label . ' ditemukan (ID ' . $probe['id'] . ') tetapi hasil pencarian tetap kosong.';
    }
    return $label . ' dengan NIK ' . $nik . ' tidak terdaftar di SATUSEHAT (HTTP ' . $code . '). Periksa NIK di portal SATUSEHAT.';
  }

  // Daftar prasyarat yang benar-benar belum lengkap, beserta penyebabnya.
  private function _dentalMissingList($b)
  {
    $list = [];
    if ($b['encounter_id'] === '') {
      $list[] = ['prasyarat' => 'encounter', 'alasan' => 'Encounter belum pernah dikirim pada kunjungan ini. Kirim data Encounter terlebih dahulu.'];
    }
    foreach ((array) $b['detail'] as $d) {
      $list[] = ['prasyarat' => $d['prasyarat'], 'alasan' => $d['alasan']];
    }
    return $list;
  }

  private function _dentalBases($no_rawat)
  {
    $no_rawat = revertNoRawat($no_rawat);
    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $ihs_patient = '';
    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }
    $practitioner_id = '';
    $__pracResp = $this->getPractitioner($no_ktp_dokter);
    $__pracJson = json_decode($__pracResp);
    if (is_object($__pracJson) && isset($__pracJson->entry) && is_array($__pracJson->entry) && isset($__pracJson->entry[0]) && isset($__pracJson->entry[0]->resource) && isset($__pracJson->entry[0]->resource->id)) {
      $practitioner_id = $__pracJson->entry[0]->resource->id;
    }

    // Hanya dijalankan bila hasil lookup di atas kosong, agar tidak menambah panggilan
    // ke SATUSEHAT pada alur yang normal. Cara pencarian tetap sama seperti sebelumnya.
    $detail = [];
    if ($ihs_patient === '') {
      $detail[] = ['prasyarat' => 'patient', 'alasan' => $this->_dentalExplain('Patient', $no_ktp_pasien)];
    }
    if ($practitioner_id === '') {
      $detail[] = ['prasyarat' => 'practitioner', 'alasan' => $this->_dentalExplain('Practitioner', $no_ktp_dokter)];
    }
    $encounter_id = isset($mlite_satu_sehat_response['id_encounter']) ? $mlite_satu_sehat_response['id_encounter'] : '';
    $effective = ($tgl_registrasi ? $tgl_registrasi . 'T' : '') . ($jam_reg ? $jam_reg : '00:00:00') . $zonawaktu;

    return [
      'no_rawat' => $no_rawat,
      'zonawaktu' => $zonawaktu,
      'ihs_patient' => $ihs_patient,
      'practitioner_id' => $practitioner_id,
      'encounter_id' => $encounter_id,
      'effective' => $effective,
      'nama_pasien' => $nama_pasien,
      'tgl_registrasi' => $tgl_registrasi,
      'no_rkm_medis' => $no_rkm_medis,
      'no_ktp_pasien' => $no_ktp_pasien,
      'no_ktp_dokter' => $no_ktp_dokter,
      'detail' => $detail,
      'response_row' => $mlite_satu_sehat_response,
    ];
  }

  public function getOdontogram($no_rawat, $render = true)
  {
    $b = $this->_dentalBases($no_rawat);
    if ($b['encounter_id'] === '' || $b['ihs_patient'] === '' || $b['practitioner_id'] === '') {
      $response = json_encode([
        'error' => 'Gagal mengirim odontogram ke platform Satu Sehat',
        'module' => 'odontogram',
        'no_rawat' => $b['no_rawat'],
        'nik_pasien' => $b['no_ktp_pasien'],
        'nik_dokter' => $b['no_ktp_dokter'],
        'belum_lengkap' => $this->_dentalMissingList($b),
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim odontogram ke platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $rows = $this->db('mlite_odontogram')->where('no_rawat', $b['no_rawat'])->toArray();
    if (empty($rows)) {
      $rows = $this->db('mlite_odontogram')->where('no_rkm_medis', $b['no_rkm_medis'])->where('tgl_input', $b['tgl_registrasi'])->toArray();
    }
    if (empty($rows)) {
      $response = json_encode(['error' => 'Tidak ada data odontogram untuk kunjungan ini'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim odontogram ke platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $fdi_map = $this->_dentalFdiMap();
    $terkirim = 0;
    $gagal = 0;
    $dilewati = [];
    $first_id = null;
    $other_text = [];
    $detail = [];

    $dedupe_tooth = [];
    foreach ($rows as $row) {
      $pemeriksaan = isset($row['pemeriksaan']) ? trim((string) $row['pemeriksaan']) : '';
      if (!preg_match('/^gg_(\d{2})(?:_[a-zA-Z0-9_]+)?$/i', $pemeriksaan, $m)) {
        $dilewati[] = $pemeriksaan ?: '(kosong)';
        continue;
      }
      $tooth = $m[1];
      if (!isset($fdi_map[$tooth])) {
        $dilewati[] = $pemeriksaan;
        continue;
      }
      $sudah = $this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', $b['no_rawat'])->where('item', 'gg_' . $tooth)->oneArray();
      if (!empty($sudah['id_observation'])) {
        $dilewati[] = $pemeriksaan . ':sudah-terkirim';
        continue;
      }
      if (strtolower(trim((string) (isset($row['kondisi']) ? $row['kondisi'] : ''))) === 'non') {
        $dilewati[] = $pemeriksaan . ':non';
        continue;
      }
      $l5 = $this->_dentalKondisiToL5(isset($row['kondisi']) ? $row['kondisi'] : '');
      if ($l5 === null) {
        $kondisi_raw = trim((string) (isset($row['kondisi']) ? $row['kondisi'] : ''));
        if ($kondisi_raw !== '') {
          $other_text[] = 'Gigi ' . $tooth . ' ' . $kondisi_raw;
        }
        $dilewati[] = $pemeriksaan . ':' . ($kondisi_raw !== '' ? $kondisi_raw : 'kosong');
        continue;
      }
      $dup_key = $tooth . '|' . $l5[1];
      if (isset($dedupe_tooth[$dup_key])) {
        $dilewati[] = $pemeriksaan . ':duplikat';
        continue;
      }
      $dedupe_tooth[$dup_key] = true;

      $payload = [
        'resourceType' => 'Observation',
        'status' => 'final',
        'category' => [
          ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
        ],
        'code' => [
          'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000061', 'display' => 'Pemeriksaan Odontogram']]
        ],
        'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
        'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
        'encounter' => [
          'reference' => 'Encounter/' . $b['encounter_id'],
          'display' => 'Pemeriksaan Odontogram ' . $b['nama_pasien'] . ' tanggal ' . $b['tgl_registrasi']
        ],
        'effectiveDateTime' => $b['effective'],
        'issued' => $b['effective'],
        'bodySite' => [
          'coding' => [['system' => 'http://snomed.info/sct', 'code' => $fdi_map[$tooth][0], 'display' => $fdi_map[$tooth][1]]]
        ],
        'valueBoolean' => true,
        'component' => [
          [
            'code' => [
              'coding' => [['system' => 'http://snomed.info/sct', 'code' => '278544002', 'display' => 'Tooth finding']]
            ],
            'valueCodeableConcept' => [
              'coding' => [['system' => $l5[0], 'code' => $l5[1], 'display' => $l5[2]]]
            ]
          ]
        ]
      ];

      list($oid, $raw) = $this->_dentalPostObservation($payload);
      $this->_dentalSaveItem($b['no_rawat'], 'gg_' . $tooth, $oid, $raw);
      $detail[] = [
        'item' => 'gg_' . $tooth,
        'sukses' => $oid ? true : false,
        'id_observation' => $oid ?: null,
        'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)',
      ];
      if ($oid) {
        if ($first_id === null) {
          $first_id = $oid;
        }
        $terkirim++;
      } else {
        $gagal++;
      }
    }

    $other_sudah = $this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', $b['no_rawat'])->where('item', 'other')->oneArray();
    if (!empty($other_text) && empty($other_sudah['id_observation'])) {
      $payload_other = [
        'resourceType' => 'Observation',
        'status' => 'final',
        'category' => [
          ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
        ],
        'code' => [
          'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000060', 'display' => 'Kondisi Gigi dan Mulut Lainnya']]
        ],
        'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
        'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
        'encounter' => [
          'reference' => 'Encounter/' . $b['encounter_id'],
          'display' => 'Kondisi Gigi dan Mulut Lainnya ' . $b['nama_pasien'] . ' tanggal ' . $b['tgl_registrasi']
        ],
        'effectiveDateTime' => $b['effective'],
        'issued' => $b['effective'],
        'valueString' => implode('; ', $other_text),
      ];
      list($oid, $raw) = $this->_dentalPostObservation($payload_other);
      $this->_dentalSaveItem($b['no_rawat'], 'other', $oid, $raw);
      $detail[] = [
        'item' => 'other',
        'sukses' => $oid ? true : false,
        'id_observation' => $oid ?: null,
        'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)',
        'isi' => implode('; ', $other_text),
      ];
      if ($oid && $first_id === null) {
        $first_id = $oid;
      }
    }

    if ($first_id !== null) {
      $resp_row = $b['response_row'];
      if ($resp_row) {
        $this->db('mlite_satu_sehat_response')->where('no_rawat', $b['no_rawat'])->save(['id_odontogram' => $first_id]);
      }
    }

    $response = json_encode(['sukses' => $terkirim, 'gagal' => $gagal, 'dilewati' => $dilewati, 'id_odontogram' => $first_id, 'other_text' => $other_text, 'detail' => $detail], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($render) {
      echo $this->draw('observation.html', ['pesan' => ($terkirim > 0 ? 'Sukses' : 'Gagal') . ' mengirim odontogram (' . $terkirim . ' gigi) ke platform Satu Sehat!!', 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getOhis($no_rawat, $render = true)
  {
    $b = $this->_dentalBases($no_rawat);
    if ($b['encounter_id'] === '' || $b['ihs_patient'] === '' || $b['practitioner_id'] === '') {
      $response = json_encode([
        'error' => 'Gagal mengirim OHIS ke platform Satu Sehat',
        'module' => 'ohis',
        'no_rawat' => $b['no_rawat'],
        'nik_pasien' => $b['no_ktp_pasien'],
        'nik_dokter' => $b['no_ktp_dokter'],
        'belum_lengkap' => $this->_dentalMissingList($b),
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim OHIS ke platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $ohis = $this->db('mlite_ohis')->where('no_rawat', $b['no_rawat'])->limit(1)->desc('tgl_input')->oneArray();
    if (!$ohis) {
      $ohis = $this->db('mlite_ohis')->where('no_rkm_medis', $b['no_rkm_medis'])->where('tgl_input', $b['tgl_registrasi'])->limit(1)->desc('tgl_input')->oneArray();
    }
    if (!$ohis) {
      $response = json_encode(['error' => 'Tidak ada data OHIS untuk kunjungan ini'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('observation.html', ['pesan' => 'Gagal mengirim OHIS ke platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $fdi_map = $this->_dentalFdiMap();
    $index_teeth = ['16', '11', '26', '36', '31', '46'];
    $scor_debris = ['1' => 'OV000097', '2' => 'OV000098', '3' => 'OV000099'];
    $scor_debris_disp = ['1' => 'Terdapat debris pada 1/3 permukaan servikal gigi atau dijumpai stain ekstrinsik', '2' => 'Terdapat debris pada 1/3 - 2/3 permukaan gigi', '3' => 'Terdapat debris pada > 2/3 permukaan gigi'];
    $scor_kalkulus = ['1' => 'OV000100', '2' => 'OV000101', '3' => 'OV000102'];
    $scor_kalkulus_disp = ['1' => 'Terdapat kalkulus supragingiva pada 1/3 permukaan servikal gigi tanpa kalkulus subgingiva', '2' => 'Terdapat kalkulus supragingiva pada 1/3 - 2/3 permukaan gigi dan/atau terdapat kalkulus subgingiva berupa titik-titik yang tidak melingkari leher gigi', '3' => 'Terdapat kalkulus supragingiva pada > 2/3 permukaan gigi dan/atau terdapat kalkulus subgingiva yang melingkari leher gigi'];
    $terkirim = 0;
    $gagal = 0;
    $dilewati = [];
    $detail = [];

    foreach ($index_teeth as $tooth) {
      $d = isset($ohis['d_' . $tooth]) ? (int) $ohis['d_' . $tooth] : 0;
      $c = isset($ohis['c_' . $tooth]) ? (int) $ohis['c_' . $tooth] : 0;
      if ($d >= 1 && $d <= 3 && isset($scor_debris[(string) $d])) {
        $payload = [
          'resourceType' => 'Observation',
          'status' => 'final',
          'category' => [
            ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
          ],
          'code' => [
            'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000062', 'display' => 'Debris Indeks']]
          ],
          'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
          'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
          'encounter' => [
            'reference' => 'Encounter/' . $b['encounter_id'],
            'display' => 'OHIS Debris Indeks ' . $b['nama_pasien'] . ' tanggal ' . $b['tgl_registrasi']
          ],
          'effectiveDateTime' => $b['effective'],
          'issued' => $b['effective'],
          'bodySite' => [
            'coding' => [['system' => 'http://snomed.info/sct', 'code' => $fdi_map[$tooth][0], 'display' => $fdi_map[$tooth][1]]]
          ],
          'valueCodeableConcept' => [
            'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => $scor_debris[(string) $d], 'display' => $scor_debris_disp[(string) $d]]],
            'text' => 'Skor ' . $d
          ]
        ];
        list($oid, $raw) = $this->_dentalPostObservation($payload);
        $this->_dentalSaveItem($b['no_rawat'], 'd_' . $tooth, $oid, $raw);
        $detail[] = ['item' => 'd_' . $tooth, 'sukses' => $oid ? true : false, 'id_observation' => $oid ?: null, 'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)'];
        if ($oid) { $terkirim++; } else { $gagal++; }
      } elseif ($d >= 1) {
        $dilewati[] = 'd_' . $tooth . '=' . $d;
      }
      if ($c >= 1 && $c <= 3 && isset($scor_kalkulus[(string) $c])) {
        $payload = [
          'resourceType' => 'Observation',
          'status' => 'final',
          'category' => [
            ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
          ],
          'code' => [
            'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000063', 'display' => 'Kalkulus Indeks']]
          ],
          'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
          'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
          'encounter' => [
            'reference' => 'Encounter/' . $b['encounter_id'],
            'display' => 'OHIS Kalkulus Indeks ' . $b['nama_pasien'] . ' tanggal ' . $b['tgl_registrasi']
          ],
          'effectiveDateTime' => $b['effective'],
          'issued' => $b['effective'],
          'bodySite' => [
            'coding' => [['system' => 'http://snomed.info/sct', 'code' => $fdi_map[$tooth][0], 'display' => $fdi_map[$tooth][1]]]
          ],
          'valueCodeableConcept' => [
            'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => $scor_kalkulus[(string) $c], 'display' => $scor_kalkulus_disp[(string) $c]]],
            'text' => 'Skor ' . $c
          ]
        ];
        list($oid, $raw) = $this->_dentalPostObservation($payload);
        $this->_dentalSaveItem($b['no_rawat'], 'c_' . $tooth, $oid, $raw);
        $detail[] = ['item' => 'c_' . $tooth, 'sukses' => $oid ? true : false, 'id_observation' => $oid ?: null, 'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)'];
        if ($oid) { $terkirim++; } else { $gagal++; }
      } elseif ($c >= 1) {
        $dilewati[] = 'c_' . $tooth . '=' . $c;
      }
    }

    $id_ohis_total = null;
    $debris_total = isset($ohis['debris']) ? (float) $ohis['debris'] : null;
    $calculus_total = isset($ohis['calculus']) ? (float) $ohis['calculus'] : null;
    $nilai = isset($ohis['nilai']) ? (float) $ohis['nilai'] : null;

    if (is_numeric($ohis['debris'])) {
      $payload = [
        'resourceType' => 'Observation',
        'status' => 'final',
        'category' => [
          ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
        ],
        'code' => [
          'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000056', 'display' => 'Skor Total Debris Indeks']]
        ],
        'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
        'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
        'encounter' => ['reference' => 'Encounter/' . $b['encounter_id']],
        'effectiveDateTime' => $b['effective'],
        'issued' => $b['effective'],
        'valueQuantity' => [
          'value' => $debris_total,
          'unit' => 'score',
          'system' => 'http://unitsofmeasure.org',
          'code' => '{score}'
        ]
      ];
      list($oid, $raw) = $this->_dentalPostObservation($payload);
      $this->_dentalSaveItem($b['no_rawat'], 'di_total', $oid, $raw);
      $detail[] = ['item' => 'di_total', 'sukses' => $oid ? true : false, 'id_observation' => $oid ?: null, 'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)'];
      if ($oid) { $terkirim++; } else { $gagal++; }
    }

    if (is_numeric($ohis['calculus'])) {
      $payload = [
        'resourceType' => 'Observation',
        'status' => 'final',
        'category' => [
          ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
        ],
        'code' => [
          'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000057', 'display' => 'Skor Total Kalkulus Indeks']]
        ],
        'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
        'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
        'encounter' => ['reference' => 'Encounter/' . $b['encounter_id']],
        'effectiveDateTime' => $b['effective'],
        'issued' => $b['effective'],
        'valueQuantity' => [
          'value' => $calculus_total,
          'unit' => 'score',
          'system' => 'http://unitsofmeasure.org',
          'code' => '{score}'
        ]
      ];
      list($oid, $raw) = $this->_dentalPostObservation($payload);
      $this->_dentalSaveItem($b['no_rawat'], 'ci_total', $oid, $raw);
      $detail[] = ['item' => 'ci_total', 'sukses' => $oid ? true : false, 'id_observation' => $oid ?: null, 'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)'];
      if ($oid) { $terkirim++; } else { $gagal++; }
    }

    if (is_numeric($ohis['nilai'])) {
      $kriteria = isset($ohis['kriteria']) ? trim((string) $ohis['kriteria']) : '';
      $interp = 'OI000030';
      $interp_disp = 'Kondisi Gigi Cukup Baik';
      if ($nilai <= 1.2) {
        $interp = 'OI000029';
        $interp_disp = 'Kondisi Gigi Baik';
      } elseif ($nilai > 3.0) {
        $interp = 'OI000031';
        $interp_disp = 'Kondisi Gigi Buruk';
      }
      $payload = [
        'resourceType' => 'Observation',
        'status' => 'final',
        'category' => [
          ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'exam', 'display' => 'Exam']]]
        ],
        'code' => [
          'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => 'OC000058', 'display' => 'Skor Total Oral Hygiene Index Simplified (OHIS)']]
        ],
        'subject' => ['reference' => 'Patient/' . $b['ihs_patient']],
        'performer' => [['reference' => 'Practitioner/' . $b['practitioner_id']]],
        'encounter' => ['reference' => 'Encounter/' . $b['encounter_id']],
        'effectiveDateTime' => $b['effective'],
        'issued' => $b['effective'],
        'valueQuantity' => [
          'value' => $nilai,
          'unit' => 'score',
          'system' => 'http://unitsofmeasure.org',
          'code' => '{score}'
        ],
        'interpretation' => [
          'coding' => [['system' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'code' => $interp, 'display' => $interp_disp]]
        ]
      ];
      list($oid, $raw) = $this->_dentalPostObservation($payload);
      $this->_dentalSaveItem($b['no_rawat'], 'ohis_total', $oid, $raw);
      $detail[] = ['item' => 'ohis_total', 'sukses' => $oid ? true : false, 'id_observation' => $oid ?: null, 'raw_response' => $raw !== '' ? substr($raw, 0, 1500) : '(tidak ada response)'];
      if ($oid) {
        $terkirim++;
        $id_ohis_total = $oid;
      } else {
        $gagal++;
      }
    }

    if ($id_ohis_total !== null) {
      $resp_row = $b['response_row'];
      if ($resp_row) {
        $this->db('mlite_satu_sehat_response')->where('no_rawat', $b['no_rawat'])->save(['id_ohis_total' => $id_ohis_total]);
      }
    }

    $response = json_encode(['sukses' => $terkirim, 'gagal' => $gagal, 'dilewati' => $dilewati, 'id_ohis_total' => $id_ohis_total, 'debris' => $debris_total, 'calculus' => $calculus_total, 'nilai' => $nilai, 'detail' => $detail], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($render) {
      echo $this->draw('observation.html', ['pesan' => ($terkirim > 0 ? 'Sukses' : 'Gagal') . ' mengirim OHIS (' . $terkirim . ' observation) ke platform Satu Sehat!!', 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getMappingLab()
  {
    $this->_addHeaderFiles();
    $mapping_lab = $this->db('template_laboratorium')
      ->leftJoin('mlite_satu_sehat_mapping_lab', 'mlite_satu_sehat_mapping_lab.id_template = template_laboratorium.id_template')
      ->asc('template_laboratorium.id_template')
      ->toArray();
    foreach ($mapping_lab as &$ml) {
      $ml['status_map'] = (isset($ml['code']) && $ml['code'] !== null && trim($ml['code']) !== '') ? 'mapped' : 'unmapped';
    }
    unset($ml);
    $template_laboratorium = $this->db('template_laboratorium')->toArray();
    return $this->draw('mapping.lab.html', ['mapping_lab_satu_sehat' => $mapping_lab, 'template_laboratorium' => $template_laboratorium]);
  }

  public function getMappingRad()
  {
    $this->_addHeaderFiles();
    $mapping_rad = $this->db('mlite_satu_sehat_mapping_rad')
      ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = mlite_satu_sehat_mapping_rad.kd_jenis_prw')
      ->toArray();
    $jns_perawatan_radiologi = $this->db('jns_perawatan_radiologi')->toArray();
    return $this->draw('mapping.rad.html', ['mapping_rad_satu_sehat' => $mapping_rad, 'jns_perawatan_radiologi' => $jns_perawatan_radiologi]);
  }

  public function postSaveRad()
  {
    if (isset($_POST['simpan'])) {
      $query = $this->db('mlite_satu_sehat_mapping_rad')->save(
        [
          'kd_jenis_prw' => $_POST['kd_jenis_prw'],
          'code' => $_POST['code'],
          'system' => $_POST['code_system'],
          'display' => $_POST['display'],
          'sampel_code' => $_POST['sample_code'],
          'sampel_system' => $_POST['sample_system'],
          'sampel_display' => $_POST['sample_display']
        ]
      );

      if ($query) {
        $this->notify('success', 'Mapping radiologi telah disimpan');
      } else {
        $this->notify('danger', 'Mapping radiologi gagal disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_rad')
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping radiologi telah dihapus');
      } else {
        $this->notify('danger', 'Mapping radiologi gagal dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingrad']));
  }

  public function postSaveLab()
  {
    if (isset($_POST['simpan'])) {
      $parts = explode(":", $_POST['id_template']);
      $id_template = trim($parts[0]);
      $kd_jenis_prw = trim($parts[1]);
      $query = $this->db('mlite_satu_sehat_mapping_lab')->save(
        [
          'id_template' => $id_template,
          'kd_jenis_prw' => $kd_jenis_prw,
          'code' => $_POST['code'],
          'system' => $_POST['code_system'],
          'display' => $_POST['display'],
          'sampel_code' => $_POST['sample_code'],
          'sampel_system' => $_POST['sample_system'],
          'sampel_display' => $_POST['sample_display']
        ]
      );

      if ($query) {
        $this->notify('success', 'Mapping laboratorium telah disimpan');
      } else {
        $this->notify('danger', 'Mapping laboratorium gagal disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_lab')
        ->where('id_template', $_POST['id_template'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping laboratorium telah dihapus');
      } else {
        $this->notify('danger', 'Mapping laboratorium gagal dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappinglab']));
  }

  public function postSaveDepartemen()
  {
    if (isset($_POST['simpan'])) {

      $get_id_organisasi_satusehat = json_decode($this->getOrganization($_POST['dep_id']));

      if ($get_id_organisasi_satusehat->issue[0]->code == 'duplicate') {

        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $this->fhirurl . '/Organization?partof=' . $this->organizationid,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
          CURLOPT_CUSTOMREQUEST => 'GET',
        ));

        $response = curl_exec($curl);

        curl_close($curl);

        $get_id_organisasi_satusehat = json_decode($response);
        $get_id_organisasi_satusehat = json_encode($get_id_organisasi_satusehat, true);
        // echo $get_id_organisasi_satusehat;

        foreach (json_decode($get_id_organisasi_satusehat)->entry as $item) {
          if ($item->resource->identifier[0]->value == $_POST['dep_id']) {
            $id_organisasi_satusehat = $item->resource->id;
            echo $id_organisasi_satusehat;
          }
        }
      }

      if ($id_organisasi_satusehat != '') {
        $query = $this->db('mlite_satu_sehat_departemen')->save(
          [
            'dep_id' => $_POST['dep_id'],
            'id_organisasi_satusehat' => $id_organisasi_satusehat
          ]
        );
        if ($query) {
          $this->notify('success', 'Mapping departemen telah disimpan');
        } else {
          $this->notify('danger', 'Mapping departemen gagal disimpan');
        }
      }
    }

    if (isset($_POST['update'])) {
      $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('id_organisasi_satusehat', $_POST['id_organisasi_satusehat'])->oneArray();
      $query = $this->db('mlite_satu_sehat_departemen')
        ->where('id_organisasi_satusehat', $mlite_satu_sehat_departemen['id_organisasi_satusehat'])
        ->save(
          [
            'dep_id' => $_POST['dep_id']
          ]
        );
      if ($query) {
        $this->notify('success', 'Mapping departemen telah disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_departemen')
        ->where('id_organisasi_satusehat', $_POST['id_organisasi_satusehat'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping departemen telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'departemen']));
  }

  public function getProcedure($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $prosedur_list = $this->_getAllProsedurRows($no_rawat, $status_lanjut);
    $prosedur_pasien = !empty($prosedur_list) ? $prosedur_list[0] : null;

    $pemeriksaan_ralan = $this->resolvePemeriksaanPasien($no_rawat, $status_lanjut);

    if (!is_array($prosedur_pasien) || !isset($prosedur_pasien['kode']) || !isset($prosedur_pasien['deskripsi_panjang'])) {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Procedure', 'missing' => ['prosedur_pasien.kode' => 'missing', 'prosedur_pasien.deskripsi_panjang' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $kode_icd9 = trim((string) $prosedur_pasien['kode']);
    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    // Cek item yang sudah terkirim (termasuk backward-compatibility seed dari id_procedure lama untuk P1)
    $this->_ensureClinicalDetailTables();
    $sentMap = $this->_getSentProceduresMap($no_rawat);
    $existingPrimaryId = trim((string) ($mlite_satu_sehat_response['id_procedure'] ?? ''));
    if ($existingPrimaryId !== '' && $kode_icd9 !== '' && !isset($sentMap[$kode_icd9])) {
      $primaryPrio = (int) ($prosedur_pasien['prioritas'] ?? 1);
      $this->_saveProcedureResponseItem($no_rawat, $kode_icd9, $primaryPrio, $existingPrimaryId);
      $sentMap[$kode_icd9] = $existingPrimaryId;
    }

    $pendingProsedur = [];
    foreach ($prosedur_list as $pRow) {
      $pKode = trim((string) ($pRow['kode'] ?? ''));
      if ($pKode !== '' && !isset($sentMap[$pKode])) {
        $pendingProsedur[] = $pRow;
      }
    }

    if (!empty($prosedur_list) && empty($pendingProsedur)) {
      $alreadyResp = json_encode([
        'pesan' => 'sudah terkirim',
        'id_procedure' => $existingPrimaryId !== '' ? $existingPrimaryId : reset($sentMap),
        'total' => count($prosedur_list),
        'sukses' => count($prosedur_list),
        'gagal' => 0,
        'detail' => ['sukses' => $sentMap, 'gagal' => []]
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Semua prosedur (ICD-9-CM) sudah terkirim ke Satu Sehat.', 'response' => $alreadyResp]);
      } else {
        echo $alreadyResp;
      }
      exit();
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Procedure', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = trim((string) isset_or($mlite_satu_sehat_response['id_encounter'], ''));
    if ($id_encounter === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Procedure', 'missing' => ['id_encounter' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }
    $tgl_pulang = isset_or($mlite_billing['tgl_billing'], isset_or($pemeriksaan_ralan['tgl_perawatan'], ''));
    $jam_pulang = isset_or($mlite_billing['jam_billing'], isset_or($pemeriksaan_ralan['jam_rawat'], ''));
    if ((empty($tgl_pulang) || $tgl_pulang == '0000-00-00') && $status_lanjut == 'Ranap') {
      $kamar_inap = $this->db('kamar_inap')->where('no_rawat', $no_rawat)->desc('tgl_keluar')->oneArray();
      if ($kamar_inap && !empty($kamar_inap['tgl_keluar']) && $kamar_inap['tgl_keluar'] != '0000-00-00') {
        $tgl_pulang = $kamar_inap['tgl_keluar'];
        $jam_pulang = !empty($kamar_inap['jam_keluar']) ? $kamar_inap['jam_keluar'] : '12:00:00';
      }
    }

    if (empty($tgl_pulang) || $tgl_pulang == '0000-00-00' || empty($jam_pulang)) {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Procedure', 'missing' => ['waktu_selesai' => 'Pasien belum selesai perawatan atau belum melakukan pembayaran (Billing).']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    if (strtotime($tgl_pulang . ' ' . $jam_pulang) < strtotime($tgl_registrasi . ' ' . $jam_reg)) {
      $resp = json_encode(['error' => 'Data waktu tidak valid untuk Procedure', 'invalid' => ['waktu_selesai' => 'Waktu selesai perawatan tidak boleh lebih awal dari waktu registrasi.']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $accessToken = $this->getAccessToken();
    $primarySavedId = $existingPrimaryId;
    $suksesDetail = [];
    $gagalDetail = [];
    $lastRawResponse = '';

    foreach ($pendingProsedur as $pRow) {
      $pKode = trim((string) $pRow['kode']);
      $pDesk = trim((string) $pRow['deskripsi_panjang']);
      $pPrio = (int) ($pRow['prioritas'] ?? 1);

      $data_procedure = [
        "resourceType" => "Procedure",
        "status" => "completed",
        "category" => [
          "coding" => [
            [
              "system" => "http://snomed.info/sct",
              "code" => "103693007",
              "display" => "Diagnostic procedure"
            ]
          ],
          "text" => "Diagnostic procedure"
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://hl7.org/fhir/sid/icd-9-cm",
              "code" => $pKode,
              "display" => $pDesk
            ]
          ]
        ],
        "subject" => [
          "reference" => "Patient/" . $id_pasien,
          "display" => $nama_pasien
        ],
        "encounter" => [
          "reference" => "Encounter/" . $id_encounter,
          "display" => "Prosedur kepada " . $nama_pasien . ' selama ' . $kunjungan . ' dari tanggal ' . $tgl_registrasi . 'T' . $jam_reg . $zonawaktu . ' sampai ' . $tgl_pulang . 'T' . $jam_pulang . $zonawaktu
        ],
        "performedPeriod" => [
          "start" => $tgl_registrasi . 'T' . $jam_reg . $zonawaktu,
          "end" => $tgl_pulang . 'T' . $jam_pulang . $zonawaktu
        ]
      ];
      $jsonProcedure = json_encode($data_procedure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

      $curl = curl_init();
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Procedure',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $accessToken),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $jsonProcedure,
      ));
      $rawResp = curl_exec($curl);
      $curlErr = curl_error($curl);
      curl_close($curl);

      $lastRawResponse = (string) $rawResp;
      $decoded = json_decode((string) $rawResp);
      $id_procedure = (is_object($decoded) && isset($decoded->id)) ? (string) $decoded->id : '';

      if ($id_procedure !== '') {
        $this->_saveProcedureResponseItem($no_rawat, $pKode, $pPrio, $id_procedure);
        $sentMap[$pKode] = $id_procedure;
        $suksesDetail[$pKode] = $id_procedure;
        if ($primarySavedId === '' || $pKode === $kode_icd9) {
          $primarySavedId = $id_procedure;
        }
      } else {
        $errMsg = $curlErr !== '' ? $curlErr : 'Gagal kirim ICD-9-CM ' . $pKode;
        if (is_object($decoded) && isset($decoded->issue[0]->details->text)) {
          $errMsg = $pKode . ': ' . (string) $decoded->issue[0]->details->text;
        } elseif (is_object($decoded) && isset($decoded->issue[0]->diagnostics)) {
          $errMsg = $pKode . ': ' . (string) $decoded->issue[0]->diagnostics;
        }
        $gagalDetail[] = $errMsg;
      }
    }

    if ($primarySavedId !== '' && $primarySavedId !== $existingPrimaryId) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_procedure' => $primarySavedId
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_procedure' => $primarySavedId
          ]);
      }
    }

    $suksesCount = count($suksesDetail);
    $gagalCount = count($gagalDetail);
    $summaryPayload = [
      'id' => $primarySavedId !== '' ? $primarySavedId : null,
      'pesan' => $suksesCount > 0
        ? ('Sukses mengirim ' . $suksesCount . ' procedure (' . implode(', ', array_keys($suksesDetail)) . ')' . ($gagalCount > 0 ? ', gagal ' . $gagalCount : ''))
        : 'Gagal mengirim procedure platform Satu Sehat!!',
      'total' => count($prosedur_list),
      'sukses' => $suksesCount,
      'gagal' => $gagalCount,
      'detail' => [
        'sukses' => $suksesDetail,
        'gagal' => $gagalDetail,
        'semua_terkirim' => $sentMap
      ]
    ];
    if ($suksesCount === 0 && $gagalCount > 0) {
      $summaryPayload['error'] = implode('; ', $gagalDetail);
    }

    $pesan = $summaryPayload['pesan'];
    $responseOut = (count($pendingProsedur) === 1 && $suksesCount === 1 && $lastRawResponse !== '')
      ? $lastRawResponse
      : json_encode($summaryPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($render) {
      echo $this->draw('procedure.html', ['pesan' => $pesan, 'response' => $responseOut]);
    } else {
      $data = json_decode($responseOut);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $responseOut;
    }
    exit();
  }

  public function getDietGizi($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);

    $data_id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $id_dokter = isset_or($data_id_dokter['practitioner_id'], '');

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Rekomendasi Diet', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim Rekomendasi Diet platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = isset_or($mlite_satu_sehat_response['id_encounter'], '');

    // Guard idempoten: jika sudah pernah terkirim, jangan kirim ulang (duplikat)
    if (isset_or($mlite_satu_sehat_response['id_composition_gizi'], '') !== '') {
      $resp = json_encode([
        'pesan' => 'sudah terkirim',
        'id_composition_gizi' => $mlite_satu_sehat_response['id_composition_gizi']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Data Rekomendasi Diet sudah pernah terkirim (id_composition_gizi terisi).', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    // Validasi: Encounter wajib terkirim lebih dulu (jangan POST "Encounter/" kosong)
    if ($id_encounter === '') {
      $resp = json_encode([
        'error' => 'Data tidak lengkap untuk Rekomendasi Diet',
        'missing' => ['id_encounter' => 'missing']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim Rekomendasi Diet platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $date = date('Y-m-d');
    $time = date('H:i:s');

    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $adime_gizi = $this->db('catatan_adime_gizi')
      ->where('no_rawat', $no_rawat)
      ->desc('tanggal')
      ->oneArray();
    $instruksi = isset_or($adime_gizi['instruksi'], '');

    // Guard skip: jangan kirim Composition kosong (mencegah data placeholder ke SATU SEHAT).
    if (empty($adime_gizi) || trim($instruksi) === '') {
      $resp = json_encode([
        'pesan' => 'tidak ada data gizi',
        'status' => 'skip'
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Tidak ada catatan ADIME gizi untuk kunjungan ini — tidak dikirim (skip).', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    // FHIR Narrative (section.text.div) wajib berupa XHTML yang aman, bukan teks polos.
    $instruksi_narasi = str_replace(
      ['&', '<', '>', '"', "'"],
      ['&amp;', '&lt;', '&gt;', '&quot;', '&apos;'],
      trim($instruksi)
    );
    $instruksi_xhtml = '<div xmlns="http://www.w3.org/1999/xhtml">' . $instruksi_narasi . '</div>';

    $curl = curl_init();

    $data = [
      "resourceType" => "Composition",
      "identifier" => [
        "system" => "http://sys-ids.kemkes.go.id/composition/" . $this->organizationid,
        "value" => $no_rawat
      ],
      "status" => "final",
      "type" => [
        "coding" => [
          [
            "system" => "http://loinc.org",
            "code" => "18842-5",
            "display" => "Discharge summary"
          ]
        ]
      ],
      "category" => [
        [
          "coding" => [
            [
              "system" => "http://loinc.org",
              "code" => "LP173421-1",
              "display" => "Report"
            ]
          ]
        ]
      ],
      "subject" => [
        "reference" => "Patient/" . $id_pasien,
        "display" => $nama_pasien
      ],
      "encounter" => [
        "reference" => "Encounter/" . $id_encounter,
        "display" => "Kunjungan " . $nama_pasien . " pada tanggal " . $tgl_registrasi . " dengan nomor kunjungan " . $no_rawat
      ],
      "date" => $date . 'T' . $time . $zonawaktu,
      "author" => [
        [
          "reference" => "Practitioner/" . $id_dokter,
          "display" => $nama_dokter
        ]
      ],
      "title" => "Rekomendasi Diet",
      "custodian" => [
        "reference" => "Organization/" . $this->organizationid
      ],
      "section" => [
        [
          "code" => [
            "coding" => [
              [
                "system" => "http://loinc.org",
                "code" => "42344-2",
                "display" => "Discharge diet (narrative)"
              ]
            ]
          ],
          "text" => [
            "status" => "additional",
            "div" => $instruksi_xhtml
          ]
        ]
      ]
    ];

    $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Composition',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data
    ));

    $response = curl_exec($curl);

    $id_composition = isset_or(json_decode($response)->id, '');
    $pesan = 'Gagal mengirim composition platform Satu Sehat!!';
    if ($id_composition) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_composition_gizi' => $id_composition
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_composition_gizi' => $id_composition
          ]);
      }
      $pesan = 'Sukses mengirim Rekomendasi Diet (id_composition_gizi) platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo $response;
    // echo '<pre>' . $data . '</pre>';
    if ($render) {
      echo $this->draw('dietgizi.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getCompositionResume($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }

    $no_rawat = revertNoRawat($no_rawat);
    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    // Guard idempoten: id_composition (Resume Medis) sudah terkirim
    if (isset_or($mlite_satu_sehat_response['id_composition'], '') !== '') {
      $resp = json_encode([
        'pesan' => 'sudah terkirim',
        'id_composition' => $mlite_satu_sehat_response['id_composition']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Composition Resume Medis sudah pernah terkirim (id_composition terisi).', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $id_encounter = isset_or($mlite_satu_sehat_response['id_encounter'], '');

    // Validasi: Encounter wajib ada karena Composition Resume mereferensi Encounter
    if ($id_encounter === '') {
      $resp = json_encode([
        'error' => 'Data tidak lengkap untuk Resume Medis Composition',
        'missing' => ['id_encounter' => 'missing']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim composition platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();

    $data_id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $id_dokter = isset_or($data_id_dokter['practitioner_id'], '');

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '' || $id_dokter === '') {
      $resp = json_encode([
        'error' => 'Data tidak lengkap untuk Resume Medis Composition',
        'missing' => ['patient_id' => $id_pasien === '' ? 'missing' : 'ok', 'practitioner_id' => $id_dokter === '' ? 'missing' : 'ok']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim composition platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $date = date('Y-m-d');
    $time = date('H:i:s');
    if (!empty($mlite_billing['tgl_billing']) && !empty($mlite_billing['jam_billing'])) {
      $zonaWaktu_composition = $this->convertTimeSatset($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing']) . '' . $zonawaktu;
    } else {
      $zonaWaktu_composition = $date . 'T' . $time . $zonawaktu;
    }

    $display_composition = "Kunjungan " . $nama_pasien . " di tanggal " . $tgl_registrasi;

    $data = [
      "resourceType" => "Composition",
      "identifier" => [
        "system" => "http://sys-ids.kemkes.go.id/composition/" . $this->organizationid,
        "value" => $no_rawat
      ],
      "status" => "final",
      "type" => [
        "coding" => [
          [
            "system" => "http://loinc.org",
            "code" => "18842-5",
            "display" => "Discharge summary"
          ]
        ]
      ],
      "category" => [
        [
          "coding" => [
            [
              "system" => "http://loinc.org",
              "code" => "LP173421-1",
              "display" => "Report"
            ]
          ]
        ]
      ],
      "subject" => [
        "reference" => "Patient/" . $id_pasien,
        "display" => $nama_pasien
      ],
      "encounter" => [
        "reference" => "Encounter/" . $id_encounter,
        "display" => $display_composition
      ],
      "date" => $zonaWaktu_composition,
      "author" => [
        [
          "reference" => "Practitioner/" . $id_dokter,
          "display" => $nama_dokter
        ]
      ],
      "title" => $this->resolveJudulResumeMedis($this->core->getRegPeriksaInfo('kd_poli', $no_rawat), $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat)),
      "custodian" => [
        "reference" => "Organization/" . $this->organizationid
      ]
    ];

    $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Composition',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data
    ));

    $response = curl_exec($curl);

    $id_composition = isset_or(json_decode($response)->id, '');
    $pesan = 'Gagal mengirim composition platform Satu Sehat!!';
    if ($id_composition) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_composition' => $id_composition
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_composition' => $id_composition
          ]);
      }
      $pesan = 'Sukses mengirim id_composition (Resume Medis) platform Satu Sehat!!';
    }

    curl_close($curl);
    if ($render) {
      echo $this->draw('dietgizi.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getQuestionnaire($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);

    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Questionnaire', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim questionnaire platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = $mlite_satu_sehat_response['id_encounter'];

    $date = date('Y-m-d');
    $time = date('H:i:s');

    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $adime_gizi = $this->db('catatan_adime_gizi')->where('no_rawat', $no_rawat)->oneArray();
    $instruksi = isset_or($adime_gizi['instruksi'], '');

    $catatan_perawatan = $this->db('catatan_perawatan')->where('no_rawat', $no_rawat)->where('kd_dokter', $kd_dokter)->where('catatan', 'KPS')->oneArray();

    $curl = curl_init();

    $data = [
      "resourceType" => "QuestionnaireResponse",
      "questionnaire" => "https://fhir.kemkes.go.id/Questionnaire/Q0002",
      "status" => "completed",
      "subject" => [
        "reference" => "Patient/" . $id_pasien,
        "display" => $nama_pasien
      ],
      "encounter" => [
        "reference" => "Encounter/" . $id_encounter
      ],
      "authored" => $catatan_perawatan['tanggal'] . 'T' . $catatan_perawatan['jam'] . $zonawaktu,
      "author" => [
        "reference" => "Practitioner/" . $id_dokter['practitioner_id']
      ],
      "source" => [
        "reference" => "Patient/" . $id_pasien
      ],
      "item" => [
        [
          "linkId" => "1",
          "text" => "Status Kesejahteraan",
          "answer" => [
            [
              "valueString" => "Keluarga Pra Sejahtera (KPS)"
            ]
          ]
        ]
      ]
    ];

    $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    // echo '<pre>' . $data . '</pre>';

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/QuestionnaireResponse',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data
    ));

    $response = curl_exec($curl);

    $id_questionnaire = isset_or(json_decode($response)->id, '');
    $pesan = 'Gagal mengirim questionnaire response platform Satu Sehat!!';
    if ($id_questionnaire) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_questionnaire' => $id_questionnaire
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_questionnaire' => $id_questionnaire
          ]);
      }
      $pesan = 'Sukses mengirim questionnaire response platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo $response;
    // echo '<pre>' . $data . '</pre>';
    if ($render) {
      echo $this->draw('questionnaire.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getVaksin($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);

    // Data resep dan mapping obat
    $row['medications'] = $this->db('resep_obat')
      ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
      ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
      ->where('mlite_satu_sehat_mapping_obat.type', 'vaksin')
      ->where('no_rawat', $no_rawat)
      ->toArray();

    // Data pasien dan dokter
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Vaksin', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('vaksin.html', ['pesan' => 'Gagal mengirim vaksin platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = $mlite_satu_sehat_response['id_encounter'];

    foreach ($row['medications'] as $i => $obat) {
      $medReqId = $this->gen_uuid();
      $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
      $medUuid = "urn:uuid:" . $this->gen_uuid();
      $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
      if (is_string($obat['satuan_den']) && ctype_digit($obat['satuan_den'])) {
        $system_cek = 'http://snomed.info/sct';
      }

      // Parsing aturan pakai
      if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
        $frequency = (int) $m[0][0];
        $doseValue = (int) $m[0][1];
      } else {
        $frequency = 1;
        $doseValue = 1;
      }

      // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
      // $startDate = $obat['tgl_peresepan'];
      // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

      // // kode_brng bisa NULL ketika item belum ter-mapping (kolom LEFT JOIN menimpanya); jangan sampai bernilai null saat dipakai query
        $obat['kode_brng'] = (isset($obat['kode_brng']) && $obat['kode_brng'] !== null) ? (string) $obat['kode_brng'] : '';
        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();
      if (!$mlite_satu_sehat_lokasi) {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', 'RANAP')->oneArray();
      }
      $databarang = $this->db('databarang')->where('kode_brng', $obat['kode_brng'])->oneArray();
      $gudangbarang = $this->db('gudangbarang')->where('kode_brng', $obat['kode_brng'])->where('kd_bangsal', $this->core->getSettings('satu_sehat', 'farmasi'))->oneArray();
      // $batch['no_batch'] = '121212';

      $batch['no_batch'] = !empty($gudangbarang['no_batch']) 
          ? $gudangbarang['no_batch'] 
          : 'BATCH-' . date('YmdHis');

      $data = [
        "resourceType" => "Immunization",
        "status" => "completed",
        "vaccineCode" => [
          "coding" => [
            [
              "system" => "http://sys-ids.kemkes.go.id/kfa",
              "code" => $obat['kode_kfa'],
              "display" => $obat['nama_kfa']
            ]
          ]
        ],
        "patient" => [
          "reference" => "Patient/" . $id_pasien
        ],
        "encounter" => [
          "reference" => "Encounter/" . $id_encounter
        ],
        "occurrenceDateTime" => $obat['tgl_perawatan'] . 'T' . $obat['jam'] . $zonawaktu,
        "expirationDate" => $databarang['expire'],
        "recorded" => $obat['tgl_perawatan'] . 'T' . $obat['jam'] . $zonawaktu,
        "primarySource" => true,
        "location" => [
          "reference" => "Location/" . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
          "display" => $mlite_satu_sehat_lokasi['lokasi']
        ],
        "lotNumber" => $batch['no_batch'],
        "route" => [
          "coding" => [
            [
              "system" => "http://www.whocc.no/atc",
              "code" => $obat['kode_route'],
              "display" => $obat['nama_route']
            ]
          ]
        ],
        "doseQuantity" => [
          "value" => (int) $obat['jml'],
          "unit" => $obat['satuan_num'],
          "system" => $obat['system_num'],
          "code" => $obat['satuan_num']
        ],
        "performer" => [
          [
            "function" => [
              "coding" => [
                [
                  "system" => "http://terminology.hl7.org/CodeSystem/v2-0443",
                  "code" => "AP",
                  "display" => "Administering Provider"
                ]
              ]
            ],
            "actor" => [
              "reference" => "Practitioner/" . $id_dokter['practitioner_id']
            ]
          ]
        ],
        "reasonCode" => [
          [
            "coding" => [
              [
                "system" => "http://terminology.kemkes.go.id/CodeSystem/immunization-reason",
                "code" => "IM-Program",
                "display" => "Imunisasi Program"
              ]
            ]
          ]
        ],
        "protocolApplied" => [
          [
            "doseNumberPositiveInt" => (int) $doseValue
          ]
        ]
      ];

      $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

      $url = $this->fhirurl . '/Immunization';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data,
      ));

      $response = curl_exec($curl);

      $id_immunization = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim vaksin/imunisasi platform Satu Sehat!!';
      if ($id_immunization) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_immunization' => $id_immunization
          ]);
        $pesan = 'Sukses mengirim vaksin/imunisasi platform Satu Sehat!!';
      }

      curl_close($curl);

      // echo '<pre>'. $data. '</pre>';

    }

    if ($render) {
      echo $this->draw('vaksin.html', ['pesan' => isset($pesan) ? $pesan : '', 'response' => isset($response) ? $response : '']);
    } else {
      echo isset($response) ? $response : '';
    }
    exit();
  }

  public function getClinicalImpression($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }

    $no_rawat = revertNoRawat($no_rawat);

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan_ralan = $this->resolvePemeriksaanPasien($no_rawat);

    $keluhan = isset_or($pemeriksaan_ralan['keluhan'], '');
    $pemeriksaan = isset_or($pemeriksaan_ralan['pemeriksaan'], '');
    $penilaian = isset_or($pemeriksaan_ralan['penilaian'], '');
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $tgl_perawatan = isset_or($pemeriksaan_ralan['tgl_perawatan'], date('Y-m-d'));
    $jam_rawat = isset_or($pemeriksaan_ralan['jam_rawat'], date('H:i:s'));
    $data_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $id_dokter = isset_or($data_dokter['practitioner_id'], '');
    $nama_dokter = $this->db('dokter')->where('kd_dokter', $kd_dokter)->oneArray();
    $id_condition = isset_or($mlite_satu_sehat_response['id_condition'], '');
    $id_encounter = isset_or($mlite_satu_sehat_response['id_encounter'], '');
    $diagnosa_pasien = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('prioritas', '1')
      ->oneArray();
    if (!$diagnosa_pasien) {
      $diagnosa_pasien = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
    }

    $kd_penyakit = isset_or($diagnosa_pasien['kd_penyakit'], '');
    $nm_penyakit = isset_or($diagnosa_pasien['nm_penyakit'], '');


    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Clinical Impression', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('clinical.impression.html', ['pesan' => 'Gagal mengirim clinical impression platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $missing = [];
    if ($id_encounter === '') $missing['id_encounter'] = 'missing';
    if ($id_dokter === '') $missing['practitioner_id'] = 'missing';
    if ($id_condition === '') $missing['id_condition'] = 'missing';
    if ($penilaian === '') $missing['penilaian'] = 'missing';

    if (!empty($missing)) {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Clinical Impression', 'missing' => $missing], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('clinical.impression.html', ['pesan' => 'Gagal mengirim clinical impression platform Satu Sehat!!', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $finding = [
      [
        "itemCodeableConcept" => [
          "coding" => [
            [
              "system" => "http://hl7.org/fhir/sid/icd-10",
              "code" => $kd_penyakit,
              "display" => $nm_penyakit
            ]
          ]
        ]
      ]
    ];

    if ($id_condition !== '') {
      $finding[0]["itemReference"] = [
        "reference" => "Condition/" . $id_condition
      ];
    }

    $data = [
      "resourceType" => "ClinicalImpression",
      "status" => "completed",
      "description" => "Evaluasi klinis untuk pasien dengan " . $keluhan . ", " . $pemeriksaan . ".",
      "subject" => [
        "reference" => "Patient/" . $id_pasien
      ],
      "encounter" => [
        "reference" => "Encounter/" . $id_encounter
      ],
      "effectiveDateTime" => $tgl_perawatan . 'T' . $jam_rawat . $zonawaktu,
      "date" => $tgl_perawatan . 'T' . $jam_rawat . $zonawaktu,
      "assessor" => [
        "reference" => "Practitioner/" . $id_dokter
      ],
      "summary" => $penilaian,
      "finding" => $finding,
      "prognosisCodeableConcept" => [
        [
          "coding" => [
            [
              "system" => "http://terminology.kemkes.go.id/CodeSystem/clinical-term",
              "code" => "PR000001",
              "display" => "Prognosis"
            ]
          ]
        ]
      ]
    ];

    $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/ClinicalImpression',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data,
    ));

    $response = curl_exec($curl);

    $id_clinical_impression = isset(json_decode($response)->id) ? json_decode($response)->id : null;
    $pesan = 'Gagal mengirim clinical impression platform Satu Sehat!!';
    if ($id_clinical_impression) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_clinical_impression' => $id_clinical_impression
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_clinical_impression' => $id_clinical_impression
          ]);
      }
      $pesan = 'Sukses mengirim clinical impression platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo '<pre>' . $data . '</pre>';

    if ($render) {
      echo $this->draw('clinical.impression.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  private function saveMedDetail(string $no_rawat, string $no_resep, string $kode_brng, array $data): void
  {
    try {
      $ada = $this->db('mlite_satu_sehat_med_response')
        ->where('no_rawat', $no_rawat)
        ->where('no_resep', $no_resep)
        ->where('kode_brng', $kode_brng)
        ->oneArray();
      if (!empty($ada)) {
        $this->db('mlite_satu_sehat_med_response')
          ->where('no_rawat', $no_rawat)
          ->where('no_resep', $no_resep)
          ->where('kode_brng', $kode_brng)
          ->save($data);
      } else {
        $this->db('mlite_satu_sehat_med_response')->save(array_merge([
          'no_rawat'  => $no_rawat,
          'no_resep'  => $no_resep,
          'kode_brng' => $kode_brng,
        ], $data));
      }
    } catch (Throwable $e) {
      // Abaikan jika tabel detail medication belum ada (tetap kirim, tapi tanpa tracking)
    }
  }

  private function getMedResourceByIdentifier(string $resource, array $identifiers): string
  {
    $params = [];
    foreach ($identifiers as $system => $value) {
      $params[] = 'identifier=' . urlencode($system . '|' . $value);
    }
    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/' . $resource . '?' . implode('&', $params),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 20,
      CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));
    $response = curl_exec($curl);
    curl_close($curl);
    $obj = json_decode($response);
    if (is_object($obj) && isset($obj->entry) && is_array($obj->entry) && isset($obj->entry[0]) && isset($obj->entry[0]->resource) && isset($obj->entry[0]->resource->id)) {
      return $obj->entry[0]->resource->id;
    }
    return '';
  }

  public function getMedication(string $no_rawat = '', string $tipe = 'request', $render = true)
  {
    // Kiriman bisa memakan waktu (beberapa obat + beberapa panggilan API); jangan biarkan dibunuh batas waktu PHP
    @set_time_limit(300);

    // Zona waktu
    $zonawaktu = match ($this->settings->get('satu_sehat.zonawaktu')) {
      'WITA' => '+08:00',
      'WIT' => '+09:00',
      default => '+07:00',
    };

    $med_report = [];
    $med_responses = [];
    $sent_med = 0;
    $skipped_med = 0;
    $no_mapping_med = 0;
    $fail_med = 0;

    try {
    $kode_brng = $no_rawat;
    $no_rawat = revertNoRawat($no_rawat);

    if ($tipe === 'request') {

      // Data resep dan mapping obat
      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->leftJoin('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('resep_obat.no_rawat', $no_rawat)
        ->toArray();
      $row['medications'] = is_array($row['medications']) ? $row['medications'] : [];
      // Lewati obat yang ter-mapping sebagai Vaksin (jalur Immunization terpisah)
      $row['medications'] = array_values(array_filter($row['medications'], function ($m) {
        return !(isset($m['type']) && $m['type'] === 'vaksin');
      }));
      $sent_med = 0;
      $skipped_med = 0;
      $no_mapping_med = 0;
      $fail_med = 0;

      if (count($row['medications']) === 0) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication Request', 'missing' => ['noresep' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();
      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

      foreach ($row['medications'] as $i => $obat) {
        $medReqId = $this->gen_uuid();
        $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
        $medUuid = "urn:uuid:" . $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        $satuan_code = trim(isset($obat['satuan_den']) ? $obat['satuan_den'] : '');
        $satuan_unit = $satuan_code;
        if (ctype_digit($satuan_code)) {
          $system_cek = 'http://snomed.info/sct';
        }
        if ($satuan_code === '') {
          $satuan_code = rtrim(isset($obat['satuan_num']) ? trim($obat['satuan_num']) : '', '/');
          $system_cek = 'http://snomed.info/sct';
          $snomed_map = [
            'mg' => '258684004',
            'ug' => '258685003',
            '%' => '118582008',
            'g' => '258682000',
            'ml' => '258773002',
          ];
          if (isset($snomed_map[$satuan_code])) {
            $satuan_unit = $satuan_code;
            $satuan_code = $snomed_map[$satuan_code];
          } else {
            $satuan_code = '';
          }
        }

        // Parsing aturan pakai
        if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
          $frequency = (int) $m[0][0];
          $doseValue = (int) $m[0][1];
        } else {
          $frequency = 1;
          $doseValue = 1;
        }

        // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
        // $startDate = $obat['tgl_peresepan'];
        // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

        // kode_brng bisa NULL ketika item belum ter-mapping (kolom LEFT JOIN menimpanya); jangan sampai bernilai null saat dipakai query
        $obat['kode_brng'] = (isset($obat['kode_brng']) && $obat['kode_brng'] !== null) ? (string) $obat['kode_brng'] : '';
        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();

        $detailCol = 'id_medication_request';
        $ada_item = [];
        try {
          $ada_item = $this->db('mlite_satu_sehat_med_response')
            ->where('no_rawat', $no_rawat)
            ->where('no_resep', $obat['no_resep'])
            ->where('kode_brng', $obat['kode_brng'])
            ->oneArray();
        } catch (Throwable $e) {}
        // Lewati item yang sudah pernah terkirim untuk tipe ini (idempoten)
        if (!empty($ada_item) && isset_or($ada_item[$detailCol], '') !== '') {
          $skipped_med++;
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(skip: item sudah pernah terkirim untuk tipe ini)'];
          continue;
        }
        // Tanpa mapping KFA: catat status no_mapping lalu lanjut item berikutnya
        if (empty($satu_sehat_mapping_obat) || isset_or($satu_sehat_mapping_obat['id_medication'], '') === '') {
          $no_mapping_med++;
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'status' => 'no_mapping',
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
            'tgl_kirim' => null,
          ]);
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(tidak dikirim: obat belum mapping KFA)'];
          continue;
        }

        // Cek duplikat: hanya jalankan bila pernah ada kiriman versi lama (hemat panggilan API)
        $existing_id = '';
        if (isset_or($mlite_satu_sehat_response['id_medication_request'], '') !== '') {
          $existing_id = $this->getMedResourceByIdentifier('MedicationRequest', [
            'http://sys-ids.kemkes.go.id/prescription/' . $this->organizationid => $obat['no_resep'],
            'http://sys-ids.kemkes.go.id/prescription-item/' . $this->organizationid => $obat['kode_brng'],
          ]);
        }
        if ($existing_id !== '') {
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'id_medication_request' => $existing_id,
            'status' => 'sent',
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
            'tgl_kirim' => date('Y-m-d H:i:s'),
          ]);
          try {
            $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->save(['id_medication_request' => $existing_id]);
          } catch (Throwable $e) {}
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(duplikat: sudah pernah terkirim, dipakai ID lama ' . $existing_id . ')'];
          $skipped_med++;
          continue;
        }

        $data = [
          "resourceType" => "MedicationRequest",
          "identifier" => [
            [
              "system" => "http://sys-ids.kemkes.go.id/prescription/" . $this->organizationid,
              "use" => "official",
              "value" => $obat['no_resep']
            ],
            [
              "system" => "http://sys-ids.kemkes.go.id/prescription-item/" . $this->organizationid,
              "use" => "official",
              "value" => $obat['kode_brng']
            ]
          ],
          "status" => "completed",
          "intent" => "order",
          "category" => [
            [
              "coding" => [
                [
                  "system" => "http://terminology.hl7.org/CodeSystem/medicationrequest-category",
                  "code" => "outpatient",
                  "display" => "Outpatient"
                ]
              ]
            ]
          ],
          "medicationReference" => [
            "reference" => "Medication/" . $satu_sehat_mapping_obat['id_medication'],
            "display" => $obat['nama_kfa']
          ],
          "subject" => [
            "reference" => "Patient/" . $id_pasien,
            "display" => $nm_pasien
          ],
          "encounter" => [
            "reference" => "Encounter/" . $mlite_satu_sehat_response['id_encounter']
          ],
          "authoredOn" => $obat['tgl_peresepan'] . 'T' . $obat['jam_peresepan'] . $zonawaktu,
          "requester" => [
            "reference" => "Practitioner/" . $id_dokter['practitioner_id'],
            "display" => $nm_dokter
          ],
          "dosageInstruction" => [
            [
              "sequence" => 1,
              "patientInstruction" => $obat['aturan_pakai'],
              "timing" => [
                "repeat" => [
                  "frequency" => $doseValue,
                  "period" => 1,
                  "periodUnit" => "d"
                ]
              ],
              "route" => [
                "coding" => [
                  [
                    "system" => "http://www.whocc.no/atc",
                    "code" => $obat['kode_route'],
                    "display" => $obat['nama_route']
                  ]
                ]
              ],
              "doseAndRate" => [
                [
                  "doseQuantity" => [
                    "value" => $frequency,
                    "unit" => $satuan_unit,
                    "system" => $system_cek,
                    "code" => $satuan_code
                  ]
                ]
              ]
            ]
          ],
          "dispenseRequest" => [
            "quantity" => [
              "value" => $obat['jml'],
              "unit" => $satuan_unit,
              "system" => $system_cek,
              "code" => $satuan_code
            ],
            "performer" => [
              "reference" => "Organization/" . $this->organizationid
            ]
          ]
        ];

        $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $url = $this->fhirurl . '/MedicationRequest';
        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 90,
          CURLOPT_CONNECTTIMEOUT => 15,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => $data,
        ));

        $response = curl_exec($curl);

        $id_medication_request = isset_or(json_decode($response)->id, '');
        $pesan = 'Gagal mengirim medication request platform Satu Sehat!!';
        if ($id_medication_request) {
          try {
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_medication_request' => $id_medication_request]);
          } catch (Throwable $e) {}
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'id_medication_request' => $id_medication_request,
            'status' => 'sent',
            'raw_response' => $response,
            'tgl_kirim' => date('Y-m-d H:i:s'),
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
          ]);
          $sent_med++;
          $pesan = 'Sukses mengirim medication request platform Satu Sehat!!';
        } else {
          $fail_med++;
        }

        $curl_err = curl_error($curl);
        curl_close($curl);

        $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => ($id_medication_request !== '') ? 'sukses' : 'gagal', 'body' => ($response === false) ? '' : $response, 'curl_error' => $curl_err];

        // echo '<pre>'. $data. '</pre>';

      }
    } else if ($tipe === 'dispense') {
      // Data resep dan mapping obat
      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->leftJoin('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('resep_obat.no_rawat', $no_rawat)
        ->toArray();
      $row['medications'] = is_array($row['medications']) ? $row['medications'] : [];
      // Lewati obat yang ter-mapping sebagai Vaksin (jalur Immunization terpisah)
      $row['medications'] = array_values(array_filter($row['medications'], function ($m) {
        return !(isset($m['type']) && $m['type'] === 'vaksin');
      }));
      $sent_med = 0;
      $skipped_med = 0;
      $no_mapping_med = 0;
      $fail_med = 0;

      if (count($row['medications']) === 0) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication Dispense', 'missing' => ['noresep' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();
      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'farmasi'))->oneArray();

      foreach ($row['medications'] as $i => $obat) {
        $medReqId = $this->gen_uuid();
        $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
        $medUuid = "urn:uuid:" . $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        $satuan_code = trim(isset($obat['satuan_den']) ? $obat['satuan_den'] : '');
        $satuan_unit = $satuan_code;
        if (ctype_digit($satuan_code)) {
          $system_cek = 'http://snomed.info/sct';
        }
        if ($satuan_code === '') {
          $satuan_code = rtrim(isset($obat['satuan_num']) ? trim($obat['satuan_num']) : '', '/');
          $system_cek = 'http://snomed.info/sct';
          $snomed_map = [
            'mg' => '258684004',
            'ug' => '258685003',
            '%' => '118582008',
            'g' => '258682000',
            'ml' => '258773002',
          ];
          if (isset($snomed_map[$satuan_code])) {
            $satuan_unit = $satuan_code;
            $satuan_code = $snomed_map[$satuan_code];
          } else {
            $satuan_code = '';
          }
        }

        // Parsing aturan pakai
        if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
          $frequency = (int) $m[0][0];
          $doseValue = (int) $m[0][1];
        } else {
          $frequency = 1;
          $doseValue = 1;
        }

        // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
        // $startDate = $obat['tgl_peresepan'];
        // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

        // kode_brng bisa NULL ketika item belum ter-mapping (kolom LEFT JOIN menimpanya); jangan sampai bernilai null saat dipakai query
        $obat['kode_brng'] = (isset($obat['kode_brng']) && $obat['kode_brng'] !== null) ? (string) $obat['kode_brng'] : '';
        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();

        $detailCol = 'id_medication_dispense';
        $ada_item = [];
        try {
          $ada_item = $this->db('mlite_satu_sehat_med_response')
            ->where('no_rawat', $no_rawat)
            ->where('no_resep', $obat['no_resep'])
            ->where('kode_brng', $obat['kode_brng'])
            ->oneArray();
        } catch (Throwable $e) {}
        // Lewati item yang sudah pernah terkirim untuk tipe ini (idempoten)
        if (!empty($ada_item) && isset_or($ada_item[$detailCol], '') !== '') {
          $skipped_med++;
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(skip: item sudah pernah terkirim untuk tipe ini)'];
          continue;
        }
        // Tanpa mapping KFA: catat status no_mapping lalu lanjut item berikutnya
        if (empty($satu_sehat_mapping_obat) || isset_or($satu_sehat_mapping_obat['id_medication'], '') === '') {
          $no_mapping_med++;
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'status' => 'no_mapping',
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
            'tgl_kirim' => null,
          ]);
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(tidak dikirim: obat belum mapping KFA)'];
          continue;
        }
        // Dispense hanya dikirim bila resep sudah diserahkan ke pasien (tgl_penyerahan)
        $resep_penyerahan = $this->db('resep_obat')->where('no_resep', $obat['no_resep'])->oneArray();
        $tgl_penyerahan = trim((string) isset_or($resep_penyerahan['tgl_penyerahan'], ''));
        if ($tgl_penyerahan === '' || $tgl_penyerahan === '0000-00-00') {
          $skipped_med++;
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(skip: resep belum diserahkan ke pasien)'];
          continue;
        }

        // Dispense wajib merujuk MedicationRequest item ini; lewati jika belum ada
        $rek_id_mr = '';
        if (!empty($ada_item)) {
          $rek_id_mr = isset_or($ada_item['id_medication_request'], '');
        }
        if ($rek_id_mr === '') {
          $rek_id_mr = isset_or($mlite_satu_sehat_response['id_medication_request'], '');
        }
        if ($rek_id_mr === '') {
          $skipped_med++;
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(skip: MedicationRequest item belum terkirim)'];
          continue;
        }

        // Cek duplikat: hanya jalankan bila pernah ada kiriman versi lama (hemat panggilan API)
        $existing_id = '';
        if (isset_or($mlite_satu_sehat_response['id_medication_dispense'], '') !== '') {
          $existing_id = $this->getMedResourceByIdentifier('MedicationDispense', [
            'http://sys-ids.kemkes.go.id/prescription/' . $this->organizationid => $obat['no_resep'],
            'http://sys-ids.kemkes.go.id/prescription-item/' . $this->organizationid => $obat['kode_brng'],
          ]);
        }
        if ($existing_id !== '') {
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'id_medication_dispense' => $existing_id,
            'status' => 'sent',
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
            'tgl_kirim' => date('Y-m-d H:i:s'),
          ]);
          try {
            $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->save(['id_medication_dispense' => $existing_id]);
          } catch (Throwable $e) {}
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(duplikat: sudah pernah terkirim, dipakai ID lama ' . $existing_id . ')'];
          $skipped_med++;
          continue;
        }

        $data = [
          "resourceType" => "MedicationDispense",
          "identifier" => [
            [
              "system" => "http://sys-ids.kemkes.go.id/prescription/" . $this->organizationid,
              "use" => "official",
              "value" => $obat['no_resep']
            ],
            [
              "system" => "http://sys-ids.kemkes.go.id/prescription-item/" . $this->organizationid,
              "use" => "official",
              "value" => $obat['kode_brng']
            ]
          ],
          "status" => "completed",
          "category" => [
            "coding" => [
              [
                "system" => "http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category",
                "code" => "outpatient",
                "display" => "Outpatient"
              ]
            ]
          ],
          "medicationReference" => [
            "reference" => "Medication/" . $satu_sehat_mapping_obat['id_medication'],
            "display" => $obat['nama_kfa']
          ],
          "subject" => [
            "reference" => "Patient/" . $id_pasien,
            "display" => $nm_pasien
          ],
          "context" => [
            "reference" => "Encounter/" . $mlite_satu_sehat_response['id_encounter']
          ],
          "performer" => [
            [
              "actor" => [
                "reference" => "Practitioner/" . $id_dokter['practitioner_id'],
                "display" => $nm_dokter
              ]
            ]
          ],
          "location" => [
            "reference" => "Location/" . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
            "display" => $mlite_satu_sehat_lokasi['lokasi']
          ],
          "authorizingPrescription" => [
            [
              "reference" => "MedicationRequest/" . $rek_id_mr
            ]
          ],
          "quantity" => [
            "unit" => $satuan_unit,
            "system" => $system_cek,
            "code" => $satuan_code,
            "value" => $obat['jml']
          ],
        "whenPrepared" => $obat['tgl_peresepan'] . 'T' . $obat['jam_peresepan'] . $zonawaktu,
        "whenHandedOver" => $resep_penyerahan['tgl_penyerahan'] . 'T' . (isset_or($resep_penyerahan['jam_penyerahan'], '') !== '' ? $resep_penyerahan['jam_penyerahan'] : '00:00:00') . $zonawaktu,
          "dosageInstruction" => [
            [
              "sequence" => 1,
              "text" => $obat['aturan_pakai'],
              "timing" => [
                "repeat" => [
                  "frequency" => $doseValue,
                  "period" => 1,
                  "periodUnit" => "d"
                ]
              ],
              "route" => [
                "coding" => [
                  [
                    "system" => "http://www.whocc.no/atc",
                    "code" => $obat['kode_route'],
                    "display" => $obat['nama_route']
                  ]
                ]
              ],
              "doseAndRate" => [
                [
                  "doseQuantity" => [
                    "value" => $frequency,
                    "unit" => $satuan_unit,
                    "system" => $system_cek,
                    "code" => $satuan_code
                  ]
                ]
              ]
            ]
          ]
        ];

        $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $url = $this->fhirurl . '/MedicationDispense';
        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 90,
          CURLOPT_CONNECTTIMEOUT => 15,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => $data,
        ));

        $response = curl_exec($curl);

        $id_medication_dispense = isset_or(json_decode($response)->id, '');
        $pesan = 'Gagal mengirim medication dispense platform Satu Sehat!!';
        if ($id_medication_dispense) {
          try {
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_medication_dispense' => $id_medication_dispense]);
          } catch (Throwable $e) {}
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'id_medication_dispense' => $id_medication_dispense,
            'status' => 'sent',
            'raw_response' => $response,
            'tgl_kirim' => date('Y-m-d H:i:s'),
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
          ]);
          $sent_med++;
          $pesan = 'Sukses mengirim medication dispense platform Satu Sehat!!';
        } else {
          $fail_med++;
        }

        $curl_err = curl_error($curl);
        curl_close($curl);

        $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => ($id_medication_dispense !== '') ? 'sukses' : 'gagal', 'body' => ($response === false) ? '' : $response, 'curl_error' => $curl_err];

        // echo '<pre>'. $data. '</pre>';

      }
    } else if ($tipe === 'statement') {

      // Data resep dan mapping obat
      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->leftJoin('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('resep_obat.no_rawat', $no_rawat)
        ->toArray();
      $row['medications'] = is_array($row['medications']) ? $row['medications'] : [];
      // Lewati obat yang ter-mapping sebagai Vaksin (jalur Immunization terpisah)
      $row['medications'] = array_values(array_filter($row['medications'], function ($m) {
        return !(isset($m['type']) && $m['type'] === 'vaksin');
      }));
      $sent_med = 0;
      $skipped_med = 0;
      $no_mapping_med = 0;
      $fail_med = 0;

      if (count($row['medications']) === 0) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication Dispense', 'missing' => ['noresep' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();
      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }

      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'farmasi'))->oneArray();

      foreach ($row['medications'] as $i => $obat) {
        $medReqId = $this->gen_uuid();
        $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
        $medUuid = "urn:uuid:" . $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        $satuan_code = trim(isset($obat['satuan_den']) ? $obat['satuan_den'] : '');
        $satuan_unit = $satuan_code;
        if (ctype_digit($satuan_code)) {
          $system_cek = 'http://snomed.info/sct';
        }
        if ($satuan_code === '') {
          $satuan_code = rtrim(isset($obat['satuan_num']) ? trim($obat['satuan_num']) : '', '/');
          $system_cek = 'http://snomed.info/sct';
          $snomed_map = [
            'mg' => '258684004',
            'ug' => '258685003',
            '%' => '118582008',
            'g' => '258682000',
            'ml' => '258773002',
          ];
          if (isset($snomed_map[$satuan_code])) {
            $satuan_unit = $satuan_code;
            $satuan_code = $snomed_map[$satuan_code];
          } else {
            $satuan_code = '';
          }
        }

        // Parsing aturan pakai
        if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
          $frequency = (int) $m[0][0];
          $doseValue = (int) $m[0][1];
        } else {
          $frequency = 1;
          $doseValue = 1;
        }

        // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
        // $startDate = $obat['tgl_peresepan'];
        // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

        // kode_brng bisa NULL ketika item belum ter-mapping (kolom LEFT JOIN menimpanya); jangan sampai bernilai null saat dipakai query
        $obat['kode_brng'] = (isset($obat['kode_brng']) && $obat['kode_brng'] !== null) ? (string) $obat['kode_brng'] : '';
        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();

        $detailCol = 'id_medication_statement';
        $ada_item = [];
        try {
          $ada_item = $this->db('mlite_satu_sehat_med_response')
            ->where('no_rawat', $no_rawat)
            ->where('no_resep', $obat['no_resep'])
            ->where('kode_brng', $obat['kode_brng'])
            ->oneArray();
        } catch (Throwable $e) {}
        // Lewati item yang sudah pernah terkirim untuk tipe ini (idempoten)
        if (!empty($ada_item) && isset_or($ada_item[$detailCol], '') !== '') {
          $skipped_med++;
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(skip: item sudah pernah terkirim untuk tipe ini)'];
          continue;
        }
        // Tanpa mapping KFA: catat status no_mapping lalu lanjut item berikutnya
        if (empty($satu_sehat_mapping_obat) || isset_or($satu_sehat_mapping_obat['id_medication'], '') === '') {
          $no_mapping_med++;
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'status' => 'no_mapping',
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
            'tgl_kirim' => null,
          ]);
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(tidak dikirim: obat belum mapping KFA)'];
          continue;
        }
        // Statement hanya bisa dikirim jika resep sudah diserahkan ke pasien
        $tgl_penyerahan = trim(isset_or($obat['tgl_penyerahan'], ''));
        if ($tgl_penyerahan === '' || $tgl_penyerahan === '0000-00-00') {
          $skipped_med++;
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(skip: resep belum diserahkan ke pasien)'];
          continue;
        }

        // Cek duplikat: hanya jalankan bila pernah ada kiriman versi lama (hemat panggilan API)
        $existing_id = '';
        if (isset_or($mlite_satu_sehat_response['id_medication_statement'], '') !== '') {
          $existing_id = $this->getMedResourceByIdentifier('MedicationStatement', [
            'http://sys-ids.kemkes.go.id/medicationstatement/' . $this->organizationid => $obat['no_resep'] . '-' . $obat['kode_brng'],
          ]);
        }
        if ($existing_id !== '') {
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'id_medication_statement' => $existing_id,
            'status' => 'sent',
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
            'tgl_kirim' => date('Y-m-d H:i:s'),
          ]);
          try {
            $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->save(['id_medication_statement' => $existing_id]);
          } catch (Throwable $e) {}
          $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => 'skip', 'body' => '(duplikat: sudah pernah terkirim, dipakai ID lama ' . $existing_id . ')'];
          $skipped_med++;
          continue;
        }

        $data = [
          "resourceType" => "MedicationStatement",
          "identifier" => [
            [
              "system" => "http://sys-ids.kemkes.go.id/medicationstatement/" . $this->organizationid,
              "use" => "official",
              "value" => $obat['no_resep'] . '-' . $obat['kode_brng']
            ]
          ],
          "status" => "completed",
          "category" => [
            "coding" => [
              [
                "system" => "http://terminology.hl7.org/CodeSystem/medication-statement-category",
                "code" => "outpatient",
                "display" => "Outpatient"
              ]
            ]
          ],
          "medicationReference" => [
            "reference" => "Medication/" . $satu_sehat_mapping_obat['id_medication'],
            "display" => $obat['nama_kfa']
          ],
          "subject" => [
            "reference" => "Patient/" . $id_pasien,
            "display" => $nm_pasien
          ],
          "dosage" => [
            [
              "text" => $obat['aturan_pakai'],
              "timing" => [
                "repeat" => [
                  "frequency" => $doseValue,
                  "period" => 1,
                  "periodUnit" => "d"
                ]
              ],
              "route" => [
                "coding" => [
                  [
                    "system" => "http://www.whocc.no/atc",
                    "code" => $obat['kode_route'],
                    "display" => $obat['nama_route']
                  ]
                ]
              ]
            ]
          ],
          "dateAsserted" => $obat['tgl_penyerahan'] . 'T' . $obat['jam_penyerahan'] . $zonawaktu,
          "informationSource" => [
            "reference" => "Patient/" . $id_pasien,
            "display" => $nm_pasien
          ],
          "context" => [
            "reference" => "Encounter/" . $mlite_satu_sehat_response['id_encounter']
          ],
          "note" => [
            [
              "text" => "Sudah dilakukan proses telaah obat oleh petugas dan obat sudah diserahkan ke pasien."
            ]
          ]
        ];

        $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        // echo '<pre>'. $data. '</pre>';

        $url = $this->fhirurl . '/MedicationStatement';
        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 90,
          CURLOPT_CONNECTTIMEOUT => 15,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => $data,
        ));

        $response = curl_exec($curl);

        $id_medication_statement = isset_or(json_decode($response)->id, '');
        $pesan = 'Gagal mengirim medication statement platform Satu Sehat!!';
        if ($id_medication_statement) {
          try {
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_medication_statement' => $id_medication_statement]);
          } catch (Throwable $e) {}
          $this->saveMedDetail($no_rawat, $obat['no_resep'], $obat['kode_brng'], [
            'id_medication_statement' => $id_medication_statement,
            'status' => 'sent',
            'raw_response' => $response,
            'tgl_kirim' => date('Y-m-d H:i:s'),
            'nama_obat' => isset_or($obat['nama_kfa'], isset_or($obat['nama_brng'], '')),
          ]);
          $sent_med++;
          $pesan = 'Sukses mengirim medication statement platform Satu Sehat!!';
        } else {
          $fail_med++;
        }

        $curl_err = curl_error($curl);
        curl_close($curl);

        $med_responses[] = ['no_resep' => $obat['no_resep'], 'kode_brng' => $obat['kode_brng'], 'status_send' => ($id_medication_statement !== '') ? 'sukses' : 'gagal', 'body' => ($response === false) ? '' : $response, 'curl_error' => $curl_err];

      }
    } else if ($tipe == 'mapping') {
      $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $kode_brng)->oneArray();
      $data = [
        "resourceType" => "Medication",
        "meta" => [
          "profile" => [
            "https://fhir.kemkes.go.id/r4/StructureDefinition/Medication"
          ]
        ],
        "identifier" => [
          [
            "system" => "http://sys-ids.kemkes.go.id/medication/" . $this->organizationid,
            "use" => "official",
            "value" => $satu_sehat_mapping_obat['kode_brng']
          ]
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://sys-ids.kemkes.go.id/kfa",
              "code" => $satu_sehat_mapping_obat['kode_kfa'],
              "display" => $satu_sehat_mapping_obat['nama_kfa']
            ]
          ]
        ],
        "status" => "active",
        "form" => [
          "coding" => [
            [
              "system" => "http://terminology.kemkes.go.id/CodeSystem/medication-form",
              "code" => $satu_sehat_mapping_obat['kode_sediaan'],
              "display" => $satu_sehat_mapping_obat['nama_sediaan']
            ]
          ]
        ],
        "extension" => [
          [
            "url" => "https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType",
            "valueCodeableConcept" => [
              "coding" => [
                [
                  "system" => "http://terminology.kemkes.go.id/CodeSystem/medication-type",
                  "code" => "NC",
                  "display" => "Non-compound"
                ]
              ]
            ]
          ]
        ]
      ];

      $data = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

      $url = $this->fhirurl . '/Medication';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array(
          'Content-Type: application/json',
          'Authorization: Bearer ' . $this->getAccessToken(),
          'If-None-Exist: identifier=http://sys-ids.kemkes.go.id/medication/' . $this->organizationid . '|' . $satu_sehat_mapping_obat['kode_brng'],
        ),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data,
      ));

      $curl_err = '';
      $response = curl_exec($curl);
      if ($response === false) {
        $curl_err = curl_error($curl);
      }
      $http_code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
      $result = json_decode($response);

      $id_medication = (is_object($result) && isset($result->id)) ? $result->id : '';
      $pesan = 'Gagal mengirim mapping medication platform Satu Sehat!!';

      if ($id_medication) {
        $this->db('mlite_satu_sehat_mapping_obat')
          ->where('kode_brng', $kode_brng)
          ->save([
            'id_medication' => $id_medication
          ]);
        if ($http_code == 200) {
          $pesan = 'Sukses memperbarui ID mapping medication dari platform Satu Sehat (Duplicate Teratasi). ID: ' . $id_medication;
        } else {
          $pesan = 'Sukses mengirim mapping medication platform Satu Sehat. ID: ' . $id_medication;
        }
      } else {
        // Jika resource sudah ada di SATU SEHAT (duplicate), ambil kembali id_medication lama lewat pencarian identifier
        $duplicate = false;
        if (is_object($result) && isset($result->issue) && is_array($result->issue)) {
          foreach ($result->issue as $iss) {
            if (is_object($iss) && isset($iss->code) && strtolower($iss->code) === 'duplicate') {
              $duplicate = true;
              break;
            }
          }
        }
        if ($duplicate && $kode_brng !== '') {
          $old_id = $this->getMedResourceByIdentifier('Medication', [
            'http://sys-ids.kemkes.go.id/medication/' . $this->organizationid => $kode_brng,
          ]);
          if ($old_id !== '') {
            $this->db('mlite_satu_sehat_mapping_obat')
              ->where('kode_brng', $kode_brng)
              ->save([
                'id_medication' => $old_id
              ]);
            $id_medication = $old_id;
            $pesan = 'Sukses mengambil kembali ID mapping medication lama dari platform Satu Sehat (Duplicate Teratasi). ID: ' . $id_medication;
          }
        }
        if ($id_medication === '' || $pesan === 'Gagal mengirim mapping medication platform Satu Sehat!!') {
        // Kumpulkan detail kegagalan agar penyebabnya bisa diketahui
        $detail_gagal = ['HTTP ' . $http_code];
        if ($curl_err !== '') {
          $detail_gagal[] = 'curl: ' . $curl_err;
        }
        if (is_object($result)) {
          if (isset($result->issue) && is_array($result->issue)) {
            foreach ($result->issue as $iss) {
              $txt = '';
              if (is_object($iss)) {
                $txt = (isset($iss->severity) ? $iss->severity . ' ' : '') . (isset($iss->code) ? $iss->code . ': ' : '');
                if (isset($iss->diagnostics)) { $txt .= $iss->diagnostics; }
                if (isset($iss->details->text)) {
                  $txt .= (trim($txt) !== '' && substr($txt, -1) !== ' ' ? ' ' : '') . $iss->details->text;
                }
              }
              if (trim($txt) !== '') {
                $detail_gagal[] = trim($txt);
              }
            }
          } elseif (isset($result->error)) {
            $detail_gagal[] = is_string($result->error) ? $result->error : json_encode($result->error);
          }
        }
        $pesan = 'Gagal mengirim mapping medication platform Satu Sehat!! (' . implode('; ', $detail_gagal) . ')';
        }
      }

      curl_close($curl);
      $raw_body_mapping = ($response === false) ? '' : $response;
    }

    // Ringkasan hasil pengiriman per item
    if (in_array($tipe, ['request', 'dispense', 'statement'], true)) {
      $ringkasan = '(' . $sent_med . ' terkirim';
      if ($skipped_med > 0) { $ringkasan .= ', ' . $skipped_med . ' sudah pernah terkirim'; }
      if ($no_mapping_med > 0) { $ringkasan .= ', ' . $no_mapping_med . ' belum mapping KFA'; }
      if ($fail_med > 0) { $ringkasan .= ', ' . $fail_med . ' gagal'; }
      $ringkasan .= ')';
      $pesan = isset_or($pesan, '');
      $pesan = trim($pesan) === '' ? $ringkasan : trim($pesan) . ' ' . $ringkasan;
    }

    // Kumpulkan rincian per item dari tabel detail (status + token) untuk ditampilkan di modal
    $med_report = [];
    if (in_array($tipe, ['request', 'dispense', 'statement'], true)) {
      $detailColFinal = [
        'request' => 'id_medication_request',
        'dispense' => 'id_medication_dispense',
        'statement' => 'id_medication_statement',
      ][$tipe];
      $med_rows = [];
      try {
        $med_rows = $this->db('mlite_satu_sehat_med_response')
          ->where('no_rawat', $no_rawat)
          ->asc('kode_brng')
          ->toArray();
      } catch (Throwable $e) {}
      if (!is_array($med_rows)) { $med_rows = []; }
      foreach ($med_rows as $mr) {
        $id_item = isset_or($mr[$detailColFinal], '');
        if ($id_item !== '') {
          $status_item = 'sent';
        } elseif (isset_or($mr['status'], '') === 'no_mapping') {
          $status_item = 'no_mapping';
        } else {
          $status_item = 'pending';
        }
        $med_report[] = [
          'no_resep' => isset_or($mr['no_resep'], ''),
          'kode_brng' => isset_or($mr['kode_brng'], ''),
          'nama_obat' => isset_or($mr['nama_obat'], ''),
          'status' => $status_item,
          'id' => $id_item,
        ];
      }
      $response = json_encode([
        'pesan' => isset_or($pesan, ''),
        'ringkasan' => [
          'terkirim' => $sent_med,
          'sudah' => $skipped_med,
          'belum_mapping' => $no_mapping_med,
          'gagal' => $fail_med,
        ],
        'items' => $med_report,
        'responses' => $med_responses,
      ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } else {
      $json_out = ['pesan' => isset_or($pesan, '')];
      if (isset($raw_body_mapping) && $raw_body_mapping !== '') {
        $json_out['raw'] = $raw_body_mapping;
      }
      $response = json_encode($json_out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    if ($render) {
      echo $this->draw('medication.html', [
        'pesan' => isset_or($pesan, ''),
        'response' => isset_or($response, '')
      ]);
    } else {
      echo $response;
    }
    } catch (Throwable $e) {
      // Jangan biarkan satu item / satu kesalahan mematikan seluruh kiriman
      $raw = $e->getMessage();
      if (class_exists('\QueryWrapper') && is_callable(['\QueryWrapper', 'lastSqls'])) {
        try {
          $sqls = \QueryWrapper::lastSqls();
          if (is_array($sqls) && !empty($sqls)) {
            $raw .= ' | SQL: ' . implode(' ; ', array_slice($sqls, -3));
          }
        } catch (Throwable $e2) {}
      }
      $resp = json_encode([
        'pesan' => 'Sebagian item tidak terkirim. ' . $raw,
        'ringkasan' => [
          'terkirim' => $sent_med,
          'sudah' => $skipped_med,
          'belum_mapping' => $no_mapping_med,
          'gagal' => $fail_med,
        ],
        'items' => $med_report,
        'responses' => $med_responses,
        'error' => $raw,
      ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      if ($render) {
        echo $this->draw('medication.html', ['pesan' => 'Gagal mengirim sebagian: ' . $raw, 'response' => $resp]);
      } else {
        echo $resp;
      }
    }
    exit();
  }

  /**
   * Ambil hasil Lab PK yang sudah memiliki nilai pada detail_periksa_lab.
   *
   * Catatan: di modul Laboratorium (anySaveNilai), detail_periksa_lab memakai
   * tgl_periksa/jam milik waktu permintaan/order, sedangkan permintaan_lab.jam_hasil
   * diisi jam saat petugas mengetik nilai. Karena itu pencarian tidak boleh hanya
   * mengandalkan (tgl_hasil, jam_hasil), melainkan bertingkat:
   *   1) cocok (tgl_hasil, jam_hasil)
   *   2) cocok (tgl_permintaan, jam_permintaan)
   *   3) cocok (tgl_sampel, jam_sampel)
   *   4) cocok tanggal tgl_hasil / tgl_permintaan
   *   5) baris terbaru milik no_rawat (+ kd_jenis_prw) yang nilainya terisi.
   *
   * @return array|null ['nilai' => string, 'tgl_hasil' => string, 'jam_hasil' => string, 'row' => array]
   */
  private function _resolveDetailPeriksaLabHasil($no_rawat, $kd_jenis_prw = '', $permintaan_lab = [])
  {
    try {
      $q = $this->db('detail_periksa_lab')->where('no_rawat', $no_rawat);
      if ($kd_jenis_prw !== '' && $kd_jenis_prw !== null) {
        $q->where('kd_jenis_prw', $kd_jenis_prw);
      }
      $allRows = (array) $q->toArray();
    } catch (\Throwable $e) {
      return null;
    }

    $nonEmpty = [];
    foreach ($allRows as $r) {
      if (trim((string) isset_or($r['nilai'], '')) !== '') {
        $nonEmpty[] = $r;
      }
    }
    if (empty($nonEmpty)) {
      return null;
    }

    $pl = is_array($permintaan_lab) ? $permintaan_lab : [];
    $tglHasil = trim((string) isset_or($pl['tgl_hasil'], ''));
    $jamHasil = trim((string) isset_or($pl['jam_hasil'], ''));
    $tglPerm = trim((string) isset_or($pl['tgl_permintaan'], ''));
    $jamPerm = trim((string) isset_or($pl['jam_permintaan'], ''));
    $tglSamp = trim((string) isset_or($pl['tgl_sampel'], ''));
    $jamSamp = trim((string) isset_or($pl['jam_sampel'], ''));

    $validDate = function ($d) {
      return $d !== '' && $d !== '0000-00-00';
    };
    $validTime = function ($t) {
      return $t !== '' && $t !== '00:00:00';
    };

    $filterBy = function ($rows, $d, $t = '') {
      $out = [];
      foreach ($rows as $r) {
        $rd = trim((string) isset_or($r['tgl_periksa'], ''));
        $rt = trim((string) isset_or($r['jam'], ''));
        if ($rd === $d && ($t === '' || $rt === $t)) {
          $out[] = $r;
        }
      }
      return $out;
    };

    $matched = [];
    if ($validDate($tglHasil) && $validTime($jamHasil)) {
      $matched = $filterBy($nonEmpty, $tglHasil, $jamHasil);
    }
    if (empty($matched) && $validDate($tglPerm) && $validTime($jamPerm)) {
      $matched = $filterBy($nonEmpty, $tglPerm, $jamPerm);
    }
    if (empty($matched) && $validDate($tglSamp) && $validTime($jamSamp)) {
      $matched = $filterBy($nonEmpty, $tglSamp, $jamSamp);
    }
    if (empty($matched) && $validDate($tglHasil)) {
      $matched = $filterBy($nonEmpty, $tglHasil);
    }
    if (empty($matched) && $validDate($tglPerm)) {
      $matched = $filterBy($nonEmpty, $tglPerm);
    }
    if (empty($matched)) {
      // Ambil sesi terbaru (tgl_periksa + jam terbesar)
      usort($nonEmpty, function ($a, $b) {
        $ka = (string) isset_or($a['tgl_periksa'], '') . ' ' . (string) isset_or($a['jam'], '');
        $kb = (string) isset_or($b['tgl_periksa'], '') . ' ' . (string) isset_or($b['jam'], '');
        return strcmp($kb, $ka);
      });
      $latestDate = trim((string) isset_or($nonEmpty[0]['tgl_periksa'], ''));
      $latestTime = trim((string) isset_or($nonEmpty[0]['jam'], ''));
      $matched = $filterBy($nonEmpty, $latestDate, $latestTime);
      if (empty($matched)) {
        $matched = [$nonEmpty[0]];
      }
    }

    // Susun ringkasan nilai (mendukung 1 baris maupun panel multi-template)
    $parts = [];
    if (count($matched) === 1) {
      $parts[] = trim((string) $matched[0]['nilai']);
    } else {
      $tplMap = [];
      try {
        $tplIds = [];
        foreach ($matched as $mr) {
          if (!empty($mr['id_template'])) {
            $tplIds[] = $mr['id_template'];
          }
        }
        $tplIds = array_values(array_unique($tplIds));
        if (!empty($tplIds)) {
          foreach ((array) $this->db('template_laboratorium')->where('id_template', 'in', $tplIds)->toArray() as $tr) {
            $tplMap[$tr['id_template']] = trim((string) isset_or($tr['Pemeriksaan'], ''));
          }
        }
      } catch (\Throwable $e) {
      }
      foreach ($matched as $mr) {
        $val = trim((string) isset_or($mr['nilai'], ''));
        if ($val === '') {
          continue;
        }
        $lbl = isset($mr['id_template'], $tplMap[$mr['id_template']]) ? $tplMap[$mr['id_template']] : '';
        $parts[] = $lbl !== '' ? ($lbl . ': ' . $val) : $val;
      }
    }
    $nilaiSummary = trim(implode('; ', $parts));
    if (strlen($nilaiSummary) > 500) {
      $nilaiSummary = substr($nilaiSummary, 0, 497) . '...';
    }

    $resDate = $validDate($tglHasil)
      ? $tglHasil
      : ($validDate(trim((string) isset_or($matched[0]['tgl_periksa'], ''))) ? trim((string) $matched[0]['tgl_periksa']) : date('Y-m-d'));
    $resTime = ($validDate($tglHasil) && $validTime($jamHasil))
      ? $jamHasil
      : ($validTime(trim((string) isset_or($matched[0]['jam'], ''))) ? trim((string) $matched[0]['jam']) : '00:00:00');

    return [
      'nilai' => $nilaiSummary,
      'tgl_hasil' => $resDate,
      'jam_hasil' => $resTime,
      'row' => $matched[0],
    ];
  }

  public function getLaboratory(string $no_rawat = '', string $tipe = 'request', $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }

    // Temukan permintaan lab (pola disamakan dengan implementasi sebelumnya)
    $cek_permintaan_lab = $this->db('permintaan_lab')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    $no_rawat = revertNoRawat($no_rawat);
    $pesan = '';
    $response = '';
    $laboratory = '';

    $label_tipe = [
      'request'     => 'Laboratory request',
      'specimen'    => 'Laboratory specimen',
      'observation' => 'Laboratory observation',
      'diagnostic'  => 'Laboratory diagnostic report',
    ];
    $label = isset_or($label_tipe[$tipe], 'Laboratory');

    $row['permintaan_lab'] = $this->db('permintaan_lab')
      ->where('no_rawat', $no_rawat)
      ->oneArray();
    if (!is_array($row['permintaan_lab']) || !isset($row['permintaan_lab']['noorder'])) {
      echo json_encode(['error' => 'Data tidak lengkap untuk ' . $label, 'missing' => ['permintaan_lab.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      exit();
    }
    $noorder = $row['permintaan_lab']['noorder'];

    // Seluruh item pemeriksaan lab pada permintaan ini (bukan hanya satu)
    $list_pemeriksaan = $this->db('permintaan_pemeriksaan_lab')
      ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
      ->where('noorder', $noorder)
      ->asc('permintaan_pemeriksaan_lab.kd_jenis_prw')
      ->toArray();
    if (!is_array($list_pemeriksaan) || count($list_pemeriksaan) === 0) {
      echo json_encode(['error' => 'Data tidak lengkap untuk ' . $label, 'missing' => ['permintaan_pemeriksaan_lab.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      exit();
    }

    // Mapping LOINC per item (item tanpa mapping tidak menghalangi item lain)
    $map_mapping = [];
    foreach ($list_pemeriksaan as $periksa) {
      $kd_jenis_prw = $periksa['kd_jenis_prw'];
      $mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $kd_jenis_prw)->oneArray();
      if (!$mapping_lab || empty($mapping_lab['code'])) {
        $mapping_lab = [];
      }
      $map_mapping[$kd_jenis_prw] = $mapping_lab;
    }

    // Data pasien dan dokter
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      echo json_encode(['error' => 'Data tidak lengkap untuk ' . $label, 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      exit();
    }

    $token = $this->getAccessToken();
    if ($token === '') {
      echo json_encode(['error' => 'Gagal mendapatkan access token SATU SEHAT', 'missing' => ['token' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      exit();
    }

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'laboratorium'))->oneArray();

    // Seed: pastikan setiap item punya baris di tabel detail (termasuk yang belum di-mapping)
    foreach ($list_pemeriksaan as $periksa) {
      $kd_jenis_prw = $periksa['kd_jenis_prw'];
      $ada = $this->db('mlite_satu_sehat_lab_response')
        ->where('no_rawat', $no_rawat)
        ->where('noorder', $noorder)
        ->where('kd_jenis_prw', $kd_jenis_prw)
        ->oneArray();
      if (empty($ada)) {
        $status_awal = ($map_mapping[$kd_jenis_prw] && !empty($map_mapping[$kd_jenis_prw]['code'])) ? 'pending' : 'no_mapping';
        $this->db('mlite_satu_sehat_lab_response')->save([
          'no_rawat'     => $no_rawat,
          'noorder'      => $noorder,
          'kd_jenis_prw' => $kd_jenis_prw,
          'status'       => $status_awal,
        ]);
      }
    }

    $hasil = ['sukses' => [], 'gagal' => [], 'skip' => []];
    $responses_raw = [];

    if ($tipe == 'request') {

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_lab = $map_mapping[$kd_jenis_prw];

        if (empty($mapping_lab['code'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Mapping LOINC belum dikonfigurasi)';
          continue;
        }

        // Idempoten: sudah terkirim tidak dikirim ulang
        $detail = $this->db('mlite_satu_sehat_lab_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray();
        if (!empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest sudah terkirim: ' . $detail['id_service_request'] . ')';
          continue;
        }

        $laboratory = '
        {
          "resourceType": "ServiceRequest",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/servicerequest/' . $this->organizationid . '",
              "value": "' . $noorder . '-' . $kd_jenis_prw . '"
            }
          ],
          "status": "active",
          "intent": "order",
          "priority": "routine",
          "category": [
            {
              "coding": [
                {
                  "system": "http://snomed.info/sct",
                  "code": "108252007",
                  "display": "Laboratory procedure"
                }
              ]
            }
          ],
          "code": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['system'], 'http://loinc.org') . '",
                "code": "' . $mapping_lab['code'] . '",
                "display": "' . $mapping_lab['display'] . '"
              }
            ],
            "text": "' . $nm_perawatan . '"
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "encounter": {
            "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
          },
          "occurrenceDateTime": "' . $row['permintaan_lab']['tgl_permintaan'] . 'T' . $row['permintaan_lab']['jam_permintaan'] . $zonawaktu . '",
          "requester": {
            "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
            "display": "' . $nm_dokter . '"
          },
          "performer": [
            {
              "reference": "Organization/' . $mlite_satu_sehat_lokasi['id_organisasi_satusehat'] . '",
              "display": "' . $mlite_satu_sehat_lokasi['lokasi'] . '"
            }
          ],
          "reasonCode": [
            {
              "text": "' . $row['permintaan_lab']['diagnosa_klinis'] . '"
            }
          ]
        }
        ';

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/ServiceRequest', $laboratory, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          $this->simpanDetailLab($no_rawat, $noorder, $kd_jenis_prw, 'id_service_request', $decoded->id, $response_body, $detail);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => ServiceRequest/' . $decoded->id;
        } else {
          $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' ServiceRequest terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }
    if ($tipe == 'specimen') {

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_lab = $map_mapping[$kd_jenis_prw];

        if (empty($mapping_lab['code'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Mapping LOINC belum dikonfigurasi)';
          continue;
        }

        $detail = $this->db('mlite_satu_sehat_lab_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray();
        if (!empty($detail['id_specimen'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Specimen sudah terkirim: ' . $detail['id_specimen'] . ')';
          continue;
        }
        if (empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }

        $laboratory = '
        {
          "resourceType": "Specimen",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/specimen/' . $this->organizationid . '",
              "value": "' . $noorder . '-' . $kd_jenis_prw . '"
            }
          ],
          "status": "available",
          "type": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['sampel_system'], 'http://snomed.info/sct') . '",
                "code": "' . isset_or($mapping_lab['sampel_code'], '119364003') . '",
                "display": "' . isset_or($mapping_lab['sampel_display'], 'Serum specimen') . '"
              }
            ]
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "receivedTime": "' . $row['permintaan_lab']['tgl_permintaan'] . 'T' . $row['permintaan_lab']['jam_permintaan'] . $zonawaktu . '",
          "request": [
            {
              "reference": "ServiceRequest/' . $detail['id_service_request'] . '"
            }
          ]
        }
        ';

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/Specimen', $laboratory, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          $this->simpanDetailLab($no_rawat, $noorder, $kd_jenis_prw, 'id_specimen', $decoded->id, $response_body, $detail);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => Specimen/' . $decoded->id;
        } else {
          $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' Specimen terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }
    if ($tipe == 'observation') {

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_lab = $map_mapping[$kd_jenis_prw];

        if (empty($mapping_lab['code'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Mapping LOINC belum dikonfigurasi)';
          continue;
        }

        $detail = $this->db('mlite_satu_sehat_lab_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray();
        if (!empty($detail['id_observation'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Observation sudah terkirim: ' . $detail['id_observation'] . ')';
          continue;
        }
        if (empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }
        if (empty($detail['id_specimen'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Specimen belum terkirim. Kirim tipe specimen terlebih dahulu.)';
          continue;
        }

        $lab_hasil = $this->_resolveDetailPeriksaLabHasil($no_rawat, $kd_jenis_prw, $row['permintaan_lab']);

        // Guard: jangan kirim hasil lab kosong (belum diinput/belum divalidasi)
        if ($lab_hasil === null || trim((string) $lab_hasil['nilai']) === '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Hasil pemeriksaan belum diinput/divalidasi)';
          continue;
        }

        $tgl_hasil_use = $lab_hasil['tgl_hasil'];
        $jam_hasil_use = $lab_hasil['jam_hasil'];
        $nilai_lab_safe = str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', ' ', ' '], $lab_hasil['nilai']);

        $laboratory = '
        {
          "resourceType": "Observation",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/observation/' . $this->organizationid . '",
              "value": "' . $noorder . '-' . $kd_jenis_prw . '"
            }
          ],
          "status": "final",
          "category": [
            {
              "coding": [
                {
                  "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                  "code": "laboratory",
                  "display": "Laboratory"
                }
              ]
            }
          ],
          "code": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['system'], 'http://loinc.org') . '",
                "code": "' . $mapping_lab['code'] . '",
                "display": "' . $mapping_lab['display'] . '"
              }
            ]
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "performer": [
            {
              "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
              "display": "' . $nm_dokter . '"
            }
          ],
          "encounter": {
            "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '",
            "display": "Hasil Pemeriksaan Lab ' . $nm_perawatan . ' dengan No.Rawat ' . $no_rawat . ', Atas Nama Pasien ' . $nm_pasien . ', Nomor RM ' . $no_rkm_medis . ', Pada Tanggal ' . $tgl_hasil_use . ' jam ' . $jam_hasil_use . '"
          },
          "specimen": {
            "reference": "Specimen/' . $detail['id_specimen'] . '"
          },
          "effectiveDateTime": "' . $tgl_hasil_use . 'T' . $jam_hasil_use . $zonawaktu . '",
          "issued": "' . $tgl_hasil_use . 'T' . $jam_hasil_use . $zonawaktu . '",
          "valueString": "Hasil Lab ' . $nm_perawatan . ' dengan Nilai ' . $nilai_lab_safe . ' pada Tanggal ' . $tgl_hasil_use . ' jam ' . $jam_hasil_use . '"
        }
        ';

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/Observation', $laboratory, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          $this->simpanDetailLab($no_rawat, $noorder, $kd_jenis_prw, 'id_observation', $decoded->id, $response_body, $detail);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => Observation/' . $decoded->id;
        } else {
          $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' Observation terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }
    if ($tipe == 'diagnostic') {

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_lab = $map_mapping[$kd_jenis_prw];

        if (empty($mapping_lab['code'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Mapping LOINC belum dikonfigurasi)';
          continue;
        }

        $detail = $this->db('mlite_satu_sehat_lab_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray();
        if (!empty($detail['id_diagnostic'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (DiagnosticReport sudah terkirim: ' . $detail['id_diagnostic'] . ')';
          continue;
        }
        if (empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }
        if (empty($detail['id_specimen'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Specimen belum terkirim. Kirim tipe specimen terlebih dahulu.)';
          continue;
        }
        if (empty($detail['id_observation'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Observation belum terkirim. Kirim tipe observation terlebih dahulu.)';
          continue;
        }

        $lab_hasil = $this->_resolveDetailPeriksaLabHasil($no_rawat, $kd_jenis_prw, $row['permintaan_lab']);

        // Guard: jangan kirim diagnostic report lab bila hasil belum ada
        if ($lab_hasil === null || trim((string) $lab_hasil['nilai']) === '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Hasil pemeriksaan belum diinput/divalidasi)';
          continue;
        }

        $tgl_hasil_use = $lab_hasil['tgl_hasil'];
        $jam_hasil_use = $lab_hasil['jam_hasil'];
        $nilai_lab_safe = str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', ' ', ' '], $lab_hasil['nilai']);

        $laboratory = '
        {
          "resourceType": "DiagnosticReport",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/diagnostic/' . $this->organizationid . '/lab",
              "use": "official",
              "value": "' . $noorder . '-' . $kd_jenis_prw . '"
            }
          ],
          "status": "final",
          "category": [
            {
              "coding": [
                {
                  "system": "http://terminology.hl7.org/CodeSystem/v2-0074",
                  "code": "LAB",
                  "display": "Laboratory"
                }
              ]
            }
          ],
          "code": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['system'], 'http://loinc.org') . '",
                "code": "' . $mapping_lab['code'] . '",
                "display": "' . $mapping_lab['display'] . '"
              }
            ]
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "encounter": {
            "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
          },
          "effectiveDateTime": "' . $tgl_hasil_use . 'T' . $jam_hasil_use . $zonawaktu . '",
          "issued": "' . $tgl_hasil_use . 'T' . $jam_hasil_use . $zonawaktu . '",
          "performer": [
            {
              "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
              "display": "' . $nm_dokter . '"
            }
          ],
          "specimen": [
            {
              "reference": "Specimen/' . $detail['id_specimen'] . '"
            }
          ],
          "result": [
            {
              "reference": "Observation/' . $detail['id_observation'] . '"
            }
          ],
          "basedOn": [
            {
              "reference": "ServiceRequest/' . $detail['id_service_request'] . '"
            }
          ],
          "conclusion": "Hasil pemeriksaan ' . $nm_perawatan . ' (LOINC ' . $mapping_lab['code'] . '): ' . $nilai_lab_safe . '"
        }
        ';

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/DiagnosticReport', $laboratory, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          $this->simpanDetailLab($no_rawat, $noorder, $kd_jenis_prw, 'id_diagnostic', $decoded->id, $response_body, $detail);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => DiagnosticReport/' . $decoded->id;
        } else {
          $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' DiagnosticReport terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }

    $response = json_encode([
      'tipe'      => $tipe,
      'pesan'     => $pesan,
      'responses' => $responses_raw,
      'detail'    => $hasil,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    if ($render) {
      echo $this->draw('laboratory.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  private function postSatuSehat(string $url, string $payload, string $token)
  {
    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $url,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $token),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $payload,
    ));

    $body = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);
    return array($code, is_string($body) ? $body : '');
  }

  private function findImagingStudyIdByAccession($noorder, $token)
  {
    if ($noorder == '' || $token == '') {
      return '';
    }

    $sys = 'http://sys-ids.kemkes.go.id/acsn/' . $this->organizationid;
    $url = $this->fhirurl . '/ImagingStudy?identifier=' . urlencode($sys . '|' . $noorder);

    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $url,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $token),
    ));
    $body = curl_exec($curl);
    curl_close($curl);

    $json = json_decode($body);
    if ($json !== null && isset($json->entry[0]->resource->id)) {
      return $json->entry[0]->resource->id;
    }
    return '';
  }

  private function simpanDetailLab($no_rawat, $noorder, $kd_jenis_prw, $kolom, $id, $response_body, $detail = [])
  {
    $data = [
      $kolom         => $id,
      'raw_response' => $response_body,
      'tgl_kirim'    => date('Y-m-d H:i:s'),
    ];

    $all = [
      'id_service_request' => $kolom == 'id_service_request' ? $id : isset_or($detail['id_service_request'], ''),
      'id_specimen'        => $kolom == 'id_specimen' ? $id : isset_or($detail['id_specimen'], ''),
      'id_observation'     => $kolom == 'id_observation' ? $id : isset_or($detail['id_observation'], ''),
      'id_diagnostic'      => $kolom == 'id_diagnostic' ? $id : isset_or($detail['id_diagnostic'], ''),
    ];
    if ($all['id_service_request'] !== '' && $all['id_specimen'] !== '' && $all['id_observation'] !== '' && $all['id_diagnostic'] !== '') {
      $data['status'] = 'sent';
    } else {
      $data['status'] = 'partial';
    }

    if (!empty($detail)) {
      $this->db('mlite_satu_sehat_lab_response')
        ->where('no_rawat', $no_rawat)
        ->where('noorder', $noorder)
        ->where('kd_jenis_prw', $kd_jenis_prw)
        ->save($data);
    } else {
      $this->db('mlite_satu_sehat_lab_response')->save(array_merge([
        'no_rawat'     => $no_rawat,
        'noorder'      => $noorder,
        'kd_jenis_prw' => $kd_jenis_prw,
      ], $data));
    }
  }

  private function simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, $kolom, $id, $response_body, $detail = [])
  {
    $data = [
      $kolom         => $id,
      'raw_response' => $response_body,
      'tgl_kirim'    => date('Y-m-d H:i:s'),
    ];

    $all = [
      'id_service_request' => $kolom == 'id_service_request' ? $id : isset_or($detail['id_service_request'], ''),
      'id_specimen'        => $kolom == 'id_specimen' ? $id : isset_or($detail['id_specimen'], ''),
      'id_observation'     => $kolom == 'id_observation' ? $id : isset_or($detail['id_observation'], ''),
      'id_diagnostic'      => $kolom == 'id_diagnostic' ? $id : isset_or($detail['id_diagnostic'], ''),
    ];
    // Specimen bersifat opsional pada pemeriksaan radiologi, sehingga status "sent"
    // tidak mewajibkannya (cukup ServiceRequest + Observation + DiagnosticReport).
    if ($all['id_service_request'] !== '' && $all['id_observation'] !== '' && $all['id_diagnostic'] !== '') {
      $data['status'] = 'sent';
    } else {
      $data['status'] = 'partial';
    }

    if (!empty($detail)) {
      $this->db('mlite_satu_sehat_rad_response')
        ->where('no_rawat', $no_rawat)
        ->where('noorder', $noorder)
        ->where('kd_jenis_prw', $kd_jenis_prw)
        ->save($data);
    } else {
      $this->db('mlite_satu_sehat_rad_response')->save(array_merge([
        'no_rawat'     => $no_rawat,
        'noorder'      => $noorder,
        'kd_jenis_prw' => $kd_jenis_prw,
      ], $data));
    }
  }

  /**
   * Ambil bagian "Kesan" dari teks expertise radiologi. Format expertise yang
   * dipakai modul Radiologi: "Teman Sejawat,\n<View>\n<temuan>\n\nKesan :\n<kesan>".
   * Bila tidak ada baris "Kesan :", kembalikan seluruh teks sebagai kesimpulan.
   */
  private function extractRadConclusion($text)
  {
    $normalized = str_replace(["\r\n", "\r"], "\n", trim((string) $text));
    if ($normalized === '') {
      return '';
    }
    $parts = preg_split('/^\s*Kesan\s*:?\s*$/im', $normalized, 2);
    if (is_array($parts) && count($parts) > 1) {
      $kesan = trim($parts[1]);
      if ($kesan !== '') {
        return $kesan;
      }
    }
    return $normalized;
  }

  /**
   * Pilih sesi hasil radiologi untuk sebuah kd_jenis_prw pada order tertentu.
   * - Single order: pakai sesi terbaru yang punya hasil (fallback di pemanggil).
   * - Multi-order: pilih sesi terdekat setelah tgl permintaan order dan belum
   *   dipakai order lain, agar hasil tidak tertukar/duplikat antar order.
   * Mengembalikan array [teks_hasil, sess_key]; ['', ''] bila tidak ada.
   */
  private function pickRadResultForOrder($hasil_map, $sessions, $order_row, $multi_order, &$used)
  {
    if (!$multi_order) {
      foreach ((array) $sessions as $ps) {
        $k = $ps['tgl_periksa'] . '|' . $ps['jam'];
        if (isset($hasil_map[$k])) {
          return [$hasil_map[$k], $k];
        }
      }
      return ['', ''];
    }

    $req_ts = strtotime(isset_or($order_row['tgl_permintaan'], '1970-01-01') . ' ' . isset_or($order_row['jam_permintaan'], '00:00:00'));
    if ($req_ts === false) {
      $req_ts = 0;
    }
    $current_order = (string) isset_or($order_row['noorder'], '');
    $best_key = '';
    $best_score = null;
    foreach ((array) $sessions as $ps) {
      $k = $ps['tgl_periksa'] . '|' . $ps['jam'];
      if (!isset($hasil_map[$k])) {
        continue;
      }
      // Boleh dipakai ulang oleh order yang sama (beberapa item dalam satu sesi),
      // tetapi tidak boleh dipakai order lain.
      if (isset($used[$k]) && $used[$k] !== $current_order) {
        continue;
      }
      $ts = strtotime($ps['tgl_periksa'] . ' ' . $ps['jam']);
      if ($ts === false) {
        continue;
      }
      $score = ($ts >= $req_ts) ? ($ts - $req_ts) : (1000000000000000 + ($req_ts - $ts));
      if ($best_score === null || $score < $best_score) {
        $best_score = $score;
        $best_key = $k;
      }
    }
    if ($best_key === '') {
      return ['', ''];
    }
    $used[$best_key] = $current_order;
    return [$hasil_map[$best_key], $best_key];
  }

  private function recoverRadDuplicate($resourceType, $identifierValue, $token, $decoded = null)
  {
    // Hanya jalankan recovery jika server menandai resource sebagai duplikat
    if (is_object($decoded) && isset($decoded->issue) && is_array($decoded->issue)) {
      $dup = false;
      foreach ($decoded->issue as $iss) {
        $text = isset($iss->details->text) ? $iss->details->text : '';
        if (isset($iss->code) && strtolower($iss->code) === 'duplicate') {
          $dup = true;
          break;
        }
        if (stripos($text, 'duplicate') !== false || stripos($text, 'already exist') !== false) {
          $dup = true;
          break;
        }
      }
      if (!$dup) {
        return '';
      }
    } else {
      return '';
    }

    if ($identifierValue == '') {
      return '';
    }

    // System identifier sesuai resource type (identifier tiap resource beda system)
    $identifierSys = [
      'ServiceRequest'    => 'http://sys-ids.kemkes.go.id/acsn/' . $this->organizationid,
      'ImagingStudy'      => 'http://sys-ids.kemkes.go.id/acsn/' . $this->organizationid,
      'Specimen'          => 'http://sys-ids.kemkes.go.id/specimen/' . $this->organizationid,
      'Observation'       => 'http://sys-ids.kemkes.go.id/observation/' . $this->organizationid,
      'DiagnosticReport'  => 'http://sys-ids.kemkes.go.id/diagnostic/' . $this->organizationid . '/rad',
    ];
    $sys = isset($identifierSys[$resourceType]) ? $identifierSys[$resourceType] : 'http://sys-ids.kemkes.go.id/acsn/' . $this->organizationid;

    // Cari resource yang sudah terkirim berdasarkan identifier
    $url = $this->fhirurl . '/' . $resourceType . '?identifier=' . urlencode($sys . '|' . $identifierValue);

    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $url,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $token),
    ));
    $body = curl_exec($curl);
    curl_close($curl);

    $json = json_decode($body);
    if (is_object($json) && isset($json->entry) && is_array($json->entry) && isset($json->entry[0]->resource) && isset($json->entry[0]->resource->id)) {
      return $json->entry[0]->resource->id;
    }
    return '';
  }

  private function toSatusehatUtc($tanggal, $jam, $zonawaktu = '+07:00')
  {
    if ($tanggal == '' || $tanggal === null || $jam == '') {
      return '';
    }
    $jam = trim($jam);
    if (strlen($jam) == 5) {
      $jam .= ':00';
    }
    try {
      $dt = new \DateTime($tanggal . 'T' . $jam . $zonawaktu);
      $dt->setTimezone(new \DateTimeZone('UTC'));
      return $dt->format('Y-m-d\TH:i:s') . '+00:00';
    } catch (\Exception $e) {
      return $tanggal . 'T' . $jam . '+00:00';
    }
  }

  public function getRadiology($no_rawat = '', $tipe = '', $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $pesan = '';
    $response = '';

    try {

    // ==== TIPE ALL — Eksekusi rantai pengiriman komprehensif SATUSEHAT ====
    if ($tipe == 'all') {
      $results_all = [];
      // 1. ServiceRequest (Mandatory dasar)
      $results_all['request'] = $this->getRadiology($no_rawat, 'request', 'silent');
      
      // 2. Observation (Hasil pemeriksaan klinis jika sudah diinput dokter)
      $results_all['observation'] = $this->getRadiology($no_rawat, 'observation', 'silent');

      // 3. ImagingStudy (Citra PACS jika tersedia; jika tidak ada, auto-skip tanpa memblokir alur)
      $results_all['image'] = $this->getRadiology($no_rawat, 'image', 'silent');

      // 4. DiagnosticReport (Laporan diagnostik klinis dokter)
      $results_all['diagnostic'] = $this->getRadiology($no_rawat, 'diagnostic', 'silent');

      $req_ok = count($results_all['request']['detail']['sukses'] ?? []);
      $obs_ok = count($results_all['observation']['detail']['sukses'] ?? []);
      $img_ok = count($results_all['image']['detail']['sukses'] ?? []);
      $diag_ok = count($results_all['diagnostic']['detail']['sukses'] ?? []);

      $pesan = "Proses pengiriman SATUSEHAT selesai. ServiceRequest: {$req_ok} sukses; Observation: {$obs_ok} sukses; ImagingStudy: {$img_ok} sukses; DiagnosticReport: {$diag_ok} sukses.";

      $response = json_encode([
        'tipe' => 'all',
        'pesan' => $pesan,
        'summary' => $results_all
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

      if ($render === 'silent' || $render === 'return') {
        return [
          'tipe' => 'all',
          'pesan' => $pesan,
          'summary' => $results_all
        ];
      }
      if ($render === true) {
        echo $this->draw('radiology.html', ['pesan' => $pesan, 'response' => $response]);
        exit();
      } else {
        echo $response;
        exit();
      }
    }

    // ==== TIPE IMAGE — sekali per pasien (alur PACS) ====
    if ($tipe == 'image') {

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_radiologi']) || !isset($row['permintaan_radiologi']['noorder'])) {
        $errArr = ['error' => 'Data tidak lengkap untuk Radiology image', 'missing' => ['permintaan_radiologi.noorder' => 'missing']];
        if ($render === 'silent' || $render === 'return') {
          return ['tipe' => 'image', 'error' => true, 'pesan' => 'Permintaan radiologi tidak ditemukan', 'detail' => ['sukses' => [], 'gagal' => ['Noorder tidak ditemukan'], 'skip' => []]];
        }
        $errResp = json_encode($errArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render === true) {
          echo '<pre>' . $errResp . '</pre>';
          exit();
        } else {
          echo $errResp;
          exit();
        }
      }
      $noorder = $row['permintaan_radiologi']['noorder'];

      if ($this->settings->get('satu_sehat.imaging') == 'mini_pacs') {

        // Cari study Mini PACS berdasarkan no_rawat
        $pacs_study = $this->db('mlite_mini_pacs_study')
          ->where('no_rawat', $no_rawat)
          ->oneArray();

        // Auto-reconcile jika belum tertaut tapi ada foto PACS dengan noorder atau No RM yang cocok
        if (!$pacs_study) {
          $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
          $pacs_cand = $this->db('mlite_mini_pacs_study')->where('noorder', $noorder)->oneArray();
          if (!$pacs_cand && !empty($no_rkm_medis)) {
            $pacs_cand = $this->db('mlite_mini_pacs_study')
              ->where('patient_id', $no_rkm_medis)
              ->where('link_status', 'unlinked')
              ->desc('study_date')
              ->oneArray();
          }
          if ($pacs_cand) {
            $this->db('mlite_mini_pacs_study')->where('id', $pacs_cand['id'])->save([
              'no_rawat' => $no_rawat,
              'noorder' => $noorder,
              'link_status' => 'linked'
            ]);
            $pacs_study = $this->db('mlite_mini_pacs_study')->where('id', $pacs_cand['id'])->oneArray();
          }
        }

        if (!$pacs_study) {
          $response = json_encode([
            'status' => 'pending_image',
            'error' => 'Data study Mini PACS tidak ditemukan',
            'message' => 'Foto PACS belum tersedia atau belum tertaut. Pengiriman ImagingStudy dilewati, DiagnosticReport tetap dapat dikirim.',
            'missing' => ['mlite_mini_pacs_study.no_rawat' => $no_rawat]
          ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
          $pesan = 'Foto PACS belum ditemukan untuk no_rawat ' . $no_rawat . '. Laporan diagnostik tetap dapat diproses.';
        } else {
          // Panggil SatusehatDicomClient langsung — hindari nested HTTP (504)
          try {
            require_once __DIR__ . '/../mini_pacs/SatusehatDicomClient.php';

            $config = [
              'base_url' => 'https://api-satusehat.kemkes.go.id',
              'client_key' => $this->core->getSettings('satu_sehat', 'clientid'),
              'secret_key' => $this->core->getSettings('satu_sehat', 'secretkey'),
              'organization_id' => $this->core->getSettings('satu_sehat', 'organizationid'),
            ];
            $client = new \Plugins\Mini_Pacs\SatusehatDicomClient($config);

            // Ambil semua series & instance dari studi
            $allSeries = $this->db('mlite_mini_pacs_series')
              ->where('study_id', $pacs_study['id'])
              ->toArray();

            if (!$allSeries) {
              throw new \Exception('Series Mini PACS tidak ditemukan untuk study_id ' . $pacs_study['id']);
            }

            // Upload DICOM semua instance & susun daftar series (multi image)
            $seriesData = [];
            $totalInstances = 0;
            $uploadCount = 0;
            $duplicateCount = 0;
            $upload = [];

            foreach ($allSeries as $serIdx => $pacs_series) {
              $allInstances = $this->db('mlite_mini_pacs_instance')
                ->where('series_id', $pacs_series['id'])
                ->toArray();

              if (!$allInstances) {
                continue;
              }

              $instancesData = [];
              foreach ($allInstances as $insIdx => $pacs_instance) {
                // 1. Upload DICOM per instance (idempotent bila sudah pernah dikirim)
                $upload = $client->uploadDicom($pacs_instance['file_path']);
                $uploadCount++;
                if (isset($upload['status']) && $upload['status'] === 'duplicate') {
                  $duplicateCount++;
                }

                // SOP Class per instance dari metadata DICOM (fallback default)
                $sop_instance = '1.2.840.10008.5.1.4.1.1.77.1.5.1';
                try {
                  $meta_sop = $this->db('mlite_mini_pacs_instance_metadata')
                    ->where('instance_id', $pacs_instance['id'])
                    ->where('tag', '0008,0016')
                    ->oneArray();
                  if (is_array($meta_sop) && !empty($meta_sop['value'])) {
                    $sop_instance = str_replace('urn:oid:', '', trim($meta_sop['value']));
                  }
                } catch (Throwable $e) {
                  $sop_instance = '1.2.840.10008.5.1.4.1.1.77.1.5.1';
                }

                $instancesData[] = [
                  'uid' => $pacs_instance['sop_instance_uid'] ?? '',
                  'number' => $insIdx + 1,
                  'sopClass' => $sop_instance,
                ];
                $totalInstances++;
              }

              $seriesData[] = [
                'uid' => $pacs_series['series_instance_uid'] ?? '',
                'number' => $serIdx + 1,
                'instances' => $instancesData,
              ];
            }

            if ($totalInstances == 0) {
              throw new \Exception('Tidak ada file DICOM yang bisa dikirim pada studi');
            }

            $isDuplicate = ($uploadCount > 0 && $duplicateCount === $uploadCount);

            // 2. Data penunjang
            $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->oneArray();

            $permintaan_radiologi = $this->db('permintaan_radiologi')
              ->where('no_rawat', $no_rawat)
              ->oneArray();

            $pasien = $this->db('reg_periksa')
              ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
              ->where('reg_periksa.no_rawat', $no_rawat)
              ->oneArray();

            $no_ktp_pasien = $pasien['no_ktp'] ?? '';

            // Ambil patient IHS ID
            $__patientResp = $this->getPatient($no_ktp_pasien);
            $__patientJson = json_decode($__patientResp);
            $id_pasien = '';
            if (
              is_object($__patientJson) &&
              isset($__patientJson->entry[0]->resource->id)
            ) {
              $id_pasien = $__patientJson->entry[0]->resource->id;
            }

            // Modality & SOP Class dinamis dari data Mini PACS
            $modality = strtoupper(trim($pacs_study['modality'] ?? ''));
            if ($modality == '' || $modality == 'UNKNOWN') {
              $modality = 'CR';
            }

            // 3. Kirim ImagingStudy ke FHIR (semua series & instance sekaligus)
            //
            // basedOn (ServiceRequest) WAJIB pada ImagingStudy: kumpulkan SEMUA
            // ServiceRequest yang sudah terkirim untuk noorder ini (multi-item).
            $srIds = [];
            try {
              $srRowList = $this->db('mlite_satu_sehat_rad_response')
                ->where('no_rawat', $no_rawat)
                ->where('noorder', $noorder)
                ->toArray();
              foreach ($srRowList as $srRow) {
                if (!empty($srRow['id_service_request'])) {
                  $srIds[] = $srRow['id_service_request'];
                }
              }
            } catch (Throwable $e) {
              $srIds = [];
            }
            if (empty($srIds) && !empty($mlite_satu_sehat_response['id_rad_request'])) {
              $srIds = [$mlite_satu_sehat_response['id_rad_request']];
            }

            // Jika ServiceRequest belum ada, kirim ServiceRequest terlebih dahulu secara otomatis
            if (empty($srIds)) {
              try {
                $this->getRadiology($no_rawat, 'request', 'silent');
                $srRowList = $this->db('mlite_satu_sehat_rad_response')
                  ->where('no_rawat', $no_rawat)
                  ->where('noorder', $noorder)
                  ->toArray();
                foreach ($srRowList as $srRow) {
                  if (!empty($srRow['id_service_request'])) {
                    $srIds[] = $srRow['id_service_request'];
                  }
                }
              } catch (Throwable $e) {}
              if (empty($srIds)) {
                $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
                if (!empty($mlite_satu_sehat_response['id_rad_request'])) {
                  $srIds = [$mlite_satu_sehat_response['id_rad_request']];
                }
              }
            }

            // started = waktu mulai studi sesungguhnya dari DICOM (StudyDate+StudyTime
            // tersimpan di mlite_mini_pacs_study.study_date), dikonversi ke UTC.
            $studyStarted = '';
            if (!empty($pacs_study['study_date'])) {
              $studyStarted = $this->toSatusehatUtc(
                substr($pacs_study['study_date'], 0, 10),
                substr($pacs_study['study_date'], 11, 8),
                $zonawaktu
              );
            }

            $fhirResult = $client->sendImagingStudy([
              'patientId' => $id_pasien,
              'encounterId' => $mlite_satu_sehat_response['id_encounter'] ?? '',
              'serviceRequestId' => $srIds,
              'studyStarted' => $studyStarted,
              'noRawat' => $no_rawat,
              'noOrder' => $permintaan_radiologi['noorder'] ?? ($pacs_study['noorder'] ?? ''),
              'studyUID' => $pacs_study['study_instance_uid'] ?? '',
              'modality' => $modality,
              'series' => $seriesData,
            ]);

            $fhirString = $fhirResult['response'];
            $fhirArr = json_decode($fhirString, true);
            $fhirPayloadArr = json_decode($fhirResult['payload'] ?? '{}', true);

            $response = json_encode([
              'status' => $isDuplicate ? 'duplicate' : 'success',
              'message' => $isDuplicate ? 'DICOM sudah ada di Satu Sehat (Duplicate).' : 'Berhasil kirim ke Satu Sehat',
              'dicom_raw' => $upload['raw'] ?? '',
              'fhir_payload' => $fhirPayloadArr ?: ($fhirResult['payload'] ?? ''),
              'fhir_raw' => $fhirArr ?: $fhirString,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            $id_imaging_study = isset_or(json_decode($response)->fhir_raw->id, '');

            // Jika FHIR membalas duplikat (ImagingStudy sudah ada), ambil ID dari data yang sudah terkirim
            if ($id_imaging_study == '') {
              $token = $this->getAccessToken();
              $rec_study = $this->recoverRadDuplicate('ImagingStudy', $permintaan_radiologi['noorder'] ?? '', $token, json_decode($fhirString));
              if ($rec_study != '') {
                $id_imaging_study = $rec_study;
              }
            }

            $pesan = $isDuplicate
              ? 'DICOM sudah ada di Satu Sehat (Duplicate) — Mini PACS' . ($id_imaging_study != '' ? ' — ID ImagingStudy: ' . $id_imaging_study : '')
              : 'Sukses mengirim image ke Satu Sehat via Mini PACS!! — ID ImagingStudy: ' . $id_imaging_study;

            // 4. Simpan ID ImagingStudy ke database (tabel agregat, tabel detail, dan tabel PACS)
            if (!empty($id_imaging_study)) {
              $this->db('mlite_satu_sehat_response')
                ->where('no_rawat', $no_rawat)
                ->save([
                  'id_imaging_study' => $id_imaging_study
                ]);
              try {
                $this->db('mlite_satu_sehat_rad_response')
                  ->where('no_rawat', $no_rawat)
                  ->where('noorder', $noorder)
                  ->save(['id_imaging_study' => $id_imaging_study]);
              } catch (Throwable $e) {}
              try {
                $this->db('mlite_mini_pacs_study')
                  ->where('id', $pacs_study['id'])
                  ->save([
                    'satusehat_study_id' => $id_imaging_study,
                    'satusehat_status' => 'sent',
                    'satusehat_message' => 'Sukses mengirim image ke SATUSEHAT (ID: ' . $id_imaging_study . ')'
                  ]);
              } catch (Throwable $e) {}
            }

          } catch (\Exception $e) {
            $response = json_encode(['error' => $e->getMessage()], JSON_PRETTY_PRINT);
            $pesan = 'Gagal mengirim image ke Satu Sehat via Mini PACS: ' . $e->getMessage();
          }
        }

      } else {

        // Alur Orthanc (default)
        $accessionNumber = $this->getStudiIdByNoOrder($noorder);
        if (!$accessionNumber) {
          $errMsg = 'Tidak ada data image studi untuk accession number ' . $noorder;
          $errResp = json_encode(['error' => $errMsg, 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
          if ($render === 'silent' || $render === 'return') {
            return [
              'tipe' => 'image',
              'pesan' => $errMsg,
              'detail' => ['sukses' => [], 'gagal' => [$errMsg], 'skip' => []],
              'response' => $errResp
            ];
          }
          if ($render === true) {
            echo '<pre>' . $errResp . '</pre>';
            exit();
          } else {
            echo $errResp;
            exit();
          }
        }

        $orthanc_server = $this->settings->get('orthanc.server');
        // $orthanc_server = 'http://172.18.0.7:8042';
        $orthanc_user = $this->settings->get('orthanc.username');
        $orthanc_password = $this->settings->get('orthanc.password');

        $curl = curl_init();

        curl_setopt_array($curl, [
          CURLOPT_URL => $orthanc_server . '/modalities/DCMROUTER/store',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_TIMEOUT => 30,
          CURLOPT_CUSTOMREQUEST => 'POST',

          // Orthanc REST API butuh BASIC AUTH
          CURLOPT_USERPWD => $orthanc_user . ':' . $orthanc_password,

          // UUID instance Orthanc (plain text, BUKAN JSON)
          CURLOPT_POSTFIELDS => $accessionNumber,

          CURLOPT_HTTPHEADER => [
            'Content-Type: text/plain'
          ],
        ]);

        $response = curl_exec($curl);

        curl_close($curl);

      }
      if ($render === 'silent' || $render === 'return') {
        return [
          'tipe' => 'image',
          'pesan' => $pesan,
          'detail' => $hasil ?? ['sukses' => !empty($id_imaging_study) ? [$id_imaging_study] : [], 'gagal' => [], 'skip' => empty($id_imaging_study) ? [$pesan] : []],
          'response' => $response
        ];
      }
      if ($render === true) {
        echo $this->draw('radiology.html', ['pesan' => $pesan, 'response' => $response]);
        exit();
      } else {
        echo $response;
        exit();
      }
    }

    // ==== TIPE request / specimen / observation / diagnostic — untuk SEMUA order ====
    $permintaan_orders = $this->db('permintaan_radiologi')
      ->where('no_rawat', $no_rawat)
      ->toArray();
    if (!is_array($permintaan_orders) || empty($permintaan_orders)) {
      $errArr = ['error' => 'Data tidak lengkap untuk Radiology ' . $tipe, 'missing' => ['permintaan_radiologi.noorder' => 'missing']];
      if ($render === 'silent' || $render === 'return') {
        return ['tipe' => $tipe, 'error' => true, 'pesan' => 'Permintaan radiologi tidak ditemukan', 'detail' => ['sukses' => [], 'gagal' => ['Noorder tidak ditemukan'], 'skip' => []]];
      }
      $errResp = json_encode($errArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render === true) {
        echo '<pre>' . $errResp . '</pre>';
        exit();
      } else {
        echo $errResp;
        exit();
      }
    }
    // Multi-order: tiap order (noorder) diproses terpisah. Detail disimpan per
    // no_rawat+noorder+kd_jenis_prw sehingga antar order tidak saling menimpa.
    $multi_order = count($permintaan_orders) > 1;

    // Mapping per kd_jenis_prw
    $list_mapping = $this->db('mlite_satu_sehat_mapping_rad')->toArray();
    $map_mapping = [];
    foreach ($list_mapping as $mapping_row) {
      if (!empty($mapping_row['kd_jenis_prw'])) {
        $map_mapping[$mapping_row['kd_jenis_prw']] = $mapping_row;
      }
    }

    // Data pasien dan dokter
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    // Dokter radiologi (PJ / pembaca expertise) untuk performer Observation & DiagnosticReport.
    // ServiceRequest.requester tetap dokter kunjungan/perujuk ($kd_dokter / $id_dokter).
    $kd_dokter_rad = trim((string) $this->settings->get('settings.pj_radiologi'));
    if ($kd_dokter_rad === '') {
      $periksaRadRow = $this->db('periksa_radiologi')
        ->select('kd_dokter')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      $kd_dokter_rad = trim((string) isset_or($periksaRadRow['kd_dokter'], ''));
    }
    $nm_dokter_rad = $kd_dokter_rad !== ''
      ? trim((string) $this->core->getPegawaiInfo('nama', $kd_dokter_rad))
      : '';
    if ($nm_dokter_rad === '' && $kd_dokter_rad !== '') {
      $dokterRadRow = $this->db('dokter')
        ->select('nm_dokter')
        ->where('kd_dokter', $kd_dokter_rad)
        ->oneArray();
      $nm_dokter_rad = trim((string) isset_or($dokterRadRow['nm_dokter'], ''));
    }
    $id_dokter_rad = $kd_dokter_rad !== ''
      ? $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter_rad)
        ->oneArray()
      : [];
    $practitioner_id_rad = trim((string) isset_or($id_dokter_rad['practitioner_id'], ''));

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      echo json_encode(['error' => 'Data tidak lengkap untuk Radiology ' . $tipe, 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      exit();
    }

    $token = $this->getAccessToken();
    if ($token == '') {
      echo json_encode(['error' => 'Gagal mendapatkan access token Satu Sehat'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      exit();
    }

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'radiologi'))->oneArray();

    // Probe tabel detail radiologi: kalau migrasi belum dijalankan, kirim tanpa pencatatan detail
    // (sama seperti perilaku medication), supaya tidak error "Database connection failed".
    $rad_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_rad_response')->where('no_rawat', '')->count();
    } catch (Throwable $e) {
      $rad_table_ok = false;
    }

    $hasil = ['sukses' => [], 'gagal' => [], 'skip' => []];
    $responses_raw = [];
    // Sesi hasil yang sudah dipakai, agar antar order tidak memakai hasil yang sama.
    $used_result_sessions = [];
    $pesan = '';

    // Backfill id agregat hanya aman bila kunjungan punya satu order. Untuk
    // multi-order id agregat tidak dapat dipetakan ke order tertentu, sehingga
    // tidak di-backfill agar tidak menandai order lain sebagai "sudah terkirim".
    $allow_backfill = !$multi_order;

    foreach ($permintaan_orders as $order_row) {
      $row['permintaan_radiologi'] = $order_row;
      $noorder = isset_or($order_row['noorder'], '');
      if ($noorder === '') {
        $hasil['skip'][] = 'Order radiologi tanpa noorder dilewati.';
        continue;
      }

      // Semua pemeriksaan radiologi pada order ini
      $list_pemeriksaan = $this->db('permintaan_pemeriksaan_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('noorder', $noorder)
        ->toArray();
      if (!is_array($list_pemeriksaan) || empty($list_pemeriksaan)) {
        $hasil['skip'][] = 'Order ' . $noorder . ': permintaan_pemeriksaan_radiologi kosong (dilewati).';
        continue;
      }
      foreach ($list_pemeriksaan as $periksa) {
        if (!isset($map_mapping[$periksa['kd_jenis_prw']])) {
          $map_mapping[$periksa['kd_jenis_prw']] = [];
        }
      }

      // Idempotent: pastikan baris detail tersedia untuk tiap item pada order ini
      if ($rad_table_ok) {
        foreach ($list_pemeriksaan as $periksa) {
          $kd_seed = $periksa['kd_jenis_prw'];
          $ada = $this->db('mlite_satu_sehat_rad_response')
            ->where('no_rawat', $no_rawat)
            ->where('noorder', $noorder)
            ->where('kd_jenis_prw', $kd_seed)
            ->oneArray();
          $backfillRad = [];
          if ($allow_backfill) {
            foreach ([
              'id_service_request' => 'id_rad_request',
              'id_specimen' => 'id_rad_specimen',
              'id_observation' => 'id_rad_observation',
              'id_diagnostic' => 'id_rad_diagnostic',
            ] as $col => $aggr) {
              if (isset_or($mlite_satu_sehat_response[$aggr], '') != '') {
                $backfillRad[$col] = $mlite_satu_sehat_response[$aggr];
              }
            }
          }
          if (empty($ada)) {
            $this->db('mlite_satu_sehat_rad_response')->save(array_merge([
              'no_rawat' => $no_rawat,
              'noorder' => $noorder,
              'kd_jenis_prw' => $kd_seed,
              'status' => 'pending',
            ], $backfillRad));
          } elseif (!empty($backfillRad)) {
            $need = [];
            foreach ($backfillRad as $col => $val) {
              if (isset_or($ada[$col], '') == '') {
                $need[$col] = $val;
              }
            }
            if (!empty($need)) {
              $this->db('mlite_satu_sehat_rad_response')
                ->where('no_rawat', $no_rawat)
                ->where('noorder', $noorder)
                ->where('kd_jenis_prw', $kd_seed)
                ->save($need);
            }
          }
        }
      }

      $waktu_permintaan = $this->toSatusehatUtc($order_row['tgl_permintaan'], $order_row['jam_permintaan'], $zonawaktu);
      if ($waktu_permintaan == '') {
        $waktu_permintaan = gmdate('Y-m-d\TH:i:s') . '+00:00';
      }
      $waktu_hasil = $this->toSatusehatUtc($order_row['tgl_hasil'], $order_row['jam_hasil'], $zonawaktu);
      if ($waktu_hasil == '') {
        $waktu_hasil = gmdate('Y-m-d\TH:i:s') . '+00:00';
      }

    if ($tipe == 'request') {

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_radiologi = $map_mapping[$kd_jenis_prw] ?? [];

        // Guard: jangan kirim bila kode pemeriksaan belum di-mapping (hindari payload invalid)
        if (isset_or($mapping_radiologi['code'], '') == '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Kode pemeriksaan belum di-mapping ke Satu Sehat. Mapping terlebih dahulu di menu mapping pemeriksaan radiologi.)';
          continue;
        }

        $detail = $rad_table_ok ? $this->db('mlite_satu_sehat_rad_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray() : [];
        if ($rad_table_ok && !empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest sudah terkirim: ' . $detail['id_service_request'] . ')';
          continue;
        }

        $radiologi = '{
        "resourceType": "ServiceRequest",
        "identifier": [
          {
            "system": "http://sys-ids.kemkes.go.id/acsn/' . $this->organizationid . '",
            "value": "' . $noorder . '-' . $kd_jenis_prw . '"
          }
        ],
        "status": "active",
        "intent": "order",
        "priority": "routine",
        "category": [
          {
            "coding": [
              {
                "system": "http://snomed.info/sct",
                "code": "363679005",
                "display": "Imaging"
              }
            ]
          }
        ],
        "code": {
          "coding": [
            {
              "system": "' . isset_or($mapping_radiologi['system'], 'http://loinc.org') . '",
              "code": "' . isset_or($mapping_radiologi['code'], '') . '",
              "display": "' . isset_or($mapping_radiologi['display'], '') . '"
            }
          ], 
          "text": "' . $nm_perawatan . '"
        },
        "subject": {
          "reference": "Patient/' . $id_pasien . '",
          "display": "' . $nm_pasien . '"
        },
        "encounter": {
          "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '", 
          "display": "Permintaan ' . $nm_perawatan . ' Atas nama ' . $nm_pasien . ' No.RM ' . $no_rkm_medis . ' No. Rawat ' . $no_rawat . ' pada tangga ' . $row['permintaan_radiologi']['tgl_permintaan'] . ' jam ' . $row['permintaan_radiologi']['jam_permintaan'] . '"
        },
        "occurrenceDateTime": "' . $waktu_permintaan . '",
        "requester": {
          "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
          "display": "' . $nm_dokter . '"  
        },
        "performer": [
          {
            "reference": "Organization/' . $mlite_satu_sehat_lokasi['id_organisasi_satusehat'] . '",
            "display": "' . $mlite_satu_sehat_lokasi['lokasi'] . '"
          }
        ],
        "reasonCode": [
          {
            "text": "Permintaan pemeriksaan radiologi dengan Accession Number ' . $row['permintaan_radiologi']['noorder'] . ' dan diagnosa klinis: ' . $row['permintaan_radiologi']['diagnosa_klinis'] . '"
          }
        ]
      }';

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/ServiceRequest', $radiologi, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          if ($rad_table_ok) {
            $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_service_request', $decoded->id, $response_body, $detail);
          }
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save(['id_rad_request' => $decoded->id]);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => ServiceRequest/' . $decoded->id;
        } else {
          $rec_id = $this->recoverRadDuplicate('ServiceRequest', $noorder . '-' . $kd_jenis_prw, $token, $decoded);
          if ($rec_id != '') {
            if ($rad_table_ok) {
              $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_service_request', $rec_id, $response_body, $detail);
            }
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_rad_request' => $rec_id]);
            $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => ServiceRequest/' . $rec_id . ' (sudah ada di Satu Sehat)';
          } else {
            $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
          }
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' ServiceRequest radiologi terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }

    if ($tipe == 'specimen') {

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_radiologi = $map_mapping[$kd_jenis_prw] ?? [];

        $detail = $rad_table_ok ? $this->db('mlite_satu_sehat_rad_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray() : [];
        // Guard: jangan kirim bila kode jenis specimen belum di-mapping (hindari payload invalid)
        if (isset_or($mapping_radiologi['sampel_code'], '') == '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Kode jenis specimen belum di-mapping. Mapping terlebih dahulu di menu mapping pemeriksaan radiologi.)';
          continue;
        }
        if ($rad_table_ok && !empty($detail['id_specimen'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Specimen sudah terkirim: ' . $detail['id_specimen'] . ')';
          continue;
        }
        if ($rad_table_ok && empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }

        $ref_request = $rad_table_ok ? isset_or($detail['id_service_request'], '') : isset_or($mlite_satu_sehat_response['id_rad_request'], '');
        if (!$rad_table_ok && $ref_request == '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }

        $radiologi = '{ 
        "resourceType": "Specimen",
        "identifier": [
          {
            "system": "http://sys-ids.kemkes.go.id/specimen/' . $this->organizationid . '",
            "value": "' . $noorder . '-' . $kd_jenis_prw . '"
          }
        ],
        "status": "available",
        "type": {
          "coding": [
            {
              "system": "' . isset_or($mapping_radiologi['sampel_system'], 'http://snomed.info/sct') . '",
              "code": "' . isset_or($mapping_radiologi['sampel_code'], '') . '",
              "display": "' . isset_or($mapping_radiologi['sampel_display'], '') . '"
            }
          ]
        },
        "subject": {
          "reference": "Patient/' . $id_pasien . '",
          "display": "' . $nm_pasien . '"
        },
        "receivedTime": "' . $waktu_permintaan . '",
        "request": [
          {
            "reference": "ServiceRequest/' . $ref_request . '"
          }
        ]
      }';

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/Specimen', $radiologi, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          if ($rad_table_ok) {
            $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_specimen', $decoded->id, $response_body, $detail);
          }
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save(['id_rad_specimen' => $decoded->id]);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => Specimen/' . $decoded->id;
        } else {
          $rec_id = $this->recoverRadDuplicate('Specimen', $noorder . '-' . $kd_jenis_prw, $token, $decoded);
          if ($rec_id != '') {
            if ($rad_table_ok) {
              $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_specimen', $rec_id, $response_body, $detail);
            }
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_rad_specimen' => $rec_id]);
            $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => Specimen/' . $rec_id . ' (sudah ada di Satu Sehat)';
          } else {
            $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
          }
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' Specimen radiologi terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }

    if ($tipe == 'observation') {

      // Hasil radiologi dikunci per no_rawat + tgl_periksa + jam. Kumpulkan seluruh hasil
      // yang terisi agar tiap item pemeriksaan dapat dicocokkan ke sesinya masing-masing,
      // dengan fallback ke hasil mana pun yang terisi pada kunjungan ini. Ini mencegah
      // hasil yang valid ikut ter-skip hanya karena bukan sesi "terbaru".
      $hasil_rad_by_session = [];
      $hasil_rad_fallback = '';
      foreach ((array) $this->db('hasil_radiologi')->where('no_rawat', $no_rawat)->toArray() as $hr) {
        $hr_txt = trim((string) isset_or($hr['hasil'], ''));
        if ($hr_txt === '') {
          continue;
        }
        $hasil_rad_by_session[$hr['tgl_periksa'] . '|' . $hr['jam']] = $hr_txt;
        if ($hasil_rad_fallback === '') {
          $hasil_rad_fallback = $hr_txt;
        }
      }

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_radiologi = $map_mapping[$kd_jenis_prw] ?? [];

        $detail = $rad_table_ok ? $this->db('mlite_satu_sehat_rad_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray() : [];
        // Guard: jangan kirim bila kode belum di-mapping (hindari payload invalid)
        if (isset_or($mapping_radiologi['code'], '') == '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Kode pemeriksaan belum di-mapping ke Satu Sehat. Mapping terlebih dahulu di menu mapping pemeriksaan radiologi.)';
          continue;
        }
        if ($rad_table_ok && !empty($detail['id_observation'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Observation sudah terkirim: ' . $detail['id_observation'] . ')';
          continue;
        }
        if ($rad_table_ok && empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }
        // Cari sesi periksa untuk item ini, lalu ambil hasil yang sesuai. Single order:
        // sesi terbaru + fallback. Multi-order: sesi terdekat milik order ini (tidak
        // memakai ulang hasil order lain).
        $periksa_sessions = $this->db('periksa_radiologi')
          ->where('no_rawat', $no_rawat)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->desc('tgl_periksa')
          ->desc('jam')
          ->toArray();
        list($hasil_text, $hasil_sess_key) = $this->pickRadResultForOrder(
          $hasil_rad_by_session,
          $periksa_sessions,
          $order_row,
          $multi_order,
          $used_result_sessions
        );
        if ($hasil_text === '' && !$multi_order) {
          $hasil_text = $hasil_rad_fallback;
        }

        // Guard: jangan kirim observation radiologi dengan hasil kosong
        if (trim((string) $hasil_text) === '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Hasil radiologi belum diisi'
            . ($multi_order ? ' atau tidak ada sesi periksa yang cocok untuk order ' . $noorder : '')
            . ')';
          continue;
        }

        $ref_request_obs = $rad_table_ok ? isset_or($detail['id_service_request'], '') : isset_or($mlite_satu_sehat_response['id_rad_request'], '');
        $obs_payload = [
          'resourceType' => 'Observation',
          'identifier' => [[
            'system' => 'http://sys-ids.kemkes.go.id/observation/' . $this->organizationid,
            'value' => $noorder . '-' . $kd_jenis_prw,
          ]],
          'status' => 'final',
          'category' => [[
            'coding' => [[
              'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
              'code' => 'imaging',
              'display' => 'Imaging',
            ]],
          ]],
          'code' => [
            'coding' => [[
              'system' => isset_or($mapping_radiologi['system'], 'http://loinc.org'),
              'code' => isset_or($mapping_radiologi['code'], ''),
              'display' => isset_or($mapping_radiologi['display'], ''),
            ]],
          ],
          'subject' => [
            'reference' => 'Patient/' . $id_pasien,
            'display' => $nm_pasien,
          ],
          'encounter' => [
            'reference' => 'Encounter/' . $mlite_satu_sehat_response['id_encounter'],
          ],
          'effectiveDateTime' => $waktu_hasil,
          'issued' => $waktu_hasil,
          'valueString' => $hasil_text,
        ];
        if ($ref_request_obs !== '') {
          $obs_payload['basedOn'] = [['reference' => 'ServiceRequest/' . $ref_request_obs]];
        }
        if ($practitioner_id_rad !== '') {
          $obs_payload['performer'] = [[
            'reference' => 'Practitioner/' . $practitioner_id_rad,
            'display' => $nm_dokter_rad,
          ]];
        }
        $radiologi = json_encode($obs_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/Observation', $radiologi, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          if ($rad_table_ok) {
            $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_observation', $decoded->id, $response_body, $detail);
          }
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save(['id_rad_observation' => $decoded->id]);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => Observation/' . $decoded->id;
        } else {
          $rec_id = $this->recoverRadDuplicate('Observation', $noorder . '-' . $kd_jenis_prw, $token, $decoded);
          if ($rec_id != '') {
            if ($rad_table_ok) {
              $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_observation', $rec_id, $response_body, $detail);
            }
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_rad_observation' => $rec_id]);
            $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => Observation/' . $rec_id . ' (sudah ada di Satu Sehat)';
          } else {
            $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
          }
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' Observation radiologi terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }

    if ($tipe == 'diagnostic') {

      // Kumpulkan seluruh teks hasil/kesan radiologi yang terisi pada kunjungan ini.
      // Dipakai sebagai conclusion agar laporan tetap final & bermakna walau
      // ImagingStudy tidak tersedia (mis. Mini PACS sedang error).
      $hasil_rad_by_session = [];
      $hasil_rad_fallback = '';
      foreach ((array) $this->db('hasil_radiologi')->where('no_rawat', $no_rawat)->toArray() as $hr) {
        $hr_txt = trim((string) isset_or($hr['hasil'], ''));
        if ($hr_txt === '') {
          continue;
        }
        $hasil_rad_by_session[$hr['tgl_periksa'] . '|' . $hr['jam']] = $hr_txt;
        if ($hasil_rad_fallback === '') {
          $hasil_rad_fallback = $hr_txt;
        }
      }

      // imagingStudy kondisional: pakai ID tersimpan, atau lookup ke SATUSEHAT
      // berdasarkan accession number bila belum tersimpan. Bila tetap tidak ada
      // (mis. Mini PACS error), DiagnosticReport tetap dikirim tanpa imagingStudy.
      // Untuk multi-order, id agregat tidak bisa dipastikan milik order ini,
      // jadi selalu lookup per noorder (accession number) agar tidak salah taut.
      $id_imaging_study = $multi_order ? '' : isset_or($mlite_satu_sehat_response['id_imaging_study'], '');
      if ($id_imaging_study == '') {
        $id_imaging_study = $this->findImagingStudyIdByAccession($noorder, $token);
        if ($id_imaging_study != '') {
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save(['id_imaging_study' => $id_imaging_study]);
        }
      }

      foreach ($list_pemeriksaan as $periksa) {

        $kd_jenis_prw = $periksa['kd_jenis_prw'];
        $nm_perawatan = isset_or($periksa['nm_perawatan'], '');
        $mapping_radiologi = $map_mapping[$kd_jenis_prw] ?? [];

        $detail = $rad_table_ok ? $this->db('mlite_satu_sehat_rad_response')
          ->where('no_rawat', $no_rawat)
          ->where('noorder', $noorder)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->oneArray() : [];
        // Guard: jangan kirim bila kode belum di-mapping (hindari payload invalid)
        if (isset_or($mapping_radiologi['code'], '') == '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Kode pemeriksaan belum di-mapping ke Satu Sehat. Mapping terlebih dahulu di menu mapping pemeriksaan radiologi.)';
          continue;
        }
        if ($rad_table_ok && !empty($detail['id_diagnostic'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (DiagnosticReport sudah terkirim: ' . $detail['id_diagnostic'] . ')';
          continue;
        }
        if ($rad_table_ok && empty($detail['id_service_request'])) {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }
        // Tentukan teks kesan/hasil untuk item ini. Single order: sesi terbaru +
        // fallback. Multi-order: sesi terdekat milik order ini (tidak memakai ulang
        // hasil order lain).
        $periksa_sessions = $this->db('periksa_radiologi')
          ->where('no_rawat', $no_rawat)
          ->where('kd_jenis_prw', $kd_jenis_prw)
          ->desc('tgl_periksa')
          ->desc('jam')
          ->toArray();
        list($conclusion_text, $concl_sess_key) = $this->pickRadResultForOrder(
          $hasil_rad_by_session,
          $periksa_sessions,
          $order_row,
          $multi_order,
          $used_result_sessions
        );
        if ($conclusion_text === '' && !$multi_order) {
          $conclusion_text = $hasil_rad_fallback;
        }
        // Simpan teks expertise utuh untuk transparansi (dikirim sebagai note), lalu
        // ambil bagian "Kesan :" sebagai conclusion. Bila tidak ada baris Kesan,
        // conclusion memakai teks utuh apa adanya (tanpa mengarang isi).
        $expertise_text = trim((string) $conclusion_text);
        $conclusion_text = $this->extractRadConclusion($expertise_text);

        // imagingStudy bersifat kondisional (0..*) pada FHIR DiagnosticReport:
        // Jika foto rontgen sudah terkirim ke SATUSEHAT, sertakan referensi ImagingStudy.
        // Jika foto belum ada atau belum tertaut di PACS (mis. Mini PACS error), laporan
        // diagnostik klinis dokter TETAP DAPAT DIKIRIM ke SATUSEHAT tanpa diblokir.
        $ref_specimen = $rad_table_ok ? isset_or($detail['id_specimen'], '') : isset_or($mlite_satu_sehat_response['id_rad_specimen'], '');
        $ref_observation = $rad_table_ok ? isset_or($detail['id_observation'], '') : isset_or($mlite_satu_sehat_response['id_rad_observation'], '');
        $ref_request = $rad_table_ok ? isset_or($detail['id_service_request'], '') : isset_or($mlite_satu_sehat_response['id_rad_request'], '');
        if ($ref_request == '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (ServiceRequest belum terkirim. Kirim tipe request terlebih dahulu.)';
          continue;
        }
        if ($ref_observation == '' && trim((string) $conclusion_text) === '') {
          $hasil['skip'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' (Observation dan kesan/kesimpulan radiologi belum ada'
            . ($multi_order ? ' atau tidak ada sesi yang cocok untuk order ' . $noorder : '')
            . ')';
          continue;
        }

        $dr_payload = [
          'resourceType' => 'DiagnosticReport',
          'identifier' => [[
            'system' => 'http://sys-ids.kemkes.go.id/diagnostic/' . $this->organizationid . '/rad',
            'value' => $noorder . '-' . $kd_jenis_prw,
          ]],
          'status' => 'final',
          'category' => [[
            'coding' => [[
              'system' => 'http://terminology.hl7.org/CodeSystem/v2-0074',
              'code' => 'RAD',
              'display' => 'Radiology',
            ]],
          ]],
          'code' => [
            'coding' => [[
              'system' => isset_or($mapping_radiologi['system'], 'http://loinc.org'),
              'code' => isset_or($mapping_radiologi['code'], ''),
              'display' => isset_or($mapping_radiologi['display'], ''),
            ]],
          ],
          'subject' => [
            'reference' => 'Patient/' . $id_pasien,
            'display' => $nm_pasien,
          ],
          'encounter' => [
            'reference' => 'Encounter/' . $mlite_satu_sehat_response['id_encounter'],
          ],
          'effectiveDateTime' => $waktu_hasil,
          'issued' => $waktu_hasil,
          'basedOn' => [['reference' => 'ServiceRequest/' . $ref_request]],
        ];
        if ($ref_specimen !== '') {
          $dr_payload['specimen'] = [['reference' => 'Specimen/' . $ref_specimen]];
        }
        if ($ref_observation !== '') {
          $dr_payload['result'] = [['reference' => 'Observation/' . $ref_observation]];
        }
        if (trim((string) $conclusion_text) !== '') {
          $dr_payload['conclusion'] = $conclusion_text;
        }
        if ($expertise_text !== '') {
          $dr_payload['note'] = [['text' => $expertise_text]];
        }
        if ($id_imaging_study !== '') {
          $dr_payload['imagingStudy'] = [['reference' => 'ImagingStudy/' . $id_imaging_study]];
        }
        if ($practitioner_id_rad !== '') {
          $dr_payload['performer'] = [[
            'reference' => 'Practitioner/' . $practitioner_id_rad,
            'display' => $nm_dokter_rad,
          ]];
        }
        $radiologi = json_encode($dr_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        list($http_code, $response_body) = $this->postSatuSehat($this->fhirurl . '/DiagnosticReport', $radiologi, $token);
        $decoded = json_decode($response_body);
        if ($decoded !== null && isset($decoded->id) && $http_code >= 200 && $http_code < 300) {
          if ($rad_table_ok) {
            $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_diagnostic', $decoded->id, $response_body, $detail);
          }
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save(['id_rad_diagnostic' => $decoded->id]);
          $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => DiagnosticReport/' . $decoded->id;
        } else {
          $rec_id = $this->recoverRadDuplicate('DiagnosticReport', $noorder . '-' . $kd_jenis_prw, $token, $decoded);
          if ($rec_id != '') {
            if ($rad_table_ok) {
              $this->simpanDetailRad($no_rawat, $noorder, $kd_jenis_prw, 'id_diagnostic', $rec_id, $response_body, $detail);
            }
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save(['id_rad_diagnostic' => $rec_id]);
            $hasil['sukses'][] = $kd_jenis_prw . ' - ' . $nm_perawatan . ' => DiagnosticReport/' . $rec_id . ' (sudah ada di Satu Sehat)';
          } else {
            $hasil['gagal'][] = $kd_jenis_prw . ' - ' . $nm_perawatan;
          }
        }
        $responses_raw[] = is_object($decoded) ? $decoded : (object)['resourceType' => 'OperationOutcome', 'raw' => $response_body];
      }

      $pesan = count($hasil['sukses']) . ' DiagnosticReport radiologi terkirim, ' . count($hasil['gagal']) . ' gagal, ' . count($hasil['skip']) . ' dilewati.';

    }

    } // end foreach ($permintaan_orders as $order_row)

    $response = json_encode([
      'tipe' => $tipe,
      'pesan' => $pesan,
      'responses' => $responses_raw,
      'detail' => $hasil,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    if ($render === 'silent' || $render === 'return') {
      return [
        'tipe' => $tipe,
        'pesan' => $pesan,
        'responses' => $responses_raw,
        'detail' => $hasil,
      ];
    }
    if ($render === true) {
      echo $this->draw('radiology.html', ['pesan' => $pesan, 'response' => $response]);
      exit();
    } else {
      echo $response;
      exit();
    }
    } catch (\Throwable $e) {
    $pesan_error = 'Error teknis: ' . $e->getMessage() . ' — ' . $e->getFile() . ':' . $e->getLine();
    $response_error = json_encode([
      'error' => 'Terjadi kesalahan teknis saat memproses data radiologi',
      'keterangan' => $e->getMessage(),
      'file' => $e->getFile(),
      'line' => $e->getLine(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($render === 'silent' || $render === 'return') {
      return [
        'tipe' => $tipe,
        'error' => true,
        'pesan' => $pesan_error,
        'detail' => ['sukses' => [], 'gagal' => [$pesan_error], 'skip' => []],
      ];
    }
    if ($render === true) {
      echo $this->draw('radiology.html', ['pesan' => $pesan_error, 'response' => $response_error]);
      exit();
    } else {
      echo $response_error;
      exit();
    }
    }
  }

  public function getStudiIdByNoOrder($noorder)
  {

    $orthanc_server = $this->settings->get('orthanc.server');
    // $orthanc_server = 'http://172.18.0.7:8042';
    $orthanc_user = $this->settings->get('orthanc.username');
    $orthanc_password = $this->settings->get('orthanc.password');

    $ch = curl_init($orthanc_server . '/tools/find');

    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_USERPWD => $orthanc_user . ':' . $orthanc_password,
      CURLOPT_POST => true,
      CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
      CURLOPT_POSTFIELDS => json_encode([
        "Level" => "Study",
        "Query" => [
          "AccessionNumber" => $noorder
        ]
      ])
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $studyIds = json_decode($response, true);
    // print_r($studyIds);
    return $studyIds[0] ?? '';
  }

  public function getCarePlan($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan = $this->resolvePemeriksaanPasien($no_rawat, $status_lanjut, $kd_poli);

    $rtl = $pemeriksaan['rtl'] ?? null;

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $data_id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();
    $id_dokter = isset_or($data_id_dokter['practitioner_id'], '');

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    if ($ihs_patient === '' || !$rtl || !$encounter_id) {
      $error = [
        'error' => 'Data tidak lengkap untuk CarePlan',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'rtl' => !$rtl ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('careplan.html', ['pesan' => 'Gagal mengirim careplan platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $careplan = [
      "resourceType" => "CarePlan",
      "identifier" => [
        [
          "system" => "http://sys-ids.kemkes.go.id/careplan/" . $this->organizationid,
          "value" => $no_rawat
        ]
      ],
      "title" => "Instruksi Medik dan Keperawatan Pasien",
      "status" => "active",
      "category" => [
        [
          "coding" => [
            [
              "system" => "http://snomed.info/sct",
              "code" => "736271009",
              "display" => "Outpatient care plan"
            ]
          ]
        ]
      ],
      "intent" => "plan",
      "description" => $rtl,
      "subject" => [
        "reference" => "Patient/" . $ihs_patient,
        "display" => $nama_pasien
      ],
      "encounter" => [
        "reference" => "Encounter/" . $encounter_id,
        "display" => $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi
      ],
      "created" => $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu,
      "author" => [
        "reference" => "Practitioner/" . $id_dokter,
        "display" => $nama_dokter
      ]
    ];

    $careplan = json_encode($careplan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    // echo '<pre>'.$careplan.'</pre>';

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/CarePlan',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $careplan,
    ));

    $response = curl_exec($curl);

    $decoded = json_decode($response);
    $id_careplan = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim careplan platform Satu Sehat!!';
    if ($id_careplan) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_careplan' => $id_careplan
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_careplan' => $id_careplan
          ]);
      }
      $pesan = 'Sukses mengirim careplan platform Satu Sehat!!';
    }

    curl_close($curl);

    if ($render) {
      echo $this->draw('careplan.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getAllergy($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan = $this->db('pemeriksaan_ralan')->where('no_rawat', $no_rawat)->oneArray();

    // recordedDate wajib berupa datetime valid. Prioritas: waktu pemeriksaan → waktu registrasi → waktu server.
    $tgl_pemeriksaan = isset_or($pemeriksaan['tgl_perawatan'], $tgl_registrasi);
    $jam_pemeriksaan = isset_or($pemeriksaan['jam_rawat'], $jam_reg);
    if (!$tgl_pemeriksaan) { $tgl_pemeriksaan = date('Y-m-d'); }
    if (!$jam_pemeriksaan) { $jam_pemeriksaan = date('H:i:s'); }

    $rtl = $pemeriksaan['rtl'] ?? null;

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
      $row['pemeriksaan'] = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $no_rawat)
        ->limit(1)
        ->desc('tgl_perawatan')
        ->oneArray();
      $rtl = $pemeriksaan['rtl'] ?? null;
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    // Guard idempoten: sudah pernah terkirim → jangan kirim ulang (duplikat)
    if (isset($mlite_satu_sehat_response['id_allergy']) && $mlite_satu_sehat_response['id_allergy'] !== '') {
      $resp = json_encode([
        'pesan' => 'sudah terkirim',
        'id_allergy' => $mlite_satu_sehat_response['id_allergy']
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('allergy.html', ['pesan' => 'Data alergi sudah pernah terkirim (id_allergy terisi).', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    if ($ihs_patient === '' || !$encounter_id) {
      $error = [
        'error' => 'Data tidak lengkap untuk Allergy',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'rtl' => !$rtl ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('allergy.html', ['pesan' => 'Gagal mengirim allergy platform Satu Sehat!!', 'response' => $response]);
      } else {
        echo $response;
      }
      exit();
    }

    $allergy_list = [
      [
        'deskripsi' => 'Allergy to food',
        'snomed_ct' => '414285001',
        'icd_10' => 'T78.1',
        'category' => 'food'
      ],
      [
        'deskripsi' => 'Allergy to drug',
        'snomed_ct' => '416098002',
        'icd_10' => 'T88.7',
        'category' => 'medication'
      ],
      [
        'deskripsi' => 'Allergy to nutraceutical',
        'snomed_ct' => '300910009',
        'icd_10' => 'J30.1',
        'category' => 'environment'
      ],
      [
        'deskripsi' => 'Allergy to dust',
        'snomed_ct' => '232350006',
        'icd_10' => 'J30.8',
        'category' => 'environment'
      ],
      [
        'deskripsi' => 'Allergic disposition',
        'snomed_ct' => '609328004',
        'icd_10' => 'T78.4',
        'category' => 'environment'
      ]
    ];

    $allergy_icd10 = array_column($allergy_list, 'icd_10');

    $row['allergy'] = [];

    $allergy_all = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $status_lanjut)
      ->in('diagnosa_pasien.kd_penyakit', $allergy_icd10)
      ->toArray();

    $allergy_map = array_column($allergy_list, null, 'icd_10');

    foreach ((array) $allergy_all as $ar) {
      $ar = (array) $ar;
      if (!empty($ar) && isset($allergy_map[$ar['kd_penyakit']])) {
        $row['allergy'][] = $allergy_map[$ar['kd_penyakit']];
      }
    }

    if (empty($row['allergy'])) {
      $resp = json_encode([
        'pesan' => 'Tidak ada data alergi',
        'allergy_rows' => []
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('allergy.html', ['pesan' => 'Tidak ada diagnosa alergi untuk dikirim pada kunjungan ini.', 'response' => $resp]);
      } else {
        echo $resp;
      }
      exit();
    }

    $ids_allergy = [];
    $last_raw = null;
    $idx = 0;
    foreach ($row['allergy'] as $a) {
      $idx++;

      $payload = [
        "resourceType" => "AllergyIntolerance",
        "identifier" => [
          [
            "system" => "http://sys-ids.kemkes.go.id/allergy/" . $this->organizationid,
            "use" => "official",
            "value" => $no_rawat . '-' . $idx
          ]
        ],
        "clinicalStatus" => [
          "coding" => [
            [
              "system" => "http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical",
              "code" => "active",
              "display" => "Active"
            ]
          ]
        ],
        "verificationStatus" => [
          "coding" => [
            [
              "system" => "http://terminology.hl7.org/CodeSystem/allergyintolerance-verification",
              "code" => "confirmed",
              "display" => "Confirmed"
            ]
          ]
        ],
        "category" => [
          $a['category']
        ],
        "code" => [
          "coding" => [
            [
              "system" => "http://snomed.info/sct",
              "code" => $a['snomed_ct'],
              "display" => $a['deskripsi']
            ]
          ],
          "text" => $a['deskripsi']
        ],
        "patient" => [
          "reference" => "Patient/" . $ihs_patient,
          "display" => $nama_pasien
        ],
        "encounter" => [
          "reference" => "Encounter/" . $encounter_id,
          "display" => $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi
        ],
        "recordedDate" => $tgl_pemeriksaan . 'T' . $jam_pemeriksaan . $zonawaktu,
        "recorder" => [
          "reference" => "Practitioner/" . $id_dokter['practitioner_id'],
          "display" => $nama_dokter
        ]
      ];

      $payloadJson = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/AllergyIntolerance',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $payloadJson
      ));

      $last_raw = curl_exec($curl);
      curl_close($curl);

      $decoded = json_decode($last_raw);
      $id = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
      if ($id) {
        $ids_allergy[] = $id;
      }
    }

    $pesan = 'Gagal mengirim allergy platform Satu Sehat!!';
    if (!empty($ids_allergy)) {
      $id_allergy_join = implode(',', $ids_allergy);
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_allergy' => $id_allergy_join
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_allergy' => $id_allergy_join
          ]);
      }
      $pesan = 'Sukses mengirim ' . count($ids_allergy) . ' allergy platform Satu Sehat!!';
    }

    $response = $last_raw;

    if ($render) {
      echo $this->draw('allergy.html', ['pesan' => $pesan, 'response' => $response]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'satu_sehat', 'praktisi']));
    }
    return $this->draw('settings.html', ['satu_sehat' => $this->settings->get('satu_sehat'), 'mapping_lokasi' => $this->db('mlite_satu_sehat_lokasi')->toArray(), 'bidang' => $this->db('bidang')->toArray()]);
  }

  public function postSaveSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'satu_sehat', 'praktisi']));
    }
    $normBackfillAt = null;
    $normBackfillUntil = null;
    foreach ($_POST['satu_sehat'] as $key => $val) {
      if ($key === 'auto_baseurl') {
        $val = rtrim(trim((string) $val), '/');
      } elseif ($key === 'auto_interval' || $key === 'auto_lookback') {
        $num = (int) $val;
        $val = (string) ($num >= 1 ? $num : ($key === 'auto_interval' ? 15 : 7));
      } elseif ($key === 'auto_backfill_lookback' || $key === 'auto_backfill_max') {
        $num = (int) $val;
        $default = $key === 'auto_backfill_lookback' ? 92 : 300;
        $val = (string) ($num >= 1 ? $num : $default);
      } elseif ($key === 'auto_backfill_at' || $key === 'auto_backfill_until') {
        $val = trim((string) $val);
        $default = $key === 'auto_backfill_until' ? '05:00' : '01:00';
        if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $val)) {
          $val = $default;
        } else {
          $parts = explode(':', $val);
          $val = str_pad($parts[0], 2, '0', STR_PAD_LEFT) . ':' . $parts[1];
        }
        if ($key === 'auto_backfill_at') {
          $normBackfillAt = $val;
        } else {
          $normBackfillUntil = $val;
        }
      }
      $this->settings('satu_sehat', $key, $val);
    }

    // Jendela terbalik membuat backfill tidak pernah berjalan; kembalikan ke default.
    if ($normBackfillAt !== null && $normBackfillUntil !== null && $normBackfillUntil <= $normBackfillAt) {
      $this->settings('satu_sehat', 'auto_backfill_at', '01:00');
      $this->settings('satu_sehat', 'auto_backfill_until', '05:00');
      $this->notify('failure', 'Jam selesai backfill harus setelah jam mulai. Dikembalikan ke 01:00-05:00.');
    }

    $this->notify('success', 'Pengaturan telah disimpan');
    redirect(url([ADMIN, 'satu_sehat', 'settings']));
  }

  public function anyPraktisi()
  {
    $response = [];
    if (isset($_POST['nik_dokter']) && $_POST['nik_dokter'] != '') {
      $response = json_decode($this->getPractitioner($_POST['nik_dokter']));
    }
    return $this->draw('praktisi.html', ['response' => json_encode($response, JSON_PRETTY_PRINT)]);
  }

  public function anyPasien()
  {
    $response = [];
    if (isset($_POST['nik_pasien']) && $_POST['nik_pasien'] != '') {
      $response = json_decode($this->getPatient($_POST['nik_pasien']));
    }
    return $this->draw('pasien.html', ['response' => json_encode($response, JSON_PRETTY_PRINT)]);
  }

  public function getDepartemen()
  {
    $poli = $this->db('poliklinik')->where('status', '1')->toArray();
    $mlite_satset = $this->db('mlite_satu_sehat_departemen')->toArray();
    $satu_sehat = [];
    foreach ($mlite_satset as $value) {
      $nama = $this->core->getDepartemenInfo($value['dep_id']);
      if ($nama == '') {
        $nama = $this->core->getPoliklinikInfo('nm_poli', $value['dep_id']);
      }
      $value['nama'] = $nama;
      $satu_sehat[] = $value;
    }
    return $this->draw('departemen.html', ['departemen' => $this->db('departemen')->toArray(), 'poli' => $poli, 'satu_sehat_departemen' => $satu_sehat]);
  }

  public function getLokasi()
  {
    $poliklinik = $this->db('poliklinik')->select([
      'kode' => 'kd_poli',
      'nama' => 'nm_poli'
    ])->toArray();
    $bangsal = $this->db('bangsal')->select([
      'kode' => 'kd_bangsal',
      'nama' => 'nm_bangsal'
    ])->toArray();
    $lokasi = array_merge($poliklinik, $bangsal);
    return $this->draw('lokasi.html', [
      'lokasi' => $lokasi,
      'satu_sehat_departemen' => $this->db('mlite_satu_sehat_departemen')->join('departemen', 'departemen.dep_id=mlite_satu_sehat_departemen.dep_id')->toArray(),
      'satu_sehat_lokasi' => $this->db('mlite_satu_sehat_lokasi')
        ->join('mlite_satu_sehat_departemen', 'mlite_satu_sehat_departemen.id_organisasi_satusehat=mlite_satu_sehat_lokasi.id_organisasi_satusehat')
        ->join('departemen', 'departemen.dep_id=mlite_satu_sehat_departemen.dep_id')
        ->toArray()
    ]);
  }

  public function postSaveLokasi()
  {
    if (isset($_POST['simpan'])) {

      $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $_POST['dep_id'])->oneArray();
      $id_organisasi_satusehat = $mlite_satu_sehat_departemen['id_organisasi_satusehat'];
      $id_lokasi_satusehat = json_decode($this->getLocation($_POST['kode'], $id_organisasi_satusehat))->id;

      if ($id_lokasi_satusehat != '') {
        $query = $this->db('mlite_satu_sehat_lokasi')->save(
          [
            'kode' => $_POST['kode'],
            'lokasi' => $_POST['lokasi'],
            'id_organisasi_satusehat' => $id_organisasi_satusehat,
            'id_lokasi_satusehat' => $id_lokasi_satusehat,
            'longitude' => $this->settings->get('satu_sehat.longitude'),
            'latitude' => $this->settings->get('satu_sehat.latitude'),
            'altitude' => '0'
          ]
        );
        if ($query) {
          $this->notify('success', 'Mapping lokasi telah disimpan');
        } else {
          $this->notify('danger', 'Mapping lokasi gagal disimpan');
        }
      }
    }

    if (isset($_POST['update'])) {
      $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $_POST['dep_id'])->oneArray();
      $id_organisasi_satusehat = $mlite_satu_sehat_departemen['id_organisasi_satusehat'];

      $query = $this->db('mlite_satu_sehat_lokasi')
        ->where('id_lokasi_satusehat', $_POST['id_lokasi_satusehat'])
        ->save(
          [
            'kode' => $_POST['kode'],
            'lokasi' => $_POST['lokasi'],
            'id_organisasi_satusehat' => $id_organisasi_satusehat,
            'longitude' => $this->settings->get('satu_sehat.longitude'),
            'latitude' => $this->settings->get('satu_sehat.latitude'),
            'altitude' => '0'
          ]
        );
      if ($query) {
        $this->notify('success', 'Mapping lokasi telah disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_lokasi')
        ->where('id_lokasi_satusehat', $_POST['id_lokasi_satusehat'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping lokasi telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'lokasi']));
  }

  public function getMappingPraktisi()
  {
    $this->_addHeaderFiles();
    $apotek_setting = $this->settings->get('satu_sehat.praktisiapotek');
    $lab_setting = $this->settings->get('satu_sehat.praktisilab');
    $mapping_praktisi = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->join('dokter', 'dokter.kd_dokter=mlite_satu_sehat_mapping_praktisi.kd_dokter')
      ->toArray();
    $mapping_praktisi_apoteker = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('pegawai.nama as nm_dokter, mlite_satu_sehat_mapping_praktisi.*')
      ->join('pegawai', 'pegawai.nik=mlite_satu_sehat_mapping_praktisi.kd_dokter')->toArray();

    $combined = array_merge($mapping_praktisi, $mapping_praktisi_apoteker);
    $unique = [];
    $seen = [];

    foreach ($combined as $item) {
      $key = $item['kd_dokter'];
      if (!isset($seen[$key])) {
        $seen[$key] = true;
        $unique[] = $item;
      }
    }

    $dokter = $this->db('dokter')->where('status', '1')->toArray();
    $apoteker = $this->db('pegawai')->where('stts_aktif', 'AKTIF')->where('bidang', $apotek_setting)->toArray();
    $lab = $this->db('pegawai')->where('stts_aktif', 'AKTIF')->where('bidang', $lab_setting)->toArray();
    $lab_apoteker = array_merge($lab, $apoteker);
    return $this->draw('mapping.praktisi.html', ['mapping_praktisi' => $unique, 'dokter' => $dokter, 'apoteker' => $lab_apoteker]);
  }

  public function postSaveMappingPraktisi()
  {
    if (isset($_POST['simpan'])) {
      $kd_dokter = (is_null($_POST['dokter'])) ? $_POST['medis'] : $_POST['dokter'];
      $nik = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
      $bidang = $this->core->getPegawaiInfo('bidang', $kd_dokter);
      $send_json = json_decode($this->getPractitioner($nik))->entry[0]->resource->id;
      $apotek_setting = $this->settings->get('satu_sehat.praktisiapotek');
      $lab_setting = $this->settings->get('satu_sehat.praktisilab');
      $jenis_praktisi = 'Dokter';
      if ($bidang == $apotek_setting) {
        $jenis_praktisi = 'Apoteker';
      }
      if ($bidang == $lab_setting) {
        $jenis_praktisi = 'Laboratorium';
      }
      if ($send_json != '') {
        $query = $this->db('mlite_satu_sehat_mapping_praktisi')->save(
          [
            'practitioner_id' => $send_json,
            'kd_dokter' => $_POST['dokter'],
            'jenis_praktisi' => $jenis_praktisi,
          ]
        );
        if ($query) {
          $this->notify('success', 'Mapping praktisi telah disimpan ');
        } else {
          $this->notify('danger', 'Mapping depapraktisirtemen gagal disimpan');
        }
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->where('kd_dokter', $_POST['dokter'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping praktisi telah dihapus ');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingpraktisi']));
  }

  public function getCodeDrugForm($keyword)
  {
    $url = 'https://terminology.hl7.org/6.4.0/CodeSystem-v3-orderableDrugForm.json';

    // Get JSON data from the URL
    $json = @file_get_contents($url);

    // Decode JSON to PHP array
    $data = json_decode($json, true);

    if (!is_array($data) || !isset($data['concept'])) {
      return '';
    }

    // Access values
    foreach ($data['concept'] as $value) {
      if (isset($value['display']) && $value['display'] === $keyword) {
        return $value['code'];
      }
    }

    return '';
  }

  public function searchObat($keyword)
  {

    $url = $this->settings->get('satu_sehat.authurl');
    $parsed = parse_url($url);
    $baseUrl = $parsed['scheme'] . '://' . $parsed['host'];

    if ($this->getAccessToken() === '') {
      return ['error' => 'Gagal mendapatkan access token'];
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl . '/kfa-v2/products/all?page=1&size=5&product_type=farmasi&keyword=' . urlencode($keyword),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $this->getAccessToken(),
        'Accept: application/json'
      ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode($response, true);
  }

  public function searchIdentifierObat($keyword)
  {

    $url = $this->settings->get('satu_sehat.authurl');
    $parsed = parse_url($url);
    $baseUrl = $parsed['scheme'] . '://' . $parsed['host'];

    if ($this->getAccessToken() === '') {
      return ['error' => 'Gagal mendapatkan access token'];
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl . '/kfa-v2/products?identifier=kfa&code=' . urlencode($keyword),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $this->getAccessToken(),
        'Accept: application/json'
      ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode($response, true);
  }

  public function getMappingObat()
  {
    $this->_addHeaderFiles();
    $databarang = $this->db('databarang')->where('status', '1')->toArray();
    $mapping_rows = $this->db('mlite_satu_sehat_mapping_obat')->toArray();

    // Petakan mapping per kode obat untuk digabung dengan seluruh daftar obat aktif
    $map_by_code = [];
    foreach ($mapping_rows as $m) {
      $map_by_code[isset_or($m['kode_brng'], '')] = $m;
    }

    $rows = [];
    foreach ($databarang as $db) {
      $code = isset_or($db['kode_brng'], '');
      $mapped = isset($map_by_code[$code]) ? $map_by_code[$code] : [];
      $row = array_merge($db, $mapped);
      $row['kode_brng'] = $code;
      $row['status_map'] = empty($mapped) ? 'unmapped' : 'mapped';
      $rows[] = $row;
    }

    return $this->draw('mapping.obat.html', ['databarang' => $databarang, 'mapping_obat_satu_sehat' => $rows]);
  }

  public function getMappingObatSearch()
  {
    echo json_encode($this->searchObat($_GET['keyword']));
    exit();
  }

  public function regexZatAktif($string)
  {
    if (preg_match('/([\d\.]+)\s*([^\d\s]+)/', $string, $matches)) {
      return [
        'value' => $matches[1],
        'unit' => $matches[2],
      ];
    }

    return null;
  }

  public function postSaveObat()
  {
    if (isset($_POST['simpan'])) {

      $cari_obat = $this->searchIdentifierObat($_POST['select_kfa']);
      if (!isset($cari_obat['result']) || !is_array($cari_obat['result'])) {
        $this->notify('danger', 'Data obat KFA tidak ditemukan, periksa kembali kode KFA yang dipilih.');
        redirect(url([ADMIN, 'satu_sehat', 'mappingobat']));
      }

      $get_drug_form = $this->getCodeDrugForm(isset_or($cari_obat['result']['uom']['name'], ''));
      $nama_satuan_den = isset_or($cari_obat['result']['uom']['name'], '');
      if ($get_drug_form == '') {
        $get_drug_form = $this->getCodeDrugForm(ucfirst(isset_or($cari_obat['result']['rute_pemberian']['code'], '')));
        $nama_satuan_den = ucfirst(isset_or($cari_obat['result']['rute_pemberian']['code'], ''));
      }
      $numerator_value = $this->regexZatAktif(isset_or($cari_obat['result']['active_ingredients'][0]['kekuatan_zat_aktif'], ''));

      $data_obat = [
        'kode_brng' => $_POST['kode_brng'],
        'kode_kfa' => $_POST['select_kfa'],
        'nama_kfa' => $cari_obat['result']['name'],
        'kode_bahan' => isset_or($cari_obat['result']['active_ingredients'][0]['kfa_code'], ''),
        'nama_bahan' => isset_or($cari_obat['result']['active_ingredients'][0]['zat_aktif'], ''),
        'numerator' => isset_or($numerator_value['value'], ''),
        'satuan_num' => isset_or($numerator_value['unit'], ''),
        'denominator' => 1,
        'satuan_den' => $get_drug_form,
        'nama_satuan_den' => $nama_satuan_den,
        'kode_sediaan' => isset_or($cari_obat['result']['dosage_form']['code'], ''),
        'nama_sediaan' => isset_or($cari_obat['result']['dosage_form']['name'], ''),
        'kode_route' => isset_or($cari_obat['result']['rute_pemberian']['code'], ''),
        'nama_route' => isset_or($cari_obat['result']['rute_pemberian']['name'], ''),
        'type' => $_POST['type'],
      ];

      // Batasi panjang nilai sesuai kapasitas kolom agar mysql strict mode tidak melempar error (SQLSTATE 22001)
      $col_limit = [
        'kode_brng' => 15,
        'kode_kfa' => 50,
        'nama_kfa' => 500,
        'kode_bahan' => 50,
        'nama_bahan' => 100,
        'numerator' => 10,
        'satuan_num' => 10,
        'denominator' => 10,
        'satuan_den' => 10,
        'nama_satuan_den' => 20,
        'kode_sediaan' => 50,
        'nama_sediaan' => 100,
        'kode_route' => 20,
        'nama_route' => 50,
      ];
      foreach ($col_limit as $k => $max) {
        if (isset($data_obat[$k])) {
          $data_obat[$k] = function_exists('mb_substr')
            ? mb_substr((string) $data_obat[$k], 0, $max)
            : substr((string) $data_obat[$k], 0, $max);
        }
      }

      // Cek apakah obat lokal benar-benar ada di databarang (karena ada FK ke databarang)
      $cek_lokal = $this->db('databarang')->where('kode_brng', $data_obat['kode_brng'])->oneArray();
      if (!$cek_lokal) {
        $this->notify('danger', 'Obat lokal dengan kode ' . $data_obat['kode_brng'] . ' tidak ditemukan di databarang.');
        redirect(url([ADMIN, 'satu_sehat', 'mappingobat']));
      }

      try {
        // Jika mapping sudah pernah dibuat (mis. id_medication masih kosong), lakukan UPDATE,
        // bukan INSERT, supaya tidak terjadi error duplicate key (SQLSTATE 23000).
        $cek_mapping = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $data_obat['kode_brng'])->oneArray();
        if ($cek_mapping) {
          $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $data_obat['kode_brng'])->update($data_obat);
          $this->notify('success', 'Mapping obat telah disimpan');
        } else {
          $query = $this->db('mlite_satu_sehat_mapping_obat')->save($data_obat);
          if ($query) {
            $this->notify('success', 'Mapping obat telah disimpan');
          } else {
            $this->notify('danger', 'Mapping obat gagal disimpan');
          }
        }
      } catch (\Throwable $e) {
        $this->notify('danger', 'Mapping obat gagal disimpan: ' . $e->getMessage());
      }
    }

    // if (isset($_POST['update'])) {
    //   $query = $this->db('mlite_satu_sehat_mapping_obat')
    //     ->where('kode_brng', $_POST['kode_brng'])
    //     ->save(
    //       [
    //         'obat_code' => $_POST['select_kfa'],
    //         'obat_system' => '',
    //         'obat_display' => $cari_obat['result']['name'],
    //         'type' => $_POST['type']  
    //       ]
    //     );
    //   if ($query) {
    //     $this->notify('success', 'Mapping obat telah disimpan');
    //   }
    // }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_obat')
        ->where('kode_brng', $_POST['kode_brng'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping obat telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingobat']));
  }

  public function getBunban($periode = '')
  {
    $this->_addHeaderFiles();
    if ($periode == '') {
      $periode = date('Y-m-d');
    }
    if (isset($periode) && $periode != '') {
      $periode = $periode;
    }
    $data_response = [];
    $url = url([ADMIN, 'satu_sehat', 'bunban', $periode]);
    $mainMenu = url([ADMIN, 'satu_sehat', 'manage']);
    echo 'Tanggal Yang Dipilih : ' . $periode;
    echo '<br>
            <label for="tanggal">Pilih Tanggal:</label>
            <input type="date" id="tanggal" name="tanggal" required>
            <button type="button" onclick="redirectToDate()">Tampilkan</button>
      

          <script>
            function redirectToDate() {
            let currentLocation = window.location;
            console.log(currentLocation.origin + currentLocation.pathname);
            const params = new URLSearchParams(window.location.search);
             const t = params.get("t");
             console.log(t);
            var baseURL = currentLocation.origin + currentLocation.pathname;
              const dateValue = document.getElementById("tanggal").value;
              if (dateValue) {
                console.log("Redirecting to: " + baseURL + "/satu_sehat/bunban/" + dateValue + "?t=" + t);
                window.location.href = baseURL + "/" + dateValue + "?t=" + t;
              }
              return false;
            }
          </script>';
    echo '<br>';
    $cekbundle = $this->db('mlite_satu_sehat_log')->where('tgl_registrasi', $periode)->where('response', 'Belum')->limit(5)->toArray();
    if (!$cekbundle) {
      $limit = 5;
      $offset = 0;
      if (isset($_GET['offset']) && $_GET['offset'] != '') {
        $offset = $_GET['offset'];
      }
      $result = $this->db('reg_periksa')
        ->select('no_rawat')
        ->where('reg_periksa.tgl_registrasi', $periode)
        ->where('stts', '!=', 'Batal')
        ->limit($limit)
        ->offset($offset)
        ->toArray();
      $no = 1;
      foreach ($result as $row) {
        $no_rawat = $row['no_rawat'];
        $cek_data = $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->oneArray();
        if (!$cek_data) {
          $this->db('mlite_satu_sehat_log')->save([
            'no_rawat' => $no_rawat,
            'tgl_registrasi' => $periode,
            'response' => 'Belum'
          ]);
          echo $no_rawat . "<br>";
          echo "Menyimpan data <br>";
          echo '==========================================<br>';
        } else {
          echo $no . "Sudah Ada<br>";
          echo '==========================================<br>';
        }
        $no++;
      }
      $offset += $limit;
      echo '<script type="text/javascript">
          document.addEventListener("DOMContentLoaded", function(event) { 
          let currentLocation = window.location;
          const params = new URLSearchParams(window.location.search);
          const t = params.get("t");
          let offset = null;
          let nextoffset = 5;
          if (!params.has("offset")) {
            nextoffset = offset + 5;
          } else {
            nextoffset = nextoffset + Number(params.get("offset"));
          }
          var baseURL = currentLocation.origin + currentLocation.pathname;
          const dateValue = document.getElementById("tanggal").value;
            var auto_refresh = setInterval(
              function ()
              {
                console.log(baseURL + "?offset="+ nextoffset +"&t=" + t);
                window.location.href = baseURL + "?offset="+ nextoffset +"&t=" + t;
              }, 30000); // refresh every 10000 milliseconds
          });
          </script>';
    } else {
      foreach ($cekbundle as $row) {
        $no_rawat = $row['no_rawat'];
        $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
        $row['response'] = null;
        if ($mlite_satu_sehat_response['id_encounter'] != '') {
          $row['response'] = $mlite_satu_sehat_response['id_encounter'];
          $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->update([
            'response' => $mlite_satu_sehat_response['id_encounter']
          ]);
        } else {
          $row['response'] = $this->getEncounterBundle(convertNorawat($no_rawat), 'all');
          $response = json_decode(json_encode($row['response']), true);
          if ($response['issue'][0]['severity'] == 'error') {
            $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->update([
              'response' => $response['issue'][0]['details']['text']
            ]);
          }
          ;
          if ($response['entry'][0]['response']['status'] == '201 Created') {
            $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->update([
              'response' => $response['entry'][0]['response']['resourceID']
            ]);
          }
        }
        $row['id_encounter'] = isset_or($mlite_satu_sehat_response['id_encounter'], '');
        $row['id_condition'] = isset_or($mlite_satu_sehat_response['id_condition'], '');
        $row['id_observation_ttvtensi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtensi'], '');
        $row['id_observation_ttvnadi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvnadi'], '');
        $row['id_observation_ttvrespirasi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvrespirasi'], '');
        $row['id_observation_ttvsuhu'] = isset_or($mlite_satu_sehat_response['id_observation_ttvsuhu'], '');
        $row['id_observation_ttvspo2'] = isset_or($mlite_satu_sehat_response['id_observation_ttvspo2'], '');
        $row['id_observation_ttvgcs'] = isset_or($mlite_satu_sehat_response['id_observation_ttvgcs'], '');
        $row['id_observation_ttvtinggi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtinggi'], '');
        $row['id_observation_ttvberat'] = isset_or($mlite_satu_sehat_response['id_observation_ttvberat'], '');
        $row['id_observation_ttvperut'] = isset_or($mlite_satu_sehat_response['id_observation_ttvperut'], '');
        $row['id_observation_ttvkesadaran'] = isset_or($mlite_satu_sehat_response['id_observation_ttvkesadaran'], '');
        $row['id_procedure'] = isset_or($mlite_satu_sehat_response['id_procedure'], '');
        $row['id_composition'] = isset_or($mlite_satu_sehat_response['id_composition'], '');
        $row['id_composition_gizi'] = isset_or($mlite_satu_sehat_response['id_composition_gizi'], '');
        $data_response[] = $row;
      }
      $json = json_encode($data_response);
      $return = json_decode($json, true);
      foreach ($return as $value) {
        echo '<br>';
        echo 'Encounter : ' . $value['id_encounter'] . '<br>';
        echo 'Condition : ' . $value['id_condition'] . '<br>';
        echo 'Procedure : ' . $value['id_procedure'] . '<br>';
        echo 'Nadi : ' . $value['id_observation_ttvnadi'] . '<br>';
        echo 'Respirasi : ' . $value['id_observation_ttvrespirasi'] . '<br>';
        echo 'Suhu : ' . $value['id_observation_ttvsuhu'] . '<br>';
        // echo 'Poli : '.$this->core->getPoliklinikInfo('nm_poli',$value['kd_poli']);
        echo '<br>';
        echo 'Nama Pasien : ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $value['no_rawat']));
        echo '<br>';
        echo 'No Rawat : ' . $value['no_rawat'];
        echo '<br>';
        echo (json_encode($value['response']) == null) ? '' : json_encode($value['response']);
        echo '<br>';
        echo '==========================================';
      }
      echo '<br>';
      echo '<br>';
      echo '<script type="text/javascript">
      document.addEventListener("DOMContentLoaded", function(event) { 
        let currentLocation = window.location;
          const params = new URLSearchParams(window.location.search);
          var baseURL = currentLocation.origin + currentLocation.pathname;
          const dateValue = document.getElementById("tanggal").value;
          const t = params.get("t");
          let offset = null;
          let nextoffset = 5;
          let url = null
          if (!params.has("offset")) {
            nextoffset = offset + 5;
            url = baseURL + "?offset="+ nextoffset +"&t=" + t;
          } else {
            nextoffset = params.get("offset");
            url = baseURL + "?offset="+ nextoffset +"&t=" + t;
          }
          
        var auto_refresh = setInterval(
          function ()
          {
            console.log(url);
            window.location.href = url;
          }, 25000); // refresh every 10000 milliseconds
      });
      </script>';
    }
    echo '<a href="' . $mainMenu . '" class="btn btn-primary"> Menu Utama</a>';
    exit();
  }

  public function getResponse()
  {
    $this->_addHeaderFiles();
    $dokter = $this->db('dokter')->where('status', '1')->asc('nm_dokter')->toArray();
    $poliklinik = $this->db('poliklinik')->where('status', '1')->asc('nm_poli')->toArray();
    return $this->draw('response.html', ['dokter_list' => $dokter, 'poli_list' => $poliklinik]);
  }

  public function getStatistik()
  {
    $this->_addHeaderFiles();
    $this->core->addJS(url('assets/jscripts/chart.js'));
    $dokter = $this->db('dokter')->where('status', '1')->asc('nm_dokter')->toArray();
    $poliklinik = $this->db('poliklinik')->where('status', '1')->asc('nm_poli')->toArray();
    $penjab = $this->db('penjab')->where('status', '1')->asc('png_jawab')->toArray();
    return $this->draw('statistik.html', [
      'dokter_list' => $dokter,
      'poli_list' => $poliklinik,
      'penjab_list' => $penjab,
    ]);
  }

  /**
   * Halaman monitoring eksekusi auto-send SATUSEHAT.
   * Menampilkan alur kesiapan sistem, ringkasan run terakhir, daftar kunjungan
   * yang gagal/tertahan, kontrol live runner, serta riwayat eksekusi cron.
   */
  public function getMonitoringAutoSend($preview = null)
  {
    $tableReady = $this->_ensureAutoSendLogTable();

    $auto = [
      'auto_send' => (string) $this->settings('satu_sehat.auto_send'),
      'auto_interval' => (string) $this->settings('satu_sehat.auto_interval'),
      'auto_lookback' => (string) $this->settings('satu_sehat.auto_lookback'),
      'auto_backfill_lookback' => (string) $this->settings('satu_sehat.auto_backfill_lookback'),
      'auto_backfill_max' => (string) $this->settings('satu_sehat.auto_backfill_max'),
      'auto_backfill_at' => (string) $this->settings('satu_sehat.auto_backfill_at'),
      'auto_backfill_until' => (string) $this->settings('satu_sehat.auto_backfill_until'),
      'auto_baseurl' => (string) $this->settings('satu_sehat.auto_baseurl'),
    ];
    if ($auto['auto_interval'] === '' || (int) $auto['auto_interval'] < 1) {
      $auto['auto_interval'] = '15';
    }
    if ($auto['auto_lookback'] === '' || (int) $auto['auto_lookback'] < 1) {
      $auto['auto_lookback'] = '7';
    }
    if ($auto['auto_backfill_lookback'] === '' || (int) $auto['auto_backfill_lookback'] < 2) {
      $auto['auto_backfill_lookback'] = '92';
    }
    if ($auto['auto_backfill_max'] === '' || (int) $auto['auto_backfill_max'] < 1) {
      $auto['auto_backfill_max'] = '300';
    }
    if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $auto['auto_backfill_at'])) {
      $auto['auto_backfill_at'] = '01:00';
    }
    if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $auto['auto_backfill_until'])) {
      $auto['auto_backfill_until'] = '05:00';
    }

    $runs = [];
    $latestVisits = [];
    $latestFailures = [];
    $nextRun = '-';
    $isStale = '0';
    $cronRun = [];

    if ($tableReady) {
      try {
        $runs = $this->db('mlite_satu_sehat_auto_log')->desc('id')->limit(20)->toArray();
        if (!is_array($runs)) {
          $runs = [];
        }
        foreach ($runs as $i => $run) {
          $status = isset($run['status']) ? (string) $run['status'] : '';
          $meta = $this->_autoSendStatusMeta($status);
          $trig = isset($run['triggered_by']) ? (string) $run['triggered_by'] : '';
          $runs[$i]['started_fmt'] = $this->_autoSendDate(isset($run['started_at']) ? $run['started_at'] : '');
          $runs[$i]['finished_fmt'] = $this->_autoSendDate(isset($run['finished_at']) ? $run['finished_at'] : '');
          $runs[$i]['status_label'] = $meta['label'];
          $runs[$i]['status_class'] = $meta['class'];
          $runs[$i]['mode_label'] = (isset($run['mode']) && $run['mode'] === 'dry-run') ? 'Dry-Run' : 'Kirim';
          if ($trig === 'cron') {
            $runs[$i]['trigger_label'] = 'Cron';
          } elseif ($trig === 'backfill') {
            $runs[$i]['trigger_label'] = 'Backfill';
          } elseif ($trig === 'range') {
            $runs[$i]['trigger_label'] = 'Rentang';
          } elseif ($trig === 'web-manual') {
            $runs[$i]['trigger_label'] = 'Web Live';
          } else {
            $runs[$i]['trigger_label'] = 'Manual';
          }
          $runs[$i]['summary_safe'] = htmlspecialchars((string) (isset($run['summary']) ? $run['summary'] : ''), ENT_QUOTES, 'UTF-8');

          // Ekstrak ringkasan no_rawat per baris riwayat agar langsung terlihat & bisa diklik ke Data Response.
          $runDecoded = json_decode((string) (isset($run['details']) ? $run['details'] : ''), true);
          $runVisits = (is_array($runDecoded) && isset($runDecoded['visits']) && is_array($runDecoded['visits'])) ? $runDecoded['visits'] : [];
          $prioritized = [];
          foreach ($runVisits as $rv) {
            if (((int) ($rv['ok'] ?? 0) > 0) || ((int) ($rv['fail'] ?? 0) > 0) || ((int) ($rv['steps'] ?? 0) > 0)) {
              $prioritized[] = $rv;
            }
          }
          if (empty($prioritized)) {
            $prioritized = $runVisits;
          }
          $chips = [];
          foreach (array_slice($prioritized, 0, 3) as $rv) {
            $nr = (string) ($rv['no_rawat'] ?? '');
            if ($nr === '') {
              continue;
            }
            $chips[] = [
              'no_rawat' => htmlspecialchars($nr, ENT_QUOTES, 'UTF-8'),
              'ok' => (int) ($rv['ok'] ?? 0),
              'fail' => (int) ($rv['fail'] ?? 0),
              'response_url' => htmlspecialchars($this->_buildDataResponseLink($nr), ENT_QUOTES, 'UTF-8'),
            ];
          }
          $runs[$i]['visit_chips'] = $chips;
          $runs[$i]['visit_extra'] = max(0, count($prioritized) - count($chips));
          $runs[$i]['visit_total'] = count($runVisits);
          $runs[$i]['has_detail'] = (!empty($runVisits) || !empty($runDecoded['failures'])) ? '1' : '0';
        }

        if (count($runs) > 0) {
          $latest = $runs[0];
          $decoded = json_decode((string) (isset($latest['details']) ? $latest['details'] : ''), true);
          if (is_array($decoded)) {
            if (isset($decoded['visits']) && is_array($decoded['visits'])) {
              foreach ($decoded['visits'] as $v) {
                $rawNr = (string) (isset($v['no_rawat']) ? $v['no_rawat'] : '');
                $latestVisits[] = [
                  'no_rawat' => htmlspecialchars($rawNr, ENT_QUOTES, 'UTF-8'),
                  'response_url' => htmlspecialchars($this->_buildDataResponseLink($rawNr), ENT_QUOTES, 'UTF-8'),
                  'status' => htmlspecialchars((string) (isset($v['status']) ? $v['status'] : ''), ENT_QUOTES, 'UTF-8'),
                  'steps' => (int) (isset($v['steps']) ? $v['steps'] : 0),
                  'ok' => (int) (isset($v['ok']) ? $v['ok'] : 0),
                  'fail' => (int) (isset($v['fail']) ? $v['fail'] : 0),
                  'note' => htmlspecialchars((string) (isset($v['note']) ? $v['note'] : ''), ENT_QUOTES, 'UTF-8'),
                ];
              }
            }
            if (isset($decoded['failures']) && is_array($decoded['failures'])) {
              foreach ($decoded['failures'] as $f) {
                $rawNr = (string) (isset($f['no_rawat']) ? $f['no_rawat'] : '');
                $latestFailures[] = [
                  'no_rawat' => htmlspecialchars($rawNr, ENT_QUOTES, 'UTF-8'),
                  'response_url' => htmlspecialchars($this->_buildDataResponseLink($rawNr), ENT_QUOTES, 'UTF-8'),
                  'type' => htmlspecialchars((string) (isset($f['type']) ? $f['type'] : ''), ENT_QUOTES, 'UTF-8'),
                  'http' => (int) (isset($f['http']) ? $f['http'] : 0),
                  'message' => htmlspecialchars((string) (isset($f['message']) ? $f['message'] : ''), ENT_QUOTES, 'UTF-8'),
                ];
              }
            }
          }
        }

        // Lacak run otomatis khusus pemicu cron agar tidak tertukar dengan tes manual.
        foreach ($runs as $run) {
          if (isset($run['triggered_by']) && $run['triggered_by'] === 'cron' && (!isset($run['mode']) || $run['mode'] !== 'dry-run')) {
            $cronRun = $run;
            break;
          }
        }
        $cronLockActive = $this->_isAutoSendLockActive();
        if (!empty($cronRun['started_at'])) {
          if (isset($cronRun['status']) && $cronRun['status'] === 'running' && $cronLockActive) {
            $nextRun = 'Sedang berjalan';
            $isStale = '0';
          } else {
            $lastTs = strtotime($cronRun['started_at']);
            $interval = (int) $auto['auto_interval'];
            if ($lastTs) {
              $nextRun = date('d/m/Y H:i', $lastTs + ($interval * 60));
              $isStale = (time() - $lastTs) > (($interval * 60) * 2) ? '1' : '0';
            }
          }
        }
      } catch (\Throwable $e) {
        $tableReady = false;
      }
    }

    $previewSafe = [];
    if (is_array($preview)) {
      $previewSafe = [
        'lookback' => (int) (isset($preview['lookback']) ? $preview['lookback'] : 0),
        'candidates' => (int) (isset($preview['candidates']) ? $preview['candidates'] : 0),
        'visits' => [],
      ];
      if (isset($preview['visits']) && is_array($preview['visits'])) {
        foreach ($preview['visits'] as $v) {
          $rawNr = (string) (isset($v['no_rawat']) ? $v['no_rawat'] : '');
          $previewSafe['visits'][] = [
            'no_rawat' => htmlspecialchars($rawNr, ENT_QUOTES, 'UTF-8'),
            'response_url' => htmlspecialchars($this->_buildDataResponseLink($rawNr), ENT_QUOTES, 'UTF-8'),
            'nm_pasien' => htmlspecialchars((string) (isset($v['nm_pasien']) ? $v['nm_pasien'] : ''), ENT_QUOTES, 'UTF-8'),
            'nm_poli' => htmlspecialchars((string) (isset($v['nm_poli']) ? $v['nm_poli'] : ''), ENT_QUOTES, 'UTF-8'),
            'status' => htmlspecialchars((string) (isset($v['status']) ? $v['status'] : ''), ENT_QUOTES, 'UTF-8'),
            'steps' => (int) (isset($v['steps']) ? $v['steps'] : 0),
            'step_labels' => htmlspecialchars((string) (isset($v['step_labels']) ? $v['step_labels'] : ''), ENT_QUOTES, 'UTF-8'),
            'note' => htmlspecialchars((string) (isset($v['note']) ? $v['note'] : ''), ENT_QUOTES, 'UTF-8'),
          ];
        }
      }
    }

    $php = $this->_resolvePhpCliBinary();
    $binName = DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php';
    $phpDisplay = $php !== ''
      ? $php
      : ((defined('PHP_BINDIR') && PHP_BINDIR) ? rtrim((string) PHP_BINDIR, '/\\') . DIRECTORY_SEPARATOR . $binName : 'php');
    $baseDirClean = realpath(BASE_DIR) ?: BASE_DIR;
    $scriptPath = $baseDirClean . DIRECTORY_SEPARATOR . 'cron_satusehat.php';
    $logPath = $baseDirClean . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR . 'satusehat_auto.log';
    $command = $phpDisplay . ' ' . $scriptPath . ' --force --max=5 --trigger=manual';
    $cronCommand = $phpDisplay . ' ' . $scriptPath . ' >> ' . $logPath . ' 2>&1';

    $diag = $this->_buildAutoSendDiagnostics($auto, $tableReady, $runs, $cronRun, $isStale, $php !== '');
    $rangeView = $this->_buildAutoSendRangeView();

    return $this->draw('monitoring.auto.send.html', [
      'auto_settings' => $auto,
      'auto_runs' => $runs,
      'auto_latest_run' => count($runs) > 0 ? $runs[0] : [],
      'auto_cron_run' => $cronRun,
      'auto_latest_visits' => $latestVisits,
      'auto_latest_failures' => $latestFailures,
      'auto_preview' => $previewSafe,
      'auto_table_ready' => $tableReady ? '1' : '0',
      'auto_is_admin' => ($this->core->getUserInfo('role') == 'admin') ? '1' : '0',
      'auto_next_run' => $nextRun,
      'auto_is_stale' => $isStale,
      'auto_command' => $command,
      'auto_cron_command' => $cronCommand,
      'auto_base_dir' => $baseDirClean,
      'auto_php_cli' => $phpDisplay,
      'auto_detected_url' => rtrim((string) url(), '/'),
      'auto_response_url' => url([ADMIN, 'satu_sehat', 'response']),
      'auto_diag' => $diag,
      'auto_range_job' => $rangeView['job'],
      'auto_range_from_options' => $rangeView['from_options'],
      'auto_range_to_options' => $rangeView['to_options'],
    ]);
  }

  public function postRunAutoSendDry()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
      $this->notify('failure', 'Anda tidak memiliki hak akses untuk menjalankan auto-send.');
      redirect(url([ADMIN, 'satu_sehat', 'monitoringautosend']));
    }

    $lookback = (int) $this->settings('satu_sehat.auto_lookback');
    if ($lookback < 1) {
      $lookback = 7;
    }

    return $this->getMonitoringAutoSend($this->_buildAutoSendPreview($lookback, 5));
  }

  public function postRunAutoSend()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
      $this->notify('failure', 'Anda tidak memiliki hak akses untuk menjalankan auto-send.');
      redirect(url([ADMIN, 'satu_sehat', 'monitoringautosend']));
    }

    if (trim((string) $this->settings('satu_sehat.auto_baseurl')) === '') {
      $this->notify('failure', 'Base URL Aplikasi belum diisi. Lengkapi Pengaturan Auto-Send sebelum mengirim.');
      redirect(url([ADMIN, 'satu_sehat', 'monitoringautosend']));
    }

    $php = $this->_resolvePhpCliBinary();
    $script = BASE_DIR . DIRECTORY_SEPARATOR . 'cron_satusehat.php';
    $tmpDir = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp';
    if (!is_dir($tmpDir)) {
      @mkdir($tmpDir, 0775, true);
    }
    $logFile = $tmpDir . DIRECTORY_SEPARATOR . 'satusehat_auto.log';

    $command = '';
    if ($php !== '' && @is_file($php) && @is_file($script)) {
      $command = escapeshellarg($php) . ' ' . escapeshellarg($script)
        . ' --force --max=5 --trigger=manual >> ' . escapeshellarg($logFile) . ' 2>&1';
    }

    $started = false;
    if ($command !== '') {
      if (DIRECTORY_SEPARATOR === '\\') {
        if (function_exists('popen')) {
          $handle = @popen('start /B "" cmd /C ' . escapeshellarg($command), 'r');
          if (is_resource($handle)) {
            @pclose($handle);
            $started = true;
          }
        }
      } else {
        if (function_exists('exec')) {
          @exec($command . ' &');
          $started = true;
        }
      }
    }

    if ($started) {
      $this->notify('success', 'Perintah auto-send dijalankan di latar belakang. Muat ulang halaman beberapa saat lagi untuk melihat hasilnya.');
    } else {
      $manualCommand = 'php ' . escapeshellarg($script) . ' --force --max=5 --trigger=manual';
      $this->notify('failure', 'Eksekusi shell latar belakang dinonaktifkan server. Gunakan tombol Kirim Live (AJAX) atau jalankan manual: ' . $manualCommand);
    }
    redirect(url([ADMIN, 'satu_sehat', 'monitoringautosend']));
  }

  /**
   * Evaluasi seragam response HTTP endpoint /satu-sehat/... untuk cron CLI maupun AJAX live runner.
   *
   * @return array{status:string,http:int,message:string} status: 'ok'|'partial'|'wait'|'fail'
   */
  public static function evaluateAutoSendStepResponse($stepType, $httpCode, $curlErr, $bodyStr)
  {
    $httpCode = (int) $httpCode;
    $curlErr = (string) $curlErr;
    $bodyStr = is_string($bodyStr) ? $bodyStr : '';
    $decoded = json_decode($bodyStr, true);
    $isJson = is_array($decoded);

    if ($stepType === 'rad_image' && $isJson && isset($decoded['status']) && $decoded['status'] === 'pending_image') {
      $waitMsg = isset($decoded['error']) && $decoded['error'] !== ''
        ? (string) $decoded['error']
        : 'Menunggu study DICOM Orthanc';
      return ['status' => 'wait', 'http' => $httpCode, 'message' => $waitMsg];
    }

    $gagalCount = 0;
    $suksesCount = 0;
    if ($isJson) {
      if (isset($decoded['gagal'])) {
        $gagalCount = is_array($decoded['gagal']) ? count($decoded['gagal']) : (int) $decoded['gagal'];
      } elseif (isset($decoded['ringkasan']['gagal'])) {
        $gagalCount = (int) $decoded['ringkasan']['gagal'];
      } elseif (isset($decoded['detail']['gagal']) && is_array($decoded['detail']['gagal'])) {
        $gagalCount = count($decoded['detail']['gagal']);
      }
      if (isset($decoded['sukses'])) {
        $suksesCount = is_array($decoded['sukses']) ? count($decoded['sukses']) : (int) $decoded['sukses'];
      } elseif (isset($decoded['ringkasan']['sukses'])) {
        $suksesCount = (int) $decoded['ringkasan']['sukses'];
      } elseif (isset($decoded['detail']['sukses']) && is_array($decoded['detail']['sukses'])) {
        $suksesCount = count($decoded['detail']['sukses']);
      }
    }
    $batchError = $gagalCount > 0;

    $otherError = !$isJson
      || (isset($decoded['resourceType']) && strtolower((string) $decoded['resourceType']) === 'operationoutcome')
      || (isset($decoded['severity']) && strtolower((string) $decoded['severity']) === 'error')
      || (isset($decoded['error']) && $decoded['error'] !== '' && $decoded['error'] !== null)
      || stripos($bodyStr, 'Fatal error') !== false
      || stripos($bodyStr, 'Uncaught') !== false;

    $httpOk = ($curlErr === '' && $httpCode >= 200 && $httpCode < 300);

    if ($httpOk && !$otherError && !$batchError) {
      $okMsg = (isset($decoded['pesan']) && is_string($decoded['pesan']) && $decoded['pesan'] !== '')
        ? $decoded['pesan']
        : 'OK';
      return ['status' => 'ok', 'http' => $httpCode, 'message' => $okMsg];
    }

    // Sebagian item gagal namun ada yang berhasil (mis. multi-order radiologi):
    // jangan anggap gagal total agar langkah lanjutan (Observation/DiagnosticReport)
    // untuk item yang sudah berhasil tetap dikirim.
    if ($httpOk && !$otherError && $batchError && $suksesCount > 0) {
      $partialMsg = $suksesCount . ' sukses, ' . $gagalCount . ' gagal';
      if (isset($decoded['detail']['gagal'][0])) {
        $firstFail = $decoded['detail']['gagal'][0];
        $partialMsg .= ' (' . (is_scalar($firstFail) ? (string) $firstFail : json_encode($firstFail, JSON_UNESCAPED_UNICODE)) . ')';
      }
      return ['status' => 'partial', 'http' => $httpCode, 'message' => 'Sebagian berhasil: ' . $partialMsg];
    }

    if ($curlErr !== '') {
      $msg = 'cURL error: ' . $curlErr;
    } elseif (!$isJson) {
      $plain = trim(preg_replace('/\s+/', ' ', strip_tags(substr($bodyStr, 0, 220))));
      $msg = '[Non-JSON response HTTP ' . $httpCode . '] ' . $plain;
    } else {
      $parts = [];
      if (isset($decoded['issue'][0]['details']['text'])) {
        $parts[] = (string) $decoded['issue'][0]['details']['text'];
      } elseif (isset($decoded['issue'][0]['diagnostics'])) {
        $parts[] = (string) $decoded['issue'][0]['diagnostics'];
      }
      if (isset($decoded['error']) && $decoded['error'] !== '' && $decoded['error'] !== null) {
        $parts[] = is_scalar($decoded['error']) ? (string) $decoded['error'] : json_encode($decoded['error'], JSON_UNESCAPED_UNICODE);
      }
      if (isset($decoded['detail']['gagal'][0])) {
        $firstFail = $decoded['detail']['gagal'][0];
        $parts[] = is_scalar($firstFail) ? (string) $firstFail : json_encode($firstFail, JSON_UNESCAPED_UNICODE);
      }
      if (empty($parts) && isset($decoded['pesan'])) {
        $parts[] = (string) $decoded['pesan'];
      }
      $snippet = trim(preg_replace('/\s+/', ' ', substr($bodyStr, 0, 240)));
      $msg = !empty($parts) ? implode(' — ', $parts) : $snippet;
      if (strlen($msg) > 320) {
        $msg = substr($msg, 0, 317) . '...';
      }
    }

    return ['status' => 'fail', 'http' => $httpCode, 'message' => $msg];
  }

  private function _requireAdminJson()
  {
    header('Content-Type: application/json; charset=utf-8');
    if ($this->core->getUserInfo('role') != 'admin') {
      http_response_code(403);
      echo json_encode(['status' => 'error', 'message' => 'Akses ditolak (khusus admin).']);
      exit();
    }
  }

  private function _jsonResponse($payload, $httpCode = 200)
  {
    http_response_code((int) $httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
  }

  /**
   * Uji koneksi internal Base URL (/satu-sehat/ping) & validitas Auth Token SATUSEHAT.
   */
  public function postAutoSendCheck()
  {
    $this->_requireAdminJson();

    $baseUrl = rtrim(trim((string) $this->settings('satu_sehat.auto_baseurl')), '/');
    $loopback = ['ok' => false, 'http' => 0, 'latency_ms' => 0, 'message' => 'Base URL Aplikasi belum diisi.'];

    if ($baseUrl !== '') {
      if (!filter_var($baseUrl, FILTER_VALIDATE_URL)) {
        $loopback['message'] = 'Format Base URL tidak valid (harus diawali http:// atau https://).';
      } else {
        $pingUrl = $baseUrl . '/satu-sehat/ping';
        $t0 = microtime(true);
        $ch = curl_init($pingUrl);
        curl_setopt_array($ch, [
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_FOLLOWLOCATION => false,
          CURLOPT_CONNECTTIMEOUT => 8,
          CURLOPT_TIMEOUT => 15,
          CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirectUrl = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $curlErr = curl_error($ch);
        curl_close($ch);
        $latencyMs = (int) round((microtime(true) - $t0) * 1000);

        $loopback['http'] = $httpCode;
        $loopback['latency_ms'] = $latencyMs;

        if ($curlErr !== '') {
          $loopback['message'] = 'Gagal menghubungi ' . $pingUrl . ': ' . $curlErr;
        } elseif ($httpCode >= 300 && $httpCode < 400) {
          $loopback['message'] = 'URL me-redirect (HTTP ' . $httpCode . ')' . ($redirectUrl !== '' ? ' ke ' . $redirectUrl : '') . '. Gunakan URL final di Pengaturan.';
        } else {
          $dec = json_decode(is_string($body) ? $body : '', true);
          if ($httpCode >= 200 && $httpCode < 300 && is_array($dec) && isset($dec['status']) && $dec['status'] === 'ok') {
            $loopback['ok'] = true;
            $loopback['message'] = 'Koneksi internal OK (' . $latencyMs . ' ms, HTTP ' . $httpCode . ').';
          } else {
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags(substr((string) $body, 0, 140))));
            $loopback['message'] = 'Respon tidak sesuai (HTTP ' . $httpCode . '): ' . ($plain !== '' ? $plain : 'kosong');
          }
        }
      }
    }

    $auth = ['ok' => false, 'message' => 'Kredensial SATUSEHAT (clientid/secretkey/authurl) belum lengkap.'];
    if ($this->clientid != '' && $this->secretkey != '' && $this->authurl != '') {
      try {
        $token = $this->getAccessToken();
        if (is_string($token) && $token !== '') {
          $auth['ok'] = true;
          $auth['message'] = 'Token OAuth SATUSEHAT aktif & valid.';
        } else {
          $auth['message'] = 'Gagal memperoleh token dari ' . $this->authurl . ' (cek Client ID / Secret Key / akses internet server).';
        }
      } catch (\Throwable $e) {
        $auth['message'] = 'Error autentikasi SATUSEHAT: ' . $e->getMessage();
      }
    }

    $this->_jsonResponse([
      'status' => ($loopback['ok'] && $auth['ok']) ? 'ok' : 'partial',
      'base_url' => $baseUrl,
      'loopback' => $loopback,
      'auth' => $auth,
    ]);
  }

  /**
   * Ambil rencana antrean Auto-Send untuk dijalankan di browser via AJAX (tanpa butuh exec()).
   */
  public function postAutoSendAjaxPlan()
  {
    $this->_requireAdminJson();

    $mode = (isset($_POST['mode']) && $_POST['mode'] === 'run') ? 'run' : 'dry-run';
    $max = isset($_POST['max']) ? max(1, min(10, (int) $_POST['max'])) : 5;
    $singleTest = isset($_POST['single_test']) && $_POST['single_test'] === '1';
    $lookback = (int) $this->settings('satu_sehat.auto_lookback');
    if ($lookback < 1) {
      $lookback = 7;
    }

    $baseUrl = rtrim(trim((string) $this->settings('satu_sehat.auto_baseurl')), '/');
    if ($mode === 'run' && $baseUrl === '') {
      $this->_jsonResponse(['status' => 'error', 'message' => 'Base URL Aplikasi belum diisi di Pengaturan.'], 400);
    }

    $offset = 0;
    $scanLimit = $singleTest ? 20 : $max;
    $rows = $this->getAutoSendCandidates($lookback, $scanLimit, $offset);
    $totalCandidates = $this->countAutoSendCandidates($lookback);
    $sentCandidates = $this->countAutoSendEncounterSent($lookback);
    $pendingCandidates = max(0, $totalCandidates - $sentCandidates);

    $visits = [];
    $notClosed = 0;
    $sendableCount = 0;

    foreach ($rows as $reg) {
      $noRawat = isset($reg['no_rawat']) ? (string) $reg['no_rawat'] : '';
      if ($noRawat === '') {
        continue;
      }
      $plan = $this->getAutoSendPlan($noRawat);
      if (!is_array($plan)) {
        continue;
      }

      $planStatus = isset($plan['status']) ? (string) $plan['status'] : '';
      $steps = isset($plan['steps']) && is_array($plan['steps']) ? $plan['steps'] : [];
      if ($planStatus === 'not_closed') {
        $notClosed++;
      }

      if ($singleTest && count($steps) === 0) {
        continue;
      }

      $noRm = (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $noRawat);
      $kdPoli = (string) $this->core->getRegPeriksaInfo('kd_poli', $noRawat);
      $nmPasien = $noRm !== '' ? (string) $this->core->getPasienInfo('nm_pasien', $noRm) : '-';
      $nmPoli = $kdPoli !== '' ? (string) $this->core->getPoliklinikInfo('nm_poli', $kdPoli) : '-';
      $tglReg = isset($reg['tgl_registrasi']) ? (string) $reg['tgl_registrasi'] : (string) $this->core->getRegPeriksaInfo('tgl_registrasi', $noRawat);

      $note = count($steps) > 0 ? 'Siap dikirim bertahap' : 'Sudah lengkap / belum ada resource baru';
      if ($planStatus === 'not_closed') {
        $note = 'Belum closing/billing';
      } elseif (count($steps) === 0 && !empty($plan['blockers']) && is_array($plan['blockers'])) {
        $note = implode('; ', $plan['blockers']);
      } elseif (count($steps) > 0 && $planStatus === 'blocked' && !empty($plan['blockers']) && is_array($plan['blockers'])) {
        $note = 'Sebagian tertahan (' . implode('; ', $plan['blockers']) . ')';
      }

      if (count($steps) > 0) {
        $sendableCount++;
      }

      $visits[] = [
        'no_rawat' => $noRawat,
        'tgl_registrasi' => $tglReg,
        'nm_pasien' => $nmPasien,
        'nm_poli' => $nmPoli,
        'status' => $planStatus,
        'note' => $note,
        'steps' => $steps,
      ];

      if ($singleTest && $sendableCount >= 1) {
        break;
      }
    }

    $logId = 0;
    if ($mode === 'run' && $sendableCount > 0 && $this->_ensureAutoSendLogTable()) {
      try {
        $pdo = $this->core->db()->pdo();
        $stmt = $pdo->prepare(
          "INSERT INTO `mlite_satu_sehat_auto_log`
           (`started_at`, `mode`, `triggered_by`, `lookback`, `max_visits`, `status`)
           VALUES (?, 'run', 'web-manual', ?, ?, 'running')"
        );
        $stmt->execute([date('Y-m-d H:i:s'), $lookback, $singleTest ? 1 : $max]);
        $logId = (int) $pdo->lastInsertId();
      } catch (\Throwable $e) {
        $logId = 0;
      }
    }

    $this->_jsonResponse([
      'status' => 'ok',
      'mode' => $mode,
      'single_test' => $singleTest,
      'lookback' => $lookback,
      'max' => $max,
      'offset' => $offset,
      'total_candidates' => $totalCandidates,
      'batch_candidates' => count($rows),
      'sendable_visits' => $sendableCount,
      'not_closed' => $notClosed,
      'log_id' => $logId,
      'visits' => $visits,
    ]);
  }

  /**
   * Eksekusi 1 langkah pengiriman SATUSEHAT untuk AJAX live runner.
   */
  public function postAutoSendAjaxStep()
  {
    $this->_requireAdminJson();

    $stepType = trim((string) ($_POST['type'] ?? ''));
    $relUrl = trim((string) ($_POST['url'] ?? ''));
    $noRawat = trim((string) ($_POST['no_rawat'] ?? ''));
    $baseUrl = rtrim(trim((string) $this->settings('satu_sehat.auto_baseurl')), '/');

    if ($baseUrl === '') {
      $this->_jsonResponse(['status' => 'fail', 'http' => 0, 'message' => 'Base URL Aplikasi kosong.', 'type' => $stepType, 'no_rawat' => $noRawat], 400);
    }
    if (strpos($relUrl, '/satu-sehat/') !== 0 || strpos($relUrl, '..') !== false) {
      $this->_jsonResponse(['status' => 'fail', 'http' => 400, 'message' => 'Path endpoint tidak valid.', 'type' => $stepType, 'no_rawat' => $noRawat], 400);
    }

    $fullUrl = $baseUrl . $relUrl;
    $ch = curl_init($fullUrl);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_TIMEOUT => 120,
      CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $eval = self::evaluateAutoSendStepResponse($stepType, $httpCode, $curlErr, is_string($body) ? $body : '');
    $eval['type'] = $stepType;
    $eval['no_rawat'] = $noRawat;
    $this->_jsonResponse($eval);
  }

  /**
   * Tutup log eksekusi Web Live Runner & perbarui offset bila mode batch.
   */
  public function postAutoSendAjaxFinish()
  {
    $this->_requireAdminJson();

    $logId = (int) ($_POST['log_id'] ?? 0);
    $candidates = max(0, (int) ($_POST['candidates'] ?? 0));
    $visitsCount = max(0, (int) ($_POST['visits_count'] ?? 0));
    $stepsCount = max(0, (int) ($_POST['steps_count'] ?? 0));
    $okCount = max(0, (int) ($_POST['ok_count'] ?? 0));
    $failCount = max(0, (int) ($_POST['fail_count'] ?? 0));
    $notClosed = max(0, (int) ($_POST['not_closed'] ?? 0));
    $offset = max(0, (int) ($_POST['offset'] ?? 0));
    $max = max(1, (int) ($_POST['max'] ?? 5));
    $advanceOffset = isset($_POST['advance_offset']) && $_POST['advance_offset'] === '1';
    $detailsRaw = isset($_POST['details']) ? (string) $_POST['details'] : '{}';
    $detailsDecoded = json_decode($detailsRaw, true);
    if (!is_array($detailsDecoded)) {
      $detailsDecoded = ['offset' => $offset, 'visits' => [], 'failures' => []];
    }

    if ($advanceOffset) {
      $nextOffset = $candidates < $max ? 0 : ($offset + $candidates);
      $tmpDir = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp';
      if (!is_dir($tmpDir)) {
        @mkdir($tmpDir, 0775, true);
      }
      @file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'satusehat_auto.offset', (string) $nextOffset);
    }

    if ($logId > 0) {
      try {
        $logStatus = $failCount > 0 ? 'failed' : 'success';
        $logSummary = "Kunjungan diproses: {$visitsCount}, langkah: {$stepsCount}, berhasil: {$okCount}, gagal: {$failCount}";
        if ($notClosed > 0) {
          $logSummary .= ", belum closing: {$notClosed}";
        }
        $logDetails = json_encode(
          $detailsDecoded,
          JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        $stmt = $this->core->db()->pdo()->prepare(
          "UPDATE `mlite_satu_sehat_auto_log`
           SET `finished_at`=?, `candidates`=?, `visits`=?, `steps`=?, `ok_count`=?,
               `fail_count`=?, `status`=?, `summary`=?, `details`=?
           WHERE `id`=?"
        );
        $stmt->execute([
          date('Y-m-d H:i:s'),
          $candidates,
          $visitsCount,
          $stepsCount,
          $okCount,
          $failCount,
          $logStatus,
          $logSummary,
          $logDetails,
          $logId,
        ]);
      } catch (\Throwable $e) {
      }
    }

    $this->_jsonResponse(['status' => 'ok']);
  }

  public function postAutoSendResetOffset()
  {
    $this->_requireAdminJson();

    $tmpDir = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp';
    if (!is_dir($tmpDir)) {
      @mkdir($tmpDir, 0775, true);
    }
    $ok = @file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'satusehat_auto.offset', '0') !== false;

    // Job rentang bulan menyimpan offset di file JSON; ikut direset agar tombol
    // "Reset Offset" benar-benar mengulang dari kunjungan terbaru.
    $rangeJob = self::readAutoSendRangeJob();
    if (is_array($rangeJob) && self::autoSendRangeJobActive($rangeJob)) {
      $rangeJob['offset'] = 0;
      $rangeJob['processed'] = 0;
      $rangeJob['status'] = 'queued';
      $rangeJob['cancel_requested'] = false;
      self::writeAutoSendRangeJob($rangeJob);
    }

    $this->_jsonResponse([
      'status' => $ok ? 'ok' : 'error',
      'offset' => 0,
      'message' => $ok ? 'Offset antrean direset ke 0 (kunjungan terbaru).' : 'Gagal menulis file tmp/satusehat_auto.offset (cek izin folder tmp/).',
    ], $ok ? 200 : 500);
  }

  /**
   * Perkiraan jumlah kunjungan pada rentang bulan (tanpa mengirim).
   */
  public function postAutoSendRangePreview()
  {
    $this->_requireAdminJson();

    $from = $this->_autoSendParseMonth(isset($_POST['from']) ? $_POST['from'] : '', false);
    $to = $this->_autoSendParseMonth(isset($_POST['to']) ? $_POST['to'] : '', true);
    if ($from === null || $to === null || $from > $to) {
      $this->_jsonResponse(['status' => 'error', 'message' => 'Rentang bulan tidak valid (bulan awal harus <= bulan akhir).'], 400);
    }

    $days = (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1;
    $total = $this->countAutoSendCandidates($days, $from, $to);
    $maxPerNight = (int) $this->settings('satu_sehat.auto_backfill_max');
    if ($maxPerNight < 1) {
      $maxPerNight = 300;
    }
    $nights = $total > 0 ? (int) ceil($total / $maxPerNight) : 0;
    $this->_jsonResponse([
      'status' => 'ok',
      'from' => $from,
      'to' => $to,
      'from_label' => $this->_autoSendMonthLabel(substr($from, 0, 7)),
      'to_label' => $this->_autoSendMonthLabel(substr($to, 0, 7)),
      'days' => $days,
      'total' => $total,
      'max' => $maxPerNight,
      'nights' => $nights,
      'message' => $total . ' kunjungan pada rentang ini.',
    ]);
  }

  /**
   * Buat job kirim rentang bulan. Job dijalankan cron pada jendela backfill.
   */
  public function postAutoSendRangeStart()
  {
    $this->_requireAdminJson();

    $from = $this->_autoSendParseMonth(isset($_POST['from']) ? $_POST['from'] : '', false);
    $to = $this->_autoSendParseMonth(isset($_POST['to']) ? $_POST['to'] : '', true);
    if ($from === null || $to === null || $from > $to) {
      $this->_jsonResponse(['status' => 'error', 'message' => 'Rentang bulan tidak valid (bulan awal harus <= bulan akhir).'], 400);
    }

    $current = self::readAutoSendRangeJob();
    if (is_array($current) && (string) (isset($current['status']) ? $current['status'] : '') === 'running') {
      $this->_jsonResponse([
        'status' => 'error',
        'message' => 'Job rentang masih berjalan. Batalkan dulu sebelum membuat job baru.',
      ], 409);
    }

    $days = (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1;
    $total = $this->countAutoSendCandidates($days, $from, $to);
    $job = [
      'from' => $from,
      'to' => $to,
      'label' => $this->_autoSendMonthLabel(substr($from, 0, 7)) . ' - ' . $this->_autoSendMonthLabel(substr($to, 0, 7)),
      'total' => $total,
      'processed' => 0,
      'offset' => 0,
      'status' => 'queued',
      'cancel_requested' => false,
      'requested_at' => date('Y-m-d H:i:s'),
      'started_at' => null,
      'last_run_at' => null,
      'finished_at' => null,
    ];
    $ok = self::writeAutoSendRangeJob($job);
    $this->_jsonResponse([
      'status' => $ok ? 'ok' : 'error',
      'job' => $job,
      'message' => $ok
        ? 'Job rentang dijadwalkan: ' . $job['label'] . ' (' . $total . ' kunjungan). Menunggu jendela cron malam.'
        : 'Gagal menulis job ke tmp/satusehat_auto.range.json (cek izin folder tmp/).',
    ], $ok ? 200 : 500);
  }

  /**
   * Batalkan job rentang. Jika sedang berjalan, cron berhenti di kunjungan berikutnya.
   */
  public function postAutoSendRangeCancel()
  {
    $this->_requireAdminJson();

    $job = self::readAutoSendRangeJob();
    if (!is_array($job)) {
      $this->_jsonResponse(['status' => 'error', 'message' => 'Tidak ada job rentang untuk dibatalkan.'], 404);
    }

    $job['cancel_requested'] = true;
    if ((string) (isset($job['status']) ? $job['status'] : '') === 'queued') {
      $job['status'] = 'cancelled';
      $job['finished_at'] = date('Y-m-d H:i:s');
    }
    $ok = self::writeAutoSendRangeJob($job);
    $this->_jsonResponse([
      'status' => $ok ? 'ok' : 'error',
      'message' => $ok ? 'Job rentang dibatalkan.' : 'Gagal menulis job ke tmp/satusehat_auto.range.json.',
    ], $ok ? 200 : 500);
  }

  public function postAutoSendTailLog()
  {
    $this->_requireAdminJson();

    $logFile = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR . 'satusehat_auto.log';
    if (!is_file($logFile)) {
      $this->_jsonResponse([
        'status' => 'ok',
        'exists' => false,
        'message' => 'File tmp/satusehat_auto.log belum ada (cron belum pernah menulis log).',
        'content' => '',
      ]);
    }

    $size = @filesize($logFile);
    $mtime = @filemtime($logFile);
    $readBytes = 65536;
    $fp = @fopen($logFile, 'rb');
    $chunk = '';
    if (is_resource($fp)) {
      if ($size !== false && $size > $readBytes) {
        @fseek($fp, -$readBytes, SEEK_END);
      }
      $chunk = (string) @stream_get_contents($fp);
      @fclose($fp);
    }
    $lines = preg_split('/\r\n|\r|\n/', trim($chunk));
    $tail = array_slice((array) $lines, -200);

    $this->_jsonResponse([
      'status' => 'ok',
      'exists' => true,
      'size_kb' => $size !== false ? round($size / 1024, 1) : 0,
      'updated_at' => $mtime ? date('d/m/Y H:i:s', $mtime) : '-',
      'content' => implode("\n", $tail),
    ]);
  }

  /**
   * Ambil rincian kunjungan & kegagalan dari satu ID riwayat auto-send.
   */
  public function postAutoSendRunDetail()
  {
    $this->_requireAdminJson();

    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
      $this->_jsonResponse(['status' => 'error', 'message' => 'ID eksekusi tidak valid.'], 400);
    }

    $run = $this->db('mlite_satu_sehat_auto_log')->where('id', $id)->oneArray();
    if (!is_array($run) || empty($run)) {
      $this->_jsonResponse(['status' => 'error', 'message' => 'Riwayat tidak ditemukan.'], 404);
    }

    $decoded = json_decode((string) ($run['details'] ?? ''), true);
    $visits = [];
    if (is_array($decoded) && isset($decoded['visits']) && is_array($decoded['visits'])) {
      foreach ($decoded['visits'] as $v) {
        $nr = (string) ($v['no_rawat'] ?? '');
        $noRm = $nr !== '' ? (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $nr) : '';
        $nmPasien = $noRm !== '' ? (string) $this->core->getPasienInfo('nm_pasien', $noRm) : '-';
        $visits[] = [
          'no_rawat' => $nr,
          'nm_pasien' => $nmPasien,
          'status' => (string) ($v['status'] ?? ''),
          'steps' => (int) ($v['steps'] ?? 0),
          'ok' => (int) ($v['ok'] ?? 0),
          'fail' => (int) ($v['fail'] ?? 0),
          'note' => (string) ($v['note'] ?? ''),
          'response_url' => $this->_buildDataResponseLink($nr),
        ];
      }
    }

    $failures = [];
    if (is_array($decoded) && isset($decoded['failures']) && is_array($decoded['failures'])) {
      foreach ($decoded['failures'] as $f) {
        $nr = (string) ($f['no_rawat'] ?? '');
        $failures[] = [
          'no_rawat' => $nr,
          'type' => (string) ($f['type'] ?? ''),
          'http' => (int) ($f['http'] ?? 0),
          'message' => (string) ($f['message'] ?? ''),
          'response_url' => $this->_buildDataResponseLink($nr),
        ];
      }
    }

    $this->_jsonResponse([
      'status' => 'ok',
      'run' => [
        'id' => (int) $run['id'],
        'started_fmt' => $this->_autoSendDate($run['started_at'] ?? ''),
        'finished_fmt' => $this->_autoSendDate($run['finished_at'] ?? ''),
        'mode' => (string) ($run['mode'] ?? ''),
        'triggered_by' => (string) ($run['triggered_by'] ?? ''),
        'summary' => (string) ($run['summary'] ?? ''),
      ],
      'visits' => $visits,
      'failures' => $failures,
    ]);
  }

  private function _extractDateFromNoRawat($noRawat)
  {
    $nr = trim((string) $noRawat);
    if (preg_match('#^(\d{4})/(\d{2})/(\d{2})/#', $nr, $m)) {
      return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    if ($nr !== '') {
      $tgl = (string) $this->core->getRegPeriksaInfo('tgl_registrasi', $nr);
      if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        return $tgl;
      }
    }
    return '';
  }

  private function _buildDataResponseLink($noRawat, $tgl = '')
  {
    $base = (string) url([ADMIN, 'satu_sehat', 'response']);
    $sep = (strpos($base, '?') !== false) ? '&' : '?';
    if ($tgl === '') {
      $tgl = $this->_extractDateFromNoRawat($noRawat);
    }
    $params = [];
    if ($tgl !== '') {
      $params['tanggal_awal'] = $tgl;
      $params['tanggal_akhir'] = $tgl;
    }
    if ($noRawat !== '') {
      $params['search'] = $noRawat;
    }
    return !empty($params) ? ($base . $sep . http_build_query($params)) : $base;
  }

  private function _ensureAutoSendLogTable()
  {
    try {
      $pdo = $this->core->db()->pdo();
      $exists = $pdo->query("SHOW TABLES LIKE 'mlite_satu_sehat_auto_log'")->fetchColumn();
      if ($exists) {
        return true;
      }
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_auto_log` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `started_at` datetime NOT NULL,
            `finished_at` datetime DEFAULT NULL,
            `mode` varchar(20) NOT NULL DEFAULT 'run',
            `triggered_by` varchar(50) DEFAULT NULL,
            `lookback` int(11) NOT NULL DEFAULT 0,
            `max_visits` int(11) NOT NULL DEFAULT 0,
            `candidates` int(11) NOT NULL DEFAULT 0,
            `visits` int(11) NOT NULL DEFAULT 0,
            `steps` int(11) NOT NULL DEFAULT 0,
            `ok_count` int(11) NOT NULL DEFAULT 0,
            `fail_count` int(11) NOT NULL DEFAULT 0,
            `status` varchar(20) NOT NULL DEFAULT 'running',
            `summary` text DEFAULT NULL,
            `details` longtext DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `started_at` (`started_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
      );
      return true;
    } catch (\Throwable $e) {
      return false;
    }
  }

  private function _autoSendCandidatesUnionSql($until = null)
  {
    $until = $until !== null ? trim((string) $until) : '';
    $u1 = $until !== '' ? " AND r.`tgl_registrasi` <= :until1" : '';
    $u2 = $until !== '' ? " AND r.`tgl_registrasi` <= :until2" : '';
    $u3 = $until !== '' ? " AND r.`tgl_registrasi` <= :until3" : '';
    return "(SELECT DISTINCT r.`no_rawat`, r.`tgl_registrasi` FROM `reg_periksa` r
              JOIN `mlite_billing` b ON b.`no_rawat` = r.`no_rawat`
              WHERE r.`tgl_registrasi` >= :cutoff1 AND r.`stts` != 'Batal'
                AND b.`tgl_billing` IS NOT NULL AND b.`tgl_billing` != '0000-00-00'{$u1})
            UNION
            (SELECT DISTINCT r.`no_rawat`, r.`tgl_registrasi` FROM `reg_periksa` r
              JOIN `kamar_inap` ki ON ki.`no_rawat` = r.`no_rawat`
              WHERE r.`tgl_registrasi` >= :cutoff2 AND r.`stts` != 'Batal'
                AND ki.`tgl_keluar` IS NOT NULL AND ki.`tgl_keluar` != '0000-00-00'{$u2})
            UNION
            (SELECT DISTINCT r.`no_rawat`, r.`tgl_registrasi` FROM `reg_periksa` r
              JOIN `pemeriksaan_ralan` pr ON pr.`no_rawat` = r.`no_rawat`
              WHERE r.`tgl_registrasi` >= :cutoff3 AND r.`stts` != 'Batal'
                AND r.`status_lanjut` = 'Ralan'
                AND pr.`tgl_perawatan` IS NOT NULL AND pr.`tgl_perawatan` != '0000-00-00'{$u3})";
  }

  public function countAutoSendCandidates($lookback, $from = null, $to = null)
  {
    $lookback = max(1, (int) $lookback);
    $cutoff = ($from !== null && $from !== '')
      ? (string) $from
      : date('Y-m-d', strtotime('-' . ($lookback - 1) . ' days'));
    $until = ($to !== null && $to !== '') ? (string) $to : null;
    try {
      $sql = "SELECT COUNT(*) FROM (" . $this->_autoSendCandidatesUnionSql($until) . ") AS u";
      $stmt = $this->core->db()->pdo()->prepare($sql);
      $params = [':cutoff1' => $cutoff, ':cutoff2' => $cutoff, ':cutoff3' => $cutoff];
      if ($until !== null) {
        $params[':until1'] = $until;
        $params[':until2'] = $until;
        $params[':until3'] = $until;
      }
      $stmt->execute($params);
      return (int) $stmt->fetchColumn();
    } catch (\Throwable $e) {
      return 0;
    }
  }

  public function countAutoSendEncounterSent($lookback)
  {
    $lookback = max(1, (int) $lookback);
    $cutoff = date('Y-m-d', strtotime('-' . ($lookback - 1) . ' days'));
    try {
      $sql = "SELECT COUNT(*) FROM (" . $this->_autoSendCandidatesUnionSql() . ") AS u
              JOIN `mlite_satu_sehat_response` sr ON sr.`no_rawat` = u.`no_rawat`
              WHERE sr.`id_encounter` IS NOT NULL AND sr.`id_encounter` != ''";
      $stmt = $this->core->db()->pdo()->prepare($sql);
      $stmt->execute([':cutoff1' => $cutoff, ':cutoff2' => $cutoff, ':cutoff3' => $cutoff]);
      return (int) $stmt->fetchColumn();
    } catch (\Throwable $e) {
      return 0;
    }
  }

  /**
   * Ambil daftar kandidat no_rawat yang sudah punya sinyal closing dalam rentang lookback.
   * Dipakai bersama oleh cron CLI dan Dry-Run di halaman monitoring agar urut & filternya seragam.
   *
   * @param int $lookback Jumlah hari ke belakang.
   * @param int $max Jumlah kunjungan maksimum per panggilan.
   * @param int $offsetUsed Offset yang benar-benar dipakai (by-ref).
   * @param string|null $offsetFile Path file offset; null = offset normal.
   * @param string|null $from Tanggal awal (Y-m-d) untuk mode rentang.
   * @param string|null $to Tanggal akhir (Y-m-d) untuk mode rentang.
   * @param int|null $offsetStart Offset eksplisit (dipakai job rentang bulan).
   * @return array<int, array<string, mixed>>
   */
  public function getAutoSendCandidates($lookback, $max, &$offsetUsed = 0, $offsetFile = null, $from = null, $to = null, $offsetStart = null)
  {
    $lookback = max(1, (int) $lookback);
    $max = max(1, (int) $max);
    $cutoff = ($from !== null && $from !== '')
      ? (string) $from
      : date('Y-m-d', strtotime('-' . ($lookback - 1) . ' days'));
    $until = ($to !== null && $to !== '') ? (string) $to : null;

    $offset = 0;
    if ($offsetStart !== null) {
      $offset = max(0, (int) $offsetStart);
    } else {
      if ($offsetFile === null || $offsetFile === '') {
        $offsetFile = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR . 'satusehat_auto.offset';
      }
      if (is_file($offsetFile)) {
        $offset = max(0, (int) @file_get_contents($offsetFile));
      }
    }

    $unionSql = $this->_autoSendCandidatesUnionSql($until);
    $runQuery = function ($queryOffset) use ($cutoff, $until, $max, $unionSql) {
      $sql = "SELECT u.`no_rawat`, u.`tgl_registrasi` FROM (" . $unionSql . ") AS u
              ORDER BY u.`tgl_registrasi` DESC, u.`no_rawat` DESC
              LIMIT " . (int) $queryOffset . ", " . $max;

      $stmt = $this->core->db()->pdo()->prepare($sql);
      $params = [':cutoff1' => $cutoff, ':cutoff2' => $cutoff, ':cutoff3' => $cutoff];
      if ($until !== null) {
        $params[':until1'] = $until;
        $params[':until2'] = $until;
        $params[':until3'] = $until;
      }
      $stmt->execute($params);
      $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      return is_array($rows) ? $rows : [];
    };

    $rows = $runQuery($offset);
    // Mode rentang punya offset stabil: jangan berputar balik ke awal saat
    // offset melewati ujung (itu tanda rentang selesai, bukan perlu ulang).
    if (count($rows) === 0 && $offset > 0 && $offsetStart === null) {
      $offset = 0;
      $rows = $runQuery(0);
    }
    $offsetUsed = $offset;
    return $rows;
  }

  private function _getAutoSendCandidates($lookback, $max)
  {
    $offsetUsed = 0;
    return $this->getAutoSendCandidates($lookback, $max, $offsetUsed);
  }

  public static function autoSendRangeJobFile()
  {
    return BASE_DIR . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR . 'satusehat_auto.range.json';
  }

  public static function readAutoSendRangeJob()
  {
    $file = self::autoSendRangeJobFile();
    if (!is_file($file)) {
      return null;
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw) || trim($raw) === '') {
      return null;
    }
    // Toleransi file yang ditulis dengan BOM UTF-8 (mis. dari editor Windows).
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $job = json_decode($raw, true);
    return is_array($job) ? $job : null;
  }

  public static function writeAutoSendRangeJob($job)
  {
    if (!is_array($job)) {
      return false;
    }
    $file = self::autoSendRangeJobFile();
    $dir = dirname($file);
    if (!is_dir($dir)) {
      @mkdir($dir, 0775, true);
    }
    $json = json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($json)) {
      return false;
    }
    return @file_put_contents($file, $json, LOCK_EX) !== false;
  }

  public static function autoSendRangeJobActive($job)
  {
    return is_array($job)
      && in_array((string) (isset($job['status']) ? $job['status'] : ''), ['queued', 'running'], true);
  }

  private function _autoSendParseMonth($val, $endOfMonth = false)
  {
    $val = trim((string) $val);
    if (!preg_match('/^(\d{4})-(\d{2})$/', $val, $m)) {
      return null;
    }
    $y = (int) $m[1];
    $mo = (int) $m[2];
    if ($y < 2000 || $y > 2100 || $mo < 1 || $mo > 12) {
      return null;
    }
    $first = sprintf('%04d-%02d-01', $y, $mo);
    return $endOfMonth ? date('Y-m-t', strtotime($first)) : $first;
  }

  private function _autoSendMonthLabel($ym)
  {
    $names = [
      1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
      'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $ym = trim((string) $ym);
    if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
      return $ym;
    }
    $mo = (int) $m[2];
    return (isset($names[$mo]) ? $names[$mo] : $mo) . ' ' . $m[1];
  }

  /**
   * Data panel "Kirim Rentang Bulan": job aktif + daftar pilihan bulan.
   */
  private function _buildAutoSendRangeView()
  {
    $job = self::readAutoSendRangeJob();
    $view = [];
    if (is_array($job)) {
      $status = (string) (isset($job['status']) ? $job['status'] : '');
      $labels = [
        'queued' => 'Menunggu jendela',
        'running' => 'Berjalan',
        'done' => 'Selesai',
        'cancelled' => 'Dibatalkan',
      ];
      $classes = [
        'queued' => 'info',
        'running' => 'info',
        'done' => 'success',
        'cancelled' => 'warning',
      ];
      $total = max(0, (int) (isset($job['total']) ? $job['total'] : 0));
      $processed = max(0, (int) (isset($job['processed']) ? $job['processed'] : 0));
      if ($status === 'done' && $total > 0) {
        $processed = $total;
      }
      $view = [
        'from' => (string) (isset($job['from']) ? $job['from'] : ''),
        'to' => (string) (isset($job['to']) ? $job['to'] : ''),
        'from_label' => $this->_autoSendMonthLabel(substr((string) (isset($job['from']) ? $job['from'] : ''), 0, 7)),
        'to_label' => $this->_autoSendMonthLabel(substr((string) (isset($job['to']) ? $job['to'] : ''), 0, 7)),
        'status' => $status,
        'status_label' => isset($labels[$status]) ? $labels[$status] : $status,
        'status_class' => isset($classes[$status]) ? $classes[$status] : 'default',
        'total' => $total,
        'processed' => $processed,
        'percent' => $total > 0 ? min(100, (int) round($processed / $total * 100)) : 0,
        'requested_at' => (string) (isset($job['requested_at']) ? $job['requested_at'] : ''),
        'last_run_at' => (string) (isset($job['last_run_at']) ? $job['last_run_at'] : ''),
        'finished_at' => (string) (isset($job['finished_at']) ? $job['finished_at'] : ''),
        'active' => self::autoSendRangeJobActive($job) ? '1' : '0',
      ];
    }

    $minYm = date('Y-m');
    try {
      $min = $this->core->db()->pdo()->query("SELECT MIN(`tgl_registrasi`) FROM `reg_periksa`")->fetchColumn();
      if ($min && $min !== '0000-00-00') {
        $minYm = substr((string) $min, 0, 7);
      }
    } catch (\Throwable $e) {
    }
    $floorYm = date('Y-m', strtotime('-35 months'));
    if ($minYm < $floorYm) {
      $minYm = $floorYm;
    }
    if ($minYm > date('Y-m')) {
      $minYm = date('Y-m');
    }

    $defaultTo = date('Y-m');
    $defaultFrom = date('Y-m', strtotime('-2 months'));
    if ($defaultFrom < $minYm) {
      $defaultFrom = $minYm;
    }
    $selectedFrom = !empty($view['from']) ? substr($view['from'], 0, 7) : $defaultFrom;
    $selectedTo = !empty($view['to']) ? substr($view['to'], 0, 7) : $defaultTo;

    $renderOptions = function ($selected) use ($minYm) {
      $out = '';
      $y = (int) date('Y');
      $m = (int) date('n');
      for ($i = 0; $i < 36; $i++) {
        $ym = sprintf('%04d-%02d', $y, $m);
        if ($ym < $minYm) {
          break;
        }
        $sel = ($ym === $selected) ? ' selected' : '';
        $out .= '<option value="' . $ym . '"' . $sel . '>' . $this->_autoSendMonthLabel($ym) . '</option>';
        $m--;
        if ($m < 1) {
          $m = 12;
          $y--;
        }
      }
      return $out;
    };

    return [
      'job' => $view,
      'from_options' => $renderOptions($selectedFrom),
      'to_options' => $renderOptions($selectedTo),
    ];
  }

  private function _isAutoSendLockActive()
  {
    $lockFile = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR . 'satusehat_auto.lock';
    if (!is_file($lockFile)) {
      return false;
    }
    $lh = @fopen($lockFile, 'c');
    if ($lh === false) {
      return false;
    }
    $locked = false;
    if (!@flock($lh, LOCK_EX | LOCK_NB)) {
      $locked = true;
    } else {
      @flock($lh, LOCK_UN);
    }
    @fclose($lh);
    return $locked;
  }

  private function _buildAutoSendDiagnostics($auto, $tableReady, $runs, $cronRun, $isStale, $phpCliExists)
  {
    $lookback = (int) $auto['auto_lookback'];
    $interval = (int) $auto['auto_interval'];

    $credOk = ($this->organizationid != '' && $this->clientid != '' && $this->secretkey != '' && $this->authurl != '' && $this->fhirurl != '');
    $praktisiCount = 0;
    $lokasiCount = 0;
    try {
      $pdo = $this->core->db()->pdo();
      $praktisiCount = (int) $pdo->query("SELECT COUNT(*) FROM `mlite_satu_sehat_mapping_praktisi` WHERE `practitioner_id` IS NOT NULL AND `practitioner_id` != ''")->fetchColumn();
      $lokasiCount = (int) $pdo->query("SELECT COUNT(*) FROM `mlite_satu_sehat_lokasi` WHERE `id_lokasi_satusehat` IS NOT NULL AND `id_lokasi_satusehat` != ''")->fetchColumn();
    } catch (\Throwable $e) {
    }

    $step1Status = (!$credOk || $praktisiCount === 0 || $lokasiCount === 0) ? ($credOk ? 'warn' : 'fail') : 'ok';
    $step1Note = !$credOk
      ? 'Organization ID, Client ID, Secret Key, Auth URL, atau FHIR URL masih kosong.'
      : "Kredensial terisi · {$praktisiCount} praktisi & {$lokasiCount} lokasi terpetakan.";

    $baseUrl = trim((string) $auto['auto_baseurl']);
    $baseValid = $baseUrl !== '' && filter_var($baseUrl, FILTER_VALIDATE_URL) !== false;
    $step2Status = $baseValid ? 'ok' : 'fail';
    $step2Note = $baseValid
      ? 'Base URL terpasang. Klik "Tes Koneksi & Token" untuk pastikan tidak redirect/terblokir.'
      : 'Base URL Aplikasi belum diisi atau format URL tidak valid.';

    $tmpDir = BASE_DIR . DIRECTORY_SEPARATOR . 'tmp';
    $tmpWritable = is_dir($tmpDir) && @is_writable($tmpDir);
    $offsetFile = $tmpDir . DIRECTORY_SEPARATOR . 'satusehat_auto.offset';
    $offsetVal = is_file($offsetFile) ? max(0, (int) @file_get_contents($offsetFile)) : 0;
    $totalCandidates = $this->countAutoSendCandidates($lookback);
    $sentCandidates = $this->countAutoSendEncounterSent($lookback);
    $pendingCandidates = max(0, $totalCandidates - $sentCandidates);
    $lockActive = $this->_isAutoSendLockActive();
    $shellExecOk = DIRECTORY_SEPARATOR === '\\' ? function_exists('popen') : function_exists('exec');

    $step3Status = ($tableReady && $tmpWritable) ? 'ok' : 'fail';
    $step3Note = ($tableReady ? 'Tabel log OK' : 'Tabel log belum ada')
      . ' · ' . ($tmpWritable ? 'tmp/ writable' : 'tmp/ belum bisa ditulis')
      . " · Antrean: {$totalCandidates} kunjungan (offset {$offsetVal})"
      . ($lockActive ? ' · Lock sedang aktif' : '');

    $hasTestRun = false;
    $hasSuccessRun = false;
    foreach ((array) $runs as $r) {
      if (isset($r['status']) && in_array($r['status'], ['success', 'failed', 'dry-run'], true)) {
        $hasTestRun = true;
      }
      if (isset($r['status']) && $r['status'] === 'success' && (int) ($r['ok_count'] ?? 0) > 0) {
        $hasSuccessRun = true;
      }
    }
    $step4Status = $hasSuccessRun ? 'ok' : ($hasTestRun ? 'warn' : 'pending');
    $step4Note = $hasSuccessRun
      ? 'Sudah teruji mengirim ke SATUSEHAT.'
      : ($hasTestRun ? 'Sudah pernah dijalankan; pastikan ada kunjungan berhasil (+ OK).' : 'Belum pernah uji kirim. Klik "Cek Antrean" lalu "Uji 1 Kunjungan".');

    $cronActive = !empty($cronRun);
    $cronRunningNow = $cronActive && isset($cronRun['status']) && $cronRun['status'] === 'running' && $lockActive;
    $autoEnabled = $auto['auto_send'] === '1';
    if ($autoEnabled && $cronRunningNow) {
      $step5Status = 'ok';
      $step5Note = 'Cron sedang aktif bekerja sejak ' . $cronRun['started_fmt'] . '.';
    } elseif ($autoEnabled && $cronActive && $isStale !== '1') {
      $step5Status = 'ok';
      $step5Note = 'Berjalan otomatis oleh Cron (terakhir ' . $cronRun['started_fmt'] . ').';
    } elseif ($autoEnabled && $cronActive && $isStale === '1') {
      $step5Status = 'warn';
      $step5Note = 'Cron pernah jalan (' . $cronRun['started_fmt'] . '), namun terlambat > ' . ($interval * 2) . ' menit.';
    } elseif ($autoEnabled) {
      $step5Status = 'warn';
      $step5Note = 'Auto-Send aktif, menunggu jadwal Cron SLEMP berjalan pertama kali.';
    } else {
      $step5Status = 'pending';
      $step5Note = 'Auto-Send masih Nonaktif. Aktifkan di Pengaturan & pasang Cron SLEMP setelah uji 1 kunjungan berhasil.';
    }

    $nextActionTitle = 'Semua Tahap Siap & Berjalan Otomatis';
    $nextActionBody = 'Cron otomatis aktif dan melaporkan eksekusi terbaru sesuai interval. Pantau daftar kegagalan secara berkala.';
    $nextActionType = 'success';
    if ($step1Status !== 'ok') {
      $nextActionTitle = 'Langkah Berikutnya: Lengkapi Kredensial & Mapping SATUSEHAT';
      $nextActionBody = $step1Note;
      $nextActionType = 'danger';
    } elseif ($step2Status !== 'ok') {
      $nextActionTitle = 'Langkah Berikutnya: Isi Base URL Aplikasi di Pengaturan';
      $nextActionBody = $step2Note;
      $nextActionType = 'danger';
    } elseif ($step3Status !== 'ok') {
      $nextActionTitle = 'Langkah Berikutnya: Perbaiki Izin Folder tmp/ & Tabel Log';
      $nextActionBody = $step3Note;
      $nextActionType = 'warning';
    } elseif (!$hasSuccessRun && !$cronActive) {
      $nextActionTitle = 'Langkah Berikutnya: Tes Koneksi & Uji Kirim 1 Kunjungan';
      $nextActionBody = 'Klik "Tes Koneksi & Token", lalu klik "Cek Antrean" dan "Uji Kirim 1 Kunjungan" langsung dari halaman ini.';
      $nextActionType = 'info';
    } elseif (!$autoEnabled) {
      $nextActionTitle = 'Langkah Berikutnya: Aktifkan Auto-Send di Pengaturan';
      $nextActionBody = 'Ubah "Kirim Otomatis (Auto-Send)" menjadi Aktif agar cron SLEMP tidak berhenti saat jadwal berjalan.';
      $nextActionType = 'warning';
    } elseif (!$cronActive) {
      $nextActionTitle = 'Langkah Berikutnya: Pasang Cron di SLEMP Panel';
      $nextActionBody = 'Salin perintah Cron SLEMP di bawah, pasang sebagai Shell Script tiap ' . $interval . ' menit, lalu tunggu 1 siklus atau klik Execute di SLEMP.';
      $nextActionType = 'warning';
    } elseif ($cronRunningNow) {
      $nextActionTitle = 'Semua Tahap Siap & Cron Sedang Berjalan';
      $nextActionBody = 'Batch cron SLEMP sejak ' . $cronRun['started_fmt'] . ' sedang memproses antrean di latar belakang (Lock aktif). Jadwal berikutnya otomatis lanjut setelah batch ini selesai.';
      $nextActionType = 'success';
    } elseif ($isStale === '1') {
      $nextActionTitle = 'Perhatian: Jadwal Cron Terlambat';
      $nextActionBody = $step5Note . ' Periksa menu Cron di SLEMP Panel dan cek isi log lewat tombol "Lihat Log Cron".';
      $nextActionType = 'danger';
    }

    return [
      'total_candidates' => $totalCandidates,
      'sent_candidates' => $sentCandidates,
      'pending_candidates' => $pendingCandidates,
      'offset' => $offsetVal,
      'tmp_writable' => $tmpWritable ? '1' : '0',
      'lock_active' => $lockActive ? '1' : '0',
      'shell_exec_ok' => ($shellExecOk && $phpCliExists) ? '1' : '0',
      'next_action_title' => $nextActionTitle,
      'next_action_body' => $nextActionBody,
      'next_action_type' => $nextActionType,
      'steps' => [
        ['no' => 1, 'title' => 'Kredensial & Mapping', 'status' => $step1Status, 'note' => $step1Note],
        ['no' => 2, 'title' => 'Base URL & Koneksi', 'status' => $step2Status, 'note' => $step2Note],
        ['no' => 3, 'title' => 'Izin tmp/ & Antrean', 'status' => $step3Status, 'note' => $step3Note],
        ['no' => 4, 'title' => 'Uji Pengiriman', 'status' => $step4Status, 'note' => $step4Note],
        ['no' => 5, 'title' => 'Cron Otomatis SLEMP', 'status' => $step5Status, 'note' => $step5Note],
      ],
    ];
  }

  private function _buildAutoSendPreview($lookback, $max)
  {
    $rows = $this->_getAutoSendCandidates($lookback, $max);
    $visits = [];

    foreach ($rows as $reg) {
      $noRawat = isset($reg['no_rawat']) ? $reg['no_rawat'] : '';
      if ($noRawat === '') {
        continue;
      }
      $plan = $this->getAutoSendPlan($noRawat);
      if (!is_array($plan)) {
        continue;
      }
      $planStatus = isset($plan['status']) ? (string) $plan['status'] : '';
      $stepList = isset($plan['steps']) && is_array($plan['steps']) ? $plan['steps'] : [];
      $steps = count($stepList);
      $stepLabels = implode(', ', array_map(function ($s) {
        return isset($s['type']) ? (string) $s['type'] : '';
      }, $stepList));
      $noRm = (string) $this->core->getRegPeriksaInfo('no_rkm_medis', $noRawat);
      $kdPoli = (string) $this->core->getRegPeriksaInfo('kd_poli', $noRawat);
      $nmPasien = $noRm !== '' ? (string) $this->core->getPasienInfo('nm_pasien', $noRm) : '-';
      $nmPoli = $kdPoli !== '' ? (string) $this->core->getPoliklinikInfo('nm_poli', $kdPoli) : '-';
      $note = $steps > 0 ? 'Siap dikirim bertahap' : 'Tidak ada langkah yang siap';
      if ($planStatus === 'not_closed') {
        $note = 'Belum closing/billing';
      } elseif ($steps === 0 && !empty($plan['blockers']) && is_array($plan['blockers'])) {
        $note = implode('; ', $plan['blockers']);
      } elseif ($steps > 0 && $planStatus === 'blocked' && !empty($plan['blockers']) && is_array($plan['blockers'])) {
        $note = 'Sebagian tertahan: ' . implode('; ', $plan['blockers']);
      }
      $visits[] = [
        'no_rawat' => $noRawat,
        'nm_pasien' => $nmPasien,
        'nm_poli' => $nmPoli,
        'status' => $planStatus,
        'steps' => $steps,
        'step_labels' => $stepLabels !== '' ? $stepLabels : '-',
        'note' => $note,
      ];
    }

    return [
      'lookback' => (int) $lookback,
      'candidates' => count($rows),
      'visits' => $visits,
    ];
  }

  private function _autoSendStatusMeta($status)
  {
    switch ((string) $status) {
      case 'success':
        return ['label' => 'Sukses', 'class' => 'success'];
      case 'failed':
        return ['label' => 'Ada Gagal', 'class' => 'danger'];
      case 'dry-run':
        return ['label' => 'Dry-Run', 'class' => 'info'];
      case 'running':
        return ['label' => 'Berjalan', 'class' => 'warning'];
      default:
        return ['label' => $status !== '' ? ucfirst((string) $status) : '-', 'class' => 'default'];
    }
  }

  private function _autoSendDate($value)
  {
    if ($value === null || $value === '' || $value === '0000-00-00 00:00:00') {
      return '-';
    }
    $ts = strtotime((string) $value);
    return $ts ? date('d/m/Y H:i', $ts) : '-';
  }

  private function _isEmptyTtvValue($rawVal, $numericOnly = false)
  {
    if ($rawVal === null) {
      return true;
    }
    $s = trim((string) $rawVal);
    if ($s === '') {
      return true;
    }
    $low = strtolower($s);
    if (in_array($low, ['-', '--', '---', '_', 'tak', 't.a.k', 'tdk', 'tidak', 'tidak ada', 'null', 'n/a', 'na'], true)) {
      return true;
    }
    if ($numericOnly) {
      $norm = str_replace(',', '.', $s);
      if (!preg_match('/^-?\d+(?:\.\d+)?/', $norm)) {
        return true;
      }
    }
    return false;
  }

  private function _parseTtvNumericValue($rawVal)
  {
    $norm = str_replace(',', '.', trim((string) $rawVal));
    if (preg_match('/^-?\d+(?:\.\d+)?/', $norm, $m)) {
      return (strpos($m[0], '.') !== false) ? (float) $m[0] : (int) $m[0];
    }
    return intval($rawVal);
  }

  private function _resolvePhpCliBinary()
  {
    $binName = DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php';
    $candidates = [];
    if (defined('PHP_BINDIR') && PHP_BINDIR) {
      $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . $binName;
    }
    if (defined('PHP_BINARY') && PHP_BINARY) {
      $base = strtolower(basename(PHP_BINARY));
      if (strpos($base, 'php') === 0 && strpos($base, 'fpm') === false && strpos($base, 'cgi') === false) {
        $candidates[] = PHP_BINARY;
      }
      $candidates[] = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . $binName;
      // Pada PHP-FPM panel Linux (mis. SLEMP / aaPanel), binary berada di .../sbin/php-fpm sedangkan CLI di .../bin/php.
      if (strtolower(basename(dirname(PHP_BINARY))) === 'sbin') {
        $candidates[] = dirname(dirname(PHP_BINARY)) . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $binName;
      }
    }
    foreach ($candidates as $candidate) {
      if (@is_file($candidate)) {
        return $candidate;
      }
    }
    return '';
  }

  /**
   * Hitung status per item/resource Satu Sehat untuk satu baris (satu kunjungan).
   * Status yang mungkin: done (terkirim), pending (belum terkirim & data siap),
   * partial (sebagian item detail terkirim), empty (tidak ada data sumber),
   * blocked (masalah: belum closing / mapping belum dikonfigurasi).
   */
  private function _computeItemStates($row)
  {
    $s = [];
    $p = isset($row['pemeriksaan']) && is_array($row['pemeriksaan']) ? $row['pemeriksaan'] : [];

    // Encounter & Diagnosa
    $encBlocked = ($row['tgl_pulang'] == '' || $row['tgl_pulang'] === null)
      || $row['praktisi_id'] == '' || $row['id_organisasi'] == '' || $row['id_lokasi'] == '';
    $s['encounter'] = $row['id_encounter'] != '' ? 'done' : ($encBlocked ? 'blocked' : 'ready');

    $condTotal = (int) isset_or($row['condition_total'], 0);
    $condSent = (int) isset_or($row['condition_sent'], 0);
    if ($condTotal > 0) {
      if ($condSent >= $condTotal) {
        $s['condition'] = 'done';
      } elseif ($condSent > 0) {
        $s['condition'] = 'partial';
      } else {
        $s['condition'] = 'ready';
      }
    } else {
      $s['condition'] = $row['id_condition'] != '' ? 'done'
        : (empty($row['diagnosa_pasien']) ? 'empty' : 'ready');
    }

    $penilaian = trim((string) isset_or($row['clinical_impression'], ''));
    $s['clinical_impression'] = $row['id_clinical_impression'] != '' ? 'done'
      : ($penilaian === '' ? 'empty' : 'ready');

    // Vital signs (Observation)
    $ttvMap = [
      'obs_tensi'     => ['id_observation_ttvtensi', 'tensi', false],
      'obs_nadi'      => ['id_observation_ttvnadi', 'nadi', true],
      'obs_rr'        => ['id_observation_ttvrespirasi', 'respirasi', true],
      'obs_suhu'      => ['id_observation_ttvsuhu', 'suhu_tubuh', true],
      'obs_spo2'      => ['id_observation_ttvspo2', 'spo2', true],
      'obs_gcs'       => ['id_observation_ttvgcs', 'gcs', false],
      'obs_tinggi'    => ['id_observation_ttvtinggi', 'tinggi', true],
      'obs_berat'     => ['id_observation_ttvberat', 'berat', true],
      'obs_perut'     => ['id_observation_ttvperut', 'lingkar_perut', true],
      'obs_kesadaran' => ['id_observation_ttvkesadaran', 'kesadaran', false],
    ];
    foreach ($ttvMap as $key => $cfg) {
      $idVal = isset_or($row[$cfg[0]], '');
      $srcVal = array_key_exists($cfg[1], $p) ? $p[$cfg[1]] : null;
      if ($idVal !== '') {
        $s[$key] = 'done';
      } elseif ($this->_isEmptyTtvValue($srcVal, $cfg[2])) {
        $s[$key] = 'empty';
      } else {
        $s[$key] = 'ready';
      }
    }

    // Klinis
    $procTotal = (int) isset_or($row['procedure_total'], 0);
    $procSent = (int) isset_or($row['procedure_sent'], 0);
    if ($procTotal > 0) {
      if ($procSent >= $procTotal) {
        $s['procedure'] = 'done';
      } elseif ($procSent > 0) {
        $s['procedure'] = 'partial';
      } else {
        $s['procedure'] = 'ready';
      }
    } else {
      $s['procedure'] = $row['id_procedure'] != '' ? 'done'
        : (empty($row['prosedur_pasien']) ? 'empty' : 'ready');
    }

    $adi_instr = is_array($row['adime_gizi']) ? trim((string) isset_or($row['adime_gizi']['instruksi'], '')) : '';
    $s['composition'] = $row['id_composition_gizi'] != '' ? 'done'
      : ($adi_instr === '' ? 'empty' : 'ready');

    $s['vaksin'] = $row['id_immunization'] != '' ? 'done'
      : (empty($row['immunization']) ? 'empty' : 'ready');

    // Obat (per item detail, fallback ke kolom agregat)
    $medItems = is_array($row['med_items']) ? $row['med_items'] : [];
    $medTotal = (int) isset_or($row['med_total'], 0);
    if ($medTotal === 0 && count($medItems) > 0) {
      $medTotal = count($medItems);
    }
    $medDefs = [
      'med_req'  => ['id_medication_request',  'id_medication_request',  'medication_request'],
      'med_disp' => ['id_medication_dispense', 'id_medication_dispense', 'medication_dispense'],
      'med_stmt' => ['id_medication_statement', 'id_medication_statement', 'medication_statement'],
    ];
    foreach ($medDefs as $key => $cfg) {
      $idVal = isset_or($row[$cfg[0]], '');
      if ($medTotal === 0) {
        if ($idVal !== '') {
          $s[$key] = 'done';
        } elseif (isset_or($row[$cfg[2]], '') !== '') {
          $s[$key] = 'ready';
        } else {
          $s[$key] = 'empty';
        }
        continue;
      }
      $mapped = 0;
      $sent = 0;
      $hasNoMap = false;
      foreach ($medItems as $mi) {
        if (isset_or($mi['status'], '') === 'no_mapping') {
          $hasNoMap = true;
          continue;
        }
        $mapped++;
        if (isset_or($mi[$cfg[1]], '') !== '') {
          $sent++;
        }
      }
      if ($mapped === 0) {
        $s[$key] = 'blocked';
      } elseif ($sent >= $mapped) {
        $s[$key] = 'done';
      } elseif ($sent === 0) {
        $s[$key] = $hasNoMap ? 'blocked' : 'ready';
      } else {
        $s[$key] = 'partial';
      }
    }

    // Helper untuk detail ber-item (rad & lab)
    $detailState = function ($total, $items, $field) {
      $total = (int) $total;
      $items = is_array($items) ? $items : [];
      if ($total === 0 && count($items) > 0) {
        $total = count($items);
      }
      if ($total === 0) {
        return 'empty';
      }
      $mapped = 0;
      $sent = 0;
      $hasNoMap = false;
      foreach ($items as $it) {
        if (isset_or($it['status'], '') === 'no_mapping') {
          $hasNoMap = true;
          continue;
        }
        $mapped++;
        if (isset_or($it[$field], '') !== '') {
          $sent++;
        }
      }
      if ($mapped === 0) {
        return 'blocked';
      }
      if ($sent >= $mapped) {
        return 'done';
      }
      if ($sent === 0) {
        return $hasNoMap ? 'blocked' : 'ready';
      }
      return 'partial';
    };

    // Radiologi
    $radItems = isset_or($row['rad_items'], []);
    $radTotal = (int) isset_or($row['rad_total'], 0);
    $radDefs = [
      'rad_req'  => 'id_service_request',
      'rad_spec' => 'id_specimen',
      'rad_obs'  => 'id_observation',
      'rad_diag' => 'id_diagnostic',
    ];
    foreach ($radDefs as $key => $field) {
      $s[$key] = $detailState($radTotal, $radItems, $field);
    }
    $s['imaging'] = $row['id_imaging_study'] != '' ? 'done'
      : (empty($row['imaging_study_radiologi']) ? 'empty' : 'ready');

    // Laboratorium
    $labItems = isset_or($row['lab_items'], []);
    $labTotal = (int) isset_or($row['lab_total'], 0);
    $labDefs = [
      'lab_req'  => 'id_service_request',
      'lab_spec' => 'id_specimen',
      'lab_obs'  => 'id_observation',
      'lab_diag' => 'id_diagnostic',
    ];
    foreach ($labDefs as $key => $field) {
      $s[$key] = $detailState($labTotal, $labItems, $field);
    }

    // Odontogram & OHIS (detail tabel gigi: item gg_NN / ohis_total)
    $odItems = isset($row['od_items']) && is_array($row['od_items']) ? $row['od_items'] : [];
    $ggItems = [];
    $ohisRow = null;
    foreach ($odItems as $od) {
      $itm = isset_or($od['item'], '');
      if (strpos($itm, 'gg_') === 0) {
        $ggItems[] = $od;
      } elseif ($itm === 'ohis_total') {
        $ohisRow = $od;
      }
    }
    if (count($ggItems) === 0) {
      $s['odontogram'] = 'empty';
    } else {
      $ggState = $detailState(count($ggItems), $ggItems, 'id_observation');
      $s['odontogram'] = $ggState === 'blocked' ? 'ready' : $ggState;
    }
    if ($ohisRow === null) {
      $s['ohis'] = 'empty';
    } elseif (isset_or($ohisRow['id_observation'], '') !== '') {
      $s['ohis'] = 'done';
    } else {
      $s['ohis'] = 'ready';
    }

    // Lainnya
    $s['careplan'] = $row['id_careplan'] != '' ? 'done'
      : (empty($row['care_plan']) ? 'empty' : 'ready');

    $s['allergy'] = $row['id_allergy'] != '' ? 'done'
      : (empty($row['allergy']) ? 'empty' : 'ready');

    $s['questionnaire'] = $row['id_questionnaire'] != '' ? 'done'
      : (empty($row['questionnaire']) ? 'empty' : 'ready');

    // Modul gabungan SE 8399/2026 (dipakai drill-down dari halaman Statistik)
    $s['se_encounter_finished'] = !empty($row['encounter_finished']) ? 'done'
      : ($row['id_encounter'] != '' ? 'ready' : 'blocked');

    $obsKeys = ['obs_tensi', 'obs_nadi', 'obs_rr', 'obs_suhu', 'obs_spo2', 'obs_gcs', 'obs_tinggi', 'obs_berat', 'obs_perut', 'obs_kesadaran'];
    $obsAnyDone = false;
    $obsAnyReady = false;
    foreach ($obsKeys as $ok) {
      if (isset($s[$ok]) && $s[$ok] === 'done') {
        $obsAnyDone = true;
        break;
      }
      if (isset($s[$ok]) && $s[$ok] === 'ready') {
        $obsAnyReady = true;
      }
    }
    $s['se_observation'] = $obsAnyDone ? 'done' : ($obsAnyReady ? 'ready' : 'empty');

    $needLabSe = $labTotal > 0 || !empty($row['permintaan_lab']['noorder'])
      || $row['id_lab_pk_request'] != '' || $row['id_lab_pk_specimen'] != '' || $row['id_lab_pk_diagnostic'] != '';
    $needRadSe = $radTotal > 0 || !empty($row['permintaan_radiologi']['noorder'])
      || $row['id_rad_request'] != '' || $row['id_rad_diagnostic'] != '' || $row['id_imaging_study'] != '';

    $combineSe = function ($needLab, $labState, $labIdFallback, $needRad, $radState, $radIdFallback) {
      if (!$needLab && !$needRad) {
        return 'empty';
      }
      $parts = [];
      if ($needLab) {
        $st = $labIdFallback !== '' ? 'done' : ($labState === 'empty' ? 'ready' : $labState);
        $parts[] = $st;
      }
      if ($needRad) {
        $st = $radIdFallback !== '' ? 'done' : ($radState === 'empty' ? 'ready' : $radState);
        $parts[] = $st;
      }
      $allDone = true;
      $anyDone = false;
      $anyBlocked = false;
      $anyPartial = false;
      foreach ($parts as $pt) {
        if ($pt !== 'done') {
          $allDone = false;
        } else {
          $anyDone = true;
        }
        if ($pt === 'blocked') $anyBlocked = true;
        if ($pt === 'partial') $anyPartial = true;
      }
      if ($allDone) return 'done';
      if ($anyDone || $anyPartial) return 'partial';
      if ($anyBlocked) return 'blocked';
      return 'ready';
    };

    $s['se_service_request'] = $combineSe(
      $needLabSe,
      isset_or($s['lab_req'], 'empty'),
      isset_or($row['id_lab_pk_request'], ''),
      $needRadSe,
      isset_or($s['rad_req'], 'empty'),
      isset_or($row['id_rad_request'], '')
    );

    $s['se_diagnostic_report'] = $combineSe(
      $needLabSe,
      isset_or($s['lab_diag'], 'empty'),
      isset_or($row['id_lab_pk_diagnostic'], ''),
      $needRadSe,
      isset_or($s['rad_diag'], 'empty'),
      isset_or($row['id_rad_diagnostic'], '')
    );

    $s['se_imaging'] = $row['id_imaging_study'] != '' ? 'done'
      : ($needRadSe ? (!empty($row['imaging_study_radiologi']) ? 'ready' : 'blocked') : 'empty');

    $s['resume_medis'] = $row['id_composition'] != '' ? 'done'
      : ($row['id_encounter'] != '' ? 'ready' : ($encBlocked ? 'blocked' : 'ready'));

    return $s;
  }

  /**
   * Peta kategori -> daftar id item (untuk filter per kategori).
   */
  private function _itemCategories()
  {
    return [
      'cat_encounter' => ['encounter', 'condition', 'clinical_impression'],
      'cat_vital'     => ['obs_tensi', 'obs_nadi', 'obs_rr', 'obs_suhu', 'obs_spo2', 'obs_gcs', 'obs_tinggi', 'obs_berat', 'obs_perut', 'obs_kesadaran'],
      'cat_klinis'    => ['procedure', 'composition', 'vaksin'],
      'cat_obat'      => ['med_req', 'med_disp', 'med_stmt'],
      'cat_radiologi' => ['rad_req', 'rad_spec', 'rad_obs', 'rad_diag', 'imaging'],
      'cat_lab'       => ['lab_req', 'lab_spec', 'lab_obs', 'lab_diag'],
      'cat_gigi'      => ['odontogram', 'ohis'],
      'cat_lainnya'   => ['careplan', 'allergy', 'questionnaire'],
    ];
  }

  /**
   * Gabungkan status item menjadi satu status kategori.
   * Prioritas: blocked > partial > ready > done > empty.
   */
  private function _computeCategoryStates($itemStates)
  {
    $result = [];
    foreach ($this->_itemCategories() as $cat => $items) {
      $states = [];
      foreach ($items as $it) {
        $states[] = isset($itemStates[$it]) ? $itemStates[$it] : 'empty';
      }
      if (in_array('blocked', $states, true)) {
        $result[$cat] = 'blocked';
      } elseif (in_array('partial', $states, true)) {
        $result[$cat] = 'partial';
      } elseif (in_array('ready', $states, true)) {
        $result[$cat] = 'ready';
      } elseif (in_array('done', $states, true)) {
        $result[$cat] = 'done';
      } else {
        $result[$cat] = 'empty';
      }
    }
    return $result;
  }

  public function postResponseApi()
  {
    $this->_addHeaderFiles();
    // Ambil rentang tanggal dari query string
    $start_date = isset($_GET['tanggal_awal']) && $_GET['tanggal_awal'] !== '' ? $_GET['tanggal_awal'] : date('Y-m-d');
    $end_date = isset($_GET['tanggal_akhir']) && $_GET['tanggal_akhir'] !== '' ? $_GET['tanggal_akhir'] : $start_date;

    // Validasi format YYYY-MM-DD
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
      $start_date = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
      $end_date = $start_date;
    }
    // Pastikan urutan start <= end
    if ($start_date > $end_date) {
      $tmp = $start_date;
      $start_date = $end_date;
      $end_date = $tmp;
    }

    $start = intval($_POST['start'] ?? 0);
    $length = intval($_POST['length'] ?? 10);
    $draw = intval($_POST['draw'] ?? 1); // untuk datatables tracking

    $searchTerm = $_POST['search']['value'] ?? '';

    // Filter status (all | not_sent | ready | sent | blocked)
    $statusFilter = $_GET['status_filter'] ?? $_POST['status_filter'] ?? '';

    // Filter per item (item_filter = id item, item_state = ready/unsent/sent/partial/empty/blocked)
    $itemFilter = $_GET['item_filter'] ?? $_POST['item_filter'] ?? '';
    $itemState = $_GET['item_state'] ?? $_POST['item_state'] ?? '';

    // Filter layanan (all | ralan | igd | ranap)
    $layananFilter = $_GET['layanan_filter'] ?? $_POST['layanan_filter'] ?? '';
    // Filter tambahan (selaras dengan halaman Statistik untuk drill-down)
    $filterPoli = $_GET['filter_poli'] ?? $_POST['filter_poli'] ?? '';
    $filterDokter = $_GET['filter_dokter'] ?? $_POST['filter_dokter'] ?? '';
    $filterBayar = $_GET['filter_bayar'] ?? $_POST['filter_bayar'] ?? '';
    $filterPenjab = $_GET['filter_penjab'] ?? $_POST['filter_penjab'] ?? '';
    $igd = $this->settings->get('settings.igd') ?: 'UGD';

    $bpjsCodes = [];
    if ($filterPenjab === '__bpjs__' || $filterPenjab === '__non_bpjs__') {
      foreach ($this->db('penjab')->toArray() as $pj) {
        if (stripos((string) isset_or($pj['png_jawab'], ''), 'bpjs') !== false) {
          $bpjsCodes[] = $pj['kd_pj'];
        }
      }
    }

    $applyExtraFilters = function ($q) use ($layananFilter, $igd, $filterPoli, $filterDokter, $filterBayar, $filterPenjab, $bpjsCodes) {
      if ($layananFilter === 'ralan') {
        $q->where('reg_periksa.status_lanjut', 'Ralan')->where('reg_periksa.kd_poli', '!=', $igd);
      } elseif ($layananFilter === 'igd') {
        $q->where('reg_periksa.kd_poli', $igd);
      } elseif ($layananFilter === 'ranap') {
        $q->where('reg_periksa.status_lanjut', 'Ranap');
      }
      if ($filterPoli !== '') {
        $q->where('reg_periksa.kd_poli', $filterPoli);
      }
      if ($filterDokter !== '') {
        $q->where('reg_periksa.kd_dokter', $filterDokter);
      }
      if ($filterBayar === 'Sudah Bayar' || $filterBayar === 'Belum Bayar') {
        $q->where('reg_periksa.status_bayar', $filterBayar);
      }
      if ($filterPenjab === '__bpjs__') {
        if (!empty($bpjsCodes)) {
          $q->in('reg_periksa.kd_pj', $bpjsCodes);
        } else {
          $q->where('reg_periksa.kd_pj', '__NONE__');
        }
      } elseif ($filterPenjab === '__non_bpjs__') {
        if (!empty($bpjsCodes)) {
          $q->notIn('reg_periksa.kd_pj', $bpjsCodes);
        }
      } elseif ($filterPenjab !== '') {
        $q->where('reg_periksa.kd_pj', $filterPenjab);
      }
    };

    $totalQuery = $this->db('reg_periksa')
      ->where('reg_periksa.tgl_registrasi', '>=', $start_date)
      ->where('reg_periksa.tgl_registrasi', '<=', $end_date)
      ->where('stts', '!=', 'Batal');
    $applyExtraFilters($totalQuery);

    $total = $totalQuery->count();

    $query = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
      ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
      ->leftJoin('pegawai', 'pegawai.nik = reg_periksa.kd_dokter')
      ->where('reg_periksa.tgl_registrasi', '>=', $start_date)
      ->where('reg_periksa.tgl_registrasi', '<=', $end_date)
      ->where('stts', '!=', 'Batal');
    $applyExtraFilters($query);

    if ($searchTerm) {
      $query->where(function ($q) use ($searchTerm) {
        $q->where('reg_periksa.no_rawat', 'LIKE', "%$searchTerm%")
          ->orWhere('reg_periksa.no_rkm_medis', 'LIKE', "%$searchTerm%")
          ->orWhere('reg_periksa.tgl_registrasi', 'LIKE', "%$searchTerm%")
          ->orWhere('pasien.nm_pasien', 'LIKE', "%$searchTerm%")
          ->orWhere('pasien.no_ktp', 'LIKE', "%$searchTerm%")
          ->orWhere('dokter.nm_dokter', 'LIKE', "%$searchTerm%")
          ->orWhere('reg_periksa.kd_dokter', 'LIKE', "%$searchTerm%")
          ->orWhere('pegawai.no_ktp', 'LIKE', "%$searchTerm%");
      });
    }

    $filteredTotal = $query->count();

    $query_data = $query->select(['reg_periksa.*', 'nm_pasien' => 'pasien.nm_pasien', 'no_ktp_pasien' => 'pasien.no_ktp', 'nm_dokter' => 'dokter.nm_dokter', 'no_ktp_dokter' => 'pegawai.no_ktp'])
      ->toArray();

    $data_response = [];

    // Cek apakah tabel detail lab sudah ada (mencegah halaman error total jika migrasi belum dijalankan)
    $lab_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_lab_response')->where('no_rawat', '')->count();
    } catch (Throwable $e) {
      $lab_table_ok = false;
    }

    // Cek apakah tabel detail medication sudah ada
    $med_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_med_response')->where('no_rawat', '')->count();
    } catch (Throwable $e) {
      $med_table_ok = false;
    }

    // Cek apakah tabel detail radiologi sudah ada
    $rad_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_rad_response')->where('no_rawat', '')->count();
    } catch (Throwable $e) {
      $rad_table_ok = false;
    }

    // Cek apakah tabel detail odontogram/OHIS sudah ada
    $gigi_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', '')->count();
    } catch (Throwable $e) {
      $gigi_table_ok = false;
    }

    // Preload status Encounter finished (batch agar tidak N+1)
    $enc_finish_set = [];
    if (!empty($query_data)) {
      try {
        $nrList = array_values(array_unique(array_column($query_data, 'no_rawat')));
        foreach (array_chunk($nrList, 500) as $ch) {
          foreach ($this->db('mlite_satu_sehat_encounter_status')->where('no_rawat', 'in', $ch)->where('status', 'finished')->toArray() as $ef) {
            $enc_finish_set[$ef['no_rawat']] = true;
          }
        }
      } catch (Throwable $e) {
        $enc_finish_set = [];
      }
    }

    foreach ($query_data as $row) {
      $row['encounter_finished'] = isset($enc_finish_set[$row['no_rawat']]) ? 1 : 0;

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $row['no_rawat'])->oneArray();
      $row['no_rawat_converted'] = convertNoRawat($row['no_rawat']);
      $row['nm_poli'] = $this->core->getPoliklinikInfo('nm_poli', $row['kd_poli']);

      $praktisi_id = $this->db('mlite_satu_sehat_mapping_praktisi')->where('kd_dokter', $row['kd_dokter'])->oneArray();
      $row['praktisi_id'] = (is_array($praktisi_id) && isset($praktisi_id['practitioner_id'])) ? $praktisi_id['practitioner_id'] : '';

      $orig_kd_poli = $row['kd_poli'];
      $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $row['no_rawat'])->oneArray();

      $pemeriksaan_resolved = $this->resolvePemeriksaanPasien($row['no_rawat'], $row['status_lanjut'], $orig_kd_poli);

      $row['tgl_pulang'] = isset_or($mlite_billing['tgl_billing'], isset_or($pemeriksaan_resolved['tgl_perawatan'], ''));

      if ($row['status_lanjut'] == 'Ranap') {
        $row['kd_kamar'] = $this->core->getKamarInapInfo('kd_kamar', $row['no_rawat']);
        $row['kd_poli'] = $this->core->getKamarInfo('kd_bangsal', $row['kd_kamar']);
        $row['nm_poli'] = $this->core->getBangsalInfo('nm_bangsal', $row['kd_poli']);
        $kamar_inap = $this->db('kamar_inap')->where('no_rawat', $row['no_rawat'])->desc('tgl_keluar')->oneArray();
        if ($kamar_inap && !empty($kamar_inap['tgl_keluar']) && $kamar_inap['tgl_keluar'] != '0000-00-00') {
          $row['tgl_pulang'] = $kamar_inap['tgl_keluar'];
        }
      }

      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $row['kd_poli'])->oneArray();
      if (!$mlite_satu_sehat_lokasi && $row['status_lanjut'] == 'Ranap') {
        $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', 'RANAP')->oneArray();
      }
      $row['id_organisasi'] = isset_or($mlite_satu_sehat_lokasi['id_organisasi_satusehat'], '');
      $row['id_lokasi'] = isset_or($mlite_satu_sehat_lokasi['id_lokasi_satusehat'], '');

      $row['pemeriksaan'] = $pemeriksaan_resolved;

      $row['diagnosa_pasien'] = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $row['no_rawat'])
        ->where('diagnosa_pasien.status', $row['status_lanjut'])
        ->where('prioritas', '1')
        ->oneArray();

      if (!$row['diagnosa_pasien']) {
        $row['diagnosa_pasien'] = $this->db('diagnosa_pasien')
          ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
          ->where('no_rawat', $row['no_rawat'])
          ->oneArray();
      }

      $row['prosedur_pasien'] = $this->db('prosedur_pasien')
        ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
        ->where('no_rawat', $row['no_rawat'])
        ->where('prosedur_pasien.status', $row['status_lanjut'])
        ->where('prioritas', '1')
        ->oneArray();

      if (!$row['prosedur_pasien']) {
        $row['prosedur_pasien'] = $this->db('prosedur_pasien')
          ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
          ->where('no_rawat', $row['no_rawat'])
          ->oneArray();
      }

      $row['adime_gizi'] = $this->db('catatan_adime_gizi')
        ->where('no_rawat', $row['no_rawat'])->oneArray();
      $row['adime_gizi_instruksi'] = is_array($row['adime_gizi'])
        ? trim((string) isset_or($row['adime_gizi']['instruksi'], ''))
        : '';

      $row['immunization'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep=resep_obat.no_resep')
        ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng=resep_dokter.kode_brng')
        ->where('mlite_satu_sehat_mapping_obat.type', 'vaksin')
        ->where('no_rawat', $row['no_rawat'])->oneArray();

      $row['clinical_impression'] = isset_or($row['pemeriksaan']['penilaian'], '');

      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $row['no_rawat'])->oneArray();

      $row['medication_request'] = isset_or($row['medications']['tgl_peresepan'], '');

      $row['medication_dispense'] = isset_or($row['medications']['tgl_perawatan'], '');

      $row['medication_statement'] = isset_or($row['medications']['tgl_penyerahan'], '');

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $row['no_rawat'])
        ->oneArray();

      $row['service_request_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_permintaan'], '');

      $row['specimen_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_sampel'], '');

      $row['observation_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_hasil'], '');

      $row['diagnostic_report_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_hasil'], '');

      $pacs_study = $this->db('mlite_mini_pacs_study')
        ->where('no_rawat', $row['no_rawat'])
        ->oneArray();
      $row['imaging_study_radiologi'] = isset($pacs_study['id']) ? $pacs_study['id'] : null;

      $row['permintaan_lab'] = $this->db('permintaan_lab')
        ->where('no_rawat', $row['no_rawat'])
        ->oneArray();

      $row['lab_total'] = 0;
      if (!empty($row['permintaan_lab']['noorder'])) {
        $row['lab_total'] = (int) $this->db('permintaan_pemeriksaan_lab')
          ->where('noorder', $row['permintaan_lab']['noorder'])
          ->count();
      }

      $row['service_request_lab_pk'] = isset_or($row['permintaan_lab']['tgl_permintaan'], '');

      $row['service_request_lab_pa'] = isset_or($row['permintaan_lab']['tgl_permintaan'], '');

      $row['service_request_lab_mb'] = isset_or($row['permintaan_lab']['tgl_permintaan'], '');

      $row['specimen_lab_pk'] = isset_or($row['permintaan_lab']['tgl_sampel'], '');

      $row['specimen_lab_pa'] = $row['permintaan_lab'];

      $row['specimen_lab_mb'] = $row['permintaan_lab'];

      $row['observation_lab_pk'] = isset_or($row['permintaan_lab']['tgl_hasil'], '');

      $row['observation_lab_pa'] = $row['permintaan_lab'];

      $row['observation_lab_mb'] = $row['permintaan_lab'];

      $row['diagnostic_report_lab_pk'] = isset_or($row['permintaan_lab']['tgl_hasil'], '');

      $row['diagnostic_report_lab_pa'] = $row['permintaan_lab'];

      $row['diagnostic_report_lab_mb'] = $row['permintaan_lab'];

      $row['care_plan'] = isset_or($row['pemeriksaan']['rtl'], '');

      $allergy_list = [
        [
          'deskripsi' => 'Allergy to food',
          'snomed_ct' => '414285001',
          'icd_10' => 'T78.1',
          'category' => 'food'
        ],
        [
          'deskripsi' => 'Allergy to drug',
          'snomed_ct' => '416098002',
          'icd_10' => 'T88.7',
          'category' => 'medication'
        ],
        [
          'deskripsi' => 'Allergy to nutraceutical',
          'snomed_ct' => '300910009',
          'icd_10' => 'J30.1',
          'category' => 'environment'
        ],
        [
          'deskripsi' => 'Allergy to dust',
          'snomed_ct' => '232350006',
          'icd_10' => 'J30.8',
          'category' => 'environment'
        ],
        [
          'deskripsi' => 'Allergic disposition',
          'snomed_ct' => '609328004',
          'icd_10' => 'T78.4',
          'category' => 'environment'
        ]
      ];

      $allergy_icd10 = array_column($allergy_list, 'icd_10');

      $row['allergy'] = [];

      $allergy_all = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $row['no_rawat'])
        ->where('diagnosa_pasien.status', $row['status_lanjut'])
        ->in('diagnosa_pasien.kd_penyakit', $allergy_icd10)
        ->toArray();

      $allergy_map = array_column($allergy_list, null, 'icd_10');

      foreach ((array) $allergy_all as $ar) {
        $ar = (array) $ar;
        if (!empty($ar) && isset($allergy_map[$ar['kd_penyakit']])) {
          $row['allergy'][] = $allergy_map[$ar['kd_penyakit']];
        }
      }

      $row['questionnaire'] = $this->db('catatan_perawatan')->where('no_rawat', $row['no_rawat'])->where('catatan', 'KPS')->oneArray();

      $row['id_encounter'] = isset_or($mlite_satu_sehat_response['id_encounter'], '');
      $row['id_condition'] = isset_or($mlite_satu_sehat_response['id_condition'], '');
      $row['id_clinical_impression'] = isset_or($mlite_satu_sehat_response['id_clinical_impression'], '');
      $row['id_observation_ttvtensi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtensi'], '');
      $row['id_observation_ttvnadi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvnadi'], '');
      $row['id_observation_ttvrespirasi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvrespirasi'], '');
      $row['id_observation_ttvsuhu'] = isset_or($mlite_satu_sehat_response['id_observation_ttvsuhu'], '');
      $row['id_observation_ttvspo2'] = isset_or($mlite_satu_sehat_response['id_observation_ttvspo2'], '');
      $row['id_observation_ttvgcs'] = isset_or($mlite_satu_sehat_response['id_observation_ttvgcs'], '');
      $row['id_observation_ttvtinggi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtinggi'], '');
      $row['id_observation_ttvberat'] = isset_or($mlite_satu_sehat_response['id_observation_ttvberat'], '');
      $row['id_observation_ttvperut'] = isset_or($mlite_satu_sehat_response['id_observation_ttvperut'], '');
      $row['id_observation_ttvkesadaran'] = isset_or($mlite_satu_sehat_response['id_observation_ttvkesadaran'], '');
      $row['id_procedure'] = isset_or($mlite_satu_sehat_response['id_procedure'], '');
      $row['id_composition'] = isset_or($mlite_satu_sehat_response['id_composition'], '');
      $row['id_composition_gizi'] = isset_or($mlite_satu_sehat_response['id_composition_gizi'], '');
      $row['id_medication_for_request'] = isset_or($mlite_satu_sehat_response['id_medication_for_request'], '');
      $row['id_medication_request'] = isset_or($mlite_satu_sehat_response['id_medication_request'], '');
      $row['id_medication_for_dispense'] = isset_or($mlite_satu_sehat_response['id_medication_for_dispense'], '');
      $row['id_medication_dispense'] = isset_or($mlite_satu_sehat_response['id_medication_dispense'], '');
      $row['id_immunization'] = isset_or($mlite_satu_sehat_response['id_immunization'], '');
      $row['id_procedure'] = isset_or($mlite_satu_sehat_response['id_procedure'], '');
      $row['id_clinical_impression'] = isset_or($mlite_satu_sehat_response['id_clinical_impression'], '');
      $row['id_medication_request'] = isset_or($mlite_satu_sehat_response['id_medication_request'], '');
      $row['id_medication_dispense'] = isset_or($mlite_satu_sehat_response['id_medication_dispense'], '');
      $row['id_medication_statement'] = isset_or($mlite_satu_sehat_response['id_medication_statement'], '');
      $row['id_rad_request'] = isset_or($mlite_satu_sehat_response['id_rad_request'], '');
      $row['id_rad_specimen'] = isset_or($mlite_satu_sehat_response['id_rad_specimen'], '');
      $row['id_rad_observation'] = isset_or($mlite_satu_sehat_response['id_rad_observation'], '');
      $row['id_rad_diagnostic'] = isset_or($mlite_satu_sehat_response['id_rad_diagnostic'], '');
      $row['id_imaging_study'] = isset_or($mlite_satu_sehat_response['id_imaging_study'], '');
      $row['id_lab_pk_request'] = isset_or($mlite_satu_sehat_response['id_lab_pk_request'], '');
      $row['id_service_request_lab_pa'] = isset_or($mlite_satu_sehat_response['id_service_request_lab_pa'], '');
      $row['id_service_request_lab_mb'] = isset_or($mlite_satu_sehat_response['id_service_request_lab_mb'], '');
      $row['id_lab_pk_specimen'] = isset_or($mlite_satu_sehat_response['id_lab_pk_specimen'], '');
      $row['id_specimen_lab_pa'] = isset_or($mlite_satu_sehat_response['id_specimen_lab_pa'], '');
      $row['id_specimen_lab_mb'] = isset_or($mlite_satu_sehat_response['id_specimen_lab_mb'], '');
      $row['id_lab_pk_observation'] = isset_or($mlite_satu_sehat_response['id_lab_pk_observation'], '');
      $row['id_observation_lab_pa'] = isset_or($mlite_satu_sehat_response['id_observation_lab_pa'], '');
      $row['id_observation_lab_mb'] = isset_or($mlite_satu_sehat_response['id_observation_lab_mb'], '');
      $row['id_lab_pk_diagnostic'] = isset_or($mlite_satu_sehat_response['id_lab_pk_diagnostic'], '');
      $row['id_diagnostic_report_lab_pa'] = isset_or($mlite_satu_sehat_response['id_diagnostic_report_lab_pa'], '');
      $row['id_diagnostic_report_lab_mb'] = isset_or($mlite_satu_sehat_response['id_diagnostic_report_lab_mb'], '');
      $row['id_careplan'] = isset_or($mlite_satu_sehat_response['id_careplan'], '');
      $row['id_allergy'] = isset_or($mlite_satu_sehat_response['id_allergy'], '');
      $row['id_questionnaire'] = isset_or($mlite_satu_sehat_response['id_questionnaire'], '');

      // Item pemeriksaan lab beserta status per resource (tabel detail)
      $row['lab_items'] = [];
      $row['lab_total'] = 0;
      if ($lab_table_ok) {
        $row['lab_items'] = $this->db('mlite_satu_sehat_lab_response')
          ->where('no_rawat', $row['no_rawat'])
          ->asc('kd_jenis_prw')
          ->toArray();
        if (!is_array($row['lab_items'])) {
          $row['lab_items'] = [];
        }
        if (!empty($row['permintaan_lab']['noorder'])) {
          $row['lab_total'] = (int) $this->db('permintaan_pemeriksaan_lab')
            ->where('noorder', $row['permintaan_lab']['noorder'])
            ->count();
        }
      }

      // Item obat beserta status per resource (tabel detail medication)
      $row['med_items'] = [];
      $row['med_total'] = 0;
      if ($med_table_ok) {
        $row['med_items'] = $this->db('mlite_satu_sehat_med_response')
          ->where('no_rawat', $row['no_rawat'])
          ->asc('kode_brng')
          ->toArray();
        if (!is_array($row['med_items'])) {
          $row['med_items'] = [];
        }
        $med_src = $this->db('resep_obat')
          ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
          ->leftJoin('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
          ->where('resep_obat.no_rawat', $row['no_rawat'])
          ->select(['no_resep' => 'resep_obat.no_resep', 'kode_brng' => 'resep_dokter.kode_brng', 'type' => 'mlite_satu_sehat_mapping_obat.type'])
          ->toArray();
        if (is_array($med_src)) {
          $count_med_src = 0;
          foreach ($med_src as $ms) {
            if (isset($ms['type']) && $ms['type'] === 'vaksin') {
              continue;
            }
            $count_med_src++;
          }
          $row['med_total'] = $count_med_src;
        }
      }

      // Item pemeriksaan radiologi beserta status per resource (tabel detail)
      $row['rad_items'] = [];
      $row['rad_total'] = 0;
      if ($rad_table_ok) {
        $row['rad_items'] = $this->db('mlite_satu_sehat_rad_response')
          ->where('no_rawat', $row['no_rawat'])
          ->asc('kd_jenis_prw')
          ->toArray();
        if (!is_array($row['rad_items'])) {
          $row['rad_items'] = [];
        }
        if (!empty($row['permintaan_radiologi']['noorder'])) {
          $row['rad_total'] = (int) $this->db('permintaan_pemeriksaan_radiologi')
            ->where('noorder', $row['permintaan_radiologi']['noorder'])
            ->count();
        }
      }

      // Item odontogram & OHIS beserta status (tabel detail gigi)
      $row['od_items'] = [];
      if ($gigi_table_ok) {
        $row['od_items'] = $this->db('mlite_satu_sehat_gigi_response')
          ->where('no_rawat', $row['no_rawat'])
          ->asc('item')
          ->toArray();
        if (!is_array($row['od_items'])) {
          $row['od_items'] = [];
        }
      }

      // Hitung status keseluruhan & blocker (alasan kenapa tidak bisa dikirim)
      if ($row['tgl_pulang'] == '' || $row['tgl_pulang'] === null) {
        $status = 'not_closed';
      } elseif ($row['id_encounter'] != '') {
        $status = ($row['id_condition'] != '') ? 'sent' : 'partial';
      } elseif (empty($row['diagnosa_pasien']) || $row['praktisi_id'] == '' || $row['id_lokasi'] == '' || $row['id_organisasi'] == '') {
        $status = 'blocked';
      } else {
        $status = 'ready';
      }

      $blockers = [];
      if ($row['tgl_pulang'] == '' || $row['tgl_pulang'] === null) {
        $blockers[] = 'Pasien belum closing: tgl. pulang / billing belum diinput.';
      }
      if (empty($row['diagnosa_pasien'])) {
        $blockers[] = 'Diagnosa utama (prioritas 1) belum diinput.';
      }
      if ($row['praktisi_id'] == '') {
        $blockers[] = 'Dokter belum di-mapping ke Satu Sehat (menu Mapping Praktisi).';
      }
      if ($row['id_lokasi'] == '') {
        $blockers[] = 'Unit/Poli belum di-mapping lokasi Satu Sehat (menu Mapping Lokasi).';
      }
      if ($row['id_organisasi'] == '') {
        $blockers[] = 'Unit/Poli belum di-mapping organisasi Satu Sehat (menu Mapping Lokasi).';
      }

      $row['status'] = $status;
      $row['blockers'] = $blockers;
      // Status per item & per kategori untuk filter rinci (item_filter + item_state)
      $row['item_state'] = $this->_computeItemStates($row);
      $row['item_category_state'] = $this->_computeCategoryStates($row['item_state']);
      $data_response[] = $row;
    }

    // Terapkan filter per kategori/item (item_filter: cat_* atau id item, item_state: ready/unsent/sent/partial/empty/blocked)
    // Semantik mengikuti filter status global: ready=Siap Kirim, unsent=Belum Terkirim (ready+blocked),
    // sent=Sudah Terkirim (done+partial), partial=Sebagian, empty=Kosong, blocked=Ada Masalah.
    $itemStateMap = [
      'ready'   => ['ready'],
      'unsent'  => ['ready', 'blocked'],
      'sent'    => ['done', 'partial'],
      'partial' => ['partial'],
      'empty'   => ['empty'],
      'blocked' => ['blocked'],
    ];
    if ($itemFilter !== '' && $itemState !== '') {
      $coreMissingKeys = ['encounter', 'se_encounter_finished', 'se_observation', 'condition', 'procedure', 'resume_medis'];
      if ($itemState === 'se_missing') {
        $itemAllowed = in_array($itemFilter, $coreMissingKeys, true)
          ? ['ready', 'blocked', 'empty', 'partial']
          : ['ready', 'blocked', 'partial'];
      } else {
        $itemAllowed = isset($itemStateMap[$itemState]) ? $itemStateMap[$itemState] : [$itemState];
      }
      $isCategory = strpos($itemFilter, 'cat_') === 0;
      $data_response = array_values(array_filter($data_response, function ($row) use ($itemFilter, $itemAllowed, $isCategory) {
        $source = $isCategory
          ? (isset($row['item_category_state']) ? $row['item_category_state'] : [])
          : (isset($row['item_state']) ? $row['item_state'] : []);
        if (!isset($source[$itemFilter])) {
          return false;
        }
        return in_array($source[$itemFilter], $itemAllowed, true);
      }));
    }

    // Terapkan filter status (dari status_filter: all/not_sent/ready/sent/blocked)
    if ($statusFilter !== '') {
      $data_response = array_values(array_filter($data_response, function ($row) use ($statusFilter) {
        switch ($statusFilter) {
          case 'not_sent':
            return in_array($row['status'], ['not_closed', 'blocked', 'ready']);
          case 'ready':
            return $row['status'] === 'ready';
          case 'sent':
            return in_array($row['status'], ['sent', 'partial']);
          case 'blocked':
            return in_array($row['status'], ['blocked', 'not_closed']);
          default:
            return true;
        }
      }));
    }

    // Format hasil (pagination manual setelah filter)
    $filteredTotal = count($data_response);
    $data_response = array_slice($data_response, $start, $length);

    echo json_encode([
      "draw" => $draw,
      "recordsFiltered" => $filteredTotal,
      "recordsTotal" => $total,
      "data" => $data_response
    ]);
    exit();
  }

  public function gen_uuid()
  {
    return sprintf(
      '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
      // 32 bits for "time_low"
      mt_rand(0, 0xffff),
      mt_rand(0, 0xffff),

      // 16 bits for "time_mid"
      mt_rand(0, 0xffff),

      // 16 bits for "time_hi_and_version",
      // four most significant bits holds version number 4
      mt_rand(0, 0x0fff) | 0x4000,

      // 16 bits, 8 bits for "clk_seq_hi_res",
      // 8 bits for "clk_seq_low",
      // two most significant bits holds zero and one for variant DCE1.1
      mt_rand(0, 0x3fff) | 0x8000,

      // 48 bits for "node"
      mt_rand(0, 0xffff),
      mt_rand(0, 0xffff),
      mt_rand(0, 0xffff)
    );
  }

  public function ran_char()
  {
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $randomChars = '';

    for ($i = 0; $i < 3; $i++) {
      $randomChars .= $characters[random_int(0, strlen($characters) - 1)];
    }
    return $randomChars;
  }

  public function convertTimeSatset($waktu)
  {
    $zonawaktu = '-7 hours';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '-8 hours';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '-9 hours';
    }
    $DateTime = new \DateTime($waktu);
    $DateTime->modify($zonawaktu);
    return $DateTime->format("Y-m-d\TH:i:s");
  }

  public function getKyc()
  {

    $this->authurl = $this->settings->get('satu_sehat.authurl');
    $this->fhirurl = $this->settings->get('satu_sehat.fhirurl');
    $this->clientid = $this->settings->get('satu_sehat.clientid');
    $this->secretkey = $this->settings->get('satu_sehat.secretkey');
    $this->organizationid = $this->settings->get('satu_sehat.organizationid');

    $client_id = $this->clientid;
    $client_secret = $this->secretkey;
    $auth_url = $this->authurl;
    $api_url = 'https://api-satusehat.kemkes.go.id/kyc/v1/generate-url';
    $environment = 'production';

    // nama petugas/operator Fasilitas Pelayanan Kesehatan (Fasyankes) yang akan melakukan validasi
    $agent_name = $this->core->getUserInfo('fullname', null, true);

    // NIK petugas/operator Fasilitas Pelayanan Kesehatan (Fasyankes) yang akan melakukan validasi
    $agent_nik = $this->core->getPegawaiInfo('no_ktp', $this->core->getUserInfo('username', null, true));

    // auth to satusehat
    $auth_result = $this->authenticateWithOAuth2($client_id, $client_secret, $auth_url);

    // Validate authentication result
    if ($auth_result === null) {
      error_log('Satu Sehat authentication failed: Invalid client credentials or auth URL');
      return $this->draw('error.html', [
        'title' => 'Authentication Error',
        'message' => 'Failed to authenticate with Satu Sehat API. Please check your client credentials and try again.'
      ]);
    }

    // Log successful authentication
    error_log('Satu Sehat authentication successful');

    // Example usage
    try {
      $kyc = new Kyc;
      $json = $kyc->generateUrl($agent_name, $agent_nik, $auth_result, $api_url, $environment);

      $validation_web = json_decode($json, TRUE);

      if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('Satu Sehat KYC JSON Parse Error: ' . json_last_error_msg() . ' - Response: ' . $json);
        return $this->draw('error.html', [
          'title' => 'KYC Response Error',
          'message' => 'Failed to parse KYC response from Satu Sehat API. Please try again later.'
        ]);
      }

      if (!isset($validation_web["data"]["url"])) {
        error_log('Satu Sehat KYC Error: No URL in response - ' . $json);
        return $this->draw('error.html', [
          'title' => 'KYC URL Error',
          'message' => 'KYC URL not found in Satu Sehat API response. Please check your configuration.'
        ]);
      }

      $url = $validation_web["data"]["url"];
      error_log('Satu Sehat KYC URL generated successfully');

      return $this->draw('kyc.html', ['url' => $url]);

    } catch (\Exception $e) {
      error_log('Satu Sehat KYC Exception: ' . $e->getMessage());
      return $this->draw('error.html', [
        'title' => 'KYC Generation Error',
        'message' => 'An error occurred while generating KYC URL: ' . $e->getMessage()
      ]);
    }
  }

  public function authenticateWithOAuth2($clientId, $clientSecret, $tokenUrl)
  {
    $curl = curl_init();
    $params = [
      'grant_type' => 'client_credentials',
      'client_id' => $clientId,
      'client_secret' => $clientSecret
    ];

    curl_setopt_array($curl, array(
      CURLOPT_URL => "$tokenUrl/accesstoken?grant_type=client_credentials",
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 30,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => http_build_query($params),
      CURLOPT_HTTPHEADER => array(
        'Content-Type: application/x-www-form-urlencoded'
      ),
    ));

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);

    curl_close($curl);

    // Check for cURL errors
    if ($curlError) {
      error_log('Satu Sehat OAuth2 cURL Error: ' . $curlError);
      return null;
    }

    // Check HTTP status code
    if ($httpCode !== 200) {
      error_log('Satu Sehat OAuth2 HTTP Error: ' . $httpCode . ' - Response: ' . $response);
      return null;
    }

    // Parse the response body
    $data = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
      error_log('Satu Sehat OAuth2 JSON Parse Error: ' . json_last_error_msg() . ' - Response: ' . $response);
      return null;
    }

    // Check if access token exists in response
    if (!isset($data['access_token'])) {
      error_log('Satu Sehat OAuth2 Error: No access token in response - ' . json_encode($data));
      return null;
    }

    // Log successful authentication (without exposing the token)
    error_log('Satu Sehat OAuth2 authentication successful');

    // Return the access token
    return $data['access_token'];
  }

  public function get($url)
  {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
  }

  public function postFHIR($url, $token, $data)
  {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
      "Content-Type: application/fhir+json",
      "Authorization: Bearer $token"
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
  }

  public function getRekap()
  {
    @set_time_limit(300);

    $start_date = isset($_GET['tanggal_awal']) && $_GET['tanggal_awal'] !== '' ? $_GET['tanggal_awal'] : date('Y-m-d');
    $end_date = isset($_GET['tanggal_akhir']) && $_GET['tanggal_akhir'] !== '' ? $_GET['tanggal_akhir'] : $start_date;

    // Validasi format YYYY-MM-DD
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
      $start_date = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
      $end_date = $start_date;
    }
    // Pastikan urutan start <= end
    if ($start_date > $end_date) {
      $tmp = $start_date;
      $start_date = $end_date;
      $end_date = $tmp;
    }

    // Filter rekap (opsional, default kosong = semua)
    $filter_dokter = isset($_GET['filter_dokter']) && $_GET['filter_dokter'] !== '' ? $_GET['filter_dokter'] : '';
    $filter_poli = isset($_GET['filter_poli']) && $_GET['filter_poli'] !== '' ? $_GET['filter_poli'] : '';
    $filter_ket = isset($_GET['filter_ket']) && $_GET['filter_ket'] !== '' ? $_GET['filter_ket'] : '';
    $filter_bayar = isset($_GET['filter_bayar']) && $_GET['filter_bayar'] !== '' ? $_GET['filter_bayar'] : '';
    $filter_layanan = isset($_GET['filter_layanan']) && $_GET['filter_layanan'] !== '' ? $_GET['filter_layanan'] : '';
    $filter_penjab = isset($_GET['filter_penjab']) && $_GET['filter_penjab'] !== '' ? $_GET['filter_penjab'] : '';

    // Status bayar default: Sudah Bayar (jika belum pernah dipilih)
    if ($filter_bayar === '') {
      $filter_bayar = 'Sudah Bayar';
    }

    // Daftar resource Satu Sehat beserta labelnya (31 item) dipindah ke _buildRekapData()

    // Cek prasyarat untuk menghasilkan file .xlsx (ZipArchive wajib ada)
    if (!class_exists('ZipArchive')) {
      echo '<div style="font-family:Segoe UI,Arial,sans-serif;padding:28px;max-width:720px;margin:40px auto;border:1px solid #ddd;border-radius:8px;">'
        . '<h2 style="margin-top:0;color:#b02a37;">Rekap Gagal Dihasilkan</h2>'
        . '<p style="font-size:14px;line-height:1.7;">Ekstensi PHP <b>zip</b> tidak aktif di server.<br>Langkah: aktifkan ekstensi <code>php_zip</code> (misalnya lewat <b>cPanel → PHP Settings → Extension: zip</b>, lalu Restart PHP), atau minta penyedia hosting/admin server mengaktifkannya.</p>'
        . '<p style="font-size:13px;color:#666;">Cek cepat: <code>php -m | grep zip</code> di server.</p>'
        . '</div>';
      exit();
    }
    if (!class_exists('SatuSehat\\Src\\Xlsx')) {
      $xlsxPath = __DIR__ . '/src/Xlsx.php';
      if (is_file($xlsxPath)) {
        require_once $xlsxPath;
      }
    }
    if (!class_exists('SatuSehat\\Src\\Xlsx')) {
      echo '<div style="font-family:Segoe UI,Arial,sans-serif;padding:28px;max-width:720px;margin:40px auto;border:1px solid #ddd;border-radius:8px;">'
        . '<h2 style="margin-top:0;color:#b02a37;">File Belum Ter-upload</h2>'
        . '<p style="font-size:14px;line-height:1.7;">File <code>plugins/satu_sehat/src/Xlsx.php</code> belum ada di server. Pastikan file tersebut ter-upload tepat di folder yang sama dengan file <code>CarePlan.php</code> (di dalam <code>plugins/satu_sehat/src/</code>), lalu muat ulang halaman ini.</p>'
        . '</div>';
      exit();
    }

    // Agregasi data dihitung oleh helper yang sama dipakai statistik on-screen
    $agg = $this->_buildRekapData($start_date, $end_date, [
      'filter_dokter' => $filter_dokter,
      'filter_poli' => $filter_poli,
      'filter_ket' => $filter_ket,
      'filter_bayar' => $filter_bayar,
      'filter_layanan' => $filter_layanan,
      'filter_penjab' => $filter_penjab,
    ]);
    extract($agg);

    // ============ SHEET 1: AGREGASI (per-hari + ringkasan) ============
    $sheetAgg = [];

    // Header
    $hdr = [['v' => 'Tanggal', 's' => 1]];
    foreach ($RESOURCE_LABELS as $lbl) {
      $hdr[] = ['v' => $lbl, 's' => 1];
    }
    $hdr[] = ['v' => 'TOTAL', 's' => 1];
    $sheetAgg[] = $hdr;

    // Baris per tanggal (termasuk hari tanpa kunjungan → 0)
    for ($d = $start_date; $d <= $end_date; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
      $agg = isset($day_agg[$d]) ? $day_agg[$d] : null;
      $serial = (strtotime($d . ' 00:00:00 UTC') / 86400) + 25569;
      $r = [['v' => $serial, 's' => 6]];
      $dayTotal = 0;
      foreach ($RESOURCE_KEYS as $key) {
        $n = $agg ? $agg[$key] : 0;
        $dayTotal += $n;
        $r[] = ['v' => $n, 's' => 3];
      }
      $r[] = ['v' => $dayTotal, 's' => 3];
      $sheetAgg[] = $r;
    }

    // TOTAL per resource
    $rowTotal = [['v' => 'TOTAL', 's' => 5]];
    foreach ($RESOURCE_KEYS as $key) {
      $rowTotal[] = ['v' => $totals[$key], 's' => 5];
    }
    $rowTotal[] = ['v' => $grand_total, 's' => 5];
    $sheetAgg[] = $rowTotal;

    // KUNJUNGAN PASIEN
    $rowKunj = [['v' => 'KUNJUNGAN PASIEN', 's' => 8]];
    for ($i = 0; $i < $RES_COUNT; $i++) {
      $rowKunj[] = ['v' => $total_kunjungan, 's' => 3];
    }
    $rowKunj[] = ['v' => '', 's' => 3];
    $sheetAgg[] = $rowKunj;

    // Denominator per resource (Basis layak kirim per kategori)
    $den_of = [];
    foreach ($RESOURCE_KEYS as $key) {
      $den_of[$key] = $total_kunjungan;
      if (isset($den_groups[$key])) {
        $dg = isset($modul_den[$den_groups[$key]]) ? $modul_den[$den_groups[$key]] : 0;
        if ($dg > 0) {
          $den_of[$key] = $dg;
        }
      }
      if ($totals[$key] > $den_of[$key]) {
        $den_of[$key] = $totals[$key];
      }
    }

    // (-) Kekurangan = Denominator - Terkirim
    $rowKurang = [['v' => '(-)', 's' => 8]];
    foreach ($RESOURCE_KEYS as $key) {
      $rowKurang[] = ['v' => max(0, $den_of[$key] - $totals[$key]), 's' => 3];
    }
    $rowKurang[] = ['v' => '', 's' => 3];
    $sheetAgg[] = $rowKurang;

    // % per resource (Basis layak kirim per kategori)
    $rowPersen = [['v' => '%', 's' => 8]];
    foreach ($RESOURCE_KEYS as $key) {
      $pct = $den_of[$key] > 0 ? min(100, round(($totals[$key] / $den_of[$key]) * 100, 2)) : 0;
      $rowPersen[] = ['v' => $pct, 's' => 10];
    }
    $rowPersen[] = ['v' => '', 's' => 3];
    $sheetAgg[] = [];
    $sheetAgg[] = $rowPersen;
    $sheetAgg[] = [];

    // Keterangan tambahan di kolom persen (%) — header diberi catatan basis
    $sheetAgg[] = [['v' => 'Catatan basis persen: Encounter & Diagnostik = total kunjungan (' . $total_kunjungan . '); Obat, Laboratorium & Radiologi (termasuk seluruh sub-resource-nya) = kunjungan pemakai layanan tsb dengan kelengkapan klinis lengkap (Encounter + Diagnosa + Closing), yaitu ' . $kunjungan_eligible . ' kunjungan.', 's' => 4, 'm' => ($RES_COUNT + 2)]];

    $sheetAgg[] = [['v' => 'TOTAL PEMBANDING 16 RESOURCE WAJIB', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => $wajib_jml_items, 's' => 7]];
    $sheetAgg[] = [['v' => 'TOTAL ITEM WAJIB TERKIRIM', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => $wajib_terkirim, 's' => 7]];
    $sheetAgg[] = [['v' => 'TTL ITEM WAJIB TERKIRIM / ' . $wajib_jml_items . ' * 100', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => $wajib_pct_ttl, 's' => 10], ['v' => '%', 's' => 8]];
    $sheetAgg[] = [['v' => 'PERSENTASE TOTAL DATA WAJIB YG BERHASIL TERKIRIM', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => $wajib_pct_dec, 's' => 3]];

    // ============ PERSENTASE MODUL WAJIB SATUSEHAT + KETERANGAN ============
    $AGG_COLS = $RES_COUNT + 2;

    $sheetAgg[] = [];
    $sheetAgg[] = [['v' => 'PERSENTASE PENGIRIMAN MODUL WAJIB SATUSEHAT (%)', 's' => 2, 'm' => $AGG_COLS]];
    $sheetAgg[] = [['v' => 'MODUL / RESOURCE', 's' => 1], ['v' => '% TERTERKIRIM', 's' => 1]];

    $modul_rows = $this->_buildModulWajibRows($modul_wajib, $den_groups, $modul_den, $totals, $total_kunjungan);
    foreach ($modul_rows as $r) {
      if (!empty($r['na'])) {
        $sheetAgg[] = [['v' => $r['modul'], 's' => 4], ['v' => 'Tidak ada layanan', 's' => 4], ['v' => '', 's' => 8]];
      } else {
        $sheetAgg[] = [['v' => $r['modul'], 's' => 4], ['v' => $r['persen'], 's' => 10], ['v' => '%', 's' => 8]];
      }
    }

    // Catatan: Modul klinis inti dibanding total kunjungan; Obat/Lab/Rad dibanding kunjungan pemakai layanan tsb yang lengkap klinis
    $sheetAgg[] = [['v' => 'Pembanding persen: Kunjungan, Status Selesai, Tanda Vital, Diagnosis, Tindakan & Resume Medis = total kunjungan (' . $total_kunjungan . '); Obat, Laboratorium & Radiologi = kunjungan pemakai layanan tsb dengan kelengkapan klinis lengkap (Encounter + Diagnosa + Closing), yaitu ' . $kunjungan_eligible . ' kunjungan.', 's' => 4, 'm' => $AGG_COLS]];

    $sheetAgg[] = [];
    $sheetAgg[] = [['v' => 'KETERANGAN / CATATAN', 's' => 2, 'm' => $AGG_COLS]];
    $catatan = [
      '- Modul wajib mengikuti 10 jenis data wajib SATUSEHAT (SE Dirjen Keslan No. RS.01.04/D/8399/2026) ditambah Resume Medis (Composition) dan status Encounter selesai (finished): Encounter, Observation (Tanda Vital), Condition (ICD-10), Procedure (ICD-9-CM), MedicationRequest, MedicationDispense, ServiceRequest (Lab/Rad), Specimen (Lab), DiagnosticReport (Lab/Rad), dan ImagingStudy (Radiologi).',
      '- Kartu "Persentase Terkirim" memakai 16 resource wajib RSGM dari Playbook_use_case Gigi SATUSEHAT (Kemkes, use case Gigi v1.5 tgl 7 Agustus 2024). Pembanding per kategori: resource klinis & Tanda Vital = total kunjungan; Obat = kunjungan pemakai resep; Imaging Study = kunjungan pemakai radiologi; Service Request/Specimen/Diagnostic Report = kunjungan pemakai Lab PK + Radiologi (semuanya dengan kelengkapan klinis lengkap).',
      '- Odontogram & OHIS (Debris-Kalkulus): tidak termasuk Modul Wajib, dipantau terpisah di menu Data Response (filter kategori "Odontogram & OHIS").',
    ];
    foreach ($catatan as $c) {
      $sheetAgg[] = [['v' => $c, 's' => 4, 'm' => $AGG_COLS]];
    }

    // ============ SHEET 2: DETAIL PASIEN (per-kunjungan 0/1) ============
    $sheetDetail = [];

    $hdr2 = [['v' => 'No', 's' => 1], ['v' => 'Tanggal', 's' => 1], ['v' => 'No RM', 's' => 1], ['v' => 'Unit', 's' => 1], ['v' => 'Dokter', 's' => 1], ['v' => 'Ket', 's' => 1]];
    foreach ($RESOURCE_LABELS as $lbl) {
      $hdr2[] = ['v' => $lbl, 's' => 1];
    }
    $hdr2[] = ['v' => 'TOTAL', 's' => 1];
    $sheetDetail[] = $hdr2;

    foreach ($rekap_data as $rd) {
      $r = [];
      $r[] = ['v' => $rd['no'], 's' => 3];
      $r[] = ['v' => $rd['tanggal'], 's' => 3];
      $r[] = ['v' => $rd['no_rkm_medis'], 's' => 4];
      $r[] = ['v' => $rd['nm_poli'], 's' => 4];
      $r[] = ['v' => $rd['nm_dokter'], 's' => 4];
      $r[] = ['v' => $rd['ket'], 's' => 4];
      foreach ($RESOURCE_KEYS as $key) {
        $r[] = ['v' => $rd[$key], 's' => 3];
      }
      $r[] = ['v' => $rd['total_str'], 's' => 3];
      $sheetDetail[] = $r;
    }

    $foot = [];
    $foot[] = ['v' => 'TOTAL', 's' => 5];
    for ($i = 0; $i < 5; $i++) {
      $foot[] = ['v' => '', 's' => 5];
    }
    foreach ($RESOURCE_KEYS as $key) {
      $foot[] = ['v' => $totals[$key], 's' => 5];
    }
    $foot[] = ['v' => $overall_total_str, 's' => 5];
    $sheetDetail[] = $foot;

    // ============ BUILD XLSX ============
    $aggWidths = array_merge([20], array_fill(0, $RES_COUNT, 22), [10]);
    $detailWidths = array_merge([6, 13, 15, 20, 20, 32], array_fill(0, $RES_COUNT, 14), [16]);

    $periode_label = date('d/m/Y', strtotime($start_date)) . ' s/d ' . date('d/m/Y', strtotime($end_date));

    // Label filter untuk judul & nama file
    $filter_label = '';
    if ($filter_dokter !== '') {
      $nm_dok = $this->db('dokter')->where('kd_dokter', $filter_dokter)->oneArray();
      $filter_label .= 'Dokter: ' . isset_or($nm_dok['nm_dokter'], $filter_dokter) . '; ';
    }
    if ($filter_poli !== '') {
      $nm_pol = $this->db('poliklinik')->where('kd_poli', $filter_poli)->oneArray();
      $filter_label .= 'Poli: ' . isset_or($nm_pol['nm_poli'], $filter_poli) . '; ';
    }
    if ($filter_ket !== '') {
      $filter_label .= 'Status: ' . $filter_ket . '; ';
    }
    // Status bayar selalu muncul di label (default: Sudah Bayar)
    if ($filter_bayar !== '' && strtolower($filter_bayar) !== 'semua') {
      $filter_label .= 'Bayar: ' . $filter_bayar . '; ';
    } else {
      $filter_label .= 'Bayar: Semua; ';
    }
    if ($filter_label !== '') {
      $periode_label .= ' | ' . rtrim($filter_label, '; ');
    }

    $file_suffix = '';
    if ($filter_dokter !== '') {
      $file_suffix .= '_DOK_' . $filter_dokter;
    }
    if ($filter_poli !== '') {
      $file_suffix .= '_POLI_' . $filter_poli;
    }
    if ($filter_ket !== '') {
      $file_suffix .= '_KET_' . preg_replace('/[^A-Za-z0-9]+/', '_', $filter_ket);
    }
    if ($filter_bayar !== '' && strtolower($filter_bayar) !== 'semua') {
      $file_suffix .= '_BAYAR_' . preg_replace('/[^A-Za-z0-9]+/', '_', $filter_bayar);
    }

    $excel = new Xlsx;
    try {
      $excel->addSheet('Agregasi', $sheetAgg, $aggWidths, 'REKAP PENGIRIMAN SATU SEHAT — ' . $periode_label);
      $excel->addSheet('Detail Pasien', $sheetDetail, $detailWidths, 'REKAP DETAIL PENGIRIMAN SATU SEHAT — ' . $periode_label);
      $excel->download('REKAP_SATU_SEHAT_' . $start_date . '_to_' . $end_date . $file_suffix . '.xlsx');
    } catch (\Throwable $e) {
      echo '<div style="font-family:Segoe UI,Arial,sans-serif;padding:28px;max-width:720px;margin:40px auto;border:1px solid #ddd;border-radius:8px;">'
        . '<h2 style="margin-top:0;color:#b02a37;">Rekap Gagal Dihasilkan</h2>'
        . '<p style="font-size:14px;line-height:1.7;">Terjadi kesalahan saat membangun file Excel:<br><code style="background:#f6f6f6;padding:6px 10px;border-radius:4px;display:inline-block;margin-top:6px;">' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</code></p>'
        . '<p style="font-size:13px;color:#666;">Periksa log PHP server, atau set sementara <code>DEV_MODE = true</code> di <code>config.php</code> untuk detail lebih lanjut.</p>'
        . '</div>';
      exit();
    }
    exit();
  }

  /**
   * Bangun agregasi rekap Satu Sehat (satu sumber kebenaran untuk Rekap Excel
   * dan halaman Statistik on-screen). Memakai default yang sama dengan rekap:
   * reg_periksa.status_lanjut = 'Ralan', stts != 'Batal', status_bayar = 'Sudah Bayar'.
   */
  private function _buildRekapData($start_date, $end_date, $filters = [])
  {
    $filter_dokter = isset($filters['filter_dokter']) ? $filters['filter_dokter'] : '';
    $filter_poli = isset($filters['filter_poli']) ? $filters['filter_poli'] : '';
    $filter_ket = isset($filters['filter_ket']) ? $filters['filter_ket'] : '';
    $filter_bayar = isset($filters['filter_bayar']) ? $filters['filter_bayar'] : '';

// Status bayar default: Sudah Bayar (jika belum pernah dipilih)
    if ($filter_bayar === '') {
      $filter_bayar = 'Sudah Bayar';
    }

    $filter_layanan = isset($filters['filter_layanan']) ? $filters['filter_layanan'] : '';
    $filter_penjab = isset($filters['filter_penjab']) ? $filters['filter_penjab'] : '';
    $igd = $this->settings->get('settings.igd') ?: 'UGD';

    // Cache hasil agregasi (TTL 5 menit). Dipakai bersama Rekap Excel & Statistik;
    // dipaksa fresh tiap ada upload baru lewat param force=1.
    $cache_file = null;
    try {
      if (!isset($_GET['force'])) {
        $cache_key = md5(serialize([$start_date, $end_date, $filter_dokter, $filter_poli, $filter_ket, $filter_bayar, $filter_layanan, $filter_penjab]));
        $cache_file = sys_get_temp_dir() . '/satu_sehat_rekap_v13_' . $cache_key . '.tmp';
        if (is_file($cache_file) && (time() - filemtime($cache_file)) < 300) {
          $cached = unserialize(file_get_contents($cache_file));
          if (is_array($cached)) {
            return $cached;
          }
        }
      }
    } catch (\Throwable $e) {
      $cache_file = null;
    }

    // Daftar resource Satu Sehat beserta labelnya (31 item)
    $RESOURCE_KEYS = [
      'id_encounter', 'id_condition', 'id_clinical_impression',
      'id_observation_ttvtensi', 'id_observation_ttvnadi', 'id_observation_ttvrespirasi',
      'id_observation_ttvsuhu', 'id_observation_ttvspo2', 'id_observation_ttvgcs',
      'id_observation_ttvtinggi', 'id_observation_ttvberat', 'id_observation_ttvperut',
      'id_observation_ttvkesadaran', 'id_procedure', 'id_composition',
      'id_composition_gizi', 'id_immunization', 'id_medication_request', 'id_medication_dispense',
      'id_medication_statement', 'id_rad_request', 'id_rad_specimen',
      'id_rad_observation', 'id_rad_diagnostic', 'id_imaging_study',
      'id_lab_pk_request', 'id_lab_pk_specimen', 'id_lab_pk_observation',
      'id_lab_pk_diagnostic', 'id_careplan', 'id_allergy', 'id_questionnaire',
    ];
    $RESOURCE_LABELS = [
      'ID Encounter', 'ID Condition', 'ID Clinical Impression',
      'ID Observation Tensi', 'ID Observation Nadi', 'ID Observation RR',
      'ID Observation Suhu', 'ID Observation SPO2', 'ID Observation GCS',
      'ID Observation Tinggi', 'ID Observation Berat', 'ID Observation Perut',
      'ID Observation Kesadaran', 'ID Procedure', 'ID Resume Medis (Composition)',
      'ID Rekomendasi Diet (Composition)', 'ID Vaksin/Imunisasi', 'ID Medication Request', 'ID Medication Dispense',
      'ID Medication Statement', 'ID Service Request Radiologi', 'ID Specimen Radiologi',
      'ID Observation Radiologi', 'ID Diagnostic Report Radiologi', 'Image Study',
      'ID Service Request Lab PK', 'ID Specimen Lab PK', 'ID Observation Lab PK',
      'ID Diagnostic Report Lab PK', 'ID Care Plan', 'ID Allergy', 'ID Questionnaire',
    ];
    $RES_COUNT = count($RESOURCE_KEYS);

    $query = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
      ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
      ->leftJoin('pegawai', 'pegawai.nik = reg_periksa.kd_dokter')
      ->where('reg_periksa.tgl_registrasi', '>=', $start_date)
      ->where('reg_periksa.tgl_registrasi', '<=', $end_date)
      ->where('stts', '!=', 'Batal');

    if ($filter_layanan === 'ralan') {
      $query->where('status_lanjut', 'Ralan')->where('kd_poli', '!=', $igd);
    } elseif ($filter_layanan === 'igd') {
      $query->where('kd_poli', $igd);
    } elseif ($filter_layanan === 'ranap') {
      $query->where('status_lanjut', 'Ranap');
    }

    if ($filter_dokter !== '') {
      $query->where('reg_periksa.kd_dokter', $filter_dokter);
    }
    if ($filter_poli !== '') {
      $query->where('reg_periksa.kd_poli', $filter_poli);
    }
    // Status bayar: filter "Semua" (tidak diberi query) atau nilai 'Sudah Bayar'/'Belum Bayar'
    if ($filter_bayar !== '' && strtolower($filter_bayar) !== 'semua') {
      $query->where('reg_periksa.status_bayar', $filter_bayar);
    }
    // Filter penjamin ditaruh paling akhir agar operator IN/NOT IN tidak diikuti klausa WHERE lain
    // (menghindari bug QueryWrapper saat kondisi sebelumnya mengandung tanda '(').
    if ($filter_penjab !== '') {
      if ($filter_penjab === '__bpjs__' || $filter_penjab === '__non_bpjs__') {
        $bpjs_codes = [];
        foreach ($this->db('penjab')->select(['kd_pj', 'png_jawab'])->toArray() as $pj) {
          $nm_pj = strtoupper((string) isset_or($pj['png_jawab'], ''));
          $kd_pj = strtoupper((string) isset_or($pj['kd_pj'], ''));
          if (strpos($nm_pj, 'BPJS') !== false || strpos($nm_pj, 'JKN') !== false || $kd_pj === 'BPJ') {
            $bpjs_codes[] = $pj['kd_pj'];
          }
        }
        if (empty($bpjs_codes)) {
          $bpjs_codes = ['BPJ'];
        }
        if ($filter_penjab === '__bpjs__') {
          $query->where('reg_periksa.kd_pj', 'in', $bpjs_codes);
        } else {
          $query->notIn('reg_periksa.kd_pj', $bpjs_codes);
        }
      } else {
        $query->where('reg_periksa.kd_pj', $filter_penjab);
      }
    }

    $query->asc('reg_periksa.tgl_registrasi')->asc('reg_periksa.jam_reg');

    $rows = $query->select(['reg_periksa.*', 'nm_pasien' => 'pasien.nm_pasien', 'no_ktp_pasien' => 'pasien.no_ktp', 'nm_dokter' => 'dokter.nm_dokter', 'no_ktp_dokter' => 'pegawai.no_ktp'])
      ->toArray();

    $rekap_data = [];
    $last_date = '';
    $no = 1;

    // Initialize totals & agregasi harian
    $totals = array_fill_keys($RESOURCE_KEYS, 0);
    // Modul dental (odontogram & OHIS) dihitung terpisah & tidak masuk persentase baris generik
    $totals['id_odontogram'] = 0;
    $totals['id_ohis_total'] = 0;
    // Metrik gabungan 10 resource wajib SE 8399/2026 (+ Encounter finished)
    $SE_EXTRA_KEYS = ['se_encounter_finished', 'se_observation', 'se_service_request', 'se_diagnostic_report'];
    foreach ($SE_EXTRA_KEYS as $sek) {
      $totals[$sek] = 0;
    }
    $day_agg = [];
    $total_kunjungan = 0;
    $poli_agg = [];
    // Akumulasi 16 resource wajib (dasar kartu "Persentase Terkirim")
    $wajib_total = 0;
    $wajib_eligible_total = 0;

    // 16 resource wajib RSGM dari Playbook_use_case Gigi SATUSEHAT
    // (Kemkes, use case Gigi v1.5 tgl 7 Agustus 2024). Dipakai untuk menghitung kartu
    // "Persentase Terkirim" (denominator = kunjungan x 16), bukan lagi 31/32 resource.
    // Patient & Medication tidak punya kolom sendiri: Patient dianggap terkirim saat
    // Encounter terkirim (IHS sudah diresolusi), Medication saat MedicationRequest
    // terkirim (katalog KFA mengikuti resep). Beberapa resource memakai lebih dari satu
    // key (dipisah '|'): terhitung terkirim bila minimal satu key terisi.
    $modul_wajib16 = [
      ['Encounter', 'id_encounter'],
      ['Patient', 'id_encounter'],
      ['Condition', 'id_condition'],
      ['ClinicalImpression', 'id_clinical_impression'],
      ['Procedure', 'id_procedure'],
      ['QuestionnaireResponse', 'id_questionnaire'],
      ['AllergyIntolerance', 'id_allergy'],
      ['MedicationStatement', 'id_medication_statement'],
      ['MedicationRequest', 'id_medication_request'],
      ['MedicationDispense', 'id_medication_dispense'],
      ['Medication', 'id_medication_request'],
      ['Observation', 'id_observation_ttvtensi|id_observation_ttvnadi|id_observation_ttvrespirasi|id_observation_ttvsuhu'],
      ['ServiceRequest', 'id_lab_pk_request|id_rad_request'],
      ['Specimen', 'id_lab_pk_specimen|id_rad_specimen'],
      ['DiagnosticReport', 'id_lab_pk_diagnostic|id_rad_diagnostic'],
      ['ImagingStudy', 'id_imaging_study'],
    ];
    $wajib_res_count = count($modul_wajib16);

    // Basis kelayakan kirim (kelengkapan klinis) untuk Modul Wajib:
    // denominator per modul = kunjungan pemakai layanan tsb yang sudah lengkap klinis
    // (Encounter + Condition + ClinicalImpression terkirim). Encounter & Diagnostik
    // tetap dibanding total kunjungan (keduanya penyusun "lengkap klinis").
    $kunjungan_eligible = 0;
    $modul_den = [
      'id_encounter' => 0,
      'se_encounter_finished' => 0,
      'se_observation' => 0,
      'id_condition' => 0,
      'id_procedure' => 0,
      'id_composition' => 0,
      'id_medication_request' => 0,
      'id_medication_dispense' => 0,
      'se_service_request' => 0,
      'id_lab_pk_specimen' => 0,
      'se_diagnostic_report' => 0,
      'id_imaging_study' => 0,
      'id_rad_diagnostic' => 0,
      'id_odontogram' => 0,
      'id_ohis_total' => 0,
    ];
    $day_modul_den = [];
    $day_elig = [];

    // Probe tabel detail (lab, obat, rad, gigi, encounter status) agar halaman rekap tidak rusak bila tabel belum dibuat di server
    $lab_table_ok = true;
    $med_table_ok = true;
    $rad_table_ok = true;
    $enc_finish_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_lab_response')->limit(1)->oneArray();
    } catch (\Throwable $e) {
      $lab_table_ok = false;
    }
    try {
      $this->db('mlite_satu_sehat_med_response')->limit(1)->oneArray();
    } catch (\Throwable $e) {
      $med_table_ok = false;
    }
    try {
      $this->db('mlite_satu_sehat_rad_response')->limit(1)->oneArray();
    } catch (\Throwable $e) {
      $rad_table_ok = false;
    }
    $gigi_table_ok = true;
    try {
      $this->db('mlite_satu_sehat_gigi_response')->limit(1)->oneArray();
    } catch (\Throwable $e) {
      $gigi_table_ok = false;
    }
    try {
      $this->db('mlite_satu_sehat_encounter_status')->limit(1)->oneArray();
    } catch (\Throwable $e) {
      $enc_finish_table_ok = false;
    }

    // Preload massal (hindari N+1 per kunjungan): ambil data look-up satu kali
    $noRawatList = array_values(array_unique(array_column($rows, 'no_rawat')));
    $chunks = array_chunk($noRawatList, 500);

    $resp_map = [];
    $bill_map = [];
    $perawatan_map = [];
    $diag_set = [];
    $resep_set = [];
    $labpk_set = [];
    $rad_set = [];
    $gigi_map = [];
    $gigi_has_gg = [];
    $gigi_has_ohis = [];
    $enc_finish_set = [];
    foreach ($chunks as $chunk) {
      foreach ($this->db('mlite_satu_sehat_response')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
        if (!isset($resp_map[$r['no_rawat']])) {
          $resp_map[$r['no_rawat']] = $r;
        }
      }
      foreach ($this->db('mlite_billing')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
        if (!isset($bill_map[$r['no_rawat']])) {
          $bill_map[$r['no_rawat']] = $r['tgl_billing'];
        }
      }
      foreach ($this->db('pemeriksaan_ralan')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
        if (!isset($perawatan_map[$r['no_rawat']])) {
          $perawatan_map[$r['no_rawat']] = $r['tgl_perawatan'];
        }
      }
      foreach ($this->db('pemeriksaan_ranap')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
        if (!isset($perawatan_map[$r['no_rawat']])) {
          $perawatan_map[$r['no_rawat']] = $r['tgl_perawatan'];
        }
      }
      foreach ($this->db('kamar_inap')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
        if (!isset($perawatan_map[$r['no_rawat']]) && !empty($r['tgl_keluar']) && $r['tgl_keluar'] != '0000-00-00') {
          $perawatan_map[$r['no_rawat']] = $r['tgl_keluar'];
        }
      }
      foreach ($this->db('diagnosa_pasien')->where('prioritas', '1')->where('no_rawat', 'in', $chunk)->select(['no_rawat'])->toArray() as $r) {
        $diag_set[$r['no_rawat']] = true;
      }
      foreach ($this->db('resep_obat')->where('no_rawat', 'in', $chunk)->select(['no_rawat'])->toArray() as $r) {
        $resep_set[$r['no_rawat']] = true;
      }
      foreach ($this->db('periksa_lab')->where('kategori', 'PK')->where('no_rawat', 'in', $chunk)->select(['no_rawat'])->toArray() as $r) {
        $labpk_set[$r['no_rawat']] = true;
      }
      foreach ($this->db('periksa_radiologi')->where('no_rawat', 'in', $chunk)->select(['no_rawat'])->toArray() as $r) {
        $rad_set[$r['no_rawat']] = true;
      }
      if ($gigi_table_ok) {
        foreach ($this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
          if (!isset($gigi_map[$r['no_rawat']])) {
            $gigi_map[$r['no_rawat']] = [];
          }
          $gigi_map[$r['no_rawat']][] = $r;
          $itm = isset($r['item']) ? (string) $r['item'] : '';
          if (strpos($itm, 'gg_') === 0) {
            $gigi_has_gg[$r['no_rawat']] = true;
          }
          if ($itm === 'ohis_total') {
            $gigi_has_ohis[$r['no_rawat']] = true;
          }
        }
      }
      if ($enc_finish_table_ok) {
        try {
          foreach ($this->db('mlite_satu_sehat_encounter_status')->where('encounter_status', 'finished')->where('no_rawat', 'in', $chunk)->select(['no_rawat'])->toArray() as $r) {
            $enc_finish_set[$r['no_rawat']] = true;
          }
        } catch (\Throwable $e) {
          $enc_finish_table_ok = false;
        }
      }
    }

    // Detail lab/obat/rad per kunjungan (dibatch per chunk)
    $lab_grp = [];
    $med_grp = [];
    $rad_grp = [];
    if ($lab_table_ok) {
      foreach ($chunks as $chunk) {
        foreach ($this->db('mlite_satu_sehat_lab_response')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
          $lab_grp[$r['no_rawat']][] = $r;
        }
      }
    }
    if ($med_table_ok) {
      foreach ($chunks as $chunk) {
        foreach ($this->db('mlite_satu_sehat_med_response')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
          $med_grp[$r['no_rawat']][] = $r;
        }
      }
    }
    if ($rad_table_ok) {
      foreach ($chunks as $chunk) {
        foreach ($this->db('mlite_satu_sehat_rad_response')->where('no_rawat', 'in', $chunk)->toArray() as $r) {
          $rad_grp[$r['no_rawat']][] = $r;
        }
      }
    }

    // Nama poli diambil sekali (bukan per kunjungan)
    $poli_map = [];
    foreach ($this->db('poliklinik')->select(['kd_poli', 'nm_poli'])->toArray() as $r) {
      $poli_map[$r['kd_poli']] = $r['nm_poli'];
    }

    foreach ($rows as $row) {
      $mlite_satu_sehat_response = isset($resp_map[$row['no_rawat']]) ? $resp_map[$row['no_rawat']] : [];

      $row['no_rawat_converted'] = convertNoRawat($row['no_rawat']);
      $row['nm_poli'] = isset($poli_map[$row['kd_poli']]) ? $poli_map[$row['kd_poli']] : '';

      $mlite_billing = ['tgl_billing' => isset($bill_map[$row['no_rawat']]) ? $bill_map[$row['no_rawat']] : ''];
      $pemeriksaan_ralan = ['tgl_perawatan' => isset($perawatan_map[$row['no_rawat']]) ? $perawatan_map[$row['no_rawat']] : ''];
      $tgl_pulang = isset_or($mlite_billing['tgl_billing'], isset_or($pemeriksaan_ralan['tgl_perawatan'], ''));

      $diagnosa_pasien = isset($diag_set[$row['no_rawat']]) ? ['ada' => true] : [];

      // Determine Status/Keterangan
      $id_encounter = isset_or($mlite_satu_sehat_response['id_encounter'], '');
      $id_condition = isset_or($mlite_satu_sehat_response['id_condition'], '');
      
      $ket = '';
      if ($id_encounter == '') {
          if ($tgl_pulang == '' && empty($diagnosa_pasien)) {
              $ket = 'Belum Closing & Belum Input Diagnosa';
          } elseif ($tgl_pulang == '') {
              $ket = 'Belum Closing';
          } elseif ($tgl_pulang != '' && empty($diagnosa_pasien)) {
              $ket = 'Belum Input Diagnosa';
          } else {
              $ket = 'Belum di Kirim';
          }
      } else {
          if ($id_condition != '') {
              $ket = 'Sudah di Kirim';
          } else {
              $ket = 'Sudah di Kirim Sebagian';
          }
      }

      // Filter berdasarkan status keterangan (opsional)
      if ($filter_ket !== '' && $ket !== $filter_ket) {
          continue;
      }

      // Agregasi per tanggal
      $date = $row['tgl_registrasi'];
      if (!isset($day_agg[$date])) {
        $day_agg[$date] = array_fill_keys($RESOURCE_KEYS, 0)
          + array_fill_keys($SE_EXTRA_KEYS, 0)
          + ['kunjungan' => 0, 'total' => 0, 'status' => ['sudah' => 0, 'sebagian' => 0, 'belum' => 0]];
      }
      $day_agg[$date]['kunjungan']++;
      $total_kunjungan++;
      if ($ket === 'Sudah di Kirim') {
        $day_agg[$date]['status']['sudah']++;
      } elseif ($ket === 'Sudah di Kirim Sebagian') {
        $day_agg[$date]['status']['sebagian']++;
      } else {
        $day_agg[$date]['status']['belum']++;
      }

      // Check fields
      $fields = [];
      foreach ($RESOURCE_KEYS as $key) {
        $fields[$key] = isset_or($mlite_satu_sehat_response[$key], '');
      }

      // Kelengkapan klinis (Basis layak kirim): Encounter + Diagnosa + Closing sudah terkirim
      $bundle_ok = $fields['id_encounter'] !== '' && $fields['id_condition'] !== '' && $fields['id_clinical_impression'] !== '';
      if ($bundle_ok) {
        $kunjungan_eligible++;
        if (isset($day_elig[$date])) {
          $day_elig[$date]++;
        } else {
          $day_elig[$date] = 1;
        }
      }

      // Lab per-item: dihitung dari tabel detail (id per pemeriksaan), bukan kolom id terakhir
      $lab_detail = isset($lab_grp[$row['no_rawat']]) ? $lab_grp[$row['no_rawat']] : [];
      if (!empty($lab_detail)) {
        $lab_map_fields = [
          'id_lab_pk_request' => 'id_service_request',
          'id_lab_pk_specimen' => 'id_specimen',
          'id_lab_pk_observation' => 'id_observation',
          'id_lab_pk_diagnostic' => 'id_diagnostic',
        ];
        $lab_total_mapped = 0;
        foreach ($lab_detail as $ld) {
          if (isset_or($ld['status'], '') !== 'no_mapping') {
            $lab_total_mapped++;
          }
        }
        foreach ($lab_map_fields as $resKey => $col) {
          if ($lab_total_mapped === 0) {
            $fields[$resKey] = '';
            continue;
          }
          $sent_lab = 0;
          foreach ($lab_detail as $ld) {
            if (isset_or($ld['status'], '') === 'no_mapping') {
              continue;
            }
            if (isset_or($ld[$col], '') !== '') {
              $sent_lab++;
            }
          }
          $fields[$resKey] = ($sent_lab >= $lab_total_mapped) ? '1' : '';
        }
      }

      // Obat per-item: dihitung dari tabel detail (id per item obat), bukan kolom id terakhir
      $med_detail = isset($med_grp[$row['no_rawat']]) ? $med_grp[$row['no_rawat']] : [];
      if (!empty($med_detail)) {
        $med_map_fields = [
          'id_medication_request' => 'id_medication_request',
          'id_medication_dispense' => 'id_medication_dispense',
          'id_medication_statement' => 'id_medication_statement',
        ];
        $med_total_mapped = 0;
        foreach ($med_detail as $md) {
          if (isset_or($md['status'], '') !== 'no_mapping') {
            $med_total_mapped++;
          }
        }
        foreach ($med_map_fields as $resKey => $col) {
          if ($med_total_mapped === 0) {
            $fields[$resKey] = '';
            continue;
          }
          $sent_med = 0;
          foreach ($med_detail as $md) {
            if (isset_or($md['status'], '') === 'no_mapping') {
              continue;
            }
            if (isset_or($md[$col], '') !== '') {
              $sent_med++;
            }
          }
          $fields[$resKey] = ($sent_med >= $med_total_mapped) ? '1' : '';
        }
      }

      // Radiologi per-item: dihitung dari tabel detail (id per pemeriksaan), bukan kolom id terakhir
      $rad_detail = isset($rad_grp[$row['no_rawat']]) ? $rad_grp[$row['no_rawat']] : [];
      if (!empty($rad_detail)) {
        $rad_map_fields = [
          'id_rad_request' => 'id_service_request',
          'id_rad_specimen' => 'id_specimen',
          'id_rad_observation' => 'id_observation',
          'id_rad_diagnostic' => 'id_diagnostic',
        ];
        $rad_total_mapped = 0;
        foreach ($rad_detail as $rd) {
          if (isset_or($rd['status'], '') !== 'no_mapping') {
            $rad_total_mapped++;
          }
        }
        foreach ($rad_map_fields as $resKey => $col) {
          if ($rad_total_mapped === 0) {
            $fields[$resKey] = '';
            continue;
          }
          $sent_rad = 0;
          foreach ($rad_detail as $rd) {
            if (isset_or($rd['status'], '') === 'no_mapping') {
              continue;
            }
            if (isset_or($rd[$col], '') !== '') {
              $sent_rad++;
            }
          }
          $fields[$resKey] = ($sent_rad >= $rad_total_mapped) ? '1' : '';
        }
      }

      // ImagingStudy tetap per pasien (satu studi PACS), tidak dihitung per item

      // Odontogram & OHIS per-kunjungan (dari tabel detail gigi). Tidak masuk hitungan persentase
      // baris generik (RES_COUNT), hanya untuk modul/monitor kelengkapan dental.
      $dental_extra = ['id_odontogram' => '', 'id_ohis_total' => ''];
      if ($gigi_table_ok && isset($gigi_map[$row['no_rawat']])) {
        $total_gg = 0;
        $sent_gg = 0;
        $ohis_item = '';
        foreach ($gigi_map[$row['no_rawat']] as $gd) {
          $itm = isset($gd['item']) ? (string) $gd['item'] : '';
          if (strpos($itm, 'gg_') === 0) {
            if (isset_or($gd['status'], '') !== 'no_mapping') {
              $total_gg++;
            }
            if (isset_or($gd['id_observation'], '') !== '') {
              $sent_gg++;
            }
          } elseif ($itm === 'ohis_total') {
            $ohis_item = isset_or($gd['id_observation'], '');
          }
        }
        if ($total_gg > 0) {
          $dental_extra['id_odontogram'] = ($sent_gg >= $total_gg) ? '1' : '';
        }
        if ($ohis_item !== '') {
          $dental_extra['id_ohis_total'] = '1';
        }
      }
      foreach ($dental_extra as $key => $val) {
        if ($val !== '') {
          $totals[$key]++;
          if (!isset($day_agg[$date][$key])) {
            $day_agg[$date][$key] = 0;
          }
          $day_agg[$date][$key]++;
        }
      }

      // Denominator per Modul (Obat, Lab, Radiologi, Gigi):
      // Dihitung dari kunjungan pemakai layanan yang lengkap klinis ATAU yang datanya sudah
      // terkirim ke SATUSEHAT (karena data terkirim mutlak merupakan pemakai layanan tsb
      // dan tidak boleh membuat pembilang > penyebut).
      $has_resep_den = ($bundle_ok && isset($resep_set[$row['no_rawat']])) || $fields['id_medication_request'] !== '' || $fields['id_medication_dispense'] !== '';
      if ($has_resep_den) {
        $modul_den['id_medication_request']++;
        $modul_den['id_medication_dispense']++;
        $day_modul_den[$date]['id_medication_request'] = isset($day_modul_den[$date]['id_medication_request']) ? $day_modul_den[$date]['id_medication_request'] + 1 : 1;
        $day_modul_den[$date]['id_medication_dispense'] = isset($day_modul_den[$date]['id_medication_dispense']) ? $day_modul_den[$date]['id_medication_dispense'] + 1 : 1;
      }

      $has_lab_den = ($bundle_ok && isset($labpk_set[$row['no_rawat']])) || $fields['id_lab_pk_specimen'] !== '';
      if ($has_lab_den) {
        $modul_den['id_lab_pk_specimen']++;
        $day_modul_den[$date]['id_lab_pk_specimen'] = isset($day_modul_den[$date]['id_lab_pk_specimen']) ? $day_modul_den[$date]['id_lab_pk_specimen'] + 1 : 1;
      }

      $has_rad_den = ($bundle_ok && isset($rad_set[$row['no_rawat']])) || $fields['id_rad_diagnostic'] !== '' || $fields['id_imaging_study'] !== '';
      if ($has_rad_den) {
        $modul_den['id_imaging_study']++;
        $day_modul_den[$date]['id_imaging_study'] = isset($day_modul_den[$date]['id_imaging_study']) ? $day_modul_den[$date]['id_imaging_study'] + 1 : 1;
        $modul_den['id_rad_diagnostic'] = isset($modul_den['id_rad_diagnostic']) ? $modul_den['id_rad_diagnostic'] + 1 : 1;
        $day_modul_den[$date]['id_rad_diagnostic'] = isset($day_modul_den[$date]['id_rad_diagnostic']) ? $day_modul_den[$date]['id_rad_diagnostic'] + 1 : 1;
      }

      $has_gg_den = ($bundle_ok && isset($gigi_has_gg[$row['no_rawat']])) || $dental_extra['id_odontogram'] !== '';
      if ($has_gg_den) {
        $modul_den['id_odontogram']++;
        $day_modul_den[$date]['id_odontogram'] = isset($day_modul_den[$date]['id_odontogram']) ? $day_modul_den[$date]['id_odontogram'] + 1 : 1;
      }

      $has_ohis_den = ($bundle_ok && isset($gigi_has_ohis[$row['no_rawat']])) || $dental_extra['id_ohis_total'] !== '';
      if ($has_ohis_den) {
        $modul_den['id_ohis_total']++;
        $day_modul_den[$date]['id_ohis_total'] = isset($day_modul_den[$date]['id_ohis_total']) ? $day_modul_den[$date]['id_ohis_total'] + 1 : 1;
      }

      // Agregasi metrik SE 8399/2026 (Encounter finished, Observation TTV gabungan, ServiceRequest Lab/Rad, DiagnosticReport Lab/Rad)
      if (isset($enc_finish_set[$row['no_rawat']])) {
        $totals['se_encounter_finished']++;
        $day_agg[$date]['se_encounter_finished']++;
      }

      $obs_ttv_keys = [
        'id_observation_ttvtensi', 'id_observation_ttvnadi', 'id_observation_ttvrespirasi',
        'id_observation_ttvsuhu', 'id_observation_ttvspo2', 'id_observation_ttvgcs',
        'id_observation_ttvtinggi', 'id_observation_ttvberat', 'id_observation_ttvperut',
        'id_observation_ttvkesadaran',
      ];
      $has_obs_sent = false;
      foreach ($obs_ttv_keys as $ok) {
        if ($fields[$ok] !== '') {
          $has_obs_sent = true;
          break;
        }
      }
      if ($has_obs_sent) {
        $totals['se_observation']++;
        $day_agg[$date]['se_observation']++;
      }

      $need_lab_se = ($bundle_ok && isset($labpk_set[$row['no_rawat']]))
        || $fields['id_lab_pk_request'] !== ''
        || $fields['id_lab_pk_specimen'] !== ''
        || $fields['id_lab_pk_diagnostic'] !== '';
      $need_rad_se = ($bundle_ok && isset($rad_set[$row['no_rawat']]))
        || $fields['id_rad_request'] !== ''
        || $fields['id_rad_diagnostic'] !== ''
        || $fields['id_imaging_study'] !== '';
      if ($need_lab_se || $need_rad_se) {
        $modul_den['se_service_request']++;
        $day_modul_den[$date]['se_service_request'] = isset($day_modul_den[$date]['se_service_request']) ? $day_modul_den[$date]['se_service_request'] + 1 : 1;
        $sr_ok = (!$need_lab_se || $fields['id_lab_pk_request'] !== '')
          && (!$need_rad_se || $fields['id_rad_request'] !== '')
          && ($fields['id_lab_pk_request'] !== '' || $fields['id_rad_request'] !== '');
        if ($sr_ok) {
          $totals['se_service_request']++;
          $day_agg[$date]['se_service_request']++;
        }

        $modul_den['se_diagnostic_report']++;
        $day_modul_den[$date]['se_diagnostic_report'] = isset($day_modul_den[$date]['se_diagnostic_report']) ? $day_modul_den[$date]['se_diagnostic_report'] + 1 : 1;
        $dr_ok = (!$need_lab_se || $fields['id_lab_pk_diagnostic'] !== '')
          && (!$need_rad_se || $fields['id_rad_diagnostic'] !== '')
          && ($fields['id_lab_pk_diagnostic'] !== '' || $fields['id_rad_diagnostic'] !== '');
        if ($dr_ok) {
          $totals['se_diagnostic_report']++;
          $day_agg[$date]['se_diagnostic_report']++;
        }
      }

      $sent_count = 0;
      $row_flat = [
        'no' => $no++,
        'tanggal' => '',
        'no_rkm_medis' => $row['no_rkm_medis'],
        'nm_poli' => $row['nm_poli'],
        'nm_dokter' => $row['nm_dokter'],
        'ket' => $ket,
      ];

      foreach ($fields as $key => $val) {
          $is_sent = ($val !== '') ? 1 : 0;
          if ($is_sent) {
              $sent_count++;
          }
          $row_flat[$key] = $is_sent;
          $totals[$key] += $is_sent;
          $day_agg[$date][$key] += $is_sent;
          $day_agg[$date]['total'] += $is_sent;
      }

      // Persentase Terkirim berbasis 16 resource wajib (Playbook Gigi).
      // Pembilang & penyebut dihitung pada kunjungan yang sama agar tidak mungkin > 100%:
      //   - resource klinis & Tanda Vital  : semua kunjungan menjadi pembanding
      //   - resource obat                 : hanya kunjungan pemakai resep (lengkap klinis / terkirim)
      //   - Imaging Study                 : hanya kunjungan pemakai radiologi (lengkap klinis / terkirim)
      //   - ServiceRequest/Specimen/DiagR : hanya kunjungan pemakai Lab PK atau Radiologi (lengkap klinis / terkirim)
      // Satu resource terhitung terkirim bila minimal satu key-nya terisi pada kunjungan ini.
      $no_rawat = $row['no_rawat'];
      $has_resep = isset($resep_set[$no_rawat]);
      $has_lab = isset($labpk_set[$no_rawat]);
      $has_rad = isset($rad_set[$no_rawat]);
      $wajib_sent = 0;
      $wajib_elig = 0;
      foreach ($modul_wajib16 as $mw) {
        $ada = false;
        foreach (explode('|', $mw[1]) as $mk) {
          if (isset($fields[$mk]) && $fields[$mk] !== '') {
            $ada = true;
            break;
          }
        }
        switch ($mw[0]) {
          case 'MedicationStatement':
          case 'MedicationRequest':
          case 'MedicationDispense':
          case 'Medication':
            $elig = ($bundle_ok && $has_resep) || $ada;
            break;
          case 'ImagingStudy':
            $elig = ($bundle_ok && $has_rad) || $ada;
            break;
          case 'ServiceRequest':
          case 'Specimen':
          case 'DiagnosticReport':
            $elig = ($bundle_ok && ($has_lab || $has_rad)) || $ada;
            break;
          default: // Encounter, Patient, Condition, ClinicalImpression, Procedure,
                   // QuestionnaireResponse, AllergyIntolerance, Observation
            $elig = true;
        }
        if (!$elig) {
          continue;
        }
        $wajib_elig++;
        if ($ada) {
          $wajib_sent++;
        }
      }
      $wajib_total += $wajib_sent;
      $wajib_eligible_total += $wajib_elig;

      // Agregasi per poli (untuk breakdown di halaman statistik)
      $kd_poli = isset($row['kd_poli']) ? $row['kd_poli'] : '';
      if (!isset($poli_agg[$kd_poli])) {
        $poli_agg[$kd_poli] = ['kd_poli' => $kd_poli, 'nm_poli' => $row['nm_poli'], 'kunjungan' => 0, 'total' => 0];
      }
      $poli_agg[$kd_poli]['kunjungan']++;
      $poli_agg[$kd_poli]['total'] += $sent_count;

      $total_fields = $RES_COUNT;
      $percentage = $total_fields > 0 ? round(($sent_count / $total_fields) * 100) : 0;
      $row_flat['total_str'] = "{$sent_count} dari {$total_fields} ({$percentage}%)";

      // Date Grouping logic
      $current_date = date('d-m-Y', strtotime($row['tgl_registrasi']));
      if ($current_date !== $last_date) {
          $row_flat['tanggal'] = $current_date;
          $last_date = $current_date;
      }

      $rekap_data[] = $row_flat;
    }

    // Calculate overall totals
    $grand_total = array_sum($totals);
    $overall_total_fields = count($rekap_data) * $RES_COUNT;
    $overall_percentage = $overall_total_fields > 0 ? round(($grand_total / $overall_total_fields) * 100) : 0;
    $overall_total_str = "{$grand_total} dari {$overall_total_fields} ({$overall_percentage}%)";

    // Metrik keseluruhan
    $jml_items = $total_kunjungan * $RES_COUNT;
    $pct_ttl = $jml_items > 0 ? round(($grand_total / $jml_items) * 100, 2) : 0;
    $pct_dec = $jml_items > 0 ? round(($grand_total / $jml_items), 4) : 0;

    // Metrik "Persentase Terkirim" berbasis 16 resource wajib RSGM (Playbook Gigi).
    // Penyebut = jumlah resource wajib yang relevan pada tiap kunjungan (basis per kategori),
    // dihitung bersama pembilang sehingga hasilnya selalu berada di rentang 0-100%.
    $wajib_jml_items = $wajib_eligible_total;
    $wajib_pct_ttl = $wajib_jml_items > 0 ? round(($wajib_total / $wajib_jml_items) * 100, 2) : 0;
    $wajib_pct_dec = $wajib_jml_items > 0 ? round(($wajib_total / $wajib_jml_items), 4) : 0;
    $wajib_pct_int = $wajib_jml_items > 0 ? round(($wajib_total / $wajib_jml_items) * 100) : 0;

    // Panel "Persentase Modul Wajib Satusehat" — lengkap 10 jenis data wajib
    // sesuai SE Dirjen Keslan No. RS.01.04/D/8399/2026 + status Encounter selesai + Resume Medis.
    $modul_wajib = [
      ['1. Data Kunjungan (Encounter)', 'id_encounter'],
      ['1b. Status Kunjungan Selesai (Encounter finished)', 'se_encounter_finished'],
      ['2. Pemeriksaan / Tanda Vital (Observation)', 'se_observation'],
      ['3. Diagnosis (Condition — ICD-10)', 'id_condition'],
      ['4. Tindakan Medis (Procedure — ICD-9-CM)', 'id_procedure'],
      ['5. Peresepan Obat (MedicationRequest)', 'id_medication_request'],
      ['6. Penyerahan Obat (MedicationDispense)', 'id_medication_dispense'],
      ['7. Permintaan Penunjang Lab/Rad (ServiceRequest)', 'se_service_request'],
      ['8. Spesimen Laboratorium (Specimen)', 'id_lab_pk_specimen'],
      ['9. Laporan Hasil Penunjang (DiagnosticReport)', 'se_diagnostic_report'],
      ['10. Foto Radiologi (ImagingStudy)', 'id_imaging_study'],
      ['+ Resume Medis (Composition)', 'id_composition'],
    ];

    // Denominator per kategori kesatuan kirim: seluruh sub-resource obat/lab PK/radiologi
    // memakai pembanding pemakai layanan tsb dengan kelengkapan klinis lengkap
    $den_groups = [
      'id_medication_request' => 'id_medication_request',
      'id_medication_dispense' => 'id_medication_request',
      'id_medication_statement' => 'id_medication_request',
      'id_rad_request' => 'id_rad_diagnostic',
      'id_rad_specimen' => 'id_rad_diagnostic',
      'id_rad_observation' => 'id_rad_diagnostic',
      'id_rad_diagnostic' => 'id_rad_diagnostic',
      'id_imaging_study' => 'id_rad_diagnostic',
      'id_lab_pk_request' => 'id_lab_pk_specimen',
      'id_lab_pk_specimen' => 'id_lab_pk_specimen',
      'id_lab_pk_observation' => 'id_lab_pk_specimen',
      'id_lab_pk_diagnostic' => 'id_lab_pk_specimen',
      'id_odontogram' => 'id_odontogram',
      'id_ohis_total' => 'id_ohis_total',
    ];

    $result = [
      'RESOURCE_KEYS' => $RESOURCE_KEYS,
      'RESOURCE_LABELS' => $RESOURCE_LABELS,
      'RES_COUNT' => $RES_COUNT,
      'rekap_data' => $rekap_data,
      'totals' => $totals,
      'day_agg' => $day_agg,
      'total_kunjungan' => $total_kunjungan,
      'grand_total' => $grand_total,
      'overall_total_fields' => $overall_total_fields,
      'overall_percentage' => $overall_percentage,
      'overall_total_str' => $overall_total_str,
      'jml_items' => $jml_items,
      'pct_ttl' => $pct_ttl,
      'pct_dec' => $pct_dec,
      'wajib_res_count' => $wajib_res_count,
      'wajib_terkirim' => $wajib_total,
      'wajib_jml_items' => $wajib_jml_items,
      'wajib_pct_ttl' => $wajib_pct_ttl,
      'wajib_pct_dec' => $wajib_pct_dec,
      'wajib_pct_int' => $wajib_pct_int,
      'modul_wajib' => $modul_wajib,
      'den_groups' => $den_groups,
      'kunjungan_eligible' => $kunjungan_eligible,
      'modul_den' => $modul_den,
      'day_modul_den' => $day_modul_den,
      'day_elig' => $day_elig,
      'poli_agg' => $poli_agg,
    ];

    // Simpan hasil ke cache (bila tersedia) agar reload cepat
    if ($cache_file !== null) {
      try {
        file_put_contents($cache_file, serialize($result));
      } catch (\Throwable $e) {
        // abaikan; cache bersifat opsional
      }
    }

    return $result;
  }

  /**
   * Pembanding persen untuk satu resource Modul Wajib:
   * - Modul klinis inti (Encounter, Encounter finished, Observation TTV, Condition, Procedure, Resume Medis)
   *   dibanding total kunjungan.
   * - Modul layanan penunjang/farmasi (Obat, Lab PK, Radiologi) dibanding kunjungan pemakai layanan tsb
   *   dengan kelengkapan klinis lengkap; bila tidak ada pemakai layanan di periode tsb, kembalikan 0 (N/A).
   */
  private function _modulWajibDen($key, $modul_den, $total_kunjungan)
  {
    $core_keys = ['id_encounter', 'se_encounter_finished', 'se_observation', 'id_condition', 'id_procedure', 'id_composition'];
    if (in_array($key, $core_keys, true)) {
      return $total_kunjungan;
    }
    return isset($modul_den[$key]) ? (int) $modul_den[$key] : 0;
  }

  /**
   * Susun baris persentase Modul Wajib (dipakai bersama oleh halaman Statistik &
   * Rekap Excel) dari $modul_wajib.
   */
  private function _buildModulWajibRows($modul_wajib, $den_groups, $modul_den, $totals, $total_kunjungan)
  {
    $core_keys = ['id_encounter', 'se_encounter_finished', 'se_observation', 'id_condition', 'id_procedure', 'id_composition'];
    $rows = [];
    foreach ($modul_wajib as $m) {
      $key = isset($m[1]) ? $m[1] : '';
      $is_core = in_array($key, $core_keys, true);
      $den = $this->_modulWajibDen($key, $modul_den, $total_kunjungan);
      $sent = isset($totals[$key]) ? (int) $totals[$key] : 0;
      if ($sent > $den) {
        $den = $sent;
      }
      $is_na = (!$is_core && $den === 0 && $sent === 0);
      $rows[] = [
        'modul' => $m[0],
        'key' => $key,
        'terkirim' => $sent,
        'kunjungan' => $den,
        'persen' => $is_na ? null : ($den > 0 ? min(100, round(($sent / $den) * 100, 2)) : 0),
        'na' => $is_na,
        'basis' => $is_core ? 'kunjungan' : 'layanan',
      ];
    }
    return $rows;
  }

  /**
   * Endpoint AJAX untuk halaman Statistik (URL: satu_sehat/statisticapi).
   * Menghasilkan agregasi yang SAMA dengan Rekap Excel tanpa perlu download.
   */
  public function postStatisticApi()
  {
    @set_time_limit(300);

    $start_date = isset($_GET['tanggal_awal']) && $_GET['tanggal_awal'] !== '' ? $_GET['tanggal_awal'] : date('Y-m-d');
    $end_date = isset($_GET['tanggal_akhir']) && $_GET['tanggal_akhir'] !== '' ? $_GET['tanggal_akhir'] : $start_date;

    // Validasi format YYYY-MM-DD
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
      $start_date = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
      $end_date = $start_date;
    }
    // Pastikan urutan start <= end
    if ($start_date > $end_date) {
      $tmp = $start_date;
      $start_date = $end_date;
      $end_date = $tmp;
    }

    // Batasi rentang agar query tidak terlalu berat (maks 31 hari)
    $warning = '';
    $diff_days = (strtotime($end_date) - strtotime($start_date)) / 86400;
    if ($diff_days > 30) {
      $end_date = date('Y-m-d', strtotime($start_date . ' +30 day'));
      $warning = 'Rentang tanggal dibatasi maksimal 31 hari (dari ' . date('d/m/Y', strtotime($start_date)) . ' s/d ' . date('d/m/Y', strtotime($end_date)) . '). Pilih rentang lebih pendek untuk data yang lebih lengkap.';
    }

    // Filter on-screen (mengikuti filter Rekap Excel)
    $filter_dokter = isset($_GET['filter_dokter']) && $_GET['filter_dokter'] !== '' ? $_GET['filter_dokter'] : '';
    $filter_poli = isset($_GET['filter_poli']) && $_GET['filter_poli'] !== '' ? $_GET['filter_poli'] : '';
    $filter_ket = isset($_GET['filter_ket']) && $_GET['filter_ket'] !== '' ? $_GET['filter_ket'] : '';
    $filter_bayar = isset($_GET['filter_bayar']) && $_GET['filter_bayar'] !== '' ? $_GET['filter_bayar'] : '';
    $filter_layanan = isset($_GET['filter_layanan']) && $_GET['filter_layanan'] !== '' ? $_GET['filter_layanan'] : '';
    $filter_penjab = isset($_GET['filter_penjab']) && $_GET['filter_penjab'] !== '' ? $_GET['filter_penjab'] : '';

    // Statistik on-screen mengikuti filter yang dipilih (default status bayar: Sudah Bayar)
    try {
      $agg = $this->_buildRekapData($start_date, $end_date, [
        'filter_dokter' => $filter_dokter,
        'filter_poli' => $filter_poli,
        'filter_ket' => $filter_ket,
        'filter_bayar' => $filter_bayar,
        'filter_layanan' => $filter_layanan,
        'filter_penjab' => $filter_penjab,
      ]);
    } catch (\Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'ok' => false,
        'error' => 'Gagal menghitung statistik: ' . $e->getMessage(),
      ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
      exit();
    }
    extract($agg);

    // Baris per tanggal (termasuk hari tanpa kunjungan → 0)
    // Rata-rata % harian menghitung 10 jenis data wajib SE 8399/2026 + Resume Medis
    // (modul layanan penunjang/farmasi hanya dihitung bila hari itu ada pemakai layanan tsb).
    $modul_core_keys = ['id_encounter', 'se_observation', 'id_condition', 'id_procedure', 'id_composition'];
    $modul_service_keys = ['id_medication_request', 'id_medication_dispense', 'se_service_request', 'id_lab_pk_specimen', 'se_diagnostic_report', 'id_imaging_study'];
    $dates = [];
    for ($d = $start_date; $d <= $end_date; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
      $present = isset($day_agg[$d]) ? $day_agg[$d] : null;
      $per = [];
      $day_total = 0;
      foreach ($RESOURCE_KEYS as $key) {
        $n = $present ? $present[$key] : 0;
        $per[$key] = $n;
        $day_total += $n;
      }
      $kunjungan = $present ? $present['kunjungan'] : 0;
      $dmod = isset($day_modul_den[$d]) ? $day_modul_den[$d] : [];
      // Rata-rata persen Modul Wajib hari itu (denominator basis layak kirim per kategori)
      $mod_sum = 0;
      $mod_cnt = 0;
      if ($kunjungan > 0) {
        foreach ($modul_core_keys as $mk) {
          $val = $present && isset($present[$mk]) ? (int) $present[$mk] : 0;
          $mod_sum += min(100, ($val / $kunjungan) * 100);
          $mod_cnt++;
        }
        foreach ($modul_service_keys as $mk) {
          $mden = isset($dmod[$mk]) ? (int) $dmod[$mk] : 0;
          $val = $present && isset($present[$mk]) ? (int) $present[$mk] : 0;
          if ($val > $mden) {
            $mden = $val;
          }
          if ($mden > 0) {
            $mod_sum += min(100, ($val / $mden) * 100);
            $mod_cnt++;
          }
        }
      }
      $dates[] = [
        'tanggal' => $d,
        'label' => date('d-m-Y', strtotime($d)),
        'kunjungan' => $kunjungan,
        'eligible' => isset($day_elig[$d]) ? $day_elig[$d] : 0,
        'modul_den' => $dmod,
        'total' => $day_total,
        'persen' => $mod_cnt > 0 ? round(($mod_sum / $mod_cnt), 2) : 0,
        'resource' => $per,
        'status' => $present && isset($present['status']) ? $present['status'] : ['sudah' => 0, 'sebagian' => 0, 'belum' => 0],
      ];
    }

    // Breakdown per poli (urut kunjungan terbanyak)
    $poli_arr = [];
    foreach ($poli_agg as $poli) {
      $poli_arr[] = [
        'kd_poli' => $poli['kd_poli'],
        'nm_poli' => $poli['nm_poli'],
        'kunjungan' => $poli['kunjungan'],
        'total' => $poli['total'],
        'pct' => $poli['kunjungan'] > 0 ? round(($poli['total'] / ($poli['kunjungan'] * $RES_COUNT)) * 100, 2) : 0,
      ];
    }
    usort($poli_arr, function ($a, $b) {
      return $b['kunjungan'] - $a['kunjungan'];
    });

    // Ringkasan per resource: terkirim, kekurangan, persen (Basis layak kirim per kategori)
    $totals_arr = [];
    $kekurangan = [];
    $persen = [];
    foreach ($RESOURCE_KEYS as $key) {
      $totals_arr[$key] = $totals[$key];
      $den_key = $total_kunjungan;
      if (isset($den_groups[$key])) {
        $den_key = isset($modul_den[$den_groups[$key]]) ? $modul_den[$den_groups[$key]] : 0;
        if ($den_key <= 0) {
          $den_key = $total_kunjungan;
        }
      }
      if ($totals[$key] > $den_key) {
        $den_key = $totals[$key];
      }
      $kekurangan[$key] = $den_key > 0 ? max(0, $den_key - $totals[$key]) : 0;
      $persen[$key] = $den_key > 0 ? min(100, round(($totals[$key] / $den_key) * 100, 2)) : 0;
    }

    // Modul wajib + persen (Pendaftaran, Diagnostik, Obat, Lab, Radiologi).
    $modul_wajib_arr = $this->_buildModulWajibRows($modul_wajib, $den_groups, $modul_den, $totals, $total_kunjungan);

    $catatan = [
      '- Panel "Persentase Modul Wajib Satusehat" menampilkan lengkap 10 jenis data wajib SE Dirjen Keslan No. RS.01.04/D/8399/2026 (target 100% mulai 1 Jan 2027) beserta status Encounter selesai (finished) dan Resume Medis (Composition).',
      '- Pembanding Persentase Modul Wajib: Kunjungan (Encounter), Status Selesai (finished), Tanda Vital (Observation), Diagnosis (Condition), Tindakan (Procedure), dan Resume Medis (Composition) dibanding total kunjungan. Sedangkan Obat (MedicationRequest/Dispense), Permintaan & Hasil Penunjang (ServiceRequest/DiagnosticReport), Spesimen Lab (Specimen), dan Foto Radiologi (ImagingStudy) dibanding jumlah kunjungan pemakai layanan tsb yang lengkap klinis (atau sudah terkirim). Bila tidak ada pemakai layanan pada periode terpilih, ditandai "Tidak ada layanan".',
      '- Status Kunjungan Selesai (Encounter finished) mulai tercatat otomatis untuk kunjungan yang diproses setelah pembaruan fitur auto-finish aktif di server.',
      '- Kartu "Persentase Terkirim" memakai 16 resource wajib RSGM dari Playbook_use_case Gigi SATUSEHAT (Kemkes, use case Gigi v1.5 tgl 7 Agustus 2024): AllergyIntolerance, ClinicalImpression, Condition, DiagnosticReport, Encounter, ImagingStudy, Medication, MedicationDispense, MedicationRequest, MedicationStatement, Observation, Patient, Procedure, QuestionnaireResponse, ServiceRequest, dan Specimen.',
      '- Patient (IHS Number) & Medication (Katalog KFA) tidak punya kolom tersendiri, sehingga dihitung terkirim mengikuti Encounter / MedicationRequest.',
      '- ID Rekomendasi Diet (Composition): data diambil dari catatan ADIME gizi (menu Pemeriksaan → Catatan ADIME Gizi).',
      '- ID Vaksin/Imunisasi: di RSGM tidak ada layanan vaksin/imunisasi.',
      '- ID Questionnaire (pasien tidak mampu / KPS): hanya diisi jika pasien memiliki surat keterangan tidak mampu.',
      '- ID Allergy: hanya terisi jika ada diagnosa alergi.',
      '- Angka di halaman ini mengikuti seluruh filter yang dipilih (Layanan: Semua/Ralan/IGD/Ranap, Penjamin: Semua/BPJS/Non-BPJS/spesifik, Dokter, Poli, Status, dan Status Bayar).',
      '- Pada tabel Agregasi per Tanggal, persen per kolom juga memakai basis per kategori agar seluruh sub-resource obat, lab PK, dan radiologi sinkron.',
    ];

    header('Content-Type: application/json');
    echo json_encode([
      'ok' => true,
      'periode' => [
        'awal' => $start_date,
        'akhir' => $end_date,
        'label' => date('d/m/Y', strtotime($start_date)) . ' s/d ' . date('d/m/Y', strtotime($end_date)),
      ],
      'total_kunjungan' => $total_kunjungan,
      'kunjungan_eligible' => $kunjungan_eligible,
      'grand_total' => $grand_total,
      'jml_items' => $jml_items,
      'pct_ttl' => $pct_ttl,
      'pct_dec' => $pct_dec,
      'wajib_res_count' => $wajib_res_count,
      'wajib_terkirim' => $wajib_terkirim,
      'wajib_jml_items' => $wajib_jml_items,
      'wajib_pct_ttl' => $wajib_pct_ttl,
      'wajib_pct_dec' => $wajib_pct_dec,
      'wajib_pct_int' => $wajib_pct_int,
      'overall_percentage' => $overall_percentage,
      'resource_keys' => $RESOURCE_KEYS,
      'resource_labels' => $RESOURCE_LABELS,
      'dates' => $dates,
      'totals' => $totals_arr,
      'kekurangan' => $kekurangan,
      'persen' => $persen,
      'modul_wajib' => $modul_wajib_arr,
      'poli_agg' => $poli_arr,
      'warning' => $warning,
      'catatan' => $catatan,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
  }

  /**
   * Susun status kelengkapan satu kunjungan (mirip satu baris Data Response).
   * Dipakai oleh auto-send agar tidak menduplikasi logika status di cron.
   *
   * @return array|null
   */
  public function buildVisitState($no_rawat)
  {
    $no_rawat = trim((string) $no_rawat);
    if (strpos($no_rawat, '/') === false) {
      $no_rawat = revertNoRawat($no_rawat);
    }
    $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    if (!is_array($reg) || empty($reg)) {
      return null;
    }

    $row = $reg;
    $row['no_rawat'] = $no_rawat;
    $row['no_rawat_converted'] = convertNoRawat($no_rawat);

    $praktisi = $this->db('mlite_satu_sehat_mapping_praktisi')->where('kd_dokter', $row['kd_dokter'])->oneArray();
    $row['praktisi_id'] = isset_or($praktisi['practitioner_id'], '');

    $orig_kd_poli = $row['kd_poli'];
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan_resolved = $this->resolvePemeriksaanPasien($no_rawat, $row['status_lanjut'], $orig_kd_poli);
    $row['tgl_pulang'] = isset_or($mlite_billing['tgl_billing'], isset_or($pemeriksaan_resolved['tgl_perawatan'], ''));

    if ($row['status_lanjut'] == 'Ranap') {
      $row['kd_kamar'] = $this->core->getKamarInapInfo('kd_kamar', $no_rawat);
      $row['kd_poli'] = $this->core->getKamarInfo('kd_bangsal', $row['kd_kamar']);
      $kamar_inap = $this->db('kamar_inap')->where('no_rawat', $no_rawat)->desc('tgl_keluar')->oneArray();
      if ($kamar_inap && !empty($kamar_inap['tgl_keluar']) && $kamar_inap['tgl_keluar'] != '0000-00-00') {
        $row['tgl_pulang'] = $kamar_inap['tgl_keluar'];
      }
    }

    if ($row['tgl_pulang'] === '0000-00-00') {
      $row['tgl_pulang'] = '';
    }

    $lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $row['kd_poli'])->oneArray();
    if (!$lokasi && $row['status_lanjut'] == 'Ranap') {
      $lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', 'RANAP')->oneArray();
    }
    $row['id_organisasi'] = isset_or($lokasi['id_organisasi_satusehat'], '');
    $row['id_lokasi'] = isset_or($lokasi['id_lokasi_satusehat'], '');
    $row['pemeriksaan'] = is_array($pemeriksaan_resolved) ? $pemeriksaan_resolved : [];

    $allDiagRows = $this->_getAllDiagnosaRows($no_rawat, $row['status_lanjut']);
    $row['diagnosa_pasien'] = !empty($allDiagRows) ? $allDiagRows[0] : false;
    $row['condition_total'] = count($allDiagRows);

    $allProcRows = $this->_getAllProsedurRows($no_rawat, $row['status_lanjut']);
    $row['prosedur_pasien'] = !empty($allProcRows) ? $allProcRows[0] : false;
    $row['procedure_total'] = count($allProcRows);

    $row['adime_gizi'] = $this->db('catatan_adime_gizi')->where('no_rawat', $no_rawat)->oneArray();

    $row['immunization'] = $this->db('resep_obat')
      ->join('resep_dokter', 'resep_dokter.no_resep=resep_obat.no_resep')
      ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng=resep_dokter.kode_brng')
      ->where('mlite_satu_sehat_mapping_obat.type', 'vaksin')
      ->where('no_rawat', $no_rawat)->oneArray();

    $row['clinical_impression'] = isset_or($row['pemeriksaan']['penilaian'], '');

    $row['medications'] = $this->db('resep_obat')
      ->join('resep_dokter', 'resep_dokter.no_resep=resep_obat.no_resep')
      ->where('no_rawat', $no_rawat)->oneArray();
    $row['medication_request'] = isset_or($row['medications']['tgl_peresepan'], '');
    $row['medication_dispense'] = isset_or($row['medications']['tgl_perawatan'], '');
    // Penyerahan obat dicek dari seluruh resep (tiap resep bisa beda tanggal serah).
    $penyerahan_list = $this->db('resep_obat')->where('no_rawat', $no_rawat)->toArray();
    $penyerahan_terakhir = '';
    foreach ((array) $penyerahan_list as $pr) {
      $tp = trim((string) isset_or($pr['tgl_penyerahan'], ''));
      if ($tp !== '' && $tp !== '0000-00-00' && $tp > $penyerahan_terakhir) {
        $penyerahan_terakhir = $tp;
      }
    }
    $row['medication_statement'] = $penyerahan_terakhir;

    $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')->where('no_rawat', $no_rawat)->oneArray();
    // Ambil baris hasil yang benar-benar terisi (bisa ada beberapa pemeriksaan).
    $row['hasil_radiologi'] = $this->db('hasil_radiologi')->where('no_rawat', $no_rawat)->oneArray();
    $hasil_rad_all = $this->db('hasil_radiologi')->where('no_rawat', $no_rawat)->toArray();
    foreach ((array) $hasil_rad_all as $hr) {
      if (trim((string) isset_or($hr['hasil'], '')) !== '') {
        $row['hasil_radiologi'] = $hr;
        break;
      }
    }
    $row['imaging_study_radiologi'] = null;
    try {
      $pacs_study = $this->db('mlite_mini_pacs_study')->where('no_rawat', $no_rawat)->oneArray();
      $row['imaging_study_radiologi'] = isset($pacs_study['id']) ? $pacs_study['id'] : null;
    } catch (\Throwable $e) {
      $row['imaging_study_radiologi'] = null;
    }

    $row['permintaan_lab'] = $this->db('permintaan_lab')->where('no_rawat', $no_rawat)->oneArray();

    $row['care_plan'] = isset_or($row['pemeriksaan']['rtl'], '');
    $row['questionnaire'] = $this->db('catatan_perawatan')->where('no_rawat', $no_rawat)->where('catatan', 'KPS')->oneArray();

    // Allergy mengikuti aturan halaman Data Response.
    $allergy_list = [
      ['deskripsi' => 'Allergy to food', 'snomed_ct' => '414285001', 'icd_10' => 'T78.1', 'category' => 'food'],
      ['deskripsi' => 'Allergy to drug', 'snomed_ct' => '416098002', 'icd_10' => 'T88.7', 'category' => 'medication'],
      ['deskripsi' => 'Allergy to nutraceutical', 'snomed_ct' => '300910009', 'icd_10' => 'J30.1', 'category' => 'environment'],
      ['deskripsi' => 'Allergy to dust', 'snomed_ct' => '232350006', 'icd_10' => 'J30.8', 'category' => 'environment'],
      ['deskripsi' => 'Allergic disposition', 'snomed_ct' => '609328004', 'icd_10' => 'T78.4', 'category' => 'environment'],
    ];
    $allergy_map = array_column($allergy_list, null, 'icd_10');
    $row['allergy'] = [];
    $allergy_all = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $row['status_lanjut'])
      ->in('diagnosa_pasien.kd_penyakit', array_column($allergy_list, 'icd_10'))
      ->toArray();
    foreach ((array) $allergy_all as $ar) {
      $ar = (array) $ar;
      if (!empty($ar) && isset($allergy_map[$ar['kd_penyakit']])) {
        $row['allergy'][] = $allergy_map[$ar['kd_penyakit']];
      }
    }

    $resp = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $idFields = [
      'id_encounter', 'id_condition', 'id_clinical_impression',
      'id_observation_ttvtensi', 'id_observation_ttvnadi', 'id_observation_ttvrespirasi',
      'id_observation_ttvsuhu', 'id_observation_ttvspo2', 'id_observation_ttvgcs',
      'id_observation_ttvtinggi', 'id_observation_ttvberat', 'id_observation_ttvperut',
      'id_observation_ttvkesadaran', 'id_procedure', 'id_composition', 'id_composition_gizi',
      'id_medication_request', 'id_medication_dispense', 'id_medication_statement',
      'id_rad_request', 'id_rad_specimen', 'id_rad_observation', 'id_rad_diagnostic',
      'id_imaging_study', 'id_lab_pk_request', 'id_lab_pk_specimen', 'id_lab_pk_observation',
      'id_lab_pk_diagnostic', 'id_careplan', 'id_allergy', 'id_questionnaire', 'id_immunization',
    ];
    foreach ($idFields as $f) {
      $row[$f] = isset_or($resp[$f], '');
    }

    // Hitung jumlah Condition & Procedure yang sudah terkirim (gabungkan tabel detail + primary id lama)
    $sentCondMap = $this->_getSentConditionsMap($no_rawat);
    if ($row['id_condition'] !== '' && !empty($allDiagRows)) {
      $primaryKdDiag = trim((string) ($allDiagRows[0]['kd_penyakit'] ?? ''));
      if ($primaryKdDiag !== '' && !isset($sentCondMap[$primaryKdDiag])) {
        $sentCondMap[$primaryKdDiag] = $row['id_condition'];
      }
    }
    $condSentCount = 0;
    foreach ($allDiagRows as $dItem) {
      $dKd = trim((string) ($dItem['kd_penyakit'] ?? ''));
      if ($dKd !== '' && isset($sentCondMap[$dKd])) {
        $condSentCount++;
      }
    }
    $row['condition_sent'] = $condSentCount;

    $sentProcMap = $this->_getSentProceduresMap($no_rawat);
    if ($row['id_procedure'] !== '' && !empty($allProcRows)) {
      $primaryKodeProc = trim((string) ($allProcRows[0]['kode'] ?? ''));
      if ($primaryKodeProc !== '' && !isset($sentProcMap[$primaryKodeProc])) {
        $sentProcMap[$primaryKodeProc] = $row['id_procedure'];
      }
    }
    $procSentCount = 0;
    foreach ($allProcRows as $pItem) {
      $pKode = trim((string) ($pItem['kode'] ?? ''));
      if ($pKode !== '' && isset($sentProcMap[$pKode])) {
        $procSentCount++;
      }
    }
    $row['procedure_sent'] = $procSentCount;

    // Status finished Encounter dari tabel tracking
    $encTrack = $this->_getEncounterStatusTrack($no_rawat);
    $row['encounter_finished'] = (
      is_array($encTrack)
      && trim((string) ($encTrack['id_encounter'] ?? '')) !== ''
      && trim((string) ($encTrack['id_encounter'] ?? '')) === trim((string) $row['id_encounter'])
      && trim((string) ($encTrack['encounter_status'] ?? '')) === 'finished'
    );

    // Detail item lab / obat / radiologi / gigi
    $row['lab_items'] = [];
    $row['lab_total'] = 0;
    try {
      $row['lab_items'] = $this->db('mlite_satu_sehat_lab_response')->where('no_rawat', $no_rawat)->asc('kd_jenis_prw')->toArray();
      if (!is_array($row['lab_items'])) {
        $row['lab_items'] = [];
      }
      if (!empty($row['permintaan_lab']['noorder'])) {
        $row['lab_total'] = (int) $this->db('permintaan_pemeriksaan_lab')->where('noorder', $row['permintaan_lab']['noorder'])->count();
      }
    } catch (\Throwable $e) {
      $row['lab_items'] = [];
    }

    $row['med_items'] = [];
    $row['med_total'] = 0;
    try {
      $row['med_items'] = $this->db('mlite_satu_sehat_med_response')->where('no_rawat', $no_rawat)->asc('kode_brng')->toArray();
      if (!is_array($row['med_items'])) {
        $row['med_items'] = [];
      }
      $med_src = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->leftJoin('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('resep_obat.no_rawat', $no_rawat)
        ->select(['no_resep' => 'resep_obat.no_resep', 'kode_brng' => 'resep_dokter.kode_brng', 'type' => 'mlite_satu_sehat_mapping_obat.type'])
        ->toArray();
      $count_med = 0;
      foreach ((array) $med_src as $ms) {
        if (isset($ms['type']) && $ms['type'] === 'vaksin') {
          continue;
        }
        $count_med++;
      }
      $row['med_total'] = $count_med;
    } catch (\Throwable $e) {
      $row['med_items'] = [];
    }

    $row['rad_items'] = [];
    $row['rad_total'] = 0;
    try {
      $row['rad_items'] = $this->db('mlite_satu_sehat_rad_response')->where('no_rawat', $no_rawat)->asc('kd_jenis_prw')->toArray();
      if (!is_array($row['rad_items'])) {
        $row['rad_items'] = [];
      }
      if (!empty($row['permintaan_radiologi']['noorder'])) {
        $row['rad_total'] = (int) $this->db('permintaan_pemeriksaan_radiologi')->where('noorder', $row['permintaan_radiologi']['noorder'])->count();
      }
    } catch (\Throwable $e) {
      $row['rad_items'] = [];
    }

    $row['od_items'] = [];
    try {
      $row['od_items'] = $this->db('mlite_satu_sehat_gigi_response')->where('no_rawat', $no_rawat)->asc('item')->toArray();
      if (!is_array($row['od_items'])) {
        $row['od_items'] = [];
      }
    } catch (\Throwable $e) {
      $row['od_items'] = [];
    }

    // Deteksi kesiapan sumber untuk Obat, Lab, Radiologi, Odontogram, & OHIS
    // ketika tabel detail mlite_satu_sehat_*_response belum ter-seed pada kunjungan baru.
    $row['auto_med_mapped_ready'] = false;
    if ($row['med_total'] > 0) {
      try {
        $mappedMed = $this->db('resep_obat')
          ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
          ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
          ->where('resep_obat.no_rawat', $no_rawat)
          ->where('mlite_satu_sehat_mapping_obat.id_medication', '!=', '')
          ->select(['kode_brng' => 'resep_dokter.kode_brng', 'type' => 'mlite_satu_sehat_mapping_obat.type'])
          ->toArray();
        foreach ((array) $mappedMed as $mm) {
          if (!(isset($mm['type']) && $mm['type'] === 'vaksin')) {
            $row['auto_med_mapped_ready'] = true;
            break;
          }
        }
      } catch (\Throwable $e) {
      }
    }

    $row['auto_lab_mapped_ready'] = false;
    $row['auto_lab_has_nilai'] = false;
    if (!empty($row['permintaan_lab']['noorder'])) {
      try {
        $mappedLab = $this->db('permintaan_pemeriksaan_lab')
          ->join('mlite_satu_sehat_mapping_lab', 'mlite_satu_sehat_mapping_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
          ->where('permintaan_pemeriksaan_lab.noorder', $row['permintaan_lab']['noorder'])
          ->where('mlite_satu_sehat_mapping_lab.code', '!=', '')
          ->limit(1)
          ->oneArray();
        $row['auto_lab_mapped_ready'] = !empty($mappedLab);
      } catch (\Throwable $e) {
      }
      $labHasilCheck = $this->_resolveDetailPeriksaLabHasil($no_rawat, '', $row['permintaan_lab']);
      $row['auto_lab_has_nilai'] = ($labHasilCheck !== null && trim((string) $labHasilCheck['nilai']) !== '');
    }

    $row['auto_rad_mapped_ready'] = false;
    $row['auto_rad_specimen_ready'] = false;
    // Cek seluruh order radiologi pada kunjungan (multi-order), bukan hanya yang pertama.
    try {
      $mappedRadRows = $this->db('permintaan_pemeriksaan_radiologi')
        ->join('permintaan_radiologi', 'permintaan_radiologi.noorder = permintaan_pemeriksaan_radiologi.noorder')
        ->join('mlite_satu_sehat_mapping_rad', 'mlite_satu_sehat_mapping_rad.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('permintaan_radiologi.no_rawat', $no_rawat)
        ->toArray();
      foreach ((array) $mappedRadRows as $mrr) {
        if (trim((string) isset_or($mrr['code'], '')) !== '') {
          $row['auto_rad_mapped_ready'] = true;
        }
        if (trim((string) isset_or($mrr['sampel_code'], '')) !== '') {
          $row['auto_rad_specimen_ready'] = true;
        }
      }
    } catch (\Throwable $e) {
    }

    $sentGigiItems = [];
    foreach ((array) $row['od_items'] as $gi) {
      if (trim((string) isset_or($gi['id_observation'], '')) !== '' && !empty($gi['item'])) {
        $sentGigiItems[(string) $gi['item']] = true;
      }
    }
    $row['auto_odontogram_ready'] = false;
    if (empty($row['id_odontogram'])) {
      try {
        $odSrc = $this->db('mlite_odontogram')->where('no_rawat', $no_rawat)->toArray();
        if (empty($odSrc) && !empty($row['no_rkm_medis']) && !empty($row['tgl_registrasi'])) {
          $odSrc = $this->db('mlite_odontogram')
            ->where('no_rkm_medis', $row['no_rkm_medis'])
            ->where('tgl_input', $row['tgl_registrasi'])
            ->toArray();
        }
        $fdiMap = $this->_dentalFdiMap();
        foreach ((array) $odSrc as $odr) {
          $pem = isset($odr['pemeriksaan']) ? trim((string) $odr['pemeriksaan']) : '';
          $kon = isset($odr['kondisi']) ? trim((string) $odr['kondisi']) : '';
          if ($kon === '' || strtolower($kon) === 'non') {
            continue;
          }
          if (preg_match('/^gg_(\d{2})(?:_[a-zA-Z0-9_]+)?$/i', $pem, $gm) && isset($fdiMap[$gm[1]])) {
            $l5 = $this->_dentalKondisiToL5($kon);
            $itemKey = ($l5 !== null) ? ('gg_' . $gm[1]) : 'other';
            if (!isset($sentGigiItems[$itemKey])) {
              $row['auto_odontogram_ready'] = true;
              break;
            }
          }
        }
      } catch (\Throwable $e) {
      }
    }

    $row['auto_ohis_ready'] = false;
    if (empty($row['id_ohis_total']) && !isset($sentGigiItems['ohis_total'])) {
      try {
        $ohisSrc = $this->db('mlite_ohis')->where('no_rawat', $no_rawat)->limit(1)->desc('tgl_input')->oneArray();
        if (!$ohisSrc && !empty($row['no_rkm_medis']) && !empty($row['tgl_registrasi'])) {
          $ohisSrc = $this->db('mlite_ohis')
            ->where('no_rkm_medis', $row['no_rkm_medis'])
            ->where('tgl_input', $row['tgl_registrasi'])
            ->limit(1)
            ->desc('tgl_input')
            ->oneArray();
        }
        if (is_array($ohisSrc) && !empty($ohisSrc)) {
          $row['auto_ohis_ready'] = true;
        }
      } catch (\Throwable $e) {
      }
    }

    // Status keseluruhan + blocker (sama dengan Data Response)
    if ($row['tgl_pulang'] == '' || $row['tgl_pulang'] === null) {
      $status = 'not_closed';
    } elseif ($row['id_encounter'] != '') {
      $status = ($row['id_condition'] != '') ? 'sent' : 'partial';
    } elseif (empty($row['diagnosa_pasien']) || $row['praktisi_id'] == '' || $row['id_lokasi'] == '' || $row['id_organisasi'] == '') {
      $status = 'blocked';
    } else {
      $status = 'ready';
    }

    $blockers = [];
    if ($row['tgl_pulang'] == '' || $row['tgl_pulang'] === null) {
      $blockers[] = 'Pasien belum closing: tgl. pulang / billing belum diinput.';
    }
    if (empty($row['diagnosa_pasien'])) {
      $blockers[] = 'Diagnosa utama (prioritas 1) belum diinput.';
    }
    if ($row['praktisi_id'] == '') {
      $blockers[] = 'Dokter belum di-mapping ke Satu Sehat (menu Mapping Praktisi).';
    }
    if ($row['id_lokasi'] == '') {
      $blockers[] = 'Unit/Poli belum di-mapping lokasi Satu Sehat (menu Mapping Lokasi).';
    }
    if ($row['id_organisasi'] == '') {
      $blockers[] = 'Unit/Poli belum di-mapping organisasi Satu Sehat (menu Mapping Lokasi).';
    }

    $row['status'] = $status;
    $row['blockers'] = $blockers;
    $row['item_state'] = $this->_computeItemStates($row);
    $row['item_category_state'] = $this->_computeCategoryStates($row['item_state']);

    return $row;
  }

  /**
   * Rencana pengiriman otomatis untuk satu kunjungan.
   * Hanya mengembalikan resource berstatus siap/partial dan sudah melewati gate kelengkapan.
   *
   * @return array [no_rawat, status, blockers?, steps[]]
   */
  public function getAutoSendPlan($no_rawat)
  {
    $row = $this->buildVisitState($no_rawat);
    if ($row === null) {
      return ['no_rawat' => (string) $no_rawat, 'status' => 'not_found', 'steps' => []];
    }

    $conv = $row['no_rawat_converted'];
    $st = $row['item_state'];
    $steps = [];

    $pick = function ($type, $state) use (&$steps, $conv) {
      if (in_array($state, ['ready', 'partial'], true)) {
        $steps[] = ['type' => $type, 'state' => $state];
      }
    };

    // Gate utama: kunjungan harus sudah closing/billing.
    if ($row['status'] === 'not_closed') {
      return ['no_rawat' => $row['no_rawat'], 'status' => 'not_closed', 'blockers' => $row['blockers'], 'steps' => []];
    }

    // Gate prasyarat Encounter: bila Encounter belum terkirim dan masih blocked
    // (mis. praktisi/lokasi/organisasi belum di-mapping), jangan antrekan resource turunan.
    $enc_state = isset_or($st['encounter'], 'empty');
    $enc_siap = in_array($enc_state, ['ready', 'partial'], true);
    $hasEncounter = (($row['id_encounter'] ?? '') !== '') || $enc_siap;
    if (!$hasEncounter) {
      return ['no_rawat' => $row['no_rawat'], 'status' => $row['status'], 'blockers' => $row['blockers'], 'steps' => []];
    }

    // Inti
    $pick('encounter', $enc_state);
    $cond_state = isset_or($st['condition'], 'empty');
    $cond_siap = in_array($cond_state, ['ready', 'partial'], true);
    $hasCondition = (($row['id_condition'] ?? '') !== '') || $cond_siap;
    $pick('condition', $cond_state);
    if ($hasCondition) {
      $pick('clinical_impression', isset_or($st['clinical_impression'], 'empty'));
    }

    // Resume Medis (Composition) belum dilacak item_state; kirim setelah Encounter ada.
    if ($hasEncounter && ($row['id_composition'] ?? '') === '') {
      $steps[] = ['type' => 'composition_resume', 'state' => 'ready'];
    }

    $ttv = [
      'obs_tensi' => 'tensi', 'obs_nadi' => 'nadi', 'obs_rr' => 'respirasi',
      'obs_suhu' => 'suhu', 'obs_spo2' => 'spo2', 'obs_gcs' => 'gcs',
      'obs_tinggi' => 'tinggi', 'obs_berat' => 'berat', 'obs_perut' => 'perut',
      'obs_kesadaran' => 'kesadaran',
    ];
    foreach ($ttv as $key => $slug) {
      $pick('observation_' . $slug, isset_or($st[$key], 'empty'));
    }

    $pick('procedure', isset_or($st['procedure'], 'empty'));
    $pick('diet_gizi', isset_or($st['composition'], 'empty'));
    $pick('vaksin', isset_or($st['vaksin'], 'empty'));
    $pick('care_plan', isset_or($st['careplan'], 'empty'));
    $pick('allergy', isset_or($st['allergy'], 'empty'));
    $pick('questionnaire', isset_or($st['questionnaire'], 'empty'));

    // Apotek: request boleh kapan saja; dispense & statement menunggu penyerahan dan MedicationRequest.
    // Bila tabel detail belum pernah di-seed pada kunjungan baru, pakai deteksi mapping KFA dari buildVisitState.
    $medItemsEmpty = empty($row['med_items']);
    $medReqState = isset_or($st['med_req'], 'empty');
    if ($medItemsEmpty && !empty($row['auto_med_mapped_ready'])) {
      $medReqState = 'ready';
    }
    $medDispState = isset_or($st['med_disp'], 'empty');
    if ($medItemsEmpty && !empty($row['auto_med_mapped_ready'])) {
      $medDispState = 'ready';
    }
    $medStmtState = isset_or($st['med_stmt'], 'empty');
    if ($medItemsEmpty && !empty($row['auto_med_mapped_ready'])) {
      $medStmtState = 'ready';
    }
    $hasMedRequest = ($medReqState === 'done' || $medReqState === 'partial' || $medReqState === 'ready' || ($row['id_medication_request'] ?? '') !== '');
    $tgl_penyerahan = trim((string) ($row['medication_statement'] ?? ''));
    $penyerahan_ok = $tgl_penyerahan !== '' && $tgl_penyerahan !== '0000-00-00';
    $pick('medication_request', $medReqState);
    if ($penyerahan_ok && $hasMedRequest) {
      $pick('medication_dispense', $medDispState);
      $pick('medication_statement', $medStmtState);
    }

    // Laboratorium: request/specimen lebih dulu; hasil menunggu tgl_hasil + nilai terisi.
    $labItemsEmpty = empty($row['lab_items']);
    $labReqState = isset_or($st['lab_req'], 'empty');
    $labSpecState = isset_or($st['lab_spec'], 'empty');
    $labObsState = isset_or($st['lab_obs'], 'empty');
    $labDiagState = isset_or($st['lab_diag'], 'empty');
    if ($labItemsEmpty && !empty($row['auto_lab_mapped_ready'])) {
      $labReqState = 'ready';
      $labSpecState = 'ready';
      $labObsState = 'ready';
      $labDiagState = 'ready';
    }
    $hasLabReq = in_array($labReqState, ['done', 'partial', 'ready'], true);
    $hasLabSpec = in_array($labSpecState, ['done', 'partial', 'ready'], true);
    $lab_hasil_ok = !empty($row['auto_lab_has_nilai']);
    $pick('lab_request', $labReqState);
    if ($hasLabReq) {
      $pick('lab_specimen', $labSpecState);
    }
    if ($lab_hasil_ok && $hasLabReq && $hasLabSpec) {
      $pick('lab_observation', $labObsState);
      $pick('lab_diagnostic', $labDiagState);
    }

    // Radiologi: request/specimen/image lebih dulu; hasil (Observation) & laporan
    // (DiagnosticReport) dikirim bila teks hasil/kesan sudah terisi. tgl_hasil tidak
    // lagi wajib karena waktu hasil dapat diturunkan dari sesi periksa / waktu kirim.
    $radItemsEmpty = empty($row['rad_items']);
    $radReqState = isset_or($st['rad_req'], 'empty');
    $radSpecState = isset_or($st['rad_spec'], 'empty');
    $radObsState = isset_or($st['rad_obs'], 'empty');
    $radDiagState = isset_or($st['rad_diag'], 'empty');
    if ($radItemsEmpty && !empty($row['auto_rad_mapped_ready'])) {
      $radReqState = 'ready';
      $radObsState = 'ready';
      $radDiagState = 'ready';
      if (!empty($row['auto_rad_specimen_ready'])) {
        $radSpecState = 'ready';
      }
    }
    $hasRadReq = in_array($radReqState, ['done', 'partial', 'ready'], true);
    $rad_hasil_ok = is_array($row['hasil_radiologi'])
      && trim((string) isset_or($row['hasil_radiologi']['hasil'], '')) !== '';
    $pick('rad_request', $radReqState);
    if ($hasRadReq && !empty($row['auto_rad_specimen_ready'])) {
      $pick('rad_specimen', $radSpecState);
    }
    if ($hasRadReq) {
      $pick('rad_image', isset_or($st['imaging'], 'empty'));
    }
    if ($rad_hasil_ok && $hasRadReq) {
      $pick('rad_observation', $radObsState);
      $pick('rad_diagnostic', $radDiagState);
    }

    // Odontogram & OHIS (fallback cek sumber bila mlite_satu_sehat_gigi_response belum terisi)
    $odState = isset_or($st['odontogram'], 'empty');
    if ($odState === 'empty' && !empty($row['auto_odontogram_ready'])) {
      $odState = 'ready';
    }
    $ohisState = isset_or($st['ohis'], 'empty');
    if ($ohisState === 'empty' && !empty($row['auto_ohis_ready'])) {
      $ohisState = 'ready';
    }
    $pick('odontogram', $odState);
    $pick('ohis', $ohisState);

    // Tutup siklus Encounter -> finished setelah Condition & resource klinis siap dikirim.
    if ($hasEncounter && $hasCondition && empty($row['encounter_finished'])) {
      $steps[] = ['type' => 'encounter_finish', 'state' => 'ready'];
    }

    // Petakan tipe ke URL endpoint Site (memakai no_rawat tanpa slash).
    $urlMap = [
      'encounter' => '/satu-sehat/encounter/' . $conv,
      'encounter_finish' => '/satu-sehat/encounter-finish/' . $conv,
      'condition' => '/satu-sehat/condition/' . $conv,
      'clinical_impression' => '/satu-sehat/clinical-impression/' . $conv,
      'composition_resume' => '/satu-sehat/composition/' . $conv,
      'procedure' => '/satu-sehat/procedure/' . $conv,
      'diet_gizi' => '/satu-sehat/diet-gizi/' . $conv,
      'vaksin' => '/satu-sehat/vaksin/' . $conv,
      'care_plan' => '/satu-sehat/care-plan/' . $conv,
      'allergy' => '/satu-sehat/allergy/' . $conv,
      'questionnaire' => '/satu-sehat/questionnaire/' . $conv,
      'medication_request' => '/satu-sehat/medication/' . $conv . '/request',
      'medication_dispense' => '/satu-sehat/medication/' . $conv . '/dispense',
      'medication_statement' => '/satu-sehat/medication/' . $conv . '/statement',
      'lab_request' => '/satu-sehat/laboratory/' . $conv . '/request',
      'lab_specimen' => '/satu-sehat/laboratory/' . $conv . '/specimen',
      'lab_observation' => '/satu-sehat/laboratory/' . $conv . '/observation',
      'lab_diagnostic' => '/satu-sehat/laboratory/' . $conv . '/diagnostic',
      'rad_request' => '/satu-sehat/radiology/' . $conv . '/request',
      'rad_specimen' => '/satu-sehat/radiology/' . $conv . '/specimen',
      'rad_observation' => '/satu-sehat/radiology/' . $conv . '/observation',
      'rad_image' => '/satu-sehat/radiology/' . $conv . '/image',
      'rad_diagnostic' => '/satu-sehat/radiology/' . $conv . '/diagnostic',
      'odontogram' => '/satu-sehat/odontogram/' . $conv,
      'ohis' => '/satu-sehat/ohis/' . $conv,
    ];
    foreach ($ttv as $key => $slug) {
      $urlMap['observation_' . $slug] = '/satu-sehat/observation/' . $conv . '/' . $slug;
    }

    $resolved = [];
    foreach ($steps as $s) {
      if (isset($urlMap[$s['type']])) {
        $resolved[] = [
          'type' => $s['type'],
          'state' => $s['state'],
          'url' => $urlMap[$s['type']],
        ];
      }
    }

    return [
      'no_rawat' => $row['no_rawat'],
      'no_rawat_converted' => $conv,
      'status' => $row['status'],
      'steps' => $resolved,
    ];
  }

  private function _addHeaderFiles()
  {
    $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
    $this->core->addCSS(url('assets/css/fixedColumns.dataTables.min.css'));
    $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.fixedColumns.min.js'));
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
  }
}
