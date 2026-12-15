<?php

namespace Systems\Lib;

use PDO;

/**
 * Layanan terpusat untuk transaksi APS (Atas Permintaan Sendiri / Tanpa Nomor RM)
 * bagi unit Apotek dan Laboratorium Klinik, terintegrasi dengan Kasir Rawat Jalan.
 */
class ApsService
{
    private static bool $schemaEnsured = false;

    /**
     * Pastikan seluruh tabel APS tersedia secara idempoten.
     */
    public static function ensureSchema(PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        self::$schemaEnsured = true;

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mlite_aps_transaksi` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `no_aps` VARCHAR(32) NOT NULL,
                `unit` VARCHAR(30) NOT NULL,
                `tgl_transaksi` DATE NOT NULL,
                `jam_transaksi` TIME NOT NULL,
                `nama_pasien` VARCHAR(120) NOT NULL,
                `jk` ENUM('L','P') NOT NULL DEFAULT 'L',
                `tgl_lahir` DATE DEFAULT NULL,
                `umur_tahun` INT(11) NOT NULL DEFAULT 0,
                `umur_teks` VARCHAR(60) DEFAULT '',
                `no_tlp` VARCHAR(30) DEFAULT '',
                `alamat` VARCHAR(255) DEFAULT '',
                `nik` VARCHAR(25) DEFAULT '',
                `dokter_pengirim` VARCHAR(120) DEFAULT '',
                `kd_dokter_pj` VARCHAR(30) DEFAULT '',
                `nm_dokter_pj` VARCHAR(120) DEFAULT '',
                `petugas_pelaksana` VARCHAR(120) DEFAULT '',
                `kesan` TEXT NULL,
                `saran` TEXT NULL,
                `tgl_hasil` DATETIME DEFAULT NULL,
                `subtotal` DOUBLE NOT NULL DEFAULT 0,
                `potongan` DOUBLE NOT NULL DEFAULT 0,
                `total_bayar` DOUBLE NOT NULL DEFAULT 0,
                `jumlah_bayar` DOUBLE NOT NULL DEFAULT 0,
                `kembalian` DOUBLE NOT NULL DEFAULT 0,
                `metode_bayar` VARCHAR(40) DEFAULT 'Tunai',
                `status_bayar` VARCHAR(20) NOT NULL DEFAULT 'Belum',
                `kd_billing` VARCHAR(100) DEFAULT '',
                `short_ref` VARCHAR(20) DEFAULT '',
                `tgl_bayar` DATETIME DEFAULT NULL,
                `petugas_unit` VARCHAR(100) DEFAULT '',
                `petugas_kasir` VARCHAR(100) DEFAULT '',
                `id_user_kasir` INT(11) DEFAULT NULL,
                `catatan` VARCHAR(255) DEFAULT '',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_no_aps` (`no_aps`),
                KEY `idx_unit_tgl` (`unit`, `tgl_transaksi`),
                KEY `idx_status_bayar` (`status_bayar`),
                KEY `idx_kd_billing` (`kd_billing`),
                KEY `idx_short_ref` (`short_ref`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mlite_aps_apotek_detail` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `no_aps` VARCHAR(32) NOT NULL,
                `jenis_item` ENUM('obat','layanan') NOT NULL DEFAULT 'obat',
                `kode_item` VARCHAR(40) NOT NULL,
                `nama_item` VARCHAR(200) NOT NULL,
                `satuan` VARCHAR(40) DEFAULT '',
                `qty` DOUBLE NOT NULL DEFAULT 1,
                `harga_satuan` DOUBLE NOT NULL DEFAULT 0,
                `embalase` DOUBLE NOT NULL DEFAULT 0,
                `tuslah` DOUBLE NOT NULL DEFAULT 0,
                `subtotal` DOUBLE NOT NULL DEFAULT 0,
                `aturan_pakai` VARCHAR(150) DEFAULT '',
                `kd_bangsal` VARCHAR(20) DEFAULT '',
                `no_batch` VARCHAR(40) DEFAULT '',
                `no_faktur` VARCHAR(40) DEFAULT '',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_no_aps` (`no_aps`),
                KEY `idx_jenis_item` (`jenis_item`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mlite_aps_lab_detail` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `no_aps` VARCHAR(32) NOT NULL,
                `kd_jenis_prw` VARCHAR(25) NOT NULL,
                `nm_perawatan` VARCHAR(200) NOT NULL,
                `tarif` DOUBLE NOT NULL DEFAULT 0,
                `tgl_periksa` DATE NOT NULL,
                `jam_periksa` TIME NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_no_aps` (`no_aps`),
                KEY `idx_kd_jenis_prw` (`kd_jenis_prw`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mlite_aps_lab_hasil` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `id_lab_detail` INT(11) NOT NULL,
                `no_aps` VARCHAR(32) NOT NULL,
                `kd_jenis_prw` VARCHAR(25) NOT NULL,
                `id_template` INT(11) NOT NULL,
                `pemeriksaan` VARCHAR(200) NOT NULL,
                `nilai` VARCHAR(200) DEFAULT '',
                `satuan` VARCHAR(40) DEFAULT '',
                `nilai_rujukan` VARCHAR(100) DEFAULT '',
                `keterangan` VARCHAR(255) DEFAULT '',
                `urut` INT(11) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_id_lab_detail` (`id_lab_detail`),
                KEY `idx_no_aps` (`no_aps`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mlite_aps_layanan_detail` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `no_aps` VARCHAR(32) NOT NULL,
                `kode_item` VARCHAR(40) NOT NULL,
                `nama_item` VARCHAR(200) NOT NULL,
                `satuan` VARCHAR(40) DEFAULT '',
                `qty` DOUBLE NOT NULL DEFAULT 1,
                `harga_satuan` DOUBLE NOT NULL DEFAULT 0,
                `subtotal` DOUBLE NOT NULL DEFAULT 0,
                `keterangan` VARCHAR(255) DEFAULT '',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_no_aps` (`no_aps`),
                KEY `idx_kode_item` (`kode_item`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Migrasi idempoten kolom unit, status_bayar, dan short_ref untuk mendukung multi-unit & cicilan
        try {
            $colType = (string)$pdo->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mlite_aps_transaksi' AND COLUMN_NAME = 'unit'")->fetchColumn();
            if ($colType !== '' && stripos($colType, 'enum') === 0) {
                $pdo->exec("ALTER TABLE `mlite_aps_transaksi` MODIFY COLUMN `unit` VARCHAR(30) NOT NULL");
            }
            $stType = (string)$pdo->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mlite_aps_transaksi' AND COLUMN_NAME = 'status_bayar'")->fetchColumn();
            if ($stType !== '' && stripos($stType, 'enum') === 0) {
                $pdo->exec("ALTER TABLE `mlite_aps_transaksi` MODIFY COLUMN `status_bayar` VARCHAR(20) NOT NULL DEFAULT 'Belum'");
            }
            $hasShortRef = (int)$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mlite_aps_transaksi' AND COLUMN_NAME = 'short_ref'")->fetchColumn();
            if ($hasShortRef === 0) {
                $pdo->exec("ALTER TABLE `mlite_aps_transaksi` ADD COLUMN `short_ref` VARCHAR(20) DEFAULT '' AFTER `kd_billing`, ADD KEY `idx_short_ref` (`short_ref`)");
            }
            // Backfill short_ref untuk baris lama yang masih kosong
            $pdo->exec("UPDATE `mlite_aps_transaksi` SET `short_ref` = LEFT(REPLACE(REPLACE(`no_aps`, 'APS-', ''), '-', ''), 17) WHERE `short_ref` IS NULL OR `short_ref` = ''");
        } catch (\Throwable $e) {
            error_log('ApsService migrate columns warning: ' . $e->getMessage());
        }
    }

    public static function getAllowedUnits(): array
    {
        return ['apotek', 'laboratorium', 'csu', 'laundry'];
    }

    public static function getUnitLabel(string $unit): string
    {
        $map = [
            'apotek' => 'APS Apotek',
            'laboratorium' => 'APS Lab Klinik',
            'csu' => 'APS CSU / CSSD',
            'laundry' => 'APS Laundry',
        ];
        return $map[$unit] ?? ('APS ' . strtoupper($unit));
    }

    /**
     * Generate nomor transaksi APS unik per unit dan tanggal:
     * - Apotek: APS-APT-YYYYMMDD-0001
     * - Lab Klinik: APS-LAB-YYYYMMDD-0001
     * - CSU / CSSD: APS-CSU-YYYYMMDD-0001
     * - Laundry: APS-LND-YYYYMMDD-0001
     */
    public static function generateNoAps(PDO $pdo, string $unit, ?string $tanggal = null): string
    {
        $prefixMap = [
            'apotek' => 'APS-APT-',
            'laboratorium' => 'APS-LAB-',
            'csu' => 'APS-CSU-',
            'laundry' => 'APS-LND-',
        ];
        $prefix = $prefixMap[$unit] ?? 'APS-GEN-';
        $tgl = $tanggal && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) ? $tanggal : date('Y-m-d');
        $datePart = str_replace('-', '', $tgl);
        $like = $prefix . $datePart . '-%';

        $stmt = $pdo->prepare("SELECT no_aps FROM mlite_aps_transaksi WHERE no_aps LIKE ? ORDER BY no_aps DESC LIMIT 1");
        $stmt->execute([$like]);
        $last = (string)$stmt->fetchColumn();

        $nextSeq = 1;
        if ($last !== '') {
            $parts = explode('-', $last);
            $tail = end($parts);
            if (is_numeric($tail)) {
                $nextSeq = (int)$tail + 1;
            }
        }

        return $prefix . $datePart . '-' . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Hitung umur lengkap dan umur tahun dari tanggal lahir (atau fallback input tahun).
     */
    public static function computeUmur(?string $tglLahir, int $fallbackTahun = 0, ?string $refDate = null): array
    {
        $tglRef = $refDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $refDate) ? $refDate : date('Y-m-d');
        if ($tglLahir && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglLahir) && $tglLahir !== '0000-00-00') {
            try {
                $dLahir = new \DateTime($tglLahir);
                $dRef = new \DateTime($tglRef);
                if ($dLahir <= $dRef) {
                    $diff = $dLahir->diff($dRef);
                    return [
                        'umur_tahun' => (int)$diff->y,
                        'umur_teks' => "{$diff->y} tahun {$diff->m} bulan {$diff->d} hari",
                    ];
                }
            } catch (\Throwable $e) {
                // fallback ke tahun manual
            }
        }

        $tahun = max(0, $fallbackTahun);
        return [
            'umur_tahun' => $tahun,
            'umur_teks' => $tahun > 0 ? "{$tahun} tahun" : '-',
        ];
    }

    /**
     * Buat transaksi APS baru (header).
     */
    public static function createTransaksi(PDO $pdo, array $data): array
    {
        self::ensureSchema($pdo);

        $unitRaw = strtolower(trim((string)($data['unit'] ?? 'apotek')));
        $unit = in_array($unitRaw, self::getAllowedUnits(), true) ? $unitRaw : 'apotek';
        $nama = trim((string)($data['nama_pasien'] ?? ''));
        if ($nama === '') {
            throw new \InvalidArgumentException('Nama pasien wajib diisi.');
        }

        $jk = strtoupper(trim((string)($data['jk'] ?? 'L'))) === 'P' ? 'P' : 'L';
        $tglLahirRaw = trim((string)($data['tgl_lahir'] ?? ''));
        $tglLahir = ($tglLahirRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglLahirRaw)) ? $tglLahirRaw : null;
        $umurInput = (int)($data['umur_tahun'] ?? 0);
        $tglTransaksi = date('Y-m-d');
        $jamTransaksi = date('H:i:s');
        $umurInfo = self::computeUmur($tglLahir, $umurInput, $tglTransaksi);

        $noAps = self::generateNoAps($pdo, $unit, $tglTransaksi);
        $shortRef = self::buildShortRef($noAps);

        $stmt = $pdo->prepare("
            INSERT INTO mlite_aps_transaksi (
                no_aps, short_ref, unit, tgl_transaksi, jam_transaksi,
                nama_pasien, jk, tgl_lahir, umur_tahun, umur_teks,
                no_tlp, alamat, nik, dokter_pengirim,
                kd_dokter_pj, nm_dokter_pj, petugas_pelaksana,
                petugas_unit, catatan, status_bayar
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, 'Belum'
            )
        ");

        $stmt->execute([
            $noAps,
            $shortRef,
            $unit,
            $tglTransaksi,
            $jamTransaksi,
            mb_substr($nama, 0, 120),
            $jk,
            $tglLahir,
            $umurInfo['umur_tahun'],
            $umurInfo['umur_teks'],
            mb_substr(trim((string)($data['no_tlp'] ?? '')), 0, 30),
            mb_substr(trim((string)($data['alamat'] ?? '')), 0, 255),
            mb_substr(trim((string)($data['nik'] ?? '')), 0, 25),
            mb_substr(trim((string)($data['dokter_pengirim'] ?? '')), 0, 120),
            mb_substr(trim((string)($data['kd_dokter_pj'] ?? '')), 0, 30),
            mb_substr(trim((string)($data['nm_dokter_pj'] ?? '')), 0, 120),
            mb_substr(trim((string)($data['petugas_pelaksana'] ?? '')), 0, 120),
            mb_substr(trim((string)($data['petugas_unit'] ?? '')), 0, 100),
            mb_substr(trim((string)($data['catatan'] ?? '')), 0, 255),
        ]);

        return self::getTransaksi($pdo, $noAps) ?: ['no_aps' => $noAps];
    }

    /**
     * Ambil satu transaksi APS berdasarkan no_aps.
     */
    public static function getTransaksi(PDO $pdo, string $noAps): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_transaksi WHERE no_aps = ? LIMIT 1");
        $stmt->execute([$noAps]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Ambil daftar transaksi APS dengan filter tanggal, unit, status, dan pencarian.
     */
    public static function listTransaksi(PDO $pdo, array $filters = []): array
    {
        self::ensureSchema($pdo);

        $tglAwal = $filters['tgl_awal'] ?? date('Y-m-d');
        $tglAkhir = $filters['tgl_akhir'] ?? date('Y-m-d');
        $unit = trim((string)($filters['unit'] ?? ''));
        $status = trim((string)($filters['status_bayar'] ?? ''));
        $search = trim((string)($filters['q'] ?? ''));
        $allDates = !empty($filters['all_dates']);

        $sql = "SELECT * FROM mlite_aps_transaksi WHERE 1=1";
        $params = [];

        if (!$allDates) {
            // Tampilkan transaksi yang dibuat pada periode ini ATAU punya pembayaran/cicilan pada periode ini
            $sql .= " AND (tgl_transaksi BETWEEN ? AND ? OR EXISTS (
                SELECT 1 FROM mlite_billing b
                WHERE b.no_rawat = mlite_aps_transaksi.short_ref
                  AND b.kd_billing LIKE 'APS-%'
                  AND b.tgl_billing BETWEEN ? AND ?
            ))";
            $params[] = $tglAwal;
            $params[] = $tglAkhir;
            $params[] = $tglAwal;
            $params[] = $tglAkhir;
        }

        if (in_array($unit, self::getAllowedUnits(), true)) {
            $sql .= " AND unit = ?";
            $params[] = $unit;
        }
        if ($status === 'BelumLunas') {
            $sql .= " AND status_bayar IN ('Belum', 'Cicil')";
        } elseif (in_array($status, ['Belum', 'Cicil', 'Lunas', 'Batal'], true)) {
            $sql .= " AND status_bayar = ?";
            $params[] = $status;
        }
        if ($search !== '') {
            $sql .= " AND (no_aps LIKE ? OR nama_pasien LIKE ? OR no_tlp LIKE ?)";
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= " ORDER BY tgl_transaksi DESC, jam_transaksi DESC, id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Hitung jumlah item & sisa tagihan per transaksi
        foreach ($rows as &$row) {
            if ($row['unit'] === 'apotek') {
                $c = $pdo->prepare("SELECT COUNT(*) FROM mlite_aps_apotek_detail WHERE no_aps = ?");
            } elseif ($row['unit'] === 'laboratorium') {
                $c = $pdo->prepare("SELECT COUNT(*) FROM mlite_aps_lab_detail WHERE no_aps = ?");
            } else {
                $c = $pdo->prepare("SELECT COUNT(*) FROM mlite_aps_layanan_detail WHERE no_aps = ?");
            }
            $c->execute([$row['no_aps']]);
            $row['jumlah_item'] = (int)$c->fetchColumn();
            $row['sisa_tagihan'] = max(0.0, (float)$row['total_bayar'] - (float)$row['jumlah_bayar']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Hitung ulang subtotal & total_bayar transaksi APS dari rincian itemnya.
     */
    public static function recalculateTotals(PDO $pdo, string $noAps): float
    {
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx) {
            return 0.0;
        }

        if ($trx['unit'] === 'apotek') {
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(subtotal), 0) FROM mlite_aps_apotek_detail WHERE no_aps = ?");
        } elseif ($trx['unit'] === 'laboratorium') {
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(tarif), 0) FROM mlite_aps_lab_detail WHERE no_aps = ?");
        } else {
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(subtotal), 0) FROM mlite_aps_layanan_detail WHERE no_aps = ?");
        }
        $stmt->execute([$noAps]);
        $subtotal = (float)$stmt->fetchColumn();
        $potongan = (float)($trx['potongan'] ?? 0);
        $total = max(0.0, $subtotal - $potongan);

        $upd = $pdo->prepare("UPDATE mlite_aps_transaksi SET subtotal = ?, total_bayar = ? WHERE no_aps = ?");
        $upd->execute([$subtotal, $total, $noAps]);

        return $total;
    }

    /**
     * Tambah item obat ke transaksi APS Apotek + potong stok gudangbarang & catat riwayat_barang_medis.
     * Harga menggunakan databarang.dasar (sama dengan Rawat Jalan).
     */
    public static function addApotekObat(
        PDO $pdo,
        string $noAps,
        string $kodeBrng,
        float $qty,
        string $depoRalan,
        string $petugasNama,
        float $embalase = 0.0,
        float $tuslah = 0.0,
        string $aturanPakai = ''
    ): array {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx || $trx['unit'] !== 'apotek') {
            throw new \RuntimeException('Transaksi APS Apotek tidak ditemukan.');
        }
        if ($trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah ' . $trx['status_bayar'] . ', item tidak dapat diubah.');
        }
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Jumlah obat harus lebih dari 0.');
        }

        $stmtBrg = $pdo->prepare("
            SELECT d.kode_brng, d.nama_brng, d.kode_sat, d.dasar, d.h_beli,
                   g.stok, g.no_batch, g.no_faktur
            FROM databarang d
            INNER JOIN gudangbarang g ON g.kode_brng = d.kode_brng
            WHERE d.kode_brng = ? AND g.kd_bangsal = ? AND d.status = '1'
            LIMIT 1
        ");
        $stmtBrg->execute([$kodeBrng, $depoRalan]);
        $brg = $stmtBrg->fetch(PDO::FETCH_ASSOC);

        if (!$brg) {
            throw new \RuntimeException('Obat tidak ditemukan pada depo ' . $depoRalan . '.');
        }

        $stokAwal = (float)$brg['stok'];
        if ($stokAwal < $qty) {
            throw new \RuntimeException('Stok obat tidak mencukupi (tersedia: ' . $stokAwal . ').');
        }

        $hargaSatuan = (float)$brg['dasar'];
        $embalase = max(0.0, $embalase);
        $tuslah = max(0.0, $tuslah);
        $subtotal = ($hargaSatuan * $qty) + $embalase + $tuslah;
        $stokAkhir = $stokAwal - $qty;
        $noBatch = (string)($brg['no_batch'] ?? '');
        $noFaktur = (string)($brg['no_faktur'] ?? '');

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }
        try {
            // 1. Potong stok gudangbarang
            $updStok = $pdo->prepare("UPDATE gudangbarang SET stok = ? WHERE kode_brng = ? AND kd_bangsal = ?");
            $updStok->execute([$stokAkhir, $kodeBrng, $depoRalan]);

            // 2. Catat riwayat_barang_medis
            $insRiwayat = $pdo->prepare("
                INSERT INTO riwayat_barang_medis (
                    kode_brng, stok_awal, masuk, keluar, stok_akhir,
                    posisi, tanggal, jam, petugas, kd_bangsal,
                    status, no_batch, no_faktur, keterangan
                ) VALUES (
                    ?, ?, 0, ?, ?,
                    'Penjualan', ?, ?, ?, ?,
                    'Simpan', ?, ?, ?
                )
            ");
            $insRiwayat->execute([
                $kodeBrng,
                $stokAwal,
                $qty,
                $stokAkhir,
                date('Y-m-d'),
                date('H:i:s'),
                mb_substr($petugasNama, 0, 20),
                $depoRalan,
                $noBatch,
                $noFaktur,
                mb_substr($noAps . ' ' . $trx['nama_pasien'], 0, 100),
            ]);

            // 3. Simpan detail item APS Apotek
            $insDet = $pdo->prepare("
                INSERT INTO mlite_aps_apotek_detail (
                    no_aps, jenis_item, kode_item, nama_item, satuan,
                    qty, harga_satuan, embalase, tuslah, subtotal,
                    aturan_pakai, kd_bangsal, no_batch, no_faktur
                ) VALUES (
                    ?, 'obat', ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?
                )
            ");
            $insDet->execute([
                $noAps,
                $kodeBrng,
                (string)$brg['nama_brng'],
                (string)($brg['kode_sat'] ?? ''),
                $qty,
                $hargaSatuan,
                $embalase,
                $tuslah,
                $subtotal,
                mb_substr(trim($aturanPakai), 0, 150),
                $depoRalan,
                $noBatch,
                $noFaktur,
            ]);
            $idDetail = (int)$pdo->lastInsertId();

            $newTotal = self::recalculateTotals($pdo, $noAps);
            if ($startedTx) {
                $pdo->commit();
            }

            return [
                'id' => $idDetail,
                'subtotal' => $subtotal,
                'total_bayar' => $newTotal,
            ];
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tambah item layanan farmasi (dari jns_perawatan kategori 14C) ke transaksi APS Apotek.
     */
    public static function addApotekLayanan(PDO $pdo, string $noAps, string $kdJenisPrw, float $qty = 1.0): array
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx || $trx['unit'] !== 'apotek') {
            throw new \RuntimeException('Transaksi APS Apotek tidak ditemukan.');
        }
        if ($trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah ' . $trx['status_bayar'] . ', item tidak dapat diubah.');
        }
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Jumlah layanan harus lebih dari 0.');
        }

        $stmt = $pdo->prepare("
            SELECT kd_jenis_prw, nm_perawatan, total_byrpr, total_byrdr, total_byrdrpr
            FROM jns_perawatan
            WHERE kd_jenis_prw = ? AND status = '1'
            LIMIT 1
        ");
        $stmt->execute([$kdJenisPrw]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \RuntimeException('Layanan farmasi tidak ditemukan.');
        }

        $tarif = (float)$row['total_byrpr'];
        if ($tarif <= 0) {
            $tarif = (float)$row['total_byrdrpr'];
        }
        if ($tarif <= 0) {
            $tarif = (float)$row['total_byrdr'];
        }
        $subtotal = $tarif * $qty;

        $ins = $pdo->prepare("
            INSERT INTO mlite_aps_apotek_detail (
                no_aps, jenis_item, kode_item, nama_item, satuan,
                qty, harga_satuan, embalase, tuslah, subtotal
            ) VALUES (
                ?, 'layanan', ?, ?, 'Layanan',
                ?, ?, 0, 0, ?
            )
        ");
        $ins->execute([
            $noAps,
            (string)$row['kd_jenis_prw'],
            trim((string)$row['nm_perawatan']),
            $qty,
            $tarif,
            $subtotal,
        ]);

        $idDetail = (int)$pdo->lastInsertId();
        $newTotal = self::recalculateTotals($pdo, $noAps);

        return [
            'id' => $idDetail,
            'subtotal' => $subtotal,
            'total_bayar' => $newTotal,
        ];
    }

    /**
     * Hapus item APS Apotek (dan kembalikan stok jika item adalah obat).
     */
    public static function deleteApotekDetail(PDO $pdo, int $idDetail, string $petugasNama): float
    {
        self::ensureSchema($pdo);

        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_apotek_detail WHERE id = ? LIMIT 1");
        $stmt->execute([$idDetail]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new \RuntimeException('Item tidak ditemukan.');
        }

        $trx = self::getTransaksi($pdo, (string)$item['no_aps']);
        if (!$trx || $trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah diproses/lunas, item tidak dapat dihapus.');
        }

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }
        try {
            if ($item['jenis_item'] === 'obat' && !empty($item['kd_bangsal'])) {
                $stmtStok = $pdo->prepare("SELECT stok, no_batch, no_faktur FROM gudangbarang WHERE kode_brng = ? AND kd_bangsal = ? LIMIT 1");
                $stmtStok->execute([$item['kode_item'], $item['kd_bangsal']]);
                $gudang = $stmtStok->fetch(PDO::FETCH_ASSOC);
                if ($gudang) {
                    $stokAwal = (float)$gudang['stok'];
                    $qty = (float)$item['qty'];
                    $stokAkhir = $stokAwal + $qty;

                    $upd = $pdo->prepare("UPDATE gudangbarang SET stok = ? WHERE kode_brng = ? AND kd_bangsal = ?");
                    $upd->execute([$stokAkhir, $item['kode_item'], $item['kd_bangsal']]);

                    $insRiw = $pdo->prepare("
                        INSERT INTO riwayat_barang_medis (
                            kode_brng, stok_awal, masuk, keluar, stok_akhir,
                            posisi, tanggal, jam, petugas, kd_bangsal,
                            status, no_batch, no_faktur, keterangan
                        ) VALUES (
                            ?, ?, ?, 0, ?,
                            'Penjualan', ?, ?, ?, ?,
                            'Hapus', ?, ?, ?
                        )
                    ");
                    $insRiw->execute([
                        $item['kode_item'],
                        $stokAwal,
                        $qty,
                        $stokAkhir,
                        date('Y-m-d'),
                        date('H:i:s'),
                        mb_substr($petugasNama, 0, 20),
                        $item['kd_bangsal'],
                        (string)($item['no_batch'] ?? ''),
                        (string)($item['no_faktur'] ?? ''),
                        mb_substr('Batal ' . $item['no_aps'] . ' ' . $trx['nama_pasien'], 0, 100),
                    ]);
                }
            }

            $del = $pdo->prepare("DELETE FROM mlite_aps_apotek_detail WHERE id = ?");
            $del->execute([$idDetail]);

            $newTotal = self::recalculateTotals($pdo, (string)$item['no_aps']);
            if ($startedTx) {
                $pdo->commit();
            }
            return $newTotal;
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ambil seluruh rincian item APS Apotek.
     */
    public static function getApotekDetails(PDO $pdo, string $noAps): array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_apotek_detail WHERE no_aps = ? ORDER BY jenis_item ASC, id ASC");
        $stmt->execute([$noAps]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Pilih nilai rujukan laboratorium berdasarkan JK (L/P) dan umur (anak < 14 tahun vs dewasa).
     */
    public static function pickNilaiRujukan(array $tpl, string $jk, int $umurTahun): string
    {
        $isAnak = $umurTahun > 0 && $umurTahun < 14;
        if ($jk === 'P') {
            $primary = $isAnak ? ($tpl['nilai_rujukan_pa'] ?? '') : ($tpl['nilai_rujukan_pd'] ?? '');
            $fallback = $tpl['nilai_rujukan_pd'] ?? ($tpl['nilai_rujukan_ld'] ?? '');
        } else {
            $primary = $isAnak ? ($tpl['nilai_rujukan_la'] ?? '') : ($tpl['nilai_rujukan_ld'] ?? '');
            $fallback = $tpl['nilai_rujukan_ld'] ?? ($tpl['nilai_rujukan_pd'] ?? '');
        }
        $val = trim((string)$primary);
        return $val !== '' ? $val : trim((string)$fallback);
    }

    /**
     * Tambah pemeriksaan Lab Klinik (jns_perawatan_lab) ke transaksi APS Lab + auto-isi template hasil.
     */
    public static function addLabItem(PDO $pdo, string $noAps, string $kdJenisPrw): array
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx || $trx['unit'] !== 'laboratorium') {
            throw new \RuntimeException('Transaksi APS Laboratorium tidak ditemukan.');
        }
        if ($trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah ' . $trx['status_bayar'] . ', pemeriksaan tidak dapat diubah.');
        }

        $stmtPrw = $pdo->prepare("
            SELECT kd_jenis_prw, nm_perawatan, total_byr
            FROM jns_perawatan_lab
            WHERE kd_jenis_prw = ? AND status = '1'
            LIMIT 1
        ");
        $stmtPrw->execute([$kdJenisPrw]);
        $prw = $stmtPrw->fetch(PDO::FETCH_ASSOC);
        if (!$prw) {
            throw new \RuntimeException('Jenis pemeriksaan laboratorium tidak ditemukan.');
        }

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }
        try {
            $insDet = $pdo->prepare("
                INSERT INTO mlite_aps_lab_detail (
                    no_aps, kd_jenis_prw, nm_perawatan, tarif, tgl_periksa, jam_periksa
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insDet->execute([
                $noAps,
                (string)$prw['kd_jenis_prw'],
                (string)$prw['nm_perawatan'],
                (float)$prw['total_byr'],
                date('Y-m-d'),
                date('H:i:s'),
            ]);
            $idLabDetail = (int)$pdo->lastInsertId();

            // Tarik parameter template_laboratorium
            $stmtTpl = $pdo->prepare("
                SELECT id_template, Pemeriksaan, satuan,
                       nilai_rujukan_ld, nilai_rujukan_la, nilai_rujukan_pd, nilai_rujukan_pa, urut
                FROM template_laboratorium
                WHERE kd_jenis_prw = ?
                ORDER BY urut ASC, id_template ASC
            ");
            $stmtTpl->execute([$kdJenisPrw]);
            $templates = $stmtTpl->fetchAll(PDO::FETCH_ASSOC);

            $insHasil = $pdo->prepare("
                INSERT INTO mlite_aps_lab_hasil (
                    id_lab_detail, no_aps, kd_jenis_prw, id_template,
                    pemeriksaan, nilai, satuan, nilai_rujukan, keterangan, urut
                ) VALUES (?, ?, ?, ?, ?, '', ?, ?, '', ?)
            ");

            if (!empty($templates)) {
                foreach ($templates as $tpl) {
                    $rujukan = self::pickNilaiRujukan($tpl, (string)$trx['jk'], (int)$trx['umur_tahun']);
                    $insHasil->execute([
                        $idLabDetail,
                        $noAps,
                        $kdJenisPrw,
                        (int)$tpl['id_template'],
                        (string)$tpl['Pemeriksaan'],
                        (string)($tpl['satuan'] ?? ''),
                        $rujukan,
                        (int)($tpl['urut'] ?? 0),
                    ]);
                }
            } else {
                // Fallback bila jenis pemeriksaan tidak punya baris di template_laboratorium
                $insHasil->execute([
                    $idLabDetail,
                    $noAps,
                    $kdJenisPrw,
                    0,
                    (string)$prw['nm_perawatan'],
                    '',
                    '',
                    1,
                ]);
            }

            $newTotal = self::recalculateTotals($pdo, $noAps);
            if ($startedTx) {
                $pdo->commit();
            }

            return [
                'id' => $idLabDetail,
                'total_bayar' => $newTotal,
            ];
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Hapus pemeriksaan Lab beserta baris hasilnya (selama belum lunas).
     */
    public static function deleteLabItem(PDO $pdo, int $idLabDetail): float
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_lab_detail WHERE id = ? LIMIT 1");
        $stmt->execute([$idLabDetail]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new \RuntimeException('Pemeriksaan tidak ditemukan.');
        }

        $trx = self::getTransaksi($pdo, (string)$item['no_aps']);
        if (!$trx || $trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah diproses/lunas, pemeriksaan tidak dapat dihapus.');
        }

        $pdo->prepare("DELETE FROM mlite_aps_lab_hasil WHERE id_lab_detail = ?")->execute([$idLabDetail]);
        $pdo->prepare("DELETE FROM mlite_aps_lab_detail WHERE id = ?")->execute([$idLabDetail]);

        return self::recalculateTotals($pdo, (string)$item['no_aps']);
    }

    /**
     * Ambil daftar pemeriksaan Lab beserta parameter hasil masing-masing.
     */
    public static function getLabDetailsWithHasil(PDO $pdo, string $noAps): array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_lab_detail WHERE no_aps = ? ORDER BY id ASC");
        $stmt->execute([$noAps]);
        $details = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtH = $pdo->prepare("SELECT * FROM mlite_aps_lab_hasil WHERE id_lab_detail = ? ORDER BY urut ASC, id ASC");
        foreach ($details as &$d) {
            $stmtH->execute([(int)$d['id']]);
            $d['hasil'] = $stmtH->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($d);

        return $details;
    }

    /**
     * Simpan nilai hasil pemeriksaan lab, dokter PJ, petugas analis, kesan & saran.
     */
    public static function saveLabHasil(PDO $pdo, string $noAps, array $hasilRows, array $meta = []): void
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx || $trx['unit'] !== 'laboratorium') {
            throw new \RuntimeException('Transaksi APS Laboratorium tidak ditemukan.');
        }

        $updHasil = $pdo->prepare("
            UPDATE mlite_aps_lab_hasil
            SET nilai = ?, keterangan = ?, nilai_rujukan = ?
            WHERE id = ? AND no_aps = ?
        ");
        foreach ($hasilRows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $updHasil->execute([
                mb_substr(trim((string)($row['nilai'] ?? '')), 0, 200),
                mb_substr(trim((string)($row['keterangan'] ?? '')), 0, 255),
                mb_substr(trim((string)($row['nilai_rujukan'] ?? '')), 0, 100),
                $id,
                $noAps,
            ]);
        }

        $kdDokter = mb_substr(trim((string)($meta['kd_dokter_pj'] ?? $trx['kd_dokter_pj'] ?? '')), 0, 30);
        $nmDokter = mb_substr(trim((string)($meta['nm_dokter_pj'] ?? $trx['nm_dokter_pj'] ?? '')), 0, 120);
        if ($kdDokter !== '' && $nmDokter === '') {
            $dStmt = $pdo->prepare("SELECT nm_dokter FROM dokter WHERE kd_dokter = ? LIMIT 1");
            $dStmt->execute([$kdDokter]);
            $nmDokter = (string)($dStmt->fetchColumn() ?: '');
        }

        $updTrx = $pdo->prepare("
            UPDATE mlite_aps_transaksi
            SET kd_dokter_pj = ?,
                nm_dokter_pj = ?,
                petugas_pelaksana = ?,
                kesan = ?,
                saran = ?,
                tgl_hasil = ?
            WHERE no_aps = ?
        ");
        $updTrx->execute([
            $kdDokter,
            $nmDokter,
            mb_substr(trim((string)($meta['petugas_pelaksana'] ?? $trx['petugas_pelaksana'] ?? '')), 0, 120),
            trim((string)($meta['kesan'] ?? $trx['kesan'] ?? '')),
            trim((string)($meta['saran'] ?? $trx['saran'] ?? '')),
            date('Y-m-d H:i:s'),
            $noAps,
        ]);
    }

    /**
     * Ambil daftar tarif jns_perawatan aktif untuk unit CSU atau Laundry.
     */
    public static function getMasterTarifUnit(PDO $pdo, string $unit): array
    {
        if ($unit === 'csu') {
            $sql = "SELECT kd_jenis_prw, nm_perawatan, total_byrpr, total_byrdrpr, total_byrdr
                    FROM jns_perawatan
                    WHERE status = '1'
                      AND (kd_jenis_prw LIKE 'SDD%' OR kd_jenis_prw LIKE 'SL%' OR kd_jenis_prw LIKE 'STD%' OR kd_jenis_prw LIKE 'STDU%' OR kd_jenis_prw LIKE 'STP%' OR kd_jenis_prw LIKE 'SB%')
                    ORDER BY kd_jenis_prw ASC";
        } elseif ($unit === 'laundry') {
            $sql = "SELECT kd_jenis_prw, nm_perawatan, total_byrpr, total_byrdrpr, total_byrdr
                    FROM jns_perawatan
                    WHERE status = '1' AND kd_jenis_prw LIKE 'ULA%'
                    ORDER BY kd_jenis_prw ASC";
        } else {
            return [];
        }

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $tarif = (float)$r['total_byrpr'];
            if ($tarif <= 0) $tarif = (float)$r['total_byrdrpr'];
            if ($tarif <= 0) $tarif = (float)$r['total_byrdr'];
            $r['tarif'] = $tarif;
            $r['nm_perawatan'] = trim((string)$r['nm_perawatan']);
        }
        unset($r);
        return $rows;
    }

    /**
     * Tambah item layanan CSU / Laundry ke transaksi APS generik.
     */
    public static function addGenericLayananItem(PDO $pdo, string $noAps, string $kdJenisPrw, float $qty = 1.0, string $keterangan = ''): array
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx || !in_array($trx['unit'], ['csu', 'laundry'], true)) {
            throw new \RuntimeException('Transaksi APS unit tidak ditemukan.');
        }
        if ($trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah ' . $trx['status_bayar'] . ', item tidak dapat diubah.');
        }
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Jumlah harus lebih dari 0.');
        }

        $stmt = $pdo->prepare("
            SELECT kd_jenis_prw, nm_perawatan, total_byrpr, total_byrdrpr, total_byrdr
            FROM jns_perawatan
            WHERE kd_jenis_prw = ? AND status = '1'
            LIMIT 1
        ");
        $stmt->execute([$kdJenisPrw]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \RuntimeException('Tarif layanan tidak ditemukan.');
        }

        $tarif = (float)$row['total_byrpr'];
        if ($tarif <= 0) $tarif = (float)$row['total_byrdrpr'];
        if ($tarif <= 0) $tarif = (float)$row['total_byrdr'];
        $subtotal = $tarif * $qty;

        $ins = $pdo->prepare("
            INSERT INTO mlite_aps_layanan_detail (
                no_aps, kode_item, nama_item, satuan, qty, harga_satuan, subtotal, keterangan
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $noAps,
            (string)$row['kd_jenis_prw'],
            trim((string)$row['nm_perawatan']),
            $trx['unit'] === 'laundry' ? 'Unit/Kg' : 'Paket',
            $qty,
            $tarif,
            $subtotal,
            mb_substr(trim($keterangan), 0, 255),
        ]);

        $id = (int)$pdo->lastInsertId();
        $total = self::recalculateTotals($pdo, $noAps);
        return ['id' => $id, 'subtotal' => $subtotal, 'total_bayar' => $total];
    }

    /**
     * Hapus item layanan CSU / Laundry (selama belum Lunas).
     */
    public static function deleteGenericLayananItem(PDO $pdo, int $idDetail): float
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_layanan_detail WHERE id = ? LIMIT 1");
        $stmt->execute([$idDetail]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new \RuntimeException('Item layanan tidak ditemukan.');
        }
        $trx = self::getTransaksi($pdo, (string)$item['no_aps']);
        if (!$trx || $trx['status_bayar'] !== 'Belum') {
            throw new \RuntimeException('Transaksi sudah diproses/lunas, item tidak dapat dihapus.');
        }
        $pdo->prepare("DELETE FROM mlite_aps_layanan_detail WHERE id = ?")->execute([$idDetail]);
        return self::recalculateTotals($pdo, (string)$item['no_aps']);
    }

    /**
     * Ambil seluruh rincian item layanan CSU / Laundry.
     */
    public static function getGenericLayananDetails(PDO $pdo, string $noAps): array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM mlite_aps_layanan_detail WHERE no_aps = ? ORDER BY id ASC");
        $stmt->execute([$noAps]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Batalkan transaksi APS (hanya jika belum Lunas) dan kembalikan stok obat jika unit Apotek.
     */
    public static function cancelTransaksi(PDO $pdo, string $noAps, string $petugasNama): void
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx) {
            throw new \RuntimeException('Transaksi APS tidak ditemukan.');
        }
        if ($trx['status_bayar'] === 'Lunas') {
            throw new \RuntimeException('Transaksi sudah Lunas. Batalkan pembayaran di Kasir terlebih dahulu.');
        }

        if ($trx['unit'] === 'apotek') {
            $items = self::getApotekDetails($pdo, $noAps);
            foreach ($items as $item) {
                self::deleteApotekDetail($pdo, (int)$item['id'], $petugasNama);
            }
        }

        $pdo->prepare("UPDATE mlite_aps_transaksi SET status_bayar = 'Batal' WHERE no_aps = ?")->execute([$noAps]);
    }

    /**
     * Ambil seluruh riwayat pembayaran / cicilan dari mlite_billing untuk satu transaksi APS.
     */
    public static function getPaymentHistory(PDO $pdo, string $noAps): array
    {
        self::ensureSchema($pdo);
        $shortRef = self::buildShortRef($noAps);
        $stmt = $pdo->prepare("
            SELECT b.*, COALESCE(p.nama, u.fullname, 'Kasir') AS nama_kasir
            FROM mlite_billing b
            LEFT JOIN mlite_users u ON u.id = b.id_user
            LEFT JOIN pegawai p ON p.nik = u.username
            WHERE b.no_rawat = ? AND b.kd_billing LIKE 'APS-%'
            ORDER BY b.tgl_billing ASC, b.jam_billing ASC, b.id_billing ASC
        ");
        $stmt->execute([$shortRef]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Sinkronisasi total terbayar, potongan, sisa, dan status (Belum / Cicil / Lunas) dari mlite_billing.
     */
    public static function syncPembayaranFromBilling(PDO $pdo, string $noAps): array
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx) {
            return [];
        }

        // Hitung ulang subtotal item aktual
        if ($trx['unit'] === 'apotek') {
            $sStmt = $pdo->prepare("SELECT COALESCE(SUM(subtotal), 0) FROM mlite_aps_apotek_detail WHERE no_aps = ?");
        } elseif ($trx['unit'] === 'laboratorium') {
            $sStmt = $pdo->prepare("SELECT COALESCE(SUM(tarif), 0) FROM mlite_aps_lab_detail WHERE no_aps = ?");
        } else {
            $sStmt = $pdo->prepare("SELECT COALESCE(SUM(subtotal), 0) FROM mlite_aps_layanan_detail WHERE no_aps = ?");
        }
        $sStmt->execute([$noAps]);
        $subtotal = (float)$sStmt->fetchColumn();

        $history = self::getPaymentHistory($pdo, $noAps);
        $totalPotongan = 0.0;
        $totalTerbayar = 0.0;
        $lastBill = null;
        foreach ($history as $h) {
            $totalPotongan += (float)($h['potongan'] ?? 0);
            $totalTerbayar += (float)($h['jumlah_bayar'] ?? 0);
            $lastBill = $h;
        }

        $totalHarusBayar = max(0.0, $subtotal - $totalPotongan);
        $sisa = max(0.0, $totalHarusBayar - $totalTerbayar);

        if ($trx['status_bayar'] === 'Batal' && empty($history)) {
            $status = 'Batal';
        } elseif ($subtotal > 0 && $sisa <= 0.01 && ($totalTerbayar > 0 || $totalPotongan >= $subtotal)) {
            $status = 'Lunas';
        } elseif ($totalTerbayar > 0 || $totalPotongan > 0) {
            $status = 'Cicil';
        } else {
            $status = 'Belum';
        }

        $kdBillingLast = $lastBill ? (string)$lastBill['kd_billing'] : '';
        $tglBayarLast = $lastBill ? ($lastBill['tgl_billing'] . ' ' . $lastBill['jam_billing']) : null;
        $kasirLast = $lastBill ? (string)$lastBill['nama_kasir'] : '';
        $idUserLast = $lastBill ? (int)$lastBill['id_user'] : null;

        $upd = $pdo->prepare("
            UPDATE mlite_aps_transaksi
            SET subtotal = ?,
                potongan = ?,
                total_bayar = ?,
                jumlah_bayar = ?,
                status_bayar = ?,
                kd_billing = ?,
                tgl_bayar = ?,
                petugas_kasir = ?,
                id_user_kasir = ?
            WHERE no_aps = ?
        ");
        $upd->execute([
            $subtotal,
            $totalPotongan,
            $totalHarusBayar,
            $totalTerbayar,
            $status,
            $kdBillingLast,
            $tglBayarLast,
            $kasirLast,
            $idUserLast,
            $noAps,
        ]);

        $updated = self::getTransaksi($pdo, $noAps) ?: [];
        $updated['sisa_tagihan'] = $sisa;
        return $updated;
    }

    /**
     * Proses pembayaran transaksi APS (mendukung lunas langsung, cicilan bertahap, dan pembayaran di kemudian hari)
     * + catat 1 baris per pembayaran ke mlite_billing & mlite_billing_rincian (persis Kasir Rawat Jalan).
     */
    public static function bayarDiKasir(
        PDO $pdo,
        string $noAps,
        float $potongan,
        float $jumlahBayar,
        string $metodeBayar,
        int $idUserKasir,
        string $namaKasir,
        string $catatan = '',
        ?string $tglBilling = null,
        ?string $jamBilling = null
    ): array {
        self::ensureSchema($pdo);
        $trx = self::syncPembayaranFromBilling($pdo, $noAps);
        if (empty($trx)) {
            throw new \RuntimeException('Transaksi APS tidak ditemukan.');
        }
        if ($trx['status_bayar'] === 'Lunas') {
            throw new \RuntimeException('Transaksi ini sudah Lunas.');
        }
        if ($trx['status_bayar'] === 'Batal') {
            throw new \RuntimeException('Transaksi sudah dibatalkan.');
        }

        $subtotal = (float)($trx['subtotal'] ?? 0);
        if ($subtotal <= 0) {
            throw new \RuntimeException('Belum ada item obat/pemeriksaan pada transaksi ini.');
        }

        $sisaSebelum = max(0.0, (float)($trx['sisa_tagihan'] ?? $subtotal));
        $potongan = max(0.0, min($sisaSebelum, $potongan));
        $harusBayarSaatIni = max(0.0, $sisaSebelum - $potongan);

        $metodeAllowed = ['Tunai', 'QRIS', 'Transfer', 'EDC / Debit'];
        if (!in_array($metodeBayar, $metodeAllowed, true)) {
            $metodeBayar = 'Tunai';
        }

        if ($jumlahBayar <= 0 && $potongan <= 0) {
            throw new \InvalidArgumentException('Nominal pembayaran harus lebih dari Rp 0.');
        }

        // Uang masuk yang dicatat ke kas = maksimal sebesar sisa harus bayar (kelebihannya adalah kembalian)
        $uangDiterima = max(0.0, $jumlahBayar);
        $bayarTercatat = min($uangDiterima, $harusBayarSaatIni);
        $kembalian = max(0.0, $uangDiterima - $harusBayarSaatIni);
        $sisaSetelah = max(0.0, $harusBayarSaatIni - $bayarTercatat);

        $tglNow = ($tglBilling && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglBilling)) ? $tglBilling : date('Y-m-d');
        $jamNow = ($jamBilling && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jamBilling))
            ? (strlen($jamBilling) === 5 ? $jamBilling . ':00' : $jamBilling)
            : date('H:i:s');

        $existingHistory = self::getPaymentHistory($pdo, $noAps);
        $seq = count($existingHistory) + 1;
        $kdBilling = $noAps . '-' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
        // Pastikan unik bila pernah ada penghapusan cicilan di tengah
        $cekStmt = $pdo->prepare("SELECT COUNT(*) FROM mlite_billing WHERE kd_billing = ?");
        while (true) {
            $cekStmt->execute([$kdBilling]);
            if ((int)$cekStmt->fetchColumn() === 0) {
                break;
            }
            $seq++;
            $kdBilling = $noAps . '-' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
        }

        $shortRef = self::buildShortRef($noAps);
        $unitLabel = self::getUnitLabel((string)$trx['unit']);
        $tahapLabel = $sisaSetelah > 0.01 ? ('Cicilan #' . $seq) : ($seq > 1 ? ('Pelunasan #' . $seq) : 'Lunas');
        $ketBilling = $unitLabel . ' (' . $tahapLabel . ') - ' . $metodeBayar;
        if (trim($catatan) !== '') {
            $ketBilling .= ' [' . trim($catatan) . ']';
        }
        $ketBilling = mb_substr($ketBilling, 0, 100);

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }
        try {
            $insBill = $pdo->prepare("
                INSERT INTO mlite_billing (
                    kd_billing, no_rawat, jumlah_total, potongan,
                    jumlah_harus_bayar, jumlah_bayar, tgl_billing, jam_billing,
                    id_user, keterangan
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insBill->execute([
                $kdBilling,
                $shortRef,
                (int)round($sisaSebelum),
                (int)round($potongan),
                (int)round($harusBayarSaatIni),
                (int)round($bayarTercatat),
                $tglNow,
                $jamNow,
                $idUserKasir,
                $ketBilling,
            ]);

            $katMap = [
                'apotek' => 'Apotek APS',
                'laboratorium' => 'Laboratorium APS',
                'csu' => 'CSU / CSSD APS',
                'laundry' => 'Laundry APS',
            ];
            $katLabel = $katMap[$trx['unit']] ?? 'Layanan APS';
            $insRincian = $pdo->prepare("
                INSERT INTO mlite_billing_rincian (
                    kd_billing, no_rawat, kategori, nama, tagihan, bayar, sisa, tgl_billing, jam_billing
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insRincian->execute([
                $kdBilling,
                $shortRef,
                $katLabel,
                mb_substr($unitLabel . ' - ' . $tahapLabel, 0, 100),
                $harusBayarSaatIni,
                $bayarTercatat,
                $sisaSetelah,
                $tglNow,
                $jamNow,
            ]);

            // Update kembalian & metode terakhir pada header
            $pdo->prepare("UPDATE mlite_aps_transaksi SET kembalian = ?, metode_bayar = ?, catatan = COALESCE(NULLIF(?, ''), catatan) WHERE no_aps = ?")
                ->execute([$kembalian, $metodeBayar, mb_substr(trim($catatan), 0, 255), $noAps]);

            $synced = self::syncPembayaranFromBilling($pdo, $noAps);

            if ($startedTx) {
                $pdo->commit();
            }

            $synced['last_kd_billing'] = $kdBilling;
            $synced['last_kembalian'] = $kembalian;
            return $synced;
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Hapus satu baris pembayaran/cicilan (berdasarkan id_billing) atau seluruh pembayaran transaksi APS,
     * lalu hitung ulang status (Belum / Cicil / Lunas) secara otomatis.
     */
    public static function hapusPembayaranKasir(PDO $pdo, string $noAps, int $idBilling = 0): array
    {
        self::ensureSchema($pdo);
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx) {
            throw new \RuntimeException('Transaksi APS tidak ditemukan.');
        }

        $shortRef = self::buildShortRef($noAps);
        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }
        try {
            if ($idBilling > 0) {
                $stmt = $pdo->prepare("SELECT kd_billing FROM mlite_billing WHERE id_billing = ? AND no_rawat = ? LIMIT 1");
                $stmt->execute([$idBilling, $shortRef]);
                $kdBill = (string)($stmt->fetchColumn() ?: '');
                if ($kdBill === '') {
                    throw new \RuntimeException('Riwayat pembayaran tidak ditemukan.');
                }
                $pdo->prepare("DELETE FROM mlite_billing WHERE id_billing = ?")->execute([$idBilling]);
                $pdo->prepare("DELETE FROM mlite_billing_rincian WHERE kd_billing = ?")->execute([$kdBill]);
            } else {
                $pdo->prepare("DELETE FROM mlite_billing WHERE no_rawat = ? AND kd_billing LIKE 'APS-%'")->execute([$shortRef]);
                $pdo->prepare("DELETE FROM mlite_billing_rincian WHERE no_rawat = ? AND kd_billing LIKE 'APS-%'")->execute([$shortRef]);
            }

            $synced = self::syncPembayaranFromBilling($pdo, $noAps);
            if ($startedTx) {
                $pdo->commit();
            }
            return $synced;
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Alias kompatibilitas untuk membatalkan seluruh pembayaran transaksi APS.
     */
    public static function batalBayarKasir(PDO $pdo, string $noAps): void
    {
        self::hapusPembayaranKasir($pdo, $noAps, 0);
    }

    /**
     * Bangun referensi singkat <= 17 karakter untuk kolom mlite_billing.no_rawat.
     */
    public static function buildShortRef(string $noAps): string
    {
        // Contoh: APS-APT-20261209-0001 -> APT202612090001 (15 char)
        $clean = str_replace(['APS-', '-'], '', $noAps);
        return mb_substr($clean, 0, 17);
    }

    /**
     * Bangun payload standar untuk template Kuitansi APS (sesuai unit Apotek / Lab Klinik).
     */
    public static function buildKuitansiPayload(PDO $pdo, string $noAps, string $kotaRs = 'Banjarmasin'): ?array
    {
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx) {
            return null;
        }

        $formatQty = static function (float $val): string {
            if (abs($val - round($val)) < 0.0001) {
                return (string)((int)round($val));
            }
            return rtrim(rtrim(number_format($val, 2, ',', '.'), '0'), ',');
        };

        $items = [];
        $no = 1;
        $totalMurni = 0.0;

        if ($trx['unit'] === 'apotek') {
            $details = self::getApotekDetails($pdo, $noAps);
            $totalEmbalaseTuslah = 0.0;
            foreach ($details as $d) {
                if ($d['jenis_item'] === 'obat') {
                    $obatHarga = (float)$d['harga_satuan'] * (float)$d['qty'];
                    $fee = (float)$d['embalase'] + (float)$d['tuslah'];
                    $totalEmbalaseTuslah += $fee;
                    $totalMurni += $obatHarga;
                    $items[] = [
                        'no' => $no++,
                        'nama' => (string)$d['nama_item'],
                        'jumlah' => $formatQty((float)$d['qty']),
                        'harga' => number_format((int)round($obatHarga), 0, ',', '.'),
                    ];
                } else {
                    $sub = (float)$d['subtotal'];
                    $totalMurni += $sub;
                    $items[] = [
                        'no' => $no++,
                        'nama' => (string)$d['nama_item'] . ' (Layanan Farmasi)',
                        'jumlah' => $formatQty((float)$d['qty']),
                        'harga' => number_format((int)round($sub), 0, ',', '.'),
                    ];
                }
            }
            if ($totalEmbalaseTuslah > 0) {
                $totalMurni += $totalEmbalaseTuslah;
                $items[] = [
                    'no' => $no++,
                    'nama' => 'Layanan Farmasi (Embalase & Tuslah)',
                    'jumlah' => '1',
                    'harga' => number_format((int)round($totalEmbalaseTuslah), 0, ',', '.'),
                ];
            }
            $judul = 'KUITANSI APOTEK (APS)';
            $kolomNama = 'Nama Obat / Layanan Farmasi';
        } elseif ($trx['unit'] === 'laboratorium') {
            $details = self::getLabDetailsWithHasil($pdo, $noAps);
            foreach ($details as $d) {
                $tarif = (float)$d['tarif'];
                $totalMurni += $tarif;
                $items[] = [
                    'no' => $no++,
                    'nama' => (string)$d['nm_perawatan'],
                    'jumlah' => '1',
                    'harga' => number_format((int)round($tarif), 0, ',', '.'),
                ];
            }
            $judul = 'KUITANSI LABORATORIUM KLINIK (APS)';
            $kolomNama = 'Nama Pemeriksaan Laboratorium';
        } else {
            $details = self::getGenericLayananDetails($pdo, $noAps);
            foreach ($details as $d) {
                $sub = (float)$d['subtotal'];
                $totalMurni += $sub;
                $namaLine = (string)$d['nama_item'];
                if (!empty($d['keterangan'])) {
                    $namaLine .= ' (' . $d['keterangan'] . ')';
                }
                $items[] = [
                    'no' => $no++,
                    'nama' => $namaLine,
                    'jumlah' => $formatQty((float)$d['qty']),
                    'harga' => number_format((int)round($sub), 0, ',', '.'),
                ];
            }
            $judul = $trx['unit'] === 'laundry' ? 'KUITANSI UNIT LAUNDRY (APS)' : 'KUITANSI UNIT CSU / CSSD (APS)';
            $kolomNama = $trx['unit'] === 'laundry' ? 'Jenis Layanan Laundry' : 'Jenis Layanan CSU / Sterilisasi';
        }

        $potongan = (int)round((float)($trx['potongan'] ?? 0));
        $grandTotal = max(0, (int)round($totalMurni) - $potongan);
        $terbayar = (int)round((float)($trx['jumlah_bayar'] ?? 0));
        $sisaBayar = max(0, $grandTotal - $terbayar);
        $terbilangRaw = $grandTotal > 0 && function_exists('terbilang') ? trim(terbilang($grandTotal)) : 'Nol';
        $terbilangTeks = ucwords(strtolower($terbilangRaw)) . ' Rupiah';

        $tglAcuan = !empty($trx['tgl_bayar']) ? substr((string)$trx['tgl_bayar'], 0, 10) : (string)$trx['tgl_transaksi'];
        $tanggalKuitansi = date('d-m-Y', strtotime($tglAcuan ?: date('Y-m-d')));

        return [
            'trx' => $trx,
            'judul_kuitansi' => $judul,
            'kolom_nama' => $kolomNama,
            'rangkap_list' => [1, 2],
            'tanggal_kuitansi' => $tanggalKuitansi,
            'kota_rs' => trim($kotaRs) ?: 'Banjarmasin',
            'items' => $items,
            'subtotal_rp' => number_format((int)round($totalMurni), 0, ',', '.'),
            'potongan_raw' => $potongan,
            'potongan_rp' => number_format($potongan, 0, ',', '.'),
            'grand_total_rp' => number_format($grandTotal, 0, ',', '.'),
            'terbayar_raw' => $terbayar,
            'terbayar_rp' => number_format($terbayar, 0, ',', '.'),
            'sisa_raw' => $sisaBayar,
            'sisa_rp' => number_format($sisaBayar, 0, ',', '.'),
            'terbilang_teks' => $terbilangTeks,
            'petugas_ttd' => !empty($trx['petugas_kasir']) ? (string)$trx['petugas_kasir'] : (string)($trx['petugas_unit'] ?: 'Petugas'),
        ];
    }

    /**
     * Format tanggal Indonesia penuh: "09 Desember 2026".
     */
    public static function formatTanggalIndo(?string $tgl): string
    {
        $ts = $tgl ? strtotime($tgl) : time();
        if (!$ts) {
            $ts = time();
        }
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return date('d', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('m', $ts)) . ' ' . date('Y', $ts);
    }

    /**
     * Bangun payload khusus template Perincian Biaya Penunjang (Laboratorium, tanpa Radiologi) untuk APS Lab.
     */
    public static function buildLabKuitansiPayload(PDO $pdo, string $noAps, string $kotaRs = 'Banjarmasin'): ?array
    {
        $trx = self::getTransaksi($pdo, $noAps);
        if (!$trx || $trx['unit'] !== 'laboratorium') {
            return null;
        }

        $details = self::getLabDetailsWithHasil($pdo, $noAps);
        $labRows = [];
        $totalMurni = 0.0;
        foreach ($details as $d) {
            $tarif = (float)($d['tarif'] ?? 0);
            $totalMurni += $tarif;
            $labRows[] = [
                'nama' => (string)($d['nm_perawatan'] ?? ''),
                'tarif_rp' => number_format((int)round($tarif), 0, ',', '.'),
            ];
        }
        // Minimal 5 baris agar tampilan proporsional seperti blangko asli
        while (count($labRows) < 5) {
            $labRows[] = ['nama' => '', 'tarif_rp' => ''];
        }

        $potongan = (int)round((float)($trx['potongan'] ?? 0));
        $grandTotal = max(0, (int)round($totalMurni) - $potongan);
        $terbilangRaw = $grandTotal > 0 && function_exists('terbilang') ? trim(terbilang($grandTotal)) : 'Nol';
        $terbilangTeks = ucwords(strtolower($terbilangRaw)) . ' Rupiah';

        $tglAcuan = !empty($trx['tgl_bayar']) ? substr((string)$trx['tgl_bayar'], 0, 10) : (string)$trx['tgl_transaksi'];
        $namaDokter = trim((string)($trx['nm_dokter_pj'] ?? ''));
        $nipDokter = '';
        if (!empty($trx['kd_dokter_pj'])) {
            $stD = $pdo->prepare("SELECT p.nik FROM pegawai p WHERE p.nik = ? LIMIT 1");
            $stD->execute([$trx['kd_dokter_pj']]);
            $nipDokter = (string)($stD->fetchColumn() ?: '');
        }

        $namaPetugas = trim((string)($trx['petugas_pelaksana'] ?: ($trx['petugas_unit'] ?: '')));
        $nipPetugas = '';
        if ($namaPetugas !== '') {
            $stP = $pdo->prepare("SELECT nik FROM pegawai WHERE nama = ? LIMIT 1");
            $stP->execute([$namaPetugas]);
            $nipPetugas = (string)($stP->fetchColumn() ?: '');
        }

        $terbayar = (int)round((float)($trx['jumlah_bayar'] ?? 0));
        $sisaBayar = max(0, $grandTotal - $terbayar);
        if ($trx['status_bayar'] === 'Lunas') {
            $statusTeks = 'Status: LUNAS (' . ($trx['metode_bayar'] ?: 'Tunai') . ')' . (!empty($trx['petugas_kasir']) ? ' — Kasir: ' . $trx['petugas_kasir'] : '');
        } elseif ($trx['status_bayar'] === 'Cicil') {
            $statusTeks = 'Status: CICILAN — Sudah Dibayar: Rp ' . number_format($terbayar, 0, ',', '.') . ' | Sisa: Rp ' . number_format($sisaBayar, 0, ',', '.');
        } else {
            $statusTeks = 'Status: Belum Bayar (Silakan lakukan pembayaran di Kasir Rawat Jalan)';
        }

        return [
            'rangkap_list' => [1, 2],
            'identitas_label' => 'No. APS',
            'identitas_kode' => (string)$trx['no_aps'],
            'nama_pasien' => (string)$trx['nama_pasien'],
            'jk' => strtoupper((string)$trx['jk']) === 'P' ? 'P' : 'L',
            'umur_teks' => (string)($trx['umur_teks'] ?: '-'),
            'alamat' => (string)($trx['alamat'] ?: '-'),
            'tanggal_kuitansi' => date('d-m-Y', strtotime($tglAcuan ?: date('Y-m-d'))),
            'tanggal_indo' => self::formatTanggalIndo($tglAcuan),
            'kota_rs' => trim($kotaRs) ?: 'Banjarmasin',
            'lab_rows' => $labRows,
            'potongan_raw' => $potongan,
            'potongan_rp' => number_format($potongan, 0, ',', '.'),
            'grand_total_rp' => number_format($grandTotal, 0, ',', '.'),
            'terbilang_teks' => $terbilangTeks,
            'status_bayar_teks' => $statusTeks,
            'nama_dokter' => $namaDokter,
            'nip_dokter' => $nipDokter !== '' ? $nipDokter : '....................................',
            'label_petugas' => 'Petugas Laboratorium,',
            'nama_petugas' => $namaPetugas,
            'nip_petugas' => $nipPetugas !== '' ? $nipPetugas : '....................................',
        ];
    }

    /**
     * Cek flag abnormal sederhana untuk hasil lab numerik terhadap range "min - max".
     */
    public static function evaluateAbnormal(string $nilai, string $rujukan): array
    {
        $rawVal = trim($nilai);
        $ref = trim($rujukan);
        if ($rawVal === '' || $ref === '') {
            return ['is_abnormal' => false, 'direction' => '', 'formatted' => $rawVal];
        }

        $numStr = str_replace(',', '.', $rawVal);
        if (!is_numeric($numStr)) {
            return ['is_abnormal' => false, 'direction' => '', 'formatted' => $rawVal];
        }

        $num = (float)$numStr;
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*[-–]\s*(\d+(?:[.,]\d+)?)/u', $ref, $m)) {
            $min = (float)str_replace(',', '.', $m[1]);
            $max = (float)str_replace(',', '.', $m[2]);
            if ($num > $max) {
                return ['is_abnormal' => true, 'direction' => 'high', 'formatted' => $rawVal . ' ↑'];
            }
            if ($num < $min) {
                return ['is_abnormal' => true, 'direction' => 'low', 'formatted' => $rawVal . ' ↓'];
            }
        } elseif (preg_match('/<\s*=?\s*(\d+(?:[.,]\d+)?)/', $ref, $m)) {
            $max = (float)str_replace(',', '.', $m[1]);
            if ($num > $max) {
                return ['is_abnormal' => true, 'direction' => 'high', 'formatted' => $rawVal . ' ↑'];
            }
        } elseif (preg_match('/>\s*=?\s*(\d+(?:[.,]\d+)?)/', $ref, $m)) {
            $min = (float)str_replace(',', '.', $m[1]);
            if ($num < $min) {
                return ['is_abnormal' => true, 'direction' => 'low', 'formatted' => $rawVal . ' ↓'];
            }
        }

        return ['is_abnormal' => false, 'direction' => '', 'formatted' => $rawVal];
    }

    /**
     * Bangun laporan rekap khusus APS (kunjungan, omzet, kas masuk periode, rekap per unit,
     * serta rekap obat/pemeriksaan/layanan terbanyak).
     */
    public static function buildRekapReport(PDO $pdo, array $filters = []): array
    {
        self::ensureSchema($pdo);

        $tglAwal = trim((string)($filters['tgl_awal'] ?? ''));
        $tglAkhir = trim((string)($filters['tgl_akhir'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglAwal)) {
            $tglAwal = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglAkhir)) {
            $tglAkhir = date('Y-m-d');
        }
        if ($tglAwal > $tglAkhir) {
            [$tglAwal, $tglAkhir] = [$tglAkhir, $tglAwal];
        }

        $unit = trim((string)($filters['unit'] ?? ''));
        if ($unit !== '' && !in_array($unit, self::getAllowedUnits(), true)) {
            $unit = '';
        }
        $statusBayar = trim((string)($filters['status_bayar'] ?? ''));

        $where = ['t.tgl_transaksi BETWEEN ? AND ?'];
        $params = [$tglAwal, $tglAkhir];
        if ($unit !== '') {
            $where[] = 't.unit = ?';
            $params[] = $unit;
        }
        $statusClause = '';
        $statusParams = [];
        if ($statusBayar === 'BelumLunas') {
            $statusClause = " AND t.status_bayar IN ('Belum', 'Cicil')";
        } elseif (in_array($statusBayar, ['Belum', 'Cicil', 'Lunas', 'Batal'], true)) {
            $statusClause = ' AND t.status_bayar = ?';
            $statusParams[] = $statusBayar;
        }

        $whereSql = implode(' AND ', $where) . $statusClause;
        $allParams = array_merge($params, $statusParams);

        $sqlTrx = "
            SELECT t.*,
                CASE
                    WHEN t.unit = 'apotek' THEN (SELECT COUNT(*) FROM mlite_aps_apotek_detail d WHERE d.no_aps = t.no_aps)
                    WHEN t.unit = 'laboratorium' THEN (SELECT COUNT(*) FROM mlite_aps_lab_detail l WHERE l.no_aps = t.no_aps)
                    ELSE (SELECT COUNT(*) FROM mlite_aps_layanan_detail ld WHERE ld.no_aps = t.no_aps)
                END AS jumlah_item
            FROM mlite_aps_transaksi t
            WHERE $whereSql
            ORDER BY t.tgl_transaksi DESC, t.jam_transaksi DESC, t.id DESC
        ";
        $stTrx = $pdo->prepare($sqlTrx);
        $stTrx->execute($allParams);
        $transaksi = $stTrx->fetchAll(PDO::FETCH_ASSOC);

        $kpi = [
            'total_transaksi' => 0,
            'cnt_lunas' => 0,
            'cnt_cicil' => 0,
            'cnt_belum' => 0,
            'cnt_batal' => 0,
            'total_subtotal' => 0.0,
            'total_potongan' => 0.0,
            'total_tagihan' => 0.0,
            'total_terbayar' => 0.0,
            'total_piutang' => 0.0,
        ];

        $unitKeys = $unit !== '' ? [$unit] : self::getAllowedUnits();
        $perUnitMap = [];
        foreach ($unitKeys as $uk) {
            $perUnitMap[$uk] = [
                'unit' => $uk,
                'label' => self::getUnitLabel($uk),
                'jumlah_transaksi' => 0,
                'cnt_lunas' => 0,
                'cnt_cicil' => 0,
                'cnt_belum' => 0,
                'cnt_batal' => 0,
                'total_tagihan' => 0.0,
                'total_terbayar' => 0.0,
                'total_piutang' => 0.0,
            ];
        }

        foreach ($transaksi as &$row) {
            $row['unit_label'] = self::getUnitLabel((string)$row['unit']);
            $tagihan = (float)($row['total_bayar'] ?? 0);
            $terbayar = (float)($row['jumlah_bayar'] ?? 0);
            $sisa = ($row['status_bayar'] === 'Lunas' || $row['status_bayar'] === 'Batal') ? 0.0 : max(0.0, $tagihan - $terbayar);
            $row['sisa_tagihan'] = $sisa;

            $uKey = (string)$row['unit'];
            if (!isset($perUnitMap[$uKey])) {
                $perUnitMap[$uKey] = [
                    'unit' => $uKey,
                    'label' => self::getUnitLabel($uKey),
                    'jumlah_transaksi' => 0,
                    'cnt_lunas' => 0,
                    'cnt_cicil' => 0,
                    'cnt_belum' => 0,
                    'cnt_batal' => 0,
                    'total_tagihan' => 0.0,
                    'total_terbayar' => 0.0,
                    'total_piutang' => 0.0,
                ];
            }

            if ($row['status_bayar'] === 'Batal') {
                $kpi['cnt_batal']++;
                $perUnitMap[$uKey]['cnt_batal']++;
                continue;
            }

            $kpi['total_transaksi']++;
            $kpi['total_subtotal'] += (float)($row['subtotal'] ?? 0);
            $kpi['total_potongan'] += (float)($row['potongan'] ?? 0);
            $kpi['total_tagihan'] += $tagihan;
            $kpi['total_terbayar'] += $terbayar;
            $kpi['total_piutang'] += $sisa;

            $perUnitMap[$uKey]['jumlah_transaksi']++;
            $perUnitMap[$uKey]['total_tagihan'] += $tagihan;
            $perUnitMap[$uKey]['total_terbayar'] += $terbayar;
            $perUnitMap[$uKey]['total_piutang'] += $sisa;

            if ($row['status_bayar'] === 'Lunas') {
                $kpi['cnt_lunas']++;
                $perUnitMap[$uKey]['cnt_lunas']++;
            } elseif ($row['status_bayar'] === 'Cicil') {
                $kpi['cnt_cicil']++;
                $perUnitMap[$uKey]['cnt_cicil']++;
            } else {
                $kpi['cnt_belum']++;
                $perUnitMap[$uKey]['cnt_belum']++;
            }
        }
        unset($row);

        // Hitung kas masuk aktual berdasarkan tanggal bayar (mlite_billing.tgl_billing) pada periode yang sama
        $billWhere = "b.kd_billing LIKE 'APS-%' AND b.tgl_billing BETWEEN ? AND ?";
        $billParams = [$tglAwal, $tglAkhir];
        if ($unit !== '') {
            $billWhere .= " AND t.unit = ?";
            $billParams[] = $unit;
        }
        $stBill = $pdo->prepare("
            SELECT b.jumlah_bayar, b.keterangan
            FROM mlite_billing b
            INNER JOIN mlite_aps_transaksi t ON t.short_ref = b.no_rawat
            WHERE $billWhere
        ");
        $stBill->execute($billParams);
        $penerimaan = [
            'jumlah_bayar_count' => 0,
            'total_masuk' => 0.0,
            'tunai' => 0.0,
            'nontunai' => 0.0,
        ];
        while ($bRow = $stBill->fetch(PDO::FETCH_ASSOC)) {
            $amt = (float)($bRow['jumlah_bayar'] ?? 0);
            $ket = strtolower((string)($bRow['keterangan'] ?? ''));
            $penerimaan['jumlah_bayar_count']++;
            $penerimaan['total_masuk'] += $amt;
            if (preg_match('/(non[\s_-]*tunai|transfer|debit|kredit|edc|qris|bank)/', $ket)) {
                $penerimaan['nontunai'] += $amt;
            } else {
                $penerimaan['tunai'] += $amt;
            }
        }

        // Rekap Item / Obat / Pemeriksaan / Layanan Terbanyak (non-Batal kecuali difilter khusus Batal)
        $itemWhere = 't.tgl_transaksi BETWEEN ? AND ?';
        $itemParams = [$tglAwal, $tglAkhir];
        if ($statusBayar === 'BelumLunas') {
            $itemWhere .= " AND t.status_bayar IN ('Belum', 'Cicil')";
        } elseif (in_array($statusBayar, ['Belum', 'Cicil', 'Lunas', 'Batal'], true)) {
            $itemWhere .= ' AND t.status_bayar = ?';
            $itemParams[] = $statusBayar;
        } else {
            $itemWhere .= " AND t.status_bayar != 'Batal'";
        }

        $topItems = [];

        if ($unit === '' || $unit === 'apotek') {
            $stObat = $pdo->prepare("
                SELECT d.kode_item AS kode, d.nama_item AS nama, MAX(d.satuan) AS satuan,
                       COUNT(DISTINCT d.no_aps) AS jumlah_trx,
                       SUM(d.qty) AS total_qty,
                       SUM(d.subtotal) AS total_nilai
                FROM mlite_aps_apotek_detail d
                INNER JOIN mlite_aps_transaksi t ON t.no_aps = d.no_aps
                WHERE t.unit = 'apotek' AND d.jenis_item = 'obat' AND $itemWhere
                GROUP BY d.kode_item, d.nama_item
            ");
            $stObat->execute($itemParams);
            while ($o = $stObat->fetch(PDO::FETCH_ASSOC)) {
                $topItems[] = [
                    'unit' => 'apotek',
                    'unit_label' => 'APS Apotek',
                    'kategori' => 'Obat',
                    'kode' => (string)$o['kode'],
                    'nama' => (string)$o['nama'],
                    'satuan' => (string)($o['satuan'] ?? ''),
                    'jumlah_trx' => (int)$o['jumlah_trx'],
                    'total_qty' => (float)$o['total_qty'],
                    'total_nilai' => (float)$o['total_nilai'],
                ];
            }

            $stNonObat = $pdo->prepare("
                SELECT d.kode_item, d.nama_item, MAX(d.satuan) AS satuan,
                       COUNT(DISTINCT d.no_aps) AS jumlah_trx,
                       SUM(d.qty) AS total_qty,
                       SUM(d.subtotal) AS total_nilai
                FROM mlite_aps_apotek_detail d
                INNER JOIN mlite_aps_transaksi t ON t.no_aps = d.no_aps
                WHERE t.unit = 'apotek' AND d.jenis_item = 'layanan' AND $itemWhere
                GROUP BY d.kode_item, d.nama_item
            ");
            $stNonObat->execute($itemParams);
            while ($r = $stNonObat->fetch(PDO::FETCH_ASSOC)) {
                $topItems[] = [
                    'unit' => 'apotek',
                    'unit_label' => 'APS Apotek',
                    'kategori' => 'Layanan Farmasi',
                    'kode' => (string)$r['kode_item'],
                    'nama' => (string)$r['nama_item'],
                    'satuan' => (string)($r['satuan'] ?? ''),
                    'jumlah_trx' => (int)$r['jumlah_trx'],
                    'total_qty' => (float)$r['total_qty'],
                    'total_nilai' => (float)$r['total_nilai'],
                ];
            }
        }

        if ($unit === '' || $unit === 'laboratorium') {
            $stLab = $pdo->prepare("
                SELECT l.kd_jenis_prw AS kode, l.nm_perawatan AS nama,
                       COUNT(DISTINCT l.no_aps) AS jumlah_trx,
                       COUNT(*) AS total_qty,
                       SUM(l.tarif) AS total_nilai
                FROM mlite_aps_lab_detail l
                INNER JOIN mlite_aps_transaksi t ON t.no_aps = l.no_aps
                WHERE t.unit = 'laboratorium' AND $itemWhere
                GROUP BY l.kd_jenis_prw, l.nm_perawatan
            ");
            $stLab->execute($itemParams);
            while ($l = $stLab->fetch(PDO::FETCH_ASSOC)) {
                $topItems[] = [
                    'unit' => 'laboratorium',
                    'unit_label' => 'APS Lab Klinik',
                    'kategori' => 'Pemeriksaan Lab Klinik',
                    'kode' => (string)$l['kode'],
                    'nama' => (string)$l['nama'],
                    'satuan' => 'Tindakan',
                    'jumlah_trx' => (int)$l['jumlah_trx'],
                    'total_qty' => (float)$l['total_qty'],
                    'total_nilai' => (float)$l['total_nilai'],
                ];
            }
        }

        if ($unit === '' || $unit === 'csu' || $unit === 'laundry') {
            $unitPenFilter = $unit !== '' ? ' AND t.unit = ?' : " AND t.unit IN ('csu', 'laundry')";
            $penParams = $unit !== '' ? array_merge($itemParams, [$unit]) : $itemParams;
            $stPen = $pdo->prepare("
                SELECT t.unit, ld.kode_item AS kode, ld.nama_item AS nama, MAX(ld.satuan) AS satuan,
                       COUNT(DISTINCT ld.no_aps) AS jumlah_trx,
                       SUM(ld.qty) AS total_qty,
                       SUM(ld.subtotal) AS total_nilai
                FROM mlite_aps_layanan_detail ld
                INNER JOIN mlite_aps_transaksi t ON t.no_aps = ld.no_aps
                WHERE $itemWhere $unitPenFilter
                GROUP BY t.unit, ld.kode_item, ld.nama_item
            ");
            $stPen->execute($penParams);
            while ($p = $stPen->fetch(PDO::FETCH_ASSOC)) {
                $uCode = (string)$p['unit'];
                $topItems[] = [
                    'unit' => $uCode,
                    'unit_label' => self::getUnitLabel($uCode),
                    'kategori' => $uCode === 'laundry' ? 'Layanan Laundry' : 'Layanan CSU / CSSD',
                    'kode' => (string)$p['kode'],
                    'nama' => (string)$p['nama'],
                    'satuan' => (string)($p['satuan'] ?? ''),
                    'jumlah_trx' => (int)$p['jumlah_trx'],
                    'total_qty' => (float)$p['total_qty'],
                    'total_nilai' => (float)$p['total_nilai'],
                ];
            }
        }

        usort($topItems, static function (array $a, array $b): int {
            $cmp = ($b['total_nilai'] <=> $a['total_nilai']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $b['total_qty'] <=> $a['total_qty'];
        });

        return [
            'filters' => [
                'tgl_awal' => $tglAwal,
                'tgl_akhir' => $tglAkhir,
                'unit' => $unit,
                'status_bayar' => $statusBayar,
            ],
            'kpi' => $kpi,
            'penerimaan_periode' => $penerimaan,
            'per_unit' => array_values($perUnitMap),
            'top_items' => $topItems,
            'transaksi' => $transaksi,
        ];
    }

    /**
     * Render konten CSV (UTF-8 BOM + proteksi CSV formula injection) untuk Rekap APS.
     */
    public static function renderRekapCsv(array $report): string
    {
        $safeCell = static function ($val): string {
            $s = (string)$val;
            if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) {
                $s = "'" . $s;
            }
            return '"' . str_replace('"', '""', $s) . '"';
        };
        $csvLine = static function (array $cols) use ($safeCell): string {
            return implode(',', array_map($safeCell, $cols)) . "\r\n";
        };

        $f = $report['filters'] ?? [];
        $kpi = $report['kpi'] ?? [];
        $pen = $report['penerimaan_periode'] ?? [];

        $out = "\xEF\xBB\xBF";
        $out .= $csvLine(['LAPORAN REKAPITULASI PELAYANAN APS (TANPA NOMOR RM)']);
        $out .= $csvLine(['Periode', ($f['tgl_awal'] ?? '') . ' s/d ' . ($f['tgl_akhir'] ?? ''), 'Unit Filter', !empty($f['unit']) ? self::getUnitLabel((string)$f['unit']) : 'Semua Unit']);
        $out .= $csvLine(['Total Kunjungan (Non-Batal)', (string)($kpi['total_transaksi'] ?? 0), 'Total Tagihan', (string)(int)round((float)($kpi['total_tagihan'] ?? 0)), 'Total Terbayar (Transaksi)', (string)(int)round((float)($kpi['total_terbayar'] ?? 0)), 'Sisa Piutang', (string)(int)round((float)($kpi['total_piutang'] ?? 0))]);
        $out .= $csvLine(['Kas Masuk Periode (Tunai)', (string)(int)round((float)($pen['tunai'] ?? 0)), 'Kas Masuk Periode (Non-Tunai)', (string)(int)round((float)($pen['nontunai'] ?? 0)), 'Total Kas Masuk Periode', (string)(int)round((float)($pen['total_masuk'] ?? 0))]);
        $out .= "\r\n";

        $out .= $csvLine(['RINGKASAN PER UNIT APS']);
        $out .= $csvLine(['Unit', 'Jumlah Transaksi', 'Lunas', 'Cicilan', 'Belum Bayar', 'Batal', 'Total Tagihan', 'Total Terbayar', 'Sisa Piutang']);
        foreach (($report['per_unit'] ?? []) as $u) {
            $out .= $csvLine([
                $u['label'] ?? '',
                (string)($u['jumlah_transaksi'] ?? 0),
                (string)($u['cnt_lunas'] ?? 0),
                (string)($u['cnt_cicil'] ?? 0),
                (string)($u['cnt_belum'] ?? 0),
                (string)($u['cnt_batal'] ?? 0),
                (string)(int)round((float)($u['total_tagihan'] ?? 0)),
                (string)(int)round((float)($u['total_terbayar'] ?? 0)),
                (string)(int)round((float)($u['total_piutang'] ?? 0)),
            ]);
        }
        $out .= "\r\n";

        $out .= $csvLine(['REKAP ITEM / OBAT / PEMERIKSAAN / LAYANAN TERBANYAK']);
        $out .= $csvLine(['No', 'Unit', 'Kategori', 'Kode Item', 'Nama Item', 'Satuan', 'Jml Transaksi', 'Total Qty', 'Total Nilai (Rp)']);
        $noItem = 1;
        foreach (($report['top_items'] ?? []) as $it) {
            $out .= $csvLine([
                (string)($noItem++),
                $it['unit_label'] ?? '',
                $it['kategori'] ?? '',
                $it['kode'] ?? '',
                $it['nama'] ?? '',
                $it['satuan'] ?? '',
                (string)($it['jumlah_trx'] ?? 0),
                (string)round((float)($it['total_qty'] ?? 0), 2),
                (string)(int)round((float)($it['total_nilai'] ?? 0)),
            ]);
        }
        $out .= "\r\n";

        $out .= $csvLine(['DAFTAR TRANSAKSI APS']);
        $out .= $csvLine(['No. APS', 'Tanggal', 'Jam', 'Unit', 'Nama Pasien / Pemohon', 'JK', 'Umur', 'No. HP', 'Pengirim / Instansi', 'Jml Item', 'Total Tagihan', 'Terbayar', 'Sisa', 'Status']);
        foreach (($report['transaksi'] ?? []) as $t) {
            $out .= $csvLine([
                $t['no_aps'] ?? '',
                $t['tgl_transaksi'] ?? '',
                $t['jam_transaksi'] ?? '',
                $t['unit_label'] ?? '',
                $t['nama_pasien'] ?? '',
                $t['jk'] ?? '',
                $t['umur_teks'] ?? '',
                $t['no_tlp'] ?? '',
                $t['dokter_pengirim'] ?? '',
                (string)($t['jumlah_item'] ?? 0),
                (string)(int)round((float)($t['total_bayar'] ?? 0)),
                (string)(int)round((float)($t['jumlah_bayar'] ?? 0)),
                (string)(int)round((float)($t['sisa_tagihan'] ?? 0)),
                $t['status_bayar'] ?? '',
            ]);
        }

        return $out;
    }
}
