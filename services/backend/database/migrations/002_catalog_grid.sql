-- MySQL 5.7; draft, CI test database only. No financial or incentive rules.
CREATE TABLE regions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 parent_id BIGINT UNSIGNED NULL,
 code VARCHAR(32) NOT NULL, name VARCHAR(120) NOT NULL,
 level TINYINT UNSIGNED NOT NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_region_code(code),
 CONSTRAINT fk_region_parent FOREIGN KEY(parent_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE service_providers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL,
 status TINYINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(id), UNIQUE KEY uq_provider_user(user_id),
 CONSTRAINT fk_provider_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE provider_regions (
 provider_id BIGINT UNSIGNED NOT NULL, region_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(provider_id,region_id),
 CONSTRAINT fk_pr_provider FOREIGN KEY(provider_id) REFERENCES service_providers(id),
 CONSTRAINT fk_pr_region FOREIGN KEY(region_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE teams (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, provider_id BIGINT UNSIGNED NOT NULL,
 parent_id BIGINT UNSIGNED NULL, name VARCHAR(120) NOT NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_team_provider(provider_id,id),
 CONSTRAINT fk_team_provider FOREIGN KEY(provider_id) REFERENCES service_providers(id),
 CONSTRAINT fk_team_parent FOREIGN KEY(provider_id,parent_id) REFERENCES teams(provider_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE team_members (
 provider_id BIGINT UNSIGNED NOT NULL, team_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(provider_id,team_id,user_id),
 CONSTRAINT fk_tm_team FOREIGN KEY(provider_id,team_id) REFERENCES teams(provider_id,id),
 CONSTRAINT fk_tm_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE product_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 parent_id BIGINT UNSIGNED NULL, name VARCHAR(120) NOT NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_category_merchant(merchant_id,id),
 CONSTRAINT fk_category_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_category_parent FOREIGN KEY(merchant_id,parent_id) REFERENCES product_categories(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE products (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL, name VARCHAR(200) NOT NULL, status TINYINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(id), UNIQUE KEY uq_product_merchant(merchant_id,id),
 CONSTRAINT fk_product_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_product_category FOREIGN KEY(merchant_id,category_id) REFERENCES product_categories(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE product_skus (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL, sku_code VARCHAR(64) NOT NULL, price DECIMAL(14,2) UNSIGNED NOT NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_sku_merchant(merchant_id,id), UNIQUE KEY uq_sku_code(merchant_id,sku_code),
 CONSTRAINT fk_sku_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE inventory (
 merchant_id BIGINT UNSIGNED NOT NULL, store_id BIGINT UNSIGNED NOT NULL, sku_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(merchant_id,store_id,sku_id),
 CONSTRAINT fk_inventory_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_inventory_sku FOREIGN KEY(merchant_id,sku_id) REFERENCES product_skus(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
