//<?php
/**
 * MyExtrasWidget
 *
 * Dashboard widget: extras with available updates in MyExtras
 *
 * @category    plugin
 * @version     1.0
 * @author      Nicola1971
 * @internal    @events OnManagerWelcomeHome
 * @internal    @properties &wdgVisibility=Show widget for;menu;All,AdminOnly,AdminExcluded,ThisRoleOnly,ThisUserOnly;AdminOnly &ThisRole=Run only for this role (role id);string; &ThisUser=Run only for this user (username);string; &wdg_width=Widget width (columns);list;12,6,4,3;6 &wdg_order=Widget sort order (menuindex);string;0 &wdg_empty=Show the widget when there are no updates;list;yes,no;no &wdg_hours=Check for updates from the dashboard every N hours (0: never);string;12
 * @internal    @modx_category Dashboard
 * @internal    @installset base
 * @internal    @disabled 1
 */

if ($modx->event->name === 'OnManagerWelcomeHome' && is_file(MODX_BASE_PATH . 'assets/modules/myextras/widget.php')) {
    include_once MODX_BASE_PATH . 'assets/modules/myextras/widget.php';
    $modx->event->output(myextras_dashboard_widget($modx, isset($widgets) && is_array($widgets) ? $widgets : array(), $modx->event->params));
}
