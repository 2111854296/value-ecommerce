<template>
  <AppPageLayout class="trc-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="任务完成记录"
        :back-icon="icon('back')"
        fallback-tab="/pages/tasks/index"
        manual-back
        @back="goBack"
      />
    </template>
    <template #sticky>
      <view v-if="filters.length" class="trc-filters">
        <HomeButton
          v-for="f in filters"
          :key="f.id"
          class="trc-filter"
          :class="{ 'is-active': activeFilter === f.id }"
          @click="changeFilter(f.id)"
        >{{ f.label }}</HomeButton>
      </view>
    </template>
    <view class="trc-body">
      <AppListState v-if="bootLoading && !payload" kind="loading" title="正在加载记录…" />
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
            :action-label="emptyState.action_label || ''"
            @action="openTasks"
          />
          <template v-else>
            <HomeButton
              v-for="item in items"
              :key="item.id"
              class="trc-card"
              @click="openDetail(item)"
            >
              <view class="trc-row-head">
                <text class="trc-title">{{ item.title }}</text>
                <text class="trc-status" :class="`is-${item.status_tone}`">{{ item.status_label }}</text>
              </view>
              <text class="trc-meta">提交 {{ item.submitted_at_label }}</text>
              <text class="trc-reward">{{ item.reward_display }}</text>
              <text v-if="!item.reward_confirmed" class="trc-hint">{{ item.note || '提交≠完成；奖励待核验' }}</text>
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
          <text v-if="previewNote" class="trc-note">{{ previewNote }}</text>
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
  { id: 'pending', label: '待确认' },
  { id: 'completed', label: '已完成' },
  { id: 'rejected', label: '未通过' },
]

const bootLoading = ref(false)
const payload = ref(null)
const items = ref([])
const activeFilter = ref('all')
const page = ref(1)
const pageSize = 4
const serverFilters = ref([])
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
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
      title: payload.value?.error?.title || '任务记录加载失败',
      description: payload.value?.error?.description || '请检查网络后重试',
    }
  }
  return null
})
const emptyState = computed(() => {
  if (fatalError.value || items.value.length) return null
  return payload.value?.empty || (payload.value?.total === 0 ? { title: '暂无任务记录', description: '完成任务并经确认后显示' } : null)
})

function icon(name) {
  return assetUrl(`static/task-records/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function fetchPage(nextPage) {
  bootLoading.value = true
  try {
    // Formal path: GET /tasks/submissions (published tasks only; no evidence/reward fields).
    const data = await consumerApi.tasks.submissions({
      page: nextPage,
      page_size: pageSize,
    })
    const rows = Array.isArray(data?.items) ? data.items : []
    const filtered = activeFilter.value === 'all'
      ? rows
      : rows.filter((row) => String(row.state || '') === activeFilter.value)
    const mapped = filtered.map((row) => ({
      id: String(row.id),
      title: row.title || '任务提交',
      status: row.state || '',
      status_label: row.state === 'unverified' ? '未核验' : (row.state || '—'),
      subtitle: row.kind ? `类型：${row.kind}` : '',
      created_at: row.created_at || '',
    }))
    payload.value = {
      query_ok: true,
      preview: false,
      items: mapped,
      total: data?.total,
      page: data?.page || nextPage,
      has_more: Number(data?.total || 0) > nextPage * pageSize,
      empty: mapped.length ? null : { title: '暂无任务记录', description: '提交不等于完成或奖励到账' },
    }
    items.value = mapped
    page.value = Number(data?.page) || nextPage
    if (typeof window !== 'undefined') {
      window.__taskRecordsDebug = {
        filter: activeFilter.value,
        count: items.value.length,
        total: data?.total,
        page: page.value,
        showPager: true,
      }
    }
  } catch (err) {
    items.value = []
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    payload.value = {
      query_ok: false,
      error: {
        title: status === 503 || code === 'CAPABILITY_DISABLED' ? '任务记录尚未开放' : '任务记录加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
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
function goPrev() { if (page.value > 1 && !bootLoading.value) fetchPage(page.value - 1) }
function goNext() { if (!bootLoading.value && canGoNext()) fetchPage(page.value + 1) }
function openDetail(item) {
  const path = item?.detail?.path
  if (path) uni.navigateTo({ url: path, fail: () => toast('任务详情尚未接通') })
  else toast('任务详情尚未接入')
}
function openTasks() {
  uni.switchTab({ url: '/pages/tasks/index', fail: () => toast('无法打开任务中心') })
}
function goBack() {
  uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/tasks/index' }) })
}
function toast(title) { uni.showToast({ title, icon: 'none' }) }

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  if (query?.demo === 'filtered') activeFilter.value = 'completed'
  if (query?.status || query?.filter) activeFilter.value = String(query.status || query.filter)
  reload()
})
</script>

<style scoped src="./task-records-page.css"></style>
