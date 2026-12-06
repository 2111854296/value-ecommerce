-- Optional creation candidate; no production grants or approval issuance.
CREATE TABLE catalog_product_creation_receipts (
 receipt_ref VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 expires_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 operation_id BIGINT UNSIGNED NULL,
 PRIMARY KEY(receipt_ref),
 UNIQUE KEY uq_catalog_create_receipt_op(operation_id),
 CONSTRAINT fk_catalog_create_receipt_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
 CONSTRAINT fk_catalog_create_receipt_op FOREIGN KEY(operation_id) REFERENCES catalog_media_role_operations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE catalog_product_creation_links (
 merchant_id BIGINT UNSIGNED NOT NULL,
 draft_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 operation_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(merchant_id,draft_id),
 UNIQUE KEY uq_catalog_create_product(merchant_id,product_id),
 UNIQUE KEY uq_catalog_create_operation(operation_id),
 CONSTRAINT fk_catalog_create_revision FOREIGN KEY(merchant_id,draft_id,revision) REFERENCES catalog_product_draft_revisions(merchant_id,draft_id,revision),
 CONSTRAINT fk_catalog_create_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_catalog_create_operation FOREIGN KEY(operation_id) REFERENCES catalog_media_role_operations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
