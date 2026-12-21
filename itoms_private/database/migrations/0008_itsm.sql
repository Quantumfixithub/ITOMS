-- Phase 9: enterprise ITSM (problems, changes, service catalogue, onboarding/offboarding). Idempotent.
CREATE TABLE IF NOT EXISTS problems (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference VARCHAR(30) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  status ENUM('new','investigating','known_error','resolved','closed') NOT NULL DEFAULT 'new',
  priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  owner_id INT UNSIGNED NULL,
  root_cause TEXT NULL,
  workaround TEXT NULL,
  resolution TEXT NULL,
  resolved_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_p9_status (status),
  FULLTEXT KEY ft_p9_problem (title, description),
  CONSTRAINT fk_p9_prob_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_p9_prob_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS problem_tickets (
  problem_id INT UNSIGNED NOT NULL,
  ticket_id INT UNSIGNED NOT NULL,
  linked_by INT UNSIGNED NULL,
  linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (problem_id, ticket_id),
  KEY ix_p9_pt_ticket (ticket_id),
  CONSTRAINT fk_p9_pt_prob FOREIGN KEY (problem_id) REFERENCES problems(id) ON DELETE CASCADE,
  CONSTRAINT fk_p9_pt_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS problem_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  problem_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(40) NOT NULL,
  detail VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_p9_ph (problem_id, id),
  CONSTRAINT fk_p9_ph_prob FOREIGN KEY (problem_id) REFERENCES problems(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference VARCHAR(30) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  reason TEXT NULL,
  change_type ENUM('standard','normal','emergency') NOT NULL DEFAULT 'normal',
  risk ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  impact_text TEXT NULL,
  test_plan TEXT NULL,
  rollback_plan TEXT NULL,
  status ENUM('draft','submitted','approved','rejected','scheduled','implementing','completed','failed','cancelled') NOT NULL DEFAULT 'draft',
  requester_id INT UNSIGNED NOT NULL,
  owner_id INT UNSIGNED NULL,
  window_start DATETIME NULL,
  window_end DATETIME NULL,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(500) NULL,
  outcome_notes TEXT NULL,
  review_notes TEXT NULL,
  review_done_at DATETIME NULL,
  problem_id INT UNSIGNED NULL,
  ticket_id INT UNSIGNED NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_p9_ch_status (status),
  KEY ix_p9_ch_window (window_start, window_end),
  CONSTRAINT fk_p9_ch_req FOREIGN KEY (requester_id) REFERENCES users(id),
  CONSTRAINT fk_p9_ch_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_p9_ch_dec FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_p9_ch_prob FOREIGN KEY (problem_id) REFERENCES problems(id) ON DELETE SET NULL,
  CONSTRAINT fk_p9_ch_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS change_assets (
  change_id INT UNSIGNED NOT NULL,
  asset_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (change_id, asset_id),
  KEY ix_p9_ca_asset (asset_id),
  CONSTRAINT fk_p9_ca_change FOREIGN KEY (change_id) REFERENCES changes(id) ON DELETE CASCADE,
  CONSTRAINT fk_p9_ca_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS change_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  change_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(40) NOT NULL,
  detail VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_p9_chh (change_id, id),
  CONSTRAINT fk_p9_chh_change FOREIGN KEY (change_id) REFERENCES changes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS catalogue_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  grp VARCHAR(80) NOT NULL DEFAULT 'General',
  description TEXT NULL,
  prompts TEXT NULL,
  expected_days TINYINT UNSIGNED NULL,
  ticket_category_id INT UNSIGNED NOT NULL,
  priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_p9_ci (active, grp, sort_order),
  CONSTRAINT fk_p9_ci_cat FOREIGN KEY (ticket_category_id) REFERENCES ticket_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS catalogue_requests (
  ticket_id INT UNSIGNED NOT NULL PRIMARY KEY,
  item_id INT UNSIGNED NULL,
  item_name VARCHAR(120) NOT NULL,
  CONSTRAINT fk_p9_cr_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_p9_cr_item FOREIGN KEY (item_id) REFERENCES catalogue_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS checklist_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('onboarding','offboarding') NOT NULL,
  name VARCHAR(120) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS checklist_template_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY ix_p9_cti (template_id, sort_order),
  CONSTRAINT fk_p9_cti_tpl FOREIGN KEY (template_id) REFERENCES checklist_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS checklist_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('onboarding','offboarding') NOT NULL,
  template_name VARCHAR(120) NOT NULL,
  person_name VARCHAR(150) NOT NULL,
  person_user_id INT UNSIGNED NULL,
  due_date DATE NULL,
  status ENUM('open','completed','cancelled') NOT NULL DEFAULT 'open',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  KEY ix_p9_cru (status, kind),
  CONSTRAINT fk_p9_cru_person FOREIGN KEY (person_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_p9_cru_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS checklist_run_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  assigned_user_id INT UNSIGNED NULL,
  done_at DATETIME NULL,
  done_by INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  KEY ix_p9_cri (run_id, sort_order),
  CONSTRAINT fk_p9_cri_run FOREIGN KEY (run_id) REFERENCES checklist_runs(id) ON DELETE CASCADE,
  CONSTRAINT fk_p9_cri_asg FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_p9_cri_done FOREIGN KEY (done_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO modules (slug,name,description,version,enabled,is_core,depends_on,sort_order) VALUES
 ('problems','Problem management','Root cause, workarounds and known errors linked to tickets','1.0',1,0,NULL,15),
 ('changes','Change management','Risk-rated changes with approval, windows, rollback and review','1.0',1,0,NULL,16),
 ('catalogue','Service catalogue','Standard requests that open a ticket with the right questions','1.0',1,0,NULL,17),
 ('onboarding','Onboarding and offboarding','Checklists for people joining or leaving','1.0',1,0,NULL,18);
