<template>
  <AppPageLayout
    class="mc-page"
    v-model:scroll-top="savedScrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="消息中心"
        :back-icon="icon('back')"
        fallback-tab="/pages/home/index"
      >
        <template #right>
          <HomeButton
            v-if="showMarkAll"
            class="mc-nav-read"
            :class="{ 'is-disabled': !canMarkAll }"
            :disabled="!canMarkAll"
            @click="markAllRead"
          >
            全部已读
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <template #sticky>
      <view class="mc-sticky">
        <view class="mc-categories">
          <HomeButton
            v-for="cat in categories"
            :key="cat.key"
            class="mc-category"
            :class="{ 'is-active': activeType === cat.key && cat.action === 'filter' }"
            @click="onCategory(cat)"
          >
            <view class="mc-category-icon-wrap">
              <image class="mc-category-icon" :src="icon(cat.icon || 'bell')" mode="aspectFit" />
              <view v-if="cat.has_unread" class="mc-category-dot" />
            </view>
            <text class="mc-category-label">{{ cat.label }}</text>
          </HomeButton>
        </view>
      </view>
    </template>

    <view class="mc-body-inner">
      <view v-if="bootLoading && !payload" class="mc-boot">正在加载消息…</view>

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

        <template v-else>
          <view v-if="!emptyState || unreadOnly || activeType" class="mc-section">
            <text class="mc-section-title">{{ sectionLabel }}</text>
            <HomeButton class="mc-section-action" @click="toggleUnreadFilter">
              {{ unreadFilterLabel }}
            </HomeButton>
          </view>

          <AppListState
            v-if="emptyState"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('empty')"
          />

          <template v-else>
            <view
              v-for="item in items"
              :key="item.message_id"
              class="mc-card"
              @click="openMessage(item)"
            >
              <view class="mc-card-icon-wrap">
                <image
                  class="mc-card-icon"
                  :src="icon(item.icon || iconByType(item.type))"
                  mode="aspectFit"
                />
              </view>

              <view class="mc-card-copy">
                <view class="mc-card-meta">
                  <text class="mc-card-type">{{ item.type_label || typeLabel(item.type) }}</text>
                  <text class="mc-card-time">{{ item.time_label || '' }}</text>
                </view>
                <text class="mc-card-title">{{ item.title || '消息' }}</text>
                <view class="mc-card-body">
                  <view v-if="item.unread" class="mc-unread">
                    <view class="mc-unread-dot" />
                    <text class="mc-unread-text">{{ item.unread_label || '未读' }}</text>
                  </view>
                  <text class="mc-card-summary">{{ item.summary || '' }}</text>
                </view>
              </view>

              <image class="mc-card-next" :src="icon('next')" mode="aspectFit" />
            </view>

            <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
            <HomeButton
              v-else-if="hasMore"
              class="mc-load-more"
              @click="loadMore"
            >
              加载更多
            </HomeButton>
            <AppListState
              v-else-if="items.length"
              kind="end"
              :title="endLabel"
            />
          </template>
        </template>

        <text v-if="previewNote" class="mc-note">{{ previewNote }}</text>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const forceUnavailable = ref(false)
const forceEmpty = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const marking = ref(false)
const payload = ref(null)
const items = ref([])
const page = ref(1)
const unreadOnly = ref(false)
const activeType = ref('')
const savedScrollTop = ref(0)

const categories = computed(() => (
  Array.isArray(payload.value?.categories) && payload.value.categories.length
    ? payload.value.categories
    : [
        { key: 'system', label: '系统通知', icon: 'bell', has_unread: false, action: 'filter' },
        { key: 'order', label: '订单消息', icon: 'order', has_unread: false, action: 'filter' },
        {
          key: 'chat',
          label: '私信',
          icon: 'chat',
          has_unread: false,
          action: 'navigate',
          navigate: {
            available: true,
            path: '/pages/message-chats/index',
            message: '',
          },
        },
      ]
))

const hasMore = computed(() => Boolean(payload.value?.has_more))
const sectionLabel = computed(() => payload.value?.section_label || (unreadOnly.value ? '未读消息' : '全部消息'))
const unreadFilterLabel = computed(() => payload.value?.unread_filter_label || (unreadOnly.value ? '查看全部' : '仅看未读'))
const endLabel = computed(() => payload.value?.end_label || '— 已显示全部示例消息 —')
const markAllSupported = computed(() => Boolean(payload.value?.mark_all_read_supported))
const showMarkAll = computed(() => markAllSupported.value || Boolean(payload.value))
const canMarkAll = computed(() => (
  markAllSupported.value
  && payload.value?.query_ok !== false
  && !marking.value
  && Number(payload.value?.unread_total || 0) > 0
))

const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '消息加载失败',
      description: payload.value?.error?.description || '请检查网络连接后重试',
      retryable: payload.value?.error?.retryable !== false,
    }
  }
  return null
})

const emptyState = computed(() => {
  if (fatalError.value) return null
  if (items.value.length) return null
  if (payload.value?.empty) return payload.value.empty
  if (payload.value?.total === 0) {
    return {
      title: unreadOnly.value ? '暂无未读消息' : '暂无消息',
      description: unreadOnly.value ? '当前没有未读消息' : '新的通知将在这里显示',
    }
  }
  return null
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/message-center/${key}.svg`)
}

function iconByType(type) {
  if (type === 'order') return 'order'
  if (type === 'chat') return 'chat'
  return 'bell'
}

function typeLabel(type) {
  if (type === 'order') return '订单消息'
  if (type === 'chat') return '私信'
  return '系统通知'
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__messageCenterDebug = {
    count: items.value.length,
    total: payload.value?.total,
    unreadTotal: payload.value?.unread_total,
    unreadOnly: unreadOnly.value,
    activeType: activeType.value,
    queryOk: payload.value?.query_ok,
    markAllSupported: markAllSupported.value,
    hasMore: payload.value?.has_more,
    scrollTop: savedScrollTop.value,
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (append) loadingMore.value = true
  else bootLoading.value = true
  try {
    const data = await consumerApi.messages.list({
      page: nextPage,
      page_size: 20,
      unread_only: unreadOnly.value ? 1 : undefined,
      type: activeType.value || undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      empty: forceEmpty.value ? 1 : undefined,
      reset: nextPage === 1 ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('消息响应格式无法识别。')
    payload.value = data
    const list = Array.isArray(data.items) ? data.items : []
    if (append) {
      const seen = new Set(items.value.map((row) => row.message_id))
      items.value = items.value.concat(list.filter((row) => row?.message_id && !seen.has(row.message_id)))
    } else {
      items.value = list
    }
    page.value = Number(data.page) || nextPage
    syncDebug()
  } catch (err) {
    if (!append) {
      items.value = []
      payload.value = {
        query_ok: false,
        mark_all_read_supported: false,
        categories: payload.value?.categories || categories.value,
        error: {
          title: '消息加载失败',
          description: err?.status === 404
            ? '消息接口尚未开放。'
            : (err?.message || '请检查网络连接后重试'),
          retryable: true,
        },
        preview: true,
        note: '静态设计示例 · 非真实消息',
      }
    } else {
      toast(err?.message || '加载更多失败')
    }
  } finally {
    bootLoading.value = false
    loadingMore.value = false
    syncDebug()
  }
}

function reload() {
  page.value = 1
  return fetchPage(1, { append: false })
}

function loadMore() {
  if (!hasMore.value || loadingMore.value || bootLoading.value) return
  fetchPage(page.value + 1, { append: true })
}

function toggleUnreadFilter() {
  unreadOnly.value = !unreadOnly.value
  savedScrollTop.value = 0
  reload()
}

function onCategory(cat) {
  if (!cat) return
  if (cat.action === 'navigate' || cat.key === 'chat') {
    const nav = cat.navigate || {}
    if (!nav.available || !nav.path) {
      toast(nav.message || '私信会话列表尚未接入（B11-03）')
      return
    }
    uni.navigateTo({
      url: nav.path,
      fail: () => toast(nav.message || '私信会话列表尚未接通'),
    })
    return
  }
  activeType.value = activeType.value === cat.key ? '' : cat.key
  savedScrollTop.value = 0
  reload()
}

function openMessage(item) {
  if (!item) return
  if (item.type === 'system' || item.type === 'order') {
    const detail = item.detail || {}
    if (detail.available && detail.path) {
      uni.navigateTo({
        url: detail.path,
        fail: () => toast(detail.message || '通知详情尚未接通'),
      })
      return
    }
    if (item.type === 'order' && item.order_id) {
      uni.navigateTo({
        url: `/pages/order/index?id=${encodeURIComponent(item.order_id)}`,
        fail: () => toast('订单详情页尚未接通'),
      })
      return
    }
    toast(detail.message || '通知详情尚未接入（B11-02）')
    return
  }
  if (item.type === 'chat') {
    const detail = item.detail || {}
    if (detail.available && detail.path) {
      uni.navigateTo({
        url: detail.path,
        fail: () => toast(detail.message || '私信会话列表尚未接通'),
      })
      return
    }
    uni.navigateTo({
      url: '/pages/message-chats/index',
      fail: () => toast(detail.message || '私信会话列表尚未接通'),
    })
    return
  }
  toast('该消息类型暂不可用')
}

async function markAllRead() {
  if (!canMarkAll.value) {
    if (!markAllSupported.value) toast('全部已读接口未开放')
    return
  }
  if (payload.value?.query_ok === false) {
    toast('消息未加载成功，无法标记已读')
    return
  }
  marking.value = true
  try {
    const result = await consumerApi.messages.markAllRead({
      scope: activeType.value || 'all',
    })
    if (!result?.confirmed && !result?.accepted) {
      toast(result?.message || '全部已读未完成')
      return
    }
    toast(result?.message || '已全部标为已读')
    await reload()
  } catch (err) {
    toast(err?.message || '全部已读失败，未读状态已保留')
  } finally {
    marking.value = false
    syncDebug()
  }
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  forceUnavailable.value = query?.demo === 'error' || query?.unavailable === '1'
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  unreadOnly.value = query?.demo === 'unread' || query?.unread === '1'
  if (query?.type) activeType.value = String(query.type)
  reload()
})

onShow(syncDebug)
</script>

<style scoped src="./message-center-page.css"></style>
