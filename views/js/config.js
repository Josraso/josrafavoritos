/**
 * Josra Favoritos — página de configuración: editor de menús y exportar/importar.
 * Usa jQuery (siempre presente en las páginas legacy del back-office).
 */
(function ($) {
  'use strict';

  if (!$ || !window.jfavEditor) {
    return;
  }

  var E = window.jfavEditor;
  var T = E.i18n || {};
  var MAX_DEPTH = 2;

  var state = {
    tree: [],
    pages: [],
    showHidden: false,
    open: {},
    dirty: false,
    modal: null
  };

  /* ------------------------------------------------------------------ */
  /* Utilidades                                                          */
  /* ------------------------------------------------------------------ */

  function ok(msg) {
    if (typeof window.showSuccessMessage === 'function') { window.showSuccessMessage(msg); } else { window.alert(msg); }
  }

  function ko(msg) {
    if (typeof window.showErrorMessage === 'function') { window.showErrorMessage(msg); } else { window.alert(msg); }
  }

  function post(action, data) {
    data = data || {};
    data.jfav_action = action;
    return $.ajax({
      url: E.ajaxUrl + '&jfav_action=' + encodeURIComponent(action),
      type: 'POST',
      data: data,
      dataType: 'json'
    }).then(function (r) {
      if (!r || !r.success) {
        return $.Deferred().reject((r && r.error) || T.errBad.replace('%s', 200)).promise();
      }
      return r;
    }, function (xhr, status) {
      var code = xhr && xhr.status ? xhr.status : 0;
      var txt = xhr && xhr.responseText ? xhr.responseText : '';
      var j = null;
      try { j = JSON.parse(txt); } catch (e) { j = null; }
      var msg;
      if (j && j.error) {
        msg = j.error;
      } else if (!code) {
        msg = T.errNet;
      } else if (code === 401 || code === 403 || /<form[^>]+login/i.test(txt)) {
        msg = T.errLogin;
      } else {
        msg = String(code >= 400 ? T.errHttp : T.errBad).replace('%s', code);
      }
      return $.Deferred().reject(msg).promise();
    });
  }

  function cleanIcon(v) { return String(v || '').toLowerCase().replace(/[^a-z0-9_]/g, '').substring(0, 60); }

  function setDirty(d) {
    state.dirty = d;
    $('#jfav-ed-save').prop('disabled', !d);
    $('#jfav-ed-status').text(d ? T.unsaved : '');
  }

  function loadData(r) {
    state.tree = r.tree || [];
    state.pages = r.pages || [];
    var drift = parseInt(r.drift, 10) || 0;
    if (drift > 0) {
      $('#jfav-drift').show().find('.jfav-drift-text').text(String(T.drift).replace('%d', drift));
    } else {
      $('#jfav-drift').hide();
    }
    setDirty(false);
    render();
  }

  function eachNode(list, fn, parent) {
    (list || []).forEach(function (n) {
      fn(n, parent);
      eachNode(n.children, fn, n);
    });
  }

  function findNode(cls) {
    var found = null;
    eachNode(state.tree, function (n) { if (n.c === cls) { found = n; } });
    return found;
  }

  function findParent(cls) {
    var found = null;
    eachNode(state.tree, function (n, p) { if (n.c === cls) { found = p || null; } });
    return found;
  }

  function nodeHeight(n) {
    var h = 0;
    (n.children || []).forEach(function (c) { h = Math.max(h, 1 + nodeHeight(c)); });
    return h;
  }

  /* ------------------------------------------------------------------ */
  /* Árbol                                                               */
  /* ------------------------------------------------------------------ */

  function isOpen(n) {
    if (state.open.hasOwnProperty(n.c)) { return state.open[n.c]; }
    return n.depth === 0;
  }

  function renderNode(n) {
    if (n.hiddenNative && !n.active && !state.showHidden) {
      return null;
    }

    var $li = $('<li class="jfav-ed-node"></li>')
      .attr('data-c', n.c)
      .attr('data-depth', n.depth);

    var $row = $('<div class="jfav-ed-row"></div>');
    $row.append('<span class="jfav-ed-handle" title=""><i class="material-icons">drag_indicator</i></span>');

    var visibleChildren = (n.children || []).filter(function (c) { return state.showHidden || !c.hiddenNative || c.active; });
    var $toggle = $('<button type="button" class="jfav-ed-toggle"></button>');
    if (n.depth < MAX_DEPTH && visibleChildren.length) {
      $toggle.append($('<i class="material-icons"></i>').text(isOpen(n) ? 'expand_more' : 'chevron_right'));
    } else {
      $toggle.addClass('jfav-ed-toggle-empty');
    }
    $row.append($toggle);

    $row.append($('<i class="material-icons jfav-ed-icon"></i>').text(n.icon || (n.depth === 0 ? 'label' : 'subdirectory_arrow_right')).toggleClass('jfav-ed-noicon', !n.icon));
    $row.append($('<span class="jfav-ed-name"></span>').text(n.n));
    $row.append($('<code class="jfav-ed-code"></code>').text(n.c));

    if (!parseInt(n.active, 10)) { $row.append($('<span class="label label-default"></span>').text(T.hidden)); }
    if (n.custom) {
      var typeLabel = n.type === 'page' ? T.typePage : (n.type === 'url' ? T.typeUrl : T.typeGroup);
      $row.append($('<span class="label label-info"></span>').text(T.custom).attr('title', typeLabel));
    }
    if (n.renamed) { $row.append($('<span class="label label-warning"></span>').text(T.renamed)); }

    var $actions = $('<span class="jfav-ed-actions btn-group"></span>');
    $actions.append($('<button type="button" class="btn btn-default btn-xs jfav-ed-up"><i class="icon-arrow-up"></i></button>').attr('title', T.up));
    $actions.append($('<button type="button" class="btn btn-default btn-xs jfav-ed-down"><i class="icon-arrow-down"></i></button>').attr('title', T.down));
    $actions.append($('<button type="button" class="btn btn-default btn-xs jfav-ed-edit"><i class="icon-pencil"></i></button>').attr('title', T.edit));
    if (n.custom) {
      $actions.append($('<button type="button" class="btn btn-default btn-xs jfav-ed-del"><i class="icon-trash"></i></button>').attr('title', T['delete']));
    }
    $row.append($actions);
    $li.append($row);

    if (n.depth < MAX_DEPTH) {
      var $ul = $('<ul class="jfav-ed-list"></ul>').attr('data-parent', n.c).attr('data-level', n.depth + 1);
      (n.children || []).forEach(function (c) {
        var $c = renderNode(c);
        if ($c) { $ul.append($c); }
      });
      if (!isOpen(n)) { $li.addClass('jfav-ed-closed'); }
      $li.append($ul);
    }

    return $li;
  }

  function render() {
    var $root = $('<ul class="jfav-ed-list jfav-ed-root" data-parent="" data-level="0"></ul>');
    state.tree.forEach(function (n) {
      var $n = renderNode(n);
      if ($n) { $root.append($n); }
    });
    $('#jfav-ed-tree').empty().append($root);
    initSortable();
    applySearch();
  }

  function liHeight($li) {
    var h = 0;
    $li.children('ul').children('li.jfav-ed-node').each(function () {
      h = Math.max(h, 1 + liHeight($(this)));
    });
    return h;
  }

  function relevel($ul, level) {
    $ul.attr('data-level', level);
    $ul.children('li.jfav-ed-node').each(function () {
      $(this).attr('data-depth', level);
      $(this).children('ul').each(function () { relevel($(this), level + 1); });
    });
  }

  function initSortable() {
    if (!$.fn.sortable) {
      $('#jfav-ed-tree').addClass('jfav-ed-nodrag');
      return;
    }
    $('#jfav-ed-tree .jfav-ed-list').sortable({
      connectWith: '#jfav-ed-tree .jfav-ed-list',
      items: '> li.jfav-ed-node',
      handle: '.jfav-ed-handle',
      placeholder: 'jfav-ed-placeholder',
      tolerance: 'pointer',
      cursor: 'move',
      start: function (e, ui) {
        $('#jfav-ed-tree').addClass('jfav-ed-dragging');
        ui.placeholder.height(ui.item.children('.jfav-ed-row').outerHeight());
      },
      stop: function (e, ui) {
        $('#jfav-ed-tree').removeClass('jfav-ed-dragging');
        var level = parseInt(ui.item.parent().attr('data-level'), 10) || 0;
        if (level + liHeight(ui.item) > MAX_DEPTH) {
          $(this).sortable('cancel');
          ko(T.tooDeep);
          return;
        }
        relevel($('#jfav-ed-tree > ul.jfav-ed-root'), 0);
        setDirty(true);
      }
    });
  }

  function collect() {
    var items = [];
    $('#jfav-ed-tree ul.jfav-ed-list').each(function () {
      var parent = $(this).attr('data-parent') || '';
      $(this).children('li.jfav-ed-node').each(function (i) {
        items.push({ c: $(this).attr('data-c'), p: parent, i: i });
      });
    });
    return items;
  }

  function applySearch() {
    var q = $.trim($('#jfav-ed-search').val() || '').toLowerCase();
    var $nodes = $('#jfav-ed-tree li.jfav-ed-node');
    $nodes.removeClass('jfav-ed-hit jfav-ed-miss jfav-ed-searchopen');
    if (!q) {
      return;
    }
    $nodes.each(function () {
      var text = ($(this).children('.jfav-ed-row').find('.jfav-ed-name').text() + ' ' + $(this).attr('data-c')).toLowerCase();
      if (text.indexOf(q) !== -1) { $(this).addClass('jfav-ed-hit'); }
    });
    $nodes.each(function () {
      var $n = $(this);
      if ($n.hasClass('jfav-ed-hit') || $n.find('.jfav-ed-hit').length) {
        $n.addClass('jfav-ed-searchopen');
      } else {
        $n.addClass('jfav-ed-miss');
      }
    });
  }

  function load() {
    post('tree').then(loadData, function (err) {
      $('#jfav-ed-tree').html('<div class="alert alert-danger"></div>').find('.alert').text(err);
    });
  }

  function guardDirty() {
    return !state.dirty || window.confirm(T.confirmDiscard);
  }

  /* ------------------------------------------------------------------ */
  /* Modal de edición / alta                                             */
  /* ------------------------------------------------------------------ */

  function buildIconGrid() {
    var $grid = $('#jfav-m-icongrid').empty();
    (E.icons || []).forEach(function (ic) {
      $('<button type="button" class="jfav-m-iconopt"></button>')
        .attr('title', ic).attr('data-icon', ic)
        .append($('<i class="material-icons"></i>').text(ic))
        .appendTo($grid);
    });
  }

  function setIcon(v) {
    v = cleanIcon(v);
    $('#jfav-m-icon').val(v);
    $('#jfav-m-icon-preview').text(v || 'help_outline');
    $('#jfav-m-icongrid .jfav-m-iconopt').each(function () {
      $(this).toggleClass('active', $(this).attr('data-icon') === v);
    });
  }

  function buildNames(names) {
    var $box = $('#jfav-m-names').empty();
    (E.languages || []).forEach(function (l) {
      var $g = $('<div class="input-group jfav-m-lang"></div>');
      $g.append($('<span class="input-group-addon"></span>').text(String(l.iso_code).toUpperCase()));
      $g.append($('<input type="text" class="form-control" maxlength="64">').attr('data-lang', l.id_lang).val(names && names[l.id_lang] ? names[l.id_lang] : ''));
      $box.append($g);
    });
  }

  function collectNames() {
    var names = {};
    $('#jfav-m-names input').each(function () { names[$(this).attr('data-lang')] = $(this).val(); });
    return names;
  }

  /** Opciones de "Dentro de": raíz + niveles donde el menú cabe sin pasar de 3 niveles. */
  function buildParents(node, currentParent) {
    var $sel = $('#jfav-m-parent').empty();
    var height = node ? nodeHeight(node) : 0;
    var excluded = {};
    if (node) {
      excluded[node.c] = true;
      eachNode(node.children, function (c) { excluded[c.c] = true; });
    }
    if (height <= MAX_DEPTH) {
      $sel.append($('<option value=""></option>').text(T.root));
    }
    eachNode(state.tree, function (n) {
      if (n.depth >= MAX_DEPTH || excluded[n.c]) { return; }
      if (n.depth + 1 + height > MAX_DEPTH) { return; }
      var prefix = n.depth === 0 ? '' : '    — ';
      $sel.append($('<option></option>').val(n.c).text(prefix + n.n + (parseInt(n.active, 10) ? '' : ' (' + T.hidden + ')')));
    });
    $sel.val(currentParent || '');
  }

  function buildTargets(selected) {
    var $sel = $('#jfav-m-target').empty();
    $sel.append('<option value="">—</option>');
    (state.pages || []).forEach(function (p) {
      $sel.append($('<option></option>').val(p.c).text(p.label));
    });
    $sel.val(selected || '');
  }

  function toggleTypeFields(type) {
    $('#jfav-m-target-group').toggle(type === 'page');
    $('#jfav-m-url-group').toggle(type === 'url');
  }

  function setActive(on) {
    $('#jfav_m_active_on').prop('checked', !!on);
    $('#jfav_m_active_off').prop('checked', !on);
  }

  function openEdit(cls) {
    var n = findNode(cls);
    if (!n) { return; }
    var p = findParent(cls);
    state.modal = { mode: 'edit', node: n, parent: p ? p.c : '' };

    $('#jfav-m-title').text(T.edit + ': ' + n.n);
    $('#jfav-m-type-group').hide();
    buildNames(n.names);
    buildParents(n, p ? p.c : '');
    setIcon(n.icon);
    setActive(parseInt(n.active, 10));
    if (n.custom) {
      buildTargets(n.target);
      $('#jfav-m-url').val(n.url || '');
      toggleTypeFields(n.type);
    } else {
      toggleTypeFields('');
    }
    $('#jfav-m-class').text('class_name: ' + n.c + (n.module ? ' · módulo: ' + n.module : ''));
    $('#jfav-modal').modal('show');
  }

  function openAdd() {
    state.modal = { mode: 'add', node: null, parent: '' };
    $('#jfav-m-title').text($('#jfav-ed-add').text());
    $('#jfav-m-type-group').show();
    $('#jfav-m-type').val('group');
    buildNames({});
    buildParents(null, '');
    buildTargets('');
    $('#jfav-m-url').val('');
    setIcon('');
    setActive(1);
    toggleTypeFields('group');
    $('#jfav-m-class').text('');
    $('#jfav-modal').modal('show');
  }

  function saveModal() {
    var m = state.modal;
    if (!m) { return; }
    var data = {
      names: JSON.stringify(collectNames()),
      icon: cleanIcon($('#jfav-m-icon').val()),
      active: $('#jfav_m_active_on').is(':checked') ? 1 : 0,
      p: $('#jfav-m-parent').val() || '',
      target: $('#jfav-m-target').val() || '',
      url: $.trim($('#jfav-m-url').val() || '')
    };
    var action = 'addTab';
    if (m.mode === 'edit') {
      action = 'saveTab';
      data.c = m.node.c;
    } else {
      data.type = $('#jfav-m-type').val();
    }

    var $btn = $('#jfav-m-save').prop('disabled', true);
    post(action, data).then(function (r) {
      $('#jfav-modal').modal('hide');
      loadData(r);
      ok(T.saved);
    }, function (err) {
      ko(err);
    }).always(function () {
      $btn.prop('disabled', false);
    });
  }

  /* ------------------------------------------------------------------ */
  /* Eventos                                                             */
  /* ------------------------------------------------------------------ */

  $(function () {
    // Pestañas: recordar la última abierta (solo comodidad)
    try {
      var saved = window.localStorage.getItem('jfav_tab');
      if (saved && $('#jfav-tabs a[href="' + saved + '"]').length) {
        $('#jfav-tabs a[href="' + saved + '"]').tab('show');
      }
    } catch (e) { /* sin almacenamiento */ }
    $('#jfav-tabs a').on('shown.bs.tab click', function () {
      try { window.localStorage.setItem('jfav_tab', $(this).attr('href')); } catch (e) { /* nada */ }
    });

    // Favoritos
    $('#jfav-open-manager').on('click', function () {
      if (typeof window.jfavOpenManager === 'function') { window.jfavOpenManager(); }
    });
    $('#jfav-reset-home').on('click', function () {
      post('setHome', { reset: 1 }).then(function () { window.location.reload(); }, ko);
    });

    if (!E.canMenu) {
      return;
    }

    buildIconGrid();
    load();

    var $tree = $('#jfav-ed-tree');

    $tree.on('click', '.jfav-ed-toggle', function () {
      var $li = $(this).closest('li.jfav-ed-node');
      if ($(this).hasClass('jfav-ed-toggle-empty')) { return; }
      var open = $li.hasClass('jfav-ed-closed');
      $li.toggleClass('jfav-ed-closed', !open);
      state.open[$li.attr('data-c')] = open;
      $(this).find('i').text(open ? 'expand_more' : 'chevron_right');
    });

    $tree.on('click', '.jfav-ed-up, .jfav-ed-down', function () {
      var $li = $(this).closest('li.jfav-ed-node');
      if ($(this).hasClass('jfav-ed-up')) {
        var $prev = $li.prevAll('li.jfav-ed-node:visible').first();
        if ($prev.length) { $li.insertBefore($prev); setDirty(true); }
      } else {
        var $next = $li.nextAll('li.jfav-ed-node:visible').first();
        if ($next.length) { $li.insertAfter($next); setDirty(true); }
      }
    });

    $tree.on('click', '.jfav-ed-edit', function () {
      if (!guardDirty()) { return; }
      if (state.dirty) { render(); setDirty(false); }
      openEdit($(this).closest('li.jfav-ed-node').attr('data-c'));
    });

    $tree.on('click', '.jfav-ed-del', function () {
      if (!guardDirty() || !window.confirm(T.confirmDelete)) { return; }
      post('deleteTab', { c: $(this).closest('li.jfav-ed-node').attr('data-c') }).then(function (r) {
        loadData(r);
        ok(T.saved);
      }, ko);
    });

    $('#jfav-ed-save').on('click', function () {
      var $btn = $(this).prop('disabled', true);
      post('saveTree', { items: JSON.stringify(collect()) }).then(function (r) {
        loadData(r);
        ok(T.orderSaved);
      }, function (err) {
        $btn.prop('disabled', false);
        ko(err);
      });
    });

    $('#jfav-ed-add').on('click', function () {
      if (!guardDirty()) { return; }
      if (state.dirty) { render(); setDirty(false); }
      openAdd();
    });

    $('#jfav-ed-search').on('input keyup', applySearch);

    $('#jfav-ed-showhidden').on('change', function () {
      if (!guardDirty()) { $(this).prop('checked', state.showHidden); return; }
      state.showHidden = $(this).is(':checked');
      setDirty(false);
      render();
    });

    $('#jfav-ed-expand, #jfav-ed-collapse').on('click', function () {
      var open = this.id === 'jfav-ed-expand';
      eachNode(state.tree, function (n) { if (n.depth < MAX_DEPTH) { state.open[n.c] = open; } });
      $tree.find('li.jfav-ed-node').each(function () {
        var $t = $(this).children('.jfav-ed-row').find('.jfav-ed-toggle');
        if ($t.hasClass('jfav-ed-toggle-empty')) { return; }
        $(this).toggleClass('jfav-ed-closed', !open);
        $t.find('i').text(open ? 'expand_more' : 'chevron_right');
      });
    });

    $('#jfav-ed-reapply, #jfav-drift-reapply').on('click', function () {
      if (!guardDirty()) { return; }
      post('reapply').then(function (r) { loadData(r); ok(T.reapplied); }, ko);
    });

    $('#jfav-ed-reset').on('click', function () {
      if (!window.confirm(T.confirmReset)) { return; }
      post('reset').then(function (r) { loadData(r); ok(T.restored); }, ko);
    });

    // Modal
    $('#jfav-m-type').on('change', function () { toggleTypeFields($(this).val()); });
    $('#jfav-m-icon').on('input', function () { setIcon($(this).val()); });
    $('#jfav-m-icongrid').on('click', '.jfav-m-iconopt', function (e) {
      e.preventDefault();
      setIcon($(this).attr('data-icon'));
    });
    $('#jfav-m-save').on('click', saveModal);

    // Exportar / importar
    $('#jfav-io-file').on('change', function () {
      var file = this.files && this.files[0];
      if (!file || typeof window.FileReader === 'undefined') { return; }
      var reader = new window.FileReader();
      reader.onload = function (ev) { $('#jfav-io-json').val(ev.target.result); };
      reader.readAsText(file);
    });

    $('#jfav-io-import').on('click', function () {
      var json = $.trim($('#jfav-io-json').val() || '');
      if (!json) { ko(T.emptyImport); return; }
      if (!window.confirm(T.confirmImport)) { return; }
      var $btn = $(this).prop('disabled', true);
      post('import', { json: json }).then(function (r) {
        loadData(r);
        $('#jfav-io-json').val('');
        $('#jfav-io-file').val('');
        ok(T.imported);
      }, ko).always(function () { $btn.prop('disabled', false); });
    });
  });
})(window.jQuery);
