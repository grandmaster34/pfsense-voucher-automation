#!/usr/local/bin/php
<?php
/**
 * Captive Portal Voucher Generation & Distribution Script
 * Version 3.2 - Public Edition
 *
 * Public edition: do not commit real config.inc, recipients.txt, database files, or logs.
 */

require_once("/etc/inc/config.inc");
require_once("/etc/inc/functions.inc");
require_once("/etc/inc/util.inc");
require_once("/etc/inc/voucher.inc");
require_once(__DIR__ . '/config.inc');

define('LOCK_FILE', '/tmp/voucher_job.lock');
define('VERSION', '3.2');
define('MAX_RECIPIENTS', 500);
define('MAX_VOUCHERS', 1000);
define('SMTP_TIMEOUT', 30);
define('MAX_EMAIL_RETRIES', 2);

function vlog($msg, $level = 'INFO') {
    global $config_voucher;
    $line = "[" . date('Y-m-d H:i:s') . "] [$level] $msg\n";
    file_put_contents($config_voucher['log_file'], $line, FILE_APPEND | LOCK_EX);
    echo $line;
}

function acquire_lock() {
    $fp = @fopen(LOCK_FILE, 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
        if ($fp) fclose($fp);
        return false;
    }
    ftruncate($fp, 0);
    fwrite($fp, getmypid());
    return $fp;
}

function release_lock($fp) {
    if ($fp) { flock($fp, LOCK_UN); fclose($fp); @unlink(LOCK_FILE); }
}

function validate_email($email) {
    return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
}

function init_db() {
    global $config_voucher;
    $db = new SQLite3($config_voucher['database_file']);
    $db->exec("PRAGMA journal_mode=WAL");
    $db->exec("CREATE TABLE IF NOT EXISTS vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT UNIQUE NOT NULL, zone TEXT NOT NULL, roll_number INTEGER NOT NULL,
        created_at TEXT NOT NULL, valid_minutes INTEGER NOT NULL,
        used INTEGER DEFAULT 0, sent_to TEXT, sent_at TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS job_history (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        run_at TEXT NOT NULL, roll_number INTEGER NOT NULL, codes_generated INTEGER NOT NULL,
        emails_sent INTEGER NOT NULL, emails_failed INTEGER NOT NULL,
        duration_seconds REAL NOT NULL, status TEXT DEFAULT 'completed'
    )");
    return $db;
}

function get_unique_roll_number() {
    global $config, $config_voucher;
    $zone = $config_voucher['zone'];
    $existing = [];
    if (isset($config['voucher'][$zone]['roll'])) {
        foreach ($config['voucher'][$zone]['roll'] as $roll) {
            $existing[] = (int)$roll['number'];
        }
    }
    for ($i = 0; $i < 100; $i++) {
        $roll = random_int(10000, 65535);
        if (!in_array($roll, $existing)) return $roll;
    }
    return false;
}

function generate_vouchers_pfsense($zone, $roll_number, $count) {
    global $g, $config;
    
    $cfg_file = "{$g['varetc_path']}/voucher_{$zone}.cfg";
    $private_key_file = "{$g['varetc_path']}/voucher_{$zone}.private";
    
    
    if (!file_exists($cfg_file)) {
        vlog("Config file not found: $cfg_file", 'ERROR');
        return [];
    }
    
    if (!isset($config['voucher'][$zone]['privatekey'])) {
        vlog("Private key not found in config", 'ERROR');
        return [];
    }
    
    $privatekey = base64_decode($config['voucher'][$zone]['privatekey']);
    
    if (!file_put_contents($private_key_file, $privatekey)) {
        vlog("Failed to write private key file", 'ERROR');
        return [];
    }
    chmod($private_key_file, 0600);
    
    $cmd = "/usr/local/bin/voucher" .
           " -c " . escapeshellarg($cfg_file) .
           " -p " . escapeshellarg($private_key_file) .
           " " . escapeshellarg($roll_number) .
           " " . escapeshellarg($count);
    
    
    $output = shell_exec($cmd . " 2>&1");
    
    
    // Cleanup
    @unlink($private_key_file);
    
    if (empty($output)) {
        vlog("No output from voucher command", 'ERROR');
        return [];
    }
    
    
    $codes = [];
    foreach (explode("\n", $output) as $line) {
        $line = trim($line);
        if (empty($line) || $line[0] === '#') continue;
        $line = trim($line, '"\'');
        $line = trim($line);
        if (!empty($line) && preg_match('/^[A-Za-z0-9]+$/', $line)) {
            $codes[] = $line;
        }
    }
    
    
    return $codes;
}

function get_html_email($code, $zone, $minutes, $hours) {
    $date = date('F j, Y \a\t g:i A');
    $blue = '#0066b3';
    $green = '#8dc63f';
    $dark_blue = '#004080';
    
    return '<!DOCTYPE html>
<html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;font-family:Arial,sans-serif;background:#f0f4f8;">
<table width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:30px 15px;">
<table width="100%" cellspacing="0" cellpadding="0" style="max-width:480px;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 20px rgba(0,102,179,0.15);">

<!-- Header -->
<tr><td style="background:linear-gradient(135deg,'.$blue.' 0%,'.$dark_blue.' 100%);padding:30px;text-align:center;">
<div style="background:#fff;display:inline-block;padding:15px 25px;border-radius:10px;margin-bottom:15px;">
<span style="font-family:Arial;font-weight:bold;font-size:24px;"><span style="color:'.$blue.'">Guest</span><span style="color:'.$green.'">WiFi</span></span>
<br><span style="font-size:11px;color:#666;">Network Access</span>
</div>
<h1 style="color:#fff;margin:15px 0 5px;font-size:22px;">WiFi Access Voucher</h1>
<p style="color:rgba(255,255,255,0.9);margin:0;font-size:14px;">Your guest internet access is ready</p>
</td></tr>

<!-- Voucher Code -->
<tr><td style="padding:35px 30px 25px;text-align:center;">
<p style="color:#666;font-size:11px;text-transform:uppercase;letter-spacing:2px;margin:0 0 12px;">Your Voucher Code</p>
<div style="background:linear-gradient(135deg,#1a1a2e 0%,#16213e 100%);border-radius:12px;padding:25px;border:2px solid '.$green.';">
<span style="color:'.$green.';font-family:monospace;font-size:28px;font-weight:bold;letter-spacing:3px;">'.htmlspecialchars($code).'</span>
</div>
</td></tr>

<!-- Details -->
<tr><td style="padding:0 30px 25px;">
<table width="100%" cellspacing="0" cellpadding="0"><tr>
<td width="48%" style="background:#f8fafc;padding:18px;border-radius:10px;text-align:center;border-left:4px solid '.$green.';">
<p style="color:#666;font-size:10px;margin:0 0 5px;">VALID FOR</p>
<p style="color:#1a1a2e;font-size:22px;font-weight:bold;margin:0;">'.$hours.' Hours</p>
</td>
<td width="4%"></td>
<td width="48%" style="background:#f8fafc;padding:18px;border-radius:10px;text-align:center;border-left:4px solid '.$blue.';">
<p style="color:#666;font-size:10px;margin:0 0 5px;">ZONE</p>
<p style="color:#1a1a2e;font-size:16px;font-weight:bold;margin:0;">'.htmlspecialchars($zone).'</p>
</td>
</tr></table>
</td></tr>

<!-- Instructions -->
<tr><td style="padding:0 30px 30px;">
<div style="background:#e8f4fd;border-radius:12px;padding:20px;border-left:5px solid '.$blue.';">
<strong style="color:'.$dark_blue.';">How to Connect:</strong>
<ol style="margin:10px 0 0;padding-left:20px;color:#333;line-height:2;">
<li>Connect to <strong>Guest WiFi</strong></li>
<li>Open your <strong>web browser</strong></li>
<li>Enter the <strong>voucher code</strong></li>
<li>Click <strong>Login</strong> and enjoy!</li>
</ol>
</div>
</td></tr>

<!-- Support -->
<tr><td style="padding:0 30px 25px;">
<div style="background:#fff8e6;border-radius:10px;padding:15px;border:1px solid #ffd966;text-align:center;">
<p style="color:#856404;font-size:12px;margin:0;"><strong>Need Help?</strong> Contact your network administrator</p>
</div>
</td></tr>

<!-- Footer -->
<tr><td style="background:#f8fafc;padding:20px 30px;text-align:center;border-top:1px solid #e2e8f0;">
<p style="color:#666;font-size:11px;margin:0 0 5px;">Generated: '.$date.'</p>
<p style="color:#999;font-size:10px;margin:0;">Single-use only • Expires after '.$hours.' hours of first use</p>
<p style="margin:15px 0 0;"><span style="color:'.$blue.';font-weight:bold;">Guest</span><span style="color:'.$green.';font-weight:bold;">WiFi</span></p>
</td></tr>

</table>
<p style="color:#999;font-size:10px;margin:20px 0 0;">© '.date('Y').' Network Team</p>
</td></tr></table>
</body></html>';
}

function send_email($to, $code) {
    global $config_voucher;
    $smtp = $config_voucher['smtp'];
    
    if (!($smtp['enabled'] ?? false) || !validate_email($to)) return false;
    
    $zone = $config_voucher['zone'];
    $minutes = (int)$config_voucher['valid_minutes'];
    $hours = round($minutes / 60, 1);
    $html = get_html_email($code, $zone, $minutes, $hours);
    
    for ($attempt = 1; $attempt <= MAX_EMAIL_RETRIES; $attempt++) {
        $socket = @stream_socket_client("tcp://{$smtp['host']}:{$smtp['port']}", $errno, $errstr, SMTP_TIMEOUT);
        if (!$socket) { sleep(2); continue; }
        stream_set_timeout($socket, SMTP_TIMEOUT);
        
        try {
            fgets($socket, 512);
            fputs($socket, "EHLO pfsense.local\r\n");
            while ($line = fgets($socket, 512)) { if (substr($line, 3, 1) === ' ') break; }
            
            fputs($socket, "STARTTLS\r\n");
            if (strpos(fgets($socket, 512), '220') === false) throw new Exception("STARTTLS failed");
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT)) throw new Exception("TLS failed");
            
            fputs($socket, "EHLO pfsense.local\r\n");
            while ($line = fgets($socket, 512)) { if (substr($line, 3, 1) === ' ') break; }
            
            fputs($socket, "AUTH LOGIN\r\n"); fgets($socket, 512);
            fputs($socket, base64_encode($smtp['username']) . "\r\n"); fgets($socket, 512);
            fputs($socket, base64_encode($smtp['password']) . "\r\n");
            if (strpos(fgets($socket, 512), '235') === false) throw new Exception("AUTH failed");
            
            fputs($socket, "MAIL FROM: <{$smtp['from_email']}>\r\n"); fgets($socket, 512);
            fputs($socket, "RCPT TO: <$to>\r\n"); fgets($socket, 512);
            fputs($socket, "DATA\r\n"); fgets($socket, 512);
            
            $subject = $config_voucher['email_subject'] ?? 'Your WiFi Voucher';
            $msg = "To: $to\r\n";
            $msg .= "From: {$smtp['from_name']} <{$smtp['from_email']}>\r\n";
            $msg .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
            $msg .= "MIME-Version: 1.0\r\n";
            $msg .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
            $msg .= $html . "\r\n.\r\n";
            
            fputs($socket, $msg);
            $resp = fgets($socket, 512);
            fputs($socket, "QUIT\r\n");
            fclose($socket);
            
            return strpos($resp, '250') !== false;
        } catch (Exception $e) {
            @fclose($socket);
            if ($attempt < MAX_EMAIL_RETRIES) sleep(2);
        }
    }
    return false;
}

function load_recipients() {
    global $config_voucher;
    $file = $config_voucher['recipients_file'];
    if (!file_exists($file)) return [];
    
    $recipients = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if (!empty($line) && $line[0] !== '#' && validate_email($line)) {
            $recipients[] = strtolower($line);
        }
    }
    return array_values(array_unique(array_slice($recipients, 0, MAX_RECIPIENTS)));
}

// ============================================
// MAIN
// ============================================

$start_time = microtime(true);
vlog("=== Starting Guest WiFi Voucher System v" . VERSION . " ===");

$lock = acquire_lock();
if (!$lock) { vlog("Another instance running", 'ERROR'); exit(1); }

$zone = $config_voucher['zone'];
$count = min((int)$config_voucher['generate_count'], MAX_VOUCHERS);
$minutes = (int)$config_voucher['valid_minutes'];


if (!isset($config['voucher'][$zone])) {
    vlog("Zone '$zone' not found", 'ERROR');
    vlog("Available zones: " . implode(', ', array_keys($config['voucher'] ?? [])));
    release_lock($lock); exit(1);
}

$recipients = load_recipients();
if (empty($recipients)) {
    vlog("No valid recipients", 'ERROR');
    release_lock($lock); exit(1);
}
vlog("Loaded " . count($recipients) . " recipients");

$db = init_db();
$roll = get_unique_roll_number();
if (!$roll) { vlog("Could not generate roll number", 'ERROR'); release_lock($lock); exit(1); }
vlog("Creating roll #$roll with $count vouchers ($minutes min validity)");

// Create roll in pfSense
$newroll = [
    'number' => $roll, 'minutes' => $minutes,
    'descr' => "Auto " . date('Y-m-d H:i:s'), 'count' => $count
];
$len = ($count >> 3) + 1;
$newroll['used'] = base64_encode(str_repeat("\000", $len));
$newroll['active'] = [];

if (!is_array($config['voucher'][$zone]['roll'])) $config['voucher'][$zone]['roll'] = [];
$config['voucher'][$zone]['roll'][] = $newroll;

voucher_write_used_db($roll, base64_decode($newroll['used']));
voucher_write_active_db($roll, []);
write_config("Voucher roll #$roll");

vlog("Calling voucher_configure_zone...");
voucher_configure_zone($zone);
vlog("Roll saved to pfSense");

// Wait a moment for config to be written
usleep(500000);

// Generate codes
vlog("Generating voucher codes...");
$codes = generate_vouchers_pfsense($zone, $roll, $count);

if (empty($codes)) {
    vlog("Failed to generate codes", 'ERROR');
    release_lock($lock); exit(1);
}

vlog("Generated " . count($codes) . " codes");

// Save to DB
$now = date('Y-m-d H:i:s');
foreach ($codes as $code) {
    $db->exec("INSERT OR IGNORE INTO vouchers (code,zone,roll_number,created_at,valid_minutes) VALUES ('" .
        $db->escapeString($code) . "','" . $db->escapeString($zone) . "',$roll,'$now',$minutes)");
}
vlog("Vouchers saved to database");

// Send emails
$sent = 0;
$failed = 0;
$emailCount = min(count($codes), count($recipients));
vlog("Sending $emailCount emails...");

for ($i = 0; $i < $emailCount; $i++) {
    $email = $recipients[$i];
    $code = $codes[$i];
    $num = $i + 1;
    
    $masked = substr($email, 0, 3) . '***@' . substr(strrchr($email, '@'), 1);
    vlog("[$num/$emailCount] Sending to $masked");
    
    if (send_email($email, $code)) {
        $db->exec("UPDATE vouchers SET sent_to='" . $db->escapeString($email) . 
                  "', sent_at='" . date('Y-m-d H:i:s') . "' WHERE code='" . $db->escapeString($code) . "'");
        vlog("[$num/$emailCount] ✓ Sent successfully");
        $sent++;
    } else {
        vlog("[$num/$emailCount] ✗ Failed", 'ERROR');
        $failed++;
    }
    
    if ($i < $emailCount - 1) {
        sleep(1);
        if (($i + 1) % 10 === 0) { vlog("Pausing 5s..."); sleep(5); }
    }
}

$duration = round(microtime(true) - $start_time, 2);
$status = $failed === 0 ? 'completed' : ($sent > 0 ? 'partial' : 'failed');
$db->exec("INSERT INTO job_history (run_at,roll_number,codes_generated,emails_sent,emails_failed,duration_seconds,status) 
           VALUES ('$now',$roll," . count($codes) . ",$sent,$failed,$duration,'$status')");

$db->close();
release_lock($lock);

vlog("═══════════════════════════════════════");
vlog("SUMMARY: Roll #$roll | Sent: $sent | Failed: $failed | Time: {$duration}s");
vlog("═══════════════════════════════════════");
vlog("=== Job Complete ===");

exit($failed > 0 ? 1 : 0);
?>
