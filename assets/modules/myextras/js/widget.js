/**
 * MyExtras: aggiornamento del catalogo in secondo piano, chiesto dal widget della dashboard.
 * Il widget resta nascosto finché non c'è qualcosa da mostrare.
 */
(function () {
    var me = document.currentScript, box = document.getElementById('myextras_widget');
    if (!me || !box) { return; }
    var q = function (c) { return box.querySelector('.' + c); };
    var xhr = new XMLHttpRequest();
    xhr.open('POST', me.getAttribute('data-url'), true);
    xhr.onload = function () {
        var d = null;
        try { d = JSON.parse(xhr.responseText); } catch (e) {}
        if (d && d.result) {
            q('myx-wdg-list').innerHTML = d.html;
            q('myx-wdg-count').textContent = d.count;
            q('myx-wdg-when').innerHTML = d.when;
            var show = d.count > 0 || me.getAttribute('data-empty') === '1';
            box.className = box.className.replace(/\s*myx-wdg-hidden/g, '') + (show ? '' : ' myx-wdg-hidden');
        }
    };
    xhr.onloadend = function () {
        var b = q('myx-wdg-busy');
        if (b) { b.parentNode.removeChild(b); }
    };
    xhr.send();
})();
