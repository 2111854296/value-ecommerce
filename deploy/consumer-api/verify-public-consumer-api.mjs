import assert from 'node:assert/strict'
import { writeFile, mkdir } from 'node:fs/promises'
import { join } from 'node:path'

const base = 'https://b.aikissgo.com'
const evidence = process.env.EVIDENCE || ''
if (evidence) await mkdir(evidence, { recursive: true })

async function probe(path, { method = 'GET', expectStatus, expectJson } = {}) {
  const response = await fetch(base + path, {
    method,
    headers: { Accept: 'application/json', 'Cache-Control': 'no-cache' },
  })
  const text = await response.text()
  let json = null
  try { json = text ? JSON.parse(text) : null } catch { /* keep raw */ }
  assert.equal(response.status, expectStatus, `${method} ${path} status`)
  if (expectJson) expectJson(json, text)
  return { status: response.status, json, text }
}

const results = {}
results.adminHealth = await probe('/api/v1/health', { expectStatus: 200 })
results.consumerHealth = await probe('/api/app/v1/health', {
  expectStatus: 200,
  expectJson(json) {
    assert.equal(json?.data?.status, 'ok')
    assert.equal(json?.data?.service, 'consumer-api')
  },
})
results.adminUsers = await probe('/api/v1/admin/users', { expectStatus: 401 })
results.consumerMe = await probe('/api/app/v1/auth/me', {
  expectStatus: 503,
  expectJson(json) {
    assert.equal(json?.code, 'CAPABILITY_DISABLED')
  },
})
results.products = await probe('/api/app/v1/products', {
  expectStatus: 503,
  expectJson(json) {
    assert.equal(json?.code, 'CAPABILITY_DISABLED')
  },
})

if (evidence) {
  await writeFile(join(evidence, 'public-consumer-api.json'), JSON.stringify(results, null, 2))
}
console.log('Public consumer API verification passed; admin API preserved; auth and catalog remain capability-gated.')
