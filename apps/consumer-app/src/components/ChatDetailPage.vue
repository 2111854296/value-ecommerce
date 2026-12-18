<template>
  <AppPageLayout
    class="cd-page"
    :show-tab-bar="false"
    :body-pad-footer="false"
    :adapt-keyboard="true"
    :scroll-into-view="scrollIntoView"
    @scroll="onScroll"
    @reach-top="onReachTop"
  >
    <template #nav>
      <AppNavBar
        title="私信"
        :back-icon="icon('back')"
        fallback-tab="/pages/message-chats/index"
      />
    </template>

    <view class="cd-body">
      <view v-if="bootLoading && !messages.length && !fatalError" class="cd-boot">正在加载聊天消息…</view>

      <template v-else>
        <AppListState
          v-if="fatalError"
          class="cd-state"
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
            class="cd-state"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('chat')"
          />

          <template v-else>
            <view class="cd-history">
              <text v-if="loadingHistory" class="cd-history-tip">正在加载历史消息···</text>
              <HomeButton
                v-else-if="hasMore"
                class="cd-history-btn"
                @click="loadOlder"
              >
                查看更多历史消息
              </HomeButton>
              <text v-else-if="messages.length" class="cd-history-tip">没有更多历史消息</text>
              <HomeButton
                v-if="historyError"
                class="cd-history-retry"
                @click="loadOlder"
              >
                历史加载失败 · 重试
              </HomeButton>
            </view>

            <view
              v-for="row in renderRows"
              :key="row.key"
              :id="row.anchorId"
              class="cd-block"
            >
              <text v-if="row.kind === 'time'" class="cd-time">{{ row.label }}</text>

              <view
                v-else
                class="cd-row"
                :class="row.direction === 'out' ? 'is-out' : 'is-in'"
              >
                <view class="cd-avatar-wrap" aria-hidden="true">
                  <image
                    class="cd-avatar-icon"
                    :src="icon(row.direction === 'out' ? 'user' : 'store')"
                    mode="aspectFit"
                  />
                </view>

                <view class="cd-bubble-col">
                  <view class="cd-bubble-line">
                    <view class="cd-bubble">
                      <text class="cd-bubble-text">{{ row.content }}</text>
                    </view>
                  </view>
                </view>
              </view>
            </view>
          </template>
        </template>
      </template>
    </view>

    <template #footer>
      <view class="cd-composer" :class="{ 'is-disabled': !sendSupported || sending }">
        <textarea
          class="cd-input"
          :value="draft"
          :disabled="!sendSupported || sending"
          :placeholder="sendSupported ? '输入消息' : '发送功能尚未开放'"
          :maxlength="4000"
          :auto-height="true"
          :show-confirm-bar="false"
          :adjust-position="false"
          @input="onDraftInput"
        />
        <HomeButton
          class="cd-send"
          :class="{ 'is-disabled': !canSend }"
          :disabled="!canSend"
          :aria-label="sendSupported ? '发送' : '发送不可用'"
          @click="onSend"
        >
          发送
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { classifyApiError } from '../utils/global-state.js'

/**
 * B11-04 / C07：私信历史（倒序→正序）+ 进页会话批量已读 + 成员发送（门禁开启时）。
 * 发送失败（含 503）不伪造成功；会话创建仍关闭。
 */
const PAGE_SIZE = 20
const sessionId = ref('')
const myPublicId = ref('')
const bootLoading = ref(true)
const loadingHistory = ref(false)
const historyError = ref(false)
const fatalError = ref(null)
const messages = ref([])
const nextBefore = ref(null)
const draft = ref('')
const sendSupported = ref(false)
const sending = ref(false)
const scrollIntoView = ref('')
const nearBottom = ref(true)
const lastBulkUpdated = ref('0')
let listRequestSeq = 0
let historyRequestSeq = 0
let markingRead = false
let sendSeq = 0

const hasMore = computed(() => nextBefore.value != null && nextBefore.value !== '')
const canSend = computed(() => (
  sendSupported.value
  && !sending.value
  && !bootLoading.value
  && !fatalError.value
  && String(draft.value || '').trim().length > 0
))

const emptyState = computed(() => {
  if (fatalError.value || bootLoading.value) return null
  if (messages.value.length) return null
  return {
    title: '暂无聊天消息',
    description: sendSupported.value ? '发送第一条消息开始对话' : '发送功能尚未开放，历史消息将显示在这里',
  }
})

const renderRows = computed(() => {
  const rows = []
  let lastTime = ''
  messages.value.forEach((msg, index) => {
    const time = msg.created_at || ''
    if (time && time !== lastTime) {
      rows.push({
        kind: 'time',
        key: `time-${msg.public_id}-${index}`,
        anchorId: '',
        label: time,
      })
      lastTime = time
    }
    const mine = myPublicId.value && msg.sender_public_id === myPublicId.value
    rows.push({
      kind: 'message',
      key: msg.public_id || `tmp-${index}`,
      anchorId: msgAnchor(msg.public_id),
      direction: mine ? 'out' : 'in',
      content: stripHtml(msg.body_text),
      message_id: msg.public_id,
    })
  })
  return rows
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/chat-detail/${key}.svg`)
}

function stripHtml(value) {
  return String(value || '').replace(/<\/?[^>]+>/g, '')
}

function msgAnchor(id) {
  const safe = String(id || '').replace(/[^a-zA-Z0-9_-]/g, '')
  return safe ? `cd-msg-${safe}` : ''
}

function mapApiError(err) {
  const status = Number(err?.status) || 0
  const code = String(err?.code || '').toUpperCase()
  if (status === 401 || code === 'UNAUTHENTICATED') {
    return {
      title: '请先登录',
      description: '登录后可查看本人私信。',
      retryable: false,
      login: true,
      icon: 'user',
    }
  }
  if (status === 403 || code === 'FORBIDDEN') {
    return {
      title: '无权查看该会话',
      description: '仅可查看本人参与的私信会话。',
      retryable: false,
      icon: 'alert',
    }
  }
  if (status === 404) {
    return {
      title: '会话不存在或无权查看',
      description: err?.message || '请返回会话列表后重试',
      retryable: false,
    }
  }
  if (status === 422) {
    return { title: '请求参数不正确', description: err?.message || '请重试', retryable: true }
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
    title: '消息加载失败',
    description: err?.message || '请检查网络后重新加载',
    retryable: true,
  }
}

function normalizeMessage(row) {
  const id = row?.public_id == null ? '' : String(row.public_id)
  if (!id) return null
  return {
    public_id: id,
    sender_public_id: row?.sender_public_id == null ? '' : String(row.sender_public_id),
    body_text: row?.body_text == null ? '' : String(row.body_text),
    created_at: row?.created_at == null ? '' : String(row.created_at),
    read_at: row?.read_at == null || row.read_at === '' ? null : String(row.read_at),
  }
}

/** 服务端倒序 → 聊天正序 */
function toChronological(descItems) {
  return [...descItems].reverse()
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__chatDetailDebug = {
    sessionId: sessionId.value,
    count: messages.value.length,
    hasMore: hasMore.value,
    nextBefore: nextBefore.value,
    myPublicId: myPublicId.value,
    lastBulkUpdated: lastBulkUpdated.value,
    sendSupported: sendSupported.value,
  }
}

function onDraftInput(event) {
  draft.value = event?.detail?.value ?? event?.target?.value ?? ''
  syncDebug()
}

async function probeSendCapability() {
  if (!sessionId.value) {
    sendSupported.value = false
    return
  }
  try {
    await consumerApi.chatSessions.sendMessage(sessionId.value, {
      idempotency_key: `probe-${Date.now()}`,
      body_text: '',
    })
    sendSupported.value = true
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    // Empty body is INVALID_REQUEST when gate is on; CAPABILITY_DISABLED when closed.
    sendSupported.value = status === 422 || code === 'INVALID_REQUEST'
  }
  syncDebug()
}

async function onSend() {
  if (!canSend.value || !sessionId.value) return
  const text = String(draft.value || '').trim()
  if (!text) return
  sending.value = true
  const key = `send-${Date.now()}-${++sendSeq}`
  try {
    const result = await consumerApi.chatSessions.sendMessage(sessionId.value, {
      idempotency_key: key,
      body_text: text,
    })
    if (!result?.public_id) {
      toast('发送未确认，请稍后重试')
      return
    }
    draft.value = ''
    await fetchLatest()
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    if (status === 503 || code === 'CAPABILITY_DISABLED') {
      sendSupported.value = false
      toast('发送功能尚未开放')
    } else {
      toast(err?.message || '发送失败')
    }
  } finally {
    sending.value = false
    syncDebug()
  }
}

async function ensureMe() {
  if (myPublicId.value) return
  try {
    const me = await consumerApi.auth.me()
    myPublicId.value = me?.public_id == null ? '' : String(me.public_id)
  } catch {
    myPublicId.value = ''
  }
}

/** C07-2：会话内本人可见接收消息批量已读；不含本人发送；幂等保留首次已读时间 */
async function markSessionReadAll() {
  if (markingRead || !sessionId.value) return
  markingRead = true
  try {
    const result = await consumerApi.chatSessions.markAllRead(sessionId.value)
    lastBulkUpdated.value = result?.updated == null ? '0' : String(result.updated)
    /* 气泡 UI 不展示 read_at；真实已读时间由服务端保留，会话列表 onShow 刷新未读 */
    syncDebug()
  } catch {
    /* 批量已读失败不阻断聊天浏览 */
  } finally {
    markingRead = false
  }
}

function scrollToLatest() {
  const last = messages.value[messages.value.length - 1]
  if (!last) return
  scrollIntoView.value = ''
  nextTick(() => {
    setTimeout(() => {
      scrollIntoView.value = msgAnchor(last.public_id)
      nearBottom.value = true
    }, 32)
  })
}

async function fetchLatest() {
  if (!sessionId.value) {
    fatalError.value = {
      title: '缺少会话参数',
      description: '请从私信会话列表进入聊天。',
      retryable: false,
    }
    bootLoading.value = false
    return
  }

  const seq = ++listRequestSeq
  bootLoading.value = true
  historyError.value = false
  fatalError.value = null
  try {
    await ensureMe()
    const data = await consumerApi.chatSessions.messages(sessionId.value, {
      page_size: PAGE_SIZE,
    })
    if (seq !== listRequestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('聊天响应格式无法识别。')

    const chrono = toChronological(data.items.map(normalizeMessage).filter(Boolean))
    messages.value = chrono
    nextBefore.value = data.next_before == null || data.next_before === ''
      ? null
      : String(data.next_before)
    scrollToLatest()
    await markSessionReadAll()
    syncDebug()
  } catch (err) {
    if (seq !== listRequestSeq) return
    messages.value = []
    nextBefore.value = null
    fatalError.value = mapApiError(err)
  } finally {
    if (seq === listRequestSeq) {
      bootLoading.value = false
      syncDebug()
    }
  }
}

async function loadOlder() {
  if (!hasMore.value || loadingHistory.value || bootLoading.value || !sessionId.value) return
  const before = nextBefore.value
  if (!before) return

  const anchorId = messages.value[0]?.public_id || ''
  const seq = ++historyRequestSeq
  loadingHistory.value = true
  historyError.value = false
  try {
    const data = await consumerApi.chatSessions.messages(sessionId.value, {
      before,
      page_size: PAGE_SIZE,
    })
    if (seq !== historyRequestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('历史消息响应格式无法识别。')

    const older = toChronological(data.items.map(normalizeMessage).filter(Boolean))
    const seen = new Set(messages.value.map((row) => row.public_id))
    const merged = older.filter((row) => !seen.has(row.public_id)).concat(messages.value)
    messages.value = merged
    nextBefore.value = data.next_before == null || data.next_before === ''
      ? null
      : String(data.next_before)

    if (anchorId) {
      scrollIntoView.value = ''
      nextTick(() => {
        setTimeout(() => {
          scrollIntoView.value = msgAnchor(anchorId)
        }, 16)
      })
    }
    syncDebug()
  } catch (err) {
    if (seq !== historyRequestSeq) return
    historyError.value = true
    toast(mapApiError(err).description || '历史加载失败')
  } finally {
    if (seq === historyRequestSeq) {
      loadingHistory.value = false
      syncDebug()
    }
  }
}

function reload() {
  messages.value = []
  nextBefore.value = null
  return fetchLatest()
}

function onReachTop() {
  loadOlder()
}

function onScroll(event) {
  const detail = event?.detail || {}
  const top = Number(detail.scrollTop) || 0
  const height = Number(detail.scrollHeight) || 0
  nearBottom.value = height > 0 ? top + 720 >= height - 80 : true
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

  sessionId.value = String(query?.id || query?.session_id || '').trim()
  if (!sessionId.value) {
    bootLoading.value = false
    fatalError.value = {
      title: '缺少会话参数',
      description: '请从私信会话列表进入聊天。',
      retryable: false,
    }
    return
  }
  probeSendCapability()
  fetchLatest()
})

onShow(syncDebug)
</script>

<style scoped src="./chat-detail-page.css"></style>
