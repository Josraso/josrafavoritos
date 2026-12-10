/**
 * Josra Favoritos — se carga en todas las páginas del back-office (1.7 / 8 / 9).
 * Sin dependencias (vanilla JS): funciona igual en páginas legacy y Symfony.
 */
(function () {
  'use strict';

  var C = window.jfavConfig;
  if (!C || window.jfavLoaded) {
    return;
  }
  window.jfavLoaded = true;

  var T = C.i18n || {};
  var S = C.settings || {};
  var favs = C.favorites || [];
  var DROP_PARAMS = ['token', '_token', 'conf'];

  /* ------------------------------------------------------------------ */
  /* Utilidades                                                          */
  /* ------------------------------------------------------------------ */

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (k === 'text') { node.textContent = attrs[k]; }
        else if (k === 'className') { node.className = attrs[k]; }
        else if (k.indexOf('on') === 0 && typeof attrs[k] === 'function') { node.addEventListener(k.substring(2), attrs[k]); }
        else if (attrs[k] !== null && attrs[k] !== undefined) { node.setAttribute(k, attrs[k]); }
      });
    }
    (children || []).forEach(function (c) { if (c) { node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
    return node;
  }

  function icon(name, extra) {
    return el('i', { className: 'material-icons' + (extra ? ' ' + extra : ''), text: name || 'star', 'aria-hidden': 'true' });
  }

  function cleanIcon(v) { return String(v || '').toLowerCase().replace(/[^a-z0-9_]/g, '').substring(0, 60); }

  function post(action, data) {
    var fd = new FormData();
    fd.append('jfav_action', action);
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(C.ajaxUrl + '&jfav_action=' + encodeURIComponent(action), {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }, function () {
      throw new Error(T.errNet);
    }).then(function (r) {
      return r.text().then(function (txt) { return { status: r.status, txt: txt }; });
    }).then(function (res) {
      var j = null;
      try { j = JSON.parse(res.txt); } catch (e) { j = null; }
      if (j && !j.success && j.error) { throw new Error(j.error); }
      if (!j) {
        if (res.status === 401 || res.status === 403 || /<form[^>]+login/i.test(res.txt)) { throw new Error(T.errLogin); }
        throw new Error(String(res.status >= 400 ? T.errHttp : T.errBad).replace('%s', res.status));
      }
      if (!j.success) { throw new Error(T.errBad.replace('%s', res.status)); }
      return j;
    });
  }

  var toastTimer = null;
  function toast(msg, ok) {
    var t = document.getElementById('jfav-toast');
    if (!t) { t = el('div', { id: 'jfav-toast' }); document.body.appendChild(t); }
    t.className = ok === false ? 'jfav-ko jfav-show' : 'jfav-ok jfav-show';
    t.textContent = msg;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.className = t.className.replace(' jfav-show', ''); }, 2600);
  }

  /** Ruta relativa al directorio admin, sin tokens y con parámetros ordenados (clave del favorito). */
  function relUrl(href) {
    var a = document.createElement('a');
    a.href = href;
    if (a.host !== window.location.host) { return null; }
    var path = a.pathname;
    if (path.charAt(0) !== '/') { path = '/' + path; }
    if (path.indexOf(C.adminPath) === 0) {
      path = path.substring(C.adminPath.length);
    } else {
      // Carpeta admin servida con otra ruta (alias, subcarpeta, multitienda...): cortamos en index.php
      var k = path.indexOf('/index.php');
      if (k === -1) { return null; }
      path = path.substring(k + 1);
    }
    if (path === '') { path = 'index.php'; }
    if (!/^[A-Za-z0-9_\-.\/]+$/.test(path) || path.indexOf('..') !== -1) { return null; }
    var keep = [];
    a.search.replace(/^\?/, '').split('&').forEach(function (pair) {
      if (!pair) { return; }
      var key;
      try { key = decodeURIComponent(pair.split('=')[0]); } catch (e) { key = pair.split('=')[0]; }
      if (DROP_PARAMS.indexOf(key) === -1) { keep.push(pair); }
    });
    keep.sort();
    return path + (keep.length ? '?' + keep.join('&') : '');
  }

  var sfTokenCache = null;
  /** _token de Symfony de la sesión actual (se toma de cualquier enlace de la página). */
  function sfToken() {
    if (sfTokenCache !== null) { return sfTokenCache; }
    sfTokenCache = '';
    var m = window.location.search.match(/[?&]_token=([^&#]+)/);
    if (!m) {
      var links = document.querySelectorAll('a[href*="_token="]');
      for (var i = 0; i < links.length && !m; i++) {
        m = (links[i].getAttribute('href') || '').match(/[?&]_token=([^&#]+)/);
      }
    }
    if (m) { sfTokenCache = m[1]; }
    return sfTokenCache;
  }

  function finalHref(link) {
    var h = link.href || '#';
    if (link.sf) {
      var tk = sfToken();
      if (tk) { h += (h.indexOf('?') === -1 ? '?' : '&') + '_token=' + tk; }
    }
    return h;
  }

  var currentRel = relUrl(window.location.href);

  function currentFav() {
    if (!currentRel) { return null; }
    for (var i = 0; i < favs.length; i++) {
      if (favs[i].url === currentRel) { return favs[i]; }
    }
    return null;
  }

  function findMenu() {
    return document.querySelector('#nav-sidebar ul.main-menu') ||
      document.querySelector('nav.nav-bar ul.main-menu') ||
      document.querySelector('ul.main-menu');
  }

  /* ------------------------------------------------------------------ */
  /* Bloque de favoritos en el menú lateral                              */
  /* ------------------------------------------------------------------ */

  /** Bloque de favoritos plegado o desplegado (se recuerda en este navegador) */
  var SB_KEY = 'jfav_sb_collapsed';

  function sbCollapsed() {
    try { return window.localStorage.getItem(SB_KEY) === '1'; } catch (e) { return false; }
  }

  function toggleSidebar() {
    var now = !sbCollapsed();
    try { window.localStorage.setItem(SB_KEY, now ? '1' : '0'); } catch (e) { /* sin almacenamiento */ }
    renderSidebar();
  }

  function renderSidebar() {
    if (!S.sidebar) { return; }
    var menu = findMenu();
    if (!menu) { return; }

    Array.prototype.slice.call(menu.querySelectorAll('.jfav-sb')).forEach(function (n) { n.parentNode.removeChild(n); });

    var frag = document.createDocumentFragment();
    var collapsed = sbCollapsed();

    var arrow = icon(collapsed ? 'keyboard_arrow_down' : 'keyboard_arrow_up', 'jfav-sb-arrow');
    var title = el('li', {
      className: 'category-title jfav-sb jfav-sb-title' + (collapsed ? ' jfav-sb-closed' : ''),
      id: 'tab-JOSRAFAVORITOS',
      title: collapsed ? T.expand : T.collapse,
      role: 'button',
      tabindex: '0',
      'aria-expanded': collapsed ? 'false' : 'true',
      onclick: function (e) { e.preventDefault(); toggleSidebar(); },
      onkeydown: function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggleSidebar(); } }
    }, [
      el('span', { className: 'title', text: S.title || 'Favoritos' }),
      arrow,
      el('a', {
        href: '#', className: 'jfav-sb-manage', title: T.manage, 'aria-label': T.manage,
        onclick: function (e) { e.preventDefault(); e.stopPropagation(); openManager(); }
      }, [icon('edit')])
    ]);
    frag.appendChild(title);

    favs.forEach(function (f) {
      var a = el('a', { href: finalHref(f), className: 'link', title: f.name }, [
        icon(f.icon || 'star'),
        el('span', { text: f.name })
      ]);
      if (f.ext) { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener'); }
      var li = el('li', { className: 'link-levelone jfav-sb jfav-sb-item' + (f.url === currentRel ? ' link-active -active' : '') + (collapsed ? ' jfav-sb-hidden' : '') }, [a]);
      frag.appendChild(li);
    });

    if (!favs.length && S.buttons) {
      frag.appendChild(el('li', { className: 'link-levelone jfav-sb jfav-sb-empty' + (collapsed ? ' jfav-sb-hidden' : '') }, [
        el('span', { className: 'jfav-sb-hint', text: T.empty })
      ]));
    }

    menu.insertBefore(frag, menu.firstChild);
    // Por si otro módulo ya había escondido el título de Favoritos con un estilo en línea
    title.style.removeProperty('display');
  }

  /* ------------------------------------------------------------------ */
  /* Enlaces reales de los menús creados con el editor                   */
  /* ------------------------------------------------------------------ */

  function applyCustomLinks() {
    var links = C.customLinks || {};
    Object.keys(links).forEach(function (cls) {
      var L = links[cls];
      var li = document.getElementById('subtab-' + cls) || document.getElementById('tab-' + cls);
      var a = li ? li.querySelector('a') : null;
      if (!a) {
        a = document.querySelector('a[href*="controller=' + cls + '&"]') || document.querySelector('a[href$="controller=' + cls + '"]');
      }
      if (!a) { return; }
      if (L.group) {
        // Grupo sin submenús visibles: que no lleve a un controlador inexistente
        if ((a.getAttribute('href') || '').indexOf('controller=' + cls) !== -1) {
          a.setAttribute('href', '#');
          a.addEventListener('click', function (e) { e.preventDefault(); });
        }
        return;
      }
      a.setAttribute('href', finalHref(L));
      if (L.ext) { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener'); }
    });
  }

  /* ------------------------------------------------------------------ */
  /* Botones de la cabecera: favorito + página de inicio                 */
  /* ------------------------------------------------------------------ */

  var starBtn = null;
  var homeBtn = null;

  function findTitle() {
    var sels = [
      '.header-toolbar .title-row h1.title',
      '.header-toolbar .title-row .title',
      '.header-toolbar h1.title',
      '.page-head h2.page-title',
      '.page-head .page-title',
      'h1.page-title',
      '.content-div h1.title'
    ];
    for (var i = 0; i < sels.length; i++) {
      var list = document.querySelectorAll(sels[i]);
      for (var j = 0; j < list.length; j++) {
        if (isVisible(list[j])) { return list[j]; }
      }
    }
    return null;
  }

  function isVisible(n) {
    return !!(n && (n.offsetWidth || n.offsetHeight || n.getClientRects().length));
  }

  function defaultName(titleEl) {
    var txt = titleEl ? titleEl.textContent : '';
    txt = (txt || '').replace(/\s+/g, ' ').trim();
    if (!txt) {
      txt = (document.title || '').split(/\s[•|\-–]\s/)[0].trim();
    }
    return txt.substring(0, 120) || 'Favorito';
  }

  function defaultIcon() {
    var menu = findMenu();
    if (menu) {
      var i = menu.querySelector('li.link-levelone.-active > a i.material-icons') ||
        menu.querySelector('li.link-levelone.link-active > a i.material-icons') ||
        menu.querySelector('li.-active > a i.material-icons');
      if (i && !i.classList.contains('sub-tabs-arrow')) {
        var v = cleanIcon(i.textContent);
        if (v) { return v; }
      }
    }
    return 'star';
  }

  function refreshStar() {
    if (!starBtn) { return; }
    var on = !!currentFav();
    starBtn.classList.toggle('jfav-on', on);
    starBtn.querySelector('i').textContent = on ? 'star' : 'star_border';
    starBtn.setAttribute('title', on ? T.remove : T.add);
    starBtn.setAttribute('aria-label', on ? T.remove : T.add);
  }

  /** ¿La página actual es la página de inicio del empleado? */
  function homeIsCurrent() {
    var H = C.home || {};
    if (H.url) { return H.url === currentRel; }
    return !!H.isHome;
  }

  function refreshHome() {
    if (!homeBtn) { return; }
    var on = homeIsCurrent();
    homeBtn.classList.toggle('jfav-on', on);
    homeBtn.setAttribute('title', on ? T.isHome : T.setHome);
    homeBtn.setAttribute('aria-label', on ? T.isHome : T.setHome);
  }

  function setFavs(list) {
    favs = list || [];
    renderSidebar();
    refreshStar();
  }

  function renderButtons() {
    var wantStar = S.buttons && currentRel;
    var wantHome = S.homeBtn && currentRel;
    if (!wantStar && !wantHome) { return; }

    // Solo junto al título de la página: si no hay título visible (p. ej. la ficha de producto
    // de PS 8.1+/9) no se pone nada, para no tapar botones de la propia página
    var titleEl = findTitle();
    if (!titleEl) { return; }
    var name = defaultName(titleEl);
    var box = el('span', { className: 'jfav-actions' });

    if (wantStar) {
      starBtn = el('button', { type: 'button', className: 'jfav-btn jfav-star' }, [icon('star_border')]);
      starBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var f = currentFav();
        if (f) {
          post('remove', { id: f.id }).then(function (j) { setFavs(j.favorites); toast(T.removed); })
            .catch(function (err) { toast(err.message, false); });
        } else {
          openAddPopover(starBtn, name);
        }
      });
      box.appendChild(starBtn);
    }

    if (wantHome) {
      homeBtn = el('button', { type: 'button', className: 'jfav-btn jfav-home' }, [icon('home')]);
      homeBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var isHome = homeIsCurrent();
        C.home = C.home || {};
        post('setHome', { url: currentRel, cls: C.home.cls || '', reset: isHome ? 1 : 0 }).then(function (j) {
          C.home.url = j.homeUrl || '';
          C.home.isHome = j.isHome ? 1 : 0;
          refreshHome();
          toast(j.isHome ? T.homeSet : T.homeReset);
        }).catch(function (err) { toast(err.message, false); });
      });
      box.appendChild(homeBtn);
    }

    var row = titleEl.parentNode;
    if (row && row.classList && row.classList.contains('title-row')) {
      row.insertBefore(box, titleEl.nextSibling);
    } else {
      titleEl.appendChild(box);
    }
    refreshStar();
    refreshHome();
  }

  /**
   * Tras iniciar sesión, PrestaShop abre la página predeterminada del empleado. Si su página de
   * inicio es una URL concreta (p. ej. la configuración de un módulo) le llevamos allí una sola vez
   * por sesión.
   */
  function homeRedirect() {
    var H = C.home || {};
    if (!H.marker) { return false; }
    try {
      var prev = window.localStorage.getItem('jfav_landed');
      window.localStorage.setItem('jfav_landed', H.marker);
      if (prev === H.marker) { return false; }
    } catch (e) {
      return false;
    }
    if (!H.url || !H.href || !H.landing || H.url === currentRel) { return false; }
    window.location.replace(finalHref(H));
    return true;
  }

  /* ------------------------------------------------------------------ */
  /* Selector de iconos                                                  */
  /* ------------------------------------------------------------------ */

  function iconPicker(input, preview) {
    var grid = el('div', { className: 'jfav-icon-grid' });
    (C.icons || []).forEach(function (ic) {
      grid.appendChild(el('button', {
        type: 'button', className: 'jfav-icon-opt', title: ic,
        onclick: function (e) {
          e.preventDefault();
          input.value = ic;
          preview.textContent = ic;
          Array.prototype.forEach.call(grid.children, function (b) { b.classList.toggle('jfav-sel', b.title === ic); });
        }
      }, [icon(ic)]));
    });
    input.addEventListener('input', function () { preview.textContent = cleanIcon(input.value) || 'star'; });
    return grid;
  }

  /* ------------------------------------------------------------------ */
  /* Popover "Añadir a favoritos"                                        */
  /* ------------------------------------------------------------------ */

  var pop = null;

  function closePop() {
    if (pop && pop.parentNode) { pop.parentNode.removeChild(pop); }
    pop = null;
    document.removeEventListener('mousedown', outsidePop, true);
    document.removeEventListener('keydown', escPop, true);
  }
  function outsidePop(e) { if (pop && !pop.contains(e.target) && e.target !== starBtn && !starBtn.contains(e.target)) { closePop(); } }
  function escPop(e) { if (e.key === 'Escape') { closePop(); } }

  function openAddPopover(anchor, name) {
    closePop();
    var ic = defaultIcon();
    var nameInput = el('input', { type: 'text', className: 'form-control', maxlength: '120' });
    nameInput.value = name;
    var iconInput = el('input', { type: 'text', className: 'form-control', maxlength: '60' });
    iconInput.value = ic;
    var preview = icon(ic, 'jfav-preview');

    var save = el('button', { type: 'button', className: 'btn btn-primary btn-sm', text: T.add });
    var cancel = el('button', { type: 'button', className: 'btn btn-default btn-outline-secondary btn-sm', text: T.cancel, onclick: closePop });

    pop = el('div', { className: 'jfav-pop', role: 'dialog' }, [
      el('div', { className: 'jfav-pop-title', text: T.add }),
      el('label', { text: T.name }), nameInput,
      el('label', { text: T.icon }),
      el('div', { className: 'jfav-icon-row' }, [preview, iconInput]),
      iconPicker(iconInput, preview),
      el('div', { className: 'jfav-pop-actions' }, [cancel, save])
    ]);

    function doSave() {
      save.disabled = true;
      post('add', { url: currentRel, name: nameInput.value, icon: cleanIcon(iconInput.value) })
        .then(function (j) { closePop(); setFavs(j.favorites); toast(T.added); })
        .catch(function (err) { save.disabled = false; toast(err.message, false); });
    }
    save.addEventListener('click', doSave);
    nameInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); doSave(); } });

    document.body.appendChild(pop);
    var r = anchor.getBoundingClientRect();
    var left = Math.max(8, Math.min(r.left + window.pageXOffset, window.pageXOffset + document.documentElement.clientWidth - pop.offsetWidth - 8));
    pop.style.top = (r.bottom + window.pageYOffset + 6) + 'px';
    pop.style.left = left + 'px';
    nameInput.focus();
    nameInput.select();
    setTimeout(function () {
      document.addEventListener('mousedown', outsidePop, true);
      document.addEventListener('keydown', escPop, true);
    }, 0);
  }

  /* ------------------------------------------------------------------ */
  /* Gestor de favoritos (ordenar, renombrar, iconos, borrar, enlaces)   */
  /* ------------------------------------------------------------------ */

  function openManager() {
    closePop();
    var work = favs.map(function (f) { return { id: f.id, name: f.name, icon: f.icon, url: f.url }; });

    var list = el('div', { className: 'jfav-mgr-list' });
    var overlay;

    function close() {
      if (overlay && overlay.parentNode) { overlay.parentNode.removeChild(overlay); }
      document.removeEventListener('keydown', esc, true);
    }
    function esc(e) { if (e.key === 'Escape') { close(); } }

    function move(i, d) {
      var j = i + d;
      if (j < 0 || j >= work.length) { return; }
      var tmp = work[i]; work[i] = work[j]; work[j] = tmp;
      draw();
    }

    function draw() {
      list.innerHTML = '';
      if (!work.length) {
        list.appendChild(el('p', { className: 'jfav-mgr-empty', text: T.emptyManager }));
        return;
      }
      work.forEach(function (f, i) {
        var prev = icon(f.icon || 'star', 'jfav-preview');
        var iconIn = el('input', { type: 'text', className: 'form-control jfav-mgr-icon', list: 'jfav-icons-dl', title: T.icon, maxlength: '60' });
        iconIn.value = f.icon || '';
        iconIn.addEventListener('input', function () { f.icon = cleanIcon(iconIn.value); prev.textContent = f.icon || 'star'; });
        var nameIn = el('input', { type: 'text', className: 'form-control jfav-mgr-name', title: T.name, maxlength: '120' });
        nameIn.value = f.name;
        nameIn.addEventListener('input', function () { f.name = nameIn.value; });

        list.appendChild(el('div', { className: 'jfav-mgr-row' }, [
          prev, iconIn,
          el('div', { className: 'jfav-mgr-main' }, [nameIn, el('small', { className: 'jfav-mgr-url', text: f.url, title: f.url })]),
          el('button', { type: 'button', className: 'jfav-mini', title: T.up, onclick: function () { move(i, -1); } }, [icon('arrow_upward')]),
          el('button', { type: 'button', className: 'jfav-mini', title: T.down, onclick: function () { move(i, 1); } }, [icon('arrow_downward')]),
          el('button', { type: 'button', className: 'jfav-mini jfav-danger', title: T['delete'], onclick: function () { work.splice(i, 1); draw(); } }, [icon('delete')])
        ]));
      });
    }

    var dl = el('datalist', { id: 'jfav-icons-dl' });
    (C.icons || []).forEach(function (ic) { dl.appendChild(el('option', { value: ic })); });

    var newName = el('input', { type: 'text', className: 'form-control', placeholder: T.name, maxlength: '120' });
    var newUrl = el('input', { type: 'text', className: 'form-control', placeholder: 'https://... / index.php?controller=...' });
    var addBtn = el('button', {
      type: 'button', className: 'btn btn-default btn-outline-secondary', text: T.addLink,
      onclick: function () {
        var raw = (newUrl.value || '').trim();
        if (!raw) { return; }
        var url = /^https?:\/\//i.test(raw) ? (relUrl(raw) || raw) : raw.replace(/^\/+/, '');
        work.push({ id: 0, name: (newName.value || '').trim() || raw, icon: /^https?:\/\//i.test(url) ? 'link' : 'star', url: url });
        newName.value = '';
        newUrl.value = '';
        draw();
      }
    });

    var saveBtn = el('button', { type: 'button', className: 'btn btn-primary', text: T.save });
    saveBtn.addEventListener('click', function () {
      saveBtn.disabled = true;
      var items = work.map(function (f) { return { id: f.id, name: f.name, icon: f.icon, url: f.url }; });
      post('saveAll', { items: JSON.stringify(items) })
        .then(function (j) { setFavs(j.favorites); close(); toast(T.saved); })
        .catch(function (err) { saveBtn.disabled = false; toast(err.message, false); });
    });

    overlay = el('div', { className: 'jfav-overlay', onmousedown: function (e) { if (e.target === overlay) { close(); } } }, [
      el('div', { className: 'jfav-dialog', role: 'dialog' }, [
        el('div', { className: 'jfav-dialog-head' }, [
          el('span', {}, [icon('star'), document.createTextNode(' ' + T.myFavs)]),
          el('button', { type: 'button', className: 'jfav-mini', title: T.cancel, onclick: close }, [icon('close')])
        ]),
        el('div', { className: 'jfav-dialog-body' }, [
          dl,
          list,
          el('div', { className: 'jfav-mgr-add' }, [
            el('div', { className: 'jfav-mgr-add-title', text: T.addLink }),
            el('div', { className: 'jfav-mgr-add-row' }, [newName, newUrl, addBtn]),
            el('small', { className: 'jfav-help', text: T.addLinkHelp })
          ])
        ]),
        el('div', { className: 'jfav-dialog-foot' }, [
          el('button', { type: 'button', className: 'btn btn-default btn-outline-secondary', text: T.cancel, onclick: close }),
          saveBtn
        ])
      ])
    ]);

    draw();
    document.body.appendChild(overlay);
    document.addEventListener('keydown', esc, true);
  }

  /* ------------------------------------------------------------------ */
  /* Aviso: PrestaShop ha deshecho cambios de los menús                  */
  /* ------------------------------------------------------------------ */

  function renderDrift() {
    var D = C.drift;
    if (!D || !D.n) { return; }
    var hideKey = 'jfav_drift_hide';
    try { if (window.sessionStorage.getItem(hideKey) === String(D.n)) { return; } } catch (e) { /* sin almacenamiento */ }

    var host = document.querySelector('#main-div .content-div') || document.querySelector('.content-div') || document.getElementById('content');
    if (!host) { return; }

    var box;
    var apply = el('button', { type: 'button', className: 'btn btn-primary btn-sm', text: T.driftApply });
    apply.addEventListener('click', function () {
      apply.disabled = true;
      post('reapply', {}).then(function () {
        toast(T.reapplied);
        setTimeout(function () { window.location.reload(); }, 900);
      }).catch(function (err) { apply.disabled = false; toast(err.message, false); });
    });
    var hide = el('button', {
      type: 'button', className: 'close', title: T.driftHide, 'aria-label': T.driftHide,
      onclick: function () {
        try { window.sessionStorage.setItem(hideKey, String(D.n)); } catch (e) { /* idem */ }
        if (box && box.parentNode) { box.parentNode.removeChild(box); }
      }
    }, [el('span', { 'aria-hidden': 'true', text: '\u00d7' })]);

    box = el('div', { className: 'alert alert-warning jfav-drift', role: 'alert' }, [
      hide,
      el('p', { text: String(T.driftMsg).replace('%d', D.n) }),
      el('p', { className: 'jfav-drift-actions' }, [
        apply,
        el('a', { href: D.configUrl, className: 'btn btn-default btn-outline-secondary btn-sm', text: T.driftOpen })
      ])
    ]);
    host.insertBefore(box, host.firstChild);
  }

  // Accesible desde la página de configuración del módulo
  window.jfavOpenManager = openManager;

  ready(function () {
    try { if (homeRedirect()) { return; } } catch (e) { /* seguir */ }
    try { applyCustomLinks(); } catch (e) { /* no bloquear el back-office */ }
    try { renderSidebar(); } catch (e) { /* idem */ }
    try { renderButtons(); } catch (e) { /* idem */ }
    try { renderDrift(); } catch (e) { /* idem */ }
  });
})();
