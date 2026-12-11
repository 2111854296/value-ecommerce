<template>
  <AppPageLayout
    class="si-page"
    :show-tab-bar="false"
    v-model:scroll-top="scrollTop"
    :body-pad-footer="true"
    :footer-visible="Boolean(store && !fatalError)"
  >
    <template #nav>
      <AppNavBar
        title="店铺信息"
        :back-icon="icon('back')"
        fallback-tab="/pages/store/index"
        :manual-back="Boolean(storeId)"
        @back="goBack"
      />
    </template>

    <view class="si-body">
      <view v-if="bootLoading && !store && !fatalError" class="si-boot">
        正在加载店铺信息…
      </view>

      <AppListState
        v-else-if="fatalError"
        class="si-state"
        :kind="fatalError.login ? 'unauthorized' : 'error'"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon(fatalError.icon || 'alert')"
        :action-label="fatalError.login ? '立即登录' : (fatalError.retryable !== false ? '重新加载' : '')"
        @action="fatalError.login ? goAccount() : reloadAll()"
      />

      <template v-else-if="store">
        <view class="si-card si-profile">
          <view class="si-logo" aria-hidden="true">
            <image
              v-if="store.logo_url"
              class="si-logo-img"
              :src="resolveMedia(store.logo_url)"
              mode="aspectFill"
            />
            <image
              v-else
              class="si-logo-icon"
              :src="icon(store.logo_fallback || 'store')"
              mode="aspectFit"
            />
          </view>
          <view class="si-profile-copy">
            <text class="si-name">{{ store.name || '店铺' }}</text>
            <text class="si-summary">{{ store.summary || '店铺资料' }}</text>
          </view>
        </view>

        <view class="si-card">
          <text class="si-section-title">店铺简介</text>
          <text class="si-intro" :class="{ 'is-empty': !store.intro }">
            {{ store.intro || '暂无店铺简介' }}
          </text>
        </view>

        <view class="si-card">
          <text class="si-section-title">基本信息</text>
          <view class="si-field">
            <text class="si-field-label">店铺名称</text>
            <text class="si-field-value">{{ store.name || '暂未提供' }}</text>
          </view>
          <view class="si-field is-last">
            <text class="si-field-label">经营类目</text>
            <text class="si-field-value" :class="{ 'is-empty': !store.category_name }">
              {{ store.category_name || '暂未提供' }}
            </text>
          </view>
        </view>

        <view class="si-card">
          <text class="si-section-title">公开资质</text>
          <HomeButton
            v-if="qualAvailable"
            class="si-qual-entry"
            aria-label="查看公开资质"
            @click="toggleQualifications"
          >
            <image class="si-qual-icon" :src="icon('certificate')" mode="aspectFit" aria-hidden="true" />
            <text class="si-qual-label">{{ qualEntryLabel }}</text>
            <image class="si-qual-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
          </HomeButton>
          <view v-else class="si-qual-empty">
            <image class="si-qual-icon" :src="icon('certificate')" mode="aspectFit" aria-hidden="true" />
            <text class="si-qual-empty-text">{{ qualEmptyLabel }}</text>
          </view>

          <view v-if="qualExpanded && qualItems.length" class="si-qual-list">
            <view v-for="item in qualItems" :key="item.id" class="si-qual-item">
              <text class="si-qual-item-title">{{ item.title }}</text>
              <text class="si-qual-item-summary">{{ item.summary }}</text>
            </view>
          </view>
        </view>

        <view class="si-notice">
          <image class="si-notice-icon" :src="icon('info')" mode="aspectFit" aria-hidden="true" />
          <text class="si-notice-text">{{ store.notice || '资料以平台实际公开信息为准' }}</text>
        </view>

        <text v-if="previewNote" class="si-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view v-if="store && !fatalError" class="si-footer">
        <HomeButton
          class="si-contact"
          :class="{ 'is-disabled': !contactAvailable }"
          :disabled="contactBusy || !contactAvailable"
          aria-label="联系店铺"
          @click="contactStore"
        >
          {{ contactLabel }}
        </HomeButton>
      </view>
    </template>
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

const storeId = ref('')
const store = ref(null)
const bootLoading = ref(true)
const scrollTop = ref(0)
const previewNote = ref('')
const lastPayload = ref(null)
const restoredOnce = ref(false)
const qualExpanded = ref(false)
const contactBusy = ref(false)
const forcePartial = ref(false)
const forceQueryFailed = ref(false)
const forceUnavailable = ref(false)
const forceUnauthorized = ref(false)

const fatalError = computed(() => {
  const err = lastPayload.value?.error
  if (!err || lastPayload.value?.query_ok === true) return null
  const code = err.code || ''
  return {
    title: err.title || '店铺信息加载失败',
    description: err.description || '请检查网络后重试',
    retryable: err.retryable !== false,
    login: code === 'UNAUTHENTICATED',
    icon: 'alert',
  }
})

const qual = computed(() => store.value?.public_qualifications || null)
const qualItems = computed(() => {
  const items = qual.value?.items
  return Array.isArray(items) ? items.filter((row) => row && row.id && row.title) : []
})
const qualAvailable = computed(() => Boolean(qual.value?.available) && qualItems.value.length > 0)
const qualEntryLabel = computed(() => qual.value?.entry_label || '查看公开资质')
const qualEmptyLabel = computed(() => qual.value?.empty_label || '暂无公开资质')

const contact = computed(() => store.value?.contact || null)
const contactAvailable = computed(() => Boolean(contact.value?.available && contact.value?.path))
const contactLabel = computed(() => contact.value?.label || '联系店铺')

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/store-info/${key}.svg`)
}

function resolveMedia(url) {
  const value = String(url || '').trim()
  if (!value) return ''
  if (/^https?:\/\//i.test(value) || value.startsWith('data:')) return value
  return assetUrl(value.replace(/^\/+/, ''))
}

function applyPayload(data) {
  lastPayload.value = data
  previewNote.value = data?.preview ? (data.note || '') : ''
  if (data?.query_ok === false || !data?.store) {
    store.value = null
    qualExpanded.value = false
    return
  }
  const row = data.store
  store.value = {
    store_id: row.store_id == null ? storeId.value : String(row.store_id),
    name: typeof row.name === 'string' ? row.name : '',
    summary: typeof row.summary === 'string' ? row.summary : '',
    logo_url: typeof row.logo_url === 'string' ? row.logo_url : '',
    logo_fallback: typeof row.logo_fallback === 'string' ? row.logo_fallback : 'store',
    intro: typeof row.intro === 'string' ? row.intro : '',
    category_name: typeof row.category_name === 'string' ? row.category_name : '',
    notice: typeof row.notice === 'string' ? row.notice : '资料以平台实际公开信息为准',
    contact: row.contact && typeof row.contact === 'object' ? row.contact : { available: false },
    public_qualifications: row.public_qualifications && typeof row.public_qualifications === 'object'
      ? row.public_qualifications
      : { available: false, items: [], empty_label: '暂无公开资质' },
  }
}

async function reloadAll() {
  bootLoading.value = true
  qualExpanded.value = false
  try {
    const data = await consumerApi.stores.info(storeId.value, {
      partial: forcePartial.value ? 1 : undefined,
      query_failed: forceQueryFailed.value ? 1 : undefined,
      unavailable: forceUnavailable.value ? 1 : undefined,
      unauthorized: forceUnauthorized.value ? 1 : undefined,
    })
    applyPayload(data)
  } catch (err) {
    const status = Number(err?.status) || 0
    const code = err?.code || ''
    const unauth = status === 401 || code === 'UNAUTHENTICATED'
    lastPayload.value = {
      query_ok: false,
      preview: true,
      note: '静态设计示例 · 非真实店铺资质',
      error: {
        title: unauth ? '请先登录' : '店铺信息加载失败',
        description: unauth
          ? '登录后可查看店铺信息。'
          : (err?.message || '请检查网络后重试'),
        retryable: !unauth,
        code: unauth ? 'UNAUTHENTICATED' : 'QUERY_FAILED',
      },
    }
    store.value = null
  } finally {
    bootLoading.value = false
    syncDebug()
  }
}

function toggleQualifications() {
  if (!qualAvailable.value) {
    toast(qualEmptyLabel.value)
    return
  }
  qualExpanded.value = !qualExpanded.value
  syncDebug()
}

function contactStore() {
  if (contactBusy.value) return
  const entry = contact.value
  if (!entry?.available || !entry?.path) {
    toast(entry?.message || '联系店铺暂不可用')
    return
  }
  contactBusy.value = true
  uni.navigateTo({
    url: entry.path,
    complete: () => {
      contactBusy.value = false
    },
    fail: () => {
      contactBusy.value = false
      toast(entry.message || '私信入口尚未接通')
    },
  })
}

function goBack() {
  if (storeId.value) {
    uni.navigateBack({
      fail: () => {
        uni.redirectTo({
          url: `/pages/store/index?id=${encodeURIComponent(storeId.value)}`,
          fail: () => toast('无法返回店铺首页'),
        })
      },
    })
    return
  }
  uni.navigateBack({ fail: () => toast('无法返回') })
}

function goAccount() {
  uni.navigateTo({
    url: '/pages/account/index',
    fail: () => toast('登录页尚未接通'),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__storeInfoDebug = {
    storeId: storeId.value,
    hasStore: Boolean(store.value),
    qualAvailable: qualAvailable.value,
    qualExpanded: qualExpanded.value,
    contactAvailable: contactAvailable.value,
    scrollTop: scrollTop.value,
  }
  window.__storeInfoActions = {
    reload: () => reloadAll(),
    contact: () => contactStore(),
    toggleQual: () => toggleQualifications(),
  }
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* 二级页无五栏 */ }

  storeId.value = String(query?.id || query?.store_id || '').trim()
  forcePartial.value = query?.demo === 'partial' || query?.partial === '1'
  forceQueryFailed.value = query?.demo === 'error' || query?.query_failed === '1'
  forceUnavailable.value = query?.demo === 'unavailable' || query?.unavailable === '1'
  forceUnauthorized.value = query?.demo === 'unauthorized' || query?.unauthorized === '1'

  if (!storeId.value) {
    bootLoading.value = false
    lastPayload.value = {
      query_ok: false,
      preview: true,
      error: {
        title: '缺少店铺参数',
        description: '请从店铺首页进入店铺信息。',
        retryable: false,
        code: 'MISSING_STORE',
      },
    }
    return
  }

  reloadAll()
})

onShow(() => {
  if (restoredOnce.value) syncDebug()
  restoredOnce.value = true
})
</script>

<style scoped src="./store-info-page.css"></style>
