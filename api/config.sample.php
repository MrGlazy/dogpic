<?php
// DogPic server settings.
// 1. Copy this file to api/config.php (same folder) on your Hostinger site.
// 2. Fill in the values below.
// config.php is never committed to GitHub, so your passwords stay private.

return [
    // Your site's address, no slash at the end.
    'site_url' => 'https://dogpic.net',

    // hPanel → Databases → Management. Create a database and a user, then copy them here.
    // On Hostinger the host is usually 'localhost'.
    'db_host' => 'localhost',
    'db_name' => 'u123456789_dogpic',
    'db_user' => 'u123456789_dogpic',
    'db_pass' => 'PUT-YOUR-DATABASE-PASSWORD-HERE',

    // Login codes are sent from this mailbox.
    // hPanel → Emails → create e.g. contact@dogpic.net, then use its address and password here.
    'smtp_host' => 'smtp.hostinger.com',
    'smtp_port' => 465,          // 465 = SSL (Hostinger's default). Use 587 for STARTTLS.
    'smtp_secure' => 'ssl',      // 'ssl' for 465, 'tls' for 587
    'smtp_user' => 'contact@dogpic.net',
    'smtp_pass' => 'PUT-YOUR-EMAIL-PASSWORD-HERE',
    'mail_from' => 'contact@dogpic.net',
    'mail_from_name' => 'DogPic',

    // A long random string. Generate one at any password generator (40+ characters).
    'secret' => 'PUT-A-LONG-RANDOM-STRING-HERE',

    // People who can open the admin page (#/admin) to review reports and remove posts.
    'admin_emails' => ['you@example.com'],

    // A post is hidden automatically once this many different people report it.
    'auto_hide_reports' => 3,

    // DogPic Plus (optional): a monthly supporter subscription paid through Stripe.
    // Leave these empty and the Plus page just says "coming soon". All three come from dashboard.stripe.com:
    //  - Developers → API keys → Secret key (starts sk_live_, or sk_test_ to try it out first)
    //  - Product catalogue → add "DogPic Plus" with a monthly price → copy its Price ID (starts price_)
    //  - Developers → Webhooks → add endpoint https://dogpic.net/api/index.php?r=stripe/webhook with the events
    //    checkout.session.completed, customer.subscription.updated, customer.subscription.deleted → Signing secret (starts whsec_)
    'stripe_secret_key' => '',
    'stripe_price_id' => '',
    'stripe_webhook_secret' => '',
];
