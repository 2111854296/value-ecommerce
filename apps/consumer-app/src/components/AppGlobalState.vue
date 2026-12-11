<template>
  <view
    class="app-gs"
    :class="{ 'app-gs--embed': embed }"
    role="status"
    :aria-label="title"
  >
    <view class="app-gs__card">
      <view class="app-gs__icon-wrap" aria-hidden="true">
        <image class="app-gs__icon" :src="iconSrc" mode="aspectFit" />
      </view>
      <text class="app-gs__title">{{ title }}</text>
      <text v-if="description" class="app-gs__desc">{{ description }}</text>
      <HomeButton
        v-if="primaryLabel"
        class="app-gs__primary"
        :class="{ 'is-disabled': primaryDisabled || busy }"
        :disabled="primaryDisabled || busy"
        @click="onPrimary"
      >
        {{ busy && primaryBusyLabel ? primaryBusyLabel : primaryLabel }}
      </HomeButton>
      <HomeButton
        v-if="secondaryLabel"
        class="app-gs__secondary"
        :class="{ 'is-muted': secondaryMuted }"
        :disabled="busy && lockSecondary"
        @click="onSecondary"
      >
        {{ secondaryLabel }}
      </HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed } from 'vue'
import HomeButton from './HomeButton.vue'
import {
  getGlobalStatePreset,
  globalStateIcon,
  navigateGlobalAction,
} from '../utils/global-state.js'

const props = defineProps({
  /** unavailable | network | session | access | maintenance */
  kind: { type: String, default: 'unavailable' },
  title: { type: String, default: '' },
  description: { type: String, default: '' },
  icon: { type: String, default: '' },
  primaryLabel: { type: String, default: '' },
  secondaryLabel: { type: String, default: '' },
  primaryAction: { type: String, default: '' },
  secondaryAction: { type: String, default: '' },
  primaryDisabled: { type: Boolean, default: false },
  primaryBusyLabel: { type: String, default: '' },
  secondaryMuted: { type: Boolean, default: false },
  lockSecondary: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  /** 页面内嵌（非独立全屏） */
  embed: { type: Boolean, default: false },
})

const emit = defineEmits(['primary', 'secondary', 'retry'])

const preset = computed(() => getGlobalStatePreset(props.kind))

const title = computed(() => props.title || preset.value.title)
const description = computed(() => (
  props.description !== '' ? props.description : preset.value.description
))
const iconSrc = computed(() => globalStateIcon(props.icon || preset.value.icon))
const primaryLabel = computed(() => props.primaryLabel || preset.value.primaryLabel)
const secondaryLabel = computed(() => (
  props.secondaryLabel !== '' ? props.secondaryLabel : preset.value.secondaryLabel
))
const primaryAction = computed(() => props.primaryAction || preset.value.primaryAction)
const secondaryAction = computed(() => props.secondaryAction || preset.value.secondaryAction)

function onPrimary() {
  if (props.primaryDisabled || props.busy) return
  emit('primary', primaryAction.value)
  if (primaryAction.value === 'retry') {
    emit('retry')
    return
  }
  navigateGlobalAction(primaryAction.value)
}

function onSecondary() {
  if (props.busy && props.lockSecondary) return
  emit('secondary', secondaryAction.value)
  navigateGlobalAction(secondaryAction.value)
}
</script>

<style scoped src="./app-global-state.css"></style>
