<?php
/**
 * MyExtras — fork del modulo Store (Extras) di Evolution CMS 1.4
 *
 * Differenze principali rispetto all'originale:
 *  - il catalogo è costruito lato server da sorgenti configurabili (GitHub e/o JSON), con cache su file;
 *  - l'URL del pacchetto da installare viene ricavato sul server dal catalogo: il client invia solo id e versione;
 *  - token anti-CSRF per installazione e upload;
 *  - download con verifica SSL, controllo del codice HTTP e della firma ZIP, SHA-256 facoltativo;
 *  - nella root del sito vengono copiate solo le cartelle consentite (default: assets).
 */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true || !$modx->hasPermission('exec_module')) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}

define('MYX_VERSION', '1.7.3');
define('MYX_URL', 'assets/modules/myextras/');
define('MYX_PATH', MODX_BASE_PATH . MYX_URL);
define('MYX_WORK', MODX_BASE_PATH . 'assets/cache/myextras/');

require_once MYX_PATH . 'classes/Lang.php';
require_once MYX_PATH . 'classes/Http.php';
require_once MYX_PATH . 'classes/sources/GithubSource.php';
require_once MYX_PATH . 'classes/sources/JsonSource.php';
require_once MYX_PATH . 'classes/Catalog.php';
require_once MYX_PATH . 'classes/Installer.php';
require_once MYX_PATH . 'classes/Uninstaller.php';
require_once MYX_PATH . 'classes/Store.php';

// widget della dashboard (plugin DashboardMyExtras): servono solo le classi, non la pagina del modulo
if (defined('MYX_WIDGET')) {
    return;
}

// $params arriva da evalModule() (configurazione del modulo)
$myx = new MyExtras($modx, isset($params) && is_array($params) ? $params : array());
$myx->handle(isset($_REQUEST['action']) ? (string)$_REQUEST['action'] : '');
