-- Optional isolated review intake, not approval or publication.
-- Every intake binds an immutable merchant draft revision.
CREATE TABLE merchant_catalog_review_candidates (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 draft_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_mcatalog_review_revision(merchant_id,draft_id,revision),
 UNIQUE KEY uq_mcatalog_review_request(actor_user_id,request_key),
 CONSTRAINT fk_mcatalog_review_revision FOREIGN KEY(merchant_id,draft_id,revision) REFERENCES merchant_catalog_draft_revisions(merchant_id,draft_id,revision),
 CONSTRAINT fk_mcatalog_review_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
