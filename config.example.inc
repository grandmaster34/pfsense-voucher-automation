<?php
// Copy this file to config.inc and edit values for your environment.
// Do NOT commit config.inc because it may contain passwords and private settings.

$config_voucher['zone'] = 'guest_voucher_zone';
$config_voucher['generate_count'] = 50;
$config_voucher['valid_minutes'] = 1440;
$config_voucher['roll_comment'] = 'Auto-generated vouchers';

$config_voucher['smtp'] = array(
    'enabled'    => false,
    'host'       => 'smtp.example.com',
    'port'       => 587,
    'secure'     => 'tls',
    'auth'       => true,
    'username'   => 'sender@example.com',
    'password'   => 'CHANGE_ME_APP_PASSWORD',
    'from_email' => 'sender@example.com',
    'from_name'  => 'Guest WiFi',
);

$config_voucher['recipients_file'] = __DIR__ . '/recipients.txt';
$config_voucher['database_file']   = __DIR__ . '/vouchers.db';
$config_voucher['log_file']        = __DIR__ . '/voucher.log';

$config_voucher['email_subject'] = 'Your WiFi Access Voucher';
?>
