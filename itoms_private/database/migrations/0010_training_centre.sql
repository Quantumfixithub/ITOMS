-- Phase 13: internal Training Centre. Adds lessons, steps, FAQs, files and per-person progress.
-- Does NOT delete anything. Old external-link content is removed only by the explicit, backed-up
-- cleanup action on the Training centre management page. Idempotent.
CREATE TABLE IF NOT EXISTS training_lessons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  summary VARCHAR(500) NULL,
  body MEDIUMTEXT NULL,
  category_id INT UNSIGNED NULL,
  department_id INT UNSIGNED NULL,
  video_url VARCHAR(500) NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  duration_minutes SMALLINT UNSIGNED NULL,
  tags VARCHAR(255) NULL,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  author_id INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  published_at DATETIME NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_tl_status (status, sort_order),
  KEY idx_tl_cat (category_id),
  KEY idx_tl_dept (department_id),
  CONSTRAINT fk_p13_lesson_cat FOREIGN KEY (category_id) REFERENCES learning_categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_p13_lesson_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_p13_lesson_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_p13_lesson_upd FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS training_steps (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  position SMALLINT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  body TEXT NULL,
  KEY idx_ts_lesson (lesson_id, position),
  CONSTRAINT fk_p13_step_lesson FOREIGN KEY (lesson_id) REFERENCES training_lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS training_faqs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  position SMALLINT UNSIGNED NOT NULL,
  question VARCHAR(300) NOT NULL,
  answer TEXT NOT NULL,
  KEY idx_tf_lesson (lesson_id, position),
  CONSTRAINT fk_p13_faq_lesson FOREIGN KEY (lesson_id) REFERENCES training_lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS training_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  kind ENUM('pdf','image','video') NOT NULL,
  original_name VARCHAR(180) NOT NULL,
  stored_name VARCHAR(64) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tfi_lesson (lesson_id),
  CONSTRAINT fk_p13_file_lesson FOREIGN KEY (lesson_id) REFERENCES training_lessons(id) ON DELETE CASCADE,
  CONSTRAINT fk_p13_file_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS training_progress (
  user_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NOT NULL,
  status ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  last_accessed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, lesson_id),
  KEY idx_tp_lesson (lesson_id, status),
  CONSTRAINT fk_p13_prog_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_p13_prog_lesson FOREIGN KEY (lesson_id) REFERENCES training_lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS learning_cleanup_archive (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch CHAR(15) NOT NULL,
  table_name VARCHAR(64) NOT NULL,
  row_count INT UNSIGNED NOT NULL,
  rows_json MEDIUMTEXT NOT NULL,
  archived_by INT UNSIGNED NULL,
  archived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lca_batch (batch)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE modules SET name='Training centre', description='Internal lessons that teach staff how to use ITOMS and follow IT procedures' WHERE slug='learning';
