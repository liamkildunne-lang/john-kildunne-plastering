-- John Kildunne Plastering SQLite schema (idempotent)

CREATE TABLE IF NOT EXISTS settings (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS admins (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    email             TEXT NOT NULL UNIQUE COLLATE NOCASE,
    name              TEXT NOT NULL,
    password_hash     TEXT NOT NULL,
    mfa_enabled       INTEGER NOT NULL DEFAULT 0,
    mfa_secret        TEXT NOT NULL DEFAULT '',
    mfa_provider      TEXT NOT NULL DEFAULT '',
    mfa_recovery_json TEXT NOT NULL DEFAULT '[]',
    mfa_enabled_at    TEXT,
    created_at        TEXT NOT NULL,
    last_login_at     TEXT
);

CREATE TABLE IF NOT EXISTS mfa_trusted_devices (
    token_hash TEXT PRIMARY KEY,
    admin_id   INTEGER NOT NULL,
    label      TEXT NOT NULL DEFAULT '',
    expires_at INTEGER NOT NULL,
    created_at TEXT NOT NULL,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    ip         TEXT NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts(ip, created_at);

CREATE TABLE IF NOT EXISTS bookings (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    ref              TEXT NOT NULL UNIQUE,
    customer_name    TEXT NOT NULL,
    phone            TEXT NOT NULL,
    email            TEXT NOT NULL,
    address          TEXT NOT NULL DEFAULT '',
    postcode         TEXT NOT NULL DEFAULT '',
    service_type     TEXT NOT NULL DEFAULT 'Skimming & Re-Skimming',
    room_scope       TEXT NOT NULL DEFAULT '',
    description      TEXT NOT NULL DEFAULT '',
    preferred_date   TEXT NOT NULL DEFAULT '',
    preferred_slot   TEXT NOT NULL DEFAULT 'Flexible',
    alt_date         TEXT NOT NULL DEFAULT '',
    confirmed_visit  TEXT NOT NULL DEFAULT '',
    visit_date       TEXT NOT NULL DEFAULT '',
    work_date        TEXT NOT NULL DEFAULT '',
    work_end_date    TEXT NOT NULL DEFAULT '',
    quoted_amount    REAL NOT NULL DEFAULT 0,
    customer_id      INTEGER,
    completed_at     TEXT,
    photos_json      TEXT NOT NULL DEFAULT '[]',
    status           TEXT NOT NULL DEFAULT 'new',
    admin_notes      TEXT NOT NULL DEFAULT '',
    source           TEXT NOT NULL DEFAULT 'website',
    ip_address       TEXT NOT NULL DEFAULT '',
    created_at       TEXT NOT NULL,
    updated_at       TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_bookings_status ON bookings(status);

CREATE TABLE IF NOT EXISTS quotes (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    quote_number    TEXT NOT NULL UNIQUE,
    booking_id      INTEGER,
    token           TEXT NOT NULL UNIQUE,
    customer_name   TEXT NOT NULL,
    customer_email  TEXT NOT NULL,
    customer_phone  TEXT NOT NULL DEFAULT '',
    customer_addr   TEXT NOT NULL DEFAULT '',
    job_title       TEXT NOT NULL DEFAULT '',
    issue_date      TEXT NOT NULL,
    valid_until     TEXT NOT NULL,
    work_date       TEXT NOT NULL DEFAULT '',
    work_end_date   TEXT NOT NULL DEFAULT '',
    subtotal        REAL NOT NULL DEFAULT 0,
    vat_rate        REAL NOT NULL DEFAULT 0,
    vat_amount      REAL NOT NULL DEFAULT 0,
    total           REAL NOT NULL DEFAULT 0,
    notes           TEXT NOT NULL DEFAULT '',
    terms           TEXT NOT NULL DEFAULT '',
    status          TEXT NOT NULL DEFAULT 'draft',
    sent_at         TEXT,
    accepted_at     TEXT,
    accepted_by     TEXT,
    created_at      TEXT NOT NULL,
    updated_at      TEXT NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS quote_items (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    quote_id    INTEGER NOT NULL,
    description TEXT NOT NULL,
    qty         REAL NOT NULL DEFAULT 1,
    unit        TEXT NOT NULL DEFAULT 'm²',
    unit_rate   REAL NOT NULL DEFAULT 0,
    line_total  REAL NOT NULL DEFAULT 0,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS invoices (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_number  TEXT NOT NULL UNIQUE,
    booking_id      INTEGER,
    quote_id        INTEGER,
    token           TEXT NOT NULL UNIQUE,
    customer_name   TEXT NOT NULL,
    customer_email  TEXT NOT NULL,
    customer_phone  TEXT NOT NULL DEFAULT '',
    customer_addr   TEXT NOT NULL DEFAULT '',
    job_title       TEXT NOT NULL DEFAULT '',
    issue_date      TEXT NOT NULL,
    due_date        TEXT NOT NULL,
    subtotal        REAL NOT NULL DEFAULT 0,
    vat_rate        REAL NOT NULL DEFAULT 0,
    vat_amount      REAL NOT NULL DEFAULT 0,
    total           REAL NOT NULL DEFAULT 0,
    amount_paid     REAL NOT NULL DEFAULT 0,
    notes           TEXT NOT NULL DEFAULT '',
    status          TEXT NOT NULL DEFAULT 'draft',
    sent_at         TEXT,
    paid_at         TEXT,
    created_at      TEXT NOT NULL,
    updated_at      TEXT NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS invoice_items (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id  INTEGER NOT NULL,
    description TEXT NOT NULL,
    qty         REAL NOT NULL DEFAULT 1,
    unit        TEXT NOT NULL DEFAULT 'item',
    unit_rate   REAL NOT NULL DEFAULT 0,
    line_total  REAL NOT NULL DEFAULT 0,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS invoice_payments (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    amount     REAL NOT NULL,
    method     TEXT NOT NULL DEFAULT 'Bank transfer',
    paid_date  TEXT NOT NULL,
    reference  TEXT NOT NULL DEFAULT '',
    notes      TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS price_list (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    description TEXT NOT NULL,
    unit        TEXT NOT NULL DEFAULT 'm²',
    rate        REAL NOT NULL DEFAULT 0,
    sort_order  INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS photos (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    filename          TEXT NOT NULL,
    thumb_file        TEXT NOT NULL DEFAULT '',
    before_filename   TEXT NOT NULL DEFAULT '',
    before_thumb_file TEXT NOT NULL DEFAULT '',
    storage_dir       TEXT NOT NULL DEFAULT 'uploads/gallery',
    caption           TEXT NOT NULL DEFAULT '',
    category          TEXT NOT NULL DEFAULT 'skimming',
    source            TEXT NOT NULL DEFAULT 'upload',
    external_id       TEXT NOT NULL DEFAULT '',
    is_visible        INTEGER NOT NULL DEFAULT 1,
    sort_order        INTEGER NOT NULL DEFAULT 0,
    created_at        TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS reviews (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    author_name    TEXT NOT NULL,
    rating         INTEGER NOT NULL DEFAULT 5,
    review_text    TEXT NOT NULL,
    relative_date  TEXT NOT NULL DEFAULT '',
    owner_reply    TEXT NOT NULL DEFAULT '',
    source         TEXT NOT NULL DEFAULT 'google',
    external_id    TEXT NOT NULL DEFAULT '',
    is_visible     INTEGER NOT NULL DEFAULT 1,
    sort_order     INTEGER NOT NULL DEFAULT 0,
    created_at     TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS rate_limits (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    bucket     TEXT NOT NULL,
    ip         TEXT NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rate_limits ON rate_limits(bucket, ip, created_at);

CREATE TABLE IF NOT EXISTS customers (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    name       TEXT NOT NULL,
    phone      TEXT NOT NULL DEFAULT '',
    email      TEXT NOT NULL DEFAULT '',
    address    TEXT NOT NULL DEFAULT '',
    postcode   TEXT NOT NULL DEFAULT '',
    notes      TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_customers_name ON customers(name);

CREATE TABLE IF NOT EXISTS job_photos (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id  INTEGER,
    quote_id    INTEGER,
    phase       TEXT NOT NULL DEFAULT 'before',
    filename    TEXT NOT NULL,
    thumb_file  TEXT NOT NULL DEFAULT '',
    caption     TEXT NOT NULL DEFAULT '',
    created_at  TEXT NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (quote_id)   REFERENCES quotes(id)   ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_job_photos_booking ON job_photos(booking_id, phase);
CREATE INDEX IF NOT EXISTS idx_job_photos_quote   ON job_photos(quote_id, phase);

CREATE TABLE IF NOT EXISTS oauth_states (
    state      TEXT PRIMARY KEY,
    is_app     INTEGER NOT NULL DEFAULT 0,
    expires_at INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS app_login_tokens (
    token      TEXT PRIMARY KEY,
    admin_id   INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);
