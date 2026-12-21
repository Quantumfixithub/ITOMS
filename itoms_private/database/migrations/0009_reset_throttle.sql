-- Phase 12: password reset requests are recorded in their own table so they can be throttled (SEC-12) and are no longer logged as successful sign-ins. Idempotent.
CREATE TABLE IF NOT EXISTS password_reset_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  throttled TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_p12_prr_ip (ip, created_at),
  KEY ix_p12_prr_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
