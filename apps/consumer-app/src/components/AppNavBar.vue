<template>
  <view class="app-nav" :class="{ 'is-brand': variant === 'brand' }">
    <view class="app-nav__inner">
      <HomeButton
        v-if="showBack"
        class="app-nav__back"
        aria-label="返回"
        @click="onBack"
      >
        <image
          v-if="backIcon"
          class="app-nav__back-icon"
          :src="backIcon"
          mode="aspectFit"
        />
        <text v-else class="app-nav__back-glyph" aria-hidden="true">‹</text>
      </HomeButton>
      <view v-else class="app-nav__spacer" />

      <view class="app-nav__center">
        <slot name="center">
          <text class="app-nav__title">{{ title }}</text>
        </slot>
      </view>

      <view class="app-nav__right">
        <slot name="right" />
        <view v-if="!$slots.right" class="app-nav__spacer" />
      </view>
    </view>
  </view>
</template>

<script setup>
import HomeButton from './HomeButton.vue'
import { openTabPage } from '../utils/tab.js'

const props = defineProps({
  title: { type: String, default: '' },
  showBack: { type: Boolean, default: true },
  /** secondary | brand */
  variant: { type: String, default: 'secondary' },
  backIcon: { type: String, default: '' },
  fallbackTab: { type: String, default: '/pages/home/index' },
  /** 为 true 时只发出 back，由页面决定是否离开（例如先退出管理） */
  manualBack: { type: Boolean, default: false },
})

const emit = defineEmits(['back'])

function onBack() {
  emit('back')
  if (props.manualBack) return
  uni.navigateBack({
    fail: () => openTabPage(props.fallbackTab),
  })
}
</script>

<style scoped>
.app-nav {
  --or: calc(min(100vw, 600px) / 750);
  background: linear-gradient(180deg, var(--app-nav-from, #bb1d1d) 0%, var(--app-nav-to, #c92120) 100%);
  color: #ffffff;
  flex-shrink: 0;
}

.app-nav__inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: calc(var(--or) * 112);
  padding:
    calc(env(safe-area-inset-top, 0px) + var(--or) * 8)
    calc(var(--or) * 16)
    calc(var(--or) * 8);
  box-sizing: border-box;
}

.app-nav__back {
  margin: 0;
  padding: 0;
  border: 0;
  border-radius: 12px;
  background: transparent;
  color: inherit;
  box-shadow: none;
  -webkit-appearance: none;
  appearance: none;
}

.app-nav__back::after {
  display: none;
  border: none;
}

.app-nav__back:active {
  background: rgba(255, 255, 255, 0.16);
}

.app-nav__back,
.app-nav__spacer {
  min-width: var(--app-touch-min, 48px);
  min-height: var(--app-touch-min, 48px);
  width: 48px;
  height: 48px;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
}

.app-nav__back-icon {
  width: calc(var(--or) * 48);
  height: calc(var(--or) * 48);
  display: block;
}

.app-nav__back-glyph {
  font-size: calc(var(--or) * 48);
  line-height: 1;
  font-weight: 400;
  transform: translateY(calc(var(--or) * -2));
}

.app-nav__center {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
}

.app-nav__title {
  flex: 1;
  text-align: center;
  font-size: calc(var(--or) * 40);
  font-weight: 600;
  line-height: 1.2;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.app-nav__right {
  min-width: 48px;
  min-height: 48px;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
}
</style>
