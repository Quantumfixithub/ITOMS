-- Phase 6: Learning & Tutoring Hub. Idempotent.
CREATE TABLE IF NOT EXISTS learning_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_lc_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_platforms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  url VARCHAR(500) NOT NULL,
  description VARCHAR(500) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  sample_key VARCHAR(60) NULL,
  UNIQUE KEY uq_lp_name (name),
  UNIQUE KEY uq_lp_sample (sample_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_resources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  url VARCHAR(500) NOT NULL,
  description TEXT NULL,
  category_id INT UNSIGNED NULL,
  platform_id INT UNSIGNED NULL,
  resource_type ENUM('course','video','article','documentation','lab','certification','book','catalogue','other') NOT NULL DEFAULT 'course',
  level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  cost ENUM('free','paid','subscription','unknown') NOT NULL DEFAULT 'unknown',
  audience ENUM('everyone','it_staff') NOT NULL DEFAULT 'everyone',
  duration_minutes INT UNSIGNED NULL,
  tags VARCHAR(255) NULL,
  status ENUM('draft','in_review','published','rejected','archived') NOT NULL DEFAULT 'draft',
  reject_reason VARCHAR(255) NULL,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  click_count INT UNSIGNED NOT NULL DEFAULT 0,
  helpful_count INT UNSIGNED NOT NULL DEFAULT 0,
  unhelpful_count INT UNSIGNED NOT NULL DEFAULT 0,
  author_id INT UNSIGNED NOT NULL,
  approved_by INT UNSIGNED NULL,
  approved_at DATETIME NULL,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  sample_key VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lr_sample (sample_key),
  KEY ix_lr_status (status, audience),
  KEY ix_lr_cat (category_id),
  CONSTRAINT fk_l6_res_cat FOREIGN KEY (category_id) REFERENCES learning_categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_l6_res_plat FOREIGN KEY (platform_id) REFERENCES learning_platforms(id) ON DELETE SET NULL,
  CONSTRAINT fk_l6_res_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_favorites (
  user_id INT UNSIGNED NOT NULL,
  resource_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, resource_id),
  CONSTRAINT fk_l6_fav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_l6_fav_res FOREIGN KEY (resource_id) REFERENCES learning_resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Self-reported by the employee. Nothing here is verified by ITOMS.
CREATE TABLE IF NOT EXISTS learning_progress (
  user_id INT UNSIGNED NOT NULL,
  resource_id INT UNSIGNED NOT NULL,
  status ENUM('planned','in_progress','completed') NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, resource_id),
  CONSTRAINT fk_l6_prog_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_l6_prog_res FOREIGN KEY (resource_id) REFERENCES learning_resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_feedback (
  user_id INT UNSIGNED NOT NULL,
  resource_id INT UNSIGNED NOT NULL,
  helpful TINYINT(1) NOT NULL,
  comment VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, resource_id),
  CONSTRAINT fk_l6_fb_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_l6_fb_res FOREIGN KEY (resource_id) REFERENCES learning_resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  resource_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  kind ENUM('broken_link','outdated','inappropriate','other') NOT NULL DEFAULT 'broken_link',
  note VARCHAR(500) NULL,
  status ENUM('open','resolved') NOT NULL DEFAULT 'open',
  resolved_by INT UNSIGNED NULL,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_lrep_status (status),
  CONSTRAINT fk_l6_rep_res FOREIGN KEY (resource_id) REFERENCES learning_resources(id) ON DELETE CASCADE,
  CONSTRAINT fk_l6_rep_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  reason TEXT NULL,
  url VARCHAR(500) NULL,
  status ENUM('open','approved','declined','done') NOT NULL DEFAULT 'open',
  response VARCHAR(500) NULL,
  handled_by INT UNSIGNED NULL,
  handled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_lreq_status (status),
  CONSTRAINT fk_l6_req_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recorded by the employee. Not verified by ITOMS; a link to the issuer's own page is optional.
CREATE TABLE IF NOT EXISTS learning_certificates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  issuer VARCHAR(160) NULL,
  issued_on DATE NULL,
  url VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_lcert_user (user_id),
  CONSTRAINT fk_l6_cert_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
