<template>
  <image
    class="home-icon"
    :class="{ 'is-inherit': inheritSize }"
    :src="assetUrl('static/icons/' + name + '.svg')"
    mode="aspectFit"
    aria-hidden="true"
  />
</template>

<script setup>
import { assetUrl } from '../utils/assets.js'

defineProps({
  name: { type: String, required: true },
  /** 由父级 CSS 控制宽高（导航/底栏等） */
  inheritSize: { type: Boolean, default: false },
})
</script>

<style scoped>
.home-icon {
  display: block;
  width: calc(min(100vw, 600px) / 750 * 48);
  height: calc(min(100vw, 600px) / 750 * 48);
  flex: none;
}

.home-icon.is-inherit {
  /* Parent must set explicit width/height (not %). Percent height collapses to 0
     in uni-app H5 and can expand width against a flex ancestor. */
  width: calc(min(100vw, 600px) / 750 * 48);
  height: calc(min(100vw, 600px) / 750 * 48);
}
</style>
