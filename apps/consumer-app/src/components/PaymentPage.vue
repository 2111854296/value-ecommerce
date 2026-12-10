<template>
  <view class="pay-page">
    <view class="pay-nav">
      <HomeButton class="pay-nav-btn" aria-label="返回" @click="back">
        <image class="pay-nav-icon" :src="assetUrl('static/pay/back.svg')" mode="aspectFit" />
      </HomeButton>
      <text class="pay-nav-title">支付订单</text>
      <view class="pay-nav-spacer" />
    </view>

    <scroll-view scroll-y class="pay-scroll" :show-scrollbar="false">
      <view class="pay-scroll-inner">
        <view v-if="loading" class="pay-state">正在读取支付信息…</view>
        <view v-else-if="error" class="pay-state">
          <text>{{ error }}</text>
          <HomeButton class="pay-retry" @click="loadPreview">重试</HomeButton>
        </view>
        <template v-else-if="intent">
          <view class="pay-amount-card">
            <text class="pay-label">应付金额</text>
            <view class="pay-amount-row">
              <text class="pay-currency">¥</text>
              <text class="pay-amount">{{ amountDigits }}</text>
            </view>
            <text class="pay-countdown">
              <template v-if="timedOut">支付已超时，请返回重新下单</template>
              <template v-else>
                请在
                <text class="pay-countdown-em">{{ countdownLabel }}</text>
                内完成支付
              </template>
            </text>
          </view>

          <view v-if="methods.length" class="pay-methods">
            <HomeButton
              v-for="method in methods"
              :key="method.id"
              class="pay-method-row"
              :aria-label="method.label"
              :disabled="!method.available || timedOut || paying"
              @click="selectMethod(method)"
            >
              <view class="pay-method-icon-wrap">
                <image
                  v-if="method.icon_kind === 'asset' && method.icon"
                  class="pay-method-icon"
                  :src="assetUrl('static/pay/' + method.icon + '.svg')"
                  mode="aspectFit"
                />
                <view
                  v-else
                  class="pay-method-mark"
                  :class="'tone-' + (method.tone || 'neutral')"
                >
                  {{ method.mark || method.label.slice(0, 1) }}
                </view>
              </view>
              <text class="pay-method-title">{{ method.label }}</text>
              <image
                class="pay-radio"
                :src="assetUrl(selectedMethod === method.id ? 'static/pay/selected.svg' : 'static/pay/unselected.svg')"
                mode="aspectFit"
              />
            </HomeButton>
          </view>
          <view v-else class="pay-state is-soft">暂无可用支付方式</view>

          <view v-if="previewNote" class="pay-note">{{ previewNote }}</view>
        </template>
      </view>
    </scroll-view>

    <view v-if="intent && !loading && !error" class="pay-footer">
      <HomeButton
        class="pay-submit"
        :class="{ 'is-disabled': !canAttempt }"
        :disabled="!canAttempt"
        @click="payNow"
      >
        {{ paying ? '处理中…' : '立即支付' }}
      </HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { onLoad, onHide, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const orderId = ref('')
const itemIds = ref([])
const loading = ref(false)
const error = ref('')
const paying = ref(false)
const intent = ref(null)
const selectedMethod = ref('')
const remainingSeconds = ref(0)
const clockSkewMs = ref(0)

let tickTimer = null
let syncTimer = null

const methods = computed(() => (Array.isArray(intent.value?.methods) ? intent.value.methods.filter((m) => m.available) : []))
const timedOut = computed(() => remainingSeconds.value <= 0 || Boolean(intent.value?.timed_out))
const amountDigits = computed(() => {
  const raw = String(intent.value?.display_amount || '')
  const matched = raw.replace(/[¥￥\s]/g, '')
  return matched || '—'
})
const countdownLabel = computed(() => formatCountdown(remainingSeconds.value))
const previewNote = computed(() => {
  if (!intent.value?.preview) return ''
  return intent.value.note || ''
})
const canAttempt = computed(() => {
  if (paying.value || timedOut.value || !intent.value) return false
  if (!selectedMethod.value) return false
  return methods.value.some((m) => m.id === selectedMethod.value)
})

onLoad((query) => {
  orderId.value = query?.order_id == null ? '' : String(query.order_id).trim()
  const raw = query?.item_ids == null ? '' : String(query.item_ids)
  itemIds.value = raw.split(',').map((id) => id.trim()).filter(Boolean)
})

onShow(() => {
  loadPreview()
  startTimers()
})

onHide(() => {
  stopTimers()
})

onBeforeUnmount(() => {
  stopTimers()
})

function formatCountdown(total) {
  const sec = Math.max(0, Math.floor(Number(total) || 0))
  const minutes = Math.floor(sec / 60)
  const seconds = sec % 60
  return `${minutes}分${String(seconds).padStart(2, '0')}秒`
}

function applyIntent(data) {
  intent.value = data
  selectedMethod.value = data.selected_method || (data.methods?.[0]?.id || '')
  if (typeof data.server_now === 'number' && typeof data.expires_at === 'number') {
    const localNowSec = Date.now() / 1000
    clockSkewMs.value = (data.server_now - localNowSec) * 1000
    remainingSeconds.value = Math.max(0, data.expires_at - data.server_now)
  } else {
    remainingSeconds.value = Math.max(0, Number(data.remaining_seconds) || 0)
  }
  orderId.value = data.order_id || orderId.value
}

async function loadPreview() {
  loading.value = true
  error.value = ''
  try {
    const params = {}
    if (orderId.value) params.order_id = orderId.value
    if (itemIds.value.length) params.item_ids = itemIds.value.join(',')
    const data = await consumerApi.payments.preview(params)
    if (!data || data.display_amount == null || !Array.isArray(data.methods)) {
      throw new Error('支付信息响应格式无法识别。')
    }
    applyIntent(data)
  } catch (err) {
    intent.value = null
    error.value = err?.status === 404
      ? '支付接口尚未开放。'
      : (err?.message || '暂时无法读取支付信息。')
  } finally {
    loading.value = false
  }
}

async function selectMethod(method) {
  if (!method?.available || timedOut.value || paying.value) return
  if (selectedMethod.value === method.id) return
  selectedMethod.value = method.id
  try {
    const data = await consumerApi.payments.selectMethod(orderId.value || intent.value?.order_id, method.id)
    applyIntent(data)
  } catch (err) {
    toast(err?.message || '切换支付方式失败')
    await loadPreview()
  }
}

async function payNow() {
  if (!canAttempt.value) return
  paying.value = true
  try {
    const data = await consumerApi.payments.attempt(orderId.value || intent.value?.order_id, {
      method_id: selectedMethod.value,
      action: 'pay',
    })
    if (data?.display_amount != null) applyIntent(data)

    const attempt = data?.attempt
    if (attempt?.confirmed === true && attempt?.status === 'succeeded') {
      // 仅服务端确认成功才跳转结果页
      uni.navigateTo({
        url: `/pages/result/index?order_id=${encodeURIComponent(orderId.value)}&status=succeeded`,
        fail: () => toast('支付结果页尚未接通'),
      })
      return
    }

    const status = attempt?.status || 'blocked'
    if (status === 'timeout') {
      toast(attempt?.message || '支付已超时')
      return
    }
    if (status === 'cancelled') {
      toast(attempt?.message || '已取消支付')
      return
    }
    if (status === 'failed') {
      toast(attempt?.message || '支付失败')
      return
    }
    toast(attempt?.message || intent.value?.pay_blocked_reason || '支付未确认成功')
  } catch (err) {
    toast(err?.message || '支付请求失败')
  } finally {
    paying.value = false
  }
}

function refreshRemaining() {
  const data = intent.value
  if (!data || typeof data.expires_at !== 'number') return
  const serverNowApprox = (Date.now() + clockSkewMs.value) / 1000
  remainingSeconds.value = Math.max(0, Math.floor(data.expires_at - serverNowApprox))
}

function startTimers() {
  stopTimers()
  tickTimer = setInterval(() => {
    refreshRemaining()
  }, 1000)
  syncTimer = setInterval(() => {
    if (!intent.value || loading.value) return
    loadPreview()
  }, 30000)
}

function stopTimers() {
  if (tickTimer) {
    clearInterval(tickTimer)
    tickTimer = null
  }
  if (syncTimer) {
    clearInterval(syncTimer)
    syncTimer = null
  }
}

function back() {
  if (paying.value) return
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/confirm/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./pay-page.css"></style>
