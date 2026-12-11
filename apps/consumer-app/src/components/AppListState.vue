<template>
  <view class="app-list-state" :class="[`is-${kind}`]" role="status">
    <view v-if="iconSrc" class="app-list-state__icon-wrap" aria-hidden="true">
      <image class="app-list-state__icon" :src="iconSrc" mode="aspectFit" />
    </view>
    <text class="app-list-state__title">{{ title }}</text>
    <text v-if="description" class="app-list-state__desc">{{ description }}</text>
    <HomeButton
      v-if="actionLabel"
      class="app-list-state__action"
      @click="$emit('action')"
    >
      {{ actionLabel }}
    </HomeButton>
  </view>
</template>

<script setup>
import HomeButton from './HomeButton.vue'

defineProps({
  /** loading | empty | error | unauthorized | unavailable | end | more */
  kind: { type: String, default: 'empty' },
  title: { type: String, required: true },
  description: { type: String, default: '' },
  iconSrc: { type: String, default: '' },
  actionLabel: { type: String, default: '' },
})

defineEmits(['action'])
</script>

<style scoped>
.app-list-state {
  --or: calc(min(100vw, 600px) / 750);
  background: var(--app-surface, #ffffff);
  border-radius: calc(var(--or) * 24);
  padding: calc(var(--or) * 64) calc(var(--or) * 32);
  text-align: center;
  box-sizing: border-box;
}

.app-list-state.is-loading,
.app-list-state.is-more,
.app-list-state.is-end {
  background: transparent;
  padding: calc(var(--or) * 24) calc(var(--or) * 16);
}

.app-list-state__icon-wrap {
  width: calc(var(--or) * 120);
  height: calc(var(--or) * 120);
  margin: 0 auto calc(var(--or) * 28);
  border-radius: 50%;
  background: var(--app-subtle, #fff0ea);
  display: flex;
  align-items: center;
  justify-content: center;
}

.app-list-state__icon {
  width: calc(var(--or) * 64);
  height: calc(var(--or) * 64);
  display: block;
}

.app-list-state__title {
  display: block;
  font-size: calc(var(--or) * 32);
  line-height: calc(var(--or) * 44);
  font-weight: 600;
  color: var(--app-text, #222222);
}

.app-list-state.is-loading .app-list-state__title,
.app-list-state.is-more .app-list-state__title,
.app-list-state.is-end .app-list-state__title {
  font-size: calc(var(--or) * 26);
  font-weight: 400;
  color: var(--app-muted, #595959);
}

.app-list-state__desc {
  display: block;
  margin-top: calc(var(--or) * 12);
  font-size: calc(var(--or) * 28);
  line-height: calc(var(--or) * 42);
  color: var(--app-muted, #595959);
}

.app-list-state__action {
  margin-top: calc(var(--or) * 36) !important;
  min-width: calc(var(--or) * 280);
  min-height: var(--app-touch-min, 48px);
  height: calc(var(--or) * 96);
  padding: 0 calc(var(--or) * 40) !important;
  border-radius: calc(var(--or) * 48) !important;
  background: var(--app-brand, #c5221f) !important;
  color: #ffffff !important;
  font-size: calc(var(--or) * 32);
  font-weight: 600;
  display: inline-flex !important;
  align-items: center;
  justify-content: center;
}
</style>
