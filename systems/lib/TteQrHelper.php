<?php

namespace Systems\Lib;

/**
 * Helper terpusat untuk membentuk teks metadata Tanda Tangan Elektronik (TTE)
 * dan merendernya menjadi QR Code yang langsung terbaca secara offline saat di-scan.
 */
class TteQrHelper
{
    /**
     * Peta ref_type ke nama dokumen singkat yang mudah dibaca saat QR di-scan.
     */
    public static function resolveDocumentLabel(string $refType): string
    {
        $rt = strtolower(trim($refType));
        if ($rt === '') {
            return 'Dokumen RME';
        }

        $exactMap = [
            'soap_ralan' => 'CPPT Rawat Jalan',
            'soap_ranap' => 'CPPT Rawat Inap',
            'cppt_verifikasi' => 'CPPT Terintegrasi',
            'laboratorium_hasil' => 'Hasil Laboratorium',
            'laboratorium_petugas' => 'Hasil Laboratorium',
            'radiologi_hasil' => 'Hasil Radiologi',
            'resume_medis' => 'Resume Medis',
            'resume_ralan' => 'Resume Medis Ralan',
            'resume_ranap' => 'Resume Medis Ranap',
            'laporan_operasi' => 'Laporan Operasi',
            'apotek_kuitansi' => 'Rincian Farmasi/Apotek',
            'resep_obat' => 'Resep & Farmasi',
            'billing_klaim' => 'Billing Perawatan',
            'vedika_verifikasi' => 'Verifikasi Klaim JKN',
            'persetujuan_umum' => 'RM.RJ 02 Persetujuan Umum',
            'gc_ranap' => 'General Consent Ranap',
            'formulir_rujukan' => 'Formulir Rujukan RS',
            'pulangaps' => 'Pernyataan Pulang APS',
        ];
        if (isset($exactMap[$rt])) {
            return $exactMap[$rt];
        }

        $prefixMap = [
            'rj02a' => 'RM.RJ 02A Hak & Kewajiban',
            'rj03' => 'RM.RJ 03 Asesmen Kep. Gigi',
            'rj04' => 'RM.RJ 04 Asesmen Medis Gigi',
            'rj07' => 'RM.RJ 07 Asesmen Nyeri',
            'rj10' => 'RM.RJ 10 Edukasi Terintegrasi',
            'rj11' => 'RM.RJ 11 Informed Consent',
            'rmgd3' => 'RM.GD 3 Triase IGD',
            'akgmu' => 'RM.GD 4 Asesmen Kep. Gigi IGD',
            'rmgd5' => 'RM.GD 5 Asesmen Medis Gigi IGD',
            'rmgd6' => 'RM.GD 6 Asesmen Medis Umum IGD',
            'bm3' => 'RM.BM 3 Pra Bedah',
            'bm5' => 'RM.BM 5 Keselamatan Bedah',
            'bmi1' => 'RM.BMI 1 Anestesi Lokal',
            'bmi3' => 'RM.BMI 3 Asesmen Bedah Minor',
            'bmi4' => 'RM.BMI 4 Pra Anestesi Lokal',
            'penandaan' => 'Penandaan Lokasi Bedah',
            'ans' => 'Formulir Anestesi',
            'ri01b' => 'RM.RI 01B Hak & Kewajiban',
            'ri02' => 'RM.RI 02 Ringkasan Masuk Keluar',
            'ri15' => 'RM.RI 15 Formulir Ranap',
            'ri19' => 'RM.RI 19 Discharge Planning',
            'ri20' => 'RM.RI 20 Ringkasan Pulang',
            'jaminan' => 'Pernyataan Jaminan Biaya',
            'edukasi' => 'Edukasi Pasien Terintegrasi',
            'kerohanian' => 'Pelayanan Kerohanian',
            'ringkasan_riwayat' => 'Ringkasan Riwayat Klinik',
        ];
        foreach ($prefixMap as $prefix => $label) {
            if (strpos($rt, $prefix) === 0) {
                return $label;
            }
        }

        return 'RME (' . strtoupper(substr($rt, 0, 24)) . ')';
    }

    /**
     * Format metadata TTE sebagai teks murni yang langsung terbaca saat scan QR.
     * Menjaga total byte <= 245 agar tetap kompatibel dengan QR Version <= 10 (tajam & mudah di-scan).
     */
    public static function buildMetadataPayload(array $sig, string $instansi = 'RSGM Gusti Hasan Aman'): string
    {
        $cleanInstansi = self::cleanLine($instansi !== '' ? $instansi : 'RSGM Gusti Hasan Aman', 32);
        $docLabel = self::cleanLine(
            !empty($sig['doc_label'])
                ? (string)$sig['doc_label']
                : self::resolveDocumentLabel((string)($sig['ref_type'] ?? '')),
            34
        );
        $signerName = self::cleanLine((string)($sig['signer_name'] ?? 'Petugas RS'), 40);
        $signerRole = self::cleanLine((string)($sig['signer_role'] ?? 'Petugas'), 28);
        $signerId   = self::cleanLine((string)($sig['signer_id'] ?? '-'), 24);
        $signedAt   = self::cleanLine((string)($sig['signed_at'] ?? date('Y-m-d H:i:s')), 22);
        $refId      = self::cleanLine((string)($sig['ref_id'] ?? '-'), 26);
        $hashRaw    = preg_replace('/[^a-f0-9]/i', '', (string)($sig['signature_hash'] ?? ($sig['hash'] ?? '')));
        $shortHash  = $hashRaw !== '' ? strtoupper(substr($hashRaw, 0, 16)) : '-';

        $lines = [
            'TTE TERVERIFIKASI',
            'Instansi: ' . $cleanInstansi,
            'Dokumen: ' . $docLabel,
            'Penandatangan: ' . $signerName,
            'Peran: ' . $signerRole,
            'NIP/ID: ' . $signerId,
            'Waktu: ' . $signedAt . ' WITA',
            'Ref: ' . $refId,
            'ID: ' . $shortHash,
            'Dasar: UU ITE & PMK 24/2022',
        ];

        $payload = implode("\n", $lines);

        // Pastikan total <= 245 byte agar QR Version <= 10 Level L selalu sukses & mudah dipindai
        if (strlen($payload) > 245) {
            $lines = [
                'TTE TERVERIFIKASI',
                'Instansi: ' . self::cleanLine($cleanInstansi, 26),
                'Dok: ' . self::cleanLine($docLabel, 28),
                'Nama: ' . self::cleanLine($signerName, 34),
                'Peran: ' . self::cleanLine($signerRole, 22),
                'NIP: ' . self::cleanLine($signerId, 20),
                'Waktu: ' . self::cleanLine($signedAt, 19),
                'Ref: ' . self::cleanLine($refId, 20),
                'ID: ' . $shortHash,
                'UU ITE & PMK 24/2022',
            ];
            $payload = implode("\n", $lines);
        }

        if (strlen($payload) > 255) {
            $payload = substr($payload, 0, 255);
        }

        return $payload;
    }

    /**
     * Ambil record TTE dari mlite_esignatures berdasarkan signature_hash dan bentuk payload metadata.
     */
    public static function buildPayloadByHash(\PDO $pdo, string $hash, string $instansi = 'RSGM Gusti Hasan Aman', array $fallback = []): string
    {
        $cleanHash = preg_replace('/[^a-f0-9]/i', '', trim($hash));
        $row = null;
        if (strlen($cleanHash) === 64) {
            try {
                $stmt = $pdo->prepare("SELECT ref_type, ref_id, signer_role, signer_id, signer_name, signature_hash, signed_at, legal_basis FROM mlite_esignatures WHERE signature_hash = ? ORDER BY id DESC LIMIT 1");
                $stmt->execute([$cleanHash]);
                $fetched = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($fetched) && !empty($fetched)) {
                    $row = $fetched;
                }
            } catch (\Throwable $e) {
            }
        }

        if (!$row) {
            $row = array_merge([
                'ref_type' => $fallback['ref_type'] ?? '',
                'ref_id' => $fallback['ref_id'] ?? '-',
                'signer_role' => $fallback['signer_role'] ?? 'Petugas',
                'signer_id' => $fallback['signer_id'] ?? '-',
                'signer_name' => $fallback['signer_name'] ?? 'Petugas RS',
                'signature_hash' => $cleanHash,
                'signed_at' => $fallback['signed_at'] ?? date('Y-m-d H:i:s'),
            ], $fallback);
        }

        return self::buildMetadataPayload($row, $instansi);
    }

    /**
     * Render teks metadata ke PNG base64 Data URI untuk <img src="..."> (browser & mPDF).
     */
    public static function buildQrDataUri(string $payload, int $size = 4, int $margin = 4): string
    {
        $payload = trim($payload);
        if ($payload === '' || !class_exists('\Systems\Lib\QRCode')) {
            return '';
        }
        try {
            $level = defined('QR_ERROR_CORRECT_LEVEL_L') ? QR_ERROR_CORRECT_LEVEL_L : 1;
            $qr = \Systems\Lib\QRCode::getMinimumQRCode($payload, $level);
            $im = $qr->createImage($size, $margin);
            if ($im) {
                ob_start();
                imagepng($im);
                $png = ob_get_clean();
                imagedestroy($im);
                if (!empty($png)) {
                    return 'data:image/png;base64,' . base64_encode($png);
                }
            }
        } catch (\Throwable $e) {
        }
        return '';
    }

    /**
     * Render teks metadata langsung ke file PNG (untuk modul Lab / Radiologi).
     */
    public static function buildQrPngFile(string $payload, string $filePath, int $size = 4, int $margin = 4): bool
    {
        $payload = trim($payload);
        if ($payload === '' || $filePath === '' || !class_exists('\Systems\Lib\QRCode')) {
            return false;
        }
        try {
            $dir = dirname($filePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $level = defined('QR_ERROR_CORRECT_LEVEL_L') ? QR_ERROR_CORRECT_LEVEL_L : 1;
            $qr = \Systems\Lib\QRCode::getMinimumQRCode($payload, $level);
            $im = $qr->createImage($size, $margin);
            if ($im) {
                $ok = @imagepng($im, $filePath);
                imagedestroy($im);
                return (bool)$ok;
            }
        } catch (\Throwable $e) {
        }
        return false;
    }

    private static function cleanLine(string $text, int $maxLen): string
    {
        $text = preg_replace('/[\r\n\t]+/', ' ', trim($text));
        $text = preg_replace('/\s{2,}/', ' ', (string)$text);
        // Gunakan karakter ASCII aman agar payload byte QR selalu terprediksi
        if (function_exists('mb_substr') && mb_strlen($text, 'UTF-8') > $maxLen) {
            $text = rtrim(mb_substr($text, 0, $maxLen - 1, 'UTF-8')) . '.';
        } elseif (strlen($text) > $maxLen) {
            $text = rtrim(substr($text, 0, $maxLen - 1)) . '.';
        }
        return $text !== '' ? $text : '-';
    }
}
