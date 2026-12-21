import {
  ensureDemoSession,
  isApiUnavailableError,
  resolveDemoFallback,
} from './demo-client-fallback.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'

const TOKEN_KEY = 'consumer_app_session_token'
const APP_ENV = import.meta.env || {}
const API_BASE = String(APP_ENV.VITE_CONSUMER_API_BASE_URL || '/api/app/v1').trim().replace(/\/+$/, '')

const MESSAGES = {
  API_NOT_CONFIGURED: '消费者 API 地址尚未配置。',
  NETWORK_ERROR: '无法连接消费者服务，请检查网络后重试。',
  CAPABILITY_DISABLED: '服务暂不可用。',
  SERVICE_UNAVAILABLE: '服务暂不可用，请稍后重试。',
  MAINTENANCE: '服务维护中。',
  INVALID_CREDENTIALS: '账号或密码不正确。',
  INVALID_REQUEST: '请求参数不正确。',
  VALIDATION_ERROR: '请求参数不正确。',
  RATE_LIMITED: '操作过于频繁，请稍后再试。',
  UNAUTHENTICATED: '登录状态已失效，请重新登录。',
  FORBIDDEN: '当前账号没有访问权限。',
  ACCESS_DENIED: '当前账号没有访问权限。',
  CATALOG_UNAVAILABLE: '正式商品目录接口尚未开放。',
  HTTP_404: '消费者服务尚未部署该接口。',
  HTTP_401: '登录状态已失效，请重新登录。',
  HTTP_403: '当前账号没有访问权限。',
  HTTP_422: '请求参数不正确。',
  HTTP_503: '服务暂不可用，请稍后重试。',
  NOT_FOUND: '记录不存在或不可访问。',
}

export class ConsumerApiError extends Error {
  constructor(code, message, status = 0, payload = undefined) {
    super(message || MESSAGES[code] || '服务暂时无法处理请求，请稍后重试。')
    this.name = 'ConsumerApiError'
    this.code = code
    this.status = status
    if (payload !== undefined) this.payload = payload
  }
}

export function isConsumerApiConfigured() {
  return API_BASE.length > 0
}

export function getConsumerToken() {
  try {
    if (typeof globalThis.uni?.getStorageSync === 'function') return globalThis.uni.getStorageSync(TOKEN_KEY) || ''
    return globalThis.sessionStorage?.getItem(TOKEN_KEY) || ''
  } catch { return '' }
}

export function setConsumerToken(token) {
  if (typeof token !== 'string' || !/^[a-f0-9]{64}$/.test(token)) {
    throw new ConsumerApiError('INVALID_SESSION', '登录响应缺少有效会话凭据。')
  }
  if (typeof globalThis.uni?.setStorageSync === 'function') globalThis.uni.setStorageSync(TOKEN_KEY, token)
  else if (globalThis.sessionStorage) globalThis.sessionStorage.setItem(TOKEN_KEY, token)
  else throw new ConsumerApiError('INVALID_SESSION', '当前浏览器无法安全保存登录状态。')
}

export function clearConsumerToken() {
  try {
    if (typeof globalThis.uni?.removeStorageSync === 'function') globalThis.uni.removeStorageSync(TOKEN_KEY)
    else globalThis.sessionStorage?.removeItem(TOKEN_KEY)
  } catch { /* storage can be unavailable during teardown */ }
}

function apiError(response) {
  const status = response?.statusCode || 0
  const body = response?.data
  const code = typeof body?.code === 'string' ? body.code : `HTTP_${status}`
  const payload = body && typeof body === 'object' && body.data !== undefined ? body.data : undefined
  const statusMessage = MESSAGES[`HTTP_${status}`]
  return new ConsumerApiError(
    code,
    MESSAGES[code] || statusMessage || body?.message || '服务暂时无法处理请求，请稍后重试。',
    status,
    payload,
  )
}

async function fetchResponse(options) {
  const controller = new AbortController()
  const timeout = setTimeout(() => controller.abort(), options.timeout)
  try {
    const response = await fetch(options.url, {
      method: options.method,
      headers: options.header,
      body: options.data === undefined ? undefined : JSON.stringify(options.data),
      signal: controller.signal,
      credentials: 'same-origin',
    })
    const raw = await response.text()
    let data = raw
    try { data = raw ? JSON.parse(raw) : null } catch { /* preserve non-JSON error text for status-based handling */ }
    return { statusCode: response.status, data }
  } finally {
    clearTimeout(timeout)
  }
}

function tryDemoFallback(path, method, data, cause) {
  try {
    if (hasRealConsumerApi()) return undefined
    if (cause && !isApiUnavailableError(cause, cause.__response, method)) return undefined
    const payload = resolveDemoFallback(path, method, data)
    if (payload === undefined) return undefined
    ensureDemoSession()
    return payload
  } catch {
    return undefined
  }
}

export function consumerRequest(path, { method = 'GET', data, headers = {}, auth = true } = {}) {
  if (!API_BASE) return Promise.reject(new ConsumerApiError('API_NOT_CONFIGURED'))
  const requestHeaders = { Accept: 'application/json', ...headers }
  if (data !== undefined) requestHeaders['Content-Type'] = 'application/json'
  const token = auth ? getConsumerToken() : ''
  if (token) requestHeaders.Authorization = `Bearer ${token}`

  const options = {
      url: `${API_BASE}${path.startsWith('/') ? path : `/${path}`}`,
      method,
      data,
      header: requestHeaders,
      timeout: 12000,
  }
  const finish = (response, resolve, reject) => {
        const body = response?.data
        if (response.statusCode >= 200 && response.statusCode < 300 && body && typeof body === 'object' && body.data !== undefined) {
          resolve(body.data)
          return
        }
        if (response.statusCode === 401) {
          clearConsumerToken()
          // 延迟通知会话宿主；捕获失败以免测试/无宿主环境产生未处理拒绝
          queueMicrotask(() => {
            import('../utils/global-state.js')
              .then(({ handleSessionExpired }) => {
                let restore = ''
                try {
                  const pages = typeof getCurrentPages === 'function' ? getCurrentPages() : []
                  const cur = pages?.[pages.length - 1]
                  if (cur?.route) restore = `/${cur.route}`
                  if (cur?.options && typeof cur.options === 'object') {
                    const q = new URLSearchParams()
                    Object.keys(cur.options).forEach((k) => {
                      if (cur.options[k] != null) q.set(k, String(cur.options[k]))
                    })
                    const qs = q.toString()
                    if (qs) restore += `?${qs}`
                  }
                } catch { /* */ }
                handleSessionExpired({ restoreRoute: restore })
              })
              .catch(() => { /* optional host */ })
          })
        }
        const err = apiError(response)
        err.__response = response
        reject(err)
  }

  return new Promise((resolve, reject) => {
    const failToDemo = (err) => {
      const demo = tryDemoFallback(path, method, data, err)
      if (demo !== undefined) resolve(demo)
      else reject(err)
    }
    if (typeof globalThis.uni?.request === 'function') {
      globalThis.uni.request({
        ...options,
        success: (response) => {
          const body = response?.data
          if (response.statusCode >= 200 && response.statusCode < 300 && body && typeof body === 'object' && body.data !== undefined) {
            resolve(body.data)
            return
          }
          finish(response, resolve, failToDemo)
        },
        fail: () => failToDemo(new ConsumerApiError('NETWORK_ERROR')),
      })
      return
    }
    fetchResponse(options)
      .then((response) => {
        const body = response?.data
        if (response.statusCode >= 200 && response.statusCode < 300 && body && typeof body === 'object' && body.data !== undefined) {
          resolve(body.data)
          return
        }
        finish(response, resolve, failToDemo)
      })
      .catch(() => failToDemo(new ConsumerApiError('NETWORK_ERROR')))
  })
}
