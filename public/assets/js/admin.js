// The Gallery admin: upload progress, drag-to-reorder, confirmations, small helpers.
(() => {
  'use strict';

  document.documentElement.classList.add('js');
  const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

  // Show or hide passwords -------------------------------------------------------

  document.querySelectorAll('input[type="password"]').forEach((input) => {
    const wrap = document.createElement('div');
    wrap.className = 'password-wrap';
    input.replaceWith(wrap);
    wrap.append(input);
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'password-toggle';
    const set = (show) => {
      input.type = show ? 'text' : 'password';
      button.textContent = show ? 'Hide' : 'Show';
      button.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
      button.setAttribute('aria-pressed', show ? 'true' : 'false');
    };
    set(false);
    button.addEventListener('click', () => {
      set(input.type === 'password');
      input.focus();
    });
    // Hide again before sending, so the browser's password manager still sees a password field.
    input.form?.addEventListener('submit', () => set(false));
    wrap.append(button);
  });

  // Phone menu -----------------------------------------------------------------

  const rail = document.querySelector('.rail');
  const menuToggle = rail?.querySelector('.menu-toggle');
  if (rail && menuToggle) {
    const setOpen = (open) => {
      rail.classList.toggle('is-open', open);
      menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    menuToggle.addEventListener('click', () => {
      const open = menuToggle.getAttribute('aria-expanded') !== 'true';
      setOpen(open);
      if (open) {
        rail.querySelector('.rail-nav a')?.focus();
      }
    });
    rail.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && rail.classList.contains('is-open')) {
        setOpen(false);
        menuToggle.focus();
      }
    });
    document.addEventListener('click', (event) => {
      if (rail.classList.contains('is-open') && !rail.contains(event.target)) {
        setOpen(false);
      }
    });
    rail.querySelectorAll('.rail-menu a').forEach((link) => link.addEventListener('click', () => setOpen(false)));
    window.matchMedia('(min-width: 820px)').addEventListener('change', (event) => {
      if (event.matches) {
        setOpen(false);
      }
    });
  }

  // Toast ------------------------------------------------------------------

  // Messages appear as toasts in the corner, so feedback is visible wherever you are on the page.
  const toastEl = document.getElementById('toast');
  let toastTimer = null;
  const toast = (message, type = 'ok') => {
    if (!toastEl) {
      return;
    }
    toastEl.textContent = message;
    toastEl.dataset.type = type;
    toastEl.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toastEl.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastEl.hidden = true; }, type === 'error' ? 6000 : 3200);
  };
  toastEl?.addEventListener('click', () => { toastEl.hidden = true; });

  // Server messages after a full page load: show them as a toast too when the page
  // was opened at a specific row, because the banner at the top is then out of view.
  const flashes = Array.from(document.querySelectorAll('.flash'));
  if (flashes.length && window.location.hash) {
    const last = flashes[flashes.length - 1];
    toast(last.textContent.trim(), last.classList.contains('flash-error') ? 'error' : 'ok');
  }

  const post = async (url, data) => {
    const body = new FormData();
    body.append('_csrf', token);
    for (const [key, value] of Object.entries(data)) {
      body.append(key, value);
    }
    const response = await fetch(url, {
      method: 'POST',
      body,
      headers: { Accept: 'application/json', 'X-CSRF-Token': token },
      credentials: 'same-origin',
    });
    const json = await response.json().catch(() => ({ ok: false, message: 'Something went wrong.' }));
    return json;
  };

  // Confirm dialog for forms marked data-confirm ------------------------------

  const confirmDialog = document.getElementById('confirm');

  // Opens the confirm dialog and resolves to true when the owner confirms.
  const askConfirm = ({ title, text = '', ok = 'Delete' }) => new Promise((resolve) => {
    if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
      resolve(window.confirm(title));
      return;
    }
    confirmDialog.querySelector('#confirm-title').textContent = title;
    confirmDialog.querySelector('#confirm-text').textContent = text;
    confirmDialog.querySelector('#confirm-ok').textContent = ok;
    confirmDialog.returnValue = 'cancel';
    confirmDialog.showModal();
    confirmDialog.addEventListener('close', () => resolve(confirmDialog.returnValue === 'ok'), { once: true });
  });

  // Delete a piece from a modal instead of a separate page. Without JavaScript the link
  // still leads to the confirmation page.
  document.addEventListener('click', async (event) => {
    const link = event.target.closest('a[data-delete]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
      return;
    }
    event.preventDefault();
    const confirmed = await askConfirm({ title: link.dataset.deleteTitle, text: link.dataset.deleteText, ok: 'Delete permanently' });
    if (!confirmed) {
      link.focus();
      return;
    }
    const result = await post(link.dataset.delete, {}).catch(() => ({ ok: false }));
    if (!result.ok) {
      toast(result.message || 'It could not be deleted. Try again.', 'error');
      link.focus();
      return;
    }
    if (link.dataset.deleteThen) {
      window.location.assign(link.dataset.deleteThen);
      return;
    }
    const row = link.closest('.work-row');
    const next = row?.nextElementSibling || row?.previousElementSibling;
    row?.remove();
    refreshArrows();
    showCounts(result.counts);
    toast(result.message);
    (next?.querySelector('.row-title') || document.getElementById('main'))?.focus();
  });

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') {
      return;
    }
    if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
      if (!window.confirm(form.dataset.confirm)) {
        event.preventDefault();
      }
      return;
    }
    event.preventDefault();
    askConfirm({ title: form.dataset.confirm, text: form.dataset.confirmText || '', ok: form.dataset.confirmOk || 'Delete' }).then((confirmed) => {
      if (confirmed) {
        form.dataset.confirmed = '1';
        form.requestSubmit();
      }
    });
  });

  // Upload ------------------------------------------------------------------

  const uploadForm = document.getElementById('upload-form');
  const uploadInput = document.getElementById('upload-input');
  const uploadList = document.getElementById('upload-list');
  const rowTemplate = document.getElementById('upload-row');

  const uploadOne = (file, row) => new Promise((resolve) => {
    const status = row.querySelector('.ul-status');
    const bar = row.querySelector('.bar');
    const fill = bar.querySelector('span');
    const set = (pct, text, state) => {
      fill.style.width = `${pct}%`;
      bar.setAttribute('aria-valuenow', String(pct));
      status.textContent = text;
      if (state) {
        row.dataset.state = state;
      }
    };

    const body = new FormData();
    body.append('_csrf', token);
    body.append('file', file, file.name);
    const xhr = new XMLHttpRequest();
    xhr.open('POST', uploadForm.action);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-CSRF-Token', token);
    xhr.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable) {
        const pct = Math.round((event.loaded / event.total) * 90);
        set(pct, pct < 90 ? `Uploading… ${pct}%` : 'Checking, rotating and resizing…');
      }
    });
    xhr.addEventListener('load', () => {
      let result = { ok: false, message: 'Something went wrong.' };
      try {
        result = JSON.parse(xhr.responseText);
      } catch (error) {
        // Keep the generic message.
      }
      set(100, result.message, result.ok ? 'ok' : 'error');
      resolve(result.ok);
    });
    xhr.addEventListener('error', () => {
      set(100, 'The upload did not finish. Check your connection and try again.', 'error');
      resolve(false);
    });
    set(0, 'Waiting…');
    xhr.send(body);
  });

  const uploadFiles = async (files) => {
    if (!files.length || !uploadList || !rowTemplate) {
      return;
    }
    uploadList.hidden = false;
    uploadList.replaceChildren();
    uploadInput.disabled = true;
    const rows = files.map((file) => {
      const row = rowTemplate.content.firstElementChild.cloneNode(true);
      const size = file.size >= 1048576 ? `${(file.size / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(file.size / 1024))} KB`;
      row.querySelector('.ul-name').textContent = `${file.name} · ${size}`;
      row.querySelector('.bar').setAttribute('aria-label', file.name);
      uploadList.append(row);
      return row;
    });
    let saved = 0;
    for (let i = 0; i < files.length; i += 1) {
      if (await uploadOne(files[i], rows[i])) {
        saved += 1;
      }
    }
    uploadInput.disabled = false;
    uploadInput.value = '';
    toast(`${saved} of ${files.length} uploaded${saved ? '. New pieces start hidden; show them when they are ready.' : '.'}`, saved ? 'ok' : 'error');
    if (saved) {
      setTimeout(() => window.location.reload(), 1600);
    }
  };

  if (uploadForm && uploadInput) {
    uploadInput.addEventListener('change', () => uploadFiles(Array.from(uploadInput.files || [])));
    ['dragenter', 'dragover'].forEach((type) => uploadForm.addEventListener(type, (event) => {
      if (event.dataTransfer && Array.from(event.dataTransfer.types).includes('Files')) {
        event.preventDefault();
        uploadForm.classList.add('is-over');
      }
    }));
    ['dragleave', 'drop'].forEach((type) => uploadForm.addEventListener(type, () => uploadForm.classList.remove('is-over')));
    uploadForm.addEventListener('drop', (event) => {
      if (event.dataTransfer && event.dataTransfer.files.length) {
        event.preventDefault();
        uploadFiles(Array.from(event.dataTransfer.files));
      }
    });
  }

  // Drag to reorder ------------------------------------------------------------

  const workList = document.getElementById('work-list');
  if (workList) {
    let dragging = null;

    workList.addEventListener('dragstart', (event) => {
      const row = event.target.closest('.work-row');
      if (!row) {
        return;
      }
      dragging = row;
      row.classList.add('is-dragging');
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', row.dataset.id);
    });

    workList.addEventListener('dragover', (event) => {
      if (!dragging) {
        return;
      }
      event.preventDefault();
      const over = event.target.closest('.work-row');
      if (!over || over === dragging) {
        return;
      }
      const rect = over.getBoundingClientRect();
      const after = event.clientY > rect.top + rect.height / 2;
      over.parentNode.insertBefore(dragging, after ? over.nextSibling : over);
    });

    workList.addEventListener('drop', (event) => {
      if (dragging) {
        event.preventDefault();
      }
    });

    workList.addEventListener('dragend', async () => {
      if (!dragging) {
        return;
      }
      dragging.classList.remove('is-dragging');
      dragging = null;
      refreshArrows();
      const ids = Array.from(workList.children).map((row) => row.dataset.id).join(',');
      const result = await post('/admin/works/reorder', { ids });
      toast(result.ok ? 'Order saved' : (result.message || 'The order could not be saved.'));
    });
  }

  // Star, eye and arrow buttons: update the row in place, no page reload, no scroll jump.

  const rowIcons = document.getElementById('row-icons');
  const iconHtml = (name) => rowIcons?.content.querySelector(`[data-icon="${name}"]`)?.innerHTML || '';
  const countsEl = document.getElementById('work-counts');
  const showCounts = (counts) => {
    if (countsEl && counts) {
      const works = counts.total === 1 ? 'work' : 'works';
      countsEl.textContent = `${counts.total} ${works} · ${counts.featured} featured · ${counts.hidden} hidden`;
    }
  };

  document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.inline) {
      return;
    }
    event.preventDefault();
    const button = form.querySelector('button');
    if (button.dataset.busy === '1') {
      return;
    }
    button.dataset.busy = '1';
    const data = Object.fromEntries(new FormData(form));
    delete data._csrf;
    const row = form.closest('.work-row');

    try {
      const result = await post(form.action, data);
      if (!result.ok) {
        toast(result.message || 'That did not work. Try again.', 'error');
        return;
      }
      const kind = form.dataset.inline;
      if (kind === 'feature') {
        const on = Boolean(result.featured);
        button.classList.toggle('is-on', on);
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
        form.querySelector('input[name="featured"]').value = on ? '0' : '1';
        row.querySelector('[data-badge="featured"]').hidden = !on;
      } else if (kind === 'visibility') {
        const on = Boolean(result.visible);
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
        button.innerHTML = iconHtml(on ? 'eye' : 'eye-off');
        form.querySelector('input[name="visible"]').value = on ? '0' : '1';
        row.querySelector('[data-badge="hidden"]').hidden = on;
        row.querySelector('.thumb')?.classList.toggle('is-hidden', !on);
      } else if (kind === 'move' && workList) {
        const up = data.direction === 'up';
        const sibling = up ? row.previousElementSibling : row.nextElementSibling;
        if (sibling) {
          workList.insertBefore(row, up ? sibling : sibling.nextElementSibling);
        }
        refreshArrows();
        const target = button.disabled ? row.querySelector(up ? '.move-down' : '.move-up') : button;
        target.focus({ preventScroll: true });
        row.scrollIntoView({ block: 'nearest' });
      }
      showCounts(result.counts);
      toast(result.message, kind === 'visibility' && /no alt text/i.test(result.message) ? 'warn' : 'ok');
    } catch (error) {
      toast('The change could not be saved. Check your connection and try again.', 'error');
    } finally {
      button.dataset.busy = '';
    }
  });

  function refreshArrows() {
    if (!workList) {
      return;
    }
    const rows = Array.from(workList.children);
    rows.forEach((item, i) => {
      const up = item.querySelector('.move-up');
      const down = item.querySelector('.move-down');
      if (up) up.disabled = i === 0;
      if (down) down.disabled = i === rows.length - 1;
    });
  }

  // Privacy starter text ---------------------------------------------------------

  const starterButton = document.getElementById('privacy-starter-btn');
  const starter = document.getElementById('privacy-starter');
  const privacyField = document.getElementById('privacy');
  if (starterButton && starter && privacyField) {
    starterButton.addEventListener('click', async () => {
      if (privacyField.value.trim() !== '') {
        const replace = await askConfirm({ title: 'Replace your privacy text?', text: 'The starter text will replace what is in the box now. Nothing is saved until you press Save settings.', ok: 'Replace' });
        if (!replace) {
          return;
        }
      }
      privacyField.value = starter.content.textContent.trim();
      privacyField.focus();
      toast('Starter text inserted. Fill in the parts in [brackets], then save.');
    });
  }

  // Alt text counter -----------------------------------------------------------

  for (const counter of document.querySelectorAll('[data-counter-for]')) {
    const field = document.getElementById(counter.dataset.counterFor);
    if (!field) {
      continue;
    }
    const max = field.maxLength > 0 ? field.maxLength : null;
    const update = () => {
      counter.textContent = max ? `${field.value.length} / ${max}` : String(field.value.length);
    };
    field.addEventListener('input', update);
    update();
  }

  // Social link rows -------------------------------------------------------------

  const linkRows = document.getElementById('link-rows');
  const linkAdd = document.getElementById('link-add');
  const iconTemplate = document.getElementById('platform-icons');
  if (linkRows) {
    const max = parseInt(linkRows.dataset.max || '8', 10);
    const iconFor = (platform) => {
      const source = iconTemplate?.content.querySelector(`[data-platform="${CSS.escape(platform)}"]`);
      return source ? source.innerHTML : '';
    };
    const renumber = () => {
      Array.from(linkRows.children).forEach((row, i) => {
        row.querySelector('select').setAttribute('aria-label', `Platform for link ${i + 1}`);
        row.querySelector('input').setAttribute('aria-label', `Address for link ${i + 1}`);
        row.querySelector('.link-remove').setAttribute('aria-label', `Remove link ${i + 1}`);
      });
      if (linkAdd) {
        linkAdd.hidden = linkRows.children.length >= max;
      }
    };
    linkRows.addEventListener('change', (event) => {
      if (event.target.matches('select')) {
        event.target.closest('.link-row').querySelector('.link-icon').innerHTML = iconFor(event.target.value);
      }
    });
    linkRows.addEventListener('click', (event) => {
      const button = event.target.closest('.link-remove');
      if (!button) {
        return;
      }
      const row = button.closest('.link-row');
      if (linkRows.children.length > 1) {
        row.remove();
        linkRows.lastElementChild?.querySelector('input')?.focus();
      } else {
        row.querySelector('input').value = '';
      }
      renumber();
    });
    linkAdd?.addEventListener('click', () => {
      if (linkRows.children.length >= max) {
        return;
      }
      const source = linkRows.lastElementChild;
      const row = source.cloneNode(true);
      const unique = `${Date.now()}`;
      row.querySelector('select').id = `lp-${unique}`;
      row.querySelector('input').id = `lu-${unique}`;
      row.querySelectorAll('label').forEach((label) => label.remove());
      row.querySelector('input').value = '';
      const used = Array.from(linkRows.querySelectorAll('select')).map((select) => select.value);
      const select = row.querySelector('select');
      const next = Array.from(select.options).map((option) => option.value).find((value) => !used.includes(value));
      if (next) {
        select.value = next;
        row.querySelector('.link-icon').innerHTML = iconFor(next);
      }
      linkRows.append(row);
      renumber();
      row.querySelector('input').focus();
    });
    renumber();
  }
})();
