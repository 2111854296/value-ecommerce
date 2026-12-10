/**
 * UI 预览售后申请。政策未确认：类型/字数/凭证上限仅作预览字段由接口下发，
 * 前端不得当作已批准业务规则；提交与上传均不伪造成功退款。
 */

import { buildOrderFixtureDetail } from './order-fixtures.js'

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

/** 预览字段：正式售后政策确认前仅供 UI，不代表已批准规则 */
const PREVIEW_POLICY = {
  policy_confirmed: false,
  description_max_length: 200,
  evidence_max_count: 6,
  evidence_max_size_bytes: 5 * 1024 * 1024,
  evidence_accept: ['image/jpeg', 'image/png', 'image/webp'],
  types: [
    { id: 'refund_only', label: '仅退款' },
    { id: 'return_refund', label: '退货退款' },
    { id: 'exchange', label: '换货' },
  ],
  default_type_id: 'return_refund',
  reasons: [
    { id: 'quality', label: '商品质量问题' },
    { id: 'wrong_item', label: '发错货/漏发' },
    { id: 'damaged', label: '包装破损' },
    { id: 'not_as_described', label: '与描述不符' },
    { id: 'other', label: '其他原因' },
  ],
  note: '售后政策未确认；类型/描述上限/凭证数量为 UI 预览字段，正式规则以服务端为准。提交不会产生真实退款。',
}

let evidenceSeq = 0

function pickPrimaryItem(order) {
  const items = Array.isArray(order?.items) ? order.items : []
  if (!items.length) return null
  const first = items[0]
  return {
    name: first.name || first.sku_name_snapshot || '商品',
    spec_label: first.spec_label || '规格待确认',
    cover_url: first.cover_url || '',
    quantity: first.quantity || 1,
    unit_price: first.unit_price,
    display_price: first.display_price || null,
  }
}

function isEligible(order) {
  // 预览：仅有 after_sales 详情动作的订单可进入申请页；正式资格以后端为准
  const detailActions = Array.isArray(order?.detail_actions) ? order.detail_actions : []
  const listActions = Array.isArray(order?.actions) ? order.actions : []
  return [...detailActions, ...listActions].some((action) => action?.id === 'after_sales')
}

export function buildAfterSalesPreview(orderId) {
  const detail = buildOrderFixtureDetail(orderId)
  const order = detail.record
  const eligible = isEligible(order)
  const item = pickPrimaryItem(order)
  const policy = clone(PREVIEW_POLICY)

  return {
    order_id: order.public_id,
    order_no: order.order_no || order.public_id,
    status: order.status,
    status_label: order.status_label,
    eligible,
    eligibility_message: eligible
      ? ''
      : '当前订单状态暂不支持申请售后（预览校验）。',
    item,
    types: policy.types,
    default_type_id: policy.default_type_id,
    reasons: policy.reasons,
    description_max_length: policy.description_max_length,
    evidence_max_count: policy.evidence_max_count,
    evidence_max_size_bytes: policy.evidence_max_size_bytes,
    evidence_accept: policy.evidence_accept,
    can_submit: false,
    policy_confirmed: policy.policy_confirmed,
    submit_blocked_reason: '正式售后/退款政策未确认，申请未提交。',
    source: 'ui_fixture',
    preview: true,
    note: policy.note,
  }
}

export function uploadAfterSalesEvidence(orderId, payload = {}) {
  buildAfterSalesPreview(orderId) // 校验订单存在
  const name = String(payload?.file_name || 'evidence.jpg')
  const mime = String(payload?.mime_type || 'image/jpeg')
  const size = Number(payload?.size_bytes || 0)
  const preview = buildAfterSalesPreview(orderId)

  if (!preview.eligible) {
    const error = new Error(preview.eligibility_message || '不可申请售后')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (size > 0 && size > preview.evidence_max_size_bytes) {
    const error = new Error('凭证文件过大')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (preview.evidence_accept?.length && mime && !preview.evidence_accept.includes(mime)) {
    const error = new Error('凭证格式不支持')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  evidenceSeq += 1
  return {
    evidence_id: `fixture-evidence-${evidenceSeq}`,
    file_name: name,
    mime_type: mime,
    preview_url: payload?.preview_url || '',
    accepted: true,
    confirmed: false,
    source: 'ui_fixture',
    preview: true,
    note: '凭证仅本地预览登记，非正式上传存储。',
  }
}

export function submitAfterSalesRequest(orderId, payload = {}) {
  const preview = buildAfterSalesPreview(orderId)
  if (!preview.eligible) {
    const error = new Error(preview.eligibility_message || '不可申请售后')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  const typeId = String(payload?.type_id || '')
  const reasonId = String(payload?.reason_id || '')
  const description = String(payload?.description || '')
  const evidenceIds = Array.isArray(payload?.evidence_ids) ? payload.evidence_ids.map(String) : []

  const typeOk = preview.types.some((item) => item.id === typeId)
  if (!typeOk) {
    const error = new Error('售后类型不可用')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (!reasonId || !preview.reasons.some((item) => item.id === reasonId)) {
    const error = new Error('请选择问题原因')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (description.length > preview.description_max_length) {
    const error = new Error('问题描述超出上限')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (evidenceIds.length > preview.evidence_max_count) {
    const error = new Error('凭证数量超出上限')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  // 政策未确认：一律不确认成功，不创建真实退款
  return {
    order_id: preview.order_id,
    accepted: false,
    confirmed: false,
    can_submit: false,
    policy_confirmed: false,
    message: preview.submit_blocked_reason,
    source: 'ui_fixture',
    preview: true,
  }
}
