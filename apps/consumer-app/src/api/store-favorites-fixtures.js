/**
 * 店铺收藏列表 UI 预览。
 * 店铺快照、可访问状态、分页由本接口显式下发；
 * 取消收藏 ≠ 删除店铺；与 B12-01 店铺首页收藏状态同源同步；preview=true。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildSeedItems() {
  return [
    {
      favorite_id: 'sfav-001',
      store_id: 'fixture-store-life',
      name: '优选生活馆',
      summary: '家居日用 · 店铺信息示例',
      logo_url: '',
      accessible: true,
      accessibility: 'open',
      accessibility_label: '',
      favorited: true,
      favorited_label: '已收藏',
      visit: {
        available: true,
        label: '进入店铺',
        path: '/pages/store/index?id=fixture-store-life',
        message: '',
      },
      preview: true,
    },
    {
      favorite_id: 'sfav-002',
      store_id: 'fixture-store-fresh',
      name: '四季生鲜店',
      summary: '食品生鲜 · 店铺信息示例',
      logo_url: '',
      accessible: true,
      accessibility: 'open',
      accessibility_label: '',
      favorited: true,
      favorited_label: '已收藏',
      visit: {
        available: true,
        label: '进入店铺',
        path: '/pages/store/index?id=fixture-store-fresh',
        message: '',
      },
      preview: true,
    },
    {
      favorite_id: 'sfav-003',
      store_id: 'fixture-store-closed',
      name: '简约家居馆',
      summary: '店铺暂不可访问',
      logo_url: '',
      accessible: false,
      accessibility: 'closed',
      accessibility_label: '暂不可访问',
      favorited: true,
      favorited_label: '已收藏',
      visit: {
        available: false,
        label: '暂不可访问',
        path: '',
        message: '该店铺当前不可访问',
      },
      preview: true,
    },
  ]
}

let storeFavoritesState = null

export function resetStoreFavoritesFixtureState() {
  storeFavoritesState = clone(buildSeedItems())
  return storeFavoritesState
}

function ensureStoreFavorites() {
  if (!storeFavoritesState) resetStoreFavoritesFixtureState()
  return storeFavoritesState
}

/**
 * @param {{ page?: number, pageSize?: number, unavailable?: boolean, empty?: boolean }} [options]
 */
export function buildStoreFavoritesList({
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
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      summary_label: '',
      manage_supported: false,
      batch_remove_supported: false,
      error: {
        title: '店铺收藏加载失败',
        description: '请检查网络后重试',
        retryable: true,
      },
      note: '店铺收藏接口暂不可用（UI 预览态），禁止伪造店铺收藏。',
    }
  }

  if (empty) {
    return {
      contract_ready: true,
      query_ok: true,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      summary_label: '共 0 家店铺',
      manage_supported: true,
      batch_remove_supported: true,
      empty: {
        title: '暂无收藏店铺',
        description: '收藏喜欢的店铺，方便下次查看',
        action_label: '去商城',
        action_path: '/pages/mall/index',
      },
      note: '本地 UI 预览：当前无收藏店铺。',
    }
  }

  const all = ensureStoreFavorites()
  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 20))
  const offset = (safePage - 1) * safeSize
  const slice = all.slice(offset, offset + safeSize)

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    items: slice.map((item) => clone(item)),
    page: safePage,
    page_size: safeSize,
    total: all.length,
    has_more: offset + slice.length < all.length,
    summary_label: `共 ${all.length} 家店铺`,
    manage_supported: true,
    batch_remove_supported: true,
    empty: all.length === 0
      ? {
          title: '暂无收藏店铺',
          description: '收藏喜欢的店铺，方便下次查看',
          action_label: '去商城',
          action_path: '/pages/mall/index',
        }
      : null,
    note: '设计示例 · 非正式店铺收藏数据',
  }
}

/** 是否已收藏（供 B12-01 店铺首页同源读取） */
export function isStoreFavorited(storeId) {
  const id = String(storeId || '').trim()
  if (!id) return false
  return ensureStoreFavorites().some((item) => item.store_id === id && item.favorited !== false)
}

export function getStoreFavoriteRecord(storeId) {
  const id = String(storeId || '').trim()
  if (!id) return null
  return ensureStoreFavorites().find((item) => item.store_id === id) || null
}

/**
 * 店铺首页收藏/取消：与列表同源状态；失败不伪造成功。
 * @param {{
 *   store_id?: string,
 *   favorited?: boolean,
 *   name?: string,
 *   summary?: string,
 *   logo_url?: string,
 *   forceFail?: boolean,
 *   unauthorized?: boolean,
 * }} payload
 */
export function toggleStoreFavorite(payload = {}) {
  if (payload?.unauthorized) {
    const err = new Error('请先登录后再收藏店铺')
    err.status = 401
    err.code = 'UNAUTHENTICATED'
    throw err
  }
  if (payload?.forceFail) {
    const err = new Error('收藏操作失败，请稍后重试')
    err.status = 502
    err.code = 'FAVORITE_FAILED'
    throw err
  }

  const storeId = String(payload?.store_id || '').trim()
  if (!storeId) {
    const err = new Error('缺少店铺 ID')
    err.status = 422
    err.code = 'VALIDATION_ERROR'
    throw err
  }

  const all = ensureStoreFavorites()
  const existing = all.find((item) => item.store_id === storeId)
  const wantFavorited = payload?.favorited == null
    ? !existing
    : Boolean(payload.favorited)

  if (!wantFavorited) {
    if (!existing) {
      return {
        confirmed: true,
        favorited: false,
        store_id: storeId,
        favorite_id: null,
        message: '当前未收藏该店铺',
        preview: true,
        policy_confirmed: false,
        source: 'ui_fixture',
      }
    }
    const idx = all.findIndex((item) => item.store_id === storeId)
    const removed = all.splice(idx, 1)[0]
    return {
      confirmed: true,
      favorited: false,
      store_id: storeId,
      favorite_id: removed.favorite_id,
      message: '已取消收藏',
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
    }
  }

  if (existing) {
    existing.favorited = true
    existing.favorited_label = '已收藏'
    return {
      confirmed: true,
      favorited: true,
      store_id: storeId,
      favorite_id: existing.favorite_id,
      message: '已收藏',
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
    }
  }

  const row = {
    favorite_id: `sfav-${Date.now()}`,
    store_id: storeId,
    name: String(payload?.name || '店铺').trim() || '店铺',
    summary: String(payload?.summary || '').trim(),
    logo_url: String(payload?.logo_url || ''),
    accessible: true,
    accessibility: 'open',
    accessibility_label: '',
    favorited: true,
    favorited_label: '已收藏',
    visit: {
      available: true,
      label: '进入店铺',
      path: `/pages/store/index?id=${encodeURIComponent(storeId)}`,
      message: '',
    },
    preview: true,
  }
  all.unshift(row)
  return {
    confirmed: true,
    favorited: true,
    store_id: storeId,
    favorite_id: row.favorite_id,
    message: '已收藏',
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
  }
}

/**
 * 取消店铺收藏：仅移除收藏关系，不删除店铺或商品。
 * @param {{ favorite_ids?: string[] }} payload
 */
export function removeStoreFavorites(payload = {}) {
  const ids = Array.isArray(payload?.favorite_ids)
    ? payload.favorite_ids.map(String).filter(Boolean)
    : []

  if (!ids.length) {
    const error = new Error('请选择要取消收藏的店铺')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  const all = ensureStoreFavorites()
  const results = []
  const removed = []

  for (const id of ids) {
    const index = all.findIndex((item) => item.favorite_id === id)
    if (index < 0) {
      results.push({
        favorite_id: id,
        removed: false,
        message: '该收藏不存在或已取消',
      })
      continue
    }
    all.splice(index, 1)
    removed.push(id)
    results.push({
      favorite_id: id,
      removed: true,
      message: '已取消收藏',
    })
  }

  const failed = results.filter((item) => !item.removed)
  return {
    accepted: removed.length > 0,
    confirmed: failed.length === 0 && removed.length > 0,
    removed_ids: removed,
    failed_ids: failed.map((item) => item.favorite_id),
    results,
    message: failed.length
      ? `已取消 ${removed.length} 家，${failed.length} 家失败已保留`
      : (removed.length ? `已取消 ${removed.length} 家店铺收藏` : '取消收藏未完成'),
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
  }
}
