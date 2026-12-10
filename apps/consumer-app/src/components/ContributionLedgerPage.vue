<template>
  <view class="cl-page">
    <view class="cl-header">
      <view class="cl-nav">
        <HomeButton class="cl-nav-btn" aria-label="返回" @click="back">
          <image class="cl-nav-icon" :src="assetUrl('static/ledger/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="cl-nav-title">贡献值明细</text>
        <view class="cl-nav-spacer" />
      </view>
    </view>

    <view class="cl-body">
      <view class="cl-tabs">
        <HomeButton
          v-for="tab in tabs"
          :key="tab.id"
          class="cl-tab"
          :class="{ active: activeTab === tab.id }"
          @click="switchTab(tab.id)"
        >
          {{ tab.label }}
        </HomeButton>
      </view>

      <scroll-view
        scroll-y
        class="cl-scroll"
        :show-scrollbar="false"
        @scrolltolower="loadMore"
      >
        <view class="cl-scroll-inner">
          <view v-if="loading && !entries.length" class="cl-state">正在读取明细…</view>
          <view v-else-if="error" class="cl-state">
            <text>{{ error }}</text>
            <HomeButton class="cl-retry" @click="reload">重试</HomeButton>
          </view>
          <view v-else-if="!entries.length" class="cl-state">当前分类暂无记录</view>
          <view v-else class="cl-ledger">
            <view
              v-for="entry in entries"
              :key="entry.id"
              class="cl-record"
            >
              <image
                class="cl-record-icon"
                :src="entryIcon(entry.icon)"
                mode="aspectFit"
              />
              <view class="cl-record-main">
                <text class="cl-record-title">{{ entry.title }}</text>
                <text class="cl-record-time">{{ entry.occurred_at }}</text>
              </view>
              <view class="cl-record-end">
                <text
                  class="cl-amount"
                  :class="{ negative: Number(entry.delta) < 0 }"
                >
                  {{ entry.display_delta || formatDelta(entry.delta) }}
                </text>
                <text
                  v-if="entry.verified && entry.verified_label"
                  class="cl-verified"
                >
                  {{ entry.verified_label }}
                </text>
              </view>
            </view>
          </view>

          <view v-if="loadingMore" class="cl-foot">加载中…</view>
          <view v-else-if="!truncated && entries.length" class="cl-foot">没有更多了</view>

          <view v-if="footerNote" class="cl-notice">
            <image
              class="cl-notice-icon"
              :src="assetUrl('static/ledger/info.svg')"
              mode="aspectFit"
            />
            <text class="cl-notice-text">{{ footerNote }}</text>
          </view>

          <view v-if="previewNote" class="cl-preview-note">{{ previewNote }}</view>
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
  { id: 'earn', label: '获得' },
  { id: 'use', label: '使用' },
  { id: 'adjust', label: '调整' },
]

const tabs = ref(DEFAULT_TABS.map((tab) => ({ ...tab })))
const activeTab = ref('all')
const entries = ref([])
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

function formatDelta(value) {
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  if (num > 0) return `+${num}`
  if (num < 0) return `−${Math.abs(num)}`
  return '0'
}

function entryIcon(name) {
  const allowed = new Set(['cart', 'calendar', 'play', 'gift', 'ledger'])
  const key = allowed.has(String(name)) ? String(name) : 'ledger'
  return assetUrl(`static/ledger/${key}.svg`)
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = ''

  try {
    const data = await consumerApi.contribution.entries({
      category: activeTab.value,
      page: nextPage,
      page_size: pageSize,
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('贡献值明细响应格式无法识别。')
    }
    if (Array.isArray(data.tabs) && data.tabs.length) {
      tabs.value = data.tabs
    }
    entries.value = append ? entries.value.concat(data.items) : data.items
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > entries.value.length
    footerNote.value = data.footer_note || ''
    previewNote.value = data.preview ? (data.note || '') : ''
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      entries.value = []
      error.value = err?.status === 404
        ? '贡献值明细接口尚未开放。'
        : (err?.message || '暂时无法读取贡献值明细。')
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
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/contribution/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./contribution-ledger-page.css"></style>
