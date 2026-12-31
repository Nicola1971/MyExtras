<?php
error_reporting(E_ALL & ~E_NOTICE);

define('MODX_BASE_PATH',realpath('../../../../').'/');
include_once(MODX_BASE_PATH."assets/cache/siteManager.php");
define('MGR',MODX_BASE_PATH.MGR_DIR);
define('MODX_API_MODE', true);
define('IN_MANAGER_MODE', true);
include_once (MODX_BASE_PATH . 'index.php');
$modx->db->connect();
$modx->getSettings();
$modx->invokeEvent('OnManagerPageInit');
if( ! defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true || ! $modx->hasPermission('exec_module')) {
	die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}

$moduleurl = $modx->config['site_url'].'assets/modules/myextras/installer/index.php';
$modulePath = MODX_BASE_PATH.'assets/modules/myextras/installer/';
$self = $modulePath.'/index.php';
require_once($modulePath."/functions.php");

$_lang = array();
$_params = array();
$lang = myextras_installer_lang($modulePath, isset($modx->config['manager_language']) ? $modx->config['manager_language'] : '');
include_once($modulePath.'/lang/'.$lang.'.inc.php');
include_once(MODX_BASE_PATH."assets/cache/siteManager.php");
require_once(MGR.'/includes/version.inc.php');

$_SESSION['test'] = 1;
install_sessionCheck();

$moduleName = "MODX";
$moduleVersion = $modx_branch.' '.$modx_version;
$moduleRelease = $modx_release_date;
$moduleSQLBaseFile = "setup.sql";
$moduleSQLDataFile = "setup.data.sql";

$moduleChunks = array (); // chunks - array : name, description, type - 0:file or 1:content, file or content
$moduleTemplates = array (); // templates - array : name, description, type - 0:file or 1:content, file or content
$moduleSnippets = array (); // snippets - array : name, description, type - 0:file or 1:content, file or content,properties
$modulePlugins = array (); // plugins - array : name, description, type - 0:file or 1:content, file or content,properties, events,guid
$moduleModules = array (); // modules - array : name, description, type - 0:file or 1:content, file or content,properties, guid
$moduleTemplates = array (); // templates - array : name, description, type - 0:file or 1:content, file or content,properties
$moduleTVs = array (); // template variables - array : name, description, type - 0:file or 1:content, file or content,properties

$errors= 0;

// get post back status
$isPostBack = (count($_POST));
$action= isset ($_GET['action']) ? trim(strip_tags($_GET['action'])) : 'load';

ob_start();
// tema: cookie del pulsante del manager, poi impostazione di sistema; lo script copia poi la classe dalla
// pagina del modulo che apre la finestra (vale anche se il tema è stato cambiato senza ricaricare)
$myxModes = array(1 => 'lightness', 2 => 'light', 3 => 'dark', 4 => 'darkness');
$myxMode = isset($_COOKIE['EVO_themeMode']) ? (int)$_COOKIE['EVO_themeMode']
    : (isset($_COOKIE['MODX_themeMode']) ? (int)$_COOKIE['MODX_themeMode'] : 0); // EVO_ da Evo 3.5
if (!isset($myxModes[$myxMode])) {
    $myxMode = isset($modx->config['manager_theme_mode']) ? (int)$modx->config['manager_theme_mode'] : 0;
}
$myxDark = $myxMode === 4;
$myxVer = (int)@filemtime($modulePath.'/style.css'); // data di modifica: niente CSS vecchio nella cache del browser
echo '<!DOCTYPE html>
<html><head><title>Install</title>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<link rel="stylesheet" href="'.$modx->config['site_url'].'assets/modules/myextras/installer/style.css?v='.urlencode((string)$myxVer).'" type="text/css" media="screen" /></head>
<body class="myx-inst'.($myxDark ? ' darkness' : '').'">
<script>try { (function (b, p) { if (!p || p === b) { return; } if (p.classList.contains("darkness")) { b.classList.add("darkness"); } else { b.classList.remove("darkness"); } })(document.body, window.parent.document.body); } catch (e) {}</script>
<script>(function () { function colors() { try { var b = document.body, p = window.parent.document.body; if (!p || p === b) { return; } var s = window.parent.getComputedStyle(p); ["--evo-accent", "--evo-accent-text", "--evo-accent-soft"].forEach(function (n) { var v = s.getPropertyValue(n).trim(); if (v) { b.style.setProperty(n, v); } }); } catch (e) {} } colors(); window.addEventListener("storage", function () { setTimeout(colors, 100); }); })();</script>
<script>window.addEventListener("storage", function (e) { if (e.key === "EVO_themeMode" || e.key === "MODX_themeMode") { document.body.classList.toggle("darkness", e.newValue === "4"); } });</script>
<div id="contentarea"><div class="myx-inst-wrap">';


if (!@include ($modulePath.'/action.' . $action . '.php')) {
    die ('Invalid install action attempted. [action=' . $action . ']');
}

echo "</div><!-- // content --></div><!-- // contentarea --></body></html>";
ob_end_flush();

/**
 * File di lingua dell'installer per la lingua del manager: nomi della 1.4 (italian, russian-UTF8, spanish-utf8…),
 * con o senza il suffisso -utf8, e codici della 3.x (it, ru…). In mancanza: english.
 */
function myextras_installer_lang($dir, $lang)
{
    $lang = trim((string)$lang);
    $map = array('en' => 'english', 'it' => 'italian', 'de' => 'german', 'es' => 'spanish-utf8',
        'fr' => 'francais-utf8', 'ru' => 'russian-UTF8', 'bg' => 'bulgarian', 'cs' => 'czech', 'da' => 'danish',
        'fi' => 'finnish-utf8', 'he' => 'hebrew', 'ja' => 'japanese-utf8', 'nb' => 'norwegian', 'no' => 'norwegian',
        'fa' => 'persian', 'pl' => 'polish-utf8', 'pt' => 'portuguese-br', 'pt-br' => 'portuguese-br', 'sv' => 'svenska');
    $base = preg_replace('/-utf-?8$/i', '', $lang);
    $try = array($lang, $base, $base . '-utf8', $base . '-UTF8');
    $short = strtolower(substr($lang, 0, 5));
    if (isset($map[$short])) { $try[] = $map[$short]; }
    if (isset($map[substr($short, 0, 2)])) { $try[] = $map[substr($short, 0, 2)]; }
    foreach ($try as $l) {
        if ($l !== '' && preg_match('/^[a-zA-Z0-9_-]+$/', $l) && is_file($dir . '/lang/' . $l . '.inc.php')) {
            return $l;
        }
    }
    return 'english';
}
