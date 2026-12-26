<?php
/**
 * MyExtrasCatalog — unisce le sorgenti, gestisce la cache su file
 * e prepara il JSON per l'interfaccia del modulo.
 */
class MyExtrasCatalog
{
    /**
     * Formato dei dati in cache: aumentarlo quando i pacchetti hanno campi nuovi (es. "notes"), così un catalogo salvato
     * da un pacchetto precedente con lo stesso numero di versione viene ricostruito.
     */
    const CACHE_FORMAT = 2;

    private $cfg;
    private $http;
    private $cacheFile;

    public function __construct(array $cfg, MyExtrasHttp $http, $cacheDir)
    {
        $this->cfg = $cfg;
        $this->http = $http;
        $this->cacheFile = rtrim($cacheDir, '/\\') . '/catalog.json';
    }

    /** Impronta della configurazione delle sorgenti: se cambia, la cache non vale più. */
    private function fingerprint()
    {
        $c = $this->cfg;
        return md5(json_encode(array(
            defined('MYX_VERSION') ? MYX_VERSION : '',
            self::CACHE_FORMAT,
            $c['github_users'], $c['github_repos'], $c['github_topic'], $c['include_branches'],
            $c['json_sources'], $c['max_versions'], $this->http->hasToken(), !empty($c['show_private']), !empty($c['private_only']),
            $this->favoriteRepos(), isset($c['favorite_topic']) ? $c['favorite_topic'] : '',
        )));
    }

    private function readCache()
    {
        if (!is_file($this->cacheFile)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($this->cacheFile), true);
        if (!is_array($data) || !isset($data['fingerprint']) || $data['fingerprint'] !== $this->fingerprint()) {
            return null;
        }
        return $data;
    }

    /**
     * @return array ['packages' => [...], 'errors' => [...], 'updated' => ts, 'cached' => bool]
     */
    public function load($refresh = false)
    {
        $cache = $this->readCache();
        // limite API GitHub ancora attivo: niente richieste, si usa la cache (anche con "Aggiorna catalogo")
        if ($cache && !empty($cache['limited_until']) && (int)$cache['limited_until'] > time()) {
            $this->http->limitedUntil = (int)$cache['limited_until'];
            $cache['errors'] = array($this->http->limitMessage());
            $cache['cached'] = true;
            return $cache;
        }
        if (!$refresh && $cache && !$this->isExpired($cache)) {
            $cache['cached'] = true;
            return $cache;
        }

        $previous = array();
        if ($cache) {
            foreach ($cache['packages'] as $p) {
                $previous[$p['id']] = $p;
            }
        }

        // i messaggi prodotti da qui in poi finiscono nella cache condivisa: salvati come chiave + parametri
        $wasDeferred = MyExtrasLang::$deferred;
        MyExtrasLang::$deferred = true;
        try {
            return $this->fetchAndSave($previous, (bool)$refresh);
        } finally {
            MyExtrasLang::$deferred = $wasDeferred;
        }
    }

    /** @param bool $bust aggiornamento manuale: scavalca le cache intermedie (CDN, cache del sito del catalogo) */
    private function fetchAndSave(array $previous, $bust = false)
    {

        $errors = array();
        $packages = array();
        $sources = array();

        // i preferiti owner/repo che non sono già in catalogo vengono letti come repository aggiuntivi
        $repos = $this->cfg['github_repos'];
        $known = array_map('strtolower', $repos);
        foreach ($this->favoriteRepos() as $fav) {
            if (!in_array(strtolower($fav), $known, true)) {
                $repos[] = $fav;
                $known[] = strtolower($fav);
            }
        }
        if (!empty($this->cfg['github_users']) || !empty($repos) || !empty($this->cfg['show_private'])) {
            $gh = new MyExtrasGithubSource(
                $this->http,
                $this->cfg['github_users'],
                $repos,
                $this->cfg['github_topic'],
                $this->cfg['include_branches'],
                $this->cfg['max_versions'],
                !empty($this->cfg['show_private']),
                isset($this->cfg['favorite_topic']) ? $this->cfg['favorite_topic'] : '',
                !empty($this->cfg['private_only'])
            );
            $gh->cacheBust = $bust;
            $sources[] = $gh;
        }
        foreach ($this->cfg['json_sources'] as $i => $loc) {
            $js = new MyExtrasJsonSource($this->http, $loc, $i + 1);
            $js->cacheBust = $bust;
            $sources[] = $js;
        }
        if (empty($sources)) {
            $errors[] = MyExtrasLang::t('err_no_sources');
        }

        $notices = array();
        foreach ($sources as $src) {
            $list = $src->fetch($errors, $previous);
            if (!empty($src->notices)) {
                $notices = array_merge($notices, $src->notices);
            }
            if ($list === null) {
                // sorgente irraggiungibile: conserva i pacchetti che aveva in cache
                $prefix = $src instanceof MyExtrasGithubSource ? 'github:' : 'json:';
                foreach ($previous as $p) {
                    if (strpos($p['source'], $prefix) === 0) {
                        $packages[$p['id']] = $p;
                    }
                }
                continue;
            }
            foreach ($list as $p) {
                if (isset($packages[$p['id']])) {
                    continue; // primo arrivato vince
                }
                $packages[$p['id']] = $p;
            }
        }

        uasort($packages, function ($a, $b) {
            return strcasecmp($a['title'], $b['title']);
        });

        // con il limite raggiunto ogni repository darebbe lo stesso errore: un solo messaggio
        if ($this->http->isLimited()) {
            $errors = array_merge(array($this->http->limitMessage()), array_filter($errors, function ($e) {
                return strpos($e, MyExtrasLang::t('err_rate_limit')) === false;
            }));
        }
        $data = array(
            'fingerprint'   => $this->fingerprint(),
            'updated'       => time(),
            'packages'      => array_values($packages),
            'errors'        => array_values(array_unique($errors)),
            'notices'       => array_values(array_unique($notices)), // mostrati con gli errori, senza error_ttl
            'limited_until' => $this->http->limitedUntil,
        );
        if (!is_dir(dirname($this->cacheFile))) {
            @mkdir(dirname($this->cacheFile), 0755, true);
        }
        @file_put_contents($this->cacheFile, json_encode($data), LOCK_EX);
        $data['cached'] = false;
        return $data;
    }

    /** Voci di "favorites" in formato owner/repo (le altre sono id di pacchetti JSON). */
    private function favoriteRepos()
    {
        $out = array();
        foreach (isset($this->cfg['favorites']) ? (array)$this->cfg['favorites'] : array() as $f) {
            if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $f)) {
                $out[] = $f;
            }
        }
        return $out;
    }

    /** Durata della cache: cache_ttl, oppure error_ttl se l'ultimo aggiornamento ha avuto errori. */
    private function isExpired(array $cache)
    {
        $ttl = max(60, (int)$this->cfg['cache_ttl']);
        if (!empty($cache['errors'])) {
            $ttl = min($ttl, max(60, (int)(isset($this->cfg['error_ttl']) ? $this->cfg['error_ttl'] : 300)));
        }
        return (time() - (int)$cache['updated']) >= $ttl;
    }

    /**
     * Catalogo in cache così com'è, senza richieste di rete (per auto_refresh = background/manual).
     * 'stale' = la cache è scaduta e conviene aggiornarla.
     * @return array|null null se non c'è ancora una cache valida
     */
    public function peek()
    {
        $cache = $this->readCache();
        if (!$cache) {
            return null;
        }
        $cache['cached'] = true;
        if (!empty($cache['limited_until']) && (int)$cache['limited_until'] > time()) {
            // limite API attivo: aggiornare adesso sarebbe inutile
            $this->http->limitedUntil = (int)$cache['limited_until'];
            $cache['errors'] = array($this->http->limitMessage());
            $cache['stale'] = false;
            return $cache;
        }
        $cache['stale'] = $this->isExpired($cache);
        return $cache;
    }

    /** Cerca pacchetto e versione nel catalogo in cache (mai dati dal client). */
    public function findVersion($pkgId, $version)
    {
        $data = $this->load(false);
        foreach ($data['packages'] as $p) {
            if ($p['id'] !== $pkgId) {
                continue;
            }
            foreach ($p['versions'] as $v) {
                if ($version === '' || (string)$v['version'] === (string)$version) {
                    return array($p, $v);
                }
            }
            return null;
        }
        return null;
    }

    /**
     * Struttura per store.js: categorie + elenco, con stato installazione calcolato lato server.
     * @param array $installed ['snippets' => [name => version], 'plugins' => ..., 'modules' => ...]
     */
    public function toClient(array $data, array $installed, array $lang)
    {
        $items = array();
        $cats = array();
        $favs = array_map('strtolower', isset($this->cfg['favorites']) ? (array)$this->cfg['favorites'] : array());
        // "Novità": ultima versione rilasciata negli ultimi N giorni (0 = categoria disattivata)
        $newDays = isset($this->cfg['new_days']) ? (int)$this->cfg['new_days'] : 30;
        $newSince = $newDays > 0 ? date('Y-m-d', time() - $newDays * 86400) : '';
        $avatarMode = isset($this->cfg['missing_image']) && $this->cfg['missing_image'] === 'avatar';
        foreach ($data['packages'] as $p) {
            if ($p['type'] === 'package') {
                $p['type'] = 'bundle'; // catalogo in cache creato prima della 1.6.1
            }
            // GithubSource mette l'avatar del proprietario come immagine quando il manifest non ne ha una
            $avatar = isset($p['avatar']) ? (string)$p['avatar'] : '';
            $ownImage = ($p['image'] !== '' && $p['image'] !== $avatar) ? (string)$p['image'] : '';
            $isFav = !empty($p['favorite']) || (isset($p['key']) && in_array(strtolower($p['key']), $favs, true));
            $latest = $p['versions'][0]['version'];
            $checkType = $p['element_type'] !== '' ? $p['element_type'] : $p['type'];
            $map = array('snippet' => 'snippets', 'plugin' => 'plugins', 'module' => 'modules',
                'chunk' => 'chunks', 'template' => 'templates', 'tv' => 'tvs');
            $current = '';
            $state = 'pack_install';
            if (isset($map[$checkType]) && isset($installed[$map[$checkType]][$p['name_in_evo']])) {
                $current = (string)$installed[$map[$checkType]][$p['name_in_evo']];
                $state = self::isOlder($current, $p['versions']) ? 'pack_update' : 'pack_reinstall';
            }
            // senza categoria: "Uncategorized", non il tipo (il tipo ha il suo filtro; categoria e filtro davano
            // conteggi diversi con lo stesso nome, es. "Modules")
            if ($p['category'] !== '') {
                $catTitle = $p['category'];
                $catId = 'c-' . substr(md5(mb_strtolower($catTitle, 'UTF-8')), 0, 8);
            } else {
                $catTitle = isset($lang['uncategorized']) ? $lang['uncategorized'] : 'Uncategorized';
                $catId = 'uncategorized';
            }
            if (!isset($cats[$catId])) {
                $cats[$catId] = array('id' => $catId, 'title' => $catTitle, 'count' => 0);
            }
            $cats[$catId]['count']++;

            $versions = array();
            foreach ($p['versions'] as $v) {
                $versions[] = array('version' => $v['version'], 'label' => $v['label'], 'date' => $v['date']);
            }
            $items[] = array(
                'id'              => $p['id'],
                'cat'             => $catId,
                'title'           => $p['title'],
                'description'     => $p['description'],
                'type'            => $p['type'],
                'author'          => $p['author'],
                'homepage'        => $p['homepage'],
                // README: dal repository GitHub, oppure dal campo "readme" dei cataloghi JSON
                'has_readme'      => strpos((string)$p['source'], 'github:') === 0 || !empty($p['readme'])
                    || MyExtrasGithubSource::githubRepo(isset($p['homepage']) ? $p['homepage'] : '') !== '',
                // note dell'ultima release: dal catalogo (GitHub, campo "notes" dei JSON) o, per i JSON, dal repository
                // GitHub indicato in homepage (lette al clic)
                'has_notes'       => !empty($p['notes']) || (strpos((string)$p['source'], 'json:') === 0
                    && MyExtrasGithubSource::githubRepo(isset($p['homepage']) ? $p['homepage'] : '') !== ''),
                // immagine propria; senza: avatar del proprietario ("Missing image" = avatar) o immagine del tipo
                'image'           => $ownImage !== '' ? $ownImage : ($avatarMode ? $avatar : ''),
                'avatar'          => $avatarMode && $avatar !== '' && $ownImage !== '' ? $avatar : '',
                'downloads'       => $p['downloads'],
                'version'         => $latest,
                'date'            => $p['versions'][0]['date'],
                'datetime'        => isset($p['versions'][0]['datetime']) && $p['versions'][0]['datetime'] !== ''
                    ? $p['versions'][0]['datetime'] : ($p['versions'][0]['date'] !== '' ? $p['versions'][0]['date'] . ' 00:00:00' : ''),
                'versions'        => $versions,
                'current_version' => $current,
                'cls'             => $state,
                'source'          => $p['source'],
                'favorite'        => $isFav,
                'featured'        => !empty($p['featured']),
                'is_new'          => $newSince !== '' && $p['versions'][0]['date'] !== '' && $p['versions'][0]['date'] >= $newSince,
                // stesso extra in più fonti: stesso tipo e stesso nome nel manager
                'dup_key'         => $p['name_in_evo'] !== '' && isset($map[$checkType])
                    ? $checkType . '|' . mb_strtolower($p['name_in_evo'], 'UTF-8') : '',
            );
        }
        uasort($cats, function ($a, $b) {
            // "Uncategorized" sempre in fondo
            if (($a['id'] === 'uncategorized') !== ($b['id'] === 'uncategorized')) {
                return $a['id'] === 'uncategorized' ? 1 : -1;
            }
            return strcasecmp($a['title'], $b['title']);
        });
        $updates = 0;
        foreach ($items as $it) {
            if ($it['cls'] === 'pack_update') {
                $updates++;
            }
        }
        $categories = array(array('id' => 'all', 'title' => $lang['all'], 'count' => count($items)));
        $favCount = 0;
        foreach ($items as $it) {
            if ($it['favorite']) {
                $favCount++;
            }
        }
        if ($favCount) {
            $categories[] = array('id' => 'favorites', 'title' => $lang['favorites'], 'count' => $favCount);
        }
        // "In evidenza": scelti da chi pubblica il catalogo ("featured": true)
        $featCount = 0;
        foreach ($items as $it) {
            if ($it['featured']) {
                $featCount++;
            }
        }
        if ($featCount) {
            $categories[] = array('id' => 'featured', 'title' => $lang['featured'], 'count' => $featCount);
        }
        // "Novità": automatica, dalla data dell'ultima versione
        $newCount = 0;
        foreach ($items as $it) {
            if ($it['is_new']) {
                $newCount++;
            }
        }
        if ($newCount) {
            $categories[] = array('id' => 'new', 'title' => $lang['new_extras'], 'count' => $newCount,
                'hint' => sprintf($lang['new_period'], $newDays));
        }
        if ($updates) {
            $categories[] = array('id' => 'updates', 'title' => $lang['updates_available'], 'count' => $updates);
        }
        return array(
            'result'     => true,
            'categories' => array_merge($categories, array_values($cats)),
            'items'      => $items,
            'errors'     => array_map(array('MyExtrasLang', 'render'),
                array_merge($data['errors'], isset($data['notices']) ? $data['notices'] : array())),
            'updated'    => (int)$data['updated'], // timestamp: formattato da MyExtras::formatDate()
            'cached'     => !empty($data['cached']),
        );
    }

    private function typeLabel($type, array $lang)
    {
        $k = 'type_' . $type;
        return isset($lang[$k]) ? $lang[$k] : ucfirst($type);
    }

    /**
     * La versione installata è più vecchia dell'ultima? Le versioni sono già dalla più recente per data: se quella
     * installata è nell'elenco conta la posizione (dopo la prima = più vecchia), così una release numerata per errore
     * non nasconde un aggiornamento. Se non c'è, confronto dei numeri come prima.
     */
    public static function isOlder($current, array $versions)
    {
        if ($current === '' || empty($versions)) {
            return false;
        }
        foreach ($versions as $i => $v) {
            if (version_compare($current, (string)$v['version'], '==')) {
                return $i > 0;
            }
        }
        return version_compare($current, (string)$versions[0]['version'], '<');
    }
}
