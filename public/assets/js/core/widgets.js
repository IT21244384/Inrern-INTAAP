/*
 * Reusable page widgets built on the vendor libraries:
 * DataTables setup, Chart.js charts, Smart UI dropdowns / tab strips.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  const css = getComputedStyle(document.documentElement);
  const token = (name) => css.getPropertyValue(name).trim();

  if (window.Chart) {
    Chart.defaults.font.family = 'Poppins, system-ui, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = token('--prim-gray-600');
  }
  if (window.Dropzone) Dropzone.autoDiscover = false;

  const widgets = {
    /** Status colours shared by badges and charts. */
    tone: {
      success: () => token('--prim-green-600'),
      warning: () => token('--prim-orange-600'),
      info: () => token('--prim-sky-600'),
      danger: () => token('--prim-red-600'),
      brand: () => token('--prim-blue-500'),
    },

    /**
     * DataTable with the app defaults. `exportName` adds an Excel button
     * (DataTables Buttons + JSZip).
     */
    table: function ($table, options) {
      const exportName = options.exportName;
      delete options.exportName;
      const layout = {
        topStart: exportName
          ? { buttons: [{ extend: 'excelHtml5', text: 'Export to Excel', title: exportName, exportOptions: { orthogonal: 'export' } }] }
          : null,
        topEnd: 'search',
        bottomStart: 'info',
        bottomEnd: 'paging',
      };
      return $table.DataTable($.extend(true, {
        layout: layout,
        responsive: true,
        pageLength: 10,
        lengthChange: false,
        autoWidth: false,
        language: {
          search: '',
          searchPlaceholder: 'Search…',
          info: 'Showing _START_–_END_ of _TOTAL_',
          infoEmpty: 'No results',
          infoFiltered: '(filtered from _MAX_)',
          emptyTable: ui.emptyState('Nothing here yet'),
          zeroRecords: ui.emptyState('No matches', 'Try a different search or clear a filter.'),
        },
      }, options));
    },

    /** Replace all rows and re-measure so Responsive can collapse columns. */
    setRows: function (dt, rows) {
      dt.clear().rows.add(rows).draw();
      dt.columns.adjust().responsive.recalc();
    },

    /** Render callback that shows HTML on screen but plain text for search, sort and export. */
    display: function (toHtml) {
      return function (data, type, row) {
        return type === 'display' ? toHtml(data, row) : data == null ? '' : data;
      };
    },

    barChart: function (canvas, labels, values, colour) {
      return new Chart(canvas, {
        type: 'bar',
        data: { labels: labels, datasets: [{ data: values, backgroundColor: colour || widgets.tone.brand(), borderRadius: 6, maxBarThickness: 28 }] },
        options: {
          indexAxis: 'y',
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: token('--prim-gray-100') } }, y: { grid: { display: false } } },
        },
      });
    },

    doughnut: function (canvas, labels, values, colours) {
      return new Chart(canvas, {
        type: 'doughnut',
        data: { labels: labels, datasets: [{ data: values, backgroundColor: colours, borderWidth: 0 }] },
        options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'right', labels: { boxWidth: 10, usePointStyle: true } } } },
      });
    },

    /**
     * Smart UI drop-down list. items: array of strings or {label, value}.
     * Returns the element; read the value with widgets.value(el).
     */
    dropdown: function (items, opts) {
      const el = document.createElement('smart-drop-down-list');
      el.dataSource = items;
      el.placeholder = (opts && opts.placeholder) || 'Select';
      if (opts && opts.label) el.setAttribute('aria-label', opts.label);
      if (opts && opts.className) el.className = opts.className;
      if (opts && opts.selected !== undefined) el.selectedValues = [opts.selected];
      if (opts && opts.filterable) el.filterable = true;
      return el;
    },

    value: function (el) {
      const v = el.selectedValues;
      return v && v.length ? String(v[0]) : '';
    },

    /** Smart UI tab strip used as a filter; items: [{id, label}]. */
    tabStrip: function (items, onChange) {
      const el = document.createElement('smart-tabs');
      el.className = 'tab-strip';
      el.selectedIndex = 0;
      el.scrollMode = 'paging';
      items.forEach(function (item) {
        const tab = document.createElement('smart-tab-item');
        tab.label = item.label;
        el.appendChild(tab);
      });
      el.addEventListener('change', function (e) {
        if (e.detail && typeof e.detail.index === 'number') onChange(items[e.detail.index].id, e.detail.index);
      });
      el.setCounts = function (counts) {
        Array.prototype.forEach.call(el.querySelectorAll('smart-tab-item'), function (tab, i) {
          const n = counts ? counts[items[i].id] : undefined;
          tab.label = items[i].label + (n === undefined ? '' : ' (' + n + ')');
        });
      };
      return el;
    },
  };

  VMS.widgets = widgets;
})(jQuery, window.VMS);
