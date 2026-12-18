<template>
  <AppPageLayout class="asp-page" :show-tab-bar="false" :footer-visible="true" @reach-bottom="loadMore">
    <template #nav>
      <AppNavBar
        title="售后进度"
        manual-back
        :back-icon="icon('back')"
        @back="backToRecords"
      />
    </template>

    <view class="asp-body">
      <view v-if="bootLoading && !events.length && !fatalError" class="asp-boot">正在查询售后进度…</view>

      <template v-else-if="fatalError">
        <AppGlobalState
          embed
          :kind="fatalError.kind || 'network'"
          :title="fatalError.title"
          :description="fatalError.description"
          :primary-label="fatalError.retryable === false ? '返回上一页' : undefined"
          :primary-action="fatalError.retryable === false ? 'back' : 'retry'"
          @retry="reload"
        />
      </template>

      <template v-else>
        <view class="asp-card asp-status">
          <view class="asp-status-icon-wrap">
            <image class="asp-status-icon" :src="icon('clock')" mode="aspectFit" />
          </view>
          <view class="asp-status-copy">
            <text class="asp-status-title">{{ displayState || '售后进度' }}</text>
            <text class="asp-status-desc">状态以服务端为准，申请金额不表示退款到账</text>
          </view>
        </view>

        <view class="asp-card">
          <text class="asp-heading">售后信息</text>
          <view class="asp-row">
            <text class="asp-row-key">售后单号</text>
            <view class="asp-ticket-wrap">
              <text class="asp-row-value asp-ticket-no">{{ displayRefundId || '暂无' }}</text>
              <HomeButton
                v-if="displayRefundId"
                class="asp-copy"
                aria-label="复制售后单号"
                @click="copyTicket"
              >
                <image class="asp-copy-icon" :src="icon('copy')" mode="aspectFit" />
              </HomeButton>
            </view>
          </view>
          <view class="asp-row">
            <text class="asp-row-key">订单编号</text>
            <text class="asp-row-value">{{ displayOrderId || '暂无' }}</text>
          </view>
          <view v-if="detail?.request_kind" class="asp-row">
            <text class="asp-row-key">申请类型</text>
            <text class="asp-row-value">{{ detail.request_kind }}</text>
          </view>
          <view v-if="detail?.reason_code" class="asp-row">
            <text class="asp-row-key">原因编码</text>
            <text class="asp-row-value">{{ detail.reason_code }}</text>
          </view>
          <view v-if="detail?.buyer_explanation" class="asp-row">
            <text class="asp-row-key">买家说明</text>
            <text class="asp-row-value">{{ detail.buyer_explanation }}</text>
          </view>
          <view v-if="requestedAmountLabel" class="asp-row">
            <text class="asp-row-key">申请退款</text>
            <text class="asp-row-value">{{ requestedAmountLabel }}</text>
          </view>
          <view v-if="detail?.submitted_at" class="asp-row">
            <text class="asp-row-key">提交时间</text>
            <text class="asp-row-value">{{ detail.submitted_at }}</text>
          </view>
          <view v-if="!detail && hintState" class="asp-row">
            <text class="asp-row-key">列表状态</text>
            <text class="asp-row-value">{{ hintState }}</text>
          </view>
          <text class="asp-amount-note">申请退款金额不等于实际到账</text>
        </view>

        <view class="asp-card">
          <text class="asp-heading">申请商品</text>
          <text class="asp-amount-note">仅展示已提交申请的商品明细；申请数量/金额不等于退款到账</text>
          <view v-if="lineItemsLoading && !lineItems.length" class="asp-empty-events">正在加载商品明细…</view>
          <view v-else-if="lineItemsError" class="asp-empty-events">{{ lineItemsError }}</view>
          <view v-else-if="!lineItems.length" class="asp-empty-events">暂无申请商品明细</view>
          <view v-else class="asp-line-list">
            <view
              v-for="(item, index) in lineItems"
              :key="`${item.order_item_id}-${index}`"
              class="asp-line-row"
            >
              <text class="asp-line-name">{{ item.sku_name_snapshot || '—' }}</text>
              <text class="asp-line-meta">申请数量 {{ item.requested_quantity || '—' }}</text>
              <text class="asp-line-meta">申请金额 {{ item.requested_amount || '—' }}</text>
              <text class="asp-line-meta">明细 {{ item.order_item_id || '—' }} · {{ item.created_at || '' }}</text>
            </view>
          </view>
          <AppPagination
            v-if="showLineItemsPager"
            :page="lineItemsPage"
            :page-size="lineItemsPageSize"
            :total="lineItemsTotal"
            :has-more="lineItemsHasMore"
            :disabled="lineItemsLoading"
            @prev="goLineItemsPrev"
            @next="goLineItemsNext"
          />
        </view>

        <view class="asp-card">
          <text class="asp-heading">处理进度</text>
          <view v-if="events.length" class="asp-timeline">
            <view
              v-for="(event, index) in events"
              :key="String(event.id)"
              class="asp-event"
              :class="{ 'is-latest': index === 0 }"
            >
              <view class="asp-node" />
              <text class="asp-event-title">{{ event.event_kind || '状态变更' }}</text>
              <text class="asp-event-desc">
                {{ formatTransition(event.from_state, event.to_state) }}
              </text>
              <text class="asp-event-time">{{ event.created_at || '' }}</text>
            </view>
          </view>
          <view v-else class="asp-empty-events">暂无处理记录</view>
          <view v-if="loadingMore" class="asp-boot">加载更多…</view>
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
        </view>
      </template>
    </view>

    <template #footer>
      <view class="asp-footer">
        <HomeButton
          v-if="canWithdraw"
          class="asp-footer-btn"
          :class="{ 'is-disabled': withdrawing }"
          :disabled="withdrawing"
          @click="withdraw"
        >
          {{ withdrawing ? '撤回中…' : '撤回申请' }}
        </HomeButton>
        <HomeButton
          class="asp-footer-btn"
          :class="{ 'is-outline': !!fatalError || canWithdraw }"
          @click="backToRecords"
        >
          返回售后记录
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import AppGlobalState from './AppGlobalState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import AppPagination from './AppPagination.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { classifyApiError } from '../utils/global-state.js'

/**
 * B9-09 / C06-1 / C04-2 售后进度：
 * GET /orders/{id}/after-sales/{refund_id}
 * GET /orders/{id}/after-sales/{refund_id}/events
 * GET /orders/{id}/after-sales/{refund_id}/items
 * 仅展示服务端字段；申请金额≠到账；不暴露内部审核备注。
 */
const orderId = ref('')
const refundId = ref('')
const hintState = ref('')
const bootLoading = ref(false)
const loadingMore = ref(false)
const fatalError = ref(null)
const detail = ref(null)
const events = ref([])
const page = ref(1)
const pageSize = 20
const totalCount = ref(0)
const lineItems = ref([])
const lineItemsPage = ref(1)
const lineItemsPageSize = 20
const lineItemsTotal = ref(0)
const lineItemsLoading = ref(false)
const lineItemsError = ref('')
const withdrawing = ref(false)
let requestSeq = 0
let lineItemsSeq = 0

const hasMore = computed(() => page.value * pageSize < totalCount.value)
const showPager = computed(() => !bootLoading.value && !fatalError.value && events.value.length > 0 && totalCount.value > pageSize)
const lineItemsHasMore = computed(() => lineItemsPage.value * lineItemsPageSize < lineItemsTotal.value)
const showLineItemsPager = computed(() => (
  !lineItemsLoading.value
  && !lineItemsError.value
  && lineItems.value.length > 0
  && lineItemsTotal.value > lineItemsPageSize
))
const displayRefundId = computed(() => (detail.value?.id ? String(detail.value.id) : refundId.value))
const displayOrderId = computed(() => (detail.value?.order_id ? String(detail.value.order_id) : orderId.value))
const latestState = computed(() => {
  const first = events.value[0]
  if (!first) return detail.value?.state || hintState.value || ''
  return first.to_state || first.event_kind || detail.value?.state || hintState.value || ''
})
const displayState = computed(() => detail.value?.state || latestState.value || '')
const canWithdraw = computed(() => String(displayState.value || '') === 'submitted' && !!orderId.value && !!refundId.value)
const requestedAmountLabel = computed(() => {
  const amount = detail.value?.requested_amount
  if (amount == null || amount === '') return ''
  const code = detail.value?.currency_code == null || detail.value.currency_code === ''
    ? ''
    : String(detail.value.currency_code)
  return code ? `${code} ${String(amount)}` : String(amount)
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/after-sales-progress/${key}.svg`)
}

function formatTransition(fromState, toState) {
  const from = fromState == null || fromState === '' ? '—' : String(fromState)
  const to = toState == null || toState === '' ? '—' : String(toState)
  return `${from} → ${to}`
}

function mapApiError(err) {
  const mapped = classifyApiError(err)
  if (mapped) {
    return {
      kind: mapped.kind,
      title: mapped.title,
      description: mapped.description,
      retryable: mapped.kind !== 'access' && err?.status !== 404,
    }
  }
  return {
    kind: 'network',
    title: '售后进度查询失败',
    description: err?.message || '请检查网络后重新查询',
    retryable: true,
  }
}

function normalizeDetail(record) {
  if (!record || typeof record !== 'object') return null
  return {
    id: record.id == null ? '' : String(record.id),
    order_id: record.order_id == null ? '' : String(record.order_id),
    request_kind: record.request_kind == null ? '' : String(record.request_kind),
    reason_code: record.reason_code == null ? '' : String(record.reason_code),
    buyer_explanation: record.buyer_explanation == null ? '' : String(record.buyer_explanation),
    requested_amount: record.requested_amount == null ? '' : String(record.requested_amount),
    currency_code: record.currency_code == null ? '' : String(record.currency_code),
    state: record.state == null ? '' : String(record.state),
    submitted_at: record.submitted_at == null ? '' : String(record.submitted_at),
    created_at: record.created_at == null ? '' : String(record.created_at),
    updated_at: record.updated_at == null ? '' : String(record.updated_at),
  }
}

async function fetchDetail() {
  const data = await consumerApi.orders.afterSalesDetail(orderId.value, refundId.value)
  const record = normalizeDetail(data?.record)
  if (!record?.id) throw new Error('售后详情响应格式无法识别。')
  detail.value = record
  if (record.order_id) orderId.value = record.order_id
  if (record.id) refundId.value = record.id
}

async function fetchLineItems(nextPage = 1) {
  if (!orderId.value || !refundId.value) {
    lineItems.value = []
    lineItemsTotal.value = 0
    lineItemsError.value = ''
    return
  }
  const seq = ++lineItemsSeq
  lineItemsLoading.value = true
  lineItemsError.value = ''
  try {
    const data = await consumerApi.orders.afterSalesItems(orderId.value, refundId.value, {
      page: nextPage,
      page_size: lineItemsPageSize,
      sort: 'newest',
    })
    if (seq !== lineItemsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('售后商品响应格式无法识别。')
    lineItems.value = data.items.map((row) => ({
      order_item_id: row?.order_item_id == null ? '' : String(row.order_item_id),
      sku_name_snapshot: row?.sku_name_snapshot == null ? '' : String(row.sku_name_snapshot),
      created_at: row?.created_at == null ? '' : String(row.created_at),
      requested_quantity: row?.requested_quantity == null ? '' : String(row.requested_quantity),
      requested_amount: row?.requested_amount == null ? '' : String(row.requested_amount),
    })).filter((row) => row.order_item_id)
    lineItemsPage.value = Number(data.page) || nextPage
    lineItemsTotal.value = Number.isFinite(Number(data.total)) ? Number(data.total) : lineItems.value.length
  } catch (err) {
    if (seq !== lineItemsSeq) return
    lineItems.value = []
    lineItemsTotal.value = 0
    lineItemsError.value = err?.message || '售后商品查询失败'
  } finally {
    if (seq === lineItemsSeq) lineItemsLoading.value = false
  }
}

function goLineItemsPrev() {
  if (lineItemsPage.value <= 1 || lineItemsLoading.value) return
  fetchLineItems(lineItemsPage.value - 1)
}

function goLineItemsNext() {
  if (lineItemsLoading.value || !lineItemsHasMore.value) return
  fetchLineItems(lineItemsPage.value + 1)
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (!orderId.value || !refundId.value) {
    fatalError.value = {
      kind: 'access',
      title: '售后进度查询失败',
      description: '缺少订单编号或售后编号',
      retryable: false,
    }
    return
  }

  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else bootLoading.value = true
  if (!append) fatalError.value = null

  try {
    if (!append) {
      await fetchDetail()
      if (seq !== requestSeq) return
      await fetchLineItems(1)
      if (seq !== requestSeq) return
    }

    const data = await consumerApi.orders.afterSalesEvents(orderId.value, refundId.value, {
      page: nextPage,
      page_size: pageSize,
      sort: 'newest',
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('售后进度响应格式无法识别。')

    const list = data.items.map((row) => ({
      ...row,
      id: row?.id == null ? '' : String(row.id),
      event_kind: row?.event_kind == null ? '' : String(row.event_kind),
      from_state: row?.from_state == null ? '' : String(row.from_state),
      to_state: row?.to_state == null ? '' : String(row.to_state),
      created_at: row?.created_at == null ? '' : String(row.created_at),
    }))
    events.value = append ? events.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    totalCount.value = Number.isFinite(Number(data.total)) ? Number(data.total) : events.value.length

    if (typeof window !== 'undefined') {
      window.__afterSalesProgressDebug = {
        orderId: orderId.value,
        refundId: refundId.value,
        state: detail.value?.state || '',
        amount: detail.value?.requested_amount || '',
        count: events.value.length,
        total: totalCount.value,
        latest: latestState.value,
        lineItems: lineItems.value.length,
        lineItemsTotal: lineItemsTotal.value,
      }
    }
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      detail.value = null
      events.value = []
      lineItems.value = []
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

function copyTicket() {
  const text = displayRefundId.value
  if (!text) {
    toast('暂无可复制的售后单号')
    return
  }
  uni.setClipboardData({
    data: text,
    success: () => toast('售后单号已复制'),
    fail: () => toast('复制失败'),
  })
}

async function withdraw() {
  if (!canWithdraw.value || withdrawing.value) return
  withdrawing.value = true
  try {
    const data = await consumerApi.orders.withdrawAfterSales(orderId.value, refundId.value, {
      idempotency_key: `withdraw-${Date.now()}`.toLowerCase(),
    })
    const record = data?.record || data
    if (!record?.id || record.state !== 'withdrawn') {
      toast('撤回未确认')
      return
    }
    toast('已撤回申请')
    hintState.value = 'withdrawn'
    await reload()
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    if (status === 503 || code === 'CAPABILITY_DISABLED') toast('撤回能力尚未开放')
    else if (status === 409) toast('当前状态不可撤回')
    else toast(err?.message || '撤回失败')
  } finally {
    withdrawing.value = false
  }
}

function backToRecords() {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/after-sales-records/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  orderId.value = query?.order_id == null ? '' : String(query.order_id)
  refundId.value = query?.refund_id == null && query?.id == null
    ? ''
    : String(query.refund_id ?? query.id)
  hintState.value = query?.state == null ? '' : String(query.state)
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

<style scoped src="./after-sales-progress-page.css"></style>
