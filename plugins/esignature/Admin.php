<?php
namespace Plugins\Esignature;

use Systems\AdminModule;

class Admin extends AdminModule
{
    public function navigation()
    {
        return [
            'Kelola' => 'manage',
            'Pengaturan' => 'settings'
        ];
    }

    public function getManage()
    {
        $pdo = $this->db()->pdo();
        \Systems\Lib\SignedDocumentVault::ensureSchema($pdo);
        $esign = new \Systems\Lib\EsignService($pdo, $this->settings);

        $signatures = $this->db('mlite_esignatures')->desc('id')->limit(50)->toArray();
        $vaultDocs = [];
        $bsreLogs = [];
        try {
            $vaultDocs = $pdo->query("SELECT * FROM mlite_signed_documents ORDER BY id DESC LIMIT 60")->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $bsreLogs  = $pdo->query("SELECT * FROM mlite_bsre_logs ORDER BY id DESC LIMIT 60")->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
        }

        return $this->draw('manage.html', [
            'signatures' => htmlspecialchars_array($signatures),
            'vault_docs' => htmlspecialchars_array($vaultDocs),
            'bsre_logs' => htmlspecialchars_array($bsreLogs),
            'esign_mode_label' => htmlspecialchars($esign->getModeLabel(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'esign_mode' => htmlspecialchars($esign->getConfig()['mode'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);
    }

    public function getSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'esignature', 'manage']));
        }
        $pdo = $this->db()->pdo();
        \Systems\Lib\SignedDocumentVault::ensureSchema($pdo);
        $esign = new \Systems\Lib\EsignService($pdo, $this->settings);
        $cfg = $esign->getConfig();
        $master_berkas_digital = $this->db('master_berkas_digital')->toArray();

        $totalPegawai = 0;
        $readyNik = 0;
        try {
            $totalPegawai = (int)$pdo->query("SELECT COUNT(*) FROM pegawai")->fetchColumn();
            $readyNik = (int)$pdo->query("SELECT COUNT(*) FROM pegawai WHERE CHAR_LENGTH(TRIM(no_ktp)) = 16")->fetchColumn();
        } catch (\Throwable $e) {
        }

        $userId = $_SESSION['mlite_user'] ?? null;
        $curUser = $userId ? ($this->db('mlite_users')->where('id', $userId)->oneArray() ?: []) : [];
        $myNik = $esign->resolveSignerNik($curUser);

        return $this->draw('settings.html', [
            'settings' => $this->settings('esignature'),
            'cfg' => $cfg,
            'has_bsre_password' => ($cfg['bsre_password'] !== ''),
            'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital),
            'total_pegawai' => $totalPegawai,
            'ready_nik' => $readyNik,
            'my_nik_masked' => \Systems\Lib\EsignService::maskNik($myNik),
            'my_nik_ready' => (strlen($myNik) === 16),
        ]);
    }

    public function postSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'esignature', 'manage']));
        }

        $allowed = [
            'kode_berkasdigital',
            'mode',
            'bsre_base_url',
            'bsre_auth_type',
            'bsre_username',
            'bsre_password',
            'bsre_tampilan',
            'bsre_timeout',
            'bsre_fallback_internal',
            'bsre_verify_ssl',
        ];

        $input = isset($_POST['esignature']) && is_array($_POST['esignature']) ? $_POST['esignature'] : [];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $input)) {
                if (in_array($key, ['bsre_fallback_internal', 'bsre_verify_ssl'], true)) {
                    $this->saveEsignSetting($key, '0');
                }
                continue;
            }
            $val = trim((string)$input[$key]);
            if ($key === 'bsre_password' && $val === '') {
                // Kosongkan berarti pertahankan secret tersimpan
                continue;
            }
            if ($key === 'mode' && !in_array($val, ['internal', 'bsre_sandbox', 'bsre'], true)) {
                $val = 'internal';
            }
            if ($key === 'bsre_tampilan' && !in_array($val, ['invisible', 'visible'], true)) {
                $val = 'invisible';
            }
            if ($key === 'bsre_auth_type' && !in_array($val, ['basic', 'bearer'], true)) {
                $val = 'basic';
            }
            if ($key === 'bsre_timeout') {
                $t = (int)$val;
                $val = (string)max(5, min(60, $t ?: 20));
            }
            $this->saveEsignSetting($key, $val);
        }

        $this->notify('success', 'Pengaturan E-Signature & BSrE berhasil disimpan.');
        redirect(url([ADMIN, 'esignature', 'settings']));
    }

    private function saveEsignSetting(string $field, string $value): void
    {
        $pdo = $this->db()->pdo();
        $chk = $pdo->prepare("SELECT COUNT(*) FROM mlite_settings WHERE module = 'esignature' AND field = ?");
        $chk->execute([$field]);
        if ((int)$chk->fetchColumn() > 0) {
            $upd = $pdo->prepare("UPDATE mlite_settings SET value = ? WHERE module = 'esignature' AND field = ?");
            $upd->execute([$value, $field]);
        } else {
            $ins = $pdo->prepare("INSERT INTO mlite_settings (module, field, value) VALUES ('esignature', ?, ?)");
            $ins->execute([$field, $value]);
        }
    }

    /**
     * Endpoint AJAX: Cek status sertifikat elektronik BSrE untuk akun yang sedang login (atau NIK uji khusus admin).
     */
    public function anyCheckbsrestatus()
    {
        while (ob_get_level()) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        try {
            $userId = $_SESSION['mlite_user'] ?? null;
            if (!$userId) {
                throw new \RuntimeException('Sesi login tidak valid.');
            }
            $user = $this->db('mlite_users')->where('id', $userId)->oneArray();
            if (!is_array($user) || empty($user)) {
                throw new \RuntimeException('Pengguna tidak ditemukan.');
            }
            $esign = new \Systems\Lib\EsignService($this->db()->pdo(), $this->settings);
            $nik = '';
            if (($user['role'] ?? '') === 'admin' && !empty($_REQUEST['nik'])) {
                $nik = preg_replace('/[^0-9]/', '', (string)$_REQUEST['nik']);
            }
            if ($nik === '') {
                $nik = $esign->resolveSignerNik($user);
            }
            $res = $esign->checkUserCertStatus($nik, (int)$user['id'], (string)$user['username']);
            echo json_encode($res);
            exit();
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            exit();
        }
    }

    /**
     * Endpoint terproteksi untuk mengunduh/melihat file PDF tersertifikasi dari Signed Document Vault.
     */
    public function anyDownloadvault($id = null)
    {
        $userId = $_SESSION['mlite_user'] ?? null;
        if (!$userId) {
            http_response_code(403);
            exit('Akses ditolak.');
        }
        $docId = (int)($id ?: ($_GET['id'] ?? 0));
        if ($docId <= 0) {
            http_response_code(400);
            exit('ID dokumen tidak valid.');
        }
        $doc = \Systems\Lib\SignedDocumentVault::getDocumentById($this->db()->pdo(), $docId);
        if (!$doc) {
            http_response_code(404);
            exit('Arsip PDF tersertifikasi tidak ditemukan.');
        }
        $bytes = @file_get_contents($doc['absolute_path']);
        if ($bytes === false || substr($bytes, 0, 4) !== '%PDF') {
            http_response_code(500);
            exit('Berkas PDF tidak dapat dibaca.');
        }
        while (ob_get_level()) {
            @ob_end_clean();
        }
        $inline = (($_GET['mode'] ?? 'inline') !== 'download');
        $fname = preg_replace('/[^A-Za-z0-9._-]/', '_', ($doc['doc_type'] . '_' . $doc['doc_id'] . '_v' . $doc['version'] . '.pdf'));
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $fname . '"');
        echo $bytes;
        exit();
    }

    public function getSign($ref_type, $ref_id)
    {
        // $this->core->addJS(url('plugins/esignature/assets/signature_pad.min.js'));
        // $this->core->addJS(url('plugins/esignature/assets/esignature.js'));

        $signer_role = 'dokter'; // Default for admin/staff
        $signer_id = $this->core->getUserInfo('username');
        $signer_name = $this->core->getUserInfo('fullname');

        // Logic to detect if patient (if this was a public portal or kiosk)
        // For now, assume logged in user is signing
        
        exit($this->draw('sign.html', [
            'ref_type' => $ref_type,
            'ref_id' => $ref_id,
            'signer_role' => $signer_role,
            'signer_id' => $signer_id,
            'signer_name' => $signer_name
        ]));
    }

    public function postSaveSignature()
    {
        // Disable error reporting for JSON response
        error_reporting(0);
        ini_set('display_errors', 0);
        
        // Clear buffer
        while (ob_get_level()) {
            ob_end_clean();
        }
        
        header('Content-Type: application/json');

        try {
            if (!isset($_POST['ref_type']) || !isset($_POST['ref_id']) || !isset($_POST['passphrase'])) {
                throw new \Exception("Missing parameters");
            }

            $ref_type = $_POST['ref_type'];
            $ref_id = $_POST['ref_id'];
            $passphrase = $_POST['passphrase']; 
            
            // Verifikasi Password Login
            $userId = $_SESSION['mlite_user'] ?? null;
            if (!$userId) throw new \Exception("Sesi login tidak valid, silakan login ulang.");
            $user = $this->db('mlite_users')->where('id', $userId)->oneArray();
            if (!$user) throw new \Exception("Pengguna tidak ditemukan.");
            
            if (!password_verify(trim($passphrase), $user['password'])) {
                throw new \Exception("Kata sandi (Passphrase) tidak valid!");
            }
            
            $filename = 'sign_' . time() . '_' . uniqid() . '.png';
            $dir = WEBAPPS_PATH . '/berkas/esignature/';
            
            if (!file_exists($dir)) {
                if (!mkdir($dir, 0755, true)) {
                    throw new \Exception("Failed to create directory: $dir");
                }
            }

            if (!is_writable($dir)) {
                throw new \Exception("Directory not writable: $dir");
            }

            $path = $dir . $filename;
            
            // Buat gambar transparan 1x1 pixel
            $img = imagecreatetruecolor(1, 1);
            imagesavealpha($img, true);
            $color = imagecolorallocatealpha($img, 0, 0, 0, 127);
            imagefill($img, 0, 0, $color);
            if (!imagepng($img, $path)) {
                 imagedestroy($img);
                 throw new \Exception("Failed to save image file");
            }
            imagedestroy($img);

            // Perbaikan: gunakan hash acak unik alih-alih hash dari file gambar yang identik
            $hash = hash('sha256', uniqid('', true) . bin2hex(random_bytes(16)));

            $signedAt = date('Y-m-d H:i:s');
            $sigRecord = [
                'ref_type' => $ref_type,
                'ref_id' => $ref_id,
                'signer_role' => $user['role'] ?? 'unknown',
                'signer_id' => $user['username'] ?? 'unknown',
                'signer_name' => $user['fullname'] ?? 'unknown',
                'signature_path' => $filename,
                'signature_hash' => $hash,
                'signed_at' => $signedAt,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'legal_basis' => 'UU ITE No 11 Tahun 2008',
                'audit_json' => json_encode([
                    'server' => $_SERVER,
                    'headers' => function_exists('apache_request_headers') ? apache_request_headers() : []
                ])
            ];
            $save = $this->db('mlite_esignatures')->save($sigRecord);
            
            if (!$save) {
                 throw new \Exception("Database save failed");
            }

            $instansi = (string)($this->settings->get('settings.nama_instansi') ?: 'RSGM Gusti Hasan Aman');
            $qrPayload = \Systems\Lib\TteQrHelper::buildMetadataPayload($sigRecord, $instansi);

            echo json_encode([
                'status' => 'success',
                'hash' => $hash,
                'qr_payload' => $qrPayload,
                'signer_name' => $sigRecord['signer_name'],
                'signed_at' => $signedAt
            ]);

        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
        }
        
        exit;
    }

    public function getGeneratePdf($ref_type, $ref_id)
    {
        try {
            $signatures = $this->db('mlite_esignatures')
            ->where('ref_type', $ref_type)
            ->where('ref_id', $ref_id)
            ->toArray();
            
        // Use mPDF (Standard in mLITE)
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 
            'format' => 'A4', 
            'margin_top' => 25,
            'margin_bottom' => 25,
            'margin_left' => 30,
            'margin_right' => 20
        ]);

        // Watermark
        $mpdf->SetWatermarkText('SIGNED ELECTRONICALLY');
        $mpdf->showWatermarkText = true;
        $mpdf->watermark_font = 'DejaVuSansCondensed';
        $mpdf->watermarkTextAlpha = 0.05;

        $html = '
        <style>
            body { font-family: sans-serif; }
            .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 20px; }
            .content { margin-bottom: 30px; }
            .signature-box { border: 1px solid #ccc; padding: 10px; display: inline-block; width: 50%; margin: 5px; vertical-align: top; }
            .footer { border-top: 1px solid #ccc; margin-top: 10px; padding-top: 10px; font-size: 0.8em; color: #666; }
            
            /* CSS from riwayat.perawatan.html */
            table td, table th { padding: 5px; }
            .tbl_form { border-collapse: collapse; }
            .tbl_form td { border: 1px solid #000; }
        </style>
        
        <div class="content">';
        
        // Load external content
        $contentFile = WEBAPPS_PATH . '/../admin/tmp/'.$ref_type.'.html';
        if (file_exists($contentFile)) {
            $rawContent = file_get_contents($contentFile);
            
            // Clean up: Remove <del> tags and modal elements that shouldn't be in PDF
            $rawContent = preg_replace('/<del>.*?<\/del>/s', '', $rawContent);
            $rawContent = preg_replace('/<div class="modal-header">.*?<\/div>/s', '', $rawContent);
            $rawContent = preg_replace('/<div class="modal-footer">.*?<\/div>/s', '', $rawContent);
            $rawContent = preg_replace('/<a.*?class="btn.*?>.*?<\/a>/s', '', $rawContent); // Remove buttons
            
            $html .= $rawContent;
        } else {
            $html .= '<p>Konten riwayat perawatan tidak ditemukan.</p>';
        }

        $html .= '</div>
        <div class="signer">
        <h3>Tanda Tangan Elektronik:</h3>
        <div style="width: 100%;">';

        foreach ($signatures as $sig) {
            $path = WEBAPPS_PATH . '/berkas/esignature/' . $sig['signature_path'];
            $verifyUrl = url(['esignature', 'verify', $sig['signature_hash']]);

            if (file_exists($path)) {
                $html .= '
                <div class="signature-box">
                    <table width="100%">
                        <tr>
                            <td width="60%" align="center">
                                <img src="'.$path.'" height="80" /><br>
                                <strong>'.$sig['signer_name'].'</strong><br>
                                <small>'.$sig['signer_role'].'</small><br>
                                <small>'.date('d-m-Y H:i', strtotime($sig['signed_at'])).'</small>
                            </td>
                            <td width="40%" align="center">
                                <barcode code="'.$sig['signature_hash'].'" type="QR" class="barcode" size="0.8" error="M" disableborder="1" />
                                <br>
                                <br>
                                <small>Scan to Verify</small>
                            </td>
                        </tr>
                        <tr>
                            <td style="font-size: 8px; color: #888; word-break: break-all;text-align: center;">
                                Hash: '.substr($sig['signature_hash'], 0, 20).'...
                            </td>
                            <td>
                            </td>
                        </tr>
                    </table>
                </div>';
            }
        }
        
        $html .= '</div>';

        $mpdf->shrink_tables_to_fit = 1;
        $mpdf->use_kwt = true;

        $mpdf->WriteHTML($html);

        // Footer with global QR if needed or page numbers
        $mpdf->SetHTMLFooter('
        <p style="font-size: 9px; color: #888; word-break: break-all;">
            Dokumen ini resmi dan telah ditandatangani secara elektronik sesuai dengan Peraturan Direktur '.$this->settings('settings.nama_instansi').' dan '.$sig['legal_basis'].'
        </p>
        <div class="footer">
            <table width="100%">
                <tr>
                    <td width="50%">Dicetak pada: '.date('d-m-Y H:i').'</td>
                    <td width="50%" align="right">Halaman {PAGENO} dari {nbpg}</td>
                </tr>
            </table>
        </div>');

        // Check if uploads/berkasrawat/pages/upload exists, if not create it
        $uploadDir = WEBAPPS_PATH . '/berkasrawat/pages/upload/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $timestamp = date('YmdHis');
        $fileName = 'doc_'.$ref_id.'_'.$timestamp.'.pdf';
        $filePath = $uploadDir . $fileName;

        // Save to file
        $mpdf->Output($filePath, 'F');

        // Insert to berkas_digital_perawatan
        if (file_exists($filePath)) {
            $this->db('berkas_digital_perawatan')->save([
                'no_rawat' => revertNorawat($ref_id), // Assuming ref_id is no_rawat
                'kode' => $this->settings('esignature.kode_berkasdigital'), // Example code for E-Signed Doc, adjust as needed
                'lokasi_file' => 'pages/upload/' . $fileName
            ]);
        }

        // Also output to browser
        $mpdf->Output($fileName, 'I');
        exit;
        } catch (\Throwable $e) {
            echo "<h1>PDF Error</h1><p>" . $e->getMessage() . "</p>";
            echo "<pre>" . $e->getTraceAsString() . "</pre>";
            exit;
        }
    }
}
