/**
 * UI 预览样例订单列表。非正式订单：字段供样式验收；操作由服务端返回 actions，
 * 确认收货等写操作不伪造成功；商品封面使用已有高清商品图，不用 reference 裁片。
 */

const TABS = [
  { id: 'all', label: '全部' },
  { id: 'pending_payment', label: '待付款' },
  { id: 'pending_shipment', label: '待发货' },
  { id: 'pending_receipt', label: '待收货' },
  { id: 'pending_review', label: '待评价' },
]

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function defaultAddress() {
  return {
    recipient_name: '张三',
    recipient_phone_masked: '138****8888',
    full_address: '广东省广州市天河区**路88号 价值大厦12楼',
    preview: true,
    source: 'ui_fixture',
  }
}

function buildSeedOrders() {
  return [
    {
      public_id: 'fixture-order-detail-001',
      status: 'pending_receipt',
      status_label: '待收货',
      status_hint: '商品已发出，正在配送中',
      tab: 'pending_receipt',
      merchant_name: '价值优选',
      store_name: '价值优选旗舰店',
      shop_icon: 'shop-red',
      total_amount: '29.90',
      display_total: '¥29.90',
      item_count: 1,
      created_at: '2026-12-05 10:24:36',
      payment_method: '在线支付',
      order_no: '2026120500012345',
      logistics: {
        title: '物流信息',
        available: true,
        summary: '查看物流',
      },
      address: defaultAddress(),
      items: [
        {
          name: '新鲜红富士苹果 约2.5kg/箱',
          spec_label: '规格：2.5kg',
          cover_url: '/static/demo/apple.jpg',
          quantity: 1,
          unit_price: '29.90',
          display_price: '¥29.90',
        },
      ],
      actions: [
        { id: 'logistics', label: '查看物流', style: 'outline' },
        { id: 'confirm_receipt', label: '确认收货', style: 'primary' },
      ],
      detail_actions: [
        { id: 'after_sales', label: '申请售后', style: 'secondary' },
        { id: 'confirm_receipt', label: '确认收货', style: 'primary' },
      ],
      preview: true,
    },
    {
      public_id: 'fixture-order-ship-001',
      status: 'pending_shipment',
      status_label: '待发货',
      status_hint: '商家正在备货，请耐心等待',
      tab: 'pending_shipment',
      merchant_name: '价值优选',
      store_name: '价值优选旗舰店',
      shop_icon: 'shop-red',
      total_amount: '29.90',
      display_total: '¥29.90',
      item_count: 1,
      created_at: '2026-12-09 10:00:00',
      payment_method: '在线支付',
      order_no: '2026120900100001',
      logistics: {
        title: '物流信息',
        available: true,
        summary: '暂无运单',
      },
      address: defaultAddress(),
      items: [
        {
          name: '新鲜红富士苹果 约2.5kg/箱',
          spec_label: '规格：2.5kg',
          cover_url: '/static/demo/apple.jpg',
          quantity: 1,
          unit_price: '29.90',
          display_price: '¥29.90',
        },
      ],
      actions: [
        { id: 'logistics', label: '查看物流', style: 'outline' },
        { id: 'contact', label: '联系商家', style: 'outline' },
        { id: 'remind', label: '提醒发货', style: 'remind' },
      ],
      detail_actions: [
        { id: 'contact', label: '联系商家', style: 'secondary' },
        { id: 'remind', label: '提醒发货', style: 'remind' },
      ],
      preview: true,
    },
    {
      public_id: 'fixture-order-recv-002',
      status: 'pending_receipt',
      status_label: '待收货',
      status_hint: '商品已发出，正在配送中',
      tab: 'pending_receipt',
      merchant_name: '家居好物',
      store_name: '家居好物专营店',
      shop_icon: 'shop-purple',
      total_amount: '19.90',
      display_total: '¥19.90',
      item_count: 1,
      created_at: '2026-12-08 16:20:00',
      payment_method: '在线支付',
      order_no: '2026120800162002',
      logistics: {
        title: '物流信息',
        available: true,
        summary: '查看物流',
      },
      address: defaultAddress(),
      items: [
        {
          name: '柔韧抽纸 120抽 × 6包',
          spec_label: '规格：6包',
          cover_url: '/static/mall/product-tissue.png',
          quantity: 1,
          unit_price: '19.90',
          display_price: '¥19.90',
        },
      ],
      actions: [
        { id: 'logistics', label: '查看物流', style: 'outline' },
        { id: 'confirm_receipt', label: '确认收货', style: 'primary' },
      ],
      detail_actions: [
        { id: 'after_sales', label: '申请售后', style: 'secondary' },
        { id: 'confirm_receipt', label: '确认收货', style: 'primary' },
      ],
      preview: true,
    },
    {
      public_id: 'fixture-order-pay-003',
      status: 'pending_payment',
      status_label: '待付款',
      status_hint: '请尽快完成支付',
      tab: 'pending_payment',
      merchant_name: '价值优选',
      store_name: '价值优选旗舰店',
      shop_icon: 'shop-red',
      total_amount: '37.90',
      display_total: '¥37.90',
      item_count: 1,
      created_at: '2026-12-09 09:10:00',
      payment_method: '待支付',
      order_no: '2026120900910003',
      logistics: {
        title: '物流信息',
        available: false,
        summary: '暂无物流',
      },
      address: defaultAddress(),
      items: [
        {
          name: '深层洁净洗衣液 2kg',
          spec_label: '规格：2kg',
          cover_url: '/static/mall/product-detergent.png',
          quantity: 1,
          unit_price: '37.90',
          display_price: '¥37.90',
        },
      ],
      actions: [
        { id: 'contact', label: '联系商家', style: 'outline' },
        { id: 'pay', label: '去支付', style: 'primary' },
      ],
      detail_actions: [
        { id: 'contact', label: '联系商家', style: 'secondary' },
        { id: 'pay', label: '去支付', style: 'primary' },
      ],
      preview: true,
    },
    {
      public_id: 'fixture-order-review-004',
      status: 'pending_review',
      status_label: '待评价',
      status_hint: '交易完成，欢迎评价',
      tab: 'pending_review',
      merchant_name: '价值优选',
      store_name: '价值优选旗舰店',
      shop_icon: 'shop-red',
      total_amount: '29.90',
      display_total: '¥29.90',
      item_count: 1,
      created_at: '2026-12-07 11:00:00',
      payment_method: '在线支付',
      order_no: '2026120700110004',
      logistics: {
        title: '物流信息',
        available: true,
        summary: '查看物流',
      },
      address: defaultAddress(),
      items: [
        {
          name: '新鲜红富士苹果 约2.5kg/箱',
          spec_label: '规格：2.5kg',
          cover_url: '/static/demo/apple.jpg',
          quantity: 1,
          unit_price: '29.90',
          display_price: '¥29.90',
        },
      ],
      actions: [
        { id: 'contact', label: '联系商家', style: 'outline' },
        { id: 'review', label: '去评价', style: 'primary' },
      ],
      detail_actions: [
        { id: 'after_sales', label: '申请售后', style: 'secondary' },
        { id: 'review', label: '去评价', style: 'primary' },
      ],
      preview: true,
    },
  ]
}

let ordersState = null

export function resetOrderFixtureState() {
  ordersState = clone(buildSeedOrders())
  return ordersState
}

function ensureOrders() {
  if (!ordersState) resetOrderFixtureState()
  return ordersState
}

export function buildOrderTabs() {
  return TABS.map((tab) => ({ ...tab }))
}

export function buildOrderFixtureList({
  status = 'all',
  keyword = '',
  page = 1,
  pageSize = 20,
} = {}) {
  const all = ensureOrders()
  const tab = String(status || 'all')
  const q = String(keyword || '').trim().toLowerCase()
  let filtered = all.filter((order) => (tab === 'all' ? true : order.tab === tab))
  if (q) {
    filtered = filtered.filter((order) => {
      const blob = [
        order.store_name,
        order.merchant_name,
        order.status_label,
        order.public_id,
        ...(order.items || []).map((item) => item.name),
      ]
        .join(' ')
        .toLowerCase()
      return blob.includes(q)
    })
  }

  const safePage = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(50, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (safePage - 1) * size
  const slice = filtered.slice(start, start + size)
  const truncated = filtered.length > start + size

  return {
    items: clone(slice),
    tabs: buildOrderTabs(),
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated,
    source: 'ui_fixture',
    preview: true,
    note: '本地 UI 预览样例订单；操作与确认收货须经接口校验，不伪造成功。',
  }
}

export function buildOrderFixtureDetail(orderId) {
  const order = ensureOrders().find((item) => item.public_id === String(orderId))
  if (!order) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  const record = clone(order)
  const detailActions = Array.isArray(record.detail_actions) && record.detail_actions.length
    ? record.detail_actions
    : (record.actions || [])

  return {
    record: {
      public_id: record.public_id,
      order_no: record.order_no || record.public_id,
      status: record.status,
      status_label: record.status_label || record.status,
      status_hint: record.status_hint || '',
      merchant_name: record.merchant_name,
      store_name: record.store_name,
      shop_icon: record.shop_icon || 'shop-red',
      total_amount: record.total_amount,
      display_total: record.display_total,
      item_count: record.item_count,
      created_at: record.created_at,
      payment_method: record.payment_method || '待确认',
      logistics: record.logistics || {
        title: '物流信息',
        available: false,
        summary: '暂无物流',
      },
      address: record.address || null,
      items: record.items || [],
      actions: detailActions,
      preview: true,
    },
    source: 'ui_fixture',
    preview: true,
    note: '本地 UI 预览订单详情；确认收货/售后须经接口校验，不伪造成功。',
  }
}

export function runOrderFixtureAction(orderId, actionId) {
  const order = ensureOrders().find((item) => item.public_id === String(orderId))
  if (!order) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }
  const allowed = [...(order.actions || []), ...(order.detail_actions || [])]
  const action = allowed.find((item) => item.id === String(actionId))
  if (!action) {
    const error = new Error('操作不可用')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  // 写操作一律不伪造成功；正式确认收货等须真实服务端校验
  if (actionId === 'confirm_receipt') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: false,
      confirmed: false,
      status: order.status,
      message: '确认收货正式接口未开放，未变更订单状态。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  if (actionId === 'remind') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: false,
      confirmed: false,
      message: '提醒发货接口未开放，未提交提醒。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  if (actionId === 'logistics') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: true,
      confirmed: false,
      navigate: `/pages/logistics/index?order_id=${encodeURIComponent(order.public_id)}`,
      message: '打开物流详情',
      source: 'ui_fixture',
      preview: true,
    }
  }

  if (actionId === 'contact') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: false,
      confirmed: false,
      message: '商家会话未接入。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  if (actionId === 'pay') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: false,
      confirmed: false,
      navigate: `/pages/pay/index?order_id=${encodeURIComponent(order.public_id)}`,
      message: '请前往支付页完成支付（预览不扣款）。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  if (actionId === 'review') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: false,
      confirmed: false,
      navigate: `/pages/write-review/index?order_id=${encodeURIComponent(order.public_id)}`,
      message: '前往发表评价；正式评价写入未接入，不会伪造成功。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  if (actionId === 'after_sales') {
    return {
      order_id: order.public_id,
      action: actionId,
      accepted: false,
      confirmed: false,
      navigate: `/pages/after/index?id=${encodeURIComponent(order.public_id)}`,
      message: '售后申请入口预览；正式售后规则未接入。',
      source: 'ui_fixture',
      preview: true,
    }
  }

  return {
    order_id: order.public_id,
    action: actionId,
    accepted: false,
    confirmed: false,
    message: '该操作尚未接入。',
    source: 'ui_fixture',
    preview: true,
  }
}
