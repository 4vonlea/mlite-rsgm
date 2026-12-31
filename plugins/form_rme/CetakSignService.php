<?php

namespace Plugins\Form_Rme;

/**
 * Layanan terpusat untuk Tanda Tangan Elektronik (TTE Petugas) dan Tanda Tangan Pasien/Wali (Canvas Tablet)
 * langsung dari halaman output pratinjau cetak A4 (*cetak) pada seluruh 92 formulir modul Form RME.
 */
class CetakSignService
{
    /**
     * Peta whitelist slot tanda tangan untuk seluruh 92 template cetak Form RME.
     * Setiap entri hanya mengizinkan tabel, PK, kolom, json_key, dan ref_type yang terdaftar di sini.
     * Entri dengan 'auto_stamp' => true otomatis menyisipkan blok Pengesahan Elektronik (QR TTE / TTD Canvas)
     * pada hasil cetak A4 dan PDF mPDF saat minimal 1 slot telah ditandatangani.
     */
    public static function getSlotRegistry(): array
    {
        return [
            // =====================================================================
            // 20 FORMULIR INTI (NATIVE QR / CANVAS DI TEMPLATE CETAK)
            // =====================================================================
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
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Gigi', 'ref_type' => 'bmi3_dokter', 'signer_role' => 'Dokter Gigi'],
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
                'auto_stamp' => false,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Operator', 'ref_type' => 'penandaan_dokter', 'signer_role' => 'Dokter Operator'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Keluarga', 'ref_type' => 'canvas_penandaan_pasien', 'signer_role' => 'Pasien / Keluarga'],
                    'saksi' => ['kind' => 'tte', 'label' => 'TTE Saksi (Pegawai RSGM)', 'ref_type' => 'penandaan_saksi', 'signer_role' => 'Saksi RSGM'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi (Pihak Pasien)', 'ref_type' => 'canvas_penandaan_saksi', 'signer_role' => 'Saksi Keluarga'],
                ],
            ],
            'edukasipasienter/cetak.html' => [
                'route_cetak' => 'edukasipasientercetak',
                'doc_title' => 'Edukasi Pasien Terintegrasi',
                'table' => 'rm_edukasi_pasien_terintegrasi',
                'pk_col' => 'id',
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat / Edukator', 'ref_type' => 'edukasi_pengkaji', 'signer_role' => 'Perawat Edukator', 'db_col' => 'ttd_perawat'],
                ],
            ],

            // =====================================================================
            // 8 FORMULIR BARU (NATIVE QR / CANVAS DI TEMPLATE CETAK)
            // =====================================================================
            'lampiran_penjelasan_perkiraan_biaya/cetak.html' => [
                'route_cetak' => 'penjelasanbiayacetak',
                'doc_title' => 'Penjelasan Perkiraan Biaya & Pembiayaan Ranap',
                'table' => 'rm_lampiran_penjelasan_perkiraan_biaya',
                'pk_col' => 'id',
                'slots' => [
                    'admisi' => ['kind' => 'tte', 'label' => 'TTE Petugas Admisi', 'ref_type' => 'penjelasan_biaya_admisi', 'signer_role' => 'Petugas Admisi', 'db_col' => 'ttd_petugas_admisi'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Keluarga', 'db_col' => 'ttd_pasien_keluarga'],
                ],
            ],
            'icu_kriteria_masuk/cetak.html' => [
                'route_cetak' => 'icumasukcetak',
                'doc_title' => 'Penilaian Kriteria Masuk Ruang ICU',
                'table' => 'rm_icu_kriteria_masuk',
                'pk_col' => 'id',
                'slots' => [
                    'penilai' => ['kind' => 'tte', 'label' => 'TTE Dokter Penilai', 'ref_type' => 'icu_masuk_penilai', 'signer_role' => 'Dokter Penilai ICU', 'db_col' => 'ttd_dokter_penilai'],
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP ICU', 'ref_type' => 'icu_masuk_dpjp', 'signer_role' => 'DPJP ICU', 'db_col' => 'ttd_dpjp_icu'],
                ],
            ],
            'icu_kriteria_keluar/cetak.html' => [
                'route_cetak' => 'icukeluarcetak',
                'doc_title' => 'Penilaian Kriteria Keluar ICU / Transfer',
                'table' => 'rm_icu_kriteria_keluar',
                'pk_col' => 'id',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP ICU', 'ref_type' => 'icu_keluar_dpjp', 'signer_role' => 'DPJP ICU', 'db_col' => 'ttd_dpjp_keluar'],
                    'penerima' => ['kind' => 'tte', 'label' => 'TTE Petugas Penerima', 'ref_type' => 'icu_keluar_penerima', 'signer_role' => 'Petugas Penerima', 'db_col' => 'ttd_petugas_penerima'],
                ],
            ],
            'kriteria_masuk_isolasi/cetak.html' => [
                'route_cetak' => 'isolasimasukcetak',
                'doc_title' => 'Kriteria Masuk Ruang Isolasi',
                'table' => 'rm_kriteria_masuk_isolasi',
                'pk_col' => 'id',
                'slots' => [
                    'penilai' => ['kind' => 'tte', 'label' => 'TTE Dokter Penilai', 'ref_type' => 'isolasi_masuk_penilai', 'signer_role' => 'Dokter Penilai', 'db_col' => 'ttd_dokter_penilai'],
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP', 'ref_type' => 'isolasi_masuk_dpjp', 'signer_role' => 'DPJP', 'db_col' => 'ttd_dpjp'],
                ],
            ],
            'kriteria_keluar_isolasi/cetak.html' => [
                'route_cetak' => 'isolasikeluarcetak',
                'doc_title' => 'Kriteria Keluar Ruang Isolasi',
                'table' => 'rm_kriteria_keluar_isolasi',
                'pk_col' => 'id',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP', 'ref_type' => 'isolasi_keluar_dpjp', 'signer_role' => 'DPJP', 'db_col' => 'ttd_dpjp'],
                    'penerima' => ['kind' => 'tte', 'label' => 'TTE Petugas Penerima', 'ref_type' => 'isolasi_keluar_penerima', 'signer_role' => 'Petugas Penerima', 'db_col' => 'ttd_petugas_penerima'],
                ],
            ],
            'ri05b_intervensi_nyeri/cetak.html' => [
                'route_cetak' => 'ri05bcetak',
                'doc_title' => 'RM.RI 05B - Lembar Intervensi Pengkajian Nyeri',
                'table' => 'rm_ri05b_intervensi_nyeri',
                'pk_col' => 'id',
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat', 'ref_type' => 'ri05b_perawat', 'signer_role' => 'Perawat', 'db_col' => 'ttd_perawat'],
                ],
            ],
            'form_dpjp_pelayanan/cetak.html' => [
                'route_cetak' => 'formdpjpcetak',
                'doc_title' => 'Formulir Penetapan DPJP Pelayanan',
                'table' => 'rm_form_dpjp_pelayanan',
                'pk_col' => 'id',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP Utama', 'ref_type' => 'form_dpjp_utama', 'signer_role' => 'DPJP Utama', 'db_col' => 'ttd_dpjp'],
                    'peralihan_utama' => ['kind' => 'tte', 'label' => 'TTE Peralihan (DPJP Lama)', 'ref_type' => 'form_dpjp_peralihan_utama', 'signer_role' => 'DPJP Utama (Peralihan)', 'db_col' => 'ttd_peralihan_utama'],
                    'peralihan_baru' => ['kind' => 'tte', 'label' => 'TTE Peralihan (DPJP Baru)', 'ref_type' => 'form_dpjp_peralihan_baru', 'signer_role' => 'DPJP Peralihan Baru', 'db_col' => 'ttd_peralihan_baru'],
                ],
            ],
            'lembar_observasi_icu/cetak.html' => [
                'route_cetak' => 'observasiicucetak',
                'doc_title' => 'Lembar Observasi ICU',
                'table' => 'rm_lembar_observasi_icu',
                'pk_col' => 'id',
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Perawat ICU', 'ref_type' => 'observasi_icu_petugas', 'signer_role' => 'Perawat ICU', 'db_col' => 'ttd_petugas'],
                ],
            ],

            // =====================================================================
            // 3 FORMULIR MULTI-BARIS / RIWAYAT (RJ07, RINGKASAN KLINIK, CPPT)
            // =====================================================================
            'rj07/rj07_cetak.html' => [
                'route_cetak' => 'rj07cetak',
                'doc_title' => 'RM.RJ 07 - Asesmen Ulang Nyeri',
                'table' => 'rm_rj07_asesmen_ulang_nyeri',
                'pk_col' => 'id',
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Pengkaji', 'ref_type' => 'rj07_petugas', 'signer_role' => 'Petugas Pengkaji Nyeri', 'json_key' => 'tte_petugas'],
                ],
            ],
            'ringkasan_riwayat_klinik/cetak.html' => [
                'route_cetak' => 'ringkasanriwayatklinikcetak',
                'doc_title' => 'Ringkasan Riwayat Klinik',
                'table' => 'rm_ringkasan_riwayat_klinik',
                'pk_col' => 'id',
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'ringkasan_klinik', 'signer_role' => 'DPJP'],
                ],
            ],
            'cppt/cetak.html' => [
                'route_cetak' => 'cpptcetak',
                'doc_title' => 'Catatan Perkembangan Pasien Terintegrasi (CPPT)',
                'table' => 'reg_periksa',
                'pk_col' => 'no_rawat',
                'auto_stamp' => true,
                'slots' => [
                    'verifikasi_dpjp' => ['kind' => 'tte', 'label' => 'TTE Verifikasi DPJP', 'ref_type' => 'cppt_verifikasi_dpjp', 'signer_role' => 'DPJP Verifikasi CPPT'],
                ],
            ],

            // =====================================================================
            // KELOMPOK ANESTESI (ANS1, ANS2, ANS3, ANS4, ANS6, ANS7)
            // =====================================================================
            'ans1/cetak.html' => [
                'route_cetak' => 'ans1cetak',
                'doc_title' => 'RM.ANS 1 - Pemberian Informasi Tindakan Pembiusan',
                'table' => 'rm_ans1_tindakan_pembiusan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'pemberi' => ['kind' => 'tte', 'label' => 'TTE Dokter Pemberi Info', 'ref_type' => 'ans1_pemberi', 'signer_role' => 'Dokter Anestesi Pemberi Informasi'],
                    'penerima' => ['kind' => 'canvas', 'label' => 'TTD Penerima Informasi', 'ref_type' => 'canvas_ans1_penerima', 'signer_role' => 'Penerima Informasi'],
                ],
            ],
            'ans2/cetak.html' => [
                'route_cetak' => 'ans2cetak',
                'doc_title' => 'RM.ANS 2 - Persetujuan / Penolakan Pembiusan',
                'table' => 'rm_ans2_persetujuan_pembiusan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'saksi_rs' => ['kind' => 'tte', 'label' => 'TTE Saksi Pihak RS', 'ref_type' => 'ans2_saksi_rs', 'signer_role' => 'Saksi Pihak RS'],
                    'menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan', 'ref_type' => 'canvas_ans2_menyatakan', 'signer_role' => 'Yang Menyatakan'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi Pasien', 'ref_type' => 'canvas_ans2_saksi', 'signer_role' => 'Saksi Pihak Pasien'],
                ],
            ],
            'ans3/cetak.html' => [
                'route_cetak' => 'ans3cetak',
                'doc_title' => 'RM.ANS 3 - Asesmen Prasedasi & Praanestesi',
                'table' => 'rm_ans3_assesmen_prasedasi_anestesi',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Anestesi', 'ref_type' => 'ans3_dokter', 'signer_role' => 'Dokter Anestesi'],
                ],
            ],
            'ans4/cetak.html' => [
                'route_cetak' => 'ans4cetak',
                'doc_title' => 'RM.ANS 4 - Rencana Anestesi',
                'table' => 'rm_ans4_rencana_anestesi',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Anestesi', 'ref_type' => 'ans4_dokter', 'signer_role' => 'Dokter Anestesi'],
                    'penata' => ['kind' => 'tte', 'label' => 'TTE Penata Anestesi', 'ref_type' => 'ans4_penata', 'signer_role' => 'Penata Anestesi'],
                ],
            ],
            'ans6/cetak.html' => [
                'route_cetak' => 'ans6cetak',
                'doc_title' => 'RM.ANS 6 - Status Post Anestesi',
                'table' => 'rm_ans6_status_post_anestesi',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Anestesi', 'ref_type' => 'ans6_dokter', 'signer_role' => 'Dokter Anestesi'],
                    'penata' => ['kind' => 'tte', 'label' => 'TTE Penata Anestesi', 'ref_type' => 'ans6_penata', 'signer_role' => 'Penata Anestesi'],
                ],
            ],
            'ans7/cetak.html' => [
                'route_cetak' => 'ans7cetak',
                'doc_title' => 'RM.ANS 7 - Serah Terima Pasien Post Anestesi',
                'table' => 'rm_ans7_serah_terima',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat_rr' => ['kind' => 'tte', 'label' => 'TTE Perawat RR', 'ref_type' => 'ans7_perawat_rr', 'signer_role' => 'Perawat RR'],
                    'perawat_ruang' => ['kind' => 'tte', 'label' => 'TTE Perawat Ruang', 'ref_type' => 'ans7_perawat_ruang', 'signer_role' => 'Perawat Ruang'],
                    'keluarga' => ['kind' => 'canvas', 'label' => 'TTD Keluarga Pasien', 'ref_type' => 'canvas_ans7_keluarga', 'signer_role' => 'Keluarga Pasien'],
                ],
            ],

            // =====================================================================
            // KELOMPOK BEDAH MAYOR & BEDAH MINOR (BM1, BM2, BM4, BMI1, BMI4, BMI5)
            // =====================================================================
            'bm1/cetak.html' => [
                'route_cetak' => 'bm1cetak',
                'doc_title' => 'RM.BM 1 - Pemberian Informasi Tindakan Kedokteran',
                'table' => 'rm_bm1_informasi_tindakan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Pemberi Info', 'ref_type' => 'bm1_dokter', 'signer_role' => 'Dokter Pemberi Informasi'],
                    'penerima' => ['kind' => 'canvas', 'label' => 'TTD Penerima Informasi', 'ref_type' => 'canvas_bm1_penerima', 'signer_role' => 'Penerima Informasi'],
                ],
            ],
            'bm2/cetak.html' => [
                'route_cetak' => 'bm2cetak',
                'doc_title' => 'RM.BM 2 - Persetujuan / Penolakan Tindakan Bedah',
                'table' => 'rm_bm2_persetujuan_tindakan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'pihak_rs' => ['kind' => 'tte', 'label' => 'TTE Saksi Pihak RS', 'ref_type' => 'bm2_pihak_rs', 'signer_role' => 'Saksi Pihak RS'],
                    'menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan', 'ref_type' => 'canvas_bm2_menyatakan', 'signer_role' => 'Yang Menyatakan'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi Pasien', 'ref_type' => 'canvas_bm2_saksi', 'signer_role' => 'Saksi Pihak Pasien'],
                ],
            ],
            'bm4/cetak.html' => [
                'route_cetak' => 'bm4cetak',
                'doc_title' => 'RM.BM 4 - Laporan Pembedahan',
                'table' => 'rm_bm4_laporan_pembedahan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'operator' => ['kind' => 'tte', 'label' => 'TTE Dokter Operator', 'ref_type' => 'bm4_operator', 'signer_role' => 'Dokter Operator'],
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat', 'ref_type' => 'bm4_perawat', 'signer_role' => 'Perawat Bedah'],
                ],
            ],
            'bmi1/cetak.html' => [
                'route_cetak' => 'bmi1cetak',
                'doc_title' => 'RM.BMI 1 - Persetujuan Tindakan Anestesi Lokal',
                'table' => 'rm_bmi1_persetujuan_anestesi_lokal',
                'pk_col' => 'id',
                'auto_stamp' => false,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Pelaksana', 'ref_type' => 'bmi1_dokter', 'signer_role' => 'Dokter Pelaksana'],
                    'saksi_rs' => ['kind' => 'tte', 'label' => 'TTE Saksi 2 (RSGM)', 'ref_type' => 'bmi1_saksi_rs', 'signer_role' => 'Saksi 2 RSGM'],
                    'menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan', 'ref_type' => 'canvas_bmi1_menyatakan', 'signer_role' => 'Yang Menyatakan'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi 1 (Keluarga)', 'ref_type' => 'canvas_bmi1_saksi1', 'signer_role' => 'Saksi 1 Keluarga'],
                ],
            ],
            'bmi4/cetak.html' => [
                'route_cetak' => 'bmi4cetak',
                'doc_title' => 'RM.BMI 4 - Asesmen Pra Anestesi Lokal',
                'table' => 'rm_bmi4_pra_anestesi_lokal',
                'pk_col' => 'id',
                'auto_stamp' => false,
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'bmi4_dpjp', 'signer_role' => 'Dokter Penanggung Jawab Pelayanan'],
                ],
            ],
            'bmi5/cetak.html' => [
                'route_cetak' => 'bmi5cetak',
                'doc_title' => 'RM.BMI 5 - Laporan Tindakan Bedah Minor',
                'table' => 'rm_bmi5_bedah_minor',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'operator' => ['kind' => 'tte', 'label' => 'TTE Dokter Operator', 'ref_type' => 'bmi5_operator', 'signer_role' => 'Dokter Operator'],
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat', 'ref_type' => 'bmi5_perawat', 'signer_role' => 'Perawat'],
                ],
            ],

            // =====================================================================
            // KELOMPOK RAWAT INAP & ASESMEN (RI01B - RI20, AMU, ICU, JATUH, PENGANTAR)
            // =====================================================================
            'ri01b/cetak.html' => [
                'route_cetak' => 'ri01bcetak',
                'doc_title' => 'RM.RI 01B - Hak dan Kewajiban Pasien Rawat Inap',
                'table' => 'rm_ri01b_hak_kewajiban_pasien',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'edukasi' => ['kind' => 'tte', 'label' => 'TTE Pemberi Edukasi', 'ref_type' => 'ri01b_edukasi', 'signer_role' => 'Pemberi Edukasi'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / PJ Pasien', 'ref_type' => 'canvas_ri01b_pasien', 'signer_role' => 'Pasien / Penanggung Jawab'],
                ],
            ],
            'ri02/cetak.html' => [
                'route_cetak' => 'ri02cetak',
                'doc_title' => 'RM.RI 02 - Ringkasan Masuk dan Keluar',
                'table' => 'rm_ri02_ringkasan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'ri02_dpjp', 'signer_role' => 'DPJP'],
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas RM', 'ref_type' => 'ri02_petugas', 'signer_role' => 'Petugas Rekam Medis'],
                ],
            ],
            'ri03/cetak.html' => [
                'route_cetak' => 'ri03cetak',
                'doc_title' => 'RM.RI 03 - Serah Terima Pasien',
                'table' => 'rm_ri03_serah_terima',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat_asal' => ['kind' => 'tte', 'label' => 'TTE Perawat Asal', 'ref_type' => 'ri03_perawat_asal', 'signer_role' => 'Perawat Asal Ruangan'],
                    'perawat_penerima' => ['kind' => 'tte', 'label' => 'TTE Perawat Penerima', 'ref_type' => 'ri03_perawat_penerima', 'signer_role' => 'Perawat Penerima'],
                ],
            ],
            'ri04/cetak.html' => [
                'route_cetak' => 'ri04cetak',
                'doc_title' => 'RM.RI 04 - Transfer Internal Pasien',
                'table' => 'rm_ri04_transfer_internal',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'menyerahkan' => ['kind' => 'tte', 'label' => 'TTE Petugas Menyerahkan', 'ref_type' => 'ri04_menyerahkan', 'signer_role' => 'Petugas Yang Menyerahkan'],
                    'menerima' => ['kind' => 'tte', 'label' => 'TTE Petugas Menerima', 'ref_type' => 'ri04_menerima', 'signer_role' => 'Petugas Yang Menerima'],
                ],
            ],
            'ri09/cetak.html' => [
                'route_cetak' => 'ri09cetak',
                'doc_title' => 'RM.RI 09 - Asesmen Status Fungsional',
                'table' => 'rm_ri09_status_fungsional',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Pengkaji', 'ref_type' => 'ri09_petugas', 'signer_role' => 'Petugas Pengkaji'],
                ],
            ],
            'ri11b/cetak.html' => [
                'route_cetak' => 'ri11bcetak',
                'doc_title' => 'RM.RI 11B - Formulir Pemberian Makan Pasien',
                'table' => 'rm_ri11b_pemberian_makan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'nutrisionis' => ['kind' => 'tte', 'label' => 'TTE Nutrisionis', 'ref_type' => 'ri11b_nutrisionis', 'signer_role' => 'Nutrisionis'],
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat', 'ref_type' => 'ri11b_perawat', 'signer_role' => 'Perawat'],
                ],
            ],
            'ri14/cetak.html' => [
                'route_cetak' => 'ri14cetak',
                'doc_title' => 'RM.RI 14 - Rekonsiliasi Obat',
                'table' => 'rm_ri14_rekonsiliasi_obat',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'apoteker_transfer' => ['kind' => 'tte', 'label' => 'TTE Apoteker (Admisi/Transfer)', 'ref_type' => 'ri14_apoteker_transfer', 'signer_role' => 'Apoteker Rekonsiliasi'],
                    'apoteker_pulang' => ['kind' => 'tte', 'label' => 'TTE Apoteker (Pulang)', 'ref_type' => 'ri14_apoteker_pulang', 'signer_role' => 'Apoteker Pulang'],
                ],
            ],
            'ri15/cetak.html' => [
                'route_cetak' => 'ri15cetak',
                'doc_title' => 'RM.RI 15 - Instruksi Medis',
                'table' => 'rm_ri15_instruksi_medis',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'ri15_dokter', 'signer_role' => 'Dokter DPJP'],
                ],
            ],
            'ri15a/ri15a_cetak.html' => [
                'route_cetak' => 'ri15acetak',
                'doc_title' => 'RM.RI 15A - Instruksi Medis Farmakologi',
                'table' => 'rm_ri15a_instruksi_medis_farmakologi',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Instruksi', 'ref_type' => 'ri15a_dokter', 'signer_role' => 'Dokter Pemberi Instruksi'],
                    'stop_dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Penghentian', 'ref_type' => 'ri15a_stop_dokter', 'signer_role' => 'Dokter Penghentian Obat'],
                ],
            ],
            'ri15b/ri15b_cetak.html' => [
                'route_cetak' => 'ri15bcetak',
                'doc_title' => 'RM.RI 15B - Jadwal Pemberian Obat',
                'table' => 'rm_ri15b_jadwal_obat',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Pelaksana', 'ref_type' => 'ri15b_perawat', 'signer_role' => 'Perawat Pelaksana'],
                    'apoteker' => ['kind' => 'tte', 'label' => 'TTE Apoteker', 'ref_type' => 'ri15b_apoteker', 'signer_role' => 'Apoteker Verifikasi'],
                ],
            ],
            'ri18/ri18_cetak.html' => [
                'route_cetak' => 'ri18cetak',
                'doc_title' => 'RM.RI 18 - Edukasi Pasien dan Keluarga Rawat Inap',
                'table' => 'rm_ri18_edukasi_pasien',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Pemberi Edukasi', 'ref_type' => 'ri18_perawat', 'signer_role' => 'Perawat / Pemberi Edukasi'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Penerima Edukasi', 'ref_type' => 'canvas_ri18_pasien', 'signer_role' => 'Pasien / Keluarga'],
                ],
            ],
            'ri19/ri19_cetak.html' => [
                'route_cetak' => 'ri19cetak',
                'doc_title' => 'RM.RI 19 - Discharge Planning (Perencanaan Pulang)',
                'table' => 'rm_ri19_discharge_planning',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Menjelaskan', 'ref_type' => 'ri19_petugas', 'signer_role' => 'Petugas Discharge Planning'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pihak Pasien / Keluarga', 'ref_type' => 'canvas_ri19_pasien', 'signer_role' => 'Pihak Pasien / Keluarga'],
                ],
            ],
            'ri20/ri20_cetak.html' => [
                'route_cetak' => 'ri20cetak',
                'doc_title' => 'RM.RI 20 - Resume Pasien Pulang',
                'table' => 'rm_ri20_resume_pulang',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Yang Merawat', 'ref_type' => 'ri20_dokter', 'signer_role' => 'Dokter DPJP'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Keluarga', 'ref_type' => 'canvas_ri20_pasien', 'signer_role' => 'Pasien / Keluarga'],
                ],
            ],
            'asesmen_medis_umum_irna/cetak.html' => [
                'route_cetak' => 'amucetak',
                'doc_title' => 'Asesmen Medis Umum Rawat Inap',
                'table' => 'rm_asesmen_medis_umum_irna',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'amu_dpjp', 'signer_role' => 'DPJP'],
                ],
            ],
            'kriteria_masuk_keluar_icu/cetak.html' => [
                'route_cetak' => 'kriteriaicucetak',
                'doc_title' => 'Kriteria Masuk dan Keluar ICU',
                'table' => 'rm_kriteria_masuk_keluar_icu',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp_icu' => ['kind' => 'tte', 'label' => 'TTE DPJP ICU', 'ref_type' => 'kriteria_icu_dpjp', 'signer_role' => 'Dokter Penanggung Jawab ICU'],
                    'penerima' => ['kind' => 'tte', 'label' => 'TTE Petugas Unit Penerima', 'ref_type' => 'kriteria_icu_penerima', 'signer_role' => 'Petugas Unit Penerima'],
                ],
            ],
            'ri04_keperawatan_ranap/cetak.html' => [
                'route_cetak' => 'rikeperawatancetak',
                'doc_title' => 'RM.RI 04 - Asesmen Keperawatan Rawat Inap',
                'table' => 'rm_ri04_asesmen_keperawatan_ranap',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Pengkaji', 'ref_type' => 'ri04_kep_perawat', 'signer_role' => 'Perawat Pengkaji'],
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'ri04_kep_dpjp', 'signer_role' => 'DPJP'],
                ],
            ],
            'ri05a_medis_ranap_gigi/cetak.html' => [
                'route_cetak' => 'rimedisgigicetak',
                'doc_title' => 'RM.RI 05A - Asesmen Medis Rawat Inap Gigi',
                'table' => 'rm_ri05a_asesmen_medis_ranap_gigi',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE DPJP Gigi', 'ref_type' => 'ri05a_dpjp', 'signer_role' => 'DPJP Gigi'],
                ],
            ],
            'ri05c_dpjp/cetak.html' => [
                'route_cetak' => 'ri05ccetak',
                'doc_title' => 'RM.RI 05C - Penetapan Dokter Penanggung Jawab',
                'table' => 'rm_ri05c_dokter_penanggung_jawab',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp_utama' => ['kind' => 'tte', 'label' => 'TTE DPJP Utama', 'ref_type' => 'ri05c_dpjp_utama', 'signer_role' => 'DPJP Utama'],
                    'dpjp_peralihan' => ['kind' => 'tte', 'label' => 'TTE DPJP Peralihan', 'ref_type' => 'ri05c_dpjp_peralihan', 'signer_role' => 'DPJP Peralihan'],
                ],
            ],
            'ri06a_jatuh_dewasa/cetak.html' => [
                'route_cetak' => 'jatuhdewasacetak',
                'doc_title' => 'RM.RI 06A - Asesmen Risiko Jatuh Dewasa / Geriatri',
                'table' => 'rm_ri06a_asesmen_jatuh_dewasa_geriatri',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Pengkaji', 'ref_type' => 'ri06a_petugas', 'signer_role' => 'Petugas Pengkaji'],
                ],
            ],
            'ri07_observasi/cetak.html' => [
                'route_cetak' => 'riobservasicetak',
                'doc_title' => 'RM.RI 07 - Lembar Observasi Pasien',
                'table' => 'rm_ri07_observasi_pasien',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Jaga', 'ref_type' => 'ri07_perawat', 'signer_role' => 'Perawat Jaga'],
                ],
            ],
            'rj_jatuh_nyeri_anak/cetak.html' => [
                'route_cetak' => 'jatuhanakcetak',
                'doc_title' => 'Asesmen Risiko Jatuh & Nyeri Anak',
                'table' => 'rm_rj_asesmen_jatuh_nyeri_anak',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Pengkaji', 'ref_type' => 'rj_jatuh_anak_petugas', 'signer_role' => 'Petugas Pengkaji'],
                ],
            ],
            'surat_pengantar_ranap/cetak.html' => [
                'route_cetak' => 'pengantarranapcetak',
                'doc_title' => 'Surat Pengantar Rawat Inap',
                'table' => 'rm_surat_pengantar_ranap',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Pengirim', 'ref_type' => 'pengantar_ranap_dokter', 'signer_role' => 'Dokter Pengirim'],
                    'pj_pasien' => ['kind' => 'canvas', 'label' => 'TTD Penanggung Jawab Pasien', 'ref_type' => 'canvas_pengantar_ranap_pj', 'signer_role' => 'Penanggung Jawab Pasien'],
                ],
            ],

            // =====================================================================
            // KELOMPOK LAMPIRAN & MONITORING (27 FORMULIR)
            // =====================================================================
            'lampiran_cairan_infus/cetak.html' => [
                'route_cetak' => 'cairaninfuscetak',
                'doc_title' => 'Lampiran Pemberian Cairan Infus / Transfusi',
                'table' => 'rm_lampiran_cairan_infus',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Pelaksana', 'ref_type' => 'l_infus_perawat', 'signer_role' => 'Perawat Pelaksana'],
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'l_infus_dokter', 'signer_role' => 'Dokter DPJP'],
                ],
            ],
            'lampiran_form_a_mpp/cetak.html' => [
                'route_cetak' => 'formamppcetak',
                'doc_title' => 'Form A - Evaluasi Awal Manajer Pelayanan Pasien (MPP)',
                'table' => 'rm_lampiran_form_a_mpp',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'mpp' => ['kind' => 'tte', 'label' => 'TTE Manajer Pelayanan Pasien', 'ref_type' => 'l_mppa_mpp', 'signer_role' => 'Manajer Pelayanan Pasien'],
                ],
            ],
            'lampiran_form_b_mpp/cetak.html' => [
                'route_cetak' => 'formbmppcetak',
                'doc_title' => 'Form B - Catatan Implementasi MPP',
                'table' => 'rm_lampiran_form_b_mpp',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'mpp' => ['kind' => 'tte', 'label' => 'TTE Manajer Pelayanan Pasien', 'ref_type' => 'l_mppb_mpp', 'signer_role' => 'Manajer Pelayanan Pasien'],
                ],
            ],
            'lampiran_asesmen_ulang_status_fungsional/cetak.html' => [
                'route_cetak' => 'statusfungsionalulangcetak',
                'doc_title' => 'Lampiran Asesmen Ulang Status Fungsional',
                'table' => 'rm_lampiran_asesmen_ulang_status_fungsional',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Pengkaji', 'ref_type' => 'l_fungsi_petugas', 'signer_role' => 'Petugas Pengkaji'],
                ],
            ],
            'lampiran_intervensi_pengkajian_nyeri/cetak.html' => [
                'route_cetak' => 'intervensinyericetak',
                'doc_title' => 'Lampiran Intervensi Pengkajian Nyeri',
                'table' => 'rm_lampiran_intervensi_pengkajian_nyeri',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat / Perawat Gigi', 'ref_type' => 'l_nyeri_perawat', 'signer_role' => 'Perawat / Perawat Gigi'],
                ],
            ],
            'lampiran_kebutuhan_privasi_pasien/cetak.html' => [
                'route_cetak' => 'kebutuhanprivasicetak',
                'doc_title' => 'Lampiran Permintaan Kebutuhan Privasi Pasien',
                'table' => 'rm_lampiran_kebutuhan_privasi_pasien',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas RS', 'ref_type' => 'l_privasi_petugas', 'signer_role' => 'Petugas RS'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Keluarga', 'ref_type' => 'canvas_l_privasi_pasien', 'signer_role' => 'Pasien / Keluarga'],
                ],
            ],
            'lampiran_meninggalkan_rs_tertentu/cetak.html' => [
                'route_cetak' => 'meninggalkanrscetak',
                'doc_title' => 'Surat Pernyataan Meninggalkan RS Sementara',
                'table' => 'rm_lampiran_meninggalkan_rs_tertentu',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'saksi_rs' => ['kind' => 'tte', 'label' => 'TTE Saksi Rumah Sakit', 'ref_type' => 'l_tinggal_saksi_rs', 'signer_role' => 'Saksi Rumah Sakit'],
                    'pembuat' => ['kind' => 'canvas', 'label' => 'TTD Pembuat Pernyataan', 'ref_type' => 'canvas_l_tinggal_pembuat', 'signer_role' => 'Pembuat Pernyataan'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi Pasien', 'ref_type' => 'canvas_l_tinggal_saksi', 'signer_role' => 'Saksi Pasien'],
                ],
            ],
            'lampiran_penghentian_pengobatan/cetak.html' => [
                'route_cetak' => 'penghentianpengobatancetak',
                'doc_title' => 'Surat Pernyataan Penghentian Pengobatan',
                'table' => 'rm_lampiran_penghentian_pengobatan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas RS', 'ref_type' => 'l_henti_petugas', 'signer_role' => 'Petugas RS'],
                    'pembuat' => ['kind' => 'canvas', 'label' => 'TTD Pembuat Pernyataan', 'ref_type' => 'canvas_l_henti_pembuat', 'signer_role' => 'Pembuat Pernyataan'],
                ],
            ],
            'lampiran_prmrj/cetak.html' => [
                'route_cetak' => 'prmrjcetak',
                'doc_title' => 'Profil Ringkas Medis Rawat Jalan (PRMRJ)',
                'table' => 'rm_lampiran_profil_ringkas_medis_rajal',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Dokter DPJP', 'ref_type' => 'l_prmrj_dpjp', 'signer_role' => 'Dokter DPJP'],
                    'dpjp_utama' => ['kind' => 'tte', 'label' => 'TTE DPJP Utama', 'ref_type' => 'l_prmrj_dpjp_utama', 'signer_role' => 'DPJP Utama'],
                ],
            ],
            'lampiran_skrining_luar_rs/cetak.html' => [
                'route_cetak' => 'skriningluarrscetak',
                'doc_title' => 'Lampiran Skrining Pasien Dari Luar RS',
                'table' => 'rm_lampiran_skrining_luar_rs',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Jaga', 'ref_type' => 'l_skrining_petugas', 'signer_role' => 'Petugas Jaga'],
                ],
            ],
            'lampiran_stabilisasi_pasien/cetak.html' => [
                'route_cetak' => 'stabilisasipasiencetak',
                'doc_title' => 'Lampiran Stabilisasi Pasien Sebelum Rujukan',
                'table' => 'rm_lampiran_stabilisasi_pasien',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Dokter / Perawat', 'ref_type' => 'l_stabil_petugas', 'signer_role' => 'Dokter / Perawat Stabilisasi'],
                ],
            ],
            'lampiran_permintaan_second_opinion/cetak.html' => [
                'route_cetak' => 'secondopinioncetak',
                'doc_title' => 'Formulir Permintaan Second Opinion',
                'table' => 'rm_lampiran_permintaan_second_opinion',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas RS', 'ref_type' => 'l_2opinion_petugas', 'signer_role' => 'Petugas RS'],
                    'menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan', 'ref_type' => 'canvas_l_2opinion_pembuat', 'signer_role' => 'Yang Menyatakan'],
                    'saksi' => ['kind' => 'canvas', 'label' => 'TTD Saksi', 'ref_type' => 'canvas_l_2opinion_saksi', 'signer_role' => 'Saksi'],
                ],
            ],
            'lampiran_penilaian_kejadian_phlebitis/cetak.html' => [
                'route_cetak' => 'penilaianphlebitiscetak',
                'doc_title' => 'Lampiran Penilaian Kejadian Phlebitis',
                'table' => 'rm_lampiran_penilaian_kejadian_phlebitis',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Perawat / Tim PPI', 'ref_type' => 'l_phlebitis_petugas', 'signer_role' => 'Perawat / Tim PPI'],
                ],
            ],
            'lampiran_permintaan_pelayanan_kerohanian/cetak.html' => [
                'route_cetak' => 'pelayanankerohanicetak',
                'doc_title' => 'Formulir Permintaan Pelayanan Kerohanian',
                'table' => 'rm_lampiran_permintaan_pelayanan_kerohanian',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat', 'ref_type' => 'l_rohani_perawat', 'signer_role' => 'Perawat'],
                    'pemohon' => ['kind' => 'canvas', 'label' => 'TTD Pemohon / Pasien', 'ref_type' => 'canvas_l_rohani_pemohon', 'signer_role' => 'Yang Membuat Pernyataan'],
                ],
            ],
            'lampiran_monitoring_pasien_kateter_urin/cetak.html' => [
                'route_cetak' => 'monitoringkateterurincetak',
                'doc_title' => 'Lampiran Monitoring Pasien Kateter Urin',
                'table' => 'rm_lampiran_monitoring_pasien_kateter_urin',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'icn' => ['kind' => 'tte', 'label' => 'TTE ICN / IPCN', 'ref_type' => 'l_kateter_icn', 'signer_role' => 'ICN / IPCN'],
                    'head_nurse' => ['kind' => 'tte', 'label' => 'TTE Head Nurse', 'ref_type' => 'l_kateter_head_nurse', 'signer_role' => 'Head Nurse'],
                ],
            ],
            'lampiran_konsultasi_internal/cetak.html' => [
                'route_cetak' => 'konsultasiinternalcetak',
                'doc_title' => 'Formulir Konsultasi Internal',
                'table' => 'rm_lampiran_konsultasi_internal',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'pengirim' => ['kind' => 'tte', 'label' => 'TTE Dokter Pengirim', 'ref_type' => 'l_konsul_pengirim', 'signer_role' => 'Dokter Pengirim Konsultasi'],
                    'konsulen' => ['kind' => 'tte', 'label' => 'TTE Dokter Konsulen', 'ref_type' => 'l_konsul_konsulen', 'signer_role' => 'Dokter Konsulen'],
                ],
            ],
            'lampiran_monitoring_pasien_selama_transfer/cetak.html' => [
                'route_cetak' => 'monitoringpasienselamatransfercetak',
                'doc_title' => 'Lampiran Monitoring Pasien Selama Transfer',
                'table' => 'rm_lampiran_monitoring_pasien_selama_transfer',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Transfer', 'ref_type' => 'l_transfer_petugas', 'signer_role' => 'Petugas Transfer'],
                ],
            ],
            'lampiran_penilaian_dekubitus/cetak.html' => [
                'route_cetak' => 'penilaiandekubituscetak',
                'doc_title' => 'Lampiran Penilaian Risiko Dekubitus',
                'table' => 'rm_lampiran_penilaian_dekubitus',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat Penilai', 'ref_type' => 'l_dekubitus_perawat', 'signer_role' => 'Perawat Penilai'],
                ],
            ],
            'lampiran_penilaian_kejadian_ilo/cetak.html' => [
                'route_cetak' => 'penilaianilocetak',
                'doc_title' => 'Lampiran Penilaian Kejadian ILO',
                'table' => 'rm_lampiran_penilaian_kejadian_ilo',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas / Tim PPI', 'ref_type' => 'l_ilo_petugas', 'signer_role' => 'Petugas / Tim PPI'],
                ],
            ],
            'lampiran_penilaian_kejadian_isk/cetak.html' => [
                'route_cetak' => 'penilaianiskcetak',
                'doc_title' => 'Lampiran Penilaian Kejadian ISK',
                'table' => 'rm_lampiran_penilaian_kejadian_isk',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas / Tim PPI', 'ref_type' => 'l_isk_petugas', 'signer_role' => 'Petugas / Tim PPI'],
                ],
            ],
            'lampiran_surat_pernyataan_bersedia_menunggu/cetak.html' => [
                'route_cetak' => 'bersediamenunggucetak',
                'doc_title' => 'Surat Pernyataan Bersedia Menunggu',
                'table' => 'rm_lampiran_surat_pernyataan_bersedia_menunggu',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Yang Merawat', 'ref_type' => 'l_menunggu_dokter', 'signer_role' => 'Dokter Yang Merawat'],
                    'pembuat' => ['kind' => 'canvas', 'label' => 'TTD Yang Membuat Pernyataan', 'ref_type' => 'canvas_l_menunggu_pembuat', 'signer_role' => 'Yang Membuat Pernyataan'],
                ],
            ],
            'lampiran_penundaan_kelambatan_pelayanan/cetak.html' => [
                'route_cetak' => 'penundaankelambatancetak',
                'doc_title' => 'Informasi Penundaan / Kelambatan Pelayanan',
                'table' => 'rm_lampiran_penundaan_kelambatan_pelayanan',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dpjp' => ['kind' => 'tte', 'label' => 'TTE Mengetahui DPJP', 'ref_type' => 'l_tunda_dpjp', 'signer_role' => 'DPJP'],
                    'petugas' => ['kind' => 'tte', 'label' => 'TTE Petugas Pemberi Info', 'ref_type' => 'l_tunda_petugas', 'signer_role' => 'Petugas Pemberi Informasi'],
                    'keluarga' => ['kind' => 'canvas', 'label' => 'TTD Pasien / Keluarga', 'ref_type' => 'canvas_l_tunda_keluarga', 'signer_role' => 'Pasien / Keluarga'],
                ],
            ],
            'lampiran_persetujuan_testing_hiv/cetak.html' => [
                'route_cetak' => 'persetujuantestinghivcetak',
                'doc_title' => 'Persetujuan Testing HIV',
                'table' => 'rm_lampiran_persetujuan_testing_hiv',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'konselor' => ['kind' => 'tte', 'label' => 'TTE Konselor HIV', 'ref_type' => 'l_sejuhiv_konselor', 'signer_role' => 'Konselor HIV'],
                    'pasien' => ['kind' => 'canvas', 'label' => 'TTD Pasien', 'ref_type' => 'canvas_l_sejuhiv_pasien', 'signer_role' => 'Pasien'],
                ],
            ],
            'lampiran_vct_pra_testing_hiv/cetak.html' => [
                'route_cetak' => 'vctpratestinghivcetak',
                'doc_title' => 'Formulir VCT Pra Testing HIV',
                'table' => 'rm_lampiran_vct_pra_testing_hiv',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'konselor' => ['kind' => 'tte', 'label' => 'TTE Konselor VCT', 'ref_type' => 'l_vct_konselor', 'signer_role' => 'Konselor VCT'],
                ],
            ],
            'lampiran_persetujuan_tindakan_radiologi/cetak.html' => [
                'route_cetak' => 'persetujuanradiologicetak',
                'doc_title' => 'Persetujuan Tindakan Radiologi',
                'table' => 'rm_lampiran_persetujuan_tindakan_radiologi',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'dokter' => ['kind' => 'tte', 'label' => 'TTE Dokter Radiologi / DPJP', 'ref_type' => 'l_rad_dokter', 'signer_role' => 'Dokter Radiologi / DPJP'],
                    'saksi_rs' => ['kind' => 'tte', 'label' => 'TTE Saksi 2 (RSGM)', 'ref_type' => 'l_rad_saksi_rs', 'signer_role' => 'Saksi 2 RSGM'],
                    'menyatakan' => ['kind' => 'canvas', 'label' => 'TTD Yang Menyatakan', 'ref_type' => 'canvas_l_rad_menyatakan', 'signer_role' => 'Yang Menyatakan'],
                    'saksi_pasien' => ['kind' => 'canvas', 'label' => 'TTD Saksi 1 (Keluarga)', 'ref_type' => 'canvas_l_rad_saksi1', 'signer_role' => 'Saksi 1 Keluarga'],
                ],
            ],
            'lampiran_ews/cetak.html' => [
                'route_cetak' => 'ewscetak',
                'doc_title' => 'RM.RI 08 - Early Warning Score (EWS) Dewasa',
                'table' => 'rm_lampiran_ews',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat / Dokter Jaga', 'ref_type' => 'l_ews_perawat', 'signer_role' => 'Perawat / Dokter Jaga'],
                ],
            ],
            'lampiran_ews_anak/cetak.html' => [
                'route_cetak' => 'ewsanakcetak',
                'doc_title' => 'RM.RI 08A - Pediatric Early Warning Score (PEWS)',
                'table' => 'rm_lampiran_ews_anak',
                'pk_col' => 'id',
                'auto_stamp' => true,
                'slots' => [
                    'perawat' => ['kind' => 'tte', 'label' => 'TTE Perawat / Dokter Jaga', 'ref_type' => 'l_ews_anak_perawat', 'signer_role' => 'Perawat / Dokter Jaga'],
                ],
            ],
        ];
    }

    /**
     * Daftar seluruh route_cetak (lowercase) yang terdaftar pada CetakSignService.
     */
    public static function getRegisteredCetakRoutes(): array
    {
        $routes = [];
        foreach (self::getSlotRegistry() as $cfg) {
            if (!empty($cfg['route_cetak'])) {
                $routes[] = strtolower(trim((string)$cfg['route_cetak']));
            }
        }
        return array_values(array_unique($routes));
    }

    public static function getConfigByTemplate(string $templateFile): ?array
    {
        $norm = ltrim(str_replace('\\', '/', trim($templateFile)), '/');
        $reg = self::getSlotRegistry();
        return $reg[$norm] ?? null;
    }

    /**
     * Direktori penyimpanan file PNG tanda tangan canvas pasien/wali untuk form tanpa kolom longtext ttd_*.
     */
    private static function getCanvasStorageDir(): string
    {
        $base = defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2);
        $dir = rtrim($base, '/\\') . '/uploads/ttd_rme';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $htaccess = $dir . '/.htaccess';
        if (is_dir($dir) && !is_file($htaccess)) {
            @file_put_contents(
                $htaccess,
                "Options -Indexes -ExecCGI\n<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
            );
        }
        return $dir;
    }

    /**
     * Baca file PNG tanda tangan canvas yang tersimpan secara aman (hanya basename tervalidasi di dalam uploads/ttd_rme).
     */
    private static function readCanvasFileDataUri(string $filename): string
    {
        $safe = basename($filename);
        if (!preg_match('/^canvas_[a-f0-9]{16,40}\.png$/', $safe)) {
            return '';
        }
        $dir = realpath(self::getCanvasStorageDir());
        if ($dir === false) {
            return '';
        }
        $full = realpath($dir . DIRECTORY_SEPARATOR . $safe);
        if ($full === false || strpos($full, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($full)) {
            return '';
        }
        $bytes = @file_get_contents($full);
        if (!is_string($bytes) || strlen($bytes) < 8 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($bytes);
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
        $hasAnySigned = false;

        foreach ($cfg['slots'] as $slotKey => $slot) {
            $isSigned = false;
            $signerInfo = '';
            $signedAt = '';
            $signatureHash = '';
            $signerId = '';
            $canvasDataUri = '';

            if ($slot['kind'] === 'tte') {
                $val = '';
                if (!empty($slot['db_col']) && $row && isset($row[$slot['db_col']])) {
                    $val = trim((string)$row[$slot['db_col']]);
                } elseif (!empty($slot['json_key']) && isset($formData[$slot['json_key']])) {
                    $val = trim((string)$formData[$slot['json_key']]);
                }

                if (strlen($val) === 64 && ctype_xdigit($val)) {
                    $isSigned = true;
                    $signatureHash = $val;
                    try {
                        $st = $pdo->prepare("SELECT signer_id, signer_name, signed_at FROM mlite_esignatures WHERE signature_hash = ? ORDER BY id DESC LIMIT 1");
                        $st->execute([$val]);
                        $sig = $st->fetch(\PDO::FETCH_ASSOC);
                        if ($sig) {
                            $signerInfo = (string)($sig['signer_name'] ?? '');
                            $signerId = (string)($sig['signer_id'] ?? '');
                            $signedAt = (string)($sig['signed_at'] ?? '');
                        }
                    } catch (\Throwable $e) {
                    }
                } elseif (!empty($slot['ref_type']) && !empty($refCandidates)) {
                    foreach ($refCandidates as $rid) {
                        try {
                            $st = $pdo->prepare("SELECT signer_id, signer_name, signed_at, signature_hash FROM mlite_esignatures WHERE ref_type = ? AND ref_id = ? ORDER BY id DESC LIMIT 1");
                            $st->execute([$slot['ref_type'], $rid]);
                            $sig = $st->fetch(\PDO::FETCH_ASSOC);
                            if ($sig) {
                                $isSigned = true;
                                $signerInfo = (string)($sig['signer_name'] ?? '');
                                $signerId = (string)($sig['signer_id'] ?? '');
                                $signedAt = (string)($sig['signed_at'] ?? '');
                                $signatureHash = (string)($sig['signature_hash'] ?? '');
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
                    $canvasDataUri = $val;
                } elseif (!empty($slot['ref_type']) && !empty($refCandidates)) {
                    foreach ($refCandidates as $rid) {
                        try {
                            $st = $pdo->prepare("SELECT signature_path, signed_at, signer_name FROM mlite_esignatures WHERE ref_type = ? AND ref_id = ? ORDER BY id DESC LIMIT 1");
                            $st->execute([$slot['ref_type'], $rid]);
                            $sig = $st->fetch(\PDO::FETCH_ASSOC);
                            if ($sig && !empty($sig['signature_path'])) {
                                $uri = self::readCanvasFileDataUri((string)$sig['signature_path']);
                                if ($uri !== '') {
                                    $isSigned = true;
                                    $canvasDataUri = $uri;
                                    $signedAt = (string)($sig['signed_at'] ?? '');
                                    $signerInfo = (string)($sig['signer_name'] ?? '');
                                    break;
                                }
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                }
            }

            if ($isSigned) {
                $hasAnySigned = true;
            }

            $result[] = [
                'slot_key' => $slotKey,
                'kind' => $slot['kind'],
                'label' => $slot['label'],
                'ref_type' => $slot['ref_type'] ?? '',
                'signer_role' => $slot['signer_role'] ?? '',
                'is_signed' => $isSigned,
                'signer_info' => $signerInfo,
                'signer_id' => $signerId,
                'signed_at' => $signedAt,
                'signature_hash' => $signatureHash,
                'canvas_data_uri' => $canvasDataUri,
            ];
        }

        return [
            'record_id' => $resolvedId,
            'no_rawat' => $resolvedNr,
            'has_saved_row' => ($row !== null),
            'has_any_signed' => $hasAnySigned,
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
            if (!empty($user['_co_signed'])) {
                $targetLabel = trim((string)($user['fullname'] ?: ($user['username'] ?? 'pegawai terpilih')));
                throw new \InvalidArgumentException('Kata sandi akun penandatangan (' . $targetLabel . ') tidak sesuai.');
            }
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

        $prevColVal = !empty($slot['db_col']) ? ($row[$slot['db_col']] ?? null) : null;
        $prevFormData = !empty($slot['json_key']) ? ($row['form_data'] ?? null) : null;

        $auditPayload = [
            'source' => 'cetak_output',
            'provider_mode' => $esignMode,
            'template' => $templateFile,
            'slot_key' => $slotKey,
            'record_id' => $pkVal,
            'no_rawat' => $resolvedNoRawat,
            'signed_at' => $signedAt,
        ];
        if (!empty($user['_co_signed'])) {
            $auditPayload['co_signed'] = true;
            $auditPayload['session_actor'] = (string)($user['_session_actor'] ?? '');
            $auditPayload['session_actor_name'] = (string)($user['_session_actor_name'] ?? '');
        }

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
            json_encode($auditPayload, JSON_UNESCAPED_UNICODE),
        ]);
        $insertedEsigId = (int)$pdo->lastInsertId();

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

        $vaultInfo = null;
        $providerUsed = $esignMode;
        if ($esignService !== null && $pdfRenderer !== null) {
            try {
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
     * Mendukung penyimpanan ke db_col, json_key (form_data), atau fallback file tervalidasi + audit mlite_esignatures.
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
        if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $m) || strlen($dataUrl) > 1500000) {
            throw new \InvalidArgumentException('Format gambar tanda tangan tidak valid atau terlalu besar.');
        }
        $rawPng = base64_decode($m[1], true);
        if (!is_string($rawPng) || strlen($rawPng) < 16 || strlen($rawPng) > 1048576 || substr($rawPng, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            throw new \InvalidArgumentException('Isi berkas PNG tanda tangan tidak valid.');
        }
        $imgInfo = @getimagesizefromstring($rawPng);
        if (!$imgInfo || ($imgInfo['mime'] ?? '') !== 'image/png') {
            throw new \InvalidArgumentException('Gambar tanda tangan bukan format PNG yang sah.');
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
        } else {
            $refType = mb_substr((string)($slot['ref_type'] ?? ('canvas_' . $cfg['route_cetak'] . '_' . $slotKey)), 0, 50);
            $refId = mb_substr($pkVal, 0, 50);
            $signerRole = mb_substr((string)($slot['signer_role'] ?? 'Pasien / Wali'), 0, 48);
            $signedAt = date('Y-m-d H:i:s');
            $hash = hash('sha256', $rawPng . '|' . $refType . '|' . $refId . '|' . bin2hex(random_bytes(8)));
            $filename = 'canvas_' . substr($hash, 0, 24) . '.png';
            $dir = self::getCanvasStorageDir();
            if (!is_dir($dir) || !is_writable($dir)) {
                throw new \RuntimeException('Direktori penyimpanan tanda tangan (uploads/ttd_rme) belum dapat ditulisi server. Hubungi administrator IT.');
            }
            $targetPath = $dir . DIRECTORY_SEPARATOR . $filename;
            if (@file_put_contents($targetPath, $rawPng) === false) {
                throw new \RuntimeException('Gagal menyimpan berkas tanda tangan pasien ke server (uploads/ttd_rme).');
            }
            @chmod($targetPath, 0640);

            $ins = $pdo->prepare("
                INSERT INTO mlite_esignatures
                (ref_type, ref_id, signer_role, signer_id, signer_name, signature_path, signature_hash, chain_hash, signed_at, ip_address, user_agent, legal_basis, audit_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $refType,
                $refId,
                $signerRole,
                'pasien_wali',
                $signerRole,
                $filename,
                $hash,
                $hash,
                $signedAt,
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'MLITE-RME-Canvas'), 0, 250),
                'Persetujuan Pasien / Wali pada Dokumen RME (Permenkes No 24 Tahun 2022)',
                json_encode([
                    'source' => 'cetak_canvas',
                    'template' => $templateFile,
                    'slot_key' => $slotKey,
                    'record_id' => $pkVal,
                    'no_rawat' => $resolvedNoRawat,
                    'signed_at' => $signedAt,
                ], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return [
            'status' => 'success',
            'message' => 'Tanda tangan pasien/wali berhasil disimpan ke dokumen.',
        ];
    }

    /**
     * Bangun blok visual "Pengesahan Elektronik (TTE & TTD)" yang rapi dan kompatibel mPDF/Print
     * untuk formulir lama (auto_stamp => true) saat minimal 1 slot telah ditandatangani.
     */
    public static function buildSignedStampHtml(array $cfg, array $eval, string $instansi): string
    {
        if (empty($cfg['auto_stamp']) || empty($eval['has_any_signed']) || empty($eval['slots'])) {
            return '';
        }

        $signedSlots = array_values(array_filter($eval['slots'], fn($s) => !empty($s['is_signed'])));
        if (empty($signedSlots)) {
            return '';
        }

        $docTitle = htmlspecialchars((string)($cfg['doc_title'] ?? 'Formulir RME'), ENT_QUOTES, 'UTF-8');
        $colCount = min(count($signedSlots), 4);
        $colWidth = (int)floor(100 / max($colCount, 1));
        $chunks = array_chunk($signedSlots, $colCount);

        $rowsHtml = '';
        foreach ($chunks as $chunk) {
            $rowsHtml .= '<tr>';
            foreach ($chunk as $s) {
                $roleLabel = htmlspecialchars((string)($s['signer_role'] ?: $s['label']), ENT_QUOTES, 'UTF-8');
                $signedAtFmt = '';
                if (!empty($s['signed_at'])) {
                    $ts = strtotime((string)$s['signed_at']);
                    $signedAtFmt = $ts ? date('d/m/Y H:i', $ts) : (string)$s['signed_at'];
                }
                $signedAtEsc = htmlspecialchars($signedAtFmt, ENT_QUOTES, 'UTF-8');

                if ($s['kind'] === 'tte') {
                    $hash = (string)($s['signature_hash'] ?? '');
                    $signerName = (string)($s['signer_info'] ?: 'Petugas RS');
                    $qrPayload = \Systems\Lib\TteQrHelper::buildMetadataPayload([
                        'ref_type' => (string)($s['ref_type'] ?? ''),
                        'ref_id' => (string)($eval['record_id'] ?? ''),
                        'signer_role' => (string)($s['signer_role'] ?? ''),
                        'signer_id' => (string)($s['signer_id'] ?? ''),
                        'signer_name' => $signerName,
                        'signature_hash' => $hash,
                        'signed_at' => (string)($s['signed_at'] ?? ''),
                    ], $instansi);
                    $qrUri = \Systems\Lib\TteQrHelper::buildQrDataUri($qrPayload, 3, 2);
                    $nameEsc = htmlspecialchars($signerName, ENT_QUOTES, 'UTF-8');
                    $shortHash = $hash !== '' ? strtoupper(substr($hash, 0, 10)) : '';

                    $imgHtml = $qrUri !== ''
                        ? '<img src="' . $qrUri . '" alt="QR TTE ' . $roleLabel . '" width="54" height="54" style="width:54px;height:54px;display:inline-block;border:1px solid #cbd5e1;padding:2px;background:#ffffff;">'
                        : '<div style="font-size:9px;color:#065f46;font-weight:bold;">[TTE Terverifikasi]</div>';

                    $rowsHtml .= '<td style="width:' . $colWidth . '%;vertical-align:top;text-align:center;padding:6px 8px;border:1px solid #cbd5e1;background:#ffffff;">'
                        . '<div style="font-size:8.5pt;font-weight:bold;color:#0f172a;margin-bottom:4px;">' . $roleLabel . '</div>'
                        . '<div style="margin:2px 0 4px 0;">' . $imgHtml . '</div>'
                        . '<div style="font-size:8.5pt;font-weight:bold;color:#0f172a;">' . $nameEsc . '</div>'
                        . '<div style="font-size:7.5pt;color:#475569;margin-top:2px;">' . ($signedAtEsc !== '' ? $signedAtEsc . ' WITA' : 'TTE Terverifikasi') . '</div>'
                        . ($shortHash !== '' ? '<div style="font-size:7pt;color:#475569;font-family:monospace;">ID: ' . $shortHash . '</div>' : '')
                        . '</td>';
                } else {
                    $cvUri = (string)($s['canvas_data_uri'] ?? '');
                    $imgHtml = ($cvUri !== '' && strpos($cvUri, 'data:image/') === 0)
                        ? '<img src="' . $cvUri . '" alt="Tanda tangan ' . $roleLabel . '" width="120" height="46" style="max-width:120px;max-height:46px;width:auto;height:auto;display:inline-block;">'
                        : '<div style="font-size:9px;color:#065f46;font-weight:bold;">[Sudah Ditandatangani]</div>';

                    $rowsHtml .= '<td style="width:' . $colWidth . '%;vertical-align:top;text-align:center;padding:6px 8px;border:1px solid #cbd5e1;background:#ffffff;">'
                        . '<div style="font-size:8.5pt;font-weight:bold;color:#0f172a;margin-bottom:4px;">' . $roleLabel . '</div>'
                        . '<div style="margin:4px 0;">' . $imgHtml . '</div>'
                        . '<div style="font-size:7.5pt;color:#475569;margin-top:2px;">' . ($signedAtEsc !== '' ? 'Ditandatangani ' . $signedAtEsc . ' WITA' : 'TTD Elektronik Pasien/Wali') . '</div>'
                        . '</td>';
                }
            }
            $pad = $colCount - count($chunk);
            for ($i = 0; $i < $pad; $i++) {
                $rowsHtml .= '<td style="width:' . $colWidth . '%;border:1px solid #cbd5e1;background:#f8fafc;">&nbsp;</td>';
            }
            $rowsHtml .= '</tr>';
        }

        return '<div class="rsgm-auto-tte-stamp" style="max-width:210mm;margin:10px auto 6px auto;page-break-inside:avoid;font-family:Arial,Helvetica,sans-serif;">'
            . '<table style="width:100%;border-collapse:collapse;border:1px solid #94a3b8;background:#ffffff;">'
            . '<tr><td colspan="' . $colCount . '" style="background:#f8fafc;color:#0f172a;border-bottom:1px solid #cbd5e1;padding:5px 8px;font-size:8.5pt;font-weight:bold;">'
            . 'PENGESAHAN ELEKTRONIK DOKUMEN RME (' . $docTitle . ')'
            . '</td></tr>'
            . $rowsHtml
            . '</table></div>';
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
        // Jangan kirim payload data:image canvas besar ke JSON toolbar di HTML
        $slimSlots = [];
        foreach ($eval['slots'] as $s) {
            $slimSlots[] = [
                'slot_key' => $s['slot_key'],
                'kind' => $s['kind'],
                'label' => $s['label'],
                'signer_role' => $s['signer_role'] ?? '',
                'is_signed' => !empty($s['is_signed']),
                'signer_info' => (string)($s['signer_info'] ?? ''),
                'signer_id' => (string)($s['signer_id'] ?? ''),
            ];
        }

        $payload = [
            'template' => $templateFile,
            'doc_title' => $cfg['doc_title'],
            'record_id' => $eval['record_id'],
            'no_rawat' => $eval['no_rawat'],
            'has_saved_row' => $eval['has_saved_row'],
            'slots' => $slimSlots,
            'tte_url' => $tteEndpoint,
            'canvas_url' => $canvasEndpoint,
            'signers_url' => (string)($esignMeta['signers_url'] ?? ''),
            'current_username' => (string)($esignMeta['current_username'] ?? ''),
            'slot_expected_names' => is_array($esignMeta['slot_expected_names'] ?? null) ? $esignMeta['slot_expected_names'] : [],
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
  background: #0f172a;
  color: #f8fafc;
  border-radius: 0 0 10px 10px;
  padding: 10px 14px;
  box-shadow: 0 6px 20px rgba(15, 23, 42, 0.22);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  box-sizing: border-box;
}
.rsgm-csb-left { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.rsgm-csb-title { font-size: 12px; font-weight: 700; letter-spacing: 0.2px; color: #f8fafc; }
.rsgm-csb-sub { font-size: 11px; color: #cbd5e1; }
.rsgm-csb-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.rsgm-csb-btn {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 7px 12px; border-radius: 7px; border: 1px solid transparent;
  font-size: 11.5px; font-weight: 700; cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease;
  line-height: 1.25; font-family: inherit;
}
.rsgm-csb-btn:focus-visible { outline: 2px solid #38bdf8; outline-offset: 2px; }
.rsgm-csb-btn:disabled { opacity: 0.65; cursor: not-allowed; }
.rsgm-csb-btn-tte { background: #1d4ed8; color: #ffffff; border-color: #3b82f6; }
.rsgm-csb-btn-tte:hover { background: #1e40af; }
.rsgm-csb-btn-canvas { background: #0f766e; color: #ffffff; border-color: #14b8a6; }
.rsgm-csb-btn-canvas:hover { background: #115e59; }
.rsgm-csb-btn-signed { background: #ecfdf5; color: #065f46; border-color: #6ee7b7; }
.rsgm-csb-btn-signed:hover { background: #d1fae5; }
.rsgm-csb-btn-vault { background: #15803d; color: #ffffff; border-color: #22c55e; text-decoration: none; }
.rsgm-csb-btn-vault:hover { background: #166534; }
.rsgm-csb-warn {
  background: rgba(245, 158, 11, 0.18); color: #fde68a; border: 1px solid rgba(251, 191, 36, 0.45);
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
  background: #ffffff; color: #0f172a; width: 420px; max-width: 92vw;
  border-radius: 12px; overflow: hidden; box-shadow: 0 24px 48px rgba(0, 0, 0, 0.32);
}
.rsgm-cetak-dialog-head {
  background: #0f172a;
  color: #ffffff; padding: 14px 18px; display: flex; align-items: center; justify-content: space-between;
}
.rsgm-cetak-dialog-body { padding: 18px; }
.rsgm-cetak-label { display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px; }
.rsgm-cetak-input {
  width: 100%; box-sizing: border-box; padding: 10px 12px; font-size: 15px;
  border: 2px solid #94a3b8; border-radius: 8px; text-align: center; letter-spacing: 2px;
  color: #0f172a; background: #ffffff;
}
.rsgm-cetak-input:focus { border-color: #1d4ed8; box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.2); outline: 2px solid transparent; }
.rsgm-cetak-err {
  display: none; margin-top: 8px; padding: 8px 10px; border-radius: 7px;
  background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 12px; font-weight: 600;
}
.rsgm-cetak-dialog-foot {
  padding: 12px 18px; background: #f8fafc; border-top: 1px solid #e2e8f0;
  display: flex; justify-content: flex-end; gap: 8px;
}
.rsgm-cosign-row {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  margin-bottom: 10px;
}
.rsgm-cosign-toggle {
  background: #f8fafc; color: #0f766e; border: 1px solid #99f6e4;
  border-radius: 6px; padding: 6px 10px; font-size: 11.5px; font-weight: 700;
  cursor: pointer; font-family: inherit; width: 100%; text-align: left;
  display: flex; align-items: center; justify-content: space-between;
  transition: background-color 0.15s ease, border-color 0.15s ease;
}
.rsgm-cosign-toggle:hover { background: #f0fdfa; border-color: #14b8a6; }
.rsgm-cosign-toggle:focus-visible { outline: 2px solid #0f766e; outline-offset: 2px; }
.rsgm-cosign-toggle.is-active {
  background: #eff6ff; color: #1d4ed8; border-color: #93c5fd;
}
.rsgm-cosign-badge {
  display: inline-block; margin-top: 5px; padding: 2px 7px; border-radius: 4px;
  font-size: 10.5px; font-weight: 700; background: #dbeafe; color: #1e40af;
  border: 1px solid #93c5fd;
}
.rsgm-cosign-hint {
  display: none; margin-bottom: 10px; padding: 8px 10px; border-radius: 7px;
  background: #fffbeb; border: 1px solid #fcd34d; color: #92400e;
  font-size: 11.5px; line-height: 1.45; font-weight: 600;
}
.rsgm-cosign-hint.is-show { display: block; }
.rsgm-cosign-panel {
  display: none; margin-bottom: 12px; padding: 10px; border-radius: 8px;
  background: #f8fafc; border: 1px solid #cbd5e1;
}
.rsgm-cosign-panel.is-open { display: block; }
.rsgm-cosign-search {
  width: 100%; box-sizing: border-box; padding: 7px 10px; font-size: 12.5px;
  border: 1px solid #94a3b8; border-radius: 6px; color: #0f172a; background: #ffffff;
  margin-bottom: 8px; font-family: inherit;
}
.rsgm-cosign-search:focus { border-color: #0f766e; outline: none; box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.18); }
.rsgm-cosign-list {
  max-height: 156px; overflow-y: auto; border: 1px solid #e2e8f0;
  border-radius: 6px; background: #ffffff;
}
.rsgm-cosign-item {
  width: 100%; text-align: left; background: #ffffff; border: none;
  border-bottom: 1px solid #f1f5f9; padding: 7px 10px; cursor: pointer;
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  font-family: inherit; color: #0f172a;
}
.rsgm-cosign-item:last-child { border-bottom: none; }
.rsgm-cosign-item:hover { background: #f0fdfa; }
.rsgm-cosign-item.is-selected { background: #eff6ff; color: #1d4ed8; font-weight: 700; }
.rsgm-cosign-item-name { font-size: 12px; font-weight: 600; color: #0f172a; }
.rsgm-cosign-item-meta { font-size: 10.5px; color: #475569; white-space: nowrap; }
.rsgm-cosign-empty { padding: 10px; font-size: 11.5px; color: #475569; text-align: center; }
.rsgm-canvas-full {
  position: fixed; inset: 0; z-index: 100600; background: #ffffff;
  display: none; flex-direction: column;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
}
.rsgm-canvas-full.is-open { display: flex; }
@media (prefers-reduced-motion: reduce) {
  .rsgm-csb-btn { transition: none; }
}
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
  bar.setAttribute('role', 'region');
  bar.setAttribute('aria-label', 'Pengesahan dan Tanda Tangan Dokumen');

  var left = document.createElement('div');
  left.className = 'rsgm-csb-left';
  var titleSpan = document.createElement('span');
  titleSpan.className = 'rsgm-csb-title';
  titleSpan.textContent = 'Pengesahan & Tanda Tangan Dokumen';
  left.appendChild(titleSpan);
  var subSpan = document.createElement('span');
  subSpan.className = 'rsgm-csb-sub';
  subSpan.textContent = '| ' + (cfg.doc_title || 'Form RME') + ' | Mode: ' + (cfg.esign_mode_label || 'TTE Internal RS');
  left.appendChild(subSpan);
  bar.appendChild(left);

  var actions = document.createElement('div');
  actions.className = 'rsgm-csb-actions';

  if (cfg.vault_doc && cfg.vault_doc.download_url) {
    var vLink = document.createElement('a');
    vLink.href = cfg.vault_doc.download_url;
    vLink.target = '_blank';
    vLink.rel = 'noopener noreferrer';
    vLink.className = 'rsgm-csb-btn rsgm-csb-btn-vault';
    vLink.textContent = 'Unduh PDF Tersertifikasi (v' + (cfg.vault_doc.version || 1) + ')';
    actions.appendChild(vLink);
  }

  if (!cfg.has_saved_row) {
    var warn = document.createElement('div');
    warn.className = 'rsgm-csb-warn';
    warn.setAttribute('role', 'status');
    warn.textContent = 'Simpan formulir terlebih dahulu agar tanda tangan dapat disimpan permanen.';
    actions.appendChild(warn);
  } else {
    cfg.slots.forEach(function(slot) {
      var btn = document.createElement('button');
      btn.type = 'button';
      if (slot.is_signed) {
        btn.className = 'rsgm-csb-btn rsgm-csb-btn-signed';
        btn.textContent = 'Sudah: ' + slot.label + (slot.signer_info ? ' (' + slot.signer_info.substring(0, 22) + ')' : '');
        btn.title = 'Klik untuk tanda tangan ulang atau perbarui';
      } else {
        btn.className = 'rsgm-csb-btn ' + (slot.kind === 'tte' ? 'rsgm-csb-btn-tte' : 'rsgm-csb-btn-canvas');
        btn.textContent = slot.label;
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
  tteOverlay.setAttribute('role', 'dialog');
  tteOverlay.setAttribute('aria-modal', 'true');
  tteOverlay.setAttribute('aria-label', 'Verifikasi Tanda Tangan Elektronik');
  var tteDialog = document.createElement('div');
  tteDialog.className = 'rsgm-cetak-dialog';

  var tteHead = document.createElement('div');
  tteHead.className = 'rsgm-cetak-dialog-head';
  var tteHeadTitle = document.createElement('div');
  tteHeadTitle.style.fontWeight = '700';
  tteHeadTitle.style.fontSize = '14px';
  tteHeadTitle.textContent = 'Verifikasi Tanda Tangan Elektronik (TTE)';
  var tteCloseX = document.createElement('button');
  tteCloseX.type = 'button';
  tteCloseX.textContent = '×';
  tteCloseX.setAttribute('aria-label', 'Tutup dialog verifikasi TTE');
  tteCloseX.style.cssText = 'background:none;border:none;color:#ffffff;font-size:20px;cursor:pointer;line-height:1;padding:2px 6px;';
  tteHead.appendChild(tteHeadTitle);
  tteHead.appendChild(tteCloseX);

  var tteBody = document.createElement('div');
  tteBody.className = 'rsgm-cetak-dialog-body';
  var tteInfo = document.createElement('div');
  tteInfo.style.cssText = 'font-size:12.5px;color:#334155;margin-bottom:10px;line-height:1.5;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;padding:10px 12px;';

  // Panel Co-Signing (TTE Pegawai Lain tanpa logout)
  var coSignWrap = document.createElement('div');
  coSignWrap.style.display = cfg.signers_url ? 'block' : 'none';
  var coSignHint = document.createElement('div');
  coSignHint.className = 'rsgm-cosign-hint';
  coSignWrap.appendChild(coSignHint);
  var coSignRow = document.createElement('div');
  coSignRow.className = 'rsgm-cosign-row';
  var coSignToggleBtn = document.createElement('button');
  coSignToggleBtn.type = 'button';
  coSignToggleBtn.className = 'rsgm-cosign-toggle';
  coSignRow.appendChild(coSignToggleBtn);
  coSignWrap.appendChild(coSignRow);

  var coSignPanel = document.createElement('div');
  coSignPanel.className = 'rsgm-cosign-panel';
  var coSignSearch = document.createElement('input');
  coSignSearch.type = 'text';
  coSignSearch.className = 'rsgm-cosign-search';
  coSignSearch.placeholder = 'Cari nama pegawai atau username...';
  coSignSearch.autocomplete = 'off';
  var coSignList = document.createElement('div');
  coSignList.className = 'rsgm-cosign-list';
  coSignPanel.appendChild(coSignSearch);
  coSignPanel.appendChild(coSignList);
  coSignWrap.appendChild(coSignPanel);

  var tteLabel = document.createElement('label');
  tteLabel.className = 'rsgm-cetak-label';
  tteLabel.htmlFor = 'rsgm-cetak-tte-passphrase';
  tteLabel.textContent = (cfg.esign_mode === 'bsre') ? 'Passphrase BSrE' : 'Kata Sandi Akun';
  var tteInput = document.createElement('input');
  tteInput.id = 'rsgm-cetak-tte-passphrase';
  tteInput.type = 'password';
  tteInput.className = 'rsgm-cetak-input';
  tteInput.placeholder = 'Masukkan kata sandi akun';
  tteInput.autocomplete = 'current-password';
  var tteErr = document.createElement('div');
  tteErr.className = 'rsgm-cetak-err';
  tteErr.setAttribute('role', 'alert');
  tteBody.appendChild(tteInfo);
  tteBody.appendChild(coSignWrap);
  tteBody.appendChild(tteLabel);
  tteBody.appendChild(tteInput);
  tteBody.appendChild(tteErr);

  var tteFoot = document.createElement('div');
  tteFoot.className = 'rsgm-cetak-dialog-foot';
  var tteCancelBtn = document.createElement('button');
  tteCancelBtn.type = 'button';
  tteCancelBtn.className = 'rsgm-csb-btn';
  tteCancelBtn.style.cssText = 'background:#e2e8f0;color:#0f172a;border-color:#cbd5e1;';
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
  var selectedSigner = null;
  var signersCache = null;
  var signersLoading = false;

  function updateTteSignerDisplay() {
    if (!activeTteSlot) return;
    var activeName = selectedSigner ? selectedSigner.display_name : (cfg.user_name || 'Petugas RS');
    var isCoSign = !!(selectedSigner && selectedSigner.username && selectedSigner.username.toLowerCase() !== (cfg.current_username || '').toLowerCase());

    tteInfo.textContent = '';
    var p1 = document.createElement('div');
    p1.textContent = 'Slot: ' + activeTteSlot.label + (activeTteSlot.signer_role ? ' (' + activeTteSlot.signer_role + ')' : '');
    p1.style.fontWeight = '700';
    var p2 = document.createElement('div');
    p2.textContent = 'Penandatangan: ' + activeName + ' | Mode: ' + (cfg.esign_mode_label || 'TTE Internal RS');
    tteInfo.appendChild(p1);
    tteInfo.appendChild(p2);

    if (isCoSign) {
      var badge = document.createElement('div');
      badge.className = 'rsgm-cosign-badge';
      badge.textContent = 'Co-Signing (Pegawai Lain) - Tercatat atas nama ' + activeName;
      tteInfo.appendChild(badge);
    }

    var p3 = document.createElement('div');
    if (cfg.esign_mode === 'bsre') {
      p3.textContent = isCoSign
        ? 'Masukkan Passphrase BSrE milik ' + activeName + ' (tidak disimpan di server). PDF akan ditandatangani tersertifikasi PAdES.'
        : 'Masukkan Passphrase BSrE Anda (tidak disimpan di server). PDF akan ditandatangani tersertifikasi PAdES dan diarsipkan permanen.';
    } else {
      p3.textContent = isCoSign
        ? 'Verifikasi menggunakan kata sandi akun mLITE milik ' + activeName + ' (sesi login Anda tidak berubah).'
        : 'Pastikan isi pratinjau dokumen A4 di belakang sudah benar sebelum membubuhkan TTE.';
    }
    p3.style.cssText = 'color:#b91c1c;margin-top:4px;font-size:11.5px;font-weight:600;';
    tteInfo.appendChild(p3);

    tteLabel.textContent = (cfg.esign_mode === 'bsre')
      ? ('Passphrase BSrE (' + activeName + ')')
      : (isCoSign ? ('Kata Sandi Akun ' + activeName) : 'Kata Sandi Akun');
    tteInput.placeholder = (cfg.esign_mode === 'bsre')
      ? 'Masukkan Passphrase BSrE'
      : (isCoSign ? ('Kata sandi akun ' + selectedSigner.username) : 'Masukkan kata sandi akun');
    tteInput.autocomplete = isCoSign ? 'off' : 'current-password';

    coSignToggleBtn.textContent = '';
    var tLeft = document.createElement('span');
    var tRight = document.createElement('span');
    if (isCoSign) {
      coSignToggleBtn.classList.add('is-active');
      tLeft.textContent = 'Penandatangan: ' + activeName;
      tRight.textContent = 'Ganti / Kembali ke Akun Saya';
    } else {
      coSignToggleBtn.classList.remove('is-active');
      tLeft.textContent = 'Ganti Penandatangan (Pegawai Lain)';
      tRight.textContent = coSignPanel.classList.contains('is-open') ? 'Tutup' : 'Pilih';
    }
    coSignToggleBtn.appendChild(tLeft);
    coSignToggleBtn.appendChild(tRight);
  }

  function renderSignersList(filterText) {
    coSignList.textContent = '';
    if (signersLoading) {
      var ld = document.createElement('div');
      ld.className = 'rsgm-cosign-empty';
      ld.textContent = 'Memuat daftar pegawai...';
      coSignList.appendChild(ld);
      return;
    }
    var list = Array.isArray(signersCache) ? signersCache : [];
    var q = (filterText || '').trim().toLowerCase();
    var filtered = list.filter(function(item) {
      if (!q) return true;
      var hay = ((item.display_name || '') + ' ' + (item.username || '') + ' ' + (item.role || '')).toLowerCase();
      return hay.indexOf(q) !== -1;
    });

    if (selectedSigner) {
      var resetBtn = document.createElement('button');
      resetBtn.type = 'button';
      resetBtn.className = 'rsgm-cosign-item';
      resetBtn.style.background = '#f0fdfa';
      var rName = document.createElement('span');
      rName.className = 'rsgm-cosign-item-name';
      rName.style.color = '#0f766e';
      rName.textContent = 'Kembali ke Akun Saya (' + (cfg.user_name || 'Petugas RS') + ')';
      resetBtn.appendChild(rName);
      resetBtn.addEventListener('click', function() {
        selectedSigner = null;
        coSignPanel.classList.remove('is-open');
        tteErr.style.display = 'none';
        tteInput.value = '';
        updateTteSignerDisplay();
        setTimeout(function() { tteInput.focus(); }, 40);
      });
      coSignList.appendChild(resetBtn);
    }

    if (!filtered.length && q) {
      var em = document.createElement('div');
      em.className = 'rsgm-cosign-empty';
      em.textContent = 'Tidak ada akun yang persis cocok dengan "' + filterText.trim() + '". Hapus teks pencarian atau ketik nama lain.';
      coSignList.appendChild(em);
      return;
    }
    if (!filtered.length) {
      var em0 = document.createElement('div');
      em0.className = 'rsgm-cosign-empty';
      em0.textContent = 'Pegawai tidak ditemukan.';
      coSignList.appendChild(em0);
      return;
    }

    filtered.slice(0, 60).forEach(function(item) {
      var rowBtn = document.createElement('button');
      rowBtn.type = 'button';
      rowBtn.className = 'rsgm-cosign-item';
      var isSel = selectedSigner
        ? (selectedSigner.username.toLowerCase() === item.username.toLowerCase())
        : !!item.is_current;
      if (isSel) {
        rowBtn.classList.add('is-selected');
      }
      var nEl = document.createElement('span');
      nEl.className = 'rsgm-cosign-item-name';
      nEl.textContent = item.display_name + (item.is_current ? ' (Akun Anda)' : '');
      var mEl = document.createElement('span');
      mEl.className = 'rsgm-cosign-item-meta';
      mEl.textContent = item.username + (item.role ? ' | ' + item.role : '');
      rowBtn.appendChild(nEl);
      rowBtn.appendChild(mEl);
      rowBtn.addEventListener('click', function() {
        selectedSigner = item.is_current ? null : {
          username: item.username,
          display_name: item.display_name,
          role: item.role || ''
        };
        coSignPanel.classList.remove('is-open');
        coSignHint.classList.remove('is-show');
        tteErr.style.display = 'none';
        tteInput.value = '';
        updateTteSignerDisplay();
        setTimeout(function() { tteInput.focus(); }, 40);
      });
      coSignList.appendChild(rowBtn);
    });
  }

  function loadSignersIfNeeded() {
    if (!cfg.signers_url || signersCache !== null || signersLoading) {
      renderSignersList(coSignSearch.value);
      return;
    }
    signersLoading = true;
    renderSignersList('');
    fetch(cfg.signers_url, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        signersLoading = false;
        signersCache = (res && res.status === 'success' && Array.isArray(res.signers)) ? res.signers : [];
        renderSignersList(coSignSearch.value);
      })
      .catch(function() {
        signersLoading = false;
        signersCache = [];
        renderSignersList(coSignSearch.value);
      });
  }

  coSignToggleBtn.addEventListener('click', function() {
    var opening = !coSignPanel.classList.contains('is-open');
    if (opening) {
      coSignPanel.classList.add('is-open');
      loadSignersIfNeeded();
      setTimeout(function() { coSignSearch.focus(); }, 40);
    } else {
      coSignPanel.classList.remove('is-open');
    }
    updateTteSignerDisplay();
  });

  coSignSearch.addEventListener('input', function() {
    renderSignersList(coSignSearch.value);
  });

  function openTteModal(slot) {
    activeTteSlot = slot;
    selectedSigner = null;
    coSignPanel.classList.remove('is-open');
    coSignHint.classList.remove('is-show');
    coSignHint.textContent = '';
    coSignSearch.value = '';
    tteErr.style.display = 'none';
    tteInput.value = '';

    var curUserLow = (cfg.user_name || '').trim().toLowerCase();
    var curUidLow = (cfg.current_username || '').trim().toLowerCase();
    var expectedMap = (cfg.slot_expected_names && typeof cfg.slot_expected_names === 'object') ? cfg.slot_expected_names : {};
    var expectedName = (expectedMap[slot.slot_key] || '').trim();
    var expectedLow = expectedName.toLowerCase();

    var alreadySignedOtherTte = false;
    (cfg.slots || []).forEach(function(s) {
      if (s.kind === 'tte' && s.slot_key !== slot.slot_key && s.is_signed) {
        var sUid = (s.signer_id || '').trim().toLowerCase();
        var sName = (s.signer_info || '').trim().toLowerCase();
        if ((curUidLow && sUid && sUid === curUidLow) || (curUserLow && sName && sName === curUserLow)) {
          alreadySignedOtherTte = true;
        }
      }
    });

    var expectedDiffers = false;
    if (expectedLow && curUserLow) {
      var coreExp = expectedLow.replace(/\b(drg|dr|ns|prof|sp|s\.kep|s\.kg|amd\.kep|a\.md\.kep)\b\.?/g, '').replace(/[^a-z0-9 ]/g, ' ').replace(/\s+/g, ' ').trim();
      var coreCur = curUserLow.replace(/\b(drg|dr|ns|prof|sp|s\.kep|s\.kg|amd\.kep|a\.md\.kep)\b\.?/g, '').replace(/[^a-z0-9 ]/g, ' ').replace(/\s+/g, ' ').trim();
      if (coreExp && coreCur && coreCur.indexOf(coreExp) === -1 && coreExp.indexOf(coreCur) === -1) {
        expectedDiffers = true;
      }
    }

    var shouldPromptCoSign = !!(cfg.signers_url && (expectedDiffers || alreadySignedOtherTte));
    if (shouldPromptCoSign) {
      coSignHint.textContent = expectedDiffers
        ? ('Nama pada formulir tercatat "' + expectedName + '". Pilih akun pegawai yang bersangkutan di bawah sebelum memasukkan kata sandi.')
        : 'Akun login Anda sudah menandatangani slot lain pada dokumen ini. Pilih akun pegawai lain di bawah untuk Co-Signing Saksi/Petugas kedua.';
      coSignHint.classList.add('is-show');
      coSignPanel.classList.add('is-open');
      if (expectedDiffers && expectedName) {
        var searchSeed = expectedName.replace(/\b(drg|dr|ns|prof)\b\.?/ig, '').split(',')[0].trim();
        coSignSearch.value = searchSeed || expectedName;
      }
      loadSignersIfNeeded();
    }

    updateTteSignerDisplay();
    tteOverlay.classList.add('is-open');
    setTimeout(function() {
      if (shouldPromptCoSign) {
        coSignSearch.focus();
      } else {
        tteInput.focus();
      }
    }, 60);
  }

  function closeTteModal() {
    if (tteBusy) return;
    tteOverlay.classList.remove('is-open');
  }

  tteCloseX.addEventListener('click', closeTteModal);
  tteCancelBtn.addEventListener('click', closeTteModal);
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && tteOverlay.classList.contains('is-open')) {
      closeTteModal();
    }
  });
  tteInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); submitTte(); }
  });
  tteSubmitBtn.addEventListener('click', submitTte);

  function submitTte() {
    if (tteBusy || !activeTteSlot) return;
    var pwd = (tteInput.value || '').trim();
    if (!pwd) {
      tteErr.textContent = 'Kata sandi verifikasi wajib diisi.';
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
    if (selectedSigner && selectedSigner.username) {
      fd.append('signer_username', selectedSigner.username);
    }

    fetch(cfg.tte_url, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function(r) {
        return r.text().then(function(txt) {
          var parsed = null;
          try { parsed = JSON.parse(txt); } catch (e) {}
          return { ok: r.ok, status: r.status, data: parsed };
        });
      })
      .then(function(out) {
        var res = out.data;
        tteBusy = false;
        tteSubmitBtn.disabled = false;
        tteSubmitBtn.textContent = 'Verifikasi & Bubuhkan TTE';
        if (res && res.status === 'success') {
          if (cfg.reload_url) { window.location.href = cfg.reload_url; } else { window.location.reload(); }
        } else if (out.status === 401 || (res && res.status === 'idle_locked')) {
          tteErr.textContent = (res && res.message) ? res.message : 'Sesi login telah berakhir/terkunci. Silakan login kembali.';
          tteErr.style.display = 'block';
        } else {
          tteErr.textContent = (res && res.message) ? res.message : ('Verifikasi TTE gagal (HTTP ' + out.status + ').');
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
  cvWrap.setAttribute('role', 'dialog');
  cvWrap.setAttribute('aria-modal', 'true');
  cvWrap.setAttribute('aria-label', 'Area Tanda Tangan Pasien atau Wali');

  var cvHead = document.createElement('div');
  cvHead.style.cssText = 'background:#0f172a;color:#ffffff;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;border-bottom:2px solid #0f766e;flex-shrink:0;';
  var cvHeadL = document.createElement('div');
  var cvTitle = document.createElement('div');
  cvTitle.style.cssText = 'font-size:15px;font-weight:700;';
  var cvSub = document.createElement('div');
  cvSub.style.cssText = 'font-size:12px;color:#cbd5e1;margin-top:2px;';
  cvHeadL.appendChild(cvTitle);
  cvHeadL.appendChild(cvSub);
  var cvCancelTop = document.createElement('button');
  cvCancelTop.type = 'button';
  cvCancelTop.className = 'rsgm-csb-btn';
  cvCancelTop.style.cssText = 'background:rgba(255,255,255,0.16);color:#ffffff;border-color:rgba(255,255,255,0.35);padding:8px 14px;';
  cvCancelTop.textContent = 'Batal';
  cvHead.appendChild(cvHeadL);
  cvHead.appendChild(cvCancelTop);

  var cvBody = document.createElement('div');
  cvBody.style.cssText = 'flex:1;padding:16px 20px;background:#f8fafc;display:flex;flex-direction:column;min-height:0;';
  var cvBox = document.createElement('div');
  cvBox.style.cssText = 'flex:1;background:#ffffff;border:2px dashed #64748b;border-radius:10px;position:relative;overflow:hidden;display:flex;';
  var canvas = document.createElement('canvas');
  canvas.style.cssText = 'width:100%;height:100%;touch-action:none;cursor:crosshair;display:block;';
  var cvGuide = document.createElement('div');
  cvGuide.style.cssText = 'position:absolute;bottom:28px;left:10%;right:10%;pointer-events:none;text-align:center;border-bottom:1px dashed #94a3b8;padding-bottom:6px;font-size:12px;color:#475569;font-weight:600;';
  cvGuide.textContent = '( Silakan bubuhkan tanda tangan menggunakan jari, stylus, atau mouse )';
  cvBox.appendChild(canvas);
  cvBox.appendChild(cvGuide);
  cvBody.appendChild(cvBox);

  var cvErr = document.createElement('div');
  cvErr.className = 'rsgm-cetak-err';
  cvErr.setAttribute('role', 'alert');
  cvErr.style.margin = '0 20px 8px 20px';

  var cvFoot = document.createElement('div');
  cvFoot.style.cssText = 'background:#ffffff;border-top:1px solid #e2e8f0;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;';
  var cvClearBtn = document.createElement('button');
  cvClearBtn.type = 'button';
  cvClearBtn.className = 'rsgm-csb-btn';
  cvClearBtn.style.cssText = 'background:#f1f5f9;color:#0f172a;border-color:#94a3b8;padding:10px 18px;font-size:13px;';
  cvClearBtn.textContent = 'Hapus & Ulangi';
  var cvSaveBtn = document.createElement('button');
  cvSaveBtn.type = 'button';
  cvSaveBtn.className = 'rsgm-csb-btn rsgm-csb-btn-vault';
  cvSaveBtn.style.cssText = 'padding:10px 26px;font-size:13.5px;';
  cvSaveBtn.textContent = 'Simpan Tanda Tangan';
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
  var strokePts = [];
  var lastVel = 0;
  var lastWidth = 8.5;
  var ctx = null;

  function setupCanvas() {
    var rect = canvas.getBoundingClientRect();
    var ratio = Math.min(Math.max(window.devicePixelRatio || 1, 1), 2);
    var w = rect.width || (window.innerWidth - 44);
    var h = rect.height || (window.innerHeight - 170);
    canvas.width = Math.floor(w * ratio);
    canvas.height = Math.floor(h * ratio);
    ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.strokeStyle = '#000000';
    ctx.fillStyle = '#000000';
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    strokePts = [];
    lastVel = 0;
    lastWidth = 8.5;
    hasStroke = false;
  }

  function getPt(e) {
    var rect = canvas.getBoundingClientRect();
    var src = (e.touches && e.touches.length) ? e.touches[0] : e;
    return { x: src.clientX - rect.left, y: src.clientY - rect.top, time: Date.now() };
  }

  function startDraw(e) {
    e.preventDefault();
    isDrawing = true;
    lastVel = 0;
    lastWidth = 8.5;
    var pt = getPt(e);
    strokePts = [pt];
    if (ctx) {
      ctx.beginPath();
      ctx.arc(pt.x, pt.y, lastWidth / 2, 0, Math.PI * 2);
      ctx.fill();
      hasStroke = true;
    }
  }
  function moveDraw(e) {
    if (!isDrawing || !ctx || !strokePts.length) return;
    e.preventDefault();
    var pt = getPt(e);
    var prev = strokePts[strokePts.length - 1];
    var dx = pt.x - prev.x;
    var dy = pt.y - prev.y;
    var dist = Math.sqrt(dx * dx + dy * dy);
    if (dist < 1.5) return;

    var dt = Math.max(1, pt.time - prev.time);
    var vel = 0.65 * (dist / dt) + 0.35 * lastVel;
    var targetW = Math.max(4.5, Math.min(11.5, 11.5 - vel * 2.6));
    var curW = lastWidth * 0.55 + targetW * 0.45;

    strokePts.push(pt);
    ctx.beginPath();
    ctx.lineWidth = curW;
    if (strokePts.length >= 3) {
      var p0 = strokePts[strokePts.length - 3];
      var p1 = strokePts[strokePts.length - 2];
      var m1x = (p0.x + p1.x) / 2, m1y = (p0.y + p1.y) / 2;
      var m2x = (p1.x + pt.x) / 2, m2y = (p1.y + pt.y) / 2;
      ctx.moveTo(m1x, m1y);
      ctx.quadraticCurveTo(p1.x, p1.y, m2x, m2y);
    } else {
      ctx.moveTo(prev.x, prev.y);
      ctx.lineTo(pt.x, pt.y);
    }
    ctx.stroke();
    lastVel = vel;
    lastWidth = curW;
    hasStroke = true;
  }
  function endDraw() { isDrawing = false; strokePts = []; }

  canvas.addEventListener('mousedown', startDraw);
  canvas.addEventListener('mousemove', moveDraw);
  window.addEventListener('mouseup', endDraw);
  canvas.addEventListener('touchstart', startDraw, { passive: false });
  canvas.addEventListener('touchmove', moveDraw, { passive: false });
  window.addEventListener('touchend', endDraw);

  function openCanvasModal(slot) {
    activeCanvasSlot = slot;
    cvErr.style.display = 'none';
    cvTitle.textContent = slot.label + ' - ' + (cfg.doc_title || 'Form RME');
    cvSub.textContent = 'Pasien: ' + (cfg.patient_name || '-') + ' (No. RM: ' + (cfg.patient_rm || '-') + ')';
    cvWrap.classList.add('is-open');
    setTimeout(setupCanvas, 50);
  }

  function closeCanvasModal() {
    cvWrap.classList.remove('is-open');
  }

  cvCancelTop.addEventListener('click', closeCanvasModal);
  cvClearBtn.addEventListener('click', function() {
    if (ctx) {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      hasStroke = false;
    }
  });
  function exportTrimmedCanvasPng(srcCanvas) {
    try {
      var w = srcCanvas.width, h = srcCanvas.height;
      var sctx = srcCanvas.getContext('2d');
      var imgData = sctx.getImageData(0, 0, w, h).data;
      var minX = w, minY = h, maxX = -1, maxY = -1;
      for (var y = 0; y < h; y++) {
        var rowOff = y * w * 4;
        for (var x = 0; x < w; x++) {
          if (imgData[rowOff + x * 4 + 3] > 10) {
            if (x < minX) minX = x;
            if (x > maxX) maxX = x;
            if (y < minY) minY = y;
            if (y > maxY) maxY = y;
          }
        }
      }
      if (maxX < minX || maxY < minY) {
        return srcCanvas.toDataURL('image/png');
      }
      var pad = Math.max(12, Math.round(Math.max(maxX - minX, maxY - minY) * 0.06));
      var sx = Math.max(0, minX - pad);
      var sy = Math.max(0, minY - pad);
      var sw = Math.min(w - sx, (maxX - minX + 1) + pad * 2);
      var sh = Math.min(h - sy, (maxY - minY + 1) + pad * 2);
      var maxOutW = 480;
      var scale = sw > maxOutW ? (maxOutW / sw) : 1;
      var outW = Math.max(1, Math.round(sw * scale));
      var outH = Math.max(1, Math.round(sh * scale));
      var outCanvas = document.createElement('canvas');
      outCanvas.width = outW;
      outCanvas.height = outH;
      var octx = outCanvas.getContext('2d');
      octx.imageSmoothingEnabled = true;
      var offsets = [[0, 0], [-0.6, 0], [0.6, 0], [0, -0.6], [0, 0.6]];
      for (var oi = 0; oi < offsets.length; oi++) {
        octx.drawImage(srcCanvas, sx, sy, sw, sh, offsets[oi][0], offsets[oi][1], outW, outH);
      }
      var outImg = octx.getImageData(0, 0, outW, outH);
      var od = outImg.data;
      for (var p = 0; p < od.length; p += 4) {
        if (od[p + 3] > 20) {
          od[p] = 0;
          od[p + 1] = 0;
          od[p + 2] = 0;
          od[p + 3] = Math.min(255, Math.round(od[p + 3] * 2.4));
        }
      }
      octx.putImageData(outImg, 0, 0);
      return outCanvas.toDataURL('image/png');
    } catch (e) {
      return srcCanvas.toDataURL('image/png');
    }
  }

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
    fd.append('signature_data', exportTrimmedCanvasPng(canvas));

    fetch(cfg.canvas_url, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function(r) {
        return r.text().then(function(txt) {
          var parsed = null;
          try { parsed = JSON.parse(txt); } catch (e) {}
          return { ok: r.ok, status: r.status, data: parsed };
        });
      })
      .then(function(out) {
        var res = out.data;
        cvSaveBtn.disabled = false;
        cvSaveBtn.textContent = 'Simpan Tanda Tangan';
        if (res && res.status === 'success') {
          if (cfg.reload_url) { window.location.href = cfg.reload_url; } else { window.location.reload(); }
        } else if (out.status === 401 || (res && res.status === 'idle_locked')) {
          cvErr.textContent = (res && res.message) ? res.message : 'Sesi login telah berakhir/terkunci. Silakan login kembali.';
          cvErr.style.display = 'block';
        } else {
          cvErr.textContent = (res && res.message) ? res.message : ('Gagal menyimpan tanda tangan (HTTP ' + out.status + ').');
          cvErr.style.display = 'block';
        }
      })
      .catch(function() {
        cvSaveBtn.disabled = false;
        cvSaveBtn.textContent = 'Simpan Tanda Tangan';
        cvErr.textContent = 'Terjadi gangguan koneksi saat menyimpan tanda tangan.';
        cvErr.style.display = 'block';
      });
  });

  // Escape key closes active modal (R-26 / R-32)
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      if (tteOverlay.classList.contains('is-open')) {
        closeTteModal();
      } else if (cvWrap.classList.contains('is-open')) {
        closeCanvasModal();
      }
    }
  });
})();
</script>
HTML;
    }
}
