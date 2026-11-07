/*
 * Vehicle Management module: fleet dashboard and the vehicle list.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;

  // ------------------------------------------------------------------------
  // Dashboard
  // ------------------------------------------------------------------------
  let charts = [];

  VMS.router.register('/vms/vehicle-dashboard', {
    title: 'Vehicle Dashboard',
    render: function ($page) {
      $page.html(
        '<div class="page-stack">' +
          '<div class="grid-4" data-stats>' + ui.skeleton(1) + '</div>' +
          '<div class="grid-3">' +
            '<section class="card card--padded"><h2 class="card__title">Fleet by type</h2><div class="chart-box"><canvas data-type></canvas></div></section>' +
            '<section class="card card--padded"><h2 class="card__title">By finance company</h2><div class="chart-box"><canvas data-finance></canvas></div></section>' +
            '<section class="card card--padded"><div class="row-between"><h2 class="card__title">Needs attention</h2>' +
              '<a class="btn btn--ghost btn--sm" data-link href="/vms/vehicles">View fleet</a></div><ul class="mini-list" data-attention>' + ui.skeleton(3) + '</ul></section>' +
          '</div>' +
        '</div>'
      );

      VMS.api.get('vehicles/summary.php').then(function (res) {
        const d = res.data;
        $page.find('[data-stats]').html(
          ui.statCard('Current fleet', d.current, 'Single source for all reports') +
          ui.statCard('Monthly finance cost', ui.money(d.monthly_cost), 'Current fleet only', 'info') +
          ui.statCard('Without GPS tracker', d.untracked, d.untracked_pct + '% of current fleet', 'warning') +
          ui.statCard('Agreements expired', d.expired, 'Counted once per vehicle', 'danger')
        );
        charts.push(w.barChart($page.find('[data-type]')[0], d.by_type.map((r) => r.label), d.by_type.map((r) => r.value)));
        charts.push(w.barChart($page.find('[data-finance]')[0], d.by_finance.map((r) => r.label), d.by_finance.map((r) => r.value), w.tone.info()));
        $page.find('[data-attention]').html(
          '<li><span class="cell-primary">' + d.with_open_tickets + ' vehicles</span><span class="cell-secondary">have open support tickets</span></li>' +
          '<li><span class="cell-primary">' + d.untracked + ' vehicles</span><span class="cell-secondary">have no tracker fitted</span></li>' +
          '<li><span class="cell-primary">' + d.expired + ' agreements</span><span class="cell-secondary">have expired and need a decision</span></li>'
        );
      }).catch(function (err) {
        ui.errorState($page.find('.page-stack'), "We couldn't load the vehicle dashboard. " + err.message, function () {
          VMS.router.navigate('/vms/vehicle-dashboard', true);
        });
      });
    },
    destroy: function () {
      charts.forEach((c) => c.destroy());
      charts = [];
    },
  });

  // ------------------------------------------------------------------------
  // Vehicle list
  // ------------------------------------------------------------------------
  let table = null;
  const STATUSES = [
    { id: 'Current', label: 'Current fleet' },
    { id: 'De-fleeted', label: 'De-fleeted' },
    { id: 'Expired', label: 'Expired' },
  ];

  VMS.router.register('/vms/vehicles', {
    title: 'Vehicles',
    render: function ($page) {
      let status = 'Current';
      $page.html(
        '<div class="page-stack">' +
          '<div data-tabs></div>' +
          '<div class="toolbar"><span data-type></span><span data-tracker></span></div>' +
          '<div class="card table-card" data-table-wrap>' +
            '<table class="display" data-table><thead><tr><th>Vehicle ID</th><th>Registration</th><th>Make / model</th>' +
            '<th>Type</th><th>Tracker</th><th>Finance company</th><th>Monthly cost</th></tr></thead></table>' +
          '</div>' +
        '</div>'
      );

      const tabs = w.tabStrip(STATUSES, function (id) {
        status = id;
        load();
      });
      $page.find('[data-tabs]').append(tabs);

      const type = w.dropdown(['Any type', 'Truck', 'Van', 'Bus', 'Car', 'Trailer'], { label: 'Filter by type', className: 'filter-select', selected: 'Any type' });
      const tracker = w.dropdown(['Any tracker', 'Tracking', 'No GPS'], { label: 'Filter by tracker', className: 'filter-select', selected: 'Any tracker' });
      $page.find('[data-type]').append(type);
      $page.find('[data-tracker]').append(tracker);

      table = w.table($page.find('[data-table]'), {
        exportName: 'Vehicles',
        order: [[0, 'asc']],
        columns: [
          { data: 'fleet_no', render: w.display((v) => '<span class="cell-primary">' + ui.esc(v) + '</span>'), responsivePriority: 1 },
          { data: 'registration', defaultContent: '', render: w.display((v) => v ? '<span class="plate">' + ui.esc(v) + '</span>' : '<span class="muted">n/a</span>'), responsivePriority: 2 },
          { data: 'make', render: w.display((v, r) => ui.esc(v) + '<span class="cell-secondary">' + ui.esc(r.model) + '</span>') },
          { data: 'type' },
          { data: 'tracker', render: w.display((v) => ui.badge(v)), responsivePriority: 3 },
          { data: 'finance_company' },
          { data: 'monthly_cost', className: 'dt-right num', render: function (v, t) {
              return t === 'display' ? (v ? ui.money(v) : '–') : v;
            } },
        ],
      });

      function exact(col, value, anyLabel) {
        table.column(col).search(value === anyLabel ? '' : '^' + value + '$', { regex: true, smart: false }).draw();
      }
      type.addEventListener('change', () => exact(3, w.value(type), 'Any type'));
      tracker.addEventListener('change', () => exact(4, w.value(tracker), 'Any tracker'));

      function load() {
        tabs.setCounts(null);
        VMS.api.get('vehicles/list.php', { fleet_status: status })
          .then(function (res) {
            w.setRows(table, res.data);
            tabs.setCounts(res.meta.counts);
          })
          .catch(function (err) {
            table.clear().draw();
            ui.errorState($page.find('.dt-empty'), "We couldn't load vehicles. " + err.message, load);
          });
      }
      load();
    },
    destroy: function () {
      if (table) table.destroy();
      table = null;
    },
  });
})(jQuery, window.VMS);
