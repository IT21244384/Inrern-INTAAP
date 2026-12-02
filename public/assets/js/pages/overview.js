/* System overview: one card per module the user may open. */
(function ($, VMS) {
  'use strict';
  const ui = VMS.ui;

  VMS.router.register('/vms/overview', {
    title: 'System Overview',
    render: function ($page) {
      $page.html('<div class="page-stack"><p class="muted">Welcome back, ' + ui.esc(VMS.user.first_name) + '. Choose a module to start.</p><div class="grid-3" data-cards>' + ui.skeleton(3) + '</div></div>');
      const card = (title, text, lines, href, label) => '<section class="card card--padded module-card"><h2 class="card__title">' + title + '</h2><p class="muted">' + text + '</p>' +
        '<dl class="facts">' + lines.map((l) => '<div><dt>' + l[0] + '</dt><dd>' + ui.esc(l[1]) + '</dd></div>').join('') + '</dl>' +
        '<a class="btn btn--primary" data-link href="' + href + '">' + label + '</a></section>';
      VMS.api.get('overview/summary.php').then(function (res) {
        const d = res.data;
        let html = '';
        if (d.tickets) html += card('Support Ticket', 'Log, assign and track tickets, tasks and meetings.', [['Open tickets', d.tickets.open], ['Assigned to me', d.tickets.mine]], '/vms/support-ticket-dashboard', 'Open Support Ticket');
        if (d.vehicles) html += card('Vehicle Management', 'Fleet, hire bookings, recharges, job cards and reports.', [['Vehicles in fleet', d.vehicles.fleet], ['On hire', d.vehicles.hire]], '/vms/vehicle-dashboard', 'Open Vehicle Management');
        if (d.po) html += card('Supplier PO', 'Purchase orders, invoices, suppliers and budgets.', [['Awaiting approval', d.po.awaiting], ['Approved value', ui.money(d.po.approved)]], '/vms/po-dashboard', 'Open Supplier PO');
        $page.find('[data-cards]').html(html || ui.emptyState('No modules yet', 'Ask an administrator to give you access.'));
      }).catch((err) => ui.errorState($page.find('[data-cards]'), "We couldn't load the overview. " + err.message, () => VMS.router.navigate('/vms/overview', true)));
    },
  });
})(jQuery, window.VMS);
