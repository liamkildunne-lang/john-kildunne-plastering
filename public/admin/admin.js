'use strict';

const state = {
  csrf: '',
  admin: null,
  hasAdmin: true,
  defaultEmail: 'Johnkildunne@gmail.com',
  googleOAuthEnabled: false,
  googleRedirectUri: '',
  tab: 'dashboard',
  bookingFilter: 'all',
  calendarMonth: new Date().toISOString().slice(0, 7),
  selectedDate: new Date().toISOString().slice(0, 10),
  calendarData: null,
  dashboard: null,
  customers: [],
  customerSearch: '',
  customerSort: 'name_asc',
  customerFilter: 'all',
  quoteFilter: 'all',
  quoteSearch: '',
  invoiceFilter: 'all',
  invoiceSearch: '',
  ratesSearch: '',
  unscheduledFilter: 'all',
  unscheduledSearch: '',
  bookings: [],
  quotes: [],
  invoices: [],
  photos: [],
  reviewsData: null,
  settingsData: null,
  websiteData: null,
  mfaStatus: null,
  reportsData: null,
  reportSlicers: {
    range: 'all',
    from: '',
    to: '',
    service: 'all',
    status: 'all',
    customer: 'all',
    method: 'all',
    expanded: true,
  },
  drawerOpen: false,
};

const isAndroidApp = () => typeof window.JKPAndroid !== 'undefined';
const isStandaloneMode = () => document.body?.dataset?.standalone === '1' || isAndroidApp();

function pickPhoneContact(onPicked) {
  if (isAndroidApp() && typeof window.JKPAndroid.pickPhoneContact === 'function') {
    window.__onAndroidContactPicked = data => {
      if (data && data.error) {
        toast(data.error);
        return;
      }
      if (data && (data.name || data.phone || data.email)) {
        onPicked({
          name: data.name || '',
          phone: data.phone || '',
          email: data.email || '',
          address: data.address || '',
          postcode: data.postcode || '',
        });
      }
    };
    window.JKPAndroid.pickPhoneContact();
    return;
  }
  if (navigator.contacts && typeof navigator.contacts.select === 'function') {
    navigator.contacts.select(['name', 'tel', 'email', 'address'], { multiple: false })
      .then(list => {
        const c = list && list[0];
        if (!c) return;
        const addrObj = (c.address && c.address[0]) || null;
        onPicked({
          name: (c.name && c.name[0]) || '',
          phone: (c.tel && c.tel[0]) || '',
          email: (c.email && c.email[0]) || '',
          address: addrObj ? [addrObj.addressLine?.join(', '), addrObj.city].filter(Boolean).join(', ') : '',
          postcode: addrObj ? (addrObj.postalCode || '') : '',
        });
      })
      .catch(() => toast('Contact picker cancelled.'));
    return;
  }
  toast('Phone contact import works inside John\'s Android App (download in Settings).');
}

const appEl = document.getElementById('app');
const modalRoot = document.getElementById('modal-root');

const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const money = n => (Number(n) < 0 ? '-£' : '£') + Math.abs(Number(n) || 0).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const moneyShort = n => {
  const v = Number(n) || 0;
  return '£' + Math.round(v).toLocaleString('en-GB');
};
const cleanTel = p => String(p || '').replace(/[^0-9+]/g, '');
const waLink = (phone, msg) => {
  let d = String(phone || '').replace(/\D/g, '');
  if (d.startsWith('0')) d = '44' + d.slice(1);
  return `https://wa.me/${d}?text=${encodeURIComponent(msg)}`;
};
const statusLabel = k => ({
  new: 'New Enquiry', visit_booked: 'Visit Booked', quoted: 'Quote Sent',
  booked: 'Booked In', completed: 'Completed', invoiced: 'Invoiced',
  paid: 'Paid', archived: 'Archived', draft: 'Draft', sent: 'Sent',
  unpaid: 'Unpaid', part_paid: 'Part Paid', overdue: 'Overdue', accepted: 'Accepted',
}[k] || k);

function triggerDownload(url, filename = '') {
  if (isAndroidApp() && typeof window.JKPAndroid.downloadPdf === 'function' && url.includes('/api/pdf')) {
    window.JKPAndroid.downloadPdf(url, filename || 'Document.pdf');
    return;
  }
  const a = document.createElement('a');
  a.href = url;
  a.download = filename || '';
  document.body.appendChild(a);
  a.click();
  a.remove();
}

async function shareDocPdf(doc, type = 'quote') {
  const isQuote = type === 'quote';
  const num = isQuote ? doc.quote_number : doc.invoice_number;
  const pdfFileName = `${isQuote ? 'Quote' : 'Invoice'}-${num}.pdf`;
  const amt = isQuote ? money(doc.total) : money(doc.balance ?? doc.total);
  const msg = isQuote
    ? `Hi ${doc.customer_name}, please find your plastering quote ${num} (${amt}) from John Kildunne Plastering.\n\nView & accept online: ${doc.view_url}`
    : `Hi ${doc.customer_name}, please find your invoice ${num} (${amt} due) from John Kildunne Plastering.\n\nView online: ${doc.view_url}`;
  const pdfUrl = doc.pdf_url;

  if (isAndroidApp() && typeof window.JKPAndroid.sharePdf === 'function' && pdfUrl) {
    toast('Preparing PDF to share…');
    window.JKPAndroid.sharePdf(pdfUrl, pdfFileName, msg, doc.customer_phone || '');
    return;
  }
  if (navigator.canShare && pdfUrl) {
    try {
      const resp = await fetch(pdfUrl, { credentials: 'same-origin' });
      const blob = await resp.blob();
      const file = new File([blob], pdfFileName, { type: 'application/pdf' });
      if (navigator.canShare({ files: [file] })) {
        await navigator.share({ title: `${isQuote ? 'Quote' : 'Invoice'} ${num}`, text: msg, files: [file] });
        return;
      }
    } catch (err) {
      if (err && err.name === 'AbortError') return;
    }
  }
  if (pdfUrl) triggerDownload(pdfUrl, pdfFileName);
  toast('PDF downloaded — attach it straight into the WhatsApp chat!');
  if (doc.customer_phone) {
    window.open(waLink(doc.customer_phone, msg), '_blank', 'noopener');
  }
}
const shareQuoteWhatsApp = q => shareDocPdf(q, 'quote');

function toast(msg) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toast._t);
  toast._t = setTimeout(() => el.classList.remove('show'), 2800);
}

async function api(path, opts = {}) {
  const method = (opts.method || 'GET').toUpperCase();
  const headers = { ...(opts.headers || {}) };
  if (state.csrf && method !== 'GET' && method !== 'HEAD') headers['X-CSRF-Token'] = state.csrf;
  let body = opts.body;
  if (body && !(body instanceof FormData) && typeof body === 'object') {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(body);
  }
  const res = await fetch('/api/' + path.replace(/^\//, ''), {
    method: opts.method || 'GET',
    headers,
    body,
    credentials: 'same-origin',
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401 && !path.startsWith('auth/')) {
      state.admin = null;
      renderAuth();
    }
    throw new Error(data.error || `Request failed (${res.status})`);
  }
  return data;
}

function openModal(title, bodyHtml, footHtml = '', small = false) {
  modalRoot.innerHTML = `
    <div class="modal-backdrop" id="modal-backdrop">
      <div class="modal ${small ? 'small' : ''}" role="dialog" aria-modal="true">
        <div class="modal-head"><h2>${esc(title)}</h2><button class="modal-close" id="modal-close" aria-label="Close">&times;</button></div>
        <div class="modal-body">${bodyHtml}</div>
        ${footHtml ? `<div class="modal-foot">${footHtml}</div>` : ''}
      </div>
    </div>`;
  document.getElementById('modal-close').onclick = closeModal;
  document.getElementById('modal-backdrop').onclick = e => { if (e.target.id === 'modal-backdrop') closeModal(); };
}
function closeModal() { modalRoot.innerHTML = ''; }

/* ---------- Auth / First-time Setup ---------- */

async function boot() {
  const hash = location.hash.replace('#', '');
  if (['dashboard', 'calendar', 'bookings', 'customers', 'quotes', 'invoices', 'rates', 'reports', 'website', 'gallery', 'reviews', 'settings'].includes(hash)) {
    state.tab = hash;
  }
  try {
    const auth = await api('auth/status');
    state.csrf = auth.csrf || '';
    state.hasAdmin = !!auth.has_admin;
    state.defaultEmail = auth.default_email || 'Johnkildunne@gmail.com';
    state.googleOAuthEnabled = !!auth.google_oauth_enabled;
    state.googleRedirectUri = auth.google_redirect_uri || (location.origin + '/api/auth/google/callback');
    state.admin = auth.admin || null;
    if (!state.admin && auth.mfa_pending) {
      return renderMfaChallenge(auth.mfa_pending_email || state.defaultEmail, auth.mfa_pending_provider || '');
    }
    if (!state.admin) return renderAuth();
    await loadSettingsQuick();
    renderShell();
    switchTab(state.tab);
  } catch (e) {
    appEl.innerHTML = `<div class="auth-wrap"><div class="auth-card"><h2>Could not load admin</h2><p>${esc(e.message)}</p></div></div>`;
  }
}

async function loadSettingsQuick() {
  try {
    state.settingsData = await api('admin/settings');
  } catch (_) {}
}

const GOOGLE_G_SVG = `<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>`;

function renderMfaChallenge(email, provider = '') {
  const appName = provider === 'microsoft'
    ? 'Microsoft Authenticator'
    : (provider === 'google' ? 'Google Authenticator' : 'Google or Microsoft Authenticator');
  let usingRecovery = false;

  appEl.innerHTML = `
    <div class="auth-wrap">
      <div class="auth-card">
        <div class="auth-logo">
          <img src="/assets/logo-sm.png" alt="John Kildunne Plastering">
          <div>
            <h1>Two-Factor Check</h1>
            <span>${esc(email)}</span>
          </div>
        </div>
        <p style="font-size:0.9rem;color:#354139;margin-top:0" id="mfa-hint">
          Open <strong>${esc(appName)}</strong> on your phone and enter the 6-digit code shown for <strong>John Kildunne Plastering</strong>.
        </p>
        <form id="mfa-verify-form">
          <div class="field">
            <label for="mfa-code" id="mfa-code-lbl">6-Digit Authenticator Code</label>
            <input type="text" id="mfa-code" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" required style="font-size:1.35rem;letter-spacing:0.22em;text-align:center;font-weight:700">
          </div>
          <label style="display:flex;align-items:center;gap:8px;font-size:0.88rem;font-weight:600;margin-bottom:14px;cursor:pointer">
            <input type="checkbox" id="mfa-trust" checked> Trust this device for 30 days
          </label>
          <div id="mfa-err" style="color:#b42318;font-size:0.86rem;font-weight:600;margin-bottom:10px"></div>
          <button type="submit" class="btn btn-green" style="width:100%;padding:12px">Verify &amp; Sign In</button>
        </form>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:14px;flex-wrap:wrap;font-size:0.84rem">
          <button type="button" id="mfa-toggle-rec" style="background:none;border:none;color:var(--green-900);font-weight:700;cursor:pointer;padding:0;text-decoration:underline">Use a recovery code</button>
          <button type="button" id="mfa-cancel-btn" style="background:none;border:none;color:var(--ink-500);font-weight:600;cursor:pointer;padding:0">Back to sign in</button>
        </div>
      </div>
    </div>`;

  const codeInp = document.getElementById('mfa-code');
  codeInp?.focus();

  document.getElementById('mfa-toggle-rec').onclick = () => {
    usingRecovery = !usingRecovery;
    document.getElementById('mfa-code-lbl').textContent = usingRecovery ? '8-Character Recovery Code' : '6-Digit Authenticator Code';
    codeInp.placeholder = usingRecovery ? 'ABCD-EFGH' : '123456';
    codeInp.inputMode = usingRecovery ? 'text' : 'numeric';
    codeInp.value = '';
    document.getElementById('mfa-toggle-rec').textContent = usingRecovery ? 'Use 6-digit app code' : 'Use a recovery code';
    codeInp.focus();
  };

  document.getElementById('mfa-cancel-btn').onclick = async () => {
    try { await api('auth/mfa/cancel', { method: 'POST' }); } catch (_) {}
    renderAuth();
  };

  document.getElementById('mfa-verify-form').addEventListener('submit', async e => {
    e.preventDefault();
    const err = document.getElementById('mfa-err');
    err.textContent = '';
    try {
      const res = await api('auth/mfa/verify', {
        method: 'POST',
        body: {
          code: codeInp.value.trim(),
          trust_device: !!document.getElementById('mfa-trust').checked,
        },
      });
      state.csrf = res.csrf || state.csrf;
      state.admin = res.admin;
      state.hasAdmin = true;
      await loadSettingsQuick();
      renderShell();
      switchTab(state.tab);
      if (res.used_recovery) toast('Signed in with a recovery code.');
    } catch (ex) {
      err.textContent = ex.message;
    }
  });
}

function renderAuth() {
  const isSetup = !state.hasAdmin;
  const standalone = isStandaloneMode();
  const params = new URLSearchParams(location.search);
  const authErrCode = params.get('auth_error');
  const authErrMsgs = {
    cancelled: 'Google sign-in was cancelled.',
    invalid_state: 'Sign-in session expired — please try again.',
    not_authorized: 'That Google account is not authorised for this admin portal.',
    not_configured: 'Google Sign-In is not configured yet. Sign in with password and enable it under Settings → Google Sign-In.',
    oauth_failed: 'Could not verify your Google account right now. Please try again.',
  };
  if (authErrCode) {
    history.replaceState({}, '', location.pathname + location.hash);
  }
  const errBanner = authErrCode && authErrMsgs[authErrCode]
    ? `<div class="auth-banner">${esc(authErrMsgs[authErrCode])}</div>`
    : '';

  const googleBtn = state.googleOAuthEnabled
    ? `<a href="/api/auth/google" id="google-signin-btn" class="btn-google">${GOOGLE_G_SVG}<span>Sign in with Google</span></a>
       <div class="auth-divider">${isSetup ? 'or create a password' : 'or sign in with password'}</div>`
    : '';

  const googleHint = !state.googleOAuthEnabled
    ? `<p style="font-size:0.78rem;color:#5a675f;text-align:center;margin:14px 0 0;line-height:1.45">Google Sign-In not configured yet — enable 1-tap Google login in <strong>Settings &rarr; Google Sign-In</strong>.</p>`
    : '';

  appEl.innerHTML = `
    <div class="auth-wrap">
      <div class="auth-card">
        <div class="auth-logo">
          <img src="/assets/logo-sm.png" alt="John Kildunne Plastering">
          <div>
            <h1>John Kildunne</h1>
            <span>${standalone ? (isSetup ? 'First-Time App Setup' : 'Business App Login') : (isSetup ? 'First-Time Admin Setup' : 'Admin Portal Login')}</span>
          </div>
        </div>
        ${errBanner}
        ${googleBtn}
        ${isSetup
          ? `<p style="font-size:0.9rem;color:#354139;margin-top:0">Set a password for John's admin dashboard to manage quote bookings, calendar, contacts, invoices, Google reviews, and gallery photos.</p>`
          : ''}
        <form id="auth-form">
          ${isSetup ? `<div class="field"><label>Name</label><input type="text" name="name" value="John Kildunne" required></div>` : ''}
          <div class="field"><label>Email Address</label><input type="email" name="email" value="${esc(state.defaultEmail)}" required autocomplete="email"></div>
          <div class="field"><label>${isSetup ? 'Choose Admin Password (8+ chars)' : 'Password'}</label><input type="password" name="password" required minlength="${isSetup ? 8 : 1}" autocomplete="${isSetup ? 'new-password' : 'current-password'}"></div>
          <div id="auth-err" style="color:#b42318;font-size:0.86rem;font-weight:600;margin-bottom:10px"></div>
          <button type="submit" class="btn btn-green" style="width:100%;padding:12px">${isSetup ? 'Create Admin Account & Open Dashboard' : 'Sign In'}</button>
        </form>
        ${googleHint}
        ${isAndroidApp() ? '' : `<p style="text-align:center;margin:16px 0 0;font-size:0.84rem"><a href="/">&larr; Back to website</a></p>`}
      </div>
    </div>`;

  document.getElementById('google-signin-btn')?.addEventListener('click', e => {
    if (isAndroidApp() && typeof window.JKPAndroid.startGoogleSignIn === 'function') {
      e.preventDefault();
      window.JKPAndroid.startGoogleSignIn();
    }
  });

  document.getElementById('auth-form').addEventListener('submit', async e => {
    e.preventDefault();
    const err = document.getElementById('auth-err');
    err.textContent = '';
    const fd = new FormData(e.target);
    try {
      const payload = Object.fromEntries(fd.entries());
      const res = await api(isSetup ? 'auth/setup' : 'auth/login', { method: 'POST', body: payload });
      state.csrf = res.csrf || state.csrf;
      if (res.mfa_required) {
        return renderMfaChallenge(res.email || payload.email, res.mfa_provider || '');
      }
      state.admin = res.admin;
      state.hasAdmin = true;
      await loadSettingsQuick();
      renderShell();
      switchTab(state.tab);
    } catch (ex) {
      err.textContent = ex.message;
    }
  });
}

/* ---------- Shell & Navigation (Cheeseburger Slide-Out Drawer) ---------- */

const NAV_ITEMS = [
  { type: 'item', id: 'dashboard', label: 'Dashboard', icon: '🏠' },
  { type: 'item', id: 'calendar', label: 'Calendar', icon: '📅' },
  { type: 'item', id: 'customers', label: 'Contacts', icon: '👥' },
  { type: 'heading', label: 'Jobs' },
  { type: 'item', id: 'bookings', label: 'Bookings', icon: '📋', badge: true },
  { type: 'item', id: 'quotes', label: 'Quotes', icon: '📝' },
  { type: 'item', id: 'invoices', label: 'Invoices', icon: '💷' },
  { type: 'item', id: 'rates', label: 'Rates', icon: '🏷️' },
  { type: 'item', id: 'reports', label: 'Reports', icon: '📊', gap: true },
  { type: 'heading', label: 'Website' },
  { type: 'item', id: 'website', label: 'Edit Website', icon: '🎨' },
  { type: 'item', id: 'gallery', label: 'Gallery', icon: '📷' },
  { type: 'item', id: 'reviews', label: 'Google Reviews', icon: '⭐' },
  { type: 'item', id: 'settings', label: 'Settings', icon: '⚙️' },
];

const BURGER_SVG = `<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>`;

function getTabLabel(tab) {
  const found = NAV_ITEMS.find(x => x.type === 'item' && x.id === tab);
  return found ? found.label : 'Dashboard';
}

function openDrawer() {
  state.drawerOpen = true;
  document.getElementById('nav-drawer')?.classList.add('open');
  document.getElementById('nav-drawer-backdrop')?.classList.add('open');
  document.getElementById('burger-btn')?.setAttribute('aria-expanded', 'true');
  document.body.style.overflow = 'hidden';
}

function closeDrawer() {
  state.drawerOpen = false;
  document.getElementById('nav-drawer')?.classList.remove('open');
  document.getElementById('nav-drawer-backdrop')?.classList.remove('open');
  document.getElementById('burger-btn')?.setAttribute('aria-expanded', 'false');
  document.body.style.overflow = '';
}

function openQuickAddModal() {
  openModal(
    'Quick Add',
    `<div class="quick-add-grid">
      <button type="button" class="quick-add-tile" id="qa-job"><span>📋</span><strong>Book in a Job</strong><small>Schedule plastering work</small></button>
      <button type="button" class="quick-add-tile" id="qa-viewing"><span>👀</span><strong>Book in a Viewing</strong><small>Quote visit date &amp; time</small></button>
      <button type="button" class="quick-add-tile" id="qa-quote"><span>📝</span><strong>New Quote</strong><small>With saved rates &amp; photos</small></button>
      <button type="button" class="quick-add-tile" id="qa-invoice"><span>💷</span><strong>New Invoice</strong><small>Numbered + bank details</small></button>
      <button type="button" class="quick-add-tile" id="qa-contact" style="grid-column:1/-1"><span>📱</span><strong>Add Contact from Phone</strong><small>Import straight from your phone contacts</small></button>
    </div>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Close</button>`,
    true
  );
  document.getElementById('qa-job').onclick = () => { closeModal(); openManualBookingModal(state.selectedDate); };
  document.getElementById('qa-viewing').onclick = () => { closeModal(); openBookViewingModal(state.selectedDate); };
  document.getElementById('qa-quote').onclick = () => { closeModal(); openDocModal('quote'); };
  document.getElementById('qa-invoice').onclick = () => { closeModal(); openDocModal('invoice'); };
  document.getElementById('qa-contact').onclick = () => {
    closeModal();
    pickPhoneContact(picked => openCustomerModal(picked, () => {
      if (state.tab === 'customers') renderCustomers(document.getElementById('main-content'));
    }));
  };
}

function renderShell() {
  const navHtml = NAV_ITEMS.map(entry => {
    if (entry.type === 'heading') {
      return `<div class="nav-section-heading">${esc(entry.label)}</div>`;
    }
    return `
      <button type="button" class="nav-item ${state.tab === entry.id ? 'active' : ''} ${entry.gap ? 'nav-item-gap' : ''}" data-tab="${entry.id}">
        <span class="nav-item-main"><span class="nav-ico" aria-hidden="true">${entry.icon}</span><span>${esc(entry.label)}</span></span>
        ${entry.badge ? '<span class="nav-badge" data-badge-new hidden>0</span>' : ''}
      </button>`;
  }).join('');

  appEl.innerHTML = `
    <header class="mobile-topbar">
      <button type="button" class="burger-btn" id="burger-btn" aria-label="Open menu" aria-expanded="false">
        ${BURGER_SVG}
        <span class="burger-dot" id="burger-dot" hidden></span>
      </button>
      <div class="topbar-brand">
        <img src="/assets/logo-sm.png" width="30" height="30" alt="">
        <strong id="topbar-title">${esc(getTabLabel(state.tab))}</strong>
      </div>
      <button type="button" class="topbar-add-btn" id="quick-add-btn" aria-label="Quick Add">+ New</button>
    </header>

    <div class="nav-drawer-backdrop" id="nav-drawer-backdrop"></div>
    <aside class="nav-drawer" id="nav-drawer" aria-label="App navigation">
      <div class="drawer-head">
        <div class="drawer-brand">
          <img src="/assets/logo-sm.png" width="40" height="40" alt="John Kildunne">
          <div><strong>John Kildunne</strong><small>${isStandaloneMode() ? 'Plastering App' : 'Admin Portal'}</small></div>
        </div>
        <button type="button" class="drawer-close" id="drawer-close-btn" aria-label="Close menu">&times;</button>
      </div>
      <nav class="drawer-nav">${navHtml}</nav>
      <div class="drawer-footer">
        <a href="/" target="_blank" rel="noopener" class="side-link">&#8599; Open Live Website</a>
        <button type="button" class="side-link drawer-logout" id="drawer-logout-btn">Sign Out</button>
      </div>
    </aside>

    <div class="shell">
      <aside class="sidebar">
        <a href="#dashboard" class="side-brand" data-tab="dashboard">
          <img src="/assets/logo-sm.png" alt="Logo">
          <div><strong>John Kildunne</strong><small>Admin Portal</small></div>
        </a>
        <nav>${navHtml}</nav>
        <div class="side-footer">
          <a href="/" target="_blank" class="side-link">&#8599; Open Live Website</a>
          <button type="button" class="side-link" id="logout-btn" style="background:none;border:none;text-align:left;cursor:pointer;font-family:inherit">Sign Out</button>
        </div>
      </aside>
      <main class="main" id="main-content"></main>
    </div>`;

  appEl.querySelectorAll('[data-tab]').forEach(el => {
    el.addEventListener('click', e => {
      e.preventDefault();
      switchTab(el.getAttribute('data-tab'));
    });
  });

  document.getElementById('burger-btn')?.addEventListener('click', openDrawer);
  document.getElementById('drawer-close-btn')?.addEventListener('click', closeDrawer);
  document.getElementById('nav-drawer-backdrop')?.addEventListener('click', closeDrawer);
  document.getElementById('quick-add-btn')?.addEventListener('click', openQuickAddModal);

  const doLogout = async () => {
    closeDrawer();
    await api('auth/logout', { method: 'POST' });
    state.admin = null;
    renderAuth();
  };
  document.getElementById('logout-btn')?.addEventListener('click', doLogout);
  document.getElementById('drawer-logout-btn')?.addEventListener('click', doLogout);

  window.__jkpHandleBack = () => {
    if (modalRoot && modalRoot.innerHTML.trim() !== '') {
      closeModal();
      return true;
    }
    if (state.drawerOpen) {
      closeDrawer();
      return true;
    }
    return false;
  };
}

async function switchTab(tab) {
  closeDrawer();
  state.tab = tab;
  location.hash = tab;
  appEl.querySelectorAll('.nav-item').forEach(el => {
    el.classList.toggle('active', el.getAttribute('data-tab') === tab);
  });
  const titleEl = document.getElementById('topbar-title');
  if (titleEl) titleEl.textContent = getTabLabel(tab);
  window.scrollTo(0, 0);

  const main = document.getElementById('main-content');
  main.innerHTML = '<div class="panel">Loading...</div>';
  try {
    if (tab === 'dashboard') await renderDashboard(main);
    else if (tab === 'calendar') await renderCalendar(main);
    else if (tab === 'bookings') await renderBookings(main);
    else if (tab === 'customers') await renderCustomers(main);
    else if (tab === 'quotes') await renderQuotes(main);
    else if (tab === 'invoices') await renderInvoices(main);
    else if (tab === 'rates') await renderRates(main);
    else if (tab === 'reports') await renderReports(main);
    else if (tab === 'website') await renderWebsiteEditor(main);
    else if (tab === 'gallery') await renderGallery(main);
    else if (tab === 'reviews') await renderReviews(main);
    else if (tab === 'settings') await renderSettings(main);
  } catch (e) {
    main.innerHTML = `<div class="panel"><p style="color:#b42318"><strong>Error:</strong> ${esc(e.message)}</p></div>`;
  }
}

function updateNewBadge(count) {
  appEl.querySelectorAll('[data-badge-new]').forEach(b => {
    if (count > 0) { b.textContent = String(count); b.hidden = false; }
    else b.hidden = true;
  });
  const dot = document.getElementById('burger-dot');
  if (dot) dot.hidden = !(count > 0);
}

/* ---------- 1. Dashboard ---------- */

async function renderDashboard(main) {
  const d = await api('admin/dashboard');
  state.dashboard = d;
  updateNewBadge(d.stats.new_bookings);

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Welcome back, John</h1><p>Here is everything coming up for quotes, jobs, and invoices.</p></div>
      <div class="head-actions">
        <button class="btn btn-outline" id="dash-new-booking">+ Book Job</button>
        <button class="btn btn-outline" id="dash-new-viewing">+ Book Viewing</button>
        <button class="btn btn-green" id="dash-new-quote">+ New Quote</button>
        <button class="btn btn-primary" id="dash-new-invoice">+ New Invoice</button>
        <button class="btn btn-outline" data-goto="calendar">Calendar</button>
      </div>
    </div>

    ${!d.mail_configured ? `
      <div class="setup-banner">
        <span><strong>Heads up:</strong> Email sending isn't connected yet — quotes, invoices &amp; alerts are being saved to the mail log instead of emailing out.</span>
        <button class="btn btn-green btn-sm" data-goto="settings">Connect Gmail / Email</button>
      </div>` : ''}

    <div class="stats-grid">
      <button type="button" class="stat-card stat-card-btn gold" data-goto="bookings"><small>New Quote Requests</small><strong>${d.stats.new_bookings}</strong><span>${d.stats.visits_booked} visit(s) booked in</span></button>
      <button type="button" class="stat-card stat-card-btn" data-goto="quotes"><small>Open Quotes</small><strong>${d.stats.open_quotes}</strong><span>${money(d.stats.open_quotes_val)} awaiting reply</span></button>
      <button type="button" class="stat-card stat-card-btn ${d.stats.overdue_count > 0 ? 'warn' : ''}" data-goto="invoices"><small>Money Owed</small><strong>${money(d.stats.owed_total)}</strong><span>${d.stats.overdue_count > 0 ? `${d.stats.overdue_count} overdue (${money(d.stats.overdue_total)})` : 'All up to date'}</span></button>
      <button type="button" class="stat-card stat-card-btn" data-goto="reports"><small>Paid This Month</small><strong>${money(d.stats.paid_this_month)}</strong><span>${d.stats.photos_visible} photos live on site</span></button>
    </div>

    <div class="panel">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
        <h2 style="margin:0">Active Quote Requests &amp; Jobs</h2>
        <button class="btn btn-outline btn-sm" data-goto="bookings">View All</button>
      </div>
      ${d.recent_bookings.length ? `<div class="job-list">${d.recent_bookings.map(b => bookingCardHtml(b)).join('')}</div>` : '<div class="empty-state">No open enquiries right now. Share your site link to start bringing in quote bookings!</div>'}
    </div>`;

  main.querySelectorAll('[data-goto]').forEach(btn => btn.onclick = () => switchTab(btn.dataset.goto));
  document.getElementById('dash-new-booking').onclick = () => openManualBookingModal();
  document.getElementById('dash-new-viewing').onclick = () => openBookViewingModal();
  document.getElementById('dash-new-quote').onclick = () => openDocModal('quote');
  document.getElementById('dash-new-invoice').onclick = () => openDocModal('invoice');
  bindBookingCardActions(main, () => renderDashboard(main));
}

/* ---------- 1b. Work Calendar & Daily Quoted Money ---------- */

function shiftMonth(ym, delta) {
  const [y, m] = ym.split('-').map(Number);
  const d = new Date(y, m - 1 + delta, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

function fmtMonthTitle(ym) {
  const [y, m] = ym.split('-').map(Number);
  return new Date(y, m - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
}

function fmtLongDate(iso) {
  if (!iso) return '';
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

async function renderCalendar(main) {
  const data = await api('admin/calendar?month=' + encodeURIComponent(state.calendarMonth));
  state.calendarData = data;
  const todayIso = new Date().toISOString().slice(0, 10);
  if (!state.selectedDate || !state.selectedDate.startsWith(data.month)) {
    state.selectedDate = todayIso.startsWith(data.month) ? todayIso : `${data.month}-01`;
  }

  const [yr, mo] = data.month.split('-').map(Number);
  const firstWeekday = (new Date(yr, mo - 1, 1).getDay() + 6) % 7; // Mon=0 .. Sun=6
  const blanks = Array.from({ length: firstWeekday }, () => '<div class="cal-cell empty"></div>').join('');

  const dayCells = Object.values(data.days).map(day => {
    const dayNum = Number(day.date.slice(8, 10));
    const wd = (new Date(yr, mo - 1, dayNum).getDay() + 6) % 7;
    const isWeekend = wd >= 5;
    const isToday = day.date === todayIso;
    const isSelected = day.date === state.selectedDate;
    const evs = day.events || [];
    const shown = evs.slice(0, 3).map(ev => {
      const shortName = String(ev.customer_name || '').split(' ')[0];
      if (ev.kind === 'visit') {
        return `<div class="cal-ev visit" title="Viewing: ${esc(ev.customer_name)}">Viewing: ${esc(shortName)}</div>`;
      }
      const cls = ev.is_confirmed ? 'work-confirmed' : 'work-quoted';
      const label = ev.days_span > 1 ? `${shortName} (${ev.day_index}/${ev.days_span})` : shortName;
      return `<div class="cal-ev ${cls}" title="${esc(ev.customer_name)} — ${money(ev.daily_amount)}">${esc(label)}</div>`;
    }).join('');
    const more = evs.length > 3 ? `<div class="cal-more">+${evs.length - 3} more</div>` : '';

    return `
      <button type="button" class="cal-cell ${isWeekend ? 'weekend' : ''} ${isToday ? 'today' : ''} ${isSelected ? 'selected' : ''}" data-day="${day.date}">
        <div class="cal-cell-top">
          <span class="cal-day-num">${dayNum}</span>
          ${day.quoted_total > 0 ? `<span class="cal-money">${moneyShort(day.quoted_total)}</span>` : ''}
        </div>
        <div class="cal-events">${shown}${more}</div>
      </button>`;
  }).join('');

  main.innerHTML = `
    <div class="panel cal-top-panel">
      <div class="cal-toolbar cal-top-bar">
        <div class="cal-month-nav">
          <button type="button" class="btn btn-outline btn-sm" id="cal-prev" aria-label="Previous month">&larr;</button>
          <h2 class="cal-month-title">${esc(fmtMonthTitle(data.month))}</h2>
          <button type="button" class="btn btn-outline btn-sm" id="cal-next" aria-label="Next month">&rarr;</button>
          <button type="button" class="btn btn-outline btn-sm" id="cal-today">Today</button>
        </div>
        <div class="cal-quick-btns">
          <button type="button" class="btn btn-green" id="cal-add-job-btn">+ Book Job</button>
          <button type="button" class="btn btn-primary" id="cal-add-viewing-btn">+ Book Viewing</button>
        </div>
      </div>
      <div class="cal-grid">
        ${['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].map(d => `<div class="cal-dow">${d}</div>`).join('')}
        ${blanks}${dayCells}
      </div>
    </div>

    <div class="panel" id="cal-agenda"></div>

    <div class="panel" style="padding:14px 16px">
      <div class="cal-legend" style="margin-bottom:0">
        <span><i class="cal-swatch confirmed"></i>Confirmed / Booked job</span>
        <span><i class="cal-swatch quoted"></i>Quoted job (pending)</span>
        <span><i class="cal-swatch visit"></i>Quote viewing</span>
        <span><strong style="color:var(--green-950)">£480</strong> = quoted for that day</span>
      </div>
    </div>

    <div class="stats-grid">
      <div class="stat-card gold"><small>Quoted This Month</small><strong>${money(data.month_quoted_total)}</strong><span>All scheduled jobs</span></div>
      <div class="stat-card"><small>Confirmed Work</small><strong>${money(data.month_confirmed_total)}</strong><span>Accepted &amp; booked in</span></div>
      <div class="stat-card"><small>Work Days</small><strong>${data.work_days_count}</strong><span>Days scheduled in ${esc(fmtMonthTitle(data.month).split(' ')[0])}</span></div>
      <div class="stat-card"><small>Viewings</small><strong>${data.visit_count}</strong><span>Requested &amp; booked</span></div>
    </div>

    <div class="panel" id="cal-unscheduled-panel"></div>`;

  document.getElementById('cal-prev').onclick = () => { state.calendarMonth = shiftMonth(state.calendarMonth, -1); state.selectedDate = `${state.calendarMonth}-01`; renderCalendar(main); };
  document.getElementById('cal-next').onclick = () => { state.calendarMonth = shiftMonth(state.calendarMonth, 1); state.selectedDate = `${state.calendarMonth}-01`; renderCalendar(main); };
  document.getElementById('cal-today').onclick = () => {
    const t = new Date().toISOString().slice(0, 10);
    state.calendarMonth = t.slice(0, 7);
    state.selectedDate = t;
    renderCalendar(main);
  };
  document.getElementById('cal-add-job-btn').onclick = () => openManualBookingModal(state.selectedDate);
  document.getElementById('cal-add-viewing-btn').onclick = () => openBookViewingModal(state.selectedDate);

  main.querySelectorAll('.cal-cell[data-day]').forEach(btn => {
    btn.onclick = () => {
      state.selectedDate = btn.dataset.day;
      main.querySelectorAll('.cal-cell.selected').forEach(c => c.classList.remove('selected'));
      btn.classList.add('selected');
      renderDayAgenda();
      main.querySelectorAll('.unsch-start').forEach(inp => {
        if (inp.dataset.touched !== '1') inp.value = state.selectedDate;
      });
    };
  });

  renderDayAgenda();
  renderUnscheduledQueue(main);
}

function renderUnscheduledQueue(main) {
  const panel = document.getElementById('cal-unscheduled-panel');
  if (!panel) return;
  const all = Array.isArray(state.calendarData?.unscheduled) ? state.calendarData.unscheduled : [];

  panel.innerHTML = `
    <div class="unsch-head">
      <div>
        <h2 style="margin:0 0 2px">Unscheduled Quotes &amp; Jobs</h2>
        <p style="margin:0;font-size:0.86rem;color:var(--ink-500)">Quotes and jobs saved without a work date appear here. Tap a date on the calendar above or pick a date below to schedule them.</p>
      </div>
      <span class="pill ${all.length ? 'pill-new' : 'pill-draft'}">${all.length} waiting for a date</span>
    </div>
    <div class="cust-controls" style="padding:12px 0 10px">
      <div class="cust-control-row">
        <input type="search" id="unsch-search" placeholder="Search unscheduled quote #, customer, or job…" value="${esc(state.unscheduledSearch)}">
        <div class="slicer-chips" style="align-self:center">
          <button type="button" class="slicer-chip ${state.unscheduledFilter === 'all' ? 'active' : ''}" data-ufilter="all">All</button>
          <button type="button" class="slicer-chip ${state.unscheduledFilter === 'quote' ? 'active' : ''}" data-ufilter="quote">Quotes</button>
          <button type="button" class="slicer-chip ${state.unscheduledFilter === 'booking' ? 'active' : ''}" data-ufilter="booking">Jobs</button>
        </div>
      </div>
    </div>
    <div class="job-list" id="unsch-list"></div>`;

  const drawList = () => {
    const wrap = document.getElementById('unsch-list');
    if (!wrap) return;
    const term = (state.unscheduledSearch || '').trim().toLowerCase();
    const flt = state.unscheduledFilter || 'all';
    const list = all.filter(it => {
      if (flt !== 'all' && it.source !== flt) return false;
      if (!term) return true;
      return [it.ref, it.customer_name, it.job_title, it.customer_addr, it.customer_phone]
        .some(v => String(v || '').toLowerCase().includes(term));
    });

    if (!list.length) {
      wrap.innerHTML = `<div class="empty-state" style="padding:20px">${all.length ? 'No unscheduled quotes or jobs match your filter.' : 'All caught up — every quote and job has a work date on the calendar!'}</div>`;
      return;
    }

    wrap.innerHTML = list.map((it, idx) => `
      <div class="job-card unsch-card" data-unsch-idx="${idx}">
        <div class="job-top">
          <div style="min-width:0;flex:1">
            <strong>${esc(it.customer_name)}</strong>
            <span style="color:var(--ink-500);font-size:0.84rem"> &bull; ${esc(it.ref)}</span>
            <div style="font-size:0.88rem;color:var(--green-900);font-weight:600;margin-top:2px">
              ${it.source === 'quote' ? 'Quote: ' : 'Job: '}${esc(it.job_title || 'Plastering')}
            </div>
          </div>
          <div style="text-align:right">
            <span class="pill pill-${esc(it.status)}">${esc(statusLabel(it.status))}</span>
            ${it.amount > 0 ? `<div style="font-weight:800;font-size:0.9rem;color:var(--green-950);margin-top:4px">${money(it.amount)}</div>` : ''}
          </div>
        </div>
        ${(it.customer_phone || it.customer_addr) ? `
          <div class="job-meta">
            ${it.customer_phone ? `<span>&#9742; <a href="tel:${esc(cleanTel(it.customer_phone))}"><strong>${esc(it.customer_phone)}</strong></a></span>` : ''}
            ${it.customer_addr ? `<span>&#128205; ${esc(it.customer_addr)}</span>` : ''}
          </div>` : ''}
        <div class="unsch-schedule-row">
          <div class="field" style="margin:0">
            <label>Start Date</label>
            <input type="date" class="unsch-start" value="${esc(state.selectedDate)}">
          </div>
          <div class="field" style="margin:0">
            <label>End Date (optional)</label>
            <input type="date" class="unsch-end" value="">
          </div>
        </div>
        <div class="job-actions">
          <button type="button" class="btn btn-green btn-sm unsch-schedule-btn">Schedule onto Calendar</button>
          <button type="button" class="btn btn-outline btn-sm unsch-edit-btn">Edit</button>
        </div>
      </div>`).join('');

    wrap.querySelectorAll('.unsch-card').forEach(card => {
      const it = list[Number(card.dataset.unschIdx)];
      if (!it) return;
      const startInp = card.querySelector('.unsch-start');
      const endInp = card.querySelector('.unsch-end');
      const schedBtn = card.querySelector('.unsch-schedule-btn');
      const editBtn = card.querySelector('.unsch-edit-btn');

      startInp.addEventListener('input', () => { startInp.dataset.touched = '1'; });
      startInp.addEventListener('change', () => { startInp.dataset.touched = '1'; });

      schedBtn.onclick = async () => {
        const workDate = startInp.value;
        const workEnd = endInp.value;
        if (!workDate) return toast('Pick a start date first.');
        schedBtn.disabled = true;
        schedBtn.textContent = 'Scheduling…';
        try {
          if (it.source === 'quote') {
            await api(`admin/quotes/${it.quote_id}/schedule`, {
              method: 'POST',
              body: { work_date: workDate, work_end_date: workEnd },
            });
          } else {
            await api(`admin/bookings/${it.booking_id}`, {
              method: 'POST',
              body: { work_date: workDate, work_end_date: workEnd, status: 'booked' },
            });
          }
          state.selectedDate = workDate;
          state.calendarMonth = workDate.slice(0, 7);
          toast(`Scheduled ${it.ref} onto ${workDate}!`);
          renderCalendar(main);
        } catch (e) {
          toast(e.message);
          schedBtn.disabled = false;
          schedBtn.textContent = 'Schedule onto Calendar';
        }
      };

      editBtn.onclick = async () => {
        try {
          if (it.source === 'quote') {
            const qData = await api('admin/quotes');
            state.quotes = qData.quotes || [];
            const found = state.quotes.find(x => x.id === Number(it.quote_id));
            if (found) openDocModal('quote', found);
          } else {
            const bData = await api('admin/bookings?status=all');
            state.bookings = bData.bookings || [];
            const found = state.bookings.find(x => x.id === Number(it.booking_id));
            if (found) openEditBookingModal(found, () => renderCalendar(main));
          }
        } catch (e) { toast(e.message); }
      };
    });
  };

  document.getElementById('unsch-search')?.addEventListener('input', e => {
    state.unscheduledSearch = e.target.value;
    drawList();
  });
  panel.querySelectorAll('[data-ufilter]').forEach(btn => {
    btn.onclick = () => {
      state.unscheduledFilter = btn.dataset.ufilter;
      panel.querySelectorAll('[data-ufilter]').forEach(b => b.classList.toggle('active', b === btn));
      drawList();
    };
  });

  drawList();
}

function renderDayAgenda() {
  const el = document.getElementById('cal-agenda');
  const day = state.calendarData?.days?.[state.selectedDate];
  if (!el || !day) return;

  const evHtml = (day.events || []).map(ev => {
    const mapUrl = ev.customer_addr ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(ev.customer_addr)}` : '';
    const isWork = ev.kind === 'work';
    const amtText = isWork
      ? (ev.days_span > 1 ? `${money(ev.daily_amount)}/day (${money(ev.full_amount)} total · Day ${ev.day_index} of ${ev.days_span})` : `${money(ev.full_amount)} quoted`)
      : (ev.quoted_amount > 0 ? `Est. ${money(ev.quoted_amount)}` : '');

    return `
      <div class="job-card">
        <div class="job-top">
          <div>
            <strong>${esc(ev.customer_name)}</strong>
            <span style="color:var(--ink-500);font-size:0.84rem"> &bull; ${esc(ev.ref)}</span>
            <div style="font-size:0.88rem;color:var(--green-900);font-weight:600;margin-top:2px">
              ${isWork ? 'Job: ' : (ev.confirmed ? 'Booked Viewing: ' : 'Requested Viewing: ')}${esc(ev.job_title || ev.service_type || 'Plastering')}
            </div>
          </div>
          <div style="text-align:right">
            <span class="pill ${isWork ? (ev.is_confirmed ? 'pill-paid' : 'pill-new') : (ev.confirmed ? 'pill-visit_booked' : 'pill-draft')}">${isWork ? esc(statusLabel(ev.status)) : (ev.confirmed ? 'Viewing Booked' : 'Viewing Requested')}</span>
            ${amtText ? `<div style="font-weight:800;font-size:0.88rem;color:var(--green-950);margin-top:4px">${esc(amtText)}</div>` : ''}
          </div>
        </div>
        <div class="job-meta">
          ${ev.customer_phone ? `<span>&#9742; <a href="tel:${esc(cleanTel(ev.customer_phone))}"><strong>${esc(ev.customer_phone)}</strong></a></span>` : ''}
          ${ev.customer_addr ? `<span>&#128205; ${esc(ev.customer_addr)}</span>` : ''}
          ${!isWork ? `<span>&#128336; ${esc(ev.confirmed_visit || ev.preferred_slot || 'Flexible')}</span>` : ''}
        </div>
        <div class="job-actions">
          ${ev.customer_phone ? `<a class="btn btn-outline btn-sm" href="tel:${esc(cleanTel(ev.customer_phone))}">Call</a>` : ''}
          ${ev.customer_phone ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(waLink(ev.customer_phone, `Hi ${ev.customer_name}, it's John Kildunne Plastering.`))}">WhatsApp</a>` : ''}
          ${mapUrl ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(mapUrl)}">Directions</a>` : ''}
          ${ev.pdf_url ? `<a class="btn btn-outline btn-sm" href="${esc(ev.pdf_url)}" download>Quote PDF</a>` : ''}
          ${!isWork && ev.booking_id ? `<button class="btn btn-green btn-sm" data-cal-writeq="${ev.booking_id}">Write Quote</button>` : ''}
          ${!isWork && ev.booking_id ? `<button class="btn btn-primary btn-sm" data-cal-tojob="${ev.booking_id}">Book as Job</button>` : ''}
          ${ev.quote_id ? `<button class="btn btn-green btn-sm" data-cal-qedit="${ev.quote_id}">Edit Quote / Date</button>` : ''}
          ${isWork && ev.quote_id && ev.status !== 'invoiced' ? `<button class="btn btn-primary btn-sm" data-cal-qinv="${ev.quote_id}">Turn into Invoice</button>` : ''}
          ${ev.booking_id ? `<button class="btn btn-outline btn-sm" data-cal-bedit="${ev.booking_id}">Edit / Date</button>` : ''}
        </div>
      </div>`;
  }).join('');

  el.innerHTML = `
    <div class="cal-agenda-head">
      <div>
        <h2 style="margin:0">${esc(fmtLongDate(day.date))}</h2>
        <span style="font-size:0.86rem;color:var(--ink-500)">${day.work_count} job(s) &bull; ${day.visit_count} viewing(s)</span>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <span class="day-money-badge">Quoted: ${money(day.quoted_total)}</span>
        <button type="button" class="btn btn-green btn-sm" id="agenda-add-job-btn">+ Book Job</button>
        <button type="button" class="btn btn-primary btn-sm" id="agenda-add-view-btn">+ Book Viewing</button>
      </div>
    </div>
    ${evHtml ? `<div class="job-list">${evHtml}</div>` : '<div class="empty-state">Nothing scheduled on this day yet. Tap <strong>+ Book Job</strong> or <strong>+ Book Viewing</strong> above.</div>'}`;

  document.getElementById('agenda-add-job-btn').onclick = () => openManualBookingModal(day.date);
  document.getElementById('agenda-add-view-btn').onclick = () => openBookViewingModal(day.date);

  el.querySelectorAll('[data-cal-writeq]').forEach(btn => {
    btn.onclick = async () => {
      const bData = await api('admin/bookings?status=all');
      state.bookings = bData.bookings || [];
      const found = state.bookings.find(x => x.id === Number(btn.dataset.calWriteq));
      if (found) openDocModal('quote', null, found, day.date);
    };
  });
  el.querySelectorAll('[data-cal-tojob]').forEach(btn => {
    btn.onclick = async () => {
      const bData = await api('admin/bookings?status=all');
      state.bookings = bData.bookings || [];
      const found = state.bookings.find(x => x.id === Number(btn.dataset.calTojob));
      if (found) {
        const cloned = { ...found, status: 'booked', work_date: found.work_date || day.date };
        openEditBookingModal(cloned, () => renderCalendar(document.getElementById('main-content')));
      }
    };
  });
  el.querySelectorAll('[data-cal-qedit]').forEach(btn => {
    btn.onclick = async () => {
      const qData = await api('admin/quotes');
      state.quotes = qData.quotes || [];
      const found = state.quotes.find(x => x.id === Number(btn.dataset.calQedit));
      if (found) openDocModal('quote', found);
    };
  });
  el.querySelectorAll('[data-cal-qinv]').forEach(btn => {
    btn.onclick = async () => {
      if (!confirm('Mark work complete and turn this quote into an invoice?')) return;
      try {
        const res = await api(`admin/quotes/${btn.dataset.calQinv}/to-invoice`, { method: 'POST' });
        toast(res.already_exists ? `Opened existing invoice ${res.invoice.invoice_number}` : `Created invoice ${res.invoice.invoice_number}!`);
        await switchTab('invoices');
        setTimeout(() => openDocModal('invoice', res.invoice), 150);
      } catch (e) { toast(e.message); }
    };
  });
  el.querySelectorAll('[data-cal-bedit]').forEach(btn => {
    btn.onclick = async () => {
      const bData = await api('admin/bookings?status=all');
      state.bookings = bData.bookings || [];
      const found = state.bookings.find(x => x.id === Number(btn.dataset.calBedit));
      if (found) openEditBookingModal(found, () => renderCalendar(document.getElementById('main-content')));
    };
  });
}

/* ---------- 2. Bookings & Visits ---------- */

function renderPhotoStrip(list, label, bookingId, phase) {
  const thumbs = (list || []).map(p => `
    <div class="jphoto-tile">
      <a href="${esc(p.url)}" target="_blank"><img src="${esc(p.thumb_url || p.url)}" alt="${esc(label)} photo"></a>
      ${!p.legacy && p.id ? `
        <div class="jphoto-actions">
          ${phase === 'after' ? `<button type="button" class="mini-btn" title="Add to website gallery" data-jp-pub="${p.id}">&#9733;</button>` : ''}
          <button type="button" class="mini-btn del" title="Delete photo" data-jp-del="${p.id}">&times;</button>
        </div>` : ''}
    </div>`).join('');
  return `
    <div class="jphoto-group">
      <div class="jphoto-head">
        <span>${label} (${(list || []).length})</span>
        <button type="button" class="btn btn-outline btn-sm" data-action="add-jphoto" data-id="${bookingId}" data-phase="${phase}" style="padding:3px 8px;font-size:0.74rem">+ ${label}</button>
      </div>
      ${thumbs ? `<div class="jphoto-row">${thumbs}</div>` : ''}
    </div>`;
}

function bookingCardHtml(b) {
  const before = b.before_photos || (b.photos || []).map(u => ({ id: 0, url: u, thumb_url: u, legacy: true }));
  const after = b.after_photos || [];
  const mapUrl = b.postcode ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(b.address + ' ' + b.postcode)}` : '';
  const canClose = !['completed', 'paid', 'archived'].includes(b.status);
  return `
    <div class="job-card" data-booking-id="${b.id}">
      <div class="job-top">
        <div>
          <strong style="font-size:1.05rem">${esc(b.customer_name)}</strong>
          <span style="color:var(--ink-500);font-size:0.86rem"> &bull; ${esc(b.ref)}</span>
          <div style="font-size:0.88rem;color:var(--green-900);font-weight:600;margin-top:2px">${esc(b.service_type)}${b.room_scope ? ' — ' + esc(b.room_scope) : ''}</div>
        </div>
        <div style="text-align:right">
          <span class="pill pill-${esc(b.status)}">${esc(statusLabel(b.status))}</span>
          ${b.quoted_amount > 0 ? `<div style="font-size:0.84rem;font-weight:800;color:var(--green-950);margin-top:4px">${money(b.quoted_amount)}</div>` : ''}
        </div>
      </div>
      <div class="job-meta">
        ${b.phone ? `<span>&#9742; <a href="tel:${esc(cleanTel(b.phone))}"><strong>${esc(b.phone)}</strong></a></span>` : ''}
        ${b.email ? `<span>&#9993; ${esc(b.email)}</span>` : ''}
        ${b.postcode || b.address ? `<span>&#128205; ${esc((b.address + ' ' + b.postcode).trim())}</span>` : ''}
        <span>&#128197; ${b.work_date ? `<strong>Work: ${esc(b.work_date)}${b.work_end_date && b.work_end_date !== b.work_date ? '–' + esc(b.work_end_date) : ''}</strong>` : (b.confirmed_visit ? `<strong>Visit: ${esc(b.confirmed_visit)}</strong>` : `Preferred: ${esc(b.preferred_date || 'Flexible')} (${esc(b.preferred_slot)})`)}</span>
      </div>
      ${b.description ? `<p style="margin:0;font-size:0.9rem;color:var(--ink-700)">${esc(b.description)}</p>` : ''}
      ${b.admin_notes ? `<p style="margin:0;font-size:0.85rem;background:var(--gold-100);padding:7px 10px;border-radius:5px;white-space:pre-line"><strong>John's note:</strong> ${esc(b.admin_notes)}</p>` : ''}
      <div class="jphotos-wrap">
        ${renderPhotoStrip(before, 'Before', b.id, 'before')}
        ${renderPhotoStrip(after, 'After', b.id, 'after')}
      </div>
      <div class="job-actions">
        ${b.phone ? `<a class="btn btn-outline btn-sm" href="tel:${esc(cleanTel(b.phone))}">Call</a>` : ''}
        ${b.phone ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(b.whatsapp_url || waLink(b.phone, 'Hi ' + b.customer_name))}">WhatsApp</a>` : ''}
        ${mapUrl ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(mapUrl)}">Directions</a>` : ''}
        <button class="btn btn-outline btn-sm" data-action="edit-booking" data-id="${b.id}">Update / Date</button>
        <button class="btn btn-green btn-sm" data-action="quote-booking" data-id="${b.id}">Write Quote</button>
        <button class="btn btn-primary btn-sm" data-action="invoice-booking" data-id="${b.id}">Create Invoice</button>
        ${canClose ? `<button class="btn btn-green btn-sm" data-action="close-booking" data-id="${b.id}">Close Off Job</button>` : ''}
        <button class="btn btn-danger btn-sm" data-action="delete-booking" data-id="${b.id}">Delete</button>
      </div>
    </div>`;
}

async function ensureCustomersLoaded() {
  try {
    const d = await api('admin/customers');
    state.customers = d.customers || [];
  } catch (_) {}
  return state.customers;
}

/* ---------- 2b. Customers Contacts Directory ---------- */

function fmtShortDate(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return String(iso).slice(0, 10);
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

async function renderCustomers(main) {
  const data = await api('admin/customers');
  state.customers = data.customers || [];
  const thisMonth = new Date().toISOString().slice(0, 7);

  const FILTER_CHIPS = [
    ['all', 'All'],
    ['owed', 'Owes Money'],
    ['jobs', 'Has Jobs'],
    ['phone', 'Has Phone'],
    ['email', 'Has Email'],
    ['month', 'Added This Month'],
  ];

  const drawList = () => {
    const term = (state.customerSearch || '').trim().toLowerCase();
    const flt = state.customerFilter || 'all';
    const sortKey = state.customerSort || 'name_asc';

    const list = state.customers.filter(c => {
      if (flt === 'owed' && !(Number(c.total_owed) > 0.004)) return false;
      if (flt === 'jobs' && !(Number(c.bookings_count) > 0)) return false;
      if (flt === 'phone' && !String(c.phone || '').trim()) return false;
      if (flt === 'email' && !String(c.email || '').trim()) return false;
      if (flt === 'month' && !String(c.created_at || '').startsWith(thisMonth)) return false;
      if (!term) return true;
      return [c.name, c.phone, c.email, c.address, c.postcode, c.notes].some(v => String(v || '').toLowerCase().includes(term));
    });

    list.sort((a, b) => {
      const na = String(a.name || '').toLowerCase();
      const nb = String(b.name || '').toLowerCase();
      const da = String(a.created_at || '');
      const db = String(b.created_at || '');
      switch (sortKey) {
        case 'name_desc': return nb.localeCompare(na);
        case 'date_desc': return db.localeCompare(da);
        case 'date_asc': return da.localeCompare(db);
        case 'invoiced_desc': return (Number(b.total_invoiced) || 0) - (Number(a.total_invoiced) || 0) || na.localeCompare(nb);
        case 'owed_desc': return (Number(b.total_owed) || 0) - (Number(a.total_owed) || 0) || na.localeCompare(nb);
        case 'jobs_desc': return (Number(b.bookings_count) || 0) - (Number(a.bookings_count) || 0) || na.localeCompare(nb);
        case 'name_asc':
        default: return na.localeCompare(nb);
      }
    });

    const sumEl = document.getElementById('cust-summary');
    if (sumEl) {
      const totInv = list.reduce((acc, c) => acc + (Number(c.total_invoiced) || 0), 0);
      const totOwed = list.reduce((acc, c) => acc + (Number(c.total_owed) || 0), 0);
      sumEl.innerHTML = `Showing <strong>${list.length}</strong> of <strong>${state.customers.length}</strong> customer(s) &bull; Invoiced: <strong>${money(totInv)}</strong> &bull; Owed: <strong>${money(totOwed)}</strong>`;
    }

    const wrap = document.getElementById('customers-list');
    if (!wrap) return;
    wrap.innerHTML = list.length ? list.map(c => {
      const addrFull = [c.address, c.postcode].filter(Boolean).join(', ');
      const mapUrl = addrFull ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(addrFull)}` : '';
      const addedTxt = c.created_at ? fmtShortDate(c.created_at) : '';
      return `
        <div class="job-card">
          <div class="job-top">
            <div>
              <strong style="font-size:1.05rem">${esc(c.name)}</strong>
              ${addedTxt ? `<div style="font-size:0.78rem;color:var(--ink-500);margin-top:1px">Added ${esc(addedTxt)}</div>` : ''}
              <div class="cust-badges">
                <span class="pill pill-draft">${c.bookings_count || 0} job(s)</span>
                ${c.total_invoiced > 0 ? `<span class="pill pill-paid">${money(c.total_invoiced)} invoiced</span>` : ''}
                ${c.total_owed > 0.004 ? `<span class="pill pill-new">${money(c.total_owed)} owed</span>` : ''}
              </div>
            </div>
          </div>
          <div class="job-meta">
            ${c.phone ? `<span>&#9742; <a href="tel:${esc(cleanTel(c.phone))}"><strong>${esc(c.phone)}</strong></a></span>` : ''}
            ${c.email ? `<span>&#9993; ${esc(c.email)}</span>` : ''}
            ${addrFull ? `<span>&#128205; ${esc(addrFull)}</span>` : ''}
          </div>
          ${c.notes ? `<p style="margin:0;font-size:0.86rem;color:var(--ink-700)">${esc(c.notes)}</p>` : ''}
          <div class="job-actions">
            ${c.phone ? `<a class="btn btn-outline btn-sm" href="tel:${esc(cleanTel(c.phone))}">Call</a>` : ''}
            ${c.phone ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(c.whatsapp_url || waLink(c.phone, 'Hi ' + c.name))}">WhatsApp</a>` : ''}
            ${mapUrl ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(mapUrl)}">Directions</a>` : ''}
            <button class="btn btn-outline btn-sm" data-cbook="${c.id}">+ Booking</button>
            <button class="btn btn-green btn-sm" data-cquote="${c.id}">+ Quote</button>
            <button class="btn btn-primary btn-sm" data-cinv="${c.id}">+ Invoice</button>
            <button class="btn btn-outline btn-sm" data-cedit="${c.id}">Edit</button>
            <button class="btn btn-danger btn-sm" data-cdel="${c.id}">Delete</button>
          </div>
        </div>`;
    }).join('') : '<div class="panel empty-state">No customers match your filter/search. Tap <strong>All</strong> or <strong>+ Add from Phone Contacts</strong> above!</div>';

    const byId = id => state.customers.find(x => x.id === Number(id));
    wrap.querySelectorAll('[data-cedit]').forEach(b => b.onclick = () => openCustomerModal(byId(b.dataset.cedit), () => renderCustomers(main)));
    wrap.querySelectorAll('[data-cdel]').forEach(b => b.onclick = async () => {
      if (!confirm('Remove this customer from your contacts list? (Bookings, quotes & invoices are kept.)')) return;
      await api('admin/customers/' + b.dataset.cdel, { method: 'DELETE' });
      toast('Customer removed');
      renderCustomers(main);
    });
    wrap.querySelectorAll('[data-cbook]').forEach(b => b.onclick = () => {
      const c = byId(b.dataset.cbook);
      openManualBookingModal('', c);
    });
    wrap.querySelectorAll('[data-cquote]').forEach(b => b.onclick = () => {
      const c = byId(b.dataset.cquote);
      openDocModal('quote', null, { customer_name: c.name, email: c.email, phone: c.phone, address: c.address, postcode: c.postcode, service_type: '' });
    });
    wrap.querySelectorAll('[data-cinv]').forEach(b => b.onclick = () => {
      const c = byId(b.dataset.cinv);
      openDocModal('invoice', null, { customer_name: c.name, email: c.email, phone: c.phone, address: c.address, postcode: c.postcode, service_type: '' });
    });
  };

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Contacts</h1><p>Search, sort, and filter every customer contact, or import straight from your phone.</p></div>
      <div class="head-actions">
        <button class="btn btn-primary" id="cust-phone-btn">+ Add from Phone Contacts</button>
        <button class="btn btn-green" id="cust-new-btn">+ New Customer</button>
      </div>
    </div>
    <div class="panel cust-controls">
      <div class="cust-control-row">
        <input type="search" id="cust-search" placeholder="Search name, phone, email, or postcode…" value="${esc(state.customerSearch)}">
        <select id="cust-sort" aria-label="Sort customers">
          <option value="name_asc" ${state.customerSort === 'name_asc' ? 'selected' : ''}>Sort: Name (A–Z)</option>
          <option value="name_desc" ${state.customerSort === 'name_desc' ? 'selected' : ''}>Sort: Name (Z–A)</option>
          <option value="date_desc" ${state.customerSort === 'date_desc' ? 'selected' : ''}>Sort: Date Added (Newest)</option>
          <option value="date_asc" ${state.customerSort === 'date_asc' ? 'selected' : ''}>Sort: Date Added (Oldest)</option>
          <option value="invoiced_desc" ${state.customerSort === 'invoiced_desc' ? 'selected' : ''}>Sort: Most Invoiced (£)</option>
          <option value="owed_desc" ${state.customerSort === 'owed_desc' ? 'selected' : ''}>Sort: Most Owed (£)</option>
          <option value="jobs_desc" ${state.customerSort === 'jobs_desc' ? 'selected' : ''}>Sort: Most Jobs</option>
        </select>
      </div>
      <div class="slicer-chips" id="cust-filter-chips">
        ${FILTER_CHIPS.map(([k, lbl]) => `<button type="button" class="slicer-chip ${state.customerFilter === k ? 'active' : ''}" data-cfilter="${k}">${lbl}</button>`).join('')}
      </div>
      <div class="cust-summary" id="cust-summary"></div>
    </div>
    <div class="job-list" id="customers-list"></div>`;

  document.getElementById('cust-search').addEventListener('input', e => {
    state.customerSearch = e.target.value;
    drawList();
  });
  document.getElementById('cust-sort').addEventListener('change', e => {
    state.customerSort = e.target.value;
    drawList();
  });
  main.querySelectorAll('[data-cfilter]').forEach(btn => {
    btn.onclick = () => {
      state.customerFilter = btn.dataset.cfilter;
      main.querySelectorAll('[data-cfilter]').forEach(b => b.classList.toggle('active', b === btn));
      drawList();
    };
  });
  document.getElementById('cust-new-btn').onclick = () => openCustomerModal(null, () => renderCustomers(main));
  document.getElementById('cust-phone-btn').onclick = () => pickPhoneContact(picked => openCustomerModal(picked, () => renderCustomers(main)));
  drawList();
}

function openCustomerModal(existing = null, onSaved = () => {}) {
  const isEdit = !!(existing && existing.id);
  openModal(
    isEdit ? `Edit Customer — ${existing.name}` : 'Add Customer',
    `
      <div style="margin-bottom:12px">
        <button type="button" class="btn btn-outline btn-sm" id="cm-pick-phone">&#128241; Fill from Phone Contacts</button>
      </div>
      <div class="form-row">
        <div class="field"><label>Customer Name *</label><input id="cm-name" value="${esc(existing?.name || '')}" required></div>
        <div class="field"><label>Phone Number</label><input id="cm-phone" type="tel" value="${esc(existing?.phone || '')}"></div>
      </div>
      <div class="form-row">
        <div class="field"><label>Email Address</label><input id="cm-email" type="email" value="${esc(existing?.email || '')}"></div>
        <div class="field"><label>Postcode</label><input id="cm-post" value="${esc(existing?.postcode || '')}"></div>
      </div>
      <div class="field"><label>Address</label><input id="cm-addr" value="${esc(existing?.address || '')}"></div>
      <div class="field"><label>Notes</label><textarea id="cm-notes" rows="2" placeholder="Gate code, dog, preferred days…">${esc(existing?.notes || '')}</textarea></div>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="cm-save">Save Customer</button>`,
    true
  );
  document.getElementById('cm-pick-phone').onclick = () => pickPhoneContact(c => {
    if (c.name) document.getElementById('cm-name').value = c.name;
    if (c.phone) document.getElementById('cm-phone').value = c.phone;
    if (c.email) document.getElementById('cm-email').value = c.email;
    if (c.address) document.getElementById('cm-addr').value = c.address;
    if (c.postcode) document.getElementById('cm-post').value = c.postcode;
    toast('Loaded from phone contacts!');
  });
  document.getElementById('cm-save').onclick = async () => {
    try {
      await api('admin/customers', {
        method: 'POST',
        body: {
          id: isEdit ? existing.id : 0,
          name: document.getElementById('cm-name').value,
          phone: document.getElementById('cm-phone').value,
          email: document.getElementById('cm-email').value,
          postcode: document.getElementById('cm-post').value,
          address: document.getElementById('cm-addr').value,
          notes: document.getElementById('cm-notes').value,
        },
      });
      closeModal();
      toast(isEdit ? 'Customer updated!' : 'Customer saved!');
      onSaved();
    } catch (e) { toast(e.message); }
  };
}

function openAddJobPhotosModal(bookingId, quoteId, phase, onDone) {
  const isAfter = phase === 'after';
  openModal(
    `Add ${isAfter ? 'After / Completed' : 'Before / Quote'} Photos`,
    `<form id="jp-form">
      <div class="field"><label>Take Photo or Choose from Phone</label><input type="file" name="photos[]" accept="image/*" multiple required></div>
      <div class="field"><label>Caption (optional)</label><input type="text" name="caption" placeholder="${isAfter ? 'e.g. Finished glass-smooth lounge skim' : 'e.g. Old cracked Artex ceiling before work'}"></div>
      ${isAfter ? `<label style="display:flex;align-items:center;gap:8px;font-size:0.9rem;font-weight:600;cursor:pointer"><input type="checkbox" name="publish_to_gallery" value="1" checked> Also show these finished photos in the website Work Gallery</label>` : ''}
    </form>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="jp-upload-btn">Upload Photos</button>`,
    true
  );
  document.getElementById('jp-upload-btn').onclick = async () => {
    const btn = document.getElementById('jp-upload-btn');
    const fd = new FormData(document.getElementById('jp-form'));
    if (bookingId) fd.append('booking_id', String(bookingId));
    if (quoteId) fd.append('quote_id', String(quoteId));
    fd.append('phase', phase);
    btn.disabled = true; btn.textContent = 'Uploading…';
    try {
      const res = await api('admin/job-photos', { method: 'POST', body: fd });
      closeModal();
      toast(`Uploaded ${res.added.length} ${phase} photo(s)!`);
      onDone();
    } catch (e) {
      toast(e.message);
      btn.disabled = false; btn.textContent = 'Upload Photos';
    }
  };
}

function openCloseJobModal(b, onDone) {
  openModal(
    `Close Off Job — ${b.customer_name}`,
    `<p style="margin-top:0;font-size:0.9rem;color:var(--ink-700)">Snap or upload finished <strong>After</strong> photos, leave any notes, and close off the job or jump straight to the invoice.</p>
     <div class="field"><label>After / Finished Job Photos (optional)</label><input type="file" id="cj-photos" accept="image/*" multiple></div>
     <label style="display:flex;align-items:center;gap:8px;font-size:0.88rem;font-weight:600;margin-bottom:12px;cursor:pointer">
       <input type="checkbox" id="cj-publish" checked> Also publish finished photos to the website Work Gallery
     </label>
     <div class="field"><label>Completion Notes</label><textarea id="cj-notes" rows="2" placeholder="e.g. All rooms skimmed, left spotless, mist coat advice given."></textarea></div>
     ${b.latest_invoice_id ? `<label style="display:flex;align-items:center;gap:8px;font-size:0.88rem;font-weight:600;cursor:pointer"><input type="checkbox" id="cj-pay-inv" checked> Also mark linked invoice (${esc(b.latest_invoice_number)}) paid in full</label>` : ''}`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button>
     <button class="btn btn-green" id="cj-paid-btn">Close Off &amp; Mark Paid</button>
     <button class="btn btn-primary" id="cj-inv-btn">Complete &amp; Open Invoice</button>`,
    true
  );

  const finishJob = async (status, openInvoice) => {
    const files = document.getElementById('cj-photos').files;
    if (files && files.length > 0) {
      const fd = new FormData();
      fd.append('booking_id', String(b.id));
      fd.append('phase', 'after');
      fd.append('caption', `Completed: ${b.service_type}${b.postcode ? ' (' + b.postcode + ')' : ''}`);
      if (document.getElementById('cj-publish').checked) fd.append('publish_to_gallery', '1');
      for (const f of files) fd.append('photos[]', f);
      try {
        await api('admin/job-photos', { method: 'POST', body: fd });
      } catch (e) { toast('Photo upload error: ' + e.message); }
    }
    try {
      await api(`admin/bookings/${b.id}/close`, {
        method: 'POST',
        body: {
          status,
          completion_notes: document.getElementById('cj-notes').value,
          mark_invoice_paid: !!document.getElementById('cj-pay-inv')?.checked,
        },
      });
      closeModal();
      toast(status === 'paid' ? 'Job closed & marked Paid!' : 'Job marked Completed!');
      if (openInvoice) {
        if (b.latest_quote_id && !b.latest_invoice_id) {
          const res = await api(`admin/quotes/${b.latest_quote_id}/to-invoice`, { method: 'POST' });
          await switchTab('invoices');
          setTimeout(() => openDocModal('invoice', res.invoice), 150);
          return;
        }
        openDocModal('invoice', null, b);
      } else {
        onDone();
      }
    } catch (e) { toast(e.message); }
  };

  document.getElementById('cj-paid-btn').onclick = () => finishJob('paid', false);
  document.getElementById('cj-inv-btn').onclick = () => finishJob('completed', true);
}

async function renderBookings(main) {
  const data = await api('admin/bookings?status=' + encodeURIComponent(state.bookingFilter));
  state.bookings = data.bookings || [];
  const allNew = state.bookingFilter === 'all' ? state.bookings.filter(x => x.status === 'new').length : (state.dashboard?.stats?.new_bookings || 0);
  if (state.bookingFilter === 'all') updateNewBadge(allNew);

  const filters = ['all', 'new', 'visit_booked', 'quoted', 'booked', 'completed', 'invoiced', 'paid', 'archived'];
  main.innerHTML = `
    <div class="page-head">
      <div><h1>Bookings &amp; Visits</h1><p>Manage enquiries, before/after photos, close off jobs, and create quotes or invoices.</p></div>
      <div class="head-actions"><button class="btn btn-green" id="add-manual-btn">+ Add Manual Job</button></div>
    </div>
    <div class="filter-tabs">
      ${filters.map(f => `<button class="tab-btn ${state.bookingFilter === f ? 'active' : ''}" data-filter="${f}">${f === 'all' ? 'All Jobs' : statusLabel(f)}</button>`).join('')}
    </div>
    ${state.bookings.length ? `<div class="job-list">${state.bookings.map(bookingCardHtml).join('')}</div>` : '<div class="panel empty-state">No jobs match this filter.</div>'}`;

  document.getElementById('add-manual-btn').onclick = () => openManualBookingModal();
  main.querySelectorAll('[data-filter]').forEach(btn => {
    btn.onclick = () => { state.bookingFilter = btn.dataset.filter; renderBookings(main); };
  });
  bindBookingCardActions(main, () => renderBookings(main));
}

function openEditBookingModal(b, onRefresh) {
  openModal(
    `Update ${b.customer_name} (${b.ref})`,
    `
      <div class="form-row">
        <div class="field"><label>Status</label>
          <select id="bk-status">
            ${['new','visit_booked','quoted','booked','completed','invoiced','paid','archived'].map(s => `<option value="${s}" ${b.status === s ? 'selected' : ''}>${statusLabel(s)}</option>`).join('')}
          </select>
        </div>
        <div class="field"><label>Quoted Amount (£)</label><input id="bk-quoted" type="number" step="0.01" placeholder="e.g. 480" value="${b.quoted_amount > 0 ? esc(b.quoted_amount) : ''}"></div>
      </div>
      <div class="form-row">
        <div class="field"><label>Quote Visit Date (calendar)</label><input id="bk-visit-date" type="date" value="${esc(b.visit_date || b.preferred_date || '')}"></div>
        <div class="field"><label>Visit Time / Note</label><input id="bk-visit" type="text" placeholder="e.g. Tue 24th Dec at 9:30am" value="${esc(b.confirmed_visit || '')}"></div>
      </div>
      <div class="form-row">
        <div class="field"><label>Work Start Date (calendar)</label><input id="bk-work-date" type="date" value="${esc(b.work_date || '')}"></div>
        <div class="field"><label>Work End Date (if multi-day)</label><input id="bk-work-end" type="date" value="${esc(b.work_end_date || '')}"></div>
      </div>
      <div class="field"><label>Private Site / Admin Notes</label><textarea id="bk-notes" rows="3" placeholder="Measurements, access notes, extras agreed...">${esc(b.admin_notes || '')}</textarea></div>
      <label style="display:flex;align-items:center;gap:8px;font-size:0.9rem;font-weight:600;cursor:pointer">
        <input type="checkbox" id="bk-email-confirm"> Email customer to confirm this visit date &amp; time
      </label>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="bk-save-btn">Save Update</button>`,
    true
  );
  document.getElementById('bk-save-btn').onclick = async () => {
    try {
      const res = await api('admin/bookings/' + b.id, {
        method: 'PUT',
        body: {
          status: document.getElementById('bk-status').value,
          confirmed_visit: document.getElementById('bk-visit').value,
          visit_date: document.getElementById('bk-visit-date').value,
          work_date: document.getElementById('bk-work-date').value,
          work_end_date: document.getElementById('bk-work-end').value,
          quoted_amount: Number(document.getElementById('bk-quoted').value) || 0,
          admin_notes: document.getElementById('bk-notes').value,
          send_visit_email: document.getElementById('bk-email-confirm').checked,
        },
      });
      closeModal();
      toast(res.mail ? (res.mail.ok ? 'Updated & visit email processed!' : 'Updated, email failed: ' + res.mail.message) : 'Booking updated!');
      onRefresh();
    } catch (e) { toast(e.message); }
  };
}

function bindBookingCardActions(container, onRefresh) {
  const findBooking = id => (state.bookings.find(x => x.id === id) || state.dashboard?.recent_bookings?.find(x => x.id === id));
  container.querySelectorAll('[data-action="edit-booking"]').forEach(btn => {
    btn.onclick = () => {
      const b = findBooking(Number(btn.dataset.id));
      if (b) openEditBookingModal(b, onRefresh);
    };
  });
  container.querySelectorAll('[data-action="quote-booking"]').forEach(btn => {
    btn.onclick = () => {
      const b = findBooking(Number(btn.dataset.id));
      openDocModal('quote', null, b);
    };
  });
  container.querySelectorAll('[data-action="invoice-booking"]').forEach(btn => {
    btn.onclick = () => {
      const b = findBooking(Number(btn.dataset.id));
      openDocModal('invoice', null, b);
    };
  });
  container.querySelectorAll('[data-action="close-booking"]').forEach(btn => {
    btn.onclick = () => {
      const b = findBooking(Number(btn.dataset.id));
      if (b) openCloseJobModal(b, onRefresh);
    };
  });
  container.querySelectorAll('[data-action="add-jphoto"]').forEach(btn => {
    btn.onclick = () => openAddJobPhotosModal(Number(btn.dataset.id), null, btn.dataset.phase || 'before', onRefresh);
  });
  container.querySelectorAll('[data-jp-del]').forEach(btn => {
    btn.onclick = async () => {
      if (!confirm('Delete this photo from the job?')) return;
      await api('admin/job-photos/' + btn.dataset.jpDel, { method: 'DELETE' });
      toast('Photo deleted');
      onRefresh();
    };
  });
  container.querySelectorAll('[data-jp-pub]').forEach(btn => {
    btn.onclick = async () => {
      await api(`admin/job-photos/${btn.dataset.jpPub}/publish`, { method: 'POST' });
      toast('Added to website Work Gallery!');
    };
  });
  container.querySelectorAll('[data-action="delete-booking"]').forEach(btn => {
    btn.onclick = async () => {
      if (!confirm('Delete this booking and its uploaded photos?')) return;
      try { await api('admin/bookings/' + btn.dataset.id, { method: 'DELETE' }); toast('Booking deleted'); onRefresh(); }
      catch (e) { toast(e.message); }
    };
  });
}

async function openManualBookingModal(prefillWorkDate = '', prefillCustomer = null) {
  await ensureCustomersLoaded();
  const defWork = prefillWorkDate || state.selectedDate || '';
  openModal(
    'Book in a Job',
    `<div class="picker-bar">
      <select id="mb-cust-pick" style="flex:1;min-width:0;padding:7px 8px;border:1px solid var(--plaster-300);border-radius:6px;font-size:0.86rem">
        <option value="">Pick saved contact…</option>
        ${state.customers.map(c => `<option value="${c.id}">${esc(c.name)}${c.postcode ? ' (' + esc(c.postcode) + ')' : ''}</option>`).join('')}
      </select>
      <button type="button" class="btn btn-outline btn-sm" id="mb-phone-pick">&#128241; Phone Contacts</button>
    </div>
    <div class="form-row">
      <div class="field"><label>Customer Name *</label><input id="mb-name" value="${esc(prefillCustomer?.name || '')}" required></div>
      <div class="field"><label>Phone</label><input id="mb-phone" type="tel" value="${esc(prefillCustomer?.phone || '')}"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Email</label><input id="mb-email" type="email" value="${esc(prefillCustomer?.email || '')}"></div>
      <div class="field"><label>Postcode</label><input id="mb-post" value="${esc(prefillCustomer?.postcode || '')}"></div>
    </div>
    <div class="field"><label>Address</label><input id="mb-addr" value="${esc(prefillCustomer?.address || '')}"></div>
    <div class="form-row">
      <div class="field"><label>Service</label><input id="mb-service" value="Skimming & Re-Skimming"></div>
      <div class="field"><label>Quoted Amount (£)</label><input id="mb-quoted" type="number" step="0.01" placeholder="e.g. 480"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Work Start Date (calendar)</label><input id="mb-work-date" type="date" value="${esc(defWork)}"></div>
      <div class="field"><label>Work End Date (optional)</label><input id="mb-work-end" type="date" value="${esc(defWork)}"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Viewing Date (optional)</label><input id="mb-visit-date" type="date"></div>
      <div class="field"><label>Viewing Time / Note</label><input id="mb-visit" placeholder="e.g. Friday 10am"></div>
    </div>
    <div class="field"><label>Job Description</label><textarea id="mb-desc" rows="2"></textarea></div>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="mb-save">Book Job</button>`,
    true
  );
  const fillCust = c => {
    if (!c) return;
    document.getElementById('mb-name').value = c.name || '';
    document.getElementById('mb-phone').value = c.phone || '';
    document.getElementById('mb-email').value = c.email || '';
    document.getElementById('mb-post').value = c.postcode || '';
    document.getElementById('mb-addr').value = c.address || '';
  };
  document.getElementById('mb-cust-pick').onchange = e => {
    fillCust(state.customers.find(x => x.id === Number(e.target.value)));
  };
  document.getElementById('mb-phone-pick').onclick = () => pickPhoneContact(c => { fillCust(c); toast('Loaded from phone contacts!'); });
  document.getElementById('mb-save').onclick = async () => {
    const workDate = document.getElementById('mb-work-date').value;
    const visitDate = document.getElementById('mb-visit-date').value;
    try {
      await api('admin/bookings', {
        method: 'POST',
        body: {
          customer_name: document.getElementById('mb-name').value,
          phone: document.getElementById('mb-phone').value,
          email: document.getElementById('mb-email').value,
          postcode: document.getElementById('mb-post').value,
          address: document.getElementById('mb-addr').value,
          service_type: document.getElementById('mb-service').value,
          quoted_amount: Number(document.getElementById('mb-quoted').value) || 0,
          work_date: workDate,
          work_end_date: document.getElementById('mb-work-end').value,
          visit_date: visitDate,
          confirmed_visit: document.getElementById('mb-visit').value,
          description: document.getElementById('mb-desc').value,
          status: workDate ? 'booked' : (visitDate || document.getElementById('mb-visit').value ? 'visit_booked' : 'booked'),
        },
      });
      closeModal();
      toast('Job booked onto calendar!');
      switchTab(state.tab);
    } catch (e) { toast(e.message); }
  };
}

async function openBookViewingModal(prefillDate = '', prefillCustomer = null) {
  await ensureCustomersLoaded();
  const defDate = prefillDate || state.selectedDate || new Date().toISOString().slice(0, 10);
  const TIMES = ['09:00 AM', '10:00 AM', '11:00 AM', '12:00 PM', '01:00 PM', '02:00 PM', '03:00 PM', '04:00 PM', '05:00 PM', '06:00 PM', 'Flexible'];
  const SERVICES = ['Skimming & Re-Skimming', 'Artex Ceiling Overboarding', 'Plasterboarding & Dry Lining', 'External Rendering', 'Full Renovation', 'Patch Repair & Bonding', 'Not Sure — Need Advice'];

  openModal(
    'Book in a Viewing',
    `<div class="picker-bar">
      <select id="vw-cust-pick" style="flex:1;min-width:0;padding:7px 8px;border:1px solid var(--plaster-300);border-radius:6px;font-size:0.86rem">
        <option value="">Pick saved contact…</option>
        ${state.customers.map(c => `<option value="${c.id}">${esc(c.name)}${c.postcode ? ' (' + esc(c.postcode) + ')' : ''}</option>`).join('')}
      </select>
      <button type="button" class="btn btn-outline btn-sm" id="vw-phone-pick">&#128241; Phone Contacts</button>
    </div>
    <div class="form-row">
      <div class="field"><label>Customer Name *</label><input id="vw-name" value="${esc(prefillCustomer?.name || '')}" required></div>
      <div class="field"><label>Phone</label><input id="vw-phone" type="tel" value="${esc(prefillCustomer?.phone || '')}"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Email</label><input id="vw-email" type="email" value="${esc(prefillCustomer?.email || '')}"></div>
      <div class="field"><label>Postcode</label><input id="vw-post" value="${esc(prefillCustomer?.postcode || '')}"></div>
    </div>
    <div class="field"><label>Address</label><input id="vw-addr" value="${esc(prefillCustomer?.address || '')}"></div>
    <div class="form-row">
      <div class="field"><label>Viewing Date *</label><input id="vw-date" type="date" value="${esc(defDate)}" required></div>
      <div class="field"><label>Viewing Time</label>
        <select id="vw-time">${TIMES.map(t => `<option value="${t}" ${t === '10:00 AM' ? 'selected' : ''}>${t}</option>`).join('')}</select>
      </div>
    </div>
    <div class="form-row">
      <div class="field"><label>Type of Work</label>
        <select id="vw-service">${SERVICES.map(s => `<option>${esc(s)}</option>`).join('')}</select>
      </div>
      <div class="field"><label>Time / Access Note (optional)</label><input id="vw-note-time" placeholder="e.g. Ring bell / side gate"></div>
    </div>
    <div class="field"><label>Notes</label><textarea id="vw-desc" rows="2" placeholder="What does the customer want looked at?"></textarea></div>
    <label style="display:flex;align-items:center;gap:8px;font-size:0.9rem;font-weight:600;cursor:pointer">
      <input type="checkbox" id="vw-email-confirm"> Email customer to confirm this viewing
    </label>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-primary" id="vw-save">Book Viewing</button>`,
    true
  );

  const fillCust = c => {
    if (!c) return;
    document.getElementById('vw-name').value = c.name || '';
    document.getElementById('vw-phone').value = c.phone || '';
    document.getElementById('vw-email').value = c.email || '';
    document.getElementById('vw-post').value = c.postcode || '';
    document.getElementById('vw-addr').value = c.address || '';
  };
  document.getElementById('vw-cust-pick').onchange = e => {
    fillCust(state.customers.find(x => x.id === Number(e.target.value)));
  };
  document.getElementById('vw-phone-pick').onclick = () => pickPhoneContact(c => { fillCust(c); toast('Loaded from phone contacts!'); });

  document.getElementById('vw-save').onclick = async () => {
    const vDate = document.getElementById('vw-date').value;
    const vTime = document.getElementById('vw-time').value;
    const extraTime = document.getElementById('vw-note-time').value.trim();
    if (!document.getElementById('vw-name').value.trim()) return toast('Customer name is required.');
    if (!vDate) return toast('Pick a viewing date.');
    const confirmedLabel = `${fmtLongDate(vDate)} at ${vTime}${extraTime ? ' (' + extraTime + ')' : ''}`;
    try {
      const res = await api('admin/bookings', {
        method: 'POST',
        body: {
          customer_name: document.getElementById('vw-name').value.trim(),
          phone: document.getElementById('vw-phone').value.trim(),
          email: document.getElementById('vw-email').value.trim(),
          postcode: document.getElementById('vw-post').value.trim(),
          address: document.getElementById('vw-addr').value.trim(),
          service_type: document.getElementById('vw-service').value,
          visit_date: vDate,
          preferred_date: vDate,
          preferred_slot: vTime,
          confirmed_visit: confirmedLabel,
          description: document.getElementById('vw-desc').value.trim(),
          status: 'visit_booked',
          send_visit_email: !!document.getElementById('vw-email-confirm').checked,
        },
      });
      closeModal();
      state.selectedDate = vDate;
      state.calendarMonth = vDate.slice(0, 7);
      toast(res.mail ? (res.mail.ok ? 'Viewing booked & email sent!' : 'Viewing booked (email note: ' + res.mail.message + ')') : 'Viewing booked onto calendar!');
      switchTab(state.tab);
    } catch (e) { toast(e.message); }
  };
}

/* ---------- 3 & 4. Quotes & Invoices + Saved Rates ---------- */

function getPriceList() {
  return Array.isArray(state.settingsData?.price_list) ? state.settingsData.price_list : [];
}

function setPriceList(list) {
  if (!state.settingsData) state.settingsData = { settings: {}, price_list: [] };
  state.settingsData.price_list = Array.isArray(list) ? list : [];
}

async function renderQuotes(main) {
  const data = await api('admin/quotes');
  state.quotes = data.quotes || [];

  const FILTERS = [
    ['all', 'All'],
    ['draft', 'Draft'],
    ['sent', 'Sent'],
    ['accepted', 'Accepted'],
    ['completed', 'Completed'],
    ['invoiced', 'Invoiced'],
  ];

  const drawList = () => {
    const term = (state.quoteSearch || '').trim().toLowerCase();
    const flt = state.quoteFilter || 'all';
    const list = state.quotes.filter(q => {
      if (flt !== 'all' && q.status !== flt) return false;
      if (!term) return true;
      return [q.quote_number, q.customer_name, q.customer_email, q.job_title, q.invoice_number]
        .some(v => String(v || '').toLowerCase().includes(term));
    });

    const sumEl = document.getElementById('quote-summary');
    if (sumEl) {
      const totVal = list.reduce((acc, q) => acc + (Number(q.total) || 0), 0);
      sumEl.innerHTML = `Showing <strong>${list.length}</strong> of <strong>${state.quotes.length}</strong> quote(s) &bull; Total: <strong>${money(totVal)}</strong>`;
    }

    const wrap = document.getElementById('quotes-list');
    if (!wrap) return;
    wrap.innerHTML = list.length ? list.map(q => {
      const itemCount = Array.isArray(q.items) ? q.items.length : 0;
      const canMarkComplete = !['completed', 'invoiced'].includes(q.status);
      const turnLabel = q.status === 'completed' ? 'Turn into Invoice' : 'Work Complete → Turn into Invoice';
      return `
        <div class="job-card" data-quote-id="${q.id}">
          <div class="job-top">
            <div style="min-width:0;flex:1">
              <strong style="font-size:1.05rem">${esc(q.quote_number)}</strong>
              <span style="color:var(--ink-700);font-weight:600"> &bull; ${esc(q.customer_name)}</span>
              ${q.job_title ? `<div style="font-size:0.88rem;color:var(--green-900);font-weight:600;margin-top:2px">${esc(q.job_title)}</div>` : ''}
            </div>
            <div style="text-align:right">
              <span class="pill pill-${esc(q.status)}">${esc(statusLabel(q.status))}</span>
              <div style="font-size:1.08rem;font-family:var(--font-serif);font-weight:700;color:var(--green-950);margin-top:4px">${money(q.total)}</div>
            </div>
          </div>
          <div class="job-meta">
            ${q.issue_date ? `<span>Issued: ${esc(q.issue_date)}</span>` : ''}
            ${q.valid_until ? `<span>Valid until: ${esc(q.valid_until)}</span>` : ''}
            ${q.work_date ? `<span><strong>Work: ${esc(q.work_date)}${q.work_end_date && q.work_end_date !== q.work_date ? '–' + esc(q.work_end_date) : ''}</strong></span>` : ''}
            <span>${itemCount} item(s)</span>
            ${q.invoice_number ? `<span class="pill pill-paid">Invoice: ${esc(q.invoice_number)}</span>` : ''}
          </div>
          <div class="job-actions">
            ${q.invoice_id
              ? `<button type="button" class="btn btn-primary btn-sm" data-qopeninv="${q.invoice_id}">Open ${esc(q.invoice_number || 'Invoice')}</button>`
              : `<button type="button" class="btn btn-primary btn-sm" data-qinv="${q.id}">${esc(turnLabel)}</button>`}
            ${canMarkComplete ? `<button type="button" class="btn btn-green btn-sm" data-qcomplete="${q.id}">Mark Complete</button>` : ''}
            <button type="button" class="btn btn-outline btn-sm" data-qedit="${q.id}">Edit</button>
            <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(q.view_url)}">View</a>
            <a class="btn btn-outline btn-sm" href="${esc(q.pdf_url)}" download="Quote-${esc(q.quote_number)}.pdf">PDF</a>
            <button type="button" class="btn btn-outline btn-sm" data-qwa="${q.id}">WhatsApp</button>
            <button type="button" class="btn btn-outline btn-sm" data-qsend="${q.id}">Email</button>
            <button type="button" class="btn btn-danger btn-sm" data-qdel="${q.id}">Delete</button>
          </div>
        </div>`;
    }).join('') : `<div class="panel empty-state">${state.quotes.length ? 'No quotes match your filter/search. Tap <strong>All</strong> above.' : 'No quotes created yet. Click <strong>+ New Quote</strong> or press <em>Write Quote</em> on any booking.'}</div>`;

    wrap.querySelectorAll('[data-qwa]').forEach(b => b.onclick = () => {
      const q = state.quotes.find(x => x.id === Number(b.dataset.qwa));
      if (q) shareQuoteWhatsApp(q);
    });
    wrap.querySelectorAll('[data-qedit]').forEach(b => b.onclick = () => {
      const q = state.quotes.find(x => x.id === Number(b.dataset.qedit));
      if (q) openDocModal('quote', q);
    });
    wrap.querySelectorAll('[data-qcomplete]').forEach(b => b.onclick = async () => {
      try {
        await api(`admin/quotes/${b.dataset.qcomplete}/status`, { method: 'POST', body: { status: 'completed' } });
        toast('Quote marked complete! Tap Turn into Invoice when ready.');
        renderQuotes(main);
      } catch (e) { toast(e.message); }
    });
    wrap.querySelectorAll('[data-qsend]').forEach(b => b.onclick = async () => {
      try {
        const res = await api(`admin/quotes/${b.dataset.qsend}/send`, { method: 'POST' });
        toast(res.mail?.message || 'Quote processed!');
        renderQuotes(main);
      } catch (e) { toast(e.message); }
    });
    wrap.querySelectorAll('[data-qinv]').forEach(b => b.onclick = async () => {
      const q = state.quotes.find(x => x.id === Number(b.dataset.qinv));
      if (!q) return;
      if (!confirm(`Mark work complete and turn quote ${q.quote_number} into an invoice?`)) return;
      try {
        const res = await api(`admin/quotes/${q.id}/to-invoice`, { method: 'POST' });
        toast(res.already_exists ? `Opened existing invoice ${res.invoice.invoice_number}` : `Created invoice ${res.invoice.invoice_number}!`);
        await switchTab('invoices');
        setTimeout(() => openDocModal('invoice', res.invoice), 150);
      } catch (e) { toast(e.message); }
    });
    wrap.querySelectorAll('[data-qopeninv]').forEach(b => b.onclick = async () => {
      const invId = Number(b.dataset.qopeninv);
      await switchTab('invoices');
      const inv = state.invoices.find(x => x.id === invId);
      if (inv) setTimeout(() => openDocModal('invoice', inv), 120);
    });
    wrap.querySelectorAll('[data-qdel]').forEach(b => b.onclick = async () => {
      const q = state.quotes.find(x => x.id === Number(b.dataset.qdel));
      if (!confirm(`Delete quote ${q ? q.quote_number : ''}? This cannot be undone.`)) return;
      try {
        await api(`admin/quotes/${b.dataset.qdel}`, { method: 'DELETE' });
        toast('Quote deleted');
        renderQuotes(main);
      } catch (e) { toast(e.message); }
    });
  };

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Quotes</h1><p>Build written quotes with your saved rates, mark work complete, turn quotes into invoices, or delete old ones.</p></div>
      <div class="head-actions"><button class="btn btn-green" id="new-quote-btn">+ New Quote</button></div>
    </div>
    <div class="panel cust-controls">
      <div class="cust-control-row">
        <input type="search" id="quote-search" placeholder="Search quote #, customer, or job…" value="${esc(state.quoteSearch)}">
        <div class="cust-summary" id="quote-summary" style="align-self:center"></div>
      </div>
      <div class="slicer-chips">
        ${FILTERS.map(([k, lbl]) => `<button type="button" class="slicer-chip ${state.quoteFilter === k ? 'active' : ''}" data-qfilter="${k}">${lbl}</button>`).join('')}
      </div>
    </div>
    <div class="job-list" id="quotes-list"></div>`;

  document.getElementById('new-quote-btn').onclick = () => openDocModal('quote');
  document.getElementById('quote-search').addEventListener('input', e => {
    state.quoteSearch = e.target.value;
    drawList();
  });
  main.querySelectorAll('[data-qfilter]').forEach(btn => {
    btn.onclick = () => {
      state.quoteFilter = btn.dataset.qfilter;
      main.querySelectorAll('[data-qfilter]').forEach(b => b.classList.toggle('active', b === btn));
      drawList();
    };
  });
  drawList();
}

async function renderInvoices(main) {
  const data = await api('admin/invoices');
  state.invoices = data.invoices || [];

  const FILTERS = [
    ['all', 'All'],
    ['draft', 'Draft'],
    ['unpaid', 'Unpaid'],
    ['part_paid', 'Part Paid'],
    ['overdue', 'Overdue'],
    ['paid', 'Paid'],
  ];

  const drawList = () => {
    const term = (state.invoiceSearch || '').trim().toLowerCase();
    const flt = state.invoiceFilter || 'all';
    const list = state.invoices.filter(inv => {
      if (flt !== 'all' && inv.computed_status !== flt) return false;
      if (!term) return true;
      return [inv.invoice_number, inv.customer_name, inv.customer_email, inv.job_title, inv.quote_number]
        .some(v => String(v || '').toLowerCase().includes(term));
    });

    const sumEl = document.getElementById('inv-summary');
    if (sumEl) {
      const totVal = list.reduce((acc, i) => acc + (Number(i.total) || 0), 0);
      const totBal = list.reduce((acc, i) => acc + (Number(i.balance) || 0), 0);
      sumEl.innerHTML = `Showing <strong>${list.length}</strong> of <strong>${state.invoices.length}</strong> invoice(s) &bull; Total: <strong>${money(totVal)}</strong> &bull; Owed: <strong>${money(totBal)}</strong>`;
    }

    const wrap = document.getElementById('invoices-list');
    if (!wrap) return;
    wrap.innerHTML = list.length ? list.map(inv => `
      <div class="job-card" data-invoice-id="${inv.id}">
        <div class="job-top">
          <div style="min-width:0;flex:1">
            <strong style="font-size:1.05rem">${esc(inv.invoice_number)}</strong>
            <span style="color:var(--ink-700);font-weight:600"> &bull; ${esc(inv.customer_name)}</span>
            ${inv.job_title ? `<div style="font-size:0.88rem;color:var(--green-900);font-weight:600;margin-top:2px">${esc(inv.job_title)}</div>` : ''}
          </div>
          <div style="text-align:right">
            <span class="pill pill-${esc(inv.computed_status)}">${esc(statusLabel(inv.computed_status))}</span>
            <div style="font-size:1.08rem;font-family:var(--font-serif);font-weight:700;color:var(--green-950);margin-top:4px">${money(inv.total)}</div>
            ${inv.balance > 0.004 && inv.balance < inv.total - 0.004 ? `<div style="font-size:0.78rem;color:var(--danger);font-weight:700">Due: ${money(inv.balance)}</div>` : ''}
          </div>
        </div>
        <div class="job-meta">
          ${inv.issue_date ? `<span>Issued: ${esc(inv.issue_date)}</span>` : ''}
          ${inv.due_date ? `<span>Due: ${esc(inv.due_date)}</span>` : ''}
          ${inv.amount_paid > 0.004 ? `<span>Paid: <strong>${money(inv.amount_paid)}</strong></span>` : ''}
          ${inv.quote_number ? `<span class="pill pill-draft">From Quote ${esc(inv.quote_number)}</span>` : ''}
        </div>
        <div class="job-actions">
          ${inv.balance > 0.004 ? `<button type="button" class="btn btn-primary btn-sm" data-ipay="${inv.id}">Record Paid</button>` : ''}
          <button type="button" class="btn btn-outline btn-sm" data-iedit="${inv.id}">Edit</button>
          <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(inv.view_url)}">View</a>
          <a class="btn btn-outline btn-sm" href="${esc(inv.pdf_url)}" download="Invoice-${esc(inv.invoice_number)}.pdf">PDF</a>
          <button type="button" class="btn btn-outline btn-sm" data-iwa="${inv.id}">Share PDF</button>
          <button type="button" class="btn btn-green btn-sm" data-isend="${inv.id}">Email</button>
          ${inv.customer_phone ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(waLink(inv.customer_phone, `Hi ${inv.customer_name}, here is your invoice ${inv.invoice_number} (${money(inv.balance)} due) from John Kildunne Plastering: ${inv.view_url}`))}">WhatsApp</a>` : ''}
          <button type="button" class="btn btn-danger btn-sm" data-idel="${inv.id}">Delete</button>
        </div>
      </div>`).join('') : `<div class="panel empty-state">${state.invoices.length ? 'No invoices match your filter/search. Tap <strong>All</strong> above.' : 'No invoices yet. Click <strong>+ New Invoice</strong> or turn any completed quote into an invoice!'}</div>`;

    wrap.querySelectorAll('[data-iwa]').forEach(b => b.onclick = () => {
      const inv = state.invoices.find(x => x.id === Number(b.dataset.iwa));
      if (inv) shareDocPdf(inv, 'invoice');
    });
    wrap.querySelectorAll('[data-iedit]').forEach(b => b.onclick = () => {
      const inv = state.invoices.find(x => x.id === Number(b.dataset.iedit));
      if (inv) openDocModal('invoice', inv);
    });
    wrap.querySelectorAll('[data-isend]').forEach(b => b.onclick = async () => {
      try {
        const res = await api(`admin/invoices/${b.dataset.isend}/send`, { method: 'POST' });
        toast(res.mail?.message || 'Invoice email processed!');
        renderInvoices(main);
      } catch (e) { toast(e.message); }
    });
    wrap.querySelectorAll('[data-ipay]').forEach(b => b.onclick = () => {
      const inv = state.invoices.find(x => x.id === Number(b.dataset.ipay));
      if (!inv) return;
      openModal(
        `Record Payment — ${inv.invoice_number}`,
        `<p style="margin-top:0">Balance remaining: <strong>${money(inv.balance)}</strong></p>
        <div class="form-row">
          <div class="field"><label>Amount Received (£)</label><input type="number" step="0.01" id="pay-amt" value="${Number(inv.balance).toFixed(2)}"></div>
          <div class="field"><label>Date Paid</label><input type="date" id="pay-date" value="${new Date().toISOString().slice(0, 10)}"></div>
        </div>
        <div class="form-row">
          <div class="field"><label>Method</label><select id="pay-method"><option>Bank transfer</option><option>Cash</option><option>Card</option><option>Cheque</option></select></div>
          <div class="field"><label>Reference</label><input id="pay-ref" value="${esc(inv.invoice_number)}"></div>
        </div>`,
        `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="pay-save">Mark Payment Received</button>`,
        true
      );
      document.getElementById('pay-save').onclick = async () => {
        try {
          await api(`admin/invoices/${inv.id}/payments`, {
            method: 'POST',
            body: {
              amount: Number(document.getElementById('pay-amt').value),
              paid_date: document.getElementById('pay-date').value,
              method: document.getElementById('pay-method').value,
              reference: document.getElementById('pay-ref').value,
            },
          });
          closeModal();
          toast('Payment recorded!');
          renderInvoices(main);
        } catch (e) { toast(e.message); }
      };
    });
    wrap.querySelectorAll('[data-idel]').forEach(b => b.onclick = async () => {
      const inv = state.invoices.find(x => x.id === Number(b.dataset.idel));
      if (!confirm(`Delete invoice ${inv ? inv.invoice_number : ''}? This cannot be undone.`)) return;
      try {
        await api(`admin/invoices/${b.dataset.idel}`, { method: 'DELETE' });
        toast('Invoice deleted');
        renderInvoices(main);
      } catch (e) { toast(e.message); }
    });
  };

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Invoices &amp; Payments</h1><p>Send professional invoices with your saved rates, track payments, or delete invoices.</p></div>
      <div class="head-actions">
        <a class="btn btn-outline" href="/api/admin/invoices/export">Export CSV</a>
        <button class="btn btn-primary" id="new-inv-btn">+ New Invoice</button>
      </div>
    </div>
    <div class="panel cust-controls">
      <div class="cust-control-row">
        <input type="search" id="inv-search" placeholder="Search invoice #, customer, or quote #…" value="${esc(state.invoiceSearch)}">
        <div class="cust-summary" id="inv-summary" style="align-self:center"></div>
      </div>
      <div class="slicer-chips">
        ${FILTERS.map(([k, lbl]) => `<button type="button" class="slicer-chip ${state.invoiceFilter === k ? 'active' : ''}" data-ifilter="${k}">${lbl}</button>`).join('')}
      </div>
    </div>
    <div class="job-list" id="invoices-list"></div>`;

  document.getElementById('new-inv-btn').onclick = () => openDocModal('invoice');
  document.getElementById('inv-search').addEventListener('input', e => {
    state.invoiceSearch = e.target.value;
    drawList();
  });
  main.querySelectorAll('[data-ifilter]').forEach(btn => {
    btn.onclick = () => {
      state.invoiceFilter = btn.dataset.ifilter;
      main.querySelectorAll('[data-ifilter]').forEach(b => b.classList.toggle('active', b === btn));
      drawList();
    };
  });
  drawList();
}

/* ---------- 4a. Dedicated Rates & Price List Section ---------- */

async function renderRates(main) {
  const data = await api('admin/price-list');
  setPriceList(data.price_list || []);
  const UNITS = ['m²', 'm', 'day', 'room', 'item', 'hr', 'job'];
  // Keep in-memory copy of all rows so Save All never drops filtered-out rates
  const workingRates = (data.price_list || []).map(p => ({
    id: Number(p.id),
    description: String(p.description || ''),
    unit: String(p.unit || 'm²'),
    rate: Number(p.rate || 0),
  }));

  const saveAllRates = async btn => {
    const items = workingRates
      .map(r => ({
        description: String(r.description || '').trim(),
        unit: String(r.unit || 'm²').trim() || 'item',
        rate: Math.max(0, Number(r.rate) || 0),
      }))
      .filter(r => r.description !== '');
    if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
    try {
      const res = await api('admin/price-list', { method: 'POST', body: { items } });
      setPriceList(res.price_list);
      toast(`Saved all ${items.length} rate(s)!`);
      await renderRates(main);
    } catch (e) {
      toast(e.message);
      if (btn) { btn.disabled = false; btn.textContent = 'Save All Changes'; }
    }
  };

  const drawList = () => {
    const term = (state.ratesSearch || '').trim().toLowerCase();
    const list = workingRates.filter(r => !term || [r.description, r.unit, String(r.rate)].some(v => String(v || '').toLowerCase().includes(term)));
    const sumEl = document.getElementById('rates-summary');
    if (sumEl) {
      sumEl.innerHTML = `Showing <strong>${list.length}</strong> of <strong>${workingRates.length}</strong> saved rate(s)`;
    }
    const wrap = document.getElementById('rates-list');
    if (!wrap) return;
    if (!list.length) {
      wrap.innerHTML = `<div class="panel empty-state">${workingRates.length ? 'No rates match your search. Clear the search box above.' : 'No saved rates yet. Add your first rate above!'}</div>`;
      return;
    }
    wrap.innerHTML = list.map(r => {
      const uList = UNITS.includes(r.unit) ? UNITS : [r.unit, ...UNITS];
      return `
        <div class="rate-page-card" data-rate-id="${r.id}">
          <div class="field" style="margin-bottom:8px">
            <label>Description</label>
            <input type="text" class="rp-desc" value="${esc(r.description)}" placeholder="Work description">
          </div>
          <div class="rate-page-row">
            <div class="field" style="margin-bottom:0">
              <label>Unit</label>
              <select class="rp-unit">${uList.map(u => `<option value="${esc(u)}" ${r.unit === u ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select>
            </div>
            <div class="field" style="margin-bottom:0">
              <label>Rate (£)</label>
              <input type="number" step="any" min="0" inputmode="decimal" class="rp-rate" value="${r.rate > 0 ? esc(Number(r.rate).toFixed(2)) : ''}" placeholder="0.00">
            </div>
          </div>
          <div class="rate-page-actions">
            <button type="button" class="btn btn-green btn-sm rp-save">Save</button>
            <button type="button" class="btn btn-danger btn-sm rp-del">Delete</button>
          </div>
        </div>`;
    }).join('');

    wrap.querySelectorAll('.rate-page-card').forEach(card => {
      const id = Number(card.dataset.rateId);
      const item = workingRates.find(x => x.id === id);
      const descEl = card.querySelector('.rp-desc');
      const unitEl = card.querySelector('.rp-unit');
      const rateEl = card.querySelector('.rp-rate');
      const saveBtn = card.querySelector('.rp-save');
      const delBtn = card.querySelector('.rp-del');

      const syncLocal = () => {
        if (!item) return;
        item.description = descEl.value;
        item.unit = unitEl.value;
        item.rate = Math.max(0, Number(rateEl.value) || 0);
      };
      descEl.addEventListener('input', syncLocal);
      unitEl.addEventListener('change', syncLocal);
      rateEl.addEventListener('input', syncLocal);
      rateEl.addEventListener('focus', () => rateEl.select());

      saveBtn.onclick = async () => {
        syncLocal();
        const description = descEl.value.trim();
        const unit = unitEl.value;
        const rate = Math.max(0, Number(rateEl.value) || 0);
        if (!description) return toast('Enter a rate description first.');
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving…';
        try {
          const res = await api(`admin/price-list/${id}`, { method: 'POST', body: { description, unit, rate } });
          setPriceList(res.price_list);
          if (item) { item.description = description; item.unit = unit; item.rate = rate; }
          rateEl.value = rate > 0 ? rate.toFixed(2) : '';
          saveBtn.textContent = 'Saved ✓';
          toast(`Saved "${description}" (${money(rate)}/${unit})`);
          setTimeout(() => { saveBtn.textContent = 'Save'; saveBtn.disabled = false; }, 1200);
        } catch (e) {
          toast(e.message);
          saveBtn.textContent = 'Save';
          saveBtn.disabled = false;
        }
      };

      delBtn.onclick = async () => {
        const label = descEl.value.trim() || 'this rate';
        if (!confirm(`Delete saved rate "${label}"?`)) return;
        try {
          const res = await api(`admin/price-list/${id}/delete`, { method: 'POST' });
          setPriceList(res.price_list);
          const idx = workingRates.findIndex(x => x.id === id);
          if (idx >= 0) workingRates.splice(idx, 1);
          toast('Rate deleted');
          drawList();
        } catch (e) { toast(e.message); }
      };
    });
  };

  main.innerHTML = `
    <div class="page-head">
      <div>
        <h1>Rates &amp; Price List</h1>
        <p>Set your standard plastering, rendering, day, and m&sup2; rates. Used automatically in Quotes and Invoices.</p>
      </div>
      <div class="head-actions">
        <button type="button" class="btn btn-green" id="rates-save-all-top">Save All Changes</button>
      </div>
    </div>

    <div class="panel">
      <h2 style="margin-bottom:10px">Add New Rate</h2>
      <div class="field">
        <label for="rates-new-desc">Description</label>
        <input id="rates-new-desc" type="text" placeholder="e.g. Skim hallway &amp; landing">
      </div>
      <div class="rate-page-row">
        <div class="field" style="margin-bottom:10px">
          <label for="rates-new-unit">Unit</label>
          <select id="rates-new-unit">${UNITS.map(u => `<option value="${u}">${u}</option>`).join('')}</select>
        </div>
        <div class="field" style="margin-bottom:10px">
          <label for="rates-new-rate">Rate (£)</label>
          <input id="rates-new-rate" type="number" step="any" min="0" inputmode="decimal" placeholder="0.00">
        </div>
      </div>
      <button type="button" class="btn btn-primary" id="rates-add-btn">+ Add Rate</button>
    </div>

    <div class="panel cust-controls">
      <div class="cust-control-row">
        <input type="search" id="rates-search" placeholder="Search rates (e.g. ceiling, render, day)…" value="${esc(state.ratesSearch)}">
        <div class="cust-summary" id="rates-summary" style="align-self:center"></div>
      </div>
    </div>

    <div class="job-list" id="rates-list"></div>

    <div style="margin-top:16px">
      <button type="button" class="btn btn-green" id="rates-save-all-bot" style="width:100%;padding:12px">Save All Changes</button>
    </div>`;

  document.getElementById('rates-search').addEventListener('input', e => {
    state.ratesSearch = e.target.value;
    drawList();
  });
  document.getElementById('rates-new-rate').addEventListener('focus', e => e.target.select());
  document.getElementById('rates-add-btn').onclick = async () => {
    const description = document.getElementById('rates-new-desc').value.trim();
    const unit = document.getElementById('rates-new-unit').value;
    const rate = Math.max(0, Number(document.getElementById('rates-new-rate').value) || 0);
    if (!description) return toast('Enter a rate description first.');
    try {
      const res = await api('admin/price-list/add', { method: 'POST', body: { description, unit, rate } });
      setPriceList(res.price_list);
      toast(`Added "${description}" (${money(rate)}/${unit})!`);
      await renderRates(main);
    } catch (e) { toast(e.message); }
  };
  document.getElementById('rates-save-all-top').onclick = e => saveAllRates(e.currentTarget);
  document.getElementById('rates-save-all-bot').onclick = e => saveAllRates(e.currentTarget);

  drawList();
}

async function openDocModal(type, existing = null, fromBooking = null, prefillWorkDate = '') {
  await Promise.all([
    ensureCustomersLoaded(),
    api('admin/price-list').then(r => setPriceList(r.price_list || [])).catch(() => {}),
  ]);
  if (!state.settingsData) await loadSettingsQuick();
  const isQuote = type === 'quote';
  const s = state.settingsData?.settings || {};
  const vatOn = s.vat_registered === '1';
  const defaultVat = existing ? Number(existing.vat_rate || 0) : (vatOn ? Number(s.vat_rate || 20) : 0);
  const UNITS = ['m²', 'm', 'day', 'room', 'item', 'hr', 'job'];

  const items = existing?.items?.length
    ? existing.items.map(i => ({ description: i.description, qty: i.qty, unit: i.unit, unit_rate: i.unit_rate }))
    : [{ description: fromBooking ? (fromBooking.service_type + (fromBooking.room_scope ? ' — ' + fromBooking.room_scope : '')) : '', qty: 1, unit: 'item', unit_rate: 0 }];

  const custName = existing?.customer_name || fromBooking?.customer_name || '';
  const custEmail = existing?.customer_email || fromBooking?.email || '';
  const custPhone = existing?.customer_phone || fromBooking?.phone || '';
  const custAddr = existing?.customer_addr || (fromBooking ? [fromBooking.address, fromBooking.postcode].filter(Boolean).join(', ') : '');
  const jobTitle = existing?.job_title || (fromBooking ? fromBooking.service_type : '');
  const today = new Date().toISOString().slice(0, 10);
  const dueOrValid = existing
    ? (isQuote ? existing.valid_until : existing.due_date)
    : new Date(Date.now() + (Number(isQuote ? s.quote_valid_days : s.payment_terms_days) || 14) * 86400000).toISOString().slice(0, 10);
  const workDate = existing?.work_date || fromBooking?.work_date || prefillWorkDate || '';
  const workEnd = existing?.work_end_date || fromBooking?.work_end_date || workDate || '';
  const hasSavedBank = !!(String(s.sort_code || '').trim() && String(s.account_number || '').trim());
  const beforePhotos = (isQuote ? (existing?.before_photos || fromBooking?.before_photos || []) : []);

  const bodyHtml = `
    <div class="picker-bar">
      <select id="doc-cust-pick" style="flex:1;min-width:0;padding:7px 8px;border:1px solid var(--plaster-300);border-radius:6px;font-size:0.86rem">
        <option value="">Pick saved customer…</option>
        ${state.customers.map(c => `<option value="${c.id}">${esc(c.name)}${c.postcode ? ' (' + esc(c.postcode) + ')' : ''}</option>`).join('')}
      </select>
      <button type="button" class="btn btn-outline btn-sm" id="doc-phone-pick">&#128241; Phone Contacts</button>
    </div>
    ${!isQuote ? `
    <div class="form-row">
      <div class="field"><label>Invoice Number</label><input id="doc-inv-num" placeholder="Auto (e.g. INV-1001)" value="${esc(existing?.invoice_number || '')}"></div>
      <div class="field"><label>Job Summary Title</label><input id="doc-title" placeholder="e.g. Lounge walls &amp; ceiling skim" value="${esc(jobTitle)}"></div>
    </div>` : ''}
    <div class="form-row">
      <div class="field"><label>Customer Name *</label><input id="doc-name" value="${esc(custName)}"></div>
      <div class="field"><label>Customer Email (for sending)</label><input id="doc-email" type="email" value="${esc(custEmail)}"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Phone</label><input id="doc-phone" value="${esc(custPhone)}"></div>
      <div class="field"><label>Address / Postcode</label><input id="doc-addr" value="${esc(custAddr)}"></div>
    </div>
    <div class="${isQuote ? 'form-row-3' : 'form-row'}">
      ${isQuote ? `<div class="field"><label>Job Summary Title</label><input id="doc-title" placeholder="e.g. Lounge walls &amp; ceiling skim" value="${esc(jobTitle)}"></div>` : ''}
      <div class="field"><label>Issue Date</label><input id="doc-issue" type="date" value="${esc(existing?.issue_date || today)}"></div>
      <div class="field"><label>${isQuote ? 'Valid Until' : 'Due Date'}</label><input id="doc-due" type="date" value="${esc(dueOrValid)}"></div>
    </div>
    ${isQuote ? `
    <div class="form-row">
      <div class="field"><label>Scheduled Work Date (shows on Calendar)</label><input id="doc-work-date" type="date" value="${esc(workDate)}"></div>
      <div class="field"><label>End Date (if multi-day job)</label><input id="doc-work-end" type="date" value="${esc(workEnd)}"></div>
    </div>` : ''}

    <div class="rates-toolbar">
      <label style="font-size:0.88rem;font-weight:800;color:var(--green-950)">Work Items &amp; Rates</label>
      <div class="rates-toolbar-controls">
        <select id="pl-picker" aria-label="Add from saved rates">
          <option value="">+ Add from saved rates…</option>
        </select>
        <button type="button" class="btn btn-outline btn-sm" id="doc-manage-rates-btn">&#9881;&#65039; Add / Edit Rates</button>
        <button type="button" class="btn btn-outline btn-sm" id="add-line-btn">+ Blank Line</button>
      </div>
    </div>

    <div class="rates-drawer" id="doc-rates-drawer" hidden>
      <div class="rates-drawer-head">
        <strong>Manage Saved Rates</strong>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
          <button type="button" class="btn btn-primary btn-sm" id="doc-open-rates-page-btn">Manage All Rates &rarr;</button>
          <button type="button" class="btn btn-outline btn-sm" id="doc-rates-close">Hide</button>
        </div>
      </div>
      <div class="rate-add-box">
        <div class="field" style="margin-bottom:8px">
          <label for="nr-desc">New Rate Name / Description</label>
          <input id="nr-desc" type="text" placeholder="e.g. Skim hallway &amp; landing">
        </div>
        <div class="form-row">
          <div class="field" style="margin-bottom:8px">
            <label for="nr-unit">Unit</label>
            <select id="nr-unit">${UNITS.map(u => `<option value="${u}">${u}</option>`).join('')}</select>
          </div>
          <div class="field" style="margin-bottom:8px">
            <label for="nr-rate">Rate (£)</label>
            <input id="nr-rate" type="number" step="any" min="0" inputmode="decimal" placeholder="0.00">
          </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="button" class="btn btn-green btn-sm" id="nr-save-add">Save &amp; Add to ${isQuote ? 'Quote' : 'Invoice'}</button>
          <button type="button" class="btn btn-outline btn-sm" id="nr-save-only">Save Rate Only</button>
        </div>
      </div>
      <div class="rates-drawer-list" id="doc-rates-list"></div>
    </div>

    <div class="line-items" id="line-items"></div>

    <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap;border-top:1px solid var(--plaster-200);padding-top:12px">
      <label style="font-size:0.88rem;font-weight:600;display:flex;align-items:center;gap:6px">
        <input type="checkbox" id="doc-vat-on" ${defaultVat > 0 ? 'checked' : ''}> Add VAT (${defaultVat > 0 ? defaultVat : (s.vat_rate || 20)}%)
      </label>
      <div style="text-align:right">
        <div style="font-size:0.86rem;color:var(--ink-500)">Subtotal: <span id="sum-sub">£0.00</span> &bull; VAT: <span id="sum-vat">£0.00</span></div>
        <div style="font-size:1.35rem;font-family:var(--font-serif);font-weight:700;color:var(--green-950)">Total: <span id="sum-tot">£0.00</span></div>
      </div>
    </div>

    ${!isQuote ? `
    <div class="inline-bank-box">
      <div class="inline-bank-head">
        <strong>Bank Details (shown on this invoice)</strong>
        <button type="button" class="btn btn-outline btn-sm" id="doc-bank-toggle">${hasSavedBank ? 'Edit Bank Details' : 'Hide'}</button>
      </div>
      <div class="inline-bank-summary" id="doc-bank-summary" ${hasSavedBank ? '' : 'hidden'}>
        ${esc(s.bank_name || 'Bank')} &bull; ${esc(s.account_name || 'John Kildunne')} &bull; Sort: <strong>${esc(s.sort_code || '—')}</strong> &bull; Acc: <strong>${esc(s.account_number || '—')}</strong>
      </div>
      <div class="inline-bank-fields" id="doc-bank-fields" ${hasSavedBank ? 'hidden' : ''}>
        <div class="form-row">
          <div class="field"><label>Bank Name</label><input id="doc-bank-name" placeholder="e.g. Lloyds / NatWest / Monzo" value="${esc(s.bank_name || '')}"></div>
          <div class="field"><label>Account Name</label><input id="doc-acc-name" placeholder="John Kildunne" value="${esc(s.account_name || '')}"></div>
        </div>
        <div class="form-row">
          <div class="field" style="margin-bottom:0"><label>Sort Code</label><input id="doc-sort-code" placeholder="00-00-00" value="${esc(s.sort_code || '')}"></div>
          <div class="field" style="margin-bottom:0"><label>Account Number</label><input id="doc-acc-num" placeholder="12345678" value="${esc(s.account_number || '')}"></div>
        </div>
      </div>
    </div>` : `
    <div class="doc-before-box">
      <strong>Before Photos (for this quote)</strong>
      ${beforePhotos.length ? `
      <div class="jphoto-row" id="doc-before-existing" style="margin-bottom:10px">
        ${beforePhotos.map(p => {
          const url = p.url || p;
          const thumb = p.thumb_url || url;
          return `<div class="jphoto-tile" ${p.id ? `data-doc-jp="${p.id}"` : ''}>
            <a href="${esc(url)}" target="_blank" rel="noopener"><img src="${esc(thumb)}" alt="Before photo"></a>
            ${p.id ? `<div class="jphoto-actions"><button type="button" class="mini-btn danger" data-doc-jp-del="${p.id}" title="Delete">&times;</button></div>` : ''}
          </div>`;
        }).join('')}
      </div>` : ''}
      <div class="field" style="margin-bottom:0">
        <label>Take or Add Before Photos</label>
        <input type="file" id="doc-before-photos" accept="image/*" multiple>
      </div>
    </div>`}

    <div class="field" style="margin-top:12px"><label>Notes</label><textarea id="doc-notes" rows="2">${esc(existing?.notes || (isQuote ? '' : (s.invoice_notes || '')))}</textarea></div>`;

  const existingActions = existing ? `
    <div class="doc-modal-secondary-row">
      ${isQuote
        ? (existing.invoice_id
          ? `<button type="button" class="btn btn-primary btn-sm" id="doc-open-inv-btn">Open Invoice (${esc(existing.invoice_number || 'View')})</button>`
          : `<button type="button" class="btn btn-primary btn-sm" id="doc-to-invoice-btn">Work Complete &rarr; Turn into Invoice</button>`)
        : ''}
      <button type="button" class="btn btn-danger btn-sm" id="doc-delete-btn">Delete ${isQuote ? 'Quote' : 'Invoice'}</button>
    </div>` : '';

  openModal(
    `${existing ? 'Edit' : 'New'} ${isQuote ? 'Quote' : 'Invoice'}${existing ? ' — ' + (isQuote ? existing.quote_number : existing.invoice_number) : ''}`,
    bodyHtml,
    `${existingActions}
     <button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button>
     <button class="btn btn-outline" id="doc-save-pdf-btn">Save &amp; PDF</button>
     <button class="btn btn-green" id="doc-save-btn">Save ${isQuote ? 'Quote' : 'Invoice'}</button>
     <button class="btn btn-primary" id="doc-save-send-btn">Save &amp; Email</button>`
  );

  const fillDocCust = c => {
    if (!c) return;
    document.getElementById('doc-name').value = c.name || '';
    document.getElementById('doc-email').value = c.email || '';
    document.getElementById('doc-phone').value = c.phone || '';
    document.getElementById('doc-addr').value = [c.address, c.postcode].filter(Boolean).join(', ');
  };
  document.getElementById('doc-cust-pick').onchange = e => {
    fillDocCust(state.customers.find(x => x.id === Number(e.target.value)));
  };
  document.getElementById('doc-phone-pick').onclick = () => pickPhoneContact(c => {
    fillDocCust(c);
    toast('Loaded from phone contacts!');
  });

  if (!isQuote) {
    const toggleBtn = document.getElementById('doc-bank-toggle');
    const fieldsEl = document.getElementById('doc-bank-fields');
    const summaryEl = document.getElementById('doc-bank-summary');
    toggleBtn?.addEventListener('click', () => {
      const opening = fieldsEl.hidden;
      fieldsEl.hidden = !opening;
      if (summaryEl) summaryEl.hidden = opening;
      toggleBtn.textContent = opening ? 'Hide' : 'Edit Bank Details';
    });
  } else {
    document.querySelectorAll('[data-doc-jp-del]').forEach(btn => {
      btn.onclick = async () => {
        if (!confirm('Delete this before photo?')) return;
        try {
          await api('admin/job-photos/' + btn.dataset.docJpDel, { method: 'DELETE' });
          btn.closest('.jphoto-tile')?.remove();
          toast('Before photo deleted');
        } catch (e) { toast(e.message); }
      };
    });
  }

  const itemsWrap = document.getElementById('line-items');
  const recalc = () => {
    let sub = 0;
    itemsWrap.querySelectorAll('.line-row').forEach(r => {
      const q = Number(r.querySelector('.li-qty').value) || 0;
      const rate = Number(r.querySelector('.li-rate').value) || 0;
      const t = Math.round(q * rate * 100) / 100;
      sub += t;
      r.querySelector('.line-total').textContent = money(t);
    });
    const vr = document.getElementById('doc-vat-on').checked ? (Number(s.vat_rate) || 20) : 0;
    const vat = Math.round(sub * vr) / 100;
    document.getElementById('sum-sub').textContent = money(sub);
    document.getElementById('sum-vat').textContent = money(vat);
    document.getElementById('sum-tot').textContent = money(sub + vat);
  };

  const renderRatePicker = () => {
    const picker = document.getElementById('pl-picker');
    if (!picker) return;
    const pl = getPriceList();
    picker.innerHTML = `<option value="">+ Add from saved rates…</option>`
      + pl.map((p, idx) => `<option value="${idx}">${esc(p.description)} (${money(p.rate)}/${esc(p.unit)})</option>`).join('');
  };

  const renderRatesDrawerList = () => {
    const listEl = document.getElementById('doc-rates-list');
    if (!listEl) return;
    const pl = getPriceList();
    if (!pl.length) {
      listEl.innerHTML = '<div style="font-size:0.84rem;color:var(--ink-500);padding:8px 0">No saved rates yet. Add your first rate above.</div>';
      return;
    }
    listEl.innerHTML = pl.map(p => {
      const uList = UNITS.includes(p.unit) ? UNITS : [p.unit, ...UNITS];
      const rVal = Number(p.rate || 0);
      return `
      <div class="rate-edit-row" data-rate-id="${p.id}">
        <div class="rate-edit-info" style="width:100%">
          <input type="text" class="rate-edit-desc" value="${esc(p.description)}" aria-label="Description for ${esc(p.description)}">
        </div>
        <div class="rate-edit-controls">
          <select class="rate-edit-unit" aria-label="Unit for ${esc(p.description)}">${uList.map(u => `<option value="${esc(u)}" ${p.unit === u ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select>
          <input type="number" step="any" min="0" inputmode="decimal" class="rate-edit-val" value="${rVal > 0 ? rVal.toFixed(2) : ''}" placeholder="0.00" aria-label="Rate for ${esc(p.description)}">
          <button type="button" class="btn btn-green btn-sm rate-use-btn">+ Use</button>
          <button type="button" class="btn btn-outline btn-sm rate-save-btn">Save</button>
          <button type="button" class="btn btn-danger btn-sm rate-del-btn" title="Delete rate">&times;</button>
        </div>
      </div>`;
    }).join('');

    listEl.querySelectorAll('.rate-edit-row').forEach(rowEl => {
      const id = Number(rowEl.dataset.rateId);
      const getItem = () => getPriceList().find(x => Number(x.id) === id);
      const descEl = rowEl.querySelector('.rate-edit-desc');
      const unitEl = rowEl.querySelector('.rate-edit-unit');
      const valEl = rowEl.querySelector('.rate-edit-val');
      valEl.addEventListener('focus', () => valEl.select());

      rowEl.querySelector('.rate-use-btn').onclick = () => {
        const it = getItem();
        if (!it) return;
        const rateVal = Number(valEl.value);
        addRow({ description: descEl.value.trim() || it.description, qty: 1, unit: unitEl.value || it.unit, unit_rate: Number.isFinite(rateVal) && valEl.value !== '' ? rateVal : it.rate });
        toast(`Added "${descEl.value.trim() || it.description}"`);
      };
      rowEl.querySelector('.rate-save-btn').onclick = async () => {
        const description = descEl.value.trim();
        const unit = unitEl.value;
        const rateVal = Math.max(0, Number(valEl.value) || 0);
        if (!description) return toast('Enter a rate description first.');
        try {
          const res = await api(`admin/price-list/${id}`, { method: 'POST', body: { description, unit, rate: rateVal } });
          setPriceList(res.price_list);
          renderRatePicker();
          renderRatesDrawerList();
          toast('Rate updated!');
        } catch (e) { toast(e.message); }
      };
      rowEl.querySelector('.rate-del-btn').onclick = async () => {
        const it = getItem();
        if (!confirm(`Delete saved rate "${it ? it.description : ''}"?`)) return;
        try {
          const res = await api(`admin/price-list/${id}/delete`, { method: 'POST' });
          setPriceList(res.price_list);
          renderRatePicker();
          renderRatesDrawerList();
          toast('Rate deleted');
        } catch (e) { toast(e.message); }
      };
    });
  };

  const addRow = (it = { description: '', qty: 1, unit: 'm²', unit_rate: 0 }) => {
    const unitList = UNITS.includes(it.unit) ? UNITS : [it.unit, ...UNITS];
    const rateVal = Number(it.unit_rate);
    const rateAttr = rateVal > 0 ? esc(it.unit_rate) : '';
    const row = document.createElement('div');
    row.className = 'line-row';
    row.innerHTML = `
      <div class="line-row-desc">
        <label>Description</label>
        <input class="li-desc" placeholder="Description of work" value="${esc(it.description)}">
      </div>
      <div class="line-row-nums">
        <div class="li-cell">
          <label>Qty</label>
          <input class="li-qty" type="number" step="any" min="0" inputmode="decimal" value="${esc(it.qty)}">
        </div>
        <div class="li-cell">
          <label>Unit</label>
          <select class="li-unit">${unitList.map(u => `<option ${it.unit === u ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select>
        </div>
        <div class="li-cell">
          <label>Rate (£)</label>
          <input class="li-rate" type="number" step="any" min="0" inputmode="decimal" placeholder="0.00" value="${rateAttr}">
        </div>
        <div class="li-cell li-cell-total">
          <label>Line Total</label>
          <div class="line-total">£0.00</div>
        </div>
      </div>
      <div class="line-row-foot">
        <button type="button" class="btn btn-outline btn-sm li-save-rate">&#9733; Save to Rates</button>
        <button type="button" class="btn btn-danger btn-sm li-del">Remove</button>
      </div>`;
    row.querySelectorAll('.li-qty, .li-rate, .li-unit').forEach(el => {
      el.addEventListener('input', recalc);
      el.addEventListener('change', recalc);
    });
    row.querySelectorAll('.li-qty, .li-rate').forEach(el => {
      el.addEventListener('focus', () => el.select());
    });
    row.querySelector('.li-del').onclick = () => { row.remove(); recalc(); };
    row.querySelector('.li-save-rate').onclick = async () => {
      const desc = row.querySelector('.li-desc').value.trim();
      const unit = row.querySelector('.li-unit').value;
      const rate = Math.max(0, Number(row.querySelector('.li-rate').value) || 0);
      if (!desc) return toast('Enter a work description first.');
      try {
        const res = await api('admin/price-list/add', { method: 'POST', body: { description: desc, unit, rate } });
        setPriceList(res.price_list);
        renderRatePicker();
        renderRatesDrawerList();
        toast(`Saved "${desc}" (${money(rate)}/${unit}) to your Rates!`);
      } catch (e) { toast(e.message); }
    };
    itemsWrap.appendChild(row);
    recalc();
  };

  renderRatePicker();
  renderRatesDrawerList();
  items.forEach(addRow);

  const ratesDrawer = document.getElementById('doc-rates-drawer');
  document.getElementById('doc-manage-rates-btn').onclick = () => {
    ratesDrawer.hidden = !ratesDrawer.hidden;
    if (!ratesDrawer.hidden) renderRatesDrawerList();
  };
  document.getElementById('doc-rates-close').onclick = () => { ratesDrawer.hidden = true; };
  document.getElementById('doc-open-rates-page-btn')?.addEventListener('click', () => {
    if (!confirm('Leave this form and open the full Rates section? (Unsaved changes here will be lost.)')) return;
    closeModal();
    switchTab('rates');
  });

  const addNewRate = async (alsoAddLine) => {
    const desc = document.getElementById('nr-desc').value.trim();
    const unit = document.getElementById('nr-unit').value;
    const rate = Math.max(0, Number(document.getElementById('nr-rate').value) || 0);
    if (!desc) return toast('Enter a rate name / description.');
    try {
      const res = await api('admin/price-list/add', { method: 'POST', body: { description: desc, unit, rate } });
      setPriceList(res.price_list);
      renderRatePicker();
      renderRatesDrawerList();
      document.getElementById('nr-desc').value = '';
      document.getElementById('nr-rate').value = '';
      if (alsoAddLine) {
        addRow({ description: desc, qty: 1, unit, unit_rate: rate });
        toast(`Saved & added "${desc}" (${money(rate)}/${unit})!`);
      } else {
        toast(`Saved rate "${desc}" (${money(rate)}/${unit})!`);
      }
    } catch (e) { toast(e.message); }
  };
  document.getElementById('nr-save-add').onclick = () => addNewRate(true);
  document.getElementById('nr-save-only').onclick = () => addNewRate(false);

  document.getElementById('doc-vat-on').addEventListener('change', recalc);
  document.getElementById('add-line-btn').onclick = () => addRow({ description: '', qty: 1, unit: 'item', unit_rate: 0 });
  document.getElementById('pl-picker').onchange = e => {
    if (e.target.value === '') return;
    const p = getPriceList()[Number(e.target.value)];
    if (p) addRow({ description: p.description, qty: 1, unit: p.unit, unit_rate: p.rate });
    e.target.value = '';
  };

  const collectDocPayload = () => {
    const lineItems = [...itemsWrap.querySelectorAll('.line-row')].map(r => ({
      description: r.querySelector('.li-desc').value.trim(),
      qty: Number(r.querySelector('.li-qty').value) || 0,
      unit: r.querySelector('.li-unit').value,
      unit_rate: Number(r.querySelector('.li-rate').value) || 0,
    })).filter(i => i.description !== '');
    const vr = document.getElementById('doc-vat-on').checked ? (Number(s.vat_rate) || 20) : 0;

    let bankPayload;
    if (!isQuote) {
      bankPayload = {
        bank_name: document.getElementById('doc-bank-name')?.value.trim() ?? '',
        account_name: document.getElementById('doc-acc-name')?.value.trim() ?? '',
        sort_code: document.getElementById('doc-sort-code')?.value.trim() ?? '',
        account_number: document.getElementById('doc-acc-num')?.value.trim() ?? '',
      };
    }

    return {
      bankPayload,
      payload: {
        id: existing?.id || 0,
        booking_id: existing?.booking_id || fromBooking?.id || null,
        quote_id: existing?.quote_id || null,
        invoice_number: !isQuote ? (document.getElementById('doc-inv-num')?.value.trim() || '') : undefined,
        bank_details: bankPayload,
        customer_name: document.getElementById('doc-name').value.trim(),
        customer_email: document.getElementById('doc-email').value.trim(),
        customer_phone: document.getElementById('doc-phone').value.trim(),
        customer_addr: document.getElementById('doc-addr').value.trim(),
        job_title: document.getElementById('doc-title').value.trim(),
        issue_date: document.getElementById('doc-issue').value,
        valid_until: isQuote ? document.getElementById('doc-due').value : undefined,
        due_date: !isQuote ? document.getElementById('doc-due').value : undefined,
        work_date: isQuote ? (document.getElementById('doc-work-date')?.value || '') : undefined,
        work_end_date: isQuote ? (document.getElementById('doc-work-end')?.value || '') : undefined,
        vat_rate: vr,
        notes: document.getElementById('doc-notes').value,
        items: lineItems,
      },
    };
  };

  const saveDoc = async (mode = 'save') => {
    const { bankPayload, payload } = collectDocPayload();
    try {
      const endpoint = isQuote ? 'admin/quotes' : 'admin/invoices';
      const saved = await api(endpoint, { method: 'POST', body: payload });
      if (!isQuote && bankPayload && state.settingsData?.settings) {
        Object.assign(state.settingsData.settings, bankPayload);
      }
      const rec = isQuote ? saved.quote : saved.invoice;
      if (isQuote) {
        const bpInput = document.getElementById('doc-before-photos');
        if (bpInput && bpInput.files && bpInput.files.length > 0) {
          const fd = new FormData();
          fd.append('quote_id', String(rec.id));
          if (rec.booking_id || fromBooking?.id) fd.append('booking_id', String(rec.booking_id || fromBooking.id));
          fd.append('phase', 'before');
          fd.append('caption', `Before quote ${rec.quote_number}`);
          for (const f of bpInput.files) fd.append('photos[]', f);
          try {
            await api('admin/job-photos', { method: 'POST', body: fd });
          } catch (pe) {
            toast('Quote saved, photo upload error: ' + pe.message);
          }
        }
      }
      if (mode === 'convert' && isQuote) {
        const conv = await api(`admin/quotes/${rec.id}/to-invoice`, { method: 'POST' });
        closeModal();
        toast(conv.already_exists ? `Opened existing invoice ${conv.invoice.invoice_number}` : `Created invoice ${conv.invoice.invoice_number}!`);
        await switchTab('invoices');
        setTimeout(() => openDocModal('invoice', conv.invoice), 150);
        return;
      }
      if (mode === 'send') {
        const mailRes = await api(`${endpoint}/${rec.id}/send`, { method: 'POST' });
        toast(mailRes.mail?.message || `${isQuote ? 'Quote' : 'Invoice'} sent!`);
      } else if (mode === 'pdf') {
        if (rec.pdf_url) {
          const fname = `${isQuote ? 'Quote' : 'Invoice'}-${isQuote ? rec.quote_number : rec.invoice_number}.pdf`;
          triggerDownload(rec.pdf_url, fname);
        }
        toast(`${isQuote ? 'Quote' : 'Invoice'} saved & PDF downloaded!`);
      } else {
        if (isQuote && !payload.work_date) {
          toast('Quote saved! Schedule it anytime at the bottom of Calendar.');
        } else {
          toast(`${isQuote ? 'Quote' : 'Invoice'} saved!`);
        }
      }
      closeModal();
      if (state.tab === 'calendar') {
        renderCalendar(document.getElementById('main-content'));
      } else {
        switchTab(isQuote ? 'quotes' : 'invoices');
      }
    } catch (e) { toast(e.message); }
  };

  document.getElementById('doc-save-btn').onclick = () => saveDoc('save');
  document.getElementById('doc-save-pdf-btn').onclick = () => saveDoc('pdf');
  document.getElementById('doc-save-send-btn').onclick = () => saveDoc('send');

  document.getElementById('doc-to-invoice-btn')?.addEventListener('click', () => {
    if (!confirm(`Save changes, mark work complete, and turn quote ${existing.quote_number} into an invoice?`)) return;
    saveDoc('convert');
  });
  document.getElementById('doc-open-inv-btn')?.addEventListener('click', async () => {
    const invId = Number(existing.invoice_id);
    closeModal();
    await switchTab('invoices');
    const inv = state.invoices.find(x => x.id === invId);
    if (inv) setTimeout(() => openDocModal('invoice', inv), 120);
  });
  document.getElementById('doc-delete-btn')?.addEventListener('click', async () => {
    const num = isQuote ? existing.quote_number : existing.invoice_number;
    if (!confirm(`Delete ${isQuote ? 'quote' : 'invoice'} ${num}? This cannot be undone.`)) return;
    try {
      await api(`${isQuote ? 'admin/quotes' : 'admin/invoices'}/${existing.id}`, { method: 'DELETE' });
      closeModal();
      toast(`${isQuote ? 'Quote' : 'Invoice'} deleted`);
      if (state.tab === 'calendar') renderCalendar(document.getElementById('main-content'));
      else switchTab(isQuote ? 'quotes' : 'invoices');
    } catch (e) { toast(e.message); }
  });
}

/* ---------- 4b. Reports & Interactive Slicers ---------- */

function getRangeBounds(range, customFrom = '', customTo = '') {
  const now = new Date();
  const y = now.getFullYear();
  const m = now.getMonth(); // 0-based
  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

  if (range === 'this_month') {
    return { from: iso(new Date(y, m, 1)), to: iso(new Date(y, m + 1, 0)) };
  }
  if (range === 'last_month') {
    return { from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) };
  }
  if (range === 'this_quarter') {
    const qStart = Math.floor(m / 3) * 3;
    return { from: iso(new Date(y, qStart, 1)), to: iso(new Date(y, qStart + 3, 0)) };
  }
  if (range === 'tax_year') {
    const startYear = (m > 3 || (m === 3 && now.getDate() >= 6)) ? y : y - 1;
    return { from: `${startYear}-04-06`, to: `${startYear + 1}-04-05` };
  }
  if (range === 'last_tax_year') {
    const startYear = ((m > 3 || (m === 3 && now.getDate() >= 6)) ? y : y - 1) - 1;
    return { from: `${startYear}-04-06`, to: `${startYear + 1}-04-05` };
  }
  if (range === 'this_year') {
    return { from: `${y}-01-01`, to: `${y}-12-31` };
  }
  if (range === 'custom') {
    return { from: customFrom || '', to: customTo || '' };
  }
  return { from: '', to: '' };
}

function downloadCsvFile(filename, csvContent) {
  if (isAndroidApp() && typeof window.JKPAndroid.downloadCsv === 'function') {
    window.JKPAndroid.downloadCsv(filename, csvContent);
    toast('Preparing CSV to save or share…');
    return;
  }
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function renderReports(main, useCache = false) {
  const data = (useCache && state.reportsData) ? state.reportsData : await api('admin/reports');
  state.reportsData = data;
  const sl = state.reportSlicers;

  const DATE_PRESETS = [
    ['all', 'All Time'],
    ['this_month', 'This Month'],
    ['last_month', 'Last Month'],
    ['this_quarter', 'This Quarter'],
    ['tax_year', 'UK Tax Year'],
    ['last_tax_year', 'Last Tax Year'],
    ['this_year', 'This Year'],
    ['custom', 'Custom'],
  ];

  const STATUS_PRESETS = [
    ['all', 'All'],
    ['paid', 'Paid'],
    ['unpaid', 'Unpaid / Part Paid'],
    ['overdue', 'Overdue'],
    ['quoted', 'Quoted'],
    ['booked', 'Booked / Done'],
  ];

  const METHODS = ['Bank transfer', 'Cash', 'Card', 'Cheque'];

  const activeCount = () => {
    let n = 0;
    if (sl.range !== 'all') n++;
    if (sl.service !== 'all') n++;
    if (sl.status !== 'all') n++;
    if (sl.customer !== 'all') n++;
    if (sl.method !== 'all') n++;
    return n;
  };

  const inBounds = (dateStr, bounds) => {
    if (!bounds.from && !bounds.to) return true;
    const d = String(dateStr || '').slice(0, 10);
    if (!d) return false;
    if (bounds.from && d < bounds.from) return false;
    if (bounds.to && d > bounds.to) return false;
    return true;
  };

  const computeFiltered = () => {
    const bounds = getRangeBounds(sl.range, sl.from, sl.to);
    const invs = (data.invoices || []).filter(inv => {
      if (!inBounds(inv.issue_date || inv.created_at, bounds)) return false;
      if (sl.service !== 'all' && inv.service_type !== sl.service) return false;
      if (sl.customer !== 'all' && inv.customer_name !== sl.customer) return false;
      if (sl.method !== 'all' && !(inv.payment_methods || []).includes(sl.method)) return false;
      if (sl.status === 'paid' && inv.computed_status !== 'paid') return false;
      if (sl.status === 'unpaid' && !['unpaid', 'part_paid'].includes(inv.computed_status)) return false;
      if (sl.status === 'overdue' && inv.computed_status !== 'overdue') return false;
      if (sl.status === 'quoted' || sl.status === 'booked') return false;
      return true;
    });

    const quotes = (data.quotes || []).filter(q => {
      if (!inBounds(q.issue_date || q.created_at, bounds)) return false;
      if (sl.service !== 'all' && q.service_type !== sl.service) return false;
      if (sl.customer !== 'all' && q.customer_name !== sl.customer) return false;
      if (sl.method !== 'all') return false;
      if (['paid', 'unpaid', 'overdue', 'booked'].includes(sl.status)) return false;
      return true;
    });

    const bookings = (data.bookings || []).filter(b => {
      if (!inBounds(b.work_date || b.preferred_date || b.created_at, bounds)) return false;
      if (sl.service !== 'all' && b.service_type !== sl.service) return false;
      if (sl.customer !== 'all' && b.customer_name !== sl.customer) return false;
      if (sl.method !== 'all') return false;
      if (sl.status === 'booked' && !['booked', 'completed', 'invoiced', 'paid'].includes(b.status)) return false;
      if (['paid', 'unpaid', 'overdue', 'quoted'].includes(sl.status)) return false;
      return true;
    });

    const payments = (data.payments || []).filter(p => {
      if (!inBounds(p.paid_date || p.created_at, bounds)) return false;
      if (sl.service !== 'all' && p.service_type !== sl.service) return false;
      if (sl.customer !== 'all' && p.customer_name !== sl.customer) return false;
      if (sl.method !== 'all' && p.method !== sl.method) return false;
      if (sl.status === 'unpaid' || sl.status === 'overdue' || sl.status === 'quoted' || sl.status === 'booked') return false;
      return true;
    });

    return { bounds, invs, quotes, bookings, payments };
  };

  let lastFilteredInvs = [];

  const drawResults = () => {
    const { invs, quotes, bookings, payments } = computeFiltered();
    lastFilteredInvs = invs;

    const totalInvoiced = invs.reduce((s, i) => s + (Number(i.total) || 0), 0);
    const totalCollected = payments.reduce((s, p) => s + (Number(p.amount) || 0), 0);
    const totalOwed = invs.reduce((s, i) => s + (Number(i.balance) || 0), 0);
    const overdueList = invs.filter(i => i.computed_status === 'overdue');
    const overdueVal = overdueList.reduce((s, i) => s + (Number(i.balance) || 0), 0);
    const totalQuoted = quotes.reduce((s, q) => s + (Number(q.total) || 0), 0);
    const acceptedQuotes = quotes.filter(q => q.status === 'accepted' || q.accepted_at).length;
    const convPct = quotes.length > 0 ? Math.round((acceptedQuotes / quotes.length) * 100) : 0;

    // Monthly Revenue map
    const monthMap = {};
    const ensureM = ym => {
      if (!monthMap[ym]) monthMap[ym] = { ym, invoiced: 0, paid: 0 };
      return monthMap[ym];
    };
    invs.forEach(i => {
      const ym = String(i.issue_date || i.created_at || '').slice(0, 7);
      if (ym.length === 7) ensureM(ym).invoiced += Number(i.total) || 0;
    });
    payments.forEach(p => {
      const ym = String(p.paid_date || p.created_at || '').slice(0, 7);
      if (ym.length === 7) ensureM(ym).paid += Number(p.amount) || 0;
    });
    const months = Object.values(monthMap).sort((a, b) => a.ym.localeCompare(b.ym)).slice(-8);
    const maxMonthVal = Math.max(1, ...months.flatMap(m => [m.invoiced, m.paid]));
    const fmtMonthShort = ym => {
      const [yy, mm] = ym.split('-').map(Number);
      return new Date(yy, mm - 1, 1).toLocaleDateString('en-GB', { month: 'short', year: '2-digit' });
    };

    // Revenue by Service
    const svcMap = {};
    invs.forEach(i => {
      const k = i.service_type || 'Plastering';
      svcMap[k] = (svcMap[k] || 0) + (Number(i.total) || 0);
    });
    if (sl.status === 'quoted') {
      quotes.forEach(q => {
        const k = q.service_type || 'Plastering';
        svcMap[k] = (svcMap[k] || 0) + (Number(q.total) || 0);
      });
    } else if (sl.status === 'booked') {
      bookings.forEach(b => {
        const k = b.service_type || 'Plastering';
        svcMap[k] = (svcMap[k] || 0) + (Number(b.quoted_amount) || 0);
      });
    }
    const svcRows = Object.entries(svcMap).sort((a, b) => b[1] - a[1]);
    const maxSvcVal = Math.max(1, ...svcRows.map(r => r[1]));

    // Payments by Method
    const methMap = {};
    payments.forEach(p => {
      const k = p.method || 'Bank transfer';
      methMap[k] = (methMap[k] || 0) + (Number(p.amount) || 0);
    });
    const methRows = Object.entries(methMap).sort((a, b) => b[1] - a[1]);
    const maxMethVal = Math.max(1, ...methRows.map(r => r[1]));

    // Top Customers
    const custMap = {};
    invs.forEach(i => {
      const k = i.customer_name || 'Unknown';
      if (!custMap[k]) custMap[k] = { name: k, total: 0, owed: 0, count: 0 };
      custMap[k].total += Number(i.total) || 0;
      custMap[k].owed += Number(i.balance) || 0;
      custMap[k].count += 1;
    });
    const topCusts = Object.values(custMap).sort((a, b) => b.total - a.total).slice(0, 6);

    const cntBadge = document.getElementById('slicer-count-badge');
    if (cntBadge) {
      const c = activeCount();
      cntBadge.textContent = c > 0 ? `${c} active` : 'All data';
      cntBadge.className = `pill ${c > 0 ? 'pill-new' : 'pill-draft'}`;
    }

    const out = document.getElementById('reports-output');
    if (!out) return;
    out.innerHTML = `
      <div class="stats-grid">
        <div class="stat-card"><small>Total Invoiced</small><strong>${money(totalInvoiced)}</strong><span>${invs.length} invoice(s)</span></div>
        <div class="stat-card"><small>Collected / Paid</small><strong>${money(totalCollected)}</strong><span>${payments.length} payment(s)</span></div>
        <div class="stat-card ${overdueList.length ? 'warn' : 'gold'}"><small>Money Owed</small><strong>${money(totalOwed)}</strong><span>${overdueList.length ? `${overdueList.length} overdue (${money(overdueVal)})` : 'Nothing overdue'}</span></div>
        <div class="stat-card gold"><small>Total Quoted</small><strong>${money(totalQuoted)}</strong><span>${quotes.length} quote(s) &bull; ${convPct}% accepted</span></div>
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
          <h2 style="margin:0">Monthly Revenue</h2>
          <div class="cal-legend" style="margin:0">
            <span><i class="cal-swatch" style="background:var(--green-900)"></i>Invoiced</span>
            <span><i class="cal-swatch" style="background:var(--gold-500)"></i>Collected</span>
          </div>
        </div>
        ${months.length ? `
          <div class="report-chart">
            ${months.map(m => {
              const invH = Math.max(4, Math.round((m.invoiced / maxMonthVal) * 100));
              const paidH = Math.max(m.paid > 0 ? 4 : 0, Math.round((m.paid / maxMonthVal) * 100));
              return `
                <div class="chart-col">
                  <div class="chart-val">${moneyShort(Math.max(m.invoiced, m.paid))}</div>
                  <div class="chart-bars">
                    <div class="bar-inv" style="height:${invH}%" title="Invoiced: ${money(m.invoiced)}"></div>
                    <div class="bar-paid" style="height:${paidH}%" title="Collected: ${money(m.paid)}"></div>
                  </div>
                  <div class="chart-lbl">${esc(fmtMonthShort(m.ym))}</div>
                </div>`;
            }).join('')}
          </div>` : '<div class="empty-state" style="padding:18px">No invoices or payments in this slicer range.</div>'}
      </div>

      <div class="report-two-col">
        <div class="panel">
          <h2 style="margin-bottom:6px">Revenue by Service</h2>
          <p style="font-size:0.78rem;color:var(--ink-500);margin:0 0 12px">Tap a bar to slice the whole report by that service.</p>
          ${svcRows.length ? `
            <div class="hbar-list">
              ${svcRows.map(([name, val]) => `
                <button type="button" class="hbar-row ${sl.service === name ? 'active' : ''}" data-slice-svc="${esc(name)}">
                  <div class="hbar-meta"><strong>${esc(name)}</strong><span>${money(val)}</span></div>
                  <div class="hbar-track"><div class="hbar-fill" style="width:${Math.max(4, Math.round((val / maxSvcVal) * 100))}%"></div></div>
                </button>`).join('')}
            </div>` : '<div class="empty-state" style="padding:14px">No service revenue matches.</div>'}
        </div>

        <div class="panel">
          <h2 style="margin-bottom:6px">Payments by Method</h2>
          <p style="font-size:0.78rem;color:var(--ink-500);margin:0 0 12px">Tap a method to slice by payment type.</p>
          ${methRows.length ? `
            <div class="hbar-list">
              ${methRows.map(([name, val]) => `
                <button type="button" class="hbar-row ${sl.method === name ? 'active' : ''}" data-slice-method="${esc(name)}">
                  <div class="hbar-meta"><strong>${esc(name)}</strong><span>${money(val)}</span></div>
                  <div class="hbar-track"><div class="hbar-fill gold" style="width:${Math.max(4, Math.round((val / maxMethVal) * 100))}%"></div></div>
                </button>`).join('')}
            </div>` : '<div class="empty-state" style="padding:14px">No recorded payments match.</div>'}
        </div>
      </div>

      <div class="panel">
        <h2 style="margin-bottom:6px">Top Customers</h2>
        <p style="font-size:0.78rem;color:var(--ink-500);margin:0 0 10px">Tap any customer to slice the report to them.</p>
        ${topCusts.length ? `
          <div class="top-cust-list">
            ${topCusts.map((c, idx) => `
              <button type="button" class="top-cust-row ${sl.customer === c.name ? 'active' : ''}" data-slice-cust="${esc(c.name)}">
                <span class="top-rank">${idx + 1}</span>
                <span class="top-cust-info"><strong>${esc(c.name)}</strong><small>${c.count} invoice(s)${c.owed > 0.004 ? ' · ' + money(c.owed) + ' owed' : ''}</small></span>
                <strong class="top-cust-val">${money(c.total)}</strong>
              </button>`).join('')}
          </div>` : '<div class="empty-state" style="padding:14px">No customer invoices match.</div>'}
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
          <h2 style="margin:0">Filtered Invoices (${invs.length})</h2>
          <button type="button" class="btn btn-outline btn-sm" id="rep-export-btn2">Export CSV</button>
        </div>
        ${invs.length ? `
          <div class="table-wrap"><table class="data">
            <thead><tr><th>Invoice #</th><th>Customer</th><th>Service</th><th>Issued</th><th class="num">Total</th><th class="num">Balance</th><th>Status</th><th class="num">Docs</th></tr></thead>
            <tbody>${invs.map(inv => `
              <tr>
                <td><strong>${esc(inv.invoice_number)}</strong></td>
                <td>${esc(inv.customer_name)}</td>
                <td>${esc(inv.service_type)}</td>
                <td>${esc(inv.issue_date)}</td>
                <td class="num">${money(inv.total)}</td>
                <td class="num"><strong>${money(inv.balance)}</strong></td>
                <td><span class="pill pill-${esc(inv.computed_status)}">${esc(statusLabel(inv.computed_status))}</span></td>
                <td class="num">
                  <div style="display:flex;gap:4px;justify-content:flex-end">
                    <a class="btn btn-outline btn-sm" target="_blank" href="${esc(inv.view_url)}">View</a>
                    <a class="btn btn-outline btn-sm" href="${esc(inv.pdf_url)}" download="Invoice-${esc(inv.invoice_number)}.pdf">PDF</a>
                  </div>
                </td>
              </tr>`).join('')}
            </tbody>
          </table></div>` : '<div class="empty-state" style="padding:18px">No invoices match the current slicers. Try tapping <strong>Reset Slicers</strong> above.</div>'}
      </div>`;

    out.querySelectorAll('[data-slice-svc]').forEach(btn => {
      btn.onclick = () => {
        const val = btn.dataset.sliceSvc;
        sl.service = sl.service === val ? 'all' : val;
        renderReports(main, true);
      };
    });
    out.querySelectorAll('[data-slice-method]').forEach(btn => {
      btn.onclick = () => {
        const val = btn.dataset.sliceMethod;
        sl.method = sl.method === val ? 'all' : val;
        renderReports(main, true);
      };
    });
    out.querySelectorAll('[data-slice-cust]').forEach(btn => {
      btn.onclick = () => {
        const val = btn.dataset.sliceCust;
        sl.customer = sl.customer === val ? 'all' : val;
        renderReports(main, true);
      };
    });
    document.getElementById('rep-export-btn2')?.addEventListener('click', exportCsv);
  };

  const exportCsv = () => {
    const csvEsc = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const rows = [
      ['Invoice #', 'Customer', 'Service', 'Job Title', 'Issue Date', 'Due Date', 'Subtotal', 'VAT', 'Total', 'Paid', 'Balance', 'Status', 'Payment Methods'],
      ...lastFilteredInvs.map(i => [
        i.invoice_number, i.customer_name, i.service_type, i.job_title,
        i.issue_date, i.due_date, i.subtotal, i.vat_amount, i.total,
        i.amount_paid, i.balance, i.computed_status, (i.payment_methods || []).join('; '),
      ]),
    ];
    const csv = rows.map(r => r.map(csvEsc).join(',')).join('\r\n');
    const fname = `jkp-report-${new Date().toISOString().slice(0, 10)}.csv`;
    downloadCsvFile(fname, csv);
  };

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Reports &amp; Slicers</h1><p>Slice revenue, quotes, unpaid balances, services, and customers in real time — including UK tax year totals.</p></div>
      <div class="head-actions">
        <button type="button" class="btn btn-outline" id="rep-export-btn">Export Filtered CSV</button>
      </div>
    </div>

    <div class="panel slicers-panel">
      <div class="slicers-head">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <strong style="font-size:0.95rem;color:var(--green-950)">Slicers</strong>
          <span class="pill pill-draft" id="slicer-count-badge">All data</span>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
          <button type="button" class="btn btn-outline btn-sm" id="slicer-reset-btn">Reset Slicers</button>
          <button type="button" class="btn btn-outline btn-sm" id="slicer-toggle-btn">${sl.expanded ? 'Hide Slicers' : 'Show Slicers'}</button>
        </div>
      </div>

      <div id="slicers-body" ${sl.expanded ? '' : 'hidden'}>
        <div class="slicer-group">
          <span class="slicer-label">Date Range</span>
          <div class="slicer-chips">
            ${DATE_PRESETS.map(([k, lbl]) => `<button type="button" class="slicer-chip ${sl.range === k ? 'active' : ''}" data-sl-range="${k}">${lbl}</button>`).join('')}
          </div>
          ${sl.range === 'custom' ? `
            <div class="form-row" style="margin-top:8px">
              <div class="field" style="margin:0"><label>From</label><input type="date" id="sl-from" value="${esc(sl.from)}"></div>
              <div class="field" style="margin:0"><label>To</label><input type="date" id="sl-to" value="${esc(sl.to)}"></div>
            </div>` : ''}
        </div>

        <div class="slicer-group">
          <span class="slicer-label">Status</span>
          <div class="slicer-chips">
            ${STATUS_PRESETS.map(([k, lbl]) => `<button type="button" class="slicer-chip ${sl.status === k ? 'active' : ''}" data-sl-status="${k}">${lbl}</button>`).join('')}
          </div>
        </div>

        <div class="slicer-group">
          <span class="slicer-label">Service Type</span>
          <div class="slicer-chips">
            <button type="button" class="slicer-chip ${sl.service === 'all' ? 'active' : ''}" data-sl-svc="all">All Services</button>
            ${(data.services || []).map(svc => `<button type="button" class="slicer-chip ${sl.service === svc ? 'active' : ''}" data-sl-svc="${esc(svc)}">${esc(svc)}</button>`).join('')}
          </div>
        </div>

        <div class="slicer-group">
          <span class="slicer-label">Payment Method</span>
          <div class="slicer-chips">
            <button type="button" class="slicer-chip ${sl.method === 'all' ? 'active' : ''}" data-sl-method="all">All Methods</button>
            ${METHODS.map(m => `<button type="button" class="slicer-chip ${sl.method === m ? 'active' : ''}" data-sl-method="${esc(m)}">${esc(m)}</button>`).join('')}
          </div>
        </div>

        <div class="slicer-group" style="margin-bottom:0">
          <span class="slicer-label">Customer</span>
          <select id="sl-cust" style="width:100%;max-width:360px;padding:8px 10px;border:1.5px solid var(--plaster-300);border-radius:6px;font-size:0.9rem;background:#fff">
            <option value="all">All Customers</option>
            ${(data.customers || []).map(cn => `<option value="${esc(cn)}" ${sl.customer === cn ? 'selected' : ''}>${esc(cn)}</option>`).join('')}
          </select>
        </div>
      </div>
    </div>

    <div id="reports-output"></div>`;

  document.getElementById('rep-export-btn').onclick = exportCsv;
  document.getElementById('slicer-toggle-btn').onclick = () => {
    sl.expanded = !sl.expanded;
    document.getElementById('slicers-body').hidden = !sl.expanded;
    document.getElementById('slicer-toggle-btn').textContent = sl.expanded ? 'Hide Slicers' : 'Show Slicers';
  };
  document.getElementById('slicer-reset-btn').onclick = () => {
    Object.assign(sl, { range: 'all', from: '', to: '', service: 'all', status: 'all', customer: 'all', method: 'all' });
    renderReports(main, true);
  };
  main.querySelectorAll('[data-sl-range]').forEach(b => b.onclick = () => {
    sl.range = b.dataset.slRange;
    renderReports(main, true);
  });
  document.getElementById('sl-from')?.addEventListener('change', e => { sl.from = e.target.value; drawResults(); });
  document.getElementById('sl-to')?.addEventListener('change', e => { sl.to = e.target.value; drawResults(); });
  main.querySelectorAll('[data-sl-status]').forEach(b => b.onclick = () => {
    sl.status = b.dataset.slStatus;
    main.querySelectorAll('[data-sl-status]').forEach(x => x.classList.toggle('active', x === b));
    drawResults();
  });
  main.querySelectorAll('[data-sl-svc]').forEach(b => b.onclick = () => {
    sl.service = b.dataset.slSvc;
    main.querySelectorAll('[data-sl-svc]').forEach(x => x.classList.toggle('active', x === b));
    drawResults();
  });
  main.querySelectorAll('[data-sl-method]').forEach(b => b.onclick = () => {
    sl.method = b.dataset.slMethod;
    main.querySelectorAll('[data-sl-method]').forEach(x => x.classList.toggle('active', x === b));
    drawResults();
  });
  document.getElementById('sl-cust').addEventListener('change', e => {
    sl.customer = e.target.value;
    drawResults();
  });

  drawResults();
}

/* ---------- 4c. Website Editor (Reorder, Show/Hide, Edit Copy/Services/FAQs) ---------- */

async function renderWebsiteEditor(main) {
  const res = await api('admin/website');
  const content = JSON.parse(JSON.stringify(res.content));
  state.websiteData = content;

  const draw = () => {
    const sectionsHtml = (content.sections || []).map((sec, idx) => `
      <div class="site-sec-row">
        <div class="site-sec-info">
          <span class="pill ${sec.visible ? 'pill-paid' : 'pill-draft'}">${sec.visible ? 'Shown' : 'Hidden'}</span>
          <strong>${esc(sec.label)}</strong>
        </div>
        <div class="site-sec-actions">
          <button type="button" class="btn btn-outline btn-sm" data-sec-up="${idx}" ${idx === 0 ? 'disabled' : ''} aria-label="Move up">&uarr;</button>
          <button type="button" class="btn btn-outline btn-sm" data-sec-dn="${idx}" ${idx === content.sections.length - 1 ? 'disabled' : ''} aria-label="Move down">&darr;</button>
          <button type="button" class="btn ${sec.visible ? 'btn-outline' : 'btn-green'} btn-sm" data-sec-tog="${idx}">${sec.visible ? 'Hide' : 'Show'}</button>
        </div>
      </div>`).join('');

    const servicesHtml = (content.services || []).map((sv, idx) => `
      <div class="site-edit-card">
        <div class="site-edit-card-head">
          <strong>Service ${idx + 1}</strong>
          <div style="display:flex;gap:4px">
            <button type="button" class="btn btn-outline btn-sm" data-sv-up="${idx}" ${idx === 0 ? 'disabled' : ''}>&uarr;</button>
            <button type="button" class="btn btn-outline btn-sm" data-sv-dn="${idx}" ${idx === content.services.length - 1 ? 'disabled' : ''}>&darr;</button>
            <button type="button" class="btn btn-danger btn-sm" data-sv-del="${idx}">Remove</button>
          </div>
        </div>
        <div class="field"><label>Title</label><input data-sv-title="${idx}" value="${esc(sv.title)}"></div>
        <div class="field" style="margin-bottom:0"><label>Description</label><textarea rows="2" data-sv-desc="${idx}">${esc(sv.description)}</textarea></div>
      </div>`).join('');

    const faqsHtml = (content.faqs || []).map((fq, idx) => `
      <div class="site-edit-card">
        <div class="site-edit-card-head">
          <strong>FAQ ${idx + 1}</strong>
          <button type="button" class="btn btn-danger btn-sm" data-fq-del="${idx}">Remove</button>
        </div>
        <div class="field"><label>Question</label><input data-fq-q="${idx}" value="${esc(fq.q)}"></div>
        <div class="field" style="margin-bottom:0"><label>Answer</label><textarea rows="2" data-fq-a="${idx}">${esc(fq.a)}</textarea></div>
      </div>`).join('');

    main.innerHTML = `
      <div class="page-head">
        <div><h1>Edit Website</h1><p>Rearrange sections, hide or show blocks, post an announcement banner, and update your wording live.</p></div>
        <div class="head-actions">
          <a href="/" target="_blank" rel="noopener" class="btn btn-outline">Open Live Website &#8599;</a>
          <button type="button" class="btn btn-green" id="we-save-top">Save Changes</button>
        </div>
      </div>

      <div class="panel">
        <h2>Page Sections Order &amp; Visibility</h2>
        <p style="font-size:0.86rem;color:var(--ink-500);margin-top:0">Tap &uarr; or &darr; to move sections up or down the homepage and menu, or hide any section temporarily.</p>
        <div class="site-sec-list">${sectionsHtml}</div>
      </div>

      <div class="panel">
        <h2>Top Announcement Banner</h2>
        <label style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:0.9rem;margin-bottom:10px;cursor:pointer">
          <input type="checkbox" id="we-ann-on" ${content.announcement_enabled ? 'checked' : ''}> Show gold banner at top of website
        </label>
        <div class="field" style="margin-bottom:0"><label>Banner Message</label><input id="we-ann-txt" placeholder="e.g. Now booking March &amp; April plastering slots — free quotes!" value="${esc(content.announcement_text || '')}"></div>
      </div>

      <div class="panel">
        <h2>Hero Banner (Top of Site)</h2>
        <div class="field"><label>Eyebrow Line</label><input id="we-hero-eye" value="${esc(content.hero?.eyebrow || '')}"></div>
        <div class="field"><label>Main Headline</label><input id="we-hero-head" value="${esc(content.hero?.headline || '')}"></div>
        <div class="field"><label>Intro Paragraph</label><textarea id="we-hero-lead" rows="3">${esc(content.hero?.lead || '')}</textarea></div>
        <div class="form-row">
          <div class="field"><label>Main Button Text</label><input id="we-hero-cta" value="${esc(content.hero?.cta_primary || '')}"></div>
          <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:0.9rem;cursor:pointer;margin-top:18px">
            <input type="checkbox" id="we-hero-call" ${content.hero?.show_call_btn !== false ? 'checked' : ''}> Show &ldquo;Call John&rdquo; button
          </label>
        </div>
      </div>

      <div class="panel">
        <h2>About John Section</h2>
        <div class="field"><label>Section Heading</label><input id="we-about-head" value="${esc(content.about?.heading || '')}"></div>
        <div class="form-row">
          <div class="field"><label>Crest Card Title</label><input id="we-about-bt" value="${esc(content.about?.badge_title || '')}"></div>
          <div class="field"><label>Crest Card Text</label><input id="we-about-bx" value="${esc(content.about?.badge_text || '')}"></div>
        </div>
        <div class="field"><label>Paragraph 1</label><textarea id="we-about-p1" rows="3">${esc(content.about?.para1 || '')}</textarea></div>
        <div class="field" style="margin-bottom:0"><label>Paragraph 2</label><textarea id="we-about-p2" rows="3">${esc(content.about?.para2 || '')}</textarea></div>
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px">
          <h2 style="margin:0">Services Cards (${(content.services || []).length})</h2>
          <button type="button" class="btn btn-outline btn-sm" id="we-add-svc">+ Add Service</button>
        </div>
        <div class="site-edit-list">${servicesHtml}</div>
      </div>

      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px">
          <h2 style="margin:0">FAQs (${(content.faqs || []).length})</h2>
          <button type="button" class="btn btn-outline btn-sm" id="we-add-faq">+ Add FAQ</button>
        </div>
        <div class="site-edit-list">${faqsHtml}</div>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <button type="button" class="btn btn-green" id="we-save-btn" style="padding:12px 24px;font-size:1rem">Save Website Changes</button>
        <a href="/" target="_blank" rel="noopener" class="btn btn-outline">Open Live Website &#8599;</a>
        <button type="button" class="btn btn-danger" id="we-reset-btn" style="margin-left:auto">Reset to Defaults</button>
      </div>`;

    const syncInputsToContent = () => {
      content.announcement_enabled = !!document.getElementById('we-ann-on')?.checked;
      content.announcement_text = document.getElementById('we-ann-txt')?.value || '';
      content.hero.eyebrow = document.getElementById('we-hero-eye')?.value || '';
      content.hero.headline = document.getElementById('we-hero-head')?.value || '';
      content.hero.lead = document.getElementById('we-hero-lead')?.value || '';
      content.hero.cta_primary = document.getElementById('we-hero-cta')?.value || '';
      content.hero.show_call_btn = !!document.getElementById('we-hero-call')?.checked;
      content.about.heading = document.getElementById('we-about-head')?.value || '';
      content.about.badge_title = document.getElementById('we-about-bt')?.value || '';
      content.about.badge_text = document.getElementById('we-about-bx')?.value || '';
      content.about.para1 = document.getElementById('we-about-p1')?.value || '';
      content.about.para2 = document.getElementById('we-about-p2')?.value || '';
      main.querySelectorAll('[data-sv-title]').forEach(el => {
        const i = Number(el.dataset.svTitle);
        if (content.services[i]) {
          content.services[i].title = el.value;
          content.services[i].service_value = el.value;
        }
      });
      main.querySelectorAll('[data-sv-desc]').forEach(el => {
        const i = Number(el.dataset.svDesc);
        if (content.services[i]) content.services[i].description = el.value;
      });
      main.querySelectorAll('[data-fq-q]').forEach(el => {
        const i = Number(el.dataset.fqQ);
        if (content.faqs[i]) content.faqs[i].q = el.value;
      });
      main.querySelectorAll('[data-fq-a]').forEach(el => {
        const i = Number(el.dataset.fqA);
        if (content.faqs[i]) content.faqs[i].a = el.value;
      });
    };

    const save = async () => {
      syncInputsToContent();
      try {
        await api('admin/website', { method: 'POST', body: content });
        toast('Website updated live!');
      } catch (e) { toast(e.message); }
    };

    document.getElementById('we-save-top').onclick = save;
    document.getElementById('we-save-btn').onclick = save;
    document.getElementById('we-reset-btn').onclick = async () => {
      if (!confirm('Reset all website wording and section order back to defaults?')) return;
      try {
        const r = await api('admin/website/reset', { method: 'POST' });
        Object.assign(content, JSON.parse(JSON.stringify(r.content)));
        draw();
        toast('Website reset to defaults.');
      } catch (e) { toast(e.message); }
    };

    const swap = (arr, i, j) => { const t = arr[i]; arr[i] = arr[j]; arr[j] = t; };
    main.querySelectorAll('[data-sec-up]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      const i = Number(b.dataset.secUp);
      if (i > 0) { swap(content.sections, i, i - 1); draw(); }
    });
    main.querySelectorAll('[data-sec-dn]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      const i = Number(b.dataset.secDn);
      if (i < content.sections.length - 1) { swap(content.sections, i, i + 1); draw(); }
    });
    main.querySelectorAll('[data-sec-tog]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      const i = Number(b.dataset.secTog);
      content.sections[i].visible = !content.sections[i].visible;
      draw();
    });
    main.querySelectorAll('[data-sv-up]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      const i = Number(b.dataset.svUp);
      if (i > 0) { swap(content.services, i, i - 1); draw(); }
    });
    main.querySelectorAll('[data-sv-dn]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      const i = Number(b.dataset.svDn);
      if (i < content.services.length - 1) { swap(content.services, i, i + 1); draw(); }
    });
    main.querySelectorAll('[data-sv-del]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      content.services.splice(Number(b.dataset.svDel), 1);
      draw();
    });
    document.getElementById('we-add-svc').onclick = () => {
      syncInputsToContent();
      content.services.push({ title: 'New Service', description: 'Describe what is included.', service_value: 'New Service' });
      draw();
    };
    main.querySelectorAll('[data-fq-del]').forEach(b => b.onclick = () => {
      syncInputsToContent();
      content.faqs.splice(Number(b.dataset.fqDel), 1);
      draw();
    });
    document.getElementById('we-add-faq').onclick = () => {
      syncInputsToContent();
      content.faqs.push({ q: 'New question?', a: 'Helpful answer here.' });
      draw();
    };
  };

  draw();
}

/* ---------- 5. Gallery Photos (Upload, Google Sync, Hide, DELETE) ---------- */

async function renderGallery(main) {
  const data = await api('admin/photos');
  state.photos = data.photos || [];
  const sampleCount = state.photos.filter(p => p.source === 'sample').length;
  const baCount = state.photos.filter(p => p.has_before).length;

  main.innerHTML = `
    <div class="page-head">
      <div>
        <h1>Gallery Photos</h1>
        <p>Upload interactive <strong>Before &amp; After</strong> sliders or standard work photos, pull from Google Business, hide, or delete any photo.${baCount > 0 ? ` <strong>${baCount}</strong> Before &amp; After slider(s) live.` : ''}</p>
      </div>
      <div class="head-actions">
        <button class="btn btn-green" id="sync-google-photos-btn">Sync from Google Business</button>
        ${sampleCount > 0 ? `<button class="btn btn-danger" id="del-samples-btn">Delete ${sampleCount} Starter Sample(s)</button>` : ''}
      </div>
    </div>

    <div class="panel ba-upload-panel">
      <h2 style="margin-bottom:6px">Upload Before &amp; After Slider</h2>
      <p style="font-size:0.86rem;color:var(--ink-500);margin:0 0 12px">Upload a Before photo and the finished After photo — customers can drag the slider straight across on your website to see the transformation.</p>
      <form id="upload-ba-form">
        <div class="form-row">
          <div class="field"><label>Before Photo *</label><input type="file" name="before_photo" accept="image/*" required></div>
          <div class="field"><label>After (Completed Work) Photo *</label><input type="file" name="after_photo" accept="image/*" required></div>
        </div>
        <div class="form-row">
          <div class="field"><label>Category</label>
            <select name="category">
              <option value="skimming">Skimming</option>
              <option value="ceilings">Ceilings</option>
              <option value="rendering">Rendering</option>
              <option value="renovations">Renovations</option>
              <option value="repairs">Repairs</option>
            </select>
          </div>
          <div class="field"><label>Caption (optional)</label><input type="text" name="caption" placeholder="e.g. Old Artex ceiling transformed to glass-smooth skim"></div>
        </div>
        <button type="submit" class="btn btn-green">Upload Before &amp; After Slider</button>
      </form>
    </div>

    <div class="panel">
      <h2 style="margin-bottom:10px">Upload Single / Multiple Photos</h2>
      <form id="upload-photos-form" class="form-row-3" style="align-items:end">
        <div class="field" style="margin:0"><label>Select Photos (from phone or computer)</label><input type="file" name="photos[]" accept="image/*" multiple required></div>
        <div class="field" style="margin:0"><label>Category</label>
          <select name="category">
            <option value="skimming">Skimming</option>
            <option value="ceilings">Ceilings</option>
            <option value="rendering">Rendering</option>
            <option value="renovations">Renovations</option>
            <option value="repairs">Repairs</option>
          </select>
        </div>
        <div class="field" style="margin:0"><label>Caption (optional)</label><input type="text" name="caption" placeholder="e.g. Fresh lounge skim in Lymm"></div>
        <div><button type="submit" class="btn btn-primary" style="width:100%">Upload to Gallery</button></div>
      </form>
    </div>

    <div class="photo-grid" id="photo-grid">
      ${state.photos.map(p => `
        <div class="photo-card ${p.is_visible ? '' : 'hidden-photo'}" data-pid="${p.id}">
          ${p.has_before ? `
            <div class="admin-ba-wrap" style="--pos:50%">
              <img class="ba-after-img" src="${esc(p.thumb_url)}" alt="After: ${esc(p.caption)}" draggable="false">
              <div class="ba-before-wrap">
                <img class="ba-before-img" src="${esc(p.before_thumb_url || p.before_url)}" alt="Before: ${esc(p.caption)}" draggable="false">
              </div>
              <span class="ba-badge ba-badge-before">Before</span>
              <span class="ba-badge ba-badge-after">After</span>
              <div class="ba-divider" aria-hidden="true"><span class="ba-handle">&#9664;&#9654;</span></div>
              <input type="range" class="admin-ba-range" min="0" max="100" value="50" aria-label="Slide to compare before and after: ${esc(p.caption)}">
            </div>
          ` : `<img src="${esc(p.thumb_url)}" alt="${esc(p.caption)}">`}
          <div class="photo-card-body">
            <div class="photo-card-head">
              <div style="display:flex;gap:5px;flex-wrap:wrap">
                ${p.has_before ? `<span class="pill pill-new">Before &amp; After</span>` : ''}
                <span class="pill ${p.source === 'sample' ? 'pill-sample' : (p.source === 'google' ? 'pill-google' : 'pill-draft')}">${p.source === 'sample' ? 'Starter Sample' : (p.source === 'google' ? 'Google' : 'Uploaded')}</span>
              </div>
              <span style="font-size:0.76rem;color:var(--ink-500)">${p.is_visible ? 'Live on site' : 'Hidden'}</span>
            </div>
            <input type="text" class="ph-cap" value="${esc(p.caption)}" aria-label="Photo caption">
            <select class="ph-cat" aria-label="Photo category">
              ${['skimming','ceilings','rendering','renovations','repairs'].map(c => `<option value="${c}" ${p.category === c ? 'selected' : ''}>${c[0].toUpperCase() + c.slice(1)}</option>`).join('')}
            </select>
            <div class="photo-card-actions" style="flex-wrap:wrap">
              <button type="button" class="btn btn-outline btn-sm ph-set-before" style="flex:1 1 100%">${p.has_before ? 'Replace Before Photo' : '+ Add Before Photo (Slider)'}</button>
              ${p.has_before ? `<button type="button" class="btn btn-outline btn-sm ph-del-before" style="flex:1 1 100%">Remove Before Photo</button>` : ''}
              <button type="button" class="btn btn-outline btn-sm ph-save">Save</button>
              <button type="button" class="btn btn-outline btn-sm ph-toggle">${p.is_visible ? 'Hide' : 'Show'}</button>
              <button type="button" class="btn btn-danger btn-sm ph-del">Delete</button>
            </div>
          </div>
        </div>`).join('') || '<div class="panel empty-state" style="grid-column:1/-1">No photos yet — upload a Before &amp; After slider or photos above, or sync from Google Business!</div>'}
    </div>`;

  document.getElementById('upload-ba-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true; btn.textContent = 'Uploading…';
    try {
      await api('admin/photos/before-after', { method: 'POST', body: new FormData(e.target) });
      toast('Before & After slider added to your gallery!');
      renderGallery(main);
    } catch (ex) {
      toast(ex.message);
      btn.disabled = false; btn.textContent = 'Upload Before & After Slider';
    }
  });

  document.getElementById('upload-photos-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true; btn.textContent = 'Uploading...';
    try {
      const res = await api('admin/photos', { method: 'POST', body: new FormData(e.target) });
      toast(`Uploaded ${res.added.length} photo(s)!`);
      renderGallery(main);
    } catch (ex) {
      toast(ex.message);
      btn.disabled = false; btn.textContent = 'Upload to Gallery';
    }
  });

  document.getElementById('sync-google-photos-btn').onclick = () => runGoogleSync(() => renderGallery(main));
  document.getElementById('del-samples-btn')?.addEventListener('click', async () => {
    if (!confirm('Permanently delete all starter sample photos from the website?')) return;
    const res = await api('admin/photos/delete-samples', { method: 'POST' });
    toast(`Deleted ${res.deleted} sample photo(s).`);
    renderGallery(main);
  });

  main.querySelectorAll('.admin-ba-wrap').forEach(wrap => {
    const range = wrap.querySelector('.admin-ba-range');
    if (!range) return;
    const syncPos = () => wrap.style.setProperty('--pos', `${range.value}%`);
    range.addEventListener('input', syncPos);
    range.addEventListener('change', syncPos);
    syncPos();
  });

  main.querySelectorAll('.photo-card').forEach(card => {
    const id = card.dataset.pid;
    const p = state.photos.find(x => x.id === Number(id));
    card.querySelector('.ph-set-before').onclick = () => {
      openModal(
        p?.has_before ? 'Replace Before Photo' : 'Add Before Photo (Make Slider)',
        `<p style="margin-top:0;font-size:0.9rem;color:var(--ink-700)">Upload a <strong>Before</strong> photo for <strong>${esc(p?.caption || 'this project')}</strong>. Customers on your website will be able to slide between Before and After.</p>
         <form id="attach-before-form">
           <div class="field" style="margin-bottom:0"><label>Before Photo *</label><input type="file" name="before_photo" accept="image/*" required></div>
         </form>`,
        `<button type="button" class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button>
         <button type="button" class="btn btn-green" id="attach-before-save">Save Before Photo</button>`,
        true
      );
      document.getElementById('attach-before-save').onclick = async () => {
        const btn = document.getElementById('attach-before-save');
        const form = document.getElementById('attach-before-form');
        const fileInp = form.querySelector('input[type="file"]');
        if (!fileInp.files || !fileInp.files.length) return toast('Please choose a Before photo first.');
        btn.disabled = true; btn.textContent = 'Uploading…';
        try {
          await api(`admin/photos/${id}/before`, { method: 'POST', body: new FormData(form) });
          closeModal();
          toast('Before & After slider updated!');
          renderGallery(main);
        } catch (ex) {
          toast(ex.message);
          btn.disabled = false; btn.textContent = 'Save Before Photo';
        }
      };
    };
    card.querySelector('.ph-del-before')?.addEventListener('click', async () => {
      if (!confirm('Remove the Before photo from this card? (The finished After photo stays live.)')) return;
      try {
        await api(`admin/photos/${id}/before/delete`, { method: 'POST' });
        toast('Before photo removed');
        renderGallery(main);
      } catch (ex) { toast(ex.message); }
    });
    card.querySelector('.ph-save').onclick = async () => {
      try {
        await api(`admin/photos/${id}`, {
          method: 'POST',
          body: { caption: card.querySelector('.ph-cap').value, category: card.querySelector('.ph-cat').value },
        });
        toast('Photo updated!');
      } catch (ex) { toast(ex.message); }
    };
    card.querySelector('.ph-toggle').onclick = async () => {
      try {
        await api(`admin/photos/${id}`, { method: 'POST', body: { is_visible: !p.is_visible } });
        toast(p.is_visible ? 'Photo hidden from site' : 'Photo shown on site');
        renderGallery(main);
      } catch (ex) { toast(ex.message); }
    };
    card.querySelector('.ph-del').onclick = async () => {
      if (!confirm('Permanently delete this photo from your website?')) return;
      try {
        await api(`admin/photos/${id}/delete`, { method: 'POST' });
        toast('Photo deleted permanently');
        renderGallery(main);
      } catch (ex) { toast(ex.message); }
    };
  });
}

async function runGoogleSync(onDone) {
  const hasKey = state.settingsData?.has_google_key;
  if (!hasKey) {
    openModal(
      'Sync from Google Business Profile',
      `<p style="margin-top:0;font-size:0.92rem">Google blocks automated scraping, so to pull John's live reviews and photos automatically we use the official <strong>Google Places API</strong> (free monthly allowance more than covers a local business site).</p>
       <div class="field"><label>Google Places API Key</label><input id="gs-key" placeholder="AIza..."></div>
       <div class="field"><label>Place ID <span style="color:var(--ink-500);font-weight:400">(optional — leave blank to auto-find John Kildunne Plastering Thelwall)</span></label><input id="gs-place" value="${esc(state.settingsData?.settings?.google_place_id || '')}"></div>`,
      `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="gs-go">Sync Reviews &amp; Photos</button>`,
      true
    );
    document.getElementById('gs-go').onclick = async () => {
      const btn = document.getElementById('gs-go');
      btn.disabled = true; btn.textContent = 'Syncing...';
      try {
        const res = await api('admin/google-sync', {
          method: 'POST',
          body: { api_key: document.getElementById('gs-key').value, place_id: document.getElementById('gs-place').value },
        });
        await loadSettingsQuick();
        closeModal();
        toast(`Synced ${res.result.reviews_added} review(s) & ${res.result.photos_added} photo(s)!`);
        onDone();
      } catch (e) {
        toast(e.message);
        btn.disabled = false; btn.textContent = 'Sync Reviews & Photos';
      }
    };
    return;
  }
  toast('Syncing from Google Business...');
  try {
    const res = await api('admin/google-sync', { method: 'POST', body: {} });
    toast(`Synced ${res.result.reviews_added} new review(s) & ${res.result.photos_added} new photo(s)!`);
    onDone();
  } catch (e) { toast(e.message); }
}

/* ---------- 6. Reviews Manager ---------- */

async function renderReviews(main) {
  const data = await api('admin/reviews');
  state.reviewsData = data;
  main.innerHTML = `
    <div class="page-head">
      <div><h1>Google Reviews</h1><p>Display rating: <strong>${esc(data.google_rating)} ★</strong> (${esc(data.google_review_count)} reviews on Google)${data.google_last_sync ? ` &bull; Last synced ${esc(data.google_last_sync.slice(0, 10))}` : ''}</p></div>
      <div class="head-actions">
        <button class="btn btn-green" id="sync-rev-btn">Sync from Google</button>
        <button class="btn btn-primary" id="add-rev-btn">+ Add / Paste Review</button>
      </div>
    </div>
    <div class="job-list">
      ${data.reviews.map(r => `
        <div class="job-card">
          <div class="job-top">
            <div>
              <strong>${esc(r.author_name)}</strong> &bull; <span style="color:var(--gold-600)">${'★'.repeat(r.rating)}</span>
              <div style="font-size:0.8rem;color:var(--ink-500)">${esc(r.relative_date)} &bull; Source: ${esc(r.source)}</div>
            </div>
            <span class="pill ${r.is_visible ? 'pill-paid' : 'pill-draft'}">${r.is_visible ? 'Visible' : 'Hidden'}</span>
          </div>
          <p style="margin:0;font-size:0.93rem">&ldquo;${esc(r.review_text)}&rdquo;</p>
          <div class="job-actions">
            <button class="btn btn-outline btn-sm" data-rtog="${r.id}" data-vis="${r.is_visible ? 0 : 1}">${r.is_visible ? 'Hide' : 'Show'}</button>
            <button class="btn btn-danger btn-sm" data-rdel="${r.id}">Delete</button>
          </div>
        </div>`).join('')}
    </div>`;

  document.getElementById('sync-rev-btn').onclick = () => runGoogleSync(() => renderReviews(main));
  document.getElementById('add-rev-btn').onclick = () => {
    openModal(
      'Add / Paste Google Review',
      `<div class="form-row">
        <div class="field"><label>Customer Name *</label><input id="rv-name" placeholder="e.g. Mark Davies"></div>
        <div class="field"><label>Star Rating</label><select id="rv-stars"><option value="5">5 Stars</option><option value="4">4 Stars</option><option value="3">3 Stars</option></select></div>
      </div>
      <div class="field"><label>Date / Label</label><input id="rv-date" value="Google Review"></div>
      <div class="field"><label>Review Text *</label><textarea id="rv-text" rows="4" placeholder="Copy and paste their review directly from Google Business..."></textarea></div>`,
      `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="rv-save">Add Review to Site</button>`,
      true
    );
    document.getElementById('rv-save').onclick = async () => {
      try {
        await api('admin/reviews', {
          method: 'POST',
          body: {
            author_name: document.getElementById('rv-name').value,
            rating: Number(document.getElementById('rv-stars').value),
            relative_date: document.getElementById('rv-date').value,
            review_text: document.getElementById('rv-text').value,
          },
        });
        closeModal();
        toast('Review added!');
        renderReviews(main);
      } catch (e) { toast(e.message); }
    };
  };
  main.querySelectorAll('[data-rtog]').forEach(b => b.onclick = async () => {
    await api(`admin/reviews/${b.dataset.rtog}`, { method: 'PUT', body: { is_visible: b.dataset.vis === '1' } });
    renderReviews(main);
  });
  main.querySelectorAll('[data-rdel]').forEach(b => b.onclick = async () => {
    if (!confirm('Delete this review?')) return;
    await api(`admin/reviews/${b.dataset.rdel}`, { method: 'DELETE' });
    toast('Review deleted');
    renderReviews(main);
  });
}

/* ---------- 7. Settings, Bank, Email/SMTP, Google & SEO ---------- */

function showRecoveryCodesModal(codes, title = 'Save Your Recovery Codes') {
  const joined = (codes || []).join('\n');
  openModal(
    title,
    `<p style="margin-top:0;font-size:0.9rem;color:var(--ink-700)">Store these <strong>8 one-time recovery codes</strong> somewhere safe (e.g. printed or in your notes app). If you ever lose your phone, any single code lets you sign back in.</p>
     <div class="recovery-grid">${(codes || []).map(c => `<code class="recovery-code">${esc(c)}</code>`).join('')}</div>
     <button type="button" class="btn btn-outline" id="rec-copy-btn" style="width:100%;margin-top:12px">Copy All 8 Recovery Codes</button>`,
    `<button type="button" class="btn btn-green" onclick="modalRoot.innerHTML=''">I Have Saved Them</button>`,
    true
  );
  document.getElementById('rec-copy-btn').onclick = () => {
    if (navigator.clipboard?.writeText) {
      navigator.clipboard.writeText(joined).then(() => toast('Recovery codes copied!'));
    } else {
      toast('Long-press the codes to copy them.');
    }
  };
}

async function openMfaSetupModal(provider, onDone) {
  const appLabel = provider === 'microsoft' ? 'Microsoft Authenticator' : 'Google Authenticator';
  try {
    const setup = await api('admin/mfa/setup', { method: 'POST', body: { provider } });
    openModal(
      `Set up ${appLabel}`,
      `<p style="margin-top:0;font-size:0.9rem;color:var(--ink-700)">
        <strong>Option 1 (same phone):</strong> tap the button below to open <strong>${esc(appLabel)}</strong> automatically.<br>
        <strong>Option 2 (second device):</strong> scan this QR code inside ${esc(appLabel)}.
      </p>
      <div class="mfa-qr-wrap">${setup.qr_svg}</div>
      <a class="btn btn-primary" href="${esc(setup.otpauth_uri)}" style="width:100%;margin-bottom:10px">Open in ${esc(appLabel)}</a>
      <div class="mfa-secret-box">
        <div>
          <small style="display:block;color:var(--ink-500);font-weight:700;text-transform:uppercase;font-size:0.7rem">Manual Setup Key</small>
          <code>${esc(setup.formatted_secret)}</code>
        </div>
        <button type="button" class="btn btn-outline btn-sm" id="mfa-copy-key">Copy</button>
      </div>
      <div class="field" style="margin-top:14px;margin-bottom:0">
        <label for="mfa-setup-code">Enter the 6-digit code shown in ${esc(appLabel)}</label>
        <input type="text" id="mfa-setup-code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" style="font-size:1.3rem;letter-spacing:0.2em;text-align:center;font-weight:700">
      </div>
      <div id="mfa-setup-err" style="color:var(--danger);font-size:0.85rem;font-weight:600;margin-top:8px"></div>`,
      `<button type="button" class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button>
       <button type="button" class="btn btn-green" id="mfa-enable-confirm">Verify &amp; Enable MFA</button>`,
      true
    );
    document.getElementById('mfa-copy-key').onclick = () => {
      if (navigator.clipboard?.writeText) {
        navigator.clipboard.writeText(setup.secret).then(() => toast('Setup key copied!'));
      } else {
        toast('Select and copy the key manually.');
      }
    };
    document.getElementById('mfa-enable-confirm').onclick = async () => {
      const errEl = document.getElementById('mfa-setup-err');
      errEl.textContent = '';
      try {
        const res = await api('admin/mfa/enable', {
          method: 'POST',
          body: { code: document.getElementById('mfa-setup-code').value.trim() },
        });
        toast(`Two-factor authentication enabled (${appLabel})!`);
        showRecoveryCodesModal(res.recovery_codes, `${appLabel} Enabled — Save Recovery Codes`);
        if (onDone) onDone();
      } catch (e) {
        errEl.textContent = e.message;
      }
    };
  } catch (e) {
    toast(e.message);
  }
}

function openMfaConfirmModal(title, desc, endpoint, onSuccess) {
  openModal(
    title,
    `<p style="margin-top:0;font-size:0.9rem;color:var(--ink-700)">${esc(desc)}</p>
     <div class="field"><label>6-Digit Authenticator Code</label><input id="mc-code" inputmode="numeric" placeholder="123456"></div>
     <div class="field" style="margin-bottom:0"><label>Or Current Password</label><input id="mc-pass" type="password" autocomplete="current-password" placeholder="Optional if using code above"></div>
     <div id="mc-err" style="color:var(--danger);font-size:0.85rem;font-weight:600;margin-top:8px"></div>`,
    `<button type="button" class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button>
     <button type="button" class="btn btn-danger" id="mc-go">Confirm</button>`,
    true
  );
  document.getElementById('mc-go').onclick = async () => {
    const errEl = document.getElementById('mc-err');
    errEl.textContent = '';
    try {
      const res = await api(endpoint, {
        method: 'POST',
        body: {
          code: document.getElementById('mc-code').value.trim(),
          password: document.getElementById('mc-pass').value,
        },
      });
      closeModal();
      onSuccess(res);
    } catch (e) {
      errEl.textContent = e.message;
    }
  };
}

async function renderSettings(main) {
  const [data, mfa] = await Promise.all([
    api('admin/settings'),
    api('admin/mfa/status').catch(() => ({ mfa_enabled: false, mfa_provider: '', recovery_remaining: 0, trusted_devices: 0 })),
  ]);
  state.settingsData = data;
  state.mfaStatus = mfa;
  const s = data.settings;
  const mfaLabel = mfa.mfa_provider === 'microsoft'
    ? 'Microsoft Authenticator'
    : (mfa.mfa_provider === 'google' ? 'Google Authenticator' : 'Authenticator App');

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Settings</h1><p>Security (MFA &amp; Google Sign-In), invoice bank details, email sending, Google sync, and SEO.</p></div>
      <div class="head-actions"><a class="btn btn-outline" href="/api/admin/backup">Download JSON Backup</a></div>
    </div>

    <div class="apk-card">
      <div>
        <h2>${isAndroidApp() ? `John&rsquo;s Android App (v${esc(typeof window.JKPAndroid.getAppVersion === 'function' ? window.JKPAndroid.getAppVersion() : '1.2.0')} Installed)` : 'John&rsquo;s Android App (APK)'}</h2>
        <p>${isAndroidApp()
          ? 'You are running the standalone Android app with <strong>Google Sign-In</strong>, <strong>MFA (Google/Microsoft)</strong>, <strong>Phone Contacts</strong> import, <strong>Before &amp; After job photos</strong>, numbered invoices, <strong>Reports</strong>, and <strong>Edit Website</strong>.'
          : 'Install the dedicated Android app on John&rsquo;s phone for one-tap <strong>Google Sign-In</strong>, <strong>MFA (Google/Microsoft)</strong>, <strong>Phone Contacts</strong> import, <strong>Before &amp; After job photos</strong>, numbered invoices, <strong>Reports</strong>, and <strong>Edit Website</strong>.'}</p>
      </div>
      <div class="apk-card-actions">
        <a class="btn btn-primary" href="https://github.com/liamkildunne-lang/john-kildunne-plastering/releases/latest/download/JohnKildunnePlastering.apk" target="_blank" rel="noopener">${isAndroidApp() ? 'Check for App Update' : 'Download Android APK'}</a>
      </div>
    </div>

    <div class="panel" id="mfa-panel">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
        <h2 style="margin:0">Two-Factor Authentication (MFA)</h2>
        <span class="pill ${mfa.mfa_enabled ? 'pill-paid' : 'pill-draft'}">${mfa.mfa_enabled ? 'Enabled ✓' : 'Not Enabled'}</span>
      </div>
      ${mfa.mfa_enabled ? `
        <p style="font-size:0.9rem;color:var(--ink-700);margin-top:0">
          Protected with <strong>${esc(mfaLabel)}</strong> (compatible with both Google &amp; Microsoft Authenticator).<br>
          Recovery codes remaining: <strong>${mfa.recovery_remaining}</strong> &bull; Trusted devices (30-day): <strong>${mfa.trusted_devices}</strong>
        </p>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="button" class="btn btn-outline btn-sm" id="mfa-regen-btn">Regenerate Recovery Codes</button>
          <button type="button" class="btn btn-outline btn-sm" id="mfa-revoke-btn">Sign Out Trusted Devices</button>
          <button type="button" class="btn btn-danger btn-sm" id="mfa-disable-btn">Disable MFA</button>
        </div>` : `
        <p style="font-size:0.9rem;color:var(--ink-700);margin-top:0">
          Add an extra 6-digit security code check on sign-in using either <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong> (works alongside both Google Sign-In and password login).
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <button type="button" class="btn btn-green" id="mfa-setup-google">Set up with Google Authenticator</button>
          <button type="button" class="btn btn-primary" id="mfa-setup-ms">Set up with Microsoft Authenticator</button>
        </div>`}
    </div>

    <div class="panel" id="rates-settings-panel">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <div>
          <h2 style="margin:0 0 4px">Saved Rates &amp; Price List</h2>
          <p style="font-size:0.86rem;color:var(--ink-500);margin:0"><strong>${(data.price_list || []).length}</strong> saved rate(s) configured for Quotes and Invoices.</p>
        </div>
        <button type="button" class="btn btn-primary" id="settings-open-rates-btn">Open Rates Section</button>
      </div>
    </div>

    <form id="settings-form">
      <div class="panel">
        <h2>Business Details</h2>
        <div class="form-row">
          <div class="field"><label>Business Name</label><input name="business_name" value="${esc(s.business_name)}"></div>
          <div class="field"><label>Phone Number</label><input name="phone" value="${esc(s.phone)}"></div>
        </div>
        <div class="form-row">
          <div class="field"><label>Business Email</label><input name="email" value="${esc(s.email)}"></div>
          <div class="field"><label>Years Experience</label><input name="years_experience" value="${esc(s.years_experience)}"></div>
        </div>
        <div class="form-row-3">
          <div class="field"><label>Street Address</label><input name="street_address" value="${esc(s.street_address)}"></div>
          <div class="field"><label>Village / Town</label><input name="locality" value="${esc(s.locality)}"></div>
          <div class="field"><label>Postcode</label><input name="postcode" value="${esc(s.postcode)}"></div>
        </div>
        <div class="field"><label>Areas Served (for local SEO)</label><input name="areas_served" value="${esc(s.areas_served)}"></div>
      </div>

      <div class="panel">
        <h2>Invoice &amp; Bank Transfer Details</h2>
        <p style="font-size:0.86rem;color:var(--ink-500);margin-top:0">Shown automatically on emailed invoices and printable A4 PDFs.</p>
        <div class="form-row">
          <div class="field"><label>Bank Name</label><input name="bank_name" placeholder="e.g. Lloyds / NatWest / Monzo" value="${esc(s.bank_name)}"></div>
          <div class="field"><label>Account Name</label><input name="account_name" value="${esc(s.account_name)}"></div>
        </div>
        <div class="form-row-3">
          <div class="field"><label>Sort Code</label><input name="sort_code" placeholder="00-00-00" value="${esc(s.sort_code)}"></div>
          <div class="field"><label>Account Number</label><input name="account_number" placeholder="12345678" value="${esc(s.account_number)}"></div>
          <div class="field"><label>Payment Terms (days)</label><input type="number" name="payment_terms_days" value="${esc(s.payment_terms_days)}"></div>
        </div>
        <div class="form-row-3">
          <div class="field"><label>VAT Registered?</label><select name="vat_registered"><option value="0" ${s.vat_registered !== '1' ? 'selected' : ''}>No</option><option value="1" ${s.vat_registered === '1' ? 'selected' : ''}>Yes</option></select></div>
          <div class="field"><label>VAT Number</label><input name="vat_number" value="${esc(s.vat_number)}"></div>
          <div class="field"><label>VAT Rate (%)</label><input type="number" name="vat_rate" value="${esc(s.vat_rate)}"></div>
        </div>
        <div class="field"><label>Invoice Footer Note</label><textarea name="invoice_notes" rows="2">${esc(s.invoice_notes)}</textarea></div>
      </div>

      <div class="panel">
        <h2>Email Sending (Gmail App Password or Domain SMTP)</h2>
        <p style="font-size:0.86rem;color:var(--ink-500);margin-top:0">
          Status: <strong>${data.has_smtp_pass ? 'Connected &#10003;' : 'Not connected yet (logging to mail.log)'}</strong>.
          For Gmail (<code>Johnkildunne@gmail.com</code>), use <code>smtp.gmail.com</code>, port <code>465</code>, SSL, and a 16-char Google App Password.
        </p>
        <div class="form-row-3">
          <div class="field"><label>SMTP Host</label><input name="smtp_host" placeholder="smtp.gmail.com" value="${esc(s.smtp_host)}"></div>
          <div class="field"><label>Port</label><input name="smtp_port" value="${esc(s.smtp_port || '465')}"></div>
          <div class="field"><label>Security</label><select name="smtp_secure"><option value="ssl" ${s.smtp_secure === 'ssl' ? 'selected' : ''}>SSL (465)</option><option value="tls" ${s.smtp_secure === 'tls' ? 'selected' : ''}>STARTTLS (587)</option></select></div>
        </div>
        <div class="form-row">
          <div class="field"><label>SMTP Username / Email</label><input name="smtp_user" placeholder="Johnkildunne@gmail.com" value="${esc(s.smtp_user)}"></div>
          <div class="field"><label>App Password / SMTP Password ${data.has_smtp_pass ? '(saved — leave blank to keep)' : ''}</label><input type="password" name="smtp_pass" autocomplete="new-password" placeholder="Leave blank to keep existing"></div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
          <button type="button" class="btn btn-outline btn-sm" id="test-mail-btn">Send Test Email to ${esc(s.email)}</button>
        </div>
        ${data.mail_log ? `<div class="log-box">${esc(data.mail_log)}</div>` : ''}
      </div>

      <div class="panel">
        <h2>Google Sign-In (Admin Login)</h2>
        <p style="font-size:0.86rem;color:var(--ink-500);margin-top:0">
          Status: <strong>${data.google_oauth_enabled ? 'Enabled &#10003;' : 'Not configured yet'}</strong>.
          Lets John sign into <code>/admin/</code> with one tap using his Google account (<code>Johnkildunne@gmail.com</code>).
        </p>
        <div class="field">
          <label>Authorized Redirect URI (paste into Google Cloud Console)</label>
          <div class="copy-row">
            <input type="text" id="oauth-redirect-uri" readonly value="${esc(data.google_redirect_uri || (location.origin + '/api/auth/google/callback'))}">
            <button type="button" class="btn btn-outline btn-sm" id="copy-redirect-btn">Copy</button>
          </div>
        </div>
        <div class="form-row">
          <div class="field"><label>Google OAuth Client ID</label><input name="google_oauth_client_id" placeholder="...apps.googleusercontent.com" value="${esc(s.google_oauth_client_id || '')}"></div>
          <div class="field"><label>Google OAuth Client Secret ${data.has_google_oauth_secret ? '(saved — leave blank to keep)' : ''}</label><input type="password" name="google_oauth_client_secret" autocomplete="new-password" placeholder="Leave blank to keep existing"></div>
        </div>
        <div class="field"><label>Allowed Google Admin Emails (comma-separated)</label><input name="google_allowed_emails" placeholder="Johnkildunne@gmail.com" value="${esc(s.google_allowed_emails || 'Johnkildunne@gmail.com')}"></div>
      </div>

      <div class="panel">
        <h2>Google Business &amp; SEO Settings</h2>
        <div class="form-row">
          <div class="field"><label>Google Business Share / Review URL</label><input name="google_business_url" value="${esc(s.google_business_url)}"></div>
          <div class="field"><label>Google Place ID (auto-filled by sync)</label><input name="google_place_id" value="${esc(s.google_place_id)}"></div>
        </div>
        <div class="form-row-3">
          <div class="field"><label>Google Places API Key ${data.has_google_key ? '(saved)' : ''}</label><input type="password" name="google_api_key" placeholder="Leave blank to keep existing"></div>
          <div class="field"><label>Display Rating</label><input name="google_rating" value="${esc(s.google_rating)}"></div>
          <div class="field"><label>Review Count (SEO Schema)</label><input type="number" name="google_review_count" value="${esc(s.google_review_count)}"></div>
        </div>
        <div class="form-row">
          <div class="field"><label>Google Search Console Verification Code</label><input name="gsc_verification" placeholder="content value only" value="${esc(s.gsc_verification)}"></div>
          <div class="field"><label>Google Analytics 4 ID (optional)</label><input name="ga_measurement_id" placeholder="G-XXXXXXXXXX" value="${esc(s.ga_measurement_id)}"></div>
        </div>
      </div>

      <button type="submit" class="btn btn-green" style="padding:12px 26px;font-size:1rem">Save All Settings</button>
    </form>

    <div class="panel" style="margin-top:20px">
      <h2>Change Admin Password</h2>
      <form id="pw-form" class="form-row-3" style="align-items:end">
        <div class="field" style="margin:0"><label>Current Password</label><input type="password" name="current_password" required></div>
        <div class="field" style="margin:0"><label>New Password (8+ chars)</label><input type="password" name="new_password" minlength="8" required></div>
        <button type="submit" class="btn btn-outline">Update Password</button>
      </form>
    </div>`;

  document.getElementById('mfa-setup-google')?.addEventListener('click', () => openMfaSetupModal('google', () => renderSettings(main)));
  document.getElementById('mfa-setup-ms')?.addEventListener('click', () => openMfaSetupModal('microsoft', () => renderSettings(main)));
  document.getElementById('mfa-regen-btn')?.addEventListener('click', () => {
    openMfaConfirmModal(
      'Regenerate Recovery Codes',
      'This replaces your old recovery codes with 8 new ones. Confirm with a 6-digit code or your password.',
      'admin/mfa/recovery',
      res => {
        showRecoveryCodesModal(res.recovery_codes, 'Your New Recovery Codes');
        renderSettings(main);
      }
    );
  });
  document.getElementById('mfa-revoke-btn')?.addEventListener('click', async () => {
    if (!confirm('Sign out all 30-day trusted devices? You will need your Authenticator code next time you sign in.')) return;
    try {
      await api('admin/mfa/revoke-devices', { method: 'POST' });
      toast('All trusted devices cleared!');
      renderSettings(main);
    } catch (e) { toast(e.message); }
  });
  document.getElementById('mfa-disable-btn')?.addEventListener('click', () => {
    openMfaConfirmModal(
      'Disable Two-Factor Authentication',
      'Enter your 6-digit Authenticator code or current password to turn off MFA.',
      'admin/mfa/disable',
      () => {
        toast('Two-factor authentication disabled.');
        renderSettings(main);
      }
    );
  });

  document.getElementById('copy-redirect-btn')?.addEventListener('click', () => {
    const inp = document.getElementById('oauth-redirect-uri');
    if (navigator.clipboard?.writeText) {
      navigator.clipboard.writeText(inp.value).then(() => toast('Redirect URI copied!'));
    } else {
      inp.select(); document.execCommand('copy'); toast('Redirect URI copied!');
    }
  });

  document.getElementById('settings-form').addEventListener('submit', async e => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.target).entries());
    try {
      await api('admin/settings', { method: 'POST', body });
      toast('Settings saved!');
      await renderSettings(main);
      state.googleOAuthEnabled = !!state.settingsData?.google_oauth_enabled;
    } catch (ex) { toast(ex.message); }
  });

  document.getElementById('test-mail-btn').onclick = async () => {
    try {
      const res = await api('admin/test-email', { method: 'POST' });
      toast(res.message || (res.ok ? 'Test email sent!' : 'Test email failed.'));
      renderSettings(main);
    } catch (e) { toast(e.message); }
  };

  document.getElementById('settings-open-rates-btn')?.addEventListener('click', () => switchTab('rates'));

  document.getElementById('pw-form').addEventListener('submit', async e => {
    e.preventDefault();
    try {
      await api('admin/change-password', { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
      e.target.reset();
      toast('Password updated!');
    } catch (ex) { toast(ex.message); }
  });
}

boot();
