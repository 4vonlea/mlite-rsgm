<?php

namespace Plugins\Sirs;

use Systems\AdminModule;

class Admin extends AdminModule
{
    public function navigation()
    {
        return [
            'Kelola' => 'manage',
            'Top 10 Penyakit' => 'top10penyakit',
            'RL 3.5 - Kunjungan' => 'rl35kunjungan',
            'Pengaturan RL 3.5' => 'rl35pengaturan',
        ];
    }

    public function getManage()
    {
        $sub_modules = [
            ['name' => 'Top 10 Besar Penyakit', 'url' => url([ADMIN, 'sirs', 'top10penyakit']), 'icon' => 'bar-chart', 'desc' => 'Laporan 10 besar penyakit (diagnosa utama) dengan ekspor Excel format SIRS'],
            ['name' => 'RL 3.5 - Kunjungan', 'url' => url([ADMIN, 'sirs', 'rl35kunjungan']), 'icon' => 'users', 'desc' => 'Laporan kunjungan pasien per jenis kegiatan (Dalam/Luar Kota, Laki-laki/Perempuan) sesuai format SIRS'],
            ['name' => 'Pengaturan RL 3.5', 'url' => url([ADMIN, 'sirs', 'rl35pengaturan']), 'icon' => 'cogs', 'desc' => 'Pemetaan poliklinik ke Jenis Kegiatan SIRS dan penentuan kabupaten/kota rumah sakit'],
        ];

        return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyTop10Penyakit()
    {
        $this->_addHeaderFiles();

        $tgl_awal = isset_or($_POST['tgl_awal'], date('Y-m-01'));
        $tgl_akhir = isset_or($_POST['tgl_akhir'], date('Y-m-d'));
        $tipe = isset_or($_POST['tipe'], 'semua');
        if (!in_array($tipe, ['semua', 'Ralan', 'Ranap'], true)) {
            $tipe = 'semua';
        }

        $total = $this->_queryTotal($tgl_awal, $tgl_akhir, $tipe);
        $laporan = $this->_hitungPersen($this->_queryTop10($tgl_awal, $tgl_akhir, $tipe), $total);

        if (isset($_POST['export']) && $_POST['export'] == 'excel') {
            $jenis = ['semua' => 'Semua', 'Ralan' => 'Rawat Jalan', 'Ranap' => 'Rawat Inap'];

            return $this->_exportExcel($laporan, [
                'title' => 'LAPORAN 10 BESAR PENYAKIT (TOP 10)',
                'jenis' => 'Jenis Pelayanan : ' . $jenis[$tipe],
                'periode' => 'Periode : ' . date('d-m-Y', strtotime($tgl_awal)) . ' s.d ' . date('d-m-Y', strtotime($tgl_akhir)),
                'total' => $total,
                'filename' => 'Top_10_Penyakit_SIRS_' . $tipe . '_' . $tgl_awal . '_' . $tgl_akhir,
            ]);
        }

        return $this->draw('top10penyakit.html', [
            'laporan' => $laporan,
            'total' => $total,
            'tgl_awal' => $tgl_awal,
            'tgl_akhir' => $tgl_akhir,
            'tipe' => $tipe,
        ]);
    }

    private function _queryTop10($tgl_awal, $tgl_akhir, $tipe)
    {
        $query = $this->db('diagnosa_pasien')
            ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
            ->join('reg_periksa', 'reg_periksa.no_rawat = diagnosa_pasien.no_rawat')
            ->select([
                'diagnosa_pasien.kd_penyakit',
                'penyakit.nm_penyakit',
                'count(*) as jumlah'
            ])
            ->where('diagnosa_pasien.prioritas', '=', 1)
            ->where('reg_periksa.tgl_registrasi', '>=', $tgl_awal)
            ->where('reg_periksa.tgl_registrasi', '<=', $tgl_akhir);

        if ($tipe !== 'semua') {
            $query->where('reg_periksa.status_lanjut', '=', $tipe);
        }

        return $query
            ->group('diagnosa_pasien.kd_penyakit')
            ->desc('jumlah')
            ->limit(10)
            ->toArray();
    }

    private function _queryTotal($tgl_awal, $tgl_akhir, $tipe)
    {
        $query = $this->db('diagnosa_pasien')
            ->join('reg_periksa', 'reg_periksa.no_rawat = diagnosa_pasien.no_rawat')
            ->select('count(*) as jumlah')
            ->where('diagnosa_pasien.prioritas', '=', 1)
            ->where('reg_periksa.tgl_registrasi', '>=', $tgl_awal)
            ->where('reg_periksa.tgl_registrasi', '<=', $tgl_akhir);

        if ($tipe !== 'semua') {
            $query->where('reg_periksa.status_lanjut', '=', $tipe);
        }

        $result = $query->toArray();

        return $result ? (int) $result[0]['jumlah'] : 0;
    }

    private function _hitungPersen(array $rows, $total)
    {
        foreach ($rows as $key => $row) {
            $jumlah = (int) isset_or($row['jumlah'], 0);
            $persen = ($total > 0) ? $jumlah * 100 / $total : 0;
            $rows[$key]['persen'] = round($persen, 2);
            $rows[$key]['persen_tampil'] = number_format($persen, 2, '.', '') . '%';
        }

        return $rows;
    }

    private function _addHeaderFiles()
    {
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    }

    private function _exportExcel(array $rows, array $options)
    {
        $settings = $this->settings('settings');
        $identitas = trim(isset_or($settings['nama_instansi'], '') . ' - ' . isset_or($settings['alamat'], ''));

        $sheetRows = [];
        $boldRows = [];

        $sheetRows[] = [$options['title']];
        $boldRows[] = 0;
        $sheetRows[] = ['Laporan SIRS - ' . $identitas];
        $sheetRows[] = [isset_or($settings['kota'], '')];
        $sheetRows[] = [$options['jenis']];
        $sheetRows[] = [$options['periode']];
        $sheetRows[] = [];
        $sheetRows[] = ['No', 'Kode ICD-10', 'Nama Penyakit / Diagnosa', 'Jumlah Kasus', 'Persentase (%)'];
        $boldRows[] = count($sheetRows) - 1;

        $no = 1;
        foreach ($rows as $row) {
            $sheetRows[] = [
                $no++,
                isset_or($row['kd_penyakit'], ''),
                isset_or($row['nm_penyakit'], ''),
                (int) isset_or($row['jumlah'], 0),
                (float) isset_or($row['persen'], 0),
            ];
        }

        if ($no === 1) {
            $sheetRows[] = ['', '', 'Tidak ada data pada periode tersebut', '', ''];
        } else {
            $sheetRows[] = ['', '', 'Total seluruh diagnosa utama pada periode ini', (int) isset_or($options['total'], 0), 100];
            $boldRows[] = count($sheetRows) - 1;
        }

        $content = $this->_xlsx($sheetRows, $boldRows, [8, 16, 50, 16, 16], 'Top 10 Penyakit', [4]);

        $filename = $options['filename'] . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('Content-Length: ' . strlen($content));

        echo $content;
        exit;
    }

    private function _xlsx(array $rows, array $boldRows = [], array $colWidths = [], $sheetName = 'Laporan', array $percentCols = [])
    {
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $sheet .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        if (!empty($colWidths)) {
            $sheet .= '<cols>';
            foreach (array_values($colWidths) as $i => $width) {
                $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $width . '" customWidth="1"/>';
            }
            $sheet .= '</cols>';
        }

        $sheet .= '<sheetData>';
        foreach (array_values($rows) as $r => $row) {
            $excelRow = $r + 1;
            $bold = in_array($r, $boldRows, true);
            $sheet .= '<row r="' . $excelRow . '">';
            foreach (array_values($row) as $c => $cell) {
                if ($cell === null || $cell === '') {
                    continue;
                }
                $ref = $this->_xlsxColumn($c + 1) . $excelRow;
                if (in_array($c, $percentCols, true) && (is_int($cell) || is_float($cell))) {
                    $sheet .= '<c r="' . $ref . '" s="' . ($bold ? 3 : 2) . '"><v>'
                        . sprintf('%.6F', ((float) $cell) / 100) . '</v></c>';
                } elseif (is_int($cell) || is_float($cell)) {
                    $value = is_int($cell) ? (string) $cell : sprintf('%.6F', (float) $cell);
                    $sheet .= '<c r="' . $ref . '"' . ($bold ? ' s="1"' : '') . '><v>' . $value . '</v></c>';
                } else {
                    $sheet .= '<c r="' . $ref . '"' . ($bold ? ' s="1"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' . $this->_xml((string) $cell) . '</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $styles .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $styles .= '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>';
        $styles .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
        $styles .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
        $styles .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
        $styles .= '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="10" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            . '</cellXfs>';
        $styles .= '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>';
        $styles .= '</styleSheet>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $workbook .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $workbook .= '<sheets><sheet name="' . $this->_xml(substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>';
        $workbook .= '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $workbookRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $workbookRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>';
        $workbookRels .= '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $workbookRels .= '</Relationships>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rootRels .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $rootRels .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>';
        $rootRels .= '</Relationships>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $contentTypes .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
        $contentTypes .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
        $contentTypes .= '<Default Extension="xml" ContentType="application/xml"/>';
        $contentTypes .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        $contentTypes .= '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $contentTypes .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $contentTypes .= '</Types>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive;
        if ($zip->open($tmpFile, \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            return '';
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        $content = file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $content;
    }

    private function _xlsxColumn($index)
    {
        $letter = '';
        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letter = chr(65 + $remainder) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    private function _xml($value)
    {
        $value = preg_replace('#[\x00-\x08\x0B\x0C\x0E-\x1F]#', '', $value);

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /* ================== SIRS RL 3.5 - KUNJUNGAN ================== */

    public function anyRl35Kunjungan()
    {
        $this->_initRl35Table();
        $this->_addHeaderFiles();

        list($defTahun, $defBulan) = $this->_rl35PeriodeTerakhir();
        $tahun = isset($_POST['tahun']) ? (int) $_POST['tahun'] : (isset($_GET['tahun']) ? (int) $_GET['tahun'] : $defTahun);
        $bulan = isset($_POST['bulan']) ? (int) $_POST['bulan'] : (isset($_GET['bulan']) ? (int) $_GET['bulan'] : $defBulan);
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = $defTahun;
        }
        if ($bulan < 1 || $bulan > 12) {
            $bulan = $defBulan;
        }

        $mapPoli = $this->_rl35MapPoli();
        $kdKabRs = $this->_rl35KdKabRs();
        $aksi = isset_or($_POST['aksi'], '');

        // Simpan snapshot periode
        if ($aksi === 'simpan') {
            $this->_rl35Simpan($tahun, $bulan);
            $this->notify('success', 'Data RL 3.5 - Kunjungan periode ' . $this->_namaBulan($bulan) . ' ' . $tahun . ' berhasil disimpan.');
            redirect(url([ADMIN, 'sirs', 'rl35kunjungan']) . '?tahun=' . $tahun . '&bulan=' . $bulan);
            exit;
        }

        $snapshot = $this->_rl35LoadSnapshot($tahun, $bulan);
        $hitung = $this->_rl35Hitung($tahun, $bulan, $mapPoli, $kdKabRs);

        if ($aksi === 'hitung') {
            $sumber = 'hitung';
            $nilai = $hitung['rows'];
            $hariBuka = $hitung['hari_buka'];
            $rataKunjungan = $hitung['rata_kunjungan'];
        } elseif ($aksi === 'export' && !empty($_POST['dalam_lk']) && is_array($_POST['dalam_lk'])) {
            $sumber = 'post';
            $nilai = $this->_rl35DariPost();
            $hariBuka = isset($_POST['hari_buka']) ? (int) $_POST['hari_buka'] : $hitung['hari_buka'];
            $grand = $this->_rl35GrandTotal($nilai);
            $rataKunjungan = $hariBuka > 0 ? round($grand / $hariBuka, 2) : 0;
        } elseif ($snapshot !== null) {
            $sumber = 'snapshot';
            $nilai = $snapshot['rows'];
            $hariBuka = $snapshot['hari_buka'];
            $rataKunjungan = $snapshot['rata_kunjungan'];
        } else {
            $sumber = 'hitung';
            $nilai = $hitung['rows'];
            $hariBuka = $hitung['hari_buka'];
            $rataKunjungan = $hitung['rata_kunjungan'];
        }

        if ($aksi === 'export') {
            return $this->_rl35Export($tahun, $bulan, $nilai, $hariBuka, $rataKunjungan);
        }

        $baris = [];
        foreach ($this->_rl35JenisKegiatan() as $no => $label) {
            $cell = isset($nilai[$no]) ? $nilai[$no] : ['dalam_lk' => 0, 'dalam_pr' => 0, 'luar_lk' => 0, 'luar_pr' => 0, 'total' => 0];
            $baris[] = [
                'no'       => $no,
                'label'    => $label,
                'dalam_lk' => (int) $cell['dalam_lk'],
                'dalam_pr' => (int) $cell['dalam_pr'],
                'luar_lk'  => (int) $cell['luar_lk'],
                'luar_pr'  => (int) $cell['luar_pr'],
                'total'    => (int) $cell['total'],
            ];
        }

        $settings = $this->settings('settings');
        $kabSetting = trim((string) isset_or($settings['kabupaten'], ''));
        $kdKabInferred = ($kdKabRs > 0 && (int) $this->settings('sirs', 'rl35_kd_kab') <= 0 && $kabSetting === '');
        $kdKabNama = $kabSetting;
        if ($kdKabNama === '' && $kdKabRs > 0) {
            try {
                $st = $this->db()->pdo()->prepare("SELECT nm_kab FROM kabupaten WHERE kd_kab = ? LIMIT 1");
                $st->execute([$kdKabRs]);
                $r = $st->fetch(\PDO::FETCH_ASSOC);
                $kdKabNama = $r ? (string) $r['nm_kab'] : '';
            } catch (\Throwable $e) {
                error_log('sirs rl35 kd_kab nama error: ' . $e->getMessage());
            }
        }
        $stat = $this->_rl35Statistik($tahun, $bulan);
        $tahunList = [];
        $th = (int) date('Y');
        for ($i = $th - 6; $i <= $th + 1; $i++) {
            $tahunList[] = $i;
        }

        return $this->draw('rl35kunjungan.html', [
            'tahun'           => $tahun,
            'bulan'           => $bulan,
            'tahun_list'      => $tahunList,
            'nama_bulan'      => $this->_namaBulan($bulan),
            'bulan_list'      => $this->_namaBulan(),
            'sumber'          => $sumber,
            'baris'           => $baris,
            'hari_buka'       => (int) $hariBuka,
            'rata_kunjungan'  => (float) $rataKunjungan,
            'grand_total'     => $this->_rl35GrandTotal($nilai),
            'identitas'       => [
                'nama'      => isset_or($settings['nama_instansi'], ''),
                'alamat'    => isset_or($settings['alamat'], ''),
                'kabupaten' => $kdKabNama,
                'propinsi'  => isset_or($settings['propinsi'], ''),
            ],
            'kd_kab_rs'       => $kdKabRs,
            'kd_kab_inferred' => $kdKabInferred,
            'kd_kab_nama'     => $kdKabNama,
            'tidak_dikenal'   => $stat['tidak_dikenal'],
            'stat_sudah'      => $stat['sudah'],
            'stat_belum'      => $stat['belum'],
            'stat_batal'      => $stat['batal'],
            'tanpa_bukti'     => $stat['tanpa_bukti'],
            'stat_penunjang'  => $stat['penunjang'],
        ]);
    }

    public function anyRl35Pengaturan()
    {
        $this->_initRl35Table();

        if (strtoupper($_SERVER['REQUEST_METHOD']) === 'POST' && isset_or($_POST['aksi'], '') === 'simpan') {
            $map = [];
            $posted = (isset($_POST['map']) && is_array($_POST['map'])) ? $_POST['map'] : [];
            foreach ($posted as $kd => $no) {
                $no = (int) $no;
                if ($no >= 1 && $no <= 34) {
                    $map[(string) $kd] = $no;
                }
            }
            $this->settings('sirs', 'rl35_map_poli', json_encode($map));
            $this->settings('sirs', 'rl35_kd_kab', (string) (isset($_POST['kd_kab']) ? (int) $_POST['kd_kab'] : 0));
            $this->notify('success', 'Pengaturan RL 3.5 berhasil disimpan.');
            redirect(url([ADMIN, 'sirs', 'rl35pengaturan']));
            exit;
        }

        $rawMap = $this->settings('sirs', 'rl35_map_poli');
        $savedMap = $rawMap ? json_decode($rawMap, true) : [];
        if (!is_array($savedMap)) {
            $savedMap = [];
        }

        $map = $this->_rl35MapPoli();
        $jek = $this->_rl35JenisKegiatan();
        $polis = $this->db('poliklinik')->asc('nm_poli')->toArray();
        foreach ($polis as &$p) {
            $kd = (string) $p['kd_poli'];
            $p['kegiatan_no'] = isset($map[$kd]) ? (int) $map[$kd] : $this->_rl35GuessKegiatan((string) $p['nm_poli']);
            $p['tersimpan'] = array_key_exists($kd, $savedMap);
            $opts = '';
            foreach ($jek as $jno => $jlabel) {
                $sel = ((int) $jno === (int) $p['kegiatan_no']) ? ' selected' : '';
                $opts .= '<option value="' . (int) $jno . '"' . $sel . '>' . $this->_xml($jno . '. ' . $jlabel) . '</option>';
            }
            $p['options'] = $opts;
        }
        unset($p);

        $kabupaten = $this->db('kabupaten')->asc('nm_kab')->toArray();
        $kdKabRs = $this->_rl35KdKabRs();
        $kabOpts = '<option value="0">-- Pilih Kota/Kabupaten RS --</option>';
        foreach ($kabupaten as $k) {
            $sel = ((int) $k['kd_kab'] === (int) $kdKabRs) ? ' selected' : '';
            $kabOpts .= '<option value="' . (int) $k['kd_kab'] . '"' . $sel . '>' . $this->_xml($k['nm_kab']) . '</option>';
        }

        $settings = $this->settings('settings');

        return $this->draw('rl35pengaturan.html', [
            'polis'          => $polis,
            'kab_options'    => $kabOpts,
            'kd_kab_rs'      => $kdKabRs,
            'kabupaten_rs'   => isset_or($settings['kabupaten'], ''),
            'jenis_kegiatan' => $jek,
        ]);
    }

    private function _initRl35Table()
    {
        $sql = "CREATE TABLE IF NOT EXISTS `sirs_rl35_kunjungan` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `periode_tahun` SMALLINT(4) NOT NULL,
          `periode_bulan` TINYINT(2) NOT NULL,
          `kegiatan_no` SMALLINT(3) NOT NULL,
          `dalam_lk` INT(11) NOT NULL DEFAULT 0,
          `dalam_pr` INT(11) NOT NULL DEFAULT 0,
          `luar_lk` INT(11) NOT NULL DEFAULT 0,
          `luar_pr` INT(11) NOT NULL DEFAULT 0,
          `total` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `updated_by` VARCHAR(50) DEFAULT NULL,
          `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_periode_kegiatan` (`periode_tahun`,`periode_bulan`,`kegiatan_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        try {
            $this->db()->pdo()->exec($sql);
        } catch (\Throwable $e) {
            error_log('sirs rl35 init table error: ' . $e->getMessage());
        }
    }

    private function _rl35JenisKegiatan()
    {
        return [
            1  => 'Penyakit Dalam',
            2  => 'Bedah',
            3  => 'Kesehatan Anak (Neonatal)',
            4  => 'Kesehatan Anak Lainnya',
            5  => 'Obstetri & Ginekologi (Ibu Hamil)',
            6  => 'Obstetri & Ginekologi Lainnya',
            7  => 'Keluarga Berencana',
            8  => 'Jiwa',
            9  => 'Napza',
            10 => 'Psikologi',
            11 => 'THT',
            12 => 'Mata',
            13 => 'Kulit dan Kelamin',
            14 => 'Gigi & Mulut',
            15 => 'Geriatri',
            16 => 'Kardiologi',
            17 => 'Radiologi',
            18 => 'Bedah Orthopedi',
            19 => 'Paru - Paru',
            20 => 'Kanker',
            21 => 'Uronefrologi',
            22 => 'Kusta',
            23 => 'Umum',
            24 => 'Rawat Darurat',
            25 => 'Rehabilitasi Medik',
            26 => 'Akupungtur Medik',
            27 => 'Konsultasi Gizi',
            28 => 'Day Care',
            29 => 'Medical Check Up',
            30 => 'Bedah Saraf (Stroke)',
            31 => 'Bedah Saraf (Lainnya)',
            32 => 'Saraf (Stroke)',
            33 => 'Saraf (Lainnya)',
            34 => 'Lain - Lain',
        ];
    }

    private function _namaBulan($bulan = null)
    {
        $nama = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        if ($bulan === null) {
            return $nama;
        }

        return isset($nama[(int) $bulan]) ? $nama[(int) $bulan] : '';
    }

    private function _rl35PeriodeTerakhir()
    {
        try {
            $row = $this->db()->pdo()->query("SELECT MAX(tgl_registrasi) AS mx FROM reg_periksa")->fetch(\PDO::FETCH_ASSOC);
            if ($row && !empty($row['mx']) && $row['mx'] !== '0000-00-00') {
                return [(int) date('Y', strtotime($row['mx'])), (int) date('n', strtotime($row['mx']))];
            }
        } catch (\Throwable $e) {
            error_log('sirs rl35 periode terakhir error: ' . $e->getMessage());
        }

        return [(int) date('Y'), (int) date('n')];
    }

    private function _rl35GuessKegiatan($nm)
    {
        $n = strtolower((string) $nm);

        // Unit penunjang / non-poliklinik agar tidak diklaim sebagai layanan dental.
        $nonService = ['laboratorium', 'farmasi', 'ambulance', 'laundry', 'high care', 'hcu', 'rawat inap'];
        foreach ($nonService as $w) {
            if (strpos($n, $w) !== false) {
                return 34;
            }
        }

        $rules = [
            18 => ['orthopedi', 'ortopedi'],
            14 => ['gigi', 'oral', 'dent', 'mulut', 'ortho', 'orto', 'perio', 'endo', 'prost', 'pedo', 'konserv', 'kga'],
            1  => ['penyakit dalam', 'interna'],
            15 => ['geriatri'],
            24 => ['igd', 'darurat', 'emergency', 'gawat'],
            17 => ['radiologi', 'rontgen', 'radiografi'],
            2  => ['bedah'],
            25 => ['rehab', 'fisioterapi'],
            27 => ['gizi', 'nutrisi'],
            29 => ['mcu', 'medical check'],
            23 => ['umum'],
        ];
        foreach ($rules as $no => $words) {
            foreach ($words as $w) {
                if ($w !== '' && strpos($n, $w) !== false) {
                    return $no;
                }
            }
        }

        return 34;
    }

    private function _rl35MapPoli()
    {
        $raw = $this->settings('sirs', 'rl35_map_poli');
        $map = $raw ? json_decode($raw, true) : [];
        if (!is_array($map)) {
            $map = [];
        }
        $polis = $this->db('poliklinik')->toArray();
        foreach ($polis as $p) {
            $kd = (string) $p['kd_poli'];
            if (!isset($map[$kd]) || $map[$kd] === '' || $map[$kd] === null) {
                $map[$kd] = $this->_rl35GuessKegiatan((string) $p['nm_poli']);
            } else {
                $map[$kd] = (int) $map[$kd];
            }
        }

        return $map;
    }

    private function _rl35KdKabRs()
    {
        $override = (int) $this->settings('sirs', 'rl35_kd_kab');
        if ($override > 0) {
            return $override;
        }
        $settings = $this->settings('settings');
        $nama = trim(isset_or($settings['kabupaten'], ''));
        if ($nama === '') {
            // Settings kabupaten kosong: tebak dari kabupaten domisili pasien terbanyak
            // (biasanya kabupaten/kota lokasi fasyankes). Tetap bisa dikoreksi di Pengaturan.
            try {
                $pdo = $this->db()->pdo();
                $st = $pdo->query("SELECT ps.kd_kab, COUNT(*) AS c FROM reg_periksa rp INNER JOIN pasien ps ON ps.no_rkm_medis = rp.no_rkm_medis WHERE ps.kd_kab IS NOT NULL AND ps.kd_kab <> '' AND ps.kd_kab <> '0' GROUP BY ps.kd_kab ORDER BY c DESC LIMIT 1");
                $r = $st->fetch(\PDO::FETCH_ASSOC);
                if ($r && (int) $r['kd_kab'] > 0) {
                    return (int) $r['kd_kab'];
                }
            } catch (\Throwable $e) {
                error_log('sirs rl35 kd_kab infer error: ' . $e->getMessage());
            }

            return 0;
        }
        try {
            $pdo = $this->db()->pdo();
            $st = $pdo->prepare("SELECT kd_kab FROM kabupaten WHERE nm_kab = ? LIMIT 1");
            $st->execute([$nama]);
            $r = $st->fetch(\PDO::FETCH_ASSOC);
            if ($r) {
                return (int) $r['kd_kab'];
            }
            $st = $pdo->prepare("SELECT kd_kab FROM kabupaten WHERE nm_kab LIKE ? LIMIT 1");
            $st->execute(['%' . $nama . '%']);
            $r = $st->fetch(\PDO::FETCH_ASSOC);
            if ($r) {
                return (int) $r['kd_kab'];
            }
        } catch (\Throwable $e) {
            error_log('sirs rl35 kd_kab error: ' . $e->getMessage());
        }

        return 0;
    }

    private function _rl35PoliDikecualikan()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $explicit = ['FR', 'IL', 'PSR', 'LD', 'HCU', 'RANAP', 'UA', 'CSUL', '-', ''];
        $out = [];
        try {
            foreach ($this->db('poliklinik')->toArray() as $p) {
                $kd = (string) $p['kd_poli'];
                $nm = strtolower((string) $p['nm_poli']);
                if (preg_match('/laboratorium|farmasi|radiologi|rontgen|laundry|rawat inap|high care|hcu|ambulance/', $nm)) {
                    $out[] = $kd;
                }
            }
        } catch (\Throwable $e) {
            error_log('sirs rl35 poli penunjang error: ' . $e->getMessage());
        }
        foreach ($explicit as $e) {
            $out[] = $e;
        }
        $cache = array_values(array_unique($out));

        return $cache;
    }

    private function _rl35BuktiWhere()
    {
        static $cond = null;
        if ($cond !== null) {
            return $cond;
        }
        $tables = ['pemeriksaan_ralan', 'rawat_jl_dr', 'rawat_jl_drpr', 'rawat_jl_pr'];
        $parts = [];
        try {
            $pdo = $this->db()->pdo();
            $have = [];
            foreach ($pdo->query('SHOW TABLES') as $row) {
                $have[strtolower((string) $row[0])] = true;
            }
            foreach ($tables as $t) {
                if (isset($have[strtolower($t)])) {
                    $a = 'ev_' . $t;
                    $parts[] = "EXISTS(SELECT 1 FROM `$t` $a WHERE $a.no_rawat = rp.no_rawat)";
                }
            }
        } catch (\Throwable $e) {
            error_log('sirs rl35 bukti layanan error: ' . $e->getMessage());
        }
        $cond = $parts ? '(' . implode(' OR ', $parts) . ')' : '1=1';

        return $cond;
    }

    private function _rl35InClause(array $vals)
    {
        return $vals ? implode(',', array_fill(0, count($vals), '?')) : "''";
    }

    private function _rl35Hitung($tahun, $bulan, array $mapPoli, $kdKabRs)
    {
        $rows = [];
        foreach ($this->_rl35JenisKegiatan() as $no => $label) {
            $rows[$no] = ['dalam_lk' => 0, 'dalam_pr' => 0, 'luar_lk' => 0, 'luar_pr' => 0, 'total' => 0];
        }

        $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
        $akhir = date('Y-m-t', strtotime($awal));
        $grand = 0;
        $hari = 0;

        try {
            $pdo = $this->db()->pdo();
            $excl = $this->_rl35PoliDikecualikan();
            $in = $this->_rl35InClause($excl);
            $bukti = $this->_rl35BuktiWhere();
            // Sumber: hanya Poliklinik/IGD/MCU/Day Care (unit penunjang dikecualikan).
            // Kunjungan dihitung 1x per pasien per hari (dedup), hanya yang benar-benar
            // dilayani (ada bukti pemeriksaan/tindakan) => tidak menghitung no-show.
            $sql = "SELECT rp.no_rkm_medis, rp.tgl_registrasi, rp.jam_reg, rp.no_rawat,
                           rp.kd_poli, pl.nm_poli, ps.jk, ps.kd_kab
                    FROM reg_periksa rp
                    INNER JOIN pasien ps ON ps.no_rkm_medis = rp.no_rkm_medis
                    LEFT JOIN poliklinik pl ON pl.kd_poli = rp.kd_poli
                    WHERE rp.tgl_registrasi BETWEEN ? AND ?
                      AND (rp.stts <> 'Batal' OR rp.stts IS NULL)
                      AND ps.kd_kab > 1
                      AND rp.kd_poli NOT IN ($in)
                      AND $bukti
                    ORDER BY rp.no_rkm_medis ASC, rp.tgl_registrasi ASC, rp.jam_reg ASC, rp.no_rawat ASC";
            $st = $pdo->prepare($sql);
            $st->execute(array_merge([$awal, $akhir], $excl));

            $seen = [];
            $tanggal = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $key = $r['no_rkm_medis'] . '|' . $r['tgl_registrasi'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $tanggal[$r['tgl_registrasi']] = true;

                $kdPoli = (string) $r['kd_poli'];
                $nmPoli = (string) $r['nm_poli'];
                $keg = isset($mapPoli[$kdPoli]) ? (int) $mapPoli[$kdPoli] : $this->_rl35GuessKegiatan($nmPoli);
                if (!isset($rows[$keg])) {
                    $keg = 34;
                }
                $dalam = ($kdKabRs <= 0) ? true : ((int) $r['kd_kab'] === (int) $kdKabRs);
                $jk = (strtoupper((string) $r['jk']) === 'L') ? 'lk' : 'pr';
                $col = ($dalam ? 'dalam_' : 'luar_') . $jk;
                $rows[$keg][$col] += 1;
                $rows[$keg]['total'] += 1;
                $grand += 1;
            }

            $hari = count($tanggal);
        } catch (\Throwable $e) {
            error_log('sirs rl35 hitung error: ' . $e->getMessage());
            $hari = 0;
        }

        $rata = $hari > 0 ? round($grand / $hari, 2) : 0;

        return [
            'rows' => $rows,
            'hari_buka' => $hari,
            'rata_kunjungan' => $rata,
            'grand_total' => $grand,
        ];
    }

    private function _rl35Statistik($tahun, $bulan)
    {
        $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
        $akhir = date('Y-m-t', strtotime($awal));
        $stat = ['sudah' => 0, 'belum' => 0, 'batal' => 0, 'tidak_dikenal' => 0, 'tanpa_bukti' => 0, 'penunjang' => 0];

        try {
            $pdo = $this->db()->pdo();
            $excl = $this->_rl35PoliDikecualikan();
            $in = $this->_rl35InClause($excl);
            $bukti = $this->_rl35BuktiWhere();

            $sql = "SELECT
                        SUM(CASE WHEN (rp.stts <> 'Batal' OR rp.stts IS NULL) AND ps.kd_kab > 1 AND $bukti AND rp.stts = 'Sudah' THEN 1 ELSE 0 END) AS sudah,
                        SUM(CASE WHEN (rp.stts <> 'Batal' OR rp.stts IS NULL) AND ps.kd_kab > 1 AND $bukti AND rp.stts = 'Belum' THEN 1 ELSE 0 END) AS belum,
                        SUM(CASE WHEN rp.stts = 'Batal' THEN 1 ELSE 0 END) AS batal,
                        SUM(CASE WHEN (rp.stts <> 'Batal' OR rp.stts IS NULL) AND (ps.kd_kab IS NULL OR ps.kd_kab <= 1) THEN 1 ELSE 0 END) AS tidak_dikenal,
                        SUM(CASE WHEN (rp.stts <> 'Batal' OR rp.stts IS NULL) AND ps.kd_kab > 1 AND NOT $bukti THEN 1 ELSE 0 END) AS tanpa_bukti
                    FROM reg_periksa rp
                    INNER JOIN pasien ps ON ps.no_rkm_medis = rp.no_rkm_medis
                    WHERE rp.tgl_registrasi BETWEEN ? AND ?
                      AND rp.kd_poli NOT IN ($in)";
            $st = $pdo->prepare($sql);
            $st->execute(array_merge([$awal, $akhir], $excl));
            $r = $st->fetch(\PDO::FETCH_ASSOC);
            if ($r) {
                $stat['sudah'] = (int) $r['sudah'];
                $stat['belum'] = (int) $r['belum'];
                $stat['batal'] = (int) $r['batal'];
                $stat['tidak_dikenal'] = (int) $r['tidak_dikenal'];
                $stat['tanpa_bukti'] = (int) $r['tanpa_bukti'];
            }

            $penunjangList = array_values(array_diff($excl, ['-', '']));
            $inPenunjang = $this->_rl35InClause($penunjangList);
            $sql2 = "SELECT SUM(CASE WHEN (rp.stts <> 'Batal' OR rp.stts IS NULL) AND ps.kd_kab > 1 THEN 1 ELSE 0 END) AS penunjang
                     FROM reg_periksa rp
                     INNER JOIN pasien ps ON ps.no_rkm_medis = rp.no_rkm_medis
                     WHERE rp.tgl_registrasi BETWEEN ? AND ?
                       AND rp.kd_poli IN ($inPenunjang)";
            $st2 = $pdo->prepare($sql2);
            $st2->execute(array_merge([$awal, $akhir], $penunjangList));
            $r2 = $st2->fetch(\PDO::FETCH_ASSOC);
            if ($r2) {
                $stat['penunjang'] = (int) $r2['penunjang'];
            }
        } catch (\Throwable $e) {
            error_log('sirs rl35 statistik error: ' . $e->getMessage());
        }

        return $stat;
    }

    private function _rl35DariPost()
    {
        $data = [];
        $dlk = isset($_POST['dalam_lk']) && is_array($_POST['dalam_lk']) ? $_POST['dalam_lk'] : [];
        $dpr = isset($_POST['dalam_pr']) && is_array($_POST['dalam_pr']) ? $_POST['dalam_pr'] : [];
        $llk = isset($_POST['luar_lk']) && is_array($_POST['luar_lk']) ? $_POST['luar_lk'] : [];
        $lpr = isset($_POST['luar_pr']) && is_array($_POST['luar_pr']) ? $_POST['luar_pr'] : [];
        foreach ($this->_rl35JenisKegiatan() as $no => $label) {
            $a = max(0, (int) (isset($dlk[$no]) ? $dlk[$no] : 0));
            $b = max(0, (int) (isset($dpr[$no]) ? $dpr[$no] : 0));
            $c = max(0, (int) (isset($llk[$no]) ? $llk[$no] : 0));
            $d = max(0, (int) (isset($lpr[$no]) ? $lpr[$no] : 0));
            $data[$no] = [
                'dalam_lk' => $a,
                'dalam_pr' => $b,
                'luar_lk'  => $c,
                'luar_pr'  => $d,
                'total'    => $a + $b + $c + $d,
            ];
        }

        return $data;
    }

    private function _rl35GrandTotal(array $nilai)
    {
        $grand = 0;
        foreach ($this->_rl35JenisKegiatan() as $no => $label) {
            if (isset($nilai[$no])) {
                $grand += (int) $nilai[$no]['total'];
            }
        }

        return $grand;
    }

    private function _rl35LoadSnapshot($tahun, $bulan)
    {
        try {
            $records = $this->db('sirs_rl35_kunjungan')
                ->where('periode_tahun', $tahun)
                ->where('periode_bulan', $bulan)
                ->toArray();
        } catch (\Throwable $e) {
            return null;
        }
        if (!$records) {
            return null;
        }

        $rows = [];
        $hari = 0;
        $rata = 0;
        $adaData = false;
        foreach ($records as $r) {
            $no = (int) $r['kegiatan_no'];
            if ($no >= 1 && $no <= 34) {
                $rows[$no] = [
                    'dalam_lk' => (int) $r['dalam_lk'],
                    'dalam_pr' => (int) $r['dalam_pr'],
                    'luar_lk'  => (int) $r['luar_lk'],
                    'luar_pr'  => (int) $r['luar_pr'],
                    'total'    => (int) $r['total'],
                ];
                $adaData = true;
            } elseif ($no === 66) {
                $hari = (int) $r['total'];
            } elseif ($no === 77) {
                $rata = (float) $r['total'];
            }
        }
        if (!$adaData) {
            return null;
        }

        return ['rows' => $rows, 'hari_buka' => $hari, 'rata_kunjungan' => $rata];
    }

    private function _rl35Simpan($tahun, $bulan)
    {
        $rows = $this->_rl35DariPost();
        $grand = $this->_rl35GrandTotal($rows);

        $hari = isset($_POST['hari_buka']) ? (int) $_POST['hari_buka'] : 0;
        if ($hari <= 0) {
            $mapPoli = $this->_rl35MapPoli();
            $hitung = $this->_rl35Hitung($tahun, $bulan, $mapPoli, $this->_rl35KdKabRs());
            $hari = $hitung['hari_buka'];
        }
        $rata = $hari > 0 ? round($grand / $hari, 2) : 0;
        $user = isset($_SESSION['mlite_user']) ? (string) $_SESSION['mlite_user'] : null;

        $pdo = $this->db()->pdo();
        $sql = "INSERT INTO sirs_rl35_kunjungan
                    (periode_tahun, periode_bulan, kegiatan_no, dalam_lk, dalam_pr, luar_lk, luar_pr, total, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    dalam_lk = VALUES(dalam_lk),
                    dalam_pr = VALUES(dalam_pr),
                    luar_lk  = VALUES(luar_lk),
                    luar_pr  = VALUES(luar_pr),
                    total    = VALUES(total),
                    updated_by = VALUES(updated_by)";
        $stmt = $pdo->prepare($sql);

        $pdo->beginTransaction();
        try {
            foreach ($rows as $no => $cell) {
                $stmt->execute([
                    $tahun, $bulan, $no,
                    $cell['dalam_lk'], $cell['dalam_pr'], $cell['luar_lk'], $cell['luar_pr'], $cell['total'], $user,
                ]);
            }
            $stmt->execute([$tahun, $bulan, 66, 0, 0, 0, 0, $hari, $user]);
            $stmt->execute([$tahun, $bulan, 77, 0, 0, 0, 0, $rata, $user]);
            $stmt->execute([$tahun, $bulan, 99, 0, 0, 0, 0, $grand, $user]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('sirs rl35 simpan error: ' . $e->getMessage());
            throw $e;
        }
    }

    private function _rl35Export($tahun, $bulan, array $nilai, $hariBuka, $rataKunjungan)
    {
        // Workbook dibuat sepenuhnya dari kode (tanpa file template),
        // agar deploy cukup Admin.php + Info.php + 2 view.
        $detailRows = $this->_rl35DetailRows($tahun, $bulan, $this->_rl35MapPoli(), $this->_rl35KdKabRs());

        $tmp = tempnam(sys_get_temp_dir(), 'rl35');
        $zip = new \ZipArchive;
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            $this->notify('danger', 'Gagal membuat file Excel RL 3.5.');
            redirect(url([ADMIN, 'sirs', 'rl35kunjungan']));
            exit;
        }

        $zip->addFromString('[Content_Types].xml', $this->_rl35XlsxContentTypes());
        $zip->addFromString('_rels/.rels', $this->_rl35XlsxRootRels());
        $zip->addFromString('docProps/core.xml', $this->_rl35XlsxCore());
        $zip->addFromString('docProps/app.xml', $this->_rl35XlsxApp());
        $zip->addFromString('xl/workbook.xml', $this->_rl35XlsxWorkbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->_rl35XlsxWorkbookRels());
        $zip->addFromString('xl/styles.xml', $this->_rl35XlsxStyles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->_rl35SheetRekapXml($tahun, $bulan, $nilai, $hariBuka, $rataKunjungan));
        $zip->addFromString('xl/worksheets/sheet2.xml', $this->_rl35SheetDetailXml($detailRows));
        $zip->close();

        $content = file_get_contents($tmp);
        @unlink($tmp);

        $filename = 'RL_3.5_Kunjungan_' . sprintf('%04d_%02d', $tahun, $bulan) . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('Content-Length: ' . strlen($content));
        echo $content;
        exit;
    }

    private function _rl35XlsxContentTypes()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private function _rl35XlsxRootRels()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function _rl35XlsxWorkbook()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="RL 3.5 Kunjungan" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Detail Kunjungan" sheetId="2" r:id="rId2"/>'
            . '</sheets>'
            . '</workbook>';
    }

    private function _rl35XlsxWorkbookRels()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function _rl35XlsxStyles()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function _rl35XlsxCore()
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>mlite</dc:creator>'
            . '<cp:lastModifiedBy>mlite</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    private function _rl35XlsxApp()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>Microsoft Excel</Application>'
            . '</Properties>';
    }

    private function _rl35SheetRekapXml($tahun, $bulan, array $nilai, $hariBuka, $rataKunjungan)
    {
        $settings = $this->settings('settings');
        $nama = trim((string) isset_or($settings['nama_instansi'], ''));
        $alamat = trim((string) isset_or($settings['alamat'], ''));
        $kab = trim((string) isset_or($settings['kabupaten'], ''));
        $prop = trim((string) isset_or($settings['propinsi'], ''));

        $strCell = function ($ref, $val, $style = 0) {
            return '<c r="' . $ref . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . $this->_rl35Xml((string) $val) . '</t></is></c>';
        };
        $numCell = function ($ref, $val, $style = 0) {
            $n = (float) $val;
            $txt = (floor($n) == $n) ? (string) (int) $n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
            return '<c r="' . $ref . '"' . ($style ? ' s="' . $style . '"' : '') . '><v>' . $txt . '</v></c>';
        };

        $ident = $nama;
        if ($kab !== '') {
            $ident .= ($ident !== '' ? ' - ' : '') . $kab;
        }
        if ($prop !== '') {
            $ident .= ($ident !== '' ? ', ' : '') . $prop;
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<cols>'
            . '<col min="1" max="1" width="6" customWidth="1"/>'
            . '<col min="2" max="4" width="16" customWidth="1"/>'
            . '<col min="5" max="9" width="14" customWidth="1"/>'
            . '</cols><sheetData>';

        $xml .= '<row r="1">' . $strCell('A1', 'FORMULIR RL 3.5 - REKAPITULASI KUNJUNGAN', 3) . '</row>';
        $xml .= '<row r="2">' . $strCell('A2', $ident, 1) . '</row>';
        $xml .= '<row r="3">' . $strCell('A3', $alamat) . '</row>';
        $xml .= '<row r="4">' . $strCell('A4', 'Periode: ' . $this->_namaBulan($bulan) . ' ' . $tahun, 2) . '</row>';

        // Header 2 baris (5-6)
        $xml .= '<row r="5">'
            . $strCell('A5', 'No', 3)
            . $strCell('B5', 'Jenis Kegiatan', 3)
            . $strCell('E5', 'Kunjungan Pasien Dalam Kab/Kota', 3)
            . $strCell('G5', 'Kunjungan Pasien Luar Kab/Kota', 3)
            . $strCell('I5', 'Total Kunjungan', 3)
            . '</row>';
        $xml .= '<row r="6">'
            . $strCell('E6', 'Laki-laki', 3)
            . $strCell('F6', 'Perempuan', 3)
            . $strCell('G6', 'Laki-laki', 3)
            . $strCell('H6', 'Perempuan', 3)
            . '</row>';

        $merges = ['A1:I1', 'A2:I2', 'A3:I3', 'A4:I4', 'A5:A6', 'B5:D6', 'E5:F5', 'G5:H5', 'I5:I6'];
        $grand = 0;
        $colSum = ['E' => 0, 'F' => 0, 'G' => 0, 'H' => 0];
        $row = 7;
        foreach ($this->_rl35JenisKegiatan() as $no => $label) {
            $cell = isset($nilai[$no]) ? $nilai[$no] : ['dalam_lk' => 0, 'dalam_pr' => 0, 'luar_lk' => 0, 'luar_pr' => 0, 'total' => 0];
            $dlk = (int) $cell['dalam_lk'];
            $dpr = (int) $cell['dalam_pr'];
            $llk = (int) $cell['luar_lk'];
            $lpr = (int) $cell['luar_pr'];
            $tot = $dlk + $dpr + $llk + $lpr;

            $xml .= '<row r="' . $row . '">'
                . $numCell('A' . $row, $no, 2)
                . $strCell('B' . $row, $label)
                . $numCell('E' . $row, $dlk)
                . $numCell('F' . $row, $dpr)
                . $numCell('G' . $row, $llk)
                . $numCell('H' . $row, $lpr)
                . $numCell('I' . $row, $tot)
                . '</row>';
            $merges[] = 'B' . $row . ':D' . $row;

            $colSum['E'] += $dlk;
            $colSum['F'] += $dpr;
            $colSum['G'] += $llk;
            $colSum['H'] += $lpr;
            $grand += $tot;
            $row++;
        }

        // Baris 66: rata-rata hari poliklinik buka (kolom I)
        $xml .= '<row r="' . $row . '">' . $strCell('B' . $row, 'Rata-Rata Hari Poliklinik Buka', 1) . $numCell('I' . $row, $hariBuka) . '</row>';
        $merges[] = 'B' . $row . ':D' . $row;
        $row++;

        // Baris 77: rata-rata kunjungan per hari (kolom I)
        $xml .= '<row r="' . $row . '">' . $strCell('B' . $row, 'Rata-Rata Kunjungan per Hari', 1) . $numCell('I' . $row, $rataKunjungan) . '</row>';
        $merges[] = 'B' . $row . ':D' . $row;
        $row++;

        // Baris 99: TOTAL
        $xml .= '<row r="' . $row . '">'
            . $strCell('B' . $row, 'TOTAL', 1)
            . $numCell('E' . $row, $colSum['E'], 1)
            . $numCell('F' . $row, $colSum['F'], 1)
            . $numCell('G' . $row, $colSum['G'], 1)
            . $numCell('H' . $row, $colSum['H'], 1)
            . $numCell('I' . $row, $grand, 1)
            . '</row>';
        $merges[] = 'B' . $row . ':D' . $row;
        $row++;

        // Baris 100: Tidak Ada Data
        $xml .= '<row r="' . $row . '">' . $strCell('B' . $row, 'Tidak Ada Data') . $numCell('I' . $row, 0) . '</row>';
        $merges[] = 'B' . $row . ':D' . $row;

        $xml .= '</sheetData>';
        $xml .= '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $m) {
            $xml .= '<mergeCell ref="' . $m . '"/>';
        }
        $xml .= '</mergeCells>';
        $xml .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>';
        $xml .= '</worksheet>';

        return $xml;
    }

    private function _rl35DetailRows($tahun, $bulan, array $mapPoli, $kdKabRs)
    {
        $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
        $akhir = date('Y-m-t', strtotime($awal));
        $jenis = $this->_rl35JenisKegiatan();
        $out = [];

        try {
            $pdo = $this->db()->pdo();
            $excl = $this->_rl35PoliDikecualikan();
            $in = $this->_rl35InClause($excl);
            $bukti = $this->_rl35BuktiWhere();
            $sql = "SELECT rp.no_rawat, rp.tgl_registrasi, rp.jam_reg, rp.kd_poli, pl.nm_poli,
                           ps.no_rkm_medis, ps.nm_pasien, ps.jk, ps.tgl_lahir, ps.umur,
                           ps.alamat, ps.kd_kab,
                           kl.nm_kel, kc.nm_kec, kb.nm_kab, pr.nm_prop
                    FROM reg_periksa rp
                    INNER JOIN pasien ps ON ps.no_rkm_medis = rp.no_rkm_medis
                    LEFT JOIN poliklinik pl ON pl.kd_poli = rp.kd_poli
                    LEFT JOIN kelurahan kl ON kl.kd_kel = ps.kd_kel
                    LEFT JOIN kecamatan kc ON kc.kd_kec = ps.kd_kec
                    LEFT JOIN kabupaten kb ON kb.kd_kab = ps.kd_kab
                    LEFT JOIN propinsi pr ON pr.kd_prop = ps.kd_prop
                    WHERE rp.tgl_registrasi BETWEEN ? AND ?
                      AND (rp.stts <> 'Batal' OR rp.stts IS NULL)
                      AND ps.kd_kab > 1
                      AND rp.kd_poli NOT IN ($in)
                      AND $bukti
                    ORDER BY rp.no_rkm_medis ASC, rp.tgl_registrasi ASC, rp.jam_reg ASC, rp.no_rawat ASC";
            $st = $pdo->prepare($sql);
            $st->execute(array_merge([$awal, $akhir], $excl));
            $seen = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $dayKey = $r['no_rkm_medis'] . '|' . $r['tgl_registrasi'];
                if (isset($seen[$dayKey])) {
                    continue;
                }
                $seen[$dayKey] = true;
                $kdPoli = (string) $r['kd_poli'];
                $nmPoli = (string) $r['nm_poli'];
                $keg = isset($mapPoli[$kdPoli]) ? (int) $mapPoli[$kdPoli] : $this->_rl35GuessKegiatan($nmPoli);
                if (!isset($jenis[$keg])) {
                    $keg = 34;
                }
                $dalam = ($kdKabRs <= 0) ? true : ((int) $r['kd_kab'] === (int) $kdKabRs);
                $out[] = [
                    'no_rawat'  => (string) $r['no_rawat'],
                    'tgl'       => (string) $r['tgl_registrasi'],
                    'no_rm'     => (string) $r['no_rkm_medis'],
                    'nama'      => (string) $r['nm_pasien'],
                    'jk'        => (strtoupper((string) $r['jk']) === 'L') ? 'L' : 'P',
                    'tgl_lahir' => (string) $r['tgl_lahir'],
                    'umur'      => (string) $r['umur'],
                    'alamat'    => (string) $r['alamat'],
                    'kelurahan' => ($r['nm_kel'] !== null && $r['nm_kel'] !== '') ? (string) $r['nm_kel'] : '-',
                    'kecamatan' => ($r['nm_kec'] !== null && $r['nm_kec'] !== '') ? (string) $r['nm_kec'] : '-',
                    'kabupaten' => ($r['nm_kab'] !== null && $r['nm_kab'] !== '') ? (string) $r['nm_kab'] : '-',
                    'propinsi'  => ($r['nm_prop'] !== null && $r['nm_prop'] !== '') ? (string) $r['nm_prop'] : '-',
                    'kd_poli'   => $kdPoli,
                    'nm_poli'   => $nmPoli,
                    'kegiatan'  => $jenis[$keg],
                    'status'    => $dalam ? 'Dalam Kota' : 'Luar Kota',
                ];
            }
        } catch (\Throwable $e) {
            error_log('sirs rl35 detail error: ' . $e->getMessage());
        }

        return $out;
    }

    private function _rl35SheetDetailXml(array $rows)
    {
        $headers = ['No', 'No Rawat', 'Tgl Registrasi', 'No RM', 'Nama Pasien', 'JK', 'Tgl Lahir', 'Umur', 'Alamat', 'Kelurahan', 'Kecamatan', 'Kab/Kota', 'Provinsi', 'Kd Poli', 'Nama Poli', 'Jenis Kegiatan SIRS', 'Status'];
        $widths = [6, 20, 14, 12, 30, 6, 12, 10, 42, 20, 20, 24, 20, 10, 32, 26, 12];

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<cols>';
        foreach ($widths as $i => $w) {
            $n = $i + 1;
            $xml .= '<col min="' . $n . '" max="' . $n . '" width="' . $w . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';

        $xml .= '<row r="1">';
        foreach ($headers as $i => $h) {
            $ref = $this->_rl35ColLetter($i + 1) . '1';
            $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $this->_rl35Xml($h) . '</t></is></c>';
        }
        $xml .= '</row>';

        $r = 2;
        $n = 0;
        foreach ($rows as $row) {
            $n++;
            $cells = [
                $n, $row['no_rawat'], $row['tgl'], $row['no_rm'], $row['nama'], $row['jk'],
                $row['tgl_lahir'], $row['umur'], $row['alamat'], $row['kelurahan'], $row['kecamatan'],
                $row['kabupaten'], $row['propinsi'], $row['kd_poli'], $row['nm_poli'], $row['kegiatan'], $row['status'],
            ];
            $xml .= '<row r="' . $r . '">';
            foreach ($cells as $i => $val) {
                $ref = $this->_rl35ColLetter($i + 1) . $r;
                if ($i === 0) {
                    $xml .= '<c r="' . $ref . '"><v>' . (int) $val . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $this->_rl35Xml((string) $val) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
            $r++;
        }

        $xml .= '</sheetData>';
        $xml .= '<autoFilter ref="A1:Q' . max(1, $r - 1) . '"/>';
        $xml .= '</worksheet>';

        return $xml;
    }

    private function _rl35Xml($s)
    {
        $s = (string) $s;
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);

        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function _rl35ColLetter($n)
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }
}
