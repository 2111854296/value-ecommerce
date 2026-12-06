<template>
  <image class="home-icon" :src="assetUrl('static/icons/' + name + '.svg')" mode="aspectFit" aria-hidden="true" />
</template>

<script setup>
import { assetUrl } from '../utils/assets.js'
defineProps({ name: { type: String, required: true } })
</script>

<style scoped>
.home-icon { display: block; width: 24px; height: 24px; flex: none; }
</style>
