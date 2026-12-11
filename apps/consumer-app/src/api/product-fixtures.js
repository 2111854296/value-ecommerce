/** 与后端 ConsumerProductController UI fixture 保持一致；仅预览，非正式可售目录。
 * 列表价与详情/购物车样例对齐，避免页面出现「¥ —」空价；非正式结算价。 */
import { buildProductReviewSummary } from './review-fixtures.js'

export const PRODUCT_UI_FIXTURES = [
  {
    id: 'fixture-apple',
    name: '新鲜红富士苹果',
    summary: '果香清脆 · 口感爽甜',
    display_price: '¥29.90',
    price_value: 29.9,
    category_name: '食品生鲜',
    cover_url: '/static/demo/apple.jpg',
    preview: true,
  },
  {
    id: 'fixture-detergent',
    name: '深层洁净洗衣液',
    summary: '去污洁净 · 家庭装',
    display_price: '¥37.90',
    price_value: 37.9,
    category_name: '日用百货',
    cover_url: '/static/mall/product-detergent.png',
    preview: true,
  },
  {
    id: 'fixture-tissue',
    name: '柔韧抽纸家庭装',
    summary: '亲肤柔韧 · 多包组合',
    display_price: '¥19.90',
    price_value: 19.9,
    category_name: '日用百货',
    cover_url: '/static/mall/product-tissue.png',
    preview: true,
  },
  {
    id: 'fixture-oil',
    name: '压榨一级花生油',
    summary: '非转基因 · 物理压榨',
    display_price: '¥129.00',
    price_value: 129,
    category_name: '食品生鲜',
    cover_url: '/static/home/preview/p1-oil.jpg',
    preview: true,
  },
  {
    id: 'fixture-rice',
    name: '优选东北大米',
    summary: '粒粒饱满 · 香软可口',
    display_price: '¥89.00',
    price_value: 89,
    category_name: '食品生鲜',
    cover_url: '/static/home/preview/p3-nuts.jpg',
    preview: true,
  },
  {
    id: 'fixture-towel',
    name: '纯棉柔软毛巾',
    summary: '吸水快干 · 亲肤舒适',
    display_price: '¥39.90',
    price_value: 39.9,
    category_name: '日用百货',
    cover_url: '/static/home/preview/p2-bed.jpg',
    preview: true,
  },
]

/** 仅详情 / SKU 弹层预览；不进入商城热门列表，避免无封面与「价格待确认」挤爆三列卡。 */
export const PRODUCT_DETAIL_ONLY_FIXTURES = [
  {
    id: 'fixture-sku-demo',
    name: '示例商品',
    summary: 'SKU 规格弹层 UI 预览样例',
    display_price: '价格待确认',
    price_value: null,
    category_name: '日用百货',
    cover_url: '',
    preview: true,
  },
]

/** 搜索页视觉预览样例；价格/文案非正式结算数据，仅经 API 返回。 */
const SEARCH_UI_FIXTURES = [
  {
    id: 'fixture-search-fuji',
    name: '新鲜红富士苹果 约2.5kg/箱',
    summary: '产地直发 脆甜多汁',
    display_price: '¥29.90',
    price_value: 29.9,
    sales_count: 23000,
    category_name: '食品生鲜',
    cover_url: '/static/search/product-1.png',
    preview: true,
  },
  {
    id: 'fixture-search-green',
    name: '青苹果 约2kg/箱',
    summary: '清脆爽口 酸甜适中',
    display_price: '¥26.90',
    price_value: 26.9,
    sales_count: 8600,
    category_name: '食品生鲜',
    cover_url: '/static/search/product-2.png',
    preview: true,
  },
  {
    id: 'fixture-search-aksu',
    name: '阿克苏冰糖心苹果 约3kg/箱',
    summary: '冰糖心 香甜多汁',
    display_price: '¥49.90',
    price_value: 49.9,
    sales_count: 15200,
    category_name: '食品生鲜',
    cover_url: '/static/search/product-3.png',
    preview: true,
  },
  {
    id: 'fixture-search-huaniu',
    name: '花牛苹果 约2.5kg/箱',
    summary: '皮薄肉厚 香气浓郁',
    display_price: '¥32.90',
    price_value: 32.9,
    sales_count: 5400,
    category_name: '食品生鲜',
    cover_url: '/static/search/product-4.png',
    preview: true,
  },
]

/** 仅 UI fixture 显式下发的规格行；前端禁止笛卡尔积 invent。非正式可售契约。 */
function buildSkuSelectorPreview({
  productName,
  coverUrl = '',
  groups,
  variants,
  quantityRules = { min: 1, step: 1, max: null },
} = {}) {
  return {
    contract_ready: true,
    contract_status: 'ui_preview',
    purchasable: false,
    product_name: productName,
    cover_url: coverUrl || '',
    groups,
    variants,
    quantity_rules: quantityRules,
    note: '本地 UI 预览规格样例，非正式可售 SKU/库存/报价契约。',
  }
}

const DETAIL_BY_ID = {
  'fixture-apple': {
    name: '新鲜红富士苹果 约2.5kg/箱',
    display_price: '¥29.90',
    original_price: '¥39.90',
    sales_text: '已售 2.3万+',
    badge: '价值优选',
    subtitle: '产地直发 | 脆甜多汁 | 营养丰富',
    gallery_images: [
      '/static/demo/apple.jpg',
      '/static/demo/apple.jpg',
      '/static/demo/apple.jpg',
      '/static/demo/apple.jpg',
      '/static/demo/apple.jpg',
      '/static/demo/apple.jpg',
    ],
    services: [
      { label: '正品保障' },
      { label: '坏果包赔' },
      { label: '极速发货' },
    ],
    sku_label: '规格：2.5kg/箱',
    delivery_region: '广东广州',
    delivery_eta: '预计1-2天送达',
    stock: 128,
    sku_selector: buildSkuSelectorPreview({
      productName: '新鲜红富士苹果',
      coverUrl: '/static/demo/apple.jpg',
      groups: [
        {
          key: 'spec',
          name: '规格',
          options: [
            { value: '2_5kg', label: '2.5kg/箱' },
            { value: '5kg', label: '5kg/箱' },
          ],
        },
      ],
      variants: [
        {
          id: 'fixture-apple-2_5kg',
          attrs: { spec: '2_5kg' },
          display_price: '¥29.90',
          stock: 128,
          stock_text: '库存: 128 件',
          cover_url: '/static/demo/apple.jpg',
          sellable: true,
        },
        {
          id: 'fixture-apple-5kg',
          attrs: { spec: '5kg' },
          display_price: '¥55.90',
          stock: 36,
          stock_text: '库存: 36 件',
          cover_url: '/static/demo/apple.jpg',
          sellable: true,
        },
      ],
    }),
  },
  'fixture-search-fuji': {
    name: '新鲜红富士苹果 约2.5kg/箱',
    display_price: '¥29.90',
    original_price: '¥39.90',
    sales_text: '已售 2.3万+',
    badge: '价值优选',
    subtitle: '产地直发 | 脆甜多汁 | 营养丰富',
    gallery_images: Array(6).fill('/static/search/product-1.png'),
    services: [
      { label: '正品保障' },
      { label: '坏果包赔' },
      { label: '极速发货' },
    ],
    sku_label: '规格：2.5kg/箱',
    delivery_region: '广东广州',
    delivery_eta: '预计1-2天送达',
    stock: 128,
    sku_selector: buildSkuSelectorPreview({
      productName: '新鲜红富士苹果',
      coverUrl: '/static/search/product-1.png',
      groups: [
        {
          key: 'spec',
          name: '规格',
          options: [{ value: '2_5kg', label: '2.5kg/箱' }],
        },
      ],
      variants: [
        {
          id: 'fixture-search-fuji-2_5kg',
          attrs: { spec: '2_5kg' },
          display_price: '¥29.90',
          stock: 128,
          stock_text: '库存: 128 件',
          cover_url: '/static/search/product-1.png',
          sellable: true,
        },
      ],
    }),
  },
  'fixture-sku-demo': {
    name: '示例商品',
    display_price: '价格待确认',
    original_price: '',
    sales_text: '',
    badge: '',
    subtitle: 'SKU 规格弹层 UI 预览（非正式可售）',
    gallery_images: [],
    services: [],
    sku_label: '请选择规格',
    delivery_region: '配送信息待接口提供',
    delivery_eta: '',
    stock: 0,
    sku_selector: buildSkuSelectorPreview({
      productName: '示例商品',
      coverUrl: '',
      groups: [
        {
          key: 'color',
          name: '颜色',
          options: [
            { value: 'offwhite', label: '米白色' },
            { value: 'darkgray', label: '深灰色' },
          ],
        },
        {
          key: 'spec',
          name: '规格',
          options: [
            { value: 'standard', label: '标准款' },
            { value: 'upgrade', label: '升级款' },
          ],
        },
      ],
      variants: [
        {
          id: 'fixture-sku-ow-std',
          attrs: { color: 'offwhite', spec: 'standard' },
          display_price: '¥99.00',
          stock: 12,
          stock_text: '库存: 示例 12 件',
          cover_url: '',
          sellable: true,
        },
        {
          id: 'fixture-sku-ow-up',
          attrs: { color: 'offwhite', spec: 'upgrade' },
          display_price: null,
          stock: 0,
          stock_text: '该组合缺货',
          cover_url: '',
          sellable: false,
          unavailable_reason: '缺货',
        },
        {
          id: 'fixture-sku-dg-std',
          attrs: { color: 'darkgray', spec: 'standard' },
          display_price: '¥109.00',
          stock: 5,
          stock_text: '库存: 示例 5 件',
          cover_url: '',
          sellable: true,
        },
        {
          id: 'fixture-sku-dg-up',
          attrs: { color: 'darkgray', spec: 'upgrade' },
          display_price: '¥129.00',
          stock: 3,
          stock_text: '库存: 示例 3 件',
          cover_url: '',
          sellable: true,
        },
      ],
    }),
  },
}

function matchesKeyword(item, keyword) {
  if (!keyword) return true
  const hay = `${item.name || ''} ${item.summary || ''} ${item.category_name || ''}`.toLowerCase()
  return hay.includes(keyword.toLowerCase())
}

function sortItems(items, sort, order) {
  const list = items.slice()
  if (sort === 'sales') {
    list.sort((a, b) => (Number(b.sales_count) || 0) - (Number(a.sales_count) || 0))
    return list
  }
  if (sort === 'price') {
    const dir = order === 'asc' ? 1 : -1
    list.sort((a, b) => {
      const av = Number(a.price_value)
      const bv = Number(b.price_value)
      const aValid = Number.isFinite(av)
      const bValid = Number.isFinite(bv)
      if (!aValid && !bValid) return 0
      if (!aValid) return 1
      if (!bValid) return -1
      return (av - bv) * dir
    })
    return list
  }
  return list
}

export function buildProductFixtureList({
  page = 1,
  pageSize = 12,
  category = '',
  keyword = '',
  sort = '',
  order = '',
} = {}) {
  const kw = String(keyword || '').trim()
  let items = PRODUCT_UI_FIXTURES.map((item) => ({ ...item }))

  if (kw) {
    const fromMain = items.filter((item) => matchesKeyword(item, kw))
    const fromSearch = SEARCH_UI_FIXTURES.filter((item) => matchesKeyword(item, kw)).map((item) => ({ ...item }))
    items = fromSearch.length ? fromSearch : fromMain
  }

  if (category && category !== '全部分类') {
    items = items.filter((item) => item.category_name === category)
  }

  items = sortItems(items, String(sort || '').trim(), String(order || '').trim())

  const total = items.length
  const safePage = Math.max(1, page)
  const safeSize = Math.max(1, pageSize)
  const offset = (safePage - 1) * safeSize
  return {
    items: items.slice(offset, offset + safeSize),
    page: safePage,
    page_size: safeSize,
    total,
    source: 'ui_fixture',
    note: '本地 UI 预览样例，非正式可售目录；正式价格与库存待 A 线消费者目录契约。',
  }
}

export function buildProductFixtureDetail(id) {
  const base = PRODUCT_UI_FIXTURES.find((item) => item.id === id)
    || PRODUCT_DETAIL_ONLY_FIXTURES.find((item) => item.id === id)
    || SEARCH_UI_FIXTURES.find((item) => item.id === id)
  if (!base) return null
  const extra = DETAIL_BY_ID[id] || {}
  const cover = extra.cover_url || base.cover_url
  const gallery = extra.gallery_images || [cover]
  return {
    ...base,
    ...extra,
    cover_url: cover,
    gallery_images: gallery,
    review_summary: buildProductReviewSummary(id),
    preview: true,
  }
}
