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
            <view class="banner-copy">
              <text class="banner-title">{{ item.title }}</text>
              <text class="banner-caption">{{ item.caption }}</text>
            </view>
            <view class="banner-mark" aria-hidden="true"><HomeIcon :name="item.icon" /></view>
          </swiper-item>
        </swiper>
        <view class="banner-controls">
          <HomeButton v-for="(item, index) in banners" :key="item.title" class="banner-control"
            :aria-label="'切换横幅：' + item.title" :aria-pressed="slide === index" @click="slide = index">
            <view :class="['dot', { active: slide === index }]" />
          </HomeButton>
        </view>
      </view>

      <view class="accounts">
        <HomeButton v-for="account in accounts" :key="account.label" class="account"
          @click="openAccount(account)">
          <view class="account-icon"><HomeIcon :name="account.icon" /></view>
          <view class="account-copy">
            <text class="account-title">{{ account.label }}</text>
            <text class="account-state">暂未接入</text>
          </view>
          <HomeIcon class="chevron" name="next" />
        </HomeButton>
      </view>

      <view class="features">
        <HomeButton v-for="feature in features" :key="feature.label" class="feature" @click="activateFeature(feature)">
          <view class="feature-icon"><HomeIcon :name="feature.icon" /></view>
          <text>{{ feature.label }}</text>
        </HomeButton>
      </view>

      <view class="daily">
        <HomeIcon class="daily-icon" name="task" />
        <view class="daily-copy">
          <text class="section-title">每日任务</text>
          <text class="secondary">完成任务获得贡献值</text>
        </view>
        <HomeButton class="pill" @click="openFeature('每日任务')">去完成</HomeButton>
      </view>

      <view class="section">
        <view class="section-header">
          <HomeIcon name="video" />
          <text class="section-title">短视频带货</text>
          <HomeButton class="more" @click="openFeature('短视频带货')">查看更多 <HomeIcon class="chevron" name="next" /></HomeButton>
        </view>
        <view class="cards">
          <HomeButton v-for="(subject, index) in videoSubjects" :key="subject"
            :class="['video-card', 'video-' + index]" :aria-label="subject + '，视频待接入'"
            @click="openFeature(subject)">
            <HomeIcon name="video" />
            <text>{{ subject }}</text>
          </HomeButton>
        </view>
      </view>

      <view class="section recommendations">
        <view class="section-header">
          <HomeIcon name="bag" />
          <text class="section-title">热门推荐</text>
          <text class="sample" v-if="catalogLoading">正在读取</text>
          <HomeButton v-else class="more" @click="loadProducts">重新加载</HomeButton>
        </view>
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

const headerActions = [
  { label: '扫码', icon: 'scan-white' },
  { label: '消息', icon: 'bell-white' },
  { label: '个人中心', icon: 'user-white' },
]
const banners = [
  { title: '消费有回馈\n好物更超值', caption: '品质优选 · 生活更省心', icon: 'bag-white' },
  { title: '发现生活好物', caption: '逛商城 · 找所需', icon: 'gift' },
  { title: '探索本地生活', caption: '发现身边的服务', icon: 'store' },
]
const accounts = [
  { label: '我的贡献值', icon: 'coin' },
  { label: '可用代金券', icon: 'ticket' },
]
const features = [
  { label: '大牌点餐', icon: 'food' },
  { label: '商品商城', icon: 'bag' },
  { label: '短视频', icon: 'video' },
  { label: '任务中心', icon: 'task' },
  { label: '本地生活', icon: 'grid' },
  { label: '激励视频', icon: 'clip' },
  { label: '扫码支付', icon: 'qr' },
  { label: '商家入驻', icon: 'store' },
  { label: '礼包专区', icon: 'gift' },
  { label: '客服中心', icon: 'headset' },
]
const tabs = [
  { label: '首页', icon: 'home' },
  { label: '商城', icon: 'bag-muted' },
  { label: '视频', icon: 'video-muted' },
  { label: '任务', icon: 'task-muted' },
  { label: '我的', icon: 'user-muted' },
]
const videoSubjects = ['品质好物', '美食分享', '居家生活']
const categories = ['品质好物', '生活用品', '食品生鲜', '数码家电']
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

function openAccount(account) { uni.navigateTo({ url: account.label === '我的贡献值' ? '/pages/contribution/index' : '/pages/coupons/index' }) }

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
