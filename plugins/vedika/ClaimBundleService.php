<?php

namespace Plugins\Vedika;

use setasign\Fpdi\PdfParser\StreamReader;

class ClaimBundleService
{
    protected $core;
    protected $db;
    protected $settings;
    protected $formRmeAdmin = null;
    protected $vedikaAdmin = null;

    public function __construct($core, $vedikaAdmin = null)
    {
        $this->core = $core;
        $this->db = $core->db();
        $this->settings = $core->settings;
        $this->vedikaAdmin = $vedikaAdmin;

        $autoload = (defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    protected function e($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function getTempDir(): string
    {
        $dir = (defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    protected function getFormRmeAdmin()
    {
        if ($this->formRmeAdmin === null) {
            $file = (defined('MODULES') ? MODULES : (BASE_DIR . '/plugins')) . '/form_rme/Admin.php';
            if (is_file($file)) {
                require_once $file;
                if (class_exists('\Plugins\Form_Rme\Admin')) {
                    $this->formRmeAdmin = new \Plugins\Form_Rme\Admin($this->core);
                }
            }
        }
        return $this->formRmeAdmin;
    }

    public function getOptimizedImagePath(string $srcPath, string $cacheName, int $maxWidth = 1400, int $quality = 82): string
    {
        if (!is_file($srcPath)) {
            return '';
        }
        $cacheFile = $this->getTempDir() . '/' . $cacheName;
        if (is_file($cacheFile) && filemtime($cacheFile) >= filemtime($srcPath)) {
            return $cacheFile;
        }
        if (!function_exists('imagecreatefrompng') || !function_exists('imagejpeg')) {
            return $srcPath;
        }
        try {
            $ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION));
            $src = ($ext === 'png') ? @imagecreatefrompng($srcPath) : (($ext === 'jpg' || $ext === 'jpeg') ? @imagecreatefromjpeg($srcPath) : false);
            if (!$src) {
                return $srcPath;
            }
            $w = imagesx($src);
            $h = imagesy($src);
            $newW = ($w > $maxWidth) ? $maxWidth : $w;
            $newH = (int) round($h * ($newW / max(1, $w)));
            $dst = imagecreatetruecolor($newW, $newH);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
            @imagejpeg($dst, $cacheFile, $quality);
            imagedestroy($src);
            imagedestroy($dst);
            if (is_file($cacheFile)) {
                return $cacheFile;
            }
        } catch (\Throwable $e) {
            error_log('ClaimBundleService image optimize error: ' . $e->getMessage());
        }
        return $srcPath;
    }

    protected function getKopPath(): string
    {
        $kop = (defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/assets/img/KOP-SURAT.png';
        return $this->getOptimizedImagePath($kop, 'kop_surat_klaim_opt.jpg', 1400, 82);
    }

    protected function getBpjsLogoPath(): string
    {
        $logo = (defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/plugins/vclaim/img/bpjslogo.png';
        return $this->getOptimizedImagePath($logo, 'bpjslogo_klaim_opt.jpg', 600, 88);
    }

    /**
     * Resolve file path safely inside an allowed base directory to prevent path traversal (CWE-22).
     */
    protected function resolveSafeFile(string $baseDir, string $relativePath, array $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp']): ?string
    {
        $realBase = realpath($baseDir);
        if ($realBase === false) {
            return null;
        }
        $cleanRel = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($cleanRel === '' || strpos($cleanRel, '..') !== false) {
            return null;
        }
        $candidate = $realBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
        $realFile = realpath($candidate);
        if ($realFile === false || !is_file($realFile)) {
            return null;
        }
        $prefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strpos($realFile, $prefix) !== 0) {
            return null;
        }
        $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            return null;
        }
        return $realFile;
    }

    /**
     * Batch-fetch quick availability counters for up to hundreds of visits on the Dokumen Klaim table.
     */
    public function getQuickFlagsForVisits(array $noRawats): array
    {
        $result = [];
        $noRawats = array_values(array_unique(array_filter($noRawats)));
        if (empty($noRawats)) {
            return $result;
        }

        foreach ($noRawats as $nr) {
            $result[$nr] = [
                'cppt' => 0,
                'lab' => 0,
                'rad' => 0,
                'apotek' => 0,
                'operasi' => 0,
                'billing' => 0,
                'scan' => 0,
                'rme' => 0,
            ];
        }

        $pdo = $this->db->pdo();
        $placeholders = implode(',', array_fill(0, count($noRawats), '?'));

        $countQueries = [
            'cppt_ralan' => "SELECT no_rawat, COUNT(*) AS c FROM pemeriksaan_ralan WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'cppt_ranap' => "SELECT no_rawat, COUNT(*) AS c FROM pemeriksaan_ranap WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'lab'        => "SELECT no_rawat, COUNT(*) AS c FROM periksa_lab WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'rad'        => "SELECT no_rawat, COUNT(*) AS c FROM periksa_radiologi WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'apotek'     => "SELECT no_rawat, COUNT(*) AS c FROM detail_pemberian_obat WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'operasi'    => "SELECT no_rawat, COUNT(*) AS c FROM operasi WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'billing'    => "SELECT no_rawat, COUNT(*) AS c FROM mlite_billing WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
            'scan'       => "SELECT no_rawat, COUNT(*) AS c FROM berkas_digital_perawatan WHERE no_rawat IN ($placeholders) GROUP BY no_rawat",
        ];

        foreach ($countQueries as $key => $sql) {
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($noRawats);
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $nr = $r['no_rawat'];
                    if (!isset($result[$nr])) {
                        continue;
                    }
                    if ($key === 'cppt_ralan' || $key === 'cppt_ranap') {
                        $result[$nr]['cppt'] += (int) $r['c'];
                    } else {
                        $result[$nr][$key] += (int) $r['c'];
                    }
                }
            } catch (\Throwable $e) {
                error_log('ClaimBundleService quick count error (' . $key . '): ' . $e->getMessage());
            }
        }

        // Count filled RME forms across active mlite_rme_form catalog (excluding CPPT to avoid double counting)
        try {
            $rmeForms = $this->getAllowedRmeCatalog();
            foreach ($rmeForms as $form) {
                if ($form['route_cetak'] === 'cpptcetak') {
                    continue;
                }
                $tbl = $form['nama_tabel'];
                $stmt = $pdo->prepare("SELECT no_rawat, COUNT(*) AS c FROM `$tbl` WHERE no_rawat IN ($placeholders) GROUP BY no_rawat");
                $stmt->execute($noRawats);
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    if (isset($result[$r['no_rawat']])) {
                        $result[$r['no_rawat']]['rme'] += (int) $r['c'];
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('ClaimBundleService RME quick count error: ' . $e->getMessage());
        }

        return $result;
    }

    /**
     * Return validated RME form catalog allowlisted against getRmeFormMap().
     */
    protected function getAllowedRmeCatalog(): array
    {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }
        $catalog = [];
        try {
            $rmeAdmin = $this->getFormRmeAdmin();
            $allowedMap = $rmeAdmin ? $rmeAdmin->getRmeFormMap() : [];
            $stmt = $this->db->pdo()->prepare("SELECT kode_form, nama_form, kategori, route_cetak, nama_tabel FROM mlite_rme_form WHERE status = ? ORDER BY urutan ASC, id ASC");
            $stmt->execute([1]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $route = trim((string) ($row['route_cetak'] ?? ''));
                $tbl = trim((string) ($row['nama_tabel'] ?? ''));
                if ($route === '' || $tbl === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $tbl)) {
                    continue;
                }
                if (!empty($allowedMap) && !isset($allowedMap[$route])) {
                    continue;
                }
                $catalog[] = [
                    'kode_form' => trim((string) ($row['kode_form'] ?? '')),
                    'nama_form' => trim((string) ($row['nama_form'] ?? $route)),
                    'kategori' => trim((string) ($row['kategori'] ?? 'RME')),
                    'route_cetak' => $route,
                    'nama_tabel' => $tbl,
                ];
            }
        } catch (\Throwable $e) {
            error_log('ClaimBundleService getAllowedRmeCatalog error: ' . $e->getMessage());
        }
        return $catalog;
    }

    /**
     * Fetch basic visit + patient + SEP context.
     */
    public function getVisitContext(string $noRawat): ?array
    {
        $pdo = $this->db->pdo();
        $stmt = $pdo->prepare("
            SELECT r.*, p.nm_pasien, p.no_peserta, p.no_ktp, p.jk, p.tgl_lahir, p.alamat, p.no_tlp,
                   poli.nm_poli, d.nm_dokter, pj.png_jawab
            FROM reg_periksa r
            JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
            LEFT JOIN poliklinik poli ON poli.kd_poli = r.kd_poli
            LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
            LEFT JOIN penjab pj ON pj.kd_pj = r.kd_pj
            WHERE r.no_rawat = ?
            LIMIT 1
        ");
        $stmt->execute([$noRawat]);
        $visit = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$visit) {
            return null;
        }

        $sepStmt = $pdo->prepare("SELECT * FROM bridging_sep WHERE no_rawat = ? LIMIT 1");
        $sepStmt->execute([$noRawat]);
        $sep = $sepStmt->fetch(\PDO::FETCH_ASSOC);
        if (!$sep) {
            $sepIntStmt = $pdo->prepare("SELECT * FROM bridging_sep_internal WHERE no_rawat = ? LIMIT 1");
            $sepIntStmt->execute([$noRawat]);
            $sep = $sepIntStmt->fetch(\PDO::FETCH_ASSOC);
        }

        $noSep = !empty($sep['no_sep']) ? trim((string) $sep['no_sep']) : ('SEP-' . preg_replace('/[^A-Za-z0-9]/', '', $noRawat));
        $visit['sep_row'] = $sep ?: null;
        $visit['no_sep_resolved'] = $noSep;
        $visit['has_real_sep'] = !empty($sep['no_sep']);
        return $visit;
    }

    /**
     * Discover all documents available for a visit/SEP, with default_checked flags.
     */
    public function getVisitManifest(string $noRawat): ?array
    {
        $ctx = $this->getVisitContext($noRawat);
        if (!$ctx) {
            return null;
        }

        $pdo = $this->db->pdo();
        $documents = [];

        // 1. SEP BPJS (Default: CHECKED)
        $documents[] = [
            'key' => 'sep',
            'title' => 'Surat Eligibilitas Peserta (SEP BPJS)',
            'subtitle' => $ctx['has_real_sep'] ? ('No. SEP: ' . $ctx['no_sep_resolved']) : ('Draft / Identitas SEP Kunjungan (' . $ctx['no_sep_resolved'] . ')'),
            'category' => 'Administrasi Klaim',
            'default_checked' => true,
        ];

        // 2. Lembar INA-CBG / e-Klaim (Default: CHECKED if e-klaim server configured & log exists)
        if (!empty($ctx['has_real_sep'])) {
            $ekStmt = $pdo->prepare("SELECT id FROM mlite_eklaim_logs WHERE nomor_sep = ? LIMIT 1");
            $ekStmt->execute([$ctx['no_sep_resolved']]);
            if ($ekStmt->fetchColumn()) {
                $documents[] = [
                    'key' => 'inacbg',
                    'title' => 'Lembar Klaim Individual INA-CBG (e-Klaim)',
                    'subtitle' => 'Cetakan resmi berkas grouping INA-CBG untuk SEP ' . $ctx['no_sep_resolved'],
                    'category' => 'Administrasi Klaim',
                    'default_checked' => true,
                ];
            }
        }

        // 3. Resume Medis Pelayanan (Default: CHECKED)
        $resStmt = $pdo->prepare("SELECT COUNT(*) FROM resume_pasien WHERE no_rawat = ?");
        $resStmt->execute([$noRawat]);
        $hasResumeRalan = (int) $resStmt->fetchColumn() > 0;
        $resRanapStmt = $pdo->prepare("SELECT COUNT(*) FROM resume_pasien_ranap WHERE no_rawat = ?");
        $resRanapStmt->execute([$noRawat]);
        $hasResumeRanap = (int) $resRanapStmt->fetchColumn() > 0;

        $documents[] = [
            'key' => 'resume',
            'title' => 'Resume Medis Pelayanan (Ringkasan Pulang)',
            'subtitle' => ($hasResumeRalan || $hasResumeRanap) ? 'Resume medis DPJP tersimpan' : 'Ringkasan klinis pelayanan & diagnosis ICD-10 / ICD-9-CM',
            'category' => 'Rekam Medis Utama',
            'default_checked' => true,
        ];

        // 4. CPPT / SOAP (Default: CHECKED when available)
        $cpptRalanStmt = $pdo->prepare("SELECT COUNT(*) FROM pemeriksaan_ralan WHERE no_rawat = ?");
        $cpptRalanStmt->execute([$noRawat]);
        $jmlCpptRalan = (int) $cpptRalanStmt->fetchColumn();

        $cpptRanapStmt = $pdo->prepare("SELECT COUNT(*) FROM pemeriksaan_ranap WHERE no_rawat = ?");
        $cpptRanapStmt->execute([$noRawat]);
        $jmlCpptRanap = (int) $cpptRanapStmt->fetchColumn();

        if (($jmlCpptRalan + $jmlCpptRanap) > 0) {
            $documents[] = [
                'key' => 'cppt',
                'title' => 'Catatan Perkembangan Pasien Terintegrasi (CPPT / SOAP)',
                'subtitle' => ($jmlCpptRalan + $jmlCpptRanap) . ' entri pemeriksaan tercatat',
                'category' => 'Rekam Medis Utama',
                'default_checked' => true,
            ];
        }

        // 5. Laporan Operasi (Default: CHECKED when available)
        $opStmt = $pdo->prepare("SELECT COUNT(*) FROM operasi WHERE no_rawat = ?");
        $opStmt->execute([$noRawat]);
        $lapOpStmt = $pdo->prepare("SELECT COUNT(*) FROM laporan_operasi WHERE no_rawat = ?");
        $lapOpStmt->execute([$noRawat]);
        if ((int) $opStmt->fetchColumn() > 0 || (int) $lapOpStmt->fetchColumn() > 0) {
            $documents[] = [
                'key' => 'operasi',
                'title' => 'Laporan Operasi & Tindakan Bedah',
                'subtitle' => 'Rincian tindakan pembedahan & anestesi pasien',
                'category' => 'Rekam Medis Utama',
                'default_checked' => true,
            ];
        }

        // 6. Hasil Pemeriksaan Laboratorium (Default: CHECKED when available)
        $labStmt = $pdo->prepare("SELECT COUNT(*) FROM periksa_lab WHERE no_rawat = ?");
        $labStmt->execute([$noRawat]);
        $jmlLab = (int) $labStmt->fetchColumn();
        if ($jmlLab > 0) {
            $documents[] = [
                'key' => 'lab',
                'title' => 'Hasil Pemeriksaan Laboratorium',
                'subtitle' => $jmlLab . ' pemeriksaan laboratorium tervalidasi',
                'category' => 'Penunjang Medis',
                'default_checked' => true,
            ];
        }

        // 7. Hasil Expertise & Citra Radiologi (Default: CHECKED when available)
        $radStmt = $pdo->prepare("SELECT COUNT(*) FROM periksa_radiologi WHERE no_rawat = ?");
        $radStmt->execute([$noRawat]);
        $jmlRad = (int) $radStmt->fetchColumn();
        if ($jmlRad > 0) {
            $documents[] = [
                'key' => 'radiologi',
                'title' => 'Hasil Expertise & Citra Radiologi',
                'subtitle' => $jmlRad . ' pemeriksaan radiologi tercatat',
                'category' => 'Penunjang Medis',
                'default_checked' => true,
            ];
        }

        // 8. Resep & Kuitansi Apotek (Default: CHECKED when available)
        $aptStmt = $pdo->prepare("SELECT COUNT(*) FROM detail_pemberian_obat WHERE no_rawat = ?");
        $aptStmt->execute([$noRawat]);
        $jmlApt = (int) $aptStmt->fetchColumn();
        if ($jmlApt > 0) {
            $documents[] = [
                'key' => 'apotek',
                'title' => 'Rincian Obat & Kuitansi Apotek',
                'subtitle' => $jmlApt . ' item pemberian obat farmasi',
                'category' => 'Farmasi & Billing',
                'default_checked' => true,
            ];
        }

        // 9. Rincian Biaya Pelayanan & Billing Kasir (Default: CHECKED)
        $documents[] = [
            'key' => 'billing',
            'title' => 'Rincian Biaya Pelayanan & Billing Kasir',
            'subtitle' => 'Rekapitulasi biaya tindakan, penunjang, obat, dan kamar perawatan',
            'category' => 'Farmasi & Billing',
            'default_checked' => true,
        ];

        // 10. Berkas Digital Scan Terunggah (Default: CHECKED)
        $scanStmt = $pdo->prepare("
            SELECT b.kode, b.lokasi_file, m.nama
            FROM berkas_digital_perawatan b
            LEFT JOIN master_berkas_digital m ON m.kode = b.kode
            WHERE b.no_rawat = ?
            ORDER BY b.kode ASC, b.lokasi_file ASC
        ");
        $scanStmt->execute([$noRawat]);
        $scanRows = $scanStmt->fetchAll(\PDO::FETCH_ASSOC);
        $berkasBase = defined('WEBAPPS_PATH') ? (WEBAPPS_PATH . '/berkasrawat') : ((defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/webapps/berkasrawat');
        foreach ($scanRows as $idx => $sRow) {
            $safeFile = $this->resolveSafeFile($berkasBase, (string) ($sRow['lokasi_file'] ?? ''));
            if ($safeFile === null) {
                continue;
            }
            $extUpper = strtoupper(pathinfo($safeFile, PATHINFO_EXTENSION));
            $namaBerkas = !empty($sRow['nama']) ? $sRow['nama'] : ('Berkas Scan #' . ($idx + 1));
            $documents[] = [
                'key' => 'scan:' . $idx,
                'title' => 'Scan: ' . $namaBerkas,
                'subtitle' => basename($safeFile) . ' (' . $extUpper . ')',
                'category' => 'Berkas Scan Terunggah',
                'default_checked' => true,
            ];
        }

        // 11. Odontogram Gigi & Mulut (Optional / Default: UNCHECKED)
        try {
            $jmlOdo = 0;
            if (!empty($ctx['no_rkm_medis'])) {
                $odoRmStmt = $pdo->prepare("SELECT COUNT(*) FROM mlite_odontogram WHERE no_rkm_medis = ?");
                $odoRmStmt->execute([$ctx['no_rkm_medis']]);
                $jmlOdo = (int) $odoRmStmt->fetchColumn();
            }
            if ($jmlOdo > 0) {
                $documents[] = [
                    'key' => 'odontogram',
                    'title' => 'Pemeriksaan Odontogram Gigi & Mulut',
                    'subtitle' => $jmlOdo . ' catatan elemen gigi terdokumentasi',
                    'category' => 'Formulir RME & Lampiran',
                    'default_checked' => false,
                ];
            }
        } catch (\Throwable $e) {}

        // 12. Lembar Verifikasi Internal Casemix (Optional / Default: UNCHECKED)
        $documents[] = [
            'key' => 'verifikasi',
            'title' => 'Lembar Rekapitulasi & Checklist Verifikasi Klaim',
            'subtitle' => 'Ringkasan audit kelengkapan berkas klaim FKRTL',
            'category' => 'Formulir RME & Lampiran',
            'default_checked' => false,
        ];

        // 13. Seluruh Formulir RME (mlite_rme_form) yang terisi pada no_rawat ini (Default: UNCHECKED)
        foreach ($this->getAllowedRmeCatalog() as $form) {
            if ($form['route_cetak'] === 'cpptcetak') {
                continue;
            }
            $tbl = $form['nama_tabel'];
            $pk = ($tbl === 'mlite_triase_igd') ? 'id_triase' : (($tbl === 'rm_asesmen_keperawatan_gigi_ugd') ? 'no_rawat' : 'id');
            try {
                $fStmt = $pdo->prepare("SELECT `$pk` AS row_pk FROM `$tbl` WHERE no_rawat = ? ORDER BY `$pk` ASC");
                $fStmt->execute([$noRawat]);
                $fRows = $fStmt->fetchAll(\PDO::FETCH_ASSOC);
                $totalFRows = count($fRows);
                foreach ($fRows as $fIdx => $fRow) {
                    $pkVal = ($tbl === 'rm_asesmen_keperawatan_gigi_ugd') ? '0' : (string) $fRow['row_pk'];
                    $suffix = $totalFRows > 1 ? (' #' . ($fIdx + 1)) : '';
                    $documents[] = [
                        'key' => 'rme:' . $form['route_cetak'] . ':' . $pkVal,
                        'title' => $form['nama_form'] . $suffix,
                        'subtitle' => 'Formulir RME (' . $form['kategori'] . ')',
                        'category' => 'Formulir RME & Lampiran',
                        'default_checked' => false,
                    ];
                }
            } catch (\Throwable $e) {
                error_log('ClaimBundleService RME manifest check error (' . $tbl . '): ' . $e->getMessage());
            }
        }

        return [
            'visit' => [
                'no_rawat' => $ctx['no_rawat'],
                'no_rkm_medis' => $ctx['no_rkm_medis'],
                'nm_pasien' => $ctx['nm_pasien'],
                'no_peserta' => $ctx['no_peserta'] ?? '-',
                'no_sep' => $ctx['no_sep_resolved'],
                'has_real_sep' => $ctx['has_real_sep'],
                'tgl_registrasi' => $ctx['tgl_registrasi'],
                'nm_poli' => $ctx['nm_poli'] ?? '-',
                'nm_dokter' => $ctx['nm_dokter'] ?? '-',
                'status_lanjut' => $ctx['status_lanjut'] ?? 'Ralan',
            ],
            'documents' => $documents,
        ];
    }

    /**
     * Build PDF binary + filename for a SINGLE document item of a visit.
     */
    public function buildSingleDocumentPdf(string $noRawat, string $docKey): ?array
    {
        $ctx = $this->getVisitContext($noRawat);
        if (!$ctx) {
            return null;
        }
        $bytes = $this->renderDocKeyToPdfBytes($ctx, $docKey);
        if ($bytes === '' || substr($bytes, 0, 4) !== '%PDF') {
            return null;
        }
        $safeSep = preg_replace('/[^A-Za-z0-9_-]/', '_', $ctx['no_sep_resolved']);
        $safeKey = preg_replace('/[^A-Za-z0-9_-]/', '_', $docKey);
        return [
            'bytes' => $bytes,
            'filename' => $safeSep . '_' . $safeKey . '.pdf',
        ];
    }

    /**
     * Build ONE merged PDF containing all selected documents for a single SEP / visit.
     */
    public function buildMergedVisitPdf(string $noRawat, ?array $selectedKeys = null): ?array
    {
        $manifest = $this->getVisitManifest($noRawat);
        if (!$manifest) {
            return null;
        }
        $ctx = $this->getVisitContext($noRawat);
        $availableKeys = array_column($manifest['documents'], 'key');

        if ($selectedKeys === null) {
            $selectedKeys = [];
            foreach ($manifest['documents'] as $doc) {
                if (!empty($doc['default_checked'])) {
                    $selectedKeys[] = $doc['key'];
                }
            }
        } else {
            $selectedKeys = array_values(array_intersect($selectedKeys, $availableKeys));
        }

        if (empty($selectedKeys)) {
            return null;
        }

        $pdfChunks = [];
        foreach ($selectedKeys as $k) {
            $chunk = $this->renderDocKeyToPdfBytes($ctx, $k);
            if ($chunk !== '' && substr($chunk, 0, 4) === '%PDF') {
                $pdfChunks[] = $chunk;
            }
        }

        if (empty($pdfChunks)) {
            return null;
        }

        $mergedBytes = count($pdfChunks) === 1 ? $pdfChunks[0] : $this->mergePdfByteArrays($pdfChunks);
        $safeSep = preg_replace('/[^A-Za-z0-9_-]/', '_', $ctx['no_sep_resolved']);
        $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', trim((string) $ctx['nm_pasien']));
        $filename = $safeSep . ($safeName !== '' ? ('_' . substr($safeName, 0, 30)) : '') . '.pdf';

        return [
            'bytes' => $mergedBytes,
            'filename' => $filename,
            'no_sep' => $safeSep,
        ];
    }

    /**
     * Build ONE single combined PDF across MULTIPLE visits/SEPs ("gelondongan 1 PDF").
     */
    public function buildBulkCombinedPdf(array $noRawats): ?array
    {
        $pdfChunks = [];
        foreach ($noRawats as $nr) {
            $nr = trim((string) $nr);
            if ($nr === '') {
                continue;
            }
            $res = $this->buildMergedVisitPdf($nr, null);
            if ($res && !empty($res['bytes'])) {
                $pdfChunks[] = $res['bytes'];
            }
        }
        if (empty($pdfChunks)) {
            return null;
        }
        $merged = count($pdfChunks) === 1 ? $pdfChunks[0] : $this->mergePdfByteArrays($pdfChunks);
        return [
            'bytes' => $merged,
            'filename' => 'Klaim_BPJS_Gabungan_' . date('Ymd_His') . '.pdf',
        ];
    }

    /**
     * Merge an array of raw PDF binary strings into a single A4 PDF binary string using mPDF + FPDI.
     * Preserves 1:1 exact layout for A4 pages (Portrait & Landscape) and cleanly fits non-A4 scans onto A4.
     */
    public function mergePdfByteArrays(array $pdfChunks): string
    {
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'tempDir' => $this->getTempDir(),
        ]);

        foreach ($pdfChunks as $bytes) {
            if ($bytes === '' || substr($bytes, 0, 4) !== '%PDF') {
                continue;
            }
            try {
                $pageCount = $mpdf->setSourceFile(StreamReader::createByString($bytes));
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tplId = $mpdf->importPage($p);
                    $size = $mpdf->getTemplateSize($tplId);
                    $srcW = (float) ($size['width'] ?? 210);
                    $srcH = (float) ($size['height'] ?? 297);
                    $isLandscape = ($srcW > $srcH);

                    $targetW = $isLandscape ? 297.0 : 210.0;
                    $targetH = $isLandscape ? 210.0 : 297.0;

                    $mpdf->AddPageByArray([
                        'orientation' => $isLandscape ? 'L' : 'P',
                        'sheet-size' => 'A4',
                        'margin-left' => 0,
                        'margin-right' => 0,
                        'margin-top' => 0,
                        'margin-bottom' => 0,
                    ]);

                    if (abs($srcW - $targetW) <= 2.0 && abs($srcH - $targetH) <= 2.0) {
                        // Already A4 (e.g. official Form RME & claim docs): render 1:1 pixel-identical
                        $mpdf->useTemplate($tplId, 0, 0, $targetW, $targetH);
                    } else {
                        // External scan with different paper size (e.g. Letter/Folio/A5): fit proportionally centered on A4
                        $scale = min($targetW / max(1.0, $srcW), $targetH / max(1.0, $srcH));
                        $fitW = $srcW * $scale;
                        $fitH = $srcH * $scale;
                        $x = ($targetW - $fitW) / 2.0;
                        $y = ($targetH - $fitH) / 2.0;
                        $mpdf->useTemplate($tplId, $x, $y, $fitW, $fitH);
                    }
                }
            } catch (\Throwable $e) {
                error_log('ClaimBundleService mergePdfByteArrays error: ' . $e->getMessage());
            }
        }

        return $mpdf->Output('', 'S');
    }

    protected function htmlToPdfBytes(string $html, string $format = 'A4', array $margins = [10, 10, 10, 10]): string
    {
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'margin_left' => $margins[0],
            'margin_right' => $margins[1],
            'margin_top' => $margins[2],
            'margin_bottom' => $margins[3],
            'default_font' => 'sans-serif',
            'tempDir' => $this->getTempDir(),
        ]);
        $mpdf->WriteHTML($html);
        return $mpdf->Output('', 'S');
    }

    /**
     * Dispatch rendering for a specific document key.
     */
    protected function renderDocKeyToPdfBytes(array $ctx, string $docKey): string
    {
        try {
            if ($docKey === 'sep') {
                return $this->renderSepPdf($ctx);
            }
            if ($docKey === 'inacbg') {
                return $this->renderInacbgPdf($ctx);
            }
            if ($docKey === 'resume') {
                return $this->renderResumePdf($ctx);
            }
            if ($docKey === 'cppt') {
                return $this->renderCpptPdf($ctx);
            }
            if ($docKey === 'operasi') {
                return $this->renderOperasiPdf($ctx);
            }
            if ($docKey === 'lab') {
                return $this->renderLabPdf($ctx);
            }
            if ($docKey === 'radiologi') {
                return $this->renderRadiologiPdf($ctx);
            }
            if ($docKey === 'apotek') {
                return $this->renderApotekPdf($ctx);
            }
            if ($docKey === 'billing') {
                return $this->renderBillingPdf($ctx);
            }
            if ($docKey === 'odontogram') {
                return $this->renderOdontogramPdf($ctx);
            }
            if ($docKey === 'verifikasi') {
                return $this->renderVerifikasiPdf($ctx);
            }
            if (strpos($docKey, 'rme:') === 0) {
                $parts = explode(':', $docKey, 3);
                $routeCetak = $parts[1] ?? '';
                $rowPk = $parts[2] ?? '';
                return $this->renderRmeFormPdf($ctx['no_rawat'], $routeCetak, $rowPk);
            }
            if (strpos($docKey, 'scan:') === 0) {
                $idx = (int) substr($docKey, 5);
                return $this->renderScanBerkasPdf($ctx, $idx);
            }
        } catch (\Throwable $e) {
            error_log('ClaimBundleService renderDocKeyToPdfBytes (' . $docKey . ') error: ' . $e->getMessage());
        }
        return '';
    }

    protected function buildBaseStyles(): string
    {
        return '
        <style>
            body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #1e293b; line-height: 1.4; }
            .kop-img { width: 100%; height: auto; margin-bottom: 8px; }
            .doc-banner { background-color: #eff6ff; border: 1px solid #bfdbfe; padding: 7px 12px; margin-bottom: 12px; }
            .doc-banner-title { font-size: 11.5pt; font-weight: bold; color: #1e40af; text-transform: uppercase; margin: 0; }
            .doc-banner-sub { font-size: 8.5pt; color: #475569; margin-top: 2px; }
            .sec-head { font-size: 9.5pt; font-weight: bold; text-transform: uppercase; color: #0f172a; background: #f1f5f9; border-left: 3px solid #2563eb; padding: 4px 8px; margin: 10px 0 6px 0; }
            table.kv { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 9.5pt; }
            table.kv td { padding: 2.5px 4px; vertical-align: top; }
            table.kv td.lbl { width: 18%; color: #475569; font-weight: bold; }
            table.kv td.sep { width: 2%; text-align: center; }
            table.kv td.val { width: 30%; color: #0f172a; }
            table.grid { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9pt; }
            table.grid th { background-color: #f8fafc; border: 1px solid #94a3b8; padding: 5px 7px; text-align: left; font-weight: bold; color: #0f172a; }
            table.grid td { border: 1px solid #cbd5e1; padding: 4.5px 7px; vertical-align: top; }
            .text-right { text-align: right; }
            .text-center { text-align: center; }
            .sign-table { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 9.5pt; }
            .sign-table td { text-align: center; vertical-align: top; }
            .tte-qr-wrap { margin: 6px auto 4px auto; text-align: center; }
            .tte-qr-img { width: 52px; height: 52px; border: 1px solid #cbd5e1; padding: 2px; background: #ffffff; }
            .tte-badge { font-size: 7.5pt; font-weight: bold; color: #15803d; margin-top: 2px; }
            .tte-meta { font-size: 7pt; color: #64748b; margin-top: 1px; }
        </style>';
    }

    protected function buildTteQrDataUri(array $sigRow): string
    {
        $instansi = (string) ($this->settings->get('settings.nama_instansi') ?: 'RSGM Gusti Hasan Aman');
        $payload = \Systems\Lib\TteQrHelper::buildMetadataPayload($sigRow, $instansi);
        return \Systems\Lib\TteQrHelper::buildQrDataUri($payload, 4, 4);
    }

    protected function resolveTteRecord(array $refTypes, array $refIds, bool $allowPrefix = false): ?array
    {
        if (empty($refTypes) || empty($refIds)) {
            return null;
        }
        try {
            $pdo = $this->db->pdo();
            foreach ($refTypes as $rt) {
                foreach ($refIds as $rid) {
                    $rid = trim((string) $rid);
                    if ($rid === '') {
                        continue;
                    }
                    if ($allowPrefix) {
                        $stmt = $pdo->prepare("SELECT ref_type, ref_id, signer_id, signer_name, signer_role, signature_hash, signed_at, legal_basis FROM mlite_esignatures WHERE ref_type = ? AND ref_id LIKE ? ORDER BY id DESC LIMIT 1");
                        $stmt->execute([$rt, $rid . '%']);
                    } else {
                        $stmt = $pdo->prepare("SELECT ref_type, ref_id, signer_id, signer_name, signer_role, signature_hash, signed_at, legal_basis FROM mlite_esignatures WHERE ref_type = ? AND ref_id = ? ORDER BY id DESC LIMIT 1");
                        $stmt->execute([$rt, $rid]);
                    }
                    $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                    if ($row && !empty($row['signature_hash'])) {
                        $qr = $this->buildTteQrDataUri($row);
                        if ($qr !== '') {
                            $row['qr_data_uri'] = $qr;
                            return $row;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

    protected function renderTteSlotHtml(string $roleTitle, string $fallbackName, ?array $tte, string $dateLine = ''): string
    {
        $top = $dateLine !== '' ? ('<div>' . $this->e($dateLine) . '</div>') : '';
        $displayName = (!empty($tte['signer_name']) ? (string) $tte['signer_name'] : $fallbackName);
        if ($tte && !empty($tte['qr_data_uri'])) {
            $signedAt = !empty($tte['signed_at']) ? ('Ditandatangani: ' . $tte['signed_at']) : '';
            $shortHash = !empty($tte['signature_hash']) ? ('ID: ' . strtoupper(substr((string) $tte['signature_hash'], 0, 10))) : '';
            $metaLine = trim($signedAt . ($signedAt && $shortHash ? ' • ' : '') . $shortHash);
            return $top
                . '<div style="font-weight:bold;">' . $this->e($roleTitle) . '</div>'
                . '<div class="tte-qr-wrap">'
                . '<img src="' . $this->e($tte['qr_data_uri']) . '" class="tte-qr-img" alt="QR TTE">'
                . '<div class="tte-badge">TTE Terverifikasi Elektronik</div>'
                . '</div>'
                . '<div style="font-weight:bold; text-decoration:underline;">' . $this->e($displayName) . '</div>'
                . ($metaLine !== '' ? ('<div class="tte-meta">' . $this->e($metaLine) . '</div>') : '');
        }
        return $top
            . '<div style="font-weight:bold; margin-bottom:46px;">' . $this->e($roleTitle) . '</div>'
            . '<div style="font-weight:bold; text-decoration:underline;">' . $this->e($displayName) . '</div>';
    }

    protected function renderKopHtml(string $title, string $subtitle = ''): string
    {
        $kop = $this->getKopPath();
        $kopImg = $kop !== '' ? '<img src="' . $this->e($kop) . '" class="kop-img">' : '';
        return $kopImg . '
        <div class="doc-banner">
            <div class="doc-banner-title">' . $this->e($title) . '</div>
            ' . ($subtitle !== '' ? '<div class="doc-banner-sub">' . $this->e($subtitle) . '</div>' : '') . '
        </div>';
    }

    protected function renderPatientHeaderTable(array $ctx): string
    {
        $jk = (($ctx['jk'] ?? '') === 'L') ? 'Laki-Laki' : 'Perempuan';
        $jenisRawat = (($ctx['status_lanjut'] ?? 'Ralan') === 'Ranap') ? 'Rawat Inap' : 'Rawat Jalan';
        return '
        <table class="kv">
            <tr>
                <td class="lbl">Nama Pasien</td><td class="sep">:</td><td class="val"><b>' . $this->e($ctx['nm_pasien']) . '</b></td>
                <td class="lbl">No. Rekam Medis</td><td class="sep">:</td><td class="val"><b>' . $this->e($ctx['no_rkm_medis']) . '</b></td>
            </tr>
            <tr>
                <td class="lbl">Tgl. Lahir / JK</td><td class="sep">:</td><td class="val">' . $this->e($ctx['tgl_lahir']) . ' (' . $jk . ')</td>
                <td class="lbl">No. SEP / Kartu</td><td class="sep">:</td><td class="val"><b>' . $this->e($ctx['no_sep_resolved']) . '</b> / ' . $this->e($ctx['no_peserta'] ?: '-') . '</td>
            </tr>
            <tr>
                <td class="lbl">Unit / Poliklinik</td><td class="sep">:</td><td class="val">' . $this->e($ctx['nm_poli'] ?: '-') . ' (' . $jenisRawat . ')</td>
                <td class="lbl">Tgl. Pelayanan</td><td class="sep">:</td><td class="val">' . $this->e($ctx['tgl_registrasi']) . ' (' . $this->e($ctx['no_rawat']) . ')</td>
            </tr>
            <tr>
                <td class="lbl">Dokter DPJP</td><td class="sep">:</td><td class="val">' . $this->e($ctx['nm_dokter'] ?: '-') . '</td>
                <td class="lbl">Penjamin</td><td class="sep">:</td><td class="val">' . $this->e($ctx['png_jawab'] ?: 'BPJS Kesehatan') . '</td>
            </tr>
        </table>';
    }

    /**
     * 1. Render Official SEP BPJS Slip
     */
    protected function renderSepPdf(array $ctx): string
    {
        // Check if SEP scan exists in berkas_digital_perawatan when bridging_sep is empty
        if (empty($ctx['sep_row'])) {
            $kodeSep = $this->settings->get('vedika.sep') ?: 'DIG001';
            $stmt = $this->db->pdo()->prepare("SELECT lokasi_file FROM berkas_digital_perawatan WHERE no_rawat = ? AND kode = ? LIMIT 1");
            $stmt->execute([$ctx['no_rawat'], $kodeSep]);
            $scanRow = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($scanRow && !empty($scanRow['lokasi_file'])) {
                $berkasBase = defined('WEBAPPS_PATH') ? (WEBAPPS_PATH . '/berkasrawat') : ((defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/webapps/berkasrawat');
                $safeFile = $this->resolveSafeFile($berkasBase, (string) $scanRow['lokasi_file']);
                if ($safeFile !== null) {
                    return $this->convertFileToPdfBytes($safeFile, 'Surat Eligibilitas Peserta (SEP)');
                }
            }
        }

        $sep = $ctx['sep_row'] ?: [];
        $diagStmt = $this->db->pdo()->prepare("
            SELECT d.kd_penyakit, p.nm_penyakit
            FROM diagnosa_pasien d
            JOIN penyakit p ON p.kd_penyakit = d.kd_penyakit
            WHERE d.no_rawat = ?
            ORDER BY d.prioritas ASC
            LIMIT 1
        ");
        $diagStmt->execute([$ctx['no_rawat']]);
        $diagRow = $diagStmt->fetch(\PDO::FETCH_ASSOC);

        $noSep = $sep['no_sep'] ?? $ctx['no_sep_resolved'];
        $tglSep = $sep['tglsep'] ?? $ctx['tgl_registrasi'];
        $noKartu = $sep['no_kartu'] ?? ($ctx['no_peserta'] ?: '-');
        $noMr = $sep['nomr'] ?? $ctx['no_rkm_medis'];
        $namaPeserta = $sep['nama_pasien'] ?? $ctx['nm_pasien'];
        $tglLahir = $sep['tanggal_lahir'] ?? $ctx['tgl_lahir'];
        $jkelRaw = $sep['jkel'] ?? $ctx['jk'];
        $kelamin = ($jkelRaw === 'L' || $jkelRaw === '1' || stripos((string) $jkelRaw, 'Laki') !== false) ? 'Laki-Laki' : 'Perempuan';
        $noTelp = $sep['notelep'] ?? ($ctx['no_tlp'] ?: '-');
        $poliTujuan = $sep['nmpolitujuan'] ?? ($ctx['nm_poli'] ?: '-');
        $dokter = !empty($sep['nmdpjplayanan']) ? $sep['nmdpjplayanan'] : ($ctx['nm_dokter'] ?: '-');
        $faskesPerujuk = $sep['nmppkrujukan'] ?? '-';
        $diagAwal = !empty($sep['diagawal'])
            ? ($sep['diagawal'] . (!empty($sep['nmdiagnosaawal']) ? ' - ' . $sep['nmdiagnosaawal'] : ''))
            : ($diagRow ? ($diagRow['kd_penyakit'] . ' - ' . $diagRow['nm_penyakit']) : '-');
        $catatan = $sep['catatan'] ?? '-';
        $peserta = $sep['peserta'] ?? ($ctx['png_jawab'] ?: 'BPJS Kesehatan');
        $jnsRawat = ((isset($sep['jnspelayanan']) && (string) $sep['jnspelayanan'] === '1') || ($ctx['status_lanjut'] ?? '') === 'Ranap') ? 'R.Inap' : 'R.Jalan';
        $klsHak = !empty($sep['klsrawat']) ? ('Kelas ' . $sep['klsrawat']) : 'Kelas 3';
        $namaInstansi = strtoupper((string) ($this->settings->get('settings.nama_instansi') ?: 'RSGM GUSTI HASAN AMAN'));
        $bpjsLogo = $this->getBpjsLogoPath();
        $logoHtml = $bpjsLogo !== '' ? '<img src="' . $this->e($bpjsLogo) . '" style="height:36px; width:auto;">' : '<b>BPJS KESEHATAN</b>';

        $html = '
        <style>
            body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #000; }
            .sep-box { border: 1px solid #000; padding: 14px 18px; }
            .sep-tbl { width: 100%; border-collapse: collapse; font-size: 9.5pt; line-height: 1.45; }
            .sep-tbl td { padding: 1.5px 2px; vertical-align: top; }
        </style>
        <div class="sep-box">
            <table style="width:100%; border-collapse:collapse; margin-bottom:10px;">
                <tr>
                    <td style="width:185px; vertical-align:middle;">' . $logoHtml . '</td>
                    <td style="vertical-align:middle;">
                        <div style="font-size:12.5pt; font-weight:bold;">SURAT ELEGIBILITAS PESERTA</div>
                        <div style="font-size:11.5pt; font-weight:bold;">' . $this->e($namaInstansi) . '</div>
                    </td>
                </tr>
            </table>
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="width:58%; vertical-align:top; padding-right:12px;">
                        <table class="sep-tbl">
                            <tr><td style="width:100px;">No.SEP</td><td style="width:10px;">:</td><td><b>' . $this->e($noSep) . '</b></td></tr>
                            <tr><td>Tgl.SEP</td><td>:</td><td>' . $this->e($tglSep) . '</td></tr>
                            <tr><td>No.Kartu</td><td>:</td><td>' . $this->e($noKartu) . ' ( MR. ' . $this->e($noMr) . ' )</td></tr>
                            <tr><td>Nama Peserta</td><td>:</td><td><b>' . $this->e($namaPeserta) . '</b></td></tr>
                            <tr><td>Tgl.Lahir</td><td>:</td><td>' . $this->e($tglLahir) . ' &nbsp;&nbsp;Kelamin : ' . $this->e($kelamin) . '</td></tr>
                            <tr><td>No.Telepon</td><td>:</td><td>' . $this->e($noTelp) . '</td></tr>
                            <tr><td>Sub/Spesialis</td><td>:</td><td>' . $this->e($poliTujuan) . '</td></tr>
                            <tr><td>Dokter</td><td>:</td><td>' . $this->e($dokter) . '</td></tr>
                            <tr><td>Faskes Perujuk</td><td>:</td><td>' . $this->e($faskesPerujuk) . '</td></tr>
                            <tr><td>Diagnosa Awal</td><td>:</td><td>' . $this->e($diagAwal) . '</td></tr>
                            <tr><td>Catatan</td><td>:</td><td>' . $this->e($catatan) . '</td></tr>
                        </table>
                    </td>
                    <td style="width:42%; vertical-align:top;">
                        <table class="sep-tbl">
                            <tr><td style="width:90px;">Peserta</td><td style="width:10px;">:</td><td>' . $this->e($peserta) . '</td></tr>
                            <tr><td>Jns.Rawat</td><td>:</td><td>' . $this->e($jnsRawat) . '</td></tr>
                            <tr><td>Jns.Kunjungan</td><td>:</td><td>- Kunjungan Pelayanan FKRTL</td></tr>
                            <tr><td>Poli Perujuk</td><td>:</td><td>-</td></tr>
                            <tr><td>Kls.Hak</td><td>:</td><td>' . $this->e($klsHak) . '</td></tr>
                            <tr><td>Kls.Rawat</td><td>:</td><td>-</td></tr>
                        </table>
                        <div style="margin-top:26px; text-align:center; font-size:9.5pt;">
                            <div>Persetujuan</div>
                            <div>Pasien/Keluarga Pasien</div>
                            <div style="height:44px;"></div>
                            <div>( ' . $this->e($namaPeserta) . ' )</div>
                        </div>
                    </td>
                </tr>
            </table>
            <div style="margin-top:8px; font-size:8pt; color:#333; display:flex; justify-content:space-between;">
                <span>* Saya menyetujui BPJS Kesehatan menggunakan informasi medis pasien jika diperlukan. SEP bukan sebagai bukti penjaminan peserta.</span>
            </div>
            <div style="text-align:right; font-size:8pt; margin-top:4px;">Cetakan Klaim Digital ' . date('d-m-Y H:i:s') . '</div>
        </div>';

        return $this->htmlToPdfBytes($html, 'A4', [10, 10, 10, 10]);
    }

    /**
     * 2. Fetch INA-CBG claim_print PDF if available from E-Klaim WS
     */
    protected function renderInacbgPdf(array $ctx): string
    {
        if (empty($ctx['has_real_sep'])) {
            return '';
        }
        $key = $this->settings->get('vedika.eklaim_key');
        $url = $this->settings->get('vedika.eklaim_url');
        if (empty($key) || empty($url) || $this->vedikaAdmin === null) {
            return '';
        }
        try {
            $ref = new \ReflectionMethod($this->vedikaAdmin, 'Request');
            $ref->setAccessible(true);
            $payload = json_encode([
                'metadata' => ['method' => 'claim_print'],
                'data' => ['nomor_sep' => $ctx['no_sep_resolved']],
            ]);
            $msg = $ref->invoke($this->vedikaAdmin, $payload);
            if (is_array($msg) && ($msg['metadata']['message'] ?? '') === 'Ok' && !empty($msg['data'])) {
                $decoded = base64_decode((string) $msg['data'], true);
                if ($decoded !== false && substr($decoded, 0, 4) === '%PDF') {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            error_log('ClaimBundleService renderInacbgPdf error: ' . $e->getMessage());
        }
        return '';
    }

    /**
     * 3. Render Resume Medis Pelayanan (Ralan / Ranap)
     */
    protected function renderResumePdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $noRawat = $ctx['no_rawat'];

        $diagStmt = $pdo->prepare("
            SELECT d.kd_penyakit, d.prioritas, p.nm_penyakit
            FROM diagnosa_pasien d
            JOIN penyakit p ON p.kd_penyakit = d.kd_penyakit
            WHERE d.no_rawat = ?
            ORDER BY d.prioritas ASC
        ");
        $diagStmt->execute([$noRawat]);
        $diagnosas = $diagStmt->fetchAll(\PDO::FETCH_ASSOC);

        $prosStmt = $pdo->prepare("
            SELECT pr.kode, pr.prioritas, i.deskripsi_panjang, i.deskripsi_pendek
            FROM prosedur_pasien pr
            JOIN icd9 i ON i.kode = pr.kode
            WHERE pr.no_rawat = ?
            ORDER BY pr.prioritas ASC
        ");
        $prosStmt->execute([$noRawat]);
        $prosedurs = $prosStmt->fetchAll(\PDO::FETCH_ASSOC);

        $resRalanStmt = $pdo->prepare("
            SELECT rp.*, d.nm_dokter
            FROM resume_pasien rp
            LEFT JOIN dokter d ON d.kd_dokter = rp.kd_dokter
            WHERE rp.no_rawat = ?
            LIMIT 1
        ");
        $resRalanStmt->execute([$noRawat]);
        $res = $resRalanStmt->fetch(\PDO::FETCH_ASSOC);

        if (!$res) {
            $resRanapStmt = $pdo->prepare("
                SELECT rr.*, d.nm_dokter
                FROM resume_pasien_ranap rr
                LEFT JOIN dokter d ON d.kd_dokter = rr.kd_dokter
                WHERE rr.no_rawat = ?
                LIMIT 1
            ");
            $resRanapStmt->execute([$noRawat]);
            $res = $resRanapStmt->fetch(\PDO::FETCH_ASSOC);
        }

        $soapStmt = $pdo->prepare("SELECT * FROM pemeriksaan_ralan WHERE no_rawat = ? ORDER BY tgl_perawatan DESC, jam_rawat DESC LIMIT 1");
        $soapStmt->execute([$noRawat]);
        $lastSoap = $soapStmt->fetch(\PDO::FETCH_ASSOC);
        if (!$lastSoap) {
            $soapRanapStmt = $pdo->prepare("SELECT * FROM pemeriksaan_ranap WHERE no_rawat = ? ORDER BY tgl_perawatan DESC, jam_rawat DESC LIMIT 1");
            $soapRanapStmt->execute([$noRawat]);
            $lastSoap = $soapRanapStmt->fetch(\PDO::FETCH_ASSOC);
        }

        $keluhan = $res['keluhan_utama'] ?? ($lastSoap['keluhan'] ?? '-');
        $jalannya = $res['jalannya_penyakit'] ?? ($lastSoap['pemeriksaan'] ?? '-');
        $fisik = $res['pemeriksaan_fisik'] ?? ($lastSoap
            ? ('TD: ' . ($lastSoap['tensi'] ?? '-') . ' mmHg | Nadi: ' . ($lastSoap['nadi'] ?? '-') . ' x/m | Suhu: ' . ($lastSoap['suhu_tubuh'] ?? '-') . ' C | RR: ' . ($lastSoap['respirasi'] ?? '-') . ' x/m | SpO2: ' . ($lastSoap['spo2'] ?? '-') . '%')
            : '-');
        $penunjang = $res['pemeriksaan_penunjang'] ?? '-';
        $hasilLab = $res['hasil_laborat'] ?? '-';
        $kondisiPulang = $res['kondisi_pulang'] ?? ($res['keadaan'] ?? ($lastSoap['evaluasi'] ?? 'Pulang / Perbaikan'));
        $obatPulang = $res['obat_pulang'] ?? ($lastSoap['rtl'] ?? 'Sesuai terapi resep DPJP');
        $dpjpNama = $res['nm_dokter'] ?? ($ctx['nm_dokter'] ?: '-');

        $diagRowsHtml = '';
        if (!empty($diagnosas)) {
            foreach ($diagnosas as $d) {
                $kat = ((int) $d['prioritas'] === 1) ? 'Diagnosa Utama' : ('Diagnosa Sekunder #' . $d['prioritas']);
                $diagRowsHtml .= '<tr><td>' . $this->e($kat) . '</td><td><b>' . $this->e($d['kd_penyakit']) . '</b></td><td>' . $this->e($d['nm_penyakit']) . '</td></tr>';
            }
        } elseif (!empty($res['diagnosa_utama'])) {
            $diagRowsHtml .= '<tr><td>Diagnosa Utama</td><td><b>' . $this->e($res['kd_diagnosa_utama'] ?? '-') . '</b></td><td>' . $this->e($res['diagnosa_utama']) . '</td></tr>';
        } else {
            $diagRowsHtml .= '<tr><td colspan="3" class="text-center">Belum ada diagnosis ICD-10 tercatat</td></tr>';
        }

        $prosRowsHtml = '';
        if (!empty($prosedurs)) {
            foreach ($prosedurs as $p) {
                $prosRowsHtml .= '<tr><td>Prosedur ICD-9-CM</td><td><b>' . $this->e($p['kode']) . '</b></td><td>' . $this->e($p['deskripsi_panjang'] ?: $p['deskripsi_pendek']) . '</td></tr>';
            }
        } elseif (!empty($res['prosedur_utama'])) {
            $prosRowsHtml .= '<tr><td>Prosedur Utama</td><td><b>' . $this->e($res['kd_prosedur_utama'] ?? '-') . '</b></td><td>' . $this->e($res['prosedur_utama']) . '</td></tr>';
        } else {
            $prosRowsHtml .= '<tr><td colspan="3" class="text-center">Tidak ada prosedur ICD-9-CM tercatat</td></tr>';
        }

        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Resume Medis Pelayanan Pasien (Ringkasan Pulang)', 'Dokumen Klaim JKN / BPJS Kesehatan')
            . $this->renderPatientHeaderTable($ctx)
            . '<div class="sec-head">A. Ringkasan Anamnesis & Pemeriksaan Klinis</div>
            <table class="grid">
                <tr><th width="28%">Keluhan Utama</th><td>' . nl2br($this->e($keluhan)) . '</td></tr>
                <tr><th>Pemeriksaan Fisik / Tanda Vital</th><td>' . nl2br($this->e($fisik)) . '</td></tr>
                <tr><th>Jalannya Penyakit / Pemeriksaan Klinis</th><td>' . nl2br($this->e($jalannya)) . '</td></tr>
                <tr><th>Pemeriksaan Penunjang / Laboratorium</th><td>' . nl2br($this->e($penunjang . ($hasilLab !== '-' ? "\n" . $hasilLab : ''))) . '</td></tr>
            </table>
            <div class="sec-head">B. Diagnosis (ICD-10) & Tindakan / Prosedur (ICD-9-CM)</div>
            <table class="grid">
                <thead><tr><th width="25%">Jenis</th><th width="15%">Kode</th><th>Deskripsi Medis</th></tr></thead>
                <tbody>' . $diagRowsHtml . $prosRowsHtml . '</tbody>
            </table>
            <div class="sec-head">C. Kondisi Keluar & Terapi Pulang</div>
            <table class="grid">
                <tr><th width="28%">Kondisi Saat Pulang</th><td>' . $this->e($kondisiPulang) . '</td></tr>
                <tr><th>Terapi / Obat Pulang & Instruksi</th><td>' . nl2br($this->e($obatPulang)) . '</td></tr>
            </table>
            <table class="sign-table">
                <tr>
                    <td width="55%"></td>
                    <td width="45%">' . $this->renderTteSlotHtml(
                        'Dokter Penanggung Jawab Pelayanan (DPJP)',
                        $dpjpNama,
                        $this->resolveTteRecord(['resume_medis', 'resume_ralan', 'resume_ranap'], [$noRawat, str_replace('/', '', $noRawat)]),
                        'Banjarmasin, ' . $ctx['tgl_registrasi']
                    ) . '</td>
                </tr>
            </table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 4. Render CPPT (Uses official RSGM Form_Rme cpptcetak if available, fallback to clean SOAP table)
     */
    protected function renderCpptPdf(array $ctx): string
    {
        $this->getKopPath();
        $rmeAdmin = $this->getFormRmeAdmin();
        if ($rmeAdmin !== null) {
            try {
                $bytes = $rmeAdmin->renderOfficialPdfBytes('cpptcetak', $ctx['no_rawat']);
                if (is_string($bytes) && substr($bytes, 0, 4) === '%PDF') {
                    return $bytes;
                }
            } catch (\Throwable $e) {
                error_log('ClaimBundleService cpptcetak delegate error: ' . $e->getMessage());
            }
        }

        // Clean fallback CPPT table
        $pdo = $this->db->pdo();
        $s1 = $pdo->prepare("SELECT tgl_perawatan, jam_rawat, suhu_tubuh, tensi, nadi, respirasi, spo2, keluhan, pemeriksaan, penilaian, rtl, instruksi, evaluasi, nip FROM pemeriksaan_ralan WHERE no_rawat = ? ORDER BY tgl_perawatan ASC, jam_rawat ASC");
        $s1->execute([$ctx['no_rawat']]);
        $rows1 = $s1->fetchAll(\PDO::FETCH_ASSOC);

        $s2 = $pdo->prepare("SELECT tgl_perawatan, jam_rawat, suhu_tubuh, tensi, nadi, respirasi, spo2, keluhan, pemeriksaan, penilaian, rtl, instruksi, evaluasi, nip FROM pemeriksaan_ranap WHERE no_rawat = ? ORDER BY tgl_perawatan ASC, jam_rawat ASC");
        $s2->execute([$ctx['no_rawat']]);
        $rows2 = $s2->fetchAll(\PDO::FETCH_ASSOC);

        $all = array_merge($rows1, $rows2);
        $tr = '';
        foreach ($all as $idx => $r) {
            $tr .= '<tr>
                <td class="text-center">' . ($idx + 1) . '</td>
                <td>' . $this->e($r['tgl_perawatan']) . '<br>' . $this->e($r['jam_rawat']) . '</td>
                <td>
                    <b>S:</b> ' . nl2br($this->e($r['keluhan'])) . '<br>
                    <b>O:</b> ' . nl2br($this->e($r['pemeriksaan'])) . ' (TD: ' . $this->e($r['tensi']) . ', N: ' . $this->e($r['nadi']) . ', S: ' . $this->e($r['suhu_tubuh']) . ')<br>
                    <b>A:</b> ' . nl2br($this->e($r['penilaian'])) . '<br>
                    <b>P:</b> ' . nl2br($this->e($r['rtl'])) . '
                </td>
                <td>' . nl2br($this->e($r['instruksi'])) . '</td>
            </tr>';
        }
        if ($tr === '') {
            return '';
        }

        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Catatan Perkembangan Pasien Terintegrasi (CPPT)', 'Dokumentasi Klinis SOAP')
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid">
                <thead><tr><th width="6%">No</th><th width="16%">Tanggal/Jam</th><th width="53%">Hasil Pemeriksaan (SOAP)</th><th width="25%">Instruksi PPA</th></tr></thead>
                <tbody>' . $tr . '</tbody>
            </table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 5. Render Laporan Operasi
     */
    protected function renderOperasiPdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $opStmt = $pdo->prepare("
            SELECT o.*, pk.nm_perawatan
            FROM operasi o
            LEFT JOIN paket_operasi pk ON pk.kode_paket = o.kode_paket
            WHERE o.no_rawat = ?
            ORDER BY o.tgl_operasi ASC
        ");
        $opStmt->execute([$ctx['no_rawat']]);
        $ops = $opStmt->fetchAll(\PDO::FETCH_ASSOC);

        $lapStmt = $pdo->prepare("SELECT * FROM laporan_operasi WHERE no_rawat = ?");
        $lapStmt->execute([$ctx['no_rawat']]);
        $laps = $lapStmt->fetchAll(\PDO::FETCH_ASSOC);

        if (empty($ops) && empty($laps)) {
            return '';
        }

        $opHtml = '';
        if (!empty($ops)) {
            $opHtml .= '<div class="sec-head">Daftar Tindakan Operasi / Bedah</div><table class="grid"><thead><tr><th>Tanggal Operasi</th><th>Tindakan Paket Operasi</th><th>Kategori</th><th>Jenis Anestesi</th></tr></thead><tbody>';
            foreach ($ops as $o) {
                $opHtml .= '<tr><td>' . $this->e($o['tgl_operasi']) . '</td><td><b>' . $this->e($o['nm_perawatan'] ?: $o['kode_paket']) . '</b></td><td>' . $this->e($o['kategori'] ?? '-') . '</td><td>' . $this->e($o['jenis_anasthesi'] ?? '-') . '</td></tr>';
            }
            $opHtml .= '</tbody></table>';
        }

        foreach ($laps as $l) {
            $opHtml .= '<div class="sec-head">Uraian Laporan Operasi (' . $this->e($l['tanggal'] ?? '') . ')</div>
            <table class="grid">
                <tr><th width="28%">Diagnosa Pre-Operatif</th><td>' . $this->e($l['diagnosa_preop'] ?? '-') . '</td></tr>
                <tr><th>Diagnosa Post-Operatif</th><td>' . $this->e($l['diagnosa_postop'] ?? '-') . '</td></tr>
                <tr><th>Jaringan Dieksisi / Insisi</th><td>' . $this->e($l['jaringan_dieksekusi'] ?? '-') . ' (PA: ' . $this->e($l['permintaan_pa'] ?? '-') . ')</td></tr>
                <tr><th>Waktu Selesai Operasi</th><td>' . $this->e($l['selesaioperasi'] ?? '-') . '</td></tr>
                <tr><th>Jalannya Operasi</th><td>' . nl2br($this->e($l['laporan_operasi'] ?? '-')) . '</td></tr>
            </table>';
        }

        $opTte = $this->resolveTteRecord(['laporan_operasi'], [$noRawat, str_replace('/', '', $noRawat)]);
        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Laporan Operasi & Tindakan Pembedahan', 'Lampiran Klinis Klaim BPJS Kesehatan')
            . $this->renderPatientHeaderTable($ctx)
            . $opHtml
            . '<table class="sign-table"><tr><td width="55%"></td><td width="45%">'
            . $this->renderTteSlotHtml('Dokter Operator / DPJP', $ctx['nm_dokter'] ?: '-', $opTte, 'Banjarmasin, ' . $ctx['tgl_registrasi'])
            . '</td></tr></table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 6. Render Hasil Pemeriksaan Laboratorium
     */
    protected function renderLabPdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $noRawat = $ctx['no_rawat'];

        $pStmt = $pdo->prepare("
            SELECT pl.*, j.nm_perawatan
            FROM periksa_lab pl
            JOIN jns_perawatan_lab j ON j.kd_jenis_prw = pl.kd_jenis_prw
            WHERE pl.no_rawat = ?
            ORDER BY pl.tgl_periksa ASC, pl.jam ASC
        ");
        $pStmt->execute([$noRawat]);
        $tests = $pStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (empty($tests)) {
            return '';
        }

        $skStmt = $pdo->prepare("SELECT * FROM detail_cetak_lab WHERE no_rawat = ? LIMIT 1");
        $skStmt->execute([$noRawat]);
        $sk = $skStmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        $pjNama = 'dr. Burhanuddin Said, Sp.PK';
        $pjKd = (string) ($this->settings->get('settings.pj_laboratorium') ?? '');
        if ($pjKd !== '') {
            $pjStmt = $pdo->prepare("SELECT nm_dokter FROM dokter WHERE kd_dokter = ? LIMIT 1");
            $pjStmt->execute([$pjKd]);
            $pjRow = $pjStmt->fetch(\PDO::FETCH_ASSOC);
            if (!empty($pjRow['nm_dokter'])) {
                $pjNama = $pjRow['nm_dokter'];
            }
        }
        $petugasLab = !empty($sk['petugas_pelaksana']) ? html_entity_decode((string) $sk['petugas_pelaksana'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '-';

        $isMale = (($ctx['jk'] ?? 'L') === 'L');
        $isAdult = ((int) ($ctx['umurdaftar'] ?? 20) >= 16 || ($ctx['sttsumur'] ?? 'Th') === 'Th');

        $rowsHtml = '';
        $no = 1;
        foreach ($tests as $t) {
            $rowsHtml .= '<tr style="background:#f1f5f9;"><td class="text-center"><b>' . ($no++) . '</b></td><td colspan="4"><b>' . $this->e($t['nm_perawatan']) . '</b> <span style="font-size:8pt; color:#475569;">(' . $this->e($t['tgl_periksa'] . ' ' . $t['jam']) . ')</span></td></tr>';

            $dStmt = $pdo->prepare("
                SELECT dl.*, tl.Pemeriksaan, tl.satuan, tl.nilai_rujukan_ld, tl.nilai_rujukan_la, tl.nilai_rujukan_pd, tl.nilai_rujukan_pa
                FROM detail_periksa_lab dl
                JOIN template_laboratorium tl ON tl.id_template = dl.id_template
                WHERE dl.no_rawat = ? AND dl.kd_jenis_prw = ? AND dl.tgl_periksa = ? AND dl.jam = ?
                ORDER BY tl.urut ASC, tl.id_template ASC
            ");
            $dStmt->execute([$noRawat, $t['kd_jenis_prw'], $t['tgl_periksa'], $t['jam']]);
            foreach ($dStmt->fetchAll(\PDO::FETCH_ASSOC) as $d) {
                $rujukan = $isMale
                    ? ($isAdult ? ($d['nilai_rujukan_ld'] ?? '') : ($d['nilai_rujukan_la'] ?? ''))
                    : ($isAdult ? ($d['nilai_rujukan_pd'] ?? '') : ($d['nilai_rujukan_pa'] ?? ''));
                $rowsHtml .= '<tr>
                    <td></td>
                    <td>' . $this->e($d['Pemeriksaan']) . '</td>
                    <td class="text-center"><b>' . $this->e($d['nilai']) . '</b></td>
                    <td class="text-center">' . $this->e($d['satuan']) . '</td>
                    <td>' . $this->e($rujukan ?: ($d['nilai_rujukan'] ?? '-')) . '</td>
                </tr>';
            }
        }

        $kesanSaranHtml = '';
        if (!empty($sk['kesan']) || !empty($sk['saran'])) {
            $kesanTxt = html_entity_decode(str_replace('<br>', "\n", (string) ($sk['kesan'] ?? '-')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $saranTxt = html_entity_decode(str_replace('<br>', "\n", (string) ($sk['saran'] ?? '-')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $kesanSaranHtml = '<table class="grid">
                <tr><th width="20%">Kesan</th><td>' . nl2br($this->e($kesanTxt)) . '</td></tr>
                <tr><th>Saran</th><td>' . nl2br($this->e($saranTxt)) . '</td></tr>
            </table>';
        }

        $nrClean = str_replace('/', '', $noRawat);
        $labPjTte = $this->resolveTteRecord(['laboratorium_hasil'], ['lab_' . $nrClean, $noRawat, $nrClean]);
        $labPtgTte = $this->resolveTteRecord(['laboratorium_petugas'], ['lab_' . $nrClean, $noRawat, $nrClean]);

        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Hasil Pemeriksaan Laboratorium Klinik', !empty($sk['no_lab']) ? ('No. Lab: ' . html_entity_decode((string) $sk['no_lab'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) : '')
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid">
                <thead><tr><th width="6%" class="text-center">No</th><th width="38%">Parameter Pemeriksaan</th><th width="18%" class="text-center">Hasil</th><th width="14%" class="text-center">Satuan</th><th width="24%">Nilai Rujukan</th></tr></thead>
                <tbody>' . $rowsHtml . '</tbody>
            </table>'
            . $kesanSaranHtml
            . '<table class="sign-table">
                <tr>
                    <td width="50%">' . $this->renderTteSlotHtml('Penanggung Jawab / Expertise', $pjNama, $labPjTte) . '</td>
                    <td width="50%">' . $this->renderTteSlotHtml('Petugas Pelaksana', $petugasLab, $labPtgTte) . '</td>
                </tr>
            </table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 7. Render Hasil Expertise & Citra Radiologi
     */
    protected function renderRadiologiPdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $noRawat = $ctx['no_rawat'];

        $rStmt = $pdo->prepare("
            SELECT pr.*, j.nm_perawatan, d.nm_dokter AS dokter_rad, ptg.nama AS nama_petugas
            FROM periksa_radiologi pr
            JOIN jns_perawatan_radiologi j ON j.kd_jenis_prw = pr.kd_jenis_prw
            LEFT JOIN dokter d ON d.kd_dokter = pr.kd_dokter
            LEFT JOIN petugas ptg ON ptg.nip = pr.nip
            WHERE pr.no_rawat = ?
            ORDER BY pr.tgl_periksa ASC, pr.jam ASC
        ");
        $rStmt->execute([$noRawat]);
        $rads = $rStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (empty($rads)) {
            return '';
        }

        $hStmt = $pdo->prepare("SELECT * FROM hasil_radiologi WHERE no_rawat = ? ORDER BY tgl_periksa ASC, jam ASC");
        $hStmt->execute([$noRawat]);
        $hasils = $hStmt->fetchAll(\PDO::FETCH_ASSOC);

        $gStmt = $pdo->prepare("SELECT * FROM gambar_radiologi WHERE no_rawat = ?");
        $gStmt->execute([$noRawat]);
        $gambars = $gStmt->fetchAll(\PDO::FETCH_ASSOC);

        $tindakanRows = '';
        $dokterRad = '-';
        foreach ($rads as $idx => $r) {
            if (!empty($r['dokter_rad'])) {
                $dokterRad = $r['dokter_rad'];
            }
            $tindakanRows .= '<tr>
                <td class="text-center">' . ($idx + 1) . '</td>
                <td>' . $this->e($r['tgl_periksa'] . ' ' . $r['jam']) . '</td>
                <td><b>' . $this->e($r['nm_perawatan']) . '</b></td>
                <td>' . $this->e($r['nama_petugas'] ?? '-') . '</td>
            </tr>';
        }

        $hasilHtml = '<div class="sec-head">Hasil Bacaan / Expertise Radiologi</div>';
        if (!empty($hasils)) {
            foreach ($hasils as $h) {
                $hasilHtml .= '<div style="border:1px solid #cbd5e1; padding:8px 10px; margin-bottom:8px; font-size:9.5pt;">' . nl2br($this->e($h['hasil'])) . '</div>';
            }
        } else {
            $hasilHtml .= '<div style="border:1px solid #cbd5e1; padding:8px 10px; color:#64748b;">Belum ada uraian teks expertise tercatat.</div>';
        }

        $imgHtml = '';
        $radBase = defined('WEBAPPS_PATH') ? (WEBAPPS_PATH . '/radiologi') : ((defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/webapps/radiologi');
        foreach ($gambars as $g) {
            $safeImg = $this->resolveSafeFile($radBase, (string) ($g['lokasi_gambar'] ?? ''), ['jpg', 'jpeg', 'png', 'webp']);
            if ($safeImg !== null) {
                $imgHtml .= '<div style="margin-top:10px; text-align:center;"><img src="' . $this->e($safeImg) . '" style="max-width:100%; max-height:110mm; border:1px solid #cbd5e1;"></div>';
            }
        }

        $radTte = $this->resolveTteRecord(['radiologi_hasil'], ['radiologi_' . str_replace('/', '', $noRawat)], true);
        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Hasil Pemeriksaan & Expertise Radiologi', 'Instalasi Radiologi Dental & Maksilofasial')
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid"><thead><tr><th width="6%">No</th><th width="22%">Tanggal/Jam</th><th width="47%">Jenis Pemeriksaan Radiologi</th><th width="25%">Radiografer</th></tr></thead><tbody>' . $tindakanRows . '</tbody></table>'
            . $hasilHtml
            . $imgHtml
            . '<table class="sign-table"><tr><td width="55%"></td><td width="45%">' . $this->renderTteSlotHtml('Dokter Spesialis Radiologi', $dokterRad, $radTte) . '</td></tr></table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 8. Render Rincian Obat & Kuitansi Apotek
     */
    protected function renderApotekPdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $noRawat = $ctx['no_rawat'];

        $stmt = $pdo->prepare("
            SELECT dpo.kode_brng, db.nama_brng, SUM(dpo.jml) AS total_jml,
                   AVG(dpo.biaya_obat) AS harga_satuan,
                   SUM(dpo.biaya_obat * dpo.jml) AS subtotal_obat,
                   SUM(dpo.embalase + dpo.tuslah) AS total_layanan
            FROM detail_pemberian_obat dpo
            JOIN databarang db ON db.kode_brng = dpo.kode_brng
            WHERE dpo.no_rawat = ?
            GROUP BY dpo.kode_brng, db.nama_brng
            ORDER BY db.nama_brng ASC
        ");
        $stmt->execute([$noRawat]);
        $items = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (empty($items)) {
            return '';
        }

        $aturanMap = [];
        $aStmt = $pdo->prepare("SELECT kode_brng, aturan FROM aturan_pakai WHERE no_rawat = ?");
        $aStmt->execute([$noRawat]);
        foreach ($aStmt->fetchAll(\PDO::FETCH_ASSOC) as $ar) {
            if (!empty($ar['aturan'])) {
                $aturanMap[$ar['kode_brng']] = $ar['aturan'];
            }
        }

        $rowsHtml = '';
        $totalMurni = 0;
        $totalLayanan = 0;
        $no = 1;
        foreach ($items as $it) {
            $sub = round((float) $it['subtotal_obat']);
            $lay = round((float) $it['total_layanan']);
            $totalMurni += $sub;
            $totalLayanan += $lay;
            $jml = rtrim(rtrim(number_format((float) $it['total_jml'], 2, ',', '.'), '0'), ',');
            $aturan = $aturanMap[$it['kode_brng']] ?? '-';
            $rowsHtml .= '<tr>
                <td class="text-center">' . ($no++) . '</td>
                <td><b>' . $this->e($it['nama_brng']) . '</b></td>
                <td>' . $this->e($aturan) . '</td>
                <td class="text-center">' . $this->e($jml) . '</td>
                <td class="text-right">Rp ' . number_format($sub, 0, ',', '.') . '</td>
            </tr>';
        }

        if ($totalLayanan > 0) {
            $rowsHtml .= '<tr>
                <td class="text-center">' . ($no++) . '</td>
                <td colspan="2"><b>Layanan Farmasi (Embalase, Tuslah)</b></td>
                <td class="text-center">1</td>
                <td class="text-right">Rp ' . number_format($totalLayanan, 0, ',', '.') . '</td>
            </tr>';
        }
        $grand = $totalMurni + $totalLayanan;

        $apotekTte = $this->resolveTteRecord(['apotek_kuitansi', 'resep_obat'], [$noRawat, str_replace('/', '', $noRawat)]);
        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Rincian Pemberian Obat & Layanan Farmasi', 'Instalasi Farmasi / Apotek')
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid">
                <thead><tr><th width="6%" class="text-center">No</th><th width="42%">Nama Obat / Alkes</th><th width="26%">Aturan Pakai</th><th width="10%" class="text-center">Jumlah</th><th width="16%" class="text-right">Harga</th></tr></thead>
                <tbody>' . $rowsHtml . '</tbody>
                <tfoot><tr><th colspan="4" class="text-right">TOTAL BIAYA FARMASI</th><th class="text-right">Rp ' . number_format($grand, 0, ',', '.') . '</th></tr></tfoot>
            </table>'
            . '<table class="sign-table"><tr><td width="55%"></td><td width="45%">' . $this->renderTteSlotHtml('Apoteker / Penanggung Jawab Farmasi', 'Instalasi Farmasi RSGM', $apotekTte, 'Banjarmasin, ' . $ctx['tgl_registrasi']) . '</td></tr></table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 9. Render Rincian Biaya Pelayanan & Billing Kasir
     */
    protected function renderBillingPdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $noRawat = $ctx['no_rawat'];
        $claimNoRawats = $this->getClaimNoRawats($noRawat);
        $inPh = implode(',', array_fill(0, count($claimNoRawats), '?'));

        $sections = [];
        $grandTotal = 0;

        // Registrasi (gabungkan biaya_reg OD + poli tujuan jika satu episode klaim)
        $biayaReg = (float) ($ctx['biaya_reg'] ?? 0);
        if (count($claimNoRawats) > 1) {
            $regSumStmt = $pdo->prepare("SELECT COALESCE(SUM(biaya_reg), 0) FROM reg_periksa WHERE no_rawat IN ($inPh)");
            $regSumStmt->execute($claimNoRawats);
            $biayaReg = (float) $regSumStmt->fetchColumn();
        }
        if ($biayaReg > 0) {
            $sections[] = ['kategori' => 'Administrasi', 'nama' => count($claimNoRawats) > 1 ? 'Biaya Registrasi Pelayanan (OD + Poli)' : 'Biaya Registrasi Pelayanan', 'jml' => 1, 'total' => $biayaReg];
            $grandTotal += $biayaReg;
        }

        // Kamar Inap
        $kmStmt = $pdo->prepare("SELECT ki.lama, ki.ttl_biaya, k.kd_kamar, b.nm_bangsal FROM kamar_inap ki JOIN kamar k ON k.kd_kamar = ki.kd_kamar JOIN bangsal b ON b.kd_bangsal = k.kd_bangsal WHERE ki.no_rawat = ?");
        $kmStmt->execute([$noRawat]);
        foreach ($kmStmt->fetchAll(\PDO::FETCH_ASSOC) as $km) {
            $tot = (float) $km['ttl_biaya'];
            $sections[] = ['kategori' => 'Akomodasi Kamar', 'nama' => $km['nm_bangsal'] . ' (' . $km['kd_kamar'] . ')', 'jml' => (int) $km['lama'], 'total' => $tot];
            $grandTotal += $tot;
        }

        // Tindakan Ralan (termasuk OD) & Ranap
        $tindakanRalanQueries = [
            "SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(t.biaya_rawat) AS total FROM rawat_jl_dr t JOIN jns_perawatan j ON j.kd_jenis_prw = t.kd_jenis_prw WHERE t.no_rawat IN ($inPh) GROUP BY j.nm_perawatan",
            "SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(t.biaya_rawat) AS total FROM rawat_jl_pr t JOIN jns_perawatan j ON j.kd_jenis_prw = t.kd_jenis_prw WHERE t.no_rawat IN ($inPh) GROUP BY j.nm_perawatan",
            "SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(t.biaya_rawat) AS total FROM rawat_jl_drpr t JOIN jns_perawatan j ON j.kd_jenis_prw = t.kd_jenis_prw WHERE t.no_rawat IN ($inPh) GROUP BY j.nm_perawatan",
        ];
        foreach ($tindakanRalanQueries as $tq) {
            $st = $pdo->prepare($tq);
            $st->execute($claimNoRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $tot = (float) $r['total'];
                $sections[] = ['kategori' => 'Tindakan Medis/Keperawatan', 'nama' => $r['nama'], 'jml' => (int) $r['jml'], 'total' => $tot];
                $grandTotal += $tot;
            }
        }
        $tindakanRanapQueries = [
            "SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(t.biaya_rawat) AS total FROM rawat_inap_dr t JOIN jns_perawatan_inap j ON j.kd_jenis_prw = t.kd_jenis_prw WHERE t.no_rawat = ? GROUP BY j.nm_perawatan",
            "SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(t.biaya_rawat) AS total FROM rawat_inap_pr t JOIN jns_perawatan_inap j ON j.kd_jenis_prw = t.kd_jenis_prw WHERE t.no_rawat = ? GROUP BY j.nm_perawatan",
            "SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(t.biaya_rawat) AS total FROM rawat_inap_drpr t JOIN jns_perawatan_inap j ON j.kd_jenis_prw = t.kd_jenis_prw WHERE t.no_rawat = ? GROUP BY j.nm_perawatan",
        ];
        foreach ($tindakanRanapQueries as $tq) {
            $st = $pdo->prepare($tq);
            $st->execute([$noRawat]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $tot = (float) $r['total'];
                $sections[] = ['kategori' => 'Tindakan Medis/Keperawatan', 'nama' => $r['nama'], 'jml' => (int) $r['jml'], 'total' => $tot];
                $grandTotal += $tot;
            }
        }

        // Laboratorium
        $lbStmt = $pdo->prepare("SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(pl.biaya) AS total FROM periksa_lab pl JOIN jns_perawatan_lab j ON j.kd_jenis_prw = pl.kd_jenis_prw WHERE pl.no_rawat IN ($inPh) GROUP BY j.nm_perawatan");
        $lbStmt->execute($claimNoRawats);
        foreach ($lbStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $tot = (float) $r['total'];
            $sections[] = ['kategori' => 'Laboratorium', 'nama' => $r['nama'], 'jml' => (int) $r['jml'], 'total' => $tot];
            $grandTotal += $tot;
        }

        // Radiologi
        $rdStmt = $pdo->prepare("SELECT j.nm_perawatan AS nama, COUNT(*) AS jml, SUM(pr.biaya) AS total FROM periksa_radiologi pr JOIN jns_perawatan_radiologi j ON j.kd_jenis_prw = pr.kd_jenis_prw WHERE pr.no_rawat IN ($inPh) GROUP BY j.nm_perawatan");
        $rdStmt->execute($claimNoRawats);
        foreach ($rdStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $tot = (float) $r['total'];
            $sections[] = ['kategori' => 'Radiologi', 'nama' => $r['nama'], 'jml' => (int) $r['jml'], 'total' => $tot];
            $grandTotal += $tot;
        }

        // Obat & BHP
        $obStmt = $pdo->prepare("SELECT db.nama_brng AS nama, SUM(dpo.jml) AS jml, SUM(dpo.total) AS total FROM detail_pemberian_obat dpo JOIN databarang db ON db.kode_brng = dpo.kode_brng WHERE dpo.no_rawat IN ($inPh) GROUP BY db.nama_brng");
        $obStmt->execute($claimNoRawats);
        foreach ($obStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $tot = (float) $r['total'];
            $sections[] = ['kategori' => 'Obat & Farmasi', 'nama' => $r['nama'], 'jml' => (float) $r['jml'], 'total' => $tot];
            $grandTotal += $tot;
        }

        // Tambahan Biaya
        try {
            $tbStmt = $pdo->prepare("SELECT nama_biaya AS nama, SUM(besar_biaya) AS total, COUNT(*) AS jml FROM tambahan_biaya WHERE no_rawat IN ($inPh) GROUP BY nama_biaya");
            $tbStmt->execute($claimNoRawats);
            foreach ($tbStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $tot = (float) $r['total'];
                if ($tot != 0.0) {
                    $sections[] = ['kategori' => 'Tambahan Biaya', 'nama' => $r['nama'], 'jml' => (int) $r['jml'], 'total' => $tot];
                    $grandTotal += $tot;
                }
            }
        } catch (\Throwable $e) {
        }

        $billStmt = $pdo->prepare("SELECT kd_billing, tgl_billing, jam_billing, jumlah_harus_bayar FROM mlite_billing WHERE no_rawat = ? ORDER BY id_billing DESC LIMIT 1");
        $billStmt->execute([$noRawat]);
        $billRow = $billStmt->fetch(\PDO::FETCH_ASSOC);

        $rowsHtml = '';
        foreach ($sections as $idx => $s) {
            $jmlFmt = rtrim(rtrim(number_format((float) $s['jml'], 2, ',', '.'), '0'), ',');
            $rowsHtml .= '<tr>
                <td class="text-center">' . ($idx + 1) . '</td>
                <td>' . $this->e($s['kategori']) . '</td>
                <td>' . $this->e($s['nama']) . '</td>
                <td class="text-center">' . $this->e($jmlFmt) . '</td>
                <td class="text-right">Rp ' . number_format(round($s['total']), 0, ',', '.') . '</td>
            </tr>';
        }
        if ($rowsHtml === '') {
            $rowsHtml = '<tr><td colspan="5" class="text-center">Belum ada rincian transaksi billing tercatat.</td></tr>';
        }

        $subInfo = $billRow ? ('No. Billing: ' . $billRow['kd_billing'] . ' | Tgl: ' . $billRow['tgl_billing'] . ' ' . $billRow['jam_billing']) : 'Rekapitulasi Tagihan Perawatan RS';
        if (count($claimNoRawats) > 1) {
            $subInfo .= ' | Gabungan Episode OD + Poli';
        }

        $billTte = $this->resolveTteRecord(['billing_klaim'], [$noRawat, str_replace('/', '', $noRawat)]);
        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Rincian Biaya Pelayanan & Billing Perawatan', $subInfo)
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid">
                <thead><tr><th width="6%" class="text-center">No</th><th width="24%">Kategori</th><th width="42%">Uraian Layanan / Tindakan / Obat</th><th width="10%" class="text-center">Jml</th><th width="18%" class="text-right">Subtotal</th></tr></thead>
                <tbody>' . $rowsHtml . '</tbody>
                <tfoot><tr><th colspan="4" class="text-right">TOTAL BIAYA REAL RUMAH SAKIT</th><th class="text-right">Rp ' . number_format(round($grandTotal), 0, ',', '.') . '</th></tr></tfoot>
            </table>'
            . '<table class="sign-table"><tr><td width="55%"></td><td width="45%">' . $this->renderTteSlotHtml('Petugas Kasir / Billing', 'Bagian Keuangan RSGM', $billTte, 'Banjarmasin, ' . $ctx['tgl_registrasi']) . '</td></tr></table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 10. Render Odontogram
     */
    protected function renderOdontogramPdf(array $ctx): string
    {
        $pdo = $this->db->pdo();
        $rows = [];
        if (!empty($ctx['no_rkm_medis'])) {
            $rmStmt = $pdo->prepare("SELECT * FROM mlite_odontogram WHERE no_rkm_medis = ? ORDER BY tgl_input DESC LIMIT 30");
            $rmStmt->execute([$ctx['no_rkm_medis']]);
            $rows = $rmStmt->fetchAll(\PDO::FETCH_ASSOC);
        }
        if (empty($rows)) {
            return '';
        }

        $tr = '';
        foreach ($rows as $idx => $r) {
            $elemen = $r['pemeriksaan'] ?? ($r['elemen_gigi'] ?? '-');
            $kondisi = $r['kondisi'] ?? ($r['simbol'] ?? '-');
            $catatan = $r['catatan'] ?? ($r['keterangan'] ?? '-');
            $tgl = $r['tgl_input'] ?? '-';
            $tr .= '<tr>
                <td class="text-center">' . ($idx + 1) . '</td>
                <td>' . $this->e($tgl) . '</td>
                <td><b>' . $this->e($elemen) . '</b></td>
                <td>' . $this->e($kondisi) . '</td>
                <td>' . $this->e($catatan) . '</td>
            </tr>';
        }

        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Rekam Medis Pemeriksaan Odontogram Gigi & Mulut', 'Dokumentasi Klinis Kedokteran Gigi RSGM')
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid">
                <thead><tr><th width="6%">No</th><th width="18%">Tanggal</th><th width="22%">Elemen / Regio Gigi</th><th width="24%">Kondisi / Temuan</th><th width="30%">Catatan Klinis</th></tr></thead>
                <tbody>' . $tr . '</tbody>
            </table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 11. Render Lembar Rekapitulasi & Checklist Verifikasi Klaim
     */
    protected function renderVerifikasiPdf(array $ctx): string
    {
        $engine = new ClaimReadinessEngine($this->db, $this->settings, $this->core);
        $audit = $engine->checkPatient($ctx['no_rawat']);
        $items = $audit['items'] ?? [];
        $score = (int) ($audit['score_percent'] ?? 0);

        $tr = '';
        $no = 1;
        foreach ($items as $it) {
            $statusTxt = !empty($it['is_ready']) ? 'LENGKAP / VALID' : 'BELUM LENGKAP';
            $tr .= '<tr>
                <td class="text-center">' . ($no++) . '</td>
                <td><b>' . $this->e($it['name'] ?? '-') . '</b><br><span style="font-size:8pt; color:#64748b;">' . $this->e($it['category'] ?? '') . ' (' . $this->e($it['requirement'] ?? '') . ')</span></td>
                <td>' . $this->e($statusTxt) . '</td>
                <td>' . $this->e($it['value'] ?? '-') . (!empty($it['detail']) ? '<br><span style="font-size:8pt; color:#475569;">' . $this->e($it['detail']) . '</span>' : '') . '</td>
            </tr>';
        }

        $verifTte = $this->resolveTteRecord(['vedika_verifikasi'], [$ctx['no_rawat'], str_replace('/', '', $ctx['no_rawat'])]);
        $html = $this->buildBaseStyles()
            . $this->renderKopHtml('Lembar Rekapitulasi & Verifikasi Berkas Klaim JKN', 'Skor Kesiapan Klaim: ' . $score . '%')
            . $this->renderPatientHeaderTable($ctx)
            . '<table class="grid">
                <thead><tr><th width="6%">No</th><th width="38%">Komponen Berkas Klaim</th><th width="20%">Status</th><th width="36%">Keterangan Verifikasi</th></tr></thead>
                <tbody>' . $tr . '</tbody>
            </table>'
            . '<table class="sign-table"><tr><td width="55%"></td><td width="45%">' . $this->renderTteSlotHtml('Verifikator Internal Klaim JKN', 'Tim Casemix / VeDiKa RSGM', $verifTte, 'Banjarmasin, ' . $ctx['tgl_registrasi']) . '</td></tr></table>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * 12. Render any of the 84 RME forms via its exact official Form_Rme cetak method
     */
    protected function renderRmeFormPdf(string $noRawat, string $routeCetak, string $rowPk): string
    {
        $this->getKopPath();
        $rmeAdmin = $this->getFormRmeAdmin();
        if ($rmeAdmin === null) {
            return '';
        }
        $allowedMap = $rmeAdmin->getRmeFormMap();
        if (!isset($allowedMap[$routeCetak])) {
            return '';
        }
        $bytes = $rmeAdmin->renderOfficialPdfBytes($routeCetak, $noRawat, $rowPk);
        return is_string($bytes) ? $bytes : '';
    }

    /**
     * 13. Render uploaded scan file (PDF imported directly via FPDI, images placed on A4 page)
     */
    protected function renderScanBerkasPdf(array $ctx, int $targetIdx): string
    {
        $stmt = $this->db->pdo()->prepare("
            SELECT b.kode, b.lokasi_file, m.nama
            FROM berkas_digital_perawatan b
            LEFT JOIN master_berkas_digital m ON m.kode = b.kode
            WHERE b.no_rawat = ?
            ORDER BY b.kode ASC, b.lokasi_file ASC
        ");
        $stmt->execute([$ctx['no_rawat']]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!isset($rows[$targetIdx])) {
            return '';
        }
        $row = $rows[$targetIdx];
        $berkasBase = defined('WEBAPPS_PATH') ? (WEBAPPS_PATH . '/berkasrawat') : ((defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2)) . '/webapps/berkasrawat');
        $safeFile = $this->resolveSafeFile($berkasBase, (string) ($row['lokasi_file'] ?? ''));
        if ($safeFile === null) {
            return '';
        }
        $title = !empty($row['nama']) ? $row['nama'] : 'Lampiran Berkas Digital Klaim';
        return $this->convertFileToPdfBytes($safeFile, $title);
    }

    protected function convertFileToPdfBytes(string $safeFilePath, string $title = ''): string
    {
        $ext = strtolower(pathinfo($safeFilePath, PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            $raw = @file_get_contents($safeFilePath);
            return ($raw !== false && substr($raw, 0, 4) === '%PDF') ? $raw : '';
        }

        // Image file -> render cleanly on A4 page
        $html = $this->buildBaseStyles()
            . '<div style="font-size:9.5pt; font-weight:bold; color:#334155; border-bottom:1px solid #cbd5e1; padding-bottom:4px; margin-bottom:8px;">' . $this->e($title) . '</div>'
            . '<div style="text-align:center;"><img src="' . $this->e($safeFilePath) . '" style="max-width:100%; max-height:255mm;"></div>';
        return $this->htmlToPdfBytes($html, 'A4', [10, 10, 10, 10]);
    }

    /**
     * Kembalikan daftar no_rawat dalam satu episode klaim BPJS (poli spesialis + OD rujukan internal tanpa SEP OD).
     *
     * @return string[]
     */
    protected function getClaimNoRawats(string $noRawat): array
    {
        $noRawat = trim($noRawat);
        $list = $noRawat !== '' ? [$noRawat] : [];
        if ($noRawat === '') {
            return $list;
        }
        try {
            $st = $this->db->pdo()->prepare(
                "SELECT r.no_rawat
                 FROM mlite_rujukan_internal_poli r
                 INNER JOIN reg_periksa rp_od ON rp_od.no_rawat = r.no_rawat
                 LEFT JOIN bridging_sep sep_od ON sep_od.no_rawat = r.no_rawat
                 WHERE r.isi_rujukan LIKE ?
                   AND rp_od.stts != 'Batal'
                   AND sep_od.no_sep IS NULL"
            );
            $st->execute(['%[NR:' . $noRawat . ']%']);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $odNr) {
                $odNr = trim((string) $odNr);
                if ($odNr !== '' && !in_array($odNr, $list, true)) {
                    $list[] = $odNr;
                }
            }
        } catch (\Throwable $e) {
        }
        return $list;
    }
}
