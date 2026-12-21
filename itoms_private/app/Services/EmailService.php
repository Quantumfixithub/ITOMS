<?php
namespace ITOMS;
use PHPMailer\PHPMailer\PHPMailer;
class EmailService {
    public static function enabled(): bool { $m = config('mail'); return $m['enabled'] && $m['host'] && $m['from']; }
    /** Sends through SMTP. Returns true on success. Failures are logged (never the credentials). */
    public static function send(string $to, string $subject, string $body): bool {
        if (!self::enabled()) { self::log($to, $subject, 'skipped', 'Email not configured'); return false; }
        $m = config('mail');
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP(); $mail->Host = $m['host']; $mail->Port = $m['port']; $mail->SMTPAuth = $m['user'] !== '';
            $mail->Username = $m['user']; $mail->Password = $m['pass'];
            $mail->SMTPSecure = $m['secure'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($m['secure'] === 'none' ? '' : PHPMailer::ENCRYPTION_STARTTLS);
            $mail->Timeout = 10; $mail->CharSet = 'UTF-8';
            $mail->setFrom($m['from'], $m['from_name']); $mail->addAddress($to);
            $mail->Subject = $subject; $mail->Body = $body; $mail->isHTML(false);
            $mail->send(); self::log($to, $subject, 'sent'); return true;
        } catch (\Throwable $e) {
            self::log($to, $subject, 'failed', preg_replace('/\S+@\S+/', '[email]', $e->getMessage())); return false;
        }
    }
    private static function log(string $to, string $subject, string $status, ?string $err = null): void {
        try { Database::insert('email_logs', ['to_email' => $to, 'subject' => mb_substr($subject, 0, 255), 'status' => $status, 'error' => $err ? mb_substr($err, 0, 255) : null]); } catch (\Throwable) {}
    }
}
