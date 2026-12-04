-- Draft planning records only. No actual issue, conversion, transfer, redemption or destruction.
-- Opaque integer units; business unit scale and limits are not defined by this migration.
CREATE TABLE voucher_accounts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NULL, merchant_id BIGINT UNSIGNED NULL,
 balance_units BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_va_user(user_id), UNIQUE KEY uq_va_merchant(merchant_id),
 CONSTRAINT fk_va_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_va_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE voucher_dispatch_batches (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 batch_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 planned_units BIGINT UNSIGNED NOT NULL, allocated_units BIGINT UNSIGNED NOT NULL DEFAULT 0,
 state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_vdb_key(batch_key),
 CONSTRAINT fk_vdb_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE voucher_lifecycle_intents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 account_id BIGINT UNSIGNED NOT NULL, batch_id BIGINT UNSIGNED NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_kind VARCHAR(24) NOT NULL, planned_units BIGINT UNSIGNED NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_vli_event(account_id,event_key),
 KEY ix_vli_batch(batch_id,id),
 CONSTRAINT fk_vli_account FOREIGN KEY(account_id) REFERENCES voucher_accounts(id),
 CONSTRAINT fk_vli_batch FOREIGN KEY(batch_id) REFERENCES voucher_dispatch_batches(id),
 CONSTRAINT fk_vli_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- No public mutation route or execution service. Owner exclusivity and batch constraints are service checks.
