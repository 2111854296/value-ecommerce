-- Optional internal candidate, no production permission or approval issuance.
CREATE TABLE catalog_publication_receipts (
 receipt_ref VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 expires_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 operation_id BIGINT UNSIGNED NULL,
 PRIMARY KEY(receipt_ref),
 UNIQUE KEY uq_catalog_pub_receipt_op(operation_id),
 CONSTRAINT fk_catalog_pub_receipt_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
 CONSTRAINT fk_catalog_pub_receipt_op FOREIGN KEY(operation_id) REFERENCES catalog_media_role_operations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
