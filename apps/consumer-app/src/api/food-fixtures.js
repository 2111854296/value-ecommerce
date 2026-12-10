/**
 * 大牌点餐 UI 预览。分类/示意条目由接口下发；不伪造商家、距离、价格或可下单菜单。
 * preview=true；正式合作渠道与门店投影待 C-08 确认后替换。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const CATEGORIES = [
  { id: 'all', label: '全部', icon: 'cutlery' },
  { id: 'burger', label: '汉堡', icon: 'burger' },
  { id: 'coffee', label: '咖啡', icon: 'coffee' },
  { id: 'salad', label: '轻食', icon: 'salad' },
]

function buildSeedStores() {
  return [
    {
      public_id: 'fixture-food-burger',
      category_id: 'burger',
      title: '汉堡简餐',
      description: '汉堡 · 小食 · 饮品',
      // 无授权定位，不下发伪造距离
      distance_label: '距离待授权',
      distance_authorized: false,
      // 无正式报价
      price_note: '价格以页面为准',
      cover_url: '',
      cover_pending: true,
      menu: {
        available: false,
        blocked_reason: '点餐及菜单服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
    {
      public_id: 'fixture-food-coffee',
      category_id: 'coffee',
      title: '咖啡饮品',
      description: '咖啡 · 茶饮 · 轻食',
      distance_label: '距离待授权',
      distance_authorized: false,
      price_note: '价格以页面为准',
      cover_url: '',
      cover_pending: true,
      menu: {
        available: false,
        blocked_reason: '点餐及菜单服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
    {
      public_id: 'fixture-food-salad',
      category_id: 'salad',
      title: '轻食沙拉',
      description: '沙拉 · 三明治 · 简餐',
      distance_label: '距离待授权',
      distance_authorized: false,
      price_note: '价格以页面为准',
      cover_url: '',
      cover_pending: true,
      menu: {
        available: false,
        blocked_reason: '点餐及菜单服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
    {
      public_id: 'fixture-food-noodles',
      category_id: 'noodles',
      title: '面食小吃',
      description: '面食 · 小吃 · 简餐',
      distance_label: '距离待授权',
      distance_authorized: false,
      price_note: '价格以页面为准',
      cover_url: '',
      cover_pending: true,
      menu: {
        available: false,
        blocked_reason: '点餐及菜单服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
  ]
}

let storesState = null

export function resetFoodFixtureState() {
  storesState = clone(buildSeedStores())
  return storesState
}

function ensureStores() {
  if (!storesState) resetFoodFixtureState()
  return storesState
}

export function buildFoodCategories() {
  return {
    items: clone(CATEGORIES),
    source: 'ui_fixture',
    preview: true,
    note: '分类为 UI 预览样例；正式类目以合作渠道接口为准。',
  }
}

export function buildFoodBanner() {
  return {
    title: '精选餐厅美食',
    subtitle: '多样选择 · 轻松点餐',
    // 无独立高清横幅食物图；前端用 CSS 渐变 + production 图标
    image_url: '',
    image_pending: true,
    source: 'ui_fixture',
    preview: true,
  }
}

export function buildFoodStoreList({
  category = 'all',
  keyword = '',
  page = 1,
  pageSize = 20,
} = {}) {
  const all = ensureStores()
  const cat = String(category || 'all')
  const q = String(keyword || '').trim().toLowerCase()
  let filtered = cat === 'all' || cat === ''
    ? all.slice()
    : all.filter((item) => item.category_id === cat)
  if (q) {
    filtered = filtered.filter((item) => {
      const hay = `${item.title} ${item.description}`.toLowerCase()
      return hay.includes(q)
    })
  }
  const safePage = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(50, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (safePage - 1) * size
  const slice = clone(filtered.slice(start, start + size))

  return {
    items: slice,
    categories: clone(CATEGORIES),
    banner: buildFoodBanner(),
    category: cat || 'all',
    keyword: q,
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated: filtered.length > start + size,
    location: {
      authorized: false,
      label: '定位未授权',
      note: '未请求系统定位；距离待授权，不伪造公里数。',
    },
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
    channel_blocked: true,
    note: '大牌点餐为 UI 预览；示意分类条目非正式合作商家，无距离/报价/可下单菜单，餐厅照片与横幅食物图待高清运营素材。',
    media_pending: {
      restaurant_photos: true,
      banner_food: true,
      reason: 'B5-01 包仅有 reference 裁片，禁止上线；正式图待运营接入。',
    },
  }
}

export function buildFoodMenu(storeId) {
  const id = String(storeId || '').trim()
  const store = ensureStores().find((row) => row.public_id === id)
  if (!store) return null
  return {
    store_id: store.public_id,
    available: false,
    items: [],
    blocked_reason: store.menu?.blocked_reason || '点餐及菜单服务尚未接入，未发起真实交易。',
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
  }
}
