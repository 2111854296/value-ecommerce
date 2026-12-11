/**
 * 店铺首页 UI 预览。
 * 店铺资料、商品分页、收藏状态由本接口显式下发；与 B10-02 收藏同源；preview=true。
 * 不伪造销量/评分/资质；分类/详情未接入时明确不可用。
 */

import {
  getStoreFavoriteRecord,
  isStoreFavorited,
  toggleStoreFavorite,
} from './store-favorites-fixtures.js'

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const SORT_OPTIONS = [
  { key: 'comprehensive', label: '综合排序' },
  { key: 'price_asc', label: '价格从低到高' },
  { key: 'price_desc', label: '价格从高到低' },
]

function buildStoreProducts(storeId) {
  if (storeId === 'fixture-store-life') {
    return [
      {
        product_id: 'store-life-mug',
        name: '简约陶瓷马克杯',
        display_price: '¥29.90',
        price_value: 29.9,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-towel' },
      },
      {
        product_id: 'store-life-towel',
        name: '柔软亲肤毛巾',
        display_price: '¥19.90',
        price_value: 19.9,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-tissue' },
      },
      {
        product_id: 'store-life-bottle',
        name: '便携随行水杯',
        display_price: '¥39.90',
        price_value: 39.9,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-detergent' },
      },
      {
        product_id: 'store-life-storage',
        name: '居家收纳套装',
        display_price: '¥59.90',
        price_value: 59.9,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-sku-demo' },
      },
      {
        product_id: 'store-life-soap',
        name: '温和洁面皂',
        display_price: '¥12.90',
        price_value: 12.9,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-detergent' },
      },
      {
        product_id: 'store-life-mat',
        name: '防滑浴室地垫',
        display_price: '¥45.00',
        price_value: 45,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-towel' },
      },
      {
        product_id: 'store-life-lamp',
        name: '氛围小夜灯',
        display_price: '¥68.00',
        price_value: 68,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-sku-demo' },
      },
      {
        product_id: 'store-life-basket',
        name: '编织收纳篮',
        display_price: '¥32.50',
        price_value: 32.5,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-tissue' },
      },
    ]
  }

  if (storeId === 'fixture-store-fresh') {
    return [
      {
        product_id: 'store-fresh-apple',
        name: '新鲜红富士苹果',
        display_price: '¥29.90',
        price_value: 29.9,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-apple' },
      },
      {
        product_id: 'store-fresh-rice',
        name: '优选东北大米',
        display_price: '¥89.00',
        price_value: 89,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-rice' },
      },
      {
        product_id: 'store-fresh-oil',
        name: '压榨一级花生油',
        display_price: '¥129.00',
        price_value: 129,
        cover_url: '',
        detail: { available: true, path: '/pages/detail/index?id=fixture-oil' },
      },
    ]
  }

  return []
}

const STORE_META = {
  'fixture-store-life': {
    store_id: 'fixture-store-life',
    name: '生活优选旗舰店',
    summary: '店铺信息 · 示例',
    logo_url: '',
    logo_fallback: 'store',
    accessible: true,
    contact: {
      available: true,
      label: '联系店铺',
      path: '/pages/message-chat/index?id=chat-sess-001',
      message: '',
    },
    detail: {
      available: true,
      label: '店铺详情',
      path: '/pages/store-info/index?id=fixture-store-life',
      message: '',
    },
    categories_tab: {
      available: true,
      label: '店铺分类',
      path: '/pages/store-categories/index?id=fixture-store-life',
      message: '',
    },
    info_tab: {
      available: true,
      label: '店铺信息',
      path: '/pages/store-info/index?id=fixture-store-life',
      message: '',
    },
    favorite_supported: true,
  },
  'fixture-store-fresh': {
    store_id: 'fixture-store-fresh',
    name: '四季生鲜店',
    summary: '食品生鲜 · 店铺信息示例',
    logo_url: '',
    logo_fallback: 'store',
    accessible: true,
    contact: {
      available: true,
      label: '联系店铺',
      path: '/pages/message-chat/index?id=chat-sess-003',
      message: '',
    },
    detail: {
      available: true,
      label: '店铺详情',
      path: '/pages/store-info/index?id=fixture-store-fresh',
      message: '',
    },
    categories_tab: {
      available: true,
      label: '店铺分类',
      path: '/pages/store-categories/index?id=fixture-store-fresh',
      message: '',
    },
    info_tab: {
      available: true,
      label: '店铺信息',
      path: '/pages/store-info/index?id=fixture-store-fresh',
      message: '',
    },
    favorite_supported: true,
  },
  'fixture-store-closed': {
    store_id: 'fixture-store-closed',
    name: '简约家居馆',
    summary: '店铺暂不可访问',
    logo_url: '',
    logo_fallback: 'store',
    accessible: false,
    contact: {
      available: false,
      label: '联系店铺',
      path: '',
      message: '店铺暂不可访问，无法联系',
    },
    detail: {
      available: false,
      label: '店铺详情',
      path: '',
      message: '店铺暂不可访问',
    },
    categories_tab: {
      available: false,
      label: '店铺分类',
      path: '',
      message: '店铺暂不可访问',
    },
    info_tab: {
      available: false,
      label: '店铺信息',
      path: '',
      message: '店铺暂不可访问',
    },
    favorite_supported: true,
  },
}

function projectProduct(row) {
  return {
    product_id: row.product_id,
    name: row.name,
    display_price: row.display_price || '',
    price_value: row.price_value,
    cover_url: row.cover_url || '',
    detail: clone(row.detail || { available: false, message: '商品详情暂不可用' }),
    preview: true,
  }
}

function sortProducts(list, sortKey) {
  const rows = list.slice()
  if (sortKey === 'price_asc') {
    rows.sort((a, b) => (Number(a.price_value) || 0) - (Number(b.price_value) || 0))
  } else if (sortKey === 'price_desc') {
    rows.sort((a, b) => (Number(b.price_value) || 0) - (Number(a.price_value) || 0))
  }
  return rows
}

function projectStore(meta) {
  const favorited = isStoreFavorited(meta.store_id)
  const favRecord = getStoreFavoriteRecord(meta.store_id)
  return {
    store_id: meta.store_id,
    name: meta.name,
    summary: meta.summary,
    logo_url: meta.logo_url || '',
    logo_fallback: meta.logo_fallback || 'store',
    accessible: meta.accessible !== false,
    favorited,
    favorited_label: favorited ? '已收藏' : '收藏',
    favorite_id: favRecord?.favorite_id || null,
    favorite_supported: meta.favorite_supported !== false,
    contact: clone(meta.contact),
    detail: clone(meta.detail),
    categories_tab: clone(meta.categories_tab),
    info_tab: clone(meta.info_tab),
    sort_options: clone(SORT_OPTIONS),
    preview: true,
  }
}

/**
 * @param {string} storeId
 * @param {{
 *   page?: number,
 *   pageSize?: number,
 *   keyword?: string,
 *   sort?: string,
 *   empty?: boolean,
 *   queryFailed?: boolean,
 *   unavailable?: boolean,
 *   unauthorized?: boolean,
 * }} [options]
 */
export function buildStoreHome(storeId, {
  page = 1,
  pageSize = 4,
  keyword = '',
  sort = 'comprehensive',
  empty = false,
  queryFailed = false,
  unavailable = false,
  unauthorized = false,
} = {}) {
  const id = String(storeId || '').trim()

  if (unauthorized) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      store: null,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      filter: { keyword: '', sort: 'comprehensive' },
      error: {
        title: '请先登录',
        description: '登录后可查看店铺首页。',
        retryable: false,
        code: 'UNAUTHENTICATED',
      },
      note: '静态设计示例 · 非真实店铺',
    }
  }

  if (unavailable) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      store: null,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      filter: { keyword: '', sort: 'comprehensive' },
      error: {
        title: '店铺服务尚未接入',
        description: '店铺首页接口未开放，暂不可查看。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
      note: '静态设计示例 · 非真实店铺',
    }
  }

  if (queryFailed) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      store: null,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      filter: { keyword: '', sort: 'comprehensive' },
      error: {
        title: '店铺加载失败',
        description: '请检查网络后重新加载',
        retryable: true,
        code: 'QUERY_FAILED',
      },
      note: '静态设计示例 · 非真实店铺',
    }
  }

  const meta = STORE_META[id]
  if (!id || !meta) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      store: null,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      filter: { keyword: '', sort: 'comprehensive' },
      error: {
        title: '店铺不存在或无权访问',
        description: '请从授权入口重新进入店铺。',
        retryable: false,
        code: 'NOT_FOUND',
      },
      note: '静态设计示例 · 非真实店铺',
    }
  }

  if (meta.accessible === false) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      store: projectStore(meta),
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      filter: { keyword: '', sort: 'comprehensive' },
      error: {
        title: '店铺暂不可访问',
        description: '该店铺当前不可访问，请稍后再试。',
        retryable: false,
        code: 'STORE_CLOSED',
      },
      note: '静态设计示例 · 非真实店铺',
    }
  }

  const store = projectStore(meta)
  const safeSort = SORT_OPTIONS.some((item) => item.key === sort) ? sort : 'comprehensive'
  const kw = String(keyword || '').trim().toLowerCase()

  let products = buildStoreProducts(id)
  if (empty) products = []
  if (kw) {
    products = products.filter((row) => String(row.name || '').toLowerCase().includes(kw))
  }
  products = sortProducts(products, safeSort)

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 4))
  const offset = (safePage - 1) * safeSize
  const slice = products.slice(offset, offset + safeSize)

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    store,
    items: slice.map(projectProduct),
    page: safePage,
    page_size: safeSize,
    total: products.length,
    has_more: offset + slice.length < products.length,
    filter: {
      keyword: String(keyword || '').trim(),
      sort: safeSort,
    },
    empty: products.length === 0
      ? {
          title: '暂无商品',
          description: kw ? '未找到相关商品，请调整搜索条件' : '店铺暂未展示可售商品',
        }
      : null,
    end_label: '— 已显示全部商品 —',
    more_label: '上拉加载更多',
    loading_more_label: '正在加载下一页…',
    note: '静态设计示例 · 非真实店铺',
  }
}

export { toggleStoreFavorite, isStoreFavorited }
