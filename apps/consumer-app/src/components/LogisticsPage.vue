<template>
  <AppPageLayout
    class="lg-page"
    :show-tab-bar="false"
    :footer-visible="true"
    @reach-bottom="loadMoreEvents"
  >
    <template #nav>
      <AppNavBar
        title="物流详情"
        manual-back
        :back-icon="icon('back')"
        @back="back"
      />
    </template>

    <view class="lg-body">
      <view v-if="bootLoading" class="lg-state">正在查询物流信息…</view>
      <AppGlobalState
        v-else-if="loadError"
        embed
        :kind="loadErrorKind"
        :title="loadErrorTitle"
        :description="loadError"
        @retry="reloadAll"
      />

      <template v-else>
        <view class="lg-card lg-status">
          <view class="lg-status-icon-wrap">
            <image class="lg-status-icon" :src="icon(statusIcon)" mode="aspectFit" />
          </view>
          <view class="lg-status-copy">
            <text class="lg-status-title">{{ statusTitle }}</text>
            <text v-if="statusDesc" class="lg-status-desc">{{ statusDesc }}</text>
            <text class="lg-status-note">物流状态以服务端返回为准，不推断签收结果</text>
          </view>
        </view>

        <view class="lg-card lg-waybill">
          <text class="lg-card-title">运单信息</text>
          <view class="lg-waybill-row">
            <text class="lg-waybill-key">快递公司</text>
            <text class="lg-waybill-value" :class="{ 'is-muted': !carrierName }">{{ carrierName || '暂无' }}</text>
          </view>
          <view class="lg-waybill-row">
            <text class="lg-waybill-key">运单号</text>
            <view class="lg-waybill-no">
              <text class="lg-waybill-value" :class="{ 'is-muted': !trackingNo }">{{ trackingNo || '暂无' }}</text>
              <HomeButton
                v-if="trackingNo"
                class="lg-copy"
                aria-label="复制运单号"
                @click="copyTracking"
              >
                <image class="lg-copy-icon" :src="icon('copy')" mode="aspectFit" />
              </HomeButton>
            </view>
          </view>
          <view v-if="activeShipment?.delivery_method" class="lg-waybill-row">
            <text class="lg-waybill-key">配送方式</text>
            <text class="lg-waybill-value">{{ deliveryMethodLabel(activeShipment.delivery_method) }}</text>
          </view>
        </view>

        <view v-if="activeShipment?.id" class="lg-card">
          <text class="lg-card-title">发货商品</text>
          <text class="lg-line-hint">仅展示本包裹已落库明细；数量为快照字符串，不重算金额、不推断签收</text>
          <view v-if="lineItemsLoading && !lineItems.length" class="lg-empty">
            <text class="lg-empty-desc">正在加载商品明细…</text>
          </view>
          <view v-else-if="lineItemsError" class="lg-empty">
            <text class="lg-empty-title">商品明细加载失败</text>
            <text class="lg-empty-desc">{{ lineItemsError }}</text>
            <HomeButton class="lg-retry" @click="reloadLineItems">重新查询</HomeButton>
          </view>
          <view v-else-if="!lineItems.length" class="lg-empty">
            <text class="lg-empty-title">暂无发货商品</text>
            <text class="lg-empty-desc">本包裹暂无已记录商品明细</text>
          </view>
          <view v-else class="lg-line-list">
            <view
              v-for="(item, index) in lineItems"
              :key="`${item.order_item_id}-${index}`"
              class="lg-line-row"
            >
              <text class="lg-line-name">{{ item.sku_name_snapshot || '—' }}</text>
              <text class="lg-line-meta">数量 {{ item.quantity || '—' }}</text>
              <text class="lg-line-meta">明细 {{ lineItemRef(item.order_item_id) }}<text v-if="item.created_at"> · {{ formatTime(item.created_at) }}</text></text>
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

        <view class="lg-card">
          <text class="lg-card-title">物流轨迹</text>

          <view v-if="shipments.length > 1" class="lg-packages">
            <HomeButton
              v-for="(pkg, index) in shipments"
              :key="String(pkg.id)"
              class="lg-package-tab"
              :class="{ 'is-active': packageIndex === index }"
              @click="selectPackage(index)"
            >
              包裹{{ index + 1 }}
            </HomeButton>
          </view>

          <view v-if="eventsLoading && !events.length" class="lg-empty">
            <text class="lg-empty-desc">正在加载轨迹…</text>
          </view>

          <view v-else-if="eventsError" class="lg-empty">
            <view class="lg-empty-icon-wrap">
              <image class="lg-empty-icon" :src="icon('alert')" mode="aspectFit" />
            </view>
            <text class="lg-empty-title">轨迹加载失败</text>
            <text class="lg-empty-desc">{{ eventsError }}</text>
            <HomeButton class="lg-retry" @click="reloadEvents">重新查询</HomeButton>
          </view>

          <view v-else-if="!shipments.length" class="lg-empty">
            <view class="lg-empty-icon-wrap">
              <image class="lg-empty-icon" :src="icon('package')" mode="aspectFit" />
            </view>
            <text class="lg-empty-title">暂无发货记录</text>
            <text class="lg-empty-desc">订单发货后可在此查看</text>
          </view>

          <view v-else-if="!events.length" class="lg-empty">
            <view class="lg-empty-icon-wrap">
              <image class="lg-empty-icon" :src="icon('package')" mode="aspectFit" />
            </view>
            <text class="lg-empty-title">暂无物流轨迹</text>
            <text class="lg-empty-desc">已核验轨迹出现后可在此查看</text>
          </view>

          <view v-else class="lg-timeline">
            <view
              v-for="(event, index) in events"
              :key="String(event.id)"
              class="lg-event"
              :class="{ 'is-current': index === 0 }"
            >
              <view class="lg-event-dot" />
              <text class="lg-event-title">{{ trackEventTitle(event) }}</text>
              <text v-if="event.message && event.message !== trackEventTitle(event)" class="lg-event-desc">{{ event.message }}</text>
              <text v-if="event.location_summary" class="lg-event-desc">{{ event.location_summary }}</text>
              <text class="lg-event-time">{{ formatTime(event.occurred_at || event.created_at) }}</text>
            </view>
          </view>

          <view v-if="eventsLoadingMore" class="lg-state">加载更多轨迹…</view>
          <AppPagination
            v-if="showEventsPager"
            :page="eventsPage"
            :page-size="eventsPageSize"
            :total="eventsTotal"
            :has-more="eventsHasMore"
            :disabled="eventsLoading || eventsLoadingMore"
            @prev="goEventsPrev"
            @next="goEventsNext"
          />
        </view>

        <AppPagination
          v-if="showShipmentsPager"
          :page="shipmentsPage"
          :page-size="shipmentsPageSize"
          :total="shipmentsTotal"
          :has-more="shipmentsHasMore"
          :disabled="bootLoading"
          @prev="goShipmentsPrev"
          @next="goShipmentsNext"
        />
      </template>
    </view>

    <template #footer>
      <view class="lg-footer">
        <HomeButton class="lg-back-order" @click="backToOrder">返回订单详情</HomeButton>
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
import { formatDisplayTime } from '../utils/display-labels.js'

/**
 * B9-05 / C04-2 物流详情：
 * GET /orders/{id}/logistics
 * GET /orders/{id}/logistics/{shipment_id}/events
 * GET /orders/{id}/logistics/{shipment_id}/items
 * 不使用模拟物流；ID 保持字符串；状态原样展示；不推断签收。
 */
const orderId = ref('')
const bootLoading = ref(false)
const loadError = ref('')
const loadErrorKind = ref('network')
const loadErrorTitle = ref('物流查询失败')
const shipments = ref([])
const shipmentsPage = ref(1)
const shipmentsPageSize = 20
const shipmentsTotal = ref(0)
const packageIndex = ref(0)

const events = ref([])
const eventsPage = ref(1)
const eventsPageSize = 20
const eventsTotal = ref(0)
const eventsLoading = ref(false)
const eventsLoadingMore = ref(false)
const eventsError = ref('')
const lineItems = ref([])
const lineItemsPage = ref(1)
const lineItemsPageSize = 20
const lineItemsTotal = ref(0)
const lineItemsLoading = ref(false)
const lineItemsError = ref('')
let eventsSeq = 0
let shipmentsSeq = 0
let lineItemsSeq = 0

const activeShipment = computed(() => shipments.value[packageIndex.value] || null)
const carrierName = computed(() => {
  const name = activeShipment.value?.carrier_name
  return typeof name === 'string' && name.trim() ? name.trim() : ''
})
const trackingNo = computed(() => {
  const value = activeShipment.value?.tracking_number
  return typeof value === 'string' && value.trim() ? value.trim() : ''
})
const statusTitle = computed(() => {
  const state = activeShipment.value?.state
  return typeof state === 'string' && state.trim()
    ? (shipmentStateLabel(state) || state.trim())
    : (shipments.value.length ? '发货记录' : '暂无发货记录')
})
const statusDesc = computed(() => {
  const shipped = formatTime(activeShipment.value?.shipped_at)
  const delivered = formatTime(activeShipment.value?.delivered_at)
  if (delivered) return `送达时间 ${delivered}`
  if (shipped) return `发货时间 ${shipped}`
  return ''
})
const statusIcon = computed(() => (events.value.length ? 'truck' : 'package'))
const shipmentsHasMore = computed(() => shipmentsPage.value * shipmentsPageSize < shipmentsTotal.value)
const eventsHasMore = computed(() => eventsPage.value * eventsPageSize < eventsTotal.value)
const lineItemsHasMore = computed(() => lineItemsPage.value * lineItemsPageSize < lineItemsTotal.value)
const showShipmentsPager = computed(() => !bootLoading.value && !loadError.value && (shipments.value.length > 0 || shipmentsPage.value > 1) && shipmentsTotal.value > shipmentsPageSize)
const showEventsPager = computed(() => !eventsLoading.value && !eventsError.value && events.value.length > 0 && eventsTotal.value > eventsPageSize)
const showLineItemsPager = computed(() => (
  !lineItemsLoading.value
  && !lineItemsError.value
  && lineItems.value.length > 0
  && lineItemsTotal.value > lineItemsPageSize
))

function icon(name) {
  const key = String(name || 'truck').replace(/[^a-z0-9_-]/gi, '') || 'truck'
  return assetUrl(`static/logistics/${key}.svg`)
}

function formatTime(value) {
  return formatDisplayTime(value, '')
}

const SHIPMENT_STATE_LABELS = {
  pending: '待发货',
  shipped: '已发货',
  in_transit: '运输中',
  out_for_delivery: '派送中',
  delivered: '已送达',
  returned: '已退回',
  exception: '运输异常',
}

const TRACK_EVENT_LABELS = {
  picked_up: '已揽收',
  in_transit: '运输中',
  arrived: '到达中转站',
  out_for_delivery: '派送中',
  delivered: '已签收',
  exception: '运输异常',
}

const DELIVERY_METHOD_LABELS = {
  express: '快递配送',
  self_pickup: '到店自提',
  same_day: '当日达',
  local: '同城配送',
}

function shipmentStateLabel(state) {
  const raw = typeof state === 'string' ? state.trim() : ''
  if (!raw) return ''
  return SHIPMENT_STATE_LABELS[raw.toLowerCase()] || raw
}

function deliveryMethodLabel(value) {
  const raw = typeof value === 'string' ? value.trim() : ''
  if (!raw) return '—'
  return DELIVERY_METHOD_LABELS[raw.toLowerCase()] || raw
}

function trackEventLabel(kind) {
  const raw = typeof kind === 'string' ? kind.trim() : ''
  if (!raw) return ''
  return TRACK_EVENT_LABELS[raw.toLowerCase()] || raw
}

function trackEventTitle(event) {
  const labeled = trackEventLabel(event?.event_kind)
  if (labeled) return labeled
  const text = event?.description || event?.message || event?.title || ''
  const raw = String(text).trim()
  return raw || '轨迹更新'
}

function lineItemRef(value) {
  const raw = value == null ? '' : String(value).trim()
  if (!raw) return '—'
  if (raw.startsWith('oi_demo_')) return raw.replace('oi_demo_', '')
  return raw.length > 14 ? `${raw.slice(0, 6)}…${raw.slice(-4)}` : raw
}

function mapApiError(err, fallback) {
  const mapped = classifyApiError(err)
  if (mapped) {
    loadErrorKind.value = mapped.kind
    loadErrorTitle.value = mapped.title
    return mapped.description || fallback
  }
  loadErrorKind.value = 'network'
  loadErrorTitle.value = '物流查询失败'
  return err?.message || fallback
}

async function loadShipments(page = 1) {
  if (!orderId.value) {
    loadError.value = '订单编号无效。'
    shipments.value = []
    return
  }
  const seq = ++shipmentsSeq
  bootLoading.value = true
  loadError.value = ''
  try {
    const data = await consumerApi.orders.logistics(orderId.value, {
      page,
      page_size: shipmentsPageSize,
      sort: 'newest',
    })
    if (seq !== shipmentsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('物流响应格式无法识别。')
    shipments.value = data.items.map((row) => ({
      ...row,
      id: row?.id == null ? '' : String(row.id),
    }))
    shipmentsPage.value = Number(data.page) || page
    shipmentsTotal.value = Number.isFinite(Number(data.total)) ? Number(data.total) : shipments.value.length
    packageIndex.value = 0
    if (typeof window !== 'undefined') {
      window.__logisticsDebug = {
        orderId: orderId.value,
        shipmentCount: shipments.value.length,
        total: shipmentsTotal.value,
        activeShipmentId: shipments.value[0]?.id || null,
        lineItems: lineItems.value.length,
        lineItemsTotal: lineItemsTotal.value,
      }
    }
    if (shipments.value.length) {
      await Promise.all([loadEvents(1), loadLineItems(1)])
    } else {
      events.value = []
      eventsTotal.value = 0
      eventsError.value = ''
      lineItems.value = []
      lineItemsTotal.value = 0
      lineItemsError.value = ''
    }
  } catch (err) {
    if (seq !== shipmentsSeq) return
    shipments.value = []
    events.value = []
    lineItems.value = []
    loadError.value = mapApiError(err, '物流查询失败，请稍后重试。')
  } finally {
    if (seq === shipmentsSeq) bootLoading.value = false
  }
}

async function loadLineItems(page = 1) {
  const shipmentId = activeShipment.value?.id
  if (!orderId.value || !shipmentId) {
    lineItems.value = []
    lineItemsTotal.value = 0
    lineItemsError.value = ''
    return
  }
  const seq = ++lineItemsSeq
  lineItemsLoading.value = true
  lineItemsError.value = ''
  try {
    const data = await consumerApi.orders.logisticsItems(orderId.value, shipmentId, {
      page,
      page_size: lineItemsPageSize,
      sort: 'newest',
    })
    if (seq !== lineItemsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('发货商品响应格式无法识别。')
    lineItems.value = data.items.map((row) => ({
      order_item_id: row?.order_item_id == null ? '' : String(row.order_item_id),
      sku_name_snapshot: row?.sku_name_snapshot == null ? '' : String(row.sku_name_snapshot),
      created_at: row?.created_at == null ? '' : String(row.created_at),
      quantity: row?.quantity == null ? '' : String(row.quantity),
    })).filter((row) => row.order_item_id)
    lineItemsPage.value = Number(data.page) || page
    lineItemsTotal.value = Number.isFinite(Number(data.total)) ? Number(data.total) : lineItems.value.length
  } catch (err) {
    if (seq !== lineItemsSeq) return
    lineItems.value = []
    lineItemsTotal.value = 0
    lineItemsError.value = err?.message || '发货商品查询失败，请稍后重试。'
  } finally {
    if (seq === lineItemsSeq) lineItemsLoading.value = false
  }
}

async function loadEvents(page = 1, { append = false } = {}) {
  const shipmentId = activeShipment.value?.id
  if (!orderId.value || !shipmentId) {
    events.value = []
    eventsTotal.value = 0
    return
  }
  const seq = ++eventsSeq
  if (append) eventsLoadingMore.value = true
  else eventsLoading.value = true
  eventsError.value = ''
  try {
    const data = await consumerApi.orders.logisticsEvents(orderId.value, shipmentId, {
      page,
      page_size: eventsPageSize,
      sort: 'newest',
    })
    if (seq !== eventsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('物流轨迹响应格式无法识别。')
    const list = data.items.map((row) => ({
      ...row,
      id: row?.id == null ? '' : String(row.id),
    }))
    events.value = append ? events.value.concat(list) : list
    eventsPage.value = Number(data.page) || page
    eventsTotal.value = Number.isFinite(Number(data.total)) ? Number(data.total) : events.value.length
  } catch (err) {
    if (seq !== eventsSeq) return
    if (!append) events.value = []
    eventsError.value = mapApiError(err, '轨迹查询失败，请稍后重试。')
  } finally {
    if (seq === eventsSeq) {
      eventsLoading.value = false
      eventsLoadingMore.value = false
    }
  }
}

function selectPackage(index) {
  if (index === packageIndex.value) return
  packageIndex.value = index
  reloadEvents()
  reloadLineItems()
}

function reloadLineItems() {
  loadLineItems(1)
}

function goLineItemsPrev() {
  if (lineItemsPage.value <= 1 || lineItemsLoading.value) return
  loadLineItems(lineItemsPage.value - 1)
}

function goLineItemsNext() {
  if (lineItemsLoading.value || !lineItemsHasMore.value) return
  loadLineItems(lineItemsPage.value + 1)
}

function reloadAll() {
  loadShipments(shipmentsPage.value || 1)
}

function reloadEvents() {
  loadEvents(1, { append: false })
}

function loadMoreEvents() {
  if (eventsLoading.value || eventsLoadingMore.value || !eventsHasMore.value) return
  loadEvents(eventsPage.value + 1, { append: true })
}

function goShipmentsPrev() {
  if (shipmentsPage.value <= 1 || bootLoading.value) return
  loadShipments(shipmentsPage.value - 1)
}

function goShipmentsNext() {
  if (bootLoading.value || !shipmentsHasMore.value) return
  loadShipments(shipmentsPage.value + 1)
}

function goEventsPrev() {
  if (eventsPage.value <= 1 || eventsLoading.value) return
  loadEvents(eventsPage.value - 1)
}

function goEventsNext() {
  if (eventsLoading.value || eventsLoadingMore.value || !eventsHasMore.value) return
  loadEvents(eventsPage.value + 1)
}

function copyTracking() {
  if (!trackingNo.value) {
    toast('暂无运单号可复制')
    return
  }
  uni.setClipboardData({
    data: trackingNo.value,
    success: () => toast('运单号已复制'),
    fail: () => toast('复制失败'),
  })
}

function backToOrder() {
  if (!orderId.value) {
    uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/orders/index' }) })
    return
  }
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: `/pages/order/index?id=${encodeURIComponent(orderId.value)}`,
        fail: () => uni.reLaunch({ url: '/pages/orders/index' }),
      })
    },
  })
}

function back() {
  backToOrder()
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  orderId.value = query?.order_id == null && query?.id == null
    ? ''
    : String(query.order_id ?? query.id)
  loadShipments(1)
})

onPullDownRefresh(async () => {
  try {
    await loadShipments(1)
  } finally {
    try { uni.stopPullDownRefresh() } catch { /* */ }
  }
})
</script>

<style scoped src="./logistics-page.css"></style>
