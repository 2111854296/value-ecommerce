<?php
declare(strict_types=1);
// Isolated CI fixtures for merchant onboarding list/detail/review. V2 tables only.
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci') {
    exit(1);
}
$db = new PDO(
    'mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$has = (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='merchant_onboarding_requests'")->fetchColumn();
$audit = (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='platform_audit_event_records'")->fetchColumn();
if ($has !== 1 || $audit !== 1) {
    fwrite(STDERR, "onboarding tables unavailable; skip fixtures\n");
    exit(0);
}
if ((int)$db->query("SELECT COUNT(*) FROM merchant_onboarding_requests WHERE request_key IN ('ci-onboard-read-a','ci-onboard-read-b','ci-onboard-review-a','ci-onboard-draft-a')")->fetchColumn() > 0) {
    echo "onboarding fixtures already present\n";
    exit(0);
}

$ins = $db->prepare("INSERT INTO merchant_onboarding_requests(merchant_id,applicant_user_id,request_key,legal_name,merchant_kind,contact_name,contact_phone,business_address,review_status,submitted_at) VALUES (?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())");
$ins->execute([101, 102, 'ci-onboard-read-a', 'CI Legal A', 'retail', 'Alice', '13800138001', 'Addr A', 'submitted']);
$a = (string)$db->lastInsertId();
$db->prepare("INSERT INTO merchant_onboarding_documents(merchant_id,request_id,document_kind,private_object_key,content_sha256,review_status) VALUES (?,?,?,?,?,?)")->execute([101, $a, 'license', 'ci/onboard/a-license', str_repeat('a', 64), 'pending']);

$ins->execute([102, 103, 'ci-onboard-read-b', 'CI Legal B', 'brand', 'Bob', '13900139002', 'Addr B', 'approved']);
$b = (string)$db->lastInsertId();
$db->prepare("UPDATE merchant_onboarding_requests SET reviewer_user_id=101,reviewed_at=UTC_TIMESTAMP(),review_reason='prior_ok' WHERE id=?")->execute([$b]);
$db->prepare("INSERT INTO merchant_onboarding_documents(merchant_id,request_id,document_kind,private_object_key,review_status) VALUES (?,?,?,?,?)")->execute([102, $b, 'license', 'ci/onboard/b-license', 'pending']);

$ins->execute([101, 102, 'ci-onboard-review-a', 'CI Legal Review', 'retail', 'Carol', '13700137003', 'Addr Review', 'submitted']);
$review = (string)$db->lastInsertId();
$db->prepare("INSERT INTO merchant_onboarding_documents(merchant_id,request_id,document_kind,private_object_key,review_status) VALUES (?,?,?,?,?)")->execute([101, $review, 'id_card', 'ci/onboard/review-id', 'pending']);

$draft = $db->prepare("INSERT INTO merchant_onboarding_requests(merchant_id,applicant_user_id,request_key,legal_name,merchant_kind,review_status) VALUES (?,?,?,?,?,'draft')");
$draft->execute([101, 102, 'ci-onboard-draft-a', 'CI Legal Draft', 'retail']);
$draftId = (string)$db->lastInsertId();

echo "onboarding fixtures seeded: read=$a,$b review=$review draft=$draftId\n";
