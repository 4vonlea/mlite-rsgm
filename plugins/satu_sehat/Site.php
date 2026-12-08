<?php

namespace Plugins\Satu_Sehat;

use Systems\SiteModule;

class Site extends SiteModule
{
    public function routes()
    {
        $this->route('satu-sehat/encounter/(:any)', 'forwardEncounter');
        $this->route('satu-sehat/condition/(:any)', 'forwardCondition');
        $this->route('satu-sehat/observation/(:any)/(:any)', 'forwardObservation');
        $this->route('satu-sehat/procedure/(:any)', 'forwardProcedure');
        $this->route('satu-sehat/odontogram/(:any)', 'forwardOdontogram');
        $this->route('satu-sehat/ohis/(:any)', 'forwardOhis');
        $this->route('satu-sehat/diet-gizi/(:any)', 'forwardDietGizi');
        $this->route('satu-sehat/composition/(:any)', 'forwardComposition');
        $this->route('satu-sehat/vaksin/(:any)', 'forwardVaksin');
        $this->route('satu-sehat/care-plan/(:any)', 'forwardCarePlan');
        $this->route('satu-sehat/allergy/(:any)', 'forwardAllergy');
        $this->route('satu-sehat/questionnaire/(:any)', 'forwardQuestionnaire');
        $this->route('satu-sehat/clinical-impression/(:any)', 'forwardClinicalImpression');
        $this->route('satu-sehat/medication/(:any)/(:any)', 'forwardMedication');
        $this->route('satu-sehat/medication/(:any)', 'forwardMedication');
        $this->route('satu-sehat/laboratory/(:any)/(:any)', 'forwardLaboratory');
        $this->route('satu-sehat/laboratory/(:any)', 'forwardLaboratory');
        $this->route('satu-sehat/radiology/(:any)/(:any)', 'forwardRadiology');
        $this->route('satu-sehat/radiology/(:any)', 'forwardRadiology');
        $this->route('satu-sehat/update-encounter/(:any)', 'forwardUpdateEncounter');
        $this->route('satu-sehat/update-encounter', 'forwardUpdateEncounter');
        $this->route('satu-sehat/cron-sync', 'cronSync');
        $this->route('satu-sehat/forward-norawat/(:any)', 'forwardByNoRawat');
        $this->route('satu-sehat/forward-norawat', 'forwardByNoRawat');
        $this->route('satu-sehat/forward-tanggal/(:any)', 'forwardByDate');
        $this->route('satu-sehat/forward-tanggal', 'forwardByDate');
    }

    public function forwardEncounter($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getEncounter($no_rawat, false);
    }

    public function forwardUpdateEncounter($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getUpdateEncounter($no_rawat, false);
    }

    /**
     * Endpoint Cron Auto-Sync Server-Side untuk mengejar target 100% SATUSEHAT (SE RS.01.04/D/8399/2026).
     * Dapat dipanggil oleh penjadwal cron server: /satu-sehat/cron-sync?days=2&limit=25&key=<secretkey_atau_clientid>
     */
    public function cronSync()
    {
        header('Content-Type: application/json; charset=utf-8');
        $expectedKey = trim((string) $this->settings->get('satu_sehat.clientid'));
        $providedKey = trim((string) ($_GET['key'] ?? ($_POST['key'] ?? '')));
        $isLoggedAdmin = !empty($_SESSION['mlite_user']);
        if (!$isLoggedAdmin && $expectedKey !== '' && !hash_equals($expectedKey, $providedKey)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized cron key.']);
            exit();
        }

        @set_time_limit(300);
        $days = max(1, min(14, (int) ($_GET['days'] ?? 2)));
        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 15)));
        $cliScript = BASE_DIR . '/cli/satusehat_autosync.php';
        $phpBin = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'php';
        if (DIRECTORY_SEPARATOR === '\\' && file_exists('C:/xampp/php/php.exe')) {
            $phpBin = 'C:/xampp/php/php.exe';
        }

        if (file_exists($cliScript) && function_exists('proc_open')) {
            $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($cliScript)
                . ' --days=' . $days . ' --limit=' . $limit . ' --json=1';
            $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = @proc_open($cmd, $spec, $pipes, BASE_DIR);
            if (is_resource($proc)) {
                fclose($pipes[0]);
                $stdout = stream_get_contents($pipes[1]);
                $stderr = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
                $decoded = json_decode((string) $stdout, true);
                if (is_array($decoded)) {
                    echo json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit();
                }
                echo json_encode([
                    'status' => 'warning',
                    'raw_output' => trim((string) $stdout),
                    'stderr' => trim((string) $stderr)
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit();
            }
        }

        // Fallback evaluasi langsung bila proc_open dinonaktifkan di hosting
        $pdo = $this->db()->pdo();
        $tglAwal = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $tglAkhir = date('Y-m-d');
        $st = $pdo->prepare("SELECT no_rawat FROM reg_periksa WHERE tgl_registrasi BETWEEN ? AND ? AND stts != 'Batal' ORDER BY tgl_registrasi DESC LIMIT 200");
        $st->execute([$tglAwal, $tglAkhir]);
        $noRawats = $st->fetchAll(\PDO::FETCH_COLUMN);
        $igdCode = (string) ($this->settings->get('settings.igd') ?: 'UGD');
        $evals = \Systems\Lib\SatusehatKlaimService::evaluateBatchReadiness($pdo, $noRawats, $igdCode);
        $pending = [];
        foreach ($evals as $nr => $ev) {
            if (!$ev['is_ready_klaim'] && $ev['can_auto_sync'] && !empty($ev['sync_steps'])) {
                $pending[] = $nr;
            }
        }
        echo json_encode([
            'status' => 'info',
            'message' => 'proc_open nonaktif; gunakan cron CLI: php cli/satusehat_autosync.php',
            'pending_syncable_count' => count($pending),
            'sample_no_rawat' => array_slice($pending, 0, $limit)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    }

    public function forwardCondition($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getCondition($no_rawat, false);
    }

    public function forwardObservation($no_rawat = null, $ttv = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($ttv === null && isset($_GET['ttv'])) {
            $ttv = $_GET['ttv'];
        }

        // Manual fix for router issue consuming slashes
        if ($ttv === null && strpos($no_rawat, '/') !== false) {
             $parts = explode('/', $no_rawat);
             $last = end($parts);
             if (in_array($last, ["tensi", "nadi", "respirasi", "suhu", "spo2", "gcs", "kesadaran", "berat", "tinggi", "perut"])) {
                 $ttv = $last;
                 array_pop($parts);
                 $no_rawat = implode('/', $parts);
             }
        }

        if ($no_rawat === null || $ttv === null) {
            echo json_encode(['error' => 'parameter kosong', 'no_rawat' => htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'ttv' => htmlspecialchars($ttv, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getObservation($no_rawat, $ttv, false);
    }

    public function forwardProcedure($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getProcedure($no_rawat, false);
    }

    public function forwardOdontogram($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getOdontogram($no_rawat, false);
    }

    public function forwardOhis($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getOhis($no_rawat, false);
    }

    public function forwardDietGizi($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getDietGizi($no_rawat, false);
    }

    public function forwardComposition($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getCompositionResume($no_rawat, false);
    }

    public function forwardVaksin($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getVaksin($no_rawat, false);
    }

    public function forwardClinicalImpression($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getClinicalImpression($no_rawat, false);
    }

    public function forwardMedication($no_rawat = null, $tipe = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($tipe === null && isset($_GET['tipe'])) {
            $tipe = $_GET['tipe'];
        }

        // Manual fix for router issue consuming slashes
        if ($tipe === null && strpos($no_rawat, '/') !== false) {
             $parts = explode('/', $no_rawat);
             $last = end($parts);
             if (in_array($last, ['request', 'dispense', 'statement'])) {
                 $tipe = $last;
                 array_pop($parts);
                 $no_rawat = implode('/', $parts);
             }
        }

        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        if ($tipe === null) {
            $tipe = 'request';
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getMedication((string)$no_rawat, (string)$tipe, false);
    }

    public function forwardCarePlan($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getCarePlan($no_rawat, false);
    }

    public function forwardAllergy($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getAllergy($no_rawat, false);
    }    

    public function forwardQuestionnaire($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getQuestionnaire($no_rawat, false);
    }    

    public function forwardLaboratory($no_rawat = null, $tipe = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($tipe === null && isset($_GET['tipe'])) {
            $tipe = $_GET['tipe'];
        }

        // Manual fix for router issue consuming slashes
        if ($tipe === null && strpos($no_rawat, '/') !== false) {
             $parts = explode('/', $no_rawat);
             $last = end($parts);
             if (in_array($last, ['request', 'specimen', 'observation', 'diagnostic'])) {
                 $tipe = $last;
                 array_pop($parts);
                 $no_rawat = implode('/', $parts);
             }
        }

        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        if ($tipe === null) {
            $tipe = 'request';
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getLaboratory((string)$no_rawat, (string)$tipe, false);
    }

    public function forwardRadiology($no_rawat = null, $tipe = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($tipe === null && isset($_GET['tipe'])) {
            $tipe = $_GET['tipe'];
        }
        
        // Manual fix for router issue consuming slashes
        if ($tipe === null && strpos($no_rawat, '/') !== false) {
             $parts = explode('/', $no_rawat);
             $last = end($parts);
             if (in_array($last, ['request', 'specimen', 'observation', 'diagnostic', 'image'])) {
                 $tipe = $last;
                 array_pop($parts);
                 $no_rawat = implode('/', $parts);
             }
        }

        if ($no_rawat === null) {
            echo json_encode(['error' => 'no_rawat kosong']);
            exit();
        }
        if ($tipe === null) {
            $tipe = 'request';
        }
        $admin = new \Plugins\Satu_Sehat\Admin($this->core);
        $admin->init();
        return $admin->getRadiology((string)$no_rawat, (string)$tipe, false);
    }

    public function forwardByDate($tanggal = null)
    {
        @set_time_limit(300);

        if ($tanggal === null && isset($_GET['tanggal'])) {
            $tanggal = $_GET['tanggal'];
        }
        if ($tanggal === null) {
            $tanggal = date('Y-m-d');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        $rows = $this->db('reg_periksa')
            ->select('no_rawat')
            ->where('reg_periksa.tgl_registrasi', $tanggal)
            ->where('stts', '!=', 'Batal')
            ->toArray();
        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'display' => htmlspecialchars($r['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'url' => str_replace('/', '', htmlspecialchars($r['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
            ];
        }   
        $encBase = '/satu-sehat/encounter/';
        $compBase = '/satu-sehat/composition/';
        $condBase = '/satu-sehat/condition/';
        $obsBase = '/satu-sehat/observation/';
        $procBase = '/satu-sehat/procedure/';
        $impBase = '/satu-sehat/clinical-impression/';
        $vaxBase = '/satu-sehat/vaksin/';
        $dietBase = '/satu-sehat/diet-gizi/';
        $careBase = '/satu-sehat/care-plan/';
        $allergyBase = '/satu-sehat/allergy/';
        $questionnaireBase = '/satu-sehat/questionnaire/';
        $medBase = '/satu-sehat/medication/';
        $labBase = '/satu-sehat/laboratory/';
        $radBase = '/satu-sehat/radiology/';
        $odBase = '/satu-sehat/odontogram/';
        $ohisBase = '/satu-sehat/ohis/';

        echo '<!doctype html>
        <html>
        <head>
        <meta charset="utf-8">
        <title>Forward Satu Sehat</title>
        <style>
            body { font-family: system-ui, Arial, sans-serif; }
            .item { border:1px solid #ddd; padding:8px; margin:8px 0; }
            .label { font-weight:bold; }
            pre { white-space:pre-wrap; word-wrap:break-word; background:#f7f7f7; padding:8px; border-radius:4px; }
            .summary { margin-top:16px; border-top:2px solid #ccc; padding-top:12px; }
        </style>
        </head>

        <body>

        <form method="get" action="/satu-sehat/forward-tanggal" style="margin-bottom:12px"><label>Tanggal : </label> <input type="date" name="tanggal" value="' . htmlspecialchars($tanggal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" /> <button type="submit">Proses</button></form>
        <h3>Proses tanggal ' . htmlspecialchars($tanggal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h3>

        <div id="log"></div>

        <div class="summary">
            <div class="label">Ringkasan JSON</div>
            <pre id="summary"></pre>
        </div>

        <script>
        const list = ' . json_encode($list) . ';
        const ttv = ["tensi", "nadi", "respirasi", "suhu", "spo2", "gcs", "kesadaran", "berat", "tinggi", "perut"];

        async function call(url) {
            try {
                const r = await fetch(url);
                return await r.text();
            } catch (e) {
                return String(e);
            }
        }

        function toJsonOrString(text) {
            try {
                return JSON.parse(text);
            } catch (e) {
                try {
                    return JSON.parse(text.replace(/`/g, ""));
                } catch (e2) {
                    return text;
                }
            }
        }

        const log = document.getElementById("log");
        const summary = document.getElementById("summary");

        const LIMIT = 5;

        function pool(items, worker, limit) {
            return new Promise((resolve) => {
                let i = 0;
                let active = 0;
                const results = [];
                function next() {
                    while (active < limit && i < items.length) {
                        const idx = i++;
                        active++;
                        worker(items[idx])
                            .then((res) => { results[idx] = res; })
                            .catch((err) => { results[idx] = err; })
                            .finally(() => {
                                active--;
                                if (i >= items.length && active === 0) {
                                    resolve(results);
                                } else {
                                    next();
                                }
                            });
                    }
                    if (i >= items.length && active === 0) {
                        resolve(results);
                    }
                }
                next();
            });
        }

        async function run() {
            const results = await pool(list, processVisit, LIMIT);
            summary.textContent = JSON.stringify(results, null, 2);
        }

        async function processVisit(item) {
                const nrDisp = item.display;
                const nrUrl = item.url;

                const container = document.createElement("div");
                container.className = "item";
                container.innerHTML = `<div class="label">No Rawat: ${nrDisp}</div>`;
                log.appendChild(container);

                // Encounter
                const encTxt = await call("' . $encBase . '" + nrUrl);
                const enc = toJsonOrString(encTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Encounter:<pre>" + (typeof enc === "string" ? enc : JSON.stringify(enc, null, 2)) + "</pre></div>"
                );

                // Composition Resume Medis
                const compTxt = await call("' . $compBase . '" + nrUrl);
                const comp = toJsonOrString(compTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Composition Resume:<pre>" + (typeof comp === "string" ? comp : JSON.stringify(comp, null, 2)) + "</pre></div>"
                );

                // Condition
                const condTxt = await call("' . $condBase . '" + nrUrl);
                const cond = toJsonOrString(condTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Condition:<pre>" + (typeof cond === "string" ? cond : JSON.stringify(cond, null, 2)) + "</pre></div>"
                );

                // Observations
                const obsRes = {};
                for (const t of ttv) {
                    const obsTxt = await call("' . $obsBase . '" + nrUrl + "/" + t);
                    const obs = toJsonOrString(obsTxt);
                    obsRes[t] = obs;

                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Observation (" + t + "):<pre>" +
                            (typeof obs === "string" ? obs : JSON.stringify(obs, null, 2)) +
                        "</pre></div>"
                    );
                }

                // Procedure
                const procTxt = await call("' . $procBase . '" + nrUrl);
                const proc = toJsonOrString(procTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Procedure:<pre>" + (typeof proc === "string" ? proc : JSON.stringify(proc, null, 2)) + "</pre></div>"
                );

                // Clinical Impression
                const impTxt = await call("' . $impBase . '" + nrUrl);
                const imp = toJsonOrString(impTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Clinical Impression:<pre>" + (typeof imp === "string" ? imp : JSON.stringify(imp, null, 2)) + "</pre></div>"
                );

                // Vaksin
                const vaxTxt = await call("' . $vaxBase . '" + nrUrl);
                const vax = toJsonOrString(vaxTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Vaksin:<pre>" + (typeof vax === "string" ? vax : JSON.stringify(vax, null, 2)) + "</pre></div>"
                );

                // Rekomendasi Diet
                const dietTxt = await call("' . $dietBase . '" + nrUrl);
                const diet = toJsonOrString(dietTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Rekomendasi Diet:<pre>" + (typeof diet === "string" ? diet : JSON.stringify(diet, null, 2)) + "</pre></div>"
                );

                // Care Plan
                const careTxt = await call("' . $careBase . '" + nrUrl);
                const care = toJsonOrString(careTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Care Plan:<pre>" + (typeof care === "string" ? care : JSON.stringify(care, null, 2)) + "</pre></div>"
                );

                // Allergy
                const allergyTxt = await call("' . $allergyBase . '" + nrUrl);
                const allergy = toJsonOrString(allergyTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Allergy:<pre>" + (typeof allergy === "string" ? allergy : JSON.stringify(allergy, null, 2)) + "</pre></div>"
                );


                // Questionnaire
                const questionnaireTxt = await call("' . $questionnaireBase . '" + nrUrl);
                const questionnaire = toJsonOrString(questionnaireTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Questionnaire:<pre>" + (typeof questionnaire === "string" ? questionnaire : JSON.stringify(questionnaire, null, 2)) + "</pre></div>"
                );
                
                // Medication (request/dispense/statement)
                const medTypes = ["request", "dispense", "statement"];
                const medRes = {};
                for (const mt of medTypes) {
                    const mtTxt = await call("' . $medBase . '" + nrUrl + "/" + mt);
                    const mtJson = toJsonOrString(mtTxt);
                    medRes[mt] = mtJson;
                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Medication (" + mt + "):<pre>" + (typeof mtJson === "string" ? mtJson : JSON.stringify(mtJson, null, 2)) + "</pre></div>"
                    );
                }

                // Laboratory (request/specimen/result)
                const labTypes = ["request", "specimen", "observation", "diagnostic"];
                const labRes = {};
                for (const lt of labTypes) {
                    const ltTxt = await call("' . $labBase . '" + nrUrl + "/" + lt);
                    const ltJson = toJsonOrString(ltTxt);
                    labRes[lt] = ltJson;
                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Laboratory (" + lt + "):<pre>" + (typeof ltJson === "string" ? ltJson : JSON.stringify(ltJson, null, 2)) + "</pre></div>"
                    );
                }

                // Radiology (request/specimen/observation/image/diagnostic) — urutan resmi SATUSEHAT
                const radTypes = ["request", "specimen", "observation", "image", "diagnostic"];
                const radRes = {};
                for (const rt of radTypes) {
                    const rtTxt = await call("' . $radBase . '" + nrUrl + "/" + rt);
                    const rtJson = toJsonOrString(rtTxt);
                    radRes[rt] = rtJson;
                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Radiology (" + rt + "):<pre>" + (typeof rtJson === "string" ? rtJson : JSON.stringify(rtJson, null, 2)) + "</pre></div>"
                    );
                }

                // Odontogram
                const odTxt = await call("' . $odBase . '" + nrUrl);
                const od = toJsonOrString(odTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Odontogram:<pre>" + (typeof od === "string" ? od : JSON.stringify(od, null, 2)) + "</pre></div>"
                );

                // OHIS
                const ohisTxt = await call("' . $ohisBase . '" + nrUrl);
                const ohis = toJsonOrString(ohisTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>OHIS:<pre>" + (typeof ohis === "string" ? ohis : JSON.stringify(ohis, null, 2)) + "</pre></div>"
                );
                    
                return {
                    no_rawat: nrDisp,
                    encounter: enc,
                    composition_resume: comp,
                    condition: cond,
                    observation: obsRes,
                    procedure: proc,
                    clinical_impression: imp,
                    vaksin: vax,
                    diet_gizi: diet,
                    care_plan: care,
                    allergy: allergy,
                    questionnaire: questionnaire,
                    medication: medRes,
                    laboratory: labRes,
                    radiology: radRes,
                    odontogram: od,
                    ohis: ohis
                };

            }

        run();
        </script>

        </body>
        </html>';

        echo '</body></html>';
        exit();
    }



    public function forwardByNoRawat($no_rawat = null)
    {
        if ($no_rawat === null && isset($_GET['no_rawat'])) {
            $no_rawat = $_GET['no_rawat'];
        }
        if ($no_rawat === null) {
            $no_rawat = '';
        }
        $list = [];
        if ($no_rawat !== '') {
            $list[] = [
                'display' => htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'url' => str_replace('/', '', htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
            ];
        }

        $encBase = '/satu-sehat/encounter/';
        $compBase = '/satu-sehat/composition/';
        $condBase = '/satu-sehat/condition/';
        $obsBase = '/satu-sehat/observation/';
        $procBase = '/satu-sehat/procedure/';
        $impBase = '/satu-sehat/clinical-impression/';
        $vaxBase = '/satu-sehat/vaksin/';
        $dietBase = '/satu-sehat/diet-gizi/';
        $careBase = '/satu-sehat/care-plan/';
        $allergyBase = '/satu-sehat/allergy/';
        $questionnaireBase = '/satu-sehat/questionnaire/';
        $medBase = '/satu-sehat/medication/';
        $labBase = '/satu-sehat/laboratory/';
        $radBase = '/satu-sehat/radiology/';
        $odBase = '/satu-sehat/odontogram/';
        $ohisBase = '/satu-sehat/ohis/';

        echo '<!doctype html>
        <html>
        <head>
        <meta charset="utf-8">
        <title>Forward Satu Sehat</title>
        <style>
            body { font-family: system-ui, Arial, sans-serif; }
            .item { border:1px solid #ddd; padding:8px; margin:8px 0; }
            .label { font-weight:bold; }
            pre { white-space:pre-wrap; word-wrap:break-word; background:#f7f7f7; padding:8px; border-radius:4px; }
            .summary { margin-top:16px; border-top:2px solid #ccc; padding-top:12px; }
        </style>
        </head>

        <body>

        <h3>Proses no_rawat ' . htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h3>

        <div id="log"></div>

        <div class="summary">
            <div class="label">Ringkasan JSON</div>
            <pre id="summary"></pre>
        </div>

        <script>
        const list = ' . json_encode($list) . ';
        const ttv = ["tensi", "nadi", "respirasi", "suhu", "spo2", "gcs", "kesadaran", "berat", "tinggi", "perut"];

        async function call(url) {
            try {
                const r = await fetch(url);
                return await r.text();
            } catch (e) {
                return String(e);
            }
        }

        function toJsonOrString(text) {
            try {
                return JSON.parse(text);
            } catch (e) {
                try {
                    return JSON.parse(text.replace(/`/g, ""));
                } catch (e2) {
                    return text;
                }
            }
        }

        const log = document.getElementById("log");
        const summary = document.getElementById("summary");

        const LIMIT = 5;

        function pool(items, worker, limit) {
            return new Promise((resolve) => {
                let i = 0;
                let active = 0;
                const results = [];
                function next() {
                    while (active < limit && i < items.length) {
                        const idx = i++;
                        active++;
                        worker(items[idx])
                            .then((res) => { results[idx] = res; })
                            .catch((err) => { results[idx] = err; })
                            .finally(() => {
                                active--;
                                if (i >= items.length && active === 0) {
                                    resolve(results);
                                } else {
                                    next();
                                }
                            });
                    }
                    if (i >= items.length && active === 0) {
                        resolve(results);
                    }
                }
                next();
            });
        }

        async function run() {
            const results = await pool(list, processVisit, LIMIT);
            summary.textContent = JSON.stringify(results, null, 2);
        }

        async function processVisit(item) {
                const nrDisp = item.display;
                const nrUrl = item.url;

                const container = document.createElement("div");
                container.className = "item";
                container.innerHTML = `<div class="label">No Rawat: ${nrDisp}</div>`;
                log.appendChild(container);

                // Encounter
                const encTxt = await call("' . $encBase . '" + nrUrl);
                const enc = toJsonOrString(encTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Encounter:<pre>" + (typeof enc === "string" ? enc : JSON.stringify(enc, null, 2)) + "</pre></div>"
                );

                // Composition Resume Medis
                const compTxt = await call("' . $compBase . '" + nrUrl);
                const comp = toJsonOrString(compTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Composition Resume:<pre>" + (typeof comp === "string" ? comp : JSON.stringify(comp, null, 2)) + "</pre></div>"
                );

                // Condition
                const condTxt = await call("' . $condBase . '" + nrUrl);
                const cond = toJsonOrString(condTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Condition:<pre>" + (typeof cond === "string" ? cond : JSON.stringify(cond, null, 2)) + "</pre></div>"
                );

                // Observations
                const obsRes = {};
                for (const t of ttv) {
                    const obsTxt = await call("' . $obsBase . '" + nrUrl + "/" + t);
                    const obs = toJsonOrString(obsTxt);
                    obsRes[t] = obs;

                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Observation (" + t + "):<pre>" +
                            (typeof obs === "string" ? obs : JSON.stringify(obs, null, 2)) +
                        "</pre></div>"
                    );
                }

                // Procedure
                const procTxt = await call("' . $procBase . '" + nrUrl);
                const proc = toJsonOrString(procTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Procedure:<pre>" + (typeof proc === "string" ? proc : JSON.stringify(proc, null, 2)) + "</pre></div>"
                );

                // Clinical Impression
                const impTxt = await call("' . $impBase . '" + nrUrl);
                const imp = toJsonOrString(impTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Clinical Impression:<pre>" + (typeof imp === "string" ? imp : JSON.stringify(imp, null, 2)) + "</pre></div>"
                );

                // Vaksin
                const vaxTxt = await call("' . $vaxBase . '" + nrUrl);
                const vax = toJsonOrString(vaxTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Vaksin:<pre>" + (typeof vax === "string" ? vax : JSON.stringify(vax, null, 2)) + "</pre></div>"
                );

                // Rekomendasi Diet
                const dietTxt = await call("' . $dietBase . '" + nrUrl);
                const diet = toJsonOrString(dietTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Rekomendasi Diet:<pre>" + (typeof diet === "string" ? diet : JSON.stringify(diet, null, 2)) + "</pre></div>"
                );

                // Care Plan
                const careTxt = await call("' . $careBase . '" + nrUrl);
                const care = toJsonOrString(careTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Care Plan:<pre>" + (typeof care === "string" ? care : JSON.stringify(care, null, 2)) + "</pre></div>"
                );

                // Allergy
                const allergyTxt = await call("' . $allergyBase . '" + nrUrl);
                const allergy = toJsonOrString(allergyTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Allergy:<pre>" + (typeof allergy === "string" ? allergy : JSON.stringify(allergy, null, 2)) + "</pre></div>"
                );

                // Questionnaire
                const questionnaireTxt = await call("' . $questionnaireBase . '" + nrUrl);
                const questionnaire = toJsonOrString(questionnaireTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Questionnaire:<pre>" + (typeof questionnaire === "string" ? questionnaire : JSON.stringify(questionnaire, null, 2)) + "</pre></div>"
                );

                // Medication (request/dispense/statement)
                const medTypes = ["request", "dispense", "statement"];
                const medRes = {};
                for (const mt of medTypes) {
                    const mtTxt = await call("' . $medBase . '" + nrUrl + "/" + mt);
                    const mtJson = toJsonOrString(mtTxt);
                    medRes[mt] = mtJson;
                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Medication (" + mt + "):<pre>" + (typeof mtJson === "string" ? mtJson : JSON.stringify(mtJson, null, 2)) + "</pre></div>"
                    );
                }

                // Laboratory (request/specimen/result)
                const labTypes = ["request", "specimen", "observation", "diagnostic"];
                const labRes = {};
                for (const lt of labTypes) {
                    const ltTxt = await call("' . $labBase . '" + nrUrl + "/" + lt);
                    const ltJson = toJsonOrString(ltTxt);
                    labRes[lt] = ltJson;
                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Laboratory (" + lt + "):<pre>" + (typeof ltJson === "string" ? ltJson : JSON.stringify(ltJson, null, 2)) + "</pre></div>"
                    );
                }

                // Radiology (request/result)
                const radTypes = ["request", "specimen", "observation", "image", "diagnostic"];
                const radRes = {};
                for (const rt of radTypes) {
                    const rtTxt = await call("' . $radBase . '" + nrUrl + "/" + rt);
                    const rtJson = toJsonOrString(rtTxt);
                    radRes[rt] = rtJson;
                    container.insertAdjacentHTML(
                        "beforeend",
                        "<div>Radiology (" + rt + "):<pre>" + (typeof rtJson === "string" ? rtJson : JSON.stringify(rtJson, null, 2)) + "</pre></div>"
                    );
                }

                // Odontogram
                const odTxt = await call("' . $odBase . '" + nrUrl);
                const od = toJsonOrString(odTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>Odontogram:<pre>" + (typeof od === "string" ? od : JSON.stringify(od, null, 2)) + "</pre></div>"
                );

                // OHIS
                const ohisTxt = await call("' . $ohisBase . '" + nrUrl);
                const ohis = toJsonOrString(ohisTxt);
                container.insertAdjacentHTML(
                    "beforeend",
                    "<div>OHIS:<pre>" + (typeof ohis === "string" ? ohis : JSON.stringify(ohis, null, 2)) + "</pre></div>"
                );
                    
                return {
                    no_rawat: nrDisp,
                    encounter: enc,
                    composition_resume: comp,
                    condition: cond,
                    observation: obsRes,
                    procedure: proc,
                    clinical_impression: imp,
                    vaksin: vax,
                    diet_gizi: diet,
                    care_plan: care,
                    allergy: allergy,
                    questionnaire: questionnaire,
                    medication: medRes,
                    laboratory: labRes,
                    radiology: radRes,
                    odontogram: od,
                    ohis: ohis
                };

            }

        run();
        </script>

        </body>
        </html>';

        echo '</body></html>';
        exit();
    }

}
