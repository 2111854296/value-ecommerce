<template>
  <AppPageLayout class="b16d-page" :show-tab-bar="false" :footer-visible="!!item && !fatalError">
    <template #nav>
      <AppNavBar title="本地生活商家详情" :back-icon="icon('back')" manual-back @back="goBack" />
    </template>

    <view class="b16d-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载商家详情…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon(fatalError.code === 'UNAVAILABLE' ? 'document' : 'error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : ''"
        @action="reload"
      />
      <template v-else-if="item">
        <view class="b16d-card">
          <view class="b16d-media">
            <image class="b16d-media-icon" :src="icon('document')" mode="aspectFit" aria-hidden="true" />
          </view>
          <text class="b16d-title">{{ item.name_display || item.name || '商家名称：暂未提供' }}</text>
          <text class="b16d-status" :class="`is-${item.status_tone || 'unknown'}`">{{ item.status_label }}</text>
          <text class="b16d-text">{{ item.intro_note }}</text>
          <text class="b16d-text">{{ item.missing_note }}</text>
        </view>
        <view class="b16d-card">
          <text class="b16d-heading">服务列表</text>
          <view v-if="!(item.services || []).length" class="b16d-text">暂无已确认服务项目</view>
          <view v-for="svc in item.services || []" :key="svc.id" class="b16d-list-item">
            <text class="b16d-list-title">{{ svc.title }}</text>
            <text class="b16d-text">{{ svc.note }}</text>
            <HomeButton class="b16d-text" @click="openService(svc)">查看服务详情 ›</HomeButton>
          </view>
        </view>
        <text v-if="previewNote" class="b16d-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view v-if="item" class="b16d-footer">
        <HomeButton class="b16d-action is-disabled" disabled @click="onBook">
          {{ item.book_label || '服务暂未开放' }}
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
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { assetUrl } from '../utils/assets.js'

const merchantId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceFail = ref(false)
const forceUnavailable = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '商家详情加载失败',
    description: err?.description || '请稍后重试',
    retryable: err?.retryable !== false,
    code: err?.code,
  }
})

function icon(name) {
  return assetUrl(`static/local-merchant/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    if (hasRealConsumerApi()) {
      // 正式契约无 merchants/{id}；以服务详情投影，不伪造距离与可预约交易。
      const data = await consumerApi.localLife.serviceDetail(merchantId.value)
      const title = data?.title || data?.title_display || '本地服务'
      const distanceNull = data?.distance_m == null
      payload.value = {
        query_ok: true,
        preview: false,
        note: '本地生活公开投影；距离未计算，交易未授权。',
        item: {
          name_display: title,
          name: title,
          status_label: distanceNull ? '距离未计算' : '服务可浏览',
          status_tone: 'unknown',
          intro_note: data?.description || data?.intro_note || '服务介绍以公开投影为准。',
          missing_note: '商家独立详情未交付；当前复用服务 public_id。',
          book_label: data?.action?.label || '暂不可预约',
          book_blocked_reason: data?.action?.blocked_reason || '交易未授权',
          distance_m: null,
          services: [{
            id: data?.public_id || data?.id || merchantId.value,
            title,
            note: data?.category_label || data?.category || '已发布服务',
          }],
        },
      }
    } else {
      const data = await consumerApi.localLife.merchant(merchantId.value, {
        query_failed: forceFail.value ? 1 : undefined,
        unavailable: forceUnavailable.value ? 1 : undefined,
      })
      payload.value = data
    }
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: { title: '商家详情加载失败', description: err?.message || '请稍后重试', retryable: true },
    }
  } finally {
    bootLoading.value = false
  }
}

function openService(svc) {
  const id = svc?.id || merchantId.value
  uni.navigateTo({
    url: `/pages/local-service/index?id=${encodeURIComponent(id)}`,
    fail: () => uni.showToast({ title: '服务详情尚未接通', icon: 'none' }),
  })
}

function onBook() {
  uni.showToast({ title: item.value?.book_blocked_reason || '服务暂未开放', icon: 'none' })
}

function goBack() {
  uni.navigateBack({ fail: () => uni.redirectTo({ url: '/pages/local-life/index' }) })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  merchantId.value = String(query?.id || 'fixture-local-food').trim()
  forceFail.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  reload()
})
</script>

<style scoped src="./b16-detail-page.css"></style>
