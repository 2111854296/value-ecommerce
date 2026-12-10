<template>
  <view class="rv-page">
    <view class="rv-chrome">
      <view class="rv-nav">
        <HomeButton class="rv-nav-btn" aria-label="返回" @click="back">
          <image class="rv-nav-icon" :src="assetUrl('static/reward-video/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="rv-nav-title">激励视频</text>
        <view class="rv-nav-spacer" />
      </view>
    </view>

    <scroll-view scroll-y class="rv-scroll" :show-scrollbar="false">
      <view class="rv-body">
        <view class="rv-banner" aria-hidden="false">
          <image
            class="rv-banner-art"
            :src="assetUrl('static/reward-video/banner-art.svg')"
            mode="aspectFill"
          />
          <text class="rv-banner-caption">视频内容待接入</text>
        </view>

        <view class="rv-rules">
          <view class="rv-row">
            <view class="rv-icon-box">
              <image
                class="rv-icon"
                :src="assetUrl('static/reward-video/rule-video.svg')"
                mode="aspectFit"
              />
            </view>
            <view class="rv-divider" aria-hidden="true" />
            <text class="rv-row-text">有效观看条件待确认</text>
          </view>
          <view class="rv-row">
            <view class="rv-icon-box">
              <image
                class="rv-icon"
                :src="assetUrl('static/reward-video/points.svg')"
                mode="aspectFit"
              />
            </view>
            <view class="rv-divider" aria-hidden="true" />
            <text class="rv-row-text">贡献值规则待平台确认</text>
          </view>
        </view>

        <view class="rv-hint">
          <image
            class="rv-hint-icon"
            :src="assetUrl('static/reward-video/info.svg')"
            mode="aspectFit"
          />
          <text class="rv-hint-text">视频服务接入后展示可参与内容。</text>
        </view>

        <HomeButton class="rv-disabled" disabled aria-disabled="true">
          观看功能待接入
        </HomeButton>
      </view>
    </scroll-view>

    <AppTabBar current="home" />
  </view>
</template>

<script setup>
import AppTabBar from './AppTabBar.vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'

/**
 * B6-01 激励视频：设计稿为待接入预览。
 * 不请求广告、不播放激励视频、不发放贡献值、不自造观看规则。
 * 若后续带入 id/src 查询参数，仍保持禁用态，直至正式业务规则确认。
 */
function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}
</script>

<style scoped src="./reward-video-page.css"></style>
