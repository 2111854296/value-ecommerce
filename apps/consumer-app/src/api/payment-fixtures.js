/**
 * UI 预览样例支付意图。非正式支付：金额取自结算样例核验，截止时间由服务端时钟给出，
 * 渠道列表仅供样式预览；attempt 永不返回服务端确认成功，不发起真实扣款。
 */

import { previewCartCheckout } from './cart-fixtures.js'

/** UI fixture 预览窗；正式支付时限待业务规则确认，不得当作正式政策。 */
const PREVIEW_WINDOW_SECONDS = 15 * 60

const METHOD_CATALOG = [
  {
    id: 'wechat',
    label: '微信支付',
    icon_kind: 'neutral',
    mark: '微',
    tone: 'wechat',
  },
  {
    id: 'alipay',
    label: '支付宝支付',
    icon_kind: 'neutral',
    mark: '支',
    tone: 'alipay',
  },
  {
    id: 'bank',
    label: '银行卡支付',
    icon_kind: 'asset',
    icon: 'bank',
    tone: 'bank',
  },
]

let intents = new Map()

function money(value) {
  return Math.round(Number(value) * 100) / 100
}

function displayMoney(value) {
  return `¥${money(value).toFixed(2)}`
}

function nowSec() {
  return Math.floor(Date.now() / 1000)
}

function resolveAmount(orderId, itemIds) {
  if (Array.isArray(itemIds) && itemIds.length) {
    const preview = previewCartCheckout(itemIds)
    return {
      amount: money(preview.summary.payable_amount),
      display_amount: preview.summary.display_total,
      item_ids: preview.item_ids,
      currency: 'CNY',
    }
  }

  // 默认演示单：仅富士苹果一行，金额来自购物车结算核验，非硬编码页面文案
  const preview = previewCartCheckout(['fixture-cart-fuji'])
  return {
    amount: money(preview.summary.payable_amount),
    display_amount: preview.summary.display_total,
    item_ids: preview.item_ids,
    currency: 'CNY',
    order_id: orderId || 'fixture-pay-order',
  }
}

function buildMethods() {
  // 微信/支付宝官方高清品牌标在仓库中缺失（仅有 reference 低清裁片，禁止使用）；
  // 预览返回中性文字标识；银行卡使用 production SVG。
  return METHOD_CATALOG.map((method) => ({
    ...method,
    available: true,
    brand_asset_missing: method.icon_kind === 'neutral',
  }))
}

function decorateIntent(intent) {
  const serverNow = nowSec()
  const remaining = Math.max(0, intent.expires_at - serverNow)
  const timedOut = remaining <= 0
  return {
    order_id: intent.order_id,
    amount: intent.amount,
    display_amount: intent.display_amount,
    currency: intent.currency,
    item_ids: intent.item_ids,
    server_now: serverNow,
    expires_at: intent.expires_at,
    remaining_seconds: remaining,
    timed_out: timedOut,
    methods: intent.methods,
    selected_method: intent.selected_method,
    status: timedOut ? 'timeout' : intent.status,
    can_pay: false,
    pay_blocked_reason: timedOut
      ? '支付已超时，请返回重新下单。'
      : '正式支付渠道未开放；当前为 UI 预览，不会扣款或确认成功。',
    source: 'ui_fixture',
    preview: true,
    note: '支付预览：金额经结算核验；倒计时由服务端时钟给出；微信/支付宝官方品牌标缺失，预览用中性文字标识；不发起真实支付。',
    brand_assets_blocked: [
      'wechat_official_logo_missing',
      'alipay_official_logo_missing',
    ],
  }
}

export function buildPaymentPreview({ orderId = '', itemIds = null } = {}) {
  const resolved = resolveAmount(orderId, itemIds)
  const id = String(orderId || resolved.order_id || 'fixture-pay-order')
  const existing = intents.get(id)
  const expiresAt = existing?.expires_at && existing.expires_at > nowSec()
    ? existing.expires_at
    : nowSec() + PREVIEW_WINDOW_SECONDS

  const intent = {
    order_id: id,
    amount: resolved.amount,
    display_amount: resolved.display_amount,
    currency: resolved.currency || 'CNY',
    item_ids: resolved.item_ids || [],
    expires_at: expiresAt,
    methods: buildMethods(),
    selected_method: existing?.selected_method || 'wechat',
    status: 'awaiting_payment',
  }
  intents.set(id, intent)
  return decorateIntent(intent)
}

export function selectPaymentMethod(orderId, methodId) {
  const preview = buildPaymentPreview({ orderId })
  const intent = intents.get(preview.order_id)
  if (!intent) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }
  const method = intent.methods.find((item) => item.id === methodId && item.available)
  if (!method) {
    const error = new Error('支付方式不可用')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }
  intent.selected_method = method.id
  intents.set(intent.order_id, intent)
  return decorateIntent(intent)
}

/**
 * 尝试支付：UI fixture 永不返回服务端确认成功。
 * status: blocked | timeout | failed | cancelled | pending_unconfirmed
 */
export function attemptPayment(orderId, { methodId, action = 'pay' } = {}) {
  const preview = buildPaymentPreview({ orderId })
  const intent = intents.get(preview.order_id)
  if (!intent) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  if (action === 'cancel') {
    intent.status = 'cancelled'
    intents.set(intent.order_id, intent)
    return {
      ...decorateIntent(intent),
      attempt: {
        accepted: false,
        confirmed: false,
        status: 'cancelled',
        message: '已取消支付，未扣款。',
      },
    }
  }

  const live = decorateIntent(intent)
  if (live.timed_out) {
    return {
      ...live,
      attempt: {
        accepted: false,
        confirmed: false,
        status: 'timeout',
        message: '支付已超时，请返回重新下单。',
      },
    }
  }

  const method = intent.methods.find((item) => item.id === (methodId || intent.selected_method))
  if (!method || !method.available) {
    return {
      ...live,
      attempt: {
        accepted: false,
        confirmed: false,
        status: 'failed',
        message: '所选支付方式不可用。',
      },
    }
  }

  intent.selected_method = method.id
  intent.status = 'awaiting_payment'
  intents.set(intent.order_id, intent)

  return {
    ...decorateIntent(intent),
    attempt: {
      accepted: false,
      confirmed: false,
      status: 'blocked',
      message: '正式支付未开放，服务端未确认成功，未发起扣款。',
    },
  }
}

/**
 * 支付结果查询。绿色成功态仅当服务端 confirmed===true 且 status==='succeeded'。
 * UI 预览可用 order_id=fixture-pay-success 查看成功布局；其他默认待确认/失败不显示绿勾。
 */
export function buildPaymentResult({ orderId = '', statusHint = '' } = {}) {
  const id = String(orderId || 'fixture-pay-order').trim() || 'fixture-pay-order'
  const hint = String(statusHint || '').trim().toLowerCase()
  const amountInfo = resolveAmount(id, null)

  let status = 'pending_unconfirmed'
  let confirmed = false
  let title = '支付结果待确认'
  let message = '服务端尚未确认支付成功，请稍后在订单中查看。'

  const forceSuccess = id === 'fixture-pay-success' || hint === 'succeeded' || hint === 'success'
  const forceFailed = id === 'fixture-pay-failed' || hint === 'failed'
  const forceCancelled = id === 'fixture-pay-cancelled' || hint === 'cancelled'
  const forceTimeout = id === 'fixture-pay-timeout' || hint === 'timeout'

  if (forceSuccess) {
    // UI fixture：仅该样例订单标记为服务端已确认成功，供成功态视觉验收；非正式扣款凭证。
    status = 'succeeded'
    confirmed = true
    title = '支付成功'
    message = ''
  } else if (forceFailed) {
    status = 'failed'
    confirmed = false
    title = '支付失败'
    message = '支付未成功，请返回订单后重试。'
  } else if (forceCancelled) {
    status = 'cancelled'
    confirmed = false
    title = '支付已取消'
    message = '未完成支付，订单未扣款。'
  } else if (forceTimeout) {
    status = 'timeout'
    confirmed = false
    title = '支付已超时'
    message = '支付超时，请重新下单。'
  }

  const orderNo = buildFixtureOrderNo(id, status)
  const showSuccessIcon = confirmed === true && status === 'succeeded'

  return {
    order_id: id,
    order_no: orderNo,
    public_id: null,
    amount: amountInfo.amount,
    display_amount: amountInfo.display_amount,
    currency: amountInfo.currency || 'CNY',
    status,
    confirmed,
    show_success_icon: showSuccessIcon,
    title,
    message,
    view_order_path: showSuccessIcon || status !== 'pending_unconfirmed'
      ? '/pages/orders/index'
      : '/pages/orders/index',
    source: 'ui_fixture',
    preview: true,
    note: showSuccessIcon
      ? 'UI 预览成功态：仅 fixture-pay-success 由服务端样例标记 confirmed；非正式支付凭证。'
      : '支付结果待服务端确认；未确认前不展示成功绿勾。',
  }
}

function buildFixtureOrderNo(orderId, status) {
  const stamp = new Date()
  const y = stamp.getFullYear()
  const m = String(stamp.getMonth() + 1).padStart(2, '0')
  const d = String(stamp.getDate()).padStart(2, '0')
  let hash = 0
  const key = String(orderId || 'order')
  for (let i = 0; i < key.length; i += 1) hash = (hash * 31 + key.charCodeAt(i)) >>> 0
  const serial = String(hash % 100000000).padStart(8, '0')
  const flag = status === 'succeeded' ? '1' : '0'
  return `${y}${m}${d}${flag}${serial}`
}

export function resetPaymentFixtures() {
  intents = new Map()
}
