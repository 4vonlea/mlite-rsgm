<?php

namespace Plugins\Dashboard;

use Systems\AdminModule;

class Admin extends AdminModule
{
  public function navigation()
  {
    return [
      'Main' => 'main',
    ];
  }

  private function _getRoleLabels(): array
  {
    return [
      'admin' => 'Administrator',
      'manajemen' => 'Manajemen',
      'medis' => 'Dokter / Medis',
      'paramedis' => 'Perawat / Paramedis',
      'koas' => 'Koas / Co-Ass',
      'apoteker' => 'Instalasi Farmasi',
      'laboratorium' => 'Instalasi Laboratorium',
      'radiologi' => 'Instalasi Radiologi',
      'kasir' => 'Kasir / Keuangan',
      'rekammedis' => 'Rekam Medis',
      'pengguna' => 'Pengguna',
    ];
  }

  public function getMain()
  {
    $settings = $this->settings('settings');
    $role = strtolower(trim((string)$this->core->getUserInfo('role', null, true)));
    $access = trim((string)$this->core->getUserInfo('access', null, true));
    $cap = trim((string)$this->core->getUserInfo('cap', null, true));

    $roleLabels = $this->_getRoleLabels();
    $roleLabel = $roleLabels[$role] ?? ucfirst($role ?: 'Pengguna');
    $showExecCharts = in_array($role, ['admin', 'manajemen'], true);
    $canPreviewRoles = ($role === 'admin');

    $previewRoles = [];
    if ($canPreviewRoles) {
      foreach (['admin', 'manajemen', 'medis', 'paramedis', 'koas', 'apoteker', 'laboratorium', 'radiologi', 'kasir', 'rekammedis'] as $rKey) {
        $previewRoles[] = [
          'code' => $rKey,
          'label' => $rKey === 'admin' ? ($roleLabels[$rKey] . ' (Saya)') : ($roleLabels[$rKey] ?? ucfirst($rKey)),
        ];
      }
    }

    return $this->draw('main.html', [
      'settings' => $settings,
      'role' => htmlspecialchars($role, ENT_QUOTES, 'UTF-8'),
      'role_label' => htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'),
      'tgl_indo' => htmlspecialchars($this->_formatTanggalIndo(date('Y-m-d')), ENT_QUOTES, 'UTF-8'),
      'show_exec_charts' => $showExecCharts,
      'can_preview_roles' => $canPreviewRoles,
      'preview_roles' => htmlspecialchars_array($previewRoles),
      'url_summary' => url([ADMIN, 'dashboard', 'summary']),
    ]);
  }

  private function _formatTanggalIndo(string $tgl): string
  {
    $ts = strtotime($tgl) ?: time();
    $hari = [
      'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
      'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
    ];
    $bulan = [
      1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
      5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
      9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return ($hari[date('l', $ts)] ?? '') . ', ' . date('d', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('m', $ts)) . ' ' . date('Y', $ts);
  }

  private function _buildQuickActions(string $role, string $access, string $cap): array
  {
    $allowed = $access === 'all'
      ? null
      : array_filter(array_map('trim', explode(',', $access)));
    $caps = array_filter(array_map('trim', explode(',', $cap)));
    $hasModule = static function (string $dir) use ($allowed): bool {
      return $allowed === null || in_array($dir, $allowed, true);
    };
    $hasCsul = ($role === 'admin' || $access === 'all' || in_array('CSUL', $caps, true));

    $presets = [
      'admin' => [
        ['module' => 'rawat_jalan', 'action' => 'manage', 'label' => 'Rawat Jalan', 'icon' => 'fa-stethoscope', 'tone' => 'blue'],
        ['module' => 'igd', 'action' => 'manage', 'label' => 'IGD', 'icon' => 'fa-ambulance', 'tone' => 'rose'],
        ['module' => 'rawat_inap', 'action' => 'manage', 'label' => 'Rawat Inap', 'icon' => 'fa-bed', 'tone' => 'indigo'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'manage', 'label' => 'Kasir Ralan', 'icon' => 'fa-calculator', 'tone' => 'emerald'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'aps', 'label' => 'Kasir APS', 'icon' => 'fa-user-plus', 'tone' => 'teal'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'apsrekap', 'label' => 'Rekap APS', 'icon' => 'fa-bar-chart', 'tone' => 'amber'],
      ],
      'manajemen' => [
        ['module' => 'laporan', 'action' => 'manage', 'label' => 'Laporan RS', 'icon' => 'fa-line-chart', 'tone' => 'blue'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'report', 'label' => 'Laporan Kasir', 'icon' => 'fa-money', 'tone' => 'emerald'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'apsrekap', 'label' => 'Rekap APS', 'icon' => 'fa-bar-chart', 'tone' => 'teal'],
        ['module' => 'rawat_jalan', 'action' => 'manage', 'label' => 'Rawat Jalan', 'icon' => 'fa-stethoscope', 'tone' => 'indigo'],
        ['module' => 'rawat_inap', 'action' => 'manage', 'label' => 'Rawat Inap', 'icon' => 'fa-bed', 'tone' => 'amber'],
      ],
      'medis' => [
        ['module' => 'dokter_ralan', 'action' => 'manage', 'label' => 'Dokter Ralan', 'icon' => 'fa-user-md', 'tone' => 'blue'],
        ['module' => 'rawat_jalan', 'action' => 'manage', 'label' => 'Rawat Jalan', 'icon' => 'fa-stethoscope', 'tone' => 'teal'],
        ['module' => 'dokter_igd', 'action' => 'manage', 'label' => 'Dokter IGD', 'icon' => 'fa-ambulance', 'tone' => 'rose'],
        ['module' => 'dokter_ranap', 'action' => 'manage', 'label' => 'Dokter Ranap', 'icon' => 'fa-bed', 'tone' => 'indigo'],
        ['module' => 'pasien', 'action' => 'manage', 'label' => 'Data Pasien', 'icon' => 'fa-users', 'tone' => 'amber'],
      ],
      'koas' => [
        ['module' => 'dokter_ralan', 'action' => 'manage', 'label' => 'Dokter Ralan', 'icon' => 'fa-user-md', 'tone' => 'blue'],
        ['module' => 'rawat_jalan', 'action' => 'manage', 'label' => 'Rawat Jalan', 'icon' => 'fa-stethoscope', 'tone' => 'teal'],
        ['module' => 'pasien', 'action' => 'manage', 'label' => 'Data Pasien', 'icon' => 'fa-users', 'tone' => 'indigo'],
      ],
      'paramedis' => [
        ['module' => 'rawat_jalan', 'action' => 'manage', 'label' => 'Rawat Jalan', 'icon' => 'fa-stethoscope', 'tone' => 'blue'],
        ['module' => 'igd', 'action' => 'manage', 'label' => 'IGD', 'icon' => 'fa-ambulance', 'tone' => 'rose'],
        ['module' => 'rawat_inap', 'action' => 'manage', 'label' => 'Rawat Inap', 'icon' => 'fa-bed', 'tone' => 'indigo'],
        ['module' => 'oral_diagnostic', 'action' => 'manage', 'label' => 'Oral Diagnostic', 'icon' => 'fa-medkit', 'tone' => 'teal'],
      ],
      'apoteker' => [
        ['module' => 'apotek_ralan', 'action' => 'manage', 'label' => 'Apotek Ralan', 'icon' => 'fa-medkit', 'tone' => 'blue'],
        ['module' => 'apotek_ranap', 'action' => 'manage', 'label' => 'Apotek Ranap', 'icon' => 'fa-hotel', 'tone' => 'indigo'],
        ['module' => 'apotek_ralan', 'action' => 'aps', 'label' => 'APS Apotek', 'icon' => 'fa-shopping-bag', 'tone' => 'teal'],
        ['module' => 'apotek_ralan', 'action' => 'apsrekap', 'label' => 'Rekap APS', 'icon' => 'fa-bar-chart', 'tone' => 'amber'],
      ],
      'laboratorium' => [
        ['module' => 'laboratorium', 'action' => 'manage', 'label' => 'Lab Ralan', 'icon' => 'fa-flask', 'tone' => 'blue'],
        ['module' => 'laboratorium', 'action' => 'aps', 'label' => 'APS Lab Klinik', 'icon' => 'fa-user-plus', 'tone' => 'teal'],
        ['module' => 'laboratorium', 'action' => 'apsrekap', 'label' => 'Rekap APS Lab', 'icon' => 'fa-bar-chart', 'tone' => 'amber'],
      ],
      'radiologi' => [
        ['module' => 'radiologi', 'action' => 'manage', 'label' => 'Radiologi', 'icon' => 'fa-film', 'tone' => 'blue'],
        ['module' => 'radiologi', 'action' => 'laporanradiologipacs', 'label' => 'Laporan PACS', 'icon' => 'fa-bar-chart', 'tone' => 'teal'],
      ],
      'kasir' => [
        ['module' => 'kasir_rawat_jalan', 'action' => 'manage', 'label' => 'Kasir Ralan', 'icon' => 'fa-calculator', 'tone' => 'blue'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'aps', 'label' => 'Kasir APS', 'icon' => 'fa-user-plus', 'tone' => 'teal'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'report', 'label' => 'Laporan Kasir', 'icon' => 'fa-money', 'tone' => 'emerald'],
        ['module' => 'kasir_rawat_jalan', 'action' => 'apsrekap', 'label' => 'Rekap APS', 'icon' => 'fa-bar-chart', 'tone' => 'amber'],
      ],
      'rekammedis' => [
        ['module' => 'pasien', 'action' => 'manage', 'label' => 'Master Pasien', 'icon' => 'fa-users', 'tone' => 'blue'],
        ['module' => 'rawat_jalan', 'action' => 'manage', 'label' => 'Rawat Jalan', 'icon' => 'fa-stethoscope', 'tone' => 'teal'],
        ['module' => 'igd', 'action' => 'manage', 'label' => 'IGD', 'icon' => 'fa-ambulance', 'tone' => 'rose'],
        ['module' => 'rawat_inap', 'action' => 'manage', 'label' => 'Rawat Inap', 'icon' => 'fa-bed', 'tone' => 'indigo'],
        ['module' => 'laporan', 'action' => 'manage', 'label' => 'Laporan', 'icon' => 'fa-bar-chart', 'tone' => 'amber'],
      ],
    ];

    $candidates = $presets[$role] ?? [];
    if ($hasCsul && in_array($role, ['paramedis', 'medis'], true)) {
      $candidates[] = ['module' => 'rawat_jalan', 'action' => 'apscsu', 'label' => 'APS CSU / CSSD', 'icon' => 'fa-shield', 'tone' => 'amber'];
      $candidates[] = ['module' => 'rawat_jalan', 'action' => 'apslaundry', 'label' => 'APS Laundry', 'icon' => 'fa-tint', 'tone' => 'emerald'];
    }

    $result = [];
    foreach ($candidates as $item) {
      if (!$hasModule($item['module'])) {
        continue;
      }
      if (!is_file(MODULES . '/' . $item['module'] . '/Admin.php')) {
        continue;
      }
      $result[] = [
        'label' => $item['label'],
        'icon' => $item['icon'],
        'tone' => $item['tone'],
        'url' => url([ADMIN, $item['module'], $item['action']]),
      ];
    }

    if (empty($result)) {
      foreach (array_slice($this->_modulesList(), 0, 6) as $mod) {
        $result[] = [
          'label' => (string)($mod['name'] ?? $mod['dir']),
          'icon' => 'fa-' . (string)($mod['icon'] ?? 'th-large'),
          'tone' => 'blue',
          'url' => (string)($mod['url'] ?? '#'),
        ];
      }
    }

    return $result;
  }

  public function getMenu()
  {
    $this->core->addCSS(url(MODULES . '/dashboard/css/admin/dashboard.css?v=1139'));
    $this->core->addJS(url(MODULES . '/dashboard/js/admin/dashboard.js?v=1139'), 'footer');
    echo $this->draw('dashboard.html', ['modules' => htmlspecialchars_array($this->_modulesList())]);
    exit();
  }

  private function _modulesList()
  {
    $modules = array_column($this->db('mlite_modules')->asc('sequence')->toArray(), 'dir');
    $result = [];

    if ($this->core->getUserInfo('access') != 'all') {
      $modules = array_intersect($modules, explode(',', $this->core->getUserInfo('access')));
    }

    foreach ($modules as $name) {
      $files = [
        'info'  => MODULES . '/' . $name . '/Info.php',
        'admin' => MODULES . '/' . $name . '/Admin.php',
      ];

      if (file_exists($files['info']) && file_exists($files['admin'])) {
        $details        = $this->core->getModuleInfo($name);
        $features       = $this->core->getModuleNav($name);

        if (empty($features)) {
          continue;
        }

        $details['url'] = url([ADMIN, $name, array_shift($features)]);
        $details['dir'] = $name;

        $result[] = $details;
      }
    }
    return $result;
  }

  public function postChangeOrderOfNavItem()
  {
    foreach ($_POST as $module => $order) {
      $this->db('mlite_modules')->where('dir', $module)->save(['sequence' => $order]);
    }
    exit();
  }

  public function postUpload()
  {
    if ($photo = isset_or($_FILES['webcam']['tmp_name'], false)) {
      $img = new \Systems\Lib\Image;
      if ($img->load($photo)) {
        if ($img->getInfos('width') < $img->getInfos('height')) {
          $img->crop(0, 0, $img->getInfos('width'), $img->getInfos('width'));
        } else {
          $img->crop(0, 0, $img->getInfos('height'), $img->getInfos('height'));
        }

        if ($img->getInfos('width') > 512) {
          $img->resize(512, 512);
        }
        $gambar = uniqid('photo') . "." . $img->getInfos('type');
      }

      if (isset($img) && $img->getInfos('width')) {
        date_default_timezone_set($this->settings->get('settings.timezone'));
        $img->save(WEBAPPS_PATH . "/presensi/" . $gambar);

        $urlnya         = WEBAPPS_URL . '/presensi/' . $gambar;
        $barcode        = $this->core->getUserInfo('username', null, true);

        $bulan = date('m');
        $tahun = date('Y');
        $hari = date('j');
        $shift = $_GET['shift'] ?? '';

        $idpeg          = $this->db('barcode')->where('barcode', $barcode)->oneArray();
        
        if (!$idpeg) {
          $this->notify('failure', 'ID Pegawai tidak ditemukan!');
          echo 'ID Pegawai tidak ditemukan!';
          exit();
        }

        $jam_jaga       = $this->db('jam_jaga')->join('pegawai', 'pegawai.departemen = jam_jaga.dep_id')->where('pegawai.id', $idpeg['id'])->where('jam_jaga.shift', $shift)->oneArray();

        $jadwal_pegawai = $this->db('jadwal_pegawai')->where('id', $idpeg['id'])->where('h' . $hari, $jam_jaga['shift'] ?? '')->where('bulan', $bulan)->where('tahun', $tahun)->oneArray();
        $jadwal_tambahan = $this->db('jadwal_tambahan')->where('id', $idpeg['id'])->where('h' . $hari, $jam_jaga['shift'] ?? '')->where('bulan', $bulan)->where('tahun', $tahun)->oneArray();
        $isFullAbsen = $this->db('rekap_presensi')->where('id', $idpeg['id'])->where('shift', $jam_jaga['shift'] ?? '')->like('jam_datang', date('Y-m-d') . '%')->oneArray();
        $isAbsen = $this->db('temporary_presensi')->where('id', $idpeg['id'])->oneArray();

        $set_keterlambatan  = $this->db('set_keterlambatan')->oneArray();
        $toleransi      = $set_keterlambatan['toleransi'] ?? 0;
        $terlambat1     = $set_keterlambatan['terlambat1'] ?? 0;
        $terlambat2     = $set_keterlambatan['terlambat2'] ?? 0;

        $toleransi      = (int)$toleransi;
        $terlambat1     = (int)$terlambat1;
        $terlambat2     = (int)$terlambat2;

        if (!$isFullAbsen) {
          if (!$isAbsen) {
            if (!$jadwal_pegawai) {
              if ($jadwal_tambahan) {
                if (empty($urlnya)) {
                  $this->notify('failure', 'Pilih shift dulu...!!!!');
                  echo 'Pilih shift dulu...!!!!';
                } else {

                  $status = 'Tepat Waktu';
                  $jam_masuk = $jam_jaga['jam_masuk'] ?? '00:00:00';

                  if ((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d') . $jam_masuk)) > ($toleransi * 60)) {
                    $status = 'Terlambat Toleransi';
                  }
                  if ((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d') . $jam_masuk)) > ($terlambat1 * 60)) {
                    $status = 'Terlambat I';
                  }
                  if ((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d') . $jam_masuk)) > ($terlambat2 * 60)) {
                    $status = 'Terlambat II';
                  }

                  $keterlambatan = '00:00:00';
                  if (strtotime(date('Y-m-d H:i:s')) - (date('Y-m-d') . $jam_masuk) > ($toleransi * 60)) {
                    $awal  = new \DateTime(date('Y-m-d') . ' ' . $jam_masuk);
                    $akhir = new \DateTime();
                    $diff = $akhir->diff($awal, true); // to make the difference to be always positive.
                    if ($awal > $akhir) {
                     $keterlambatan = $diff->format('');
                     }else{
                     $keterlambatan = $diff->format('%H:%I:%S');
                   }
                  }

                  $insert = $this->db('temporary_presensi')
                    ->save([
                      'id' => $idpeg['id'],
                      'shift' => $jam_jaga['shift'],
                      'jam_datang' => date('Y-m-d H:i:s'),
                      'jam_pulang' => NULL,
                      'status' => $status,
                      'keterlambatan' => $keterlambatan,
                      'durasi' => '',
                      'photo' => $urlnya
                    ]);

                  if ($insert) {
                    $this->notify('success', 'Presensi Masuk jam ' . htmlspecialchars($jam_masuk . ' ' . $status . ' ' . $keterlambatan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    echo htmlspecialchars('Presensi Masuk jam ' . $jam_masuk . ' ' . $status . ' ' . $keterlambatan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                  }
                }
              } else {
                $this->notify('failure', 'ID Pegawai atau jadwal shift tidak sesuai!');
                echo 'ID Pegawai atau jadwal shift tidak sesuai!';
              }
            } else {
              if (empty($urlnya)) {
                $this->notify('failure', 'Pilih shift dulu...!!!!');
                echo 'Pilih shift dulu...!!!!';
              } else {

                $status = 'Tepat Waktu';
                $jam_masuk = $jam_jaga['jam_masuk'] ?? '00:00:00';

                if ((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d') . $jam_masuk)) > ($toleransi * 60)) {
                  $status = 'Terlambat Toleransi';
                }
                if ((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d') . $jam_masuk)) > ($terlambat1 * 60)) {
                  $status = 'Terlambat I';
                }
                if ((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d') . $jam_masuk)) > ($terlambat2 * 60)) {
                  $status = 'Terlambat II';
                }

                $keterlambatan = '00:00:00';
                if (strtotime(date('Y-m-d H:i:s')) - (date('Y-m-d') . $jam_masuk) > ($toleransi * 60)) {
                  $awal  = new \DateTime(date('Y-m-d') . ' ' . $jam_masuk);
                  $akhir = new \DateTime();
                  $diff = $akhir->diff($awal, true); // to make the difference to be always positive.
                  if ($awal > $akhir) {
                     $keterlambatan = $diff->format('');
                     }else{
                     $keterlambatan = $diff->format('%H:%I:%S');
                   }
                }

                $insert = $this->db('temporary_presensi')
                  ->save([
                    'id' => $idpeg['id'],
                    'shift' => $jam_jaga['shift'],
                    'jam_datang' => date('Y-m-d H:i:s'),
                    'jam_pulang' => NULL,
                    'status' => $status,
                    'keterlambatan' => $keterlambatan,
                    'durasi' => '',
                    'photo' => $urlnya
                  ]);

                if ($insert) {
                  $this->notify('success', 'Presensi Masuk jam ' . htmlspecialchars($jam_masuk . ' ' . $status . ' ' . $keterlambatan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                  echo htmlspecialchars('Presensi Masuk jam ' . $jam_masuk . ' ' . $status . ' ' . $keterlambatan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }
              }
            }
          } else {
            if (($jam_jaga['shift'] ?? '') != $isAbsen['shift']) {
              $this->notify('failure', 'ID Pegawai atau jadwal shift tidak sesuai!');
              echo 'ID Pegawai atau jadwal shift tidak sesuai!';
            } else {
              $jamDatang = substr($isAbsen['jam_datang'], 16);
              if ((strtotime(date('Y-m-d H:i')) - strtotime($jamDatang)) < 2 * 60) {
                $this->notify('failure', 'Sabar ... Jangan pencet terus');
                echo 'Sabar ... Jangan pencet terus';
              } else {
                $status = $isAbsen['status'];
                $dayShift = date('Y-m-d');
                if ($isAbsen['shift'] == 'Malam') {
                  $dayShift = substr($isAbsen['jam_datang'], 10);
                  $dayShift = date('Y-m-d', strtotime($dayShift . ' +1 day'));
                }
                $jam_pulang = $jam_jaga['jam_pulang'] ?? '00:00:00';
                if ((strtotime(date('Y-m-d H:i:s')) - strtotime($dayShift . $jam_pulang)) < 0) {
                  $status = $isAbsen['status'] . ' & PSW';
                }

                $awal  = new \DateTime($isAbsen['jam_datang']);
                $akhir = new \DateTime();
                $diff = $akhir->diff($awal, true); // to make the difference to be always positive.
                $durasi = $diff->format('%H:%I:%S');

                $ubah = $this->db('temporary_presensi')
                  ->where('id', $idpeg['id'])
                  ->save([
                    'jam_pulang' => date('Y-m-d H:i:s'),
                    'status' => $status,
                    'durasi' => $durasi
                  ]);

                if ($ubah) {
                  $presensi = $this->db('temporary_presensi')->where('id', $isAbsen['id'])->oneArray();
                  $insert = $this->db('rekap_presensi')
                    ->save([
                      'id' => $presensi['id'],
                      'shift' => $presensi['shift'],
                      'jam_datang' => $presensi['jam_datang'],
                      'jam_pulang' => $presensi['jam_pulang'],
                      'status' => $presensi['status'],
                      'keterlambatan' => $presensi['keterlambatan'],
                      'durasi' => $presensi['durasi'],
                      'keterangan' => '-',
                      'photo' => $presensi['photo']
                    ]);
                  if ($insert) {
                    $this->notify('success', 'Presensi pulang telah disimpan');
                    echo 'Presensi pulang telah disimpan';
                    $this->db('temporary_presensi')->where('id', $isAbsen['id'])->delete();
                  }
                }
              }
            }
          }
        } else {
          $this->notify('failure', 'Anda sudah presensi untuk tanggal ' . date('Y-m-d'));
          echo 'Anda sudah presensi untuk tanggal ' . date('Y-m-d');
        }
      }
    }

    exit();
  }

  public function postGeolocation()
  {

    $idpeg = $this->db('barcode')->where('barcode', $this->core->getUserInfo('username', null, true))->oneArray();

    if (isset($_POST['lat'], $_POST['lng'])) {
      if (!$this->db('mlite_geolocation_presensi')->where('id', $idpeg['id'])->where('tanggal', date('Y-m-d'))->oneArray()) {
        $this->db('mlite_geolocation_presensi')
          ->save([
            'id' => $idpeg['id'],
            'tanggal' => date('Y-m-d'),
            'latitude' => $_POST['lat'],
            'longitude' => $_POST['lng']
          ]);
      }
    }

    exit();
  }

  public function getHelp($dir)
  {
    $files = [
      'info'      => MODULES . '/' . $dir . '/Info.php',
      'help'      => MODULES . '/' . $dir . '/README.md'
    ];

    $module = $this->core->getModuleInfo($dir);
    $module['description'] = $this->tpl->noParse($module['description']);

    // ReadMe.md
    if (file_exists($files['help'])) {
      $parsedown = new \Systems\Lib\Parsedown();
      $module['help'] = $parsedown->text($this->tpl->noParse(file_get_contents($files['help'])));
    }

    $this->tpl->set('module', $module);
    echo $this->tpl->draw(MODULES . '/modules/view/admin/help.html', true);
    exit();
  }

  public function apiStats()
  {
    header('Content-Type: application/json');
    date_default_timezone_set($this->settings->get('settings.timezone'));
    
    $username = $this->core->checkAuth('GET'); 
    if (!$this->core->checkPermission($username, 'can_read', 'dashboard')) { 
        echo json_encode(['status' => 'error', 'message' => 'Invalid User Permission Credentials']);
        exit;
    } 
    
    // Validasi apakah user adalah dokter
    $dokter = $this->db('dokter')->where('kd_dokter', $username)->oneArray();
    if (!$dokter) {
        echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. User bukan dokter. ' . $username]);
        exit;
    }
    
    $kd_dokter = $dokter['kd_dokter'];
    $today = date('Y-m-d');
    $firstDayOfMonth = date('Y-m-01');
    $lastDayOfMonth = date('Y-m-t');

    // 1. Total Pasien (Unik)
    $stmt = $this->db()->pdo()->prepare("SELECT count(DISTINCT no_rkm_medis) FROM reg_periksa WHERE kd_dokter = ? AND stts != 'Batal'");
    $stmt->execute([$kd_dokter]);
    $total_pasien = $stmt->fetchColumn();

    // 2. Bulan Ini (Kunjungan)
    $bulan_ini = $this->db('reg_periksa')
        ->where('kd_dokter', $kd_dokter)
        ->where('tgl_registrasi', '>=', $firstDayOfMonth)
        ->where('tgl_registrasi', '<=', $lastDayOfMonth)
        ->where('stts', '!=', 'Batal')
        ->count();

    // 3. Poli Bulan Ini (Total kunjungan di poli tempat dokter praktek bulan ini - akumulasi)
    $polis_month = $this->db('reg_periksa')
        ->select('kd_poli')
        ->where('kd_dokter', $kd_dokter)
        ->where('tgl_registrasi', '>=', $firstDayOfMonth)
        ->where('tgl_registrasi', '<=', $lastDayOfMonth)
        ->where('stts', '!=', 'Batal')
        ->group('kd_poli')
        ->toArray();
    
    $poli_bulan_ini = 0;
    if($polis_month) {
        $kd_polis = array_column($polis_month, 'kd_poli');
        $placeholders = implode(',', array_fill(0, count($kd_polis), '?'));
        $stmt = $this->db()->pdo()->prepare("SELECT count(no_rawat) FROM reg_periksa WHERE kd_poli IN ($placeholders) AND tgl_registrasi BETWEEN ? AND ? AND stts != 'Batal'");
        $params = array_merge($kd_polis, [$firstDayOfMonth, $lastDayOfMonth]);
        $stmt->execute($params);
        $poli_bulan_ini = $stmt->fetchColumn();
    }

    // 4. Poli Hari Ini
    $polis_today = $this->db('reg_periksa')
        ->select('kd_poli')
        ->where('kd_dokter', $kd_dokter)
        ->where('tgl_registrasi', $today)
        ->where('stts', '!=', 'Batal')
        ->group('kd_poli')
        ->toArray();

    $poli_hari_ini = 0;
    if($polis_today) {
        $kd_polis = array_column($polis_today, 'kd_poli');
        $placeholders = implode(',', array_fill(0, count($kd_polis), '?'));
        $stmt = $this->db()->pdo()->prepare("SELECT count(no_rawat) FROM reg_periksa WHERE kd_poli IN ($placeholders) AND tgl_registrasi = ? AND stts != 'Batal'");
        $params = array_merge($kd_polis, [$today]);
        $stmt->execute($params);
        $poli_hari_ini = $stmt->fetchColumn();
    }

    // 5. Chart Poliklinik Hari Ini
    $chart_data = $this->db('reg_periksa')
        ->select(['reg_periksa.kd_poli', 'count(reg_periksa.no_rawat) as jumlah', 'poliklinik.nm_poli'])
        ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
        ->where('reg_periksa.kd_dokter', $kd_dokter)
        ->where('reg_periksa.tgl_registrasi', $today)
        ->where('reg_periksa.stts', '!=', 'Batal')
        ->group('reg_periksa.kd_poli')
        ->toArray();
    
    $chart_labels = array_column($chart_data, 'nm_poli');
    $chart_values = array_column($chart_data, 'jumlah');

    // 6. Pasien Paling Aktif (Top 10)
    $pasien_aktif = $this->db('reg_periksa')
        ->select(['pasien.nm_pasien', 'count(reg_periksa.no_rawat) as jumlah'])
        ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
        ->where('reg_periksa.kd_dokter', $kd_dokter)
        ->where('reg_periksa.stts', '!=', 'Batal')
        ->group('reg_periksa.no_rkm_medis')
        ->desc('jumlah')
        ->limit(10)
        ->toArray();

    // 7. Antrian 10 Pasien Terakhir
    $antrian_terakhir = $this->db('reg_periksa')
        ->select(['pasien.nm_pasien', 'reg_periksa.stts', 'reg_periksa.no_reg', 'reg_periksa.jam_reg'])
        ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
        ->where('reg_periksa.kd_dokter', $kd_dokter)
        ->where('reg_periksa.tgl_registrasi', $today)
        ->desc('reg_periksa.jam_reg')
        ->limit(10)
        ->toArray();

    return [
        'status' => 'success',
        'data' => [
            'total_pasien' => $total_pasien,
            'bulan_ini' => $bulan_ini,
            'poli_bulan_ini' => $poli_bulan_ini,
            'poli_hari_ini' => $poli_hari_ini,
            'chart' => [
                'labels' => $chart_labels,
                'values' => $chart_values
            ],
            'pasien_aktif' => $pasien_aktif,
            'antrian_terakhir' => $antrian_terakhir
        ]
    ];
  }

  public function getSummary()
  {
    header('Content-Type: application/json');
    try {
      $actualRole = strtolower(trim((string)$this->core->getUserInfo('role', null, true)));
      $actualUsername = trim((string)$this->core->getUserInfo('username', null, true));
      $cap = trim((string)$this->core->getUserInfo('cap', null, true));
      $access = trim((string)$this->core->getUserInfo('access', null, true));
      $igdCode = trim((string)$this->settings->get('settings.igd')) ?: 'UGD';
      $depoRalan = trim((string)$this->settings->get('farmasi.deporalan')) ?: 'APT';

      $effectiveRole = $actualRole;
      $effectiveUsername = $actualUsername;
      $effectiveCap = $cap;
      $effectiveAccess = $access;
      $isPreview = false;

      // Mode Pantau Role: ketat hanya diizinkan untuk akun dengan role 'admin'
      if ($actualRole === 'admin') {
        $reqRole = strtolower(trim((string)($_GET['preview_role'] ?? '')));
        $allowedPreview = ['admin', 'manajemen', 'medis', 'paramedis', 'koas', 'apoteker', 'laboratorium', 'radiologi', 'kasir', 'rekammedis'];
        if ($reqRole !== '' && in_array($reqRole, $allowedPreview, true) && $reqRole !== 'admin') {
          $effectiveRole = $reqRole;
          $effectiveUsername = '';
          $effectiveCap = '';
          $effectiveAccess = 'all';
          $isPreview = true;
        }
      }

      $payload = $this->buildRoleSummary($this->db()->pdo(), $effectiveRole, $effectiveCap, $effectiveAccess, $igdCode, $depoRalan, $effectiveUsername);
      $roleLabels = $this->_getRoleLabels();
      $payload['role_label'] = $roleLabels[$effectiveRole] ?? ucfirst($effectiveRole ?: 'Pengguna');
      $payload['is_preview'] = $isPreview;

      echo json_encode($payload);
    } catch (\Throwable $e) {
      error_log('[dashboard:summary] ' . $e->getMessage());
      echo json_encode(['status' => 'error', 'message' => 'Gagal memuat ringkasan beranda.']);
    }
    exit();
  }

  public function buildRoleSummary(\PDO $pdo, string $role, string $capRaw, string $accessRaw, string $igdCode = 'UGD', string $depoRalan = 'APT', string $username = ''): array
  {
    $today = date('Y-m-d');
    $hasApsTable = (bool)$pdo->query("SHOW TABLES LIKE 'mlite_aps_transaksi'")->fetchColumn();
    $fmtRp = static function (float $v): string {
      return 'Rp ' . number_format((int)round($v), 0, ',', '.');
    };
    $fmtNum = static function ($v): string {
      return number_format((int)$v, 0, ',', '.');
    };
    $mkUrl = static function (array $parts): string {
      return function_exists('url') ? url($parts) : '#';
    };

    $kpis = [];
    $table = [
      'title' => 'Aktivitas Hari Ini',
      'action_label' => '',
      'action_url' => '#',
      'columns' => [],
      'rows' => [],
      'empty_text' => 'Belum ada data hari ini.',
    ];
    $exec = null;
    $scopeNote = 'Ringkasan operasional hari ini';

    // Helper: Ranap aktif
    $ranapAktif = 0;
    try {
      $ranapAktif = (int)$pdo->query("SELECT COUNT(*) FROM kamar_inap WHERE stts_pulang = '-'")->fetchColumn();
    } catch (\Throwable $e) {
      $ranapAktif = 0;
    }

    // Helper: APS hari ini
    $apsTodayCnt = 0;
    $apsTodayTotal = 0.0;
    if ($hasApsTable) {
      $stAps = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_bayar),0) AS tot FROM mlite_aps_transaksi WHERE tgl_transaksi = ? AND status_bayar != 'Batal'");
      $stAps->execute([$today]);
      $apsRow = $stAps->fetch(\PDO::FETCH_ASSOC) ?: [];
      $apsTodayCnt = (int)($apsRow['cnt'] ?? 0);
      $apsTodayTotal = (float)($apsRow['tot'] ?? 0);
    }

    if (in_array($role, ['admin', 'manajemen'], true)) {
      $scopeNote = 'Ringkasan eksekutif & operasional seluruh rumah sakit hari ini';

      $stReg = $pdo->prepare("
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN kd_poli = ? THEN 1 ELSE 0 END) AS igd,
          SUM(CASE WHEN kd_poli != ? THEN 1 ELSE 0 END) AS ralan,
          SUM(CASE WHEN stts_daftar = 'Baru' THEN 1 ELSE 0 END) AS baru,
          SUM(CASE WHEN kd_pj = 'BPJ' THEN 1 ELSE 0 END) AS bpjs,
          SUM(CASE WHEN kd_pj != 'BPJ' THEN 1 ELSE 0 END) AS umum
        FROM reg_periksa
        WHERE tgl_registrasi = ? AND stts != 'Batal'
      ");
      $stReg->execute([$igdCode, $igdCode, $today]);
      $reg = $stReg->fetch(\PDO::FETCH_ASSOC) ?: [];
      $totReg = (int)($reg['total'] ?? 0);
      $ralanCnt = (int)($reg['ralan'] ?? 0);
      $igdCnt = (int)($reg['igd'] ?? 0);
      $baruCnt = (int)($reg['baru'] ?? 0);
      $bpjsCnt = (int)($reg['bpjs'] ?? 0);
      $umumCnt = (int)($reg['umum'] ?? 0);
      $pctBpjs = $totReg > 0 ? round(($bpjsCnt / $totReg) * 100) : 0;

      // Penerimaan Kasir hari ini
      $stBill = $pdo->prepare("
        SELECT
          COUNT(*) AS cnt,
          COALESCE(SUM(jumlah_bayar), 0) AS total,
          COALESCE(SUM(CASE WHEN LOWER(keterangan) LIKE '%non%tunai%' OR LOWER(keterangan) LIKE '%transfer%' OR LOWER(keterangan) LIKE '%edc%' OR LOWER(keterangan) LIKE '%debit%' OR LOWER(keterangan) LIKE '%qris%' THEN jumlah_bayar ELSE 0 END), 0) AS nontunai
        FROM mlite_billing
        WHERE (kd_billing LIKE 'RJ%' OR kd_billing LIKE 'APS-%') AND tgl_billing = ?
      ");
      $stBill->execute([$today]);
      $bill = $stBill->fetch(\PDO::FETCH_ASSOC) ?: [];
      $billTotal = (float)($bill['total'] ?? 0);
      $billNonTunai = (float)($bill['nontunai'] ?? 0);
      $billTunai = max(0.0, $billTotal - $billNonTunai);

      $kpis = [
        [
          'label' => 'Kunjungan Hari Ini',
          'value' => $fmtNum($totReg),
          'sub' => 'Ralan: ' . $fmtNum($ralanCnt) . ' • IGD: ' . $fmtNum($igdCnt) . ' • Baru: ' . $fmtNum($baruCnt),
          'accent' => 'blue',
          'icon' => 'fa-users',
        ],
        [
          'label' => 'Ranap Aktif & APS',
          'value' => $fmtNum($ranapAktif) . ' / ' . $fmtNum($apsTodayCnt),
          'sub' => 'Ranap Dirawat: ' . $fmtNum($ranapAktif) . ' • APS Hari Ini: ' . $fmtNum($apsTodayCnt),
          'accent' => 'indigo',
          'icon' => 'fa-bed',
        ],
        [
          'label' => 'Penjamin (BPJS / Umum)',
          'value' => $fmtNum($bpjsCnt) . ' / ' . $fmtNum($umumCnt),
          'sub' => 'BPJS ' . $pctBpjs . '% • Umum & Lainnya ' . (100 - $pctBpjs) . '%',
          'accent' => 'teal',
          'icon' => 'fa-id-card-o',
        ],
        [
          'label' => 'Penerimaan Kasir Hari Ini',
          'value' => $fmtRp($billTotal),
          'sub' => 'Tunai: ' . $fmtRp($billTunai) . ' • Non-Tunai: ' . $fmtRp($billNonTunai),
          'accent' => 'emerald',
          'icon' => 'fa-money',
        ],
      ];

      // Grafik tren 7 hari terakhir
      $start7 = date('Y-m-d', strtotime('-6 days'));
      $stTrendReg = $pdo->prepare("
        SELECT tgl_registrasi AS tgl, COUNT(*) AS cnt
        FROM reg_periksa
        WHERE tgl_registrasi BETWEEN ? AND ? AND stts != 'Batal'
        GROUP BY tgl_registrasi
      ");
      $stTrendReg->execute([$start7, $today]);
      $regByDay = [];
      foreach ($stTrendReg->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $regByDay[(string)$r['tgl']] = (int)$r['cnt'];
      }
      $apsByDay = [];
      if ($hasApsTable) {
        $stTrendAps = $pdo->prepare("
          SELECT tgl_transaksi AS tgl, COUNT(*) AS cnt
          FROM mlite_aps_transaksi
          WHERE tgl_transaksi BETWEEN ? AND ? AND status_bayar != 'Batal'
          GROUP BY tgl_transaksi
        ");
        $stTrendAps->execute([$start7, $today]);
        foreach ($stTrendAps->fetchAll(\PDO::FETCH_ASSOC) as $r) {
          $apsByDay[(string)$r['tgl']] = (int)$r['cnt'];
        }
      }
      $hariShort = ['Sun' => 'Min', 'Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum', 'Sat' => 'Sab'];
      $trend7d = [];
      for ($i = 6; $i >= 0; $i--) {
        $dStr = date('Y-m-d', strtotime("-{$i} days"));
        $ts = strtotime($dStr);
        $trend7d[] = [
          'tgl' => $dStr,
          'label' => ($hariShort[date('D', $ts)] ?? date('D', $ts)) . ' ' . date('d/m', $ts),
          'reg' => $regByDay[$dStr] ?? 0,
          'aps' => $apsByDay[$dStr] ?? 0,
        ];
      }

      // Top 6 poliklinik hari ini
      $stPoli = $pdo->prepare("
        SELECT pol.nm_poli, COUNT(*) AS cnt
        FROM reg_periksa r
        INNER JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
        WHERE r.tgl_registrasi = ? AND r.stts != 'Batal'
        GROUP BY r.kd_poli, pol.nm_poli
        ORDER BY cnt DESC
        LIMIT 6
      ");
      $stPoli->execute([$today]);
      $topPoli = [];
      foreach ($stPoli->fetchAll(\PDO::FETCH_ASSOC) as $p) {
        $topPoli[] = ['nm_poli' => (string)$p['nm_poli'], 'cnt' => (int)$p['cnt']];
      }

      // Ringkasan APS per unit hari ini
      $apsUnits = [];
      if ($hasApsTable) {
        $uLabels = ['apotek' => 'Apotek', 'laboratorium' => 'Lab Klinik', 'csu' => 'CSU/CSSD', 'laundry' => 'Laundry'];
        $stAU = $pdo->prepare("
          SELECT unit, COUNT(*) AS cnt, COALESCE(SUM(total_bayar),0) AS tot
          FROM mlite_aps_transaksi
          WHERE tgl_transaksi = ? AND status_bayar != 'Batal'
          GROUP BY unit
        ");
        $stAU->execute([$today]);
        $auMap = [];
        foreach ($stAU->fetchAll(\PDO::FETCH_ASSOC) as $a) {
          $auMap[(string)$a['unit']] = ['cnt' => (int)$a['cnt'], 'tot' => (float)$a['tot']];
        }
        foreach ($uLabels as $uk => $ul) {
          $apsUnits[] = [
            'unit' => $uk,
            'label' => $ul,
            'cnt' => $auMap[$uk]['cnt'] ?? 0,
            'total_rp' => $fmtRp($auMap[$uk]['tot'] ?? 0.0),
          ];
        }
      }

      $exec = [
        'trend_7d' => $trend7d,
        'top_poli' => $topPoli,
        'aps_units' => $apsUnits,
      ];

      // 8 Pendaftaran Terbaru Hari Ini
      $stLatest = $pdo->prepare("
        SELECT r.jam_reg, r.no_rkm_medis, p.nm_pasien, pol.nm_poli, d.nm_dokter, pj.png_jawab, r.stts
        FROM reg_periksa r
        INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
        LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
        LEFT JOIN penjab pj ON pj.kd_pj = r.kd_pj
        WHERE r.tgl_registrasi = ? AND r.stts != 'Batal'
        ORDER BY r.jam_reg DESC, r.no_rawat DESC
        LIMIT 8
      ");
      $stLatest->execute([$today]);
      $rows = [];
      foreach ($stLatest->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $st = (string)($r['stts'] ?? 'Belum');
        $rows[] = [
          'cells' => [
            substr((string)$r['jam_reg'], 0, 5),
            (string)$r['no_rkm_medis'],
            (string)$r['nm_pasien'],
            (string)($r['nm_poli'] ?: '-'),
            (string)($r['nm_dokter'] ?: '-'),
            (string)($r['png_jawab'] ?: '-'),
            $st,
          ],
          'badge' => [
            'col' => 6,
            'text' => $st,
            'tone' => $st === 'Sudah' ? 'ok' : ($st === 'Belum' ? 'warn' : 'info'),
          ],
        ];
      }
      $table = [
        'title' => 'Pendaftaran Pasien Terbaru Hari Ini',
        'action_label' => 'Buka Rawat Jalan',
        'action_url' => $mkUrl([ADMIN, 'rawat_jalan', 'manage']),
        'columns' => ['Jam', 'No. RM', 'Nama Pasien', 'Poliklinik', 'Dokter', 'Penjamin', 'Status'],
        'rows' => $rows,
        'empty_text' => 'Belum ada pendaftaran pasien hari ini.',
      ];
    } elseif (in_array($role, ['medis', 'paramedis', 'koas'], true)) {
      $caps = array_values(array_filter(array_map('trim', explode(',', $capRaw))));
      $poliWhere = 'r.tgl_registrasi = ? AND r.stts != ?';
      $poliParams = [$today, 'Batal'];
      $isDoctorScoped = false;

      if ($role === 'medis' && $username !== '') {
        $stDok = $pdo->prepare("SELECT nm_dokter FROM dokter WHERE kd_dokter = ? LIMIT 1");
        $stDok->execute([$username]);
        $nmDok = (string)($stDok->fetchColumn() ?: '');
        $poliWhere .= ' AND r.kd_dokter = ?';
        $poliParams[] = $username;
        if (empty($caps) || !in_array($igdCode, $caps, true)) {
          $poliWhere .= ' AND r.kd_poli != ?';
          $poliParams[] = $igdCode;
        }
        $isDoctorScoped = true;
        $scopeNote = 'Pasien ' . ($nmDok !== '' ? $nmDok : $username) . ' hari ini';
      } elseif (!empty($caps)) {
        $inPh = implode(',', array_fill(0, count($caps), '?'));
        $poliWhere .= " AND r.kd_poli IN ($inPh)";
        $poliParams = array_merge($poliParams, $caps);
        $scopeNote = 'Unit/Poli sesuai kewenangan (' . implode(', ', array_slice($caps, 0, 6)) . (count($caps) > 6 ? ', ...' : '') . ')';
      } else {
        $poliWhere .= ' AND r.kd_poli != ?';
        $poliParams[] = $igdCode;
        $scopeNote = 'Seluruh dokter & poliklinik rawat jalan hari ini';
      }

      $stPoliStat = $pdo->prepare("
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN r.stts = 'Belum' THEN 1 ELSE 0 END) AS belum,
          SUM(CASE WHEN r.stts = 'Sudah' THEN 1 ELSE 0 END) AS sudah
        FROM reg_periksa r
        WHERE $poliWhere
      ");
      $stPoliStat->execute($poliParams);
      $ps = $stPoliStat->fetch(\PDO::FETCH_ASSOC) ?: [];

      $stIgd = $pdo->prepare("SELECT COUNT(*) FROM reg_periksa WHERE tgl_registrasi = ? AND kd_poli = ? AND stts != 'Batal'");
      $stIgd->execute([$today, $igdCode]);
      $igdToday = (int)$stIgd->fetchColumn();

      $kpis = [
        [
          'label' => $isDoctorScoped ? 'Pasien Anda Hari Ini' : 'Pasien Poli Hari Ini',
          'value' => $fmtNum($ps['total'] ?? 0),
          'sub' => $isDoctorScoped ? 'Terdaftar pada dokter Anda hari ini' : 'Total terdaftar aktif di poli Anda',
          'accent' => 'blue',
          'icon' => 'fa-users',
        ],
        [
          'label' => 'Menunggu Diperiksa',
          'value' => $fmtNum($ps['belum'] ?? 0),
          'sub' => 'Status Belum diperiksa hari ini',
          'accent' => 'amber',
          'icon' => 'fa-clock-o',
        ],
        [
          'label' => 'Sudah Diperiksa',
          'value' => $fmtNum($ps['sudah'] ?? 0),
          'sub' => 'Selesai pelayanan hari ini',
          'accent' => 'emerald',
          'icon' => 'fa-check-circle',
        ],
        [
          'label' => 'IGD Hari Ini / Ranap Aktif',
          'value' => $fmtNum($igdToday) . ' / ' . $fmtNum($ranapAktif),
          'sub' => 'IGD: ' . $fmtNum($igdToday) . ' • Ranap Dirawat: ' . $fmtNum($ranapAktif),
          'accent' => 'indigo',
          'icon' => 'fa-bed',
        ],
      ];

      $stQueue = $pdo->prepare("
        SELECT r.no_reg, r.jam_reg, r.no_rkm_medis, p.nm_pasien, pol.nm_poli, d.nm_dokter, pj.png_jawab, r.stts
        FROM reg_periksa r
        INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
        LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
        LEFT JOIN penjab pj ON pj.kd_pj = r.kd_pj
        WHERE $poliWhere AND r.stts = 'Belum'
        ORDER BY r.no_reg ASC, r.jam_reg ASC
        LIMIT 8
      ");
      $stQueue->execute($poliParams);
      $rows = [];
      foreach ($stQueue->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
          'cells' => [
            (string)$r['no_reg'],
            substr((string)$r['jam_reg'], 0, 5),
            (string)$r['no_rkm_medis'],
            (string)$r['nm_pasien'],
            (string)($r['nm_poli'] ?: '-'),
            (string)($r['nm_dokter'] ?: '-'),
            (string)($r['png_jawab'] ?: '-'),
            'Menunggu',
          ],
          'badge' => ['col' => 7, 'text' => 'Menunggu', 'tone' => 'warn'],
        ];
      }
      $primaryTarget = $role === 'medis' ? [ADMIN, 'dokter_ralan', 'manage'] : [ADMIN, 'rawat_jalan', 'manage'];
      $table = [
        'title' => 'Antrian Pasien Menunggu Diperiksa',
        'action_label' => $role === 'medis' ? 'Buka Dokter Ralan' : 'Buka Rawat Jalan',
        'action_url' => $mkUrl($primaryTarget),
        'columns' => ['No. Reg', 'Jam', 'No. RM', 'Nama Pasien', 'Poliklinik', 'Dokter', 'Penjamin', 'Status'],
        'rows' => $rows,
        'empty_text' => 'Tidak ada pasien menunggu pada poli Anda saat ini.',
      ];
    } elseif ($role === 'apoteker') {
      $scopeNote = 'Antrian resep farmasi, transaksi APS Apotek, dan pemantauan stok depo ' . $depoRalan;

      $stResep = $pdo->prepare("
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN tgl_perawatan = '0000-00-00' OR tgl_perawatan IS NULL THEN 1 ELSE 0 END) AS pending,
          SUM(CASE WHEN status = 'ralan' THEN 1 ELSE 0 END) AS ralan,
          SUM(CASE WHEN status = 'ranap' THEN 1 ELSE 0 END) AS ranap
        FROM resep_obat
        WHERE tgl_peresepan = ?
      ");
      $stResep->execute([$today]);
      $rs = $stResep->fetch(\PDO::FETCH_ASSOC) ?: [];

      $apsAptCnt = 0;
      $apsAptTot = 0.0;
      if ($hasApsTable) {
        $stApt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_bayar),0) AS tot FROM mlite_aps_transaksi WHERE unit = 'apotek' AND tgl_transaksi = ? AND status_bayar != 'Batal'");
        $stApt->execute([$today]);
        $aRow = $stApt->fetch(\PDO::FETCH_ASSOC) ?: [];
        $apsAptCnt = (int)($aRow['cnt'] ?? 0);
        $apsAptTot = (float)($aRow['tot'] ?? 0);
      }

      $stLow = $pdo->prepare("
        SELECT COUNT(*)
        FROM gudangbarang g
        INNER JOIN databarang d ON d.kode_brng = g.kode_brng
        WHERE g.kd_bangsal = ? AND d.status = '1' AND g.stok > 0 AND g.stok <= 10
      ");
      $stLow->execute([$depoRalan]);
      $lowStock = (int)$stLow->fetchColumn();

      $kpis = [
        [
          'label' => 'Resep Masuk Hari Ini',
          'value' => $fmtNum($rs['total'] ?? 0),
          'sub' => 'Ralan: ' . $fmtNum($rs['ralan'] ?? 0) . ' • Ranap: ' . $fmtNum($rs['ranap'] ?? 0),
          'accent' => 'blue',
          'icon' => 'fa-medkit',
        ],
        [
          'label' => 'Belum Divalidasi',
          'value' => $fmtNum($rs['pending'] ?? 0),
          'sub' => 'Resep menunggu proses apotek',
          'accent' => 'amber',
          'icon' => 'fa-hourglass-half',
        ],
        [
          'label' => 'APS Apotek Hari Ini',
          'value' => $fmtNum($apsAptCnt),
          'sub' => 'Total tagihan: ' . $fmtRp($apsAptTot),
          'accent' => 'teal',
          'icon' => 'fa-shopping-bag',
        ],
        [
          'label' => 'Stok Menipis (Depo ' . $depoRalan . ')',
          'value' => $fmtNum($lowStock),
          'sub' => 'Item aktif dengan stok 1–10',
          'accent' => 'rose',
          'icon' => 'fa-exclamation-triangle',
        ],
      ];

      $stPend = $pdo->prepare("
        SELECT ro.no_resep, ro.jam_peresepan, r.no_rkm_medis, p.nm_pasien, d.nm_dokter, ro.status, ro.tgl_perawatan
        FROM resep_obat ro
        INNER JOIN reg_periksa r ON r.no_rawat = ro.no_rawat
        INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN dokter d ON d.kd_dokter = ro.kd_dokter
        WHERE ro.tgl_peresepan = ? AND (ro.tgl_perawatan = '0000-00-00' OR ro.tgl_perawatan IS NULL)
        ORDER BY ro.jam_peresepan DESC
        LIMIT 8
      ");
      $stPend->execute([$today]);
      $rows = [];
      foreach ($stPend->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
          'cells' => [
            (string)$r['no_resep'],
            substr((string)$r['jam_peresepan'], 0, 5),
            (string)$r['no_rkm_medis'],
            (string)$r['nm_pasien'],
            (string)($r['nm_dokter'] ?: '-'),
            strtoupper((string)$r['status']),
            'Belum Validasi',
          ],
          'badge' => ['col' => 6, 'text' => 'Belum Validasi', 'tone' => 'warn'],
        ];
      }
      $table = [
        'title' => 'Resep Hari Ini Menunggu Validasi',
        'action_label' => 'Buka Apotek Ralan',
        'action_url' => $mkUrl([ADMIN, 'apotek_ralan', 'manage']),
        'columns' => ['No. Resep', 'Jam', 'No. RM', 'Nama Pasien', 'Dokter', 'Unit', 'Status'],
        'rows' => $rows,
        'empty_text' => 'Semua resep hari ini sudah divalidasi.',
      ];
    } elseif ($role === 'laboratorium') {
      $scopeNote = 'Permintaan laboratorium klinik & transaksi APS Lab hari ini';

      $stLab = $pdo->prepare("
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN tgl_hasil = '0000-00-00' OR tgl_hasil IS NULL THEN 1 ELSE 0 END) AS pending,
          SUM(CASE WHEN tgl_hasil IS NOT NULL AND tgl_hasil != '0000-00-00' THEN 1 ELSE 0 END) AS done
        FROM permintaan_lab
        WHERE tgl_permintaan = ?
      ");
      $stLab->execute([$today]);
      $lb = $stLab->fetch(\PDO::FETCH_ASSOC) ?: [];

      $apsLabCnt = 0;
      $apsLabTot = 0.0;
      if ($hasApsTable) {
        $stAL = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_bayar),0) AS tot FROM mlite_aps_transaksi WHERE unit = 'laboratorium' AND tgl_transaksi = ? AND status_bayar != 'Batal'");
        $stAL->execute([$today]);
        $aRow = $stAL->fetch(\PDO::FETCH_ASSOC) ?: [];
        $apsLabCnt = (int)($aRow['cnt'] ?? 0);
        $apsLabTot = (float)($aRow['tot'] ?? 0);
      }

      $kpis = [
        [
          'label' => 'Permintaan Lab Hari Ini',
          'value' => $fmtNum($lb['total'] ?? 0),
          'sub' => 'Order masuk Ralan & Ranap',
          'accent' => 'blue',
          'icon' => 'fa-flask',
        ],
        [
          'label' => 'Menunggu Hasil',
          'value' => $fmtNum($lb['pending'] ?? 0),
          'sub' => 'Belum input/validasi hasil',
          'accent' => 'amber',
          'icon' => 'fa-clock-o',
        ],
        [
          'label' => 'Selesai Hasil',
          'value' => $fmtNum($lb['done'] ?? 0),
          'sub' => 'Sudah terisi hasil hari ini',
          'accent' => 'emerald',
          'icon' => 'fa-check-circle',
        ],
        [
          'label' => 'APS Lab Klinik Hari Ini',
          'value' => $fmtNum($apsLabCnt),
          'sub' => 'Total tagihan: ' . $fmtRp($apsLabTot),
          'accent' => 'teal',
          'icon' => 'fa-user-plus',
        ],
      ];

      $stPendL = $pdo->prepare("
        SELECT pl.noorder, pl.jam_permintaan, r.no_rkm_medis, p.nm_pasien, d.nm_dokter, pl.status
        FROM permintaan_lab pl
        INNER JOIN reg_periksa r ON r.no_rawat = pl.no_rawat
        INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN dokter d ON d.kd_dokter = pl.dokter_perujuk
        WHERE pl.tgl_permintaan = ? AND (pl.tgl_hasil = '0000-00-00' OR pl.tgl_hasil IS NULL)
        ORDER BY pl.jam_permintaan DESC
        LIMIT 8
      ");
      $stPendL->execute([$today]);
      $rows = [];
      foreach ($stPendL->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
          'cells' => [
            (string)$r['noorder'],
            substr((string)$r['jam_permintaan'], 0, 5),
            (string)$r['no_rkm_medis'],
            (string)$r['nm_pasien'],
            (string)($r['nm_dokter'] ?: '-'),
            strtoupper((string)$r['status']),
            'Menunggu Hasil',
          ],
          'badge' => ['col' => 6, 'text' => 'Menunggu Hasil', 'tone' => 'warn'],
        ];
      }
      $table = [
        'title' => 'Permintaan Lab Menunggu Hasil',
        'action_label' => 'Buka Laboratorium',
        'action_url' => $mkUrl([ADMIN, 'laboratorium', 'manage']),
        'columns' => ['No. Order', 'Jam', 'No. RM', 'Nama Pasien', 'Dokter Perujuk', 'Unit', 'Status'],
        'rows' => $rows,
        'empty_text' => 'Semua permintaan lab hari ini sudah selesai.',
      ];
    } elseif ($role === 'radiologi') {
      $scopeNote = 'Permintaan pemeriksaan radiologi hari ini';

      $stRad = $pdo->prepare("
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN tgl_hasil = '0000-00-00' OR tgl_hasil IS NULL THEN 1 ELSE 0 END) AS pending,
          SUM(CASE WHEN tgl_hasil IS NOT NULL AND tgl_hasil != '0000-00-00' THEN 1 ELSE 0 END) AS done
        FROM permintaan_radiologi
        WHERE tgl_permintaan = ?
      ");
      $stRad->execute([$today]);
      $rd = $stRad->fetch(\PDO::FETCH_ASSOC) ?: [];

      $stRegToday = $pdo->prepare("SELECT COUNT(*) FROM reg_periksa WHERE tgl_registrasi = ? AND stts != 'Batal'");
      $stRegToday->execute([$today]);
      $regToday = (int)$stRegToday->fetchColumn();

      $kpis = [
        [
          'label' => 'Permintaan Radiologi',
          'value' => $fmtNum($rd['total'] ?? 0),
          'sub' => 'Order masuk hari ini',
          'accent' => 'blue',
          'icon' => 'fa-film',
        ],
        [
          'label' => 'Menunggu Expertise',
          'value' => $fmtNum($rd['pending'] ?? 0),
          'sub' => 'Belum terisi hasil hari ini',
          'accent' => 'amber',
          'icon' => 'fa-clock-o',
        ],
        [
          'label' => 'Selesai Hasil',
          'value' => $fmtNum($rd['done'] ?? 0),
          'sub' => 'Expertise selesai hari ini',
          'accent' => 'emerald',
          'icon' => 'fa-check-circle',
        ],
        [
          'label' => 'Total Kunjungan RS',
          'value' => $fmtNum($regToday),
          'sub' => 'Pasien Ralan & IGD hari ini',
          'accent' => 'indigo',
          'icon' => 'fa-users',
        ],
      ];

      $stPendR = $pdo->prepare("
        SELECT pr.noorder, pr.jam_permintaan, r.no_rkm_medis, p.nm_pasien, d.nm_dokter, pr.status
        FROM permintaan_radiologi pr
        INNER JOIN reg_periksa r ON r.no_rawat = pr.no_rawat
        INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN dokter d ON d.kd_dokter = pr.dokter_perujuk
        WHERE pr.tgl_permintaan = ? AND (pr.tgl_hasil = '0000-00-00' OR pr.tgl_hasil IS NULL)
        ORDER BY pr.jam_permintaan DESC
        LIMIT 8
      ");
      $stPendR->execute([$today]);
      $rows = [];
      foreach ($stPendR->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
          'cells' => [
            (string)$r['noorder'],
            substr((string)$r['jam_permintaan'], 0, 5),
            (string)$r['no_rkm_medis'],
            (string)$r['nm_pasien'],
            (string)($r['nm_dokter'] ?: '-'),
            strtoupper((string)$r['status']),
            'Menunggu',
          ],
          'badge' => ['col' => 6, 'text' => 'Menunggu', 'tone' => 'warn'],
        ];
      }
      $table = [
        'title' => 'Permintaan Radiologi Menunggu Hasil',
        'action_label' => 'Buka Radiologi',
        'action_url' => $mkUrl([ADMIN, 'radiologi', 'manage']),
        'columns' => ['No. Order', 'Jam', 'No. RM', 'Nama Pasien', 'Dokter Perujuk', 'Unit', 'Status'],
        'rows' => $rows,
        'empty_text' => 'Semua permintaan radiologi hari ini sudah selesai.',
      ];
    } elseif ($role === 'kasir') {
      $scopeNote = 'Penerimaan kasir hari ini & pemantauan tagihan belum lunas (Ralan + APS)';

      $stBill = $pdo->prepare("
        SELECT
          COUNT(*) AS cnt,
          COALESCE(SUM(jumlah_bayar), 0) AS total,
          COALESCE(SUM(CASE WHEN LOWER(keterangan) LIKE '%non%tunai%' OR LOWER(keterangan) LIKE '%transfer%' OR LOWER(keterangan) LIKE '%edc%' OR LOWER(keterangan) LIKE '%debit%' OR LOWER(keterangan) LIKE '%qris%' THEN jumlah_bayar ELSE 0 END), 0) AS nontunai
        FROM mlite_billing
        WHERE (kd_billing LIKE 'RJ%' OR kd_billing LIKE 'APS-%') AND tgl_billing = ?
      ");
      $stBill->execute([$today]);
      $bill = $stBill->fetch(\PDO::FETCH_ASSOC) ?: [];
      $billTotal = (float)($bill['total'] ?? 0);
      $billNonTunai = (float)($bill['nontunai'] ?? 0);
      $billTunai = max(0.0, $billTotal - $billNonTunai);

      $stUnpaidRalan = $pdo->prepare("SELECT COUNT(*) FROM reg_periksa WHERE tgl_registrasi = ? AND status_bayar = 'Belum Bayar' AND stts != 'Batal'");
      $stUnpaidRalan->execute([$today]);
      $unpaidRalan = (int)$stUnpaidRalan->fetchColumn();

      $apsArrearsCnt = 0;
      $apsArrearsSum = 0.0;
      $rows = [];
      if ($hasApsTable) {
        $stArr = $pdo->query("
          SELECT COUNT(*) AS cnt, COALESCE(SUM(GREATEST(0, total_bayar - jumlah_bayar)), 0) AS sisa
          FROM mlite_aps_transaksi
          WHERE status_bayar IN ('Belum', 'Cicil')
        ");
        $aRow = $stArr->fetch(\PDO::FETCH_ASSOC) ?: [];
        $apsArrearsCnt = (int)($aRow['cnt'] ?? 0);
        $apsArrearsSum = (float)($aRow['sisa'] ?? 0);

        $stApsList = $pdo->query("
          SELECT no_aps, tgl_transaksi, unit, nama_pasien, total_bayar, jumlah_bayar, status_bayar
          FROM mlite_aps_transaksi
          WHERE status_bayar IN ('Belum', 'Cicil')
          ORDER BY tgl_transaksi DESC, id DESC
          LIMIT 8
        ");
        $uMap = ['apotek' => 'Apotek', 'laboratorium' => 'Lab Klinik', 'csu' => 'CSU/CSSD', 'laundry' => 'Laundry'];
        foreach ($stApsList->fetchAll(\PDO::FETCH_ASSOC) as $a) {
          $sisa = max(0.0, (float)$a['total_bayar'] - (float)$a['jumlah_bayar']);
          $st = (string)$a['status_bayar'];
          $rows[] = [
            'cells' => [
              (string)$a['no_aps'],
              (string)$a['tgl_transaksi'],
              $uMap[$a['unit']] ?? strtoupper((string)$a['unit']),
              (string)$a['nama_pasien'],
              $fmtRp((float)$a['total_bayar']),
              $fmtRp($sisa),
              $st === 'Cicil' ? 'Cicilan' : 'Belum Bayar',
            ],
            'badge' => ['col' => 6, 'text' => $st === 'Cicil' ? 'Cicilan' : 'Belum Bayar', 'tone' => $st === 'Cicil' ? 'info' : 'warn'],
          ];
        }
      }

      $kpis = [
        [
          'label' => 'Penerimaan Hari Ini',
          'value' => $fmtRp($billTotal),
          'sub' => $fmtNum($bill['cnt'] ?? 0) . ' pembayaran tercatat (RJ + APS)',
          'accent' => 'emerald',
          'icon' => 'fa-money',
        ],
        [
          'label' => 'Tunai / Non-Tunai',
          'value' => $fmtRp($billTunai),
          'sub' => 'Non-Tunai (QRIS/Transfer/EDC): ' . $fmtRp($billNonTunai),
          'accent' => 'teal',
          'icon' => 'fa-credit-card',
        ],
        [
          'label' => 'Ralan Belum Bayar (Hari Ini)',
          'value' => $fmtNum($unpaidRalan),
          'sub' => 'Kunjungan rawat jalan menunggu kasir',
          'accent' => 'blue',
          'icon' => 'fa-wheelchair',
        ],
        [
          'label' => 'Piutang APS (Lintas Tanggal)',
          'value' => $fmtRp($apsArrearsSum),
          'sub' => $fmtNum($apsArrearsCnt) . ' transaksi APS Belum/Cicil',
          'accent' => 'amber',
          'icon' => 'fa-clock-o',
        ],
      ];

      $table = [
        'title' => 'Tagihan APS Belum Lunas & Cicilan (Lintas Tanggal)',
        'action_label' => 'Buka Kasir APS',
        'action_url' => $mkUrl([ADMIN, 'kasir_rawat_jalan', 'aps']),
        'columns' => ['No. APS', 'Tgl. Transaksi', 'Unit', 'Pasien / Pemohon', 'Total Tagihan', 'Sisa Tagihan', 'Status'],
        'rows' => $rows,
        'empty_text' => 'Tidak ada tunggakan atau cicilan APS.',
      ];
    } else {
      // rekammedis & pengguna fallback
      $scopeNote = 'Ringkasan pendaftaran pasien & kunjungan hari ini';

      $stReg = $pdo->prepare("
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN stts_daftar = 'Baru' THEN 1 ELSE 0 END) AS baru,
          SUM(CASE WHEN stts_daftar != 'Baru' THEN 1 ELSE 0 END) AS lama,
          SUM(CASE WHEN kd_pj = 'BPJ' THEN 1 ELSE 0 END) AS bpjs,
          SUM(CASE WHEN kd_pj != 'BPJ' THEN 1 ELSE 0 END) AS umum
        FROM reg_periksa
        WHERE tgl_registrasi = ? AND stts != 'Batal'
      ");
      $stReg->execute([$today]);
      $reg = $stReg->fetch(\PDO::FETCH_ASSOC) ?: [];

      $kpis = [
        [
          'label' => 'Pendaftaran Hari Ini',
          'value' => $fmtNum($reg['total'] ?? 0),
          'sub' => 'Total kunjungan Ralan & IGD aktif',
          'accent' => 'blue',
          'icon' => 'fa-users',
        ],
        [
          'label' => 'Pasien Baru / Lama',
          'value' => $fmtNum($reg['baru'] ?? 0) . ' / ' . $fmtNum($reg['lama'] ?? 0),
          'sub' => 'Baru: ' . $fmtNum($reg['baru'] ?? 0) . ' • Lama: ' . $fmtNum($reg['lama'] ?? 0),
          'accent' => 'teal',
          'icon' => 'fa-user-plus',
        ],
        [
          'label' => 'BPJS / Umum',
          'value' => $fmtNum($reg['bpjs'] ?? 0) . ' / ' . $fmtNum($reg['umum'] ?? 0),
          'sub' => 'Komposisi penjamin hari ini',
          'accent' => 'emerald',
          'icon' => 'fa-id-card-o',
        ],
        [
          'label' => 'Ranap Aktif & APS',
          'value' => $fmtNum($ranapAktif) . ' / ' . $fmtNum($apsTodayCnt),
          'sub' => 'Ranap Dirawat: ' . $fmtNum($ranapAktif) . ' • APS Hari Ini: ' . $fmtNum($apsTodayCnt),
          'accent' => 'indigo',
          'icon' => 'fa-bed',
        ],
      ];

      $stLatest = $pdo->prepare("
        SELECT r.jam_reg, r.no_rkm_medis, p.nm_pasien, pol.nm_poli, d.nm_dokter, pj.png_jawab, r.stts_daftar
        FROM reg_periksa r
        INNER JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
        LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
        LEFT JOIN penjab pj ON pj.kd_pj = r.kd_pj
        WHERE r.tgl_registrasi = ? AND r.stts != 'Batal'
        ORDER BY r.jam_reg DESC, r.no_rawat DESC
        LIMIT 8
      ");
      $stLatest->execute([$today]);
      $rows = [];
      foreach ($stLatest->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $sd = (string)($r['stts_daftar'] ?: 'Lama');
        $rows[] = [
          'cells' => [
            substr((string)$r['jam_reg'], 0, 5),
            (string)$r['no_rkm_medis'],
            (string)$r['nm_pasien'],
            (string)($r['nm_poli'] ?: '-'),
            (string)($r['nm_dokter'] ?: '-'),
            (string)($r['png_jawab'] ?: '-'),
            $sd,
          ],
          'badge' => ['col' => 6, 'text' => $sd, 'tone' => $sd === 'Baru' ? 'info' : 'muted'],
        ];
      }
      $table = [
        'title' => 'Pendaftaran Pasien Terbaru Hari Ini',
        'action_label' => 'Buka Data Pasien',
        'action_url' => $mkUrl([ADMIN, 'pasien', 'manage']),
        'columns' => ['Jam', 'No. RM', 'Nama Pasien', 'Poliklinik', 'Dokter', 'Penjamin', 'Jenis'],
        'rows' => $rows,
        'empty_text' => 'Belum ada pendaftaran pasien hari ini.',
      ];
    }

    $rmeBundle = $this->_buildRmeCompliance($pdo, $role, $capRaw, $username, $igdCode, $mkUrl);

    return [
      'status' => 'success',
      'role' => $role,
      'scope_note' => $scopeNote,
      'updated_at' => date('H:i:s'),
      'kpis' => $kpis,
      'table' => $table,
      'exec' => $exec,
      'rme_reminder' => $rmeBundle['reminder'],
      'rme_panel' => $rmeBundle['panel'],
    ];
  }

  /**
   * Wrapper kompatibilitas lama.
   */
  protected function _buildRmeReminder(\PDO $pdo, string $role, string $capRaw, string $username, string $igdCode, callable $mkUrl): ?array
  {
    $bundle = $this->_buildRmeCompliance($pdo, $role, $capRaw, $username, $igdCode, $mkUrl);
    return $bundle['reminder'];
  }

  /**
   * Pengingat progres 100%, daftar To-Do pasien belum lengkap, dan pantauan Unit/DPJP + Modul SATUSEHAT terendah.
   */
  protected function _buildRmeCompliance(\PDO $pdo, string $role, string $capRaw, string $username, string $igdCode, callable $mkUrl): array
  {
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $sevenAgo = date('Y-m-d', strtotime('-6 days'));
    $hourNow = (int)date('G');
    $isNearClosing = ($hourNow >= 14);
    $caps = array_values(array_filter(array_map('trim', explode(',', $capRaw))));
    $fmtWaktu = function (?string $tgl, ?string $jam) use ($today): string {
      $t = trim((string)$tgl);
      $j = substr(trim((string)$jam), 0, 5);
      if ($t === $today) {
        return 'Hari ini' . ($j !== '' ? ' ' . $j : '');
      }
      if (strlen($t) >= 10) {
        return substr($t, 8, 2) . '/' . substr($t, 5, 2) . ($j !== '' ? ' ' . $j : '');
      }
      return $t !== '' ? $t : '-';
    };
    $slaInfo = function (?string $tgl) use ($today, $isNearClosing): array {
      if ((string)$tgl !== $today) {
        return ['text' => 'Hampir/Lewat 24 jam', 'tone' => 'danger'];
      }
      if ($isNearClosing) {
        return ['text' => 'Menjelang pulang', 'tone' => 'danger'];
      }
      return ['text' => 'Target hari ini', 'tone' => 'warn'];
    };

    try {
      // 1. Role Kasir: pasien sudah diperiksa/pulang tapi belum closing (syarat auto-send SATUSEHAT)
      if ($role === 'kasir') {
        $winStart = $today;
        $riStart = $yesterday;
        $winLabel = 'Hari Ini';

        $queryKasirCounts = function (string $rjFrom, string $riFrom) use ($pdo, $today): array {
          $stRalan = $pdo->prepare("
            SELECT
              COUNT(*) AS total_ralan,
              SUM(CASE WHEN b.no_rawat IS NULL THEN 1 ELSE 0 END) AS belum_closing
            FROM reg_periksa r
            LEFT JOIN mlite_billing b ON b.no_rawat = r.no_rawat
            WHERE r.tgl_registrasi BETWEEN ? AND ?
              AND r.stts != 'Batal'
              AND (r.stts = 'Sudah' OR EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat))
          ");
          $stRalan->execute([$rjFrom, $today]);
          $rRow = $stRalan->fetch(\PDO::FETCH_ASSOC) ?: [];
          $totRj = (int)($rRow['total_ralan'] ?? 0);
          $blmRj = (int)($rRow['belum_closing'] ?? 0);

          $totRi = 0;
          $blmRi = 0;
          try {
            $stRi = $pdo->prepare("
              SELECT
                COUNT(DISTINCT ki.no_rawat) AS total_ri,
                COUNT(DISTINCT CASE WHEN b.no_rawat IS NULL THEN ki.no_rawat END) AS belum_ri
              FROM kamar_inap ki
              LEFT JOIN mlite_billing b ON b.no_rawat = ki.no_rawat AND b.kd_billing LIKE 'RI%'
              WHERE ki.tgl_keluar BETWEEN ? AND ?
                AND ki.stts_pulang != '-'
            ");
            $stRi->execute([$riFrom, $today]);
            $riRow = $stRi->fetch(\PDO::FETCH_ASSOC) ?: [];
            $totRi = (int)($riRow['total_ri'] ?? 0);
            $blmRi = (int)($riRow['belum_ri'] ?? 0);
          } catch (\Throwable $e) {
          }
          return [$totRj, $blmRj, $totRi, $blmRi];
        };

        list($totalRalan, $belumClosing, $totalRanap, $belumClosingRi) = $queryKasirCounts($winStart, $riStart);
        if (($totalRalan + $totalRanap) <= 0) {
          $winStart = $sevenAgo;
          $riStart = $sevenAgo;
          $winLabel = '7 Hari Terakhir';
          list($totalRalan, $belumClosing, $totalRanap, $belumClosingRi) = $queryKasirCounts($winStart, $riStart);
        }

        $totalAll = $totalRalan + $totalRanap;
        if ($totalAll <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'Pengingat Closing & SATUSEHAT RME (7 Hari Terakhir)',
              'message' => 'Belum ada kunjungan siap closing pada 7 hari terakhir. Pantauan SATUSEHAT RME aktif otomatis saat pelayanan berjalan.',
              'pct' => 100.0,
              'done_count' => 0,
              'total_count' => 0,
              'pending_count' => 0,
              'sla_badge' => 'Pantauan Aktif',
              'chips' => [],
              'action_label' => 'Buka Kasir Ralan',
              'action_url' => $mkUrl([ADMIN, 'kasir_rawat_jalan', 'manage']),
              'has_panel' => true,
            ],
            'panel' => [
              'mode' => 'todo_list',
              'tab_label' => 'To-Do Closing & SATUSEHAT',
              'pending_badge' => 0,
              'subtitle' => 'Kunjungan selesai periksa/pulang yang menunggu closing kasir agar Encounter SATUSEHAT terkirim otomatis.',
              'items' => [],
              'empty_text' => 'Belum ada antrean closing kasir pada 7 hari terakhir.',
            ],
          ];
        }
        $pendingAll = $belumClosing + $belumClosingRi;
        $doneAll = max(0, $totalAll - $pendingAll);
        $pct = round(($doneAll / $totalAll) * 100, 1);

        $todoItems = [];
        if ($belumClosingRi > 0) {
          try {
            $stTodoRi = $pdo->prepare("
              SELECT ki.no_rawat, ki.tgl_keluar, ki.jam_keluar, r.no_rkm_medis, p.nm_pasien, ki.kd_kamar
              FROM kamar_inap ki
              JOIN reg_periksa r ON r.no_rawat = ki.no_rawat
              JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
              LEFT JOIN mlite_billing b ON b.no_rawat = ki.no_rawat AND b.kd_billing LIKE 'RI%'
              WHERE ki.tgl_keluar BETWEEN ? AND ?
                AND ki.stts_pulang != '-'
                AND b.no_rawat IS NULL
              ORDER BY ki.tgl_keluar ASC, ki.jam_keluar DESC
              LIMIT 5
            ");
            $stTodoRi->execute([$riStart, $today]);
            foreach ($stTodoRi->fetchAll(\PDO::FETCH_ASSOC) as $tr) {
              $sla = $slaInfo($tr['tgl_keluar'] ?? '');
              $todoItems[] = [
                'waktu' => $fmtWaktu($tr['tgl_keluar'] ?? '', $tr['jam_keluar'] ?? ''),
                'no_rm' => (string)$tr['no_rkm_medis'],
                'nm_pasien' => (string)$tr['nm_pasien'],
                'unit_dpjp' => 'Ranap ' . (string)($tr['kd_kamar'] ?: '-'),
                'missing' => [
                  ['label' => 'Ranap Pulang Belum Closing', 'tone' => 'danger'],
                  ['label' => 'Auto-send SATUSEHAT tertahan', 'tone' => 'info'],
                ],
                'sla_text' => $sla['text'],
                'sla_tone' => $sla['tone'],
                'action_label' => 'Closing Ranap',
                'action_url' => $mkUrl([ADMIN, 'kasir_rawat_inap', 'manage']),
              ];
            }
          } catch (\Throwable $e) {
          }
        }
        if ($belumClosing > 0 && count($todoItems) < 10) {
          $remLimit = 10 - count($todoItems);
          $stTodoRj = $pdo->prepare("
            SELECT r.no_rawat, r.tgl_registrasi, r.jam_reg, r.no_rkm_medis, p.nm_pasien, pol.nm_poli, pj.png_jawab
            FROM reg_periksa r
            JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
            LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
            LEFT JOIN penjab pj ON pj.kd_pj = r.kd_pj
            LEFT JOIN mlite_billing b ON b.no_rawat = r.no_rawat
            WHERE r.tgl_registrasi BETWEEN ? AND ?
              AND r.stts != 'Batal'
              AND (r.stts = 'Sudah' OR EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat))
              AND b.no_rawat IS NULL
            ORDER BY r.tgl_registrasi ASC, r.jam_reg ASC
            LIMIT " . (int)$remLimit
          );
          $stTodoRj->execute([$winStart, $today]);
          foreach ($stTodoRj->fetchAll(\PDO::FETCH_ASSOC) as $tr) {
            $sla = $slaInfo($tr['tgl_registrasi'] ?? '');
            $todoItems[] = [
              'waktu' => $fmtWaktu($tr['tgl_registrasi'] ?? '', $tr['jam_reg'] ?? ''),
              'no_rm' => (string)$tr['no_rkm_medis'],
              'nm_pasien' => (string)$tr['nm_pasien'],
              'unit_dpjp' => trim((string)($tr['nm_poli'] ?: '-') . ' (' . (string)($tr['png_jawab'] ?: '-') . ')'),
              'missing' => [
                ['label' => 'Belum Closing Kasir', 'tone' => 'warn'],
                ['label' => 'Encounter SATUSEHAT', 'tone' => 'info'],
              ],
              'sla_text' => $sla['text'],
              'sla_tone' => $sla['tone'],
              'action_label' => 'Closing Ralan',
              'action_url' => $mkUrl([ADMIN, 'kasir_rawat_jalan', 'manage']),
            ];
          }
        }

        $panel = [
          'mode' => 'todo_list',
          'tab_label' => 'To-Do Closing & SATUSEHAT',
          'pending_badge' => $pendingAll,
          'subtitle' => 'Kunjungan selesai periksa/pulang yang menunggu closing kasir agar Encounter SATUSEHAT terkirim otomatis.',
          'items' => $todoItems,
          'empty_text' => 'Seluruh kunjungan selesai periksa/pulang sudah di-closing kasir (100%).',
        ];

        if ($pendingAll <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'Closing Kasir & SATUSEHAT 100% Lengkap',
              'message' => 'Seluruh ' . number_format($totalAll, 0, ',', '.') . ' kunjungan selesai periksa/pulang sudah di-closing. Pengiriman SATUSEHAT berjalan lancar.',
              'pct' => 100.0,
              'done_count' => $totalAll,
              'total_count' => $totalAll,
              'pending_count' => 0,
              'sla_badge' => 'Target 100% Tercapai',
              'chips' => [],
              'action_label' => 'Buka Kasir Ralan',
              'action_url' => $mkUrl([ADMIN, 'kasir_rawat_jalan', 'manage']),
              'has_panel' => true,
            ],
            'panel' => $panel,
          ];
        }

        $chips = [];
        if ($belumClosing > 0) $chips[] = ['label' => 'Ralan Siap Closing', 'count' => $belumClosing, 'tone' => 'warn'];
        if ($belumClosingRi > 0) $chips[] = ['label' => 'Ranap Pulang Belum Closing', 'count' => $belumClosingRi, 'tone' => 'danger'];
        $isDanger = ($belumClosingRi > 0 || $isNearClosing);
        return [
          'reminder' => [
            'tone' => $isDanger ? 'danger' : 'warn',
            'title' => 'Pengingat Closing & SATUSEHAT RME',
            'message' => 'Masih ada ' . number_format($pendingAll, 0, ',', '.') . ' kunjungan menunggu closing kasir (termasuk pasien BPJS) agar pengiriman Encounter & RME SATUSEHAT berjalan otomatis.',
            'pct' => $pct,
            'done_count' => $doneAll,
            'total_count' => $totalAll,
            'pending_count' => $pendingAll,
            'sla_badge' => $belumClosingRi > 0 ? 'Prioritas Ranap Pulang' : ($isNearClosing ? 'Menjelang Jam Pulang' : 'Target Selesai Hari Ini'),
            'chips' => $chips,
            'action_label' => 'Buka Kasir Ralan',
            'action_url' => $mkUrl([ADMIN, 'kasir_rawat_jalan', 'manage']),
            'secondary_action_label' => $belumClosingRi > 0 ? 'Buka Kasir Ranap' : '',
            'secondary_action_url' => $belumClosingRi > 0 ? $mkUrl([ADMIN, 'kasir_rawat_inap', 'manage']) : '',
            'has_panel' => true,
          ],
          'panel' => $panel,
        ];
      }

      // 2. Role Radiologi: teks expertise (DiagnosticReport) & foto DICOM PACS (ImagingStudy)
      if ($role === 'radiologi') {
        $radRows = [];
        $hasPacs = true;
        try {
          $pdo->query("SELECT 1 FROM mlite_mini_pacs_study LIMIT 1");
        } catch (\Throwable $e) {
          $hasPacs = false;
        }
        $hasSsResp = true;
        try {
          $pdo->query("SELECT 1 FROM mlite_satu_sehat_response LIMIT 1");
        } catch (\Throwable $e) {
          $hasSsResp = false;
        }
        $dicomExpr = '0';
        if ($hasPacs && $hasSsResp) {
          $dicomExpr = "CASE WHEN NOT EXISTS (SELECT 1 FROM mlite_mini_pacs_study mp WHERE mp.no_rawat = pr.no_rawat) AND NOT EXISTS (SELECT 1 FROM mlite_satu_sehat_response ss WHERE ss.no_rawat = pr.no_rawat AND COALESCE(ss.id_imaging_study, '') != '') THEN 1 ELSE 0 END";
        } elseif ($hasPacs) {
          $dicomExpr = "CASE WHEN NOT EXISTS (SELECT 1 FROM mlite_mini_pacs_study mp WHERE mp.no_rawat = pr.no_rawat) THEN 1 ELSE 0 END";
        }

        $winStart = $yesterday;
        $winLabel = '2 Hari Terakhir';
        $stRad = $pdo->prepare("
          SELECT
            r.no_rawat, r.tgl_registrasi, r.jam_reg, r.no_rkm_medis, p.nm_pasien, pol.nm_poli,
            CASE WHEN NOT EXISTS (SELECT 1 FROM hasil_radiologi hr WHERE hr.no_rawat = pr.no_rawat AND TRIM(COALESCE(hr.hasil, '')) != '') THEN 1 ELSE 0 END AS belum_exp,
            $dicomExpr AS belum_dicom
          FROM (
            SELECT DISTINCT no_rawat FROM permintaan_radiologi WHERE tgl_permintaan BETWEEN ? AND ?
            UNION
            SELECT DISTINCT no_rawat FROM periksa_radiologi WHERE tgl_periksa BETWEEN ? AND ?
          ) pr
          JOIN reg_periksa r ON r.no_rawat = pr.no_rawat AND r.stts != 'Batal'
          JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
          LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
          ORDER BY r.tgl_registrasi ASC, r.jam_reg DESC
        ");
        $stRad->execute([$winStart, $today, $winStart, $today]);
        $radRows = $stRad->fetchAll(\PDO::FETCH_ASSOC);
        if (count($radRows) <= 0) {
          $winStart = $sevenAgo;
          $winLabel = '7 Hari Terakhir';
          $stRad->execute([$winStart, $today, $winStart, $today]);
          $radRows = $stRad->fetchAll(\PDO::FETCH_ASSOC);
        }

        $totalRad = count($radRows);
        if ($totalRad <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'SATUSEHAT RME Radiologi (7 Hari Terakhir)',
              'message' => 'Belum ada pemeriksaan radiologi dalam 7 hari terakhir.',
              'pct' => 100.0,
              'done_count' => 0,
              'total_count' => 0,
              'pending_count' => 0,
              'sla_badge' => 'Pantauan Aktif',
              'chips' => [],
              'action_label' => 'Buka Radiologi',
              'action_url' => $mkUrl([ADMIN, 'radiologi', 'manage']),
              'has_panel' => true,
            ],
            'panel' => [
              'mode' => 'todo_list',
              'tab_label' => 'To-Do Radiologi & SATUSEHAT',
              'pending_badge' => 0,
              'subtitle' => 'Pemeriksaan radiologi yang belum memiliki teks expertise atau foto DICOM.',
              'items' => [],
              'empty_text' => 'Belum ada pemeriksaan radiologi dalam 7 hari terakhir.',
            ],
          ];
        }
        $belumExp = 0;
        $belumDicom = 0;
        $pendingRad = 0;
        $kemarinRad = 0;
        $todoItems = [];
        foreach ($radRows as $rr) {
          $bExp = (int)($rr['belum_exp'] ?? 0) === 1;
          $bDic = (int)($rr['belum_dicom'] ?? 0) === 1;
          if ($bExp) $belumExp++;
          if ($bDic) $belumDicom++;
          if ($bExp || $bDic) {
            $pendingRad++;
            if ((string)$rr['tgl_registrasi'] !== $today) $kemarinRad++;
            if (count($todoItems) < 10) {
              $miss = [];
              if ($bExp) $miss[] = ['label' => 'Belum Expertise', 'tone' => 'danger'];
              if ($bDic) $miss[] = ['label' => 'DICOM/PACS Kosong', 'tone' => 'warn'];
              $sla = $slaInfo($rr['tgl_registrasi'] ?? '');
              $todoItems[] = [
                'waktu' => $fmtWaktu($rr['tgl_registrasi'] ?? '', $rr['jam_reg'] ?? ''),
                'no_rm' => (string)$rr['no_rkm_medis'],
                'nm_pasien' => (string)$rr['nm_pasien'],
                'unit_dpjp' => (string)($rr['nm_poli'] ?: '-'),
                'missing' => $miss,
                'sla_text' => $sla['text'],
                'sla_tone' => $sla['tone'],
                'action_label' => 'Input Hasil',
                'action_url' => $mkUrl([ADMIN, 'radiologi', 'manage']),
              ];
            }
          }
        }

        $doneRad = max(0, $totalRad - $pendingRad);
        $pct = round(($doneRad / $totalRad) * 100, 1);
        $panel = [
          'mode' => 'todo_list',
          'tab_label' => 'To-Do Radiologi & SATUSEHAT',
          'pending_badge' => $pendingRad,
          'subtitle' => 'Pemeriksaan radiologi (' . $winLabel . ') yang belum memiliki teks expertise atau foto DICOM.',
          'items' => $todoItems,
          'empty_text' => 'Semua pemeriksaan radiologi (' . $winLabel . ') sudah lengkap expertise & DICOM (100%).',
        ];

        if ($pendingRad <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'SATUSEHAT RME Radiologi 100% Lengkap (' . $winLabel . ')',
              'message' => 'Seluruh ' . number_format($totalRad, 0, ',', '.') . ' pemeriksaan radiologi sudah terisi teks expertise dan DICOM PACS.',
              'pct' => 100.0,
              'done_count' => $totalRad,
              'total_count' => $totalRad,
              'pending_count' => 0,
              'sla_badge' => 'Target 100% Tercapai',
              'chips' => [],
              'action_label' => 'Buka Radiologi',
              'action_url' => $mkUrl([ADMIN, 'radiologi', 'manage']),
              'has_panel' => true,
            ],
            'panel' => $panel,
          ];
        }

        $chips = [];
        if ($belumExp > 0) $chips[] = ['label' => 'Belum Expertise (DiagnosticReport)', 'count' => $belumExp, 'tone' => 'danger'];
        if ($belumDicom > 0) $chips[] = ['label' => 'DICOM/PACS Kosong (ImagingStudy)', 'count' => $belumDicom, 'tone' => 'warn'];
        return [
          'reminder' => [
            'tone' => ($belumExp > 0 || $kemarinRad > 0 || $isNearClosing) ? 'danger' : 'warn',
            'title' => 'Pengingat SATUSEHAT RME: Unit Radiologi (' . $winLabel . ')',
            'message' => 'Lengkapi teks bacaan/expertise dan pastikan foto DICOM masuk ke Mini PACS agar DiagnosticReport dan ImagingStudy terkirim 100% ke SATUSEHAT.',
            'pct' => $pct,
            'done_count' => $doneRad,
            'total_count' => $totalRad,
            'pending_count' => $pendingRad,
            'sla_badge' => $kemarinRad > 0 ? ($kemarinRad . ' order kemarin belum lengkap') : ($isNearClosing ? 'Menjelang Jam Pulang' : 'Target Selesai Hari Ini'),
            'chips' => $chips,
            'action_label' => 'Buka Radiologi',
            'action_url' => $mkUrl([ADMIN, 'radiologi', 'manage']),
            'has_panel' => true,
          ],
          'panel' => $panel,
        ];
      }

      // 3. Role Laboratorium: nilai hasil Lab PK (Observation & DiagnosticReport)
      if ($role === 'laboratorium') {
        $winStart = $yesterday;
        $winLabel = '2 Hari Terakhir';
        $stLab = $pdo->prepare("
          SELECT
            r.no_rawat, r.tgl_registrasi, r.jam_reg, r.no_rkm_medis, p.nm_pasien, pol.nm_poli,
            CASE WHEN NOT EXISTS (SELECT 1 FROM detail_periksa_lab dpl WHERE dpl.no_rawat = pl.no_rawat AND TRIM(COALESCE(dpl.nilai, '')) != '') THEN 1 ELSE 0 END AS belum_nilai
          FROM (
            SELECT DISTINCT p1.no_rawat
            FROM permintaan_lab p1
            JOIN permintaan_pemeriksaan_lab ppl ON ppl.noorder = p1.noorder
            JOIN jns_perawatan_lab j1 ON j1.kd_jenis_prw = ppl.kd_jenis_prw
            WHERE p1.tgl_permintaan BETWEEN ? AND ?
              AND j1.kategori = 'PK'
              AND EXISTS (SELECT 1 FROM template_laboratorium tl WHERE tl.kd_jenis_prw = ppl.kd_jenis_prw)
            UNION
            SELECT DISTINCT p2.no_rawat
            FROM periksa_lab p2
            JOIN jns_perawatan_lab j2 ON j2.kd_jenis_prw = p2.kd_jenis_prw
            WHERE p2.tgl_periksa BETWEEN ? AND ?
              AND j2.kategori = 'PK'
              AND EXISTS (SELECT 1 FROM template_laboratorium tl WHERE tl.kd_jenis_prw = p2.kd_jenis_prw)
          ) pl
          JOIN reg_periksa r ON r.no_rawat = pl.no_rawat AND r.stts != 'Batal'
          JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
          LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
          ORDER BY r.tgl_registrasi ASC, r.jam_reg DESC
        ");
        $stLab->execute([$winStart, $today, $winStart, $today]);
        $labRows = $stLab->fetchAll(\PDO::FETCH_ASSOC);
        if (count($labRows) <= 0) {
          $winStart = $sevenAgo;
          $winLabel = '7 Hari Terakhir';
          $stLab->execute([$winStart, $today, $winStart, $today]);
          $labRows = $stLab->fetchAll(\PDO::FETCH_ASSOC);
        }

        $totalLab = count($labRows);
        if ($totalLab <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'SATUSEHAT RME Laboratorium (7 Hari Terakhir)',
              'message' => 'Belum ada pemeriksaan Lab PK dalam 7 hari terakhir.',
              'pct' => 100.0,
              'done_count' => 0,
              'total_count' => 0,
              'pending_count' => 0,
              'sla_badge' => 'Pantauan Aktif',
              'chips' => [],
              'action_label' => 'Buka Laboratorium',
              'action_url' => $mkUrl([ADMIN, 'laboratorium', 'manage']),
              'has_panel' => true,
            ],
            'panel' => [
              'mode' => 'todo_list',
              'tab_label' => 'To-Do Lab PK & SATUSEHAT',
              'pending_badge' => 0,
              'subtitle' => 'Pemeriksaan Lab PK yang nilai hasilnya belum diisi.',
              'items' => [],
              'empty_text' => 'Belum ada pemeriksaan Lab PK dalam 7 hari terakhir.',
            ],
          ];
        }
        $belumNilai = 0;
        $kemarinLab = 0;
        $todoItems = [];
        foreach ($labRows as $lr) {
          if ((int)($lr['belum_nilai'] ?? 0) === 1) {
            $belumNilai++;
            if ((string)$lr['tgl_registrasi'] !== $today) $kemarinLab++;
            if (count($todoItems) < 10) {
              $sla = $slaInfo($lr['tgl_registrasi'] ?? '');
              $todoItems[] = [
                'waktu' => $fmtWaktu($lr['tgl_registrasi'] ?? '', $lr['jam_reg'] ?? ''),
                'no_rm' => (string)$lr['no_rkm_medis'],
                'nm_pasien' => (string)$lr['nm_pasien'],
                'unit_dpjp' => (string)($lr['nm_poli'] ?: '-'),
                'missing' => [['label' => 'Nilai Lab PK Kosong', 'tone' => 'danger']],
                'sla_text' => $sla['text'],
                'sla_tone' => $sla['tone'],
                'action_label' => 'Input Nilai',
                'action_url' => $mkUrl([ADMIN, 'laboratorium', 'manage']),
              ];
            }
          }
        }
        $doneLab = max(0, $totalLab - $belumNilai);
        $pct = round(($doneLab / $totalLab) * 100, 1);
        $panel = [
          'mode' => 'todo_list',
          'tab_label' => 'To-Do Lab PK & SATUSEHAT',
          'pending_badge' => $belumNilai,
          'subtitle' => 'Pemeriksaan Lab PK (' . $winLabel . ') yang nilai hasilnya belum diisi.',
          'items' => $todoItems,
          'empty_text' => 'Seluruh nilai hasil Lab PK (' . $winLabel . ') sudah terisi lengkap (100%).',
        ];

        if ($belumNilai <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'SATUSEHAT RME Laboratorium 100% Lengkap (' . $winLabel . ')',
              'message' => 'Seluruh ' . number_format($totalLab, 0, ',', '.') . ' pemeriksaan Lab PK sudah memiliki nilai hasil akhir.',
              'pct' => 100.0,
              'done_count' => $totalLab,
              'total_count' => $totalLab,
              'pending_count' => 0,
              'sla_badge' => 'Target 100% Tercapai',
              'chips' => [],
              'action_label' => 'Buka Laboratorium',
              'action_url' => $mkUrl([ADMIN, 'laboratorium', 'manage']),
              'has_panel' => true,
            ],
            'panel' => $panel,
          ];
        }
        return [
          'reminder' => [
            'tone' => ($kemarinLab > 0 || $isNearClosing) ? 'danger' : 'warn',
            'title' => 'Pengingat SATUSEHAT RME: Unit Laboratorium (' . $winLabel . ')',
            'message' => 'Ada ' . number_format($belumNilai, 0, ',', '.') . ' pemeriksaan Lab PK yang nilai hasilnya belum diisi. Lengkapi nilai hasil agar Observation & DiagnosticReport terkirim ke SATUSEHAT.',
            'pct' => $pct,
            'done_count' => $doneLab,
            'total_count' => $totalLab,
            'pending_count' => $belumNilai,
            'sla_badge' => $kemarinLab > 0 ? ($kemarinLab . ' lab kemarin belum terisi') : ($isNearClosing ? 'Menjelang Jam Pulang' : 'Target Selesai Hari Ini'),
            'chips' => [['label' => 'Nilai Lab Kosong (DiagnosticReport)', 'count' => $belumNilai, 'tone' => 'danger']],
            'action_label' => 'Buka Laboratorium',
            'action_url' => $mkUrl([ADMIN, 'laboratorium', 'manage']),
            'has_panel' => true,
          ],
          'panel' => $panel,
        ];
      }

      // 4. Role Apoteker: penyerahan obat (MedicationDispense) & mapping KFA (MedicationRequest)
      if ($role === 'apoteker') {
        $hasKfa = true;
        try {
          $pdo->query("SELECT 1 FROM mlite_satu_sehat_mapping_obat LIMIT 1");
        } catch (\Throwable $e) {
          $hasKfa = false;
        }
        $kfaExpr = $hasKfa
          ? "MAX(CASE WHEN EXISTS (SELECT 1 FROM resep_dokter rd LEFT JOIN mlite_satu_sehat_mapping_obat mo ON mo.kode_brng = rd.kode_brng AND COALESCE(mo.kode_kfa, '') != '' WHERE rd.no_resep = ro.no_resep AND mo.kode_brng IS NULL) THEN 1 ELSE 0 END)"
          : '0';

        $winStart = $yesterday;
        $winLabel = '2 Hari Terakhir';
        $stApt = $pdo->prepare("
          SELECT
            ro.no_rawat,
            MIN(ro.tgl_peresepan) AS tgl_peresepan,
            MAX(ro.jam_peresepan) AS jam_peresepan,
            r.no_rkm_medis,
            p.nm_pasien,
            COALESCE(pol.nm_poli, '-') AS nm_poli,
            MAX(CASE WHEN (ro.tgl_penyerahan IS NULL OR CAST(ro.tgl_penyerahan AS CHAR) = '' OR CAST(ro.tgl_penyerahan AS CHAR) LIKE '0000-%') THEN 1 ELSE 0 END) AS belum_serah,
            $kfaExpr AS unmap_kfa
          FROM resep_obat ro
          JOIN reg_periksa r ON r.no_rawat = ro.no_rawat AND r.stts != 'Batal'
          JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
          LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
          WHERE ro.tgl_peresepan BETWEEN ? AND ?
          GROUP BY ro.no_rawat, r.no_rkm_medis, p.nm_pasien, pol.nm_poli
          ORDER BY MIN(ro.tgl_peresepan) ASC, MAX(ro.jam_peresepan) DESC
        ");
        $stApt->execute([$winStart, $today]);
        $aptRows = $stApt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($aptRows) <= 0) {
          $winStart = $sevenAgo;
          $winLabel = '7 Hari Terakhir';
          $stApt->execute([$winStart, $today]);
          $aptRows = $stApt->fetchAll(\PDO::FETCH_ASSOC);
        }

        $totalApt = count($aptRows);
        if ($totalApt <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'SATUSEHAT RME Farmasi (7 Hari Terakhir)',
              'message' => 'Belum ada peresepan obat dalam 7 hari terakhir.',
              'pct' => 100.0,
              'done_count' => 0,
              'total_count' => 0,
              'pending_count' => 0,
              'sla_badge' => 'Pantauan Aktif',
              'chips' => [],
              'action_label' => 'Buka Apotek Ralan',
              'action_url' => $mkUrl([ADMIN, 'apotek_ralan', 'manage']),
              'has_panel' => true,
            ],
            'panel' => [
              'mode' => 'todo_list',
              'tab_label' => 'To-Do Farmasi & SATUSEHAT',
              'pending_badge' => 0,
              'subtitle' => 'Resep yang belum diklik penyerahan obat atau mengandung item belum ter-mapping KFA.',
              'items' => [],
              'empty_text' => 'Belum ada peresepan obat dalam 7 hari terakhir.',
            ],
          ];
        }
        $belumSerah = 0;
        $unmapKfa = 0;
        $pendingApt = 0;
        $kemarinApt = 0;
        $todoItems = [];
        foreach ($aptRows as $ar) {
          $bSerah = (int)($ar['belum_serah'] ?? 0) === 1;
          $bKfa = (int)($ar['unmap_kfa'] ?? 0) === 1;
          if ($bSerah) $belumSerah++;
          if ($bKfa) $unmapKfa++;
          if ($bSerah || $bKfa) {
            $pendingApt++;
            if ((string)$ar['tgl_peresepan'] !== $today) $kemarinApt++;
            if (count($todoItems) < 10) {
              $miss = [];
              if ($bSerah) $miss[] = ['label' => 'Belum Diserahkan', 'tone' => 'warn'];
              if ($bKfa) $miss[] = ['label' => 'Obat Non-KFA', 'tone' => 'danger'];
              $sla = $slaInfo($ar['tgl_peresepan'] ?? '');
              $todoItems[] = [
                'waktu' => $fmtWaktu($ar['tgl_peresepan'] ?? '', $ar['jam_peresepan'] ?? ''),
                'no_rm' => (string)$ar['no_rkm_medis'],
                'nm_pasien' => (string)$ar['nm_pasien'],
                'unit_dpjp' => (string)$ar['nm_poli'],
                'missing' => $miss,
                'sla_text' => $sla['text'],
                'sla_tone' => $sla['tone'],
                'action_label' => 'Buka Apotek',
                'action_url' => $mkUrl([ADMIN, 'apotek_ralan', 'manage']),
              ];
            }
          }
        }
        $doneApt = max(0, $totalApt - $pendingApt);
        $pct = round(($doneApt / $totalApt) * 100, 1);
        $panel = [
          'mode' => 'todo_list',
          'tab_label' => 'To-Do Farmasi & SATUSEHAT',
          'pending_badge' => $pendingApt,
          'subtitle' => 'Resep (' . $winLabel . ') yang belum diklik penyerahan obat atau mengandung item belum ter-mapping KFA.',
          'items' => $todoItems,
          'empty_text' => 'Seluruh resep (' . $winLabel . ') sudah diserahkan dan ter-mapping KFA (100%).',
        ];

        if ($pendingApt <= 0) {
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'SATUSEHAT RME Farmasi 100% Lengkap (' . $winLabel . ')',
              'message' => 'Seluruh ' . number_format($totalApt, 0, ',', '.') . ' resep telah diserahkan dan ter-mapping KFA.',
              'pct' => 100.0,
              'done_count' => $totalApt,
              'total_count' => $totalApt,
              'pending_count' => 0,
              'sla_badge' => 'Target 100% Tercapai',
              'chips' => [],
              'action_label' => 'Buka Apotek Ralan',
              'action_url' => $mkUrl([ADMIN, 'apotek_ralan', 'manage']),
              'has_panel' => true,
            ],
            'panel' => $panel,
          ];
        }

        $chips = [];
        if ($belumSerah > 0) $chips[] = ['label' => 'Belum Diserahkan (MedicationDispense)', 'count' => $belumSerah, 'tone' => 'warn'];
        if ($unmapKfa > 0) $chips[] = ['label' => 'Obat Belum Mapping KFA', 'count' => $unmapKfa, 'tone' => 'danger'];
        return [
          'reminder' => [
            'tone' => ($unmapKfa > 0 || $kemarinApt > 0 || $isNearClosing) ? 'danger' : 'warn',
            'title' => 'Pengingat SATUSEHAT RME: Farmasi / Apotek (' . $winLabel . ')',
            'message' => 'Pastikan resep sudah diklik penyerahan obat dan seluruh obat ter-mapping KFA agar MedicationRequest & MedicationDispense terkirim 100% ke SATUSEHAT.',
            'pct' => $pct,
            'done_count' => $doneApt,
            'total_count' => $totalApt,
            'pending_count' => $pendingApt,
            'sla_badge' => $kemarinApt > 0 ? ($kemarinApt . ' resep kemarin belum tuntas') : ($isNearClosing ? 'Menjelang Jam Pulang' : 'Target Selesai Hari Ini'),
            'chips' => $chips,
            'action_label' => 'Buka Apotek Ralan',
            'action_url' => $mkUrl([ADMIN, 'apotek_ralan', 'manage']),
            'has_panel' => true,
          ],
          'panel' => $panel,
        ];
      }

      if (!in_array($role, ['medis', 'koas', 'paramedis', 'admin', 'manajemen', 'rekammedis'], true)) {
        return ['reminder' => null, 'panel' => null];
      }

      $penunjangExclude = \Systems\Lib\RmePoliHelper::buildExcludeSql($pdo, 'r.kd_poli');
      $scopeWhere = "r.stts != 'Batal'" . $penunjangExclude;
      $scopeParams = [];
      $scopeLabel = 'seluruh unit';
      $actionLabel = 'Statistik SATUSEHAT';
      $actionUrl = $mkUrl([ADMIN, 'satu_sehat', 'statistik']);
      $secondaryLabel = 'Statistik Kunjungan';
      $secondaryUrl = $mkUrl([ADMIN, 'laporan', 'laporankunjungan', '?tgl_awal=' . $yesterday . '&tgl_akhir=' . $today . '&status_rm=tidak_lengkap']);

      if (in_array($role, ['medis', 'koas'], true)) {
        $isDoc = false;
        if ($username !== '') {
          $stDoc = $pdo->prepare("SELECT kd_dokter FROM dokter WHERE kd_dokter = ? LIMIT 1");
          $stDoc->execute([$username]);
          $isDoc = (bool)$stDoc->fetchColumn();
        }
        if ($isDoc) {
          $scopeWhere .= ' AND r.kd_dokter = ?';
          $scopeParams[] = $username;
          $scopeLabel = 'pasien Anda';
        } elseif (!empty($caps)) {
          $inPh = implode(',', array_fill(0, count($caps), '?'));
          $scopeWhere .= " AND r.kd_poli IN ($inPh)";
          $scopeParams = array_merge($scopeParams, $caps);
          $scopeLabel = 'poli Anda';
        }
        $actionLabel = 'Lengkapi RME Sekarang';
        $actionUrl = $mkUrl([ADMIN, 'dokter_ralan', 'manage', '?status_periksa=belum_rme&tgl_awal=' . $yesterday . '&tgl_akhir=' . $today]);
        $secondaryLabel = '';
        $secondaryUrl = '';
      } elseif ($role === 'paramedis') {
        if (!empty($caps)) {
          $inPh = implode(',', array_fill(0, count($caps), '?'));
          $scopeWhere .= " AND r.kd_poli IN ($inPh)";
          $scopeParams = array_merge($scopeParams, $caps);
          $scopeLabel = 'unit Anda';
        }
        $onlyOd = !empty($caps) && count(array_diff(array_map('strtoupper', $caps), ['OD', 'ODI'])) === 0;
        $actionLabel = $onlyOd ? 'Buka Oral Diagnostic' : 'Buka Rawat Jalan';
        $actionUrl = $mkUrl($onlyOd ? [ADMIN, 'oral_diagnostic', 'manage'] : [ADMIN, 'rawat_jalan', 'manage']);
        $secondaryLabel = '';
        $secondaryUrl = '';
      }

      $winStart = $yesterday;
      $winLabel = '2 Hari Terakhir';
      $where = "r.tgl_registrasi BETWEEN ? AND ? AND $scopeWhere";
      $params = array_merge([$winStart, $today], $scopeParams);

      $ttvExistsSql = "EXISTS (
        SELECT 1 FROM pemeriksaan_ralan pr
        WHERE pr.no_rawat = r.no_rawat
          AND (TRIM(COALESCE(pr.tensi,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.nadi,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.suhu_tubuh,'')) NOT IN ('','-') OR TRIM(COALESCE(pr.respirasi,'')) NOT IN ('','-'))
      )";

      $sql = "
        SELECT
          COUNT(*) AS total,
          SUM(CASE WHEN NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat)
                     OR NOT EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat)
                   THEN 1 ELSE 0 END) AS belum_lengkap,
          SUM(CASE WHEN r.tgl_registrasi < ?
                    AND (NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat)
                         OR NOT EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat))
                   THEN 1 ELSE 0 END) AS kemarin_belum,
          SUM(CASE WHEN NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat) THEN 1 ELSE 0 END) AS belum_soap,
          SUM(CASE WHEN NOT $ttvExistsSql THEN 1 ELSE 0 END) AS belum_ttv,
          SUM(CASE WHEN NOT EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat) THEN 1 ELSE 0 END) AS belum_icd10,
          SUM(CASE WHEN NOT EXISTS (SELECT 1 FROM prosedur_pasien pp WHERE pp.no_rawat = r.no_rawat) THEN 1 ELSE 0 END) AS belum_icd9,
          SUM(CASE WHEN LENGTH(REPLACE(TRIM(COALESCE(p.no_ktp, '')), ' ', '')) != 16 THEN 1 ELSE 0 END) AS nik_invalid,
          SUM(CASE WHEN NOT $ttvExistsSql OR LENGTH(REPLACE(TRIM(COALESCE(p.no_ktp, '')), ' ', '')) != 16 THEN 1 ELSE 0 END) AS paramedis_belum,
          SUM(CASE WHEN r.tgl_registrasi < ? AND (NOT $ttvExistsSql OR LENGTH(REPLACE(TRIM(COALESCE(p.no_ktp, '')), ' ', '')) != 16) THEN 1 ELSE 0 END) AS paramedis_kemarin
        FROM reg_periksa r
        JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
        WHERE $where
      ";
      $stmt = $pdo->prepare($sql);
      $stmt->execute(array_merge([$today, $today], $params));
      $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

      $total = (int)($row['total'] ?? 0);
      // Fallback otomatis ke 7 hari terakhir bila 2 hari terakhir libur/kosong (misal Sabtu/Minggu/Hari Raya/Senin pagi)
      if ($total <= 0) {
        $winStart = $sevenAgo;
        $winLabel = '7 Hari Terakhir';
        $params = array_merge([$winStart, $today], $scopeParams);
        $stmt->execute(array_merge([$today, $today], $params));
        $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        $total = (int)($row['total'] ?? 0);
        if (in_array($role, ['medis', 'koas'], true)) {
          $actionUrl = $mkUrl([ADMIN, 'dokter_ralan', 'manage', '?status_periksa=belum_rme&tgl_awal=' . $winStart . '&tgl_akhir=' . $today]);
        } elseif (in_array($role, ['admin', 'manajemen', 'rekammedis'], true)) {
          $secondaryUrl = $mkUrl([ADMIN, 'laporan', 'laporankunjungan', '?tgl_awal=' . $winStart . '&tgl_akhir=' . $today . '&status_rm=tidak_lengkap']);
        }
      }

      $isExecMonitor = in_array($role, ['admin', 'manajemen', 'rekammedis'], true);
      if ($total <= 0) {
        if ($isExecMonitor) {
          $ssLowest = $this->_buildSatusehatLowestModules($pdo, $today);
          return [
            'reminder' => [
              'tone' => 'ok',
              'title' => 'Pantauan RME & SATUSEHAT (' . $winLabel . ')',
              'message' => 'Belum ada kunjungan aktif dalam 7 hari terakhir. Pantauan modul SATUSEHAT bulan ' . $ssLowest['period_label'] . ' tetap tersedia pada tab Kepatuhan RME & SATUSEHAT.',
              'pct' => 100.0,
              'done_count' => 0,
              'total_count' => 0,
              'pending_count' => 0,
              'sla_badge' => 'Pantauan Aktif',
              'chips' => [],
              'action_label' => $actionLabel,
              'action_url' => $actionUrl,
              'secondary_action_label' => $secondaryLabel,
              'secondary_action_url' => $secondaryUrl,
              'has_panel' => true,
            ],
            'panel' => [
              'mode' => 'exec_monitor',
              'tab_label' => 'Kepatuhan RME & SATUSEHAT',
              'window_label' => $winLabel,
              'pending_badge' => 0,
              'poli_gaps' => [],
              'dpjp_gaps' => [],
              'satusehat_lowest' => $ssLowest['modules'],
              'satusehat_period' => $ssLowest['period_label'],
              'satusehat_ready_count' => $ssLowest['ready_count'],
              'satusehat_active_count' => $ssLowest['active_count'],
              'stat_url' => $mkUrl([ADMIN, 'satu_sehat', 'statistik']),
              'laporan_url' => $secondaryUrl,
            ],
          ];
        }
        return [
          'reminder' => [
            'tone' => 'ok',
            'title' => 'Pengingat RME & SATUSEHAT (' . $winLabel . ')',
            'message' => 'Belum ada kunjungan aktif pada ' . $scopeLabel . ' dalam 7 hari terakhir.',
            'pct' => 100.0,
            'done_count' => 0,
            'total_count' => 0,
            'pending_count' => 0,
            'sla_badge' => 'Pantauan Aktif',
            'chips' => [],
            'action_label' => $actionLabel,
            'action_url' => $actionUrl,
            'has_panel' => true,
          ],
          'panel' => [
            'mode' => 'todo_list',
            'tab_label' => 'To-Do RME & SATUSEHAT',
            'pending_badge' => 0,
            'subtitle' => 'Daftar prioritas pasien yang RME/SATUSEHAT-nya belum lengkap.',
            'items' => [],
            'empty_text' => 'Belum ada kunjungan aktif pada ' . $scopeLabel . ' dalam 7 hari terakhir.',
          ],
        ];
      }

      $belumLengkap = (int)($row['belum_lengkap'] ?? 0);
      $kemarinBelum = (int)($row['kemarin_belum'] ?? 0);
      $belumSoap = (int)($row['belum_soap'] ?? 0);
      $belumTtv = (int)($row['belum_ttv'] ?? 0);
      $belumIcd10 = (int)($row['belum_icd10'] ?? 0);
      $belumIcd9 = (int)($row['belum_icd9'] ?? 0);
      $nikInvalid = (int)($row['nik_invalid'] ?? 0);
      $paramedisBelum = (int)($row['paramedis_belum'] ?? 0);
      $paramedisKemarin = (int)($row['paramedis_kemarin'] ?? 0);

      // Cek status kirim SATUSEHAT (Encounter + Condition) untuk 2 hari terakhir
      $belumSs = 0;
      $hasSsTable = true;
      try {
        $stSs = $pdo->prepare("
          SELECT COUNT(*)
          FROM reg_periksa r
          LEFT JOIN mlite_satu_sehat_response ss ON ss.no_rawat = r.no_rawat
          WHERE $where
            AND (COALESCE(ss.id_encounter, '') = '' OR COALESCE(ss.id_condition, '') = '')
        ");
        $stSs->execute($params);
        $belumSs = (int)$stSs->fetchColumn();
      } catch (\Throwable $e) {
        $hasSsTable = false;
      }

      // Ringkasan radiologi untuk admin / manajemen / rekam medis
      $radBelumExpAll = 0;
      if ($isExecMonitor) {
        try {
          $stRadAll = $pdo->prepare("
            SELECT COUNT(DISTINCT pr.no_rawat)
            FROM periksa_radiologi pr
            JOIN reg_periksa r ON r.no_rawat = pr.no_rawat AND r.stts != 'Batal'
            WHERE pr.tgl_periksa BETWEEN ? AND ?
              AND NOT EXISTS (SELECT 1 FROM hasil_radiologi hr WHERE hr.no_rawat = pr.no_rawat AND TRIM(COALESCE(hr.hasil, '')) != '')
          ");
          $stRadAll->execute([$winStart, $today]);
          $radBelumExpAll = (int)$stRadAll->fetchColumn();
        } catch (\Throwable $e) {
        }
      }

      // Hitung streak konsisten 100% selama 7 hari terakhir (ringan, 1 query agregasi per tanggal)
      $streakDays = 0;
      try {
        $sevenAgo = date('Y-m-d', strtotime('-6 days'));
        $streakIncompleteCond = ($role === 'paramedis')
          ? "(NOT $ttvExistsSql OR LENGTH(REPLACE(TRIM(COALESCE(p.no_ktp, '')), ' ', '')) != 16)"
          : "(NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat) OR NOT EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat))";
        $stStreak = $pdo->prepare("
          SELECT r.tgl_registrasi,
                 COUNT(*) AS tot,
                 SUM(CASE WHEN $streakIncompleteCond THEN 1 ELSE 0 END) AS blm
          FROM reg_periksa r
          JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
          WHERE r.tgl_registrasi BETWEEN ? AND ? AND $scopeWhere
          GROUP BY r.tgl_registrasi
          ORDER BY r.tgl_registrasi DESC
        ");
        $stStreak->execute(array_merge([$sevenAgo, $today], $scopeParams));
        foreach ($stStreak->fetchAll(\PDO::FETCH_ASSOC) as $sr) {
          if ((int)$sr['tot'] > 0 && (int)$sr['blm'] === 0) {
            $streakDays++;
          } else {
            break;
          }
        }
      } catch (\Throwable $e) {
      }

      // Bangun Panel Khusus (Exec Monitor vs To-Do Pasien)
      $panel = null;
      if ($isExecMonitor) {
        $poliGaps = [];
        try {
          $stPoliGap = $pdo->prepare("
            SELECT
              r.kd_poli,
              COALESCE(pol.nm_poli, r.kd_poli) AS nm_poli,
              COUNT(*) AS total,
              SUM(CASE WHEN EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat)
                        AND EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat)
                       THEN 1 ELSE 0 END) AS lengkap
            FROM reg_periksa r
            LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
            WHERE r.tgl_registrasi BETWEEN ? AND ? AND r.stts != 'Batal'{$penunjangExclude}
            GROUP BY r.kd_poli, pol.nm_poli
          ");
          $stPoliGap->execute([$winStart, $today]);
          foreach ($stPoliGap->fetchAll(\PDO::FETCH_ASSOC) as $pg) {
            $t = (int)$pg['total'];
            $l = (int)$pg['lengkap'];
            $b = max(0, $t - $l);
            if ($b > 0 && $t > 0) {
              $poliGaps[] = [
                'kd_poli' => (string)$pg['kd_poli'],
                'nm_poli' => (string)$pg['nm_poli'],
                'total' => $t,
                'lengkap' => $l,
                'belum' => $b,
                'pct' => round(($l / $t) * 100, 1),
                'url' => $mkUrl([ADMIN, 'laporan', 'laporankunjungan', '?tgl_awal=' . $winStart . '&tgl_akhir=' . $today . '&status_rm=tidak_lengkap&kd_poli=' . urlencode((string)$pg['kd_poli'])]),
              ];
            }
          }
          usort($poliGaps, function ($a, $b) {
            if ($b['belum'] !== $a['belum']) return $b['belum'] <=> $a['belum'];
            return $a['pct'] <=> $b['pct'];
          });
          $poliGaps = array_slice($poliGaps, 0, 6);
        } catch (\Throwable $e) {
        }

        $dpjpGaps = [];
        try {
          $stDpjpGap = $pdo->prepare("
            SELECT
              r.kd_dokter,
              COALESCE(d.nm_dokter, r.kd_dokter) AS nm_dokter,
              COUNT(*) AS total,
              SUM(CASE WHEN EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat)
                        AND EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat)
                       THEN 1 ELSE 0 END) AS lengkap
            FROM reg_periksa r
            LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
            WHERE r.tgl_registrasi BETWEEN ? AND ? AND r.stts != 'Batal'{$penunjangExclude}
            GROUP BY r.kd_dokter, d.nm_dokter
          ");
          $stDpjpGap->execute([$winStart, $today]);
          foreach ($stDpjpGap->fetchAll(\PDO::FETCH_ASSOC) as $dg) {
            $t = (int)$dg['total'];
            $l = (int)$dg['lengkap'];
            $b = max(0, $t - $l);
            if ($b > 0 && $t > 0) {
              $dpjpGaps[] = [
                'kd_dokter' => (string)$dg['kd_dokter'],
                'nm_dokter' => (string)$dg['nm_dokter'],
                'total' => $t,
                'lengkap' => $l,
                'belum' => $b,
                'pct' => round(($l / $t) * 100, 1),
              ];
            }
          }
          usort($dpjpGaps, function ($a, $b) {
            if ($b['belum'] !== $a['belum']) return $b['belum'] <=> $a['belum'];
            return $a['pct'] <=> $b['pct'];
          });
          $dpjpGaps = array_slice($dpjpGaps, 0, 6);
        } catch (\Throwable $e) {
        }

        $ssLowest = $this->_buildSatusehatLowestModules($pdo, $today);
        $panel = [
          'mode' => 'exec_monitor',
          'tab_label' => 'Kepatuhan RME & SATUSEHAT',
          'window_label' => $winLabel,
          'pending_badge' => $belumLengkap,
          'poli_gaps' => $poliGaps,
          'dpjp_gaps' => $dpjpGaps,
          'satusehat_lowest' => $ssLowest['modules'],
          'satusehat_period' => $ssLowest['period_label'],
          'satusehat_ready_count' => $ssLowest['ready_count'],
          'satusehat_active_count' => $ssLowest['active_count'],
          'stat_url' => $mkUrl([ADMIN, 'satu_sehat', 'statistik']),
          'laporan_url' => $secondaryUrl,
        ];
      } else {
        // Daftar To-Do pasien untuk Dokter/Koas & Paramedis
        $todoItems = [];
        try {
          $ssSelect = $hasSsTable
            ? "CASE WHEN EXISTS (SELECT 1 FROM mlite_satu_sehat_response ss WHERE ss.no_rawat = r.no_rawat AND COALESCE(ss.id_encounter,'') != '' AND COALESCE(ss.id_condition,'') != '') THEN 1 ELSE 0 END"
            : '1';
          $incompleteCond = ($role === 'paramedis')
            ? "(NOT $ttvExistsSql OR LENGTH(REPLACE(TRIM(COALESCE(p.no_ktp, '')), ' ', '')) != 16)"
            : "(NOT EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat) OR NOT EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat) OR NOT $ttvExistsSql OR NOT EXISTS (SELECT 1 FROM prosedur_pasien pp WHERE pp.no_rawat = r.no_rawat))";

          $stTodo = $pdo->prepare("
            SELECT
              r.no_rawat, r.tgl_registrasi, r.jam_reg, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
              COALESCE(pol.nm_poli, r.kd_poli) AS nm_poli,
              COALESCE(d.nm_dokter, '-') AS nm_dokter,
              CASE WHEN EXISTS (SELECT 1 FROM pemeriksaan_ralan pr WHERE pr.no_rawat = r.no_rawat) THEN 1 ELSE 0 END AS has_soap,
              CASE WHEN $ttvExistsSql THEN 1 ELSE 0 END AS has_ttv,
              CASE WHEN EXISTS (SELECT 1 FROM diagnosa_pasien dp WHERE dp.no_rawat = r.no_rawat) THEN 1 ELSE 0 END AS has_icd10,
              CASE WHEN EXISTS (SELECT 1 FROM prosedur_pasien pp WHERE pp.no_rawat = r.no_rawat) THEN 1 ELSE 0 END AS has_icd9,
              $ssSelect AS has_ss
            FROM reg_periksa r
            JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
            LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
            LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
            WHERE $where AND $incompleteCond
            ORDER BY r.tgl_registrasi ASC, r.jam_reg DESC
            LIMIT 10
          ");
          $stTodo->execute($params);
          foreach ($stTodo->fetchAll(\PDO::FETCH_ASSOC) as $tr) {
            $miss = [];
            if ($role === 'paramedis') {
              if ((int)$tr['has_ttv'] === 0) $miss[] = ['label' => 'SOAP/TTV Kosong', 'tone' => 'danger'];
              $nikClean = str_replace(' ', '', trim((string)($tr['no_ktp'] ?? '')));
              if (strlen($nikClean) !== 16) $miss[] = ['label' => 'NIK != 16 digit', 'tone' => 'warn'];
            } else {
              if ((int)$tr['has_soap'] === 0) {
                $miss[] = ['label' => 'SOAP', 'tone' => 'danger'];
              } elseif ((int)$tr['has_ttv'] === 0) {
                $miss[] = ['label' => 'TTV', 'tone' => 'warn'];
              }
              if ((int)$tr['has_icd10'] === 0) $miss[] = ['label' => 'ICD-10', 'tone' => 'danger'];
              if ((int)$tr['has_icd9'] === 0) $miss[] = ['label' => 'ICD-9-CM', 'tone' => 'warn'];
              if ((int)$tr['has_ss'] === 0) $miss[] = ['label' => 'Belum SATUSEHAT', 'tone' => 'info'];
            }
            $sla = $slaInfo($tr['tgl_registrasi'] ?? '');
            $tglRow = (string)($tr['tgl_registrasi'] ?? $today);
            $rowUrl = in_array($role, ['medis', 'koas'], true)
              ? $mkUrl([ADMIN, 'dokter_ralan', 'manage', '?status_periksa=belum_rme&tgl_awal=' . $tglRow . '&tgl_akhir=' . $tglRow])
              : $actionUrl;
            $todoItems[] = [
              'waktu' => $fmtWaktu($tglRow, $tr['jam_reg'] ?? ''),
              'no_rm' => (string)$tr['no_rkm_medis'],
              'nm_pasien' => (string)$tr['nm_pasien'],
              'unit_dpjp' => $role === 'paramedis' ? (string)$tr['nm_poli'] : ((string)$tr['nm_poli'] . ' / ' . (string)$tr['nm_dokter']),
              'missing' => $miss,
              'sla_text' => $sla['text'],
              'sla_tone' => $sla['tone'],
              'action_label' => 'Lengkapi',
              'action_url' => $rowUrl,
            ];
          }
        } catch (\Throwable $e) {
        }

        $pendingCount = ($role === 'paramedis') ? $paramedisBelum : max($belumLengkap, count($todoItems));
        $panel = [
          'mode' => 'todo_list',
          'tab_label' => 'To-Do RME & SATUSEHAT',
          'pending_badge' => $pendingCount,
          'subtitle' => 'Daftar prioritas pasien (' . $winLabel . ') yang RME/SATUSEHAT-nya belum lengkap (kunjungan terlama diurutkan teratas).',
          'items' => $todoItems,
          'empty_text' => 'Luar biasa! Seluruh kunjungan pada ' . $scopeLabel . ' (' . $winLabel . ') sudah lengkap 100%.',
        ];
      }

      // Hitung angka progres utama untuk banner
      $corePending = ($role === 'paramedis') ? $paramedisBelum : $belumLengkap;
      $coreKemarin = ($role === 'paramedis') ? $paramedisKemarin : $kemarinBelum;
      $doneCore = max(0, $total - $corePending);
      $pctCore = round(($doneCore / $total) * 100, 1);

      $allClear = ($role === 'paramedis')
        ? ($paramedisBelum <= 0)
        : ($belumLengkap <= 0 && $belumTtv <= 0 && $belumIcd9 <= 0 && $belumSs <= 0 && $radBelumExpAll <= 0);

      if ($allClear) {
        $streakBadge = $streakDays >= 2
          ? ('Konsisten 100%: ' . $streakDays . ' hari berturut-turut')
          : 'Target 100% Tercapai';
        return [
          'reminder' => [
            'tone' => 'ok',
            'title' => 'RME & SATUSEHAT 100% Lengkap (' . $winLabel . ')',
            'message' => 'Seluruh ' . number_format($total, 0, ',', '.') . ' kunjungan pada ' . $scopeLabel . ' sudah lengkap RME dan siap/terkirim ke SATUSEHAT. Pertahankan!',
            'pct' => 100.0,
            'done_count' => $total,
            'total_count' => $total,
            'pending_count' => 0,
            'streak_days' => $streakDays,
            'sla_badge' => $streakBadge,
            'chips' => [],
            'action_label' => $actionLabel,
            'action_url' => $actionUrl,
            'secondary_action_label' => $secondaryLabel,
            'secondary_action_url' => $secondaryUrl,
            'has_panel' => ($panel !== null),
          ],
          'panel' => $panel,
        ];
      }

      $chips = [];
      if ($role === 'paramedis') {
        if ($belumTtv > 0) $chips[] = ['label' => 'Belum SOAP/TTV', 'count' => $belumTtv, 'tone' => 'danger'];
        if ($nikInvalid > 0) $chips[] = ['label' => 'NIK belum 16 digit', 'count' => $nikInvalid, 'tone' => 'warn'];
      } else {
        if ($belumSoap > 0) $chips[] = ['label' => 'Belum SOAP', 'count' => $belumSoap, 'tone' => 'danger'];
        if ($belumTtv > 0 && $belumTtv !== $belumSoap) $chips[] = ['label' => 'TTV Kosong', 'count' => $belumTtv, 'tone' => 'warn'];
        if ($belumIcd10 > 0) $chips[] = ['label' => 'Belum ICD-10', 'count' => $belumIcd10, 'tone' => 'danger'];
        if ($belumIcd9 > 0) $chips[] = ['label' => 'Belum ICD-9-CM', 'count' => $belumIcd9, 'tone' => 'warn'];
        if ($belumSs > 0) $chips[] = ['label' => 'Belum Terkirim SATUSEHAT', 'count' => $belumSs, 'tone' => 'info'];
        if ($radBelumExpAll > 0) $chips[] = ['label' => 'Radiologi Belum Expertise', 'count' => $radBelumExpAll, 'tone' => 'danger'];
      }

      $urgentStr = $coreKemarin > 0
        ? (' (' . $coreKemarin . ' kunjungan hari sebelumnya mendekati/melewati batas 1x24 jam!)')
        : ($isNearClosing
          ? ' (menjelang jam pulang, lengkapi sebelum selesai dinas hari ini).'
          : ' (target 100% pengisian RME & kirim SATUSEHAT dalam 1x24 jam).');

      $slaBadge = $coreKemarin > 0
        ? ('Kritis: ' . $coreKemarin . ' kunjungan hampir/lewat 24 jam')
        : ($isNearClosing ? 'Menjelang Jam Pulang (Target Selesai Hari Ini)' : 'Target 100% dalam 1x24 Jam');

      $mainCount = ($role === 'paramedis') ? $paramedisBelum : max($belumLengkap, $belumSs);
      return [
        'reminder' => [
          'tone' => ($coreKemarin > 0 || $radBelumExpAll > 0 || $isNearClosing) ? 'danger' : 'warn',
          'title' => 'Pengingat Pengisian RME & SATUSEHAT (' . $winLabel . ')',
          'message' => 'Ada ' . number_format($mainCount, 0, ',', '.') . ' kunjungan pada ' . $scopeLabel . ' yang perlu dilengkapi agar data RME & SATUSEHAT terpenuhi 100%' . $urgentStr,
          'pct' => $pctCore,
          'done_count' => $doneCore,
          'total_count' => $total,
          'pending_count' => $corePending,
          'streak_days' => $streakDays,
          'sla_badge' => $slaBadge,
          'chips' => $chips,
          'action_label' => $actionLabel,
          'action_url' => $actionUrl,
          'secondary_action_label' => $secondaryLabel,
          'secondary_action_url' => $secondaryUrl,
          'has_panel' => ($panel !== null),
        ],
        'panel' => $panel,
      ];
    } catch (\Throwable $e) {
      return ['reminder' => null, 'panel' => null];
    }
  }

  /**
   * Ringkasan cepat 5 modul SATUSEHAT terendah bulan berjalan (untuk Admin / Manajemen / Rekam Medis).
   */
  protected function _buildSatusehatLowestModules(\PDO $pdo, string $today): array
  {
    $monthStart = substr($today, 0, 7) . '-01';
    $bulanMap = [
      '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
      '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
      '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
    ];
    $periodLabel = ($bulanMap[substr($today, 5, 2)] ?? substr($today, 5, 2)) . ' ' . substr($today, 0, 4);
    $modules = [];

    try {
      $stCore = $pdo->prepare("
        SELECT
          COUNT(*) AS total_v,
          SUM(CASE WHEN COALESCE(ss.id_encounter, '') != '' THEN 1 ELSE 0 END) AS enc_ok,
          SUM(CASE WHEN COALESCE(ss.id_observation_ttvtensi, '') != ''
                     OR COALESCE(ss.id_observation_ttvnadi, '') != ''
                     OR COALESCE(ss.id_observation_ttvrespirasi, '') != ''
                     OR COALESCE(ss.id_observation_ttvsuhu, '') != ''
                     OR COALESCE(ss.id_observation_ttvspo2, '') != ''
                   THEN 1 ELSE 0 END) AS obs_ok,
          SUM(CASE WHEN COALESCE(ss.id_condition, '') != '' THEN 1 ELSE 0 END) AS cond_ok,
          SUM(CASE WHEN COALESCE(ss.id_procedure, '') != '' THEN 1 ELSE 0 END) AS proc_ok,
          SUM(CASE WHEN COALESCE(ss.id_composition, '') != '' THEN 1 ELSE 0 END) AS comp_ok
        FROM reg_periksa r
        LEFT JOIN mlite_satu_sehat_response ss ON ss.no_rawat = r.no_rawat
        WHERE r.tgl_registrasi BETWEEN ? AND ?
          AND r.stts != 'Batal'
          AND r.status_bayar = 'Sudah Bayar'
      ");
      $stCore->execute([$monthStart, $today]);
      $c = $stCore->fetch(\PDO::FETCH_ASSOC) ?: [];
      $totV = (int)($c['total_v'] ?? 0);

      if ($totV > 0) {
        $modules[] = ['label' => 'Data Kunjungan', 'code' => 'Encounter', 'sent' => (int)($c['enc_ok'] ?? 0), 'den' => $totV, 'hint' => 'Closing kasir & NIK pasien/dokter valid'];
        $modules[] = ['label' => 'Tanda Vital', 'code' => 'Observation', 'sent' => (int)($c['obs_ok'] ?? 0), 'den' => $totV, 'hint' => 'Isi Tensi/Nadi/Suhu/RR di SOAP'];
        $modules[] = ['label' => 'Diagnosis ICD-10', 'code' => 'Condition', 'sent' => (int)($c['cond_ok'] ?? 0), 'den' => $totV, 'hint' => 'Input ICD-10 di menu Dokter'];
        $modules[] = ['label' => 'Tindakan ICD-9-CM', 'code' => 'Procedure', 'sent' => (int)($c['proc_ok'] ?? 0), 'den' => $totV, 'hint' => 'Input ICD-9-CM di menu Dokter'];
        $modules[] = ['label' => 'Resume Medis', 'code' => 'Composition', 'sent' => (int)($c['comp_ok'] ?? 0), 'den' => $totV, 'hint' => 'Lengkapi SOAP, Diagnosis & Tindakan'];

        // Encounter finished (opsional bila tabel tersedia)
        try {
          $stFin = $pdo->prepare("
            SELECT COUNT(DISTINCT r.no_rawat)
            FROM reg_periksa r
            JOIN mlite_satu_sehat_encounter_status es ON es.no_rawat = r.no_rawat AND es.encounter_status = 'finished'
            WHERE r.tgl_registrasi BETWEEN ? AND ?
              AND r.stts != 'Batal'
              AND r.status_bayar = 'Sudah Bayar'
          ");
          $stFin->execute([$monthStart, $today]);
          $finOk = (int)$stFin->fetchColumn();
          $modules[] = ['label' => 'Kunjungan Selesai', 'code' => 'Encounter finished', 'sent' => $finOk, 'den' => $totV, 'hint' => 'Otomatis setelah Diagnosis terkirim'];
        } catch (\Throwable $e) {
        }
      }

      // Farmasi bulan ini (MedicationRequest & MedicationDispense)
      try {
        $stMed = $pdo->prepare("
          SELECT
            COUNT(DISTINCT r.no_rawat) AS med_den,
            COUNT(DISTINCT CASE WHEN COALESCE(ss.id_medication_request, '') != '' THEN r.no_rawat END) AS req_ok,
            COUNT(DISTINCT CASE WHEN COALESCE(ss.id_medication_dispense, '') != '' THEN r.no_rawat END) AS disp_ok
          FROM reg_periksa r
          JOIN resep_obat ro ON ro.no_rawat = r.no_rawat
          LEFT JOIN mlite_satu_sehat_response ss ON ss.no_rawat = r.no_rawat
          WHERE r.tgl_registrasi BETWEEN ? AND ?
            AND r.stts != 'Batal'
            AND r.status_bayar = 'Sudah Bayar'
        ");
        $stMed->execute([$monthStart, $today]);
        $m = $stMed->fetch(\PDO::FETCH_ASSOC) ?: [];
        $mDen = (int)($m['med_den'] ?? 0);
        if ($mDen > 0) {
          $modules[] = ['label' => 'Peresepan Obat', 'code' => 'MedicationRequest', 'sent' => (int)($m['req_ok'] ?? 0), 'den' => $mDen, 'hint' => 'Pastikan obat ter-mapping KFA'];
          $modules[] = ['label' => 'Penyerahan Obat', 'code' => 'MedicationDispense', 'sent' => (int)($m['disp_ok'] ?? 0), 'den' => $mDen, 'hint' => 'Klik penyerahan obat di Apotek'];
        }
      } catch (\Throwable $e) {
      }

      // Radiologi & Lab PK (ImagingStudy & DiagnosticReport — pembagi jujur mengikuti Kemenkes: seluruh Radiologi + Lab PK)
      $diagDen = 0;
      $diagSent = 0;
      try {
        $stRad = $pdo->prepare("
          SELECT
            COUNT(DISTINCT r.no_rawat) AS rad_den,
            COUNT(DISTINCT CASE WHEN COALESCE(ss.id_imaging_study, '') != '' THEN r.no_rawat END) AS img_ok,
            COUNT(DISTINCT CASE WHEN COALESCE(ss.id_rad_diagnostic, '') != '' THEN r.no_rawat END) AS rad_diag_ok
          FROM reg_periksa r
          JOIN periksa_radiologi pr ON pr.no_rawat = r.no_rawat
          LEFT JOIN mlite_satu_sehat_response ss ON ss.no_rawat = r.no_rawat
          WHERE r.tgl_registrasi BETWEEN ? AND ?
            AND r.stts != 'Batal'
            AND r.status_bayar = 'Sudah Bayar'
        ");
        $stRad->execute([$monthStart, $today]);
        $rd = $stRad->fetch(\PDO::FETCH_ASSOC) ?: [];
        $rDen = (int)($rd['rad_den'] ?? 0);
        if ($rDen > 0) {
          $modules[] = ['label' => 'Foto Radiologi', 'code' => 'ImagingStudy', 'sent' => (int)($rd['img_ok'] ?? 0), 'den' => $rDen, 'hint' => 'Pastikan foto DICOM masuk Mini PACS'];
          $diagDen += $rDen;
          $diagSent += (int)($rd['rad_diag_ok'] ?? 0);
        }
      } catch (\Throwable $e) {
      }

      try {
        $stLab = $pdo->prepare("
          SELECT
            COUNT(DISTINCT r.no_rawat) AS lab_den,
            COUNT(DISTINCT CASE WHEN COALESCE(ss.id_lab_pk_diagnostic, '') != '' THEN r.no_rawat END) AS lab_diag_ok
          FROM reg_periksa r
          JOIN periksa_lab pl ON pl.no_rawat = r.no_rawat AND pl.kategori = 'PK'
          LEFT JOIN mlite_satu_sehat_response ss ON ss.no_rawat = r.no_rawat
          WHERE r.tgl_registrasi BETWEEN ? AND ?
            AND r.stts != 'Batal'
            AND r.status_bayar = 'Sudah Bayar'
        ");
        $stLab->execute([$monthStart, $today]);
        $lb = $stLab->fetch(\PDO::FETCH_ASSOC) ?: [];
        $lDen = (int)($lb['lab_den'] ?? 0);
        if ($lDen > 0) {
          $diagDen += $lDen;
          $diagSent += (int)($lb['lab_diag_ok'] ?? 0);
        }
      } catch (\Throwable $e) {
      }

      if ($diagDen > 0) {
        $modules[] = ['label' => 'Laporan Hasil Penunjang', 'code' => 'DiagnosticReport', 'sent' => $diagSent, 'den' => $diagDen, 'hint' => 'Isi expertise Radiologi & nilai Lab PK'];
      }
    } catch (\Throwable $e) {
    }

    $readyCount = 0;
    foreach ($modules as &$mod) {
      $den = max(1, (int)$mod['den']);
      $sent = min($den, max(0, (int)$mod['sent']));
      $mod['sent'] = $sent;
      $mod['pct'] = round(($sent / $den) * 100, 1);
      if ($mod['pct'] >= 95.0) {
        $readyCount++;
      }
    }
    unset($mod);

    usort($modules, function ($a, $b) {
      if ($a['pct'] !== $b['pct']) return $a['pct'] <=> $b['pct'];
      return $b['den'] <=> $a['den'];
    });

    return [
      'period_label' => $periodLabel,
      'active_count' => count($modules),
      'ready_count' => $readyCount,
      'modules' => array_slice($modules, 0, 5),
    ];
  }

}
