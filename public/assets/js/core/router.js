/*
 * Minimal history-API router. Pages register a path and a render function;
 * links with data-link are intercepted so navigation never reloads the page.
 */
(function ($, VMS) {
  'use strict';

  const routes = {};
  let current = null;
  let fallback = '/';

  function render(path) {
    const route = routes[path];
    if (!route) {
      if (path !== fallback && routes[fallback]) navigate(fallback, true);
      else $('#page').html('<p class="muted">Page not found.</p>');
      return;
    }
    if (current && current.destroy) current.destroy();
    current = null;
    document.title = route.title + ' · VMS';
    $(document).trigger('vms:route', [path, route]);
    const user = VMS.user;
    if ((route.module && !user['access_' + route.module]) || (route.admin && user.role !== 'admin')) {
      $('#page').html(VMS.ui.emptyState("You don't have access to this page", 'Ask an administrator if you need it.'));
      return;
    }
    current = route;
    route.render($('#page'));
  }

  function navigate(path, replace) {
    if (replace) history.replaceState({}, '', path);
    else if (location.pathname !== path) history.pushState({}, '', path);
    render(path);
  }

  $(document).on('click', 'a[data-link]', function (e) {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault();
    navigate($(this).attr('href'));
  });
  window.addEventListener('popstate', function () {
    render(location.pathname);
  });

  VMS.router = {
    /** @param {{title:string, render:function(jQuery):void, destroy?:function():void}} page */
    register: function (path, page) {
      routes[path] = page;
    },
    setFallback: function (path) {
      fallback = path;
    },
    navigate: navigate,
    start: function () {
      render(location.pathname === '/' ? fallback : location.pathname);
    },
    current: function () {
      return location.pathname;
    },
  };
})(jQuery, window.VMS);
