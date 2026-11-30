<?php
$dbPassword = 'YOUR_DATABASE_PASSWORD';
$smtpPassword = 'YOUR_GMAIL_APP_PASSWORD';

return [
    'app_secret' => hash('sha256', $dbPassword . 'skillbridge-auth-v1'),
    'db_host' => 'YOUR_DATABASE_HOST',
    'db_name' => 'YOUR_DATABASE_NAME',
    'db_user' => 'YOUR_DATABASE_USER',
    'db_pass' => $dbPassword,
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 465,
    'smtp_secure' => true,
    'smtp_user' => 'YOUR_GMAIL_ADDRESS',
    'smtp_pass' => $smtpPassword,
    'smtp_from' => 'YOUR_GMAIL_ADDRESS',
    'smtp_to' => 'YOUR_CONTACT_INBOX',
    // Keep false normally. Set true only temporarily while checking the hosting error log.
    'smtp_debug' => false,
];
