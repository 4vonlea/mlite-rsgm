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
 *   php cron_satusehat.php [--force] [--dry-run] [--max=50] [--trigger=manual] [--backfill]
 *
 * Keterangan:
 *   --force    : tetap jalan meski setting auto_send = 0
 *   --dry-run  : hanya tampilkan rencana, tidak mengirim
 *   --max=N    : batasi jumlah kunjungan yang diproses (default 200)
 *   --trigger=S: label pemicu pada log monitoring (default: cron)
 *   --backfill : paksa mode backfill (lookback besar) sekarang, tanpa menunggu jadwal
 *   --lookback=N : override jumlah hari lookback (menonaktifkan backfill otomatis)
 *
 * Backfill otomatis (sekali sehari):
 *   Diatur lewat Pengaturan Satu Sehat -> "Lookback Backfill (hari)",
 *   "Jam Backfill", dan "Max Kunjungan Backfill". Pada tick cron pertama
 *   setelah jam tersebut, cron memakai lookback besar dengan offset sendiri,
 *   lalu kembali normal (lookback harian) sampai hari berikutnya.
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

/**
 * Normalisasi batas bulan: menerima YYYY-MM atau YYYY-MM-DD.
 * Mengembalikan Y-m-d, atau null jika tidak valid.
 */
function satusehat_month_bound($val, $endOfMonth = false)
{
    $val = trim((string) $val);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m)) {
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if ($y < 2000 || $y > 2100 || $mo < 1 || $mo > 12 || $d < 1 || $d > 31) {
            return null;
        }
        return $val;
    }
    if (preg_match('/^(\d{4})-(\d{2})$/', $val, $m)) {
        $y = (int) $m[1];
        $mo = (int) $m[2];
        if ($y < 2000 || $y > 2100 || $mo < 1 || $mo > 12) {
            return null;
        }
        $first = sprintf('%04d-%02d-01', $y, $mo);
        return $endOfMonth ? date('Y-m-t', strtotime($first)) : $first;
    }
    return null;
}

$argvList = array_slice($argv, 1);
$force = in_array('--force', $argvList, true);
$dryRun = in_array('--dry-run', $argvList, true);
$max = 200;
$maxOverride = false;
$lookbackOverride = null;
$trigger = 'cron';
$triggerOverride = false;
$forceBackfill = in_array('--backfill', $argvList, true);
$rangeFromArg = null;
$rangeToArg = null;
foreach ($argvList as $arg) {
    if (strpos($arg, '--max=') === 0) {
        $max = max(1, (int) substr($arg, 6));
        $maxOverride = true;
    } elseif (strpos($arg, '--lookback=') === 0) {
        $lookbackOverride = max(1, (int) substr($arg, 11));
    } elseif (strpos($arg, '--from=') === 0) {
        $rangeFromArg = satusehat_month_bound(substr($arg, 7), false);
    } elseif (strpos($arg, '--to=') === 0) {
        $rangeToArg = satusehat_month_bound(substr($arg, 5), true);
    } elseif (strpos($arg, '--trigger=') === 0) {
        $trigger = preg_replace('/[^a-zA-Z0-9_-]/', '', substr($arg, 10));
        if ($trigger === '') {
            $trigger = 'cron';
        }
        $triggerOverride = true;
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

// Job rentang bulan (dibuat dari halaman Monitoring Auto-Send).
$rangeJob = \Plugins\Satu_Sehat\Admin::readAutoSendRangeJob();
$rangeJobActive = \Plugins\Satu_Sehat\Admin::autoSendRangeJobActive($rangeJob);

$rangeMode = false;
$rangeManual = false;
$rangeFrom = null;
$rangeTo = null;
$rangeTotal = 0;
$rangeTotalKnown = false;
$rangeOffsetStart = 0;
$rangeCancelled = false;
$rangeDays = 0;

if (($rangeFromArg === null) !== ($rangeToArg === null)) {
    echo "[GAGAL] --from dan --to harus dipakai bersamaan.\n";
    exit(1);
}
if ($rangeFromArg !== null && $rangeToArg !== null) {
    if ($rangeFromArg > $rangeToArg) {
        echo "[GAGAL] --from tidak boleh lebih besar dari --to.\n";
        exit(1);
    }
    $rangeMode = true;
    $rangeManual = true;
    $rangeFrom = $rangeFromArg;
    $rangeTo = $rangeToArg;
} elseif ($rangeJobActive && is_array($rangeJob)) {
    $jFrom = satusehat_month_bound(isset($rangeJob['from']) ? $rangeJob['from'] : '', false);
    $jTo = satusehat_month_bound(isset($rangeJob['to']) ? $rangeJob['to'] : '', true);
    if ($jFrom !== null && $jTo !== null && $jFrom <= $jTo) {
        $rangeMode = true;
        $rangeFrom = $jFrom;
        $rangeTo = $jTo;
        $rangeTotal = max(0, (int) (isset($rangeJob['total']) ? $rangeJob['total'] : 0));
        $rangeTotalKnown = true;
        $rangeOffsetStart = max(0, (int) (isset($rangeJob['offset']) ? $rangeJob['offset'] : 0));
    }
}
if ($rangeMode) {
    $rangeDays = (int) floor((strtotime($rangeTo) - strtotime($rangeFrom)) / 86400) + 1;
}

$enabled = (string) $core->settings->get('satu_sehat.auto_send');
if ($enabled !== '1' && !$force && !$rangeMode) {
    echo "Auto-send nonaktif (satu_sehat.auto_send != 1). Gunakan --force untuk memaksa.\n";
    exit(0);
}

$lookback = (int) $core->settings->get('satu_sehat.auto_lookback');
if ($lookback < 1) {
    $lookback = 7;
}
if ($lookbackOverride !== null && !$rangeMode) {
    $lookback = $lookbackOverride;
}

// Backfill otomatis: sekali sehari memakai lookback besar (default 3 bulan).
$dailyLookback = $lookback;
$backfillLookback = (int) $core->settings->get('satu_sehat.auto_backfill_lookback');
if ($backfillLookback < 2) {
    $backfillLookback = 92;
}
$backfillMax = (int) $core->settings->get('satu_sehat.auto_backfill_max');
if ($backfillMax < 1) {
    $backfillMax = 300;
}
$backfillAt = trim((string) $core->settings->get('satu_sehat.auto_backfill_at'));
if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $backfillAt)) {
    $backfillAt = '01:00';
}
$backfillUntil = trim((string) $core->settings->get('satu_sehat.auto_backfill_until'));
if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $backfillUntil)) {
    $backfillUntil = '05:00';
}
$windowStart = strtotime(date('Y-m-d') . ' ' . $backfillAt);
$windowEnd = strtotime(date('Y-m-d') . ' ' . $backfillUntil);
// Jendela terbalik (selesai <= mulai) tidak didukung: pakai default 01:00-05:00
// supaya backfill tidak diam-diam tidak pernah berjalan.
if ($windowStart === false || $windowEnd === false || $windowEnd <= $windowStart) {
    $backfillAt = '01:00';
    $backfillUntil = '05:00';
    $windowStart = strtotime(date('Y-m-d') . ' 01:00');
    $windowEnd = strtotime(date('Y-m-d') . ' 05:00');
}
$windowSeconds = $windowEnd - $windowStart;
$inWindow = time() >= $windowStart && time() < $windowEnd;

$backfillMode = false;
$backfillDeadline = 0;
$backfillStoppedEarly = false;

// Job rentang hanya jalan di jendela malam. Di luar jendela, tick 5 menit
// tetap menjalankan mode normal supaya kunjungan baru tidak tertunda.
if ($rangeMode && !$rangeManual && !$inWindow) {
    echo "Rentang        : job menunggu jendela {$backfillAt}-{$backfillUntil} ({$rangeFrom} s/d {$rangeTo}, "
        . ($rangeTotalKnown ? $rangeTotal : '?') . " kunjungan, progres {$rangeOffsetStart})\n";
    echo "               : mode normal dilanjutkan untuk tick ini.\n";
    $rangeMode = false;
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

// Tentukan mode backfill setelah lock didapat, supaya penanda harian tidak
// terpakai oleh tick cron yang kalah balapan dengan proses lain.
if (!$rangeMode && $lookbackOverride === null && $backfillLookback > $dailyLookback) {
    $backfillMarker = $lockDir . '/satusehat_auto.backfill.last';
    $today = date('Y-m-d');

    if ($forceBackfill) {
        $backfillMode = true;
        // Run manual tetap dibatasi durasi yang sama dengan jadwal.
        $backfillDeadline = time() + max(3600, $windowSeconds);
    } else {
        $lastBackfill = is_file($backfillMarker) ? trim((string) @file_get_contents($backfillMarker)) : '';
        // Hanya jalan di dalam jendela (default 01:00-05:00), tidak mengejar siang hari.
        if ($inWindow && $lastBackfill !== $today) {
            $backfillMode = true;
            $backfillDeadline = $windowEnd;
        }
    }
    if ($backfillMode) {
        $lookback = $backfillLookback;
        // --max pada cron 5 menit (mis. --max=20) TIDAK boleh mengecilkan backfill.
        // Angka --max hanya dihormati bila user memakai flag --backfill eksplisit.
        if (!$maxOverride || !$forceBackfill) {
            $max = $backfillMax;
        }
        if (!$triggerOverride || !$forceBackfill) {
            $trigger = 'backfill';
        }
        if (!$dryRun) {
            @file_put_contents($backfillMarker, $today);
        }
    }
}

// Mode rentang bulan: menang atas backfill harian, punya offset sendiri.
if ($rangeMode) {
    if (!$maxOverride || !$rangeManual) {
        $max = $backfillMax;
    }
    if (!$triggerOverride || !$rangeManual) {
        $trigger = 'range';
    }
    $backfillDeadline = $rangeManual ? (time() + max(3600, $windowSeconds)) : $windowEnd;

    if (!$rangeManual && !$dryRun && is_array($rangeJob)) {
        $rangeJob['status'] = 'running';
        if (empty($rangeJob['started_at'])) {
            $rangeJob['started_at'] = date('Y-m-d H:i:s');
        }
        $rangeJob['last_run_at'] = date('Y-m-d H:i:s');
        \Plugins\Satu_Sehat\Admin::writeAutoSendRangeJob($rangeJob);
    }
}

if ($rangeMode) {
    echo "Rentang        : {$rangeFrom} s/d {$rangeTo} ({$rangeDays} hari, max {$max})\n";
    echo "Progres        : {$rangeOffsetStart}" . ($rangeTotalKnown ? " / {$rangeTotal}" : '') . " kunjungan\n";
} else {
    echo "Backfill       : " . ($backfillMode
        ? "aktif (lookback {$lookback} hari, max {$max}, jendela {$backfillAt}-{$backfillUntil})"
        : ($lookbackOverride !== null
            ? "nonaktif (override --lookback={$lookbackOverride})"
            : "standby (jendela {$backfillAt}-{$backfillUntil})")) . "\n";
}

$logLookback = $rangeMode ? $rangeDays : $lookback;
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
        $logStmt->execute([$now, $dryRun ? 'dry-run' : 'run', $trigger, $logLookback, $max]);
        $logId = (int) $logPdo->lastInsertId();
    } catch (\Throwable $e) {
        $logId = 0;
    }

    $cutoff = date('Y-m-d', strtotime('-' . ($lookback - 1) . ' days'));

    // Offset bergilir agar kunjungan baru tidak terhalang limit ketika jumlah
    // kandidat dalam lookback lebih banyak dari --max.
    // Query kandidat terpusat di Admin::getAutoSendCandidates() (exclude Batal & auto-wrap offset).
    $offset = 0;
    if ($rangeMode) {
        // Offset job rentang disimpan di file JSON job (stabil, tidak bergilir).
        $rows = $admin->getAutoSendCandidates($rangeDays, $max, $offset, null, $rangeFrom, $rangeTo, $rangeOffsetStart);
    } else {
        // Offset backfill dipisah agar tidak menggeser rotasi normal 7 hari,
        // dan sebaliknya. Override manual juga memakai offset sendiri.
        $useBackfillOffset = $backfillMode || $lookbackOverride !== null;
        $offsetFile = $lockDir . ($useBackfillOffset ? '/satusehat_auto.backfill.offset' : '/satusehat_auto.offset');
        $rows = $admin->getAutoSendCandidates($lookback, $max, $offset, $offsetFile);
        echo "Lookback       : {$lookback} hari (sejak {$cutoff})\n";
    }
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
        // Job rentang bisa dibatalkan dari halaman monitoring kapan saja.
        if ($rangeMode && !$rangeManual && !$dryRun) {
            $rangeCheck = \Plugins\Satu_Sehat\Admin::readAutoSendRangeJob();
            if (!\Plugins\Satu_Sehat\Admin::autoSendRangeJobActive($rangeCheck) || !empty($rangeCheck['cancel_requested'])) {
                $rangeCancelled = true;
                echo "    ! STOP rentang: dibatalkan dari halaman monitoring.\n";
                break;
            }
        }

        // Batas jam: berhenti sebelum mulai kunjungan baru, supaya tidak ada
        // kunjungan yang setengah jalan lalu terlewat oleh offset.
        if (($backfillMode || $rangeMode) && $backfillDeadline > 0 && time() >= $backfillDeadline) {
            $backfillStoppedEarly = true;
            if ($rangeMode && $rangeManual) {
                echo "    ! STOP rentang: batas durasi manual tercapai. Sisa kunjungan tidak dilanjutkan (mode manual).\n";
            } elseif ($rangeMode) {
                echo "    ! STOP rentang: batas jam {$backfillUntil} tercapai. Sisa kunjungan dilanjutkan malam berikutnya.\n";
            } else {
                echo "    ! STOP backfill: batas jam {$backfillUntil} tercapai. Sisa kunjungan dilanjutkan besok.\n";
            }
            break;
        }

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
        if ($rangeMode) {
            $rangeCompleted = (!$backfillStoppedEarly && !$rangeCancelled && count($rows) < $max);
            $consumed = $rangeOffsetStart + $scannedCount;
            if (!$rangeManual && is_array($rangeJob)) {
                $rangeJob['last_run_at'] = date('Y-m-d H:i:s');
                if ($rangeCancelled) {
                    $rangeJob['status'] = 'cancelled';
                    $rangeJob['finished_at'] = date('Y-m-d H:i:s');
                    $rangeJob['offset'] = 0;
                    $rangeJob['processed'] = $consumed;
                } elseif ($rangeCompleted) {
                    $rangeJob['status'] = 'done';
                    $rangeJob['finished_at'] = date('Y-m-d H:i:s');
                    $rangeJob['offset'] = 0;
                    $rangeJob['processed'] = $rangeTotalKnown ? $rangeTotal : $consumed;
                } else {
                    $rangeJob['status'] = 'running';
                    $rangeJob['offset'] = $consumed;
                    $rangeJob['processed'] = $consumed;
                }
                \Plugins\Satu_Sehat\Admin::writeAutoSendRangeJob($rangeJob);
            }
            echo "Progres rentang: {$consumed}" . ($rangeTotalKnown ? " / {$rangeTotal}" : '')
                . ($rangeCompleted ? ' (selesai)' : '') . "\n";
        } else {
            if ($backfillStoppedEarly) {
                // Lanjutkan dari kunjungan yang belum sempat diproses.
                $nextOffset = $offset + $scannedCount;
            } elseif (count($rows) < $max) {
                $nextOffset = 0;
            } else {
                $nextOffset = $offset + count($rows);
            }
            @file_put_contents($offsetFile, (string) $nextOffset);
            if ($nextOffset > 0) {
                echo "Offset berikutnya: {$nextOffset}\n";
            }
        }
    }

    echo "\n--------------------------------------------------------------------\n";
    echo "  Laporan Akhir (" . date('Y-m-d H:i:s') . ")\n";
    echo "  Kunjungan belum closing : {$notClosed}\n";
    echo "  Kunjungan diproses      : {$totalVisits}\n";
    if ($rangeMode) {
        echo "  Rentang                 : {$rangeFrom} s/d {$rangeTo}\n";
    }
    if ($backfillStoppedEarly) {
        if ($rangeMode && $rangeManual) {
            echo "  Rentang berhenti        : batas durasi manual (tidak dilanjutkan)\n";
        } else {
            echo "  " . ($rangeMode ? 'Rentang berhenti        ' : 'Backfill berhenti       ')
                . ": batas jam {$backfillUntil} (lanjut " . ($rangeMode ? 'malam berikutnya' : 'besok') . ")\n";
        }
    }
    if ($rangeCancelled) {
        echo "  Rentang dibatalkan      : dari halaman monitoring\n";
    }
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
        if ($rangeMode) {
            $logSummary .= ", rentang {$rangeFrom} s/d {$rangeTo}";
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
