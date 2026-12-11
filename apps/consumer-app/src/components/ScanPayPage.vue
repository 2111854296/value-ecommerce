<template>
  <AppPageLayout class="sp-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="扫码支付"
        manual-back
        :back-icon="assetUrl('static/scan-pay/back.svg')"
        @back="back"
      />
    </template>

    <view class="sp-body">
        <view class="sp-card">
          <image
            class="sp-frame"
            :src="assetUrl('static/scan-pay/scan-frame.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
          <text class="sp-caption">相机权限及支付服务待接入</text>
        </view>

        <view class="sp-rules">
          <view class="sp-row">
            <view class="sp-icon-box">
              <image
                class="sp-icon"
                :src="assetUrl('static/scan-pay/payment-card.svg')"
                mode="aspectFit"
              />
            </view>
            <view class="sp-row-divider" aria-hidden="true" />
            <text class="sp-row-text">支付渠道待确认</text>
          </view>
          <view class="sp-row">
            <view class="sp-icon-box">
              <image
                class="sp-icon"
                :src="assetUrl('static/scan-pay/shield-check.svg')"
                mode="aspectFit"
              />
            </view>
            <view class="sp-row-divider" aria-hidden="true" />
            <text class="sp-row-text">交易授权与回调待确认</text>
          </view>
          <view class="sp-row">
            <view class="sp-icon-box">
              <image
                class="sp-icon"
                :src="assetUrl('static/scan-pay/warning.svg')"
                mode="aspectFit"
              />
            </view>
            <view class="sp-row-divider" aria-hidden="true" />
            <text class="sp-row-text">请勿使用真实付款码测试</text>
          </view>
        </view>

        <HomeButton class="sp-disabled" disabled aria-disabled="true">
          扫码功能待接入
        </HomeButton>

        <HomeButton class="sp-records" @click="openRecords">
          查看交易记录 ›
        </HomeButton>

        <HomeButton class="sp-records" @click="openScanDetail">
          扫码交易详情 ›
        </HomeButton>

        <view class="sp-hint">
          <image
            class="sp-hint-icon"
            :src="assetUrl('static/scan-pay/info.svg')"
            mode="aspectFit"
          />
          <text class="sp-hint-text">页面不会发起真实交易。扫码详情复用交易详情，不重发支付。</text>
        </view>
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
 * B6-02 扫码支付：设计稿为待接入预览。
 * 不请求摄像头、不读取付款码、不发起交易、不模拟支付成功。
 * B16-05：复用 B14-05 交易详情路由，仅扫码渠道展示。
 */
function openRecords() {
  uni.navigateTo({
    url: '/pages/transaction-records/index',
    fail: () => uni.showToast({ title: '交易记录尚未接通', icon: 'none' }),
  })
}

function openScanDetail() {
  uni.navigateTo({
    url: '/pages/transaction-detail/index?id=txn-scan-001&channel=scan',
    fail: () => uni.showToast({ title: '交易详情尚未接通', icon: 'none' }),
  })
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./scan-pay-page.css"></style>
