<template>
  <view class="app-pagination" role="navigation" aria-label="分页">
    <HomeButton
      class="app-pagination__btn"
      :class="{ 'is-disabled': page <= 1 || disabled }"
      :disabled="page <= 1 || disabled"
      aria-label="上一页"
      @click="emit('prev')"
    >
      上一页
    </HomeButton>
    <text class="app-pagination__meta">
      第 {{ page }} 页
      <text v-if="totalPages"> / 共 {{ totalPages }} 页</text>
      <text v-if="total != null"> · {{ total }} 条</text>
    </text>
    <HomeButton
      class="app-pagination__btn"
      :class="{ 'is-disabled': !hasNext || disabled }"
      :disabled="!hasNext || disabled"
      aria-label="下一页"
      @click="emit('next')"
    >
      下一页
    </HomeButton>
  </view>
</template>

<script setup>
import { computed } from 'vue'
import HomeButton from './HomeButton.vue'

const props = defineProps({
  page: { type: Number, default: 1 },
  pageSize: { type: Number, default: 20 },
  total: { type: Number, default: null },
  hasMore: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['prev', 'next'])

const totalPages = computed(() => {
  if (props.total == null || props.pageSize <= 0) return null
  return Math.max(1, Math.ceil(Number(props.total) / Number(props.pageSize)))
})

const hasNext = computed(() => {
  if (totalPages.value != null) return props.page < totalPages.value
  return Boolean(props.hasMore)
})
</script>

<style scoped>
.app-pagination {
  --or: calc(min(100vw, 600px) / 750);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: calc(var(--or) * 12);
  padding: calc(var(--or) * 16) 0;
  box-sizing: border-box;
}

.app-pagination__btn {
  min-width: calc(var(--or) * 140);
  min-height: var(--app-touch-min, 48px);
  padding: 0 calc(var(--or) * 20) !important;
  border-radius: calc(var(--or) * 40) !important;
  border: 1px solid var(--app-border, #e4e0de) !important;
  background: var(--app-surface, #ffffff) !important;
  color: var(--app-brand, #c5221f) !important;
  font-size: calc(var(--or) * 26);
  display: inline-flex !important;
  align-items: center;
  justify-content: center;
}

.app-pagination__btn.is-disabled {
  color: #a0a0a0 !important;
  opacity: 0.7;
}

.app-pagination__meta {
  flex: 1;
  text-align: center;
  font-size: calc(var(--or) * 24);
  color: var(--app-muted, #595959);
  line-height: 1.4;
}
</style>
