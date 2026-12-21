-- C isolated candidate, applied after 030; no paid-state transition.
CREATE TABLE wechat_callback_evidence (
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 payment_intent_id BIGINT UNSIGNED NOT NULL,
 event_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 provider_reference VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 amount_minor BIGINT UNSIGNED NOT NULL,
 currency_code CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mchid VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id,payment_intent_id),
 UNIQUE KEY uq_c_wx_event(mchid,event_id),
 UNIQUE KEY uq_c_wx_transaction(mchid,provider_reference),
 CONSTRAINT fk_c_wx_binding FOREIGN KEY(merchant_id,order_id,payment_intent_id) REFERENCES payment_dispatch_bindings(merchant_id,order_id,payment_intent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
