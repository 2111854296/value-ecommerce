<template>
  <view class="fo-page">
    <view class="fo-header">
      <view class="fo-nav">
        <HomeButton class="fo-nav-btn" aria-label="返回" @click="back">
          <image class="fo-nav-icon" :src="assetUrl('static/food/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="fo-nav-title">大牌点餐</text>
        <view class="fo-nav-spacer" />
      </view>

      <view class="fo-search">
        <image class="fo-search-icon" :src="assetUrl('static/food/search.svg')" mode="aspectFit" />
        <input
          v-model="keyword"
          class="fo-search-input"
          type="text"
          confirm-type="search"
          placeholder="搜索餐厅、菜品"
          aria-label="搜索餐厅、菜品"
          @confirm="runSearch"
        >
        <HomeButton class="fo-search-btn" @click="runSearch">搜索</HomeButton>
      </view>
    </view>

    <scroll-view
      scroll-y
      class="fo-scroll"
      :show-scrollbar="false"
      @scrolltolower="loadMore"
    >
      <view class="fo-body">
        <view class="fo-categories">
          <HomeButton
            v-for="cat in categories"
            :key="cat.id"
            class="fo-category"
            :class="{ active: activeCategory === cat.id }"
            @click="switchCategory(cat.id)"
          >
            <image
              class="fo-category-icon"
              :class="{ 'is-active': activeCategory === cat.id }"
              :src="categoryIcon(cat)"
              mode="aspectFit"
            />
            <text>{{ cat.label }}</text>
          </HomeButton>
        </view>

        <view class="fo-banner">
          <view class="fo-banner-copy">
            <text class="fo-banner-title">{{ banner.title || '精选餐厅美食' }}</text>
            <text class="fo-banner-sub">{{ banner.subtitle || '多样选择 · 轻松点餐' }}</text>
          </view>
          <view class="fo-banner-art" aria-hidden="true">
            <image class="fo-banner-icon" :src="assetUrl('static/food/burger.svg')" mode="aspectFit" />
            <image class="fo-banner-icon small" :src="assetUrl('static/food/coffee.svg')" mode="aspectFit" />
            <image class="fo-banner-icon small" :src="assetUrl('static/food/salad.svg')" mode="aspectFit" />
          </view>
        </view>

        <view class="fo-section">
          <image class="fo-section-icon" :src="assetUrl('static/food/cutlery.svg')" mode="aspectFit" />
          <text class="fo-section-title">餐厅推荐</text>
        </view>

        <view v-if="loading && !stores.length" class="fo-state">正在读取餐厅…</view>
        <view v-else-if="error" class="fo-state">
          <text>{{ error }}</text>
          <HomeButton class="fo-retry" @click="reload">重试</HomeButton>
        </view>
        <view v-else-if="!stores.length" class="fo-state">当前分类暂无餐厅</view>
        <view v-else class="fo-list">
          <view
            v-for="item in stores"
            :key="item.public_id"
            class="fo-card"
          >
            <view class="fo-photo-wrap">
              <image
                v-if="item.cover_url"
                class="fo-photo"
                :src="resolveMedia(item.cover_url)"
                mode="aspectFill"
              />
              <view v-else class="fo-photo fo-photo-fallback">
                <image
                  class="fo-photo-icon"
                  :src="categoryIcon({ id: item.category_id, icon: item.category_id === 'coffee' ? 'coffee' : (item.category_id === 'salad' ? 'salad' : 'burger') })"
                  mode="aspectFit"
                />
              </view>
            </view>

            <view class="fo-card-main">
              <view class="fo-card-top">
                <text class="fo-card-title">{{ item.title }}</text>
                <text class="fo-distance">{{ item.distance_label || '距离待授权' }}</text>
              </view>
              <text class="fo-desc">{{ item.description || '' }}</text>
              <view class="fo-card-bottom">
                <text class="fo-price">{{ item.price_note || '价格以页面为准' }}</text>
                <HomeButton class="fo-menu" @click="openMenu(item)">
                  查看菜单
                  <image class="fo-menu-chevron" :src="assetUrl('static/food/chevron.svg')" mode="aspectFit" />
                </HomeButton>
              </view>
            </view>
          </view>
        </view>

        <view v-if="loadingMore" class="fo-foot">加载中…</view>
        <view v-else-if="!truncated && stores.length" class="fo-foot">没有更多了</view>

        <view v-if="mediaNote" class="fo-media-note">{{ mediaNote }}</view>
        <view v-if="previewNote" class="fo-preview-note">{{ previewNote }}</view>
      </view>
    </scroll-view>

    <AppTabBar current="home" />
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppTabBar from './AppTabBar.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const DEFAULT_CATEGORIES = [
  { id: 'all', label: '全部', icon: 'cutlery' },
  { id: 'burger', label: '汉堡', icon: 'burger' },
  { id: 'coffee', label: '咖啡', icon: 'coffee' },
  { id: 'salad', label: '轻食', icon: 'salad' },
]

const keyword = ref('')
const activeCategory = ref('all')
const categories = ref(DEFAULT_CATEGORIES.map((item) => ({ ...item })))
const stores = ref([])
const banner = ref({ title: '精选餐厅美食', subtitle: '多样选择 · 轻松点餐' })
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')
const page = ref(1)
const truncated = ref(false)
const previewNote = ref('')
const mediaPending = ref(null)
const pageSize = 20
let requestSeq = 0

const mediaNote = computed(() => {
  if (!mediaPending.value) return ''
  if (mediaPending.value.restaurant_photos || mediaPending.value.banner_food) {
    return mediaPending.value.reason
      || '餐厅照片与横幅食物高清运营素材待补，未使用参考裁片。'
  }
  return ''
})

onLoad((query) => {
  if (typeof query?.q === 'string') keyword.value = query.q.slice(0, 80)
  if (typeof query?.category === 'string' && query.category) {
    activeCategory.value = String(query.category)
  }
})

onShow(() => {
  reload()
})

function categoryIcon(cat) {
  const allowed = new Set(['cutlery', 'burger', 'coffee', 'salad', 'search', 'back', 'chevron'])
  const key = String(cat?.icon || cat?.id || 'cutlery')
  const safe = allowed.has(key) ? key : (key === 'all' ? 'cutlery' : 'cutlery')
  return assetUrl(`static/food/${safe}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = ''

  try {
    const data = await consumerApi.food.stores({
      category: activeCategory.value,
      q: keyword.value.trim(),
      page: nextPage,
      page_size: pageSize,
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('餐厅列表响应格式无法识别。')
    }
    if (Array.isArray(data.categories) && data.categories.length) {
      categories.value = data.categories
    }
    if (data.banner && typeof data.banner === 'object') {
      banner.value = data.banner
    }
    stores.value = append ? stores.value.concat(data.items) : data.items
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > stores.value.length
    previewNote.value = data.preview ? (data.note || '') : ''
    mediaPending.value = data.media_pending || null
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      stores.value = []
      error.value = err?.status === 404
        ? '大牌点餐接口尚未开放。'
        : (err?.message || '暂时无法读取餐厅列表。')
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

function switchCategory(id) {
  if (activeCategory.value === id) return
  activeCategory.value = id
  reload()
}

function runSearch() {
  reload()
}

function loadMore() {
  if (loading.value || loadingMore.value || !truncated.value) return
  fetchPage(page.value + 1, { append: true })
}

function openMenu(item) {
  const menu = item?.menu
  if (!menu || menu.available !== true) {
    toast(menu?.blocked_reason || '点餐及菜单服务尚未接入')
    return
  }
  if (!menu.path) {
    toast(menu.blocked_reason || '菜单入口尚未开放')
    return
  }
  uni.navigateTo({
    url: menu.path,
    fail: () => toast('跳转失败'),
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./food-order-page.css"></style>
