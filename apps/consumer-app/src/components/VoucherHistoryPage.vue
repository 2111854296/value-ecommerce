<template>
  <AppPageLayout class="vh-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="代金券使用记录"
        manual-back
        :back-icon="assetUrl('static/voucher-history/back.svg')"
        @back="back"
      />
    </template>

    <template #sticky>
      <view class="vh-tabs">
        <HomeButton
          v-for="tab in tabs"
          :key="tab.id"
          class="vh-tab"
          :class="{ active: activeTab === tab.id }"
          @click="switchTab(tab.id)"
        >
          {{ tab.label }}
        </HomeButton>
      </view>
    </template>

    <view class="vh-scroll-inner">
          <AppListState
            v-if="loading && !records.length"
            kind="loading"
            title="正在读取使用记录…"
          />
          <AppListState
            v-else-if="error"
            kind="error"
            :title="error"
            action-label="重试"
            @action="reload"
          />
          <AppListState
            v-else-if="!records.length"
            kind="empty"
            title="当前分类暂无记录"
          />
          <view v-else class="vh-list">
            <view
              v-for="item in records"
              :key="item.public_id"
              class="vh-card"
            >
              <image
                class="vh-icon"
                :src="recordIcon(item.icon)"
                mode="aspectFit"
              />
              <view class="vh-copy">
                <text class="vh-title">{{ item.title }}</text>
                <text v-if="item.order_label" class="vh-meta">{{ item.order_label }}</text>
                <text v-if="item.time_label" class="vh-meta">{{ item.time_label }}</text>
              </view>
              <view class="vh-right">
                <text
                  class="vh-badge"
                  :class="badgeClass(item.status)"
                >
                  {{ item.status_label || statusFallback(item.status) }}
                </text>
                <view class="vh-amount">
                  <text class="vh-currency">¥</text>
                  <text class="vh-number">{{ item.display_amount || item.amount || '—' }}</text>
                </view>
              </view>
            </view>
          </view>

          <AppPagination
            v-if="showPager"
            :page="page"
            :page-size="pageSize"
            :total="total"
            :has-more="hasMore"
            :disabled="loading"
            @prev="goPrev"
            @next="goNext"
          />

          <view v-if="footerNote && !error" class="vh-notice">
            <image
              class="vh-notice-icon"
              :src="assetUrl('static/voucher-history/info.svg')"
              mode="aspectFit"
            />
            <text class="vh-notice-text">{{ footerNote }}</text>
          </view>

          <view v-if="previewNote && !error" class="vh-preview-note">{{ previewNote }}</view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import AppPagination from './AppPagination.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const DEFAULT_TABS = [
  { id: 'all', label: '全部' },
  { id: 'used', label: '已使用' },
  { id: 'expired', label: '已过期' },
]

const tabs = ref(DEFAULT_TABS.map((tab) => ({ ...tab })))
const activeTab = ref('all')
const records = ref([])
const loading = ref(false)
const error = ref('')
const page = ref(1)
const total = ref(null)
const hasMore = ref(false)
const footerNote = ref('')
const previewNote = ref('')
const pageSize = 20
let requestSeq = 0

const showPager = computed(() => !error.value && (records.value.length > 0 || page.value > 1))

onShow(() => {
  reload()
})

function recordIcon(name) {
  const key = String(name || 'voucher').replace(/[^a-z0-9_-]/gi, '') || 'voucher'
  const allowed = new Set(['voucher', 'info', 'back'])
  const safe = allowed.has(key) ? key : 'voucher'
  return assetUrl(`static/voucher-history/${safe}.svg`)
}

function badgeClass(status) {
  if (status === 'used') return 'is-used'
  if (status === 'expired') return 'is-expired'
  return 'is-default'
}

function statusFallback(status) {
  if (status === 'used') return '已使用'
  if (status === 'expired') return '已过期'
  return '—'
}

function readTotal(value) {
  if (value == null || value === '' || !Number.isFinite(Number(value))) return null
  return Number(value)
}

async function fetchPage(nextPage) {
  const seq = ++requestSeq
  loading.value = true
  error.value = ''
  records.value = []

  try {
    const data = await consumerApi.vouchers.usage({
      status: activeTab.value,
      page: nextPage,
      page_size: pageSize,
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('使用记录响应格式无法识别。')
    }
    if (Array.isArray(data.tabs) && data.tabs.length) {
      tabs.value = data.tabs
    }
    records.value = data.items
    page.value = Number(data.page) || nextPage
    total.value = readTotal(data.total)
    hasMore.value = data.truncated != null
      ? Boolean(data.truncated)
      : (total.value != null ? page.value * pageSize < total.value : false)
    footerNote.value = data.footer_note || ''
    previewNote.value = data.preview ? (data.note || '') : ''
  } catch (err) {
    if (seq !== requestSeq) return
    records.value = []
    hasMore.value = false
    error.value = err?.status === 404
      ? '使用记录接口尚未开放。'
      : (err?.message || '暂时无法读取使用记录。')
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function reload() {
  page.value = 1
  total.value = null
  hasMore.value = false
  return fetchPage(1)
}

function switchTab(tabId) {
  if (activeTab.value === tabId || loading.value) return
  activeTab.value = tabId
  reload()
}

function canGoNext() {
  if (total.value != null && pageSize > 0) {
    return page.value < Math.max(1, Math.ceil(total.value / pageSize))
  }
  return hasMore.value
}

function goPrev() {
  if (loading.value || page.value <= 1) return
  return fetchPage(page.value - 1)
}

function goNext() {
  if (loading.value || !canGoNext()) return
  return fetchPage(page.value + 1)
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/coupons/index' }) })
}
</script>

<style scoped src="./voucher-history-page.css"></style>
