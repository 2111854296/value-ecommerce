/**
 * 商品评价列表 UI 预览。
 * 评分、数量、筛选口径、正文、图片、商家回复均由本接口显式下发；
 * 前端不自定好/中/差规则；preview=true 非正式评价。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const FILTERS = [
  { id: 'all', label: '全部', count: 128 },
  { id: 'with_images', label: '有图', count: 36 },
  { id: 'positive', label: '好评', count: 120 },
  { id: 'neutral', label: '中评', count: 6 },
  { id: 'negative', label: '差评', count: 2 },
]

function buildReviewItems() {
  return [
    {
      id: 'fixture-review-01',
      nickname: '用***户',
      avatar_url: '',
      rating: 4,
      created_at: '2026-12-08',
      display_date: '2026-12-08',
      spec_label: '已购规格：标准款',
      content: '商品质量很好，包装也很仔细，收到后很满意。',
      images: [
        { url: '/static/demo/apple.jpg', alt: '买家晒图1' },
        { url: '/static/demo/apple.jpg', alt: '买家晒图2' },
        { url: '/static/demo/apple.jpg', alt: '买家晒图3' },
      ],
      tags: ['with_images', 'positive'],
      merchant_reply: {
        label: '商家回复',
        content: '感谢您的支持与认可！',
      },
      preview: true,
    },
    {
      id: 'fixture-review-02',
      nickname: '买***家',
      avatar_url: '',
      rating: 5,
      created_at: '2026-12-06',
      display_date: '2026-12-06',
      spec_label: '已购规格：标准款',
      content: '商品与描述一致，配送速度很快。',
      images: [],
      tags: ['positive'],
      merchant_reply: null,
      preview: true,
    },
    {
      id: 'fixture-review-03',
      nickname: '顾***客',
      avatar_url: '',
      rating: 3,
      created_at: '2026-12-05',
      display_date: '2026-12-05',
      spec_label: '已购规格：升级款',
      content: '整体还可以，口感中等，包装普通。希望后续规格说明更清楚一些。',
      images: [
        { url: '/static/mall/product-detergent.png', alt: '买家晒图' },
      ],
      tags: ['with_images', 'neutral'],
      merchant_reply: {
        label: '商家回复',
        content: '感谢反馈，我们会持续优化说明。',
      },
      preview: true,
    },
    {
      id: 'fixture-review-04',
      nickname: '测***试',
      avatar_url: '',
      rating: 2,
      created_at: '2026-12-03',
      display_date: '2026-12-03',
      spec_label: '已购规格：标准款',
      content: '与预期有差距，暂时不够满意。',
      images: [],
      tags: ['negative'],
      merchant_reply: null,
      preview: true,
    },
  ]
}

function matchFilter(item, filterId) {
  if (!filterId || filterId === 'all') return true
  return Array.isArray(item.tags) && item.tags.includes(filterId)
}

/**
 * @param {string} productId
 * @param {{ filter?: string, page?: number, pageSize?: number, unavailable?: boolean }} [options]
 */
export function buildProductReviews(productId, {
  filter = 'all',
  page = 1,
  pageSize = 10,
  unavailable = false,
} = {}) {
  const id = String(productId || '')

  if (unavailable || id === 'fixture-reviews-error') {
    return {
      product_id: id,
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      summary: null,
      filters: [],
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '评价加载失败',
        description: '请检查网络后重试',
        retryable: true,
      },
      note: '商品评价接口暂不可用（UI 预览态），禁止伪造评价。',
    }
  }

  if (id === 'fixture-reviews-empty' || id === 'fixture-towel') {
    return {
      product_id: id,
      contract_ready: true,
      query_ok: true,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      summary: null,
      filters: [],
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      empty: {
        title: '暂无商品评价',
        description: '有评价后将在此展示',
      },
      note: '本地 UI 预览：该商品暂无评价。',
    }
  }

  // 无商品 ID 时不可用
  if (!id) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  const all = buildReviewItems()
  const filterId = String(filter || 'all')
  const known = FILTERS.some((item) => item.id === filterId) ? filterId : 'all'
  const filtered = all.filter((item) => matchFilter(item, known))

  // 筛选口径与数量以接口下发为准（预览中计数与 FILTERS 对齐，列表仅样例子集）
  const filters = FILTERS.map((item) => ({
    ...item,
    // 样例列表条数不足时，count 仍展示服务端口径字段，不在前端重算分类规则
  }))

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 10))
  const offset = (safePage - 1) * safeSize
  const slice = filtered.slice(offset, offset + safeSize)
  const totalForFilter = known === 'all' ? 128 : (FILTERS.find((f) => f.id === known)?.count || filtered.length)

  return {
    product_id: id,
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    summary: {
      score: '4.9',
      score_value: 4.9,
      star_count: 5,
      total: 128,
      total_label: '共128条评价',
      title: '综合评分',
    },
    filters,
    active_filter: known,
    items: slice.map((item) => clone(item)),
    page: safePage,
    page_size: safeSize,
    total: totalForFilter,
    has_more: offset + slice.length < filtered.length,
    empty: filtered.length === 0
      ? {
          title: '暂无符合条件的评价',
          description: '可切换其他筛选后再试',
          kind: 'filter_empty',
        }
      : null,
    note: '本地 UI 预览评价样例；好/中/差口径以服务端为准，非正式买家评价。',
  }
}

/** 详情页评价入口摘要（字段来自同一评价契约，不自造评分） */
export function buildProductReviewSummary(productId) {
  const id = String(productId || '')
  if (!id || id === 'fixture-reviews-empty' || id === 'fixture-towel') {
    return {
      available: true,
      has_reviews: false,
      title: '商品评价',
      summary: '暂无评价',
      score: null,
      total: 0,
      preview: true,
    }
  }
  if (id === 'fixture-reviews-error') {
    return {
      available: false,
      has_reviews: false,
      title: '商品评价',
      summary: '评价暂不可用',
      score: null,
      total: 0,
      preview: true,
    }
  }
  return {
    available: true,
    has_reviews: true,
    title: '商品评价',
    summary: '4.9分 · 128条',
    score: '4.9',
    total: 128,
    total_label: '共128条评价',
    preview: true,
  }
}
