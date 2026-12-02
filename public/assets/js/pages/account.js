/* Account pages: user profile (details, password, photo) and company profile. */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;

  function inlineForm($host, title, fields, values, label, save, done, note) {
    $host.html('<h2 class="card__title">' + title + '</h2>' + (note ? '<p class="muted" style="margin-bottom:var(--spacing-md)">' + note + '</p>' : '') + '<form class="form-grid" novalidate><div class="form-alert" hidden role="alert"></div>' + VMS.form.html(fields, values) +
      '<div class="form-actions"><button type="submit" class="btn btn--primary">' + label + '</button></div></form>');
    const $form = $host.find('form');
    VMS.form.wire($form, fields, save, function (res, reset) {
      reset();
      ui.toast(res.message);
      done(res, $form);
    }, label);
  }

  VMS.router.register('/account/profile', {
    title: 'User Profile',
    render: function ($page) {
      const u = () => VMS.user;
      $page.html('<div class="grid-3"><section class="card card--padded" data-photo></section><section class="card card--padded" data-details></section><section class="card card--padded" data-password></section></div>');
      const req = { required: true };
      inlineForm($page.find('[data-details]'), 'Account', [
        $.extend({ name: 'first_name', label: 'First name', type: 'text', maxLength: 60, wide: true }, req), $.extend({ name: 'last_name', label: 'Last name', type: 'text', maxLength: 60, wide: true }, req),
        $.extend({ name: 'email', label: 'Email', type: 'email', wide: true }, req), { name: 'mobile', label: 'Mobile', type: 'tel', wide: true },
      ], u(), 'Save profile', (d) => VMS.api.post('account/profile.php', d), function (res) {
        VMS.layout.setUser(res.data.user);
        photo();
      });
      inlineForm($page.find('[data-password]'), 'Password', [
        $.extend({ name: 'current', label: 'Current password', type: 'password', wide: true }, req), $.extend({ name: 'next', label: 'New password', type: 'password', wide: true, help: 'At least 8 characters with a letter and a number.' }, req),
        $.extend({ name: 'confirm', label: 'Confirm new password', type: 'password', wide: true }, req),
      ], {}, 'Change password', (d) => VMS.api.post('account/password.php', d), (_res, $form) => $form[0].reset());

      function photo() {
        const $p = $page.find('[data-photo]').html('<h2 class="card__title">Photo</h2><div class="profile"><span class="avatar avatar--xl avatar--c' + (u().id % 4) + '">' + VMS.layout.avatar(u()) + '</span><p class="cell-primary">' + ui.esc(u().name) +
          '</p><p class="muted">' + ui.esc((u().role === 'admin' ? 'Administrator' : 'Staff') + (u().team ? ' · ' + u().team : '')) + '</p><label class="btn btn--secondary">Choose photo<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only"></label>' +
          (u().avatar ? '<button type="button" class="btn btn--ghost btn--sm" data-remove>Remove photo</button>' : '') + '<p class="field__hint">PNG, JPG or WebP up to 3 MB</p><p class="field__error" role="alert" data-error></p></div>');
        const done = (res) => { VMS.layout.setUser(res.data.user); ui.toast(res.message); photo(); };
        const fail = (message) => $p.find('[data-error]').text(message);
        $p.find('input').on('change', function () {
          const file = this.files[0];
          if (!file) return;
          if (file.size > 3 * 1024 * 1024) return fail('Files must be 3 MB or smaller.');
          const data = new FormData();
          data.append('avatar', file);
          $.ajax({ url: '/php/api/account/avatar.php', method: 'POST', data: data, processData: false, contentType: false, dataType: 'json', headers: { 'X-CSRF-Token': VMS.api.csrf() } })
            .done(done).fail((xhr) => fail((xhr.responseJSON && xhr.responseJSON.message) || 'The file did not upload. Try again.'));
        });
        $p.find('[data-remove]').on('click', () => VMS.api.post('account/avatar.php', { remove: true }).then(done).catch((err) => fail(err.message)));
      }
      photo();
    },
  });

  VMS.router.register('/account/company', {
    title: 'Company Profile',
    render: function ($page) {
      $page.html('<div class="grid-3"><section class="card card--padded" style="grid-column:span 2" data-company>' + ui.skeleton(6) + '</section><section class="card card--padded" data-admins></section></div>');
      VMS.api.get('account/company.php').then(function (res) {
        const m = res.meta;
        $page.find('[data-admins]').html('<h2 class="card__title">Administrators</h2><ul class="mini-list">' + m.admins.map((a) => '<li><span class="cell-primary">' + ui.esc(a.name) + '</span><span class="cell-secondary">' + ui.esc(a.email) + '</span><span class="cell-secondary">' + ui.esc(a.mobile) + '</span></li>').join('') + '</ul>');
        const $c = $page.find('[data-company]');
        if (m.can_edit) {
          inlineForm($c, 'Company details', m.fields, res.data, 'Save company', (d) => VMS.api.post('account/company.php', d), (r) => VMS.layout.setUser(r.data.user));
        } else {
          $c.html('<h2 class="card__title">Company details</h2><dl class="facts">' + m.fields.map((f) => '<div><dt>' + ui.esc(f.label) + '</dt><dd>' + ui.esc(res.data[f.name] || '–') + '</dd></div>').join('') + '</dl><p class="muted">Only an administrator can change these details.</p>');
        }
      }).catch((err) => ui.errorState($page.find('[data-company]'), "We couldn't load the company profile. " + err.message, () => VMS.router.navigate('/account/company', true)));
    },
  });
})(jQuery, window.VMS);
