/**
 * 商品收藏列表 UI 预览。
 * 商品快照、价格、可售状态、分页均由本接口显式下发；
 * 取消收藏 ≠ 删除商品；无批量原子成功时按逐项结果返回；preview=true 非正式收藏。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildSeedItems() {
  return [
    {
      favorite_id: 'fav-001',
      product_id: 'fixture-apple',
      name: '精选日用收纳盒',
      summary: '简约家居 · 标准款',
      cover_url: '/static/demo/apple.jpg',
      display_price: '¥29.90',
      price_value: 29.9,
      purchasable: true,
      availability: 'available',
      availability_label: '',
      availability_hint: '',
      favorited: true,
      preview: true,
    },
    {
      favorite_id: 'fav-002',
      product_id: 'fixture-detergent',
      name: '便携保温杯',
      summary: '日常用品 · 500mL',
      cover_url: '/static/mall/product-detergent.png',
      display_price: '¥59.00',
      price_value: 59,
      purchasable: true,
      availability: 'available',
      availability_label: '',
      availability_hint: '',
      favorited: true,
      preview: true,
    },
    {
      favorite_id: 'fav-003',
      product_id: 'fixture-towel',
      name: '棉质柔软毛巾',
      summary: '日用百货',
      cover_url: '/static/home/preview/p2-bed.jpg',
      // 不可售：不展示虚构可购价格
      display_price: null,
      price_value: null,
      purchasable: false,
      availability: 'unavailable',
      availability_label: '商品暂不可用',
      availability_hint: '暂不可购买',
      favorited: true,
      preview: true,
    },
  ]
}

let favoritesState = null

export function resetFavoritesFixtureState() {
  favoritesState = clone(buildSeedItems())
  return favoritesState
}

function ensureFavorites() {
  if (!favoritesState) resetFavoritesFixtureState()
  return favoritesState
}

/**
 * @param {{ page?: number, pageSize?: number, unavailable?: boolean, empty?: boolean }} [options]
 */
export function buildFavoritesList({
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
        title: '收藏加载失败',
        description: '请检查网络后重试',
        retryable: true,
      },
      note: '商品收藏接口暂不可用（UI 预览态），禁止伪造收藏数据。',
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
      summary_label: '共 0 件商品',
      manage_supported: true,
      batch_remove_supported: true,
      empty: {
        title: '暂无收藏商品',
        description: '喜欢的商品可以收藏起来',
        action_label: '去商城',
        action_path: '/pages/mall/index',
      },
      note: '本地 UI 预览：当前无收藏商品。',
    }
  }

  const all = ensureFavorites()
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
    summary_label: `共 ${all.length} 件商品`,
    manage_supported: true,
    // 预览：支持按 favorite_id 逐项取消并返回分项结果，非正式原子批量事务
    batch_remove_supported: true,
    empty: all.length === 0
      ? {
          title: '暂无收藏商品',
          description: '喜欢的商品可以收藏起来',
          action_label: '去商城',
          action_path: '/pages/mall/index',
        }
      : null,
    note: '设计示例 · 非正式收藏数据',
  }
}

/**
 * 取消收藏：仅移除收藏关系，不删除商品。
 * @param {{ favorite_ids?: string[] }} payload
 */
export function removeFavorites(payload = {}) {
  const ids = Array.isArray(payload?.favorite_ids)
    ? payload.favorite_ids.map(String).filter(Boolean)
    : []

  if (!ids.length) {
    const error = new Error('请选择要取消收藏的商品')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  const all = ensureFavorites()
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
    // 预览：不调用商品删除；仅从收藏列表移除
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
      ? `已取消 ${removed.length} 件，${failed.length} 件失败已保留`
      : (removed.length ? `已取消 ${removed.length} 件收藏` : '取消收藏未完成'),
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
  }
}
