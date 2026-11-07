/*
 * Support Ticket module: dashboard, ticket list and the New Ticket window.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const w = VMS.widgets;

  // ------------------------------------------------------------------------
  // Dashboard
  // ------------------------------------------------------------------------
  let charts = [];

  VMS.router.register('/vms/support-ticket-dashboard', {
    title: 'Support Ticket Dashboard',
    render: function ($page) {
      $page.html(
        '<div class="page-stack">' +
          '<div class="grid-4" data-stats>' + ui.skeleton(1) + '</div>' +
          '<div class="grid-3">' +
            '<section class="card card--padded"><h2 class="card__title">By status</h2><div class="chart-box"><canvas data-status></canvas></div></section>' +
            '<section class="card card--padded"><h2 class="card__title">Open by type</h2><div class="chart-box"><canvas data-types></canvas></div></section>' +
            '<section class="card card--padded"><div class="row-between"><h2 class="card__title">Urgent queue</h2>' +
              '<a class="btn btn--ghost btn--sm" data-link href="/vms/support-ticket-list">View all</a></div><ul class="mini-list" data-queue>' + ui.skeleton(4) + '</ul></section>' +
          '</div>' +
        '</div>'
      );

      function load() {
        VMS.api.get('tickets/summary.php').then(function (res) {
          const d = res.data;
          $page.find('[data-stats]').html(
            ui.statCard('Open tickets', d.open, 'Pending + in progress') +
            ui.statCard('Urgent & open', d.urgent_open, 'Needs attention today', 'danger') +
            ui.statCard('Pending', d.by_status.Pending, 'Not yet started', 'warning') +
            ui.statCard('Completed', d.by_status.Complete, 'All time', 'success')
          );
          charts.push(w.doughnut($page.find('[data-status]')[0], Object.keys(d.by_status), Object.values(d.by_status),
            [w.tone.warning(), w.tone.info(), w.tone.success()]));
          charts.push(w.barChart($page.find('[data-types]')[0], d.open_by_type.map((r) => r.label), d.open_by_type.map((r) => r.value)));
          $page.find('[data-queue]').html(
            d.urgent_queue.length
              ? d.urgent_queue.map(function (t) {
                  return '<li><div class="row-between"><span class="cell-primary">' + ui.esc(t.ref) + '</span>' + ui.badge(t.status) + '</div>' +
                    '<span class="cell-secondary">' + ui.esc(t.description) + '</span>' +
                    '<span class="cell-secondary">Updated ' + ui.date(t.updated_at) + '</span></li>';
                }).join('')
              : '<li class="muted">No urgent tickets are open.</li>'
          );
        }).catch(function (err) {
          ui.errorState($page.find('.page-stack'), "We couldn't load the ticket dashboard. " + err.message, function () {
            VMS.router.navigate('/vms/support-ticket-dashboard', true);
          });
        });
      }
      load();
    },
    destroy: function () {
      charts.forEach((c) => c.destroy());
      charts = [];
    },
  });

  // ------------------------------------------------------------------------
  // Ticket list
  // ------------------------------------------------------------------------
  let table = null;
  const SCOPES = [
    { id: 'open', label: 'Open' },
    { id: 'mine', label: 'Created by me' },
    { id: 'assigned', label: 'Assigned to me' },
    { id: 'closed', label: 'Closed' },
  ];

  VMS.router.register('/vms/support-ticket-list', {
    title: 'Ticket List',
    render: function ($page) {
      let scope = 'open';
      $page.html(
        '<div class="page-stack">' +
          '<div data-tabs></div>' +
          '<div class="toolbar"><span data-priority></span><span data-type></span><div class="spacer"></div>' +
            '<button type="button" class="btn btn--primary" data-new>+ New ticket</button></div>' +
          '<div class="card table-card" data-table-wrap>' +
            '<table class="display" data-table><thead><tr><th>Ticket</th><th>Type</th><th>Priority</th><th>Status</th>' +
            '<th>Description</th><th>Created by</th><th>Assignee</th><th>Updated</th></tr></thead></table>' +
          '</div>' +
        '</div>'
      );

      const tabs = w.tabStrip(SCOPES, function (id) {
        scope = id;
        load();
      });
      $page.find('[data-tabs]').append(tabs);

      const priority = w.dropdown(['Any priority', 'Urgent', 'Standard'], { label: 'Filter by priority', className: 'filter-select', selected: 'Any priority' });
      const type = w.dropdown(['Any type', 'Task', 'Vehicle', 'Customer', 'Accounts'], { label: 'Filter by type', className: 'filter-select', selected: 'Any type' });
      $page.find('[data-priority]').append(priority);
      $page.find('[data-type]').append(type);

      table = w.table($page.find('[data-table]'), {
        exportName: 'Support tickets',
        order: [[0, 'desc']],
        columns: [
          { data: 'ref', render: w.display((v) => '<span class="cell-primary">' + ui.esc(v) + '</span>'), responsivePriority: 1 },
          { data: 'main_type', render: w.display((v, r) => ui.esc(v) + '<span class="cell-secondary">' + ui.esc(r.sub_type) + '</span>') },
          { data: 'priority', render: w.display((v) => ui.badge(v)), responsivePriority: 3 },
          { data: 'status', render: w.display((v) => ui.badge(v)), responsivePriority: 2 },
          { data: 'description', render: w.display((v) => '<span title="' + ui.esc(v) + '">' + ui.esc(v) + '</span>') },
          { data: 'created_by_name', defaultContent: '', render: function (v, t, r) {
              return t === 'display' ? ui.person(v, r.created_by_initials, r.created_by) : (v || 'Unknown user');
            } },
          { data: 'assigned_to_name', render: function (v, t, r) {
              return t === 'display' ? ui.person(v, r.assigned_to_initials, r.assigned_to) : v;
            } },
          { data: 'updated_at', render: function (v, t) { return t === 'display' || t === 'export' ? ui.date(v) : v; } },
        ],
      });

      function exact(col, value, anyLabel) {
        table.column(col).search(value === anyLabel ? '' : '^' + value + '$', { regex: true, smart: false }).draw();
      }
      priority.addEventListener('change', () => exact(2, w.value(priority), 'Any priority'));
      type.addEventListener('change', () => exact(1, w.value(type), 'Any type'));

      function load() {
        tabs.setCounts(null);
        table.processing(true);
        VMS.api.get('tickets/list.php', { scope: scope })
          .then(function (res) {
            w.setRows(table, res.data);
            tabs.setCounts(res.meta.counts);
          })
          .catch(function (err) {
            table.clear().draw();
            ui.errorState($page.find('[data-table-wrap]').find('.dt-empty').length ? $page.find('.dt-empty') : $page.find('[data-table-wrap]'),
              "We couldn't load tickets. " + err.message, load);
          })
          .finally(() => table.processing(false));
      }
      load();

      $page.find('[data-new]').on('click', function () {
        openNewTicket(function () {
          load();
        });
      });
    },
    destroy: function () {
      if (table) table.destroy();
      table = null;
      $('smart-window.form-window').remove();
    },
  });

  // ------------------------------------------------------------------------
  // New Ticket window
  // ------------------------------------------------------------------------
  function openNewTicket(onCreated) {
    $('smart-window.form-window').remove();
    const win = document.createElement('smart-window');
    win.className = 'form-window';
    win.label = 'New support ticket';
    win.modal = true;
    win.headerButtons = ['close'];
    win.innerHTML =
      '<form class="form-grid" novalidate>' +
        '<div class="form-alert" hidden role="alert"></div>' +
        '<div class="form-row">' +
          '<div class="field" data-field="main_type"><span class="field__label">Main type <span class="field__required">*</span></span><span data-main></span></div>' +
          '<div class="field" data-field="ticket_type_id"><span class="field__label">Sub type <span class="field__required">*</span></span><span data-sub></span></div>' +
        '</div>' +
        '<div class="field" data-field="vehicle_id"><span class="field__label">Vehicle</span><span data-vehicle></span><span class="field__hint">Optional. Link the ticket to a vehicle.</span></div>' +
        '<fieldset class="field" data-field="priority" style="border:0;padding:0;margin:0">' +
          '<legend class="field__label">Priority <span class="field__required">*</span></legend>' +
          '<div class="segmented"><label><input type="radio" name="priority" value="Urgent">Urgent</label>' +
          '<label><input type="radio" name="priority" value="Standard">Standard</label></div></fieldset>' +
        '<div class="field" data-field="description"><label class="field__label" for="nt-desc">Description <span class="field__required">*</span></label>' +
          '<textarea id="nt-desc" class="input" rows="4" maxlength="500" style="height:auto;padding-top:8px"></textarea>' +
          '<span class="field__hint" data-count>0 / 500 characters</span></div>' +
        '<div class="form-row">' +
          '<div class="field" data-field="assigned_to"><span class="field__label">Assign to</span><span data-assignee></span></div>' +
          '<div class="field" data-field="task_date"><label class="field__label" for="nt-date">Task date</label><input id="nt-date" class="input" type="date"></div>' +
        '</div>' +
        '<div class="field"><span class="field__label">Attachments</span><div class="dropzone" data-dropzone></div></div>' +
        '<div class="form-actions"><button type="button" class="btn btn--secondary" data-cancel>Cancel</button>' +
          '<button type="submit" class="btn btn--primary">Create ticket</button></div>' +
      '</form>';
    document.body.appendChild(win);

    const $form = $(win).find('form');
    const $alert = $form.find('.form-alert');

    VMS.api.get('tickets/form-options.php').then(function (res) {
      const opts = res.data;
      const main = w.dropdown(Object.keys(opts.types), { placeholder: 'Select a type', label: 'Main type' });
      const sub = w.dropdown([], { placeholder: 'Choose a main type first', label: 'Sub type' });
      sub.disabled = true;
      const vehicle = w.dropdown(opts.vehicles.map((v) => ({
        label: v.fleet_no + (v.registration ? ' · ' + v.registration : '') + ' · ' + v.make + ' ' + v.model,
        value: String(v.id),
      })), { placeholder: 'No vehicle', label: 'Vehicle', filterable: true });
      const assignee = w.dropdown(opts.users.map((u) => ({
        label: u.id === VMS.user.id ? u.name + ' (me)' : u.name, value: String(u.id),
      })), { label: 'Assign to', selected: String(VMS.user.id) });

      $form.find('[data-main]').append(main);
      $form.find('[data-sub]').append(sub);
      $form.find('[data-vehicle]').append(vehicle);
      $form.find('[data-assignee]').append(assignee);

      main.addEventListener('change', function () {
        const subs = opts.types[w.value(main)] || [];
        sub.dataSource = subs.map((s) => ({ label: s.label, value: String(s.id) }));
        sub.selectedValues = [];
        sub.placeholder = 'Select a sub type';
        sub.disabled = false;
      });

      const dz = new Dropzone($form.find('[data-dropzone]')[0], {
        url: '/php/api/tickets/upload.php',
        autoProcessQueue: false,
        uploadMultiple: false,
        parallelUploads: 5,
        maxFilesize: 10,
        acceptedFiles: '.png,.jpg,.jpeg,.pdf',
        addRemoveLinks: true,
        dictDefaultMessage: 'Drop files here or click to browse · PNG, JPG, PDF up to 10 MB',
        headers: { 'X-CSRF-Token': VMS.api.csrf() },
      });

      const $desc = $form.find('#nt-desc').on('input', function () {
        $form.find('[data-count]').text($.trim(this.value).length + ' / 500 characters');
      });

      function collect() {
        return {
          main_type: w.value(main),
          ticket_type_id: w.value(sub),
          vehicle_id: w.value(vehicle),
          priority: $form.find('input[name=priority]:checked').val() || '',
          description: $.trim($desc.val()),
          assigned_to: w.value(assignee),
          task_date: $form.find('#nt-date').val(),
        };
      }

      function validate(d) {
        const e = {};
        if (!d.main_type) e.main_type = 'Choose a main type.';
        else if (!d.ticket_type_id) e.ticket_type_id = 'Choose a sub type to continue.';
        if (!d.priority) e.priority = 'Choose a priority.';
        if (d.description.length < 10) e.description = 'Describe the issue in at least 10 characters.';
        return e;
      }

      $form.on('submit', function (e) {
        e.preventDefault();
        const data = collect();
        const errors = validate(data);
        ui.fieldErrors($form, errors);
        const n = Object.keys(errors).length;
        $alert.text(n ? 'Fix ' + n + ' field' + (n > 1 ? 's' : '') + ' to create the ticket.' : '').prop('hidden', !n);
        if (n) return;

        const $btn = $form.find('button[type=submit]').prop('disabled', true).text('Creating…');
        VMS.api.post('tickets/create.php', data)
          .then(function (res) {
            const finish = function () {
              win.close();
              ui.toast(res.message);
              onCreated(res.data);
            };
            if (!dz.getQueuedFiles().length) return finish();
            dz.on('sending', function (_file, _xhr, formData) { formData.append('ticket_id', res.data.id); });
            dz.on('queuecomplete', finish);
            dz.on('error', function (file, msg) {
              ui.toast(file.name + ': ' + ((msg && msg.message) || msg), 'error');
            });
            dz.processQueue();
          })
          .catch(function (err) {
            ui.fieldErrors($form, err.errors);
            $alert.text(err.message).prop('hidden', false);
            $btn.prop('disabled', false).text('Create ticket');
          });
      });
    }).catch(function (err) {
      $alert.text("We couldn't load the form. " + err.message).prop('hidden', false);
    });

    $form.find('[data-cancel]').on('click', () => win.close());
    // Dropdowns inside the window fire their own bubbling "close" events,
    // so only react when the window itself closes.
    win.addEventListener('close', function (e) {
      if (e.target === win) setTimeout(() => win.remove(), 300);
    });
    win.open();
  }
})(jQuery, window.VMS);
