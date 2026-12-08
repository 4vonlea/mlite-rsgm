<?php
/**
 * Penjadwal Cron Auto-Sync SATUSEHAT 100% (SE Dirjen Keslan Kemenkes Nomor RS.01.04/D/8399/2026)
 *
 * Cara jalankan manual / Task Scheduler Windows / Crontab Linux (tiap 15-30 menit):
 *   php cli/satusehat_autosync.php --days=2 --limit=25
 *   php cli/satusehat_autosync.php --days=3 --limit=20 --json=1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$days = 2;
$limit = 20;
$jsonMode = false;

foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--days=(\d+)$/', $arg, $m)) {
        $days = max(1, min(31, (int) $m[1]));
    } elseif (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = max(1, min(100, (int) $m[1]));
    } elseif ($arg === '--json=1' || $arg === '--json') {
        $jsonMode = true;
    }
}

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

define('BASE_DIR', dirname(__DIR__));
require_once BASE_DIR . '/config.php';
require_once BASE_DIR . '/systems/lib/Autoloader.php';
if (file_exists(BASE_DIR . '/systems/functions.php')) {
    require_once BASE_DIR . '/systems/functions.php';
}

$core = new class extends \Systems\Main {
};

$pdo = $core->db()->pdo();
$igdCode = (string) ($core->settings->get('settings.igd') ?: 'UGD');
$tglAwal = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
$tglAkhir = date('Y-m-d');

$st = $pdo->prepare("
    SELECT no_rawat
    FROM reg_periksa
    WHERE tgl_registrasi BETWEEN ? AND ?
      AND stts != 'Batal'
    ORDER BY tgl_registrasi DESC, jam_reg DESC
    LIMIT 400
");
$st->execute([$tglAwal, $tglAkhir]);
$allRawats = $st->fetchAll(\PDO::FETCH_COLUMN);

$evalMap = \Systems\Lib\SatusehatKlaimService::evaluateBatchReadiness($pdo, $allRawats, $igdCode);

$queue = [];
foreach ($evalMap as $nr => $ev) {
    if (!$ev['is_ready_klaim'] && $ev['can_auto_sync'] && !empty($ev['sync_steps'])) {
        $queue[] = $ev;
        if (count($queue) >= $limit) {
            break;
        }
    }
}

$phpBin = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'php';
$runnerPath = __DIR__ . DIRECTORY_SEPARATOR . 'satusehat_step_runner.php';

$processed = [];
foreach ($queue as $item) {
    $nr = $item['no_rawat'];
    $stepLogs = [];
    foreach ($item['sync_steps'] as $step) {
        $type = (string) ($step['type'] ?? '');
        $param = (string) ($step['param'] ?? '');
        if ($type === '') {
            continue;
        }
        $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($runnerPath)
            . ' ' . escapeshellarg($type)
            . ' ' . escapeshellarg($nr)
            . ($param !== '' ? ' ' . escapeshellarg($param) : '');

        $outLines = [];
        $exitCode = 0;
        @exec($cmd . ' 2>&1', $outLines, $exitCode);
        $stepLogs[] = [
            'step' => $type . ($param !== '' ? ':' . $param : ''),
            'exit_code' => $exitCode,
        ];
    }

    // Evaluasi ulang setelah seluruh langkah dikirim
    $after = \Systems\Lib\SatusehatKlaimService::evaluateVisitReadiness($pdo, $nr, $igdCode);
    $processed[] = [
        'no_rawat' => $nr,
        'nm_pasien' => $item['nm_pasien'],
        'before_pct' => $item['score_pct'],
        'after_pct' => $after['score_pct'] ?? 0,
        'is_ready_klaim' => !empty($after['is_ready_klaim']),
        'steps_executed' => count($stepLogs),
        'remaining_blockers' => $after['blockers'] ?? [],
    ];
}

$report = [
    'status' => 'success',
    'timestamp' => date('Y-m-d H:i:s'),
    'periode' => [$tglAwal, $tglAkhir],
    'scanned_visits' => count($allRawats),
    'queued_sync' => count($queue),
    'now_100_pct' => count(array_filter($processed, function ($p) {
        return !empty($p['is_ready_klaim']);
    })),
    'results' => $processed,
];

if ($jsonMode) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo "=== SATUSEHAT AUTO-SYNC SE 8399/2026 ({$report['timestamp']}) ===\n";
    echo "Periode        : {$tglAwal} s/d {$tglAkhir}\n";
    echo "Total Dipindai : {$report['scanned_visits']} kunjungan\n";
    echo "Diproses Sync  : {$report['queued_sync']} kunjungan\n";
    echo "Tuntas 100%    : {$report['now_100_pct']} kunjungan\n";
    foreach ($processed as $p) {
        $badge = $p['is_ready_klaim'] ? '100% OK' : ('Sisa ' . count($p['remaining_blockers']) . ' kendala');
        echo " - {$p['no_rawat']} ({$p['nm_pasien']}): {$p['before_pct']}% -> {$p['after_pct']}% [{$badge}]\n";
    }
}
