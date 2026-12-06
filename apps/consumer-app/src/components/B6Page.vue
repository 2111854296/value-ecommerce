<template>
  <view class="screen">
    <view class="top safe-top">
      <HomeButton class="top-icon" aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <text class="top-title">{{ isReward ? '激励视频' : '扫码支付' }}</text>
      <view class="top-icon" />
    </view>

    <scroll-view scroll-y class="page-scroll">
      <view class="demo-note">功能预览 · 激励及支付服务待接入</view>

      <template v-if="isReward">
        <view class="video-preview">
          <view class="video-art"><HomeIcon name="video" /></view>
          <text class="preview-title">视频内容待接入</text>
        </view>
        <view class="info-card">
          <view class="info-row">
            <view class="info-icon"><HomeIcon name="video" /></view>
            <text>有效观看条件待确认</text>
          </view>
          <view class="info-row">
            <view class="info-icon"><HomeIcon name="coin" /></view>
            <text>贡献值规则待平台确认</text>
          </view>
        </view>
        <view class="notice"><HomeIcon name="bell" /><text>视频服务接入后展示可参与内容。</text></view>
        <HomeButton class="disabled-action" disabled>观看功能待接入</HomeButton>
      </template>

      <template v-else>
        <view class="scanner-card">
          <view class="viewfinder" aria-hidden="true">
            <view class="finder-corners"><i /><i /><i /><i /></view>
            <HomeIcon name="qr" />
          </view>
          <text>相机权限及支付服务待接入</text>
        </view>
        <view class="info-card payment-info">
          <view class="info-row">
            <view class="info-icon"><HomeIcon name="cart" /></view>
            <text>支付渠道待确认</text>
          </view>
          <view class="info-row">
            <view class="info-icon"><HomeIcon name="store" /></view>
            <text>交易授权与回调待确认</text>
          </view>
          <view class="info-row">
            <view class="info-icon warning"><HomeIcon name="bell" /></view>
            <text>请勿使用真实付款码测试</text>
          </view>
        </view>
        <HomeButton class="disabled-action" disabled>扫码功能待接入</HomeButton>
        <view class="transaction-note"><HomeIcon name="bell" /><text>页面不会发起真实交易。</text></view>
      </template>
    </scroll-view>

    <view class="tab-region">
      <view class="tabs">
        <HomeButton v-for="tab in tabs" :key="tab.label" :aria-current="tab.label === '首页' ? 'page' : undefined" :class="['tab', { current: tab.label === '首页' }]" @click="selectTab(tab)">
          <HomeIcon :name="tab.icon" /><text>{{ tab.label }}</text>
        </HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed } from 'vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'

const props = defineProps({ mode: { type: String, required: true } })
const isReward = computed(() => props.mode === 'reward')
const tabs = [
  { label: '首页', icon: 'home', path: 'home' },
  { label: '商城', icon: 'bag-muted', path: 'mall' },
  { label: '视频', icon: 'video-muted', path: 'video' },
  { label: '任务', icon: 'task-muted', path: 'tasks' },
  { label: '我的', icon: 'user-muted', path: 'mine' },
]

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}

function selectTab(tab) {
  if (tab.path === 'home') return uni.reLaunch({ url: '/pages/home/index' })
  uni.redirectTo({ url: '/pages/' + tab.path + '/index' })
}
</script>

<style scoped>
.screen { height: 100vh; max-width: 600px; margin: 0 auto; padding-bottom: calc(56px + env(safe-area-inset-bottom, 0px)); box-sizing: border-box; background: #f7f6f5; }
.safe-top { padding-top: env(safe-area-inset-top, 0px); }
.top { height: calc(56px + env(safe-area-inset-top, 0px)); display: flex; align-items: center; justify-content: space-between; padding: 0 8px 0; color: #fff; background: var(--brand); box-sizing: border-box; }
.top-icon { width: 48px; height: 48px; display: grid; place-items: center; }
.top-title { font-size: 18px; font-weight: 700; }
.page-scroll { height: calc(100vh - 112px - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px)); padding: 12px; box-sizing: border-box; }
.demo-note { margin-bottom: 10px; padding: 9px 10px; border-radius: 8px; color: #743b26; background: #fff0e8; font-size: 13px; line-height: 1.45; }
.video-preview { min-height: 244px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; overflow: hidden; border-radius: 14px; color: #fff; background: linear-gradient(145deg, #f5b39a 0%, #f58b68 60%, #e7674c 100%); }
.video-art { width: 112px; height: 112px; display: grid; place-items: center; border-radius: 24px; color: #fff; background: #bd432d; box-shadow: 0 10px 24px #8c382a30; }
.video-art .home-icon { width: 54px; height: 54px; }
.preview-title { font-size: 17px; font-weight: 700; }
.info-card { margin-top: 12px; padding: 4px 14px; border-radius: 12px; background: #fff; }
.info-row { display: flex; min-height: 64px; align-items: center; gap: 12px; border-bottom: 1px solid #eee9e6; color: #222; font-size: 15px; font-weight: 600; }
.info-row:last-child { border-bottom: 0; }
.info-icon { width: 42px; height: 42px; display: grid; flex: none; place-items: center; border-radius: 11px; background: #fff0ed; }
.info-icon.warning { background: #fff3e5; }
.notice, .transaction-note { display: flex; min-height: 48px; align-items: center; gap: 8px; margin: 12px 2px 8px; padding: 0 10px; border-radius: 8px; color: #595959; background: #f0efed; font-size: 13px; }
.notice .home-icon, .transaction-note .home-icon { width: 20px; height: 20px; }
.disabled-action { display: flex; width: 100%; min-height: 54px; align-items: center; justify-content: center; margin: 12px 0; border-radius: 28px; color: #707070; background: #e5e4e3; font-size: 16px; font-weight: 700; }
.disabled-action[disabled] { opacity: 1; }
.scanner-card { min-height: 300px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 20px; padding: 16px; border-radius: 14px; color: #595959; background: #fff; text-align: center; font-size: 15px; font-weight: 650; }
.viewfinder { position: relative; width: min(68vw, 242px); aspect-ratio: 1; display: grid; place-items: center; border-radius: 14px; background: #faf9f8; }
.viewfinder > .home-icon { width: 76px; height: 76px; opacity: .56; }
.finder-corners { position: absolute; inset: 24px; }
.finder-corners i { position: absolute; width: 32px; height: 32px; border-color: #777; border-style: solid; }
.finder-corners i:nth-child(1) { top: 0; left: 0; border-width: 4px 0 0 4px; border-radius: 8px 0 0; }
.finder-corners i:nth-child(2) { top: 0; right: 0; border-width: 4px 4px 0 0; border-radius: 0 8px 0 0; }
.finder-corners i:nth-child(3) { bottom: 0; left: 0; border-width: 0 0 4px 4px; border-radius: 0 0 0 8px; }
.finder-corners i:nth-child(4) { right: 0; bottom: 0; border-width: 0 4px 4px 0; border-radius: 0 0 8px; }
.payment-info { margin-top: 12px; }
.payment-info .info-row { min-height: 58px; font-size: 14px; }
.transaction-note { justify-content: center; margin-top: 2px; background: transparent; }
.tab-region { position: fixed; z-index: 3; right: 0; bottom: 0; left: 0; padding-bottom: env(safe-area-inset-bottom, 0px); border-top: 1px solid #e4e0de; background: #fff; }
.tabs { display: grid; max-width: 600px; margin: 0 auto; grid-template-columns: repeat(5, minmax(0, 1fr)); }
.tab { min-width: 0; min-height: 56px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; padding: 4px 0; color: #595959; font-size: 12px; }
.tab.current { color: var(--brand); font-weight: 700; }
@media (max-width: 360px) {
  .page-scroll { padding: 10px; }
  .video-preview { min-height: 210px; }
  .scanner-card { min-height: 264px; }
  .payment-info .info-row { gap: 8px; font-size: 13px; }
}
</style>
