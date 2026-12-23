<?php

namespace Plugins\Kepegawaian;

use Systems\AdminModule;

class Admin extends AdminModule
{
    public $assign;
    public function navigation()
    {
        return [
            'Kelola' => 'manage',
            'Data Pegawai' => 'index',
            'Tambah Baru' => 'add',
            'Laporan Bulanan' => 'laporan',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Data Pegawai', 'url' => url([ADMIN, 'kepegawaian', 'index']), 'icon' => 'group', 'desc' => 'Data Pegawai'],
        ['name' => 'Add Pegawai', 'url' => url([ADMIN, 'kepegawaian', 'add']), 'icon' => 'group', 'desc' => 'Tambah Data Pegawai'],
        ['name' => 'Laporan Bulanan', 'url' => url([ADMIN, 'kepegawaian', 'laporan']), 'icon' => 'file-text-o', 'desc' => 'Bukti Dukung Uraian Tugas per Pegawai'],
      ];
      return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function getIndex($page = 1)
    {

        $this->_addHeaderFiles();

        $rows = $this->db('pegawai')->toArray();

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['editURL'] = url([ADMIN, 'kepegawaian', 'edit', $row['id']]);
                $row['viewURL'] = url([ADMIN, 'kepegawaian', 'view', $row['id']]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['getStatus'] = isset($_GET['status']);
        $this->assign['printURL'] = url([ADMIN, 'kepegawaian', 'print']);

        return $this->draw('index.html', ['pegawai' => htmlspecialchars_array($this->assign)]);

    }

    public function getAdd()
    {
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_STRING);
        } else {
            $this->assign['form'] = [
              'nik' => '',
              'nama' => '',
              'jk' => '',
              'jbtn' => '-',
              'jnj_jabatan' => '',
              'kode_kelompok' => '',
              'kode_resiko' => '',
              'kode_emergency' => '',
              'departemen' => '',
              'bidang' => '',
              'stts_wp' => '',
              'stts_kerja' => '',
              'npwp' => '0',
              'pendidikan' => '',
              'gapok' => '0',
              'tmp_lahir' => '',
              'tgl_lahir' => '',
              'alamat' => '',
              'kota' => '',
              'mulai_kerja' => date('Y-m-d'),
              'ms_kerja' => '',
              'indexins' => '',
              'bpd' => '',
              'rekening' => '0',
              'stts_aktif' => '',
              'wajibmasuk' => '0',
              'pengurang' => '0',
              'indek' => '0',
              'mulai_kontrak' => date('Y-m-d'),
              'cuti_diambil' => '0',
              'dankes' => '0',
              'photo' => '',
              'no_ktp' => '0',
              'qrCode' => ''
            ];
        }

        $this->assign['title'] = 'Tambah Pegawai';
        $this->assign['jk'] = ['Pria','Wanita'];
        $this->assign['ms_kerja'] = ['<1','PT','FT>1'];
        $this->assign['stts_aktif'] = ['AKTIF','CUTI','KELUAR','TENAGA LUAR'];
        $this->assign['jnj_jabatan'] = $this->db('jnj_jabatan')->toArray();
        $this->assign['kelompok_jabatan'] = $this->db('kelompok_jabatan')->toArray();
        $this->assign['resiko_kerja'] = $this->db('resiko_kerja')->toArray();
        $this->assign['departemen'] = $this->db('departemen')->toArray();
        $this->assign['bidang'] = $this->db('bidang')->toArray();
        $this->assign['stts_wp'] = $this->db('stts_wp')->toArray();
        $this->assign['stts_kerja'] = $this->db('stts_kerja')->toArray();
        $this->assign['pendidikan'] = $this->db('pendidikan')->toArray();
        $this->assign['bank'] = $this->db('bank')->toArray();
        $this->assign['emergency_index'] = $this->db('emergency_index')->toArray();

        $this->assign['fotoURL'] = url(MODULES.'/kepegawaian/img/default.png');

        return $this->draw('form.html', ['pegawai' => htmlspecialchars_array($this->assign)]);
    }

    public function getEdit($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('pegawai')->oneArray($id);
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['title'] = 'Edit Pegawai';

            $this->assign['jk'] = ['Pria','Wanita'];
            $this->assign['ms_kerja'] = ['<1','PT','FT>1'];
            $this->assign['stts_aktif'] = ['AKTIF','CUTI','KELUAR','TENAGA LUAR'];
            $this->assign['jnj_jabatan'] = $this->db('jnj_jabatan')->toArray();
            $this->assign['kelompok_jabatan'] = $this->db('kelompok_jabatan')->toArray();
            $this->assign['resiko_kerja'] = $this->db('resiko_kerja')->toArray();
            $this->assign['departemen'] = $this->db('departemen')->toArray();
            $this->assign['bidang'] = $this->db('bidang')->toArray();
            $this->assign['stts_wp'] = $this->db('stts_wp')->toArray();
            $this->assign['stts_kerja'] = $this->db('stts_kerja')->toArray();
            $this->assign['pendidikan'] = $this->db('pendidikan')->toArray();
            $this->assign['bank'] = $this->db('bank')->toArray();
            $this->assign['emergency_index'] = $this->db('emergency_index')->toArray();

            $this->assign['fotoURL'] = WEBAPPS_URL.'/penggajian/'.$row['photo'];

            return $this->draw('form.html', ['pegawai' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'kepegawaian', 'index']));
        }
    }

    public function getView($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('pegawai')->oneArray($id);

        if (!empty($row)) {
            $this->assign['pegawai'] = $row;
            $this->assign['petugas'] = $this->db('petugas')->where('nip',$row['nik'])->oneArray();
            $this->assign['stts_wp'] = $this->db('stts_wp')->where('stts',$row['stts_wp'])->oneArray();
            $this->assign['manageURL'] = url([ADMIN, 'kepegawaian', 'index']);

            $this->assign['fotoURL'] = url(MODULES.'/kepegawaian/img/default.png');
            if(!empty($row['photo'])) {
              $this->assign['fotoURL'] = WEBAPPS_URL.'/penggajian/'.$row['photo'];
            }

            return $this->draw('view.html', ['kepegawaian' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'kepegawaian', 'index']));
        }
    }

    private function _namaBulan()
    {
        return [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
    }

    /**
     * Ambil id pegawai, bulan, tahun dari request. Non-admin hanya boleh
     * melihat laporannya sendiri.
     */
    private function _laporanFromRequest()
    {
        $bulan = isset($_GET['b']) ? (int) $_GET['b'] : (int) date('n');
        $bulan = max(1, min(12, $bulan));
        $tahun = isset($_GET['y']) ? (int) $_GET['y'] : (int) date('Y');
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = (int) date('Y');
        }
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $detail = isset($_GET['detail']) ? (string) $_GET['detail'] : '1';
        $detail = ($detail === '0') ? '0' : '1';

        if ($this->core->getUserInfo('role') != 'admin') {
            // Non-admin hanya boleh melihat laporan sendiri, apa pun ?id= yang dikirim.
            $id = 0;
            $own = $this->db('pegawai')->where('nik', $this->core->getUserInfo('username', null, true))->oneArray();
            if (!empty($own)) {
                $id = (int) $own['id'];
            }
        }

        return [$id, $bulan, $tahun, $detail];
    }

    /**
     * Data laporan bulanan pegawai: pelayanan dokter & tindakan pemeriksaan pasien.
     */
    private function _buildLaporanPegawai($id, $bulan, $tahun, $detail = '1')
    {
        $pegawai = $this->db('pegawai')->where('id', $id)->oneArray();
        if (empty($pegawai)) {
            return null;
        }

        $nip = (string) $pegawai['nik'];
        $mulai = sprintf('%04d-%02d-01', $tahun, $bulan);
        $selesai = date('Y-m-t', strtotime($mulai));
        $namaBulan = $this->_namaBulan();

        $unit = '-';
        if (!empty($pegawai['departemen']) && $pegawai['departemen'] !== '-') {
            $departemen = $this->db('departemen')->where('dep_id', $pegawai['departemen'])->oneArray();
            if (!empty($departemen['nama'])) {
                $unit = $departemen['nama'];
            }
        }
        if ($unit === '-' && !empty($pegawai['bidang']) && $pegawai['bidang'] !== '-') {
            $unit = $pegawai['bidang'];
        }

        $laporan = [
            'id' => (int) $pegawai['id'],
            'nip' => $nip,
            'nama' => (string) $pegawai['nama'],
            'jabatan' => (!empty($pegawai['jbtn']) && $pegawai['jbtn'] !== '-') ? $pegawai['jbtn'] : '-',
            'unit' => $unit,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'periode' => $namaBulan[$bulan] . ' ' . $tahun,
            'periode_kode' => sprintf('%02d-%04d', $bulan, $tahun),
            'mulai' => $mulai,
            'selesai' => $selesai,
            'dicetak' => date('d') . ' ' . $namaBulan[(int) date('n')] . ' ' . date('Y'),
            'is_dokter' => '0',
            'kunjungan' => 0,
            'pasien_dokter' => 0,
            'hari_pelayanan' => 0,
            'poli' => [],
            'operasi' => [],
            'operasi_total' => 0,
            'ralan_jumlah' => 0,
            'ralan_pasien' => 0,
            'ranap_jumlah' => 0,
            'ranap_pasien' => 0,
            'unit_ralan' => [],
            'harian' => [],
            'detail' => $detail,
            'pasien_dokter_list' => [],
            'pasien_ralan_list' => [],
            'pasien_ranap_list' => [],
            'sec_pelayanan' => '',
            'sec_operasi' => '',
            'sec_pemeriksaan' => '',
            'sec_harian' => '',
            'ada_data' => '0',
        ];

        // --- Pelayanan dokter: kunjungan pasien (reg_periksa) ---
        $dokter = $this->db('dokter')->where('kd_dokter', $nip)->oneArray();
        if (!empty($dokter)) {
            $laporan['is_dokter'] = '1';

            $total = $this->db('reg_periksa')
                ->select([
                    'kunjungan' => 'COUNT(*)',
                    'pasien' => 'COUNT(DISTINCT no_rkm_medis)',
                    'hari' => 'COUNT(DISTINCT tgl_registrasi)',
                ])
                ->where('kd_dokter', $nip)
                ->where('tgl_registrasi', '>=', $mulai)
                ->where('tgl_registrasi', '<=', $selesai)
                ->where('stts', '!=', 'Batal')
                ->oneArray();
            $laporan['kunjungan'] = isset($total['kunjungan']) ? (int) $total['kunjungan'] : 0;
            $laporan['pasien_dokter'] = isset($total['pasien']) ? (int) $total['pasien'] : 0;
            $laporan['hari_pelayanan'] = isset($total['hari']) ? (int) $total['hari'] : 0;

            $poli = $this->db('reg_periksa')
                ->select([
                    'nm_poli' => 'poliklinik.nm_poli',
                    'kunjungan' => 'COUNT(*)',
                    'pasien' => 'COUNT(DISTINCT reg_periksa.no_rkm_medis)',
                ])
                ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                ->where('reg_periksa.kd_dokter', $nip)
                ->where('reg_periksa.tgl_registrasi', '>=', $mulai)
                ->where('reg_periksa.tgl_registrasi', '<=', $selesai)
                ->where('reg_periksa.stts', '!=', 'Batal')
                ->group('reg_periksa.kd_poli')
                ->toArray();
            usort($poli, function ($a, $b) {
                return (int) $b['kunjungan'] <=> (int) $a['kunjungan'];
            });
            foreach ($poli as $i => $row) {
                $laporan['poli'][] = [
                    'no' => $i + 1,
                    'nm_poli' => (string) $row['nm_poli'],
                    'kunjungan' => (int) $row['kunjungan'],
                    'pasien' => (int) $row['pasien'],
                ];
            }

        }

        // Operasi: satu baris = satu tindakan, dihitung per peran.
        // Tidak dibatasi dokter: perawat juga bisa menjadi asisten operator.
        $operasi = $this->db('operasi')
            ->select([
                'operator1', 'operator2', 'operator3',
                'asisten_operator1', 'asisten_operator2', 'asisten_operator3',
                'dokter_anestesi', 'dokter_anak', 'dokter_umum',
            ])
            ->where('tgl_operasi', '>=', $mulai . ' 00:00:00')
            ->where('tgl_operasi', '<=', $selesai . ' 23:59:59')
            ->where(function ($q) use ($nip) {
                $q->where('operator1', $nip)->orWhere('operator2', $nip)->orWhere('operator3', $nip)
                    ->orWhere('asisten_operator1', $nip)->orWhere('asisten_operator2', $nip)->orWhere('asisten_operator3', $nip)
                    ->orWhere('dokter_anestesi', $nip)->orWhere('dokter_anak', $nip)->orWhere('dokter_umum', $nip);
            })
            ->toArray();
        $peran = ['operator' => 0, 'asisten' => 0, 'anestesi' => 0, 'anak' => 0, 'umum' => 0];
        foreach ($operasi as $op) {
            if (in_array($nip, [$op['operator1'], $op['operator2'], $op['operator3']], true)) {
                $peran['operator']++;
            }
            if (in_array($nip, [$op['asisten_operator1'], $op['asisten_operator2'], $op['asisten_operator3']], true)) {
                $peran['asisten']++;
            }
            if ($op['dokter_anestesi'] === $nip) {
                $peran['anestesi']++;
            }
            if ($op['dokter_anak'] === $nip) {
                $peran['anak']++;
            }
            if ($op['dokter_umum'] === $nip) {
                $peran['umum']++;
            }
        }
        $labelPeran = [
            'operator' => 'Operator',
            'asisten' => 'Asisten Operator',
            'anestesi' => 'Dokter Anestesi',
            'anak' => 'Dokter Anak',
            'umum' => 'Dokter Umum',
        ];
        foreach ($labelPeran as $key => $label) {
            if ($peran[$key] > 0) {
                $laporan['operasi'][] = ['label' => $label, 'jumlah' => $peran[$key]];
            }
        }
        $laporan['operasi_total'] = count($operasi);

        // --- Tindakan pemeriksaan pasien (perawat/petugas/dokter) ---
        $ralan = $this->db('pemeriksaan_ralan')
            ->select(['jumlah' => 'COUNT(*)', 'pasien' => 'COUNT(DISTINCT no_rawat)'])
            ->where('nip', $nip)
            ->where('tgl_perawatan', '>=', $mulai)
            ->where('tgl_perawatan', '<=', $selesai)
            ->isNull('deleted_at')
            ->oneArray();
        $ranap = $this->db('pemeriksaan_ranap')
            ->select(['jumlah' => 'COUNT(*)', 'pasien' => 'COUNT(DISTINCT no_rawat)'])
            ->where('nip', $nip)
            ->where('tgl_perawatan', '>=', $mulai)
            ->where('tgl_perawatan', '<=', $selesai)
            ->isNull('deleted_at')
            ->oneArray();
        $laporan['ralan_jumlah'] = isset($ralan['jumlah']) ? (int) $ralan['jumlah'] : 0;
        $laporan['ralan_pasien'] = isset($ralan['pasien']) ? (int) $ralan['pasien'] : 0;
        $laporan['ranap_jumlah'] = isset($ranap['jumlah']) ? (int) $ranap['jumlah'] : 0;
        $laporan['ranap_pasien'] = isset($ranap['pasien']) ? (int) $ranap['pasien'] : 0;

        $unitRalan = $this->db('pemeriksaan_ralan')
            ->select([
                'unit' => 'poliklinik.nm_poli',
                'jumlah' => 'COUNT(*)',
                'pasien' => 'COUNT(DISTINCT pemeriksaan_ralan.no_rawat)',
            ])
            ->join('reg_periksa', 'reg_periksa.no_rawat = pemeriksaan_ralan.no_rawat')
            ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
            ->where('pemeriksaan_ralan.nip', $nip)
            ->where('pemeriksaan_ralan.tgl_perawatan', '>=', $mulai)
            ->where('pemeriksaan_ralan.tgl_perawatan', '<=', $selesai)
            ->isNull('pemeriksaan_ralan.deleted_at')
            ->group('reg_periksa.kd_poli')
            ->toArray();
        usort($unitRalan, function ($a, $b) {
            return (int) $b['jumlah'] <=> (int) $a['jumlah'];
        });
        foreach ($unitRalan as $i => $row) {
            $laporan['unit_ralan'][] = [
                'no' => $i + 1,
                'unit' => (string) $row['unit'],
                'jumlah' => (int) $row['jumlah'],
                'pasien' => (int) $row['pasien'],
            ];
        }

        // Rekap harian: hanya tanggal yang ada kegiatan.
        $harian = [];
        $ralanHarian = $this->db('pemeriksaan_ralan')
            ->select(['tgl' => 'tgl_perawatan', 'jumlah' => 'COUNT(*)'])
            ->where('nip', $nip)
            ->where('tgl_perawatan', '>=', $mulai)
            ->where('tgl_perawatan', '<=', $selesai)
            ->isNull('deleted_at')
            ->group('tgl_perawatan')
            ->toArray();
        foreach ($ralanHarian as $row) {
            $harian[$row['tgl']]['ralan'] = (int) $row['jumlah'];
        }
        $ranapHarian = $this->db('pemeriksaan_ranap')
            ->select(['tgl' => 'tgl_perawatan', 'jumlah' => 'COUNT(*)'])
            ->where('nip', $nip)
            ->where('tgl_perawatan', '>=', $mulai)
            ->where('tgl_perawatan', '<=', $selesai)
            ->isNull('deleted_at')
            ->group('tgl_perawatan')
            ->toArray();
        foreach ($ranapHarian as $row) {
            $harian[$row['tgl']]['ranap'] = (int) $row['jumlah'];
        }
        if ($laporan['is_dokter'] === '1') {
            $dokterHarian = $this->db('reg_periksa')
                ->select(['tgl' => 'tgl_registrasi', 'jumlah' => 'COUNT(*)'])
                ->where('kd_dokter', $nip)
                ->where('tgl_registrasi', '>=', $mulai)
                ->where('tgl_registrasi', '<=', $selesai)
                ->where('stts', '!=', 'Batal')
                ->group('tgl_registrasi')
                ->toArray();
            foreach ($dokterHarian as $row) {
                $harian[$row['tgl']]['kunjungan'] = (int) $row['jumlah'];
            }
        }
        ksort($harian);
        foreach ($harian as $tgl => $row) {
            $ralanN = isset($row['ralan']) ? $row['ralan'] : 0;
            $ranapN = isset($row['ranap']) ? $row['ranap'] : 0;
            $kunjN = isset($row['kunjungan']) ? $row['kunjungan'] : 0;
            $laporan['harian'][] = [
                'tgl' => date('d/m/Y', strtotime($tgl)),
                'kunjungan' => $kunjN,
                'ralan' => $ralanN,
                'ranap' => $ranapN,
                'total' => $kunjN + $ralanN + $ranapN,
            ];
        }

        // Daftar pasien rinci (opsional, untuk bukti dukung).
        if ($detail === '1' && $laporan['is_dokter'] === '1') {
            $list = $this->db('reg_periksa')
                ->select([
                    'no_rawat' => 'reg_periksa.no_rawat',
                    'tgl' => 'reg_periksa.tgl_registrasi',
                    'no_rkm_medis' => 'reg_periksa.no_rkm_medis',
                    'nama' => 'pasien.nm_pasien',
                    'unit' => 'poliklinik.nm_poli',
                ])
                ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                ->where('reg_periksa.kd_dokter', $nip)
                ->where('reg_periksa.tgl_registrasi', '>=', $mulai)
                ->where('reg_periksa.tgl_registrasi', '<=', $selesai)
                ->where('reg_periksa.stts', '!=', 'Batal')
                ->toArray();
            usort($list, function ($a, $b) {
                return strcmp((string) $a['tgl'], (string) $b['tgl']);
            });
            foreach ($list as $i => $row) {
                $laporan['pasien_dokter_list'][] = [
                    'no' => $i + 1,
                    'no_rawat' => (string) $row['no_rawat'],
                    'tgl' => date('d/m/Y', strtotime($row['tgl'])),
                    'no_rkm_medis' => (string) $row['no_rkm_medis'],
                    'nama' => (string) $row['nama'],
                    'unit' => (string) $row['unit'],
                ];
            }
        }

        if ($detail === '1' && $laporan['ralan_jumlah'] > 0) {
            $list = $this->db('pemeriksaan_ralan')
                ->select([
                    'no_rawat' => 'pemeriksaan_ralan.no_rawat',
                    'kd_dokter' => 'MAX(reg_periksa.kd_dokter)',
                    'tgl_awal' => 'MIN(pemeriksaan_ralan.tgl_perawatan)',
                    'tgl_akhir' => 'MAX(pemeriksaan_ralan.tgl_perawatan)',
                    'no_rkm_medis' => 'MAX(pasien.no_rkm_medis)',
                    'nama' => 'MAX(pasien.nm_pasien)',
                    'unit' => 'MAX(poliklinik.nm_poli)',
                    'jumlah' => 'COUNT(*)',
                ])
                ->join('reg_periksa', 'reg_periksa.no_rawat = pemeriksaan_ralan.no_rawat')
                ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                ->where('pemeriksaan_ralan.nip', $nip)
                ->where('pemeriksaan_ralan.tgl_perawatan', '>=', $mulai)
                ->where('pemeriksaan_ralan.tgl_perawatan', '<=', $selesai)
                ->isNull('pemeriksaan_ralan.deleted_at')
                ->group('pemeriksaan_ralan.no_rawat')
                ->toArray();
            usort($list, function ($a, $b) {
                return strcmp((string) $a['tgl_awal'], (string) $b['tgl_awal']);
            });
            foreach ($list as $i => $row) {
                $tgl = date('d/m/Y', strtotime($row['tgl_awal']));
                if ($row['tgl_akhir'] !== $row['tgl_awal']) {
                    $tgl .= ' s/d ' . date('d/m/Y', strtotime($row['tgl_akhir']));
                }
                $laporan['pasien_ralan_list'][] = [
                    'no' => $i + 1,
                    'no_rawat' => (string) $row['no_rawat'],
                    'kd_dokter' => (string) $row['kd_dokter'],
                    'tgl' => $tgl,
                    'no_rkm_medis' => (string) $row['no_rkm_medis'],
                    'nama' => (string) $row['nama'],
                    'unit' => (string) $row['unit'],
                    'jumlah' => (int) $row['jumlah'],
                ];
            }
        }

        if ($detail === '1' && $laporan['ranap_jumlah'] > 0) {
            $list = $this->db('pemeriksaan_ranap')
                ->select([
                    'no_rawat' => 'pemeriksaan_ranap.no_rawat',
                    'kd_dokter' => 'MAX(reg_periksa.kd_dokter)',
                    'tgl_awal' => 'MIN(pemeriksaan_ranap.tgl_perawatan)',
                    'tgl_akhir' => 'MAX(pemeriksaan_ranap.tgl_perawatan)',
                    'no_rkm_medis' => 'MAX(pasien.no_rkm_medis)',
                    'nama' => 'MAX(pasien.nm_pasien)',
                    'jumlah' => 'COUNT(*)',
                ])
                ->join('reg_periksa', 'reg_periksa.no_rawat = pemeriksaan_ranap.no_rawat')
                ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                ->where('pemeriksaan_ranap.nip', $nip)
                ->where('pemeriksaan_ranap.tgl_perawatan', '>=', $mulai)
                ->where('pemeriksaan_ranap.tgl_perawatan', '<=', $selesai)
                ->isNull('pemeriksaan_ranap.deleted_at')
                ->group('pemeriksaan_ranap.no_rawat')
                ->toArray();
            usort($list, function ($a, $b) {
                return strcmp((string) $a['tgl_awal'], (string) $b['tgl_awal']);
            });
            foreach ($list as $i => $row) {
                $tgl = date('d/m/Y', strtotime($row['tgl_awal']));
                if ($row['tgl_akhir'] !== $row['tgl_awal']) {
                    $tgl .= ' s/d ' . date('d/m/Y', strtotime($row['tgl_akhir']));
                }
                $laporan['pasien_ranap_list'][] = [
                    'no' => $i + 1,
                    'no_rawat' => (string) $row['no_rawat'],
                    'kd_dokter' => (string) $row['kd_dokter'],
                    'tgl' => $tgl,
                    'no_rkm_medis' => (string) $row['no_rkm_medis'],
                    'nama' => (string) $row['nama'],
                    'jumlah' => (int) $row['jumlah'],
                ];
            }
        }

        // Lengkapi daftar pasien dengan nama dokter dan petugas yang menangani.
        if ($detail === '1' && (!empty($laporan['pasien_dokter_list']) || !empty($laporan['pasien_ralan_list']) || !empty($laporan['pasien_ranap_list']))) {
            $noRawatSet = [];
            foreach (['pasien_dokter_list', 'pasien_ralan_list', 'pasien_ranap_list'] as $listKey) {
                foreach ($laporan[$listKey] as $row) {
                    $noRawatSet[$row['no_rawat']] = true;
                }
            }
            $noRawatList = array_keys($noRawatSet);

            // Pasangan no_rawat -> NIP petugas yang menginput pemeriksaan.
            $petugasPerRawat = [];
            foreach (['pemeriksaan_ralan', 'pemeriksaan_ranap'] as $tbl) {
                $rows = $this->db($tbl)
                    ->select(['no_rawat' => $tbl . '.no_rawat', 'nip' => $tbl . '.nip'])
                    ->isNull($tbl . '.deleted_at')
                    ->where($tbl . '.no_rawat', $noRawatList)
                    ->toArray();
                foreach ($rows as $row) {
                    $petugasPerRawat[$row['no_rawat']][$row['nip']] = true;
                }
            }

            // Nama petugas: utamakan tabel pegawai, lengkapi dari tabel petugas.
            $nipSet = [];
            foreach ($petugasPerRawat as $nips) {
                foreach (array_keys($nips) as $n) {
                    $nipSet[$n] = true;
                }
            }
            $namaPetugas = [];
            if (!empty($nipSet)) {
                foreach ($this->db('pegawai')->where('nik', array_keys($nipSet))->toArray() as $p) {
                    $namaPetugas[$p['nik']] = $p['nama'];
                }
                $missing = array_values(array_diff(array_keys($nipSet), array_keys($namaPetugas)));
                if (!empty($missing)) {
                    foreach ($this->db('petugas')->where('nip', $missing)->toArray() as $p) {
                        $namaPetugas[$p['nip']] = $p['nama'];
                    }
                }
            }

            // Label petugas per kunjungan, tanpa subjek laporan dan tanpa dokter
            // yang sudah tampil di kolom Dokter.
            $labelPetugas = function ($noRawat, array $exclude) use ($petugasPerRawat, $namaPetugas) {
                $names = [];
                if (isset($petugasPerRawat[$noRawat])) {
                    foreach (array_keys($petugasPerRawat[$noRawat]) as $n) {
                        $n = (string) $n;
                        if (in_array($n, $exclude, true)) {
                            continue;
                        }
                        $names[] = isset($namaPetugas[$n]) ? $namaPetugas[$n] : $n;
                    }
                }
                $names = array_values(array_unique($names));
                sort($names);
                return !empty($names) ? implode('; ', $names) : '-';
            };

            // Nama dokter untuk daftar tindakan.
            $kdDokterSet = [];
            foreach (['pasien_ralan_list', 'pasien_ranap_list'] as $listKey) {
                foreach ($laporan[$listKey] as $row) {
                    if (!empty($row['kd_dokter'])) {
                        $kdDokterSet[$row['kd_dokter']] = true;
                    }
                }
            }
            $namaDokter = [];
            if (!empty($kdDokterSet)) {
                foreach ($this->db('dokter')->where('kd_dokter', array_keys($kdDokterSet))->toArray() as $d) {
                    $namaDokter[$d['kd_dokter']] = $d['nm_dokter'];
                }
            }

            foreach ($laporan['pasien_dokter_list'] as $i => $row) {
                $laporan['pasien_dokter_list'][$i]['petugas'] = $labelPetugas($row['no_rawat'], [$nip]);
            }
            foreach (['pasien_ralan_list', 'pasien_ranap_list'] as $listKey) {
                foreach ($laporan[$listKey] as $i => $row) {
                    $laporan[$listKey][$i]['dokter'] = isset($namaDokter[$row['kd_dokter']])
                        ? $namaDokter[$row['kd_dokter']]
                        : (!empty($row['kd_dokter']) ? (string) $row['kd_dokter'] : '-');
                    $laporan[$listKey][$i]['petugas'] = $labelPetugas($row['no_rawat'], [$nip, (string) $row['kd_dokter']]);
                }
            }
        }

        // Huruf bagian disusun otomatis agar tidak ada bagian kosong yang bolong.
        $sec = 0;
        if ($laporan['is_dokter'] === '1') {
            $laporan['sec_pelayanan'] = chr(65 + $sec++);
        }
        if (!empty($laporan['operasi'])) {
            $laporan['sec_operasi'] = chr(65 + $sec++);
        }
        if ($laporan['ralan_jumlah'] > 0 || $laporan['ranap_jumlah'] > 0) {
            $laporan['sec_pemeriksaan'] = chr(65 + $sec++);
        }
        if (!empty($laporan['harian'])) {
            $laporan['sec_harian'] = chr(65 + $sec++);
        }

        $laporan['ada_data'] = ($laporan['kunjungan'] > 0 || $laporan['ralan_jumlah'] > 0 || $laporan['ranap_jumlah'] > 0 || $laporan['operasi_total'] > 0) ? '1' : '0';

        return $laporan;
    }

    public function getLaporan()
    {
        $this->_addHeaderFiles();
        list($id, $bulan, $tahun, $detail) = $this->_laporanFromRequest();

        $bulanOptions = [];
        foreach ($this->_namaBulan() as $n => $nama) {
            $bulanOptions[] = ['value' => $n, 'label' => $nama, 'selected' => ($n === $bulan) ? '1' : '0'];
        }
        $tahunOptions = [];
        for ($y = (int) date('Y'); $y >= (int) date('Y') - 10; $y--) {
            $tahunOptions[] = ['value' => $y, 'label' => $y, 'selected' => ($y === $tahun) ? '1' : '0'];
        }

        return $this->draw('laporan.pegawai.html', [
            'laporan' => $id > 0 ? $this->_buildLaporanPegawai($id, $bulan, $tahun, $detail) : null,
            'pegawai_list' => htmlspecialchars_array($this->db('pegawai')->toArray()),
            'bulan_options' => $bulanOptions,
            'tahun_options' => $tahunOptions,
            'id_sel' => $id,
            'detail_sel' => $detail,
            'show_all' => (isset($_GET['show']) && $_GET['show'] === 'all') ? '1' : '0',
            'is_admin' => ($this->core->getUserInfo('role') == 'admin') ? '1' : '0',
            'laporan_url' => url([ADMIN, 'kepegawaian', 'laporan']),
        ]);
    }

    public function getCetakLaporan()
    {
        list($id, $bulan, $tahun, $detail) = $this->_laporanFromRequest();
        $laporan = $id > 0 ? $this->_buildLaporanPegawai($id, $bulan, $tahun, $detail) : null;
        if (empty($laporan)) {
            redirect(url([ADMIN, 'kepegawaian', 'laporan']));
        }

        $html = $this->draw('cetak.laporan.pegawai.html', ['laporan' => $laporan]);

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
        ]);
        $mpdf->SetHTMLHeader($this->core->setPrintHeader());
        $mpdf->SetHTMLFooter($this->core->setPrintFooter());
        $mpdf->WriteHTML($this->core->setPrintCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
        $mpdf->Output('Laporan_Bulanan_' . preg_replace('/[^A-Za-z0-9]+/', '_', $laporan['nama']) . '_' . $laporan['periode_kode'] . '.pdf', 'I');
        exit;
    }

    public function getWordLaporan()
    {
        list($id, $bulan, $tahun, $detail) = $this->_laporanFromRequest();
        $laporan = $id > 0 ? $this->_buildLaporanPegawai($id, $bulan, $tahun, $detail) : null;
        if (empty($laporan)) {
            redirect(url([ADMIN, 'kepegawaian', 'laporan']));
        }

        require_once __DIR__ . '/src/WordReport.php';
        $doc = new \Plugins\Kepegawaian\Src\WordReport();
        $doc->heading('LAPORAN BULANAN PELAKSANAAN TUGAS', 14);
        $doc->paragraph('Periode: ' . $laporan['periode'], ['align' => 'center', 'size' => 11, 'after' => 200]);
        $doc->table([
            ['Nama', $laporan['nama']],
            ['NIP', $laporan['nip']],
            ['Jabatan', $laporan['jabatan']],
            ['Unit', $laporan['unit']],
        ], [22, 78], false, false);

        if ($laporan['is_dokter'] === '1') {
            $doc->heading($laporan['sec_pelayanan'] . '. PELAYANAN MEDIS', 11, 'left');
            $doc->paragraph('Total kunjungan pasien: ' . $laporan['kunjungan'] . ' kunjungan, ' . $laporan['pasien_dokter'] . ' pasien, pada ' . $laporan['hari_pelayanan'] . ' hari pelayanan.', ['size' => 10]);
            if (!empty($laporan['poli'])) {
                $rows = [['No', 'Poliklinik', 'Kunjungan', 'Pasien']];
                foreach ($laporan['poli'] as $row) {
                    $rows[] = [$row['no'], $row['nm_poli'], $row['kunjungan'], $row['pasien']];
                }
                $doc->table($rows, [8, 52, 20, 20], true);
            }
            if ($laporan['detail'] === '1' && !empty($laporan['pasien_dokter_list'])) {
                $doc->paragraph('Daftar pasien kunjungan:', ['size' => 9]);
                $rows = [['No', 'Tanggal', 'No. RM', 'Nama Pasien', 'Poliklinik', 'Perawat/Petugas']];
                foreach ($laporan['pasien_dokter_list'] as $row) {
                    $rows[] = [$row['no'], $row['tgl'], $row['no_rkm_medis'], $row['nama'], $row['unit'], $row['petugas']];
                }
                $doc->table($rows, [5, 13, 10, 30, 20, 22], true);
            }
        }

        if (!empty($laporan['operasi'])) {
            $doc->heading($laporan['sec_operasi'] . '. TINDAKAN OPERASI', 11, 'left');
            $doc->paragraph('Total ' . $laporan['operasi_total'] . ' tindakan yang melibatkan pegawai ini:', ['size' => 10]);
            $rows = [['Peran', 'Jumlah']];
            foreach ($laporan['operasi'] as $row) {
                $rows[] = [$row['label'], $row['jumlah']];
            }
            $doc->table($rows, [70, 30], true);
        }

        if ($laporan['ralan_jumlah'] > 0 || $laporan['ranap_jumlah'] > 0) {
            $doc->heading($laporan['sec_pemeriksaan'] . '. TINDAKAN PEMERIKSAAN PASIEN', 11, 'left');
            $doc->paragraph('Rawat jalan: ' . $laporan['ralan_jumlah'] . ' pemeriksaan (' . $laporan['ralan_pasien'] . ' pasien). Rawat inap: ' . $laporan['ranap_jumlah'] . ' pemeriksaan (' . $laporan['ranap_pasien'] . ' pasien).', ['size' => 10]);
            if (!empty($laporan['unit_ralan'])) {
                $rows = [['No', 'Poliklinik', 'Pemeriksaan', 'Pasien']];
                foreach ($laporan['unit_ralan'] as $row) {
                    $rows[] = [$row['no'], $row['unit'], $row['jumlah'], $row['pasien']];
                }
                $doc->table($rows, [8, 52, 20, 20], true);
            }
            if ($laporan['detail'] === '1' && !empty($laporan['pasien_ralan_list'])) {
                $doc->paragraph('Daftar pasien rawat jalan:', ['size' => 9]);
                $rows = [['No', 'Tanggal', 'No. RM', 'Nama Pasien', 'Poliklinik', 'Dokter', 'Petugas', 'Pemeriksaan']];
                foreach ($laporan['pasien_ralan_list'] as $row) {
                    $rows[] = [$row['no'], $row['tgl'], $row['no_rkm_medis'], $row['nama'], $row['unit'], $row['dokter'], $row['petugas'], $row['jumlah']];
                }
                $doc->table($rows, [4, 12, 8, 24, 16, 16, 14, 6], true);
            }
            if ($laporan['detail'] === '1' && !empty($laporan['pasien_ranap_list'])) {
                $doc->paragraph('Daftar pasien rawat inap:', ['size' => 9]);
                $rows = [['No', 'Tanggal', 'No. RM', 'Nama Pasien', 'Dokter', 'Petugas', 'Pemeriksaan']];
                foreach ($laporan['pasien_ranap_list'] as $row) {
                    $rows[] = [$row['no'], $row['tgl'], $row['no_rkm_medis'], $row['nama'], $row['dokter'], $row['petugas'], $row['jumlah']];
                }
                $doc->table($rows, [5, 13, 10, 32, 16, 16, 8], true);
            }
        }

        if (!empty($laporan['harian'])) {
            $doc->heading($laporan['sec_harian'] . '. REKAP HARIAN', 11, 'left');
            $rows = [['Tanggal', 'Kunjungan Dokter', 'Pemeriksaan Ralan', 'Pemeriksaan Ranap', 'Total']];
            foreach ($laporan['harian'] as $row) {
                $rows[] = [$row['tgl'], $row['kunjungan'], $row['ralan'], $row['ranap'], $row['total']];
            }
            $doc->table($rows, [20, 22, 22, 22, 14], true);
        }

        $doc->spacer(10);
        $doc->table([
            ['Mengetahui,', 'Dicetak: ' . $laporan['dicetak']],
            ['Kepala Unit', 'Pegawai yang bersangkutan'],
            ['', ''],
            ['', ''],
            ['(............................)', '(' . $laporan['nama'] . ')'],
            ['NIP. ............................', 'NIP. ' . $laporan['nip']],
        ], [50, 50], false, false);

        $doc->download('Laporan_Bulanan_' . preg_replace('/[^A-Za-z0-9]+/', '_', $laporan['nama']) . '_' . $laporan['periode_kode'] . '.docx');
    }

    public function postSave($id = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'kepegawaian', 'add']);
        } else {
            $location = url([ADMIN, 'kepegawaian', 'edit', $id]);
        }

        if (checkEmptyFields(['nik', 'nama'], $_POST)) {
            $this->notify('failure', 'Isian kosong');
            redirect($location, $_POST);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (($photo = isset_or($_FILES['photo']['tmp_name'], false)) || !$id) {
                $img = new \Systems\Lib\Image;

                if (empty($photo) && !$id) {
                    $photo = MODULES.'/kepegawaian/img/default.png';
                }
                if ($img->load($photo)) {
                    if ($img->getInfos('width') < $img->getInfos('height')) {
                        $img->crop(0, 0, $img->getInfos('width'), $img->getInfos('width'));
                    } else {
                        $img->crop(0, 0, $img->getInfos('height'), $img->getInfos('height'));
                    }

                    if ($img->getInfos('width') > 512) {
                        $img->resize(512, 512);
                    }

                    if ($id) {
                        $pegawai = $this->db('pegawai')->oneArray($id);
                    }

                    $_POST['photo'] = "pages/pegawai/photo/".$pegawai['nik'].".".$img->getInfos('type');
                }
            }

            if (!$id) {    // new
                if (isset($_POST['nik']) && $_POST['nik'] !== '') {
                    $existsNik = $this->db('pegawai')->where('nik', $_POST['nik'])->oneArray();
                    if (!empty($existsNik)) {
                        $this->notify('failure', 'NIP sudah ada');
                        redirect($location, $_POST);
                    }
                }

                $query = $this->db('pegawai')->save($_POST);
            } else {        // edit
                if (isset($_POST['nik']) && $_POST['nik'] !== '') {
                    $existsNik = $this->db('pegawai')->where('nik', $_POST['nik'])->where('id', '!=', $id)->oneArray();
                    if (!empty($existsNik)) {
                        $this->notify('failure', 'NIK sudah ada');
                        redirect($location, $_POST);
                    }
                }

                $query = $this->db('pegawai')->where('id', $id)->save($_POST);
            }

            if ($query) {
                if (isset($img) && $img->getInfos('width')) {
                    if (isset($pegawai)) {
                        unlink(WEBAPPS_PATH."/penggajian/".$pegawai['photo']);
                    }

                    $img->save(WEBAPPS_PATH."/penggajian/".$_POST['photo']);
                }

                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location);
        }

        redirect($location, $_POST);
    }

    public function getPrint()
    {
        $pegawai = $this->db('pegawai')->toArray();

        $html = $this->draw('cetak.pegawai.html', ['pegawai' => $pegawai]);

        /* ===============================
        * OUTPUT HTML (PREVIEW)
        * =============================== */
        echo $html;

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

        // Output PDF ke browser
        $mpdf->Output();

        exit;
    }

    public function getCSS()
    {
        header('Content-type: text/css');
        echo $this->draw(MODULES.'/kepegawaian/css/admin/kepegawaian.css');
        exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/kepegawaian/js/admin/kepegawaian.js');
        exit();
    }

    private function _addHeaderFiles()
    {
        // CSS
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));

        // JS
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'), 'footer');

        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));

        // MODULE SCRIPTS
        $this->core->addCSS(url([ADMIN, 'kepegawaian', 'css']));
        $this->core->addJS(url([ADMIN, 'kepegawaian', 'javascript']), 'footer');
    }

}
