<?php
if( ! defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true || ! $modx->hasPermission('exec_module')) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}
// MyExtras 1.5.6: pagina dei risultati ridisegnata; l'installazione (instprocessor.php) è invariata.
?>
<header class="myx-inst-head">
    <h2><?php echo $_lang['install_results']; ?></h2>
</header>
<div class="myx-results">
<?php include "instprocessor.php"; ?>
</div>
<form name="install" id="install_form" action="index.php?action=options" method="post">
    <div class="myx-inst-foot">
        <button type="button" class="myx-btn-install" onclick="if (parent.jQuery && parent.jQuery.fancybox) { parent.jQuery.fancybox.close(); }"><?php echo $_lang['btnclose_value']; ?></button>
    </div>
</form>
<?php
$_POST = array();
$_POST['installmode'] = 1;
$installMode = 1;
