/**
 * 订单物流详情 UI 预览。
 * 状态/运单/轨迹均由本接口显式下发；不把「暂无轨迹」标成配送异常；
 * 不编造快递员电话或预计送达；preview=true 非正式物流。
 */

import { buildOrderFixtureDetail } from './order-fixtures.js'

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const FOOTNOTE = '物流状态以服务端返回为准'

function baseShell(orderId, orderNo) {
  return {
    order_id: orderId,
    order_no: orderNo || orderId,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    footnote: FOOTNOTE,
    note: '本地 UI 预览物流样例，非正式承运轨迹。',
  }
}

/** 运输中：有运单 + 服务端轨迹 */
function buildTransit(orderId, orderNo) {
  return {
    ...baseShell(orderId, orderNo),
    contract_ready: true,
    query_ok: true,
    status: 'in_transit',
    status_label: '运输中',
    status_desc: '包裹正在运输途中',
    status_icon: 'truck',
    carrier_name: '示例快递',
    tracking_no: 'DEMO-000001',
    tracking_no_copyable: true,
    packages: [
      {
        id: 'pkg-1',
        label: '包裹1',
        carrier_name: '示例快递',
        tracking_no: 'DEMO-000001',
        tracking_no_copyable: true,
        status: 'in_transit',
        events: [
          {
            id: 'e1',
            title: '运输中',
            description: '包裹已离开示例分拨中心',
            occurred_at: '2026-12-09 10:20',
            display_time: '12月09日 10:20',
            current: true,
          },
          {
            id: 'e2',
            title: '已到达',
            description: '包裹到达示例分拨中心',
            occurred_at: '2026-12-09 08:10',
            display_time: '12月09日 08:10',
            current: false,
          },
          {
            id: 'e3',
            title: '已揽收',
            description: '快递员已揽收包裹',
            occurred_at: '2026-12-08 17:30',
            display_time: '12月08日 17:30',
            current: false,
          },
          {
            id: 'e4',
            title: '已发货',
            description: '商家已发出包裹',
            occurred_at: '2026-12-08 15:00',
            display_time: '12月08日 15:00',
            current: false,
          },
        ],
      },
    ],
  }
}

/** 待发货：无运单；空轨迹 ≠ 配送异常 */
function buildPending(orderId, orderNo) {
  return {
    ...baseShell(orderId, orderNo),
    contract_ready: true,
    query_ok: true,
    status: 'pending_shipment',
    status_label: '待发货',
    status_desc: '商家尚未发货，暂无运单',
    status_icon: 'package',
    carrier_name: null,
    tracking_no: null,
    tracking_no_copyable: false,
    empty_tracks: {
      title: '暂无物流轨迹',
      description: '发货后可在此查看',
      kind: 'pending', // 明确非 exception
    },
    packages: [],
  }
}

/** 已发货但暂无轨迹：仍非配送异常 */
function buildShippedNoTracks(orderId, orderNo) {
  return {
    ...baseShell(orderId, orderNo),
    contract_ready: true,
    query_ok: true,
    status: 'shipped_no_tracks',
    status_label: '已发货',
    status_desc: '运单已生成，暂无轨迹更新',
    status_icon: 'truck',
    carrier_name: '示例快递',
    tracking_no: 'DEMO-000099',
    tracking_no_copyable: true,
    empty_tracks: {
      title: '暂无物流轨迹',
      description: '承运商尚未回传轨迹，请稍后重试',
      kind: 'no_tracks',
    },
    packages: [
      {
        id: 'pkg-1',
        label: '包裹1',
        carrier_name: '示例快递',
        tracking_no: 'DEMO-000099',
        tracking_no_copyable: true,
        status: 'shipped_no_tracks',
        events: [],
      },
    ],
  }
}

/** 查询失败 / 接口不可用 */
function buildQueryFailed(orderId, orderNo) {
  return {
    ...baseShell(orderId, orderNo),
    contract_ready: false,
    query_ok: false,
    status: 'query_failed',
    status_label: '物流查询暂不可用',
    status_desc: '未能获取最新物流信息',
    status_icon: 'alert',
    carrier_name: null,
    tracking_no: null,
    tracking_no_copyable: false,
    error: {
      title: '物流信息加载失败',
      description: '请检查网络后重试',
      retryable: true,
      kind: 'query_failed',
    },
    packages: [],
  }
}

/**
 * @param {string} orderId
 * @param {{ unavailable?: boolean }} [options]
 */
export function buildOrderLogistics(orderId, { unavailable = false } = {}) {
  const id = String(orderId || '')

  if (unavailable || id === 'fixture-order-logistics-error') {
    return buildQueryFailed(id || 'unknown', id || 'unknown')
  }

  let orderNo = id
  try {
    const detail = buildOrderFixtureDetail(id)
    orderNo = detail?.record?.order_no || id
    const status = detail?.record?.status

    if (status === 'pending_shipment') {
      return buildPending(id, orderNo)
    }
    if (status === 'pending_receipt' || status === 'pending_review' || detail?.record?.logistics?.available) {
      return buildTransit(id, orderNo)
    }
    if (status === 'pending_payment') {
      return buildPending(id, orderNo)
    }
  } catch {
    // fall through
  }

  if (id === 'fixture-order-ship-001') return buildPending(id, orderNo)
  if (id === 'fixture-order-detail-001') return buildTransit(id, orderNo)
  if (id === 'fixture-order-shipped-empty') return buildShippedNoTracks(id, orderNo)

  // 未知订单：查询失败，不编造轨迹
  const error = new Error('NOT_FOUND')
  error.status = 404
  error.code = 'NOT_FOUND'
  throw error
}

export function cloneLogistics(value) {
  return clone(value)
}
