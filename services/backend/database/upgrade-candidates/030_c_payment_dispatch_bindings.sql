-- C-line isolated candidate; apply only after 017 and explicit migration approval.
CREATE TABLE payment_dispatch_bindings (
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 payment_intent_id BIGINT UNSIGNED NOT NULL,
 appid VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mchid VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 out_trade_no VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 requested_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id,payment_intent_id),
 UNIQUE KEY uq_c_dispatch_trade(mchid,out_trade_no),
 CONSTRAINT fk_c_dispatch_intent FOREIGN KEY(merchant_id,order_id,payment_intent_id) REFERENCES order_payment_intents(merchant_id,order_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
