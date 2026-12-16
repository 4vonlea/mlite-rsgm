<?php

namespace Systems\Lib;

/**
 * Signed PDF Vault — penyimpanan permanen & versioning file PDF hasil TTE (Internal / BSrE PAdES).
 * File signed.pdf TIDAK pernah dirender ulang agar tanda tangan kriptografis tetap valid di PDF viewer.
 */
class SignedDocumentVault
{
    private static bool $schemaEnsured = false;

    public static function ensureSchema(\PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `mlite_signed_documents` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `no_rawat` VARCHAR(30) NOT NULL DEFAULT '',
                    `doc_type` VARCHAR(60) NOT NULL,
                    `doc_id` VARCHAR(64) NOT NULL,
                    `version` INT UNSIGNED NOT NULL DEFAULT 1,
                    `provider` VARCHAR(24) NOT NULL DEFAULT 'internal',
                    `file_path` VARCHAR(255) NOT NULL,
                    `sha256_file` CHAR(64) NOT NULL,
                    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
                    `sign_count` INT UNSIGNED NOT NULL DEFAULT 1,
                    `last_signer_id` VARCHAR(64) NOT NULL DEFAULT '',
                    `last_signer_name` VARCHAR(180) NOT NULL DEFAULT '',
                    `last_signed_at` DATETIME NOT NULL,
                    `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                    `created_at` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_signed_doc_lookup` (`doc_type`, `doc_id`, `status`),
                    KEY `idx_signed_doc_nr` (`no_rawat`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `mlite_bsre_logs` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `user_id` INT DEFAULT NULL,
                    `username` VARCHAR(64) NOT NULL DEFAULT '',
                    `nik_masked` VARCHAR(24) NOT NULL DEFAULT '',
                    `action` VARCHAR(32) NOT NULL DEFAULT '',
                    `provider` VARCHAR(24) NOT NULL DEFAULT 'bsre',
                    `doc_type` VARCHAR(60) NOT NULL DEFAULT '',
                    `doc_id` VARCHAR(64) NOT NULL DEFAULT '',
                    `http_code` INT NOT NULL DEFAULT 0,
                    `status` VARCHAR(24) NOT NULL DEFAULT 'failed',
                    `error_message` VARCHAR(255) NOT NULL DEFAULT '',
                    `duration_ms` INT NOT NULL DEFAULT 0,
                    `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
                    `created_at` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_bsre_logs_created` (`created_at`),
                    KEY `idx_bsre_logs_user` (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            self::$schemaEnsured = true;
        } catch (\Throwable $e) {
            error_log('SignedDocumentVault ensureSchema error: ' . $e->getMessage());
        }
    }

    public static function getVaultBaseDir(): string
    {
        $base = defined('WEBAPPS_PATH')
            ? rtrim((string)WEBAPPS_PATH, '/') . '/berkas/signed_pdf'
            : ((defined('BASE_DIR') ? rtrim((string)BASE_DIR, '/') : dirname(__DIR__, 2)) . '/webapps/berkas/signed_pdf');
        if (!is_dir($base)) {
            @mkdir($base, 0755, true);
        }
        // Proteksi akses web langsung ke direktori arsip signed_pdf
        $ht = $base . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
        return $base;
    }

    public static function resolveSafeVaultPath(string $relativePath): ?string
    {
        $relativePath = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($relativePath === '' || strpos($relativePath, '..') !== false || strpos($relativePath, "\0") !== false) {
            return null;
        }
        $baseReal = realpath(self::getVaultBaseDir());
        if ($baseReal === false) {
            return null;
        }
        $full = realpath($baseReal . '/' . $relativePath);
        if ($full === false || !is_file($full)) {
            return null;
        }
        if (strpos($full, $baseReal . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        if (strtolower(pathinfo($full, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }
        return $full;
    }

    public static function getActiveDocument(\PDO $pdo, string $docType, string $docId): ?array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare("
            SELECT * FROM mlite_signed_documents
            WHERE doc_type = ? AND doc_id = ? AND status = 'active'
            ORDER BY version DESC, id DESC
            LIMIT 1
        ");
        $st->execute([$docType, $docId]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row) || empty($row['file_path'])) {
            return null;
        }
        $safe = self::resolveSafeVaultPath((string)$row['file_path']);
        if ($safe === null) {
            return null;
        }
        $row['absolute_path'] = $safe;
        return $row;
    }

    public static function getDocumentById(\PDO $pdo, int $id): ?array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare("SELECT * FROM mlite_signed_documents WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row) || empty($row['file_path'])) {
            return null;
        }
        $safe = self::resolveSafeVaultPath((string)$row['file_path']);
        if ($safe === null) {
            return null;
        }
        $row['absolute_path'] = $safe;
        return $row;
    }

    public static function getActivePdfBytes(\PDO $pdo, string $docType, string $docId): ?string
    {
        $doc = self::getActiveDocument($pdo, $docType, $docId);
        if (!$doc) {
            return null;
        }
        $bytes = @file_get_contents($doc['absolute_path']);
        if ($bytes === false || substr($bytes, 0, 4) !== '%PDF') {
            return null;
        }
        // Verifikasi integritas SHA-256 file terhadap catatan database
        if (!empty($doc['sha256_file']) && hash('sha256', $bytes) !== $doc['sha256_file']) {
            error_log('SignedDocumentVault integrity mismatch for doc #' . $doc['id']);
            return null;
        }
        return $bytes;
    }

    /**
     * Simpan file PDF tersertifikasi baru ke Vault dan tandai versi aktif sebelumnya sebagai 'superseded'.
     */
    public static function storeSignedPdf(\PDO $pdo, array $meta, string $pdfBytes): array
    {
        self::ensureSchema($pdo);
        if ($pdfBytes === '' || substr($pdfBytes, 0, 4) !== '%PDF') {
            throw new \InvalidArgumentException('Data PDF tidak valid untuk disimpan ke Signed Document Vault.');
        }

        $docType = preg_replace('/[^A-Za-z0-9_.-]/', '_', trim((string)($meta['doc_type'] ?? 'document')));
        $docId   = trim((string)($meta['doc_id'] ?? ''));
        $noRawat = trim((string)($meta['no_rawat'] ?? ''));
        $provider = trim((string)($meta['provider'] ?? 'internal'));
        $signerId = mb_substr(trim((string)($meta['signer_id'] ?? '')), 0, 64);
        $signerName = mb_substr(trim((string)($meta['signer_name'] ?? '')), 0, 180);
        $signedAt = trim((string)($meta['signed_at'] ?? date('Y-m-d H:i:s')));

        if ($docType === '' || $docId === '') {
            throw new \InvalidArgumentException('doc_type dan doc_id wajib diisi.');
        }

        $prev = self::getActiveDocument($pdo, $docType, $docId);
        $nextVer = $prev ? ((int)$prev['version'] + 1) : 1;
        $signCount = $prev ? ((int)$prev['sign_count'] + 1) : 1;

        $subDir = date('Y/m') . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $noRawat !== '' ? $noRawat : 'general');
        $safeDocId = preg_replace('/[^A-Za-z0-9_-]/', '_', $docId);
        $fileName = $docType . '_' . substr($safeDocId, 0, 40) . '_v' . $nextVer . '_' . date('His') . '.pdf';
        $relPath = $subDir . '/' . $fileName;

        $baseDir = self::getVaultBaseDir();
        $fullDir = $baseDir . '/' . $subDir;
        if (!is_dir($fullDir) && !@mkdir($fullDir, 0755, true)) {
            throw new \RuntimeException('Gagal membuat direktori penyimpanan Signed PDF Vault.');
        }

        $fullPath = $fullDir . '/' . $fileName;
        $tmpPath = $fullPath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpPath, $pdfBytes) === false || !@rename($tmpPath, $fullPath)) {
            @unlink($tmpPath);
            throw new \RuntimeException('Gagal menulis file PDF ke Signed Document Vault.');
        }

        $sha256 = hash('sha256', $pdfBytes);
        $fileSize = strlen($pdfBytes);
        $now = date('Y-m-d H:i:s');

        // Tandai versi aktif sebelumnya sebagai superseded (arsip tetap terjaga untuk audit PMK 24/2022)
        if ($prev) {
            $upd = $pdo->prepare("UPDATE mlite_signed_documents SET status = 'superseded' WHERE doc_type = ? AND doc_id = ? AND status = 'active'");
            $upd->execute([$docType, $docId]);
        }

        $ins = $pdo->prepare("
            INSERT INTO mlite_signed_documents
            (no_rawat, doc_type, doc_id, version, provider, file_path, sha256_file, file_size, sign_count, last_signer_id, last_signer_name, last_signed_at, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)
        ");
        $ins->execute([
            $noRawat,
            $docType,
            $docId,
            $nextVer,
            $provider,
            $relPath,
            $sha256,
            $fileSize,
            $signCount,
            $signerId,
            $signerName,
            $signedAt,
            $now,
        ]);

        return [
            'id' => (int)$pdo->lastInsertId(),
            'no_rawat' => $noRawat,
            'doc_type' => $docType,
            'doc_id' => $docId,
            'version' => $nextVer,
            'provider' => $provider,
            'file_path' => $relPath,
            'sha256_file' => $sha256,
            'file_size' => $fileSize,
            'sign_count' => $signCount,
            'last_signer_name' => $signerName,
            'last_signed_at' => $signedAt,
            'status' => 'active',
        ];
    }

    public static function supersedeDocument(\PDO $pdo, string $docType, string $docId, string $newStatus = 'superseded'): void
    {
        self::ensureSchema($pdo);
        if (!in_array($newStatus, ['superseded', 'void'], true)) {
            $newStatus = 'superseded';
        }
        $st = $pdo->prepare("UPDATE mlite_signed_documents SET status = ? WHERE doc_type = ? AND doc_id = ? AND status = 'active'");
        $st->execute([$newStatus, $docType, $docId]);
    }
}
