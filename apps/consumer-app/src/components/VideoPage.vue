<template>
  <AppPageLayout
    class="video-page"
    show-tab-bar
    tab-current="video"
    v-model:scroll-top="scrollTop"
    @reach-bottom="onReachBottom"
  >
    <template #nav>
      <view class="video-hero">
        <view class="video-brand">
          <view class="video-brand-left">
            <image
              class="video-brand-logo"
              :src="assetUrl('static/home/brand-logo.png')"
              mode="aspectFit"
              aria-hidden="true"
            />
            <view class="video-brand-copy">
              <text class="video-brand-title">价值电商</text>
              <text class="video-brand-sub">消费创造价值·让生活更美好</text>
            </view>
          </view>
          <HomeButton class="video-bell" aria-label="消息" @click="goMessages">
            <view class="video-bell-icon"><HomeIcon name="bell-white" inherit-size /></view>
          </HomeButton>
        </view>
      </view>
    </template>

    <template #sticky>
      <view class="video-channels">
        <scroll-view scroll-x class="video-channels-inner" :show-scrollbar="false">
          <HomeButton
            v-for="channel in channels"
            :key="channel.key"
            class="video-channel"
            :class="{ 'is-active': selected === channel.key }"
            @click="selectChannel(channel)"
          >
            <text v-if="channel.key !== 'more'" class="video-channel-more">{{ channel.label }}</text>
            <view v-else class="video-channel-more">
              <text>{{ channel.label }}</text>
              <view class="video-channel-chevron"><HomeIcon name="next" inherit-size /></view>
            </view>
            <view v-if="selected === channel.key && channel.key !== 'more'" class="video-channel-underline" />
          </HomeButton>
        </scroll-view>
      </view>
    </template>

    <view class="video-body">
      <AppListState
        v-if="loading && !videos.length"
        kind="loading"
        title="正在加载视频…"
        description="读取已发布短视频与关联商品"
      />

      <AppListState
        v-else-if="error && !videos.length"
        kind="error"
        :title="errorTitle"
        :description="error"
        action-label="重新加载"
        @action="reloadVideos"
      />

      <AppListState
        v-else-if="!videos.length"
        kind="empty"
        title="暂无已发布视频"
        :description="hasRealConsumerApi()
          ? `当前没有已发布且审核通过的视频。草稿、待审核与审核拒绝内容不会出现在正式列表。`
          : `当前频道「${selectedLabel}」尚无正式媒资。封面、时长与商品关联将在发布接口开放后展示，不使用设计图样例冒充业务数据。`"
      />

      <template v-else>
        <view class="video-list">
          <view v-for="item in videos" :key="item.id" class="video-card">
            <HomeButton class="video-cover" aria-label="播放视频" @click="playVideo(item)">
              <image
                v-if="item.coverUrl"
                class="video-cover-img"
                :src="resolveMedia(item.coverUrl)"
                mode="aspectFill"
              />
              <view v-else class="video-cover-fallback"><HomeIcon name="video" /></view>
              <view class="video-cover-shade" aria-hidden="true" />
              <view class="video-play" aria-hidden="true"><view class="video-play-triangle" /></view>
              <text v-if="item.durationLabel" class="video-duration">{{ item.durationLabel }}</text>
            </HomeButton>

            <view class="video-meta">
              <text class="video-meta-title">{{ item.title }}</text>
              <text class="video-meta-source">{{ item.source }}</text>
            </view>

            <view class="video-product">
              <view class="video-product-thumb" aria-hidden="true">
                <image
                  v-if="item.productThumb"
                  :src="resolveMedia(item.productThumb)"
                  mode="aspectFill"
                />
                <view v-else class="video-product-thumb-fallback">
                  <HomeIcon name="bag" />
                </view>
              </view>
              <view class="video-product-copy">
                <text class="video-product-label">关联商品</text>
                <text class="video-product-name">{{ item.productName || '商品信息待接口提供' }}</text>
              </view>
              <HomeButton
                class="video-product-btn"
                :class="{ 'is-disabled': !item.productId }"
                @click="openProduct(item)"
              >
                查看商品
              </HomeButton>
            </view>
          </view>
        </view>

        <AppListState
          v-if="loadingMore"
          kind="more"
          title="正在加载更多…"
        />
        <HomeButton
          v-else-if="hasMore"
          class="video-load-more"
          @click="onReachBottom"
        >
          加载更多
        </HomeButton>
        <AppListState
          v-else
          kind="end"
          title="— 没有更多视频 —"
        />
      </template>

      <text v-if="previewNote" class="video-note">{{ previewNote }}</text>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onHide, onShow } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import AppListState from './AppListState.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { usePagedList } from '../composables/usePagedList.js'

const channels = [
  { key: 'recommend', label: '推荐' },
  { key: 'goods', label: '好物带货' },
  { key: 'life', label: '生活妙招' },
  { key: 'food', label: '美食探店' },
  { key: 'more', label: '更多' },
]

const selected = ref('recommend')
const previewNote = ref('')
const restoredOnce = ref(false)

const {
  items: videos,
  hasMore,
  loading,
  loadingMore,
  error: fetchError,
  scrollTop,
  reload,
  loadMore,
  resetAndReload,
} = usePagedList({ pageSize: 20, keyOf: (item) => item?.id })

const selectedLabel = computed(() => {
  return channels.find((item) => item.key === selected.value)?.label || '推荐'
})

const error = computed(() => {
  const err = fetchError.value
  if (!err) return ''
  return isUnavailable(err)
    ? '正式视频发布接口尚未开放，无法展示真实封面与媒资。'
    : (err?.message || '视频服务暂不可用。')
})

const errorTitle = computed(() => (
  isUnavailable(fetchError.value) ? '视频服务尚未接入' : '视频内容暂不可用'
))

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function formatDuration(value) {
  if (value == null || value === '') return ''
  if (typeof value === 'string' && /^\d{1,2}:\d{2}(:\d{2})?$/.test(value.trim())) {
    return value.trim()
  }
  const seconds = Number(value)
  if (!Number.isFinite(seconds) || seconds < 0) return ''
  const total = Math.floor(seconds)
  const mm = String(Math.floor(total / 60)).padStart(2, '0')
  const ss = String(total % 60).padStart(2, '0')
  return `${mm}:${ss}`
}

function pickProduct(item) {
  const product = item?.product || item?.products?.[0] || item?.related_product || null
  if (!product || typeof product !== 'object') {
    return { id: '', thumb: '', title: '', source: '' }
  }
  const id = product.id == null ? '' : String(product.id).trim()
  const thumb = product.cover_url || product.thumb_url || product.image_url || ''
  const title = typeof product.name === 'string' ? product.name : ''
  const source = typeof product.shop_name === 'string'
    ? product.shop_name
    : (typeof product.merchant_name === 'string' ? product.merchant_name : '')
  return { id, thumb, title, source }
}

function normalizeVideo(item) {
  if (!item || typeof item !== 'object') return null
  const id = item.id == null ? '' : String(item.id).trim()
  if (!id) return null
  const product = pickProduct(item)
  const title = typeof item.title === 'string' && item.title.trim()
    ? item.title.trim()
    : (product.title || '未命名视频')
  const source = typeof item.source === 'string' && item.source.trim()
    ? item.source.trim()
    : (product.source
      ? (product.source.startsWith('来自') ? product.source : `来自${product.source}`)
      : '来源待接口提供')
  return {
    id,
    title,
    source,
    coverUrl: item.cover_url || item.poster_url || item.thumbnail_url || '',
    durationLabel: formatDuration(
      item.duration_ms != null && item.duration_ms !== ''
        ? Number(item.duration_ms) / 1000
        : (item.duration || item.duration_seconds || item.duration_text),
    ),
    playUrl: item.play_url || item.video_url || item.media_url || '',
    productId: product.id || (item.product_id == null ? '' : String(item.product_id).trim()),
    productThumb: product.thumb || item.product_cover_url || '',
    productName: product.title || '',
    channel: item.channel || item.category || item.tag || '',
  }
}

function isUnavailable(err) {
  return err?.status === 404
    || err?.status === 503
    || err?.code === 'HTTP_404'
    || err?.code === 'HTTP_503'
    || err?.code === 'NOT_FOUND'
    || err?.code === 'CAPABILITY_DISABLED'
    || err?.code === 'CATALOG_UNAVAILABLE'
}

async function attachPublishedProducts(item) {
  if (!hasRealConsumerApi() || !item?.id) return item
  try {
    const products = await consumerApi.videos.products(item.id)
    const first = Array.isArray(products?.items) ? products.items[0] : null
    if (first && (first.id || first.public_id)) {
      return {
        ...item,
        product: {
          id: String(first.id || first.public_id),
          name: first.name || first.title || '',
          shop_name: first.shop_name || first.store_name || '',
          cover_url: first.cover_url || first.thumb || '',
        },
      }
    }
  } catch {
    /* 目录门禁关闭时列表仍展示已发布标题 */
  }
  return item
}

async function fetchPage({ page, pageSize }) {
  const params = { page, page_size: pageSize }
  // 正式列表契约仅接受 page/page_size；频道筛选未交付，真实 API 下不发送 channel。
  if (!hasRealConsumerApi() && selected.value && selected.value !== 'recommend' && selected.value !== 'more') {
    params.channel = selected.value
  }
  const result = await consumerApi.videos.list(params)
  const raw = Array.isArray(result?.items)
    ? result.items
    : (Array.isArray(result?.data) ? result.data : (Array.isArray(result) ? result : null))
  if (!raw) throw new Error('视频列表返回格式尚未确认。')
  const hydrated = hasRealConsumerApi()
    ? await Promise.all(raw.map((item) => attachPublishedProducts(item)))
    : raw
  previewNote.value = hasRealConsumerApi()
    ? (selected.value !== 'recommend'
      ? '频道筛选尚未交付，当前展示全部已发布视频。封面未提供时使用占位。播放仍待 CDN 签名。'
      : '列表来自已发布审核视频。封面未提供时使用占位。播放仍待 CDN 签名。')
    : (result?.preview ? (result.note || '') : '')
  return {
    ...result,
    items: hydrated.map(normalizeVideo).filter(Boolean),
    has_more: result?.has_more ?? result?.truncated,
    page: result?.page ?? page,
    page_size: result?.page_size ?? pageSize,
    total: result?.total,
  }
}

function reloadVideos() {
  return reload(fetchPage).catch(() => {}).finally(syncDebug)
}

function selectChannel(channel) {
  if (channel.key === 'more') {
    toast('更多分类尚未接入')
    return
  }
  if (selected.value === channel.key) return
  selected.value = channel.key
  resetAndReload(fetchPage).catch(() => {}).finally(syncDebug)
}

function onReachBottom() {
  loadMore(fetchPage)
    .catch((err) => {
      toast(err?.message || '加载更多失败')
    })
    .finally(syncDebug)
}

function playVideo(item) {
  if (!item?.id) {
    toast('视频尚未接入')
    return
  }
  // B14-01 视频播放详情；激励视频页（B6-01）仍为待接入占位，不在此冒充奖励
  uni.navigateTo({
    url: `/pages/video-detail/index?id=${encodeURIComponent(item.id)}`,
    fail: () => toast('视频详情暂不可用'),
  })
}

function openProduct(item) {
  const id = item?.productId == null ? '' : String(item.productId).trim()
  if (!id) {
    toast('关联商品尚未接入')
    return
  }
  uni.navigateTo({ url: `/pages/detail/index?id=${encodeURIComponent(id)}` })
}

function goMessages() {
  uni.navigateTo({
    url: '/pages/messages/index',
    fail: () => toast('消息中心尚未接通'),
  })
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__videoPageDebug = {
    channel: selected.value,
    count: videos.value.length,
    hasMore: hasMore.value,
    loading: loading.value,
    loadingMore: loadingMore.value,
    scrollTop: scrollTop.value,
  }
  window.__videoLoadMore = () => onReachBottom()
}

onShow(() => {
  // 首次进入或空列表时加载；从子页返回保留筛选、数据与滚动
  if (!restoredOnce.value || !videos.value.length) {
    restoredOnce.value = true
    reloadVideos().finally(syncDebug)
    return
  }
  syncDebug()
})

onHide(syncDebug)
</script>

<style scoped src="./video-page.css"></style>
