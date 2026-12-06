import test from 'node:test'
import assert from 'node:assert/strict'
import { clearConsumerToken, consumerRequest, getConsumerToken } from '../src/api/client.js'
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

test('token can be cleared explicitly on logout', () => {
  storedToken = TOKEN
  clearConsumerToken()
  assert.equal(getConsumerToken(), '')
})
