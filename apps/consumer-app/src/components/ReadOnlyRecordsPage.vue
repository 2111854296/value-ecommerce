<template>
  <AppPageLayout class="rr-page" :show-tab-bar="false" @reach-bottom="loadMore">
    <template #nav>
      <AppNavBar
        :title="title"
        manual-back
        :back-icon="assetUrl('static/favorites/back.svg')"
        @back="back"
      />
    </template>

    <view class="rr-body">
      <text class="rr-note">{{ note }}</text>

      <AppListState
        v-if="bootLoading && !items.length && !fatalError"
        kind="loading"
        :title="loadingTitle"
      />

      <template v-else>
        <AppGlobalState
          v-if="fatalError"
          embed
          :kind="fatalError.kind || 'network'"
          :title="fatalError.title"
          :description="fatalError.description"
          :primary-label="fatalError.retryable === false ? '返回上一页' : undefined"
          :primary-action="fatalError.retryable === false ? 'back' : 'retry'"
          @retry="reload"
        />

        <template v-else>
          <AppListState
            v-if="emptyState"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="assetUrl('static/icons/info.svg')"
          />

          <view
            v-for="item in items"
            :key="item._key"
            class="rr-card"
          >
            <view class="rr-record-head">
              <text class="rr-ticket">{{ item.head }}</text>
              <text class="rr-status">{{ item.status }}</text>
            </view>

            <view
              v-for="row in item.rows"
              :key="row.key"
              class="rr-row"
            >
              <text class="rr-key">{{ row.key }}</text>
              <text class="rr-value" :class="{ 'is-amount': row.amount }">{{ row.value }}</text>
            </view>

            <view class="rr-footer">
              <text class="rr-date">{{ item.date }}</text>
              <text class="rr-hint">{{ item.hint }}</text>
            </view>
          </view>

          <view v-if="loadingMore" class="rr-note">加载更多…</view>
          <HomeButton
            v-else-if="hasMore"
            class="rr-load-more"
            @click="loadMore"
          >
            加载更多
          </HomeButton>
          <AppListState
            v-else-if="items.length"
            kind="end"
            title="没有更多记录了"
          />
        </template>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import AppGlobalState from './AppGlobalState.vue'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { classifyApiError } from '../utils/global-state.js'

const props = defineProps({
  kind: {
    type: String,
    required: true,
    validator: (value) => ['invoices', 'paymentObservations', 'membership'].includes(value),
  },
})

const PAGE_SIZE = 20
const bootLoading = ref(false)
const loadingMore = ref(false)
const fatalError = ref(null)
const items = ref([])
const page = ref(1)
const totalCount = ref(0)
let requestSeq = 0

const meta = computed(() => {
  if (props.kind === 'invoices') {
    return {
      title: '发票申请',
      note: '仅展示本人已记录的开票申请；申请状态不等于已开票，也不展示税号/票号。',
      loadingTitle: '正在加载发票申请…',
      emptyTitle: '暂无发票申请',
      emptyDescription: '还没有可展示的开票申请记录',
      failTitle: '发票申请加载失败',
    }
  }
  if (props.kind === 'paymentObservations') {
    return {
      title: '支付观测',
      note: '仅展示已核验的支付观测记录；上报状态与金额不等于到账或结算完成。',
      loadingTitle: '正在加载支付观测…',
      emptyTitle: '暂无支付观测',
      emptyDescription: '当前没有带核验标记的支付观测记录',
      failTitle: '支付观测加载失败',
    }
  }
  return {
    title: '会员记录',
    note: '仅展示已审核的普通会员记录；不等于当前资格、权益或返利。',
    loadingTitle: '正在加载会员记录…',
    emptyTitle: '暂无会员记录',
    emptyDescription: '当前没有已审核的普通会员记录',
    failTitle: '会员记录加载失败',
  }
})

const title = computed(() => meta.value.title)
const note = computed(() => meta.value.note)
const loadingTitle = computed(() => meta.value.loadingTitle)
const hasMore = computed(() => page.value * PAGE_SIZE < totalCount.value)
const emptyState = computed(() => {
  if (fatalError.value || items.value.length || bootLoading.value) return null
  return {
    title: meta.value.emptyTitle,
    description: meta.value.emptyDescription,
  }
})

function formatAmount(amount, currency) {
  const value = amount == null ? '' : String(amount)
  if (!value) return '—'
  const code = currency == null || currency === '' ? '' : String(currency)
  return code ? `${code} ${value}` : value
}

function mapInvoice(row) {
  return {
    _key: String(row?.id || ''),
    head: `申请 ${row?.id || '—'}`,
    status: row?.state || '状态待确认',
    rows: [
      { key: '订单', value: row?.order_id || '—' },
      { key: '抬头', value: row?.header_name || '—' },
      { key: '类型', value: [row?.invoice_kind, row?.header_kind].filter(Boolean).join(' / ') || '—' },
      { key: '申请金额', value: formatAmount(row?.requested_amount, row?.currency_code), amount: true },
    ],
    date: formatTime(row?.updated_at || row?.created_at),
    hint: '不等于已开票',
  }
}

function mapPaymentObservation(row) {
  return {
    _key: String(row?.id || ''),
    head: `观测 ${row?.id || '—'}`,
    status: row?.reported_state || '状态待确认',
    rows: [
      { key: '订单', value: row?.order_id || '—' },
      { key: '上报金额', value: formatAmount(row?.reported_amount, row?.currency_code), amount: true },
      { key: '观测时间', value: formatTime(row?.observed_at) },
      { key: '核验时间', value: formatTime(row?.verified_at) },
    ],
    date: formatTime(row?.created_at),
    hint: '不等于到账',
  }
}

function mapMembership(row) {
  return {
    _key: String(row?.id || ''),
    head: row?.tier_name || row?.tier_code || '会员记录',
    status: row?.record_status || '状态待确认',
    rows: [
      { key: '层级', value: row?.tier_code || '—' },
      { key: '层级状态', value: row?.tier_status || '—' },
      { key: '开始', value: formatTime(row?.starts_at) },
      { key: '结束', value: formatTime(row?.ends_at) },
      { key: '审核时间', value: formatTime(row?.reviewed_at) },
    ],
    date: formatTime(row?.created_at),
    hint: '不等于权益生效',
  }
}

function formatTime(value) {
  if (value == null || value === '') return '—'
  const raw = String(value)
  const matched = raw.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/)
  if (matched) return `${matched[1]} ${matched[2]}`
  return raw
}

function mapRows(list) {
  if (props.kind === 'invoices') return list.map(mapInvoice)
  if (props.kind === 'paymentObservations') return list.map(mapPaymentObservation)
  return list.map(mapMembership)
}

async function fetchApi(params) {
  if (props.kind === 'invoices') return consumerApi.invoices.list(params)
  if (props.kind === 'paymentObservations') return consumerApi.paymentObservations.list(params)
  return consumerApi.membership.list(params)
}

function mapApiError(err) {
  const mapped = classifyApiError(err)
  if (mapped) {
    return {
      kind: mapped.kind,
      title: mapped.title,
      description: mapped.description,
      retryable: mapped.primaryAction === 'retry' || mapped.kind === 'session',
    }
  }
  if (err?.status === 422) {
    return { kind: 'network', title: '请求参数不正确', description: err?.message || '请稍后重试', retryable: true }
  }
  if (err?.status === 503) {
    return { kind: 'network', title: '能力暂未开放', description: err?.message || '服务端能力尚未启用', retryable: true }
  }
  return {
    kind: 'network',
    title: meta.value.failTitle,
    description: err?.message || '请检查网络后重新查询',
    retryable: true,
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else bootLoading.value = true
  if (!append) fatalError.value = null

  try {
    const data = await fetchApi({
      page: nextPage,
      page_size: PAGE_SIZE,
      sort: 'newest',
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('响应格式无法识别。')

    const list = mapRows(data.items)
    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    totalCount.value = Number.isFinite(Number(data.total)) ? Number(data.total) : items.value.length
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      items.value = []
      fatalError.value = mapApiError(err)
    } else {
      uni.showToast({ title: mapApiError(err).description, icon: 'none' })
    }
  } finally {
    if (seq === requestSeq) {
      bootLoading.value = false
      loadingMore.value = false
    }
  }
}

function reload() {
  page.value = 1
  fetchPage(1, { append: false })
}

function loadMore() {
  if (bootLoading.value || loadingMore.value || !hasMore.value) return
  fetchPage(page.value + 1, { append: true })
}

function back() {
  uni.navigateBack({
    fail: () => uni.reLaunch({ url: '/pages/mine/index' }),
  })
}

onLoad(() => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  reload()
})

onPullDownRefresh(async () => {
  try {
    await fetchPage(1, { append: false })
  } finally {
    try { uni.stopPullDownRefresh() } catch { /* */ }
  }
})
</script>

<style scoped src="./readonly-records-page.css"></style>
