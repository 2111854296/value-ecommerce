-- Physical inventory quantity remains unchanged until a separately approved fulfillment service.
ALTER TABLE inventory ADD COLUMN reserved_quantity INT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE order_stock_reservations (
 merchant_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL, sku_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL, released_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id,sku_id),
 CONSTRAINT fk_reservation_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_reservation_inventory FOREIGN KEY(merchant_id,store_id,sku_id) REFERENCES inventory(merchant_id,store_id,sku_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
