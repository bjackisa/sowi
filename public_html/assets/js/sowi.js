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
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Sowi-Client': 'web' },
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

  // Header state and directed scroll
  const head = $('[data-head]');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const parallaxItems = $$('[data-parallax] img');
  function onScroll() {
    if (head) head.classList.toggle('is-scrolled', window.scrollY > 12);
    if (!reduceMotion && parallaxItems.length) {
      parallaxItems.forEach((img) => {
        const rect = img.parentElement.getBoundingClientRect();
        const shift = Math.max(-22, Math.min(22, (rect.top + rect.height / 2 - window.innerHeight / 2) * -0.045));
        img.style.transform = 'translateY(' + shift + 'px) scale(1.03)';
      });
    }
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // Service category filter
  const chips = $$('.cat-chips .chip');
  const serviceCards = $$('.svc-card-visual[data-cat]');
  if (chips.length && serviceCards.length) {
    chips.forEach((chip) => chip.addEventListener('click', (e) => {
      const href = chip.getAttribute('href') || '';
      if (!href.startsWith('#')) return;
      e.preventDefault();
      chips.forEach((c) => c.classList.remove('is-on'));
      chip.classList.add('is-on');
      const cat = href.slice(1);
      serviceCards.forEach((card) => {
        const show = cat === 'all' || card.dataset.cat === cat;
        card.hidden = !show;
        if (show) card.classList.add('is-in');
      });
      const grid = $('.svc-grid-visual');
      if (grid) grid.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }));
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

  // Sign in: email or WhatsApp
  const login = $('[data-login-form]');
  if (login) {
    let step = 'identifier';
    let mode = 'email';
    let identifier = '';
    const tabs = $$('[data-auth-tab]', login.closest('.auth-card') || document);
    const idField = $('[data-step-identifier]', login);
    const nameField = $('[data-step-name]', login);
    const codeField = $('[data-step-code]', login);
    const input = $('[name="identifier"]', login);
    const channel = $('[name="channel"]', login);
    const submit = $('[data-login-submit]', login);
    const back = $('[data-auth-back]', login);
    const st = $('[data-form-status]', login);

    function setMode(next) {
      mode = next;
      channel.value = next;
      tabs.forEach((t) => t.classList.toggle('is-on', t.dataset.authTab === next));
      const label = $('[data-identifier-label]', login);
      if (next === 'whatsapp') {
        label.textContent = 'WhatsApp number';
        input.type = 'tel';
        input.inputMode = 'tel';
        input.autocomplete = 'tel';
        input.placeholder = '+1 510 555 0134 or +256 742 459 007';
        submit.innerHTML = '<i class="ph ph-whatsapp-logo" aria-hidden="true"></i> Send code on WhatsApp';
      } else {
        label.textContent = 'Email address';
        input.type = 'email';
        input.inputMode = 'email';
        input.autocomplete = 'email';
        input.placeholder = 'you@example.com';
        submit.innerHTML = '<i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Email me a code';
      }
      status(st, '');
    }

    tabs.forEach((t) => t.addEventListener('click', () => {
      if (step !== 'identifier') return;
      setMode(t.dataset.authTab || 'email');
      input.focus();
    }));

    back.addEventListener('click', () => {
      step = 'identifier';
      idField.hidden = false;
      nameField.hidden = true;
      codeField.hidden = true;
      back.hidden = true;
      submit.disabled = false;
      submit.innerHTML = mode === 'whatsapp' ? '<i class="ph ph-whatsapp-logo" aria-hidden="true"></i> Send code on WhatsApp' : '<i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Email me a code';
      status(st, '');
      input.focus();
    });

    login.addEventListener('submit', async (e) => {
      e.preventDefault();
      submit.disabled = true;
      status(st, '');
      try {
        if (step === 'identifier') {
          identifier = input.value.trim();
          const res = await api('/auth/request-code', { method: 'POST', body: { identifier, channel: mode } });
          identifier = res.identifier || identifier;
          step = 'code';
          idField.hidden = true;
          codeField.hidden = false;
          back.hidden = false;
          nameField.hidden = !(res.is_new && res.channel === 'whatsapp');
          $('[name="full_name"]', login).required = !nameField.hidden;
          submit.innerHTML = 'Sign in';
          const hint = $('[data-code-hint]', login);
          if (res.debug_code) {
            hint.textContent = 'Demo code: ' + res.debug_code;
            $('[name="code"]', login).value = res.debug_code;
          } else if (res.fallback_email) {
            hint.textContent = 'Sent to ' + identifier + '. Also emailed ' + res.fallback_email + '.';
          } else if (res.queued) {
            hint.textContent = 'Queued to ' + identifier + '. It can take a minute.';
          } else {
            hint.textContent = 'Sent to ' + identifier + '.';
          }
          status(st, res.channel === 'whatsapp' ? 'Enter the code from WhatsApp.' : 'Enter the code from your email.', 'ok');
          $('[name="code"]', login).focus();
        } else {
          const body = { identifier, code: $('[name="code"]', login).value.trim(), full_name: $('[name="full_name"]', login).value.trim() };
          await api('/auth/verify', { method: 'POST', body });
          location.href = BASE + (login.getAttribute('data-next') || '/account');
          return;
        }
      } catch (err) {
        const first = Object.values(err.fields || {})[0];
        status(st, first || err.message, 'error');
      } finally {
        submit.disabled = false;
      }
    });

    setMode('email');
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

  // Service-area map (Leaflet + OpenStreetMap, no API key)
  const mapEl = $('[data-map]');
  let serviceMap = null;
  let zipMarker = null;
  if (mapEl && window.L && window.SOWI_MAP) {
    const points = (window.SOWI_MAP.points || []).filter((p) => Number.isFinite(Number(p.lat)) && Number.isFinite(Number(p.lng)));
    serviceMap = window.L.map(mapEl, { scrollWheelZoom: false, zoomControl: true, preferCanvas: true, zoomSnap: 0.5 }).setView([37.82, -122.2], 9);
    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap',
    }).addTo(serviceMap);
    const bounds = [];
    points.forEach((p) => {
      const marker = window.L.circleMarker([Number(p.lat), Number(p.lng)], {
        radius: 7,
        color: '#b20000',
        weight: 2,
        fillColor: '#b20000',
        fillOpacity: 0.72,
      }).addTo(serviceMap);
      marker.bindTooltip(esc(p.city), { direction: 'top', offset: [0, -8] });
      marker.bindPopup('<b>' + esc(p.city) + '</b><br>' + esc(p.county) + ' County');
      marker.on('click', () => {
        const form = $('[data-zip-form]');
        const input = form ? $('[name="zip"]', form) : null;
        if (input) { input.value = p.zip; if (form.requestSubmit) form.requestSubmit(); }
      });
      bounds.push([Number(p.lat), Number(p.lng)]);
    });
    serviceMap.fitBounds([[37.40, -122.50], [38.10, -121.55]], { padding: [12, 12] });
    serviceMap.setZoom(Math.min(serviceMap.getZoom() + 0.5, 10));
    setTimeout(() => serviceMap.invalidateSize(), 320);
    window.SOWI_MAP.focus = (zip, r) => {
      const lat = Number(r.lat);
      const lng = Number(r.lng);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
      if (zipMarker) serviceMap.removeLayer(zipMarker);
      zipMarker = window.L.circleMarker([lat, lng], {
        radius: 9,
        color: r.served ? '#b20000' : '#5f6470',
        weight: 3,
        fillColor: r.served ? '#b20000' : '#5f6470',
        fillOpacity: 0.32,
      }).addTo(serviceMap).bindPopup('<b>' + esc(r.city || zip) + '</b><br>' + esc(r.served ? 'Served' : 'Outside service area')).openPopup();
      serviceMap.setView([lat, lng], r.served ? 12 : 10, { animate: true });
      const label = $('[data-map-label]');
      if (label) label.textContent = r.city ? r.city + ', ' + r.county + ' County' : zip;
    };
  }

  // ZIP checker (home and service areas)
  const zipForm = $('[data-zip-form]');
  if (zipForm) {
    const zipInput = $('[name="zip"]', zipForm);
    let zipTimer = null;
    const checkZip = async () => {
      const zip = zipInput.value.replace(/\D/g, '').slice(0, 5);
      const out = $('[data-zip-result]', zipForm);
      if (zip.length !== 5) { out.className = 'zip-result is-no'; out.textContent = 'Enter a 5-digit ZIP code.'; return; }
      try {
        const r = await api('/locations/zip/' + zip);
        if (window.SOWI_MAP && window.SOWI_MAP.focus) window.SOWI_MAP.focus(zip, r);
        if (r.found && r.served) {
          const area = { zip, city: r.city, county: r.county, state: r.state || 'CA', served: true };
          try { localStorage.setItem('sowi.area', JSON.stringify(area)); } catch (err) {}
          out.className = 'zip-result is-ok';
          out.innerHTML = '<div class="zip-card glass"><span class="zip-ok"><i class="ph-fill ph-check-circle" aria-hidden="true"></i> Served</span><div><b>' + esc(r.city) + '</b><span>' + esc(r.county) + ' County, CA</span></div><a class="btn btn-sm" href="' + BASE + '/book?zip=' + zip + '&start=care">Choose care <i class="ph ph-arrow-right" aria-hidden="true"></i></a></div>';
        } else if (r.found) {
          out.className = 'zip-result is-no';
          out.innerHTML = '<div class="zip-card"><div><b>' + esc(r.city) + ' is outside our area</b><span>We serve Alameda and Contra Costa counties.</span></div><a class="btn btn-sm btn-outline" href="' + BASE + '/contact">Talk to us</a></div>';
        } else {
          out.className = 'zip-result is-no';
          out.textContent = 'We do not recognise that ZIP code.';
        }
      } catch (err) {
        out.className = 'zip-result is-no';
        out.textContent = err.message || 'Could not check that ZIP right now.';
      }
    };
    zipForm.addEventListener('submit', (e) => { e.preventDefault(); checkZip(); });
    if (zipInput) {
      zipInput.addEventListener('input', () => {
        clearTimeout(zipTimer);
        if (zipInput.value.replace(/\D/g, '').length === 5) zipTimer = setTimeout(checkZip, 420);
      });
    }
  }

  // Booking: five-step wizard with ZIP verification first
  const bookForm = $('[data-book-form]');
  if (bookForm && window.SOWI_BOOK) {
    const data = window.SOWI_BOOK;
    const booking = bookForm.closest('[data-booking]') || document;
    const summary = $('[data-summary]', booking);
    const errorBox = $('[data-form-error]', bookForm);
    const serviceSel = $('[data-service]', bookForm);
    const hoursEl = $('[data-hours]', bookForm);
    const visitsEl = $('[data-visits]', bookForm);
    const freqEl = $('[data-frequency]', bookForm);
    const dateEl = $('[data-date]', bookForm);
    const timeEl = $('[data-time]', bookForm);
    const zipInput = $('[data-zip-input]', bookForm);
    const zipHidden = $('[data-zip]', bookForm);
    const cityHidden = $('[data-city]', bookForm);
    const countyHidden = $('[data-county]', bookForm);
    const cityDisplay = $('[data-city-display]', bookForm);
    const countyDisplay = $('[data-county-display]', bookForm);
    const areaResult = $('[data-area-result]', bookForm);
    const areaNo = $('[data-area-no]', bookForm);
    const areaCity = $('[data-area-city]', bookForm);
    const areaCounty = $('[data-area-county]', bookForm);
    const areaSummary = $('[data-area-summary]', bookForm);
    const nameField = $('[data-recipient-name]', bookForm);
    const relationshipOther = $('[data-relationship-other]', bookForm);
    const relationshipHidden = $('[data-relationship]', bookForm);
    const servicePreview = $('[data-service-preview]', bookForm);
    const review = $('[data-review]', bookForm);
    const visitsField = $('[data-visits-field]', bookForm);
    const steps = $$('[data-step-label]', booking);
    const stepFields = $$('[data-step]', bookForm);
    const recipientLabels = { self: 'Self', parent: 'Parent', spouse: 'Spouse or partner', relative: 'Relative', friend: 'Friend', other: 'Other' };
    let area = data.area && data.area.served ? data.area : null;
    let lastQuote = null;
    let currentStep = 1;
    let timer = null;

    const val = (name) => { const el = bookForm.querySelector('[name="' + name + '"]'); return el ? String(el.value || '').trim() : ''; };
    const setVal = (name, value) => { const el = bookForm.querySelector('[name="' + name + '"]'); if (el) el.value = value; };
    const service = () => data.services.find((s) => s.code === serviceSel.value) || null;
    const selectedFor = () => (bookForm.querySelector('input[name="recipient_for"]:checked') || {}).value || 'self';
    const contactName = () => val('contact[name]') || (window.SOWI && window.SOWI.user ? window.SOWI.user.full_name : '') || '';

    const minDate = new Date();
    minDate.setHours(minDate.getHours() + (data.leadHours || 24));
    if (dateEl) {
      dateEl.min = minDate.toISOString().slice(0, 10);
      if (!dateEl.value) dateEl.value = minDate.toISOString().slice(0, 10);
    }

    function showStep(n) {
      currentStep = Math.max(1, Math.min(stepFields.length, n));
      stepFields.forEach((f) => { f.hidden = Number(f.dataset.step) !== currentStep; });
      steps.forEach((s) => {
        const num = Number(s.dataset.stepLabel);
        s.classList.toggle('is-current', num === currentStep);
        s.classList.toggle('is-done', num < currentStep);
      });
      if (currentStep === 2) { syncService(); syncRecipient(); renderServicePreview(); }
      if (currentStep === 3) quote();
      if (currentStep === 5) { renderReview(); quote(); }
      const top = bookForm.getBoundingClientRect().top + window.scrollY - 104;
      window.scrollTo({ top, behavior: 'smooth' });
    }

    function setArea(next, opts = {}) {
      area = next;
      if (zipHidden) zipHidden.value = next.zip;
      if (cityHidden) cityHidden.value = next.city;
      if (countyHidden) countyHidden.value = next.county;
      if (zipInput) zipInput.value = next.zip;
      if (cityDisplay) cityDisplay.value = next.city;
      if (countyDisplay) countyDisplay.value = next.county + ' County';
      if (areaCity) areaCity.textContent = next.city;
      if (areaCounty) areaCounty.textContent = next.county + ' County';
      if (areaSummary) areaSummary.textContent = next.city + ', ' + next.county + ' County, CA ' + next.zip;
      if (areaResult) areaResult.hidden = false;
      if (areaNo) areaNo.hidden = true;
      const nextBtn = $('[data-step="1"] [data-next]', bookForm);
      if (nextBtn) nextBtn.disabled = false;
      try { localStorage.setItem('sowi.area', JSON.stringify(next)); } catch (e) {}
      quote();
      if (opts.goCare) showStep(2);
    }

    function clearArea() {
      area = null;
      [zipHidden, cityHidden, countyHidden, zipInput, cityDisplay, countyDisplay].forEach((el) => { if (el) el.value = ''; });
      if (areaResult) areaResult.hidden = true;
      if (areaNo) areaNo.hidden = true;
      const nextBtn = $('[data-step="1"] [data-next]', bookForm);
      if (nextBtn) nextBtn.disabled = true;
      try { localStorage.removeItem('sowi.area'); } catch (e) {}
      showStep(1);
      quote();
      if (zipInput) zipInput.focus();
    }

    async function checkZip() {
      const zip = String(zipInput ? zipInput.value : '').replace(/\D/g, '').slice(0, 5);
      if (zip.length !== 5) {
        if (areaNo) { areaNo.hidden = false; areaNo.querySelector('b').textContent = 'Enter a 5-digit ZIP'; areaNo.querySelector('span').textContent = 'Try a ZIP such as 94608.'; }
        if (areaResult) areaResult.hidden = true;
        return;
      }
      const btn = $('[data-zip-check]', bookForm);
      if (btn) btn.disabled = true;
      try {
        const r = await api('/locations/zip/' + zip);
        if (r.found && r.served) {
          setArea({ zip, city: r.city, county: r.county, state: r.state || 'CA', served: true });
          toast('We serve ' + r.city + ', ' + r.county + ' County.', 'ok');
        } else {
          if (areaResult) areaResult.hidden = true;
          if (areaNo) {
            areaNo.hidden = false;
            areaNo.querySelector('b').textContent = r.found ? r.city + ' is outside our area' : 'ZIP not recognised';
            areaNo.querySelector('span').textContent = r.found ? 'We serve Alameda and Contra Costa counties.' : 'Check the ZIP and try again.';
          }
          const nextBtn = $('[data-step="1"] [data-next]', bookForm);
          if (nextBtn) nextBtn.disabled = true;
        }
      } catch (err) {
        toast('Could not check that ZIP right now.', 'error');
      } finally {
        if (btn) btn.disabled = false;
      }
    }

    function syncService() {
      const s = service();
      if (!s) { if (servicePreview) servicePreview.innerHTML = ''; return; }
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

    function renderServicePreview() {
      const s = service();
      if (!s || !servicePreview) return;
      const price = s.unit === 'hour' ? moneyShort(s.rate_cents) + ' / hour' : (s.rate_cents ? moneyShort(s.rate_cents) + ' / visit' : 'Complimentary');
      servicePreview.innerHTML = '<img src="' + esc(s.image) + '" alt="" loading="lazy"><div><span class="t-label">Selected care</span><b>' + esc(s.name) + '</b><small>' + esc(s.tagline) + '</small></div><span class="svc-price">' + esc(price) + '</span>';
    }

    function syncRecipient() {
      const forVal = selectedFor();
      if (nameField) nameField.hidden = forVal === 'self';
      if (relationshipOther) relationshipOther.hidden = forVal !== 'other';
      if (relationshipHidden) {
        relationshipHidden.value = forVal === 'other'
          ? (relationshipOther && relationshipOther.value.trim() ? relationshipOther.value.trim() : 'Other')
          : (recipientLabels[forVal] || 'Self');
      }
    }

    function collect() {
      const days = $$('[data-days] input:checked', bookForm).map((i) => i.value).join(',');
      const forVal = selectedFor();
      const recipientName = forVal === 'self' ? contactName() : val('recipient[full_name]');
      const relationship = forVal === 'other'
        ? (val('recipient[relationship_other]') || 'Other')
        : (recipientLabels[forVal] || 'Self');
      return {
        service_code: val('service_code'),
        frequency: val('frequency'),
        hours_per_visit: parseFloat(val('hours_per_visit')) || 1,
        visits_per_week: parseInt(val('visits_per_week'), 10) || 1,
        start_date: val('start_date'),
        start_time: val('start_time') || '09:00',
        days_of_week: days,
        county: area ? area.county : 'Alameda',
        city: area ? area.city : '',
        state: 'CA',
        address_line1: val('address_line1'),
        address_line2: val('address_line2'),
        zip: area ? area.zip : val('zip'),
        access_notes: val('access_notes'),
        care_notes: val('care_notes'),
        contact: { name: val('contact[name]'), email: val('contact[email]'), phone: val('contact[phone]') },
        recipient: {
          full_name: recipientName,
          relationship,
          dob: val('recipient[dob]'),
          phone: val('recipient[phone]'),
          mobility_notes: val('recipient[mobility_notes]'),
          conditions_summary: val('recipient[conditions_summary]'),
        },
        options: $$('[data-option]:checked', bookForm).map((i) => i.value),
        source: 'web',
      };
    }

    function renderQuote(q) {
      lastQuote = q;
      if (!summary) return;
      const lines = (q.line_items || []).map((l) => '<div class="ps-line"><span>' + esc(l.label) + '</span><span>' + money(l.amount_cents) + '</span></div>').join('');
      const taxLabel = q.tax_cents > 0 ? 'Sales tax (' + (q.tax_rate_bps / 100).toFixed(2) + '%)' : 'Sales tax <span class="ps-note">services exempt</span>';
      const dueLabel = q.requires_assessment ? 'Assessment' : (q.deposit_percent < 100 ? 'Deposit due today' : 'Due today');
      const button = currentStep === 5 ? '<i class="ph ph-calendar-check" aria-hidden="true"></i> Confirm booking' : 'Continue <i class="ph ph-arrow-right" aria-hidden="true"></i>';
      summary.innerHTML =
        '<span class="eyebrow">Your estimate</span>' +
        '<h3>' + esc(q.service.name) + '</h3>' +
        '<p class="muted small">' + esc(q.frequency_label) + ' · ' + q.hours_per_visit + ' h per visit · ' + q.visits_per_week + ' visits a week</p>' +
        '<div class="price-summary">' + lines +
        '<div class="ps-line ps-sub"><span>Subtotal</span><span>' + money(q.subtotal_cents) + '</span></div>' +
        '<div class="ps-line"><span>' + taxLabel + '</span><span>' + money(q.tax_cents) + '</span></div>' +
        '<div class="ps-line ps-total"><span>Total</span><span>' + money(q.total_cents) + '</span></div>' +
        (q.due_now_cents > 0 ? '<div class="ps-line ps-due"><span>' + dueLabel + '</span><span>' + money(q.due_now_cents) + '</span></div>' : '') +
        '</div>' +
        (q.frequency !== 'one_time' && q.weekly_cents ? '<p class="muted small">About ' + money(q.weekly_cents) + ' a week</p>' : '') +
        '<button class="btn btn-block" type="button" data-summary-next>' + button + '</button>' +
        '<p class="form-status" data-book-status aria-live="polite"></p>';
    }

    async function quote() {
      if (!service()) {
        if (summary) summary.innerHTML = '<div class="summary-loading">Choose care to see your estimate.</div>';
        return;
      }
      if (!area) {
        if (summary) summary.innerHTML = '<div class="summary-loading">Check your ZIP to see your estimate.</div>';
        return;
      }
      try {
        const body = collect();
        const r = await api('/quote', { method: 'POST', body });
        renderQuote(r.quote);
        if (errorBox) errorBox.hidden = true;
      } catch (err) {
        if (summary && !lastQuote) summary.innerHTML = '<div class="summary-loading">' + esc(err.message) + '</div>';
      }
    }

    function scheduleQuote() {
      clearTimeout(timer);
      timer = setTimeout(quote, 320);
    }

    function renderReview() {
      if (!review) return;
      const q = lastQuote;
      const s = service();
      const forVal = selectedFor();
      const recipientName = forVal === 'self' ? contactName() : val('recipient[full_name]');
      const rows = [
        ['Care', s ? s.name : ''],
        ['For', recipientName + (forVal === 'self' ? ' (self)' : '')],
        ['Schedule', (q ? q.frequency_label : val('frequency')) + ' · ' + (q ? q.hours_per_visit : val('hours_per_visit')) + ' h · ' + (q ? q.visits_per_week : val('visits_per_week')) + ' visits a week'],
        ['Starts', val('start_date') + ' at ' + val('start_time')],
        ['Address', val('address_line1') + (val('address_line2') ? ', ' + val('address_line2') : '') + ', ' + (area ? area.city + ', CA ' + area.zip : '')],
        ['Contact', val('contact[name]') + ' · ' + val('contact[email]') + ' · ' + val('contact[phone]')],
      ];
      review.innerHTML = rows.map(([k, v]) => '<div class="review-row"><span>' + esc(k) + '</span><b>' + esc(v) + '</b></div>').join('') +
        (q ? '<div class="review-total"><span>Estimated total</span><b>' + money(q.total_cents) + '</b></div>' : '');
    }

    function validateStep(n) {
      if (n === 1) {
        if (!area || !area.served) { toast('Check a served ZIP first.', 'error'); if (zipInput) zipInput.focus(); return false; }
      }
      if (n === 2) {
        if (!serviceSel.value) { toast('Choose a care service.', 'error'); serviceSel.focus(); return false; }
        if (selectedFor() !== 'self' && !val('recipient[full_name]')) { toast('Add the care recipient name.', 'error'); $('[name="recipient[full_name]"]', bookForm).focus(); return false; }
        if (selectedFor() === 'other' && !val('recipient[relationship_other]')) { toast('Add the relationship.', 'error'); $('[name="recipient[relationship_other]"]', bookForm).focus(); return false; }
      }
      if (n === 3) {
        if (!val('start_date')) { toast('Choose a start date.', 'error'); dateEl.focus(); return false; }
        if (new Date(val('start_date') + 'T00:00:00') < new Date(dateEl.min + 'T00:00:00')) { toast('Choose a later start date.', 'error'); dateEl.focus(); return false; }
        if (!$$('[data-days] input:checked', bookForm).length) { toast('Choose at least one day of care.', 'error'); return false; }
        const s = service();
        const h = parseFloat(val('hours_per_visit'));
        if (s && (h < s.min_hours || h > s.max_hours)) { toast('Hours must be between ' + s.min_hours + ' and ' + s.max_hours + '.', 'error'); hoursEl.focus(); return false; }
      }
      if (n === 4) {
        if (!val('address_line1')) { toast('Add the street address.', 'error'); $('[name="address_line1"]', bookForm).focus(); return false; }
        if (!val('contact[name]')) { toast('Add your name.', 'error'); $('[name="contact[name]"]', bookForm).focus(); return false; }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val('contact[email]'))) { toast('Add a valid email address.', 'error'); $('[name="contact[email]"]', bookForm).focus(); return false; }
        const digits = val('contact[phone]').replace(/\D/g, '');
        if (digits.length < 8 || digits.length > 15) { toast('Add a valid phone number with the country code, e.g. +256 742 459 007.', 'error'); $('[name="contact[phone]"]', bookForm).focus(); return false; }
      }
      return true;
    }

    function next() {
      if (validateStep(currentStep)) showStep(currentStep + 1);
    }

    async function submitBooking() {
      if (!validateStep(5)) return;
      const btn = $('[data-book-submit]', bookForm);
      const st = $('[data-book-status]', summary || bookForm);
      if (btn) btn.disabled = true;
      status(st, 'Creating your care request...');
      try {
        const res = await api('/bookings', { method: 'POST', body: collect() });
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
        toast(first || err.message, 'error');
        if (errorBox) { errorBox.hidden = false; errorBox.textContent = first || err.message; }
        if (btn) btn.disabled = false;
      }
    }

    serviceSel.addEventListener('change', () => { syncService(); renderServicePreview(); scheduleQuote(); });
    [freqEl, hoursEl, visitsEl, dateEl, timeEl].forEach((el) => { if (el) el.addEventListener('change', scheduleQuote); });
    $$('[data-days] input', bookForm).forEach((i) => i.addEventListener('change', scheduleQuote));
    $$('[data-option]', bookForm).forEach((i) => i.addEventListener('change', scheduleQuote));
    $$('input[name="recipient_for"]', bookForm).forEach((i) => i.addEventListener('change', syncRecipient));
    if (relationshipOther) relationshipOther.addEventListener('input', syncRecipient);
    $$('[data-next]', bookForm).forEach((b) => b.addEventListener('click', next));
    $$('[data-prev]', bookForm).forEach((b) => b.addEventListener('click', () => showStep(currentStep - 1)));
    const zipBtn = $('[data-zip-check]', bookForm);
    if (zipBtn) zipBtn.addEventListener('click', checkZip);
    if (zipInput) {
      zipInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); checkZip(); } });
      zipInput.addEventListener('input', () => { if (zipInput.value.replace(/\D/g, '').length === 5) { clearTimeout(timer); timer = setTimeout(checkZip, 420); } });
    }
    const areaChange = $('[data-area-change]', bookForm);
    if (areaChange) areaChange.addEventListener('click', clearArea);
    bookForm.addEventListener('submit', (e) => { e.preventDefault(); submitBooking(); });
    if (summary) summary.addEventListener('click', (e) => {
      if (e.target.closest('[data-summary-next]')) { e.preventDefault(); currentStep === 5 ? submitBooking() : next(); }
    });

    if (!area) {
      try {
        const cached = JSON.parse(localStorage.getItem('sowi.area') || 'null');
        if (cached && cached.served && cached.zip && cached.city && cached.county) area = cached;
      } catch (e) {}
    }
    if (area) setArea(area, { goCare: !!data.startAtCare });
    syncService();
    syncRecipient();
    renderServicePreview();
    quote();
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
