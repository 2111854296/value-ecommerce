/**
 * 线上静态站在 PHP API 未部署时的客户端虚拟数据回落。
 * 仅在接口不可用（404/网络/非 JSON）时使用；真实 API 可用时不拦截。
 */

import {
  buildContributionEntries,
  buildContributionOverview,
  buildContributionRules,
} from './contribution-fixtures.js'
import {
  buildDemoAddresses,
  buildDemoAfterSalesDetail,
  buildDemoAfterSalesEvents,
  buildDemoAfterSalesItems,
  buildDemoAfterSalesRecords,
  buildDemoAuthMe,
  buildDemoChatMessages,
  buildDemoChatSessions,
  buildDemoDeliverySnapshot,
  buildDemoFavoriteAdd,
  buildDemoFavorites,
  buildDemoInvoices,
  buildDemoLogisticsEvents,
  buildDemoLogisticsItems,
  buildDemoLogisticsShipments,
  buildDemoMembership,
  buildDemoMessageDetail,
  buildDemoMessagesList,
  buildDemoOnboardingMe,
  buildDemoOrderReviews,
  buildDemoOrderStatusEvents,
  buildDemoPaymentObservations,
  buildDemoProfile,
  buildDemoReadAck,
  buildDemoSecurityEvents,
  buildDemoSessions,
  buildDemoTransactionResult,
  buildDemoUnreadCount,
} from './demo-api-preview-fixtures.js'
import {
  buildOrderFixtureDetail,
  buildOrderFixtureList,
  runOrderFixtureAction,
} from './order-fixtures.js'
import {
  buildVoucherDetail,
  buildVoucherList,
  buildVoucherUsageList,
} from './voucher-fixtures.js'
import { buildCartFixtureSnapshot } from './cart-fixtures.js'
import { buildAfterSalesRecords } from './after-sales-records-fixtures.js'
import { buildMerchantProgress } from './merchant-progress-fixtures.js'
import {
  buildAboutInfo,
  buildLegalDocument,
  buildSecurityCenter,
} from './account-security-fixtures.js'
import { buildFaqDetail, buildFaqList } from './faq-fixtures.js'
import {
  buildBrowsingHistoryList,
} from './browsing-history-fixtures.js'
import {
  buildStoreFavoritesList,
} from './store-favorites-fixtures.js'
import { buildTransactionDetail, buildTransactionList } from './transaction-fixtures.js'
import { buildFoodCategories, buildFoodStoreList } from './food-fixtures.js'
import { buildLocalLifeCategories, buildLocalLifeServiceList } from './local-life-fixtures.js'
import {
  buildFoodBrandDetail,
  buildGiftDetail,
  buildGiftRecords,
  buildLocalMerchantDetail,
  buildLocalServiceDetail,
  buildRewardWatchRecords,
} from './home-extension-fixtures.js'
import { buildVideoDetail, buildVideoList } from './video-fixtures.js'
import { buildTaskDetail, buildTaskRecords } from './task-fixtures.js'
import { buildProductFixtureDetail, buildProductFixtureList } from './product-fixtures.js'
import { buildProductReviews } from './review-fixtures.js'
const TOKEN_KEY = 'consumer_app_session_token'
const DEMO_TOKEN = 'a'.repeat(64)

export function ensureDemoSession() {
  try {
    let existing = ''
    if (typeof globalThis.uni?.getStorageSync === 'function') {
      existing = globalThis.uni.getStorageSync(TOKEN_KEY) || ''
    } else if (globalThis.sessionStorage) {
      existing = globalThis.sessionStorage.getItem(TOKEN_KEY) || ''
    }
    if (existing) return
    if (typeof globalThis.uni?.setStorageSync === 'function') {
      globalThis.uni.setStorageSync(TOKEN_KEY, DEMO_TOKEN)
    } else if (globalThis.sessionStorage) {
      globalThis.sessionStorage.setItem(TOKEN_KEY, DEMO_TOKEN)
    }
  } catch { /* ignore */ }
}

function parsePath(path) {
  const raw = String(path || '')
  const qIndex = raw.indexOf('?')
  const pathname = (qIndex >= 0 ? raw.slice(0, qIndex) : raw).replace(/\/+$/, '') || '/'
  const search = qIndex >= 0 ? raw.slice(qIndex + 1) : ''
  const params = {}
  if (search) {
    for (const part of search.split('&')) {
      if (!part) continue
      const [k, ...rest] = part.split('=')
      params[decodeURIComponent(k)] = decodeURIComponent(rest.join('=') || '')
    }
  }
  return { pathname, params }
}

function num(params, key, fallback) {
  const n = Number(params[key])
  return Number.isFinite(n) && n > 0 ? n : fallback
}

/**
 * @returns {any|undefined} 有匹配则返回 data 载荷；无匹配返回 undefined
 */
export function resolveDemoFallback(path, method = 'GET', body = undefined) {
  const verb = String(method || 'GET').toUpperCase()
  const { pathname, params } = parsePath(path)

  // 认证
  if (pathname === '/auth/login' && verb === 'POST') {
    ensureDemoSession()
    return {
      access_token: DEMO_TOKEN,
      token_type: 'Bearer',
      expires_in: 86400,
      preview: true,
      note: '线上演示会话（API 未部署）；非正式登录。',
    }
  }
  if (pathname === '/auth/register' && verb === 'POST') {
    ensureDemoSession()
    return {
      access_token: DEMO_TOKEN,
      token_type: 'Bearer',
      expires_in: 86400,
      preview: true,
      note: '线上演示注册会话；非正式账号。',
    }
  }
  if (pathname === '/auth/me' && verb === 'GET') {
    ensureDemoSession()
    return buildDemoAuthMe()
  }
  if (pathname === '/auth/logout' && verb === 'POST') {
    return { ok: true, preview: true }
  }
  if (pathname === '/health' && verb === 'GET') {
    return { status: 'demo', preview: true }
  }

  if (pathname === '/profile' && verb === 'GET') return buildDemoProfile()
  if (pathname === '/profile' && verb === 'PATCH') {
    return { ...buildDemoProfile(), nickname: body?.nickname || '演示用户' }
  }

  if (pathname === '/addresses' && verb === 'GET') {
    return buildDemoAddresses({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 100) })
  }
  if (pathname === '/addresses' && verb === 'POST') {
    return { record: { ...buildDemoAddresses().items[0], id: '9099', is_default: false }, preview: true }
  }
  if (/^\/addresses\/[^/]+/.test(pathname)) {
    return { record: buildDemoAddresses().items[0], preview: true }
  }

  if (pathname === '/favorites' && verb === 'GET') {
    return buildDemoFavorites({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  {
    const m = pathname.match(/^\/favorites\/([^/]+)$/)
    if (m && verb === 'POST') return buildDemoFavoriteAdd(decodeURIComponent(m[1]))
  }
  if (verb === 'DELETE' && /^\/favorites\/[^/]+\/[^/]+$/.test(pathname)) {
    return { removed: true, preview: true }
  }

  if (pathname === '/invoices' && verb === 'GET') {
    return buildDemoInvoices({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  if (pathname === '/payment-observations' && verb === 'GET') {
    return buildDemoPaymentObservations({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  if (pathname === '/membership' && verb === 'GET') {
    return buildDemoMembership({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }

  // 商品目录（A 线未开放时线上演示）
  if (pathname === '/products' && verb === 'GET') {
    return buildProductFixtureList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 12),
      category: params.category || '',
      keyword: params.keyword || params.q || '',
      sort: params.sort || '',
      order: params.order || '',
    })
  }
  {
    const m = pathname.match(/^\/products\/([^/]+)\/reviews$/)
    if (m && verb === 'GET') {
      return buildProductReviews(decodeURIComponent(m[1]), {
        page: num(params, 'page', 1),
        pageSize: num(params, 'page_size', 20),
      })
    }
  }
  {
    const m = pathname.match(/^\/products\/([^/]+)$/)
    if (m && verb === 'GET') {
      const id = decodeURIComponent(m[1])
      const record = buildProductFixtureDetail(id) || buildProductFixtureDetail('fixture-apple')
      if (!record) return undefined
      return { record, preview: true }
    }
  }

  if (pathname === '/account/sessions' && verb === 'GET') {
    return buildDemoSessions({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  if (pathname === '/account/security-events' && verb === 'GET') {
    return buildDemoSecurityEvents({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  if (pathname === '/account/security' && verb === 'GET') {
    return buildSecurityCenter({})
  }

  if (pathname === '/messages' && verb === 'GET') {
    return buildDemoMessagesList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      unreadOnly: params.unread_only === '1',
    })
  }
  if (pathname === '/messages/unread-count' && verb === 'GET') return buildDemoUnreadCount()
  if (pathname === '/messages/read-all' && verb === 'PATCH') return buildDemoReadAck()
  {
    const m = pathname.match(/^\/messages\/([^/]+)\/read$/)
    if (m && verb === 'PATCH') {
      const detail = buildDemoMessageDetail(decodeURIComponent(m[1]))
      return { ...detail, read_at: detail.read_at || new Date().toISOString() }
    }
  }
  {
    const m = pathname.match(/^\/messages\/([^/]+)$/)
    if (m && verb === 'GET') return buildDemoMessageDetail(decodeURIComponent(m[1]))
  }

  if (pathname === '/chat/sessions' && verb === 'GET') {
    return buildDemoChatSessions({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  {
    const m = pathname.match(/^\/chat\/sessions\/([^/]+)\/messages$/)
    if (m && verb === 'GET') {
      return buildDemoChatMessages(decodeURIComponent(m[1]), {
        before: params.before || '',
        limit: num(params, 'limit', 20),
      })
    }
  }
  if (verb === 'PATCH' && /\/chat\/sessions\/[^/]+\/(read-all|messages\/[^/]+\/read)$/.test(pathname)) {
    return buildDemoReadAck()
  }

  if (pathname === '/orders' && verb === 'GET') {
    return buildOrderFixtureList({
      status: params.status || 'all',
      keyword: params.keyword || '',
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }
  {
    const m = pathname.match(/^\/orders\/([^/]+)$/)
    if (m && verb === 'GET') {
      try { return buildOrderFixtureDetail(decodeURIComponent(m[1])) } catch { /* fall through */ }
    }
  }
  {
    const m = pathname.match(/^\/orders\/([^/]+)\/actions\/([^/]+)$/)
    if (m && verb === 'POST') {
      try { return runOrderFixtureAction(decodeURIComponent(m[1]), decodeURIComponent(m[2])) } catch { /* */ }
    }
  }
  if (/\/orders\/[^/]+\/status-events$/.test(pathname) && verb === 'GET') return buildDemoOrderStatusEvents()
  if (/\/orders\/[^/]+\/reviews$/.test(pathname) && verb === 'GET') return buildDemoOrderReviews()
  {
    const m = pathname.match(/^\/orders\/([^/]+)\/delivery-snapshot$/)
    if (m && verb === 'GET') return buildDemoDeliverySnapshot(decodeURIComponent(m[1]))
  }
  if (pathname === '/orders/quote' && verb === 'POST') return buildDemoTransactionResult()
  if (pathname === '/orders/drafts' && verb === 'POST') {
    return { can_pay: false, payable_amount: null, preview: true, note: '演示草稿，不可支付。' }
  }
  if (/^\/orders\/[^/]+\/cancel$/.test(pathname) && verb === 'POST') {
    return { can_pay: false, payable_amount: null, preview: true, note: '演示取消结果，不可支付。' }
  }
  {
    const m = pathname.match(/^\/orders\/([^/]+)\/logistics$/)
    if (m && verb === 'GET') return buildDemoLogisticsShipments(decodeURIComponent(m[1]))
  }
  if (/\/orders\/[^/]+\/logistics\/[^/]+\/events$/.test(pathname) && verb === 'GET') return buildDemoLogisticsEvents()
  if (/\/orders\/[^/]+\/logistics\/[^/]+\/items$/.test(pathname) && verb === 'GET') return buildDemoLogisticsItems()
  {
    const m = pathname.match(/^\/orders\/([^/]+)\/after-sales\/([^/]+)$/)
    if (m && verb === 'GET') {
      return buildDemoAfterSalesDetail(decodeURIComponent(m[1]), decodeURIComponent(m[2]))
    }
  }
  if (/\/orders\/[^/]+\/after-sales\/[^/]+\/events$/.test(pathname) && verb === 'GET') return buildDemoAfterSalesEvents()
  if (/\/orders\/[^/]+\/after-sales\/[^/]+\/items$/.test(pathname) && verb === 'GET') return buildDemoAfterSalesItems()

  if (pathname === '/after-sales-records' && verb === 'GET') {
    return buildDemoAfterSalesRecords({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      state: params.state || '',
    })
  }

  if (pathname === '/contribution/overview' && verb === 'GET') return buildContributionOverview()
  if (pathname === '/contribution/account' && verb === 'GET') {
    const overview = buildContributionOverview()
    const account = overview?.account || {}
    const balance = account.balance ?? account.balance_units ?? overview?.balance ?? 12560
    return {
      balance_units: String(balance),
      revision: '3',
      created_at: '2026-12-01T00:00:00Z',
      preview: true,
      note: account.note || overview?.note || '',
    }
  }
  if (pathname === '/contribution/entries' && verb === 'GET') {
    return buildContributionEntries({
      category: params.category || 'all',
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }
  if (pathname === '/contribution/rules' && verb === 'GET') return buildContributionRules()

  if (pathname === '/merchant-onboarding/me' && verb === 'GET') {
    return buildDemoOnboardingMe({ page: num(params, 'page', 1), pageSize: num(params, 'page_size', 20) })
  }
  {
    const m = pathname.match(/^\/merchant-applications\/([^/]+)\/progress$/)
    if (m && verb === 'GET') return buildMerchantProgress(decodeURIComponent(m[1]), {})
  }

  if (pathname === '/vouchers' && verb === 'GET') {
    return buildVoucherList({
      status: params.status || 'available',
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }
  if (pathname === '/vouchers/usage' && verb === 'GET') {
    return buildVoucherUsageList({
      status: params.status || 'all',
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }
  {
    const m = pathname.match(/^\/vouchers\/([^/]+)$/)
    if (m && verb === 'GET') {
      try { return buildVoucherDetail(decodeURIComponent(m[1])) } catch { /* */ }
    }
  }

  if (pathname === '/cart' && verb === 'GET') return buildCartFixtureSnapshot()
  if (pathname === '/faqs' && verb === 'GET') {
    return buildFaqList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      category: params.category || 'all',
      keyword: params.q || params.keyword || '',
    })
  }
  {
    const m = pathname.match(/^\/faqs\/([^/]+)$/)
    if (m && verb === 'GET') {
      try { return buildFaqDetail(decodeURIComponent(m[1]), {}) } catch { /* */ }
    }
  }

  if (pathname === '/browsing-history' && verb === 'GET') {
    return buildBrowsingHistoryList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }
  if (pathname === '/store-favorites' && verb === 'GET') {
    return buildStoreFavoritesList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }
  if (pathname === '/transactions' && verb === 'GET') {
    return buildTransactionList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      status: params.status || 'all',
    })
  }
  {
    const m = pathname.match(/^\/transactions\/([^/]+)$/)
    if (m && verb === 'GET') {
      try { return buildTransactionDetail(decodeURIComponent(m[1]), {}) } catch { /* */ }
    }
  }

  if (pathname === '/food/categories' && verb === 'GET') return buildFoodCategories()
  if (pathname === '/food/stores' && verb === 'GET') {
    return buildFoodStoreList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      category: params.category || 'all',
    })
  }
  {
    const m = pathname.match(/^\/food\/brands\/([^/]+)$/)
    if (m && verb === 'GET') return buildFoodBrandDetail(decodeURIComponent(m[1]), {})
  }

  if (pathname === '/local-life/categories' && verb === 'GET') return buildLocalLifeCategories()
  if (pathname === '/local-life/services' && verb === 'GET') {
    return buildLocalLifeServiceList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      category: params.category || 'all',
    })
  }
  {
    const m = pathname.match(/^\/local-life\/merchants\/([^/]+)$/)
    if (m && verb === 'GET') return buildLocalMerchantDetail(decodeURIComponent(m[1]), {})
  }
  {
    const m = pathname.match(/^\/local-life\/services\/([^/]+)$/)
    if (m && verb === 'GET') return buildLocalServiceDetail(decodeURIComponent(m[1]), {})
  }

  if (pathname === '/videos' && verb === 'GET') {
    return buildVideoList({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      channel: params.channel || 'all',
    })
  }
  {
    const m = pathname.match(/^\/videos\/([^/]+)$/)
    if (m && verb === 'GET') {
      try { return buildVideoDetail(decodeURIComponent(m[1]), {}) } catch { /* */ }
    }
  }

  {
    const m = pathname.match(/^\/tasks\/([^/]+)$/)
    if (m && verb === 'GET') {
      try { return buildTaskDetail(decodeURIComponent(m[1]), {}) } catch { /* */ }
    }
  }
  if (pathname === '/task-records' && verb === 'GET') {
    return buildTaskRecords({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      status: params.status || 'all',
    })
  }

  if (pathname === '/reward-videos/records' && verb === 'GET') {
    return buildRewardWatchRecords({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      status: params.status || 'all',
    })
  }
  {
    const m = pathname.match(/^\/gifts\/([^/]+)$/)
    if (m && verb === 'GET') return buildGiftDetail(decodeURIComponent(m[1]), {})
  }
  if (pathname === '/gifts/records' && verb === 'GET') {
    return buildGiftRecords({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
      status: params.status || 'all',
    })
  }

  if (pathname === '/legal/agreement' && verb === 'GET') return buildLegalDocument('agreement', {})
  if (pathname === '/legal/privacy' && verb === 'GET') return buildLegalDocument('privacy', {})
  if (pathname === '/about' && verb === 'GET') return buildAboutInfo({})

  // 旧售后 records fixture 作为兜底展示（字段更丰富，仅演示）
  if (pathname === '/after-sales-records-ui' && verb === 'GET') {
    return buildAfterSalesRecords({
      page: num(params, 'page', 1),
      pageSize: num(params, 'page_size', 20),
    })
  }

  return undefined
}

export function isApiUnavailableError(error, response, method = 'GET') {
  const verb = String(method || 'GET').toUpperCase()
  if (response) {
    const status = Number(response.statusCode) || 0
    const body = response.data
    if (status === 404 || status === 502 || status === 503) return true
    if (status === 200 && typeof body === 'string' && /^\s*</.test(body)) return true
    if (status >= 200 && status < 300 && body && typeof body === 'object' && body.data === undefined) {
      // 非契约 JSON（例如网关 HTML 被误解析）
      if (typeof body === 'object' && !('code' in body) && !('data' in body)) return true
    }
    // 线上网关对未就绪能力可能回 422；仅 GET 演示回落，避免吞掉写操作校验错误
    if (verb === 'GET' && (status === 422 || status === 501)) return true
  }
  if (!error) return false
  if (
    error.code === 'NETWORK_ERROR'
    || error.code === 'HTTP_404'
    || error.code === 'NOT_FOUND'
    || error.code === 'CAPABILITY_DISABLED'
    || error.code === 'SERVICE_UNAVAILABLE'
    || error.code === 'MAINTENANCE'
  ) return true
  if (verb === 'GET' && (error.code === 'INVALID_REQUEST' || error.code === 'VALIDATION_ERROR' || error.code === 'HTTP_422')) {
    return true
  }
  if (error.status === 404 || error.status === 502 || error.status === 503 || error.status === 0) return true
  if (verb === 'GET' && error.status === 422) return true
  return false
}
