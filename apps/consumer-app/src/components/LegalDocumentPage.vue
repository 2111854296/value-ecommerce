<template>
  <AppPageLayout class="legal-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar :title="navTitle" :back-icon="icon('back')" manual-back @back="goBack" />
    </template>

    <view class="legal-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载文档…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('info')"
        action-label="重新加载"
        @action="reload"
      />
      <view v-else class="legal-card">
        <text class="legal-title">{{ doc.title || navTitle }}</text>
        <text v-if="doc.version" class="legal-meta">版本 {{ doc.version }}</text>
        <text v-if="doc.updated_at" class="legal-meta">更新于 {{ doc.updated_at }}</text>

        <view v-if="!doc.published" class="legal-empty">
          <image class="legal-empty-icon" :src="icon('info')" mode="aspectFit" aria-hidden="true" />
          <text class="legal-empty-title">正式文本尚未发布</text>
          <text class="legal-empty-desc">{{ doc.empty_message || doc.unavailable_reason || '请等待法务审核通过的正式版本，当前不展示自行编造的正文。' }}</text>
        </view>
        <view v-else class="legal-content">
          <text
            v-for="(para, idx) in paragraphs"
            :key="idx"
            class="legal-para"
          >{{ para }}</text>
        </view>
      </view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const props = defineProps({
  docType: { type: String, required: true },
  assetDir: { type: String, required: true },
  fallbackTitle: { type: String, required: true },
  fallbackPath: { type: String, default: '/pages/account/index' },
})

const bootLoading = ref(true)
const payload = ref(null)
const forceFail = ref(false)

const doc = computed(() => payload.value?.item || payload.value || {})
const navTitle = computed(() => doc.value?.title || props.fallbackTitle)
const paragraphs = computed(() => {
  const body = doc.value?.body
  if (Array.isArray(body)) return body.filter(Boolean)
  if (typeof body === 'string' && body.trim()) {
    return body.split(/\n+/).map((s) => s.trim()).filter(Boolean)
  }
  return []
})
const fatalError = computed(() => {
  if (payload.value?.query_ok === false) {
    return {
      title: payload.value?.error?.title || '文档加载失败',
      description: payload.value?.error?.description || '请稍后重试',
    }
  }
  return null
})

function icon(name) {
  const safe = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/${props.assetDir}/${safe}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const fetcher = props.docType === 'privacy'
      ? consumerApi.accountSecurity.privacy
      : consumerApi.accountSecurity.agreement
    const data = await fetcher({ query_failed: forceFail.value ? 1 : undefined })
    payload.value = data
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: { title: '文档加载失败', description: err?.message || '请稍后重试', retryable: true },
    }
  } finally {
    bootLoading.value = false
  }
}

function goBack() {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: props.fallbackPath }),
  })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  forceFail.value = query?.demo === 'error' || query?.query_failed === '1'
  reload()
})
</script>

<style scoped src="./legal-document-page.css"></style>
