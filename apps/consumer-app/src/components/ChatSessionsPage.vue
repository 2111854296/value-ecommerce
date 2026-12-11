<template>
  <AppPageLayout
    class="cs-page"
    v-model:scroll-top="savedScrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="私信"
        :back-icon="icon('back')"
        fallback-tab="/pages/mine/index"
      />
    </template>

    <template #sticky>
      <view class="cs-filters-wrap">
        <view class="cs-filters" role="tablist" aria-label="会话筛选">
          <HomeButton
            class="cs-filter"
            :class="{ 'is-active': !unreadOnly }"
            role="tab"
            :aria-selected="!unreadOnly"
            @click="setFilter(false)"
          >
            全部会话
          </HomeButton>
          <HomeButton
            class="cs-filter"
            :class="{ 'is-active': unreadOnly }"
            role="tab"
            :aria-selected="unreadOnly"
            @click="setFilter(true)"
          >
            未读会话
          </HomeButton>
        </view>
      </view>
    </template>

    <view class="cs-body-inner">
      <view v-if="bootLoading && !payload" class="cs-boot">正在加载私信会话…</view>

      <template v-else>
        <AppListState
          v-if="fatalError"
          :kind="fatalError.login ? 'unauthorized' : 'error'"
          :title="fatalError.title"
          :description="fatalError.description"
          :icon-src="icon(fatalError.icon || 'alert')"
          :action-label="fatalError.login ? '立即登录' : (fatalError.retryable !== false ? '重新加载' : '')"
          @action="fatalError.login ? goAccount() : reload()"
        />

        <template v-else>
          <AppListState
            v-if="emptyState"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('chat')"
          />

          <template v-else>
            <view
              v-for="item in items"
              :key="item.session_id"
              class="cs-card"
              role="button"
              :aria-label="sessionAria(item)"
              @click="openSession(item)"
            >
              <image
                v-if="item.avatar_url"
                class="cs-avatar"
                :src="resolveMedia(item.avatar_url)"
                mode="aspectFill"
              />
              <view v-else class="cs-avatar-fallback" aria-hidden="true">
                <image
                  class="cs-avatar-icon"
                  :src="icon(item.avatar_fallback || (item.peer_type === 'store' ? 'store' : 'user'))"
                  mode="aspectFit"
                />
              </view>

              <view class="cs-copy">
                <view class="cs-row">
                  <text class="cs-name">{{ item.peer_name || '会话' }}</text>
                  <text class="cs-time">{{ item.time_label || '' }}</text>
                </view>
                <view class="cs-summary-row">
                  <text class="cs-summary">{{ safeSummary(item) }}</text>
                  <view
                    v-if="Number(item.unread_count) > 0"
                    class="cs-badge"
                    :aria-label="item.unread_label || `未读 ${item.unread_count}`"
                  >
                    {{ unreadText(item.unread_count) }}
                  </view>
                </view>
              </view>
            </view>

            <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
            <HomeButton
              v-else-if="hasMore"
              class="cs-load-more"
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

        <text v-if="previewNote" class="cs-note">{{ previewNote }}</text>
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
const forceQueryFailed = ref(false)
const forceEmpty = ref(false)
const forceUnauthorized = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const payload = ref(null)
const items = ref([])
const page = ref(1)
const unreadOnly = ref(false)
const savedScrollTop = ref(0)

const hasMore = computed(() => Boolean(payload.value?.has_more))
const endLabel = computed(() => payload.value?.end_label || '— 已显示全部示例会话 —')

const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    const code = payload.value?.error?.code || ''
    const isAuth = code === 'UNAUTHENTICATED' || /登录/.test(payload.value?.error?.title || '')
    return {
      title: payload.value?.error?.title || '会话加载失败',
      description: payload.value?.error?.description || '请检查网络连接后重试',
      retryable: payload.value?.error?.retryable !== false,
      login: isAuth,
      icon: isAuth ? 'user' : 'alert',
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
      title: unreadOnly.value ? '暂无未读会话' : '暂无私信',
      description: unreadOnly.value ? '当前没有未读会话' : '新的会话将在这里显示',
    }
  }
  return null
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/chat-sessions/${key}.svg`)
}

function resolveMedia(url) {
  const value = String(url || '').trim()
  if (!value) return ''
  if (/^https?:\/\//i.test(value) || value.startsWith('/') || value.startsWith('data:')) return value
  return assetUrl(value)
}

function safeSummary(item) {
  if (!item) return ''
  if (item.last_message_type === 'image') {
    return item.last_message_summary || '[图片]'
  }
  return String(item.last_message_summary || '').replace(/<\/?[^>]+>/g, '')
}

function unreadText(count) {
  const n = Math.max(0, Number(count) || 0)
  if (n > 99) return '99+'
  return String(n)
}

function sessionAria(item) {
  const name = item?.peer_name || '会话'
  const unread = Number(item?.unread_count) || 0
  const unreadPart = unread > 0 ? `，未读 ${unread}` : ''
  return `${name}${unreadPart}`
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__chatSessionsDebug = {
    count: items.value.length,
    total: payload.value?.total,
    unreadSessions: payload.value?.unread_session_total,
    unreadMessages: payload.value?.unread_message_total,
    unreadOnly: unreadOnly.value,
    queryOk: payload.value?.query_ok,
    markReadOnList: payload.value?.mark_read_on_list === true,
    hasMore: payload.value?.has_more,
    scrollTop: savedScrollTop.value,
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (append) loadingMore.value = true
  else bootLoading.value = true
  try {
    const data = await consumerApi.chatSessions.list({
      page: nextPage,
      page_size: 20,
      unread_only: unreadOnly.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      query_failed: forceQueryFailed.value ? 1 : undefined,
      empty: forceEmpty.value ? 1 : undefined,
      unauthorized: forceUnauthorized.value ? 1 : undefined,
      reset: nextPage === 1 ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('会话响应格式无法识别。')

    if (data.mark_read_on_list === true) {
      console.warn('[chat-sessions] mark_read_on_list ignored; list fetch must not mark read')
    }

    payload.value = data
    const list = Array.isArray(data.items) ? data.items : []
    if (append) {
      const seen = new Set(items.value.map((row) => row.session_id))
      items.value = items.value.concat(list.filter((row) => row?.session_id && !seen.has(row.session_id)))
    } else {
      items.value = list
    }
    page.value = Number(data.page) || nextPage
    syncDebug()
  } catch (err) {
    if (!append) {
      items.value = []
      const status = Number(err?.status) || 0
      const code = err?.code || ''
      const unauth = status === 401 || code === 'UNAUTHENTICATED'
      payload.value = {
        query_ok: false,
        mark_read_on_list: false,
        error: {
          title: unauth ? '请先登录' : (status === 404 ? '私信服务尚未接入' : '会话加载失败'),
          description: unauth
            ? '登录后可查看本人私信会话。'
            : (status === 404
              ? '会话列表接口未开放，暂不可查询私信。'
              : (err?.message || '请检查网络连接后重试')),
          retryable: !unauth,
          code: unauth ? 'UNAUTHENTICATED' : (status === 404 ? 'UNAVAILABLE' : 'QUERY_FAILED'),
        },
        preview: true,
        note: '静态设计示例 · 非真实私信',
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

function setFilter(nextUnreadOnly) {
  if (unreadOnly.value === nextUnreadOnly) return
  unreadOnly.value = nextUnreadOnly
  savedScrollTop.value = 0
  reload()
}

function openSession(item) {
  if (!item?.session_id) return
  const chat = item.chat || {}
  if (!chat.available || !chat.path) {
    toast(chat.message || '私信聊天详情尚未接入（B11-04）')
    return
  }
  uni.navigateTo({
    url: chat.path,
    fail: () => toast(chat.message || '私信聊天详情尚未接通'),
  })
}

function goAccount() {
  uni.navigateTo({
    url: '/pages/account/index',
    fail: () => toast('登录页尚未接通'),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceUnauthorized.value = query?.demo === 'unauthorized' || query?.unauthorized === '1'
  unreadOnly.value = query?.demo === 'unread' || query?.unread === '1'
  reload()
})

onShow(() => {
  syncDebug()
})
</script>

<style scoped src="./chat-sessions-page.css"></style>
