-- Phase 7: ITOMS Intelligent Assistant. Idempotent. Stores which intent ran, never what the person typed.
CREATE TABLE IF NOT EXISTS assistant_usage (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  intent VARCHAR(60) NOT NULL,
  source ENUM('rules','ai','none') NOT NULL DEFAULT 'rules',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_au_user (user_id, created_at),
  CONSTRAINT fk_a7_use_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO settings (`key`,`value`) VALUES ('assistant_enabled','1'),('assistant_ai_enabled','0'),('assistant_ai_url',''),('assistant_ai_model','');
