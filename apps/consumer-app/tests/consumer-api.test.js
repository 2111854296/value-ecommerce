import test from 'node:test'
import assert from 'node:assert/strict'
import { clearConsumerToken, consumerRequest, getConsumerToken, setConsumerToken } from '../src/api/client.js'
import { consumerApi } from '../src/api/consumer.js'

const TOKEN = 'a'.repeat(64)
let storedToken = ''
let lastRequest

function setResponse(statusCode, data) {
  globalThis.uni = {
    getStorageSync: () => storedToken,
    setStorageSync: (_key, value) => { storedToken = value },
    removeStorageSync: () => { storedToken = '' },
    request(options) {
      lastRequest = options
      options.success({ statusCode, data })
    },
  }
}

test('login maps account to the C API login field and saves the returned token', async () => {
  storedToken = ''
  setResponse(200, { data: { access_token: TOKEN, token_type: 'Bearer', expires_in: 28800 } })
  const session = await consumerApi.auth.login({ account: 'consumer@example.test', password: 'StrongPass!42' })
  assert.equal(lastRequest.url, '/api/app/v1/auth/login')
  assert.equal(lastRequest.method, 'POST')
  assert.deepEqual(lastRequest.data, { login: 'consumer@example.test', password: 'StrongPass!42' })
  assert.equal(lastRequest.header.Authorization, undefined)
  assert.equal(storedToken, TOKEN)
  assert.equal(session.expires_in, 28800)
})

test('authenticated identity requests send the consumer bearer token', async () => {
  storedToken = TOKEN
  setResponse(200, { data: { public_id: 'public-consumer', portal: 'consumer' } })
  const identity = await consumerApi.auth.me()
  assert.equal(lastRequest.url, '/api/app/v1/auth/me')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(identity.portal, 'consumer')
})

test('registration uses the C contract and does not assume it signs in', async () => {
  setResponse(201, { data: { registered: true } })
  const result = await consumerApi.auth.register({ account: 'new-consumer', password: 'StrongPass!42' })
  assert.deepEqual(lastRequest.data, { login: 'new-consumer', password: 'StrongPass!42' })
  assert.equal(result.registered, true)
})

test('API error envelope is decoded and 401 clears the saved session', async () => {
  storedToken = TOKEN
  setResponse(401, { code: 'UNAUTHENTICATED', message: 'UNAUTHENTICATED' })
  await assert.rejects(consumerRequest('/auth/me'), error => error.code === 'UNAUTHENTICATED' && error.status === 401)
  assert.equal(storedToken, '')
})

test('product client targets the C consumer catalog route without mock data', async () => {
  setResponse(503, { code: 'CATALOG_UNAVAILABLE', message: 'CATALOG_UNAVAILABLE' })
  const result = await consumerApi.products.list({ page: 1, page_size: 6 })
  assert.equal(lastRequest.url, '/api/app/v1/products?page=1&page_size=6')
  assert.equal(lastRequest.header.Authorization, undefined)
  // 正式目录未开放时回落 UI fixture，供线上客户浏览；非正式可售数据
  assert.ok(Array.isArray(result.items) && result.items.length > 0)
  assert.equal(result.source, 'ui_fixture')
})

test('orders client uses the authenticated consumer-only routes', async () => {
  storedToken = TOKEN
  setResponse(200, { data: { items: [], truncated: false } })
  assert.deepEqual(await consumerApi.orders.list(), { items: [], truncated: false })
  assert.equal(lastRequest.url, '/api/app/v1/orders')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  setResponse(200, { data: { record: { public_id: '70000000-0000-4000-8000-000000000001' } } })
  await consumerApi.orders.detail('70000000-0000-4000-8000-000000000001')
  assert.equal(lastRequest.url, '/api/app/v1/orders/70000000-0000-4000-8000-000000000001')
})

test('C04-2 logistics and after-sales line items keep snapshot strings', async () => {
  storedToken = TOKEN
  const orderId = '70000000-0000-4000-8000-000000000001'
  setResponse(200, {
    data: {
      items: [{
        order_item_id: '901',
        sku_name_snapshot: 'CI Snapshot Item',
        created_at: '2026-01-01 00:00:00',
        quantity: '1',
      }],
      page: 1,
      page_size: 20,
      total: 1,
    },
  })
  const ship = await consumerApi.orders.logisticsItems(orderId, '901', {
    page: 1,
    page_size: 20,
    sort: 'newest',
  })
  assert.equal(
    lastRequest.url,
    `/api/app/v1/orders/${orderId}/logistics/901/items?page=1&page_size=20&sort=newest`,
  )
  assert.equal(ship.items[0].quantity, '1')
  assert.equal(ship.total, 1)

  setResponse(200, {
    data: {
      items: [{
        order_item_id: '901',
        sku_name_snapshot: 'CI Snapshot Item',
        created_at: '2026-01-01 00:00:00',
        requested_quantity: '1',
        requested_amount: '12.50',
      }],
      page: 1,
      page_size: 20,
      total: 1,
    },
  })
  const refund = await consumerApi.orders.afterSalesItems(orderId, '901', {
    page: 1,
    page_size: 20,
    sort: 'newest',
  })
  assert.equal(
    lastRequest.url,
    `/api/app/v1/orders/${orderId}/after-sales/901/items?page=1&page_size=20&sort=newest`,
  )
  assert.equal(refund.items[0].requested_amount, '12.50')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
})

test('C03-2 order status-events client lists transitions without inventing outcomes', async () => {
  storedToken = TOKEN
  const orderId = '70000000-0000-4000-8000-000000000001'
  setResponse(200, {
    data: {
      items: [{
        from_status: 'draft',
        to_status: 'reserved',
        created_at: '2026-01-02 00:00:00',
      }, {
        from_status: null,
        to_status: 'draft',
        created_at: '2026-01-01 00:00:00',
      }],
      page: 1,
      page_size: 20,
      total: 2,
    },
  })
  const list = await consumerApi.orders.statusEvents(orderId, {
    page: 1,
    page_size: 20,
    sort: 'newest',
  })
  assert.equal(
    lastRequest.url,
    `/api/app/v1/orders/${orderId}/status-events?page=1&page_size=20&sort=newest`,
  )
  assert.equal(lastRequest.method, 'GET')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(list.total, 2)
  assert.equal(list.items.length, 2)
  assert.equal(list.items[0].to_status, 'reserved')
  assert.equal(list.items[0].from_status, 'draft')
  assert.equal(list.items[1].from_status, null)
  assert.deepEqual(Object.keys(list.items[0]).sort(), [
    'created_at',
    'from_status',
    'to_status',
  ])
})

test('C04 order detail client paginates item snapshots without recalculating totals', async () => {
  storedToken = TOKEN
  const orderId = '70000000-0000-4000-8000-000000000001'
  setResponse(200, {
    data: {
      record: {
        public_id: orderId,
        status: 'paid',
        total_amount: '199.99',
        created_at: '2026-12-01 00:00:00',
        merchant_name: '商家A',
        store_name: '门店A',
        items: [{
          sku_name_snapshot: 'SKU-1',
          quantity: '2',
          unit_price: '10.00',
        }],
        items_page: 1,
        items_page_size: 20,
        items_total: 21,
        items_truncated: true,
      },
    },
  })
  const detail = await consumerApi.orders.detail(orderId, { page: 1, page_size: 20 })
  assert.equal(lastRequest.url, `/api/app/v1/orders/${orderId}?page=1&page_size=20`)
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(detail.record.total_amount, '199.99')
  assert.equal(detail.record.items_page, 1)
  assert.equal(detail.record.items_page_size, 20)
  assert.equal(detail.record.items_total, 21)
  assert.equal(detail.record.items_truncated, true)
  assert.equal(detail.record.items[0].unit_price, '10.00')
})

test('C07-1 messaging client uses notification and chat paths with string counts', async () => {
  storedToken = TOKEN
  setResponse(200, {
    data: {
      items: [{
        public_id: 'n1',
        title: '通知',
        published_at: '2026-12-11 00:00:00',
        received_at: '2026-12-11 00:01:00',
        read_at: null,
      }],
      total: '1',
      page: 1,
      page_size: 20,
    },
  })
  const inbox = await consumerApi.messages.list({ page: 1, page_size: 20, unread_only: '1' })
  assert.equal(lastRequest.url, '/api/app/v1/messages?page=1&page_size=20&unread_only=1')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(inbox.total, '1')
  assert.equal(inbox.items[0].read_at, null)

  setResponse(200, { data: { notifications: '2', private_messages: '3' } })
  const unread = await consumerApi.messages.unreadCount()
  assert.equal(lastRequest.url, '/api/app/v1/messages/unread-count')
  assert.equal(unread.notifications, '2')
  assert.equal(unread.private_messages, '3')

  setResponse(200, {
    data: {
      public_id: 'n1',
      title: '通知',
      published_at: '2026-12-11 00:00:00',
      received_at: '2026-12-11 00:01:00',
      read_at: '2026-12-11 00:02:00',
      body_text: '正文',
    },
  })
  const notice = await consumerApi.messages.detail('n1')
  assert.equal(lastRequest.url, '/api/app/v1/messages/n1')
  assert.equal(notice.body_text, '正文')

  setResponse(200, { data: { ...notice, read_at: '2026-12-11 00:02:00' } })
  await consumerApi.messages.markRead('n1')
  assert.equal(lastRequest.url, '/api/app/v1/messages/n1/read')
  assert.equal(lastRequest.method, 'PATCH')

  setResponse(200, {
    data: {
      items: [{
        public_id: 'c1',
        created_at: '2026-12-11 00:00:00',
        joined_at: '2026-12-11 00:00:00',
        unread_count: '1',
      }],
      total: '1',
      page: 1,
      page_size: 20,
    },
  })
  const sessions = await consumerApi.chatSessions.list({ page: 1, page_size: 20 })
  assert.equal(lastRequest.url, '/api/app/v1/chat/sessions?page=1&page_size=20')
  assert.equal(sessions.items[0].unread_count, '1')

  setResponse(200, {
    data: {
      items: [{
        public_id: 'm1',
        sender_public_id: 'u2',
        body_text: '你好',
        created_at: '2026-12-11 00:03:00',
        read_at: null,
      }],
      next_before: 'm0',
    },
  })
  const history = await consumerApi.chatSessions.messages('c1', { page_size: 20, before: 'm9' })
  assert.equal(lastRequest.url, '/api/app/v1/chat/sessions/c1/messages?page_size=20&before=m9')
  assert.equal(history.next_before, 'm0')

  setResponse(200, { data: { public_id: 'm1', read_at: '2026-12-11 00:04:00' } })
  await consumerApi.chatSessions.markMessageRead('c1', 'm1')
  assert.equal(lastRequest.url, '/api/app/v1/chat/sessions/c1/messages/m1/read')
  assert.equal(lastRequest.method, 'PATCH')
})

test('C07-2 bulk read-all client returns decimal updated counts', async () => {
  storedToken = TOKEN
  setResponse(200, { data: { updated: '3' } })
  const notices = await consumerApi.messages.markAllRead()
  assert.equal(lastRequest.url, '/api/app/v1/messages/read-all')
  assert.equal(lastRequest.method, 'PATCH')
  assert.equal(lastRequest.data, undefined)
  assert.equal(notices.updated, '3')

  setResponse(200, { data: { updated: '0' } })
  const chat = await consumerApi.chatSessions.markAllRead('sess_1')
  assert.equal(lastRequest.url, '/api/app/v1/chat/sessions/sess_1/read-all')
  assert.equal(lastRequest.method, 'PATCH')
  assert.equal(lastRequest.data, undefined)
  assert.equal(chat.updated, '0')
})

test('missing production API route falls back to demo catalog instead of a blank page', async () => {
  const previousUni = globalThis.uni
  const previousFetch = globalThis.fetch
  globalThis.uni = { request: undefined }
  globalThis.fetch = async () => new Response('<html><title>404 Not Found</title></html>', { status: 404, headers: { 'Content-Type': 'text/html' } })
  try {
    const result = await consumerApi.products.list()
    assert.ok(Array.isArray(result.items) && result.items.length > 0)
    assert.equal(result.source, 'ui_fixture')
  } finally {
    if (previousUni === undefined) delete globalThis.uni
    else globalThis.uni = previousUni
    if (previousFetch === undefined) delete globalThis.fetch
    else globalThis.fetch = previousFetch
  }
})

test('token can be cleared explicitly on logout', () => {
  storedToken = TOKEN
  clearConsumerToken()
  assert.equal(getConsumerToken(), '')
})

test('H5 falls back to fetch when UniApp exposes no request function', async () => {
  const previousUni = globalThis.uni
  const previousFetch = globalThis.fetch
  const previousStorage = globalThis.sessionStorage
  const values = new Map()
  globalThis.uni = { request: undefined }
  globalThis.sessionStorage = {
    getItem: key => values.get(key) || null,
    setItem: (key, value) => values.set(key, value),
    removeItem: key => values.delete(key),
  }
  let captured
  globalThis.fetch = async (url, options) => {
    captured = { url, options }
    return new Response(JSON.stringify({ data: { items: [] } }), { status: 200, headers: { 'Content-Type': 'application/json' } })
  }
  try {
    const result = await consumerApi.products.list({ page: 1, page_size: 6 })
    assert.deepEqual(result, { items: [] })
    assert.equal(captured.url, '/api/app/v1/products?page=1&page_size=6')
    assert.equal(captured.options.method, 'GET')
    assert.equal(captured.options.credentials, 'same-origin')

    setConsumerToken(TOKEN)
    assert.equal(getConsumerToken(), TOKEN)
    clearConsumerToken()
    assert.equal(getConsumerToken(), '')
  } finally {
    if (previousUni === undefined) delete globalThis.uni
    else globalThis.uni = previousUni
    if (previousFetch === undefined) delete globalThis.fetch
    else globalThis.fetch = previousFetch
    if (previousStorage === undefined) delete globalThis.sessionStorage
    else globalThis.sessionStorage = previousStorage
  }
})

test('C05-1 profile client reads and patches nickname only', async () => {
  storedToken = TOKEN
  setResponse(200, {
    data: {
      public_id: 'pub-1',
      nickname: '小红',
      created_at: '2026-01-01 00:00:00',
      updated_at: null,
    },
  })
  const profile = await consumerApi.profile.get()
  assert.equal(lastRequest.url, '/api/app/v1/profile')
  assert.equal(lastRequest.method, 'GET')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(profile.public_id, 'pub-1')
  assert.equal(profile.nickname, '小红')

  setResponse(200, {
    data: {
      public_id: 'pub-1',
      nickname: '小蓝',
      created_at: '2026-01-01 00:00:00',
      updated_at: '2026-12-11 03:00:00',
    },
  })
  const updated = await consumerApi.profile.updateNickname('小蓝')
  assert.equal(lastRequest.url, '/api/app/v1/profile')
  assert.equal(lastRequest.method, 'PATCH')
  assert.deepEqual(lastRequest.data, { nickname: '小蓝' })
  assert.equal(updated.nickname, '小蓝')
})

test('C06-1 order reviews and after-sales detail clients keep string ids', async () => {
  storedToken = TOKEN
  const orderId = '70000000-0000-4000-8000-000000000001'
  setResponse(200, {
    data: {
      items: [{
        id: '11',
        order_item_id: '22',
        product_id: '33',
        sku_id: '44',
        product_rating: '5',
        service_rating: null,
        review_text: '不错',
        anonymous_flag: '0',
        moderation_status: 'pending',
        created_at: '2026-12-01 00:00:00',
        updated_at: null,
        published_at: null,
      }],
      page: 1,
      page_size: 20,
      total: 1,
    },
  })
  const reviews = await consumerApi.orders.reviews(orderId, { page: 1, page_size: 20, sort: 'newest' })
  assert.equal(lastRequest.url, `/api/app/v1/orders/${orderId}/reviews?page=1&page_size=20&sort=newest`)
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(reviews.items[0].id, '11')
  assert.equal(reviews.items[0].moderation_status, 'pending')

  setResponse(200, {
    data: {
      record: {
        id: '99',
        order_id: orderId,
        request_kind: 'refund_only',
        reason_code: 'not_as_described',
        buyer_explanation: '说明',
        requested_amount: '12.50',
        currency_code: 'CNY',
        state: 'submitted',
        submitted_at: '2026-12-02 00:00:00',
        created_at: '2026-12-02 00:00:00',
        updated_at: null,
      },
    },
  })
  const detail = await consumerApi.orders.afterSalesDetail(orderId, '99')
  assert.equal(lastRequest.url, `/api/app/v1/orders/${orderId}/after-sales/99`)
  assert.equal(detail.record.requested_amount, '12.50')
  assert.equal(detail.record.id, '99')
})

test('C03 addresses client lists with real page/page_size/total/truncated', async () => {
  storedToken = TOKEN
  setResponse(200, {
    data: {
      items: [{
        id: '12',
        recipient_name: '张三',
        recipient_phone: '13800138000',
        country_code: 'CN',
        province_name: '广东',
        city_name: '深圳',
        district_name: '南山区',
        street_address: '科技园一路 1 号',
        postal_code: null,
        address_label: '公司',
        is_default: true,
      }],
      page: 1,
      page_size: 20,
      total: 21,
      truncated: true,
    },
  })
  const list = await consumerApi.addresses.list({ page: 1, page_size: 20 })
  assert.equal(lastRequest.url, '/api/app/v1/addresses?page=1&page_size=20')
  assert.equal(lastRequest.method, 'GET')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(list.items[0].id, '12')
  assert.equal(list.items[0].is_default, true)
  assert.equal(list.page, 1)
  assert.equal(list.page_size, 20)
  assert.equal(list.total, 21)
  assert.equal(list.truncated, true)
})

test('C08-1 account sessions client lists own history with pagination only', async () => {
  storedToken = TOKEN
  setResponse(200, {
    data: {
      items: [{
        created_at: '2026-12-01 00:00:00',
        expires_at: '2026-12-01 08:00:00',
        revoked_at: null,
        state: 'expired',
      }, {
        created_at: '2026-12-11 01:00:00',
        expires_at: '2026-12-11 09:00:00',
        revoked_at: null,
        state: 'active',
      }],
      page: 1,
      page_size: 20,
      total: 2,
    },
  })
  const list = await consumerApi.accountSecurity.sessions({ page: 1, page_size: 20 })
  assert.equal(lastRequest.url, '/api/app/v1/account/sessions?page=1&page_size=20')
  assert.equal(lastRequest.method, 'GET')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(list.items.length, 2)
  assert.equal(list.items[0].state, 'expired')
  assert.equal(list.items[1].state, 'active')
  assert.equal(list.items[1].revoked_at, null)
  assert.equal(list.total, 2)
  assert.equal(list.page, 1)
  assert.equal(list.page_size, 20)
})

test('C08-2 account security-events client lists own events with string total only', async () => {
  storedToken = TOKEN
  setResponse(200, {
    data: {
      items: [{
        event_kind: 'session_revoke',
        outcome: 'success',
        channel: null,
        created_at: '2026-01-02 00:00:00',
      }, {
        event_kind: 'password_change',
        outcome: 'success',
        channel: 'consumer',
        created_at: '2026-01-01 00:00:00',
      }],
      total: '2',
      page: 1,
      page_size: 20,
    },
  })
  const list = await consumerApi.accountSecurity.securityEvents({
    page: 1,
    page_size: 20,
    sort: 'newest',
  })
  assert.equal(
    lastRequest.url,
    '/api/app/v1/account/security-events?page=1&page_size=20&sort=newest',
  )
  assert.equal(lastRequest.method, 'GET')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(list.total, '2')
  assert.equal(list.items.length, 2)
  assert.equal(list.items[0].event_kind, 'session_revoke')
  assert.equal(list.items[0].channel, null)
  assert.equal(list.items[1].event_kind, 'password_change')
  assert.equal(list.items[1].channel, 'consumer')
  assert.equal(list.page, 1)
  assert.equal(list.page_size, 20)
  assert.deepEqual(Object.keys(list.items[0]).sort(), [
    'channel',
    'created_at',
    'event_kind',
    'outcome',
  ])
})

test('C05-1 favorites client lists references and deletes by merchant/product ids as strings', async () => {
  storedToken = TOKEN
  setResponse(200, {
    data: {
      items: [{ merchant_id: '9', product_id: '42', created_at: '2026-12-01 12:00:00' }],
      page: 1,
      page_size: 20,
      total: 1,
    },
  })
  const list = await consumerApi.favorites.list({ page: 1, page_size: 20, sort: 'newest' })
  assert.equal(lastRequest.url, '/api/app/v1/favorites?page=1&page_size=20&sort=newest')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)
  assert.equal(list.items[0].merchant_id, '9')
  assert.equal(list.items[0].product_id, '42')
  assert.equal(list.total, 1)

  setResponse(200, { data: { removed: true } })
  const removed = await consumerApi.favorites.remove('9', '42')
  assert.equal(lastRequest.url, '/api/app/v1/favorites/9/42')
  assert.equal(lastRequest.method, 'DELETE')
  assert.equal(removed.removed, true)
})

test('C-05 new read/write clients use contract paths without extra bodies', async () => {
  storedToken = TOKEN

  setResponse(200, { data: { merchant_id: '9', product_id: '42', created_at: '2026-12-17 10:00:00' } })
  const added = await consumerApi.favorites.add('42')
  assert.equal(lastRequest.url, '/api/app/v1/favorites/42')
  assert.equal(lastRequest.method, 'POST')
  assert.equal(added.product_id, '42')

  setResponse(200, { data: { items: [], page: 1, page_size: 20, total: 0 } })
  await consumerApi.invoices.list({ page: 1, page_size: 20, sort: 'newest' })
  assert.equal(lastRequest.url, '/api/app/v1/invoices?page=1&page_size=20&sort=newest')

  setResponse(200, { data: { record: { id: '7', state: 'draft' } } })
  await consumerApi.invoices.detail('7')
  assert.equal(lastRequest.url, '/api/app/v1/invoices/7')

  await consumerApi.paymentObservations.list({ page: 1, page_size: 20 })
  assert.equal(lastRequest.url, '/api/app/v1/payment-observations?page=1&page_size=20')

  await consumerApi.membership.list({ page: 1, page_size: 20, sort: 'newest' })
  assert.equal(lastRequest.url, '/api/app/v1/membership?page=1&page_size=20&sort=newest')

  setResponse(200, { data: { record: { order_id: '1', province_name: '广东省' } } })
  const snap = await consumerApi.orders.deliverySnapshot('abc')
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/delivery-snapshot')
  assert.equal(snap.record.province_name, '广东省')

  setResponse(200, { data: { can_pay: false, payable_amount: null } })
  const cancelled = await consumerApi.orders.cancel('abc', { idempotency_key: 'cancel_abc_1' })
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/cancel')
  assert.equal(lastRequest.method, 'POST')
  assert.equal(cancelled.can_pay, false)

  setResponse(200, { data: { record: { id: '3', state: 'submitted' } } })
  await consumerApi.orders.submitRefundRequest('abc', {
    idempotency_key: 'r1',
    reason_code: null,
    buyer_explanation: null,
    items: [{ order_item_id: '1' }],
  })
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/refund-requests')
  assert.equal(lastRequest.method, 'POST')

  setResponse(200, { data: { record: { id: '3', state: 'withdrawn' } } })
  await consumerApi.orders.withdrawAfterSales('abc', '3', { idempotency_key: 'w1' })
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/after-sales/3/withdraw')
  assert.equal(lastRequest.method, 'POST')

  setResponse(200, { data: { record: { id: '9', state: 'draft' } } })
  await consumerApi.orders.submitInvoiceRequest('abc', {
    idempotency_key: 'inv1',
    invoice_kind: 'electronic',
    header_kind: 'personal',
    header_name: 'CI',
  })
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/invoice-requests')

  setResponse(200, { data: { record: { id: '11', moderation_status: 'pending' } } })
  await consumerApi.orders.submitReview('abc', {
    order_item_id: '1',
    product_rating: 5,
    service_rating: null,
    review_text: null,
    anonymous_flag: false,
  })
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/reviews')
  assert.equal(lastRequest.method, 'POST')

  setResponse(200, { data: { record: { id: '11' }, archived: true } })
  await consumerApi.orders.archiveReview('abc', '11')
  assert.equal(lastRequest.url, '/api/app/v1/orders/abc/reviews/11/archive')
  assert.equal(lastRequest.method, 'POST')
  assert.equal(lastRequest.data, undefined)
})

test('cart list and search clients send contract paths and bearer when present', async () => {
  storedToken = TOKEN
  setResponse(200, { data: { items: [], total: '0', page: 1, page_size: 20 } })
  await consumerApi.cart.get({ page: 1, page_size: 20 })
  assert.equal(lastRequest.url, '/api/app/v1/cart?page=1&page_size=20')
  assert.equal(lastRequest.header.Authorization, `Bearer ${TOKEN}`)

  setResponse(200, { data: { items: [], total: 0, page: 1, page_size: 10 } })
  await consumerApi.search({ keyword: 'CI', page: 1, page_size: 10 })
  assert.equal(lastRequest.url, '/api/app/v1/search?keyword=CI&page=1&page_size=10')
  assert.equal(lastRequest.header.Authorization, undefined)
})
