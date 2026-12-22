<?php
/**
 * mLITE Background Auto-Send SATUSEHAT
 *
 * Memindai kunjungan yang sudah closing/billing dalam rentang lookback,
 * lalu memanggil endpoint internal /satu-sehat/... satu per satu.
 *
 * Endpoint pengiriman memakai exit(), sehingga tidak bisa dipanggil in-process.
 * Karena itu cron ini memakai HTTP GET ke base URL aplikasi.
 *
 * Penggunaan CLI:
 *   php cron_satusehat.php [--force] [--dry-run] [--max=50] [--trigger=manual]
 *
 * Keterangan:
 *   --force    : tetap jalan meski setting auto_send = 0
 *   --dry-run  : hanya tampilkan rencana, tidak mengirim
 *   --max=N    : batasi jumlah kunjungan yang diproses (default 200)
 *   --trigger=S: label pemicu pada log monitoring (default: cron)
 *
 * Penjadwalan:
 *   Windows : jalankan run_satusehat_sync.bat via Task Scheduler
 *   Linux   : * /15 * * * * php /path/cron_satusehat.php >> /path/tmp/satusehat_auto.log 2>&1
 */

if (php_sapi_name() !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('CLI only');
}

define('BASE_DIR', __DIR__);
@chdir(BASE_DIR);
$_SERVER['SCRIPT_NAME'] = '/cron_satusehat.php';
require_once BASE_DIR . '/config.php';
require_once BASE_DIR . '/systems/lib/Autoloader.php';

// Fallback autoloader berbasis BASE_DIR agar tidak bergantung pada cwd/SCRIPT_NAME di Linux cron.
spl_autoload_register(function (string $className): void {
    $parts = explode('\\', $className);
    $file = array_pop($parts);
    $abs = BASE_DIR . '/' . strtolower(implode('/', $parts)) . '/' . $file . '.php';
    if (is_readable($abs)) {
        require_once $abs;
    }
});

set_time_limit(0);
ini_set('memory_limit', '512M');

\Systems\Lib\QueryWrapper::connect('mysql:host=' . DBHOST . ';port=' . DBPORT . ';dbname=' . DBNAME, DBUSER, DBPASS);

class SatuSehatCliMain extends \Systems\Main
{
    public function __construct()
    {
        $dsn = 'mysql:host=' . DBHOST . ';port=' . DBPORT . ';dbname=' . DBNAME;
        \Systems\Lib\QueryWrapper::connect($dsn, DBUSER, DBPASS);
        $this->router = new \Systems\Lib\Router($this);
        $this->settings = new \Systems\Lib\Settings($this);
    }
}

$argvList = array_slice($argv, 1);
$force = in_array('--force', $argvList, true);
$dryRun = in_array('--dry-run', $argvList, true);
$max = 200;
$lookbackOverride = null;
$trigger = 'cron';
foreach ($argvList as $arg) {
    if (strpos($arg, '--max=') === 0) {
        $max = max(1, (int) substr($arg, 6));
    } elseif (strpos($arg, '--lookback=') === 0) {
        $lookbackOverride = max(1, (int) substr($arg, 11));
    } elseif (strpos($arg, '--trigger=') === 0) {
        $trigger = preg_replace('/[^a-zA-Z0-9_-]/', '', substr($arg, 10));
        if ($trigger === '') {
            $trigger = 'cron';
        }
    }
}

$core = new SatuSehatCliMain();
$appTz = trim((string) $core->settings->get('settings.timezone'));
if ($appTz !== '') {
    @date_default_timezone_set($appTz);
}

$now = date('Y-m-d H:i:s');
echo "====================================================================\n";
echo "  mLITE - AUTO SEND SATUSEHAT\n";
echo "  Waktu Eksekusi : {$now}\n";
echo "  Mode           : " . ($dryRun ? 'DRY-RUN' : 'KIRIM') . ($force ? ' (force)' : '') . "\n";
echo "====================================================================\n\n";

$enabled = (string) $core->settings->get('satu_sehat.auto_send');
if ($enabled !== '1' && !$force) {
    echo "Auto-send nonaktif (satu_sehat.auto_send != 1). Gunakan --force untuk memaksa.\n";
    exit(0);
}

$lookback = (int) $core->settings->get('satu_sehat.auto_lookback');
if ($lookback < 1) {
    $lookback = 7;
}
if ($lookbackOverride !== null) {
    $lookback = $lookbackOverride;
}
$baseUrl = trim((string) $core->settings->get('satu_sehat.auto_baseurl'));
$baseUrl = rtrim($baseUrl, '/');

if ($baseUrl === '' && !$dryRun) {
    echo "[GAGAL] Base URL aplikasi belum diatur (Pengaturan Satu Sehat -> Base URL Aplikasi).\n";
    exit(1);
}

// Lock agar tidak ada dua proses berjalan bersamaan.
$lockDir = BASE_DIR . '/tmp';
if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0775, true);
}
$lockFile = $lockDir . '/satusehat_auto.lock';
$lockHandle = @fopen($lockFile, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "Proses lain sedang berjalan (lock: {$lockFile}). Keluar.\n";
    exit(0);
}

$logId = 0;
$logVisits = [];
$logFailures = [];

try {
    $admin = new \Plugins\Satu_Sehat\Admin($core);
    $admin->init();

    // Catat awal eksekusi untuk halaman monitoring.
    try {
        $logPdo = $core->db()->pdo();
        try {
            $logPdo->exec(
                "CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_auto_log` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `started_at` datetime NOT NULL,
                    `finished_at` datetime DEFAULT NULL,
                    `mode` varchar(20) NOT NULL DEFAULT 'run',
                    `triggered_by` varchar(50) DEFAULT NULL,
                    `lookback` int(11) NOT NULL DEFAULT 0,
                    `max_visits` int(11) NOT NULL DEFAULT 0,
                    `candidates` int(11) NOT NULL DEFAULT 0,
                    `visits` int(11) NOT NULL DEFAULT 0,
                    `steps` int(11) NOT NULL DEFAULT 0,
                    `ok_count` int(11) NOT NULL DEFAULT 0,
                    `fail_count` int(11) NOT NULL DEFAULT 0,
                    `status` varchar(20) NOT NULL DEFAULT 'running',
                    `summary` text DEFAULT NULL,
                    `details` longtext DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `started_at` (`started_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (\Throwable $e) {
        }
        $logStmt = $logPdo->prepare(
            "INSERT INTO `mlite_satu_sehat_auto_log`
             (`started_at`, `mode`, `triggered_by`, `lookback`, `max_visits`, `status`)
             VALUES (?, ?, ?, ?, ?, 'running')"
        );
        $logStmt->execute([$now, $dryRun ? 'dry-run' : 'run', $trigger, $lookback, $max]);
        $logId = (int) $logPdo->lastInsertId();
    } catch (\Throwable $e) {
        $logId = 0;
    }

    $cutoff = date('Y-m-d', strtotime('-' . ($lookback - 1) . ' days'));

    // Offset bergilir agar kunjungan baru tidak terhalang limit ketika jumlah
    // kandidat dalam lookback lebih banyak dari --max.
    // Query kandidat terpusat di Admin::getAutoSendCandidates() (exclude Batal & auto-wrap offset).
    $offsetFile = $lockDir . '/satusehat_auto.offset';
    $offset = 0;
    $rows = $admin->getAutoSendCandidates($lookback, $max, $offset);

    echo "Lookback       : {$lookback} hari (sejak {$cutoff})\n";
    echo "Offset         : {$offset}\n";
    echo "Kandidat       : " . count($rows) . " kunjungan\n";
    echo "Base URL       : {$baseUrl}\n\n";

    $totalVisits = 0;
    $totalSteps = 0;
    $totalOk = 0;
    $totalFail = 0;
    $notClosed = 0;
    $lastFlushedVisited = 0;
    $scannedCount = 0;

    $flushAutoLog = function ($statusVal, $summaryText, $isFinal = false) use (
        $core,
        $logId,
        $rows,
        &$totalVisits,
        &$totalSteps,
        &$totalOk,
        &$totalFail,
        &$offset,
        &$logVisits,
        &$logFailures
    ) {
        if ($logId <= 0) {
            return;
        }
        try {
            $logDetails = json_encode(
                ['offset' => $offset, 'visits' => $logVisits, 'failures' => $logFailures],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            $logStmt = $core->db()->pdo()->prepare(
                "UPDATE `mlite_satu_sehat_auto_log`
                 SET `finished_at`=?, `candidates`=?, `visits`=?, `steps`=?, `ok_count`=?,
                     `fail_count`=?, `status`=?, `summary`=?, `details`=?
                 WHERE `id`=?"
            );
            $logStmt->execute([
                $isFinal ? date('Y-m-d H:i:s') : null,
                count($rows),
                $totalVisits,
                $totalSteps,
                $totalOk,
                $totalFail,
                $statusVal,
                $summaryText,
                $logDetails,
                $logId,
            ]);
        } catch (\Throwable $e) {
        }
    };

    $flushAutoLog('running', 'Memindai ' . count($rows) . ' kandidat...');

    foreach ($rows as $reg) {
        $noRawat = isset($reg['no_rawat']) ? $reg['no_rawat'] : '';
        if ($noRawat === '') {
            continue;
        }
        $scannedCount++;

        $plan = $admin->getAutoSendPlan($noRawat);
        if (!is_array($plan)) {
            continue;
        }

        $planStatus = isset($plan['status']) ? (string) $plan['status'] : '';
        $steps = isset($plan['steps']) && is_array($plan['steps']) ? $plan['steps'] : [];

        if ($planStatus === 'not_closed') {
            $notClosed++;
            if (count($logVisits) < 200) {
                $logVisits[] = [
                    'no_rawat' => $noRawat,
                    'status' => $planStatus,
                    'steps' => 0,
                    'ok' => 0,
                    'fail' => 0,
                    'note' => 'Belum closing/billing',
                ];
            }
            if (($scannedCount - $lastFlushedVisited) >= 20) {
                $flushAutoLog('running', "Memproses {$scannedCount}/" . count($rows) . " kandidat (diproses: {$totalVisits}, berhasil: {$totalOk}, gagal: {$totalFail})...");
                $lastFlushedVisited = $scannedCount;
            }
            continue;
        }

        if (count($steps) === 0) {
            if (count($logVisits) < 200) {
                $logVisits[] = [
                    'no_rawat' => $noRawat,
                    'status' => $planStatus,
                    'steps' => 0,
                    'ok' => 0,
                    'fail' => 0,
                    'note' => 'Tidak ada langkah yang siap dikirim',
                ];
            }
            if (($scannedCount - $lastFlushedVisited) >= 20) {
                $flushAutoLog('running', "Memproses {$scannedCount}/" . count($rows) . " kandidat (diproses: {$totalVisits}, berhasil: {$totalOk}, gagal: {$totalFail})...");
                $lastFlushedVisited = $scannedCount;
            }
            continue;
        }

        $totalVisits++;
        $logVisit = [
            'no_rawat' => $noRawat,
            'status' => $planStatus,
            'steps' => count($steps),
            'ok' => 0,
            'fail' => 0,
            'note' => $dryRun ? 'DRY-RUN' : '',
        ];
        echo "[" . $totalVisits . "] {$noRawat} ({$planStatus}, " . count($steps) . " langkah)\n";

        $failedSteps = [];
        $depMap = [
            'clinical_impression' => ['condition'],
            'encounter_finish' => ['condition'],
            'medication_dispense' => ['medication_request'],
            'medication_statement' => ['medication_request'],
            'lab_specimen' => ['lab_request'],
            'lab_observation' => ['lab_request', 'lab_specimen'],
            'lab_diagnostic' => ['lab_request', 'lab_specimen'],
            'rad_specimen' => ['rad_request'],
            'rad_observation' => ['rad_request'],
            'rad_diagnostic' => ['rad_request'],
        ];

        foreach ($steps as $step) {
            $stepType = isset($step['type']) ? (string) $step['type'] : '';

            // Skip langkah dependen apabila prasyarat pada kunjungan ini barusan gagal.
            $blockedByDep = null;
            if (isset($depMap[$stepType])) {
                foreach ($depMap[$stepType] as $depType) {
                    if (!empty($failedSteps[$depType])) {
                        $blockedByDep = $depType;
                        break;
                    }
                }
            }
            if ($blockedByDep !== null) {
                echo "    ~ SKIP {$stepType} (prasyarat {$blockedByDep} gagal)\n";
                continue;
            }

            $url = $baseUrl . $step['url'];
            $totalSteps++;

            if ($dryRun) {
                echo "    - DRY  {$stepType} -> {$url}\n";
                continue;
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            $eval = \Plugins\Satu_Sehat\Admin::evaluateAutoSendStepResponse(
                $stepType,
                $httpCode,
                $curlErr,
                is_string($body) ? $body : ''
            );
            if ($eval['status'] === 'wait') {
                echo "    ~ WAIT {$stepType} ({$eval['message']})\n";
                continue;
            }
            if ($eval['status'] === 'partial') {
                // Sebagian item sudah terkirim (mis. 1 dari 2 order radiologi).
                // Tetap hitung sebagai gagal untuk visibilitas, TAPI jangan tandai
                // langkah ini gagal agar langkah lanjutan untuk item yang berhasil
                // tetap diproses. Item yang gagal akan dicoba lagi pada run berikutnya.
                $totalFail++;
                $logVisit['fail']++;
                echo "    ~ PART {$stepType} ({$eval['message']}) -> lanjut langkah berikutnya\n";
                if (count($logFailures) < 200) {
                    $logFailures[] = [
                        'no_rawat' => $noRawat,
                        'type' => $stepType . ' (partial)',
                        'http' => $httpCode,
                        'message' => (string) $eval['message'],
                    ];
                }
                continue;
            }
            if ($eval['status'] === 'ok') {
                $totalOk++;
                $logVisit['ok']++;
                echo "    + OK   {$stepType} (HTTP {$httpCode})\n";
            } else {
                $totalFail++;
                $logVisit['fail']++;
                $failedSteps[$stepType] = true;
                $snippet = (string) $eval['message'];
                echo "    - FAIL {$stepType} (HTTP {$httpCode}" . ($curlErr !== '' ? ", {$curlErr}" : '') . ") {$snippet}\n";
                if (count($logFailures) < 200) {
                    $logFailures[] = [
                        'no_rawat' => $noRawat,
                        'type' => $stepType,
                        'http' => $httpCode,
                        'message' => $snippet,
                    ];
                }
                // Jika Encounter gagal dibuat/diambil, hentikan langkah lanjutan pada kunjungan ini.
                if ($stepType === 'encounter') {
                    echo "    ! STOP kunjungan {$noRawat}: Encounter gagal, langkah lanjutan dilewati\n";
                    break;
                }
            }
        }

        if (count($logVisits) < 200) {
            $logVisits[] = $logVisit;
        }
        if (!$dryRun) {
            $flushAutoLog('running', "Memproses {$scannedCount}/" . count($rows) . " kandidat (kunjungan: {$totalVisits}, langkah: {$totalSteps}, berhasil: {$totalOk}, gagal: {$totalFail})...");
            $lastFlushedVisited = $scannedCount;
        }
    }

    if (!$dryRun) {
        $nextOffset = count($rows) < $max ? 0 : $offset + count($rows);
        @file_put_contents($offsetFile, (string) $nextOffset);
        if ($nextOffset > 0) {
            echo "Offset berikutnya: {$nextOffset}\n";
        }
    }

    echo "\n--------------------------------------------------------------------\n";
    echo "  Laporan Akhir (" . date('Y-m-d H:i:s') . ")\n";
    echo "  Kunjungan belum closing : {$notClosed}\n";
    echo "  Kunjungan diproses      : {$totalVisits}\n";
    echo "  Langkah dikirim         : {$totalSteps}\n";
    echo "  Berhasil                : {$totalOk}\n";
    echo "  Gagal                   : {$totalFail}\n";
    echo "====================================================================\n";

    if ($logId > 0) {
        $logStatus = $dryRun ? 'dry-run' : ($totalFail > 0 ? 'failed' : 'success');
        $logSummary = "Kunjungan diproses: {$totalVisits}, langkah: {$totalSteps}, berhasil: {$totalOk}, gagal: {$totalFail}";
        if ($notClosed > 0) {
            $logSummary .= ", belum closing: {$notClosed}";
        }
        $flushAutoLog($logStatus, $logSummary, true);
    }

    exit($totalFail > 0 ? 2 : 0);
} catch (\Throwable $e) {
    if ($logId > 0) {
        try {
            $logStmt = $core->db()->pdo()->prepare(
                "UPDATE `mlite_satu_sehat_auto_log`
                 SET `finished_at`=?, `status`='failed', `summary`=?
                 WHERE `id`=?"
            );
            $logStmt->execute([date('Y-m-d H:i:s'), 'Exception: ' . $e->getMessage(), $logId]);
        } catch (\Throwable $e2) {
        }
    }
    echo "\n[EXCEPTION FATAL]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    if (is_resource($lockHandle)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}
