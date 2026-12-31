<?php
/**
 * MyExtrasUninstaller — disinstallazione degli extras legacy (1.5.9).
 *
 * Gli extras legacy non hanno un vero disinstallatore: si tolgono dal manager gli elementi che l'installer ha
 * creato (letti dai .tpl del pacchetto) e, se richiesto, i file che il pacchetto ha copiato nel sito.
 *  - anteprima: componenti del pacchetto presenti nel manager, avvisi (TV in uso, template usati da documenti),
 *    file del pacchetto presenti nel sito;
 *  - rimozione: copia di sicurezza in assets/cache/myextras/backup/, poi cancellazione.
 * Le cartelle vengono tolte solo se restano vuote e mai ai primi due livelli (es. assets/plugins).
 */
class MyExtrasUninstaller
{
    /** cartella in install/assets => [tipo, tabella, colonna del nome] */
    public static $types = array(
        'snippets'  => array('snippet', 'site_snippets', 'name'),
        'chunks'    => array('chunk', 'site_htmlsnippets', 'name'),
        'plugins'   => array('plugin', 'site_plugins', 'name'),
        'modules'   => array('module', 'site_modules', 'name'),
        'templates' => array('template', 'site_templates', 'templatename'),
        'tvs'       => array('tv', 'site_tmplvars', 'name'),
    );

    private $modx;
    private $copyDirs;

    public function __construct($modx, array $copyDirs)
    {
        $this->modx = $modx;
        $this->copyDirs = array();
        foreach ($copyDirs as $d) {
            $d = trim(str_replace('\\', '/', $d), "/ \t");
            if ($d !== '' && strpos($d, '..') === false && strtolower($d) !== 'install') {
                $this->copyDirs[] = $d;
            }
        }
    }

    // ------------------------------------------------------------------ lettura del pacchetto

    /**
     * Componenti e file di un pacchetto ZIP, senza estrarlo.
     * @return array|null ['components' => [[type, name]], 'files' => [percorsi relativi al sito],
     *                    'other' => [file fuori dalle cartelle consentite, es. manager/: mai cancellati, solo segnalati]]
     */
    public function readZip($zipPath)
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }
        $names = array();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        }
        // radice: '' oppure l'unica cartella che contiene assets/ o install/
        $root = '';
        foreach ($names as $n) {
            if (preg_match('#^(assets|install|manager|core)/#', $n)) {
                $root = '';
                break;
            }
            if ($root === '' && preg_match('#^([^/]+/)(assets|install|manager|core)/#', $n, $m)) {
                $root = $m[1];
            }
        }
        $components = array();
        $files = array();
        $other = array();
        foreach ($names as $n) {
            if ($root !== '' && strpos($n, $root) !== 0) {
                continue;
            }
            $rel = substr($n, strlen($root));
            if ($rel === '' || substr($rel, -1) === '/' || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
                continue;
            }
            if (preg_match('#^install/assets/(snippets|chunks|plugins|modules|templates|tvs)/[^/]+\.tpl$#i', $rel, $m)) {
                $name = self::docblockName((string)$zip->getFromName($n));
                if ($name !== '') {
                    $components[] = array(self::$types[strtolower($m[1])][0], $name);
                }
                continue;
            }
            foreach ($this->copyDirs as $d) {
                if (strpos($rel, $d . '/') === 0) {
                    $files[] = $rel;
                    continue 2;
                }
            }
            $top = strpos($rel, '/') ? substr($rel, 0, strpos($rel, '/')) : '';
            if ($top !== '' && $top[0] !== '.' && strtolower($top) !== 'install' && !in_array(strtolower($top), MyExtrasInstaller::$ignore, true)) {
                $other[] = MyExtrasInstaller::target($top) . substr($rel, strlen($top));
            }
        }
        $zip->close();
        return array('components' => $components, 'files' => $files, 'other' => $other);
    }

    /**
     * File del pacchetto che restano nel sito, raggruppati per cartella: [['name' => 'manager/media/style/Tema/', 'n' => 200]]
     * Per ogni cartella principale si indica la parte di percorso comune a tutti i file.
     */
    public static function groupOther(array $files)
    {
        $groups = array();
        foreach ($files as $f) {
            if (is_file(MODX_BASE_PATH . $f)) {
                $groups[substr($f, 0, strpos($f, '/'))][] = explode('/', dirname($f));
            }
        }
        $out = array();
        foreach ($groups as $dirs) {
            $common = $dirs[0];
            foreach ($dirs as $d) {
                $i = 0;
                while ($i < count($common) && isset($d[$i]) && $d[$i] === $common[$i]) {
                    $i++;
                }
                $common = array_slice($common, 0, $i);
            }
            $out[] = array('name' => implode('/', $common) . '/', 'n' => count($dirs));
        }
        return $out;
    }

    /** Nome dell'elemento: prima riga del docblock, come nell'installer di Evo */
    public static function docblockName($tpl)
    {
        if (!preg_match('#/\*\*(.*?)\*/#s', $tpl, $m)) {
            return '';
        }
        foreach (preg_split('/\R/', $m[1]) as $line) {
            $line = trim(preg_replace('/^\s*\*\s?/', '', $line));
            if ($line !== '') {
                return $line[0] === '@' ? '' : $line;
            }
        }
        return '';
    }

    // ------------------------------------------------------------------ stato nel manager

    /**
     * Informazioni per l'anteprima: per ogni componente presente nel manager id, versione, descrizione e avvisi.
     * @return array [['key', 'type', 'name', 'version', 'description', 'copies', 'warning', 'blocked']]
     */
    public function describe(array $components)
    {
        $out = array();
        $seen = array();
        foreach ($components as $c) {
            list($type, $name) = $c;
            $def = $this->def($type);
            $key = $type . '|' . $name;
            if (!$def || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rows = $this->rows($def, $name);
            if (!$rows) {
                continue; // non installato: niente da togliere
            }
            // versione mostrata: la copia attiva più recente (i plugin aggiornati lasciano copie disattivate)
            $last = end($rows);
            foreach ($rows as $r) {
                if (!isset($r['disabled']) || empty($r['disabled'])) {
                    $last = $r;
                }
            }
            $desc = (string)$last['description'];
            $item = array(
                'key'         => $key,
                'type'        => $type,
                'name'        => $name,
                'version'     => preg_match('#<strong>(.*?)</strong>#s', $desc, $m) ? trim(strip_tags($m[1])) : '',
                'description' => trim(strip_tags(preg_replace('#<strong>.*?</strong>#s', '', $desc))),
                'copies'      => count($rows),
                'warning'     => '',
                'blocked'     => false,
            );
            $ids = $this->ids($rows);
            if ($type === 'tv') {
                $n = $this->count('site_tmplvar_templates', 'tmplvarid IN (' . $ids . ')');
                $v = $this->count('site_tmplvar_contentvalues', 'tmplvarid IN (' . $ids . ')');
                if ($n || $v) {
                    $item['warning'] = MyExtrasLang::t('uninst_tv_used', $n, $v);
                }
            } elseif ($type === 'template') {
                $n = $this->count('site_content', 'template IN (' . $ids . ')');
                if ($n) {
                    $item['warning'] = MyExtrasLang::t('uninst_tpl_used', $n);
                    $item['blocked'] = true;
                }
            }
            $out[] = $item;
        }
        return $out;
    }

    /** File del pacchetto presenti nel sito */
    public function existingFiles(array $files)
    {
        $out = array();
        foreach (array_unique($files) as $f) {
            if ($this->safeFile($f) && is_file(MODX_BASE_PATH . $f)) {
                $out[] = $f;
            }
        }
        sort($out);
        return $out;
    }

    // ------------------------------------------------------------------ rimozione

    /**
     * Toglie i componenti e i file indicati (già controllati dal chiamante), dopo la copia di sicurezza.
     * @return array ['removed' => [...], 'skipped' => [...], 'files' => n, 'backup' => percorso relativo]
     */
    public function remove(array $components, array $files, $backupDir)
    {
        $res = array('removed' => array(), 'skipped' => array(), 'files' => 0, 'errors' => array(), 'backup' => '');
        // copia di sicurezza solo se richiesta (casella nella finestra di disinstallazione): $backupDir vuoto = nessuna
        if ($backupDir !== '') {
            if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) {
                $res['errors'][] = MyExtrasLang::t('err_mkdir', $backupDir);
                return $res;
            }
            $res['backup'] = str_replace(MODX_BASE_PATH, '', $backupDir);
        }
        $dump = array();

        foreach ($components as $c) {
            list($type, $name) = $c;
            $def = $this->def($type);
            $rows = $def ? $this->rows($def, $name, true) : array();
            if (!$rows) {
                continue;
            }
            $ids = $this->ids($rows);
            if ($type === 'template' && $this->count('site_content', 'template IN (' . $ids . ')')) {
                $res['skipped'][] = $name;
                continue;
            }
            $related = $this->related($type, $ids);
            $dump[] = array('type' => $type, 'table' => $def[1], 'rows' => $rows, 'related' => $related);
            foreach ($related as $table => $info) {
                $this->modx->db->delete($this->modx->getFullTableName($table), $info['where']);
            }
            $this->modx->db->delete($this->modx->getFullTableName($def[1]), 'id IN (' . $ids . ')');
            $res['removed'][] = $name;
        }
        if ($dump && $backupDir !== '') {
            file_put_contents($backupDir . '/elements.json', json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $dirs = array();
        foreach ($files as $f) {
            if (!$this->safeFile($f) || !is_file(MODX_BASE_PATH . $f)) {
                continue;
            }
            if ($backupDir !== '') {
                $copy = $backupDir . '/files/' . $f;
                if (!is_dir(dirname($copy))) {
                    @mkdir(dirname($copy), 0755, true);
                }
                if (!@copy(MODX_BASE_PATH . $f, $copy)) {
                    $res['errors'][] = $f; // copia richiesta ma non riuscita: il file resta
                    continue;
                }
            }
            if (@unlink(MODX_BASE_PATH . $f)) {
                $res['files']++;
                $dirs[dirname($f)] = true;
            } else {
                $res['errors'][] = $f;
            }
        }
        // cartelle rimaste vuote, dal basso verso l'alto, mai sopra il terzo livello (assets/plugins/x)
        $dirs = array_keys($dirs);
        usort($dirs, function ($a, $b) { return substr_count($b, '/') - substr_count($a, '/'); });
        foreach ($dirs as $d) {
            while (substr_count($d, '/') >= 2 && $this->safeFile($d . '/x') && is_dir(MODX_BASE_PATH . $d)
                && count(array_diff(scandir(MODX_BASE_PATH . $d), array('.', '..'))) === 0) {
                if (!@rmdir(MODX_BASE_PATH . $d)) {
                    break;
                }
                $d = dirname($d);
            }
        }
        if (method_exists($this->modx, 'clearCache')) {
            $this->modx->clearCache('full');
        }
        return $res;
    }

    // ------------------------------------------------------------------ helper

    private function def($type)
    {
        foreach (self::$types as $t) {
            if ($t[0] === $type) {
                return $t;
            }
        }
        return null;
    }

    /** Tutte le copie con quel nome (i plugin aggiornati lasciano copie disattivate), in ordine di id */
    private function rows(array $def, $name, $all = false)
    {
        $db = $this->modx->db;
        $cols = $all ? '*' : 'id, description' . (in_array($def[1], array('site_plugins', 'site_modules'), true) ? ', disabled' : '');
        $rs = $db->select($cols, $this->modx->getFullTableName($def[1]), $def[2] . "='" . $db->escape($name) . "'", 'id ASC');
        $rows = array();
        while ($rs && ($row = $db->getRow($rs))) {
            $rows[] = $row;
        }
        return $rows;
    }

    private function ids(array $rows)
    {
        return implode(',', array_map(function ($r) { return (int)$r['id']; }, $rows));
    }

    private function count($table, $where)
    {
        $rs = $this->modx->db->select('COUNT(*)', $this->modx->getFullTableName($table), $where);
        return $rs ? (int)$this->modx->db->getValue($rs) : 0;
    }

    /** Tabelle collegate da pulire, con le righe per la copia di sicurezza */
    private function related($type, $ids)
    {
        $map = array(
            'plugin'   => array('site_plugin_events' => 'pluginid'),
            'module'   => array('site_module_depobj' => 'module', 'site_module_access' => 'module'),
            'tv'       => array('site_tmplvar_contentvalues' => 'tmplvarid', 'site_tmplvar_templates' => 'tmplvarid',
                                'site_tmplvar_access' => 'tmplvarid'),
            'template' => array('site_tmplvar_templates' => 'templateid'),
        );
        $out = array();
        if (!isset($map[$type])) {
            return $out;
        }
        foreach ($map[$type] as $table => $col) {
            $where = $col . ' IN (' . $ids . ')';
            $rs = $this->modx->db->select('*', $this->modx->getFullTableName($table), $where);
            $rows = array();
            while ($rs && ($row = $this->modx->db->getRow($rs))) {
                $rows[] = $row;
            }
            $out[$table] = array('where' => $where, 'rows' => $rows);
        }
        return $out;
    }

    /** Percorso relativo sicuro, dentro una delle cartelle copiate nel sito */
    private function safeFile($rel)
    {
        $rel = str_replace('\\', '/', (string)$rel);
        if ($rel === '' || $rel[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $rel) || preg_match('#^[a-z]:#i', $rel)) {
            return false;
        }
        foreach ($this->copyDirs as $d) {
            if (strpos($rel, $d . '/') === 0) {
                return true;
            }
        }
        return false;
    }
}
