import { ref } from 'vue'

/**
 * 统一分页查询状态：防重复请求、筛选重置、去重追加、乱序响应丢弃。
 * mode: 'load-more' | 'pager'
 */
export function usePagedList({
  pageSize = 20,
  keyOf = (item) => item?.id ?? item?.session_id ?? item?.message_id ?? item?.favorite_id,
} = {}) {
  const items = ref([])
  const page = ref(1)
  const total = ref(null)
  const hasMore = ref(false)
  const loading = ref(false)
  const loadingMore = ref(false)
  const error = ref(null)
  const queryOk = ref(false)
  const scrollTop = ref(0)
  let requestSeq = 0

  function resetList() {
    items.value = []
    page.value = 1
    total.value = null
    hasMore.value = false
    error.value = null
    queryOk.value = false
    scrollTop.value = 0
  }

  function mergeUnique(existing, incoming) {
    const seen = new Set(existing.map((row) => keyOf(row)).filter(Boolean))
    const next = existing.slice()
    for (const row of incoming) {
      const key = keyOf(row)
      if (!key || seen.has(key)) continue
      seen.add(key)
      next.push(row)
    }
    return next
  }

  /**
   * @param {(args: { page: number, pageSize: number }) => Promise<{
   *   items?: any[],
   *   page?: number,
   *   page_size?: number,
   *   total?: number,
   *   has_more?: boolean,
   *   truncated?: boolean,
   * }>} fetcher
   * @param {{ append?: boolean }} [options]
   */
  async function runFetch(fetcher, { append = false } = {}) {
    const seq = ++requestSeq
    const nextPage = append ? page.value + 1 : 1
    if (append) {
      if (!hasMore.value || loadingMore.value || loading.value) return null
      loadingMore.value = true
    } else {
      loading.value = true
      if (!append) error.value = null
    }

    try {
      const data = await fetcher({ page: nextPage, pageSize })
      if (seq !== requestSeq) return null

      const list = Array.isArray(data?.items) ? data.items : []
      const reportedPage = Number(data?.page) || nextPage
      const reportedSize = Number(data?.page_size) || pageSize
      const reportedTotal = data?.total == null ? null : Number(data.total)
      const more = data?.has_more != null
        ? Boolean(data.has_more)
        : (data?.truncated != null
          ? Boolean(data.truncated)
          : (reportedTotal != null
            ? reportedPage * reportedSize < reportedTotal
            : list.length >= reportedSize))

      if (append) {
        items.value = mergeUnique(items.value, list)
      } else {
        items.value = mergeUnique([], list)
        scrollTop.value = 0
      }
      page.value = reportedPage
      total.value = Number.isFinite(reportedTotal) ? reportedTotal : null
      hasMore.value = more
      queryOk.value = true
      error.value = null
      return data
    } catch (err) {
      if (seq !== requestSeq) return null
      if (!append) {
        items.value = []
        queryOk.value = false
        hasMore.value = false
        error.value = err
      }
      throw err
    } finally {
      if (seq === requestSeq) {
        loading.value = false
        loadingMore.value = false
      }
    }
  }

  function reload(fetcher) {
    return runFetch(fetcher, { append: false })
  }

  function loadMore(fetcher) {
    return runFetch(fetcher, { append: true })
  }

  /** 筛选/搜索变化：重置并重新查询 */
  function resetAndReload(fetcher) {
    resetList()
    return reload(fetcher)
  }

  return {
    items,
    page,
    total,
    hasMore,
    loading,
    loadingMore,
    error,
    queryOk,
    scrollTop,
    pageSize,
    resetList,
    reload,
    loadMore,
    resetAndReload,
  }
}
