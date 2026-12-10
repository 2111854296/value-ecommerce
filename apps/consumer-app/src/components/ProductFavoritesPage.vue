<template>
  <view class="fav-page">
    <view class="fav-chrome">
      <view class="fav-nav">
        <HomeButton class="fav-nav-btn" aria-label="返回" @click="back">
          <image class="fav-nav-icon" :src="icon('back')" mode="aspectFit" />
        </HomeButton>
        <text class="fav-nav-title">商品收藏</text>
        <HomeButton
          v-if="canManage"
          class="fav-nav-manage"
          @click="toggleManage"
        >
          {{ managing ? '完成' : '管理' }}
        </HomeButton>
        <view v-else class="fav-nav-spacer" />
      </view>
    </view>

    <view class="fav-body" :class="{ 'is-manage': managing && items.length }">
      <view v-if="bootLoading && !payload" class="fav-boot">正在加载收藏…</view>

      <template v-else>
        <view v-if="fatalError" class="fav-state-card">
          <view class="fav-state-icon-wrap">
            <image class="fav-state-icon" :src="icon('alert')" mode="aspectFit" />
          </view>
          <text class="fav-state-title">{{ fatalError.title }}</text>
          <text class="fav-state-desc">{{ fatalError.description }}</text>
          <HomeButton
            v-if="fatalError.retryable !== false"
            class="fav-state-btn"
            @click="reload"
          >
            重新加载
          </HomeButton>
        </view>

        <template v-else>
          <view class="fav-switch">
            <view class="fav-switch-item is-active">商品收藏</view>
            <HomeButton class="fav-switch-item" @click="goStoreFavorites">
              店铺收藏
            </HomeButton>
          </view>

          <view v-if="items.length" class="fav-summary">
            <text class="fav-summary-count">{{ summaryLabel || `共 ${items.length} 件商品` }}</text>
            <text v-if="previewBadge" class="fav-summary-note">{{ previewBadge }}</text>
          </view>

          <view v-if="emptyState" class="fav-state-card">
            <view class="fav-state-icon-wrap">
              <image class="fav-state-icon" :src="icon('heart')" mode="aspectFit" />
            </view>
            <text class="fav-state-title">{{ emptyState.title }}</text>
            <text class="fav-state-desc">{{ emptyState.description }}</text>
            <HomeButton
              v-if="emptyState.action_label"
              class="fav-state-btn"
              @click="goMall"
            >
              {{ emptyState.action_label }}
            </HomeButton>
          </view>

          <view
            v-for="item in items"
            :key="item.favorite_id"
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
              :class="{ 'is-unavailable': !item.purchasable }"
              :src="resolveMedia(item.cover_url)"
              mode="aspectFill"
            />
            <view
              v-else
              class="fav-thumb-fallback"
              :class="{ 'is-unavailable': !item.purchasable }"
            >
              <image class="fav-thumb-icon" :src="icon('package')" mode="aspectFit" />
            </view>

            <view class="fav-copy">
              <text class="fav-name">{{ item.name || '商品' }}</text>
              <text v-if="item.summary" class="fav-desc">{{ item.summary }}</text>
              <text v-if="item.purchasable && item.display_price" class="fav-price">
                {{ item.display_price }}
              </text>
              <view v-else class="fav-unavailable">
                <text class="fav-unavailable-label">
                  {{ item.availability_label || '商品暂不可用' }}
                </text>
                <text v-if="item.availability_hint" class="fav-unavailable-hint">
                  {{ item.availability_hint }}
                </text>
              </view>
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

          <view v-if="loadingMore" class="fav-more">正在加载更多…</view>
          <HomeButton
            v-else-if="hasMore"
            class="fav-load-more"
            @click="loadMore"
          >
            加载更多
          </HomeButton>
          <view v-else-if="items.length" class="fav-more">没有更多收藏商品了</view>

          <text v-if="previewNote" class="fav-note">{{ previewNote }}</text>
        </template>
      </template>
    </view>

    <view v-if="managing && items.length" class="fav-footer">
      <HomeButton class="fav-footer-select" @click="toggleSelectAll">
        <image
          class="fav-select-icon"
          :src="icon(allSelected ? 'selected' : 'unselected')"
          mode="aspectFit"
        />
        <text>全选</text>
      </HomeButton>
      <text class="fav-footer-count">已选 {{ selectedIds.length }} 件</text>
      <HomeButton
        class="fav-footer-remove"
        :class="{ 'is-disabled': !selectedIds.length || removing }"
        :disabled="!selectedIds.length || removing"
        @click="removeSelected"
      >
        {{ removing ? '处理中…' : '取消收藏' }}
      </HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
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
      title: payload.value?.error?.title || '收藏加载失败',
      description: payload.value?.error?.description || '请检查网络后重试',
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
      title: '暂无收藏商品',
      description: '喜欢的商品可以收藏起来',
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
  return assetUrl(`static/favorites/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function isSelected(item) {
  return selectedIds.value.includes(item?.favorite_id)
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__productFavoritesDebug = {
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
    const data = await consumerApi.favorites.list({
      page: nextPage,
      page_size: 20,
      unavailable: forceUnavailable.value ? 1 : undefined,
      empty: forceEmpty.value ? 1 : undefined,
      reset: nextPage === 1 ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('收藏响应格式无法识别。')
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
          title: '收藏加载失败',
          description: err?.status === 404
            ? '商品收藏接口尚未开放。'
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
  openDetail(item)
}

function openDetail(item) {
  const id = item?.product_id
  if (!id) {
    toast('商品详情暂不可用')
    return
  }
  uni.navigateTo({
    url: `/pages/detail/index?id=${encodeURIComponent(id)}`,
    fail: () => toast('商品详情页尚未接通'),
  })
}

function confirmRemove(count) {
  const content = count > 1
    ? `确认取消选中的 ${count} 件收藏？不会删除商品。`
    : '确认取消该商品收藏？不会删除商品。'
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
      toast('批量取消收藏接口未开放')
      return
    }
    const result = await consumerApi.favorites.remove({ favorite_ids: favoriteIds })
    const failedIds = Array.isArray(result?.failed_ids) ? result.failed_ids.map(String) : []
    const keepManage = managing.value

    toast(result?.message || (failedIds.length ? '部分取消失败' : '已取消收藏'))
    await reload()

    if (failedIds.length) {
      // 部分失败：刷新后保留失败项选中，便于重试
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

async function removeOne(item) {
  if (!item?.favorite_id || removing.value) return
  const ok = await confirmRemove(1)
  if (!ok) return
  await applyRemove([item.favorite_id])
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

function goStoreFavorites() {
  uni.redirectTo({
    url: '/pages/store-favorites/index',
    fail: () => uni.navigateTo({ url: '/pages/store-favorites/index' }),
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

<style scoped src="./favorites-page.css"></style>
