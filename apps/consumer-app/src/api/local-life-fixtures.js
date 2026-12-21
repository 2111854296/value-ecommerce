/**
 * 本地生活 UI 预览。分类/服务条目由接口下发；不伪造定位坐标、距离或可成交价格。
 * 照片：餐饮/酒店/休闲复用首页已授权运营图；家政清洁高清图缺失则 cover_pending。
 * preview=true；正式公开商家服务投影待 C-08 确认后替换。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const CATEGORIES = [
  { id: 'food', label: '美食', icon: 'cutlery' },
  { id: 'store', label: '到店服务', icon: 'store' },
  { id: 'entertainment', label: '休闲娱乐', icon: 'entertainment' },
  { id: 'life', label: '生活服务', icon: 'life' },
]

function buildSeedServices() {
  return [
    {
      public_id: 'fixture-local-food',
      category_id: 'food',
      title: '餐饮美食',
      description: '中西简餐 · 特色美食',
      note: '服务范围与价格以页面展示为准',
      cover_url: '/static/home/local_food-full.png',
      cover_pending: false,
      cover_source: 'home_ops',
      action: {
        available: false,
        label: '查看服务',
        blocked_reason: '本地服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
    {
      public_id: 'fixture-local-beauty',
      category_id: 'store',
      title: '美业护理',
      description: '美发美甲 · 护肤护理',
      note: '服务范围与价格以页面展示为准',
      // 暂复用首页酒店运营图作到店示意；非 B5-02 reference 裁片
      cover_url: '/static/home/local_hotel-full.png',
      cover_pending: false,
      cover_source: 'home_ops',
      action: {
        available: false,
        label: '查看服务',
        blocked_reason: '本地服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
    {
      public_id: 'fixture-local-entertainment',
      category_id: 'entertainment',
      title: '休闲娱乐',
      description: '观影娱乐 · 运动休闲',
      note: '服务范围与价格以页面展示为准',
      cover_url: '/static/home/local_leisure-full.png',
      cover_pending: false,
      cover_source: 'home_ops',
      action: {
        available: false,
        label: '查看服务',
        blocked_reason: '本地服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
    {
      public_id: 'fixture-local-life',
      category_id: 'life',
      title: '生活服务',
      description: '家政保洁 · 家电清洁',
      note: '服务范围与价格以页面展示为准',
      cover_url: '',
      cover_pending: true,
      cover_source: '',
      action: {
        available: false,
        label: '查看服务',
        blocked_reason: '本地服务尚未接入，未发起真实交易。',
        path: '',
      },
      preview: true,
    },
  ]
}

let servicesState = null

export function resetLocalLifeFixtureState() {
  servicesState = clone(buildSeedServices())
  return servicesState
}

function ensureServices() {
  if (!servicesState) resetLocalLifeFixtureState()
  return servicesState
}

export function buildLocalLifeCategories() {
  return {
    items: clone(CATEGORIES),
    source: 'ui_fixture',
    preview: true,
    note: '分类为 UI 预览样例；正式类目以已批准公开服务接口为准。',
  }
}

export function buildLocalLifeServiceList({
  category = '',
  keyword = '',
  page = 1,
  pageSize = 20,
} = {}) {
  const all = ensureServices()
  const cat = String(category || '').trim()
  const q = String(keyword || '').trim().toLowerCase()
  let filtered = !cat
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
    category: cat,
    keyword: q,
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated: filtered.length > start + size,
    location: {
      authorized: false,
      title: '定位服务未开启',
      note: '开启定位后，可为您展示附近的服务与商家',
      action_label: '开启定位',
      capability: false,
      blocked_reason: '定位服务尚未接入，未请求系统权限。',
    },
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
    note: '本地生活为 UI 预览；示意服务非正式公开商家，不伪造坐标/距离，家政清洁高清图待补，未使用 reference 裁片。',
    media_pending: {
      cleaning_photo: true,
      reference_forbidden: true,
      reason: '家政清洁场景尚无独立高清运营图；餐饮/到店/休闲暂复用首页运营图。B5-02 reference 裁片禁止上线。',
    },
  }
}
