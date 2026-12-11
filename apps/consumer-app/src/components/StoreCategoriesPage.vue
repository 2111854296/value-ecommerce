<template>
  <AppPageLayout class="sc-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="店铺分类"
        :back-icon="icon('back')"
        fallback-tab="/pages/store/index"
        :manual-back="Boolean(storeId)"
        @back="goBack"
      />
    </template>

    <template v-if="storeId && parents.length && !fatalError" #sticky>
      <view class="sc-all-wrap">
        <HomeButton class="sc-all" aria-label="全部商品" @click="openAllProducts">
          <image class="sc-all-icon" :src="icon('grid')" mode="aspectFit" aria-hidden="true" />
          <text class="sc-all-label">全部商品</text>
          <image class="sc-all-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
        </HomeButton>
      </view>
    </template>

    <view class="sc-stage">
      <view v-if="bootLoading && !parents.length && !fatalError && !emptyState" class="sc-boot">
        正在加载店铺分类…
      </view>

      <AppListState
        v-else-if="fatalError"
        class="sc-state"
        :kind="fatalError.login ? 'unauthorized' : 'error'"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon(fatalError.icon || 'alert')"
        :action-label="fatalError.login ? '立即登录' : (fatalError.retryable !== false ? '重新加载' : '')"
        @action="fatalError.login ? goAccount() : reloadAll()"
      />

      <AppListState
        v-else-if="emptyState"
        class="sc-state"
        kind="empty"
        :title="emptyState.title"
        :description="emptyState.description"
        :icon-src="icon('grid')"
        :action-label="emptyState.action_label || '查看全部商品'"
        @action="openAllProducts"
      />

      <view v-else-if="parents.length" class="sc-columns">
        <scroll-view
          scroll-y
          class="sc-left"
          :scroll-top="leftScrollTop"
          :show-scrollbar="false"
          @scroll="onLeftScroll"
        >
          <HomeButton
            v-for="item in parents"
            :key="item.id"
            class="sc-left-item"
            :class="{ 'is-active': item.id === activeId }"
            :aria-pressed="item.id === activeId"
            @click="selectParent(item)"
          >
            <text class="sc-left-label">{{ item.name }}</text>
          </HomeButton>
        </scroll-view>

        <scroll-view
          scroll-y
          class="sc-right"
          :scroll-top="rightScrollTop"
          :show-scrollbar="false"
          @scroll="onRightScroll"
        >
          <view class="sc-right-inner">
            <text class="sc-right-title">{{ activeParent?.name || '' }}</text>
            <HomeButton
              class="sc-right-all"
              aria-label="查看该分类全部商品"
              @click="openParentProducts"
            >
              <text>查看该分类全部商品</text>
              <image class="sc-right-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
            </HomeButton>

            <view v-if="children.length" class="sc-grid">
              <HomeButton
                v-for="child in children"
                :key="child.id"
                class="sc-tile"
                :aria-label="child.name"
                @click="openChild(child)"
              >
                <view class="sc-tile-icon">
                  <image
                    v-if="child.cover_url"
                    class="sc-tile-img"
                    :src="resolveMedia(child.cover_url)"
                    mode="aspectFit"
                  />
                  <image
                    v-else
                    class="sc-tile-fallback"
                    :src="icon('package')"
                    mode="aspectFit"
                    aria-hidden="true"
                  />
                </view>
                <text class="sc-tile-name">{{ child.name }}</text>
              </HomeButton>
            </view>

            <AppListState
              v-else
              kind="empty"
              title="当前分类暂无子类目"
              description=""
            />

            <text v-if="children.length" class="sc-end">{{ endLabel }}</text>
            <text v-if="previewNote" class="sc-note">{{ previewNote }}</text>
          </view>
        </scroll-view>
      </view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import { onHide, onLoad, onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

/** 按店铺隔离：一级选中、左右滚动位置 */
const sessionCache = new Map()

const storeId = ref('')
const bootLoading = ref(true)
const parents = ref([])
const activeId = ref('')
const leftScrollTop = ref(0)
const rightScrollTop = ref(0)
const leftScrollSaved = ref(0)
const rightScrollSaved = ref(0)
const previewNote = ref('')
const endLabel = ref('已显示当前分类')
const allProducts = ref({ available: true, path: '', label: '全部商品', message: '' })
const emptyState = ref(null)
const lastPayload = ref(null)
const restoredOnce = ref(false)
const forceEmpty = ref(false)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forceUnauthorized = ref(false)

const activeParent = computed(() => parents.value.find((item) => item.id === activeId.value) || null)
const children = computed(() => {
  const list = activeParent.value?.children
  return Array.isArray(list) ? list : []
})

const fatalError = computed(() => {
  const err = lastPayload.value?.error
  if (!err || lastPayload.value?.query_ok === true) return null
  const code = err.code || ''
  return {
    title: err.title || '分类加载失败',
    description: err.description || '请检查网络后重新加载',
    retryable: err.retryable !== false,
    login: code === 'UNAUTHENTICATED',
    icon: code === 'UNAUTHENTICATED' ? 'alert' : 'alert',
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/store-categories/${key}.svg`)
}

function resolveMedia(url) {
  const value = String(url || '').trim()
  if (!value) return ''
  if (/^https?:\/\//i.test(value) || value.startsWith('data:')) return value
  return assetUrl(value.replace(/^\/+/, ''))
}

function cacheKey() {
  return storeId.value || '_'
}

function saveSession() {
  if (!storeId.value) return
  sessionCache.set(cacheKey(), {
    activeId: activeId.value,
    leftScroll: leftScrollSaved.value,
    rightScroll: rightScrollSaved.value,
  })
}

function readSession() {
  return sessionCache.get(cacheKey()) || null
}

function onLeftScroll(event) {
  leftScrollSaved.value = Number(event?.detail?.scrollTop) || 0
}

function onRightScroll(event) {
  rightScrollSaved.value = Number(event?.detail?.scrollTop) || 0
}

async function applyScrollTops(left, right) {
  leftScrollTop.value = (Number(left) || 0) + 0.5
  rightScrollTop.value = (Number(right) || 0) + 0.5
  await nextTick()
  leftScrollTop.value = Number(left) || 0
  rightScrollTop.value = Number(right) || 0
  leftScrollSaved.value = Number(left) || 0
  rightScrollSaved.value = Number(right) || 0
}

async function resetRightScroll() {
  rightScrollTop.value = 1
  await nextTick()
  rightScrollTop.value = 0
  rightScrollSaved.value = 0
}

function normalizeParent(item) {
  if (!item || typeof item !== 'object') return null
  const id = item.id == null ? '' : String(item.id).trim()
  const name = typeof item.name === 'string' ? item.name.trim() : ''
  if (!id || !name) return null
  const kids = Array.isArray(item.children)
    ? item.children
      .map((child) => {
        if (!child || typeof child !== 'object') return null
        const childId = child.id == null ? '' : String(child.id).trim()
        const childName = typeof child.name === 'string' ? child.name.trim() : ''
        if (!childId || !childName) return null
        return {
          id: childId,
          name: childName,
          cover_url: typeof child.cover_url === 'string' ? child.cover_url : '',
          preview: Boolean(child.preview),
        }
      })
      .filter(Boolean)
    : []
  return {
    id,
    name,
    children: kids,
    preview: Boolean(item.preview),
  }
}

function applyPayload(data) {
  lastPayload.value = data
  previewNote.value = data?.preview ? (data.note || '') : ''
  endLabel.value = data?.end_label || '已显示当前分类'
  if (data?.all_products && typeof data.all_products === 'object') {
    allProducts.value = {
      available: data.all_products.available !== false,
      path: data.all_products.path || '',
      label: data.all_products.label || '全部商品',
      message: data.all_products.message || '',
    }
  }
  if (data?.query_ok === false) {
    parents.value = []
    activeId.value = ''
    emptyState.value = null
    return
  }
  const items = Array.isArray(data?.items) ? data.items.map(normalizeParent).filter(Boolean) : []
  parents.value = items
  if (!items.length) {
    emptyState.value = data?.empty || {
      title: '暂无店铺分类',
      description: '可前往店铺查看全部商品',
      action_label: '查看全部商品',
    }
    activeId.value = ''
    return
  }
  emptyState.value = null
  const cached = readSession()
  const preferred = cached?.activeId
    ? items.find((item) => item.id === cached.activeId)
    : null
  activeId.value = preferred?.id || items[0].id
}

async function reloadAll() {
  bootLoading.value = true
  emptyState.value = null
  try {
    const data = await consumerApi.stores.categories(storeId.value, {
      empty: forceEmpty.value ? 1 : undefined,
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      unauthorized: forceUnauthorized.value ? 1 : undefined,
    })
    // 完整树：接口未声明 has_more 或 has_more=false 时不伪造分页加载
    applyPayload(data)
    const cached = readSession()
    if (parents.value.length) {
      await applyScrollTops(cached?.leftScroll || 0, cached?.rightScroll || 0)
    }
  } catch (err) {
    const status = Number(err?.status) || 0
    const code = err?.code || ''
    const unauth = status === 401 || code === 'UNAUTHENTICATED'
    lastPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非真实店铺分类',
      error: {
        title: unauth ? '请先登录' : '分类加载失败',
        description: unauth
          ? '登录后可查看店铺分类。'
          : (err?.message || '请检查网络后重新加载'),
        retryable: !unauth,
        code: unauth ? 'UNAUTHENTICATED' : 'QUERY_FAILED',
      },
    }
    parents.value = []
    emptyState.value = null
  } finally {
    bootLoading.value = false
    syncDebug()
  }
}

async function selectParent(item) {
  if (!item?.id || item.id === activeId.value) return
  activeId.value = item.id
  await resetRightScroll()
  saveSession()
  syncDebug()
}

function productsUrl(categoryId = '') {
  const id = storeId.value
  if (!id) return ''
  const base = `/pages/store-products/index?id=${encodeURIComponent(id)}`
  return categoryId ? `${base}&category_id=${encodeURIComponent(categoryId)}` : base
}

function openAllProducts() {
  const path = allProducts.value?.path || productsUrl()
  if (!path || allProducts.value?.available === false) {
    toast(allProducts.value?.message || '全部商品入口暂不可用')
    return
  }
  saveSession()
  uni.navigateTo({
    url: path,
    fail: () => toast('店铺商品列表尚未接通'),
  })
}

function openParentProducts() {
  const id = activeParent.value?.id
  if (!id) {
    toast('缺少分类编号')
    return
  }
  saveSession()
  uni.navigateTo({
    url: productsUrl(id),
    fail: () => toast('店铺商品列表尚未接通'),
  })
}

function openChild(child) {
  const id = child?.id == null ? '' : String(child.id).trim()
  if (!id) {
    toast('缺少分类编号')
    return
  }
  saveSession()
  uni.navigateTo({
    url: productsUrl(id),
    fail: () => toast('店铺商品列表尚未接通'),
  })
}

function goBack() {
  saveSession()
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

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__storeCategoriesDebug = {
    storeId: storeId.value,
    activeId: activeId.value,
    parentCount: parents.value.length,
    childCount: children.value.length,
    leftScroll: leftScrollSaved.value,
    rightScroll: rightScrollSaved.value,
    hasMore: lastPayload.value?.has_more === true,
  }
  window.__storeCategoriesActions = {
    select: (id) => {
      const item = parents.value.find((row) => row.id === id)
      if (item) selectParent(item)
    },
    reload: () => reloadAll(),
  }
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

  if (!storeId.value) {
    bootLoading.value = false
    lastPayload.value = {
      query_ok: false,
      preview: true,
      error: {
        title: '缺少店铺参数',
        description: '请从店铺首页进入分类。',
        retryable: false,
        code: 'MISSING_STORE',
      },
    }
    return
  }

  reloadAll()
})

onShow(async () => {
  if (!restoredOnce.value) {
    restoredOnce.value = true
    syncDebug()
    return
  }
  // 从商品列表返回：恢复选中与左右滚动，不强制重拉
  if (parents.value.length) {
    const cached = readSession()
    if (cached?.activeId && parents.value.some((item) => item.id === cached.activeId)) {
      activeId.value = cached.activeId
    }
    await applyScrollTops(cached?.leftScroll || 0, cached?.rightScroll || 0)
  }
  syncDebug()
})

onHide(saveSession)
</script>

<style scoped src="./store-categories-page.css"></style>
