<template>
  <AppPageLayout class="vd-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="视频详情"
        :back-icon="icon('back')"
        fallback-tab="/pages/video/index"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="vd-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载视频…" />

      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回列表'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />

      <template v-else-if="item">
        <view class="vd-player-card">
          <view class="vd-stage" :style="stageStyle">
            <image
              v-if="item.cover_url"
              class="vd-poster"
              :src="resolveMedia(item.cover_url)"
              mode="aspectFit"
            />
            <view class="vd-stage-mask" aria-hidden="true" />
            <HomeButton
              class="vd-play-hit"
              :aria-label="playing ? '暂停' : '播放'"
              @click="togglePlay"
            >
              <image
                class="vd-play-icon"
                :src="icon(playing ? 'pause' : 'play')"
                mode="aspectFit"
              />
            </HomeButton>
            <text v-if="!item.play_available" class="vd-play-tip">播放源待接入</text>
            <text v-else-if="!playing" class="vd-play-tip">已静音 · 点击播放</text>
          </view>
        </view>

        <view class="vd-card">
          <text class="vd-title">{{ item.title }}</text>
          <text class="vd-meta">{{ item.source || '' }} · {{ item.duration_text || '' }}</text>
          <text class="vd-reward-note">{{ item.reward_note }}</text>
        </view>

        <HomeButton
          v-if="item.product?.id"
          class="vd-card vd-product"
          @click="openProduct"
        >
          <image
            v-if="item.product.cover_url"
            class="vd-product-cover"
            :src="resolveMedia(item.product.cover_url)"
            mode="aspectFill"
          />
          <view class="vd-product-copy">
            <text class="vd-product-name">{{ item.product.name }}</text>
            <text class="vd-product-shop">{{ item.product.shop_name || '关联商品' }}</text>
          </view>
          <image class="vd-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
        </HomeButton>

        <view v-if="item.notice" class="vd-card vd-notice">
          <image class="vd-notice-icon" :src="icon('document')" mode="aspectFit" aria-hidden="true" />
          <view class="vd-notice-copy">
            <text class="vd-notice-title">{{ item.notice.title }}</text>
            <text class="vd-notice-body">{{ item.notice.body }}</text>
          </view>
        </view>

        <text v-if="previewNote" class="vd-note">{{ previewNote }}</text>
      </template>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { assetUrl } from '../utils/assets.js'

const videoId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const playing = ref(false)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forcePaused = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '视频加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})
const stageStyle = computed(() => ({ aspectRatio: '16 / 9' }))

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/video-detail/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

async function reload() {
  bootLoading.value = true
  playing.value = false
  if (!videoId.value) {
    payload.value = {
      query_ok: false,
      error: { title: '缺少视频编号', description: '请从视频列表进入', retryable: false },
    }
    bootLoading.value = false
    return
  }
  try {
    const data = await consumerApi.videos.detail(videoId.value, {
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    let next = data && typeof data === 'object' ? { ...data } : null
    if (next && hasRealConsumerApi()) {
      const base = next.item && typeof next.item === 'object' ? { ...next.item } : { ...next }
      const seconds = base.duration_ms != null && base.duration_ms !== ''
        ? Number(base.duration_ms) / 1000
        : Number(base.duration_seconds ?? base.duration)
      if (!base.duration_text && Number.isFinite(seconds) && seconds >= 0) {
        const m = Math.floor(seconds / 60)
        const s = Math.floor(seconds % 60)
        base.duration_text = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
      }
      if (!base.source) base.source = base.channel || '已发布视频'
      base.reward_note = '观看不等于奖励；激励公式未确认。'
      base.reward_claimable = false
      try {
        const products = await consumerApi.videos.products(videoId.value)
        const first = Array.isArray(products?.items) ? products.items[0] : (Array.isArray(products) ? products[0] : null)
        if (first && (first.id || first.public_id)) {
          base.product = {
            id: String(first.id || first.public_id),
            name: first.title || first.name || '关联商品',
            shop_name: first.shop_name || first.store_name || '',
            cover_url: first.cover_url || first.thumb || '',
          }
        }
      } catch {
        /* 关联商品可选；目录门禁关闭时不阻断详情 */
      }
      try {
        const playback = await consumerApi.videos.playback(videoId.value)
        const playAvailable = playback?.available === true && playback?.signed_url == null
          ? Boolean(playback?.object_key)
          : Boolean(playback?.signed_url)
        next = {
          query_ok: true,
          preview: false,
          item: {
            ...base,
            play_available: playAvailable && playback?.media_channel_verified === true,
            playback,
          },
          note: playback?.signed_url
            ? undefined
            : '已解析私有播放对象；正式 CDN 签名地址尚未接通，不伪造成功播放。',
        }
      } catch (playErr) {
        const code = playErr?.code || playErr?.message || ''
        next = {
          query_ok: true,
          preview: false,
          item: {
            ...base,
            play_available: false,
            playback_error: code,
          },
          note: code === 'PLAYBACK_UNAVAILABLE'
            ? '视频已发布但播放资产未绑定，暂不可播。'
            : (code === 'CAPABILITY_DISABLED'
              ? '播放能力暂未开放。'
              : '播放解析失败，不伪造播放成功。'),
        }
      }
    }
    payload.value = next
    if (forcePaused.value) playing.value = false
    if (typeof window !== 'undefined') {
      window.__videoDetailDebug = {
        id: videoId.value,
        queryOk: next?.query_ok,
        playAvailable: next?.item?.play_available === true,
        playing: playing.value,
        rewardClaimable: next?.item?.reward_claimable === true,
        tabVisible: false,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      preview: true,
      note: '视频详情为 UI 预览样例；非正式已发布媒资。',
      error: {
        title: '视频加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function togglePlay() {
  if (!item.value?.play_available) {
    toast(item.value?.playback_error === 'PLAYBACK_UNAVAILABLE'
      ? '播放资产未绑定'
      : '播放源待接入')
    playing.value = false
    return
  }
  // 真实 signed_url 未接通前不宣称可播；仅在 media_channel_verified 时切换控件
  playing.value = !playing.value
  if (typeof window !== 'undefined' && window.__videoDetailDebug) {
    window.__videoDetailDebug.playing = playing.value
  }
}

function openProduct() {
  const id = item.value?.product?.id
  if (!id) {
    toast('关联商品尚未接入')
    return
  }
  uni.navigateTo({
    url: `/pages/detail/index?id=${encodeURIComponent(id)}`,
    fail: () => toast('商品详情暂不可用'),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => uni.switchTab({ url: '/pages/video/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页 */ }
  const fromQuery = String(query?.id || '').trim()
  videoId.value = fromQuery || (hasRealConsumerApi() ? '' : 'fixture-video-apple')
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forcePaused.value = query?.demo === 'paused'
  reload()
})

onUnload(() => {
  playing.value = false
})
</script>

<style scoped src="./video-detail-page.css"></style>
