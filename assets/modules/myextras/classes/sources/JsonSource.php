<?php
/**
 * Sorgente JSON: un catalogo statico (packages.json) pubblicato su un sito
 * o un file locale del sito (percorso relativo alla root, es. assets/files/packages.json).
 *
 * Formato:
 * {
 *   "packages": [
 *     {
 *       "id": "myextras",
 *       "title": "MyExtras",
 *       "type": "module",               // snippet | plugin | module | package (assente = other)
 *       "name_in_evo": "MyExtras",      // (accettato anche "name_in_modx")
 *       "category": "Manager",
 *       "description": "...",
 *       "author": "...",
 *       "image": "https://.../thumb.png",
 *       "homepage": "https://...",
 *       "favorite": true,               // facoltativo: tra i preferiti
 *       "versions": [
 *         { "version": "1.4.2", "date": "2026-12-11", "file": "https://.../myextras-1.4.2.zip", "sha256": "..." }
 *       ]
 *     }
 *   ]
 * }
 */
class MyExtrasJsonSource
{
    private $http;
    private $location;
    private $index;
    /** Aggiornamento manuale: parametro "myx" sull'URL del catalogo per scavalcare le cache del sito / CDN */
    public $cacheBust = false;
    public $notices = array();

    public function __construct(MyExtrasHttp $http, $location, $index)
    {
        $this->http = $http;
        $this->location = trim((string)$location);
        $this->index = (int)$index;
    }

    public function fetch(array &$errors, array $previous = array())
    {
        $isRemote = (bool)preg_match('#^https?://#i', $this->location);
        if ($isRemote) {
            $body = $this->http->get($this->cacheBust ? MyExtrasGithubSource::bustUrl($this->location) : $this->location, 'application/json');
            if ($body === null) {
                $errors[] = MyExtrasLang::t('err_catalog', $this->location, $this->http->describeError());
                return null;
            }
        } else {
            $base = realpath(MODX_BASE_PATH);
            $file = realpath(MODX_BASE_PATH . ltrim($this->location, '/\\'));
            if ($file === false || strpos($file, $base) !== 0 || !is_file($file)) {
                $errors[] = MyExtrasLang::t('err_catalog_local', $this->location);
                return null;
            }
            $body = file_get_contents($file);
        }

        $data = json_decode((string)$body, true);
        if (!is_array($data) || !isset($data['packages']) || !is_array($data['packages'])) {
            $errors[] = MyExtrasLang::t('err_catalog', $this->location, MyExtrasLang::t('err_catalog_format'));
            return null;
        }

        $out = array();
        foreach ($data['packages'] as $i => $p) {
            if (!is_array($p) || empty($p['id']) || empty($p['versions']) || !is_array($p['versions'])) {
                $errors[] = MyExtrasLang::t('err_catalog', $this->location, MyExtrasLang::t('err_catalog_item', $i));
                continue;
            }
            $versions = array();
            foreach ($p['versions'] as $v) {
                if (empty($v['file']) || !isset($v['version'])) {
                    continue;
                }
                $file = (string)$v['file'];
                if (!preg_match('#^https?://#i', $file)) {
                    if (!$isRemote) {
                        continue; // nei cataloghi locali servono URL assoluti
                    }
                    $file = $this->resolve($this->location, $file);
                }
                if (!MyExtrasGithubSource::usableUrl($file)) {
                    continue; // es. "https://" o "" da un campo vuoto
                }
                $versions[] = array(
                    // "v1.2" → "1.2", come per i tag GitHub
                    'version' => MyExtrasGithubSource::cleanVersion($v['version']),
                    'label'   => isset($v['label']) ? (string)$v['label'] : MyExtrasGithubSource::cleanVersion($v['version']),
                    'date'    => MyExtrasGithubSource::normalizeDate(isset($v['date']) ? $v['date'] : ''),
                    'datetime' => MyExtrasGithubSource::normalizeDateTime(isset($v['date']) ? $v['date'] : ''),
                    'file'    => $file,
                    'accept'  => '',
                    'sha256'  => isset($v['sha256']) ? strtolower((string)$v['sha256']) : '',
                    'notes'   => isset($v['notes']) && is_string($v['notes']) ? $v['notes'] : '',
                );
            }
            if (empty($versions)) {
                continue;
            }
            $versions = MyExtrasGithubSource::sortByDate($versions); // per data, se tutte le versioni ne hanno una
            $notes = MyExtrasGithubSource::takeNotes($versions);       // campo "notes" (Markdown) dell'ultima versione
            $typeLabel = '';
            $type = MyExtrasGithubSource::normalizeType(isset($p['type']) ? $p['type'] : '', $typeLabel);
            $image = isset($p['image']) ? trim((string)$p['image']) : '';
            $homepage = isset($p['homepage']) ? trim((string)$p['homepage']) : '';
            $out[] = array(
                'id'           => 'web' . $this->index . '-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($p['id'])), '-'),
                'source'       => 'json:' . $this->location,
                'title'        => isset($p['title']) ? (string)$p['title'] : (string)$p['id'],
                'description'  => isset($p['description']) ? (string)$p['description'] : '',
                'type'         => $type,
                'name_in_evo'  => MyExtrasGithubSource::nameInEvo($p, isset($p['title']) ? (string)$p['title'] : ''),
                'element_type' => (isset($p['element_type']) && ($et = MyExtrasGithubSource::normalizeType($p['element_type'])) !== 'other') ? $et : MyExtrasGithubSource::defaultElement($type),
                'category'     => !empty($p['category']) ? (string)$p['category'] : ($type === 'theme' ? 'Manager Themes' : $typeLabel),
                'author'       => isset($p['author']) ? (string)$p['author'] : '',
                'homepage'     => MyExtrasGithubSource::usableUrl($homepage) ? $homepage : '',
                // README facoltativo (URL di un file Markdown), mostrato dal pulsante README
                'readme'       => isset($p['readme']) && MyExtrasGithubSource::usableUrl(trim((string)$p['readme'])) ? trim((string)$p['readme']) : '',
                'image'        => MyExtrasGithubSource::usableUrl($image) ? $image : '',
                'downloads'    => isset($p['downloads']) ? $p['downloads'] : '',
                'key'          => (string)$p['id'],
                'favorite'     => isset($p['favorite']) && MyExtrasGithubSource::toBool($p['favorite']),
                'featured'     => isset($p['featured']) && MyExtrasGithubSource::toBool($p['featured']),
                'versions'     => $versions,
                'notes'        => $notes,
            );
        }
        return $out;
    }

    private function resolve($baseUrl, $rel)
    {
        if (strpos($rel, '//') === 0) {
            return parse_url($baseUrl, PHP_URL_SCHEME) . ':' . $rel;
        }
        $p = parse_url($baseUrl);
        $root = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if (strpos($rel, '/') === 0) {
            return $root . $rel;
        }
        $dir = isset($p['path']) ? preg_replace('#/[^/]*$#', '/', $p['path']) : '/';
        // normalizza ./ e ../
        $out = array();
        foreach (explode('/', $dir . $rel) as $seg) {
            if ($seg === '..') {
                array_pop($out);
            } elseif ($seg !== '.' && $seg !== '') {
                $out[] = $seg;
            }
        }
        return $root . '/' . implode('/', $out);
    }
}
