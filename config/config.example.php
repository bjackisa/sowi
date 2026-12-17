<?php
/**
 * SOWI Home Care, configuration template.
 *
 * Copy to config/config.local.php (git-ignored) and fill in real values.
 * Environment variables (SOWI_*) override this file for cron/CLI.
 *
 * Business rules (service rates, tax rates, service areas, booking rules)
 * live in the database and are managed from /admin or the API.
 */
return [
    'app' => [
        'name'      => 'SOWI Home Care',
        'env'       => 'production',
        'debug'     => false,
        'base_url'  => 'https://sowi.jackisa.com',
        'base_path' => '',
        'timezone'  => 'America/Los_Angeles',
        'currency'  => 'USD',
        'locale'    => 'en_US',
        'default_country' => 'US',
        'phone_country'   => 'US',
    ],

    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'u388105230_sowimaincp',
        'username' => 'u388105230_sowimaincp',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    /*
     | Stripe. The system ships in test mode with Stripe's public sample keys,
     | and demo_simulate lets a visitor complete a booking without a real
     | Stripe account. An administrator switches mode to "live" and supplies
     | the account's own keys in the back office; only then are live cards
     | charged. Never commit live keys here.
     */
    'stripe' => [
        'mode'            => 'test',            // test | live
        'demo_simulate'   => true,              // test checkout runs locally
        'publishable_key' => 'pk_test_TYooMQauvdEDq54NiTphI7jx',
        'secret_key'      => '',              // add a Stripe test secret key for hosted checkout; demo mode needs none
        'webhook_secret'  => '',
        'currency'        => 'usd',
        'statement_descriptor' => 'SOWI HOMECARE',
    ],

    // Jackisa License Hub, SOWI is registered there as peer "sowi".
    // Carries WhatsApp, email, branded PDF documents and settlement accrual.
    'hub' => [
        'enabled'       => false,
        'base_url'      => 'https://lic.jackisa.com',
        'peer'          => 'sowi',
        'shared_secret' => '',
        'timeout'       => 20,
        'settlement'    => false,
    ],

    // Transactional email: hub by default, or this site's own SMTP relay.
    'mail' => [
        'transport' => 'hub',
        'smtp' => [
            'host' => '', 'port' => 587, 'username' => '', 'password' => '',
            'encryption' => 'starttls', 'from_address' => '', 'from_name' => 'SOWI Home Care',
            'timeout' => 15,
        ],
    ],

    'security' => [
        'session_days'  => 30,
        'remember_days' => 365,
        'otp_ttl'       => 600,
        'otp_max_attempts' => 5,
        'whatsapp_test_numbers' => [],
    ],

    'cors' => [
        'allowed_origins' => [
            'https://jackisa.com',
            'https://office.jackisa.com',
            'https://admin.jackisa.com',
            'https://lic.jackisa.com',
        ],
    ],
];
