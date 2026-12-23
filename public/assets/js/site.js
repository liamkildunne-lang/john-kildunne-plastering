'use strict';

document.addEventListener('DOMContentLoaded', () => {
  // Mobile menu toggle
  const navToggle = document.getElementById('nav-toggle');
  const navLinks = document.getElementById('nav-links');
  if (navToggle && navLinks) {
    navToggle.addEventListener('click', () => {
      const open = navLinks.classList.toggle('open');
      navToggle.setAttribute('aria-expanded', String(open));
    });
    navLinks.querySelectorAll('a').forEach(a => {
      a.addEventListener('click', () => {
        navLinks.classList.remove('open');
        navToggle.setAttribute('aria-expanded', 'false');
      });
    });
  }

  // Service cards pre-select the matching dropdown option in the quote form
  const serviceSelect = document.getElementById('service_type');
  document.querySelectorAll('[data-service]').forEach(link => {
    link.addEventListener('click', () => {
      const target = link.getAttribute('data-service');
      if (serviceSelect && target) {
        for (const opt of serviceSelect.options) {
          if (opt.value === target || opt.text === target) {
            serviceSelect.value = opt.value;
            break;
          }
        }
      }
    });
  });

  // Gallery category filter
  const filterBtns = document.querySelectorAll('.filter-btn');
  const galleryCards = document.querySelectorAll('.gallery-card');
  filterBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      const f = btn.getAttribute('data-filter');
      filterBtns.forEach(b => b.classList.toggle('active', b === btn));
      galleryCards.forEach(card => {
        const cat = card.getAttribute('data-category');
        const isBA = card.getAttribute('data-ba') === '1';
        const match = f === 'all' || (f === 'before-after' ? isBA : cat === f);
        card.classList.toggle('hidden', !match);
      });
    });
  });

  // Interactive Before & After comparison sliders
  document.querySelectorAll('.ba-compare').forEach(wrap => {
    const range = wrap.querySelector('.ba-range');
    if (!range) return;
    const syncPos = () => wrap.style.setProperty('--pos', `${range.value}%`);
    range.addEventListener('input', syncPos);
    range.addEventListener('change', syncPos);
    syncPos();
  });

  // Accessible Lightbox (supports both single photo and Before & After slider)
  const lightbox = document.getElementById('lightbox');
  const lbImg = document.getElementById('lightbox-img');
  const lbBa = document.getElementById('lightbox-ba');
  const lbAfterImg = document.getElementById('lb-after-img');
  const lbBeforeImg = document.getElementById('lb-before-img');
  const lbBaRange = document.getElementById('lb-ba-range');
  const lbCap = document.getElementById('lightbox-caption');
  const lbClose = document.getElementById('lightbox-close');

  const openLightbox = card => {
    if (!lightbox) return;
    const isBA = card.getAttribute('data-ba') === '1' && lbBa && lbAfterImg && lbBeforeImg;
    if (isBA) {
      if (lbImg) lbImg.hidden = true;
      lbBa.hidden = false;
      lbAfterImg.src = card.getAttribute('data-full') || '';
      lbAfterImg.alt = 'After: ' + (card.getAttribute('data-caption') || '');
      lbBeforeImg.src = card.getAttribute('data-before-full') || '';
      lbBeforeImg.alt = 'Before: ' + (card.getAttribute('data-caption') || '');
      if (lbBaRange) lbBaRange.value = '50';
      lbBa.style.setProperty('--pos', '50%');
    } else {
      if (lbBa) lbBa.hidden = true;
      if (lbImg) {
        lbImg.hidden = false;
        lbImg.src = card.getAttribute('data-full') || '';
        lbImg.alt = card.getAttribute('data-caption') || '';
      }
    }
    if (lbCap) lbCap.textContent = card.getAttribute('data-caption') || '';
    lightbox.classList.add('open');
    document.body.style.overflow = 'hidden';
  };
  const closeLightbox = () => {
    if (!lightbox) return;
    lightbox.classList.remove('open');
    document.body.style.overflow = '';
  };

  galleryCards.forEach(card => {
    const isBA = card.getAttribute('data-ba') === '1';
    if (isBA) {
      const expandBtn = card.querySelector('.ba-expand-btn');
      if (expandBtn) expandBtn.addEventListener('click', e => { e.stopPropagation(); openLightbox(card); });
      return;
    }
    card.addEventListener('click', () => openLightbox(card));
    card.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openLightbox(card);
      }
    });
  });
  if (lbClose) lbClose.addEventListener('click', closeLightbox);
  if (lightbox) {
    lightbox.addEventListener('click', e => {
      if (e.target === lightbox) closeLightbox();
    });
  }
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeLightbox();
  });

  // Photo preview on quote booking form
  const fileInput = document.getElementById('job_photos');
  const previews = document.getElementById('photo-previews');
  if (fileInput && previews) {
    fileInput.addEventListener('change', () => {
      previews.innerHTML = '';
      const files = Array.from(fileInput.files || []).slice(0, 4);
      files.forEach(file => {
        if (!file.type.startsWith('image/')) return;
        const img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.alt = file.name;
        img.onload = () => URL.revokeObjectURL(img.src);
        previews.appendChild(img);
      });
    });
  }

  // Quote booking form submission
  const form = document.getElementById('quote-form');
  const alertBox = document.getElementById('booking-alert');
  const successBox = document.getElementById('booking-success');
  const refEl = document.getElementById('booking-ref');
  const submitBtn = document.getElementById('submit-quote-btn');
  const newBookingBtn = document.getElementById('new-booking-btn');

  const showAlert = (msg, type = 'error') => {
    if (!alertBox) return;
    alertBox.textContent = msg;
    alertBox.className = `form-alert show ${type}`;
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  };

  if (form) {
    form.addEventListener('submit', async e => {
      e.preventDefault();
      if (alertBox) alertBox.className = 'form-alert';

      const name = form.customer_name.value.trim();
      const phone = form.phone.value.trim();
      const email = form.email.value.trim();
      const postcode = form.postcode.value.trim();
      if (!name || !phone || !email || !postcode) {
        showAlert('Please fill in your name, phone number, email address, and postcode so John can get back to you.');
        return;
      }

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Sending your request...';
      }

      try {
        const res = await fetch('/api/book-quote', {
          method: 'POST',
          body: new FormData(form),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          showAlert(data.error || 'Sorry, something went wrong. Please call John directly.');
          return;
        }
        form.hidden = true;
        if (refEl) refEl.textContent = data.ref || 'JKP-OK';
        if (successBox) successBox.hidden = false;
        successBox?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      } catch (err) {
        showAlert('Could not send right now — please check your connection or call John directly.');
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = 'Request My Free Quote Visit';
        }
      }
    });
  }

  if (newBookingBtn && form && successBox) {
    newBookingBtn.addEventListener('click', () => {
      form.reset();
      if (previews) previews.innerHTML = '';
      form.hidden = false;
      successBox.hidden = true;
    });
  }
});
