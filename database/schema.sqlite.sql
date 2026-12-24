-- Green Harvest - SQLite schema (تطوير محلي فقط، بنفس أسماء الأعمدة و الجداول)
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  name           TEXT NOT NULL,
  phone          TEXT NOT NULL UNIQUE,
  email          TEXT UNIQUE,
  password_hash  TEXT NOT NULL,
  role           TEXT NOT NULL DEFAULT 'farmer' CHECK (role IN ('farmer','buyer','charity','admin')),
  phone_verified INTEGER NOT NULL DEFAULT 0,
  email_verified INTEGER NOT NULL DEFAULT 0,
  is_active      INTEGER NOT NULL DEFAULT 1,
  created_at     TEXT NOT NULL,
  updated_at     TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS sessions (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  ip         TEXT,
  user_agent TEXT,
  created_at TEXT NOT NULL,
  expires_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_sessions_user ON sessions(user_id);

CREATE TABLE IF NOT EXISTS otp_codes (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  channel     TEXT NOT NULL CHECK (channel IN ('sms','email','whatsapp','dev')),
  purpose     TEXT NOT NULL DEFAULT 'phone_verify' CHECK (purpose IN ('phone_verify','login','password_reset')),
  code_hash   TEXT NOT NULL,
  attempts    INTEGER NOT NULL DEFAULT 0,
  consumed_at TEXT,
  created_at  TEXT NOT NULL,
  expires_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_otp_user ON otp_codes(user_id, purpose);

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       TEXT NOT NULL,
  key_hash     TEXT NOT NULL,
  window_start INTEGER NOT NULL,
  hits         INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, key_hash, window_start)
);

CREATE TABLE IF NOT EXISTS listings (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  seller_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  crop         TEXT NOT NULL,
  quantity_kg  NUMERIC NOT NULL,
  remaining_kg NUMERIC NOT NULL,
  price_per_kg NUMERIC NOT NULL,
  governorate  TEXT NOT NULL,
  area         TEXT NOT NULL,
  description  TEXT,
  status       TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','sold','closed')),
  created_at   TEXT NOT NULL,
  updated_at   TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_listings_status ON listings(status, created_at);
CREATE INDEX IF NOT EXISTS ix_listings_seller ON listings(seller_id);
CREATE INDEX IF NOT EXISTS ix_listings_crop ON listings(crop);

CREATE TABLE IF NOT EXISTS orders (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  listing_id  INTEGER NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
  buyer_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  seller_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  quantity_kg NUMERIC NOT NULL,
  unit_price  NUMERIC NOT NULL,
  total_price NUMERIC NOT NULL,
  status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','accepted','rejected','completed','cancelled')),
  note        TEXT,
  created_at  TEXT NOT NULL,
  updated_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_orders_listing ON orders(listing_id);
CREATE INDEX IF NOT EXISTS ix_orders_buyer ON orders(buyer_id, created_at);
CREATE INDEX IF NOT EXISTS ix_orders_seller ON orders(seller_id, created_at);
CREATE INDEX IF NOT EXISTS ix_orders_status ON orders(status);

CREATE TABLE IF NOT EXISTS charities (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  name            TEXT NOT NULL,
  description     TEXT,
  governorate     TEXT,
  area            TEXT,
  address         TEXT,
  lat             NUMERIC,
  lng             NUMERIC,
  phone           TEXT,
  website         TEXT,
  accepts_produce INTEGER NOT NULL DEFAULT 0,
  verified        INTEGER NOT NULL DEFAULT 0,
  is_demo         INTEGER NOT NULL DEFAULT 1,
  source_url      TEXT,
  created_at      TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_charities_verified ON charities(verified, accepts_produce);

CREATE TABLE IF NOT EXISTS donations (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  charity_id INTEGER REFERENCES charities(id) ON DELETE SET NULL,
  crop       TEXT NOT NULL,
  quantity   TEXT NOT NULL,
  area       TEXT NOT NULL,
  note       TEXT,
  status     TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','matched','collected','cancelled')),
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_donations_user ON donations(user_id, created_at);

CREATE TABLE IF NOT EXISTS diagnoses (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
  crop_hint  TEXT,
  provider   TEXT NOT NULL,
  model      TEXT,
  summary    TEXT,
  raw_json   TEXT,
  image_path TEXT,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_diagnoses_user ON diagnoses(user_id, created_at);

CREATE TABLE IF NOT EXISTS chat_messages (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
  session_id TEXT NOT NULL,
  role       TEXT NOT NULL CHECK (role IN ('user','assistant')),
  content    TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_chat_session ON chat_messages(session_id, created_at);

CREATE TABLE IF NOT EXISTS weather_subscriptions (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  label       TEXT,
  lat         NUMERIC NOT NULL,
  lng         NUMERIC NOT NULL,
  governorate TEXT,
  created_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_weather_user ON weather_subscriptions(user_id);

CREATE TABLE IF NOT EXISTS audit_log (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER,
  action     TEXT NOT NULL,
  ip         TEXT,
  meta       TEXT,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_audit_action ON audit_log(action, created_at);

CREATE TABLE IF NOT EXISTS listing_follows (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL,
  listing_id INTEGER NOT NULL,
  created_at TEXT NOT NULL,
  UNIQUE (user_id, listing_id)
);
