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
        :title="navTitle"
        :back-icon="icon('back')"
        fallback-tab="/pages/message-chats/index"
      />
    </template>

    <view class="cd-body">
      <view v-if="bootLoading && !payload" class="cd-boot">正在加载聊天消息…</view>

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
                    :src="icon(row.avatar)"
                    mode="aspectFit"
                  />
                </view>

                <view class="cd-bubble-col">
                  <view class="cd-bubble-line">
                    <HomeButton
                      v-if="row.direction === 'out' && row.status === 'failed'"
                      class="cd-fail-icon-btn"
                      aria-label="发送失败，点击重试"
                      @click="retryMessage(row)"
                    >
                      <image class="cd-fail-icon" :src="icon('alert')" mode="aspectFit" />
                    </HomeButton>
                    <image
                      v-else-if="row.direction === 'out' && row.status === 'pending'"
                      class="cd-pending-icon"
                      :src="icon('clock')"
                      mode="aspectFit"
                      aria-hidden="true"
                    />
                    <view class="cd-bubble">
                      <text class="cd-bubble-text">{{ row.content }}</text>
                    </view>
                  </view>
                  <HomeButton
                    v-if="row.direction === 'out' && row.status === 'failed'"
                    class="cd-fail-text"
                    @click="retryMessage(row)"
                  >
                    发送失败 · 点击重试
                  </HomeButton>
                  <text
                    v-else-if="row.direction === 'out' && row.status === 'pending'"
                    class="cd-pending-text"
                  >
                    发送中…
                  </text>
                </view>
              </view>
            </view>
          </template>
        </template>

        <text v-if="previewNote" class="cd-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="cd-composer" :class="{ 'is-disabled': !canCompose }">
        <textarea
          class="cd-input"
          :value="draft"
          :disabled="!canCompose"
          :placeholder="composerPlaceholder"
          :maxlength="500"
          :auto-height="true"
          :show-confirm-bar="false"
          :adjust-position="false"
          @input="onDraftInput"
          @confirm="sendCurrent"
        />
        <HomeButton
          class="cd-send"
          :class="{ 'is-disabled': !canSend }"
          :disabled="!canSend"
          aria-label="发送"
          @click="sendCurrent"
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

const sessionId = ref('')
const bootLoading = ref(true)
const loadingHistory = ref(false)
const historyError = ref(false)
const sending = ref(false)
const payload = ref(null)
const messages = ref([])
const hasMore = ref(false)
const nextBeforeId = ref('')
const draft = ref('')
const scrollIntoView = ref('')
const nearBottom = ref(true)
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
const forceUnauthorized = ref(false)
const forceUnavailable = ref(false)
const forceForeign = ref(false)
const forceFailedDemo = ref(false)
const forceFailNextSend = ref(false)

let listRequestSeq = 0
let historyRequestSeq = 0
let sendLock = false

const navTitle = computed(() => payload.value?.peer?.peer_name || '私信')

const previewNote = computed(() => {
  if (payload.value?.preview) return payload.value.note || '静态设计示例 · 非真实私信'
  return ''
})

const fatalError = computed(() => {
  const err = payload.value?.error
  if (!err) return null
  if (payload.value?.query_ok === true && messages.value.length) return null
  const code = err.code || ''
  return {
    title: err.title || '消息加载失败',
    description: err.description || '',
    retryable: err.retryable !== false,
    login: code === 'UNAUTHENTICATED',
    icon: code === 'UNAUTHENTICATED' ? 'user' : 'alert',
  }
})

const emptyState = computed(() => {
  if (fatalError.value) return null
  if (messages.value.length) return null
  if (payload.value?.empty) return payload.value.empty
  if (payload.value?.query_ok && !messages.value.length) {
    return {
      title: '暂无聊天消息',
      description: '可以发送一条消息开始交流',
    }
  }
  return null
})

const canCompose = computed(() => (
  !fatalError.value
  && payload.value?.send_supported === true
  && payload.value?.query_ok !== false
))

const canSend = computed(() => (
  canCompose.value
  && !sending.value
  && draft.value.trim().length > 0
))

const composerPlaceholder = computed(() => (
  canCompose.value ? '输入消息' : '暂不可发送'
))

const renderRows = computed(() => {
  const rows = []
  let lastTime = ''
  messages.value.forEach((msg, index) => {
    const time = msg.time_label || ''
    if (time && time !== lastTime) {
      rows.push({
        kind: 'time',
        key: `time-${msg.message_id}-${index}`,
        anchorId: '',
        label: time,
      })
      lastTime = time
    }
    rows.push({
      kind: 'message',
      key: msg.message_id || `tmp-${index}`,
      anchorId: msgAnchor(msg.message_id),
      direction: msg.direction === 'out' ? 'out' : 'in',
      content: msg.content || '',
      status: msg.status || 'sent',
      avatar: msg.sender_avatar_fallback
        || (msg.direction === 'out' ? 'user' : (payload.value?.peer?.avatar_fallback || 'store')),
      message_id: msg.message_id,
      client_msg_id: msg.client_msg_id,
      local_id: msg.local_id,
    })
  })
  return rows
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/chat-detail/${key}.svg`)
}

function msgAnchor(id) {
  const safe = String(id || '').replace(/[^a-zA-Z0-9_-]/g, '')
  return safe ? `cd-msg-${safe}` : ''
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__chatDetailDebug = {
    sessionId: sessionId.value,
    count: messages.value.length,
    hasMore: hasMore.value,
    nextBeforeId: nextBeforeId.value,
    queryOk: payload.value?.query_ok,
    sendSupported: payload.value?.send_supported,
    nearBottom: nearBottom.value,
    loadingHistory: loadingHistory.value,
    bootLoading: bootLoading.value,
    markReadOnView: payload.value?.mark_read_on_view === true,
    onlineAvailable: payload.value?.online_status_available === true,
    readReceiptAvailable: payload.value?.read_receipt_available === true,
  }
}

function mergeMessages(existing, incoming, { prepend = false } = {}) {
  const map = new Map()
  const put = (row) => {
    if (!row) return
    const key = row.message_id || row.local_id || row.client_msg_id
    if (!key) return
    const prev = map.get(key)
    map.set(key, prev ? { ...prev, ...row } : row)
  }
  if (prepend) {
    incoming.forEach(put)
    existing.forEach(put)
  } else {
    existing.forEach(put)
    incoming.forEach(put)
  }
  return Array.from(map.values())
}

function applyListPayload(data, { prepend = false, anchorId = '' } = {}) {
  payload.value = data
  const list = Array.isArray(data.items) ? data.items : []
  if (prepend) {
    messages.value = mergeMessages(messages.value, list, { prepend: true })
  } else {
    messages.value = mergeMessages([], list)
  }
  hasMore.value = data.has_more === true
  nextBeforeId.value = data.next_before_id || (messages.value[0]?.message_id || '')
  historyError.value = false

  if (data.mark_read_on_view === true) {
    console.warn('[chat-detail] mark_read_on_view ignored; view must not auto-mark without confirmed write API')
  }

  nextTick(() => {
    if (prepend && anchorId) {
      scrollIntoView.value = ''
      setTimeout(() => {
        scrollIntoView.value = msgAnchor(anchorId)
      }, 16)
    } else if (!prepend && messages.value.length) {
      const last = messages.value[messages.value.length - 1]
      scrollIntoView.value = ''
      setTimeout(() => {
        scrollIntoView.value = msgAnchor(last.message_id)
        nearBottom.value = true
      }, 32)
    }
    syncDebug()
  })
}

async function fetchLatest() {
  const seq = ++listRequestSeq
  bootLoading.value = true
  historyError.value = false
  try {
    const data = await consumerApi.chatSessions.messages(sessionId.value, {
      page_size: 10,
      empty: forceEmpty.value ? 1 : undefined,
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unauthorized: forceUnauthorized.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      foreign: forceForeign.value ? 1 : undefined,
      failed_demo: forceFailedDemo.value ? 1 : undefined,
      reset: 1,
    })
    if (seq !== listRequestSeq) return
    if (!data || typeof data !== 'object') throw new Error('聊天响应格式无法识别。')
    applyListPayload(data, { prepend: false })
  } catch (err) {
    if (seq !== listRequestSeq) return
    messages.value = []
    hasMore.value = false
    const status = Number(err?.status) || 0
    const code = err?.code || ''
    const unauth = status === 401 || code === 'UNAUTHENTICATED'
    const forbidden = status === 403 || code === 'FORBIDDEN'
    payload.value = {
      query_ok: false,
      send_supported: false,
      preview: true,
      peer: { peer_name: '私信', avatar_fallback: 'store' },
      error: {
        title: unauth
          ? '请先登录'
          : (forbidden
            ? '无权查看该会话'
            : (status === 404 ? '私信服务尚未接入' : '消息加载失败')),
        description: unauth
          ? '登录后可查看本人私信。'
          : (forbidden
            ? '仅可查看本人参与的私信会话。'
            : (err?.message || '请检查网络后重新加载')),
        retryable: !unauth && !forbidden,
        code: unauth ? 'UNAUTHENTICATED' : (forbidden ? 'FORBIDDEN' : (status === 404 ? 'UNAVAILABLE' : 'QUERY_FAILED')),
      },
      note: '静态设计示例 · 非真实私信',
    }
  } finally {
    if (seq === listRequestSeq) {
      bootLoading.value = false
      syncDebug()
    }
  }
}

async function loadOlder() {
  if (!hasMore.value || loadingHistory.value || bootLoading.value || !sessionId.value) return
  const before = nextBeforeId.value || messages.value[0]?.message_id
  if (!before) return

  const anchorId = messages.value[0]?.message_id || ''
  const seq = ++historyRequestSeq
  loadingHistory.value = true
  historyError.value = false
  try {
    const data = await consumerApi.chatSessions.messages(sessionId.value, {
      before,
      page_size: 10,
      empty: forceEmpty.value ? 1 : undefined,
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unauthorized: forceUnauthorized.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      foreign: forceForeign.value ? 1 : undefined,
    })
    if (seq !== historyRequestSeq) return
    if (!data || typeof data !== 'object') throw new Error('历史消息响应格式无法识别。')
    if (data.query_ok === false && data.error) {
      historyError.value = true
      toast(data.error.title || '历史加载失败')
      return
    }
    applyListPayload(data, { prepend: true, anchorId })
  } catch (err) {
    if (seq !== historyRequestSeq) return
    historyError.value = true
    toast(err?.message || '历史加载失败')
  } finally {
    if (seq === historyRequestSeq) {
      loadingHistory.value = false
      syncDebug()
    }
  }
}

function reload() {
  messages.value = []
  hasMore.value = false
  nextBeforeId.value = ''
  return fetchLatest()
}

function onReachTop() {
  loadOlder()
}

function onScroll(event) {
  const detail = event?.detail || {}
  const top = Number(detail.scrollTop) || 0
  const height = Number(detail.scrollHeight) || 0
  // uni scroll-view 不一定给 clientHeight；用阈值估算近底
  nearBottom.value = height > 0 ? top + 720 >= height - 80 : true
  syncDebug()
}

function onDraftInput(event) {
  draft.value = event?.detail?.value ?? event?.target?.value ?? ''
}

function makeClientMsgId() {
  return `cmsg-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
}

function scrollToLatest() {
  const last = messages.value[messages.value.length - 1]
  if (!last) return
  scrollIntoView.value = ''
  nextTick(() => {
    setTimeout(() => {
      scrollIntoView.value = msgAnchor(last.message_id || last.local_id)
      nearBottom.value = true
    }, 16)
  })
}

async function postMessage({ content, clientMsgId, localId, replaceLocal = false }) {
  const text = String(content || '').trim()
  if (!text || !sessionId.value) return

  if (!replaceLocal) {
    const local = {
      message_id: localId,
      local_id: localId,
      client_msg_id: clientMsgId,
      session_id: sessionId.value,
      direction: 'out',
      content_type: 'text',
      content: text,
      time_label: '刚刚',
      status: 'pending',
      sender_avatar_fallback: 'user',
      preview: true,
    }
    messages.value = mergeMessages(messages.value, [local])
    scrollToLatest()
  } else {
    messages.value = messages.value.map((row) => (
      (row.local_id === localId || row.client_msg_id === clientMsgId)
        ? { ...row, status: 'pending', content: text }
        : row
    ))
  }

  sending.value = true
  syncDebug()
  try {
    const data = await consumerApi.chatSessions.sendMessage(sessionId.value, {
      content: text,
      client_msg_id: clientMsgId,
      force_fail: forceFailNextSend.value ? 1 : undefined,
    })
    forceFailNextSend.value = false
    if (!data?.confirmed || !data?.message) {
      throw Object.assign(new Error('发送未确认成功'), { code: 'SEND_UNCONFIRMED', payload: data })
    }
    const confirmed = {
      ...data.message,
      local_id: localId,
      client_msg_id: clientMsgId,
      status: 'sent',
    }
    const filtered = messages.value.filter((row) => (
      row.local_id !== localId
      && row.client_msg_id !== clientMsgId
      && row.message_id !== confirmed.message_id
    ))
    messages.value = mergeMessages(filtered, [confirmed])
    if (nearBottom.value) scrollToLatest()
  } catch (err) {
    forceFailNextSend.value = false
    const failedMsg = err?.payload?.message
    const failed = {
      message_id: failedMsg?.message_id || localId,
      local_id: localId,
      client_msg_id: clientMsgId,
      session_id: sessionId.value,
      direction: 'out',
      content_type: 'text',
      content: failedMsg?.content || text,
      time_label: failedMsg?.time_label || '刚刚',
      status: 'failed',
      sender_avatar_fallback: 'user',
      preview: true,
    }
    messages.value = messages.value.map((row) => (
      (row.local_id === localId || row.client_msg_id === clientMsgId) ? failed : row
    ))
    if (!messages.value.some((row) => row.local_id === localId || row.client_msg_id === clientMsgId)) {
      messages.value = mergeMessages(messages.value, [failed])
    }
    toast(err?.message || '发送失败')
  } finally {
    sending.value = false
    sendLock = false
    syncDebug()
  }
}

function sendCurrent() {
  if (!canSend.value || sendLock) return
  const text = draft.value.trim()
  if (!text) return
  sendLock = true
  const clientMsgId = makeClientMsgId()
  const localId = `local-${clientMsgId}`
  draft.value = ''
  postMessage({ content: text, clientMsgId, localId })
}

function retryMessage(row) {
  if (!row || row.status !== 'failed' || sendLock || sending.value) return
  if (!canCompose.value) {
    toast('暂不可发送')
    return
  }
  // 仅在幂等 client_msg_id 存在时重试，避免盲目重复提交
  const clientMsgId = row.client_msg_id || makeClientMsgId()
  const localId = row.local_id || `local-${clientMsgId}`
  sendLock = true
  postMessage({
    content: row.content,
    clientMsgId,
    localId,
    replaceLocal: true,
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

  sessionId.value = String(query?.id || query?.session_id || '').trim()
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnauthorized.value = query?.demo === 'unauthorized' || query?.unauthorized === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceForeign.value = query?.demo === 'foreign' || query?.foreign === '1'
  forceFailedDemo.value = query?.demo === 'failed' || query?.failed === '1'
  forceFailNextSend.value = query?.fail_next === '1'

  if (!sessionId.value) {
    bootLoading.value = false
    payload.value = {
      query_ok: false,
      send_supported: false,
      preview: true,
      peer: { peer_name: '私信', avatar_fallback: 'store' },
      error: {
        title: '缺少会话参数',
        description: '请从私信会话列表进入聊天。',
        retryable: false,
        code: 'MISSING_SESSION',
      },
      note: '静态设计示例 · 非真实私信',
    }
    return
  }

  fetchLatest()
})

onShow(() => {
  syncDebug()
})
</script>

<style scoped src="./chat-detail-page.css"></style>
