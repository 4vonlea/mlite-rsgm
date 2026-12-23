-- ============================================================
-- SCRIPT IMPORT DATABASE MANAJEMEN FORM RME MLITE RSGM
-- Generated: 2026-10-12 10:04:00
-- ============================================================

-- ------------------------------------------------------------
-- 1. PERUBAHAN PADA TABEL `poliklinik` (SIMRS KHANZA)
-- Menambahkan kolom kategori_rme untuk grouping formulir RME
-- ------------------------------------------------------------
ALTER TABLE `poliklinik` ADD COLUMN `kategori_rme` varchar(50) DEFAULT 'Rajal' AFTER `status`;

-- Update pembagian kategori awal poliklinik:
UPDATE `poliklinik` SET `kategori_rme` = 'Bedah' WHERE `kd_poli` IN ('SPBM', 'UBM', 'UBS', 'IBM') OR `nm_poli` LIKE '%bedah%';
UPDATE `poliklinik` SET `kategori_rme` = 'Ranap' WHERE `kd_poli` IN ('RANAP', 'HCU') OR `nm_poli` LIKE '%inap%';
UPDATE `poliklinik` SET `kategori_rme` = 'IGD' WHERE `kd_poli` = 'UGD' OR `nm_poli` LIKE '%darurat%';
UPDATE `poliklinik` SET `kategori_rme` = 'Penunjang' WHERE `kd_poli` IN ('FR', 'IL', 'PSR', 'LD', 'KGRI', 'CSUL', 'UA');
UPDATE `poliklinik` SET `kategori_rme` = 'Rajal' WHERE `kategori_rme` IS NULL OR `kategori_rme` = '';

-- ------------------------------------------------------------
-- Struktur tabel `mlite_rme_form`
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_rme_form` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_form` varchar(50) NOT NULL,
  `nama_form` varchar(255) NOT NULL,
  `kategori` varchar(50) NOT NULL DEFAULT 'Bedah',
  `route_manage` varchar(100) NOT NULL,
  `route_form` varchar(100) NOT NULL,
  `route_cetak` varchar(100) DEFAULT NULL,
  `nama_tabel` varchar(100) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `status` enum('1','0') DEFAULT '1',
  `urutan` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_form` (`kode_form`)
) ENGINE=InnoDB AUTO_INCREMENT=34 DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- Data untuk tabel `mlite_rme_form` (33 baris)
INSERT INTO `mlite_rme_form` VALUES (1,'ANS1','ANS1 - Informasi Tindakan Pembiusan','Bedah','ans1manage','ans1form','ans1cetak','ans1_tindakan_pembiusan',NULL,'1',1),(2,'ANS2','ANS2 - Persetujuan Tindakan Pembiusan','Bedah','ans2manage','ans2form','ans2cetak','ans2_persetujuan_pembiusan',NULL,'1',2),(3,'ANS3','ANS3 - Assesmen Prasedasi / Anestesi','Bedah','ans3manage','ans3form','ans3cetak','ans3_assesmen_prasedasi_anestesi',NULL,'1',3),(4,'ANS4','ANS4 - Rencana Anestesi','Bedah','ans4manage','ans4form','ans4cetak','ans4_rencana_anestesi',NULL,'1',4),(5,'ANS6','ANS6 - Status Post Anestesi','Bedah','ans6manage','ans6form','ans6cetak','ans6_status_post_anestesi',NULL,'1',5),(6,'ANS7','ANS7 - Serah Terima Pasien Pasca Operasi','Bedah','ans7manage','ans7form','ans7cetak','ans7_serah_terima',NULL,'1',6),(7,'BM1','BM1 - Informasi Tindakan Medik Pembedahan','Bedah','bm1manage','bm1form','bm1cetak','bm1_informasi_tindakan',NULL,'1',7),(8,'BM2','BM2 - Persetujuan / Penolakan Tindakan','Bedah','bm2manage','bm2form','bm2cetak','bm2_persetujuan_tindakan',NULL,'1',8),(9,'BM4','BM4 - Laporan Pembedahan Anestesi','Bedah','bm4manage','bm4form','bm4cetak','bm4_laporan_pembedahan',NULL,'1',9),(10,'BMI1','BMI1 - Persetujuan Tindakan Kedokteran (Anestesi Lokal)','Bedah','bmi1manage','bmi1form','bmi1cetak','bmi1_persetujuan_anestesi_lokal',NULL,'1',10),(11,'BMI4','BMI4 - Formulir Pemeriksaan Pra Anestesi Lokal','Bedah','bmi4manage','bmi4form','bmi4cetak','bmi4_pra_anestesi_lokal',NULL,'1',11),(12,'BMI5','BMI5 - Laporan Bedah Minor','Bedah','bmi5manage','bmi5form','bmi5cetak','bmi5_bedah_minor',NULL,'1',12),(13,'APS','Lampiran - Surat Pernyataan Pulang APS','Bedah','pulangapsmanage','pulangapsform','pulangapscetak','surat_pulang_aps',NULL,'1',13),(14,'RI01B','RM.RI 01B - Hak dan Kewajiban Pasien','Ranap','ri01bmanage','ri01bform','ri01bcetak','ri01b_hak_kewajiban_pasien',NULL,'1',14),(15,'RI02','RM.RI 02 - Ringkasan Masuk dan Keluar','Ranap','ri02manage','ri02form','ri02cetak','ri02_ringkasan',NULL,'1',15),(16,'RI03','RM.RI 03 - Serah Terima Pasien Antar Ruangan','Ranap','ri03manage','ri03form','ri03cetak','ri03_serah_terima',NULL,'1',16),(17,'RI04','RM.RI 04 - Transfer Pasien Internal','Ranap','ri04manage','ri04form','ri04cetak','ri04_transfer_internal',NULL,'1',17),(18,'RI09','RM.RI 09 - Form Asesmen Status Fungsional','Ranap','ri09manage','ri09form','ri09cetak','ri09_status_fungsional',NULL,'1',18),(19,'RI11B','RM.RI 11B - Formulir Pemberian Makan Pasien','Ranap','ri11bmanage','ri11bform','ri11bcetak','ri11b_pemberian_makan',NULL,'1',19),(20,'RI14','RM.RI 14 - Rekonsiliasi Obat','Ranap','ri14manage','ri14form','ri14cetak','ri14_rekonsiliasi_obat',NULL,'1',20),(21,'RI15','RM.RI 15 - Formulir Instruksi Medis','Ranap','ri15manage','ri15form','ri15cetak','ri15_instruksi_medis',NULL,'1',21),(22,'RI15A','RM.RI 15A - Daftar Instruksi Medis Farmakologi','Ranap','ri15amanage','ri15aform','ri15acetak','ri15a_instruksi_medis_farmakologi',NULL,'1',22),(23,'RI15B','RM.RI 15B - Jadwal Pemberian Obat (R)','Ranap','ri15bmanage','ri15bform','ri15bcetak','ri15b_jadwal_obat',NULL,'1',23),(24,'RI18','RM.RI 18 - Lembar Edukasi Pasien','Ranap','ri18manage','ri18form','ri18cetak','ri18_edukasi_pasien',NULL,'1',24),(25,'RI19','RM.RI 19 - Perencanaan Pulang Pasien (Discharge Planning)','Ranap','ri19manage','ri19form','ri19cetak','ri19_discharge_planning',NULL,'1',25),(26,'RI20','RM.RI 20 - Resume Pasien Pulang (RI) (R)','Ranap','ri20manage','ri20form','ri20cetak','ri20_resume_pulang',NULL,'1',26),(27,'AMU','Lampiran - Asesmen Medis Umum IRNA','Ranap','amumanage','amuform','amucetak','asesmen_medis_umum_irna',NULL,'1',27),(28,'AKGMU','RM.GD 4 - Asesmen Keperawatan Gigi & Mulut UGD','UGD','akgmumanage','akgmuform','akgmucetak','mlite_penilaian_awal_keperawatan_gigi_igd',NULL,'1',28),(29,'RJ02A','RM.RJ 02A - Hak dan Kewajiban Pasien','Rajal','rj02amanage','rj02aform','rj02acetak','rj02a_hak_kewajiban',NULL,'1',29),(30,'RJ07','RM.RJ 07 - Asesmen Ulang Nyeri','Rajal','rj07manage','rj07form','rj07cetak','rj07_asesmen_ulang_nyeri',NULL,'1',30),(31,'RJ10','RM.RJ 10 - Lembar Edukasi Pasien','Rajal','rj10manage','rj10form','rj10cetak','rj10_edukasi_terintegrasi',NULL,'1',31),(32,'EDUKASI','RM.RJ-10 - Edukasi Pasien & Keluarga Terintegrasi','Rajal','edukasimanage','edukasipasienterform','edukasipasientercetak','edukasi_pasien_terintegrasi',NULL,'1',32),(33,'RJ11','RM.RJ 11 - Pemberian Informasi','Rajal','rj11manage','rj11form','rj11cetak','rj11_pemberian_informasi',NULL,'1',33),(34,'L_INFUS','Lampiran - Pemantauan Cairan Infus','Ranap','cairaninfusmanage','cairaninfusform','cairaninfuscetak','lampiran_cairan_infus',NULL,'1',34),(35,'L_MPPA','Lampiran - Form A Manajer Pelayanan Pasien (MPP)','Ranap','formamppmanage','formamppform','formamppcetak','lampiran_form_a_mpp',NULL,'1',35),(36,'L_MPPB','Lampiran - Form B Catatan Implementasi MPP','Ranap','formbmppmanage','formbmppform','formbmppcetak','lampiran_form_b_mpp',NULL,'1',36),(37,'L_FUNGSI','Lampiran - Form Asesmen Ulang Status Fungsional','Ranap','statusfungsionalulangmanage','statusfungsionalulangform','statusfungsionalulangcetak','lampiran_asesmen_ulang_status_fungsional',NULL,'1',37),(38,'L_NYERI','Lampiran - Intervensi & Pengkajian Ulang Nyeri','Ranap','intervensinyerimanage','intervensinyeriform','intervensinyericetak','lampiran_intervensi_pengkajian_nyeri',NULL,'1',38),(39,'L_PRIVASI','Lampiran - Identifikasi Kebutuhan Privasi Pasien','Ranap','kebutuhanprivasimanage','kebutuhanprivasiform','kebutuhanprivasicetak','lampiran_kebutuhan_privasi_pasien',NULL,'1',39),(40,'L_TINGGAL','Lampiran - Meninggalkan RS Periode Tertentu','Ranap','meninggalkanrsmanage','meninggalkanrsform','meninggalkanrscetak','lampiran_meninggalkan_rs_tertentu',NULL,'1',40),(41,'L_HENTI','Lampiran - Formulir Penghentian Pengobatan','Ranap','penghentianpengobatanmanage','penghentianpengobatanform','penghentianpengobatancetak','lampiran_penghentian_pengobatan',NULL,'1',41),(42,'L_PRMRJ','Lampiran - Profil Ringkas Medis Rawat Jalan (PRMRJ)','Rajal','prmrjmanage','prmrjform','prmrjcetak','lampiran_profil_ringkas_medis_rajal',NULL,'1',42),(43,'L_SKRINING','Lampiran - Formulir Skrining dari Luar RS','Ranap','skriningluarrsmanage','skriningluarrsform','skriningluarrscetak','lampiran_skrining_luar_rs',NULL,'1',43),(44,'L_STABIL','Lampiran - Stabilisasi Pasien Sebelum Transfer','Ranap','stabilisasipasienmanage','stabilisasipasienform','stabilisasipasiencetak','lampiran_stabilisasi_pasien',NULL,'1',44),(45,'L_2OPINION','Lampiran - Surat Permintaan Second Opinion','Ranap','secondopinionmanage','secondopinionform','secondopinioncetak','lampiran_permintaan_second_opinion',NULL,'1',45),(46,'L_PHLEBITIS','Lampiran - Penilaian Kejadian Phlebitis','Ranap','penilaianphlebitismanage','penilaianphlebitisform','penilaianphlebitiscetak','lampiran_penilaian_kejadian_phlebitis',NULL,'1',46),(47,'L_ROHANI','Lampiran - Permintaan Pelayanan Kerohanian','Ranap','pelayanankerohanianmanage','pelayanankerohanianform','pelayanankerohanicetak','lampiran_permintaan_pelayanan_kerohanian',NULL,'1',47),(48,'L_KATETER','Lampiran - Monitoring Pasien Kateter Urine','Ranap','monitoringkateterurinmanage','monitoringkateterurinform','monitoringkateterurincetak','lampiran_monitoring_pasien_kateter_urin',NULL,'1',48),(49,'L_KONSUL','Lampiran - Konsultasi Internal','Ranap','konsultasiinternalmanage','konsultasiinternalform','konsultasiinternalcetak','lampiran_konsultasi_internal',NULL,'1',49),(50,'L_TRANSFER','Lampiran - Monitoring Pasien Selama Transfer','Ranap','monitoringpasienselamatransfermanage','monitoringpasienselamatransferform','monitoringpasienselamatransfercetak','lampiran_monitoring_pasien_selama_transfer',NULL,'1',50),(51,'L_DEKUBITUS','Lampiran - Penilaian Dekubitus','Ranap','penilaiandekubitusmanage','penilaiandekubitusform','penilaiandekubituscetak','lampiran_penilaian_dekubitus',NULL,'1',51),(52,'L_ILO','Lampiran - Penilaian Kejadian Infeksi Luka Operasi (ILO)','Ranap','penilaianilomanage','penilaianiloform','penilaianilocetak','lampiran_penilaian_kejadian_ilo',NULL,'1',52),(53,'L_ISK','Lampiran - Penilaian Kejadian Infeksi Saluran Kemih (ISK)','Ranap','penilaianiskmanage','penilaianiskform','penilaianiskcetak','lampiran_penilaian_kejadian_isk',NULL,'1',53),(54,'L_MENUNGGU','Lampiran - Surat Pernyataan Bersedia Menunggu','Ranap','bersediamenunggumanage','bersediamenungguform','bersediamenunggucetak','lampiran_surat_pernyataan_bersedia_menunggu',NULL,'1',54),(55,'L_TUNDA','Lampiran - Informasi Penundaan dan Kelambatan Pelayanan','Ranap','penundaankelambatanmanage','penundaankelambatanform','penundaankelambatancetak','lampiran_penundaan_kelambatan_pelayanan',NULL,'1',55),(56,'L_SEJUHIV','Lampiran - Persetujuan Untuk Testing HIV','Ranap','persetujuantestinghivmanage','persetujuantestinghivform','persetujuantestinghivcetak','lampiran_persetujuan_testing_hiv',NULL,'1',56),(57,'L_VCT','Lampiran - VCT Pra Testing HIV','Ranap','vctpratestinghivmanage','vctpratestinghivform','vctpratestinghivcetak','lampiran_vct_pra_testing_hiv',NULL,'1',57),(58,'L_RAD','Lampiran - Persetujuan Prosedur Tindakan Radiologi','Rajal','persetujuanradiologimanage','persetujuanradiologiform','persetujuanradiologicetak','lampiran_persetujuan_tindakan_radiologi',NULL,'1',58),(59,'L_EWS','Lampiran - Early Warning System (EWS) Dewasa & Anak','Ranap','ewsmanage','ewsform','ewscetak','lampiran_ews',NULL,'1',59);

-- ------------------------------------------------------------
-- Struktur tabel `mlite_rme_unit_form`
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mlite_rme_unit_form` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kd_poli` varchar(50) NOT NULL,
  `form_id` int(11) NOT NULL,
  `status` enum('1','0') DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `poli_form` (`kd_poli`,`form_id`),
  KEY `idx_kd_poli` (`kd_poli`),
  KEY `idx_form_id` (`form_id`)
) ENGINE=InnoDB AUTO_INCREMENT=189 DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- Data untuk tabel `mlite_rme_unit_form` (188 baris)
INSERT INTO `mlite_rme_unit_form` (`id`, `kd_poli`, `form_id`, `status`) VALUES
('1', 'RANAP', '14', '1'),
('2', 'RANAP', '15', '1'),
('3', 'RANAP', '16', '1'),
('4', 'RANAP', '17', '1'),
('5', 'RANAP', '18', '1'),
('6', 'RANAP', '19', '1'),
('7', 'RANAP', '20', '1'),
('8', 'RANAP', '21', '1'),
('9', 'RANAP', '22', '1'),
('10', 'RANAP', '23', '1'),
('11', 'RANAP', '24', '1'),
('12', 'RANAP', '25', '1'),
('13', 'RANAP', '26', '1'),
('14', 'RANAP', '27', '1'),
('15', 'HCU', '14', '1'),
('16', 'HCU', '15', '1'),
('17', 'HCU', '16', '1'),
('18', 'HCU', '17', '1'),
('19', 'HCU', '18', '1'),
('20', 'HCU', '19', '1'),
('21', 'HCU', '20', '1'),
('22', 'HCU', '21', '1'),
('23', 'HCU', '22', '1'),
('24', 'HCU', '23', '1'),
('25', 'HCU', '24', '1'),
('26', 'HCU', '25', '1'),
('27', 'HCU', '26', '1'),
('28', 'HCU', '27', '1'),
('29', 'IBM', '1', '1'),
('30', 'IBM', '2', '1'),
('31', 'IBM', '3', '1'),
('32', 'IBM', '4', '1'),
('33', 'IBM', '5', '1'),
('34', 'IBM', '6', '1'),
('35', 'IBM', '7', '1'),
('36', 'IBM', '8', '1'),
('37', 'IBM', '9', '1'),
('38', 'IBM', '10', '1'),
('39', 'IBM', '11', '1'),
('40', 'IBM', '12', '1'),
('41', 'IBM', '13', '1'),
('42', 'IKG', '28', '1'),
('43', 'IKG', '29', '1'),
('44', 'IKG', '30', '1'),
('45', 'IKG', '31', '1'),
('46', 'IKG', '32', '1'),
('47', 'IKG', '33', '1'),
('48', 'IKGA', '28', '1'),
('49', 'IKGA', '29', '1'),
('50', 'IKGA', '30', '1'),
('51', 'IKGA', '31', '1'),
('52', 'IKGA', '32', '1'),
('53', 'IKGA', '33', '1'),
('54', 'IOM', '28', '1'),
('55', 'IOM', '29', '1'),
('56', 'IOM', '30', '1'),
('57', 'IOM', '31', '1'),
('58', 'IOM', '32', '1'),
('59', 'IOM', '33', '1'),
('60', 'IORT', '28', '1'),
('61', 'IORT', '29', '1'),
('62', 'IORT', '30', '1'),
('63', 'IORT', '31', '1'),
('64', 'IORT', '32', '1'),
('65', 'IORT', '33', '1'),
('66', 'IP', '28', '1'),
('67', 'IP', '29', '1'),
('68', 'IP', '30', '1'),
('69', 'IP', '31', '1'),
('70', 'IP', '32', '1'),
('71', 'IP', '33', '1'),
('72', 'IPROS', '28', '1'),
('73', 'IPROS', '29', '1'),
('74', 'IPROS', '30', '1'),
('75', 'IPROS', '31', '1'),
('76', 'IPROS', '32', '1'),
('77', 'IPROS', '33', '1'),
('78', 'GER', '28', '1'),
('79', 'GER', '29', '1'),
('80', 'GER', '30', '1'),
('81', 'GER', '31', '1'),
('82', 'GER', '32', '1'),
('83', 'GER', '33', '1'),
('84', 'OD', '28', '1'),
('85', 'OD', '29', '1'),
('86', 'OD', '30', '1'),
('87', 'OD', '31', '1'),
('88', 'OD', '32', '1'),
('89', 'OD', '33', '1'),
('90', 'PGU', '28', '1'),
('91', 'PGU', '29', '1'),
('92', 'PGU', '30', '1'),
('93', 'PGU', '31', '1'),
('94', 'PGU', '32', '1'),
('95', 'PGU', '33', '1'),
('96', 'SPBM', '1', '1'),
('97', 'SPBM', '2', '1'),
('98', 'SPBM', '3', '1'),
('99', 'SPBM', '4', '1'),
('100', 'SPBM', '5', '1'),
('101', 'SPBM', '6', '1'),
('102', 'SPBM', '7', '1'),
('103', 'SPBM', '8', '1'),
('104', 'SPBM', '9', '1'),
('105', 'SPBM', '10', '1'),
('106', 'SPBM', '11', '1'),
('107', 'SPBM', '12', '1'),
('108', 'SPBM', '13', '1'),
('109', 'SPKGA', '28', '1'),
('110', 'SPKGA', '29', '1'),
('111', 'SPKGA', '30', '1'),
('112', 'SPKGA', '31', '1'),
('113', 'SPKGA', '32', '1'),
('114', 'SPKGA', '33', '1'),
('115', 'SPKG', '28', '1'),
('116', 'SPKG', '29', '1'),
('117', 'SPKG', '30', '1'),
('118', 'SPKG', '31', '1'),
('119', 'SPKG', '32', '1'),
('120', 'SPKG', '33', '1'),
('121', 'SPORT', '28', '1'),
('122', 'SPORT', '29', '1'),
('123', 'SPORT', '30', '1'),
('124', 'SPORT', '31', '1'),
('125', 'SPORT', '32', '1'),
('126', 'SPORT', '33', '1'),
('127', 'SPPD', '28', '1'),
('128', 'SPPD', '29', '1'),
('129', 'SPPD', '30', '1'),
('130', 'SPPD', '31', '1'),
('131', 'SPPD', '32', '1'),
('132', 'SPPD', '33', '1'),
('133', 'SPOM', '28', '1'),
('134', 'SPOM', '29', '1'),
('135', 'SPOM', '30', '1'),
('136', 'SPOM', '31', '1'),
('137', 'SPOM', '32', '1'),
('138', 'SPOM', '33', '1'),
('139', 'SPPER', '28', '1'),
('140', 'SPPER', '29', '1'),
('141', 'SPPER', '30', '1'),
('142', 'SPPER', '31', '1'),
('143', 'SPPER', '32', '1'),
('144', 'SPPER', '33', '1'),
('145', 'SPPRO', '28', '1'),
('146', 'SPPRO', '29', '1'),
('147', 'SPPRO', '30', '1'),
('148', 'SPPRO', '31', '1'),
('149', 'SPPRO', '32', '1'),
('150', 'SPPRO', '33', '1'),
('151', 'PU', '28', '1'),
('152', 'PU', '29', '1'),
('153', 'PU', '30', '1'),
('154', 'PU', '31', '1'),
('155', 'PU', '32', '1'),
('156', 'PU', '33', '1'),
('157', 'UBM', '1', '1'),
('158', 'UBM', '2', '1'),
('159', 'UBM', '3', '1'),
('160', 'UBM', '4', '1'),
('161', 'UBM', '5', '1'),
('162', 'UBM', '6', '1'),
('163', 'UBM', '7', '1'),
('164', 'UBM', '8', '1'),
('165', 'UBM', '9', '1'),
('166', 'UBM', '10', '1'),
('167', 'UBM', '11', '1'),
('168', 'UBM', '12', '1'),
('169', 'UBM', '13', '1'),
('170', 'UBS', '1', '1'),
('171', 'UBS', '2', '1'),
('172', 'UBS', '3', '1'),
('173', 'UBS', '4', '1'),
('174', 'UBS', '5', '1'),
('175', 'UBS', '6', '1'),
('176', 'UBS', '7', '1'),
('177', 'UBS', '8', '1'),
('178', 'UBS', '9', '1'),
('179', 'UBS', '10', '1'),
('180', 'UBS', '11', '1'),
('181', 'UBS', '12', '1'),
('182', 'UBS', '13', '1'),
('183', 'UGD', '28', '1'),
('184', 'UGD', '29', '1'),
('185', 'UGD', '30', '1'),
('186', 'UGD', '31', '1'),
('187', 'UGD', '32', '1'),
('188', 'UGD', '33', '1'),
('189', 'RANAP', '59', '1');


-- Penambahan 13 formulir terbaru dari branch form-rme
INSERT INTO `mlite_rme_form` (`kode_form`, `nama_form`, `kategori`, `route_manage`, `route_form`, `route_cetak`, `nama_tabel`, `status`, `target_aktor`, `urutan`) VALUES
('CPPT', 'RM.GD 07 / RM.RI 05 - Catatan Perkembangan Pasien Terintegrasi (CPPT)', 'Ranap', 'cpptmanage', 'cpptform', 'cpptcetak', 'pemeriksaan_ranap', '1', 'medis,paramedis', 68),
('RUJUKAN', 'Lampiran - Formulir Rujukan Komunikasi Antar RS', 'Ranap', 'formulirrujukanmanage', 'formulirrujukanform', 'formulirrujukancetak', 'formulir_rujukan_rs', '1', 'medis,paramedis', 69),
('GC_RANAP', 'RM.RJ 02 - General Consent & Rincian Biaya Rawat Inap', 'Ranap', 'generalconsentmanage', 'generalconsentform', 'generalconsentcetak', 'general_consent_ranap', '1', 'pasien,medis,paramedis', 70),
('KRITERIA_ICU', 'Lampiran - Kriteria Masuk & Keluar Ruang Rawat Intensif (ICU)', 'Ranap', 'kriteriaicumanage', 'kriteriaicuform', 'kriteriaicucetak', 'kriteria_masuk_keluar_icu', '1', 'medis', 71),
('RI04_KEP', 'RM.RI 04 - Asesmen Keperawatan Rawat Inap', 'Ranap', 'rikeperawatanmanage', 'rikeperawatanform', 'rikeperawatancetak', 'ri04_asesmen_keperawatan_ranap', '1', 'paramedis', 72),
('RI05A', 'RM.RI 05A - Asesmen Awal Medis Rawat Inap Gigi & Mulut', 'Ranap', 'rimedisgigimanage', 'rimedisgigiform', 'rimedisgigicetak', 'ri05a_asesmen_medis_ranap_gigi', '1', 'medis', 73),
('RI05C', 'RM.RI 05C - Lembar Form Konsul / Alih Rawat DPJP', 'Ranap', 'ri05cmanage', 'ri05cform', 'ri05ccetak', 'ri05c_dokter_penanggung_jawab', '1', 'medis', 74),
('RI06A', 'RM.RI 06A - Asesmen Risiko Jatuh Pasien Dewasa & Geriatri', 'Ranap', 'jatuhdewasamanage', 'jatuhdewasaform', 'jatuhdewasacetak', 'ri06a_asesmen_jatuh_dewasa_geriatri', '1', 'paramedis', 75),
('RI07_OBS', 'RM.RI 07 - Lembar Observasi Pasien Rawat Inap', 'Ranap', 'riobservasimanage', 'riobservasiform', 'riobservasicetak', 'ri07_observasi_pasien', '1', 'paramedis', 76),
('RINGKASAN_KLINIK', 'Lampiran - Ringkasan Riwayat Klinik (Evaluasi APS / FKTP)', 'Rajal', 'ringkasanriwayatklinikmanage', 'ringkasanriwayatklinikform', 'ringkasanriwayatklinikcetak', 'ringkasan_riwayat_klinik', '1', 'medis', 77),
('RJ_JATUH_ANAK', 'Lampiran - Asesmen Risiko Jatuh & Nyeri Anak', 'Rajal', 'jatuhanakmanage', 'jatuhanakform', 'jatuhanakcetak', 'rj_asesmen_jatuh_nyeri_anak', '1', 'paramedis', 78),
('PENGANTAR_RANAP', 'Lampiran - Surat Pengantar Rawat Inap (Admisi)', 'Ranap', 'pengantarranapmanage', 'pengantarranapform', 'pengantarranapcetak', 'surat_pengantar_ranap', '1', 'medis', 79),
('JAMINAN_BIAYA', 'Lampiran - Surat Pernyataan Jaminan Pembiayaan', 'Ranap', 'jaminanbiayamanage', 'jaminanbiayaform', 'jaminanbiayacetak', 'surat_pernyataan_jaminan_biaya', '1', 'pasien,medis', 80);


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
