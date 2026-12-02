/*
 * Supplier PO module: dashboard, purchase orders, invoices, suppliers, reports, budgets and settings.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  let table = null;
  let charts = [];

  function destroy() {
    if (table) table.destroy();
    table = null;
    charts.forEach((c) => c.destroy());
    charts = [];
    $('smart-window.form-window').remove();
  }
  const go = (path) => () => VMS.router.navigate(path, true);
  const sum = (rows, key) => rows.reduce((s, r) => s + Number(r[key] || 0), 0);

  // ------------------------------------------------------------------------
  // Dashboard
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/po-dashboard', {
    title: 'Supplier PO Dashboard',
    module: 'po',
    render: function ($page) {
      let month = w.iso(new Date()).slice(0, 7);
      $page.html('<div class="page-stack"><div class="toolbar"><label class="inline-field">Month <input class="input" type="month" data-month value="' + month + '"></label><div class="spacer"></div>' +
        '<a class="btn btn--secondary" data-link href="/vms/purchase-orders">View purchase orders</a></div><div data-body>' + ui.skeleton(6) + '</div></div>');
      function load() {
        VMS.api.get('po/summary.php', { month: month }).then(function (res) {
          const d = res.data;
          destroy();
          const none = d.budgets.filter((b) => b.state === 'no_budget');
          const over = d.budgets.filter((b) => b.state === 'over');
          let alerts = '';
          if (none.length) {
            alerts += '<div class="alert alert--warning" role="alert"><p class="alert__title">' + ui.esc(none.map((b) => b.dept).join(' and ')) + (none.length > 1 ? ' have' : ' has') + ' no budget for ' + ui.esc(d.month_label) + ', but ' +
              ui.money(sum(none, 'raised')) + ' of POs were raised.</p><div class="alert__body"><p>Set a monthly budget so overspend can be tracked instead of showing a negative balance.</p></div></div>';
          }
          if (over.length) alerts += '<div class="alert alert--danger" role="alert"><p class="alert__title">' + ui.esc(over.map((b) => b.dept).join(', ')) + ' over budget for ' + ui.esc(d.month_label) + '</p></div>';
          const $b = $page.find('[data-body]').html('<div class="page-stack">' + alerts + '<div class="grid-4">' +
            ui.statCard('Budget · ' + d.month_label, ui.money(d.budget), 'All departments') + ui.statCard('PO raised · ' + d.month_label, ui.money(d.month_total), d.month_count + ' purchase orders', 'info') +
            ui.statCard('Invoices received', ui.money(d.invoices_received), 'Dated in ' + d.month_label, 'success') + ui.statCard('Invoices pending', ui.money(d.invoices_pending), 'Approved, not yet invoiced', 'warning') + '</div><div class="grid-4">' +
            ui.statCard('Past POs', ui.money(d.fy_past), d.fy_label) + ui.statCard('Today and future POs', ui.money(d.fy_future), d.fy_label, 'info') + ui.statCard('Awaiting approval', d.awaiting_count, ui.money(d.awaiting_total), 'warning') +
            ui.statCard('Budget left · ' + d.month_label, ui.money(d.budget - d.month_total), 'Budget minus POs raised', d.budget < d.month_total ? 'danger' : 'success') + '</div>' +
            '<div class="grid-3"><section class="card card--padded" style="grid-column:span 2"><h2 class="card__title">Budget and POs · ' + ui.esc(d.fy_label) + '</h2><div class="chart-box"><canvas data-fy></canvas></div></section>' +
            '<section class="card card--padded"><h2 class="card__title">Payments this financial year</h2><ul class="mini-list">' + Object.keys(d.payments).map((k) => '<li><div class="row-between"><span class="cell-primary">' + k + '</span><span class="num">' + ui.money(d.payments[k].paid) +
            '</span></div><span class="cell-secondary">' + d.payments[k].count + ' invoices · ' + ui.money(d.payments[k].outstanding) + ' outstanding</span></li>').join('') + '</ul></section></div>' +
            '<section class="page-stack" style="gap:var(--spacing-sm)"><h2 class="card__title" style="margin:0">Budget by department · ' + ui.esc(d.month_label) + '</h2><div class="card table-card" data-table></div></section></div>');
          charts.push(w.columnChart($b.find('[data-fy]')[0], d.fy_chart.map((m) => m.label), [{ label: 'Budget', data: d.fy_chart.map((m) => m.budget) }, { label: 'PO total', data: d.fy_chart.map((m) => m.po) }]));
          table = w.records($b.find('[data-table]'), {
            exportName: 'Budget by department', extra: { paging: false },
            columns: [{ key: 'dept', label: 'Department', type: 'primary' }, { key: 'budget', label: 'Monthly budget', type: 'money', total: true, render: (v) => (v ? ui.money(v) : 'Not set') }, { key: 'raised', label: 'PO raised', type: 'money', total: true },
              { key: 'remaining', label: 'Remaining', type: 'money', render: (v, r) => (r.budget ? '<span class="' + (v < 0 ? 'negative' : '') + '">' + ui.money(v) + '</span>' : '<span class="muted">–</span>') },
              { key: 'state', label: 'Status', render: (v, r) => (v === 'over' ? ui.badge('Over by ' + ui.money(-r.remaining), 'danger') : v === 'no_budget' ? ui.badge('No budget set', 'warning') : ui.badge('Within budget', 'success')) }],
          });
          table.set(d.budgets);
        }).catch((err) => ui.errorState($page.find('[data-body]'), "We couldn't load the PO dashboard. " + err.message, load));
      }
      $page.find('[data-month]').on('change', function () { if (this.value) { month = this.value; load(); } });
      load();
    },
    destroy: destroy,
  });

  // ------------------------------------------------------------------------
  // Purchase orders
  // ------------------------------------------------------------------------
  const lineHtml = (l) => '<div class="po-line"><input class="input" data-k="description" maxlength="200" aria-label="Description" placeholder="Description" value="' + ui.esc(l.description) + '"><input class="input" data-k="quantity" type="number" min="0.01" step="0.01" aria-label="Quantity" placeholder="Qty" value="' +
    ui.esc(l.quantity) + '"><input class="input" data-k="unit_price" type="number" min="0" step="0.01" aria-label="Unit price" placeholder="Unit price" value="' + ui.esc(l.unit_price) + '"><span class="num" data-amount></span><button type="button" class="btn btn--ghost btn--sm" data-drop aria-label="Remove line">✕</button></div>';

  function editOrder(meta, po, onSaved) {
    const fields = [
      { name: 'po_date', label: 'PO date', type: 'date', required: true }, { name: 'supplier_id', label: 'Supplier', type: 'relation', list: 'suppliers', required: true },
      { name: 'project_id', label: 'Project', type: 'relation', list: 'projects', required: true }, { name: 'department_id', label: 'Department', type: 'relation', list: 'departments', required: true },
      { name: 'cost_centre_id', label: 'Cost centre', type: 'relation', list: 'costCentres', required: true },
    ];
    if (meta.vehicle_reg !== 'hidden') fields.push({ name: 'vehicle_reg', label: 'Vehicle reg', type: 'text', maxLength: 15, required: meta.vehicle_reg === 'required' });
    fields.push({ name: 'notes', label: 'Notes', type: 'textarea', maxLength: 1000, wide: true });
    const values = po || { po_date: w.iso(new Date()) };
    const win = ui.window(po ? 'Edit ' + po.po_number : 'Create purchase order',
      '<form class="form-grid" novalidate><div class="form-alert" hidden role="alert"></div>' + VMS.form.html(fields, values, meta.options) +
      '<div class="field" data-field="lines"><span class="field__label">Lines <span class="field__required">*</span></span><div data-lines></div><div class="row-between"><button type="button" class="btn btn--secondary btn--sm" data-add-line>+ Add line</button><b>Total <span class="num" data-total></span></b></div></div>' +
      '<datalist id="po-regs">' + meta.regs.map((r) => '<option value="' + ui.esc(r) + '">').join('') + '</datalist>' +
      '<div class="form-actions"><button type="button" class="btn btn--secondary" data-cancel>Cancel</button><button type="button" class="btn btn--secondary" data-save="0">Save draft</button><button type="submit" class="btn btn--primary">Submit for approval</button></div></form>', 'wide');
    const $form = win.$body.find('form');
    const $lines = $form.find('[data-lines]');
    VMS.form.bind($form, fields, values, meta.options);
    $form.find('[name=vehicle_reg]').attr('list', 'po-regs');
    $lines.html((po ? po.lines : [{ description: '', quantity: 1, unit_price: '' }]).map(lineHtml).join(''));

    const lines = () => $lines.find('.po-line').map(function () {
      const o = {};
      $(this).find('[data-k]').each(function () { o[this.dataset.k] = $.trim(this.value); });
      return o;
    }).get();
    function totals() {
      let t = 0;
      $lines.find('.po-line').each(function () {
        const a = Math.round(Number($(this).find('[data-k=quantity]').val()) * Number($(this).find('[data-k=unit_price]').val()) * 100) / 100 || 0;
        t += a;
        $(this).find('[data-amount]').text(ui.money(a));
      });
      $form.find('[data-total]').text(ui.money(t));
    }
    $lines.on('input', totals).on('click', '[data-drop]', function () {
      if ($lines.children().length > 1) $(this).closest('.po-line').remove();
      totals();
    });
    $form.on('click', '[data-add-line]', function () { $lines.append(lineHtml({ description: '', quantity: 1, unit_price: '' })); totals(); });
    $form.on('click', '[data-cancel]', win.close);
    totals();

    function submit(send) {
      const data = VMS.form.read($form, fields);
      const all = lines();
      const errors = VMS.form.check(fields, data);
      const bad = [];
      all.forEach(function (l, i) {
        if (!l.description) bad.push('Line ' + (i + 1) + ': enter a description.');
        else if (!(Number(l.quantity) > 0)) bad.push('Line ' + (i + 1) + ': quantity must be more than 0.');
        else if (l.unit_price === '' || Number(l.unit_price) < 0) bad.push('Line ' + (i + 1) + ': enter a unit price.');
      });
      if (bad.length) errors.lines = bad.join(' ');
      ui.fieldErrors($form, errors);
      const n = Object.keys(errors).length;
      $form.find('.form-alert').text(n ? 'Fix ' + n + ' field' + (n > 1 ? 's' : '') + ' to continue.' : '').prop('hidden', !n);
      if (n) return;
      const $btns = $form.find('.form-actions button').prop('disabled', true);
      VMS.api.post('po/save.php', $.extend(data, { id: po ? po.id : '', submit: send, lines: all })).then(function (res) {
        win.close();
        ui.toast(res.message);
        onSaved();
      }).catch(function (err) {
        const lineErrors = Object.keys(err.errors).filter((k) => /^lines\./.test(k)).map((k) => 'Line ' + (Number(k.split('.')[1]) + 1) + ': ' + err.errors[k]);
        if (lineErrors.length) err.errors.lines = lineErrors.join(' ');
        ui.fieldErrors($form, err.errors);
        $form.find('.form-alert').text(err.message).prop('hidden', false);
        $btns.prop('disabled', false);
      });
    }
    $form.on('submit', function (e) { e.preventDefault(); submit(true); });
    $form.on('click', '[data-save]', () => submit(false));
  }

  function viewOrder(meta, id, onChanged) {
    VMS.api.get('po/get.php', { id: id }).then(function (res) {
      const p = res.data;
      const m = res.meta;
      const fact = (k, v) => '<div><dt>' + k + '</dt><dd>' + v + '</dd></div>';
      const btn = (act, label, cls) => '<button type="button" class="btn btn--' + cls + '" data-do="' + act + '">' + label + '</button>';
      const win = ui.window(p.po_number,
        '<div class="page-stack"><div class="row-between">' + ui.badge(p.status) + '<b class="num">' + ui.money(p.total) + '</b></div><dl class="facts">' + fact('Date', ui.date(p.po_date)) + fact('Supplier', ui.esc(p.supplier)) + fact('Project', ui.esc(p.project)) +
        fact('Department', ui.esc(p.department)) + fact('Cost centre', ui.esc(p.cost_centre)) + (p.vehicle_reg ? fact('Vehicle reg', ui.esc(p.vehicle_reg)) : '') + fact('Created by', ui.esc(p.created_by_name || 'Unknown user') + ' on ' + ui.date(p.created_at)) +
        (p.approved_by_name ? fact(p.status === 'Rejected' ? 'Rejected by' : 'Approved by', ui.esc(p.approved_by_name) + ' on ' + ui.date(p.approved_at)) : '') + (p.notes ? fact('Notes', ui.esc(p.notes)) : '') + '</dl>' +
        '<div class="scroll-x"><table class="plain"><thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead><tbody>' + p.lines.map((l) => '<tr><td>' + ui.esc(l.description) + '</td><td class="num">' + l.quantity +
        '</td><td class="num">' + ui.money(l.unit_price) + '</td><td class="num">' + ui.money(l.quantity * l.unit_price) + '</td></tr>').join('') + '</tbody></table></div>' +
        '<h2 class="card__title" style="margin:0">Invoices</h2>' + (p.invoices.length ? '<ul class="mini-list">' + p.invoices.map((i) => '<li><div class="row-between"><span class="cell-primary">' + ui.esc(i.number) + '</span><span class="num">' + ui.money(i.amount) + '</span></div><span class="cell-secondary">' + ui.date(i.invoice_date) +
        ' · ' + ui.money(i.paid) + ' paid</span></li>').join('') + '</ul>' : '<p class="muted">No invoices yet.</p>') + '<div class="form-alert" hidden role="alert"></div>' +
        '<div class="form-actions">' + (m.can_delete ? btn('delete', 'Delete', 'ghost') : '') + (m.can_edit ? btn('edit', 'Edit', 'secondary') : '') + (m.can_decide ? btn('reject', 'Reject', 'secondary') + btn('approve', 'Approve', 'primary') : '') +
        (m.can_close ? btn('close', 'Close order', 'primary') : '') + '</div></div>', 'wide');
      const fail = (err) => win.$body.find('.form-alert').text(err.message).prop('hidden', false);
      const done = (r) => { win.close(); ui.toast(r.message); onChanged(); };
      win.$body.on('click', '[data-do]', function () {
        const act = this.dataset.do;
        if (act === 'edit') { win.close(); return setTimeout(() => editOrder(meta, p, onChanged), 350); }
        const ask = { delete: 'Delete ' + p.po_number + '? This cannot be undone.', reject: 'Reject ' + p.po_number + '?', close: 'Close ' + p.po_number + '? It can no longer be changed.' }[act];
        (ask ? ui.confirm(ask, { delete: 'Delete', reject: 'Reject', close: 'Close order' }[act]) : Promise.resolve(true)).then(function (ok) {
          if (!ok) return;
          VMS.api.post(act === 'delete' ? 'po/delete.php' : 'po/decide.php', { id: p.id, action: act }).then(done).catch(fail);
        });
      });
    }).catch((err) => ui.toast(err.message, 'error'));
  }

  VMS.router.register('/vms/purchase-orders', {
    title: 'Purchase Orders',
    module: 'po',
    render: function ($page) {
      let data = null;
      $page.html('<div class="page-stack"><div class="toolbar"><select class="input filter-select" data-status aria-label="Status"></select><select class="input filter-select" data-dept aria-label="Department"></select>' +
        '<label class="inline-field">From <input class="input" type="date" data-from></label><label class="inline-field">To <input class="input" type="date" data-to></label><div class="spacer"></div><button type="button" class="btn btn--primary" data-add hidden>+ Create PO</button></div>' +
        '<div class="card table-card" data-table></div><p class="muted" data-note>Totals exclude draft and rejected purchase orders. Choose “All statuses” to include them.</p></div>');
      table = w.records($page.find('[data-table]'), {
        exportName: 'Purchase orders', order: [[1, 'desc'], [0, 'desc']],
        columns: [
          { key: 'po_number', label: 'PO Number', type: 'primary' }, { key: 'po_date', label: 'Date', type: 'date' }, { key: 'supplier', label: 'Supplier', priority: 5 }, { key: 'department', label: 'Department' },
          { key: 'total', label: 'Total', type: 'money', total: true, priority: 3 }, { key: 'balance', label: 'Balance', type: 'money', total: true }, { key: 'invoiced', label: 'Invoiced', type: 'money', total: true }, { key: 'paid', label: 'Paid', type: 'money', total: true },
          { key: 'status', label: 'Status', type: 'badge', priority: 4 }, { key: 'approved_by_name', label: 'Approved By' }, { key: 'created_by_name', label: 'Created By' }, { key: 'created_at', label: 'Created Date', type: 'datetime' },
          { key: 'project', label: 'Project', hidden: true }, { key: 'cost_centre', label: 'Cost Centre', hidden: true }, { key: 'vehicle_reg', label: 'Vehicle Reg', hidden: true },
        ],
        actions: () => [{ id: 'view', label: 'View' }],
        onAction: (_id, row) => viewOrder(data.meta, row.id, load),
      });
      const val = (k) => $page.find('[data-' + k + ']').val();
      function show() {
        $page.find('[data-note]').prop('hidden', val('status') !== 'active');
        table.set(data.data.filter((r) => (val('status') === 'all' || (val('status') === 'active' ? data.meta.counted.indexOf(r.status) >= 0 : r.status === val('status'))) &&
          (!val('dept') || String(r.department_id) === val('dept')) && (!val('from') || r.po_date >= val('from')) && (!val('to') || r.po_date <= val('to'))));
      }
      function load() {
        VMS.api.get('po/list.php').then(function (res) {
          if (!table) return;
          if (!data) {
            $page.find('[data-status]').html('<option value="active">Active (counted)</option><option value="all">All statuses</option>' + res.meta.statuses.map((s) => '<option>' + s + '</option>').join(''));
            $page.find('[data-dept]').html('<option value="">All departments</option>' + res.meta.options.departments.map((d) => '<option value="' + d.value + '">' + ui.esc(d.label) + '</option>').join(''));
          }
          data = res;
          $page.find('[data-add]').prop('hidden', !res.meta.can_create);
          show();
        }).catch((err) => ui.errorState($page.find('[data-table]'), "We couldn't load purchase orders. " + err.message, go('/vms/purchase-orders')));
      }
      $page.find('[data-status],[data-dept],[data-from],[data-to]').on('change', show);
      $page.find('[data-add]').on('click', () => editOrder(data.meta, null, load));
      load();
    },
    destroy: destroy,
  });

  // ------------------------------------------------------------------------
  // Invoices and suppliers
  // ------------------------------------------------------------------------
  VMS.crud.page('/vms/invoices', {
    title: 'Invoices', module: 'po', entity: 'invoice', add: 'Add invoice',
    tabs: [{ id: 'all', label: 'All' }, { id: 'Pending', label: 'Pending' }, { id: 'Part paid', label: 'Part paid' }, { id: 'Paid', label: 'Paid' }],
    inTab: (r, id) => id === 'all' || r.status === id,
    filters: [{ key: 'supplier', label: 'All suppliers' }, { key: 'department', label: 'All departments' }],
  });
  VMS.crud.page('/vms/suppliers', { title: 'Suppliers', module: 'po', entity: 'supplier', add: 'Add supplier' });

  // ------------------------------------------------------------------------
  // Reports (pivot)
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/po-reports', {
    title: 'PO Reports',
    module: 'po',
    render: function ($page) {
      const DIMS = { department: 'Department', project: 'Project', cost_centre: 'Cost centre', supplier: 'Supplier', status: 'Status' };
      const opts = (o, none) => (none ? '<option value="">' + none + '</option>' : '') + Object.keys(o).map((k) => '<option value="' + k + '">' + o[k] + '</option>').join('');
      const now = new Date();
      const year = now.getFullYear();
      let data = null;
      $page.html('<div class="page-stack"><div class="toolbar no-print"><label class="inline-field">Rows <select class="input" data-row>' + opts(DIMS) + '</select></label><label class="inline-field">Then by <select class="input" data-then>' + opts(DIMS, 'Nothing') + '</select></label>' +
        '<label class="inline-field">Columns <select class="input" data-cols><option value="month">Months</option><option value="quarter">Quarters</option></select></label><label class="inline-field">Date <select class="input" data-basis><option value="po_date">PO date</option><option value="approved_at">Approved date</option></select></label>' +
        '<label class="inline-field">From <input class="input" type="date" data-from value="' + year + '-01-01"></label><label class="inline-field">To <input class="input" type="date" data-to value="' + year + '-12-31"></label>' +
        '<label class="inline-field">Status <select class="input" data-status></select></label><button type="button" class="btn btn--secondary" data-all="1">Expand all</button><button type="button" class="btn btn--secondary" data-all="0">Collapse all</button>' +
        '<button type="button" class="btn btn--secondary" data-csv>Download CSV</button><button type="button" class="btn btn--secondary" data-print>Print</button></div>' +
        '<div class="grid-4" data-kpi></div><div class="card scroll-x" data-pivot>' + ui.skeleton(6) + '</div></div>');
      $page.find('[data-then]').val('supplier');
      const val = (k) => $page.find('[data-' + k + ']').val();
      let last = [];

      function draw() {
        if (!data) return;
        const basis = val('basis');
        const bucket = (d) => (val('cols') === 'month' ? d.slice(0, 7) : d.slice(0, 4) + '-Q' + Math.ceil(Number(d.slice(5, 7)) / 3));
        const rows = data.data.filter(function (r) {
          const d = (r[basis] || '').slice(0, 10);
          const s = val('status');
          const wanted = s === 'all' || (s === 'active' ? data.meta.counted.indexOf(r.status) >= 0 : r.status === s);
          return d && wanted && (!val('from') || d >= val('from')) && (!val('to') || d <= val('to'));
        });
        $page.find('[data-kpi]').html(ui.statCard('PO value', ui.money(sum(rows, 'total')), rows.length + ' orders') + ui.statCard('Invoiced', ui.money(sum(rows, 'invoiced')), 'Against these orders', 'info') +
          ui.statCard('Paid', ui.money(sum(rows, 'paid')), 'Against these orders', 'success') + ui.statCard('Balance', ui.money(sum(rows, 'balance')), 'Not yet invoiced', 'warning'));
        if (!rows.length) { last = []; return $page.find('[data-pivot]').html(ui.emptyState('No orders match', 'Widen the dates or choose another status.')); }
        const cols = Array.from(new Set(rows.map((r) => bucket(r[basis])))).sort();
        const label = (c) => (c.length === 7 && c[5] !== 'Q' ? MONTHS[Number(c.slice(5)) - 1] + ' ' + c.slice(2, 4) : c.slice(5) + ' ' + c.slice(0, 4));
        const cells = (list) => cols.map((c) => sum(list.filter((r) => bucket(r[basis]) === c), 'total')).concat(sum(list, 'total'));
        const group = function (list, key) {
          const m = {};
          list.forEach((r) => { (m[r[key]] = m[r[key]] || []).push(r); });
          return Object.keys(m).sort().map((k) => ({ name: k, rows: m[k] }));
        };
        const td = (list) => cells(list).map((n) => '<td class="num">' + (n ? ui.money(n) : '–') + '</td>').join('');
        const then = val('then') === val('row') ? '' : val('then');
        last = [[DIMS[val('row')], then ? DIMS[then] : ''].concat(cols.map(label), 'Total')];
        let html = '<table class="plain pivot"><thead><tr><th>' + DIMS[val('row')] + (then ? ' / ' + DIMS[then] : '') + '</th>' + cols.map((c) => '<th class="num">' + label(c) + '</th>').join('') + '<th class="num">Total</th></tr></thead><tbody>';
        group(rows, val('row')).forEach(function (g, i) {
          const subs = then ? group(g.rows, then) : [];
          last.push([g.name, 'All'].concat(cells(g.rows)));
          html += '<tr class="pivot__group"><th scope="row">' + (subs.length ? '<button type="button" class="pivot__toggle" data-toggle="' + i + '" aria-expanded="false">▸</button> ' : '') + ui.esc(g.name) + '</th>' + td(g.rows) + '</tr>';
          subs.forEach(function (s) {
            last.push([g.name, s.name].concat(cells(s.rows)));
            html += '<tr class="pivot__sub" data-of="' + i + '" hidden><th scope="row">' + ui.esc(s.name) + '</th>' + td(s.rows) + '</tr>';
          });
        });
        last.push(['Total', ''].concat(cells(rows)));
        $page.find('[data-pivot]').html(html + '</tbody><tfoot><tr><th scope="row">Total</th>' + td(rows) + '</tr></tfoot></table>');
      }
      function toggle($btn, open) {
        $btn.attr('aria-expanded', open).text(open ? '▾' : '▸').each(function () { $page.find('[data-of="' + this.dataset.toggle + '"]').prop('hidden', !open); });
      }
      $page.find('[data-pivot]').on('click', '[data-toggle]', function () { toggle($(this), $(this).attr('aria-expanded') !== 'true'); });
      $page.find('[data-all]').on('click', function () { toggle($page.find('[data-toggle]'), this.dataset.all === '1'); });
      $page.find('.toolbar select, .toolbar input').on('change', draw);
      $page.find('[data-print]').on('click', () => window.print());
      $page.find('[data-csv]').on('click', () => last.length && w.csv('PO report', last));
      VMS.api.get('po/list.php').then(function (res) {
        data = res;
        $page.find('[data-status]').html('<option value="active">Active (counted)</option><option value="all">All statuses</option>' + res.meta.statuses.map((s) => '<option>' + s + '</option>').join(''));
        draw();
      }).catch((err) => ui.errorState($page.find('[data-pivot]'), "We couldn't load the report. " + err.message, go('/vms/po-reports')));
    },
  });

  // ------------------------------------------------------------------------
  // Budgets
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/budgets', {
    title: 'Budgets',
    module: 'po',
    render: function ($page) {
      let year = new Date().getFullYear();
      let res = null;
      $page.html('<div class="page-stack"><div class="toolbar"><button type="button" class="btn btn--secondary" data-go="-1" aria-label="Previous year">‹</button><b data-year></b><button type="button" class="btn btn--secondary" data-go="1" aria-label="Next year">›</button>' +
        '<select class="input filter-select" data-dept aria-label="Department"></select><div class="spacer"></div><button type="button" class="btn btn--primary" data-set hidden>Set budget</button></div><div class="grid-3" data-kpi></div><div class="card scroll-x" data-grid>' + ui.skeleton(6) + '</div>' +
        '<p class="muted">Each month shows the budget with the POs raised below it. Red means more was raised than budgeted.</p></div>');
      function draw() {
        const dept = $page.find('[data-dept]').val();
        const rows = res.data.filter((r) => !dept || String(r.department_id) === dept);
        const tot = (a) => a.reduce((s, n) => s + n, 0);
        const b = rows.reduce((s, r) => s + tot(r.budget), 0);
        const s = rows.reduce((n, r) => n + tot(r.spent), 0);
        $page.find('[data-kpi]').html(ui.statCard('Budget ' + year, ui.money(b), rows.length + ' budget lines') + ui.statCard('PO raised', ui.money(s), 'Counted orders', 'info') + ui.statCard('Remaining', ui.money(b - s), 'Budget minus PO raised', b < s ? 'danger' : 'success'));
        const pair = (x, y) => '<td class="num">' + (x ? ui.money(x) : '–') + '<span class="cell-secondary' + (y > x ? ' negative' : '') + '">' + (y ? ui.money(y) : '–') + '</span></td>';
        $page.find('[data-grid]').html(rows.length ? '<table class="plain pivot"><thead><tr><th>Project / department / cost centre</th>' + MONTHS.map((m) => '<th class="num">' + m + '</th>').join('') + '<th class="num">Total</th></tr></thead><tbody>' +
          rows.map((r, i) => '<tr><th scope="row">' + ui.esc(r.project) + '<span class="cell-secondary">' + ui.esc(r.department + ' · ' + r.cost_centre) + '</span>' + (res.meta.can_set ? '<button type="button" class="btn btn--ghost btn--sm" data-edit="' + res.data.indexOf(r) + '">Edit</button>' : '') + '</th>' +
            MONTHS.map((_, m) => pair(r.budget[m], r.spent[m])).join('') + pair(tot(r.budget), tot(r.spent)) + '</tr>').join('') + '</tbody><tfoot><tr><th scope="row">Total</th>' +
          MONTHS.map((_, m) => pair(rows.reduce((n, r) => n + r.budget[m], 0), rows.reduce((n, r) => n + r.spent[m], 0))).join('') + pair(b, s) + '</tr></tfoot></table>' : ui.emptyState('No budgets for ' + year, 'Set a budget to start tracking spend.'));
      }
      function load() {
        $page.find('[data-year]').text(year);
        VMS.api.get('budgets/list.php', { year: year }).then(function (r) {
          const keep = $page.find('[data-dept]').val();
          res = r;
          $page.find('[data-dept]').html('<option value="">All departments</option>' + r.meta.options.departments.map((d) => '<option value="' + d.value + '">' + ui.esc(d.label) + '</option>').join('')).val(keep || '');
          $page.find('[data-set]').prop('hidden', !r.meta.can_set);
          draw();
        }).catch((err) => ui.errorState($page.find('[data-grid]'), "We couldn't load budgets. " + err.message, load));
      }
      function edit(line) {
        const req = { required: true };
        const fields = [$.extend({ name: 'project_id', label: 'Project', type: 'relation', list: 'projects' }, req), $.extend({ name: 'department_id', label: 'Department', type: 'relation', list: 'departments' }, req),
          $.extend({ name: 'cost_centre_id', label: 'Cost centre', type: 'relation', list: 'costCentres' }, req), $.extend({ name: 'year', label: 'Year', type: 'number', integer: true, min: 2000, max: 2100 }, req),
          $.extend({ name: 'amount', label: 'Monthly amount (£)', type: 'money' }, req)];
        const win = VMS.form.open({
          title: 'Set budget', label: 'Set budget', fields: fields, options: res.meta.options, size: 'mid',
          values: { project_id: line ? line.project_id : '', department_id: line ? line.department_id : '', cost_centre_id: line ? line.cost_centre_id : '', year: year, amount: line ? line.budget.find(Boolean) || '' : '' },
          save: (d) => VMS.api.post('budgets/save.php', $.extend(d, { months: win.$body.find('[name=month]:checked').map(function () { return Number(this.value); }).get() })),
          onSaved: load,
        });
        win.$body.find('.fields').after('<fieldset class="field" data-field="months"><legend class="field__label">Months <span class="field__required">*</span></legend><div class="toolbar">' +
          MONTHS.map((m, i) => '<label class="check"><input type="checkbox" name="month" value="' + (i + 1) + '"' + (line && !line.budget[i] ? '' : ' checked') + '> ' + m + '</label>').join('') + '</div></fieldset>');
      }
      $page.find('[data-go]').on('click', function () { year += Number(this.dataset.go); load(); });
      $page.find('[data-dept]').on('change', draw);
      $page.find('[data-set]').on('click', () => edit(null));
      $page.find('[data-grid]').on('click', '[data-edit]', function () { edit(res.data[this.dataset.edit]); });
      load();
    },
    destroy: destroy,
  });

  // ------------------------------------------------------------------------
  // Settings (administrators)
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/po-settings', {
    title: 'PO Settings',
    module: 'po',
    admin: true,
    render: function ($page) {
      let part = null;
      const TABS = [{ id: 'year', label: 'Financial Year' }, { id: 'users', label: 'PO User Permissions' }, { id: 'reg', label: 'Vehicle Reg Field' }, { id: 'project', label: 'Projects' }, { id: 'department', label: 'Departments' }, { id: 'costCentre', label: 'Cost Centres' }];
      $page.html('<div class="page-stack"><div data-tabs></div><div data-part></div></div>');
      const $part = $page.find('[data-part]');
      const u = VMS.user;

      function setting(title, note, name, choices) {
        $part.html('<section class="card card--padded" style="max-width:560px"><h2 class="card__title">' + title + '</h2><p class="muted" style="margin-bottom:var(--spacing-md)">' + note + '</p><form class="form-grid"><div class="form-alert" hidden role="alert"></div><div class="field" data-field="' + name + '"><label class="field__label" for="ps">' + title +
          '</label><select class="input" id="ps">' + choices.map((c) => '<option value="' + c[0] + '"' + (String(c[0]) === String(u[name]) ? ' selected' : '') + '>' + c[1] + '</option>').join('') + '</select></div><div class="form-actions"><button class="btn btn--primary">Save</button></div></form></section>');
        $part.find('form').on('submit', function (e) {
          e.preventDefault();
          const body = { fy_start_month: u.fy_start_month, vehicle_reg_on_po: u.vehicle_reg_on_po };
          body[name] = $part.find('select').val();
          VMS.api.post('settings/po.php', body).then(function (res) { $.extend(u, res.data); ui.toast(res.message); }).catch((err) => $part.find('.form-alert').text(err.message).prop('hidden', false));
        });
      }
      function users() {
        $part.html('<div class="card table-card" data-table></div>');
        let meta = null;
        part = w.records($part.find('[data-table]'), {
          exportName: 'PO permissions',
          columns: [{ key: 'name', label: 'Name', type: 'primary' }, { key: 'role', label: 'Role', type: 'badge' }, { key: 'team', label: 'Team' }, { key: 'access_po', label: 'PO access', type: 'bool' }, { key: 'po_can_create', label: 'Can create', type: 'bool' }, { key: 'po_can_approve', label: 'Can approve', type: 'bool' },
            { key: 'po_approval_limit', label: 'Approval limit', type: 'money', render: (v) => (Number(v) ? ui.money(v) : 'No limit') }],
          actions: () => [{ id: 'edit', label: 'Edit' }],
          onAction: (_id, row) => VMS.form.open({ title: 'PO permissions · ' + row.name, label: 'Save permissions', fields: meta.permission_fields, values: row, save: (d) => VMS.api.post('users/permissions.php', $.extend(d, { id: row.id })), onSaved: load }),
        });
        const mine = part;
        function load() {
          VMS.api.get('users/list.php').then(function (res) { if (part !== mine) return; meta = res.meta; part.set(res.data); }).catch((err) => ui.toast(err.message, 'error'));
        }
        load();
      }
      function open(id) {
        if (part) part.destroy();
        part = null;
        if (id === 'year') setting('Financial year starts in', 'The PO dashboard groups totals by this financial year.', 'fy_start_month', MONTHS.map((m, i) => [i + 1, new Date(2000, i, 1).toLocaleDateString('en-GB', { month: 'long' })]));
        else if (id === 'reg') setting('Vehicle reg on purchase orders', 'Choose whether the order form asks for a vehicle registration.', 'vehicle_reg_on_po', [['hidden', 'Hidden'], ['optional', 'Optional'], ['required', 'Required']]);
        else if (id === 'users') users();
        else part = VMS.crud.mount($part, { entity: id, title: TABS.find((t) => t.id === id).label, add: 'Add ' + { project: 'project', department: 'department', costCentre: 'cost centre' }[id] });
      }
      $page.find('[data-tabs]').append(w.tabStrip(TABS, open));
      this.part = () => part;
      open('year');
    },
    destroy: function () {
      const part = this.part && this.part();
      if (part) part.destroy();
      $('smart-window.form-window').remove();
    },
  });
})(jQuery, window.VMS);
