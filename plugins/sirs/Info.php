<?php

return [
    'name'          => 'SIRS',
    'description'   => 'Modul Laporan SIRS (Top 10 Besar Penyakit & RL 3.5 Kunjungan)',
    'author'        => 'RSGM',
    'category'      => 'rekammedik',
    'version'       => '1.1',
    'compatibility' => '6.*.*',
    'icon'          => 'medkit',
    'install'       => function () use ($core) {
        $core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `sirs_rl35_kunjungan` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
    'uninstall'     => function () use ($core) {
        // Data pelaporan dibiarkan agar tidak hilang saat plugin dinonaktifkan.
    }
];
