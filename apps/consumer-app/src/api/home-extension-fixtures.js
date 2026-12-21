/**
 * B16 首页业务延伸 UI 预览。
 * 点餐/预约/核销/支付/礼包领取/奖励未确认 → 动作禁用，禁止伪造成功、评分、到账。
 */

function clone(v) {
  return JSON.parse(JSON.stringify(v))
}

function formatTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return String(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function detailShell({
  queryFailed = false,
  unavailable = false,
  unavailableTitle = '功能暂未开放',
  unavailableDesc = '相关服务尚未接入',
  errorTitle = '加载失败',
} = {}) {
  const base = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
  }
  if (unavailable) {
    return {
      ...base,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: unavailableTitle,
        description: unavailableDesc,
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      ...base,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: errorTitle,
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }
  return null
}

/** B16-01 大牌点餐品牌详情 */
export function buildFoodBrandDetail(id, opts = {}) {
  const blocked = detailShell({
    ...opts,
    unavailableTitle: '功能暂未开放',
    unavailableDesc: '相关服务尚未接入',
    errorTitle: '品牌详情加载失败',
  })
  if (blocked) return blocked

  const brandId = String(id || 'fixture-food-burger').trim() || 'fixture-food-burger'
  const catalog = {
    'fixture-food-burger': { name: '汉堡简餐', intro: '汉堡 · 小食 · 饮品', channel: '渠道授权待确认' },
    'fixture-food-coffee': { name: '咖啡饮品', intro: '咖啡 · 茶饮 · 轻食', channel: '渠道授权待确认' },
    'fixture-food-salad': { name: '轻食沙拉', intro: '沙拉 · 三明治 · 简餐', channel: '渠道授权待确认' },
    'fixture-food-noodles': { name: '面食小吃', intro: '面食 · 小吃 · 简餐', channel: '渠道授权待确认' },
  }
  const hit = catalog[brandId]
  const partial = opts.partial || !hit

  return {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式品牌资料；不承诺价格、门店可用性或下单',
    contract_ready: true,
    query_ok: true,
    item: {
      id: brandId,
      name: partial && !hit ? '' : (hit?.name || ''),
      name_display: partial && !hit ? '品牌名称：暂未提供' : (hit?.name || '品牌名称（示例）'),
      intro: hit?.intro || '',
      intro_note: '资料以实际服务端返回为准。',
      missing_note: '未提供的内容不使用虚假默认值。',
      channel_label: '服务渠道',
      channel_value: hit?.channel || '暂未确认',
      channel_hint: '不代表服务已开通或交易已完成。',
      cover_url: '',
      cover_pending: true,
      order_enabled: false,
      order_label: '服务暂未开放',
      order_blocked_reason: '点餐及跳转下单未确认，保持关闭。',
      rating: null,
      distance: null,
      price: null,
      preview: true,
    },
  }
}

/** B16-02 本地生活商家详情 */
export function buildLocalMerchantDetail(id, opts = {}) {
  const blocked = detailShell({
    ...opts,
    unavailableTitle: '功能暂未开放',
    unavailableDesc: '相关服务尚未接入',
    errorTitle: '商家详情加载失败',
  })
  if (blocked) return blocked

  const merchantId = String(id || 'fixture-local-food').trim() || 'fixture-local-food'
  const catalog = {
    'fixture-local-food': {
      name: '餐饮美食商家',
      status_label: '营业状态待服务端确认',
      status_tone: 'unknown',
      services: [{ id: 's1', title: '到店简餐', note: '价格与适用条件以服务详情为准' }],
    },
    'fixture-local-beauty': {
      name: '美业护理商家',
      status_label: '营业状态待服务端确认',
      status_tone: 'unknown',
      services: [{ id: 's2', title: '护理项目', note: '预约核销未确认，不可下单' }],
    },
    'fixture-local-entertainment': {
      name: '休闲娱乐商家',
      status_label: '营业状态待服务端确认',
      status_tone: 'unknown',
      services: [{ id: 's3', title: '娱乐项目', note: '价格以服务详情为准' }],
    },
    'fixture-local-life': {
      name: '生活服务商家',
      status_label: '营业状态待服务端确认',
      status_tone: 'unknown',
      services: [{ id: 's4', title: '家政清洁', note: '上门服务规则待确认' }],
    },
  }
  const hit = catalog[merchantId]
  const partial = opts.partial || !hit

  return {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式商家资料；禁止虚构距离或评分',
    contract_ready: true,
    query_ok: true,
    item: {
      id: merchantId,
      name: partial && !hit ? '' : (hit?.name || ''),
      name_display: partial && !hit ? '商家名称：暂未提供' : (hit?.name || '商家名称（示例）'),
      status_label: hit?.status_label || '营业状态待确认',
      status_tone: hit?.status_tone || 'unknown',
      intro_note: '公开信息以服务端返回为准。',
      missing_note: '未授权定位时不展示距离；无评分不编造。',
      services: Array.isArray(hit?.services) ? hit.services : [],
      distance: null,
      rating: null,
      location_authorized: false,
      book_enabled: false,
      book_label: '服务暂未开放',
      book_blocked_reason: '预约/核销未确认，保持关闭。',
      preview: true,
    },
  }
}

/** B16-03 本地生活服务详情 */
export function buildLocalServiceDetail(id, opts = {}) {
  const blocked = detailShell({
    ...opts,
    unavailableTitle: '功能暂未开放',
    unavailableDesc: '相关服务尚未接入',
    errorTitle: '服务详情加载失败',
  })
  if (blocked) return blocked

  const serviceId = String(id || 'fixture-local-food').trim() || 'fixture-local-food'
  const catalog = {
    'fixture-local-food': {
      title: '餐饮美食服务',
      price_display: '',
      price_note: '价格未确认，暂不展示可成交价',
      conditions: ['适用条件以服务端为准', '预约、核销、购买未确认前不可操作'],
    },
    'fixture-local-beauty': {
      title: '美业护理服务',
      price_display: '',
      price_note: '价格未确认，暂不展示可成交价',
      conditions: ['适用门店与时效待确认', '预约核销未开放'],
    },
    'fixture-local-entertainment': {
      title: '休闲娱乐服务',
      price_display: '',
      price_note: '价格未确认，暂不展示可成交价',
      conditions: ['适用条件以服务端为准'],
    },
    'fixture-local-life': {
      title: '生活服务项目',
      price_display: '',
      price_note: '价格未确认，暂不展示可成交价',
      conditions: ['上门范围与核销规则待确认'],
    },
  }
  const hit = catalog[serviceId]
  const partial = opts.partial || !hit

  return {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式服务详情；预约/核销/购买保持关闭',
    contract_ready: true,
    query_ok: true,
    item: {
      id: serviceId,
      title: partial && !hit ? '' : (hit?.title || ''),
      title_display: partial && !hit ? '服务名称：暂未提供' : (hit?.title || '服务名称（示例）'),
      price_display: hit?.price_display || '',
      price_note: hit?.price_note || '价格以服务端为准',
      conditions: Array.isArray(hit?.conditions) ? hit.conditions : [],
      intro_note: '服务项目与适用条件仅展示已返回字段。',
      purchase_enabled: false,
      purchase_label: '服务暂未开放',
      purchase_blocked_reason: '预约、核销、购买未确认，保持关闭。',
      rating: null,
      preview: true,
    },
  }
}

const REWARD_FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '待核验' },
  { id: 'verified', label: '已核验' },
  { id: 'rejected', label: '未通过' },
]

const REWARD_RECORDS = [
  {
    id: 'rv-001',
    title: '激励视频 A（预览）',
    status: 'pending',
    status_label: '待核验',
    status_tone: 'pending',
    watched_at: '2026-03-21T10:00:00+08:00',
    reward_confirmed: false,
    note: '观看不等于奖励到账',
  },
  {
    id: 'rv-002',
    title: '激励视频 B（预览）',
    status: 'verified',
    status_label: '已核验观看',
    status_tone: 'verified',
    watched_at: '2026-03-20T18:22:00+08:00',
    reward_confirmed: false,
    note: '核验观看≠奖励到账',
  },
  {
    id: 'rv-003',
    title: '激励视频 C（预览）',
    status: 'rejected',
    status_label: '未通过',
    status_tone: 'rejected',
    watched_at: '2026-03-19T09:10:00+08:00',
    reward_confirmed: false,
    note: '未通过不计奖励',
  },
  {
    id: 'rv-004',
    title: '激励视频 D（预览）',
    status: 'pending',
    status_label: '待核验',
    status_tone: 'pending',
    watched_at: '2026-03-18T21:05:00+08:00',
    reward_confirmed: false,
    note: '观看不等于奖励到账',
  },
  {
    id: 'rv-005',
    title: '激励视频 E（预览）',
    status: 'verified',
    status_label: '已核验观看',
    status_tone: 'verified',
    watched_at: '2026-03-17T14:40:00+08:00',
    reward_confirmed: false,
    note: '核验观看≠奖励到账',
  },
]

/** B16-04 激励视频观看记录 */
export function buildRewardWatchRecords({
  page = 1,
  pageSize = 4,
  status = 'all',
  empty = false,
  queryFailed = false,
  unavailable = false,
} = {}) {
  const safeStatus = REWARD_FILTERS.some((f) => f.id === status) ? status : 'all'
  const base = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 观看事件预览；观看不等于奖励到账',
    filters: clone(REWARD_FILTERS),
    active_filter: safeStatus,
  }
  if (unavailable) {
    return {
      ...base,
      contract_ready: false,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '观看记录服务尚未接入',
        description: '记录接口未开放。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      ...base,
      contract_ready: true,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '观看记录加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let rows = empty ? [] : REWARD_RECORDS.slice()
  if (safeStatus !== 'all') rows = rows.filter((r) => r.status === safeStatus)
  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 4))
  const offset = (safePage - 1) * safeSize
  const slice = rows.slice(offset, offset + safeSize)

  return {
    ...base,
    contract_ready: true,
    query_ok: true,
    items: slice.map((r) => ({
      ...r,
      watched_at_label: formatTime(r.watched_at),
      reward_display: r.reward_confirmed === true ? '奖励已确认' : '奖励未确认',
      preview: true,
    })),
    page: safePage,
    page_size: safeSize,
    total: rows.length,
    has_more: offset + slice.length < rows.length,
    empty: rows.length === 0
      ? { title: '暂无观看记录', description: '有效观看并经核验后显示；观看不等于奖励到账' }
      : null,
  }
}

/** B16-06 礼包详情 */
export function buildGiftDetail(id, opts = {}) {
  const blocked = detailShell({
    ...opts,
    unavailableTitle: '功能暂未开放',
    unavailableDesc: '相关服务尚未接入',
    errorTitle: '礼包详情加载失败',
  })
  if (blocked) return blocked

  const giftId = String(id || 'gift-demo-fresh').trim() || 'gift-demo-fresh'
  const catalog = {
    'gift-demo-fresh': {
      title: '生鲜尝鲜礼包',
      subtitle: '演示预览 · 非正式活动',
      contents: ['新鲜红富士苹果（示例）', '产地直发说明（示例）', '不承诺真实发货或到账'],
      eligibility: '演示资格说明：正式领取规则以服务端为准',
      available: false,
    },
    'gift-demo-daily': {
      title: '日用清洁礼包',
      subtitle: '演示预览 · 非正式活动',
      contents: ['深层洁净洗衣液（示例）', '家庭装说明（示例）'],
      eligibility: '演示资格说明：正式领取规则以服务端为准',
      available: false,
    },
    'gift-demo-home': {
      title: '居家舒适礼包',
      subtitle: '演示预览 · 非正式活动',
      contents: ['纯棉柔软毛巾（示例）', '亲肤说明（示例）'],
      eligibility: '演示资格说明：正式领取规则以服务端为准',
      available: false,
    },
    'gift-pending-1': {
      title: '生鲜尝鲜礼包',
      subtitle: '演示预览 · 非正式活动',
      contents: ['新鲜红富士苹果（示例）'],
      eligibility: '演示资格说明：正式领取规则以服务端为准',
      available: false,
    },
    'gift-pending-2': {
      title: '日用清洁礼包',
      subtitle: '演示预览 · 非正式活动',
      contents: ['深层洁净洗衣液（示例）'],
      eligibility: '演示资格说明：正式领取规则以服务端为准',
      available: false,
    },
  }
  const hit = catalog[giftId]
  const partial = opts.partial || !hit

  return {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式礼包；领取/购买/奖励保持关闭',
    contract_ready: true,
    query_ok: true,
    item: {
      id: giftId,
      title: partial && !hit ? '' : (hit?.title || ''),
      title_display: partial && !hit ? '礼包名称：暂未提供' : (hit?.title || '礼包名称（示例）'),
      subtitle: hit?.subtitle || '',
      contents: Array.isArray(hit?.contents) ? hit.contents : [],
      eligibility: hit?.eligibility || '资格待确认',
      available: hit?.available === true,
      claim_enabled: false,
      claim_label: '领取功能待接入',
      claim_blocked_reason: '领取、购买、奖励规则未确认，禁止伪造成功。',
      preview: true,
    },
  }
}

const GIFT_FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '待核验' },
  { id: 'claimed', label: '已确认' },
  { id: 'expired', label: '已失效' },
]

const GIFT_RECORDS = [
  {
    id: 'gr-001',
    title: '礼包记录 A（预览）',
    status: 'pending',
    status_label: '待核验',
    status_tone: 'pending',
    created_at: '2026-03-21T11:00:00+08:00',
    claimed_confirmed: false,
    note: '无确认记录不得模拟领取',
  },
  {
    id: 'gr-002',
    title: '礼包记录 B（预览）',
    status: 'claimed',
    status_label: '已确认领取',
    status_tone: 'claimed',
    created_at: '2026-03-20T16:20:00+08:00',
    claimed_confirmed: true,
    note: '仅服务端确认后展示',
  },
  {
    id: 'gr-003',
    title: '礼包记录 C（预览）',
    status: 'expired',
    status_label: '已失效',
    status_tone: 'expired',
    created_at: '2026-03-18T08:00:00+08:00',
    claimed_confirmed: false,
    note: '失效不等于曾领取成功',
  },
  {
    id: 'gr-004',
    title: '礼包记录 D（预览）',
    status: 'pending',
    status_label: '待核验',
    status_tone: 'pending',
    created_at: '2026-03-17T19:30:00+08:00',
    claimed_confirmed: false,
    note: '无确认记录不得模拟领取',
  },
  {
    id: 'gr-005',
    title: '礼包记录 E（预览）',
    status: 'claimed',
    status_label: '已确认领取',
    status_tone: 'claimed',
    created_at: '2026-03-15T12:12:00+08:00',
    claimed_confirmed: true,
    note: '仅服务端确认后展示',
  },
]

/** B16-07 我的礼包记录 */
export function buildGiftRecords({
  page = 1,
  pageSize = 4,
  status = 'all',
  empty = false,
  queryFailed = false,
  unavailable = false,
} = {}) {
  const safeStatus = GIFT_FILTERS.some((f) => f.id === status) ? status : 'all'
  const base = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 礼包记录预览；无确认记录不得模拟领取',
    filters: clone(GIFT_FILTERS),
    active_filter: safeStatus,
  }
  if (unavailable) {
    return {
      ...base,
      contract_ready: false,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '礼包记录服务尚未接入',
        description: '记录接口未开放。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      ...base,
      contract_ready: true,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '礼包记录加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let rows = empty ? [] : GIFT_RECORDS.slice()
  if (safeStatus !== 'all') rows = rows.filter((r) => r.status === safeStatus)
  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 4))
  const offset = (safePage - 1) * safeSize
  const slice = rows.slice(offset, offset + safeSize)

  return {
    ...base,
    contract_ready: true,
    query_ok: true,
    items: slice.map((r) => ({
      ...r,
      created_at_label: formatTime(r.created_at),
      detail: {
        available: true,
        path: `/pages/gift-detail/index?id=${encodeURIComponent(r.id === 'gr-002' || r.id === 'gr-005' ? 'gift-pending-1' : 'gift-pending-2')}`,
      },
      preview: true,
    })),
    page: safePage,
    page_size: safeSize,
    total: rows.length,
    has_more: offset + slice.length < rows.length,
    empty: rows.length === 0
      ? { title: '暂无礼包记录', description: '确认领取后将显示在此；禁止模拟领取' }
      : null,
  }
}
