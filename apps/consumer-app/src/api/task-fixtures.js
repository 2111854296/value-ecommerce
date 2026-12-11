/**
 * 任务详情 / 完成记录 UI 预览（B14-02/03）。
 * preview=true；不推断奖励与完成；不将提交等同于完成。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const FILTERS = [
  { id: 'all', label: '全部' },
  { id: 'pending', label: '待确认' },
  { id: 'completed', label: '已完成' },
  { id: 'rejected', label: '未通过' },
]

const STATUS_META = {
  pending: { label: '待确认', tone: 'pending' },
  completed: { label: '已完成', tone: 'completed' },
  rejected: { label: '未通过', tone: 'rejected' },
}

const TASKS = [
  {
    id: 'task-signin',
    title: '每日签到',
    summary: '登录完成每日签到',
    status: 'available',
    status_label: '可参与',
    reward_display: '奖励以服务端核验为准',
    reward_confirmed: false,
    rules: [
      '每日仅可参与一次（以服务端为准）。',
      '完成条件与奖励数额由平台规则确认，前端不推断。',
    ],
    instructions: [
      '进入任务后按页面指引操作。',
      '提交成功不等于已完成或奖励到账。',
    ],
    action: {
      enabled: true,
      label: '去完成',
      path: '/pages/tasks/index',
      message: '',
    },
  },
  {
    id: 'task-video',
    title: '观看短视频',
    summary: '观看指定视频内容',
    status: 'available',
    status_label: '可参与',
    reward_display: '奖励以服务端核验为准',
    reward_confirmed: false,
    rules: [
      '有效观看条件待平台确认。',
      '仅播放或停留不代表完成。',
    ],
    instructions: [
      '从视频页进入指定内容。',
      '完成后返回任务页查看状态（以服务端为准）。',
    ],
    action: {
      enabled: true,
      label: '去观看',
      path: '/pages/video/index',
      message: '',
    },
  },
  {
    id: 'task-browse',
    title: '浏览商品',
    summary: '浏览推荐商品页面',
    status: 'unavailable',
    status_label: '暂不可用',
    reward_display: '—',
    reward_confirmed: false,
    rules: ['当前任务通道未开放。'],
    instructions: ['请稍后再试或选择其他任务。'],
    action: {
      enabled: false,
      label: '暂不可用',
      path: '',
      message: '任务通道尚未开放',
    },
  },
]

const RECORDS = [
  {
    id: 'tr-001',
    task_id: 'task-signin',
    title: '每日签到',
    status: 'completed',
    submitted_at: '2026-03-21T08:10:00+08:00',
    confirmed_at: '2026-03-21T08:10:05+08:00',
    reward_display: '+5（预览示例）',
    reward_confirmed: false,
    note: '预览样例，非正式到账',
  },
  {
    id: 'tr-002',
    task_id: 'task-video',
    title: '观看短视频',
    status: 'pending',
    submitted_at: '2026-03-21T09:20:00+08:00',
    confirmed_at: '',
    reward_display: '待核验',
    reward_confirmed: false,
    note: '已提交，等待服务端确认完成',
  },
  {
    id: 'tr-003',
    task_id: 'task-browse',
    title: '浏览商品',
    status: 'rejected',
    submitted_at: '2026-03-20T16:00:00+08:00',
    confirmed_at: '2026-03-20T16:05:00+08:00',
    reward_display: '未发放',
    reward_confirmed: false,
    note: '预览：未满足有效条件（示例）',
  },
  {
    id: 'tr-004',
    task_id: 'task-signin',
    title: '每日签到',
    status: 'completed',
    submitted_at: '2026-03-20T08:05:00+08:00',
    confirmed_at: '2026-03-20T08:05:03+08:00',
    reward_display: '+5（预览示例）',
    reward_confirmed: false,
    note: '预览样例，非正式到账',
  },
  {
    id: 'tr-005',
    task_id: 'task-video',
    title: '观看短视频',
    status: 'completed',
    submitted_at: '2026-03-19T21:00:00+08:00',
    confirmed_at: '2026-03-19T21:10:00+08:00',
    reward_display: '+8（预览示例）',
    reward_confirmed: false,
    note: '预览样例，非正式到账',
  },
  {
    id: 'tr-006',
    task_id: 'task-signin',
    title: '每日签到',
    status: 'pending',
    submitted_at: '2026-03-22T07:50:00+08:00',
    confirmed_at: '',
    reward_display: '待核验',
    reward_confirmed: false,
    note: '已提交，尚未确认完成',
  },
  {
    id: 'tr-007',
    task_id: 'task-browse',
    title: '浏览商品',
    status: 'completed',
    submitted_at: '2026-03-18T11:30:00+08:00',
    confirmed_at: '2026-03-18T11:40:00+08:00',
    reward_display: '+3（预览示例）',
    reward_confirmed: false,
    note: '预览样例，非正式到账',
  },
]

function formatTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return String(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function buildTaskDetail(id, {
  queryFailed = false,
  unavailable = false,
  forceUnavailableAction = false,
} = {}) {
  const taskId = String(id || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式任务政策',
    records_path: '/pages/task-records/index',
    records_label: '完成记录',
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '任务详情服务尚未接入',
        description: '详情接口未开放，暂不可查看。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }

  if (queryFailed) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: '任务详情加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let row = TASKS.find((t) => t.id === taskId) || TASKS[0]
  row = clone(row)
  if (forceUnavailableAction || row.status === 'unavailable') {
    row.action = {
      enabled: false,
      label: '暂不可用',
      path: '',
      message: '任务通道尚未开放',
    }
    row.status = 'unavailable'
    row.status_label = '暂不可用'
  }

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    item: {
      ...row,
      preview: true,
    },
  }
}

export function buildTaskRecords({
  page = 1,
  pageSize = 4,
  status = 'all',
  empty = false,
  queryFailed = false,
  unavailable = false,
} = {}) {
  const safeStatus = FILTERS.some((f) => f.id === status) ? status : 'all'
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式完成记录；提交≠完成',
    filters: clone(FILTERS),
    active_filter: safeStatus,
    filter_applied: true,
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '任务记录服务尚未接入',
        description: '列表接口未开放，暂不可查看。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }

  if (queryFailed) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      has_more: false,
      error: {
        title: '任务记录加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  let rows = empty ? [] : RECORDS.slice().sort(
    (a, b) => new Date(b.submitted_at) - new Date(a.submitted_at),
  )
  if (safeStatus !== 'all') rows = rows.filter((r) => r.status === safeStatus)

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 4))
  const offset = (safePage - 1) * safeSize
  const slice = rows.slice(offset, offset + safeSize)

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    items: slice.map((row) => {
      const meta = STATUS_META[row.status] || STATUS_META.pending
      return {
        id: row.id,
        task_id: row.task_id,
        title: row.title,
        status: row.status,
        status_label: meta.label,
        status_tone: meta.tone,
        submitted_at: row.submitted_at,
        submitted_at_label: formatTime(row.submitted_at),
        confirmed_at_label: formatTime(row.confirmed_at),
        reward_display: row.reward_display,
        reward_confirmed: row.reward_confirmed === true,
        note: row.note,
        detail: {
          available: true,
          path: `/pages/task-detail/index?id=${encodeURIComponent(row.task_id)}`,
        },
        preview: true,
      }
    }),
    page: safePage,
    page_size: safeSize,
    total: rows.length,
    has_more: offset + slice.length < rows.length,
    empty: rows.length === 0
      ? {
          title: '暂无任务记录',
          description: '完成任务并经服务端确认后显示在此',
          action_label: '去任务中心',
          action_path: '/pages/tasks/index',
        }
      : null,
  }
}
