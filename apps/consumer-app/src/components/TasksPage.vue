<template>
  <AppPageLayout
    class="tasks-page"
    show-tab-bar
    tab-current="tasks"
  >
    <template #nav>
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
          <HomeButton class="tasks-bell" aria-label="消息" @click="goMessages">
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
    </template>

    <template #sticky>
      <view class="tasks-segment-bar">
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
      </view>
    </template>

    <view class="tasks-body">
      <AppListState
        v-if="tab === 'done'"
        kind="empty"
        title="暂无已完成任务"
        description="正式完成以服务端核验为准；可查看提交记录"
        action-label="查看完成记录"
        @action="goRecords"
      />

      <view v-else class="tasks-list">
        <view v-for="item in openTasks" :key="item.key" class="tasks-row">
          <view class="tasks-row-icon"><HomeIcon :name="item.icon" inherit-size /></view>
          <view class="tasks-row-copy">
            <text class="tasks-row-title">{{ item.title }}</text>
            <text class="tasks-row-desc">{{ item.desc }}</text>
          </view>
          <HomeButton class="tasks-go" @click="goTask(item)">去完成</HomeButton>
        </view>
      </view>

      <HomeButton class="tasks-records-entry" @click="goRecords">任务完成记录 ›</HomeButton>

      <view class="tasks-tip">
        <view class="tasks-tip-icon"><HomeIcon name="info" inherit-size /></view>
        <text class="tasks-tip-text">温馨提示：具体任务以页面实际显示为准；提交不等于完成或奖励到账。</text>
      </view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { ref } from 'vue'
import AppPageLayout from './AppPageLayout.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { assetUrl } from '../utils/assets.js'

const tab = ref('pending')

const openTasks = [
  {
    key: 'signin',
    taskId: 'task-signin',
    title: '每日签到',
    desc: '登录完成每日签到',
    icon: 'task-check',
  },
  {
    key: 'video',
    taskId: 'task-video',
    title: '观看短视频',
    desc: '观看指定视频内容',
    icon: 'task-play',
  },
  {
    key: 'browse',
    taskId: 'task-browse',
    title: '浏览商品',
    desc: '浏览推荐商品页面',
    icon: 'task-browse',
  },
  {
    key: 'follow',
    taskId: 'task-browse',
    title: '关注店铺',
    desc: '关注感兴趣的店铺（通道待确认）',
    icon: 'task-follow',
  },
]

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function goMessages() {
  uni.navigateTo({
    url: '/pages/messages/index',
    fail: () => toast('消息中心尚未接通'),
  })
}

function goTask(item) {
  const id = item?.taskId || item?.key
  if (!id) {
    toast('任务服务尚未接入')
    return
  }
  uni.navigateTo({
    url: `/pages/task-detail/index?id=${encodeURIComponent(id)}`,
    fail: () => toast('任务详情尚未接通'),
  })
}

function goRecords() {
  uni.navigateTo({
    url: '/pages/task-records/index',
    fail: () => toast('完成记录尚未接通'),
  })
}
</script>

<style scoped src="./tasks-page.css"></style>
