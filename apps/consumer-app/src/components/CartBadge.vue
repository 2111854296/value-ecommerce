<template>
  <view class="cart-badge-wrap" aria-hidden="true">
    <HomeIcon :name="icon" class="cart-badge-icon" />
    <text v-if="normalized > 0" class="cart-badge-count">{{ label }}</text>
  </view>
</template>

<script setup>
import { computed } from 'vue'
import HomeIcon from './HomeIcon.vue'

const props = defineProps({
  count: { type: [Number, String], default: 0 },
  icon: { type: String, default: 'cart-ink' },
})

const normalized = computed(() => {
  const value = Number(props.count)
  return Number.isFinite(value) && value > 0 ? Math.floor(value) : 0
})

const label = computed(() => (normalized.value > 99 ? '99+' : String(normalized.value)))
</script>

<style scoped>
.cart-badge-wrap {
  --cb: calc(min(100vw, 600px) / 750);
  position: relative;
  width: calc(var(--cb) * 44);
  height: calc(var(--cb) * 44);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.cart-badge-wrap :deep(.home-icon) {
  width: calc(var(--cb) * 44);
  height: calc(var(--cb) * 44);
}

.cart-badge-count {
  position: absolute;
  top: calc(var(--cb) * -6);
  right: calc(var(--cb) * -10);
  min-width: calc(var(--cb) * 28);
  height: calc(var(--cb) * 28);
  padding: 0 calc(var(--cb) * 6);
  border-radius: calc(var(--cb) * 14);
  background: #e60012;
  color: #fff;
  font-size: calc(var(--cb) * 18);
  line-height: calc(var(--cb) * 28);
  text-align: center;
  box-sizing: border-box;
  font-weight: 600;
}
</style>
