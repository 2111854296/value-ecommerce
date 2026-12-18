<?php
declare(strict_types=1);

use think\facade\Route;

require_once dirname(__DIR__) . '/app/consumer/HealthController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerSessionPolicy.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAuthRateLimiter.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAuthService.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAuthController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAddressService.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAddressController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerOrderService.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerOrderController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerProductController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerCategoryController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerCartController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerPaymentController.php';
require_once dirname(__DIR__) . '/app/ConsumerVideoRead.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerPublishedVideoController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerFoodController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerLocalLifeController.php';

Route::get('api/app/v1/health', static function (\think\Request $request) {
    return \app\consumer\HealthController::show($request);
});
Route::post('api/app/v1/auth/register', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::register($request));
Route::post('api/app/v1/auth/login', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::login($request));
Route::get('api/app/v1/auth/me', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::me($request));
Route::post('api/app/v1/auth/logout', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::logout($request));
Route::get('api/app/v1/addresses', static fn (\think\Request $request) => \app\consumer\ConsumerAddressController::listing($request));
Route::post('api/app/v1/addresses', static fn (\think\Request $request) => \app\consumer\ConsumerAddressController::create($request));
Route::patch('api/app/v1/addresses/:id', static fn (\think\Request $request) => \app\consumer\ConsumerAddressController::update($request));
Route::delete('api/app/v1/addresses/:id', static fn (\think\Request $request) => \app\consumer\ConsumerAddressController::archive($request));
Route::post('api/app/v1/addresses/:id/default', static fn (\think\Request $request) => \app\consumer\ConsumerAddressController::makeDefault($request));
require_once dirname(__DIR__) . '/app/ConsumerCatalogRead.php';
require_once dirname(__DIR__) . '/app/CatalogImageUpload.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerCatalogController.php';
Route::get('api/app/v1/search', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'search'));
Route::get('api/app/v1/products', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'list'));
Route::get('api/app/v1/products/:id/reviews', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'reviews'))->pattern(['id'=>'[0-9]{1,20}']);
Route::get('api/app/v1/products/:id/cover', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'cover'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::get('api/app/v1/products/:id', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'detail'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::get('api/app/v1/categories', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'categories'));
Route::get('api/app/v1/merchants', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'merchants'));
Route::get('api/app/v1/merchants/:merchant_public_id', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'merchant-detail'))->pattern(['merchant_public_id'=>'[A-Za-z0-9_-]{1,36}']);
Route::get('api/app/v1/stores', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'stores'));
Route::get('api/app/v1/stores/:id', static fn (\think\Request $r) => \app\consumer\ConsumerCatalogController::handle($r,'store-detail'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::get('api/app/v1/videos', static fn (\think\Request $r) => \app\consumer\ConsumerPublishedVideoController::handle($r,'list'));
Route::get('api/app/v1/videos/:id/products', static fn (\think\Request $r) => \app\consumer\ConsumerPublishedVideoController::handle($r,'products'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::get('api/app/v1/videos/:id', static fn (\think\Request $r) => \app\consumer\ConsumerPublishedVideoController::handle($r,'detail'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::get('api/app/v1/food/categories', static fn (\think\Request $request) => json(['code' => 'CAPABILITY_DISABLED', 'message' => 'CAPABILITY_DISABLED'], 503)->header(['Cache-Control' => 'no-store']));
Route::get('api/app/v1/food/stores', static fn (\think\Request $request) => json(['code' => 'CAPABILITY_DISABLED', 'message' => 'CAPABILITY_DISABLED'], 503)->header(['Cache-Control' => 'no-store']));
Route::get('api/app/v1/food/menu/:id', static fn (\think\Request $request) => json(['code' => 'CAPABILITY_DISABLED', 'message' => 'CAPABILITY_DISABLED'], 503)->header(['Cache-Control' => 'no-store']))->pattern(['id' => '[A-Za-z0-9_-]{1,128}']);
require_once dirname(__DIR__) . '/app/LocalLifePublicRead.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerLocalLifeController.php';
Route::get('api/app/v1/local-life/categories', static fn (\think\Request $r) => \app\consumer\ConsumerLocalLifeController::categories($r));
Route::get('api/app/v1/local-life/services', static fn (\think\Request $r) => \app\consumer\ConsumerLocalLifeController::services($r));
Route::get('api/app/v1/local-life/services/:id', static fn (\think\Request $r) => \app\consumer\ConsumerLocalLifeController::serviceDetail($r))->pattern(['id' => '[A-Za-z0-9_-]{8,32}']);
require_once dirname(__DIR__) . '/app/BrowsingHistoryService.php';
require_once dirname(__DIR__) . '/app/StoreFavoriteService.php';
require_once dirname(__DIR__) . '/app/SupportTicketService.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerBrowsingHistoryController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerStoreFavoritesController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerSupportController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerNotificationPreferencesController.php';
Route::get('api/app/v1/browsing-history', static fn (\think\Request $r) => \app\consumer\ConsumerBrowsingHistoryController::listing($r));
Route::post('api/app/v1/browsing-history', static fn (\think\Request $r) => \app\consumer\ConsumerBrowsingHistoryController::record($r));
Route::post('api/app/v1/browsing-history/remove', static fn (\think\Request $r) => \app\consumer\ConsumerBrowsingHistoryController::remove($r));
Route::get('api/app/v1/store-favorites', static fn (\think\Request $r) => \app\consumer\ConsumerStoreFavoritesController::listing($r));
Route::post('api/app/v1/store-favorites/remove', static fn (\think\Request $r) => \app\consumer\ConsumerStoreFavoritesController::remove($r));
Route::post('api/app/v1/store-favorites/toggle', static fn (\think\Request $r) => \app\consumer\ConsumerStoreFavoritesController::toggle($r));
Route::get('api/app/v1/support/tickets', static fn (\think\Request $r) => \app\consumer\ConsumerSupportController::listTickets($r));
Route::post('api/app/v1/support/tickets', static fn (\think\Request $r) => \app\consumer\ConsumerSupportController::createTicket($r));
Route::get('api/app/v1/support/tickets/:id', static fn (\think\Request $r) => \app\consumer\ConsumerSupportController::ticketDetail($r))->pattern(['id' => '(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::get('api/app/v1/support/tickets/:id/posts', static fn (\think\Request $r) => \app\consumer\ConsumerSupportController::ticketPosts($r))->pattern(['id' => '(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::get('api/app/v1/account/notification-preferences', static fn (\think\Request $r) => \app\consumer\ConsumerNotificationPreferencesController::show($r));
Route::patch('api/app/v1/account/notification-preferences', static fn (\think\Request $r) => \app\consumer\ConsumerNotificationPreferencesController::update($r));
require_once dirname(__DIR__) . '/app/ConsumerCart.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerRealCartController.php';
Route::get('api/app/v1/cart', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'list'));
Route::post('api/app/v1/cart/items', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'put'));
Route::patch('api/app/v1/cart/items/:id', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'update'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::delete('api/app/v1/cart/items/:id', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'remove'))->pattern(['id'=>'[A-Za-z0-9_-]{1,128}']);
Route::post('api/app/v1/cart/stores/:store_id/select', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'select-store'))->pattern(['store_id' => '[A-Za-z0-9_-]{1,128}']);
Route::post('api/app/v1/cart/select-all', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'select-all'));
Route::delete('api/app/v1/cart/selected', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'remove-selected'));
require_once dirname(__DIR__) . '/app/consumer/ConsumerCheckoutPreview.php';
Route::post('api/app/v1/cart/checkout-preview', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'checkout-preview'));
Route::post('api/app/v1/cart/checkout-confirmation', static fn (\think\Request $r) => \app\consumer\ConsumerRealCartController::handle($r,'checkout-confirmation'));
Route::get('api/app/v1/payments/preview', static fn (\think\Request $request) => \app\consumer\ConsumerPaymentController::preview($request));
Route::get('api/app/v1/payments/result', static fn (\think\Request $request) => \app\consumer\ConsumerPaymentController::result($request));
Route::post('api/app/v1/payments/select-method', static fn (\think\Request $request) => \app\consumer\ConsumerPaymentController::selectMethod($request));
Route::post('api/app/v1/payments/attempt', static fn (\think\Request $request) => \app\consumer\ConsumerPaymentController::attempt($request));
require_once dirname(__DIR__) . '/app/ConsumerCheckoutSession.php';
require_once dirname(__DIR__) . '/app/OrderDraftService.php';
require_once dirname(__DIR__) . '/app/OrderStockService.php';
require_once dirname(__DIR__) . '/app/OrderFulfillmentService.php';
require_once dirname(__DIR__) . '/app/ConsumerOrderCheckout.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerTransactionController.php';
Route::post('api/app/v1/orders/quote', static fn (\think\Request $r) => \app\consumer\ConsumerTransactionController::handle($r,'quote'));
Route::post('api/app/v1/orders/drafts', static fn (\think\Request $r) => \app\consumer\ConsumerTransactionController::handle($r,'create'));
Route::post('api/app/v1/orders/:id/cancel', static fn (\think\Request $r) => \app\consumer\ConsumerTransactionController::handle($r,'cancel'))->pattern(['id'=>'[a-f0-9]{32}']);
Route::get('api/app/v1/orders', static fn (\think\Request $request) => \app\consumer\ConsumerOrderController::listing($request));
Route::get('api/app/v1/orders/:id', static fn (\think\Request $request) => \app\consumer\ConsumerOrderController::detail($request))
    ->pattern(['id' => '(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);

require_once dirname(__DIR__) . '/app/consumer/ConsumerOrderHistoryController.php';
Route::get('api/app/v1/orders/:id/logistics', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::shipments($request))->pattern(['id' => '(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::get('api/app/v1/orders/:id/logistics/:shipment_id/events', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::tracking($request))->pattern(['id' => '(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})', 'shipment_id' => '[0-9]{1,20}']);
Route::get('api/app/v1/orders/:id/after-sales', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::orderRefunds($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::post('api/app/v1/orders/:id/refund-requests', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::applyRefund($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::get('api/app/v1/orders/:id/shipments', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::shipments($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::get('api/app/v1/after-sales-records', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::refunds($request));
Route::get('api/app/v1/orders/:id/after-sales/:refund_id/events', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::refundEvents($request))->pattern(['id' => '(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})', 'refund_id' => '[0-9]{1,20}']);

require_once dirname(__DIR__) . '/app/consumer/ConsumerProfileController.php';
Route::get('api/app/v1/profile', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::show($r));
Route::patch('api/app/v1/profile', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::update($r));
Route::get('api/app/v1/favorites', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::favorites($r));
Route::post('api/app/v1/favorites/:product_id', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::addFavorite($r))->pattern(['product_id'=>'[0-9]{1,20}']);
Route::delete('api/app/v1/favorites/:merchant_id/:product_id', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::removeFavorite($r))->pattern(['merchant_id'=>'[0-9]{1,20}','product_id'=>'[0-9]{1,20}']);

Route::get('api/app/v1/orders/:id/reviews', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::reviewRecords($request))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::post('api/app/v1/orders/:id/reviews', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::submitReview($request))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::post('api/app/v1/orders/:id/reviews/:review_id/archive', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::archiveReview($request))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})','review_id'=>'[0-9]{1,20}']);
Route::get('api/app/v1/orders/:id/after-sales/:refund_id', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::refundDetail($request))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})','refund_id'=>'[0-9]{1,20}']);
Route::post('api/app/v1/orders/:id/after-sales/:refund_id/withdraw', static fn (\think\Request $request) => \app\consumer\ConsumerOrderHistoryController::withdrawRefund($request))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})','refund_id'=>'[0-9]{1,20}']);

Route::post('api/app/v1/account/sessions/revoke-others', static fn (\think\Request $r) => \app\consumer\ConsumerAuthService::revokeOtherSessions($r));
Route::get('api/app/v1/account/sessions', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::sessions($r));

require_once dirname(__DIR__) . '/app/AppMessagingService.php';
require_once dirname(__DIR__) . '/app/AppMessagingWrite.php';
require_once dirname(__DIR__) . '/app/ConsumerTaskRead.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerTaskController.php';
Route::get('api/app/v1/tasks', static fn (\think\Request $r) => \app\consumer\ConsumerTaskController::handle($r,'list'));
Route::get('api/app/v1/tasks/submissions', static fn (\think\Request $r) => \app\consumer\ConsumerTaskController::handle($r,'submissions'));
Route::post('api/app/v1/tasks/:id/submissions', static fn (\think\Request $r) => \app\consumer\ConsumerTaskController::submit($r))->pattern(['id'=>'[0-9]{1,20}']);
Route::get('api/app/v1/tasks/:id', static fn (\think\Request $r) => \app\consumer\ConsumerTaskController::handle($r,'detail'))->pattern(['id'=>'[0-9]{1,20}']);

require_once dirname(__DIR__) . '/app/consumer/ConsumerMessagingController.php';
Route::get('api/app/v1/messages', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'inbox'));
Route::get('api/app/v1/messages/unread-count', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'unread'));
Route::patch('api/app/v1/messages/read-all', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'read_all_notices'));
Route::get('api/app/v1/messages/:id', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'notice'))->pattern(['id'=>'[A-Za-z0-9_-]{1,36}']);
Route::patch('api/app/v1/messages/:id/read', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'read_notice'))->pattern(['id'=>'[A-Za-z0-9_-]{1,36}']);
Route::get('api/app/v1/chat/sessions', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'conversations'));
Route::get('api/app/v1/chat/sessions/:id/messages', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'history'))->pattern(['id'=>'[A-Za-z0-9_-]{1,36}']);
Route::patch('api/app/v1/chat/sessions/:id/messages/:message_id/read', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'read_message'))->pattern(['id'=>'[A-Za-z0-9_-]{1,36}','message_id'=>'[A-Za-z0-9_-]{1,36}']);
Route::post('api/app/v1/chat/sessions/:id/messages', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::send($r))->pattern(['id'=>'[A-Za-z0-9_-]{1,36}']);

Route::patch('api/app/v1/chat/sessions/:id/read-all', static fn (\think\Request $r) => \app\consumer\ConsumerMessagingController::handle($r,'read_all_chat'))->pattern(['id'=>'[A-Za-z0-9_-]{1,36}']);

require_once dirname(__DIR__) . '/app/consumer/ConsumerVoucherController.php';
Route::get('api/app/v1/vouchers/account', static fn (\think\Request $r) => \app\consumer\ConsumerVoucherController::handle($r,'account'));
Route::get('api/app/v1/vouchers/intents', static fn (\think\Request $r) => \app\consumer\ConsumerVoucherController::handle($r,'intents'));

require_once dirname(__DIR__) . '/app/VideoPlaybackService.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerVideoPlaybackController.php';
Route::get('api/app/v1/videos/:id/playback', static fn (\think\Request $r) => \app\consumer\ConsumerVideoPlaybackController::playback($r))->pattern(['id'=>'[0-9]{1,20}']);

require_once dirname(__DIR__) . '/app/consumer/ConsumerContributionController.php';
Route::get('api/app/v1/contribution/account', static fn (\think\Request $r) => \app\consumer\ConsumerContributionController::handle($r,'account'));
Route::get('api/app/v1/contribution/entries', static fn (\think\Request $r) => \app\consumer\ConsumerContributionController::handle($r,'entries'));
Route::get('api/app/v1/contribution/rules', static fn (\think\Request $r) => \app\consumer\ConsumerContributionController::handle($r,'rules'));

Route::get('api/app/v1/account/security-events', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::securityEvents($r));

Route::get('api/app/v1/orders/:id/status-events', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::orderEvents($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);

Route::get('api/app/v1/orders/:id/logistics/:shipment_id/items', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::shipmentItems($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})','shipment_id'=>'[0-9]{1,20}']);

Route::get('api/app/v1/orders/:id/after-sales/:refund_id/items', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::refundItems($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})','refund_id'=>'[0-9]{1,20}']);

Route::get('api/app/v1/merchant-onboarding/me', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::onboarding($r));

Route::get('api/app/v1/invoices/:id', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::invoiceDetail($r))->pattern(['id'=>'[0-9]{1,20}']);
Route::post('api/app/v1/invoices/:id/cancel', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::cancelInvoice($r))->pattern(['id'=>'[0-9]{1,20}']);
Route::get('api/app/v1/invoices', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::invoices($r));
Route::post('api/app/v1/orders/:id/invoice-requests', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::applyInvoice($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
Route::post('api/app/v1/orders/:id/confirm-receipt', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::confirmReceipt($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);

Route::get('api/app/v1/payment-observations', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::paymentObservations($r));

Route::get('api/app/v1/membership', static fn (\think\Request $r) => \app\consumer\ConsumerProfileController::membership($r));

Route::get('api/app/v1/orders/:id/delivery-snapshot', static fn (\think\Request $r) => \app\consumer\ConsumerOrderHistoryController::deliverySnapshot($r))->pattern(['id'=>'(?:[a-fA-F0-9]{32}|[a-fA-F0-9-]{36})']);
