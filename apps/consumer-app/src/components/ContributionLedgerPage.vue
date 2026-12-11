<template>
  <AppPageLayout class="cl-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="贡献值明细"
        manual-back
        :back-icon="assetUrl('static/ledger/back.svg')"
        @back="back"
      />
    </template>

    <template #sticky>
      <view class="cl-sticky">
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
      </view>
    </template>

    <view class="cl-scroll-inner">
          <AppListState
            v-if="loading && !entries.length"
            kind="loading"
            title="正在读取明细…"
          />
          <AppListState
            v-else-if="error"
            kind="error"
            :title="error"
            action-label="重试"
            @action="reload"
          />
          <AppListState
            v-else-if="!entries.length"
            kind="empty"
            title="当前分类暂无记录"
          />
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

          <view v-if="footerNote && !error" class="cl-notice">
            <image
              class="cl-notice-icon"
              :src="assetUrl('static/ledger/info.svg')"
              mode="aspectFit"
            />
            <text class="cl-notice-text">{{ footerNote }}</text>
          </view>

          <view v-if="previewNote && !error" class="cl-preview-note">{{ previewNote }}</view>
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
import { mapContributionEntry } from '../utils/contribution-map.js'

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
const error = ref('')
const page = ref(1)
const total = ref(null)
const hasMore = ref(false)
const footerNote = ref('')
const previewNote = ref('')
const pageSize = 20
let requestSeq = 0

const showPager = computed(() => !error.value && (entries.value.length > 0 || page.value > 1))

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

function readTotal(value) {
  if (value == null || value === '' || !Number.isFinite(Number(value))) return null
  return Number(value)
}

async function fetchPage(nextPage) {
  const seq = ++requestSeq
  loading.value = true
  error.value = ''
  entries.value = []

  try {
    // C09-1：正式接口禁止 category 等多余 query（422）；本地 fixture 无此限制但也不依赖
    const data = await consumerApi.contribution.entries({
      page: nextPage,
      page_size: pageSize,
      sort: 'newest',
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('贡献值明细响应格式无法识别。')
    }
    if (Array.isArray(data.tabs) && data.tabs.length) {
      tabs.value = data.tabs
    } else {
      tabs.value = DEFAULT_TABS.map((tab) => ({ ...tab }))
    }
    let mapped = data.items.map(mapContributionEntry).filter(Boolean)
    if (activeTab.value && activeTab.value !== 'all') {
      mapped = mapped.filter((entry) => entry.category === activeTab.value)
    }
    entries.value = mapped
    page.value = Number(data.page) || nextPage
    total.value = readTotal(data.total)
    hasMore.value = data.truncated != null
      ? Boolean(data.truncated)
      : (total.value != null ? page.value * pageSize < total.value : false)
    footerNote.value = data.footer_note || ''
    previewNote.value = data.preview
      ? (data.note || '')
      : (data.note || '账本条目为整数单位变动；无兑换或收益说明。')
  } catch (err) {
    if (seq !== requestSeq) return
    entries.value = []
    hasMore.value = false
    if (err?.status === 401) {
      error.value = '登录后可查看本人贡献值明细。'
    } else if (err?.status === 404) {
      error.value = '暂无本人贡献值账户。'
    } else {
      error.value = err?.message || '暂时无法读取贡献值明细。'
    }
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
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/contribution/index' }) })
}
</script>

<style scoped src="./contribution-ledger-page.css"></style>
