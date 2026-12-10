/**
 * 售后进度详情 UI 预览。
 * 状态、单号、商品、申请/核准/实际退款、时间轴事件均由本接口显式下发；
 * 不把申请通过等同到账；不编造预计到账或模板节点；preview=true 非正式售后。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const PENDING_AMOUNT_LABEL = '待核验'

function amountField(display, value) {
  if (display == null || display === '') {
    return {
      value: null,
      display: PENDING_AMOUNT_LABEL,
      pending: true,
    }
  }
  return {
    value: value == null ? null : String(value),
    display: String(display),
    pending: false,
  }
}

const PROCESSING = {
  id: 'fixture-asr-001',
  ticket_no: 'DEMO-001',
  ticket_no_copyable: true,
  query_ok: true,
  status: 'processing',
  status_label: '售后处理中',
  status_desc: '请留意售后处理进展',
  status_icon: 'clock',
  status_tone: 'active',
  product: {
    name: '示例商品 A',
    spec_label: '标准款 · 仅退款（示例）',
    cover_url: '',
  },
  refund: {
    applied: amountField('¥29.90', '29.90'),
    approved: amountField(null, null),
    received: amountField(null, null),
  },
  events: [
    {
      id: 'ev-1',
      title: '申请已受理',
      display_time: '2026-12-08 11:20',
      occurred_at: '2026-12-08 11:20',
      current: true,
    },
    {
      id: 'ev-2',
      title: '提交售后申请',
      display_time: '2026-12-08 10:20',
      occurred_at: '2026-12-08 10:20',
      current: false,
    },
  ],
  note: '设计示例 · 非真实售后交易',
  preview: true,
  policy_confirmed: false,
  source: 'ui_fixture',
}

const COMPLETED = {
  id: 'fixture-asr-002',
  ticket_no: 'DEMO-002',
  ticket_no_copyable: true,
  query_ok: true,
  status: 'completed',
  status_label: '退款已完成',
  status_desc: '实际退款结果已核验',
  status_icon: 'check',
  status_tone: 'active',
  product: {
    name: '示例商品 B',
    spec_label: '家庭装 · 退货退款（示例）',
    cover_url: '',
  },
  refund: {
    applied: amountField('¥59.00', '59.00'),
    approved: amountField('¥59.00', '59.00'),
    received: amountField('¥59.00', '59.00'),
  },
  events: [
    {
      id: 'ev-c1',
      title: '退款已完成',
      display_time: '2026-12-08 15:30',
      occurred_at: '2026-12-08 15:30',
      current: true,
    },
    {
      id: 'ev-c2',
      title: '申请已受理',
      display_time: '2026-12-08 11:20',
      occurred_at: '2026-12-08 11:20',
      current: false,
    },
    {
      id: 'ev-c3',
      title: '提交售后申请',
      display_time: '2026-12-08 10:20',
      occurred_at: '2026-12-08 10:20',
      current: false,
    },
  ],
  note: '设计示例 · 非真实售后交易',
  preview: true,
  policy_confirmed: false,
  source: 'ui_fixture',
}

/**
 * @param {string} afterSalesId
 * @param {{ unavailable?: boolean }} [options]
 */
export function buildAfterSalesProgress(afterSalesId, { unavailable = false } = {}) {
  const id = String(afterSalesId || '')

  if (unavailable || id === 'fixture-asr-error' || id === 'error') {
    return {
      id: id || 'unknown',
      query_ok: false,
      contract_ready: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      status: 'query_failed',
      status_label: '售后进度查询失败',
      status_desc: '请检查网络后重新查询',
      status_icon: 'alert',
      ticket_no: null,
      ticket_no_copyable: false,
      product: null,
      refund: null,
      events: [],
      error: {
        title: '售后进度查询失败',
        description: '请检查网络后重新查询',
        retryable: true,
      },
      note: '售后进度接口暂不可用（UI 预览态），禁止伪造退款结果。',
    }
  }

  if (!id) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  if (id === 'fixture-asr-002' || id === 'DEMO-002') {
    return clone(COMPLETED)
  }

  if (id === 'fixture-asr-001' || id === 'DEMO-001') {
    return clone(PROCESSING)
  }

  // 未知 ID：明确不可用，不伪造进度
  return {
    id,
    query_ok: false,
    contract_ready: false,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    status: 'query_failed',
    status_label: '售后进度暂不可用',
    status_desc: '未找到可授权的售后进度',
    status_icon: 'alert',
    ticket_no: null,
    ticket_no_copyable: false,
    product: null,
    refund: null,
    events: [],
    error: {
      title: '售后进度暂不可用',
      description: '未找到可授权的售后进度，或接口尚未开放。',
      retryable: true,
    },
    note: '售后进度未接入正式契约；禁止伪造进度与到账。',
  }
}
