export function formatAmountLabel(amount) {
  if (amount == null || amount === '') return null
  const raw = String(amount).trim()
  if (!raw) return null
  return raw.startsWith('¥') ? raw : `¥ ${raw}`
}

/** UI fixture checkout-preview shape (display_* summary). */
export function isUiFixtureCheckoutPreview(data) {
  return Boolean(data?.preview || data?.summary?.display_total)
}

export function adaptRealCheckoutPreview(data) {
  if (!data || typeof data !== 'object' || !Array.isArray(data.items)) return null
  const goodsDisplay = formatAmountLabel(data.goods_amount)
  const payableDisplay = formatAmountLabel(data.payable_amount)
  return {
    preview: data.preview === true,
    items: data.items.map((item) => ({
      id: String(item.cart_item_id || item.id || ''),
      product_id: item.product_id == null ? '' : String(item.product_id),
      name: typeof item.name === 'string' ? item.name : '',
      spec_label: typeof item.spec_label === 'string' ? item.spec_label : '',
      cover_url: typeof item.cover_url === 'string' ? item.cover_url : '',
      display_price: formatAmountLabel(item.unit_price) || '¥ —',
      quantity: item.quantity,
      sku_id: item.sku_id == null ? '' : String(item.sku_id),
    })),
    summary: {
      display_total: payableDisplay || goodsDisplay || '¥ —',
      display_shipping: formatAmountLabel(data.shipping_amount) || '待核验',
      display_voucher: data.voucher_amount ? formatAmountLabel(data.voucher_amount) : '请选择',
      voucher_amount: data.voucher_amount,
      goods_amount: data.goods_amount,
      payable_amount: data.payable_amount,
    },
    delivery: {
      label: data.delivery_status === 'unverified' ? '快递配送·待核验' : '待确认',
      note: '配送方式以正式规则为准',
    },
    can_submit: data.can_create_order === true,
    snapshot_token: typeof data.snapshot_token === 'string' ? data.snapshot_token : '',
    store_id: data.store_id == null ? '' : String(data.store_id),
    merchant_id: data.merchant_id == null ? '' : String(data.merchant_id),
    merchant_public_id: typeof data.merchant_public_id === 'string' ? data.merchant_public_id : '',
    address_id: data.address_id == null ? '' : String(data.address_id),
    quote_items: data.items.map((item) => ({
      sku_id: String(item.sku_id),
      quantity: item.quantity,
    })),
  }
}

export function adaptCheckoutPreview(data) {
  if (isUiFixtureCheckoutPreview(data)) return data
  return adaptRealCheckoutPreview(data)
}