# Putting John Kildunne Plastering Live (`johnkildunneplastering.co.uk`)

This site runs **side-by-side** with `craic.online` on your existing Hostinger Ubuntu 24.04 VPS (**`72.61.206.212`**, `srv2267485.hstgr.cloud`) — no extra hosting needed, and it will **not** touch `craic.online`.

---

## 1. Point `johnkildunneplastering.co.uk` on Namecheap
1. Log into **Namecheap** → **Domain List** → **Manage** next to `johnkildunneplastering.co.uk` → **Advanced DNS**.
2. Add these two **A Records** (delete any default parking A/CNAME/URL Redirect records for `@` and `www`):

| Type | Host | Value | TTL |
|---|---|---|---|
| A Record | `@` | `72.61.206.212` | Automatic |
| A Record | `www` | `72.61.206.212` | Automatic |

DNS usually updates in 5–30 minutes.

---

## 2. Install on your Hostinger VPS (`72.61.206.212`)
1. Open Hostinger hPanel → **VPS** → `srv2267485.hstgr.cloud` → **Web console** (or SSH as `root@72.61.206.212`).
2. Copy and paste this single command:

```bash
git clone https://github.com/liamkildunne-lang/john-kildunne-plastering.git /var/www/johnkildunneplastering.co.uk && bash /var/www/johnkildunneplastering.co.uk/deploy/setup.sh
```

What this does automatically:
- Sets up permissions for the SQLite database (`data/plastering.sqlite`) and photo uploads.
- Adds the Nginx site config for `johnkildunneplastering.co.uk` (without modifying `craic.online`).
- Fetches a free Let's Encrypt **HTTPS** certificate (or retries automatically every 5 minutes once Namecheap DNS arrives).
- Installs a 5-minute **auto-update cron** so pushing to GitHub updates the live site automatically.

---

## 3. First-Time Admin Setup (for John)
1. Visit **`https://johnkildunneplastering.co.uk/admin/`** on your phone or laptop.
2. Create the admin password for `Johnkildunne@gmail.com`.
3. Add **John's Bank Details** (Account Name, Sort Code, Account Number) in **Settings & SEO** so they automatically appear on emailed invoices and printable A4 PDFs.
4. Tip: On John's phone, open `/admin/` in Chrome/Safari and tap **Add to Home Screen** — it behaves like an app!

---

## 4. Connect `Johnkildunne@gmail.com` for Sending Quotes & Invoices
Without this, booking notifications, quotes, and invoices are safely logged to `data/mail.log` so nothing is lost.

To send live emails straight from `Johnkildunne@gmail.com`:
1. Make sure **2-Step Verification** is turned on in John's Google Account security settings.
2. Go to **Google Account → Security → App passwords** and generate a 16-character password named `Plastering Website`.
3. Either paste it directly inside **`/admin/` → Settings & SEO → Email Sending** (with host `smtp.gmail.com`, port `465`, SSL, username `Johnkildunne@gmail.com`) and click **Send Test Email** — **OR** run this in the Hostinger terminal:
   ```bash
   bash /var/www/johnkildunneplastering.co.uk/deploy/set-mail.sh
   ```

---

## 5. Pull Google Business Reviews & Photos (and Delete Unwanted Photos)
Google blocks automated scraping, so the admin portal includes an official **Google Places API** sync:
1. Go to [Google Cloud Console](https://console.cloud.google.com/), enable **Places API (New)** on a free-tier project, and create an API key.
2. In **`/admin/` → Gallery Photos** (or **Google Reviews**), click **Sync from Google Business**, paste the API key, and leave Place ID blank (it automatically locates *John Kildunne Plastering, Thelwall*).
3. All pulled photos download directly onto your server so you can **edit captions, hide, or permanently Delete** any photos you don't think are good enough!
4. You can also delete the 4 starter showcase photos in one click (**Delete 4 Starter Sample(s)**) and upload photos directly from John's phone camera roll.

---

## 5b. Enable "Sign in with Google" on `/admin/`
So John can log into `/admin/` with one tap using `Johnkildunne@gmail.com`:
1. Open [Google Cloud Console](https://console.cloud.google.com/) (same project you use for the Places API key) → **APIs & Services → OAuth consent screen** → choose **External** (or Testing with `Johnkildunne@gmail.com` added as a test user, or Publish the app).
2. Go to **APIs & Services → Credentials → Create Credentials → OAuth client ID** → Application type: **Web application**.
3. Under **Authorized redirect URIs**, add:
   ```text
   https://johnkildunneplastering.co.uk/api/auth/google/callback
   ```
4. Copy the **Client ID** and **Client Secret**, then paste them into **`/admin/` → Settings & SEO → Google Sign-In (Admin Login)** and click **Save All Settings** — **OR** run this in the Hostinger terminal:
   ```bash
   bash /var/www/johnkildunneplastering.co.uk/deploy/set-google-auth.sh
   ```
5. Next time John visits `/admin/`, a **Sign in with Google** button appears at the top of the login card! Only emails listed in *Allowed Google Admin Emails* (default `Johnkildunne@gmail.com`) are allowed in.

---

## 5c. Install John's Standalone Android App (APK v1.2.0)
The dedicated Android app (`JohnKildunnePlastering.apk`, built from `android/`) loads the standalone mobile app at `/app/index.html`, opening straight onto the **Calendar** at the top of the screen with **+ Book Job** and **+ Book Viewing**, a slide-out cheeseburger menu (*Calendar, Contacts, Jobs: Bookings/Quotes/Invoices, Reports, Website: Edit Website/Gallery/Google Reviews/Settings*), **MFA (Google or Microsoft Authenticator)**, and Android 15 safe-area insets:
1. On John's Android phone, download the latest APK either directly from:
   `https://github.com/liamkildunne-lang/john-kildunne-plastering/releases/latest/download/JohnKildunnePlastering.apk`
   or by opening `/admin/` (or `/app/index.html`) → **Settings** → **Download Android APK**.
2. Tap the downloaded `JohnKildunnePlastering.apk` file. If Android asks, tap **Settings** → turn on **Allow from this source** ("Install unknown apps") once, then tap **Install** (upgrades previous versions in place with the same signing key).
3. Open **John Kildunne** from the home screen and sign in (Google Sign-In or password).
4. Optional **Two-Factor Authentication (MFA):** Go to **Settings → Two-Factor Authentication (MFA)** and tap **Set up with Google Authenticator** or **Set up with Microsoft Authenticator**. On the same phone tap **Open in Authenticator App** (or scan the QR code from a second device), enter the 6-digit code, and save your 8 recovery codes.
5. When prompted, tap **Allow** for:
   - **Contacts** — lets John tap **Phone Contacts** to pull customer names, phone numbers, emails, and addresses straight from his phone.
   - **Camera** — lets John snap **Before** photos for quotes and **After** photos when closing off finished jobs.
6. Future updates pushed to `android/` automatically rebuild and update the `android-latest` GitHub Release via `.github/workflows/android.yml`.

---

## 6. Google Search Console & Local SEO Checklist
The site already includes `HomeAndConstructionBusiness` + `FAQPage` JSON-LD schema, Thelwall/Warrington geo meta tags, OpenGraph card (`og-card.jpg`), `robots.txt`, and dynamic `sitemap.xml`.

After the site is live on HTTPS:
1. Open [Google Search Console](https://search.google.com/search-console) → Add property `https://johnkildunneplastering.co.uk`.
2. Choose **HTML tag** verification, copy just the `content="..."` value, and paste it into **`/admin/` → Settings & SEO → Google Search Console Verification Code**.
3. Submit sitemap: `https://johnkildunneplastering.co.uk/sitemap.xml`.
4. Add `https://johnkildunneplastering.co.uk` as the **Website** URL inside John's Google Business Profile (`https://share.google/jldKAGl9YMtVJDNqP`).

---

## Backups, Forgotten Password & MFA Recovery
- **Download backup anytime:** `/admin/` → Settings → **Download JSON Backup**.
- **Reset admin password via SSH:**
  ```bash
  sudo -u www-data php /var/www/johnkildunneplastering.co.uk/deploy/reset-password.php "NewStrongPassword"
  ```
- **Reset MFA (if phone & recovery codes are lost) via SSH:**
  ```bash
  sudo -u www-data php /var/www/johnkildunneplastering.co.uk/deploy/reset-mfa.php
  ```
