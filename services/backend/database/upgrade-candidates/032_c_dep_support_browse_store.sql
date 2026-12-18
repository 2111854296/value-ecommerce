-- A-C-DEP-02/03/04 formal consumer-capable tables for C sync.
-- Names avoid 019 draft tables (support_ticket_drafts / support_ticket_messages / support_ticket_events).
-- Does not invent tax channel evidence, rewards, or settlement.

CREATE TABLE support_tickets (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 buyer_id BIGINT UNSIGNED NOT NULL,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 ticket_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 category_code VARCHAR(64) NOT NULL,
 subject VARCHAR(200) NOT NULL,
 priority_code VARCHAR(24) NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'submitted',
 accepted_at DATETIME NULL,
 closed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v232_support_ticket_public(public_id),
 UNIQUE KEY uq_v232_support_ticket_key(merchant_id,ticket_key),
 UNIQUE KEY uq_v232_support_ticket_scope(merchant_id,id),
 KEY idx_v232_support_ticket_buyer(buyer_id,id),
 CONSTRAINT fk_v232_support_ticket_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_ticket_posts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 sender_user_id BIGINT UNSIGNED NOT NULL,
 message_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 message_kind VARCHAR(24) NOT NULL,
 body_text TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v232_support_post(merchant_id,ticket_id,message_key),
 UNIQUE KEY uq_v232_support_post_scope(merchant_id,ticket_id,id),
 CONSTRAINT fk_v232_support_post_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_tickets(merchant_id,id),
 CONSTRAINT fk_v232_support_post_sender FOREIGN KEY(sender_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_ticket_transitions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 from_state VARCHAR(24) NULL,
 to_state VARCHAR(24) NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v232_support_transition(merchant_id,ticket_id,event_key),
 CONSTRAINT fk_v232_support_transition_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_tickets(merchant_id,id),
 CONSTRAINT fk_v232_support_transition_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE consumer_notification_preferences (
 user_id BIGINT UNSIGNED NOT NULL,
 channel_kind VARCHAR(24) NOT NULL,
 topic_code VARCHAR(64) NOT NULL,
 enabled_preference TINYINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,channel_kind,topic_code),
 CONSTRAINT fk_v232_notice_pref_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE browsing_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v232_browse_user_product(user_id,merchant_id,product_id),
 KEY idx_v232_browse_user_time(user_id,viewed_at,id),
 CONSTRAINT fk_v232_browse_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v232_browse_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE store_favorites (
 user_id BIGINT UNSIGNED NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,merchant_id,store_id),
 KEY idx_v232_store_fav_user_time(user_id,created_at),
 CONSTRAINT fk_v232_store_fav_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v232_store_fav_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
