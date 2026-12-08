<?php
/**
 * Worker CLI untuk mengeksekusi 1 langkah pengiriman resource FHIR SATUSEHAT.
 * Dipanggil sebagai child process oleh cli/satusehat_autosync.php agar pemanggilan exit()
 * pada method legacy Plugins\Satu_Sehat\Admin tidak menghentikan antrean utama.
 *
 * Penggunaan: php cli/satusehat_step_runner.php <step_type> <no_rawat> [param]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$stepType = $argv[1] ?? '';
$noRawat = $argv[2] ?? '';
$param = $argv[3] ?? '';

if ($stepType === '' || $noRawat === '') {
    fwrite(STDERR, "Usage: php cli/satusehat_step_runner.php <step_type> <no_rawat> [param]\n");
    exit(1);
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

$admin = new \Plugins\Satu_Sehat\Admin($core);
$admin->init();

switch ($stepType) {
    case 'encounter':
        $admin->getEncounter($noRawat, false);
        break;
    case 'observation':
        $admin->getObservation($noRawat, $param ?: 'tensi', false);
        break;
    case 'condition':
        $admin->getCondition($noRawat, false);
        break;
    case 'procedure':
        $admin->getProcedure($noRawat, false);
        break;
    case 'medication':
        $admin->getMedication($noRawat, $param ?: 'request', false);
        break;
    case 'laboratory':
        $admin->getLaboratory($noRawat, $param ?: 'request', false);
        break;
    case 'radiology':
        $admin->getRadiology($noRawat, $param ?: 'request', false);
        break;
    case 'composition':
        $admin->getCompositionResume($noRawat, false);
        break;
    case 'update-encounter':
        $admin->getUpdateEncounter($noRawat, false);
        break;
    default:
        echo json_encode(['error' => 'Unknown step: ' . $stepType]);
        exit(1);
}
