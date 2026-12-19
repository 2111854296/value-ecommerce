<template>
  <AppPageLayout class="sec-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="账户与安全"
        :back-icon="icon('back')"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="sec-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载安全状态…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('info')"
        action-label="重新加载"
        @action="reload"
      />
      <template v-else-if="item">
        <view class="sec-card">
          <HomeButton
            v-for="row in rows"
            :key="row.id"
            class="sec-row"
            @click="openRow(row)"
          >
            <view class="sec-icon-wrap">
              <image class="sec-icon" :src="icon(row.icon)" mode="aspectFit" aria-hidden="true" />
            </view>
            <view class="sec-copy">
              <text class="sec-title">{{ row.label }}</text>
              <text class="sec-status" :class="`is-${row.status_tone}`">{{ row.status_label }}</text>
            </view>
            <image class="sec-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
          </HomeButton>
        </view>
        <text v-if="previewNote" class="sec-note">{{ previewNote }}</text>

        <!-- C08-1：本人会话历史（仅 state/时间；无设备/IP/强制退出） -->
        <view class="sec-section">
          <text class="sec-section-title">登录会话</text>
          <text class="sec-section-hint">仅展示本人会话状态与时间，不含设备型号、登录地点或当前设备标识</text>

          <AppListState
            v-if="sessionsLoading && !sessionItems.length"
            kind="loading"
            title="正在加载会话…"
          />
          <AppListState
            v-else-if="sessionsError"
            kind="error"
            :title="sessionsError.title"
            :description="sessionsError.description"
            :icon-src="icon('info')"
            :action-label="sessionsError.retryable !== false ? '重新加载' : ''"
            @action="reloadSessions"
          />
          <AppListState
            v-else-if="sessionsEmpty"
            kind="empty"
            title="暂无会话记录"
            description="登录后将在此显示本人会话状态"
            :icon-src="icon('shield')"
          />
          <template v-else>
            <view class="sec-card sec-sessions">
              <view
                v-for="(session, index) in sessionItems"
                :key="sessionKey(session, index)"
                class="sec-session"
              >
                <view class="sec-session-head">
                  <text class="sec-session-state" :class="`is-${session.state}`">
                    {{ stateLabel(session.state) }}
                  </text>
                </view>
                <text class="sec-session-meta">创建时间 {{ formatDisplayTime(session.created_at) }}</text>
                <text class="sec-session-meta">到期时间 {{ formatDisplayTime(session.expires_at) }}</text>
                <text v-if="session.revoked_at" class="sec-session-meta">
                  撤销时间 {{ formatDisplayTime(session.revoked_at) }}
                </text>
              </view>
            </view>
            <AppListState v-if="sessionsLoading" kind="more" title="正在加载…" />
            <AppPagination
              v-if="showSessionsPager"
              :page="sessionsPage"
              :page-size="SESSIONS_PAGE_SIZE"
              :total="sessionsTotal"
              :has-more="sessionsHasMore"
              :disabled="sessionsLoading"
              @prev="goSessionsPrev"
              @next="goSessionsNext"
            />
          </template>
          <text class="sec-note">暂不支持指定会话强制退出；不展示设备或地理位置。</text>
        </view>

        <!-- C08-2：本人账户安全事件（仅种类/结果/渠道/时间；非完整登录审计） -->
        <view class="sec-section">
          <text class="sec-section-title">安全记录</text>
          <text class="sec-section-hint">仅展示已落库的安全事件种类、结果、渠道与时间；不是完整登录审计，不含设备、地点或内部原因码</text>

          <AppListState
            v-if="eventsLoading && !eventItems.length"
            kind="loading"
            title="正在加载安全记录…"
          />
          <AppListState
            v-else-if="eventsError"
            kind="error"
            :title="eventsError.title"
            :description="eventsError.description"
            :icon-src="icon('info')"
            :action-label="eventsError.retryable !== false ? '重新加载' : ''"
            @action="reloadEvents"
          />
          <AppListState
            v-else-if="eventsEmpty"
            kind="empty"
            title="暂无安全记录"
            description="已记录的安全事件将显示在这里"
            :icon-src="icon('shield')"
          />
          <template v-else>
            <view class="sec-card sec-events">
              <view
                v-for="(event, index) in eventItems"
                :key="eventKey(event, index)"
                class="sec-event"
              >
                <view class="sec-event-head">
                  <text class="sec-event-kind">{{ eventKindLabel(event.event_kind) }}</text>
                  <text class="sec-event-outcome" :class="`is-${event.outcome}`">
                    {{ outcomeLabel(event.outcome) }}
                  </text>
                </view>
                <text class="sec-event-meta">时间 {{ formatDisplayTime(event.created_at) }}</text>
                <text class="sec-event-meta">渠道 {{ channelLabel(event.channel) }}</text>
              </view>
            </view>
            <AppListState v-if="eventsLoading" kind="more" title="正在加载…" />
            <AppPagination
              v-if="showEventsPager"
              :page="eventsPage"
              :page-size="EVENTS_PAGE_SIZE"
              :total="eventsTotal"
              :has-more="eventsHasMore"
              :disabled="eventsLoading"
              @prev="goEventsPrev"
              @next="goEventsNext"
            />
          </template>
        </view>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import AppPagination from './AppPagination.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { classifyApiError } from '../utils/global-state.js'
import { formatDisplayTime } from '../utils/display-labels.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'

const SESSIONS_PAGE_SIZE = 20
const EVENTS_PAGE_SIZE = 20
const STATE_LABELS = {
  active: '有效会话',
  expired: '已过期',
  revoked: '已撤销',
}
/** 仅映射已知 event_kind；未知值原样展示，不编造业务含义 */
const EVENT_KIND_LABELS = {
  login: '登录',
  logout: '退出登录',
  register: '注册',
  password_change: '修改密码',
  password_reset: '重置密码',
  session_revoke: '会话撤销',
}
const CHANNEL_LABELS = {
  password: '密码登录',
  app: 'APP',
  h5: 'H5',
  sms: '短信验证码',
  wechat: '微信',
}
const OUTCOME_LABELS = {
  success: '成功',
  failure: '失败',
  observed: '已记录',
}

const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)

const sessionsLoading = ref(false)
const sessionsError = ref(null)
const sessionItems = ref([])
const sessionsPage = ref(1)
const sessionsTotal = ref(0)
let sessionsSeq = 0

const eventsLoading = ref(false)
const eventsError = ref(null)
const eventItems = ref([])
const eventsPage = ref(1)
const eventsTotal = ref(0)
let eventsSeq = 0

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '安全中心加载失败',
    description: err?.description || '请检查网络后重试',
  }
})

const sessionsEmpty = computed(() => (
  !sessionsLoading.value
  && !sessionsError.value
  && sessionItems.value.length === 0
  && sessionsTotal.value === 0
))
const sessionsHasMore = computed(() => sessionsPage.value * SESSIONS_PAGE_SIZE < sessionsTotal.value)
const showSessionsPager = computed(() => (
  !sessionsError.value
  && sessionsTotal.value > SESSIONS_PAGE_SIZE
))

const eventsEmpty = computed(() => (
  !eventsLoading.value
  && !eventsError.value
  && eventItems.value.length === 0
  && eventsTotal.value === 0
))
const eventsHasMore = computed(() => eventsPage.value * EVENTS_PAGE_SIZE < eventsTotal.value)
const showEventsPager = computed(() => (
  !eventsError.value
  && eventsTotal.value > EVENTS_PAGE_SIZE
))

const rows = computed(() => {
  if (!item.value) return []
  return [
    {
      id: 'password',
      icon: 'lock',
      label: item.value.password?.label || '登录密码',
      status_label: item.value.password?.status_label || '待确认',
      status_tone: item.value.password?.status_tone || 'unknown',
      path: item.value.password?.path,
      available: item.value.password?.available !== false,
    },
    {
      id: 'phone',
      icon: 'shield',
      label: item.value.phone?.label || '绑定手机号',
      status_label: item.value.phone?.status_label || '待确认',
      status_tone: item.value.phone?.status_tone || 'unknown',
      path: item.value.phone?.path,
      available: item.value.phone?.available !== false,
    },
    {
      id: 'delete',
      icon: 'info',
      label: item.value.delete_account?.label || '账号注销',
      status_label: item.value.delete_account?.status_label || '待确认',
      status_tone: item.value.delete_account?.status_tone || 'blocked',
      path: item.value.delete_account?.path,
      available: item.value.delete_account?.available !== false,
    },
  ]
})

function icon(name) {
  return assetUrl(`static/security/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

function stateLabel(state) {
  const key = String(state || '')
  return STATE_LABELS[key] || '未知状态'
}

function eventKindLabel(kind) {
  const key = String(kind || '')
  return EVENT_KIND_LABELS[key] || key || '—'
}

function outcomeLabel(outcome) {
  const key = String(outcome || '')
  return OUTCOME_LABELS[key] || key || '—'
}

function channelLabel(channel) {
  if (channel == null || channel === '') return '未记录'
  const key = String(channel).trim().toLowerCase()
  return CHANNEL_LABELS[key] || String(channel)
}

function sessionKey(session, index) {
  return [
    session?.created_at || '',
    session?.expires_at || '',
    session?.revoked_at || '',
    session?.state || '',
    String(index),
  ].join('|')
}

function eventKey(event, index) {
  return [
    event?.event_kind || '',
    event?.outcome || '',
    event?.channel || '',
    event?.created_at || '',
    String(index),
  ].join('|')
}

function normalizeSession(row) {
  const state = String(row?.state || '')
  return {
    created_at: row?.created_at == null ? '' : String(row.created_at),
    expires_at: row?.expires_at == null ? '' : String(row.expires_at),
    revoked_at: row?.revoked_at == null || row.revoked_at === '' ? null : String(row.revoked_at),
    state: ['active', 'expired', 'revoked'].includes(state) ? state : '',
  }
}

function normalizeEvent(row) {
  const kind = row?.event_kind == null ? '' : String(row.event_kind)
  const outcome = row?.outcome == null ? '' : String(row.outcome)
  if (!kind || !outcome) return null
  return {
    event_kind: kind,
    outcome,
    channel: row?.channel == null || row.channel === '' ? null : String(row.channel),
    created_at: row?.created_at == null ? '' : String(row.created_at),
  }
}

function mapSessionsError(err) {
  if (err?.status === 422 || err?.code === 'INVALID_REQUEST' || err?.code === 'HTTP_422') {
    return {
      title: '请求参数不正确',
      description: err?.message || '请调整分页后重试',
      retryable: true,
    }
  }
  if (err?.status === 404 || err?.code === 'HTTP_404' || err?.code === 'NOT_FOUND') {
    return {
      title: '会话接口尚未开放',
      description: err?.message || '生产环境可能尚未发布该接口；隔离联调需配置 CONSUMER_API_ORIGIN',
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
    title: '会话加载失败',
    description: err?.message || '请检查网络后重试',
    retryable: true,
  }
}

function mapEventsError(err) {
  if (err?.status === 422 || err?.code === 'INVALID_REQUEST' || err?.code === 'HTTP_422') {
    return {
      title: '请求参数不正确',
      description: err?.message || '请调整分页或日期后重试',
      retryable: true,
    }
  }
  if (err?.status === 404 || err?.code === 'HTTP_404' || err?.code === 'NOT_FOUND') {
    return {
      title: '安全记录接口尚未开放',
      description: err?.message || '生产环境可能尚未发布该接口；隔离联调需配置 CONSUMER_API_ORIGIN',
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
    title: '安全记录加载失败',
    description: err?.message || '请检查网络后重试',
    retryable: true,
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__securityCenterDebug = {
    queryOk: payload.value?.query_ok,
    rowCount: rows.value.length,
    preview: payload.value?.preview === true,
    sessions: {
      count: sessionItems.value.length,
      total: sessionsTotal.value,
      page: sessionsPage.value,
      error: sessionsError.value?.title || null,
    },
    events: {
      count: eventItems.value.length,
      total: eventsTotal.value,
      page: eventsPage.value,
      error: eventsError.value?.title || null,
    },
  }
}

async function fetchSessions(nextPage = 1) {
  const seq = ++sessionsSeq
  sessionsLoading.value = true
  sessionsError.value = null
  try {
    const data = await consumerApi.accountSecurity.sessions({
      page: nextPage,
      page_size: SESSIONS_PAGE_SIZE,
    })
    if (seq !== sessionsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('会话响应格式无法识别。')

    sessionItems.value = data.items.map(normalizeSession).filter((row) => row.state)
    sessionsPage.value = Number(data.page) || nextPage
    sessionsTotal.value = Number.isFinite(Number(data.total))
      ? Number(data.total)
      : sessionItems.value.length
    syncDebug()
  } catch (err) {
    if (seq !== sessionsSeq) return
    sessionItems.value = []
    sessionsTotal.value = 0
    sessionsPage.value = nextPage
    sessionsError.value = mapSessionsError(err)
    syncDebug()
  } finally {
    if (seq === sessionsSeq) sessionsLoading.value = false
  }
}

function reloadSessions() {
  return fetchSessions(1)
}

function goSessionsPrev() {
  if (sessionsPage.value <= 1 || sessionsLoading.value) return
  fetchSessions(sessionsPage.value - 1)
}

function goSessionsNext() {
  if (!sessionsHasMore.value || sessionsLoading.value) return
  fetchSessions(sessionsPage.value + 1)
}

async function fetchEvents(nextPage = 1) {
  const seq = ++eventsSeq
  eventsLoading.value = true
  eventsError.value = null
  try {
    const data = await consumerApi.accountSecurity.securityEvents({
      page: nextPage,
      page_size: EVENTS_PAGE_SIZE,
      sort: 'newest',
    })
    if (seq !== eventsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('安全记录响应格式无法识别。')

    eventItems.value = data.items.map(normalizeEvent).filter(Boolean)
    eventsPage.value = Number(data.page) || nextPage
    eventsTotal.value = Number.isFinite(Number(data.total))
      ? Number(data.total)
      : eventItems.value.length
    syncDebug()
  } catch (err) {
    if (seq !== eventsSeq) return
    eventItems.value = []
    eventsTotal.value = 0
    eventsPage.value = nextPage
    eventsError.value = mapEventsError(err)
    syncDebug()
  } finally {
    if (seq === eventsSeq) eventsLoading.value = false
  }
}

function reloadEvents() {
  return fetchEvents(1)
}

function goEventsPrev() {
  if (eventsPage.value <= 1 || eventsLoading.value) return
  fetchEvents(eventsPage.value - 1)
}

function goEventsNext() {
  if (!eventsHasMore.value || eventsLoading.value) return
  fetchEvents(eventsPage.value + 1)
}

async function reload() {
  bootLoading.value = true
  try {
    if (hasRealConsumerApi()) {
      payload.value = {
        query_ok: true,
        preview: false,
        item: {
          password: { label: '登录密码', status_label: '契约未交付', status_tone: 'unknown', available: false },
          phone: { label: '绑定手机号', status_label: '契约未交付', status_tone: 'unknown', available: false },
          delete_account: { label: '账号注销', status_label: '契约未交付', status_tone: 'blocked', available: false },
        },
      }
      syncDebug()
      await Promise.all([fetchSessions(1), fetchEvents(1)])
      return
    }
    const data = await consumerApi.accountSecurity.center({
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    payload.value = data
    syncDebug()
    if (data?.query_ok === true && data?.item) {
      await Promise.all([fetchSessions(1), fetchEvents(1)])
    } else {
      sessionItems.value = []
      sessionsTotal.value = 0
      sessionsError.value = null
      eventItems.value = []
      eventsTotal.value = 0
      eventsError.value = null
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: {
        title: '安全中心加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
    }
    sessionItems.value = []
    sessionsTotal.value = 0
    sessionsError.value = null
    eventItems.value = []
    eventsTotal.value = 0
    eventsError.value = null
  } finally {
    bootLoading.value = false
  }
}

function openRow(row) {
  if (!row?.available || !row?.path) {
    toast(row?.status_label || '入口尚未接入')
    return
  }
  uni.navigateTo({
    url: row.path,
    fail: () => toast('页面尚未接通'),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/settings/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  reload()
})

onShow(() => {
  if (!bootLoading.value && payload.value) reload()
})
</script>

<style scoped src="./security-center-page.css"></style>
