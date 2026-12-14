// js/auth.js - connects the account panel forms to auth.php.
// Load it AFTER main.js. If main.js already has placeholder submit handlers for
// these forms, remove them so each form is only handled once.
(function () {
  'use strict';

  var panel = document.getElementById('accountPanel');
  if (!panel) return;

  var title = document.getElementById('authTitle');
  var forms = {};
  panel.querySelectorAll('form.auth').forEach(function (f) { forms[f.dataset.view] = f; });

  var titles = {
    signin: 'Sign in or Create Account',
    signup: 'Create Account',
    forgot: 'Forgot Password',
    code: 'Enter Your Code',
    newpass: 'New Password'
  };

  var current = 'signin';
  var pendingFlow = 'signup'; // 'signup' or 'reset' (only affects the "Wrong email?" button)

  function show(view) {
    current = view;
    Object.keys(forms).forEach(function (k) { forms[k].hidden = (k !== view); });
    if (title) title.textContent = titles[view] || titles.signin;
    note(forms[view], '');
    var first = forms[view].querySelector('input');
    if (first) setTimeout(function () { first.focus(); }, 50);
  }

  function note(form, msg, isError) {
    var n = form && form.querySelector('.auth__note');
    if (!n) return;
    n.textContent = msg || '';
    n.classList.toggle('is-error', !!isError);
  }

  function api(payload) {
    return fetch('auth.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Unexpected server reply.' }; });
    }).catch(function () {
      return { ok: false, error: 'Network error. Please try again.' };
    });
  }

  function val(form, name) {
    var el = form.querySelector('[name="' + name + '"]');
    return el ? el.value : '';
  }

  function busy(form, on) {
    var b = form.querySelector('button[type="submit"]');
    if (b) b.disabled = on;
  }

  function handle(form, payload, onOk) {
    busy(form, true);
    note(form, '');
    api(payload).then(function (res) {
      busy(form, false);
      if (!res.ok) { note(form, res.error || 'Something went wrong.', true); return; }
      onOk(res);
    });
  }

  function afterResult(form, res, flow) {
    if (res.next === 'code') {
      pendingFlow = flow;
      forms.code.querySelectorAll('.code input').forEach(function (i) { i.value = ''; });
      show('code');
      note(forms.code, res.message || '');
    } else if (res.next === 'newpass') {
      show('newpass');
      note(forms.newpass, res.message || '');
    } else if (res.next === 'done') {
      note(form, res.message || 'Signed in.');
      document.dispatchEvent(new CustomEvent('krooked:signedin'));
      setTimeout(function () { window.location.reload(); }, 600);
    }
  }

  // ----- submits -----
  forms.signin.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = forms.signin;
    handle(f, { action: 'signin', email: val(f, 'email'), password: val(f, 'password') },
      function (res) { afterResult(f, res, 'signup'); });
  });

  forms.signup.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = forms.signup;
    handle(f, { action: 'signup', email: val(f, 'email'), password: val(f, 'password') },
      function (res) { afterResult(f, res, 'signup'); });
  });

  forms.forgot.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = forms.forgot;
    handle(f, { action: 'forgot', email: val(f, 'email') },
      function (res) { afterResult(f, res, 'reset'); });
  });

  forms.code.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = forms.code;
    var code = Array.prototype.map.call(f.querySelectorAll('.code input'), function (i) { return i.value; }).join('');
    handle(f, { action: 'verify', code: code }, function (res) { afterResult(f, res, pendingFlow); });
  });

  forms.newpass.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = forms.newpass;
    var pw = f.querySelectorAll('input[type="password"]');
    handle(f, { action: 'newpass', password: pw[0] ? pw[0].value : '', password2: pw[1] ? pw[1].value : '' },
      function (res) { afterResult(f, res, 'signup'); });
  });

  // ----- code step extras -----
  var resend = document.getElementById('resendBtn');
  if (resend) resend.addEventListener('click', function () {
    resend.disabled = true;
    api({ action: 'resend' }).then(function (res) {
      note(forms.code, res.ok ? (res.message || 'A new code was sent.') : (res.error || 'Could not resend.'), !res.ok);
      setTimeout(function () { resend.disabled = false; }, 5000);
    });
  });

  var wrong = document.getElementById('wrongEmail');
  if (wrong) wrong.addEventListener('click', function () {
    show(pendingFlow === 'reset' ? 'forgot' : 'signup');
  });

  // Code boxes: type to advance, backspace to go back, paste a full code.
  var boxes = forms.code.querySelectorAll('.code input');
  boxes.forEach(function (box, i) {
    box.setAttribute('maxlength', '1');
    box.addEventListener('input', function () {
      box.value = box.value.replace(/\D/g, '').slice(0, 1);
      if (box.value && boxes[i + 1]) boxes[i + 1].focus();
    });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !box.value && boxes[i - 1]) boxes[i - 1].focus();
    });
    box.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
      if (!text) return;
      e.preventDefault();
      text.split('').forEach(function (d, k) { if (boxes[k]) boxes[k].value = d; });
      var last = Math.min(text.length, boxes.length) - 1;
      if (boxes[last]) boxes[last].focus();
    });
  });

  // Switch links (data-go="signup" etc.)
  panel.querySelectorAll('[data-go]').forEach(function (b) {
    b.addEventListener('click', function () { show(b.dataset.go); });
  });

  // Reset to sign in whenever the panel is closed.
  panel.querySelectorAll('[data-close]').forEach(function (b) {
    b.addEventListener('click', function () { setTimeout(function () { show('signin'); }, 300); });
  });
})();