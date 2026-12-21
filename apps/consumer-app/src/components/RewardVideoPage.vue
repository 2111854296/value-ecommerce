<template>
  <AppPageLayout class="rv-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="激励视频"
        manual-back
        :back-icon="assetUrl('static/reward-video/back.svg')"
        @back="back"
      />
    </template>

    <view class="rv-body">
        <view class="rv-banner" aria-hidden="false">
          <image
            class="rv-banner-art"
            :src="assetUrl('static/reward-video/banner-art.svg')"
            mode="aspectFill"
          />
          <text class="rv-banner-caption">{{ realApi ? '正式激励视频尚未交付 · 不播放真实广告' : '演示预览 · 不播放真实激励广告' }}</text>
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
            <text class="rv-row-text">完整观看后可参与贡献值活动（规则待平台确认）</text>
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
            <text class="rv-row-text">本页不发放贡献值，不伪造成功到账</text>
          </view>
        </view>

        <AppListState
          v-if="realApi"
          kind="unavailable"
          title="激励视频尚未交付"
          description="有效观看与贡献值规则未确认；正式接口接入前不展示演示片单。"
        />
        <view v-else class="rv-list">
          <view v-for="clip in demoClips" :key="clip.id" class="rv-card">
            <image class="rv-cover" :src="assetUrl(clip.cover_url)" mode="aspectFill" />
            <view class="rv-card-copy">
              <text class="rv-card-title">{{ clip.title }}</text>
              <text class="rv-card-meta">{{ clip.duration_text }} · {{ clip.source }}</text>
              <HomeButton class="rv-watch" @click="previewWatch(clip)">
                预览样式
              </HomeButton>
            </view>
          </view>
        </view>

        <text v-if="!realApi" class="rv-demo-note">以上为界面演示样例；正式激励视频与奖励规则接入前不开放真实观看结算。</text>

        <HomeButton class="rv-records" @click="openRecords">
          观看记录 ›
        </HomeButton>
    </view>
  </AppPageLayout>
</template>

<script setup>
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { buildVideoList } from '../api/video-fixtures.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'

/**
 * B6-01 激励视频：客户演示展示样例卡片；不请求广告、不发放贡献值。
 */
const realApi = hasRealConsumerApi()
const demoClips = (buildVideoList({ page: 1, pageSize: 4 }).items || []).map((item) => ({
  id: item.id,
  title: item.title,
  source: item.source,
  duration_text: item.duration_text,
  cover_url: String(item.cover_url || '').replace(/^\//, ''),
}))

function previewWatch(clip) {
  uni.showToast({
    title: clip?.title ? `演示：${clip.title}` : '演示预览，不发放贡献值',
    icon: 'none',
  })
}

function openRecords() {
  uni.navigateTo({
    url: '/pages/reward-records/index',
    fail: () => uni.showToast({ title: '观看记录尚未接通', icon: 'none' }),
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}
</script>

<style scoped src="./reward-video-page.css"></style>
