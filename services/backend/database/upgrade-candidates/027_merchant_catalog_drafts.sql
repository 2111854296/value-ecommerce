-- Optional isolated merchant proposal workspace. Independent from platform publication drafts.
CREATE TABLE merchant_catalog_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_mcatalog_draft_tenant(merchant_id,id),
 UNIQUE KEY uq_mcatalog_draft_product(merchant_id,product_id),
 CONSTRAINT fk_mcatalog_draft_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_mcatalog_draft_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_mcatalog_draft_creator FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE merchant_catalog_draft_revisions (
 merchant_id BIGINT UNSIGNED NOT NULL,
 draft_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,draft_id,revision),
 UNIQUE KEY uq_mcatalog_draft_request(actor_user_id,request_key),
 CONSTRAINT fk_mcatalog_revision_draft FOREIGN KEY(merchant_id,draft_id) REFERENCES merchant_catalog_drafts(merchant_id,id),
 CONSTRAINT fk_mcatalog_revision_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
