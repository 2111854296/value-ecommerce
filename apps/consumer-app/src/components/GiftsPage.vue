<template>
  <AppPageLayout class="gf-page" :show-tab-bar="false">
    <template #nav>
    <view class="gf-chrome">
      <AppNavBar
        title="礼包专区"
        manual-back
        :back-icon="assetUrl('static/gifts/back.svg')"
        @back="back"
      />

      <view class="gf-banner">
        <view class="gf-wave" aria-hidden="true" />
        <view class="gf-banner-copy">
          <text class="gf-banner-title">礼包专区</text>
          <text class="gf-banner-sub">优选礼包 · 精心呈现</text>
        </view>
        <image
          class="gf-banner-art"
          :src="assetUrl('static/gifts/gift-banner.svg')"
          mode="aspectFit"
          aria-hidden="true"
        />
      </view>
    </view>
    </template>

    <view class="gf-body">
        <view class="gf-tabs">
          <HomeButton
            v-for="tab in tabs"
            :key="tab.id"
            class="gf-tab"
            :class="{ active: activeTab === tab.id }"
            @click="activeTab = tab.id"
          >
            {{ tab.label }}
          </HomeButton>
        </view>

        <AppListState
          v-if="realApi"
          kind="unavailable"
          title="礼包目录尚未交付"
          description="资格、领取与购买规则未确认；正式接口接入前不展示演示礼包。"
        />
        <view v-else-if="visibleGifts.length" class="gf-list">
          <HomeButton
            v-for="item in visibleGifts"
            :key="item.id"
            class="gf-card"
            @click="openDetail(item)"
          >
            <view class="gf-picture">
              <image
                class="gf-picture-img"
                :src="assetUrl(item.art)"
                mode="aspectFit"
              />
            </view>
            <view class="gf-copy">
              <text class="gf-title">{{ item.title }}</text>
              <text class="gf-subtitle">{{ item.subtitle }}</text>
            </view>
          </HomeButton>
        </view>
        <view v-else-if="!realApi" class="gf-empty">当前分类暂无礼包</view>

        <text v-if="!realApi" class="gf-demo-note">以上为界面演示样例，非正式可领活动；领取入口保持关闭。</text>

        <HomeButton class="gf-claim" disabled aria-disabled="true">
          {{ realApi ? '领取未开放' : '演示预览 · 领取未开放' }}
        </HomeButton>

        <HomeButton class="gf-records" @click="openRecords">
          我的礼包记录 ›
        </HomeButton>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B7-02 礼包专区：二级页，无底部 TabBar。
 * 客户演示用静态样例；领取保持禁用，不模拟领取成功/到账。
 */
const tabs = [
  { id: 'all', label: '全部' },
  { id: 'new', label: '新人' },
  { id: 'vip', label: '会员' },
]

/** 客户看样式的演示礼包；非正式活动目录 */
const demoGifts = [
  {
    id: 'gift-demo-fresh',
    title: '生鲜尝鲜礼包',
    subtitle: '含苹果示例 · 演示预览',
    art: 'static/gifts/gift-cream.svg',
    category: 'new',
  },
  {
    id: 'gift-demo-daily',
    title: '日用清洁礼包',
    subtitle: '洗衣液示例 · 演示预览',
    art: 'static/gifts/gift-red.svg',
    category: 'vip',
  },
  {
    id: 'gift-demo-home',
    title: '居家舒适礼包',
    subtitle: '毛巾示例 · 演示预览',
    art: 'static/gifts/gift-cream.svg',
    category: 'all',
  },
]

const activeTab = ref('all')
const realApi = hasRealConsumerApi()

const visibleGifts = computed(() => {
  if (realApi) return []
  if (activeTab.value === 'all') return demoGifts
  return demoGifts.filter((item) => item.category === activeTab.value || item.category === 'all')
})

function openDetail(item) {
  if (!item?.id) return
  uni.navigateTo({
    url: `/pages/gift-detail/index?id=${encodeURIComponent(item.id)}`,
    fail: () => uni.showToast({ title: '礼包详情尚未接通', icon: 'none' }),
  })
}

function openRecords() {
  uni.navigateTo({
    url: '/pages/gift-records/index',
    fail: () => uni.showToast({ title: '礼包记录尚未接通', icon: 'none' }),
  })
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./gifts-page.css"></style>
