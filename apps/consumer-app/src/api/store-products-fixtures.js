/**
 * 店铺商品列表 UI 预览。
 * 分类/排序/搜索/分页由本接口显式下发；preview=true。
 * 不伪造销量、库存；未支持的筛选不得伪造结果。
 */

import { resolveStoreCategoryFilterIds } from './store-categories-fixtures.js'

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const CATEGORIES = [
  { key: 'all', label: '全部' },
  { key: 'new', label: '新品' },
  { key: 'food', label: '食品' },
  { key: 'home', label: '家居' },
]

const SORT_OPTIONS = [
  { key: 'comprehensive', label: '综合' },
  { key: 'new', label: '新品' },
  { key: 'price', label: '价格', toggle: true },
]

const OWNED_STORES = new Set(['fixture-store-life', 'fixture-store-fresh'])

function buildCatalog(storeId) {
  if (storeId === 'fixture-store-life') {
    return [
      {
        product_id: 'sp-life-cup',
        name: '简约陶瓷杯',
        display_price: '¥29.90',
        price_value: 29.9,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-kitchen'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-towel' },
      },
      {
        product_id: 'sp-life-towel',
        name: '柔软棉质毛巾',
        display_price: '¥39.00',
        price_value: 39,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-textile'],
        is_new: false,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-tissue' },
      },
      {
        product_id: 'sp-life-box',
        name: '便携收纳盒',
        display_price: '¥19.90',
        price_value: 19.9,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-storage'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-sku-demo' },
      },
      {
        product_id: 'sp-life-glass',
        name: '日用玻璃水杯',
        display_price: '¥49.00',
        price_value: 49,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-daily'],
        is_new: false,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-detergent' },
      },
      {
        product_id: 'sp-life-bag',
        name: '轻便帆布袋',
        display_price: '¥35.00',
        price_value: 35,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-other'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-towel' },
      },
      {
        product_id: 'sp-life-clean',
        name: '厨房清洁用品',
        display_price: '¥16.90',
        price_value: 16.9,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-clean'],
        is_new: false,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-detergent' },
      },
      {
        product_id: 'sp-life-snack',
        name: '坚果零食礼盒',
        display_price: '¥59.90',
        price_value: 59.9,
        category: 'food',
        category_ids: ['cat-food', 'cat-food-snack'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-apple' },
      },
      {
        product_id: 'sp-life-tea',
        name: '清香绿茶罐装',
        display_price: '¥28.00',
        price_value: 28,
        category: 'food',
        category_ids: ['cat-food', 'cat-food-tea'],
        is_new: false,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-rice' },
      },
      {
        product_id: 'sp-life-soap',
        name: '温和洁面皂',
        display_price: '¥12.90',
        price_value: 12.9,
        category: 'new',
        category_ids: ['cat-care', 'cat-care-body'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-detergent' },
      },
      {
        product_id: 'sp-life-lamp',
        name: '氛围小夜灯',
        display_price: '¥68.00',
        price_value: 68,
        category: 'home',
        category_ids: ['cat-home', 'cat-home-daily'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-sku-demo' },
      },
    ]
  }

  if (storeId === 'fixture-store-fresh') {
    return [
      {
        product_id: 'sp-fresh-apple',
        name: '新鲜红富士苹果',
        display_price: '¥29.90',
        price_value: 29.9,
        category: 'food',
        category_ids: ['cat-fresh-produce', 'cat-fresh-fruit'],
        is_new: true,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-apple' },
      },
      {
        product_id: 'sp-fresh-rice',
        name: '优选东北大米',
        display_price: '¥89.00',
        price_value: 89,
        category: 'food',
        category_ids: ['cat-fresh-pantry', 'cat-fresh-grain'],
        is_new: false,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-rice' },
      },
      {
        product_id: 'sp-fresh-oil',
        name: '压榨一级花生油',
        display_price: '¥129.00',
        price_value: 129,
        category: 'food',
        category_ids: ['cat-fresh-pantry', 'cat-fresh-oil'],
        is_new: false,
        saleable: true,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-oil' },
      },
    ]
  }

  return []
}

function projectProduct(row) {
  return {
    product_id: row.product_id,
    name: row.name,
    display_price: row.saleable === false ? '' : (row.display_price || ''),
    price_value: row.saleable === false ? null : row.price_value,
    category: row.category || 'all',
    is_new: row.is_new === true,
    saleable: row.saleable !== false,
    cover_url: row.cover_url || '',
    detail: clone(row.detail || { available: false, message: '商品详情暂不可用' }),
    preview: true,
  }
}

function filterCatalog(list, { keyword, category, categoryId, storeId, sort, priceDir }) {
  let rows = list.slice()
  const rawKw = String(keyword || '').trim()
  const kw = rawKw.toLowerCase()
  const kwAsCategory = CATEGORIES.find((c) => (
    c.key === kw || String(c.label || '').toLowerCase() === kw
  ))
  if (kw && !kwAsCategory) {
    rows = rows.filter((row) => String(row.name || '').toLowerCase().includes(kw))
  }

  const filterIds = resolveStoreCategoryFilterIds(storeId, categoryId)
  if (filterIds.length) {
    const idSet = new Set(filterIds)
    rows = rows.filter((row) => {
      const ids = Array.isArray(row.category_ids) ? row.category_ids : []
      return ids.some((cid) => idSet.has(cid))
    })
  } else {
    let effectiveCategory = category
    if (kwAsCategory && kwAsCategory.key !== 'all' && (!category || category === 'all')) {
      effectiveCategory = kwAsCategory.key
    }
    if (effectiveCategory && effectiveCategory !== 'all') {
      if (effectiveCategory === 'new') {
        rows = rows.filter((row) => row.is_new === true || row.category === 'new')
      } else {
        rows = rows.filter((row) => row.category === effectiveCategory)
      }
    }
  }

  if (sort === 'new') {
    rows.sort((a, b) => Number(b.is_new) - Number(a.is_new))
  } else if (sort === 'price') {
    const dir = priceDir === 'desc' ? -1 : 1
    rows.sort((a, b) => dir * ((Number(a.price_value) || 0) - (Number(b.price_value) || 0)))
  }
  return rows
}

/**
 * @param {string} storeId
 * @param {{
 *   page?: number,
 *   pageSize?: number,
 *   keyword?: string,
 *   category?: string,
 *   categoryId?: string,
 *   sort?: string,
 *   priceDir?: string,
 *   empty?: boolean,
 *   queryFailed?: boolean,
 *   unavailable?: boolean,
 *   unauthorized?: boolean,
 * }} [options]
 */
export function buildStoreProductsList(storeId, {
  page = 1,
  pageSize = 6,
  keyword = '',
  category = 'all',
  categoryId = '',
  sort = 'comprehensive',
  priceDir = 'asc',
  empty = false,
  queryFailed = false,
  unavailable = false,
  unauthorized = false,
} = {}) {
  const id = String(storeId || '').trim()
  const safeCategoryId = String(categoryId || '').trim()
  const safeCategory = safeCategoryId
    ? 'all'
    : (CATEGORIES.some((c) => c.key === category) ? category : 'all')
  const safeSort = SORT_OPTIONS.some((s) => s.key === sort) ? sort : 'comprehensive'
  const safePriceDir = priceDir === 'desc' ? 'desc' : 'asc'

  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    store_id: id,
    categories: clone(CATEGORIES),
    sort_options: clone(SORT_OPTIONS),
    filter: {
      keyword: String(keyword || '').trim(),
      category: safeCategory,
      category_id: safeCategoryId,
      sort: safeSort,
      price_dir: safePriceDir,
    },
    note: '静态设计示例 · 非真实店铺商品',
  }

  if (unauthorized) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '请先登录',
        description: '登录后可查看店铺商品。',
        retryable: false,
        code: 'UNAUTHENTICATED',
      },
    }
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '店铺商品服务尚未接入',
        description: '商品列表接口未开放，暂不可查看。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }

  if (queryFailed) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '商品加载失败',
        description: '请检查网络后重新加载',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  if (!id || !OWNED_STORES.has(id)) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '无权查看该店铺商品',
        description: '请从授权店铺入口进入。',
        retryable: false,
        code: 'FORBIDDEN',
      },
    }
  }

  let catalog = empty ? [] : buildCatalog(id)
  catalog = filterCatalog(catalog, {
    keyword,
    category: safeCategory,
    categoryId: safeCategoryId,
    storeId: id,
    sort: safeSort,
    priceDir: safePriceDir,
  })

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 6))
  const offset = (safePage - 1) * safeSize
  const slice = catalog.slice(offset, offset + safeSize)
  const filtered = Boolean(
    String(keyword || '').trim()
    || safeCategory !== 'all'
    || safeCategoryId
    || safeSort !== 'comprehensive',
  )

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    items: slice.map(projectProduct),
    page: safePage,
    page_size: safeSize,
    total: catalog.length,
    has_more: offset + slice.length < catalog.length,
    empty: catalog.length === 0
      ? {
          title: '暂无符合条件的商品',
          description: '试试其他分类或搜索词',
          action_label: '清除筛选',
        }
      : null,
    filtered,
    end_label: filtered ? '已显示当前筛选结果' : '— 已显示全部商品 —',
    more_label: '上拉加载更多',
    loading_more_label: '正在加载更多…',
  }
}
