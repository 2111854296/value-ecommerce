/**
 * C20-1 本人入驻申请投影：仅 id/legal_name/merchant_kind/review_status/时间。
 * 不推断审核结论、不授予开店授权、不展示证照原文。
 */

function formatTime(value) {
  if (value == null || value === '') return ''
  const raw = String(value)
  const d = new Date(raw)
  if (Number.isNaN(d.getTime())) return raw
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function statusTone(reviewStatus) {
  const key = String(reviewStatus || '').toLowerCase()
  if (!key) return 'processing'
  if (/(reject|fail|deny|拒绝|驳回)/.test(key)) return 'partial'
  if (/(pass|approv|success|通过|同意)/.test(key)) return 'processing'
  return 'processing'
}

export function mapOnboardingApplication(raw) {
  if (!raw || typeof raw !== 'object') return null
  const id = raw.id == null ? '' : String(raw.id).trim()
  if (!id) return null
  const reviewStatus = raw.review_status == null ? '' : String(raw.review_status)
  const submittedLabel = formatTime(raw.submitted_at)
  const reviewedLabel = formatTime(raw.reviewed_at)
  const timeline = [
    {
      id: 'submitted',
      title: '已提交申请',
      time: submittedLabel,
      description: '申请已进入平台记录（非 draft）。',
      done: true,
    },
  ]
  if (reviewedLabel) {
    timeline.push({
      id: 'reviewed',
      title: '已有审核时间记录',
      time: reviewedLabel,
      description: `服务端状态：${reviewStatus || '—'}（仅原始状态，不推断结论）`,
      done: true,
    })
  } else {
    timeline.push({
      id: 'waiting',
      title: '等待审核更新',
      time: '',
      description: '仅展示已记录状态，不推断完成时间或开店授权。',
      done: false,
    })
  }

  return {
    id,
    application_no: id,
    shop_name_masked: raw.legal_name == null ? '—' : String(raw.legal_name),
    status: reviewStatus || 'recorded',
    status_label: reviewStatus || '已记录',
    status_tone: statusTone(reviewStatus),
    submitted_at: raw.submitted_at || '',
    submitted_at_label: submittedLabel || '—',
    reviewed_at: raw.reviewed_at || null,
    identity_redacted: true,
    materials_summary: [
      { label: '主体类型', value: raw.merchant_kind == null || raw.merchant_kind === '' ? '—' : String(raw.merchant_kind) },
      { label: '审核状态', value: reviewStatus || '—' },
      { label: '证照材料', value: '不在此展示原文' },
    ],
    timeline,
    notice: '仅展示本人已提交申请的记录状态；不授予商家角色，不视为开店授权。',
    action: {
      enabled: true,
      label: '返回入驻说明',
      path: '/pages/merchant-join/index',
    },
  }
}

export function buildMerchantProgressFromOnboarding(raw, { preview = false } = {}) {
  const item = mapOnboardingApplication(raw)
  if (!item) return null
  return {
    query_ok: true,
    preview,
    policy_confirmed: false,
    note: preview
      ? 'UI 预览或联调数据；非正式开店授权。'
      : '来自本人入驻申请只读接口；不推断审核结论。',
    item,
  }
}
