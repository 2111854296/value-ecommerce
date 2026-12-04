-- MySQL 5.7, draft, no real accounts or payment execution.
CREATE TABLE auth_credentials (
 user_id BIGINT UNSIGNED NOT NULL, login_name VARCHAR(100) NOT NULL,
 password_hash VARCHAR(255) NOT NULL, failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 locked_until DATETIME NULL, PRIMARY KEY(user_id), UNIQUE KEY uq_login_name(login_name),
 CONSTRAINT fk_credential_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE auth_sessions (
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL, portal VARCHAR(16) NOT NULL,
 merchant_id BIGINT UNSIGNED NULL, expires_at DATETIME NOT NULL, revoked_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(token_hash), KEY ix_session_user(user_id,expires_at),
 CONSTRAINT fk_session_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_session_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL, buyer_id BIGINT UNSIGNED NOT NULL,
 public_id CHAR(36) NOT NULL, idempotency_key VARCHAR(80) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft', total_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_order_public(public_id),
 UNIQUE KEY uq_order_tenant(merchant_id,id), UNIQUE KEY uq_order_idem(merchant_id,buyer_id,idempotency_key),
 KEY ix_order_status(merchant_id,status,created_at),
 CONSTRAINT fk_order_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_order_buyer FOREIGN KEY(buyer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE order_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, sku_id BIGINT UNSIGNED NOT NULL,
 sku_name_snapshot VARCHAR(200) NOT NULL, quantity INT UNSIGNED NOT NULL,
 unit_price DECIMAL(14,2) UNSIGNED NOT NULL,
 PRIMARY KEY(id), KEY ix_items_order(merchant_id,order_id),
 CONSTRAINT fk_item_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_item_sku FOREIGN KEY(merchant_id,sku_id) REFERENCES product_skus(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE order_status_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, actor_user_id BIGINT UNSIGNED NULL,
 event_key VARCHAR(80) NOT NULL, from_status VARCHAR(24) NULL, to_status VARCHAR(24) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(id),
 UNIQUE KEY uq_order_event(merchant_id,order_id,event_key),
 CONSTRAINT fk_event_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- State transitions, quantity > 0, total reconciliation and append-only policy require service validation.
