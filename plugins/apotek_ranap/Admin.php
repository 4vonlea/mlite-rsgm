<?php
namespace Plugins\Apotek_Ranap;

use Systems\AdminModule;

class Admin extends AdminModule
{
    protected $assign = [];

    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
        ];
    }

    public function anyManage()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';

        if(isset($_POST['periode_rawat_inap'])) {
          $tgl_kunjungan = $_POST['periode_rawat_inap'];
        }
        if(isset($_POST['periode_rawat_inap_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_inap_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa);
        return $this->draw('manage.html', ['rawat_inap' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim)]);
    }

    public function anyDisplay()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';

        if(isset($_POST['periode_rawat_inap'])) {
          $tgl_kunjungan = $_POST['periode_rawat_inap'];
        }
        if(isset($_POST['periode_rawat_inap_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_inap_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa);
        echo $this->draw('display.html', ['rawat_inap' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim)]);
        exit();
    }

    public function _Display($tgl_masuk='', $tgl_masuk_akhir='', $status_pulang='')
    {
        $this->_addHeaderFiles();

        $this->assign['kamar'] = $this->db('kamar')->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')->where('statusdata', '1')->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';

        $bangsal = str_replace(",","','", $this->core->getUserInfo('cap', null, true));

        $params = [];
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

        if ($this->core->getUserInfo('role') != 'admin') {
          $sql .= " AND bangsal.kd_bangsal IN ('$bangsal')";
        }
        if($status_pulang == '') {
          $sql .= " AND kamar_inap.stts_pulang = '-'";
        }
        if($status_pulang == 'all' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.stts_pulang = '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }
        if($status_pulang == 'masuk' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }
        if($status_pulang == 'pulang' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.tgl_keluar BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }
        if($status_pulang == 'belum_serah_kfa' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        // Batch lookup resep ranap (belum diserahkan & belum mapping KFA) untuk penanda SATUSEHAT
        $aptRiNoRawats = array_values(array_unique(array_filter(array_column($rows, 'no_rawat'))));
        $aptRiHasResep = [];
        $aptRiBelumSerah = [];
        $aptRiUnmappedKfa = [];
        if (!empty($aptRiNoRawats)) {
          $pdoAptRi = $this->db()->pdo();
          foreach (array_chunk($aptRiNoRawats, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            try {
              $stR = $pdoAptRi->prepare(
                "SELECT no_rawat,
                        SUM(CASE WHEN tgl_penyerahan IS NULL OR YEAR(tgl_penyerahan) < 1970 THEN 1 ELSE 0 END) AS jml_belum_serah
                 FROM resep_obat WHERE status = 'ranap' AND no_rawat IN ($ph) GROUP BY no_rawat"
              );
              $stR->execute($chunk);
              foreach ($stR->fetchAll(\PDO::FETCH_ASSOC) as $rr) {
                $aptRiHasResep[$rr['no_rawat']] = true;
                if ((int) $rr['jml_belum_serah'] > 0) {
                  $aptRiBelumSerah[$rr['no_rawat']] = true;
                }
              }
            } catch (\Throwable $e) {
            }
            try {
              $stK = $pdoAptRi->prepare(
                "SELECT DISTINCT ro.no_rawat
                 FROM resep_obat ro
                 JOIN resep_dokter rd ON rd.no_resep = ro.no_resep
                 LEFT JOIN mlite_satu_sehat_mapping_obat mo ON mo.kode_brng = rd.kode_brng AND COALESCE(mo.kode_kfa, '') != ''
                 WHERE ro.status = 'ranap' AND ro.no_rawat IN ($ph) AND mo.kode_brng IS NULL"
              );
              $stK->execute($chunk);
              foreach ($stK->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
                $aptRiUnmappedKfa[$nr] = true;
              }
            } catch (\Throwable $e) {
            }
            try {
              $stKr = $pdoAptRi->prepare(
                "SELECT DISTINCT ro.no_rawat
                 FROM resep_obat ro
                 JOIN resep_dokter_racikan_detail rdr ON rdr.no_resep = ro.no_resep
                 LEFT JOIN mlite_satu_sehat_mapping_obat mo ON mo.kode_brng = rdr.kode_brng AND COALESCE(mo.kode_kfa, '') != ''
                 WHERE ro.status = 'ranap' AND ro.no_rawat IN ($ph) AND mo.kode_brng IS NULL"
              );
              $stKr->execute($chunk);
              foreach ($stKr->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
                $aptRiUnmappedKfa[$nr] = true;
              }
            } catch (\Throwable $e) {
            }
          }
        }

        $aptRiBelumSerahCount = 0;
        $aptRiUnmappedKfaCount = 0;
        $aptRiBelumLengkapCount = 0;

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $dpjp_ranap = $this->db('dpjp_ranap')
            ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
            ->where('no_rawat', $row['no_rawat'])
            ->toArray();
          $row['dokter'] = $dpjp_ranap;

          $nr = $row['no_rawat'];
          $hasResep = !empty($aptRiHasResep[$nr]);
          $belumSerah = ($hasResep && !empty($aptRiBelumSerah[$nr]));
          $unmapKfa = ($hasResep && !empty($aptRiUnmappedKfa[$nr]));
          $belumLengkap = ($hasResep && ($belumSerah || $unmapKfa));

          $row['ss_apt_active'] = $hasResep ? '1' : '0';
          $row['ss_apt_belum_serah'] = $belumSerah ? '1' : '0';
          $row['ss_apt_unmapped_kfa'] = $unmapKfa ? '1' : '0';
          if ($belumSerah) $aptRiBelumSerahCount++;
          if ($unmapKfa) $aptRiUnmappedKfaCount++;
          if ($belumLengkap) $aptRiBelumLengkapCount++;

          if ($status_pulang == 'belum_serah_kfa' && !$belumLengkap) {
            continue;
          }

          $this->assign['list'][] = $row;
        }
        $this->assign['ss_apt_belum_serah_count'] = $aptRiBelumSerahCount;
        $this->assign['ss_apt_unmapped_kfa_count'] = $aptRiUnmappedKfaCount;
        $this->assign['ss_apt_belum_lengkap_count'] = $aptRiBelumLengkapCount;
        $this->assign['status_periksa_aktif'] = $status_pulang;

    }

    public function postSaveDetail()
    {

      if($_POST['kat'] == 'obat') {
        $embalase = isset($_POST['embalase']) ? $_POST['embalase'] : 0;
        $tuslah = isset($_POST['tuslah']) ? $_POST['tuslah'] : 0;
        $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $_POST['kd_jenis_prw'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
        $get_databarang = $this->db('databarang')->where('kode_brng', $_POST['kd_jenis_prw'])->oneArray();

        $this->db('gudangbarang')
          ->where('kode_brng', $_POST['kd_jenis_prw'])
          ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
          ->update([
            'stok' => $get_gudangbarang['stok'] - $_POST['jml']
          ]);

        $this->db('riwayat_barang_medis')
          ->save([
            'kode_brng' => $_POST['kd_jenis_prw'],
            'stok_awal' => $get_gudangbarang['stok'],
            'masuk' => '0',
            'keluar' => $_POST['jml'],
            'stok_akhir' => $get_gudangbarang['stok'] - $_POST['jml'],
            'posisi' => 'Pemberian Obat',
            'tanggal' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'petugas' => $this->core->getUserInfo('fullname', null, true),
            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
            'status' => 'Simpan',
            'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
            'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
            'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
          ]);

        $this->db('detail_pemberian_obat')
          ->save([
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'no_rawat' => $_POST['no_rawat'],
            'kode_brng' => $_POST['kd_jenis_prw'],
            'h_beli' => $get_databarang['h_beli'],
            'biaya_obat' => $_POST['biaya'],
            'jml' => $_POST['jml'],
            'embalase' => $embalase,
            'tuslah' => $tuslah,
            'total' => ($_POST['biaya'] * $_POST['jml']) + $embalase + $tuslah,
            'status' => 'Ranap',
            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
            'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
            'no_faktur' => $get_gudangbarang['no_faktur']
          ]);

        $this->db('aturan_pakai')
          ->save([
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'no_rawat' => $_POST['no_rawat'],
            'kode_brng' => $_POST['kd_jenis_prw'],
            'aturan' => $_POST['aturan_pakai']
          ]);
      }

      if($_POST['kat'] == 'racikan') {
        $no_racik = $this->db('obat_racikan')->where('no_rawat', $_POST['no_rawat'])->where('tgl_perawatan', $_POST['tgl_perawatan'])->count();
        $no_racik = $no_racik+1;
        $this->db('obat_racikan')
          ->save([
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'no_rawat' => $_POST['no_rawat'],
            'no_racik' => $no_racik,
            'nama_racik' => $_POST['nama_racik'],
            'kd_racik' => $_POST['kd_jenis_prw'],
            'jml_dr' => $_POST['jml'],
            'aturan_pakai' => $_POST['aturan_pakai'],
            'keterangan' => $_POST['keterangan']
          ]);
        
        $kode_brng_arr = json_decode($_POST['kode_brng'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $kode_brng_arr = json_decode(stripslashes($_POST['kode_brng']), true);
        }
        
        $kandungan_arr = json_decode($_POST['kandungan'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $kandungan_arr = json_decode(stripslashes($_POST['kandungan']), true);
        }

        if (is_array($kode_brng_arr)) {
            for ($i = 0; $i < count($kode_brng_arr); $i++) {
              $kode_brng_val = $kode_brng_arr[$i]['value'];
              $kandungan_val = isset($kandungan_arr[$i]['value']) ? floatval($kandungan_arr[$i]['value']) : 0;

              $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $kode_brng_val)->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
              $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng_val)->oneArray();
              
              $kapasitas_nilai = isset($kapasitas['kapasitas']) && $kapasitas['kapasitas'] > 0 ? $kapasitas['kapasitas'] : 1;
              
              $jml = $_POST['jml'] * $kandungan_val;
              $jml = round(($jml/$kapasitas_nilai), 1);
    
              $this->db('gudangbarang')
              ->where('kode_brng', $kode_brng_val)
              ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
              ->update([
                'stok' => $get_gudangbarang['stok'] - $jml
              ]);
    
              $this->db('riwayat_barang_medis')
                ->save([
                  'kode_brng' => $kode_brng_val,
                  'stok_awal' => $get_gudangbarang['stok'],
                  'masuk' => '0',
                  'keluar' => $jml,
                  'stok_akhir' => $get_gudangbarang['stok'] - $jml,
                  'posisi' => 'Pemberian Obat',
                  'tanggal' => $_POST['tgl_perawatan'],
                  'jam' => $_POST['jam_rawat'],
                  'petugas' => $this->core->getUserInfo('fullname', null, true),
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'status' => 'Simpan',
                  'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
                  'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
                  'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
                ]);
    
              $this->db('detail_pemberian_obat')
                ->save([
                  'tgl_perawatan' => $_POST['tgl_perawatan'],
                  'jam' => $_POST['jam_rawat'],
                  'no_rawat' => $_POST['no_rawat'],
                  'kode_brng' => $kode_brng_val,
                  'h_beli' => $kapasitas['h_beli'],
                  'biaya_obat' => $kapasitas['dasar'],
                  'jml' => $jml,
                  'embalase' => $this->settings->get('farmasi.embalase'),
                  'tuslah' => $this->settings->get('farmasi.tuslah'),
                  'total' => ($kapasitas['dasar'] * $jml) + floatval($this->settings->get('farmasi.embalase')) + floatval($this->settings->get('farmasi.tuslah')),
                  'status' => 'Ranap',
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
                  'no_faktur' => $get_gudangbarang['no_faktur']
                ]);
    
              $this->db('detail_obat_racikan')
                ->save([
                  'tgl_perawatan' => $_POST['tgl_perawatan'],
                  'jam' => $_POST['jam_rawat'],
                  'no_rawat' => $_POST['no_rawat'],
                  'no_racik' => $no_racik,
                  'kode_brng' => $kode_brng_val
                ]);          
    
            }
        }        
      }

      exit();
    }

    public function postValidasiResep()
    {
      try {
      $this->db()->pdo()->exec("SET SESSION innodb_lock_wait_timeout = 20");
      $tgl_rawat = date('Y-m-d');
      $jam_rawat = date('H:i:s');
      $petugas_login = $this->core->getUserInfo('fullname', null, true);
      $catatan_skrining = isset($_POST['catatan_skrining']) ? strip_tags($_POST['catatan_skrining']) : '';
      if($_POST['penyerahan'] == 'penyerahan') {
        $catatan_penyerahan = isset($_POST['catatan_penyerahan']) ? strip_tags($_POST['catatan_penyerahan']) : '';
        $existing_resep = $this->db('resep_obat')->where('no_resep', $_POST['no_resep'])->oneArray();
        $catatan_sebelum = isset($existing_resep['catatan_skrining']) ? trim($existing_resep['catatan_skrining']) : '';
        $combined_catatan = $catatan_sebelum;
        if ($catatan_penyerahan !== '') {
          $combined_catatan = $catatan_sebelum !== '' ? $catatan_sebelum . ' || Verifikasi: ' . $catatan_penyerahan : 'Verifikasi: ' . $catatan_penyerahan;
        }
        $this->db('resep_obat')->where('no_resep', $_POST['no_resep'])->save([
          'tgl_penyerahan' => $tgl_rawat,
          'jam_penyerahan' => $jam_rawat,
          'petugas_penyerahan' => $petugas_login,
          'catatan_skrining' => $combined_catatan
        ]);
      } else {
        $get_resep_dokter_nonracikan = $this->db('resep_dokter')
          ->select([
              'kode_brng' => 'kode_brng',
              'jml' => 'jml',
              'aturan_pakai' => 'aturan_pakai'
            ])
          ->where('no_resep', $_POST['no_resep'])
          ->toArray();
        $get_resep_dokter_racikan = $this->db('resep_dokter_racikan')
          ->select([
              'no_racik' => 'resep_dokter_racikan.no_racik',
              'nama_racik' => 'resep_dokter_racikan.nama_racik',
              'kd_racik' => 'resep_dokter_racikan.kd_racik',
              'jml_dr' => 'resep_dokter_racikan.jml_dr',
              'keterangan' => 'resep_dokter_racikan.keterangan',
              'kode_brng' => 'kode_brng',
              'jml' => 'jml',
              'aturan_pakai' => 'aturan_pakai'
            ])
          ->join('resep_dokter_racikan_detail', 'resep_dokter_racikan_detail.no_resep=resep_dokter_racikan.no_resep AND resep_dokter_racikan.no_racik=resep_dokter_racikan_detail.no_racik')
          ->where('resep_dokter_racikan.no_resep', $_POST['no_resep'])
          ->toArray();
        $get_resep_dokter = array_merge($get_resep_dokter_nonracikan, $get_resep_dokter_racikan);

        if(!empty($get_resep_dokter_racikan)) {
            // Group by no_racik to avoid duplicate inserts
            $racikan_unique = [];
            foreach ($get_resep_dokter_racikan as $row) {
                if (!isset($racikan_unique[$row['no_racik']])) {
                    $racikan_unique[$row['no_racik']] = $row;
                }
            }
            
            foreach ($racikan_unique as $racikan) {
                $this->db('obat_racikan')->save(
                    [
                        'tgl_perawatan' => $tgl_rawat,
                        'jam' => $jam_rawat,
                        'no_rawat' => $_POST['no_rawat'],
                        'no_racik' => htmlspecialchars_array($racikan)['no_racik'],
                        'nama_racik' => htmlspecialchars_array($racikan)['nama_racik'],
                        'kd_racik' => htmlspecialchars_array($racikan)['kd_racik'],
                        'jml_dr' => htmlspecialchars_array($racikan)['jml_dr'],
                        'aturan_pakai' => htmlspecialchars_array($racikan)['aturan_pakai'],
                        'keterangan' => htmlspecialchars_array($racikan)['keterangan']
                    ]
                );
            }
        }

        $embalaseData = isset($_POST['embalase']) ? json_decode($_POST['embalase'], true) : [];
        $tuslahData = isset($_POST['tuslah']) ? json_decode($_POST['tuslah'], true) : [];
        $jumlahData = isset($_POST['jumlah']) ? json_decode($_POST['jumlah'], true) : [];
        $kandunganData = isset($_POST['kandungan']) ? json_decode($_POST['kandungan'], true) : [];
        $aturanPakaiData = isset($_POST['aturan_pakai']) ? json_decode($_POST['aturan_pakai'], true) : [];

        foreach ($get_resep_dokter as $item) {

          $jumlah = isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml'];
          $kandungan = isset($kandunganData[$item['kode_brng']]) ? $kandunganData[$item['kode_brng']] : (isset($item['kandungan']) ? $item['kandungan'] : 0);

          if (isset($aturanPakaiData[$item['kode_brng']])) {
              $aturan_pakai = $aturanPakaiData[$item['kode_brng']];
          } else {
              $aturan_pakai = isset($item['aturan_pakai']) ? $item['aturan_pakai'] : '';
          }

          if(isset($item['no_racik'])) {
             $jumlah_racik = isset($item['jml_dr']) ? $item['jml_dr'] : (isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml']);
             $jumlah = isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml'];
          }

          $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $item['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
          $get_databarang = $this->db('databarang')->where('kode_brng', $item['kode_brng'])->oneArray();

          $this->db('gudangbarang')
            ->where('kode_brng', $item['kode_brng'])
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $get_gudangbarang['stok'] - $jumlah
            ]);

          if(isset($item['no_racik'])) {
            $this->db('resep_dokter_racikan')
              ->where('no_resep', $_POST['no_resep'])
              ->where('no_racik', $item['no_racik'])
              ->update([
                'jml_dr' => $jumlah_racik
              ]);
            $this->db('resep_dokter_racikan_detail')
              ->where('no_resep', $_POST['no_resep'])
              ->where('no_racik', $item['no_racik'])
              ->where('kode_brng', $item['kode_brng'])
              ->update([
                'jml' => $jumlah,
                'kandungan' => $kandungan
              ]);
          } else {
            $this->db('resep_dokter')
              ->where('no_resep', $_POST['no_resep'])
              ->where('kode_brng', $item['kode_brng'])
              ->update([
                'jml' => $jumlah
              ]);
          }

          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $item['kode_brng'],
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => '0',
              'keluar' => $jumlah,
              'stok_akhir' => $get_gudangbarang['stok'] - $jumlah,
              'posisi' => 'Pemberian Obat',
              'tanggal' => $tgl_rawat,
              'jam' => $jam_rawat,
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'status' => 'Simpan',
              'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
              'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
              'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
            ]);

          $embalase = (isset($embalaseData[$item['kode_brng']]) && $embalaseData[$item['kode_brng']] !== '') ? $embalaseData[$item['kode_brng']] : $this->settings->get('farmasi.embalase');
          $tuslah = (isset($tuslahData[$item['kode_brng']]) && $tuslahData[$item['kode_brng']] !== '') ? $tuslahData[$item['kode_brng']] : $this->settings->get('farmasi.tuslah');

          $this->db('detail_pemberian_obat')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $_POST['no_rawat'],
              'kode_brng' => $item['kode_brng'],
              'h_beli' => $get_databarang['h_beli'],
              'biaya_obat' => $get_databarang['dasar'],
              'jml' => $jumlah,
              'embalase' => $embalase,
              'tuslah' => $tuslah,
              'total' => ($get_databarang['dasar'] * $jumlah) + $embalase + $tuslah,
              'status' => 'Ranap',
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
              'no_faktur' => $get_gudangbarang['no_faktur']
            ]);

          $this->db('aturan_pakai')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $_POST['no_rawat'],
              'kode_brng' => $item['kode_brng'],
              'aturan' => $aturan_pakai
            ]);

          if(isset($item['no_racik'])) {
            $this->db('detail_obat_racikan')
              ->save([
                'tgl_perawatan' => $tgl_rawat,
                'jam' => $jam_rawat,
                'no_rawat' => $_POST['no_rawat'],
                'no_racik' => $item['no_racik'],
                'kode_brng' => $item['kode_brng']
              ]);
          }

        }

        $this->db('resep_obat')->where('no_resep', $_POST['no_resep'])->save(['tgl_perawatan' => $tgl_rawat, 'jam' => $jam_rawat, 'petugas_validasi' => $petugas_login, 'catatan_skrining' => $catatan_skrining]);
      }
      exit();
      } catch (\Throwable $e) {
        $logs = date('Y-m-d H:i:s') . ' | no_resep=' . (isset($_POST['no_resep']) ? $_POST['no_resep'] : '-')
          . ' | no_rawat=' . (isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '-')
          . ' | ' . $e->getMessage() . PHP_EOL;
        @file_put_contents(__DIR__ . '/../../tmp/validasi_debug.log', $logs, FILE_APPEND);
        http_response_code(500);
        try { echo json_encode(['error' => $e->getMessage()]); } catch (\Throwable $ignored) {}
        exit();
      }
    }

    public function postValidasiSemuaResep()
    {
      $no_rawat_real = revertNorawat($_POST['no_rawat']);
      $unvalidated = $this->db('resep_obat')
        ->where('no_rawat', $no_rawat_real)
        ->where('tgl_perawatan', '0000-00-00')
        ->toArray();

      $tgl_rawat = date('Y-m-d');
      $jam_rawat = date('H:i:s');
      $petugas_login = $this->core->getUserInfo('fullname', null, true);

      foreach ($unvalidated as $resep) {
        $no_resep = $resep['no_resep'];

        $get_resep_dokter_nonracikan = $this->db('resep_dokter')
          ->select([
              'kode_brng' => 'kode_brng',
              'jml' => 'jml',
              'aturan_pakai' => 'aturan_pakai'
            ])
          ->where('no_resep', $no_resep)
          ->toArray();
          
        $get_resep_dokter_racikan = $this->db('resep_dokter_racikan')
          ->select([
              'no_racik' => 'resep_dokter_racikan.no_racik',
              'nama_racik' => 'resep_dokter_racikan.nama_racik',
              'kd_racik' => 'resep_dokter_racikan.kd_racik',
              'jml_dr' => 'resep_dokter_racikan.jml_dr',
              'keterangan' => 'resep_dokter_racikan.keterangan',
              'kode_brng' => 'kode_brng',
              'jml' => 'jml',
              'aturan_pakai' => 'aturan_pakai'
            ])
          ->join('resep_dokter_racikan_detail', 'resep_dokter_racikan_detail.no_resep=resep_dokter_racikan.no_resep AND resep_dokter_racikan.no_racik=resep_dokter_racikan_detail.no_racik')
          ->where('resep_dokter_racikan.no_resep', $no_resep)
          ->toArray();
          
        $get_resep_dokter = array_merge($get_resep_dokter_nonracikan, $get_resep_dokter_racikan);

        if(!empty($get_resep_dokter_racikan)) {
            $racikan_unique = [];
            foreach ($get_resep_dokter_racikan as $row) {
                if (!isset($racikan_unique[$row['no_racik']])) {
                    $racikan_unique[$row['no_racik']] = $row;
                }
            }
            
            foreach ($racikan_unique as $racikan) {
                $this->db('obat_racikan')->save(
                    [
                        'tgl_perawatan' => $tgl_rawat,
                        'jam' => $jam_rawat,
                        'no_rawat' => $no_rawat_real,
                        'no_racik' => htmlspecialchars_array($racikan)['no_racik'],
                        'nama_racik' => htmlspecialchars_array($racikan)['nama_racik'],
                        'kd_racik' => htmlspecialchars_array($racikan)['kd_racik'],
                        'jml_dr' => htmlspecialchars_array($racikan)['jml_dr'],
                        'aturan_pakai' => htmlspecialchars_array($racikan)['aturan_pakai'],
                        'keterangan' => htmlspecialchars_array($racikan)['keterangan']
                    ]
                );
            }
        }

        foreach ($get_resep_dokter as $item) {
          $jumlah = $item['jml'];
          $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $item['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
          $get_databarang = $this->db('databarang')->where('kode_brng', $item['kode_brng'])->oneArray();

          $stok_baru = $get_gudangbarang['stok'] - $jumlah;
          if ($stok_baru < 0) $stok_baru = 0;

          $this->db('gudangbarang')
            ->where('kode_brng', $item['kode_brng'])
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $stok_baru
            ]);

          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $item['kode_brng'],
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => '0',
              'keluar' => $jumlah,
              'stok_akhir' => $stok_baru,
              'posisi' => 'Pemberian Obat',
              'tanggal' => $tgl_rawat,
              'jam' => $jam_rawat,
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'status' => 'Simpan',
              'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
              'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
              'keterangan' => $no_rawat_real . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat_real) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat_real))
            ]);

          $embalase = $this->settings->get('farmasi.embalase');
          $tuslah = $this->settings->get('farmasi.tuslah');

          $this->db('detail_pemberian_obat')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $no_rawat_real,
              'kode_brng' => $item['kode_brng'],
              'h_beli' => $get_databarang['h_beli'],
              'biaya_obat' => $get_databarang['dasar'],
              'jml' => $jumlah,
              'embalase' => $embalase,
              'tuslah' => $tuslah,
              'total' => ($get_databarang['dasar'] * $jumlah) + $embalase + $tuslah,
              'status' => 'Ranap',
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
              'no_faktur' => $get_gudangbarang['no_faktur']
            ]);

          $this->db('aturan_pakai')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $no_rawat_real,
              'kode_brng' => $item['kode_brng'],
              'aturan' => $item['aturan_pakai']
            ]);

          if(isset($item['no_racik'])) {
            $this->db('detail_obat_racikan')
              ->save([
                'tgl_perawatan' => $tgl_rawat,
                'jam' => $jam_rawat,
                'no_rawat' => $no_rawat_real,
                'no_racik' => $item['no_racik'],
                'kode_brng' => $item['kode_brng']
              ]);
          }
        }

        $this->db('resep_obat')->where('no_resep', $no_resep)->save([
          'tgl_perawatan' => $tgl_rawat,
          'jam' => $jam_rawat,
          'petugas_validasi' => $petugas_login,
          'catatan_skrining' => 'Validasi Massal',
        ]);
      }
      
      echo "success";
      exit();
    }

    public function postSerahkanSemuaObat()
    {
      $no_rawat_real = revertNorawat($_POST['no_rawat']);
      $tgl_rawat = date('Y-m-d');
      $jam_rawat = date('H:i:s');
      $petugas_login = $this->core->getUserInfo('fullname', null, true);
      
      $validated_undelivered = $this->db('resep_obat')
        ->where('no_rawat', $no_rawat_real)
        ->where('tgl_perawatan', '!=', '0000-00-00')
        ->where('tgl_penyerahan', '0000-00-00')
        ->toArray();

      foreach ($validated_undelivered as $resep) {
        $no_resep = $resep['no_resep'];
        $this->db('resep_obat')->where('no_resep', $no_resep)->save([
          'tgl_penyerahan' => $tgl_rawat,
          'jam_penyerahan' => $jam_rawat,
        ]);
      }

      echo "success";
      exit();
    }

    public function postTambahItemResep()
    {
      $no_resep = $_POST['no_resep'];
      $no_rawat = revertNorawat($_POST['no_rawat']);
      $tgl_peresepan = $_POST['tgl_peresepan'];
      $jam_peresepan = $_POST['jam_peresepan'];
      $kode_brng = $_POST['kode_brng'];
      $tipe = isset($_POST['tipe']) ? $_POST['tipe'] : 'nonracikan';
      
      $tgl_rawat = date('Y-m-d');
      $jam_rawat = date('H:i:s');
      
      $embalase = isset($_POST['embalase']) ? $_POST['embalase'] : $this->settings->get('farmasi.embalase');
      $tuslah = isset($_POST['tuslah']) ? $_POST['tuslah'] : $this->settings->get('farmasi.tuslah');
      
      $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $kode_brng)->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
      $get_databarang = $this->db('databarang')->where('kode_brng', $kode_brng)->oneArray();

      if ($tipe == 'racikan') {
          $no_racik = $_POST['no_racik'];
          $kandungan = $_POST['kandungan'];
          $jml_dr = $_POST['jml_dr']; // Jumlah racikan (bungkus)
          $kapasitas = $get_databarang['kapasitas'] > 0 ? $get_databarang['kapasitas'] : 1;
          
          // Hitung jumlah obat
          $jml = round(($jml_dr * $kandungan) / $kapasitas, 1);
          
          // Kurangi stok
          $this->db('gudangbarang')
            ->where('kode_brng', $kode_brng)
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $get_gudangbarang['stok'] - $jml
            ]);

          // Riwayat
          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $kode_brng,
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => '0',
              'keluar' => $jml,
              'stok_akhir' => $get_gudangbarang['stok'] - $jml,
              'posisi' => 'Pemberian Obat',
              'tanggal' => $tgl_rawat,
              'jam' => $jam_rawat,
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'status' => 'Simpan',
              'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
              'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
              'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
            ]);

          // Simpan ke detail racikan
          // $this->db('resep_dokter_racikan_detail')
          //   ->save([
          //       'no_resep' => $no_resep,
          //       'no_racik' => $no_racik,
          //       'kode_brng' => $kode_brng,
          //       'p1' => 1, // Default
          //       'p2' => 1, // Default
          //       'kandungan' => $kandungan,
          //       'jml' => $jml
          //   ]);

          // Simpan ke detail pemberian obat (billing)
          $this->db('detail_pemberian_obat')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $no_rawat,
              'kode_brng' => $kode_brng,
              'h_beli' => $get_databarang['h_beli'],
              'biaya_obat' => $get_databarang['dasar'],
              'jml' => $jml,
              'embalase' => $embalase,
              'tuslah' => $tuslah,
              'total' => ($get_databarang['dasar'] * $jml) + $embalase + $tuslah,
              'status' => 'Ranap',
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
              'no_faktur' => $get_gudangbarang['no_faktur']
            ]);

          $this->db('detail_obat_racikan')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $no_rawat,
              'no_racik' => $no_racik,
              'kode_brng' => $kode_brng
            ]);
            
          header('Content-Type: application/json');
          echo json_encode([
            'kode_brng' => htmlspecialchars($kode_brng, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'nama_brng' => htmlspecialchars($get_databarang['nama_brng'] ?? 'Nama Obat Tidak Ditemukan', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'jml' => htmlspecialchars($jml, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'kandungan' => htmlspecialchars($kandungan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'kapasitas' => htmlspecialchars($kapasitas, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'ralan' => isset($get_databarang['dasar']) ? $get_databarang['dasar'] : 0,
            'embalase' => htmlspecialchars($embalase, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'tuslah' => htmlspecialchars($tuslah, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
          ]);
          exit();
      } else {
        $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $_POST['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
        $get_databarang = $this->db('databarang')->where('kode_brng', $_POST['kode_brng'])->oneArray();

        $this->db('gudangbarang')
          ->where('kode_brng', $_POST['kode_brng'])
          ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
          ->update([
            'stok' => $get_gudangbarang['stok'] - $_POST['jml']
          ]);

        $this->db('riwayat_barang_medis')
          ->save([
            'kode_brng' => $_POST['kode_brng'],
            'stok_awal' => $get_gudangbarang['stok'],
            'masuk' => '0',
            'keluar' => $_POST['jml'],
            'stok_akhir' => $get_gudangbarang['stok'] - $_POST['jml'],
            'posisi' => 'Pemberian Obat',
            'tanggal' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'petugas' => $this->core->getUserInfo('fullname', null, true),
            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
            'status' => 'Simpan',
            'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
            'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
            'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
          ]);

        // $this->db('resep_dokter')
        //   ->save([
        //     'no_resep' => $_POST['no_resep'],
        //     'kode_brng' => $_POST['kode_brng'],
        //     'jml' => $_POST['jml'],
        //     'aturan_pakai' => $_POST['aturan_pakai']
        //   ]);

        $this->db('detail_pemberian_obat')
          ->save([
            'tgl_perawatan' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'no_rawat' => $no_rawat,
            'kode_brng' => $_POST['kode_brng'],
            'h_beli' => $get_databarang['h_beli'],
            'biaya_obat' => $get_databarang['dasar'],
            'jml' => $_POST['jml'],
            'embalase' => $this->settings->get('farmasi.embalase'),
            'tuslah' => $this->settings->get('farmasi.tuslah'),
            'total' => ($get_databarang['dasar'] * $_POST['jml']) + $embalase + $tuslah,
            'status' => 'Ranap',
            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
            'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
            'no_faktur' => $get_gudangbarang['no_faktur']
          ]);

        $this->db('aturan_pakai')
          ->save([
            'tgl_perawatan' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'no_rawat' => $no_rawat,
            'kode_brng' => $_POST['kode_brng'],
            'aturan' => $_POST['aturan_pakai']
          ]);

        $get_databarang['jml'] = htmlspecialchars($_POST['jml'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $get_databarang['aturan_pakai'] = htmlspecialchars($_POST['aturan_pakai'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $get_databarang['ralan'] = ($get_databarang['dasar'] * $_POST['jml']) + $embalase + $tuslah;
        $get_databarang['embalase'] = htmlspecialchars($embalase, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $get_databarang['tuslah'] = htmlspecialchars($tuslah, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($get_databarang));
      }
      exit();
    }

    public function postHapusObat()
    {
      if(isset($_POST['kd_jenis_prw'])) {
        $kode_brng = $_POST['kd_jenis_prw'];
        $no_resep = $_POST['no_resep'];
        $no_rawat = $_POST['no_rawat'];
        $tgl_peresepan = $_POST['tgl_peresepan'];
        $jam_peresepan = $_POST['jam_peresepan'];

        $jml = 0;

        $check_non_racikan = $this->db('resep_dokter')
            ->where('no_resep', $no_resep)
            ->where('kode_brng', $kode_brng)
            ->oneArray();

        if ($check_non_racikan) {
            $jml = $check_non_racikan['jml'];
            $this->db('resep_dokter')
                ->where('no_resep', $no_resep)
                ->where('kode_brng', $kode_brng)
                ->delete();
        } else {
            $check_racikan = $this->db('resep_dokter_racikan_detail')
                ->where('no_resep', $no_resep)
                ->where('kode_brng', $kode_brng)
                ->oneArray();

            if ($check_racikan) {
                $jml = $check_racikan['jml'];
                $this->db('resep_dokter_racikan_detail')
                    ->where('no_resep', $no_resep)
                    ->where('kode_brng', $kode_brng)
                    ->delete();
            }
        }

        if ($jml > 0) {
            $get_gudangbarang = $this->db('gudangbarang')
                ->where('kode_brng', $kode_brng)
                ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
                ->oneArray();

            $this->db('gudangbarang')
                ->where('kode_brng', $kode_brng)
                ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
                ->update([
                    'stok' => $get_gudangbarang['stok'] + $jml
                ]);

            $this->db('riwayat_barang_medis')
                ->save([
                    'kode_brng' => $kode_brng,
                    'stok_awal' => $get_gudangbarang['stok'],
                    'masuk' => $jml,
                    'keluar' => '0',
                    'stok_akhir' => $get_gudangbarang['stok'] + $jml,
                    'posisi' => 'Pemberian Obat',
                    'tanggal' => date('Y-m-d'),
                    'jam' => date('H:i:s'),
                    'petugas' => $this->core->getUserInfo('fullname', null, true),
                    'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                    'status' => 'Hapus',
                    'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
                    'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
                    'keterangan' => 'Hapus resep no rawat ' . $no_rawat
                ]);

            $this->db('detail_pemberian_obat')
                ->where('no_rawat', $no_rawat)
                ->where('kode_brng', $kode_brng)
                ->where('tgl_perawatan', $tgl_peresepan)
                ->where('jam', $jam_peresepan)
                ->where('status', 'Ranap')
                ->delete();

            $this->db('aturan_pakai')
                ->where('no_rawat', $no_rawat)
                ->where('kode_brng', $kode_brng)
                ->where('tgl_perawatan', $tgl_peresepan)
                ->where('jam', $jam_peresepan)
                ->delete();
        }
      }
      exit();
    }

    public function postHapusResep()
    {
      if(isset($_POST['no_resep'])) {
        $this->db('resep_dokter')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
        
        $this->db('resep_dokter_racikan')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
        
        $this->db('resep_dokter_racikan_detail')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
        
        $this->db('resep_obat')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
      }
      exit();
    }

    public function postHapusObatRacikan()
    {
      $no_rawat = $_POST['no_rawat'];
      $tgl_perawatan = $_POST['tgl_perawatan'];
      $jam = $_POST['jam'];
      $no_racik = $_POST['no_racik'];

      // 1. Get all items belonging to this specific racikan
      $items_in_racikan = $this->db('detail_obat_racikan')
      ->where('no_rawat', $no_rawat)
      ->where('tgl_perawatan', $tgl_perawatan)
      ->where('jam', $jam)
      ->where('no_racik', $no_racik)
      ->toArray();

      foreach($items_in_racikan as $racikan_item) {
        
        $kode_brng = $racikan_item['kode_brng'];

        // 2. Restore Stock (Best Effort)
        $item_billing = $this->db('detail_pemberian_obat')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('kode_brng', $kode_brng)
        ->oneArray();

        if ($item_billing) {
            $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $kode_brng)->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();

            $this->db('gudangbarang')
            ->where('kode_brng', $kode_brng)
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $get_gudangbarang['stok'] + $item_billing['jml']
            ]);

            $this->db('riwayat_barang_medis')
              ->save([
                'kode_brng' => $kode_brng,
                'stok_awal' => $get_gudangbarang['stok'],
                'masuk' => $item_billing['jml'],
                'keluar' => '0',
                'stok_akhir' => $get_gudangbarang['stok'] + $item_billing['jml'],
                'posisi' => 'Pemberian Obat',
                'tanggal' => $tgl_perawatan,
                'jam' => $jam,
                'petugas' => $this->core->getUserInfo('fullname', null, true),
                'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                'status' => 'Hapus',
                'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
                'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
                'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
              ]);
        }

        // 3. Delete from detail_pemberian_obat (Unconditional delete based on keys)
        $this->db('detail_pemberian_obat')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('kode_brng', $kode_brng)
        ->delete();

        // 4. Delete from detail_obat_racikan (per item)
        $this->db('detail_obat_racikan')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('no_racik', $no_racik)
        ->where('kode_brng', $kode_brng)
        ->delete();
      }

      // 5. Finally delete the parent racikan entry
      $this->db('obat_racikan')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('no_racik', $no_racik)
        ->delete();

      exit();
    }    

    public function anyRincian()
    {
      $racikan_nos = $this->db('resep_dokter_racikan')->select('no_resep')->toArray();
      $racikan_nos = array_column($racikan_nos, 'no_resep');

      $rows = $this->db('resep_obat')
        ->select('resep_obat.no_resep')
        ->select('resep_obat.no_rawat')
        ->select('resep_obat.kd_dokter')
        ->select('resep_obat.tgl_perawatan')
        ->select('resep_obat.jam')
        ->select('resep_obat.tgl_peresepan')
        ->select('resep_obat.jam_peresepan')
        ->select('resep_obat.tgl_penyerahan')
        ->select('resep_obat.jam_penyerahan')
        ->select('resep_obat.status')
        ->select('dokter.nm_dokter')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ranap')
        ->group('resep_obat.no_resep')
        ->toArray();

      // Filter out racikan from non-racikan list
      $rows = array_filter($rows, function($row) use ($racikan_nos) {
          return !in_array($row['no_resep'], $racikan_nos);
      });

      $resep = [];
      $jumlah_total_resep = 0;
      foreach ($rows as $row) {
        $bangsal = $this->settings->get('farmasi.deporanap');
        $row['resep_dokter'] = $this->db('resep_dokter')
          ->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')
          ->leftJoin('gudangbarang', 'gudangbarang.kode_brng=resep_dokter.kode_brng AND gudangbarang.kd_bangsal = "'.$bangsal.'"')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
        foreach ($row['resep_dokter'] as $value) {
          // Ensure 'jml' and 'dasar' keys exist with default values
          $jml_value = isset($value['jml']) ? floatval($value['jml']) : 0;
          $dasar_value = isset($value['dasar']) ? floatval($value['dasar']) : 0;
          
          $value['ranap'] = ($jml_value * $dasar_value) + $this->settings->get('farmasi.embalase') + $this->settings->get('farmasi.tuslah');
          $jumlah_total_resep += floatval($value['ranap']);
        }

        $row['validasi'] = $this->db('resep_obat')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_perawatan','!=', $row['tgl_peresepan'])
        ->where('jam', '!=', $row['jam_peresepan'])
        ->where('status', 'ranap')
        ->oneArray();

        $resep[] = $row;
      }

      $rows_racikan = $this->db('resep_obat')
        ->select('resep_obat.*')
        ->select('dokter.nm_dokter')
        ->select('resep_dokter_racikan.no_racik')
        ->select('resep_dokter_racikan.nama_racik')
        ->select('resep_dokter_racikan.kd_racik')
        ->select('resep_dokter_racikan.jml_dr')
        ->select('resep_dokter_racikan.aturan_pakai')
        ->select('resep_dokter_racikan.keterangan')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ranap')
        ->group('resep_obat.no_resep')
        ->group('resep_dokter_racikan.no_racik')
        ->toArray();
      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $bangsal = $this->settings->get('farmasi.deporanap');
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')
          ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->leftJoin('gudangbarang', 'gudangbarang.kode_brng=resep_dokter_racikan_detail.kode_brng AND gudangbarang.kd_bangsal = "'.$bangsal.'"')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
        foreach ($row['resep_dokter_racikan_detail'] as &$value) {
          $value['aturan_pakai'] = (isset($row['aturan_pakai']) && $row['aturan_pakai'] !== '') ? $row['aturan_pakai'] : (isset($value['aturan_pakai']) ? $value['aturan_pakai'] : '');
          $value['ranap'] = ($value['jml'] * $value['dasar']) + $this->settings->get('farmasi.embalase') + $this->settings->get('farmasi.tuslah');
          $jumlah_total_resep_racikan += floatval($value['ranap']);
        }

        $row['validasi'] = $this->db('resep_obat')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_perawatan','!=', $row['tgl_peresepan'])
        ->where('jam', '!=', $row['jam_peresepan'])
        ->where('status', 'ranap')
        ->oneArray();

        $resep_racikan[] = $row;
      }

      $reg_periksa = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->where('no_rawat', $_POST['no_rawat'])
        ->oneArray();

      $pemeriksaan = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $_POST['no_rawat'])
        ->oneArray();

      $pasien = [
          'no_rkm_medis' => $reg_periksa['no_rkm_medis'] ?? '',
          'nm_pasien' => $reg_periksa['nm_pasien'] ?? '',
          'jk' => ($reg_periksa['jk'] ?? '') == 'L' ? 'Laki-Laki' : (($reg_periksa['jk'] ?? '') == 'P' ? 'Perempuan' : '-'),
          'umur' => ($reg_periksa['umurdaftar'] ?? '') . ' ' . ($reg_periksa['sttsumur'] ?? ''),
          'tgl_lahir' => ($reg_periksa['tgl_lahir'] ?? '') != '' && ($reg_periksa['tgl_lahir'] ?? '') != '0000-00-00' ? $reg_periksa['tgl_lahir'] : '-',
          'alamat' => $reg_periksa['alamat'] ?? '',
          'berat' => !empty($pemeriksaan['berat']) ? $pemeriksaan['berat'] : '-',
          'tinggi' => !empty($pemeriksaan['tinggi']) ? $pemeriksaan['tinggi'] : '-'
      ];

      $riwayat_obat = [];
      if (isset($reg_periksa['no_rkm_medis'])) {
          $riwayat_list = $this->db('detail_pemberian_obat')
            ->select('detail_pemberian_obat.*')
            ->select('databarang.nama_brng')
            ->select('aturan_pakai.aturan AS aturan_pakai')
            ->select('reg_periksa.tgl_registrasi')
            ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
            ->join('reg_periksa', 'reg_periksa.no_rawat=detail_pemberian_obat.no_rawat')
            ->leftJoin('aturan_pakai', 'aturan_pakai.no_rawat=detail_pemberian_obat.no_rawat AND aturan_pakai.kode_brng=detail_pemberian_obat.kode_brng AND aturan_pakai.tgl_perawatan=detail_pemberian_obat.tgl_perawatan AND aturan_pakai.jam=detail_pemberian_obat.jam')
            ->where('reg_periksa.no_rkm_medis', $reg_periksa['no_rkm_medis'])
            ->desc('detail_pemberian_obat.tgl_perawatan')
            ->desc('detail_pemberian_obat.jam')
            ->toArray();
          foreach ($riwayat_list as $r) {
            if (!isset($riwayat_obat[$r['no_rawat']])) {
              $riwayat_obat[$r['no_rawat']] = [
                'no_rawat' => $r['no_rawat'],
                'tgl_registrasi' => $r['tgl_registrasi'] ?? '',
                'items' => []
              ];
            }
            $riwayat_obat[$r['no_rawat']]['items'][] = $r;
          }
      }

      $query = $this->db()->pdo()->prepare("SELECT * FROM detail_pemberian_obat WHERE no_rawat = ? AND status = 'Ranap'");
      $query->execute([$_POST['no_rawat']]);
      $rows_pemberian_obat = $query->fetchAll();

      // Filter out racikan from non-racikan list (detail_pemberian_obat)
      $obat_racikan_items = $this->db('detail_obat_racikan')
          ->select('kode_brng')
          ->where('no_rawat', $_POST['no_rawat'])
          ->toArray();
      $obat_racikan_items = array_column($obat_racikan_items, 'kode_brng');

      // Filter $rows_pemberian_obat agar tidak menampilkan barang yang sudah ada di racikan
      $rows_pemberian_obat = array_filter($rows_pemberian_obat, function($row) use ($obat_racikan_items) {
          return !in_array($row['kode_brng'], $obat_racikan_items);
      });

      $detail_pemberian_obat = [];
      $jumlah_total_obat = 0;
      foreach ($rows_pemberian_obat as $row) {
        $aturan_pakai = $this->db('aturan_pakai')
        ->where('no_rawat', $row['no_rawat'])
        ->where('kode_brng', $row['kode_brng'])
        ->where('tgl_perawatan', $row['tgl_perawatan'])
        ->where('jam', $row['jam'])
        ->oneArray();
        $row['aturan_pakai'] = isset($aturan_pakai['aturan']) ? $aturan_pakai['aturan'] : '';
        $data_barang = $this->db('databarang')->where('kode_brng', $row['kode_brng'])->oneArray();
        $row['nama_brng'] = isset($data_barang['nama_brng']) ? $data_barang['nama_brng'] : '';
        $row['ranap'] = isset($data_barang['dasar']) ? floatval($data_barang['dasar']) : 0;
        $jumlah_total_obat += floatval($row['total']);
        $detail_pemberian_obat[] = $row;
      }

      $query2 = $this->db()->pdo()->prepare("SELECT obat_racikan.* FROM obat_racikan WHERE obat_racikan.no_rawat = ? AND obat_racikan.jam NOT IN (SELECT resep_obat.jam FROM resep_obat WHERE resep_obat.no_rawat = ? AND resep_obat.tgl_perawatan = obat_racikan.tgl_perawatan)");
      $query2->execute([$_POST['no_rawat'], $_POST['no_rawat']]);
      $rows_pemberian_obat2 = $query2->fetchAll();

      $detail_pemberian_obat2 = [];
      $jumlah_total_obat2 = 0;
      foreach ($rows_pemberian_obat2 as $row) {
        $ingredients_map = $this->db('detail_obat_racikan')
            ->where('no_rawat', $row['no_rawat'])
            ->where('tgl_perawatan', $row['tgl_perawatan'])
            ->where('jam', $row['jam'])
            ->where('no_racik', $row['no_racik'])
            ->toArray();

        $row['detail_pemberian_obat'] = [];

        foreach($ingredients_map as $map) {
             $detail = $this->db('detail_pemberian_obat')
                ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
                ->where('detail_pemberian_obat.no_rawat', $map['no_rawat'])
                ->where('detail_pemberian_obat.kode_brng', $map['kode_brng'])
                ->where('detail_pemberian_obat.tgl_perawatan', $map['tgl_perawatan'])
                ->where('detail_pemberian_obat.jam', $map['jam'])
                ->where('detail_pemberian_obat.status', 'Ranap')
                ->oneArray();
             
             if($detail) {
                 $detail['kandungan'] = isset($map['kandungan']) ? $map['kandungan'] : '';
                 $jumlah_total_obat2 += floatval($detail['total']);
                 $row['detail_pemberian_obat'][] = $detail;
             }
        }

        $detail_pemberian_obat2[] = $row;
      }

      $show_serahkan_semua = false;
      foreach ($resep as $r) {
          if ($r['tgl_perawatan'] !== '0000-00-00' && (!isset($r['tgl_penyerahan']) || $r['tgl_penyerahan'] === '0000-00-00')) {
              $show_serahkan_semua = true;
              break;
          }
      }
      if (!$show_serahkan_semua) {
          foreach ($resep_racikan as $r) {
              if ($r['tgl_perawatan'] !== '0000-00-00' && (!isset($r['tgl_penyerahan']) || $r['tgl_penyerahan'] === '0000-00-00')) {
                  $show_serahkan_semua = true;
                  break;
              }
          }
      }

      echo $this->draw('rincian.html', ['jumlah_total_resep' => $jumlah_total_resep, 'jumlah_total_obat' => $jumlah_total_obat, 'jumlah_total_obat2' => $jumlah_total_obat2, 'resep' => htmlspecialchars_array($resep), 'resep_racikan' => htmlspecialchars_array($resep_racikan), 'jumlah_total_resep_racikan' => $jumlah_total_resep_racikan, 'detail_pemberian_obat' => htmlspecialchars_array($detail_pemberian_obat), 'detail_pemberian_obat_racikan' => htmlspecialchars_array($detail_pemberian_obat2), 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'show_serahkan_semua' => $show_serahkan_semua, 'pasien' => htmlspecialchars_array($pasien), 'riwayat_obat' => htmlspecialchars_array($riwayat_obat)]);
      exit();
    }

    public function anyObat()
    {
      $obat = $this->db('databarang')
        ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
        ->where('status', '1')
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporanap'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      echo $this->draw('obat.html', ['obat' => htmlspecialchars_array($obat)]);
      exit();
    }

    public function getAjax()
    {
        header('Content-type: text/html');
        $show = isset($_GET['show']) ? $_GET['show'] : "";
        switch($show){
        	default:
          break;
          case "databarang":
          $rows = $this->db('databarang')
            ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
            ->where('status', '1')
            ->where('stok', '>', '1')
            ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->like('databarang.nama_brng', '%'.$_GET['nama_brng'].'%')
            ->limit(10)
            ->toArray();

          foreach ($rows as $row) {
            $array[] = array(
                'kode_brng' => $row['kode_brng'],
                'nama_brng'  => $row['nama_brng'],
                'stok'  => $row['stok'],
                'ralan'  => $row['ralan']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
        }
        exit();
    }

    public function anyRacikan()
    {
      $racikan = $this->db('metode_racik')
        ->like('nm_racik', '%'.htmlspecialchars($_POST['racikan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->toArray();
      echo $this->draw('racikan.html', ['racikan' => htmlspecialchars_array($racikan)]);
      exit();
    }

    public function postAturanPakai()
    {

      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('master_aturan_pakai')->like('aturan', $key)->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["aturan"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
          }
        }
        echo $output;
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
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["kd_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').': '.htmlspecialchars($row["nm_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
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
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["nip"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').': '.htmlspecialchars($row["nama"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
          }
        }
        echo $output;
      }

      exit();

    }

    public function getCetakLabel(
      $kode_brng,
      $no_rawat,
      $tgl_peresepan,
      $jam_peresepan,
      $tipe
    ) {
      $no_rawat_real = revertNoRawat($no_rawat);
      $detail_pemberian_obat = [];
      if ($kode_brng === 'all') {

        $rows = $this->db('detail_pemberian_obat')
          ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
          ->join('reg_periksa', 'reg_periksa.no_rawat=detail_pemberian_obat.no_rawat')
          ->where('detail_pemberian_obat.no_rawat', $no_rawat_real)
          ->where('detail_pemberian_obat.status', 'Ranap')
          ->toArray();

        foreach ($rows as $row) {
          $aturan = $this->db('aturan_pakai')
            ->where('no_rawat', $row['no_rawat'])
            ->where('kode_brng', $row['kode_brng'])
            ->where('tgl_perawatan', $row['tgl_perawatan'])
            ->where('jam', $row['jam'])
            ->oneArray();

          $row['aturan_pakai'] = $aturan['aturan'] ?? '';
          $row['keterangan']   = '';
          $detail_pemberian_obat[] = $row;
        }

        $rows_racik = $this->db('obat_racikan')
          ->join('reg_periksa', 'reg_periksa.no_rawat=obat_racikan.no_rawat')
          ->where('obat_racikan.no_rawat', $no_rawat_real)
          ->toArray();

        foreach ($rows_racik as $row) {
          $detail_pemberian_obat[] = [
            'nama_brng' => $row['nama_racik'],
            'jml'       => $row['jml_dr'],
            'aturan_pakai' => $row['aturan_pakai'],
            'keterangan'   => ''
          ];
        }

      } else {

        /* ================= NON RACIKAN ================= */
        if ($tipe === 'nonracikan') {

          $rows = $this->db('detail_pemberian_obat')
            ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
            ->join('reg_periksa', 'reg_periksa.no_rawat=detail_pemberian_obat.no_rawat')
            ->where('detail_pemberian_obat.no_rawat', $no_rawat_real)
            ->where('detail_pemberian_obat.status', 'Ranap')
            ->where('detail_pemberian_obat.tgl_perawatan', $tgl_peresepan)
            ->where('detail_pemberian_obat.jam', $jam_peresepan)
            ->where('detail_pemberian_obat.kode_brng', $kode_brng)
            ->toArray();

          foreach ($rows as $row) {
            $aturan = $this->db('aturan_pakai')
              ->where('no_rawat', $row['no_rawat'])
              ->where('kode_brng', $row['kode_brng'])
              ->where('tgl_perawatan', $row['tgl_perawatan'])
              ->where('jam', $row['jam'])
              ->oneArray();

            $row['aturan_pakai'] = $aturan['aturan'] ?? '';
            $row['keterangan']   = '';
            $detail_pemberian_obat[] = $row;
          }
        }

        /* ================= RACIKAN ================= */
        if ($tipe === 'racikan') {

          $rows = $this->db('obat_racikan')
            ->join('reg_periksa', 'reg_periksa.no_rawat=obat_racikan.no_rawat')
            ->where('obat_racikan.no_rawat', $no_rawat_real)
            ->where('obat_racikan.kd_racik', $kode_brng)
            ->where('obat_racikan.tgl_perawatan', $tgl_peresepan)
            ->where('obat_racikan.jam', $jam_peresepan)
            ->toArray();

          foreach ($rows as $row) {
            $detail_pemberian_obat[] = [
              'nama_brng' => $row['nama_racik'],
              'jml'       => $row['jml_dr'],
              'aturan_pakai' => $row['aturan_pakai'],
              'keterangan'   => ''
            ];
          }
        }

      }

      /* ================= DATA PASIEN ================= */
      $no_rm   = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat_real);
      $pasien  = $this->core->getPasienInfo('nm_pasien', $no_rm);
      $tanggal = dateIndonesia(date('Y-m-d'));

      /* ================= RENDER HTML ================= */
      $html = $this->draw('cetak.etiket.html', [
        'pasien'   => $pasien,
        'no_rm'    => $no_rm,
        'tanggal'  => $tanggal,
        'settings' => $this->settings('settings'),
        'farmasi'  => $this->settings('farmasi'),
        'detail'   => htmlspecialchars_array($detail_pemberian_obat)
      ]);
      echo $html;
      exit;
    }

    public function getCetakEresep($no_rawat, $tipe, $tgl_peresepan, $jam_peresepan)
    {
      if ($tipe == 'nonracikan') {
        $rows = $this->db('detail_pemberian_obat')
          ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
          ->join('kamar_inap', 'kamar_inap.no_rawat=detail_pemberian_obat.no_rawat')
          ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
          ->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')
          ->where('detail_pemberian_obat.no_rawat', revertNoRawat($no_rawat))
          ->where('detail_pemberian_obat.status', 'Ranap')
          ->where('detail_pemberian_obat.tgl_perawatan', $tgl_peresepan)
          ->where('detail_pemberian_obat.jam', $jam_peresepan)
          ->toArray();

        $detail = [];
        foreach ($rows as $row) {
          $aturan = $this->db('aturan_pakai')
            ->where('no_rawat', $row['no_rawat'])
            ->where('kode_brng', $row['kode_brng'])
            ->where('tgl_perawatan', $row['tgl_perawatan'])
            ->where('jam', $row['jam'])
            ->oneArray();

          $row['aturan_pakai'] = $aturan['aturan'] ?? '';
          $row['keterangan'] = '';
          $detail[] = $row;
        }
      }

      if ($tipe == 'racikan') {
        $rows = $this->db('obat_racikan')
          ->join('reg_periksa', 'reg_periksa.no_rawat=obat_racikan.no_rawat')
          ->join('kamar_inap', 'kamar_inap.no_rawat=obat_racikan.no_rawat')
          ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
          ->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')
          ->where('obat_racikan.no_rawat', revertNoRawat($no_rawat))
          ->where('obat_racikan.tgl_perawatan', $tgl_peresepan)
          ->where('obat_racikan.jam', $jam_peresepan)
          ->toArray();

        $detail = [];
        foreach ($rows as $row) {
          $row['nama_brng'] = $row['nama_racik'];
          $row['jml'] = $row['jml_dr'];
          $detail[] = $row;
        }
      }

      $no_rawat_real = revertNoRawat($no_rawat);

      /* ================= DATA RESEP & DOKTER ================= */
      $resep_obat = $this->db('resep_obat')
        ->where('no_rawat', $no_rawat_real)
        ->where('tgl_peresepan', $tgl_peresepan)
        ->where('jam_peresepan', $jam_peresepan)
        ->oneArray();

      if (!$resep_obat) {
        $resep_obat = $this->db('resep_obat')
          ->where('no_rawat', $no_rawat_real)
          ->where('tgl_perawatan', $tgl_peresepan)
          ->where('jam', $jam_peresepan)
          ->oneArray();
      }

      if (!$resep_obat) {
        $resep_obat = $this->db('resep_obat')
          ->where('no_rawat', $no_rawat_real)
          ->oneArray();
      }

      $dokter = [];
      if (!empty($resep_obat['kd_dokter'])) {
        $dokter = $this->db('dokter')
          ->where('kd_dokter', $resep_obat['kd_dokter'])
          ->oneArray();
      } else {
        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat_real);
        if ($kd_dokter) {
          $dokter = $this->db('dokter')
            ->where('kd_dokter', $kd_dokter)
            ->oneArray();
        }
      }

      $tgl_resep_db = $resep_obat['tgl_peresepan'] ?? '';
      if (empty($tgl_resep_db) || $tgl_resep_db === '0000-00-00') {
        $tgl_resep_db = $resep_obat['tgl_perawatan'] ?? '';
      }
      if (empty($tgl_resep_db) || $tgl_resep_db === '0000-00-00') {
        $tgl_resep_db = date('Y-m-d');
      }
      $tanggal = dateIndonesia($tgl_resep_db);

      $no_rm   = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat_real);
      $pasien  = $this->core->getPasienInfo('nm_pasien', $no_rm);
      $umur    = $this->core->getRegPeriksaInfo('umurdaftar', $no_rawat_real);
      $stts    = $this->core->getRegPeriksaInfo('sttsumur', $no_rawat_real);
      $alamat  = $this->core->getPasienInfo('alamat', $no_rm);
      $tgl_lahir = $this->core->getPasienInfo('tgl_lahir', $no_rm);
      if (empty($tgl_lahir) || $tgl_lahir === '0000-00-00') {
        $tgl_lahir = '-';
      }

      $bb  = '';
      $tb  = '';
      $pemeriksaan = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $no_rawat_real)
        ->oneArray();
      if (!$pemeriksaan) {
        $pemeriksaan = $this->db('pemeriksaan_ralan')
          ->where('no_rawat', $no_rawat_real)
          ->oneArray();
      }
      if ($pemeriksaan) {
        $bb = !empty($pemeriksaan['berat']) ? $pemeriksaan['berat'] : '';
        $tb = !empty($pemeriksaan['tinggi']) ? $pemeriksaan['tinggi'] : '';
      }

      /* ================= ALERGI PASIEN ================= */
      $alergi = '';
      if (!empty($no_rm)) {
        $alergi_list = [];
        $alergi_ranap = $this->db('pemeriksaan_ranap')
          ->join('reg_periksa', 'reg_periksa.no_rawat=pemeriksaan_ranap.no_rawat')
          ->where('reg_periksa.no_rkm_medis', $no_rm)
          ->where('pemeriksaan_ranap.alergi', '!=', '')
          ->where('pemeriksaan_ranap.alergi', '!=', '-')
          ->toArray();
        foreach ($alergi_ranap as $a) {
          $alergi_list[] = $a['alergi'];
        }
        $alergi_ralan = $this->db('pemeriksaan_ralan')
          ->join('reg_periksa', 'reg_periksa.no_rawat=pemeriksaan_ralan.no_rawat')
          ->where('reg_periksa.no_rkm_medis', $no_rm)
          ->where('pemeriksaan_ralan.alergi', '!=', '')
          ->where('pemeriksaan_ralan.alergi', '!=', '-')
          ->toArray();
        foreach ($alergi_ralan as $a) {
          $alergi_list[] = $a['alergi'];
        }
        $alergi_unique = array_unique(array_filter($alergi_list));
        $alergi = !empty($alergi_unique) ? implode(', ', $alergi_unique) : 'Tidak Ada Alergi';
      }

      /* ================= CARA BAYAR (BPJS / UMUM) ================= */
      $cara_bayar = '';
      $kd_pj = $this->core->getRegPeriksaInfo('kd_pj', $no_rawat_real);
      if ($kd_pj) {
        $cara_bayar = $this->core->getPenjabInfo('png_jawab', $kd_pj);
      }

      $unit = '';
      $kamar = $this->db('kamar_inap')
        ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
        ->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')
        ->where('kamar_inap.no_rawat', $no_rawat_real)
        ->oneArray();
      if ($kamar) {
        $unit = trim(($kamar['nm_bangsal'] ?? '') . ' - ' . ($kamar['kd_kamar'] ?? ''), ' -');
      }

      $tgl_peresepan = $resep_obat['tgl_peresepan'] ?? '';
      if (empty($tgl_peresepan) || $tgl_peresepan === '0000-00-00') {
        $tgl_peresepan = $tgl_resep_db;
      }
      $jam_peresepan = $resep_obat['jam_peresepan'] ?? '';

      /* ================= PISAHKAN CATATAN SKRINING & PENYERAHAN ================= */
      $catatan_full = isset($resep_obat['catatan_skrining']) ? $resep_obat['catatan_skrining'] : '';
      $catatan_penyerahan = '';
      if (strpos($catatan_full, ' || Verifikasi: ') !== false) {
        list($catatan_skrining_cetak, $catatan_penyerahan) = explode(' || Verifikasi: ', $catatan_full, 2);
      } elseif (strpos($catatan_full, 'Verifikasi: ') === 0) {
        $catatan_skrining_cetak = '';
        $catatan_penyerahan = substr($catatan_full, strlen('Verifikasi: '));
      } else {
        $catatan_skrining_cetak = $catatan_full;
      }
      $resep_obat['catatan_skrining'] = trim($catatan_skrining_cetak);

      // ⬇️ render HTML langsung
      $html = $this->draw('cetak.eresep.html', [
        'pasien'   => $pasien,
        'no_rm'    => $no_rm,
        'umur'     => $umur . ' ' . $stts,
        'tgl_lahir'=> $tgl_lahir,
        'alamat'   => $alamat,
        'bb'       => $bb,
        'tb'       => $tb,
        'alergi'   => $alergi,
        'cara_bayar' => $cara_bayar,
        'nm_poli'  => $unit,
        'catatan_penyerahan' => htmlspecialchars($catatan_penyerahan, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'judul'    => 'Resep Rawat Inap',
        'tgl_peresepan'  => $tgl_peresepan,
        'jam_peresepan'  => $jam_peresepan,
        'tanggal'  => $tanggal,
        'settings' => $this->settings('settings'),
        'detail'   => $detail,
        'resep_obat' => is_array($resep_obat) ? htmlspecialchars_array($resep_obat) : [],
        'dokter'   => is_array($dokter) ? htmlspecialchars_array($dokter) : []
      ]);

      echo $html;
      exit;
    }

    public function getCetakKuitansi($no_rawat)
    {
      $no_rawat_real = revertNoRawat($no_rawat);

      $reg = $this->db('reg_periksa')
        ->where('no_rawat', $no_rawat_real)
        ->oneArray();

      $no_rm = $reg['no_rkm_medis'] ?? '';
      $stmtPasien = $this->db()->pdo()->prepare("
        SELECT p.*, kel.nm_kel, kec.nm_kec, kab.nm_kab, prop.nm_prop
        FROM pasien p
        LEFT JOIN kelurahan kel ON p.kd_kel = kel.kd_kel
        LEFT JOIN kecamatan kec ON p.kd_kec = kec.kd_kec
        LEFT JOIN kabupaten kab ON p.kd_kab = kab.kd_kab
        LEFT JOIN propinsi prop ON p.kd_prop = prop.kd_prop
        WHERE p.no_rkm_medis = ?
        LIMIT 1
      ");
      $stmtPasien->execute([$no_rm]);
      $pRow = $stmtPasien->fetch(\PDO::FETCH_ASSOC) ?: [];

      // Ambil seluruh pemberian obat tervalidasi Rawat Inap (jika ada juga obat IGD/Ralan pada no_rawat yang sama dapat disertakan bila status Ranap kosong)
      $stmtObat = $this->db()->pdo()->prepare("
        SELECT d.kode_brng, b.nama_brng, d.jml, d.biaya_obat, d.embalase, d.tuslah, d.total, d.tgl_perawatan
        FROM detail_pemberian_obat d
        JOIN databarang b ON b.kode_brng = d.kode_brng
        WHERE d.no_rawat = ? AND d.status = 'Ranap'
        ORDER BY d.tgl_perawatan ASC, d.jam ASC
      ");
      $stmtObat->execute([$no_rawat_real]);
      $obatRows = $stmtObat->fetchAll(\PDO::FETCH_ASSOC);

      $groupedObat = [];
      $totalObatMurni = 0.0;
      $totalLayananFarmasi = 0.0;
      $jmlLayananFarmasi = 0;
      $latestTglObat = '';

      foreach ($obatRows as $r) {
        $kode = (string) ($r['kode_brng'] ?? '');
        $biayaSatuan = floatval($r['biaya_obat'] ?? 0);
        $jml = floatval($r['jml'] ?? 0);
        $subtotalObat = $biayaSatuan * $jml;
        $feeItem = floatval($r['embalase'] ?? 0) + floatval($r['tuslah'] ?? 0);

        if (!empty($r['tgl_perawatan']) && $r['tgl_perawatan'] !== '0000-00-00') {
          $latestTglObat = $r['tgl_perawatan'];
        }

        $key = $kode . '|' . $biayaSatuan;
        if (!isset($groupedObat[$key])) {
          $groupedObat[$key] = [
            'nama'     => (string) ($r['nama_brng'] ?? ''),
            'jml'      => 0.0,
            'subtotal' => 0.0,
          ];
        }
        $groupedObat[$key]['jml'] += $jml;
        $groupedObat[$key]['subtotal'] += $subtotalObat;

        $totalObatMurni += $subtotalObat;
        $totalLayananFarmasi += $feeItem;
        if ($feeItem > 0) {
          $jmlLayananFarmasi++;
        }
      }

      // Fallback: jika embalase+tuslah di obat 0 namun ada input tindakan kategori 14C (Pelayanan Farmasi)
      if ($totalLayananFarmasi <= 0) {
        $stmt14c = $this->db()->pdo()->prepare("
          SELECT biaya_rawat FROM rawat_inap_pr r
          JOIN jns_perawatan_inap j ON r.kd_jenis_prw = j.kd_jenis_prw
          WHERE r.no_rawat = ? AND j.kd_kategori = '14C'
          UNION ALL
          SELECT biaya_rawat FROM rawat_inap_drpr r
          JOIN jns_perawatan_inap j ON r.kd_jenis_prw = j.kd_jenis_prw
          WHERE r.no_rawat = ? AND j.kd_kategori = '14C'
          UNION ALL
          SELECT biaya_rawat FROM rawat_jl_pr r
          JOIN jns_perawatan j ON r.kd_jenis_prw = j.kd_jenis_prw
          WHERE r.no_rawat = ? AND j.kd_kategori = '14C'
        ");
        $stmt14c->execute([$no_rawat_real, $no_rawat_real, $no_rawat_real]);
        $rows14c = $stmt14c->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows14c as $fRow) {
          $biayaF = floatval($fRow['biaya_rawat'] ?? 0);
          if ($biayaF > 0) {
            $totalLayananFarmasi += $biayaF;
            $jmlLayananFarmasi++;
          }
        }
      }

      $formatQty = static function (float $val): string {
        if (abs($val - round($val)) < 0.0001) {
          return (string) ((int) round($val));
        }
        return rtrim(rtrim(number_format($val, 2, ',', '.'), '0'), ',');
      };

      $items = [];
      $no = 1;
      foreach ($groupedObat as $g) {
        $hargaBulat = (int) round($g['subtotal']);
        $items[] = [
          'no'     => $no++,
          'nama'   => $g['nama'],
          'jumlah' => $formatQty($g['jml']),
          'harga'  => number_format($hargaBulat, 0, ',', '.'),
        ];
      }

      $layananBulat = (int) round($totalLayananFarmasi);
      if ($layananBulat > 0) {
        $items[] = [
          'no'     => $no++,
          'nama'   => 'Layanan Farmasi (Embalase, Tuslah)',
          'jumlah' => '1',
          'harga'  => number_format($layananBulat, 0, ',', '.'),
        ];
      }

      $grandTotal = (int) round($totalObatMurni) + $layananBulat;
      $terbilangRaw = $grandTotal > 0 ? trim(terbilang($grandTotal)) : 'Nol';
      $terbilangTeks = ucwords(strtolower($terbilangRaw)) . ' Rupiah';

      $tglAcuan = $latestTglObat ?: ($reg['tgl_registrasi'] ?? date('Y-m-d'));
      if (empty($tglAcuan) || $tglAcuan === '0000-00-00') {
        $tglAcuan = date('Y-m-d');
      }
      $tanggalKuitansi = date('d-m-Y', strtotime($tglAcuan));

      $umurLengkap = trim(($reg['umurdaftar'] ?? '') . ' ' . ($reg['sttsumur'] ?? ''));
      $tglLahir = $pRow['tgl_lahir'] ?? '';
      if (!empty($tglLahir) && $tglLahir !== '0000-00-00') {
        try {
          $dLahir = new \DateTime($tglLahir);
          $dAcuan = new \DateTime($tglAcuan);
          if ($dLahir <= $dAcuan) {
            $diff = $dLahir->diff($dAcuan);
            $umurLengkap = "{$diff->y} tahun {$diff->m} bulan {$diff->d} hari";
          }
        } catch (\Throwable $e) {
          // Gunakan fallback umurdaftar
        }
      }

      $cleanPart = static function ($v): string {
        $s = trim((string) $v);
        return ($s === '-' || $s === '') ? '' : $s;
      };
      $alamatJalan = $cleanPart($pRow['alamat'] ?? '');
      $nmKab = $cleanPart($pRow['nm_kab'] ?? '');
      $nmProp = $cleanPart($pRow['nm_prop'] ?? '');
      if ($nmProp !== '' && stripos($nmProp, 'PROV') !== 0) {
        $nmProp = 'PROV. ' . $nmProp;
      }
      $wilayahParts = array_values(array_filter([$nmKab, $nmProp]));
      $alamatBaris2 = implode(', ', $wilayahParts);

      $kotaRs = trim((string) $this->settings->get('settings.kota')) ?: 'Banjarmasin';

      $pasienData = [
        'no_rkm_medis'  => (string) $no_rm,
        'nm_pasien'     => (string) ($pRow['nm_pasien'] ?? ''),
        'umur_lengkap'  => $umurLengkap,
        'alamat_baris1' => $alamatJalan !== '' ? $alamatJalan : '-',
        'alamat_baris2' => $alamatBaris2,
      ];

      while (ob_get_level() > 0) {
        @ob_end_clean();
      }
      echo $this->draw('cetak.kuitansi.html', [
        'rangkap_list'     => [1, 2],
        'pasien'           => htmlspecialchars_array($pasienData),
        'tanggal_kuitansi' => htmlspecialchars($tanggalKuitansi, ENT_QUOTES, 'UTF-8'),
        'kota_rs'          => htmlspecialchars($kotaRs, ENT_QUOTES, 'UTF-8'),
        'items'            => htmlspecialchars_array($items),
        'grand_total_rp'   => number_format($grandTotal, 0, ',', '.'),
        'terbilang_teks'   => htmlspecialchars($terbilangTeks, ENT_QUOTES, 'UTF-8'),
      ]);
      exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/apotek_ranap/js/admin/apotek_ranap.js');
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
        $this->core->addJS(url([ADMIN, 'apotek_ranap', 'javascript']), 'footer');
    }

    public function apiResepList()
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $this->db()->pdo()->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $page = isset($_GET['page']) ? $_GET['page'] : 1;
        $per_page = isset($_GET['per_page']) ? $_GET['per_page'] : 10;
        $offset = ($page - 1) * $per_page;
        $search = isset($_GET['s']) ? $_GET['s'] : '';
        $tgl_awal = isset($_GET['tgl_awal']) ? $_GET['tgl_awal'] : date('Y-m-d');
        $tgl_akhir = isset($_GET['tgl_akhir']) ? $_GET['tgl_akhir'] : date('Y-m-d');

        $query = $this->db('resep_obat')
            ->leftJoin('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
            ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->leftJoin('dokter', 'dokter.kd_dokter = resep_obat.kd_dokter')
            ->where(function($query) {
                $query->where('resep_obat.status', 'ranap');
            })
            ->where('resep_obat.tgl_peresepan', '>=', $tgl_awal)
            ->where('resep_obat.tgl_peresepan', '<=', $tgl_akhir);

        if ($search) {
             $query->like('resep_obat.no_resep', '%'.$search.'%');
        }

        $total = $query->count();
        $data = $query
            ->select('resep_obat.*')
            ->select('pasien.nm_pasien')
            ->select('pasien.no_rkm_medis')
            ->select('dokter.nm_dokter')
            ->offset($offset)
            ->limit($per_page)
            ->desc('resep_obat.tgl_peresepan')
            ->desc('resep_obat.jam_peresepan')
            ->toArray();

        foreach ($data as &$row) {
            $is_obat = $this->db('resep_dokter')->select('no_resep')->where('no_resep', $row['no_resep'])->oneArray();
            $is_racikan = $this->db('resep_dokter_racikan')->select('no_resep')->where('no_resep', $row['no_resep'])->oneArray();
            
            if ($is_obat && $is_racikan) {
                $row['kategori'] = 'obat,racikan';
            } elseif ($is_obat) {
                $row['kategori'] = 'obat';
            } elseif ($is_racikan) {
                $row['kategori'] = 'racikan';
            } else {
                $row['kategori'] = '-';
            }
        }

        // Optimization: Details are fetched asynchronously on frontend
        // foreach ($data as &$row) {
        //    $row['detail'] = $this->apiShowDetail('obat', $row['no_rawat'], $row['no_resep']);
        //    $row['racikan'] = $this->apiShowDetail('racikan', $row['no_rawat'], $row['no_resep']);
        // }

        return [
            'status' => 'success',
            'data' => $data,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page
        ];
    }

    public function apiShowDetail($category = null, $no_rawat = null, $no_resep = null)
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $no_rawat = revertNorawat($no_rawat);
        $kategori = trim($category);
        
        if (!$no_resep) {
            $no_resep = isset($_GET['no_resep']) ? $_GET['no_resep'] : null;
        }

        $pasien = $this->db('reg_periksa')
            ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->where('no_rawat', $no_rawat)
            ->oneArray();

        $patient_info = [
            'nm_pasien' => $pasien['nm_pasien'] ?? '',
            'no_rkm_medis' => $pasien['no_rkm_medis'] ?? ''
        ];

        try {
            if ($kategori == 'obat') {
                $query = $this->db('resep_dokter')
                    ->join('resep_obat', 'resep_obat.no_resep = resep_dokter.no_resep')
                    ->join('databarang', 'databarang.kode_brng = resep_dokter.kode_brng')
                    ->leftJoin('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
                    ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where(function($query) {
                        $query->where('resep_obat.status', 'ranap');
                    });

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
                    ->leftJoin('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
                    ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where(function($query) {
                        $query->where('resep_obat.status', 'ranap');
                    });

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

    public function apiValidasi($no_rawat = null, $no_resep = null)
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $no_rawat = revertNorawat($no_rawat);
        if (!$no_resep) {
            $no_resep = isset($_GET['no_resep']) ? $_GET['no_resep'] : null;
        }

        $detail_pemberian_obat = $this->db('detail_pemberian_obat')
            ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
            ->where('no_rawat', $no_rawat)
            ->where('status', 'Ranap')
            ->toArray();

        // Also fetch obat_racikan
        $obat_racikan = $this->db('obat_racikan')
            ->where('no_rawat', $no_rawat)
            ->toArray();

        return [
            'status' => 'success',
            'data' => [
                'pemberian_obat' => htmlspecialchars_array($detail_pemberian_obat),
                'obat_racikan' => htmlspecialchars_array($obat_racikan)
            ]
        ];
    }

    public function apiSaveValidasi()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $tgl_rawat = date('Y-m-d');
        $jam_rawat = date('H:i:s');
        $petugas_login = $this->core->getUserInfo('fullname', null, true);

        $no_resep = $input['no_resep'];
        $no_rawat = $input['no_rawat'];

        if(isset($input['penyerahan']) && $input['penyerahan'] == 'penyerahan') {
            $this->db('resep_obat')->where('no_resep', $no_resep)->save(['tgl_penyerahan' => $tgl_rawat, 'jam_penyerahan' => $jam_rawat, 'petugas_penyerahan' => $petugas_login]);
        } else {
            $get_resep_dokter_nonracikan = $this->db('resep_dokter')
              ->select([
                  'kode_brng' => 'kode_brng',
                  'jml' => 'jml',
                  'aturan_pakai' => 'aturan_pakai'
                ])
              ->where('no_resep', $no_resep)
              ->toArray();
            $get_resep_dokter_racikan = $this->db('resep_dokter_racikan')
              ->select([
                  'no_racik' => 'resep_dokter_racikan.no_racik',
                  'nama_racik' => 'resep_dokter_racikan.nama_racik',
                  'kd_racik' => 'resep_dokter_racikan.kd_racik',
                  'jml_dr' => 'resep_dokter_racikan.jml_dr',
                  'keterangan' => 'resep_dokter_racikan.keterangan',
                  'kode_brng' => 'kode_brng',
                  'jml' => 'jml',
                  'aturan_pakai' => 'aturan_pakai'
                ])
              ->join('resep_dokter_racikan_detail', 'resep_dokter_racikan_detail.no_resep=resep_dokter_racikan.no_resep AND resep_dokter_racikan.no_racik=resep_dokter_racikan_detail.no_racik')
              ->where('resep_dokter_racikan.no_resep', $no_resep)
              ->toArray();
            $get_resep_dokter = array_merge($get_resep_dokter_nonracikan, $get_resep_dokter_racikan);

            $embalaseData = isset($input['embalase']) ? (is_array($input['embalase']) ? $input['embalase'] : json_decode($input['embalase'], true)) : [];
            $tuslahData = isset($input['tuslah']) ? (is_array($input['tuslah']) ? $input['tuslah'] : json_decode($input['tuslah'], true)) : [];
            $jumlahData = isset($input['jumlah']) ? (is_array($input['jumlah']) ? $input['jumlah'] : json_decode($input['jumlah'], true)) : [];
            $kandunganData = isset($input['kandungan']) ? (is_array($input['kandungan']) ? $input['kandungan'] : json_decode($input['kandungan'], true)) : [];
            $aturanPakaiData = isset($input['aturan_pakai']) ? (is_array($input['aturan_pakai']) ? $input['aturan_pakai'] : json_decode($input['aturan_pakai'], true)) : [];


            if(!empty($get_resep_dokter_racikan)) {
                $racikan_unique = [];
                foreach ($get_resep_dokter_racikan as $row) {
                    if (!isset($racikan_unique[$row['no_racik']])) {
                        $racikan_unique[$row['no_racik']] = $row;
                    }
                }
                
                foreach ($racikan_unique as $racikan) {

                    // Ambil aturan pakai dari input jika ada (prioritas), jika tidak gunakan dari database
                    $aturan_pakai_racikan = isset($aturanPakaiData[$racikan['kd_racik']]) ? $aturanPakaiData[$racikan['kd_racik']] : $racikan['aturan_pakai'];

                    $this->db('obat_racikan')->save(
                        [
                            'tgl_perawatan' => $tgl_rawat,
                            'jam' => $jam_rawat,
                            'no_rawat' => $no_rawat,
                            'no_racik' => htmlspecialchars_array($racikan)['no_racik'],
                            'nama_racik' => htmlspecialchars_array($racikan)['nama_racik'],
                            'kd_racik' => htmlspecialchars_array($racikan)['kd_racik'],
                            'jml_dr' => htmlspecialchars_array($racikan)['jml_dr'],
                            'aturan_pakai' => $aturan_pakai_racikan,
                            'keterangan' => htmlspecialchars_array($racikan)['keterangan']
                        ]
                    );
                }
            }

            foreach ($get_resep_dokter as $item) {

              $jumlah = isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml'];
              $kandungan = isset($kandunganData[$item['kode_brng']]) ? $kandunganData[$item['kode_brng']] : (isset($item['kandungan']) ? $item['kandungan'] : 0);

              if (isset($aturanPakaiData[$item['kode_brng']])) {
                  $aturan_pakai = $aturanPakaiData[$item['kode_brng']];
              } else {
                  $aturan_pakai = isset($item['aturan_pakai']) ? $item['aturan_pakai'] : '';
              }

              if(isset($item['no_racik'])) {
                 $jumlah_racik = isset($item['jml_dr']) ? $item['jml_dr'] : (isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml']);
                 $jumlah = isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml'];             
              }

              $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $item['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
              $get_databarang = $this->db('databarang')->where('kode_brng', $item['kode_brng'])->oneArray();

              $this->db('gudangbarang')
                ->where('kode_brng', $item['kode_brng'])
                ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
                ->update([
                  'stok' => $get_gudangbarang['stok'] - $jumlah
                ]);

              if(isset($item['no_racik'])) {
                $this->db('resep_dokter_racikan')
                  ->where('no_resep', $no_resep)
                  ->where('no_racik', $item['no_racik'])
                  ->update([
                    'jml_dr' => $jumlah_racik
                  ]);
                $this->db('resep_dokter_racikan_detail')
                  ->where('no_resep', $no_resep)
                  ->where('no_racik', $item['no_racik'])
                  ->where('kode_brng', $item['kode_brng'])
                  ->update([
                    'jml' => $jumlah,
                    'kandungan' => $kandungan
                  ]);
              } else {
                $this->db('resep_dokter')
                  ->where('no_resep', $no_resep)
                  ->where('kode_brng', $item['kode_brng'])
                  ->update([
                    'jml' => $jumlah
                  ]);
              }

              $this->db('riwayat_barang_medis')
                ->save([
                  'kode_brng' => $item['kode_brng'],
                  'stok_awal' => $get_gudangbarang['stok'],
                  'masuk' => '0',
                  'keluar' => $jumlah,
                  'stok_akhir' => $get_gudangbarang['stok'] - $jumlah,
                  'posisi' => 'Pemberian Obat',
                  'tanggal' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'petugas' => $this->core->getUserInfo('fullname', null, true),
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'status' => 'Simpan',
                  'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
                  'no_faktur' => isset($get_gudangbarang['no_faktur']) ? $get_gudangbarang['no_faktur'] : '',
                  'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
                ]);

              $embalase = (isset($embalaseData[$item['kode_brng']]) && $embalaseData[$item['kode_brng']] !== '') ? $embalaseData[$item['kode_brng']] : $this->settings->get('farmasi.embalase');
              $tuslah = (isset($tuslahData[$item['kode_brng']]) && $tuslahData[$item['kode_brng']] !== '') ? $tuslahData[$item['kode_brng']] : $this->settings->get('farmasi.tuslah');

              $this->db('detail_pemberian_obat')
                ->save([
                  'tgl_perawatan' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'no_rawat' => $no_rawat,
                  'kode_brng' => $item['kode_brng'],
                  'h_beli' => $get_databarang['h_beli'],
                  'biaya_obat' => $get_databarang['dasar'],
                  'jml' => $jumlah,
                  'embalase' => $embalase,
                  'tuslah' => $tuslah,
                  'total' => ($get_databarang['dasar'] * $jumlah) + $embalase + $tuslah,
                  'status' => 'Ranap',
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'no_batch' => isset($get_gudangbarang['no_batch']) ? $get_gudangbarang['no_batch'] : '',
                  'no_faktur' => $get_gudangbarang['no_faktur']
                ]);

              $this->db('aturan_pakai')
                ->save([
                  'tgl_perawatan' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'no_rawat' => $no_rawat,
                  'kode_brng' => $item['kode_brng'],
                  'aturan' => $aturan_pakai
                ]);

              if(isset($item['no_racik'])) {
                $this->db('detail_obat_racikan')
                  ->save([
                    'tgl_perawatan' => $tgl_rawat,
                    'jam' => $jam_rawat,
                    'no_rawat' => $no_rawat,
                    'no_racik' => $item['no_racik'],
                    'kode_brng' => $item['kode_brng']
                  ]);
              }

            }

            $this->db('resep_obat')->where('no_resep', $no_resep)->save(['tgl_perawatan' => $tgl_rawat, 'jam' => $jam_rawat, 'petugas_validasi' => $petugas_login, 'catatan_skrining' => 'Validasi']);
        }
        
        return ['status' => 'success'];
    }

    public function apiSimpanObatResep()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $check = $this->db('resep_dokter')
            ->where('no_resep', $input['no_resep'])
            ->where('kode_brng', $input['kode_brng'])
            ->oneArray();

        if ($check) {
            $this->db('resep_dokter')
                ->where('no_resep', $input['no_resep'])
                ->where('kode_brng', $input['kode_brng'])
                ->update([
                    'jml' => $input['jml'],
                    'aturan_pakai' => $input['aturan_pakai']
                ]);
        } else {
            $this->db('resep_dokter')
                ->save([
                    'no_resep' => $input['no_resep'],
                    'kode_brng' => $input['kode_brng'],
                    'jml' => $input['jml'],
                    'aturan_pakai' => $input['aturan_pakai']
                ]);
        }

        return ['status' => 'success'];
    }

    public function apiSimpanRacikanResep()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        // 1. Save Header Racikan
        $no_racik = $input['no_racik'];
        $check = $this->db('resep_dokter_racikan')
            ->where('no_resep', $input['no_resep'])
            ->where('no_racik', $no_racik)
            ->oneArray();

        if (!$check) {
            $this->db('resep_dokter_racikan')->save([
                'no_resep' => $input['no_resep'],
                'no_racik' => $no_racik,
                'nama_racik' => $input['nama_racik'],
                'kd_racik' => $input['kd_racik'],
                'jml_dr' => $input['jml_dr'],
                'aturan_pakai' => $input['aturan_pakai'],
                'keterangan' => $input['keterangan']
            ]);
        } else {
            $this->db('resep_dokter_racikan')
                ->where('no_resep', $input['no_resep'])
                ->where('no_racik', $no_racik)
                ->update([
                    'nama_racik' => $input['nama_racik'],
                    'jml_dr' => $input['jml_dr'],
                    'aturan_pakai' => $input['aturan_pakai'],
                    'keterangan' => $input['keterangan']
                ]);
        }

        // 2. Save Ingredients
        $items = isset($input['items']) ? (is_array($input['items']) ? $input['items'] : json_decode($input['items'], true)) : [];
        
        if (is_array($items)) {
            // Delete existing details for this racikan to allow full update
            $this->db('resep_dokter_racikan_detail')
                ->where('no_resep', $input['no_resep'])
                ->where('no_racik', $no_racik)
                ->delete();

            foreach ($items as $item) {
                $this->db('resep_dokter_racikan_detail')->save([
                    'no_resep' => $input['no_resep'],
                    'no_racik' => $no_racik,
                    'kode_brng' => $item['kode_brng'],
                    'p1' => 1,
                    'p2' => 1,
                    'kandungan' => $item['kandungan'],
                    'jml' => $item['jml']
                ]);
            }
        }

        return ['status' => 'success'];
    }

    /**
     * postPanggilPasien — Panggil pasien ke loket Apotek Rawat Inap
     *
     * Update display TV apotek ranap via mlite_settings.
     */
    public function postPanggilPasien()
    {
        $no_rawat    = trim($_POST['no_rawat']    ?? '');
        $no_rkm_medis= trim($_POST['no_rkm_medis'] ?? '');
        $nm_pasien   = trim($_POST['nm_pasien']   ?? '');
        $nm_bangsal  = trim($_POST['nm_bangsal']  ?? '');
        $kd_kamar    = trim($_POST['kd_kamar']    ?? '');
        $unit        = trim($_POST['unit']        ?? 'Apotek Rawat Inap');

        $now_time = date('H:i:s');

        // Update display TV Apotek
        $lokasi = $nm_bangsal . (!empty($kd_kamar) ? ' / ' . $kd_kamar : '');
        $display_fields = [
            'panggil_apotek_nomor'        => '',
            'panggil_apotek_nama'         => $nm_pasien,
            'panggil_apotek_lokasi'       => $lokasi,
            'panggil_apotek_unit'         => $unit,
            'panggil_apotek_no_rawat'     => $no_rawat,
            'panggil_apotek_waktu'        => (string)time(),
            'panggil_apotek_ranap_nama'   => $nm_pasien,
            'panggil_apotek_ranap_lokasi' => $lokasi,
            'panggil_apotek_ranap_unit'   => $unit,
            'panggil_apotek_ranap_waktu'  => (string)time(),
        ];
        foreach ($display_fields as $fld => $fval) {
            $check = $this->db('mlite_settings')
                ->where('module', 'anjungan')
                ->where('field', $fld)
                ->oneArray();
            if ($check) {
                $this->db('mlite_settings')
                    ->where('module', 'anjungan')
                    ->where('field', $fld)
                    ->save(['value' => $fval]);
            } else {
                $this->db('mlite_settings')->save([
                    'module' => 'anjungan',
                    'field'  => $fld,
                    'value'  => $fval
                ]);
            }
        }

        header('Content-Type: application/json');
        echo json_encode([
            'status'       => 'success',
            'message'      => 'Pasien ' . $nm_pasien . ' (' . $lokasi . ') berhasil dipanggil ke ' . $unit,
            'panggil_time' => $now_time
        ]);
        exit();
    }

}
