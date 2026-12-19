import { formatAmountLabel } from './checkout-preview-map.js'

/**
 * Real GET /cart returns { items, total, page, page_size }.
 * Cart UI expects fixture-shaped { groups, summary }.
 * Line prices stay server strings; payable is not invented.
 */
export function adaptCartSnapshot(data) {
  if (!data || typeof data !== 'object') return null
  if (Array.isArray(data.groups)) return data
  if (!Array.isArray(data.items)) return null

  const groupsMap = new Map()
  for (const item of data.items) {
    const storeId = item?.store_id == null ? '' : String(item.store_id)
    if (!storeId) continue
    if (!groupsMap.has(storeId)) {
      groupsMap.set(storeId, {
        store_id: storeId,
        store_name: typeof item.store_name === 'string' && item.store_name.trim()
          ? item.store_name.trim()
          : `门店 ${storeId}`,
        store_selected: true,
        items: [],
      })
    }
    const group = groupsMap.get(storeId)
    const selected = item.selected === true || item.selected === 1 || item.selected === '1'
    if (!selected) group.store_selected = false
    group.items.push({
      id: String(item.id || ''),
      product_id: item.product_id == null ? '' : String(item.product_id),
      sku_id: item.sku_id == null ? '' : String(item.sku_id),
      name: typeof item.name === 'string' ? item.name : '',
      spec_label: typeof item.spec_label === 'string' ? item.spec_label : '',
      cover_url: typeof item.cover_url === 'string' ? item.cover_url : '',
      display_price: formatAmountLabel(item.price) || '¥ —',
      unit_price: item.price,
      quantity: Math.max(0, Number(item.quantity) || 0),
      stock: Number.isFinite(Number(item.stock)) ? Math.max(0, Number(item.stock)) : 1000,
      selected,
      available: item.available !== false,
      preview: false,
    })
  }

  const groups = [...groupsMap.values()].filter((group) => group.items.length)
  const flat = groups.flatMap((group) => group.items)
  const selectedItems = flat.filter((item) => item.selected)
  return {
    groups,
    summary: {
      item_count: flat.length,
      selected_count: selectedItems.length,
      all_selected: flat.length > 0 && selectedItems.length === flat.length,
      display_total: '¥ —',
    },
    preview: false,
    total: data.total,
    page: data.page,
    page_size: data.page_size,
  }
}

export function catalogDisplayPrice(product) {
  if (typeof product?.display_price === 'string' && product.display_price.trim()) {
    return product.display_price.trim()
  }
  if (product?.min_price != null && String(product.min_price).trim()) {
    return formatAmountLabel(product.min_price) || '¥ —'
  }
  if (product?.price == null || product.price === '') return '¥ —'
  return formatAmountLabel(product.price) || `¥ ${product.price}`
}
