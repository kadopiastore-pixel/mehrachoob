<?php
/**
 * Table definitions for every woodshop-core table (PRD §5.7, §6.6).
 *
 * All tables are created in M1, even those used only in later phases (B2B in P6),
 * so later milestones never need a heavy migration on a live store.
 *
 * Written for dbDelta(): one column per line, two spaces after PRIMARY KEY,
 * KEY instead of INDEX. JSON payloads use LONGTEXT (MariaDB reports JSON as
 * LONGTEXT, which would make dbDelta re-ALTER on every run).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Install;

final class Schema {

	/**
	 * Table name (without prefix) => column/key body.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			// ---------- PRD-2: wholesale & leads ----------
			'ws_leads'             => "
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  phone VARCHAR(11) NOT NULL,
  name VARCHAR(190) NULL,
  shop_name VARCHAR(190) NULL,
  province VARCHAR(64) NULL,
  city VARCHAR(64) NULL,
  business_type VARCHAR(32) NULL,
  source_self VARCHAR(32) NULL,
  ft_utm_source VARCHAR(100) NULL,
  ft_utm_medium VARCHAR(100) NULL,
  ft_utm_campaign VARCHAR(150) NULL,
  lt_utm_source VARCHAR(100) NULL,
  lt_utm_medium VARCHAR(100) NULL,
  lt_utm_campaign VARCHAR(150) NULL,
  referrer VARCHAR(255) NULL,
  landing_page VARCHAR(255) NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'unverified',
  assigned_to BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  verified_at DATETIME NULL,
  last_activity_at DATETIME NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY phone (phone),
  KEY status (status),
  KEY assigned_to (assigned_to)",

			'ws_lead_notes'        => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id BIGINT UNSIGNED NOT NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  note TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY lead_id (lead_id)',

			'ws_otp'               => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  phone VARCHAR(11) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip VARBINARY(16) NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY phone (phone)',

			'ws_catalog_downloads' => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  download_id CHAR(12) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  tier TINYINT NOT NULL,
  filters LONGTEXT NULL,
  file_path VARCHAR(255) NULL,
  generated_by BIGINT UNSIGNED NULL,
  ip VARBINARY(16) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY download_id (download_id),
  KEY user_id (user_id)',

			'ws_tier_log'          => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  old_tier TINYINT NULL,
  new_tier TINYINT NOT NULL,
  reason VARCHAR(255) NOT NULL,
  changed_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id)',

			// ---------- PRD-3: back-office ----------
			'ws_suppliers'         => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code CHAR(3) NOT NULL,
  name VARCHAR(190) NOT NULL,
  phone VARCHAR(20) NULL,
  city VARCHAR(64) NULL,
  default_margin DECIMAL(6,3) NULL,
  lead_time_days SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  stale_after_days SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  notes TEXT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY code (code)',

			'ws_product_suppliers' => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  supplier_sku VARCHAR(64) NULL,
  cost BIGINT UNSIGNED NOT NULL,
  supplier_stock INT NULL,
  lead_time_days SMALLINT UNSIGNED NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  updated_by BIGINT UNSIGNED NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY prod_sup (product_id,supplier_id),
  KEY supplier_id (supplier_id)',

			'ws_prices'            => '
  product_id BIGINT UNSIGNED NOT NULL,
  price_t1 BIGINT UNSIGNED NULL,
  price_t2 BIGINT UNSIGNED NULL,
  price_t3 BIGINT UNSIGNED NULL,
  price_digikala BIGINT UNSIGNED NULL,
  price_snappshop BIGINT UNSIGNED NULL,
  price_basalam BIGINT UNSIGNED NULL,
  computed_at DATETIME NOT NULL,
  PRIMARY KEY  (product_id)',

			'ws_price_history'     => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  field VARCHAR(24) NOT NULL,
  old_value BIGINT NULL,
  new_value BIGINT NULL,
  source VARCHAR(24) NOT NULL,
  batch_id CHAR(36) NULL,
  user_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY product_id (product_id),
  KEY batch_id (batch_id)',

			'ws_reservations'      => "
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  source_type VARCHAR(16) NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY product_status (product_id,status),
  KEY source (source_type,source_id)",

			'ws_notification_log'  => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event VARCHAR(48) NOT NULL,
  recipient VARCHAR(64) NOT NULL,
  channel VARCHAR(8) NOT NULL,
  payload LONGTEXT NULL,
  status VARCHAR(12) NOT NULL,
  provider_ref VARCHAR(64) NULL,
  error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  PRIMARY KEY  (id),
  KEY event (event),
  KEY status (status)',

			'ws_agent_jobs'        => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  agent VARCHAR(24) NOT NULL,
  input LONGTEXT NOT NULL,
  status VARCHAR(12) NOT NULL,
  tokens_in INT UNSIGNED NULL,
  tokens_out INT UNSIGNED NULL,
  error TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  PRIMARY KEY  (id),
  KEY agent_status (agent,status)',

			'ws_agent_suggestions' => "
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NULL,
  field VARCHAR(48) NOT NULL,
  current_value LONGTEXT NULL,
  proposed_value LONGTEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  reviewer_id BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  PRIMARY KEY  (id),
  KEY job_id (job_id),
  KEY status (status)",

			'ws_intake_items'      => "
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  channel VARCHAR(16) NOT NULL,
  sender_id BIGINT UNSIGNED NULL,
  file_path VARCHAR(255) NULL,
  file_hash CHAR(64) NULL,
  mime VARCHAR(64) NULL,
  caption TEXT NULL,
  supplier_id BIGINT UNSIGNED NULL,
  content_type VARCHAR(24) NULL,
  extracted LONGTEXT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'received',
  job_id BIGINT UNSIGNED NULL,
  batch_id CHAR(36) NULL,
  error TEXT NULL,
  created_at DATETIME NOT NULL,
  applied_at DATETIME NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY file_hash (file_hash),
  KEY status (status)",

			'ws_purchase_orders'   => "
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  po_no VARCHAR(20) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  items LONGTEXT NOT NULL,
  total BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  received_at DATETIME NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY po_no (po_no),
  KEY supplier_status (supplier_id,status)",

			// ---------- Wallet and lucky wheel (owner 1405/09/16) ----------
			'ws_wallet'            => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(16) NOT NULL,
  amount BIGINT NOT NULL,
  remaining BIGINT NOT NULL DEFAULT 0,
  order_id BIGINT UNSIGNED NULL,
  lot_id BIGINT UNSIGNED NULL,
  note VARCHAR(190) NULL,
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY order_id (order_id)',

			'ws_wheel_spins'       => "
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'ready',
  prize_label VARCHAR(190) NULL,
  prize_type VARCHAR(16) NULL,
  prize_value BIGINT NOT NULL DEFAULT 0,
  coupon_code VARCHAR(32) NULL,
  created_at DATETIME NOT NULL,
  spun_at DATETIME NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_id (order_id),
  KEY user_status (user_id,status)",

			'ws_audit_log'         => '
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_id BIGINT UNSIGNED NULL,
  action VARCHAR(48) NOT NULL,
  object_type VARCHAR(24) NOT NULL,
  object_id BIGINT UNSIGNED NULL,
  before_json LONGTEXT NULL,
  after_json LONGTEXT NULL,
  ip VARBINARY(16) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY object (object_type,object_id),
  KEY actor_id (actor_id),
  KEY created_at (created_at)',
		);
	}
}
