<template>
  <image class="home-icon" :src="assetUrl('static/icons/' + name + '.svg')" mode="aspectFit" aria-hidden="true" />
</template>

<script setup>
import { assetUrl } from '../utils/assets.js'
defineProps({ name: { type: String, required: true } })
</script>

<style scoped>
.home-icon {
  display: block;
  width: calc(min(100vw, 600px) / 750 * 48);
  height: calc(min(100vw, 600px) / 750 * 48);
  flex: none;
}
</style>
