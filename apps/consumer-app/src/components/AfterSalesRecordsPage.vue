<template>
  <view class="asr-page">
    <view class="asr-chrome">
      <view class="asr-nav">
        <HomeButton class="asr-nav-btn" aria-label="返回" @click="back">
          <image class="asr-nav-icon" :src="icon('back')" mode="aspectFit" />
        </HomeButton>
        <text class="asr-nav-title">售后记录</text>
        <view class="asr-nav-spacer" />
      </view>
    </view>

    <view class="asr-body">
      <view v-if="bootLoading && !payload" class="asr-boot">正在加载售后记录…</view>

      <template v-else>
        <view v-if="filters.length" class="asr-card asr-filters">
          <HomeButton
            v-for="item in filters"
            :key="item.id"
            class="asr-filter"
            :class="{ 'is-active': activeFilter === item.id }"
            @click="changeFilter(item.id)"
          >
            {{ item.label }}
          </HomeButton>
        </view>

        <view v-if="fatalError" class="asr-card asr-state-card">
          <view class="asr-state-icon-wrap">
            <image class="asr-state-icon" :src="icon('alert')" mode="aspectFit" />
          </view>
          <text class="asr-state-title">{{ fatalError.title }}</text>
          <text class="asr-state-desc">{{ fatalError.description }}</text>
          <HomeButton
            v-if="fatalError.retryable !== false"
            class="asr-retry"
            @click="reload"
          >
            重新加载
          </HomeButton>
        </view>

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
            :key="item.id"
            class="asr-card asr-record"
          >
            <view class="asr-record-head">
              <text class="asr-ticket">售后单号：{{ item.ticket_no || item.id }}</text>
              <text
                class="asr-status"
                :class="{
                  'is-active': item.status_tone === 'active',
                  'is-muted': item.status_tone === 'muted',
                }"
              >
                {{ item.status_label || '状态待确认' }}
              </text>
            </view>

            <view class="asr-product">
              <image
                v-if="item.product?.cover_url"
                class="asr-thumb"
                :src="resolveMedia(item.product.cover_url)"
                mode="aspectFill"
              />
              <view v-else class="asr-thumb-fallback">
                <image class="asr-thumb-icon" :src="icon('package')" mode="aspectFit" />
              </view>
              <view class="asr-product-copy">
                <text class="asr-product-name">{{ item.product?.name || '商品' }}</text>
                <text v-if="item.product?.spec_label" class="asr-muted">{{ item.product.spec_label }}</text>
                <text v-if="item.type_label" class="asr-muted">{{ item.type_label }}</text>
              </view>
            </view>

            <view class="asr-amounts">
              <view v-if="item.display_applied_amount" class="asr-amount-row">
                <text class="asr-amount-key">{{ item.amount_caption || '申请退款' }}</text>
                <text class="asr-amount-value">{{ item.display_applied_amount }}</text>
              </view>
              <view v-if="item.display_approved_amount" class="asr-amount-row">
                <text class="asr-amount-key">核准退款</text>
                <text class="asr-amount-value is-secondary">{{ item.display_approved_amount }}</text>
              </view>
              <view v-if="item.display_received_amount" class="asr-amount-row">
                <text class="asr-amount-key">实际到账</text>
                <text class="asr-amount-value is-secondary">{{ item.display_received_amount }}</text>
              </view>
            </view>

            <view class="asr-actions">
              <text class="asr-date">{{ item.display_created_at || item.created_at || '' }}</text>
              <HomeButton
                v-if="item.show_progress_action !== false"
                class="asr-progress"
                @click="openProgress(item)"
              >
                查看进度
              </HomeButton>
            </view>
          </view>

          <view v-if="loadingMore" class="asr-more">正在加载更多…</view>
          <HomeButton
            v-else-if="hasMore"
            class="asr-load-more"
            @click="loadMore"
          >
            加载更多
          </HomeButton>
          <view v-else-if="items.length" class="asr-more">没有更多记录了</view>

          <text v-if="previewNote" class="asr-note">{{ previewNote }}</text>
        </template>
      </template>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const forceUnavailable = ref(false)
const forceEmpty = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const payload = ref(null)
const items = ref([])
const activeFilter = ref('all')
const page = ref(1)

const filters = computed(() => (Array.isArray(payload.value?.filters) ? payload.value.filters : []))
const hasMore = computed(() => Boolean(payload.value?.has_more))
const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '售后记录加载失败',
      description: payload.value?.error?.description || '请检查网络后重新查询',
      retryable: payload.value?.error?.retryable !== false,
    }
  }
  return null
})

const emptyState = computed(() => {
  if (fatalError.value) return null
  if (items.value.length) return null
  if (payload.value?.empty) return payload.value.empty
  if (payload.value?.total === 0) {
    return { title: '暂无售后记录', description: '当前筛选下没有售后记录' }
  }
  return null
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/after-sales-records/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (append) loadingMore.value = true
  else bootLoading.value = true
  try {
    const data = await consumerApi.afterSalesRecords.list({
      filter: activeFilter.value,
      page: nextPage,
      page_size: 10,
      unavailable: forceUnavailable.value ? 1 : undefined,
      empty: forceEmpty.value ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('售后记录响应格式无法识别。')
    payload.value = data
    if (typeof data.active_filter === 'string' && data.active_filter) {
      activeFilter.value = data.active_filter
    }
    const list = Array.isArray(data.items) ? data.items : []
    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    if (typeof window !== 'undefined') {
      window.__afterSalesRecordsDebug = {
        filter: activeFilter.value,
        count: items.value.length,
        total: data.total,
        queryOk: data.query_ok,
        hasMore: data.has_more,
      }
    }
  } catch (err) {
    if (!append) {
      items.value = []
      payload.value = {
        query_ok: false,
        filters: filters.value.length
          ? filters.value
          : [
              { id: 'all', label: '全部' },
              { id: 'processing', label: '处理中' },
              { id: 'closed', label: '已结束' },
            ],
        active_filter: activeFilter.value,
        error: {
          title: '售后记录加载失败',
          description: err?.status === 404
            ? '售后记录接口尚未开放。'
            : (err?.message || '请检查网络后重新查询'),
          retryable: true,
        },
      }
    } else {
      toast(err?.message || '加载更多失败')
    }
  } finally {
    bootLoading.value = false
    loadingMore.value = false
  }
}

function reload() {
  page.value = 1
  fetchPage(1, { append: false })
}

function changeFilter(filterId) {
  if (!filterId || filterId === activeFilter.value) return
  // 仅使用接口下发的筛选 id，不在前端推导状态归类
  if (!filters.value.some((item) => item.id === filterId)) return
  activeFilter.value = filterId
  page.value = 1
  fetchPage(1, { append: false })
}

function loadMore() {
  if (!hasMore.value || loadingMore.value || bootLoading.value) return
  fetchPage(page.value + 1, { append: true })
}

function openProgress(item) {
  const progress = item?.progress
  if (!progress || progress.available !== true || !progress.path) {
    toast(progress?.message || '售后进度页尚未接入（B9-09）')
    return
  }
  const sep = progress.path.includes('?') ? '&' : '?'
  const filterQuery = activeFilter.value
    ? `${sep}filter=${encodeURIComponent(activeFilter.value)}`
    : ''
  uni.navigateTo({
    url: `${progress.path}${filterQuery}`,
    fail: () => toast(progress.message || '售后进度页尚未接通'),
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
  } catch { /* 二级页无五栏 */ }
  forceUnavailable.value = query?.demo === 'error' || query?.unavailable === '1'
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  if (query?.filter) activeFilter.value = String(query.filter)
  reload()
})
</script>

<style scoped src="./after-sales-records-page.css"></style>
