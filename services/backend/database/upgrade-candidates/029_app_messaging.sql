-- A-MSG-01: additive in-app messaging model, isolated candidate only.
-- No external delivery, no automatic grant of send/read permissions.
CREATE TABLE app_notifications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 publisher_user_id BIGINT UNSIGNED NOT NULL,
 publish_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 title VARCHAR(200) NOT NULL,
 body_text TEXT NOT NULL,
 published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_app_notice_public(public_id),
 UNIQUE KEY uq_app_notice_publish(publisher_user_id,publish_key),
 CONSTRAINT fk_app_notice_publisher FOREIGN KEY(publisher_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_notification_inbox (
 user_id BIGINT UNSIGNED NOT NULL,
 notification_id BIGINT UNSIGNED NOT NULL,
 received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 read_at DATETIME NULL,
 PRIMARY KEY(user_id,notification_id),
 KEY ix_app_inbox_unread(user_id,read_at,notification_id),
 KEY ix_app_inbox_page(user_id,received_at,notification_id),
 CONSTRAINT fk_app_inbox_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_app_inbox_notice FOREIGN KEY(notification_id) REFERENCES app_notifications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_private_conversations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 creator_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_app_conversation_public(public_id),
 CONSTRAINT fk_app_conversation_creator FOREIGN KEY(creator_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_private_members (
 conversation_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(conversation_id,user_id),
 KEY ix_app_member_user(user_id,conversation_id),
 CONSTRAINT fk_app_member_conversation FOREIGN KEY(conversation_id) REFERENCES app_private_conversations(id),
 CONSTRAINT fk_app_member_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_private_messages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 conversation_id BIGINT UNSIGNED NOT NULL,
 sender_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 body_text TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_app_message_public(public_id),
 UNIQUE KEY uq_app_message_scope(conversation_id,id),
 UNIQUE KEY uq_app_message_request(conversation_id,sender_user_id,request_key),
 CONSTRAINT fk_app_message_member FOREIGN KEY(conversation_id,sender_user_id) REFERENCES app_private_members(conversation_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_private_message_receipts (
 conversation_id BIGINT UNSIGNED NOT NULL,
 message_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(conversation_id,user_id,message_id),
 CONSTRAINT fk_app_receipt_member FOREIGN KEY(conversation_id,user_id) REFERENCES app_private_members(conversation_id,user_id),
 CONSTRAINT fk_app_receipt_message FOREIGN KEY(conversation_id,message_id) REFERENCES app_private_messages(conversation_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
