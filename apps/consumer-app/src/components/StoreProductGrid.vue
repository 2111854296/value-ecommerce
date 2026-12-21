<template>
  <view class="spg-grid">
    <HomeButton
      v-for="item in items"
      :key="item.product_id"
      class="spg-product"
      :aria-label="item.name"
      @click="$emit('open', item)"
    >
      <view class="spg-cover">
        <image
          v-if="item.cover_url"
          class="spg-cover-img"
          :src="resolveMedia(item.cover_url)"
          mode="aspectFit"
        />
        <view v-else class="spg-cover-fallback" aria-hidden="true">
          <image class="spg-cover-icon" :src="placeholderIcon" mode="aspectFit" />
          <text class="spg-cover-label">商品图占位</text>
        </view>
      </view>
      <text class="spg-name">{{ item.name }}</text>
      <text class="spg-price">{{ item.display_price || '' }}</text>
      <text v-if="item.saleable === false" class="spg-unavail">暂不可售</text>
    </HomeButton>
  </view>
</template>

<script setup>
import HomeButton from './HomeButton.vue'
import { assetUrl } from '../utils/assets.js'

defineProps({
  items: { type: Array, default: () => [] },
  placeholderIcon: { type: String, default: '' },
})

defineEmits(['open'])

function resolveMedia(url) {
  const value = String(url || '').trim()
  if (!value) return ''
  if (/^https?:\/\//i.test(value) || value.startsWith('/') || value.startsWith('data:')) return value
  return assetUrl(value)
}
</script>

<style scoped>
.spg-grid {
  --or: calc(min(100vw, 600px) / 750);
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: calc(var(--or) * 24);
}

.spg-product {
  min-height: calc(var(--or) * 362);
  border-radius: calc(var(--or) * 24);
  background: #ffffff;
  padding: calc(var(--or) * 12);
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  text-align: left;
}

.spg-cover {
  width: 100%;
  aspect-ratio: 307 / 230;
  border-radius: calc(var(--or) * 16);
  background: #fff7f3;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
}

.spg-cover-img {
  width: 100%;
  height: 100%;
  display: block;
}

.spg-cover-fallback {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: calc(var(--or) * 12);
  padding: calc(var(--or) * 16);
}

.spg-cover-icon {
  width: calc(var(--or) * 72);
  height: calc(var(--or) * 72);
  display: block;
}

.spg-cover-label {
  font-size: calc(var(--or) * 24);
  color: #c5221f;
}

.spg-name {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  overflow: hidden;
  margin-top: calc(var(--or) * 16);
  margin-left: calc(var(--or) * 12);
  margin-right: calc(var(--or) * 12);
  font-size: calc(var(--or) * 30);
  line-height: calc(var(--or) * 40);
  font-weight: 600;
  color: #222222;
  min-height: calc(var(--or) * 80);
  overflow-wrap: anywhere;
}

.spg-price {
  margin-top: calc(var(--or) * 10);
  margin-left: calc(var(--or) * 12);
  margin-right: calc(var(--or) * 12);
  font-size: calc(var(--or) * 34);
  line-height: calc(var(--or) * 44);
  font-weight: 600;
  color: #c5221f;
}

.spg-unavail {
  margin: calc(var(--or) * 4) calc(var(--or) * 12) 0;
  font-size: calc(var(--or) * 22);
  color: #8a8a8a;
}
</style>
