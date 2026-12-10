<template>
  <view class="video-page">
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
        <HomeButton class="video-bell" aria-label="消息" @click="toast('消息服务尚未接入')">
          <view class="video-bell-icon"><HomeIcon name="bell-white" inherit-size /></view>
        </HomeButton>
      </view>
    </view>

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

    <view class="video-body">
      <view v-if="loading && !videos.length" class="video-state">
        <text class="video-state-title">正在加载视频…</text>
        <text class="video-state-desc">读取已发布短视频与关联商品</text>
      </view>

      <view v-else-if="error && !videos.length" class="video-state">
        <text class="video-state-title">视频内容暂不可用</text>
        <text class="video-state-desc">{{ error }}</text>
        <HomeButton class="video-state-retry" @click="loadVideos">重试</HomeButton>
      </view>

      <view v-else-if="!videos.length" class="video-state">
        <text class="video-state-title">暂无已发布视频</text>
        <text class="video-state-desc">
          当前频道「{{ selectedLabel }}」尚无正式媒资。封面、时长与商品关联将在发布接口开放后展示，不使用设计图样例冒充业务数据。
        </text>
      </view>

      <view v-else class="video-list">
        <view v-for="item in videos" :key="item.id" class="video-card">
          <HomeButton class="video-cover" aria-label="播放视频" @click="playVideo(item)">
            <image
              v-if="item.coverUrl"
              class="video-cover-img"
              :src="resolveMedia(item.coverUrl)"
              mode="aspectFill"
            />
            <view v-else class="video-cover-fallback"><HomeIcon name="video" /></view>
            <view class="video-play" aria-hidden="true"><view class="video-play-triangle" /></view>
            <text v-if="item.durationLabel" class="video-duration">{{ item.durationLabel }}</text>
          </HomeButton>

          <view class="video-product">
            <view class="video-product-thumb">
              <image
                v-if="item.productThumb"
                :src="resolveMedia(item.productThumb)"
                mode="aspectFill"
              />
              <view v-else class="video-cover-fallback" style="height: 100%">
                <HomeIcon name="bag" />
              </view>
            </view>
            <view class="video-product-copy">
              <text class="video-product-title">{{ item.title }}</text>
              <text class="video-product-source">{{ item.source }}</text>
            </view>
            <HomeButton class="video-product-btn" @click="openProduct(item)">查看商品</HomeButton>
          </view>
        </view>
      </view>
    </view>

    <AppTabBar current="video" />
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppTabBar from './AppTabBar.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const channels = [
  { key: 'recommend', label: '推荐' },
  { key: 'goods', label: '好物带货' },
  { key: 'life', label: '生活妙招' },
  { key: 'food', label: '美食探店' },
  { key: 'more', label: '更多' },
]

const selected = ref('recommend')
const loading = ref(false)
const error = ref('')
const videos = ref([])

const selectedLabel = computed(() => {
  return channels.find((item) => item.key === selected.value)?.label || '推荐'
})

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
    durationLabel: formatDuration(item.duration || item.duration_seconds || item.duration_text),
    playUrl: item.play_url || item.video_url || item.media_url || '',
    productId: product.id || (item.product_id == null ? '' : String(item.product_id).trim()),
    productThumb: product.thumb || item.product_cover_url || '',
    channel: item.channel || item.category || item.tag || '',
  }
}

function isUnavailable(err) {
  return err?.status === 404
    || err?.code === 'HTTP_404'
    || err?.code === 'NOT_FOUND'
    || err?.code === 'CATALOG_UNAVAILABLE'
}

async function loadVideos() {
  const showBlockingLoad = !videos.value.length
  if (showBlockingLoad) loading.value = true
  error.value = ''
  try {
    const params = { page: 1, page_size: 20 }
    if (selected.value && selected.value !== 'recommend' && selected.value !== 'more') {
      params.channel = selected.value
    }
    const result = await consumerApi.videos.list(params)
    const raw = Array.isArray(result?.items)
      ? result.items
      : (Array.isArray(result?.data) ? result.data : (Array.isArray(result) ? result : null))
    if (!raw) throw new Error('视频列表返回格式尚未确认。')
    videos.value = raw.map(normalizeVideo).filter(Boolean)
  } catch (err) {
    if (!videos.value.length) {
      videos.value = []
    }
    error.value = isUnavailable(err)
      ? '正式视频发布接口尚未开放，无法展示真实封面与媒资。'
      : (err?.message || '视频服务暂不可用。')
  } finally {
    loading.value = false
  }
}

function selectChannel(channel) {
  if (channel.key === 'more') {
    toast('更多分类尚未接入')
    return
  }
  selected.value = channel.key
  loadVideos()
}

function playVideo(item) {
  if (!item?.playUrl) {
    toast('视频播放地址尚未接入')
    return
  }
  uni.navigateTo({
    url: `/pages/reward-video/index?id=${encodeURIComponent(item.id)}&src=${encodeURIComponent(item.playUrl)}`,
    fail: () => toast('播放页暂不可用'),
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

onShow(loadVideos)
</script>

<style scoped src="./video-page.css"></style>
