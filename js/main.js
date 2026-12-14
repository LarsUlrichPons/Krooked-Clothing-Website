(() => {
  const $ = id => document.getElementById(id);
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- Notifications: one reusable modal ----------
     notice.show({ type: 'success' | 'error' | 'info', title, message,
                   actions: [{ label, primary, href, onClick }], autoClose: milliseconds })       */
  const notice = (() => {
    let root = null, card = null, lastFocus = null, prevOverflow = '', timer = null;

    function build() {
      root = document.createElement('div');
      root.className = 'notice';
      root.hidden = true;
      root.innerHTML =
        '<div class="notice__backdrop" data-notice-close></div>' +
        '<div class="notice__card" role="alertdialog" aria-modal="true" aria-labelledby="noticeTitle" aria-describedby="noticeMsg" tabindex="-1">' +
          '<button type="button" class="notice__x" data-notice-close aria-label="Close">&times;</button>' +
          '<span class="notice__icon" aria-hidden="true"></span>' +
          '<h2 class="notice__title" id="noticeTitle"></h2>' +
          '<p class="notice__msg" id="noticeMsg"></p>' +
          '<div class="notice__actions"></div>' +
        '</div>';
      document.body.appendChild(root);
      card = root.querySelector('.notice__card');
      root.addEventListener('click', e => { if (e.target.closest('[data-notice-close]')) hide(); });
      document.addEventListener('keydown', e => { if (e.key === 'Escape' && !root.hidden) hide(); });
    }

    function hide() {
      if (!root || root.hidden) return;
      clearTimeout(timer);
      root.hidden = true;
      document.documentElement.style.overflow = prevOverflow;
      if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
    }

    function show(o) {
      if (!root) build();
      clearTimeout(timer);
      if (root.hidden) { lastFocus = document.activeElement; prevOverflow = document.documentElement.style.overflow; }
      root.className = 'notice is-' + (o.type || 'success');
      root.querySelector('.notice__title').textContent = o.title || '';
      root.querySelector('.notice__msg').textContent = o.message || '';
      const box = root.querySelector('.notice__actions');
      box.replaceChildren();
      const list = (o.actions && o.actions.length) ? o.actions : [{ label: 'OK', primary: true }];
      let primaryEl = null;
      list.forEach(a => {
        const el = document.createElement(a.href ? 'a' : 'button');
        if (a.href) el.href = a.href; else el.type = 'button';
        el.className = 'cbtn ' + (a.primary ? 'cbtn--primary' : 'cbtn--ghost');
        el.textContent = a.label;
        el.addEventListener('click', () => { hide(); if (a.onClick) a.onClick(); });
        box.appendChild(el);
        if (a.primary && !primaryEl) primaryEl = el;
      });
      root.hidden = false;
      document.documentElement.style.overflow = 'hidden';
      (primaryEl || card).focus();
      if (o.autoClose) timer = setTimeout(hide, o.autoClose);
    }
    return { show, hide };
  })();

  // A notice that has to survive a page reload / redirect (e.g. "You're signed in").
  const NOTICE_KEY = 'krooked_notice';
  function queueNotice(n) { try { sessionStorage.setItem(NOTICE_KEY, JSON.stringify(n)); } catch (e) { /* storage blocked */ } }
  function showPendingNotices() {
    // 1) queued before a reload or redirect
    try {
      const raw = sessionStorage.getItem(NOTICE_KEY);
      if (raw) { sessionStorage.removeItem(NOTICE_KEY); notice.show(JSON.parse(raw)); return; }
    } catch (e) { /* ignore */ }
    // 2) ?notice=... added by the server (e.g. after logging out)
    const url = new URL(window.location.href);
    const key = url.searchParams.get('notice');
    if (key) {
      url.searchParams.delete('notice');
      history.replaceState(null, '', url);
      if (key === 'signedout') notice.show({ type: 'info', title: "You're signed out", message: 'See you soon! Your cart is still saved on this device.', autoClose: 4000 });
      return;
    }
    // 3) messages set by PHP pages (the account page)
    const sn = $('serverNotice');
    if (sn) {
      const ok = sn.dataset.type === 'ok';
      notice.show({ type: ok ? 'success' : 'error', title: ok ? 'Success' : 'Please check this',
                    message: sn.dataset.message || '', autoClose: ok ? 4000 : 0 });
    }
  }

  /* ---------- Hero carousel ---------- */
  if (document.querySelector('.hero')) {
    const slides = [...document.querySelectorAll('.hero__slide')];
    const dots = [...document.querySelectorAll('.dot')];
    const hero = document.querySelector('.hero');
    let current = 0, timer = null;

    function goTo(i) {
      slides[current].classList.remove('is-active');
      dots[current].classList.remove('is-active');
      current = (i + slides.length) % slides.length;
      slides[current].classList.add('is-active');
      dots[current].classList.add('is-active');
    }
    const start = () => { if (!reduceMotion) timer = setInterval(() => goTo(current + 1), 5000); };
    const stop = () => clearInterval(timer);

    dots.forEach(d => d.addEventListener('click', () => { stop(); goTo(+d.dataset.index); start(); }));
    hero.addEventListener('mouseenter', stop);
    hero.addEventListener('mouseleave', start);

    let startX = 0;
    hero.addEventListener('touchstart', e => { startX = e.touches[0].clientX; stop(); }, { passive: true });
    hero.addEventListener('touchend', e => {
      const dx = e.changedTouches[0].clientX - startX;
      if (Math.abs(dx) > 40) goTo(current + (dx < 0 ? 1 : -1));
      start();
    });
    start();
  }

  /* ---------- Dropdown panels: search + account ---------- */
  const panels = [
    { btn: $('searchBtn'),  el: $('searchPanel'),  focus: $('searchInput') },
    { btn: $('accountBtn'), el: $('accountPanel'), focus: $('loginEmail') },
  ];
  function setPanel(p, open) {
    p.el.classList.toggle('is-open', open);
    p.el.setAttribute('aria-hidden', String(!open));
    p.btn.setAttribute('aria-expanded', String(open));
    if (open) setTimeout(() => p.focus.focus(), 200);
  }
  function closePanels(except) { panels.forEach(p => { if (p !== except) setPanel(p, false); }); }

  panels.forEach(p => {
    p.btn.addEventListener('click', () => {
      // Signed in: the account icon opens the account page instead of the sign-in pop-up.
      if (p.btn.id === 'accountBtn' && document.body.dataset.signedIn === '1') {
        window.location.href = 'account.php';
        return;
      }
      const open = !p.el.classList.contains('is-open');
      closePanels(p); setCart(false); setPanel(p, open);
    });
    p.el.querySelector('[data-close]').addEventListener('click', () => setPanel(p, false));
  });
  document.addEventListener('click', e => {
    panels.forEach(p => {
      if (p.el.classList.contains('is-open') && !p.el.contains(e.target) && !p.btn.contains(e.target)
          && !(p.el.id === 'accountPanel' && accountBusy())) setPanel(p, false);
    });
  });

  /* ---------- Cart panel ---------- */
  const cart = $('cartPanel'), scrim = $('scrim'), cartBtn = $('cartBtn');
  function setCart(open) {
    cart.classList.toggle('is-open', open);
    scrim.classList.toggle('is-open', open);
    cart.setAttribute('aria-hidden', String(!open));
    cartBtn.setAttribute('aria-expanded', String(open));
    document.documentElement.style.overflow = open ? 'hidden' : '';
  }
  cartBtn.addEventListener('click', () => { closePanels(); setCart(!cart.classList.contains('is-open')); });
  scrim.addEventListener('click', () => setCart(false));
  document.querySelectorAll('[data-close-cart]').forEach(b => b.addEventListener('click', () => {
    setCart(false);
    if (b.dataset.href) window.location.href = b.dataset.href;   // home page: Continue Shopping -> shop
  }));

  document.addEventListener('keydown', e => { if (e.key === 'Escape') { closePanels(); setCart(false); } });

  /* ---------- Cart items (saved in this browser) ---------- */
  const CART_KEY = 'krooked_cart';
  let cartItems = [];
  try { cartItems = JSON.parse(localStorage.getItem(CART_KEY)) || []; } catch (e) { cartItems = []; }
  if (!Array.isArray(cartItems)) cartItems = [];
  const MAX_PER_ITEM = 10;   // most of one item (same size + color) per order; place_order.php uses the same limit
  const maxFor = p => Math.min(MAX_PER_ITEM, Number.isFinite(p.stock) ? Math.max(0, Math.floor(p.stock)) : MAX_PER_ITEM);
  cartItems = cartItems
    .filter(i => i && typeof i.id === 'string' && typeof i.name === 'string'
      && Number.isFinite(i.price) && Number.isInteger(i.qty) && i.qty > 0)
    .map(i => ({ ...i, qty: Math.min(i.qty, MAX_PER_ITEM) }));   // never throw a saved item away just for its quantity
  const saveCart = () => { try { localStorage.setItem(CART_KEY, JSON.stringify(cartItems)); } catch (e) { /* storage blocked */ } };
  const money = n => '\u20B1' + Number(n).toLocaleString('en-US');

  const listEl = $('cartItems'), emptyEl = $('cartEmpty'), footEl = $('cartFoot');
  const totalEl = $('cartTotal'), titleEl = $('cartTitle'), badge = $('cartBadge');

  function makeBtn(label, text, fn, cls) {
    const b = document.createElement('button');
    b.type = 'button'; b.textContent = text; b.setAttribute('aria-label', label);
    if (cls) b.className = cls;
    b.addEventListener('click', fn);
    return b;
  }
  function cartRow(it) {
    const li = document.createElement('li'); li.className = 'cart__row';
    const thumb = document.createElement('div'); thumb.className = 'cart__thumb';
    if (/^images\/[\w\-./]+$/.test(it.img || '')) thumb.style.backgroundImage = `url('${it.img}')`;

    const info = document.createElement('div');
    const name = document.createElement('div'); name.className = 'cart__name'; name.textContent = it.name;
    const meta = document.createElement('div'); meta.className = 'cart__meta'; meta.textContent = [it.size, it.color, money(it.price)].filter(Boolean).join(' \u00B7 ');
    const qty = document.createElement('div'); qty.className = 'cart__qty';
    const num = document.createElement('span'); num.textContent = it.qty;
    qty.append(
      makeBtn('Decrease quantity', '\u2212', () => changeQty(it, -1)), num,
      makeBtn('Increase quantity', '+', () => changeQty(it, 1))
    );
    info.append(name, meta, qty);

    const side = document.createElement('div'); side.className = 'cart__side';
    const price = document.createElement('div'); price.textContent = money(it.price * it.qty);
    side.append(price, makeBtn('Remove ' + it.name, 'Remove', () => removeItem(it), 'cart__remove'));

    li.append(thumb, info, side);
    return li;
  }
  function renderCart() {
    const count = cartItems.reduce((n, i) => n + i.qty, 0);
    const total = cartItems.reduce((n, i) => n + i.qty * i.price, 0);
    cart.classList.toggle('has-items', count > 0);
    emptyEl.hidden = count > 0; footEl.hidden = count === 0; titleEl.hidden = count === 0;
    badge.hidden = count === 0; badge.textContent = count > 99 ? '99+' : count;
    totalEl.textContent = money(total);
    listEl.replaceChildren(...cartItems.map(cartRow));
  }
  function changeQty(it, d) {
    const maxQty = maxFor(it);
    if (d > 0 && it.qty >= maxQty) {                 // already at the limit: tell the customer, keep the cart as is
      notifyCartResult('max', it);
      return;
    }
    it.qty += d;
    if (it.qty < 1 || maxQty <= 0) cartItems = cartItems.filter(x => x !== it);
    else it.qty = Math.min(it.qty, maxQty);
    saveCart(); renderCart();
  }
  function removeItem(it) { cartItems = cartItems.filter(x => x !== it); saveCart(); renderCart(); }
  // Returns 'ok', 'max' (cart already holds all the stock) or 'out' (sold out).
  function addToCart(p) {
    const maxQty = maxFor(p);
    if (maxQty <= 0) return 'out';
    const found = cartItems.find(i => i.id === p.id && i.size === p.size && (i.color || '') === (p.color || ''));
    if (found && found.qty >= maxQty) return 'max';
    if (found) found.qty = Math.min(maxQty, found.qty + 1); else cartItems.push({ ...p, qty: 1 });
    saveCart(); renderCart();
    badge.classList.remove('pop'); void badge.offsetWidth; badge.classList.add('pop');
    return 'ok';
  }
  function notifyCartResult(result, p) {
    const what = [p.name, [p.size, p.color].filter(Boolean).join(', ')].filter(Boolean).join(' \u2013 ');
    if (result === 'ok') {
      notice.show({
        type: 'success', title: 'Added to cart', message: what,
        actions: [
          { label: 'Continue shopping' },
          { label: 'View cart', primary: true, onClick: () => { closePanels(); setCart(true); } }
        ]
      });
    } else if (result === 'max') {
      notice.show({ type: 'info', title: 'Maximum reached',
        message: (Number.isFinite(p.stock) && p.stock < MAX_PER_ITEM)
          ? `You already have all available stock of ${what} in your cart.`
          : `You can order up to ${MAX_PER_ITEM} of ${what} at a time.`,
        actions: [{ label: 'View cart', primary: true, onClick: () => { closePanels(); setCart(true); } }] });
    } else {
      notice.show({ type: 'error', title: 'Out of stock', message: `${what} is out of stock.` });
    }
  }
  renderCart();

/* ---------- Checkout page ---------- */
  const checkout = document.querySelector('.checkout');
  if (checkout) {
    const checkoutLayout = $('checkoutLayout');
    const checkoutItems = $('checkoutItems');
    const checkoutEmpty = $('checkoutEmpty');
    const checkoutTotals = $('checkoutTotals');
    const checkoutCartBlock = $('checkoutCartBlock');
    const checkoutItemCount = $('checkoutItemCount');
    const checkoutForm = $('checkoutForm');
    const checkoutError = $('checkoutError');
    const gcashFields = $('gcashFields');
    const gcashReceipt = $('gcashReceipt');
    const gcashReceiptMsg = $('gcashReceiptMsg');
    const gcashPreview = $('gcashPreview');
    const gcashPreviewImg = $('gcashPreviewImg');
    const gcashFileName = $('gcashFileName');
    const gcashRemoveFile = $('gcashRemoveFile');
    const uploadWrap = gcashReceipt ? gcashReceipt.closest('.cupload') : null;
    const reviewReceiptBlock = $('reviewReceiptBlock');
    const reviewReceipt = $('reviewReceipt');
    const step1Msg = $('step1Msg');
    const modal = $('checkoutModal');
    const modalBackdrop = $('checkoutModalBackdrop');
    const modalClose = $('checkoutModalClose');
    const modalMeta = $('checkoutModalMeta');
    const steps = [...checkoutForm.querySelectorAll('.cstep')];
    let activeStep = 1;
    let maxUnlockedStep = 1;
    let receiptDataUrl = '';
    let receiptName = '';

    const numericOnlyNames = new Set(['phone', 'postal', 'gcashNumber']);
    const numericMaxLen = { phone: 11, postal: 4, gcashNumber: 16 };

    const getShippingFee = () => {
      const checked = checkoutForm.querySelector('input[name="shippingMethod"]:checked');
      return checked ? Number(checked.dataset.fee || 0) : 0;
    };

    function sanitizeDigitsOnly(input) {
      const maxLen = numericMaxLen[input.name] || 32;
      const cleaned = input.value.replace(/\D+/g, '').slice(0, maxLen);
      if (input.value !== cleaned) {
        input.value = cleaned;
      }
      return cleaned;
    }

    function setFieldError(input, msg) {
      const field = input.closest('.cfield');
      if (!field) return;
      field.classList.toggle('has-error', Boolean(msg));
      const msgEl = field.querySelector('.cfield__msg');
      if (msgEl) msgEl.textContent = msg || '';
    }

    function setReceiptError(msg) {
      if (!uploadWrap) return;
      uploadWrap.classList.toggle('has-error', Boolean(msg));
      if (gcashReceiptMsg) gcashReceiptMsg.textContent = msg || '';
    }

    function validateInput(input) {
      const name = input.name;
      const val = numericOnlyNames.has(name)
        ? sanitizeDigitsOnly(input)
        : input.value.trim();

      if (input.required && !val) {
        setFieldError(input, 'This field is required.');
        return false;
      }
      if (name === 'phone' && val && !/^09\d{9}$/.test(val)) {
        setFieldError(input, 'Enter an 11-digit mobile number starting with 09.');
        return false;
      }
      if (name === 'postal' && val && !/^\d{4}$/.test(val)) {
        setFieldError(input, 'Enter a 4-digit zip code.');
        return false;
      }
      if (name === 'gcashNumber' && val && !/^\d{6,16}$/.test(val)) {
        setFieldError(input, 'Enter numbers only (6–16 digits).');
        return false;
      }

      setFieldError(input, '');
      return true;
    }

    function clearReceipt() {
      receiptDataUrl = '';
      receiptName = '';
      if (gcashReceipt) gcashReceipt.value = '';
      if (gcashPreview) gcashPreview.hidden = true;
      if (gcashPreviewImg) gcashPreviewImg.src = '';
      if (gcashFileName) gcashFileName.textContent = '';
      setReceiptError('');
    }

    if (gcashReceipt) {
      gcashReceipt.addEventListener('change', () => {
        const file = gcashReceipt.files && gcashReceipt.files[0];
        if (!file) {
          clearReceipt();
          return;
        }
        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowed.includes(file.type)) {
          clearReceipt();
          setReceiptError('Only JPG, PNG, or WEBP images are allowed.');
          return;
        }
        if (file.size > 5 * 1024 * 1024) {
          clearReceipt();
          setReceiptError('File size must be 5MB or smaller.');
          return;
        }

        setReceiptError('');
        receiptName = file.name;
        gcashFileName.textContent = file.name;
        const reader = new FileReader();
        reader.onload = ev => {
          receiptDataUrl = String(ev.target && ev.target.result || '');
          gcashPreviewImg.src = receiptDataUrl;
          gcashPreview.hidden = false;
        };
        reader.readAsDataURL(file);
      });
    }

    if (gcashRemoveFile) {
      gcashRemoveFile.addEventListener('click', clearReceipt);
    }

    checkoutForm.querySelectorAll('.cfield input').forEach(inp => {
      inp.addEventListener('input', () => {
        if (numericOnlyNames.has(inp.name)) {
          sanitizeDigitsOnly(inp);
        }
        if (step1Msg) step1Msg.textContent = '';
        if (inp.closest('.cfield')?.classList.contains('has-error')) {
          validateInput(inp);
        }
      });

      inp.addEventListener('paste', () => {
        if (!numericOnlyNames.has(inp.name)) return;
        requestAnimationFrame(() => {
          sanitizeDigitsOnly(inp);
          if (inp.closest('.cfield')?.classList.contains('has-error')) {
            validateInput(inp);
          }
        });
      });

      inp.addEventListener('blur', () => validateInput(inp));
    });

    function updateReview() {
      const fd = new FormData(checkoutForm);
      const addrParts = [
        fd.get('fullName'),
        fd.get('phone'),
        [fd.get('street'), fd.get('barangay'), fd.get('city'), fd.get('postal')].filter(Boolean).join(', ')
      ].filter(Boolean);
      $('reviewAddress').textContent = addrParts.join(' · ') || '—';

      const method = fd.get('shippingMethod') || '—';
      $('reviewShipping').textContent = `${method} (${money(getShippingFee())})`;

      const pay = fd.get('payment') || '—';
      if (pay === 'GCash') {
        const ref = [fd.get('gcashName'), fd.get('gcashNumber')].filter(Boolean).join(' · ');
        $('reviewPayment').textContent = ref ? `GCash (${ref})` : 'GCash';
        if (reviewReceiptBlock) {
          reviewReceiptBlock.hidden = false;
          reviewReceipt.textContent = receiptName || 'Not attached';
        }
      } else {
        $('reviewPayment').textContent = pay;
        if (reviewReceiptBlock) reviewReceiptBlock.hidden = true;
      }
    }

    function goToStep(stepNum) {
      activeStep = stepNum;
      maxUnlockedStep = Math.max(maxUnlockedStep, stepNum);
      steps.forEach(stepEl => {
        const n = Number(stepEl.dataset.step);
        const isCurrent = n === activeStep;
        const isDone = n < maxUnlockedStep && !isCurrent;
        const badgeEl = stepEl.querySelector('.cstep__num');

        stepEl.classList.toggle('is-active', isCurrent);
        stepEl.classList.toggle('is-completed', isDone);
        stepEl.querySelector('.cstep__body').hidden = !isCurrent;
        stepEl.querySelector('.cstep__header').setAttribute('aria-expanded', String(isCurrent));

        if (badgeEl) {
          badgeEl.textContent = isDone ? '\u2713' : String(n);
        }

        const editTag = stepEl.querySelector('.cstep__edit');
        if (editTag) editTag.hidden = !isDone;
      });
      if (stepNum === 4) updateReview();
    }

    function validateStep(stepNum) {
      const stepEl = checkoutForm.querySelector(`.cstep[data-step="${stepNum}"]`);
      const inputs = [...stepEl.querySelectorAll('input[required]')];
      let firstInvalid = null;
      let allValid = true;

      for (const inp of inputs) {
        const ok = validateInput(inp);
        if (!ok) {
          allValid = false;
          if (!firstInvalid) firstInvalid = inp;
        }
      }

      if (stepNum === 3) {
        const isGcash = checkoutForm.querySelector('input[name="payment"]:checked').value === 'GCash';
        if (isGcash && !receiptDataUrl) {
          setReceiptError('Please upload your GCash payment screenshot/receipt.');
          allValid = false;
        } else {
          setReceiptError('');
        }
      }

      if (!allValid) {
        if (stepNum === 1 && step1Msg) {
          step1Msg.textContent = 'Please fix the highlighted shipping fields before proceeding.';
        }
        if (firstInvalid) firstInvalid.focus();
        return false;
      }

      if (stepNum === 1 && step1Msg) step1Msg.textContent = '';
      return true;
    }

    checkoutForm.querySelectorAll('[data-next]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (!validateStep(activeStep)) return;
        goToStep(Number(btn.dataset.next));
      });
    });

    checkoutForm.querySelectorAll('[data-prev]').forEach(btn => {
      btn.addEventListener('click', () => goToStep(Number(btn.dataset.prev)));
    });

    checkoutForm.querySelectorAll('[data-step-toggle]').forEach(btn => {
      btn.addEventListener('click', () => {
        const target = Number(btn.dataset.stepToggle);
        if (target <= maxUnlockedStep && target !== activeStep) goToStep(target);
      });
    });

    function checkoutRow(it) {
      const li = document.createElement('li');
      li.className = 'checkout__item';

      const thumb = document.createElement('span');
      thumb.className = 'checkout__item-thumb';
      if (/^images\/[\w\-./]+$/.test(it.img || '')) thumb.style.backgroundImage = `url('${it.img}')`;

      const info = document.createElement('span');
      info.className = 'checkout__item-info';
      const name = document.createElement('strong');
      name.textContent = it.name;
      const meta = document.createElement('small');
      meta.textContent = [it.size, it.color, `Qty ${it.qty}`].filter(Boolean).join(' · ');
      info.append(name, meta);

      const price = document.createElement('strong');
      price.className = 'checkout__item-price';
      price.textContent = money(it.price * it.qty);
      li.append(thumb, info, price);
      return li;
    }

    function renderCheckout() {
      const count = cartItems.reduce((n, i) => n + i.qty, 0);
      const subtotal = cartItems.reduce((n, i) => n + i.qty * i.price, 0);
      const shipping = count ? getShippingFee() : 0;

      checkoutEmpty.hidden = count > 0;
      checkoutTotals.hidden = count === 0;
      checkoutCartBlock.hidden = count === 0;
      checkoutForm.hidden = count === 0;

      checkoutItemCount.textContent = count;
      checkoutItems.replaceChildren(...cartItems.map(checkoutRow));
      $('checkoutSubtotal').textContent = money(subtotal);
      $('checkoutShipping').textContent = money(shipping);
      $('checkoutTotal').textContent = money(subtotal + shipping);
    }

    function setPaymentFields() {
      const gcash = checkoutForm.querySelector('input[name="payment"]:checked').value === 'GCash';
      gcashFields.hidden = !gcash;
      gcashFields.querySelectorAll('input[type="text"]').forEach(input => {
        input.required = gcash;
        if (!gcash) {
          input.value = '';
          setFieldError(input, '');
        }
      });
      if (!gcash) clearReceipt();
    }

    function openConfirmModal(summaryLines) {
      if (modalMeta) {
        modalMeta.replaceChildren(...summaryLines.map(line => {
          const p = document.createElement('p');
          p.textContent = line;
          return p;
        }));
      }
      if (modalBackdrop) modalBackdrop.hidden = false;
      if (modal) {
        modal.hidden = false;
        document.documentElement.style.overflow = 'hidden';
        if (modalClose) modalClose.focus();
      }
    }

    function closeConfirmModal() {
      if (modal) modal.hidden = true;
      if (modalBackdrop) modalBackdrop.hidden = true;
      document.documentElement.style.overflow = '';
    }

    if (modalClose) modalClose.addEventListener('click', closeConfirmModal);
    if (modalBackdrop) modalBackdrop.addEventListener('click', closeConfirmModal);
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && modal && !modal.hidden) closeConfirmModal();
    });

    checkoutForm.querySelectorAll('input[name="shippingMethod"]').forEach(input => {
      input.addEventListener('change', renderCheckout);
    });

    checkoutForm.querySelectorAll('input[name="payment"]').forEach(input => {
      input.addEventListener('change', setPaymentFields);
    });

    checkoutForm.addEventListener('submit', async e => {
      e.preventDefault();
      const showError = msg => {
        if (!checkoutError) return;
        checkoutError.textContent = msg;
        checkoutError.hidden = false;
      };
      if (checkoutError) checkoutError.hidden = true;

      if (!validateStep(1)) {
        goToStep(1);
        return;
      }
      if (!validateStep(3)) {
        goToStep(3);
        return;
      }
      if (!cartItems.length) {
        showError('Your cart is empty.');
        return;
      }
      if (document.body.dataset.signedIn !== '1') {
        notice.show({
          type: 'info', title: 'Sign in to place your order',
          message: 'Please sign in or create an account to continue. Your cart and details are kept.',
          actions: [{ label: 'Sign in', primary: true, onClick: () => { const acc = $('accountBtn'); if (acc) acc.click(); } }]
        });
        return;
      }

      // The server re-checks prices, stock and shipping fees, so only ids, sizes, colors and quantities are sent.
      const submitBtn = checkoutForm.querySelector('button[type="submit"]');
      const fd = new FormData(checkoutForm);          // includes the GCash receipt file when GCash is chosen
      fd.delete('savedAddress');
      fd.append('csrf', checkoutForm.dataset.csrf || '');
      fd.append('cart', JSON.stringify(cartItems.map(i => ({ id: i.id, size: i.size, color: i.color || '', qty: i.qty }))));

      submitBtn.disabled = true;
      submitBtn.textContent = 'Placing order\u2026';
      let res;
      try {
        const r = await fetch('place_order.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        res = await r.json();
      } catch (err) {
        res = { ok: false, error: 'Network error. Please try again.' };
      }
      submitBtn.disabled = false;
      submitBtn.textContent = 'Confirm';

      if (!res.ok) {
        showError(res.error || 'Could not place your order.');
        notice.show({ type: 'error', title: "We couldn't place your order", message: res.error || 'Please try again.' });
        return;
      }

      const summaryLines = [
        `Order no.: ${res.orderNo}`,
        `Recipient: ${fd.get('fullName') || '\u2014'} (${fd.get('phone') || '\u2014'})`,
        `Courier: ${fd.get('shippingMethod') || '\u2014'}`,
        `Payment: ${res.payment}`,
        `Total: ${money(res.total)}`,
        res.payment === 'GCash' ? "We'll check your payment and update your order." : 'Please prepare the exact amount for delivery.'
      ];

      cartItems = [];
      saveCart();
      renderCart();
      renderCheckout();
      openConfirmModal(summaryLines);
    });

    // Saved addresses: picking one fills the shipping fields (the default is already filled in by PHP).
    const savedSel = $('savedAddress');
    if (savedSel) {
      savedSel.addEventListener('change', () => {
        const o = savedSel.selectedOptions[0];
        if (!o) return;
        ['fullName', 'phone', 'street', 'barangay', 'city', 'postal'].forEach(n => {
          const el = checkoutForm.elements[n];
          if (!el) return;
          el.value = o.dataset[n] || '';
          setFieldError(el, '');
        });
        if (step1Msg) step1Msg.textContent = '';
      });
    }

    setPaymentFields();
    renderCheckout();
    goToStep(1);
  }
  /* ---------- Shop page: category filter + product cards ---------- */
  const pgrid = $('pgrid');
  if (pgrid) {
    const cards = [...pgrid.querySelectorAll('.pcard')];
    const cats = [...document.querySelectorAll('.cat')];
    const catsNav = document.querySelector('.cats');
    const countEl = $('shopCount'), clearEl = $('shopClear'), emptyShop = $('shopEmpty');

    function applyCat(cat) {
      let shown = 0;
      cards.forEach(c => { const m = !cat || c.dataset.cats.split(',').includes(cat); c.hidden = !m; if (m) shown++; });
      cats.forEach(a => a.classList.toggle('is-active', a.dataset.cat === cat));
      catsNav.classList.toggle('has-active', !!cat);
      countEl.textContent = `${shown} product${shown === 1 ? '' : 's'}`;
      clearEl.hidden = !cat; emptyShop.hidden = shown > 0;
      const url = new URL(window.location.href);
      if (cat) url.searchParams.set('cat', cat); else url.searchParams.delete('cat');
      history.replaceState(null, '', url);
    }
    cats.forEach(a => a.addEventListener('click', e => {
      e.preventDefault();
      applyCat(a.classList.contains('is-active') ? '' : a.dataset.cat);   // click again to clear
    }));
    clearEl.addEventListener('click', e => { e.preventDefault(); applyCat(''); });
  }

  /* ---------- Product cards (shop page + "You may also like") ---------- */
  document.querySelectorAll('.pcard').forEach(card => {
    const chips = [...card.querySelectorAll('.size-chip')];
    const addButton = card.querySelector('[data-add]');
    const add = card.querySelector('.pcard__add');
    const updateCardStock = () => {
      const selected = chips.find(chip => chip.getAttribute('aria-pressed') === 'true');
      const stock = selected ? +selected.dataset.stock : 0;
      card.dataset.stock = stock;
      addButton.disabled = stock <= 0;
      add.textContent = stock <= 0 ? 'Out of stock' : 'Add to cart';
    };
    chips.forEach(chip => chip.addEventListener('click', () => {
      card.dataset.size = chip.dataset.size;
      chips.forEach(c => c.setAttribute('aria-pressed', String(c === chip)));
      updateCardStock();
    }));
    addButton.addEventListener('click', () => {
      const item = { id: card.dataset.id, name: card.dataset.name, price: +card.dataset.price,
                     img: card.dataset.img, size: card.dataset.size, color: card.dataset.color,
                     stock: +card.dataset.stock };
      const result = addToCart(item);
      notifyCartResult(result, item);
      if (result !== 'ok') return;
      add.textContent = 'Added \u2713';
      card.classList.add('is-added');
      clearTimeout(card._t);
      card._t = setTimeout(() => { card.classList.remove('is-added'); updateCardStock(); }, 1300);
    });
    updateCardStock();
  });

  /* ---------- Product page ---------- */
  const pdp = document.querySelector('.pdp[data-id]');
  if (pdp) {
    const main = $('pdpMain');
    const thumbs = [...document.querySelectorAll('button.pdp__thumb')];
    thumbs.forEach(t => t.addEventListener('click', () => {
      if (/^images\/[\w\-./]+$/.test(t.dataset.src || '')) main.style.backgroundImage = `url('${t.dataset.src}')`;
      thumbs.forEach(x => x.setAttribute('aria-current', String(x === t)));
    }));

    const addBtn = $('pdpAdd'), label = addBtn.querySelector('.pdp__add-label');
    const stockStatus = $('pdpStock');
    let stocks = {};
    try { stocks = JSON.parse(pdp.dataset.stocks || '{}'); } catch (e) { stocks = {}; }
    const picked = name => { const r = pdp.querySelector(`input[name="${name}"]:checked`); return r ? r.value : ''; };
    const updatePdpStock = () => {
      const size = picked('size');
      const stock = Math.max(0, Number(stocks[size]) || 0);
      addBtn.disabled = stock <= 0;
      label.textContent = stock <= 0 ? 'Out of stock' : 'Add to cart';
      const anySize = !!pdp.querySelector('input[name="size"]:not(:disabled)');
      stockStatus.classList.toggle('is-low', stock > 0 && stock <= 5);
      stockStatus.classList.toggle('is-out', !size ? !anySize : stock <= 0);
      stockStatus.textContent = !size ? (anySize ? 'Select a size' : 'Currently out of stock')
        : stock <= 0 ? `Size ${size} is out of stock`
        : stock <= 5 ? `Only ${stock} left in size ${size}`
        : `${stock} in stock for size ${size}`;
    };
    pdp.querySelectorAll('input[name="size"]').forEach(input => input.addEventListener('change', updatePdpStock));
    addBtn.addEventListener('click', () => {
      const size = picked('size');
      const item = { id: pdp.dataset.id, name: pdp.dataset.name, price: +pdp.dataset.price,
                     img: pdp.dataset.img, size, color: picked('color'), stock: Math.max(0, Number(stocks[size]) || 0) };
      const result = addToCart(item);
      notifyCartResult(result, item);
      if (result !== 'ok') return;
      label.textContent = 'Added \u2713';
      addBtn.classList.add('is-added');
      clearTimeout(addBtn._t);
      addBtn._t = setTimeout(() => { addBtn.classList.remove('is-added'); updatePdpStock(); }, 1300);
    });
    updatePdpStock();
  }


/* ---------- Search: matching products on top, suggested products below ---------- */
  const input = $('searchInput');
  const empty = $('resultsEmpty');
  const items = [...document.querySelectorAll('.result')];

  if (input && empty && items.length) {
    const resultsList = items[0].closest('.results');
    empty.setAttribute('role', 'status');

    // "Suggested products" block, placed under the results and the message
    const suggestions = document.createElement('section');
    suggestions.className = 'search__suggestions';
    suggestions.innerHTML = '<h3 class="search__section-title">SUGGESTED PRODUCTS</h3>'
                          + '<ul class="results search__suggested-grid"></ul>';   // a real <ul>, because the cards are <li>
    const suggestedGrid = suggestions.querySelector('.search__suggested-grid');
    empty.insertAdjacentElement('afterend', suggestions);

    // Always the top 3 products (the first three in the product list)
    items.slice(0, 3).forEach(i => suggestedGrid.appendChild(i.cloneNode(true)));

    function updateSearch() {
      const q = input.value.trim().toLowerCase();

      if (!q) {                                   // nothing typed: just a prompt
        items.forEach(i => { i.hidden = false; });
        resultsList.hidden = true;
        empty.textContent = 'Search for products';
        empty.hidden = false;
        return;
      }

      const matches = items.filter(i => (i.dataset.name || i.textContent).toLowerCase().includes(q));
      items.forEach(i => { i.hidden = !matches.includes(i); });
      resultsList.hidden = matches.length === 0;
      empty.textContent = 'No products found';   // only visible when nothing matches
      empty.hidden = matches.length > 0;
    }

    input.addEventListener('input', updateSearch);
    updateSearch();
  }

  /* ---------- Account flow ----------
     signin <-> signup -> code (signed in)
     signin -> forgot -> code -> newpass (signed in)
     The code step is shared by sign-up and password reset.
     All steps talk to auth.php.                                        */
  const ACTIONS = { signin: 'signin', signup: 'signup', forgot: 'forgot', verify: 'verify', resend: 'resend', reset: 'newpass' };

  async function api(step, data) {
    try {
      const r = await fetch('auth.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...data, action: ACTIONS[step] })
      });
      return await r.json();
    } catch (e) {
      return { ok: false, error: 'Network error. Please try again.' };
    }
  }

  // After a successful sign in the page reloads (or opens the setup steps for a new account),
  // and the "You're signed in" modal is shown on the page that loads next.
  function signedIn(view, res, o = {}) {
    setNote(view, res.message || 'Signed in.', 'ok');
    queueNotice({
      type: 'success',
      title: o.title || "You're signed in",
      message: o.message || 'Welcome back to KROOKED.',
      autoClose: 4500
    });
    setTimeout(() => {
      if (o.toAccount) window.location.href = 'account.php?tab=setup';
      else window.location.reload();
    }, 400);
  }

  const titles = {
    signin: 'Sign in or Create Account', signup: 'Create Account', forgot: 'Forgot Password',
    code: 'Verification Code', newpass: 'Enter Password',
  };
  const views = {};
  document.querySelectorAll('.auth[data-view]').forEach(f => { views[f.dataset.view] = f; });
  const authTitle = $('authTitle');
  const boxes = [...views.code.querySelectorAll('.code input')];
  let flow = 'signup';      // which flow the code step belongs to: 'signup' or 'reset'
  let pendingEmail = '';
  let currentView = 'signin';

  // Don't close the account pop-up on an outside click while someone is mid-flow
  // (e.g. they tapped away to copy the code from their email).
  function accountBusy() {
    if (currentView !== 'signin') return true;
    return [...views.signin.querySelectorAll('input')].some(i => i.value);
  }

  const emailOk = v => /^\S+@\S+\.\S+$/.test(v);

  function setNote(view, msg, type) {
    const n = views[view].querySelector('.auth__note');
    n.textContent = msg || '';
    n.className = 'auth__note' + (type ? ' is-' + type : '');
  }
  function showView(name, msg, type, focus = true, email = '') {
    currentView = name;
    Object.keys(views).forEach(k => { views[k].hidden = k !== name; });
    views[name].reset();
    views[name].querySelectorAll('.pw-toggle').forEach(resetToggle);
    if (email && views[name].elements.email) views[name].elements.email.value = email;
    authTitle.textContent = titles[name];
    setNote(name, msg, type);
    if (focus) setTimeout(() => { const i = views[name].querySelector('input'); if (i) i.focus(); }, 50);
  }

  // Show / hide password
  function resetToggle(b) { b.previousElementSibling.type = 'password'; b.textContent = 'Show'; b.setAttribute('aria-pressed', 'false'); }
  document.querySelectorAll('.pw-toggle').forEach(b => b.addEventListener('click', () => {
    const input = b.previousElementSibling, show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    b.textContent = show ? 'Hide' : 'Show';
    b.setAttribute('aria-pressed', String(show));
  }));

  document.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => showView(b.dataset.go)));

  // 6-digit code boxes: auto-advance, backspace, arrows, paste / autofill
  boxes.forEach((b, i) => {
    b.addEventListener('input', () => {
      const d = b.value.replace(/\D/g, '');
      if (d.length > 1) {
        d.slice(0, 6 - i).split('').forEach((c, j) => { boxes[i + j].value = c; });
        boxes[Math.min(i + d.length, 5)].focus();
      } else {
        b.value = d;
        if (d && boxes[i + 1]) boxes[i + 1].focus();
      }
    });
    b.addEventListener('keydown', e => {
      if (e.key === 'Backspace' && !b.value && boxes[i - 1]) boxes[i - 1].focus();
      if (e.key === 'ArrowLeft' && boxes[i - 1]) boxes[i - 1].focus();
      if (e.key === 'ArrowRight' && boxes[i + 1]) boxes[i + 1].focus();
    });
    b.addEventListener('focus', () => b.select());
  });

  // Resend code, with a 30 second cooldown
  const resendBtn = $('resendBtn');
  let cooldown = null;
  function startCooldown() {
    let t = 30;
    clearInterval(cooldown);
    const tick = () => {
      resendBtn.textContent = t > 0 ? `Resend code (${t}s)` : 'Resend code';
      resendBtn.disabled = t > 0;
      if (t <= 0) clearInterval(cooldown);
      t--;
    };
    tick();
    cooldown = setInterval(tick, 1000);
  }
  resendBtn.addEventListener('click', async () => {
    const res = await api('resend', {});
    if (!res.ok) { setNote('code', res.error || 'Could not resend.', 'error'); return; }
    boxes.forEach(b => { b.value = ''; });
    setNote('code', res.message || 'A new code was sent.', 'ok');
    startCooldown();
    boxes[0].focus();
  });
  $('wrongEmail').addEventListener('click', () => showView(flow === 'signup' ? 'signup' : 'forgot', '', '', true, pendingEmail));

  function goToCode(email, msg) {
    pendingEmail = email;
    // Same wording whether or not the account exists, so it can't be used to look up who has one.
    const text = msg || (flow === 'signup' ? `Enter the 6-digit code sent to ${email}.`
                                           : `If an account exists for ${email}, we sent a 6-digit code.`);
    showView('code', text);
    startCooldown();
  }

  const handlers = {
    async signin(v) {
      if (!emailOk(v.email)) return setNote('signin', 'Enter a valid e-mail address.', 'error');
      if (!v.password) return setNote('signin', 'Enter your password.', 'error');
      const res = await api('signin', v);
      if (!res.ok) return setNote('signin', res.error, 'error');
      if (res.next === 'code') { flow = 'signup'; return goToCode(v.email, res.message); }   // e-mail never verified
      signedIn('signin', res);
    },
    async signup(v) {
      if (!emailOk(v.email)) return setNote('signup', 'Enter a valid e-mail address.', 'error');
      if (v.password.length < 8) return setNote('signup', 'Password must be at least 8 characters.', 'error');
      const res = await api('signup', v);
      if (!res.ok) return setNote('signup', res.error, 'error');
      flow = 'signup'; goToCode(v.email);
    },
    async forgot(v) {
      if (!emailOk(v.email)) return setNote('forgot', 'Enter a valid e-mail address.', 'error');
      const res = await api('forgot', v);
      if (!res.ok) return setNote('forgot', res.error, 'error');
      flow = 'reset'; goToCode(v.email);
    },
    async code() {
      const code = boxes.map(b => b.value).join('');
      if (!/^\d{6}$/.test(code)) return setNote('code', 'Enter all 6 digits.', 'error');
      const res = await api('verify', { code });
      if (!res.ok) return setNote('code', res.error, 'error');
      if (res.next === 'newpass') return showView('newpass');
      signedIn('code', res, { toAccount: true, title: 'Welcome to KROOKED!', message: "Your account is ready and you're signed in. Let's finish setting it up." });
    },
    async newpass(v) {
      if (v.password.length < 8) return setNote('newpass', 'Password must be at least 8 characters.', 'error');
      if (v.password !== v.password2) return setNote('newpass', "Passwords don't match.", 'error');
      const res = await api('reset', v);
      if (!res.ok) return setNote('newpass', res.error, 'error');
      signedIn('newpass', res, { title: 'Password updated', message: "Your password was changed and you're signed in." });
    },
  };

  Object.entries(views).forEach(([name, f]) => {
    f.addEventListener('submit', async e => {
      e.preventDefault();
      const btn = f.querySelector('button[type="submit"]');
      btn.disabled = true;
      try { await handlers[name](Object.fromEntries(new FormData(f))); }
      finally { btn.disabled = false; }
    });
  });
  showPendingNotices();
})();