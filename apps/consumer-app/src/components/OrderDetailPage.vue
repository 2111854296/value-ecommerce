<template>
  <view class="od-page">
    <view class="od-nav">
      <HomeButton class="od-nav-btn" aria-label="返回" @click="back">
        <image class="od-nav-icon" :src="assetUrl('static/order-detail/back.svg')" mode="aspectFit" />
      </HomeButton>
      <text class="od-nav-title">订单详情</text>
      <view class="od-nav-spacer" />
    </view>

    <scroll-view scroll-y class="od-scroll" :show-scrollbar="false">
      <view class="od-scroll-inner">
        <view v-if="loading" class="od-state">正在读取订单详情…</view>
        <view v-else-if="error" class="od-state">
          <text>{{ error }}</text>
          <HomeButton class="od-retry" @click="loadDetail">重试</HomeButton>
        </view>
        <template v-else-if="record">
          <view class="od-status">
            <image
              class="od-status-truck"
              :src="assetUrl('static/order-detail/truck.svg')"
              mode="aspectFit"
            />
            <view class="od-status-copy">
              <text class="od-status-title">{{ record.status_label || record.status }}</text>
              <text v-if="record.status_hint" class="od-status-hint">{{ record.status_hint }}</text>
            </view>
          </view>

          <view class="od-card od-card-lift">
            <HomeButton
              class="od-logistics"
              :class="{ 'is-disabled': !logisticsAvailable }"
              :disabled="!logisticsAvailable || busy"
              aria-label="查看物流"
              @click="openLogistics"
            >
              <view class="od-logistics-left">
                <image
                  class="od-logistics-icon"
                  :src="assetUrl('static/order-detail/logistics.svg')"
                  mode="aspectFit"
                />
                <text class="od-logistics-title">{{ logisticsTitle }}</text>
              </view>
              <view class="od-logistics-right">
                <text class="od-logistics-summary">{{ logisticsSummary }}</text>
                <image
                  class="od-chevron"
                  :src="assetUrl('static/order-detail/chevron.svg')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>

            <view class="od-address">
              <image
                class="od-address-icon"
                :src="assetUrl('static/order-detail/location.svg')"
                mode="aspectFit"
              />
              <view class="od-address-copy">
                <text class="od-address-head">{{ addressHead }}</text>
                <text class="od-address-line">{{ addressLine }}</text>
              </view>
              <image
                class="od-chevron od-address-chevron"
                :src="assetUrl('static/order-detail/chevron.svg')"
                mode="aspectFit"
              />
            </view>
          </view>

          <view class="od-card">
            <view class="od-shop">
              <image class="od-shop-icon" :src="shopIconUrl" mode="aspectFit" />
              <text class="od-shop-name">{{ storeName }}</text>
            </view>

            <view
              v-for="(item, index) in items"
              :key="`${record.public_id}-item-${index}`"
              class="od-goods"
            >
              <image
                class="od-goods-image"
                :src="resolveCover(item.cover_url)"
                mode="aspectFill"
              />
              <view class="od-goods-info">
                <text class="od-goods-title">{{ item.name || item.sku_name_snapshot }}</text>
                <text class="od-goods-spec">{{ item.spec_label || '规格待确认' }}</text>
                <view class="od-goods-bottom">
                  <text class="od-goods-price">{{ item.display_price || formatPrice(item.unit_price) }}</text>
                  <text class="od-goods-qty">×{{ item.quantity || 1 }}</text>
                </view>
              </view>
            </view>

            <view class="od-meta">
              <view class="od-meta-row">
                <text class="od-meta-label">订单编号</text>
                <view class="od-meta-order-no">
                  <text class="od-meta-value od-meta-no">{{ orderNo }}</text>
                  <HomeButton class="od-copy" @click="copyOrderNo">复制</HomeButton>
                </view>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">下单时间</text>
                <text class="od-meta-value">{{ record.created_at || '—' }}</text>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">支付方式</text>
                <text class="od-meta-value">{{ record.payment_method || '—' }}</text>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">订单金额</text>
                <text class="od-meta-amount">{{ record.display_total || formatPrice(record.total_amount) }}</text>
              </view>
            </view>
          </view>

          <view v-if="previewNote" class="od-note">{{ previewNote }}</view>
        </template>
      </view>
    </scroll-view>

    <view v-if="record && footerActions.length" class="od-footer">
      <HomeButton
        v-for="action in footerActions"
        :key="action.id"
        class="od-action"
        :class="actionClass(action)"
        :disabled="busy"
        @click="runAction(action)"
      >
        {{ action.label }}
      </HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const orderId = ref('')
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const record = ref(null)
const previewNote = ref('')

const items = computed(() => (Array.isArray(record.value?.items) ? record.value.items : []))
const footerActions = computed(() => (Array.isArray(record.value?.actions) ? record.value.actions : []))
const storeName = computed(() => record.value?.store_name || record.value?.merchant_name || '店铺')
const orderNo = computed(() => record.value?.order_no || record.value?.public_id || '')
const shopIconUrl = computed(() => assetUrl('static/order-detail/shop.svg'))

const logisticsAvailable = computed(() => Boolean(record.value?.logistics?.available))
const logisticsTitle = computed(() => record.value?.logistics?.title || '物流信息')
const logisticsSummary = computed(() => {
  const logistics = record.value?.logistics
  if (!logistics) return '暂无物流'
  if (logistics.summary) return logistics.summary
  return logistics.available ? '查看物流' : '暂无物流'
})

const addressHead = computed(() => {
  const address = record.value?.address
  if (!address) return '收货地址待确认'
  const name = address.recipient_name || '收货人'
  const phone = address.recipient_phone_masked
    || maskPhone(address.recipient_phone)
    || ''
  return phone ? `收货人：${name}  ${phone}` : `收货人：${name}`
})

const addressLine = computed(() => {
  const address = record.value?.address
  if (!address) return '暂无收货地址'
  if (address.full_address) return address.full_address
  return [
    address.province_name,
    address.city_name,
    address.district_name,
    address.street_address,
  ].filter(Boolean).join('') || '暂无收货地址'
})

onLoad((query) => {
  orderId.value = query?.id == null ? '' : String(query.id)
})

onShow(() => {
  loadDetail()
})

function actionClass(action) {
  if (action?.style === 'primary') return 'is-primary'
  if (action?.style === 'remind') return 'is-remind'
  return 'is-secondary'
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function formatPrice(value) {
  if (value == null || value === '') return '¥ —'
  const num = Number(value)
  if (Number.isFinite(num)) return `¥${num.toFixed(2)}`
  const text = String(value)
  return text.startsWith('¥') ? text : `¥${text}`
}

function maskPhone(phone) {
  const digits = String(phone || '').replace(/\D/g, '')
  if (digits.length < 7) return String(phone || '')
  return `${digits.slice(0, 3)}****${digits.slice(-4)}`
}

async function loadDetail() {
  if (!orderId.value) {
    record.value = null
    error.value = '订单编号无效。'
    return
  }
  loading.value = true
  error.value = ''
  try {
    const data = await consumerApi.orders.detail(orderId.value)
    if (!data?.record) {
      throw new Error('订单详情响应格式无法识别。')
    }
    record.value = data.record
    previewNote.value = data.preview ? (data.note || '') : ''
  } catch (err) {
    record.value = null
    error.value = err?.status === 404
      ? '订单不存在或无权查看。'
      : (err?.message || '暂时无法读取订单详情。')
  } finally {
    loading.value = false
  }
}

function openLogistics() {
  if (!logisticsAvailable.value || !record.value?.public_id) return
  uni.navigateTo({
    url: `/pages/logistics/index?order_id=${encodeURIComponent(record.value.public_id)}`,
    fail: () => toast('物流详情页尚未接通'),
  })
}

function copyOrderNo() {
  const text = orderNo.value
  if (!text) {
    toast('暂无订单编号')
    return
  }
  uni.setClipboardData({
    data: String(text),
    success: () => toast('订单编号已复制'),
    fail: () => toast('复制失败'),
  })
}

async function runAction(action) {
  if (!record.value?.public_id || !action?.id || busy.value) return

  if (action.id === 'confirm_receipt') {
    const confirmed = await confirmDialog(
      '确认收货',
      '确认已收到商品？确认后不可撤销。',
    )
    if (!confirmed) return
  }

  busy.value = true
  try {
    const result = await consumerApi.orders.action(record.value.public_id, action.id)
    if (result?.navigate) {
      uni.navigateTo({
        url: result.navigate,
        fail: () => toast(result.message || '跳转失败'),
      })
      return
    }
    if (result?.confirmed === true) {
      toast(result.message || '操作成功')
      await loadDetail()
      return
    }
    toast(result?.message || '操作未完成')
  } catch (err) {
    toast(err?.message || '操作失败')
  } finally {
    busy.value = false
  }
}

function confirmDialog(title, content) {
  return new Promise((resolve) => {
    uni.showModal({
      title,
      content,
      confirmText: '确认收货',
      cancelText: '取消',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/orders/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./order-detail-page.css"></style>
