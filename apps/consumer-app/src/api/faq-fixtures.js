/**
 * 常见问题列表/详情 UI 预览。
 * preview=true；示例非正式客服政策；正文仅纯文本，禁止执行 HTML。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const CATEGORIES = [
  { key: 'all', label: '全部' },
  { key: 'after_sales', label: '订单售后' },
  { key: 'account', label: '账户安全' },
  { key: 'other', label: '其他' },
]

const CATEGORY_LABEL = Object.fromEntries(
  CATEGORIES.filter((c) => c.key !== 'all').map((c) => [c.key, c.label]),
)

/** 预览样例，非正式政策文案；body 为纯文本段落（\\n 分段） */
const FAQ_ITEMS = [
  {
    id: 'faq-001',
    title: '如何查看订单物流？',
    category: 'after_sales',
    published: true,
    body: '您可以进入「我的」页面，打开订单列表，选择需要查看的订单，进入订单详情。\n物流信息以订单详情中的实际轨迹为准。\n如有疑问，请通过客服中心联系平台。',
  },
  {
    id: 'faq-002',
    title: '如何申请售后服务？',
    category: 'after_sales',
    published: true,
    body: '在订单详情中，若服务端返回可申请售后的操作，可按页面指引提交申请。\n具体是否可申请、可退金额与进度以服务端核验结果为准。\n未开放售后能力时，页面会明确提示，请勿重复提交。',
  },
  {
    id: 'faq-003',
    title: '如何修改收货地址？',
    category: 'account',
    published: true,
    body: '进入「我的」→「收货地址」可管理地址。\n已提交订单的地址修改能力以订单状态与服务端规则为准。\n请勿在反馈中填写完整证件号等敏感信息。',
  },
  {
    id: 'faq-004',
    title: '如何查看代金券记录？',
    category: 'other',
    published: true,
    body: '在「我的」资产入口进入代金券列表，可查看可用与历史记录。\n券状态、面额与使用限制以服务端返回为准。',
  },
  {
    id: 'faq-005',
    title: '如何联系平台客服？',
    category: 'other',
    published: true,
    body: '可从「我的」→「客服中心」进入。\n在线客服与工单渠道正式接入前会显示待接入提示。\n您也可通过意见反馈提交问题，等待平台处理。',
  },
  {
    id: 'faq-006',
    title: '如何查看贡献值明细？',
    category: 'other',
    published: true,
    body: '进入贡献值页面可查看余额与明细。\n明细分类、数量与时间以服务端记录为准，前端不自行换算。',
  },
  {
    id: 'faq-007',
    title: '如何申请退款？',
    category: 'after_sales',
    published: true,
    body: '在符合售后条件的订单中，按售后申请流程选择退款原因并提交。\n是否核准、到账金额与时间以服务端处理结果为准。\n请勿伪造截图冒充退款成功。',
  },
  {
    id: 'faq-008',
    title: '如何查看退款进度？',
    category: 'after_sales',
    published: true,
    body: '在售后记录或售后进度页可查看当前状态。\n进度节点与文案仅展示服务端已确认信息。',
  },
  {
    id: 'faq-009',
    title: '如何修改登录密码？',
    category: 'account',
    published: true,
    body: '在账户设置中按指引修改密码。\n正式能力以账户安全接口为准；未接入时页面会明确提示。',
  },
  {
    id: 'faq-010',
    title: '如何绑定手机号？',
    category: 'account',
    published: true,
    body: '在个人资料或安全设置中绑定手机号。\n验证码与绑定结果以服务端校验为准。',
  },
  {
    id: 'faq-011',
    title: '如何查看订单发票？',
    category: 'after_sales',
    published: true,
    body: '若订单支持开票，可在订单详情查看开票入口或进度。\n发票类型与开具结果以服务端为准。',
  },
  {
    id: 'faq-draft',
    title: '未发布草稿不展示',
    category: 'other',
    published: false,
    body: '',
  },
]

function projectItem(row) {
  return {
    id: row.id,
    title: row.title,
    category: row.category,
    detail: {
      available: true,
      path: `/pages/faq-detail/index?id=${encodeURIComponent(row.id)}`,
      message: '',
    },
    preview: true,
  }
}

export function buildFaqList({
  page = 1,
  pageSize = 6,
  keyword = '',
  category = 'all',
  empty = false,
  queryFailed = false,
  unavailable = false,
} = {}) {
  const safeCategory = CATEGORIES.some((c) => c.key === category) ? category : 'all'
  const kw = String(keyword || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    categories: clone(CATEGORIES),
    filter: { keyword: kw, category: safeCategory },
    note: '静态设计示例 · 非正式客服政策',
    section_title: '问题列表',
    more_label: '上拉加载更多',
    end_label: '没有更多问题',
    loading_more_label: '正在加载更多…',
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
        title: '常见问题服务尚未接入',
        description: 'FAQ 接口未开放，暂不可查看。',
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
        title: '问题加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let rows = empty ? [] : FAQ_ITEMS.filter((row) => row.published === true)
  if (safeCategory !== 'all') rows = rows.filter((row) => row.category === safeCategory)
  if (kw) {
    const lower = kw.toLowerCase()
    rows = rows.filter((row) => String(row.title || '').toLowerCase().includes(lower))
  }

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 6))
  const offset = (safePage - 1) * safeSize
  const slice = rows.slice(offset, offset + safeSize)

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    items: slice.map(projectItem),
    page: safePage,
    page_size: safeSize,
    total: rows.length,
    has_more: offset + slice.length < rows.length,
    filtered: Boolean(kw || safeCategory !== 'all'),
    empty: rows.length === 0
      ? { title: '暂无相关问题', description: '试试其他关键词或分类', action_label: '清除筛选' }
      : null,
  }
}

/** 纯文本分段；剥离尖括号，禁止当作 HTML 执行 */
export function splitFaqBody(raw) {
  const text = String(raw || '')
    .replace(/<[^>]*>/g, '')
    .replace(/\r\n/g, '\n')
    .trim()
  if (!text) return []
  return text.split(/\n+/).map((p) => p.trim()).filter(Boolean)
}

export function buildFaqDetail(id, {
  queryFailed = false,
  unavailable = false,
  long = false,
} = {}) {
  const faqId = String(id || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式客服政策',
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '问题详情服务尚未接入',
        description: '详情接口未开放，暂不可查看。',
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
      item: null,
      error: {
        title: '问题详情加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  const row = FAQ_ITEMS.find((item) => item.id === faqId && item.published)
  if (!row) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: '问题不存在或未发布',
        description: '请返回列表重新选择。',
        retryable: false,
        code: 'NOT_FOUND',
      },
    }
  }

  let body = row.body || ''
  if (long) {
    body = `${body}\n\n补充说明（长文预览）：请以平台正式帮助文档为准。本段仅用于验证长内容滚动与换行，不构成客服承诺或政策条款。\n如需进一步协助，请前往客服中心或提交意见反馈。`
  }

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    item: {
      id: row.id,
      title: row.title,
      category: row.category,
      category_label: CATEGORY_LABEL[row.category] || '其他',
      subtitle: `${CATEGORY_LABEL[row.category] || '其他'} · 示例内容`,
      body,
      paragraphs: splitFaqBody(body),
      support: {
        available: true,
        title: '仍有疑问？',
        subtitle: '前往客服中心',
        path: '/pages/support/index',
      },
      preview: true,
    },
  }
}
