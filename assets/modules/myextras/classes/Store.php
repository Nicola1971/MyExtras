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
            'show_private'     => $bool('show_private', false),
            'favorites'        => array_values(array_filter($list('favorites'), function ($f) {
                return (bool)preg_match('#^[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)?$#', $f);
            })),
            'favorite_topic'   => isset($p['favorite_topic']) ? trim((string)$p['favorite_topic']) : 'evo-extra-fav',
            'auto_refresh'     => (isset($p['auto_refresh']) && in_array($p['auto_refresh'], array('background', 'manual', 'auto'), true)) ? $p['auto_refresh'] : 'background',
            'json_sources'     => $list('json_sources'),
            'cache_ttl'        => $int('cache_ttl', 3600),
            'error_ttl'        => max(60, $int('error_ttl', 300)),
            'install_log'      => $bool('install_log', true),
            'new_days'         => max(0, $int('new_days', 30)),
            'max_versions'     => $int('max_versions', 10),
            'copy_dirs'        => $copy ? $copy : array('assets'),
            'ssl_verify'       => $bool('ssl_verify', true),
            'allow_upload'     => $bool('allow_upload', true),
            // riquadro delle fonti: hidden (solo il pulsante di aggiornamento), list (elenco), filter (filtro per fonte)
            'sources_display'  => (isset($p['sources_display']) && in_array($p['sources_display'], array('hidden', 'list', 'filter'), true))
                ? $p['sources_display'] : 'hidden',
            'sort_default'     => (isset($p['sort_default']) && $p['sort_default'] === 'date') ? 'date' : 'name',
        );
    }

    public function handle($action)
    {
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
            'upload_style'   => $this->cfg['allow_upload'] ? '' : 'display:none',
            'sources_info'   => $this->sourcesInfo(),
            'sources_style'  => $this->cfg['sources_display'] === 'hidden' ? 'display:none' : '',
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

    private function actionApi()
    {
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
        $out = $this->catalog->toClient($data, $this->installedVersions(), $this->lang);
        $out['stale'] = !empty($data['stale']);
        // date mostrate nel formato del manager (Configurazione → "Formato data"); 'date' resta AAAA-MM-GG per l'ordinamento
        foreach ($out['items'] as $i => $it) {
            $out['items'][$i]['date_display'] = $this->formatDate($it['date']);
        }
        $out['updated'] = $this->formatDate((int)$out['updated'], true);
        $this->json($out);
    }

    /**
     * Installazione da catalogo.
     * method=fast  → POST AJAX, risposta JSON, installer veloce
     * altrimenti   → GET in un iframe, redirect all'installer con opzioni (tipo "package")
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
        $what = $pkg['title'] . ' ' . $version['version'];

        $inst = new MyExtrasInstaller(MYX_WORK, $this->cfg['copy_dirs']);
        if (!$inst->begin()) {
            $fail(implode("\n", $inst->errors));
        }
        $accept = !empty($version['accept']) ? $version['accept'] : 'application/octet-stream, application/zip, */*';
        if (!$this->http->downloadZip($version['file'], $inst->zipPath(), $accept)) {
            $err = $this->http->describeError();
            $inst->cleanup();
            $fail($this->lang['error_download'] . ': ' . $err);
        }
        if (!$inst->verifySha256(isset($version['sha256']) ? $version['sha256'] : '') || !$inst->unpack()) {
            $err = implode("\n", $inst->errors);
            $inst->cleanup();
            $fail($err);
        }

        if (!$fast) {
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
        $this->json(array(
            'result'  => $res['errors'] == 0,
            'error'   => $res['errors'] ? trim(strip_tags(str_replace(array('</p>', '<br />', '<br>'), "\n", $res['output']))) : '',
            'title'   => $pkg['title'],
            'version' => $version['version'],
        ));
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
        if (!$this->checkToken()) {
            $fail($this->lang['error_token']);
        }
        if (empty($_FILES['install_file']) || $_FILES['install_file']['error'] !== UPLOAD_ERR_OK) {
            $fail($this->lang['error_upload']);
        }
        if (strtolower(pathinfo($_FILES['install_file']['name'], PATHINFO_EXTENSION)) !== 'zip') {
            $fail('Only ZIP files allowed');
        }
        $inst = new MyExtrasInstaller(MYX_WORK, $this->cfg['copy_dirs']);
        if (!$inst->begin() || !move_uploaded_file($_FILES['install_file']['tmp_name'], $inst->zipPath()) || !$inst->unpack()) {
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
                $rows[] = 'GitHub: <em>' . $h($L['private_repos']) . '</em>';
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
            $rows[] = '<li class="myx-src-note" data-parent="users"><em>' . $h($L['private_repos']) . '</em></li>';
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
            'from_cache', 'type_snippet', 'type_plugin', 'type_module', 'type_package', 'type_other', 'type_chunk', 'type_template', 'type_tv', 'updating_catalog',
            'favorites', 'featured', 'installed_version', 'source', 'close', 'all_sources', 'src_users', 'src_repos', 'src_json', 'new_extras', 'all_types', 'also_in', 'install_favorites', 'install_favorites_confirm', 'install_favorites_skipped', 'install_favorites_none', 'install_favorites_done');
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
    $m = isset($_COOKIE['MODX_themeMode']) ? (int)$_COOKIE['MODX_themeMode'] : 0;
    if (!isset($modes[$m])) {
        $m = isset($modx->config['manager_theme_mode']) ? (int)$modx->config['manager_theme_mode'] : 0;
    }
    return isset($modes[$m]) ? $modes[$m] : '';
}
