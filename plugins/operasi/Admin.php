<?php
namespace Plugins\Operasi;

use Systems\AdminModule;


class Admin extends AdminModule
{
    // Property declarations to fix PHP 8.3 deprecation warnings
    public $assign;

    public function navigation()
    {
        return [
            'Manage' => 'manage',
            'Pasien Operasi' => 'pasienoperasi',
            'Booking Operasi' => 'bookingoperasi',
            'Paket Operasi' => 'paketoperasi',
            'Obat Operasi' => 'obatoperasi',
            'Laporan Operasi' => 'laporanoperasi',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Pasien Operasi', 'url' => url([ADMIN, 'operasi', 'pasienoperasi']), 'icon' => 'cubes', 'desc' => 'Data pasien operasi'],
        ['name' => 'Booking Operasi', 'url' => url([ADMIN, 'operasi', 'bookingoperasi']), 'icon' => 'cubes', 'desc' => 'Data booking operasi'],
        ['name' => 'Paket Operasi', 'url' => url([ADMIN, 'operasi', 'paketoperasi']), 'icon' => 'cubes', 'desc' => 'Data paket operasi'],
        ['name' => 'Obat Operasi', 'url' => url([ADMIN, 'operasi', 'obatoperasi']), 'icon' => 'cubes', 'desc' => 'Data obat operasi'],
        ['name' => 'Laporan Operasi', 'url' => url([ADMIN, 'operasi', 'laporanoperasi']), 'icon' => 'cubes', 'desc' => 'Data laporan operasi'],
      ];
      return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyPasienOperasi()
    {
      $tgl_masuk = date('Y-m-d 00:00:00');
      $tgl_masuk_akhir = date('Y-m-d 23:59:59');

      if(isset($_POST['periode_rawat'])) {
        $tgl_masuk = $_POST['periode_rawat'];
      }
      if(isset($_POST['periode_rawat_akhir'])) {
        $tgl_masuk_akhir = $_POST['periode_rawat_akhir'];
      }
      $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
      $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
      $this->_Display($tgl_masuk, $tgl_masuk_akhir);
      return $this->draw('pasienoperasi.html', ['operasi' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital)]);
    }

    public function anyDisplay()
    {
        $tgl_masuk = date('Y-m-d 00:00:00');
        $tgl_masuk_akhir = date('Y-m-d 23:59:59');

        if(isset($_POST['periode_rawat'])) {
          $tgl_masuk = $_POST['periode_rawat'];
        }
        if(isset($_POST['periode_rawat_akhir'])) {
          $tgl_masuk_akhir = $_POST['periode_rawat_akhir'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
        $this->_Display($tgl_masuk, $tgl_masuk_akhir);
        echo $this->draw('display.html', ['operasi' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital)]);
        exit();
    }

    public function _Display($tgl_masuk='', $tgl_masuk_akhir='')
    {
        $this->_addHeaderFiles();

        $this->assign['kategori'] = $this->core->getEnum('operasi','kategori');
        $this->assign['paket_operasi'] = $this->db('paket_operasi')->where('status', '1')->toArray();
        $this->assign['dokter'] = $this->db('dokter')->toArray();
        $this->assign['petugas'] = $this->db('petugas')->toArray();
        $this->assign['no_rawat'] = '';

        $bangsal = str_replace(",","','", $this->core->getUserInfo('cap', null, true));
        $user_role = $this->core->getUserInfo('role', null, true);
        $username = $this->core->getUserInfo('username', null, true);

        $params = [];
        $sql = "SELECT
            operasi.*,
            reg_periksa.*,
            pasien.*,
            penjab.*
          FROM
            operasi,
            reg_periksa,
            pasien,
            penjab
          WHERE
            operasi.no_rawat=reg_periksa.no_rawat
          AND
            reg_periksa.no_rkm_medis=pasien.no_rkm_medis
          AND
            operasi.tgl_operasi BETWEEN ? AND ?
          AND
            reg_periksa.kd_pj=penjab.kd_pj";
        $params[] = $tgl_masuk;
        $params[] = $tgl_masuk_akhir;

        // Add condition for medical role users
        if ($user_role == 'medis') {
            $sql .= " AND operasi.operator1 = ?";
            $params[] = $username;
        }

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $paket_operasi = $this->db('paket_operasi')->where('kode_paket', $row['kode_paket'])->oneArray();
          $row['nm_perawatan'] = $paket_operasi['nm_perawatan'];
          $this->assign['list'][] = $row;
        }


        if (isset($_POST['no_rawat'])){
          $this->assign['operasi'] = $this->db('operasi')
            ->join('reg_periksa', 'reg_periksa.no_rawat=operasi.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
            ->where('operasi.no_rawat', $_POST['no_rawat'])
            ->oneArray();
        } else {
          $this->assign['operasi'] = [
            'tgl_operasi' => date('Y-m-d H:i:s'),
            'no_rkm_medis' => '',
            'nm_pasien' => '',
            'no_rawat' => '',
            'jenis_anasthesi' => '',
            'operator1' => '',
            'operator2' => '',
            'operator3' => '',
            'asisten_operator1' => '',
            'asisten_operator2' => '',
            'dokter_anak' => '',
            'perawaat_resusitas' => '',
            'dokter_anestesi' => '',
            'asisten_anestesi' => '',
            'bidan' => '',
            'perawat_luar' => '',
            'kode_paket' => '',
            'status' => ''
          ];
        }
    }

    public function anyForm()
    {

      $this->assign['kategori'] = $this->core->getEnum('operasi','kategori');
      $this->assign['paket_operasi'] = $this->db('paket_operasi')->where('status', '1')->toArray();
      $this->assign['dokter'] = $this->db('dokter')->toArray();
      $this->assign['petugas'] = $this->db('petugas')->toArray();
      $this->assign['no_rawat'] = '';
      if (isset($_POST['no_rawat'])){
        $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $this->assign['operasi'] = $this->db('operasi')
          ->join('reg_periksa', 'reg_periksa.no_rawat=operasi.no_rawat')
          ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
          ->where('operasi.no_rawat', $no_rawat)
          ->oneArray();
        echo $this->draw('form.html', [
          'operasi' => $this->assign
        ]);
      } else {
        $this->assign['operasi'] = [
          'tgl_operasi' => date('Y-m-d H:i:s'),
          'no_rkm_medis' => '',
          'nm_pasien' => '',
          'no_rawat' => '',
          'jenis_anasthesi' => '',
          'operator1' => '',
          'operator2' => '',
          'operator3' => '',
          'asisten_operator1' => '',
          'asisten_operator2' => '',
          'dokter_anak' => '',
          'perawaat_resusitas' => '',
          'dokter_anestesi' => '',
          'asisten_anestesi' => '',
          'bidan' => '',
          'perawat_luar' => '',
          'kode_paket' => '',
          'status' => ''
        ];
        echo $this->draw('form.html', [
          'operasi' => $this->assign
        ]);
      }
      exit();
    }

    public function postSave()
    {
      $paket_operasi = $this->db('paket_operasi')->where('kode_paket', $_POST['kode_paket'])->oneArray();
      if(!$this->db('operasi')->where('no_rawat', $_POST['no_rawat'])->where('kode_paket', $_POST['kode_paket'])->oneArray()) {
        $operasi = $this->db('operasi')->save([
          'no_rawat' => $_POST['no_rawat'],
          'tgl_operasi' => $_POST['tgl_operasi'],
          'jenis_anasthesi' => $_POST['jenis_anasthesi'],
          'kategori' => $_POST['kategori'],
          'operator1' => $_POST['operator1'],
          'operator2' => $_POST['operator2'],
          'operator3' => $_POST['operator3'],
          'asisten_operator1' => $_POST['asisten_operator1'],
          'asisten_operator2' => $_POST['asisten_operator2'],
          'asisten_operator3' => '',
          'instrumen' => '',
          'dokter_anak' => $_POST['dokter_anak'],
          'perawaat_resusitas' => $_POST['perawaat_resusitas'],
          'dokter_anestesi' => $_POST['dokter_anestesi'],
          'asisten_anestesi' => $_POST['asisten_anestesi'],
          'asisten_anestesi2' => '',
          'bidan' => $_POST['bidan'],
          'bidan2' => '',
          'bidan3' => '',
          'perawat_luar' => $_POST['perawat_luar'],
          'omloop' => '',
          'omloop2' => '',
          'omloop3' => '',
          'omloop4' => '',
          'omloop5' => '',
          'dokter_pjanak' => '',
          'dokter_umum' => '',
          'kode_paket' => $_POST['kode_paket'],
          'biayaoperator1' => $paket_operasi['operator1'],
          'biayaoperator2' => $paket_operasi['operator2'],
          'biayaoperator3' => $paket_operasi['operator3'],
          'biayaasisten_operator1' => $paket_operasi['asisten_operator1'],
          'biayaasisten_operator2' => $paket_operasi['asisten_operator2'],
          'biayaasisten_operator3' => $paket_operasi['asisten_operator3'],
          'biayainstrumen' => $paket_operasi['instrumen'],
          'biayadokter_anak' => $paket_operasi['dokter_anak'],
          'biayaperawaat_resusitas' => $paket_operasi['perawaat_resusitas'],
          'biayadokter_anestesi' => $paket_operasi['dokter_anestesi'],
          'biayaasisten_anestesi' => $paket_operasi['asisten_anestesi'],
          'biayaasisten_anestesi2' => $paket_operasi['asisten_anestesi2'],
          'biayabidan' => $paket_operasi['bidan'],
          'biayabidan2' => $paket_operasi['bidan2'],
          'biayabidan3' => $paket_operasi['bidan3'],
          'biayaperawat_luar' => $paket_operasi['perawat_luar'],
          'biayaalat' => $paket_operasi['alat'],
          'biayasewaok' => $paket_operasi['sewa_ok'],
          'akomodasi' => $paket_operasi['akomodasi'],
          'bagian_rs' => $paket_operasi['bagian_rs'],
          'biaya_omloop' => $paket_operasi['omloop'],
          'biaya_omloop2' => $paket_operasi['omloop2'],
          'biaya_omloop3' => $paket_operasi['omloop3'],
          'biaya_omloop4' => $paket_operasi['omloop4'],
          'biaya_omloop5' => $paket_operasi['omloop5'],
          'biayasarpras' => $paket_operasi['sarpras'],
          'biaya_dokter_pjanak' => $paket_operasi['dokter_pjanak'],
          'biaya_dokter_umum' => $paket_operasi['dokter_umum'],
          'status' => $_POST['status']
        ]);
      } else {
        $operasi = $this->db('operasi')->where('no_rawat', $_POST['no_rawat'])->where('kode_paket', $_POST['kode_paket'])->update([
          'tgl_operasi' => $_POST['tgl_operasi'],
          'jenis_anasthesi' => $_POST['jenis_anasthesi'],
          'kategori' => $_POST['kategori'],
          'operator1' => $_POST['operator1'],
          'operator2' => $_POST['operator2'],
          'operator3' => $_POST['operator3'],
          'asisten_operator1' => $_POST['asisten_operator1'],
          'asisten_operator2' => $_POST['asisten_operator2'],
          'asisten_operator3' => '',
          'instrumen' => '',
          'dokter_anak' => $_POST['dokter_anak'],
          'perawaat_resusitas' => $_POST['perawaat_resusitas'],
          'dokter_anestesi' => $_POST['dokter_anestesi'],
          'asisten_anestesi' => $_POST['asisten_anestesi'],
          'asisten_anestesi2' => '',
          'bidan' => $_POST['bidan'],
          'bidan2' => '',
          'bidan3' => '',
          'perawat_luar' => $_POST['perawat_luar'],
          'omloop' => '',
          'omloop2' => '',
          'omloop3' => '',
          'omloop4' => '',
          'omloop5' => '',
          'dokter_pjanak' => '',
          'dokter_umum' => '',
          'biayaoperator1' => $paket_operasi['operator1'],
          'biayaoperator2' => $paket_operasi['operator2'],
          'biayaoperator3' => $paket_operasi['operator3'],
          'biayaasisten_operator1' => $paket_operasi['asisten_operator1'],
          'biayaasisten_operator2' => $paket_operasi['asisten_operator2'],
          'biayaasisten_operator3' => '',
          'biayainstrumen' => '',
          'biayadokter_anak' => $paket_operasi['dokter_anak'],
          'biayaperawaat_resusitas' => $paket_operasi['perawaat_resusitas'],
          'biayadokter_anestesi' => $paket_operasi['dokter_anestesi'],
          'biayaasisten_anestesi' => $paket_operasi['asisten_anestesi'],
          'biayaasisten_anestesi2' => '',
          'biayabidan' => $paket_operasi['bidan'],
          'biayabidan2' => '',
          'biayabidan3' => '',
          'biayaperawat_luar' => $paket_operasi['perawat_luar'],
          'biayaalat' => $paket_operasi['alat'],
          'biayasewaok' => $paket_operasi['sewa_ok'],
          'akomodasi' => '',
          'bagian_rs' => $paket_operasi['bagian_rs'],
          'biaya_omloop' => '',
          'biaya_omloop2' => '',
          'biaya_omloop3' => '',
          'biaya_omloop4' => '',
          'biaya_omloop5' => '',
          'biayasarpras' => '',
          'biaya_dokter_pjanak' => '',
          'biaya_dokter_umum' => '',
          'status' => $_POST['status']
        ]);
      }
      exit();
    }

    public function anyPasien()
    {
      $cari = trim((string) ($_POST['cari'] ?? ''));
      $pasien = [];
      if ($cari !== '') {
        $like = '%' . $cari . '%';
        $sql = "SELECT
            reg_periksa.no_rkm_medis,
            reg_periksa.no_rawat,
            reg_periksa.tgl_registrasi,
            reg_periksa.jam_reg,
            reg_periksa.kd_dokter,
            pasien.nm_pasien,
            pasien.no_peserta,
            COALESCE(poliklinik.nm_poli, '') AS nm_poli,
            COALESCE(dokter.nm_dokter, '') AS nm_dokter,
            COALESCE(penjab.png_jawab, '') AS png_jawab
          FROM reg_periksa
          JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          LEFT JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli
          LEFT JOIN dokter ON dokter.kd_dokter = reg_periksa.kd_dokter
          LEFT JOIN penjab ON penjab.kd_pj = reg_periksa.kd_pj
          WHERE reg_periksa.stts != 'Batal'
          AND (
            reg_periksa.no_rawat LIKE ?
            OR reg_periksa.no_rkm_medis LIKE ?
            OR pasien.nm_pasien LIKE ?
            OR pasien.no_peserta LIKE ?
          )
          ORDER BY reg_periksa.tgl_registrasi DESC, reg_periksa.jam_reg DESC
          LIMIT 15";

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute([$like, $like, $like, $like]);
        $pasien = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      }
      echo $this->draw('pasien.html', ['pasien' => htmlspecialchars_array($pasien)]);
      exit();
    }

    public function anyRincian()
    {

      $rows_beri_obat_operasi = $this->db('beri_obat_operasi')
      ->join('obatbhp_ok', 'obatbhp_ok.kd_obat=beri_obat_operasi.kd_obat')
      ->where('no_rawat', $_POST['no_rawat'])
      ->toArray();

      $beri_obat_operasi = [];
      $no_obat = 1;
      foreach ($rows_beri_obat_operasi as $row) {
        $row['nomor'] = $no_obat++;
        $beri_obat_operasi[] = $row;
      }

      echo $this->draw('rincian.html', [
        'beri_obat_operasi' => $beri_obat_operasi,
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
      ]);
      exit();
    }

    public function anyObat()
    {
      $obat = $this->db('obatbhp_ok')
        ->like('nm_obat', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      echo $this->draw('obat.html', ['obat' => htmlspecialchars_array($obat)]);
      exit();
    }

    public function postHapus()
    {
      $this->db('operasi')->where('no_rawat', $_POST['no_rawat'])->delete();
      exit();
    }

    public function postSaveDetail()
    {
      $this->db('beri_obat_operasi')->save([
        'no_rawat' => $_POST['no_rawat'],
        'tanggal' => date('Y-m-d H:i:s'),
        'kd_obat' => $_POST['kd_obat'],
        'hargasatuan' => $_POST['hargasatuan'],
        'jumlah' => $_POST['jumlah']
      ]);
      exit();
    }

    public function postHapusDetail()
    {
      $this->db('beri_obat_operasi')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_obat', $_POST['kd_obat'])
        ->where('tanggal', $_POST['tanggal'])
        ->delete();
      exit();
    }

    public function getBookingOperasi()
    {
      $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
      $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
      $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
      $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
      $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
      $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));

      $status = $this->core->getEnum('booking_operasi', 'status');
      if (empty($status)) {
        $status = ['Menunggu', 'Proses Operasi', 'Selesai'];
      }
      $dokter = $this->db('dokter')->where('status', '1')->asc('nm_dokter')->toArray();
      $ruang_ok = $this->db('ruang_ok')->toArray();
      $paket_operasi = $this->db('paket_operasi')->where('status', '1')->asc('nm_perawatan')->toArray();
      if (empty($paket_operasi)) {
        $paket_operasi = $this->db('paket_operasi')->asc('nm_perawatan')->toArray();
      }

      $tgl_awal = isset($_GET['tgl_awal']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_awal']) ? $_GET['tgl_awal'] : '';
      $tgl_akhir = isset($_GET['tgl_akhir']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_akhir']) ? $_GET['tgl_akhir'] : '';

      $pdo = $this->db()->pdo();
      $sql = "SELECT
          bo.no_rawat,
          bo.kode_paket,
          bo.tanggal,
          bo.jam_mulai,
          bo.jam_selesai,
          bo.status,
          bo.kd_dokter,
          bo.kd_ruang_ok,
          COALESCE(ro.nm_ruang_ok, bo.kd_ruang_ok) AS nm_ruang_ok,
          COALESCE(po.nm_perawatan, bo.kode_paket) AS nm_perawatan,
          COALESCE(d.nm_dokter, bo.kd_dokter) AS nm_dokter,
          COALESCE(rp.no_rkm_medis, '') AS no_rkm_medis,
          COALESCE(rp.kd_poli, '') AS kd_poli,
          COALESCE(rp.kd_pj, '') AS kd_pj,
          COALESCE(p.nm_pasien, '') AS nm_pasien,
          COALESCE(p.no_peserta, '') AS no_peserta,
          COALESCE(pol.nm_poli, '') AS nm_poli,
          COALESCE(pj.png_jawab, '') AS png_jawab,
          COALESCE(
            NULLIF(sep.kdpolitujuan, ''),
            NULLIF(mp_reg.kd_poli_bpjs, ''),
            NULLIF(mp_jdw.kd_poli_bpjs, ''),
            ''
          ) AS kd_poli_bpjs
        FROM booking_operasi bo
        LEFT JOIN ruang_ok ro ON ro.kd_ruang_ok = bo.kd_ruang_ok
        LEFT JOIN paket_operasi po ON po.kode_paket = bo.kode_paket
        LEFT JOIN dokter d ON d.kd_dokter = bo.kd_dokter
        LEFT JOIN reg_periksa rp ON rp.no_rawat = bo.no_rawat
        LEFT JOIN pasien p ON p.no_rkm_medis = rp.no_rkm_medis
        LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
        LEFT JOIN penjab pj ON pj.kd_pj = rp.kd_pj
        LEFT JOIN (
          SELECT no_rawat, MAX(kdpolitujuan) AS kdpolitujuan
          FROM bridging_sep
          GROUP BY no_rawat
        ) sep ON sep.no_rawat = bo.no_rawat
        LEFT JOIN (
          SELECT kd_poli_rs, MIN(kd_poli_bpjs) AS kd_poli_bpjs
          FROM maping_poli_bpjs
          GROUP BY kd_poli_rs
        ) mp_reg ON mp_reg.kd_poli_rs = rp.kd_poli
        LEFT JOIN (
          SELECT j.kd_dokter, MIN(m.kd_poli_bpjs) AS kd_poli_bpjs
          FROM jadwal j
          JOIN maping_poli_bpjs m ON m.kd_poli_rs = j.kd_poli
          GROUP BY j.kd_dokter
        ) mp_jdw ON mp_jdw.kd_dokter = bo.kd_dokter
        WHERE 1=1";
      $params = [];
      if ($tgl_awal !== '' && $tgl_akhir !== '') {
        $sql .= " AND bo.tanggal BETWEEN ? AND ?";
        $params[] = $tgl_awal;
        $params[] = $tgl_akhir;
      } elseif ($tgl_awal !== '') {
        $sql .= " AND bo.tanggal >= ?";
        $params[] = $tgl_awal;
      } elseif ($tgl_akhir !== '') {
        $sql .= " AND bo.tanggal <= ?";
        $params[] = $tgl_akhir;
      }
      $sql .= " ORDER BY bo.tanggal DESC, bo.jam_mulai DESC";

      $rows = [];
      try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      } catch (\Throwable $e) {
        $rows = [];
      }

      $stats = [
        'total' => 0,
        'menunggu' => 0,
        'proses' => 0,
        'selesai' => 0,
        'bpjs_total' => 0,
        'bpjs_siap' => 0,
      ];
      $booking_operasi = [];
      foreach ($rows as $row) {
        $stats['total']++;
        $st = (string) ($row['status'] ?? '');
        if ($st === 'Menunggu') {
          $stats['menunggu']++;
        } elseif ($st === 'Proses Operasi') {
          $stats['proses']++;
        } elseif ($st === 'Selesai') {
          $stats['selesai']++;
        }

        $isBpjs = (stripos((string) ($row['png_jawab'] ?? ''), 'bpjs') !== false)
          || (stripos((string) ($row['png_jawab'] ?? ''), 'jkn') !== false)
          || (strtoupper((string) ($row['kd_pj'] ?? '')) === 'BPJ');
        $noPeserta = preg_replace('/\D+/', '', (string) ($row['no_peserta'] ?? ''));
        $kdPoliBpjs = trim((string) ($row['kd_poli_bpjs'] ?? ''));

        $row['is_bpjs'] = $isBpjs ? '1' : '0';
        if ($isBpjs) {
          $stats['bpjs_total']++;
          if (strlen($noPeserta) >= 13 && $kdPoliBpjs !== '') {
            $row['bpjs_status'] = 'siap';
            $row['bpjs_note'] = 'Siap ditarik WS BPJS (Poli ' . $kdPoliBpjs . ')';
            $stats['bpjs_siap']++;
          } elseif (strlen($noPeserta) < 13) {
            $row['bpjs_status'] = 'warn';
            $row['bpjs_note'] = 'No. kartu BPJS belum 13 digit';
          } else {
            $row['bpjs_status'] = 'warn';
            $row['bpjs_note'] = 'Poli belum mapping BPJS';
          }
        } else {
          $row['bpjs_status'] = 'umum';
          $row['bpjs_note'] = !empty($row['png_jawab']) ? $row['png_jawab'] : 'Non-BPJS';
        }

        $booking_operasi[] = $row;
      }

      $role = (string) $this->core->getUserInfo('role');
      $can_edit = in_array($role, ['admin', 'rekammedis', 'paramedis', 'medis', 'operasi'], true) ? '1' : '0';

      return $this->draw('bookingoperasi.html', [
        'bookingoperasi' => htmlspecialchars_array($booking_operasi),
        'status' => $status,
        'dokter' => htmlspecialchars_array($dokter),
        'ruang_ok' => htmlspecialchars_array($ruang_ok),
        'paket_operasi' => htmlspecialchars_array($paket_operasi),
        'stats' => $stats,
        'tgl_awal' => $tgl_awal,
        'tgl_akhir' => $tgl_akhir,
        'today' => date('Y-m-d'),
        'can_edit' => $can_edit,
      ]);
    }

    public function postSaveBookingOperasi()
    {
      $role = (string) $this->core->getUserInfo('role');
      if (!in_array($role, ['admin', 'rekammedis', 'paramedis', 'medis', 'operasi'], true)) {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk mengubah jadwal operasi.');
        redirect(url([ADMIN, 'operasi', 'bookingoperasi']));
      }

      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $kode_paket = trim((string) ($_POST['kode_paket'] ?? ''));
      $tanggal = trim((string) ($_POST['tanggal'] ?? ''));
      $jam_mulai = trim((string) ($_POST['jam_mulai'] ?? ''));
      $jam_selesai = trim((string) ($_POST['jam_selesai'] ?? ''));
      $status = trim((string) ($_POST['status'] ?? 'Menunggu'));
      $kd_dokter = trim((string) ($_POST['kd_dokter'] ?? ''));
      $kd_ruang_ok = trim((string) ($_POST['kd_ruang_ok'] ?? ''));

      $orig_kode_paket = trim((string) ($_POST['orig_kode_paket'] ?? ''));
      $orig_tanggal = trim((string) ($_POST['orig_tanggal'] ?? ''));

      $normalizeTime = function ($t, $fallback) {
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $t)) {
          return $t;
        }
        if (preg_match('/^\d{2}:\d{2}$/', $t)) {
          return $t . ':00';
        }
        return $fallback;
      };

      try {
        if (isset($_POST['hapus'])) {
          if ($no_rawat === '') {
            $this->notify('failure', 'Pilih data jadwal operasi yang ingin dihapus terlebih dahulu.');
          } else {
            $q = $this->db('booking_operasi')->where('no_rawat', $no_rawat);
            if ($orig_tanggal !== '' && $orig_kode_paket !== '') {
              $q->where('tanggal', $orig_tanggal)->where('kode_paket', $orig_kode_paket);
            }
            $q->delete();
            $this->notify('success', 'Jadwal booking operasi berhasil dihapus.');
          }
        } elseif (isset($_POST['simpan']) || isset($_POST['update'])) {
          if ($no_rawat === '') {
            $this->notify('failure', 'Pasien / Nomor Rawat wajib dipilih.');
            redirect(url([ADMIN, 'operasi', 'bookingoperasi']));
          }
          if (!$this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray()) {
            $this->notify('failure', 'Nomor Rawat tidak ditemukan di data registrasi pasien.');
            redirect(url([ADMIN, 'operasi', 'bookingoperasi']));
          }
          if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $this->notify('failure', 'Tanggal operasi wajib diisi dengan format YYYY-MM-DD.');
            redirect(url([ADMIN, 'operasi', 'bookingoperasi']));
          }
          if ($kode_paket === '' || $kd_dokter === '' || $kd_ruang_ok === '') {
            $this->notify('failure', 'Dokter, Ruang OK, dan Paket Operasi wajib dipilih.');
            redirect(url([ADMIN, 'operasi', 'bookingoperasi']));
          }

          $payload = [
            'kode_paket' => $kode_paket,
            'tanggal' => $tanggal,
            'jam_mulai' => $normalizeTime($jam_mulai, '08:00:00'),
            'jam_selesai' => $normalizeTime($jam_selesai, '09:00:00'),
            'status' => in_array($status, ['Menunggu', 'Proses Operasi', 'Selesai'], true) ? $status : 'Menunggu',
            'kd_dokter' => $kd_dokter,
            'kd_ruang_ok' => $kd_ruang_ok,
          ];

          if (isset($_POST['update'])) {
            $q = $this->db('booking_operasi')->where('no_rawat', $no_rawat);
            if ($orig_tanggal !== '' && $orig_kode_paket !== '') {
              $q->where('tanggal', $orig_tanggal)->where('kode_paket', $orig_kode_paket);
            }
            $q->save($payload);
            $this->notify('success', 'Jadwal booking operasi berhasil diperbarui.');
          } else {
            $exists = $this->db('booking_operasi')
              ->where('no_rawat', $no_rawat)
              ->where('tanggal', $tanggal)
              ->where('kode_paket', $kode_paket)
              ->oneArray();
            if ($exists) {
              $this->db('booking_operasi')
                ->where('no_rawat', $no_rawat)
                ->where('tanggal', $tanggal)
                ->where('kode_paket', $kode_paket)
                ->save($payload);
              $this->notify('success', 'Jadwal booking operasi yang sudah ada berhasil diperbarui.');
            } else {
              $payload['no_rawat'] = $no_rawat;
              $this->db('booking_operasi')->save($payload);
              $this->notify('success', 'Jadwal booking operasi berhasil disimpan.');
            }
          }
        }
      } catch (\Throwable $e) {
        $this->notify('failure', 'Gagal memproses booking operasi: ' . $e->getMessage());
      }

      redirect(url([ADMIN, 'operasi', 'bookingoperasi']));
    }

    public function getPaketOperasi()
    {
      $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
      $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
      $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
      $kategori = $this->core->getEnum('paket_operasi','kategori');
      $penjab = $this->db('penjab')->where('status', '1')->toArray();
      $kelas = $this->core->getEnum('paket_operasi','kelas');
      $rows_paketoperasi = $this->db('paket_operasi')->toArray();
      $paketoperasi = [];
      foreach ($rows_paketoperasi as $row) {
        $rows = $this->db('penjab')->where('kd_pj', $row['kd_pj'])->oneArray();
        $row['png_jawab'] = $rows['png_jawab'];
        $paketoperasi[] = $row;
      }
      return $this->draw('paketoperasi.html', ['paketoperasi' => $paketoperasi, 'kategori' => $kategori, 'penjab' => $penjab, 'kelas' => $kelas]);
    }

    public function postSavePaketOperasi()
    {
      if($_POST['simpan']) {
        unset($_POST['simpan']);
        $this->db('paket_operasi')->save($_POST);
        $this->notify('success', 'Paket operasi telah disimpan');
      } else if ($_POST['update']) {
        $kode_paket = $_POST['kode_paket'];
        unset($_POST['update']);
        unset($_POST['kode_paket']);
        $this->db('paket_operasi')
          ->where('kode_paket', $kode_paket)
          ->save($_POST);
        $this->notify('failure', 'Paket operasi telah diubah');
      } else if ($_POST['hapus']) {
        $this->db('paket_operasi')
          ->where('kode_paket', $_POST['kode_paket'])
          ->delete();
        $this->notify('failure', 'Paket operasi telah dihapus');
      }
      redirect(url([ADMIN, 'operasi', 'paketoperasi']));
    }

    public function getObatOperasi()
    {
      $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
      $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
      $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
      $satuan = $this->db('kodesatuan')->toArray();
      $obatoperasi = $this->db('obatbhp_ok')
        ->join('kodesatuan', 'kodesatuan.kode_sat=obatbhp_ok.kode_sat')
        ->toArray();
      return $this->draw('obatoperasi.html', ['obatoperasi' => htmlspecialchars_array($obatoperasi), 'satuan' => $satuan]);
    }

    public function postSaveObatOperasi()
    {
      if($_POST['simpan']) {
        unset($_POST['simpan']);
        $this->db('obatbhp_ok')->save($_POST);
        $this->notify('success', 'Obat operasi telah disimpan');
      } else if ($_POST['update']) {
        $kd_obat = $_POST['kd_obat'];
        unset($_POST['update']);
        unset($_POST['kd_obat']);
        $this->db('obatbhp_ok')
          ->where('kd_obat', $kd_obat)
          ->save($_POST);
        $this->notify('failure', 'Obat operasi telah diubah');
      } else if ($_POST['hapus']) {
        $this->db('obatbhp_ok')
          ->where('kd_obat', $_POST['kd_obat'])
          ->delete();
        $this->notify('failure', 'Obat operasi telah dihapus');
      }
      redirect(url([ADMIN, 'operasi', 'obatoperasi']));
    }

    public function getLaporanOperasi()
    {
      $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
      $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
      $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
      $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
      $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
      $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
      $permintaan_pa = $this->core->getEnum('laporan_operasi','permintaan_pa');
      $rows = $this->db('laporan_operasi')->toArray();
      $laporanoperasi = [];
      foreach ($rows as $row) {
        $row['no_rkm_medis'] = $this->core->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat']);
        $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat']));
        $laporanoperasi[] = $row;
      }

      return $this->draw('laporanoperasi.html', ['laporanoperasi' => $laporanoperasi, 'permintaan_pa' => $permintaan_pa]);
    }

    public function postSaveLaporanOperasi()
    {
      if($_POST['simpan']) {
        unset($_POST['simpan']);
        unset($_POST['no_rkm_medis']);
        unset($_POST['pasien']);
        unset($_POST['nm_pasien']);
        $this->db('laporan_operasi')->save($_POST);
        $this->notify('success', 'Laporan operasi telah disimpan');
      } else if ($_POST['update']) {
        $no_rawat = $_POST['no_rawat'];
        unset($_POST['update']);
        unset($_POST['no_rawat']);
        unset($_POST['no_rkm_medis']);
        unset($_POST['pasien']);
        unset($_POST['nm_pasien']);
        $this->db('laporan_operasi')
          ->where('no_rawat', $no_rawat)
          ->save($_POST);
        $this->notify('failure', 'Laporan operasi telah diubah');
      } else if ($_POST['hapus']) {
        $this->db('laporan_operasi')
          ->where('no_rawat', $_POST['no_rawat'])
          ->delete();
        $this->notify('failure', 'Laporan operasi telah dihapus');
      }
      redirect(url([ADMIN, 'operasi', 'laporanoperasi']));
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/operasi/js/admin/operasi.js');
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
        $this->core->addJS(url([ADMIN, 'operasi', 'javascript']), 'footer');
    }


}

?>
