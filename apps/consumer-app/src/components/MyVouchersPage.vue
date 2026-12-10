<template>
  <view class="vc-page">
    <view class="vc-hero">
      <view class="vc-wave" aria-hidden="true" />
      <view class="vc-wave second" aria-hidden="true" />
      <view class="vc-nav">
        <HomeButton class="vc-nav-btn" aria-label="返回" @click="back">
          <image class="vc-nav-icon" :src="assetUrl('static/vouchers/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="vc-nav-title">我的代金券</text>
        <view class="vc-nav-spacer" />
      </view>
      <image
        class="vc-ticket-art"
        :src="assetUrl('static/vouchers/hero-ticket.svg')"
        mode="aspectFit"
      />
    </view>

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

    <scroll-view
      scroll-y
      class="vc-scroll"
      :show-scrollbar="false"
      @scrolltolower="loadMore"
    >
      <view class="vc-scroll-inner">
        <view v-if="loading && !vouchers.length" class="vc-state">正在读取代金券…</view>
        <view v-else-if="error" class="vc-state">
          <text>{{ error }}</text>
          <HomeButton class="vc-retry" @click="reload">重试</HomeButton>
        </view>
        <view v-else-if="!vouchers.length" class="vc-state">当前分类暂无代金券</view>
        <view v-else class="vc-list">
          <view
            v-for="item in vouchers"
            :key="item.public_id"
            class="vc-card"
            :class="{ 'is-muted': item.status !== 'available' }"
          >
            <view class="vc-amount">
              <view class="vc-amount-value">
                <text class="vc-currency">¥</text>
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

        <view v-if="loadingMore" class="vc-foot">加载中…</view>
        <view v-else-if="!truncated && vouchers.length" class="vc-foot">没有更多了</view>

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
    </scroll-view>
  </view>
</template>

<script setup>
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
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
    const data = await consumerApi.vouchers.list({
      status: activeTab.value,
      page: nextPage,
      page_size: pageSize,
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('代金券响应格式无法识别。')
    }
    if (Array.isArray(data.tabs) && data.tabs.length) {
      tabs.value = data.tabs
    }
    vouchers.value = append ? vouchers.value.concat(data.items) : data.items
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > vouchers.value.length
    footerNote.value = data.footer_note || ''
    previewNote.value = data.preview ? (data.note || '') : ''
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      vouchers.value = []
      error.value = err?.status === 404
        ? '代金券接口尚未开放。'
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
