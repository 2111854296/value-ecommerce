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

        <view v-if="visibleGifts.length" class="gf-list">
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
        <view v-else class="gf-empty">当前分类暂无礼包</view>

        <HomeButton class="gf-claim" disabled aria-disabled="true">
          领取功能待接入
        </HomeButton>

        <HomeButton class="gf-records" @click="openRecords">
          我的礼包记录 ›
        </HomeButton>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B7-02 礼包专区：二级页，无底部 TabBar。
 * 设计稿为待接入预览；不自造礼包内容、领取条件、活动规则或奖励，不模拟领取成功。
 * B16-06/07 接通详情与记录入口；领取保持禁用。
 */
const tabs = [
  { id: 'all', label: '全部' },
  { id: 'other', label: '其他' },
]

/** 仅 UI 占位，非正式礼包目录 */
const pendingGifts = [
  {
    id: 'gift-pending-1',
    title: '礼包内容待配置',
    subtitle: '活动规则待确认',
    art: 'static/gifts/gift-cream.svg',
    category: 'all',
  },
  {
    id: 'gift-pending-2',
    title: '礼包内容待配置',
    subtitle: '活动规则待确认',
    art: 'static/gifts/gift-red.svg',
    category: 'all',
  },
]

const activeTab = ref('all')

const visibleGifts = computed(() => {
  if (activeTab.value === 'all') return pendingGifts
  // 「其他」尚无真实分类数据，不编造礼包
  return []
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
