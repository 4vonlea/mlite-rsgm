-- ============================================================================
-- CATATAN PERUBAHAN DATABASE (DATABASE CHANGELOG) - mLITE RSGM
-- ============================================================================

-- --------------------------------------------------------
-- Tabel pendukung cetak hasil laboratorium & respons time
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `detail_cetak_lab` (
  `no_rawat` varchar(17) NOT NULL,
  `tgl_registrasi` varchar(25) DEFAULT '',
  `tgl_periksa` varchar(25) DEFAULT '',
  `saran` varchar(300) NOT NULL DEFAULT '',
  `kesan` varchar(300) NOT NULL DEFAULT '',
  `tgl_selesai` varchar(20) DEFAULT '',
  `tgl_validasi` varchar(20) DEFAULT '',
  `no_lab` varchar(50) DEFAULT '',
  `respons_time` varchar(50) DEFAULT '',
  `jenis_layanan` varchar(50) DEFAULT '',
  `petugas_pelaksana` varchar(100) DEFAULT '',
  PRIMARY KEY (`no_rawat`),
  CONSTRAINT `detail_cetak_lab_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------
-- Tabel pendukung rincian pembayaran kasir rawat jalan & cicilan bertahap
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_billing_rincian` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kd_billing` varchar(100) NOT NULL,
  `no_rawat` varchar(17) NOT NULL,
  `kategori` varchar(50) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `tagihan` double NOT NULL DEFAULT 0,
  `bayar` double NOT NULL DEFAULT 0,
  `sisa` double NOT NULL DEFAULT 0,
  `tgl_billing` date NOT NULL,
  `jam_billing` time NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kd_billing` (`kd_billing`),
  KEY `no_rawat` (`no_rawat`),
  KEY `kategori` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------
-- Kolom No. SIP pada tabel petugas untuk cetak hasil laboratorium & layanan klinis
-- --------------------------------------------------------
ALTER TABLE `petugas` ADD COLUMN `no_sip` varchar(120) NOT NULL DEFAULT '' AFTER `status`;

-- ----------------------------------------------------------------------------
-- PENAMBAHAN KOLOM `catatan` PADA TABEL `mlite_rme_form`
-- ----------------------------------------------------------------------------
-- Tanggal       : 2026-10-27
-- Fitur         : Manajemen Status & Publikasi Formulir RME (Aktif / Nonaktif)
-- Modul         : plugins/form_rme (Manajemen Form RME) & systems/Admin.php
-- Pengembang    : Tim IT RSGM
-- Kegunaan      : Menyimpan alasan penonaktifan formulir saat sedang dilakukan
--                 perbaikan, penambahan isian, atau revisi format cetak.
-- Efek          : Catatan ini akan dimunculkan sebagai notifikasi peringatan jika
--                 user/petugas non-admin mencoba mengakses URL langsung rute formulir
--                 yang sedang berstatus nonaktif (status = 0).
-- ----------------------------------------------------------------------------

ALTER TABLE `mlite_rme_form` 
ADD COLUMN `catatan` TEXT NULL DEFAULT NULL 
COMMENT 'Alasan/catatan penonaktifan atau perbaikan formulir' 
AFTER `deskripsi`;



-- Tabel baru dari form-rme
CREATE TABLE IF NOT EXISTS `rm_ans5_status_anestesi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(20) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `jam` time DEFAULT NULL,
  `diagnosa_prabedah` text DEFAULT NULL,
  `diagnosa_pascabedah` text DEFAULT NULL,
  `status_fisik` varchar(10) DEFAULT NULL,
  `gol_darah` varchar(5) DEFAULT NULL,
  `rh` varchar(5) DEFAULT NULL,
  `bb` varchar(10) DEFAULT NULL,
  `tb` varchar(10) DEFAULT NULL,
  `tindakan` text DEFAULT NULL,
  `dr_anestesi` varchar(150) DEFAULT NULL,
  `kd_dokter_anestesi` varchar(20) DEFAULT NULL,
  `penata_anestesi` varchar(150) DEFAULT NULL,
  `dr_operator` varchar(150) DEFAULT NULL,
  `kd_dokter_operator` varchar(20) DEFAULT NULL,
  `waktu_mulai_pembiusan` varchar(10) DEFAULT NULL,
  `waktu_selesai_pembiusan` varchar(10) DEFAULT NULL,
  `lama_pembiusan` varchar(50) DEFAULT NULL,
  `preinduksi_td_sistolik` varchar(10) DEFAULT NULL,
  `preinduksi_td_diastolik` varchar(10) DEFAULT NULL,
  `preinduksi_nadi` varchar(10) DEFAULT NULL,
  `preinduksi_rr` varchar(10) DEFAULT NULL,
  `preinduksi_suhu` varchar(10) DEFAULT NULL,
  `preinduksi_vas` varchar(10) DEFAULT NULL,
  `grid_data` longtext DEFAULT NULL,
  `masalah` text DEFAULT NULL,
  `prosedur_loading_cairan` text DEFAULT NULL,
  `prosedur_premedikasi` text DEFAULT NULL,
  `prosedur_maintenance` text DEFAULT NULL,
  `jenis_anestesi_general` enum('Y','N') DEFAULT 'N',
  `jenis_anestesi_general_tipe` varchar(100) DEFAULT NULL,
  `jenis_anestesi_regional` enum('Y','N') DEFAULT 'N',
  `jenis_anestesi_regional_tipe` varchar(100) DEFAULT NULL,
  `jenis_anestesi_lain` varchar(255) DEFAULT NULL,
  `jalan_napas_nasal` enum('Y','N') DEFAULT 'N',
  `jalan_napas_facemask` enum('Y','N') DEFAULT 'N',
  `jalan_napas_lma` enum('Y','N') DEFAULT 'N',
  `jalan_napas_orotrakeal` enum('Y','N') DEFAULT 'N',
  `jalan_napas_lain` varchar(255) DEFAULT NULL,
  `posisi_supine` enum('Y','N') DEFAULT 'N',
  `posisi_lateral` enum('Y','N') DEFAULT 'N',
  `posisi_prone` enum('Y','N') DEFAULT 'N',
  `posisi_lithotomi` enum('Y','N') DEFAULT 'N',
  `posisi_lain` varchar(255) DEFAULT NULL,
  `penyulit_pembedahan` text DEFAULT NULL,
  `keadaan_akhir_pembedahan` text DEFAULT NULL,
  `dokter_anestesi_ttd` varchar(150) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`),
  KEY `tanggal` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `rm_bm3_asesmen_pra_bedah_mayor` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) NOT NULL,
  `tanggal_pengkajian` datetime NOT NULL,
  `kd_dokter` varchar(20) NOT NULL,
  `keluhan_utama` text DEFAULT NULL,
  `alergi_obat` varchar(255) DEFAULT NULL,
  `merokok` varchar(50) DEFAULT NULL,
  `riwayat_penyakit` text DEFAULT NULL,
  `keadaan_umum` varchar(100) DEFAULT NULL,
  `kesadaran` varchar(50) DEFAULT NULL,
  `gcs_e` varchar(10) DEFAULT NULL,
  `gcs_v` varchar(10) DEFAULT NULL,
  `gcs_m` varchar(10) DEFAULT NULL,
  `td` varchar(20) DEFAULT NULL,
  `nadi` varchar(20) DEFAULT NULL,
  `pernafasan` varchar(20) DEFAULT NULL,
  `suhu` varchar(20) DEFAULT NULL,
  `spo2` varchar(20) DEFAULT NULL,
  `lokalis_gigi` text DEFAULT NULL,
  `ket_lokalis` text DEFAULT NULL,
  `pemeriksaan_generalis` text DEFAULT NULL,
  `lab_dpl` varchar(255) DEFAULT NULL,
  `lab_hemostatis` varchar(255) DEFAULT NULL,
  `lab_lain` varchar(255) DEFAULT NULL,
  `kesan_lab` text DEFAULT NULL,
  `rad_toraks` varchar(255) DEFAULT NULL,
  `rad_panoramik` varchar(255) DEFAULT NULL,
  `rad_ctscan` varchar(255) DEFAULT NULL,
  `rad_lain` varchar(255) DEFAULT NULL,
  `kesan_rad` text DEFAULT NULL,
  `ekg_dilakukan` varchar(255) DEFAULT NULL,
  `kesan_ekg` varchar(255) DEFAULT NULL,
  `penunjang_lain` varchar(255) DEFAULT NULL,
  `kesan_penunjang_lain` varchar(255) DEFAULT NULL,
  `diagnosis_pra_bedah` text DEFAULT NULL,
  `rencana_operasi` text DEFAULT NULL,
  `rencana_anestesi` varchar(50) DEFAULT NULL,
  `evaluasi_masalah` text DEFAULT NULL,
  `evaluasi_potensi` text DEFAULT NULL,
  `evaluasi_antisipasi` text DEFAULT NULL,
  `rencana_kerja_terapi` text DEFAULT NULL,
  `catatan_penting` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`),
  KEY `kd_dokter` (`kd_dokter`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `rm_bm5_checklist_keselamatan_operasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(20) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `jam` time DEFAULT NULL,

  -- SIGN IN (Sebelum Induksi)
  `sign_in_tanggal` date DEFAULT NULL,
  `sign_in_jam` varchar(10) DEFAULT NULL,
  `sign_in_identitas` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_in_informed_consent` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_in_tanda_operasi` enum('Ya','Tidak Diperlukan') DEFAULT 'Ya',
  `sign_in_riwayat_alergi` enum('Ya','Tidak') DEFAULT 'Tidak',
  `sign_in_alergi_ket` varchar(255) DEFAULT NULL,
  `sign_in_persiapan_alat` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_in_pemeriksaan_penunjang` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_in_dr_operator` varchar(150) DEFAULT NULL,
  `sign_in_perawat` varchar(150) DEFAULT NULL,

  -- TIME OUT (Sebelum Insisi)
  `time_out_tanggal` date DEFAULT NULL,
  `time_out_jam` varchar(10) DEFAULT NULL,
  `time_out_perkenalan_tim` enum('Ya','Tidak') DEFAULT 'Ya',
  `time_out_konfirmasi_pasien` enum('Ya','Tidak') DEFAULT 'Ya',
  `time_out_antibiotik_profilaksis` enum('Ya','Tidak Perlu') DEFAULT 'Ya',
  `time_out_tindakan_kritis` enum('Ya','Tidak') DEFAULT 'Ya',
  `time_out_estimasi_waktu` varchar(100) DEFAULT NULL,
  `time_out_antisipasi_perdarahan` varchar(255) DEFAULT NULL,
  `time_out_sterilitas` enum('Ya','Tidak') DEFAULT 'Ya',
  `time_out_masalah_peralatan` varchar(255) DEFAULT NULL,
  `time_out_hasil_radiologi` enum('Ya','Tidak Diperlukan') DEFAULT 'Ya',
  `time_out_dr_operator` varchar(150) DEFAULT NULL,
  `time_out_perawat` varchar(150) DEFAULT NULL,

  -- SIGN OUT (Sebelum Pasien Meninggalkan Ruang Operasi)
  `sign_out_tanggal` date DEFAULT NULL,
  `sign_out_jam` varchar(10) DEFAULT NULL,
  `sign_out_konfirmasi_tindakan` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_out_nama_tindakan` varchar(255) DEFAULT NULL,
  `sign_out_kelengkapan_alat` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_out_pelabelan_spesimen` enum('Ya','Tidak','Tidak Ada') DEFAULT 'Ya',
  `sign_out_masalah_peralatan` varchar(255) DEFAULT NULL,
  `sign_out_rencana_kontrol` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_out_komplikasi_tindakan` enum('Ya','Tidak') DEFAULT 'Ya',
  `sign_out_dr_operator` varchar(150) DEFAULT NULL,
  `sign_out_perawat` varchar(150) DEFAULT NULL,

  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`),
  KEY `tanggal` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `rm_bmi3_asesmen_bedah_minor` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(20) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT NULL,
  `tanggal_operasi` date DEFAULT NULL,
  `jam_operasi` time DEFAULT NULL,

  -- Anamnesis
  `jenis_anamnesis` enum('Autoanamnesis','Alloanamnesis') DEFAULT 'Autoanamnesis',
  `anamnesis` text DEFAULT NULL,
  `keluhan_utama` text DEFAULT NULL,

  -- Riwayat Penyakit Pasien
  `rp_hipertensi` enum('0','1') DEFAULT '0',
  `rp_diabetes` enum('0','1') DEFAULT '0',
  `rp_gastritis` enum('0','1') DEFAULT '0',
  `rp_darah` enum('0','1') DEFAULT '0',
  `rp_jantung` enum('0','1') DEFAULT '0',
  `rp_hati` enum('0','1') DEFAULT '0',
  `rp_ginjal` enum('0','1') DEFAULT '0',
  `rp_pengobatan_panjang` enum('0','1') DEFAULT '0',
  `rp_operasi` enum('0','1') DEFAULT '0',
  `rp_alergi_obat` enum('0','1') DEFAULT '0',
  `rp_alergi_makanan` enum('0','1') DEFAULT '0',
  `rp_sistemik_lain` enum('0','1') DEFAULT '0',
  `rp_tidak_ada` enum('0','1') DEFAULT '1',
  `rp_keterangan` varchar(255) DEFAULT NULL,

  -- Riwayat Alergi
  `riwayat_alergi` text DEFAULT NULL,

  -- Riwayat Pengobatan
  `pengobatan_pengencer_darah` enum('0','1') DEFAULT '0',
  `pengobatan_osteoporosis_kanker` enum('0','1') DEFAULT '0',
  `pengobatan_antibiotik` enum('0','1') DEFAULT '0',
  `pengobatan_analgetik` enum('0','1') DEFAULT '0',
  `pengobatan_keterangan` varchar(255) DEFAULT NULL,

  -- Riwayat Penyakit Keluarga
  `rpk_hipertensi` enum('0','1') DEFAULT '0',
  `rpk_diabetes` enum('0','1') DEFAULT '0',
  `rpk_gastritis` enum('0','1') DEFAULT '0',
  `rpk_darah` enum('0','1') DEFAULT '0',
  `rpk_jantung` enum('0','1') DEFAULT '0',
  `rpk_hati` enum('0','1') DEFAULT '0',
  `rpk_ginjal` enum('0','1') DEFAULT '0',
  `rpk_pengobatan_panjang` enum('0','1') DEFAULT '0',
  `rpk_operasi` enum('0','1') DEFAULT '0',
  `rpk_alergi_obat` enum('0','1') DEFAULT '0',
  `rpk_alergi_makanan` enum('0','1') DEFAULT '0',
  `rpk_sistemik_lain` enum('0','1') DEFAULT '0',
  `rpk_tidak_ada` enum('0','1') DEFAULT '1',
  `rpk_keterangan` varchar(255) DEFAULT NULL,

  -- Pemeriksaan Fisik
  `fisik_ekstraoral_check` enum('0','1') DEFAULT '0',
  `fisik_ekstraoral` text DEFAULT NULL,
  `fisik_intraoral_check` enum('0','1') DEFAULT '0',
  `fisik_intraoral` text DEFAULT NULL,

  -- Pemeriksaan Penunjang, Diagnosis, Rencana
  `pemeriksaan_penunjang` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `rencana_tindakan` text DEFAULT NULL,

  -- Dokter Gigi
  `kd_dokter` varchar(20) DEFAULT NULL,
  `nm_dokter` varchar(150) DEFAULT NULL,

  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`),
  KEY `tanggal_operasi` (`tanggal_operasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `rm_penandaan_lokasi_bedah_mulut` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(20) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT NULL,
  `jenis_tindakan` text DEFAULT NULL,
  `gigi_centang` text DEFAULT NULL,
  `markers_anatomi` longtext DEFAULT NULL,
  `gambar_penandaan` longtext DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `jam` time DEFAULT NULL,
  `nama_pasien_keluarga` varchar(150) DEFAULT NULL,
  `hubungan_pasien` varchar(50) DEFAULT 'Pasien',
  `kd_dokter` varchar(20) DEFAULT NULL,
  `nama_dokter` varchar(150) DEFAULT NULL,
  `nama_saksi` varchar(150) DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`),
  KEY `tanggal` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `rm_asesmen_medis_gigi_ugd` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(20) NOT NULL,
  `no_rkm_medis` varchar(20) DEFAULT NULL,
  `nama_pasien` text DEFAULT NULL,
  `jenis_kelamin` text DEFAULT NULL,
  `tanggal_lahir` text DEFAULT NULL,
  `jenis_kasus` text DEFAULT NULL,
  `sumber_data` text DEFAULT NULL,
  `kategori_pasien` text DEFAULT NULL,
  `tanggal_kunjungan` text DEFAULT NULL,
  `pukul_kunjungan` text DEFAULT NULL,
  `triase` text DEFAULT NULL,
  `jam_mulai_triase` text DEFAULT NULL,
  `jam_selesai_triase` text DEFAULT NULL,
  `petugas_triase` text DEFAULT NULL,
  `jn_paten` text DEFAULT NULL,
  `jn_obstruksi_parsial` text DEFAULT NULL,
  `jn_stridor` text DEFAULT NULL,
  `jn_snoring` text DEFAULT NULL,
  `jn_gurgling` text DEFAULT NULL,
  `jn_wheezing` text DEFAULT NULL,
  `jn_obstruksi_total` text DEFAULT NULL,
  `jn_trauma_jalan_napas` text DEFAULT NULL,
  `jn_resiko_aspirasi` text DEFAULT NULL,
  `jn_benda_asing` text DEFAULT NULL,
  `jn_kesimpulan` text DEFAULT NULL,
  `napas_spontan` text DEFAULT NULL,
  `napas_reguler` text DEFAULT NULL,
  `napas_gerakan_dada` text DEFAULT NULL,
  `napas_jejas_dada` text DEFAULT NULL,
  `napas_jejas_kanan` text DEFAULT NULL,
  `napas_jejas_kiri` text DEFAULT NULL,
  `napas_tipe_normal` text DEFAULT NULL,
  `napas_tipe_kussmaul` text DEFAULT NULL,
  `napas_tipe_biot` text DEFAULT NULL,
  `napas_tipe_apneustic` text DEFAULT NULL,
  `napas_tipe_takipnue` text DEFAULT NULL,
  `napas_tipe_hiperventilasi` text DEFAULT NULL,
  `napas_tipe_cheyne_stokes` text DEFAULT NULL,
  `napas_kesimpulan` text DEFAULT NULL,
  `sirk_nadi_irama` text DEFAULT NULL,
  `sirk_nadi_kekuatan` text DEFAULT NULL,
  `sirk_kulit_normal` text DEFAULT NULL,
  `sirk_kulit_jaundice` text DEFAULT NULL,
  `sirk_kulit_berkeringat` text DEFAULT NULL,
  `sirk_kulit_pucat` text DEFAULT NULL,
  `sirk_kulit_sianosis` text DEFAULT NULL,
  `sirk_akral_suhu` text DEFAULT NULL,
  `sirk_akral_lembab` text DEFAULT NULL,
  `sirk_crt` text DEFAULT NULL,
  `sirk_kesimpulan` text DEFAULT NULL,
  `dis_gcs_e` text DEFAULT NULL,
  `dis_gcs_m` text DEFAULT NULL,
  `dis_gcs_v` text DEFAULT NULL,
  `dis_pupil` text DEFAULT NULL,
  `dis_diameter_kanan` text DEFAULT NULL,
  `dis_diameter_kiri` text DEFAULT NULL,
  `dis_refleks_kanan` text DEFAULT NULL,
  `dis_refleks_kiri` text DEFAULT NULL,
  `eks_tidak_kelainan` text DEFAULT NULL,
  `eks_tidak_tampak_jelas` text DEFAULT NULL,
  `eks_deformitas` text DEFAULT NULL,
  `eks_contusio` text DEFAULT NULL,
  `eks_abrasi` text DEFAULT NULL,
  `eks_penetrasi` text DEFAULT NULL,
  `eks_luka_bakar` text DEFAULT NULL,
  `eks_laserasi` text DEFAULT NULL,
  `eks_ekskoriasi` text DEFAULT NULL,
  `keluhan_utama` text DEFAULT NULL,
  `riwayat_penyakit_sekarang` text DEFAULT NULL,
  `riwayat_penyakit_dahulu` text DEFAULT NULL,
  `riwayat_penyakit_keluarga` text DEFAULT NULL,
  `riwayat_alergi` text DEFAULT NULL,
  `riwayat_alergi_ket` text DEFAULT NULL,
  `riwayat_penggunaan_obat` text DEFAULT NULL,
  `rp_menular_hiv` text DEFAULT NULL,
  `rp_menular_tbc` text DEFAULT NULL,
  `rp_menular_hepatitis` text DEFAULT NULL,
  `rp_menular_lainnya` text DEFAULT NULL,
  `rp_menular_lainnya_ket` text DEFAULT NULL,
  `rp_jantung` text DEFAULT NULL,
  `rp_hipertensi` text DEFAULT NULL,
  `rp_diabetes` text DEFAULT NULL,
  `rp_haemophilia` text DEFAULT NULL,
  `rp_ginjal` text DEFAULT NULL,
  `rp_ginjal_ket` text DEFAULT NULL,
  `rp_sistemik_lain` text DEFAULT NULL,
  `rp_sistemik_lain_ket` text DEFAULT NULL,
  `rp_operasi` text DEFAULT NULL,
  `rp_operasi_ket` text DEFAULT NULL,
  `anak_ke` text DEFAULT NULL,
  `anak_dari_saudara` text DEFAULT NULL,
  `anak_umur_lahir` text DEFAULT NULL,
  `anak_cara_lahir` text DEFAULT NULL,
  `anak_cara_lahir_ket` text DEFAULT NULL,
  `anak_kelainan_bawaan` text DEFAULT NULL,
  `anak_kelainan_bawaan_ket` text DEFAULT NULL,
  `imun_bcg` text DEFAULT NULL,
  `imun_campak` text DEFAULT NULL,
  `imun_campak_kali` text DEFAULT NULL,
  `imun_polio` text DEFAULT NULL,
  `imun_polio_kali` text DEFAULT NULL,
  `imun_hepatitis_b` text DEFAULT NULL,
  `imun_hepatitis_b_kali` text DEFAULT NULL,
  `imun_dpt` text DEFAULT NULL,
  `imun_dpt_kali` text DEFAULT NULL,
  `imun_lainnya` text DEFAULT NULL,
  `imun_lainnya_ket` text DEFAULT NULL,
  `imun_lainnya_kali` text DEFAULT NULL,
  `tk_gigi_pertama` text DEFAULT NULL,
  `tk_duduk` text DEFAULT NULL,
  `tk_berjalan` text DEFAULT NULL,
  `tk_bicara` text DEFAULT NULL,
  `tk_membaca` text DEFAULT NULL,
  `geriatri_penglihatan` text DEFAULT NULL,
  `geriatri_pendengaran` text DEFAULT NULL,
  `geriatri_berkemih` text DEFAULT NULL,
  `geriatri_daya_ingat` text DEFAULT NULL,
  `geriatri_bicara` text DEFAULT NULL,
  `geriatri_gigi_palsu` text DEFAULT NULL,
  `geriatri_lainnya` text DEFAULT NULL,
  `geriatri_lainnya_ket` text DEFAULT NULL,
  `keadaan_umum` text DEFAULT NULL,
  `kesadaran` text DEFAULT NULL,
  `td` text DEFAULT NULL,
  `nadi` text DEFAULT NULL,
  `rr` text DEFAULT NULL,
  `saturasi` text DEFAULT NULL,
  `suhu` text DEFAULT NULL,
  `gol_darah` text DEFAULT NULL,
  `bb` text DEFAULT NULL,
  `tb` text DEFAULT NULL,
  `eo_kepala_leher` text DEFAULT NULL,
  `eo_kepala` text DEFAULT NULL,
  `eo_wajah` text DEFAULT NULL,
  `eo_tmj` text DEFAULT NULL,
  `eo_tiroid` text DEFAULT NULL,
  `eo_leher` text DEFAULT NULL,
  `eo_limfe_submandibular_dextra` text DEFAULT NULL,
  `eo_limfe_submandibular_sinistra` text DEFAULT NULL,
  `eo_limfe_submentalis` text DEFAULT NULL,
  `eo_limfe_cervikalis` text DEFAULT NULL,
  `io_elemen_gigi` text DEFAULT NULL,
  `io_gigi_karies` text DEFAULT NULL,
  `io_karies_superfisial` text DEFAULT NULL,
  `io_karies_media` text DEFAULT NULL,
  `io_karies_profunda` text DEFAULT NULL,
  `io_sisa_akar` text DEFAULT NULL,
  `io_perkusi_sakit` text DEFAULT NULL,
  `io_druk_sakit` text DEFAULT NULL,
  `io_diskolorisasi` text DEFAULT NULL,
  `io_palpasi_sakit` text DEFAULT NULL,
  `io_gingiva` text DEFAULT NULL,
  `io_gingiva_normal` text DEFAULT NULL,
  `io_gingiva_hiperemis` text DEFAULT NULL,
  `io_gingiva_resesi` text DEFAULT NULL,
  `io_kalkulus` text DEFAULT NULL,
  `io_luksasi` text DEFAULT NULL,
  `io_luksasi_derajat` text DEFAULT NULL,
  `io_fraktur_mahkota` text DEFAULT NULL,
  `io_fraktur_lokasi` text DEFAULT NULL,
  `io_lainnya` text DEFAULT NULL,
  `io_tes_termal` text DEFAULT NULL,
  `io_tes_kavitas` text DEFAULT NULL,
  `io_tes_penunjang` text DEFAULT NULL,
  `io_kfile_1_kode` text DEFAULT NULL,
  `io_kfile_1_mm` text DEFAULT NULL,
  `io_kfile_2_kode` text DEFAULT NULL,
  `io_kfile_2_mm` text DEFAULT NULL,
  `io_kfile_3_kode` text DEFAULT NULL,
  `io_kfile_3_mm` text DEFAULT NULL,
  `io_kfile_4_kode` text DEFAULT NULL,
  `io_kfile_4_mm` text DEFAULT NULL,
  `io_vitalitas_gigi` text DEFAULT NULL,
  `nyeri_keluhan` text DEFAULT NULL,
  `nyeri_lokasi` text DEFAULT NULL,
  `nyeri_durasi` text DEFAULT NULL,
  `nyeri_frekuensi` text DEFAULT NULL,
  `nyeri_karakteristik` text DEFAULT NULL,
  `nyeri_menjalar` text DEFAULT NULL,
  `nyeri_menjalar_ket` text DEFAULT NULL,
  `nyeri_memberat` text DEFAULT NULL,
  `nyeri_hilang` text DEFAULT NULL,
  `nyeri_tl_edukasi` text DEFAULT NULL,
  `nyeri_tl_terapi` text DEFAULT NULL,
  `nyeri_tl_konsul` text DEFAULT NULL,
  `nyeri_tl_konsul_ke` text DEFAULT NULL,
  `skala_nyeri` text DEFAULT NULL,
  `flacc_wajah` text DEFAULT NULL,
  `flacc_kaki` text DEFAULT NULL,
  `flacc_aktivitas` text DEFAULT NULL,
  `flacc_menangis` text DEFAULT NULL,
  `flacc_consolability` text DEFAULT NULL,
  `penunjang_lab` text DEFAULT NULL,
  `penunjang_rontgen` text DEFAULT NULL,
  `penunjang_lain` text DEFAULT NULL,
  `penunjang_lain_ket` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `diagnosis_banding` text DEFAULT NULL,
  `rencana_tindak_lanjut` text DEFAULT NULL,
  `evaluasi_kontrol` text DEFAULT NULL,
  `evaluasi_kontrol_tgl` text DEFAULT NULL,
  `evaluasi_rujuk` text DEFAULT NULL,
  `evaluasi_rujuk_rs` text DEFAULT NULL,
  `evaluasi_ranap` text DEFAULT NULL,
  `evaluasi_ranap_ruangan` text DEFAULT NULL,
  `tanggal_ttd` text DEFAULT NULL,
  `pukul_ttd` text DEFAULT NULL,
  `kd_dokter` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE IF NOT EXISTS `rm_asesmen_medis_umum_ugd` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(20) NOT NULL,
  `no_rkm_medis` varchar(20) DEFAULT NULL,
  `nama_pasien` text DEFAULT NULL,
  `jenis_kelamin` text DEFAULT NULL,
  `tanggal_lahir` text DEFAULT NULL,
  `jenis_kasus` text DEFAULT NULL,
  `sumber_data` text DEFAULT NULL,
  `kategori_pasien` text DEFAULT NULL,
  `tanggal_kunjungan` text DEFAULT NULL,
  `pukul_kunjungan` text DEFAULT NULL,
  `triase` text DEFAULT NULL,
  `jam_mulai_triase` text DEFAULT NULL,
  `jam_selesai_triase` text DEFAULT NULL,
  `petugas_triase` text DEFAULT NULL,
  `jn_paten` text DEFAULT NULL,
  `jn_obstruksi_parsial` text DEFAULT NULL,
  `jn_stridor` text DEFAULT NULL,
  `jn_snoring` text DEFAULT NULL,
  `jn_gurgling` text DEFAULT NULL,
  `jn_wheezing` text DEFAULT NULL,
  `jn_obstruksi_total` text DEFAULT NULL,
  `jn_trauma_jalan_napas` text DEFAULT NULL,
  `jn_resiko_aspirasi` text DEFAULT NULL,
  `jn_benda_asing` text DEFAULT NULL,
  `jn_kesimpulan` text DEFAULT NULL,
  `napas_spontan` text DEFAULT NULL,
  `napas_reguler` text DEFAULT NULL,
  `napas_gerakan_dada` text DEFAULT NULL,
  `napas_jejas_dada` text DEFAULT NULL,
  `napas_jejas_kanan` text DEFAULT NULL,
  `napas_jejas_kiri` text DEFAULT NULL,
  `napas_tipe_normal` text DEFAULT NULL,
  `napas_tipe_kussmaul` text DEFAULT NULL,
  `napas_tipe_biot` text DEFAULT NULL,
  `napas_tipe_apneustic` text DEFAULT NULL,
  `napas_tipe_takipnue` text DEFAULT NULL,
  `napas_tipe_hiperventilasi` text DEFAULT NULL,
  `napas_tipe_cheyne_stokes` text DEFAULT NULL,
  `napas_kesimpulan` text DEFAULT NULL,
  `sirk_nadi_irama` text DEFAULT NULL,
  `sirk_nadi_kekuatan` text DEFAULT NULL,
  `sirk_kulit_normal` text DEFAULT NULL,
  `sirk_kulit_jaundice` text DEFAULT NULL,
  `sirk_kulit_berkeringat` text DEFAULT NULL,
  `sirk_kulit_pucat` text DEFAULT NULL,
  `sirk_kulit_sianosis` text DEFAULT NULL,
  `sirk_akral_suhu` text DEFAULT NULL,
  `sirk_akral_lembab` text DEFAULT NULL,
  `sirk_crt` text DEFAULT NULL,
  `sirk_kesimpulan` text DEFAULT NULL,
  `dis_gcs_e` text DEFAULT NULL,
  `dis_gcs_m` text DEFAULT NULL,
  `dis_gcs_v` text DEFAULT NULL,
  `dis_pupil` text DEFAULT NULL,
  `dis_diameter_kanan` text DEFAULT NULL,
  `dis_diameter_kiri` text DEFAULT NULL,
  `dis_refleks_kanan` text DEFAULT NULL,
  `dis_refleks_kiri` text DEFAULT NULL,
  `eks_tidak_kelainan` text DEFAULT NULL,
  `eks_tidak_tampak_jelas` text DEFAULT NULL,
  `eks_deformitas` text DEFAULT NULL,
  `eks_contusio` text DEFAULT NULL,
  `eks_abrasi` text DEFAULT NULL,
  `eks_penetrasi` text DEFAULT NULL,
  `eks_luka_bakar` text DEFAULT NULL,
  `eks_laserasi` text DEFAULT NULL,
  `eks_ekskoriasi` text DEFAULT NULL,
  `keluhan_utama` text DEFAULT NULL,
  `riwayat_penyakit_sekarang` text DEFAULT NULL,
  `riwayat_penyakit_dahulu` text DEFAULT NULL,
  `riwayat_penyakit_keluarga` text DEFAULT NULL,
  `riwayat_alergi` text DEFAULT NULL,
  `riwayat_alergi_ket` text DEFAULT NULL,
  `riwayat_penggunaan_obat` text DEFAULT NULL,
  `rp_menular_hiv` text DEFAULT NULL,
  `rp_menular_tbc` text DEFAULT NULL,
  `rp_menular_hepatitis` text DEFAULT NULL,
  `rp_menular_lainnya` text DEFAULT NULL,
  `rp_menular_lainnya_ket` text DEFAULT NULL,
  `rp_jantung` text DEFAULT NULL,
  `rp_hipertensi` text DEFAULT NULL,
  `rp_diabetes` text DEFAULT NULL,
  `rp_haemophilia` text DEFAULT NULL,
  `rp_ginjal` text DEFAULT NULL,
  `rp_ginjal_ket` text DEFAULT NULL,
  `rp_sistemik_lain` text DEFAULT NULL,
  `rp_sistemik_lain_ket` text DEFAULT NULL,
  `rp_operasi` text DEFAULT NULL,
  `rp_operasi_ket` text DEFAULT NULL,
  `anak_ke` text DEFAULT NULL,
  `anak_dari_saudara` text DEFAULT NULL,
  `anak_umur_lahir` text DEFAULT NULL,
  `anak_cara_lahir` text DEFAULT NULL,
  `anak_cara_lahir_ket` text DEFAULT NULL,
  `anak_kelainan_bawaan` text DEFAULT NULL,
  `anak_kelainan_bawaan_ket` text DEFAULT NULL,
  `imun_bcg` text DEFAULT NULL,
  `imun_campak` text DEFAULT NULL,
  `imun_campak_kali` text DEFAULT NULL,
  `imun_polio` text DEFAULT NULL,
  `imun_polio_kali` text DEFAULT NULL,
  `imun_hepatitis_b` text DEFAULT NULL,
  `imun_hepatitis_b_kali` text DEFAULT NULL,
  `imun_dpt` text DEFAULT NULL,
  `imun_dpt_kali` text DEFAULT NULL,
  `imun_lainnya` text DEFAULT NULL,
  `imun_lainnya_ket` text DEFAULT NULL,
  `imun_lainnya_kali` text DEFAULT NULL,
  `tk_gigi_pertama` text DEFAULT NULL,
  `tk_duduk` text DEFAULT NULL,
  `tk_berjalan` text DEFAULT NULL,
  `tk_bicara` text DEFAULT NULL,
  `tk_membaca` text DEFAULT NULL,
  `geriatri_penglihatan` text DEFAULT NULL,
  `geriatri_pendengaran` text DEFAULT NULL,
  `geriatri_berkemih` text DEFAULT NULL,
  `geriatri_daya_ingat` text DEFAULT NULL,
  `geriatri_bicara` text DEFAULT NULL,
  `geriatri_gigi_palsu` text DEFAULT NULL,
  `geriatri_lainnya` text DEFAULT NULL,
  `geriatri_lainnya_ket` text DEFAULT NULL,
  `keadaan_umum` text DEFAULT NULL,
  `kesadaran` text DEFAULT NULL,
  `td` text DEFAULT NULL,
  `nadi` text DEFAULT NULL,
  `rr` text DEFAULT NULL,
  `saturasi` text DEFAULT NULL,
  `suhu` text DEFAULT NULL,
  `gol_darah` text DEFAULT NULL,
  `bb` text DEFAULT NULL,
  `tb` text DEFAULT NULL,
  `sg_kepala` text DEFAULT NULL,
  `sg_mata` text DEFAULT NULL,
  `sg_tht` text DEFAULT NULL,
  `sg_leher` text DEFAULT NULL,
  `sg_thorax` text DEFAULT NULL,
  `sg_abdomen` text DEFAULT NULL,
  `sg_genitalia` text DEFAULT NULL,
  `sg_ekstremitas` text DEFAULT NULL,
  `status_lokalis` text DEFAULT NULL,
  `lokalis_img` text DEFAULT NULL,
  `nyeri_keluhan` text DEFAULT NULL,
  `nyeri_lokasi` text DEFAULT NULL,
  `nyeri_durasi` text DEFAULT NULL,
  `nyeri_frekuensi` text DEFAULT NULL,
  `nyeri_karakteristik` text DEFAULT NULL,
  `nyeri_menjalar` text DEFAULT NULL,
  `nyeri_menjalar_ket` text DEFAULT NULL,
  `nyeri_memberat` text DEFAULT NULL,
  `nyeri_hilang` text DEFAULT NULL,
  `nyeri_tl_edukasi` text DEFAULT NULL,
  `nyeri_tl_terapi` text DEFAULT NULL,
  `nyeri_tl_konsul` text DEFAULT NULL,
  `nyeri_tl_konsul_ke` text DEFAULT NULL,
  `skala_nyeri` text DEFAULT NULL,
  `flacc_wajah` text DEFAULT NULL,
  `flacc_kaki` text DEFAULT NULL,
  `flacc_aktivitas` text DEFAULT NULL,
  `flacc_menangis` text DEFAULT NULL,
  `flacc_consolability` text DEFAULT NULL,
  `penunjang_lab` text DEFAULT NULL,
  `penunjang_rontgen` text DEFAULT NULL,
  `penunjang_lain` text DEFAULT NULL,
  `penunjang_lain_ket` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `diagnosis_banding` text DEFAULT NULL,
  `rencana_tindak_lanjut` text DEFAULT NULL,
  `evaluasi_kontrol` text DEFAULT NULL,
  `evaluasi_kontrol_tgl` text DEFAULT NULL,
  `evaluasi_rujuk` text DEFAULT NULL,
  `evaluasi_rujuk_rs` text DEFAULT NULL,
  `evaluasi_ranap` text DEFAULT NULL,
  `evaluasi_ranap_ruangan` text DEFAULT NULL,
  `tanggal_ttd` text DEFAULT NULL,
  `pukul_ttd` text DEFAULT NULL,
  `kd_dokter` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

-- ----------------------------------------------------------------------------
-- UPDATE KATEGORI FORMULIR UGD PADA TABEL `mlite_rme_form` & `poliklinik`
-- ----------------------------------------------------------------------------
UPDATE `mlite_rme_form` SET `kategori` = 'UGD' WHERE `kode_form` IN ('AKGMU', 'RM.GD 3', 'RM.GD 5', 'RM.GD 6') OR `id` IN (28, 65, 66, 67);
UPDATE `poliklinik` SET `kategori_rme` = 'UGD' WHERE `kd_poli` = 'UGD';

-- --------------------------------------------------------
-- Tabel pendukung obat Program Rujuk Balik (PRB / SRB BPJS)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bridging_srb_bpjs_obat` (
  `no_sep` varchar(40) NOT NULL,
  `no_srb` varchar(10) NOT NULL,
  `kd_obat` varchar(15) NOT NULL,
  `nm_obat` varchar(100) DEFAULT NULL,
  `signa1` varchar(15) DEFAULT NULL,
  `signa2` varchar(15) DEFAULT NULL,
  `jumlah` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`no_sep`,`no_srb`,`kd_obat`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ----------------------------------------------------------------------------
-- Tabel log & arsip penggabungan No. RM duplikat (Opsi A: Soft Archive, MRMIK)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_pasien_merge_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `source_no_rkm_medis` varchar(15) NOT NULL,
  `target_no_rkm_medis` varchar(15) NOT NULL,
  `source_nm_pasien` varchar(100) NOT NULL DEFAULT '',
  `target_nm_pasien` varchar(100) NOT NULL DEFAULT '',
  `reason` text NOT NULL,
  `fill_empty_biodata` tinyint(1) NOT NULL DEFAULT 0,
  `total_rows_moved` int(11) NOT NULL DEFAULT 0,
  `affected_tables_json` longtext DEFAULT NULL,
  `source_snapshot_json` longtext DEFAULT NULL,
  `target_before_json` longtext DEFAULT NULL,
  `merged_by_username` varchar(100) NOT NULL DEFAULT '',
  `merged_by_name` varchar(150) NOT NULL DEFAULT '',
  `merged_by_role` varchar(50) NOT NULL DEFAULT '',
  `ip_address` varchar(64) DEFAULT '',
  `merged_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_source_rm` (`source_no_rkm_medis`),
  KEY `idx_target_rm` (`target_no_rkm_medis`),
  KEY `idx_merged_at` (`merged_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- ----------------------------------------------------------------------------
-- Tabel Audit Log Akses Baca & Cetak e-RM (MRMIK 11 & PMK 24/2022)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_rme_access_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `username` varchar(60) NOT NULL DEFAULT '',
  `fullname` varchar(120) NOT NULL DEFAULT '',
  `user_role` varchar(40) NOT NULL DEFAULT '',
  `action_type` varchar(40) NOT NULL DEFAULT 'VIEW_RIWAYAT',
  `module` varchar(50) NOT NULL DEFAULT '',
  `route` varchar(120) NOT NULL DEFAULT '',
  `no_rkm_medis` varchar(20) NOT NULL DEFAULT '',
  `nm_pasien` varchar(100) NOT NULL DEFAULT '',
  `no_rawat` varchar(30) NOT NULL DEFAULT '',
  `detail` varchar(255) NOT NULL DEFAULT '',
  `ip_address` varchar(45) NOT NULL DEFAULT '',
  `user_agent` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_no_rm` (`no_rkm_medis`),
  KEY `idx_no_rawat` (`no_rawat`),
  KEY `idx_username_action` (`username`, `action_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Tabel Review Kelengkapan Rekam Medis / KLPCM Kualitatif (MRMIK 12)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_klpcm_reviews` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(30) NOT NULL,
  `no_rkm_medis` varchar(20) NOT NULL DEFAULT '',
  `status_review` enum('Lengkap','Belum Lengkap','Perlu Revisi') NOT NULL DEFAULT 'Belum Lengkap',
  `konsistensi_klinis` tinyint(1) NOT NULL DEFAULT 0,
  `kejelasan_catatan` tinyint(1) NOT NULL DEFAULT 0,
  `informed_consent_ok` tinyint(1) NOT NULL DEFAULT 0,
  `skor_kuantitatif` tinyint(3) NOT NULL DEFAULT 0,
  `catatan` text DEFAULT NULL,
  `reviewer_username` varchar(60) NOT NULL DEFAULT '',
  `reviewer_name` varchar(120) NOT NULL DEFAULT '',
  `reviewed_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_no_rawat` (`no_rawat`),
  KEY `idx_status_review` (`status_review`),
  KEY `idx_reviewed_at` (`reviewed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Tabel Kamus Daftar Singkatan & Simbol Terstandar / Do Not Use (MRMIK 2.1)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_mrmik_singkatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(50) NOT NULL,
  `kepanjangan` varchar(255) NOT NULL,
  `jenis` enum('diperbolehkan','dilarang','simbol') NOT NULL DEFAULT 'diperbolehkan',
  `kategori` varchar(60) NOT NULL DEFAULT 'Umum',
  `alternatif_benar` varchar(255) NOT NULL DEFAULT '',
  `keterangan` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(60) NOT NULL DEFAULT 'system',
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_jenis_kategori` (`jenis`, `kategori`),
  KEY `idx_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- ----------------------------------------------------------------------------
-- Tabel Notifikasi Pengembalian & Verifikasi Ulang KLPCM (MRMIK 12)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_klpcm_notifications` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(30) NOT NULL,
  `no_rkm_medis` varchar(20) NOT NULL DEFAULT '',
  `nm_pasien` varchar(100) NOT NULL DEFAULT '',
  `target_username` varchar(60) NOT NULL,
  `target_name` varchar(120) NOT NULL DEFAULT '',
  `notif_type` enum('RETURNED_TO_PPA','RESUBMITTED_TO_RM') NOT NULL DEFAULT 'RETURNED_TO_PPA',
  `status_review` varchar(40) NOT NULL DEFAULT 'Perlu Revisi',
  `message` text DEFAULT NULL,
  `due_at` datetime DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `is_resolved` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` varchar(60) NOT NULL DEFAULT '',
  `created_by_name` varchar(120) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_target_active` (`target_username`, `is_resolved`, `created_at`),
  KEY `idx_no_rawat` (`no_rawat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Index performa Web Service Mobile JKN (mencegah timeout 2s pada GetStatus/GetSisa/GetAntrean)
-- ----------------------------------------------------------------------------
ALTER TABLE `mlite_antrian_referensi`
  ADD INDEX `idx_antref_kodebooking` (`kodebooking`),
  ADD INDEX `idx_antref_ref_tgl` (`nomor_referensi`, `tanggal_periksa`),
  ADD INDEX `idx_antref_kartu_tgl` (`nomor_kartu`, `tanggal_periksa`);
ALTER TABLE `reg_periksa`
  ADD INDEX `idx_reg_tgl_poli_dokter` (`tgl_registrasi`, `kd_poli`, `kd_dokter`);
ALTER TABLE `booking_registrasi`
  ADD INDEX `idx_book_tgl_poli_dokter` (`tanggal_periksa`, `kd_poli`, `kd_dokter`);
ALTER TABLE `bridging_sep`
  ADD INDEX `idx_bsep_no_rujukan` (`no_rujukan`);


-- ============================================================
-- MIGRASI 8 FORMULIR RME BARU (MERGE form-rme 15 DESEMBER 2026)
-- ============================================================
-- Tabel Lampiran - Lembar Penjelasan Perkiraan Biaya dan Hak Kelas Rawat Inap
CREATE TABLE IF NOT EXISTS `rm_lampiran_penjelasan_perkiraan_biaya` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `tanggal_jam` varchar(40) DEFAULT '',
  `jenis_penjaminan` varchar(50) DEFAULT '',
  `penjaminan_lainnya` varchar(100) DEFAULT '',
  `pilihan_kelas_kamar` varchar(30) DEFAULT '',
  `tarif_kamar_per_malam` double DEFAULT 0,
  `perkiraan_lama_rawat` int(11) DEFAULT 0,
  `perkiraan_biaya_kamar` double DEFAULT 0,
  `perkiraan_biaya_tindakan` double DEFAULT 0,
  `perkiraan_biaya_obat` double DEFAULT 0,
  `perkiraan_biaya_pemeriksaan` double DEFAULT 0,
  `perkiraan_biaya_lainnya` double DEFAULT 0,
  `total_perkiraan_biaya` double DEFAULT 0,
  `bpjs_status_kepesertaan` varchar(30) DEFAULT '',
  `bpjs_segmen` varchar(50) DEFAULT '',
  `bpjs_segmen_lainnya` varchar(100) DEFAULT '',
  `bpjs_hak_kelas` varchar(40) DEFAULT '',
  `bpjs_kris_ketentuan` varchar(100) DEFAULT '',
  `bpjs_kelas_penempatan` varchar(50) DEFAULT '',
  `bpjs_pilihan_pasien` varchar(60) DEFAULT '',
  `bpjs_pilihan_lainnya` varchar(100) DEFAULT '',
  `konfirmasi_tgljam` varchar(40) DEFAULT '',
  `nip_petugas_admisi` varchar(20) DEFAULT '',
  `nama_petugas_admisi` varchar(100) DEFAULT '',
  `ttd_petugas_admisi` longtext DEFAULT NULL,
  `nama_pasien_keluarga` varchar(100) DEFAULT '',
  `hubungan_keluarga` varchar(50) DEFAULT '',
  `ttd_pasien_keluarga` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel ICU - Formulir Penilaian Kriteria Masuk dan Keluar Ruang Rawat Intensif (ICU)
CREATE TABLE IF NOT EXISTS `rm_icu_kriteria_masuk` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `jk` varchar(5) DEFAULT '',
  `tgl_lahir` varchar(20) DEFAULT '',
  `tgl_jam_penilaian` varchar(40) DEFAULT '',
  `asal_unit` varchar(30) DEFAULT '',
  `asal_unit_lainnya` varchar(100) DEFAULT '',
  `dpjp` varchar(100) DEFAULT '',
  `dokter_penilai_icu` varchar(100) DEFAULT '',
  `diagnosis_utama` text DEFAULT NULL,
  `kesadaran` varchar(50) DEFAULT '',
  `td_sistolik` varchar(15) DEFAULT '',
  `td_diastolik` varchar(15) DEFAULT '',
  `gcs_e` varchar(10) DEFAULT '',
  `gcs_v` varchar(10) DEFAULT '',
  `gcs_m` varchar(10) DEFAULT '',
  `gcs_total` varchar(10) DEFAULT '',
  `map` varchar(15) DEFAULT '',
  `frekuensi_napas` varchar(15) DEFAULT '',
  `nadi` varchar(15) DEFAULT '',
  `spo2` varchar(15) DEFAULT '',
  `suhu` varchar(15) DEFAULT '',
  `kebutuhan_oksigen` varchar(10) DEFAULT '',
  `sirkulasi` varchar(20) DEFAULT '',
  `aliran_oksigen` varchar(20) DEFAULT '',
  `vasopresor` varchar(10) DEFAULT '',
  `vasopresor_ket` varchar(100) DEFAULT '',
  `jalan_napas` varchar(20) DEFAULT '',
  `inotropik` varchar(10) DEFAULT '',
  `inotropik_ket` varchar(100) DEFAULT '',
  `ventilasi` varchar(20) DEFAULT '',
  `skrining_1` tinyint(1) DEFAULT 0,
  `skrining_2` tinyint(1) DEFAULT 0,
  `skrining_3` tinyint(1) DEFAULT 0,
  `skrining_4` tinyint(1) DEFAULT 0,
  `skrining_5` tinyint(1) DEFAULT 0,
  `skrining_6` tinyint(1) DEFAULT 0,
  `skrining_7` tinyint(1) DEFAULT 0,
  `skrining_7_ket` varchar(255) DEFAULT '',
  `news2_total` int(11) DEFAULT 0,
  `news2_skor3_tunggal` varchar(10) DEFAULT '',
  `red_flag_klinis` varchar(10) DEFAULT '',
  `news2_rr` int(11) DEFAULT 0,
  `news2_spo2` int(11) DEFAULT 0,
  `news2_oksigen` int(11) DEFAULT 0,
  `news2_td` int(11) DEFAULT 0,
  `news2_nadi` int(11) DEFAULT 0,
  `news2_kesadaran` int(11) DEFAULT 0,
  `news2_suhu` int(11) DEFAULT 0,
  `news2_skor3_satu_param` varchar(10) DEFAULT '',
  `news2_skala_spo2` varchar(5) DEFAULT '1',
  `rf_1` varchar(10) DEFAULT '',
  `rf_2` varchar(10) DEFAULT '',
  `rf_3` varchar(10) DEFAULT '',
  `rf_4` varchar(10) DEFAULT '',
  `rf_5` varchar(10) DEFAULT '',
  `rf_6` varchar(10) DEFAULT '',
  `rf_7` varchar(10) DEFAULT '',
  `rf_8` varchar(10) DEFAULT '',
  `rf_9` varchar(10) DEFAULT '',
  `rf_10` varchar(10) DEFAULT '',
  `jumlah_red_flag_positif` int(11) DEFAULT 0,
  `prioritas_masuk` varchar(20) DEFAULT '',
  `keputusan_masuk` varchar(50) DEFAULT '',
  `keputusan_lainnya` varchar(150) DEFAULT '',
  `alasan_rencana_asuhan` text DEFAULT NULL,
  `tgl_jam_masuk` varchar(40) DEFAULT '',
  `ketersediaan_tempat` varchar(10) DEFAULT '',
  `persetujuan_dpjp` varchar(10) DEFAULT '',
  `verif_1` tinyint(1) DEFAULT 0,
  `verif_2` tinyint(1) DEFAULT 0,
  `verif_3` tinyint(1) DEFAULT 0,
  `dokter_penilai_nama` varchar(100) DEFAULT '',
  `dokter_penilai_tgljam` varchar(40) DEFAULT '',
  `ttd_dokter_penilai` longtext DEFAULT NULL,
  `dpjp_icu_nama` varchar(100) DEFAULT '',
  `dpjp_icu_tgljam` varchar(40) DEFAULT '',
  `ttd_dpjp_icu` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel ICU - Lembar Penilaian Kriteria Keluar ICU / Transfer ke Rawat Inap
CREATE TABLE IF NOT EXISTS `rm_icu_kriteria_keluar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `jk` varchar(5) DEFAULT '',
  `tgl_lahir` varchar(20) DEFAULT '',
  `tgl_jam_evaluasi` varchar(40) DEFAULT '',
  `lama_perawatan_icu` varchar(40) DEFAULT '',
  `tujuan_transfer` varchar(100) DEFAULT '',
  `diagnosis_masalah_aktif` text DEFAULT NULL,
  `f1_status` varchar(10) DEFAULT '', `f1_catatan` varchar(200) DEFAULT '',
  `f2_status` varchar(10) DEFAULT '', `f2_catatan` varchar(200) DEFAULT '',
  `f3_status` varchar(10) DEFAULT '', `f3_catatan` varchar(200) DEFAULT '',
  `f4_status` varchar(10) DEFAULT '', `f4_catatan` varchar(200) DEFAULT '',
  `f5_status` varchar(10) DEFAULT '', `f5_catatan` varchar(200) DEFAULT '',
  `f6_status` varchar(10) DEFAULT '', `f6_catatan` varchar(200) DEFAULT '',
  `f7_status` varchar(10) DEFAULT '', `f7_catatan` varchar(200) DEFAULT '',
  `f8_status` varchar(10) DEFAULT '', `f8_catatan` varchar(200) DEFAULT '',
  `f9_status` varchar(10) DEFAULT '', `f9_catatan` varchar(200) DEFAULT '',
  `d1_status` varchar(10) DEFAULT '', `d1_catatan` varchar(200) DEFAULT '',
  `d2_td_sis` varchar(15) DEFAULT '', `d2_td_dias` varchar(15) DEFAULT '', `d2_map` varchar(15) DEFAULT '', `d2_nadi` varchar(15) DEFAULT '',
  `d2_status` varchar(10) DEFAULT '', `d2_catatan` varchar(200) DEFAULT '',
  `d3_status` varchar(10) DEFAULT '', `d3_catatan` varchar(200) DEFAULT '',
  `d4_rr` varchar(15) DEFAULT '', `d4_spo2` varchar(15) DEFAULT '', `d4_o2` varchar(30) DEFAULT '',
  `d4_status` varchar(10) DEFAULT '', `d4_catatan` varchar(200) DEFAULT '',
  `d5_status` varchar(10) DEFAULT '', `d5_catatan` varchar(200) DEFAULT '',
  `d6_gcs_e` varchar(10) DEFAULT '', `d6_gcs_v` varchar(10) DEFAULT '', `d6_gcs_m` varchar(10) DEFAULT '',
  `d6_status` varchar(10) DEFAULT '', `d6_catatan` varchar(200) DEFAULT '',
  `d7_hb` varchar(15) DEFAULT '', `d7_status` varchar(10) DEFAULT '', `d7_catatan` varchar(200) DEFAULT '',
  `d8_diuresis` varchar(20) DEFAULT '', `d8_status` varchar(10) DEFAULT '', `d8_catatan` varchar(200) DEFAULT '',
  `d9_status` varchar(10) DEFAULT '', `d9_catatan` varchar(200) DEFAULT '',
  `d10_news2` varchar(15) DEFAULT '', `d10_tgljam` varchar(40) DEFAULT '',
  `d10_status` varchar(10) DEFAULT '', `d10_catatan` varchar(200) DEFAULT '',
  `d11_status` varchar(10) DEFAULT '', `d11_catatan` varchar(200) DEFAULT '',
  `g_pertimbangan_1` tinyint(1) DEFAULT 0,
  `g_pertimbangan_2` tinyint(1) DEFAULT 0,
  `g_pertimbangan_3` tinyint(1) DEFAULT 0,
  `g_pertimbangan_4` tinyint(1) DEFAULT 0,
  `g_pertimbangan_lainnya` varchar(150) DEFAULT '',
  `keputusan_keluar` varchar(50) DEFAULT '',
  `alasan_masalah_dipantau` text DEFAULT NULL,
  `mon_ttv_jam` varchar(15) DEFAULT '',
  `mon_news2_jam` varchar(15) DEFAULT '',
  `mon_target_spo2` varchar(20) DEFAULT '',
  `tanda_bahaya_eskalasi` text DEFAULT NULL,
  `rencana_terapi_tindakan` text DEFAULT NULL,
  `h_verif_1` tinyint(1) DEFAULT 0,
  `h_verif_2` tinyint(1) DEFAULT 0,
  `h_verif_3` tinyint(1) DEFAULT 0,
  `dpjp_keluar_nama` varchar(100) DEFAULT '',
  `dpjp_keluar_tgljam` varchar(40) DEFAULT '',
  `ttd_dpjp_keluar` longtext DEFAULT NULL,
  `petugas_penerima_nama` varchar(100) DEFAULT '',
  `petugas_penerima_tgljam` varchar(40) DEFAULT '',
  `ttd_petugas_penerima` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel Ruang Isolasi - Formulir Penilaian Kriteria Masuk Ruang Isolasi
CREATE TABLE IF NOT EXISTS `rm_kriteria_masuk_isolasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `jk` varchar(5) DEFAULT '',
  `tgl_lahir` varchar(20) DEFAULT '',
  `tgl_jam` varchar(40) DEFAULT '',
  `asal_unit` varchar(40) DEFAULT '',
  `dpjp` varchar(100) DEFAULT '',
  `dokter_penilai` varchar(100) DEFAULT '',
  `diagnosis_gigi_mulut` varchar(255) DEFAULT '',
  `diagnosis_infeksi` varchar(255) DEFAULT '',
  `status_diagnosis_infeksi` varchar(30) DEFAULT '',
  `kesadaran` varchar(50) DEFAULT '',
  `td` varchar(30) DEFAULT '',
  `gcs` varchar(30) DEFAULT '',
  `nadi` varchar(20) DEFAULT '',
  `rr` varchar(20) DEFAULT '',
  `suhu` varchar(20) DEFAULT '',
  `spo2` varchar(20) DEFAULT '',
  `kebutuhan_oksigen` varchar(10) DEFAULT '',
  `jalan_napas` varchar(20) DEFAULT '',
  `aliran_oksigen` varchar(20) DEFAULT '',
  `skor_ews` varchar(20) DEFAULT '',
  `red_flag_status` varchar(10) DEFAULT '',
  `jam_penilaian_ews` varchar(30) DEFAULT '',
  `detail_json` longtext DEFAULT NULL,
  `keputusan_masuk` varchar(50) DEFAULT '',
  `alasan_jenis_ruang` varchar(255) DEFAULT '',
  `jam_masuk` varchar(30) DEFAULT '',
  `target_evaluasi` varchar(50) DEFAULT '',
  `edukasi_sbar_rme` tinyint(1) DEFAULT 0,
  `dokter_penilai_nama` varchar(100) DEFAULT '',
  `dokter_penilai_jam` varchar(30) DEFAULT '',
  `ttd_dokter_penilai` longtext DEFAULT NULL,
  `dpjp_nama` varchar(100) DEFAULT '',
  `dpjp_jam` varchar(30) DEFAULT '',
  `ttd_dpjp` longtext DEFAULT NULL,
  `ppi_nama` varchar(100) DEFAULT '',
  `ppi_jam` varchar(30) DEFAULT '',
  `ppi_catatan` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel Ruang Isolasi - Lembar Penilaian Kriteria Keluar Ruang Isolasi
CREATE TABLE IF NOT EXISTS `rm_kriteria_keluar_isolasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `jk` varchar(5) DEFAULT '',
  `tgl_lahir` varchar(20) DEFAULT '',
  `tgl_jam_evaluasi` varchar(40) DEFAULT '',
  `tgl_masuk` varchar(40) DEFAULT '',
  `dpjp` varchar(100) DEFAULT '',
  `diagnosis_rute_transmisi` varchar(255) DEFAULT '',
  `evaluasi_json` longtext DEFAULT NULL,
  `checklist_json` longtext DEFAULT NULL,
  `keputusan_keluar` varchar(80) DEFAULT '',
  `status_kewaspadaan` varchar(30) DEFAULT '',
  `status_kewaspadaan_ket` varchar(150) DEFAULT '',
  `tujuan` varchar(150) DEFAULT '',
  `dasar_keputusan` text DEFAULT NULL,
  `instruksi_target_evaluasi` text DEFAULT NULL,
  `tl_edukasi` tinyint(1) DEFAULT 0,
  `tl_sbar` tinyint(1) DEFAULT 0,
  `tl_cppt` tinyint(1) DEFAULT 0,
  `tl_pembersihan_terminal` tinyint(1) DEFAULT 0,
  `dpjp_nama` varchar(100) DEFAULT '',
  `dpjp_jam` varchar(30) DEFAULT '',
  `ttd_dpjp` longtext DEFAULT NULL,
  `ppi_nama` varchar(100) DEFAULT '',
  `ppi_jam` varchar(30) DEFAULT '',
  `ppi_catatan` text DEFAULT NULL,
  `petugas_penerima_nama` varchar(100) DEFAULT '',
  `petugas_penerima_jam` varchar(30) DEFAULT '',
  `ttd_petugas_penerima` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel RM.RI 05B - Intervensi dan Pengkajian Ulang Nyeri
CREATE TABLE IF NOT EXISTS `rm_ri05b_intervensi_nyeri` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `jk` varchar(5) DEFAULT '',
  `tgl_lahir` varchar(20) DEFAULT '',
  `instalasi_unit` varchar(100) DEFAULT '',
  `records_json` longtext DEFAULT NULL,
  `ttd_perawat` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel Form Dokter Penanggung Jawab Pelayanan (DPJP)
CREATE TABLE IF NOT EXISTS `rm_form_dpjp_pelayanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(17) NOT NULL,
  `no_rkm_medis` varchar(15) DEFAULT '',
  `nama_pasien` varchar(100) DEFAULT '',
  `jk` varchar(5) DEFAULT '',
  `tgl_lahir` varchar(20) DEFAULT '',
  `diagnosa` text DEFAULT NULL,
  `dpjp` varchar(100) DEFAULT '',
  `ttd_dpjp` longtext DEFAULT NULL,
  `tim_dpjp_json` longtext DEFAULT NULL,
  `rawat_dpjp_utama` varchar(100) DEFAULT '',
  `rawat_dpjp_utama_tgl` varchar(30) DEFAULT '',
  `rawat_bersama_json` longtext DEFAULT NULL,
  `peralihan_dpjp_utama` varchar(100) DEFAULT '',
  `ttd_peralihan_utama` longtext DEFAULT NULL,
  `peralihan_dpjp_baru` varchar(100) DEFAULT '',
  `ttd_peralihan_baru` longtext DEFAULT NULL,
  `peralihan_tanggal` varchar(30) DEFAULT '',
  `peralihan_alasan` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `no_rawat` (`no_rawat`),
  KEY `no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabel Form Lembar Observasi Intensive Care Unit (ICU)
CREATE TABLE IF NOT EXISTS `rm_lembar_observasi_icu` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_rawat` varchar(25) NOT NULL,
  `no_rkm_medis` varchar(20) DEFAULT NULL,
  `nama_pasien` varchar(150) DEFAULT NULL,
  `jk` varchar(5) DEFAULT NULL,
  `umur` varchar(30) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `tb` varchar(20) DEFAULT NULL,
  `bb` varchar(20) DEFAULT NULL,
  `tbw` varchar(20) DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `tanggal_mrs` date DEFAULT NULL,
  `tanggal_masuk_icu` date DEFAULT NULL,
  `hari_icu` varchar(20) DEFAULT NULL,
  `golongan_darah` varchar(15) DEFAULT NULL,
  `risiko_jatuh` varchar(30) DEFAULT NULL,
  `diagnosa` text DEFAULT NULL,
  `dpjp` varchar(150) DEFAULT NULL,
  `kiriman_dari` varchar(100) DEFAULT NULL,
  `kelas` varchar(50) DEFAULT NULL,
  `tanggal_observasi` date DEFAULT NULL,
  `jam_mulai` varchar(20) DEFAULT NULL,
  `ruang_bed` varchar(100) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `page1_json` longtext DEFAULT NULL,
  `page2_json` longtext DEFAULT NULL,
  `nama_petugas` varchar(150) DEFAULT NULL,
  `ttd_petugas` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_no_rawat` (`no_rawat`),
  KEY `idx_no_rkm_medis` (`no_rkm_medis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================================
-- Katalog Master & Mapping Unit 8 Formulir Baru (Merge form-rme 15 Des 2026)
-- ============================================================
INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'L_BIAYA_RANAP', 'Lampiran - Lembar Penjelasan Perkiraan Biaya dan Hak Kelas Rawat Inap', 'Ranap', 'pasien,medis,paramedis,rekammedis', 'penjelasanbiayamanage', 'penjelasanbiayaform', 'penjelasanbiayacetak', 'rm_lampiran_penjelasan_perkiraan_biaya', 'Lembar penjelasan perkiraan biaya dan hak kelas rawat inap', '1', 85
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'L_BIAYA_RANAP');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'ICU_MASUK', 'Formulir Penilaian Kriteria Masuk Ruang Rawat Intensif (ICU)', 'Ranap', 'medis', 'icumasukmanage', 'icumasukform', 'icumasukcetak', 'rm_icu_kriteria_masuk', 'Penilaian kriteria masuk ICU dengan NEWS2 dan Red Flag klinis', '1', 86
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'ICU_MASUK');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'ICU_KELUAR', 'Lembar Penilaian Kriteria Keluar ICU / Transfer ke Rawat Inap', 'Ranap', 'medis,paramedis', 'icukeluarmanage', 'icukeluarform', 'icukeluarcetak', 'rm_icu_kriteria_keluar', 'Evaluasi kriteria keluar ICU dan rencana transfer ke rawat inap', '1', 87
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'ICU_KELUAR');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'ISO_MASUK', 'Formulir Penilaian Kriteria Masuk Ruang Isolasi', 'Ranap', 'medis,paramedis', 'isolasimasukmanage', 'isolasimasukform', 'isolasimasukcetak', 'rm_kriteria_masuk_isolasi', 'Penilaian klinis dan transmisi PPI untuk masuk ruang isolasi', '1', 88
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'ISO_MASUK');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'ISO_KELUAR', 'Lembar Penilaian Kriteria Keluar Ruang Isolasi', 'Ranap', 'medis,paramedis', 'isolasikeluarmanage', 'isolasikeluarform', 'isolasikeluarcetak', 'rm_kriteria_keluar_isolasi', 'Evaluasi klinis dan checklist PPI keluar ruang isolasi', '1', 89
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'ISO_KELUAR');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'RI05B', 'RM.RI 05B - Intervensi dan Pengkajian Ulang Nyeri', 'Ranap', 'paramedis,medis', 'ri05bmanage', 'ri05bform', 'ri05bcetak', 'rm_ri05b_intervensi_nyeri', 'Catatan serial intervensi farmakologi/non-farmakologi dan kaji ulang nyeri', '1', 90
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'RI05B');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'DPJP_PELAYANAN', 'Form Dokter Penanggung Jawab Pelayanan (DPJP)', 'Ranap', 'medis', 'formdpjpmanage', 'formdpjpform', 'formdpjpcetak', 'rm_form_dpjp_pelayanan', 'Penetapan DPJP utama, tim dokter ruangan, rawat bersama, dan peralihan DPJP', '1', 91
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'DPJP_PELAYANAN');

INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `target_aktor`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `deskripsi`, `status`, `urutan`)
SELECT 'OBS_ICU', 'Form Lembar Observasi Intensive Care Unit (ICU)', 'Ranap', 'paramedis,medis', 'observasiicumanage', 'observasiicuform', 'observasiicucetak', 'rm_lembar_observasi_icu', 'Lembar observasi ICU 24 jam (hemodinamik, respirasi, balance, APACHE II, BPS, CCPOT)', '1', 92
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `mlite_rme_form` WHERE `kode_form` = 'OBS_ICU');

-- Mapping unit default (RANAP & HCU untuk seluruh 8 form; UGD juga untuk Kriteria Masuk ICU & Isolasi)
INSERT INTO `mlite_rme_unit_form` (`kd_poli`, `form_id`, `status`)
SELECT u.kd_poli, f.id, '1'
FROM `mlite_rme_form` f
JOIN (
    SELECT 'RANAP' AS kd_poli
    UNION ALL SELECT 'HCU'
) u
WHERE f.kode_form IN ('L_BIAYA_RANAP','ICU_MASUK','ICU_KELUAR','ISO_MASUK','ISO_KELUAR','RI05B','DPJP_PELAYANAN','OBS_ICU')
  AND NOT EXISTS (
    SELECT 1 FROM `mlite_rme_unit_form` x WHERE x.kd_poli = u.kd_poli AND x.form_id = f.id
  );

INSERT INTO `mlite_rme_unit_form` (`kd_poli`, `form_id`, `status`)
SELECT 'UGD', f.id, '1'
FROM `mlite_rme_form` f
WHERE f.kode_form IN ('ICU_MASUK','ISO_MASUK')
  AND NOT EXISTS (
    SELECT 1 FROM `mlite_rme_unit_form` x WHERE x.kd_poli = 'UGD' AND x.form_id = f.id
  );

-- =========================================================================
-- KENDALI DOKUMEN, VERSI SK, & RIWAYAT REVISI FORMULIR RME (STARKES MRMIK)
-- Catatan: ensureRmeKategoriSchema() di plugins/form_rme/Admin.php juga
-- otomatis menjalankan migrasi ini saat halaman Manajemen Form RME dibuka.
-- =========================================================================

ALTER TABLE `mlite_rme_form`
  ADD COLUMN `versi_form` VARCHAR(50) NOT NULL DEFAULT '' AFTER `nama_tabel`,
  ADD COLUMN `nomor_sk` VARCHAR(120) NOT NULL DEFAULT '' AFTER `versi_form`,
  ADD COLUMN `tgl_berlaku` DATE NULL DEFAULT NULL AFTER `nomor_sk`,
  ADD COLUMN `ringkasan_revisi` TEXT NULL AFTER `tgl_berlaku`;

CREATE TABLE IF NOT EXISTS `mlite_rme_form_revisi` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `form_id` INT(11) NOT NULL,
  `kode_form` VARCHAR(60) NOT NULL DEFAULT '',
  `versi_lama` VARCHAR(50) NOT NULL DEFAULT '',
  `versi_baru` VARCHAR(50) NOT NULL DEFAULT '',
  `nomor_sk` VARCHAR(120) NOT NULL DEFAULT '',
  `tgl_berlaku` DATE NULL DEFAULT NULL,
  `ringkasan_perubahan` TEXT NULL,
  `diubah_oleh` VARCHAR(60) NOT NULL DEFAULT '',
  `diubah_nama` VARCHAR(150) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_form_id` (`form_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

