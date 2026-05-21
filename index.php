<?php
/**
 * send.php — Handles contact form submission
 * Validates input, rate-limits by IP, logs to DB, sends email via PHPMailer
 */

declare(strict_types=1);
header('Content-Type: application/json');

// --- Autoload (Composer) ---
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// --- Config ---
$cfg = require __DIR__ . '/config/config.php';

// --- Only accept POST ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// ================================================================
//  1. Sanitize & Validate
// ================================================================
function sanitize(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}

$name    = sanitize($_POST['name']    ?? '');
$email   = sanitize($_POST['email']   ?? '');
$subject = sanitize($_POST['subject'] ?? '');
$service = sanitize($_POST['service'] ?? '');
$message = sanitize($_POST['message'] ?? '');
$copy    = !empty($_POST['copy']);
$ip      = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';

$errors = [];

if (strlen($name) < 2)                        $errors[] = 'Name must be at least 2 characters.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
if (strlen($subject) < 4)                     $errors[] = 'Subject too short.';
if (strlen($message) < 20)                    $errors[] = 'Message must be at least 20 characters.';
if (strlen($message) > 1000)                  $errors[] = 'Message is too long (max 1000 chars).';

if ($errors) {
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// ================================================================
//  2. Database Connection
// ================================================================
try {
    $pdo = new PDO(
        "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset={$cfg['db_charset']}",
        $cfg['db_user'],
        $cfg['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    // DB is optional — log to file if DB fails
    error_log('DB connection failed: ' . $e->getMessage());
    $pdo = null;
}

// ================================================================
//  3. Rate Limiting (IP-based, stored in DB)
// ================================================================
if ($pdo) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM contact_logs
        WHERE ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
    ");
    $stmt->execute([$ip]);
    $count = (int) $stmt->fetchColumn();

    if ($count >= $cfg['rate_limit_per_hour']) {
        echo json_encode(['success' => false, 'message' => 'Too many submissions. Please wait before trying again.']);
        exit;
    }
}

// ================================================================
//  4. Send Email via PHPMailer
// ================================================================
$mail = new PHPMailer(true);

try {
    // Server settings
    $mail->isSMTP();
    $mail->Host       = $cfg['smtp_host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $cfg['smtp_user'];
    $mail->Password   = $cfg['smtp_pass'];
    $mail->SMTPSecure = $cfg['smtp_secure'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = (int) $cfg['smtp_port'];
    $mail->CharSet    = 'UTF-8';

    if ($cfg['debug']) {
        $mail->SMTPDebug = SMTP::DEBUG_SERVER;
    }

    // --- Email to YOU (notification) ---
    $mail->setFrom($cfg['from_email'], $cfg['from_name']);
    $mail->addAddress($cfg['to_email'], $cfg['to_name']);
    $mail->addReplyTo($email, $name);

    $mail->isHTML(true);
    $mail->Subject = "[Contact] {$subject}";
    $mail->Body    = getNotificationTemplate($name, $email, $subject, $service, $message, $ip);
    $mail->AltBody = "New message from {$name} ({$email})\n\nSubject: {$subject}\nService: {$service}\n\n{$message}";

    $mail->send();

    // --- Confirmation email to SENDER ---
    if ($copy) {
        $mail->clearAddresses();
        $mail->addAddress($email, $name);
        $mail->Subject = "We received your message — {$cfg['site_name']}";
        $mail->Body    = getConfirmationTemplate($name, $subject, $message, $cfg['site_name'], $cfg['site_url']);
        $mail->AltBody = "Hi {$name},\n\nWe received your message and will get back to you within 24 hours.\n\nYour message:\n{$message}";
        $mail->send();
    }

} catch (Exception $e) {
    error_log('Mailer error: ' . $mail->ErrorInfo);
    echo json_encode(['success' => false, 'message' => 'Failed to send. Please try again later.']);
    exit;
}

// ================================================================
//  5. Log to Database
// ================================================================
if ($pdo) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO contact_logs (name, email, subject, service, message, ip_address, status)
            VALUES (?, ?, ?, ?, ?, ?, 'sent')
        ");
        $stmt->execute([$name, $email, $subject, $service, $message, $ip]);
    } catch (PDOException $e) {
        error_log('Log insert failed: ' . $e->getMessage());
    }
}

echo json_encode(['success' => true, 'message' => "Thanks {$name}! We'll reply within 24 hours."]);

// ================================================================
//  6. Email Templates
// ================================================================
function getNotificationTemplate(string $name, string $email, string $subject, string $service, string $message, string $ip): string {
    $serviceLabel = $service ?: 'Not specified';
    $date = date('F j, Y \a\t g:i A T');
    $msgHtml = nl2br(htmlspecialchars($message));
    return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f5f4f2;font-family:Georgia,serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f4f2;padding:40px 20px;">
  <tr><td align="center">
    <table width="580" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 20px rgba(0,0,0,0.07);">
      <!-- Header -->
      <tr><td style="background:#0d0d0d;padding:32px 40px;">
        <p style="margin:0;font-size:11px;letter-spacing:0.12em;text-transform:uppercase;color:rgba(255,255,255,0.45);">New message received</p>
        <h1 style="margin:8px 0 0;font-family:Georgia,serif;font-size:26px;color:#ffffff;font-weight:normal;font-style:italic;">📬 {$subject}</h1>
      </td></tr>
      <!-- Details -->
      <tr><td style="padding:32px 40px 0;">
        <table width="100%" cellpadding="0" cellspacing="0">
          <tr>
            <td width="50%" style="padding-bottom:20px;vertical-align:top;">
              <p style="margin:0 0 4px;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#9a9a9a;font-family:Arial,sans-serif;">From</p>
              <p style="margin:0;font-size:15px;color:#0d0d0d;font-family:Arial,sans-serif;">{$name}</p>
              <p style="margin:2px 0 0;font-size:13px;color:#c8432a;font-family:Arial,sans-serif;"><a href="mailto:{$email}" style="color:#c8432a;">{$email}</a></p>
            </td>
            <td width="50%" style="padding-bottom:20px;vertical-align:top;">
              <p style="margin:0 0 4px;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#9a9a9a;font-family:Arial,sans-serif;">Service</p>
              <p style="margin:0;font-size:15px;color:#0d0d0d;font-family:Arial,sans-serif;">{$serviceLabel}</p>
            </td>
          </tr>
        </table>
      </td></tr>
      <!-- Message -->
      <tr><td style="padding:0 40px 32px;">
        <p style="margin:0 0 10px;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#9a9a9a;font-family:Arial,sans-serif;">Message</p>
        <div style="background:#faf9f7;border-left:3px solid #0d0d0d;padding:20px 24px;border-radius:0 8px 8px 0;">
          <p style="margin:0;font-size:15px;line-height:1.7;color:#0d0d0d;font-family:Arial,sans-serif;">{$msgHtml}</p>
        </div>
      </td></tr>
      <!-- Reply CTA -->
      <tr><td style="padding:0 40px 32px;">
        <a href="mailto:{$email}?subject=Re: {$subject}" style="display:inline-block;background:#0d0d0d;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-size:14px;font-family:Arial,sans-serif;font-weight:500;">Reply to {$name} →</a>
      </td></tr>
      <!-- Footer -->
      <tr><td style="background:#f5f4f2;padding:20px 40px;border-top:1px solid #ebebeb;">
        <p style="margin:0;font-size:12px;color:#9a9a9a;font-family:Arial,sans-serif;">Sent {$date} · IP: {$ip}</p>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
}

function getConfirmationTemplate(string $name, string $subject, string $message, string $siteName, string $siteUrl): string {
    $msgHtml = nl2br(htmlspecialchars($message));
    return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f5f4f2;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f4f2;padding:40px 20px;">
  <tr><td align="center">
    <table width="580" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;">
      <tr><td style="background:#c8432a;padding:32px 40px;text-align:center;">
        <p style="margin:0;font-size:32px;">✓</p>
        <h1 style="margin:8px 0 0;font-family:Georgia,serif;font-size:24px;color:#ffffff;font-weight:normal;">Message received!</h1>
      </td></tr>
      <tr><td style="padding:36px 40px;">
        <p style="margin:0 0 16px;font-size:16px;color:#0d0d0d;">Hi <strong>{$name}</strong>,</p>
        <p style="margin:0 0 24px;font-size:15px;line-height:1.7;color:#5a5a5a;">Thanks for reaching out. We've received your message about <strong>"{$subject}"</strong> and will get back to you within <strong>24 hours</strong>.</p>
        <div style="background:#faf9f7;border-radius:8px;padding:20px 24px;margin-bottom:24px;">
          <p style="margin:0 0 8px;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#9a9a9a;">Your message</p>
          <p style="margin:0;font-size:14px;line-height:1.7;color:#5a5a5a;">{$msgHtml}</p>
        </div>
        <p style="margin:0;font-size:14px;color:#9a9a9a;">While you wait, feel free to explore our work at <a href="{$siteUrl}" style="color:#c8432a;">{$siteName}</a>.</p>
      </td></tr>
      <tr><td style="background:#f5f4f2;padding:20px 40px;text-align:center;border-top:1px solid #ebebeb;">
        <p style="margin:0;font-size:12px;color:#9a9a9a;">{$siteName} · You received this because you submitted our contact form.</p>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
}
