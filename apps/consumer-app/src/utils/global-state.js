/**
 * B17 全站公共状态：按真实 API 响应分类，禁止把未知错误当成「功能未开放」。
 * 不伪造版本更新 / 维护倒计时；写操作不得自动重放。
 */
import { clearConsumerToken } from '../api/client.js'
import { assetUrl } from './assets.js'

export const GLOBAL_STATE_KINDS = Object.freeze({
  UNAVAILABLE: 'unavailable',
  NETWORK: 'network',
  SESSION: 'session',
  ACCESS: 'access',
  MAINTENANCE: 'maintenance',
  UPDATE: 'update',
})

const PRESETS = Object.freeze({
  unavailable: {
    kind: 'unavailable',
    navTitle: '功能暂未开放',
    title: '当前功能暂未开放',
    description: '相关服务尚未接入，请关注后续开放通知。',
    icon: 'clock',
    primaryLabel: '返回上一页',
    secondaryLabel: '返回首页',
    primaryAction: 'back',
    secondaryAction: 'home',
  },
  network: {
    kind: 'network',
    navTitle: '网络异常',
    title: '网络连接异常',
    description: '请检查网络连接，或稍后重新尝试。',
    icon: 'wifi',
    primaryLabel: '重新加载',
    secondaryLabel: '返回上一页',
    primaryAction: 'retry',
    secondaryAction: 'back',
  },
  session: {
    kind: 'session',
    navTitle: '登录失效',
    title: '登录状态已失效',
    description: '请重新登录后继续使用相关服务。',
    icon: 'lock',
    primaryLabel: '重新登录',
    secondaryLabel: '返回首页',
    primaryAction: 'login',
    secondaryAction: 'home',
  },
  access: {
    kind: 'access',
    navTitle: '无访问权限',
    title: '暂时无法访问',
    description: '当前账号没有访问此内容的权限。',
    icon: 'shield',
    primaryLabel: '返回上一页',
    secondaryLabel: '返回首页',
    primaryAction: 'back',
    secondaryAction: 'home',
  },
  maintenance: {
    kind: 'maintenance',
    navTitle: '系统维护',
    title: '服务维护中',
    description: '部分服务暂时不可用，请稍后重新查询。',
    icon: 'tool',
    primaryLabel: '重新查询',
    secondaryLabel: '返回首页',
    primaryAction: 'retry',
    secondaryAction: 'home',
  },
})

/** 登录后允许恢复的内部路由白名单（不含自动重放写请求） */
const RESTORE_ROUTE_WHITELIST = Object.freeze([
  /^\/pages\/home\//,
  /^\/pages\/mall\//,
  /^\/pages\/mine\//,
  /^\/pages\/orders\//,
  /^\/pages\/order\//,
  /^\/pages\/addresses\//,
  /^\/pages\/favorites\//,
  /^\/pages\/after-sales-records\//,
  /^\/pages\/logistics\//,
  /^\/pages\/settings\//,
  /^\/pages\/profile\//,
  /^\/pages\/message-center\//,
])

const listeners = new Set()
let writeLock = null
let pendingRestoreRoute = ''

export function globalStateIcon(name) {
  const key = String(name || 'error').replace(/[^a-z0-9_-]/gi, '') || 'error'
  return assetUrl(`static/global-state/${key}.svg`)
}

export function getGlobalStatePreset(kind) {
  return PRESETS[kind] ? { ...PRESETS[kind] } : { ...PRESETS.unavailable }
}

/**
 * 根据真实 API / 客户端错误映射公共状态。
 * 未知错误 → network（可重试查询），绝不默认为 unavailable。
 */
export function classifyApiError(err) {
  if (!err) return null
  const status = Number(err.status) || 0
  const code = String(err.code || '').toUpperCase()

  if (code === 'NETWORK_ERROR' || status === 0) {
    return getGlobalStatePreset('network')
  }
  if (
    status === 401
    || code === 'UNAUTHENTICATED'
    || code === 'HTTP_401'
    || code === 'INVALID_SESSION'
  ) {
    return getGlobalStatePreset('session')
  }
  if (status === 403 || code === 'FORBIDDEN' || code === 'ACCESS_DENIED' || code === 'HTTP_403') {
    return getGlobalStatePreset('access')
  }
  if (
    code === 'MAINTENANCE'
    || code === 'UNDER_MAINTENANCE'
    || code === 'SERVICE_MAINTENANCE'
  ) {
    return getGlobalStatePreset('maintenance')
  }
  if (
    code === 'CAPABILITY_DISABLED'
    || code === 'CATALOG_UNAVAILABLE'
    || code === 'FEATURE_DISABLED'
    || code === 'API_NOT_CONFIGURED'
  ) {
    return getGlobalStatePreset('unavailable')
  }
  // 503：仅明确维护码走维护；其余按服务暂不可用→网络可重试，不冒充「功能未开放」
  if (status === 503 || code === 'SERVICE_UNAVAILABLE' || code === 'HTTP_503') {
    return getGlobalStatePreset('network')
  }
  if (status === 404 || code === 'NOT_FOUND' || code === 'HTTP_404') {
    return {
      ...getGlobalStatePreset('access'),
      title: '记录不存在或不可访问',
      description: '请返回后重试，不展示受限资料是否存在。',
    }
  }
  // 422 / 其它业务错误不进入全局状态页，交由页面展示
  if (status === 422 || code === 'INVALID_REQUEST' || code === 'VALIDATION_ERROR' || code === 'HTTP_422') {
    return null
  }
  return getGlobalStatePreset('network')
}

export function subscribeGlobalState(fn) {
  if (typeof fn !== 'function') return () => {}
  listeners.add(fn)
  return () => listeners.delete(fn)
}

export function emitGlobalState(event) {
  const payload = event && typeof event === 'object' ? event : { type: 'unknown' }
  listeners.forEach((fn) => {
    try { fn(payload) } catch { /* host isolation */ }
  })
}

/** 登录失效：清凭据，可选记录恢复路由（白名单），不重放写操作 */
export function handleSessionExpired({ restoreRoute = '' } = {}) {
  clearConsumerToken()
  clearSensitiveClientCache()
  pendingRestoreRoute = isRestoreRouteAllowed(restoreRoute) ? String(restoreRoute) : ''
  emitGlobalState({ type: 'session', restoreRoute: pendingRestoreRoute })
}

export function takePendingRestoreRoute() {
  const route = pendingRestoreRoute
  pendingRestoreRoute = ''
  return route
}

export function isRestoreRouteAllowed(route) {
  const path = String(route || '').split('?')[0]
  if (!path.startsWith('/pages/')) return false
  return RESTORE_ROUTE_WHITELIST.some((re) => re.test(path))
}

function clearSensitiveClientCache() {
  try {
    const keys = [
      'consumer_pending_payment',
      'consumer_pending_order_write',
      'consumer_checkout_draft',
      'consumer_write_replay',
    ]
    keys.forEach((key) => {
      try { uni.removeStorageSync(key) } catch { /* */ }
      try { sessionStorage?.removeItem(key) } catch { /* */ }
    })
  } catch { /* */ }
}

/**
 * 写操作防自动重放：同一 writeKey 未结束前禁止再次提交。
 * 支付/下单/售后提交必须使用。
 */
export function beginWriteGuard(writeKey) {
  const key = String(writeKey || '').trim()
  if (!key) return false
  if (writeLock && writeLock.key === key) return false
  writeLock = { key, startedAt: Date.now() }
  return true
}

export function endWriteGuard(writeKey) {
  const key = String(writeKey || '').trim()
  if (writeLock && (!key || writeLock.key === key)) writeLock = null
}

export function isWriteInFlight(writeKey) {
  if (!writeLock) return false
  if (!writeKey) return Boolean(writeLock)
  return writeLock.key === String(writeKey)
}

export function navigateGlobalAction(action, { retry } = {}) {
  switch (action) {
    case 'retry':
      if (typeof retry === 'function') retry()
      return
    case 'login': {
      const restore = takePendingRestoreRoute()
      const q = restore
        ? `?mode=login&redirect=${encodeURIComponent(restore)}`
        : '?mode=login'
      uni.navigateTo({
        url: `/pages/account/index${q}`,
        fail: () => uni.reLaunch({ url: `/pages/account/index${q}` }),
      })
      return
    }
    case 'home':
      uni.reLaunch({ url: '/pages/home/index' })
      return
    case 'back':
    default:
      uni.navigateBack({
        fail: () => uni.reLaunch({ url: '/pages/home/index' }),
      })
  }
}

/** 打开独立状态页（复用 pages/unavailable，不新增路由） */
export function openGlobalStatePage(kind, query = {}) {
  const preset = getGlobalStatePreset(kind)
  const params = new URLSearchParams()
  params.set('kind', preset.kind)
  if (query.title) params.set('title', String(query.title).slice(0, 48))
  if (query.description) params.set('description', String(query.description).slice(0, 200))
  if (query.feature) params.set('feature', String(query.feature).slice(0, 64))
  uni.navigateTo({
    url: `/pages/unavailable/index?${params.toString()}`,
    fail: () => uni.redirectTo({ url: `/pages/unavailable/index?${params.toString()}` }),
  })
}

/**
 * 可信更新载荷校验。无正式版本接口时不得伪造；仅接受已核验字段。
 * @returns {null|{force:boolean,version:string,notes:string,channelUrl:string}}
 */
export function normalizeTrustedUpdatePayload(raw) {
  if (!raw || typeof raw !== 'object') return null
  if (raw.update_available !== true && raw.available !== true) return null
  const version = typeof raw.version === 'string' ? raw.version.trim() : ''
  const channelUrl = typeof raw.channel_url === 'string' ? raw.channel_url.trim() : ''
  if (!version) return null
  // 仅允许 https 官方渠道；空渠道时 UI 可展示但禁止伪造成功下载
  if (channelUrl && !/^https:\/\//i.test(channelUrl)) return null
  const force = raw.force === true || raw.required === true || raw.force_update === true
  const notes = typeof raw.notes === 'string'
    ? raw.notes.slice(0, 500)
    : (typeof raw.description === 'string' ? raw.description.slice(0, 500) : '')
  return { force, version, notes, channelUrl }
}
