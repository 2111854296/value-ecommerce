<template>
  <view class="nd-page">
    <view class="nd-chrome">
      <view class="nd-nav">
        <HomeButton class="nd-nav-btn" aria-label="返回" @click="back">
          <image class="nd-nav-icon" :src="icon('back')" mode="aspectFit" />
        </HomeButton>
        <text class="nd-nav-title">通知详情</text>
        <view class="nd-nav-spacer" />
      </view>
    </view>

    <view class="nd-body">
      <view v-if="bootLoading && !payload" class="nd-boot">正在加载通知…</view>

      <template v-else>
        <view v-if="fatalError" class="nd-state-card">
          <view class="nd-state-icon-wrap">
            <image class="nd-state-icon" :src="icon('alert')" mode="aspectFit" />
          </view>
          <text class="nd-state-title">{{ fatalError.title }}</text>
          <text class="nd-state-desc">{{ fatalError.description }}</text>
          <HomeButton
            v-if="fatalError.retryable !== false"
            class="nd-state-btn"
            @click="reload"
          >
            重新加载
          </HomeButton>
        </view>

        <template v-else-if="notice">
          <view class="nd-card">
            <view class="nd-meta">
              <view class="nd-icon-wrap">
                <image
                  class="nd-icon"
                  :src="icon(notice.icon || iconByType(notice.type))"
                  mode="aspectFit"
                />
              </view>
              <view class="nd-meta-copy">
                <text class="nd-type">{{ notice.type_label || typeLabel(notice.type) }}</text>
                <text class="nd-time">{{ notice.time_label || notice.published_at || '' }}</text>
              </view>
            </view>

            <text class="nd-title">{{ notice.title || '通知' }}</text>
            <!-- 纯文本渲染：禁止 v-html / 脚本 / 未校验外链 -->
            <text class="nd-body-text">{{ safeBody }}</text>
            <text v-if="notice.signature" class="nd-signature">{{ notice.signature }}</text>

            <HomeButton
              v-if="orderAction"
              class="nd-order-action"
              @click="openOrder"
            >
              <text>{{ orderAction.label || '查看订单详情' }}</text>
              <image class="nd-order-next" :src="icon('next')" mode="aspectFit" />
            </HomeButton>
          </view>

          <view v-if="infoHint" class="nd-info">
            <image class="nd-info-icon" :src="icon('info')" mode="aspectFit" />
            <text class="nd-info-text">{{ infoHint }}</text>
          </view>
        </template>

        <text v-if="previewNote" class="nd-note">{{ previewNote }}</text>
      </template>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

const messageId = ref('')
const forceUnavailable = ref(false)
const forceUnauthorized = ref(false)
const forceNotFound = ref(false)
const bootLoading = ref(false)
const marking = ref(false)
const payload = ref(null)
const markAttempted = ref(false)

const notice = computed(() => payload.value?.notice || null)

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '通知加载失败',
      description: payload.value?.error?.description || '请检查网络连接后重试',
      retryable: payload.value?.error?.retryable !== false,
    }
  }
  return null
})

const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

const infoHint = computed(() => notice.value?.info_hint || '')

const safeBody = computed(() => {
  // 仅展示纯文本正文；剥离可能混入的标签字符，不解析 HTML
  const raw = String(notice.value?.body || '')
  return raw.replace(/<\/?[^>]+>/g, '')
})

const orderAction = computed(() => {
  const order = notice.value?.order
  if (!order || !order.available || !order.authorized || !order.path) return null
  return order
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/notification-detail/${key}.svg`)
}

function iconByType(type) {
  return type === 'order' ? 'order' : 'bell'
}

function typeLabel(type) {
  return type === 'order' ? '订单消息' : '系统通知'
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__notificationDetailDebug = {
    id: messageId.value,
    queryOk: payload.value?.query_ok,
    type: notice.value?.type,
    hasOrder: Boolean(orderAction.value),
    unread: notice.value?.unread,
    markAttempted: markAttempted.value,
  }
}

async function maybeMarkRead() {
  // 仅在详情查询成功且契约明确要求时标记；失败/重试不写已读
  if (markAttempted.value || marking.value) return
  if (!notice.value?.message_id) return
  if (payload.value?.query_ok !== true) return
  if (!notice.value.mark_read_on_view || !notice.value.mark_read_supported) return
  if (notice.value.unread === false) return

  markAttempted.value = true
  marking.value = true
  try {
    const result = await consumerApi.messages.markRead({
      message_id: notice.value.message_id,
    })
    if (result?.confirmed || result?.read) {
      if (payload.value?.notice) {
        payload.value = {
          ...payload.value,
          notice: {
            ...payload.value.notice,
            unread: false,
          },
        }
      }
    } else {
      // 标记未确认：保留未读，不伪造成功
      toast(result?.message || '已读状态未能确认')
    }
  } catch (err) {
    toast(err?.message || '已读标记失败，未读状态已保留')
  } finally {
    marking.value = false
    syncDebug()
  }
}

async function loadDetail() {
  bootLoading.value = true
  try {
    const data = await consumerApi.messages.detail(messageId.value || 'missing', {
      unavailable: forceUnavailable.value ? 1 : undefined,
      unauthorized: forceUnauthorized.value ? 1 : undefined,
      not_found: forceNotFound.value ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('通知响应格式无法识别。')
    payload.value = data
    syncDebug()
    if (data.query_ok === true && data.notice) {
      await maybeMarkRead()
    }
  } catch (err) {
    // 查询失败：不触发已读
    payload.value = {
      query_ok: false,
      notice: null,
      error: {
        title: '通知加载失败',
        description: err?.status === 404
          ? '通知接口尚未开放或不存在。'
          : (err?.message || '请检查网络连接后重试'),
        retryable: true,
      },
      preview: true,
      note: '静态设计示例 · 非真实通知',
    }
    syncDebug()
  } finally {
    bootLoading.value = false
  }
}

function reload() {
  markAttempted.value = false
  return loadDetail()
}

function openOrder() {
  const order = orderAction.value
  if (!order) {
    toast('关联订单不可用')
    return
  }
  if (!order.authorized) {
    toast('无权查看该订单')
    return
  }
  uni.navigateTo({
    url: order.path,
    fail: () => toast('订单详情页尚未接通'),
  })
}

function back() {
  // navigateBack 保留消息中心筛选与滚动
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
  } catch { /* 二级页无五栏 */ }
  messageId.value = String(query?.id || query?.message_id || '').trim()
  forceUnavailable.value = query?.demo === 'error' || query?.unavailable === '1'
  forceUnauthorized.value = query?.demo === 'forbidden' || query?.unauthorized === '1'
  forceNotFound.value = query?.demo === 'missing' || query?.not_found === '1'
  if (query?.demo === 'order') messageId.value = messageId.value || 'msg-002'
  if (query?.demo === 'notice') messageId.value = messageId.value || 'msg-001'
  loadDetail()
})
</script>

<style scoped src="./notification-detail-page.css"></style>
