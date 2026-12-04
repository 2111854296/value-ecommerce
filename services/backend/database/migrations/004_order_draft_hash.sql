-- Existing orders are preserved. NULL identifies legacy rows without a replay fingerprint.
ALTER TABLE orders ADD COLUMN request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER idempotency_key;
