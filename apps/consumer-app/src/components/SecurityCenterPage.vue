<template>
  <AppPageLayout class="sec-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="账户与安全"
        :back-icon="icon('back')"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="sec-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载安全状态…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('info')"
        action-label="重新加载"
        @action="reload"
      />
      <template v-else-if="item">
        <view class="sec-card">
          <HomeButton
            v-for="row in rows"
            :key="row.id"
            class="sec-row"
            @click="openRow(row)"
          >
            <view class="sec-icon-wrap">
              <image class="sec-icon" :src="icon(row.icon)" mode="aspectFit" aria-hidden="true" />
            </view>
            <view class="sec-copy">
              <text class="sec-title">{{ row.label }}</text>
              <text class="sec-status" :class="`is-${row.status_tone}`">{{ row.status_label }}</text>
            </view>
            <image class="sec-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
          </HomeButton>
        </view>
        <text v-if="previewNote" class="sec-note">{{ previewNote }}</text>
      </template>
    </view>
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

const bootLoading = ref(true)
const payload = ref(null)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '安全中心加载失败',
    description: err?.description || '请检查网络后重试',
  }
})

const rows = computed(() => {
  if (!item.value) return []
  return [
    {
      id: 'password',
      icon: 'lock',
      label: item.value.password?.label || '登录密码',
      status_label: item.value.password?.status_label || '待确认',
      status_tone: item.value.password?.status_tone || 'unknown',
      path: item.value.password?.path,
      available: item.value.password?.available !== false,
    },
    {
      id: 'phone',
      icon: 'shield',
      label: item.value.phone?.label || '绑定手机号',
      status_label: item.value.phone?.status_label || '待确认',
      status_tone: item.value.phone?.status_tone || 'unknown',
      path: item.value.phone?.path,
      available: item.value.phone?.available !== false,
    },
    {
      id: 'delete',
      icon: 'info',
      label: item.value.delete_account?.label || '账号注销',
      status_label: item.value.delete_account?.status_label || '待确认',
      status_tone: item.value.delete_account?.status_tone || 'blocked',
      path: item.value.delete_account?.path,
      available: item.value.delete_account?.available !== false,
    },
  ]
})

function icon(name) {
  return assetUrl(`static/security/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.accountSecurity.center({
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
    })
    payload.value = data
    if (typeof window !== 'undefined') {
      window.__securityCenterDebug = {
        queryOk: data?.query_ok,
        rowCount: rows.value.length,
        preview: data?.preview === true,
      }
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: {
        title: '安全中心加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: true,
      },
    }
  } finally {
    bootLoading.value = false
  }
}

function openRow(row) {
  if (!row?.available || !row?.path) {
    toast(row?.status_label || '入口尚未接入')
    return
  }
  uni.navigateTo({
    url: row.path,
    fail: () => toast('页面尚未接通'),
  })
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
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  reload()
})

onShow(() => {
  if (!bootLoading.value && payload.value) reload()
})
</script>

<style scoped src="./security-center-page.css"></style>
