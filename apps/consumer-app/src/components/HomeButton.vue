<template>
  <button role="button" tabindex="0" @click="emit('click')" @keydown.enter.prevent="activate"
    @keydown.space.prevent="activate">
    <slot />
  </button>
</template>

<script setup>
const emit = defineEmits(['click'])

function activate(event) {
  if (!event.repeat) emit('click')
}
</script>
