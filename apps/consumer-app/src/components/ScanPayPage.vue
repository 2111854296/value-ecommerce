<template>
  <view class="sp-page">
    <view class="sp-chrome">
      <view class="sp-nav">
        <HomeButton class="sp-nav-btn" aria-label="返回" @click="back">
          <image class="sp-nav-icon" :src="assetUrl('static/scan-pay/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="sp-nav-title">扫码支付</text>
        <view class="sp-nav-spacer" />
      </view>
    </view>

    <scroll-view scroll-y class="sp-scroll" :show-scrollbar="false">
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

        <view class="sp-hint">
          <image
            class="sp-hint-icon"
            :src="assetUrl('static/scan-pay/info.svg')"
            mode="aspectFit"
          />
          <text class="sp-hint-text">页面不会发起真实交易。</text>
        </view>
      </view>
    </scroll-view>

    <!-- 非五栏路由：按现有二级页规范继承首页选中，复用 Global-TabBar-V2 -->
    <AppTabBar current="home" />
  </view>
</template>

<script setup>
import AppTabBar from './AppTabBar.vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B6-02 扫码支付：设计稿为待接入预览。
 * 不请求摄像头、不读取付款码、不发起交易、不模拟支付成功。
 * 项目当前无已确认正式扫码支付业务，保持禁用态。
 */
function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./scan-pay-page.css"></style>
