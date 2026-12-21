<template>
  <AppPageLayout class="search-page" :show-tab-bar="false" @reach-bottom="loadMore">
    <template #nav>
      <AppNavBar manual-back @back="back">
        <template #center>
          <view class="search-input">
            <view class="search-input-icon"><HomeIcon name="search" inherit-size /></view>
            <input
              v-model="query"
              aria-label="搜索商品、品牌、店铺"
              placeholder="搜索商品、品牌、店铺"
              confirm-type="search"
              :maxlength="80"
              @confirm="submitSearch"
            />
          </view>
        </template>
        <template #right>
          <HomeButton class="search-submit" @click="submitSearch">搜索</HomeButton>
        </template>
      </AppNavBar>
    </template>

    <template #sticky>
    <view class="search-sort" role="tablist" aria-label="排序与筛选">
      <HomeButton
        class="search-sort-item"
        :class="{ 'is-active': sortKey === 'comprehensive' }"
        aria-label="综合"
        @click="setSort('comprehensive')"
      >
        综合
      </HomeButton>
      <HomeButton
        class="search-sort-item"
        :class="{ 'is-active': sortKey === 'sales' }"
        aria-label="销量"
        @click="setSort('sales')"
      >
        销量
      </HomeButton>
      <HomeButton
        class="search-sort-item"
        :class="{ 'is-active': sortKey === 'price' }"
        :aria-label="priceSortLabel"
        @click="setSort('price')"
      >
        <text>价格</text>
        <view class="search-sort-icon"><HomeIcon name="price-sort" inherit-size /></view>
      </HomeButton>
      <HomeButton class="search-sort-item" aria-label="筛选" @click="openFilter">
        <text>筛选</text>
        <view class="search-sort-icon is-filter"><HomeIcon name="filter" inherit-size /></view>
      </HomeButton>
    </view>
    </template>

    <view class="search-list-inner">
        <AppListState
          v-if="loading && !products.length"
          kind="loading"
          title="正在搜索商品…"
        />
        <AppListState
          v-else-if="error && !products.length"
          kind="error"
          :title="error"
          action-label="重试"
          @action="reload"
        />
        <AppListState
          v-else-if="!products.length"
          kind="empty"
          :title="emptyText"
        />
        <template v-else>
          <HomeButton
            v-for="item in products"
            :key="item.id"
            class="search-row"
            :aria-label="item.name"
            @click="openDetail(item)"
          >
            <view class="search-cover">
              <image
                v-if="item.cover_url"
                :src="resolveCover(item.cover_url)"
                mode="aspectFill"
              />
              <view v-else class="search-cover-fallback"><HomeIcon name="bag" /></view>
            </view>
            <view class="search-info">
              <text class="search-title">{{ item.name }}</text>
              <text v-if="item.summary" class="search-desc">{{ item.summary }}</text>
              <view class="search-footer">
                <text class="search-price">{{ displayPrice(item) }}</text>
                <HomeButton
                  class="search-cart"
                  aria-label="加入购物车"
                  @click.stop="addCart(item)"
                >
                  <view class="search-cart-icon"><HomeIcon name="cart-white" inherit-size /></view>
                </HomeButton>
              </view>
            </view>
          </HomeButton>
          <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
          <AppListState v-else-if="!hasMore" kind="end" title="没有更多商品" />
          <AppListState v-else kind="more" title="上拉加载更多" />
        </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { catalogDisplayPrice } from '../utils/cart-snapshot-map.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'


const PAGE_SIZE = 10
const query = ref('')
const categoryId = ref('')
const sortKey = ref('comprehensive')
const priceOrder = ref('asc')
const products = ref([])
const page = ref(1)
const total = ref(0)
const serverHasMore = ref(null)
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')
let requestSeq = 0

const hasMore = computed(() => (
  typeof serverHasMore.value === 'boolean'
    ? serverHasMore.value
    : products.value.length < total.value
))
const emptyText = computed(() => (
  query.value.trim()
    ? `没有找到与“${query.value.trim()}”相关的商品。`
    : '请输入关键词搜索商品。'
))
const priceSortLabel = computed(() => (
  sortKey.value === 'price'
    ? (priceOrder.value === 'asc' ? '价格从低到高' : '价格从高到低')
    : '价格'
))

function displayPrice(item) {
  return catalogDisplayPrice(item)
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function normalizeProduct(item) {
  if (!item || typeof item.name !== 'string') return null
  const id = item.id == null ? '' : String(item.id).trim()
  return id ? { ...item, id, display_price: catalogDisplayPrice(item) } : null
}

function buildParams(nextPage) {
  const params = {
    page: nextPage,
    page_size: PAGE_SIZE,
  }
  const keyword = query.value.trim()
  if (keyword) params.keyword = keyword
  if (hasRealConsumerApi()) {
    if (categoryId.value && /^\d+$/.test(categoryId.value)) params.category_id = categoryId.value
    return params
  }
  // fixture/数值 ID 待正式目录按 ID 过滤；当前仅类目名称可走 category 参数。
  if (categoryId.value && !/^fixture-/i.test(categoryId.value) && !/^\d+$/.test(categoryId.value)) {
    params.category = categoryId.value
  }
  if (sortKey.value === 'sales') params.sort = 'sales'
  if (sortKey.value === 'price') {
    params.sort = 'price'
    params.order = priceOrder.value
  }
  return params
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  error.value = ''
  try {
    const params = buildParams(nextPage)
    const result = hasRealConsumerApi() && params.keyword
      ? await consumerApi.search(params)
      : await consumerApi.products.list(params)
    if (seq !== requestSeq) return
    if (!Array.isArray(result?.items)) throw new Error('搜索响应格式待确认。')
    const mapped = result.items.map(normalizeProduct).filter(Boolean)
    products.value = append ? products.value.concat(mapped) : mapped
    page.value = nextPage
    // 目录响应有 total、无 has_more；用 total 判断是否还有下一页，不另造 has_more。
    if (typeof result.has_more === 'boolean') {
      serverHasMore.value = result.has_more
    } else {
      serverHasMore.value = null
    }
    const reportedTotal = Number(result.total)
    total.value = Number.isFinite(reportedTotal) ? reportedTotal : mapped.length
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      products.value = []
      serverHasMore.value = null
    }
    error.value = err?.status === 404
      ? '正式商品目录接口尚未开放，等待 A 线确认公开规则。'
      : (err?.message || '搜索服务暂不可用。')
  } finally {
    if (seq === requestSeq) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function reload() {
  return fetchPage(1, { append: false })
}

function submitSearch() {
  return reload()
}

function setSort(key) {
  if (key === 'price') {
    if (sortKey.value === 'price') {
      priceOrder.value = priceOrder.value === 'asc' ? 'desc' : 'asc'
    } else {
      sortKey.value = 'price'
      priceOrder.value = 'asc'
    }
    return reload()
  }
  if (sortKey.value === key) return
  sortKey.value = key
  return reload()
}

function openFilter() {
  toast('筛选条件待正式接口确认')
}

function openDetail(item) {
  const id = item?.id == null ? '' : String(item.id).trim()
  if (!id) return
  uni.navigateTo({ url: `/pages/detail/index?id=${encodeURIComponent(id)}` })
}

function addCart(item) {
  if (item?.preview) {
    toast('预览样例，非正式商品')
    return
  }
  if (!getConsumerToken()) {
    uni.navigateTo({ url: '/pages/account/index' })
    return
  }
  toast('购物车接口尚未接入')
}

function loadMore() {
  if (loading.value || loadingMore.value || !hasMore.value) return
  return fetchPage(page.value + 1, { append: true })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((q) => {
  if (q?.q != null) query.value = String(q.q)
  if (q?.keyword != null && !query.value) query.value = String(q.keyword)
  if (q?.category_id != null) categoryId.value = String(q.category_id)
  if (q?.category != null && !categoryId.value) categoryId.value = String(q.category)
  reload()
})
</script>

<style scoped src="./search-page.css"></style>
