<?php
/**
 * MyExtrasInstaller — prepara un pacchetto ZIP per l'installer di Evo.
 *
 * Struttura attesa dello ZIP (come gli archivi generati da GitHub):
 *   nome-cartella/                 (una sola cartella radice, facoltativa)
 *     assets/...                   → copiata nella root del sito
 *     install/assets/snippets/*.tpl, plugins/*.tpl, modules/*.tpl, chunks/*.tpl, templates/*.tpl, tvs/*.tpl
 *                                  → letti dall'installer (non copiati nel sito)
 *
 * Diversamente dallo Store originale, nella root del sito vengono copiate solo
 * le cartelle consentite (copy_dirs, default "assets"): .github/, docs/, src/ ecc. restano fuori.
 */
class MyExtrasInstaller
{
    public $errors = array();
    public $copied = 0;

    private $work;      // assets/cache/myextras/
    private $copyDirs;
    /** "Allow packages to install outside the allowed folders": tutte le cartelle del pacchetto, come l'Extras originale */
    private $copyAll;

    public function __construct($workDir, array $copyDirs, $copyAll = false)
    {
        $this->work = rtrim($workDir, '/\\') . '/';
        $this->copyDirs = $copyDirs;
        $this->copyAll = (bool)$copyAll;
    }

    /** Il pacchetto contiene elementi da installare nel manager (install/…/*.tpl o .sql)? */
    public function hasElements()
    {
        $dir = $this->installPath() . '/install'; // il pacchetto è copiato intero in installPath()
        if (!is_dir($dir)) {
            return false;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && preg_match('/\.(tpl|sql)$/i', $f->getFilename())) {
                return true;
            }
        }
        return false;
    }

    public function zipPath()
    {
        return $this->work . 'temp.zip';
    }

    public function installPath()
    {
        return $this->work . 'install';
    }

    /** Svuota i file di lavoro (non la cache del catalogo). */
    public function cleanup()
    {
        @unlink($this->zipPath());
        self::removeFolder($this->work . 'tmp_install');
        self::removeFolder($this->work . 'install');
    }

    public function begin()
    {
        $this->cleanup();
        foreach (array($this->work, $this->work . 'tmp_install', $this->work . 'install') as $d) {
            if (!is_dir($d) && !@mkdir($d, 0755, true)) {
                $this->errors[] = MyExtrasLang::t('err_mkdir', $d);
                return false;
            }
        }
        return true;
    }

    public function verifySha256($expected)
    {
        if ($expected === '') {
            return true;
        }
        $got = hash_file('sha256', $this->zipPath());
        if (!hash_equals(strtolower($expected), $got)) {
            $this->errors[] = MyExtrasLang::t('err_checksum');
            return false;
        }
        return true;
    }

    /** Estrae lo ZIP, lo copia nella cartella dell'installer e nelle cartelle consentite del sito. */
    public function unpack()
    {
        if (!class_exists('ZipArchive')) {
            $this->errors[] = MyExtrasLang::t('err_no_zip_ext');
            return false;
        }
        $zip = new ZipArchive();
        if ($zip->open($this->zipPath()) !== true) {
            $this->errors[] = MyExtrasLang::t('err_zip_open');
            return false;
        }
        // Protezione "zip slip": niente percorsi assoluti o con ..
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($name === '' || $name[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('#^[a-z]:#i', $name)) {
                $zip->close();
                $this->errors[] = MyExtrasLang::t('err_zip_path', $name);
                return false;
            }
        }
        $tmp = $this->work . 'tmp_install';
        if (!$zip->extractTo($tmp)) {
            $zip->close();
            $this->errors[] = MyExtrasLang::t('err_zip_extract');
            return false;
        }
        $zip->close();

        $root = $this->findRoot($tmp);
        if ($root === null) {
            $this->errors[] = MyExtrasLang::t('err_structure');
            return false;
        }

        // 1) tutto il pacchetto nella cartella letta dall'installer
        self::copyTree($root, $this->installPath());

        // 2) nella root del sito: tutte le cartelle del pacchetto (tranne install/ e quelle nascoste, es. .github)
        //    se l'opzione è attiva, altrimenti solo le cartelle consentite. I file nella radice (README, LICENSE,
        //    evo-extra.json…) non vengono copiati.
        $dirs = $this->copyDirs;
        if ($this->copyAll) {
            $dirs = array();
            foreach (array_diff(scandir($root), array('.', '..')) as $e) {
                if ($e[0] !== '.' && $e !== '__MACOSX' && is_dir($root . '/' . $e)) {
                    $dirs[] = $e;
                }
            }
        }
        foreach ($dirs as $dir) {
            $dir = trim($dir, "/\\ \t");
            if ($dir === '' || strpos($dir, '..') !== false || strtolower($dir) === 'install') {
                continue;
            }
            if (is_dir($root . '/' . $dir)) {
                $this->copied += self::copyTree($root . '/' . $dir, MODX_BASE_PATH . $dir, $this->errors);
            }
        }
        self::removeFolder($tmp);
        return empty($this->errors);
    }

    /** La radice è la cartella che contiene assets/ o install/ (al massimo un livello sotto). */
    private function findRoot($tmp)
    {
        // con l'opzione attiva vale anche un pacchetto di sole patch del manager o di Evo 3 (manager/, core/)
        $tops = $this->copyAll ? array('assets', 'install', 'manager', 'core') : array('assets', 'install');
        $has = function ($dir) use ($tops) {
            foreach ($tops as $t) {
                if (is_dir($dir . '/' . $t)) {
                    return true;
                }
            }
            return false;
        };
        if ($has($tmp)) {
            return $tmp;
        }
        $entries = array_values(array_diff(scandir($tmp), array('.', '..', '__MACOSX')));
        if (count($entries) === 1 && is_dir($tmp . '/' . $entries[0]) && $has($tmp . '/' . $entries[0])) {
            return $tmp . '/' . $entries[0];
        }
        return null;
    }

    public static function copyTree($src, $dest, &$errors = null)
    {
        $n = 0;
        if (!is_dir($dest) && !@mkdir($dest, 0755, true)) {
            if ($errors !== null) {
                $errors[] = MyExtrasLang::t('err_dir_not_writable', $dest);
            }
            return 0;
        }
        foreach (scandir($src) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $s = $src . '/' . $item;
            $d = $dest . '/' . $item;
            if (is_link($s)) {
                continue;
            }
            if (is_dir($s)) {
                $n += self::copyTree($s, $d, $errors);
            } elseif (@copy($s, $d)) {
                $n++;
            } elseif ($errors !== null) {
                $errors[] = MyExtrasLang::t('err_copy', $d);
            }
        }
        return $n;
    }

    public static function removeFolder($path)
    {
        if (!is_dir($path)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($path);
    }
}
