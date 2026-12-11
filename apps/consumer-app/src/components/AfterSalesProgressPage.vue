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
            <text class="asp-status-title">{{ latestState || '售后进度' }}</text>
            <text class="asp-status-desc">状态以服务端事件为准，不表示退款到账</text>
          </view>
        </view>

        <view class="asp-card">
          <text class="asp-heading">售后信息</text>
          <view class="asp-row">
            <text class="asp-row-key">售后单号</text>
            <view class="asp-ticket-wrap">
              <text class="asp-row-value asp-ticket-no">{{ refundId || '暂无' }}</text>
              <HomeButton
                v-if="refundId"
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
            <text class="asp-row-value">{{ orderId || '暂无' }}</text>
          </view>
          <view v-if="hintState" class="asp-row">
            <text class="asp-row-key">列表状态</text>
            <text class="asp-row-value">{{ hintState }}</text>
          </view>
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
          class="asp-footer-btn"
          :class="{ 'is-outline': !!fatalError }"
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
 * B9-09 售后进度：对接真实
 * GET /orders/{id}/after-sales/{refund_id}/events
 * 仅展示事件字段；不把状态解释为退款到账；不伪造金额。
 */
const orderId = ref('')
const refundId = ref('')
const hintState = ref('')
const bootLoading = ref(false)
const loadingMore = ref(false)
const fatalError = ref(null)
const events = ref([])
const page = ref(1)
const pageSize = 20
const totalCount = ref(0)
let requestSeq = 0

const hasMore = computed(() => page.value * pageSize < totalCount.value)
const showPager = computed(() => !bootLoading.value && !fatalError.value && events.value.length > 0 && totalCount.value > pageSize)
const latestState = computed(() => {
  const first = events.value[0]
  if (!first) return hintState.value || ''
  return first.to_state || first.event_kind || hintState.value || ''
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

async function fetchPage(nextPage, { append = false } = {}) {
  if (!orderId.value || !refundId.value) {
    fatalError.value = {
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
        count: events.value.length,
        total: totalCount.value,
        latest: latestState.value,
      }
    }
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      events.value = []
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
  if (!refundId.value) {
    toast('暂无可复制的售后单号')
    return
  }
  uni.setClipboardData({
    data: refundId.value,
    success: () => toast('售后单号已复制'),
    fail: () => toast('复制失败'),
  })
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
