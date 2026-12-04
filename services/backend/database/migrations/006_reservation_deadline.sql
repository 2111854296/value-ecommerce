-- NULL means no approved expiry deadline; legacy reservations will not expire.
ALTER TABLE orders ADD COLUMN reservation_expires_at DATETIME NULL,
 ADD KEY ix_order_expiry(merchant_id,status,reservation_expires_at);
