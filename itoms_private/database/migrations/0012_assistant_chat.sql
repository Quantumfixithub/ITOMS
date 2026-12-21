-- Phase 14: assistant conversations (per person) and token usage. Adds tables and columns only; deletes nothing.
CREATE TABLE IF NOT EXISTS assistant_conversations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL DEFAULT 'New conversation',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_ac_user (user_id, updated_at),
  CONSTRAINT fk_p14_conv_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS assistant_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  role ENUM('user','assistant') NOT NULL,
  content TEXT NOT NULL,
  sources TEXT NULL,
  mode ENUM('ai','rules') NULL,
  feedback TINYINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_am_conv (conversation_id, id),
  CONSTRAINT fk_p14_msg_conv FOREIGN KEY (conversation_id) REFERENCES assistant_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE assistant_usage ADD COLUMN prompt_tokens INT UNSIGNED NULL;
ALTER TABLE assistant_usage ADD COLUMN completion_tokens INT UNSIGNED NULL;
