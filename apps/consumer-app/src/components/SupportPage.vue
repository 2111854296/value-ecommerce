<template>
  <AppPageLayout class="su-page" :show-tab-bar="false">
    <template #nav>
    <view class="su-chrome">
      <AppNavBar
        title="客服中心"
        manual-back
        :back-icon="assetUrl('static/support/back.svg')"
        @back="back"
      />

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
    </template>

    <view class="su-main">
        <HomeButton
          v-for="item in supportItems"
          :key="item.id"
          class="su-card"
          :class="{ 'is-disabled': !item.available }"
          :aria-disabled="!item.available"
          :disabled="!item.available"
          @click="openItem(item)"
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
        </HomeButton>

        <text class="su-demo-note">在线会话为演示入口，不代表正式客服在线；正式渠道接入前不承诺即时回复。</text>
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
 * B7-03 客服中心：二级页，无底部 TabBar。
 * 在线客服/工单仍待接入；帮助入口接通 B13-02 常见问题列表，不另建客服首页。
 */
const supportItems = [
  {
    id: 'online',
    title: '在线客服',
    subtitle: '演示会话入口',
    icon: 'static/support/headset.svg',
    available: true,
    path: '/pages/message-chats/index',
    message: '',
  },
  {
    id: 'ticket',
    title: '售后进度',
    subtitle: '查看演示售后记录',
    icon: 'static/support/work-order.svg',
    available: true,
    path: '/pages/after-sales-records/index',
    message: '',
  },
  {
    id: 'help',
    title: '常见问题',
    subtitle: '帮助中心',
    icon: 'static/support/help.svg',
    available: true,
    path: '/pages/faq/index',
    message: '',
  },
  {
    id: 'feedback',
    title: '意见反馈',
    subtitle: '提交建议与问题',
    icon: 'static/support/work-order.svg',
    available: true,
    path: '/pages/feedback/index',
    message: '',
  },
]

function openItem(item) {
  if (!item?.available || !item?.path) {
    uni.showToast({ title: item?.message || '服务渠道待接入', icon: 'none' })
    return
  }
  uni.navigateTo({
    url: item.path,
    fail: () => uni.showToast({ title: item.message || '入口尚未接通', icon: 'none' }),
  })
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}
</script>

<style scoped src="./support-page.css"></style>
