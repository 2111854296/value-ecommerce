<template>
  <AppPageLayout
    class="bh-page"
    :show-tab-bar="false"
    :footer-visible="managing && flatItems.length > 0"
    v-model:scroll-top="savedScrollTop"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        title="浏览记录"
        manual-back
        :back-icon="icon('back')"
        fallback-tab="/pages/mine/index"
        @back="back"
      >
        <template v-if="canManage" #right>
          <HomeButton class="bh-nav-manage" @click="toggleManage">
            {{ managing ? '完成' : '管理' }}
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <view class="bh-body-inner">
      <view v-if="bootLoading && !payload" class="bh-boot">正在加载浏览记录…</view>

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
          <AppListState
            v-if="emptyState"
            kind="empty"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon-src="icon('history')"
            :action-label="emptyState.action_label || ''"
            @action="goMall"
          />

          <template v-else>
            <view v-if="summaryLabel || previewBadge" class="bh-summary">
              <text class="bh-summary-label">{{ summaryLabel || '最近浏览' }}</text>
              <text v-if="previewBadge" class="bh-summary-note">{{ previewBadge }}</text>
            </view>

            <view
              v-for="group in groups"
              :key="group.group_key"
              class="bh-group"
            >
              <view class="bh-group-head">
                <text class="bh-group-title">{{ group.label }}</text>
                <text class="bh-group-count">{{ group.count_label || `${group.items?.length || 0}件` }}</text>
              </view>

              <view
                v-for="item in group.items"
                :key="item.history_id"
                class="bh-card"
                @click="onCardClick(item)"
              >
                <HomeButton
                  v-if="managing"
                  class="bh-select"
                  :aria-label="isSelected(item) ? '取消选择' : '选择'"
                  @click.stop="toggleSelect(item)"
                >
                  <image
                    class="bh-select-icon"
                    :src="icon(isSelected(item) ? 'selected' : 'unselected')"
                    mode="aspectFit"
                  />
                </HomeButton>

                <image
                  v-if="item.cover_url"
                  class="bh-thumb"
                  :class="{ 'is-unavailable': !item.accessible }"
                  :src="resolveMedia(item.cover_url)"
                  mode="aspectFill"
                />
                <view
                  v-else
                  class="bh-thumb-fallback"
                  :class="{ 'is-unavailable': !item.accessible }"
                >
                  <image class="bh-thumb-icon" :src="icon('product')" mode="aspectFit" />
                </view>

                <view class="bh-copy">
                  <text class="bh-name">{{ item.name || '商品' }}</text>
                  <text class="bh-desc">
                    {{
                      item.accessible
                        ? (item.summary || '')
                        : (item.summary || item.accessibility_label || '商品暂不可访问')
                    }}
                  </text>
                  <text
                    v-if="item.accessible && item.display_price"
                    class="bh-price"
                  >
                    {{ item.display_price }}
                  </text>
                  <text v-else-if="!item.accessible" class="bh-unavailable">
                    {{ item.accessibility_label || '暂不可访问' }}
                  </text>
                </view>
              </view>
            </view>

            <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
            <HomeButton
              v-else-if="hasMore"
              class="bh-load-more"
              @click="loadMore"
            >
              加载更多
            </HomeButton>
            <AppListState
              v-else-if="flatItems.length"
              kind="end"
              title="没有更多浏览记录了"
            />

            <text v-if="previewNote" class="bh-note">{{ previewNote }}</text>
          </template>
        </template>
      </template>
    </view>

    <template #footer>
    <view class="bh-footer">
      <HomeButton class="bh-footer-select" @click="toggleSelectAll">
        <image
          class="bh-select-icon"
          :src="icon(allSelected ? 'selected' : 'unselected')"
          mode="aspectFit"
        />
        <text>全选</text>
      </HomeButton>
      <text class="bh-footer-count">已选 {{ selectedIds.length }} 件</text>
      <HomeButton
        class="bh-footer-delete"
        :class="{ 'is-disabled': !selectedIds.length || deleting }"
        :disabled="!selectedIds.length || deleting"
        @click="deleteSelected"
      >
        {{ deleting ? '处理中…' : '删除记录' }}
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
const deleting = ref(false)
const managing = ref(false)
const payload = ref(null)
const groups = ref([])
const selectedIds = ref([])
const page = ref(1)
const savedScrollTop = ref(0)

const flatItems = computed(() => groups.value.flatMap((group) => group.items || []))
const hasMore = computed(() => Boolean(payload.value?.has_more))
const summaryLabel = computed(() => payload.value?.summary_label || '')
const manageSupported = computed(() => payload.value?.manage_supported !== false)
const batchSupported = computed(() => Boolean(payload.value?.batch_delete_supported))
const canManage = computed(() => manageSupported.value && flatItems.value.length > 0 && !fatalError.value)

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
      title: payload.value?.error?.title || '浏览记录加载失败',
      description: payload.value?.error?.description || '请检查网络后重试',
      retryable: payload.value?.error?.retryable !== false,
    }
  }
  return null
})

const emptyState = computed(() => {
  if (fatalError.value) return null
  if (flatItems.value.length) return null
  if (payload.value?.empty) return payload.value.empty
  if (payload.value?.total === 0) {
    return {
      title: '暂无浏览记录',
      description: '去商城发现喜欢的商品',
      action_label: '去商城',
      action_path: '/pages/mall/index',
    }
  }
  return null
})

const allSelected = computed(() => {
  if (!flatItems.value.length) return false
  return flatItems.value.every((item) => selectedIds.value.includes(item.history_id))
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/browsing-history/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function isSelected(item) {
  return selectedIds.value.includes(item?.history_id)
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__browsingHistoryDebug = {
    count: flatItems.value.length,
    total: payload.value?.total,
    groups: groups.value.length,
    managing: managing.value,
    selected: selectedIds.value.length,
    queryOk: payload.value?.query_ok,
    hasMore: payload.value?.has_more,
  }
}

function mergeGroups(existing, incoming) {
  const map = new Map()
  const order = []
  for (const group of existing.concat(incoming)) {
    const key = group.group_key || group.label || 'unknown'
    if (!map.has(key)) {
      map.set(key, {
        group_key: key,
        label: group.label || key,
        items: [],
      })
      order.push(key)
    }
    const target = map.get(key)
    const seen = new Set(target.items.map((item) => item.history_id))
    for (const item of group.items || []) {
      if (!item?.history_id || seen.has(item.history_id)) continue
      target.items.push(item)
      seen.add(item.history_id)
    }
    target.count = target.items.length
    target.count_label = `${target.items.length}件`
  }
  return order.map((key) => map.get(key))
}

async function enrichHistoryItems(list) {
  if (!hasRealConsumerApi() || !list.length) return list
  return Promise.all(list.map(async (item) => {
    const base = {
      ...item,
      history_id: item.history_id || item.id,
      name: item.name || item.product_name || '',
      browsed_at: item.browsed_at || item.viewed_at || '',
      accessible: true,
      preview: false,
    }
    if (!item.product_id) return base
    try {
      const result = await consumerApi.products.detail(item.product_id)
      const record = result?.record && typeof result.record === 'object' ? result.record : result
      if (!record || typeof record !== 'object') return base
      const cover = record.cover_url
        || (Array.isArray(record.gallery_images) ? record.gallery_images[0] : '')
      return {
        ...base,
        name: typeof record.name === 'string' ? record.name : base.name,
        summary: typeof record.summary === 'string' ? record.summary : (record.subtitle || ''),
        display_price: typeof record.display_price === 'string'
          ? record.display_price
          : (record.price != null ? `¥ ${record.price}` : ''),
        cover_url: typeof cover === 'string' ? cover : '',
      }
    } catch {
      return { ...base, accessible: false, accessibility_label: '暂不可访问' }
    }
  }))
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (append) loadingMore.value = true
  else bootLoading.value = true
  try {
    const query = hasRealConsumerApi()
      ? { page: nextPage, page_size: 20 }
      : {
        page: nextPage,
        page_size: 20,
        unavailable: forceUnavailable.value ? 1 : undefined,
        empty: forceEmpty.value ? 1 : undefined,
        reset: nextPage === 1 ? 1 : undefined,
      }
    const data = await consumerApi.browsingHistory.list(query)
    if (!data || typeof data !== 'object') throw new Error('浏览记录响应格式无法识别。')
    payload.value = data
    let nextGroups = Array.isArray(data.groups) ? data.groups : []
    if (hasRealConsumerApi() && !nextGroups.length && Array.isArray(data.items) && data.items.length) {
      const enriched = await enrichHistoryItems(data.items)
      nextGroups = [{
        group_key: 'recent',
        label: data.summary_label || '最近浏览',
        items: enriched,
        count: enriched.length,
        count_label: `${enriched.length}件`,
      }]
    } else if (hasRealConsumerApi() && nextGroups.length) {
      nextGroups = await Promise.all(nextGroups.map(async (group) => ({
        ...group,
        items: await enrichHistoryItems(group.items || []),
      })))
    }
    groups.value = append ? mergeGroups(groups.value, nextGroups) : nextGroups
    page.value = Number(data.page) || nextPage
    if (!append) selectedIds.value = []
    else {
      const alive = new Set(flatItems.value.map((item) => item.history_id))
      selectedIds.value = selectedIds.value.filter((id) => alive.has(id))
    }
    if (!flatItems.value.length) managing.value = false
    syncDebug()
  } catch (err) {
    if (!append) {
      groups.value = []
      selectedIds.value = []
      managing.value = false
      payload.value = {
        query_ok: false,
        error: {
          title: '浏览记录加载失败',
          description: err?.status === 404
            ? '浏览记录接口尚未开放。'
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
  if (!managing.value || !item?.history_id) return
  const id = item.history_id
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((value) => value !== id)
  } else {
    selectedIds.value = selectedIds.value.concat(id)
  }
  syncDebug()
}

function toggleSelectAll() {
  // 全选仅覆盖当前已加载条目
  if (allSelected.value) {
    selectedIds.value = []
  } else {
    selectedIds.value = flatItems.value.map((item) => item.history_id).filter(Boolean)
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
  if (!item?.accessible) {
    toast(item?.accessibility_label || '商品暂不可访问')
    return
  }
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

function confirmDelete(count) {
  const content = count > 1
    ? `确认删除选中的 ${count} 条浏览记录？不会影响商品、收藏或订单。`
    : '确认删除该浏览记录？不会影响商品、收藏或订单。'
  return new Promise((resolve) => {
    uni.showModal({
      title: '删除记录',
      content,
      confirmText: '删除记录',
      cancelText: '再想想',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
}

async function applyDelete(historyIds) {
  if (deleting.value || !historyIds.length) return
  deleting.value = true
  try {
    if (!batchSupported.value && historyIds.length > 1) {
      toast('批量删除浏览记录接口未开放')
      return
    }
    const result = await consumerApi.browsingHistory.remove({ history_ids: historyIds })
    const failedIds = Array.isArray(result?.failed_ids) ? result.failed_ids.map(String) : []
    const keepManage = managing.value

    toast(result?.message || (failedIds.length ? '部分删除失败' : '已删除记录'))
    await reload()

    if (failedIds.length) {
      managing.value = true
      selectedIds.value = failedIds.filter((id) => flatItems.value.some((item) => item.history_id === id))
    } else if (keepManage && flatItems.value.length) {
      managing.value = true
      selectedIds.value = []
    } else {
      managing.value = false
      selectedIds.value = []
    }
    syncDebug()
  } catch (err) {
    toast(err?.message || '删除记录失败')
  } finally {
    deleting.value = false
  }
}

async function deleteSelected() {
  if (!selectedIds.value.length || deleting.value) return
  const ok = await confirmDelete(selectedIds.value.length)
  if (!ok) return
  await applyDelete([...selectedIds.value])
}

function goMall() {
  openTabPage('/pages/mall/index')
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

<style scoped src="./browsing-history-page.css"></style>
