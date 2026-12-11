/**
 * 交易记录 / 详情 UI 预览（B14-04/05）。
 * preview=true；不混淆订单/支付/退款/到账；未确认不得显示支付成功。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '处理中' },
  { id: 'success', label: '已成功' },
  { id: 'refund', label: '退款' },
  { id: 'failed', label: '失败' },
]

const STATUS_META = {
  pending: { label: '处理中', tone: 'pending', success_confirmed: false },
  success: { label: '已成功', tone: 'success', success_confirmed: true },
  refund: { label: '退款中/已退', tone: 'refund', success_confirmed: false },
  failed: { label: '失败', tone: 'failed', success_confirmed: false },
}

const TYPE_LABEL = {
  payment: '支付',
  refund: '退款',
  settle: '到账',
}

const TXNS = [
  {
    id: 'txn-001',
    trade_no: 'T202603210001',
    type: 'payment',
    title: '订单支付',
    amount: '128.00',
    currency: 'CNY',
    amount_display: '¥128.00',
    status: 'success',
    channel: '微信支付（预览）',
    created_at: '2026-03-21T10:15:00+08:00',
    paid_at: '2026-03-21T10:15:20+08:00',
    order_id: 'ord-preview-001',
    related_label: '关联订单',
    related_value: 'ord-preview-001',
  },
  {
    id: 'txn-002',
    trade_no: 'T202603210002',
    type: 'payment',
    title: '订单支付',
    amount: '56.80',
    currency: 'CNY',
    amount_display: '¥56.80',
    status: 'pending',
    channel: '支付宝（预览）',
    created_at: '2026-03-21T11:02:00+08:00',
    paid_at: '',
    order_id: 'ord-preview-002',
    related_label: '关联订单',
    related_value: 'ord-preview-002',
  },
  {
    id: 'txn-003',
    trade_no: 'T202603200088',
    type: 'refund',
    title: '售后退款',
    amount: '30.00',
    currency: 'CNY',
    amount_display: '¥30.00',
    status: 'refund',
    channel: '原路退回（预览）',
    created_at: '2026-03-20T15:40:00+08:00',
    paid_at: '',
    order_id: 'ord-preview-003',
    related_label: '关联售后',
    related_value: 'as-preview-003',
  },
  {
    id: 'txn-004',
    trade_no: 'T202603190055',
    type: 'payment',
    title: '订单支付',
    amount: '9.90',
    currency: 'CNY',
    amount_display: '¥9.90',
    status: 'failed',
    channel: '银行卡（预览）',
    created_at: '2026-03-19T19:22:00+08:00',
    paid_at: '',
    order_id: 'ord-preview-004',
    related_label: '关联订单',
    related_value: 'ord-preview-004',
  },
  {
    id: 'txn-005',
    trade_no: 'T202603180044',
    type: 'settle',
    title: '退款到账',
    amount: '30.00',
    currency: 'CNY',
    amount_display: '¥30.00',
    status: 'success',
    channel: '原路退回（预览）',
    created_at: '2026-03-18T12:00:00+08:00',
    paid_at: '2026-03-18T12:05:00+08:00',
    order_id: 'ord-preview-003',
    related_label: '关联售后',
    related_value: 'as-preview-003',
  },
  {
    id: 'txn-006',
    trade_no: 'T202603170033',
    type: 'payment',
    title: '订单支付',
    amount: '210.00',
    currency: 'CNY',
    amount_display: '¥210.00',
    status: 'success',
    channel: '微信支付（预览）',
    created_at: '2026-03-17T09:08:00+08:00',
    paid_at: '2026-03-17T09:08:12+08:00',
    order_id: 'ord-preview-006',
    related_label: '关联订单',
    related_value: 'ord-preview-006',
  },
  {
    id: 'txn-007',
    trade_no: 'T202603160022',
    type: 'payment',
    title: '订单支付',
    amount: '45.00',
    currency: 'CNY',
    amount_display: '¥45.00',
    status: 'pending',
    channel: '待确认渠道',
    created_at: '2026-03-16T20:30:00+08:00',
    paid_at: '',
    order_id: 'ord-preview-007',
    related_label: '关联订单',
    related_value: 'ord-preview-007',
  },
  /** B16-05 扫码渠道变体：复用交易详情，不重发支付、不伪造成功 */
  {
    id: 'txn-scan-001',
    trade_no: 'S202603210901',
    type: 'payment',
    title: '扫码支付',
    amount: '36.50',
    currency: 'CNY',
    amount_display: '¥36.50',
    status: 'pending',
    channel: '扫码支付（预览）',
    channel_kind: 'scan',
    created_at: '2026-03-21T12:08:00+08:00',
    paid_at: '',
    order_id: '',
    related_label: '扫码商户',
    related_value: '商户标识待确认',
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
  const meta = STATUS_META[row.status] || STATUS_META.pending
  return {
    id: row.id,
    trade_no: row.trade_no,
    type: row.type,
    type_label: TYPE_LABEL[row.type] || '交易',
    title: row.title,
    amount_display: row.amount_display,
    currency: row.currency,
    status: row.status,
    status_label: meta.label,
    status_tone: meta.tone,
    success_confirmed: meta.success_confirmed === true,
    created_at_label: formatTime(row.created_at),
    detail: {
      available: true,
      path: `/pages/transaction-detail/index?id=${encodeURIComponent(row.id)}`,
    },
    preview: true,
  }
}

export function buildTransactionList({
  page = 1,
  pageSize = 4,
  status = 'all',
  empty = false,
  queryFailed = false,
  unavailable = false,
} = {}) {
  const safeStatus = FILTERS.some((f) => f.id === status) ? status : 'all'
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式交易流水；支付/退款/到账分开展示',
    filters: clone(FILTERS),
    active_filter: safeStatus,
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
        title: '交易记录服务尚未接入',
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
        title: '交易记录加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let rows = empty ? [] : TXNS.slice().sort(
    (a, b) => new Date(b.created_at) - new Date(a.created_at),
  )
  if (safeStatus !== 'all') rows = rows.filter((r) => r.status === safeStatus)

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 4))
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
          title: '暂无交易记录',
          description: '支付或退款完成后将显示在此',
        }
      : null,
  }
}

export function buildTransactionDetail(id, {
  queryFailed = false,
  unavailable = false,
} = {}) {
  const txnId = String(id || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式交易详情；未确认状态不显示支付成功',
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '交易详情服务尚未接入',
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
        title: '交易详情加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  const row = TXNS.find((t) => t.id === txnId)
  if (!row) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: '交易不存在或无权查看',
        description: '请返回列表重新选择。',
        retryable: false,
        code: 'NOT_FOUND',
      },
    }
  }

  const meta = STATUS_META[row.status] || STATUS_META.pending
  const successConfirmed = meta.success_confirmed === true
  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    item: {
      id: row.id,
      trade_no: row.trade_no,
      type: row.type,
      type_label: TYPE_LABEL[row.type] || '交易',
      title: row.title,
      amount_display: row.amount_display,
      currency: row.currency,
      status: row.status,
      status_label: successConfirmed ? meta.label : (row.status === 'pending' ? '处理中（未确认）' : meta.label),
      status_tone: meta.tone,
      success_confirmed: successConfirmed,
      /** 未确认时禁止展示「支付成功」文案 */
      success_banner: successConfirmed ? '交易已确认成功（预览）' : '',
      channel: row.channel,
      channel_kind: row.channel_kind || 'default',
      channel_badge: row.channel_kind === 'scan' ? '扫码渠道' : '',
      created_at_label: formatTime(row.created_at),
      paid_at_label: formatTime(row.paid_at) || (successConfirmed ? '' : '尚未确认'),
      related_label: row.related_label,
      related_value: row.related_value,
      copyable_trade_no: true,
      /** 扫码详情亦不提供重新发起支付 */
      repay_enabled: false,
      timeline: [
        {
          id: 't1',
          title: '已创建',
          time: formatTime(row.created_at),
          description: '交易单据已生成（预览）。',
          done: true,
        },
        {
          id: 't2',
          title: successConfirmed ? '已确认' : '待确认',
          time: formatTime(row.paid_at),
          description: successConfirmed
            ? '服务端已确认（预览样例，非正式资金结果）。'
            : '尚未获得服务端成功确认，不显示支付成功。',
          done: successConfirmed,
        },
      ],
      preview: true,
    },
  }
}
