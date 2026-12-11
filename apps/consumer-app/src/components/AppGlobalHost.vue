<template>
  <!-- B17 全局宿主：会话失效提示 + 可信更新弹窗；不新增路由 -->
  <view class="app-gh" aria-live="polite">
    <view v-if="sessionVisible" class="app-gh__session">
      <view class="app-gh__session-mask" />
      <view class="app-gh__session-panel">
        <AppGlobalState
          kind="session"
          embed
          @primary="onSessionClose"
          @secondary="onSessionClose"
        />
      </view>
    </view>

    <AppUpdateDialog
      :visible="updateVisible"
      :force="updateForce"
      :version="updateVersion"
      :notes="updateNotes"
      :channel-url="updateChannel"
      @dismiss="dismissUpdate"
      @update="onUpdateClick"
      @channel-blocked="onChannelBlocked"
    />
  </view>
</template>

<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import AppGlobalState from './AppGlobalState.vue'
import AppUpdateDialog from './AppUpdateDialog.vue'
import {
  emitGlobalState,
  normalizeTrustedUpdatePayload,
  subscribeGlobalState,
} from '../utils/global-state.js'

const sessionVisible = ref(false)
const updateVisible = ref(false)
const updateForce = ref(false)
const updateVersion = ref('')
const updateNotes = ref('')
const updateChannel = ref('')
const isPrimaryHost = ref(false)

let unsubscribe = null
/** 跨页面布局单例：仅当前前台宿主响应 */
let primaryToken = 0
let localToken = 0

function onGlobalEvent(event) {
  if (localToken !== primaryToken) return
  if (!event || typeof event !== 'object') return
  if (event.type === 'session') {
    sessionVisible.value = true
    return
  }
  if (event.type === 'update') {
    const normalized = normalizeTrustedUpdatePayload(event.payload)
    if (!normalized) return
    updateForce.value = normalized.force
    updateVersion.value = normalized.version
    updateNotes.value = normalized.notes
    updateChannel.value = normalized.channelUrl
    updateVisible.value = true
  }
  if (event.type === 'update-clear') {
    dismissUpdate()
  }
}

function onSessionClose() {
  sessionVisible.value = false
}

function dismissUpdate() {
  if (updateForce.value) return
  updateVisible.value = false
}

function onUpdateClick() {
  /* channel open handled inside dialog; no fake success */
}

function onChannelBlocked() {
  /* toast already shown */
}

onMounted(() => {
  localToken = ++primaryToken
  isPrimaryHost.value = true
  unsubscribe = subscribeGlobalState(onGlobalEvent)
  if (typeof window !== 'undefined') {
    window.__consumerGlobalHost = {
      showSession: () => emitGlobalState({ type: 'session' }),
      showUpdate: (payload) => emitGlobalState({ type: 'update', payload }),
      hideUpdate: () => emitGlobalState({ type: 'update-clear' }),
    }
  }
})

onUnmounted(() => {
  if (unsubscribe) unsubscribe()
  isPrimaryHost.value = false
  if (typeof window !== 'undefined' && window.__consumerGlobalHost) {
    delete window.__consumerGlobalHost
  }
})
</script>

<style scoped>
.app-gh__session {
  position: fixed;
  inset: 0;
  z-index: 1100;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px 16px;
  box-sizing: border-box;
}

.app-gh__session-mask {
  position: absolute;
  inset: 0;
  background: rgba(34, 34, 34, 0.4);
}

.app-gh__session-panel {
  position: relative;
  z-index: 1;
  width: min(686px, 100%);
  max-height: calc(100dvh - 48px);
  overflow: auto;
}
</style>
