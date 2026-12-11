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
  buildFavoritesList,
  removeFavorites,
  resetFavoritesFixtureState,
} from './src/api/favorites-fixtures.js'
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
  buildMessageCenterList,
  markAllMessagesRead,
  resetMessageCenterFixtureState,
} from './src/api/message-center-fixtures.js'
import {
  buildNotificationDetail,
  markNotificationRead,
  resetNotificationDetailFixtureState,
} from './src/api/notification-detail-fixtures.js'
import {
  buildChatSessionsList,
  resetChatSessionsFixtureState,
} from './src/api/chat-sessions-fixtures.js'
import {
  buildChatMessages,
  resetChatDetailFixtureState,
  sendChatMessage,
} from './src/api/chat-detail-fixtures.js'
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

const configuredBase = process.env.CONSUMER_H5_BASE || '/'
const base = configuredBase.endsWith('/') ? configuredBase : `${configuredBase}/`

if (!base.startsWith('/') || base.includes('..')) {
  throw new Error('CONSUMER_H5_BASE must be a safe absolute URL path')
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

          if (pathOnly.startsWith('/api/app/v1/cart')) {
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
            if (method === 'GET' && pathOnly === '/api/app/v1/orders') {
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

            // B9-05 / B9-09：物流与售后进度走真实后端（next → proxy），不使用 Vite 模拟数据
            if (
              method === 'GET'
              && (
                /^\/api\/app\/v1\/orders\/[^/]+\/logistics(?:\/[^/]+\/events)?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/after-sales\/[^/]+\/events$/.test(pathOnly)
              )
            ) {
              next()
              return
            }

            const detailMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)$/)
            if (method === 'GET' && detailMatch) {
              try {
                sendJson(res, 200, {
                  data: buildOrderFixtureDetail(decodeURIComponent(detailMatch[1])),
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

            next()
            return
          }

          if (pathOnly.startsWith('/api/app/v1/chat-sessions')) {
            if (method === 'GET' && pathOnly === '/api/app/v1/chat-sessions') {
              try {
                const url = new URL(raw, 'http://localhost')
                if (url.searchParams.get('reset') === '1') {
                  resetChatSessionsFixtureState()
                  resetChatDetailFixtureState()
                }
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                const unreadOnly = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unread_only') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildChatSessionsList({
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 20),
                    unreadOnly,
                    unavailable,
                    queryFailed,
                    empty,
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

            const messagesMatch = pathOnly.match(/^\/api\/app\/v1\/chat-sessions\/([^/]+)\/messages$/)
            if (messagesMatch) {
              const sessionId = decodeURIComponent(messagesMatch[1] || '')
              try {
                if (method === 'GET') {
                  const url = new URL(raw, 'http://localhost')
                  if (url.searchParams.get('reset') === '1') {
                    resetChatDetailFixtureState()
                  }
                  const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                  const queryFailed = ['1', 'true', 'yes'].includes(String(url.searchParams.get('query_failed') || '').toLowerCase())
                  const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                  const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                  const foreign = ['1', 'true', 'yes'].includes(String(url.searchParams.get('foreign') || '').toLowerCase())
                  const failedDemo = ['1', 'true', 'yes'].includes(String(url.searchParams.get('failed_demo') || '').toLowerCase())
                  sendJson(res, 200, {
                    data: buildChatMessages(sessionId, {
                      before: url.searchParams.get('before') || '',
                      pageSize: Number(url.searchParams.get('page_size') || 10),
                      empty,
                      queryFailed,
                      unauthorized,
                      unavailable,
                      foreign,
                      failedDemo,
                    }),
                  })
                  return
                }

                if (method === 'POST') {
                  const body = await readJsonBody(req)
                  const forceFail = ['1', 'true', 'yes'].includes(String(body?.force_fail || '').toLowerCase())
                  const data = sendChatMessage(sessionId, {
                    content: body?.content,
                    clientMsgId: body?.client_msg_id,
                    forceFail,
                    unauthorized: ['1', 'true', 'yes'].includes(String(body?.unauthorized || '').toLowerCase()),
                    unavailable: ['1', 'true', 'yes'].includes(String(body?.unavailable || '').toLowerCase()),
                    foreign: ['1', 'true', 'yes'].includes(String(body?.foreign || '').toLowerCase()),
                  })
                  sendJson(res, 200, { data })
                  return
                }
              } catch (error) {
                const status = Number(error?.status) || 500
                if (error?.payload) {
                  sendJson(res, status, {
                    code: error?.code || 'SEND_FAILED',
                    message: error?.message || 'SEND_FAILED',
                    data: error.payload,
                  })
                  return
                }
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

          if (pathOnly.startsWith('/api/app/v1/messages')) {
            if (method === 'GET' && pathOnly === '/api/app/v1/messages') {
              try {
                const url = new URL(raw, 'http://localhost')
                if (url.searchParams.get('reset') === '1') {
                  resetMessageCenterFixtureState()
                  resetNotificationDetailFixtureState()
                }
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                const unreadOnly = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unread_only') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildMessageCenterList({
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 20),
                    unreadOnly,
                    type: url.searchParams.get('type') || '',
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
            const detailMatch = pathOnly.match(/^\/api\/app\/v1\/messages\/([^/]+)$/)
            if (method === 'GET' && detailMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const unauthorized = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unauthorized') || '').toLowerCase())
                const notFound = ['1', 'true', 'yes'].includes(String(url.searchParams.get('not_found') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildNotificationDetail({
                    id: decodeURIComponent(detailMatch[1]),
                    unavailable,
                    unauthorized,
                    notFound,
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
            if (method === 'POST' && pathOnly === '/api/app/v1/messages/mark-read') {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: markNotificationRead(body) })
              } catch (error) {
                const status = Number(error?.status) || 500
                sendJson(res, status, {
                  code: error?.code || 'SERVER_ERROR',
                  message: error?.message || 'SERVER_ERROR',
                })
              }
              return
            }
            if (method === 'POST' && pathOnly === '/api/app/v1/messages/mark-all-read') {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: markAllMessagesRead(body) })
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

          if (pathOnly.startsWith('/api/app/v1/browsing-history')) {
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

          if (pathOnly.startsWith('/api/app/v1/favorites')) {
            if (method === 'GET' && pathOnly === '/api/app/v1/favorites') {
              try {
                const url = new URL(raw, 'http://localhost')
                if (url.searchParams.get('reset') === '1') resetFavoritesFixtureState()
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildFavoritesList({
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
            if (method === 'POST' && pathOnly === '/api/app/v1/favorites/remove') {
              try {
                const body = await readJsonBody(req)
                sendJson(res, 200, { data: removeFavorites(body) })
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

          // B9-08：售后记录列表走真实后端（next → proxy），禁用旧 progress fixture
          if (pathOnly === '/api/app/v1/after-sales-records' && method === 'GET') {
            next()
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

          {
            const taskDetailMatch = pathOnly.match(/^\/api\/app\/v1\/tasks\/([^/]+)$/)
            if (taskDetailMatch && method === 'GET') {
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
                /^\/api\/app\/v1\/orders\/[^/]+\/logistics(?:\/[^/]+\/events)?$/.test(pathOnly)
                || /^\/api\/app\/v1\/orders\/[^/]+\/after-sales\/[^/]+\/events$/.test(pathOnly)
              )
              return real ? undefined : req.url
            },
          },
          '/api/app/v1/after-sales-records': {
            target: consumerApiOrigin,
            changeOrigin: true,
          },
        },
      }
    : undefined,
})
