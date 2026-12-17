/**
 * 客户演示用本地预览数据（仅当未配置 CONSUMER_API_ORIGIN）。
 * 字段对齐 OpenAPI；一律 preview=true，不伪造成功写操作或到账。
 */

function clone(v) {
  return JSON.parse(JSON.stringify(v))
}

function pageSlice(items, page = 1, pageSize = 20) {
  const p = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(100, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (p - 1) * size
  return {
    items: items.slice(start, start + size),
    page: p,
    page_size: size,
    total: items.length,
    truncated: items.length > start + size,
  }
}

const PREVIEW_NOTE = '本地演示预览数据；非正式生产记录，配置 CONSUMER_API_ORIGIN 后走真实接口。'

export function buildDemoMessagesList({ page = 1, pageSize = 20, unreadOnly = false } = {}) {
  const all = [
    {
      public_id: 'ntf_demo_001',
      title: '平台服务通知',
      summary: '平台服务有更新，可在消息详情中查看说明。',
      published_at: '2026-12-10T02:30:00Z',
      received_at: '2026-12-10T02:30:05Z',
      read_at: null,
    },
    {
      public_id: 'ntf_demo_002',
      title: '订单状态更新',
      summary: '您有订单状态发生变化，请及时查看。',
      published_at: '2026-12-09T08:12:00Z',
      received_at: '2026-12-09T08:12:03Z',
      read_at: null,
    },
    {
      public_id: 'ntf_demo_003',
      title: '账户安全提醒',
      summary: '检测到账户安全相关操作，请确认是否本人操作。',
      published_at: '2026-12-08T04:00:00Z',
      received_at: '2026-12-08T04:00:02Z',
      read_at: '2026-12-08T05:10:00Z',
    },
  ]
  const filtered = unreadOnly ? all.filter((row) => row.read_at == null) : all
  const slice = pageSlice(filtered, page, pageSize)
  return {
    ...slice,
    total: String(slice.total),
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoUnreadCount() {
  return {
    notifications: '2',
    private_messages: '1',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoMessageDetail(id) {
  const list = buildDemoMessagesList({ page: 1, pageSize: 50 }).items
  const row = list.find((item) => item.public_id === String(id)) || list[0]
  return {
    ...row,
    body_text: '这是本地演示通知正文，仅用于界面浏览，非正式送达内容。',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoChatSessions({ page = 1, pageSize = 20 } = {}) {
  const all = [
    {
      public_id: 'chat_demo_001',
      created_at: '2026-12-09T10:00:00Z',
      joined_at: '2026-12-09T10:00:00Z',
      unread_count: '1',
    },
    {
      public_id: 'chat_demo_002',
      created_at: '2026-12-07T03:20:00Z',
      joined_at: '2026-12-07T03:21:00Z',
      unread_count: '0',
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    total: String(slice.total),
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoChatMessages(sessionId, { before = '', limit = 20 } = {}) {
  const sid = String(sessionId || 'chat_demo_001')
  const all = [
    {
      public_id: 'cmsg_demo_001',
      sender_public_id: 'peer_demo',
      body_text: '您好，这是演示私信内容。',
      created_at: '2026-12-09T10:01:00Z',
      read_at: null,
    },
    {
      public_id: 'cmsg_demo_002',
      sender_public_id: 'self_demo',
      body_text: '收到，仅用于界面演示。',
      created_at: '2026-12-09T10:02:00Z',
      read_at: '2026-12-09T10:02:30Z',
    },
  ]
  return {
    session_public_id: sid,
    items: clone(all).slice(0, Math.max(1, Number(limit) || 20)),
    has_more: false,
    next_before: '',
    preview: true,
    note: PREVIEW_NOTE,
    before: before || '',
  }
}

export function buildDemoFavorites({ page = 1, pageSize = 20 } = {}) {
  const all = [
    { merchant_id: '10001', product_id: 'fixture-apple', created_at: '2026-12-10T01:00:00Z' },
    { merchant_id: '10001', product_id: 'fixture-detergent', created_at: '2026-12-09T06:30:00Z' },
    { merchant_id: '10002', product_id: 'fixture-towel', created_at: '2026-12-08T09:15:00Z' },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    total: slice.total,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoAddresses({ page = 1, pageSize = 100 } = {}) {
  const all = [
    {
      id: '9001',
      recipient_name: '张三',
      recipient_phone: '13800138000',
      country_code: 'CN',
      province_name: '广东省',
      city_name: '广州市',
      district_name: '天河区',
      street_address: '示例路 88 号 价值大厦 12 楼',
      postal_code: '510000',
      address_label: '家',
      is_default: true,
    },
    {
      id: '9002',
      recipient_name: '李四',
      recipient_phone: '13900139000',
      country_code: 'CN',
      province_name: '广东省',
      city_name: '深圳市',
      district_name: '南山区',
      street_address: '科技园南路 1 号',
      postal_code: '518000',
      address_label: '公司',
      is_default: false,
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    total: slice.total,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoSessions({ page = 1, pageSize = 20 } = {}) {
  const now = Date.now()
  const all = [
    {
      created_at: new Date(now - 3600_000).toISOString(),
      expires_at: new Date(now + 86_400_000).toISOString(),
      revoked_at: null,
      state: 'active',
    },
    {
      created_at: new Date(now - 86400_000 * 3).toISOString(),
      expires_at: new Date(now - 3600_000).toISOString(),
      revoked_at: null,
      state: 'expired',
    },
    {
      created_at: new Date(now - 86400_000 * 7).toISOString(),
      expires_at: new Date(now + 86_400_000).toISOString(),
      revoked_at: new Date(now - 86400_000 * 2).toISOString(),
      state: 'revoked',
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    total: slice.total,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoSecurityEvents({ page = 1, pageSize = 20 } = {}) {
  const all = [
    {
      event_kind: 'login',
      outcome: 'success',
      channel: 'password',
      created_at: '2026-12-10T08:00:00Z',
    },
    {
      event_kind: 'password_change',
      outcome: 'success',
      channel: 'app',
      created_at: '2026-12-05T12:20:00Z',
    },
    {
      event_kind: 'login',
      outcome: 'failure',
      channel: 'password',
      created_at: '2026-12-01T03:11:00Z',
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    total: String(slice.total),
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoAfterSalesRecords({ page = 1, pageSize = 20, state = '' } = {}) {
  const all = [
    {
      id: 'refund_demo_001',
      order_id: 'fixture-order-detail-001',
      request_kind: 'refund_only',
      reason_code: 'quality',
      requested_amount: '29.90',
      currency_code: 'CNY',
      state: 'submitted',
      submitted_at: '2026-12-08T02:20:00Z',
      created_at: '2026-12-08T02:20:00Z',
    },
    {
      id: 'refund_demo_002',
      order_id: 'fixture-order-pay-001',
      request_kind: 'return_refund',
      reason_code: 'not_as_described',
      requested_amount: '59.00',
      currency_code: 'CNY',
      state: 'closed',
      submitted_at: '2026-12-06T08:05:00Z',
      created_at: '2026-12-06T08:05:00Z',
    },
  ]
  const filtered = state ? all.filter((row) => row.state === state) : all
  const slice = pageSlice(filtered, page, pageSize)
  return {
    ...slice,
    total: slice.total,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoAfterSalesDetail(orderId, refundId) {
  const list = buildDemoAfterSalesRecords({ page: 1, pageSize: 50 }).items
  const row = list.find((item) => item.id === String(refundId)) || {
    ...list[0],
    id: String(refundId || 'refund_demo_001'),
    order_id: String(orderId || 'fixture-order-detail-001'),
  }
  return {
    ...row,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoAfterSalesEvents() {
  return {
    items: [
      {
        event_kind: 'submitted',
        created_at: '2026-12-08T02:20:00Z',
      },
      {
        event_kind: 'merchant_reviewing',
        created_at: '2026-12-08T03:00:00Z',
      },
    ],
    page: 1,
    page_size: 20,
    total: 2,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoAfterSalesItems() {
  return {
    items: [
      {
        order_item_id: 'oi_demo_001',
        sku_name_snapshot: '新鲜红富士苹果',
        created_at: '2026-12-08T02:20:00Z',
        requested_quantity: '1',
        requested_amount: '29.90',
      },
    ],
    page: 1,
    page_size: 20,
    total: '1',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoAuthMe() {
  return {
    public_id: '10086001',
    login: 'demo_user',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoOrderStatusEvents() {
  return {
    items: [
      {
        from_status: 'pending_shipment',
        to_status: 'pending_receipt',
        created_at: '2026-12-05T06:10:00Z',
      },
      {
        from_status: 'pending_payment',
        to_status: 'pending_shipment',
        created_at: '2026-12-05T02:30:00Z',
      },
    ],
    page: 1,
    page_size: 20,
    total: '2',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoOrderReviews() {
  return {
    items: [
      {
        product_name: '新鲜红富士苹果',
        rating: '5',
        content: '本地演示评价，非正式发表结果。',
        created_at: '2026-12-06T01:00:00Z',
      },
    ],
    page: 1,
    page_size: 20,
    total: 1,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoLogisticsShipments(orderId) {
  return {
    order_id: String(orderId || ''),
    items: [
      {
        id: 'ship_demo_001',
        delivery_method: 'express',
        carrier_code: 'demo',
        carrier_name: '演示快递',
        tracking_number: 'DEMO123456789CN',
        state: 'in_transit',
        shipped_at: '2026-12-05T06:10:00Z',
        delivered_at: null,
        created_at: '2026-12-05T06:10:00Z',
      },
    ],
    page: 1,
    page_size: 20,
    total: 1,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoLogisticsEvents() {
  return {
    items: [
      {
        id: 'sev_demo_001',
        description: '包裹已揽收',
        occurred_at: '2026-12-05T06:10:00Z',
        verified_at: '2026-12-05T06:10:00Z',
      },
      {
        id: 'sev_demo_002',
        description: '运输中',
        occurred_at: '2026-12-05T12:00:00Z',
        verified_at: '2026-12-05T12:00:00Z',
      },
    ],
    page: 1,
    page_size: 20,
    total: 2,
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoLogisticsItems() {
  return {
    items: [
      {
        order_item_id: 'oi_demo_001',
        sku_name_snapshot: '新鲜红富士苹果',
        quantity: '1',
        created_at: '2026-12-05T06:10:00Z',
      },
    ],
    page: 1,
    page_size: 20,
    total: '1',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoProfile() {
  return {
    public_id: '10086001',
    nickname: '演示用户',
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoOnboardingMe({ page = 1, pageSize = 20 } = {}) {
  const all = [
    {
      id: '91001',
      legal_name: '某某生活馆',
      merchant_kind: '个体工商户',
      review_status: 'pending',
      submitted_at: '2026-03-21T01:00:00Z',
      reviewed_at: null,
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    total: String(slice.total),
    preview: true,
    note: PREVIEW_NOTE,
  }
}

export function buildDemoReadAck() {
  return {
    updated: '1',
    preview: true,
    note: '演示已读回执，非正式写入。',
  }
}

export function buildDemoInvoices({ page = 1, pageSize = 20 } = {}) {
  const all = [
    {
      id: '20261210001',
      order_id: '20261208001',
      invoice_kind: 'electronic',
      header_kind: 'personal',
      header_name: '演示用户',
      state: 'submitted',
      created_at: '2026-12-10T04:00:00Z',
      requested_amount: '128.00',
      currency_code: 'CNY',
      updated_at: '2026-12-10T04:00:00Z',
    },
    {
      id: '20261209002',
      order_id: '20261207002',
      invoice_kind: 'electronic',
      header_kind: 'enterprise',
      header_name: '演示商贸有限公司',
      state: 'processing',
      created_at: '2026-12-08T09:30:00Z',
      requested_amount: '56.50',
      currency_code: 'CNY',
      updated_at: '2026-12-09T01:10:00Z',
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    preview: true,
    note: '演示发票申请记录，不等于已开票。',
  }
}

export function buildDemoPaymentObservations({ page = 1, pageSize = 20 } = {}) {
  const all = [
    {
      id: '20261209011',
      order_id: '20261208001',
      reported_state: 'observed',
      reported_amount: '128.00',
      currency_code: 'CNY',
      observed_at: '2026-12-09T12:00:00Z',
      verified_at: '2026-12-09T12:05:00Z',
      created_at: '2026-12-09T12:00:00Z',
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    preview: true,
    note: '演示支付观测，不等于到账或结算。',
  }
}

export function buildDemoMembership({ page = 1, pageSize = 20 } = {}) {
  const all = [
    {
      id: 'mem_demo_001',
      tier_code: 'ordinary',
      tier_name: '普通会员',
      record_status: 'active',
      tier_status: 'published',
      starts_at: '2026-01-01T00:00:00Z',
      ends_at: null,
      reviewed_at: '2026-01-01T00:10:00Z',
      created_at: '2026-01-01T00:00:00Z',
    },
  ]
  const slice = pageSlice(all, page, pageSize)
  return {
    ...slice,
    preview: true,
    note: '演示会员记录，不代表当前资格或权益。',
  }
}

export function buildDemoDeliverySnapshot(orderId) {
  return {
    record: {
      order_id: String(orderId || 'fixture-order-detail-001'),
      country_code: 'CN',
      province_name: '广东省',
      city_name: '深圳市',
      district_name: '南山区',
      created_at: '2026-12-08T08:00:00Z',
    },
    preview: true,
    note: '演示配送区域快照，不含姓名电话街道，不等于已发货。',
  }
}

export function buildDemoFavoriteAdd(productId) {
  return {
    merchant_id: '10001',
    product_id: String(productId || '1'),
    created_at: '2026-12-17T00:00:00Z',
    preview: true,
    note: '演示收藏引用写入，非正式可售目录。',
  }
}

export function buildDemoTransactionResult() {
  return {
    can_pay: false,
    payable_amount: null,
    quote_fingerprint: 'a'.repeat(64),
    confirmation_token: 'b'.repeat(64),
    preview: true,
    note: '演示交易草稿结果，不可支付。',
  }
}
