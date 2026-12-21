-- Phase 8: Super Admin Control Centre. Idempotent.
CREATE TABLE IF NOT EXISTS modules (
  slug VARCHAR(40) NOT NULL PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  version VARCHAR(20) NOT NULL DEFAULT '1.0',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  is_core TINYINT(1) NOT NULL DEFAULT 0,
  depends_on VARCHAR(120) NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO modules (slug,name,description,version,enabled,is_core,depends_on,sort_order) VALUES
 ('tickets','Helpdesk','Tickets, queues, SLAs and work logs','1.2',1,1,NULL,10),
 ('assets','Assets','Asset register, lifecycle, audits and maintenance','1.2',1,0,NULL,20),
 ('licences','Software licences','Licence register and seat assignment','1.0',1,0,'assets',30),
 ('loans','Equipment loans','Reserve and lend equipment','1.0',1,0,'assets',40),
 ('knowledge','Knowledge base','Articles, review dates and attachments','1.1',1,0,NULL,50),
 ('learning','Learning hub','Curated courses, requests and approvals','1.0',1,0,NULL,60),
 ('assistant','Assistant','Quick finder and optional AI routing','1.0',1,0,NULL,70),
 ('monitoring','Service status','On-demand service checks','1.0',1,0,NULL,80),
 ('reports','Reports','Operational reports and exports','1.0',1,0,NULL,90);

CREATE TABLE IF NOT EXISTS custom_fields (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity ENUM('ticket','asset') NOT NULL,
  field_key VARCHAR(40) NOT NULL,
  label VARCHAR(80) NOT NULL,
  field_type ENUM('text','textarea','number','date','dropdown','checkbox','yesno','url') NOT NULL DEFAULT 'text',
  options VARCHAR(1000) NULL,
  help VARCHAR(190) NULL,
  required TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cf_key (entity, field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS custom_field_values (
  field_id INT UNSIGNED NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  value TEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (field_id, entity_id),
  CONSTRAINT fk_p8_cfv_field FOREIGN KEY (field_id) REFERENCES custom_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO settings (`key`,`value`) VALUES ('pw_min_length','10'),('login_max_fails','5'),('login_lock_minutes','15'),('auto_close_resolved_days','0'),('retention_notifications_days','180'),('retention_audit_days','0'),('brand_color',''),('last_maintenance','');
