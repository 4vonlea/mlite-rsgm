<?php
namespace Systems;

class Admin extends Main
{
    private $assign = [];
    private $registerPage = [];
    public $module = null;

    public function __construct()
    {
        parent::__construct();

        $this->router->set('logout', function () {
            $this->logout();
        });

        $this->router->set('keepalive', function () {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'ok', 'ts' => time()]);
            exit;
        });
    }

    public function drawTheme($file)
    {

        $username = '';
        $access = '';
        $this->assign['username'] = '';

        if(isset_or($_SESSION['mlite_user']) == '') {
          $id = 1;
        } else {
          $id = $_SESSION['mlite_user'];
        }

        if($this->db('mlite_users')->where('id', $id)->oneArray()) {
          $username = $this->getUserInfo('fullname', $id, true);
          $access = $this->getUserInfo('access');
          $this->assign['username']      = !empty($username) ? $username : $this->getUserInfo('username');
        }

        $this->assign['tanggal']       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $this->assign['notify']        = $this->getNotify();
        $this->assign['powered']       = 'Powered by <a href="https://mlite.id/">mLITE</a>';
        $this->assign['path']          = url();
        $this->assign['nama_instansi'] = $this->settings->get('settings.nama_instansi');
        $this->assign['logo'] = $this->settings->get('settings.logo');
        $this->assign['wallpaper'] = $this->settings->get('settings.wallpaper');
        $this->assign['theme_admin'] = $this->settings->get('settings.theme_admin');
        $this->assign['version']       = $this->settings->get('settings.version');
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        $this->assign['update_access'] = ($access == 'all') || in_array('settings', explode(',', $access)) ? true : false;

        $this->assign['header'] = isset_or($this->appends['header'], ['']);
        $this->assign['footer'] = isset_or($this->appends['footer'], ['']);

        $this->assign['pasien_access'] = ($access == 'all') || in_array('pasien', explode(',', $access)) ? true : false;
        $this->assign['module_pasien'] = $this->db('mlite_modules')->where('dir', 'pasien')->oneArray();
        $this->assign['oral_diagnostic_access'] = ($access == 'all') || in_array('oral_diagnostic', explode(',', $access)) ? true : false;
        $this->assign['module_oral_diagnostic'] = $this->db('mlite_modules')->where('dir', 'oral_diagnostic')->oneArray();
        $this->assign['igd_access'] = ($access == 'all') || in_array('igd', explode(',', $access)) ? true : false;
        $this->assign['module_igd'] = $this->db('mlite_modules')->where('dir', 'igd')->oneArray();
        $this->assign['rawat_jalan_access'] = ($access == 'all') || in_array('rawat_jalan', explode(',', $access)) ? true : false;
        $this->assign['module_rawat_jalan'] = $this->db('mlite_modules')->where('dir', 'rawat_jalan')->oneArray();
        $this->assign['rawat_inap_access'] = ($access == 'all') || in_array('rawat_inap', explode(',', $access)) ? true : false;
        $this->assign['module_rawat_inap'] = $this->db('mlite_modules')->where('dir', 'rawat_inap')->oneArray();
        $this->assign['module_apotek_ralan'] = $this->db('mlite_modules')->where('dir', 'apotek_ralan')->oneArray();
        $this->assign['apotek_ralan_access'] = ($access == 'all') || in_array('apotek_ralan', explode(',', $access)) ? true : false;
        $this->assign['module_laboratorium'] = $this->db('mlite_modules')->where('dir', 'laboratorium')->oneArray();
        $this->assign['laboratorium_access'] = ($access == 'all') || in_array('laboratorium', explode(',', $access)) ? true : false;
        $this->assign['module_radiologi'] = $this->db('mlite_modules')->where('dir', 'radiologi')->oneArray();
        $this->assign['radiologi_access'] = ($access == 'all') || in_array('radiologi', explode(',', $access)) ? true : false;
        $this->assign['module_kasir_rawat_jalan'] = $this->db('mlite_modules')->where('dir', 'kasir_rawat_jalan')->oneArray();
        $this->assign['kasir_rawat_jalan_access'] = ($access == 'all') || in_array('kasir_rawat_jalan', explode(',', $access)) ? true : false;

        $this->assign['dokter_igd_access'] = ($access == 'all') || in_array('dokter_igd', explode(',', $access)) ? true : false;
        $this->assign['dokter_ralan_access'] = ($access == 'all') || in_array('dokter_ralan', explode(',', $access)) ? true : false;
        $this->assign['dokter_ranap_access'] = ($access == 'all') || in_array('dokter_ranap', explode(',', $access)) ? true : false;
        $this->assign['cek_anjungan'] = $this->db('mlite_modules')->where('dir', 'anjungan')->oneArray();

        $this->assign['poliklinik'] = '';
        if($this->assign['cek_anjungan']) {
          $this->assign['poliklinik'] = $this->_getPoliklinik($this->settings->get('anjungan.display_poli'));
        }

        $this->assign['presensi'] = $this->db('mlite_modules')->where('dir', 'presensi')->oneArray();

        // Hak Akses Admin & Gabung RM
        $userRole = (string)$this->getUserInfo('role', $id);
        $accessArr = array_values(array_filter(array_map('trim', explode(',', (string)$access))));
        $hasAllAccess = ($access === 'all') || in_array('all', $accessArr, true);

        $this->assign['is_admin'] = $hasAllAccess || ($userRole == 'admin') || ($id == 1);
        $userCaps = array_map('trim', explode(',', (string)$this->getUserInfo('cap', $id)));
        $this->assign['csul_access'] = $this->assign['is_admin'] || in_array('CSUL', $userCaps, true);
        $this->assign['can_merge_rm'] = \Systems\Lib\PasienMergeService::canManageMerge($this);
        $this->assign['rme_categories'] = [];
        $this->assign['locked_user'] = empty($_SESSION['mlite_user']) ? $this->getLockedUserFromCookie() : null;
        $this->assign['idle_timeout_seconds'] = self::IDLE_TIMEOUT_SECONDS;
        $this->assign['user_role'] = $userRole;
        $this->assign['user_role_label'] = ucwords(str_replace('_', ' ', $userRole));

        // Hitung kategori navigasi yang benar-benar memiliki modul bagi user ini
        $navList = is_array($this->assign['nav'] ?? null) ? $this->assign['nav'] : [];
        $navCats = [
            'layanan' => false,
            'farmasi' => false,
            'rekammedik' => false,
            'keuangan' => false,
            'bridging' => false,
            'manajemen' => false,
            'main' => false,
        ];
        foreach ($navList as $navItem) {
            $cat = strtolower(trim((string)($navItem['category'] ?? '')));
            $dir = strtolower(trim((string)($navItem['dir'] ?? '')));
            if ($cat === 'rekammedik' && ($dir === 'update_bmt' || $dir === 'form_rme')) {
                continue;
            }
            if (array_key_exists($cat, $navCats)) {
                $navCats[$cat] = true;
            }
        }

        $hasFormRmeAccess = $hasAllAccess || in_array('form_rme', $accessArr, true) || in_array('update_bmt', $accessArr, true);
        $hasClinicalCare = !empty($this->assign['pasien_access'])
            || !empty($this->assign['rawat_jalan_access'])
            || !empty($this->assign['dokter_ralan_access'])
            || !empty($this->assign['igd_access'])
            || !empty($this->assign['dokter_igd_access'])
            || !empty($this->assign['rawat_inap_access'])
            || !empty($this->assign['dokter_ranap_access'])
            || !empty($this->assign['oral_diagnostic_access']);

        $hasRekamMedisMenu = !empty($this->assign['is_admin'])
            || !empty($this->assign['can_merge_rm'])
            || $navCats['rekammedik']
            || (!empty($this->assign['module_pasien']) && (!empty($this->assign['pasien_access']) || $hasFormRmeAccess || $hasClinicalCare));

        $this->assign['has_clinical_rme'] = !empty($this->assign['module_pasien']) && (!empty($this->assign['is_admin']) || !empty($this->assign['pasien_access']) || $hasFormRmeAccess || $hasClinicalCare);
        $this->assign['nav_has_layanan'] = $navCats['layanan'] || !empty($this->assign['csul_access']);
        $this->assign['nav_has_farmasi'] = $navCats['farmasi'];
        $this->assign['nav_has_rekammedik'] = $hasRekamMedisMenu;
        $this->assign['nav_has_keuangan'] = $navCats['keuangan'];
        $this->assign['nav_has_bridging'] = $navCats['bridging'];
        $this->assign['nav_has_manajemen'] = $navCats['manajemen'];
        $this->assign['nav_has_anjungan'] = !empty($this->assign['cek_anjungan']) && ($hasAllAccess || !empty($this->assign['is_admin']) || in_array('anjungan', $accessArr, true));
        $this->assign['nav_has_main'] = $navCats['main'];
        $this->assign['show_notif_bell'] = !empty($this->assign['module_pasien']) && (!empty($this->assign['is_admin']) || $hasClinicalCare || !empty($this->assign['laboratorium_access']) || !empty($this->assign['radiologi_access']));

        // Bangun daftar shortcut unit klinis yang HANYA boleh diakses user ini (tanpa tombol disabled)
        $quickShortcuts = [];
        $pushShortcut = function ($group, $dir, $label, $icon, $icoClass, $urlStr, $isActive) use (&$quickShortcuts) {
            $prevGroup = !empty($quickShortcuts) ? $quickShortcuts[count($quickShortcuts) - 1]['group'] : null;
            $quickShortcuts[] = [
                'group' => $group,
                'sep_before' => ($prevGroup !== null && $prevGroup !== $group),
                'dir' => $dir,
                'label' => $label,
                'icon' => $icon,
                'ico_class' => $icoClass,
                'url' => $urlStr,
                'active' => (bool)$isActive,
            ];
        };

        $curDir = function_exists('parseURL') ? (string)parseURL(2) : '';
        if ($curDir === '' || $curDir === '0') {
            foreach ($navList as $navItem) {
                if (!empty($navItem['active'])) {
                    $curDir = (string)($navItem['dir'] ?? '');
                    break;
                }
            }
        }
        $isRmePasienPage = !empty($this->assign['is_rme_pasien_page']);

        if (!empty($this->assign['module_pasien']) && !empty($this->assign['pasien_access'])) {
            $pushShortcut('master', 'pasien', 'Pasien', 'users', 'ico-pasien', url([ADMIN, 'pasien', 'manage']), ($curDir === 'pasien' && !$isRmePasienPage));
        }

        if ($userRole === 'medis') {
            if (!empty($this->assign['module_oral_diagnostic']) && !empty($this->assign['oral_diagnostic_access'])) {
                $pushShortcut('medis', 'oral_diagnostic', 'Oral Diag', 'asterisk', 'ico-od', url([ADMIN, 'oral_diagnostic', 'manage']), ($curDir === 'oral_diagnostic'));
            }
            if (!empty($this->assign['dokter_ralan_access'])) {
                $pushShortcut('medis', 'dokter_ralan', 'Dokter Ralan', 'stethoscope', 'ico-ralan', url([ADMIN, 'dokter_ralan', 'manage']), ($curDir === 'dokter_ralan'));
            }
            if (!empty($this->assign['dokter_igd_access'])) {
                $pushShortcut('medis', 'dokter_igd', 'Dokter IGD', 'ambulance', 'ico-igd', url([ADMIN, 'dokter_igd', 'manage']), ($curDir === 'dokter_igd'));
            }
            if (!empty($this->assign['dokter_ranap_access'])) {
                $pushShortcut('medis', 'dokter_ranap', 'Dokter Ranap', 'bed', 'ico-ranap', url([ADMIN, 'dokter_ranap', 'manage']), ($curDir === 'dokter_ranap'));
            }
        } else {
            if (!empty($this->assign['module_oral_diagnostic']) && !empty($this->assign['oral_diagnostic_access'])) {
                $pushShortcut('medis', 'oral_diagnostic', 'Oral Diag', 'asterisk', 'ico-od', url([ADMIN, 'oral_diagnostic', 'manage']), ($curDir === 'oral_diagnostic'));
            }
            if (!empty($this->assign['module_rawat_jalan']) && !empty($this->assign['rawat_jalan_access'])) {
                $pushShortcut('medis', 'rawat_jalan', 'Poliklinik', 'stethoscope', 'ico-ralan', url([ADMIN, 'rawat_jalan', 'manage']), ($curDir === 'rawat_jalan'));
            }
            if (!empty($this->assign['module_igd']) && !empty($this->assign['igd_access'])) {
                $pushShortcut('medis', 'igd', 'IGD', 'ambulance', 'ico-igd', url([ADMIN, 'igd', 'manage']), ($curDir === 'igd'));
            }
            if (!empty($this->assign['module_rawat_inap']) && !empty($this->assign['rawat_inap_access'])) {
                $pushShortcut('medis', 'rawat_inap', 'Rawat Inap', 'bed', 'ico-ranap', url([ADMIN, 'rawat_inap', 'manage']), ($curDir === 'rawat_inap'));
            }
        }

        if (!empty($this->assign['module_laboratorium']) && !empty($this->assign['laboratorium_access'])) {
            $pushShortcut('penunjang', 'laboratorium', 'Laboratorium', 'flask', 'ico-lab', url([ADMIN, 'laboratorium', 'manage']), ($curDir === 'laboratorium'));
        }
        if (!empty($this->assign['module_radiologi']) && !empty($this->assign['radiologi_access'])) {
            $pushShortcut('penunjang', 'radiologi', 'Radiologi', 'film', 'ico-rad', url([ADMIN, 'radiologi', 'manage']), ($curDir === 'radiologi'));
        }
        if (!empty($this->assign['module_apotek_ralan']) && !empty($this->assign['apotek_ralan_access'])) {
            $pushShortcut('penunjang', 'apotek_ralan', 'Apotek', 'medkit', 'ico-apotek', url([ADMIN, 'apotek_ralan', 'manage']), ($curDir === 'apotek_ralan'));
        }

        $this->assign['quick_shortcuts'] = $quickShortcuts;
        $this->assign['mobile_shortcuts'] = array_slice($quickShortcuts, 0, 4);
        // Opsi B: Jika pintasan <= 2 unit (mis. petugas Lab/Rad/Apotek), gabungkan ke 1 baris header ringkas
        $this->assign['header_single_row'] = (count($quickShortcuts) <= 2);

        $this->tpl->set('mlite', $this->assign);
        echo $this->tpl->draw(THEMES.'/admin/'.$file, true);
    }

    public function loadModule($name, $method, $params = [])
    {
        // Enforce password change for users flagged with mlite_force_change
        if (!empty($_SESSION['mlite_force_change'])) {
            $isProfilGantiPass = ($name === 'profil' && in_array(strtolower($method), ['ganti_pass', 'ganti_save', 'javascript']));
            if (!$isProfilGantiPass) {
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => 'Anda wajib mengganti kata sandi terlebih dahulu sebelum mengakses menu lain.']);
                } else {
                    $this->setNotify('warning', 'Demi perlindungan privasi data medis dan standar keamanan informasi global (ISO/IEC 27001), Anda wajib memperbarui kata sandi awal/default terlebih dahulu.');
                    redirect(url([ADMIN, 'profil', 'ganti_pass']));
                }
                exit;
            }
        }

        if ($name === 'update_bmt') {
            $name = 'form_rme';
        }
        $row = $this->module->{$name};

        if ($row && ($details = $this->getModuleInfo($name))) {
            $isSaveSignature = ($name === 'esignature' && strtolower($method) === 'savesignature' && !empty($_SESSION['mlite_user']));
            $isRadiologiLaporanPacs = ($name === 'laporan' && in_array(strtolower($method), ['laporanradiologipacs', 'hapusradiologipacs']) && in_array($this->getUserInfo('role'), ['radiologi', 'admin']));
            $userAccess = array_filter(array_map('trim', explode(',', (string)$this->getUserInfo('access'))));
            $hasAllAccess = (trim((string)$this->getUserInfo('access')) === 'all') || in_array('all', $userAccess, true);
            $isPasienRiwayat = ($name === 'pasien' && in_array(strtolower($method), ['riwayatperawatan', 'pdfriwayatperawatan']) && !empty($_SESSION['mlite_user']));
            $isPasienDuplikat = ($name === 'pasien' && strpos(strtolower((string)$method), 'duplikat') === 0 && \Systems\Lib\PasienMergeService::canManageMerge($this));
            $isPasienRmeAudit = ($name === 'pasien' && (strpos(strtolower((string)$method), 'akseslog') === 0 || in_array(strtolower((string)$method), ['klpcm', 'klpcmdata', 'klpcmsave', 'klpcmcsv', 'klpcmppas'], true)) && \Systems\Lib\RmeService::canManageRmeAudit($this));
            $isPasienSingkatan = ($name === 'pasien' && (strpos(strtolower((string)$method), 'singkatan') === 0 || in_array(strtolower((string)$method), ['klpcmnotif', 'klpcmresubmit', 'riwayatrme', 'riwayatrmedata'], true)) && !empty($_SESSION['mlite_user']));
            $isParamedisVclaimSep = ($name === 'vclaim' && $this->getUserInfo('role') === 'paramedis' && !in_array(strtolower((string)$method), ['manage', 'index', 'settings'], true) && !empty($_SESSION['mlite_user']));
            $isProfil = ($name === 'profil' && !empty($_SESSION['mlite_user']));
            if ($hasAllAccess || in_array($name, $userAccess, true) || ($name === 'form_rme' && in_array('update_bmt', $userAccess, true)) || ($name === 'update_bmt' && in_array('form_rme', $userAccess, true)) || $isSaveSignature || $isRadiologiLaporanPacs || $isPasienRiwayat || $isPasienDuplikat || $isPasienRmeAudit || $isPasienSingkatan || $isParamedisVclaimSep || $isProfil) {
                $rawMethodForAudit = (string)$method;
                if ($name === 'laporan' && strtolower($method) === 'manage' && $this->getUserInfo('role') === 'radiologi' && !in_array('laporan', explode(',', $this->getUserInfo('access')))) {
                    redirect(url([ADMIN, 'laporan', 'laporanradiologipacs']));
                    exit;
                }
                if ($name === 'form_rme' || $name === 'update_bmt') {
                    $this->checkRmeFormAccess($method);

                    // Mode Simulasi / Pratinjau (Manajemen RME, Katalog, atau form dibuka tanpa konteks pasien di luar Lembar Kerja): cegah seluruh penulisan/hapus DB
                    $rawMethodLower = strtolower((string)$method);
                    $refererStr = (string)($_SERVER['HTTP_REFERER'] ?? '');
                    $refererIsStandaloneForm = false;
                    if ($refererStr !== '' && preg_match('/\/form_rme\/([a-z0-9_]*form)(?:\/([^\/?#]+))?/i', $refererStr, $refM)) {
                        $refHasPathParam = !empty($refM[2]);
                        $refHasNoRawat = (bool)preg_match('/[?&](?:no_rawat|no_rkm_medis)=[^&#]+/i', $refererStr);
                        $refHasId = (bool)preg_match('/[?&](?:id|id_triase)=[^&#]+/i', $refererStr);
                        if (!$refHasPathParam && !$refHasNoRawat && !$refHasId) {
                            $refererIsStandaloneForm = true;
                        }
                    }
                    $isPreviewMode = (
                        (string)($_POST['preview_mode'] ?? '') === '1' ||
                        (string)($_GET['preview_mode'] ?? '') === '1' ||
                        strpos($refererStr, 'preview_mode=1') !== false ||
                        $refererIsStandaloneForm
                    );
                    $isFormWriteMethod = preg_match('/(save|hapus|delete|void|tteverifysave)$/i', $rawMethodLower)
                        && !in_array($rawMethodLower, ['manajemenrmesave', 'batchstatusform', 'syncunitsimrs', 'simpanaksesunit'], true);

                    if ($isPreviewMode && $isFormWriteMethod) {
                        $isAjaxReq = (
                            (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
                            !empty($_POST['ajax_save']) ||
                            in_array($rawMethodLower, ['tteverifysave', 'cetakttesave', 'cetakttdpasiensave'], true)
                        );
                        if ($isAjaxReq) {
                            header('Content-Type: application/json; charset=utf-8');
                            echo json_encode([
                                'status'  => 'preview_only',
                                'message' => 'Mode Simulasi (Manajemen Form RME): data tidak disimpan ke database. Klik "Lihat Output (Cetak)" untuk pratinjau hasil.',
                            ], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                        if (method_exists($this->module->form_rme, 'renderLivePreviewBySaveRoute')) {
                            $this->module->form_rme->renderLivePreviewBySaveRoute($rawMethodLower);
                            exit;
                        }
                        $this->setNotify('warning', 'Mode Simulasi (Manajemen Form RME): data tidak disimpan ke database.');
                        redirect($_SERVER['HTTP_REFERER'] ?? url([ADMIN, 'form_rme', 'manajemenrme']));
                        exit;
                    }

                    // Perluasan revisi berjejak & soft-delete VOID ke seluruh form IGD, Rawat Inap, & Bedah
                    if (!$isPreviewMode && method_exists($this->module->form_rme, 'getRmeFormMap')) {
                        $rmeFormMap = $this->module->form_rme->getRmeFormMap();
                        \Systems\Lib\RmeFormRevision::setDynamicCatalog($rmeFormMap);
                        \Systems\Lib\RmeFormRevision::interceptGenericVoid($this, $rmeFormMap, $rawMethodLower, array_values($params));
                        \Systems\Lib\RmeFormRevision::interceptGenericSave($this, $rmeFormMap, $rawMethodLower);
                    }
                }

                // Catat otomatis akses baca & cetak e-RM ke mlite_rme_access_logs
                \Systems\Lib\RmeService::captureRequestAccess($this, $name, $rawMethodForAudit, array_values($params));

                $anyMethod = 'any'.ucfirst($method);
                $method = strtolower($_SERVER['REQUEST_METHOD']).ucfirst($method);

                if (method_exists($this->module->{$name}, $method)) {
                    $details['content'] = $this->module->{$name}->{$method}(...array_values($params));
                } elseif (method_exists($this->module->{$name}, $anyMethod)) {
                    $details['content'] = $this->module->{$name}->{$anyMethod}(...array_values($params));
                } else {
                    http_response_code(404);
                    $this->setNotify('failure', "[@{$method}] Alamat yang Anda minta tidak ada.");
                    $details['content'] = null;
                }

                $details['dir'] = parseUrl()[0];
                if ($name === 'pasien' && !empty($this->assign['is_telusur_erm'])) {
                    $details['name'] = 'Telusur e-RM';
                    $details['category'] = 'rekammedik';
                } elseif ($name === 'pasien' && !empty($this->assign['is_duplikat_rm'])) {
                    $details['name'] = 'Gabung RM Duplikat';
                    $details['category'] = 'rekammedik';
                } elseif ($name === 'pasien' && !empty($this->assign['is_akseslog_rm'])) {
                    $details['name'] = 'Log Akses e-RM';
                    $details['category'] = 'rekammedik';
                } elseif ($name === 'pasien' && !empty($this->assign['is_klpcm_rm'])) {
                    $details['name'] = 'Review Kelengkapan (KLPCM)';
                    $details['category'] = 'rekammedik';
                } elseif ($name === 'pasien' && !empty($this->assign['is_singkatan_rm'])) {
                    $details['name'] = 'Kamus Singkatan & Simbol';
                    $details['category'] = 'rekammedik';
                } elseif ($name === 'pasien' && !empty($this->assign['is_riwayat_rme_ppa'])) {
                    $details['name'] = 'Riwayat Form RME Saya';
                    $details['category'] = 'rekammedik';
                }

                $this->tpl->set('module', $details);
            } else {
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki hak akses untuk modul ini.']);
                } else {
                    $this->setNotify('failure', 'Anda tidak memiliki hak akses untuk modul ini.');
                    redirect(url([ADMIN, 'dashboard', 'main']));
                }
                exit;
            }
        } else {
            http_response_code(404);
            $this->setNotify('failure', 'Modul tidak ditemukan atau belum aktif.');
            redirect(url([ADMIN, 'dashboard', 'main']));
            exit;
        }
    }

    protected function checkRmeFormAccess($method)
    {
        $userId = $_SESSION['mlite_user'] ?? 1;
        $userRole = strtolower(trim((string)$this->getUserInfo('role', $userId)));
        // Hanya IT / Superadmin (role=admin atau user_id=1) yang punya full akses lintas unit & peran;
        // akun non-admin (medis, paramedis, RM, manajemen, dll.) tetap tunduk pada unit (cap) & target_aktor meski access='all'.
        $isItAdmin = ($userRole === 'admin') || ((int)$userId === 1);
        if ($isItAdmin) {
            return true;
        }

        $methodLower = strtolower($method);

        // Halaman umum / lembar kerja RME pasien & riwayat revisi baca-saja yang dapat diakses oleh semua user yang punya akses modul form_rme
        // (batalkanisian melakukan validasi hak akses unit/cap per-form di dalam controller)
        if (in_array($methodLower, ['pasien', 'cetakberkas', 'katalogrme', 'css', 'js', 'universalpatientinfo', 'rmehistory', 'rmedetail', 'soaphistory', 'batalkanisian'])) {
            return true;
        }

        // Menu manajemen unit form RME hanya untuk admin
        $mgmtMethods = [
            'manajemenrme', 'simpanaksesrme', 'simpanuserunitrme', 'tambahunitrme', 'hapusunitrme',
            'syncunitsimrs', 'togglestatusform', 'editformrme', 'batchstatusform', 'tambahformrme', 'hapusformrme'
        ];
        if (in_array($methodLower, $mgmtMethods)) {
            $this->setNotify('failure', 'Anda tidak memiliki hak akses untuk Manajemen Form RME.');
            redirect(url([ADMIN, 'dashboard', 'main']));
            exit;
        }

        // Output cetak / PDF Form RME: setiap user yang memiliki akses modul form_rme
        // diperbolehkan membuka & mencetak seluruh output PDF formulir RME lintas unit
        // (tetap tercatat otomatis di Log Akses e-RM). Pembatasan cap unit tetap berlaku
        // untuk pengisian, perubahan, dan penghapusan formulir.
        if ($methodLower === 'cetak' || preg_match('/(cetak|pdf|print)$/i', $methodLower)) {
            return true;
        }

        // Cek apakah formulir yang diminta sedang berstatus nonaktif (sedang dalam perbaikan/penambahan isian)
        try {
            $inactiveForms = $this->db('mlite_rme_form')
                ->where('status', '0')
                ->select('nama_form, kode_form, route_manage, route_form, route_cetak, catatan, deskripsi')
                ->toArray();
            foreach ($inactiveForms as $inact) {
                $routes = array_filter([
                    strtolower($inact['route_manage'] ?? ''),
                    strtolower($inact['route_form'] ?? ''),
                    strtolower($inact['route_cetak'] ?? '')
                ]);
                foreach ($routes as $r) {
                    if (!empty($r) && (strpos($methodLower, $r) !== false || strpos($r, $methodLower) !== false)) {
                        $reason = !empty($inact['catatan']) ? $inact['catatan'] : (!empty($inact['deskripsi']) ? $inact['deskripsi'] : 'sedang dalam proses perbaikan atau penambahan isian formulir');
                        $this->setNotify('warning', 'Formulir RME [' . $inact['kode_form'] . ' - ' . $inact['nama_form'] . '] saat ini sedang DINONAKTIFKAN (' . $reason . '). Silakan hubungi bagian Rekam Medis / IT.');
                        redirect(url([ADMIN, 'dashboard', 'main']));
                        exit;
                    }
                }
            }
        } catch (\Throwable $e) {}

        $isSignAjaxMethod = in_array($methodLower, ['tteverifysave', 'cetakttesave', 'cetakttdpasiensave'], true);

        $denyRmeAccess = function (string $msg) use ($isSignAjaxMethod) {
            $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                || !empty($_POST['ajax_save'])
                || $isSignAjaxMethod;
            if ($isAjax) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $this->setNotify('failure', $msg);
            redirect(url([ADMIN, 'dashboard', 'main']));
            exit;
        };

        $isWriteAction = (bool)preg_match('/(save|simpan|hapus|delete|void|tteverifysave)$/i', $methodLower);

        // Pembukaan form / daftar (non-tulis) diperbolehkan untuk dilihat secara aman:
        // plugins/form_rme/Admin.php::draw() otomatis mengunci ke Mode Baca Saja (Read-Only + Auto-Save mati)
        // apabila peran / unit (cap) / unit kunjungan bukan pengisi yang berwenang.
        if (!$isWriteAction) {
            return true;
        }

        // === PENEGAKAN KETAT DI BACKEND UNTUK SELURUH AKSI TULIS / HAPUS ===
        // 1. Ambil unit yang terkait dengan user dari capability (cap) di Manajemen Pengguna
        $userCap = $this->getUserInfo('cap', $userId);
        $poliCodes = !empty($userCap) ? array_filter(array_map('trim', explode(',', $userCap))) : [];

        if (empty($poliCodes)) {
            $denyRmeAccess('Anda belum memiliki hak akses unit poliklinik (capability) untuk mengisi atau mengubah formulir RME ini.');
        }

        // 2. Bila ada konteks kunjungan (no_rawat), pastikan unit kunjungan pasien termasuk dalam capability (cap) user
        $reqNoRawat = trim((string)($_POST['no_rawat'] ?? ($_GET['no_rawat'] ?? '')));
        $visitUnitMismatch = false;
        if ($reqNoRawat !== '') {
            try {
                $reg = $this->db('reg_periksa')->where('no_rawat', $reqNoRawat)->select('kd_poli')->oneArray();
                if ($reg) {
                    $visitUnits = [];
                    if (!empty($reg['kd_poli'])) {
                        $visitUnits[] = trim((string)$reg['kd_poli']);
                    }
                    $hasRanap = $this->db('kamar_inap')->where('no_rawat', $reqNoRawat)->oneArray();
                    if ($hasRanap) {
                        $visitUnits[] = 'RANAP';
                    }
                    if (!empty($visitUnits) && empty(array_intersect($poliCodes, $visitUnits))) {
                        $visitUnitMismatch = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        if ($visitUnitMismatch) {
            $denyRmeAccess('Kunjungan pasien ini berada di unit lain di luar capability (cap) Anda. Hanya pengisi dari unit terkait yang dapat menyimpan/mengubah.');
        }

        // 3. Ambil rute-rute & target_aktor form yang diizinkan untuk unit user
        try {
            $allowedForms = $this->db('mlite_rme_unit_form')
                ->join('mlite_rme_form', 'mlite_rme_form.id = mlite_rme_unit_form.form_id')
                ->where('mlite_rme_unit_form.status', '1')
                ->where('mlite_rme_form.status', '1')
                ->where('mlite_rme_unit_form.kd_poli', 'IN', $poliCodes)
                ->select('mlite_rme_form.id, mlite_rme_form.kode_form, mlite_rme_form.route_manage, mlite_rme_form.route_form, mlite_rme_form.route_cetak, mlite_rme_form.target_aktor')
                ->toArray();
        } catch (\Throwable $e) {
            $allowedForms = [];
        }

        $matchTargetMethod = $methodLower;
        if (in_array($methodLower, ['cetakttesave', 'cetakttdpasiensave'], true)) {
            $tplKeyPost = trim((string)($_POST['template_key'] ?? ''));
            if ($tplKeyPost !== '' && class_exists('\Plugins\Form_Rme\CetakSignService')) {
                $signCfgCheck = \Plugins\Form_Rme\CetakSignService::getConfigByTemplate($tplKeyPost);
                if (!empty($signCfgCheck['route_cetak'])) {
                    $matchTargetMethod = strtolower(trim((string)$signCfgCheck['route_cetak']));
                }
            }
        }

        $methodStem = preg_replace('/(form|manage|cetak|save|simpan|hapus|delete|void)$/i', '', $matchTargetMethod);
        $matchedForms = [];
        foreach ($allowedForms as $af) {
            $candidates = array_filter([
                strtolower((string)($af['route_manage'] ?? '')),
                strtolower((string)($af['route_form'] ?? '')),
                strtolower((string)($af['route_cetak'] ?? ''))
            ]);
            foreach ($candidates as $ar) {
                $arStem = preg_replace('/(form|manage|cetak|save|simpan|hapus|delete|void)$/i', '', $ar);
                if (
                    $matchTargetMethod === $ar ||
                    ($methodStem !== '' && $arStem !== '' && $methodStem === $arStem) ||
                    strpos($matchTargetMethod, $ar) !== false ||
                    strpos($ar, $matchTargetMethod) !== false
                ) {
                    $matchedForms[] = $af;
                    break;
                }
            }
        }

        if (empty($matchedForms)) {
            $denyRmeAccess('Anda tidak memiliki hak akses unit untuk menyimpan/mengubah formulir RME ini.');
        }

        // 4. Penegakan target_aktor di backend untuk SEMUA role non-IT
        // (Pengecualian untuk aksi TTE & TTD Canvas agar Saksi / perawat pendamping tablet pasien di unit yang sama tetap dapat menandatangani)
        if (!$isSignAjaxMethod) {
            $canWriteForm = false;
            foreach ($matchedForms as $mf) {
                $rawTarget = trim((string)($mf['target_aktor'] ?? ''));
                $allowedRoles = $rawTarget !== ''
                    ? array_filter(array_map(function ($r) { return strtolower(trim($r)); }, explode(',', $rawTarget)))
                    : ['medis', 'paramedis'];
                if (
                    in_array($userRole, $allowedRoles, true) ||
                    ($userRole === 'koas' && (in_array('koas', $allowedRoles, true) || in_array('medis', $allowedRoles, true)))
                ) {
                    $canWriteForm = true;
                    break;
                }
            }
            if (!$canWriteForm) {
                $denyRmeAccess('Hak akses peran Anda (' . ($userRole ?: 'pengguna') . ') hanya diperbolehkan untuk melihat/mencetak (Read-Only) formulir RME ini.');
            }
        }

        return true;
    }

    public function createNav($activeModule, $activeMethod)
    {
        $actLower = strtolower((string)$activeMethod);
        $this->assign['is_telusur_erm'] = ($activeModule === 'pasien' && $actLower === 'telusur');
        $this->assign['is_duplikat_rm'] = ($activeModule === 'pasien' && $actLower === 'duplikat');
        $this->assign['is_akseslog_rm'] = ($activeModule === 'pasien' && $actLower === 'akseslog');
        $this->assign['is_klpcm_rm']    = ($activeModule === 'pasien' && $actLower === 'klpcm');
        $this->assign['is_singkatan_rm']= ($activeModule === 'pasien' && $actLower === 'singkatan');
        $this->assign['is_riwayat_rme_ppa'] = ($activeModule === 'pasien' && $actLower === 'riwayatrme');
        $this->assign['is_rme_pasien_page'] = (
            $this->assign['is_telusur_erm'] ||
            $this->assign['is_duplikat_rm'] ||
            $this->assign['is_akseslog_rm'] ||
            $this->assign['is_klpcm_rm'] ||
            $this->assign['is_singkatan_rm'] ||
            $this->assign['is_riwayat_rme_ppa']
        );

        if (!empty($_SESSION['mlite_force_change'])) {
            $this->assign['nav'] = [
                [
                    'dir'       => 'profil',
                    'name'      => 'Ganti Password',
                    'category'  => 'Keamanan', 
                    'icon'      => 'key',
                    'desc'      => 'Ubah Kata Sandi Standar ISO 27001',
                    'url'       => url([ADMIN, 'profil', 'ganti_pass']),
                    'active'    => 'active',
                    'subnav'    => [],
                ]
            ];
            return;
        }

        if ($activeModule === 'update_bmt') {
            $activeModule = 'form_rme';
        }
        $nav = [];
        $modules = $this->module->getArray();

        if($_SESSION['mlite_user'] == '') {
          $id = 1;
        } else {
          $id = $_SESSION['mlite_user'];
        }

        if ($this->getUserInfo('access', $id, $refresh = false) != 'all') {
            $modules = array_intersect_key($modules, array_fill_keys(explode(',', $this->getUserInfo('access')), null));
        }

        foreach ($modules as $dir => $module) {
            $subnav     = $this->getModuleNav($dir);
            $details    = $this->getModuleInfo($dir);

            if (isset($details['pages'])) {
                foreach ($details['pages'] as $pageName => $pageSlug) {
                    $this->registerPage($pageName, $pageSlug);
                }
            }
            if ($subnav) {
                if ($activeModule == $dir) {
                    $activeElement = 'active';
                } else {
                    $activeElement = null;
                }

                $subnavURLs = [];
                foreach ($subnav as $key => $val) {
                    if (($activeModule == $dir) && isset($activeMethod) && ($activeMethod == $val)) {
                        $activeSubElement = 'active';
                    } else {
                        $activeSubElement = null;
                    }

                    $subnavURLs[] = [
                        'name'      => $key,
                        'url'       => url([ADMIN, $dir, $val]),
                        'active'    => $activeSubElement,
                    ];
                }

                if (count($subnavURLs) == 1) {
                    $moduleURL = $subnavURLs[0]['url'];
                    $subnavURLs = [];
                } else {
                    $moduleURL = $subnavURLs[0]['url'];
                }

                $nav[] = [
                    'dir'       => $dir,
                    'name'      => $details['name'],
                    'category'  => $details['category'], 
                    'icon'      => $details['icon'],
                    'desc'      => $details['description'],
                    'url'       => $moduleURL,
                    'active'    => $activeElement,
                    'subnav'    => $subnavURLs,
                ];
            }
        }
        $this->assign['nav'] = $nav;
    }

    public function getModuleInfo($dir)
    {
        $file = MODULES.'/'.$dir.'/Info.php';
        $core = $this;

        if (file_exists($file)) {
            return include($file);
        } else {
            return false;
        }
    }

    public function getModuleNav($dir)
    {
        if ($this->module->has($dir)) {
            return $this->module->{$dir}->navigation();
        }

        return false;
    }

    /**
     * Call module method with parameters
     * Compatible with PHP 8+ variadic parameters
     * 
     * @param string $name Module name
     * @param string $method Method name
     * @param array $params Parameters array
     * @return mixed
     */
    public function getModuleMethod(string $name, string $method, array $params = [])
    {
        if (method_exists($this->module->{$name}, $method)) {
            return $this->module->{$name}->{$method}(...array_values($params));
        }

        $this->setNotify('failure', "[@{$method}] Alamat yang Anda minta tidak ada.");
        return false;
    }

    public function login($username, $password, $remember_me = false)
    {
        // Check attempt
        $attempt = $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->oneArray();

        // Create attempt if does not exist
        if($this->settings->get('settings.keamanan') == 'ya') {
            if (!$attempt) {
            $this->db('mlite_login_attempts')->save(['ip' => $_SERVER['REMOTE_ADDR'], 'attempts' => 0]);
            $attempt = ['ip' => $_SERVER['REMOTE_ADDR'], 'attempts' => 0, 'expires' => 0];
            } else {
                $attempt['attempts'] = intval($attempt['attempts']);
                $attempt['expires'] = intval($attempt['expires']);
            }
        }

        // Is IP blocked?
        if($this->settings->get('settings.keamanan') == 'ya') {
          if ((time() - $attempt['expires']) < 0) {
              $this->setNotify('failure', sprintf('Batas maksimum login tercapai. Tunggu %s menit untuk coba lagi.', ceil(($attempt['expires']-time())/60)));
              return false;
          }
        }

        $row = $this->db('mlite_users')->where('username', $username)->oneArray();

        if ($row && password_verify(trim($password), $row['password'])) {
            // Reset fail attempts for this IP
            $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->save(['attempts' => 0]);

            // Check if OTP Login is enabled
            if ($this->settings->get('settings.login_otp') === 'ya') {
                $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expiresAt = date('Y-m-d H:i:s', time() + (10 * 60));
                
                // Save OTP to DB
                $this->db('mlite_users')->where('id', $row['id'])->save(['otp_code' => $otp, 'otp_expires' => $expiresAt]);

                // Set session variables for OTP pending state
                $_SESSION['mlite_otp_pending'] = true;
                $_SESSION['mlite_otp_user_id'] = $row['id'];
                if ($remember_me) {
                    $_SESSION['mlite_otp_remember_me'] = true;
                }

                try {
                    // Send OTP to WhatsApp mapped from dokter/petugas.no_telp
                    $number = '';
                    $uname = trim((string)$row['username']);
                    $dokter = $this->db('dokter')->where('kd_dokter', $uname)->oneArray();
                    if (!empty($dokter) && !empty($dokter['no_telp'])) {
                        $number = $dokter['no_telp'];
                    } else {
                        $petugas = $this->db('petugas')->where('nip', $uname)->oneArray();
                        if (!empty($petugas) && !empty($petugas['no_telp'])) {
                            $number = $petugas['no_telp'];
                        }
                    }
                    if (!empty($number)) {
                        $waServer = $this->settings->get('wagateway.server');
                        $waToken = $this->settings->get('wagateway.token');
                        $waSender = $this->settings->get('wagateway.phonenumber');
                        if (!empty($waServer) && !empty($waToken) && !empty($waSender)) {
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, rtrim($waServer, '/') . '/wagateway/kirimpesan');
                            curl_setopt($ch, CURLOPT_POST, 1);
                            $message = 'Kode OTP Anda: ' . $otp . "\nKode ini berlaku 10 menit. JANGAN bagikan kode ini kepada siapapun.";
                            curl_setopt($ch, CURLOPT_POSTFIELDS, 'type=text&api_key=' . urlencode($waToken) . '&sender=' . urlencode($waSender) . '&number=' . urlencode($number) . '&message=' . urlencode($message));
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_exec($ch);
                            curl_close($ch);
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore OTP sending errors
                }

                // Return true, but admin/index.php will catch the OTP pending state
                return true;
            }

            // Normal successful login (no OTP login needed)
            $_SESSION['mlite_user']= $row['id'];
            $_SESSION['token']      = bin2hex(openssl_random_pseudo_bytes(6));
            $_SESSION['userAgent']  = $_SERVER['HTTP_USER_AGENT'];
            $_SESSION['IPaddress']  = $_SERVER['REMOTE_ADDR'];
            $_SESSION['mlite_last_activity'] = time();
            $this->setLockedUserCookie($row);

            // Enforce password change for default password ('12345678') or expired password (without OTP requirement)
            $forceChange = false;
            if (trim($password) === '12345678' || password_verify('12345678', $row['password'])) {
                $forceChange = true;
            }

            try {
                $expireEnabled = $this->settings->get('settings.password_expire');
                if ($expireEnabled === 'ya') {
                    if (!empty($row['password_changed_at'])) {
                        if ((time() - strtotime($row['password_changed_at'])) > (30 * 24 * 60 * 60)) {
                            $forceChange = true;
                        }
                    } else {
                        $forceChange = true;
                    }
                }
            } catch (\Throwable $e) {}

            if ($forceChange) {
                $_SESSION['mlite_force_change'] = true;
            } else {
                unset($_SESSION['mlite_force_change']);
            }

            if ($remember_me) {
                $token = str_gen(64, "1234567890qwertyuiop[]asdfghjkl;zxcvbnm,./");
                $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

                $this->db('mlite_remember_me')->save(['user_id' => $row['id'], 'token' => $token, 'expiry' => time()+60*60*24*30]);

                setcookie('mlite_remember', $row['id'] . ':' . $token, [
                    'expires' => time() + 60 * 60 * 24 * 365,
                    'path' => '/',
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            return true;
        } else {
            if($this->settings->get('settings.keamanan') == 'ya') {
                // Increase attempt
                $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->save(['attempts' => $attempt['attempts']+1]);
                $attempt['attempts'] += 1;

                // ... and block if reached maximum attempts
                if ($attempt['attempts'] % 3 == 0) {
                    $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->save(['expires' => strtotime("+10 minutes")]);
                    $attempt['expires'] = strtotime("+10 minutes");

                    $this->setNotify('failure', sprintf('Batas maksimum login tercapai. Tunggu %s menit untuk coba lagi.', ceil(($attempt['expires']-time())/60)));
                } else {
                    $this->setNotify('failure', 'Username atau password salah!');
                }
            } else {
                $this->setNotify('failure', 'Username atau password salah!');
            }

            return false;
        }
    }

    private function logout()
    {
        $this->clearLockedUserCookie();
        $_SESSION = [];

        // Delete remember_me token from database and cookie
        if (isset($_COOKIE['mlite_remember'])) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
            $token = explode(':', $_COOKIE['mlite_remember'], 2);
            if (count($token) === 2 && ctype_digit($token[0]) && $token[1] !== '') {
                $this->db('mlite_remember_me')->where('user_id', $token[0])->where('token', $token[1])->delete();
            }
            setcookie('mlite_remember', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        session_unset();
        session_destroy();
        redirect(url());
    }

    private function registerPage($name, $path)
    {
        $this->registerPage[] = ['title' => $name, 'slug' => $path];
    }

    private function _getPoliklinik($kd_poli = null)
    {
        $result = [];
        $rows = $this->db('poliklinik')->toArray();

        if (!$kd_poli) {
            $kd_poliArray = [];
        } else {
            $kd_poliArray = explode(',', $kd_poli);
        }

        foreach ($rows as $row) {
            if (empty($kd_poliArray)) {
                $attr = '';
            } else {
                if (in_array($row['kd_poli'], $kd_poliArray)) {
                    $attr = 'selected';
                } else {
                    $attr = '';
                }
            }
            $result[] = ['kd_poli' => $row['kd_poli'], 'nm_poli' => $row['nm_poli'], 'attr' => $attr];
        }
        return $result;
    }

    public function getRegisteredPages()
    {
        return $this->registerPage;
    }
}
