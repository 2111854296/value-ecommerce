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
import { buildAfterSalesRecords } from './src/api/after-sales-records-fixtures.js'
import { buildAfterSalesProgress } from './src/api/after-sales-progress-fixtures.js'
import {
  buildFavoritesList,
  removeFavorites,
  resetFavoritesFixtureState,
} from './src/api/favorites-fixtures.js'
import {
  buildStoreFavoritesList,
  removeStoreFavorites,
  resetStoreFavoritesFixtureState,
} from './src/api/store-favorites-fixtures.js'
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
import { buildOrderLogistics } from './src/api/logistics-fixtures.js'
import { buildProductFixtureDetail, buildProductFixtureList } from './src/api/product-fixtures.js'
import { buildProductReviews } from './src/api/review-fixtures.js'
import {
  buildVideoDetail,
  buildVideoList,
  buildVideoProducts,
  resetVideoFixtureState,
} from './src/api/video-fixtures.js'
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

            const logisticsMatch = pathOnly.match(/^\/api\/app\/v1\/orders\/([^/]+)\/logistics$/)
            if (method === 'GET' && logisticsMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildOrderLogistics(decodeURIComponent(logisticsMatch[1]), { unavailable }),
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

          if (pathOnly.startsWith('/api/app/v1/after-sales-records')) {
            if (method === 'GET' && pathOnly === '/api/app/v1/after-sales-records') {
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                const empty = ['1', 'true', 'yes'].includes(String(url.searchParams.get('empty') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildAfterSalesRecords({
                    filter: url.searchParams.get('filter') || 'all',
                    page: Number(url.searchParams.get('page') || 1),
                    pageSize: Number(url.searchParams.get('page_size') || 10),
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

            const progressMatch = pathOnly.match(/^\/api\/app\/v1\/after-sales-records\/([^/]+)\/progress$/)
            if (method === 'GET' && progressMatch) {
              try {
                const url = new URL(raw, 'http://localhost')
                const unavailable = ['1', 'true', 'yes'].includes(String(url.searchParams.get('unavailable') || '').toLowerCase())
                sendJson(res, 200, {
                  data: buildAfterSalesProgress(decodeURIComponent(progressMatch[1]), { unavailable }),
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
              const detail = buildVideoDetail(decodeURIComponent(detailMatch[1]))
              if (!detail) {
                sendJson(res, 404, { code: 'NOT_FOUND', message: 'VIDEO_NOT_FOUND' })
                return
              }
              sendJson(res, 200, { data: detail })
              return
            }
            sendJson(res, 404, { code: 'NOT_FOUND', message: 'NOT_FOUND' })
            return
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

export default defineConfig({
  base,
  build: { assetsDir: base === '/' ? 'consumer-app/assets' : 'assets' },
  plugins: [uniPlugin.default(), consumerCatalogFixturePlugin()],
})
