# John Kildunne Plastering

Production website, online quote booking system, and tradesman admin portal (quotes, room m² calculator, invoicing, payment tracking, Google Business reviews & photo curation gallery) for **John Kildunne Plastering** in **Thelwall, Warrington, Cheshire**.

## Highlights
- **Heritage Green & Celtic Gold branding** matched directly to John's circular logo badge.
- **Online Quote Booking**: Customers choose their service, room scope, preferred visit date/time, and can attach up to 4 photos directly from their phone.
- **Standalone App (`/app/index.html`), Android APK (`android/`) & Admin Portal (`/admin/`)**: Dedicated signed Android APK v1.1.0 (`JohnKildunnePlastering.apk`, edge-to-edge safe-area fix, published via GitHub Actions) powered by a clean standalone mobile app shell with a **cheeseburger slide-out drawer**, quick **`+ New`** menu, and **Sign in with Google** (OAuth 2.0, strict John-only allowlist; external Chrome handoff `jkpadmin://auth` in the app):
  - **Work Calendar**: interactive monthly & day agenda view showing scheduled jobs, quote visits, multi-day job spans, and **how much money is quoted for each day** & month
  - **Customers Directory**: searchable contact book with **Sort** (Name A–Z / Z–A, Date Added Newest/Oldest, Most Invoiced, Most Owed, Most Jobs), **Filter chips** (All, Owes Money, Has Jobs, Has Phone, Has Email, Added This Month), summary totals, WhatsApp links, and a **Phone Contacts** import button in the Android app
  - **Reports & Slicers**: interactive reporting with **Date Range presets** (including UK Tax Year 6 Apr–5 Apr & Custom), Status, Service Type, Payment Method, and Customer slicers, live KPI cards, Monthly Revenue chart, clickable Service & Payment Method bars, Top Customers ranking, and **Export Filtered CSV**
  - **Before & After Job Photos + Close Off Job**: attach before photos on quotes, snap/upload after photos when finishing jobs, optionally publish finished photos straight to the website Work Gallery, and close off jobs/mark linked invoices paid in one step
  - Quote requests & visits pipeline (one-tap Call, WhatsApp, Google Maps Directions, confirm visit email)
  - Quote builder with built-in **Room m² Calculator**, UK plastering price list, direct **branded A4 PDF download** & **Share PDF** (attaches PDF straight into WhatsApp on Android!), online customer quote acceptance (`/view.php?type=quote&token=...`), and 1-click conversion to invoice
  - Invoicing with **editable or auto invoice numbers** (`INV-1001`), **inline bank transfer details** right inside the invoice form, Email & WhatsApp PDF sharing, direct PDF download & printable A4 view, **Record Paid** (full or part payment), and CSV accountant export
  - **Gallery Photo Manager**: Upload work photos, sync from Google Business Profile via the official Google Places API, hide/show, or permanently **delete** any photo you don't want on the site
  - **Google Reviews Manager**: Sync reviews via Places API or paste/edit reviews manually
- **Local SEO**: `HomeAndConstructionBusiness` & `FAQPage` JSON-LD structured data for Thelwall (WA4), Warrington, Lymm, Stockton Heath & Cheshire, OpenGraph share card, `robots.txt`, dynamic `/sitemap.xml`, and Google Search Console verification tag support.

## Quick Local Run
```bash
php -S 127.0.0.1:8088 -t public router.php
```
Visit `http://localhost:8088` for the public website and `http://localhost:8088/admin/` for first-time admin setup.

## Hosting on Hostinger VPS (`72.61.206.212`) + Namecheap
See [DEPLOY.md](DEPLOY.md) for step-by-step instructions (runs safely side-by-side with `craic.online`).
