/* SOWI Home Care, front-end behaviour. */
(() => {
  'use strict';

  const ctx = window.SOWI || {};
  const BASE = (ctx.base || '').replace(/\/$/, '');
  const API = ctx.api || BASE + '/api/v1';
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const money = (cents) => '$' + (Number(cents || 0) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const moneyShort = (cents) => { const d = Number(cents || 0) / 100; return '$' + d.toLocaleString('en-US', { maximumFractionDigits: d % 1 ? 2 : 0 }); };

  async function api(path, { method = 'GET', body } = {}) {
    const res = await fetch(API + path, {
      method,
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    let data = {};
    try { data = await res.json(); } catch (e) { data = {}; }
    if (!res.ok) {
      const err = new Error((data.errors && data.errors.error_text) || 'Something went wrong. Please try again.');
      err.fields = data.fields || {};
      err.status = res.status;
      throw err;
    }
    return data.data || data;
  }

  function toast(message, type = '') {
    let region = $('[data-toast-region]');
    if (!region) {
      region = document.createElement('div');
      region.className = 'toast-region';
      region.setAttribute('data-toast-region', '');
      region.setAttribute('aria-live', 'polite');
      document.body.appendChild(region);
    }
    const el = document.createElement('div');
    el.className = 'toast' + (type === 'error' ? ' is-error' : '');
    el.textContent = message;
    region.appendChild(el);
    setTimeout(() => el.remove(), 4200);
  }

  function status(el, message, type = '') {
    if (!el) return;
    el.textContent = message || '';
    el.classList.toggle('is-error', type === 'error');
    el.classList.toggle('is-ok', type === 'ok');
  }

  // Mobile menu
  const sheet = $('[data-menu]');
  const openMenu = () => { if (sheet) { sheet.classList.add('is-open'); sheet.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden'; } };
  const closeMenu = () => { if (sheet) { sheet.classList.remove('is-open'); sheet.setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; } };
  $$('[data-menu-open]').forEach((b) => b.addEventListener('click', openMenu));
  $$('[data-menu-close]').forEach((b) => b.addEventListener('click', closeMenu));
  $$('.menu-links a').forEach((a) => a.addEventListener('click', closeMenu));

  // Admin drawer
  $$('[data-admin-burger]').forEach((b) => b.addEventListener('click', () => {
    const side = $('[data-admin-side]');
    if (side) side.classList.toggle('is-open');
  }));

  // Reveal
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
    }, { threshold: 0.12 });
    $$('.reveal').forEach((el) => io.observe(el));
  } else {
    $$('.reveal').forEach((el) => el.classList.add('is-in'));
  }

  // Logout
  $$('[data-logout]').forEach((btn) => btn.addEventListener('click', async () => {
    try { await api('/auth/logout', { method: 'POST' }); } catch (e) {}
    location.href = BASE + '/';
  }));

  // Contact form
  const contact = $('[data-contact-form]');
  if (contact) {
    contact.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = $('button[type="submit"]', contact);
      const st = $('[data-form-status]', contact);
      const body = Object.fromEntries(new FormData(contact).entries());
      btn.disabled = true;
      status(st, 'Sending...');
      try {
        await api('/contact', { method: 'POST', body });
        contact.reset();
        status(st, 'Message sent. We will reply shortly.', 'ok');
      } catch (err) {
        const first = Object.values(err.fields || {})[0];
        status(st, first || err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });
  }

  // Sign in
  const login = $('[data-login-form]');
  if (login) {
    let step = 'email';
    login.addEventListener('submit', async (e) => {
      e.preventDefault();
      const st = $('[data-form-status]', login);
      const btn = $('[data-login-submit]', login);
      const email = $('[name="email"]', login).value.trim();
      const code = $('[name="code"]', login).value.trim();
      btn.disabled = true;
      status(st, '');
      try {
        if (step === 'email') {
          const res = await api('/auth/request-code', { method: 'POST', body: { email } });
          step = 'code';
          $('[data-step-code]', login).hidden = false;
          $('[data-step-email]', login).hidden = true;
          btn.textContent = 'Sign in';
          const hint = $('[data-code-hint]', login);
          if (res.debug_code) {
            hint.textContent = 'Demo code: ' + res.debug_code;
            $('[name="code"]', login).value = res.debug_code;
          } else {
            hint.textContent = 'Sent to ' + email;
          }
          status(st, 'Enter the 6-digit code we emailed you.', 'ok');
        } else {
          await api('/auth/verify', { method: 'POST', body: { email, code } });
          const next = login.getAttribute('data-next') || '/account';
          location.href = BASE + next;
          return;
        }
      } catch (err) {
        const first = Object.values(err.fields || {})[0];
        status(st, first || err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });
  }

  // Profile
  const profile = $('[data-profile-form]');
  if (profile) {
    profile.addEventListener('submit', async (e) => {
      e.preventDefault();
      const st = $('[data-form-status]', profile);
      const body = {
        full_name: $('[name="full_name"]', profile).value.trim(),
        phone: $('[name="phone"]', profile).value.trim(),
        marketing_opt_in: $('[name="marketing_opt_in"]', profile).checked,
      };
      try {
        await api('/account/profile', { method: 'PATCH', body });
        status(st, 'Profile saved.', 'ok');
      } catch (err) {
        status(st, err.message, 'error');
      }
    });
  }

  // ZIP checker (service areas page)
  const zipForm = $('[data-zip-form]');
  if (zipForm) {
    zipForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const zip = $('[name="zip"]', zipForm).value.replace(/\D/g, '').slice(0, 5);
      const out = $('[data-zip-result]', zipForm);
      if (zip.length !== 5) { out.className = 'zip-result is-no'; out.textContent = 'Enter a 5-digit ZIP code.'; return; }
      try {
        const r = await api('/locations/zip/' + zip);
        if (r.found && r.served) {
          out.className = 'zip-result is-ok';
          out.textContent = 'Yes, we serve ' + r.city + ', ' + r.county + ' County.';
        } else if (r.found) {
          out.className = 'zip-result is-no';
          out.textContent = r.city + ' is outside our service area.';
        } else {
          out.className = 'zip-result is-no';
          out.textContent = 'We do not recognise that ZIP code.';
        }
      } catch (err) {
        out.className = 'zip-result is-no';
        out.textContent = 'Could not check that ZIP right now.';
      }
    });
  }

  // Booking
  const bookForm = $('[data-book-form]');
  if (bookForm && window.SOWI_BOOK) {
    const data = window.SOWI_BOOK;
    const summary = $('[data-summary]');
    const errorBox = $('[data-form-error]');
    const serviceSel = $('[data-service]', bookForm);
    const hoursEl = $('[data-hours]', bookForm);
    const visitsEl = $('[data-visits]', bookForm);
    const freqEl = $('[data-frequency]', bookForm);
    const dateEl = $('[data-date]', bookForm);
    const timeEl = $('[data-time]', bookForm);
    const zipEl = $('[data-zip]', bookForm);
    const cityHidden = $('[data-city]', bookForm);
    const countyHidden = $('[data-county]', bookForm);
    const cityDisplay = $('[data-city-display]', bookForm);
    const countyDisplay = $('[data-county-display]', bookForm);
    const zipHint = $('[data-zip-hint]', bookForm);
    const visitsField = $('[data-visits-field]', bookForm);
    let lastQuote = null;
    let timer = null;

    const service = () => data.services.find((s) => s.code === serviceSel.value) || data.services[0];
    const val = (name) => { const el = bookForm.querySelector('[name="' + name + '"]'); return el ? el.value.trim() : ''; };

    const minDate = new Date();
    minDate.setHours(minDate.getHours() + (data.leadHours || 24));
    if (dateEl) { dateEl.min = minDate.toISOString().slice(0, 10); if (!dateEl.value) dateEl.value = minDate.toISOString().slice(0, 10); }

    function syncService() {
      const s = service();
      if (!s) return;
      if (hoursEl) {
        hoursEl.min = s.min_hours;
        hoursEl.max = s.max_hours;
        let h = parseFloat(hoursEl.value) || s.min_hours;
        if (h < s.min_hours) h = s.min_hours;
        if (h > s.max_hours) h = s.max_hours;
        hoursEl.value = h;
      }
      const isHourly = s.unit === 'hour';
      if (hoursEl) hoursEl.closest('.field').style.display = isHourly ? '' : 'none';
      if (visitsField) visitsField.style.display = isHourly ? '' : 'none';
    }

    function collect() {
      const days = $$('[data-days] input:checked', bookForm).map((i) => i.value).join(',');
      return {
        service_code: val('service_code'),
        frequency: val('frequency'),
        hours_per_visit: parseFloat(val('hours_per_visit')) || 1,
        visits_per_week: parseInt(val('visits_per_week'), 10) || 1,
        start_date: val('start_date'),
        start_time: val('start_time') || '09:00',
        days_of_week: days,
        county: countyHidden ? countyHidden.value : 'Alameda',
        address_line1: val('address_line1'),
        address_line2: val('address_line2'),
        zip: val('zip'),
        care_notes: val('care_notes'),
        contact: { name: val('contact[name]'), email: val('contact[email]'), phone: val('contact[phone]') },
        recipient: {
          full_name: val('recipient[full_name]'),
          relationship: val('recipient[relationship]'),
          dob: val('recipient[dob]'),
          phone: val('recipient[phone]'),
          mobility_notes: val('recipient[mobility_notes]'),
          conditions_summary: val('recipient[conditions_summary]'),
          physician_name: val('recipient[physician_name]'),
          physician_phone: val('recipient[physician_phone]'),
        },
        options: $$('[data-option]:checked', bookForm).map((i) => i.value),
        source: 'web',
      };
    }

    function renderQuote(q) {
      lastQuote = q;
      if (!summary) return;
      const lines = (q.line_items || []).map((l) => '<div class="ps-line"><span>' + esc(l.label) + '</span><span>' + money(l.amount_cents) + '</span></div>').join('');
      const taxLabel = q.tax_cents > 0 ? 'Sales tax (' + (q.tax_rate_bps / 100).toFixed(2) + '%)' : 'Sales tax (services exempt)';
      const dueLabel = q.requires_assessment ? 'Assessment' : (q.deposit_percent < 100 ? 'Deposit due today' : 'Due today');
      const button = q.requires_assessment ? 'Request assessment' : 'Continue to payment';
      summary.innerHTML =
        '<span class="eyebrow">Your estimate</span>' +
        '<h3 style="margin:8px 0 4px">' + esc(q.service.name) + '</h3>' +
        '<p class="muted small" style="margin-bottom:16px">' + esc(q.frequency_label) + ' · ' + q.hours_per_visit + ' h per visit · ' + q.visits_per_week + ' visits a week</p>' +
        '<div class="price-summary">' + lines +
        '<div class="ps-line ps-sub"><span>Subtotal</span><span>' + money(q.subtotal_cents) + '</span></div>' +
        '<div class="ps-line"><span>' + taxLabel + '</span><span>' + money(q.tax_cents) + '</span></div>' +
        '<div class="ps-line ps-total"><span>Total</span><span>' + money(q.total_cents) + '</span></div>' +
        (q.due_now_cents > 0 ? '<div class="ps-line ps-due"><span>' + dueLabel + '</span><span>' + money(q.due_now_cents) + '</span></div>' : '') +
        '</div>' +
        (q.frequency !== 'one_time' && q.weekly_cents ? '<p class="muted small" style="margin-top:10px">About ' + money(q.weekly_cents) + ' a week</p>' : '') +
        '<button class="btn btn-block" type="button" data-book-submit style="margin-top:16px">' + button + '</button>' +
        '<p class="form-status" data-book-status aria-live="polite"></p>';
    }

    async function quote() {
      if (summary && !lastQuote) summary.innerHTML = '<div class="summary-loading">Building your estimate…</div>';
      try {
        const r = await api('/quote', { method: 'POST', body: collect() });
        renderQuote(r.quote);
        if (errorBox) errorBox.hidden = true;
      } catch (err) {
        if (summary) summary.innerHTML = '<div class="summary-loading">' + esc(err.message) + '</div>';
      }
    }

    function schedule() {
      clearTimeout(timer);
      timer = setTimeout(quote, 380);
    }

    async function lookupZip() {
      const zip = (zipEl.value || '').replace(/\D/g, '').slice(0, 5);
      if (zip.length !== 5) { if (zipHint) zipHint.textContent = ''; return; }
      try {
        const r = await api('/locations/zip/' + zip);
        if (r.found && r.served) {
          if (cityHidden) cityHidden.value = r.city;
          if (countyHidden) countyHidden.value = r.county;
          if (cityDisplay) cityDisplay.value = r.city;
          if (countyDisplay) countyDisplay.value = r.county + ' County';
          if (zipHint) { zipHint.textContent = 'Served'; zipHint.style.color = 'var(--green)'; }
          schedule();
        } else if (r.found) {
          if (zipHint) { zipHint.textContent = 'Outside our service area'; zipHint.style.color = 'var(--crimson)'; }
        } else {
          if (zipHint) { zipHint.textContent = 'ZIP not recognised'; zipHint.style.color = 'var(--crimson)'; }
        }
      } catch (e) {
        if (zipHint) zipHint.textContent = '';
      }
    }

    async function submitBooking() {
      const st = $('[data-book-status]');
      const btn = $('[data-book-submit]');
      if (btn) btn.disabled = true;
      status(st, 'Creating your care request…');
      try {
        const body = collect();
        const res = await api('/bookings', { method: 'POST', body });
        if (res.payment && res.payment.mode === 'none') {
          location.href = BASE + '/booking/' + res.booking.ref + '?requested=1';
        } else if (res.payment && res.payment.mode === 'stripe' && res.payment.url) {
          location.href = res.payment.url;
        } else if (res.invoice && res.invoice.ref) {
          location.href = BASE + '/pay/' + res.invoice.ref;
        } else {
          location.href = BASE + '/booking/' + res.booking.ref;
        }
      } catch (err) {
        const first = Object.values(err.fields || {})[0];
        status(st, first || err.message, 'error');
        if (errorBox) { errorBox.hidden = false; errorBox.textContent = first || err.message; errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        if (btn) btn.disabled = false;
      }
    }

    serviceSel.addEventListener('change', () => { syncService(); schedule(); });
    [freqEl, hoursEl, visitsEl, dateEl, timeEl].forEach((el) => { if (el) el.addEventListener('change', schedule); });
    $$('[data-days] input', bookForm).forEach((i) => i.addEventListener('change', schedule));
    $$('[data-option]', bookForm).forEach((i) => i.addEventListener('change', schedule));
    if (zipEl) {
      zipEl.addEventListener('input', () => { if (zipEl.value.replace(/\D/g, '').length === 5) lookupZip(); });
    }
    bookForm.addEventListener('submit', (e) => { e.preventDefault(); submitBooking(); });
    if (summary) {
      summary.addEventListener('click', (e) => {
        if (e.target.closest('[data-book-submit]')) { e.preventDefault(); submitBooking(); }
      });
    }

    syncService();
    if (zipEl && zipEl.value) lookupZip();
    schedule();
  }

  // Payment page
  if (window.SOWI_PAY) {
    const pay = window.SOWI_PAY;
    const demo = $('[data-demo-form]');
    if (demo) {
      demo.addEventListener('submit', async (e) => {
        e.preventDefault();
        const st = $('[data-form-status]', demo);
        const btn = $('button[type="submit"]', demo);
        btn.disabled = true;
        status(st, 'Processing payment...');
        try {
          await api('/payments/demo', { method: 'POST', body: { invoice_ref: pay.invoiceRef } });
          location.href = BASE + '/booking/' + pay.bookingRef + '?paid=1';
        } catch (err) {
          status(st, err.message, 'error');
          btn.disabled = false;
        }
      });
    }
    const stripeBtn = $('[data-stripe-pay]');
    if (stripeBtn) {
      stripeBtn.addEventListener('click', async () => {
        const st = $('[data-form-status]', stripeBtn.parentElement);
        stripeBtn.disabled = true;
        status(st, 'Opening secure checkout...');
        try {
          const res = await api('/payments/begin', { method: 'POST', body: { invoice_ref: pay.invoiceRef } });
          if (res.mode === 'stripe' && res.url) { location.href = res.url; return; }
          if (res.mode === 'demo') { location.reload(); return; }
          throw new Error(res.error || 'Card payments are not available.');
        } catch (err) {
          status(st, err.message, 'error');
          stripeBtn.disabled = false;
        }
      });
    }
  }

  // Cancel booking
  $$('[data-cancel-booking]').forEach((btn) => btn.addEventListener('click', async () => {
    const ref = btn.getAttribute('data-cancel-booking');
    if (!window.confirm('Cancel this booking?')) return;
    btn.disabled = true;
    try {
      await api('/bookings/' + ref + '/cancel', { method: 'POST', body: { reason: 'Cancelled by client' } });
      location.reload();
    } catch (err) {
      toast(err.message, 'error');
      btn.disabled = false;
    }
  }));
})();
