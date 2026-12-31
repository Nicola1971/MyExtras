<?php
/**
 * MyExtras — controller del modulo.
 */
class MyExtras
{
    private $modx;
    private $cfg;
    private $lang = array();
    private $http;
    private $catalog;

    public function __construct($modx, array $params)
    {
        $this->modx = $modx;
        $this->cfg = self::config($params);
        $this->loadLang();
        $this->http = new MyExtrasHttp($this->cfg['github_token'], $this->cfg['ssl_verify']);
        $this->catalog = new MyExtrasCatalog($this->cfg, $this->http, MYX_WORK);
    }

    /** Normalizza la configurazione del modulo (scheda "Configurazione"). */
    public static function config(array $p)
    {
        $list = function ($key) use ($p) {
            if (!isset($p[$key])) {
                return array();
            }
            return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string)$p[$key]))));
        };
        $int = function ($key, $def) use ($p) {
            return isset($p[$key]) && $p[$key] !== '' ? (int)$p[$key] : $def;
        };
        $bool = function ($key, $def) use ($p) {
            if (!isset($p[$key]) || $p[$key] === '') {
                return $def;
            }
            return in_array(strtolower((string)$p[$key]), array('1', 'yes', 'true', 'si', 'sì', 'on'), true);
        };
        $repos = array_values(array_filter($list('github_repos'), function ($r) {
            return (bool)preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $r);
        }));
        $users = array_values(array_filter($list('github_users'), function ($u) {
            return (bool)preg_match('#^[A-Za-z0-9-]+$#', $u);
        }));
        $copy = $list('copy_dirs');
        return array(
            'store_name'       => isset($p['store_name']) ? trim((string)$p['store_name']) : '',
            // classi Font Awesome dell'icona nel titolo (solo lettere, cifre, spazi e trattini)
            'module_icon'      => (isset($p['module_icon']) && preg_match('/^[a-z0-9 -]+$/i', trim((string)$p['module_icon'])))
                ? trim((string)$p['module_icon']) : 'fa fa-github',
            'github_users'     => $users,
            'github_repos'     => $repos,
            'github_topic'     => isset($p['github_topic']) ? trim((string)$p['github_topic']) : 'evo-extra',
            'github_token'     => isset($p['github_token']) ? trim((string)$p['github_token']) : '',
            'include_branches' => $bool('include_branches', false),
            // yes / no / only: "only" = solo i repository privati (i pubblici arrivano dai cataloghi JSON)
            'private_only'     => isset($p['show_private']) && strtolower(trim((string)$p['show_private'])) === 'only',
            'show_private'     => $bool('show_private', false)
                || (isset($p['show_private']) && strtolower(trim((string)$p['show_private'])) === 'only'),
            'favorites'        => array_values(array_filter($list('favorites'), function ($f) {
                return (bool)preg_match('#^[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)?$#', $f);
            })),
            'favorite_topic'   => isset($p['favorite_topic']) ? trim((string)$p['favorite_topic']) : 'evo-extra-fav',
            'auto_refresh'     => (isset($p['auto_refresh']) && in_array($p['auto_refresh'], array('background', 'manual', 'auto'), true)) ? $p['auto_refresh'] : 'background',
            'json_sources'     => $list('json_sources'),
            'cache_ttl'        => $int('cache_ttl', 3600),
            'error_ttl'        => max(60, $int('error_ttl', 300)),
            'install_log'      => $bool('install_log', false),
            'new_days'         => max(0, $int('new_days', 30)),
            'max_versions'     => $int('max_versions', 10),
            // extra senza immagine: immagine predefinita del tipo (type) o avatar del proprietario GitHub (avatar)
            'missing_image'    => (isset($p['missing_image']) && $p['missing_image'] === 'avatar') ? 'avatar' : 'type',
            'copy_dirs'        => $copy ? $copy : array('assets'),
            'ssl_verify'       => $bool('ssl_verify', true),
            'allow_upload'     => $bool('allow_upload', true),
            // utenti del manager che possono installare/aggiornare/disinstallare (vuoto = tutti); gli altri in sola lettura
            'admin_users'      => array_map('strtolower', $list('admin_users')),
            // utenti che vedono gli extras dei repository privati (vuoto = tutti), indipendente dal precedente
            'private_users'    => array_map('strtolower', $list('private_users')),
            // copia tutte le cartelle del pacchetto (manager/, core/…), come l'Extras originale
            'copy_all'         => $bool('copy_all', true),
            // riquadro delle fonti: hidden (solo il pulsante di aggiornamento), list (elenco), filter (filtro per fonte)
            'sources_display'  => (isset($p['sources_display']) && in_array($p['sources_display'], array('hidden', 'list', 'filter'), true))
                ? $p['sources_display'] : 'hidden',
            'sort_default'     => (isset($p['sort_default']) && in_array($p['sort_default'], array('name', 'name_desc', 'date', 'date_asc'), true))
                ? $p['sort_default'] : 'name',
        );
    }

    /** L'utente del manager è nella lista? Lista vuota = tutti. */
    private function userIn(array $users)
    {
        if (!$users) {
            return true;
        }
        $name = '';
        if (method_exists($this->modx, 'getLoginUserName')) {
            $name = (string)$this->modx->getLoginUserName('mgr');
        }
        if ($name === '' && isset($_SESSION['mgrShortname'])) {
            $name = (string)$_SESSION['mgrShortname'];
        }
        return $name !== '' && in_array(strtolower($name), $users, true);
    }

    /** Può installare, aggiornare e disinstallare? (Users who can install and uninstall) */
    private function canManage()
    {
        return $this->userIn($this->cfg['admin_users']);
    }

    /** Non vede gli extras dei repository privati? (Users who can see private repositories) */
    private function hidePrivate()
    {
        return !$this->userIn($this->cfg['private_users']);
    }

    public function handle($action)
    {
        // utenti non autorizzati: nessuna installazione, aggiornamento o disinstallazione (controllo sul server)
        if (in_array($action, array('install', 'install_file', 'uninstall_preview', 'uninstall'), true) && !$this->canManage()) {
            $msg = $this->lang['error_not_allowed'];
            $this->logError($action, $msg);
            if ($action === 'install_file') {
                die(htmlspecialchars($msg));
            }
            if ($action === 'install' && (isset($_REQUEST['method']) ? $_REQUEST['method'] : '') !== 'fast') {
                $this->htmlError($msg);
            }
            $this->json(array('result' => false, 'error' => $msg));
        }
        switch ($action) {
            case 'api':
                $this->actionApi();
                break;
            case 'install':
                $this->actionInstall();
                break;
            case 'install_file':
                $this->actionInstallFile();
                break;
            case 'uninstall_preview':
                $this->actionUninstallPreview();
                break;
            case 'uninstall':
                $this->actionUninstall();
                break;
            case 'readme':
                $this->actionReadme();
                break;
            case 'notes':
                $this->actionNotes();
                break;
            case 'widget':
                $this->actionWidget();
                break;
            default:
                $this->actionView();
        }
    }

    // ------------------------------------------------------------------ azioni

    private function actionView()
    {
        $L = $this->lang;
        $theme = isset($this->modx->config['manager_theme']) ? $this->modx->config['manager_theme'] : 'default';
        $evt = $this->modx->invokeEvent('OnManagerMainFrameHeaderHTMLBlock');
        $ph = array_merge($L, array(
            'site_url'       => $this->modx->config['site_url'],
            'manager_theme'  => $theme,
            'store_name'     => $this->cfg['store_name'] !== '' ? htmlspecialchars($this->cfg['store_name'], ENT_QUOTES, 'UTF-8') : $L['store_name'],
            'v'              => MYX_VERSION,
            // versione + data di modifica: il browser riprende CSS e JS anche se cambiano a parità di versione
            'v_css'          => MYX_VERSION . '-' . (int)@filemtime(MYX_PATH . 'css/style.css'),
            'v_js'           => MYX_VERSION . '-' . (int)@filemtime(MYX_PATH . 'js/store.js'),
            'module_icon'    => $this->cfg['module_icon'],
            'token'          => $this->token(),
            'evo_token'      => htmlspecialchars($this->evoCsrfToken(), ENT_QUOTES, 'UTF-8'),
            'lang_json'      => htmlspecialchars(json_encode($this->jsLang()), ENT_QUOTES, 'UTF-8'),
            'body_class_name'=> myextras_theme_class($this->modx),
            'sort_default'   => $this->cfg['sort_default'],
            'upload_style'   => $this->cfg['allow_upload'] && $this->canManage() ? '' : 'display:none',
            'max_upload'     => $this->uploadLimit(),
            // chi non vede i repository privati non vede nemmeno l'elenco delle fonti (nomi dei repository)
            'sources_info'   => $this->hidePrivate() ? '' : $this->sourcesInfo(),
            'sources_style'  => $this->cfg['sources_display'] === 'hidden' || $this->hidePrivate() ? 'display:none' : '',
            'readonly_class' => $this->canManage() ? '' : 'myx-readonly',
            'readonly_style' => $this->canManage() ? 'display:none' : '',
            'onManagerMainFrameHeaderHTMLBlock' => is_array($evt) ? implode("\n", $evt) : '',
        ));
        $tpl = file_get_contents(MYX_PATH . 'template/main.html');
        foreach ($ph as $k => $v) {
            if (is_scalar($v)) {
                $tpl = str_replace('[+' . $k . '+]', (string)$v, $tpl);
            }
        }
        echo $tpl;
    }

    /**
     * Libera la sessione PHP prima delle operazioni lunghe (catalogo, README): finché una richiesta tiene aperta la
     * sessione, PHP fa attendere tutte le altre dello stesso utente, comprese le altre schede del manager.
     * $_SESSION resta leggibile; le richieste che devono scriverci (anteprima di disinstallazione) non la chiudono.
     */
    private function releaseSession()
    {
        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    private function actionApi()
    {
        // il catalogo non scrive mai in sessione: liberarla subito, in tutti i casi (anche alla prima apertura,
        // quando la cache non c'è ancora e il catalogo si costruisce in questa richiesta)
        $this->releaseSession();
        $refresh = !empty($_REQUEST['refresh']);       // pulsante "Aggiorna catalogo": sempre dalla rete
        $background = !empty($_REQUEST['background']); // aggiornamento in secondo piano chiesto dal browser
        $mode = $this->cfg['auto_refresh'];
        if ($refresh) {
            if (!$this->checkToken()) {
                $this->json(array('result' => false, 'error' => $this->lang['error_token']));
            }
            $data = $this->catalog->load(true);
        } elseif ($background || $mode === 'auto') {
            $data = $this->catalog->load(false);       // aggiorna solo se la cache è scaduta
        } else {
            $data = $this->catalog->peek();           // background/manual: risposta immediata dalla cache
            if ($data === null) {
                $data = $this->catalog->load(false);   // prima apertura: non c'è ancora una cache
            } elseif ($mode === 'manual') {
                $data['stale'] = false;
            }
        }
        if ($this->hidePrivate() && isset($data['packages'])) {
            // gli altri utenti non vedono gli extras dei repository privati, nemmeno nella risposta
            $data['packages'] = array_values(array_filter($data['packages'], function ($p) { return empty($p['private']); }));
        }
        $out = $this->catalog->toClient($data, $this->installedVersions(), $this->lang);
        $out['can_manage'] = $this->canManage();
        $out['stale'] = !empty($data['stale']);
        // date mostrate nel formato del manager (Configurazione → "Formato data"); 'date' resta AAAA-MM-GG per l'ordinamento
        foreach ($out['items'] as $i => $it) {
            $out['items'][$i]['date_display'] = $this->formatDate($it['date']);
        }
        $out['updated'] = $this->formatDate((int)$out['updated'], true);
        $this->json($out);
    }

    /**
     * Interfaccia per il widget della dashboard (plugin separato DashboardMyExtras, "richiede MyExtras").
     * Solo dati, niente HTML: la grafica del widget sta nel suo pacchetto, così si aggiorna senza una nuova versione
     * del modulo. Contratto stabile (versione in DASHBOARD_API): non cambiare chiavi o significato senza aumentarla.
     *
     * Uso dal plugin (vedi README, "Dashboard widget"):
     *   define('MYX_WIDGET', true); require_once MODX_BASE_PATH . 'assets/modules/myextras/core.php';
     *   $mod = MyExtras::findModule($modx);                         // null = modulo assente, disattivato o vietato
     *   $p = $modx->parseProperties($mod['properties'], $mod['guid'], 'module');
     *   $myx = new MyExtras($modx, is_array($p) ? $p : array());
     *   $d = $myx->dashboardData();                                  // null = utente che non può aggiornare
     * Il plugin controlla prima che il metodo esista (MyExtras < 1.7.1 non lo ha) e che $d['api'] sia supportata.
     * Utili anche: $myx->moduleUrl($mod['id']), $myx->text('widget_open'|'widget_none'|'updates_available'|…).
     *
     * @return array|null null = niente widget (utente che non può installare: "Users who can install and uninstall").
     *   'api'       => DASHBOARD_API
     *   'updated'   => timestamp del catalogo in cache (0 = nessun catalogo)
     *   'when'      => "Catalogo aggiornato: <data>" già tradotto e formattato ('' senza catalogo)
     *   'can_check' => il browser può chiedere l'aggiornamento in secondo piano (azione "widget" del modulo:
     *                  POST moduleUrl($id) . '&action=widget' → JSON con 'result' => true e le stesse chiavi)
     *   'updates'   => [ ['id', 'title', 'type' (snippet, plugin…), 'type_label' (tradotto), 'installed', 'version',
     *                     'date' (AAAA-MM-GG), 'date_display' (formato di Evo)], … ]
     * Legge solo il catalogo in cache: nessuna richiesta di rete. Gli extras privati seguono "Users who can see private
     * repositories".
     */
    const DASHBOARD_API = 1;

    public function dashboardData()
    {
        if (!$this->canManage()) {
            return null;
        }
        return $this->dashboardFrom($this->catalog->peek());
    }

    /**
     * Widget della 1.7.0 (plugin MyExtrasWidget + widget.php, che l'aggiornamento non cancella): null = nessun widget,
     * così la dashboard non va in errore. Il widget ora è il pacchetto separato DashboardMyExtras.
     * @deprecated 1.7.1
     */
    public function widget()
    {
        return null;
    }

    /** Aggiornamento del catalogo in secondo piano chiesto dal widget: risponde con i dati aggiornati */
    private function actionWidget()
    {
        $this->releaseSession();
        if (!$this->canManage()) {
            $this->json(array('result' => false));
        }
        $data = $this->catalog->load(false); // aggiorna solo se la cache è scaduta
        $this->json(array_merge(array('result' => true), $this->dashboardFrom($data)));
    }

    private function dashboardFrom($data)
    {
        $out = array('api' => self::DASHBOARD_API, 'updated' => $data ? (int)$data['updated'] : 0, 'when' => '',
            // "manual": il catalogo si aggiorna solo con il pulsante; con il limite API attivo sarebbe inutile
            'can_check' => $this->cfg['auto_refresh'] !== 'manual' && (!$data || empty($data['limited_until']) || (int)$data['limited_until'] <= time()),
            'updates' => array());
        if (!$data) {
            return $out;
        }
        if ($this->hidePrivate()) {
            $data['packages'] = array_values(array_filter($data['packages'], function ($p) { return empty($p['private']); }));
        }
        $client = $this->catalog->toClient($data, $this->installedVersions(), $this->lang);
        foreach ($client['items'] as $it) {
            if ($it['cls'] !== 'pack_update') {
                continue;
            }
            $out['updates'][] = array(
                'id'           => $it['id'],
                'title'        => $it['title'],
                'type'         => $it['type'],
                'type_label'   => isset($this->lang['type_' . $it['type']]) ? $this->lang['type_' . $it['type']] : $it['type'],
                'installed'    => $it['current_version'],
                'version'      => $it['version'],
                'date'         => $it['date'],
                'date_display' => $this->formatDate($it['date']),
            );
        }
        $out['when'] = $this->lang['catalog_updated'] . ': ' . $this->formatDate((int)$data['updated'], true);
        return $out;
    }

    /**
     * Riga del modulo MyExtras (id, guid, properties), se è attivo e l'utente del manager può eseguirlo
     * (stesse regole di Evo: gruppi sulla 1.4, gruppi e ruoli sulla 3.x). null = niente widget.
     * Per il widget DashboardMyExtras: le properties vanno passate a parseProperties() e poi al costruttore.
     */
    public static function findModule($modx)
    {
        $table = $modx->getFullTableName('site_modules');
        $row = $modx->db->getRow($modx->db->select('id, guid, properties', $table, "guid='myextras7b3e2f91c0d84a5e' AND disabled=0", 'id DESC', 1));
        if (!$row) {
            $row = $modx->db->getRow($modx->db->select('id, guid, properties', $table, "name='MyExtras' AND disabled=0", 'id DESC', 1));
        }
        if (!$row) {
            return null;
        }
        if (isset($_SESSION['mgrRole']) && (int)$_SESSION['mgrRole'] === 1) {
            return $row;
        }
        $id = (int)$row['id'];
        $model = '\EvolutionCMS\Models\SiteModule';
        if (class_exists($model) && method_exists($model, 'scopeWithoutProtected')) {
            // Evo 3.x: gruppi e, dalla 3.5, ruoli
            foreach ($model::query()->select('site_modules.id')->withoutProtected()->get() as $m) {
                if ((int)$m->id === $id) {
                    return $row;
                }
            }
            return null;
        }
        // Evo 1.4: nessun gruppo collegato = tutti
        $rs = $modx->db->select('mg.member', $modx->getFullTableName('site_module_access') . ' sma LEFT JOIN '
            . $modx->getFullTableName('member_groups') . " mg ON mg.user_group = sma.usergroup AND mg.member='" . (int)$modx->getLoginUserID() . "'",
            "sma.module='{$id}'");
        $groups = 0;
        while ($r = $modx->db->getRow($rs)) {
            $groups++;
            if (!empty($r['member'])) {
                return $row;
            }
        }
        return $groups ? null : $row;
    }

    /** Stringa tradotta del modulo (usata anche dal widget DashboardMyExtras) */
    public function text($key)
    {
        return isset($this->lang[$key]) ? $this->lang[$key] : $key;
    }

    /** Indirizzo del modulo; su Evo 3.x con il token CSRF, che la 3.5 richiede anche per aprirlo con un link */
    public function moduleUrl($id)
    {
        $t = $this->evoCsrfToken();
        return 'index.php?a=112&id=' . (int)$id . ($t !== '' ? '&_token=' . rawurlencode($t) : '');
    }

    /**
     * Installazione da catalogo.
     * method=fast  → POST AJAX, risposta JSON, installer veloce
     * altrimenti   → GET in un iframe, redirect all'installer con opzioni ("Installa con opzioni" nei dettagli)
     */
    private function actionInstall()
    {
        $fast = (isset($_REQUEST['method']) && $_REQUEST['method'] === 'fast');
        $what = '';
        $fail = function ($msg) use ($fast, &$what) {
            // gli errori finiscono sempre nel registro di sistema, anche con "Write installs to the system log" = 0
            $this->logError('install' . ($what !== '' ? ' ' . $what : ''), $msg);
            if ($fast) {
                $this->json(array('result' => false, 'error' => $msg));
            }
            $this->htmlError($msg);
        };

        if (!$this->checkToken()) {
            $fail($this->lang['error_token']);
        }
        $pkgId = isset($_REQUEST['pkg']) ? (string)$_REQUEST['pkg'] : '';
        $ver = isset($_REQUEST['ver']) ? (string)$_REQUEST['ver'] : '';
        $what = trim($pkgId . ' ' . $ver);
        $found = $this->catalog->findVersion($pkgId, $ver);
        if (!$found) {
            $fail($this->lang['error_not_in_catalog']);
        }
        list($pkg, $version) = $found;
        if (!empty($pkg['private']) && $this->hidePrivate()) {
            $fail($this->lang['error_not_in_catalog']);
        }
        $what = $pkg['title'] . ' ' . $version['version'];

        $inst = new MyExtrasInstaller(MYX_WORK, $this->cfg['copy_dirs'], $this->cfg['copy_all']);
        if (!$inst->begin()) {
            $fail(implode("\n", $inst->errors));
        }
        $accept = !empty($version['accept']) ? $version['accept'] : 'application/octet-stream, application/zip, */*';
        if (!$this->http->downloadZip($version['file'], $inst->zipPath(), $accept)) {
            $err = $this->http->describeError();
            $inst->cleanup();
            $fail($this->lang['error_download'] . ': ' . $err);
        }
        $inst->folders = $this->foldersChoice();
        if (!$inst->verifySha256(isset($version['sha256']) ? $version['sha256'] : '') || !$inst->unpack()) {
            if ($inst->ask) {
                $inst->cleanup();
                if ($fast) {
                    $this->json($this->askFolders($inst, $pkg['title']));
                }
                $this->htmlAskFolders($inst, $pkg['title']);
            }
            $err = implode("\n", $inst->errors);
            $inst->cleanup();
            $fail($err);
        }

        $noElements = !$inst->hasElements();
        if (!$fast && !$noElements) {
            // installer con opzioni: l'esito lo mostra l'installer; si registra il pacchetto scaricato
            $this->logInfo($what . ' (' . $version['file'] . ')');
            header('Location: ' . $this->modx->config['site_url'] . MYX_URL . 'installer/index.php?action=options');
            exit;
        }
        $res = myextras_run_fast_installer(MYX_PATH . 'installer');
        $inst->cleanup();
        if ($res['errors']) {
            $this->logError('install ' . $what, trim(strip_tags(str_replace(array('</p>', '<br />', '<br>'), "\n", $res['output']))));
        } else {
            $this->logInfo($what . ' (' . $version['file'] . ')');
        }
        if (!$fast) {
            // pacchetto senza elementi (solo file): niente finestra delle opzioni vuota, solo l'esito
            $this->htmlResult($res['errors'] ? '' : MyExtrasLang::t('files_installed', $what, $inst->copied),
                $res['errors'] ? trim(strip_tags(str_replace(array('</p>', '<br />', '<br>'), "\n", $res['output']))) : '');
        }
        $this->json(array(
            'result'  => $res['errors'] == 0,
            'error'   => $res['errors'] ? trim(strip_tags(str_replace(array('</p>', '<br />', '<br>'), "\n", $res['output']))) : '',
            'title'   => $pkg['title'],
            'version' => $version['version'],
        ));
    }

    /**
     * Anteprima della disinstallazione: scarica il pacchetto della versione installata (o l'ultima) e ne elenca
     * componenti presenti nel manager e file presenti nel sito. Se l'archivio non si scarica, si ripiega sul solo
     * elemento indicato da tipo e name_in_evo. L'elenco resta in sessione: la rimozione accetta solo quello.
     */
    private function actionUninstallPreview()
    {
        if (!$this->checkToken()) {
            $this->json(array('result' => false, 'error' => $this->lang['error_token']));
        }
        $pkg = $this->findPackage(isset($_REQUEST['pkg']) ? (string)$_REQUEST['pkg'] : '');
        if (!$pkg || (!empty($pkg['private']) && $this->hidePrivate())) {
            $this->json(array('result' => false, 'error' => $this->lang['error_not_in_catalog']));
        }
        $checkType = $pkg['element_type'] !== '' ? $pkg['element_type'] : $pkg['type'];
        $plural = array('snippet' => 'snippets', 'plugin' => 'plugins', 'module' => 'modules', 'chunk' => 'chunks',
            'template' => 'templates', 'tv' => 'tvs');
        $installed = $this->installedVersions();
        $cur = isset($plural[$checkType]) && isset($installed[$plural[$checkType]][$pkg['name_in_evo']])
            ? (string)$installed[$plural[$checkType]][$pkg['name_in_evo']] : '';
        $version = $pkg['versions'][0];
        foreach ($pkg['versions'] as $v) {
            if ($cur !== '' && (string)$v['version'] === $cur) {
                $version = $v;
                break;
            }
        }

        $un = new MyExtrasUninstaller($this->modx, $this->cfg['copy_dirs']);
        $components = array();
        $files = array();
        $other = array();
        $fromPackage = false;
        $zip = MYX_WORK . 'uninstall.zip';
        @unlink($zip);
        $accept = !empty($version['accept']) ? $version['accept'] : 'application/octet-stream, application/zip, */*';
        if ($this->http->downloadZip($version['file'], $zip, $accept)) {
            $read = $un->readZip($zip);
            if ($read) {
                $components = $read['components'];
                $files = $read['files'];
                foreach (MyExtrasUninstaller::groupOther($read['other']) as $g) {
                    $other[] = array('name' => $g['name'], 'files' => sprintf($this->lang['folders_files'], $g['n']));
                }
                $fromPackage = true;
            }
        }
        @unlink($zip);
        if (!$fromPackage && isset($plural[$checkType]) && $pkg['name_in_evo'] !== '') {
            $components = array(array($checkType, $pkg['name_in_evo']));
        }
        $list = $un->describe($components);
        $files = $fromPackage ? $un->existingFiles($files) : array();
        $_SESSION['myextras_uninstall'] = array(
            'pkg'        => $pkg['id'],
            'title'      => $pkg['title'],
            'components' => array_map(function ($c) { return $c['key']; }, $list),
            'files'      => $files,
        );
        $this->json(array(
            'result'       => true,
            'title'        => $pkg['title'],
            'version'      => $version['version'],
            'from_package' => $fromPackage,
            'components'   => $list,
            'files'        => $files,
            'other'        => $other,
        ));
    }

    /** Disinstallazione: solo componenti e file dell'ultima anteprima di questo extra */
    private function actionUninstall()
    {
        $prev = isset($_SESSION['myextras_uninstall']) ? $_SESSION['myextras_uninstall'] : null;
        $pkgId = isset($_REQUEST['pkg']) ? (string)$_REQUEST['pkg'] : '';
        $what = 'uninstall ' . ($prev ? $prev['title'] : $pkgId);
        if (!$this->checkToken() || !$prev || $prev['pkg'] !== $pkgId) {
            $this->logError($what, $this->lang['error_token']);
            $this->json(array('result' => false, 'error' => $this->lang['error_token']));
        }
        $want = isset($_REQUEST['components']) ? (array)$_REQUEST['components'] : array();
        $wantFiles = isset($_REQUEST['files']) ? (array)$_REQUEST['files'] : array();
        $components = array();
        foreach ($want as $k) {
            if (in_array((string)$k, $prev['components'], true)) {
                $components[] = explode('|', (string)$k, 2);
            }
        }
        $files = array_values(array_intersect($prev['files'], array_map('strval', $wantFiles)));
        unset($_SESSION['myextras_uninstall']);
        if (!$components && !$files) {
            $this->json(array('result' => false, 'error' => $this->lang['uninst_nothing']));
        }
        $un = new MyExtrasUninstaller($this->modx, $this->cfg['copy_dirs']);
        $slug = preg_replace('/[^a-z0-9_-]+/i', '-', $prev['pkg']);
        $backup = !empty($_REQUEST['backup']) ? MYX_WORK . 'backup/' . date('Ymd-His') . '-' . $slug : '';
        $res = $un->remove($components, $files, $backup);
        $summary = $prev['title'] . ': ' . implode(', ', $res['removed'])
            . ($res['files'] ? ' + ' . $res['files'] . ' file' : '') . ($res['backup'] !== '' ? ' (backup: ' . $res['backup'] . ')' : '');
        if ($res['errors'] || $res['skipped']) {
            $this->logError($what, $summary . "\n" . implode("\n", array_merge($res['skipped'], $res['errors'])));
        } else {
            $this->logInfo('uninstall ' . $summary);
        }
        $this->json(array('result' => empty($res['errors']), 'removed' => $res['removed'], 'skipped' => $res['skipped'],
            'files' => $res['files'], 'errors' => $res['errors'], 'backup' => $res['backup']));
    }

    /**
     * README dell'extra in HTML: README.md del repository GitHub (raw, fuori dal limite API) o il file indicato dal
     * catalogo JSON. Markdown convertito con Parsedown, HTML ripulito (solo tag e attributi innocui), link e
     * immagini relativi riscritti verso la fonte. Cache su file di 6 ore.
     */
    private function actionReadme()
    {
        if (!$this->checkToken()) {
            $this->json(array('result' => false, 'error' => $this->lang['error_token']));
        }
        $pkg = $this->findPackage(isset($_REQUEST['pkg']) ? (string)$_REQUEST['pkg'] : '');
        if (!$pkg || (!empty($pkg['private']) && $this->hidePrivate())) {
            $this->json(array('result' => false, 'error' => $this->lang['error_not_in_catalog']));
        }
        $this->releaseSession(); // il README può richiedere qualche secondo
        $urls = array();
        if (strpos($pkg['source'], 'github:') === 0) {
            $repo = substr($pkg['source'], 7);
            $raw = MyExtrasGithubSource::$raw . '/' . $repo . '/HEAD/';
            foreach (array('README.md', 'readme.md', 'Readme.md', 'README.MD') as $f) {
                $urls[] = array($raw . $f, $raw, 'https://github.com/' . $repo . '/blob/HEAD/');
            }
        } elseif (!empty($pkg['readme'])) {
            $base = preg_replace('#[^/]*$#', '', strtok($pkg['readme'], '?#'));
            $urls[] = array($pkg['readme'], $base, $base);
        } elseif (($repo = MyExtrasGithubSource::githubRepo(isset($pkg['homepage']) ? $pkg['homepage'] : '')) !== '') {
            // catalogo JSON senza "readme": README del repository GitHub indicato in homepage
            $raw = MyExtrasGithubSource::$raw . '/' . $repo . '/HEAD/';
            foreach (array('README.md', 'readme.md', 'Readme.md', 'README.MD') as $f) {
                $urls[] = array($raw . $f, $raw, 'https://github.com/' . $repo . '/blob/HEAD/');
            }
        }
        if (!$urls) {
            $this->json(array('result' => false, 'error' => $this->lang['readme_missing']));
        }
        $cache = MYX_WORK . 'readme-' . md5($pkg['id'] . '|' . $urls[0][0]) . '.html';
        if (is_file($cache) && filemtime($cache) > time() - 6 * 3600 && empty($_REQUEST['refresh'])) {
            $this->json(array('result' => true, 'title' => $pkg['title'], 'html' => file_get_contents($cache)));
        }
        $md = null;
        foreach ($urls as $u) {
            $md = $this->http->get($u[0], "text/plain, text/markdown, */*");
            if ($md !== null && $md !== '') {
                break;
            }
        }
        if ($md === null || $md === '') {
            $this->json(array('result' => false, 'error' => $this->lang['readme_missing']));
        }
        if (!class_exists('Parsedown')) {
            require_once MYX_PATH . 'classes/lib/Parsedown.php';
        }
        $pd = new Parsedown();
        $html = self::cleanReadme($pd->text($md), $u[1], $u[2]);
        @file_put_contents($cache, $html);
        $this->json(array('result' => true, 'title' => $pkg['title'], 'html' => $html));
    }

    /**
     * Note dell'ultima release in HTML (pulsante "Release notes"). Dal catalogo: release GitHub o campo "notes" dei
     * cataloghi JSON. Per un catalogo JSON senza note e con homepage su GitHub: la release di GitHub con quel numero
     * (o l'ultima), una richiesta API, cache di 6 ore. Markdown e HTML trattati come per il README.
     */
    private function actionNotes()
    {
        if (!$this->checkToken()) {
            $this->json(array('result' => false, 'error' => $this->lang['error_token']));
        }
        $pkg = $this->findPackage(isset($_REQUEST['pkg']) ? (string)$_REQUEST['pkg'] : '');
        if (!$pkg || (!empty($pkg['private']) && $this->hidePrivate())) {
            $this->json(array('result' => false, 'error' => $this->lang['error_not_in_catalog']));
        }
        $version = isset($pkg['versions'][0]['version']) ? (string)$pkg['versions'][0]['version'] : '';
        $repo = strpos($pkg['source'], 'github:') === 0 ? substr($pkg['source'], 7)
            : MyExtrasGithubSource::githubRepo(isset($pkg['homepage']) ? $pkg['homepage'] : '');
        $base = $repo !== '' ? 'https://github.com/' . $repo . '/blob/HEAD/' : '';
        $raw = $repo !== '' ? MyExtrasGithubSource::$raw . '/' . $repo . '/HEAD/' : '';
        $md = isset($pkg['notes']) ? trim((string)$pkg['notes']) : '';
        if ($md === '' && strpos($pkg['source'], 'json:') === 0 && $repo !== '') {
            $cache = MYX_WORK . 'notes-' . md5($pkg['id'] . '|' . $version . '|' . MYX_VERSION) . '.html';
            if (is_file($cache) && filemtime($cache) > time() - 6 * 3600) {
                $this->json(array('result' => true, 'version' => $version, 'html' => file_get_contents($cache)));
            }
            $this->releaseSession();
            $list = $this->http->getJson(MyExtrasGithubSource::$api . '/repos/' . $repo . '/releases?per_page=30');
            if (is_array($list)) {
                foreach ($list as $rel) {
                    if (!empty($rel['draft'])) {
                        continue;
                    }
                    $same = MyExtrasGithubSource::cleanVersion((string)$rel['tag_name']) === $version;
                    if ($same || $md === '') {
                        $md = trim((string)$rel['body']);
                    }
                    if ($same) {
                        break;
                    }
                }
            }
        }
        if ($md === '') {
            $this->json(array('result' => false, 'error' => $this->lang['notes_missing']));
        }
        if (!class_exists('Parsedown')) {
            require_once MYX_PATH . 'classes/lib/Parsedown.php';
        }
        $pd = new Parsedown();
        // niente modalità sicura: l'HTML scritto nelle note si vede come su GitHub, ripulito da cleanReadme()
        $html = self::cleanReadme($pd->text($md), $raw, $base);
        if (isset($cache)) {
            @file_put_contents($cache, $html);
        }
        $this->json(array('result' => true, 'version' => $version, 'html' => $html));
    }

    /** HTML del README: tag e attributi ammessi, niente script o eventi, URL relativi resi assoluti */
    public static function cleanReadme($html, $rawBase, $linkBase)
    {
        if (!class_exists('DOMDocument') || trim($html) === '') {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }
        $allowed = array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'del',
            'code', 'pre', 'blockquote', 'ul', 'ol', 'li', 'a', 'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
            'div', 'span', 'sup', 'sub', 'kbd', 'details', 'summary', 'picture', 'source');
        $attrs = array('href', 'src', 'srcset', 'alt', 'title', 'width', 'height', 'align', 'colspan', 'rowspan', 'class');
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="myx-readme-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $abs = function ($url, $base) {
            $url = trim($url);
            if ($url === '' || $url[0] === '#' || preg_match('#^(https?:|mailto:|data:image/)#i', $url)) {
                return $url;
            }
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || strpos($url, '//') === 0) {
                return '';   // javascript:, vbscript:, ecc.
            }
            return $base . ltrim(preg_replace('#^\./#', '', $url), '/');
        };
        $walk = function ($node) use (&$walk, $allowed, $attrs, $abs, $rawBase, $linkBase) {
            for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
                $child = $node->childNodes->item($i);
                if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                    $node->removeChild($child);
                    continue;
                }
                if ($child->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }
                $tag = strtolower($child->nodeName);
                if (in_array($tag, array('script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta'), true)) {
                    $node->removeChild($child);
                    continue;
                }
                $walk($child);
                if (!in_array($tag, $allowed, true)) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
                for ($a = $child->attributes->length - 1; $a >= 0; $a--) {
                    $name = strtolower($child->attributes->item($a)->nodeName);
                    if (!in_array($name, $attrs, true)) {
                        $child->removeAttribute($child->attributes->item($a)->nodeName);
                    }
                }
                if ($child->hasAttribute('src')) {
                    $child->setAttribute('src', $abs($child->getAttribute('src'), $rawBase));
                }
                if ($child->hasAttribute('srcset')) {
                    $child->removeAttribute('srcset');
                }
                if ($tag === 'a') {
                    $href = $abs($child->getAttribute('href'), $linkBase);
                    $child->setAttribute('href', $href === '' ? '#' : $href);
                    if ($href !== '' && $href[0] !== '#') {
                        $child->setAttribute('target', '_blank');
                        $child->setAttribute('rel', 'noopener');
                    }
                }
            }
        };
        $root = $doc->getElementById('myx-readme-root');
        if (!$root) {
            return '';
        }
        $walk($root);
        $out = '';
        foreach ($root->childNodes as $c) {
            $out .= $doc->saveHTML($c);
        }
        return $out;
    }

    private function findPackage($id)
    {
        $data = $this->catalog->load(false);
        foreach ($data['packages'] as $p) {
            if ($p['id'] === $id) {
                return $p;
            }
        }
        return null;
    }

    private function actionInstallFile()
    {
        $name = isset($_FILES['install_file']['name']) ? basename((string)$_FILES['install_file']['name']) : '';
        $fail = function ($msg) use ($name) {
            $this->logError('upload' . ($name !== '' ? ' ' . $name : ''), strip_tags(str_replace('<br>', "\n", $msg)));
            die($msg);
        };
        if (!$this->cfg['allow_upload']) {
            $fail($this->lang['error_upload_disabled']);
        }
        // POST oltre post_max_size: PHP scarta $_POST e $_FILES, quindi anche il token (prima: "token scaduto")
        $sent = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        $tooBig = function () use ($fail, $sent) {
            $fail(sprintf($this->lang['error_upload_size'], self::formatBytes($sent), self::formatBytes($this->uploadLimit())));
        };
        if (empty($_POST) && empty($_FILES) && $sent > 0 && $this->uploadLimit() > 0 && $sent > $this->uploadLimit()) {
            $tooBig();
        }
        if (!$this->checkToken()) {
            $fail($this->lang['error_token']);
        }
        if (isset($_FILES['install_file']['error']) && in_array($_FILES['install_file']['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
            $tooBig();
        }
        if (empty($_FILES['install_file']) || $_FILES['install_file']['error'] !== UPLOAD_ERR_OK) {
            $fail($this->lang['error_upload']);
        }
        if (strtolower(pathinfo($_FILES['install_file']['name'], PATHINFO_EXTENSION)) !== 'zip') {
            $fail('Only ZIP files allowed');
        }
        $inst = new MyExtrasInstaller(MYX_WORK, $this->cfg['copy_dirs'], $this->cfg['copy_all']);
        $inst->folders = $this->foldersChoice();
        if (!$inst->begin() || !move_uploaded_file($_FILES['install_file']['tmp_name'], $inst->zipPath()) || !$inst->unpack()) {
            if ($inst->ask) {
                $inst->cleanup();
                $this->json($this->askFolders($inst, $name));
            }
            $err = $inst->errors ? implode('<br>', array_map('htmlspecialchars', $inst->errors)) : $this->lang['error_upload'];
            $inst->cleanup();
            $fail($err);
        }
        $res = myextras_run_fast_installer(MYX_PATH . 'installer');
        $inst->cleanup();
        if ($res['errors']) {
            $this->logError('upload ' . $name, trim(strip_tags(str_replace(array('</p>', '<br />', '<br>'), "\n", $res['output']))));
        } else {
            $this->logInfo('upload ' . $name);
        }
        die($res['errors'] ? $res['output'] : $this->lang['install_file_success']);
    }

    // ------------------------------------------------------------------ helper

    /** Risposta sulle cartelle fuori da quelle consentite */
    private function foldersChoice()
    {
        $c = isset($_REQUEST['folders']) ? (string)$_REQUEST['folders'] : '';
        return $c === 'allowed' ? $c : '';
    }

    /** Avviso per store.js: niente è stato ancora copiato nel sito */
    private function askFolders(MyExtrasInstaller $inst, $title)
    {
        $list = array();
        foreach ($inst->outside as $name => $n) {
            $list[] = array('name' => $name . '/', 'files' => sprintf($this->lang['folders_files'], $n));
        }
        return array(
            'result'  => false,
            'ask'     => 'folders',
            'title'   => $title,
            'folders' => $list,
            'allowed' => implode(', ', array_map(function ($d) { return trim($d, '/\\ ') . '/'; }, $this->cfg['copy_dirs'])),
            'error'   => sprintf($this->lang['folders_intro'], implode(', ', array_column($list, 'name'))),
        );
    }

    /** Lo stesso avviso nella finestra dell'installer con opzioni */
    private function htmlAskFolders(MyExtrasInstaller $inst, $title)
    {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        $q = $this->askFolders($inst, $title);
        $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $items = '';
        foreach ($q['folders'] as $f) {
            $items .= '<li><strong>' . $e($f['name']) . '</strong> (' . $e($f['files']) . ')</li>';
        }
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>MyExtras</title><link rel="stylesheet" type="text/css" href="'
            . $e($this->modx->config['site_url'] . MYX_URL . 'installer/style.css?v=' . MYX_VERSION) . '"></head>'
            . '<body class="myx-inst' . (myextras_theme_class($this->modx) === 'darkness' ? ' darkness' : '') . '"><div class="myx-inst-wrap" style="border-top-width:0">'
            . '<h2>' . $e($title) . '</h2><p>' . $e($this->lang['folders_text']) . '</p><ul>' . $items . '</ul><p>' . $e($this->lang['folders_hint']) . '</p>'
            . '<p><button type="button" class="myx-btn-light" onclick="location.href=location.href.replace(/&amp;folders=[^&amp;]*/, \'\')+\'&amp;folders=allowed\'">' . $e(sprintf($this->lang['folders_allowed'], $q['allowed'])) . '</button> '
            . '<button type="button" class="myx-btn-light" onclick="parent.jQuery.fancybox.close()">' . $e($this->lang['uninst_cancel']) . '</button></p></div></body></html>';
        exit;
    }

    /** Dimensione massima di un upload in byte (il minore tra upload_max_filesize e post_max_size; 0 = nessun limite) */
    private function uploadLimit()
    {
        $limit = 0;
        foreach (array('upload_max_filesize', 'post_max_size') as $k) {
            $v = self::iniBytes((string)ini_get($k));
            if ($v > 0 && ($limit === 0 || $v < $limit)) {
                $limit = $v;
            }
        }
        return $limit;
    }

    /** "8M", "512K", "1G" → byte */
    private static function iniBytes($v)
    {
        $v = trim($v);
        if ($v === '' || !preg_match('/^(\d+(?:\.\d+)?)\s*([kmg]?)/i', $v, $m)) {
            return 0;
        }
        $n = (float)$m[1];
        switch (strtolower($m[2])) {
            case 'g': $n *= 1024;
            // no break
            case 'm': $n *= 1024;
            // no break
            case 'k': $n *= 1024;
        }
        return (int)$n;
    }

    private static function formatBytes($b)
    {
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
    }

    /** Installazione riuscita nel registro di sistema (parametro "Write installs to the system log") */
    private function logInfo($msg)
    {
        if ($this->cfg['install_log']) {
            $this->modx->logEvent(0, 1, 'MyExtras: ' . $msg, 'MyExtras');
        }
    }

    /** Errore nel registro di sistema: sempre */
    private function logError($what, $msg)
    {
        $this->modx->logEvent(0, 3, 'MyExtras: ' . $what . ' failed' . "\n" . $msg, 'MyExtras');
    }


    /** Versioni installate, lette dal <strong>x.y</strong> nella descrizione (come lo Store originale). */
    private function installedVersions()
    {
        $out = array();
        // tipo => tabella, colonna del nome (l'installer scrive la versione come <strong>x.y</strong> nella descrizione)
        $tables = array(
            'snippets'  => array('site_snippets', 'name'),
            'plugins'   => array('site_plugins', 'name'),
            'modules'   => array('site_modules', 'name'),
            'chunks'    => array('site_htmlsnippets', 'name'),
            'templates' => array('site_templates', 'templatename'),
            'tvs'       => array('site_tmplvars', 'name'),
        );
        foreach ($tables as $t => $def) {
            $out[$t] = array();
            // l'installer, aggiornando un plugin, disattiva la copia vecchia e ne inserisce una nuova con lo stesso
            // nome: vale la copia attiva più recente (ordine per id, le disattivate solo se non ce n'è una attiva)
            $hasDisabled = in_array($t, array('plugins', 'modules'), true);
            $cols = $def[1] . ' AS name, description' . ($hasDisabled ? ', disabled' : '');
            $rs = $this->modx->db->select($cols, $this->modx->getFullTableName($def[0]), '', 'id ASC');
            if (!$rs) {
                continue;
            }
            $active = array();
            while ($row = $this->modx->db->getRow($rs)) {
                $on = !$hasDisabled || empty($row['disabled']);
                if (!$on && !empty($active[$row['name']])) {
                    continue;
                }
                // anche la versione installata senza "v" iniziale (@version v1.2 → 1.2)
                $out[$t][$row['name']] = preg_match('#<strong>(.*?)</strong>#s', (string)$row['description'], $m)
                    ? MyExtrasGithubSource::cleanVersion(strip_tags($m[1])) : '';
                if ($on) {
                    $active[$row['name']] = true;
                }
            }
        }
        return $out;
    }

    /**
     * Data nel formato scelto in Evo ("Formato data": dd-mm-YYYY, mm/dd/YYYY, YYYY/mm/dd), con toDateFormat()
     * di Evo 1.4 e 3.x. $value: 'AAAA-MM-GG' oppure timestamp. Valori vuoti o non validi → ''.
     */
    private function formatDate($value, $withTime = false)
    {
        if (is_int($value)) {
            $ts = $value;
        } else {
            $value = (string)$value;
            // mezzogiorno: un eventuale scostamento orario del server non cambia il giorno
            $ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? strtotime($value . ' 12:00:00') : false;
        }
        if (!$ts) {
            return '';
        }
        if (method_exists($this->modx, 'toDateFormat')) {
            $s = (string)$this->modx->toDateFormat($ts, $withTime ? '' : 'dateOnly');
            return $withTime ? preg_replace('/:\d{2}$/', '', $s) : $s; // senza secondi
        }
        return date($withTime ? 'd-m-Y H:i' : 'd-m-Y', $ts);
    }

    private function token()
    {
        if (empty($_SESSION['myextras_token'])) {
            $_SESSION['myextras_token'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['myextras_token'];
    }

    /**
     * Evolution 3.x: il manager (Laravel) rifiuta i POST senza "_token" = $_SESSION['_token'].
     * Sulla 1.4 csrf_token() non esiste e la stringa resta vuota.
     */
    private function evoCsrfToken()
    {
        if (!function_exists('csrf_token')) {
            return '';
        }
        try {
            return (string)csrf_token();
        } catch (Exception $e) {
            return '';
        }
    }

    private function checkToken()
    {
        $sent = isset($_REQUEST['token']) ? (string)$_REQUEST['token'] : '';
        return $sent !== '' && !empty($_SESSION['myextras_token']) && hash_equals($_SESSION['myextras_token'], $sent);
    }

    private function sourcesInfo()
    {
        $c = $this->cfg;
        $L = $this->lang;
        $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        if ($c['sources_display'] === 'hidden') {
            return '';
        }
        if ($c['sources_display'] !== 'filter') {
            // elenco semplice delle fonti configurate, senza filtro
            $rows = array();
            foreach ($c['github_users'] as $u) {
                $rows[] = 'GitHub: ' . $h($u) . ($c['github_topic'] !== '' ? ' <small>(topic: ' . $h($c['github_topic']) . ')</small>' : '');
            }
            if ($c['show_private']) {
                $rows[] = 'GitHub: <em>' . $h($L[$c['private_only'] ? 'private_repos_only' : 'private_repos']) . '</em>';
            }
            foreach ($c['github_repos'] as $r) {
                $rows[] = 'GitHub: ' . $h($r);
            }
            foreach ($c['json_sources'] as $j) {
                $rows[] = 'JSON: ' . $h($j);
            }
            return $rows ? '<li>' . implode('</li><li>', $rows) . '</li>' : '<li><em>' . $L['no_sources'] . '</em></li>';
        }
        // riga cliccabile = filtro per fonte (store.js); niente link esterni, l'indirizzo completo è nel title
        $row = function ($key, $label, $title, $extra = '', $group = '') use ($h) {
            return '<li class="myx-src-row" data-src="' . $h($key) . '" data-parent="' . $group . '"><a href="#" class="myx-src"'
                . ($title !== '' ? ' title="' . $h($title) . '"' : '') . '>' . $label . '</a>'
                . $extra . ' <span class="myx-src-count"></span></li>';
        };
        $groups = array();

        // 1) utenti / organizzazioni (e repository privati)
        $rows = array();
        foreach ($c['github_users'] as $u) {
            $rows[] = $row('owner:' . strtolower($u), $h($u), 'https://github.com/' . rawurlencode($u),
                $c['github_topic'] !== '' ? ' <small>(topic: ' . $h($c['github_topic']) . ')</small>' : '', 'users');
        }
        if ($c['show_private']) {
            $rows[] = '<li class="myx-src-note" data-parent="users"><em>' . $h($L[$c['private_only'] ? 'private_repos_only' : 'private_repos']) . '</em></li>';
        }
        if ($rows) {
            $groups['users'] = array($L['src_users'], $rows);
        }

        // 2) Extra repositories, per proprietario; quelli di un utente già elencato stanno nella sua riga
        $users = array_map('strtolower', $c['github_users']);
        $byOwner = array();
        foreach ($c['github_repos'] as $r) {
            $parts = explode('/', $r, 2);
            if (count($parts) < 2 || in_array(strtolower($parts[0]), $users, true)) {
                continue;
            }
            $o = strtolower($parts[0]);
            if (!isset($byOwner[$o])) {
                $byOwner[$o] = array('name' => $parts[0], 'repos' => array());
            }
            $byOwner[$o]['repos'][] = $parts[1];
        }
        $rows = array();
        foreach ($byOwner as $o => $g) {
            $rows[] = $row('owner:' . $o, $h($g['name']), 'https://github.com/' . rawurlencode($g['name']),
                ' <small>(' . $h(implode(', ', $g['repos'])) . ')</small>', 'repos');
        }
        if ($rows) {
            $groups['repos'] = array($L['src_repos'], $rows);
        }

        // 3) cataloghi JSON
        $rows = array();
        foreach ($c['json_sources'] as $j) {
            $label = preg_match('#^https?://([^/]+)#i', $j, $m) ? preg_replace('/^www\./i', '', $m[1]) : $j;
            $rows[] = $row('json:' . $j, $h($label), $j, '', 'json');
        }
        if ($rows) {
            $groups['json'] = array($L['src_json'], $rows);
        }

        if (!$groups) {
            return '<li><em>' . $L['no_sources'] . '</em></li>';
        }
        $html = '<li class="myx-src-row myx-src-all active" data-src=""><a href="#" class="myx-src">' . $h($L['all_sources']) . '</a> <span class="myx-src-count"></span></li>';
        foreach ($groups as $id => $g) {
            // gruppo: filtra tutte le sue fonti; la freccia apre/chiude l'elenco, sempre chiuso all'apertura
            // stato iniziale già nell'HTML (classi), così non dipende dagli stili del tema del manager
            $closed = true;
            $kids = implode('', $g[1]);
            if ($closed) {
                $kids = str_replace('<li class="', '<li class="myx-src-hidden ', $kids);
            }
            $html .= '<li class="myx-src-row myx-src-group' . ($closed ? ' is-closed' : '') . '" data-src="group:' . $id . '" data-group="' . $id . '">'
                . '<span class="myx-src-toggle"><i class="fa fa-caret-down"></i></span>'
                . '<a href="#" class="myx-src">' . $h($g[0]) . '</a> <span class="myx-src-count"></span></li>'
                . $kids;
        }
        return $html;
    }

    /**
     * Lingua del manager → codice del file in lang/.
     * Evo 1.4 usa nomi ("italian", "russian-UTF8"), Evo 3 codici ("it", "ru").
     */
    public static function langCode($lang)
    {
        $lang = strtolower(trim((string)$lang));
        $map = array(
            'english' => 'en', 'english-british' => 'en', 'italian' => 'it', 'german' => 'de',
            'spanish' => 'es', 'spanish-utf8' => 'es', 'francais' => 'fr', 'francais-utf8' => 'fr',
            'nederlands' => 'nl', 'nederlands-utf8' => 'nl', 'russian' => 'ru', 'russian-utf8' => 'ru',
            'ukrainian' => 'uk',
        );
        if (isset($map[$lang])) {
            return $map[$lang];
        }
        return preg_match('/^([a-z]{2})(?:[-_]|$)/', $lang, $m) ? $m[1] : 'en';
    }

    private function loadLang()
    {
        $_Lang = array();
        include MYX_PATH . 'lang/en.php';
        $code = self::langCode(isset($this->modx->config['manager_language']) ? $this->modx->config['manager_language'] : 'en');
        if ($code !== 'en' && is_file(MYX_PATH . 'lang/' . $code . '.php')) {
            include MYX_PATH . 'lang/' . $code . '.php'; // sovrascrive le chiavi tradotte
        }
        $this->lang = $_Lang;
        MyExtrasLang::$s = $_Lang;
    }

    /** Stringhe usate da store.js */
    private function jsLang()
    {
        $keys = array('install', 'reinstall', 'update', 'installed', 'installed2', 'alert_overwrite', 'more', 'version',
            'date', 'author', 'downloads', 'homepage', 'no_packages', 'loading', 'install_error', 'install_ok', 'catalog_updated',
            'from_cache', 'type_snippet', 'type_plugin', 'type_module', 'type_bundle', 'type_theme', 'install_options', 'install_options_hint', 'type_other', 'type_chunk', 'type_template', 'type_tv', 'updating_catalog',
            'favorites', 'featured', 'installed_version', 'source', 'close', 'all_sources', 'src_users', 'src_repos', 'src_json', 'new_extras', 'all_types', 'also_in', 'uninstall', 'uninst_title', 'uninst_intro', 'uninst_preparing', 'uninst_no_archive', 'uninst_components', 'uninst_none', 'uninst_copies', 'uninst_files', 'uninst_remove_files', 'uninst_files_hint', 'uninst_confirm', 'uninst_cancel', 'uninst_tv_used', 'uninst_tpl_used', 'uninst_tv_confirm', 'uninst_nothing', 'uninst_done', 'uninst_skipped', 'uninst_backup', 'uninst_make_backup', 'uninst_failed', 'readme', 'readme_missing', 'loading', 'install_favorites', 'install_favorites_confirm', 'install_favorites_skipped', 'install_favorites_none', 'install_favorites_done', 'readonly_notice', 'error_upload_size', 'release_notes', 'notes_missing', 'folders_text', 'folders_hint', 'folders_allowed', 'folders_skipped', 'uninst_other', 'uninst_other_hint');
        $out = array();
        foreach ($keys as $k) {
            $out[$k] = isset($this->lang[$k]) ? $this->lang[$k] : $k;
        }
        return $out;
    }

    private function json(array $data)
    {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data);
        exit;
    }

    /** Esito nella finestra dell'installer con opzioni, per i pacchetti senza elementi da scegliere */
    private function htmlResult($ok, $error)
    {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        $e = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>MyExtras</title></head>'
            . '<body style="font-family:sans-serif;font-size:14px;padding:16px 56px 28px 20px;margin:0;line-height:1.45">'
            . ($ok !== '' ? '<p style="color:#3c763d;font-weight:bold;font-size:15px;margin:0">' . $e($ok) . '</p>' : '')
            . ($error !== '' ? '<h3 style="color:#c00;margin-top:0">' . $e($this->lang['install_error']) . '</h3><pre style="white-space:pre-wrap">' . $e($error) . '</pre>' : '')
            . '</body></html>'; // si chiude con la X della finestra
        exit;
    }

    private function htmlError($msg)
    {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($this->lang['install_error']) . '</title></head>'
            . '<body style="font-family:sans-serif;padding:20px"><h3 style="color:#c00">' . htmlspecialchars($this->lang['install_error']) . '</h3><pre style="white-space:pre-wrap">'
            . htmlspecialchars($msg) . '</pre><p><a href="javascript:parent.jQuery.fancybox.close();">OK</a></p></body></html>';
        exit;
    }
}

/**
 * Esegue l'installer veloce originale (instprocessor-fast.php) in uno scope isolato,
 * così le sue variabili ($errors, $installPath, $modulePath…) non si mescolano a quelle del modulo.
 */
function myextras_run_fast_installer($installerDir)
{
    $modx = function_exists('evolutionCMS') ? evolutionCMS() : $GLOBALS['modx'];
    $cwd = getcwd();
    chdir($installerDir);
    $errors = 0;
    ob_start();
    require $installerDir . '/instprocessor-fast.php';
    $output = ob_get_clean();
    chdir($cwd);
    return array('errors' => (int)$errors, 'output' => $output);
}

/**
 * Classe del tema del manager per il <body> (''/lightness/light/dark/darkness): prima la scelta fatta dall'utente
 * con il pulsante del manager (cookie MODX_themeMode), poi l'impostazione di sistema manager_theme_mode.
 * Usata anche dall'installer con opzioni (installer/index.php).
 */
function myextras_theme_class($modx)
{
    $modes = array(1 => 'lightness', 2 => 'light', 3 => 'dark', 4 => 'darkness');
    // cookie del pulsante del tema: EVO_themeMode da Evo 3.5, MODX_themeMode nelle versioni precedenti
    $m = isset($_COOKIE['EVO_themeMode']) ? (int)$_COOKIE['EVO_themeMode']
        : (isset($_COOKIE['MODX_themeMode']) ? (int)$_COOKIE['MODX_themeMode'] : 0);
    if (!isset($modes[$m])) {
        $m = isset($modx->config['manager_theme_mode']) ? (int)$modx->config['manager_theme_mode'] : 0;
    }
    return isset($modes[$m]) ? $modes[$m] : '';
}
