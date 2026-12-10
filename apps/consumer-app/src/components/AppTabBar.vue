<template>
  <view class="bottom-tab-bar" role="navigation" aria-label="底部导航">
    <view class="bottom-tab-bar__inner">
      <view
        v-for="tab in tabs"
        :key="tab.key"
        :class="['tab-item', { active: tab.key === current }]"
      >
        <HomeButton
          class="tab-hit"
          :aria-current="tab.key === current ? 'page' : undefined"
          :aria-label="tab.label"
          @click="open(tab)"
        >
          <image
            class="tab-icon"
            :src="iconSrc(tab)"
            mode="aspectFit"
            aria-hidden="true"
          />
          <text class="tab-label">{{ tab.label }}</text>
        </HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import { onMounted } from 'vue'
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

const props = defineProps({
  current: { type: String, required: true },
})

/**
 * Global-TabBar-V2：home/mall/video/task/me × default|active
 * 路由 key 仍用既有 home/mall/video/tasks/mine，图标文件 me ↔ 我的。
 */
const tabs = [
  { label: '首页', key: 'home', icon: 'home' },
  { label: '商城', key: 'mall', icon: 'mall' },
  { label: '视频', key: 'video', icon: 'video' },
  { label: '任务', key: 'tasks', icon: 'task' },
  { label: '我的', key: 'mine', icon: 'me' },
]

/** 优先 SVG；非 H5 端改为同名 192 透明 PNG（见 static/tabbar/*.png） */
let iconExt = 'svg'
// #ifndef H5
iconExt = 'png'
// #endif

onMounted(() => {
  // pages.json 已 custom:true；H5 仍可能残留 uni-tabbar 盖住自定义底栏拦截点击
  if (typeof uni !== 'undefined' && typeof uni.hideTabBar === 'function') {
    uni.hideTabBar({ animation: false })
  }
})

function iconSrc(tab) {
  const state = tab.key === props.current ? 'active' : 'default'
  return assetUrl(`static/tabbar/${tab.icon}-${state}.${iconExt}`)
}

function open(tab) {
  if (tab.key === props.current) return
  // switchTab 保活五栏页，避免 redirectTo/reLaunch 整页卸载白屏
  openTabPage(`/pages/${tab.key}/index`)
}
</script>

<style scoped>
/* H5 custom tabBar 残留节点：隐藏并禁止拦截指针 */
:global(.uni-tabbar),
:global(.uni-tabbar-bottom) {
  display: none !important;
  height: 0 !important;
  visibility: hidden !important;
  pointer-events: none !important;
}

/* 对齐 docs/tabbar.rpx.css；750 设计基准 */
.bottom-tab-bar {
  --or: calc(min(100vw, 600px) / 750);
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 100;
  background: #ffffff;
  border-top: 1px solid #eeeeee;
  padding-bottom: env(safe-area-inset-bottom, 0px);
  box-sizing: content-box;
}

.bottom-tab-bar__inner {
  display: flex;
  flex-direction: row;
  align-items: stretch;
  width: 100%;
  max-width: 600px;
  height: calc(var(--or) * 112);
  margin: 0 auto;
  box-sizing: border-box;
}

.tab-item {
  flex: 1;
  min-width: 0;
  height: 100%;
}

.tab-item :deep(.tab-hit) {
  width: 100%;
  height: 100%;
  margin: 0;
  padding: 0;
  padding-top: calc(var(--or) * 14);
  border: 0 !important;
  border-radius: 0;
  background: transparent !important;
  box-shadow: none;
  color: #333333;
  display: flex !important;
  flex-direction: column !important;
  align-items: center;
  justify-content: flex-start;
  box-sizing: border-box;
  line-height: 1;
  -webkit-appearance: none;
  appearance: none;
}

.tab-item :deep(.tab-hit)::after {
  display: none !important;
  border: none !important;
}

.tab-icon {
  width: calc(var(--or) * 52);
  height: calc(var(--or) * 52);
  flex-shrink: 0;
  display: block;
  /* 禁止选中缩放/位移 */
  transform: none;
}

.tab-label {
  margin-top: calc(var(--or) * 6);
  font-size: calc(var(--or) * 24);
  line-height: calc(var(--or) * 30);
  font-weight: 400;
  color: #333333;
  text-align: center;
  width: 100%;
}

.tab-item.active :deep(.tab-hit),
.tab-item.active .tab-label {
  color: #e60012;
  font-weight: 500;
}
</style>
