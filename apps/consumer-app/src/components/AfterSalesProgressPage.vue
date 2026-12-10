<template>
  <view class="asp-page">
    <view class="asp-chrome">
      <view class="asp-nav">
        <HomeButton class="asp-nav-btn" aria-label="返回" @click="backToRecords">
          <image class="asp-nav-icon" :src="icon('back')" mode="aspectFit" />
        </HomeButton>
        <text class="asp-nav-title">售后进度</text>
        <view class="asp-nav-spacer" />
      </view>
    </view>

    <view class="asp-body">
      <view v-if="loading" class="asp-boot">正在查询售后进度…</view>

      <template v-else-if="isQueryFailed">
        <view class="asp-card asp-state-card">
          <view class="asp-state-icon-wrap">
            <image class="asp-state-icon" :src="icon('alert')" mode="aspectFit" />
          </view>
          <text class="asp-state-title">{{ errorTitle }}</text>
          <text class="asp-state-desc">{{ errorDesc }}</text>
          <HomeButton
            v-if="errorRetryable"
            class="asp-retry"
            @click="loadProgress"
          >
            重新查询
          </HomeButton>
        </view>
      </template>

      <template v-else-if="payload">
        <view class="asp-card asp-status">
          <view class="asp-status-icon-wrap">
            <image class="asp-status-icon" :src="icon(statusIcon)" mode="aspectFit" />
          </view>
          <view class="asp-status-copy">
            <text class="asp-status-title">{{ payload.status_label || '售后状态待确认' }}</text>
            <text v-if="payload.status_desc" class="asp-status-desc">{{ payload.status_desc }}</text>
          </view>
        </view>

        <view class="asp-card">
          <text class="asp-heading">售后信息</text>
          <view class="asp-row">
            <text class="asp-row-key">售后单号</text>
            <view class="asp-ticket-wrap">
              <text class="asp-row-value asp-ticket-no">{{ ticketNo || '暂无' }}</text>
              <HomeButton
                v-if="canCopyTicket"
                class="asp-copy"
                aria-label="复制售后单号"
                @click="copyTicket"
              >
                <image class="asp-copy-icon" :src="icon('copy')" mode="aspectFit" />
              </HomeButton>
            </view>
          </view>

          <view class="asp-product">
            <image
              v-if="product?.cover_url"
              class="asp-thumb"
              :src="resolveMedia(product.cover_url)"
              mode="aspectFill"
            />
            <view v-else class="asp-thumb-fallback">
              <image class="asp-thumb-icon" :src="icon('package')" mode="aspectFit" />
            </view>
            <view class="asp-product-copy">
              <text class="asp-product-name">{{ product?.name || '商品' }}</text>
              <text v-if="product?.spec_label" class="asp-product-spec">{{ product.spec_label }}</text>
            </view>
          </view>
        </view>

        <view class="asp-card">
          <text class="asp-heading">退款信息</text>
          <view class="asp-row">
            <text class="asp-row-key">申请退款金额</text>
            <text
              class="asp-row-value asp-amount"
              :class="{ 'is-pending': refund.applied.pending }"
            >
              {{ refund.applied.display }}
            </text>
          </view>
          <view class="asp-row">
            <text class="asp-row-key">核准退款金额</text>
            <text
              class="asp-row-value asp-amount"
              :class="{ 'is-pending': refund.approved.pending }"
            >
              {{ refund.approved.display }}
            </text>
          </view>
          <view class="asp-row">
            <text class="asp-row-key">实际退款金额</text>
            <text
              class="asp-row-value asp-amount"
              :class="{
                'is-pending': refund.received.pending,
                'is-received': !refund.received.pending,
              }"
            >
              {{ refund.received.display }}
            </text>
          </view>
        </view>

        <view class="asp-card">
          <text class="asp-heading">处理进度</text>
          <view v-if="events.length" class="asp-timeline">
            <view
              v-for="(event, index) in events"
              :key="event.id || index"
              class="asp-event"
              :class="{ 'is-latest': event.current || index === 0 }"
            >
              <view class="asp-node" />
              <text class="asp-event-title">{{ event.title }}</text>
              <text v-if="event.description" class="asp-event-desc">{{ event.description }}</text>
              <text v-if="event.display_time || event.occurred_at" class="asp-event-time">
                {{ event.display_time || event.occurred_at }}
              </text>
            </view>
          </view>
          <view v-else class="asp-empty-events">暂无处理记录</view>
        </view>

        <text v-if="previewNote" class="asp-note">{{ previewNote }}</text>
      </template>
    </view>

    <view class="asp-footer">
      <HomeButton
        class="asp-footer-btn"
        :class="{ 'is-outline': isQueryFailed }"
        @click="backToRecords"
      >
        返回售后记录
      </HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const afterSalesId = ref('')
const listFilter = ref('all')
const forceUnavailable = ref(false)
const loading = ref(false)
const payload = ref(null)

const product = computed(() => payload.value?.product || null)
const events = computed(() => (Array.isArray(payload.value?.events) ? payload.value.events : []))

const ticketNo = computed(() => {
  const value = payload.value?.ticket_no
  return typeof value === 'string' && value.trim() ? value.trim() : ''
})

const canCopyTicket = computed(() => {
  if (!ticketNo.value) return false
  return payload.value?.ticket_no_copyable !== false
})

const refund = computed(() => {
  const raw = payload.value?.refund || {}
  const normalize = (field) => {
    if (!field || typeof field !== 'object') {
      return { display: '待核验', pending: true, value: null }
    }
    if (field.pending || !field.display) {
      return { display: field.display || '待核验', pending: true, value: null }
    }
    return {
      display: String(field.display),
      pending: false,
      value: field.value == null ? null : String(field.value),
    }
  }
  return {
    applied: normalize(raw.applied),
    approved: normalize(raw.approved),
    received: normalize(raw.received),
  }
})

const statusIcon = computed(() => {
  const name = String(payload.value?.status_icon || '').replace(/[^a-z0-9_-]/gi, '')
  const allowed = new Set(['clock', 'check', 'alert', 'package', 'retry'])
  return allowed.has(name) ? name : 'clock'
})

const isQueryFailed = computed(() => {
  if (!payload.value && !loading.value) return Boolean(afterSalesId.value || forceUnavailable.value)
  if (payload.value?.query_ok === false) return true
  if (payload.value?.status === 'query_failed') return true
  return Boolean(payload.value?.error)
})

const errorTitle = computed(() => payload.value?.error?.title || payload.value?.status_label || '售后进度查询失败')
const errorDesc = computed(() => payload.value?.error?.description || payload.value?.status_desc || '请检查网络后重新查询')
const errorRetryable = computed(() => payload.value?.error?.retryable !== false)

const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/after-sales-progress/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

async function loadProgress() {
  // 重试只查询，不发起退款
  if (!afterSalesId.value && !forceUnavailable.value) {
    payload.value = {
      query_ok: false,
      error: {
        title: '售后进度查询失败',
        description: '缺少售后编号',
        retryable: false,
      },
    }
    return
  }

  loading.value = true
  try {
    const data = await consumerApi.afterSalesRecords.progress(afterSalesId.value || 'unknown', {
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('售后进度响应格式无法识别。')
    payload.value = data
    if (typeof window !== 'undefined') {
      window.__afterSalesProgressDebug = {
        id: afterSalesId.value,
        status: data.status,
        queryOk: data.query_ok,
        events: Array.isArray(data.events) ? data.events.length : 0,
        ticket: data.ticket_no,
        receivedPending: data.refund?.received?.pending,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: {
        title: '售后进度查询失败',
        description: err?.status === 404
          ? '售后进度接口尚未开放或记录不存在。'
          : (err?.message || '请检查网络后重新查询'),
        retryable: true,
      },
    }
  } finally {
    loading.value = false
  }
}

function copyTicket() {
  if (!canCopyTicket.value || !ticketNo.value) {
    toast('暂无可复制的售后单号')
    return
  }
  uni.setClipboardData({
    data: ticketNo.value,
    success: () => toast('售后单号已复制'),
    fail: () => toast('复制失败'),
  })
}

function backToRecords() {
  uni.navigateBack({
    fail: () => {
      const filter = listFilter.value && listFilter.value !== 'all'
        ? `?filter=${encodeURIComponent(listFilter.value)}`
        : ''
      uni.redirectTo({
        url: `/pages/after-sales-records/index${filter}`,
        fail: () => uni.reLaunch({ url: `/pages/after-sales-records/index${filter}` }),
      })
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  afterSalesId.value = query?.id == null && query?.after_sales_id == null
    ? ''
    : String(query.id ?? query.after_sales_id)
  listFilter.value = query?.filter ? String(query.filter) : 'all'
  forceUnavailable.value = query?.demo === 'error' || query?.unavailable === '1'
  loadProgress()
})
</script>

<style scoped src="./after-sales-progress-page.css"></style>
