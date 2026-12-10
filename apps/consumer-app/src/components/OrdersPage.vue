<template>
  <view class="orders-page">
    <view class="orders-nav">
      <HomeButton class="orders-nav-btn" aria-label="返回" @click="back">
        <image class="orders-nav-icon" :src="assetUrl('static/orders/back.svg')" mode="aspectFit" />
      </HomeButton>
      <text class="orders-nav-title">我的订单</text>
      <HomeButton class="orders-nav-btn" aria-label="搜索订单" @click="toggleSearch">
        <image class="orders-nav-icon" :src="assetUrl('static/orders/search.svg')" mode="aspectFit" />
      </HomeButton>
    </view>

    <view class="orders-tabs">
      <HomeButton
        v-for="tab in tabs"
        :key="tab.id"
        class="orders-tab"
        :class="{ active: activeTab === tab.id }"
        @click="switchTab(tab.id)"
      >
        {{ tab.label }}
      </HomeButton>
    </view>

    <view v-if="searchOpen" class="orders-search">
      <input
        v-model="keyword"
        class="orders-search-input"
        type="text"
        confirm-type="search"
        placeholder="搜索店铺、商品或订单号"
        @confirm="submitSearch"
      />
      <HomeButton class="orders-search-go" @click="submitSearch">搜索</HomeButton>
    </view>

    <scroll-view
      scroll-y
      class="orders-scroll"
      :show-scrollbar="false"
      @scrolltolower="loadMore"
    >
      <view class="orders-list">
        <view v-if="loading && !orders.length" class="orders-state">正在读取订单…</view>
        <view v-else-if="error" class="orders-state">
          <text>{{ error }}</text>
          <HomeButton class="orders-retry" @click="reload">重试</HomeButton>
        </view>
        <view v-else-if="!orders.length" class="orders-state">当前分类暂无订单</view>
        <template v-else>
          <view v-for="order in orders" :key="order.public_id" class="order-card">
            <HomeButton class="order-card-main" @click="openDetail(order)">
              <view class="shop-row">
                <image
                  class="shop-icon"
                  :src="shopIconUrl(order)"
                  mode="aspectFit"
                />
                <text class="shop-name">{{ order.store_name || order.merchant_name || '店铺' }}</text>
                <text class="order-status">{{ order.status_label || order.status }}</text>
              </view>

              <view
                v-for="(item, index) in orderItems(order)"
                :key="order.public_id + '-' + index"
                class="product-row"
              >
                <image
                  class="product-img"
                  :src="resolveCover(item.cover_url)"
                  mode="aspectFill"
                />
                <view class="product-info">
                  <text class="product-title">{{ item.name || item.sku_name_snapshot }}</text>
                  <view class="product-meta">
                    <text class="product-sku">{{ item.spec_label || '规格待确认' }}</text>
                    <text class="product-qty">×{{ item.quantity || 1 }}</text>
                  </view>
                  <text class="product-price">{{ item.display_price || formatPrice(item.unit_price) }}</text>
                </view>
              </view>
            </HomeButton>

            <view v-if="orderActions(order).length" class="order-actions">
              <HomeButton
                v-for="action in orderActions(order)"
                :key="action.id"
                class="order-btn"
                :class="actionClass(action)"
                :disabled="busyId === order.public_id"
                @click.stop="runAction(order, action)"
              >
                {{ action.label }}
              </HomeButton>
            </view>
          </view>

          <view v-if="loadingMore" class="orders-foot">加载中…</view>
          <view v-else-if="!truncated && orders.length" class="orders-foot">没有更多了</view>
        </template>

        <view v-if="previewNote" class="orders-note">{{ previewNote }}</view>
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
import { openTabPage } from '../utils/tab.js'

const DEFAULT_TABS = [
  { id: 'all', label: '全部' },
  { id: 'pending_payment', label: '待付款' },
  { id: 'pending_shipment', label: '待发货' },
  { id: 'pending_receipt', label: '待收货' },
  { id: 'pending_review', label: '待评价' },
]

const tabs = ref(DEFAULT_TABS.map((tab) => ({ ...tab })))
const activeTab = ref('all')
const orders = ref([])
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')
const page = ref(1)
const truncated = ref(false)
const previewNote = ref('')
const searchOpen = ref(false)
const keyword = ref('')
const busyId = ref('')

const pageSize = 20

onShow(() => {
  reload()
})

function orderItems(order) {
  return Array.isArray(order?.items) && order.items.length
    ? order.items
    : [{
        name: `${order?.item_count || 0} 件商品`,
        spec_label: '明细待接口提供',
        cover_url: '',
        quantity: order?.item_count || 0,
        display_price: order?.display_total || formatPrice(order?.total_amount),
      }]
}

function orderActions(order) {
  return Array.isArray(order?.actions) ? order.actions : []
}

function actionClass(action) {
  if (action?.style === 'primary') return 'primary'
  if (action?.style === 'remind') return 'remind'
  return 'outline'
}

function shopIconUrl(order) {
  const name = order?.shop_icon === 'shop-purple' ? 'shop-purple' : 'shop-red'
  return assetUrl(`static/orders/${name}.svg`)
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

async function fetchPage(nextPage, { append = false } = {}) {
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = ''
  try {
    const data = await consumerApi.orders.list({
      status: activeTab.value,
      keyword: keyword.value.trim(),
      page: nextPage,
      page_size: pageSize,
      reset: nextPage === 1 ? 1 : undefined,
    })
    if (!data || !Array.isArray(data.items)) {
      throw new Error('订单列表响应格式无法识别。')
    }
    if (Array.isArray(data.tabs) && data.tabs.length) {
      tabs.value = data.tabs
    }
    orders.value = append ? orders.value.concat(data.items) : data.items
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > orders.value.length
    previewNote.value = data.preview ? (data.note || '') : ''
  } catch (err) {
    if (!append) {
      orders.value = []
      error.value = err?.status === 404
        ? '订单接口尚未开放。'
        : (err?.message || '暂时无法读取订单。')
    } else {
      toast(err?.message || '加载更多失败')
    }
  } finally {
    loading.value = false
    loadingMore.value = false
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

function toggleSearch() {
  searchOpen.value = !searchOpen.value
  if (!searchOpen.value && keyword.value) {
    keyword.value = ''
    reload()
  }
}

function submitSearch() {
  reload()
}

function loadMore() {
  if (loading.value || loadingMore.value || !truncated.value) return
  fetchPage(page.value + 1, { append: true })
}

function openDetail(order) {
  const id = order?.public_id
  if (!id) return
  uni.navigateTo({
    url: `/pages/order/index?id=${encodeURIComponent(id)}`,
    fail: () => toast('订单详情尚未接通'),
  })
}

async function runAction(order, action) {
  if (!order?.public_id || !action?.id || busyId.value) return
  busyId.value = order.public_id
  try {
    const result = await consumerApi.orders.action(order.public_id, action.id)
    if (result?.navigate) {
      uni.navigateTo({
        url: result.navigate,
        fail: () => toast(result.message || '跳转失败'),
      })
      return
    }
    // 确认收货等：仅服务端 confirmed 才刷新为成功态；预览不伪造成功
    if (result?.confirmed === true) {
      toast(result.message || '操作成功')
      await reload()
      return
    }
    toast(result?.message || '操作未完成')
  } catch (err) {
    toast(err?.message || '操作失败')
  } finally {
    busyId.value = ''
  }
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/mine/index') })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./orders-page.css"></style>
