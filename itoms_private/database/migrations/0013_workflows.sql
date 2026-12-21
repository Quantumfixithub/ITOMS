-- Phase 15: workflow automation. Adds tables only; deletes nothing. Permissions are added by 0013_workflows.php.
CREATE TABLE IF NOT EXISTS workflows (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(300) NULL,
  trigger_type VARCHAR(40) NOT NULL,
  conditions TEXT NULL,
  actions TEXT NOT NULL,
  schedule VARCHAR(10) NULL,
  threshold INT UNSIGNED NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  last_run_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_wf_trigger (trigger_type, enabled),
  CONSTRAINT fk_p15_wf_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS workflow_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  workflow_id INT UNSIGNED NOT NULL,
  subject_type VARCHAR(20) NOT NULL,
  subject_id INT UNSIGNED NOT NULL DEFAULT 0,
  dedupe_key VARCHAR(90) NOT NULL,
  status ENUM('success','failed','skipped') NOT NULL DEFAULT 'skipped',
  message VARCHAR(500) NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_wr_dedupe (workflow_id, dedupe_key),
  KEY ix_wr_status (status, started_at),
  CONSTRAINT fk_p15_run_wf FOREIGN KEY (workflow_id) REFERENCES workflows (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
