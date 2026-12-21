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
            :class="{ 'is-active': activeTab === cat.key }"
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
      <view v-if="bootLoading && !items.length && !fatalError" class="mc-boot">正在加载消息…</view>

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
          <view class="mc-section">
            <text class="mc-section-title">{{ sectionLabel }}</text>
            <HomeButton class="mc-section-action" @click="toggleUnreadFilter">
              {{ unreadOnly ? '查看全部' : '仅看未读' }}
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
              :key="item.public_id"
              class="mc-card"
              @click="openMessage(item)"
            >
              <view class="mc-card-icon-wrap">
                <image class="mc-card-icon" :src="icon('bell')" mode="aspectFit" />
              </view>

              <view class="mc-card-copy">
                <view class="mc-card-meta">
                  <text class="mc-card-type">通知</text>
                  <text class="mc-card-time">{{ formatDisplayTime(item.published_at || item.received_at, '') }}</text>
                </view>
                <text class="mc-card-title">{{ item.title || '消息' }}</text>
                <view class="mc-card-body">
                  <view v-if="!item.read_at" class="mc-unread">
                    <view class="mc-unread-dot" />
                    <text class="mc-unread-text">未读</text>
                  </view>
                  <text v-if="item.summary" class="mc-card-summary">{{ item.summary }}</text>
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
              title="没有更多通知了"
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
import { formatDisplayTime } from '../utils/display-labels.js'

/**
 * B11-01 / C07-1：本人通知收件箱。
 * 契约无分类/摘要/跳转字段；不编造订单类型或业务摘要。
 */
const PAGE_SIZE = 20
const bootLoading = ref(false)
const loadingMore = ref(false)
const marking = ref(false)
const fatalError = ref(null)
const items = ref([])
const page = ref(1)
const totalCount = ref(0)
const unreadOnly = ref(false)
const activeTab = ref('notice')
const unreadNotifications = ref('0')
const unreadPrivate = ref('0')
const savedScrollTop = ref(0)
let requestSeq = 0

const hasMore = computed(() => page.value * PAGE_SIZE < totalCount.value)
const sectionLabel = computed(() => (unreadOnly.value ? '未读通知' : '全部通知'))
const showMarkAll = computed(() => !fatalError.value)
const canMarkAll = computed(() => (
  !marking.value
  && !bootLoading.value
  && Number(unreadNotifications.value) > 0
))

const categories = computed(() => ([
  {
    key: 'notice',
    label: '系统通知',
    icon: 'bell',
    has_unread: Number(unreadNotifications.value) > 0,
    action: 'filter',
  },
  {
    key: 'order',
    label: '订单消息',
    icon: 'order',
    has_unread: false,
    action: 'hint',
  },
  {
    key: 'chat',
    label: '私信',
    icon: 'chat',
    has_unread: Number(unreadPrivate.value) > 0,
    action: 'navigate',
    path: '/pages/message-chats/index',
  },
]))

const emptyState = computed(() => {
  if (fatalError.value || items.value.length || bootLoading.value) return null
  return {
    title: unreadOnly.value ? '暂无未读通知' : '暂无通知',
    description: unreadOnly.value ? '当前没有未读通知' : '新的通知将在这里显示',
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/message-center/${key}.svg`)
}

function mapApiError(err) {
  if (err?.status === 422) {
    return { title: '请求参数不正确', description: err?.message || '请调整后重试', retryable: true }
  }
  if (err?.status === 404) {
    return {
      title: '消息接口尚未开放',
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
    }
  }
  return {
    title: '消息加载失败',
    description: err?.message || '请检查网络连接后重试',
    retryable: true,
  }
}

function normalizeItem(row) {
  const id = row?.public_id == null ? '' : String(row.public_id)
  if (!id) return null
  const summaryRaw = row?.summary ?? row?.body_text ?? row?.content ?? ''
  const summary = summaryRaw == null ? '' : String(summaryRaw).trim()
  return {
    public_id: id,
    title: row?.title == null ? '' : String(row.title),
    summary: summary.length > 48 ? `${summary.slice(0, 48)}…` : summary,
    published_at: row?.published_at == null ? '' : String(row.published_at),
    received_at: row?.received_at == null ? '' : String(row.received_at),
    read_at: row?.read_at == null || row.read_at === '' ? null : String(row.read_at),
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__messageCenterDebug = {
    count: items.value.length,
    total: totalCount.value,
    unreadNotifications: unreadNotifications.value,
    unreadPrivate: unreadPrivate.value,
    unreadOnly: unreadOnly.value,
    page: page.value,
    hasMore: hasMore.value,
  }
}

async function loadUnreadBadges() {
  try {
    const data = await consumerApi.messages.unreadCount()
    unreadNotifications.value = data?.notifications == null ? '0' : String(data.notifications)
    unreadPrivate.value = data?.private_messages == null ? '0' : String(data.private_messages)
  } catch {
    /* 角标失败不阻断列表 */
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else bootLoading.value = true
  if (!append) fatalError.value = null

  try {
    if (!append) await loadUnreadBadges()
    const data = await consumerApi.messages.list({
      page: nextPage,
      page_size: PAGE_SIZE,
      unread_only: unreadOnly.value ? '1' : '0',
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('消息响应格式无法识别。')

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

function toggleUnreadFilter() {
  unreadOnly.value = !unreadOnly.value
  savedScrollTop.value = 0
  reload()
}

function onCategory(cat) {
  if (!cat) return
  if (cat.action === 'navigate') {
    uni.navigateTo({
      url: cat.path || '/pages/message-chats/index',
      fail: () => toast('私信会话列表尚未接通'),
    })
    return
  }
  if (cat.action === 'hint') {
    toast('订单消息分类字段尚未交付，当前展示全部通知')
    activeTab.value = 'notice'
    return
  }
  activeTab.value = cat.key
  savedScrollTop.value = 0
  reload()
}

function openMessage(item) {
  if (!item?.public_id) return
  uni.navigateTo({
    url: `/pages/notification/index?id=${encodeURIComponent(item.public_id)}`,
    fail: () => toast('通知详情尚未接通'),
  })
}

/** C07-2：本人全部通知已读；updated 为十进制字符串；成功后刷新未读角标与列表 */
async function markAllRead() {
  if (!canMarkAll.value) {
    toast('暂无可标记的未读通知')
    return
  }
  marking.value = true
  try {
    const result = await consumerApi.messages.markAllRead()
    const updated = result?.updated == null ? '0' : String(result.updated)
    toast(Number(updated) > 0 ? `已标记 ${updated} 条` : '没有新的未读')
    await reload()
  } catch (err) {
    toast(mapApiError(err).description || '全部已读失败，未读状态已保留')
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
  } catch { /* */ }
  unreadOnly.value = query?.unread === '1' || query?.demo === 'unread'
  reload()
})

onShow(() => {
  if (!bootLoading.value) reload()
})
</script>

<style scoped src="./message-center-page.css"></style>
