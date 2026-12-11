<template>
  <AppPageLayout class="fd-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="问题详情"
        :back-icon="icon('back')"
        fallback-tab="/pages/faq/index"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="fd-body">
      <AppListState
        v-if="bootLoading"
        kind="loading"
        title="正在加载问题详情…"
      />

      <AppListState
        v-else-if="fatalError"
        class="fd-state"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回列表'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />

      <template v-else-if="item">
        <view class="fd-card fd-article">
          <view class="fd-article-head">
            <image class="fd-doc" :src="icon('document')" mode="aspectFit" aria-hidden="true" />
            <view class="fd-article-copy">
              <text class="fd-title">{{ item.title }}</text>
              <text v-if="item.subtitle" class="fd-subtitle">{{ item.subtitle }}</text>
            </view>
          </view>
          <view class="fd-body-text">
            <text
              v-for="(para, index) in paragraphs"
              :key="index"
              class="fd-para"
            >{{ para }}</text>
          </view>
        </view>

        <HomeButton
          v-if="supportEntry"
          class="fd-card fd-related"
          :aria-label="supportEntry.title"
          @click="openSupport"
        >
          <view class="fd-related-icon-wrap">
            <image class="fd-related-icon" :src="icon('headset')" mode="aspectFit" aria-hidden="true" />
          </view>
          <view class="fd-related-copy">
            <text class="fd-related-title">{{ supportEntry.title }}</text>
            <text class="fd-related-sub">{{ supportEntry.subtitle }}</text>
          </view>
          <image class="fd-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
        </HomeButton>

        <text v-if="previewNote" class="fd-note">{{ previewNote }}</text>
      </template>
    </view>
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

const faqId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forceLong = ref(false)

const item = computed(() => payload.value?.item || null)
const paragraphs = computed(() => {
  if (Array.isArray(item.value?.paragraphs) && item.value.paragraphs.length) {
    return item.value.paragraphs
  }
  const body = String(item.value?.body || '')
    .replace(/<[^>]*>/g, '')
    .trim()
  return body ? body.split(/\n+/).map((p) => p.trim()).filter(Boolean) : []
})
const supportEntry = computed(() => {
  const s = item.value?.support
  if (!s || s.available === false || !s.path) return null
  return s
})
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '问题详情加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/faq-detail/${key}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.faqs.detail(faqId.value, {
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      long: forceLong.value ? 1 : undefined,
    })
    payload.value = data && typeof data === 'object' ? data : null
    if (typeof window !== 'undefined') {
      window.__faqDetailDebug = {
        id: faqId.value,
        queryOk: data?.query_ok,
        paraCount: paragraphs.value.length,
        preview: data?.preview === true,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非正式客服政策',
      error: {
        title: '问题详情加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function openSupport() {
  const path = supportEntry.value?.path || '/pages/support/index'
  uni.navigateTo({
    url: path,
    fail: () => uni.redirectTo({
      url: path,
      fail: () => toast('无法打开客服中心'),
    }),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => {
      uni.redirectTo({
        url: '/pages/faq/index',
        fail: () => toast('无法返回问题列表'),
      })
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

  faqId.value = String(query?.id || '').trim()
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceLong.value = query?.demo === 'long' || query?.long === '1'

  if (!faqId.value && !forceQueryFailed.value && !forceUnavailable.value) {
    payload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非正式客服政策',
      error: {
        title: '缺少问题编号',
        description: '请从常见问题列表进入。',
        retryable: false,
        code: 'MISSING_ID',
      },
    }
    bootLoading.value = false
    return
  }

  if (!faqId.value) faqId.value = 'faq-001'
  reload()
})
</script>

<style scoped src="./faq-detail-page.css"></style>
