<template>
  <view class="confirm-page">
    <view class="confirm-nav">
      <HomeButton class="confirm-nav-btn" aria-label="返回" @click="back">
        <image
          class="confirm-nav-icon"
          :src="assetUrl('static/confirm/back.svg')"
          mode="aspectFit"
        />
      </HomeButton>
      <text class="confirm-nav-title">确认订单</text>
      <view class="confirm-nav-spacer" />
    </view>

    <scroll-view scroll-y class="confirm-scroll" :show-scrollbar="false">
      <view class="confirm-scroll-inner">
        <view v-if="loading" class="confirm-state">正在核验结算信息…</view>
        <view v-else-if="error" class="confirm-state">
          <text>{{ error }}</text>
          <HomeButton class="confirm-retry" @click="loadPreview">重试</HomeButton>
        </view>
        <template v-else>
          <HomeButton class="confirm-address" aria-label="选择收货地址" @click="goAddresses">
            <view class="confirm-address-body">
              <image
                class="confirm-location"
                :src="assetUrl('static/confirm/location.svg')"
                mode="aspectFit"
              />
              <view class="confirm-address-copy">
                <template v-if="address">
                  <view class="confirm-address-head">
                    <text class="confirm-address-name">{{ address.recipient_name }}</text>
                    <text class="confirm-address-phone">{{ addressPhone }}</text>
                  </view>
                  <text class="confirm-address-line">{{ addressLine }}</text>
                </template>
                <template v-else>
                  <text class="confirm-address-name">请添加收货地址</text>
                  <text class="confirm-address-line">提交订单前需选择有效收货地址</text>
                </template>
              </view>
              <image
                class="confirm-chevron"
                :src="assetUrl('static/confirm/chevron.svg')"
                mode="aspectFit"
              />
            </view>
            <view class="confirm-address-stripe" aria-hidden="true" />
          </HomeButton>

          <view class="confirm-card">
            <text class="confirm-card-title">商品信息</text>
            <view v-if="!items.length" class="confirm-empty-items">暂无可结算商品</view>
            <view v-for="item in items" :key="item.id" class="confirm-product">
              <image
                class="confirm-product-cover"
                :src="resolveCover(item.cover_url)"
                mode="aspectFill"
              />
              <view class="confirm-product-copy">
                <text class="confirm-product-name">{{ item.name }}</text>
                <view class="confirm-product-meta">
                  <text class="confirm-product-spec">{{ item.spec_label || '规格待确认' }}</text>
                  <text class="confirm-product-qty">×{{ item.quantity }}</text>
                </view>
                <text class="confirm-product-price">{{ item.display_price }}</text>
              </view>
            </view>

            <HomeButton class="confirm-row" @click="openDelivery">
              <text class="confirm-row-key">配送方式</text>
              <view class="confirm-row-value">
                <text>{{ deliveryLabel }}</text>
                <image
                  class="confirm-row-chevron"
                  :src="assetUrl('static/confirm/chevron-muted.svg')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>

            <view class="confirm-row is-static">
              <text class="confirm-row-key">运费</text>
              <text class="confirm-row-plain">{{ shippingLabel }}</text>
            </view>

            <HomeButton class="confirm-row" @click="openVoucher">
              <text class="confirm-row-key">代金券</text>
              <view class="confirm-row-value">
                <text :class="{ 'is-discount': voucherIsDiscount }">{{ voucherLabel }}</text>
                <image
                  class="confirm-row-chevron"
                  :src="assetUrl('static/confirm/chevron-muted.svg')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>

            <HomeButton class="confirm-row" @click="openRemark">
              <text class="confirm-row-key">备注</text>
              <view class="confirm-row-value">
                <text class="confirm-row-placeholder">{{ remarkPreview }}</text>
                <image
                  class="confirm-row-chevron"
                  :src="assetUrl('static/confirm/chevron-muted.svg')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>
          </view>

          <view v-if="previewNote" class="confirm-note">{{ previewNote }}</view>
        </template>
      </view>
    </scroll-view>

    <view v-if="!loading && !error" class="confirm-footer">
      <view class="confirm-payable">
        <text class="confirm-payable-label">应付：</text>
        <text class="confirm-payable-value">{{ payableLabel }}</text>
      </view>
      <HomeButton
        class="confirm-submit"
        :class="{ 'is-disabled': submitting || !canAttemptSubmit }"
        :disabled="submitting || !canAttemptSubmit"
        @click="submitOrder"
      >
        {{ submitting ? '提交中…' : '提交订单' }}
      </HomeButton>
    </view>

    <view v-if="remarkOpen" class="confirm-mask" @click="remarkOpen = false">
      <view class="confirm-sheet" @click.stop>
        <text class="confirm-sheet-title">订单备注</text>
        <textarea
          v-model="remark"
          class="confirm-remark-input"
          :maxlength="remarkMax"
          placeholder="选填：留言给商家"
          :show-confirm-bar="false"
        />
        <text class="confirm-remark-count">{{ remark.length }} / {{ remarkMax }}</text>
        <HomeButton class="confirm-sheet-done" @click="remarkOpen = false">完成</HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'

const VOUCHER_STORAGE_KEY = 'consumer_order_voucher_selection'

const itemIds = ref([])
const loading = ref(false)
const error = ref('')
const submitting = ref(false)
const preview = ref(null)
const selectedAddress = ref(null)
const selectedVoucher = ref(null)
const remark = ref('')
const remarkOpen = ref(false)

const items = computed(() => (Array.isArray(preview.value?.items) ? preview.value.items : []))
const summary = computed(() => preview.value?.summary || null)
const fixtureAddress = computed(() => preview.value?.address || null)

const address = computed(() => selectedAddress.value || fixtureAddress.value || null)

const addressPhone = computed(() => {
  const a = address.value
  if (!a) return ''
  if (a.recipient_phone_masked) return a.recipient_phone_masked
  return maskPhone(a.recipient_phone)
})

const addressLine = computed(() => {
  const a = address.value
  if (!a) return ''
  if (a.full_address) return a.full_address
  return `${a.province_name || ''}${a.city_name || ''}${a.district_name || ''}${a.street_address || ''}`
})

const deliveryLabel = computed(() => preview.value?.delivery?.label || '待确认')
const shippingLabel = computed(() => summary.value?.display_shipping || '待核验')
const voucherLabel = computed(() => {
  // 正式抵扣以结算预览服务端字段为准；本地选择仅展示待核验文案，禁止用面额改应付。
  if (Number(summary.value?.voucher_amount || 0) > 0 && summary.value?.display_voucher) {
    return summary.value.display_voucher
  }
  if (selectedVoucher.value?.selection === 'none') return '不使用'
  if (selectedVoucher.value?.display_discount) {
    return selectedVoucher.value.preview
      ? `${selectedVoucher.value.display_discount}·待核验`
      : selectedVoucher.value.display_discount
  }
  return summary.value?.display_voucher || '请选择'
})
const voucherIsDiscount = computed(() => {
  if (Number(summary.value?.voucher_amount || 0) > 0) return true
  return Boolean(selectedVoucher.value?.voucher_id && selectedVoucher.value?.display_discount)
})
const payableLabel = computed(() => summary.value?.display_total || '¥ —')
const remarkMax = computed(() => Number(preview.value?.remark_max_length) || 100)
const remarkPreview = computed(() => {
  const text = remark.value.trim()
  return text || '选填：留言给商家'
})
const previewNote = computed(() => {
  if (!preview.value?.preview) return ''
  return preview.value.note || '当前为 UI 预览结算，非正式下单。'
})

const canAttemptSubmit = computed(() => {
  if (!items.value.length) return false
  if (!address.value) return false
  return true
})

onLoad((query) => {
  const raw = query?.item_ids == null ? '' : String(query.item_ids)
  itemIds.value = raw
    .split(',')
    .map((id) => id.trim())
    .filter(Boolean)
})

onShow(() => {
  readSelectedAddress()
  loadPreview()
})

function fingerprintIds(ids) {
  return [...ids].map(String).sort().join(',')
}

function readSelectedVoucher(currentIds) {
  try {
    const raw = typeof uni.getStorageSync === 'function' ? uni.getStorageSync(VOUCHER_STORAGE_KEY) : ''
    if (!raw) {
      selectedVoucher.value = null
      return
    }
    const data = typeof raw === 'string' ? JSON.parse(raw) : raw
    if (!data || typeof data !== 'object') {
      selectedVoucher.value = null
      return
    }
    const fp = fingerprintIds(currentIds || itemIds.value)
    if (data.fingerprint && fp && data.fingerprint !== fp) {
      // 商品上下文变化后作废旧选择，需重新核验
      selectedVoucher.value = null
      if (typeof uni.removeStorageSync === 'function') uni.removeStorageSync(VOUCHER_STORAGE_KEY)
      return
    }
    selectedVoucher.value = data
  } catch {
    selectedVoucher.value = null
  }
}

function maskPhone(value) {
  const phone = String(value || '').replace(/\s+/g, '')
  if (/^\d{11}$/.test(phone)) return `${phone.slice(0, 3)}****${phone.slice(7)}`
  return phone
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function readSelectedAddress() {
  try {
    const raw = typeof uni.getStorageSync === 'function' ? uni.getStorageSync('consumer_selected_address') : ''
    if (!raw) {
      selectedAddress.value = null
      return
    }
    selectedAddress.value = typeof raw === 'string' ? JSON.parse(raw) : raw
  } catch {
    selectedAddress.value = null
  }
}

async function loadPreview() {
  loading.value = true
  error.value = ''
  try {
    const ids = itemIds.value.length ? itemIds.value : null
    const data = await consumerApi.cart.checkoutPreview(ids)
    if (!data || !Array.isArray(data.items)) {
      throw new Error('结算预览响应格式无法识别。')
    }
    if (!data.summary?.display_total) {
      throw new Error('结算金额核验失败')
    }
    preview.value = data
    if (Array.isArray(data.item_ids) && data.item_ids.length) {
      itemIds.value = data.item_ids.map(String)
    }
    readSelectedVoucher(itemIds.value)
  } catch (err) {
    preview.value = null
    error.value = err?.status === 404
      ? '结算预览接口尚未开放。'
      : (err?.message || '暂时无法核验结算信息。')
  } finally {
    loading.value = false
  }
}

function openDelivery() {
  const note = preview.value?.delivery?.note || '配送方式待正式规则接入'
  toast(note)
}

function openVoucher() {
  const ids = itemIds.value.join(',')
  const address = address.value?.id ? `&address_id=${encodeURIComponent(address.value.id)}` : ''
  const selected = selectedVoucher.value?.selection
    ? `&selected=${encodeURIComponent(selectedVoucher.value.selection)}`
    : ''
  uni.navigateTo({
    url: `/pages/order-voucher/index?item_ids=${encodeURIComponent(ids)}${address}${selected}`,
    fail: () => toast('代金券选择页尚未接通'),
  })
}

function openRemark() {
  remarkOpen.value = true
}

function goAddresses() {
  if (!getConsumerToken()) {
    uni.navigateTo({ url: '/pages/account/index' })
    return
  }
  uni.navigateTo({ url: '/pages/addresses/index?select=1' })
}

async function submitOrder() {
  if (submitting.value || !canAttemptSubmit.value) return
  if (!address.value) {
    toast('请先选择收货地址')
    return
  }

  submitting.value = true
  try {
    // 再次拉预览，确保金额/库存以服务端最新核验为准
    const latest = await consumerApi.cart.checkoutPreview(itemIds.value)
    if (!latest?.summary?.display_total) {
      throw new Error('结算金额核验失败')
    }
    preview.value = latest

    if (latest.can_submit === false || latest.preview) {
      toast(latest.submit_blocked_reason || '正式下单尚未开放，未创建订单')
      return
    }

    // 正式创建订单接口就绪后再接通；此处不模拟成功跳转
    toast('下单接口尚未开放')
  } catch (err) {
    toast(err?.message || '提交失败，请重试')
  } finally {
    submitting.value = false
  }
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/cart/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./confirm-page.css"></style>
