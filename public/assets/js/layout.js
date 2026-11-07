/*
 * App chrome: sign-in screen and the signed-in shell (sidebar + topbar).
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;

  const NAV = [
    { module: 'Support Ticket', links: [
      { href: '/vms/support-ticket-dashboard', label: 'Dashboard' },
      { href: '/vms/support-ticket-list', label: 'Ticket List' },
    ] },
    { module: 'Vehicle Management', links: [
      { href: '/vms/vehicle-dashboard', label: 'Dashboard' },
      { href: '/vms/vehicles', label: 'Vehicles' },
    ] },
    { module: 'Supplier PO', links: [
      { href: '/vms/po-dashboard', label: 'Dashboard' },
      { href: '/vms/purchase-orders', label: 'Purchase Orders' },
      { href: '/vms/suppliers', label: 'Suppliers' },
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

  function renderShell(user, onSignOut) {
    let nav = '';
    NAV.forEach(function (group) {
      nav += '<div class="sidebar__group"><p class="sidebar__module">' + ui.esc(group.module) + '</p>';
      group.links.forEach(function (l) {
        nav += '<a class="nav-item" data-link href="' + l.href + '">' + ui.esc(l.label) + '</a>';
      });
      nav += '</div>';
    });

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
            '<span class="topbar__user">' + ui.esc(user.name) + '</span>' +
            '<span class="avatar avatar--c' + (user.id % 4) + '" aria-hidden="true">' + ui.esc(user.initials) + '</span>' +
            '<button class="btn btn--ghost btn--sm" type="button" data-signout>Sign out</button>' +
          '</header>' +
          '<main id="page" class="shell__content"></main>' +
        '</div>' +
      '</div>'
    );

    const $shell = $('.shell');
    $shell.on('click', '.topbar__menu', function () { $shell.addClass('shell--menu'); });
    $shell.on('click', '.shell__scrim, .nav-item', function () { $shell.removeClass('shell--menu'); });
    $shell.on('click', '[data-signout]', function () {
      VMS.api.post('auth/logout.php').finally(onSignOut);
    });
  }

  // Highlight the active link and set the page title on every route change.
  $(document).on('vms:route', function (_e, path, route) {
    $('.nav-item').each(function () {
      const active = $(this).attr('href') === path;
      $(this).toggleClass('nav-item--active', active).attr('aria-current', active ? 'page' : null);
    });
    $('.topbar__title').text(route.title);
  });

  VMS.layout = { renderLogin: renderLogin, renderShell: renderShell };
})(jQuery, window.VMS);
