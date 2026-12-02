/*
 * App chrome: sign-in screen and the signed-in shell (sidebar + topbar).
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;

  const NAV = [
    { links: [{ href: '/vms/overview', label: 'System Overview' }] },
    { module: 'Support Ticket', key: 'tickets', links: [
      { href: '/vms/support-ticket-dashboard', label: 'Dashboard' },
      { href: '/vms/support-ticket-list', label: 'Ticket List' },
      { href: '/vms/staff-performance', label: 'Staff Performance' },
      { href: '/vms/ticket-dropdown-items', label: 'Dropdown Items' },
    ] },
    { module: 'Vehicle Management', key: 'vehicles', links: [
      { href: '/vms/vehicle-dashboard', label: 'Dashboard' },
      { href: '/vms/vehicles', label: 'Vehicles' },
      { href: '/vms/scheduler', label: 'Scheduler' },
      { href: '/vms/recharge-invoicing', label: 'Recharge Invoicing' },
      { href: '/vms/recharge-billing', label: 'Recharge Billing' },
      { href: '/vms/job-card', label: 'Job Card' },
      { label: 'Reports', links: [
        { href: '/vms/reports/lease-summary', label: 'Lease Summary' },
        { href: '/vms/reports/hp-summary', label: 'HP Summary' },
        { href: '/vms/reports/income-summary', label: 'Income Summary' },
        { href: '/vms/reports/recharge-summary', label: 'Recharge Summary' },
        { href: '/vms/reports/sub-company-summary', label: 'Sub Company Summary' },
        { href: '/vms/reports/finance-liability', label: 'Finance Liability' },
        { href: '/vms/reports/total-income-summary', label: 'Total Income Summary' },
        { href: '/vms/reports/pl-summary', label: 'P&L Summary' },
      ] },
      { label: 'Settings', links: [
        { href: '/vms/vehicle-companies', label: 'Vehicle Companies' },
        { href: '/vms/finance-companies', label: 'Finance Companies' },
        { href: '/vms/customers', label: 'Customers' },
        { href: '/vms/vehicle-dropdown-items', label: 'Dropdown Items' },
        { href: '/vms/service-types', label: 'Service Types' },
      ] },
    ] },
    { module: 'Supplier PO', key: 'po', links: [
      { href: '/vms/po-dashboard', label: 'Dashboard' },
      { href: '/vms/purchase-orders', label: 'Purchase Orders' },
      { href: '/vms/invoices', label: 'Invoices' },
      { href: '/vms/suppliers', label: 'Suppliers' },
      { href: '/vms/po-reports', label: 'Reports' },
      { href: '/vms/budgets', label: 'Budgets' },
      { href: '/vms/po-settings', label: 'PO Settings', admin: true },
    ] },
    { module: 'Account', links: [
      { href: '/account/profile', label: 'User Profile' },
      { href: '/account/company', label: 'Company Profile' },
      { href: '/vms/staff-access', label: 'Staff Access', admin: true },
    ] },
  ];

  function renderLogin(onSignedIn) {
    const $app = $('#app').html(
      '<main class="login">' +
        '<form class="login__card card" novalidate>' +
          '<div class="login__brand"><span class="sidebar__logo" aria-hidden="true">V</span>VMS</div>' +
          '<h1 class="login__title">Sign in</h1>' +
          '<p class="login__hint">Use your work email and password.</p>' +
          '<div class="form-alert" hidden role="alert"></div>' +
          '<div class="field" data-field="email"><label class="field__label" for="login-email">Email</label>' +
            '<input id="login-email" class="input" type="email" name="email" autocomplete="username"></div>' +
          '<div class="field" data-field="password"><label class="field__label" for="login-password">Password</label>' +
            '<input id="login-password" class="input" type="password" name="password" autocomplete="current-password"></div>' +
          '<button type="submit" class="btn btn--primary btn--block">Sign in</button>' +
        '</form>' +
      '</main>'
    );
    const $form = $app.find('form');
    $form.find('#login-email').trigger('focus');

    $form.on('submit', function (e) {
      e.preventDefault();
      const $btn = $form.find('button[type=submit]').prop('disabled', true).text('Signing in…');
      $form.find('.form-alert').prop('hidden', true);
      VMS.api.post('auth/login.php', {
        email: $form.find('[name=email]').val(),
        password: $form.find('[name=password]').val(),
      })
        .then(function (res) {
          VMS.api.setCsrf(res.data.csrf);
          onSignedIn(res.data.user);
        })
        .catch(function (err) {
          ui.fieldErrors($form, err.errors);
          if (!Object.keys(err.errors).length) $form.find('.form-alert').text(err.message).prop('hidden', false);
          $btn.prop('disabled', false).text('Sign in');
        });
    });
  }

  function avatar(user) {
    return user.avatar ? '<img src="/php/api/account/avatar.php?v=' + encodeURIComponent(user.avatar) + '" alt="">' : ui.esc(user.initials);
  }

  function navLinks(links, user) {
    return links.filter((l) => !l.admin || user.role === 'admin').map(function (l) {
      if (!l.links) return '<a class="nav-item" data-link href="' + l.href + '">' + ui.esc(l.label) + '</a>';
      return '<details class="nav-sub"><summary class="nav-item">' + ui.esc(l.label) + '</summary>' + navLinks(l.links, user) + '</details>';
    }).join('');
  }

  function renderShell(user, onSignOut) {
    const nav = NAV.filter((g) => !g.key || user['access_' + g.key]).map((g) =>
      '<div class="sidebar__group">' + (g.module ? '<p class="sidebar__module">' + ui.esc(g.module) + '</p>' : '') + navLinks(g.links, user) + '</div>').join('');

    $('#app').html(
      '<div class="shell">' +
        '<aside class="sidebar" aria-label="Main navigation">' +
          '<div class="sidebar__brand"><span class="sidebar__logo" aria-hidden="true">V</span><span>VMS</span></div>' +
          '<p class="sidebar__company">' + ui.esc(user.company_name) + '</p>' +
          '<nav>' + nav + '</nav>' +
        '</aside>' +
        '<div class="shell__scrim"></div>' +
        '<div class="shell__main">' +
          '<header class="topbar">' +
            '<button class="topbar__menu" type="button" aria-label="Open navigation">' +
              '<svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true"><path d="M3 5h14M3 10h14M3 15h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>' +
            '<h1 class="topbar__title"></h1><div class="spacer"></div>' +
            '<a class="topbar__profile" data-link href="/account/profile" aria-label="User profile"><span class="topbar__user">' + ui.esc(user.name) + '</span>' +
            '<span class="avatar avatar--c' + (user.id % 4) + '" data-avatar>' + avatar(user) + '</span></a>' +
            '<button class="btn btn--ghost btn--sm" type="button" data-signout>Sign out</button>' +
          '</header>' +
          '<main id="page" class="shell__content"></main>' +
        '</div>' +
      '</div>'
    );

    const $shell = $('.shell');
    $shell.on('click', '.topbar__menu', function () { $shell.addClass('shell--menu'); });
    $shell.on('click', '.shell__scrim, a.nav-item', function () { $shell.removeClass('shell--menu'); });
    $shell.on('click', '[data-signout]', function () {
      VMS.api.post('auth/logout.php').finally(onSignOut);
    });
  }

  /** Refresh the name, photo and company shown in the chrome after a profile change. */
  function setUser(user) {
    VMS.user = user;
    $('.topbar__user').text(user.name);
    $('[data-avatar]').html(avatar(user));
    $('.sidebar__company').text(user.company_name);
  }

  // Highlight the active link, open its group and set the page title on every route change.
  $(document).on('vms:route', function (_e, path, route) {
    $('a.nav-item').each(function () {
      const active = $(this).attr('href') === path;
      $(this).toggleClass('nav-item--active', active).attr('aria-current', active ? 'page' : null);
      if (active) $(this).parents('details').prop('open', true);
    });
    $('.topbar__title').text(route.title);
    $('#page').off();
    window.scrollTo(0, 0);
  });

  VMS.layout = { renderLogin: renderLogin, renderShell: renderShell, setUser: setUser, avatar: avatar };
})(jQuery, window.VMS);
