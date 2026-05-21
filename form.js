<?php
// =============================================================
//  php-contact-mailer — Configuration
//  Copy this to config/config.php and fill in your values.
// =============================================================

return [

    // --- SMTP Settings (works with Gmail, Mailgun, SendGrid, etc.) ---
    'smtp_host'     => 'smtp.gmail.com',          // Your SMTP server
    'smtp_port'     => 587,                        // 587 = TLS  |  465 = SSL
    'smtp_secure'   => 'tls',                      // 'tls' or 'ssl'
    'smtp_user'     => 'you@gmail.com',            // SMTP username
    'smtp_pass'     => 'your_app_password_here',   // App password (not your main password)

    // --- Email Addresses ---
    'from_email'    => 'noreply@yourdomain.com',
    'from_name'     => 'Your Name',
    'to_email'      => 'you@yourdomain.com',       // Where you receive messages
    'to_name'       => 'Your Name',

    // --- Database (for logging) ---
    'db_host'       => '127.0.0.1',
    'db_name'       => 'php_mailer',
    'db_user'       => 'root',
    'db_pass'       => '',
    'db_charset'    => 'utf8mb4',

    // --- Rate Limiting ---
    'rate_limit_per_hour' => 5,                   // Max submissions per IP per hour

    // --- Misc ---
    'site_name'     => 'PHP Contact Mailer',
    'site_url'      => 'https://yourdomain.com',
    'debug'         => false,                     // Set true to see SMTP errors
];
