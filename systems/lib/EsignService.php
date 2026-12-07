<?php

namespace Systems\Lib;

/**
 * EsignService — abstraksi terpusat penandatanganan elektronik untuk SIMRS mLITE RSGM.
 * Mendukung 3 mode operasi yang dapat diatur melalui Pengaturan E-Signature:
 *  - internal     : TTE internal RS (verifikasi password login + QR metadata + arsip Signed PDF Vault)
 *  - bsre_sandbox : Simulasi penuh alur BSrE (cek NIK 16 digit + arsip incremental PDF + log audit BSrE)
 *  - bsre         : Integrasi API BSrE BSSN produksi (/api/user/status/{nik}, /api/sign/pdf, /api/sign/verify)
 *
 * CATATAN KEAMANAN: Passphrase BSrE milik penandatangan TIDAK PERNAH disimpan di DB, session, cookie, atau log.
 */
class EsignService
{
    protected \PDO $pdo;
    protected $settings;

    public function __construct(\PDO $pdo, $settings)
    {
        $this->pdo = $pdo;
        $this->settings = $settings;
        SignedDocumentVault::ensureSchema($this->pdo);
    }

    public function getConfig(): array
    {
        $get = function (string $field, string $default = ''): string {
            try {
                $val = $this->settings->get('esignature.' . $field);
                return ($val !== null && $val !== '') ? (string)$val : $default;
            } catch (\Throwable $e) {
                return $default;
            }
        };

        $mode = strtolower(trim($get('mode', 'internal')));
        if (!in_array($mode, ['internal', 'bsre_sandbox', 'bsre'], true)) {
            $mode = 'internal';
        }

        $tampilan = strtolower(trim($get('bsre_tampilan', 'invisible')));
        if (!in_array($tampilan, ['invisible', 'visible'], true)) {
            $tampilan = 'invisible';
        }

        $timeout = (int)$get('bsre_timeout', '20');
        if ($timeout < 5 || $timeout > 60) {
            $timeout = 20;
        }

        return [
            'mode' => $mode,
            'bsre_base_url' => rtrim(trim($get('bsre_base_url', '')), '/'),
            'bsre_auth_type' => strtolower(trim($get('bsre_auth_type', 'basic'))) === 'bearer' ? 'bearer' : 'basic',
            'bsre_username' => trim($get('bsre_username', '')),
            'bsre_password' => $get('bsre_password', ''),
            'bsre_tampilan' => $tampilan,
            'bsre_timeout' => $timeout,
            'bsre_fallback_internal' => ($get('bsre_fallback_internal', '0') === '1'),
            'bsre_verify_ssl' => ($get('bsre_verify_ssl', '1') !== '0'),
        ];
    }

    public function getModeLabel(): string
    {
        $mode = $this->getConfig()['mode'];
        if ($mode === 'bsre') {
            return 'BSrE BSSN (Produksi)';
        }
        if ($mode === 'bsre_sandbox') {
            return 'BSrE Sandbox (Simulasi)';
        }
        return 'TTE Internal RS';
    }

    /**
     * Ambil NIK KTP 16 digit milik user yang login dari tabel pegawai (cocokkan pegawai.nik = mlite_users.username).
     */
    public function resolveSignerNik(array $user): string
    {
        $username = trim((string)($user['username'] ?? ''));
        $candidates = [];

        if (!empty($user['nik_bsre'])) {
            $candidates[] = (string)$user['nik_bsre'];
        }
        if ($username !== '') {
            try {
                $st = $this->pdo->prepare("SELECT no_ktp FROM pegawai WHERE nik = ? LIMIT 1");
                $st->execute([$username]);
                $ktp = (string)$st->fetchColumn();
                if ($ktp !== '') {
                    $candidates[] = $ktp;
                }
            } catch (\Throwable $e) {
            }
            // Sebagian akun memakai NIK KTP 16 digit langsung sebagai username
            $candidates[] = $username;
        }

        foreach ($candidates as $raw) {
            $digits = preg_replace('/[^0-9]/', '', $raw);
            if (strlen($digits) === 16) {
                return $digits;
            }
        }
        return '';
    }

    public static function maskNik(string $nik): string
    {
        $digits = preg_replace('/[^0-9]/', '', $nik);
        if (strlen($digits) === 16) {
            return substr($digits, 0, 4) . '********' . substr($digits, -4);
        }
        if ($digits === '') {
            return '-';
        }
        return substr($digits, 0, 2) . str_repeat('*', max(2, strlen($digits) - 4)) . substr($digits, -2);
    }

    /**
     * Cek status sertifikat elektronik BSrE untuk NIK 16 digit tertentu.
     */
    public function checkUserCertStatus(string $nik, ?int $userId = null, string $username = ''): array
    {
        $cfg = $this->getConfig();
        $cleanNik = preg_replace('/[^0-9]/', '', trim($nik));
        $started = microtime(true);

        if (strlen($cleanNik) !== 16) {
            $this->writeAuditLog($userId, $username, $cleanNik, 'check_status', $cfg['mode'], '', '', 400, 'failed', 'NIK KTP 16 digit belum terisi di data pegawai.', 0);
            return [
                'status' => 'error',
                'cert_status' => 'NO_NIK',
                'nik_masked' => self::maskNik($cleanNik),
                'message' => 'NIK KTP 16 digit belum terisi pada data Kepegawaian (kolom pegawai.no_ktp).',
            ];
        }

        if ($cfg['mode'] === 'internal') {
            return [
                'status' => 'success',
                'cert_status' => 'INTERNAL_ONLY',
                'nik_masked' => self::maskNik($cleanNik),
                'message' => 'Mode aktif saat ini adalah TTE Internal RS. NIK 16 digit sudah siap jika nanti beralih ke BSrE.',
            ];
        }

        if ($cfg['mode'] === 'bsre_sandbox') {
            $dur = (int)round((microtime(true) - $started) * 1000);
            $this->writeAuditLog($userId, $username, $cleanNik, 'check_status', 'bsre_sandbox', '', '', 200, 'success', 'Sandbox: Sertifikat BSrE aktif (ISSUE).', $dur);
            return [
                'status' => 'success',
                'cert_status' => 'ISSUE',
                'nik_masked' => self::maskNik($cleanNik),
                'message' => '[Sandbox] Sertifikat elektronik BSrE untuk NIK ' . self::maskNik($cleanNik) . ' berstatus AKTIF (ISSUE).',
            ];
        }

        // Produksi BSrE: GET {base}/api/user/status/{nik}
        if ($cfg['bsre_base_url'] === '') {
            $this->writeAuditLog($userId, $username, $cleanNik, 'check_status', 'bsre', '', '', 0, 'failed', 'URL Gateway BSrE belum dikonfigurasi.', 0);
            return [
                'status' => 'error',
                'cert_status' => 'UNCONFIGURED',
                'nik_masked' => self::maskNik($cleanNik),
                'message' => 'URL Gateway BSrE belum diisi pada Pengaturan E-Signature.',
            ];
        }

        $url = $cfg['bsre_base_url'] . '/api/user/status/' . rawurlencode($cleanNik);
        $resp = $this->httpRequest('GET', $url, null, $cfg);
        $dur = (int)round((microtime(true) - $started) * 1000);

        if ($resp['curl_error'] !== '') {
            $this->writeAuditLog($userId, $username, $cleanNik, 'check_status', 'bsre', '', '', 0, 'failed', $resp['curl_error'], $dur);
            return [
                'status' => 'error',
                'cert_status' => 'NETWORK_ERROR',
                'nik_masked' => self::maskNik($cleanNik),
                'message' => 'Gagal menghubungi server BSrE: ' . $resp['curl_error'],
            ];
        }

        $json = json_decode($resp['body'], true);
        $certStatus = is_array($json) ? (string)($json['status'] ?? ($json['status_user'] ?? 'UNKNOWN')) : 'UNKNOWN';
        $apiMsg = is_array($json) ? (string)($json['message'] ?? ($json['error'] ?? '')) : '';

        $ok = ($resp['http_code'] >= 200 && $resp['http_code'] < 300);
        $this->writeAuditLog(
            $userId,
            $username,
            $cleanNik,
            'check_status',
            'bsre',
            '',
            '',
            $resp['http_code'],
            $ok ? 'success' : 'failed',
            $apiMsg !== '' ? $apiMsg : ('HTTP ' . $resp['http_code'] . ' / ' . $certStatus),
            $dur
        );

        return [
            'status' => $ok ? 'success' : 'error',
            'cert_status' => strtoupper($certStatus),
            'nik_masked' => self::maskNik($cleanNik),
            'http_code' => $resp['http_code'],
            'message' => $apiMsg !== '' ? $apiMsg : ($ok ? ('Status sertifikat BSrE: ' . strtoupper($certStatus)) : ('Gagal cek sertifikat BSrE (HTTP ' . $resp['http_code'] . ')')),
        ];
    }

    /**
     * Tandatangani byte PDF menggunakan driver aktif (Internal / BSrE Sandbox / BSrE Produksi)
     * lalu arsipkan permanen ke SignedDocumentVault.
     *
     * @param string $pdfBytes  PDF final (atau versi aktif sebelumnya untuk multi-sign incremental)
     * @param array  $user      Baris mlite_users penandatangan
     * @param string $passphrase Passphrase BSrE (atau password login MLITE untuk mode internal/sandbox) — TIDAK PERNAH disimpan
     * @param array  $docMeta   ['doc_type', 'doc_id', 'no_rawat', 'tag_koordinat' (opsional)]
     */
    public function signPdf(string $pdfBytes, array $user, string $passphrase, array $docMeta): array
    {
        if ($pdfBytes === '' || substr($pdfBytes, 0, 4) !== '%PDF') {
            throw new \InvalidArgumentException('Dokumen PDF belum siap untuk ditandatangani.');
        }

        $cfg = $this->getConfig();
        $mode = $cfg['mode'];
        $userId = isset($user['id']) ? (int)$user['id'] : null;
        $username = (string)($user['username'] ?? '');
        $signerName = (string)($user['fullname'] ?: $username);
        $docType = (string)($docMeta['doc_type'] ?? 'document');
        $docId = (string)($docMeta['doc_id'] ?? '');
        $noRawat = (string)($docMeta['no_rawat'] ?? '');
        $signedAt = date('Y-m-d H:i:s');

        // 1. MODE INTERNAL
        if ($mode === 'internal') {
            if (!password_verify($passphrase, (string)($user['password'] ?? ''))) {
                throw new \InvalidArgumentException('Kata sandi login akun MLITE tidak sesuai.');
            }
            $vaultRow = SignedDocumentVault::storeSignedPdf($this->pdo, [
                'no_rawat' => $noRawat,
                'doc_type' => $docType,
                'doc_id' => $docId,
                'provider' => 'internal',
                'signer_id' => $username,
                'signer_name' => $signerName,
                'signed_at' => $signedAt,
            ], $pdfBytes);

            return [
                'status' => 'success',
                'provider' => 'internal',
                'signed_pdf_bytes' => $pdfBytes,
                'vault' => $vaultRow,
                'message' => 'Dokumen berhasil di-TTE (Internal RS) dan diarsipkan.',
            ];
        }

        // 2. RESOLVE NIK 16 DIGIT UNTUK BSrE / SANDBOX
        $nik = $this->resolveSignerNik($user);
        if (strlen($nik) !== 16) {
            if ($cfg['bsre_fallback_internal'] && password_verify($passphrase, (string)($user['password'] ?? ''))) {
                $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', $mode, $docType, $docId, 0, 'fallback', 'NIK 16 digit kosong — fallback ke TTE Internal RS.', 0);
                $vaultRow = SignedDocumentVault::storeSignedPdf($this->pdo, [
                    'no_rawat' => $noRawat,
                    'doc_type' => $docType,
                    'doc_id' => $docId,
                    'provider' => 'internal',
                    'signer_id' => $username,
                    'signer_name' => $signerName,
                    'signed_at' => $signedAt,
                ], $pdfBytes);
                return [
                    'status' => 'success',
                    'provider' => 'internal',
                    'fallback_used' => true,
                    'signed_pdf_bytes' => $pdfBytes,
                    'vault' => $vaultRow,
                    'message' => 'NIK BSrE belum lengkap — dokumen di-TTE dengan mode Fallback Internal RS.',
                ];
            }
            $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', $mode, $docType, $docId, 400, 'failed', 'NIK KTP 16 digit belum terdaftar di data pegawai.', 0);
            throw new \RuntimeException('NIK KTP 16 digit Anda belum terisi di data Kepegawaian (pegawai.no_ktp). Hubungi admin untuk melengkapi NIK BSrE.');
        }

        // 3. MODE BSrE SANDBOX (Simulasi end-to-end tanpa server eksternal)
        if ($mode === 'bsre_sandbox') {
            $started = microtime(true);
            if (trim($passphrase) === '') {
                throw new \InvalidArgumentException('Passphrase BSrE wajib diisi.');
            }
            if (!password_verify($passphrase, (string)($user['password'] ?? ''))) {
                $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', 'bsre_sandbox', $docType, $docId, 401, 'failed', 'Sandbox: Passphrase tidak sesuai password akun.', 0);
                throw new \InvalidArgumentException('[Sandbox BSrE] Passphrase tidak valid (pada mode Sandbox, gunakan kata sandi login MLITE Anda).');
            }

            // Append komentar audit non-destruktif setelah %%EOF (tetap PDF valid 100%) untuk simulasi byte berubah per versi
            $simulatedSignedPdf = $pdfBytes . "\n% BSrE-SANDBOX-SIGNER=" . preg_replace('/[^A-Za-z0-9._ -]/', '', $signerName) . " TIME=" . $signedAt . "\n";
            $dur = (int)round((microtime(true) - $started) * 1000);

            $vaultRow = SignedDocumentVault::storeSignedPdf($this->pdo, [
                'no_rawat' => $noRawat,
                'doc_type' => $docType,
                'doc_id' => $docId,
                'provider' => 'bsre_sandbox',
                'signer_id' => $username,
                'signer_name' => $signerName,
                'signed_at' => $signedAt,
            ], $simulatedSignedPdf);

            $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', 'bsre_sandbox', $docType, $docId, 200, 'success', 'Sandbox: PDF berhasil ditandatangani (v' . $vaultRow['version'] . ').', $dur);

            return [
                'status' => 'success',
                'provider' => 'bsre_sandbox',
                'signed_pdf_bytes' => $simulatedSignedPdf,
                'vault' => $vaultRow,
                'message' => '[Sandbox BSrE] Dokumen berhasil ditandatangani & diarsipkan (Versi ' . $vaultRow['version'] . ').',
            ];
        }

        // 4. MODE BSrE PRODUKSI (POST /api/sign/pdf)
        if ($cfg['bsre_base_url'] === '') {
            throw new \RuntimeException('URL Gateway BSrE belum diisi pada Pengaturan E-Signature.');
        }

        $tmpPdf = tempnam(sys_get_temp_dir(), 'bsre_in_');
        if ($tmpPdf === false || @file_put_contents($tmpPdf, $pdfBytes) === false) {
            throw new \RuntimeException('Gagal menyiapkan file sementara untuk pengiriman ke BSrE.');
        }

        $started = microtime(true);
        try {
            $postFields = [
                'file' => new \CURLFile($tmpPdf, 'application/pdf', preg_replace('/[^A-Za-z0-9_.-]/', '_', $docType . '_' . $docId) . '.pdf'),
                'nik' => $nik,
                'passphrase' => $passphrase,
                'tampilan' => $cfg['bsre_tampilan'],
            ];
            if ($cfg['bsre_tampilan'] === 'visible' && !empty($docMeta['tag_koordinat'])) {
                $postFields['tag_koordinat'] = (string)$docMeta['tag_koordinat'];
                $postFields['image'] = 'false';
                $postFields['width'] = '120';
                $postFields['height'] = '60';
            }

            $url = $cfg['bsre_base_url'] . '/api/sign/pdf';
            $resp = $this->httpRequest('POST', $url, $postFields, $cfg);
            $dur = (int)round((microtime(true) - $started) * 1000);
        } finally {
            @unlink($tmpPdf);
            // Hapus variabel passphrase dari memori secepat mungkin
            unset($postFields, $passphrase);
        }

        if ($resp['curl_error'] !== '') {
            $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', 'bsre', $docType, $docId, 0, 'failed', $resp['curl_error'], $dur);
            throw new \RuntimeException('Koneksi ke server BSrE gagal: ' . $resp['curl_error']);
        }

        if ($resp['http_code'] >= 200 && $resp['http_code'] < 300 && substr($resp['body'], 0, 4) === '%PDF') {
            $certifiedBytes = $resp['body'];
            $vaultRow = SignedDocumentVault::storeSignedPdf($this->pdo, [
                'no_rawat' => $noRawat,
                'doc_type' => $docType,
                'doc_id' => $docId,
                'provider' => 'bsre',
                'signer_id' => $username,
                'signer_name' => $signerName,
                'signed_at' => $signedAt,
            ], $certifiedBytes);

            $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', 'bsre', $docType, $docId, $resp['http_code'], 'success', 'PDF tersertifikasi BSrE tersimpan (v' . $vaultRow['version'] . ').', $dur);

            return [
                'status' => 'success',
                'provider' => 'bsre',
                'signed_pdf_bytes' => $certifiedBytes,
                'vault' => $vaultRow,
                'message' => 'Dokumen berhasil ditandatangani BSrE (Tersertifikasi PAdES, Versi ' . $vaultRow['version'] . ').',
            ];
        }

        // Parse pesan error BSrE secara aman (tanpa pernah membocorkan kredensial/passphrase)
        $errJson = json_decode($resp['body'], true);
        $errMsg = is_array($errJson)
            ? (string)($errJson['error'] ?? ($errJson['message'] ?? 'Respon BSrE tidak valid'))
            : ('Gagal menandatangani di server BSrE (HTTP ' . $resp['http_code'] . ')');

        $this->writeAuditLog($userId, $username, $nik, 'sign_pdf', 'bsre', $docType, $docId, $resp['http_code'], 'failed', $errMsg, $dur);
        throw new \RuntimeException('BSrE menolak penandatanganan: ' . $errMsg);
    }

    protected function httpRequest(string $method, string $url, ?array $postFields, array $cfg): array
    {
        if (!function_exists('curl_init')) {
            return ['http_code' => 0, 'body' => '', 'curl_error' => 'Ekstensi PHP cURL tidak aktif.'];
        }
        $ch = curl_init();
        $headers = ['Accept: application/pdf, application/json'];
        if ($cfg['bsre_auth_type'] === 'bearer' && $cfg['bsre_password'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['bsre_password'];
        }

        $opts = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => (int)$cfg['bsre_timeout'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => (bool)$cfg['bsre_verify_ssl'],
            CURLOPT_SSL_VERIFYHOST => $cfg['bsre_verify_ssl'] ? 2 : 0,
        ];
        if ($cfg['bsre_auth_type'] === 'basic' && $cfg['bsre_username'] !== '') {
            $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
            $opts[CURLOPT_USERPWD] = $cfg['bsre_username'] . ':' . $cfg['bsre_password'];
        }
        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            if ($postFields !== null) {
                $opts[CURLOPT_POSTFIELDS] = $postFields;
            }
        }

        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'http_code' => $code,
            'body' => is_string($body) ? $body : '',
            'curl_error' => (string)$err,
        ];
    }

    protected function writeAuditLog(
        ?int $userId,
        string $username,
        string $nik,
        string $action,
        string $provider,
        string $docType,
        string $docId,
        int $httpCode,
        string $status,
        string $errorMessage,
        int $durationMs
    ): void {
        try {
            $st = $this->pdo->prepare("
                INSERT INTO mlite_bsre_logs
                (user_id, username, nik_masked, action, provider, doc_type, doc_id, http_code, status, error_message, duration_ms, ip_address, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $st->execute([
                $userId,
                mb_substr($username, 0, 64),
                self::maskNik($nik),
                mb_substr($action, 0, 32),
                mb_substr($provider, 0, 24),
                mb_substr($docType, 0, 60),
                mb_substr($docId, 0, 64),
                $httpCode,
                mb_substr($status, 0, 24),
                mb_substr($errorMessage, 0, 250),
                $durationMs,
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
        }
    }
}
