-- Explicit additive refund gate. Isolated CI only until authorized migration.
-- Merchant out_refund_no must be globally unique per payment channel across refund requests.
CREATE TABLE refund_out_refund_claims (
 payment_channel VARCHAR(32) NOT NULL,
 out_refund_no VARCHAR(64) NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (payment_channel, out_refund_no),
 UNIQUE KEY uq_refund_out_claim_request (merchant_id, order_id, refund_request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
