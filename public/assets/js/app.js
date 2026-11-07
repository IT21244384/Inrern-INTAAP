/*
 * Boot: show the sign-in screen or the app shell, then start the router.
 * Page modules (assets/js/pages/*.js) register their routes before this runs.
 */
(function ($, VMS) {
  'use strict';

  VMS.router.setFallback('/vms/support-ticket-dashboard');

  function showApp(user) {
    VMS.user = user;
    VMS.layout.renderShell(user, showLogin);
    VMS.router.start();
  }

  function showLogin() {
    VMS.user = null;
    // Fetch a fresh CSRF token for the new session before signing in again.
    $.get('/', function (html) {
      const token = $('<div>').html(html).find('meta[name="csrf-token"]').attr('content');
      if (token) VMS.api.setCsrf(token);
    });
    if (location.pathname === '/') history.replaceState({}, '', VMS.router.current());
    VMS.layout.renderLogin(showApp);
  }

  $(document).on('vms:unauthorised', function () {
    if (VMS.user) {
      VMS.ui.toast('Your session has ended. Please sign in again.', 'warning');
      showLogin();
    }
  });

  $(function () {
    if (VMS.boot.user) showApp(VMS.boot.user);
    else showLogin();
  });
})(jQuery, window.VMS);
