-- Metadata and review preparation only; no delivery, publication, tracking or commission.
CREATE TABLE video_content (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 creator_user_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 content_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 creator_kind VARCHAR(16) NOT NULL, state VARCHAR(16) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_vc_key(merchant_id,content_key),
 UNIQUE KEY uq_vc_tenant(merchant_id,id),
 CONSTRAINT fk_vc_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_vc_creator FOREIGN KEY(creator_user_id) REFERENCES users(id),
 CONSTRAINT fk_vc_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE video_versions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 video_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 version_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 title VARCHAR(160) NOT NULL, content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_vv_key(merchant_id,video_id,version_key),
 UNIQUE KEY uq_vv_tenant(merchant_id,id),
 CONSTRAINT fk_vv_video FOREIGN KEY(merchant_id,video_id) REFERENCES video_content(merchant_id,id),
 CONSTRAINT fk_vv_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE video_version_products (
 merchant_id BIGINT UNSIGNED NOT NULL, version_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(merchant_id,version_id,product_id),
 CONSTRAINT fk_vvp_version FOREIGN KEY(merchant_id,version_id) REFERENCES video_versions(merchant_id,id),
 CONSTRAINT fk_vvp_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE video_review_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 version_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'pending_review', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_vrr_key(merchant_id,request_key),
 UNIQUE KEY uq_vrr_version(merchant_id,version_id),
 CONSTRAINT fk_vrr_version FOREIGN KEY(merchant_id,version_id) REFERENCES video_versions(merchant_id,id),
 CONSTRAINT fk_vrr_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
