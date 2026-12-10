<template>
  <view class="me-page">
    <view class="me-chrome">
      <view class="me-nav">
        <HomeButton class="me-nav-btn" aria-label="返回" @click="back">
          <image class="me-nav-icon" :src="assetUrl('static/merchant-entry/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="me-nav-title">商家入驻</text>
        <view class="me-nav-spacer" />
      </view>

      <view class="me-banner">
        <view class="me-wave" aria-hidden="true" />
        <text class="me-banner-title">商家入驻申请</text>
        <image
          class="me-art"
          :src="assetUrl('static/merchant-entry/storefront.svg')"
          mode="aspectFit"
          aria-hidden="true"
        />
      </view>
    </view>

    <scroll-view scroll-y class="me-scroll" :show-scrollbar="false">
      <view class="me-body">
        <view class="me-card">
          <view class="me-card-heading">
            <image
              class="me-heading-icon"
              :src="assetUrl('static/merchant-entry/store.svg')"
              mode="aspectFit"
            />
            <text class="me-heading-text">入驻信息待确认</text>
          </view>

          <view
            v-for="item in infoRows"
            :key="item.label"
            class="me-row"
            aria-disabled="true"
          >
            <image class="me-row-icon" :src="assetUrl(item.icon)" mode="aspectFit" />
            <text class="me-row-label">{{ item.label }}</text>
            <image
              class="me-arrow"
              :src="assetUrl('static/merchant-entry/chevron.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
          </view>
        </view>

        <HomeButton class="me-apply" disabled aria-disabled="true">
          申请功能待接入
        </HomeButton>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B7-01 商家入驻：二级页，无底部 TabBar。
 * 设计稿为待接入预览；不自行定义申请材料、准入条件、审核规则，不发起申请。
 * 当前无已确认正式入驻提交接口，保持禁用态。
 */
const infoRows = [
  { label: '申请材料待确认', icon: 'static/merchant-entry/document.svg' },
  { label: '准入条件待确认', icon: 'static/merchant-entry/shield.svg' },
  { label: '审核流程待确认', icon: 'static/merchant-entry/layers.svg' },
]

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./merchant-entry-page.css"></style>
