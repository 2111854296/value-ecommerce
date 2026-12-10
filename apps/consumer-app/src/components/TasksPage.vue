<template>
  <view class="tasks-page">
    <view class="tasks-hero">
      <view class="tasks-brand">
        <view class="tasks-brand-left">
          <image
            class="tasks-brand-logo"
            :src="assetUrl('static/home/brand-logo.png')"
            mode="aspectFit"
            aria-hidden="true"
          />
          <view class="tasks-brand-copy">
            <text class="tasks-brand-title">价值电商</text>
            <text class="tasks-brand-sub">消费创造价值·让生活更美好</text>
          </view>
        </view>
        <HomeButton class="tasks-bell" aria-label="消息" @click="toast('消息服务尚未接入')">
          <view class="tasks-bell-icon"><HomeIcon name="bell-white" inherit-size /></view>
        </HomeButton>
      </view>

      <view class="tasks-banner">
        <text class="tasks-banner-title">每日任务</text>
        <text class="tasks-banner-sub">完成任务获得贡献值</text>
        <image
          class="tasks-hero-art"
          :src="assetUrl('static/tasks/task-illustration-reference.png')"
          mode="aspectFit"
          aria-hidden="true"
        />
      </view>

      <view class="tasks-clouds" aria-hidden="true">
        <view class="tasks-cloud tasks-cloud-a" />
        <view class="tasks-cloud tasks-cloud-b" />
        <view class="tasks-cloud tasks-cloud-c" />
        <view class="tasks-cloud tasks-cloud-d" />
      </view>
    </view>

    <view class="tasks-panel">
      <view class="tasks-segment" role="tablist" aria-label="任务状态">
        <HomeButton
          class="tasks-seg-btn"
          :class="{ 'is-active': tab === 'pending' }"
          role="tab"
          :aria-selected="tab === 'pending'"
          @click="tab = 'pending'"
        >
          待完成
        </HomeButton>
        <HomeButton
          class="tasks-seg-btn"
          :class="{ 'is-active': tab === 'done' }"
          role="tab"
          :aria-selected="tab === 'done'"
          @click="tab = 'done'"
        >
          已完成
        </HomeButton>
      </view>

      <view v-if="tab === 'done'" class="tasks-empty">
        <text class="tasks-empty-title">暂无已完成任务</text>
        <text class="tasks-empty-desc">接入任务服务后会在这里展示完成记录</text>
      </view>

      <view v-else class="tasks-list">
        <view v-for="item in openTasks" :key="item.key" class="tasks-row">
          <view class="tasks-row-icon"><HomeIcon :name="item.icon" inherit-size /></view>
          <view class="tasks-row-copy">
            <text class="tasks-row-title">{{ item.title }}</text>
            <text class="tasks-row-desc">{{ item.desc }}</text>
          </view>
          <HomeButton class="tasks-go" @click="goTask">去完成</HomeButton>
        </view>
      </view>

      <view class="tasks-tip">
        <view class="tasks-tip-icon"><HomeIcon name="info" inherit-size /></view>
        <text class="tasks-tip-text">温馨提示：具体任务以页面实际显示为准。</text>
      </view>
    </view>

    <AppTabBar current="tasks" />
  </view>
</template>

<script setup>
import { ref } from 'vue'
import AppTabBar from './AppTabBar.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { assetUrl } from '../utils/assets.js'

const tab = ref('pending')

const openTasks = [
  {
    key: 'signin',
    title: '每日签到',
    desc: '登录完成每日签到',
    icon: 'task-check',
  },
  {
    key: 'video',
    title: '观看短视频',
    desc: '观看指定视频内容',
    icon: 'task-play',
  },
  {
    key: 'browse',
    title: '浏览商品',
    desc: '浏览推荐商品页面',
    icon: 'task-browse',
  },
  {
    key: 'follow',
    title: '关注店铺',
    desc: '关注感兴趣的店铺',
    icon: 'task-follow',
  },
]

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function goTask() {
  toast('任务服务尚未接入')
}
</script>

<style scoped src="./tasks-page.css"></style>
