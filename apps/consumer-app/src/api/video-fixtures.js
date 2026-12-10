/**
 * 视频页 UI 预览样例。封面取已有 demo/mall 静态图，非正式已发布媒资；
 * 无播放地址；preview=true。正式发布/审核通过接口到位后替换。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildSeedVideos() {
  return [
    {
      id: 'fixture-video-apple',
      title: '新鲜红富士苹果开箱',
      source: '来自生鲜优选店',
      channel: 'goods',
      duration: 72,
      duration_text: '01:12',
      cover_url: '/static/demo/apple.jpg',
      play_url: '',
      product: {
        id: 'fixture-apple',
        name: '新鲜红富士苹果',
        cover_url: '/static/demo/apple.jpg',
        shop_name: '生鲜优选店',
      },
      preview: true,
    },
    {
      id: 'fixture-video-detergent',
      title: '洗衣液使用小技巧',
      source: '来自日用百货馆',
      channel: 'life',
      duration: 95,
      duration_text: '01:35',
      cover_url: '/static/mall/product-detergent.png',
      play_url: '',
      product: {
        id: 'fixture-detergent',
        name: '深层洁净洗衣液',
        cover_url: '/static/mall/product-detergent.png',
        shop_name: '日用百货馆',
      },
      preview: true,
    },
    {
      id: 'fixture-video-towel',
      title: '纯棉毛巾亲肤测评',
      source: '来自居家生活馆',
      channel: 'life',
      duration: 58,
      duration_text: '00:58',
      cover_url: '/static/home/preview/p2-bed.jpg',
      play_url: '',
      product: {
        id: 'fixture-towel',
        name: '纯棉柔软毛巾',
        cover_url: '/static/home/preview/p2-bed.jpg',
        shop_name: '居家生活馆',
      },
      preview: true,
    },
    {
      id: 'fixture-video-oil',
      title: '花生油厨房探店',
      source: '来自美食厨房',
      channel: 'food',
      duration: 128,
      duration_text: '02:08',
      cover_url: '/static/home/preview/p1-oil.jpg',
      play_url: '',
      product: {
        id: 'fixture-oil',
        name: '压榨一级花生油',
        cover_url: '/static/home/preview/p1-oil.jpg',
        shop_name: '美食厨房',
      },
      preview: true,
    },
  ]
}

let videosState = null

export function resetVideoFixtureState() {
  videosState = clone(buildSeedVideos())
  return videosState
}

function ensureVideos() {
  if (!videosState) resetVideoFixtureState()
  return videosState
}

export function buildVideoList({
  channel = '',
  page = 1,
  pageSize = 20,
} = {}) {
  const all = ensureVideos()
  const key = String(channel || '').trim()
  const filtered = !key || key === 'recommend'
    ? all.slice()
    : all.filter((item) => item.channel === key)
  const safePage = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(50, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (safePage - 1) * size
  const slice = clone(filtered.slice(start, start + size))

  return {
    items: slice,
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated: filtered.length > start + size,
    channel: key || 'recommend',
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
    note: '视频为 UI 预览样例；非正式已发布媒资，无正式播放地址，待 C-07 发布接口替换。',
  }
}

export function buildVideoDetail(id) {
  const key = String(id || '').trim()
  if (!key) return null
  const item = ensureVideos().find((row) => row.id === key)
  if (!item) return null
  return {
    ...clone(item),
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
    note: '视频详情为 UI 预览样例；非正式已发布媒资。',
  }
}

export function buildVideoProducts(id) {
  const detail = buildVideoDetail(id)
  if (!detail) return null
  const product = detail.product ? [clone(detail.product)] : []
  return {
    items: product,
    video_id: detail.id,
    source: 'ui_fixture',
    preview: true,
    note: '关联商品为 UI 预览样例，非正式可售目录。',
  }
}
