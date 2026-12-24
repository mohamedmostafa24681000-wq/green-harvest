-- Green Harvest - MySQL schema (الإنتاج على استضافة مشتركة)
-- الترميز utf8mb4 لدعم العربي و الإيموجي.
-- التشغيل: استوردوا الملف ده من phpMyAdmin بعد إنشاء قاعدة البيانات.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120) NOT NULL,
  phone          VARCHAR(20)  NOT NULL,
  email          VARCHAR(190) NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('farmer','buyer','charity','admin') NOT NULL DEFAULT 'farmer',
  phone_verified TINYINT(1) NOT NULL DEFAULT 0,
  email_verified TINYINT(1) NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL,
  updated_at     DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_phone (phone),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  ip         VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sessions_token (token_hash),
  KEY ix_sessions_user (user_id),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS otp_codes (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  channel     ENUM('sms','email','whatsapp','dev') NOT NULL,
  purpose     ENUM('phone_verify','login','password_reset') NOT NULL DEFAULT 'phone_verify',
  code_hash   VARCHAR(255) NOT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  consumed_at DATETIME NULL,
  created_at  DATETIME NOT NULL,
  expires_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_otp_user (user_id, purpose),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       VARCHAR(40) NOT NULL,
  key_hash     CHAR(64) NOT NULL,
  window_start INT UNSIGNED NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, key_hash, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listings (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  seller_id    INT UNSIGNED NOT NULL,
  crop         VARCHAR(120) NOT NULL,
  quantity_kg  DECIMAL(10,2) NOT NULL,
  remaining_kg DECIMAL(10,2) NOT NULL,
  price_per_kg DECIMAL(10,2) NOT NULL,
  governorate  VARCHAR(80) NOT NULL,
  area         VARCHAR(120) NOT NULL,
  description  TEXT NULL,
  status       ENUM('active','sold','closed') NOT NULL DEFAULT 'active',
  created_at   DATETIME NOT NULL,
  updated_at   DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_listings_status (status, created_at),
  KEY ix_listings_seller (seller_id),
  KEY ix_listings_crop (crop),
  CONSTRAINT fk_listings_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id  INT UNSIGNED NOT NULL,
  buyer_id    INT UNSIGNED NOT NULL,
  seller_id   INT UNSIGNED NOT NULL,
  quantity_kg DECIMAL(10,2) NOT NULL,
  unit_price  DECIMAL(10,2) NOT NULL,
  total_price DECIMAL(12,2) NOT NULL,
  status      ENUM('pending','accepted','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  note        VARCHAR(500) NULL,
  created_at  DATETIME NOT NULL,
  updated_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_orders_listing (listing_id),
  KEY ix_orders_buyer (buyer_id, created_at),
  KEY ix_orders_seller (seller_id, created_at),
  KEY ix_orders_status (status),
  CONSTRAINT fk_orders_listing FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE,
  CONSTRAINT fk_orders_buyer FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_orders_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS charities (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name              VARCHAR(190) NOT NULL,
  description       VARCHAR(500) NULL,
  governorate       VARCHAR(80) NULL,
  area              VARCHAR(120) NULL,
  address           VARCHAR(255) NULL,
  lat               DECIMAL(9,6) NULL,
  lng               DECIMAL(9,6) NULL,
  phone             VARCHAR(30) NULL,
  website           VARCHAR(255) NULL,
  accepts_produce   TINYINT(1) NOT NULL DEFAULT 0,
  verified          TINYINT(1) NOT NULL DEFAULT 0,
  is_demo           TINYINT(1) NOT NULL DEFAULT 1,
  source_url        VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_charities_verified (verified, accepts_produce)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS donations (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  charity_id  INT UNSIGNED NULL,
  crop        VARCHAR(120) NOT NULL,
  quantity    VARCHAR(60) NOT NULL,
  area        VARCHAR(120) NOT NULL,
  note        VARCHAR(500) NULL,
  status      ENUM('open','matched','collected','cancelled') NOT NULL DEFAULT 'open',
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_donations_user (user_id, created_at),
  CONSTRAINT fk_donations_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_donations_charity FOREIGN KEY (charity_id) REFERENCES charities (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS diagnoses (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,
  crop_hint   VARCHAR(120) NULL,
  provider    VARCHAR(40) NOT NULL,
  model       VARCHAR(80) NULL,
  summary     TEXT NULL,
  raw_json    MEDIUMTEXT NULL,
  image_path  VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_diagnoses_user (user_id, created_at),
  CONSTRAINT fk_diagnoses_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  session_id VARCHAR(64) NOT NULL,
  role       ENUM('user','assistant') NOT NULL,
  content    TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_chat_session (session_id, created_at),
  CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS weather_subscriptions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  label       VARCHAR(120) NULL,
  lat         DECIMAL(9,6) NOT NULL,
  lng         DECIMAL(9,6) NOT NULL,
  governorate VARCHAR(80) NULL,
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_weather_user (user_id),
  CONSTRAINT fk_weather_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(60) NOT NULL,
  ip         VARCHAR(45) NULL,
  meta       VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- متابعة المحاصيل: المشتري يتابع عرض معين و يشوفه في قائمة المتابعات.
CREATE TABLE IF NOT EXISTS listing_follows (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  listing_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_follow (user_id, listing_id),
  KEY idx_listing (listing_id),
  CONSTRAINT fk_follow_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_follow_listing FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
