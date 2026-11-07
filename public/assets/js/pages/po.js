/*
 * Supplier PO module: budget dashboard, purchase orders and suppliers.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;
  let table = null;

  function destroyTable() {
    if (table) table.destroy();
    table = null;
    $('smart-window.form-window').remove();
  }

  // ------------------------------------------------------------------------
  // Dashboard
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/po-dashboard', {
    title: 'Supplier PO Dashboard',
    render: function ($page) {
      $page.html(
        '<div class="page-stack">' +
          '<div data-alerts></div>' +
          '<div class="grid-4" data-stats>' + ui.skeleton(1) + '</div>' +
          '<section class="page-stack" style="gap:var(--spacing-sm)">' +
            '<div class="row-between"><h2 class="card__title" style="margin:0" data-budget-title>Budget by department</h2>' +
              '<a class="btn btn--ghost btn--sm" data-link href="/vms/purchase-orders">View purchase orders</a></div>' +
            '<div class="card table-card"><table class="display" data-table><thead><tr><th>Department</th>' +
              '<th>Monthly budget</th><th>PO raised</th><th>Remaining</th><th>Status</th></tr></thead></table></div>' +
          '</section>' +
        '</div>'
      );

      table = $page.find('[data-table]').DataTable({
        paging: false, searching: false, info: false, ordering: false, responsive: true, autoWidth: false,
        language: { emptyTable: ui.skeleton(3) },
        columns: [
          { data: 'dept', render: (v) => '<span class="cell-primary">' + ui.esc(v) + '</span>' },
          { data: 'budget', className: 'dt-right num', render: (v) => (v ? ui.money(v) : 'Not set') },
          { data: 'raised', className: 'dt-right num', render: (v) => ui.money(v) },
          { data: 'remaining', className: 'dt-right num', render: (v, t, r) =>
              r.budget ? '<span class="' + (v < 0 ? 'negative' : '') + '">' + ui.money(v) + '</span>' : '<span class="muted">–</span>' },
          { data: 'state', render: function (v, t, r) {
              if (v === 'over') return ui.badge('Over by ' + ui.money(-r.remaining), 'danger');
              if (v === 'no_budget') return ui.badge('No budget set', 'warning');
              return ui.badge('Within budget', 'success');
            } },
        ],
      });

      VMS.api.get('po/summary.php').then(function (res) {
        const d = res.data;
        const noBudget = d.budgets.filter((b) => b.state === 'no_budget');
        const over = d.budgets.filter((b) => b.state === 'over');
        let alerts = '';
        if (noBudget.length) {
          const amount = noBudget.reduce((s, b) => s + b.raised, 0);
          alerts += '<div class="alert alert--warning" role="alert"><p class="alert__title">' +
            ui.esc(noBudget.map((b) => b.dept).join(' and ')) + (noBudget.length > 1 ? ' have' : ' has') +
            ' no budget for ' + ui.esc(d.month_label) + ', but ' + ui.money(amount) + ' of POs were raised.</p>' +
            '<div class="alert__body"><p>Set a monthly budget so overspend can be tracked instead of showing a negative balance.</p></div></div>';
        }
        if (over.length) {
          alerts += '<div class="alert alert--danger" role="alert"><p class="alert__title">' +
            ui.esc(over.map((b) => b.dept).join(', ')) + ' over budget for ' + ui.esc(d.month_label) + '</p></div>';
        }
        $page.find('[data-alerts]').html(alerts);
        $page.find('[data-stats]').html(
          ui.statCard('PO raised · ' + d.month_label, ui.money(d.month_total), d.month_count + ' purchase orders') +
          ui.statCard('PO total (all time)', ui.money(d.total), 'Excludes drafts and rejected', 'info') +
          ui.statCard('Invoiced', ui.money(d.invoiced), Math.round((d.invoiced / (d.total || 1)) * 100) + '% of PO total', 'success') +
          ui.statCard('Awaiting approval', d.awaiting_count, ui.money(d.awaiting_total), 'warning')
        );
        $page.find('[data-budget-title]').text('Budget by department · ' + d.month_label);
        table.clear().rows.add(d.budgets).draw();
      }).catch(function (err) {
        ui.errorState($page.find('.page-stack').first(), "We couldn't load purchase orders. " + err.message, function () {
          VMS.router.navigate('/vms/po-dashboard', true);
        });
      });
    },
    destroy: destroyTable,
  });

  // ------------------------------------------------------------------------
  // Purchase orders
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/purchase-orders', {
    title: 'Purchase Orders',
    render: function ($page) {
      $page.html(
        '<div class="page-stack">' +
          '<div class="toolbar"><span data-status></span><span data-dept></span></div>' +
          '<div class="card table-card">' +
            '<table class="display" data-table><thead><tr><th>PO number</th><th>Date</th><th>Supplier</th><th>Department</th>' +
            '<th>Total</th><th>Balance</th><th>Invoiced</th><th>Status</th></tr></thead>' +
            '<tfoot><tr><th colspan="4" data-total-label>Totals</th><th class="dt-right num" data-t="total"></th>' +
            '<th class="dt-right num" data-t="balance"></th><th class="dt-right num" data-t="invoiced"></th><th></th></tr></tfoot></table>' +
          '</div>' +
          '<p class="muted" data-note>Totals exclude draft and rejected purchase orders. Choose “All statuses” to include them.</p>' +
        '</div>'
      );

      const STATUS_OPTIONS = [
        { label: 'Active (counted)', value: 'active' }, { label: 'All statuses', value: 'all' },
        { label: 'Draft', value: 'Draft' }, { label: 'Awaiting approval', value: 'Awaiting approval' },
        { label: 'Approved', value: 'Approved' }, { label: 'Paid', value: 'Paid' }, { label: 'Rejected', value: 'Rejected' },
      ];
      const status = w.dropdown(STATUS_OPTIONS, { label: 'Filter by status', className: 'filter-select', selected: 'active' });
      const dept = w.dropdown([{ label: 'All departments', value: 'all' }, 'IT', 'Garage', 'Payroll', 'Operations'],
        { label: 'Filter by department', className: 'filter-select', selected: 'all' });
      $page.find('[data-status]').append(status);
      $page.find('[data-dept]').append(dept);

      const money = (v, t) => (t === 'display' ? ui.money(v) : v);
      table = w.table($page.find('[data-table]'), {
        exportName: 'Purchase orders',
        order: [[1, 'desc'], [0, 'desc']],
        columns: [
          { data: 'po_number', render: w.display((v) => '<span class="cell-primary">' + ui.esc(v) + '</span>'), responsivePriority: 1 },
          { data: 'po_date', render: (v, t) => (t === 'display' || t === 'export' ? ui.date(v) : v) },
          { data: 'supplier', responsivePriority: 3 },
          { data: 'department' },
          { data: 'total', className: 'dt-right num', render: money, responsivePriority: 2 },
          { data: 'balance', className: 'dt-right num', render: money },
          { data: 'invoiced', className: 'dt-right num', render: money },
          { data: 'status', render: w.display((v) => ui.badge(v)), responsivePriority: 2 },
        ],
        // Totals follow the rows currently matched by the search box.
        footerCallback: function () {
          const api = this.api();
          const rows = api.rows({ search: 'applied' }).data().toArray();
          ['total', 'balance', 'invoiced'].forEach(function (key) {
            const sum = rows.reduce((s, r) => s + Number(r[key]), 0);
            $(api.table().footer()).find('[data-t="' + key + '"]').text(ui.money(sum));
          });
          $(api.table().footer()).find('[data-total-label]').text('Totals (' + rows.length + ' PO' + (rows.length === 1 ? '' : 's') + ')');
        },
      });

      function load() {
        const s = w.value(status) || 'active';
        $page.find('[data-note]').prop('hidden', s !== 'active');
        const d = w.value(dept);
        VMS.api.get('po/list.php', { status: s, department: d === 'all' ? '' : d })
          .then((res) => w.setRows(table, res.data))
          .catch(function (err) {
            table.clear().draw();
            ui.errorState($page.find('.dt-empty'), "We couldn't load purchase orders. " + err.message, load);
          });
      }
      status.addEventListener('change', load);
      dept.addEventListener('change', load);
      load();
    },
    destroy: destroyTable,
  });

  // ------------------------------------------------------------------------
  // Suppliers
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/suppliers', {
    title: 'Suppliers',
    render: function ($page) {
      $page.html(
        '<div class="page-stack">' +
          '<div class="toolbar"><div class="spacer"></div><button type="button" class="btn btn--primary" data-add>+ Add supplier</button></div>' +
          '<div class="card table-card"><table class="display" data-table><thead><tr><th>Supplier</th><th>Contact</th>' +
            '<th>Email</th><th>Phone</th><th>Open POs</th></tr></thead></table></div>' +
        '</div>'
      );

      table = w.table($page.find('[data-table]'), {
        exportName: 'Suppliers',
        order: [[0, 'asc']],
        columns: [
          { data: 'name', render: w.display((v) => '<span class="cell-primary">' + ui.esc(v) + '</span>'), responsivePriority: 1 },
          { data: 'contact', defaultContent: '' },
          { data: 'email', render: w.display((v) => '<a class="btn--ghost" href="mailto:' + ui.esc(v) + '">' + ui.esc(v) + '</a>'), responsivePriority: 2 },
          { data: 'phone', defaultContent: '' },
          { data: 'open_pos', className: 'dt-right num' },
        ],
      });

      function load() {
        VMS.api.get('suppliers/list.php')
          .then((res) => w.setRows(table, res.data))
          .catch(function (err) {
            table.clear().draw();
            ui.errorState($page.find('.dt-empty'), "We couldn't load suppliers. " + err.message, load);
          });
      }
      load();
      $page.find('[data-add]').on('click', () => openAddSupplier(load));
    },
    destroy: destroyTable,
  });

  function openAddSupplier(onSaved) {
    $('smart-window.form-window').remove();
    const win = document.createElement('smart-window');
    win.className = 'form-window form-window--short';
    win.label = 'Add supplier';
    win.modal = true;
    win.headerButtons = ['close'];
    const field = (name, label, type, required, attrs) =>
      '<div class="field" data-field="' + name + '"><label class="field__label" for="sup-' + name + '">' + label +
      (required ? ' <span class="field__required">*</span>' : '') + '</label>' +
      '<input id="sup-' + name + '" class="input" name="' + name + '" type="' + type + '" ' + (attrs || '') + '></div>';
    win.innerHTML =
      '<form class="form-grid" novalidate>' +
        '<div class="form-alert" hidden role="alert"></div>' +
        field('name', 'Supplier name', 'text', true, 'maxlength="120"') +
        field('contact', 'Contact name', 'text', false) +
        field('email', 'Email', 'email', true, 'autocomplete="off"') +
        field('phone', 'Phone', 'tel', false) +
        '<div class="form-actions"><button type="button" class="btn btn--secondary" data-cancel>Cancel</button>' +
          '<button type="submit" class="btn btn--primary">Save supplier</button></div>' +
      '</form>';
    document.body.appendChild(win);

    const $form = $(win).find('form');
    const val = (n) => $.trim($form.find('[name=' + n + ']').val());

    function validate() {
      const e = {};
      if (!val('name')) e.name = 'Enter the supplier name.';
      if (!val('email')) e.email = 'Enter an email address.';
      else if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val('email'))) e.email = 'Enter a valid email address, e.g. name@supplier.co.uk';
      if (val('phone') && !/^[0-9 +()-]{7,20}$/.test(val('phone'))) e.phone = 'Use digits, spaces, + or brackets only.';
      return e;
    }

    // Validate a field when the user leaves it.
    $form.on('blur', 'input', function () {
      const errors = validate();
      const name = this.name;
      const $f = $form.find('[data-field="' + name + '"]').removeClass('field--error');
      $f.find('.field__error').remove();
      if (errors[name] && val(name) !== '') $f.addClass('field--error').append('<p class="field__error" role="alert">' + ui.esc(errors[name]) + '</p>');
    });

    $form.on('submit', function (e) {
      e.preventDefault();
      const errors = validate();
      ui.fieldErrors($form, errors);
      if (Object.keys(errors).length) return;
      const $btn = $form.find('button[type=submit]').prop('disabled', true).text('Saving…');
      VMS.api.post('suppliers/create.php', { name: val('name'), contact: val('contact'), email: val('email'), phone: val('phone') })
        .then(function (res) {
          win.close();
          ui.toast(res.message);
          onSaved();
        })
        .catch(function (err) {
          ui.fieldErrors($form, err.errors);
          if (!Object.keys(err.errors).length) $form.find('.form-alert').text(err.message).prop('hidden', false);
          $btn.prop('disabled', false).text('Save supplier');
        });
    });

    $form.find('[data-cancel]').on('click', () => win.close());
    win.addEventListener('close', function (e) {
      if (e.target === win) setTimeout(() => win.remove(), 300);
    });
    win.open();
  }
})(jQuery, window.VMS);
