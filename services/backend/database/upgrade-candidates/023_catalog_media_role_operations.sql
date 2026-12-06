-- Optional isolated candidate after 022; not a deployed migration.
CREATE TABLE catalog_media_role_operations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 draft_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 before_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 after_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_media_role_request(actor_user_id,request_key),
 CONSTRAINT fk_media_role_operation_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_media_role_operation_revision FOREIGN KEY(merchant_id,draft_id,revision) REFERENCES catalog_product_draft_revisions(merchant_id,draft_id,revision),
 CONSTRAINT fk_media_role_operation_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
