<template>
  <AppPageLayout
    class="sf-page"
    :show-tab-bar="false"
    :footer-visible="managing && items.length > 0"
    v-model:scroll-top="savedScrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="店铺收藏"
        manual-back
        :back-icon="icon('back')"
        fallback-tab="/pages/mine/index"
        @back="back"
      >
        <template v-if="canManage" #right>
          <HomeButton class="sf-nav-manage" @click="toggleManage">
            {{ managing ? '完成' : '管理' }}
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <template v-if="showFilters" #sticky>
      <view class="sf-sticky">
        <view class="sf-switch">
          <HomeButton class="sf-switch-item" @click="goProductFavorites">
            商品收藏
          </HomeButton>
          <view class="sf-switch-item is-active">店铺收藏</view>
        </view>
      </view>
    </template>

    <view class="sf-body-inner" :class="{ 'has-switch': showFilters }">
      <view v-if="bootLoading && !payload" class="sf-boot">正在加载店铺收藏…</view>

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
          <view v-if="items.length" class="sf-summary">
            <text class="sf-summary-count">{{ summaryLabel || `共 ${items.length} 家店铺` }}</text>
            <text v-if="previewBadge" class="sf-summary-note">{{ previewBadge }}</text>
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
            :key="item.favorite_id"
            class="sf-card"
            @click="onCardClick(item)"
          >
            <HomeButton
              v-if="managing"
              class="sf-select"
              :aria-label="isSelected(item) ? '取消选择' : '选择'"
              @click.stop="toggleSelect(item)"
            >
              <image
                class="sf-select-icon"
                :src="icon(isSelected(item) ? 'selected' : 'unselected')"
                mode="aspectFit"
              />
            </HomeButton>

            <image
              v-if="item.logo_url"
              class="sf-logo"
              :class="{ 'is-unavailable': !item.accessible }"
              :src="resolveMedia(item.logo_url)"
              mode="aspectFill"
            />
            <view
              v-else
              class="sf-logo-fallback"
              :class="{ 'is-unavailable': !item.accessible }"
            >
              <image class="sf-logo-icon" :src="icon('store')" mode="aspectFit" />
            </view>

            <view class="sf-copy">
              <text class="sf-name">{{ item.name || '店铺' }}</text>
              <text class="sf-desc">
                {{
                  item.accessible
                    ? (item.summary || '')
                    : (item.summary || item.accessibility_label || '店铺暂不可访问')
                }}
              </text>
              <text v-if="managing && item.favorited_label" class="sf-meta">
                {{ item.favorited_label }}
              </text>
              <view v-if="!managing" class="sf-actions">
                <HomeButton
                  v-if="item.accessible"
                  class="sf-visit"
                  @click.stop="visitStore(item)"
                >
                  {{ item.visit?.label || '进入店铺' }}
                </HomeButton>
                <text v-else class="sf-visit-disabled">
                  {{ visitDisabledLabel(item) }}
                </text>
              </view>
            </view>
          </view>

          <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
          <HomeButton
            v-else-if="hasMore"
            class="sf-load-more"
            @click="loadMore"
          >
            加载更多
          </HomeButton>
          <AppListState
            v-else-if="items.length"
            kind="end"
            title="没有更多收藏店铺了"
          />

          <text v-if="previewNote" class="sf-note">{{ previewNote }}</text>
        </template>
      </template>
    </view>

    <template #footer>
    <view class="sf-footer">
      <HomeButton class="sf-footer-select" @click="toggleSelectAll">
        <image
          class="sf-select-icon"
          :src="icon(allSelected ? 'selected' : 'unselected')"
          mode="aspectFit"
        />
        <text>全选</text>
      </HomeButton>
      <text class="sf-footer-count">已选 {{ selectedIds.length }} 家</text>
      <HomeButton
        class="sf-footer-remove"
        :class="{ 'is-disabled': !selectedIds.length || removing }"
        :disabled="!selectedIds.length || removing"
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
import { onLoad } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppNavBar from './AppNavBar.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

const forceUnavailable = ref(false)
const forceEmpty = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const removing = ref(false)
const managing = ref(false)
const payload = ref(null)
const items = ref([])
const selectedIds = ref([])
const page = ref(1)
const savedScrollTop = ref(0)

const hasMore = computed(() => Boolean(payload.value?.has_more))
const summaryLabel = computed(() => payload.value?.summary_label || '')
const manageSupported = computed(() => payload.value?.manage_supported !== false)
const batchSupported = computed(() => Boolean(payload.value?.batch_remove_supported))
const canManage = computed(() => manageSupported.value && items.value.length > 0 && !fatalError.value)

const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

const previewBadge = computed(() => {
  if (!payload.value?.preview) return ''
  return '设计示例'
})

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '店铺收藏加载失败',
      description: payload.value?.error?.description || '请检查网络后重试',
      retryable: payload.value?.error?.retryable !== false,
    }
  }
  return null
})

const showFilters = computed(() => !(bootLoading.value && !payload.value) && !fatalError.value)

const emptyState = computed(() => {
  if (fatalError.value) return null
  if (items.value.length) return null
  if (payload.value?.empty) return payload.value.empty
  if (payload.value?.total === 0) {
    return {
      title: '暂无收藏店铺',
      description: '收藏喜欢的店铺，方便下次查看',
      action_label: '去商城',
      action_path: '/pages/mall/index',
    }
  }
  return null
})

const allSelected = computed(() => {
  if (!items.value.length) return false
  return items.value.every((item) => selectedIds.value.includes(item.favorite_id))
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/store-favorites/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function isSelected(item) {
  return selectedIds.value.includes(item?.favorite_id)
}

function visitDisabledLabel(item) {
  return item?.accessibility_label || item?.visit?.label || '暂不可访问'
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__storeFavoritesDebug = {
    count: items.value.length,
    total: payload.value?.total,
    managing: managing.value,
    selected: selectedIds.value.length,
    queryOk: payload.value?.query_ok,
    hasMore: payload.value?.has_more,
  }
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (append) loadingMore.value = true
  else bootLoading.value = true
  try {
    const data = await consumerApi.storeFavorites.list(
      hasRealConsumerApi()
        ? { page: nextPage, page_size: 20 }
        : {
          page: nextPage,
          page_size: 20,
          unavailable: forceUnavailable.value ? 1 : undefined,
          empty: forceEmpty.value ? 1 : undefined,
          reset: nextPage === 1 ? 1 : undefined,
        },
    )
    if (!data || typeof data !== 'object') throw new Error('店铺收藏响应格式无法识别。')
    payload.value = data
    const list = Array.isArray(data.items) ? data.items : []
    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    if (!append) selectedIds.value = []
    else {
      const alive = new Set(items.value.map((item) => item.favorite_id))
      selectedIds.value = selectedIds.value.filter((id) => alive.has(id))
    }
    if (!items.value.length) managing.value = false
    syncDebug()
  } catch (err) {
    if (!append) {
      items.value = []
      selectedIds.value = []
      managing.value = false
      payload.value = {
        query_ok: false,
        error: {
          title: '店铺收藏加载失败',
          description: err?.status === 404
            ? '店铺收藏接口尚未开放。'
            : (err?.message || '请检查网络后重试'),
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
  return fetchPage(1, { append: false })
}

function loadMore() {
  if (!hasMore.value || loadingMore.value || bootLoading.value) return
  fetchPage(page.value + 1, { append: true })
}

function toggleManage() {
  if (!canManage.value && !managing.value) return
  managing.value = !managing.value
  if (!managing.value) selectedIds.value = []
  syncDebug()
}

function toggleSelect(item) {
  if (!managing.value || !item?.favorite_id) return
  const id = item.favorite_id
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((value) => value !== id)
  } else {
    selectedIds.value = selectedIds.value.concat(id)
  }
  syncDebug()
}

function toggleSelectAll() {
  // 全选仅覆盖当前已加载条目，不声称覆盖服务端全部
  if (allSelected.value) {
    selectedIds.value = []
  } else {
    selectedIds.value = items.value.map((item) => item.favorite_id).filter(Boolean)
  }
  syncDebug()
}

function onCardClick(item) {
  if (managing.value) {
    toggleSelect(item)
    return
  }
  visitStore(item)
}

function visitStore(item) {
  if (!item) return
  if (!item.accessible) {
    toast(item.accessibility_label || item.visit?.message || '该店铺当前不可访问')
    return
  }
  if (!item.visit?.available || !item.visit?.path) {
    toast(item.visit?.message || '店铺首页尚未接入（B12）')
    return
  }
  uni.navigateTo({
    url: item.visit.path,
    fail: () => toast(item.visit?.message || '店铺首页尚未接通'),
  })
}

function confirmRemove(count) {
  const content = count > 1
    ? `确认取消选中的 ${count} 家店铺收藏？不会删除店铺。`
    : '确认取消该店铺收藏？不会删除店铺。'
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

async function applyRemove(favoriteIds) {
  if (removing.value || !favoriteIds.length) return
  removing.value = true
  try {
    if (!batchSupported.value && favoriteIds.length > 1) {
      toast('批量取消店铺收藏接口未开放')
      return
    }
    const result = await consumerApi.storeFavorites.remove({ favorite_ids: favoriteIds })
    const failedIds = Array.isArray(result?.failed_ids) ? result.failed_ids.map(String) : []
    const keepManage = managing.value

    toast(result?.message || (failedIds.length ? '部分取消失败' : '已取消收藏'))
    await reload()

    if (failedIds.length) {
      managing.value = true
      selectedIds.value = failedIds.filter((id) => items.value.some((item) => item.favorite_id === id))
    } else if (keepManage && items.value.length) {
      managing.value = true
      selectedIds.value = []
    } else {
      managing.value = false
      selectedIds.value = []
    }
    syncDebug()
  } catch (err) {
    toast(err?.message || '取消收藏失败')
  } finally {
    removing.value = false
  }
}

async function removeSelected() {
  if (!selectedIds.value.length || removing.value) return
  const ok = await confirmRemove(selectedIds.value.length)
  if (!ok) return
  await applyRemove([...selectedIds.value])
}

function goMall() {
  openTabPage('/pages/mall/index')
}

function goProductFavorites() {
  uni.redirectTo({
    url: '/pages/favorites/index',
    fail: () => uni.navigateTo({ url: '/pages/favorites/index' }),
  })
}

function back() {
  if (managing.value) {
    managing.value = false
    selectedIds.value = []
    return
  }
  uni.navigateBack({
    fail: () => openTabPage('/pages/mine/index'),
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
  if (query?.manage === '1') managing.value = true
  reload()
})
</script>

<style scoped src="./store-favorites-page.css"></style>
