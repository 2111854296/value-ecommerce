<template>
  <view class="su-page">
    <view class="su-chrome">
      <view class="su-nav">
        <HomeButton class="su-nav-btn" aria-label="返回" @click="back">
          <image class="su-nav-icon" :src="assetUrl('static/support/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="su-nav-title">客服中心</text>
        <view class="su-nav-spacer" />
      </view>

      <view class="su-banner">
        <view class="su-banner-copy">
          <text class="su-banner-title">客服中心</text>
          <text class="su-banner-sub">为您提供服务支持</text>
        </view>
        <image
          class="su-art"
          :src="assetUrl('static/support/support-illustration.svg')"
          mode="aspectFit"
          aria-hidden="true"
        />
      </view>
    </view>

    <scroll-view scroll-y class="su-scroll" :show-scrollbar="false">
      <view class="su-main">
        <view
          v-for="item in supportItems"
          :key="item.id"
          class="su-card"
          aria-disabled="true"
        >
          <view class="su-icon-bg">
            <image class="su-icon" :src="assetUrl(item.icon)" mode="aspectFit" />
          </view>
          <view class="su-copy">
            <text class="su-title">{{ item.title }}</text>
            <text class="su-sub">{{ item.subtitle }}</text>
          </view>
          <image
            class="su-chevron"
            :src="assetUrl('static/support/chevron.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
        </view>

        <HomeButton class="su-disabled" disabled aria-disabled="true">
          联系客服待接入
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
 * B7-03 客服中心：二级页，无底部 TabBar。
 * 设计稿为待接入预览；不自造客服渠道、工单流程或反馈规则，不模拟连接/提交成功。
 * 当前无已确认正式客服/工单接口，保持禁用态。
 */
const supportItems = [
  {
    id: 'online',
    title: '在线客服',
    subtitle: '服务渠道待接入',
    icon: 'static/support/headset.svg',
  },
  {
    id: 'ticket',
    title: '工单服务',
    subtitle: '服务渠道待接入',
    icon: 'static/support/work-order.svg',
  },
  {
    id: 'help',
    title: '帮助与反馈',
    subtitle: '内容待配置',
    icon: 'static/support/help.svg',
  },
]

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./support-page.css"></style>
