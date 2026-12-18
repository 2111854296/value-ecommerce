<template>
  <AppPageLayout class="od-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="订单详情"
        manual-back
        :back-icon="assetUrl('static/order-detail/back.svg')"
        @back="back"
      />
    </template>

    <view class="od-scroll-inner">
        <view v-if="loading && !record" class="od-state">正在读取订单详情…</view>
        <view v-else-if="error && !record" class="od-state">
          <text class="od-state-title">{{ error.title }}</text>
          <text v-if="error.description" class="od-state-desc">{{ error.description }}</text>
          <HomeButton
            v-if="error.retryable !== false"
            class="od-retry"
            @click="reload"
          >
            重试
          </HomeButton>
        </view>
        <template v-else-if="record">
          <view class="od-status">
            <image
              class="od-status-truck"
              :src="assetUrl('static/order-detail/truck.svg')"
              mode="aspectFit"
            />
            <view class="od-status-copy">
              <text class="od-status-title">{{ record.status_label || record.status }}</text>
              <text v-if="record.status_hint" class="od-status-hint">{{ record.status_hint }}</text>
            </view>
          </view>

          <view class="od-card od-card-lift od-status-history">
            <view class="od-shop">
              <text class="od-shop-name">状态历史</text>
            </view>
            <text class="od-status-history-hint">
              仅展示已落库的状态变更记录；不代表支付到账、物流签收或退款到账。
            </text>
            <view v-if="statusEventsLoading && !statusEvents.length" class="od-reviews-hint">
              正在读取状态历史…
            </view>
            <view v-else-if="statusEventsError" class="od-reviews-hint">{{ statusEventsError }}</view>
            <view v-else-if="!statusEvents.length" class="od-reviews-hint">
              暂无状态变更记录
            </view>
            <view v-else class="od-timeline">
              <view
                v-for="(event, index) in statusEvents"
                :key="statusEventKey(event, index)"
                class="od-timeline-item"
                :class="{ 'is-latest': index === 0 }"
              >
                <view class="od-timeline-node" aria-hidden="true" />
                <view class="od-timeline-copy">
                  <text class="od-timeline-title">{{ statusCodeLabel(event.to_status) }}</text>
                  <text class="od-timeline-desc">
                    {{ formatStatusTransition(event.from_status, event.to_status) }}
                  </text>
                  <text class="od-timeline-time">{{ formatDisplayTime(event.created_at) }}</text>
                </view>
              </view>
            </view>
            <view v-if="statusEventsLoading && statusEvents.length" class="od-items-hint">
              正在加载更多…
            </view>
            <HomeButton
              v-else-if="statusEventsHasMore"
              class="od-load-more"
              :disabled="statusEventsLoading"
              @click="loadMoreStatusEvents"
            >
              加载更多状态
            </HomeButton>
            <view
              v-else-if="statusEvents.length && statusEventsTotal > STATUS_EVENTS_PAGE_SIZE"
              class="od-items-hint"
            >
              已加载全部状态记录
            </view>
          </view>

          <view class="od-card">
            <HomeButton
              class="od-logistics"
              :class="{ 'is-disabled': !logisticsAvailable }"
              :disabled="!logisticsAvailable || busy"
              aria-label="查看物流"
              @click="openLogistics"
            >
              <view class="od-logistics-left">
                <image
                  class="od-logistics-icon"
                  :src="assetUrl('static/order-detail/logistics.svg')"
                  mode="aspectFit"
                />
                <text class="od-logistics-title">{{ logisticsTitle }}</text>
              </view>
              <view class="od-logistics-right">
                <text class="od-logistics-summary">{{ logisticsSummary }}</text>
                <image
                  class="od-chevron"
                  :src="assetUrl('static/order-detail/chevron.svg')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>

            <view class="od-address">
              <image
                class="od-address-icon"
                :src="assetUrl('static/order-detail/location.svg')"
                mode="aspectFit"
              />
              <view class="od-address-copy">
                <text class="od-address-head">{{ deliveryRegionHead }}</text>
                <text class="od-address-line">{{ deliveryRegionLine }}</text>
                <text class="od-address-note">{{ deliveryRegionNote }}</text>
              </view>
            </view>
          </view>

          <view class="od-card">
            <view class="od-shop">
              <image class="od-shop-icon" :src="shopIconUrl" mode="aspectFit" />
              <text class="od-shop-name">{{ storeName }}</text>
            </view>

            <text v-if="itemsTotal > 0" class="od-items-summary">
              商品明细 {{ items.length }} / {{ itemsTotal }}
            </text>

            <view
              v-for="(item, index) in items"
              :key="itemKey(item, index)"
              class="od-goods"
            >
              <image
                class="od-goods-image"
                :src="resolveCover(item.cover_url)"
                mode="aspectFill"
              />
              <view class="od-goods-info">
                <text class="od-goods-title">{{ item.name || item.sku_name_snapshot }}</text>
                <text class="od-goods-spec">{{ item.spec_label || '规格待确认' }}</text>
                <view class="od-goods-bottom">
                  <text class="od-goods-price">{{ item.display_price || formatPrice(item.unit_price) }}</text>
                  <text class="od-goods-qty">×{{ item.quantity || 1 }}</text>
                </view>
              </view>
            </view>

            <view v-if="!items.length" class="od-items-empty">本页暂无商品明细</view>
            <view v-if="loadingMore" class="od-items-hint">正在加载更多明细…</view>
            <HomeButton
              v-else-if="hasMoreItems"
              class="od-load-more"
              :disabled="loading || loadingMore"
              @click="loadMoreItems"
            >
              加载更多商品
            </HomeButton>
            <view
              v-else-if="items.length && itemsTotal > PAGE_SIZE"
              class="od-items-hint"
            >
              已加载全部明细
            </view>

            <view class="od-meta">
              <view class="od-meta-row">
                <text class="od-meta-label">订单编号</text>
                <view class="od-meta-order-no">
                  <text class="od-meta-value od-meta-no">{{ orderNo }}</text>
                  <HomeButton class="od-copy" @click="copyOrderNo">复制</HomeButton>
                </view>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">下单时间</text>
                <text class="od-meta-value">{{ formatDisplayTime(record.created_at) }}</text>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">支付方式</text>
                <text class="od-meta-value">{{ record.payment_method || '—' }}</text>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">订单金额</text>
                <text class="od-meta-amount">{{ orderAmountLabel }}</text>
              </view>
            </view>
          </view>

          <view class="od-card">
            <view class="od-shop">
              <text class="od-shop-name">我的评价</text>
            </view>
            <view v-if="reviewsLoading" class="od-reviews-hint">正在读取本人评价…</view>
            <view v-else-if="reviewsError" class="od-reviews-hint">{{ reviewsError }}</view>
            <view v-else-if="!ownReviews.length" class="od-reviews-hint">
              暂无本人评价记录。发表评价与公开评价暂未开放。
            </view>
            <view
              v-for="review in ownReviews"
              :key="review.id"
              class="od-review"
            >
              <view class="od-meta-row">
                <text class="od-meta-label">商品评分</text>
                <text class="od-meta-value">{{ review.product_rating || '—' }}</text>
              </view>
              <view v-if="review.service_rating" class="od-meta-row">
                <text class="od-meta-label">服务评分</text>
                <text class="od-meta-value">{{ review.service_rating }}</text>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">审核状态</text>
                <text class="od-meta-value">{{ review.moderation_status || '—' }}</text>
              </view>
              <view class="od-meta-row">
                <text class="od-meta-label">匿名</text>
                <text class="od-meta-value">{{ review.anonymous_flag || '—' }}</text>
              </view>
              <text v-if="review.review_text" class="od-review-text">{{ review.review_text }}</text>
              <text class="od-reviews-hint">
                商品 {{ friendlyRef(review.product_id) }} · 规格 {{ friendlyRef(review.sku_id) }} · {{ formatDisplayTime(review.created_at, '') }}
              </text>
              <text class="od-reviews-hint">待审核等状态不等于审核通过；本列表非公开评价。</text>
            </view>
          </view>

          <view v-if="previewNote" class="od-note">{{ previewNote }}</view>
        </template>
    </view>

    <template v-if="record && footerActions.length" #footer>
    <view class="od-footer">
      <HomeButton
        v-for="action in footerActions"
        :key="action.id"
        class="od-action"
        :class="actionClass(action)"
        :disabled="busy"
        @click="runAction(action)"
      >
        {{ action.label }}
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { executeOrderAction } from '../utils/order-actions.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { classifyApiError } from '../utils/global-state.js'
import { formatDisplayTime, friendlyRef } from '../utils/display-labels.js'

/**
 * 订单详情：C04 商品明细分页；C03-2 状态历史分页。
 * 金额仅展示后端 total_amount；状态历史不推断支付/签收/退款。
 */
const PAGE_SIZE = 20
const STATUS_EVENTS_PAGE_SIZE = 20
const orderId = ref('')
const loading = ref(false)
const loadingMore = ref(false)
const busy = ref(false)
const error = ref(null)
const record = ref(null)
const previewNote = ref('')
const items = ref([])
const itemsPage = ref(1)
const itemsTotal = ref(0)
const itemsTruncated = ref(false)
const ownReviews = ref([])
const reviewsLoading = ref(false)
const reviewsError = ref('')
const statusEvents = ref([])
const statusEventsLoading = ref(false)
const statusEventsError = ref('')
const statusEventsPage = ref(1)
const statusEventsTotal = ref(0)
const deliverySnapshot = ref(null)
const deliverySnapshotError = ref('')
let requestSeq = 0
let statusEventsSeq = 0

const footerActions = computed(() => (Array.isArray(record.value?.actions) ? record.value.actions : []))
const storeName = computed(() => record.value?.store_name || record.value?.merchant_name || '店铺')
const orderNo = computed(() => record.value?.order_no || record.value?.public_id || '')
const shopIconUrl = computed(() => assetUrl('static/order-detail/shop.svg'))
const hasMoreItems = computed(() => {
  if (itemsTruncated.value) return true
  return itemsPage.value * PAGE_SIZE < itemsTotal.value
})
const statusEventsHasMore = computed(() => (
  statusEventsPage.value * STATUS_EVENTS_PAGE_SIZE < statusEventsTotal.value
))
/** 金额：优先服务端字符串 total_amount，禁止用当前页 items 重算 */
const orderAmountLabel = computed(() => {
  if (record.value?.display_total) return String(record.value.display_total)
  return formatPrice(record.value?.total_amount)
})

const logisticsAvailable = computed(() => Boolean(record.value?.logistics?.available))
const logisticsTitle = computed(() => record.value?.logistics?.title || '物流信息')
const logisticsSummary = computed(() => {
  const logistics = record.value?.logistics
  if (!logistics) return '暂无物流'
  if (logistics.summary) return logistics.summary
  return logistics.available ? '查看物流' : '暂无物流'
})

const deliveryRegionHead = computed(() => {
  if (deliverySnapshot.value) return '配送区域（下单快照）'
  return '配送区域'
})

const deliveryRegionLine = computed(() => {
  const snap = deliverySnapshot.value
  if (snap) {
    return [
      countryLabel(snap.country_code),
      snap.province_name,
      snap.city_name,
      snap.district_name,
    ].filter(Boolean).join(' ') || '区域信息不完整'
  }
  if (deliverySnapshotError.value) return deliverySnapshotError.value
  return '正在读取配送区域…'
})

const deliveryRegionNote = computed(() => {
  if (deliverySnapshot.value) {
    const created = deliverySnapshot.value.created_at
      ? `记录于 ${formatDisplayTime(deliverySnapshot.value.created_at)}`
      : ''
    return `${created}${created ? ' · ' : ''}不含姓名电话街道，不等于已发货或送达`
  }
  return '正式接口仅返回历史省市区；完整收件信息不在本页展示'
})

onLoad((query) => {
  orderId.value = query?.id == null ? '' : String(query.id)
})

onShow(() => {
  reload()
})

function actionClass(action) {
  if (action?.style === 'primary') return 'is-primary'
  if (action?.style === 'remind') return 'is-remind'
  return 'is-secondary'
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

/** 保持金额字符串精度，不做 Number 重算 */
function formatPrice(value) {
  if (value == null || value === '') return '¥ —'
  const text = String(value)
  return text.startsWith('¥') ? text : `¥${text}`
}

function maskPhone(phone) {
  const digits = String(phone || '').replace(/\D/g, '')
  if (digits.length < 7) return String(phone || '')
  return `${digits.slice(0, 3)}****${digits.slice(-4)}`
}

function itemKey(item, index) {
  return [
    item?.sku_name_snapshot || '',
    item?.unit_price || '',
    item?.quantity || '',
    String(index),
  ].join('|')
}

function normalizeItem(row) {
  if (!row || typeof row !== 'object') return null
  return {
    sku_name_snapshot: row.sku_name_snapshot == null ? '' : String(row.sku_name_snapshot),
    quantity: row.quantity == null ? '' : String(row.quantity),
    unit_price: row.unit_price == null ? '' : String(row.unit_price),
    name: row.name == null ? '' : String(row.name),
    spec_label: row.spec_label == null ? '' : String(row.spec_label),
    cover_url: row.cover_url == null ? '' : String(row.cover_url),
    display_price: row.display_price == null ? '' : String(row.display_price),
  }
}

function mapApiError(err) {
  if (err?.status === 422 || err?.code === 'INVALID_REQUEST' || err?.code === 'HTTP_422') {
    return {
      title: '请求参数不正确',
      description: err?.message || '请调整分页后重试',
      retryable: true,
    }
  }
  if (err?.status === 404 || err?.code === 'NOT_FOUND' || err?.code === 'HTTP_404') {
    return {
      title: '订单不存在或无权查看',
      description: err?.message || '请返回订单列表后重试',
      retryable: false,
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
    title: '暂时无法读取订单详情',
    description: err?.message || '请检查网络后重试',
    retryable: true,
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__orderDetailDebug = {
    orderId: orderId.value,
    items: items.value.length,
    itemsPage: itemsPage.value,
    itemsTotal: itemsTotal.value,
    itemsTruncated: itemsTruncated.value,
    totalAmount: record.value?.total_amount || null,
    hasMore: hasMoreItems.value,
    statusEvents: statusEvents.value.length,
    statusEventsTotal: statusEventsTotal.value,
    statusEventsPage: statusEventsPage.value,
    statusEventsError: statusEventsError.value || null,
  }
}

/** 仅展示服务端状态码原文，不编造支付/签收/退款结论 */
const STATUS_CODE_LABELS = {
  pending_payment: '待付款',
  pending_shipment: '待发货',
  pending_receipt: '待收货',
  pending_review: '待评价',
  completed: '已完成',
  cancelled: '已取消',
  closed: '已关闭',
  refunding: '退款处理中',
  refunded: '已退款',
  draft: '草稿',
  reserved: '已预留',
  submitted: '已提交',
}

function statusCodeLabel(code) {
  const raw = code == null || code === '' ? '' : String(code).trim()
  if (!raw) return '—'
  return STATUS_CODE_LABELS[raw.toLowerCase()] || raw
}

function countryLabel(code) {
  const raw = code == null ? '' : String(code).trim().toUpperCase()
  if (!raw) return ''
  if (raw === 'CN') return '中国'
  return raw
}

function formatStatusTransition(fromStatus, toStatus) {
  const to = statusCodeLabel(toStatus)
  if (fromStatus == null || fromStatus === '') return `变更为「${to}」`
  return `从「${statusCodeLabel(fromStatus)}」变为「${to}」`
}

function statusEventKey(event, index) {
  return [
    event?.from_status || '',
    event?.to_status || '',
    event?.created_at || '',
    String(index),
  ].join('|')
}

function normalizeStatusEvent(row) {
  const to = row?.to_status == null ? '' : String(row.to_status)
  if (!to) return null
  return {
    from_status: row?.from_status == null || row.from_status === '' ? null : String(row.from_status),
    to_status: to,
    created_at: row?.created_at == null ? '' : String(row.created_at),
  }
}

function normalizeReview(row) {
  return {
    id: row?.id == null ? '' : String(row.id),
    order_item_id: row?.order_item_id == null ? '' : String(row.order_item_id),
    product_id: row?.product_id == null ? '' : String(row.product_id),
    sku_id: row?.sku_id == null ? '' : String(row.sku_id),
    product_rating: row?.product_rating == null ? '' : String(row.product_rating),
    service_rating: row?.service_rating == null ? '' : String(row.service_rating),
    review_text: row?.review_text == null ? '' : String(row.review_text),
    anonymous_flag: row?.anonymous_flag == null ? '' : String(row.anonymous_flag),
    moderation_status: row?.moderation_status == null ? '' : String(row.moderation_status),
    created_at: row?.created_at == null ? '' : String(row.created_at),
    updated_at: row?.updated_at == null ? '' : String(row.updated_at),
    published_at: row?.published_at == null ? '' : String(row.published_at),
  }
}

async function loadOwnReviews(publicId) {
  const id = publicId || orderId.value
  if (!id) {
    ownReviews.value = []
    reviewsError.value = ''
    return
  }
  reviewsLoading.value = true
  reviewsError.value = ''
  try {
    const data = await consumerApi.orders.reviews(id, {
      page: 1,
      page_size: 20,
      sort: 'newest',
    })
    if (!data || !Array.isArray(data.items)) throw new Error('评价响应格式无法识别。')
    ownReviews.value = data.items.map(normalizeReview).filter((item) => item.id)
  } catch (err) {
    ownReviews.value = []
    if (err?.status === 404) {
      reviewsError.value = '本人评价接口尚未开放或订单不可访问。'
    } else if (err?.status === 401) {
      reviewsError.value = err?.message || '登录状态已失效，请重新登录。'
    } else {
      reviewsError.value = err?.message || '暂时无法读取本人评价。'
    }
  } finally {
    reviewsLoading.value = false
  }
}

async function fetchStatusEvents(nextPage, { append = false } = {}) {
  const id = orderId.value
  if (!id) {
    statusEvents.value = []
    statusEventsTotal.value = 0
    statusEventsError.value = ''
    return
  }
  const seq = ++statusEventsSeq
  statusEventsLoading.value = true
  if (!append) statusEventsError.value = ''
  try {
    const data = await consumerApi.orders.statusEvents(id, {
      page: nextPage,
      page_size: STATUS_EVENTS_PAGE_SIZE,
      sort: 'newest',
    })
    if (seq !== statusEventsSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('状态历史响应格式无法识别。')
    const list = data.items.map(normalizeStatusEvent).filter(Boolean)
    statusEvents.value = append ? statusEvents.value.concat(list) : list
    statusEventsPage.value = Number(data.page) || nextPage
    statusEventsTotal.value = Number.isFinite(Number(data.total))
      ? Number(data.total)
      : statusEvents.value.length
    syncDebug()
  } catch (err) {
    if (seq !== statusEventsSeq) return
    if (!append) {
      statusEvents.value = []
      statusEventsTotal.value = 0
      if (err?.status === 404) {
        statusEventsError.value = '状态历史接口尚未开放或订单不可访问。'
      } else if (err?.status === 401) {
        statusEventsError.value = err?.message || '登录状态已失效，请重新登录。'
      } else if (err?.status === 422) {
        statusEventsError.value = err?.message || '请求参数不正确。'
      } else if (err?.status === 503) {
        statusEventsError.value = err?.message || '状态历史服务暂不可用。'
      } else {
        statusEventsError.value = err?.message || '暂时无法读取状态历史。'
      }
    } else {
      toast(err?.message || '加载更多状态失败')
    }
    syncDebug()
  } finally {
    if (seq === statusEventsSeq) statusEventsLoading.value = false
  }
}

function loadMoreStatusEvents() {
  if (!statusEventsHasMore.value || statusEventsLoading.value) return
  fetchStatusEvents(statusEventsPage.value + 1, { append: true })
}

async function fetchDeliverySnapshot() {
  const id = orderId.value
  deliverySnapshot.value = null
  deliverySnapshotError.value = ''
  if (!id) return
  try {
    const data = await consumerApi.orders.deliverySnapshot(id)
    const recordRow = data?.record && typeof data.record === 'object' ? data.record : data
    if (!recordRow || typeof recordRow !== 'object') throw new Error('配送区域响应格式无法识别。')
    deliverySnapshot.value = {
      order_id: recordRow.order_id == null ? '' : String(recordRow.order_id),
      country_code: recordRow.country_code == null ? '' : String(recordRow.country_code),
      province_name: recordRow.province_name == null ? '' : String(recordRow.province_name),
      city_name: recordRow.city_name == null ? '' : String(recordRow.city_name),
      district_name: recordRow.district_name == null ? '' : String(recordRow.district_name),
      created_at: recordRow.created_at == null ? '' : String(recordRow.created_at),
    }
  } catch (err) {
    if (err?.status === 404) {
      deliverySnapshotError.value = '暂无配送区域快照'
    } else if (err?.status === 401) {
      deliverySnapshotError.value = err?.message || '登录状态已失效'
    } else if (err?.status === 503) {
      deliverySnapshotError.value = err?.message || '配送区域服务暂不可用'
    } else {
      deliverySnapshotError.value = err?.message || '暂时无法读取配送区域'
    }
  }
}

async function fetchDetailPage(nextPage, { append = false } = {}) {
  if (!orderId.value) {
    record.value = null
    items.value = []
    error.value = { title: '订单编号无效。', description: '', retryable: false }
    ownReviews.value = []
    statusEvents.value = []
    statusEventsTotal.value = 0
    statusEventsError.value = ''
    deliverySnapshot.value = null
    deliverySnapshotError.value = ''
    return
  }

  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = null

  try {
    const data = await consumerApi.orders.detail(orderId.value, {
      page: nextPage,
      page_size: PAGE_SIZE,
    })
    if (seq !== requestSeq) return
    if (!data?.record) throw new Error('订单详情响应格式无法识别。')

    const pageItems = Array.isArray(data.record.items)
      ? data.record.items.map(normalizeItem).filter(Boolean)
      : []

    if (append) {
      // 追加明细；金额与头部字段保持首屏服务端值，不重算
      items.value = items.value.concat(pageItems)
      itemsPage.value = Number(data.record.items_page) || nextPage
      itemsTotal.value = Number.isFinite(Number(data.record.items_total))
        ? Number(data.record.items_total)
        : itemsTotal.value
      itemsTruncated.value = Boolean(data.record.items_truncated)
    } else {
      const header = { ...data.record }
      // 展示用累计 items，不把分页切片写回 record.items 以免误用
      delete header.items
      if (header.total_amount != null) header.total_amount = String(header.total_amount)
      record.value = header
      items.value = pageItems
      itemsPage.value = Number(data.record.items_page) || nextPage
      itemsTotal.value = Number.isFinite(Number(data.record.items_total))
        ? Number(data.record.items_total)
        : pageItems.length
      itemsTruncated.value = Boolean(data.record.items_truncated)
      previewNote.value = (!hasRealConsumerApi() && data.preview) ? (data.note || '') : ''
      await Promise.all([
        loadOwnReviews(data.record.public_id || orderId.value),
        fetchStatusEvents(1, { append: false }),
        fetchDeliverySnapshot(),
      ])
    }
    syncDebug()
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      record.value = null
      items.value = []
      itemsTotal.value = 0
      itemsTruncated.value = false
      ownReviews.value = []
      statusEvents.value = []
      statusEventsTotal.value = 0
      statusEventsError.value = ''
      deliverySnapshot.value = null
      deliverySnapshotError.value = ''
      error.value = mapApiError(err)
    } else {
      toast(mapApiError(err).description || '加载更多失败')
    }
  } finally {
    if (seq === requestSeq) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function reload() {
  itemsPage.value = 1
  return fetchDetailPage(1, { append: false })
}

function loadMoreItems() {
  if (!hasMoreItems.value || loading.value || loadingMore.value) return
  fetchDetailPage(itemsPage.value + 1, { append: true })
}

function openLogistics() {
  if (!logisticsAvailable.value || !record.value?.public_id) return
  uni.navigateTo({
    url: `/pages/logistics/index?order_id=${encodeURIComponent(record.value.public_id)}`,
    fail: () => toast('物流详情页尚未接通'),
  })
}

function copyOrderNo() {
  const text = orderNo.value
  if (!text) {
    toast('暂无订单编号')
    return
  }
  uni.setClipboardData({
    data: String(text),
    success: () => toast('订单编号已复制'),
    fail: () => toast('复制失败'),
  })
}

async function runAction(action) {
  if (!record.value?.public_id || !action?.id || busy.value) return

  if (action.id === 'confirm_receipt') {
    const confirmed = await confirmDialog(
      '确认收货',
      '确认已收到商品？确认后不可撤销。',
    )
    if (!confirmed) return
  }

  if (action.id === 'cancel' || action.id === 'cancel_order') {
    const confirmed = await confirmDialog(
      '取消订单',
      '确认取消该订单？若存在未关闭支付意向可能无法取消。此操作不代表退款到账。',
      '确认取消',
    )
    if (!confirmed) return
    busy.value = true
    try {
      const result = await consumerApi.orders.cancel(record.value.public_id, {
        idempotency_key: `cancel_${String(record.value.public_id).slice(0, 24)}_${Date.now()}`,
      })
      if (result?.can_pay === true) {
        toast('服务端返回异常：取消结果不可支付')
        return
      }
      toast(result?.preview ? '演示取消已记录（非正式）' : '订单已取消')
      await reload()
    } catch (err) {
      if (err?.status === 409) toast(err?.message || '订单状态冲突，暂不可取消')
      else if (err?.status === 503) toast(err?.message || '取消能力暂未开放')
      else toast(err?.message || '取消失败')
    } finally {
      busy.value = false
    }
    return
  }

  busy.value = true
  try {
    const result = await executeOrderAction(record.value.public_id, action.id)
    if (result?.navigate) {
      uni.navigateTo({
        url: result.navigate,
        fail: () => toast(result.message || '跳转失败'),
      })
      return
    }
    if (result?.confirmed === true) {
      toast(result.message || '操作成功')
      await reload()
      return
    }
    toast(result?.message || '操作未完成')
  } catch (err) {
    if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
      toast(err?.message || '确认收货能力尚未开放')
    } else {
      toast(err?.message || '操作失败')
    }
  } finally {
    busy.value = false
  }
}

function confirmDialog(title, content, confirmText = '确认收货') {
  return new Promise((resolve) => {
    uni.showModal({
      title,
      content,
      confirmText,
      cancelText: '再想想',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/orders/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./order-detail-page.css"></style>
