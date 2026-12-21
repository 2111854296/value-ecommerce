<template>
  <AppPageLayout class="about-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar title="关于我们" :back-icon="icon('back')" manual-back @back="goBack" />
    </template>

    <view class="about-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('info')"
        action-label="重新加载"
        @action="reload"
      />
      <view v-else class="about-card">
        <image class="about-logo" :src="icon('logo')" mode="aspectFit" aria-hidden="true" />
        <text class="about-name">{{ item.app_name || '价值电商' }}</text>
        <text class="about-version">版本 {{ item.version || item.version_name || '—' }}</text>
        <text v-if="item.build || item.version_code" class="about-build">构建 {{ item.build || item.version_code }}</text>
        <text class="about-desc">{{ item.description || item.notice || '本地生活与到店消费服务。' }}</text>

        <view class="about-links">
          <HomeButton class="about-link" @click="openDoc('agreement')">
            <text>用户协议</text>
            <image class="about-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
          </HomeButton>
          <HomeButton class="about-link" @click="openDoc('privacy')">
            <text>隐私政策</text>
            <image class="about-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
          </HomeButton>
        </view>
        <text v-if="item.copyright" class="about-copy">{{ item.copyright }}</text>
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
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const bootLoading = ref(true)
const payload = ref(null)
const forceFail = ref(false)

const item = computed(() => payload.value?.item || {})
const fatalError = computed(() => {
  if (payload.value?.query_ok === false) {
    return {
      title: payload.value?.error?.title || '关于页加载失败',
      description: payload.value?.error?.description || '请稍后重试',
    }
  }
  return null
})

function icon(name) {
  return assetUrl(`static/about/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.accountSecurity.about({ query_failed: forceFail.value ? 1 : undefined })
    payload.value = data
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: { title: '关于页加载失败', description: err?.message || '请稍后重试', retryable: true },
    }
  } finally {
    bootLoading.value = false
  }
}

function openDoc(kind) {
  const url = kind === 'privacy' ? '/pages/privacy/index' : '/pages/agreement/index'
  uni.navigateTo({ url, fail: () => toast('页面尚未接通') })
}

function goBack() {
  uni.navigateBack({
    fail: () => uni.redirectTo({ url: '/pages/settings/index' }),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  forceFail.value = query?.demo === 'error' || query?.query_failed === '1'
  reload()
})
</script>

<style scoped src="./about-page.css"></style>
