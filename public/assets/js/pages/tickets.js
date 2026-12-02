/*
 * Support Ticket module: dashboard, ticket list, staff performance, dropdown items, staff access.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;
  const STATUS = ['Pending', 'In Progress', 'Complete'];
  let charts = [];
  let list = null;

  function destroy() {
    charts.forEach((c) => c.destroy());
    charts = [];
    if (list) list.destroy();
    list = null;
    $('smart-window.form-window').remove();
  }

  // ------------------------------------------------------------------------
  // Dashboard
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/support-ticket-dashboard', {
    title: 'Support Ticket Dashboard',
    module: 'tickets',
    render: function ($page) {
      let scope = 'all';
      let data = null;
      const tone = [w.tone.warning(), w.tone.info(), w.tone.success()];
      $page.html(
        '<div class="page-stack"><div class="toolbar"><div class="segmented" role="group" aria-label="Show">' +
          [['all', 'All'], ['mine', 'Created by me'], ['assigned', 'Assigned to me'], ['group', 'My group']].map((s, i) =>
            '<label><input type="radio" name="scope" value="' + s[0] + '"' + (i ? '' : ' checked') + '>' + s[1] + '</label>').join('') + '</div><div class="spacer"></div>' +
          '<select class="input filter-select" data-main aria-label="Main type"><option value="">All main types</option></select>' +
          '<input class="input filter-select" type="search" data-search placeholder="Search types…" aria-label="Search types">' +
          '<button type="button" class="btn btn--secondary" data-download>Download CSV</button></div>' +
          '<div class="grid-4" data-stats>' + ui.skeleton(1) + '</div>' +
          '<div class="grid-3"><section class="card card--padded"><h2 class="card__title">By status</h2><div class="chart-box"><canvas data-status></canvas></div></section>' +
            '<section class="card card--padded" style="grid-column:span 2"><div class="row-between"><h2 class="card__title">Urgent queue</h2>' +
              '<a class="btn btn--ghost btn--sm" data-link href="/vms/support-ticket-list">View all</a></div><ul class="mini-list" data-queue>' + ui.skeleton(4) + '</ul></section></div>' +
          '<div class="grid-3" data-types></div></div>'
      );

      function clear() {
        charts.forEach((c) => c.destroy());
        charts = [];
      }
      function types() {
        const main = $page.find('[data-main]').val();
        const q = $.trim($page.find('[data-search]').val()).toLowerCase();
        return Object.keys(data.types).filter((m) => !main || m === main).map(function (m) {
          const subs = Object.keys(data.types[m]).filter((s) => !q || (m + ' ' + s).toLowerCase().indexOf(q) >= 0);
          return { main: m, subs: subs.map((s) => ({ sub: s, n: STATUS.map((k) => data.types[m][s][k] || 0) })) };
        }).filter((t) => t.subs.length);
      }
      function draw() {
        clear();
        const d = data;
        $page.find('[data-stats]').html(
          ui.statCard('Open tickets', d.open, 'Pending + in progress') + ui.statCard('Urgent & open', d.urgent_open, 'Needs attention today', 'danger') +
          ui.statCard('Pending', d.by_status.Pending, 'Not yet started', 'warning') + ui.statCard('Completed', d.by_status.Complete, 'All time', 'success'));
        charts.push(w.doughnut($page.find('[data-status]')[0], STATUS, STATUS.map((s) => d.by_status[s]), tone));
        $page.find('[data-queue]').html(d.urgent_queue.length ? d.urgent_queue.map((t) =>
          '<li><div class="row-between"><span class="cell-primary">' + ui.esc(t.ref) + '</span>' + ui.badge(t.status) + '</div><span class="cell-secondary">' + ui.esc(t.description) +
          '</span><span class="cell-secondary">Updated ' + ui.date(t.updated_at) + '</span></li>').join('') : '<li class="muted">No urgent tickets are open.</li>');
        const list = types();
        const $types = $page.find('[data-types]').html(list.length ? list.map(function (t, i) {
          const total = t.subs.reduce((s, x) => s + x.n[0] + x.n[1] + x.n[2], 0);
          return '<section class="card card--padded"><div class="row-between"><h2 class="card__title">' + ui.esc(t.main) + '</h2><span class="muted">' + total + ' total</span></div>' +
            '<div class="chart-box chart-box--short"><canvas data-i="' + i + '"></canvas></div><ul class="mini-list">' + t.subs.map((s) => '<li><div class="row-between"><span>' + ui.esc(s.sub) +
            '</span><span class="num">' + s.n.reduce((a, b) => a + b) + '</span></div><span class="cell-secondary">' + s.n[0] + ' pending · ' + s.n[1] + ' in progress · ' + s.n[2] + ' complete</span></li>').join('') + '</ul></section>';
        }).join('') : ui.emptyState('No matches', 'Clear the search or choose another type.'));
        $types.find('canvas').each(function () {
          const t = list[this.dataset.i];
          charts.push(w.doughnut(this, STATUS, [0, 1, 2].map((k) => t.subs.reduce((s, x) => s + x.n[k], 0)), tone));
        });
      }
      function load() {
        VMS.api.get('tickets/summary.php', { scope: scope }).then(function (res) {
          data = res.data;
          const $main = $page.find('[data-main]');
          const keep = $main.val();
          $main.html('<option value="">All main types</option>' + Object.keys(data.types).map((m) => '<option>' + ui.esc(m) + '</option>').join('')).val(data.types[keep] ? keep : '');
          draw();
        }).catch((err) => ui.errorState($page.find('[data-stats]'), "We couldn't load the ticket dashboard. " + err.message, load));
      }
      $page.find('[name=scope]').on('change', function () { scope = this.value; load(); });
      $page.find('[data-main]').on('change', draw);
      $page.find('[data-search]').on('input', draw);
      $page.find('[data-download]').on('click', function () {
        if (!data) return;
        const rows = [['Main type', 'Sub type'].concat(STATUS)];
        types().forEach((t) => t.subs.forEach((s) => rows.push([t.main, s.sub].concat(s.n))));
        w.csv('Ticket summary', rows);
      });
      load();
    },
    destroy: destroy,
  });

  // ------------------------------------------------------------------------
  // Ticket list
  // ------------------------------------------------------------------------
  const closed = (r) => r.status === 'Complete';
  const SCOPES = [
    { id: 'open', label: 'Open' }, { id: 'mine', label: 'Created by me' }, { id: 'assigned', label: 'Assigned to me' },
    { id: 'group', label: 'My group' }, { id: 'closed', label: 'Closed' },
  ];
  const IN_SCOPE = {
    open: (r) => !closed(r),
    mine: (r) => r.created_by === VMS.user.id,
    assigned: (r) => r.assigned_to === VMS.user.id && !closed(r),
    group: (r) => VMS.user.team !== '' && r.assigned_team === VMS.user.team && !closed(r),
    closed: closed,
  };

  VMS.router.register('/vms/support-ticket-list', {
    title: 'Ticket List',
    module: 'tickets',
    render: function ($page) {
      let start = w.monday(new Date());
      let day = '';
      list = VMS.crud.mount($page, {
        entity: 'ticket', title: 'Support tickets', add: 'New ticket', select: true, order: [[1, 'desc']],
        tabs: SCOPES, inTab: (r, id) => IN_SCOPE[id](r),
        filters: [{ key: 'kind', label: 'Any record' }, { key: 'project', label: 'Any project' }, { key: 'main_type', label: 'Any type' }, { key: 'priority', label: 'Any priority' }],
        where: (r) => !day || r.task_date === day,
        note: 'Tick rows to export only those tickets. The strip shows task dates; click a day to see that day only.',
        columns: [
          { key: 'ref', label: 'Ticket', type: 'primary', render: (v, r) => '<span class="cell-primary">' + ui.esc(v) + '</span>' + (r.kind === 'Ticket' ? '' : '<span class="cell-secondary">' + ui.esc(r.kind) + '</span>') },
          { key: 'main_type', label: 'Type', render: (v, r) => ui.esc(v) + '<span class="cell-secondary">' + ui.esc(r.sub_type) + '</span>' },
          { key: 'priority', label: 'Priority', type: 'badge', priority: 4 },
          { key: 'status', label: 'Status', type: 'badge', priority: 3 },
          { key: 'description', label: 'Description', render: (v, r) => (r.project ? '<span class="tag">' + ui.esc(r.project) + '</span> ' : '') + '<span class="clip" title="' + ui.esc(v) + '">' + ui.esc(v) + '</span>' },
          { key: 'files', label: 'Files', type: 'number', render: (v) => (Number(v) ? '📎 ' + v : '–') },
          { key: 'created_by_name', label: 'Created by', render: (v, r) => ui.person(v, r.created_by_initials, r.created_by) },
          { key: 'assigned_to_name', label: 'Assignee', render: (v, r) => (v ? ui.person(v, r.assigned_to_initials, r.assigned_to) : '<span class="muted">' + ui.esc(r.assigned_team || 'Unassigned') + '</span>') },
          { key: 'updated_at', label: 'Updated', type: 'datetime' },
          { key: 'project', label: 'Project', hidden: true }, { key: 'assigned_team', label: 'Group', hidden: true }, { key: 'vehicle', label: 'Vehicle', hidden: true },
          { key: 'task_subject', label: 'Task subject', hidden: true }, { key: 'task_date', label: 'Task date', type: 'date', hidden: true }, { key: 'created_at', label: 'Created', type: 'datetime', hidden: true },
        ],
        actions: () => [{ id: 'edit', label: 'Edit' }],
        onReady: strip,
      });

      function strip(api) {
        const $s = api.$host.find('[data-above]');
        const days = [0, 1, 2, 3, 4, 5, 6].map((i) => w.addDays(start, i));
        $s.html('<div class="day-strip"><button type="button" class="btn btn--secondary btn--sm" data-go="-7" aria-label="Previous week">‹</button>' + days.map(function (d) {
          const key = w.iso(d);
          const n = api.rows().filter((r) => r.task_date === key).length;
          return '<button type="button" class="day' + (key === day ? ' day--on' : '') + (key === w.iso(new Date()) ? ' day--today' : '') + '" data-day="' + key + '" aria-pressed="' + (key === day) + '"><span>' +
            d.toLocaleDateString('en-GB', { weekday: 'short' }) + '</span><b>' + d.getDate() + '</b><span>' + (n ? n + (n > 1 ? ' tasks' : ' task') : '–') + '</span></button>';
        }).join('') + '<button type="button" class="btn btn--secondary btn--sm" data-go="7" aria-label="Next week">›</button></div>');
        $s.off('click').on('click', '[data-go]', function () { start = w.addDays(start, Number(this.dataset.go)); strip(api); })
          .on('click', '[data-day]', function () { day = day === this.dataset.day ? '' : this.dataset.day; strip(api); api.show(); });
      }
    },
    destroy: destroy,
  });

  // ------------------------------------------------------------------------
  // Staff performance
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/staff-performance', {
    title: 'Staff Performance',
    module: 'tickets',
    render: function ($page) {
      let filter = {};
      $page.html('<form class="toolbar" data-filter novalidate></form><div class="page-stack" data-body style="margin-top:var(--spacing-lg)">' + ui.skeleton(5) + '</div>');

      function load() {
        VMS.api.get('tickets/performance.php', filter).then(function (res) {
          const m = res.meta;
          $page.find('[data-filter]').html(
            '<label class="inline-field">From <input class="input" type="date" name="from" value="' + m.from + '"></label><label class="inline-field">To <input class="input" type="date" name="to" value="' + m.to + '"></label>' +
            '<label class="inline-field">Staff member <select class="input" name="user">' + m.users.map((u) => '<option value="' + u.id + '"' + (u.id === m.person.id ? ' selected' : '') + '>' + ui.esc(u.name) + '</option>').join('') +
            '</select></label><button class="btn btn--primary">Show</button>');
          const stars = m.rating === null ? 'Not rated' : m.rating + ' / 5';
          $page.find('[data-body]').html(
            '<section class="card card--padded row-between wrap"><div><h2 class="card__title" style="margin:0">' + ui.esc(m.person.name) + '</h2><p class="muted">' + ui.esc([m.person.team, m.person.email, m.person.mobile].filter(Boolean).join(' · ')) + '</p></div></section>' +
            '<div class="grid-4">' + m.kpi.map((k) => ui.statCard(k.kind + 's', k.created + k.assigned + k.group, k.created + ' created · ' + k.assigned + ' assigned · ' + k.group + ' group')).join('') + '</div>' +
            '<div class="grid-3"><div class="page-stack">' + ui.statCard('Average rating', stars, m.rated + ' rated item' + (m.rated === 1 ? '' : 's'), 'warning') +
              ui.statCard('Completed', m.completed, m.avg_days === null ? 'Nothing completed yet' : 'Average ' + m.avg_days + ' days', 'success') + '</div>' +
            '<section class="card card--padded" style="grid-column:span 2"><h2 class="card__title">Recent activity</h2><ul class="mini-list">' + (res.data.slice(0, 5).map((t) => '<li><div class="row-between"><span class="cell-primary">' + ui.esc(t.ref) + '</span>' + ui.badge(t.status) +
              '</div><span class="cell-secondary">' + ui.esc(t.description) + '</span><span class="cell-secondary">Updated ' + ui.date(t.updated_at) + '</span></li>').join('') || '<li class="muted">Nothing in this period.</li>') + '</ul></section></div>' +
            '<div class="card table-card" data-table></div>');
          if (list) list.destroy();
          list = w.records($page.find('[data-table]'), { exportName: 'Staff performance', order: [[7, 'desc']], columns: [
            { key: 'ref', label: 'Ref', type: 'primary' }, { key: 'kind', label: 'Record' }, { key: 'main_type', label: 'Type' }, { key: 'description', label: 'Description' },
            { key: 'priority', label: 'Priority', type: 'badge' }, { key: 'status', label: 'Status', type: 'badge' }, { key: 'rating', label: 'Rating', type: 'number', render: (v) => (Number(v) ? v + ' / 5' : '–') },
            { key: 'created_at', label: 'Created', type: 'datetime' },
          ] });
          list.set(res.data);
        }).catch(function (err) {
          if (err.status === 422) return ui.toast(err.message, 'error');
          ui.errorState($page.find('[data-body]'), "We couldn't load staff performance. " + err.message, load);
        });
      }
      $page.on('submit.perf', '[data-filter]', function (e) {
        e.preventDefault();
        filter = {};
        $(this).serializeArray().forEach((f) => { filter[f.name] = f.value; });
        load();
      });
      load();
    },
    destroy: function () { $('#page').off('.perf'); destroy(); },
  });

  VMS.crud.page('/vms/ticket-dropdown-items', { title: 'Dropdown Items', module: 'tickets', entity: 'ticketDropdown', add: 'Add item', filters: [{ key: 'list', label: 'All lists' }] });

  // ------------------------------------------------------------------------
  // Staff access (administrators)
  // ------------------------------------------------------------------------
  VMS.router.register('/vms/staff-access', {
    title: 'Staff Access',
    admin: true,
    render: function ($page) {
      let meta = null;
      $page.html('<div class="page-stack"><div class="toolbar"><div class="spacer"></div><button type="button" class="btn btn--primary" data-add disabled>+ Add user</button></div><div class="card table-card" data-table></div></div>');
      list = w.records($page.find('[data-table]'), {
        exportName: 'Staff access',
        columns: [
          { key: 'name', label: 'Name', type: 'primary' }, { key: 'email', label: 'Email' }, { key: 'mobile', label: 'Mobile' }, { key: 'role', label: 'Role', type: 'badge' }, { key: 'team', label: 'Team' },
          { key: 'access_tickets', label: 'Support Ticket', type: 'bool' }, { key: 'access_vehicles', label: 'Vehicles', type: 'bool' }, { key: 'access_po', label: 'Supplier PO', type: 'bool' }, { key: 'active', label: 'Active', type: 'bool' },
        ],
        actions: () => [{ id: 'edit', label: 'Edit' }],
        onAction: (_id, row) => edit(row),
      });
      function edit(row) {
        VMS.form.open({
          title: row ? 'Edit user · ' + row.name : 'Add user', fields: row ? meta.edit_fields : meta.fields, options: meta.options, values: row || {}, size: 'wide', label: row ? 'Save changes' : 'Add user',
          save: (data) => VMS.api.post('users/save.php', $.extend(data, { id: row ? row.id : '' })),
          onSaved: load,
        });
      }
      function load() {
        VMS.api.get('users/list.php').then(function (res) {
          if (!list) return;
          meta = res.meta;
          list.set(res.data);
          $page.find('[data-add]').prop('disabled', false);
        }).catch((err) => ui.errorState($page.find('[data-table]'), err.message, () => VMS.router.navigate('/vms/staff-access', true)));
      }
      $page.find('[data-add]').on('click', () => edit(null));
      load();
    },
    destroy: destroy,
  });
})(jQuery, window.VMS);
