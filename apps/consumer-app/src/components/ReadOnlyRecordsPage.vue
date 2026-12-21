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
      <view class="rr-banner">
        <text class="rr-banner-text">{{ note }}</text>
      </view>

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
            @click="onRecordClick(item)"
          >
            <view class="rr-record-head">
              <view class="rr-head-copy">
                <text class="rr-title">{{ item.title }}</text>
                <text v-if="item.subtitle" class="rr-subtitle">{{ item.subtitle }}</text>
              </view>
              <text class="rr-status" :class="item.statusTone">{{ item.status }}</text>
            </view>

            <view v-if="item.amount" class="rr-amount-block">
              <text class="rr-amount-label">{{ item.amountLabel }}</text>
              <text class="rr-amount-value">{{ item.amount }}</text>
            </view>

            <view
              v-for="row in item.rows"
              :key="row.key"
              class="rr-row"
            >
              <text class="rr-key">{{ row.key }}</text>
              <text class="rr-value">{{ row.value }}</text>
            </view>

            <view class="rr-footer">
              <text class="rr-date">{{ item.date }}</text>
              <text class="rr-hint">{{ item.hint }}</text>
            </view>
            <HomeButton
              v-if="item.canCancel"
              class="rr-cancel"
              :class="{ 'is-disabled': cancellingId === item.rawId }"
              :disabled="cancellingId === item.rawId"
              @click.stop="cancelInvoice(item)"
            >
              {{ cancellingId === item.rawId ? '取消中…' : '取消申请' }}
            </HomeButton>
          </view>

          <view v-if="loadingMore" class="rr-more-hint">加载更多…</view>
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
import { formatDisplayTime } from '../utils/display-labels.js'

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
const cancellingId = ref('')
const refreshingId = ref('')
let requestSeq = 0

const meta = computed(() => {
  if (props.kind === 'invoices') {
    return {
      title: '发票申请',
      note: '这里只看申请进度，不代表已经开出正式发票。',
      loadingTitle: '正在加载发票申请…',
      emptyTitle: '暂无发票申请',
      emptyDescription: '下单后如需开票，可在订单相关入口申请',
      failTitle: '发票申请加载失败',
    }
  }
  if (props.kind === 'paymentObservations') {
    return {
      title: '支付记录',
      note: '这里展示已核验的支付观测，金额不等于到账或结算完成。',
      loadingTitle: '正在加载支付记录…',
      emptyTitle: '暂无支付记录',
      emptyDescription: '还没有可展示的已核验支付记录',
      failTitle: '支付记录加载失败',
    }
  }
  return {
    title: '会员记录',
    note: '只展示已审核的普通会员记录，不代表当前权益或返利。',
    loadingTitle: '正在加载会员记录…',
    emptyTitle: '暂无会员记录',
    emptyDescription: '还没有已审核的普通会员记录',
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

const INVOICE_STATE = {
  submitted: '已提交',
  processing: '处理中',
  approved: '已通过',
  rejected: '未通过',
  issued: '已开票',
  cancelled: '已取消',
  draft: '草稿',
}

const INVOICE_KIND = {
  electronic: '电子发票',
  paper: '纸质发票',
  special: '专用发票',
  normal: '普通发票',
}

const HEADER_KIND = {
  personal: '个人',
  enterprise: '企业',
  company: '企业',
}

const PAYMENT_STATE = {
  observed: '已观测',
  verified: '已核验',
  pending: '待确认',
  failed: '未通过',
  succeeded: '渠道回报成功',
  success: '渠道回报成功',
}

const MEMBER_RECORD = {
  active: '有效',
  inactive: '已失效',
  expired: '已过期',
  suspended: '已暂停',
  cancelled: '已取消',
}

const MEMBER_TIER = {
  published: '已发布',
  active: '有效',
  draft: '草稿',
  archived: '已归档',
}

function labelOf(map, raw, fallback = '待确认') {
  const key = raw == null ? '' : String(raw).trim().toLowerCase()
  if (!key) return fallback
  if (map[key]) return map[key]
  // 已是中文则原样展示
  if (/[\u4e00-\u9fff]/.test(String(raw))) return String(raw)
  return String(raw)
}

function statusTone(kind, raw) {
  const key = raw == null ? '' : String(raw).trim().toLowerCase()
  if (['rejected', 'failed', 'cancelled', 'inactive', 'expired', 'suspended'].includes(key)) {
    return 'is-warn'
  }
  if (['issued', 'approved', 'verified', 'active', 'published', 'succeeded', 'success'].includes(key)) {
    return 'is-ok'
  }
  if (kind === 'paymentObservations') return 'is-info'
  return 'is-progress'
}

function formatMoney(amount, currency) {
  const value = amount == null ? '' : String(amount).trim()
  if (!value) return ''
  const code = currency == null ? '' : String(currency).trim().toUpperCase()
  if (!code || code === 'CNY' || code === 'RMB') return `¥${value}`
  return `${code} ${value}`
}

function friendlyId(value, prefix) {
  const raw = value == null ? '' : String(value).trim()
  if (!raw) return '—'
  if (raw.startsWith('fixture-order-detail-')) {
    return `${prefix}${raw.replace('fixture-order-detail-', '')}`
  }
  if (raw.startsWith('inv_demo_')) return `${prefix}${raw.replace('inv_demo_', '')}`
  if (raw.startsWith('payobs_demo_')) return `${prefix}${raw.replace('payobs_demo_', '')}`
  if (raw.startsWith('mem_demo_')) return `${prefix}${raw.replace('mem_demo_', '')}`
  if (raw.length <= 12) return raw
  return `${raw.slice(0, 6)}…${raw.slice(-4)}`
}

function formatTime(value) {
  return formatDisplayTime(value)
}

function mapInvoice(row) {
  const kindLabel = labelOf(INVOICE_KIND, row?.invoice_kind, '')
  const headerLabel = labelOf(HEADER_KIND, row?.header_kind, '')
  const typeText = [kindLabel, headerLabel].filter(Boolean).join(' · ') || '发票申请'
  const state = row?.state == null ? '' : String(row.state)
  return {
    _key: String(row?.id || Math.random()),
    rawId: row?.id == null ? '' : String(row.id),
    title: row?.header_name || typeText,
    subtitle: typeText,
    status: labelOf(INVOICE_STATE, state),
    statusTone: statusTone('invoices', state),
    amountLabel: '申请金额',
    amount: formatMoney(row?.requested_amount, row?.currency_code),
    rows: [
      { key: '关联订单', value: friendlyId(row?.order_id, '订单') },
      { key: '申请编号', value: friendlyId(row?.id, '申请') },
    ],
    date: formatTime(row?.updated_at || row?.created_at),
    hint: state === 'draft' ? '草稿可取消；已开票不可取消' : '进度仅供参考',
    canCancel: state === 'draft' && row?.id != null,
  }
}

async function cancelInvoice(item) {
  if (!item?.canCancel || !item.rawId || cancellingId.value) return
  cancellingId.value = item.rawId
  try {
    const data = await consumerApi.invoices.cancel(item.rawId)
    if (!data?.record?.id || data.record.state !== 'cancelled') {
      uni.showToast({ title: '取消未确认', icon: 'none' })
      return
    }
    uni.showToast({ title: '已取消申请', icon: 'none' })
    await reload()
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    if (status === 503 || code === 'CAPABILITY_DISABLED') {
      uni.showToast({ title: '取消能力尚未开放', icon: 'none' })
    } else if (status === 409) {
      uni.showToast({ title: '当前状态不可取消', icon: 'none' })
    } else {
      uni.showToast({ title: err?.message || '取消失败', icon: 'none' })
    }
  } finally {
    cancellingId.value = ''
  }
}

async function refreshInvoiceDetail(item) {
  if (props.kind !== 'invoices' || !item?.rawId || refreshingId.value) return
  refreshingId.value = item.rawId
  try {
    const data = await consumerApi.invoices.detail(item.rawId)
    const record = data?.record || data
    if (!record?.id) {
      uni.showToast({ title: '详情未返回', icon: 'none' })
      return
    }
    const mapped = mapInvoice(record)
    items.value = items.value.map((row) => (row.rawId === item.rawId ? mapped : row))
    uni.showToast({ title: `状态：${mapped.status}`, icon: 'none' })
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    if (status === 503 || code === 'CAPABILITY_DISABLED') {
      uni.showToast({ title: '发票详情能力尚未开放', icon: 'none' })
    } else if (status === 404) {
      uni.showToast({ title: '申请不存在或无权查看', icon: 'none' })
    } else {
      uni.showToast({ title: err?.message || '详情加载失败', icon: 'none' })
    }
  } finally {
    refreshingId.value = ''
  }
}

function onRecordClick(item) {
  if (props.kind === 'invoices') {
    refreshInvoiceDetail(item)
  }
}

function mapPaymentObservation(row) {
  return {
    _key: String(row?.id || Math.random()),
    title: `订单 ${friendlyId(row?.order_id, '')}`.replace(/\s+/g, ' ').trim() || '支付记录',
    subtitle: '已核验观测',
    status: labelOf(PAYMENT_STATE, row?.reported_state),
    statusTone: statusTone('paymentObservations', row?.reported_state),
    amountLabel: '观测金额',
    amount: formatMoney(row?.reported_amount, row?.currency_code),
    rows: [
      { key: '观测时间', value: formatTime(row?.observed_at) },
      { key: '核验时间', value: formatTime(row?.verified_at) },
    ],
    date: formatTime(row?.created_at),
    hint: '不等于到账',
  }
}

function mapMembership(row) {
  const ends = row?.ends_at ? formatTime(row.ends_at) : '长期有效'
  return {
    _key: String(row?.id || Math.random()),
    title: row?.tier_name || labelOf({}, row?.tier_code, '普通会员'),
    subtitle: '普通会员记录',
    status: labelOf(MEMBER_RECORD, row?.record_status),
    statusTone: statusTone('membership', row?.record_status),
    amount: '',
    amountLabel: '',
    rows: [
      { key: '层级状态', value: labelOf(MEMBER_TIER, row?.tier_status) },
      { key: '生效时间', value: formatTime(row?.starts_at) },
      { key: '截止时间', value: ends },
      { key: '审核时间', value: formatTime(row?.reviewed_at) },
    ],
    date: formatTime(row?.created_at),
    hint: '不等于权益生效',
  }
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
