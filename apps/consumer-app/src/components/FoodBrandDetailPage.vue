<template>
  <AppPageLayout class="b16d-page" :show-tab-bar="false" :footer-visible="!!item && !fatalError">
    <template #nav>
      <AppNavBar title="大牌点餐品牌详情" :back-icon="icon('back')" manual-back @back="goBack" />
    </template>

    <view class="b16d-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载品牌详情…" />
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
          <text class="b16d-title">{{ item.name_display || item.name || '品牌名称：暂未提供' }}</text>
        </view>
        <view class="b16d-card">
          <text class="b16d-heading">品牌介绍</text>
          <text class="b16d-text">{{ item.intro_note }}</text>
          <text v-if="item.intro" class="b16d-text">{{ item.intro }}</text>
          <text class="b16d-text">{{ item.missing_note }}</text>
        </view>
        <view class="b16d-card">
          <text class="b16d-heading">{{ item.channel_label || '服务渠道' }}</text>
          <text class="b16d-text">{{ item.channel_value || '暂未确认' }}</text>
          <text class="b16d-text">{{ item.channel_hint }}</text>
        </view>
        <text v-if="previewNote" class="b16d-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view v-if="item" class="b16d-footer">
        <HomeButton
          class="b16d-action is-disabled"
          disabled
          @click="onOrder"
        >{{ item.order_label || '服务暂未开放' }}</HomeButton>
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

const brandId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const forceFail = ref(false)
const forceUnavailable = ref(false)
const forcePartial = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '品牌详情加载失败',
    description: err?.description || '请稍后重试',
    retryable: err?.retryable !== false,
    code: err?.code,
  }
})

function icon(name) {
  return assetUrl(`static/food-brand/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.food.brand(brandId.value, {
      query_failed: forceFail.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      partial: forcePartial.value ? 1 : undefined,
    })
    payload.value = data
  } catch (err) {
    payload.value = {
      query_ok: false,
      error: { title: '品牌详情加载失败', description: err?.message || '请稍后重试', retryable: true },
    }
  } finally {
    bootLoading.value = false
  }
}

function onOrder() {
  uni.showToast({ title: item.value?.order_blocked_reason || '服务暂未开放', icon: 'none' })
}

function goBack() {
  uni.navigateBack({ fail: () => uni.redirectTo({ url: '/pages/food/index' }) })
}

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  brandId.value = String(query?.id || 'fixture-food-burger').trim()
  forceFail.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forcePartial.value = query?.demo === 'partial' || query?.partial === '1'
  reload()
})
</script>

<style scoped src="./b16-detail-page.css"></style>
