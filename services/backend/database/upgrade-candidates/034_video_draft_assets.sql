-- Private uploaded media ownership before publication.
-- Candidate only; no production migration or reward side effects.
CREATE TABLE video_draft_assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    merchant_id BIGINT UNSIGNED NOT NULL,
    version_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    object_key VARCHAR(255)
        CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    content_sha256 CHAR(64)
        CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime_type VARCHAR(64)
        CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_video_draft_asset_version
        (merchant_id, version_id),
    KEY idx_video_draft_asset_hash
        (merchant_id, content_sha256),
    CONSTRAINT fk_video_draft_asset_version
        FOREIGN KEY (merchant_id, version_id)
        REFERENCES video_versions (merchant_id, id),
    CONSTRAINT fk_video_draft_asset_actor
        FOREIGN KEY (actor_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
