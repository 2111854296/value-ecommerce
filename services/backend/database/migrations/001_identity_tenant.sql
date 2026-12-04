-- MySQL 5.7 initial draft; isolated CI only, no production data.
CREATE TABLE users (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(36) NOT NULL,
 status TINYINT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (id), UNIQUE KEY uq_users_public_id (public_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE roles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 code VARCHAR(64) NOT NULL,
 scope VARCHAR(16) NOT NULL,
 PRIMARY KEY (id), UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE user_roles (
 user_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (user_id, role_id),
 CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id),
 CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE merchants (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(36) NOT NULL, name VARCHAR(160) NOT NULL,
 status TINYINT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (id), UNIQUE KEY uq_merchant_public (public_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE stores (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(160) NOT NULL,
 status TINYINT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY (id), UNIQUE KEY uq_store_merchant (merchant_id,id),
 CONSTRAINT fk_store_merchant FOREIGN KEY (merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE merchant_members (
 merchant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (merchant_id,user_id,role_id),
 CONSTRAINT fk_mm_merchant FOREIGN KEY (merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_mm_user FOREIGN KEY (user_id) REFERENCES users(id),
 CONSTRAINT fk_mm_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Role scope authorization remains server-side; migration does not implement access control.
