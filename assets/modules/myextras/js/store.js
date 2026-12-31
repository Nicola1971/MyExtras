/**
 * MyExtras — interfaccia del modulo (jQuery 1.8).
 * Tutte le chiamate vanno al modulo stesso (index.php?a=112&id=N&action=...),
 * che costruisce il catalogo lato server: nessun server esterno, nessun problema CORS.
 */
var MyX = {
    token: '',
    evoToken: '',   // Evolution 3.x: token CSRF del manager (vuoto sulla 1.4)
    L: {},
    items: [],
    categories: [],
    current: 'all',
    sort: 'name',

    base: function () {
        var m = location.search.match(/[?&]id=(\d+)/);
        return location.pathname + '?a=112&id=' + (m ? m[1] : '')
            + (MyX.evoToken ? '&_token=' + encodeURIComponent(MyX.evoToken) : '');
    },

    esc: function (s) {
        return String(s === undefined || s === null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    fill: function (tpl, data) {
        return tpl.replace(/%(\w+)%/g, function (m, key) {
            if (key.indexOf('L_') === 0) { return MyX.esc(MyX.L[key.substr(2)] || ''); }
            if (key === 'options') { return data.options || ''; }   // già escapato
            return MyX.esc(data[key]);
        });
    },

    init: function () {
        var cfg = $('#store_config');
        MyX.token = cfg.attr('data-token');
        MyX.evoToken = cfg.attr('data-evo-token') || '';
        try { MyX.L = $.parseJSON(cfg.attr('data-lang')); } catch (e) { MyX.L = {}; }
        var sorts = ['name', 'name_desc', 'date', 'date_asc'];
        MyX.sort = sorts.indexOf(cfg.attr('data-sort')) >= 0 ? cfg.attr('data-sort') : 'name';
        try {
            var saved = localStorage.getItem('myextras_sort');
            if (sorts.indexOf(saved) >= 0) { MyX.sort = saved; }
        } catch (e) {}
        // ricerca e ordinamento alti quanto i pulsanti della barra, con qualsiasi tema del manager
        $('#store_sort').val(MyX.sort).on('change', function () {
            MyX.sort = sorts.indexOf($(this).val()) >= 0 ? $(this).val() : 'name';
            MyX.sortBeforeNew = null; // scelta esplicita: resta anche uscendo da Novità o Aggiornamenti
            try { localStorage.setItem('myextras_sort', MyX.sort); } catch (e) {}
            MyX.renderList();
        });

        // tema cambiato con il pulsante del manager mentre il modulo è aperto: il manager scrive la scelta nel
        // localStorage (EVO_themeMode da Evo 3.5, MODX_themeMode prima) e il browser lo segnala a ogni pagina del sito
        $(window).on('storage', function (ev) {
            var e = ev.originalEvent || ev;
            if (e.key === 'EVO_themeMode' || e.key === 'MODX_themeMode') { MyX.applyTheme(e.newValue); }
        });

        // filtro per tipo di elemento (tendina accanto all'ordinamento)
        MyX.typeFilter = '';
        $('#store_type').on('change', function () {
            MyX.typeFilter = $(this).val() || '';
            MyX.renderCategories();
            MyX.renderList();
        });

        // filtro per fonte: clic su una riga del riquadro delle fonti (di nuovo sulla riga attiva = tutte)
        MyX.srcFilter = '';
        $('.store-sources').on('click', '.myx-src-toggle', function () {
            $(this).closest('li').toggleClass('is-closed');
            MyX.renderSources();
            return false;
        });
        $('.store-sources').on('click', 'a.myx-src', function () {
            var key = $(this).closest('li').attr('data-src') || '';
            MyX.srcFilter = (key === MyX.srcFilter) ? '' : key;
            MyX.renderSources();
            MyX.renderCategories();
            MyX.renderList();
            return false;
        });

        $('.category_list').on('click', 'a', function () {
            MyX.closeModal();
            MyX.current = $(this).attr('data-id');
            MyX.sortForCategory();
            $('.category_list li').removeClass('active');
            $(this).closest('li').addClass('active');
            MyX.renderList();
            return false;
        });
        $('.item_list').on('click', '.item-install', function () {
            MyX.install($(this).closest('.catalog_item'));
            return false;
        });
        $('.item_list').on('click', '.item-reinstall, .item-update', function () {
            if (confirm(MyX.L.alert_overwrite)) { MyX.install($(this).closest('.catalog_item')); }
            return false;
        });
        $('.item_list').on('click', '.item-delete', function () {
            MyX.uninstall($(this).closest('.catalog_item').attr('data-id'));
            return false;
        });
        $('.item_list').on('click', '.item-more', function () {
            MyX.more($(this).closest('.catalog_item').attr('data-id'));
            return false;
        });
        $('#store_search').on('keyup', function () { MyX.search($(this).val()); });
        $('#store_refresh').on('click', function () { MyX.load(true); });
        $('#myx_fav_install').on('click', function () { MyX.installFavorites(); });
        MyX.initUpload();
        // dal widget della dashboard: modulo aperto sulla categoria "Aggiornamenti disponibili"
        if (/[?&]myx_cat=updates(&|#|$)/.test(location.search)) { MyX.current = 'updates'; MyX.sortForCategory(); }
        MyX.load(false);
    },

    /**
     * refresh    = true: "Aggiorna catalogo" (sempre dalla rete)
     * background = true: aggiornamento in secondo piano, la lista attuale resta visibile
     */
    load: function (refresh, background) {
        if (background) {
            $('#store_updated').append(' <span class="myx-updating"><i class="fa fa-refresh fa-spin"></i> ' + MyX.esc(MyX.L.updating_catalog) + '</span>');
        } else {
            $('.item_list').html('<div class="col-sm-12"><p><i class="fa fa-spinner fa-spin"></i> ' + MyX.esc(MyX.L.loading) + '</p></div>');
        }
        // il pulsante "Aggiorna catalogo" è nella barra: l'icona gira durante ogni aggiornamento
        $('#store_refresh').prop('disabled', true).find('.fa').addClass('fa-spin');
        $.ajax({
            url: MyX.base() + '&action=api' + (refresh ? '&refresh=1' : '') + (background ? '&background=1' : ''),
            type: 'POST',
            data: { token: MyX.token },
            dataType: 'json',
            cache: false,
            success: function (data) {
                $('#store_refresh').prop('disabled', false).find('.fa').removeClass('fa-spin');
                if (!data || !data.result) {
                    MyX.showErrors([data && data.error ? data.error : 'Errore']);
                    return;
                }
                MyX.items = data.items || [];
                MyX.categories = data.categories || [];
                MyX.showErrors(data.errors || []);
                var upd = MyX.L.catalog_updated + ': ' + data.updated + (data.cached ? ' (' + MyX.L.from_cache + ')' : '');
                $('#store_updated').text(upd);
                $('#store_refresh').attr('title', upd);
                MyX.findDuplicates();
                MyX.renderTypes();
                MyX.renderSources();
                MyX.renderCategories();
                MyX.renderList();
                MyX.updateFavBox();
                // cache scaduta (auto_refresh = background): mostrata subito, aggiornata in secondo piano
                if (data.stale && !background && !refresh) { MyX.load(false, true); }
            },
            error: function (xhr) {
                $('#store_refresh').prop('disabled', false).find('.fa').removeClass('fa-spin');
                $('.myx-updating').remove();
                MyX.showErrors(['HTTP ' + xhr.status + ': ' + (xhr.responseText || '').substr(0, 300)]);
            }
        });
    },

    showErrors: function (list) {
        var box = $('#store_errors');
        if (!list.length) { box.hide().empty(); return; }
        box.html($.map(list, function (e) { return '<div>' + MyX.esc(e) + '</div>'; }).join('')).show();
    },

    /** L'extra viene dalla fonte? owner:utente, json:catalogo, group:users|repos|json (gruppo del riquadro) */
    fromSource: function (it, key) {
        if (!key) { return true; }
        var src = String(it.source || ''), gh = src.indexOf('github:') === 0, owner = gh ? src.substr(7).split('/')[0].toLowerCase() : '';
        if (key.indexOf('group:') === 0) {
            var g = key.substr(6);
            if (g === 'json') { return src.indexOf('json:') === 0; }
            if (!gh) { return false; }
            var inUsers = !!$('.store-sources li[data-parent="users"][data-src="owner:' + owner + '"]').length;
            return g === 'users' ? inUsers : !inUsers;
        }
        if (key.indexOf('owner:') === 0) { return gh && owner === key.substr(6); }
        return src === key;
    },

    /** Riquadro delle fonti: numero di extras per riga, riga attiva, gruppi aperti/chiusi; filtro con almeno due fonti */
    renderSources: function () {
        var box = $('.store-sources'), rows = box.find('li.myx-src-row'), real = rows.not('.myx-src-all, .myx-src-group');
        if (MyX.srcFilter && !rows.not('.myx-src-all').filter(function () { return $(this).attr('data-src') === MyX.srcFilter; }).length) {
            MyX.srcFilter = '';
        }
        rows.each(function () {
            var key = $(this).attr('data-src') || '', n = 0;
            $.each(MyX.items, function (i, it) { if (MyX.fromSource(it, key)) { n++; } });
            $(this).find('.myx-src-count').text('(' + n + ')');
            $(this).toggleClass('active', key === MyX.srcFilter);
        });
        box.find('li.myx-src-group').each(function () {
            var g = $(this).attr('data-group'), closed = $(this).hasClass('is-closed');
            var kids = box.find('li[data-parent="' + g + '"]');
            // gruppo chiuso con dentro la fonte scelta: il titolo lo segnala
            $(this).toggleClass('has-active', closed && kids.filter('.active').length > 0);
            kids.toggleClass('myx-src-hidden', closed);
        });
        box.toggleClass('is-filterable', real.length > 1);
    },

    /** L'extra appartiene alla categoria e alla fonte scelte? */
    matches: function (it, cat) {
        if (!MyX.fromSource(it, MyX.srcFilter)) { return false; }
        if (MyX.typeFilter && it.type !== MyX.typeFilter) { return false; }
        return cat === 'all' || (cat === 'updates' && it.cls === 'pack_update') || (cat === 'favorites' && it.favorite)
            || (cat === 'featured' && it.featured) || (cat === 'new' && it.is_new) || it.cat === cat;
    },

    renderCategories: function () {
        var tpl = $('#tpl_category').html(), html = '', exists = false;
        $.each(MyX.categories, function (i, c) {
            // con una fonte scelta i conteggi si riferiscono a quella fonte; le categorie vuote si nascondono
            if (MyX.srcFilter || MyX.typeFilter) {
                var n = 0;
                $.each(MyX.items, function (j, it) { if (MyX.matches(it, c.id)) { n++; } });
                if (!n && c.id !== 'all') { return; }
                c = $.extend({}, c, { count: n });
            }
            if (c.id === MyX.current) { exists = true; }
            html += MyX.fill(tpl, c);
        });
        if (!exists) { MyX.current = 'all'; MyX.sortForCategory(); }
        $('.category_list').html('<ul>' + html + '</ul>');
        // categorie proprie di MyExtras: icona davanti al nome
        $('.category_list a[data-id="favorites"]').before('<i class="fa fa-star myx-cat-icon"></i> ');
        $('.category_list a[data-id="featured"]').before('<i class="fa fa-certificate myx-cat-icon myx-cat-featured"></i> ');
        $('.category_list a[data-id="new"]').before('<i class="fa fa-bolt myx-cat-icon myx-cat-new"></i> ');
        $('.category_list a[data-id="updates"]').before('<i class="fa fa-exclamation-triangle myx-cat-icon"></i> ');
        $('.category_list a[data-id="' + MyX.current + '"]').closest('li').addClass('active');
    },

    typeLabel: function (t) {
        return MyX.L['type_' + t] || t;
    },

    /** Tendina dei tipi: solo i tipi presenti nel catalogo; nascosta se ce n'è uno solo */
    renderTypes: function () {
        var order = ['snippet', 'chunk', 'plugin', 'module', 'template', 'tv', 'theme', 'bundle', 'other'], seen = {}, list = [];
        $.each(MyX.items, function (i, it) { if (!seen[it.type]) { seen[it.type] = 1; list.push(it.type); } });
        list.sort(function (a, b) {
            var x = order.indexOf(a), y = order.indexOf(b);
            x = x < 0 ? 99 : x; y = y < 0 ? 99 : y;
            return x !== y ? x - y : (a < b ? -1 : 1);
        });
        if (!seen[MyX.typeFilter]) { MyX.typeFilter = ''; }
        var html = '<option value="">' + MyX.esc(MyX.L.all_types || 'All types') + '</option>';
        $.each(list, function (i, t) { html += '<option value="' + MyX.esc(t) + '">' + MyX.esc(MyX.typeLabel(t)) + '</option>'; });
        $('#store_type').html(html).val(MyX.typeFilter);
        $('.myx-type-wrap').toggle(list.length > 1);
    },

    /** Stesso extra in più fonti: stesso tipo e stesso nome nel manager (dup_key dal server) */
    findDuplicates: function () {
        var map = {};
        $.each(MyX.items, function (i, it) { if (it.dup_key) { (map[it.dup_key] = map[it.dup_key] || []).push(it); } });
        MyX.dupMap = map;
    },
    duplicatesOf: function (it) {
        var all = it.dup_key && MyX.dupMap ? MyX.dupMap[it.dup_key] || [] : [];
        return $.grep(all, function (o) { return o.id !== it.id; });
    },

    /** Provenienza leggibile: "GitHub · owner/repo" oppure "JSON · dominio" */
    sourceLabel: function (it) {
        var src = String(it.source || '');
        if (src.indexOf('github:') === 0) { return 'GitHub · ' + src.substr(7); }
        if (src.indexOf('json:') === 0) {
            var loc = src.substr(5);
            return 'JSON · ' + (/^https?:/i.test(loc) ? loc.replace(/^https?:\/\//i, '').split('/')[0].replace(/^www\./i, '') : loc);
        }
        return src;
    },

    /**
     * Ordinamento: name (A→Z), name_desc (Z→A), date (release più recenti prima), date_asc (più vecchie prima).
     * Gli extras senza data restano sempre in fondo, per nome.
     */
    sorted: function () {
        var byName = function (a, b) {
            var x = String(a.title).toLowerCase(), y = String(b.title).toLowerCase();
            return x < y ? -1 : (x > y ? 1 : 0);
        };
        var list = MyX.items.slice();
        if (MyX.sort === 'name') { return list.sort(byName); }
        if (MyX.sort === 'name_desc') { return list.sort(function (a, b) { return byName(b, a); }); }
        var dir = MyX.sort === 'date_asc' ? 1 : -1;
        return list.sort(function (a, b) {
            // data e ora della release (dalla 1.6.8), così due release dello stesso giorno sono in ordine
            var da = a.datetime || a.date || '', db = b.datetime || b.date || '';
            if (da === db) { return byName(a, b); }
            if (!da) { return 1; }
            if (!db) { return -1; }
            return da < db ? -dir : dir;
        });
    },

    renderList: function () {
        MyX.closeModal();
        var tpl = $('#tpl_list').html(), html = '', cur = MyX.current;
        $.each(MyX.sorted(), function (i, it) {
            if (!MyX.matches(it, cur)) { return; }
            var opts = $.map(it.versions, function (v) {
                return '<option value="' + MyX.esc(v.version) + '">' + MyX.esc(v.label) + '</option>';
            }).join('');
            var dups = MyX.duplicatesOf(it);
            html += MyX.fill(tpl, $.extend({}, it, {
                options: opts, type: MyX.typeLabel(it.type),
                dup_title: dups.length ? MyX.L.also_in + ': ' + $.map(dups, MyX.sourceLabel).join(', ') : '',
                cls: it.cls + (it.favorite ? ' is-favorite' : '') + (it.featured ? ' is-featured' : '') + (dups.length ? ' is-dup' : '')
            }));
        });
        var list = $('.item_list');
        list.html(html || '<div class="col-sm-12"><p>' + MyX.esc(MyX.L.no_packages) + '</p></div>');
        list.find('.catalog_item').each(function () {
            var img = $(this).find('img[data-src]');
            var it = MyX.find($(this).attr('data-id'));
            if (img.attr('data-src')) { MyX.thumb(img, it ? it.avatar : '', it ? it.type : ''); img.attr('src', img.attr('data-src')); }
            else { img.replaceWith(MyX.typeTile(it ? it.type : '')); }
            var sel = $(this).find('select[name=link]');
            if (sel.find('option').length < 2) { sel.hide(); }
        });
        if (window.myxApplyLayout) { window.myxApplyLayout(); }
        MyX.search($('#store_search').val() || '');
    },

    /**
     * Immagine che non si carica: ripiego sull'avatar del proprietario (solo con "Missing image" = avatar),
     * altrimenti l'immagine predefinita del tipo.
     */
    thumb: function (img, avatar, type) {
        img.on('error', function () {
            var el = $(this);
            if (avatar && el.attr('src') !== avatar) { el.attr('src', avatar); } else { el.off('error').replaceWith(MyX.typeTile(type, el.hasClass('myx-modal-thumb'))); }
        });
    },

    /** Applica il tema del manager (1 lightness, 2 light, 3 dark, 4 darkness) alla pagina e all'installer aperto */
    applyTheme: function (mode) {
        var modes = ['', 'lightness', 'light', 'dark', 'darkness'], name = modes[parseInt(mode, 10)] || '';
        var set = function (doc) {
            if (!doc || !doc.body) { return; }
            for (var i = 1; i < modes.length; i++) {
                doc.body.classList.remove(modes[i]);
                doc.documentElement.classList.remove(modes[i]);
            }
            if (name) { doc.body.classList.add(name); }
        };
        set(document);
        $('.fancybox-iframe').each(function () {
            try {
                var d = this.contentDocument;
                if (d && d.body) { d.body.classList.toggle('darkness', name === 'darkness'); }
            } catch (e) {}
        });
    },

    /** Immagine predefinita del tipo: riquadro colorato con l'icona del tipo (stesse proporzioni delle immagini, 2:1) */
    typeTile: function (type, small) {
        var icons = { snippet: 'fa-code', chunk: 'fa-th-large', plugin: 'fa-plug', module: 'fa-cube', template: 'fa-columns',
            tv: 'fa-list-alt', theme: 'fa-paint-brush', bundle: 'fa-archive' };
        var t = icons[type] ? type : 'other';
        // il tipo è già scritto nel badge della scheda: nel riquadro solo l'icona
        return $('<div class="myx-type-tile myx-tile-' + t + (small ? ' myx-tile-small' : '') + '" title="' + MyX.esc(MyX.typeLabel(type || 'other')) + '">'
            + '<i class="fa ' + (icons[t] || 'fa-puzzle-piece') + '"></i></div>');
    },

    search: function (val) {
        val = (val || '').toLowerCase();
        $('.item_list .catalog_item').each(function () {
            var t = ($(this).find('h3').text() + ' ' + $(this).find('.descript').text()).toLowerCase();
            $(this).toggle(t.indexOf(val) >= 0);
        });
        MyX.updateTitle();
    },

    /** Titolo della categoria selezionata sopra la ricerca, con il numero di extras visibili. */
    updateTitle: function () {
        var cur = MyX.current, title = '', icons = { all: 'fa-th', favorites: 'fa-star', featured: 'fa-certificate', 'new': 'fa-bolt', updates: 'fa-exclamation-triangle' };
        var hint = '';
        $.each(MyX.categories, function (i, c) { if (c.id === cur) { title = c.title; hint = c.hint || ''; } });
        var n = $('.item_list .catalog_item').filter(function () { return $(this).css('display') !== 'none'; }).length;
        var head = $('#myx_cat_title');
        head.find('.fa').attr('class', 'fa ' + (icons[cur] || 'fa-folder-open'));
        head.find('.myx-cat-name').text(title);
        head.find('.myx-cat-hint').remove();
        if (hint) { head.find('.myx-cat-name').after(' <small class="myx-cat-hint">' + MyX.esc(hint) + '</small>'); }
        head.find('.myx-cat-count').text(n);
    },

    find: function (id) {
        for (var i = 0; i < MyX.items.length; i++) { if (MyX.items[i].id === id) { return MyX.items[i]; } }
        return null;
    },

    /** Finestra dei dettagli, propria del modulo (si chiude con ×, clic fuori, Esc o cambiando categoria). */
    more: function (id) {
        var it = MyX.find(id), L = MyX.L, e = MyX.esc;
        if (!it) { return; }
        MyX.closeModal();
        var src = String(it.source || ''), srcHtml = '';
        if (src.indexOf('github:') === 0) {
            srcHtml = '<i class="fa fa-github"></i> GitHub · ' + e(src.substr(7));
        } else if (src.indexOf('json:') === 0) {
            var loc = src.substr(5), host = loc.replace(/^https?:\/\//i, '').split('/')[0];
            srcHtml = '<i class="fa fa-file-code-o"></i> JSON · ' + e(/^https?:/i.test(loc) ? host : loc);
        }
        var row = function (icon, label, value) {
            return value === '' || value === undefined || value === null ? ''
                : '<li><i class="fa ' + icon + '"></i><span>' + e(label) + '</span><strong>' + e(value) + '</strong></li>';
        };
        var badges = '<span class="myx-modal-type">' + e(MyX.typeLabel(it.type)) + '</span>'
            + (it.favorite ? ' <span class="myx-modal-flag myx-modal-fav"><i class="fa fa-star"></i> ' + e(L.favorites) + '</span>' : '')
            + (it.featured ? ' <span class="myx-modal-flag myx-modal-feat"><i class="fa fa-certificate"></i> ' + e(L.featured) + '</span>' : '')
            + (it.is_new ? ' <span class="myx-modal-flag myx-modal-new"><i class="fa fa-bolt"></i> ' + e(L.new_extras) + '</span>' : '');
        var html = '<div class="myx-modal-overlay"><div class="myx-modal myx-details" role="dialog" aria-modal="true" aria-labelledby="myx_modal_title">'
            + '<button type="button" class="myx-modal-close" title="' + e(L.close) + '" aria-label="' + e(L.close) + '">&times;</button>'
            + '<div class="myx-modal-head">'
            + (it.image ? '<img class="myx-modal-thumb" src="' + e(it.image) + '" alt="">' : '<span class="myx-modal-tile"></span>')
            + '<h2 id="myx_modal_title">' + e(it.title) + ' <span class="myx-version">v' + e(it.version) + '</span></h2>'
            + '<div class="myx-modal-badges">' + badges + '</div></div>'
            + (it.description ? '<p class="myx-modal-desc">' + e(it.description) + '</p>' : '')
            + '<ul class="myx-modal-meta">'
            + row('fa-refresh', L.version, it.version)
            + row('fa-check-circle', L.installed_version, it.current_version || '')
            + row('fa-clock-o', L.date, it.date_display || it.date)
            + row('fa-user', L.author, it.author)
            + row('fa-download', L.downloads, it.downloads)
            + (srcHtml ? '<li><i class="fa fa-database"></i><span>' + e(L.source) + '</span><strong>' + srcHtml + '</strong></li>' : '')
            + row('fa-clone', L.also_in, $.map(MyX.duplicatesOf(it), MyX.sourceLabel).join(', '))
            + '</ul>'
            + '<div class="myx-modal-foot">'
                + '<button type="button" class="btn btn-success myx-install-full" title="' + e(L.install_options_hint) + '"><i class="fa fa-sliders"></i> ' + e(L.install_options) + '</button>'
                + (it.has_readme ? '<button type="button" class="btn btn-secondary myx-readme-btn"><i class="fa fa-book"></i> ' + e(L.readme) + '</button> ' : '')
                + (it.has_notes ? '<button type="button" class="btn btn-secondary myx-notes-btn"><i class="fa fa-file-text-o"></i> ' + e(L.release_notes) + '</button> ' : '')
                + (it.homepage ? '<a class="btn btn-secondary" href="' + e(it.homepage) + '" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> ' + e(L.homepage) + '</a>' : '')
                + '</div>'
            + '</div></div>';
        var m = MyX.openModal(html);
        MyX.thumb(m.find('.myx-modal-thumb'), it.avatar, it.type);
        m.find('.myx-modal-tile').replaceWith(MyX.typeTile(it.type, true));
        m.find('.myx-readme-btn').on('click', function () { MyX.readme(it); });
        m.find('.myx-notes-btn').on('click', function () { MyX.notes(it); });
        m.find('.myx-install-full').on('click', function (ev) {
            ev.preventDefault();
            var card = $('.item_list .catalog_item').filter(function () { return $(this).attr('data-id') === it.id; }).first();
            MyX.closeModal();
            MyX.install(card.length ? card : $('<div>').attr('data-id', it.id), true);
        });
    },

    /** Apre una finestra del modulo (chiusura con la X, clic fuori, Esc) */
    openModal: function (html) {
        MyX.closeModal();
        var m = $(html).appendTo('body');
        m.on('click', function (ev) { if (ev.target === this) { MyX.closeModal(); } });
        m.find('.myx-modal-close').on('click', MyX.closeModal).focus();
        $(document).on('keydown.myxmodal', function (ev) { if (ev.keyCode === 27) { MyX.closeModal(); } });
        return m;
    },

    modalShell: function (cls, title, body) {
        return '<div class="myx-modal-overlay"><div class="myx-modal ' + cls + '" role="dialog" aria-modal="true">'
            + '<button type="button" class="myx-modal-close" title="' + MyX.esc(MyX.L.close) + '">&times;</button>'
            + '<div class="myx-modal-head"><h2>' + MyX.esc(title) + '</h2></div>'
            + '<div class="myx-modal-body">' + body + '</div></div></div>';
    },

    post: function (action, data, cb) {
        $.ajax({
            url: MyX.base() + '&action=' + action,
            type: 'POST',
            data: $.extend({ token: MyX.token }, data),
            dataType: 'json',
            success: function (res) { cb(res || { result: false }); },
            error: function (xhr) { cb({ result: false, error: 'HTTP ' + xhr.status + ' ' + (xhr.responseText || '').replace(/<[^>]+>/g, '').substr(0, 300) }); }
        });
    },

    /** README dell'extra (HTML già ripulito dal server) */
    readme: function (it) {
        var m = MyX.openModal(MyX.modalShell('myx-readme', it.title + ' · README', '<p class="myx-muted"><i class="fa fa-spinner fa-spin"></i> ' + MyX.esc(MyX.L.loading) + '</p>'));
        MyX.post('readme', { pkg: it.id }, function (res) {
            m.find('.myx-modal-body').html(res.result ? '<div class="myx-readme-body">' + res.html + '</div>'
                : '<div class="alert alert-warning">' + MyX.esc(res.error || MyX.L.readme_missing) + '</div>');
        });
    },

    /** Note dell'ultima release (HTML già ripulito dal server), utili prima di un aggiornamento */
    notes: function (it) {
        var m = MyX.openModal(MyX.modalShell('myx-readme', it.title + ' · ' + MyX.L.release_notes + ' ' + it.version, '<p class="myx-muted"><i class="fa fa-spinner fa-spin"></i> ' + MyX.esc(MyX.L.loading) + '</p>'));
        MyX.post('notes', { pkg: it.id }, function (res) {
            m.find('.myx-modal-body').html(res.result ? '<div class="myx-readme-body">' + res.html + '</div>'
                : '<div class="alert alert-warning">' + MyX.esc(res.error || MyX.L.notes_missing) + '</div>');
        });
    },

    /** Disinstallazione: anteprima dal server, scelta di elementi e file, conferma */
    uninstall: function (id) {
        var it = MyX.find(id), L = MyX.L, e = MyX.esc;
        if (!it) { return; }
        var m = MyX.openModal(MyX.modalShell('myx-uninstall', L.uninst_title.replace('%s', it.title),
            '<p class="myx-muted"><i class="fa fa-spinner fa-spin"></i> ' + e(L.uninst_preparing) + '</p>'));
        MyX.post('uninstall_preview', { pkg: id }, function (res) {
            var body = m.find('.myx-modal-body');
            if (!res.result) { body.html('<div class="alert alert-danger">' + e(res.error || L.uninst_failed) + '</div>'); return; }
            var html = '<p>' + e(L.uninst_intro) + '</p>';
            if (!res.from_package) { html += '<div class="alert alert-warning">' + e(L.uninst_no_archive) + '</div>'; }
            html += '<h4>' + e(L.uninst_components) + '</h4>';
            if (!res.components.length) { html += '<p class="myx-muted">' + e(L.uninst_none) + '</p>'; }
            var groups = {};
            $.each(res.components, function (i, c) { (groups[c.type] = groups[c.type] || []).push(c); });
            $.each(['snippet', 'chunk', 'plugin', 'module', 'template', 'tv'], function (i, t) {
                if (!groups[t]) { return; }
                html += '<div class="myx-un-group"><strong>' + e(MyX.typeLabel(t)) + '</strong>';
                $.each(groups[t], function (j, c) {
                    html += '<label class="myx-un-row' + (c.blocked ? ' is-blocked' : '') + '"><input type="checkbox" name="c" value="' + e(c.key) + '"'
                        + (c.blocked ? ' disabled' : ' checked') + (t === 'tv' && c.warning ? ' data-tv-used="1"' : '') + '> '
                        + '<span><b>' + e(c.name) + '</b> ' + (c.version ? '<span class="myx-version">' + e(c.version) + '</span> ' : '')
                        + '<small>' + e(c.description) + '</small>'
                        + (c.copies > 1 ? '<br><small class="myx-muted">' + e(L.uninst_copies.replace('%d', c.copies)) + '</small>' : '')
                        + (c.warning ? '<br><small class="myx-un-warn"><i class="fa fa-exclamation-triangle"></i> ' + e(c.warning) + '</small>' : '')
                        + '</span></label>';
                });
                html += '</div>';
            });
            if (res.files.length) {
                html += '<h4>' + e(L.uninst_files) + '</h4><label class="myx-un-row"><input type="checkbox" class="myx-un-files"> <span><b>'
                    + e(L.uninst_remove_files.replace('%d', res.files.length)) + '</b><br><small class="myx-muted">' + e(L.uninst_files_hint) + '</small></span></label>'
                    + '<div class="myx-un-filelist">' + $.map(res.files, function (f) { return e(f); }).join('<br>') + '</div>';
            }
            // file fuori dalle cartelle consentite (es. il tema in manager/): non si toccano, ma chi disinstalla deve saperlo
            var other = !res.other || !res.other.length ? '' : '<h4>' + e(L.uninst_other) + '</h4><ul class="myx-un-other">'
                + $.map(res.other, function (f) { return '<li><strong>' + e(f.name) + '</strong> <span class="myx-muted">(' + e(f.files) + ')</span></li>'; }).join('')
                + '</ul><p><small class="myx-muted">' + e(L.uninst_other_hint) + '</small></p>';
            html += other;
            html += '<label class="myx-un-row myx-un-backup-row"><input type="checkbox" class="myx-un-backup"> <span>' + e(L.uninst_make_backup) + '</span></label>';
            html += '<div class="myx-modal-foot myx-un-foot"><button type="button" class="btn btn-secondary myx-un-cancel">' + e(L.uninst_cancel) + '</button> '
                + '<button type="button" class="btn btn-danger myx-un-go"><i class="fa fa-trash"></i> ' + e(L.uninst_confirm) + '</button></div>';
            body.html(html);
            body.find('.myx-un-cancel').on('click', MyX.closeModal);
            body.find('.myx-un-go').on('click', function () {
                var comps = body.find('input[name="c"]:checked').map(function () { return this.value; }).get();
                var files = body.find('.myx-un-files').is(':checked') ? res.files : [];
                if (!comps.length && !files.length) { alert(L.uninst_nothing); return; }
                if (body.find('input[name="c"][data-tv-used]:checked').length && !confirm(L.uninst_tv_confirm)) { return; }
                $(this).prop('disabled', true).find('.fa').attr('class', 'fa fa-spinner fa-spin');
                MyX.post('uninstall', { pkg: id, components: comps, files: files, backup: body.find('.myx-un-backup').is(':checked') ? 1 : 0 }, function (r) {
                    var out = '';
                    if (r.removed && r.removed.length) { out += '<p class="myx-un-ok"><i class="fa fa-check"></i> ' + e(L.uninst_done.replace('%s', r.removed.join(', '))) + (r.files ? ' + ' + r.files + ' file' : '') + '</p>'; }
                    else if (r.files) { out += '<p class="myx-un-ok"><i class="fa fa-check"></i> ' + e(L.uninst_done.replace('%s', r.files + ' file')) + '</p>'; }
                    if (r.skipped && r.skipped.length) { out += '<p class="myx-un-warn">' + e(L.uninst_skipped.replace('%s', r.skipped.join(', '))) + '</p>'; }
                    if (r.errors && r.errors.length) { out += '<p class="myx-un-warn">' + e(L.uninst_failed) + ': ' + e(r.errors.join(', ')) + '</p>'; }
                    if (r.error) { out += '<div class="alert alert-danger">' + e(r.error) + '</div>'; }
                    if (r.backup) { out += '<p class="myx-muted"><small>' + e(L.uninst_backup.replace('%s', r.backup)) + '</small></p>'; }
                    if (r.removed && r.removed.length || r.files) { out += other; }
                    body.html(out + '<div class="myx-modal-foot"><button type="button" class="btn btn-secondary myx-un-cancel">' + e(L.close) + '</button></div>');
                    body.find('.myx-un-cancel').on('click', MyX.closeModal);
                    MyX.reloadOnClose = true;   // l'elenco si aggiorna alla chiusura (ricaricandolo ora si chiuderebbe l'esito)
                });
            });
        });
    },

    closeModal: function () {
        $('.myx-modal-overlay').remove();
        $(document).off('keydown.myxmodal');
        if (MyX.onClose) {
            var closed = MyX.onClose;
            MyX.onClose = null;
            closed();
        }
        if (MyX.reloadOnClose) {
            MyX.reloadOnClose = false;
            MyX.load(false);
        }
    },

    missingFavorites: function () {
        var todo = [], skip = [];
        $.each(MyX.items, function (i, it) {
            if (!it.favorite || it.cls !== 'pack_install') { return; }
            todo.push(it); // dalla 1.6.1 tutti con l'installer veloce
        });
        return { todo: todo, skip: skip };
    },

    updateFavBox: function () {
        var m = MyX.missingFavorites(), n = m.todo.length + m.skip.length;
        $('#myx_fav_box').toggle(n > 0 || $('#myx_fav_status').html() !== '');
        $('#myx_fav_install').toggle(n > 0 && !MyX.readOnly()).prop('disabled', false);
        $('#myx_fav_box .myx-fav-count').text('(' + n + ')');
    },

    /** Il pacchetto ha cartelle fuori da quelle consentite (es. manager/): cb('allowed' | '' se si annulla) */
    askFolders: function (res, cb) {
        var L = MyX.L, e = MyX.esc, answer = '';
        var m = MyX.openModal(MyX.modalShell('myx-folders', res.title, '<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> ' + e(L.folders_text) + '</div><ul>'
            + $.map(res.folders, function (f) { return '<li><strong>' + e(f.name) + '</strong> <span class="myx-muted">(' + e(f.files) + ')</span></li>'; }).join('') + '</ul>'
            + '<p>' + e(L.folders_hint) + '</p><div class="myx-modal-foot myx-un-foot"><button type="button" class="btn btn-secondary" data-folders="">' + e(L.uninst_cancel) + '</button> '
            + '<button type="button" class="btn btn-secondary" data-folders="allowed">' + e(L.folders_allowed.replace('%s', res.allowed)) + '</button></div>'));
        MyX.onClose = function () { cb(answer); };
        m.find('[data-folders]').on('click', function () { answer = $(this).attr('data-folders'); MyX.closeModal(); });
    },

    /** Installazione veloce via AJAX; cb(ok, errore): errore null se si annulla */
    installRequest: function (id, ver, cb, folders) {
        var q = '&action=install&method=fast&pkg=' + encodeURIComponent(id) + '&ver=' + encodeURIComponent(ver) + '&token=' + encodeURIComponent(MyX.token);
        $.ajax({
            url: MyX.base() + q,
            type: 'POST',
            data: { method: 'fast', token: MyX.token, folders: folders || '' },
            dataType: 'json',
            success: function (res) {
                if (res && res.ask === 'folders' && !folders) {
                    MyX.askFolders(res, function (choice) {
                        if (choice) { MyX.installRequest(id, ver, cb, choice); } else { cb(false, null); }
                    });
                    return;
                }
                cb(!!(res && res.result), res && res.error ? res.error : '');
            },
            error: function (xhr) { cb(false, 'HTTP ' + xhr.status + ' ' + (xhr.responseText || '').replace(/<[^>]+>/g, '').substr(0, 300)); }
        });
    },

    /** Installa in sequenza i preferiti non installati (solo installazione veloce). */
    installFavorites: function () {
        var m = MyX.missingFavorites(), L = MyX.L;
        var names = function (list) { return $.map(list, function (it) { return '• ' + it.title + ' ' + it.version; }).join('\n'); };
        if (!m.todo.length) {
            alert(L.install_favorites_none + (m.skip.length ? '\n\n' + L.install_favorites_skipped + '\n' + names(m.skip) : ''));
            return;
        }
        if (!confirm(L.install_favorites_confirm + '\n' + names(m.todo) + (m.skip.length ? '\n\n' + L.install_favorites_skipped + '\n' + names(m.skip) : ''))) {
            return;
        }
        var status = $('#myx_fav_status').empty(), i = 0;
        $('#myx_fav_install').prop('disabled', true);
        $('.item_list .catalog_item').addClass('blocked');
        var next = function () {
            if (i >= m.todo.length) {
                status.append('<div><strong>' + MyX.esc(L.install_favorites_done) + '</strong></div>');
                $('.item_list .catalog_item').removeClass('blocked');
                MyX.load(false);
                return;
            }
            var it = m.todo[i++];
            var row = $('<div><i class="fa fa-spinner fa-spin"></i> ' + MyX.esc(it.title + ' ' + it.version) + '</div>').appendTo(status);
            MyX.installRequest(it.id, it.version, function (ok, err) {
                row.html(ok ? '<span class="ok"><i class="fa fa-check"></i> ' + MyX.esc(it.title + ' ' + it.version) + '</span>'
                            : '<span class="ko"><i class="fa fa-times"></i> ' + MyX.esc(it.title) + ': ' + MyX.esc(err === null ? MyX.L.folders_skipped : err) + '</span>');
                next();
            });
        };
        next();
    },

    /**
     * Novità e Aggiornamenti disponibili: entrando l'ordinamento passa a "Data ↓" (ultima release in cima); uscendo
     * torna quello di prima. Il cambio non viene salvato nel browser; se l'utente sceglie un altro ordinamento dentro
     * la categoria, resta quello.
     */
    sortForCategory: function () {
        if (MyX.current === 'new' || MyX.current === 'updates') {
            if (MyX.sortBeforeNew == null && MyX.sort !== 'date') {
                MyX.sortBeforeNew = MyX.sort;
                MyX.sort = 'date';
                $('#store_sort').val('date');
            }
        } else if (MyX.sortBeforeNew != null) {
            MyX.sort = MyX.sortBeforeNew;
            MyX.sortBeforeNew = null;
            $('#store_sort').val(MyX.sort);
        }
    },

    /** Utente in sola lettura (Users who can install and uninstall): nessuna installazione dal browser */
    readOnly: function () { return $('body').hasClass('myx-readonly'); },

    /** Installazione: veloce di default; full = installer con opzioni (dalla finestra dei dettagli) */
    install: function (el, full) {
        var id = el.attr('data-id'), it = MyX.find(id);
        if (!it || MyX.readOnly()) { return; }
        var ver = el.find('select[name=link]').val() || it.version;
        var q = '&action=install&pkg=' + encodeURIComponent(id) + '&ver=' + encodeURIComponent(ver) + '&token=' + encodeURIComponent(MyX.token);

        if (full) {
            // installer completo con opzioni, in un iframe (come lo Store originale)
            $.fancybox.open({ href: MyX.base() + q, type: 'iframe', padding: 0, afterClose: function () { MyX.load(false); } });
            return;
        }
        $('.item_list .catalog_item').addClass('blocked');
        el.find('.loader').show();
        MyX.installRequest(id, ver, function (ok, err) {
            el.find('.loader').hide();
            $('.item_list .catalog_item').removeClass('blocked');
            if (err === null) { return; } // annullata alla domanda sulle cartelle: nel sito non è cambiato nulla
            if (!ok) {
                alert(MyX.L.install_error + ':\n\n' + (err || '?'));
                return;
            }
            var inf = el.find('.informer-ok');
            inf.css({ display: 'block', opacity: 0 }).animate({ opacity: 1 }, 500, function () {
                inf.delay(1500).animate({ opacity: 0 }, 1500, function () { inf.hide(); MyX.load(false); });
            });
        });
    },

    initUpload: function () {
        var file = null;
        $('#install_file').on('change', function () { file = this.files[0]; });
        $('#install_file_btn').on('click', function () {
            if (!file) { return; }
            // oltre il limite di PHP il server riceverebbe una richiesta vuota: avviso subito, senza inviare
            var max = parseInt($('#store_config').attr('data-max-upload'), 10) || 0;
            if (max && file.size > max) {
                var mb = function (b) { return (b / 1048576).toFixed(1) + ' MB'; };
                $('#install_file_resp').html(MyX.esc(file.name) + '<br>' + MyX.esc((MyX.L.error_upload_size || '%s > %s').replace('%s', mb(file.size)).replace('%s', mb(max))));
                return;
            }
            $('#install_file_resp').html('');
            var send = function (folders) {
            var data = new FormData($('#install_file_form')[0]);
            if (folders) { data.append('folders', folders); }
            $('#install_file_prg').fadeIn();
            $('#install_file_btn').fadeOut();
            $.ajax({
                url: MyX.base() + '&action=install_file&method=fast',
                type: 'POST',
                data: data,
                cache: false, contentType: false, processData: false,
                xhr: function () {
                    var x = $.ajaxSettings.xhr();
                    if (x.upload) {
                        x.upload.addEventListener('progress', function (e) {
                            if (e.lengthComputable) { $('#install_file_prg').attr({ value: e.loaded, max: e.total }); }
                        }, false);
                    }
                    return x;
                }
            }).always(function (resp) {
                if (resp && resp.ask === 'folders') {
                    MyX.askFolders(resp, function (choice) {
                        if (choice) { send(choice); return; }
                        $('#install_file_resp').html(MyX.esc(file.name) + '<br>' + MyX.esc(MyX.L.folders_skipped));
                        $('#install_file_prg').fadeOut().attr({ value: 0 });
                        $('#install_file_btn').fadeIn();
                    });
                    return;
                }
                var text = typeof resp === 'string' ? resp : (resp && resp.responseText) || '';
                $('#install_file_resp').html(MyX.esc(file.name) + '<br>' + text);
                $('#install_file_prg').fadeOut().attr({ value: 0 });
                $('#install_file_btn').fadeIn();
                $('#install_file_form')[0].reset();
                file = null;
                MyX.load(false);
            });
            };
            send('');
        });
    }
};

$(function () { MyX.init(); });
