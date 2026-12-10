<template>
  <view class="vd-page">
    <scroll-view scroll-y class="vd-scroll" :show-scrollbar="false">
      <view class="vd-body">
        <view class="vd-top">
          <view class="vd-nav">
            <HomeButton class="vd-nav-btn" aria-label="返回" @click="back">
              <image class="vd-nav-icon" :src="assetUrl('static/voucher-detail/back.svg')" mode="aspectFit" />
            </HomeButton>
            <text class="vd-nav-title">代金券详情</text>
            <view class="vd-nav-spacer" />
          </view>

          <view class="vd-hero">
            <view v-if="loading" class="vd-coupon is-loading">正在读取代金券…</view>
            <view v-else-if="error" class="vd-coupon is-loading">
              <text>{{ error }}</text>
              <HomeButton class="vd-retry" @click="loadDetail">重试</HomeButton>
            </view>
            <view v-else class="vd-coupon" :class="{ 'is-muted': isMuted }">
              <view class="vd-amount">
                <view class="vd-amount-value">
                  <text class="vd-currency">¥</text>
                  <text class="vd-number">{{ displayAmount }}</text>
                </view>
                <text class="vd-amount-label">{{ amountLabel }}</text>
              </view>
              <view class="vd-info">
                <text class="vd-title">{{ title }}</text>
                <text class="vd-condition">{{ conditionLabel }}</text>
              </view>
            </view>
          </view>
        </view>

        <view v-if="!loading && !error" class="vd-rules">
          <view v-if="scope" class="vd-rule">
            <image class="vd-rule-icon" :src="ruleIcon(scope.icon || 'scope')" mode="aspectFit" />
            <view class="vd-rule-main">
              <text class="vd-rule-title">{{ scope.title || '使用范围' }}</text>
              <text class="vd-rule-text">{{ scope.text || '' }}</text>
            </view>
          </view>

          <view v-if="validity" class="vd-rule">
            <image class="vd-rule-icon" :src="ruleIcon(validity.icon || 'calendar')" mode="aspectFit" />
            <view class="vd-rule-main">
              <text class="vd-rule-title">{{ validity.title || '有效期' }}</text>
              <text class="vd-rule-text">{{ validity.text || '' }}</text>
            </view>
          </view>

          <view v-if="restrictions" class="vd-rule is-last">
            <image class="vd-rule-icon" :src="ruleIcon(restrictions.icon || 'shield')" mode="aspectFit" />
            <view class="vd-rule-main">
              <text class="vd-rule-title">{{ restrictions.title || '使用限制' }}</text>
              <view v-if="restrictionBullets.length" class="vd-rule-list">
                <text
                  v-for="(line, index) in restrictionBullets"
                  :key="`r-${index}`"
                  class="vd-rule-text"
                >
                  • {{ line }}
                </text>
              </view>
              <text v-else-if="restrictions.text" class="vd-rule-text">{{ restrictions.text }}</text>
            </view>
          </view>
        </view>

        <view v-if="!loading && !error" class="vd-footer">
          <HomeButton
            class="vd-use"
            :class="{ 'is-disabled': !canUse }"
            @click="runUse"
          >
            {{ actionLabel }}
          </HomeButton>

          <view v-if="footerNote" class="vd-notice">
            <image
              class="vd-notice-icon"
              :src="assetUrl('static/voucher-detail/info.svg')"
              mode="aspectFit"
            />
            <text class="vd-notice-text">{{ footerNote }}</text>
          </view>

          <view v-if="previewNote" class="vd-preview-note">{{ previewNote }}</view>
        </view>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const voucherId = ref('')
const loading = ref(false)
const error = ref('')
const record = ref(null)

const displayAmount = computed(() => record.value?.display_amount || record.value?.amount || '—')
const amountLabel = computed(() => record.value?.amount_label || '代金券')
const title = computed(() => record.value?.title || '代金券')
const conditionLabel = computed(() => record.value?.condition_label || '使用条件待确认')
const scope = computed(() => record.value?.scope || null)
const validity = computed(() => record.value?.validity || null)
const restrictions = computed(() => record.value?.restrictions || null)
const restrictionBullets = computed(() => (
  Array.isArray(restrictions.value?.bullets) ? restrictions.value.bullets : []
))
const footerNote = computed(() => record.value?.footer_note || '')
const previewNote = computed(() => {
  if (!record.value?.preview) return ''
  return record.value.note || ''
})
const action = computed(() => record.value?.action || null)
const actionLabel = computed(() => action.value?.label || '立即使用')
const canUse = computed(() => action.value?.can_use === true)
const isMuted = computed(() => {
  const status = record.value?.status
  return status === 'used' || status === 'expired'
})

onLoad((query) => {
  voucherId.value = query?.id == null ? '' : String(query.id)
})

onShow(() => {
  loadDetail()
})

async function loadDetail() {
  if (!voucherId.value) {
    error.value = '缺少代金券标识。'
    record.value = null
    return
  }
  loading.value = true
  error.value = ''
  try {
    const data = await consumerApi.vouchers.detail(voucherId.value)
    if (!data || typeof data !== 'object') {
      throw new Error('代金券详情响应格式无法识别。')
    }
    record.value = data
  } catch (err) {
    record.value = null
    error.value = err?.status === 404
      ? '未找到该代金券。'
      : (err?.message || '暂时无法读取代金券详情。')
  } finally {
    loading.value = false
  }
}

function ruleIcon(name) {
  const key = String(name || 'info').replace(/[^a-z0-9_-]/gi, '') || 'info'
  const allowed = new Set(['scope', 'calendar', 'shield', 'info', 'back'])
  const safe = allowed.has(key) ? key : 'info'
  return assetUrl(`static/voucher-detail/${safe}.svg`)
}

function runUse() {
  const current = action.value
  if (!current) {
    toast('暂不可使用')
    return
  }

  if (current.can_use !== true) {
    toast(current.blocked_reason || '暂不可使用')
    return
  }

  const target = current.path
  if (!target) {
    toast(current.blocked_reason || '使用入口尚未开放')
    return
  }

  uni.navigateTo({
    url: target,
    fail: () => {
      uni.switchTab({
        url: target,
        fail: () => toast('跳转失败'),
      })
    },
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/coupons/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./voucher-detail-page.css"></style>
