-- Internal append-only service audit; not tamper-proof storage.
CREATE TABLE supply_audit_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL, supplier_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 operation ENUM('supplier_create','sku_map','sync_draft','supplier_disable') NOT NULL,
 event_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_sae_event(merchant_id,supplier_id,operation,event_key),
 CONSTRAINT fk_sae_supplier FOREIGN KEY(merchant_id,supplier_id) REFERENCES supply_suppliers(merchant_id,id),
 CONSTRAINT fk_sae_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
