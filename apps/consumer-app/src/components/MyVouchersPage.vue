<template>
  <AppPageLayout class="vc-page" :show-tab-bar="false" @reach-bottom="loadMore">
    <template #nav>
      <view class="vc-hero">
        <view class="vc-wave" aria-hidden="true" />
        <view class="vc-wave second" aria-hidden="true" />
        <AppNavBar
          title="我的代金券"
          manual-back
          :back-icon="assetUrl('static/vouchers/back.svg')"
          @back="back"
        />
        <image
          class="vc-ticket-art"
          :src="assetUrl('static/vouchers/hero-ticket.svg')"
          mode="aspectFit"
        />
      </view>
    </template>

    <template #sticky>
    <view class="vc-tabs">
      <HomeButton
        v-for="tab in tabs"
        :key="tab.id"
        class="vc-tab"
        :class="{ active: activeTab === tab.id }"
        @click="switchTab(tab.id)"
      >
        {{ tab.label_with_count || `${tab.label}(${tab.count || 0})` }}
      </HomeButton>
    </view>
    </template>

    <view class="vc-scroll-inner">
        <AppListState
          v-if="loading && !vouchers.length"
          kind="loading"
          title="正在读取代金券…"
        />
        <AppListState
          v-else-if="error"
          kind="error"
          :title="error"
          action-label="重试"
          @action="reload"
        />
        <AppListState
          v-else-if="!vouchers.length"
          kind="empty"
          title="当前分类暂无代金券"
        />
        <view v-else class="vc-list">
          <view
            v-for="item in vouchers"
            :key="item.public_id"
            class="vc-card"
            :class="{ 'is-muted': item.status !== 'available' }"
          >
            <view class="vc-amount">
              <view class="vc-amount-value">
                <text v-if="item.currency_prefix" class="vc-currency">{{ item.currency_prefix }}</text>
                <text class="vc-number">{{ item.display_amount || item.amount }}</text>
              </view>
              <text class="vc-amount-label">{{ item.amount_label || '代金券' }}</text>
            </view>

            <view class="vc-content">
              <HomeButton class="vc-title-btn" @click="openDetail(item)">
                <text class="vc-title">{{ item.title }}</text>
              </HomeButton>
              <view class="vc-condition-row">
                <text class="vc-condition">{{ item.condition_label || '使用条件待确认' }}</text>
                <HomeButton
                  v-if="item.action"
                  class="vc-use"
                  :class="{ 'is-disabled': item.action.can_use === false }"
                  @click="runUse(item)"
                >
                  {{ item.action.label || '去使用' }}
                </HomeButton>
                <text v-else-if="item.status === 'used'" class="vc-status-tag">已使用</text>
                <text v-else-if="item.status === 'expired'" class="vc-status-tag">已失效</text>
              </view>
              <text class="vc-expiry">{{ item.expiry_label || item.expires_at || '' }}</text>
            </view>
          </view>
        </view>

        <AppListState v-if="loadingMore" kind="more" title="加载中…" />
        <AppListState v-else-if="!truncated && vouchers.length" kind="end" title="没有更多了" />

        <view v-if="footerNote" class="vc-notice">
          <image
            class="vc-notice-icon"
            :src="assetUrl('static/vouchers/info.svg')"
            mode="aspectFit"
          />
          <text class="vc-notice-text">{{ footerNote }}</text>
        </view>

        <view v-if="previewNote" class="vc-preview-note">{{ previewNote }}</view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const DEFAULT_TABS = [
  { id: 'available', label: '可用', count: 0 },
  { id: 'used', label: '已使用', count: 0 },
  { id: 'expired', label: '已失效', count: 0 },
]

const tabs = ref(DEFAULT_TABS.map((tab) => ({ ...tab })))
const activeTab = ref('available')
const vouchers = ref([])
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

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = ''

  try {
    // Formal C-06: draft lifecycle intents only. No issued/redeemable coupon inventory.
    if (activeTab.value !== 'available') {
      if (seq !== requestSeq) return
      vouchers.value = []
      tabs.value = DEFAULT_TABS.map((tab) => ({ ...tab }))
      truncated.value = false
      footerNote.value = '已使用/已失效券实例模型尚未确认，暂不可查询。'
      previewNote.value = ''
      return
    }
    const data = await consumerApi.vouchers.intents({
      page: nextPage,
      page_size: pageSize,
      sort: 'newest',
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('代金券响应格式无法识别。')
    }
    const draftTotal = Number(data.total) || 0
    tabs.value = [
      { id: 'available', label: '可用', count: draftTotal, label_with_count: `规划意向(${draftTotal})` },
      { id: 'used', label: '已使用', count: 0, label_with_count: '已使用(—)' },
      { id: 'expired', label: '已失效', count: 0, label_with_count: '已失效(—)' },
    ]
    const mapped = data.items.map((row) => ({
      public_id: String(row.id),
      status: 'planning',
      currency_prefix: '',
      display_amount: String(row.planned_units ?? ''),
      amount: String(row.planned_units ?? ''),
      amount_label: '规划单位（未发放）',
      title: row.event_kind === 'dispatch' ? '发放规划意向' : `意向：${row.event_kind || 'draft'}`,
      condition_label: 'draft ≠ 已发放/可核销/可用余额',
      expiry_label: row.created_at ? `记录于 ${row.created_at}` : '',
      action: null,
    }))
    vouchers.value = append ? vouchers.value.concat(mapped) : mapped
    page.value = Number(data.page) || nextPage
    truncated.value = draftTotal > vouchers.value.length
    footerNote.value = '当前仅展示 draft 规划意向；balance_units 与 planned_units 均不代表可兑付券。'
    previewNote.value = ''
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      vouchers.value = []
      error.value = err?.status === 404 || err?.status === 503
        ? '代金券正式实例尚未开放。'
        : (err?.message || '暂时无法读取代金券。')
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

function openDetail(item) {
  const id = item?.public_id
  if (!id) return
  uni.navigateTo({
    url: `/pages/coupon/index?id=${encodeURIComponent(id)}`,
    fail: () => toast('代金券详情尚未接通'),
  })
}

function runUse(item) {
  const action = item?.action
  if (!action) return

  const target = action.path
    || (item.public_id ? `/pages/coupon/index?id=${encodeURIComponent(item.public_id)}` : '')

  // 正式核销仅当服务端 can_use=true；预览不伪造成功，改为进入详情
  if (action.can_use !== true) {
    toast(action.blocked_reason || '暂不可使用')
  }

  if (!target) {
    if (action.can_use === true) toast(action.blocked_reason || '使用入口尚未开放')
    return
  }

  setTimeout(() => {
    uni.navigateTo({
      url: target,
      fail: () => {
        if (action.can_use === true) toast('跳转失败')
      },
    })
  }, action.can_use === true ? 0 : 350)
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/contribution/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./my-vouchers-page.css"></style>
