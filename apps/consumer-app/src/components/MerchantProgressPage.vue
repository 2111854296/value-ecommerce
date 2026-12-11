<template>
  <AppPageLayout
    class="mp-page"
    :show-tab-bar="false"
    :footer-visible="!bootLoading && !fatalError"
  >
    <template #nav>
      <AppNavBar
        title="入驻进度"
        :back-icon="icon('back')"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="mp-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载入驻进度…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />
      <template v-else-if="item">
        <view class="mp-card">
          <view class="mp-head">
            <image class="mp-store" :src="icon('store')" mode="aspectFit" aria-hidden="true" />
            <view class="mp-head-copy">
              <text class="mp-shop">{{ item.shop_name_masked }}</text>
              <text class="mp-status" :class="`is-${item.status_tone}`">{{ item.status_label }}</text>
            </view>
          </view>
          <view class="mp-row"><text class="mp-key">申请编号</text><text class="mp-val">{{ item.application_no }}</text></view>
          <view class="mp-row"><text class="mp-key">提交时间</text><text class="mp-val">{{ item.submitted_at_label }}</text></view>
          <text class="mp-privacy">身份与证照原文不在此展示</text>
        </view>

        <view class="mp-card">
          <text class="mp-heading">资料摘要</text>
          <view v-for="(row, i) in item.materials_summary || []" :key="i" class="mp-row">
            <text class="mp-key">{{ row.label }}</text>
            <text class="mp-val">{{ row.value }}</text>
          </view>
        </view>

        <view class="mp-card">
          <text class="mp-heading">审核进度</text>
          <view
            v-for="(node, index) in item.timeline || []"
            :key="node.id || index"
            class="mp-node"
            :class="{ 'is-done': node.done }"
          >
            <view class="mp-dot" />
            <text class="mp-node-title">{{ node.title }}</text>
            <text v-if="node.description" class="mp-node-desc">{{ node.description }}</text>
            <text v-if="node.time" class="mp-node-time">{{ node.time }}</text>
          </view>
        </view>

        <view class="mp-card mp-notice">
          <image class="mp-notice-icon" :src="icon('document')" mode="aspectFit" aria-hidden="true" />
          <text class="mp-notice-text">{{ item.notice }}</text>
        </view>

        <text v-if="previewNote" class="mp-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="mp-footer">
        <HomeButton class="mp-footer-btn" @click="doAction">
          {{ item?.action?.label || '返回入驻说明' }}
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

const appId = ref('app-001')
const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const demoMode = ref('')

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '入驻进度加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})

function icon(name) {
  return assetUrl(`static/merchant-progress/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.merchantApplications.progress(appId.value, {
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      demo: demoMode.value || undefined,
    })
    payload.value = data
    if (typeof window !== 'undefined') {
      window.__merchantProgressDebug = {
        id: appId.value,
        queryOk: data?.query_ok,
        status: data?.item?.status,
        identityRedacted: data?.item?.identity_redacted === true,
        timeline: Array.isArray(data?.item?.timeline) ? data.item.timeline.length : 0,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      preview: true,
      error: {
        title: '入驻进度加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function doAction() {
  const path = item.value?.action?.path || '/pages/merchant-join/index'
  uni.navigateTo({
    url: path,
    fail: () => uni.redirectTo({ url: path, fail: () => toast('无法打开入驻说明') }),
  })
}

function goBack() {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/merchant-join/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  appId.value = String(query?.id || 'app-001').trim() || 'app-001'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  if (query?.demo === 'partial' || query?.demo === 'processing') demoMode.value = query.demo
  reload()
})
</script>

<style scoped src="./merchant-progress-page.css"></style>
