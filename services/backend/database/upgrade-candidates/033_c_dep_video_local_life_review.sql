-- A-C-DEP-05/06 + review moderation for C sync.
-- Playback registers private object keys only; signed CDN URLs stay null until a media channel is confirmed.
-- Local life distance stays null while location policy is unconfirmed.
-- No rewards, settlement, or tax channel claims.

-- Widen for evidence_accepted / evidence_rejected (016/010 used VARCHAR(16)=unverified only).
ALTER TABLE task_submissions MODIFY COLUMN state VARCHAR(24) NOT NULL DEFAULT 'unverified';

CREATE TABLE video_playback_assets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 video_id BIGINT UNSIGNED NOT NULL,
 version_id BIGINT UNSIGNED NOT NULL,
 object_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mime_type VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 duration_ms INT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v233_playback_version(merchant_id,version_id),
 UNIQUE KEY uq_v233_playback_object(merchant_id,object_key),
 CONSTRAINT fk_v233_playback_version FOREIGN KEY(merchant_id,version_id) REFERENCES video_versions(merchant_id,id),
 CONSTRAINT fk_v233_playback_video FOREIGN KEY(merchant_id,video_id) REFERENCES video_content(merchant_id,id),
 CONSTRAINT fk_v233_playback_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE local_life_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 category_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 label VARCHAR(80) NOT NULL,
 icon_code VARCHAR(32) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 visibility TINYINT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v233_llc_code(category_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE local_life_services (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 merchant_id BIGINT UNSIGNED NULL,
 store_id BIGINT UNSIGNED NULL,
 title VARCHAR(160) NOT NULL,
 description VARCHAR(500) NOT NULL,
 cover_object_key VARCHAR(255) NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'published',
 published_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v233_lls_public(public_id),
 KEY idx_v233_lls_cat_pub(category_id,state,published_at,id),
 CONSTRAINT fk_v233_lls_category FOREIGN KEY(category_id) REFERENCES local_life_categories(id),
 CONSTRAINT fk_v233_lls_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_evidence_reviews (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 task_id BIGINT UNSIGNED NOT NULL,
 submission_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 decision VARCHAR(24) NOT NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v233_task_evidence_event(task_id,submission_id,event_key),
 CONSTRAINT fk_v233_task_evidence_sub FOREIGN KEY(submission_id) REFERENCES task_submissions(id),
 CONSTRAINT fk_v233_task_evidence_task FOREIGN KEY(task_id) REFERENCES task_definitions(id),
 CONSTRAINT fk_v233_task_evidence_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_review_moderation_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 review_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 decision VARCHAR(24) NOT NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v233_review_mod_event(merchant_id,review_id,event_key),
 CONSTRAINT fk_v233_review_mod_review FOREIGN KEY(merchant_id,review_id) REFERENCES product_reviews(merchant_id,id),
 CONSTRAINT fk_v233_review_mod_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
