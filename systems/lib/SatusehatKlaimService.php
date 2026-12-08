<?php

namespace Systems\Lib;

/**
 * Layanan Kepatuhan & Rekonsiliasi SE Dirjen Keslan Kemenkes Nomor RS.01.04/D/8399/2026:
 *  - Pelacakan Multi-Diagnosis (Condition) & Multi-Tindakan (Procedure) SATUSEHAT
 *  - Evaluasi SLA Kelengkapan RME (1x24 jam Rajal/IGD selesai layanan, 2x24 jam Ranap pulang)
 *  - Rekonsiliasi Pra-Klaim 100% antara RME <-> SATUSEHAT <-> E-Klaim (Vedika / INACBG)
 *  - Deteksi penghambat pengiriman (NIK belum 16 digit, Praktisi/Lokasi/KFA/LOINC belum mapping)
 */
class SatusehatKlaimService
{
    private static $schemaEnsured = false;

    /**
     * Pastikan tabel detail multi-diagnosis & multi-prosedur SATUSEHAT tersedia secara idempoten.
     */
    public static function ensureSchema(\PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        self::$schemaEnsured = true;

        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_condition_detail` (
                    `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
                    `no_rawat` VARCHAR(30) NOT NULL,
                    `kd_penyakit` VARCHAR(20) NOT NULL,
                    `status_rawat` VARCHAR(15) NOT NULL DEFAULT 'Ralan',
                    `prioritas` INT(11) NOT NULL DEFAULT 1,
                    `id_condition` VARCHAR(100) NOT NULL DEFAULT '',
                    `sent_at` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_cond_rawat` (`no_rawat`, `kd_penyakit`, `status_rawat`),
                    KEY `idx_no_rawat` (`no_rawat`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_procedure_detail` (
                    `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
                    `no_rawat` VARCHAR(30) NOT NULL,
                    `kode` VARCHAR(20) NOT NULL,
                    `status_rawat` VARCHAR(15) NOT NULL DEFAULT 'Ralan',
                    `prioritas` INT(11) NOT NULL DEFAULT 1,
                    `id_procedure` VARCHAR(100) NOT NULL DEFAULT '',
                    `sent_at` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_proc_rawat` (`no_rawat`, `kode`, `status_rawat`),
                    KEY `idx_no_rawat` (`no_rawat`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            // Seed pengaturan default gatekeeper SE 8399/2026 di mlite_settings secara idempoten
            $cntSetting = (int) $pdo->query("SELECT COUNT(*) FROM `mlite_settings` WHERE `module` = 'vedika' AND `field` = 'wajib_satusehat_100'")->fetchColumn();
            if ($cntSetting === 0) {
                $pdo->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('vedika', 'wajib_satusehat_100', '0')");
            }
        } catch (\Throwable $e) {
            error_log('[SatusehatKlaimService::ensureSchema] ' . $e->getMessage());
        }
    }

    /**
     * Simpan / perbarui 1 baris Condition detail secara idempoten.
     */
    public static function saveConditionDetail(
        \PDO $pdo,
        string $noRawat,
        string $kdPenyakit,
        string $statusRawat,
        int $prioritas,
        string $idCondition
    ): void {
        self::ensureSchema($pdo);
        if ($noRawat === '' || $kdPenyakit === '' || $idCondition === '') {
            return;
        }
        try {
            $st = $pdo->prepare("
                INSERT INTO `mlite_satu_sehat_condition_detail`
                    (`no_rawat`, `kd_penyakit`, `status_rawat`, `prioritas`, `id_condition`, `sent_at`)
                VALUES (?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    `prioritas` = VALUES(`prioritas`),
                    `id_condition` = VALUES(`id_condition`),
                    `sent_at` = NOW()
            ");
            $st->execute([$noRawat, $kdPenyakit, $statusRawat ?: 'Ralan', max(1, $prioritas), $idCondition]);
        } catch (\Throwable $e) {
            error_log('[SatusehatKlaimService::saveConditionDetail] ' . $e->getMessage());
        }
    }

    /**
     * Simpan / perbarui 1 baris Procedure detail secara idempoten.
     */
    public static function saveProcedureDetail(
        \PDO $pdo,
        string $noRawat,
        string $kode,
        string $statusRawat,
        int $prioritas,
        string $idProcedure
    ): void {
        self::ensureSchema($pdo);
        if ($noRawat === '' || $kode === '' || $idProcedure === '') {
            return;
        }
        try {
            $st = $pdo->prepare("
                INSERT INTO `mlite_satu_sehat_procedure_detail`
                    (`no_rawat`, `kode`, `status_rawat`, `prioritas`, `id_procedure`, `sent_at`)
                VALUES (?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    `prioritas` = VALUES(`prioritas`),
                    `id_procedure` = VALUES(`id_procedure`),
                    `sent_at` = NOW()
            ");
            $st->execute([$noRawat, $kode, $statusRawat ?: 'Ralan', max(1, $prioritas), $idProcedure]);
        } catch (\Throwable $e) {
            error_log('[SatusehatKlaimService::saveProcedureDetail] ' . $e->getMessage());
        }
    }

    /**
     * Ambil seluruh Condition yang sudah terkirim untuk no_rawat tertentu (terurut prioritas).
     */
    public static function getSentConditions(\PDO $pdo, string $noRawat): array
    {
        self::ensureSchema($pdo);
        try {
            $st = $pdo->prepare("
                SELECT cd.*, p.nm_penyakit
                FROM `mlite_satu_sehat_condition_detail` cd
                LEFT JOIN `penyakit` p ON p.kd_penyakit = cd.kd_penyakit
                WHERE cd.no_rawat = ? AND cd.id_condition != ''
                ORDER BY cd.prioritas ASC, cd.id ASC
            ");
            $st->execute([$noRawat]);
            return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil seluruh Procedure yang sudah terkirim untuk no_rawat tertentu (terurut prioritas).
     */
    public static function getSentProcedures(\PDO $pdo, string $noRawat): array
    {
        self::ensureSchema($pdo);
        try {
            $st = $pdo->prepare("
                SELECT pd.*, i.deskripsi_panjang
                FROM `mlite_satu_sehat_procedure_detail` pd
                LEFT JOIN `icd9` i ON i.kode = pd.kode
                WHERE pd.no_rawat = ? AND pd.id_procedure != ''
                ORDER BY pd.prioritas ASC, pd.id ASC
            ");
            $st->execute([$noRawat]);
            return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Evaluasi kesiapan 1 kunjungan (wrapper evaluateBatchReadiness).
     */
    public static function evaluateVisitReadiness(
        \PDO $pdo,
        string $noRawat,
        string $igdCode = 'UGD',
        array $eklaimOverride = []
    ): array {
        $batch = self::evaluateBatchReadiness(
            $pdo,
            [$noRawat],
            $igdCode,
            !empty($eklaimOverride) ? [$noRawat => $eklaimOverride] : []
        );
        return $batch[$noRawat] ?? [
            'no_rawat' => $noRawat,
            'found' => false,
            'is_ready_klaim' => false,
            'score_pct' => 0,
            'blockers' => ['Data kunjungan tidak ditemukan.'],
            'warnings' => [],
            'sync_steps' => [],
        ];
    }

    /**
     * Evaluasi batch kesiapan RME + SATUSEHAT + E-Klaim tanpa N+1 query.
     *
     * @param \PDO $pdo
     * @param string[] $noRawats
     * @param string $igdCode
     * @param array $eklaimMap [no_rawat => ['diagnosa' => 'K04.0#K02.1', 'procedure' => '23.09']]
     * @return array<string, array>
     */
    public static function evaluateBatchReadiness(
        \PDO $pdo,
        array $noRawats,
        string $igdCode = 'UGD',
        array $eklaimMap = []
    ): array {
        self::ensureSchema($pdo);

        $cleanRawats = [];
        foreach ($noRawats as $nr) {
            $nr = trim((string)$nr);
            if ($nr !== '') {
                $cleanRawats[$nr] = $nr;
            }
        }
        $cleanRawats = array_values($cleanRawats);
        if (empty($cleanRawats)) {
            return [];
        }

        $ph = implode(',', array_fill(0, count($cleanRawats), '?'));

        // 1. Kunjungan, Pasien, Poli, Dokter
        $visits = [];
        try {
            $st = $pdo->prepare("
                SELECT
                    r.no_rawat, r.no_rkm_medis, r.tgl_registrasi, r.jam_reg,
                    r.kd_dokter, r.kd_poli, r.status_lanjut, r.stts, r.status_bayar, r.kd_pj,
                    p.nm_pasien, p.no_ktp AS nik_pasien, p.no_peserta,
                    pol.nm_poli,
                    d.nm_dokter,
                    peg.no_ktp AS nik_dokter
                FROM reg_periksa r
                LEFT JOIN pasien p ON p.no_rkm_medis = r.no_rkm_medis
                LEFT JOIN poliklinik pol ON pol.kd_poli = r.kd_poli
                LEFT JOIN dokter d ON d.kd_dokter = r.kd_dokter
                LEFT JOIN pegawai peg ON peg.nik = r.kd_dokter
                WHERE r.no_rawat IN ({$ph})
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $visits[$row['no_rawat']] = $row;
            }
        } catch (\Throwable $e) {
            error_log('[SatusehatKlaimService::visits] ' . $e->getMessage());
            return [];
        }

        if (empty($visits)) {
            return [];
        }

        // 2. Mapping Praktisi & Mapping Lokasi SATUSEHAT
        $prakMap = [];
        try {
            foreach ($pdo->query("SELECT kd_dokter, practitioner_id FROM mlite_satu_sehat_mapping_praktisi")->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
                if (!empty($pr['practitioner_id'])) {
                    $prakMap[$pr['kd_dokter']] = trim((string)$pr['practitioner_id']);
                }
            }
        } catch (\Throwable $e) {
        }

        $lokasiMap = [];
        try {
            foreach ($pdo->query("SELECT kode, id_lokasi_satusehat FROM mlite_satu_sehat_lokasi")->fetchAll(\PDO::FETCH_ASSOC) as $lk) {
                if (!empty($lk['id_lokasi_satusehat'])) {
                    $lokasiMap[$lk['kode']] = trim((string)$lk['id_lokasi_satusehat']);
                }
            }
        } catch (\Throwable $e) {
        }

        // 3. Kamar Inap (untuk Ranap: lokasi & waktu pulang SLA 2x24 jam)
        $ranapMap = [];
        try {
            $st = $pdo->prepare("
                SELECT ki.no_rawat, ki.kd_kamar, ki.tgl_masuk, ki.jam_masuk, ki.tgl_keluar, ki.jam_keluar, ki.stts_pulang, k.kd_bangsal
                FROM kamar_inap ki
                LEFT JOIN kamar k ON k.kd_kamar = ki.kd_kamar
                WHERE ki.no_rawat IN ({$ph})
                ORDER BY ki.tgl_keluar DESC, ki.jam_keluar DESC
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $ki) {
                if (!isset($ranapMap[$ki['no_rawat']])) {
                    $ranapMap[$ki['no_rawat']] = $ki;
                }
            }
        } catch (\Throwable $e) {
        }

        // 4. Billing (waktu selesai layanan Rajal/IGD)
        $billingMap = [];
        try {
            $st = $pdo->prepare("SELECT no_rawat, tgl_billing, jam_billing FROM mlite_billing WHERE no_rawat IN ({$ph})");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $bl) {
                $billingMap[$bl['no_rawat']] = $bl;
            }
        } catch (\Throwable $e) {
        }

        // 5. SOAP & TTV (pemeriksaan_ralan & pemeriksaan_ranap)
        $soapMap = [];
        foreach (['pemeriksaan_ralan', 'pemeriksaan_ranap'] as $tbl) {
            try {
                $st = $pdo->prepare("
                    SELECT no_rawat, tgl_perawatan, jam_rawat, keluhan, pemeriksaan, penilaian, rtl,
                           tensi, nadi, suhu_tubuh, respirasi, spo2
                    FROM `{$tbl}`
                    WHERE no_rawat IN ({$ph})
                    ORDER BY tgl_perawatan ASC, jam_rawat ASC
                ");
                $st->execute($cleanRawats);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $sr) {
                    $nr = $sr['no_rawat'];
                    $dt = trim($sr['tgl_perawatan'] . ' ' . $sr['jam_rawat']);
                    $hasTtv = (trim((string)($sr['tensi'] ?? '')) !== ''
                        || trim((string)($sr['nadi'] ?? '')) !== ''
                        || trim((string)($sr['suhu_tubuh'] ?? '')) !== ''
                        || trim((string)($sr['respirasi'] ?? '')) !== '');
                    if (!isset($soapMap[$nr])) {
                        $soapMap[$nr] = [
                            'count' => 0,
                            'first_dt' => $dt,
                            'last_dt' => $dt,
                            'has_ttv' => false,
                            'ttv_fields' => [],
                            'has_anamnesis' => false,
                        ];
                    }
                    $soapMap[$nr]['count']++;
                    if ($dt < $soapMap[$nr]['first_dt']) {
                        $soapMap[$nr]['first_dt'] = $dt;
                    }
                    if ($dt > $soapMap[$nr]['last_dt']) {
                        $soapMap[$nr]['last_dt'] = $dt;
                    }
                    if ($hasTtv) {
                        $soapMap[$nr]['has_ttv'] = true;
                        if (trim((string)($sr['tensi'] ?? '')) !== '') $soapMap[$nr]['ttv_fields']['tensi'] = true;
                        if (trim((string)($sr['nadi'] ?? '')) !== '') $soapMap[$nr]['ttv_fields']['nadi'] = true;
                        if (trim((string)($sr['suhu_tubuh'] ?? '')) !== '') $soapMap[$nr]['ttv_fields']['suhu'] = true;
                        if (trim((string)($sr['respirasi'] ?? '')) !== '') $soapMap[$nr]['ttv_fields']['respirasi'] = true;
                        if (trim((string)($sr['spo2'] ?? '')) !== '') $soapMap[$nr]['ttv_fields']['spo2'] = true;
                    }
                    if (trim((string)($sr['keluhan'] ?? '')) !== '' || trim((string)($sr['pemeriksaan'] ?? '')) !== '') {
                        $soapMap[$nr]['has_anamnesis'] = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // 6. Resume Medis (resume_pasien, resume_pasien_ranap, dan form ringkasan RME bila ada)
        $resumeMap = [];
        foreach ([
            'resume_pasien' => 'diagnosa_utama',
            'resume_pasien_ranap' => 'diagnosa_utama',
            'rm_ringkasan_riwayat_klinik' => 'no_rawat',
            'rm_lampiran_profil_ringkas_medis_rajal' => 'no_rawat',
        ] as $rTbl => $checkCol) {
            try {
                $st = $pdo->prepare("SELECT * FROM `{$rTbl}` WHERE no_rawat IN ({$ph})");
                $st->execute($cleanRawats);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $rr) {
                    if (!empty($rr['deleted_at'])) {
                        continue;
                    }
                    $nr = $rr['no_rawat'];
                    $resumeMap[$nr] = [
                        'exists' => true,
                        'source' => $rTbl,
                        'created_at' => $rr['entry_created_at'] ?? ($rr['created_at'] ?? null),
                    ];
                }
            } catch (\Throwable $e) {
            }
        }

        // 7. Diagnosa ICD-10 & Prosedur ICD-9-CM di RME
        $diagMap = [];
        try {
            $st = $pdo->prepare("
                SELECT dp.no_rawat, dp.kd_penyakit, dp.status, dp.prioritas, p.nm_penyakit
                FROM diagnosa_pasien dp
                LEFT JOIN penyakit p ON p.kd_penyakit = dp.kd_penyakit
                WHERE dp.no_rawat IN ({$ph})
                ORDER BY dp.prioritas ASC
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $dr) {
                $diagMap[$dr['no_rawat']][] = $dr;
            }
        } catch (\Throwable $e) {
        }

        $procMap = [];
        try {
            $st = $pdo->prepare("
                SELECT pp.no_rawat, pp.kode, pp.status, pp.prioritas, i.deskripsi_panjang
                FROM prosedur_pasien pp
                LEFT JOIN icd9 i ON i.kode = pp.kode
                WHERE pp.no_rawat IN ({$ph})
                ORDER BY pp.prioritas ASC
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
                $procMap[$pr['no_rawat']][] = $pr;
            }
        } catch (\Throwable $e) {
        }

        // 8. Resep Obat & Mapping KFA
        $medOrderMap = [];
        try {
            $st = $pdo->prepare("
                SELECT ro.no_rawat, ro.no_resep, ro.tgl_perawatan,
                       rd.kode_brng, db.nama_brng, mo.kode_kfa
                FROM resep_obat ro
                INNER JOIN resep_dokter rd ON rd.no_resep = ro.no_resep
                LEFT JOIN databarang db ON db.kode_brng = rd.kode_brng
                LEFT JOIN mlite_satu_sehat_mapping_obat mo ON mo.kode_brng = rd.kode_brng
                WHERE ro.no_rawat IN ({$ph})
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $mr) {
                $nr = $mr['no_rawat'];
                if (!isset($medOrderMap[$nr])) {
                    $medOrderMap[$nr] = ['total_items' => 0, 'dispensed' => false, 'unmapped' => []];
                }
                $medOrderMap[$nr]['total_items']++;
                if (!empty($mr['tgl_perawatan']) && $mr['tgl_perawatan'] !== '0000-00-00') {
                    $medOrderMap[$nr]['dispensed'] = true;
                }
                if (empty($mr['kode_kfa'])) {
                    $medOrderMap[$nr]['unmapped'][$mr['kode_brng']] = ($mr['nama_brng'] ?: $mr['kode_brng']);
                }
            }
            // Cek juga resep_dokter_racikan_detail bila ada
            $stRacik = $pdo->prepare("
                SELECT ro.no_rawat, ro.tgl_perawatan, rdrd.kode_brng, db.nama_brng, mo.kode_kfa
                FROM resep_obat ro
                INNER JOIN resep_dokter_racikan_detail rdrd ON rdrd.no_resep = ro.no_resep
                LEFT JOIN databarang db ON db.kode_brng = rdrd.kode_brng
                LEFT JOIN mlite_satu_sehat_mapping_obat mo ON mo.kode_brng = rdrd.kode_brng
                WHERE ro.no_rawat IN ({$ph})
            ");
            $stRacik->execute($cleanRawats);
            foreach ($stRacik->fetchAll(\PDO::FETCH_ASSOC) as $mr) {
                $nr = $mr['no_rawat'];
                if (!isset($medOrderMap[$nr])) {
                    $medOrderMap[$nr] = ['total_items' => 0, 'dispensed' => false, 'unmapped' => []];
                }
                $medOrderMap[$nr]['total_items']++;
                if (!empty($mr['tgl_perawatan']) && $mr['tgl_perawatan'] !== '0000-00-00') {
                    $medOrderMap[$nr]['dispensed'] = true;
                }
                if (empty($mr['kode_kfa'])) {
                    $medOrderMap[$nr]['unmapped'][$mr['kode_brng']] = ($mr['nama_brng'] ?: $mr['kode_brng']);
                }
            }
        } catch (\Throwable $e) {
        }

        // 9. Penunjang Laboratorium & Mapping LOINC
        $labOrderMap = [];
        try {
            $st = $pdo->prepare("
                SELECT pl.no_rawat, pl.kd_jenis_prw, jpl.nm_perawatan,
                       MAX(CASE WHEN ml.code IS NOT NULL AND ml.code != '' THEN 1 ELSE 0 END) AS is_mapped
                FROM periksa_lab pl
                LEFT JOIN jns_perawatan_lab jpl ON jpl.kd_jenis_prw = pl.kd_jenis_prw
                LEFT JOIN mlite_satu_sehat_mapping_lab ml ON ml.kd_jenis_prw = pl.kd_jenis_prw
                WHERE pl.no_rawat IN ({$ph})
                GROUP BY pl.no_rawat, pl.kd_jenis_prw, jpl.nm_perawatan
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $lr) {
                $nr = $lr['no_rawat'];
                if (!isset($labOrderMap[$nr])) {
                    $labOrderMap[$nr] = ['total_items' => 0, 'unmapped' => []];
                }
                $labOrderMap[$nr]['total_items']++;
                if (empty($lr['is_mapped'])) {
                    $labOrderMap[$nr]['unmapped'][$lr['kd_jenis_prw']] = ($lr['nm_perawatan'] ?: $lr['kd_jenis_prw']);
                }
            }
        } catch (\Throwable $e) {
        }

        // 10. Penunjang Radiologi, Hasil Baca, & Mapping LOINC
        $radOrderMap = [];
        try {
            $st = $pdo->prepare("
                SELECT pr.no_rawat, pr.kd_jenis_prw, jpr.nm_perawatan, mr.code AS rad_code
                FROM periksa_radiologi pr
                LEFT JOIN jns_perawatan_radiologi jpr ON jpr.kd_jenis_prw = pr.kd_jenis_prw
                LEFT JOIN mlite_satu_sehat_mapping_rad mr ON mr.kd_jenis_prw = pr.kd_jenis_prw
                WHERE pr.no_rawat IN ({$ph})
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $rr) {
                $nr = $rr['no_rawat'];
                if (!isset($radOrderMap[$nr])) {
                    $radOrderMap[$nr] = ['total_items' => 0, 'has_hasil' => false, 'unmapped' => []];
                }
                $radOrderMap[$nr]['total_items']++;
                if (empty($rr['rad_code'])) {
                    $radOrderMap[$nr]['unmapped'][$rr['kd_jenis_prw']] = ($rr['nm_perawatan'] ?: $rr['kd_jenis_prw']);
                }
            }
            $stHasil = $pdo->prepare("SELECT DISTINCT no_rawat FROM hasil_radiologi WHERE no_rawat IN ({$ph}) AND hasil != ''");
            $stHasil->execute($cleanRawats);
            foreach ($stHasil->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
                if (isset($radOrderMap[$nr])) {
                    $radOrderMap[$nr]['has_hasil'] = true;
                }
            }
        } catch (\Throwable $e) {
        }

        // 11. Status Respons Pengiriman SATUSEHAT (agregat & detail)
        $ssRespMap = [];
        try {
            $st = $pdo->prepare("SELECT * FROM mlite_satu_sehat_response WHERE no_rawat IN ({$ph})");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $sr) {
                $ssRespMap[$sr['no_rawat']] = $sr;
            }
        } catch (\Throwable $e) {
        }

        $condDetailMap = [];
        try {
            $st = $pdo->prepare("SELECT no_rawat, kd_penyakit, id_condition FROM mlite_satu_sehat_condition_detail WHERE no_rawat IN ({$ph}) AND id_condition != ''");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $cd) {
                $condDetailMap[$cd['no_rawat']][$cd['kd_penyakit']] = $cd['id_condition'];
            }
        } catch (\Throwable $e) {
        }

        $procDetailMap = [];
        try {
            $st = $pdo->prepare("SELECT no_rawat, kode, id_procedure FROM mlite_satu_sehat_procedure_detail WHERE no_rawat IN ({$ph}) AND id_procedure != ''");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $pd) {
                $procDetailMap[$pd['no_rawat']][$pd['kode']] = $pd['id_procedure'];
            }
        } catch (\Throwable $e) {
        }

        $medRespMap = [];
        try {
            $st = $pdo->prepare("
                SELECT no_rawat,
                       SUM(CASE WHEN id_medication_request IS NOT NULL AND id_medication_request != '' THEN 1 ELSE 0 END) AS req_sent,
                       SUM(CASE WHEN id_medication_dispense IS NOT NULL AND id_medication_dispense != '' THEN 1 ELSE 0 END) AS disp_sent
                FROM mlite_satu_sehat_med_response
                WHERE no_rawat IN ({$ph})
                GROUP BY no_rawat
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $mr) {
                $medRespMap[$mr['no_rawat']] = $mr;
            }
        } catch (\Throwable $e) {
        }

        $labRespMap = [];
        try {
            $st = $pdo->prepare("
                SELECT no_rawat,
                       SUM(CASE WHEN id_service_request IS NOT NULL AND id_service_request != '' THEN 1 ELSE 0 END) AS req_sent,
                       SUM(CASE WHEN id_specimen IS NOT NULL AND id_specimen != '' THEN 1 ELSE 0 END) AS spec_sent,
                       SUM(CASE WHEN id_diagnostic IS NOT NULL AND id_diagnostic != '' THEN 1 ELSE 0 END) AS diag_sent
                FROM mlite_satu_sehat_lab_response
                WHERE no_rawat IN ({$ph})
                GROUP BY no_rawat
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $lr) {
                $labRespMap[$lr['no_rawat']] = $lr;
            }
        } catch (\Throwable $e) {
        }

        $radRespMap = [];
        try {
            $st = $pdo->prepare("
                SELECT no_rawat,
                       SUM(CASE WHEN id_service_request IS NOT NULL AND id_service_request != '' THEN 1 ELSE 0 END) AS req_sent,
                       SUM(CASE WHEN id_imaging_study IS NOT NULL AND id_imaging_study != '' THEN 1 ELSE 0 END) AS img_sent,
                       SUM(CASE WHEN id_diagnostic IS NOT NULL AND id_diagnostic != '' THEN 1 ELSE 0 END) AS diag_sent
                FROM mlite_satu_sehat_rad_response
                WHERE no_rawat IN ({$ph})
                GROUP BY no_rawat
            ");
            $st->execute($cleanRawats);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $rr) {
                $radRespMap[$rr['no_rawat']] = $rr;
            }
        } catch (\Throwable $e) {
        }

        // 12. Susun hasil evaluasi komprehensif per kunjungan
        $results = [];
        foreach ($cleanRawats as $nr) {
            if (!isset($visits[$nr])) {
                continue;
            }
            $v = $visits[$nr];
            $statusLanjut = (string)($v['status_lanjut'] ?? 'Ralan');
            $isRanap = ($statusLanjut === 'Ranap');
            $isIgd = ((string)$v['kd_poli'] === (string)$igdCode || in_array(strtoupper((string)$v['kd_poli']), ['IGD', 'UGD', 'IGDK'], true));

            $ss = $ssRespMap[$nr] ?? [];
            $soap = $soapMap[$nr] ?? null;
            $resume = $resumeMap[$nr] ?? null;
            $diags = $diagMap[$nr] ?? [];
            $procs = $procMap[$nr] ?? [];
            $med = $medOrderMap[$nr] ?? null;
            $lab = $labOrderMap[$nr] ?? null;
            $rad = $radOrderMap[$nr] ?? null;

            $blockers = [];
            $warnings = [];
            $syncSteps = [];

            // A. Cek Identitas & Mapping Master
            $nikPasien = preg_replace('/\D/', '', (string)($v['nik_pasien'] ?? ''));
            $nikPasienOk = (strlen($nikPasien) === 16);
            if (!$nikPasienOk) {
                $blockers[] = 'NIK Pasien belum 16 digit valid (wajib untuk pencarian IHS Patient SATUSEHAT).';
            }

            $kdDokter = (string)($v['kd_dokter'] ?? '');
            $praktisiOk = isset($prakMap[$kdDokter]);
            if (!$praktisiOk) {
                $blockers[] = 'Dokter DPJP (' . ($v['nm_dokter'] ?: $kdDokter) . ') belum dipetakan di Mapping Praktisi SATUSEHAT.';
            }

            $lokasiOk = false;
            if ($isRanap) {
                $ki = $ranapMap[$nr] ?? null;
                $kdKamar = (string)($ki['kd_kamar'] ?? '');
                $kdBangsal = (string)($ki['kd_bangsal'] ?? '');
                $lokasiOk = ($kdKamar !== '' && isset($lokasiMap[$kdKamar]))
                    || ($kdBangsal !== '' && isset($lokasiMap[$kdBangsal]))
                    || isset($lokasiMap['RANAP'])
                    || isset($lokasiMap[(string)$v['kd_poli']]);
            } else {
                $lokasiOk = isset($lokasiMap[(string)$v['kd_poli']]);
            }
            if (!$lokasiOk) {
                $blockers[] = 'Poliklinik/Ruang (' . ($v['nm_poli'] ?: $v['kd_poli']) . ') belum dipetakan di Mapping Lokasi SATUSEHAT.';
            }

            // B. Cek Kelengkapan RME & SLA (SE Poin 1.a, 1.b, 1.c)
            $hasSoap = ($soap !== null && $soap['count'] > 0);
            $hasDiag = !empty($diags);
            $hasResume = ($resume !== null && !empty($resume['exists']));

            if (!$hasSoap) {
                $blockers[] = 'Anamnesis & Pemeriksaan (SOAP) belum diisi di RME.';
            }
            if (!$hasDiag) {
                $blockers[] = 'Diagnosis medis (ICD-10) belum diisi di RME.';
            }
            if (!$hasResume) {
                $blockers[] = 'Resume Medis (' . ($isRanap ? 'Rawat Inap' : 'Rawat Jalan/IGD') . ') belum diisi oleh DPJP.';
            }

            // Evaluasi SLA: 1x24 jam (Rajal/IGD selesai layanan) & 2x24 jam (Ranap setelah pulang)
            $slaLimitHours = $isRanap ? 48 : 24;
            $slaOk = true;
            $slaStatusText = 'Dalam batas SLA';
            $regTs = strtotime($v['tgl_registrasi'] . ' ' . ($v['jam_reg'] ?: '00:00:00'));

            if ($isRanap) {
                $ki = $ranapMap[$nr] ?? null;
                $tglKeluar = trim((string)($ki['tgl_keluar'] ?? ''));
                $sttsPulang = trim((string)($ki['stts_pulang'] ?? '-'));
                if ($tglKeluar !== '' && $tglKeluar !== '0000-00-00' && $sttsPulang !== '-') {
                    $pulangTs = strtotime($tglKeluar . ' ' . ($ki['jam_keluar'] ?: '12:00:00'));
                    if ($pulangTs) {
                        $deadlineTs = $pulangTs + (48 * 3600);
                        if ((!$hasSoap || !$hasDiag || !$hasResume) && time() > $deadlineTs) {
                            $slaOk = false;
                            $slaStatusText = 'Lewat SLA 2x24 jam pasca pulang';
                            $warnings[] = 'Pengisian RME/Resume melewati batas SLA 2x24 jam setelah pasien pulang.';
                        } elseif (!empty($resume['created_at']) && strtotime($resume['created_at']) > $deadlineTs) {
                            $slaOk = false;
                            $slaStatusText = 'Terisi > 2x24 jam pasca pulang';
                            $warnings[] = 'Resume Medis diisi melewati batas SLA 2x24 jam setelah pasien pulang.';
                        }
                    }
                } else {
                    $slaStatusText = 'Masih dirawat (SLA 2x24 jam sejak pulang)';
                }
            } else {
                $bl = $billingMap[$nr] ?? null;
                $selesaiStr = (!empty($bl['tgl_billing']) && $bl['tgl_billing'] !== '0000-00-00')
                    ? ($bl['tgl_billing'] . ' ' . ($bl['jam_billing'] ?: '23:59:59'))
                    : ($soap['last_dt'] ?? ($v['tgl_registrasi'] . ' ' . ($v['jam_reg'] ?: '23:59:59')));
                $selesaiTs = strtotime($selesaiStr) ?: $regTs;
                if ($selesaiTs) {
                    $deadlineTs = $selesaiTs + (24 * 3600);
                    $lastRmeTs = !empty($soap['first_dt']) ? strtotime($soap['first_dt']) : false;
                    if ((!$hasSoap || !$hasDiag || !$hasResume) && time() > $deadlineTs) {
                        $slaOk = false;
                        $slaStatusText = 'Lewat SLA 1x24 jam selesai layanan';
                        $warnings[] = 'Kelengkapan RME/Resume melewati batas SLA 1x24 jam setelah pelayanan selesai.';
                    } elseif ($lastRmeTs && ($lastRmeTs - $selesaiTs) > (24 * 3600)) {
                        $slaOk = false;
                        $slaStatusText = 'Terisi > 1x24 jam';
                        $warnings[] = 'Dokumentasi RME dicatat melebihi 1x24 jam dari waktu pelayanan.';
                    }
                }
            }

            // C. Cek 10 Resource Wajib SATUSEHAT & Konsistensi Multi-ICD
            $reqCount = 0;
            $okCount = 0;
            $resources = [];

            // 1) Encounter (Wajib)
            $reqCount++;
            $encOk = !empty($ss['id_encounter']);
            if ($encOk) {
                $okCount++;
            } else {
                $blockers[] = 'Resource Encounter (Kunjungan) belum terkirim ke SATUSEHAT.';
                $syncSteps[] = ['type' => 'encounter', 'label' => 'Kirim Encounter'];
            }
            $resources['encounter'] = ['required' => true, 'ok' => $encOk, 'id' => $ss['id_encounter'] ?? ''];

            // 2) Observation TTV (Wajib bila TTV diisi di SOAP)
            $ttvNeeded = ($soap !== null && !empty($soap['has_ttv']));
            $obsOk = true;
            if ($ttvNeeded) {
                $reqCount++;
                $obsOk = !empty($ss['id_observation_ttvtensi'])
                    || !empty($ss['id_observation_ttvnadi'])
                    || !empty($ss['id_observation_ttvsuhu'])
                    || !empty($ss['id_observation_ttvrespirasi'])
                    || !empty($ss['id_observation_ttv'])
                    || !empty($ss['id_observation']);
                if ($obsOk) {
                    $okCount++;
                } else {
                    $blockers[] = 'Resource Observation (Tanda Vital / TTV) belum terkirim ke SATUSEHAT.';
                    foreach (array_keys($soap['ttv_fields']) as $ttvKey) {
                        $syncSteps[] = ['type' => 'observation', 'param' => $ttvKey, 'label' => 'Kirim Observation TTV (' . strtoupper($ttvKey) . ')'];
                    }
                }
            }
            $resources['observation'] = ['required' => $ttvNeeded, 'ok' => $obsOk];

            // 3) Multi-Condition / Diagnosis ICD-10 (Wajib, 100% baris diagnosa_pasien harus terkirim)
            $reqCount++;
            $rmeDiagCodes = [];
            foreach ($diags as $dRow) {
                $code = strtoupper(trim((string)$dRow['kd_penyakit']));
                if ($code !== '') {
                    $rmeDiagCodes[$code] = $code;
                }
            }
            $sentCondCodes = [];
            if (!empty($condDetailMap[$nr])) {
                foreach ($condDetailMap[$nr] as $cCode => $cId) {
                    $sentCondCodes[strtoupper(trim($cCode))] = $cId;
                }
            } elseif (count($rmeDiagCodes) === 1 && !empty($ss['id_condition'])) {
                // Kompatibilitas histori lama (1 diagnosa primer sudah tersimpan di mlite_satu_sehat_response)
                $onlyCode = reset($rmeDiagCodes);
                $sentCondCodes[$onlyCode] = $ss['id_condition'];
            }
            $unsentDiagCodes = array_values(array_diff(array_keys($rmeDiagCodes), array_keys($sentCondCodes)));
            $condOk = ($hasDiag && empty($unsentDiagCodes));
            if ($condOk) {
                $okCount++;
            } else {
                if ($hasDiag) {
                    $blockers[] = 'Resource Condition (Diagnosis ICD-10) belum terkirim lengkap ke SATUSEHAT: ' . implode(', ', $unsentDiagCodes) . '.';
                    $syncSteps[] = ['type' => 'condition', 'label' => 'Kirim Semua Diagnosis (' . count($rmeDiagCodes) . ' ICD-10)'];
                }
            }
            $resources['condition'] = [
                'required' => true,
                'ok' => $condOk,
                'total' => count($rmeDiagCodes),
                'sent' => count($rmeDiagCodes) - count($unsentDiagCodes),
                'unsent_codes' => $unsentDiagCodes,
            ];

            // 4) Multi-Procedure / Tindakan ICD-9-CM (Wajib bila ada prosedur_pasien)
            $rmeProcCodes = [];
            foreach ($procs as $pRow) {
                $code = strtoupper(trim((string)$pRow['kode']));
                if ($code !== '') {
                    $rmeProcCodes[$code] = $code;
                }
            }
            $procNeeded = !empty($rmeProcCodes);
            $procOk = true;
            $unsentProcCodes = [];
            if ($procNeeded) {
                $reqCount++;
                $sentProcCodes = [];
                if (!empty($procDetailMap[$nr])) {
                    foreach ($procDetailMap[$nr] as $pCode => $pId) {
                        $sentProcCodes[strtoupper(trim($pCode))] = $pId;
                    }
                } elseif (count($rmeProcCodes) === 1 && !empty($ss['id_procedure'])) {
                    $onlyPCode = reset($rmeProcCodes);
                    $sentProcCodes[$onlyPCode] = $ss['id_procedure'];
                }
                $unsentProcCodes = array_values(array_diff(array_keys($rmeProcCodes), array_keys($sentProcCodes)));
                $procOk = empty($unsentProcCodes);
                if ($procOk) {
                    $okCount++;
                } else {
                    $blockers[] = 'Resource Procedure (Tindakan ICD-9-CM) belum terkirim lengkap ke SATUSEHAT: ' . implode(', ', $unsentProcCodes) . '.';
                    $syncSteps[] = ['type' => 'procedure', 'label' => 'Kirim Semua Prosedur (' . count($rmeProcCodes) . ' ICD-9-CM)'];
                }
            }
            $resources['procedure'] = [
                'required' => $procNeeded,
                'ok' => $procOk,
                'total' => count($rmeProcCodes),
                'sent' => count($rmeProcCodes) - count($unsentProcCodes),
                'unsent_codes' => $unsentProcCodes,
            ];

            // 5) Apotek / Obat: MedicationRequest & MedicationDispense (Wajib bila ada resep_obat)
            $medNeeded = ($med !== null && $med['total_items'] > 0);
            $medOk = true;
            if ($medNeeded) {
                $reqCount++;
                if (!empty($med['unmapped'])) {
                    $medOk = false;
                    $sampleObat = implode(', ', array_slice(array_values($med['unmapped']), 0, 3));
                    $blockers[] = count($med['unmapped']) . ' obat resep belum dipetakan ke kode KFA (' . $sampleObat . ').';
                }
                $mrSent = !empty($ss['id_medication_request']) || !empty($medRespMap[$nr]['req_sent']);
                $mdSent = !$med['dispensed'] || !empty($ss['id_medication_dispense']) || !empty($medRespMap[$nr]['disp_sent']);
                if (!$mrSent || !$mdSent) {
                    $medOk = false;
                    $blockers[] = 'Resource Resep Obat (MedicationRequest / MedicationDispense) belum terkirim ke SATUSEHAT.';
                    if (empty($med['unmapped'])) {
                        if (!$mrSent) {
                            $syncSteps[] = ['type' => 'medication', 'param' => 'request', 'label' => 'Kirim MedicationRequest (Peresepan)'];
                        }
                        if ($med['dispensed'] && !$mdSent) {
                            $syncSteps[] = ['type' => 'medication', 'param' => 'dispense', 'label' => 'Kirim MedicationDispense (Penyerahan Obat)'];
                        }
                    }
                }
                if ($medOk) {
                    $okCount++;
                }
            }
            $resources['medication'] = ['required' => $medNeeded, 'ok' => $medOk];

            // 6) Penunjang Laboratorium: ServiceRequest, Specimen, DiagnosticReport (Wajib bila ada periksa_lab)
            $labNeeded = ($lab !== null && $lab['total_items'] > 0);
            $labOk = true;
            if ($labNeeded) {
                $reqCount++;
                if (!empty($lab['unmapped'])) {
                    $labOk = false;
                    $sampleLab = implode(', ', array_slice(array_values($lab['unmapped']), 0, 3));
                    $blockers[] = count($lab['unmapped']) . ' pemeriksaan Lab belum dipetakan ke kode LOINC (' . $sampleLab . ').';
                }
                $lReqOk = !empty($ss['id_lab_pk_request']) || !empty($labRespMap[$nr]['req_sent']);
                $lSpecOk = !empty($ss['id_lab_pk_specimen']) || !empty($labRespMap[$nr]['spec_sent']);
                $lDiagOk = !empty($ss['id_lab_pk_diagnostic']) || !empty($labRespMap[$nr]['diag_sent']);
                if (!$lReqOk || !$lSpecOk || !$lDiagOk) {
                    $labOk = false;
                    $blockers[] = 'Resource Laboratorium (ServiceRequest / Specimen / DiagnosticReport) belum lengkap di SATUSEHAT.';
                    if (empty($lab['unmapped'])) {
                        if (!$lReqOk) $syncSteps[] = ['type' => 'laboratory', 'param' => 'request', 'label' => 'Kirim ServiceRequest Lab'];
                        if (!$lSpecOk) $syncSteps[] = ['type' => 'laboratory', 'param' => 'specimen', 'label' => 'Kirim Specimen Lab'];
                        $syncSteps[] = ['type' => 'laboratory', 'param' => 'observation', 'label' => 'Kirim Observation Hasil Lab'];
                        if (!$lDiagOk) $syncSteps[] = ['type' => 'laboratory', 'param' => 'diagnostic', 'label' => 'Kirim DiagnosticReport Lab'];
                    }
                }
                if ($labOk) {
                    $okCount++;
                }
            }
            $resources['laboratory'] = ['required' => $labNeeded, 'ok' => $labOk];

            // 7) Penunjang Radiologi: ServiceRequest, ImagingStudy (DICOM), DiagnosticReport (Wajib bila ada periksa_radiologi)
            $radNeeded = ($rad !== null && $rad['total_items'] > 0);
            $radOk = true;
            if ($radNeeded) {
                $reqCount++;
                if (!empty($rad['unmapped'])) {
                    $radOk = false;
                    $sampleRad = implode(', ', array_slice(array_values($rad['unmapped']), 0, 3));
                    $blockers[] = count($rad['unmapped']) . ' pemeriksaan Radiologi belum dipetakan ke kode LOINC/SNOMED (' . $sampleRad . ').';
                }
                $rReqOk = !empty($ss['id_rad_request']) || !empty($radRespMap[$nr]['req_sent']);
                $rImgOk = !empty($ss['id_imaging_study']) || !empty($radRespMap[$nr]['img_sent']);
                $rDiagOk = !$rad['has_hasil'] || !empty($ss['id_rad_diagnostic']) || !empty($radRespMap[$nr]['diag_sent']);
                if (!$rReqOk || !$rDiagOk) {
                    $radOk = false;
                    $blockers[] = 'Resource Radiologi (ServiceRequest / DiagnosticReport) belum lengkap di SATUSEHAT.';
                    if (empty($rad['unmapped'])) {
                        if (!$rReqOk) $syncSteps[] = ['type' => 'radiology', 'param' => 'request', 'label' => 'Kirim ServiceRequest Radiologi'];
                        if (!$rImgOk) $syncSteps[] = ['type' => 'radiology', 'param' => 'image', 'label' => 'Kirim ImagingStudy (DICOM PACS)'];
                        if ($rad['has_hasil'] && !$rDiagOk) {
                            $syncSteps[] = ['type' => 'radiology', 'param' => 'observation', 'label' => 'Kirim Observation Radiologi'];
                            $syncSteps[] = ['type' => 'radiology', 'param' => 'diagnostic', 'label' => 'Kirim DiagnosticReport Radiologi'];
                        }
                    }
                } elseif (!$rImgOk) {
                    $warnings[] = 'Citra DICOM Radiologi (ImagingStudy) belum tertaut dari PACS untuk SSRME.';
                    $syncSteps[] = ['type' => 'radiology', 'param' => 'image', 'label' => 'Kirim ImagingStudy (DICOM PACS)'];
                }
                if ($radOk) {
                    $okCount++;
                }
            }
            $resources['radiology'] = ['required' => $radNeeded, 'ok' => $radOk];

            // 8) Composition Resume Medis (Wajib sesuai SE Poin 3.c & 4.a)
            $reqCount++;
            $compOk = !empty($ss['id_composition']);
            if ($compOk) {
                $okCount++;
            } else {
                $blockers[] = 'Resource Composition (Resume Medis FHIR) belum terkirim ke SATUSEHAT.';
                $syncSteps[] = ['type' => 'composition', 'label' => 'Kirim Composition (Resume Medis)'];
            }
            $resources['composition'] = ['required' => true, 'ok' => $compOk, 'id' => $ss['id_composition'] ?? ''];

            // Tambahkan langkah finalisasi Encounter bila ada sinkronisasi klinis yang dijalankan
            if (!empty($syncSteps)) {
                $syncSteps[] = ['type' => 'update-encounter', 'label' => 'Finalisasi Encounter (Finished + Multi-Diagnosis)'];
            }

            // D. Cek Rekonsiliasi Kode ICD RME vs E-Klaim (bila input klaim diberikan)
            $icdConsistent = true;
            if (isset($eklaimMap[$nr])) {
                $ekDiagRaw = trim((string)($eklaimMap[$nr]['diagnosa'] ?? ''));
                $ekProcRaw = trim((string)($eklaimMap[$nr]['procedure'] ?? ''));

                if ($ekDiagRaw !== '') {
                    $ekDiagList = array_values(array_filter(array_map(function ($x) {
                        return strtoupper(trim($x));
                    }, explode('#', $ekDiagRaw))));
                    $diffEkToRme = array_diff($ekDiagList, array_keys($rmeDiagCodes));
                    $diffRmeToEk = array_diff(array_keys($rmeDiagCodes), $ekDiagList);
                    if (!empty($diffEkToRme) || !empty($diffRmeToEk)) {
                        $icdConsistent = false;
                        $blockers[] = 'Diagnosis ICD-10 pada E-Klaim (' . implode(', ', $ekDiagList) . ') tidak identik dengan RME (' . implode(', ', array_keys($rmeDiagCodes)) . ').';
                    }
                }

                if ($ekProcRaw !== '') {
                    $ekProcList = array_values(array_filter(array_map(function ($x) {
                        return strtoupper(trim($x));
                    }, explode('#', $ekProcRaw))));
                    $diffProcEkToRme = array_diff($ekProcList, array_keys($rmeProcCodes));
                    $diffProcRmeToEk = array_diff(array_keys($rmeProcCodes), $ekProcList);
                    if (!empty($diffProcEkToRme) || !empty($diffProcRmeToEk)) {
                        $icdConsistent = false;
                        $blockers[] = 'Prosedur ICD-9-CM pada E-Klaim (' . implode(', ', $ekProcList) . ') tidak identik dengan RME (' . implode(', ', array_keys($rmeProcCodes)) . ').';
                    }
                }
            }

            // Total komponen kesiapan: 3 prasyarat RME (SOAP, Diagnosis, Resume) + seluruh resource wajib
            $totalChecks = 3 + $reqCount + ($icdConsistent ? 0 : 1);
            $passedChecks = ($hasSoap ? 1 : 0) + ($hasDiag ? 1 : 0) + ($hasResume ? 1 : 0) + $okCount;
            $scorePct = $totalChecks > 0 ? (int)round(($passedChecks / $totalChecks) * 100) : 0;
            $isReadyKlaim = ($nikPasienOk && $praktisiOk && $lokasiOk && $hasSoap && $hasDiag && $hasResume && ($okCount === $reqCount) && $icdConsistent);
            if ($isReadyKlaim) {
                $scorePct = 100;
            } elseif ($scorePct >= 100) {
                $scorePct = 95;
            }

            $results[$nr] = [
                'no_rawat' => $nr,
                'no_rawat_clean' => str_replace('/', '', $nr),
                'found' => true,
                'nm_pasien' => (string)($v['nm_pasien'] ?? '-'),
                'no_rkm_medis' => (string)($v['no_rkm_medis'] ?? ''),
                'status_lanjut' => $statusLanjut,
                'is_igd' => $isIgd,
                'is_ready_klaim' => $isReadyKlaim,
                'can_auto_sync' => ($nikPasienOk && $praktisiOk && $lokasiOk && $hasSoap && $hasDiag),
                'score_pct' => $scorePct,
                'sla_ok' => $slaOk,
                'sla_limit_hours' => $slaLimitHours,
                'sla_status_text' => $slaStatusText,
                'identity_ok' => ($nikPasienOk && $praktisiOk && $lokasiOk),
                'rme_ok' => ($hasSoap && $hasDiag && $hasResume),
                'rme_checks' => [
                    'nik_pasien' => $nikPasienOk,
                    'mapping_praktisi' => $praktisiOk,
                    'mapping_lokasi' => $lokasiOk,
                    'soap' => $hasSoap,
                    'diagnosa' => $hasDiag,
                    'resume_medis' => $hasResume,
                ],
                'rme_icd10' => array_values($rmeDiagCodes),
                'rme_icd9' => array_values($rmeProcCodes),
                'resources' => $resources,
                'blockers' => array_values(array_unique($blockers)),
                'warnings' => array_values(array_unique($warnings)),
                'sync_steps' => $syncSteps,
            ];
        }

        return $results;
    }
}
