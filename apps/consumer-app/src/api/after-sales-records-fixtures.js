/**
 * 售后记录列表 UI 预览。
 * 筛选口径、状态文案、申请/核准/到账金额均由本接口显式下发；
 * 前端不自定售后状态归类或退款公式；preview=true 非正式售后交易。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'processing', label: '处理中' },
  { id: 'closed', label: '已结束' },
]

function buildSeedRecords() {
  return [
    {
      id: 'fixture-asr-001',
      ticket_no: 'DEMO-001',
      status: 'processing',
      status_group: 'processing',
      status_label: '处理中',
      status_tone: 'active',
      type_id: 'refund_only',
      type_label: '仅退款',
      created_at: '2026-12-08 10:20',
      display_created_at: '2026-12-08 10:20',
      // 金额三者分立：申请 ≠ 核准 ≠ 到账；未返回则不展示
      applied_amount: '29.90',
      display_applied_amount: '¥29.90',
      approved_amount: null,
      display_approved_amount: null,
      received_amount: null,
      display_received_amount: null,
      amount_caption: '申请退款',
      product: {
        name: '示例商品 A',
        spec_label: '规格：标准款（示例）',
        cover_url: '',
      },
      progress: {
        available: true,
        path: '/pages/after-sales-progress/index?id=fixture-asr-001',
        message: '',
      },
      show_progress_action: true,
      preview: true,
    },
    {
      id: 'fixture-asr-002',
      ticket_no: 'DEMO-002',
      status: 'closed',
      status_group: 'closed',
      status_label: '已结束',
      status_tone: 'muted',
      type_id: 'return_refund',
      type_label: '退货退款',
      created_at: '2026-12-06 16:05',
      display_created_at: '2026-12-06 16:05',
      applied_amount: '59.00',
      display_applied_amount: '¥59.00',
      approved_amount: '59.00',
      display_approved_amount: '¥59.00',
      received_amount: '59.00',
      display_received_amount: '¥59.00',
      amount_caption: '申请退款',
      product: {
        name: '示例商品 B',
        spec_label: '规格：家庭装（示例）',
        cover_url: '',
      },
      progress: {
        available: true,
        path: '/pages/after-sales-progress/index?id=fixture-asr-002',
        message: '',
      },
      show_progress_action: true,
      preview: true,
    },
  ]
}

/**
 * @param {{ filter?: string, page?: number, pageSize?: number, unavailable?: boolean, empty?: boolean }} [options]
 */
export function buildAfterSalesRecords({
  filter = 'all',
  page = 1,
  pageSize = 10,
  unavailable = false,
  empty = false,
} = {}) {
  if (unavailable) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      filters: FILTERS.map((item) => ({ ...item })),
      active_filter: 'all',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '售后记录加载失败',
        description: '请检查网络后重新查询',
        retryable: true,
      },
      note: '售后记录接口暂不可用（UI 预览态），禁止伪造售后与退款。',
    }
  }

  if (empty) {
    return {
      contract_ready: true,
      query_ok: true,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      filters: FILTERS.map((item) => ({ ...item })),
      active_filter: 'all',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      empty: {
        title: '暂无售后记录',
        description: '当前筛选下没有售后记录',
      },
      note: '本地 UI 预览：当前无售后记录。',
    }
  }

  const all = buildSeedRecords()
  const filterId = String(filter || 'all')
  const known = FILTERS.some((item) => item.id === filterId) ? filterId : 'all'
  const filtered = known === 'all'
    ? all
    : all.filter((item) => item.status_group === known)

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 10))
  const offset = (safePage - 1) * safeSize
  const slice = filtered.slice(offset, offset + safeSize)

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    filters: FILTERS.map((item) => ({ ...item })),
    active_filter: known,
    items: slice.map((item) => clone(item)),
    page: safePage,
    page_size: safeSize,
    total: filtered.length,
    has_more: offset + slice.length < filtered.length,
    empty: filtered.length === 0
      ? {
          title: '暂无售后记录',
          description: '当前筛选下没有售后记录',
          kind: 'filter_empty',
        }
      : null,
    note: '以上为设计示例 · 没有真实售后交易',
  }
}
