<template>
  <view
    class="app-page"
    :class="{
      'has-tabbar': showTabBar,
      'has-footer': showFooter,
      'no-footer-pad': showFooter && !bodyPadFooter,
    }"
    :style="pageStyle"
  >
    <view class="app-page__chrome">
      <slot name="nav" />
      <slot name="sticky" />
    </view>

    <scroll-view
      scroll-y
      class="app-page__body"
      :scroll-top="scrollTopProxy"
      :scroll-into-view="scrollIntoView"
      :scroll-with-animation="false"
      :lower-threshold="120"
      :upper-threshold="80"
      :refresher-enabled="refresherEnabled"
      :refresher-triggered="refresherTriggered"
      :refresher-threshold="80"
      @scroll="onScroll"
      @scrolltolower="onScrollToLower"
      @scrolltoupper="onScrollToUpper"
      @refresherrefresh="onRefresherRefresh"
    >
      <view class="app-page__body-inner">
        <slot />
      </view>
    </scroll-view>

    <view v-if="showFooter" class="app-page__footer">
      <slot name="footer" />
    </view>

    <AppTabBar v-if="showTabBar" :current="tabCurrent" />
    <!-- B17：每页布局挂载公共宿主（内部单例，避免多层叠弹） -->
    <AppGlobalHost />
  </view>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, useSlots, watch } from 'vue'
import AppGlobalHost from './AppGlobalHost.vue'
import AppTabBar from './AppTabBar.vue'

const props = defineProps({
  /** 一级五栏页才为 true；二级/三级禁止 */
  showTabBar: { type: Boolean, default: false },
  tabCurrent: { type: String, default: '' },
  /** 外部保存的滚动位置（返回恢复） */
  scrollTop: { type: Number, default: 0 },
  /** 表单校验失败时滚到字段（地址编辑 / 登录） */
  scrollIntoView: { type: String, default: '' },
  /** 提供了 footer 插槽时，仍可用此开关收起底栏（管理模式） */
  footerVisible: { type: Boolean, default: true },
  /**
   * footer 为 flex 流式底栏（非遮罩）时关闭 body 额外底垫，避免聊天输入栏与内容双重留白。
   * TabBar 遮罩场景仍走 has-tabbar 垫高。
   */
  bodyPadFooter: { type: Boolean, default: true },
  /**
   * H5 用 visualViewport 锁定可用高度，适配键盘；不叠加 fixed/100vh/键盘偏移。
   */
  adaptKeyboard: { type: Boolean, default: false },
  /** 下拉刷新（列表页） */
  refresherEnabled: { type: Boolean, default: false },
  refresherTriggered: { type: Boolean, default: false },
})

const emit = defineEmits(['scroll', 'reach-bottom', 'reach-top', 'refresh', 'update:scrollTop'])

const slots = useSlots()
const showFooter = computed(() => Boolean(slots.footer) && props.footerVisible)
const scrollTopProxy = ref(0)
const viewportHeight = ref('')

const pageStyle = computed(() => {
  if (!props.adaptKeyboard || !viewportHeight.value) return {}
  return {
    height: viewportHeight.value,
    maxHeight: viewportHeight.value,
  }
})

watch(
  () => props.scrollTop,
  (value) => {
    const next = Number(value) || 0
    // 触发 scroll-view 刷新：先微偏移再回正
    if (Math.abs(scrollTopProxy.value - next) < 0.5) return
    scrollTopProxy.value = next > 0 ? next - 0.5 : 0
    setTimeout(() => {
      scrollTopProxy.value = next
    }, 16)
  },
  { immediate: true },
)

function syncVisualViewport() {
  if (typeof window === 'undefined' || !window.visualViewport) return
  const h = Math.max(0, Number(window.visualViewport.height) || 0)
  if (h > 0) viewportHeight.value = `${Math.round(h)}px`
}

onMounted(() => {
  if (!props.adaptKeyboard || typeof window === 'undefined') return
  syncVisualViewport()
  if (window.visualViewport) {
    window.visualViewport.addEventListener('resize', syncVisualViewport)
    window.visualViewport.addEventListener('scroll', syncVisualViewport)
  }
  window.addEventListener('resize', syncVisualViewport)
})

onUnmounted(() => {
  if (!props.adaptKeyboard || typeof window === 'undefined') return
  if (window.visualViewport) {
    window.visualViewport.removeEventListener('resize', syncVisualViewport)
    window.visualViewport.removeEventListener('scroll', syncVisualViewport)
  }
  window.removeEventListener('resize', syncVisualViewport)
})

function onScroll(event) {
  const top = Number(
    event?.detail?.scrollTop
    ?? event?.target?.scrollTop
    ?? event?.currentTarget?.scrollTop,
  )
  if (Number.isFinite(top)) emit('update:scrollTop', top)
  emit('scroll', event)
}

function onScrollToLower(event) {
  emit('reach-bottom', event)
}

function onScrollToUpper(event) {
  emit('reach-top', event)
}

function onRefresherRefresh(event) {
  emit('refresh', event)
}
</script>

<style scoped>
.app-page {
  --or: calc(min(100vw, 600px) / 750);
  display: flex;
  flex-direction: column;
  height: 100vh;
  max-height: 100dvh;
  max-width: 600px;
  margin: 0 auto;
  background: var(--app-bg, #f7f6f5);
  color: var(--app-text, #222222);
  box-sizing: border-box;
  overflow: hidden;
}

.app-page__chrome {
  flex-shrink: 0;
  z-index: 20;
}

.app-page__body {
  flex: 1;
  min-height: 0;
  height: 0;
  overflow: hidden;
  box-sizing: border-box;
}

.app-page__body-inner {
  min-height: 100%;
  box-sizing: border-box;
  padding-bottom: env(safe-area-inset-bottom, 0px);
}

.app-page.has-tabbar .app-page__body-inner {
  padding-bottom: calc(var(--or) * 113 + env(safe-area-inset-bottom, 0px));
}

.app-page.has-footer .app-page__body-inner {
  padding-bottom: calc(var(--or) * 120 + env(safe-area-inset-bottom, 0px));
}

.app-page.has-tabbar.has-footer .app-page__body-inner {
  padding-bottom: calc(var(--or) * 233 + env(safe-area-inset-bottom, 0px));
}

.app-page.no-footer-pad.has-footer .app-page__body-inner {
  padding-bottom: calc(var(--or) * 24);
}

.app-page.no-footer-pad.has-tabbar.has-footer .app-page__body-inner {
  padding-bottom: calc(var(--or) * 113 + env(safe-area-inset-bottom, 0px));
}

.app-page__footer {
  flex-shrink: 0;
  z-index: 25;
  background: var(--app-surface, #ffffff);
  border-top: 1px solid var(--app-border, #e4e0de);
  padding-bottom: env(safe-area-inset-bottom, 0px);
  box-sizing: border-box;
}
</style>
