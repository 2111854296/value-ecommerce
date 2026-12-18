-- Explicit additive refund gate. Isolated CI only until authorized migration.
-- WeChat channel refund_id must be globally unique per payment channel across refund requests.
CREATE TABLE refund_provider_refund_claims (
 payment_channel VARCHAR(32) NOT NULL,
 provider_refund_id VARCHAR(64) NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (payment_channel, provider_refund_id),
 UNIQUE KEY uq_refund_provider_claim_request (merchant_id, order_id, refund_request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
