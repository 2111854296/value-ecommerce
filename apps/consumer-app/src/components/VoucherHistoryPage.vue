<template>
  <view class="vh-page">
    <view class="vh-header">
      <view class="vh-nav">
        <HomeButton class="vh-nav-btn" aria-label="返回" @click="back">
          <image class="vh-nav-icon" :src="assetUrl('static/voucher-history/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="vh-nav-title">代金券使用记录</text>
        <view class="vh-nav-spacer" />
      </view>
    </view>

    <view class="vh-body">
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

      <scroll-view
        scroll-y
        class="vh-scroll"
        :show-scrollbar="false"
        @scrolltolower="loadMore"
      >
        <view class="vh-scroll-inner">
          <view v-if="loading && !records.length" class="vh-state">正在读取使用记录…</view>
          <view v-else-if="error" class="vh-state">
            <text>{{ error }}</text>
            <HomeButton class="vh-retry" @click="reload">重试</HomeButton>
          </view>
          <view v-else-if="!records.length" class="vh-state">当前分类暂无记录</view>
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

          <view v-if="loadingMore" class="vh-foot">加载中…</view>
          <view v-else-if="!truncated && records.length" class="vh-foot">没有更多了</view>

          <view v-if="footerNote" class="vh-notice">
            <image
              class="vh-notice-icon"
              :src="assetUrl('static/voucher-history/info.svg')"
              mode="aspectFit"
            />
            <text class="vh-notice-text">{{ footerNote }}</text>
          </view>

          <view v-if="previewNote" class="vh-preview-note">{{ previewNote }}</view>
        </view>
      </scroll-view>
    </view>
  </view>
</template>

<script setup>
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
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
const loadingMore = ref(false)
const error = ref('')
const page = ref(1)
const truncated = ref(false)
const footerNote = ref('')
const previewNote = ref('')
const pageSize = 20
let requestSeq = 0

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

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = ''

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
    records.value = append ? records.value.concat(data.items) : data.items
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > records.value.length
    footerNote.value = data.footer_note || ''
    previewNote.value = data.preview ? (data.note || '') : ''
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      records.value = []
      error.value = err?.status === 404
        ? '使用记录接口尚未开放。'
        : (err?.message || '暂时无法读取使用记录。')
    } else {
      toast(err?.message || '加载更多失败')
    }
  } finally {
    if (seq === requestSeq) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function reload() {
  page.value = 1
  truncated.value = false
  return fetchPage(1, { append: false })
}

function switchTab(tabId) {
  if (activeTab.value === tabId) return
  activeTab.value = tabId
  reload()
}

function loadMore() {
  if (loading.value || loadingMore.value || !truncated.value) return
  fetchPage(page.value + 1, { append: true })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/coupons/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./voucher-history-page.css"></style>
