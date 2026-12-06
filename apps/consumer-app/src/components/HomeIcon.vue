<template>
  <image class="home-icon" :src="'/static/icons/' + name + '.svg'" mode="aspectFit" aria-hidden="true" />
</template>

<script setup>
defineProps({ name: { type: String, required: true } })
</script>

<style scoped>
.home-icon { display: block; width: 24px; height: 24px; flex: none; }
</style>
