<template>
  <AppPageLayout
    class="fdl-page"
    :show-tab-bar="false"
    :footer-visible="!bootLoading"
  >
    <template #nav>
      <AppNavBar
        title="反馈详情"
        :back-icon="icon('back')"
        fallback-tab="/pages/feedback-records/index"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="fdl-body">
      <AppListState
        v-if="bootLoading"
        kind="loading"
        title="正在加载反馈详情…"
      />

      <AppListState
        v-else-if="fatalError"
        class="fdl-state"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回列表'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />

      <template v-else-if="item">
        <view class="fdl-card fdl-status">
          <view class="fdl-status-icon-wrap" :class="`is-${item.status_tone || 'pending'}`">
            <image
              class="fdl-status-icon"
              :src="icon(statusIcon)"
              mode="aspectFit"
              aria-hidden="true"
            />
          </view>
          <view class="fdl-status-copy">
            <text class="fdl-status-title">{{ item.status_label || '状态待确认' }}</text>
            <text class="fdl-status-sub">
              {{ item.type_label || '其他' }}
              <text v-if="item.updated_at_label"> · 更新于 {{ item.updated_at_label }}</text>
            </text>
          </view>
        </view>

        <view class="fdl-card">
          <text class="fdl-heading">反馈内容</text>
          <text class="fdl-content">{{ item.content }}</text>
          <view v-if="item.contact" class="fdl-meta-row">
            <text class="fdl-meta-key">联系方式</text>
            <text class="fdl-meta-value">{{ item.contact }}</text>
          </view>
          <view class="fdl-meta-row">
            <text class="fdl-meta-key">提交时间</text>
            <text class="fdl-meta-value">{{ item.created_at_label || item.created_at || '—' }}</text>
          </view>
        </view>

        <view v-if="item.reply" class="fdl-card fdl-reply">
          <text class="fdl-heading">平台回复</text>
          <text class="fdl-content">{{ item.reply.content }}</text>
          <text v-if="item.reply.replied_at_label" class="fdl-reply-time">
            {{ item.reply.replied_at_label }}
          </text>
          <text v-if="item.reply.preview" class="fdl-preview-tag">预览示例 · 非正式处理结果</text>
        </view>

        <view class="fdl-card">
          <text class="fdl-heading">处理进度</text>
          <view v-if="timeline.length" class="fdl-timeline">
            <view
              v-for="(node, index) in timeline"
              :key="node.id || index"
              class="fdl-node"
              :class="{ 'is-done': node.done, 'is-latest': index === 0 }"
            >
              <view class="fdl-dot" />
              <text class="fdl-node-title">{{ node.title }}</text>
              <text v-if="node.description" class="fdl-node-desc">{{ node.description }}</text>
              <text v-if="node.time" class="fdl-node-time">{{ node.time }}</text>
            </view>
          </view>
          <text v-else class="fdl-empty-timeline">暂无处理记录</text>
        </view>

        <text v-if="previewNote" class="fdl-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="fdl-footer">
        <HomeButton class="fdl-footer-btn" @click="goBack">
          返回反馈记录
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

const feedbackId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)

const item = computed(() => payload.value?.item || null)
const timeline = computed(() => (Array.isArray(item.value?.timeline) ? item.value.timeline : []))
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '反馈详情加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})

const statusIcon = computed(() => {
  const tone = item.value?.status_tone || item.value?.status || 'pending'
  if (tone === 'replied' || tone === 'closed') return 'check'
  if (tone === 'processing') return 'clock'
  return 'edit'
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/feedback/${key}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.feedback.detail(feedbackId.value, {
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    payload.value = data && typeof data === 'object' ? data : null
    if (typeof window !== 'undefined') {
      window.__feedbackDetailDebug = {
        id: feedbackId.value,
        queryOk: data?.query_ok,
        status: data?.item?.status,
        timeline: Array.isArray(data?.item?.timeline) ? data.item.timeline.length : 0,
        hasReply: Boolean(data?.item?.reply),
        preview: data?.preview === true,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非正式处理结果',
      error: {
        title: '反馈详情加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function goBack() {
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: '/pages/feedback-records/index',
        fail: () => toast('无法返回反馈记录'),
      })
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }

  feedbackId.value = String(query?.id || '').trim()
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'

  if (!feedbackId.value && !forceQueryFailed.value && !forceUnavailable.value) {
    payload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非正式处理结果',
      error: {
        title: '缺少反馈编号',
        description: '请从反馈记录进入。',
        retryable: false,
        code: 'MISSING_ID',
      },
    }
    bootLoading.value = false
    return
  }

  if (!feedbackId.value) feedbackId.value = 'fb-001'
  reload()
})
</script>

<style scoped src="./feedback-detail-page.css"></style>
