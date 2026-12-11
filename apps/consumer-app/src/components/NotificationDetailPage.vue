<template>
  <AppPageLayout
    class="nd-page"
    :show-tab-bar="false"
  >
    <template #nav>
      <AppNavBar
        title="通知详情"
        manual-back
        :back-icon="icon('back')"
        fallback-tab="/pages/home/index"
        @back="back"
      />
    </template>

    <view class="nd-body-inner">
      <view v-if="bootLoading && !notice" class="nd-boot">正在加载通知…</view>

      <template v-else>
        <AppListState
          v-if="fatalError"
          kind="error"
          :title="fatalError.title"
          :description="fatalError.description"
          :icon-src="icon('alert')"
          :action-label="fatalError.retryable !== false ? '重新加载' : ''"
          @action="reload"
        />

        <template v-else-if="notice">
          <view class="nd-card">
            <view class="nd-meta">
              <view class="nd-icon-wrap">
                <image class="nd-icon" :src="icon('bell')" mode="aspectFit" />
              </view>
              <view class="nd-meta-copy">
                <text class="nd-type">通知</text>
                <text class="nd-time">{{ notice.published_at || notice.received_at || '' }}</text>
              </view>
            </view>

            <text class="nd-title">{{ notice.title || '通知' }}</text>
            <!-- 纯文本渲染：禁止 v-html -->
            <text class="nd-body-text">{{ safeBody }}</text>
          </view>

          <view class="nd-info">
            <image class="nd-info-icon" :src="icon('info')" mode="aspectFit" />
            <text class="nd-info-text">
              {{ notice.read_at ? `已读于 ${notice.read_at}` : '未读 · 打开本页将标记已读' }}
            </text>
          </view>
        </template>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'
import { classifyApiError } from '../utils/global-state.js'

/**
 * B11-02 / C07-1：通知详情 + PATCH 已读。
 * 仅展示契约字段；不编造订单跳转。
 */
const messageId = ref('')
const bootLoading = ref(false)
const marking = ref(false)
const fatalError = ref(null)
const notice = ref(null)
const markAttempted = ref(false)

const safeBody = computed(() => {
  const raw = String(notice.value?.body_text || '')
  return raw.replace(/<\/?[^>]+>/g, '')
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/notification-detail/${key}.svg`)
}

function mapApiError(err) {
  if (err?.status === 404) {
    return {
      title: '通知不存在或无权查看',
      description: err?.message || '请返回消息中心后重试',
      retryable: false,
    }
  }
  if (err?.status === 422) {
    return { title: '请求参数不正确', description: err?.message || '请重试', retryable: true }
  }
  const mapped = classifyApiError(err)
  if (mapped) {
    return {
      title: mapped.title,
      description: mapped.description,
      retryable: mapped.primaryAction === 'retry' || mapped.kind === 'session',
    }
  }
  return {
    title: '通知加载失败',
    description: err?.message || '请检查网络连接后重试',
    retryable: true,
  }
}

function normalizeNotice(data) {
  if (!data || typeof data !== 'object') return null
  const id = data.public_id == null ? '' : String(data.public_id)
  if (!id) return null
  return {
    public_id: id,
    title: data.title == null ? '' : String(data.title),
    body_text: data.body_text == null ? '' : String(data.body_text),
    published_at: data.published_at == null ? '' : String(data.published_at),
    received_at: data.received_at == null ? '' : String(data.received_at),
    read_at: data.read_at == null || data.read_at === '' ? null : String(data.read_at),
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__notificationDetailDebug = {
    id: messageId.value,
    unread: notice.value ? !notice.value.read_at : null,
    markAttempted: markAttempted.value,
  }
}

async function maybeMarkRead() {
  if (markAttempted.value || marking.value || !notice.value?.public_id) return
  if (notice.value.read_at) return
  markAttempted.value = true
  marking.value = true
  try {
    const data = await consumerApi.messages.markRead(notice.value.public_id)
    const updated = normalizeNotice(data)
    if (updated) notice.value = updated
  } catch (err) {
    toast(err?.message || '已读标记失败，未读状态已保留')
  } finally {
    marking.value = false
    syncDebug()
  }
}

async function loadDetail() {
  if (!messageId.value) {
    notice.value = null
    fatalError.value = {
      title: '缺少通知编号',
      description: '请从消息中心进入详情。',
      retryable: false,
    }
    return
  }
  bootLoading.value = true
  fatalError.value = null
  try {
    const data = await consumerApi.messages.detail(messageId.value)
    notice.value = normalizeNotice(data)
    if (!notice.value) throw new Error('通知响应格式无法识别。')
    syncDebug()
    await maybeMarkRead()
  } catch (err) {
    notice.value = null
    fatalError.value = mapApiError(err)
    syncDebug()
  } finally {
    bootLoading.value = false
  }
}

function reload() {
  markAttempted.value = false
  return loadDetail()
}

function back() {
  uni.navigateBack({
    fail: () => uni.navigateTo({
      url: '/pages/messages/index',
      fail: () => openTabPage('/pages/home/index'),
    }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  messageId.value = String(query?.id || query?.message_id || '').trim()
  loadDetail()
})
</script>

<style scoped src="./notification-detail-page.css"></style>
