<template>
  <view class="shell">
    <view class="masthead">
      <view class="brand-row">
        <HomeIcon class="logo" name="bag-white" />
        <view class="brand-copy">
          <text class="brand-title">价值电商</text>
          <text class="tagline">消费创造价值 · 让生活更美好</text>
        </view>
        <HomeButton v-for="action in headerActions" :key="action.label" class="icon-button"
          :aria-label="action.label" @click="openFeature(action.label)">
          <HomeIcon :name="action.icon" />
        </HomeButton>
      </view>

      <view class="search">
        <HomeIcon name="search" />
        <input v-model="keyword" aria-label="搜索商品、商家、服务" placeholder="搜索商品、商家、服务"
          confirm-type="search" :maxlength="80" @confirm="search" />
        <HomeButton class="search-submit" @click="search">搜索</HomeButton>
      </view>
    </view>

    <view class="content">
      <view class="promotion">
        <swiper class="banner" :current="slide" :duration="0" @change="slide = $event.detail.current">
          <swiper-item v-for="item in banners" :key="item.title">
            <image v-if="item.art" class="banner-art" :src="assetUrl(item.art)" mode="aspectFit" :aria-label="item.title" />
            <view v-else class="banner-copy">
              <text class="banner-title">{{ item.title }}</text>
              <text class="banner-caption">{{ item.caption }}</text>
            </view>
            <view v-if="!item.art" class="banner-mark" aria-hidden="true"><HomeIcon :name="item.icon" /></view>
          </swiper-item>
        </swiper>
        <view class="banner-controls">
          <HomeButton v-for="(item, index) in banners" :key="item.title" class="banner-control"
            :aria-label="'切换横幅：' + item.title" :aria-pressed="slide === index" @click="slide = index">
            <view :class="['dot', { active: slide === index }]" />
          </HomeButton>
        </view>
      </view>

      <view class="features">
        <HomeButton v-for="feature in features" :key="feature.label" class="feature" @click="activateFeature(feature)">
          <view class="feature-icon"><image class="feature-art" :src="assetUrl(feature.art)" mode="aspectFit" aria-hidden="true" /></view>
          <text>{{ feature.label }}</text>
        </HomeButton>
      </view>
      <view class="section local-life">
        <view class="section-header"><text class="section-title">本地生活</text></view>
        <view class="local-cards">
          <HomeButton v-for="item in localItems" :key="item.label" class="local-card" @click="activateFeature({label:'本地生活'})">
            <image class="local-art" :src="assetUrl(item.art)" mode="aspectFill" aria-hidden="true" /><text>{{ item.label }}</text>
          </HomeButton>
        </view>
      </view>
      <HomeButton class="gift-banner" @click="activateFeature({label:'礼包专区'})">
        <image class="gift-art" :src="assetUrl('static/home/gift.webp')" mode="aspectFit" aria-label="大礼包专区" />
      </HomeButton>

      <view class="section recommendations">
        <view class="categories">
          <HomeButton v-for="category in categories" :key="category" class="category" :aria-pressed="selectedCategory === category"
            :class="{ selected: selectedCategory === category }" @click="selectedCategory = category">{{ category }}</HomeButton>
        </view>
        <view v-if="catalogLoading" class="catalog-state" role="status">正在连接正式商品目录…</view>
        <view v-else-if="catalogError" class="catalog-state" role="status">
          <text>暂未获取到正式商品信息</text>
          <text class="secondary">{{ catalogError }}</text>
          <HomeButton class="retry" @click="loadProducts">重试</HomeButton>
        </view>
        <view v-else-if="visibleProducts.length === 0" class="catalog-state" role="status">该分类暂无可展示的正式商品。</view>
        <view v-else class="cards">
          <view v-for="product in visibleProducts" :key="product.id" class="product">
            <HomeButton class="product-detail" @click="openProduct(product)">
              <view v-if="product.cover_url" class="product-photo-wrap"><image class="product-photo" :src="product.cover_url" mode="aspectFill" lazy-load aria-hidden="true" /></view>
              <view v-else class="product-photo product-placeholder" aria-hidden="true"><HomeIcon name="bag" /></view>
              <text class="product-name">{{ product.name }}</text>
              <text class="product-description">{{ product.summary || product.category_name || '商品说明待接口提供' }}</text>
            </HomeButton>
            <view class="product-footer">
              <text v-if="product.display_price" class="price">{{ product.display_price }}</text>
              <text v-else class="secondary">价格待接口提供</text>
              <HomeButton class="icon-button" :aria-label="'查看商品：' + product.name" @click="openProduct(product)">
                <HomeIcon name="next" />
              </HomeButton>
            </view>
          </view>
        </view>
      </view>
    </view>

    <view class="tab-region">
      <view class="tabs">
        <HomeButton v-for="tab in tabs" :key="tab.label" :aria-current="tab.icon === 'home' ? 'page' : undefined"
          :class="['tab', { current: tab.icon === 'home' }]" @click="openTab(tab)">
          <HomeIcon :name="tab.icon" />
          <text>{{ tab.label }}</text>
        </HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import HomeButton from '../../components/HomeButton.vue'
import { computed, onMounted, ref } from 'vue'
import HomeIcon from '../../components/HomeIcon.vue'
import { consumerApi } from '../../api/consumer.js'
import { assetUrl } from '../../utils/assets.js'

const headerActions = [
  { label: '扫码', icon: 'scan-white' },
  { label: '消息', icon: 'bell-white' },
  { label: '个人中心', icon: 'user-white' },
]
const banners = [
  { title: '消费有回馈\n好物更超值', caption: '品质优选 · 生活更省心', icon: 'bag-white', art: 'static/home/hero.webp' },
  { title: '发现生活好物', caption: '逛商城 · 找所需', icon: 'gift' },
  { title: '探索本地生活', caption: '发现身边的服务', icon: 'store' },
]
const features = [
  { label: '贡献值', icon: 'coin', art: 'static/home/coin.webp' },
  { label: '券包', icon: 'ticket', art: 'static/home/ticket.webp' },
  { label: '本地生活', icon: 'grid', art: 'static/home/location.webp' },
  { label: '激励视频', icon: 'clip', art: 'static/home/video.webp' },
  { label: '签到', icon: 'task', art: 'static/home/checkin.webp' },
]
const localItems = [
  { label: '附近美食', icon: 'food', art: 'static/home/food.webp' },
  { label: '酒店住宿', icon: 'store', art: 'static/home/hotel.webp' },
  { label: '休闲娱乐', icon: 'video', art: 'static/home/leisure.webp' },
]
const tabs = [
  { label: '首页', icon: 'home' },
  { label: '商城', icon: 'bag-muted' },
  { label: '视频', icon: 'video-muted' },
  { label: '任务', icon: 'task-muted' },
  { label: '我的', icon: 'user-muted' },
]
const categories = ['精选好物', '热门推荐', '日用百货', '食品饮品', '数码家电']
const keyword = ref('')
const slide = ref(0)
const selectedCategory = ref(categories[0])
const catalogLoading = ref(false)
const catalogError = ref('')
const products = ref([])
const visibleProducts = computed(() => selectedCategory.value === categories[0]
  ? products.value
  : products.value.filter(product => product.category_name === selectedCategory.value))

async function loadProducts() {
  catalogLoading.value = true
  catalogError.value = ''
  try {
    const result = await consumerApi.products.list({ page: 1, page_size: 6 })
    if (!Array.isArray(result?.items)) throw new Error('商品目录返回格式尚未确认。')
    products.value = result.items.filter(item => item && typeof item.id === 'string' && typeof item.name === 'string')
  } catch (error) {
    products.value = []
    catalogError.value = error?.status === 404
      ? '正式商品目录接口尚未开放，等待 A 线确认公开规则。'
      : error?.message || '商品目录服务暂不可用。'
  } finally {
    catalogLoading.value = false
  }
}

function openProduct(product) {
  if (typeof product?.id !== 'string' || !product.id) {
    catalogError.value = '商品详情接口尚未提供可用商品编号。'
    return
  }
  uni.navigateTo({ url: '/pages/detail/index?id=' + encodeURIComponent(product.id) })
}

onMounted(loadProducts)

function activateFeature(feature) {
  const routes = {
    贡献值: '/pages/contribution/index',
    券包: '/pages/coupons/index',
    大牌点餐: '/pages/food/index',
    本地生活: '/pages/local-life/index',
    激励视频: '/pages/reward-video/index',
    扫码支付: '/pages/scan-pay/index',
    商家入驻: '/pages/merchant-join/index',
    礼包专区: '/pages/gifts/index',
    客服中心: '/pages/support/index',
  }
  if (feature.label === '商品商城') return openTab(tabs[1])
  if (feature.label === '任务中心') return openTab(tabs[3])
  if (routes[feature.label]) return uni.navigateTo({ url: routes[feature.label] })
  openFeature(feature.label)
}

function openFeature(title, options = {}) {
  const params = [['title', title], ...Object.entries(options)]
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

function openTab(tab) {
  if (tab.icon === 'home') {
    uni.pageScrollTo({ scrollTop: 0, duration: 0 })
    return
  }
  uni.navigateTo({ url: '/pages/' + ({ 'bag-muted': 'mall', 'video-muted': 'video', 'task-muted': 'tasks', 'user-muted': 'mine' })[tab.icon] + '/index' })
}
</script>

<style scoped src="./home.css"></style>
<style scoped>
/* C-HOME-UI-01: home-only layout; shared font size for shortcuts and categories. */
.shell { --home-label-size: 18px; }
.content { gap: 12px; }
.features { padding: 12px 2px; }
.feature { font-size: var(--home-label-size); font-weight: 600; gap: 8px; min-height: 82px; }
.feature-icon { width: 40px; height: 40px; }
.feature:nth-child(3) .feature-icon { background: #e9f3ff; }
.feature:nth-child(4) .feature-icon { background: #f1e8ff; }
.feature:nth-child(5) .feature-icon { background: #fff2d6; }
.local-life { padding: 0 10px 12px; }
.local-cards { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 8px; }
.local-card { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; min-height: 92px; border-radius: 10px; background: #fff0e8; font-size: 15px; font-weight: 600; }
.local-card:nth-child(2) { background: #edf4ff; }
.local-card:nth-child(3) { background: #f2ebff; }
.local-card .home-icon { width: 36px; height: 36px; }
.gift-banner { display: flex; align-items: center; justify-content: space-between; width: 100%; min-height: 108px; padding: 16px; box-sizing: border-box; border-radius: 12px; text-align: left; background: linear-gradient(110deg,#fff2dd,#ffdec6); color: #9c291c; }
.gift-title,.gift-caption { display: block; }
.gift-title { font-size: 24px; font-weight: 750; }
.gift-caption { font-size: 15px; margin-top: 4px; }
.gift-banner .home-icon { width: 66px; height: 66px; }
.categories { display: flex; overflow-x: auto; gap: 16px; white-space: nowrap; scrollbar-width: none; }
.categories::-webkit-scrollbar { display: none; }
.category { flex: 0 0 auto; padding: 0 2px; font-size: var(--home-label-size); font-weight: 400; color: #666; }
.categories .selected { font-size: var(--home-label-size); font-weight: 600; color: var(--brand); }
.recommendations .cards { grid-template-columns: repeat(2,minmax(0,1fr)); gap: 10px; }
.product-photo-wrap { width: 100%; aspect-ratio: 1 / 1; overflow: hidden; }
.product-photo-wrap .product-photo { width: 100%; height: 100%; }
.product-placeholder { aspect-ratio: 1 / 1; }
.product-name { font-size: 16px; }
.price { font-size: 20px; }
.catalog-state { padding: 16px 8px; line-height: 1.5; }
.catalog-state text { display: block; }
.retry { min-height: 48px; color: var(--brand); }
/* Approved reference crops: independent marketing and navigation assets. */
.promotion { aspect-ratio: 659 / 279; }
.banner { height: 100%; min-height: 0; }
.banner-art { display: block; width: 100%; height: 100%; }
.feature-icon, .feature:nth-child(n) .feature-icon { background: transparent; width: 44px; height: 44px; }
.feature-art { width: 100%; height: 100%; }
.local-card:nth-child(n) { background: white; padding: 0 0 8px; overflow: hidden; gap: 8px; }
.local-art { display: block; width: 100%; height: auto; aspect-ratio: 210 / 170; }
.gift-banner { padding: 0; min-height: 0; aspect-ratio: 659 / 200; overflow: hidden; background: transparent; }
.gift-art { display: block; width: 100%; height: 100%; }

/* Constrain intrinsic grid sizing without hiding document overflow. */
.shell { width: 100%; box-sizing: border-box; min-width: 0; }
.content { grid-template-columns: minmax(0, 1fr); min-width: 0; box-sizing: border-box; }
.content > *, .section, .categories, .features, .local-cards { min-width: 0; max-width: 100%; box-sizing: border-box; }
.categories { width: 100%; }
.feature, .local-card { min-width: 0; }
.feature text { overflow-wrap: anywhere; }
@media (max-width: 360px) {
  .shell { --home-label-size: 15px; }
  .brand-title { font-size: 20px; }
}
</style>
