<template>
  <AppPageLayout
    class="fb-page"
    :show-tab-bar="false"
    adapt-keyboard
    :footer-visible="!bootLoading && !bootError"
    :scroll-into-view="scrollIntoView"
  >
    <template #nav>
      <AppNavBar
        title="意见反馈"
        :back-icon="icon('back')"
        fallback-tab="/pages/support/index"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="fb-body">
      <AppListState
        v-if="bootLoading"
        kind="loading"
        title="正在准备反馈表单…"
      />

      <AppListState
        v-else-if="bootError"
        kind="error"
        :title="bootError.title"
        :description="bootError.description"
        :icon-src="icon('error')"
        action-label="重新加载"
        @action="loadMeta"
      />

      <template v-else>
        <view class="fb-card">
          <text class="fb-heading">反馈类型</text>
          <view class="fb-types" role="radiogroup" aria-label="反馈类型">
            <HomeButton
              v-for="type in types"
              :key="type.key"
              class="fb-type"
              :class="{ 'is-active': formType === type.key }"
              role="radio"
              :aria-checked="formType === type.key"
              @click="formType = type.key"
            >
              {{ type.label }}
            </HomeButton>
          </view>
        </view>

        <view class="fb-card" id="fb-content">
          <view class="fb-heading-row">
            <text class="fb-heading"><text class="fb-req">*</text>反馈内容</text>
            <text class="fb-counter">{{ contentCount }} / {{ contentMax }}</text>
          </view>
          <textarea
            class="fb-textarea"
            :value="formContent"
            :maxlength="contentMax"
            :placeholder="`请描述您的问题或建议（至少 ${contentMin} 字）`"
            placeholder-class="fb-placeholder"
            @input="onContentInput"
            @focus="focusField('fb-content')"
          />
          <text v-if="fieldError" class="fb-field-error" role="alert">{{ fieldError }}</text>
        </view>

        <view class="fb-card" id="fb-contact">
          <view class="fb-heading-row">
            <text class="fb-heading">联系方式（选填）</text>
            <text class="fb-counter">{{ contactCount }} / {{ contactMax }}</text>
          </view>
          <input
            class="fb-input"
            :value="formContact"
            :maxlength="contactMax"
            placeholder="手机号或邮箱，便于回访"
            placeholder-class="fb-placeholder"
            @input="onContactInput"
            @focus="focusField('fb-contact')"
          />
        </view>

        <text class="fb-tip">{{ tip }}</text>

        <HomeButton
          class="fb-card fb-records-link"
          aria-label="我的反馈记录"
          @click="openRecords"
        >
          <view class="fb-records-icon-wrap">
            <image class="fb-records-icon" :src="icon('document')" mode="aspectFit" aria-hidden="true" />
          </view>
          <view class="fb-records-copy">
            <text class="fb-records-title">{{ recordsLabel }}</text>
            <text class="fb-records-sub">查看处理进度</text>
          </view>
          <image class="fb-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
        </HomeButton>

        <view v-if="submitError" class="fb-submit-error" role="alert">
          <image class="fb-submit-error-icon" :src="icon('error')" mode="aspectFit" aria-hidden="true" />
          <view class="fb-submit-error-copy">
            <text class="fb-submit-error-title">{{ submitError.title }}</text>
            <text class="fb-submit-error-desc">{{ submitError.description }}</text>
          </view>
        </view>

        <text v-if="previewNote" class="fb-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="fb-footer">
        <HomeButton
          class="fb-submit"
          :disabled="submitting"
          :aria-disabled="submitting ? 'true' : 'false'"
          @click="submit"
        >
          {{ submitting ? '提交中…' : submitLabel }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const bootLoading = ref(true)
const bootError = ref(null)
const meta = ref(null)
const formType = ref('product')
const formContent = ref('')
const formContact = ref('')
const fieldError = ref('')
const submitError = ref(null)
const submitting = ref(false)
const scrollIntoView = ref('')
const forceUnavailable = ref(false)

const types = computed(() => (Array.isArray(meta.value?.types) && meta.value.types.length
  ? meta.value.types
  : [
      { key: 'product', label: '功能建议' },
      { key: 'bug', label: '问题反馈' },
      { key: 'service', label: '服务体验' },
      { key: 'other', label: '其他' },
    ]))
const contentMin = computed(() => Number(meta.value?.content_min) || 5)
const contentMax = computed(() => Number(meta.value?.content_max) || 500)
const contactMax = computed(() => Number(meta.value?.contact_max) || 40)
const contentCount = computed(() => formContent.value.length)
const contactCount = computed(() => formContact.value.length)
const tip = computed(() => meta.value?.tip || '请勿填写密码、完整证件号等敏感信息。')
const submitLabel = computed(() => meta.value?.submit_label || '提交反馈')
const recordsLabel = computed(() => meta.value?.records_label || '我的反馈')
const previewNote = computed(() => (meta.value?.preview ? (meta.value.note || '') : ''))

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/feedback/${key}.svg`)
}

function onContentInput(event) {
  formContent.value = String(event?.detail?.value ?? event?.target?.value ?? '')
  if (fieldError.value) fieldError.value = ''
}

function onContactInput(event) {
  formContact.value = String(event?.detail?.value ?? event?.target?.value ?? '')
}

function focusField(id) {
  scrollIntoView.value = ''
  setTimeout(() => {
    scrollIntoView.value = id
  }, 40)
}

async function loadMeta() {
  bootLoading.value = true
  bootError.value = null
  try {
    const data = await consumerApi.feedback.meta({
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    if (!data || data.contract_ready === false) {
      bootError.value = data?.error || {
        title: '意见反馈服务尚未接入',
        description: '表单接口未开放，暂不可提交。',
      }
      meta.value = data
      return
    }
    meta.value = data
    if (types.value.length && !types.value.some((t) => t.key === formType.value)) {
      formType.value = types.value[0].key
    }
  } catch (err) {
    bootError.value = {
      title: '反馈表单加载失败',
      description: err?.message || '请检查网络后重试',
    }
  } finally {
    bootLoading.value = false
  }
}

function validate() {
  const content = formContent.value.trim()
  if (content.length < contentMin.value) {
    fieldError.value = `请至少填写 ${contentMin.value} 个字`
    focusField('fb-content')
    return false
  }
  if (content.length > contentMax.value) {
    fieldError.value = `最多 ${contentMax.value} 字`
    focusField('fb-content')
    return false
  }
  if (formContact.value.trim().length > contactMax.value) {
    fieldError.value = `联系方式最多 ${contactMax.value} 字`
    focusField('fb-contact')
    return false
  }
  fieldError.value = ''
  return true
}

async function submit() {
  if (submitting.value) return
  submitError.value = null
  if (!validate()) return

  submitting.value = true
  try {
    const result = await consumerApi.feedback.submit({
      type: formType.value,
      content: formContent.value.trim(),
      contact: formContact.value.trim(),
      images: [],
    })

    if (!result?.ok) {
      submitError.value = result?.error || {
        title: '提交失败',
        description: '已保留输入内容，请稍后重试',
      }
      return
    }

    // 预览写入：confirmed=false，禁止冒充正式提交成功
    const confirmed = result.confirmed === true
    const title = confirmed
      ? (result.message || '提交成功')
      : (result.message || '预览已记录，非正式提交成功')
    toast(title)

    const next = result.detail_path || result.records_path || '/pages/feedback-records/index'
    setTimeout(() => {
      uni.navigateTo({
        url: next,
        fail: () => {
          uni.redirectTo({
            url: result.records_path || '/pages/feedback-records/index',
            fail: () => {},
          })
        },
      })
    }, 400)
  } catch (err) {
    submitError.value = {
      title: '提交失败',
      description: err?.message || '已保留输入内容，请稍后重试',
    }
  } finally {
    submitting.value = false
  }
}

function openRecords() {
  const path = meta.value?.records_path || '/pages/feedback-records/index'
  uni.navigateTo({
    url: path,
    fail: () => toast('无法打开反馈记录'),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: '/pages/support/index',
        fail: () => toast('无法返回客服中心'),
      })
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none', duration: 2200 })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  if (query?.demo === 'validation') {
    formContent.value = '短'
  }
  loadMeta()
})
</script>

<style scoped src="./feedback-submit-page.css"></style>
