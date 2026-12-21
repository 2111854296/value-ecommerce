/**
 * 发表商品评价 UI 预览。
 * 商品/规格来自订单快照；评分刻度、字数/图片上限、匿名与提交资格均由本接口显式下发。
 * policy_confirmed=false 时绝不确认提交成功；preview=true 非正式评价写入。
 */

import { buildOrderFixtureDetail } from './order-fixtures.js'

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

/** 预览字段：正式评价政策确认前仅供 UI，不代表已批准业务规则 */
const PREVIEW_POLICY = {
  policy_confirmed: false,
  rating_max: 5,
  rating_required: true,
  content_required: true,
  content_max_length: 500,
  content_placeholder: '分享您的真实购物体验',
  media_optional: true,
  media_max_count: 6,
  media_max_size_bytes: 5 * 1024 * 1024,
  media_accept: ['image/jpeg', 'image/png', 'image/webp'],
  media_upload_enabled: false,
  anonymous_supported: true,
  anonymous_default: false,
  anonymous_label: '匿名评价 (如支持)',
  note: '评价写入接口未正式接入；字数/图片上限与匿名为 UI 预览字段，正式规则以服务端为准。提交不会产生真实评价。',
  submit_blocked_reason: '提交失败，内容已保留，请重试',
}

let mediaSeq = 0

function formatSpecLabel(raw) {
  const text = String(raw || '').trim()
  if (!text) return '已购规格：待确认'
  if (text.startsWith('已购')) return text
  const stripped = text.replace(/^规格[：:\s]*/, '')
  return `已购规格：${stripped || '待确认'}`
}

function pickReviewItem(order, itemIndex = 0) {
  const items = Array.isArray(order?.items) ? order.items : []
  if (!items.length) return null
  const index = Math.max(0, Math.min(items.length - 1, Number(itemIndex) || 0))
  const first = items[index]
  return {
    item_index: index,
    name: first.name || first.sku_name_snapshot || '商品',
    spec_label: formatSpecLabel(first.spec_label),
    cover_url: first.cover_url || '',
    quantity: first.quantity || 1,
    unit_price: first.unit_price,
    display_price: first.display_price || null,
    product_id: first.product_id || first.sku_id || null,
  }
}

function isEligible(order) {
  const detailActions = Array.isArray(order?.detail_actions) ? order.detail_actions : []
  const listActions = Array.isArray(order?.actions) ? order.actions : []
  return [...detailActions, ...listActions].some((action) => action?.id === 'review')
}

/**
 * @param {string} orderId
 * @param {{ itemIndex?: number, unavailable?: boolean }} [options]
 */
export function buildWriteReviewPreview(orderId, {
  itemIndex = 0,
  unavailable = false,
} = {}) {
  const id = String(orderId || '')
  if (!id) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  if (unavailable || id === 'fixture-write-review-error') {
    return {
      order_id: id,
      eligible: false,
      eligibility_message: '评价表单暂不可用',
      query_ok: false,
      can_submit: false,
      policy_confirmed: false,
      item: null,
      rating_max: 5,
      rating_required: true,
      content_required: true,
      content_max_length: 500,
      content_placeholder: '分享您的真实购物体验',
      media_optional: true,
      media_max_count: 0,
      media_upload_enabled: false,
      anonymous_supported: false,
      anonymous_default: false,
      error: {
        title: '评价表单加载失败',
        description: '请检查网络后重试',
        retryable: true,
      },
      submit_blocked_reason: '评价提交暂不可用。',
      source: 'ui_fixture',
      preview: true,
      note: '商品评价写入接口暂不可用（UI 预览态），禁止伪造评价成功。',
    }
  }

  const detail = buildOrderFixtureDetail(id)
  const order = detail?.record
  if (!order) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  const eligible = isEligible(order)
  const item = pickReviewItem(order, itemIndex)
  const policy = clone(PREVIEW_POLICY)

  return {
    order_id: order.public_id,
    order_no: order.order_no || order.public_id,
    status: order.status,
    status_label: order.status_label,
    eligible,
    eligibility_message: eligible
      ? ''
      : '当前订单状态暂不支持发表评价（预览校验）。',
    query_ok: true,
    item,
    rating_max: policy.rating_max,
    rating_required: policy.rating_required,
    content_required: policy.content_required,
    content_max_length: policy.content_max_length,
    content_placeholder: policy.content_placeholder,
    media_optional: policy.media_optional,
    media_max_count: policy.media_max_count,
    media_max_size_bytes: policy.media_max_size_bytes,
    media_accept: policy.media_accept,
    media_upload_enabled: policy.media_upload_enabled,
    anonymous_supported: policy.anonymous_supported,
    anonymous_default: policy.anonymous_default,
    anonymous_label: policy.anonymous_label,
    can_submit: false,
    policy_confirmed: policy.policy_confirmed,
    submit_blocked_reason: policy.submit_blocked_reason,
    source: 'ui_fixture',
    preview: true,
    note: policy.note,
  }
}

/** 本地草稿图登记：非正式媒体上传成功 */
export function attachWriteReviewMedia(orderId, payload = {}) {
  const preview = buildWriteReviewPreview(orderId)
  if (!preview.eligible) {
    const error = new Error(preview.eligibility_message || '不可发表评价')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (!preview.media_upload_enabled) {
    // 仍返回本地草稿句柄供 UI 预览/删除，不代表授权上传成功
    mediaSeq += 1
    return {
      media_id: `local-draft-${mediaSeq}`,
      preview_url: payload?.preview_url || '',
      uploaded: false,
      draft: true,
      message: '媒体上传接口未开放，图片仅保留在本地草稿。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  mediaSeq += 1
  return {
    media_id: `fixture-media-${mediaSeq}`,
    preview_url: payload?.preview_url || '',
    uploaded: true,
    draft: false,
    source: 'ui_fixture',
    preview: true,
  }
}

export function submitWriteReview(orderId, payload = {}) {
  const preview = buildWriteReviewPreview(orderId)
  if (!preview.eligible) {
    const error = new Error(preview.eligibility_message || '不可发表评价')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  const rating = Number(payload?.rating)
  const content = String(payload?.content || '').trim()
  const mediaIds = Array.isArray(payload?.media_ids) ? payload.media_ids.map(String) : []
  const anonymous = Boolean(payload?.anonymous)

  if (preview.rating_required && (!Number.isFinite(rating) || rating < 1 || rating > preview.rating_max)) {
    const error = new Error('请选择商品评分')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (preview.content_required && !content) {
    const error = new Error('请填写文字评价')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (content.length > preview.content_max_length) {
    const error = new Error('文字评价超出上限')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (mediaIds.length > preview.media_max_count) {
    const error = new Error('评价图片数量超出上限')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  if (anonymous && !preview.anonymous_supported) {
    const error = new Error('当前不支持匿名评价')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  // 政策未确认：一律不确认成功，不写入真实评价
  return {
    order_id: preview.order_id,
    accepted: false,
    confirmed: false,
    can_submit: false,
    policy_confirmed: false,
    message: preview.submit_blocked_reason || '提交失败，内容已保留，请重试',
    keep_draft: true,
    source: 'ui_fixture',
    preview: true,
  }
}
