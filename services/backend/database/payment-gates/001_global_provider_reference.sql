-- Explicit additive payment gate. Isolated CI only until authorized migration.
-- Existing duplicate non-NULL channel/reference pairs intentionally fail migration.
ALTER TABLE order_payment_intents ADD UNIQUE KEY uq_payment_provider_global(payment_channel,provider_reference);
