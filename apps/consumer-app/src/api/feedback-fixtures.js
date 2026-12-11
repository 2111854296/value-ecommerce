/**
 * 意见反馈 UI 预览（B13-04/05/06）。
 * preview=true；写入仅本地预览，confirmed=false；禁止冒充正式成功/正式处理结果。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const TYPES = [
  { key: 'product', label: '功能建议' },
  { key: 'bug', label: '问题反馈' },
  { key: 'service', label: '服务体验' },
  { key: 'other', label: '其他' },
]

const TYPE_LABEL = Object.fromEntries(TYPES.map((t) => [t.key, t.label]))

const STATUS_META = {
  pending: { label: '待处理', tone: 'pending' },
  processing: { label: '处理中', tone: 'processing' },
  replied: { label: '已回复', tone: 'replied' },
  closed: { label: '已关闭', tone: 'closed' },
}

/** 内存预览库；刷新会丢失；非正式工单 */
let FEEDBACK_STORE = [
  {
    id: 'fb-001',
    type: 'bug',
    content: '订单详情页偶发白屏，返回后需重新进入。',
    contact: '138****0001',
    images: [],
    status: 'processing',
    created_at: '2026-03-18T10:20:00+08:00',
    updated_at: '2026-03-18T14:05:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-03-18 10:20', description: '反馈已收到，等待分派。', done: true },
      { id: 't2', title: '处理中', time: '2026-03-18 14:05', description: '客服正在核查相关日志。', done: true },
      { id: 't3', title: '待回复', time: '', description: '正式回复尚未给出。', done: false },
    ],
    reply: null,
  },
  {
    id: 'fb-002',
    type: 'product',
    content: '希望商城支持按门店距离排序。',
    contact: '',
    images: [],
    status: 'replied',
    created_at: '2026-03-12T09:00:00+08:00',
    updated_at: '2026-03-13T16:30:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-03-12 09:00', description: '反馈已收到。', done: true },
      { id: 't2', title: '已受理', time: '2026-03-12 11:20', description: '已转产品评估。', done: true },
      { id: 't3', title: '已回复', time: '2026-03-13 16:30', description: '预览示例回复，非正式结论。', done: true },
    ],
    reply: {
      content: '已记录您的建议。正式排期以产品发布为准，本条仅为预览示例，不代表承诺。',
      replied_at: '2026-03-13T16:30:00+08:00',
      preview: true,
    },
  },
  {
    id: 'fb-003',
    type: 'service',
    content: '客服响应较慢，希望增加在线排队提示。',
    contact: 'user@example.com',
    images: [],
    status: 'pending',
    created_at: '2026-03-20T08:15:00+08:00',
    updated_at: '2026-03-20T08:15:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-03-20 08:15', description: '反馈已收到，等待分派。', done: true },
      { id: 't2', title: '处理中', time: '', description: '尚未开始处理。', done: false },
    ],
    reply: null,
  },
  {
    id: 'fb-004',
    type: 'other',
    content: '希望增加深色模式。',
    contact: '',
    images: [],
    status: 'closed',
    created_at: '2026-02-28T18:40:00+08:00',
    updated_at: '2026-03-01T12:00:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-02-28 18:40', description: '反馈已收到。', done: true },
      { id: 't2', title: '已关闭', time: '2026-03-01 12:00', description: '预览示例：已归档，非正式结案。', done: true },
    ],
    reply: {
      content: '感谢反馈。深色模式暂未排期，本回复为预览样例。',
      replied_at: '2026-03-01T12:00:00+08:00',
      preview: true,
    },
  },
  {
    id: 'fb-005',
    type: 'bug',
    content: '上传头像后偶发失败提示。',
    contact: '',
    images: [],
    status: 'replied',
    created_at: '2026-03-08T21:10:00+08:00',
    updated_at: '2026-03-09T10:00:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-03-08 21:10', description: '反馈已收到。', done: true },
      { id: 't2', title: '已回复', time: '2026-03-09 10:00', description: '预览示例回复。', done: true },
    ],
    reply: {
      content: '请检查网络后重试。如仍失败请补充截图。本条为预览示例。',
      replied_at: '2026-03-09T10:00:00+08:00',
      preview: true,
    },
  },
  {
    id: 'fb-006',
    type: 'product',
    content: '希望优惠券支持分享给好友。',
    contact: '',
    images: [],
    status: 'processing',
    created_at: '2026-03-15T13:00:00+08:00',
    updated_at: '2026-03-16T09:30:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-03-15 13:00', description: '反馈已收到。', done: true },
      { id: 't2', title: '处理中', time: '2026-03-16 09:30', description: '产品评估中。', done: true },
    ],
    reply: null,
  },
  {
    id: 'fb-007',
    type: 'service',
    content: '门店咨询电话显示为空。',
    contact: '139****8888',
    images: [],
    status: 'pending',
    created_at: '2026-03-21T07:45:00+08:00',
    updated_at: '2026-03-21T07:45:00+08:00',
    timeline: [
      { id: 't1', title: '已提交', time: '2026-03-21 07:45', description: '反馈已收到，等待分派。', done: true },
    ],
    reply: null,
  },
]

function formatTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return String(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function projectListItem(row) {
  const status = STATUS_META[row.status] || STATUS_META.pending
  return {
    id: row.id,
    type: row.type,
    type_label: TYPE_LABEL[row.type] || '其他',
    content: row.content,
    status: row.status,
    status_label: status.label,
    status_tone: status.tone,
    created_at: row.created_at,
    created_at_label: formatTime(row.created_at),
    updated_at: row.updated_at,
    detail: {
      available: true,
      path: `/pages/feedback-detail/index?id=${encodeURIComponent(row.id)}`,
    },
    preview: true,
  }
}

export function buildFeedbackMeta({ unavailable = false } = {}) {
  if (unavailable) {
    return {
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      contract_ready: false,
      note: '静态设计示例 · 非正式工单',
      error: {
        title: '意见反馈服务尚未接入',
        description: '表单接口未开放，暂不可提交。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  return {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    contract_ready: true,
    note: '静态设计示例 · 非正式工单',
    types: clone(TYPES),
    content_max: 500,
    content_min: 5,
    contact_max: 40,
    image_max: 3,
    tip: '请勿填写密码、完整证件号等敏感信息。提交结果以服务端确认为准。',
    submit_label: '提交反馈',
    records_label: '我的反馈',
    records_path: '/pages/feedback-records/index',
  }
}

const LIST_FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '待处理' },
  { id: 'processing', label: '处理中' },
  { id: 'replied', label: '已回复' },
  { id: 'closed', label: '已关闭' },
]

export function buildFeedbackList({
  page = 1,
  pageSize = 5,
  status = 'all',
  empty = false,
  queryFailed = false,
  unavailable = false,
} = {}) {
  const safeStatus = LIST_FILTERS.some((f) => f.id === status) ? status : 'all'
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式工单记录',
    create_path: '/pages/feedback/index',
    create_label: '去反馈',
    filters: clone(LIST_FILTERS),
    active_filter: safeStatus,
    status_filtered: true,
    filter_applied: true,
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
        title: '反馈记录服务尚未接入',
        description: '列表接口未开放，暂不可查看。',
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
        title: '反馈记录加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let rows = empty ? [] : [...FEEDBACK_STORE].sort(
    (a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime(),
  )
  if (safeStatus !== 'all') {
    rows = rows.filter((row) => row.status === safeStatus)
  }
  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 5))
  const offset = (safePage - 1) * safeSize
  const slice = rows.slice(offset, offset + safeSize)

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    items: slice.map(projectListItem),
    page: safePage,
    page_size: safeSize,
    total: rows.length,
    has_more: offset + slice.length < rows.length,
    empty: rows.length === 0
      ? {
          title: '暂无反馈记录',
          description: '提交意见后可在此查看进度',
          action_label: '去反馈',
          action_path: '/pages/feedback/index',
        }
      : null,
  }
}

export function buildFeedbackDetail(id, {
  queryFailed = false,
  unavailable = false,
} = {}) {
  const feedbackId = String(id || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式处理结果',
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '反馈详情服务尚未接入',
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
        title: '反馈详情加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  const row = FEEDBACK_STORE.find((item) => item.id === feedbackId)
  if (!row) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: '反馈不存在',
        description: '请返回列表重新选择。',
        retryable: false,
        code: 'NOT_FOUND',
      },
    }
  }

  const status = STATUS_META[row.status] || STATUS_META.pending
  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    item: {
      id: row.id,
      type: row.type,
      type_label: TYPE_LABEL[row.type] || '其他',
      content: row.content,
      contact: row.contact || '',
      images: clone(row.images || []),
      status: row.status,
      status_label: status.label,
      status_tone: status.tone,
      created_at: row.created_at,
      created_at_label: formatTime(row.created_at),
      updated_at: row.updated_at,
      updated_at_label: formatTime(row.updated_at),
      timeline: clone(row.timeline || []),
      reply: row.reply
        ? {
            ...clone(row.reply),
            replied_at_label: formatTime(row.reply.replied_at),
            preview: true,
          }
        : null,
      preview: true,
    },
  }
}

/**
 * 预览写入：仅写入本地内存库，confirmed=false。
 * 正式接口接入后由 C 线确认，不得冒充正式成功。
 */
export function submitFeedbackPreview(payload = {}) {
  const type = TYPES.some((t) => t.key === payload.type) ? payload.type : 'other'
  const content = String(payload.content || '').trim()
  const contact = String(payload.contact || '').trim()
  const images = Array.isArray(payload.images) ? payload.images.slice(0, 3) : []
  const meta = buildFeedbackMeta()

  if (content.length < meta.content_min) {
    return {
      ok: false,
      confirmed: false,
      preview: true,
      error: {
        title: '请填写反馈内容',
        description: `至少 ${meta.content_min} 个字`,
        code: 'VALIDATION',
      },
    }
  }
  if (content.length > meta.content_max) {
    return {
      ok: false,
      confirmed: false,
      preview: true,
      error: {
        title: '内容过长',
        description: `最多 ${meta.content_max} 字`,
        code: 'VALIDATION',
      },
    }
  }
  if (contact.length > meta.contact_max) {
    return {
      ok: false,
      confirmed: false,
      preview: true,
      error: {
        title: '联系方式过长',
        description: `最多 ${meta.contact_max} 字`,
        code: 'VALIDATION',
      },
    }
  }

  const now = new Date()
  const id = `fb-preview-${now.getTime()}`
  const iso = now.toISOString()
  const row = {
    id,
    type,
    content,
    contact,
    images,
    status: 'pending',
    created_at: iso,
    updated_at: iso,
    timeline: [
      {
        id: 't1',
        title: '已提交（预览）',
        time: formatTime(iso),
        description: '仅本地预览写入，非正式工单，未获平台确认。',
        done: true,
      },
      {
        id: 't2',
        title: '待正式接入',
        time: '',
        description: '正式提交与处理结果需 C 线反馈接口确认。',
        done: false,
      },
    ],
    reply: null,
  }
  FEEDBACK_STORE = [row, ...FEEDBACK_STORE]

  return {
    ok: true,
    confirmed: false,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    message: '预览已记录，非正式提交成功',
    note: '正式工单接口未确认前，不得声称提交成功或已受理。',
    item: projectListItem(row),
    detail_path: `/pages/feedback-detail/index?id=${encodeURIComponent(id)}`,
    records_path: '/pages/feedback-records/index',
  }
}

/** 测试辅助：重置预览库 */
export function resetFeedbackStoreForTests(seed) {
  if (Array.isArray(seed)) {
    FEEDBACK_STORE = clone(seed)
  }
}
