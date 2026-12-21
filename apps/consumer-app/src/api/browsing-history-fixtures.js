/**
 * 浏览记录列表 UI 预览。
 * 日期分组标签、商品快照、价格、可访问状态由本接口显式下发；
 * 删除记录 ≠ 删除商品/收藏/订单；不定义保留期限；preview=true。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildSeedItems() {
  return [
    {
      history_id: 'bh-001',
      product_id: 'fixture-cleaner',
      name: '日用清洁套装',
      summary: '家居日用 · 商品示例',
      cover_url: '',
      display_price: '¥39.90',
      price_value: 39.9,
      accessible: true,
      accessibility: 'available',
      accessibility_label: '',
      browsed_at: '2026-12-10T10:20:00+08:00',
      group_key: '2026-12-10',
      group_label: '今天',
      preview: true,
    },
    {
      history_id: 'bh-002',
      product_id: 'fixture-towel',
      name: '柔软纯棉毛巾',
      summary: '品质好物 · 商品示例',
      cover_url: '',
      display_price: '¥19.90',
      price_value: 19.9,
      accessible: true,
      accessibility: 'available',
      accessibility_label: '',
      browsed_at: '2026-12-10T09:05:00+08:00',
      group_key: '2026-12-10',
      group_label: '今天',
      preview: true,
    },
    {
      history_id: 'bh-003',
      product_id: 'fixture-thermos',
      name: '便携保温杯',
      summary: '商品暂不可访问',
      cover_url: '',
      display_price: null,
      price_value: null,
      accessible: false,
      accessibility: 'unavailable',
      accessibility_label: '暂不可访问',
      browsed_at: '2026-12-09T18:40:00+08:00',
      group_key: '2026-12-09',
      group_label: '昨天',
      preview: true,
    },
  ]
}

let browsingHistoryState = null

export function resetBrowsingHistoryFixtureState() {
  browsingHistoryState = clone(buildSeedItems())
  return browsingHistoryState
}

function ensureBrowsingHistory() {
  if (!browsingHistoryState) resetBrowsingHistoryFixtureState()
  return browsingHistoryState
}

function buildGroups(items) {
  const order = []
  const map = new Map()
  for (const item of items) {
    const key = item.group_key || 'unknown'
    if (!map.has(key)) {
      map.set(key, {
        group_key: key,
        label: item.group_label || key,
        items: [],
      })
      order.push(key)
    }
    map.get(key).items.push(clone(item))
  }
  return order.map((key) => {
    const group = map.get(key)
    return {
      ...group,
      count: group.items.length,
      count_label: `${group.items.length}件`,
    }
  })
}

/**
 * @param {{ page?: number, pageSize?: number, unavailable?: boolean, empty?: boolean }} [options]
 */
export function buildBrowsingHistoryList({
  page = 1,
  pageSize = 20,
  unavailable = false,
  empty = false,
} = {}) {
  if (unavailable) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      groups: [],
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      summary_label: '最近浏览',
      manage_supported: false,
      batch_delete_supported: false,
      error: {
        title: '浏览记录加载失败',
        description: '请检查网络后重试',
        retryable: true,
      },
      note: '浏览记录接口暂不可用（UI 预览态），禁止伪造浏览记录。',
    }
  }

  if (empty) {
    return {
      contract_ready: true,
      query_ok: true,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      groups: [],
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      summary_label: '最近浏览',
      manage_supported: true,
      batch_delete_supported: true,
      empty: {
        title: '暂无浏览记录',
        description: '去商城发现喜欢的商品',
        action_label: '去商城',
        action_path: '/pages/mall/index',
      },
      note: '本地 UI 预览：当前无浏览记录。',
    }
  }

  const all = ensureBrowsingHistory()
  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 20))
  const offset = (safePage - 1) * safeSize
  const slice = all.slice(offset, offset + safeSize)
  const groups = buildGroups(slice)

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    groups,
    items: slice.map((item) => clone(item)),
    page: safePage,
    page_size: safeSize,
    total: all.length,
    has_more: offset + slice.length < all.length,
    summary_label: '最近浏览',
    manage_supported: true,
    batch_delete_supported: true,
    empty: all.length === 0
      ? {
          title: '暂无浏览记录',
          description: '去商城发现喜欢的商品',
          action_label: '去商城',
          action_path: '/pages/mall/index',
        }
      : null,
    note: '设计示例 · 非正式浏览记录数据',
  }
}

/**
 * 删除浏览记录：仅移除记录，不影响商品、收藏或订单。
 * @param {{ history_ids?: string[] }} payload
 */
export function deleteBrowsingHistory(payload = {}) {
  const ids = Array.isArray(payload?.history_ids)
    ? payload.history_ids.map(String).filter(Boolean)
    : []

  if (!ids.length) {
    const error = new Error('请选择要删除的浏览记录')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  const all = ensureBrowsingHistory()
  const results = []
  const removed = []

  for (const id of ids) {
    const index = all.findIndex((item) => item.history_id === id)
    if (index < 0) {
      results.push({
        history_id: id,
        deleted: false,
        message: '该记录不存在或已删除',
      })
      continue
    }
    all.splice(index, 1)
    removed.push(id)
    results.push({
      history_id: id,
      deleted: true,
      message: '已删除记录',
    })
  }

  const failed = results.filter((item) => !item.deleted)
  return {
    accepted: removed.length > 0,
    confirmed: failed.length === 0 && removed.length > 0,
    deleted_ids: removed,
    failed_ids: failed.map((item) => item.history_id),
    results,
    message: failed.length
      ? `已删除 ${removed.length} 条，${failed.length} 条失败已保留`
      : (removed.length ? `已删除 ${removed.length} 条浏览记录` : '删除记录未完成'),
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
  }
}
