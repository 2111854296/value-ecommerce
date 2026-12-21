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
      <view v-if="bootLoading && !items.length && !fatalError" class="cs-boot">正在加载私信会话…</view>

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
              v-for="item in displayItems"
              :key="item.public_id"
              class="cs-card"
              role="button"
              :aria-label="sessionAria(item)"
              @click="openSession(item)"
            >
              <view class="cs-avatar-fallback" aria-hidden="true">
                <image class="cs-avatar-icon" :src="icon('user')" mode="aspectFit" />
              </view>

              <view class="cs-copy">
                <view class="cs-row">
                  <text class="cs-name">私信会话</text>
                  <text class="cs-time">{{ item.joined_at || item.created_at || '' }}</text>
                </view>
                <view class="cs-summary-row">
                  <text class="cs-summary">{{ item.public_id }}</text>
                  <view
                    v-if="Number(item.unread_count) > 0"
                    class="cs-badge"
                    :aria-label="`未读 ${item.unread_count}`"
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
              v-else-if="displayItems.length"
              kind="end"
              title="没有更多会话了"
            />
          </template>
        </template>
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
import { classifyApiError } from '../utils/global-state.js'

/**
 * B11-03 / C07-1：本人私信会话。
 * 契约无对方昵称/头像/摘要；不编造。
 */
const PAGE_SIZE = 20
const bootLoading = ref(false)
const loadingMore = ref(false)
const fatalError = ref(null)
const items = ref([])
const page = ref(1)
const totalCount = ref(0)
const unreadOnly = ref(false)
const savedScrollTop = ref(0)
let requestSeq = 0

const hasMore = computed(() => page.value * PAGE_SIZE < totalCount.value)
const displayItems = computed(() => {
  if (!unreadOnly.value) return items.value
  return items.value.filter((row) => Number(row.unread_count) > 0)
})

const emptyState = computed(() => {
  if (fatalError.value || bootLoading.value) return null
  if (displayItems.value.length) return null
  return {
    title: unreadOnly.value ? '暂无未读会话' : '暂无私信',
    description: unreadOnly.value ? '当前没有未读会话' : '新的会话将在这里显示',
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/chat-sessions/${key}.svg`)
}

function unreadText(count) {
  const n = Math.max(0, Number(count) || 0)
  if (n > 99) return '99+'
  return String(n)
}

function sessionAria(item) {
  const unread = Number(item?.unread_count) || 0
  return unread > 0 ? `私信会话，未读 ${unread}` : '私信会话'
}

function mapApiError(err) {
  const status = Number(err?.status) || 0
  const code = String(err?.code || '').toUpperCase()
  if (status === 401 || code === 'UNAUTHENTICATED') {
    return {
      title: '请先登录',
      description: '登录后可查看本人私信会话。',
      retryable: false,
      login: true,
      icon: 'user',
    }
  }
  if (status === 422) {
    return { title: '请求参数不正确', description: err?.message || '请调整后重试', retryable: true }
  }
  if (status === 404) {
    return {
      title: '私信接口尚未开放',
      description: err?.message || '生产环境可能尚未发布；隔离联调需 CONSUMER_API_ORIGIN 与 029',
      retryable: true,
    }
  }
  const mapped = classifyApiError(err)
  if (mapped) {
    return {
      title: mapped.title,
      description: mapped.description,
      retryable: mapped.primaryAction === 'retry' || mapped.kind === 'session',
      login: mapped.kind === 'session',
      icon: mapped.kind === 'session' ? 'user' : 'alert',
    }
  }
  return {
    title: '会话加载失败',
    description: err?.message || '请检查网络连接后重试',
    retryable: true,
  }
}

function normalizeItem(row) {
  const id = row?.public_id == null ? '' : String(row.public_id)
  if (!id) return null
  return {
    public_id: id,
    created_at: row?.created_at == null ? '' : String(row.created_at),
    joined_at: row?.joined_at == null ? '' : String(row.joined_at),
    unread_count: row?.unread_count == null ? '0' : String(row.unread_count),
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__chatSessionsDebug = {
    count: items.value.length,
    display: displayItems.value.length,
    total: totalCount.value,
    unreadOnly: unreadOnly.value,
    page: page.value,
    hasMore: hasMore.value,
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else bootLoading.value = true
  if (!append) fatalError.value = null

  try {
    const data = await consumerApi.chatSessions.list({
      page: nextPage,
      page_size: PAGE_SIZE,
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('会话响应格式无法识别。')

    const list = data.items.map(normalizeItem).filter(Boolean)
    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    totalCount.value = Number.isFinite(Number(data.total)) ? Number(data.total) : items.value.length
    syncDebug()
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      items.value = []
      totalCount.value = 0
      fatalError.value = mapApiError(err)
    } else {
      toast(mapApiError(err).description)
    }
  } finally {
    if (seq === requestSeq) {
      bootLoading.value = false
      loadingMore.value = false
      syncDebug()
    }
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

function setFilter(onlyUnread) {
  unreadOnly.value = Boolean(onlyUnread)
  savedScrollTop.value = 0
  syncDebug()
}

function openSession(item) {
  if (!item?.public_id) return
  uni.navigateTo({
    url: `/pages/message-chat/index?id=${encodeURIComponent(item.public_id)}`,
    fail: () => toast('私信聊天页尚未接通'),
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
  } catch { /* */ }
  unreadOnly.value = query?.unread === '1' || query?.demo === 'unread'
  reload()
})

onShow(() => {
  if (!bootLoading.value) reload()
})
</script>

<style scoped src="./chat-sessions-page.css"></style>
