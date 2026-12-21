<template>
  <AppPageLayout
    class="sp-page"
    :show-tab-bar="false"
    v-model:scroll-top="scrollTop"
    :refresher-enabled="!!storeId && !bootFatal"
    :refresher-triggered="refreshing"
    @reach-bottom="loadMore"
    @refresh="onPullRefresh"
  >
    <template #nav>
      <AppNavBar
        title="店铺商品"
        :back-icon="icon('back')"
        fallback-tab="/pages/store/index"
        :manual-back="Boolean(storeId)"
        @back="goBack"
      />
    </template>

    <template v-if="storeId" #sticky>
      <view class="sp-filters">
        <view class="sp-search">
          <image class="sp-search-icon" :src="icon('search')" mode="aspectFit" aria-hidden="true" />
          <input
            class="sp-search-input"
            :value="keyword"
            type="text"
            confirm-type="search"
            maxlength="40"
            placeholder="搜索店内商品"
            aria-label="搜索店内商品"
            @input="onKeywordInput"
            @confirm="submitSearch"
          />
          <HomeButton
            v-if="keyword"
            class="sp-search-clear"
            aria-label="清除搜索"
            @click="clearKeyword"
          >
            <image class="sp-clear-icon" :src="icon('close')" mode="aspectFit" />
          </HomeButton>
        </view>

        <scroll-view scroll-x class="sp-cats" :show-scrollbar="false">
          <view class="sp-cats-inner" role="tablist" aria-label="商品分类">
            <HomeButton
              v-for="cat in categories"
              :key="cat.key"
              class="sp-cat"
              :class="{ 'is-active': category === cat.key }"
              role="tab"
              :aria-selected="category === cat.key"
              @click="setCategory(cat.key)"
            >
              {{ cat.label }}
            </HomeButton>
          </view>
        </scroll-view>

        <view class="sp-sort" role="tablist" aria-label="排序">
          <HomeButton
            v-for="opt in sortOptions"
            :key="opt.key"
            class="sp-sort-item"
            :class="{ 'is-active': sortKey === opt.key }"
            role="tab"
            :aria-selected="sortKey === opt.key"
            @click="setSort(opt)"
          >
            <text>{{ opt.label }}</text>
            <image
              v-if="opt.toggle"
              class="sp-sort-icon"
              :class="{ 'is-desc': priceDir === 'desc' }"
              :src="icon('sort')"
              mode="aspectFit"
            />
          </HomeButton>
        </view>
      </view>
    </template>

    <view class="sp-body">
      <view v-if="bootLoading && !items.length && !fatalError && !listError" class="sp-boot">
        正在加载店铺商品…
      </view>

      <AppListState
        v-else-if="fatalError"
        class="sp-state"
        :kind="fatalError.login ? 'unauthorized' : 'error'"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon(fatalError.icon || 'alert')"
        :action-label="fatalError.login ? '立即登录' : (fatalError.retryable !== false ? '重新加载' : '')"
        @action="fatalError.login ? goAccount() : reloadAll()"
      />

      <AppListState
        v-else-if="listError && !items.length"
        class="sp-state"
        kind="error"
        :title="listError.title"
        :description="listError.description"
        :icon-src="icon('alert')"
        action-label="重新加载"
        @action="reloadAll"
      />

      <AppListState
        v-else-if="emptyState"
        class="sp-state"
        kind="empty"
        :title="emptyState.title"
        :description="emptyState.description"
        :icon-src="icon('package')"
        :action-label="emptyState.action_label || '清除筛选'"
        @action="clearFilters"
      />

      <template v-else>
        <StoreProductGrid
          :items="items"
          :placeholder-icon="icon('package')"
          @open="openProduct"
        />

        <AppListState
          v-if="loadingMore"
          kind="more"
          :title="loadingMoreLabel"
        />
        <AppListState
          v-else-if="hasMore"
          kind="more"
          :title="moreLabel"
        />
        <AppListState
          v-else-if="items.length"
          kind="end"
          :title="endLabel"
        />
        <HomeButton
          v-if="loadMoreFailed"
          class="sp-more-retry"
          @click="loadMore"
        >
          加载失败 · 重试
        </HomeButton>
      </template>

      <text v-if="previewNote" class="sp-note">{{ previewNote }}</text>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import StoreProductGrid from './StoreProductGrid.vue'
import { usePagedList } from '../composables/usePagedList.js'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const storeId = ref('')
const bootLoading = ref(true)
const refreshing = ref(false)
const loadMoreFailed = ref(false)
const keyword = ref('')
const draftKeyword = ref('')
const category = ref('all')
const categoryId = ref('')
const sortKey = ref('comprehensive')
const priceDir = ref('asc')
const categories = ref([
  { key: 'all', label: '全部' },
  { key: 'new', label: '新品' },
  { key: 'food', label: '食品' },
  { key: 'home', label: '家居' },
])
const sortOptions = ref([
  { key: 'comprehensive', label: '综合' },
  { key: 'new', label: '新品' },
  { key: 'price', label: '价格', toggle: true },
])
const metaLabels = ref({
  more_label: '上拉加载更多',
  loading_more_label: '正在加载更多…',
  end_label: '— 已显示全部商品 —',
})
const lastPayload = ref(null)
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forceUnauthorized = ref(false)
const restoredOnce = ref(false)

const {
  items,
  hasMore,
  loading,
  loadingMore,
  error: pagedError,
  scrollTop,
  reload,
  loadMore: pagedLoadMore,
  resetAndReload,
} = usePagedList({
  pageSize: 6,
  keyOf: (item) => item?.product_id,
})

const bootFatal = computed(() => Boolean(fatalError.value) && !items.value.length)

const previewNote = computed(() => (
  lastPayload.value?.preview ? (lastPayload.value.note || '静态设计示例 · 非真实店铺商品') : ''
))

const fatalError = computed(() => {
  const err = lastPayload.value?.error
  if (!err || lastPayload.value?.query_ok === true) return null
  if (items.value.length) return null
  const code = err.code || ''
  return {
    title: err.title || '商品加载失败',
    description: err.description || '',
    retryable: err.retryable !== false,
    login: code === 'UNAUTHENTICATED',
    icon: code === 'UNAUTHENTICATED' ? 'search' : 'alert',
  }
})

const listError = computed(() => {
  if (fatalError.value) return null
  if (!pagedError.value || items.value.length) return null
  return {
    title: '商品加载失败',
    description: pagedError.value?.message || '请检查网络后重新加载',
  }
})

const emptyState = computed(() => {
  if (loading.value || fatalError.value || listError.value || items.value.length) return null
  return lastPayload.value?.empty || {
    title: '暂无符合条件的商品',
    description: '试试其他分类或搜索词',
    action_label: '清除筛选',
  }
})

const moreLabel = computed(() => metaLabels.value.more_label || '上拉加载更多')
const loadingMoreLabel = computed(() => metaLabels.value.loading_more_label || '正在加载更多…')
const endLabel = computed(() => metaLabels.value.end_label || '— 已显示全部商品 —')

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/store-products/${key}.svg`)
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__storeProductsDebug = {
    storeId: storeId.value,
    count: items.value.length,
    hasMore: hasMore.value,
    keyword: keyword.value,
    category: category.value,
    categoryId: categoryId.value,
    sort: sortKey.value,
    priceDir: priceDir.value,
    scrollTop: scrollTop.value,
    filtered: lastPayload.value?.filtered === true,
  }
  window.__storeProductsActions = {
    loadMore: () => loadMore(),
    reload: () => reloadAll(),
  }
}

function fetcher({ page, pageSize }) {
  return consumerApi.stores.products(storeId.value, {
    page,
    page_size: pageSize,
    keyword: keyword.value || undefined,
    category: categoryId.value ? undefined : category.value,
    category_id: categoryId.value || undefined,
    sort: sortKey.value,
    price_dir: sortKey.value === 'price' ? priceDir.value : undefined,
    empty: forceEmpty.value ? 1 : undefined,
    query_failed: forceQueryFailed.value ? 1 : undefined,
    unavailable: forceUnavailable.value ? 1 : undefined,
    unauthorized: forceUnauthorized.value ? 1 : undefined,
  })
}

function applyMeta(data) {
  if (!data || typeof data !== 'object') return
  lastPayload.value = data
  if (Array.isArray(data.categories) && data.categories.length) {
    categories.value = data.categories
  }
  if (Array.isArray(data.sort_options) && data.sort_options.length) {
    sortOptions.value = data.sort_options
  }
  metaLabels.value = {
    more_label: data.more_label || '上拉加载更多',
    loading_more_label: data.loading_more_label || '正在加载更多…',
    end_label: data.end_label || '— 已显示全部商品 —',
  }
  if (data.filter) {
    if (data.filter.category) category.value = data.filter.category
    if (data.filter.category_id != null) categoryId.value = String(data.filter.category_id || '')
    if (data.filter.sort) sortKey.value = data.filter.sort
    if (data.filter.price_dir) priceDir.value = data.filter.price_dir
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
    if (data?.query_ok === false && data?.error) {
      // fatal via lastPayload
    }
  } catch (err) {
    const status = Number(err?.status) || 0
    const code = err?.code || ''
    const unauth = status === 401 || code === 'UNAUTHENTICATED'
    lastPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非真实店铺商品',
      error: {
        title: unauth ? '请先登录' : '商品加载失败',
        description: unauth
          ? '登录后可查看店铺商品。'
          : (err?.message || '请检查网络后重新加载'),
        retryable: !unauth,
        code: unauth ? 'UNAUTHENTICATED' : 'QUERY_FAILED',
      },
    }
  } finally {
    bootLoading.value = false
    refreshing.value = false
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

async function onPullRefresh() {
  refreshing.value = true
  await reloadAll()
}

function onKeywordInput(event) {
  draftKeyword.value = event?.detail?.value ?? event?.target?.value ?? ''
  keyword.value = draftKeyword.value
}

function submitSearch() {
  keyword.value = String(draftKeyword.value || keyword.value || '').trim()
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
  if (category.value === key && !categoryId.value) return
  category.value = key
  categoryId.value = ''
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '分类切换失败'))
}

function setSort(opt) {
  if (!opt?.key) return
  if (opt.key === 'price') {
    if (sortKey.value === 'price') {
      priceDir.value = priceDir.value === 'asc' ? 'desc' : 'asc'
    } else {
      sortKey.value = 'price'
      priceDir.value = 'asc'
    }
  } else {
    if (sortKey.value === opt.key) return
    sortKey.value = opt.key
  }
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '排序失败'))
}

function clearFilters() {
  keyword.value = ''
  draftKeyword.value = ''
  category.value = 'all'
  categoryId.value = ''
  sortKey.value = 'comprehensive'
  priceDir.value = 'asc'
  forceEmpty.value = false
  resetAndReload(fetcher).then((data) => {
    applyMeta(data)
    syncDebug()
  }).catch((err) => toast(err?.message || '清除筛选失败'))
}

function openProduct(item) {
  if (!item?.detail?.available || !item?.detail?.path) {
    toast(item?.detail?.message || '商品详情暂不可用')
    return
  }
  uni.navigateTo({
    url: item.detail.path,
    fail: () => toast('商品详情尚未接通'),
  })
}

function goBack() {
  if (storeId.value) {
    uni.navigateBack({
      fail: () => {
        uni.redirectTo({
          url: `/pages/store/index?id=${encodeURIComponent(storeId.value)}`,
          fail: () => toast('无法返回店铺首页'),
        })
      },
    })
    return
  }
  uni.navigateBack({ fail: () => toast('无法返回') })
}

function goAccount() {
  uni.navigateTo({
    url: '/pages/account/index',
    fail: () => toast('登录页尚未接通'),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }

  storeId.value = String(query?.id || query?.store_id || '').trim()
  forceEmpty.value = query?.demo === 'empty' || query?.empty === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceUnauthorized.value = query?.demo === 'unauthorized' || query?.unauthorized === '1'
  if (query?.category) category.value = String(query.category)
  if (query?.category_id) categoryId.value = String(query.category_id)
  if (query?.sort) sortKey.value = String(query.sort)
  if (query?.price_dir) priceDir.value = String(query.price_dir) === 'desc' ? 'desc' : 'asc'
  if (query?.keyword) {
    keyword.value = String(query.keyword)
    draftKeyword.value = keyword.value
  }
  if (query?.demo === 'filtered') {
    category.value = 'home'
    keyword.value = '家居'
    draftKeyword.value = '家居'
    sortKey.value = 'price'
    priceDir.value = 'asc'
  }

  if (!storeId.value) {
    bootLoading.value = false
    lastPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非真实店铺商品',
      error: {
        title: '缺少店铺参数',
        description: '请从店铺首页进入商品列表。',
        retryable: false,
        code: 'MISSING_STORE',
      },
    }
    return
  }

  reloadAll()
})

onShow(() => {
  // 从详情返回：保留筛选/分页/滚动，不强制重拉首屏
  if (restoredOnce.value) syncDebug()
  restoredOnce.value = true
})
</script>

<style scoped src="./store-products-page.css"></style>
