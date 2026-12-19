<template>
  <AppPageLayout
    class="orders-page"
    :show-tab-bar="false"
    v-model:scroll-top="savedScrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="我的订单"
        :back-icon="assetUrl('static/orders/back.svg')"
        fallback-tab="/pages/mine/index"
      >
        <template #right>
          <HomeButton class="orders-nav-search" aria-label="搜索订单" @click="toggleSearch">
            <image class="orders-nav-search-icon" :src="assetUrl('static/orders/search.svg')" mode="aspectFit" />
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <template #sticky>
      <view class="orders-sticky">
        <view class="orders-tabs" role="tablist" aria-label="订单状态">
          <HomeButton
            v-for="tab in tabs"
            :key="tab.id"
            class="orders-tab"
            role="tab"
            :aria-selected="activeTab === tab.id"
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
      </view>
    </template>

    <view class="orders-list">
        <AppListState
          v-if="loading && !orders.length"
          kind="loading"
          title="正在读取订单…"
        />
        <AppListState
          v-else-if="error"
          kind="error"
          :title="error"
          action-label="重试"
          @action="reload"
        />
        <AppListState
          v-else-if="!orders.length"
          kind="empty"
          title="当前分类暂无订单"
        />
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

          <AppListState v-if="loadingMore" kind="more" title="加载中…" />
          <AppListState
            v-else-if="!truncated && orders.length"
            kind="end"
            title="没有更多了"
          />
        </template>

        <view v-if="previewNote" class="orders-note">{{ previewNote }}</view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { executeOrderAction } from '../utils/order-actions.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'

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
const savedScrollTop = ref(0)

const pageSize = 20

onLoad((query) => {
  const status = String(query?.status || '').trim()
  if (status && DEFAULT_TABS.some((tab) => tab.id === status)) {
    activeTab.value = status
  }
})

onShow(() => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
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
    const params = {
      page: nextPage,
      page_size: pageSize,
    }
    if (hasRealConsumerApi()) {
      // Contract: exact stored status only. UI tab "all" omits status.
      // pending_* buckets are not mapped; unknown well-formed status returns empty.
      if (activeTab.value && activeTab.value !== 'all') params.status = activeTab.value
    } else {
      params.status = activeTab.value
      params.keyword = keyword.value.trim()
      params.reset = nextPage === 1 ? 1 : undefined
    }
    const data = await consumerApi.orders.list(params)
    if (!data || !Array.isArray(data.items)) {
      throw new Error('订单列表响应格式无法识别。')
    }
    if (Array.isArray(data.tabs) && data.tabs.length) {
      tabs.value = data.tabs
    }
    orders.value = append ? orders.value.concat(data.items) : data.items
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > orders.value.length
    // Real API must not show demo preview banners even if a field is present.
    previewNote.value = (!hasRealConsumerApi() && data.preview) ? (data.note || '') : ''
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
  savedScrollTop.value = 0
  reload()
}

function toggleSearch() {
  searchOpen.value = !searchOpen.value
  if (!searchOpen.value && keyword.value) {
    keyword.value = ''
    savedScrollTop.value = 0
    reload()
  }
}

function submitSearch() {
  savedScrollTop.value = 0
  if (hasRealConsumerApi() && keyword.value.trim()) {
    toast('订单关键词搜索尚未纳入正式契约')
    return
  }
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
  if (action.id === 'confirm_receipt') {
    const ok = await confirmReceiptDialog()
    if (!ok) return
  }
  busyId.value = order.public_id
  try {
    const result = await executeOrderAction(order.public_id, action.id)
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
    if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
      toast(err?.message || '确认收货能力尚未开放')
    } else {
      toast(err?.message || '操作失败')
    }
  } finally {
    busyId.value = ''
  }
}

function confirmReceiptDialog() {
  return new Promise((resolve) => {
    uni.showModal({
      title: '确认收货',
      content: '确认已收到商品？确认后不可撤销。',
      confirmText: '确认收货',
      cancelText: '再想想',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./orders-page.css"></style>
