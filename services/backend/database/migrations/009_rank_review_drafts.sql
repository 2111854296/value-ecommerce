-- Non-executable configuration and review drafts. No rank assignment, reward or transfer.
CREATE TABLE rank_config_versions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 version_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 config_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_rcv_key(version_key),
 CONSTRAINT fk_rcv_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE rank_definitions (
 version_id BIGINT UNSIGNED NOT NULL, ordinal TINYINT UNSIGNED NOT NULL,
 label VARCHAR(100) NOT NULL,
 PRIMARY KEY(version_id,ordinal),
 CONSTRAINT fk_rd_version FOREIGN KEY(version_id) REFERENCES rank_config_versions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE rank_review_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 version_id BIGINT UNSIGNED NOT NULL, target_ordinal TINYINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_rrr_request(user_id,request_key),
 CONSTRAINT fk_rrr_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_rrr_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
 CONSTRAINT fk_rrr_rank FOREIGN KEY(version_id,target_ordinal) REFERENCES rank_definitions(version_id,ordinal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE merchant_concession_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 version_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_mcd_version(merchant_id,version_key),
 UNIQUE KEY uq_mcd_tenant(merchant_id,id),
 CONSTRAINT fk_mcd_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_mcd_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE merchant_tip_intents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 config_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_mti_event(merchant_id,event_key),
 CONSTRAINT fk_mti_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_mti_config FOREIGN KEY(merchant_id,config_id) REFERENCES merchant_concession_drafts(merchant_id,id),
 CONSTRAINT fk_mti_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Deliberately no rates, threshold, amount, payout, approved state transition or production seed.
