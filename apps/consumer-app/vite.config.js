import { defineConfig } from 'vite'
import uniPlugin from '@dcloudio/vite-plugin-uni'
import {
  buildCartFixtureSnapshot,
  deleteCartFixtureItem,
  deleteSelectedCartFixture,
  previewCartCheckout,
  resetCartFixtureState,
  selectAllCartFixture,
  selectCartFixtureStore,
  updateCartFixtureItem,
} from './src/api/cart-fixtures.js'
import { buildCategoryFixtureTree } from './src/api/category-fixtures.js'
import {
  attemptPayment,
  buildPaymentPreview,
  buildPaymentResult,
  selectPaymentMethod,
} from './src/api/payment-fixtures.js'
import {
  buildAfterSalesPreview,
  submitAfterSalesRequest,
  uploadAfterSalesEvidence,
} from './src/api/after-sales-fixtures.js'
import {
  attachWriteReviewMedia,
  buildWriteReviewPreview,
  submitWriteReview,
} from './src/api/write-review-fixtures.js'
import {
  buildStoreFavoritesList,
  removeStoreFavorites,
  resetStoreFavoritesFixtureState,
  toggleStoreFavorite,
} from './src/api/store-favorites-fixtures.js'
import { buildStoreHome } from './src/api/store-home-fixtures.js'
import { buildStoreProductsList } from './src/api/store-products-fixtures.js'
import { buildStoreCategories } from './src/api/store-categories-fixtures.js'
import { buildStoreInfo } from './src/api/store-info-fixtures.js'
import { buildFaqDetail, buildFaqList } from './src/api/faq-fixtures.js'
import {
  buildFeedbackDetail,
  buildFeedbackList,
  buildFeedbackMeta,
  submitFeedbackPreview,
} from './src/api/feedback-fixtures.js'
import {
  buildBrowsingHistoryList,
  deleteBrowsingHistory,
  resetBrowsingHistoryFixtureState,
} from './src/api/browsing-history-fixtures.js'
import {
  buildContributionEntries,
  buildContributionOverview,
  buildContributionRules,
  resetContributionFixtureState,
} from './src/api/contribution-fixtures.js'
import {
  buildVoucherDetail,
  buildVoucherList,
  buildVoucherUsageList,
  resetVoucherFixtureState,
  resetVoucherUsageFixtureState,
} from './src/api/voucher-fixtures.js'
import { buildOrderVoucherOptions } from './src/api/order-voucher-fixtures.js'
import {
  buildOrderFixtureDetail,
  buildOrderFixtureList,
  resetOrderFixtureState,
  runOrderFixtureAction,
} from './src/api/order-fixtures.js'
import { buildProductFixtureDetail, buildProductFixtureList } from './src/api/product-fixtures.js'
import { buildProductReviews } from './src/api/review-fixtures.js'
import {
  buildVideoDetail,
  buildVideoList,
  buildVideoProducts,
  resetVideoFixtureState,
} from './src/api/video-fixtures.js'
import { buildTaskDetail, buildTaskRecords } from './src/api/task-fixtures.js'
import { buildTransactionDetail, buildTransactionList } from './src/api/transaction-fixtures.js'
import { buildMerchantProgress } from './src/api/merchant-progress-fixtures.js'
import {
  buildFoodCategories,
  buildFoodMenu,
  buildFoodStoreList,
  resetFoodFixtureState,
} from './src/api/food-fixtures.js'
import {
  buildLocalLifeCategories,
  buildLocalLifeServiceList,
  resetLocalLifeFixtureState,
} from './src/api/local-life-fixtures.js'
import {
  buildAboutInfo,
  buildLegalDocument,
  buildSecurityCenter,
  buildSecurityWriteMeta,
  rejectSecurityWrite,
} from './src/api/account-security-fixtures.js'
import {
  buildFoodBrandDetail,
  buildGiftDetail,
  buildGiftRecords,
  buildLocalMerchantDetail,
  buildLocalServiceDetail,
  buildRewardWatchRecords,
} from './src/api/home-extension-fixtures.js'
import {
  buildDemoAddresses,
  buildDemoAfterSalesDetail,
  buildDemoAfterSalesEvents,
  buildDemoAfterSalesItems,
  buildDemoAfterSalesRecords,
  buildDemoAuthMe,
  buildDemoChatMessages,
  buildDemoChatSessions,
  buildDemoFavorites,
  buildDemoLogisticsEvents,
  buildDemoLogisticsItems,
  buildDemoLogisticsShipments,
  buildDemoMessageDetail,
  buildDemoMessagesList,
  buildDemoOnboardingMe,
  buildDemoOrderReviews,
  buildDemoOrderStatusEvents,
  buildDemoProfile,
  buildDemoReadAck,
  buildDemoSecurityEvents,
  buildDemoSessions,
  buildDemoUnreadCount,
} from './src/api/demo-api-preview-fixtures.js'

const configuredBase = process.env.CONSUMER_H5_BASE || '/'
const base = configuredBase.endsWith('/') ? configuredBase : `${configuredBase}/`

if (!base.startsWith('/') || base.includes('..')) {
  throw new Error('CONSUMER_H5_BASE must be a safe absolute URL path')
}

/** 未配置真实后端时用本地预览数据，保证客户演示页可访问且有内容 */
function hasRealConsumerApi() {
  return String(process.env.CONSUMER_API_ORIGIN || '').trim().length > 0
}

async function readJsonBody(req) {
  const chunks = []
  for await (const chunk of req) chunks.push(chunk)
  const raw = Buffer.concat(chunks).toString('utf8').trim()
  if (!raw) return {}
  return JSON.parse(raw)
}

function sendJson(res, status, payload) {
  res.statusCode = status
  res.setHeader('Content-Type', 'application/json; charset=utf-8')
  res.setHeader('Cache-Control', 'no-store')
  res.end(JSON.stringify(payload))
}

function consumerCatalogFixturePlugin() {
  return {
    name: 'consumer-catalog-ui-fixture',
    configureServer(server) {
      server.middlewares.use(async (req, res, next) => {
        try {
          const raw = req.url || ''
          const pathOnly = raw.split('?')[0]
          const method = req.method || 'GET'

          // 真实后端：全部 /api/app/v1 交给 proxy，禁止夹具伪造成功或漏代理
          if (hasRealConsumerApi() && pathOnly.startsWith('/api/app/v1')) {
            next()
            return
          }

          // 演示登录：无真实后端时允许任意账号进入，便于客户浏览
          if (pathOnly.startsWith('/api/app/v1/auth') && !hasRealConsumerApi()) {
            if (method === 'POST' && pathOnly === '/api/app/v1/auth/login') {
              sendJson(res, 200, {
                data: {
                  access_token: 'a'.repeat(64),
                  token_type: 'Bearer',
                  expires_in: 86400,
                  preview: true,
                  note: '本地演示会话，非正式登录。',
                },
              })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/auth/register') {
              sendJson(res, 200, {
                data: {
                  access_token: 'a'.repeat(64),
                  token_type: 'Bearer',
                  expires_in: 86400,
                  preview: true,
                  note: '本地演示注册会话，非正式账号。',
                },
              })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/auth/me') {
              sendJson(res, 200, { data: buildDemoAuthMe() })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/auth/logout') {
              sendJson(res, 200, { data: { ok: true, preview: true } })
              return
            }
          }

          if (pathOnly.startsWith('/api/app/v1/cart')) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/cart') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetCartFixtureState()
              sendJson(res, 200, { data: buildCartFixtureSnapshot() })
              return
            }

            if (method === 'POST' && pathOnly === '/api/app/v1/cart/select-all') {
              const body = await readJsonBody(req)
              sendJson(res, 200, { data: selectAllCartFixture(Boolean(body.selected)) })
              return
            }

            if (method === 'POST' && pathOnly === '/api/app/v1/cart/checkout-preview') {
              const body = await readJsonBody(req)
              sendJson(res, 200, { data: previewCartCheckout(body.item_ids) })
              return
            }

            if (method === 'POST' && pathOnly === '/api/app/v1/cart/checkout-vouchers') {
              const body = await readJsonBody(req)
              sendJson(res, 200, {
                data: buildOrderVoucherOptions({
                  itemIds: body.item_ids,
                  selectedId: body.selected_id,
                  addressId: body.address_id,
                  unavailable: Boolean(body.unavailable),
                }),
              })
              return
            }

            if (method === 'DELETE' && pathOnly === '/api/app/v1/cart/selected') {
              sendJson(res, 200, { data: deleteSelectedCartFixture() })
              return
            }

            const storeMatch = pathOnly.match(/^\/api\/app\/v1\/cart\/stores\/([^/]+)\/select$/)
            if (method === 'POST' && storeMatch) {
              const body = await readJsonBody(req)
              sendJson(res, 200, {
                data: selectCartFixtureStore(decodeURIComponent(storeMatch[1]), Boolean(body.selected)),
              })
              return
            }

            const itemMatch = pathOnly.match(/^\/api\/app\/v1\/cart\/items\/([^/]+)$/)
            if (itemMatch) {
              const id = decodeURIComponent(itemMatch[1])
              if (method === 'PATCH') {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: updateCartFixtureItem(id, body) })
                return
              }
              if (method === 'DELETE') {
                sendJson(res, 200, { data: deleteCartFixtureItem(id) })
                return
              }
            }

            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/orders')) {
            if (
              hasRealConsumerApi()
              && method === 'POST'
              && (pathOnly === '/api/app/v1/orders/quote' || pathOnly === '/api/app/v1/orders/drafts')
            ) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/orders') {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetOrderFixtureState()
              sendJson(res, 200, {
                data: buildOrderFixtureList({
                  status: url.searchParams.get('status') || 'all',
                  keyword: url.searchParams.get('keyword') || '',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }

            const confirmReceiptMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/confirm-receipt$/)
            if (method === 'POST' && confirmReceiptMatch) {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              sendJson(res, 503, { code: 'CAPABILITY_DISABLED', message: '确认收货正式接口未开放' })
              return
            }

            const actionMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/actions\/([^/]+)$/)
            if (method === 'POST' && actionMatch) {
              sendJson(res, 200, {
                data: runOrderFixtureAction(
                  decodeURIComponent(actionMatch[1]),
                  decodeURIComponent(actionMatch[2]),
                ),
              })
              return
            }

            const afterSalesMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/after-sales$/)
            if (method === 'GET' && afterSalesMatch) {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              try {
                sendJson(res, 200, {
                  data: buildAfterSalesPreview(decodeURIComponent(afterSalesMatch[1])),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const evidenceMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/after-sales\/evidence$/)
            if (method === 'POST' && evidenceMatch) {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, {
                  data: uploadAfterSalesEvidence(decodeURIComponent(evidenceMatch[1]), body),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const refundMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/refund-requests$/)
            if (method === 'POST' && refundMatch) {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, {
                  data: submitAfterSalesRequest(decodeURIComponent(refundMatch[1]), body),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const writeReviewMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/write-review$/)
            if (method === 'GET' && writeReviewMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildWriteReviewPreview(decodeURIComponent(writeReviewMatch[1]), {
                    itemIndex: Number(url.searchParams.get('item_index') || 0),
                    unavailable,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const writeReviewMediaMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/write-review\/media$/)
            if (method === 'POST' && writeReviewMediaMatch) {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, {
                  data: attachWriteReviewMedia(decodeURIComponent(writeReviewMediaMatch[1]), body),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const writeReviewSubmitMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/write-review\/submit$/)
            if (method === 'POST' && writeReviewSubmitMatch) {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, {
                  data: submitWriteReview(decodeURIComponent(writeReviewSubmitMatch[1]), body),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            // 订单详情 / 物流 / 售后子资源 / 评价 / 状态历史 / 配送快照：有真实后端则 proxy，否则本地预览
            if (
              method === 'GET'
              && (
                /^\/api\/app\/v1\/orders\/[^/]+$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/status-events$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/delivery-snapshot$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/logistics(?:\/[^/]+\/(?:events|items))?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/after-sales(?:\/[^/]+(?:\/(?:events|items))?)?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/reviews$/.test(pathOnly)
              )
            ) {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              const orderDetailMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)$/)
              if (orderDetailMatch) {
                try {
                  sendJson(res, 200, { data: buildOrderFixtureDetail(decodeURIComponent(orderDetailMatch[1])) })
                } catch (error) {
                  sendJson(res, Number(error?.status) || 404, {
                    code: error?.code || 'NOT_FOUND',
                    message: error?.message || 'NOT_FOUND',
                  })
                }
                return
              }
              if (/\/status-events$/.test(pathOnly)) {
                sendJson(res, 200, { data: buildDemoOrderStatusEvents() })
                return
              }
              if (/\/reviews$/.test(pathOnly)) {
                sendJson(res, 200, { data: buildDemoOrderReviews() })
                return
              }
              const logisticsItems = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/logistics\/([^/]+)\/items$/)
              if (logisticsItems) {
                sendJson(res, 200, { data: buildDemoLogisticsItems() })
                return
              }
              const logisticsEvents = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/logistics\/([^/]+)\/events$/)
              if (logisticsEvents) {
                sendJson(res, 200, { data: buildDemoLogisticsEvents() })
                return
              }
              const logisticsList = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/logistics$/)
              if (logisticsList) {
                sendJson(res, 200, { data: buildDemoLogisticsShipments(decodeURIComponent(logisticsList[1])) })
                return
              }
              const afterItems = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/after-sales\/([^/]+)\/items$/)
              if (afterItems) {
                sendJson(res, 200, { data: buildDemoAfterSalesItems() })
                return
              }
              const afterEvents = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/after-sales\/([^/]+)\/events$/)
              if (afterEvents) {
                sendJson(res, 200, { data: buildDemoAfterSalesEvents() })
                return
              }
              const afterDetail = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/after-sales\/([^/]+)$/)
              if (afterDetail) {
                sendJson(res, 200, {
                  data: buildDemoAfterSalesDetail(
                    decodeURIComponent(afterDetail[1]),
                    decodeURIComponent(afterDetail[2]),
                  ),
                })
                return
              }
              next()
              return
            }
          }

          // C05-1：本人资料（勿放在 orders 分支内）
          if (
            pathOnly === '/api/app/v1/profile'
            && (method === 'GET' || method === 'PATCH')
          ) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET') {
              sendJson(res, 200, { data: buildDemoProfile() })
              return
            }
            sendJson(res, 200, { data: { ...buildDemoProfile(), nickname: '演示用户' } })
            return
          }

          // C05-1 / B10-01：商品收藏
          if (
            (method === 'GET' && pathOnly === '/api/app/v1/favorites')
            || (method === 'DELETE' && /^\/api\/app\/v1\/favorites\/[^/]+\/[^/]+$/.test(pathOnly))
          ) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET') {
              const url = new URL(raw, 'http://localhost')
              sendJson(res, 200, {
                data: buildDemoFavorites({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            sendJson(res, 200, { data: { removed: true, preview: true } })
            return
          }

          // C08-1/C08-2：会话与安全事件
          if (
            method === 'GET'
            && (
              pathOnly === '/api/app/v1/account/sessions'
              || pathOnly === '/api/app/v1/account/security-events'
            )
          ) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            const url = new URL(raw, 'http://localhost')
            const page = Number(url.searchParams.get('page') || 1)
            const pageSize = Number(url.searchParams.get('page_size') || 20)
            if (pathOnly.endsWith('/sessions')) {
              sendJson(res, 200, { data: buildDemoSessions({ page, pageSize }) })
              return
            }
            sendJson(res, 200, { data: buildDemoSecurityEvents({ page, pageSize }) })
            return
          }

          // C03：收货地址
          if (
            pathOnly === '/api/app/v1/addresses'
            || /^\/api\/app\/v1\/addresses\/[^/]+(?:\/default)?$/.test(pathOnly)
          ) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/addresses') {
              const url = new URL(raw, 'http://localhost')
              sendJson(res, 200, {
                data: buildDemoAddresses({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 100),
                }),
              })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/addresses') {
              sendJson(res, 201, {
                data: {
                  record: {
                    ...buildDemoAddresses().items[0],
                    id: '9099',
                    is_default: false,
                  },
                  preview: true,
                },
              })
              return
            }
            sendJson(res, 200, {
              data: { record: buildDemoAddresses().items[0], preview: true },
            })
            return
          }

          // C07-1：消息/私信 — 有真实后端则 proxy，否则本地预览
          if (
            pathOnly === '/api/app/v1/messages'
            || pathOnly === '/api/app/v1/messages/unread-count'
            || pathOnly === '/api/app/v1/messages/read-all'
            || /^\/api\/app\/v1\/messages\/[^/]+(?:\/read)?$/.test(pathOnly)
            || pathOnly === '/api/app/v1/chat/sessions'
            || /^\/api\/app\/v1\/chat\/sessions\/[^/]+\/messages(?:\/[^/]+\/read)?$/.test(pathOnly)
            || /^\/api\/app\/v1\/chat\/sessions\/[^/]+\/read-all$/.test(pathOnly)
          ) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            const url = new URL(raw, 'http://localhost')
            if (method === 'GET' && pathOnly === '/api/app/v1/messages') {
              sendJson(res, 200, {
                data: buildDemoMessagesList({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                  unreadOnly: url.searchParams.get('unread_only') === '1',
                }),
              })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/messages/unread-count') {
              sendJson(res, 200, { data: buildDemoUnreadCount() })
              return
            }
            if (method === 'PATCH' && pathOnly === '/api/app/v1/messages/read-all') {
              sendJson(res, 200, { data: buildDemoReadAck() })
              return
            }
            const msgRead = pathOnly.match(/^\/api\/app\/v1\/messages\/([^/]+)\/read$/)
            if (method === 'PATCH' && msgRead) {
              const detail = buildDemoMessageDetail(decodeURIComponent(msgRead[1]))
              sendJson(res, 200, {
                data: {
                  ...detail,
                  read_at: detail.read_at || new Date().toISOString(),
                },
              })
              return
            }
            const msgDetail = pathOnly.match(/^\/api\/app\/v1\/messages\/([^/]+)$/)
            if (method === 'GET' && msgDetail) {
              sendJson(res, 200, { data: buildDemoMessageDetail(decodeURIComponent(msgDetail[1])) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/chat/sessions') {
              sendJson(res, 200, {
                data: buildDemoChatSessions({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            const chatMsgs = pathOnly.match(/^\/api\/app\/v1\/chat\/sessions\/([^/]+)\/messages$/)
            if (method === 'GET' && chatMsgs) {
              sendJson(res, 200, {
                data: buildDemoChatMessages(decodeURIComponent(chatMsgs[1]), {
                  before: url.searchParams.get('before') || '',
                  limit: Number(url.searchParams.get('limit') || 20),
                }),
              })
              return
            }
            if (method === 'PATCH' && /\/read(?:-all)?$/.test(pathOnly)) {
              sendJson(res, 200, { data: buildDemoReadAck() })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/chat-sessions')) {
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/browsing-history')) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/browsing-history') {
              try {
                const url = new URL(raw, 'http://localhost')
                if (url.searchParams.get('reset') === '1') resetBrowsingHistoryFixtureState()
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildBrowsingHistoryList({
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 20),
                    unavailable,
                    empty,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/browsing-history/remove') {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: deleteBrowsingHistory(body) })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/store-favorites')) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/store-favorites') {
              try {
                const url = new URL(raw, 'http://localhost')
                if (url.searchParams.get('reset') === '1') resetStoreFavoritesFixtureState()
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildStoreFavoritesList({
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 20),
                    unavailable,
                    empty,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/store-favorites/remove') {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: removeStoreFavorites(body) })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/store-favorites/toggle') {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: toggleStoreFavorite(body) })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/stores/')) {
            const productsMatch = pathOnly.match(/^\/api\/app\/v1\/stores\/([^/]+)\/products$/)
            if (method === 'GET' && productsMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const storeId = decodeURIComponent(productsMatch[1] || '')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildStoreProductsList(storeId, {
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 6),
                    keyword: url.searchParams.get('keyword') || '',
                    category: url.searchParams.get('category') || 'all',
                    categoryId: url.searchParams.get('category_id') || '',
                    sort: url.searchParams.get('sort') || 'comprehensive',
                    priceDir: url.searchParams.get('price_dir') || 'asc',
                    empty,
                    queryFailed,
                    unavailable,
                    unauthorized,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const categoriesMatch = pathOnly.match(/^\/api\/app\/v1\/stores\/([^/]+)\/categories$/)
            if (method === 'GET' && categoriesMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const storeId = decodeURIComponent(categoriesMatch[1] || '')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildStoreCategories(storeId, {
                    empty,
                    queryFailed,
                    unavailable,
                    unauthorized,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const infoMatch = pathOnly.match(/^\/api\/app\/v1\/stores\/([^/]+)\/info$/)
            if (method === 'GET' && infoMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const storeId = decodeURIComponent(infoMatch[1] || '')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                const partial = ['1', 'true', 'yes'].includes(String(url.searchParams.get('partial') || '').toLowerCase())
                const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildStoreInfo(storeId, {
                    partial,
                    queryFailed,
                    unavailable,
                    unauthorized,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }

            const storeMatch = pathOnly.match(/^\/api\/app\/v1\/stores\/([^/]+)$/)
            if (method === 'GET' && storeMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const storeId = decodeURIComponent(storeMatch[1] || '')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildStoreHome(storeId, {
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 4),
                    keyword: url.searchParams.get('keyword') || '',
                    sort: url.searchParams.get('sort') || 'comprehensive',
                    empty,
                    queryFailed,
                    unavailable,
                    unauthorized,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly === '/api/app/v1/faqs' && method === 'GET') {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            try {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildFaqList({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 6),
                  keyword: url.searchParams.get('keyword') || '',
                  category: url.searchParams.get('category') || 'all',
                  empty,
                  queryFailed,
                  unavailable,
                }),
              })
            } catch (error) {
              const status = Number(error?.status) || 500
              sendJson(res, status, {
                code: error?.code || 'SERVER_ERROR',
                message: error?.message || 'SERVER_ERROR',
              })
            }
            return
          }

          {
            const faqDetailMatch = pathOnly.match(/^\/api\/app\/v1\/faqs\/([^/]+)$/)
            if (faqDetailMatch && method === 'GET') {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                const long = ['1', 'true', 'yes'].includes(String(url.searchParams.get('long') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildFaqDetail(decodeURIComponent(faqDetailMatch[1]), {
                    unavailable,
                    queryFailed,
                    long,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
          }

          if (pathOnly === '/api/app/v1/feedback/meta' && method === 'GET') {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            try {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              sendJson(res, 200, { data: buildFeedbackMeta({ unavailable }) })
            } catch (error) {
              const status = Number(error?.status) || 500
              sendJson(res, status, {
                code: error?.code || 'SERVER_ERROR',
                message: error?.message || 'SERVER_ERROR',
              })
            }
            return
          }

          if (pathOnly === '/api/app/v1/feedback' && method === 'GET') {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            try {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildFeedbackList({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 5),
                  status: url.searchParams.get('status') || 'all',
                  empty,
                  queryFailed,
                  unavailable,
                }),
              })
            } catch (error) {
              const status = Number(error?.status) || 500
              sendJson(res, status, {
                code: error?.code || 'SERVER_ERROR',
                message: error?.message || 'SERVER_ERROR',
              })
            }
            return
          }

          if (pathOnly === '/api/app/v1/feedback' && method === 'POST') {
            if (hasRealConsumerApi()) {
              // No formal feedback write contract; never fake submit success on real API path.
              next()
              return
            }
            try {
              const body = await readJsonBody(req)
              sendJson(res, 200, { data: submitFeedbackPreview(body || {}) })
            } catch (error) {
              const status = Number(error?.status) || 500
              sendJson(res, status, {
                code: error?.code || 'SERVER_ERROR',
                message: error?.message || 'SERVER_ERROR',
              })
            }
            return
          }

          {
            const feedbackDetailMatch = pathOnly.match(/^\/api\/app\/v1\/feedback\/([^/]+)$/)
            if (feedbackDetailMatch && method === 'GET') {
              if (hasRealConsumerApi()) {
                next()
                return
              }
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildFeedbackDetail(decodeURIComponent(feedbackDetailMatch[1]), {
                    unavailable,
                    queryFailed,
                  }),
                })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
          }

          // B15 账户与安全：读可预览；写一律拒绝，禁止伪造成功
          if (pathOnly.startsWith('/api/app/v1/account/security') || pathOnly.startsWith('/api/app/v1/legal/') || pathOnly === '/api/app/v1/about') {
            const url = new URL(raw, 'http://localhost')
            const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
            const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())

            if (method === 'GET' && pathOnly === '/api/app/v1/account/security') {
              sendJson(res, 200, { data: buildSecurityCenter({ queryFailed, unavailable }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/account/security/forgot-password') {
              sendJson(res, 200, { data: buildSecurityWriteMeta('forgot-password', { unavailable, queryFailed }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/account/security/change-password') {
              sendJson(res, 200, { data: buildSecurityWriteMeta('change-password', { unavailable, queryFailed }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/account/security/change-phone') {
              sendJson(res, 200, { data: buildSecurityWriteMeta('change-phone', { unavailable, queryFailed }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/account/security/delete-account') {
              sendJson(res, 200, { data: buildSecurityWriteMeta('delete-account', { unavailable, queryFailed }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/legal/agreement') {
              sendJson(res, 200, { data: buildLegalDocument('agreement', { queryFailed, unavailable }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/legal/privacy') {
              sendJson(res, 200, { data: buildLegalDocument('privacy', { queryFailed, unavailable }) })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/about') {
              sendJson(res, 200, { data: buildAboutInfo({ queryFailed, unavailable }) })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/account/security/send-code') {
              sendJson(res, 200, { data: rejectSecurityWrite('send-code') })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/account/security/reset-password') {
              sendJson(res, 200, { data: rejectSecurityWrite('forgot-password') })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/account/security/change-password') {
              sendJson(res, 200, { data: rejectSecurityWrite('change-password') })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/account/security/change-phone') {
              sendJson(res, 200, { data: rejectSecurityWrite('change-phone') })
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/account/security/delete-account') {
              sendJson(res, 200, { data: rejectSecurityWrite('delete-account') })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          // B9-08：售后记录列表 — 有真实后端则 proxy，否则本地预览
          if (pathOnly === '/api/app/v1/after-sales-records' && method === 'GET') {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            const url = new URL(raw, 'http://localhost')
            sendJson(res, 200, {
              data: buildDemoAfterSalesRecords({
                page: Number(url.searchParams.get('page') || 1),
                pageSize: Number(url.searchParams.get('page_size') || 20),
                state: url.searchParams.get('state') || '',
              }),
            })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/payments')) {
            if (method === 'GET' && pathOnly === '/api/app/v1/payments/preview') {
              const url = new URL(raw, 'http://localhost')
              const itemIdsRaw = url.searchParams.get('item_ids')
              const itemIds = itemIdsRaw
                ? itemIdsRaw.split(',').map((id) => id.trim()).filter(Boolean)
                : null
              sendJson(res, 200, {
                data: buildPaymentPreview({
                  orderId: url.searchParams.get('order_id') || '',
                  itemIds,
                }),
              })
              return
            }

            if (method === 'GET' && pathOnly === '/api/app/v1/payments/result') {
              const url = new URL(raw, 'http://localhost')
              sendJson(res, 200, {
                data: buildPaymentResult({
                  orderId: url.searchParams.get('order_id') || '',
                  statusHint: url.searchParams.get('status') || '',
                }),
              })
              return
            }

            if (method === 'POST' && pathOnly === '/api/app/v1/payments/select-method') {
              const body = await readJsonBody(req)
              sendJson(res, 200, {
                data: selectPaymentMethod(body.order_id || '', body.method_id || ''),
              })
              return
            }

            if (method === 'POST' && pathOnly === '/api/app/v1/payments/attempt') {
              const body = await readJsonBody(req)
              sendJson(res, 200, {
                data: attemptPayment(body.order_id || '', {
                  methodId: body.method_id || '',
                  action: body.action || 'pay',
                }),
              })
              return
            }

            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/contribution')) {
            // C09-1：有真实后端则 proxy；无后端保留 UI fixture
            if (
              hasRealConsumerApi()
              && method === 'GET'
              && (
                pathOnly === '/api/app/v1/contribution/account'
                || pathOnly === '/api/app/v1/contribution/entries'
                || pathOnly === '/api/app/v1/contribution/rules'
              )
            ) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/contribution/overview') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetContributionFixtureState()
              sendJson(res, 200, { data: buildContributionOverview() })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/contribution/account') {
              sendJson(res, 200, { data: buildContributionOverview().account })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/contribution/entries') {
              const url = new URL(raw, 'http://localhost')
              sendJson(res, 200, {
                data: buildContributionEntries({
                  category: url.searchParams.get('category') || 'all',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/contribution/rules') {
              sendJson(res, 200, { data: buildContributionRules() })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/vouchers')) {
            if (method === 'GET' && pathOnly === '/api/app/v1/vouchers') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetVoucherFixtureState()
              sendJson(res, 200, {
                data: buildVoucherList({
                  status: url.searchParams.get('status') || 'available',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/vouchers/usage') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetVoucherUsageFixtureState()
              sendJson(res, 200, {
                data: buildVoucherUsageList({
                  status: url.searchParams.get('status') || 'all',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            const detailMatch = pathOnly.match(/^\/api\/app\/v1\/vouchers\/([^/]+)$/)
            if (method === 'GET' && detailMatch) {
              const detail = buildVoucherDetail(decodeURIComponent(detailMatch[1]))
              if (!detail) {
                sendJson(res, 404, { code: 'NOT_FOUND', message: 'VOUCHER_NOT_FOUND' })
                return
              }
              sendJson(res, 200, { data: detail })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/local-life')) {
            if (hasRealConsumerApi()) {
              // Formal: categories / services / services/{id}. No merchants/{id} contract — let proxy 404.
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/local-life/services') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetLocalLifeFixtureState()
              sendJson(res, 200, {
                data: buildLocalLifeServiceList({
                  category: url.searchParams.get('category') || '',
                  keyword: url.searchParams.get('q') || '',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/local-life/categories') {
              sendJson(res, 200, { data: buildLocalLifeCategories() })
              return
            }
            const merchantMatch = pathOnly.match(/^\/api\/app\/v1\/local-life\/merchants\/([^/]+)$/)
            if (method === 'GET' && merchantMatch) {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const partial = ['1', 'true', 'yes'].includes(String(url.searchParams.get('partial') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildLocalMerchantDetail(decodeURIComponent(merchantMatch[1]), { unavailable, queryFailed, partial }),
              })
              return
            }
            const serviceDetailMatch = pathOnly.match(/^\/api\/app\/v1\/local-life\/services\/([^/]+)$/)
            if (method === 'GET' && serviceDetailMatch) {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const partial = ['1', 'true', 'yes'].includes(String(url.searchParams.get('partial') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildLocalServiceDetail(decodeURIComponent(serviceDetailMatch[1]), { unavailable, queryFailed, partial }),
              })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/food')) {
            if (hasRealConsumerApi()) {
              // Formal food routes are fixed 503; do not serve success fixtures on the real path.
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/food/stores') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetFoodFixtureState()
              sendJson(res, 200, {
                data: buildFoodStoreList({
                  category: url.searchParams.get('category') || 'all',
                  keyword: url.searchParams.get('q') || '',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/food/categories') {
              sendJson(res, 200, { data: buildFoodCategories() })
              return
            }
            const brandMatch = pathOnly.match(/^\/api\/app\/v1\/food\/brands\/([^/]+)$/)
            if (method === 'GET' && brandMatch) {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const partial = ['1', 'true', 'yes'].includes(String(url.searchParams.get('partial') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildFoodBrandDetail(decodeURIComponent(brandMatch[1]), { unavailable, queryFailed, partial }),
              })
              return
            }
            const menuMatch = pathOnly.match(/^\/api\/app\/v1\/food\/menu\/([^/]+)$/)
            if (method === 'GET' && menuMatch) {
              const menu = buildFoodMenu(decodeURIComponent(menuMatch[1]))
              if (!menu) {
                sendJson(res, 404, { code: 'NOT_FOUND', message: 'STORE_NOT_FOUND' })
                return
              }
              sendJson(res, 200, { data: menu })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly === '/api/app/v1/reward-videos/records' && method === 'GET') {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            const url = new URL(raw, 'http://localhost')
            const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
            const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
            const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
            sendJson(res, 200, {
              data: buildRewardWatchRecords({
                page: Number(url.searchParams.get('page') || 1),
                pageSize: Number(url.searchParams.get('page_size') || 4),
                status: url.searchParams.get('status') || 'all',
                empty,
                queryFailed,
                unavailable,
              }),
            })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/gifts')) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/gifts/records') {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildGiftRecords({
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 4),
                  status: url.searchParams.get('status') || 'all',
                  empty,
                  queryFailed,
                  unavailable,
                }),
              })
              return
            }
            const giftDetailMatch = pathOnly.match(/^\/api\/app\/v1\/gifts\/([^/]+)$/)
            if (method === 'GET' && giftDetailMatch && giftDetailMatch[1] !== 'records') {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const partial = ['1', 'true', 'yes'].includes(String(url.searchParams.get('partial') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildGiftDetail(decodeURIComponent(giftDetailMatch[1]), { unavailable, queryFailed, partial }),
              })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/videos')) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            if (method === 'GET' && pathOnly === '/api/app/v1/videos') {
              const url = new URL(raw, 'http://localhost')
              if (url.searchParams.get('reset') === '1') resetVideoFixtureState()
              sendJson(res, 200, {
                data: buildVideoList({
                  channel: url.searchParams.get('channel') || '',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 20),
                }),
              })
              return
            }
            const productsMatch = pathOnly.match(/^\/api\/app\/v1\/videos\/([^/]+)\/products$/)
            if (method === 'GET' && productsMatch) {
              const products = buildVideoProducts(decodeURIComponent(productsMatch[1]))
              if (!products) {
                sendJson(res, 404, { code: 'NOT_FOUND', message: 'VIDEO_NOT_FOUND' })
                return
              }
              sendJson(res, 200, { data: products })
              return
            }
            const detailMatch = pathOnly.match(/^\/api\/app\/v1\/videos\/([^/]+)$/)
            if (method === 'GET' && detailMatch) {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildVideoDetail(decodeURIComponent(detailMatch[1]), { unavailable, queryFailed }),
              })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
          }

          if (pathOnly.startsWith('/api/app/v1/tasks')) {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            const taskDetailMatch = pathOnly.match(/^\/api\/app\/v1\/tasks\/([^/]+)$/)
            if (taskDetailMatch && method === 'GET' && taskDetailMatch[1] !== 'submissions') {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              const forceUnavailableAction = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable_action') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildTaskDetail(decodeURIComponent(taskDetailMatch[1]), {
                  unavailable,
                  queryFailed,
                  forceUnavailableAction,
                }),
              })
              return
            }
          }

          if (pathOnly === '/api/app/v1/task-records' && method === 'GET') {
            const url = new URL(raw, 'http://localhost')
            const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
            const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
            const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
            sendJson(res, 200, {
              data: buildTaskRecords({
                page: Number(url.searchParams.get('page') || 1),
                pageSize: Number(url.searchParams.get('page_size') || 4),
                status: url.searchParams.get('status') || 'all',
                empty,
                queryFailed,
                unavailable,
              }),
            })
            return
          }

          if (pathOnly === '/api/app/v1/transactions' && method === 'GET') {
            const url = new URL(raw, 'http://localhost')
            const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
            const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
            const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
            sendJson(res, 200, {
              data: buildTransactionList({
                page: Number(url.searchParams.get('page') || 1),
                pageSize: Number(url.searchParams.get('page_size') || 4),
                status: url.searchParams.get('status') || 'all',
                empty,
                queryFailed,
                unavailable,
              }),
            })
            return
          }

          {
            const txnDetailMatch = pathOnly.match(/^\/api\/app\/v1\/transactions\/([^/]+)$/)
            if (txnDetailMatch && method === 'GET') {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildTransactionDetail(decodeURIComponent(txnDetailMatch[1]), {
                  unavailable,
                  queryFailed,
                }),
              })
              return
            }
          }

          // C20-1：本人入驻申请列表 — 有真实后端则 proxy，否则本地预览
          if (method === 'GET' && pathOnly === '/api/app/v1/merchant-onboarding/me') {
            if (hasRealConsumerApi()) {
              next()
              return
            }
            const url = new URL(raw, 'http://localhost')
            sendJson(res, 200, {
              data: buildDemoOnboardingMe({
                page: Number(url.searchParams.get('page') || 1),
                pageSize: Number(url.searchParams.get('page_size') || 20),
              }),
            })
            return
          }

          {
            const merchantProgressMatch = pathOnly.match(/^\/api\/app\/v1\/merchant-applications\/([^/]+)\/progress$/)
            if (merchantProgressMatch && method === 'GET') {
              const url = new URL(raw, 'http://localhost')
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildMerchantProgress(decodeURIComponent(merchantProgressMatch[1]), {
                  unavailable,
                  queryFailed,
                  demo: url.searchParams.get('demo') || '',
                }),
              })
              return
            }
          }

          const isProducts = pathOnly.startsWith('/api/app/v1/products')
          const isCategories = pathOnly === '/api/app/v1/categories'
          if (hasRealConsumerApi() && method === 'GET' && isProducts) {
            next()
            return
          }
          if (method !== 'GET' || (!isProducts && !isCategories)) {
            next()
            return
          }

          const url = new URL(raw, 'http://localhost')
          res.setHeader('Content-Type', 'application/json; charset=utf-8')
          res.setHeader('Cache-Control', 'no-store')

          if (isCategories) {
            res.statusCode = 200
            res.end(JSON.stringify({ data: buildCategoryFixtureTree() }))
            return
          }

          const listMatch = pathOnly === '/api/app/v1/products'
          const reviewsMatch = pathOnly.match(/^\/api\/app\/v1\/products\/([^/]+)\/reviews$/)
          const detailMatch = pathOnly.match(/^\/api\/app\/v1\/products\/([^/]+)$/)

          if (reviewsMatch && method === 'GET') {
            try {
              const id = decodeURIComponent(reviewsMatch[1])
              const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
              sendJson(res, 200, {
                data: buildProductReviews(id, {
                  filter: url.searchParams.get('filter') || 'all',
                  page: Number(url.searchParams.get('page') || 1),
                  pageSize: Number(url.searchParams.get('page_size') || 10),
                  unavailable,
                }),
              })
            } catch (error) {
              const status = Number(error?.status) || 500
              sendJson(res, status, {
                code: error?.code || 'SERVER_ERROR',
                message: error?.message || 'SERVER_ERROR',
              })
            }
            return
          }

          if (listMatch) {
            const page = Number(url.searchParams.get('page') || 1)
            const pageSize = Number(url.searchParams.get('page_size') || 12)
            const category = url.searchParams.get('category') || ''
            const keyword = url.searchParams.get('keyword') || ''
            const sort = url.searchParams.get('sort') || ''
            const order = url.searchParams.get('order') || ''
            if (!Number.isFinite(page) || page < 1 || !Number.isFinite(pageSize) || pageSize < 1 || pageSize > 50) {
              res.statusCode = 422
              res.end(JSON.stringify({ code: 'VALIDATION_ERROR', message: 'VALIDATION_ERROR' }))
              return
            }
            res.statusCode = 200
            res.end(JSON.stringify({
              data: buildProductFixtureList({ page, pageSize, category, keyword, sort, order }),
            }))
            return
          }

          if (detailMatch) {
            const id = decodeURIComponent(detailMatch[1])
            const record = buildProductFixtureDetail(id)
            if (!record) {
              res.statusCode = 404
              res.end(JSON.stringify({ code: 'NOT_FOUND', message: 'NOT_FOUND' }))
              return
            }
            res.statusCode = 200
            res.end(JSON.stringify({
              data: {
                record,
                source: 'ui_fixture',
                preview: true,
                note: '本地 UI 预览样例，非正式可售目录。',
              },
            }))
            return
          }

          next()
        } catch (error) {
          const status = Number(error?.status) || 500
          sendJson(res, status, {
            code: error?.code || 'SERVER_ERROR',
            message: error?.message || 'SERVER_ERROR',
          })
        }
      })
    },
  }
}

const consumerApiOrigin = String(process.env.CONSUMER_API_ORIGIN || '').trim().replace(/\/+$/, '')

export default defineConfig({
  base,
  define: {
    'import.meta.env.VITE_CONSUMER_REAL_API': JSON.stringify(consumerApiOrigin ? '1' : '0'),
  },
  build: { assetsDir: base === '/' ? 'consumer-app/assets' : 'assets' },
  plugins: [uniPlugin.default(), consumerCatalogFixturePlugin()],
  server: consumerApiOrigin
    ? {
        proxy: {
          // B9 真实接口：fixture 未拦截时转发到本地/联调后端
          '/api/app/v1/orders': {
            target: consumerApiOrigin,
            changeOrigin: true,
            bypass(req) {
              const url = String(req.url || '')
              const pathOnly = url.split('?')[0]
              const real = (
                pathOnly === '/api/app/v1/orders'
                || pathOnly === '/api/app/v1/orders/quote'
                || pathOnly === '/api/app/v1/orders/drafts'
                || /^\/api\/app\/v1\/orders\/[^/]+$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/status-events$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/delivery-snapshot$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/confirm-receipt$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/cancel$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/logistics(?:\/[^/]+\/(?:events|items))?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/after-sales(?:\/[^/]+(?:\/(?:events|items|withdraw))?|\/evidence)?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/refund-requests$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/invoice-requests$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/reviews(?:\/[^/]+\/archive)?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/write-review(?:\/(?:media|submit))?$/.test(pathOnly)
              )
              return real ? undefined : req.url
            },
          },
          '/api/app/v1/invoices': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/membership': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/payment-observations': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/tasks': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/local-life': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/videos': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/food': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/support': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/account/notification-preferences': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/browsing-history': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/store-favorites': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/vouchers': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/after-sales-records': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/profile': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/favorites': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/cart': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/products': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/account/sessions': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/account/security-events': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/addresses': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/messages': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/chat': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1/contribution': {
            target: consumerApiOrigin,
            changeOrigin: true,
            bypass(req) {
              const pathOnly = String(req.url || '').split('?')[0]
              const real = (
                pathOnly === '/api/app/v1/contribution/account'
                || pathOnly === '/api/app/v1/contribution/entries'
                || pathOnly === '/api/app/v1/contribution/rules'
              )
              return real ? undefined : req.url
            },
          },
          '/api/app/v1/merchant-onboarding': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
          '/api/app/v1': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
        },
      }
    : undefined,
})
