<template>
  <AppPageLayout
    class="sh-page"
    :show-tab-bar="false"
    v-model:scroll-top="scrollTop"
    @scroll="onScroll"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="店铺首页"
        :back-icon="icon('back')"
        fallback-tab="/pages/mall/index"
      />
    </template>

    <template v-if="filtersPinned && store && !fatalError" #sticky>
      <view class="sh-sticky-chrome">
        <view class="sh-search">
          <image class="sh-search-icon" :src="icon('search')" mode="aspectFit" aria-hidden="true" />
          <input
            class="sh-search-input"
            :value="keyword"
            type="text"
            confirm-type="search"
            maxlength="40"
            placeholder="搜索本店商品"
            aria-label="搜索本店商品"
            @input="onKeywordInput"
            @confirm="submitSearch"
          />
        </view>
        <view class="sh-tabs" role="tablist" aria-label="店铺分区">
          <HomeButton
            class="sh-tab is-active"
            role="tab"
            :aria-selected="true"
            @click="noop"
          >
            全部商品
          </HomeButton>
          <HomeButton
            class="sh-tab"
            role="tab"
            :aria-selected="false"
            @click="openCategories"
          >
            店铺分类
          </HomeButton>
          <HomeButton
            class="sh-tab"
            role="tab"
            :aria-selected="false"
            @click="openInfo"
          >
            店铺信息
          </HomeButton>
        </view>
      </view>
    </template>

    <view class="sh-body">
      <view v-if="bootLoading && !store && !fatalError" class="sh-boot">正在加载店铺…</view>

      <AppListState
        v-else-if="fatalError"
        class="sh-fatal"
        :kind="fatalError.login ? 'unauthorized' : 'error'"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon(fatalError.icon || 'alert')"
        :action-label="fatalError.login ? '立即登录' : (fatalError.retryable !== false ? '重新加载' : '')"
        @action="fatalError.login ? goAccount() : reloadAll()"
      />

      <template v-else-if="store">
        <view id="sh-store-card" class="sh-card">
          <view class="sh-card-top">
            <view class="sh-logo" aria-hidden="true">
              <image
                v-if="store.logo_url"
                class="sh-logo-img"
                :src="resolveMedia(store.logo_url)"
                mode="aspectFill"
              />
              <image
                v-else
                class="sh-logo-icon"
                :src="icon(store.logo_fallback || 'store')"
                mode="aspectFit"
              />
            </view>
            <view class="sh-card-copy">
              <text class="sh-name">{{ store.name || '店铺' }}</text>
              <text class="sh-summary">{{ store.summary || '' }}</text>
            </view>
            <HomeButton
              v-if="store.favorite_supported"
              class="sh-fav"
              :class="{ 'is-on': store.favorited }"
              :aria-label="store.favorited ? '取消收藏店铺' : '收藏店铺'"
              :disabled="favoriteBusy"
              @click="toggleFavorite"
            >
              <image class="sh-fav-icon" :src="icon('heart')" mode="aspectFit" />
              <text class="sh-fav-text">{{ store.favorited ? '已收藏' : '收藏' }}</text>
            </HomeButton>
          </view>

          <view class="sh-card-actions">
            <HomeButton class="sh-link" aria-label="联系店铺" @click="contactStore">
              <image class="sh-link-icon" :src="icon('chat')" mode="aspectFit" />
              <text>联系店铺</text>
            </HomeButton>
            <HomeButton class="sh-link is-muted" aria-label="店铺详情" @click="openStoreDetail">
              <text>店铺详情</text>
              <image class="sh-chevron" :src="icon('chevron')" mode="aspectFit" />
            </HomeButton>
          </view>
        </view>

        <view
          id="sh-filters"
          class="sh-filters"
        >
          <view class="sh-search">
            <image class="sh-search-icon" :src="icon('search')" mode="aspectFit" aria-hidden="true" />
            <input
              class="sh-search-input"
              :value="keyword"
              type="text"
              confirm-type="search"
              maxlength="40"
              placeholder="搜索本店商品"
              aria-label="搜索本店商品"
              @input="onKeywordInput"
              @confirm="submitSearch"
            />
          </view>
          <view class="sh-tabs" role="tablist" aria-label="店铺分区">
            <HomeButton
              class="sh-tab is-active"
              role="tab"
              :aria-selected="true"
              @click="noop"
            >
              全部商品
            </HomeButton>
            <HomeButton
              class="sh-tab"
              role="tab"
              :aria-selected="false"
              @click="openCategories"
            >
              店铺分类
            </HomeButton>
            <HomeButton
              class="sh-tab"
              role="tab"
              :aria-selected="false"
              @click="openInfo"
            >
              店铺信息
            </HomeButton>
          </view>
        </view>

        <view class="sh-section">
          <text class="sh-section-title">店铺商品</text>
          <HomeButton class="sh-sort" aria-label="排序" @click="cycleSort">
            <text>{{ sortLabel }}</text>
            <image class="sh-sort-icon" :src="icon('chevron')" mode="aspectFit" />
          </HomeButton>
        </view>

        <AppListState
          v-if="listLoading && !items.length"
          kind="loading"
          title="正在加载商品…"
        />

        <AppListState
          v-else-if="listError && !items.length"
          kind="error"
          :title="listError.title"
          :description="listError.description"
          :icon-src="icon('alert')"
          action-label="重新加载"
          @action="reloadProducts"
        />

        <AppListState
          v-else-if="emptyState"
          kind="empty"
          :title="emptyState.title"
          :description="emptyState.description"
          :icon-src="icon('package')"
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
            class="sh-more-retry"
            @click="loadMore"
          >
            加载失败 · 重试
          </HomeButton>
        </template>

        <text v-if="previewNote" class="sh-note">{{ previewNote }}</text>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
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
const store = ref(null)
const bootLoading = ref(true)
const fatalPayload = ref(null)
const keyword = ref('')
const draftKeyword = ref('')
const sortKey = ref('comprehensive')
const favoriteBusy = ref(false)
const filtersPinned = ref(false)
const pinThreshold = ref(180)
const loadMoreFailed = ref(false)
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forceUnauthorized = ref(false)
const metaLabels = ref({
  more_label: '上拉加载更多',
  loading_more_label: '正在加载下一页…',
  end_label: '— 已显示全部商品 —',
})

const {
  items,
  hasMore,
  loading: listLoading,
  loadingMore,
  error: listErr,
  scrollTop,
  reload,
  loadMore: pagedLoadMore,
  resetAndReload,
} = usePagedList({
  pageSize: 4,
  keyOf: (item) => item?.product_id,
})

const previewNote = computed(() => (
  fatalPayload.value?.note
  || (store.value?.preview ? '静态设计示例 · 非真实店铺' : '')
))

const fatalError = computed(() => {
  const err = fatalPayload.value?.error
  if (!err) return null
  const code = err.code || ''
  return {
    title: err.title || '店铺加载失败',
    description: err.description || '',
    retryable: err.retryable !== false,
    login: code === 'UNAUTHENTICATED',
    icon: code === 'UNAUTHENTICATED' ? 'store' : 'alert',
  }
})

const listError = computed(() => {
  if (!listErr.value || items.value.length) return null
  return {
    title: '商品加载失败',
    description: listErr.value?.message || '请检查网络后重新加载',
  }
})

const emptyState = computed(() => {
  if (listLoading.value || listError.value || items.value.length) return null
  return {
    title: '暂无商品',
    description: keyword.value ? '未找到相关商品，请调整搜索条件' : '店铺暂未展示可售商品',
  }
})

const sortLabel = computed(() => {
  const options = store.value?.sort_options || []
  const hit = options.find((row) => row.key === sortKey.value)
  return hit?.label || '综合排序'
})

const moreLabel = computed(() => metaLabels.value.more_label || '上拉加载更多')
const loadingMoreLabel = computed(() => metaLabels.value.loading_more_label || '正在加载下一页…')
const endLabel = computed(() => metaLabels.value.end_label || '— 已显示全部商品 —')

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/store-home/${key}.svg`)
}

function resolveMedia(url) {
  const value = String(url || '').trim()
  if (!value) return ''
  if (/^https?:\/\//i.test(value) || value.startsWith('/') || value.startsWith('data:')) return value
  return assetUrl(value)
}

function noop() {}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__storeHomeDebug = {
    storeId: storeId.value,
    name: store.value?.name,
    favorited: store.value?.favorited,
    count: items.value.length,
    hasMore: hasMore.value,
    keyword: keyword.value,
    sort: sortKey.value,
    filtersPinned: filtersPinned.value,
    scrollTop: scrollTop.value,
    queryOk: !fatalError.value,
  }
  window.__storeHomeActions = {
    loadMore: () => loadMore(),
    pinFilters: (pinned = true) => { filtersPinned.value = Boolean(pinned) },
  }
}

function measurePinThreshold() {
  nextTick(() => {
    try {
      uni.createSelectorQuery()
        .select('#sh-store-card')
        .boundingClientRect((rect) => {
          if (rect && rect.height) {
            pinThreshold.value = Math.max(80, Math.round(rect.height + 8))
          }
        })
        .exec()
    } catch {
      pinThreshold.value = 180
    }
  })
}

function onScroll(event) {
  const top = Number(
    event?.detail?.scrollTop
    ?? event?.target?.scrollTop
    ?? event?.currentTarget?.scrollTop
    ?? scrollTop.value,
  )
  if (Number.isFinite(top)) {
    filtersPinned.value = top >= pinThreshold.value
  }
  syncDebug()
}

function fetcher({ page, pageSize }) {
  return consumerApi.stores.home(storeId.value, {
    page,
    page_size: pageSize,
    keyword: keyword.value || undefined,
    sort: sortKey.value,
    empty: forceEmpty.value ? 1 : undefined,
    query_failed: forceQueryFailed.value ? 1 : undefined,
    unavailable: forceUnavailable.value ? 1 : undefined,
    unauthorized: forceUnauthorized.value ? 1 : undefined,
  })
}

async function loadStoreShell() {
  bootLoading.value = true
  fatalPayload.value = null
  store.value = null
  try {
    const data = await fetcher({ page: 1, pageSize: 4 })
    if (!data || typeof data !== 'object') throw new Error('店铺响应格式无法识别。')
    if (data.query_ok === false || data.error) {
      fatalPayload.value = data
      store.value = data.store || null
      return null
    }
    store.value = data.store || null
    metaLabels.value = {
      more_label: data.more_label || '上拉加载更多',
      loading_more_label: data.loading_more_label || '正在加载下一页…',
      end_label: data.end_label || '— 已显示全部商品 —',
    }
    if (data.filter?.sort) sortKey.value = data.filter.sort
    measurePinThreshold()
    return data
  } catch (err) {
    const status = Number(err?.status) || 0
    const code = err?.code || ''
    const unauth = status === 401 || code === 'UNAUTHENTICATED'
    fatalPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非真实店铺',
      error: {
        title: unauth ? '请先登录' : (status === 404 ? '店铺服务尚未接入' : '店铺加载失败'),
        description: unauth
          ? '登录后可查看店铺首页。'
          : (err?.message || '请检查网络后重新加载'),
        retryable: !unauth,
        code: unauth ? 'UNAUTHENTICATED' : (status === 404 ? 'UNAVAILABLE' : 'QUERY_FAILED'),
      },
    }
    return null
  } finally {
    bootLoading.value = false
    syncDebug()
  }
}

async function reloadProducts() {
  loadMoreFailed.value = false
  try {
    const data = await reload(fetcher)
    if (data?.store) store.value = data.store
    if (data?.empty && !items.value.length) {
      /* empty handled by computed */
    }
    syncDebug()
  } catch (err) {
    if (!items.value.length) {
      /* listError via usePagedList */
    } else {
      toast(err?.message || '商品加载失败')
    }
    syncDebug()
  }
}

async function reloadAll() {
  filtersPinned.value = false
  const shell = await loadStoreShell()
  if (!shell || fatalError.value) return
  await reloadProducts()
}

async function loadMore() {
  if (!hasMore.value || loadingMore.value || listLoading.value) return
  loadMoreFailed.value = false
  try {
    await pagedLoadMore(fetcher)
    syncDebug()
  } catch (err) {
    loadMoreFailed.value = true
    toast(err?.message || '加载更多失败')
    syncDebug()
  }
}

function onKeywordInput(event) {
  draftKeyword.value = event?.detail?.value ?? event?.target?.value ?? ''
  keyword.value = draftKeyword.value
}

function submitSearch() {
  keyword.value = String(draftKeyword.value || keyword.value || '').trim()
  filtersPinned.value = false
  resetAndReload(fetcher).then((data) => {
    if (data?.store) store.value = data.store
    measurePinThreshold()
    syncDebug()
  }).catch((err) => toast(err?.message || '搜索失败'))
}

function cycleSort() {
  const options = store.value?.sort_options || []
  if (!options.length) return
  const idx = options.findIndex((row) => row.key === sortKey.value)
  const next = options[(idx + 1) % options.length]
  sortKey.value = next.key
  filtersPinned.value = false
  resetAndReload(fetcher).then((data) => {
    if (data?.store) store.value = data.store
    measurePinThreshold()
    syncDebug()
  }).catch((err) => toast(err?.message || '排序失败'))
}

async function toggleFavorite() {
  if (!store.value?.favorite_supported || favoriteBusy.value) return
  const prev = Boolean(store.value.favorited)
  const next = !prev
  // 乐观更新；失败立即恢复
  store.value = {
    ...store.value,
    favorited: next,
    favorited_label: next ? '已收藏' : '收藏',
  }
  favoriteBusy.value = true
  syncDebug()
  try {
    const data = await consumerApi.storeFavorites.toggle({
      store_id: store.value.store_id,
      favorited: next,
      name: store.value.name,
      summary: store.value.summary,
      logo_url: store.value.logo_url,
    })
    if (!data?.confirmed) {
      throw Object.assign(new Error(data?.message || '收藏未确认成功'), { code: 'FAVORITE_UNCONFIRMED' })
    }
    store.value = {
      ...store.value,
      favorited: data.favorited === true,
      favorited_label: data.favorited ? '已收藏' : '收藏',
      favorite_id: data.favorite_id || null,
    }
    toast(data.message || (data.favorited ? '已收藏' : '已取消收藏'))
  } catch (err) {
    store.value = {
      ...store.value,
      favorited: prev,
      favorited_label: prev ? '已收藏' : '收藏',
    }
    toast(err?.message || '收藏操作失败')
  } finally {
    favoriteBusy.value = false
    syncDebug()
  }
}

function contactStore() {
  const contact = store.value?.contact
  if (!contact?.available || !contact?.path) {
    toast(contact?.message || '联系店铺暂不可用')
    return
  }
  uni.navigateTo({
    url: contact.path,
    fail: () => toast(contact.message || '私信入口尚未接通'),
  })
}

function openStoreDetail() {
  const detail = store.value?.detail
  if (!detail?.available || !detail?.path) {
    toast(detail?.message || '店铺详情尚未接入（B12）')
    return
  }
  uni.navigateTo({
    url: detail.path,
    fail: () => toast(detail.message || '店铺详情尚未接通'),
  })
}

function openCategories() {
  const tab = store.value?.categories_tab
  if (!tab?.available || !tab?.path) {
    toast(tab?.message || '店铺分类尚未接入（B12）')
    return
  }
  uni.navigateTo({
    url: tab.path,
    fail: () => toast(tab.message || '店铺分类尚未接通'),
  })
}

function openInfo() {
  const tab = store.value?.info_tab
  if (!tab?.available || !tab?.path) {
    toast(tab?.message || '店铺信息尚未接入（B12）')
    return
  }
  uni.navigateTo({
    url: tab.path,
    fail: () => toast(tab.message || '店铺信息尚未接通'),
  })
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
  if (query?.sort) sortKey.value = String(query.sort)
  if (query?.keyword) {
    keyword.value = String(query.keyword)
    draftKeyword.value = keyword.value
  }

  if (!storeId.value) {
    bootLoading.value = false
    fatalPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非真实店铺',
      error: {
        title: '缺少店铺参数',
        description: '请从店铺收藏或其他授权入口进入。',
        retryable: false,
        code: 'MISSING_STORE',
      },
    }
    return
  }

  reloadAll()
})

onShow(() => {
  // 从商品详情返回：保留筛选/分页/滚动；仅刷新收藏状态投影
  if (store.value?.store_id) {
    consumerApi.stores.home(storeId.value, {
      page: 1,
      page_size: 1,
      keyword: keyword.value || undefined,
      sort: sortKey.value,
    }).then((data) => {
      if (data?.store) {
        store.value = {
          ...store.value,
          favorited: data.store.favorited,
          favorited_label: data.store.favorited_label,
          favorite_id: data.store.favorite_id,
        }
      }
      syncDebug()
    }).catch(() => { /* 返回时静默，不打断列表 */ })
  }
  syncDebug()
})
</script>

<style scoped src="./store-home-page.css"></style>
