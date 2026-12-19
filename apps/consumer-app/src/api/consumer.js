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
  search: (params = {}) => consumerRequest(`/search${queryString(params)}`, { auth: false }),
  categories: {
    list: (params = {}) => consumerRequest(`/categories${queryString(params)}`, { auth: false }),
  },
  faqs: {
    list: (params = {}) => consumerRequest(`/faqs${queryString(params)}`, { auth: false }),
    detail: (id, params = {}) => consumerRequest(
      `/faqs/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
  },
  feedback: {
    meta: (params = {}) => consumerRequest(`/feedback/meta${queryString(params)}`, { auth: false }),
    list: (params = {}) => consumerRequest(`/feedback${queryString(params)}`, { auth: false }),
    detail: (id, params = {}) => consumerRequest(
      `/feedback/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
    submit: (data) => consumerRequest('/feedback', { method: 'POST', data, auth: false }),
  },
  cart: {
    get: (params = {}) => consumerRequest(`/cart${queryString(params)}`),
    /** 绝对数量写入；CONSUMER_CART_ENABLED 默认关闭；不预占库存、不承诺成交价 */
    putItem: (data) => consumerRequest('/cart/items', { method: 'POST', data }),
    updateItem: (id, data) => consumerRequest(`/cart/items/${encodeURIComponent(id)}`, { method: 'PATCH', data }),
    removeItem: (id) => consumerRequest(`/cart/items/${encodeURIComponent(id)}`, { method: 'DELETE' }),
    selectStore: (storeId, selected) => consumerRequest(`/cart/stores/${encodeURIComponent(storeId)}/select`, { method: 'POST', data: { selected } }),
    selectAll: (selected) => consumerRequest('/cart/select-all', { method: 'POST', data: { selected } }),
    removeSelected: () => consumerRequest('/cart/selected', { method: 'DELETE' }),
    /**
     * Fixture UI: `checkoutPreview(['cart-item-id'])` (legacy item_ids body).
     * Real API: `checkoutPreview({ address_id })` with Bearer auth.
     */
    checkoutPreview: (payload) => {
      if (Array.isArray(payload)) {
        return consumerRequest('/cart/checkout-preview', {
          method: 'POST',
          data: { item_ids: payload },
          auth: false,
        })
      }
      return consumerRequest('/cart/checkout-preview', { method: 'POST', data: payload || {} })
    },
    checkoutConfirmation: (payload = {}) => consumerRequest('/cart/checkout-confirmation', {
      method: 'POST',
      data: payload,
    }),
    checkoutVouchers: (payload = {}) => consumerRequest('/cart/checkout-vouchers', {
      method: 'POST',
      data: payload,
      auth: false,
    }),
  },
  /** 公开目录候选；CONSUMER_CATALOG_ENABLED 默认关闭 */
  catalog: {
    merchants: (params = {}) => consumerRequest(`/merchants${queryString(params)}`, { auth: false }),
    merchant: (merchantPublicId) => consumerRequest(
      `/merchants/${encodeURIComponent(String(merchantPublicId))}`,
      { auth: false },
    ),
    stores: (params = {}) => consumerRequest(`/stores${queryString(params)}`, { auth: false }),
    store: (id) => consumerRequest(`/stores/${encodeURIComponent(String(id))}`, { auth: false }),
  },

  videos: {
    list: (params = {}) => consumerRequest(`/videos${queryString(params)}`, { auth: false }),
    detail: (id, params = {}) => consumerRequest(
      `/videos/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
    products: id => consumerRequest(`/videos/${encodeURIComponent(id)}/products`, { auth: false }),
    playback: (id) => consumerRequest(`/videos/${encodeURIComponent(String(id))}/playback`, { auth: false }),
  },
  tasks: {
    list: (params = {}) => consumerRequest(`/tasks${queryString(params)}`),
    detail: (id, params = {}) => consumerRequest(
      `/tasks/${encodeURIComponent(id)}${queryString(params)}`,
    ),
    submissions: (params = {}) => consumerRequest(`/tasks/submissions${queryString(params)}`),
    /** C-07：未核验证据提交（≠完成/奖励） */
    submit: (id, data) => consumerRequest(
      `/tasks/${encodeURIComponent(String(id))}/submissions`,
      { method: 'POST', data },
    ),
    records: (params = {}) => consumerRequest(`/task-records${queryString(params)}`, { auth: false }),
  },
  transactions: {
    list: (params = {}) => consumerRequest(`/transactions${queryString(params)}`, { auth: false }),
    detail: (id, params = {}) => consumerRequest(
      `/transactions/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
  },
  merchantApplications: {
    /** 本地 UI 预览进度（Vite fixture）；正式本人申请见 merchantOnboarding.me */
    progress: (id, params = {}) => consumerRequest(
      `/merchant-applications/${encodeURIComponent(id)}/progress${queryString(params)}`,
      { auth: false },
    ),
  },
  /** C20-1：本人已提交商家入驻申请只读列表（非 draft；不授予商家角色） */
  merchantOnboarding: {
    me: (params = {}) => consumerRequest(`/merchant-onboarding/me${queryString(params)}`),
  },
  food: {
    stores: (params = {}) => consumerRequest(`/food/stores${queryString(params)}`, { auth: false }),
    categories: () => consumerRequest('/food/categories', { auth: false }),
    menu: (id) => consumerRequest(`/food/menu/${encodeURIComponent(id)}`, { auth: false }),
    brand: (id, params = {}) => consumerRequest(
      `/food/brands/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
  },
  localLife: {
    services: (params = {}) => consumerRequest(`/local-life/services${queryString(params)}`, { auth: false }),
    categories: () => consumerRequest('/local-life/categories', { auth: false }),
    merchant: (id, params = {}) => consumerRequest(
      `/local-life/merchants/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
    serviceDetail: (id, params = {}) => consumerRequest(
      `/local-life/services/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
  },
  rewardVideos: {
    records: (params = {}) => consumerRequest(`/reward-videos/records${queryString(params)}`, { auth: false }),
  },
  gifts: {
    detail: (id, params = {}) => consumerRequest(
      `/gifts/${encodeURIComponent(id)}${queryString(params)}`,
      { auth: false },
    ),
    records: (params = {}) => consumerRequest(`/gifts/records${queryString(params)}`, { auth: false }),
  },

  addresses: {
    /** C03：本人未归档地址真实分页（page 默认1，page_size 默认100） */
    list: (params = {}) => consumerRequest(`/addresses${queryString(params)}`),
    create: data => consumerRequest('/addresses', { method: 'POST', data }),
    update: (id, data) => consumerRequest(`/addresses/${encodeURIComponent(id)}`, { method: 'PATCH', data }),
    archive: id => consumerRequest(`/addresses/${encodeURIComponent(id)}`, { method: 'DELETE' }),
    makeDefault: id => consumerRequest(`/addresses/${encodeURIComponent(id)}/default`, { method: 'POST' }),
  },
  orders: {
    list: (params = {}) => consumerRequest(`/orders${queryString(params)}`),
    /** C04：本人订单详情；商品明细 page/page_size，金额取 record.total_amount 不重算 */
    detail: (id, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(id)}${queryString(params)}`,
    ),
    /** C-04：报价（不可支付草稿生命周期；can_pay 恒 false） */
    quote: (data) => consumerRequest('/orders/quote', { method: 'POST', data }),
    /** C-04：确认草稿（需 quote_fingerprint + confirmation_token；不可支付） */
    createDraft: (data) => consumerRequest('/orders/drafts', { method: 'POST', data }),
    /** C-05：取消草稿/订单；未关闭支付意向时可能 409 */
    cancel: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(String(id))}/cancel`,
      { method: 'POST', data },
    ),
    /** 本人历史配送区域快照（无姓名/电话/街道；≠已发货/送达） */
    deliverySnapshot: (id) => consumerRequest(
      `/orders/${encodeURIComponent(String(id))}/delivery-snapshot`,
    ),
    /** C03-2：本人订单状态变更记录（仅 from/to/created_at；不推断支付/签收/退款） */
    statusEvents: (id, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(id))}/status-events${queryString(params)}`,
    ),
    /** B9-05：本人订单发货记录（真实分页） */
    logistics: (id, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(id))}/logistics${queryString(params)}`,
    ),
    /** B9-05：指定发货记录的已核验轨迹（真实分页） */
    logisticsEvents: (orderId, shipmentId, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/logistics/${encodeURIComponent(String(shipmentId))}/events${queryString(params)}`,
    ),
    /** C04-2：指定发货记录的商品明细（不重算金额、不推断签收） */
    logisticsItems: (orderId, shipmentId, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/logistics/${encodeURIComponent(String(shipmentId))}/items${queryString(params)}`,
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
    /** C-05：撤回未审核售后申请（state≠到账） */
    withdrawAfterSales: (orderId, refundId, data) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/after-sales/${encodeURIComponent(String(refundId))}/withdraw`,
      { method: 'POST', data },
    ),
    /** C-05：个人电子发票 draft 申请（≠已开票） */
    submitInvoiceRequest: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/invoice-requests`,
      { method: 'POST', data },
    ),
    /** C-05：确认收货（默认关闭；复用 A OrderFulfillmentService::receive） */
    confirmReceipt: (id) => consumerRequest(
      `/orders/${encodeURIComponent(String(id))}/confirm-receipt`,
      { method: 'POST' },
    ),
    /** C-05：本人订单行评价提交（pending≠公开） */
    submitReview: (id, data) => consumerRequest(
      `/orders/${encodeURIComponent(id)}/reviews`,
      { method: 'POST', data },
    ),
    /** C-05：归档本人 pending 未公开评价（软隐藏；同明细唯一键仍占用） */
    archiveReview: (orderId, reviewId) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/reviews/${encodeURIComponent(String(reviewId))}/archive`,
      { method: 'POST' },
    ),
    /** @deprecated 本地预览夹具路径；正式提交请用 submitReview */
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
    /** B9-09：本人售后申请状态事件（真实分页） */
    afterSalesEvents: (orderId, refundId, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/after-sales/${encodeURIComponent(String(refundId))}/events${queryString(params)}`,
    ),
    /** C04-2：售后申请商品明细（requested_amount≠到账） */
    afterSalesItems: (orderId, refundId, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/after-sales/${encodeURIComponent(String(refundId))}/items${queryString(params)}`,
    ),
    /** C06-1：本人已提交售后详情（申请金额≠到账） */
    afterSalesDetail: (orderId, refundId) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/after-sales/${encodeURIComponent(String(refundId))}`,
    ),
    /** C06-1：本人订单未归档评价（非公开商品评价；pending≠通过） */
    reviews: (orderId, params = {}) => consumerRequest(
      `/orders/${encodeURIComponent(String(orderId))}/reviews${queryString(params)}`,
    ),
  },
  afterSalesRecords: {
    /** B9-08：本人售后申请记录（真实分页/筛选） */
    list: (params = {}) => consumerRequest(`/after-sales-records${queryString(params)}`),
  },
  /** C05-1：本人基础资料（仅公开编号与昵称；头像/手机/邮箱未开放） */
  profile: {
    get: () => consumerRequest('/profile'),
    updateNickname: (nickname) => consumerRequest('/profile', {
      method: 'PATCH',
      data: { nickname },
    }),
  },
  /** C05-1 / B10-01：本人商品收藏引用（无商品详情投影） */
  favorites: {
    list: (params = {}) => consumerRequest(`/favorites${queryString(params)}`),
    /** 幂等新增；CONSUMER_FAVORITES_WRITE_ENABLED 默认关闭；无请求体 */
    add: (productId) => consumerRequest(
      `/favorites/${encodeURIComponent(String(productId))}`,
      { method: 'POST' },
    ),
    remove: (merchantId, productId) => consumerRequest(
      `/favorites/${encodeURIComponent(String(merchantId))}/${encodeURIComponent(String(productId))}`,
      { method: 'DELETE' },
    ),
  },
  storeFavorites: {
    list: (params = {}) => consumerRequest(`/store-favorites${queryString(params)}`),
    remove: (data) => consumerRequest('/store-favorites/remove', { method: 'POST', data }),
    toggle: (data = {}) => consumerRequest('/store-favorites/toggle', { method: 'POST', data }),
  },
  /** 本人发票申请记录（state 可查；无税号/票号/私有文件键；draft≠已开票） */
  invoices: {
    list: (params = {}) => consumerRequest(`/invoices${queryString(params)}`),
    detail: (id) => consumerRequest(`/invoices/${encodeURIComponent(String(id))}`),
    /** C-05：撤回本人 draft 发票申请（≠作废税票；取消后可再申请） */
    cancel: (id) => consumerRequest(
      `/invoices/${encodeURIComponent(String(id))}/cancel`,
      { method: 'POST' },
    ),
  },
  /** 本人已核验支付观测（reported≠到账/结算） */
  paymentObservations: {
    list: (params = {}) => consumerRequest(`/payment-observations${queryString(params)}`),
  },
  /** 本人已审核普通会员记录（≠当前资格/权益） */
  membership: {
    list: (params = {}) => consumerRequest(`/membership${queryString(params)}`),
  },
  stores: {
    home: (storeId, params = {}) => consumerRequest(
      `/stores/${encodeURIComponent(storeId)}${queryString(params)}`,
    ),
    products: (storeId, params = {}) => consumerRequest(
      `/stores/${encodeURIComponent(storeId)}/products${queryString(params)}`,
    ),
    categories: (storeId, params = {}) => consumerRequest(
      `/stores/${encodeURIComponent(storeId)}/categories${queryString(params)}`,
    ),
    info: (storeId, params = {}) => consumerRequest(
      `/stores/${encodeURIComponent(storeId)}/info${queryString(params)}`,
    ),
  },
  browsingHistory: {
    list: (params = {}) => consumerRequest(`/browsing-history${queryString(params)}`),
    record: (data) => consumerRequest('/browsing-history', { method: 'POST', data }),
    remove: (data) => consumerRequest('/browsing-history/remove', { method: 'POST', data }),
  },
  support: {
    listTickets: (params = {}) => consumerRequest(`/support/tickets${queryString(params)}`),
    createTicket: (data) => consumerRequest('/support/tickets', { method: 'POST', data }),
    ticketDetail: (id) => consumerRequest(`/support/tickets/${encodeURIComponent(String(id))}`),
    ticketPosts: (id) => consumerRequest(`/support/tickets/${encodeURIComponent(String(id))}/posts`),
  },
  notificationPreferences: {
    list: () => consumerRequest('/account/notification-preferences'),
    update: (data) => consumerRequest('/account/notification-preferences', { method: 'PATCH', data }),
  },
  /** C07-1/C07-2：本人通知 / 未读计数 / 单条与全部已读（OpenAPI；生产 029 未确认） */
  messages: {
    list: (params = {}) => consumerRequest(`/messages${queryString(params)}`),
    detail: (id) => consumerRequest(`/messages/${encodeURIComponent(id)}`),
    unreadCount: () => consumerRequest('/messages/unread-count'),
    markRead: (id) => consumerRequest(`/messages/${encodeURIComponent(id)}/read`, { method: 'PATCH' }),
    markAllRead: () => consumerRequest('/messages/read-all', { method: 'PATCH' }),
  },
  /** C07-1/C07-2：私信会话 / 历史游标 / 已读；发送默认关闭 CONSUMER_CHAT_SEND_ENABLED */
  chatSessions: {
    list: (params = {}) => consumerRequest(`/chat/sessions${queryString(params)}`),
    messages: (sessionId, params = {}) => consumerRequest(
      `/chat/sessions/${encodeURIComponent(sessionId)}/messages${queryString(params)}`,
    ),
    markMessageRead: (sessionId, messageId) => consumerRequest(
      `/chat/sessions/${encodeURIComponent(sessionId)}/messages/${encodeURIComponent(messageId)}/read`,
      { method: 'PATCH' },
    ),
    markAllRead: (sessionId) => consumerRequest(
      `/chat/sessions/${encodeURIComponent(sessionId)}/read-all`,
      { method: 'PATCH' },
    ),
    sendMessage: (sessionId, data = {}) => consumerRequest(
      `/chat/sessions/${encodeURIComponent(sessionId)}/messages`,
      { method: 'POST', data },
    ),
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
    /** 本地 UI 总览拼装（Vite fixture）；正式契约为 account + entries */
    overview: (params = {}) => consumerRequest(`/contribution/overview${queryString(params)}`, { auth: false }),
    /** C09-1：本人贡献值账户（balance_units/revision 十进制字符串；缺账户 404） */
    account: () => consumerRequest('/contribution/account'),
    /** C09-1：本人账本条目；仅 page/page_size/sort/date_*，禁止多余 query */
    entries: (params = {}) => consumerRequest(`/contribution/entries${queryString(params)}`),
    /** C09-1：规则默认 503 CAPABILITY_DISABLED，未确认前不开放 */
    rules: () => consumerRequest('/contribution/rules'),
  },
  vouchers: {
    /** C-06：本人代金券技术账户（balance_units 不代表可兑付券） */
    account: () => consumerRequest('/vouchers/account'),
    /** C-06：本人 draft 生命周期意向（≠已发放/已核销） */
    intents: (params = {}) => consumerRequest(`/vouchers/intents${queryString(params)}`),
    list: (params = {}) => consumerRequest(`/vouchers${queryString(params)}`, { auth: false }),
    detail: (id) => consumerRequest(`/vouchers/${encodeURIComponent(id)}`, { auth: false }),
    usage: (params = {}) => consumerRequest(`/vouchers/usage${queryString(params)}`, { auth: false }),
  },

  /** B15 账户与安全：读接口可走真实/预览；写操作必须真实契约，预览层一律拒绝伪造成功 */
  accountSecurity: {
    center: (params = {}) => consumerRequest(`/account/security${queryString(params)}`, { auth: false }),
    forgotPasswordMeta: (params = {}) => consumerRequest(`/account/security/forgot-password${queryString(params)}`, { auth: false }),
    changePasswordMeta: (params = {}) => consumerRequest(`/account/security/change-password${queryString(params)}`, { auth: false }),
    changePhoneMeta: (params = {}) => consumerRequest(`/account/security/change-phone${queryString(params)}`, { auth: false }),
    deleteAccountMeta: (params = {}) => consumerRequest(`/account/security/delete-account${queryString(params)}`, { auth: false }),
    /** C08-1：本人消费者会话历史（无 token/设备/IP；不可强制退出） */
    sessions: (params = {}) => consumerRequest(`/account/sessions${queryString(params)}`),
    /** C08-2：本人账户安全事件（仅 event_kind/outcome/channel/created_at；无 event_key/actor/reason） */
    securityEvents: (params = {}) => consumerRequest(`/account/security-events${queryString(params)}`),
    agreement: (params = {}) => consumerRequest(`/legal/agreement${queryString(params)}`, { auth: false }),
    privacy: (params = {}) => consumerRequest(`/legal/privacy${queryString(params)}`, { auth: false }),
    about: (params = {}) => consumerRequest(`/about${queryString(params)}`, { auth: false }),
    sendCode: (data = {}) => consumerRequest('/account/security/send-code', { method: 'POST', data, auth: false }),
    resetPassword: (data = {}) => consumerRequest('/account/security/reset-password', { method: 'POST', data, auth: false }),
    changePassword: (data = {}) => consumerRequest('/account/security/change-password', { method: 'POST', data, auth: false }),
    changePhone: (data = {}) => consumerRequest('/account/security/change-phone', { method: 'POST', data, auth: false }),
    deleteAccount: (data = {}) => consumerRequest('/account/security/delete-account', { method: 'POST', data, auth: false }),
  },
}
