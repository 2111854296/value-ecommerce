<template>
  <view class="result-page">
    <view class="result-nav">
      <HomeButton class="result-back-hit" aria-label="返回" @click="back">
        <image class="result-back" :src="assetUrl('static/result/back.svg')" mode="aspectFit" />
      </HomeButton>
    </view>

    <scroll-view scroll-y class="result-scroll" :show-scrollbar="false">
      <view class="result-body">
        <view v-if="loading" class="result-state">正在核验支付结果…</view>
        <view v-else-if="error" class="result-state">
          <text>{{ error }}</text>
          <HomeButton class="result-retry" @click="loadResult">重试</HomeButton>
        </view>
        <template v-else-if="record">
          <image
            v-if="showSuccessIcon"
            class="result-icon"
            :src="assetUrl('static/result/success.svg')"
            mode="aspectFit"
          />
          <view v-else class="result-icon-fallback" aria-hidden="true">!</view>

          <text class="result-title">{{ record.title || statusTitle }}</text>

          <view v-if="amountDigits" class="result-amount-row">
            <text class="result-currency">¥</text>
            <text class="result-amount">{{ amountDigits }}</text>
          </view>

          <text v-if="orderNoLabel" class="result-order">{{ orderNoLabel }}</text>
          <text v-if="record.message" class="result-message">{{ record.message }}</text>
          <text v-if="previewNote" class="result-note">{{ previewNote }}</text>

          <view class="result-actions">
            <HomeButton class="result-button result-view" @click="viewOrder">查看订单</HomeButton>
            <HomeButton class="result-button result-home" @click="goHome">返回首页</HomeButton>
          </view>
        </template>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const orderId = ref('')
const statusHint = ref('')
const loading = ref(false)
const error = ref('')
const record = ref(null)

const showSuccessIcon = computed(() => {
  const data = record.value
  if (!data) return false
  // 仅服务端双重确认：confirmed + succeeded / show_success_icon
  return data.confirmed === true && (data.show_success_icon === true || data.status === 'succeeded')
})

const amountDigits = computed(() => {
  const raw = String(record.value?.display_amount || '')
  return raw.replace(/[¥￥\s]/g, '') || ''
})

const orderNoLabel = computed(() => {
  const no = record.value?.order_no
  if (!no) return ''
  return `订单编号：${no}`
})

const statusTitle = computed(() => {
  const status = record.value?.status
  if (status === 'succeeded') return '支付成功'
  if (status === 'failed') return '支付失败'
  if (status === 'cancelled') return '支付已取消'
  if (status === 'timeout') return '支付已超时'
  return '支付结果待确认'
})

const previewNote = computed(() => {
  if (!record.value?.preview) return ''
  return record.value.note || ''
})

onLoad((query) => {
  applyQuery(query)
})

onShow(() => {
  loadResult()
})

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('hashchange', onRouteChange)
    window.addEventListener('popstate', onRouteChange)
  }
})

onBeforeUnmount(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('hashchange', onRouteChange)
    window.removeEventListener('popstate', onRouteChange)
  }
})

function onRouteChange() {
  loadResult()
}

function applyQuery(query = {}) {
  if (Object.prototype.hasOwnProperty.call(query, 'order_id') || query?.order_id != null) {
    orderId.value = String(query.order_id ?? '').trim()
  }
  if (Object.prototype.hasOwnProperty.call(query, 'status') || query?.status != null) {
    statusHint.value = String(query.status ?? '').trim()
  }
}

function readRouteQuery() {
  try {
    if (typeof location !== 'undefined' && location.hash.includes('?')) {
      const q = new URLSearchParams(location.hash.split('?')[1] || '')
      return {
        order_id: q.get('order_id') || '',
        status: q.get('status') || '',
      }
    }
  } catch {
    /* ignore */
  }
  try {
    const pages = typeof getCurrentPages === 'function' ? getCurrentPages() : []
    const current = pages[pages.length - 1]
    return current?.options || {}
  } catch {
    return {}
  }
}

async function loadResult() {
  applyQuery(readRouteQuery())
  loading.value = true
  error.value = ''
  try {
    const params = {}
    if (orderId.value) params.order_id = orderId.value
    if (statusHint.value) params.status = statusHint.value
    const data = await consumerApi.payments.result(params)
    if (!data || typeof data.status !== 'string') {
      throw new Error('支付结果响应格式无法识别。')
    }
    // 前端不得把 query status=succeeded 自行当成成功：以服务端 confirmed 为准
    record.value = data
    if (data.order_id) orderId.value = data.order_id
  } catch (err) {
    record.value = null
    error.value = err?.status === 404
      ? '支付结果接口尚未开放。'
      : (err?.message || '暂时无法核验支付结果。')
  } finally {
    loading.value = false
  }
}

function viewOrder() {
  const path = record.value?.view_order_path || '/pages/orders/index'
  const publicId = record.value?.public_id
  if (publicId) {
    uni.navigateTo({
      url: `/pages/order/index?id=${encodeURIComponent(publicId)}`,
      fail: () => uni.navigateTo({ url: path }),
    })
    return
  }
  uni.navigateTo({
    url: path,
    fail: () => toast('订单页尚未接通'),
  })
}

function goHome() {
  uni.reLaunch({ url: '/pages/home/index' })
}

function back() {
  // 避免退回支付页重复支付；优先回首页
  uni.navigateBack({
    fail: () => goHome(),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./result-page.css"></style>
