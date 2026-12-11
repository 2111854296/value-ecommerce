<template>
  <AppPageLayout class="rwr-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar title="我的礼包记录" :back-icon="icon('back')" manual-back @back="goBack" />
    </template>
    <template #sticky>
      <view v-if="filters.length" class="rwr-filters">
        <HomeButton
          v-for="f in filters"
          :key="f.id"
          class="rwr-filter"
          :class="{ 'is-active': activeFilter === f.id }"
          @click="changeFilter(f.id)"
        >{{ f.label }}</HomeButton>
      </view>
    </template>

    <view class="rwr-body">
      <AppListState v-if="bootLoading && !payload" kind="loading" title="正在加载礼包记录…" />
      <template v-else>
        <AppListState
          v-if="fatalError"
          kind="error"
          :title="fatalError.title"
          :description="fatalError.description"
          :icon-src="icon('error')"
          action-label="重新加载"
          @action="reload"
        />
        <template v-else>
          <AppListState
            v-if="emptyState"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('document')"
          />
          <template v-else>
            <HomeButton
              v-for="item in items"
              :key="item.id"
              class="rwr-card"
              @click="openDetail(item)"
            >
              <view class="rwr-row-head">
                <image class="rwr-icon" :src="icon('document')" mode="aspectFit" aria-hidden="true" />
                <text class="rwr-title">{{ item.title }}</text>
              </view>
              <text class="rwr-status" :class="`is-${item.status_tone}`">领取状态：{{ item.status_label }}</text>
              <text class="rwr-meta">时间：{{ item.created_at_label || '以服务端为准' }}</text>
              <text class="rwr-hint">{{ item.note || '无确认记录不得模拟领取' }}</text>
            </HomeButton>
          </template>
          <AppPagination
            v-if="showPager"
            :page="page"
            :page-size="pageSize"
            :total="totalCount"
            :has-more="hasMore"
            :disabled="bootLoading"
            @prev="goPrev"
            @next="goNext"
          />
          <text v-if="previewNote" class="rwr-note">{{ previewNote }}</text>
        </template>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import AppPagination from './AppPagination.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const DEFAULT_FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '待核验' },
  { id: 'claimed', label: '已确认' },
  { id: 'expired', label: '已失效' },
]

const bootLoading = ref(false)
const payload = ref(null)
const items = ref([])
const activeFilter = ref('all')
const page = ref(1)
const pageSize = 4
const serverFilters = ref([])
const forceEmpty = ref(false)
const forceFail = ref(false)
const forceUnavailable = ref(false)

const filters = computed(() => (serverFilters.value.length ? serverFilters.value : DEFAULT_FILTERS))
const hasMore = computed(() => Boolean(payload.value?.has_more))
const totalCount = computed(() => {
  const raw = payload.value?.total
  return raw == null || !Number.isFinite(Number(raw)) ? null : Number(raw)
})
const showPager = computed(() => !bootLoading.value && !fatalError.value && !emptyState.value && (items.value.length > 0 || page.value > 1))
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '礼包记录加载失败',
      description: payload.value?.error?.description || '请检查网络后重试',
    }
  }
  return null
})
const emptyState = computed(() => {
  if (fatalError.value || items.value.length) return null
  return payload.value?.empty || (payload.value?.total === 0
    ? { title: '暂无礼包记录', description: '确认领取后将显示在此；禁止模拟领取' }
    : null)
})

function icon(name) {
  return assetUrl(`static/gift-records/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function fetchPage(nextPage) {
  bootLoading.value = true
  try {
    const data = await consumerApi.gifts.records({
      page: nextPage,
      page_size: pageSize,
      status: activeFilter.value === 'all' ? undefined : activeFilter.value,
      empty: forceEmpty.value ? 1 : undefined,
      query_failed: forceFail.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    payload.value = data
    if (Array.isArray(data.filters) && data.filters.length) serverFilters.value = data.filters
    if (data.active_filter) activeFilter.value = data.active_filter
    items.value = Array.isArray(data.items) ? data.items : []
    page.value = Number(data.page) || nextPage
    if (typeof window !== 'undefined') {
      window.__giftRecordsDebug = {
        count: items.value.length,
        total: data.total,
        page: page.value,
        showPager: true,
      }
    }
  } catch (err) {
    items.value = []
    payload.value = {
      query_ok: false,
      error: { title: '礼包记录加载失败', description: err?.message || '请检查网络后重试', retryable: true },
    }
  } finally {
    bootLoading.value = false
  }
}

function reload() { page.value = 1; fetchPage(1) }
function changeFilter(id) {
  if (!id || id === activeFilter.value) return
  if (!filters.value.some((f) => f.id === id)) return
  activeFilter.value = id
  page.value = 1
  fetchPage(1)
}
function canGoNext() {
  if (totalCount.value != null) return page.value < Math.max(1, Math.ceil(totalCount.value / pageSize))
  return hasMore.value
}
function goPrev() { if (page.value > 1) fetchPage(page.value - 1) }
function goNext() { if (canGoNext()) fetchPage(page.value + 1) }

function openDetail(item) {
  const path = item?.detail?.path
  if (!path) {
    uni.showToast({ title: '礼包详情尚未接通', icon: 'none' })
    return
  }
  uni.navigateTo({ url: path, fail: () => uni.showToast({ title: '跳转失败', icon: 'none' }) })
}

function goBack() {
  uni.navigateBack({ fail: () => uni.redirectTo({ url: '/pages/gifts/index' }) })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceFail.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  reload()
})
</script>

<style scoped src="./reward-watch-records-page.css"></style>
