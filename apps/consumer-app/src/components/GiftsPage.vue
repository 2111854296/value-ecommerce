<template>
  <view class="gf-page">
    <view class="gf-chrome">
      <view class="gf-nav">
        <HomeButton class="gf-nav-btn" aria-label="返回" @click="back">
          <image class="gf-nav-icon" :src="assetUrl('static/gifts/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="gf-nav-title">礼包专区</text>
        <view class="gf-nav-spacer" />
      </view>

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

    <scroll-view scroll-y class="gf-scroll" :show-scrollbar="false">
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
          <view
            v-for="item in visibleGifts"
            :key="item.id"
            class="gf-card"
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
          </view>
        </view>
        <view v-else class="gf-empty">当前分类暂无礼包</view>

        <HomeButton class="gf-claim" disabled aria-disabled="true">
          领取功能待接入
        </HomeButton>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B7-02 礼包专区：二级页，无底部 TabBar。
 * 设计稿为待接入预览；不自造礼包内容、领取条件、活动规则或奖励，不模拟领取成功。
 * 当前无已确认正式礼包接口，展示待配置占位并禁用领取。
 */
const tabs = [
  { id: 'all', label: '全部' },
  { id: 'other', label: '其他' },
]

/** 仅 UI 占位，非正式礼包目录 */
const pendingGifts = [
  {
    id: 'pending-1',
    title: '礼包内容待配置',
    subtitle: '活动规则待确认',
    art: 'static/gifts/gift-cream.svg',
    category: 'all',
  },
  {
    id: 'pending-2',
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

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./gifts-page.css"></style>
