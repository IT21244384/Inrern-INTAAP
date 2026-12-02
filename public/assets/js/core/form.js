/*
 * Windows and record forms. Forms are built from the same field definitions the
 * PHP API checks against, so the screen and the server agree.
 */
(function ($, VMS) {
  'use strict';

  const ui = VMS.ui;
  let uid = 0;

  /** Modal Smart window. Returns { win, $body, close }. size: 'short' | 'wide' | undefined */
  ui.window = function (title, html, size) {
    $('smart-window.form-window').remove();
    const win = document.createElement('smart-window');
    win.className = 'form-window' + (size ? ' form-window--' + size : '');
    win.label = title;
    win.modal = true;
    win.headerButtons = ['close'];
    win.innerHTML = '<div class="window-body">' + html + '</div>';
    document.body.appendChild(win);
    // Controls inside the window fire their own bubbling "close" events,
    // so only react when the window itself closes.
    win.addEventListener('close', function (e) {
      if (e.target === win) setTimeout(() => win.remove(), 300);
    });
    win.open();
    return { win: win, $body: $(win).find('.window-body'), close: () => win.close() };
  };

  /** Asks before something that cannot be undone. Resolves true or false. */
  ui.confirm = function (message, label) {
    return new Promise(function (resolve) {
      const $d = $('<dialog class="confirm"><p></p><div class="form-actions"><button type="button" class="btn btn--secondary" value="">Cancel</button>' +
        '<button type="button" class="btn btn--danger" value="1"></button></div></dialog>').appendTo('body');
      $d.find('p').text(message);
      $d.find('.btn--danger').text(label || 'Delete');
      $d.on('click', 'button', function () { $d[0].close(this.value); });
      $d.on('close', function () {
        const ok = $d[0].returnValue === '1';
        $d.remove();
        resolve(ok);
      });
      $d[0].showModal();
    });
  };

  function optionHtml(f, value, options, parent) {
    let items = f.options ? f.options.map((o) => ({ value: o, label: o })) : (options && options[f.list]) || [];
    if (f.dependsOn) items = items.filter((o) => o.parent === parent);
    value = value == null ? '' : String(value);
    let html = f.required && value !== '' ? '' : '<option value="">' + (f.required ? 'Select…' : 'None') + '</option>';
    if (value !== '' && !items.some((o) => String(o.value) === value)) {
      html += '<option value="' + ui.esc(value) + '">' + ui.esc(f.type === 'relation' ? 'Current choice (no longer listed)' : value) + '</option>';
    }
    items.forEach((o) => { html += '<option value="' + ui.esc(o.value) + '">' + ui.esc(o.label) + '</option>'; });
    return html;
  }

  function initial(f, values) {
    if (values && values[f.name] != null) return values[f.name];
    return f.default != null ? f.default : '';
  }

  function fieldHtml(f, values, options) {
    const id = 'f' + (++uid);
    const v = initial(f, values);
    const name = ' id="' + id + '" name="' + f.name + '"';
    const max = f.maxLength ? ' maxlength="' + f.maxLength + '"' : '';
    let input;
    if (f.type === 'checkbox') {
      return '<div class="field' + (f.wide ? ' field--wide' : '') + '" data-field="' + f.name + '"><label class="check"><input type="checkbox"' + name +
        (Number(v) ? ' checked' : '') + '> ' + ui.esc(f.label) + '</label></div>';
    }
    if (f.type === 'textarea') input = '<textarea class="input" rows="3"' + name + max + '>' + ui.esc(v) + '</textarea>';
    else if (f.type === 'select' || f.type === 'relation') {
      input = '<select class="input"' + name + '>' + optionHtml(f, v, options, f.dependsOn && values ? values[f.dependsOn] : '') + '</select>';
    } else if (f.type === 'number' || f.type === 'money') {
      input = '<input class="input" type="number" inputmode="decimal" step="' + (f.integer ? 1 : '0.01') + '" min="' + (f.min || 0) + '"' + (f.max ? ' max="' + f.max + '"' : '') + name +
        ' value="' + ui.esc(v) + '">';
    } else {
      const type = { colour: 'color', password: 'password', date: 'date', email: 'email', tel: 'tel' }[f.type] || 'text';
      input = '<input class="input" type="' + type + '"' + name + max + ' value="' + ui.esc(v) + '"' + (type === 'password' ? ' autocomplete="new-password"' : ' autocomplete="off"') + '>';
    }
    return '<div class="field' + (f.wide ? ' field--wide' : '') + '" data-field="' + f.name + '"><label class="field__label" for="' + id + '">' + ui.esc(f.label) +
      (f.required ? ' <span class="field__required">*</span>' : '') + '</label>' + input + (f.help ? '<span class="field__hint">' + ui.esc(f.help) + '</span>' : '') + '</div>';
  }

  const form = {
    html: function (fields, values, options) {
      return '<div class="fields">' + fields.map((f) => fieldHtml(f, values, options)).join('') + '</div>';
    },

    /** Set select values and wire showWhen / dependsOn. */
    bind: function ($form, fields, values, options) {
      const $el = (name) => $form.find('[name="' + name + '"]');
      fields.forEach(function (f) {
        if (f.type === 'select' || f.type === 'relation') $el(f.name).val(String(initial(f, values)));
        if (f.showWhen) {
          const sync = () => $form.find('[data-field="' + f.name + '"]').prop('hidden', f.showWhen[1].indexOf($el(f.showWhen[0]).val()) < 0);
          $el(f.showWhen[0]).on('change', sync);
          sync();
        }
        if (f.dependsOn) {
          $el(f.dependsOn).on('change', function () { $el(f.name).html(optionHtml(f, '', options, this.value)); });
        }
      });
    },

    read: function ($form, fields) {
      const out = {};
      fields.forEach(function (f) {
        const el = $form.find('[name="' + f.name + '"]')[0];
        out[f.name] = f.type === 'checkbox' ? (el.checked ? 1 : 0) : f.type === 'password' ? el.value : $.trim(el.value);
      });
      return out;
    },

    /** Quick checks in the browser; the server checks everything again. */
    check: function (fields, data) {
      const errors = {};
      fields.forEach(function (f) {
        if (f.showWhen && f.showWhen[1].indexOf(data[f.showWhen[0]]) < 0) return;
        const v = data[f.name];
        const label = f.label.replace(/ \(.*\)$/, '');
        if (f.required && v === '') errors[f.name] = label + ' is required.';
        else if (v !== '' && f.minLength && v.length < f.minLength) errors[f.name] = 'Use at least ' + f.minLength + ' characters.';
        else if (v !== '' && f.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) errors[f.name] = 'Enter a valid email address, e.g. name@company.co.uk';
        else if (v !== '' && (f.type === 'number' || f.type === 'money')) {
          if (isNaN(v)) errors[f.name] = label + ' must be a number.';
          else if (Number(v) < (f.min || 0)) errors[f.name] = f.min ? label + ' must be at least ' + f.min + '.' : label + " can't be negative.";
          else if (f.max && Number(v) > f.max) errors[f.name] = label + ' must be at most ' + f.max + '.';
        }
      });
      return errors;
    },

    /** Submit handling shared by windows and pages. save(data) returns a promise. */
    wire: function ($form, fields, save, done, label) {
      $form.on('submit', function (e) {
        e.preventDefault();
        const data = form.read($form, fields);
        const errors = form.check(fields, data);
        const n = Object.keys(errors).length;
        const $alert = $form.find('.form-alert');
        ui.fieldErrors($form, errors);
        $alert.text(n ? 'Fix ' + n + ' field' + (n > 1 ? 's' : '') + ' to continue.' : '').prop('hidden', !n);
        if (n) return $form.find('.field--error :input').first().trigger('focus');
        const $btn = $form.find('button[type=submit]').prop('disabled', true).text('Saving…');
        const reset = () => $btn.prop('disabled', false).text(label);
        Promise.resolve(save(data))
          .then(function (res) { return done(res, reset); })
          .catch(function (err) {
            ui.fieldErrors($form, err.errors || {});
            $alert.text(err.message).prop('hidden', false);
            reset();
          });
      });
    },

    /**
     * Open a record form in a window.
     * opts: title, fields, values, options, size, label, save(data), onSaved(res), files {entity, id}, intro, remove()
     */
    open: function (opts) {
      const label = opts.label || 'Save';
      const w = ui.window(opts.title,
        '<form class="form-grid" novalidate><div class="form-alert" hidden role="alert"></div>' + (opts.intro || '') +
        form.html(opts.fields, opts.values, opts.options) +
        (opts.files ? '<div class="field"><span class="field__label">Attachments</span><ul class="file-list" data-files></ul><div class="dropzone" data-dropzone></div></div>' : '') +
        '<div class="form-actions">' + (opts.remove ? '<button type="button" class="btn btn--ghost btn--danger-text" data-remove>Delete</button><div class="spacer"></div>' : '') +
        '<button type="button" class="btn btn--secondary" data-cancel>Cancel</button><button type="submit" class="btn btn--primary">' + ui.esc(label) + '</button></div></form>', opts.size || (opts.fields.length < 6 ? 'short' : undefined));
      const $form = w.$body.find('form');
      form.bind($form, opts.fields, opts.values, opts.options);
      $form.on('click', '[data-cancel]', w.close);
      $form.on('click', '[data-remove]', () => opts.remove(w.close));
      const files = opts.files ? form.attachments($form, opts.files) : null;

      form.wire($form, opts.fields, opts.save, function (res) {
        return (files ? files.upload(res.data.id) : Promise.resolve()).then(function () {
          w.close();
          ui.toast(res.message);
          if (opts.onSaved) opts.onSaved(res);
        });
      }, label);
      return w;
    },

    /** Attachment list plus Dropzone; queued files upload after the record is saved. */
    attachments: function ($form, files) {
      const $list = $form.find('[data-files]');
      if (files.id) {
        VMS.api.get('attachments/list.php', { entity: files.entity, id: files.id }).then(function (res) {
          $list.html(res.data.map((a) => '<li><a target="_blank" rel="noopener" href="/php/api/attachments/download.php?id=' + a.id + '">' + ui.esc(a.original_name) + '</a>' +
            '<span class="muted">' + Math.max(1, Math.round(a.size / 1024)) + ' KB</span><button type="button" class="btn btn--ghost btn--sm" data-unfile="' + a.id + '">Remove</button></li>').join(''));
        }).catch((err) => $list.html('<li class="muted">' + ui.esc(err.message) + '</li>'));
        $list.on('click', '[data-unfile]', function () {
          const $btn = $(this);
          ui.confirm('Remove this file? This cannot be undone.', 'Remove').then(function (ok) {
            if (!ok) return;
            VMS.api.post('attachments/delete.php', { id: $btn.data('unfile') })
              .then((res) => { $btn.closest('li').remove(); ui.toast(res.message); })
              .catch((err) => ui.toast(err.message, 'error'));
          });
        });
      }
      const dz = new Dropzone($form.find('[data-dropzone]')[0], {
        url: '/php/api/attachments/upload.php',
        autoProcessQueue: false, parallelUploads: 10, maxFiles: 10, maxFilesize: 10,
        acceptedFiles: '.png,.jpg,.jpeg,.pdf', addRemoveLinks: true,
        dictDefaultMessage: 'Drop files here or click to browse · PNG, JPG, PDF up to 10 MB',
        headers: { 'X-CSRF-Token': VMS.api.csrf() },
      });
      return {
        upload: function (id) {
          return new Promise(function (resolve) {
            if (!dz.getQueuedFiles().length) return resolve();
            dz.on('sending', function (_f, _x, data) { data.append('entity', files.entity); data.append('id', id); });
            dz.on('error', (file, msg) => ui.toast(file.name + ': ' + ((msg && msg.message) || msg), 'error'));
            dz.on('queuecomplete', resolve);
            dz.processQueue();
          });
        },
      };
    },
  };

  VMS.form = form;
})(jQuery, window.VMS);
