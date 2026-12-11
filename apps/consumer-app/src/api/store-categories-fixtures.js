/**
 * 店铺分类树 UI 预览。
 * preview=true，非正式店铺类目字典；完整树一次返回，has_more=false，禁止伪分页。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const OWNED_STORES = new Set(['fixture-store-life', 'fixture-store-fresh'])

/** 预览树仅作布局验收；正式类目以服务端契约为准，不写入业务库。 */
const TREE_BY_STORE = {
  'fixture-store-life': [
    {
      id: 'cat-food',
      name: '食品饮料',
      children: [
        { id: 'cat-food-snack', name: '休闲零食', cover_url: '' },
        { id: 'cat-food-drink', name: '饮品冲调', cover_url: '' },
        { id: 'cat-food-oil', name: '粮油调味', cover_url: '' },
        { id: 'cat-food-instant', name: '方便速食', cover_url: '' },
        { id: 'cat-food-tea', name: '茶叶饮品', cover_url: '' },
        { id: 'cat-food-other', name: '其他食品', cover_url: '' },
      ],
    },
    {
      id: 'cat-home',
      name: '家居日用',
      children: [
        { id: 'cat-home-kitchen', name: '厨房用品', cover_url: '' },
        { id: 'cat-home-storage', name: '收纳整理', cover_url: '' },
        { id: 'cat-home-textile', name: '家纺用品', cover_url: '' },
        { id: 'cat-home-clean', name: '清洁工具', cover_url: '' },
        { id: 'cat-home-daily', name: '生活小件', cover_url: '' },
        { id: 'cat-home-other', name: '其他家居', cover_url: '' },
      ],
    },
    {
      id: 'cat-care',
      name: '个护清洁',
      children: [
        { id: 'cat-care-body', name: '身体护理', cover_url: '' },
        { id: 'cat-care-oral', name: '口腔护理', cover_url: '' },
        { id: 'cat-care-home', name: '家清耗材', cover_url: '' },
      ],
    },
    {
      id: 'cat-apparel',
      name: '服饰配件',
      children: [
        { id: 'cat-apparel-wear', name: '服饰鞋包', cover_url: '' },
        { id: 'cat-apparel-acc', name: '配饰挂件', cover_url: '' },
      ],
    },
    {
      id: 'cat-digital',
      name: '数码用品',
      children: [
        { id: 'cat-digital-acc', name: '数码配件', cover_url: '' },
        { id: 'cat-digital-other', name: '其他数码', cover_url: '' },
      ],
    },
    {
      id: 'cat-other',
      name: '其他商品',
      children: [
        { id: 'cat-other-misc', name: '其他', cover_url: '' },
      ],
    },
  ],
  'fixture-store-fresh': [
    {
      id: 'cat-fresh-produce',
      name: '生鲜果蔬',
      children: [
        { id: 'cat-fresh-fruit', name: '时令水果', cover_url: '' },
        { id: 'cat-fresh-veg', name: '新鲜蔬菜', cover_url: '' },
        { id: 'cat-fresh-meat', name: '肉禽蛋品', cover_url: '' },
      ],
    },
    {
      id: 'cat-fresh-pantry',
      name: '粮油干货',
      children: [
        { id: 'cat-fresh-grain', name: '米面杂粮', cover_url: '' },
        { id: 'cat-fresh-oil', name: '食用油', cover_url: '' },
        { id: 'cat-fresh-season', name: '调味干货', cover_url: '' },
      ],
    },
  ],
}

function projectChild(row) {
  return {
    id: row.id,
    name: row.name,
    cover_url: row.cover_url || '',
    preview: true,
  }
}

function projectParent(row) {
  return {
    id: row.id,
    name: row.name,
    children: (Array.isArray(row.children) ? row.children : []).map(projectChild),
    preview: true,
  }
}

function productsPath(storeId, categoryId = '') {
  const base = `/pages/store-products/index?id=${encodeURIComponent(storeId)}`
  if (!categoryId) return base
  return `${base}&category_id=${encodeURIComponent(categoryId)}`
}

/**
 * @param {string} storeId
 * @param {{
 *   empty?: boolean,
 *   queryFailed?: boolean,
 *   unavailable?: boolean,
 *   unauthorized?: boolean,
 * }} [options]
 */
export function buildStoreCategories(storeId, {
  empty = false,
  queryFailed = false,
  unavailable = false,
  unauthorized = false,
} = {}) {
  const id = String(storeId || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    store_id: id,
    has_more: false,
    note: '静态设计示例 · 非真实店铺分类',
    end_label: '已显示当前分类',
    all_products: {
      available: true,
      label: '全部商品',
      path: productsPath(id),
      message: '',
    },
  }

  if (unauthorized) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      items: [],
      error: {
        title: '请先登录',
        description: '登录后可查看店铺分类。',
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
      all_products: {
        available: false,
        label: '全部商品',
        path: '',
        message: '店铺分类服务尚未接入',
      },
      error: {
        title: '店铺分类服务尚未接入',
        description: '分类接口未开放，暂不可查看。',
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
      error: {
        title: '分类加载失败',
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
      all_products: {
        available: false,
        label: '全部商品',
        path: '',
        message: '无权查看该店铺分类',
      },
      error: {
        title: '无权查看该店铺分类',
        description: '请从授权店铺入口进入。',
        retryable: false,
        code: 'FORBIDDEN',
      },
    }
  }

  const tree = empty ? [] : clone(TREE_BY_STORE[id] || [])
  const items = tree.map(projectParent)

  if (!items.length) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: true,
      items: [],
      empty: {
        title: '暂无店铺分类',
        description: '可前往店铺查看全部商品',
        action_label: '查看全部商品',
        action_path: productsPath(id),
      },
    }
  }

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    items,
    empty: null,
  }
}

/** 供店铺商品列表按 category_id 过滤时解析父子包含关系。 */
export function resolveStoreCategoryFilterIds(storeId, categoryId) {
  const id = String(categoryId || '').trim()
  if (!id) return []
  const tree = TREE_BY_STORE[String(storeId || '').trim()] || []
  for (const parent of tree) {
    if (parent.id === id) {
      return [parent.id, ...(parent.children || []).map((c) => c.id)]
    }
    for (const child of parent.children || []) {
      if (child.id === id) return [child.id]
    }
  }
  return [id]
}
