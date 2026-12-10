<template>
  <view class="rv-page">
    <view class="rv-chrome">
      <view class="rv-nav">
        <HomeButton class="rv-nav-btn" aria-label="返回" @click="back">
          <image class="rv-nav-icon" :src="icon('back')" mode="aspectFit" />
        </HomeButton>
        <text class="rv-nav-title">商品评价</text>
        <view class="rv-nav-spacer" />
      </view>
    </view>

    <view class="rv-body" @scrolltolower="loadMore">
      <view v-if="bootLoading" class="rv-state">正在加载商品评价…</view>

      <view v-else-if="fatalError" class="rv-card rv-error">
        <view class="rv-empty-icon-wrap">
          <image class="rv-empty-icon" :src="icon('alert')" mode="aspectFit" />
        </view>
        <text class="rv-empty-title">{{ fatalError.title }}</text>
        <text class="rv-empty-desc">{{ fatalError.description }}</text>
        <HomeButton v-if="fatalError.retryable !== false" class="rv-retry" @click="reload">
          重新加载
        </HomeButton>
      </view>

      <template v-else>
        <view v-if="summary" class="rv-card">
          <text class="rv-summary-title">{{ summary.title || '综合评分' }}</text>
          <view class="rv-summary-row">
            <text class="rv-score">{{ summary.score }}</text>
            <view class="rv-stars" aria-hidden="true">
              <image
                v-for="n in 5"
                :key="`s-${n}`"
                class="rv-star"
                :src="icon(n <= summaryStars ? 'star-filled' : 'star-outline')"
                mode="aspectFit"
              />
            </view>
          </view>
          <text v-if="summary.total_label" class="rv-total">{{ summary.total_label }}</text>

          <view v-if="filters.length" class="rv-filters">
            <HomeButton
              v-for="item in filters"
              :key="item.id"
              class="rv-filter"
              :class="{ 'is-active': activeFilter === item.id }"
              @click="changeFilter(item.id)"
            >
              {{ filterLabel(item) }}
            </HomeButton>
          </view>
        </view>

        <view v-if="emptyState" class="rv-card rv-empty">
          <view class="rv-empty-icon-wrap">
            <image class="rv-empty-icon" :src="icon('empty')" mode="aspectFit" />
          </view>
          <text class="rv-empty-title">{{ emptyState.title }}</text>
          <text class="rv-empty-desc">{{ emptyState.description }}</text>
        </view>

        <view v-for="item in items" :key="item.id" class="rv-card">
          <view class="rv-head">
            <view class="rv-avatar">
              <image
                v-if="item.avatar_url"
                class="rv-avatar-img"
                :src="resolveMedia(item.avatar_url)"
                mode="aspectFill"
              />
              <image
                v-else
                class="rv-avatar-icon"
                :src="icon('avatar')"
                mode="aspectFit"
              />
            </view>
            <view class="rv-head-main">
              <view class="rv-head-top">
                <text class="rv-nickname">{{ item.nickname || '匿名用户' }}</text>
                <text class="rv-date">{{ item.display_date || item.created_at || '' }}</text>
              </view>
              <view class="rv-head-stars" aria-label="评分">
                <image
                  v-for="n in 5"
                  :key="`${item.id}-star-${n}`"
                  class="rv-star rv-star-sm"
                  :src="icon(n <= starOf(item.rating) ? 'star-filled' : 'star-outline')"
                  mode="aspectFit"
                />
              </view>
            </view>
          </view>

          <text v-if="item.spec_label" class="rv-spec">{{ item.spec_label }}</text>
          <text v-if="item.content" class="rv-text">{{ item.content }}</text>

          <view v-if="item.images?.length" class="rv-photos">
            <HomeButton
              v-for="(photo, index) in item.images"
              :key="`${item.id}-img-${index}`"
              class="rv-photo"
              :aria-label="photo.alt || '查看评价图片'"
              @click="previewImages(item.images, index)"
            >
              <image
                class="rv-photo-img"
                :src="resolveMedia(photo.url)"
                mode="aspectFill"
              />
            </HomeButton>
          </view>

          <view v-if="item.merchant_reply?.content" class="rv-reply">
            <text class="rv-reply-label">{{ item.merchant_reply.label || '商家回复' }}：</text>
            <text>{{ item.merchant_reply.content }}</text>
          </view>
        </view>

        <view v-if="loadingMore" class="rv-more">正在加载更多…</view>
        <HomeButton
          v-else-if="hasMore"
          class="rv-load-more"
          @click="loadMore"
        >
          加载更多
        </HomeButton>
        <view v-else-if="items.length" class="rv-more">没有更多评价了</view>

        <text v-if="previewNote" class="rv-note">{{ previewNote }}</text>
      </template>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const productId = ref('')
const forceUnavailable = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const payload = ref(null)
const items = ref([])
const activeFilter = ref('all')
const page = ref(1)

const summary = computed(() => payload.value?.summary || null)
const filters = computed(() => (Array.isArray(payload.value?.filters) ? payload.value.filters : []))
const hasMore = computed(() => Boolean(payload.value?.has_more))
const previewNote = computed(() => {
  if (!payload.value?.preview) return ''
  return payload.value.note || ''
})

const summaryStars = computed(() => {
  if (!summary.value) return 0
  if (Number.isFinite(Number(summary.value.star_count))) {
    return Math.max(0, Math.min(5, Math.round(Number(summary.value.star_count))))
  }
  const score = Number(summary.value.score_value ?? summary.value.score)
  if (!Number.isFinite(score)) return 0
  return Math.max(0, Math.min(5, Math.round(score)))
})

const fatalError = computed(() => {
  if (payload.value?.query_ok === false || payload.value?.error) {
    return {
      title: payload.value?.error?.title || '评价加载失败',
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
    return { title: '暂无商品评价', description: '有评价后将在此展示' }
  }
  return null
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/reviews/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function starOf(rating) {
  const value = Number(rating)
  if (!Number.isFinite(value)) return 0
  return Math.max(0, Math.min(5, Math.round(value)))
}

function filterLabel(item) {
  const count = item.count == null ? '' : ` ${item.count}`
  return `${item.label || item.id}${count}`
}

async function fetchPage(nextPage, { append = false } = {}) {
  if (!productId.value && !forceUnavailable.value) {
    payload.value = {
      query_ok: false,
      error: { title: '评价加载失败', description: '缺少商品编号', retryable: false },
    }
    items.value = []
    return
  }
  if (append) loadingMore.value = true
  else bootLoading.value = true
  try {
    const data = await consumerApi.products.reviews(productId.value || 'unknown', {
      filter: activeFilter.value,
      page: nextPage,
      page_size: 10,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    if (!data || typeof data !== 'object') throw new Error('评价响应格式无法识别。')
    payload.value = data
    if (typeof data.active_filter === 'string' && data.active_filter) {
      activeFilter.value = data.active_filter
    }
    const list = Array.isArray(data.items) ? data.items : []
    items.value = append ? items.value.concat(list) : list
    page.value = Number(data.page) || nextPage
    if (typeof window !== 'undefined') {
      window.__productReviewsDebug = {
        productId: productId.value,
        filter: activeFilter.value,
        count: items.value.length,
        total: data.total,
        queryOk: data.query_ok,
        hasMore: data.has_more,
      }
    }
  } catch (err) {
    if (!append) {
      items.value = []
      payload.value = {
        query_ok: false,
        error: {
          title: '评价加载失败',
          description: err?.status === 404
            ? '评价接口尚未开放或商品不存在。'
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
  fetchPage(1, { append: false })
}

function changeFilter(filterId) {
  if (!filterId || filterId === activeFilter.value) return
  // 仅使用接口下发的筛选 id，不在前端推导分类规则
  if (!filters.value.some((item) => item.id === filterId)) return
  activeFilter.value = filterId
  page.value = 1
  fetchPage(1, { append: false })
}

function loadMore() {
  if (!hasMore.value || loadingMore.value || bootLoading.value) return
  fetchPage(page.value + 1, { append: true })
}

function previewImages(images, index) {
  const urls = (Array.isArray(images) ? images : [])
    .map((item) => resolveMedia(item?.url))
    .filter(Boolean)
  if (!urls.length) return
  uni.previewImage({
    urls,
    current: urls[Math.max(0, Math.min(index, urls.length - 1))],
  })
}

function back() {
  uni.navigateBack({
    fail: () => {
      if (productId.value) {
        uni.redirectTo({
          url: `/pages/detail/index?id=${encodeURIComponent(productId.value)}`,
          fail: () => uni.reLaunch({ url: '/pages/home/index' }),
        })
      } else {
        uni.reLaunch({ url: '/pages/home/index' })
      }
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  productId.value = query?.product_id == null && query?.id == null
    ? ''
    : String(query.product_id ?? query.id)
  forceUnavailable.value = query?.demo === 'error' || query?.unavailable === '1'
  if (query?.filter) activeFilter.value = String(query.filter)
  reload()
})
</script>

<style scoped src="./product-reviews-page.css"></style>
