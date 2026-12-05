-- Optional MySQL 5.7 candidate. Preserve unclassified historical image rows.
ALTER TABLE product_media ADD COLUMN image_role ENUM('gallery','detail') NULL DEFAULT NULL AFTER media_kind,
 ADD KEY ix_catalog_media_role (merchant_id,product_id,media_kind,image_role,sort_order,id);
