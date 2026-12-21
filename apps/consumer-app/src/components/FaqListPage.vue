<template>
  <AppPageLayout
    class="faq-page"
    :show-tab-bar="false"
    v-model:scroll-top="scrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="常见问题"
        :back-icon="icon('back')"
        fallback-tab="/pages/support/index"
        manual-back
        @back="goBack"
      />
    </template>

    <template #sticky>
      <view class="faq-filters">
        <view class="faq-search">
          <image class="faq-search-icon" :src="icon('search')" mode="aspectFit" aria-hidden="true" />
          <input
            class="faq-search-input"
            :value="draftKeyword"
            type="text"
            confirm-type="search"
            maxlength="40"
            placeholder="搜索常见问题"
            aria-label="搜索常见问题"
            @input="onKeywordInput"
            @confirm="submitSearch"
          />
          <HomeButton
            v-if="draftKeyword"
            class="faq-search-clear"
            aria-label="清除搜索"
            @click="clearKeyword"
          >
            <image class="faq-clear-icon" :src="icon('clear')" mode="aspectFit" />
          </HomeButton>
        </view>

        <scroll-view scroll-x class="faq-cats" :show-scrollbar="false">
          <view class="faq-cats-inner" role="tablist" aria-label="问题分类">
            <HomeButton
              v-for="cat in categories"
              :key="cat.key"
              class="faq-cat"
              :class="{ 'is-active': category === cat.key }"
              role="tab"
              :aria-selected="category === cat.key"
              @click="setCategory(cat.key)"
            >
              {{ cat.label }}
              <view v-if="category === cat.key" class="faq-cat-line" aria-hidden="true" />
            </HomeButton>
          </view>
        </scroll-view>
      </view>
    </template>

    <view class="faq-body">
      <view v-if="bootLoading && !items.length && !fatalError && !emptyState" class="faq-boot">
        正在加载常见问题…
      </view>

      <AppListState
        v-else-if="fatalError"
        class="faq-state"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon(fatalError.icon || 'error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : ''"
        @action="reloadAll"
      />

      <AppListState
        v-else-if="emptyState"
        class="faq-state"
        kind="empty"
        :title="emptyState.title"
        :description="emptyState.description"
        :icon-src="icon('help')"
        :action-label="emptyState.action_label || '清除筛选'"
        @action="clearFilters"
      />

      <template v-else-if="items.length">
        <text class="faq-section-title">{{ sectionTitle }}</text>
        <view class="faq-card">
          <HomeButton
            v-for="item in items"
            :key="item.id"
            class="faq-row"
            :aria-label="item.title"
            @click="openDetail(item)"
          >
            <text class="faq-row-title">{{ item.title }}</text>
            <image class="faq-row-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
          </HomeButton>
        </view>

        <AppListState
          v-if="loadingMore"
          kind="more"
          :title="loadingMoreLabel"
        />
        <AppListState
          v-else-if="loadMoreFailed"
          kind="error"
          title="加载更多失败"
          description="请重试"
          :icon-src="icon('error')"
          action-label="重试"
          @action="loadMore"
        />
        <text v-else-if="hasMore" class="faq-more">{{ moreLabel }}</text>
        <AppListState
          v-else
          kind="end"
          :title="endLabel"
        />
      </template>

      <text v-if="previewNote" class="faq-note">{{ previewNote }}</text>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { usePagedList } from '../composables/usePagedList.js'

const DEFAULT_CATEGORIES = [
  { key: 'all', label: '全部' },
  { key: 'after_sales', label: '订单售后' },
  { key: 'account', label: '账户安全' },
  { key: 'other', label: '其他' },
]

const keyword = ref('')
const draftKeyword = ref('')
const category = ref('all')
const categories = ref(DEFAULT_CATEGORIES.slice())
const bootLoading = ref(true)
const loadMoreFailed = ref(false)
const lastPayload = ref(null)
const previewNote = ref('')
const sectionTitle = ref('问题列表')
const metaLabels = ref({
  more_label: '上拉加载更多',
  end_label: '没有更多问题',
  loading_more_label: '正在加载更多…',
})
const restoredOnce = ref(false)
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)

const {
  items,
  hasMore,
  loading,
  loadingMore,
  scrollTop,
  reload,
  loadMore: pagedLoadMore,
  resetAndReload,
} = usePagedList({ pageSize: 6, keyOf: (item) => item?.id })

const moreLabel = computed(() => metaLabels.value.more_label || '上拉加载更多')
const endLabel = computed(() => metaLabels.value.end_label || '没有更多问题')
const loadingMoreLabel = computed(() => metaLabels.value.loading_more_label || '正在加载更多…')

const fatalError = computed(() => {
  const err = lastPayload.value?.error
  if (!err || lastPayload.value?.query_ok === true) return null
  return {
    title: err.title || '问题加载失败',
    description: err.description || '请检查网络后重试',
    retryable: err.retryable !== false,
    icon: 'error',
  }
})

const emptyState = computed(() => {
  if (fatalError.value || bootLoading.value || loading.value) return null
  if (items.value.length) return null
  if (lastPayload.value?.query_ok !== true) return null
  return lastPayload.value?.empty || {
    title: '暂无相关问题',
    description: '试试其他关键词或分类',
    action_label: '清除筛选',
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/faq/${key}.svg`)
}

function fetcher({ page, pageSize }) {
  return consumerApi.faqs.list({
    page,
    page_size: pageSize,
    keyword: keyword.value || undefined,
    category: category.value,
    empty: forceEmpty.value ? 1 : undefined,
    query_failed: forceQueryFailed.value ? 1 : undefined,
    unavailable: forceUnavailable.value ? 1 : undefined,
  })
}

function applyMeta(data) {
  if (!data || typeof data !== 'object') return
  lastPayload.value = data
  previewNote.value = data.preview ? (data.note || '') : ''
  if (typeof data.section_title === 'string' && data.section_title) {
    sectionTitle.value = data.section_title
  }
  if (Array.isArray(data.categories) && data.categories.length) {
    categories.value = data.categories
  }
  metaLabels.value = {
    more_label: data.more_label || '上拉加载更多',
    end_label: data.end_label || '没有更多问题',
    loading_more_label: data.loading_more_label || '正在加载更多…',
  }
  if (data.filter) {
    if (data.filter.category) category.value = data.filter.category
    if (data.filter.keyword != null && !keyword.value) {
      keyword.value = data.filter.keyword
      draftKeyword.value = data.filter.keyword
    }
  }
}

async function reloadAll() {
  loadMoreFailed.value = false
  bootLoading.value = true
  try {
    const data = await reload(fetcher)
    applyMeta(data)
  } catch (err) {
    lastPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非正式客服政策',
      error: {
        title: '问题加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  } finally {
    bootLoading.value = false
    syncDebug()
  }
}

async function loadMore() {
  if (!hasMore.value || loadingMore.value || loading.value) return
  loadMoreFailed.value = false
  try {
    const data = await pagedLoadMore(fetcher)
    if (data) applyMeta(data)
    syncDebug()
  } catch (err) {
    loadMoreFailed.value = true
    toast(err?.message || '加载更多失败')
    syncDebug()
  }
}

function onKeywordInput(event) {
  draftKeyword.value = event?.detail?.value ?? event?.target?.value ?? ''
}

function submitSearch() {
  keyword.value = String(draftKeyword.value || '').trim()
  draftKeyword.value = keyword.value
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '搜索失败'))
}

function clearKeyword() {
  keyword.value = ''
  draftKeyword.value = ''
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '清除失败'))
}

function setCategory(key) {
  if (!key || category.value === key) return
  category.value = key
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '分类切换失败'))
}

function clearFilters() {
  keyword.value = ''
  draftKeyword.value = ''
  category.value = 'all'
  forceEmpty.value = false
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '清除筛选失败'))
}

function openDetail(item) {
  const detail = item?.detail
  if (detail?.available && detail?.path) {
    uni.navigateTo({
      url: detail.path,
      fail: () => toast(detail.message || '问题详情尚未接通'),
    })
    return
  }
  toast(detail?.message || '问题详情尚未接入（B13-03）')
}

function goBack() {
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: '/pages/support/index',
        fail: () => toast('无法返回客服中心'),
      })
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__faqListDebug = {
    count: items.value.length,
    hasMore: hasMore.value,
    keyword: keyword.value,
    category: category.value,
    scrollTop: scrollTop.value,
    filtered: lastPayload.value?.filtered === true,
  }
  window.__faqListActions = {
    loadMore: () => loadMore(),
    reload: () => reloadAll(),
    clear: () => clearFilters(),
  }
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }

  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  if (query?.category) category.value = String(query.category)
  if (query?.keyword) {
    keyword.value = String(query.keyword)
    draftKeyword.value = keyword.value
  }
  if (query?.demo === 'filtered') {
    category.value = 'after_sales'
    keyword.value = '退款'
    draftKeyword.value = '退款'
  }

  reloadAll()
})

onShow(() => {
  if (restoredOnce.value) syncDebug()
  restoredOnce.value = true
})
</script>

<style scoped src="./faq-list-page.css"></style>
