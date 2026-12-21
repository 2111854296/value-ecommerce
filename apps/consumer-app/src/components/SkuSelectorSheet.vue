<template>
  <view
    v-if="open"
    class="sku-mask"
    role="presentation"
    @click="onMaskClick"
  >
    <view
      class="sku-sheet"
      role="dialog"
      aria-modal="true"
      :aria-label="titleText"
      @click.stop
    >
      <view class="sku-head">
        <view class="sku-title-row">
          <text class="sku-title">{{ titleText }}</text>
          <HomeButton class="sku-close" aria-label="关闭规格选择" @click="close">
            <image class="sku-close-icon" :src="icon('close')" mode="aspectFit" />
          </HomeButton>
        </view>

        <view class="sku-summary">
          <view class="sku-photo">
            <image
              v-if="displayCover"
              class="sku-photo-img"
              :src="displayCover"
              mode="aspectFill"
            />
            <image
              v-else
              class="sku-photo-bag"
              :src="icon('bag')"
              mode="aspectFit"
            />
          </view>
          <view class="sku-summary-main">
            <text class="sku-name">{{ displayName }}</text>
            <text class="sku-price">{{ displayPriceText }}</text>
            <text class="sku-meta">{{ displayMeta }}</text>
          </view>
        </view>
      </view>

      <view class="sku-body">
        <view v-if="!hasContract" class="sku-empty">
          规格选择接口尚未接入或数据不可用，暂无法确认购买。
        </view>

        <template v-else>
          <view v-for="group in groups" :key="group.key" class="sku-group">
            <text class="sku-group-title">{{ group.name }}</text>
            <view class="sku-options">
              <HomeButton
                v-for="option in group.options"
                :key="`${group.key}:${option.value}`"
                class="sku-option"
                :class="{
                  'is-selected': selections[group.key] === option.value,
                  'is-disabled': isOptionUnavailable(group.key, option.value),
                }"
                :aria-disabled="isOptionMissing(group.key, option.value) ? 'true' : 'false'"
                @click="selectOption(group.key, option.value)"
              >
                <text>{{ option.label }}</text>
                <text
                  v-if="optionReason(group.key, option.value)"
                  class="sku-option-reason"
                >{{ optionReason(group.key, option.value) }}</text>
              </HomeButton>
            </view>
          </view>

          <view class="sku-qty-row">
            <text class="sku-qty-label">购买数量</text>
            <view class="sku-qty-control">
              <HomeButton
                class="sku-qty-btn"
                :class="{ 'is-disabled': !canDecrease }"
                aria-label="减少数量"
                @click="decreaseQty"
              >
                <image
                  class="sku-qty-icon"
                  :src="icon(canDecrease ? 'minus' : 'minus-disabled')"
                  mode="aspectFit"
                />
              </HomeButton>
              <text class="sku-qty-value">{{ quantity }}</text>
              <HomeButton
                class="sku-qty-btn"
                :class="{ 'is-disabled': !canIncrease }"
                aria-label="增加数量"
                @click="increaseQty"
              >
                <image class="sku-qty-icon" :src="icon('plus')" mode="aspectFit" />
              </HomeButton>
            </view>
          </view>

          <view v-if="alertText" class="sku-alert" role="alert">
            <image class="sku-alert-icon" :src="icon('warning')" mode="aspectFit" />
            <text class="sku-alert-text">{{ alertText }}</text>
          </view>
          <text v-else-if="hintText" class="sku-hint">{{ hintText }}</text>
        </template>
      </view>

      <view class="sku-footer">
        <HomeButton
          class="sku-confirm"
          :class="{ 'is-disabled': !canConfirm }"
          :aria-disabled="canConfirm ? 'false' : 'true'"
          @click="confirm"
        >
          {{ confirmLabel }}
        </HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'

const props = defineProps({
  open: { type: Boolean, default: false },
  product: { type: Object, default: null },
  /** select | cart | buy */
  intent: { type: String, default: 'select' },
  closeOnMask: { type: Boolean, default: true },
})

const emit = defineEmits(['close', 'confirm', 'update:selection'])

const selections = reactive({})
const quantity = ref(1)
const lastChangedGroup = ref('')
let lastFocus = null

const selector = computed(() => {
  const raw = props.product?.sku_selector
  return raw && typeof raw === 'object' ? raw : null
})

const hasContract = computed(() => {
  if (!selector.value) return false
  if (selector.value.contract_ready === false) return false
  const groups = Array.isArray(selector.value.groups) ? selector.value.groups : []
  const variants = Array.isArray(selector.value.variants) ? selector.value.variants : []
  return groups.length > 0 && variants.length > 0
})

const groups = computed(() => {
  if (!hasContract.value) return []
  return selector.value.groups
    .map((group) => {
      if (!group || typeof group.key !== 'string' || typeof group.name !== 'string') return null
      const options = Array.isArray(group.options)
        ? group.options
          .map((opt) => {
            if (!opt || opt.value == null || typeof opt.label !== 'string') return null
            return { value: String(opt.value), label: opt.label.trim() }
          })
          .filter((opt) => opt && opt.label)
        : []
      return options.length ? { key: group.key, name: group.name, options } : null
    })
    .filter(Boolean)
})

const variants = computed(() => {
  if (!hasContract.value) return []
  return selector.value.variants.filter((item) => item && item.id != null && item.attrs && typeof item.attrs === 'object')
})

const titleText = computed(() => '选择商品规格')

const displayName = computed(() => {
  const fromSelector = selector.value?.product_name
  if (typeof fromSelector === 'string' && fromSelector.trim()) return fromSelector.trim()
  if (typeof props.product?.name === 'string' && props.product.name.trim()) return props.product.name.trim()
  return '商品'
})

const matchedVariant = computed(() => {
  if (!hasContract.value || !isSelectionComplete.value) return null
  return variants.value.find((variant) => groups.value.every((group) => {
    return String(variant.attrs?.[group.key] ?? '') === String(selections[group.key] ?? '')
  })) || null
})

const isSelectionComplete = computed(() => {
  if (!groups.value.length) return false
  return groups.value.every((group) => selections[group.key] != null && selections[group.key] !== '')
})

const selectedLabels = computed(() => {
  return groups.value
    .map((group) => {
      const value = selections[group.key]
      if (value == null || value === '') return ''
      const option = group.options.find((item) => item.value === value)
      return option?.label || ''
    })
    .filter(Boolean)
})

const qtyRules = computed(() => {
  const rules = selector.value?.quantity_rules && typeof selector.value.quantity_rules === 'object'
    ? selector.value.quantity_rules
    : {}
  const min = Math.max(1, Number(rules.min) || 1)
  const step = Math.max(1, Number(rules.step) || 1)
  const hardMax = rules.max == null || rules.max === '' ? null : Math.max(min, Number(rules.max) || min)
  return { min, step, hardMax }
})

const stock = computed(() => {
  if (!matchedVariant.value) return null
  const value = Number(matchedVariant.value.stock)
  return Number.isFinite(value) ? Math.max(0, value) : null
})

const maxQty = computed(() => {
  const caps = []
  if (qtyRules.value.hardMax != null) caps.push(qtyRules.value.hardMax)
  if (stock.value != null) caps.push(stock.value)
  if (!caps.length) return null
  return Math.max(qtyRules.value.min, Math.min(...caps))
})

const variantSellable = computed(() => {
  if (!matchedVariant.value) return false
  if (matchedVariant.value.sellable === false) return false
  if (stock.value != null && stock.value < qtyRules.value.min) return false
  return true
})

const displayCover = computed(() => {
  const cover = matchedVariant.value?.cover_url
    || selector.value?.cover_url
    || props.product?.cover_url
    || ''
  return resolveCover(cover)
})

const displayPriceText = computed(() => {
  if (!hasContract.value) return '价格待确认'
  if (!isSelectionComplete.value) return '价格待确认'
  if (!matchedVariant.value) return '价格待确认'
  if (!variantSellable.value) return '价格待确认'
  const price = matchedVariant.value.display_price
  if (typeof price === 'string' && price.trim()) return price.trim()
  return '价格待确认'
})

const displayMeta = computed(() => {
  if (!hasContract.value) return '规格数据异常'
  if (!isSelectionComplete.value) return '请选择完整规格'
  if (!matchedVariant.value) return '该组合不存在'
  if (!variantSellable.value) {
    return matchedVariant.value.stock_text
      || matchedVariant.value.unavailable_reason
      || '该组合缺货'
  }
  if (typeof matchedVariant.value.stock_text === 'string' && matchedVariant.value.stock_text.trim()) {
    return matchedVariant.value.stock_text.trim()
  }
  if (stock.value != null) return `库存: ${stock.value} 件`
  return '库存待确认'
})

const alertText = computed(() => {
  if (!hasContract.value) return '规格接口不可用，禁止购买确认。'
  if (!isSelectionComplete.value) return ''
  if (!matchedVariant.value) return '当前组合不可购买，请选择其他规格'
  if (!variantSellable.value) return '当前组合不可购买，请选择其他规格'
  if (maxQty.value != null && quantity.value > maxQty.value) return '数量已超过可用库存'
  return ''
})

const hintText = computed(() => {
  if (!hasContract.value) return ''
  if (!isSelectionComplete.value) {
    const names = groups.value.map((group) => group.name).join('和')
    return names ? `请选择${names}后确认` : '请选择完整规格后确认'
  }
  if (variantSellable.value && selectedLabels.value.length) {
    return `已选: ${selectedLabels.value.join(' / ')}`
  }
  return ''
})

const canConfirm = computed(() => {
  if (!hasContract.value) return false
  if (!isSelectionComplete.value) return false
  if (!matchedVariant.value) return false
  if (!variantSellable.value) return false
  if (stock.value != null && quantity.value > stock.value) return false
  if (quantity.value < qtyRules.value.min) return false
  return true
})

const confirmLabel = computed(() => {
  if (!hasContract.value) return '规格暂不可用'
  if (!isSelectionComplete.value) return '请选择规格'
  if (!matchedVariant.value) return '当前规格不可用'
  if (!variantSellable.value) return '当前规格缺货'
  if (props.intent === 'cart') return '加入购物车'
  if (props.intent === 'buy') return '立即购买'
  return '确认'
})

const canDecrease = computed(() => {
  if (!hasContract.value || !variantSellable.value) return false
  return quantity.value - qtyRules.value.step >= qtyRules.value.min
})

const canIncrease = computed(() => {
  if (!hasContract.value || !variantSellable.value) return false
  if (maxQty.value == null) return true
  return quantity.value + qtyRules.value.step <= maxQty.value
})

function icon(name) {
  return assetUrl(`static/sku-selector/${name}.svg`)
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function resetSelections() {
  Object.keys(selections).forEach((key) => {
    delete selections[key]
  })
  groups.value.forEach((group) => {
    selections[group.key] = ''
  })
  quantity.value = qtyRules.value.min
  lastChangedGroup.value = ''
}

function findVariantForTrial(trial) {
  return variants.value.find((variant) => groups.value.every((group) => {
    return String(variant.attrs?.[group.key] ?? '') === String(trial[group.key] ?? '')
  })) || null
}

function variantsMatchingOption(groupKey, optionValue) {
  return variants.value.filter((variant) => {
    if (String(variant.attrs?.[groupKey] ?? '') !== String(optionValue)) return false
    return groups.value.every((group) => {
      if (group.key === groupKey) return true
      const selected = selections[group.key]
      if (selected == null || selected === '') return true
      return String(variant.attrs?.[group.key] ?? '') === String(selected)
    })
  })
}

function isVariantUnsellable(variant) {
  if (!variant) return true
  if (variant.sellable === false) return true
  const stockValue = Number(variant.stock)
  if (Number.isFinite(stockValue) && stockValue < qtyRules.value.min) return true
  return false
}

function optionReason(groupKey, optionValue) {
  if (!hasContract.value) return ''
  const matched = variantsMatchingOption(groupKey, optionValue)
  if (!matched.length) return ''
  if (!matched.every((item) => isVariantUnsellable(item))) return ''
  // 参考稿仅在导致缺货的规格项旁标注「缺货」，避免已选颜色被连带标灰。
  if (lastChangedGroup.value && lastChangedGroup.value !== groupKey) {
    const selected = selections[groupKey]
    if (selected === optionValue) return ''
  }
  const reasonVariant = matched.find((item) => item.unavailable_reason) || matched[0]
  return reasonVariant.unavailable_reason || '缺货'
}

function isOptionMissing(groupKey, optionValue) {
  // Never invent combinations: block only when no explicit variant row exists
  // under current other-dimension selections.
  if (!hasContract.value) return true
  return variantsMatchingOption(groupKey, optionValue).length === 0
}

function isOptionUnavailable(groupKey, optionValue) {
  if (isOptionMissing(groupKey, optionValue)) return true
  const matched = variantsMatchingOption(groupKey, optionValue)
  if (!matched.length) return true
  if (!matched.every((item) => isVariantUnsellable(item))) return false
  // 已选且仍有其它维可改时，保留选中态样式；缺货项本身仍置灰。
  if (selections[groupKey] === optionValue && lastChangedGroup.value && lastChangedGroup.value !== groupKey) {
    return false
  }
  return true
}

function selectOption(groupKey, optionValue) {
  if (!hasContract.value) return
  if (isOptionMissing(groupKey, optionValue)) return
  lastChangedGroup.value = groupKey
  selections[groupKey] = optionValue
  clampQuantity()
  emitSelection()
}

function clampQuantity() {
  let next = Math.max(qtyRules.value.min, Number(quantity.value) || qtyRules.value.min)
  if (maxQty.value != null) next = Math.min(next, maxQty.value)
  if (!variantSellable.value) next = qtyRules.value.min
  quantity.value = next
}

function decreaseQty() {
  if (!canDecrease.value) return
  quantity.value = Math.max(qtyRules.value.min, quantity.value - qtyRules.value.step)
  emitSelection()
}

function increaseQty() {
  if (!canIncrease.value) return
  quantity.value += qtyRules.value.step
  clampQuantity()
  emitSelection()
}

function emitSelection() {
  emit('update:selection', {
    complete: isSelectionComplete.value,
    sellable: variantSellable.value,
    labels: selectedLabels.value.slice(),
    quantity: quantity.value,
    variant: matchedVariant.value
      ? {
          id: matchedVariant.value.id,
          display_price: matchedVariant.value.display_price ?? null,
          stock: stock.value,
          cover_url: matchedVariant.value.cover_url ?? null,
          attrs: { ...matchedVariant.value.attrs },
        }
      : null,
  })
}

function close() {
  emit('close')
}

function onMaskClick() {
  if (props.closeOnMask) close()
}

function confirm() {
  if (!canConfirm.value || !matchedVariant.value) return
  emit('confirm', {
    intent: props.intent,
    quantity: quantity.value,
    labels: selectedLabels.value.slice(),
    labelText: selectedLabels.value.join(' / '),
    variant: {
      id: matchedVariant.value.id,
      display_price: matchedVariant.value.display_price ?? null,
      stock: stock.value,
      cover_url: matchedVariant.value.cover_url ?? null,
      attrs: { ...matchedVariant.value.attrs },
      sellable: true,
    },
    preview: props.product?.preview === true || selector.value?.purchasable === false,
    contract_status: selector.value?.contract_status || null,
  })
}

function trapFocus() {
  if (typeof document === 'undefined') return
  lastFocus = document.activeElement
  const sheet = document.querySelector('.sku-sheet')
  const focusable = sheet?.querySelector('button, [tabindex]:not([tabindex="-1"])')
  if (focusable && typeof focusable.focus === 'function') focusable.focus()
}

function restoreFocus() {
  if (typeof document === 'undefined') return
  if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus()
  lastFocus = null
}

watch(
  () => props.open,
  (open) => {
    if (open) {
      resetSelections()
      emitSelection()
      trapFocus()
    } else {
      restoreFocus()
    }
  },
)

watch(
  () => [matchedVariant.value?.id, stock.value, qtyRules.value.min, qtyRules.value.hardMax],
  () => clampQuantity(),
)
</script>

<style src="./sku-selector.css"></style>
