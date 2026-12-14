/* KROOKED ADMIN — all admin behaviour lives in this one file. */
(() => {
  'use strict';
  const $ = id => document.getElementById(id);

  /* ---------- Mobile menu ---------- */
  const side = $('aSide'), scrim = $('aScrim'), menuBtn = $('aMenuBtn');
  function setMenu(open) {
    if (!side || !menuBtn) return;
    side.classList.toggle('is-open', open);
    if (scrim) scrim.classList.toggle('is-open', open);
    menuBtn.setAttribute('aria-expanded', String(open));
    menuBtn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
  }
  if (menuBtn) menuBtn.addEventListener('click', () => setMenu(!side.classList.contains('is-open')));
  if (scrim) scrim.addEventListener('click', () => setMenu(false));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { setMenu(false); closeLightbox(); } });

  /* ---------- Confirm before risky actions: <form data-confirm="Are you sure?"> ---------- */
  document.addEventListener('submit', e => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    const msg = form.dataset.confirm;
    if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
    // stop double clicks while the page is saving
    form.querySelectorAll('button[type="submit"]').forEach(b => {
      setTimeout(() => b.classList.add('is-busy'), 0);
    });
  });
  // Coming back with the browser's Back button should not leave buttons disabled
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('.is-busy').forEach(b => b.classList.remove('is-busy'));
  });

  /* ---------- Flash message: close button + fade away after a few seconds ---------- */
  document.querySelectorAll('.a-flash').forEach(box => {
    const hide = () => { box.hidden = true; };
    const x = box.querySelector('[data-flash-close]');
    if (x) x.addEventListener('click', hide);
    if (box.classList.contains('is-ok')) setTimeout(hide, 6000);
  });

  /* ---------- Product form: add / remove size and color rows ---------- */
  document.querySelectorAll('[data-add-row]').forEach(btn => {
    btn.addEventListener('click', () => {
      const kind = btn.dataset.addRow;                       // 'size' or 'color'
      const tpl = $(kind === 'size' ? 'tplSize' : 'tplColor');
      const rows = $(kind === 'size' ? 'sizeRows' : 'colorRows');
      if (!tpl || !rows) return;
      rows.appendChild(tpl.content.cloneNode(true));
      const last = rows.lastElementChild;
      const first = last && last.querySelector('input');
      if (first) first.focus();
    });
  });
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-remove-row]');
    if (!btn) return;
    const row = btn.closest('.a-row');
    const rows = row && row.parentElement;
    if (!row || !rows) return;
    if (rows.children.length <= 1) {                         // always keep one row: just clear it
      row.querySelectorAll('input').forEach(i => { if (i.type !== 'color') i.value = i.type === 'number' ? '0' : ''; });
      return;
    }
    row.remove();
  });

  /* ---------- Product form: preview photos before saving ---------- */
  const fileInput = $('newImages'), preview = $('newPreview');
  if (fileInput && preview) {
    fileInput.addEventListener('change', () => {
      preview.replaceChildren();
      [...fileInput.files].slice(0, 8).forEach(file => {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return;
        const wrap = document.createElement('div');
        wrap.className = 'a-img';
        const img = document.createElement('img');
        img.alt = file.name;
        img.src = URL.createObjectURL(file);
        img.onload = () => URL.revokeObjectURL(img.src);
        const cap = document.createElement('small');
        cap.className = 'a-muted';
        cap.textContent = file.name.length > 16 ? file.name.slice(0, 14) + '\u2026' : file.name;
        wrap.append(img, cap);
        preview.appendChild(wrap);
      });
    });
  }

  /* ---------- Click a GCash receipt to enlarge it ---------- */
  let lightbox = null;
  function closeLightbox() { if (lightbox) { lightbox.remove(); lightbox = null; } }
  document.addEventListener('click', e => {
    const img = e.target.closest('img.js-zoom');
    if (img) {
      closeLightbox();
      lightbox = document.createElement('div');
      lightbox.className = 'a-lightbox';
      lightbox.setAttribute('role', 'dialog');
      lightbox.setAttribute('aria-label', 'Enlarged image');
      const big = document.createElement('img');
      big.src = img.src;
      big.alt = img.alt;
      lightbox.appendChild(big);
      lightbox.addEventListener('click', closeLightbox);
      document.body.appendChild(lightbox);
    }
  });
})();