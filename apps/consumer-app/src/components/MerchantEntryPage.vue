<template>
  <AppPageLayout class="me-page" :show-tab-bar="false">
    <template #nav>
    <view class="me-chrome">
      <AppNavBar
        title="商家入驻"
        manual-back
        :back-icon="assetUrl('static/merchant-entry/back.svg')"
        @back="back"
      />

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
    </template>

    <view class="me-body">
        <view class="me-card">
          <view class="me-card-heading">
            <image
              class="me-heading-icon"
              :src="assetUrl('static/merchant-entry/store.svg')"
              mode="aspectFit"
            />
            <text class="me-heading-text">入驻准备（演示）</text>
          </view>

          <view
            v-for="item in infoRows"
            :key="item.label"
            class="me-row"
            @click="previewRow(item)"
          >
            <image class="me-row-icon" :src="assetUrl(item.icon)" mode="aspectFit" />
            <view class="me-row-copy">
              <text class="me-row-label">{{ item.label }}</text>
              <text class="me-row-desc">{{ item.desc }}</text>
            </view>
            <image
              class="me-arrow"
              :src="assetUrl('static/merchant-entry/chevron.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
          </view>
        </view>

        <text class="me-demo-note">以上为界面演示说明，不发起真实入驻申请；正式提交接口开放前保持关闭。</text>

        <HomeButton class="me-apply" disabled aria-disabled="true">
          演示预览 · 申请未开放
        </HomeButton>

        <HomeButton class="me-progress" @click="openProgress">
          查看入驻进度 ›
        </HomeButton>
    </view>
  </AppPageLayout>
</template>

<script setup>
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B7-01 商家入驻：客户演示展示准备项文案；不发起申请、不授予开店授权。
 */
const infoRows = [
  {
    label: '申请材料说明',
    desc: '营业执照、法人证件等示例清单',
    toast: '演示：材料清单样式，不上传真实证照',
    icon: 'static/merchant-entry/document.svg',
  },
  {
    label: '准入条件说明',
    desc: '品类、资质与经营范围示例',
    toast: '演示：准入条件说明，非正式审核标准',
    icon: 'static/merchant-entry/shield.svg',
  },
  {
    label: '审核流程说明',
    desc: '提交 → 初审 → 复核 → 结果通知',
    toast: '演示：流程说明，不代表已提交申请',
    icon: 'static/merchant-entry/layers.svg',
  },
]

function previewRow(item) {
  uni.showToast({ title: item?.toast || '演示预览', icon: 'none' })
}

function openProgress() {
  uni.navigateTo({
    url: '/pages/merchant-progress/index',
    fail: () => uni.showToast({ title: '入驻进度尚未接通', icon: 'none' }),
  })
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./merchant-entry-page.css"></style>
