/*
 * Shared UI helpers: formatting, HTML snippets for badges / stat cards /
 * people, Smart UI toast, and the loading / empty / error states.
 */
(function ($, VMS) {
  'use strict';

  const gbp = new Intl.NumberFormat('en-GB', { style: 'currency', currency: 'GBP' });
  const dateFmt = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });

  const TONES = {
    complete: 'success', completed: 'success', closed: 'neutral', 'part paid': 'warning', admin: 'info', lease: 'info', hp: 'warning', approved: 'success', paid: 'success', tracking: 'success',
    'in progress': 'info', pending: 'warning', 'awaiting approval': 'warning',
    urgent: 'danger', rejected: 'danger', standard: 'neutral', draft: 'neutral', 'no gps': 'neutral',
  };

  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  const ui = {
    esc: esc,
    money: function (n) {
      return gbp.format(Number(n) || 0);
    },
    date: function (value) {
      if (!value) return '–';
      const d = new Date(String(value).replace(' ', 'T'));
      return isNaN(d) ? esc(value) : dateFmt.format(d);
    },

    badge: function (label, tone) {
      const t = tone || TONES[String(label).toLowerCase()] || 'neutral';
      return '<span class="badge badge--' + t + '">' + esc(label) + '</span>';
    },

    /** Avatar + name; a missing person renders as "Unknown user", never an ID. */
    person: function (name, initials, id) {
      if (!name) {
        return '<span class="person person--unknown" title="This account no longer exists">' +
          '<span class="avatar avatar--unknown" aria-hidden="true">?</span>Unknown user</span>';
      }
      return '<span class="person"><span class="avatar avatar--c' + ((Number(id) || 0) % 4) + '" aria-hidden="true">' +
        esc(initials) + '</span>' + esc(name) + '</span>';
    },

    statCard: function (label, value, meta, tone) {
      return '<section class="card stat-card' + (tone ? ' stat-card--' + tone : '') + '">' +
        '<p class="stat-card__label">' + esc(label) + '</p>' +
        '<p class="stat-card__value">' + esc(value) + '</p>' +
        (meta ? '<p class="stat-card__meta">' + esc(meta) + '</p>' : '') + '</section>';
    },

    skeleton: function (rows) {
      let html = '<div class="skeleton-block" aria-hidden="true">';
      for (let i = 0; i < (rows || 4); i++) html += '<span class="skeleton"></span>';
      return html + '</div>';
    },

    emptyState: function (title, description) {
      return '<div class="empty-state"><div class="empty-state__icon" aria-hidden="true">' +
        '<svg width="28" height="28" viewBox="0 0 28 28"><rect x="4" y="6" width="20" height="16" rx="3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M4 11h20" stroke="currentColor" stroke-width="1.8"/></svg>' +
        '</div><p class="empty-state__title">' + esc(title) + '</p>' +
        (description ? '<p class="empty-state__desc">' + esc(description) + '</p>' : '') + '</div>';
    },

    /** Error box with a Retry button wired to onRetry. */
    errorState: function ($target, message, onRetry) {
      const $box = $(
        '<div class="alert alert--danger" role="alert"><p class="alert__title">' + esc(message) + '</p>' +
        '<div class="alert__body"><p>Nothing you entered has been lost.</p>' +
        '<button type="button" class="btn btn--secondary btn--sm">Retry</button></div></div>'
      );
      $box.find('button').on('click', onRetry);
      $target.empty().append($box);
    },

    toast: function (message, type) {
      const toast = document.getElementById('toast');
      toast.type = type || 'success';
      toast.value = message;
      toast.open();
    },

    /** Show server-side field errors next to their [data-field] wrappers. */
    fieldErrors: function ($form, errors) {
      $form.find('.field').removeClass('field--error').find('.field__error').remove();
      Object.keys(errors || {}).forEach(function (name) {
        const $field = $form.find('[data-field="' + name + '"]');
        $field.addClass('field--error').append('<p class="field__error" role="alert">' + esc(errors[name]) + '</p>');
      });
    },
  };

  VMS.ui = ui;
})(jQuery, window.VMS);
