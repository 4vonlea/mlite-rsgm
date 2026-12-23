<?php

namespace Plugins\Bridging_Hfis;

use Systems\AdminModule;
use Systems\Lib\BpjsService;

class Admin extends AdminModule
{
    protected $consid;
    protected $secretkey;
    protected $user_key;
    protected $bpjsurl;

    public function init()
    {
        $this->consid = $this->settings->get('jkn_mobile.BpjsConsID');
        $this->secretkey = $this->settings->get('jkn_mobile.BpjsSecretKey');
        $this->bpjsurl = $this->settings->get('jkn_mobile.BpjsAntrianUrl');
        $this->user_key = $this->settings->get('jkn_mobile.BpjsUserKey');
    }

    public function navigation()
    {
        return [
            'Manage' => 'manage',
            'Update HFIS' => 'updatehfis',
            'Kelola Cuti Dokter' => 'cutidokter',
            'Lihat HFIS' => 'lihathfis',
            'Jadwal SIMRS' => 'jadwaldokter',
        ];
    }

    public function getManage()
    {
        $this->_addHeaderFiles();
        $sub_modules = [
            ['name' => 'Bridging Update HFIS', 'url' => url([ADMIN, 'bridging_hfis', 'updatehfis']), 'icon' => 'calendar-check-o', 'desc' => 'Kirim / Sinkronisasi Jadwal Dokter SIMRS ke BPJS HFIS'],
            ['name' => 'Kelola Cuti Dokter', 'url' => url([ADMIN, 'bridging_hfis', 'cutidokter']), 'icon' => 'calendar-times-o', 'desc' => 'Pencatatan Cuti Dokter, Pemblokiran Pendaftaran Pasien pada Tanggal Cuti & Pemulihan Jadwal'],
            ['name' => 'Bridging Lihat HFIS', 'url' => url([ADMIN, 'bridging_hfis', 'lihathfis']), 'icon' => 'search', 'desc' => 'Tarik & Lihat Data Jadwal Dokter Resmi dari Server BPJS HFIS'],
            ['name' => 'Jadwal Dokter SIMRS', 'url' => url([ADMIN, 'bridging_hfis', 'jadwaldokter']), 'icon' => 'user-md', 'desc' => 'Kelola & Lihat Jadwal Praktek Dokter di Basis Data SIMRS'],
        ];

        $total_poli = $this->db('maping_poli_bpjs')->group('kd_poli_bpjs')->count();
        $total_dokter = $this->db('maping_dokter_dpjpvclaim')->count();
        $total_jadwal = $this->db('jadwal')->count();

        return $this->draw('manage.html', [
            'sub_modules' => htmlspecialchars_array($sub_modules),
            'consid' => $this->consid,
            'bpjsurl' => $this->bpjsurl,
            'has_secret' => !empty($this->secretkey),
            'has_userkey' => !empty($this->user_key),
            'total_poli' => $total_poli,
            'total_dokter' => $total_dokter,
            'total_jadwal' => $total_jadwal,
        ]);
    }

    public function anyPingHfis()
    {
        header('Content-Type: application/json');
        if (empty($this->consid) || empty($this->secretkey) || empty($this->bpjsurl)) {
            echo json_encode(['status' => 'error', 'code' => 500, 'message' => 'Kredensial BPJS Antrean belum lengkap di Pengaturan JKN Mobile.']);
            exit();
        }

        date_default_timezone_set('UTC');
        $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
        date_default_timezone_set($this->settings->get('settings.timezone') ?: 'Asia/Jakarta');

        // Gunakan endpoint referensi poliklinik resmi BPJS untuk health-check / ping
        $url = $this->bpjsurl . 'ref/poli';
        $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
        $json = json_decode($output, true);

        $code = $json['metadata']['code'] ?? 500;
        $message = $json['metadata']['message'] ?? ($output ?: 'Tidak ada balasan dari server BPJS');

        echo json_encode([
            'status' => ($code == '200') ? 'success' : 'error',
            'code' => $code,
            'message' => $message,
            'url' => $url,
            'consid' => $this->consid,
            'timestamp' => $tStamp
        ]);
        exit();
    }

    public function getUpdateHfis()
    {
        $this->_addHeaderFiles();
        $dokter = $this->db('maping_dokter_dpjpvclaim')->asc('nm_dokter_bpjs')->toArray();
        $poli = $this->db('maping_poli_bpjs')
            ->select(['kd_poli_bpjs', 'nm_poli_bpjs'])
            ->group('kd_poli_bpjs')
            ->asc('nm_poli_bpjs')
            ->toArray();
        return $this->draw('update.hfis.html', [
            'dokter' => htmlspecialchars_array($dokter),
            'poli' => htmlspecialchars_array($poli)
        ]);
    }

    public function anyGetJadwalHfis()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? $_GET['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? $_GET['kd_poli'] ?? '';

        if (empty($kd_dokter) || empty($kd_poli)) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter dan Poliklinik BPJS harus dipilih']);
            exit();
        }

        $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        if (!$dokterrs) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter tidak ditemukan di tabel mapping SIMRS']);
            exit();
        }

        $polirsList = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->toArray();
        $kd_poli_rs_list = array_values(array_filter(array_column($polirsList, 'kd_poli_rs')));
        if (empty($kd_poli_rs_list)) {
            $kd_poli_rs_list = [$kd_poli];
        }

        $jadwalList = $this->db('jadwal')
            ->where('kd_dokter', $dokterrs['kd_dokter'])
            ->where('kd_poli', 'IN', $kd_poli_rs_list)
            ->toArray();

        $dayMap = array_flip($this->_hariBpjsMap());
        $dayMap['MINGGU'] = 7;

        $grouped = [];
        $raw = [];
        foreach ($jadwalList as $j) {
            $hk = strtoupper(trim($j['hari_kerja']));
            $dayNum = $dayMap[$hk] ?? null;
            if ($dayNum === null) {
                continue;
            }
            $jamMulai = substr($j['jam_mulai'], 0, 5);
            $jamSelesai = substr($j['jam_selesai'], 0, 5);
            $sesi = $this->_sesiDariJam($jamMulai);
            $row = [
                'hari_kerja' => $hk,
                'day_num' => $dayNum,
                'sesi' => $sesi,
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'kuota' => intval($j['kuota'] ?? 0),
                'kd_poli' => (string) ($j['kd_poli'] ?? ''),
            ];
            $raw[] = $row;

            $k = $dayNum . '|' . $sesi;
            if (isset($grouped[$k])) {
                // Satu hari bisa punya beberapa baris jadwal; gabungkan agar tidak hilang diam-diam.
                $grouped[$k]['jam_mulai'] = min($grouped[$k]['jam_mulai'], $jamMulai);
                $grouped[$k]['jam_selesai'] = max($grouped[$k]['jam_selesai'], $jamSelesai);
                $grouped[$k]['kuota'] += $row['kuota'];
                $grouped[$k]['jumlah_baris']++;
                $grouped[$k]['digabung'] = true;
            } else {
                $grouped[$k] = $row + ['jumlah_baris' => 1, 'digabung' => false];
            }
        }

        $formatted = array_values($grouped);
        $conflicts = [];
        foreach ($formatted as $f) {
            if (!empty($f['digabung']) || (int) $f['jumlah_baris'] > 1) {
                $conflicts[] = $f;
            }
        }

        echo json_encode([
            'status' => 'success',
            'dokter' => $dokterrs,
            'count' => count($formatted),
            'jadwal' => $formatted,
            'raw' => $raw,
            'conflicts' => $conflicts
        ]);
        exit();
    }

    public function anyTarikJadwalBpjs()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? $_GET['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? $_GET['kd_poli'] ?? '';
        $simpan_ke_simrs = isset($_POST['simpan_ke_simrs']) ? (bool)$_POST['simpan_ke_simrs'] : true;

        if (empty($kd_dokter) || empty($kd_poli)) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter dan Poliklinik BPJS harus dipilih.']);
            exit();
        }

        if (empty($this->consid) || empty($this->secretkey) || empty($this->bpjsurl)) {
            echo json_encode(['status' => 'error', 'message' => 'Kredensial BPJS Antrean (ConsID / SecretKey / URL) belum diisi di Pengaturan JKN Mobile.']);
            exit();
        }

        // Cari data mapping dokter dan poli di SIMRS lokal
        $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        $polirs = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->oneArray();
        $kd_dokter_rs = $dokterrs['kd_dokter'] ?? null;
        $kd_poli_rs = $polirs['kd_poli_rs'] ?? null;

        $monday = date('Y-m-d', strtotime('monday this week'));
        $bpjs = $this->_fetchBpjsJadwalMingguan($kd_dokter, $kd_poli, $monday, false);

        $jadwalDitemukan = $bpjs['jadwal'];
        $hariHariDisimpan = [];
        $syncMessage = '';
        $cutiHariIni = $this->_cutiAktifHariIni($kd_dokter);
        if ($simpan_ke_simrs && (!$kd_dokter_rs || !$kd_poli_rs)) {
            $syncMessage = ' Mapping dokter/poli SIMRS belum lengkap; jadwal lokal tidak diubah.';
        }
        if ($simpan_ke_simrs && $cutiHariIni) {
            $syncMessage .= ' Dokter sedang cuti/berhalangan hari ini; jadwal SIMRS tidak disamakan otomatis.';
        }

        if ($bpjs['status'] !== 'success') {
            echo json_encode([
                'status' => 'error',
                'count' => 0,
                'jadwal' => [],
                'hari_gagal' => $bpjs['hari_gagal'],
                'message' => $bpjs['message'] . ' Tidak ada perubahan disimpan ke SIMRS demi keamanan.',
            ]);
            exit();
        }

        // Jangan mengosongkan jadwal SIMRS ketika BPJS tidak mengembalikan jadwal apa pun
        // (kemungkinan mapping salah atau dokter belum terdaftar di HFIS).
        if ($simpan_ke_simrs && $kd_dokter_rs && $kd_poli_rs && !$cutiHariIni && !empty($jadwalDitemukan) && empty($bpjs['hari_tidak_terbaca'])) {
            $kuotaLama = [];
            foreach ($this->db('jadwal')->where('kd_dokter', $kd_dokter_rs)->where('kd_poli', $kd_poli_rs)->toArray() as $j) {
                $n = $this->_hariKeNomorBpjs($j['hari_kerja']);
                if ($n > 0) {
                    $slotKey = $n . '|' . $this->_sesiDariJam($j['jam_mulai']);
                    $kuotaLama[$slotKey] = max((int) ($kuotaLama[$slotKey] ?? 0), (int) ($j['kuota'] ?? 0));
                }
            }
            list($syncOk, $syncErr) = $this->_syncJadwalLokalPersis($kd_dokter_rs, $kd_poli_rs, $jadwalDitemukan, $kuotaLama);
            if ($syncOk) {
                foreach ($jadwalDitemukan as $s) {
                    $hariHariDisimpan[] = $this->_hariBpjsMap()[(int) $s['hari']] ?? '';
                }
                $hariHariDisimpan = array_values(array_unique(array_filter($hariHariDisimpan)));
            } else {
                $syncMessage = ' Gagal menyimpan ke SIMRS: ' . $syncErr;
            }
        } elseif ($simpan_ke_simrs && !empty($bpjs['hari_tidak_terbaca'])) {
            $syncMessage = ' Ada hari libur/tidak terbaca di BPJS; jadwal SIMRS sengaja tidak diubah otomatis.';
        }

        echo json_encode([
            'status' => 'success',
            'count' => count($jadwalDitemukan),
            'jadwal' => $jadwalDitemukan,
            'kodesubspesialis' => $bpjs['kodesubspesialis'],
            'tersimpan_ke_simrs' => !empty($hariHariDisimpan),
            'hari_tersimpan' => $hariHariDisimpan,
            'message' => count($jadwalDitemukan) > 0
                ? ('Berhasil menarik ' . count($jadwalDitemukan) . ' jadwal praktek dokter resmi dari server BPJS HFIS' . (!empty($hariHariDisimpan) ? ' & disinkronkan ke SIMRS.' : '.') . $syncMessage)
                : 'Tidak ditemukan jadwal aktif untuk dokter ini di server BPJS HFIS pada poli yang dipilih. Jadwal SIMRS tidak diubah.'
        ]);
        exit();
    }

    /**
     * Baca jadwal resmi BPJS HFIS (read-only, tanpa menulis database) untuk
     * ditampilkan & dibandingkan otomatis dengan jadwal SIMRS di halaman Update HFIS.
     */
    public function anyGetJadwalBpjs()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? $_GET['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? $_GET['kd_poli'] ?? '';
        $refresh = !empty($_POST['refresh']) || !empty($_GET['refresh']);

        $bpjs = $this->_fetchBpjsJadwalMingguan($kd_dokter, $kd_poli, null, !$refresh);

        // Saat halaman dibuka: BPJS adalah patokan utama. Jika jadwal BPJS berhasil
        // dibaca lengkap dan berisi data, samakan database SIMRS dengan BPJS.
        // Jangan mengosongkan SIMRS ketika BPJS mengembalikan jadwal kosong.
        $syncLocal = !empty($_POST['sync_local']) || !empty($_GET['sync_local']);
        $tersimpan = false;
        $syncMessage = '';
        if ($syncLocal) {
            if ($bpjs['status'] !== 'success') {
                $syncMessage = 'Jadwal BPJS belum terbaca lengkap; database SIMRS tidak diubah.';
            } elseif (empty($bpjs['jadwal'])) {
                $syncMessage = 'BPJS tidak mengembalikan jadwal; database SIMRS sengaja TIDAK dikosongkan.';
            } elseif (!empty($bpjs['hari_tidak_terbaca'])) {
                // Ada hari libur / jam kosong di BPJS. Jangan hapus jadwal rutin
                // SIMRS hanya karena dokter libur pada satu tanggal.
                $syncMessage = 'Sebagian hari di BPJS libur/tidak terbaca; database SIMRS tidak diubah otomatis. Periksa detail per tanggal.';
            } else {
                $cutiHariIni = $this->_cutiAktifHariIni($kd_dokter);
                if ($cutiHariIni) {
                    // Template mingguan BPJS tidak mengenal tanggal cuti. Menyalin
                    // template saat dokter cuti hari ini akan "membuka kembali"
                    // jadwalnya di SIMRS padahal dokter tidak praktek.
                    $syncMessage = 'Dokter sedang cuti/berhalangan hari ini (tercatat di Kelola Cuti Dokter); '
                        . 'database SIMRS sengaja TIDAK disamakan otomatis.';
                } else {
                    $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
                    $polirs = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->oneArray();
                    if (!$dokterrs || !$polirs) {
                        $syncMessage = 'Mapping dokter/poli SIMRS belum lengkap; database SIMRS tidak diubah.';
                    } else {
                        $lokalAda = $this->db('jadwal')
                            ->where('kd_dokter', $dokterrs['kd_dokter'])
                            ->where('kd_poli', $polirs['kd_poli_rs'])
                            ->toArray();
                        if (empty($lokalAda)) {
                            // Jangan mendaftarkan/mengaktifkan dokter baru hanya karena
                            // halaman dibuka. Petugas harus menekan tombol Tarik/Samakan.
                            $syncMessage = 'Dokter belum punya jadwal di SIMRS; jadwal tidak dibuat otomatis. '
                                . 'Gunakan tombol "Tarik BPJS → Samakan SIMRS" bila memang ingin mendaftarkan.';
                        } else {
                            $kuotaLama = $this->_kuotaLamaLokal($dokterrs['kd_dokter'], $polirs['kd_poli_rs']);
                            list($syncOk, $syncErr) = $this->_syncJadwalLokalPersis(
                                $dokterrs['kd_dokter'],
                                $polirs['kd_poli_rs'],
                                $bpjs['jadwal'],
                                $kuotaLama
                            );
                            $tersimpan = $syncOk;
                            if (!$syncOk) {
                                $syncMessage = 'Gagal menyamakan database SIMRS: ' . $syncErr;
                            }
                        }
                    }
                }
            }
        }

        echo json_encode([
            'status' => $bpjs['status'],
            'message' => $bpjs['message'],
            'jadwal' => $bpjs['jadwal'],
            'hari_gagal' => $bpjs['hari_gagal'],
            'per_tanggal' => $bpjs['per_tanggal'] ?? [],
            'hari_tidak_terbaca' => $bpjs['hari_tidak_terbaca'] ?? [],
            'nama_dokter_bpjs' => $bpjs['nama_dokter_bpjs'] ?? [],
            'nama_poli_bpjs' => $bpjs['nama_poli_bpjs'] ?? [],
            'kodesubspesialis' => $bpjs['kodesubspesialis'],
            'monday' => $bpjs['monday'],
            'fetched_at' => $bpjs['fetched_at'] ?? '',
            'tersimpan_ke_simrs' => $tersimpan,
            'sync_message' => $syncMessage,
        ]);
        exit();
    }

    /**
     * Ringkasan status jadwal semua dokter yang punya jadwal SIMRS pada satu poli.
     * Hanya membaca (tidak menulis database & tidak mengirim ke BPJS) supaya
     * petugas bisa melihat dokter mana yang belum sinkron tanpa memilih satu per satu.
     */
    public function anyStatusJadwalSemua()
    {
        header('Content-Type: application/json');
        $kd_poli = trim((string) ($_POST['kd_poli'] ?? $_GET['kd_poli'] ?? ''));
        $offset = max(0, (int) ($_POST['offset'] ?? $_GET['offset'] ?? 0));
        $limit = (int) ($_POST['limit'] ?? $_GET['limit'] ?? 6);
        $limit = max(1, min(10, $limit));

        if ($kd_poli === '') {
            echo json_encode(['status' => 'error', 'message' => 'Pilih poliklinik BPJS terlebih dahulu.']);
            exit();
        }

        $polirsList = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->toArray();
        $kd_poli_rs_list = array_values(array_filter(array_column($polirsList, 'kd_poli_rs')));
        if (empty($kd_poli_rs_list)) {
            $kd_poli_rs_list = [$kd_poli];
        }

        $rows = $this->db('jadwal')->where('kd_poli', 'IN', $kd_poli_rs_list)->toArray();
        $perDokter = [];
        foreach ((array) $rows as $r) {
            $kd = (string) ($r['kd_dokter'] ?? '');
            if ($kd !== '') {
                $perDokter[$kd] = true;
            }
        }
        $daftarDokter = array_keys($perDokter);
        sort($daftarDokter);
        $total = count($daftarDokter);
        $halaman = array_slice($daftarDokter, $offset, $limit);

        $items = [];
        foreach ($halaman as $kd_dokter_rs) {
            $map = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $kd_dokter_rs)->oneArray();
            $item = [
                'kd_dokter_rs' => (string) $kd_dokter_rs,
                'kd_dokter_bpjs' => (string) ($map['kd_dokter_bpjs'] ?? ''),
                'nm_dokter' => (string) ($map['nm_dokter_bpjs'] ?? $kd_dokter_rs),
                'kd_poli_bpjs' => $kd_poli,
                'status' => 'unmapped',
                'jumlah_bpjs' => 0,
                'jumlah_simrs' => 0,
                'hari_libur' => 0,
                'slot_beda' => 0,
                'slot_kuota_lebih' => 0,
                'boleh_sync' => false,
                'cuti_hari_ini' => false,
                'alasan' => 'Dokter belum di-mapping ke kode BPJS.',
                'fetched_at' => '',
            ];

            $lokal = $this->_slotLokalDokter($kd_dokter_rs, $kd_poli_rs_list);
            $item['jumlah_simrs'] = count($lokal);

            if ($item['kd_dokter_bpjs'] === '') {
                $items[] = $item;
                continue;
            }

            $bpjs = $this->_fetchBpjsJadwalMingguan($item['kd_dokter_bpjs'], $kd_poli, null, true);
            $item['status'] = (string) ($bpjs['status'] ?? 'error');
            $item['fetched_at'] = (string) ($bpjs['fetched_at'] ?? '');
            $item['hari_libur'] = count((array) ($bpjs['hari_tidak_terbaca'] ?? []));

            $bpjsSlot = [];
            foreach ((array) ($bpjs['jadwal'] ?? []) as $b) {
                $k = (int) ($b['hari'] ?? 0) . '|' . (string) ($b['sesi'] ?? '');
                $bpjsSlot[$k] = [
                    'buka' => (string) ($b['buka'] ?? ''),
                    'tutup' => (string) ($b['tutup'] ?? ''),
                    'kuota' => (int) ($b['kuota'] ?? 0),
                ];
            }
            $item['jumlah_bpjs'] = count($bpjsSlot);

            $kunci = array_keys($lokal + $bpjsSlot);
            foreach ($kunci as $k) {
                $l = $lokal[$k] ?? null;
                $b = $bpjsSlot[$k] ?? null;
                if (!$l || !$b) {
                    $item['slot_beda']++;
                    continue;
                }
                if ($l['buka'] !== $b['buka'] || $l['tutup'] !== $b['tutup']) {
                    $item['slot_beda']++;
                }
                if ((int) $l['kuota'] !== (int) $b['kuota']) {
                    $item['slot_beda']++;
                }
                if ((int) $l['kuota'] > (int) $b['kuota']) {
                    $item['slot_kuota_lebih']++;
                }
            }

            if ($item['status'] !== 'success') {
                $item['alasan'] = 'Jadwal BPJS belum terbaca lengkap: ' . (string) ($bpjs['message'] ?? '');
            } elseif ($item['jumlah_bpjs'] === 0) {
                $item['alasan'] = 'BPJS tidak mengembalikan jadwal; SIMRS tidak akan dikosongkan.';
            } elseif ($item['hari_libur'] > 0) {
                $item['alasan'] = 'Ada hari libur/tidak terbaca; sinkronisasi otomatis ditahan.';
            } elseif ($this->_cutiAktifHariIni($item['kd_dokter_bpjs'])) {
                $item['cuti_hari_ini'] = true;
                $item['alasan'] = 'Dokter cuti/berhalangan hari ini; ditahan agar jadwal tidak terbuka otomatis.';
            } else {
                $item['boleh_sync'] = true;
                $item['alasan'] = $item['slot_beda'] > 0
                    ? 'Aman disamakan dengan BPJS.'
                    : 'Sudah sama dengan BPJS.';
            }

            $items[] = $item;
        }

        echo json_encode([
            'status' => 'success',
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
            'has_more' => ($offset + $limit) < $total,
            'items' => $items,
        ]);
        exit();
    }

    /**
     * Slot jadwal lokal per hari|sesi untuk satu dokter pada daftar poli SIMRS.
     * Kuota dijumlahkan agar konsisten dengan perhitungan KuotaDokterService
     * (SUM kuota seluruh baris jadwal pada hari tersebut).
     */
    private function _slotLokalDokter($kd_dokter_rs, array $kd_poli_rs_list)
    {
        $hasil = [];
        foreach ($this->db('jadwal')->where('kd_dokter', $kd_dokter_rs)->where('kd_poli', 'IN', $kd_poli_rs_list)->toArray() as $j) {
            $n = $this->_hariKeNomorBpjs($j['hari_kerja']);
            if ($n < 1) {
                continue;
            }
            $buka = substr((string) ($j['jam_mulai'] ?? ''), 0, 5);
            $tutup = substr((string) ($j['jam_selesai'] ?? ''), 0, 5);
            if (!preg_match('/^\d{2}:\d{2}$/', $buka)) {
                continue;
            }
            $sesi = $this->_sesiDariJam($buka);
            $k = $n . '|' . $sesi;
            if (!isset($hasil[$k])) {
                $hasil[$k] = ['hari' => $n, 'sesi' => $sesi, 'buka' => $buka, 'tutup' => $tutup, 'kuota' => 0];
            }
            $hasil[$k]['buka'] = min($hasil[$k]['buka'], $buka);
            if (preg_match('/^\d{2}:\d{2}$/', $tutup)) {
                $hasil[$k]['tutup'] = max($hasil[$k]['tutup'], $tutup);
            }
            $hasil[$k]['kuota'] += (int) ($j['kuota'] ?? 0);
        }
        ksort($hasil);
        return $hasil;
    }

    /**
     * Apakah dokter sedang cuti/berhalangan pada HARI INI berdasarkan catatan
     * menu Kelola Cuti Dokter. Dipakai sebagai pengaman: selama dokter cuti
     * hari ini (tanpa dokter pengganti), jadwal rutin SIMRS tidak boleh
     * disamakan otomatis dengan template mingguan BPJS, karena template itu
     * tidak mengenal tanggal cuti.
     */
    private function _cutiAktifHariIni($kd_dokter_bpjs)
    {
        $kd_dokter_bpjs = trim((string) $kd_dokter_bpjs);
        if ($kd_dokter_bpjs === '') {
            return null;
        }
        try {
            $row = $this->db('mlite_bridging_hfis_cuti')
                ->where('kd_dokter_bpjs', $kd_dokter_bpjs)
                ->where('status', 'aktif')
                ->where('tgl_mulai', '<=', date('Y-m-d'))
                ->where('tgl_selesai', '>=', date('Y-m-d'))
                ->where('ada_pengganti', '0')
                ->desc('id')
                ->oneArray();
            return $row ?: null;
        } catch (\Throwable $e) {
            // Tabel cuti belum pernah dibuat (menu cuti belum dibuka).
            return null;
        }
    }

    /**
     * Nama pasien ringkas dengan cache per request (untuk pratinjau booking).
     */
    private function _namaPasien($noRm)
    {
        static $cache = [];
        $noRm = trim((string) $noRm);
        if ($noRm === '') {
            return '';
        }
        if (!array_key_exists($noRm, $cache)) {
            $row = $this->db('pasien')->where('no_rkm_medis', $noRm)->oneArray();
            $cache[$noRm] = $row ? (string) $row['nm_pasien'] : '';
        }
        return $cache[$noRm];
    }

    /**
     * Pratinjau booking/registrasi pasien yang sudah terlanjur ada pada hari
     * yang akan ditutup. Hanya baca; tidak membatalkan apa pun.
     */
    public function anyCekBookingHariTutup()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? $_GET['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? $_GET['kd_poli'] ?? '';
        $hariCsv = $_POST['hari'] ?? $_GET['hari'] ?? '';

        $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        $polirs = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->oneArray();
        if (!$dokterrs || !$polirs) {
            echo json_encode(['status' => 'error', 'message' => 'Mapping dokter atau poliklinik belum lengkap.']);
            exit();
        }

        $hariNums = [];
        foreach (explode(',', (string) $hariCsv) as $h) {
            $n = (int) trim($h);
            if ($n >= 1 && $n <= 7) {
                $hariNums[$n] = true;
            }
        }
        if (empty($hariNums)) {
            echo json_encode(['status' => 'success', 'total' => 0, 'per_hari' => [], 'samples' => []]);
            exit();
        }

        $mulai = date('Y-m-d');
        $selesai = date('Y-m-d', strtotime('+30 days'));
        $perHari = [];
        $samples = [];
        $total = 0;

        $rowsBooking = $this->db('booking_registrasi')
            ->where('kd_dokter', $dokterrs['kd_dokter'])
            ->where('kd_poli', $polirs['kd_poli_rs'])
            ->where('tanggal_periksa', '>=', $mulai)
            ->where('tanggal_periksa', '<=', $selesai)
            ->toArray();
        foreach ($rowsBooking as $b) {
            if (in_array((string) ($b['status'] ?? ''), ['Batal', 'Dokter Berhalangan'], true)) {
                continue;
            }
            $n = (int) date('N', strtotime($b['tanggal_periksa']));
            if (!isset($hariNums[$n])) {
                continue;
            }
            $total++;
            $perHari[$n] = ($perHari[$n] ?? 0) + 1;
            if (count($samples) < 15) {
                $samples[] = [
                    'tanggal' => $b['tanggal_periksa'],
                    'no_rkm_medis' => $b['no_rkm_medis'] ?? '',
                    'nama' => $this->_namaPasien($b['no_rkm_medis'] ?? ''),
                    'sumber' => 'Booking',
                    'status' => $b['status'] ?? '',
                ];
            }
        }

        $rowsReg = $this->db('reg_periksa')
            ->where('kd_dokter', $dokterrs['kd_dokter'])
            ->where('kd_poli', $polirs['kd_poli_rs'])
            ->where('tgl_registrasi', '>=', $mulai)
            ->where('tgl_registrasi', '<=', $selesai)
            ->toArray();
        foreach ($rowsReg as $r) {
            if (strtolower((string) ($r['stts'] ?? '')) === 'batal') {
                continue;
            }
            $n = (int) date('N', strtotime($r['tgl_registrasi']));
            if (!isset($hariNums[$n])) {
                continue;
            }
            $total++;
            $perHari[$n] = ($perHari[$n] ?? 0) + 1;
            if (count($samples) < 15) {
                $samples[] = [
                    'tanggal' => $r['tgl_registrasi'],
                    'no_rkm_medis' => $r['no_rkm_medis'] ?? '',
                    'nama' => $this->_namaPasien($r['no_rkm_medis'] ?? ''),
                    'sumber' => 'Registrasi',
                    'status' => $r['stts'] ?? '',
                ];
            }
        }

        $hariMap = $this->_hariBpjsMap();
        $perHariOut = [];
        foreach ($perHari as $n => $jml) {
            $perHariOut[] = ['hari' => $n, 'nama' => $hariMap[$n] ?? '', 'jumlah' => $jml];
        }
        usort($samples, function ($a, $b) {
            return strcmp((string) $a['tanggal'], (string) $b['tanggal']);
        });

        echo json_encode([
            'status' => 'success',
            'total' => $total,
            'per_hari' => $perHariOut,
            'samples' => $samples,
            'rentang' => $mulai . ' s/d ' . $selesai,
            'catatan' => 'Pratinjau booking & registrasi (30 hari ke depan). Penutupan jadwal TIDAK otomatis membatalkan pasien yang sudah terdaftar.',
        ]);
        exit();
    }

    public function postUpdateBridgeHfis()
    {
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) {
            echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Format data JSON tidak valid']);
            exit();
        }

        $kd_dokter = trim((string) ($data['kd_dokter'] ?? ''));
        $kd_poli = trim((string) ($data['kd_poli'] ?? ''));
        $jadwal_input = is_array($data['jadwal'] ?? null) ? $data['jadwal'] : [];
        $kodesub = trim((string) ($data['kodesubspesialis'] ?? ''));

        if ($kd_dokter === '' || $kd_poli === '') {
            echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Dokter dan Poliklinik harus dipilih.']);
            exit();
        }
        if (empty($jadwal_input)) {
            echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Pilih minimal satu hari praktek dan atur jam buka/tutup.']);
            exit();
        }

        $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        $polirs = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->oneArray();
        if (!$dokterrs || !$polirs) {
            echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Mapping dokter atau poliklinik BPJS ke SIMRS belum lengkap.']);
            exit();
        }

        $slots = [];
        $sudahAda = [];
        foreach ($jadwal_input as $value) {
            $hari = (int) strtok((string) ($value['hari'] ?? ''), '|');
            $buka = substr(trim((string) ($value['buka'] ?? '')), 0, 5);
            $tutup = substr(trim((string) ($value['tutup'] ?? '')), 0, 5);
            $kuota = (int) ($value['kuota'] ?? 0);

            if ($hari < 1 || $hari > 7) {
                echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Hari praktek tidak valid (harus 1-7).']);
                exit();
            }
            if (!preg_match('/^\d{2}:\d{2}$/', $buka) || !preg_match('/^\d{2}:\d{2}$/', $tutup)) {
                echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Format jam buka/tutup tidak valid (HH:MM).']);
                exit();
            }
            if ($tutup <= $buka) {
                echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Jam tutup harus lebih besar dari jam buka.']);
                exit();
            }
            $kunci = $hari . '|' . $this->_sesiDariJam($buka);
            if (isset($sudahAda[$kunci])) {
                echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Ada hari & sesi yang dikirim ganda.']);
                exit();
            }
            $sudahAda[$kunci] = true;
            $slots[] = ['hari' => $hari, 'buka' => $buka, 'tutup' => $tutup, 'kuota' => $kuota];
        }

        // Patokan utama = BPJS HFIS. Wajib baca jadwal BPJS lebih dulu supaya
        // pengiriman tidak menghapus jadwal yang sudah ada di server BPJS.
        $bpjsSekarang = $this->_fetchBpjsJadwalMingguan($kd_dokter, $kd_poli, null, false);
        if ($bpjsSekarang['status'] !== 'success') {
            echo json_encode([
                'status' => 'error',
                'code' => 409,
                'message' => 'Pengiriman dibatalkan: jadwal resmi BPJS belum berhasil dibaca lengkap. '
                    . $bpjsSekarang['message']
                    . ' Tidak ada perubahan pada BPJS maupun SIMRS.'
            ]);
            exit();
        }
        foreach ($bpjsSekarang['jadwal'] as $b) {
            if (!empty($b['digabung']) || (int) ($b['jumlah_sesi_bpjs'] ?? 1) > 1) {
                echo json_encode([
                    'status' => 'error',
                    'code' => 409,
                    'message' => 'Pengiriman dibatalkan: BPJS memiliki lebih dari satu rentang jadwal pada hari & sesi yang sama. Rapikan dulu di portal HFIS agar jadwal tidak rusak.'
                ]);
                exit();
            }
        }
        if (!empty($bpjsSekarang['hari_tidak_terbaca'])) {
            $libur = [];
            foreach ($bpjsSekarang['hari_tidak_terbaca'] as $h) {
                $libur[] = ($h['nama'] ?? ('Hari ' . ($h['hari'] ?? ''))) . ' (' . ($h['tanggal'] ?? '') . ': ' . ($h['alasan'] ?? '') . ')';
            }
            echo json_encode([
                'status' => 'error',
                'code' => 409,
                'message' => 'Pengiriman dibatalkan: ada hari yang libur/tidak terbaca di BPJS (' . implode(', ', $libur) . '). '
                    . 'Jika tetap dikirim, jadwal rutin hari tersebut bisa hilang dari BPJS. Atur libur/cuti melalui portal HFIS atau menu Kelola Cuti Dokter.'
            ]);
            exit();
        }

        // Gabungkan: jadwal BPJS yang sudah ada dipertahankan, slot dari form
        // hanya menambah/memperbarui. Tidak ada hari BPJS yang ditutup.
        $jumlahJadwalBpjs = count($bpjsSekarang['jadwal']);
        $slotsGabungan = $this->_gabungTanpaMenutup($bpjsSekarang['jadwal'], $slots);
        $kodesubFinal = $kodesub !== '' ? $kodesub : $bpjsSekarang['kodesubspesialis'];

        list($code, $message) = $this->_kirimJadwalBpjs($kd_dokter, $kd_poli, $slotsGabungan, $kodesubFinal);
        if ((int) $code !== 200) {
            echo json_encode(['status' => 'error', 'code' => $code, 'message' => $message . ' (Tidak ada perubahan pada jadwal lokal.)']);
            exit();
        }

        // BPJS sudah 200: samakan jadwal lokal dengan jadwal gabungan yang dikirim.
        $kuotaLama = $this->_kuotaLamaLokal($dokterrs['kd_dokter'], $polirs['kd_poli_rs']);
        list($syncOk, $syncErr) = $this->_syncJadwalLokalPersis($dokterrs['kd_dokter'], $polirs['kd_poli_rs'], $slotsGabungan, $kuotaLama);

        echo json_encode([
            'status' => 'success',
            'code' => 200,
            'lokal_tersinkron' => $syncOk,
            'jumlah_jadwal_bpjs_dipertahankan' => $jumlahJadwalBpjs,
            'message' => 'Jadwal berhasil dikirim ke BPJS HFIS (hanya menambah/memperbarui; '
                . $jumlahJadwalBpjs . ' jadwal BPJS yang sudah ada tetap dipertahankan, tidak ada yang ditutup).'
                . ($syncOk
                    ? ' Database SIMRS juga disamakan dengan jadwal BPJS.'
                    : ' PERINGATAN: jadwal BPJS sudah berubah tetapi sinkronisasi lokal GAGAL (' . $syncErr . '). Buka ulang halaman ini untuk menyamakan ulang.')
                . ' Catatan: kuota pasien tidak dikirim melalui API ini; atur kapasitas di portal HFIS.',
        ]);
        exit();
    }

    function postUpdateJadwalHfis($data)
    {
        $url = $this->bpjsurl . 'jadwaldokter/updatejadwaldokter';
        $output = BpjsService::post($url, $data, $this->consid, $this->secretkey, $this->user_key, NULL);
        $json = json_decode($output, true);
        $code = $json['metadata']['code'] ?? 500;
        $message = $json['metadata']['message'] ?? ($output ?: 'Tidak ada balasan dari BPJS');
        return $code . '|' . $message;
    }

    /**
     * Peta nomor hari BPJS HFIS: 1=Senin ... 7=Minggu (sesuai spesifikasi resmi).
     */
    private function _hariBpjsMap()
    {
        return [
            1 => 'SENIN',
            2 => 'SELASA',
            3 => 'RABU',
            4 => 'KAMIS',
            5 => 'JUMAT',
            6 => 'SABTU',
            7 => 'AKHAD',
        ];
    }

    private function _hariKeNomorBpjs($nama)
    {
        $n = strtoupper(trim((string) $nama));
        if ($n === 'MINGGU') {
            $n = 'AKHAD';
        }
        $map = array_flip($this->_hariBpjsMap());
        return isset($map[$n]) ? (int) $map[$n] : 0;
    }

    private function _sesiDariJam($jamMulai)
    {
        $jam = (int) substr(trim((string) $jamMulai), 0, 2);
        return $jam >= 14 ? 'sore' : 'pagi';
    }

    private function _cacheDir()
    {
        $dir = BASE_DIR . '/tmp/bridging_hfis_cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private function _cacheGet($key, $ttl)
    {
        $file = $this->_cacheDir() . '/' . md5($key) . '.json';
        if (!is_file($file)) {
            return null;
        }
        $mtime = @filemtime($file);
        if (!$mtime || (time() - $mtime) > $ttl) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    private function _cachePut($key, $data)
    {
        $file = $this->_cacheDir() . '/' . md5($key) . '.json';
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /**
     * Baca jadwal resmi dokter dari server BPJS HFIS untuk 7 hari (satu minggu penuh).
     * Tidak menulis apa pun ke database SIMRS.
     *
     * @return array{status:string,message:string,jadwal:array,hari_gagal:array,kodesubspesialis:string,monday:string}
     */
    private function _fetchBpjsJadwalMingguan($kd_dokter_bpjs, $kd_poli_bpjs, $monday = null, $pakaiCache = true)
    {
        $kd_dokter_bpjs = trim((string) $kd_dokter_bpjs);
        $kd_poli_bpjs = trim((string) $kd_poli_bpjs);
        if ($kd_dokter_bpjs === '' || $kd_poli_bpjs === '') {
            return ['status' => 'error', 'message' => 'Dokter dan Poliklinik BPJS harus dipilih.', 'jadwal' => [], 'hari_gagal' => [], 'kodesubspesialis' => '', 'monday' => ''];
        }
        // Kode BPJS hanya alfanumerik: cegah injeksi path ke URL BPJS.
        if (!preg_match('/^[0-9A-Za-z]{1,20}$/', $kd_dokter_bpjs) || !preg_match('/^[0-9A-Za-z]{1,20}$/', $kd_poli_bpjs)) {
            return ['status' => 'error', 'message' => 'Format kode dokter/poliklinik BPJS tidak valid.', 'jadwal' => [], 'hari_gagal' => [], 'kodesubspesialis' => '', 'monday' => ''];
        }
        if (empty($this->consid) || empty($this->secretkey) || empty($this->bpjsurl)) {
            return ['status' => 'error', 'message' => 'Kredensial BPJS Antrean (ConsID / SecretKey / URL) belum diisi di Pengaturan JKN Mobile.', 'jadwal' => [], 'hari_gagal' => [], 'kodesubspesialis' => '', 'monday' => ''];
        }

        $monday = $monday ?: date('Y-m-d', strtotime('monday this week'));
        $cacheKey = 'jadwal_bpjs|' . $this->consid . '|' . $kd_dokter_bpjs . '|' . $kd_poli_bpjs . '|' . $monday;
        if ($pakaiCache) {
            $cached = $this->_cacheGet($cacheKey, 300);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $targetTrim = ltrim($kd_dokter_bpjs, '0');
        $items = [];
        $hariGagal = [];
        $perTanggal = [];
        $namaDokterBpjs = [];
        $namaPoliBpjs = [];
        $kodesub = '';
        $codeTerakhir = 0;
        $msgTerakhir = '';

        $gagalBeruntun = 0;
        for ($i = 0; $i < 7; $i++) {
            $tgl = date('Y-m-d', strtotime($monday . ' +' . $i . ' days'));
            if ($gagalBeruntun >= 2) {
                $hariGagal[] = ['tanggal' => $tgl, 'code' => 0, 'message' => 'Dilewati: koneksi BPJS gagal berulang'];
                $perTanggal[] = ['tanggal' => $tgl, 'hari' => (int) date('N', strtotime($tgl)), 'code' => 0, 'message' => 'Dilewati: koneksi BPJS gagal berulang', 'items' => []];
                continue;
            }
            $tStamp = BpjsService::getTimestamp();
            $key = $this->consid . $this->secretkey . $tStamp;

            $url = $this->bpjsurl . 'jadwaldokter/kodepoli/' . $kd_poli_bpjs . '/tanggal/' . $tgl;
            $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
            $json = json_decode((string) $output, true);
            $code = (int) ($json['metadata']['code'] ?? 0);
            $codeTerakhir = $code;
            $msgTerakhir = (string) ($json['metadata']['message'] ?? ($output ?: 'Tidak ada balasan dari server BPJS'));
            if ($code === 0) {
                $curlErr = (string) BpjsService::getStatus();
                if ($curlErr !== '') {
                    $msgTerakhir = 'Koneksi gagal: ' . $curlErr;
                }
            }
            $gagalBeruntun = ($code === 0) ? ($gagalBeruntun + 1) : 0;

            $entry = [
                'tanggal' => $tgl,
                'hari' => (int) date('N', strtotime($tgl)),
                'code' => $code,
                'message' => $msgTerakhir,
                'items' => [],
            ];

            // 200 = ada data, 201 = No Content (dokter memang tidak punya jadwal pada tanggal itu).
            if ($code !== 200 && $code !== 201) {
                $hariGagal[] = ['tanggal' => $tgl, 'code' => $code, 'message' => $msgTerakhir];
                $perTanggal[] = $entry;
                continue;
            }
            if (empty($json['response'])) {
                $perTanggal[] = $entry;
                continue;
            }
            if (is_array($json['response'])) {
                $list = $json['response'];
            } else {
                $dec = stringDecrypt($key, $json['response']);
                if ($dec === '' || $dec === null) {
                    $hariGagal[] = ['tanggal' => $tgl, 'code' => 200, 'message' => 'Gagal dekripsi respons BPJS'];
                    $perTanggal[] = $entry;
                    continue;
                }
                $decomp = \LZCompressor\LZString::decompressFromEncodedURIComponent($dec);
                $list = json_decode((string) $decomp, true);
            }
            if (!is_array($list)) {
                $hariGagal[] = ['tanggal' => $tgl, 'code' => 200, 'message' => 'Format respons BPJS tidak valid'];
                $perTanggal[] = $entry;
                continue;
            }
            foreach ($list as $item) {
                $kodeDok = (string) ($item['kodedokter'] ?? '');
                $kodeTrim = ltrim($kodeDok, '0');
                if ($kodeDok !== $kd_dokter_bpjs && !($kodeTrim !== '' && $targetTrim !== '' && $kodeTrim === $targetTrim)) {
                    continue;
                }
                if ($kodesub === '' && !empty($item['kodesubspesialis'])) {
                    $kodesub = (string) $item['kodesubspesialis'];
                }
                $kuota = (int) ($item['kapasitaspasien'] ?? 0);
                $nmDok = (string) ($item['namadokter'] ?? '');
                $nmPoli = (string) ($item['namapoli'] ?? '');
                $libur = (int) ($item['libur'] ?? 0);
                $hariItem = (int) ($item['hari'] ?? 0);
                if ($nmDok !== '') {
                    $namaDokterBpjs[$nmDok] = true;
                }
                if ($nmPoli !== '') {
                    $namaPoliBpjs[$nmPoli] = true;
                }

                $jadwalStr = trim((string) ($item['jadwal'] ?? ''));
                $buka = '';
                $tutup = '';
                if (strpos($jadwalStr, '-') !== false) {
                    $parts = explode('-', $jadwalStr, 2);
                    $buka = substr(trim($parts[0]), 0, 5);
                    $tutup = substr(trim($parts[1]), 0, 5);
                }
                $validJam = preg_match('/^\d{2}:\d{2}$/', $buka) && preg_match('/^\d{2}:\d{2}$/', $tutup) && $tutup > $buka;

                $hariNum = ($hariItem >= 1 && $hariItem <= 7)
                    ? $hariItem
                    : $this->_hariKeNomorBpjs($item['namahari'] ?? '');
                if ($hariNum === 0) {
                    $hariNum = (int) date('N', strtotime($tgl));
                }

                $entry['items'][] = [
                    'hari' => $hariItem === 8 ? 8 : $hariNum,
                    'sesi' => $validJam ? $this->_sesiDariJam($buka) : '',
                    'jadwal' => $jadwalStr,
                    'buka' => $buka,
                    'tutup' => $tutup,
                    'kapasitas' => $kuota,
                    'libur' => $libur,
                    'keterangan' => $hariItem === 8 ? 'Hari libur nasional' : ($libur ? 'Dokter libur pada tanggal ini' : ($validJam ? '' : 'Jam praktek kosong/tidak valid')),
                    'namadokter' => $nmDok,
                    'namapoli' => $nmPoli,
                ];

                // Entri libur / hari libur nasional / tanpa jam bukan jadwal mingguan:
                // jangan pernah mengarang jam 08:00-12:00 atau menutup hari karenanya.
                if ($hariItem === 8 || $libur || !$validJam) {
                    continue;
                }

                $sesi = $this->_sesiDariJam($buka);
                $k = $hariNum . '|' . $sesi;
                if (isset($items[$k])) {
                    // BPJS mengirim lebih dari satu rentang untuk sesi yang sama: gabungkan.
                    $items[$k]['buka'] = min($items[$k]['buka'], $buka);
                    $items[$k]['tutup'] = max($items[$k]['tutup'], $tutup);
                    $items[$k]['kuota'] += $kuota;
                    $items[$k]['digabung'] = true;
                    $items[$k]['jumlah_sesi_bpjs']++;
                } else {
                    $items[$k] = [
                        'hari' => $hariNum,
                        'hari_kerja' => $this->_hariBpjsMap()[$hariNum] ?? strtoupper((string) ($item['namahari'] ?? '')),
                        'sesi' => $sesi,
                        'buka' => $buka,
                        'tutup' => $tutup,
                        'kuota' => $kuota,
                        'namadokter' => $nmDok,
                        'namapoli' => $nmPoli,
                        'tanggal' => $tgl,
                        'digabung' => false,
                        'jumlah_sesi_bpjs' => 1,
                    ];
                }
            }
            $perTanggal[] = $entry;
        }

        // Hari yang punya entri BPJS tetapi tidak menghasilkan jadwal terbaca
        // (libur / jam kosong). Hari ini akan TERTUTUP bila form dikirim apa adanya.
        $hariTerbaca = [];
        foreach ($items as $it) {
            $hariTerbaca[(int) $it['hari']] = true;
        }
        $hariTidakTerbaca = [];
        foreach ($perTanggal as $pt) {
            foreach ($pt['items'] as $it) {
                $hn = (int) ($it['hari'] ?? 0);
                if ($hn < 1 || $hn > 7 || !empty($hariTerbaca[$hn]) || isset($hariTidakTerbaca[$hn])) {
                    continue;
                }
                if (!empty($it['libur']) || empty($it['buka'])) {
                    $hariTidakTerbaca[$hn] = [
                        'hari' => $hn,
                        'nama' => $this->_hariBpjsMap()[$hn] ?? '',
                        'tanggal' => $pt['tanggal'],
                        'alasan' => !empty($it['libur']) ? 'Dokter libur pada tanggal ini' : 'Jam praktek kosong',
                    ];
                }
            }
        }

        ksort($items);
        $result = [
            'status' => empty($hariGagal) ? 'success' : 'partial',
            'message' => empty($hariGagal)
                ? 'Jadwal resmi BPJS HFIS berhasil dibaca.'
                : 'Sebagian tanggal gagal dibaca dari BPJS HFIS (code terakhir ' . $codeTerakhir . ': ' . $msgTerakhir . ').',
            'jadwal' => array_values($items),
            'hari_tidak_terbaca' => array_values($hariTidakTerbaca),
            'hari_gagal' => $hariGagal,
            'per_tanggal' => $perTanggal,
            'nama_dokter_bpjs' => array_keys($namaDokterBpjs),
            'nama_poli_bpjs' => array_keys($namaPoliBpjs),
            'kodesubspesialis' => $kodesub,
            'monday' => $monday,
            'fetched_at' => date('Y-m-d H:i:s'),
        ];
        // Cache hanya hasil lengkap agar kegagalan jaringan tidak dianggap "jadwal kosong".
        if (empty($hariGagal)) {
            $this->_cachePut($cacheKey, $result);
        }
        return $result;
    }

    /**
     * Resolusi kode sub-spesialis BPJS untuk sebuah poliklinik (dari referensi poli).
     */
    private function _resolveSubspesialis($kd_poli_bpjs)
    {
        $kd_poli_bpjs = trim((string) $kd_poli_bpjs);
        if ($kd_poli_bpjs === '' || empty($this->consid) || empty($this->bpjsurl)) {
            return $kd_poli_bpjs;
        }
        $cacheKey = 'ref_poli|' . $this->consid;
        $list = $this->_cacheGet($cacheKey, 86400);
        if (!is_array($list)) {
            $tStamp = BpjsService::getTimestamp();
            $url = $this->bpjsurl . 'ref/poli';
            $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
            $json = json_decode((string) $output, true);
            if ((int) ($json['metadata']['code'] ?? 0) === 200 && !empty($json['response'])) {
                if (is_array($json['response'])) {
                    $list = $json['response'];
                } else {
                    $key = $this->consid . $this->secretkey . $tStamp;
                    $dec = stringDecrypt($key, $json['response']);
                    $decomp = \LZCompressor\LZString::decompressFromEncodedURIComponent((string) $dec);
                    $list = json_decode((string) $decomp, true);
                }
                if (is_array($list)) {
                    $this->_cachePut($cacheKey, $list);
                }
            }
        }
        if (is_array($list)) {
            foreach ($list as $p) {
                if ((string) ($p['kdpoli'] ?? '') === $kd_poli_bpjs) {
                    $sub = trim((string) ($p['kdsubspesialis'] ?? ''));
                    if ($sub !== '') {
                        return $sub;
                    }
                }
            }
        }
        return $kd_poli_bpjs;
    }

    /**
     * Referensi dokter resmi dari server BPJS HFIS (ref/dokter), dengan cache.
     */
    private function _fetchRefDokter()
    {
        $cacheKey = 'ref_dokter|' . $this->consid;
        $list = $this->_cacheGet($cacheKey, 86400);
        if (is_array($list)) {
            return $list;
        }
        if (empty($this->consid) || empty($this->bpjsurl)) {
            return [];
        }
        $tStamp = BpjsService::getTimestamp();
        $url = $this->bpjsurl . 'ref/dokter';
        $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
        $json = json_decode((string) $output, true);
        if ((int) ($json['metadata']['code'] ?? 0) !== 200 || empty($json['response'])) {
            return [];
        }
        if (is_array($json['response'])) {
            $list = $json['response'];
        } else {
            $key = $this->consid . $this->secretkey . $tStamp;
            $dec = stringDecrypt($key, $json['response']);
            $decomp = \LZCompressor\LZString::decompressFromEncodedURIComponent((string) $dec);
            $list = json_decode((string) $decomp, true);
        }
        if (!is_array($list)) {
            return [];
        }
        $this->_cachePut($cacheKey, $list);
        return $list;
    }

    /**
     * Bandingkan mapping kode dokter BPJS di SIMRS dengan referensi dokter HFIS.
     */
    public function anyValidasiMappingDokter()
    {
        header('Content-Type: application/json');
        $ref = $this->_fetchRefDokter();
        if (empty($ref)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Gagal mengambil referensi dokter dari BPJS HFIS. Periksa kredensial/koneksi lalu coba lagi.',
            ]);
            exit();
        }

        $rows = $this->db('maping_dokter_dpjpvclaim')->toArray();
        $hasil = $this->_bandingkanMappingDokter($rows, $ref);

        echo json_encode([
            'status' => 'success',
            'total' => $hasil['total'],
            'jumlah_ref' => $hasil['jumlah_ref'],
            'cocok' => $hasil['cocok'],
            'tidak_ada' => $hasil['tidak_ada'],
            'message' => $hasil['cocok'] . ' dari ' . $hasil['total'] . ' mapping dokter cocok dengan referensi BPJS HFIS.',
        ]);
        exit();
    }

    /**
     * Bandingkan baris mapping dokter SIMRS dengan referensi dokter HFIS.
     * Pencocokan kode persis, lalu fallback tanpa leading zero.
     */
    private function _bandingkanMappingDokter(array $rows, array $ref)
    {
        $byCode = [];
        $byTrim = [];
        foreach ($ref as $r) {
            $kode = trim((string) ($r['kodedokter'] ?? ''));
            if ($kode === '') {
                continue;
            }
            $byCode[$kode] = (string) ($r['namadokter'] ?? '');
            $trim = ltrim($kode, '0');
            if ($trim !== '' && !isset($byTrim[$trim])) {
                $byTrim[$trim] = $kode;
            }
        }

        $cocok = 0;
        $tidakAda = [];
        foreach ($rows as $row) {
            $kode = trim((string) ($row['kd_dokter_bpjs'] ?? ''));
            $trim = ltrim($kode, '0');
            $refKode = isset($byCode[$kode]) ? $kode : (($trim !== '' && isset($byTrim[$trim])) ? $byTrim[$trim] : '');
            if ($refKode === '') {
                $tidakAda[] = [
                    'kd_dokter' => (string) ($row['kd_dokter'] ?? ''),
                    'kd_dokter_bpjs' => $kode,
                    'nm_dokter_bpjs' => (string) ($row['nm_dokter_bpjs'] ?? ''),
                ];
                continue;
            }
            $cocok++;
        }

        return [
            'total' => count($rows),
            'jumlah_ref' => count($ref),
            'cocok' => $cocok,
            'tidak_ada' => $tidakAda,
        ];
    }

    /**
     * Kirim update jadwal ke BPJS HFIS dengan payload sesuai spesifikasi resmi.
     *
     * @param array $slots [['hari'=>1..7,'buka'=>'HH:MM','tutup'=>'HH:MM'], ...]
     * @return array{0:int,1:string} [code, message]
     */
    private function _buildPayloadJadwalBpjs($kd_dokter_bpjs, $kd_poli_bpjs, array $slots, $kodesubspesialis = '')
    {
        $kd_poli_bpjs = preg_replace('/[^0-9A-Za-z]/', '', (string) $kd_poli_bpjs);
        $sub = preg_replace('/[^0-9A-Za-z]/', '', trim((string) $kodesubspesialis));
        if ($sub === '') {
            $sub = $this->_resolveSubspesialis($kd_poli_bpjs);
        }
        $jadwal = [];
        $seen = [];
        foreach ($slots as $s) {
            $hari = (int) ($s['hari'] ?? 0);
            $buka = substr((string) ($s['buka'] ?? ''), 0, 5);
            $tutup = substr((string) ($s['tutup'] ?? ''), 0, 5);
            if ($hari < 1 || $hari > 7 || !preg_match('/^\d{2}:\d{2}$/', $buka) || !preg_match('/^\d{2}:\d{2}$/', $tutup) || $tutup <= $buka) {
                continue;
            }
            $k = $hari . '|' . $buka . '|' . $tutup;
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $jadwal[] = ['hari' => (string) $hari, 'buka' => $buka, 'tutup' => $tutup];
        }
        if (empty($jadwal)) {
            return [];
        }
        usort($jadwal, function ($a, $b) {
            return ((int) $a['hari']) <=> ((int) $b['hari']);
        });
        return [
            'kodepoli' => $kd_poli_bpjs,
            'kodesubspesialis' => $sub,
            'kodedokter' => (int) $kd_dokter_bpjs,
            'jadwal' => $jadwal,
        ];
    }

    private function _kirimJadwalBpjs($kd_dokter_bpjs, $kd_poli_bpjs, array $slots, $kodesubspesialis = '')
    {
        if (empty($this->consid) || empty($this->secretkey) || empty($this->bpjsurl)) {
            return [500, 'Kredensial BPJS Antrean (ConsID / SecretKey / URL) belum diisi.'];
        }
        $payload = $this->_buildPayloadJadwalBpjs($kd_dokter_bpjs, $kd_poli_bpjs, $slots, $kodesubspesialis);
        if (empty($payload)) {
            return [400, 'Tidak ada jadwal valid untuk dikirim.'];
        }
        $url = $this->bpjsurl . 'jadwaldokter/updatejadwaldokter';
        $output = BpjsService::post($url, json_encode($payload), $this->consid, $this->secretkey, $this->user_key, NULL);
        $json = json_decode((string) $output, true);
        $code = (int) ($json['metadata']['code'] ?? 500);
        $message = (string) ($json['metadata']['message'] ?? ($output ?: 'Tidak ada balasan dari BPJS'));
        return [$code, $message];
    }

    /**
     * Kumpulkan kuota lokal per slot (hari|sesi) agar kuota tidak hilang saat
     * database SIMRS disamakan dengan BPJS.
     */
    private function _kuotaLamaLokal($kd_dokter_rs, $kd_poli_rs)
    {
        $kuotaLama = [];
        foreach ($this->db('jadwal')->where('kd_dokter', $kd_dokter_rs)->where('kd_poli', $kd_poli_rs)->toArray() as $j) {
            $n = $this->_hariKeNomorBpjs($j['hari_kerja']);
            if ($n > 0) {
                $slotKey = $n . '|' . $this->_sesiDariJam($j['jam_mulai']);
                $kuotaLama[$slotKey] = max((int) ($kuotaLama[$slotKey] ?? 0), (int) ($j['kuota'] ?? 0));
            }
        }
        return $kuotaLama;
    }

    /**
     * Gabungkan jadwal BPJS yang sudah ada dengan slot dari form.
     * Hasilnya TIDAK PERNAH menghapus hari yang sudah ada di BPJS: slot form
     * hanya menambah atau memperbarui hari+sesi yang sama.
     */
    private function _gabungTanpaMenutup(array $jadwalBpjs, array $slots)
    {
        $hasil = [];
        foreach ($jadwalBpjs as $b) {
            $hari = (int) ($b['hari'] ?? 0);
            $buka = substr(trim((string) ($b['buka'] ?? '')), 0, 5);
            $tutup = substr(trim((string) ($b['tutup'] ?? '')), 0, 5);
            if ($hari < 1 || $hari > 7 || !preg_match('/^\d{2}:\d{2}$/', $buka) || !preg_match('/^\d{2}:\d{2}$/', $tutup) || $tutup <= $buka) {
                continue;
            }
            $hasil[$hari . '|' . $this->_sesiDariJam($buka)] = [
                'hari' => $hari,
                'buka' => $buka,
                'tutup' => $tutup,
                'kuota' => (int) ($b['kuota'] ?? 0),
            ];
        }
        foreach ($slots as $s) {
            $hari = (int) ($s['hari'] ?? 0);
            $buka = substr(trim((string) ($s['buka'] ?? '')), 0, 5);
            $tutup = substr(trim((string) ($s['tutup'] ?? '')), 0, 5);
            if ($hari < 1 || $hari > 7 || !preg_match('/^\d{2}:\d{2}$/', $buka) || !preg_match('/^\d{2}:\d{2}$/', $tutup) || $tutup <= $buka) {
                continue;
            }
            $hasil[$hari . '|' . $this->_sesiDariJam($buka)] = [
                'hari' => $hari,
                'buka' => $buka,
                'tutup' => $tutup,
                'kuota' => (int) ($s['kuota'] ?? 0),
            ];
        }
        ksort($hasil);
        return array_values($hasil);
    }

    /**
     * Samakan tabel jadwal lokal dengan daftar slot yang dikirim ke BPJS.
     * Hari yang tidak ada di $slots akan dihapus, hari aktif ditulis ulang persis.
     */
    private function _syncJadwalLokalPersis($kd_dokter_rs, $kd_poli_rs, array $slots, array $kuotaLama = [])
    {
        $hariMap = $this->_hariBpjsMap();
        $aktif = [];
        foreach ($slots as $s) {
            $n = (int) ($s['hari'] ?? 0);
            if ($n >= 1 && $n <= 7) {
                $aktif[$hariMap[$n]] = true;
            }
        }
        if (empty($aktif)) {
            return [false, 'Daftar hari aktif kosong; sinkronisasi lokal dibatalkan demi keamanan.'];
        }
        $pdo = $this->db()->pdo();
        try {
            $pdo->beginTransaction();

            $semua = $this->db('jadwal')
                ->where('kd_dokter', $kd_dokter_rs)
                ->where('kd_poli', $kd_poli_rs)
                ->toArray();
            foreach ((array) $semua as $row) {
                $hk = strtoupper(trim((string) $row['hari_kerja']));
                if (!isset($aktif[$hk])) {
                    $this->db('jadwal')
                        ->where('kd_dokter', $kd_dokter_rs)
                        ->where('kd_poli', $kd_poli_rs)
                        ->where('hari_kerja', $row['hari_kerja'])
                        ->where('jam_mulai', $row['jam_mulai'])
                        ->delete();
                }
            }
            foreach (array_keys($aktif) as $hariName) {
                $this->db('jadwal')
                    ->where('kd_dokter', $kd_dokter_rs)
                    ->where('kd_poli', $kd_poli_rs)
                    ->where('hari_kerja', $hariName)
                    ->delete();
            }
            $sudahTulis = [];
            foreach ($slots as $s) {
                $n = (int) ($s['hari'] ?? 0);
                if ($n < 1 || $n > 7) {
                    continue;
                }
                $buka = substr((string) ($s['buka'] ?? ''), 0, 5);
                $tutup = substr((string) ($s['tutup'] ?? ''), 0, 5);
                if (!preg_match('/^\d{2}:\d{2}$/', $buka) || !preg_match('/^\d{2}:\d{2}$/', $tutup) || $tutup <= $buka) {
                    continue;
                }
                $kunciTulis = $n . '|' . $buka;
                if (isset($sudahTulis[$kunciTulis])) {
                    continue;
                }
                $sudahTulis[$kunciTulis] = true;
                $sesi = $this->_sesiDariJam($buka);
                $kuota = (int) ($s['kuota'] ?? 0);
                if ($kuota <= 0) {
                    if (isset($kuotaLama[$n . '|' . $sesi])) {
                        $kuota = (int) $kuotaLama[$n . '|' . $sesi];
                    } elseif (isset($kuotaLama[$n])) {
                        $kuota = (int) $kuotaLama[$n];
                    }
                }
                $this->db('jadwal')->save([
                    'kd_dokter' => $kd_dokter_rs,
                    'hari_kerja' => $hariMap[$n],
                    'kd_poli' => $kd_poli_rs,
                    'jam_mulai' => $buka . ':00',
                    'jam_selesai' => $tutup . ':00',
                    'kuota' => $kuota,
                ]);
            }

            $pdo->commit();
            return [true, ''];
        } catch (\Throwable $e) {
            try {
                $pdo->rollBack();
            } catch (\Throwable $e2) {
            }
            return [false, $e->getMessage()];
        }
    }

    /**
     * Ganti satu slot (hari + sesi) pada tabel jadwal lokal tanpa meninggalkan
     * baris lama dengan jam berbeda (PK jadwal memuat jam_mulai).
     */
    private function _replaceJadwalLokalSlot($kd_dokter, $kd_poli, $hari, $jam_mulai, $jam_selesai, $kuota)
    {
        $sesi = $this->_sesiDariJam($jam_mulai);
        $existing = $this->db('jadwal')
            ->where('kd_dokter', $kd_dokter)
            ->where('kd_poli', $kd_poli)
            ->where('hari_kerja', $hari)
            ->toArray();
        foreach ((array) $existing as $r) {
            if ($this->_sesiDariJam($r['jam_mulai']) === $sesi) {
                $this->db('jadwal')
                    ->where('kd_dokter', $kd_dokter)
                    ->where('kd_poli', $kd_poli)
                    ->where('hari_kerja', $hari)
                    ->where('jam_mulai', $r['jam_mulai'])
                    ->delete();
            }
        }
        $this->db('jadwal')->save([
            'kd_dokter' => $kd_dokter,
            'hari_kerja' => $hari,
            'kd_poli' => $kd_poli,
            'jam_mulai' => $jam_mulai,
            'jam_selesai' => $jam_selesai,
            'kuota' => $kuota,
        ]);
    }

    private function _initCutiTable()
    {
        $sql = "CREATE TABLE IF NOT EXISTS `mlite_bridging_hfis_cuti` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `kd_dokter_bpjs` VARCHAR(50) NOT NULL,
          `nm_dokter_bpjs` VARCHAR(150) NOT NULL,
          `kd_poli_bpjs` VARCHAR(50) NOT NULL,
          `nm_poli_bpjs` VARCHAR(150) NOT NULL,
          `tgl_mulai` DATE NOT NULL,
          `tgl_selesai` DATE NOT NULL,
          `alasan` VARCHAR(255) DEFAULT '',
          `ada_pengganti` ENUM('0','1') DEFAULT '0',
          `kd_dokter_pengganti` VARCHAR(50) DEFAULT NULL,
          `nm_dokter_pengganti` VARCHAR(150) DEFAULT NULL,
          `status` ENUM('aktif','selesai','dibatalkan') DEFAULT 'aktif',
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY `idx_dokter_tgl` (`kd_dokter_bpjs`, `tgl_mulai`, `tgl_selesai`),
          KEY `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        try {
            $this->db()->pdo()->exec($sql);
        } catch (\Throwable $e) {
            error_log("bridging_hfis _initCutiTable error: " . $e->getMessage());
        }
    }

    public function anyCekPasienHariIni()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? $_GET['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? $_GET['kd_poli'] ?? '';
        $tanggal = $_POST['tanggal'] ?? $_GET['tanggal'] ?? date('Y-m-d');

        if (empty($kd_dokter) || empty($kd_poli)) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter dan Poliklinik BPJS harus dipilih.']);
            exit();
        }

        if (empty($this->consid) || empty($this->secretkey) || empty($this->bpjsurl)) {
            echo json_encode(['status' => 'error', 'message' => 'Kredensial BPJS Antrean belum lengkap.']);
            exit();
        }

        date_default_timezone_set('UTC');
        $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
        $key = $this->consid . $this->secretkey . $tStamp;
        date_default_timezone_set($this->settings->get('settings.timezone') ?: 'Asia/Jakarta');

        $pasienList = [];
        try {
            $urlAntrean = $this->bpjsurl . 'antrean/pendaftaran/tanggal/' . $tanggal;
            $outAntrean = BpjsService::get($urlAntrean, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
            $jsonAntrean = json_decode($outAntrean, true);

            if (!empty($jsonAntrean['response'])) {
                $decAntrean = stringDecrypt($key, $jsonAntrean['response']);
                if (!empty($decAntrean)) {
                    $decompAntrean = \LZCompressor\LZString::decompressFromEncodedURIComponent($decAntrean);
                    $listAntrean = json_decode($decompAntrean, true);
                    if (is_array($listAntrean)) {
                        foreach ($listAntrean as $ba) {
                            $st = strtolower($ba['status'] ?? '');
                            if ($st === 'batal' || $st === 'batal antrean' || $st === 'batal_antrean') {
                                continue;
                            }
                            $kd_dok = (string)($ba['kodedokter'] ?? '');
                            $kd_dok_trim = ltrim($kd_dok, '0');
                            $targetTrim = ltrim((string)$kd_dokter, '0');

                            if ($kd_dok === (string)$kd_dokter || ($kd_dok_trim !== '' && $kd_dok_trim === $targetTrim)) {
                                $norm = $ba['norekammedis'] ?? '';
                                $noka = $ba['nokapst'] ?? '';
                                $pName = '';
                                if (!empty($norm)) {
                                    $pRow = $this->db('pasien')->where('no_rkm_medis', $norm)->oneArray();
                                    if ($pRow) $pName = $pRow['nm_pasien'];
                                }
                                if (empty($pName) && !empty($noka)) {
                                    $pRow = $this->db('pasien')->where('no_peserta', $noka)->oneArray();
                                    if ($pRow) $pName = $pRow['nm_pasien'];
                                }
                                if (empty($pName)) {
                                    $pName = !empty($ba['namapasien']) ? $ba['namapasien'] : ('Peserta BPJS (' . ($noka ?: $norm) . ')');
                                }

                                $pasienList[] = [
                                    'kodebooking' => $ba['kodebooking'] ?? '',
                                    'noantrean' => !empty($ba['noantrean']) ? $ba['noantrean'] : ($ba['angkaantrean'] ?? '-'),
                                    'norm' => $norm ?: '-',
                                    'noka' => $noka ?: '-',
                                    'namapasien' => $pName,
                                    'nohp' => $ba['nohp'] ?? '-',
                                    'jampraktek' => !empty($ba['estimasidilayani']) ? $ba['estimasidilayani'] : ($ba['jampraktek'] ?? '-'),
                                    'status' => $ba['status'] ?? 'Terdaftar'
                                ];
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log("bridging_hfis anyCekPasienHariIni error: " . $e->getMessage());
        }

        echo json_encode([
            'status' => 'success',
            'count' => count($pasienList),
            'data' => $pasienList,
            'tanggal' => $tanggal,
            'kd_dokter' => $kd_dokter,
            'kd_poli' => $kd_poli
        ]);
        exit();
    }

    public function anyTutupHariIni()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? '';
        $batal_antrean = isset($_POST['batal_antrean']) ? intval($_POST['batal_antrean']) : 1;
        $alasan_batal = $_POST['alasan_batal'] ?? 'Dokter berhalangan hadir / izin sakit';

        if (empty($kd_dokter) || empty($kd_poli)) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter dan Poliklinik BPJS harus dipilih.']);
            exit();
        }

        $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        if (!$dokterrs) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter tidak ditemukan di tabel mapping SIMRS.']);
            exit();
        }

        $dayMap = $this->_hariBpjsMap();
        $todayNum = (int) date('N');
        $todayName = $dayMap[$todayNum] ?? 'SENIN';

        // 1. Jadwal resmi BPJS saat ini adalah sumber kebenaran (bukan tabel lokal yang bisa basi).
        $bpjs = $this->_fetchBpjsJadwalMingguan($kd_dokter, $kd_poli, null, false);
        if ($bpjs['status'] !== 'success') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Penutupan dibatalkan: jadwal resmi BPJS tidak lengkap dibaca. ' . $bpjs['message']
            ]);
            exit();
        }

        // 2. Kirim ulang jadwal BPJS tanpa hari ini (= menutup pelayanan hari ini).
        $jadwalBpjs = [];
        foreach ($bpjs['jadwal'] as $s) {
            if ((int) $s['hari'] === $todayNum) {
                continue;
            }
            $jadwalBpjs[] = ['hari' => (int) $s['hari'], 'buka' => $s['buka'], 'tutup' => $s['tutup']];
        }
        if (empty($jadwalBpjs)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Tidak ada hari praktek lain di BPJS yang dapat dipertahankan. Penutupan dibatalkan.'
            ]);
            exit();
        }

        list($resCode, $resMsg) = $this->_kirimJadwalBpjs($kd_dokter, $kd_poli, $jadwalBpjs, $bpjs['kodesubspesialis']);
        if (!in_array((int) $resCode, [200, 1], true)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Gagal mengupdate jadwal tutup ke server BPJS: ' . $resMsg
            ]);
            exit();
        }

        // 3. Batalkan antrean pasien terdaftar jika diminta (Sesuai Aturan Resmi BPJS via antrean/batal)
        $batalCount = 0;
        $batalErrors = [];
        if ($batal_antrean == 1) {
            date_default_timezone_set('UTC');
            $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
            $key = $this->consid . $this->secretkey . $tStamp;
            date_default_timezone_set($this->settings->get('settings.timezone') ?: 'Asia/Jakarta');

            try {
                $urlAntrean = $this->bpjsurl . 'antrean/pendaftaran/tanggal/' . date('Y-m-d');
                $outAntrean = BpjsService::get($urlAntrean, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
                $jsonAntrean = json_decode($outAntrean, true);

                if (!empty($jsonAntrean['response'])) {
                    $decAntrean = stringDecrypt($key, $jsonAntrean['response']);
                    if (!empty($decAntrean)) {
                        $decompAntrean = \LZCompressor\LZString::decompressFromEncodedURIComponent($decAntrean);
                        $listAntrean = json_decode($decompAntrean, true);
                        if (is_array($listAntrean)) {
                            foreach ($listAntrean as $ba) {
                                $st = strtolower($ba['status'] ?? '');
                                if ($st === 'batal' || $st === 'batal antrean' || $st === 'batal_antrean') {
                                    continue;
                                }
                                $kd_dok = (string)($ba['kodedokter'] ?? '');
                                $kd_dok_trim = ltrim($kd_dok, '0');
                                $targetTrim = ltrim((string)$kd_dokter, '0');

                                if ($kd_dok === (string)$kd_dokter || ($kd_dok_trim !== '' && $kd_dok_trim === $targetTrim)) {
                                    $kb = $ba['kodebooking'] ?? '';
                                    if (!empty($kb)) {
                                        $urlBatal = $this->bpjsurl . 'antrean/batal';
                                        $dataBatal = json_encode([
                                            'kodebooking' => $kb,
                                            'keterangan' => $alasan_batal
                                        ]);
                                        $outBatal = BpjsService::post($urlBatal, $dataBatal, $this->consid, $this->secretkey, $this->user_key, $tStamp);
                                        $jsonBatal = json_decode($outBatal, true);
                                        if (!empty($jsonBatal['metadata']['code']) && $jsonBatal['metadata']['code'] == 200) {
                                            $batalCount++;
                                            // Tandai booking lokal HANYA jika pembatalan BPJS untuk pasien ini berhasil.
                                            try {
                                                $normBatal = trim((string) ($ba['norekammedis'] ?? ''));
                                                if ($normBatal !== '') {
                                                    $this->db('booking_registrasi')
                                                        ->where('tanggal_periksa', date('Y-m-d'))
                                                        ->where('kd_dokter', $dokterrs['kd_dokter'])
                                                        ->where('no_rkm_medis', $normBatal)
                                                        ->update(['status' => 'Batal']);
                                                }
                                            } catch (\Throwable $eDb) {
                                            }
                                        } else {
                                            $batalErrors[] = $kb . ' (' . ($jsonBatal['metadata']['message'] ?? 'gagal') . ')';
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $eBatal) {
                error_log("bridging_hfis auto batal error: " . $eBatal->getMessage());
            }
        }

        echo json_encode([
            'status' => 'success',
            'code' => 200,
            'message' => "Pelayanan dokter hari ini ({$todayName}, " . date('d-m-Y') . ") berhasil DITUTUP di server BPJS HFIS." .
                ($batal_antrean ? " Berhasil membatalkan {$batalCount} antrean pasien terdaftar di server BPJS secara resmi." : "") .
                (!empty($batalErrors) ? " Ada " . count($batalErrors) . " antrean gagal dibatalkan." : "") .
                " Catatan: jadwal master SIMRS TIDAK diubah; pasien onsite yang sudah terdaftar tetap terlayani. Jika dokter benar-benar tidak hadir, tutup juga jadwalnya di SIMRS atau gunakan menu Kelola Cuti Dokter.",
            'hari_ditutup' => $todayName,
            'batal_count' => $batalCount,
            'batal_errors' => $batalErrors
        ]);
        exit();
    }

    public function anyPulihkanJadwal()
    {
        header('Content-Type: application/json');
        $kd_dokter = $_POST['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? '';

        if (empty($kd_dokter) || empty($kd_poli)) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter dan Poliklinik BPJS harus dipilih.']);
            exit();
        }

        $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        $polirsList = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->toArray();
        $kd_poli_rs_list = array_values(array_filter(array_column($polirsList, 'kd_poli_rs')));
        if (empty($kd_poli_rs_list)) $kd_poli_rs_list = [$kd_poli];

        if (!$dokterrs) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter tidak ditemukan di tabel mapping SIMRS.']);
            exit();
        }

        $jadwalList = $this->db('jadwal')
            ->where('kd_dokter', $dokterrs['kd_dokter'])
            ->where('kd_poli', 'IN', $kd_poli_rs_list)
            ->toArray();

        if (empty($jadwalList)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Belum ada master jadwal dokter tersimpan di database SIMRS lokal. Silakan gunakan tombol "Tarik Jadwal Resmi BPJS" atau tentukan jadwal di form terlebih dahulu.'
            ]);
            exit();
        }

        $jadwalBpjs = [];
        $hariDipulihkan = [];
        foreach ($jadwalList as $j) {
            $hk = strtoupper(trim($j['hari_kerja']));
            $dayNum = $this->_hariKeNomorBpjs($hk);
            if ($dayNum >= 1 && $dayNum <= 7) {
                $jamMulai = substr($j['jam_mulai'], 0, 5);
                $jamSelesai = substr($j['jam_selesai'], 0, 5);
                $jadwalBpjs[] = [
                    'hari' => $dayNum,
                    'buka' => $jamMulai,
                    'tutup' => $jamSelesai
                ];
                $hariDipulihkan[] = $hk;
            }
        }

        if (empty($jadwalBpjs)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Master jadwal SIMRS tidak berisi jam praktek yang valid untuk dipulihkan.'
            ]);
            exit();
        }

        list($resCode, $resMsg) = $this->_kirimJadwalBpjs($kd_dokter, $kd_poli, $jadwalBpjs);

        if ($resCode == 200 || $resCode == 1) {
            echo json_encode([
                'status' => 'success',
                'code' => 200,
                'message' => "Jadwal normal dokter {$dokterrs['nm_dokter_bpjs']} berhasil DIPULIHKAN ke server BPJS HFIS (" . count($jadwalBpjs) . " hari: " . implode(', ', array_unique($hariDipulihkan)) . ").",
                'count' => count($jadwalBpjs),
                'hari' => array_unique($hariDipulihkan)
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Gagal memulihkan jadwal ke server BPJS: ' . $resMsg
            ]);
        }
        exit();
    }

    public function getCutiDokter()
    {
        $this->_initCutiTable();
        $this->_addHeaderFiles();

        $dokter = $this->db('maping_dokter_dpjpvclaim')->asc('nm_dokter_bpjs')->toArray();
        $poli = $this->db('maping_poli_bpjs')
            ->select(['kd_poli_bpjs', 'nm_poli_bpjs'])
            ->group('kd_poli_bpjs')
            ->asc('nm_poli_bpjs')
            ->toArray();

        $cutiList = $this->db('mlite_bridging_hfis_cuti')->desc('id')->toArray();

        return $this->draw('cuti.dokter.html', [
            'dokter' => htmlspecialchars_array($dokter),
            'poli' => htmlspecialchars_array($poli),
            'cuti_list' => htmlspecialchars_array($cutiList),
            'today' => date('Y-m-d')
        ]);
    }

    public function postSimpanCutiDokter()
    {
        header('Content-Type: application/json');
        $this->_initCutiTable();

        $kd_dokter = $_POST['kd_dokter'] ?? '';
        $kd_poli = $_POST['kd_poli'] ?? '';
        $tgl_mulai = $_POST['tgl_mulai'] ?? '';
        $tgl_selesai = $_POST['tgl_selesai'] ?? '';
        $alasan = $_POST['alasan'] ?? 'Cuti Tahunan';
        $ada_pengganti = isset($_POST['ada_pengganti']) ? intval($_POST['ada_pengganti']) : 0;
        $kd_dokter_pengganti = $_POST['kd_dokter_pengganti'] ?? '';

        if (empty($kd_dokter) || empty($kd_poli) || empty($tgl_mulai) || empty($tgl_selesai)) {
            echo json_encode(['status' => 'error', 'message' => 'Dokter, Poliklinik, dan Rentang Tanggal Cuti wajib diisi lengkap.']);
            exit();
        }

        if (strtotime($tgl_selesai) < strtotime($tgl_mulai)) {
            echo json_encode(['status' => 'error', 'message' => 'Tanggal Selesai Cuti tidak boleh mendahului Tanggal Mulai Cuti.']);
            exit();
        }

        $docRow = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
        $poliRow = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->oneArray();

        $nm_dokter = $docRow ? $docRow['nm_dokter_bpjs'] : $kd_dokter;
        $nm_poli = $poliRow ? $poliRow['nm_poli_bpjs'] : $kd_poli;

        $nm_pengganti = null;
        if ($ada_pengganti && !empty($kd_dokter_pengganti)) {
            $docP = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter_pengganti)->oneArray();
            $nm_pengganti = $docP ? $docP['nm_dokter_bpjs'] : $kd_dokter_pengganti;
        }

        $this->db('mlite_bridging_hfis_cuti')->save([
            'kd_dokter_bpjs' => $kd_dokter,
            'nm_dokter_bpjs' => $nm_dokter,
            'kd_poli_bpjs' => $kd_poli,
            'nm_poli_bpjs' => $nm_poli,
            'tgl_mulai' => $tgl_mulai,
            'tgl_selesai' => $tgl_selesai,
            'alasan' => $alasan,
            'ada_pengganti' => $ada_pengganti ? '1' : '0',
            'kd_dokter_pengganti' => $ada_pengganti ? $kd_dokter_pengganti : null,
            'nm_dokter_pengganti' => $ada_pengganti ? $nm_pengganti : null,
            'status' => 'aktif'
        ]);

        // CUTI TIDAK LAGI MENGUBAH TEMPLATE MINGGUAN BPJS.
        // API updatejadwaldokter menerima template mingguan, sehingga "menutup hari ini"
        // berarti menutup hari tersebut untuk SEMUA minggu berikutnya. Sebagai gantinya:
        // - cuti dicatat lokal,
        // - KuotaDokterService::cek() menolak pendaftaran pasien pada tanggal cuti,
        // - template BPJS dibiarkan utuh; penutupan Mobile JKN pada tanggal cuti
        //   dilakukan lewat menu Libur Dokter di portal HFIS.
        $pesanBpjs = ' Pendaftaran pasien (BPJS maupun umum) pada tanggal cuti otomatis DITOLAK oleh SIMRS. '
            . 'Template jadwal mingguan BPJS sengaja TIDAK diubah dari menu ini agar hari praktek minggu lain tidak ikut hilang.';
        $today = date('Y-m-d');
        if ($today >= $tgl_mulai && $today <= $tgl_selesai && !$ada_pengganti) {
            $pesanBpjs .= ' Cuti mencakup HARI INI: agar pendaftaran Mobile JKN juga berhenti, atur Libur Dokter hari ini di portal HFIS.';
        }

        echo json_encode([
            'status' => 'success',
            'message' => "Jadwal cuti dokter {$nm_dokter} periode {$tgl_mulai} s/d {$tgl_selesai} berhasil dicatat di SIMRS.{$pesanBpjs}"
        ]);
        exit();
    }

    public function postAkhiriCutiDokter()
    {
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $pulihkan_ke_bpjs = isset($_POST['pulihkan']) ? intval($_POST['pulihkan']) : 1;

        $cuti = $this->db('mlite_bridging_hfis_cuti')->where('id', $id)->oneArray();
        if (!$cuti) {
            echo json_encode(['status' => 'error', 'message' => 'Data cuti tidak ditemukan.']);
            exit();
        }

        $this->db('mlite_bridging_hfis_cuti')->where('id', $id)->update(['status' => 'selesai']);

        $pesanPulihkan = "";
        if ($pulihkan_ke_bpjs) {
            $kd_dokter = $cuti['kd_dokter_bpjs'];
            $kd_poli = $cuti['kd_poli_bpjs'];
            $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
            $polirsList = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->toArray();
            $kd_poli_rs_list = array_values(array_filter(array_column($polirsList, 'kd_poli_rs')));
            if (empty($kd_poli_rs_list)) $kd_poli_rs_list = [$kd_poli];

            if ($dokterrs) {
                $jadwalList = $this->db('jadwal')
                    ->where('kd_dokter', $dokterrs['kd_dokter'])
                    ->where('kd_poli', 'IN', $kd_poli_rs_list)
                    ->toArray();

                $jadwalBpjs = [];
                foreach ($jadwalList as $j) {
                    $n = $this->_hariKeNomorBpjs($j['hari_kerja']);
                    if ($n >= 1) {
                        $jadwalBpjs[] = ['hari' => $n, 'buka' => substr($j['jam_mulai'], 0, 5), 'tutup' => substr($j['jam_selesai'], 0, 5)];
                    }
                }
                if (!empty($jadwalBpjs)) {
                    list($pCode, $pMsg) = $this->_kirimJadwalBpjs($kd_dokter, $kd_poli, $jadwalBpjs);
                    $pesanPulihkan = in_array((int) $pCode, [200, 1], true)
                        ? " Jadwal dokter normal berhasil dipulihkan kembali ke server BPJS HFIS."
                        : " Gagal memulihkan jadwal ke BPJS: {$pMsg}";
                }
            }
        }

        echo json_encode([
            'status' => 'success',
            'message' => "Masa cuti dokter {$cuti['nm_dokter_bpjs']} berhasil diselesaikan.{$pesanPulihkan}"
        ]);
        exit();
    }

    public function postBatalkanCutiDokter()
    {
        header('Content-Type: application/json');
        $id = intval($_POST['id'] ?? 0);
        $pulihkan_ke_bpjs = isset($_POST['pulihkan']) ? intval($_POST['pulihkan']) : 1;

        $cuti = $this->db('mlite_bridging_hfis_cuti')->where('id', $id)->oneArray();
        if (!$cuti) {
            echo json_encode(['status' => 'error', 'message' => 'Data cuti tidak ditemukan.']);
            exit();
        }

        $this->db('mlite_bridging_hfis_cuti')->where('id', $id)->update(['status' => 'dibatalkan']);

        $pesanPulihkan = "";
        if ($pulihkan_ke_bpjs) {
            $kd_dokter = $cuti['kd_dokter_bpjs'];
            $kd_poli = $cuti['kd_poli_bpjs'];
            $dokterrs = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter)->oneArray();
            $polirsList = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli)->toArray();
            $kd_poli_rs_list = array_values(array_filter(array_column($polirsList, 'kd_poli_rs')));
            if (empty($kd_poli_rs_list)) $kd_poli_rs_list = [$kd_poli];

            if ($dokterrs) {
                $jadwalList = $this->db('jadwal')
                    ->where('kd_dokter', $dokterrs['kd_dokter'])
                    ->where('kd_poli', 'IN', $kd_poli_rs_list)
                    ->toArray();

                $jadwalBpjs = [];
                foreach ($jadwalList as $j) {
                    $n = $this->_hariKeNomorBpjs($j['hari_kerja']);
                    if ($n >= 1) {
                        $jadwalBpjs[] = ['hari' => $n, 'buka' => substr($j['jam_mulai'], 0, 5), 'tutup' => substr($j['jam_selesai'], 0, 5)];
                    }
                }
                if (!empty($jadwalBpjs)) {
                    list($pCode, $pMsg) = $this->_kirimJadwalBpjs($kd_dokter, $kd_poli, $jadwalBpjs);
                    $pesanPulihkan = in_array((int) $pCode, [200, 1], true)
                        ? " Jadwal dokter normal berhasil dipulihkan kembali ke server BPJS HFIS."
                        : " Gagal memulihkan jadwal ke BPJS: {$pMsg}";
                }
            }
        }

        echo json_encode([
            'status' => 'success',
            'message' => "Pengajuan cuti dokter {$cuti['nm_dokter_bpjs']} berhasil DIBATALKAN.{$pesanPulihkan}"
        ]);
        exit();
    }

    public function getLihatHfis()
    {
        $this->_addHeaderFiles();
        $poli = $this->db('maping_poli_bpjs')
            ->select(['kd_poli_bpjs', 'nm_poli_bpjs'])
            ->group('kd_poli_bpjs')
            ->asc('nm_poli_bpjs')
            ->toArray();
        return $this->draw('jadwal.hfis.html', [
            'poli' => htmlspecialchars_array($poli),
            'tgl_default' => date('Y-m-d')
        ]);
    }

    public function anyHfis()
    {
        header('Content-Type: application/json');
        $kodepoli = $_POST['poli'] ?? '';
        $tanggal = $_POST['tgl'] ?? date('Y-m-d');

        if (empty($kodepoli)) {
            echo json_encode(['status' => 'error', 'code' => 400, 'message' => 'Poliklinik BPJS belum dipilih.']);
            exit();
        }

        if (empty($this->consid) || empty($this->secretkey) || empty($this->bpjsurl)) {
            echo json_encode(['status' => 'error', 'code' => 500, 'message' => 'Kredensial BPJS Antrean (ConsID / SecretKey / URL) belum diisi di Pengaturan JKN Mobile.']);
            exit();
        }

        date_default_timezone_set('UTC');
        $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
        $key = $this->consid . $this->secretkey . $tStamp;
        date_default_timezone_set($this->settings->get('settings.timezone') ?: 'Asia/Jakarta');

        $url = $this->bpjsurl . 'jadwaldokter/kodepoli/' . $kodepoli . '/tanggal/' . $tanggal;
        $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
        $json = json_decode($output, true);

        $code = $json['metadata']['code'] ?? 500;
        $message = $json['metadata']['message'] ?? ($output ?: 'Tidak ada balasan dari server BPJS');
        $data = [];

        if ($code == '200' && !empty($json['response'])) {
            $stringDecrypt = stringDecrypt($key, $json['response']);
            if (!empty($stringDecrypt)) {
                $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent($stringDecrypt);
                $data = json_decode($decompress, true);
                if (!is_array($data)) {
                    $data = [];
                }
            }

            // Hitung kuota dan ambil daftar pasien yang sudah terdaftar di BPJS & SIMRS
            if (is_array($data) && count($data) > 0) {
                try {
                    $mapPoli = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kodepoli)->toArray();
                    $list_kd_poli_rs = array_values(array_filter(array_column($mapPoli, 'kd_poli_rs')));

                    // 1. Tarik antrean resmi yang sudah terdaftar di Server BPJS untuk tanggal tersebut
                    $bpjs_antrean_by_dokter = [];
                    try {
                        $urlAntrean = $this->bpjsurl . 'antrean/pendaftaran/tanggal/' . $tanggal;
                        $outAntrean = BpjsService::get($urlAntrean, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
                        $jsonAntrean = json_decode($outAntrean, true);
                        if (!empty($jsonAntrean['response'])) {
                            $decAntrean = stringDecrypt($key, $jsonAntrean['response']);
                            if (!empty($decAntrean)) {
                                $decompAntrean = \LZCompressor\LZString::decompressFromEncodedURIComponent($decAntrean);
                                $listAntrean = json_decode($decompAntrean, true);
                                if (is_array($listAntrean)) {
                                    foreach ($listAntrean as $ba) {
                                        $st = strtolower($ba['status'] ?? '');
                                        if ($st === 'batal' || $st === 'batal antrean' || $st === 'batal_antrean') {
                                            continue;
                                        }
                                        $kd_dok = (string)($ba['kodedokter'] ?? '');
                                        if ($kd_dok !== '') {
                                            $bpjs_antrean_by_dokter[$kd_dok][] = $ba;
                                            $kd_dok_trim = ltrim($kd_dok, '0');
                                            if ($kd_dok_trim !== '' && $kd_dok_trim !== $kd_dok) {
                                                $bpjs_antrean_by_dokter[$kd_dok_trim][] = $ba;
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    } catch (\Throwable $eAntrean) {
                        error_log("bridging_hfis anyHfis fetch antrean BPJS error: " . $eAntrean->getMessage());
                    }

                    foreach ($data as &$item) {
                        $kd_dokter_bpjs = (string)($item['kodedokter'] ?? '');
                        $nm_dokter_hfis = $item['namadokter'] ?? '';

                        // Pencarian mapping dokter dengan beberapa skema fallback
                        $mapDokter = null;
                        $kd_dokter_rs = null;

                        // Skema 1: Kode BPJS persis
                        if ($kd_dokter_bpjs !== '') {
                            $mapDokter = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter_bpjs)->oneArray();
                        }
                        // Skema 2: Kode BPJS tanpa leading zero
                        if (!$mapDokter && $kd_dokter_bpjs !== '') {
                            $kd_dok_trim = ltrim($kd_dokter_bpjs, '0');
                            if ($kd_dok_trim !== '' && $kd_dok_trim !== $kd_dokter_bpjs) {
                                $mapDokter = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dok_trim)->oneArray();
                            }
                        }
                        // Skema 3: Kode BPJS cocok dengan kd_dokter RS
                        if (!$mapDokter && $kd_dokter_bpjs !== '') {
                            $mapDokter = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $kd_dokter_bpjs)->oneArray();
                        }
                        // Skema 4: Pencocokan nama dokter jika kode belum terpetakan
                        if (!$mapDokter && !empty($nm_dokter_hfis)) {
                            $clean = preg_replace('/^(drg\.|dr\.|prof\.|drg\s+|dr\s+)/i', '', $nm_dokter_hfis);
                            $clean = preg_replace('/,.*$/', '', $clean);
                            $words = array_values(array_filter(preg_split('/[\s,\.]+/', $clean), function($w) {
                                return strlen($w) >= 3 && !in_array(strtoupper($w), ['SP', 'KG', 'BM', 'PROS', 'PERIO', 'KGA', 'ORT', 'RAD', 'KES', 'MARS', 'DRG', 'DR']);
                            }));
                            if (!empty($words)) {
                                $q = $this->db('maping_dokter_dpjpvclaim');
                                foreach ($words as $w) {
                                    $q->like('nm_dokter_bpjs', '%' . $w . '%');
                                }
                                $mapDokter = $q->oneArray();

                                if (!$mapDokter) {
                                    $q2 = $this->db('dokter');
                                    foreach ($words as $w) {
                                        $q2->like('nm_dokter', '%' . $w . '%');
                                    }
                                    $dRow = $q2->oneArray();
                                    if ($dRow) {
                                        $kd_dokter_rs = $dRow['kd_dokter'];
                                    }
                                }
                            }
                        }

                        if ($mapDokter) {
                            $kd_dokter_rs = $mapDokter['kd_dokter'];
                        }

                        $item['kd_dokter_rs'] = $kd_dokter_rs;
                        $item['kd_poli_rs'] = !empty($list_kd_poli_rs) ? $list_kd_poli_rs[0] : '';
                        $item['nm_dokter_rs'] = $mapDokter ? $mapDokter['nm_dokter_bpjs'] : ($nm_dokter_hfis ?: '');

                        $pasien_final = [];
                        $tracked_rms = [];
                        $tracked_bookings = [];

                        // 1. Ambil dari server BPJS Antrean jika ada antrean terdaftar untuk dokter ini
                        $candidates_bpjs = [];
                        if (isset($bpjs_antrean_by_dokter[$kd_dokter_bpjs])) {
                            $candidates_bpjs = array_merge($candidates_bpjs, $bpjs_antrean_by_dokter[$kd_dokter_bpjs]);
                        }
                        $kd_dok_trim = ltrim($kd_dokter_bpjs, '0');
                        if ($kd_dok_trim !== '' && isset($bpjs_antrean_by_dokter[$kd_dok_trim])) {
                            $candidates_bpjs = array_merge($candidates_bpjs, $bpjs_antrean_by_dokter[$kd_dok_trim]);
                        }

                        $unique_bpjs = [];
                        foreach ($candidates_bpjs as $cb) {
                            $kb = $cb['kodebooking'] ?? '';
                            if ($kb !== '' && !isset($unique_bpjs[$kb])) {
                                $unique_bpjs[$kb] = $cb;
                            }
                        }

                        foreach ($unique_bpjs as $kb => $ba) {
                            $norm = $ba['norekammedis'] ?? '';
                            $noka = $ba['nokapst'] ?? '';
                            $nik = $ba['nik'] ?? '';
                            $pName = '';

                            if (!empty($norm)) {
                                $pRow = $this->db('pasien')->where('no_rkm_medis', $norm)->oneArray();
                                if ($pRow) {
                                    $pName = $pRow['nm_pasien'];
                                }
                            }
                            if (empty($pName) && !empty($noka)) {
                                $pRow = $this->db('pasien')->where('no_peserta', $noka)->oneArray();
                                if ($pRow) {
                                    $pName = $pRow['nm_pasien'];
                                    if (empty($norm)) $norm = $pRow['no_rkm_medis'];
                                }
                            }
                            if (empty($pName) && !empty($nik)) {
                                $pRow = $this->db('pasien')->where('no_ktp', $nik)->oneArray();
                                if ($pRow) {
                                    $pName = $pRow['nm_pasien'];
                                    if (empty($norm)) $norm = $pRow['no_rkm_medis'];
                                }
                            }
                            if (empty($pName)) {
                                $pName = !empty($ba['namapasien']) ? $ba['namapasien'] : ('Peserta BPJS (' . ($noka ?: ($norm ?: $kb)) . ')');
                            }

                            $no_reg = !empty($ba['noantrean']) ? $ba['noantrean'] : (!empty($ba['angkaantrean']) ? $ba['angkaantrean'] : $kb);
                            $raw_jam = !empty($ba['estimasidilayani']) ? $ba['estimasidilayani'] : (!empty($ba['jampraktek']) ? $ba['jampraktek'] : '-');
                            $jam = $raw_jam;
                            if (is_numeric($raw_jam) && strlen((string)$raw_jam) >= 12) {
                                $jam = date('H:i', intval($raw_jam / 1000));
                            }

                            // Tentukan status pasien baru vs lama
                            $is_baru = false;
                            if (empty($norm) || $norm === '-') {
                                $is_baru = true;
                            } elseif (isset($ba['pasienbaru']) && ($ba['pasienbaru'] == 1 || $ba['pasienbaru'] === '1')) {
                                $is_baru = true;
                            } else {
                                $cntPrev = $this->db('reg_periksa')->where('no_rkm_medis', $norm)->where('tgl_registrasi', '<', $tanggal)->count();
                                $is_baru = ($cntPrev == 0);
                            }

                            // Cek apakah sudah hadir di SIMRS pada tanggal ini
                            $is_hadir = false;
                            $jam_hadir = '-';
                            $status_label = $ba['status'] ?? 'Belum dilayani';
                            $no_rawat = '-';

                            if (!empty($norm) && $norm !== '-') {
                                $regCek = $this->db('reg_periksa')->where('no_rkm_medis', $norm)->where('tgl_registrasi', $tanggal)->oneArray();
                                if ($regCek) {
                                    $is_hadir = true;
                                    $jam_hadir = substr($regCek['jam_reg'], 0, 5);
                                    $no_rawat = $regCek['no_rawat'];
                                    if ($regCek['stts'] === 'Sudah') {
                                        $status_label = 'Selesai Dilayani';
                                    } elseif ($regCek['stts'] === 'Batal') {
                                        $status_label = 'Batal';
                                    } else {
                                        $status_label = 'Hadir (Check-In)';
                                    }
                                }
                            }

                            if (!$is_hadir && !empty($kb)) {
                                $t3 = $this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kb)->where('taskid', 3)->oneArray();
                                if ($t3 && !empty($t3['waktu'])) {
                                    $is_hadir = true;
                                    $jam_hadir = date('H:i', intval($t3['waktu'] / 1000));
                                    $status_label = 'Hadir (Check-In)';
                                }
                            }

                            $pasien_final[] = [
                                'no_reg' => $no_reg,
                                'no_rawat' => $no_rawat,
                                'no_rkm_medis' => $norm ?: '-',
                                'nm_pasien' => $pName,
                                'png_jawab' => 'BPJS Kesehatan',
                                'jam' => $jam,
                                'raw_jam' => $raw_jam,
                                'status' => $status_label,
                                'is_hadir' => $is_hadir,
                                'jam_hadir' => $jam_hadir,
                                'is_pasien_baru' => $is_baru,
                                'tipe' => $is_hadir ? 'Registrasi Hari H (Hadir)' : 'Mobile JKN (BPJS)',
                                'sumber' => !empty($ba['sumberdata']) ? $ba['sumberdata'] : 'Mobile JKN (BPJS)',
                                'kodebooking' => $kb,
                                'kd_dokter' => $kd_dokter_rs,
                                'kd_poli' => !empty($list_kd_poli_rs) ? $list_kd_poli_rs[0] : ''
                            ];

                            $tracked_bookings[$kb] = true;
                            if (!empty($norm) && $norm !== '-') {
                                $tracked_rms[$norm] = true;
                            }
                        }

                        // 2. Ambil dari booking_registrasi SIMRS (Mobile JKN ke pasien_final, SIMRS Online/Surat Kontrol dipisah ke pasien_simrs_online)
                        $pasien_simrs_online = [];
                        if ($kd_dokter_rs) {
                            $qBook = $this->db('booking_registrasi')
                                ->leftJoin('pasien', 'pasien.no_rkm_medis = booking_registrasi.no_rkm_medis')
                                ->leftJoin('penjab', 'penjab.kd_pj = booking_registrasi.kd_pj')
                                ->select([
                                    'no_reg' => 'booking_registrasi.no_reg',
                                    'no_rawat' => "'-'",
                                    'no_rkm_medis' => 'booking_registrasi.no_rkm_medis',
                                    'nm_pasien' => 'pasien.nm_pasien',
                                    'no_peserta' => 'pasien.no_peserta',
                                    'png_jawab' => 'penjab.png_jawab',
                                    'jam' => 'booking_registrasi.jam_booking',
                                    'status' => 'booking_registrasi.status',
                                    'kd_poli' => 'booking_registrasi.kd_poli'
                                ])
                                ->where('booking_registrasi.tanggal_periksa', $tanggal)
                                ->where('booking_registrasi.kd_dokter', $kd_dokter_rs)
                                ->where('booking_registrasi.status', '!=', 'Batal');

                            if (!empty($list_kd_poli_rs)) {
                                $qBook->in('booking_registrasi.kd_poli', array_merge($list_kd_poli_rs, [$kodepoli]));
                            }
                            $pasien_booking = $qBook->asc('booking_registrasi.no_reg')->toArray();

                            foreach ($pasien_booking as $pb) {
                                $rm = $pb['no_rkm_medis'] ?? '';
                                if (!empty($rm) && isset($tracked_rms[$rm])) {
                                    continue;
                                }

                                $ref = $this->db('mlite_antrian_referensi')
                                    ->where('no_rkm_medis', $rm)
                                    ->where('tanggal_periksa', $tanggal)
                                    ->oneArray();
                                if (!$ref && !empty($pb['no_peserta']) && $pb['no_peserta'] !== '0') {
                                    $ref = $this->db('mlite_antrian_referensi')
                                        ->where('nomor_kartu', $pb['no_peserta'])
                                        ->where('tanggal_periksa', $tanggal)
                                        ->oneArray();
                                }

                                // Lewati jika referensi BPJS sudah berstatus Batal
                                if ($ref && ($ref['status_kirim'] ?? '') === 'Batal') {
                                    continue;
                                }

                                $kb = $ref['kodebooking'] ?? '';
                                if (!empty($kb) && isset($tracked_bookings[$kb])) {
                                    continue;
                                }

                                $cntPrev = $this->db('reg_periksa')->where('no_rkm_medis', $rm)->where('tgl_registrasi', '<', $tanggal)->count();
                                $is_baru = ($cntPrev == 0);

                                $raw_jam = $pb['jam'] ?? '-';
                                $jam = $raw_jam;
                                if (is_numeric($raw_jam) && strlen((string)$raw_jam) >= 12) {
                                    $jam = date('H:i', intval($raw_jam / 1000));
                                }

                                $is_hadir = ($pb['status'] === 'Terdaftar');
                                $jam_hadir = $is_hadir ? substr($pb['jam'] ?? '', 0, 5) : '-';

                                $pb['tipe'] = $ref ? 'Mobile JKN (BPJS)' : 'Booking Online';
                                $pb['sumber'] = $ref ? 'Mobile JKN (BPJS)' : 'SIMRS Online';
                                $pb['kodebooking'] = $kb;
                                $pb['png_jawab'] = $pb['png_jawab'] ?: 'Umum / BPJS';
                                $pb['nm_pasien'] = $pb['nm_pasien'] ?: ('Pasien RM ' . $rm);
                                $pb['jam'] = $jam;
                                $pb['raw_jam'] = $raw_jam;
                                $pb['is_hadir'] = $is_hadir;
                                $pb['jam_hadir'] = $jam_hadir;
                                $pb['status'] = $is_hadir ? 'Hadir (Check-In)' : 'Belum Datang';
                                $pb['is_pasien_baru'] = $is_baru;
                                $pb['kd_dokter'] = $kd_dokter_rs;
                                $pb['kd_poli'] = !empty($list_kd_poli_rs) ? $list_kd_poli_rs[0] : '';

                                if ($ref) {
                                    $pasien_final[] = $pb;
                                    if (!empty($rm)) $tracked_rms[$rm] = true;
                                    if (!empty($kb)) $tracked_bookings[$kb] = true;
                                } else {
                                    $pasien_simrs_online[] = $pb;
                                }
                            }
                        }

                        // 3. Ambil dari reg_periksa (pasien hari H / yang sudah datang registrasi)
                        if ($kd_dokter_rs) {
                            $qReg = $this->db('reg_periksa')
                                ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                                ->leftJoin('penjab', 'penjab.kd_pj = reg_periksa.kd_pj')
                                ->select([
                                    'no_reg' => 'reg_periksa.no_reg',
                                    'no_rawat' => 'reg_periksa.no_rawat',
                                    'no_rkm_medis' => 'reg_periksa.no_rkm_medis',
                                    'nm_pasien' => 'pasien.nm_pasien',
                                    'png_jawab' => 'penjab.png_jawab',
                                    'jam' => 'reg_periksa.jam_reg',
                                    'status' => 'reg_periksa.stts'
                                ])
                                ->where('reg_periksa.tgl_registrasi', $tanggal)
                                ->where('reg_periksa.kd_dokter', $kd_dokter_rs)
                                ->where('reg_periksa.stts', '!=', 'Batal');

                            if (!empty($list_kd_poli_rs)) {
                                $qReg->in('reg_periksa.kd_poli', $list_kd_poli_rs);
                            }
                            $pasien_reg = $qReg->asc('reg_periksa.no_reg')->toArray();

                            foreach ($pasien_reg as $pr) {
                                $rm = $pr['no_rkm_medis'] ?? '';
                                $jam_hadir = substr($pr['jam'], 0, 5);
                                $sttsLabel = 'Hadir (Check-In)';
                                if ($pr['status'] === 'Sudah') {
                                    $sttsLabel = 'Selesai Dilayani';
                                } elseif ($pr['status'] === 'Batal') {
                                    $sttsLabel = 'Batal';
                                }

                                if (!empty($rm) && isset($tracked_rms[$rm])) {
                                    foreach ($pasien_final as &$pf) {
                                        if (($pf['no_rkm_medis'] ?? '') === $rm) {
                                            $pf['no_rawat'] = $pr['no_rawat'];
                                            $pf['no_reg'] = $pr['no_reg'];
                                            $pf['jam_hadir'] = $jam_hadir;
                                            $pf['status'] = $sttsLabel;
                                            $pf['is_hadir'] = true;
                                            if (($pf['tipe'] ?? '') !== 'Mobile JKN (BPJS)' && strpos($pf['sumber'] ?? '', 'Mobile JKN') === false) {
                                                $pf['tipe'] = 'Registrasi Hari H (Hadir)';
                                            }
                                            break;
                                        }
                                    }
                                } else {
                                    $cntPrev = $this->db('reg_periksa')->where('no_rkm_medis', $rm)->where('tgl_registrasi', '<', $tanggal)->count();
                                    $is_baru = ($cntPrev == 0);

                                    $pr['tipe'] = 'Registrasi Hari H (Hadir)';
                                    $pr['sumber'] = 'Loket / Mandiri RS';
                                    $pr['kodebooking'] = '';
                                    $pr['png_jawab'] = $pr['png_jawab'] ?: 'Umum / BPJS';
                                    $pr['nm_pasien'] = $pr['nm_pasien'] ?: ('Pasien RM ' . $rm);
                                    $pr['is_hadir'] = true;
                                    $pr['jam_hadir'] = $jam_hadir;
                                    $pr['status'] = $sttsLabel;
                                    $pr['is_pasien_baru'] = $is_baru;
                                    $pr['kd_dokter'] = $kd_dokter_rs;
                                    $pr['kd_poli'] = !empty($list_kd_poli_rs) ? $list_kd_poli_rs[0] : '';
                                    $pasien_final[] = $pr;
                                    if (!empty($rm)) $tracked_rms[$rm] = true;
                                }
                            }
                        }

                        // Filter pasien_simrs_online agar pasien yang sudah hadir di reg_periksa tidak tampil ganda
                        if (!empty($pasien_simrs_online)) {
                            $pasien_simrs_online = array_values(array_filter($pasien_simrs_online, function ($so) use ($tracked_rms) {
                                $srm = $so['no_rkm_medis'] ?? '';
                                return ($srm === '' || !isset($tracked_rms[$srm]));
                            }));
                        }

                        $kuota_bpjs = intval($item['kapasitaspasien'] ?? 0);
                        $terdaftar = count($pasien_final);
                        $sisa_kuota = max(0, $kuota_bpjs - $terdaftar);

                        $item['kuota_bpjs'] = $kuota_bpjs;
                        $item['terdaftar'] = $terdaftar;
                        $item['sisa_kuota'] = $sisa_kuota;
                        $item['pasien_list'] = $pasien_final;
                        $item['pasien_simrs_online'] = $pasien_simrs_online;
                    }
                } catch (\Throwable $e) {
                    // Fallback jika query lokal gagal, tetap tampilkan jadwal BPJS
                    foreach ($data as &$item) {
                        $kuota_bpjs = intval($item['kapasitaspasien'] ?? 0);
                        $item['kuota_bpjs'] = $kuota_bpjs;
                        $item['terdaftar'] = 0;
                        $item['sisa_kuota'] = $kuota_bpjs;
                        $item['pasien_list'] = [];
                    }
                }
            }
        }

        echo json_encode([
            'status' => ($code == '200') ? 'success' : 'error',
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'tanggal' => $tanggal,
            'kodepoli' => $kodepoli
        ]);
        exit();
    }

    public function postTandaiHadirPasien()
    {
        header('Content-Type: application/json');
        $kodebooking = trim($_POST['kodebooking'] ?? '');
        $norm = trim($_POST['no_rkm_medis'] ?? '');
        $tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));
        $kd_dokter = trim($_POST['kd_dokter'] ?? '');
        $kd_poli = trim($_POST['kd_poli'] ?? '');
        $no_reg = trim($_POST['no_reg'] ?? '1');

        if (empty($norm) || $norm === '-') {
            if (!empty($kodebooking)) {
                $ref = $this->db('mlite_antrian_referensi')->where('kodebooking', $kodebooking)->oneArray();
                if ($ref && !empty($ref['no_rkm_medis'])) {
                    $norm = $ref['no_rkm_medis'];
                }
            }
        }

        if (empty($norm) || $norm === '-') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Pasien belum memiliki No. Rekam Medis (RM) di SIMRS. Harap daftarkan identitas pasien baru terlebih dahulu di loket admisi pendaftaran.'
            ]);
            exit();
        }

        $pasien = $this->db('pasien')->where('no_rkm_medis', $norm)->oneArray();
        if (!$pasien) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Data pasien dengan No. RM ' . $norm . ' tidak ditemukan di database SIMRS.'
            ]);
            exit();
        }

        $now_time = date('H:i:s');

        // Cek apakah sudah ada di reg_periksa
        $reg = $this->db('reg_periksa')
            ->where('no_rkm_medis', $norm)
            ->where('tgl_registrasi', $tanggal)
            ->oneArray();

        if (!$reg) {
            $booking = $this->db('booking_registrasi')
                ->where('no_rkm_medis', $norm)
                ->where('tanggal_periksa', $tanggal)
                ->oneArray();

            if ($booking) {
                if (empty($kd_dokter)) $kd_dokter = $booking['kd_dokter'];
                if (empty($kd_poli)) $kd_poli = $booking['kd_poli'];
                if (empty($no_reg) || $no_reg === '1') $no_reg = $booking['no_reg'];
            }

            $tglLahirStr = $pasien['tgl_lahir'] ?? '';
            $umur = "0";
            $sttsumur = "Th";
            if (!empty($tglLahirStr) && $tglLahirStr !== '0000-00-00') {
                $diff = (new \DateTime(date('Y-m-d')))->diff(new \DateTime($tglLahirStr));
                if ($diff->y > 0) { $umur = (string)$diff->y; $sttsumur = "Th"; }
                elseif ($diff->m > 0) { $umur = (string)$diff->m; $sttsumur = "Bl"; }
                else { $umur = (string)$diff->d; $sttsumur = "Hr"; }
            }

            $cntPrev = $this->db('reg_periksa')->where('no_rkm_medis', $norm)->where('tgl_registrasi', '<', $tanggal)->count();
            $stts_daftar = ($cntPrev == 0) ? 'Baru' : 'Lama';

            $no_rawat = $this->core->setNoRawat($tanggal);

            $this->db('reg_periksa')->save([
                'no_reg' => $no_reg,
                'no_rawat' => $no_rawat,
                'tgl_registrasi' => $tanggal,
                'jam_reg' => $now_time,
                'kd_dokter' => $kd_dokter,
                'no_rkm_medis' => $norm,
                'kd_poli' => $kd_poli,
                'p_jawab' => $pasien['namakeluarga'] ?? '-',
                'almt_pj' => $pasien['alamatpj'] ?? '-',
                'hubunganpj' => $pasien['keluarga'] ?? '-',
                'biaya_reg' => 0,
                'stts' => 'Belum',
                'stts_daftar' => $stts_daftar,
                'status_lanjut' => 'Ralan',
                'kd_pj' => $booking['kd_pj'] ?? ($pasien['kd_pj'] ?? 'BPJ'),
                'umurdaftar' => $umur,
                'sttsumur' => $sttsumur,
                'status_bayar' => 'Belum Bayar',
                'status_poli' => 'Lama'
            ]);

            if ($booking) {
                $this->db('booking_registrasi')
                    ->where('no_rkm_medis', $norm)
                    ->where('tanggal_periksa', $tanggal)
                    ->update(['status' => 'Terdaftar']);
            }
        } else {
            $no_reg = $reg['no_reg'];
        }

        // Catat kehadiran di mlite_antrian_loket dengan type Poli (tanpa timestamp mundur sintetis)
        $cekLok = $this->db('mlite_antrian_loket')->where('no_rkm_medis', $norm)->where('postdate', $tanggal)->oneArray();
        if (!$cekLok) {
            $this->db('mlite_antrian_loket')->save([
                'type' => 'Poli',
                'noantrian' => $no_reg,
                'postdate' => $tanggal,
                'start_time' => $now_time,
                'end_time' => $now_time,
                'no_rkm_medis' => $norm,
                'status' => 2
            ]);
        } else {
            $this->db('mlite_antrian_loket')->where('kd', $cekLok['kd'])->save([
                'end_time' => $now_time,
                'status' => 2
            ]);
        }

        // Simpan Task ID 3 (waktu check-in riil) jika ada kodebooking — tanpa rekayasa Task 1/2
        if (!empty($kodebooking)) {
            $nowMs = time() * 1000;
            if (!$this->db('mlite_antrian_referensi_taskid')->where('nomor_referensi', $kodebooking)->where('taskid', 3)->oneArray()) {
                $this->db('mlite_antrian_referensi_taskid')->save([
                    'tanggal_periksa' => $tanggal,
                    'nomor_referensi' => $kodebooking,
                    'taskid' => 3,
                    'waktu' => $nowMs,
                    'status' => 'Belum',
                    'keterangan' => 'Check-In Hadir HFIS'
                ]);
            }
        }

        echo json_encode([
            'status' => 'success',
            'message' => 'Pasien ' . $pasien['nm_pasien'] . ' (RM: ' . $norm . ') berhasil ditandai Hadir / Check-In pada pukul ' . substr($now_time, 0, 5) . '!',
            'jam_hadir' => substr($now_time, 0, 5)
        ]);
        exit();
    }

    public function postSalinJadwalHfis()
    {
        header('Content-Type: application/json');
        $kd_dokter_bpjs = $_POST['kodedokter'] ?? '';
        $kd_poli_bpjs = $_POST['kodepoli'] ?? '';
        $hari_bpjs = strtoupper(trim($_POST['hari'] ?? ''));
        $jadwal_jam = $_POST['jadwal'] ?? '';
        $kuota = intval($_POST['kuota'] ?? 0);

        $mapDokter = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter_bpjs)->oneArray();
        $mapPoli = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli_bpjs)->oneArray();

        if (!$mapDokter || !$mapPoli) {
            echo json_encode(['status' => 'error', 'message' => 'Mapping Dokter atau Poli tidak ditemukan di basis data SIMRS.']);
            exit();
        }

        $kd_dokter = $mapDokter['kd_dokter'];
        $kd_poli = $mapPoli['kd_poli_rs'];

        // Parse format e.g. "10:00-12:00"
        $jam_mulai = '08:00:00';
        $jam_selesai = '14:00:00';
        if (strpos($jadwal_jam, '-') !== false) {
            $parts = explode('-', $jadwal_jam, 2);
            $jm = trim($parts[0]);
            $js = trim($parts[1]);
            $jam_mulai = $jm . (strlen($jm) == 5 ? ':00' : '');
            $jam_selesai = $js . (strlen($js) == 5 ? ':00' : '');
        }

        $this->_replaceJadwalLokalSlot($kd_dokter, $kd_poli, $hari_bpjs, $jam_mulai, $jam_selesai, $kuota);

        echo json_encode([
            'status' => 'success',
            'message' => "Jadwal dokter {$mapDokter['nm_dokter_bpjs']} hari {$hari_bpjs} ({$jam_mulai} - {$jam_selesai}, Kuota: {$kuota}) berhasil disalin ke basis data SIMRS lokal!"
        ]);
        exit();
    }

    public function postSalinSemuaJadwalHfis()
    {
        header('Content-Type: application/json');
        $jsonData = file_get_contents('php://input');
        $data = json_decode($jsonData, true);
        $items = $data['items'] ?? [];
        $kodepoli = $data['kodepoli'] ?? '';

        if (empty($items)) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak ada data jadwal untuk disalin.']);
            exit();
        }

        $berhasil = 0;
        $gagal = 0;

        foreach ($items as $item) {
            $kd_dokter_bpjs = $item['kodedokter'] ?? '';
            $kd_poli_bpjs = $item['kodepoli'] ?? $kodepoli;
            $hari_bpjs = strtoupper(trim($item['namahari'] ?? $item['hari'] ?? ''));
            $jadwal_jam = $item['jadwal'] ?? '';
            $kuota = intval($item['kapasitaspasien'] ?? $item['kuota'] ?? 0);

            $mapDokter = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter_bpjs', $kd_dokter_bpjs)->oneArray();
            $mapPoli = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $kd_poli_bpjs)->oneArray();

            if (!$mapDokter || !$mapPoli) {
                $gagal++;
                continue;
            }

            $kd_dokter = $mapDokter['kd_dokter'];
            $kd_poli = $mapPoli['kd_poli_rs'];

            $jam_mulai = '08:00:00';
            $jam_selesai = '14:00:00';
            if (strpos($jadwal_jam, '-') !== false) {
                $parts = explode('-', $jadwal_jam, 2);
                $jm = trim($parts[0]);
                $js = trim($parts[1]);
                $jam_mulai = $jm . (strlen($jm) == 5 ? ':00' : '');
                $jam_selesai = $js . (strlen($js) == 5 ? ':00' : '');
            }

            $this->_replaceJadwalLokalSlot($kd_dokter, $kd_poli, $hari_bpjs, $jam_mulai, $jam_selesai, $kuota);
            $berhasil++;
        }

        echo json_encode([
            'status' => 'success',
            'message' => "Berhasil menyalin {$berhasil} jadwal dokter dari BPJS HFIS ke basis data SIMRS lokal!" . ($gagal > 0 ? " ({$gagal} dilewati karena dokter/poli belum di-mapping)." : "")
        ]);
        exit();
    }

    public function getJadwalDokter()
    {
        $this->_addHeaderFiles();
        $poli = $this->db('poliklinik')->where('status', '1')->asc('nm_poli')->toArray();
        $dokter = $this->db('dokter')->where('status', '1')->asc('nm_dokter')->toArray();
        return $this->draw('jadwal.dokter.html', [
            'poli' => htmlspecialchars_array($poli),
            'dokter' => htmlspecialchars_array($dokter)
        ]);
    }

    public function postListJadwalDokter()
    {
        header('Content-Type: application/json');
        $dr = $_POST['dr'] ?? '-';
        $poli = $_POST['poli'] ?? '-';
        $hari = $_POST['hari'] ?? '-';

        $query = $this->db('jadwal')
            ->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli');

        if ($dr != '-' && !empty($dr)) {
            $query->where('jadwal.kd_dokter', $dr);
        }
        if ($poli != '-' && !empty($poli)) {
            $query->where('jadwal.kd_poli', $poli);
        }
        if ($hari != '-' && !empty($hari)) {
            $query->where('jadwal.hari_kerja', $hari);
        }

        $rows = $query->asc('poliklinik.nm_poli')->asc('dokter.nm_dokter')->asc('jadwal.hari_kerja')->asc('jadwal.jam_mulai')->toArray();

        echo json_encode([
            'status' => 'success',
            'code' => 200,
            'count' => count($rows),
            'data' => $rows
        ]);
        exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES . '/bridging_hfis/js/admin/scripts.js');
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
        $this->core->addJS(url([ADMIN, 'bridging_hfis', 'javascript']), 'footer');
    }
}
