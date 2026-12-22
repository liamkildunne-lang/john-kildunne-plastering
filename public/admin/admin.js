'use strict';

const state = {
  csrf: '',
  admin: null,
  hasAdmin: true,
  defaultEmail: 'Johnkildunne@gmail.com',
  tab: 'dashboard',
  bookingFilter: 'all',
  dashboard: null,
  bookings: [],
  quotes: [],
  invoices: [],
  photos: [],
  reviewsData: null,
  settingsData: null,
};

const appEl = document.getElementById('app');
const modalRoot = document.getElementById('modal-root');

const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const money = n => (Number(n) < 0 ? '-£' : '£') + Math.abs(Number(n) || 0).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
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

function toast(msg) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toast._t);
  toast._t = setTimeout(() => el.classList.remove('show'), 2800);
}

async function api(path, opts = {}) {
  const headers = { ...(opts.headers || {}) };
  if (state.csrf) headers['X-CSRF-Token'] = state.csrf;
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
  if (['dashboard', 'bookings', 'quotes', 'invoices', 'gallery', 'reviews', 'settings'].includes(hash)) {
    state.tab = hash;
  }
  try {
    const auth = await api('auth/status');
    state.csrf = auth.csrf || '';
    state.hasAdmin = !!auth.has_admin;
    state.defaultEmail = auth.default_email || 'Johnkildunne@gmail.com';
    state.admin = auth.admin || null;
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

function renderAuth() {
  const isSetup = !state.hasAdmin;
  appEl.innerHTML = `
    <div class="auth-wrap">
      <div class="auth-card">
        <div class="auth-logo">
          <img src="/assets/logo-sm.png" alt="John Kildunne Plastering">
          <div>
            <h1>John Kildunne</h1>
            <span>${isSetup ? 'First-Time Admin Setup' : 'Admin Portal Login'}</span>
          </div>
        </div>
        ${isSetup
          ? `<p style="font-size:0.9rem;color:#354139;margin-top:0">Set a password for John's admin dashboard to manage quote bookings, invoices, Google reviews, and gallery photos.</p>`
          : ''}
        <form id="auth-form">
          ${isSetup ? `<div class="field"><label>Name</label><input type="text" name="name" value="John Kildunne" required></div>` : ''}
          <div class="field"><label>Email Address</label><input type="email" name="email" value="${esc(state.defaultEmail)}" required autocomplete="email"></div>
          <div class="field"><label>${isSetup ? 'Choose Admin Password (8+ chars)' : 'Password'}</label><input type="password" name="password" required minlength="${isSetup ? 8 : 1}" autocomplete="${isSetup ? 'new-password' : 'current-password'}"></div>
          <div id="auth-err" style="color:#b42318;font-size:0.86rem;font-weight:600;margin-bottom:10px"></div>
          <button type="submit" class="btn btn-green" style="width:100%;padding:12px">${isSetup ? 'Create Admin Account & Open Dashboard' : 'Sign In'}</button>
        </form>
        <p style="text-align:center;margin:16px 0 0;font-size:0.84rem"><a href="/">&larr; Back to website</a></p>
      </div>
    </div>`;

  document.getElementById('auth-form').addEventListener('submit', async e => {
    e.preventDefault();
    const err = document.getElementById('auth-err');
    err.textContent = '';
    const fd = new FormData(e.target);
    try {
      const payload = Object.fromEntries(fd.entries());
      const res = await api(isSetup ? 'auth/setup' : 'auth/login', { method: 'POST', body: payload });
      state.csrf = res.csrf || state.csrf;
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

/* ---------- Shell & Navigation ---------- */

const NAV = [
  ['dashboard', 'Dashboard'],
  ['bookings', 'Bookings & Visits'],
  ['quotes', 'Quotes'],
  ['invoices', 'Invoices'],
  ['gallery', 'Gallery Photos'],
  ['reviews', 'Google Reviews'],
  ['settings', 'Settings & SEO'],
];

function renderShell() {
  const navHtml = NAV.map(([id, label]) => `
    <button type="button" class="nav-item ${state.tab === id ? 'active' : ''}" data-tab="${id}">
      <span>${label}</span>
      ${id === 'bookings' ? '<span class="nav-badge" id="badge-new" hidden>0</span>' : ''}
    </button>`).join('');

  appEl.innerHTML = `
    <div class="mobile-topbar">
      <div style="display:flex;align-items:center;gap:8px">
        <img src="/assets/logo-sm.png" width="34" height="34" style="border-radius:50%" alt="">
        <strong style="font-family:var(--font-serif)">JKP Admin</strong>
      </div>
      <a href="/" style="color:#e5ad36;font-size:0.84rem;text-decoration:none;font-weight:700">View Site</a>
    </div>
    <div class="mobile-nav" id="mobile-nav">${navHtml}</div>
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
  document.getElementById('logout-btn').addEventListener('click', async () => {
    await api('auth/logout', { method: 'POST' });
    state.admin = null;
    renderAuth();
  });
}

async function switchTab(tab) {
  state.tab = tab;
  location.hash = tab;
  appEl.querySelectorAll('.nav-item').forEach(el => {
    el.classList.toggle('active', el.getAttribute('data-tab') === tab);
  });
  const main = document.getElementById('main-content');
  main.innerHTML = '<div class="panel">Loading...</div>';
  try {
    if (tab === 'dashboard') await renderDashboard(main);
    else if (tab === 'bookings') await renderBookings(main);
    else if (tab === 'quotes') await renderQuotes(main);
    else if (tab === 'invoices') await renderInvoices(main);
    else if (tab === 'gallery') await renderGallery(main);
    else if (tab === 'reviews') await renderReviews(main);
    else if (tab === 'settings') await renderSettings(main);
  } catch (e) {
    main.innerHTML = `<div class="panel"><p style="color:#b42318"><strong>Error:</strong> ${esc(e.message)}</p></div>`;
  }
}

function updateNewBadge(count) {
  appEl.querySelectorAll('#badge-new').forEach(b => {
    if (count > 0) { b.textContent = String(count); b.hidden = false; }
    else b.hidden = true;
  });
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
        <button class="btn btn-outline" id="dash-new-booking">+ Add Job</button>
        <button class="btn btn-green" id="dash-new-quote">+ New Quote</button>
        <button class="btn btn-primary" id="dash-new-invoice">+ New Invoice</button>
      </div>
    </div>

    ${!d.mail_configured ? `
      <div class="setup-banner">
        <span><strong>Heads up:</strong> Email sending isn't connected yet — quotes, invoices &amp; alerts are being saved to the mail log instead of emailing out.</span>
        <button class="btn btn-green btn-sm" data-goto="settings">Connect Gmail / Email</button>
      </div>` : ''}

    <div class="stats-grid">
      <div class="stat-card gold"><small>New Quote Requests</small><strong>${d.stats.new_bookings}</strong><span>${d.stats.visits_booked} visit(s) booked in</span></div>
      <div class="stat-card"><small>Open Quotes</small><strong>${d.stats.open_quotes}</strong><span>${money(d.stats.open_quotes_val)} awaiting reply</span></div>
      <div class="stat-card ${d.stats.overdue_count > 0 ? 'warn' : ''}"><small>Money Owed</small><strong>${money(d.stats.owed_total)}</strong><span>${d.stats.overdue_count > 0 ? `${d.stats.overdue_count} overdue (${money(d.stats.overdue_total)})` : 'All up to date'}</span></div>
      <div class="stat-card"><small>Paid This Month</small><strong>${money(d.stats.paid_this_month)}</strong><span>${d.stats.photos_visible} photos live on site</span></div>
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
  document.getElementById('dash-new-quote').onclick = () => openDocModal('quote');
  document.getElementById('dash-new-invoice').onclick = () => openDocModal('invoice');
  bindBookingCardActions(main, () => renderDashboard(main));
}

/* ---------- 2. Bookings & Visits ---------- */

function bookingCardHtml(b) {
  const photos = (b.photos || []).map(p => `<a href="${esc(p)}" target="_blank"><img src="${esc(p)}" alt="Customer job photo"></a>`).join('');
  const mapUrl = b.postcode ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(b.address + ' ' + b.postcode)}` : '';
  return `
    <div class="job-card" data-booking-id="${b.id}">
      <div class="job-top">
        <div>
          <strong style="font-size:1.05rem">${esc(b.customer_name)}</strong>
          <span style="color:var(--ink-500);font-size:0.86rem"> &bull; ${esc(b.ref)}</span>
          <div style="font-size:0.88rem;color:var(--green-900);font-weight:600;margin-top:2px">${esc(b.service_type)}${b.room_scope ? ' — ' + esc(b.room_scope) : ''}</div>
        </div>
        <span class="pill pill-${esc(b.status)}">${esc(statusLabel(b.status))}</span>
      </div>
      <div class="job-meta">
        ${b.phone ? `<span>&#9742; <a href="tel:${esc(cleanTel(b.phone))}"><strong>${esc(b.phone)}</strong></a></span>` : ''}
        ${b.email ? `<span>&#9993; ${esc(b.email)}</span>` : ''}
        ${b.postcode || b.address ? `<span>&#128205; ${esc((b.address + ' ' + b.postcode).trim())}</span>` : ''}
        <span>&#128197; ${b.confirmed_visit ? `<strong>Visit: ${esc(b.confirmed_visit)}</strong>` : `Preferred: ${esc(b.preferred_date || 'Flexible')} (${esc(b.preferred_slot)})`}</span>
      </div>
      ${b.description ? `<p style="margin:0;font-size:0.9rem;color:var(--ink-700)">${esc(b.description)}</p>` : ''}
      ${b.admin_notes ? `<p style="margin:0;font-size:0.85rem;background:var(--gold-100);padding:7px 10px;border-radius:5px"><strong>John's note:</strong> ${esc(b.admin_notes)}</p>` : ''}
      ${photos ? `<div class="job-thumbs">${photos}</div>` : ''}
      <div class="job-actions">
        ${b.phone ? `<a class="btn btn-outline btn-sm" href="tel:${esc(cleanTel(b.phone))}">Call</a>` : ''}
        ${b.phone ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(b.whatsapp_url || waLink(b.phone, 'Hi ' + b.customer_name))}">WhatsApp</a>` : ''}
        ${mapUrl ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(mapUrl)}">Directions</a>` : ''}
        <button class="btn btn-outline btn-sm" data-action="edit-booking" data-id="${b.id}">Update / Visit Date</button>
        <button class="btn btn-green btn-sm" data-action="quote-booking" data-id="${b.id}">Write Quote</button>
        <button class="btn btn-primary btn-sm" data-action="invoice-booking" data-id="${b.id}">Create Invoice</button>
        <button class="btn btn-danger btn-sm" data-action="delete-booking" data-id="${b.id}">Delete</button>
      </div>
    </div>`;
}

async function renderBookings(main) {
  const data = await api('admin/bookings?status=' + encodeURIComponent(state.bookingFilter));
  state.bookings = data.bookings || [];
  const allNew = state.bookingFilter === 'all' ? state.bookings.filter(x => x.status === 'new').length : (state.dashboard?.stats?.new_bookings || 0);
  if (state.bookingFilter === 'all') updateNewBadge(allNew);

  const filters = ['all', 'new', 'visit_booked', 'quoted', 'booked', 'invoiced', 'paid', 'archived'];
  main.innerHTML = `
    <div class="page-head">
      <div><h1>Bookings &amp; Visits</h1><p>Manage incoming quote requests, confirm visits, and turn jobs into quotes or invoices.</p></div>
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

function bindBookingCardActions(container, onRefresh) {
  const findBooking = id => (state.bookings.find(x => x.id === id) || state.dashboard?.recent_bookings?.find(x => x.id === id));
  container.querySelectorAll('[data-action="edit-booking"]').forEach(btn => {
    btn.onclick = () => {
      const b = findBooking(Number(btn.dataset.id));
      if (!b) return;
      openModal(
        `Update ${b.customer_name} (${b.ref})`,
        `
          <div class="form-row">
            <div class="field"><label>Status</label>
              <select id="bk-status">
                ${['new','visit_booked','quoted','booked','completed','invoiced','paid','archived'].map(s => `<option value="${s}" ${b.status === s ? 'selected' : ''}>${statusLabel(s)}</option>`).join('')}
              </select>
            </div>
            <div class="field"><label>Confirmed Visit Date &amp; Time</label><input id="bk-visit" type="text" placeholder="e.g. Tue 24th Dec at 9:30am" value="${esc(b.confirmed_visit || '')}"></div>
          </div>
          <div class="field"><label>Private Site / Admin Notes</label><textarea id="bk-notes" rows="4" placeholder="Measurements, access notes, extras agreed...">${esc(b.admin_notes || '')}</textarea></div>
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
              admin_notes: document.getElementById('bk-notes').value,
              send_visit_email: document.getElementById('bk-email-confirm').checked,
            },
          });
          closeModal();
          toast(res.mail ? (res.mail.ok ? 'Updated & visit email processed!' : 'Updated, email failed: ' + res.mail.message) : 'Booking updated!');
          onRefresh();
        } catch (e) { toast(e.message); }
      };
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
  container.querySelectorAll('[data-action="delete-booking"]').forEach(btn => {
    btn.onclick = async () => {
      if (!confirm('Delete this booking and its uploaded photos?')) return;
      try { await api('admin/bookings/' + btn.dataset.id, { method: 'DELETE' }); toast('Booking deleted'); onRefresh(); }
      catch (e) { toast(e.message); }
    };
  });
}

function openManualBookingModal() {
  openModal(
    'Add Manual Job / Phone Enquiry',
    `<div class="form-row">
      <div class="field"><label>Customer Name *</label><input id="mb-name" required></div>
      <div class="field"><label>Phone</label><input id="mb-phone" type="tel"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Email</label><input id="mb-email" type="email"></div>
      <div class="field"><label>Postcode</label><input id="mb-post"></div>
    </div>
    <div class="field"><label>Address</label><input id="mb-addr"></div>
    <div class="form-row">
      <div class="field"><label>Service</label><input id="mb-service" value="Skimming & Re-Skimming"></div>
      <div class="field"><label>Visit Date / Time</label><input id="mb-visit" placeholder="e.g. Friday 10am"></div>
    </div>
    <div class="field"><label>Job Description</label><textarea id="mb-desc" rows="3"></textarea></div>`,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button><button class="btn btn-green" id="mb-save">Save Job</button>`,
    true
  );
  document.getElementById('mb-save').onclick = async () => {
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
          confirmed_visit: document.getElementById('mb-visit').value,
          description: document.getElementById('mb-desc').value,
          status: document.getElementById('mb-visit').value ? 'visit_booked' : 'new',
        },
      });
      closeModal();
      toast('Job added!');
      switchTab(state.tab);
    } catch (e) { toast(e.message); }
  };
}

/* ---------- 3 & 4. Quotes & Invoices + Room m² Calculator ---------- */

async function renderQuotes(main) {
  const data = await api('admin/quotes');
  state.quotes = data.quotes || [];
  main.innerHTML = `
    <div class="page-head">
      <div><h1>Quotes</h1><p>Build written quotes with the room m&sup2; calculator, email them, and convert to an invoice in one tap.</p></div>
      <div class="head-actions"><button class="btn btn-green" id="new-quote-btn">+ New Quote</button></div>
    </div>
    <div class="panel">
      ${state.quotes.length ? `
        <div class="table-wrap"><table class="data">
          <thead><tr><th>Quote #</th><th>Customer</th><th>Job</th><th>Valid Until</th><th class="num">Total</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>${state.quotes.map(q => `
            <tr>
              <td><strong>${esc(q.quote_number)}</strong></td>
              <td>${esc(q.customer_name)}<br><small style="color:var(--ink-500)">${esc(q.customer_email)}</small></td>
              <td>${esc(q.job_title || '—')}</td>
              <td>${esc(q.valid_until)}</td>
              <td class="num"><strong>${money(q.total)}</strong></td>
              <td><span class="pill pill-${esc(q.status)}">${esc(statusLabel(q.status))}</span></td>
              <td class="num">
                <div style="display:flex;gap:5px;justify-content:flex-end;flex-wrap:wrap">
                  <a class="btn btn-outline btn-sm" target="_blank" href="${esc(q.view_url)}">View / PDF</a>
                  <button class="btn btn-outline btn-sm" data-qedit="${q.id}">Edit</button>
                  <button class="btn btn-green btn-sm" data-qsend="${q.id}">Email</button>
                  <button class="btn btn-primary btn-sm" data-qinv="${q.id}">To Invoice</button>
                  <button class="btn btn-danger btn-sm" data-qdel="${q.id}" title="Delete">&times;</button>
                </div>
              </td>
            </tr>`).join('')}
          </tbody>
        </table></div>` : '<div class="empty-state">No quotes created yet. Click <strong>+ New Quote</strong> or press <em>Write Quote</em> on any booking.</div>'}
    </div>`;

  document.getElementById('new-quote-btn').onclick = () => openDocModal('quote');
  main.querySelectorAll('[data-qedit]').forEach(b => b.onclick = () => openDocModal('quote', state.quotes.find(x => x.id === Number(b.dataset.qedit))));
  main.querySelectorAll('[data-qsend]').forEach(b => b.onclick = async () => {
    try {
      const res = await api(`admin/quotes/${b.dataset.qsend}/send`, { method: 'POST' });
      toast(res.mail?.message || 'Quote processed!');
      renderQuotes(main);
    } catch (e) { toast(e.message); }
  });
  main.querySelectorAll('[data-qinv]').forEach(b => b.onclick = async () => {
    try {
      const res = await api(`admin/quotes/${b.dataset.qinv}/to-invoice`, { method: 'POST' });
      toast(`Created invoice ${res.invoice.invoice_number}!`);
      state.tab = 'invoices';
      switchTab('invoices');
      setTimeout(() => openDocModal('invoice', res.invoice), 200);
    } catch (e) { toast(e.message); }
  });
  main.querySelectorAll('[data-qdel]').forEach(b => b.onclick = async () => {
    if (!confirm('Delete this quote?')) return;
    await api(`admin/quotes/${b.dataset.qdel}`, { method: 'DELETE' });
    toast('Quote deleted');
    renderQuotes(main);
  });
}

async function renderInvoices(main) {
  const data = await api('admin/invoices');
  state.invoices = data.invoices || [];
  main.innerHTML = `
    <div class="page-head">
      <div><h1>Invoices &amp; Payments</h1><p>Send professional invoices straight to customers' email or WhatsApp and track who has paid.</p></div>
      <div class="head-actions">
        <a class="btn btn-outline" href="/api/admin/invoices/export">Export CSV</a>
        <button class="btn btn-primary" id="new-inv-btn">+ New Invoice</button>
      </div>
    </div>
    <div class="panel">
      ${state.invoices.length ? `
        <div class="table-wrap"><table class="data">
          <thead><tr><th>Invoice #</th><th>Customer</th><th>Due Date</th><th class="num">Total</th><th class="num">Balance</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>${state.invoices.map(inv => `
            <tr>
              <td><strong>${esc(inv.invoice_number)}</strong></td>
              <td>${esc(inv.customer_name)}<br><small style="color:var(--ink-500)">${esc(inv.job_title || inv.customer_email)}</small></td>
              <td>${esc(inv.due_date)}</td>
              <td class="num">${money(inv.total)}</td>
              <td class="num"><strong>${money(inv.balance)}</strong></td>
              <td><span class="pill pill-${esc(inv.computed_status)}">${esc(statusLabel(inv.computed_status))}</span></td>
              <td class="num">
                <div style="display:flex;gap:5px;justify-content:flex-end;flex-wrap:wrap">
                  <a class="btn btn-outline btn-sm" target="_blank" href="${esc(inv.view_url)}">View / PDF</a>
                  <button class="btn btn-outline btn-sm" data-iedit="${inv.id}">Edit</button>
                  <button class="btn btn-green btn-sm" data-isend="${inv.id}">Email</button>
                  ${inv.customer_phone ? `<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="${esc(waLink(inv.customer_phone, `Hi ${inv.customer_name}, here is your invoice ${inv.invoice_number} (${money(inv.balance)} due) from John Kildunne Plastering: ${inv.view_url}`))}">WhatsApp</a>` : ''}
                  ${inv.balance > 0.004 ? `<button class="btn btn-primary btn-sm" data-ipay="${inv.id}">Record Paid</button>` : ''}
                  <button class="btn btn-danger btn-sm" data-idel="${inv.id}" title="Delete">&times;</button>
                </div>
              </td>
            </tr>`).join('')}
          </tbody>
        </table></div>` : '<div class="empty-state">No invoices yet. Click <strong>+ New Invoice</strong> or convert any quote into an invoice once you finish the job!</div>'}
    </div>`;

  document.getElementById('new-inv-btn').onclick = () => openDocModal('invoice');
  main.querySelectorAll('[data-iedit]').forEach(b => b.onclick = () => openDocModal('invoice', state.invoices.find(x => x.id === Number(b.dataset.iedit))));
  main.querySelectorAll('[data-isend]').forEach(b => b.onclick = async () => {
    try {
      const res = await api(`admin/invoices/${b.dataset.isend}/send`, { method: 'POST' });
      toast(res.mail?.message || 'Invoice email processed!');
      renderInvoices(main);
    } catch (e) { toast(e.message); }
  });
  main.querySelectorAll('[data-ipay]').forEach(b => b.onclick = () => {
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
  main.querySelectorAll('[data-idel]').forEach(b => b.onclick = async () => {
    if (!confirm('Delete this invoice?')) return;
    await api(`admin/invoices/${b.dataset.idel}`, { method: 'DELETE' });
    toast('Invoice deleted');
    renderInvoices(main);
  });
}

function openDocModal(type, existing = null, fromBooking = null) {
  const isQuote = type === 'quote';
  const s = state.settingsData?.settings || {};
  const priceList = state.settingsData?.price_list || [];
  const vatOn = s.vat_registered === '1';
  const defaultVat = existing ? Number(existing.vat_rate || 0) : (vatOn ? Number(s.vat_rate || 20) : 0);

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

  const bodyHtml = `
    <div class="form-row">
      <div class="field"><label>Customer Name *</label><input id="doc-name" value="${esc(custName)}"></div>
      <div class="field"><label>Customer Email (for sending)</label><input id="doc-email" type="email" value="${esc(custEmail)}"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Phone</label><input id="doc-phone" value="${esc(custPhone)}"></div>
      <div class="field"><label>Address / Postcode</label><input id="doc-addr" value="${esc(custAddr)}"></div>
    </div>
    <div class="form-row-3">
      <div class="field"><label>Job Summary Title</label><input id="doc-title" placeholder="e.g. Lounge walls &amp; ceiling skim" value="${esc(jobTitle)}"></div>
      <div class="field"><label>Issue Date</label><input id="doc-issue" type="date" value="${esc(existing?.issue_date || today)}"></div>
      <div class="field"><label>${isQuote ? 'Valid Until' : 'Due Date'}</label><input id="doc-due" type="date" value="${esc(dueOrValid)}"></div>
    </div>

    <div class="calc-box">
      <strong style="font-size:0.86rem">Room m&sup2; Calculator</strong> <span style="font-size:0.8rem;color:var(--ink-500)">(enter metres to add walls/ceiling line item)</span>
      <div class="calc-grid">
        <input id="c-len" type="number" step="0.1" placeholder="Length (m)">
        <input id="c-wid" type="number" step="0.1" placeholder="Width (m)">
        <input id="c-hgt" type="number" step="0.1" placeholder="Height (m)" value="2.4">
        <input id="c-opn" type="number" step="0.5" placeholder="Doors/win m²" value="3">
        <div style="display:flex;gap:4px">
          <button type="button" class="btn btn-outline btn-sm" id="c-add-walls" style="flex:1">+ Walls</button>
          <button type="button" class="btn btn-outline btn-sm" id="c-add-ceil" style="flex:1">+ Ceil</button>
        </div>
      </div>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px">
      <label style="font-size:0.85rem;font-weight:700">Work Items</label>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <select id="pl-picker" style="padding:6px 8px;border:1px solid var(--plaster-300);border-radius:5px;font-size:0.84rem">
          <option value="">+ Quick add from price list...</option>
          ${priceList.map((p, idx) => `<option value="${idx}">${esc(p.description)} (${money(p.rate)}/${esc(p.unit)})</option>`).join('')}
        </select>
        <button type="button" class="btn btn-outline btn-sm" id="add-line-btn">+ Blank Line</button>
      </div>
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

    <div class="field" style="margin-top:12px"><label>Notes</label><textarea id="doc-notes" rows="2">${esc(existing?.notes || (isQuote ? '' : (s.invoice_notes || '')))}</textarea></div>`;

  openModal(
    `${existing ? 'Edit' : 'New'} ${isQuote ? 'Quote' : 'Invoice'}${existing ? ' — ' + (isQuote ? existing.quote_number : existing.invoice_number) : ''}`,
    bodyHtml,
    `<button class="btn btn-outline" onclick="modalRoot.innerHTML=''">Cancel</button>
     <button class="btn btn-green" id="doc-save-btn">Save ${isQuote ? 'Quote' : 'Invoice'}</button>
     <button class="btn btn-primary" id="doc-save-send-btn">Save &amp; Email Customer</button>`
  );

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

  const addRow = (it = { description: '', qty: 1, unit: 'm²', unit_rate: 0 }) => {
    const row = document.createElement('div');
    row.className = 'line-row';
    row.innerHTML = `
      <input class="li-desc" placeholder="Description of work" value="${esc(it.description)}">
      <input class="li-qty" type="number" step="0.1" value="${esc(it.qty)}">
      <select class="li-unit">${['m²','m','day','room','item','hr'].map(u => `<option ${it.unit === u ? 'selected' : ''}>${u}</option>`).join('')}</select>
      <input class="li-rate" type="number" step="0.01" placeholder="Rate £" value="${esc(it.unit_rate)}">
      <div class="line-total">£0.00</div>
      <button type="button" class="btn btn-danger btn-sm li-del">&times;</button>`;
    row.querySelectorAll('input, select').forEach(el => el.addEventListener('input', recalc));
    row.querySelector('.li-del').onclick = () => { row.remove(); recalc(); };
    itemsWrap.appendChild(row);
    recalc();
  };

  items.forEach(addRow);
  document.getElementById('doc-vat-on').addEventListener('change', recalc);
  document.getElementById('add-line-btn').onclick = () => addRow({ description: '', qty: 1, unit: 'item', unit_rate: 0 });
  document.getElementById('pl-picker').onchange = e => {
    if (e.target.value === '') return;
    const p = priceList[Number(e.target.value)];
    if (p) addRow({ description: p.description, qty: 1, unit: p.unit, unit_rate: p.rate });
    e.target.value = '';
  };

  document.getElementById('c-add-walls').onclick = () => {
    const l = Number(document.getElementById('c-len').value) || 0;
    const w = Number(document.getElementById('c-wid').value) || 0;
    const h = Number(document.getElementById('c-hgt').value) || 2.4;
    const op = Number(document.getElementById('c-opn').value) || 0;
    const area = Math.max(0, Math.round((2 * (l + w) * h - op) * 10) / 10);
    if (area <= 0) return toast('Enter length & width in metres first.');
    addRow({ description: `Skim walls (${l}m × ${w}m × ${h}m room)`, qty: area, unit: 'm²', unit_rate: 10 });
  };
  document.getElementById('c-add-ceil').onclick = () => {
    const l = Number(document.getElementById('c-len').value) || 0;
    const w = Number(document.getElementById('c-wid').value) || 0;
    const area = Math.round(l * w * 10) / 10;
    if (area <= 0) return toast('Enter length & width in metres first.');
    addRow({ description: `Skim ceiling (${l}m × ${w}m room)`, qty: area, unit: 'm²', unit_rate: 12 });
  };

  const saveDoc = async (sendNow) => {
    const lineItems = [...itemsWrap.querySelectorAll('.line-row')].map(r => ({
      description: r.querySelector('.li-desc').value.trim(),
      qty: Number(r.querySelector('.li-qty').value) || 0,
      unit: r.querySelector('.li-unit').value,
      unit_rate: Number(r.querySelector('.li-rate').value) || 0,
    })).filter(i => i.description !== '');
    const vr = document.getElementById('doc-vat-on').checked ? (Number(s.vat_rate) || 20) : 0;

    try {
      const endpoint = isQuote ? 'admin/quotes' : 'admin/invoices';
      const saved = await api(endpoint, {
        method: 'POST',
        body: {
          id: existing?.id || 0,
          booking_id: existing?.booking_id || fromBooking?.id || null,
          quote_id: existing?.quote_id || null,
          customer_name: document.getElementById('doc-name').value.trim(),
          customer_email: document.getElementById('doc-email').value.trim(),
          customer_phone: document.getElementById('doc-phone').value.trim(),
          customer_addr: document.getElementById('doc-addr').value.trim(),
          job_title: document.getElementById('doc-title').value.trim(),
          issue_date: document.getElementById('doc-issue').value,
          valid_until: isQuote ? document.getElementById('doc-due').value : undefined,
          due_date: !isQuote ? document.getElementById('doc-due').value : undefined,
          vat_rate: vr,
          notes: document.getElementById('doc-notes').value,
          items: lineItems,
        },
      });
      const rec = isQuote ? saved.quote : saved.invoice;
      if (sendNow) {
        const mailRes = await api(`${endpoint}/${rec.id}/send`, { method: 'POST' });
        toast(mailRes.mail?.message || `${isQuote ? 'Quote' : 'Invoice'} sent!`);
      } else {
        toast(`${isQuote ? 'Quote' : 'Invoice'} saved!`);
      }
      closeModal();
      switchTab(isQuote ? 'quotes' : 'invoices');
    } catch (e) { toast(e.message); }
  };

  document.getElementById('doc-save-btn').onclick = () => saveDoc(false);
  document.getElementById('doc-save-send-btn').onclick = () => saveDoc(true);
}

/* ---------- 5. Gallery Photos (Upload, Google Sync, Hide, DELETE) ---------- */

async function renderGallery(main) {
  const data = await api('admin/photos');
  state.photos = data.photos || [];
  const sampleCount = state.photos.filter(p => p.source === 'sample').length;

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Gallery Photos</h1><p>Upload work photos, pull photos from your Google Business Profile, hide any you're unsure about, or permanently delete unwanted photos.</p></div>
      <div class="head-actions">
        <button class="btn btn-green" id="sync-google-photos-btn">Sync from Google Business</button>
        ${sampleCount > 0 ? `<button class="btn btn-danger" id="del-samples-btn">Delete ${sampleCount} Starter Sample(s)</button>` : ''}
      </div>
    </div>

    <div class="panel">
      <h2 style="margin-bottom:10px">Upload New Photos</h2>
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
          <img src="${esc(p.thumb_url)}" alt="${esc(p.caption)}">
          <div class="photo-card-body">
            <div class="photo-card-head">
              <span class="pill ${p.source === 'sample' ? 'pill-sample' : (p.source === 'google' ? 'pill-google' : 'pill-draft')}">${p.source === 'sample' ? 'Starter Sample' : (p.source === 'google' ? 'Google' : 'Uploaded')}</span>
              <span style="font-size:0.76rem;color:var(--ink-500)">${p.is_visible ? 'Live on site' : 'Hidden'}</span>
            </div>
            <input type="text" class="ph-cap" value="${esc(p.caption)}" aria-label="Photo caption">
            <select class="ph-cat" aria-label="Photo category">
              ${['skimming','ceilings','rendering','renovations','repairs'].map(c => `<option value="${c}" ${p.category === c ? 'selected' : ''}>${c[0].toUpperCase() + c.slice(1)}</option>`).join('')}
            </select>
            <div class="photo-card-actions">
              <button class="btn btn-outline btn-sm ph-save">Save</button>
              <button class="btn btn-outline btn-sm ph-toggle">${p.is_visible ? 'Hide' : 'Show'}</button>
              <button class="btn btn-danger btn-sm ph-del">Delete</button>
            </div>
          </div>
        </div>`).join('') || '<div class="panel empty-state" style="grid-column:1/-1">No photos yet — upload photos above or sync from Google Business!</div>'}
    </div>`;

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

  main.querySelectorAll('.photo-card').forEach(card => {
    const id = card.dataset.pid;
    card.querySelector('.ph-save').onclick = async () => {
      await api(`admin/photos/${id}`, {
        method: 'PUT',
        body: { caption: card.querySelector('.ph-cap').value, category: card.querySelector('.ph-cat').value },
      });
      toast('Photo updated!');
    };
    card.querySelector('.ph-toggle').onclick = async () => {
      const p = state.photos.find(x => x.id === Number(id));
      await api(`admin/photos/${id}`, { method: 'PUT', body: { is_visible: !p.is_visible } });
      toast(p.is_visible ? 'Photo hidden from site' : 'Photo shown on site');
      renderGallery(main);
    };
    card.querySelector('.ph-del').onclick = async () => {
      if (!confirm('Permanently delete this photo from your website?')) return;
      await api(`admin/photos/${id}`, { method: 'DELETE' });
      toast('Photo deleted permanently');
      renderGallery(main);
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

async function renderSettings(main) {
  const data = await api('admin/settings');
  state.settingsData = data;
  const s = data.settings;

  main.innerHTML = `
    <div class="page-head">
      <div><h1>Settings, Bank Details &amp; SEO</h1><p>Configure invoice bank details, Gmail/SMTP email sending, Google Places sync, Search Console, and your price list.</p></div>
      <div class="head-actions"><a class="btn btn-outline" href="/api/admin/backup">Download JSON Backup</a></div>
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

  document.getElementById('settings-form').addEventListener('submit', async e => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.target).entries());
    try {
      await api('admin/settings', { method: 'POST', body });
      toast('Settings saved!');
      renderSettings(main);
    } catch (ex) { toast(ex.message); }
  });

  document.getElementById('test-mail-btn').onclick = async () => {
    try {
      const res = await api('admin/test-email', { method: 'POST' });
      toast(res.message || (res.ok ? 'Test email sent!' : 'Test email failed.'));
      renderSettings(main);
    } catch (e) { toast(e.message); }
  };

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
