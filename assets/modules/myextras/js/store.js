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
        MyX.sort = cfg.attr('data-sort') === 'date' ? 'date' : 'name';
        try {
            var saved = localStorage.getItem('myextras_sort');
            if (saved === 'name' || saved === 'date') { MyX.sort = saved; }
        } catch (e) {}
        // ricerca e ordinamento alti quanto i pulsanti della barra, con qualsiasi tema del manager
        var alignSort = function () {
            var h = $('#hide-side').outerHeight() || $('#store_search').outerHeight();
            if (h) { $('#store_search, #store_sort, #store_type').outerHeight(h); }
        };
        alignSort();
        $(window).on('resize', alignSort);
        $('#store_sort').val(MyX.sort).on('change', function () {
            MyX.sort = $(this).val() === 'date' ? 'date' : 'name';
            try { localStorage.setItem('myextras_sort', MyX.sort); } catch (e) {}
            MyX.renderList();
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
        $('.item_list').on('click', '.item-more', function () {
            MyX.more($(this).closest('.catalog_item').attr('data-id'));
            return false;
        });
        $('#store_search').on('keyup', function () { MyX.search($(this).val()); });
        $('#store_refresh').on('click', function () { MyX.load(true); });
        $('#myx_fav_install').on('click', function () { MyX.installFavorites(); });
        MyX.initUpload();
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
        $('#store_refresh').prop('disabled', true);
        $.ajax({
            url: MyX.base() + '&action=api' + (refresh ? '&refresh=1' : '') + (background ? '&background=1' : ''),
            type: 'POST',
            data: { token: MyX.token },
            dataType: 'json',
            cache: false,
            success: function (data) {
                $('#store_refresh').prop('disabled', false);
                if (!data || !data.result) {
                    MyX.showErrors([data && data.error ? data.error : 'Errore']);
                    return;
                }
                MyX.items = data.items || [];
                MyX.categories = data.categories || [];
                MyX.showErrors(data.errors || []);
                $('#store_updated').text(MyX.L.catalog_updated + ': ' + data.updated + (data.cached ? ' (' + MyX.L.from_cache + ')' : ''));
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
                $('#store_refresh').prop('disabled', false);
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
        if (!exists) { MyX.current = 'all'; }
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
        var order = ['snippet', 'chunk', 'plugin', 'module', 'template', 'tv', 'package', 'other'], seen = {}, list = [];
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

    /** Nome (A→Z) oppure data dell'ultima release (più recenti prima; senza data in fondo, per nome). */
    sorted: function () {
        var byName = function (a, b) {
            var x = String(a.title).toLowerCase(), y = String(b.title).toLowerCase();
            return x < y ? -1 : (x > y ? 1 : 0);
        };
        var list = MyX.items.slice();
        if (MyX.sort !== 'date') { return list.sort(byName); }
        return list.sort(function (a, b) {
            var da = a.date || '', db = b.date || '';
            if (da === db) { return byName(a, b); }
            if (!da) { return 1; }
            if (!db) { return -1; }
            return da < db ? 1 : -1;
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
            if (img.attr('data-src')) { MyX.thumb(img, it ? it.avatar : ''); img.attr('src', img.attr('data-src')); } else { img.remove(); }
            var sel = $(this).find('select[name=link]');
            if (sel.find('option').length < 2) { sel.hide(); }
        });
        if (window.myxApplyLayout) { window.myxApplyLayout(); }
        MyX.search($('#store_search').val() || '');
    },

    /** Immagine che non si carica: ripiego sull'avatar del proprietario (GitHub), altrimenti la si toglie */
    thumb: function (img, avatar) {
        img.on('error', function () {
            var el = $(this);
            if (avatar && el.attr('src') !== avatar) { el.attr('src', avatar); } else { el.off('error').remove(); }
        });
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
        var html = '<div class="myx-modal-overlay"><div class="myx-modal" role="dialog" aria-modal="true" aria-labelledby="myx_modal_title">'
            + '<button type="button" class="myx-modal-close" title="' + e(L.close) + '" aria-label="' + e(L.close) + '">&times;</button>'
            + '<div class="myx-modal-head">'
            + (it.image ? '<img class="myx-modal-thumb" src="' + e(it.image) + '" alt="">' : '')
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
            + (it.homepage ? '<div class="myx-modal-foot"><a class="btn btn-secondary" href="' + e(it.homepage) + '" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> ' + e(L.homepage) + '</a></div>' : '')
            + '</div></div>';
        var m = $(html).appendTo('body');
        MyX.thumb(m.find('.myx-modal-thumb'), it.avatar);
        m.on('click', function (ev) { if (ev.target === this) { MyX.closeModal(); } });
        m.find('.myx-modal-close').on('click', MyX.closeModal).focus();
        $(document).on('keydown.myxmodal', function (ev) { if (ev.keyCode === 27) { MyX.closeModal(); } });
    },

    closeModal: function () {
        $('.myx-modal-overlay').remove();
        $(document).off('keydown.myxmodal');
    },

    isFull: function (it) {
        return it.type === 'package' || it.type === 'other';
    },

    missingFavorites: function () {
        var todo = [], skip = [];
        $.each(MyX.items, function (i, it) {
            if (!it.favorite || it.cls !== 'pack_install') { return; }
            (MyX.isFull(it) ? skip : todo).push(it);
        });
        return { todo: todo, skip: skip };
    },

    updateFavBox: function () {
        var m = MyX.missingFavorites(), n = m.todo.length + m.skip.length;
        $('#myx_fav_box').toggle(n > 0 || $('#myx_fav_status').html() !== '');
        $('#myx_fav_install').toggle(n > 0).prop('disabled', false);
        $('#myx_fav_box .myx-fav-count').text('(' + n + ')');
    },

    /** Installazione veloce via AJAX; cb(ok, errore) */
    installRequest: function (id, ver, cb) {
        var q = '&action=install&method=fast&pkg=' + encodeURIComponent(id) + '&ver=' + encodeURIComponent(ver) + '&token=' + encodeURIComponent(MyX.token);
        $.ajax({
            url: MyX.base() + q,
            type: 'POST',
            data: { method: 'fast', token: MyX.token },
            dataType: 'json',
            success: function (res) { cb(!!(res && res.result), res && res.error ? res.error : ''); },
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
                            : '<span class="ko"><i class="fa fa-times"></i> ' + MyX.esc(it.title) + ': ' + MyX.esc(err) + '</span>');
                next();
            });
        };
        next();
    },

    install: function (el) {
        var id = el.attr('data-id'), it = MyX.find(id);
        if (!it) { return; }
        var ver = el.find('select[name=link]').val() || it.version;
        var q = '&action=install&pkg=' + encodeURIComponent(id) + '&ver=' + encodeURIComponent(ver) + '&token=' + encodeURIComponent(MyX.token);

        if (MyX.isFull(it)) {
            // installer completo con opzioni, in un iframe (come lo Store originale)
            $.fancybox.open({ href: MyX.base() + q, type: 'iframe', padding: 0, afterClose: function () { MyX.load(false); } });
            return;
        }
        $('.item_list .catalog_item').addClass('blocked');
        el.find('.loader').show();
        MyX.installRequest(id, ver, function (ok, err) {
            el.find('.loader').hide();
            $('.item_list .catalog_item').removeClass('blocked');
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
            $('#install_file_resp').html('');
            $('#install_file_prg').fadeIn();
            $('#install_file_btn').fadeOut();
            $.ajax({
                url: MyX.base() + '&action=install_file&method=fast',
                type: 'POST',
                data: new FormData($('#install_file_form')[0]),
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
                var text = typeof resp === 'string' ? resp : (resp && resp.responseText) || '';
                $('#install_file_resp').html(MyX.esc(file.name) + '<br>' + text);
                $('#install_file_prg').fadeOut().attr({ value: 0 });
                $('#install_file_btn').fadeIn();
                $('#install_file_form')[0].reset();
                file = null;
                MyX.load(false);
            });
        });
    }
};

$(function () { MyX.init(); });
