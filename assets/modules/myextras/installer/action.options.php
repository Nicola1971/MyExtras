<?php
if( ! defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true || ! $modx->hasPermission('exec_module')) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}

// MyExtras 1.5.6: pagina delle opzioni ridisegnata. Nomi dei campi e logica di selezione invariati rispetto
// all'installer originale di Extras (template[], tv[], chunk[], module[], plugin[], snippet[], installdata).

# load setup information file
$setupPath = $modulePath;
include "{$setupPath}/setup.info.php";

$options_selected = isset ($_POST['options_selected']);

/**
 * Una sezione dell'elenco: titolo con il numero di elementi, una riga cliccabile per elemento.
 * $descIdx = indice della descrizione, $sampleIdx = indice dell'elenco "installset" (contenuti d'esempio).
 */
function myx_inst_section($title, $field, array $items, $descIdx, $sampleIdx, $optionsSelected)
{
    if (empty($items)) {
        return '';
    }
    $posted = isset($_POST[$field]) ? (array)$_POST[$field] : array();
    $rows = '';
    // in ordine di nome; il valore resta l'indice originale, che instprocessor.php usa per trovare l'elemento
    $items = array_values($items);
    uasort($items, function ($a, $b) { return strnatcasecmp((string)$a[0], (string)$b[0]); });
    foreach ($items as $i => $it) {
        $sample = isset($it[$sampleIdx]) && in_array('sample', (array)$it[$sampleIdx]);
        $chk = (in_array($i, $posted) || !$optionsSelected) ? ' checked="checked"' : '';
        $desc = isset($it[$descIdx]) ? trim((string)$it[$descIdx]) : '';
        $rows .= '<label class="myx-opt">'
            . '<input type="checkbox" name="' . $field . '[]" value="' . $i . '" class="toggle' . ($sample ? ' demo' : '') . '"' . $chk . ' />'
            . '<span class="myx-opt-text"><span class="myx-opt-name">' . htmlspecialchars((string)$it[0], ENT_QUOTES, 'UTF-8') . '</span>'
            . ($desc !== '' ? '<span class="myx-opt-desc">' . $desc . '</span>' : '')
            . '</span></label>' . "\n";
    }
    return '<section class="myx-sect"><h3>' . $title . ' <span class="myx-count">' . count($items) . '</span></h3>'
        . '<div class="myx-sect-body">' . $rows . '</div></section>' . "\n";
}

$sections = myx_inst_section($_lang['templates'], 'template', $moduleTemplates, 1, 6, $options_selected)
    . myx_inst_section($_lang['tvs'], 'tv', $moduleTVs, 2, 12, $options_selected)
    . myx_inst_section($_lang['chunks'], 'chunk', $moduleChunks, 1, 5, $options_selected)
    . myx_inst_section($_lang['modules'], 'module', $moduleModules, 1, 7, $options_selected)
    . myx_inst_section($_lang['plugins'], 'plugin', $modulePlugins, 1, 8, $options_selected)
    . myx_inst_section($_lang['snippets'], 'snippet', $moduleSnippets, 1, 5, $options_selected);
?>
<form name="install" id="install_form" action="?action=install" method="post">
    <input type="hidden" value="1" name="options_selected" />

    <header class="myx-inst-head">
        <h2><?php echo $_lang['optional_items']; ?></h2>
        <p><?php echo $_lang['optional_items_note']; ?></p>
    </header>

<?php if (is_file(MODX_BASE_PATH . 'assets/cache/myextras/install/install/setup.data.sql')) {
    $chk = isset ($_POST['installdata']) && $_POST['installdata'] == "1" ? ' checked="checked"' : ''; ?>
    <div class="myx-sample">
        <label class="myx-opt">
            <input type="checkbox" name="installdata" id="installdata_field" value="1"<?php echo $chk; ?> />
            <span class="myx-opt-text">
                <span class="myx-opt-name"><?php echo $_lang['install_overwrite'] . ' ' . $_lang['sample_web_site']; ?></span>
                <span class="myx-opt-desc myx-warn"><?php echo $_lang['sample_web_site_note']; ?></span>
            </span>
        </label>
    </div>
<?php } ?>

<?php if ($sections !== '') { ?>
    <div class="myx-tools">
        <span><?php echo rtrim($_lang['checkbox_select_options'], ': '); ?></span>
        <button type="button" class="myx-btn-light" id="toggle_check_all"><?php echo $_lang['all']; ?></button>
        <button type="button" class="myx-btn-light" id="toggle_check_none"><?php echo $_lang['none']; ?></button>
        <button type="button" class="myx-btn-light" id="toggle_check_toggle"><?php echo $_lang['toggle']; ?></button>
    </div>
    <div id="installChoices"><?php echo $sections; ?></div>
<?php } ?>

    <div class="myx-inst-foot">
        <button type="submit" class="myx-btn-install"><?php echo $_lang['install']; ?></button>
    </div>
</form>
<script>
(function () {
    var form = document.getElementById('install_form');
    var boxes = function () { return form.querySelectorAll('input[type=checkbox].toggle:not(:disabled)'); };
    var set = function (fn) { Array.prototype.forEach.call(boxes(), function (c) { c.checked = fn(c); }); };
    var bind = function (id, fn) { var b = document.getElementById(id); if (b) { b.addEventListener('click', function () { set(fn); }); } };
    bind('toggle_check_all', function () { return true; });
    bind('toggle_check_none', function () { return false; });
    bind('toggle_check_toggle', function (c) { return !c.checked; });

    // con il sito d'esempio gli elementi d'esempio sono obbligatori (come nell'installer originale)
    var demo = document.getElementById('installdata_field');
    var syncDemo = function () {
        Array.prototype.forEach.call(form.querySelectorAll('input[type=checkbox].toggle.demo'), function (c) {
            if (demo && demo.checked) { c.checked = true; c.disabled = true; } else { c.disabled = false; }
        });
    };
    if (demo) { demo.addEventListener('change', syncDemo); }
    syncDemo();

    // un solo invio
    form.addEventListener('submit', function () {
        var b = form.querySelector('.myx-btn-install');
        setTimeout(function () { b.disabled = true; b.className += ' is-busy'; }, 0);
    });
})();
</script>
