-- SOWI Home Care, core schema (MariaDB 10.6+/MySQL 8+).
-- Money is stored in integer cents (USD). Timestamps are local Pacific wall clock.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  `key`       VARCHAR(120) NOT NULL,
  value       JSON NOT NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_users (
  id            CHAR(36)     NOT NULL,
  username      VARCHAR(40)  NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  email         VARCHAR(190) DEFAULT NULL,
  phone         VARCHAR(40)  DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('owner','admin','manager','coordinator','caregiver') NOT NULL DEFAULT 'coordinator',
  status        ENUM('active','disabled') NOT NULL DEFAULT 'active',
  last_login_at DATETIME     DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_sessions (
  id         CHAR(36) NOT NULL,
  staff_id   CHAR(36) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_session_token (token_hash),
  KEY idx_staff_session_staff (staff_id),
  CONSTRAINT fk_staff_session FOREIGN KEY (staff_id) REFERENCES staff_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_keys (
  id          CHAR(36)     NOT NULL,
  key_id      VARCHAR(40)  NOT NULL,
  name        VARCHAR(120) NOT NULL,
  secret_hash VARCHAR(255) NOT NULL,
  scopes      JSON NOT NULL,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  last_used_at DATETIME    DEFAULT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_key (key_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id              CHAR(36)     NOT NULL,
  username        VARCHAR(40)  NOT NULL,
  full_name       VARCHAR(160) NOT NULL,
  email           VARCHAR(190) DEFAULT NULL,
  phone           VARCHAR(40)  DEFAULT NULL,
  password_hash   VARCHAR(255) DEFAULT NULL,
  status          ENUM('active','disabled') NOT NULL DEFAULT 'active',
  marketing_opt_in TINYINT(1)  NOT NULL DEFAULT 0,
  last_login_at   DATETIME     DEFAULT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_username (username),
  UNIQUE KEY uq_user_email (email),
  KEY idx_user_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_sessions (
  id         CHAR(36) NOT NULL,
  user_id    CHAR(36) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  kind       ENUM('session','remember') NOT NULL DEFAULT 'session',
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME DEFAULT NULL,
  ip         VARCHAR(64) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_session_token (token_hash),
  KEY idx_user_session_user (user_id),
  CONSTRAINT fk_user_session FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS otp_codes (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifier VARCHAR(190) NOT NULL,
  purpose    VARCHAR(40)  NOT NULL DEFAULT 'login',
  code_hash  CHAR(64)     NOT NULL,
  attempts   TINYINT      NOT NULL DEFAULT 0,
  expires_at DATETIME     NOT NULL,
  consumed_at DATETIME    DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_otp_identifier (identifier, purpose, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS addresses (
  id             CHAR(36)     NOT NULL,
  user_id        CHAR(36)     NOT NULL,
  label          VARCHAR(60)  DEFAULT NULL,
  recipient_name VARCHAR(160) DEFAULT NULL,
  line1          VARCHAR(190) NOT NULL,
  line2          VARCHAR(190) DEFAULT NULL,
  city           VARCHAR(120) NOT NULL,
  state          CHAR(2)      NOT NULL DEFAULT 'CA',
  zip            VARCHAR(10)  NOT NULL,
  county         VARCHAR(80)  DEFAULT NULL,
  access_notes   VARCHAR(500) DEFAULT NULL,
  is_default     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_address_user (user_id),
  CONSTRAINT fk_address_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS care_recipients (
  id                 CHAR(36)     NOT NULL,
  user_id            CHAR(36)     NOT NULL,
  full_name          VARCHAR(160) NOT NULL,
  relationship       VARCHAR(60)  DEFAULT NULL,
  dob                DATE         DEFAULT NULL,
  phone              VARCHAR(40)  DEFAULT NULL,
  mobility_notes     VARCHAR(500) DEFAULT NULL,
  conditions_summary VARCHAR(500) DEFAULT NULL,
  allergies          VARCHAR(300) DEFAULT NULL,
  physician_name     VARCHAR(160) DEFAULT NULL,
  physician_phone    VARCHAR(40)  DEFAULT NULL,
  preferences        TEXT         DEFAULT NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_recipient_user (user_id),
  CONSTRAINT fk_recipient_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_categories (
  id    CHAR(36)     NOT NULL,
  code  VARCHAR(40)  NOT NULL,
  name  VARCHAR(120) NOT NULL,
  blurb VARCHAR(255) DEFAULT NULL,
  icon  VARCHAR(40)  DEFAULT NULL,
  sort  INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_category_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id              CHAR(36)     NOT NULL,
  code            VARCHAR(60)  NOT NULL,
  category_code   VARCHAR(40)  NOT NULL,
  name            VARCHAR(160) NOT NULL,
  slug            VARCHAR(80)  NOT NULL,
  tagline         VARCHAR(255) DEFAULT NULL,
  description     MEDIUMTEXT   DEFAULT NULL,
  icon            VARCHAR(40)  DEFAULT NULL,
  image           VARCHAR(190) DEFAULT NULL,
  unit            ENUM('hour','visit','day','package') NOT NULL DEFAULT 'hour',
  base_rate_cents BIGINT       NOT NULL DEFAULT 0,
  min_hours       DECIMAL(4,2) NOT NULL DEFAULT 3.00,
  max_hours       DECIMAL(4,2) NOT NULL DEFAULT 24.00,
  is_taxable      TINYINT(1)   NOT NULL DEFAULT 0,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  is_featured     TINYINT(1)   NOT NULL DEFAULT 0,
  sort            INT          NOT NULL DEFAULT 0,
  metadata        JSON         DEFAULT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_code (code),
  UNIQUE KEY uq_service_slug (slug),
  KEY idx_service_category (category_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_options (
  id          CHAR(36)     NOT NULL,
  code        VARCHAR(60)  NOT NULL,
  name        VARCHAR(160) NOT NULL,
  description VARCHAR(300) DEFAULT NULL,
  price_cents BIGINT       NOT NULL DEFAULT 0,
  unit        ENUM('visit','hour','each') NOT NULL DEFAULT 'visit',
  is_taxable  TINYINT(1)   NOT NULL DEFAULT 0,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  sort        INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_option_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS caregivers (
  id             CHAR(36)     NOT NULL,
  full_name      VARCHAR(160) NOT NULL,
  email          VARCHAR(190) DEFAULT NULL,
  phone          VARCHAR(40)  DEFAULT NULL,
  role           VARCHAR(60)  NOT NULL DEFAULT 'Caregiver',
  certifications JSON         DEFAULT NULL,
  languages      JSON         DEFAULT NULL,
  status         ENUM('active','inactive','on_leave') NOT NULL DEFAULT 'active',
  rating         DECIMAL(2,1) DEFAULT NULL,
  bio            TEXT         DEFAULT NULL,
  photo          VARCHAR(190) DEFAULT NULL,
  hired_at       DATE         DEFAULT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id                    CHAR(36)     NOT NULL,
  ref                   VARCHAR(20)  NOT NULL,
  user_id               CHAR(36)     NOT NULL,
  care_recipient_id     CHAR(36)     DEFAULT NULL,
  service_id            CHAR(36)     DEFAULT NULL,
  service_code          VARCHAR(60)  NOT NULL,
  service_name          VARCHAR(160) NOT NULL,
  status                ENUM('requested','assessment','quoted','scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'requested',
  frequency             ENUM('one_time','daily','weekly','biweekly','monthly','live_in') NOT NULL DEFAULT 'weekly',
  start_date            DATE         DEFAULT NULL,
  end_date              DATE         DEFAULT NULL,
  days_of_week          VARCHAR(20)  DEFAULT NULL,
  start_time            TIME         DEFAULT NULL,
  hours_per_visit       DECIMAL(4,2) NOT NULL DEFAULT 4.00,
  visits_per_week       TINYINT      NOT NULL DEFAULT 5,
  hourly_rate_cents     BIGINT       NOT NULL DEFAULT 0,
  estimated_hours_week  DECIMAL(6,2) NOT NULL DEFAULT 0,
  subtotal_cents        BIGINT       NOT NULL DEFAULT 0,
  tax_cents             BIGINT       NOT NULL DEFAULT 0,
  total_cents           BIGINT       NOT NULL DEFAULT 0,
  deposit_cents         BIGINT       NOT NULL DEFAULT 0,
  address_line1         VARCHAR(190) DEFAULT NULL,
  address_line2         VARCHAR(190) DEFAULT NULL,
  city                  VARCHAR(120) DEFAULT NULL,
  state                 CHAR(2)      NOT NULL DEFAULT 'CA',
  zip                   VARCHAR(10)  DEFAULT NULL,
  county                VARCHAR(80)  DEFAULT NULL,
  care_notes            TEXT         DEFAULT NULL,
  care_plan             JSON         DEFAULT NULL,
  assigned_caregiver_id CHAR(36)     DEFAULT NULL,
  source                ENUM('web','phone','referral','partner') NOT NULL DEFAULT 'web',
  created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_ref (ref),
  KEY idx_booking_user (user_id),
  KEY idx_booking_status (status),
  KEY idx_booking_date (start_date),
  CONSTRAINT fk_booking_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_history (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id CHAR(36) NOT NULL,
  status     VARCHAR(40) NOT NULL,
  note       VARCHAR(500) DEFAULT NULL,
  actor_type VARCHAR(30) NOT NULL DEFAULT 'system',
  actor_id   VARCHAR(40) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_booking_history_booking (booking_id, created_at),
  CONSTRAINT fk_booking_history FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotes (
  id             CHAR(36)     NOT NULL,
  ref            VARCHAR(20)  NOT NULL,
  user_id        CHAR(36)     NOT NULL,
  booking_id     CHAR(36)     DEFAULT NULL,
  status         ENUM('draft','sent','accepted','declined','expired') NOT NULL DEFAULT 'sent',
  line_items     JSON         NOT NULL,
  subtotal_cents BIGINT       NOT NULL DEFAULT 0,
  discount_cents BIGINT       NOT NULL DEFAULT 0,
  tax_cents      BIGINT       NOT NULL DEFAULT 0,
  total_cents    BIGINT       NOT NULL DEFAULT 0,
  deposit_cents  BIGINT       NOT NULL DEFAULT 0,
  valid_until    DATE         DEFAULT NULL,
  notes          TEXT         DEFAULT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_quote_ref (ref),
  KEY idx_quote_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  id               CHAR(36)     NOT NULL,
  ref              VARCHAR(20)  NOT NULL,
  user_id          CHAR(36)     NOT NULL,
  booking_id       CHAR(36)     DEFAULT NULL,
  quote_id         CHAR(36)     DEFAULT NULL,
  status           ENUM('draft','sent','partial','paid','void','refunded') NOT NULL DEFAULT 'draft',
  line_items       JSON         NOT NULL,
  subtotal_cents   BIGINT       NOT NULL DEFAULT 0,
  tax_cents        BIGINT       NOT NULL DEFAULT 0,
  total_cents      BIGINT       NOT NULL DEFAULT 0,
  amount_paid_cents BIGINT      NOT NULL DEFAULT 0,
  currency         CHAR(3)      NOT NULL DEFAULT 'USD',
  due_date         DATE         DEFAULT NULL,
  issued_at        DATETIME     DEFAULT NULL,
  paid_at          DATETIME     DEFAULT NULL,
  notes            TEXT         DEFAULT NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoice_ref (ref),
  KEY idx_invoice_user (user_id),
  KEY idx_invoice_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id           CHAR(36)    NOT NULL,
  invoice_id   CHAR(36)    DEFAULT NULL,
  booking_id   CHAR(36)    DEFAULT NULL,
  user_id      CHAR(36)    DEFAULT NULL,
  provider     ENUM('stripe','demo','cash','check','bank') NOT NULL DEFAULT 'stripe',
  mode         ENUM('test','live') NOT NULL DEFAULT 'test',
  merchant_ref VARCHAR(80) NOT NULL,
  provider_id  VARCHAR(120) DEFAULT NULL,
  amount_cents BIGINT      NOT NULL DEFAULT 0,
  fee_cents    BIGINT      NOT NULL DEFAULT 0,
  net_cents    BIGINT      NOT NULL DEFAULT 0,
  currency     CHAR(3)     NOT NULL DEFAULT 'USD',
  status       ENUM('pending','succeeded','failed','refunded','cancelled') NOT NULL DEFAULT 'pending',
  method_label VARCHAR(80) DEFAULT NULL,
  raw          JSON        DEFAULT NULL,
  created_at   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at      DATETIME    DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_merchant_ref (merchant_ref),
  KEY idx_payment_invoice (invoice_id),
  KEY idx_payment_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ledger_entries (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  entry_date  DATE        NOT NULL,
  account     VARCHAR(40) NOT NULL,
  debit_cents BIGINT      NOT NULL DEFAULT 0,
  credit_cents BIGINT     NOT NULL DEFAULT 0,
  ref_type    VARCHAR(30) NOT NULL,
  ref_id      VARCHAR(40) NOT NULL,
  memo        VARCHAR(255) DEFAULT NULL,
  created_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ledger_account (account, entry_date),
  KEY idx_ledger_ref (ref_type, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settlements (
  id               CHAR(36)    NOT NULL,
  invoice_id       CHAR(36)    NOT NULL,
  payment_id       CHAR(36)    DEFAULT NULL,
  gross_cents      BIGINT      NOT NULL DEFAULT 0,
  tax_cents        BIGINT      NOT NULL DEFAULT 0,
  processor_fee_cents BIGINT   NOT NULL DEFAULT 0,
  net_base_cents   BIGINT      NOT NULL DEFAULT 0,
  commission_bps   INT         NOT NULL DEFAULT 250,
  commission_cents BIGINT      NOT NULL DEFAULT 0,
  merchant_net_cents BIGINT    NOT NULL DEFAULT 0,
  currency         CHAR(3)     NOT NULL DEFAULT 'USD',
  status           ENUM('accrued','hub_synced','held','failed') NOT NULL DEFAULT 'accrued',
  hub_ref          VARCHAR(80) DEFAULT NULL,
  hub_response     JSON        DEFAULT NULL,
  created_at       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_settlement_invoice (invoice_id),
  KEY idx_settlement_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settlement_queue (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id CHAR(36) NOT NULL,
  payment_id CHAR(36) DEFAULT NULL,
  event      VARCHAR(20) NOT NULL,
  payload    JSON NOT NULL,
  status     ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts   INT NOT NULL DEFAULT 0,
  last_error VARCHAR(500) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_settlement_queue (invoice_id, event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documents (
  id         CHAR(36)     NOT NULL,
  ref        VARCHAR(24)  NOT NULL,
  type       ENUM('invoice','receipt','care_plan','agreement','statement') NOT NULL,
  user_id    CHAR(36)     DEFAULT NULL,
  booking_id CHAR(36)     DEFAULT NULL,
  invoice_id CHAR(36)     DEFAULT NULL,
  filename   VARCHAR(160) NOT NULL,
  mime       VARCHAR(80)  NOT NULL DEFAULT 'application/pdf',
  bytes      INT          NOT NULL DEFAULT 0,
  html       MEDIUMTEXT   DEFAULT NULL,
  pdf_base64 MEDIUMTEXT   DEFAULT NULL,
  status     ENUM('generated','sent','failed') NOT NULL DEFAULT 'generated',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_document_ref (ref),
  KEY idx_document_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id         CHAR(36)     NOT NULL,
  user_id    CHAR(36)     DEFAULT NULL,
  booking_id CHAR(36)     DEFAULT NULL,
  invoice_id CHAR(36)     DEFAULT NULL,
  channel    ENUM('whatsapp','email') NOT NULL,
  to_address VARCHAR(190) NOT NULL,
  template   VARCHAR(60)  DEFAULT NULL,
  subject    VARCHAR(190) DEFAULT NULL,
  body       MEDIUMTEXT   NOT NULL,
  status     ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
  provider_id VARCHAR(120) DEFAULT NULL,
  error      VARCHAR(500) DEFAULT NULL,
  attempts   INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at    DATETIME     DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_notification_status (status, created_at),
  KEY idx_notification_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(160) NOT NULL,
  email      VARCHAR(190) DEFAULT NULL,
  phone      VARCHAR(40)  DEFAULT NULL,
  service    VARCHAR(120) DEFAULT NULL,
  message    TEXT         NOT NULL,
  status     ENUM('new','read','closed') NOT NULL DEFAULT 'new',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contact_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email      VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_newsletter_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
  id          CHAR(36)     NOT NULL,
  user_id     CHAR(36)     DEFAULT NULL,
  booking_id  CHAR(36)     DEFAULT NULL,
  author      VARCHAR(120) NOT NULL,
  rating      TINYINT      NOT NULL DEFAULT 5,
  body        TEXT         NOT NULL,
  source      ENUM('google','site') NOT NULL DEFAULT 'site',
  is_approved TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_review_approved (is_approved, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tax_rates (
  id             CHAR(36)    NOT NULL,
  code           VARCHAR(40) NOT NULL,
  name           VARCHAR(120) NOT NULL,
  state          CHAR(2)     NOT NULL DEFAULT 'CA',
  county         VARCHAR(80) DEFAULT NULL,
  rate_bps       INT         NOT NULL DEFAULT 0,
  applies_to     ENUM('services','goods','all') NOT NULL DEFAULT 'goods',
  is_exempt      TINYINT(1)  NOT NULL DEFAULT 0,
  effective_from DATE        DEFAULT NULL,
  created_at     DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tax_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS us_zips (
  zip             CHAR(5)      NOT NULL,
  city            VARCHAR(120) NOT NULL,
  state           CHAR(2)      NOT NULL DEFAULT 'CA',
  county          VARCHAR(80)  NOT NULL,
  is_service_area TINYINT(1)   NOT NULL DEFAULT 0,
  area_code       VARCHAR(12)  DEFAULT NULL,
  lat             DECIMAL(9,6) DEFAULT NULL,
  lng             DECIMAL(9,6) DEFAULT NULL,
  PRIMARY KEY (zip),
  KEY idx_zip_county (county),
  KEY idx_zip_city (city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_areas (
  id               CHAR(36)     NOT NULL,
  county           VARCHAR(80)  NOT NULL,
  state            CHAR(2)      NOT NULL DEFAULT 'CA',
  cities           JSON         DEFAULT NULL,
  is_primary       TINYINT(1)   NOT NULL DEFAULT 1,
  travel_fee_cents BIGINT       NOT NULL DEFAULT 0,
  sort             INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_area_county (county, state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS integration_events (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event       VARCHAR(80)  NOT NULL,
  entity_type VARCHAR(40)  NOT NULL,
  entity_id   VARCHAR(40)  NOT NULL,
  payload     JSON         DEFAULT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_event_name (event, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_endpoints (
  id            CHAR(36)     NOT NULL,
  name          VARCHAR(120) NOT NULL,
  url           VARCHAR(255) NOT NULL,
  secret        VARCHAR(80)  NOT NULL,
  events        JSON         NOT NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_deliveries (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  endpoint_id CHAR(36) NOT NULL,
  event_id    BIGINT UNSIGNED NOT NULL,
  status      VARCHAR(20) NOT NULL DEFAULT 'pending',
  http_status INT DEFAULT NULL,
  response    VARCHAR(500) DEFAULT NULL,
  attempts    INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_webhook_delivery (endpoint_id, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_type  VARCHAR(30)  NOT NULL,
  actor_id    VARCHAR(40)  DEFAULT NULL,
  action      VARCHAR(80)  NOT NULL,
  entity_type VARCHAR(40)  DEFAULT NULL,
  entity_id   VARCHAR(40)  DEFAULT NULL,
  details     JSON         DEFAULT NULL,
  ip_address  VARCHAR(64)  DEFAULT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_entity (entity_type, entity_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       VARCHAR(48) NOT NULL,
  window_start DATETIME    NOT NULL,
  hits         INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cron_runs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  job         VARCHAR(60) NOT NULL,
  summary     JSON DEFAULT NULL,
  started_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_cron_job (job, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_views (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  path       VARCHAR(190) NOT NULL,
  referrer   VARCHAR(255) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  ip_hash    CHAR(40)     DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pageview_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
