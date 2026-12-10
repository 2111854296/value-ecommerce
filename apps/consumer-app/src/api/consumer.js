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
    reviews: (id, params = {}) => consumerRequest(
      `/products/${encodeURIComponent(id)}/reviews${queryString(params)}`,
      { auth: false },
    ),
  },
  categories: {
    list: (params = {}) => consumerRequest(`/categories${queryString(params)}`, { auth: false }),
  },
  cart: {
    get: (params = {}) => consumerRequest(`/cart${queryString(params)}`, { auth: false }),
    updateItem: (id, data) => consumerRequest(`/cart/items/${encodeURIComponent(id)}`, { method: 'PATCH', data, auth: false }),
    removeItem: (id) => consumerRequest(`/cart/items/${encodeURIComponent(id)}`, { method: 'DELETE', auth: false }),
    selectStore: (storeId, selected) => consumerRequest(`/cart/stores/${encodeURIComponent(storeId)}/select`, { method: 'POST', data: { selected }, auth: false }),
    selectAll: (selected) => consumerRequest('/cart/select-all', { method: 'POST', data: { selected }, auth: false }),
    removeSelected: () => consumerRequest('/cart/selected', { method: 'DELETE', auth: false }),
    checkoutPreview: (itemIds) => consumerRequest('/cart/checkout-preview', { method: 'POST', data: { item_ids: itemIds }, auth: false }),
    checkoutVouchers: (payload = {}) => consumerRequest('/cart/checkout-vouchers', {
      method: 'POST',
      data: payload,
      auth: false,
    }),
  },

  videos: {
    list: (params = {}) => consumerRequest(`/videos${queryString(params)}`, { auth: false }),
    detail: id => consumerRequest(`/videos/${encodeURIComponent(id)}`, { auth: false }),
    products: id => consumerRequest(`/videos/${encodeURIComponent(id)}/products`, { auth: false }),
  },
  food: {
    stores: (params = {}) => consumerRequest(`/food/stores${queryString(params)}`, { auth: false }),
    categories: () => consumerRequest('/food/categories', { auth: false }),
    menu: (id) => consumerRequest(`/food/menu/${encodeURIComponent(id)}`, { auth: false }),
  },
  localLife: {
    services: (params = {}) => consumerRequest(`/local-life/services${queryString(params)}`, { auth: false }),
    categories: () => consumerRequest('/local-life/categories', { auth: false }),
  },

  addresses: {
    list: () => consumerRequest('/addresses'),
    create: data => consumerRequest('/addresses', { method: 'POST', data }),
    update: (id, data) => consumerRequest(`/addresses/${encodeURIComponent(id)}`, { method: 'PATCH', data }),
    archive: id => consumerRequest(`/addresses/${encodeURIComponent(id)}`, { method: 'DELETE' }),
    makeDefault: id => consumerRequest(`/addresses/${encodeURIComponent(id)}/default`, { method: 'POST' }),
  },
  orders: {
    list: (params = {}) => consumerRequest(`/orders${queryString(params)}`),
    detail: id => consumerRequest(`/orders/${encodeURIComponent(id)}`),
    logistics: (id, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/logistics${queryString(params)}`,
    ),
    action: (id, actionId) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/actions/${encodeURIComponent(actionId)}`,
      { method: 'POST' },
    ),
    afterSales: id => consumerRequest(`/orders/${encodeURIComponent(id)}/after-sales`),
    uploadAfterSalesEvidence: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/after-sales/evidence`,
      { method: 'POST', data },
    ),
    submitRefundRequest: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/refund-requests`,
      { method: 'POST', data },
    ),
    writeReview: (id, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/write-review${queryString(params)}`,
    ),
    attachWriteReviewMedia: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/write-review/media`,
      { method: 'POST', data },
    ),
    submitWriteReview: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/write-review/submit`,
      { method: 'POST', data },
    ),
  },
  afterSalesRecords: {
    list: (params = {}) => consumerRequest(`/after-sales-records${queryString(params)}`),
    progress: (id, params = {}) => consumerRequest(
      `/after-sales-records/${encodeURIComponent(id)}/progress${queryString(params)}`,
    ),
  },
  favorites: {
    list: (params = {}) => consumerRequest(`/favorites${queryString(params)}`),
    remove: (data) => consumerRequest('/favorites/remove', { method: 'POST', data }),
  },
  storeFavorites: {
    list: (params = {}) => consumerRequest(`/store-favorites${queryString(params)}`),
    remove: (data) => consumerRequest('/store-favorites/remove', { method: 'POST', data }),
  },
  browsingHistory: {
    list: (params = {}) => consumerRequest(`/browsing-history${queryString(params)}`),
    remove: (data) => consumerRequest('/browsing-history/remove', { method: 'POST', data }),
  },
  messages: {
    list: (params = {}) => consumerRequest(`/messages${queryString(params)}`),
    detail: (id, params = {}) => consumerRequest(
      `/messages/${encodeURIComponent(id)}${queryString(params)}`,
    ),
    markRead: (data = {}) => consumerRequest('/messages/mark-read', { method: 'POST', data }),
    markAllRead: (data = {}) => consumerRequest('/messages/mark-all-read', { method: 'POST', data }),
  },
  payments: {
    preview: (params = {}) => consumerRequest(`/payments/preview${queryString(params)}`, { auth: false }),
    result: (params = {}) => consumerRequest(`/payments/result${queryString(params)}`, { auth: false }),
    selectMethod: (orderId, methodId) => consumerRequest('/payments/select-method', {
      method: 'POST',
      data: { order_id: orderId, method_id: methodId },
      auth: false,
    }),
    attempt: (orderId, payload = {}) => consumerRequest('/payments/attempt', {
      method: 'POST',
      data: { order_id: orderId, ...payload },
      auth: false,
    }),
  },
  contribution: {
    overview: (params = {}) => consumerRequest(`/contribution/overview${queryString(params)}`, { auth: false }),
    account: () => consumerRequest('/contribution/account', { auth: false }),
    entries: (params = {}) => consumerRequest(`/contribution/entries${queryString(params)}`, { auth: false }),
    rules: () => consumerRequest('/contribution/rules', { auth: false }),
  },
  vouchers: {
    list: (params = {}) => consumerRequest(`/vouchers${queryString(params)}`, { auth: false }),
    detail: (id) => consumerRequest(`/vouchers/${encodeURIComponent(id)}`, { auth: false }),
    usage: (params = {}) => consumerRequest(`/vouchers/usage${queryString(params)}`, { auth: false }),
  },
}
