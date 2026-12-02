/*
 * Day-to-day fleet work: scheduler, job cards, recharge invoicing and recharge billing.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;
  const closeWindows = () => $('smart-window.form-window').remove();
  const day = (d, o) => d.toLocaleDateString('en-GB', o);

  /** Loads an entity, then calls draw(rows, meta); used by the two calendars. */
  function loader($target, entity, draw) {
    return function load() {
      const path = VMS.router.current();
      VMS.api.get('records/list.php', { entity: entity }).then((res) => { if (VMS.router.current() === path) draw(res.data, res.meta, load); })
        .catch((err) => ui.errorState($target, "We couldn't load this page. " + err.message, load));
    };
  }

  // ------------------------------------------------------------------------
  // Scheduler
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/scheduler', {
    title: 'Scheduler',
    module: 'vehicles',
    render: function ($page) {
      let start = w.monday(new Date());
      let days = 14;
      let state = null;
      $page.html('<div class="page-stack"><div class="toolbar"><button type="button" class="btn btn--secondary" data-go="-1">‹ Earlier</button><button type="button" class="btn btn--secondary" data-go="0">Today</button>' +
        '<button type="button" class="btn btn--secondary" data-go="1">Later ›</button><b data-range></b><div class="spacer"></div><input class="input filter-select" type="search" data-search placeholder="Find a vehicle…" aria-label="Find a vehicle">' +
        '<select class="input filter-select" data-kind aria-label="Booking type"><option value="">All booking types</option><option>Hire</option><option>Service</option><option>Off road</option></select>' +
        '<select class="input filter-select" data-days aria-label="Period"><option value="14">2 weeks</option><option value="28">4 weeks</option></select>' +
        '<button type="button" class="btn btn--primary" data-add disabled>+ Add booking</button></div><div class="card scroll-x" data-board>' + ui.skeleton(6) + '</div>' +
        '<p class="muted">Click a bar to edit it, or an empty day to book that vehicle.</p></div>');
      const load = loader($page.find('[data-board]'), 'booking', function (rows, meta) {
        state = { rows: rows, meta: meta };
        $page.find('[data-add]').prop('disabled', false);
        draw();
      });

      function draw() {
        if (!state) return;
        const dates = Array.from({ length: days }, (_, i) => w.addDays(start, i));
        const from = w.iso(dates[0]);
        const to = w.iso(dates[days - 1]);
        const today = w.iso(new Date());
        const q = $.trim($page.find('[data-search]').val()).toLowerCase();
        const kind = $page.find('[data-kind]').val();
        const vehicles = state.meta.options.vehicles.filter((v) => v.label.toLowerCase().indexOf(q) >= 0);
        const index = (iso) => Math.round((new Date(iso + 'T12:00') - new Date(from + 'T12:00')) / 86400000);
        $page.find('[data-range]').text(day(dates[0], { day: 'numeric', month: 'short' }) + ' – ' + day(dates[days - 1], { day: 'numeric', month: 'short', year: 'numeric' }));
        let html = '<div class="board" style="--days:' + days + '"><div class="board__row board__head"><div class="board__name">Vehicle</div>' +
          dates.map((d) => '<div class="board__day' + (w.iso(d) === today ? ' board__day--today' : '') + '">' + day(d, { weekday: 'short' }) + '<b>' + d.getDate() + '</b></div>').join('') + '</div>';
        vehicles.forEach(function (v) {
          const bars = state.rows.filter((b) => String(b.vehicle_id) === v.value && b.start_date <= to && b.end_date >= from && (!kind || b.kind === kind));
          html += '<div class="board__row"><div class="board__name">' + ui.esc(v.label) + '</div>' + dates.map((d, i) =>
            '<button type="button" class="board__cell" style="grid-column:' + (i + 2) + '" data-vehicle="' + v.value + '" data-date="' + w.iso(d) + '" aria-label="Book ' + ui.esc(v.label) + ' on ' + w.iso(d) + '"></button>').join('') +
            bars.map(function (b) {
              const a = Math.max(0, index(b.start_date));
              const z = Math.min(days - 1, index(b.end_date));
              return '<button type="button" class="board__bar board__bar--' + b.kind.toLowerCase().replace(' ', '-') + '" style="grid-column:' + (a + 2) + '/' + (z + 3) + '" data-booking="' + b.id + '" title="' +
                ui.esc(b.kind + ': ' + b.title + ' (' + ui.date(b.start_date) + ' – ' + ui.date(b.end_date) + ')') + '">' + ui.esc(b.title) + '</button>';
            }).join('') + '</div>';
        });
        $page.find('[data-board]').html(vehicles.length ? html + '</div>' : ui.emptyState('No vehicles match', 'Clear the search.'));
      }

      $page.find('[data-go]').on('click', function () { const n = Number(this.dataset.go); start = n ? w.addDays(start, n * days) : w.monday(new Date()); draw(); });
      $page.find('[data-days]').on('change', function () { days = Number(this.value); draw(); });
      $page.find('[data-kind]').on('change', draw);
      $page.find('[data-search]').on('input', draw);
      $page.find('[data-add]').on('click', () => VMS.crud.edit('booking', state.meta, null, load));
      $page.find('[data-board]').on('click', '[data-booking]', function () { const id = Number(this.dataset.booking); VMS.crud.edit('booking', state.meta, state.rows.find((b) => b.id === id), load); })
        .on('click', '[data-vehicle]', function () { VMS.crud.edit('booking', state.meta, null, load, { vehicle_id: this.dataset.vehicle, kind: 'Hire', start_date: this.dataset.date, end_date: this.dataset.date }); });
      load();
    },
    destroy: closeWindows,
  });

  // ------------------------------------------------------------------------
  // Job cards
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/job-card', {
    title: 'Job Card',
    module: 'vehicles',
    render: function ($page) {
      let start = w.monday(new Date());
      let state = null;
      $page.html('<div class="page-stack"><div class="toolbar"><button type="button" class="btn btn--secondary" data-go="-7">‹ Week</button><button type="button" class="btn btn--secondary" data-go="0">This week</button>' +
        '<button type="button" class="btn btn--secondary" data-go="7">Week ›</button><b data-range></b><div class="spacer"></div><input class="input filter-select" type="search" data-search placeholder="Find a vehicle…" aria-label="Find a vehicle">' +
        '<select class="input filter-select" data-status aria-label="Status"><option value="">All statuses</option><option>Pending</option><option>Completed</option></select>' +
        '<button type="button" class="btn btn--primary" data-add disabled>+ Add job card</button></div><div class="grid-4" data-stats></div><div class="week" data-week>' + ui.skeleton(5) + '</div></div>');
      const load = loader($page.find('[data-week]'), 'jobCard', function (rows, meta) {
        state = { rows: rows, meta: meta };
        $page.find('[data-add]').prop('disabled', false);
        draw();
      });
      function draw() {
        if (!state) return;
        const dates = Array.from({ length: 7 }, (_, i) => w.addDays(start, i));
        const today = w.iso(new Date());
        const q = $.trim($page.find('[data-search]').val()).toLowerCase();
        const status = $page.find('[data-status]').val();
        const inWeek = state.rows.filter((r) => r.job_date >= w.iso(dates[0]) && r.job_date <= w.iso(dates[6]));
        const rows = inWeek.filter((r) => (!status || r.status === status) && (r.fleet_no + ' ' + r.registration).toLowerCase().indexOf(q) >= 0);
        $page.find('[data-range]').text(day(dates[0], { day: 'numeric', month: 'short' }) + ' – ' + day(dates[6], { day: 'numeric', month: 'short', year: 'numeric' }));
        const overdue = state.rows.filter((r) => r.status === 'Pending' && r.job_date < today).length;
        $page.find('[data-stats]').html(ui.statCard('This week', inWeek.length, 'Job cards') + ui.statCard('Pending', inWeek.filter((r) => r.status === 'Pending').length, 'Still to do', 'warning') +
          ui.statCard('Completed', inWeek.filter((r) => r.status === 'Completed').length, ui.money(inWeek.reduce((s, r) => s + Number(r.cost), 0)) + ' cost', 'success') + ui.statCard('Overdue', overdue, 'Pending before today', 'danger'));
        $page.find('[data-week]').html(dates.map(function (d) {
          const key = w.iso(d);
          return '<section class="card week__day' + (key === today ? ' week__day--today' : '') + '"><div class="row-between"><h2>' + day(d, { weekday: 'short', day: 'numeric', month: 'short' }) + '</h2><button type="button" class="btn btn--ghost btn--sm" data-on="' + key + '" aria-label="Add a job card on ' + key + '">+</button></div>' +
            (rows.filter((r) => r.job_date === key).map((r) => '<button type="button" class="job" style="border-left-color:' + ui.esc(r.bg_colour) + '" data-job="' + r.id + '"><b>' + ui.esc(r.registration || r.fleet_no) + '</b><span>' + ui.esc(r.service_type) + '</span>' + ui.badge(r.status) + '</button>').join('') || '<p class="muted">No jobs</p>') + '</section>';
        }).join(''));
      }
      $page.find('[data-go]').on('click', function () { const n = Number(this.dataset.go); start = n ? w.addDays(start, n) : w.monday(new Date()); draw(); });
      $page.find('[data-status]').on('change', draw);
      $page.find('[data-search]').on('input', draw);
      $page.find('[data-add]').on('click', () => VMS.crud.edit('jobCard', state.meta, null, load));
      $page.find('[data-week]').on('click', '[data-job]', function () { const id = Number(this.dataset.job); VMS.crud.edit('jobCard', state.meta, state.rows.find((r) => r.id === id), load); })
        .on('click', '[data-on]', function () { VMS.crud.edit('jobCard', state.meta, null, load, { job_date: this.dataset.on }); });
      load();
    },
    destroy: closeWindows,
  });

  // ------------------------------------------------------------------------
  // Recharges
  // ------------------------------------------------------------------------
  const RANGE = '<label class="inline-field">From <input class="input" type="date" data-from></label><label class="inline-field">To <input class="input" type="date" data-to></label>';
  const inRange = function (r) {
    const from = $('[data-from]').val();
    const to = $('[data-to]').val();
    return (!from || r.recharge_date >= from) && (!to || r.recharge_date <= to);
  };
  function bulk(api, url, data) {
    return VMS.api.post(url, $.extend({ ids: api.selected() }, data)).then((res) => { ui.toast(res.message); return api.reload(); }).catch((err) => { ui.toast(err.message, 'error'); throw err; });
  }
  const enable = (ids, api) => api.$host.find('[data-bulk]').prop('disabled', !ids.length);

  VMS.crud.page('/vms/recharge-invoicing', {
    title: 'Recharge Invoicing', module: 'vehicles', entity: 'recharge', add: 'Add recharge', select: true,
    tabs: [{ id: 'pending', label: 'To approve' }, { id: 'approved', label: 'Approved' }],
    inTab: (r, id) => (id === 'approved') === (Number(r.approved) === 1),
    filters: [{ key: 'customer', label: 'All customers' }, { key: 'recharge_type', label: 'All types' }], where: inRange,
    toolbar: RANGE + '<button type="button" class="btn btn--secondary" data-bulk="approve" disabled>Approve selected</button>',
    note: 'Approved recharges move to Recharge Billing and can no longer be edited.',
    actions: (r) => (Number(r.approved) ? [] : [{ id: 'edit', label: 'Edit' }, { id: 'delete', label: 'Delete' }]),
    onSelect: enable,
    onReady: function (api) {
      api.$host.on('change', '[data-from],[data-to]', api.show);
      api.$host.on('click', '[data-bulk]', function () {
        const n = api.selected().length;
        ui.confirm('Approve ' + n + ' recharge' + (n > 1 ? 's' : '') + '? They can no longer be edited.', 'Approve').then((ok) => ok && bulk(api, 'recharges/approve.php').catch(() => {}));
      });
    },
  });

  VMS.crud.page('/vms/recharge-billing', {
    title: 'Recharge Billing', module: 'vehicles', entity: 'recharge', add: false, select: true,
    tabs: [{ id: 'unpaid', label: 'Unpaid' }, { id: 'paid', label: 'Paid' }, { id: 'all', label: 'All approved' }],
    inTab: (r, id) => Number(r.approved) === 1 && (id === 'all' || (id === 'paid') === (Number(r.paid) === 1)),
    filters: [{ key: 'customer', label: 'All customers' }], where: inRange,
    toolbar: RANGE + '<button type="button" class="btn btn--secondary" data-bulk="paid" disabled>Mark paid</button><button type="button" class="btn btn--secondary" data-bulk="unpaid" disabled>Mark unpaid</button>' +
      '<button type="button" class="btn btn--secondary" data-bulk="checked" disabled>Mark checked</button><button type="button" class="btn btn--secondary" data-bulk="note" disabled>Status note</button>',
    columns: [
      { key: 'ref', label: 'Ref', type: 'primary' }, { key: 'customer', label: 'Customer Name' }, { key: 'recharge_date', label: 'Recharge Date', type: 'date' }, { key: 'registration', label: 'Vehicle Reg', type: 'plate' },
      { key: 'recharge_type', label: 'Recharge Type Name' }, { key: 'cost', label: 'Recharge Cost', type: 'money', total: true }, { key: 'charge', label: 'Recharge Charge', type: 'money', total: true },
      { key: 'checked', label: 'Checked', type: 'bool' }, { key: 'paid', label: 'Paid', type: 'bool' }, { key: 'status_note', label: 'Status' }, { key: 'approved_at', label: 'Approved', type: 'datetime', hidden: true },
    ],
    actions: () => [{ id: 'files', label: 'Files' }],
    onAction: function (_id, row) {
      VMS.api.get('attachments/list.php', { entity: 'recharge', id: row.id }).then((res) => ui.window('Files · ' + row.ref, '<ul class="file-list">' + (res.data.map((a) =>
        '<li><a target="_blank" rel="noopener" href="/php/api/attachments/download.php?id=' + a.id + '">' + ui.esc(a.original_name) + '</a></li>').join('') || '<li class="muted">No files attached.</li>') + '</ul>', 'short'))
        .catch((err) => ui.toast(err.message, 'error'));
    },
    onSelect: enable,
    onReady: function (api) {
      api.$host.on('change', '[data-from],[data-to]', api.show);
      api.$host.on('click', '[data-bulk]', function () {
        const what = $(this).data('bulk');
        if (what !== 'note') return bulk(api, 'recharges/billing.php', what === 'checked' ? { checked: 1 } : { paid: what === 'paid' ? 1 : 0 }).catch(() => {});
        VMS.form.open({ title: 'Status note', label: 'Save note', fields: [{ name: 'status_note', label: 'Note for the selected recharges', type: 'text', maxLength: 200, wide: true }],
          save: (d) => VMS.api.post('recharges/billing.php', $.extend(d, { ids: api.selected() })), onSaved: api.reload });
      });
    },
  });
})(jQuery, window.VMS);
