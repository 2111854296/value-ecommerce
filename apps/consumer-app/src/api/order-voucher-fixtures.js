/**
 * 订单结算页代金券候选 UI 预览。
 * 可用/不可用、不可用原因、预计抵扣额均由本接口显式下发；
 * 面额 ≠ 抵扣额；不定义叠加/互斥/满减公式；preview=true 非正式可核销。
 */

import { previewCartCheckout } from './cart-fixtures.js'

function fingerprint(itemIds = []) {
  return [...itemIds].map(String).sort().join(',')
}

/**
 * @param {{
 *   itemIds?: string[]|null,
 *   selectedId?: string|null,
 *   addressId?: string|null,
 *   unavailable?: boolean,
 * }} [options]
 */
export function buildOrderVoucherOptions({
  itemIds = null,
  selectedId = null,
  addressId = null,
  unavailable = false,
} = {}) {
  if (unavailable) {
    return {
      contract_ready: false,
      preview: true,
      policy_confirmed: false,
      tip: '优惠以本次订单服务端核验结果为准',
      available: [],
      unavailable: [],
      available_count: 0,
      unavailable_count: 0,
      sample_badge: '',
      estimated_discount: {
        amount: null,
        display: '待核验',
      },
      can_confirm: false,
      confirm_label: '暂不可确认',
      empty_title: '代金券服务暂不可用',
      empty_lines: [
        '当前无法核验可用券及抵扣金额',
        '请返回订单页，稍后重试',
      ],
      context: {
        item_ids: Array.isArray(itemIds) ? itemIds.map(String) : [],
        address_id: addressId || null,
        fingerprint: fingerprint(itemIds || []),
      },
      source: 'ui_fixture',
      note: '订单代金券核验接口暂不可用（UI 预览态），禁止模拟抵扣成功。',
    }
  }

  // 复用结算预览校验商品上下文；商品变化后调用方应重新请求本接口。
  let checkout
  try {
    checkout = previewCartCheckout(itemIds)
  } catch (error) {
    return {
      contract_ready: false,
      preview: true,
      policy_confirmed: false,
      tip: '优惠以本次订单服务端核验结果为准',
      available: [],
      unavailable: [],
      available_count: 0,
      unavailable_count: 0,
      estimated_discount: { amount: null, display: '待核验' },
      can_confirm: false,
      confirm_label: '暂不可确认',
      empty_title: '无法核验本单代金券',
      empty_lines: [
        error?.message || '结算商品上下文无效',
        '请返回订单页检查商品后重试',
      ],
      context: {
        item_ids: Array.isArray(itemIds) ? itemIds.map(String) : [],
        address_id: addressId || null,
        fingerprint: fingerprint(itemIds || []),
      },
      source: 'ui_fixture',
      note: '结算上下文无效，未返回可用券。',
    }
  }

  const available = [
    {
      id: 'fixture-order-voucher-20',
      title: '全场通用券',
      // 面额展示（非抵扣）
      face_display: '20',
      face_currency: '¥',
      amount_label: '代金券',
      condition_label: '适用条件：示例满200元',
      valid_until_label: '有效期以服务端为准',
      selectable: true,
      // 服务端核验后的本单预计抵扣（示例字段，非正式公式）
      discount_amount: '20.00',
      display_discount: '¥20.00（示例）',
      preview: true,
    },
    {
      id: 'fixture-order-voucher-10',
      title: '指定商品券',
      face_display: '10',
      face_currency: '¥',
      amount_label: '代金券',
      condition_label: '适用条件：示例满100元',
      valid_until_label: '有效期以服务端为准',
      selectable: true,
      discount_amount: '10.00',
      display_discount: '¥10.00（示例）',
      preview: true,
    },
  ]

  const unavailableList = [
    {
      id: 'fixture-order-voucher-50',
      title: '指定商品券',
      face_display: '50',
      face_currency: '¥',
      amount_label: '代金券',
      condition_label: '',
      valid_until_label: '有效期以服务端为准',
      selectable: false,
      unavailable_reason: '本单商品不适用（示例）',
      discount_amount: null,
      display_discount: null,
      preview: true,
    },
  ]

  const ids = new Set(available.map((item) => item.id))
  let selection = selectedId == null || selectedId === '' ? null : String(selectedId)
  if (selection === 'none') selection = 'none'
  else if (selection && !ids.has(selection)) selection = null

  let estimated = { amount: '0.00', display: '¥0.00' }
  if (selection && selection !== 'none') {
    const hit = available.find((item) => item.id === selection)
    if (hit && hit.display_discount) {
      estimated = {
        amount: hit.discount_amount,
        display: hit.display_discount,
      }
    } else {
      selection = null
    }
  }

  return {
    contract_ready: true,
    preview: true,
    policy_confirmed: false,
    tip: '优惠以本次订单服务端核验结果为准',
    sample_badge: '示例数据',
    available,
    unavailable: unavailableList,
    available_count: available.length,
    unavailable_count: unavailableList.length,
    selection: selection === 'none' ? 'none' : (selection || null),
    estimated_discount: estimated,
    can_confirm: true,
    confirm_label: '确认选择',
    context: {
      item_ids: checkout.item_ids || [],
      address_id: addressId || checkout.address?.id || null,
      fingerprint: fingerprint(checkout.item_ids || []),
      goods_display_total: checkout.summary?.display_goods || null,
    },
    source: 'ui_fixture',
    note: '订单代金券为 UI 预览核验样例；面额不等于抵扣，叠加/互斥规则未确认，不得模拟结算成功。',
  }
}
