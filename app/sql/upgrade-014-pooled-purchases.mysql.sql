-- Lets a player ask the rest of their party to chip in for a cart, in a campaign whose characters keep purses of their
-- own. pool_started_at is set while the cart asks the party; cart_pledges holds each character's answer. Coin still only
-- moves when the DM approves the cart.
-- The app runs this itself and finishes it if it was interrupted. Importing it by hand via
-- phpMyAdmin > Import works once; a second import stops at the column that already exists.

ALTER TABLE carts ADD COLUMN pool_started_at DATETIME NULL AFTER price_pct;

-- The app checks for this table to tell whether the upgrade is done, so it comes last.
CREATE TABLE IF NOT EXISTS cart_pledges (
  cart_id      INT UNSIGNED NOT NULL,
  character_id INT UNSIGNED NOT NULL,
  status       ENUM('asked','pledged','declined') NOT NULL DEFAULT 'asked',
  amount_cp    INT NOT NULL DEFAULT 0,
  asked_at     DATETIME NOT NULL,
  answered_at  DATETIME NULL,
  PRIMARY KEY (cart_id, character_id),
  KEY ix_cart_pledges_character (character_id, status),
  CONSTRAINT fk_cart_pledges_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_pledges_character FOREIGN KEY (character_id) REFERENCES characters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
