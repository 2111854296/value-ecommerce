<template>
  <AppPageLayout class="wr-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="发表评价"
        manual-back
        :back-icon="icon('back')"
        @back="back"
      />
    </template>

    <view class="wr-body">
      <AppListState
        v-if="loading"
        kind="loading"
        title="正在核验评价资格…"
      />

      <AppListState
        v-else-if="bootError"
        kind="error"
        :title="bootError"
        action-label="重新加载"
        @action="loadPreview"
      />

      <template v-else-if="preview">
        <AppListState
          v-if="!preview.eligible"
          kind="unavailable"
          :title="preview.eligibility_message || '当前订单暂不可发表评价'"
        />

        <template v-else>
          <view class="wr-card wr-product">
            <image
              v-if="item?.cover_url"
              class="wr-product-image"
              :src="resolveMedia(item.cover_url)"
              mode="aspectFill"
            />
            <view v-else class="wr-product-fallback">
              <image class="wr-product-fallback-icon" :src="icon('image')" mode="aspectFit" />
            </view>
            <view class="wr-product-main">
              <text class="wr-product-name">{{ item?.name || '商品' }}</text>
              <text class="wr-product-spec">{{ item?.spec_label || '已购规格：待确认' }}</text>
            </view>
          </view>

          <view class="wr-card">
            <view class="wr-rate-head">
              <text class="wr-label">商品评分</text>
              <text class="wr-rate-hint" :class="{ 'is-score': rating > 0 }">{{ ratingHint }}</text>
            </view>
            <view class="wr-stars">
              <HomeButton
                v-for="n in ratingMax"
                :key="`star-${n}`"
                class="wr-star-target"
                :aria-label="`评分${n}分`"
                @click="setRating(n)"
              >
                <image
                  class="wr-star"
                  :src="icon(n <= rating ? 'star-filled' : 'star-outline')"
                  mode="aspectFit"
                />
              </HomeButton>
            </view>
          </view>

          <view class="wr-card">
            <text class="wr-section-label">文字评价</text>
            <view class="wr-textarea-wrap">
              <textarea
                v-model="content"
                class="wr-textarea"
                :maxlength="contentMax > 0 ? contentMax : -1"
                :placeholder="contentPlaceholder"
                :show-confirm-bar="false"
                :adjust-position="true"
                :cursor-spacing="140"
                @input="onContentInput"
              />
              <text class="wr-count">{{ contentLength }} 字</text>
            </view>

            <text class="wr-media-label">
              添加图片
              <text class="wr-media-label-hint">（选填{{ mediaMax ? `，最多${mediaMax}张` : '' }}）</text>
            </text>
            <view class="wr-media">
              <view
                v-for="file in mediaFiles"
                :key="file.local_id"
                class="wr-tile"
              >
                <image
                  class="wr-tile-img"
                  :src="resolveMedia(file.preview_url)"
                  mode="aspectFill"
                  @click="previewMedia(file)"
                />
                <HomeButton
                  class="wr-tile-remove"
                  aria-label="删除图片"
                  @click="removeMedia(file.local_id)"
                >
                  <image class="wr-tile-remove-icon" :src="icon('close')" mode="aspectFit" />
                </HomeButton>
                <view v-if="file.status === 'uploading'" class="wr-tile-mask">上传中</view>
                <view
                  v-else-if="file.status === 'failed'"
                  class="wr-tile-mask is-fail"
                  @click="retryMedia(file)"
                >
                  重试
                </view>
              </view>
              <HomeButton
                v-if="mediaFiles.length < mediaMax"
                class="wr-tile wr-tile-add"
                aria-label="添加图片"
                :disabled="attaching"
                @click="pickMedia"
              >
                <image class="wr-tile-add-icon" :src="icon('camera')" mode="aspectFit" />
                <text>添加图片</text>
              </HomeButton>
            </view>
          </view>

          <view v-if="anonymousSupported" class="wr-card wr-anon">
            <text class="wr-anon-label">{{ anonymousLabel }}</text>
            <switch
              class="wr-switch"
              :checked="anonymous"
              color="#c5221f"
              @change="onAnonymousChange"
            />
          </view>

          <view v-if="submitError" class="wr-error" role="alert">
            <image class="wr-error-icon" :src="icon('alert')" mode="aspectFit" />
            <text class="wr-error-text">{{ submitError }}</text>
          </view>

          <text v-if="previewNote" class="wr-note">{{ previewNote }}</text>
        </template>
      </template>
    </view>

    <template #footer v-if="preview?.eligible">
    <view class="wr-footer">
      <HomeButton
        class="wr-submit"
        :class="{ 'is-disabled': !canAttemptSubmit || submitting }"
        :disabled="!canAttemptSubmit || submitting"
        @click="submit"
      >
        {{ submitLabel }}
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const orderId = ref('')
const itemIndex = ref(0)
const forceUnavailable = ref(false)
const loading = ref(false)
const submitting = ref(false)
const attaching = ref(false)
const bootError = ref('')
const preview = ref(null)
const rating = ref(0)
const content = ref('')
const anonymous = ref(false)
const submitError = ref('')
const submitAttempted = ref(false)
const mediaFiles = ref([])
let localSeq = 0
let dirty = false

const item = computed(() => preview.value?.item || null)
const ratingMax = computed(() => Math.max(1, Math.min(5, Number(preview.value?.rating_max) || 5)))
const contentMax = computed(() => Math.max(0, Number(preview.value?.content_max_length) || 0))
const contentPlaceholder = computed(() => preview.value?.content_placeholder || '分享您的真实购物体验')
const mediaMax = computed(() => Math.max(0, Number(preview.value?.media_max_count) || 0))
const anonymousSupported = computed(() => Boolean(preview.value?.anonymous_supported))
const anonymousLabel = computed(() => preview.value?.anonymous_label || '匿名评价 (如支持)')
const contentLength = computed(() => Array.from(content.value || '').length)
const previewNote = computed(() => {
  if (!preview.value?.preview) return ''
  return preview.value.note || ''
})

const ratingHint = computed(() => {
  if (!rating.value) return '请选择评分'
  return `${rating.value}分`
})

const formReady = computed(() => {
  if (!preview.value?.eligible) return false
  if (preview.value.rating_required && rating.value < 1) return false
  if (preview.value.content_required && !String(content.value || '').trim()) return false
  if (mediaFiles.value.some((file) => file.status === 'uploading')) return false
  return true
})

const canAttemptSubmit = computed(() => formReady.value && !attaching.value)

const submitLabel = computed(() => {
  if (submitting.value) return '提交中…'
  if (submitAttempted.value) return '重新提交'
  return '提交评价'
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/write-review/${key}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || String(url).startsWith('data:') || String(url).startsWith('blob:')) {
    return url
  }
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function markDirty() {
  dirty = true
}

function setRating(value) {
  rating.value = value
  submitError.value = ''
  markDirty()
  syncDebug()
}

function onAnonymousChange(event) {
  anonymous.value = Boolean(event?.detail?.value)
  markDirty()
  syncDebug()
}

function onContentInput() {
  submitError.value = ''
  markDirty()
  syncDebug()
}

async function loadPreview() {
  if (!orderId.value && !forceUnavailable.value) {
    preview.value = null
    bootError.value = '订单编号无效。'
    return
  }
  loading.value = true
  bootError.value = ''
  try {
    if (forceUnavailable.value) {
      preview.value = { eligible: false, can_submit: false, eligibility_message: '评价暂不可用' }
      return
    }
    const [orderPayload, logistics] = await Promise.all([
      consumerApi.orders.detail(orderId.value),
      consumerApi.orders.logistics(orderId.value).catch(() => ({ items: [] })),
    ])
    const order = orderPayload?.record || orderPayload
    const items = Array.isArray(order?.items) ? order.items : []
    const idx = Math.max(0, Math.min(itemIndex.value, Math.max(items.length - 1, 0)))
    const line = items[idx] || null
    const lineId = line?.id ?? line?.order_item_id
    const shipped = Array.isArray(logistics?.items) && logistics.items.length > 0
    const eligible = Boolean(shipped && lineId)
    preview.value = {
      eligible,
      can_submit: eligible,
      policy_confirmed: true,
      anonymous_default: false,
      anonymous_supported: true,
      media_max_count: 0,
      content_max: 2000,
      order_item_id: lineId ? String(lineId) : '',
      item: line
        ? {
            name: line.sku_name_snapshot || line.name || '商品',
            spec_label: line.sku_code || '',
          }
        : null,
      eligibility_message: eligible ? '' : (shipped ? '订单明细不可用' : '订单尚未发货，暂不可评价'),
    }
    if (!dirty) anonymous.value = false
    syncDebug()
  } catch (err) {
    preview.value = null
    bootError.value = err?.status === 404
      ? '订单不存在或无权查看。'
      : (err?.message || '暂时无法核验评价资格。')
  } finally {
    loading.value = false
  }
}

function pickMedia() {
  if (!preview.value?.eligible || attaching.value) return
  const remain = mediaMax.value - mediaFiles.value.length
  if (remain <= 0) {
    toast(mediaMax.value ? `最多添加${mediaMax.value}张图片` : '暂不支持添加图片')
    return
  }

  uni.chooseImage({
    count: remain,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: async (res) => {
      const paths = Array.isArray(res.tempFilePaths) ? res.tempFilePaths : []
      for (const path of paths) {
        await enqueueMedia(path)
      }
    },
    fail: () => toast('未选择图片'),
  })
}

async function enqueueMedia(path) {
  localSeq += 1
  const localId = `local-${localSeq}`
  const file = {
    local_id: localId,
    preview_url: path,
    media_id: '',
    status: 'uploading',
    draft: true,
  }
  mediaFiles.value = mediaFiles.value.concat(file)
  markDirty()
  submitError.value = ''
  await attachOne(file)
}

async function attachOne(file) {
  attaching.value = true
  try {
    const result = await consumerApi.orders.attachWriteReviewMedia(orderId.value, {
      file_name: `review-${file.local_id}.jpg`,
      mime_type: 'image/jpeg',
      size_bytes: 0,
      preview_url: file.preview_url,
    })
    mediaFiles.value = mediaFiles.value.map((item) => (
      item.local_id === file.local_id
        ? {
            ...item,
            media_id: result?.media_id || '',
            preview_url: result?.preview_url || item.preview_url,
            status: result?.media_id ? 'ready' : 'failed',
            draft: Boolean(result?.draft),
          }
        : item
    ))
    // 未开放上传时仍保留本地草稿预览（draft=true），不算正式上传成功
    if (result?.draft) {
      mediaFiles.value = mediaFiles.value.map((item) => (
        item.local_id === file.local_id
          ? { ...item, status: 'ready', draft: true }
          : item
      ))
    }
  } catch (err) {
    mediaFiles.value = mediaFiles.value.map((item) => (
      item.local_id === file.local_id
        ? { ...item, status: 'failed' }
        : item
    ))
    toast(err?.message || '图片添加失败')
  } finally {
    attaching.value = false
    syncDebug()
  }
}

function retryMedia(file) {
  if (!file || file.status !== 'failed') return
  mediaFiles.value = mediaFiles.value.map((item) => (
    item.local_id === file.local_id
      ? { ...item, status: 'uploading' }
      : item
  ))
  attachOne(file)
}

function removeMedia(localId) {
  mediaFiles.value = mediaFiles.value.filter((item) => item.local_id !== localId)
  markDirty()
  syncDebug()
}

function previewMedia(file) {
  const urls = mediaFiles.value
    .map((item) => resolveMedia(item.preview_url))
    .filter(Boolean)
  if (!urls.length) return
  uni.previewImage({
    urls,
    current: resolveMedia(file.preview_url),
  })
}

/** 供视觉验收脚本注入本地草稿图，不伪造成功上传 */
function addDemoMedia(url) {
  if (!url || mediaFiles.value.length >= mediaMax.value) return false
  localSeq += 1
  mediaFiles.value = mediaFiles.value.concat({
    local_id: `local-${localSeq}`,
    preview_url: url,
    media_id: `demo-draft-${localSeq}`,
    status: 'ready',
    draft: true,
  })
  markDirty()
  syncDebug()
  return true
}

async function submit() {
  if (submitting.value || !canAttemptSubmit.value) return
  if (mediaFiles.value.some((file) => file.status === 'failed')) {
    toast('请处理失败的图片后再提交')
    return
  }

  submitting.value = true
  submitError.value = ''
  try {
    const orderItemId = preview.value?.order_item_id
    if (!orderItemId) {
      submitError.value = '缺少可评价的订单明细'
      submitAttempted.value = true
      return
    }
    const text = String(content.value || '').trim()
    const payload = await consumerApi.orders.submitReview(orderId.value, {
      order_item_id: String(orderItemId),
      product_rating: Number(rating.value) || 5,
      service_rating: null,
      review_text: text || null,
      anonymous_flag: anonymousSupported.value ? Boolean(anonymous.value) : false,
    })
    const record = payload?.record || payload

    submitAttempted.value = true

    if (record?.id && record?.moderation_status === 'pending') {
      toast('评价已提交（待审核，不会立即公开）')
      dirty = false
      uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/orders/index' }) })
      return
    }

    submitError.value = '提交未确认，内容已保留，请重试'
  } catch (err) {
    submitAttempted.value = true
    submitError.value = err?.message || '提交失败，内容已保留，请重试'
  } finally {
    submitting.value = false
    syncDebug()
  }
}

function back() {
  const leave = () => {
    uni.navigateBack({
      fail: () => {
        if (orderId.value) {
          uni.redirectTo({
            url: `/pages/order/index?id=${encodeURIComponent(orderId.value)}`,
            fail: () => uni.reLaunch({ url: '/pages/orders/index' }),
          })
        } else {
          uni.reLaunch({ url: '/pages/orders/index' })
        }
      },
    })
  }

  if (!dirty || !preview.value?.eligible) {
    leave()
    return
  }

  uni.showModal({
    title: '放弃评价？',
    content: '当前内容尚未提交，离开后不会保存。',
    confirmText: '离开',
    cancelText: '继续编辑',
    success: (res) => {
      if (res?.confirm) leave()
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__writeReviewDebug = {
    orderId: orderId.value,
    rating: rating.value,
    contentLength: contentLength.value,
    mediaCount: mediaFiles.value.length,
    anonymous: anonymous.value,
    eligible: preview.value?.eligible,
    canSubmit: preview.value?.can_submit,
    policyConfirmed: preview.value?.policy_confirmed,
    submitAttempted: submitAttempted.value,
    submitError: submitError.value,
    formReady: formReady.value,
  }
  window.__writeReviewAddMedia = addDemoMedia
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  orderId.value = query?.order_id == null && query?.id == null
    ? ''
    : String(query.order_id ?? query.id)
  itemIndex.value = Number(query?.item_index || 0) || 0
  forceUnavailable.value = query?.demo === 'boot-error' || query?.unavailable === '1'
  loadPreview()
})

onShow(() => {
  if (!preview.value && !loading.value && orderId.value) loadPreview()
})
</script>

<style scoped src="./write-review-page.css"></style>
