<template>
  <AppPageLayout class="home-shell" show-tab-bar tab-current="home">
    <template #nav>
    <view class="masthead">
      <view class="brand-row">
        <!-- V2 brand mark from design visual-fixture (white plate + smile bag) -->
        <image
          class="logo"
          :src="assetUrl('static/home/brand-logo.png')"
          mode="aspectFit"
          aria-hidden="true"
        />
        <view class="brand-copy">
          <text class="brand-title">价值电商</text>
          <text class="tagline">优质商品 · 价值消费 · 共享成长</text>
        </view>
        <view class="header-actions">
          <HomeButton
            v-for="action in headerActions"
            :key="action.label"
            class="header-action"
            :aria-label="action.label"
            @click="openFeature(action.label)"
          >
            <HomeIcon :name="action.icon" />
          </HomeButton>
        </view>
      </view>

      <view class="search">
        <HomeIcon class="search-icon" name="search" />
        <input
          v-model="keyword"
          aria-label="搜索商品、品牌、服务"
          placeholder="搜索商品、品牌、服务"
          confirm-type="search"
          :maxlength="80"
          @confirm="search"
        />
        <HomeButton class="search-submit" @click="search">搜索</HomeButton>
      </view>
    </view>
    </template>

    <view class="home-v2">
    <view class="content">
      <view class="promotion">
        <swiper
          class="banner"
          :current="slide"
          :duration="280"
          :indicator-dots="false"
          circular
          @change="slide = $event.detail.current"
        >
          <swiper-item v-for="item in banners" :key="item.title">
            <image
              v-if="item.art"
              class="banner-art"
              :src="assetUrl(item.art)"
              mode="aspectFill"
              :aria-label="item.title"
            />
            <view v-else class="banner-fallback" :aria-label="item.title" />
          </swiper-item>
        </swiper>
        <view class="banner-controls" aria-hidden="false">
          <HomeButton
            v-for="(item, index) in banners"
            :key="item.title"
            class="banner-control"
            :aria-label="'切换横幅：' + item.title"
            :aria-pressed="slide === index"
            @click="slide = index"
          >
            <view :class="['dot', { active: slide === index }]" />
          </HomeButton>
        </view>
      </view>

      <view class="features">
        <HomeButton
          v-for="feature in features"
          :key="feature.label"
          class="feature"
          @click="activateFeature(feature)"
        >
          <view class="feature-icon">
            <image class="feature-art" :src="assetUrl(feature.art)" mode="aspectFit" aria-hidden="true" />
          </view>
          <text class="feature-label">{{ feature.label }}</text>
        </HomeButton>
      </view>

      <view class="local-life">
        <view class="local-header">
          <text class="local-title">本地生活</text>
          <view class="local-divider" aria-hidden="true" />
          <text class="local-subtitle">吃喝玩乐 · 身边好店</text>
          <HomeButton class="local-more" @click="activateFeature({ label: '本地生活' })">查看更多 ›</HomeButton>
        </view>
        <view class="local-cards">
          <HomeButton
            v-for="item in localItems"
            :key="item.label"
            class="local-card"
            :aria-label="item.label"
            @click="activateFeature({ label: '本地生活' })"
          >
            <!-- full crop already contains white pill labels -->
            <image class="local-art" :src="assetUrl(item.art)" mode="aspectFill" aria-hidden="true" />
          </HomeButton>
        </view>
      </view>

      <HomeButton class="food-brands-banner" aria-label="大牌点餐" @click="activateFeature({ label: '大牌点餐' })">
        <image
          class="food-brands-art"
          :src="assetUrl('static/home/food-brands-banner.webp')"
          mode="aspectFill"
          aria-hidden="true"
        />
      </HomeButton>

      <HomeButton class="gift-banner" aria-label="大礼包专区" @click="activateFeature({ label: '礼包专区' })">
        <image class="gift-art" :src="assetUrl('static/home/gift.webp')" mode="aspectFill" aria-hidden="true" />
      </HomeButton>

      <view class="recommendations">
        <view class="categories" role="tablist" aria-label="商品分类">
          <HomeButton
            v-for="category in categories"
            :key="category"
            class="category"
            role="tab"
            :aria-pressed="selectedCategory === category"
            :class="{ selected: selectedCategory === category }"
            @click="selectedCategory = category"
          >
            <text class="category-label">{{ category }}</text>
            <!-- Absolute underline: does not affect text baseline alignment -->
            <view
              v-if="selectedCategory === category"
              class="category-underline"
              aria-hidden="true"
            />
          </HomeButton>
        </view>

        <view v-if="catalogLoading" class="catalog-state" role="status">正在连接正式商品目录…</view>
        <view v-else-if="visibleProducts.length" class="cards">
          <view v-for="product in visibleProducts" :key="product.id" class="product">
            <HomeButton class="product-detail" @click="openProduct(product)">
              <view class="product-photo-wrap">
                <image
                  class="product-photo"
                  :src="product.cover_url"
                  mode="aspectFill"
                  lazy-load
                  aria-hidden="true"
                />
                <!-- Fixture photos already include badges; only overlay for live API products -->
                <view v-if="!product.preview && product.badges?.length" class="product-badges">
                  <text v-for="badge in product.badges" :key="badge" class="product-badge">{{ badge }}</text>
                </view>
              </view>
              <view class="product-body">
                <text class="product-name">{{ product.name }}</text>
                <text class="product-description">{{ product.summary }}</text>
                <text class="price">{{ product.display_price }}</text>
              </view>
            </HomeButton>
            <HomeButton class="product-cart" :aria-label="'查看商品：' + product.name" @click="openProduct(product)">
              <HomeIcon name="cart" />
            </HomeButton>
          </view>
        </view>
        <view v-else-if="products.length" class="catalog-state" role="status">
          <text>当前分类暂无商品</text>
          <text class="secondary">可切换其他分类继续浏览</text>
        </view>
        <view v-else-if="catalogError && !usingDesignPreview" class="catalog-state" role="status">
          <text>暂未获取到正式商品信息</text>
          <text class="secondary">{{ catalogError }}</text>
          <HomeButton class="retry" @click="loadProducts">重试</HomeButton>
        </view>

        <view v-if="usingDesignPreview" class="preview-note" role="note">
          当前展示为设计稿视觉预览样例，非正式商品目录数据。
        </view>
      </view>
    </view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import HomeButton from '../../components/HomeButton.vue'
import { computed, onMounted, ref } from 'vue'
import HomeIcon from '../../components/HomeIcon.vue'
import AppPageLayout from '../../components/AppPageLayout.vue'
import { consumerApi } from '../../api/consumer.js'
import { PRODUCT_UI_FIXTURES } from '../../api/product-fixtures.js'
import { assetUrl } from '../../utils/assets.js'
import { catalogDisplayPrice } from '../../utils/cart-snapshot-map.js'
import { hasRealConsumerApi } from '../../utils/consumer-api-mode.js'
import { openTabPage } from '../../utils/tab.js'

const headerActions = [
  { label: '消息', icon: 'message-white' },
  { label: '扫码', icon: 'scan-white' },
]

const banners = [
  { title: '价值消费 让生活更有价值', art: 'static/home/hero.webp' },
  { title: '发现生活好物' },
  { title: '探索本地生活' },
]

const features = [
  { label: '贡献值', art: 'static/home/coin.webp' },
  { label: '券包', art: 'static/home/ticket.webp' },
  { label: '本地生活', art: 'static/home/location.webp' },
  { label: '激励视频', art: 'static/home/video.webp' },
  { label: '签到', art: 'static/home/checkin.webp' },
]

const localItems = [
  { label: '附近美食', art: 'static/home/local_food-full.png' },
  { label: '酒店住宿', art: 'static/home/local_hotel-full.png' },
  { label: '休闲娱乐', art: 'static/home/local_leisure-full.png' },
]

const categories = ['精选好物', '热门推荐', '日用百货', '食品饮品', '家居生活']

// 目录未开放时的视觉兜底：复用已有详情 fixture id，点击可进详情（非正式可售）。
const designPreviewProducts = PRODUCT_UI_FIXTURES.slice(0, 6).map((item, index) => ({
  ...item,
  cover_url: assetUrl(String(item.cover_url || '').replace(/^\//, '')),
  category_name: index < 2 ? '精选好物' : item.category_name,
  preview: true,
}))

const keyword = ref('')
const slide = ref(0)
const selectedCategory = ref(categories[0])
const catalogLoading = ref(false)
const catalogError = ref('')
const products = ref([])
const usingDesignPreview = ref(false)

const visibleProducts = computed(() => {
  const list = products.value
  if (selectedCategory.value === categories[0]) return list
  return list.filter((product) => product.category_name === selectedCategory.value)
})

function normalizeProduct(item) {
  if (!item || typeof item.name !== 'string') return null
  const id = item.id == null ? '' : String(item.id).trim()
  if (!id) return null
  return { ...item, id, display_price: catalogDisplayPrice(item) }
}

function isCatalogUnavailable(error) {
  return error?.status === 404
    || error?.code === 'HTTP_404'
    || error?.code === 'CATALOG_UNAVAILABLE'
    || error?.code === 'NOT_FOUND'
}

async function loadProducts() {
  catalogLoading.value = true
  catalogError.value = ''
  const realApi = hasRealConsumerApi()
  if (!realApi) {
    products.value = designPreviewProducts
    usingDesignPreview.value = true
  } else {
    products.value = []
    usingDesignPreview.value = false
  }
  try {
    const result = await consumerApi.products.list({ page: 1, page_size: 6 })
    if (!Array.isArray(result?.items)) {
      if (realApi) catalogError.value = '商品目录返回格式尚未确认。'
      return
    }
    const items = result.items.map(normalizeProduct).filter(Boolean)
    if (!items.length) {
      if (realApi) {
        products.value = []
        usingDesignPreview.value = false
      }
      return
    }
    const isPreview = result.source === 'ui_fixture'
      || result.preview === true
      || items.some((item) => item.preview === true)
    products.value = items
    usingDesignPreview.value = realApi ? false : isPreview
    catalogError.value = ''
  } catch (error) {
    catalogError.value = isCatalogUnavailable(error)
      ? '正式商品目录接口尚未开放，等待 A 线确认公开规则。'
      : error?.message || '商品目录服务暂不可用。'
    if (!realApi) {
      products.value = designPreviewProducts
      usingDesignPreview.value = true
    } else {
      products.value = []
      usingDesignPreview.value = false
    }
  } finally {
    catalogLoading.value = false
  }
}

function openProduct(product) {
  const id = product?.id == null ? '' : String(product.id).trim()
  if (!id) {
    catalogError.value = '商品详情接口尚未提供可用商品编号。'
    return
  }
  // 预览样例也可进入详情页查看（详情页会标明 UI 预览）；不再拦截为 toast。
  uni.navigateTo({ url: '/pages/detail/index?id=' + encodeURIComponent(id) })
}

onMounted(loadProducts)

function activateFeature(feature) {
  const routes = {
    贡献值: '/pages/contribution/index',
    券包: '/pages/coupons/index',
    本地生活: '/pages/local-life/index',
    激励视频: '/pages/reward-video/index',
    礼包专区: '/pages/gifts/index',
    签到: '/pages/tasks/index',
    大牌点餐: '/pages/food/index',
    商家入驻: '/pages/merchant-join/index',
    扫码支付: '/pages/scan-pay/index',
  }
  if (feature.label === '签到') {
    openTabPage('/pages/tasks/index')
    return
  }
  if (routes[feature.label]) {
    uni.navigateTo({
      url: routes[feature.label],
      fail: () => uni.showToast({ title: '暂时无法打开页面', icon: 'none' }),
    })
    return
  }
  openFeature(feature.label)
}

function openFeature(title, options = {}) {
  if (title === '消息') {
    uni.navigateTo({
      url: '/pages/messages/index',
      fail: () => uni.showToast({ title: '暂时无法打开消息中心', icon: 'none' }),
    })
    return
  }
  if (title === '扫码' || title === '扫码支付') {
    uni.navigateTo({
      url: '/pages/scan-pay/index',
      fail: () => uni.showToast({ title: '暂时无法打开扫码支付', icon: 'none' }),
    })
    return
  }
  const known = {
    大牌点餐: '/pages/food/index',
    商家入驻: '/pages/merchant-join/index',
    客服中心: '/pages/support/index',
  }
  if (known[title]) {
    uni.navigateTo({
      url: known[title],
      fail: () => uni.showToast({ title: '暂时无法打开页面', icon: 'none' }),
    })
    return
  }
  const params = [['kind', 'unavailable'], ['feature', title], ['title', title], ...Object.entries(options)]
    .map(([key, value]) => key + '=' + encodeURIComponent(value))
    .join('&')
  uni.navigateTo({
    url: '/pages/unavailable/index?' + params,
    fail: () => uni.showToast({ title: '暂时无法打开页面', icon: 'none' }),
  })
}

function search() {
  const query = keyword.value.trim()
  if (!query) {
    uni.showToast({ title: '请输入搜索关键词', icon: 'none' })
    return
  }
  uni.navigateTo({ url: '/pages/search/index?q=' + encodeURIComponent(query) })
}

</script>

<style scoped src="./home.css"></style>
