<template>
  <AppPageLayout class="as-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="申请售后"
        manual-back
        :back-icon="assetUrl('static/after/back.svg')"
        @back="back"
      />
    </template>

    <view class="as-body">
        <view v-if="loading" class="as-state">正在核验售后资格…</view>
        <view v-else-if="error" class="as-state">
          <text>{{ error }}</text>
          <HomeButton class="as-retry" @click="loadPreview">重试</HomeButton>
        </view>
        <template v-else-if="preview">
          <view v-if="!preview.eligible" class="as-state">
            <text>{{ preview.eligibility_message || '当前订单暂不可申请售后' }}</text>
          </view>
          <template v-else>
            <view class="as-product">
              <image
                class="as-product-image"
                :src="resolveCover(item?.cover_url)"
                mode="aspectFill"
              />
              <view class="as-product-info">
                <text class="as-product-title">{{ item?.name || '商品' }}</text>
                <text class="as-product-spec">{{ item?.spec_label || '规格待确认' }}</text>
                <view class="as-product-bottom">
                  <text class="as-product-price">{{ itemPrice }}</text>
                  <text class="as-product-qty">×{{ item?.quantity || 1 }}</text>
                </view>
              </view>
            </view>

            <view class="as-section as-types-section">
              <text class="as-label">售后类型</text>
              <view class="as-types">
                <HomeButton
                  v-for="type in types"
                  :key="type.id"
                  class="as-type"
                  :class="{ active: selectedTypeId === type.id }"
                  @click="selectType(type.id)"
                >
                  <image
                    class="as-radio"
                    :src="assetUrl(selectedTypeId === type.id ? 'static/after/radio-on.svg' : 'static/after/radio-off.svg')"
                    mode="aspectFit"
                  />
                  <text class="as-type-label">{{ type.label }}</text>
                </HomeButton>
              </view>
            </view>

            <HomeButton class="as-reason" @click="openReasonPicker">
              <text class="as-label">问题原因</text>
              <view class="as-reason-value">
                <text :class="{ 'is-placeholder': !selectedReasonLabel }">
                  {{ selectedReasonLabel || '请选择问题原因' }}
                </text>
                <image
                  class="as-chevron"
                  :src="assetUrl('static/after/chevron.svg')"
                  mode="aspectFit"
                />
              </view>
            </HomeButton>

            <view class="as-section as-desc-section">
              <text class="as-label">问题描述</text>
              <view class="as-textarea-wrap">
                <textarea
                  v-model="description"
                  class="as-textarea"
                  :maxlength="descriptionMax"
                  :placeholder="descriptionPlaceholder"
                  :show-confirm-bar="false"
                  :adjust-position="true"
                  :cursor-spacing="120"
                />
                <text class="as-count">{{ description.length }}/{{ descriptionMax }}</text>
              </view>
            </view>

            <view class="as-section as-upload-section">
              <view class="as-upload-head">
                <text class="as-label">上传凭证</text>
                <text class="as-upload-hint">（最多{{ evidenceMax }}张）</text>
              </view>
              <view class="as-upload-grid">
                <view
                  v-for="file in evidenceFiles"
                  :key="file.local_id"
                  class="as-upload-tile as-upload-preview"
                >
                  <image
                    class="as-upload-image"
                    :src="file.preview_url"
                    mode="aspectFill"
                    @click="previewEvidence(file)"
                  />
                  <HomeButton
                    class="as-upload-remove"
                    aria-label="删除凭证"
                    @click="removeEvidence(file.local_id)"
                  >
                    ×
                  </HomeButton>
                  <view v-if="file.status === 'uploading'" class="as-upload-mask">上传中</view>
                  <view v-else-if="file.status === 'failed'" class="as-upload-mask is-fail" @click="retryEvidence(file)">
                    重试
                  </view>
                </view>
                <HomeButton
                  v-if="evidenceFiles.length < evidenceMax"
                  class="as-upload-tile as-upload-add"
                  aria-label="上传凭证"
                  :disabled="uploading"
                  @click="pickEvidence"
                >
                  <image
                    class="as-camera"
                    :src="assetUrl('static/after/camera.svg')"
                    mode="aspectFit"
                  />
                </HomeButton>
              </view>
            </view>

            <view v-if="previewNote" class="as-note">{{ previewNote }}</view>
          </template>
        </template>
    </view>

    <template v-if="preview?.eligible" #footer>
    <view class="as-footer">
      <HomeButton
        class="as-submit"
        :class="{ 'is-disabled': submitting }"
        :disabled="submitting"
        @click="submit"
      >
        {{ submitting ? '提交中…' : '提交申请' }}
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const orderId = ref('')
const loading = ref(false)
const submitting = ref(false)
const uploading = ref(false)
const error = ref('')
const preview = ref(null)
const selectedTypeId = ref('')
const selectedReasonId = ref('')
const description = ref('')
const evidenceFiles = ref([])
let localSeq = 0

const item = computed(() => preview.value?.item || null)
const types = computed(() => (Array.isArray(preview.value?.types) ? preview.value.types : []))
const reasons = computed(() => (Array.isArray(preview.value?.reasons) ? preview.value.reasons : []))
const descriptionMax = computed(() => Number(preview.value?.description_max_length) || 0)
const evidenceMax = computed(() => Number(preview.value?.evidence_max_count) || 0)
const descriptionPlaceholder = '请详细描述遇到的问题...'
const previewNote = computed(() => {
  if (!preview.value?.preview) return ''
  return preview.value.note || ''
})

const itemPrice = computed(() => {
  if (item.value?.display_price) return item.value.display_price
  return formatPrice(item.value?.unit_price)
})

const selectedReasonLabel = computed(() => {
  const found = reasons.value.find((item) => item.id === selectedReasonId.value)
  return found?.label || ''
})

onLoad((query) => {
  orderId.value = query?.id == null ? '' : String(query.id)
  loadPreview()
})

onShow(() => {
  // 选图返回时保留表单；仅首次/无数据时补拉预览
  if (!preview.value && !loading.value && orderId.value) loadPreview()
})

function formatPrice(value) {
  if (value == null || value === '') return '¥ —'
  const num = Number(value)
  if (Number.isFinite(num)) return `¥${num.toFixed(2)}`
  const text = String(value)
  return text.startsWith('¥') ? text : `¥${text}`
}

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:') || url.startsWith('blob:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

async function loadPreview() {
  if (!orderId.value) {
    preview.value = null
    error.value = '订单编号无效。'
    return
  }
  loading.value = true
  error.value = ''
  try {
    const [orderPayload, logistics] = await Promise.all([
      consumerApi.orders.detail(orderId.value),
      consumerApi.orders.logistics(orderId.value).catch(() => ({ items: [] })),
    ])
    const order = orderPayload?.record || orderPayload
    const items = Array.isArray(order?.items) ? order.items : []
    const shipped = Array.isArray(logistics?.items) && logistics.items.length > 0
    const line = items[0] || null
    const lineId = line?.id ?? line?.order_item_id
    const eligible = Boolean(shipped && lineId)
    preview.value = {
      eligible,
      eligibility_message: eligible ? '' : (shipped ? '订单明细不可用' : '订单尚未发货，暂不可申请售后'),
      item: line
        ? {
            id: String(lineId),
            name: line.sku_name_snapshot || line.name || '商品',
            spec_label: line.sku_code || '',
            cover_url: '',
            quantity: line.quantity || 1,
            price: line.unit_price || line.line_amount || '',
          }
        : null,
      types: [{ id: 'refund', label: '仅退款' }],
      default_type_id: 'refund',
      reasons: [
        { id: 'quality', label: '质量问题' },
        { id: 'wrong_item', label: '发错商品' },
        { id: 'not_as_described', label: '与描述不符' },
        { id: 'other', label: '其他原因' },
      ],
      description_max: 500,
      evidence_max_count: 0,
      policy_confirmed: true,
    }
    selectedTypeId.value = 'refund'
    if (!selectedReasonId.value) selectedReasonId.value = 'quality'
  } catch (err) {
    preview.value = null
    error.value = err?.status === 404
      ? '订单不存在或无权查看。'
      : (err?.message || '暂时无法核验售后资格。')
  } finally {
    loading.value = false
  }
}

function selectType(typeId) {
  selectedTypeId.value = typeId
}

function openReasonPicker() {
  const list = reasons.value
  if (!list.length) {
    toast('问题原因列表暂不可用')
    return
  }
  uni.showActionSheet({
    itemList: list.map((item) => item.label),
    success: (res) => {
      const picked = list[res.tapIndex]
      if (picked) selectedReasonId.value = picked.id
    },
  })
}

function pickEvidence() {
  if (!preview.value?.eligible || uploading.value) return
  const remain = evidenceMax.value - evidenceFiles.value.length
  if (remain <= 0) {
    toast(`最多上传${evidenceMax.value}张凭证`)
    return
  }

  uni.chooseImage({
    count: remain,
    sizeType: ['compressed'],
    sourceType: ['album', 'camera'],
    success: async (res) => {
      const paths = Array.isArray(res.tempFilePaths) ? res.tempFilePaths : []
      for (const path of paths) {
        await enqueueEvidence(path)
      }
    },
    fail: () => toast('未选择图片'),
  })
}

async function enqueueEvidence(path) {
  localSeq += 1
  const localId = `local-${localSeq}`
  const file = {
    local_id: localId,
    preview_url: path,
    evidence_id: '',
    status: 'uploading',
  }
  evidenceFiles.value = evidenceFiles.value.concat(file)
  await uploadOne(file)
}

async function uploadOne(file) {
  uploading.value = true
  try {
    const result = await consumerApi.orders.uploadAfterSalesEvidence(orderId.value, {
      file_name: `evidence-${file.local_id}.jpg`,
      mime_type: 'image/jpeg',
      size_bytes: 0,
      preview_url: file.preview_url,
    })
    if (!result?.evidence_id) {
      throw new Error('凭证上传未返回编号')
    }
    evidenceFiles.value = evidenceFiles.value.map((item) => (
      item.local_id === file.local_id
        ? {
            ...item,
            evidence_id: result.evidence_id,
            status: 'ready',
            preview_url: result.preview_url || item.preview_url,
          }
        : item
    ))
  } catch (err) {
    evidenceFiles.value = evidenceFiles.value.map((item) => (
      item.local_id === file.local_id
        ? { ...item, status: 'failed' }
        : item
    ))
    toast(err?.message || '凭证上传失败')
  } finally {
    uploading.value = false
  }
}

function retryEvidence(file) {
  if (!file || file.status !== 'failed') return
  evidenceFiles.value = evidenceFiles.value.map((item) => (
    item.local_id === file.local_id
      ? { ...item, status: 'uploading' }
      : item
  ))
  uploadOne(file)
}

function removeEvidence(localId) {
  evidenceFiles.value = evidenceFiles.value.filter((item) => item.local_id !== localId)
}

function previewEvidence(file) {
  const urls = evidenceFiles.value.map((item) => item.preview_url).filter(Boolean)
  if (!urls.length) return
  uni.previewImage({
    urls,
    current: file.preview_url,
  })
}

async function submit() {
  if (submitting.value || !preview.value?.eligible) return
  if (!selectedTypeId.value) {
    toast('请选择售后类型')
    return
  }
  if (!selectedReasonId.value) {
    toast('请选择问题原因')
    return
  }
  if (evidenceFiles.value.some((item) => item.status === 'uploading')) {
    toast('凭证上传中，请稍候')
    return
  }
  if (evidenceFiles.value.some((item) => item.status === 'failed')) {
    toast('请处理失败的凭证后再提交')
    return
  }

  submitting.value = true
  try {
    const evidenceIds = evidenceFiles.value
      .filter((item) => item.evidence_id)
      .map((item) => item.evidence_id)

    const orderItemId = preview.value?.item?.id
    if (!orderItemId) {
      toast('缺少可申请的订单明细')
      return
    }
    const payload = await consumerApi.orders.submitRefundRequest(orderId.value, {
      idempotency_key: `as-${Date.now()}`,
      reason_code: selectedReasonId.value || 'other',
      buyer_explanation: description.value.trim() || null,
      items: [{ order_item_id: String(orderItemId) }],
    })
    const record = payload?.record || payload

    if (record?.id && record?.state === 'submitted') {
      toast('售后申请已提交（待审核，不等于退款到账）')
      uni.redirectTo({
        url: `/pages/after-sales-progress/index?order_id=${encodeURIComponent(orderId.value)}&refund_id=${encodeURIComponent(record.id)}&state=${encodeURIComponent(record.state || '')}`,
        fail: () => uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/after-sales-records/index' }) }),
      })
      return
    }

    toast('申请未确认，请稍后重试')
  } catch (err) {
    toast(err?.message || '提交失败，请重试')
  } finally {
    submitting.value = false
  }
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/order/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./after-sales-page.css"></style>
