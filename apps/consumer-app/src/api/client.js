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
  try { return globalThis.uni?.getStorageSync(TOKEN_KEY) || '' } catch { return '' }
}

export function setConsumerToken(token) {
  if (typeof token !== 'string' || !/^[a-f0-9]{64}$/.test(token)) {
    throw new ConsumerApiError('INVALID_SESSION', '登录响应缺少有效会话凭据。')
  }
  globalThis.uni.setStorageSync(TOKEN_KEY, token)
}

export function clearConsumerToken() {
  try { globalThis.uni?.removeStorageSync(TOKEN_KEY) } catch { /* storage can be unavailable during teardown */ }
}

function apiError(response) {
  const body = response?.data
  const code = typeof body?.code === 'string' ? body.code : `HTTP_${response?.statusCode || 0}`
  return new ConsumerApiError(code, MESSAGES[code] || body?.message || '服务暂时无法处理请求，请稍后重试。', response?.statusCode || 0)
}

export function consumerRequest(path, { method = 'GET', data, headers = {}, auth = true } = {}) {
  if (!API_BASE) return Promise.reject(new ConsumerApiError('API_NOT_CONFIGURED'))
  const requestHeaders = { Accept: 'application/json', ...headers }
  if (data !== undefined) requestHeaders['Content-Type'] = 'application/json'
  const token = auth ? getConsumerToken() : ''
  if (token) requestHeaders.Authorization = `Bearer ${token}`

  return new Promise((resolve, reject) => {
    globalThis.uni.request({
      url: `${API_BASE}${path.startsWith('/') ? path : `/${path}`}`,
      method,
      data,
      header: requestHeaders,
      timeout: 12000,
      success(response) {
        const body = response?.data
        if (response.statusCode >= 200 && response.statusCode < 300 && body && typeof body === 'object' && body.data !== undefined) {
          resolve(body.data)
          return
        }
        if (response.statusCode === 401) clearConsumerToken()
        reject(apiError(response))
      },
      fail() { reject(new ConsumerApiError('NETWORK_ERROR')) },
    })
  })
}
