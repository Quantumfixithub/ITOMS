-- 0003 Asset lifecycle (Phase 4). Idempotent.
ALTER TABLE assets MODIFY status ENUM('available','assigned','on_loan','under_maintenance','damaged','lost','stolen','retired','disposed') NOT NULL DEFAULT 'available';
ALTER TABLE assets
  ADD COLUMN IF NOT EXISTS useful_life_months SMALLINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS salvage_value DECIMAL(12,2) NULL,
  ADD COLUMN IF NOT EXISTS last_verified_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS last_verified_by INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS loss_reported_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS asset_acknowledgements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','acknowledged','declined','superseded') NOT NULL DEFAULT 'pending',
  note VARCHAR(255) NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at DATETIME NULL,
  INDEX idx_aack_asset (asset_id),
  INDEX idx_aack_user (user_id, status),
  CONSTRAINT fk_h4_ack_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE,
  CONSTRAINT fk_h4_ack_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  kind ENUM('invoice','warranty','manual','photo','other') NOT NULL DEFAULT 'other',
  original_name VARCHAR(190) NOT NULL,
  stored_name VARCHAR(80) NOT NULL UNIQUE,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_adoc_asset (asset_id),
  CONSTRAINT fk_h4_doc_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_maintenance_schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  interval_days SMALLINT UNSIGNED NOT NULL,
  next_due DATE NOT NULL,
  last_done DATE NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ams_due (active, next_due),
  CONSTRAINT fk_h4_sched_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_audits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  location_id INT UNSIGNED NULL,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  started_by INT UNSIGNED NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_by INT UNSIGNED NULL,
  closed_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS asset_audit_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  audit_id INT UNSIGNED NOT NULL,
  asset_id INT UNSIGNED NOT NULL,
  expected_location_id INT UNSIGNED NULL,
  result ENUM('pending','found','missing','wrong_location') NOT NULL DEFAULT 'pending',
  note VARCHAR(255) NULL,
  verified_by INT UNSIGNED NULL,
  verified_at DATETIME NULL,
  UNIQUE KEY uq_aai (audit_id, asset_id),
  CONSTRAINT fk_h4_aai_audit FOREIGN KEY (audit_id) REFERENCES asset_audits(id) ON DELETE CASCADE,
  CONSTRAINT fk_h4_aai_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS software_licences (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  vendor VARCHAR(120) NULL,
  licence_type ENUM('per_user','per_device','site','subscription','open_source') NOT NULL DEFAULT 'per_user',
  seats_total INT UNSIGNED NOT NULL DEFAULT 1,
  purchase_date DATE NULL,
  renewal_date DATE NULL,
  cost DECIMAL(12,2) NULL,
  reference VARCHAR(120) NULL,
  notes TEXT NULL,
  status ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_sl_renewal (status, renewal_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS software_licence_assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  licence_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  asset_id INT UNSIGNED NULL,
  assigned_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sla_lic (licence_id),
  CONSTRAINT fk_h4_sla_lic FOREIGN KEY (licence_id) REFERENCES software_licences(id) ON DELETE CASCADE,
  CONSTRAINT fk_h4_sla_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_h4_sla_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
