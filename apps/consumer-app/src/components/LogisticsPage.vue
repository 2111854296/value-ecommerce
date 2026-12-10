<template>
  <view class="lg-page">
    <view class="lg-chrome">
      <view class="lg-nav">
        <HomeButton class="lg-nav-btn" aria-label="返回" @click="back">
          <image class="lg-nav-icon" :src="icon('back')" mode="aspectFit" />
        </HomeButton>
        <text class="lg-nav-title">物流详情</text>
        <view class="lg-nav-spacer" />
      </view>
    </view>

    <view class="lg-body">
      <view v-if="loading" class="lg-state">正在查询物流信息…</view>
      <view v-else-if="loadError" class="lg-state">
        <text>{{ loadError }}</text>
        <HomeButton class="lg-retry" @click="loadLogistics">重新查询</HomeButton>
      </view>

      <template v-else-if="payload">
        <view class="lg-card lg-status">
          <view class="lg-status-icon-wrap">
            <image class="lg-status-icon" :src="icon(statusIcon)" mode="aspectFit" />
          </view>
          <view class="lg-status-copy">
            <text class="lg-status-title">{{ payload.status_label || '物流状态待确认' }}</text>
            <text v-if="payload.status_desc" class="lg-status-desc">{{ payload.status_desc }}</text>
            <text class="lg-status-note">{{ payload.footnote || '物流状态以服务端返回为准' }}</text>
          </view>
        </view>

        <view class="lg-card lg-waybill">
          <text class="lg-card-title">运单信息</text>
          <view class="lg-waybill-row">
            <text class="lg-waybill-key">快递公司</text>
            <text class="lg-waybill-value" :class="{ 'is-muted': !carrierName }">{{ carrierName || '暂无' }}</text>
          </view>
          <view class="lg-waybill-row">
            <text class="lg-waybill-key">运单号</text>
            <view class="lg-waybill-no">
              <text class="lg-waybill-value" :class="{ 'is-muted': !trackingNo }">{{ trackingNo || '暂无' }}</text>
              <HomeButton
                v-if="canCopyTracking"
                class="lg-copy"
                aria-label="复制运单号"
                @click="copyTracking"
              >
                <image class="lg-copy-icon" :src="icon('copy')" mode="aspectFit" />
              </HomeButton>
            </view>
          </view>
        </view>

        <view class="lg-card">
          <text class="lg-card-title">物流轨迹</text>

          <view v-if="packages.length > 1" class="lg-packages">
            <HomeButton
              v-for="(pkg, index) in packages"
              :key="pkg.id || index"
              class="lg-package-tab"
              :class="{ 'is-active': packageIndex === index }"
              @click="packageIndex = index"
            >
              {{ pkg.label || `包裹${index + 1}` }}
            </HomeButton>
          </view>

          <view v-if="isQueryFailed" class="lg-empty">
            <view class="lg-empty-icon-wrap">
              <image class="lg-empty-icon" :src="icon('alert')" mode="aspectFit" />
            </view>
            <text class="lg-empty-title">{{ errorTitle }}</text>
            <text class="lg-empty-desc">{{ errorDesc }}</text>
            <HomeButton
              v-if="errorRetryable"
              class="lg-retry"
              @click="loadLogistics"
            >
              重新查询
            </HomeButton>
          </view>

          <view v-else-if="!events.length" class="lg-empty">
            <view class="lg-empty-icon-wrap">
              <image class="lg-empty-icon" :src="icon(emptyIcon)" mode="aspectFit" />
            </view>
            <text class="lg-empty-title">{{ emptyTitle }}</text>
            <text class="lg-empty-desc">{{ emptyDesc }}</text>
          </view>

          <view v-else class="lg-timeline">
            <view
              v-for="(event, index) in events"
              :key="event.id || index"
              class="lg-event"
              :class="{ 'is-current': event.current || index === 0 }"
            >
              <view class="lg-event-dot" />
              <text class="lg-event-title">{{ event.title }}</text>
              <text v-if="event.description" class="lg-event-desc">{{ event.description }}</text>
              <text v-if="event.display_time || event.occurred_at" class="lg-event-time">
                {{ event.display_time || event.occurred_at }}
              </text>
            </view>
          </view>
        </view>

        <text v-if="previewNote" class="lg-note">{{ previewNote }}</text>
      </template>
    </view>

    <view class="lg-footer">
      <HomeButton class="lg-back-order" @click="backToOrder">返回订单详情</HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const orderId = ref('')
const forceUnavailable = ref(false)
const loading = ref(false)
const loadError = ref('')
const payload = ref(null)
const packageIndex = ref(0)

const packages = computed(() => (Array.isArray(payload.value?.packages) ? payload.value.packages : []))
const activePackage = computed(() => packages.value[packageIndex.value] || null)

const carrierName = computed(() => {
  return activePackage.value?.carrier_name
    || payload.value?.carrier_name
    || ''
})

const trackingNo = computed(() => {
  const value = activePackage.value?.tracking_no ?? payload.value?.tracking_no
  return typeof value === 'string' && value.trim() ? value.trim() : ''
})

const canCopyTracking = computed(() => {
  if (!trackingNo.value) return false
  if (activePackage.value?.tracking_no_copyable === false) return false
  if (payload.value?.tracking_no_copyable === false) return false
  return Boolean(activePackage.value?.tracking_no_copyable || payload.value?.tracking_no_copyable)
})

const events = computed(() => {
  const list = activePackage.value?.events
  return Array.isArray(list) ? list : []
})

const statusIcon = computed(() => {
  const name = String(payload.value?.status_icon || '').replace(/[^a-z0-9_-]/gi, '')
  const allowed = new Set(['truck', 'package', 'alert', 'pin', 'check'])
  return allowed.has(name) ? name : 'truck'
})

const isQueryFailed = computed(() => {
  if (payload.value?.query_ok === false) return true
  if (payload.value?.status === 'query_failed') return true
  return Boolean(payload.value?.error)
})

const errorTitle = computed(() => payload.value?.error?.title || '物流信息加载失败')
const errorDesc = computed(() => payload.value?.error?.description || '请检查网络后重试')
const errorRetryable = computed(() => payload.value?.error?.retryable !== false)

const emptyTitle = computed(() => {
  // 暂无轨迹 ≠ 配送异常：只展示服务端 empty_tracks 文案
  return payload.value?.empty_tracks?.title || '暂无物流轨迹'
})
const emptyDesc = computed(() => {
  return payload.value?.empty_tracks?.description || '发货后可在此查看'
})
const emptyIcon = computed(() => {
  const kind = payload.value?.empty_tracks?.kind
  if (kind === 'exception') return 'alert'
  return 'package'
})

const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

function icon(name) {
  const key = String(name || 'truck').replace(/[^a-z0-9_-]/gi, '') || 'truck'
  return assetUrl(`static/logistics/${key}.svg`)
}

async function loadLogistics() {
  if (!orderId.value && !forceUnavailable.value) {
    payload.value = null
    loadError.value = '订单编号无效。'
    return
  }
  loading.value = true
  loadError.value = ''
  try {
    const data = await consumerApi.orders.logistics(orderId.value || 'unknown', {
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') {
      throw new Error('物流响应格式无法识别。')
    }
    // 禁止把无轨迹当成配送异常：若服务端误标，前端仍按 empty_tracks.kind 展示
    if (data.empty_tracks?.kind === 'exception' && !data.exception_confirmed) {
      data.empty_tracks = {
        ...data.empty_tracks,
        kind: 'no_tracks',
        title: data.empty_tracks.title || '暂无物流轨迹',
      }
    }
    payload.value = data
    packageIndex.value = 0
    if (typeof window !== 'undefined') {
      window.__logisticsDebug = {
        orderId: orderId.value,
        status: data.status,
        queryOk: data.query_ok,
        events: Array.isArray(data.packages?.[0]?.events) ? data.packages[0].events.length : 0,
        tracking: data.tracking_no || null,
        emptyKind: data.empty_tracks?.kind || null,
      }
    }
  } catch (err) {
    payload.value = null
    loadError.value = err?.status === 404
      ? '订单不存在或无权查看物流。'
      : (err?.message || '物流查询失败，请稍后重试。')
  } finally {
    loading.value = false
  }
}

function copyTracking() {
  if (!canCopyTracking.value || !trackingNo.value) {
    toast('暂无运单号可复制')
    return
  }
  uni.setClipboardData({
    data: trackingNo.value,
    success: () => toast('运单号已复制'),
    fail: () => toast('复制失败'),
  })
}

function backToOrder() {
  if (!orderId.value) {
    uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/orders/index' }) })
    return
  }
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: `/pages/order/index?id=${encodeURIComponent(orderId.value)}`,
        fail: () => uni.reLaunch({ url: '/pages/orders/index' }),
      })
    },
  })
}

function back() {
  backToOrder()
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  orderId.value = query?.order_id == null && query?.id == null
    ? ''
    : String(query.order_id ?? query.id)
  forceUnavailable.value = query?.demo === 'error' || query?.unavailable === '1'
  loadLogistics()
})
</script>

<style scoped src="./logistics-page.css"></style>
