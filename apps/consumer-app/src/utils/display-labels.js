/**
 * 接口原始编码 → 客户可读中文。
 * 仅做展示映射：未知编码原样保留，不推断业务结论（不等于到账/已开票/已退款）。
 */

const AFTER_SALES_STATE = {
  submitted: '已提交',
  pending: '待处理',
  processing: '处理中',
  merchant_reviewing: '商家审核中',
  approved: '已通过',
  rejected: '未通过',
  closed: '已关闭',
  cancelled: '已取消',
  completed: '已完成',
}

const AFTER_SALES_KIND = {
  refund_only: '仅退款',
  return_refund: '退货退款',
  exchange: '换货',
}

const AFTER_SALES_REASON = {
  quality: '商品质量问题',
  not_as_described: '与描述不符',
  wrong_item: '发错商品',
  damaged: '商品破损',
  no_longer_needed: '不想要了',
  other: '其他原因',
}

function normalizeKey(value) {
  return value == null ? '' : String(value).trim().toLowerCase()
}

function pick(map, value, fallback = '') {
  const raw = value == null ? '' : String(value).trim()
  if (!raw) return fallback
  return map[normalizeKey(raw)] || raw
}

export function afterSalesStateLabel(value) {
  return pick(AFTER_SALES_STATE, value, '状态待确认')
}

export function afterSalesKindLabel(value) {
  return pick(AFTER_SALES_KIND, value, '')
}

export function afterSalesReasonLabel(value) {
  return pick(AFTER_SALES_REASON, value, '')
}

/**
 * 带时区的 ISO（…Z / +08:00）转设备本地时间；无时区字符串仅规整格式。
 * 2026-12-08T02:20:00Z → 2026-12-08 10:20（东八区）
 */
export function formatDisplayTime(value, empty = '—') {
  if (value == null || value === '') return empty
  const raw = String(value).trim()
  if (/[zZ]$|[+-]\d{2}:?\d{2}$/.test(raw) && /^\d{4}-\d{2}-\d{2}T/.test(raw)) {
    const d = new Date(raw)
    if (!Number.isNaN(d.getTime())) {
      const pad = (n) => String(n).padStart(2, '0')
      return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
    }
  }
  const matched = raw.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/)
  if (matched) return `${matched[1]}-${matched[2]}-${matched[3]} ${matched[4]}:${matched[5]}`
  return raw
}

const ONBOARDING_STATE = {
  pending: '审核中',
  submitted: '已提交',
  reviewing: '审核中',
  approved: '已通过',
  rejected: '未通过',
  supplement: '待补充资料',
}

export function onboardingStateLabel(value) {
  const raw = value == null ? '' : String(value).trim()
  if (!raw) return '已记录'
  return ONBOARDING_STATE[raw.toLowerCase()] || raw
}

/** 演示夹具编号不对客户展示；正式编号过长时折叠中间 */
export function friendlyRef(value, prefix = '') {
  const raw = value == null ? '' : String(value).trim()
  if (!raw) return '—'
  if (raw.startsWith('fixture-order-detail-')) return `${prefix}${raw.replace('fixture-order-detail-', '')}`
  if (raw.startsWith('fixture-order-pay-')) return `${prefix}${raw.replace('fixture-order-pay-', '')}`
  if (raw.startsWith('refund_demo_')) return `${prefix}${raw.replace('refund_demo_', '')}`
  if (raw.length <= 14) return raw
  return `${raw.slice(0, 6)}…${raw.slice(-4)}`
}
