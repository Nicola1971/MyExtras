<?php
/**
 * MyExtras — widget della dashboard: extras con aggiornamenti disponibili.
 * Chiamato dal plugin MyExtrasWidget sull'evento OnManagerWelcomeHome (Evo 1.4, 3.1 e 3.5).
 *
 * La dashboard legge solo il catalogo in cache. Se è vecchio, lo aggiorna il browser in secondo piano
 * (js/widget.js → azione "widget" del modulo), così la pagina non aspetta mai GitHub.
 */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}

/**
 * @param array $widgets widget ricevuti dall'evento
 * @param array $p       parametri del plugin
 * @return string widget serializzati, '' = nessuna modifica alla dashboard
 */
function myextras_dashboard_widget($modx, array $widgets, array $p)
{
    if (!myextras_widget_allowed($p) || !$modx->hasPermission('exec_module')) {
        return '';
    }
    $mod = myextras_widget_module($modx);
    if (!$mod) {
        return '';
    }
    defined('MYX_WIDGET') || define('MYX_WIDGET', true);
    require_once __DIR__ . '/core.php';

    $params = $modx->parseProperties($mod['properties'], $mod['guid'], 'module');
    $myx = new MyExtras($modx, is_array($params) ? $params : array());
    $data = $myx->widget();
    if ($data === null) {
        return '';
    }

    $hours = isset($p['wdg_hours']) && $p['wdg_hours'] !== '' ? max(0, (int)$p['wdg_hours']) : 12;
    $check = $hours > 0 && $data['can_check'] && time() - $data['updated'] >= $hours * 3600;
    $showEmpty = isset($p['wdg_empty']) && $p['wdg_empty'] === 'yes';
    $visible = $data['count'] > 0 || ($showEmpty && $data['updated']);
    if (!$visible && !$check) {
        return '';
    }

    $width = isset($p['wdg_width']) && in_array((int)$p['wdg_width'], array(3, 4, 6, 12), true) ? (int)$p['wdg_width'] : 6;
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $url = $modx->config['site_url'] . MYX_URL;
    // Evo 3.5 ha icone proprie (tabler), prima Font Awesome
    $tabler = isset($widgets['welcome']['icon']) && strpos($widgets['welcome']['icon'], 'tabler-') === 0;
    $own = array('myextras' => array(
        'menuindex' => (string)(isset($p['wdg_order']) ? (int)$p['wdg_order'] : 0),
        'id'        => 'myextras_widget',
        'cols'      => 'col-sm-' . $width . ($visible ? '' : ' myx-wdg-hidden'),
        'icon'      => $tabler ? 'tabler-package' : 'fa-cloud-download',
        'title'     => 'MyExtras: ' . $h($myx->text('updates_available')) . ' (<span class="myx-wdg-count">' . $data['count'] . '</span>)' . myextras_widget_config_button($modx),
        'body'      => '<link rel="stylesheet" href="' . $h($url) . 'css/widget.css?v=' . (int)@filemtime(MYX_PATH . 'css/widget.css') . '">'
            . '<div class="myx-wdg-list">' . $data['html'] . '</div>'
            . '<div class="myx-wdg-foot"><a class="btn btn-sm btn-primary" target="main" href="' . $h($myx->moduleUrl($mod['id'])) . '&amp;myx_cat=updates">'
            . $h($myx->text('widget_open')) . '</a> <small class="myx-wdg-when">' . (isset($data['when']) ? $data['when'] : '') . '</small>'
            . ($check ? ' <small class="myx-wdg-busy">' . $h($myx->text('updating_catalog')) . '</small>' : '') . '</div>'
            . ($check ? '<script src="' . $h($url) . 'js/widget.js?v=' . (int)@filemtime(MYX_PATH . 'js/widget.js') . '" data-url="'
                . $h($myx->moduleUrl($mod['id'])) . '&amp;action=widget" data-empty="' . ($showEmpty ? 1 : 0) . '"></script>' : ''),
        'hide'      => '0',
    ));

    // Evo unisce i risultati dei plugin e vince l'ultimo: ripetere qui i widget originali annullerebbe le scelte di
    // WidgetManager, se è già stato eseguito. In quel caso basta il proprio, perché gli altri li ha già restituiti lui.
    $plugins = isset($modx->pluginEvent['OnManagerWelcomeHome']) ? (array)$modx->pluginEvent['OnManagerWelcomeHome'] : array();
    $before = array_slice($plugins, 0, (int)array_search($modx->event->activePlugin, $plugins, true));
    return serialize(in_array('WidgetManager', $before, true) ? $own : array_merge($widgets, $own));
}

/** Restrizioni di visualizzazione: stessi parametri e valori degli altri widget della dashboard */
function myextras_widget_allowed(array $p)
{
    $role = isset($_SESSION['mgrRole']) ? (int)$_SESSION['mgrRole'] : 0;
    $user = isset($_SESSION['mgrShortname']) ? (string)$_SESSION['mgrShortname'] : '';
    switch (isset($p['wdgVisibility']) ? $p['wdgVisibility'] : 'AdminOnly') {
        case 'All':
            return true;
        case 'AdminExcluded':
            return $role !== 1;
        case 'ThisRoleOnly':
            return isset($p['ThisRole']) && trim($p['ThisRole']) !== '' && $role === (int)$p['ThisRole'];
        case 'ThisUserOnly':
            return isset($p['ThisUser']) && $user !== '' && strcasecmp($user, trim($p['ThisUser'])) === 0;
        default:
            return $role === 1; // AdminOnly
    }
}

/** Icona nel titolo: apre la configurazione del plugin, per chi può modificarlo (come OutdatedExtrasCheck) */
function myextras_widget_config_button($modx)
{
    if (!$modx->hasPermission('edit_plugin')) {
        return '';
    }
    global $_lang;
    $name = $modx->db->escape($modx->event->activePlugin);
    $id = (int)$modx->db->getValue($modx->db->select('id', $modx->getFullTableName('site_plugins'), "name='{$name}' AND disabled=0", 'id DESC', 1));
    if (!$id) {
        return '';
    }
    $title = isset($_lang['settings_config']) ? $_lang['settings_config'] : 'Configuration';
    $popup = array('url' => MODX_MANAGER_URL . '?a=102&id=' . $id . '&tab=1', 'title1' => $title, 'icon' => 'fa-cog',
        'iframe' => 'iframe', 'selector2' => '#tabConfig', 'position' => 'center', 'width' => '80%', 'height' => '80%',
        'hide' => 0, 'hover' => 0, 'overlay' => 1, 'overlayclose' => 1);
    // il manager ricorda l'ultima scheda in un cookie: 1 = Configurazione (vale con "Ricorda l'ultima scheda" attivo)
    return ' <a href="javascript:;" class="text-muted pull-right float-right myx-wdg-cog" data-toggle="tooltip" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
        . '" onclick="document.cookie=\'webfxtab_pluginPane=1; path=/\';parent.modx.popup(' . htmlspecialchars(json_encode($popup), ENT_QUOTES, 'UTF-8') . ')"><i class="fa fa-cog fa-spin-hover"></i></a>';
}

/** Riga del modulo MyExtras, se è attivo e l'utente può eseguirlo (stesse regole di Evo) */
function myextras_widget_module($modx)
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
