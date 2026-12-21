-- 0002 Helpdesk upgrade (Phase 3). Written to be safe to re-run: every statement is idempotent (MariaDB syntax).

-- 1. Widen the status list first (keeps the old 'pending' value so existing rows stay valid), then convert, then narrow.
ALTER TABLE tickets MODIFY status ENUM('new','open','assigned','in_progress','pending','pending_user','pending_vendor','pending_approval','resolved','closed','reopened','cancelled') NOT NULL DEFAULT 'new';
UPDATE tickets SET status='pending_user' WHERE status='pending';
ALTER TABLE tickets MODIFY status ENUM('new','open','assigned','in_progress','pending_user','pending_vendor','pending_approval','resolved','closed','reopened','cancelled') NOT NULL DEFAULT 'new';

-- 2. Requester snapshot and location. The snapshot keeps the original contact details even if the user record changes later.
ALTER TABLE tickets
  ADD COLUMN IF NOT EXISTS requester_name VARCHAR(150) NULL,
  ADD COLUMN IF NOT EXISTS requester_email VARCHAR(190) NULL,
  ADD COLUMN IF NOT EXISTS requester_phone VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS requester_department VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS office_location VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS building VARCHAR(80) NULL,
  ADD COLUMN IF NOT EXISTS floor VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS room VARCHAR(80) NULL,
  ADD COLUMN IF NOT EXISTS subcategory VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS impact ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  ADD COLUMN IF NOT EXISTS urgency ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  ADD COLUMN IF NOT EXISTS contact_method ENUM('email','phone','in_person','any') NOT NULL DEFAULT 'email',
  ADD COLUMN IF NOT EXISTS estimated_completion DATETIME NULL,
  ADD COLUMN IF NOT EXISTS assigned_manager_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS major_incident TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS duplicate_of_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS claimed_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS pending_reason VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS root_cause TEXT NULL,
  ADD COLUMN IF NOT EXISTS solution TEXT NULL,
  ADD COLUMN IF NOT EXISTS verification TEXT NULL,
  ADD COLUMN IF NOT EXISTS outcome ENUM('fixed','workaround','no_fault_found','user_error','duplicate','not_reproducible','other') NULL,
  ADD COLUMN IF NOT EXISTS resolved_by INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS reopen_reason TEXT NULL;

ALTER TABLE tickets ADD INDEX IF NOT EXISTS idx_t_manager (assigned_manager_id);
ALTER TABLE tickets ADD INDEX IF NOT EXISTS idx_t_major (major_incident);
ALTER TABLE tickets ADD INDEX IF NOT EXISTS idx_t_dup (duplicate_of_id);

-- 3. Backfill the snapshot for tickets that already exist. Only fills empty fields, so it is safe to repeat.
UPDATE tickets t JOIN users u ON u.id=t.requester_id LEFT JOIN departments d ON d.id=u.department_id
   SET t.requester_name=u.full_name, t.requester_email=u.email, t.requester_phone=u.phone, t.requester_department=d.name
 WHERE t.requester_name IS NULL;

-- 4. Work that happened, who did it, how long it took.
CREATE TABLE IF NOT EXISTS ticket_assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  previous_assignee_id INT UNSIGNED NULL,
  new_assignee_id INT UNSIGNED NULL,
  assigned_by INT UNSIGNED NULL,
  assignment_type ENUM('claim','assign','reassign','unassign','release') NOT NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ta_ticket (ticket_id),
  INDEX idx_ta_new (new_assignee_id),
  CONSTRAINT fk_h3_assign_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_work_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  client_uuid CHAR(36) NULL UNIQUE,
  work_type ENUM('diagnosis','repair','remote_support','site_visit','testing','vendor_contact','waiting','other') NOT NULL DEFAULT 'other',
  description TEXT NOT NULL,
  minutes_spent INT UNSIGNED NOT NULL DEFAULT 0,
  next_step VARCHAR(255) NULL,
  estimated_completion DATETIME NULL,
  visible_to_requester TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wl_ticket (ticket_id),
  INDEX idx_wl_user (user_id),
  CONSTRAINT fk_h3_work_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_watchers (
  ticket_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  added_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ticket_id, user_id),
  CONSTRAINT fk_h3_watch_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_h3_watch_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  assigned_to INT UNSIGNED NULL,
  is_done TINYINT(1) NOT NULL DEFAULT 0,
  done_by INT UNSIGNED NULL,
  done_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tt_ticket (ticket_id),
  CONSTRAINT fk_h3_task_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_links (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  related_ticket_id INT UNSIGNED NOT NULL,
  link_type ENUM('related','duplicate','caused_by') NOT NULL DEFAULT 'related',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tl (ticket_id, related_ticket_id, link_type),
  CONSTRAINT fk_h3_link_a FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_h3_link_b FOREIGN KEY (related_ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
