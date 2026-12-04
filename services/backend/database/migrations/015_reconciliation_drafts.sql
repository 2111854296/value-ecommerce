-- Internal reconciliation observations only; no payment confirmation or settlement.
CREATE TABLE reconciliation_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 order_amount_snapshot DECIMAL(14,2) UNSIGNED NOT NULL,
 reported_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_recon_request(merchant_id,request_key),
 CONSTRAINT fk_recon_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_recon_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
