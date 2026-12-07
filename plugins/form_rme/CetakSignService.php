<?php

namespace Plugins\Form_Rme;

/**
 * Layanan terpusat untuk Tanda Tangan Elektronik (TTE Petugas) dan Tanda Tangan Pasien/Wali (Canvas Tablet)
 * langsung dari halaman output pratinjau cetak A4 (*cetak) pada modul Form RME.
 */
class CetakSignService
{
    /**
     * Peta whitelist slot tanda tangan per template cetak Form RME.
     * Setiap entri hanya mengizinkan tabel, PK, kolom, dan json_key yang terdaftar di sini.
     */
    public static function getSlotRegistry(): array
    {
        return [
            'rj03/cetak.html' => [
                'route_cetak' => 'rj03cetak',
                'doc_title' => 'RM.RJ 03 - Asesmen Keperawatan Gigi',
                'table' => 'rm_rj03_asesmen_keperawatan_gigi',
                'pk_col' => 'id',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP', 'ref_type' => 'rj03_dpjp', 'signer_role' => 'DPJP', 'db_col' => 'tte_dpjp'],
                    'perawat_od' => ['kind' => 'tte', 'label' => 'TTE Perawat OD', 'ref_type' => 'rj03_perawat_od', 'signer_role' => 'Perawat/Terapis Gigi dan Mulut OD', 'db_col' => 'tte_perawat_od'],
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat/TGM', 'ref_type' => 'rj03_perawat', 'signer_role' => 'Perawat/Terapis Gigi dan Mulut', 'db_col' => 'tte_perawat'],
                ],
            ],
            'rj04/cetak.html' => [
                'route_cetak' => 'rj04cetak',
                'doc_title' => 'RM.RJ 04 - Asesmen Medis Gigi',
                'table' => 'rm_rj04_asesmen_medis_gigi',
                'pk_col' => 'id',
                'slots' => [
                    'dokter_od' => ['kind' => 'tte', 'label' => 'TTE Dokter OD', 'ref_type' => 'rj04_dokter_od', 'signer_role' => 'Dokter Poliklinik Oral Diagnosa', 'db_col' => 'tte_dokter_od'],
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP', 'ref_type' => 'rj04_dpjp', 'signer_role' => 'DPJP', 'db_col' => 'tte_dpjp'],
                ],
            ],
            'persetujuan_umum/cetak.html' => [
                'route_cetak' => 'persetujuanumumcetak',
                'doc_title' => 'RM.RJ 02 - Formulir Persetujuan Umum',
                'table' => 'rm_persetujuan_umum',
                'pk_col' => 'id',
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas RSGM', 'ref_type' => 'persetujuan_umum', 'signer_role' => 'Petugas Pemberi Penjelasan', 'db_col' => 'ttd_petugas'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Wali', 'db_col' => 'ttd_pasien'],
                ],
            ],
            'rj02a/rj02a_cetak.html' => [
                'route_cetak' => 'rj02acetak',
                'doc_title' => 'RM.RJ 02A - Hak dan Kewajiban Pasien',
                'table' => 'rm_rj02a_hak_kewajiban',
                'pk_col' => 'id',
                'slots' => [
                    'edukasi' => ['kind' => 'tte', 'label' => 'TTE Pemberi Edukasi', 'ref_type' => 'rj02a_edukasi', 'signer_role' => 'Pemberi Edukasi', 'json_key' => 'ttd_edukasi'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Keluarga', 'json_key' => 'ttd_pasien'],
                ],
            ],
            'rj10/rj10_cetak.html' => [
                'route_cetak' => 'rj10cetak',
                'doc_title' => 'RM.RJ 10 - Edukasi Pasien Terintegrasi',
                'table' => 'rm_rj10_edukasi_terintegrasi',
                'pk_col' => 'id',
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Pengkaji', 'ref_type' => 'rj10_perawat', 'signer_role' => 'Perawat Pengkaji', 'json_key' => 'tte_perawat'],
                ],
            ],
            'rj11/rj11_cetak.html' => [
                'route_cetak' => 'rj11cetak',
                'doc_title' => 'RM.RJ 11 - Pemberian Informasi & Persetujuan/Penolakan',
                'table' => 'rm_rj11_pemberian_informasi',
                'pk_col' => 'id',
                'slots' => [
                    'pemberi' => ['kind' => 'tte', 'label' => 'TTE Dokter Pemberi Info', 'ref_type' => 'rj11_pemberi', 'signer_role' => 'Dokter Pemberi Informasi', 'json_key' => 'ttd_pemberi'],
                    'setuju_saksi2' => ['kind' => 'tte', 'label' => 'TTE Saksi 2 (Setuju)', 'ref_type' => 'rj11_setuju_saksi2', 'signer_role' => 'Saksi 2 (RSGM)', 'json_key' => 'ttd_setuju_saksi2'],
                    'tolak_saksi2' => ['kind' => 'tte', 'label' => 'TTE Saksi 2 (Tolak)', 'ref_type' => 'rj11_tolak_saksi2', 'signer_role' => 'Saksi 2 (RSGM)', 'json_key' => 'ttd_tolak_saksi2'],
                    'penerima' => ['kind' => 'canvas', 'label' => 'TTD Penerima Informasi', 'json_key' => 'ttd_penerima_img'],
                    'setuju_menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan (Setuju)', 'json_key' => 'ttd_setuju_menyatakan'],
                    'setuju_saksi1' => ['kind' => 'canvas', 'label' => 'TTD Saksi 1 (Setuju)', 'json_key' => 'ttd_setuju_saksi1'],
                    'tolak_menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan (Tolak)', 'json_key' => 'ttd_tolak_menyatakan'],
                    'tolak_saksi1' => ['kind' => 'canvas', 'label' => 'TTD Saksi 1 (Tolak)', 'json_key' => 'ttd_tolak_saksi1'],
                ],
            ],
            'rmgd3_triase/cetak.html' => [
                'route_cetak' => 'rmgd3cetak',
                'doc_title' => 'RM.GD 3 - Formulir Triase IGD',
                'table' => 'mlite_triase_igd',
                'pk_col' => 'id_triase',
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Triase', 'ref_type' => 'rmgd3_triase', 'signer_role' => 'Petugas Triase'],
                ],
            ],
            'akgmu/cetak.html' => [
                'route_cetak' => 'akgmucetak',
                'doc_title' => 'RM.GD 4 - Asesmen Keperawatan Gigi UGD',
                'table' => 'rm_asesmen_keperawatan_gigi_ugd',
                'pk_col' => 'no_rawat',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'akgmu_dpjp', 'signer_role' => 'Dokter DPJP'],
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Gigi UGD', 'ref_type' => 'akgmu_perawat', 'signer_role' => 'Perawat Gigi UGD'],
                ],
            ],
            'rmgd5_medis_gigi/cetak.html' => [
                'route_cetak' => 'rmgd5cetak',
                'doc_title' => 'RM.GD 5 - Asesmen Medis Gigi IGD',
                'table' => 'rm_asesmen_medis_gigi_ugd',
                'pk_col' => 'id',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'rmgd5_medis_gigi', 'signer_role' => 'DPJP'],
                ],
            ],
            'rmgd6_medis_umum/cetak.html' => [
                'route_cetak' => 'rmgd6cetak',
                'doc_title' => 'RM.GD 6 - Asesmen Medis Umum IGD',
                'table' => 'rm_asesmen_medis_umum_ugd',
                'pk_col' => 'id',
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter UGD', 'ref_type' => 'rmgd6_medis_umum', 'signer_role' => 'Dokter UGD'],
                ],
            ],
            'general_consent_ranap/cetak.html' => [
                'route_cetak' => 'generalconsentcetak',
                'doc_title' => 'General Consent Rawat Inap',
                'table' => 'rm_general_consent_ranap',
                'pk_col' => 'id',
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Admisi', 'ref_type' => 'gc_ranap', 'signer_role' => 'Petugas Admisi', 'db_col' => 'ttd_petugas_admisi'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Wali', 'db_col' => 'ttd_pasien'],
                    'konfirmasi' => ['kind' => 'canvas', 'label' => 'TTD Konfirmasi Keluarga', 'db_col' => 'ttd_pasien_keluarga_konfirmasi'],
                ],
            ],
            'pulangaps/cetak.html' => [
                'route_cetak' => 'pulangapscetak',
                'doc_title' => 'Surat Pernyataan Pulang APS',
                'table' => 'rm_surat_pulang_aps',
                'pk_col' => 'id',
                'slots' => [
                    'saksi_rs' => ['kind' => 'tte', 'label' => 'TTE Saksi Pihak RS', 'ref_type' => 'pulangaps_saksi_rs', 'signer_role' => 'Saksi RSGM', 'db_col' => 'ttd_saksi_rs'],
                    'pembuat' => ['kind' => 'canvas', 'label' => 'TTD Pembuat Pernyataan', 'db_col' => 'ttd_pembuat'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi Pasien', 'db_col' => 'ttd_saksi_pasien'],
                ],
            ],
            'formulir_rujukan_rs/cetak.html' => [
                'route_cetak' => 'formulirrujukancetak',
                'doc_title' => 'Formulir Rujukan Rumah Sakit',
                'table' => 'rm_formulir_rujukan_rs',
                'pk_col' => 'id',
                'slots' => [
                    'pengirim' => ['kind' => 'tte', 'label' => 'TTE Dokter Pengirim', 'ref_type' => 'formulir_rujukan', 'signer_role' => 'Dokter Pengirim', 'db_col' => 'ttd_pengirim'],
                ],
            ],
            'surat_pernyataan_jaminan_biaya/cetak.html' => [
                'route_cetak' => 'jaminanbiayacetak',
                'doc_title' => 'Surat Pernyataan Jaminan Biaya',
                'table' => 'rm_surat_pernyataan_jaminan_biaya',
                'pk_col' => 'id',
                'slots' => [
                    'saksi' => ['kind' => 'tte', 'label' => 'TTE Saksi RSGM', 'ref_type' => 'jaminan_biaya_saksi', 'signer_role' => 'Saksi RSGM', 'db_col' => 'ttd_saksi'],
                    'pembuat' => ['kind' => 'canvas', 'label' => 'TTD Pembuat Pernyataan', 'db_col' => 'ttd_pembuat_pernyataan'],
                ],
            ],
            'bm3/cetak.html' => [
                'route_cetak' => 'bm3cetak',
                'doc_title' => 'RM.BM 3 - Asesmen Pra Bedah Mayor',
                'table' => 'rm_bm3_asesmen_pra_bedah_mayor',
                'pk_col' => 'id',
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Bedah', 'ref_type' => 'bm3_dokter', 'signer_role' => 'Dokter Operator', 'db_col' => 'tte_dokter'],
                ],
            ],
            'bmi3/cetak.html' => [
                'route_cetak' => 'bmi3cetak',
                'doc_title' => 'RM.BMI 3 - Asesmen Bedah Minor',
                'table' => 'rm_bmi3_asesmen_bedah_minor',
                'pk_col' => 'id',
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Operator', 'ref_type' => 'bmi3_dokter', 'signer_role' => 'Dokter Operator', 'db_col' => 'tte_dokter'],
                ],
            ],
            'bm5/cetak.html' => [
                'route_cetak' => 'bm5cetak',
                'doc_title' => 'RM.BM 5 - Checklist Keselamatan Operasi',
                'table' => 'rm_bm5_checklist_keselamatan_operasi',
                'pk_col' => 'id',
                'slots' => [
                    'sign_in_dr' => ['kind' => 'tte', 'label' => 'TTE Sign-In Dokter', 'ref_type' => 'bm5_sign_in_dr', 'signer_role' => 'Dokter Operator', 'db_col' => 'tte_sign_in_dr'],
                    'sign_in_pr' => ['kind' => 'tte', 'label' => 'TTE Sign-In Perawat', 'ref_type' => 'bm5_sign_in_perawat', 'signer_role' => 'Perawat Sirkuler', 'db_col' => 'tte_sign_in_perawat'],
                    'time_out_dr' => ['kind' => 'tte', 'label' => 'TTE Time-Out Dokter', 'ref_type' => 'bm5_time_out_dr', 'signer_role' => 'Dokter Operator', 'db_col' => 'tte_time_out_dr'],
                    'time_out_pr' => ['kind' => 'tte', 'label' => 'TTE Time-Out Perawat', 'ref_type' => 'bm5_time_out_perawat', 'signer_role' => 'Perawat Sirkuler', 'db_col' => 'tte_time_out_perawat'],
                    'sign_out_dr' => ['kind' => 'tte', 'label' => 'TTE Sign-Out Dokter', 'ref_type' => 'bm5_sign_out_dr', 'signer_role' => 'Dokter Operator', 'db_col' => 'tte_sign_out_dr'],
                    'sign_out_pr' => ['kind' => 'tte', 'label' => 'TTE Sign-Out Perawat', 'ref_type' => 'bm5_sign_out_perawat', 'signer_role' => 'Perawat Sirkuler', 'db_col' => 'tte_sign_out_perawat'],
                ],
            ],
            'ans5/cetak.html' => [
                'route_cetak' => 'ans5cetak',
                'doc_title' => 'RM.ANS 5 - Status Anestesi',
                'table' => 'rm_ans5_status_anestesi',
                'pk_col' => 'id',
                'slots' => [
                    'anestesi' => ['kind' => 'tte', 'label' => 'TTE Dokter Anestesi', 'ref_type' => 'ans5_anestesi', 'signer_role' => 'Dokter Anestesi', 'db_col' => 'tte_dokter_anestesi'],
                    'penata' => ['kind' => 'tte', 'label' => 'TTE Penata Anestesi', 'ref_type' => 'ans5_penata', 'signer_role' => 'Penata Anestesi', 'db_col' => 'tte_penata_anestesi'],
                ],
            ],
            'penandaan_lokasi_bedah_mulut/cetak.html' => [
                'route_cetak' => 'penandaanlokasibedahcetak',
                'doc_title' => 'Penandaan Lokasi Bedah Mulut',
                'table' => 'rm_penandaan_lokasi_bedah_mulut',
                'pk_col' => 'id',
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Operator', 'ref_type' => 'penandaan_bedah_dokter', 'signer_role' => 'Dokter Operator', 'db_col' => 'tte_dokter'],
                    'saksi' => ['kind' => 'tte', 'label' => 'TTE Saksi RSGM', 'ref_type' => 'penandaan_bedah_saksi', 'signer_role' => 'Saksi RSGM', 'db_col' => 'ttd_saksi'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Wali', 'db_col' => 'ttd_pasien'],
                ],
            ],
            'edukasipasienter/cetak.html' => [
                'route_cetak' => 'edukasipasientercetak',
                'doc_title' => 'Edukasi Pasien Terintegrasi',
                'table' => 'rm_edukasi_pasien_terintegrasi',
                'pk_col' => 'id',
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat / Edukator', 'ref_type' => 'edukasipasienter_perawat', 'signer_role' => 'Perawat Edukator', 'db_col' => 'ttd_perawat'],
                ],
            ],
        ];
    }

    public static function getConfigByTemplate(string $templateFile): ?array
    {
        $norm = ltrim(str_replace('\\', '/', trim($templateFile)), '/');
        $reg = self::getSlotRegistry();
        return $reg[$norm] ?? null;
    }

    /**
     * Cari baris tersimpan di DB untuk template ini (berdasarkan recordId atau fallback no_rawat).
     */
    public static function findTargetRow(\PDO $pdo, array $cfg, string $recordId, string $noRawat): ?array
    {
        $table = $cfg['table'];
        $pkCol = $cfg['pk_col'];
        try {
            if ($pkCol === 'no_rawat') {
                $key = $noRawat !== '' ? $noRawat : $recordId;
                if ($key === '') {
                    return null;
                }
                $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE `no_rawat` = ? LIMIT 1");
                $st->execute([$key]);
                $row = $st->fetch(\PDO::FETCH_ASSOC);
                return is_array($row) ? $row : null;
            }

            if ($recordId !== '' && $recordId !== '0') {
                $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$pkCol}` = ? LIMIT 1");
                $st->execute([$recordId]);
                $row = $st->fetch(\PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    return $row;
                }
            }
            if ($noRawat !== '') {
                $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE `no_rawat` = ? ORDER BY `{$pkCol}` DESC LIMIT 1");
                $st->execute([$noRawat]);
                $row = $st->fetch(\PDO::FETCH_ASSOC);
                return is_array($row) ? $row : null;
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

    /**
     * Evaluasi status sudah/belum bertanda tangan untuk tiap slot pada dokumen ini.
     */
    public static function evaluateSlotStatuses(\PDO $pdo, array $cfg, ?array $row, string $recordId, string $noRawat): array
    {
        $formData = [];
        if ($row && !empty($row['form_data']) && is_string($row['form_data'])) {
            $decoded = json_decode($row['form_data'], true);
            if (is_array($decoded)) {
                $formData = $decoded;
            }
        }

        $pkCol = $cfg['pk_col'];
        $resolvedId = $row ? (string)($row[$pkCol] ?? '') : ($recordId !== '0' ? $recordId : '');
        $resolvedNr = $row ? (string)($row['no_rawat'] ?? $noRawat) : $noRawat;
        $refCandidates = array_values(array_unique(array_filter([$resolvedId, $resolvedNr], fn($v) => $v !== '')));

        $result = [];
        foreach ($cfg['slots'] as $slotKey => $slot) {
            $isSigned = false;
            $signerInfo = '';

            if ($slot['kind'] === 'tte') {
                $val = '';
                if (!empty($slot['db_col']) && $row && isset($row[$slot['db_col']])) {
                    $val = trim((string)$row[$slot['db_col']]);
                } elseif (!empty($slot['json_key']) && isset($formData[$slot['json_key']])) {
                    $val = trim((string)$formData[$slot['json_key']]);
                }

                if (strlen($val) === 64 && ctype_xdigit($val)) {
                    $isSigned = true;
                    try {
                        $st = $pdo->prepare("SELECT signer_name, signed_at FROM mlite_esignatures WHERE signature_hash = ? ORDER BY id DESC LIMIT 1");
                        $st->execute([$val]);
                        $sig = $st->fetch(\PDO::FETCH_ASSOC);
                        if ($sig) {
                            $signerInfo = (string)($sig['signer_name'] ?? '');
                        }
                    } catch (\Throwable $e) {
                    }
                } elseif (!empty($slot['ref_type']) && !empty($refCandidates)) {
                    foreach ($refCandidates as $rid) {
                        try {
                            $st = $pdo->prepare("SELECT signer_name, signed_at FROM mlite_esignatures WHERE ref_type = ? AND ref_id = ? ORDER BY id DESC LIMIT 1");
                            $st->execute([$slot['ref_type'], $rid]);
                            $sig = $st->fetch(\PDO::FETCH_ASSOC);
                            if ($sig) {
                                $isSigned = true;
                                $signerInfo = (string)($sig['signer_name'] ?? '');
                                break;
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                }
            } else {
                $val = '';
                if (!empty($slot['db_col']) && $row && isset($row[$slot['db_col']])) {
                    $val = trim((string)$row[$slot['db_col']]);
                } elseif (!empty($slot['json_key']) && isset($formData[$slot['json_key']])) {
                    $val = trim((string)$formData[$slot['json_key']]);
                }
                if (strpos($val, 'data:image/') === 0) {
                    $isSigned = true;
                }
            }

            $result[] = [
                'slot_key' => $slotKey,
                'kind' => $slot['kind'],
                'label' => $slot['label'],
                'signer_role' => $slot['signer_role'] ?? '',
                'is_signed' => $isSigned,
                'signer_info' => $signerInfo,
            ];
        }

        return [
            'record_id' => $resolvedId,
            'no_rawat' => $resolvedNr,
            'has_saved_row' => ($row !== null),
            'slots' => $result,
        ];
    }

    /**
     * Simpan TTE Petugas dari halaman output *cetak.
     * Mendukung mode Internal RS, BSrE Sandbox, dan BSrE Produksi + arsip permanen di SignedDocumentVault.
     */
    public static function saveTteSlot(
        \PDO $pdo,
        array $user,
        string $instansi,
        string $templateFile,
        string $slotKey,
        string $recordId,
        string $noRawat,
        string $passphrase,
        ?\Systems\Lib\EsignService $esignService = null,
        ?callable $pdfRenderer = null
    ): array {
        $cfg = self::getConfigByTemplate($templateFile);
        if (!$cfg || !isset($cfg['slots'][$slotKey]) || $cfg['slots'][$slotKey]['kind'] !== 'tte') {
            throw new \InvalidArgumentException('Slot TTE formulir tidak dikenali.');
        }
        if ($passphrase === '') {
            throw new \InvalidArgumentException('Passphrase / kata sandi verifikasi TTE wajib diisi.');
        }

        $esignMode = $esignService ? ($esignService->getConfig()['mode'] ?? 'internal') : 'internal';
        if ($esignMode === 'internal' && !password_verify($passphrase, (string)($user['password'] ?? ''))) {
            throw new \InvalidArgumentException('Kata sandi login tidak sesuai.');
        }

        $row = self::findTargetRow($pdo, $cfg, $recordId, $noRawat);
        if (!$row) {
            throw new \RuntimeException('Data formulir belum tersimpan di database. Simpan formulir terlebih dahulu sebelum menandatangani.');
        }

        $slot = $cfg['slots'][$slotKey];
        $table = $cfg['table'];
        $pkCol = $cfg['pk_col'];
        $pkVal = (string)($row[$pkCol] ?? '');
        $resolvedNoRawat = (string)($row['no_rawat'] ?? $noRawat);
        if ($pkVal === '') {
            throw new \RuntimeException('Identitas baris formulir tidak valid.');
        }

        $refType = mb_substr((string)$slot['ref_type'], 0, 50);
        $refId = mb_substr($pkVal, 0, 50);
        $signerRole = mb_substr((string)($slot['signer_role'] ?: ($user['role'] ?? 'Petugas')), 0, 48);
        $signerId = mb_substr((string)($user['username'] ?? ($user['id'] ?? 'petugas')), 0, 50);
        $signerName = mb_substr((string)($user['fullname'] ?: $signerId), 0, 255);
        $signedAt = date('Y-m-d H:i:s');
        $hash = hash('sha256', uniqid('tte_', true) . bin2hex(random_bytes(16)) . $refType . $refId . $signerId);
        $filename = 'tte_' . time() . '_' . substr($hash, 0, 10) . '.png';

        // Backup nilai lama untuk rollback bersih jika pemanggilan API BSrE gagal
        $prevColVal = !empty($slot['db_col']) ? ($row[$slot['db_col']] ?? null) : null;
        $prevFormData = !empty($slot['json_key']) ? ($row['form_data'] ?? null) : null;

        $ins = $pdo->prepare("
            INSERT INTO mlite_esignatures
            (ref_type, ref_id, signer_role, signer_id, signer_name, signature_path, signature_hash, chain_hash, signed_at, ip_address, user_agent, legal_basis, audit_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $refType,
            $refId,
            $signerRole,
            $signerId,
            $signerName,
            $filename,
            $hash,
            $hash,
            $signedAt,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'MLITE-RME-Cetak'), 0, 250),
            'UU ITE No 11 Tahun 2008 & Permenkes RME No 24 Tahun 2022',
            json_encode([
                'source' => 'cetak_output',
                'provider_mode' => $esignMode,
                'template' => $templateFile,
                'slot_key' => $slotKey,
                'record_id' => $pkVal,
                'no_rawat' => $resolvedNoRawat,
                'signed_at' => $signedAt,
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $insertedEsigId = (int)$pdo->lastInsertId();

        // Sinkronkan hash TTE ke kolom langsung atau JSON form_data pada tabel formulir
        if (!empty($slot['db_col'])) {
            $col = $slot['db_col'];
            $upd = $pdo->prepare("UPDATE `{$table}` SET `{$col}` = ? WHERE `{$pkCol}` = ?");
            $upd->execute([$hash, $pkVal]);
        } elseif (!empty($slot['json_key'])) {
            $fd = [];
            if (!empty($row['form_data']) && is_string($row['form_data'])) {
                $dec = json_decode($row['form_data'], true);
                if (is_array($dec)) {
                    $fd = $dec;
                }
            }
            $fd[$slot['json_key']] = $hash;
            $upd = $pdo->prepare("UPDATE `{$table}` SET `form_data` = ? WHERE `{$pkCol}` = ?");
            $upd->execute([json_encode($fd, JSON_UNESCAPED_UNICODE), $pkVal]);
        }

        // Proses penandatanganan PDF final + penyimpanan ke SignedDocumentVault (BSrE / Sandbox / Internal)
        $vaultInfo = null;
        $providerUsed = $esignMode;
        if ($esignService !== null && $pdfRenderer !== null) {
            try {
                // Untuk multi-sign BSrE berantai: pakai active signed.pdf sebelumnya jika sudah bertipe BSrE agar signature sebelumnya tidak putus
                $existingVault = \Systems\Lib\SignedDocumentVault::getActiveDocument($pdo, $cfg['route_cetak'], $pkVal);
                $pdfBytes = '';
                if ($existingVault && in_array($existingVault['provider'], ['bsre', 'bsre_sandbox'], true) && in_array($esignMode, ['bsre', 'bsre_sandbox'], true)) {
                    $existingBytes = \Systems\Lib\SignedDocumentVault::getActivePdfBytes($pdo, $cfg['route_cetak'], $pkVal);
                    if (is_string($existingBytes) && substr($existingBytes, 0, 4) === '%PDF') {
                        $pdfBytes = $existingBytes;
                    }
                }
                if ($pdfBytes === '') {
                    $pdfBytes = (string)$pdfRenderer($cfg['route_cetak'], $resolvedNoRawat, $pkVal);
                }

                if ($pdfBytes !== '' && substr($pdfBytes, 0, 4) === '%PDF') {
                    $signRes = $esignService->signPdf($pdfBytes, $user, $passphrase, [
                        'doc_type' => $cfg['route_cetak'],
                        'doc_id' => $pkVal,
                        'no_rawat' => $resolvedNoRawat,
                        'tag_koordinat' => '[TTE_' . strtoupper($slotKey) . ']',
                    ]);
                    $vaultInfo = $signRes['vault'] ?? null;
                    $providerUsed = (string)($signRes['provider'] ?? $esignMode);
                }
            } catch (\Throwable $e) {
                // Rollback pencatatan hash & esignature jika verifikasi/penandatanganan BSrE gagal
                try {
                    if ($insertedEsigId > 0) {
                        $del = $pdo->prepare("DELETE FROM mlite_esignatures WHERE id = ?");
                        $del->execute([$insertedEsigId]);
                    }
                    if (!empty($slot['db_col'])) {
                        $col = $slot['db_col'];
                        $rev = $pdo->prepare("UPDATE `{$table}` SET `{$col}` = ? WHERE `{$pkCol}` = ?");
                        $rev->execute([$prevColVal, $pkVal]);
                    } elseif (!empty($slot['json_key'])) {
                        $rev = $pdo->prepare("UPDATE `{$table}` SET `form_data` = ? WHERE `{$pkCol}` = ?");
                        $rev->execute([$prevFormData, $pkVal]);
                    }
                } catch (\Throwable $re) {
                }
                throw $e;
            }
        }

        $qrPayload = \Systems\Lib\TteQrHelper::buildMetadataPayload([
            'ref_type' => $refType,
            'ref_id' => $refId,
            'signer_role' => $signerRole,
            'signer_id' => $signerId,
            'signer_name' => $signerName,
            'signature_hash' => $hash,
            'signed_at' => $signedAt,
        ], $instansi);

        return [
            'status' => 'success',
            'provider' => $providerUsed,
            'vault' => $vaultInfo,
            'hash' => $hash,
            'signer_name' => $signerName,
            'signer_role' => $signerRole,
            'signed_at' => $signedAt,
            'qr_payload' => $qrPayload,
            'qr_data_uri' => \Systems\Lib\TteQrHelper::buildQrDataUri($qrPayload, 4, 4),
            'message' => 'TTE berhasil dibubuhkan ke dokumen (' . strtoupper($providerUsed) . ').',
        ];
    }

    /**
     * Simpan tanda tangan goresan Pasien / Wali (PNG base64) dari halaman output *cetak.
     */
    public static function saveCanvasSlot(
        \PDO $pdo,
        string $templateFile,
        string $slotKey,
        string $recordId,
        string $noRawat,
        string $dataUrl
    ): array {
        $cfg = self::getConfigByTemplate($templateFile);
        if (!$cfg || !isset($cfg['slots'][$slotKey]) || $cfg['slots'][$slotKey]['kind'] !== 'canvas') {
            throw new \InvalidArgumentException('Slot tanda tangan pasien tidak dikenali.');
        }
        $dataUrl = trim($dataUrl);
        if (!preg_match('/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/', $dataUrl) || strlen($dataUrl) > 1500000) {
            throw new \InvalidArgumentException('Format gambar tanda tangan tidak valid atau terlalu besar.');
        }

        $row = self::findTargetRow($pdo, $cfg, $recordId, $noRawat);
        if (!$row) {
            throw new \RuntimeException('Data formulir belum tersimpan di database. Simpan formulir terlebih dahulu sebelum menandatangani.');
        }

        $slot = $cfg['slots'][$slotKey];
        $table = $cfg['table'];
        $pkCol = $cfg['pk_col'];
        $pkVal = (string)($row[$pkCol] ?? '');
        if ($pkVal === '') {
            throw new \RuntimeException('Identitas baris formulir tidak valid.');
        }

        if (!empty($slot['db_col'])) {
            $col = $slot['db_col'];
            $upd = $pdo->prepare("UPDATE `{$table}` SET `{$col}` = ? WHERE `{$pkCol}` = ?");
            $upd->execute([$dataUrl, $pkVal]);
        } elseif (!empty($slot['json_key'])) {
            $fd = [];
            if (!empty($row['form_data']) && is_string($row['form_data'])) {
                $dec = json_decode($row['form_data'], true);
                if (is_array($dec)) {
                    $fd = $dec;
                }
            }
            $fd[$slot['json_key']] = $dataUrl;
            $upd = $pdo->prepare("UPDATE `{$table}` SET `form_data` = ? WHERE `{$pkCol}` = ?");
            $upd->execute([json_encode($fd, JSON_UNESCAPED_UNICODE), $pkVal]);
        }

        return [
            'status' => 'success',
            'message' => 'Tanda tangan pasien/wali berhasil disimpan ke dokumen.',
        ];
    }

    /**
     * Bangun UI panel tanda tangan floating + modal Passphrase TTE + Canvas Fullscreen Pasien
     * (vanilla JS tanpa ketergantungan jQuery/Bootstrap, otomatis hilang saat window.print() / mPDF).
     */
    public static function buildOverlayHtml(
        string $templateFile,
        array $cfg,
        array $eval,
        string $tteEndpoint,
        string $canvasEndpoint,
        string $reloadUrl,
        string $currentUserName,
        string $patientName,
        string $patientRm,
        array $esignMeta = []
    ): string {
        $payload = [
            'template' => $templateFile,
            'doc_title' => $cfg['doc_title'],
            'record_id' => $eval['record_id'],
            'no_rawat' => $eval['no_rawat'],
            'has_saved_row' => $eval['has_saved_row'],
            'slots' => $eval['slots'],
            'tte_url' => $tteEndpoint,
            'canvas_url' => $canvasEndpoint,
            'reload_url' => $reloadUrl,
            'user_name' => $currentUserName,
            'patient_name' => $patientName !== '' ? $patientName : 'Pasien RSGM',
            'patient_rm' => $patientRm !== '' ? $patientRm : '-',
            'esign_mode' => (string)($esignMeta['mode'] ?? 'internal'),
            'esign_mode_label' => (string)($esignMeta['mode_label'] ?? 'TTE Internal RS'),
            'vault_doc' => $esignMeta['vault_doc'] ?? null,
        ];
        $jsonCfg = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);

        return <<<HTML
<style id="rsgm-cetak-sign-css">
.rsgm-cetak-sign-bar {
  position: sticky;
  top: 0;
  z-index: 9990;
  max-width: 210mm;
  margin: 0 auto 10px auto;
  background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
  color: #f8fafc;
  border-radius: 0 0 12px 12px;
  padding: 10px 14px;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.22);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  box-sizing: border-box;
}
.rsgm-csb-left { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.rsgm-csb-title { font-size: 12px; font-weight: 800; letter-spacing: 0.2px; color: #e2e8f0; }
.rsgm-csb-sub { font-size: 11px; color: #94a3b8; }
.rsgm-csb-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.rsgm-csb-btn {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 6px 11px; border-radius: 7px; border: 1px solid transparent;
  font-size: 11.5px; font-weight: 700; cursor: pointer;
  transition: all 0.15s ease; line-height: 1.2; font-family: inherit;
}
.rsgm-csb-btn-tte { background: #2563eb; color: #fff; border-color: #3b82f6; }
.rsgm-csb-btn-tte:hover { background: #1d4ed8; }
.rsgm-csb-btn-canvas { background: #0d9488; color: #fff; border-color: #14b8a6; }
.rsgm-csb-btn-canvas:hover { background: #0f766e; }
.rsgm-csb-btn-signed { background: #ecfdf5; color: #047857; border-color: #6ee7b7; }
.rsgm-csb-btn-signed:hover { background: #d1fae5; }
.rsgm-csb-warn {
  background: rgba(245, 158, 11, 0.16); color: #fde68a; border: 1px solid rgba(251, 191, 36, 0.35);
  border-radius: 7px; padding: 5px 10px; font-size: 11px; font-weight: 600;
}
.rsgm-cetak-overlay {
  position: fixed; inset: 0; z-index: 100500;
  background: rgba(15, 23, 42, 0.68);
  display: none; align-items: center; justify-content: center;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
}
.rsgm-cetak-overlay.is-open { display: flex; }
.rsgm-cetak-dialog {
  background: #ffffff; color: #0f172a; width: 410px; max-width: 92vw;
  border-radius: 14px; overflow: hidden; box-shadow: 0 24px 48px rgba(0, 0, 0, 0.32);
}
.rsgm-cetak-dialog-head {
  background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
  color: #fff; padding: 14px 18px; display: flex; align-items: center; justify-content: space-between;
}
.rsgm-cetak-dialog-body { padding: 18px; }
.rsgm-cetak-input {
  width: 100%; box-sizing: border-box; padding: 10px 12px; font-size: 15px;
  border: 2px solid #cbd5e1; border-radius: 8px; outline: none; text-align: center; letter-spacing: 2px;
}
.rsgm-cetak-input:focus { border-color: #2563eb; }
.rsgm-cetak-err {
  display: none; margin-top: 8px; padding: 8px 10px; border-radius: 7px;
  background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 12px; font-weight: 600;
}
.rsgm-cetak-dialog-foot {
  padding: 12px 18px; background: #f8fafc; border-top: 1px solid #e2e8f0;
  display: flex; justify-content: flex-end; gap: 8px;
}
.rsgm-canvas-full {
  position: fixed; inset: 0; z-index: 100600; background: #fff;
  display: none; flex-direction: column;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
}
.rsgm-canvas-full.is-open { display: flex; }
@media print {
  .rsgm-cetak-sign-bar, .rsgm-cetak-overlay, .rsgm-canvas-full { display: none !important; }
}
</style>
<script id="rsgm-cetak-sign-data" type="application/json">{$jsonCfg}</script>
<script id="rsgm-cetak-sign-js">
(function() {
  var cfgEl = document.getElementById('rsgm-cetak-sign-data');
  if (!cfgEl) return;
  var cfg;
  try { cfg = JSON.parse(cfgEl.textContent || '{}'); } catch (e) { return; }
  if (!cfg || !cfg.slots || !cfg.slots.length) return;

  // 1. Bangun bar aksi tanda tangan di atas halaman cetak A4
  var bar = document.createElement('div');
  bar.className = 'rsgm-cetak-sign-bar no-print';

  var left = document.createElement('div');
  left.className = 'rsgm-csb-left';
  var titleSpan = document.createElement('span');
  titleSpan.className = 'rsgm-csb-title';
  titleSpan.textContent = 'Pengesahan & Tanda Tangan Dokumen';
  left.appendChild(titleSpan);
  var subSpan = document.createElement('span');
  subSpan.className = 'rsgm-csb-sub';
  subSpan.textContent = '• ' + (cfg.doc_title || 'Form RME') + ' • Mode: ' + (cfg.esign_mode_label || 'TTE Internal RS');
  left.appendChild(subSpan);
  bar.appendChild(left);

  var actions = document.createElement('div');
  actions.className = 'rsgm-csb-actions';

  if (cfg.vault_doc && cfg.vault_doc.download_url) {
    var vLink = document.createElement('a');
    vLink.href = cfg.vault_doc.download_url;
    vLink.target = '_blank';
    vLink.className = 'rsgm-csb-btn';
    vLink.style.cssText = 'background:#16a34a;color:#fff;border-color:#22c55e;text-decoration:none;';
    vLink.textContent = '📄 Unduh PDF Tersertifikasi (v' + (cfg.vault_doc.version || 1) + ')';
    actions.appendChild(vLink);
  }

  if (!cfg.has_saved_row) {
    var warn = document.createElement('div');
    warn.className = 'rsgm-csb-warn';
    warn.textContent = 'Simpan formulir terlebih dahulu agar tanda tangan dapat disimpan permanen.';
    actions.appendChild(warn);
  } else {
    cfg.slots.forEach(function(slot) {
      var btn = document.createElement('button');
      btn.type = 'button';
      if (slot.is_signed) {
        btn.className = 'rsgm-csb-btn rsgm-csb-btn-signed';
        btn.textContent = '✓ ' + slot.label + (slot.signer_info ? ' (' + slot.signer_info.substring(0, 20) + ')' : ' (Sudah TTD)');
        btn.title = 'Klik untuk tanda tangan ulang / perbarui';
      } else {
        btn.className = 'rsgm-csb-btn ' + (slot.kind === 'tte' ? 'rsgm-csb-btn-tte' : 'rsgm-csb-btn-canvas');
        btn.textContent = (slot.kind === 'tte' ? '🔒 ' : '✍ ') + slot.label;
      }
      btn.addEventListener('click', function() {
        if (slot.kind === 'tte') {
          openTteModal(slot);
        } else {
          openCanvasModal(slot);
        }
      });
      actions.appendChild(btn);
    });
  }
  bar.appendChild(actions);

  if (document.body.firstChild) {
    document.body.insertBefore(bar, document.body.firstChild);
  } else {
    document.body.appendChild(bar);
  }

  // 2. Modal Passphrase TTE Petugas
  var tteOverlay = document.createElement('div');
  tteOverlay.className = 'rsgm-cetak-overlay';
  var tteDialog = document.createElement('div');
  tteDialog.className = 'rsgm-cetak-dialog';

  var tteHead = document.createElement('div');
  tteHead.className = 'rsgm-cetak-dialog-head';
  var tteHeadTitle = document.createElement('div');
  tteHeadTitle.style.fontWeight = '800';
  tteHeadTitle.style.fontSize = '14px';
  tteHeadTitle.textContent = 'Verifikasi Tanda Tangan Elektronik (TTE)';
  var tteCloseX = document.createElement('button');
  tteCloseX.type = 'button';
  tteCloseX.textContent = '×';
  tteCloseX.style.cssText = 'background:none;border:none;color:#fff;font-size:20px;cursor:pointer;line-height:1;';
  tteHead.appendChild(tteHeadTitle);
  tteHead.appendChild(tteCloseX);

  var tteBody = document.createElement('div');
  tteBody.className = 'rsgm-cetak-dialog-body';
  var tteInfo = document.createElement('div');
  tteInfo.style.cssText = 'font-size:12.5px;color:#334155;margin-bottom:12px;line-height:1.5;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;';
  var tteInput = document.createElement('input');
  tteInput.type = 'password';
  tteInput.className = 'rsgm-cetak-input';
  tteInput.placeholder = 'Masukkan Kata Sandi Akun MLITE';
  tteInput.autocomplete = 'current-password';
  var tteErr = document.createElement('div');
  tteErr.className = 'rsgm-cetak-err';
  tteBody.appendChild(tteInfo);
  tteBody.appendChild(tteInput);
  tteBody.appendChild(tteErr);

  var tteFoot = document.createElement('div');
  tteFoot.className = 'rsgm-cetak-dialog-foot';
  var tteCancelBtn = document.createElement('button');
  tteCancelBtn.type = 'button';
  tteCancelBtn.className = 'rsgm-csb-btn';
  tteCancelBtn.style.cssText = 'background:#e2e8f0;color:#334155;';
  tteCancelBtn.textContent = 'Batal';
  var tteSubmitBtn = document.createElement('button');
  tteSubmitBtn.type = 'button';
  tteSubmitBtn.className = 'rsgm-csb-btn rsgm-csb-btn-tte';
  tteSubmitBtn.textContent = 'Verifikasi & Bubuhkan TTE';
  tteFoot.appendChild(tteCancelBtn);
  tteFoot.appendChild(tteSubmitBtn);

  tteDialog.appendChild(tteHead);
  tteDialog.appendChild(tteBody);
  tteDialog.appendChild(tteFoot);
  tteOverlay.appendChild(tteDialog);
  document.body.appendChild(tteOverlay);

  var activeTteSlot = null;
  var tteBusy = false;

  function openTteModal(slot) {
    activeTteSlot = slot;
    tteErr.style.display = 'none';
    tteInput.value = '';
    tteInput.placeholder = (cfg.esign_mode === 'bsre') ? 'Masukkan Passphrase BSrE Anda' : 'Masukkan Kata Sandi Akun MLITE';
    tteInfo.textContent = '';
    var p1 = document.createElement('div');
    p1.textContent = 'Slot: ' + slot.label + (slot.signer_role ? ' (' + slot.signer_role + ')' : '');
    p1.style.fontWeight = '700';
    var p2 = document.createElement('div');
    p2.textContent = 'Penandatangan: ' + (cfg.user_name || 'Petugas RS') + ' • Mode: ' + (cfg.esign_mode_label || 'TTE Internal RS');
    var p3 = document.createElement('div');
    p3.textContent = (cfg.esign_mode === 'bsre')
      ? 'Masukkan Passphrase BSrE Anda (tidak disimpan di server). PDF akan ditandatangani tersertifikasi PAdES & diarsipkan permanen.'
      : 'Pastikan isi pratinjau dokumen A4 di belakang sudah benar sebelum membubuhkan TTE.';
    p3.style.cssText = 'color:#b91c1c;margin-top:4px;font-size:11.5px;font-weight:600;';
    tteInfo.appendChild(p1);
    tteInfo.appendChild(p2);
    tteInfo.appendChild(p3);
    tteOverlay.classList.add('is-open');
    setTimeout(function() { tteInput.focus(); }, 60);
  }

  function closeTteModal() {
    if (tteBusy) return;
    tteOverlay.classList.remove('is-open');
  }

  tteCloseX.addEventListener('click', closeTteModal);
  tteCancelBtn.addEventListener('click', closeTteModal);
  tteInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); submitTte(); }
  });
  tteSubmitBtn.addEventListener('click', submitTte);

  function submitTte() {
    if (tteBusy || !activeTteSlot) return;
    var pwd = (tteInput.value || '').trim();
    if (!pwd) {
      tteErr.textContent = 'Kata sandi akun wajib diisi.';
      tteErr.style.display = 'block';
      tteInput.focus();
      return;
    }
    tteBusy = true;
    tteErr.style.display = 'none';
    tteSubmitBtn.disabled = true;
    tteSubmitBtn.textContent = 'Memverifikasi...';

    var fd = new FormData();
    fd.append('template_key', cfg.template);
    fd.append('slot_key', activeTteSlot.slot_key);
    fd.append('record_id', cfg.record_id || '');
    fd.append('no_rawat', cfg.no_rawat || '');
    fd.append('passphrase', pwd);

    fetch(cfg.tte_url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        tteBusy = false;
        tteSubmitBtn.disabled = false;
        tteSubmitBtn.textContent = 'Verifikasi & Bubuhkan TTE';
        if (res && res.status === 'success') {
          if (cfg.reload_url) { window.location.href = cfg.reload_url; } else { window.location.reload(); }
        } else {
          tteErr.textContent = (res && res.message) ? res.message : 'Verifikasi TTE gagal.';
          tteErr.style.display = 'block';
          tteInput.focus();
          tteInput.select();
        }
      })
      .catch(function() {
        tteBusy = false;
        tteSubmitBtn.disabled = false;
        tteSubmitBtn.textContent = 'Verifikasi & Bubuhkan TTE';
        tteErr.textContent = 'Terjadi gangguan koneksi saat menyimpan TTE.';
        tteErr.style.display = 'block';
      });
  }

  // 3. Fullscreen Tablet Canvas untuk TTD Pasien / Wali
  var cvWrap = document.createElement('div');
  cvWrap.className = 'rsgm-canvas-full';

  var cvHead = document.createElement('div');
  cvHead.style.cssText = 'background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);color:#fff;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;border-bottom:2px solid #14b8a6;flex-shrink:0;';
  var cvHeadL = document.createElement('div');
  var cvTitle = document.createElement('div');
  cvTitle.style.cssText = 'font-size:15px;font-weight:800;';
  var cvSub = document.createElement('div');
  cvSub.style.cssText = 'font-size:12px;color:#cbd5e1;margin-top:2px;';
  cvHeadL.appendChild(cvTitle);
  cvHeadL.appendChild(cvSub);
  var cvCancelTop = document.createElement('button');
  cvCancelTop.type = 'button';
  cvCancelTop.className = 'rsgm-csb-btn';
  cvCancelTop.style.cssText = 'background:rgba(255,255,255,0.16);color:#fff;border-color:rgba(255,255,255,0.28);padding:8px 14px;';
  cvCancelTop.textContent = '× Batal';
  cvHead.appendChild(cvHeadL);
  cvHead.appendChild(cvCancelTop);

  var cvBody = document.createElement('div');
  cvBody.style.cssText = 'flex:1;padding:16px 20px;background:#f8fafc;display:flex;flex-direction:column;min-height:0;';
  var cvBox = document.createElement('div');
  cvBox.style.cssText = 'flex:1;background:#fff;border:2px dashed #94a3b8;border-radius:12px;position:relative;overflow:hidden;display:flex;';
  var canvas = document.createElement('canvas');
  canvas.style.cssText = 'width:100%;height:100%;touch-action:none;cursor:crosshair;display:block;';
  var cvGuide = document.createElement('div');
  cvGuide.style.cssText = 'position:absolute;bottom:28px;left:10%;right:10%;pointer-events:none;text-align:center;border-bottom:1px dashed #cbd5e1;padding-bottom:6px;font-size:12px;color:#94a3b8;font-weight:600;';
  cvGuide.textContent = '( Silakan Bubuhkan Tanda Tangan Menggunakan Jari / Stylus / Mouse )';
  cvBox.appendChild(canvas);
  cvBox.appendChild(cvGuide);
  cvBody.appendChild(cvBox);

  var cvErr = document.createElement('div');
  cvErr.className = 'rsgm-cetak-err';
  cvErr.style.margin = '0 20px 8px 20px';

  var cvFoot = document.createElement('div');
  cvFoot.style.cssText = 'background:#fff;border-top:1px solid #e2e8f0;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;';
  var cvClearBtn = document.createElement('button');
  cvClearBtn.type = 'button';
  cvClearBtn.className = 'rsgm-csb-btn';
  cvClearBtn.style.cssText = 'background:#f1f5f9;color:#334155;border-color:#cbd5e1;padding:10px 18px;font-size:13px;';
  cvClearBtn.textContent = 'Hapus & Ulangi';
  var cvSaveBtn = document.createElement('button');
  cvSaveBtn.type = 'button';
  cvSaveBtn.className = 'rsgm-csb-btn rsgm-csb-btn-canvas';
  cvSaveBtn.style.cssText = 'padding:10px 26px;font-size:13.5px;background:#16a34a;border-color:#15803d;';
  cvSaveBtn.textContent = '✓ Simpan Tanda Tangan';
  cvFoot.appendChild(cvClearBtn);
  cvFoot.appendChild(cvSaveBtn);

  cvWrap.appendChild(cvHead);
  cvWrap.appendChild(cvBody);
  cvWrap.appendChild(cvErr);
  cvWrap.appendChild(cvFoot);
  document.body.appendChild(cvWrap);

  var activeCanvasSlot = null;
  var hasStroke = false;
  var isDrawing = false;
  var lastPt = { x: 0, y: 0 };
  var ctx = null;

  function setupCanvas() {
    var rect = canvas.getBoundingClientRect();
    var ratio = Math.max(window.devicePixelRatio || 1, 1);
    var w = rect.width || (window.innerWidth - 44);
    var h = rect.height || (window.innerHeight - 170);
    canvas.width = Math.floor(w * ratio);
    canvas.height = Math.floor(h * ratio);
    ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.strokeStyle = '#0f172a';
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    hasStroke = false;
  }

  function getPt(e) {
    var rect = canvas.getBoundingClientRect();
    var src = (e.touches && e.touches.length) ? e.touches[0] : e;
    return { x: src.clientX - rect.left, y: src.clientY - rect.top };
  }

  function startDraw(e) {
    e.preventDefault();
    isDrawing = true;
    lastPt = getPt(e);
    if (ctx) {
      ctx.beginPath();
      ctx.moveTo(lastPt.x, lastPt.y);
      ctx.lineTo(lastPt.x + 0.1, lastPt.y + 0.1);
      ctx.stroke();
      hasStroke = true;
    }
  }
  function moveDraw(e) {
    if (!isDrawing || !ctx) return;
    e.preventDefault();
    var pt = getPt(e);
    ctx.beginPath();
    ctx.moveTo(lastPt.x, lastPt.y);
    ctx.lineTo(pt.x, pt.y);
    ctx.stroke();
    lastPt = pt;
    hasStroke = true;
  }
  function endDraw() { isDrawing = false; }

  canvas.addEventListener('mousedown', startDraw);
  canvas.addEventListener('mousemove', moveDraw);
  window.addEventListener('mouseup', endDraw);
  canvas.addEventListener('touchstart', startDraw, { passive: false });
  canvas.addEventListener('touchmove', moveDraw, { passive: false });
  window.addEventListener('touchend', endDraw);

  function openCanvasModal(slot) {
    activeCanvasSlot = slot;
    cvErr.style.display = 'none';
    cvTitle.textContent = slot.label + ' — ' + (cfg.doc_title || 'Form RME');
    cvSub.textContent = 'Pasien: ' + (cfg.patient_name || '-') + ' (No. RM: ' + (cfg.patient_rm || '-') + ')';
    cvWrap.classList.add('is-open');
    setTimeout(setupCanvas, 50);
  }

  cvCancelTop.addEventListener('click', function() { cvWrap.classList.remove('is-open'); });
  cvClearBtn.addEventListener('click', function() {
    if (ctx) {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      hasStroke = false;
    }
  });
  cvSaveBtn.addEventListener('click', function() {
    if (!activeCanvasSlot) return;
    if (!hasStroke) {
      cvErr.textContent = 'Silakan bubuhkan tanda tangan terlebih dahulu di area canvas.';
      cvErr.style.display = 'block';
      return;
    }
    cvSaveBtn.disabled = true;
    cvSaveBtn.textContent = 'Menyimpan...';
    cvErr.style.display = 'none';

    var fd = new FormData();
    fd.append('template_key', cfg.template);
    fd.append('slot_key', activeCanvasSlot.slot_key);
    fd.append('record_id', cfg.record_id || '');
    fd.append('no_rawat', cfg.no_rawat || '');
    fd.append('signature_data', canvas.toDataURL('image/png'));

    fetch(cfg.canvas_url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        cvSaveBtn.disabled = false;
        cvSaveBtn.textContent = '✓ Simpan Tanda Tangan';
        if (res && res.status === 'success') {
          if (cfg.reload_url) { window.location.href = cfg.reload_url; } else { window.location.reload(); }
        } else {
          cvErr.textContent = (res && res.message) ? res.message : 'Gagal menyimpan tanda tangan.';
          cvErr.style.display = 'block';
        }
      })
      .catch(function() {
        cvSaveBtn.disabled = false;
        cvSaveBtn.textContent = '✓ Simpan Tanda Tangan';
        cvErr.textContent = 'Terjadi gangguan koneksi saat menyimpan tanda tangan.';
        cvErr.style.display = 'block';
      });
  });
})();
</script>
HTML;
    }
}
