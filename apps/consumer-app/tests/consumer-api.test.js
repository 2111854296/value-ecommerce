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
  await assert.rejects(consumerApi.products.list({ page: 1, page_size: 6 }), error => error.code === 'CATALOG_UNAVAILABLE')
  assert.equal(lastRequest.url, '/api/app/v1/products?page=1&page_size=6')
  assert.equal(lastRequest.header.Authorization, undefined)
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

test('missing production API route is reported as unavailable, not as a browser error', async () => {
  const previousUni = globalThis.uni
  const previousFetch = globalThis.fetch
  globalThis.uni = { request: undefined }
  globalThis.fetch = async () => new Response('<html><title>404 Not Found</title></html>', { status: 404, headers: { 'Content-Type': 'text/html' } })
  try {
    await assert.rejects(consumerApi.products.list(), error => error.status === 404 && error.message === '消费者服务尚未部署该接口。')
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
