<?php
declare(strict_types=1);

$pdo = new PDO(
    'mysql:host=' . getenv('VALUE_DB_HOST') . ';port=' . getenv('VALUE_DB_PORT') . ';dbname=' . getenv('VALUE_DB_NAME') . ';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$fixtures = [
    ['ci-auth-admin', 'admin', str_repeat('a', 64), '+1 hour'],
    ['ci-auth-merchant', 'merchant', str_repeat('b', 64), '+1 hour'],
    ['ci-auth-provider', 'provider', str_repeat('c', 64), '+1 hour'],
    ['ci-auth-expired', 'consumer', str_repeat('d', 64), '-1 hour'],
    ['ci-auth-revoked', 'consumer', str_repeat('e', 64), '+1 hour'],
    ['ci-auth-disabled', 'consumer', str_repeat('f', 64), '+1 hour'],
];
$user = $pdo->prepare('INSERT INTO users (public_id) VALUES (?)');
$credential = $pdo->prepare('INSERT INTO auth_credentials (user_id,login_name,password_hash) VALUES (?,?,?)');
$session = $pdo->prepare('INSERT INTO auth_sessions (token_hash,user_id,portal,merchant_id,expires_at,revoked_at) VALUES (?,?,?,NULL,?,?)');
foreach ($fixtures as $i => [$publicId, $portal, $token, $expiry]) {
    if ($publicId === 'ci-auth-disabled') {
        $pdo->prepare('INSERT INTO users (public_id,status) VALUES (?,0)')->execute([$publicId]);
    } else {
        $user->execute([$publicId]);
    }
    $id = (int) $pdo->lastInsertId();
    $credential->execute([$id, $publicId, password_hash('KnownPassword!42', PASSWORD_DEFAULT)]);
    $session->execute([hash('sha256', $token), $id, $portal, gmdate('Y-m-d H:i:s', strtotime($expiry)), $i === 4 ? gmdate('Y-m-d H:i:s') : null]);
}

// Isolated, synthetic order fixtures exercise buyer ownership in the C HTTP suite.
$orderUsers = $pdo->prepare('INSERT INTO users (public_id) VALUES (?)');
$orderCredentials = $pdo->prepare('INSERT INTO auth_credentials (user_id,login_name,password_hash) VALUES (?,?,?)');
foreach (['ci-order-owner', 'ci-order-other'] as $login) {
    $orderUsers->execute([$login]);
    $userId = (int) $pdo->lastInsertId();
    $orderCredentials->execute([$userId, $login, password_hash('KnownPassword!42', PASSWORD_DEFAULT)]);
}
$pdo->exec("INSERT INTO auth_sessions (token_hash,user_id,portal,merchant_id,expires_at) SELECT SHA2(REPEAT('1',64),256),id,'consumer',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO auth_sessions (token_hash,user_id,portal,merchant_id,expires_at) SELECT SHA2(REPEAT('2',64),256),id,'consumer',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR FROM users WHERE public_id='ci-order-other'");
$pdo->exec("INSERT INTO merchants (id,public_id,name) VALUES (901,'ci-order-merchant','CI Order Merchant')");
$pdo->exec("INSERT INTO stores (id,merchant_id,name) VALUES (901,901,'CI Order Store')");
$pdo->exec("INSERT INTO product_categories (id,merchant_id,name) VALUES (901,901,'CI Order Category')");
$pdo->exec("INSERT INTO products (id,merchant_id,category_id,name) VALUES (901,901,901,'CI Order Product')");
$pdo->exec("INSERT INTO product_skus (id,merchant_id,product_id,sku_code,price) VALUES (901,901,901,'CI-ORDER-SKU',12.50)");
$pdo->exec("INSERT INTO orders (id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) SELECT 901,901,901,id,'70000000-0000-4000-8000-000000000001','ci-order-owner','reserved',25.00 FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO orders (id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) SELECT 902,901,901,id,'70000000-0000-4000-8000-000000000002','ci-order-other','draft',12.50 FROM users WHERE public_id='ci-order-other'");
$pdo->exec("INSERT INTO orders (id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) SELECT 903,901,901,id,'70000000000040008000000000000003','ci-order-shipped','shipped',12.50 FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO order_items (merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price) VALUES (901,901,901,'CI Snapshot Item',2,12.50)");
$pdo->exec("INSERT INTO order_items (merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price) VALUES (901,903,901,'CI Receipt Item',1,12.50)");
echo "Seeded isolated portal-token fixtures\n";

$pdo->exec("INSERT INTO order_shipments (id,merchant_id,order_id,shipment_key,delivery_method,carrier_name,tracking_number,state,shipped_at,actor_user_id) SELECT 901,901,901,'ci-shipped','express','CI Carrier','CI-001','shipped',UTC_TIMESTAMP(),buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO order_shipments (id,merchant_id,order_id,shipment_key,delivery_method,actor_user_id) SELECT 902,901,901,'ci-draft','express',buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO order_shipments (id,merchant_id,order_id,shipment_key,delivery_method,carrier_code,tracking_number,state,shipped_at,actor_user_id) SELECT 903,901,903,'ci-receipt-ship','express','CI','CI-RCPT-1','shipped',UTC_TIMESTAMP(),buyer_id FROM orders WHERE id=903");
$pdo->exec("INSERT INTO shipment_tracking_events (id,merchant_id,order_id,shipment_id,event_key,event_kind,event_source,message,verified_at) VALUES (901,901,901,901,'ci-verified','transit','ci','CI verified event',UTC_TIMESTAMP()),(902,901,901,901,'ci-unverified','transit','ci','CI hidden event',NULL)");
$pdo->exec("INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) SELECT merchant_id,order_id,903,id,1 FROM order_items WHERE merchant_id=901 AND order_id=903");
$pdo->exec("INSERT INTO order_refund_requests (id,merchant_id,order_id,buyer_id,request_key,request_kind,requested_amount,currency_code,state,submitted_at) SELECT 901,901,901,buyer_id,'ci-refund','refund',12.50,'CNY','submitted',UTC_TIMESTAMP() FROM orders WHERE id=901");
$pdo->exec("INSERT INTO order_refund_requests (id,merchant_id,order_id,buyer_id,request_key,request_kind,requested_amount,currency_code) SELECT 902,901,901,buyer_id,'ci-refund-draft','refund',10.00,'CNY' FROM orders WHERE id=901");
$pdo->exec("INSERT INTO refund_request_events (merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,to_state) SELECT 901,901,901,buyer_id,'ci-submitted','submit','submitted' FROM orders WHERE id=901");

$pdo->exec("INSERT INTO product_favorites (user_id,merchant_id,product_id) SELECT id,901,901 FROM users WHERE public_id IN ('ci-order-owner','ci-order-other')");

$pdo->exec("INSERT INTO product_reviews (merchant_id,order_id,order_item_id,buyer_id,product_id,sku_id,product_rating,review_text,moderation_status) SELECT 901,901,i.id,o.buyer_id,901,901,5,'CI own review','pending' FROM order_items i JOIN orders o ON o.id=i.order_id AND o.merchant_id=i.merchant_id WHERE o.id=901");
$pdo->exec("UPDATE order_refund_requests SET buyer_explanation='CI buyer explanation',review_note='CI private internal note' WHERE id=901");

$pdo->exec("INSERT INTO app_notifications(id,public_id,publisher_user_id,publish_key,title,body_text) SELECT 901,'ci-notice-owner',id,'ci-notice-1','CI notice','CI private notice' FROM users WHERE public_id='ci-order-other'");
$pdo->exec("INSERT INTO app_notification_inbox(user_id,notification_id) SELECT id,901 FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO app_private_conversations(id,public_id,creator_user_id) SELECT 901,'ci-chat-owner',id FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO app_private_members(conversation_id,user_id,joined_at) SELECT 901,id,'2026-01-01 00:00:00' FROM users WHERE public_id IN ('ci-order-owner','ci-order-other')");
$pdo->exec("INSERT INTO app_private_messages(public_id,conversation_id,sender_user_id,request_key,body_text,created_at) SELECT 'ci-msg-1',901,id,'ci-msg-1','CI synthetic message','2026-01-02 00:00:00' FROM users WHERE public_id='ci-order-other'");
$pdo->exec("INSERT INTO app_private_messages(public_id,conversation_id,sender_user_id,request_key,body_text,created_at) SELECT 'ci-msg-2',901,id,'ci-msg-2','CI own message','2026-01-03 00:00:00' FROM users WHERE public_id='ci-order-owner'");

$pdo->exec("INSERT INTO app_notifications(id,public_id,publisher_user_id,publish_key,title,body_text) SELECT 902,'ci-notice-batch',id,'ci-notice-2','CI batch notice','CI synthetic batch' FROM users WHERE public_id='ci-order-other'");
$pdo->exec("INSERT INTO app_notification_inbox(user_id,notification_id) SELECT id,902 FROM users WHERE public_id='ci-order-other'");

$pdo->exec("INSERT INTO contribution_accounts(id,user_id,balance_units,revision) SELECT 901,id,90,2 FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO contribution_accounts(id,user_id,balance_units,revision) SELECT 902,id,7,1 FROM users WHERE public_id='ci-order-other'");

$pdo->exec("INSERT INTO voucher_accounts(id,user_id,merchant_id,balance_units) SELECT 901,id,NULL,0 FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO voucher_accounts(id,user_id,merchant_id,balance_units) SELECT 902,id,NULL,0 FROM users WHERE public_id='ci-order-other'");
$pdo->exec("INSERT INTO voucher_lifecycle_intents(account_id,event_key,actor_user_id,event_kind,planned_units,state) SELECT 901,'ci-voucher-draft',id,'dispatch',11,'draft' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO contribution_entries(account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units,created_at) SELECT 901,1,'ci-credit',id,100,0,100,'2026-01-01 00:00:00' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO contribution_entries(account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units,created_at) SELECT 901,2,'ci-debit',id,-10,100,90,'2026-01-02 00:00:00' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO contribution_entries(account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units,created_at) SELECT 902,1,'ci-credit',id,7,0,7,'2026-01-01 00:00:00' FROM users WHERE public_id='ci-order-other'");

$pdo->exec("INSERT INTO account_security_events(user_id,event_key,event_kind,outcome,channel,reason_code,actor_user_id,created_at) SELECT id,'ci-security-1','password_change','success','consumer','CI_INTERNAL',id,'2026-01-01 00:00:00' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO account_security_events(user_id,event_key,event_kind,outcome,channel,reason_code,actor_user_id,created_at) SELECT id,'ci-security-2','session_revoke','success',NULL,'CI_INTERNAL',id,'2026-01-02 00:00:00' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO account_security_events(user_id,event_key,event_kind,outcome,channel,created_at) SELECT id,'ci-security-1','password_change','failure','consumer','2026-01-01 00:00:00' FROM users WHERE public_id='ci-order-other'");

$pdo->exec("INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status,created_at) SELECT merchant_id,id,buyer_id,'ci-order-created',NULL,'draft','2026-01-01 00:00:00' FROM orders WHERE id=901");
$pdo->exec("INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status,created_at) SELECT merchant_id,id,buyer_id,'ci-order-reserved','draft','reserved','2026-01-02 00:00:00' FROM orders WHERE id=901");

$pdo->exec("INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) SELECT merchant_id,order_id,901,id,1 FROM order_items WHERE merchant_id=901 AND order_id=901");
$pdo->exec("INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) SELECT merchant_id,order_id,901,id,1,12.50 FROM order_items WHERE merchant_id=901 AND order_id=901");
$pdo->exec("INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) SELECT merchant_id,order_id,902,id,1 FROM order_items WHERE merchant_id=901 AND order_id=901");
$pdo->exec("INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) SELECT merchant_id,order_id,902,id,1,10.00 FROM order_items WHERE merchant_id=901 AND order_id=901");

$pdo->exec("INSERT INTO merchant_onboarding_requests(merchant_id,applicant_user_id,request_key,legal_name,merchant_kind,contact_phone,review_status,review_reason,submitted_at) SELECT 901,id,'ci-onboard-1','CI Applicant A','retail','CI private contact','submitted','CI internal note','2026-01-01 00:00:00' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO merchant_onboarding_requests(merchant_id,applicant_user_id,request_key,legal_name,review_status,submitted_at,reviewed_at) SELECT 901,id,'ci-onboard-2','CI Applicant A2','approved','2026-01-02 00:00:00','2026-01-03 00:00:00' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO merchant_onboarding_requests(merchant_id,applicant_user_id,request_key,legal_name) SELECT 901,id,'ci-onboard-draft','CI Hidden Draft' FROM users WHERE public_id='ci-order-owner'");
$pdo->exec("INSERT INTO merchant_onboarding_requests(merchant_id,applicant_user_id,request_key,legal_name,review_status,submitted_at) SELECT 901,id,'ci-onboard-other','CI Applicant B','submitted','2026-01-01 00:00:00' FROM users WHERE public_id='ci-order-other'");

// Synthetic invoice requests only; no issued documents or real customer data.
$pdo->exec("INSERT INTO order_invoice_requests (merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,private_document_key) SELECT merchant_id,id,buyer_id,'ci-invoice-own','electronic','personal','CI Own',25.00,'CNY','private-ci-only' FROM orders WHERE id=901");
$pdo->exec("INSERT INTO order_invoice_requests (merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name) SELECT merchant_id,id,buyer_id,'ci-invoice-other','electronic','personal','CI Other' FROM orders WHERE id=902");

// Isolated observations: verification markers are not settlement proof.
$pdo->exec("INSERT INTO order_payment_intents (id,merchant_id,order_id,payer_user_id,intent_key,requested_amount,currency_code,actor_user_id,verified_at) SELECT 901,merchant_id,id,buyer_id,'ci-observed-own',25.00,'CNY',buyer_id,UTC_TIMESTAMP() FROM orders WHERE id=901");
$pdo->exec("INSERT INTO order_payment_intents (id,merchant_id,order_id,payer_user_id,intent_key,requested_amount,currency_code,actor_user_id,verified_at) SELECT 902,merchant_id,id,buyer_id,'ci-observed-other',12.50,'CNY',buyer_id,UTC_TIMESTAMP() FROM orders WHERE id=902");
$pdo->exec("INSERT INTO order_payment_intents (id,merchant_id,order_id,payer_user_id,intent_key,requested_amount,currency_code,actor_user_id) SELECT 903,merchant_id,id,buyer_id,'ci-unverified-intent',25.00,'CNY',buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO payment_observation_events (merchant_id,order_id,payment_intent_id,event_key,source_kind,reported_state,reported_amount,currency_code,verified_at) VALUES (901,901,901,'ci-verified','ci','pending',25.00,'CNY',UTC_TIMESTAMP()),(901,901,901,'ci-unverified','ci','reported',25.00,'CNY',NULL),(901,902,902,'ci-foreign','ci','pending',12.50,'CNY',UTC_TIMESTAMP()),(901,901,903,'ci-unverified-parent','ci','pending',25.00,'CNY',UTC_TIMESTAMP())");

 // Synthetic recorded membership states; no real benefit or qualification grants.
$pdo->exec("INSERT INTO membership_tiers (id,tier_code,tier_name,status,actor_user_id) SELECT 901,'ci-tier','CI Tier','reviewed',buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO membership_tiers (id,tier_code,tier_name,actor_user_id) SELECT 902,'ci-draft-tier','CI Draft Tier',buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO membership_records (user_id,tier_id,record_key,source_kind,status,reviewed_at,actor_user_id) SELECT buyer_id,901,'ci-reviewed','ci','reviewed',UTC_TIMESTAMP(),buyer_id FROM orders WHERE id IN (901,902)");
$pdo->exec("INSERT INTO membership_records (user_id,tier_id,record_key,source_kind,status,actor_user_id) SELECT buyer_id,901,'ci-unreviewed','ci','reviewed',buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO membership_records (user_id,tier_id,record_key,source_kind,status,reviewed_at,actor_user_id) SELECT buyer_id,902,'ci-draft-tier','ci','reviewed',UTC_TIMESTAMP(),buyer_id FROM orders WHERE id=901");
$pdo->exec("INSERT INTO membership_records (user_id,tier_id,record_key,source_kind,reviewed_at,actor_user_id) SELECT buyer_id,901,'ci-draft-record','ci',UTC_TIMESTAMP(),buyer_id FROM orders WHERE id=901");

 // Synthetic historical delivery snapshot, deliberately distinct from current address.
$pdo->exec("INSERT INTO order_delivery_snapshots (merchant_id,order_id,recipient_name,recipient_phone,country_code,province_name,city_name,district_name,street_address,postal_code) SELECT merchant_id,id,'CI Historical Recipient','00000000000','CN','CI Province','CI City','CI District','CI Private Street','000000' FROM orders WHERE id=901");

// A service creates 32-hex IDs; retain UUID owner fixture and exercise hex other fixture.
$pdo->exec("UPDATE orders SET public_id='0123456789abcdef0123456789abcdef' WHERE id=902");

// C-DEP batch1 fixtures when upgrade-candidates 032 tables are present.
$batch1Tables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('browsing_history','store_favorites','consumer_notification_preferences','support_tickets')")->fetchColumn();
if ($batch1Tables === 4) {
    $pdo->exec("INSERT INTO browsing_history (user_id,merchant_id,product_id,viewed_at) SELECT id,901,901,'2026-01-05 12:00:00' FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO store_favorites (user_id,merchant_id,store_id) SELECT id,901,901 FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO consumer_notification_preferences (user_id,channel_kind,topic_code,enabled_preference) SELECT id,'in_app','order',1 FROM users WHERE public_id='ci-order-owner'");
}

// C-DEP batch2: local-life + video playback when 033 present. Merchant must be approved for playback visibility.
$batch2Local = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('local_life_categories','local_life_services')")->fetchColumn();
if ($batch2Local === 2) {
    $pdo->exec("INSERT INTO local_life_categories (id,category_code,label,icon_code,sort_order,visibility) VALUES (901,'ci-life','CI Life','life',1,1)");
    $pdo->exec("INSERT INTO local_life_services (public_id,category_id,merchant_id,store_id,title,description,cover_object_key,state,published_at) VALUES ('ciLocalLifeSvc901',901,901,901,'CI Local Service','CI local life projection only',NULL,'published','2026-01-01 00:00:00')");
}
$batch2Video = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('video_content','video_versions','video_review_requests','video_playback_assets')")->fetchColumn();
if ($batch2Video === 4) {
    $pdo->exec("UPDATE merchants SET status=1,review_status='approved',approved_at='2020-01-01 00:00:00',closed_at=NULL WHERE id=901");
    $pdo->exec("INSERT INTO video_content (id,merchant_id,creator_user_id,actor_user_id,content_key,creator_kind,state) SELECT 901,901,id,id,'ci-video-901','merchant','published' FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO video_versions (id,merchant_id,video_id,actor_user_id,version_key,title,content_hash,state) SELECT 901,901,901,id,'ci-video-v1','CI Published Video',REPEAT('a',64),'published' FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO video_review_requests (merchant_id,version_id,actor_user_id,request_key,state) SELECT 901,901,id,'ci-video-review','approved' FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO video_playback_assets (merchant_id,video_id,version_id,object_key,content_sha256,mime_type,duration_ms,actor_user_id) SELECT 901,901,901,'ci/videos/901.mp4',REPEAT('b',64),'video/mp4',12000,id FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO video_content (id,merchant_id,creator_user_id,actor_user_id,content_key,creator_kind,state) SELECT 902,901,id,id,'ci-video-902','merchant','published' FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO video_versions (id,merchant_id,video_id,actor_user_id,version_key,title,content_hash,state) SELECT 902,901,902,id,'ci-video-v2','CI No Asset Video',REPEAT('c',64),'published' FROM users WHERE public_id='ci-order-owner'");
    $pdo->exec("INSERT INTO video_review_requests (merchant_id,version_id,actor_user_id,request_key,state) SELECT 901,902,id,'ci-video-review-2','approved' FROM users WHERE public_id='ci-order-owner'");
}
// Issued invoice for cancel mutex (draft AND issued_at IS NULL fails).
$pdo->exec("INSERT INTO order_invoice_requests (merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state,issued_at) SELECT merchant_id,id,buyer_id,'ci-invoice-issued','electronic','personal','CI Issued',12.50,'CNY','issued',UTC_TIMESTAMP() FROM orders WHERE id=903");
