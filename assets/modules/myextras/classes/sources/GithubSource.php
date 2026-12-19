<?php
/**
 * Sorgente GitHub: legge i repository di uno o più utenti/organizzazioni
 * (filtrati per topic) e/o un elenco esplicito owner/repo.
 *
 * Per ogni repository:
 *  - manifest facoltativo "evo-extra.json" nella root del branch predefinito
 *  - versioni = release pubblicate (asset .zip se presente, altrimenti archivio del tag)
 *    in mancanza di release: i tag; in mancanza di tag: il branch predefinito (se abilitato)
 */
class MyExtrasGithubSource
{
    const MANIFEST = 'evo-extra.json';

    /** Indirizzi base (modificabili solo per test o GitHub Enterprise) */
    public static $api = 'https://api.github.com';
    public static $raw = 'https://raw.githubusercontent.com';
    public static $web = 'https://github.com';

    private $http;
    private $users;
    private $repos;
    private $topic;
    private $includeBranches;
    private $maxVersions;

    private $includePrivate;
    private $favoriteTopic;
    /** Aggiornamento manuale: parametro "myx" sui manifest letti da raw.githubusercontent.com (cache CDN ~5 min) */
    public $cacheBust = false;
    /** Avvisi che non accorciano la durata della cache (es. repository indicato senza versioni) */
    public $notices = array();

    public function __construct(MyExtrasHttp $http, array $users, array $repos, $topic, $includeBranches, $maxVersions = 10, $includePrivate = false, $favoriteTopic = '')
    {
        $this->favoriteTopic = strtolower(trim((string)$favoriteTopic));
        $this->includePrivate = (bool)$includePrivate;
        $this->http = $http;
        $this->users = $users;
        $this->repos = $repos;
        $this->topic = strtolower(trim((string)$topic));
        $this->includeBranches = (bool)$includeBranches;
        $this->maxVersions = max(1, (int)$maxVersions);
    }

    /**
     * @param array $errors  messaggi d'errore (per riferimento)
     * @param array $previous pacchetti della cache precedente, indicizzati per id: usati se un repo fallisce
     * @return array|null pacchetti normalizzati; null se la sorgente è del tutto irraggiungibile
     */
    public function fetch(array &$errors, array $previous = array())
    {
        $repoInfos = array();
        $anyOk = false;

        foreach ($this->users as $user) {
            $list = $this->listUserRepos($user);
            if ($list === null) {
                $errors[] = 'GitHub (' . $user . '): ' . $this->http->describeError();
                continue;
            }
            $anyOk = true;
            foreach ($list as $r) {
                if (!empty($r['archived']) || !empty($r['disabled'])) {
                    continue;
                }
                if ($this->topic !== '') {
                    $topics = isset($r['topics']) ? array_map('strtolower', (array)$r['topics']) : array();
                    if (!in_array($this->topic, $topics, true)) {
                        continue;
                    }
                }
                $repoInfos[strtolower($r['full_name'])] = array('info' => $r, 'needManifest' => $this->topic === '');
            }
        }

        // Repository privati dell'account del token (show_private)
        if ($this->includePrivate) {
            if (!$this->http->hasToken()) {
                $errors[] = MyExtrasLang::t('err_private_no_token');
            } else {
                $own = $this->listOwnPrivateRepos();
                if ($own === null) {
                    $errors[] = 'GitHub (private): ' . $this->http->describeError();
                } else {
                    $anyOk = true;
                    $owners = array_map('strtolower', $this->users);
                    foreach ($own as $r) {
                        if (empty($r['private']) || !empty($r['archived']) || !empty($r['disabled'])) {
                            continue;
                        }
                        // con github_users impostato, solo i privati di quegli account
                        if ($owners && !in_array(strtolower($r['owner']['login']), $owners, true)) {
                            continue;
                        }
                        if ($this->topic !== '') {
                            $topics = isset($r['topics']) ? array_map('strtolower', (array)$r['topics']) : array();
                            if (!in_array($this->topic, $topics, true)) {
                                continue;
                            }
                        }
                        $repoInfos[strtolower($r['full_name'])] = array('info' => $r, 'needManifest' => $this->topic === '');
                    }
                }
            }
        }

        foreach ($this->repos as $full) {
            $key = strtolower($full);
            if (isset($repoInfos[$key])) {
                $repoInfos[$key]['needManifest'] = false;
                continue;
            }
            $r = $this->http->getJson(self::$api . '/repos/' . $this->path($full));
            if ($r === null) {
                $errors[] = 'GitHub (' . $full . '): ' . ($this->http->lastCode == 404
                    ? MyExtrasLang::t($this->http->hasToken() ? 'err_repo_not_found_token' : 'err_repo_not_found')
                    : $this->http->describeError());
                $id = self::makeId($full);
                if (isset($previous[$id])) {
                    $repoInfos[$key] = array('stale' => $previous[$id]);
                }
                continue;
            }
            $anyOk = true;
            $repoInfos[$key] = array('info' => $r, 'needManifest' => false);
        }

        if (!$anyOk && empty($repoInfos)) {
            return null;
        }

        // repository indicati esplicitamente (Extra repositories, preferiti owner/repo): se vengono scartati lo si dice
        $explicitRepos = array_map('strtolower', $this->repos);
        $packages = array();
        foreach ($repoInfos as $entry) {
            if (isset($entry['stale'])) {
                $packages[] = $entry['stale'];
                continue;
            }
            $explicit = in_array(strtolower($entry['info']['full_name']), $explicitRepos, true);
            $pkg = $this->buildPackage($entry['info'], $entry['needManifest'], $errors, $explicit);
            if ($pkg === null) {
                $id = self::makeId($entry['info']['full_name']);
                if (isset($previous[$id])) {
                    $packages[] = $previous[$id];
                }
                continue;
            }
            if ($pkg !== false) {
                $packages[] = $pkg;
            }
        }
        return $packages;
    }

    public static function makeId($fullName)
    {
        return 'gh-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($fullName)), '-');
    }

    // ------------------------------------------------------------------

    private function path($full)
    {
        return implode('/', array_map('rawurlencode', explode('/', $full, 2)));
    }

    private function listUserRepos($user)
    {
        $all = array();
        for ($page = 1; $page <= 5; $page++) {
            $url = self::$api . '/users/' . rawurlencode($user) . '/repos?per_page=100&type=owner&sort=pushed&page=' . $page;
            $list = $this->http->getJson($url);
            if ($list === null) {
                return $page === 1 ? null : $all;
            }
            $all = array_merge($all, $list);
            if (count($list) < 100) {
                break;
            }
        }
        return $all;
    }

    /** Repository privati accessibili con il token (solo quelli di cui l'utente del token è proprietario). */
    private function listOwnPrivateRepos()
    {
        $all = array();
        for ($page = 1; $page <= 5; $page++) {
            $url = self::$api . '/user/repos?per_page=100&visibility=private&affiliation=owner&sort=pushed&page=' . $page;
            $list = $this->http->getJson($url);
            if ($list === null) {
                return $page === 1 ? null : $all;
            }
            $all = array_merge($all, $list);
            if (count($list) < 100) {
                break;
            }
        }
        return $all;
    }

    private function readManifest(array $r)
    {
        $full = $r['full_name'];
        $branch = isset($r['default_branch']) ? $r['default_branch'] : 'main';
        if (!empty($r['private'])) {
            $body = $this->http->get(self::$api . '/repos/' . $this->path($full) . '/contents/' . self::MANIFEST
                . '?ref=' . rawurlencode($branch), 'application/vnd.github.raw');
        } else {
            $body = $this->http->get(self::$raw . '/' . $this->path($full) . '/'
                . rawurlencode($branch) . '/' . self::MANIFEST . ($this->cacheBust ? '?myx=' . time() : ''), 'text/plain');
        }
        if ($body === null) {
            return $this->http->lastCode == 404 ? array() : null;
        }
        $m = json_decode($body, true);
        return is_array($m) ? $m : array();
    }

    /**
     * @return array|false|null  array = pacchetto; false = da escludere; null = errore (usa cache)
     */
    private function buildPackage(array $r, $needManifest, array &$errors, $explicit = false)
    {
        $full = $r['full_name'];
        $branch = isset($r['default_branch']) ? $r['default_branch'] : 'main';
        $private = !empty($r['private']);

        $manifest = $this->readManifest($r);
        if ($manifest === null) {
            $errors[] = 'GitHub (' . $full . ' manifest): ' . $this->http->describeError();
            $manifest = array();
        }
        if ($needManifest && empty($manifest)) {
            return false; // senza topic, sono considerati extra solo i repo con evo-extra.json
        }
        if (isset($manifest['hidden']) && self::toBool($manifest['hidden'])) {
            return false;
        }

        $preferAsset = isset($manifest['asset']) ? (string)$manifest['asset'] : '';
        $versions = array();
        $downloads = 0;

        // 1) release
        $releases = $this->http->getJson(self::$api . '/repos/' . $this->path($full) . '/releases?per_page=' . min(100, $this->maxVersions * 2));
        if ($releases === null) {
            $errors[] = 'GitHub (' . $full . ' release): ' . $this->http->describeError();
            return null;
        }
        foreach ($releases as $rel) {
            if (!empty($rel['draft'])) {
                continue;
            }
            $tag = (string)$rel['tag_name'];
            $file = '';
            $accept = '';
            foreach ((array)$rel['assets'] as $asset) {
                $downloads += (int)$asset['download_count'];
                $isZip = substr(strtolower($asset['name']), -4) === '.zip';
                $match = $preferAsset !== '' ? fnmatch($preferAsset, $asset['name']) : $isZip;
                if ($file === '' && $match) {
                    if ($private) {
                        $file = $asset['url'];               // API: richiede token + Accept octet-stream
                        $accept = 'application/octet-stream';
                    } else {
                        $file = $asset['browser_download_url'];
                    }
                }
            }
            if ($file === '') {
                $file = $this->archiveUrl($full, $tag, $private);
            }
            $versions[] = array(
                'version'    => self::cleanVersion($tag),
                'label'      => self::cleanVersion($tag) . (!empty($rel['prerelease']) ? ' (pre)' : ''),
                'date'       => substr((string)$rel['published_at'], 0, 10),
                'file'       => $file,
                'accept'     => $accept,
                'prerelease' => !empty($rel['prerelease']),
            );
        }

        // 2) tag
        if (empty($versions)) {
            $tags = $this->http->getJson(self::$api . '/repos/' . $this->path($full) . '/tags?per_page=' . min(100, $this->maxVersions * 2));
            if ($tags === null) {
                $errors[] = 'GitHub (' . $full . ' tag): ' . $this->http->describeError();
                return null;
            }
            foreach ($tags as $t) {
                $versions[] = array(
                    'version' => self::cleanVersion($t['name']),
                    'label'   => self::cleanVersion($t['name']),
                    'date'    => '',
                    'file'    => $this->archiveUrl($full, $t['name'], $private),
                    'accept'  => '',
                );
            }
            usort($versions, function ($a, $b) {
                return version_compare($b['version'], $a['version']);
            });
        }

        // 3) branch predefinito
        if (empty($versions) && ($this->includeBranches || !empty($manifest['version']))) {
            $v = !empty($manifest['version']) ? (string)$manifest['version'] : 'dev-' . $branch;
            $versions[] = array(
                'version' => $v,
                'label'   => $v . ' (' . $branch . ')',
                'date'    => substr((string)$r['pushed_at'], 0, 10),
                'file'    => $this->archiveUrl($full, $branch, $private, true),
                'accept'  => '',
            );
        }

        if (empty($versions)) {
            if ($explicit) {
                $this->notices[] = 'GitHub (' . $full . '): ' . MyExtrasLang::t('notice_no_versions');
            }
            return false;
        }
        $versions = array_slice($versions, 0, $this->maxVersions);

        $image = isset($manifest['image']) ? trim((string)$manifest['image']) : '';
        if ($image !== '' && !preg_match('#^https?://#i', $image)) {
            $image = self::$raw . '/' . $this->path($full) . '/' . rawurlencode($branch) . '/' . ltrim($image, '/');
        }
        if ($image !== '' && !self::usableUrl($image)) {
            $image = '';
        }
        $typeLabel = '';
        $type = self::normalizeType(isset($manifest['type']) ? $manifest['type'] : '', $typeLabel);
        if ($image === '' && isset($r['owner']['avatar_url'])) {
            $image = $r['owner']['avatar_url'];
        }

        return array(
            'id'           => self::makeId($full),
            'source'       => 'github:' . $full,
            'title'        => isset($manifest['name']) ? (string)$manifest['name'] : $r['name'],
            'description'  => isset($manifest['description']) ? (string)$manifest['description'] : (string)$r['description'],
            'type'         => $type,
            'name_in_evo'  => self::nameInEvo($manifest, isset($manifest['name']) ? (string)$manifest['name'] : $r['name']),
            'element_type' => (isset($manifest['element_type']) && ($et = self::normalizeType($manifest['element_type'])) !== 'other') ? $et : '',
            'category'     => !empty($manifest['category']) ? (string)$manifest['category'] : $typeLabel,
            'author'       => isset($manifest['author']) ? (string)$manifest['author'] : $r['owner']['login'],
            'homepage'     => $r['html_url'],
            'private'      => !empty($r['private']),
            'image'        => $image,
            // ripiego se l'immagine del manifest non si carica nel browser
            'avatar'       => isset($r['owner']['avatar_url']) ? (string)$r['owner']['avatar_url'] : '',
            'downloads'    => $downloads ?: '',
            'stars'        => (int)$r['stargazers_count'],
            'key'          => $full,
            'featured'     => isset($manifest['featured']) && self::toBool($manifest['featured']),
            'favorite'     => (isset($manifest['favorite']) && self::toBool($manifest['favorite']))
                || ($this->favoriteTopic !== '' && in_array($this->favoriteTopic, array_map('strtolower', isset($r['topics']) ? (array)$r['topics'] : array()), true)),
            'versions'     => $versions,
        );
    }

    private function archiveUrl($full, $ref, $private, $isBranch = false)
    {
        if ($private || $this->http->hasToken()) {
            // passa dall'API: funziona anche per i repository privati (con token)
            return self::$api . '/repos/' . $this->path($full) . '/zipball/' . rawurlencode($ref);
        }
        $kind = $isBranch ? 'heads' : 'tags';
        return self::$web . '/' . $this->path($full) . '/archive/refs/' . $kind . '/' . rawurlencode($ref) . '.zip';
    }

    /** "name_in_evo" (nuovo) oppure "name_in_modx" (formato dello Store originale) */
    public static function nameInEvo(array $m, $default)
    {
        if (!empty($m['name_in_evo'])) {
            return (string)$m['name_in_evo'];
        }
        if (!empty($m['name_in_modx'])) {
            return (string)$m['name_in_modx'];
        }
        return (string)$default;
    }

    /**
     * Tipo dal manifest o dal catalogo: accetta maiuscole e plurali ("Plugins" → plugin).
     * Valori che non sono un tipo (es. "Widgets", "MultiTVs") → 'other'; il valore originale
     * viene restituito in $label perché possa fare da categoria se l'extra non ne ha una.
     */
    /** owner/repo da un URL github.com/owner/repo (homepage dei cataloghi JSON), altrimenti '' */
    public static function githubRepo($url)
    {
        return preg_match('~^https?://(?:www\.)?github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?(?:[?#].*)?$~i', trim((string)$url), $m)
            ? $m[1] . '/' . $m[2] : '';
    }

    public static function normalizeType($raw, &$label = null)
    {
        $label = trim((string)$raw);
        $t = strtolower($label);
        $map = array(
            'snippet' => 'snippet', 'snippets' => 'snippet', 'plugin' => 'plugin', 'plugins' => 'plugin',
            'module' => 'module', 'modules' => 'module', 'bundle' => 'bundle', 'bundles' => 'bundle',
            // "package" (fino alla 1.6.0) resta accettato: in Evo 3.5 indica i pacchetti Composer, qui i misti sono "bundle"
            'package' => 'bundle', 'packages' => 'bundle',
            'chunk' => 'chunk', 'chunks' => 'chunk', 'template' => 'template', 'templates' => 'template',
            'tv' => 'tv', 'tvs' => 'tv', 'template variable' => 'tv', 'template variables' => 'tv',
            'other' => 'other', '' => 'other',
        );
        if (isset($map[$t])) {
            $label = '';
            return $map[$t];
        }
        return 'other';
    }

    /** URL utilizzabile: http(s), con dominio e con un percorso (scarta "https://" o "https://sito.it/"). */
    public static function usableUrl($url)
    {
        $url = trim((string)$url);
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);
        $path = (string)parse_url($url, PHP_URL_PATH);
        return !empty($host) && trim($path, '/') !== '';
    }

    /**
     * Data → AAAA-MM-GG, così l'ordinamento per data (confronto tra stringhe) è corretto.
     * Accetta AAAA-MM-GG e AAAA/MM/GG, GG-MM-AAAA, GG/MM/AAAA e GG.MM.AAAA (giorno prima del mese, come in
     * Europa e nei TV data di Evo), con o senza ora, timestamp Unix e date in inglese ("11 Dec 2026").
     * Valori non riconosciuti → '' (l'extra va in fondo nell'ordinamento per data).
     */
    public static function normalizeDate($raw)
    {
        $s = trim((string)$raw);
        if ($s === '') {
            return '';
        }
        $ok = function ($y, $m, $d) {
            return checkdate((int)$m, (int)$d, (int)$y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : '';
        };
        if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})(?:$|[ T])#', $s, $m)) {
            return $ok($m[1], $m[2], $m[3]);
        }
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})(?:$|[ T])#', $s, $m)) {
            return $ok($m[3], $m[2], $m[1]);
        }
        if (preg_match('#^\d{9,11}$#', $s)) {
            return date('Y-m-d', (int)$s);
        }
        if (preg_match('#[a-z]#i', $s) && ($ts = strtotime($s)) !== false) {
            return date('Y-m-d', $ts);
        }
        return '';
    }

    /**
     * Valore sì/no da manifest o catalogo: false per false, null, 0, "", "0", "false", "no", "off", "n"
     * (maiuscole ignorate); true per qualsiasi altro valore (true, 1, "1", "true", "yes", "si", il valore di un TV checkbox…).
     */
    public static function toBool($v)
    {
        if (is_bool($v)) {
            return $v;
        }
        if ($v === null || is_array($v)) {
            return !empty($v);
        }
        return !in_array(strtolower(trim((string)$v)), array('', '0', 'false', 'no', 'off', 'n'), true);
    }

    /** Aggiunge il parametro "myx" (anti-cache) a un URL, con ? o & secondo il caso. */
    public static function bustUrl($url)
    {
        $hash = '';
        if (($p = strpos($url, '#')) !== false) {
            $hash = substr($url, $p);
            $url = substr($url, 0, $p);
        }
        return $url . (strpos($url, '?') === false ? '?' : '&') . 'myx=' . time() . $hash;
    }

    public static function cleanVersion($v)
    {
        // "v1.2", "v 1.2", "V.1.2" → "1.2" (es. @version v 1.4.1 nel .tpl di WidgetManager)
        $v = trim((string)$v);
        return preg_match('/^[vV][\s.]*(?=\d)/', $v, $m) ? substr($v, strlen($m[0])) : $v;
    }
}
