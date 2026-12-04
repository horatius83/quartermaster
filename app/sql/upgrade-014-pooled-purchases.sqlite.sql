-- Lets a player ask the rest of their party to chip in for a cart, in a campaign whose characters keep purses of their
-- own. pool_started_at is set while the cart asks the party; cart_pledges holds each character's answer. Coin still only
-- moves when the DM approves the cart.
-- The app runs this itself. By hand: sqlite3 storage/quartermaster.sqlite < app/sql/upgrade-014-pooled-purchases.sqlite.sql   (run once)

ALTER TABLE carts ADD COLUMN pool_started_at TEXT NULL;

-- The app checks for this table to tell whether the upgrade is done, so it comes last.
CREATE TABLE IF NOT EXISTS cart_pledges (
  cart_id      INTEGER NOT NULL REFERENCES carts(id) ON DELETE CASCADE,
  character_id INTEGER NOT NULL REFERENCES characters(id) ON DELETE CASCADE,
  status       TEXT NOT NULL DEFAULT 'asked' CHECK (status IN ('asked','pledged','declined')),
  amount_cp    INTEGER NOT NULL DEFAULT 0,
  asked_at     TEXT NOT NULL,
  answered_at  TEXT NULL,
  PRIMARY KEY (cart_id, character_id)
);
CREATE INDEX IF NOT EXISTS ix_cart_pledges_character ON cart_pledges (character_id, status)
