<template>
  <AppPageLayout
    class="td-page"
    :show-tab-bar="false"
    :footer-visible="!bootLoading && !fatalError"
  >
    <template #nav>
      <AppNavBar
        title="任务详情"
        :back-icon="icon('back')"
        fallback-tab="/pages/tasks/index"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="td-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载任务…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />
      <template v-else-if="item">
        <view class="td-card">
          <view class="td-head">
            <image class="td-icon" :src="icon('task')" mode="aspectFit" aria-hidden="true" />
            <view class="td-head-copy">
              <text class="td-title">{{ item.title }}</text>
              <text class="td-status">{{ item.status_label }}</text>
            </view>
          </view>
          <text class="td-summary">{{ item.summary }}</text>
          <view class="td-reward-row">
            <text class="td-label">奖励说明</text>
            <text class="td-value">{{ item.reward_display }}</text>
          </view>
          <text v-if="!item.reward_confirmed" class="td-hint">奖励以服务端核验为准，不在本页推断到账。</text>
        </view>

        <view class="td-card">
          <text class="td-heading">完成规则</text>
          <text v-for="(rule, i) in item.rules || []" :key="'r'+i" class="td-line">{{ rule }}</text>
        </view>

        <view class="td-card">
          <text class="td-heading">操作说明</text>
          <text v-for="(line, i) in item.instructions || []" :key="'i'+i" class="td-line">{{ line }}</text>
        </view>

        <HomeButton class="td-card td-link" @click="openRecords">
          <text class="td-link-title">{{ recordsLabel }}</text>
          <image class="td-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
        </HomeButton>

        <text v-if="previewNote" class="td-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="td-footer">
        <HomeButton
          class="td-action"
          :class="{ 'is-disabled': !actionEnabled }"
          :disabled="!actionEnabled"
          :aria-disabled="actionEnabled ? 'false' : 'true'"
          @click="doAction"
        >
          {{ actionLabel }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const taskId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forceActionOff = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const recordsLabel = computed(() => payload.value?.records_label || '完成记录')
const actionEnabled = computed(() => item.value?.action?.enabled === true)
const actionLabel = computed(() => item.value?.action?.label || '暂不可用')
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '任务详情加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/task-detail/${key}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.tasks.detail(taskId.value, {
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      unavailable_action: forceActionOff.value ? 1 : undefined,
    })
    payload.value = data
    if (typeof window !== 'undefined') {
      window.__taskDetailDebug = {
        id: taskId.value,
        queryOk: data?.query_ok,
        actionEnabled: data?.item?.action?.enabled === true,
        rewardConfirmed: data?.item?.reward_confirmed === true,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      preview: true,
      error: {
        title: '任务详情加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function doAction() {
  const action = item.value?.action
  if (!action?.enabled) {
    toast(action?.message || '任务通道尚未开放')
    return
  }
  if (action.path) {
    if (action.path.includes('/pages/tasks/') || action.path.includes('/pages/video/')) {
      uni.switchTab({
        url: action.path.split('?')[0],
        fail: () => uni.navigateTo({ url: action.path, fail: () => toast('入口暂不可用') }),
      })
      return
    }
    uni.navigateTo({ url: action.path, fail: () => toast('入口暂不可用') })
    return
  }
  toast(action.message || '操作尚未接入')
}

function openRecords() {
  uni.navigateTo({
    url: payload.value?.records_path || '/pages/task-records/index',
    fail: () => toast('完成记录尚未接通'),
  })
}

function goBack() {
  uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/tasks/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  taskId.value = String(query?.id || 'task-signin').trim()
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceActionOff.value = query?.demo === 'unavailable_action' || query?.unavailable_action === '1' || query?.demo === 'unavailable'
  if (query?.demo === 'unavailable' && !forceUnavailable.value) forceActionOff.value = true
  // demo=unavailable for task detail in pack means action disabled, not whole service
  if (query?.demo === 'unavailable') {
    forceUnavailable.value = false
    forceActionOff.value = true
    taskId.value = 'task-browse'
  }
  reload()
})
</script>

<style scoped src="./task-detail-page.css"></style>
