import { clearConsumerToken, consumerRequest, setConsumerToken } from './client.js'

function queryString(values = {}) {
  const entries = Object.entries(values).filter(([, value]) => value !== undefined && value !== null && value !== '')
  return entries.length ? `?${entries.map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`).join('&')}` : ''
}

export const consumerApi = {
  health: () => consumerRequest('/health', { auth: false }),
  auth: {
    async register({ account, password }) {
      return consumerRequest('/auth/register', { method: 'POST', data: { login: account, password }, auth: false })
    },
    async login({ account, password }) {
      const session = await consumerRequest('/auth/login', { method: 'POST', data: { login: account, password }, auth: false })
      setConsumerToken(session?.access_token)
      return session
    },
    async me() { return consumerRequest('/auth/me') },
    async logout() {
      try { return await consumerRequest('/auth/logout', { method: 'POST' }) }
      finally { clearConsumerToken() }
    },
  },
  products: {
    list: (params = {}) => consumerRequest(`/products${queryString(params)}`, { auth: false }),
    detail: id => consumerRequest(`/products/${encodeURIComponent(id)}`, { auth: false }),
  },
  addresses: {
    list: () => consumerRequest('/addresses'),
    create: data => consumerRequest('/addresses', { method: 'POST', data }),
    update: (id, data) => consumerRequest(`/addresses/${encodeURIComponent(id)}`, { method: 'PATCH', data }),
    archive: id => consumerRequest(`/addresses/${encodeURIComponent(id)}`, { method: 'DELETE' }),
    makeDefault: id => consumerRequest(`/addresses/${encodeURIComponent(id)}/default`, { method: 'POST' }),
  },
  orders: {
    list: () => consumerRequest('/orders'),
    detail: id => consumerRequest(`/orders/${encodeURIComponent(id)}`),
  },
}
