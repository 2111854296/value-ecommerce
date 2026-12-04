-- Internal risk case triage only. Closing a case never authorizes a transaction.
CREATE TABLE risk_review_cases (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 case_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 category VARCHAR(32) NOT NULL, evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'pending', revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_rrc_key(merchant_id,case_key), UNIQUE KEY uq_rrc_tenant(merchant_id,id),
 CONSTRAINT fk_rrc_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_rrc_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE risk_case_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 case_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision BIGINT UNSIGNED NOT NULL, from_state VARCHAR(16) NOT NULL, to_state VARCHAR(16) NOT NULL,
 reason_code VARCHAR(32) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_rce_event(merchant_id,case_id,event_key),
 UNIQUE KEY uq_rce_revision(merchant_id,case_id,revision),
 CONSTRAINT fk_rce_case FOREIGN KEY(merchant_id,case_id) REFERENCES risk_review_cases(merchant_id,id),
 CONSTRAINT fk_rce_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
