<template>
  <AppPageLayout class="fr-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="我的反馈"
        :back-icon="icon('back')"
        fallback-tab="/pages/feedback/index"
        manual-back
        @back="goBack"
      />
    </template>

    <template #sticky>
      <view v-if="filters.length" class="fr-filters">
        <HomeButton
          v-for="item in filters"
          :key="item.id"
          class="fr-filter"
          :class="{ 'is-active': activeFilter === item.id }"
          @click="changeFilter(item.id)"
        >
          {{ item.label }}
        </HomeButton>
      </view>
    </template>

    <view class="fr-body">
      <AppListState
        v-if="bootLoading && !payload"
        kind="loading"
        title="正在加载反馈记录…"
      />

      <template v-else>
        <AppListState
          v-if="fatalError"
          class="fr-state"
          kind="error"
          :title="fatalError.title"
          :description="fatalError.description"
          :icon-src="icon('error')"
          :action-label="fatalError.retryable !== false ? '重新加载' : ''"
          @action="reload"
        />

        <template v-else>
          <AppListState
            v-if="emptyState"
            class="fr-state"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('document')"
            :action-label="emptyState.action_label || '去反馈'"
            @action="openCreate"
          />

          <template v-else>
            <HomeButton
              v-for="item in items"
              :key="item.id"
              class="fr-card fr-record"
              :aria-label="item.content"
              @click="openDetail(item)"
            >
              <view class="fr-record-head">
                <text class="fr-type">{{ item.type_label || '其他' }}</text>
                <text
                  class="fr-status"
                  :class="`is-${item.status_tone || 'pending'}`"
                >
                  {{ item.status_label || '状态待确认' }}
                </text>
              </view>
              <text class="fr-content">{{ item.content }}</text>
              <view class="fr-record-foot">
                <text class="fr-date">{{ item.created_at_label || item.created_at || '' }}</text>
                <image class="fr-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
              </view>
            </HomeButton>
          </template>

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

          <text v-if="previewNote" class="fr-note">{{ previewNote }}</text>
        </template>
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

const DEFAULT_FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '待处理' },
  { id: 'processing', label: '处理中' },
  { id: 'replied', label: '已回复' },
  { id: 'closed', label: '已关闭' },
]

const forceUnavailable = ref(false)
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const payload = ref(null)
const items = ref([])
const activeFilter = ref('all')
const page = ref(1)
const pageSize = 5
const serverFilters = ref([])

const filters = computed(() => (
  serverFilters.value.length ? serverFilters.value : DEFAULT_FILTERS
))
const hasMore = computed(() => Boolean(payload.value?.has_more))
const totalCount = computed(() => {
  const raw = payload.value?.total
  if (raw == null || raw === '' || !Number.isFinite(Number(raw))) return null
  return Number(raw)
})
const showPager = computed(() => (
  !bootLoading.value
  && !fatalError.value
  && !emptyState.value
  && (items.value.length > 0 || page.value > 1)
))
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '反馈记录加载失败',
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
    return {
      title: '暂无反馈记录',
      description: '提交意见后可在此查看进度',
      action_label: '去反馈',
      action_path: '/pages/feedback/index',
    }
  }
  return null
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/feedback/${key}.svg`)
}

async function fetchPage(nextPage) {
  bootLoading.value = true
  try {
    const data = await consumerApi.feedback.list({
      page: nextPage,
      page_size: pageSize,
      status: activeFilter.value === 'all' ? undefined : activeFilter.value,
      empty: forceEmpty.value ? 1 : undefined,
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('反馈记录响应格式无法识别。')

    if (Array.isArray(data.filters) && data.filters.length) {
      serverFilters.value = data.filters
    }
    if (typeof data.active_filter === 'string' && data.active_filter) {
      activeFilter.value = data.active_filter
    }

    payload.value = data
    items.value = Array.isArray(data.items) ? data.items : []
    page.value = Number(data.page) || nextPage
  } catch (err) {
    items.value = []
    payload.value = {
      query_ok: false,
      error: {
        title: '反馈记录加载失败',
        description: err?.status === 404
          ? '反馈记录接口尚未开放。'
          : (err?.message || '请检查网络后重新查询'),
        retryable: true,
      },
    }
  } finally {
    bootLoading.value = false
    loadingMore.value = false
    if (typeof window !== 'undefined') {
      window.__feedbackRecordsDebug = {
        filter: activeFilter.value,
        count: items.value.length,
        total: payload.value?.total,
        page: page.value,
        queryOk: payload.value?.query_ok,
        hasMore: payload.value?.has_more,
        showPager: showPager.value,
      }
    }
  }
}

function reload() {
  page.value = 1
  fetchPage(1)
}

function changeFilter(filterId) {
  if (!filterId || filterId === activeFilter.value) return
  if (!filters.value.some((item) => item.id === filterId)) return
  activeFilter.value = filterId
  page.value = 1
  fetchPage(1)
}

function canGoNext() {
  if (totalCount.value != null && pageSize > 0) {
    return page.value < Math.max(1, Math.ceil(totalCount.value / pageSize))
  }
  return hasMore.value
}

function goPrev() {
  if (page.value <= 1 || bootLoading.value || loadingMore.value) return
  fetchPage(page.value - 1)
}

function goNext() {
  if (bootLoading.value || loadingMore.value || !canGoNext()) return
  fetchPage(page.value + 1)
}

function openDetail(item) {
  const detail = item?.detail
  if (detail?.available && detail?.path) {
    uni.navigateTo({
      url: detail.path,
      fail: () => toast(detail.message || '反馈详情尚未接通'),
    })
    return
  }
  toast(detail?.message || '反馈详情尚未接入')
}

function openCreate() {
  const path = emptyState.value?.action_path
    || payload.value?.create_path
    || '/pages/feedback/index'
  uni.navigateTo({
    url: path,
    fail: () => toast('无法打开意见反馈'),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: '/pages/feedback/index',
        fail: () => toast('无法返回'),
      })
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  if (query?.filter || query?.status) {
    activeFilter.value = String(query.filter || query.status)
  }
  reload()
})

const didShowOnce = ref(false)
onShow(() => {
  if (!didShowOnce.value) {
    didShowOnce.value = true
    return
  }
  if (!bootLoading.value) {
    // 从详情/提交页返回时刷新，展示预览写入的新记录
    fetchPage(page.value)
  }
})
</script>

<style scoped src="./feedback-records-page.css"></style>
