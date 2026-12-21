<template>
  <AppPageLayout class="asr-page" :show-tab-bar="false" @reach-bottom="loadMore">
    <template #nav>
      <AppNavBar
        title="售后记录"
        manual-back
        :back-icon="icon('back')"
        @back="back"
      />
    </template>

    <template #sticky>
      <view class="asr-card asr-filters">
        <HomeButton
          v-for="item in filters"
          :key="item.id"
          class="asr-filter"
          :class="{ 'is-active': activeState === item.id }"
          @click="changeState(item.id)"
        >
          {{ item.id === 'all' ? item.label : afterSalesStateLabel(item.id) }}
        </HomeButton>
      </view>
    </template>

    <view class="asr-body">
      <AppListState
        v-if="bootLoading && !items.length && !fatalError"
        kind="loading"
        title="正在加载售后记录…"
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
          <view v-if="emptyState" class="asr-card asr-state-card">
            <view class="asr-state-icon-wrap">
              <image class="asr-state-icon" :src="icon('empty')" mode="aspectFit" />
            </view>
            <text class="asr-state-title">{{ emptyState.title }}</text>
            <text class="asr-state-desc">{{ emptyState.description }}</text>
          </view>

          <view
            v-for="item in items"
            :key="String(item.id)"
            class="asr-card asr-record"
          >
            <view class="asr-record-head">
              <text class="asr-ticket">售后单号：{{ friendlyRef(item.id) }}</text>
              <text class="asr-status">{{ afterSalesStateLabel(item.state) }}</text>
            </view>

            <view class="asr-product">
              <view class="asr-thumb-fallback">
                <image class="asr-thumb-icon" :src="icon('package')" mode="aspectFit" />
              </view>
              <view class="asr-product-copy">
                <text class="asr-product-name">订单 {{ friendlyRef(item.order_id) }}</text>
                <text v-if="item.request_kind" class="asr-muted">类型：{{ afterSalesKindLabel(item.request_kind) }}</text>
                <text v-if="item.reason_code" class="asr-muted">原因：{{ afterSalesReasonLabel(item.reason_code) }}</text>
              </view>
            </view>

            <view class="asr-amounts">
              <view v-if="item.requested_amount != null && item.requested_amount !== ''" class="asr-amount-row">
                <text class="asr-amount-key">申请退款</text>
                <text class="asr-amount-value">{{ formatAmount(item.requested_amount, item.currency_code) }}</text>
              </view>
              <text class="asr-muted">售后状态不等于退款到账</text>
            </view>

            <view class="asr-actions">
              <text class="asr-date">{{ formatDisplayTime(item.submitted_at || item.created_at, '') }}</text>
              <HomeButton class="asr-progress" @click="openProgress(item)">
                查看进度
              </HomeButton>
            </view>
          </view>

          <view v-if="loadingMore" class="asr-note">加载更多…</view>

          <AppPagination
            v-if="showPager"
            :page="page"
            :page-size="pageSize"
            :total="totalCount"
            :has-more="hasMore"
            :disabled="bootLoading || loadingMore"
            @prev="goPrev"
            @next="goNext"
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
import AppPagination from './AppPagination.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { classifyApiError } from '../utils/global-state.js'
import {
  afterSalesKindLabel,
  afterSalesReasonLabel,
  afterSalesStateLabel,
  formatDisplayTime,
  friendlyRef,
} from '../utils/display-labels.js'

/**
 * B9-08 售后记录：对接真实 GET /after-sales-records
 * 仅展示接口字段；金额保持字符串；不解释为退款到账。
 */
const DEFAULT_FILTERS = [
  { id: 'all', label: '全部' },
]

const bootLoading = ref(false)
const loadingMore = ref(false)
const fatalError = ref(null)
const items = ref([])
const activeState = ref('all')
const page = ref(1)
const pageSize = 20
const totalCount = ref(0)
const filters = ref(DEFAULT_FILTERS.slice())
let requestSeq = 0

const hasMore = computed(() => page.value * pageSize < totalCount.value)
const showPager = computed(() => (
  !bootLoading.value
  && !fatalError.value
  && (items.value.length > 0 || page.value > 1)
))
const emptyState = computed(() => {
  if (fatalError.value || items.value.length || bootLoading.value) return null
  return { title: '暂无售后记录', description: '当前筛选下没有已提交的售后申请' }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/after-sales-records/${key}.svg`)
}

function formatAmount(amount, currency) {
  const value = amount == null ? '' : String(amount)
  if (!value) return '—'
  const code = currency == null || currency === '' ? '' : String(currency)
  return code ? `${code} ${value}` : value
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
    return { kind: 'network', title: '请求参数不正确', description: err?.message || '请调整筛选条件后重试', retryable: true }
  }
  return {
    kind: 'network',
    title: '售后记录加载失败',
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
    const params = {
      page: nextPage,
      page_size: pageSize,
      sort: 'newest',
    }
    if (activeState.value && activeState.value !== 'all') {
      params.state = activeState.value
    }
    const data = await consumerApi.afterSalesRecords.list(params)
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('售后记录响应格式无法识别。')

    const list = data.items.map((row) => ({
      ...row,
      id: row?.id == null ? '' : String(row.id),
      order_id: row?.order_id == null ? '' : String(row.order_id),
      requested_amount: row?.requested_amount == null ? '' : String(row.requested_amount),
      currency_code: row?.currency_code == null ? '' : String(row.currency_code),
      state: row?.state == null ? '' : String(row.state),
    }))

    // 根据返回的 state 动态补充筛选项（仅已出现状态，不编造业务枚举）
    const known = new Map(filters.value.map((f) => [f.id, f]))
    list.forEach((row) => {
      if (row.state && !known.has(row.state)) {
        known.set(row.state, { id: row.state, label: row.state })
      }
    })
    filters.value = [
      { id: 'all', label: '全部' },
      ...[...known.values()].filter((f) => f.id !== 'all'),
    ]

    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    totalCount.value = Number.isFinite(Number(data.total)) ? Number(data.total) : items.value.length

    if (typeof window !== 'undefined') {
      window.__afterSalesRecordsDebug = {
        state: activeState.value,
        count: items.value.length,
        total: totalCount.value,
        page: page.value,
      }
    }
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      items.value = []
      fatalError.value = mapApiError(err)
    } else {
      toast(mapApiError(err).description)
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

function changeState(stateId) {
  if (!stateId || stateId === activeState.value) return
  if (!filters.value.some((item) => item.id === stateId)) return
  activeState.value = stateId
  page.value = 1
  fetchPage(1, { append: false })
}

function loadMore() {
  if (bootLoading.value || loadingMore.value || !hasMore.value) return
  fetchPage(page.value + 1, { append: true })
}

function goPrev() {
  if (page.value <= 1 || bootLoading.value || loadingMore.value) return
  fetchPage(page.value - 1, { append: false })
}

function goNext() {
  if (bootLoading.value || loadingMore.value || !hasMore.value) return
  fetchPage(page.value + 1, { append: false })
}

function openProgress(item) {
  const orderId = item?.order_id
  const refundId = item?.id
  if (!orderId || !refundId) {
    toast('缺少订单或售后编号')
    return
  }
  uni.navigateTo({
    url: `/pages/after-sales-progress/index?order_id=${encodeURIComponent(orderId)}&refund_id=${encodeURIComponent(refundId)}&state=${encodeURIComponent(item.state || '')}`,
    fail: () => toast('售后进度页尚未接通'),
  })
}

function back() {
  uni.navigateBack({
    fail: () => uni.reLaunch({ url: '/pages/mine/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  if (query?.state) activeState.value = String(query.state)
  else if (query?.filter && query.filter !== 'all') activeState.value = String(query.filter)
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

<style scoped src="./after-sales-records-page.css"></style>
