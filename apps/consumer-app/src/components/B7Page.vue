<template>
  <view class="screen">
    <view class="top safe-top">
      <HomeButton class="top-icon" aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <text class="top-title">{{ titles[mode] }}</text>
      <view class="top-icon" />
    </view>

    <scroll-view scroll-y class="page-scroll">
      <view class="demo-note">功能预览 · 具体服务规则与内容待确认</view>

      <template v-if="mode === 'merchant'">
        <view class="hero merchant-hero">
          <view class="hero-copy"><text class="hero-title">商家入驻申请</text><text>申请条件及流程待平台确认</text></view>
          <view class="hero-art"><HomeIcon name="store" /></view>
        </view>
        <view class="card">
          <view class="card-heading"><view class="heading-icon"><HomeIcon name="store" /></view><text>入驻信息待确认</text></view>
          <view v-for="item in merchantItems" :key="item" class="list-row">
            <HomeIcon :name="item === '申请材料待确认' ? 'clip' : item === '准入条件待确认' ? 'coin' : 'task'" />
            <text>{{ item }}</text>
            <HomeIcon class="chevron" name="next" />
          </view>
        </view>
        <HomeButton class="disabled-action" disabled>申请功能待接入</HomeButton>
      </template>

      <template v-else-if="mode === 'gifts'">
        <view class="hero gift-hero">
          <view class="hero-copy"><text class="hero-title">礼包专区</text><text>礼包内容与活动规则待配置</text></view>
          <view class="hero-art"><HomeIcon name="gift" /></view>
        </view>
        <view class="gift-list">
          <view v-for="item in giftItems" :key="item" class="gift-card">
            <view class="gift-art"><HomeIcon name="gift" /></view>
            <view class="gift-copy"><text class="gift-title">礼包内容待配置</text><text class="gift-description">{{ item }}</text></view>
            <HomeIcon class="chevron" name="next" />
          </view>
        </view>
        <HomeButton class="disabled-action" disabled>领取功能待接入</HomeButton>
      </template>

      <template v-else>
        <view class="hero support-hero">
          <view class="hero-copy"><text class="hero-title">客服中心</text><text>服务渠道待接入</text></view>
          <view class="hero-art"><HomeIcon name="headset" /></view>
        </view>
        <view class="support-list">
          <view v-for="item in supportItems" :key="item.title" class="support-card">
            <view class="support-icon"><HomeIcon :name="item.icon" /></view>
            <view class="support-copy"><text class="support-title">{{ item.title }}</text><text class="support-status">{{ item.status }}</text></view>
            <HomeIcon class="chevron" name="next" />
          </view>
        </view>
        <HomeButton class="disabled-action" disabled>联系客服待接入</HomeButton>
      </template>
    </scroll-view>

    <AppTabBar current="home" />
  </view>
</template>

<script setup>
import AppTabBar from './AppTabBar.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'

defineProps({ mode: { type: String, required: true } })
const titles = { merchant: '商家入驻', gifts: '礼包专区', support: '客服中心' }
const merchantItems = ['申请材料待确认', '准入条件待确认', '审核流程待确认']
const giftItems = ['活动规则待确认', '领取条件待确认']
const supportItems = [
  { title: '在线客服', status: '服务渠道待接入', icon: 'headset' },
  { title: '工单服务', status: '服务渠道待接入', icon: 'task' },
  { title: '帮助与反馈', status: '内容待配置', icon: 'bell' },
]

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}
</script>

<style scoped>
.screen { --or: calc(min(100vw, 600px) / 750); height: 100vh; max-width: 600px; margin: 0 auto; padding-bottom: calc(var(--or) * 113 + env(safe-area-inset-bottom, 0px)); box-sizing: border-box; background: #f7f6f5; }
.safe-top { padding-top: env(safe-area-inset-top, 0px); }
.top { height: calc(56px + env(safe-area-inset-top, 0px)); display: flex; align-items: center; justify-content: space-between; padding: 0 8px; color: #fff; background: var(--brand); box-sizing: border-box; }
.top-icon { width: 48px; height: 48px; display: grid; place-items: center; }
.top-title { font-size: 18px; font-weight: 700; }
.page-scroll { height: calc(100vh - 112px - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px)); padding: 12px; box-sizing: border-box; }
.demo-note { margin-bottom: 10px; padding: 9px 10px; border-radius: 8px; color: #743b26; background: #fff0e8; font-size: 13px; line-height: 1.45; }
.hero { min-height: 148px; display: flex; align-items: center; justify-content: space-between; gap: 10px; overflow: hidden; margin-bottom: 12px; padding: 18px; border-radius: 14px; color: #fff; box-sizing: border-box; }
.merchant-hero { background: linear-gradient(125deg, #a71916, #e84a36 70%, #f5a16c); }
.gift-hero { background: linear-gradient(125deg, #9e211b, #e85638 68%, #f6bf75); }
.support-hero { background: linear-gradient(125deg, #a71916, #e95039 68%, #f2a878); }
.hero-copy { min-width: 0; display: flex; flex-direction: column; gap: 8px; }
.hero-title { font-size: 22px; font-weight: 750; line-height: 1.25; }
.hero-art { width: 78px; height: 78px; display: grid; flex: none; place-items: center; border-radius: 50%; background: #ffffff30; }
.hero-art .home-icon { width: 42px; height: 42px; }
.card { padding: 12px; border-radius: 12px; background: #fff; }
.card-heading { min-height: 62px; display: flex; align-items: center; gap: 10px; padding: 0 10px; border-radius: 10px; color: #222; background: #fff0ed; font-size: 16px; font-weight: 700; }
.heading-icon, .support-icon { width: 44px; height: 44px; display: grid; flex: none; place-items: center; border-radius: 10px; background: #fff0ed; }
.list-row { min-height: 56px; display: flex; align-items: center; gap: 10px; border-bottom: 1px solid #eee9e6; color: #222; font-size: 14px; }
.list-row:last-child { border-bottom: 0; }
.list-row > .home-icon:first-child { width: 22px; height: 22px; }
.chevron { width: 14px; height: 14px; margin-left: auto; transform: rotate(180deg); }
.disabled-action { display: flex; width: 100%; min-height: 54px; align-items: center; justify-content: center; margin: 14px 0; border-radius: 28px; color: #707070; background: #e5e4e3; font-size: 16px; font-weight: 700; }
.disabled-action[disabled] { opacity: 1; }
.gift-list, .support-list { display: grid; gap: 10px; }
.gift-card, .support-card { min-height: 108px; display: flex; align-items: center; gap: 12px; padding: 10px; border-radius: 12px; background: #fff; }
.gift-art { width: 86px; height: 86px; display: grid; flex: none; place-items: center; border-radius: 10px; color: #b93224; background: linear-gradient(145deg, #fff0ea, #ffd2b5); }
.gift-art .home-icon { width: 42px; height: 42px; }
.gift-copy, .support-copy { min-width: 0; flex: 1; }
.gift-title, .gift-description, .support-title, .support-status { display: block; overflow-wrap: anywhere; }
.gift-title, .support-title { font-size: 15px; font-weight: 700; }
.gift-description, .support-status { margin-top: 5px; color: #595959; font-size: 13px; line-height: 1.4; }
.support-card { min-height: 78px; }
.support-icon .home-icon { width: 25px; height: 25px; }
@media (max-width: 360px) {
  .page-scroll { padding: 10px; }
  .hero { min-height: 132px; padding: 14px; }
  .hero-title { font-size: 20px; }
  .gift-art { width: 70px; height: 76px; }
}
</style>
