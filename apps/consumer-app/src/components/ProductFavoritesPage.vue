<template>
  <AppPageLayout
    class="fav-page"
    :show-tab-bar="false"
    :footer-visible="managing && items.length > 0"
    v-model:scroll-top="savedScrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="商品收藏"
        manual-back
        :back-icon="icon('back')"
        fallback-tab="/pages/mine/index"
        @back="back"
      >
        <template v-if="canManage" #right>
          <HomeButton class="fav-nav-manage" @click="toggleManage">
            {{ managing ? '完成' : '管理' }}
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <template v-if="showFilters" #sticky>
      <view class="fav-sticky">
        <view class="fav-switch">
          <view class="fav-switch-item is-active">商品收藏</view>
          <HomeButton class="fav-switch-item" @click="goStoreFavorites">
            店铺收藏
          </HomeButton>
        </view>
      </view>
    </template>

    <view class="fav-body-inner" :class="{ 'has-switch': showFilters }">
      <view v-if="bootLoading && !items.length && !fatalError" class="fav-boot">正在加载收藏…</view>

      <template v-else>
        <AppListState
          v-if="fatalError"
          kind="error"
          :title="fatalError.title"
          :description="fatalError.description"
          :icon-src="icon('alert')"
          :action-label="fatalError.retryable !== false ? '重新加载' : ''"
          @action="reload"
        />

        <template v-else>
          <view v-if="items.length" class="fav-summary">
            <text class="fav-summary-count">共 {{ totalCount }} 条收藏</text>
            <text class="fav-summary-note">{{ summaryNote }}</text>
          </view>

          <AppListState
            v-if="emptyState"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('heart')"
            :action-label="emptyState.action_label || ''"
            @action="goMall"
          />

          <view
            v-for="item in items"
            :key="item.ref_key"
            class="fav-card"
            @click="onCardClick(item)"
          >
            <HomeButton
              v-if="managing"
              class="fav-select"
              :aria-label="isSelected(item) ? '取消选择' : '选择'"
              @click.stop="toggleSelect(item)"
            >
              <image
                class="fav-select-icon"
                :src="icon(isSelected(item) ? 'selected' : 'unselected')"
                mode="aspectFit"
              />
            </HomeButton>

            <image
              v-if="item.cover_url"
              class="fav-thumb"
              :src="resolveCover(item.cover_url)"
              mode="aspectFill"
            />
            <view v-else class="fav-thumb-fallback is-unavailable">
              <image class="fav-thumb-icon" :src="icon('package')" mode="aspectFit" />
            </view>

            <view class="fav-copy">
              <text class="fav-name">{{ item.name || '收藏商品' }}</text>
              <text v-if="item.summary" class="fav-desc">{{ item.summary }}</text>
              <text v-if="item.display_price" class="fav-price">{{ item.display_price }}</text>
              <text v-else-if="item.created_at" class="fav-desc">收藏于 {{ item.created_at }}</text>
            </view>

            <HomeButton
              v-if="!managing"
              class="fav-heart"
              aria-label="取消收藏"
              @click.stop="removeOne(item)"
            >
              <image class="fav-heart-icon" :src="icon('heart')" mode="aspectFit" />
            </HomeButton>
          </view>

          <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
          <HomeButton
            v-else-if="hasMore"
            class="fav-load-more"
            @click="loadMore"
          >
            加载更多
          </HomeButton>
          <AppListState
            v-else-if="items.length"
            kind="end"
            title="没有更多收藏引用了"
          />

          <text class="fav-note">{{ hasRealConsumerApi() ? '收藏引用与目录展示字段来自正式接口；价格以商品详情实时目录为准。' : '收藏列表可点进演示详情看样式；新增收藏走正式接口，默认关闭时不伪造成功。' }}</text>
        </template>
      </template>
    </view>

    <template #footer>
    <view class="fav-footer">
      <HomeButton class="fav-footer-select" @click="toggleSelectAll">
        <image
          class="fav-select-icon"
          :src="icon(allSelected ? 'selected' : 'unselected')"
          mode="aspectFit"
        />
        <text>全选</text>
      </HomeButton>
      <text class="fav-footer-count">已选 {{ selectedKeys.length }} 件</text>
      <HomeButton
        class="fav-footer-remove"
        :class="{ 'is-disabled': !selectedKeys.length || removing }"
        :disabled="!selectedKeys.length || removing"
        @click="removeSelected"
      >
        {{ removing ? '处理中…' : '取消收藏' }}
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { buildProductFixtureDetail } from '../api/product-fixtures.js'
import { assetUrl } from '../utils/assets.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { catalogDisplayPrice } from '../utils/cart-snapshot-map.js'
import { openTabPage, safeHideTabBar } from '../utils/tab.js'
import { classifyApiError } from '../utils/global-state.js'

const PAGE_SIZE = 20
const bootLoading = ref(false)
const loadingMore = ref(false)
const removing = ref(false)
const managing = ref(false)
const fatalError = ref(null)
const items = ref([])
const selectedKeys = ref([])
const page = ref(1)
const totalCount = ref(0)
const savedScrollTop = ref(0)
let requestSeq = 0

const summaryNote = computed(() => (
  hasRealConsumerApi()
    ? '正式收藏引用；展示字段来自目录接口'
    : '演示预览样式 · 非正式可售目录'
))

const hasMore = computed(() => page.value * PAGE_SIZE < totalCount.value)
const canManage = computed(() => items.value.length > 0 && !fatalError.value)

const showFilters = computed(() => !(bootLoading.value && !items.value.length && !fatalError.value))

const emptyState = computed(() => {
  if (fatalError.value || items.value.length || bootLoading.value) return null
  return {
    title: '暂无收藏商品',
            description: '喜欢的商品可在详情页收藏；写入开关默认关闭时会提示暂未开放',
    action_label: '去商城',
    action_path: '/pages/mall/index',
  }
})

const allSelected = computed(() => {
  if (!items.value.length) return false
  return items.value.every((item) => selectedKeys.value.includes(item.ref_key))
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/favorites/${key}.svg`)
}

function refKey(merchantId, productId) {
  return `${String(merchantId)}:${String(productId)}`
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function normalizeItem(row) {
  const merchantId = row?.merchant_id == null ? '' : String(row.merchant_id)
  const productId = row?.product_id == null ? '' : String(row.product_id)
  const base = {
    merchant_id: merchantId,
    product_id: productId,
    created_at: row?.created_at == null ? '' : String(row.created_at),
    ref_key: refKey(merchantId, productId),
    name: '',
    summary: '',
    display_price: '',
    cover_url: '',
    preview: false,
  }
  if (hasRealConsumerApi()) return base
  const demo = productId ? buildProductFixtureDetail(productId) : null
  return {
    ...base,
    name: demo?.name || '',
    summary: demo?.summary || '',
    display_price: demo?.display_price || '',
    cover_url: demo?.cover_url || '',
    preview: true,
  }
}

async function enrichCatalogFields(list) {
  if (!hasRealConsumerApi() || !list.length) return list
  const enriched = await Promise.all(list.map(async (item) => {
    if (!item.product_id) return item
    try {
      const result = await consumerApi.products.detail(item.product_id)
      const record = result?.record && typeof result.record === 'object' ? result.record : result
      if (!record || typeof record !== 'object') return item
      const cover = record.cover_url
        || (Array.isArray(record.gallery_images) ? record.gallery_images[0] : '')
      return {
        ...item,
        name: typeof record.name === 'string' ? record.name : item.name,
        summary: typeof record.summary === 'string'
          ? record.summary
          : (typeof record.subtitle === 'string' ? record.subtitle : item.summary),
        display_price: catalogDisplayPrice(record) === '¥ —' ? item.display_price : catalogDisplayPrice(record),
        cover_url: typeof cover === 'string' ? cover : item.cover_url,
        preview: record.preview === true,
      }
    } catch {
      return item
    }
  }))
  return enriched
}

function isSelected(item) {
  return selectedKeys.value.includes(item?.ref_key)
}

function mapApiError(err) {
  // 列表 404/未部署优先于「单条记录不存在」文案
  if (err?.status === 404 || err?.code === 'HTTP_404' || err?.code === 'NOT_FOUND') {
    return {
      title: '收藏接口尚未开放',
      description: err?.message || '生产环境可能尚未发布该接口；隔离联调需配置 CONSUMER_API_ORIGIN',
      retryable: true,
    }
  }
  if (err?.status === 422) {
    return { title: '请求参数不正确', description: err?.message || '请调整后重试', retryable: true }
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
    title: '收藏加载失败',
    description: err?.message || '请检查网络后重试',
    retryable: true,
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__productFavoritesDebug = {
    count: items.value.length,
    total: totalCount.value,
    managing: managing.value,
    selected: selectedKeys.value.length,
    page: page.value,
    hasMore: hasMore.value,
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else bootLoading.value = true
  if (!append) fatalError.value = null

  try {
    const data = await consumerApi.favorites.list({
      page: nextPage,
      page_size: PAGE_SIZE,
      sort: 'newest',
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) throw new Error('收藏响应格式无法识别。')

    let list = data.items.map(normalizeItem).filter((item) => item.merchant_id && item.product_id)
    list = await enrichCatalogFields(list)
    if (seq !== requestSeq) return
    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    totalCount.value = Number.isFinite(Number(data.total)) ? Number(data.total) : items.value.length

    if (!append) selectedKeys.value = []
    else {
      const alive = new Set(items.value.map((item) => item.ref_key))
      selectedKeys.value = selectedKeys.value.filter((key) => alive.has(key))
    }
    if (!items.value.length) managing.value = false
    syncDebug()
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      items.value = []
      selectedKeys.value = []
      managing.value = false
      totalCount.value = 0
      fatalError.value = mapApiError(err)
    } else {
      toast(mapApiError(err).description)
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
  return fetchPage(1, { append: false })
}

function loadMore() {
  if (!hasMore.value || loadingMore.value || bootLoading.value) return
  fetchPage(page.value + 1, { append: true })
}

function toggleManage() {
  if (!canManage.value && !managing.value) return
  managing.value = !managing.value
  if (!managing.value) selectedKeys.value = []
  syncDebug()
}

function toggleSelect(item) {
  if (!managing.value || !item?.ref_key) return
  const key = item.ref_key
  if (selectedKeys.value.includes(key)) {
    selectedKeys.value = selectedKeys.value.filter((value) => value !== key)
  } else {
    selectedKeys.value = selectedKeys.value.concat(key)
  }
  syncDebug()
}

function toggleSelectAll() {
  if (allSelected.value) {
    selectedKeys.value = []
  } else {
    selectedKeys.value = items.value.map((item) => item.ref_key).filter(Boolean)
  }
  syncDebug()
}

function onCardClick(item) {
  if (managing.value) {
    toggleSelect(item)
    return
  }
  const id = item?.product_id ? String(item.product_id) : ''
  if (!id) {
    toast('缺少商品编号')
    return
  }
  uni.navigateTo({
    url: `/pages/detail/index?id=${encodeURIComponent(id)}`,
    fail: () => toast('暂时无法打开商品详情'),
  })
}

function confirmRemove(count) {
  const content = count > 1
    ? `确认取消选中的 ${count} 条收藏引用？不会删除商品。`
    : '确认取消该收藏引用？不会删除商品。'
  return new Promise((resolve) => {
    uni.showModal({
      title: '取消收藏',
      content,
      confirmText: '取消收藏',
      cancelText: '再想想',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
}

async function applyRemove(targets) {
  if (removing.value || !targets.length) return
  removing.value = true
  const failed = []
  try {
    // 契约仅提供单条幂等 DELETE；批量管理按逐条真实请求，不伪造成功
    for (const item of targets) {
      try {
        const result = await consumerApi.favorites.remove(item.merchant_id, item.product_id)
        if (result?.removed !== true) failed.push(item)
      } catch {
        failed.push(item)
      }
    }

    const keepManage = managing.value
    toast(failed.length
      ? `已处理，${failed.length} 条未成功`
      : '已取消收藏')
    await reload()

    if (failed.length) {
      managing.value = true
      const failedKeys = new Set(failed.map((item) => item.ref_key))
      selectedKeys.value = items.value
        .filter((item) => failedKeys.has(item.ref_key))
        .map((item) => item.ref_key)
    } else if (keepManage && items.value.length) {
      managing.value = true
      selectedKeys.value = []
    } else {
      managing.value = false
      selectedKeys.value = []
    }
    syncDebug()
  } finally {
    removing.value = false
  }
}

async function removeOne(item) {
  if (!item?.merchant_id || !item?.product_id || removing.value) return
  const ok = await confirmRemove(1)
  if (!ok) return
  await applyRemove([item])
}

async function removeSelected() {
  if (!selectedKeys.value.length || removing.value) return
  const targets = items.value.filter((item) => selectedKeys.value.includes(item.ref_key))
  if (!targets.length) return
  const ok = await confirmRemove(targets.length)
  if (!ok) return
  await applyRemove(targets)
}

function goMall() {
  openTabPage('/pages/mall/index')
}

function goStoreFavorites() {
  uni.redirectTo({
    url: '/pages/store-favorites/index',
    fail: () => uni.navigateTo({ url: '/pages/store-favorites/index' }),
  })
}

function back() {
  if (managing.value) {
    managing.value = false
    selectedKeys.value = []
    return
  }
  uni.navigateBack({
    fail: () => openTabPage('/pages/mine/index'),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad(() => {
  safeHideTabBar()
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

<style scoped src="./favorites-page.css"></style>
