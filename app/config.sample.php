<?php
// Copy this file to app/config.php on the server and adjust as needed.
// config.php is git-ignored so passwords and API keys never end up in GitHub.
return [
    // Public site URL used in canonical SEO links, sitemaps, emails, and customer quote/invoice links.
    'base_url' => 'https://johnkildunneplastering.co.uk',

    // SQLite database file stored outside public/ so nobody can download it.
    'db_path' => __DIR__ . '/../data/plastering.sqlite',

    // Local UK timezone for quote visit dates, invoice dates, and timestamps.
    'timezone' => 'Europe/London',

    // Optional SMTP defaults. Settings saved inside Admin -> Settings -> Email override these.
    // For Gmail (Johnkildunne@gmail.com): smtp_host = smtp.gmail.com, smtp_port = 465, smtp_secure = ssl
    // with a 16-character Google App Password (NOT John's regular Gmail password).
    // For Namecheap Private Email: mail.privateemail.com, port 465, ssl.
    'mail' => [
        'from_email'  => 'Johnkildunne@gmail.com',
        'from_name'   => 'John Kildunne Plastering',
        'reply_to'    => 'Johnkildunne@gmail.com',
        'smtp_host'   => 'smtp.gmail.com',
        'smtp_port'   => 465,
        'smtp_secure' => 'ssl', // 'ssl' (465) or 'tls' (587)
        'smtp_user'   => 'Johnkildunne@gmail.com',
        'smtp_pass'   => '',
        // When true (or when smtp_pass is blank), emails are safely written to data/mail.log instead of failing.
        'log_only'    => false,
    ],

    // Where new quote booking alerts are sent.
    'notify_email' => 'Johnkildunne@gmail.com',

    // Optional Google Sign-In for /admin/. Overridable inside Admin -> Settings -> Google Sign-In.
    // Authorized Redirect URI to add in Google Cloud Console:
    //   https://johnkildunneplastering.co.uk/api/auth/google/callback
    'google_oauth' => [
        'client_id'      => '',
        'client_secret'  => '',
        'allowed_emails' => ['Johnkildunne@gmail.com'],
    ],
];
