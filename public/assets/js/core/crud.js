/*
 * Record tables and the standard list page (toolbar, table, add / edit window),
 * driven by the definitions records/list.php returns.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;

  const CELL = {
    primary: (v) => '<span class="cell-primary">' + ui.esc(v) + '</span>',
    plate: (v) => (v ? '<span class="plate">' + ui.esc(v) + '</span>' : '<span class="muted">n/a</span>'),
    badge: (v) => (v ? ui.badge(v) : ''),
    bool: (v) => ui.badge(Number(v) ? 'Yes' : 'No', Number(v) ? 'success' : 'neutral'),
    tracker: (v) => ui.badge(Number(v) ? 'Tracking' : 'No GPS'),
    colour: (v) => '<span class="swatch" style="background:' + ui.esc(v) + '"></span> ' + ui.esc(v),
    date: (v) => ui.date(v),
    datetime: (v) => ui.date(v),
    percent: (v) => Number(v).toFixed(1) + '%',
    money: (v) => '<span class="' + (Number(v) < 0 ? 'negative' : '') + '">' + ui.money(v) + '</span>',
  };
  const PLAIN = { bool: (v) => (Number(v) ? 'Yes' : 'No'), tracker: (v) => (Number(v) ? 'Tracking' : 'No GPS'), date: ui.date, datetime: ui.date };
  const NUMERIC = ['money', 'number', 'percent'];

  function cell(c) {
    return function (v, type, row) {
      if (type === 'display') return c.render ? c.render(v, row) : CELL[c.type] ? CELL[c.type](v, row) : ui.esc(v);
      if (type === 'sort' || type === 'type') return v == null ? '' : v;
      if (v == null) return '';
      return PLAIN[c.type] ? PLAIN[c.type](v) : v;
    };
  }

  /**
   * DataTable from column definitions, with a totals footer, row buttons and optional check boxes.
   * opts: columns, exportName, actions(row) -> [{id,label}], onAction(id,row), select, onSelect(ids), order, extra (DataTables options)
   */
  w.records = function ($host, opts) {
    const cols = opts.columns;
    const chosen = new Set();
    const hasTotals = cols.some((c) => c.total);
    const lead = opts.select ? '<th class="no-export">' + '<input type="checkbox" data-all aria-label="Select all rows"></th>' : '';
    const end = opts.actions ? '<th class="no-export"><span class="sr-only">Actions</span></th>' : '';
    $host.html('<table class="display"><thead><tr>' + lead + cols.map((c) => '<th>' + ui.esc(c.label) + '</th>').join('') + end + '</tr></thead>' +
      (hasTotals ? '<tfoot><tr>' + (opts.select ? '<td></td>' : '') + cols.map(() => '<td></td>').join('') + (opts.actions ? '<td></td>' : '') + '</tr></tfoot>' : '') + '</table>');

    const defs = cols.map(function (c, i) {
      return { data: c.key, defaultContent: '', render: cell(c), responsivePriority: c.priority || (i === 0 ? 1 : 100 + i),
        className: (NUMERIC.indexOf(c.type) >= 0 ? 'dt-right num ' : '') + (c.hidden ? 'none' : '') };
    });
    if (opts.select) {
      defs.unshift({ data: 'id', orderable: false, searchable: false, responsivePriority: 1, className: 'no-export', render: (id, t) =>
        t === 'display' ? '<input type="checkbox" data-pick="' + id + '" aria-label="Select row"' + (chosen.has(Number(id)) ? ' checked' : '') + '>' : '' });
    }
    if (opts.actions) {
      defs.push({ data: null, orderable: false, searchable: false, responsivePriority: 2, className: 'dt-right no-export row-actions', render: (r, t) =>
        t === 'display' ? opts.actions(r).map((a) => '<button type="button" class="btn btn--ghost btn--sm" data-act="' + a.id + '" data-id="' + r.id + '">' + ui.esc(a.label) + '</button>').join('') : '' });
    }

    const dt = w.table($host.find('table'), $.extend({
      exportName: opts.exportName, columnButton: cols.length > 4, columns: defs, order: opts.order || [],
      exportRows: opts.select ? (_i, row) => !chosen.size || chosen.has(Number(row.id)) : undefined,
      footerCallback: function () {
        if (!hasTotals) return;
        const api = this.api();
        const rows = api.rows({ search: 'applied' }).data().toArray();
        cols.forEach(function (c, i) {
          const sum = rows.reduce((s, r) => s + Number(r[c.key] || 0), 0);
          $(api.column(i + (opts.select ? 1 : 0)).footer()).html(c.total ? (c.type === 'money' ? ui.money(sum) : sum) : i === 0 ? 'Total (' + rows.length + ')' : '');
        });
      },
    }, opts.extra || {}));

    const find = (id) => dt.rows().data().toArray().find((r) => Number(r.id) === Number(id));
    $host.on('click', '[data-act]', function () { opts.onAction($(this).data('act'), find($(this).data('id'))); });
    const changed = () => opts.onSelect && opts.onSelect(Array.from(chosen));
    $host.on('change', '[data-pick]', function () {
      chosen[this.checked ? 'add' : 'delete'](Number(this.dataset.pick));
      changed();
    });
    $host.on('change', '[data-all]', function () {
      const on = this.checked;
      dt.rows({ search: 'applied' }).data().toArray().forEach((r) => chosen[on ? 'add' : 'delete'](Number(r.id)));
      $host.find('[data-pick]').each(function () { this.checked = chosen.has(Number(this.dataset.pick)); });
      changed();
    });

    return {
      dt: dt,
      set: function (rows) {
        chosen.clear();
        $host.find('[data-all]').prop('checked', false);
        w.setRows(dt, rows);
        changed();
      },
      selected: () => Array.from(chosen),
      destroy: function () { dt.destroy(); $host.off().empty(); },
    };
  };

  /** Open the add / edit window for an entity; meta is records/list.php's meta. */
  function editRecord(entity, meta, row, onSaved, preset) {
    VMS.form.open({
      title: (row ? 'Edit ' : 'Add ') + meta.title.toLowerCase() + (row && (row.ref || row.fleet_no || row.name) ? ' · ' + (row.ref || row.fleet_no || row.name) : ''),
      fields: meta.fields, options: meta.options, values: row || preset || {}, size: meta.fields.length > 10 ? 'wide' : undefined,
      label: row ? 'Save changes' : 'Add ' + meta.title.toLowerCase(),
      files: meta.files ? { entity: entity, id: row ? row.id : 0 } : null,
      save: (data) => VMS.api.post('records/save.php', $.extend(data, { entity: entity, id: row ? row.id : '' })),
      onSaved: onSaved,
      remove: row ? (close) => deleteRecord(entity, meta, row, () => { close(); onSaved(); }) : null,
    });
  }

  function deleteRecord(entity, meta, row, onDone) {
    const name = row.ref || row.fleet_no || row.name || row.number || row.title || 'this record';
    ui.confirm('Delete ' + meta.title.toLowerCase() + ' ' + name + '? This cannot be undone.').then(function (ok) {
      if (!ok) return;
      VMS.api.post('records/delete.php', { entity: entity, id: row.id })
        .then(function (res) { ui.toast(res.message); onDone(); })
        .catch((err) => ui.toast(err.message, 'error'));
    });
  }

  /**
   * Standard list in a container. cfg: entity, title, add (label, or false), tabs [{id,label}], inTab(row,id),
   * filters [{key,label}], select, onSelect, actions(row), onAction, toolbar(html), note, order, onLoad(rows, meta)
   */
  function mount($host, cfg) {
    let alive = true;
    let table = null;
    let rows = [];
    let meta = null;
    let tab = cfg.tabs ? cfg.tabs[0].id : null;
    let filters = [];
    let tabs = null;
    $host.html('<div class="page-stack"><div data-tabs></div><div class="toolbar"><div class="toolbar" data-filters></div>' + (cfg.toolbar || '') + '<div class="spacer"></div>' +
      (cfg.add === false ? '' : '<button type="button" class="btn btn--primary" data-add disabled>+ ' + ui.esc(cfg.add) + '</button>') + '</div>' +
      '<div data-above></div><div class="card table-card" data-table>' + ui.skeleton(5) + '</div>' + (cfg.note ? '<p class="muted">' + ui.esc(cfg.note) + '</p>' : '') + '</div>');
    if (cfg.tabs) {
      tabs = w.tabStrip(cfg.tabs, function (id) { tab = id; show(); });
      $host.find('[data-tabs]').append(tabs);
    }

    const api = {
      reload: load,
      show: show,
      rows: () => rows,
      meta: () => meta,
      $host: $host,
      selected: () => (table ? table.selected() : []),
      edit: (row, preset) => editRecord(cfg.entity, meta, row, load, preset),
      destroy: function () { alive = false; if (table) table.destroy(); },
    };

    const passes = (r) => filters.every((f) => f.value() === '' || String(r[f.key] == null ? '' : r[f.key]) === f.value()) && (!cfg.where || cfg.where(r));
    function show() {
      if (!table) return;
      const base = rows.filter(passes);
      if (tabs) {
        const counts = {};
        cfg.tabs.forEach((t) => { counts[t.id] = base.filter((r) => cfg.inTab(r, t.id)).length; });
        tabs.setCounts(counts);
      }
      const list = cfg.tabs ? base.filter((r) => cfg.inTab(r, tab)) : base;
      table.set(list);
      if (cfg.onShow) cfg.onShow(list, tab, api);
    }

    function build() {
      (cfg.filters || []).forEach(function (f) {
        const values = Array.from(new Set(rows.map((r) => String(r[f.key] == null ? '' : r[f.key])))).filter(Boolean).sort();
        const el = w.dropdown([{ label: f.label, value: '__all' }].concat(values.map((v) => ({ label: f.text ? f.text(v) : v, value: v }))), { label: f.label, className: 'filter-select', selected: '__all' });
        $host.find('[data-filters]').append(el);
        el.addEventListener('change', show);
        filters.push({ key: f.key, value: () => (w.value(el) === '__all' ? '' : w.value(el)) });
      });
      table = w.records($host.find('[data-table]'), {
        columns: cfg.columns || meta.columns, exportName: cfg.title, select: cfg.select, order: cfg.order,
        onSelect: (ids) => cfg.onSelect && cfg.onSelect(ids, api),
        actions: cfg.actions || (() => [{ id: 'edit', label: 'Edit' }, { id: 'delete', label: 'Delete' }]),
        onAction: function (id, row) {
          if (id === 'edit') api.edit(row);
          else if (id === 'delete') deleteRecord(cfg.entity, meta, row, load);
          else cfg.onAction(id, row, api);
        },
      });
      $host.find('[data-add]').prop('disabled', false).on('click', () => api.edit(null, cfg.preset));
      if (cfg.onReady) cfg.onReady(api);
    }

    function load() {
      return VMS.api.get('records/list.php', { entity: cfg.entity }).then(function (res) {
        if (!alive) return;
        rows = res.data;
        meta = res.meta;
        if (!table) build();
        show();
      }).catch(function (err) {
        if (alive && table) ui.toast(err.message, 'error');
        else if (alive) ui.errorState($host.find('[data-table]'), "We couldn't load this list. " + err.message, load);
      });
    }
    load();
    return api;
  }

  /** Register a standard list page. */
  function page(path, cfg) {
    let api = null;
    VMS.router.register(path, {
      title: cfg.title, module: cfg.module, admin: cfg.admin,
      render: function ($page) { api = mount($page, cfg); },
      destroy: function () { if (api) api.destroy(); api = null; $('smart-window.form-window').remove(); },
    });
  }

  VMS.crud = { mount: mount, page: page, edit: editRecord, remove: deleteRecord };
})(jQuery, window.VMS);
