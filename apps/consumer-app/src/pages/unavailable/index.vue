<template>
  <AppPageLayout class="gs-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        :title="preset.navTitle"
        manual-back
        :back-icon="backIcon"
        @back="onBack"
      />
    </template>

    <view class="gs-page__body">
      <AppGlobalState
        :kind="preset.kind"
        :title="preset.title"
        :description="preset.description"
        :icon="preset.icon"
        :primary-label="preset.primaryLabel"
        :secondary-label="preset.secondaryLabel"
        :primary-action="preset.primaryAction"
        :secondary-action="preset.secondaryAction"
        :busy="busy"
        :primary-busy-label="busyLabel"
        @retry="onRetry"
        @primary="onPrimary"
      />
    </view>
  </AppPageLayout>
</template>

<script setup>
/**
 * B17 复用路由：功能未开放 / 网络 / 会话 / 权限 / 维护
 * kind 由真实场景或 query 指定；未知异常不得默认成 unavailable。
 */
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import AppGlobalState from '../../components/AppGlobalState.vue'
import AppNavBar from '../../components/AppNavBar.vue'
import AppPageLayout from '../../components/AppPageLayout.vue'
import { globalStateIcon, getGlobalStatePreset, navigateGlobalAction } from '../../utils/global-state.js'

const kind = ref('unavailable')
const feature = ref('')
const overrideTitle = ref('')
const overrideDescription = ref('')
const busy = ref(false)

const preset = computed(() => {
  const base = getGlobalStatePreset(kind.value)
  const next = { ...base }
  if (overrideTitle.value) next.title = overrideTitle.value
  if (overrideDescription.value) next.description = overrideDescription.value
  if (feature.value && kind.value === 'unavailable') {
    next.description = `「${feature.value}」相关服务尚未接入，请关注后续开放通知。`
  }
  return next
})

const backIcon = computed(() => globalStateIcon('back'))
const busyLabel = computed(() => (
  kind.value === 'network' || kind.value === 'maintenance' ? '正在重新查询…' : ''
))

function normalizeKind(raw) {
  const value = String(raw || '').toLowerCase()
  if (['unavailable', 'network', 'session', 'access', 'maintenance'].includes(value)) return value
  // 兼容旧 query
  if (value === 'account' || value === 'preview' || value === 'feature') return 'unavailable'
  if (value === 'auth' || value === 'login' || value === 'expired') return 'session'
  if (value === 'denied' || value === 'forbidden') return 'access'
  if (value === 'offline' || value === 'timeout') return 'network'
  return 'unavailable'
}

function onBack() {
  navigateGlobalAction('back')
}

function onPrimary(action) {
  if (action === 'retry') onRetry()
}

async function onRetry() {
  if (busy.value) return
  busy.value = true
  try {
    // 仅重新查询状态页上下文；不自动重放支付/下单
    await new Promise((resolve) => setTimeout(resolve, 400))
    if (kind.value === 'maintenance' || kind.value === 'network') {
      uni.showToast({ title: '已重新查询，请返回业务页继续', icon: 'none' })
    }
  } finally {
    busy.value = false
    try { uni.stopPullDownRefresh() } catch { /* */ }
  }
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  kind.value = normalizeKind(query?.kind)
  feature.value = typeof query?.feature === 'string' ? query.feature.slice(0, 64) : ''
  overrideTitle.value = typeof query?.title === 'string' ? query.title.slice(0, 48) : ''
  overrideDescription.value = typeof query?.description === 'string' ? query.description.slice(0, 200) : ''
  // 旧入口：无 kind 时保留「功能预览」语义 → unavailable
  if (!query?.kind && query?.title) {
    kind.value = 'unavailable'
  }
})

onPullDownRefresh(async () => {
  if (kind.value === 'network' || kind.value === 'maintenance') await onRetry()
  else {
    try { uni.stopPullDownRefresh() } catch { /* */ }
  }
})
</script>

<style scoped>
.gs-page__body {
  --or: calc(min(100vw, 600px) / 750);
  padding: calc(var(--or) * 48) calc(var(--or) * 32) calc(var(--or) * 32);
  min-height: 60vh;
  display: flex;
  align-items: center;
  box-sizing: border-box;
}
</style>
