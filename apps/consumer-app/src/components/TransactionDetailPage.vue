<template>
  <AppPageLayout
    class="txd-page"
    :show-tab-bar="false"
    :footer-visible="!bootLoading"
  >
    <template #nav>
      <AppNavBar
        title="交易详情"
        :back-icon="icon('back')"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="txd-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载交易详情…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回列表'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />
      <template v-else-if="item">
        <view class="txd-card txd-status">
          <view class="txd-status-icon-wrap" :class="`is-${item.status_tone}`">
            <image class="txd-status-icon" :src="icon('wallet')" mode="aspectFit" aria-hidden="true" />
          </view>
          <view class="txd-status-copy">
            <text class="txd-amount">{{ item.amount_display }}</text>
            <text class="txd-status-label">{{ item.status_label }}</text>
            <text v-if="item.success_banner" class="txd-success-banner">{{ item.success_banner }}</text>
            <text v-else class="txd-pending-banner">状态未确认成功时不展示支付成功</text>
          </view>
        </view>

        <view class="txd-card">
          <text class="txd-heading">交易信息</text>
          <view class="txd-row">
            <text class="txd-key">交易单号</text>
            <view class="txd-trade-wrap">
              <text class="txd-val">{{ item.trade_no }}</text>
              <HomeButton
                v-if="item.copyable_trade_no"
                class="txd-copy"
                aria-label="复制交易单号"
                @click="copyTradeNo"
              >
                <image class="txd-copy-icon" :src="icon('copy')" mode="aspectFit" />
              </HomeButton>
            </view>
          </view>
          <view class="txd-row"><text class="txd-key">类型</text><text class="txd-val">{{ item.type_label }} · {{ item.title }}</text></view>
          <view class="txd-row">
            <text class="txd-key">渠道</text>
            <view class="txd-channel-wrap">
              <text v-if="item.channel_badge" class="txd-channel-badge">{{ item.channel_badge }}</text>
              <text class="txd-val">{{ item.channel }}</text>
            </view>
          </view>
          <view class="txd-row"><text class="txd-key">创建时间</text><text class="txd-val">{{ item.created_at_label }}</text></view>
          <view class="txd-row"><text class="txd-key">确认时间</text><text class="txd-val">{{ item.paid_at_label || '—' }}</text></view>
          <view v-if="item.related_value" class="txd-row">
            <text class="txd-key">{{ item.related_label }}</text>
            <text class="txd-val">{{ item.related_value }}</text>
          </view>
        </view>

        <view class="txd-card">
          <text class="txd-heading">进度</text>
          <view v-for="(node, index) in item.timeline || []" :key="node.id || index" class="txd-node" :class="{ 'is-done': node.done }">
            <view class="txd-dot" />
            <text class="txd-node-title">{{ node.title }}</text>
            <text v-if="node.description" class="txd-node-desc">{{ node.description }}</text>
            <text v-if="node.time" class="txd-node-time">{{ node.time }}</text>
          </view>
        </view>

        <text v-if="previewNote" class="txd-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="txd-footer">
        <HomeButton class="txd-footer-btn" @click="goBack">返回交易记录</HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const txnId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '交易详情加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})

function icon(name) {
  return assetUrl(`static/transaction-detail/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.transactions.detail(txnId.value, {
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    payload.value = data
    if (typeof window !== 'undefined') {
      window.__transactionDetailDebug = {
        id: txnId.value,
        queryOk: data?.query_ok,
        successConfirmed: data?.item?.success_confirmed === true,
        status: data?.item?.status,
        channelKind: data?.item?.channel_kind || 'default',
        repayEnabled: data?.item?.repay_enabled === true,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      preview: true,
      error: {
        title: '交易详情加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function copyTradeNo() {
  const no = item.value?.trade_no
  if (!no) return
  uni.setClipboardData({
    data: String(no),
    success: () => toast('已复制交易单号'),
    fail: () => toast('复制失败'),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/transaction-records/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  txnId.value = String(query?.id || '').trim()
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  if (query?.demo === 'pending') txnId.value = 'txn-002'
  if (query?.demo === 'scan' || query?.channel === 'scan') txnId.value = 'txn-scan-001'
  if (!txnId.value) txnId.value = 'txn-001'
  reload()
})
</script>

<style scoped src="./transaction-detail-page.css"></style>
