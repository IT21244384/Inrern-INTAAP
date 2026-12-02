/*
 * Vehicle Management: fleet dashboard, vehicle list, reports and settings pages.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;
  let charts = [];
  let table = null;

  function destroy() {
    charts.forEach((c) => c.destroy());
    charts = [];
    if (table) table.destroy();
    table = null;
    $('smart-window.form-window').remove();
  }

  VMS.router.register('/vms/vehicle-dashboard', {
    title: 'Vehicle Dashboard',
    module: 'vehicles',
    render: function ($page) {
      const chart = (title, key) => '<section class="card card--padded"><h2 class="card__title">' + title + '</h2><div class="chart-box"><canvas data-' + key + '></canvas></div></section>';
      $page.html('<div class="page-stack"><div class="grid-4" data-stats>' + ui.skeleton(1) + '</div><div class="grid-3">' +
        chart('Fleet by type', 'type') + chart('Monthly sales by customer', 'customer') + chart('Monthly sales by type', 'sales') + chart('Monthly finance by company', 'finance') +
        '<section class="card card--padded" style="grid-column:span 2"><div class="row-between"><h2 class="card__title">Needs attention</h2><a class="btn btn--ghost btn--sm" data-link href="/vms/vehicles">View fleet</a></div><ul class="mini-list" data-attention></ul></section></div>' +
        '<section class="card card--padded"><h2 class="card__title">Vehicle types</h2><div class="scroll-x"><table class="plain" data-types></table></div></section></div>');
      VMS.api.get('vehicles/summary.php').then(function (res) {
        const d = res.data;
        $page.find('[data-stats]').html(
          ui.statCard('Current fleet', d.total, d.on_hire + ' on hire · ' + (d.total - d.on_hire) + ' off hire') + ui.statCard('New vehicles', d.new, 'Registered in the last 30 days', 'success') +
          ui.statCard('Month sales', ui.money(d.sales), 'Rentals plus ' + ui.money(d.recharges) + ' approved recharges', 'info') + ui.statCard('Month finances', ui.money(d.finances), d.financed + ' vehicles on finance', 'warning'));
        const money = (o, key, colour) => charts.push(w.barChart($page.find('[data-' + key + ']')[0], Object.keys(o), Object.values(o), colour, ui.money));
        charts.push(w.barChart($page.find('[data-type]')[0], d.by_type.map((t) => t.type), d.by_type.map((t) => t.count)));
        money(d.by_customer, 'customer', w.tone.success());
        money(d.sales_by_type, 'sales', w.tone.info());
        money(d.by_finance, 'finance', w.tone.warning());
        const line = (n, text) => '<li><span class="cell-primary">' + n + ' vehicle' + (n === 1 ? '' : 's') + '</span><span class="cell-secondary">' + text + '</span></li>';
        $page.find('[data-attention]').html(line(d.with_open_tickets, 'with open support tickets') + line(d.untracked, 'without a tracker') + line(d.expired, 'with a hire contract that has ended'));
        $page.find('[data-types]').html('<thead><tr><th>Type</th><th class="num">Vehicles</th><th class="num">Rental (M)</th><th class="num">Cost (M)</th></tr></thead><tbody>' +
          d.by_type.map((t) => '<tr><td>' + ui.esc(t.type) + '</td><td class="num">' + t.count + '</td><td class="num">' + ui.money(t.rental) + '</td><td class="num">' + ui.money(t.cost) + '</td></tr>').join('') + '</tbody>');
      }).catch((err) => ui.errorState($page.find('[data-stats]'), "We couldn't load the vehicle dashboard. " + err.message, () => VMS.router.navigate('/vms/vehicle-dashboard', true)));
    },
    destroy: destroy,
  });

  VMS.crud.page('/vms/vehicles', {
    title: 'Vehicles', module: 'vehicles', entity: 'vehicle', add: 'Add vehicle',
    tabs: [{ id: 'Current', label: 'Current fleet' }, { id: 'De-fleeted', label: 'De-fleeted' }, { id: 'Expired', label: 'Expired' }],
    inTab: (r, id) => r.fleet === id,
    filters: [{ key: 'vehicle_company', label: 'All companies' }, { key: 'type', label: 'Any type' }, { key: 'tracker', label: 'Any tracker', text: (v) => (v === '1' ? 'Tracking' : 'No GPS') }],
    note: 'Use the arrow on a row for the other details. Expired means the hire contract has ended.',
    actions: (r) => [{ id: 'edit', label: 'Edit' }, r.fleet_status === 'Current' ? { id: 'defleet', label: 'De-fleet' } : { id: 'restore', label: 'Restore' }, { id: 'delete', label: 'Delete' }],
    onAction: function (id, row, api) {
      const save = (data) => VMS.api.post('vehicles/fleet-status.php', $.extend({ id: row.id }, data));
      if (id === 'restore') {
        ui.confirm('Return ' + row.fleet_no + ' to the current fleet?', 'Restore').then((ok) => ok && save({ status: 'Current' })
          .then((res) => { ui.toast(res.message); api.reload(); }).catch((err) => ui.toast(err.message, 'error')));
        return;
      }
      VMS.form.open({
        title: 'De-fleet ' + row.fleet_no, label: 'De-fleet vehicle', intro: '<p class="muted">The vehicle leaves the current fleet and comes off hire. Its history is kept.</p>',
        fields: [{ name: 'resale_date', label: 'Date sold', type: 'date', help: 'Leave blank if it was not sold' }, { name: 'resale_price', label: 'Resale price (£)', type: 'money' }],
        save: (data) => save($.extend(data, { status: 'De-fleeted' })), onSaved: api.reload,
      });
    },
  });

  // ------------------------------------------------------------------------
  // Reports
  // ------------------------------------------------------------------------
  [['lease-summary', 'Lease Summary'], ['hp-summary', 'HP Summary'], ['income-summary', 'Income Summary'], ['recharge-summary', 'Recharge Summary'],
    ['sub-company-summary', 'Sub Company Summary'], ['finance-liability', 'Finance Liability'], ['total-income-summary', 'Total Income Summary'], ['pl-summary', 'P&L Summary']].forEach(function (r) {
    VMS.router.register('/vms/reports/' + r[0], {
      title: r[1],
      module: 'vehicles',
      render: function ($page) {
        $page.html('<div class="page-stack"><p class="muted" data-about></p><div class="card table-card" data-table>' + ui.skeleton(5) + '</div></div>');
        VMS.api.get('vehicles/report.php', { report: r[0] }).then(function (res) {
          if (VMS.router.current() !== '/vms/reports/' + r[0]) return;
          $page.find('[data-about]').text(res.meta.description);
          table = w.records($page.find('[data-table]'), { columns: res.meta.columns, exportName: r[1], extra: { pageLength: 25, ordering: r[0] !== 'total-income-summary' } });
          table.set(res.data);
        }).catch((err) => ui.errorState($page.find('[data-table]'), "We couldn't load this report. " + err.message, () => VMS.router.navigate('/vms/reports/' + r[0], true)));
      },
      destroy: destroy,
    });
  });

  // ------------------------------------------------------------------------
  // Settings
  // ------------------------------------------------------------------------
  [['vehicle-companies', 'Vehicle Companies', 'vehicleCompany', 'Add vehicle company'], ['finance-companies', 'Finance Companies', 'financeCompany', 'Add finance company'],
    ['customers', 'Customers', 'customer', 'Add customer'], ['service-types', 'Service Types', 'serviceType', 'Add service type']].forEach(function (s) {
    VMS.crud.page('/vms/' + s[0], { title: s[1], module: 'vehicles', entity: s[2], add: s[3] });
  });
  VMS.crud.page('/vms/vehicle-dropdown-items', { title: 'Vehicle Dropdown Items', module: 'vehicles', entity: 'vehicleDropdown', add: 'Add item', filters: [{ key: 'list', label: 'All lists' }] });
})(jQuery, window.VMS);
