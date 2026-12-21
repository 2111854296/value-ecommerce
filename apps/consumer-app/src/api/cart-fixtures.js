/**
 * UI 预览样例购物车。非正式结算：合计仅做「单价×数量」服务端核验样例，
 * 不含优惠/运费/贡献值等未确认规则；正式购物车契约到位后应替换。
 */

function money(value) {
  return Math.round(Number(value) * 100) / 100
}

function displayMoney(value) {
  return `¥${money(value).toFixed(2)}`
}

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildInitialCart() {
  return {
    groups: [
      {
        store_id: 'fixture-store-preferred',
        store_name: '价值优选旗舰店',
        items: [
          {
            id: 'fixture-cart-fuji',
            product_id: 'fixture-search-fuji',
            name: '新鲜红富士苹果 约2.5kg/箱',
            spec_label: '规格：2.5kg',
            cover_url: '/static/demo/apple.jpg',
            display_price: '¥29.90',
            unit_price: 29.9,
            quantity: 1,
            stock: 128,
            selected: true,
            preview: true,
          },
        ],
      },
      {
        store_id: 'fixture-store-fresh',
        store_name: '价值生鲜专营店',
        items: [
          {
            id: 'fixture-cart-detergent',
            product_id: 'fixture-detergent',
            name: '深层洁净洗衣液 2kg',
            spec_label: '规格：2kg',
            cover_url: '/static/mall/product-detergent.png',
            display_price: '¥37.90',
            unit_price: 37.9,
            quantity: 1,
            stock: 56,
            selected: true,
            preview: true,
          },
        ],
      },
      {
        store_id: 'fixture-store-daily',
        store_name: '价值日用旗舰店',
        items: [
          {
            id: 'fixture-cart-tissue',
            product_id: 'fixture-tissue',
            name: '柔韧抽纸家庭装 24包',
            spec_label: '规格：24包',
            cover_url: '/static/mall/product-tissue.png',
            display_price: '¥19.90',
            unit_price: 19.9,
            quantity: 1,
            stock: 200,
            selected: false,
            preview: true,
          },
        ],
      },
    ],
    source: 'ui_fixture',
    preview: true,
    note: '本地 UI 预览样例购物车；合计仅为单价×数量服务端核验样例，非正式结算价。',
  }
}

let cartState = null

export function resetCartFixtureState() {
  cartState = clone(buildInitialCart())
  return cartState
}

function ensureState() {
  if (!cartState) resetCartFixtureState()
  return cartState
}

function allItems(state = ensureState()) {
  return state.groups.flatMap((group) => group.items)
}

function findItem(itemId, state = ensureState()) {
  return allItems(state).find((item) => item.id === itemId) || null
}

/** 服务端合计核验：仅已勾选且有效库存行；preview 规则不含优惠。 */
export function buildCartSummary(state = ensureState()) {
  let selectedCount = 0
  let payable = 0
  for (const item of allItems(state)) {
    const qty = Math.max(0, Number(item.quantity) || 0)
    const stock = Math.max(0, Number(item.stock) || 0)
    const unit = Number(item.unit_price)
    if (!item.selected || qty < 1 || stock < 1) continue
    const capped = Math.min(qty, stock)
    if (!Number.isFinite(unit)) continue
    selectedCount += 1
    payable = money(payable + unit * capped)
  }
  const itemCount = allItems(state).length
  const selectable = allItems(state).filter((item) => (Number(item.stock) || 0) > 0)
  const allSelected = selectable.length > 0 && selectable.every((item) => item.selected)
  return {
    item_count: itemCount,
    selected_count: selectedCount,
    all_selected: allSelected,
    payable_amount: payable,
    display_total: displayMoney(payable),
    currency: 'CNY',
    pricing_rule: 'unit_price_times_quantity',
    preview: true,
    note: '合计由服务端按单价×数量核验返回；优惠/运费等未确认规则未计入。',
  }
}

function decorateGroups(state = ensureState()) {
  return state.groups.map((group) => {
    const items = group.items.map((item) => ({ ...item }))
    const active = items.filter((item) => (Number(item.stock) || 0) > 0)
    const storeSelected = active.length > 0 && active.every((item) => item.selected)
    return {
      ...group,
      store_selected: storeSelected,
      items,
    }
  })
}

export function buildCartFixtureSnapshot() {
  const state = ensureState()
  return {
    groups: decorateGroups(state),
    summary: buildCartSummary(state),
    source: 'ui_fixture',
    preview: true,
    note: state.note,
  }
}

export function updateCartFixtureItem(itemId, patch = {}) {
  const state = ensureState()
  const item = findItem(itemId, state)
  if (!item) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }

  if (Object.prototype.hasOwnProperty.call(patch, 'selected')) {
    item.selected = Boolean(patch.selected)
  }

  if (Object.prototype.hasOwnProperty.call(patch, 'quantity')) {
    const stock = Math.max(0, Number(item.stock) || 0)
    let quantity = Math.trunc(Number(patch.quantity))
    if (!Number.isFinite(quantity)) {
      const error = new Error('VALIDATION_ERROR')
      error.status = 422
      error.code = 'VALIDATION_ERROR'
      throw error
    }
    if (quantity < 1) quantity = 1
    if (stock > 0 && quantity > stock) quantity = stock
    if (stock < 1) quantity = 0
    item.quantity = quantity
  }

  return buildCartFixtureSnapshot()
}

export function selectCartFixtureStore(storeId, selected) {
  const state = ensureState()
  const group = state.groups.find((item) => item.store_id === storeId)
  if (!group) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }
  const next = Boolean(selected)
  for (const item of group.items) {
    if ((Number(item.stock) || 0) > 0) item.selected = next
  }
  return buildCartFixtureSnapshot()
}

export function selectAllCartFixture(selected) {
  const state = ensureState()
  const next = Boolean(selected)
  for (const item of allItems(state)) {
    if ((Number(item.stock) || 0) > 0) item.selected = next
  }
  return buildCartFixtureSnapshot()
}

export function deleteCartFixtureItem(itemId) {
  const state = ensureState()
  let found = false
  for (const group of state.groups) {
    const before = group.items.length
    group.items = group.items.filter((item) => item.id !== itemId)
    if (group.items.length !== before) found = true
  }
  state.groups = state.groups.filter((group) => group.items.length > 0)
  if (!found) {
    const error = new Error('NOT_FOUND')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }
  return buildCartFixtureSnapshot()
}

export function deleteSelectedCartFixture() {
  const state = ensureState()
  for (const group of state.groups) {
    group.items = group.items.filter((item) => !item.selected)
  }
  state.groups = state.groups.filter((group) => group.items.length > 0)
  return buildCartFixtureSnapshot()
}

export function previewCartCheckout(itemIds = null) {
  const state = clone(ensureState())
  const ids = Array.isArray(itemIds) ? itemIds.map((id) => String(id)) : null
  for (const item of allItems(state)) {
    if (ids) item.selected = ids.includes(item.id)
  }
  const summary = buildCartSummary(state)
  if (summary.selected_count < 1) {
    const error = new Error('未选择可结算商品')
    error.status = 422
    error.code = 'VALIDATION_ERROR'
    throw error
  }

  const selectedItems = []
  for (const group of state.groups) {
    for (const item of group.items) {
      if (!item.selected) continue
      const qty = Math.max(0, Number(item.quantity) || 0)
      const stock = Math.max(0, Number(item.stock) || 0)
      const capped = Math.min(qty, stock)
      if (capped < 1) continue
      selectedItems.push({
        id: item.id,
        product_id: item.product_id,
        store_id: group.store_id,
        store_name: group.store_name,
        name: item.name,
        spec_label: item.spec_label,
        cover_url: item.cover_url,
        display_price: item.display_price,
        unit_price: item.unit_price,
        quantity: capped,
        stock,
        preview: true,
      })
    }
  }

  const goodsAmount = summary.payable_amount
  // UI fixture：运费/券规则未正式接入；返回服务端占位字段供确认页展示，不编造正式优惠公式。
  const shippingAmount = 0
  const voucherAmount = 0
  const payableAmount = money(goodsAmount + shippingAmount - voucherAmount)

  return {
    summary: {
      ...summary,
      goods_amount: goodsAmount,
      display_goods: displayMoney(goodsAmount),
      shipping_amount: shippingAmount,
      display_shipping: displayMoney(shippingAmount),
      voucher_amount: voucherAmount,
      display_voucher: voucherAmount > 0 ? `-${displayMoney(voucherAmount)}` : '暂无可用',
      payable_amount: payableAmount,
      display_total: displayMoney(payableAmount),
    },
    items: selectedItems,
    item_ids: selectedItems.map((item) => item.id),
    delivery: {
      method: 'express',
      label: '快递配送',
      selectable: true,
      preview: true,
      note: '配送方式选项待正式规则接入。',
    },
    address: {
      id: 'fixture-address-default',
      recipient_name: '张三',
      recipient_phone_masked: '138****8888',
      province_name: '广东省',
      city_name: '广州市',
      district_name: '天河区',
      street_address: '**路88号价值大厦12楼',
      full_address: '广东省广州市天河区**路88号价值大厦12楼',
      preview: true,
      source: 'ui_fixture',
    },
    remark_max_length: 100,
    can_submit: false,
    submit_blocked_reason: '正式下单/支付接口未开放；当前为 UI 预览结算核验。',
    source: 'ui_fixture',
    preview: true,
    note: '结算预览仅核验单价×数量与库存上限；正式优惠/运费/券规则未接入。',
  }
}
