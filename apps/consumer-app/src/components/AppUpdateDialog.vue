<template>
  <view
    v-if="visible"
    class="app-upd"
    role="dialog"
    aria-modal="true"
    :aria-label="headline"
  >
    <view class="app-upd__mask" @click="onMask" />
    <view class="app-upd__panel">
      <scroll-view scroll-y class="app-upd__scroll">
        <view class="app-upd__card">
          <view class="app-upd__icon-wrap" aria-hidden="true">
            <image class="app-upd__icon" :src="iconSrc" mode="aspectFit" />
          </view>
          <text class="app-upd__title">{{ headline }}</text>
          <text class="app-upd__desc">{{ body }}</text>
          <text v-if="version" class="app-upd__meta">版本 {{ version }}</text>
          <text v-if="notes" class="app-upd__notes">{{ notes }}</text>
          <HomeButton
            class="app-upd__primary"
            :class="{ 'is-disabled': busy }"
            :disabled="busy"
            @click="onUpdate"
          >
            {{ busy ? '正在打开渠道…' : '立即更新' }}
          </HomeButton>
          <HomeButton
            v-if="!force"
            class="app-upd__secondary"
            :disabled="busy"
            @click="onDismiss"
          >
            稍后再说
          </HomeButton>
          <text v-else class="app-upd__force-hint">更新后继续使用</text>
        </view>
      </scroll-view>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import HomeButton from './HomeButton.vue'
import { globalStateIcon } from '../utils/global-state.js'

const props = defineProps({
  visible: { type: Boolean, default: false },
  /** 强制更新：不可关闭遮罩，无「稍后再说」 */
  force: { type: Boolean, default: false },
  version: { type: String, default: '' },
  notes: { type: String, default: '' },
  /** 已校验的 https 官方渠道；空则不允许伪造成功 */
  channelUrl: { type: String, default: '' },
})

const emit = defineEmits(['update', 'dismiss', 'channel-blocked'])

const busy = ref(false)
const iconSrc = computed(() => globalStateIcon('update'))
const headline = computed(() => (props.force ? '需要更新版本' : '发现新版本'))
const body = computed(() => (
  props.force
    ? '当前版本不可继续使用，请通过正式渠道更新。'
    : '有可用的新版本，请根据实际更新说明选择操作。'
))

function onMask() {
  if (props.force || busy.value) return
  emit('dismiss')
}

function onDismiss() {
  if (props.force || busy.value) return
  emit('dismiss')
}

function onUpdate() {
  if (busy.value) return
  emit('update')
  const url = String(props.channelUrl || '').trim()
  if (!url || !/^https:\/\//i.test(url)) {
    emit('channel-blocked')
    uni.showToast({ title: '更新渠道未确认，无法打开', icon: 'none' })
    return
  }
  busy.value = true
  try {
    // #ifdef H5
    if (typeof window !== 'undefined') {
      window.open(url, '_blank', 'noopener,noreferrer')
    }
    // #endif
    if (typeof uni !== 'undefined' && typeof uni.setClipboardData === 'function') {
      uni.setClipboardData({
        data: url,
        success: () => uni.showToast({ title: '已复制官方更新链接', icon: 'none' }),
      })
    }
  } finally {
    setTimeout(() => { busy.value = false }, 600)
  }
}
</script>

<style scoped>
.app-upd {
  --or: calc(min(100vw, 600px) / 750);
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: calc(var(--or) * 32);
  box-sizing: border-box;
}

.app-upd__mask {
  position: absolute;
  inset: 0;
  background: rgba(34, 34, 34, 0.45);
}

.app-upd__panel {
  position: relative;
  z-index: 1;
  width: calc(var(--or) * 654);
  max-width: calc(100vw - 48px);
  max-height: calc(100% - 64rpx);
  max-height: calc(100dvh - 48px);
}

.app-upd__scroll {
  max-height: inherit;
}

.app-upd__card {
  background: var(--app-surface, #ffffff);
  border-radius: calc(var(--or) * 28);
  padding: calc(var(--or) * 48) calc(var(--or) * 36) calc(var(--or) * 40);
  text-align: center;
  box-sizing: border-box;
}

.app-upd__icon-wrap {
  width: calc(var(--or) * 144);
  height: calc(var(--or) * 144);
  margin: 0 auto calc(var(--or) * 24);
  border-radius: 50%;
  background: var(--app-subtle, #fff0ea);
  display: flex;
  align-items: center;
  justify-content: center;
}

.app-upd__icon {
  width: calc(var(--or) * 84);
  height: calc(var(--or) * 84);
}

.app-upd__title {
  display: block;
  font-size: calc(var(--or) * 38);
  line-height: calc(var(--or) * 52);
  font-weight: 600;
  color: var(--app-text, #222222);
}

.app-upd__desc,
.app-upd__notes,
.app-upd__meta {
  display: block;
  margin-top: calc(var(--or) * 14);
  font-size: calc(var(--or) * 28);
  line-height: calc(var(--or) * 44);
  color: var(--app-muted, #595959);
  overflow-wrap: anywhere;
}

.app-upd__meta {
  font-size: calc(var(--or) * 26);
}

.app-upd__primary {
  margin-top: calc(var(--or) * 40) !important;
  width: 100% !important;
  min-height: max(calc(var(--or) * 112), var(--app-touch-min, 48px)) !important;
  height: calc(var(--or) * 112) !important;
  border-radius: calc(var(--or) * 48) !important;
  background: var(--app-brand, #c5221f) !important;
  color: #fff !important;
  font-size: calc(var(--or) * 32) !important;
  font-weight: 600 !important;
  display: flex !important;
  align-items: center;
  justify-content: center;
}

.app-upd__primary.is-disabled {
  opacity: 0.55;
}

.app-upd__secondary {
  margin-top: calc(var(--or) * 12) !important;
  width: 100% !important;
  min-height: max(calc(var(--or) * 108), var(--app-touch-min, 48px)) !important;
  height: calc(var(--or) * 108) !important;
  background: transparent !important;
  color: var(--app-brand, #c5221f) !important;
  font-size: calc(var(--or) * 30) !important;
  display: flex !important;
  align-items: center;
  justify-content: center;
}

.app-upd__force-hint {
  display: block;
  margin-top: calc(var(--or) * 20);
  min-height: max(calc(var(--or) * 48), var(--app-touch-min, 48px));
  line-height: max(calc(var(--or) * 48), var(--app-touch-min, 48px));
  font-size: calc(var(--or) * 26);
  color: var(--app-muted, #595959);
}
</style>
