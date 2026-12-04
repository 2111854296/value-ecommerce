-- Technical ledger only. Unit scale and business issuance policy remain unapproved.
-- MySQL 5.7 does not enforce CHECK; the service validates the exclusive owner fields.
CREATE TABLE contribution_accounts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NULL, merchant_id BIGINT UNSIGNED NULL,
 balance_units BIGINT UNSIGNED NOT NULL DEFAULT 0,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_contribution_user(user_id),
 UNIQUE KEY uq_contribution_merchant(merchant_id),
 CONSTRAINT fk_ca_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_ca_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE contribution_entries (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 account_id BIGINT UNSIGNED NOT NULL, revision BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 delta_units BIGINT NOT NULL, before_units BIGINT UNSIGNED NOT NULL,
 after_units BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_contribution_event(account_id,event_key),
 UNIQUE KEY uq_contribution_revision(account_id,revision),
 CONSTRAINT fk_ce_account FOREIGN KEY(account_id) REFERENCES contribution_accounts(id),
 CONSTRAINT fk_ce_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
