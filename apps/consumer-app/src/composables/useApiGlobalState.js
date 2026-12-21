import { computed, ref } from 'vue'
import { classifyApiError, getGlobalStatePreset } from '../utils/global-state.js'

/**
 * 页面级公共状态：根据真实 API 错误设置 B17 状态，保留列表数据不盲目清空。
 */
export function useApiGlobalState(defaultKind = '') {
  const state = ref(defaultKind ? getGlobalStatePreset(defaultKind) : null)
  const busy = ref(false)

  const visible = computed(() => Boolean(state.value))
  const kind = computed(() => state.value?.kind || '')

  function clearState() {
    state.value = null
  }

  function setFromError(err, { preserveData = true } = {}) {
    const mapped = classifyApiError(err)
    if (!mapped) {
      state.value = null
      return null
    }
    state.value = mapped
    return { mapped, preserveData }
  }

  function setKind(kindName) {
    state.value = getGlobalStatePreset(kindName)
  }

  return {
    state,
    busy,
    visible,
    kind,
    clearState,
    setFromError,
    setKind,
  }
}
