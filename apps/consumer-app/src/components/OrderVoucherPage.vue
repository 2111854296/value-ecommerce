<template>
  <AppPageLayout class="ov-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="选择代金券"
        manual-back
        :back-icon="icon('back')"
        @back="back"
      />
    </template>

    <view class="ov-body">
      <view class="ov-note">
        <image class="ov-note-icon" :src="icon('info')" mode="aspectFit" />
        <text class="ov-note-text">{{ tipText }}</text>
      </view>

      <view v-if="loading" class="ov-state">正在核验本单可用代金券…</view>
      <view v-else-if="error" class="ov-state">
        <text>{{ error }}</text>
        <HomeButton class="ov-retry" @click="loadOptions">重试</HomeButton>
      </view>

      <template v-else-if="payload">
        <HomeButton
          class="ov-none"
          :class="{ 'is-selected': draftSelection === 'none' }"
          :aria-disabled="!contractReady ? 'true' : 'false'"
          @click="selectNone"
        >
          <text class="ov-none-label">不使用代金券</text>
          <view class="ov-radio" aria-hidden="true">
            <image
              class="ov-radio-icon"
              :src="icon(draftSelection === 'none' ? 'radio-on' : 'radio-off')"
              mode="aspectFit"
            />
          </view>
        </HomeButton>

        <view v-if="!contractReady" class="ov-empty">
          <image class="ov-empty-icon" :src="icon('ticket')" mode="aspectFit" />
          <text class="ov-empty-title">{{ emptyTitle }}</text>
          <text v-for="(line, index) in emptyLines" :key="index" class="ov-empty-line">{{ line }}</text>
        </view>

        <template v-else>
          <view v-if="available.length" class="ov-section">
            <view class="ov-section-head">
              <text class="ov-section-title">可用代金券 ({{ availableCount }})</text>
              <text v-if="sampleBadge" class="ov-section-badge">{{ sampleBadge }}</text>
            </view>
            <HomeButton
              v-for="item in available"
              :key="item.id"
              class="ov-card"
              :class="{ 'is-selected': draftSelection === item.id }"
              @click="selectVoucher(item)"
            >
              <view class="ov-amount">
                <view class="ov-face">
                  <text class="ov-face-currency">{{ item.face_currency || '¥' }}</text>
                  <text class="ov-face-value">{{ item.face_display }}</text>
                </view>
                <text class="ov-face-label">{{ item.amount_label || '代金券' }}</text>
                <view class="ov-perforation" aria-hidden="true" />
              </view>
              <view class="ov-copy">
                <text class="ov-card-title">{{ item.title }}</text>
                <text v-if="item.condition_label" class="ov-card-meta">{{ item.condition_label }}</text>
                <text v-if="item.valid_until_label" class="ov-card-expiry">{{ item.valid_until_label }}</text>
              </view>
              <view class="ov-radio ov-card-radio" aria-hidden="true">
                <image
                  class="ov-radio-icon"
                  :src="icon(draftSelection === item.id ? 'radio-on' : 'radio-off')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>
          </view>

          <view v-if="unavailable.length" class="ov-section">
            <view class="ov-section-head">
              <text class="ov-section-title">不可用代金券 ({{ unavailableCount }})</text>
            </view>
            <view
              v-for="item in unavailable"
              :key="item.id"
              class="ov-card is-disabled"
            >
              <view class="ov-amount">
                <view class="ov-face">
                  <text class="ov-face-currency">{{ item.face_currency || '¥' }}</text>
                  <text class="ov-face-value">{{ item.face_display }}</text>
                </view>
                <text class="ov-face-label">{{ item.amount_label || '代金券' }}</text>
                <view class="ov-perforation" aria-hidden="true" />
              </view>
              <view class="ov-copy">
                <text class="ov-card-title">{{ item.title }}</text>
                <text class="ov-card-reason">{{ item.unavailable_reason || '本单不可用' }}</text>
                <text v-if="item.valid_until_label" class="ov-card-expiry">{{ item.valid_until_label }}</text>
              </view>
            </view>
          </view>
        </template>
      </template>
    </view>

    <template #footer>
      <view class="ov-footer">
        <view class="ov-estimate">
          <text class="ov-estimate-label">本单预计抵扣</text>
          <text class="ov-estimate-value">{{ estimateDisplay }}</text>
        </view>
        <HomeButton
          class="ov-confirm"
          :class="{ 'is-disabled': !canConfirm }"
          :aria-disabled="canConfirm ? 'false' : 'true'"
          @click="confirmSelection"
        >
          {{ confirmLabel }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const STORAGE_KEY = 'consumer_order_voucher_selection'

const itemIds = ref([])
const addressId = ref('')
const forceUnavailable = ref(false)
const loading = ref(false)
const error = ref('')
const payload = ref(null)
/** 'none' | voucher id | '' */
const draftSelection = ref('')
const baselineSelection = ref('')

const tipText = computed(() => payload.value?.tip || '优惠以本次订单服务端核验结果为准')
const contractReady = computed(() => payload.value?.contract_ready === true)
const available = computed(() => (Array.isArray(payload.value?.available) ? payload.value.available : []))
const unavailable = computed(() => (Array.isArray(payload.value?.unavailable) ? payload.value.unavailable : []))
const availableCount = computed(() => Number(payload.value?.available_count) || available.value.length)
const unavailableCount = computed(() => Number(payload.value?.unavailable_count) || unavailable.value.length)
const sampleBadge = computed(() => {
  const value = payload.value?.sample_badge
  return typeof value === 'string' ? value : ''
})
const emptyTitle = computed(() => payload.value?.empty_title || '代金券服务暂不可用')
const emptyLines = computed(() => {
  const lines = payload.value?.empty_lines
  return Array.isArray(lines) ? lines.filter((line) => typeof line === 'string' && line.trim()) : []
})

const selectedAvailable = computed(() => {
  if (!draftSelection.value || draftSelection.value === 'none') return null
  return available.value.find((item) => item.id === draftSelection.value) || null
})

const estimateDisplay = computed(() => {
  if (!contractReady.value) {
    return payload.value?.estimated_discount?.display || '待核验'
  }
  if (draftSelection.value === 'none' || !draftSelection.value) {
    return '¥0.00'
  }
  if (selectedAvailable.value?.display_discount) {
    return selectedAvailable.value.display_discount
  }
  return payload.value?.estimated_discount?.display || '待核验'
})

const canConfirm = computed(() => {
  if (!payload.value) return false
  if (payload.value.can_confirm === false) return false
  if (!contractReady.value) return false
  if (!draftSelection.value) return false
  if (draftSelection.value !== 'none' && !selectedAvailable.value) return false
  if (draftSelection.value !== 'none' && !selectedAvailable.value?.display_discount) return false
  return true
})

const confirmLabel = computed(() => {
  if (!contractReady.value) return payload.value?.confirm_label || '暂不可确认'
  return payload.value?.confirm_label || '确认选择'
})

function icon(name) {
  return assetUrl(`static/order-voucher/${name}.svg`)
}

function readStoredSelection(fingerprint) {
  try {
    const raw = typeof uni.getStorageSync === 'function' ? uni.getStorageSync(STORAGE_KEY) : ''
    if (!raw) return null
    const data = typeof raw === 'string' ? JSON.parse(raw) : raw
    if (!data || typeof data !== 'object') return null
    if (fingerprint && data.fingerprint && data.fingerprint !== fingerprint) return null
    return data
  } catch {
    return null
  }
}

function syncDraftFromPayload() {
  const serverSelection = payload.value?.selection
  const fingerprint = payload.value?.context?.fingerprint || fingerprintFromIds(itemIds.value)
  const stored = readStoredSelection(fingerprint)

  let next = ''
  if (serverSelection === 'none' || (typeof serverSelection === 'string' && serverSelection)) {
    next = String(serverSelection)
  }
  if (stored?.selection) {
    next = String(stored.selection)
  }
  if (next && next !== 'none' && !available.value.some((item) => item.id === next)) {
    next = ''
  }
  if (!next && contractReady.value) next = 'none'
  draftSelection.value = next
  baselineSelection.value = stored?.selection ? String(stored.selection) : (next || '')
}

function fingerprintFromIds(ids) {
  return [...ids].map(String).sort().join(',')
}

async function loadOptions() {
  loading.value = true
  error.value = ''
  try {
    const data = await consumerApi.cart.checkoutVouchers({
      item_ids: itemIds.value.length ? itemIds.value : null,
      address_id: addressId.value || null,
      selected_id: draftSelection.value || null,
      unavailable: forceUnavailable.value,
    })
    if (!data || typeof data !== 'object') {
      throw new Error('代金券核验响应格式无法识别。')
    }
    payload.value = data
    if (Array.isArray(data.context?.item_ids) && data.context.item_ids.length) {
      itemIds.value = data.context.item_ids.map(String)
    }
    syncDraftFromPayload()
    if (typeof window !== 'undefined') {
      window.__orderVoucherDebug = {
        contractReady: data.contract_ready === true,
        selection: draftSelection.value,
        estimate: estimateDisplay.value,
        available: available.value.length,
        unavailable: unavailable.value.length,
        canConfirm: canConfirm.value,
      }
    }
  } catch (err) {
    payload.value = null
    error.value = err?.status === 404
      ? '订单代金券核验接口尚未开放。'
      : (err?.message || '暂时无法核验可用代金券。')
  } finally {
    loading.value = false
  }
}

function selectNone() {
  if (!contractReady.value) return
  draftSelection.value = 'none'
}

function selectVoucher(item) {
  if (!contractReady.value || !item?.selectable) return
  if (!item.display_discount) {
    toast('该券暂无服务端抵扣核验结果')
    return
  }
  draftSelection.value = item.id
}

function confirmSelection() {
  if (!canConfirm.value) return
  const fingerprint = payload.value?.context?.fingerprint || fingerprintFromIds(itemIds.value)
  const record = {
    selection: draftSelection.value,
    fingerprint,
    item_ids: itemIds.value.slice(),
    address_id: addressId.value || payload.value?.context?.address_id || null,
    confirmed_at: Date.now(),
    preview: payload.value?.preview === true,
    policy_confirmed: payload.value?.policy_confirmed === true,
  }
  if (draftSelection.value === 'none') {
    record.voucher_id = null
    record.display_discount = '¥0.00'
    record.label = '不使用代金券'
    record.discount_amount = '0.00'
  } else {
    const hit = selectedAvailable.value
    record.voucher_id = hit.id
    record.title = hit.title
    record.face_display = hit.face_display
    // 仅保存服务端核验抵扣字段，不用面额充当抵扣
    record.discount_amount = hit.discount_amount
    record.display_discount = hit.display_discount
    record.label = hit.display_discount
  }
  try {
    if (typeof uni.setStorageSync === 'function') {
      uni.setStorageSync(STORAGE_KEY, JSON.stringify(record))
    }
  } catch {
    toast('无法保存选择，请重试')
    return
  }
  if (record.preview || !record.policy_confirmed) {
    toast('已记录选择（预览，未改订单金额）')
  } else {
    toast('已确认选择')
  }
  uni.navigateBack({ fail: () => goConfirm() })
}

function goConfirm() {
  const ids = itemIds.value.join(',')
  uni.reLaunch({
    url: ids ? `/pages/confirm/index?item_ids=${encodeURIComponent(ids)}` : '/pages/confirm/index',
  })
}

function back() {
  // 取消不写 storage，保留进入页面前的订单选择
  uni.navigateBack({ fail: () => goConfirm() })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页不展示五栏 */ }
  const raw = query?.item_ids == null ? '' : String(query.item_ids)
  itemIds.value = raw.split(',').map((id) => id.trim()).filter(Boolean)
  if (query?.address_id != null) addressId.value = String(query.address_id)
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  const selected = query?.selected == null ? '' : String(query.selected)
  if (selected) draftSelection.value = selected
  loadOptions()
})
</script>

<style scoped src="./order-voucher-page.css"></style>
