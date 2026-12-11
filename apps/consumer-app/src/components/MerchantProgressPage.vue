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
import { buildMerchantProgressFromOnboarding } from '../utils/merchant-onboarding-map.js'

const appId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const demoMode = ref('')

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : (payload.value?.note || '')))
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

async function loadFromOnboardingMe() {
  const data = await consumerApi.merchantOnboarding.me({
    page: 1,
    page_size: 20,
    sort: 'newest',
  })
  const items = Array.isArray(data?.items) ? data.items : []
  if (!items.length) {
    return {
      query_ok: false,
      preview: false,
      error: {
        title: '暂无已提交的入驻申请',
        description: '仅展示本人已提交、非 draft 的申请记录；申请提交仍待正式接口。',
        retryable: false,
      },
    }
  }
  const wanted = appId.value
  const raw = wanted
    ? (items.find((row) => String(row?.id) === wanted) || null)
    : items[0]
  if (!raw) {
    return {
      query_ok: false,
      preview: false,
      error: {
        title: '未找到对应申请',
        description: '请从入驻说明重新进入，或查看本人最新申请。',
        retryable: true,
      },
    }
  }
  if (!appId.value) appId.value = String(raw.id)
  return buildMerchantProgressFromOnboarding(raw)
}

async function loadFixtureProgress() {
  const id = appId.value || demoMode.value || 'app-001'
  return consumerApi.merchantApplications.progress(id, {
    query_failed: forceQueryFailed.value ? 1 : undefined,
    unavailable: forceUnavailable.value ? 1 : undefined,
    demo: demoMode.value || undefined,
  })
}

async function reload() {
  bootLoading.value = true
  try {
    if (forceQueryFailed.value || forceUnavailable.value || demoMode.value) {
      payload.value = await loadFixtureProgress()
    } else {
      try {
        payload.value = await loadFromOnboardingMe()
      } catch (primaryErr) {
        if (primaryErr?.status === 401) {
          payload.value = {
            query_ok: false,
            preview: true,
            error: {
              title: '请先登录',
              description: '登录后可查看本人已提交的入驻申请进度。',
              retryable: false,
            },
          }
        } else {
          // 本地无后端时回退 B14 fixture，保证客户可浏览页面
          try {
            payload.value = await loadFixtureProgress()
          } catch {
            payload.value = {
              query_ok: false,
              preview: true,
              error: {
                title: '入驻进度加载失败',
                description: primaryErr?.message || '请检查网络后重试',
                retryable: true,
              },
            }
          }
        }
      }
    }
    if (typeof window !== 'undefined') {
      window.__merchantProgressDebug = {
        id: appId.value,
        queryOk: payload.value?.query_ok,
        status: payload.value?.item?.status,
        identityRedacted: payload.value?.item?.identity_redacted === true,
        timeline: Array.isArray(payload.value?.item?.timeline) ? payload.value.item.timeline.length : 0,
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
  appId.value = String(query?.id || '').trim()
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  if (query?.demo === 'partial' || query?.demo === 'processing') demoMode.value = query.demo
  reload()
})
</script>

<style scoped src="./merchant-progress-page.css"></style>
