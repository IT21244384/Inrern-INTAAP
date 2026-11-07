/*
 * Thin wrapper around $.ajax for the PHP API.
 * Resolves with the parsed envelope { success, message, data, meta } and
 * rejects with { status, message, errors } so callers can show field errors.
 */
(function ($, VMS) {
  'use strict';

  const BASE = '/php/api/';
  let csrf = $('meta[name="csrf-token"]').attr('content');

  function request(method, path, data) {
    const opts = {
      url: BASE + path,
      method: method,
      dataType: 'json',
      headers: { 'X-CSRF-Token': csrf },
    };
    if (method === 'GET') {
      opts.data = data;
    } else {
      opts.contentType = 'application/json';
      opts.data = JSON.stringify(data || {});
    }

    return new Promise(function (resolve, reject) {
      $.ajax(opts)
        .done(function (res) {
          if (res && res.success) resolve(res);
          else reject({ status: 200, message: (res && res.message) || 'Unexpected response.', errors: {} });
        })
        .fail(function (xhr) {
          const res = xhr.responseJSON || {};
          const err = {
            status: xhr.status,
            message: res.message || (xhr.status === 0 ? 'Check your connection and try again.' : 'Something went wrong.'),
            errors: (res.meta && res.meta.errors) || {},
          };
          if (xhr.status === 401) $(document).trigger('vms:unauthorised');
          reject(err);
        });
    });
  }

  VMS.api = {
    get: function (path, params) {
      return request('GET', path, params);
    },
    post: function (path, body) {
      return request('POST', path, body);
    },
    setCsrf: function (token) {
      csrf = token;
      $('meta[name="csrf-token"]').attr('content', token);
    },
    csrf: function () {
      return csrf;
    },
  };
})(jQuery, window.VMS);
