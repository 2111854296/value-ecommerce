<template>
  <view class="screen">
    <view class="top safe-top">
      <HomeButton class="top-icon" aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <text class="top-title">{{ isFood ? '大牌点餐' : '本地生活' }}</text>
      <view class="top-icon" />
    </view>

    <scroll-view scroll-y class="page-scroll">
      <view class="demo-note">功能预览 · 商家、服务、价格与定位信息待接入</view>

      <template v-if="isFood">
        <view class="search">
          <HomeIcon name="search" />
          <input v-model="keyword" aria-label="搜索餐厅、菜品" placeholder="搜索餐厅、菜品" confirm-type="search" @confirm="search" />
          <HomeButton class="search-button" @click="search">搜索</HomeButton>
        </view>
        <scroll-view scroll-x class="categories">
          <HomeButton v-for="category in foodCategories" :key="category" :class="{ chosen: selectedCategory === category }" @click="selectedCategory = category">
            <HomeIcon :name="foodIcons[category]" />{{ category }}
          </HomeButton>
        </scroll-view>
        <view class="hero food-hero">
          <view><text class="hero-title">精选餐厅美食</text><text>多样选择 · 轻松点餐</text></view>
          <view class="hero-art"><HomeIcon name="food" /></view>
        </view>
        <view class="section-heading"><HomeIcon name="food" /><text>餐饮分类示意</text></view>
        <view v-for="(item, index) in foodItems" :key="item.title" class="listing-card">
          <view :class="['illustration', 'food-art-' + index]"><HomeIcon name="food" /></view>
          <view class="listing-copy">
            <text class="listing-title">{{ item.title }}</text>
            <text class="listing-description">{{ item.description }}</text>
            <text class="listing-meta">距离待授权 · 价格以页面展示为准</text>
          </view>
          <HomeButton class="outline action" @click="notConnected('点餐及菜单服务尚未接入')">查看菜单</HomeButton>
        </view>
      </template>

      <template v-else>
        <view class="location-card">
          <HomeIcon name="store" />
          <view class="location-copy"><text class="listing-title">定位服务未开启</text><text class="listing-description">开启后才可展示附近的服务与商家</text></view>
          <HomeButton class="red-button location-action" @click="notConnected('定位服务尚未接入，未请求系统权限')">开启定位</HomeButton>
        </view>
        <view class="search">
          <HomeIcon name="search" />
          <input v-model="keyword" aria-label="搜索服务或商家" placeholder="搜索服务/商家" confirm-type="search" @confirm="search" />
          <HomeButton class="search-button" @click="search">搜索</HomeButton>
        </view>
        <view class="service-categories">
          <HomeButton v-for="item in localCategories" :key="item.title" class="service-category" @click="selectedCategory = item.title">
            <view :class="['category-icon', { selected: selectedCategory === item.title }]"><HomeIcon :name="item.icon" /></view>
            <text>{{ item.title }}</text>
          </HomeButton>
        </view>
        <view v-for="(item, index) in localItems" :key="item.title" class="service-card">
          <view :class="['service-art', 'local-art-' + index]"><HomeIcon :name="item.icon" /></view>
          <view class="service-copy">
            <text class="listing-title">{{ item.title }}</text>
            <text class="listing-description">{{ item.description }}</text>
            <text class="listing-meta">服务范围与价格以页面展示为准</text>
          </view>
          <HomeButton class="outline action" @click="notConnected('本地服务尚未接入')">查看服务</HomeButton>
        </view>
      </template>
    </scroll-view>

    <view class="tab-region">
      <view class="tabs">
        <HomeButton v-for="tab in tabs" :key="tab.label" :aria-current="tab.active ? 'page' : undefined" :class="['tab', { current: tab.active }]" @click="selectTab(tab)">
          <HomeIcon :name="tab.icon" /><text>{{ tab.label }}</text>
        </HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import { onLoad } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'

const props = defineProps({ mode: { type: String, required: true } })
const isFood = computed(() => props.mode === 'food')
const keyword = ref('')
const selectedCategory = ref('全部')
const foodCategories = ['全部', '汉堡', '咖啡', '轻食']
const foodIcons = { 全部: 'grid', 汉堡: 'food', 咖啡: 'gift', 轻食: 'store' }
const foodItems = [
  { title: '汉堡简餐', description: '汉堡 · 小食 · 饮品' },
  { title: '咖啡饮品', description: '咖啡 · 茶饮 · 轻食' },
  { title: '轻食沙拉', description: '沙拉 · 三明治 · 简餐' },
  { title: '面食小吃', description: '面食 · 小吃 · 简餐' },
]
const localCategories = [
  { title: '美食', icon: 'food' },
  { title: '到店服务', icon: 'store' },
  { title: '休闲娱乐', icon: 'video' },
  { title: '生活服务', icon: 'grid' },
]
const localItems = [
  { title: '餐饮美食', description: '中西简餐 · 特色美食', icon: 'food' },
  { title: '到店服务', description: '美发美甲 · 到店护理', icon: 'store' },
  { title: '休闲娱乐', description: '观影娱乐 · 运动休闲', icon: 'video' },
  { title: '生活服务', description: '家政保洁 · 家居服务', icon: 'grid' },
]
const tabs = computed(() => [
  { label: '首页', icon: 'home', path: 'home', active: !isFood.value },
  { label: '商城', icon: 'bag-muted', path: 'mall', active: isFood.value },
  { label: '视频', icon: 'video-muted', path: 'video' },
  { label: '任务', icon: 'task-muted', path: 'tasks' },
  { label: '我的', icon: 'user-muted', path: 'mine' },
])

onLoad(query => {
  if (typeof query?.q === 'string') keyword.value = query.q.slice(0, 80)
})

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}

function search() {
  notConnected(keyword.value.trim() ? '搜索服务尚未接入' : '请输入搜索关键词')
}

function notConnected(message) {
  uni.showToast({ title: message, icon: 'none' })
}

function selectTab(tab) {
  if (tab.active) return uni.reLaunch({ url: '/pages/home/index' })
  uni.redirectTo({ url: '/pages/' + tab.path + '/index' })
}
</script>

<style scoped>
.screen { height: 100vh; max-width: 600px; margin: 0 auto; padding-bottom: calc(56px + env(safe-area-inset-bottom, 0px)); box-sizing: border-box; background: #f7f6f5; }
.safe-top { padding-top: env(safe-area-inset-top, 0px); }
.top { height: calc(56px + env(safe-area-inset-top, 0px)); display: flex; align-items: center; justify-content: space-between; padding-right: 8px; padding-left: 8px; color: #fff; background: var(--brand); box-sizing: border-box; }
.top-icon { width: 48px; height: 48px; display: grid; place-items: center; }
.top-title { font-size: 18px; font-weight: 700; }
.page-scroll { height: calc(100vh - 112px - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px)); padding: 12px; box-sizing: border-box; }
.demo-note { margin-bottom: 10px; padding: 9px 10px; border-radius: 8px; color: #743b26; background: #fff0e8; font-size: 13px; line-height: 1.45; }
.search { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; padding-left: 12px; border-radius: 26px; color: #222; background: #fff; }
.search input { flex: 1; min-width: 0; min-height: 48px; font-size: 15px; }
.search-button, .red-button { display: flex; min-height: 48px; align-items: center; justify-content: center; padding: 0 15px; border-radius: 24px; color: #fff; background: var(--brand); }
.categories { margin: 2px 0 10px; white-space: nowrap; }
.categories button { display: inline-flex; min-height: 48px; align-items: center; gap: 6px; margin-right: 7px; padding: 0 13px; border-radius: 24px; color: #444; background: #fff; }
.categories .chosen { color: var(--brand); background: #fff0ed; font-weight: 700; }
.categories .chosen:first-child { color: #fff; background: var(--brand); }
.hero { display: flex; min-height: 126px; align-items: center; justify-content: space-between; margin-bottom: 12px; padding: 16px; border-radius: 14px; color: #fff; background: linear-gradient(110deg, #b51c19 0%, #e64833 62%, #f29a62 100%); box-sizing: border-box; }
.hero-title { display: block; margin-bottom: 7px; font-size: 21px; font-weight: 750; line-height: 1.25; }
.hero-art { width: 80px; height: 80px; display: grid; flex: none; place-items: center; border-radius: 50%; background: #ffffff30; }
.hero-art .home-icon { width: 44px; height: 44px; }
.section-heading { display: flex; min-height: 48px; align-items: center; gap: 8px; font-size: 17px; font-weight: 700; }
.listing-card, .service-card, .location-card { display: flex; align-items: center; gap: 10px; margin-bottom: 9px; padding: 9px; border-radius: 11px; background: #fff; box-shadow: 0 2px 10px #35140d0a; }
.illustration, .service-art { width: 86px; height: 82px; display: grid; flex: none; place-items: center; overflow: hidden; border-radius: 8px; background: linear-gradient(140deg, #ffe2cf, #f8b17a); }
.illustration .home-icon, .service-art .home-icon { width: 36px; height: 36px; }
.food-art-1 { background: linear-gradient(140deg, #f6e4ca, #b78150); }
.food-art-2 { background: linear-gradient(140deg, #d9e9cb, #94b17e); }
.food-art-3 { background: linear-gradient(140deg, #fae1ae, #e49c55); }
.listing-copy, .service-copy, .location-copy { min-width: 0; flex: 1; }
.listing-title, .listing-description, .listing-meta { display: block; overflow-wrap: anywhere; }
.listing-title { font-size: 15px; font-weight: 700; line-height: 1.35; }
.listing-description { margin-top: 3px; color: #595959; font-size: 13px; line-height: 1.4; }
.listing-meta { margin-top: 5px; color: #595959; font-size: 12px; line-height: 1.4; }
.outline { display: flex; min-height: 44px; align-items: center; justify-content: center; padding: 0 9px; border: 1px solid var(--brand); border-radius: 22px; color: var(--brand); font-size: 13px; white-space: nowrap; }
.action { flex: none; }
.location-card { min-height: 68px; padding: 10px; }
.location-card > .home-icon { width: 28px; height: 28px; flex: none; }
.location-action { min-height: 44px; padding: 0 10px; font-size: 13px; white-space: nowrap; }
.service-categories { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 7px; margin: 10px 0; }
.service-category { min-width: 0; min-height: 88px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; border-radius: 11px; background: #fff; font-size: 13px; }
.category-icon { width: 38px; height: 38px; display: grid; place-items: center; border-radius: 11px; background: #fff0ea; }
.category-icon.selected { background: #ffe1d9; }
.service-category:nth-child(2) .category-icon { background: #fff3df; }
.service-category:nth-child(3) .category-icon { background: #f0eaff; }
.service-category:nth-child(4) .category-icon { background: #e9f3ff; }
.service-art { width: 82px; height: 76px; background: linear-gradient(140deg, #f5d8b8, #c28a58); }
.local-art-1 { background: linear-gradient(140deg, #f8e9dc, #d6a77f); }
.local-art-2 { background: linear-gradient(140deg, #d9dcf4, #8e82c6); }
.local-art-3 { background: linear-gradient(140deg, #e7e6dc, #b9bb9b); }
.tab-region { position: fixed; z-index: 3; right: 0; bottom: 0; left: 0; padding-bottom: env(safe-area-inset-bottom, 0px); border-top: 1px solid #e4e0de; background: #fff; }
.tabs { display: grid; max-width: 600px; margin: 0 auto; grid-template-columns: repeat(5, minmax(0, 1fr)); }
.tab { min-width: 0; min-height: 56px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; padding: 4px 0; color: #595959; font-size: 12px; }
.tab.current { color: var(--brand); font-weight: 700; }
@media (max-width: 360px) {
  .page-scroll { padding: 10px; }
  .listing-card, .service-card { gap: 7px; padding: 7px; }
  .illustration, .service-art { width: 66px; height: 72px; }
  .listing-meta { font-size: 11px; }
  .action { padding: 0 6px; font-size: 12px; }
  .location-card { gap: 6px; padding: 8px; }
  .location-action { padding: 0 8px; font-size: 12px; }
  .service-category { font-size: 12px; }
}
</style>
