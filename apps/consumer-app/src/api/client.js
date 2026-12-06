const TOKEN_KEY = 'consumer_app_session_token'
const APP_ENV = import.meta.env || {}
const API_BASE = String(APP_ENV.VITE_CONSUMER_API_BASE_URL || '/api/app/v1').trim().replace(/\/+$/, '')

const MESSAGES = {
  API_NOT_CONFIGURED: '消费者 API 地址尚未配置。',
  NETWORK_ERROR: '无法连接消费者服务，请检查网络后重试。',
  CAPABILITY_DISABLED: '消费者登录服务暂未启用。',
  INVALID_CREDENTIALS: '账号或密码不正确。',
  RATE_LIMITED: '操作过于频繁，请稍后再试。',
  UNAUTHENTICATED: '登录状态已失效，请重新登录。',
  CATALOG_UNAVAILABLE: '正式商品目录接口尚未开放。',
  HTTP_404: '消费者服务尚未部署该接口。',
  NOT_FOUND: '暂时找不到该内容。',
}

export class ConsumerApiError extends Error {
  constructor(code, message, status = 0) {
    super(message || MESSAGES[code] || '服务暂时无法处理请求，请稍后重试。')
    this.name = 'ConsumerApiError'
    this.code = code
    this.status = status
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
  const body = response?.data
  const code = typeof body?.code === 'string' ? body.code : `HTTP_${response?.statusCode || 0}`
  return new ConsumerApiError(code, MESSAGES[code] || body?.message || '服务暂时无法处理请求，请稍后重试。', response?.statusCode || 0)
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
        if (response.statusCode === 401) clearConsumerToken()
        reject(apiError(response))
  }

  return new Promise((resolve, reject) => {
    if (typeof globalThis.uni?.request === 'function') {
      globalThis.uni.request({ ...options, success: response => finish(response, resolve, reject), fail: () => reject(new ConsumerApiError('NETWORK_ERROR')) })
      return
    }
    fetchResponse(options).then(response => finish(response, resolve, reject)).catch(() => reject(new ConsumerApiError('NETWORK_ERROR')))
  })
}
