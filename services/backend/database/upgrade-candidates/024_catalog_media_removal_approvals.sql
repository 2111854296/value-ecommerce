-- Optional candidate only. Approval issuance workflow and production grants are NOT defined here.
CREATE TABLE catalog_media_removal_approvals (
 approval_ref VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 expires_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 operation_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(approval_ref),
 UNIQUE KEY uq_media_removal_approval_operation(operation_id),
 CONSTRAINT fk_media_removal_approval_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
 CONSTRAINT fk_media_removal_approval_operation FOREIGN KEY(operation_id) REFERENCES catalog_media_role_operations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
