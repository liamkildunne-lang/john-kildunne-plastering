# John Kildunne Plastering

Production website, online quote booking system, and tradesman admin portal (quotes, room m² calculator, invoicing, payment tracking, Google Business reviews & photo curation gallery) for **John Kildunne Plastering** in **Thelwall, Warrington, Cheshire**.

## Highlights
- **Heritage Green & Celtic Gold branding** matched directly to John's circular logo badge.
- **Online Quote Booking**: Customers choose their service, room scope, preferred visit date/time, and can attach up to 4 photos directly from their phone.
- **Standalone App (`/app/index.html`), Android APK (`android/`) & Admin Portal (`/admin/`)**: Dedicated signed Android APK v1.2.0 (`JohnKildunnePlastering.apk`, edge-to-edge safe-area fix, `otpauth://` support, published via GitHub Actions; loads `/app/index.html` live so UI updates apply automatically once deployed) with a structured **cheeseburger slide-out drawer** (*Dashboard, Calendar, Contacts, Jobs: Bookings/Quotes/Invoices/Rates, Reports, Website: Edit Website/Gallery/Google Reviews/Settings*), quick **`+ New`** menu, **Sign in with Google**, and **MFA (Google Authenticator & Microsoft Authenticator)** with QR setup, 30-day trusted devices, and 8 recovery codes:
  - **Dashboard (opens first)**: quick action buttons (`+ Book Job`, `+ Book Viewing`, `+ New Quote`, `+ New Invoice`, `Calendar`), clickable KPI cards, and active quote requests & jobs
  - **Calendar**: monthly calendar right at the top of the page with **`+ Book Job`** and **`+ Book Viewing`** buttons, daily quoted totals, viewing-to-quote/job quick buttons, **`Turn into Invoice`**, day agenda, and **Unscheduled Quotes & Jobs** at the bottom so quotes saved without a work date can be scheduled onto any date
  - **Contacts Directory**: searchable contact book with **Sort** (Name A–Z / Z–A, Date Added Newest/Oldest, Most Invoiced, Most Owed, Most Jobs), **Filter chips**, summary totals, WhatsApp links, and a **Phone Contacts** import button in the Android app
  - **Rates & Price List (dedicated section under Jobs)**: add, search, edit (Description, Unit, Rate £), save individually or bulk **Save All Changes**, and delete standard rates used across Quotes and Invoices
  - **Reports & Slicers**: interactive reporting with **Date Range presets** (including UK Tax Year 6 Apr–5 Apr & Custom), Status, Service Type, Payment Method, and Customer slicers, live KPI cards, Monthly Revenue chart, clickable Service & Payment Method bars, Top Customers ranking, and **Export Filtered CSV**
  - **Edit Website**: reorder or hide/show homepage sections, toggle an announcement banner, and edit hero wording, About section, Services cards, and FAQs live
  - **Before & After Job Photos + Close Off Job**: attach before photos on quotes, snap/upload after photos when finishing jobs, optionally publish finished photos straight to the website Work Gallery, and close off jobs/mark linked invoices paid in one step
  - Quote requests & visits pipeline (one-tap Call, WhatsApp, Google Maps Directions, confirm visit email)
  - Quote builder with inline **Add / Edit Saved Rates** drawer (plus **`★ Save to Rates`** on every line item & dedicated **Rates** section), clearly labeled mobile-friendly `Qty`/`Unit`/`Rate (£)` cards, direct **branded A4 PDF download** & **Share PDF** (attaches PDF straight into WhatsApp on Android!), online customer quote acceptance (`/view.php?type=quote&token=...`), **`Mark Complete`**, **`Work Complete → Turn into Invoice`** (duplicate-safe, links quote & invoice), and clearly labeled **`Delete`** on cards and inside the edit modal
  - Invoicing with mobile-first cards, filter/search, inline **Add / Edit Saved Rates** drawer, **editable or auto invoice numbers** (`INV-1001`), **inline bank transfer details** right inside the invoice form, Email & WhatsApp PDF sharing, direct PDF download & printable A4 view, **Record Paid** (full or part payment), clearly labeled **`Delete`** (reverts linked quote/booking from `invoiced` back to `completed` if last invoice), and CSV accountant export
  - **Gallery Photo Manager**: Upload interactive **Before & After comparison sliders** (or attach a Before photo to any existing image), upload work photos, sync from Google Business Profile via the official Google Places API, hide/show, or permanently **delete** any photo you don't want on the site
  - **Google Reviews Manager**: Sync reviews via Places API or paste/edit reviews manually
- **Local SEO**: `HomeAndConstructionBusiness` & `FAQPage` JSON-LD structured data for Thelwall (WA4), Warrington, Lymm, Stockton Heath & Cheshire, OpenGraph share card, `robots.txt`, dynamic `/sitemap.xml`, and Google Search Console verification tag support.

## Quick Local Run
```bash
php -S 127.0.0.1:8088 -t public router.php
```
Visit `http://localhost:8088` for the public website and `http://localhost:8088/admin/` for first-time admin setup.

## Hosting on Hostinger VPS (`72.61.206.212`) + Namecheap
See [DEPLOY.md](DEPLOY.md) for step-by-step instructions (runs safely side-by-side with `craic.online`).
