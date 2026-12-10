/**
 * 消息中心 UI 预览。
 * 标题/摘要/时间/未读状态由本接口显式下发；
 * 全部已读仅经真实写入结果确认；查询失败不改变已读；preview=true。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildSeedItems() {
  return [
    {
      message_id: 'msg-001',
      type: 'system',
      type_label: '系统通知',
      title: '平台服务通知',
      summary: '请查看最新服务说明。',
      time_label: '10:30',
      unread: true,
      unread_label: '未读',
      icon: 'bell',
      detail: {
        available: true,
        path: '/pages/notification/index?id=msg-001',
        message: '',
      },
      preview: true,
    },
    {
      message_id: 'msg-002',
      type: 'order',
      type_label: '订单消息',
      title: '订单状态更新',
      summary: '您的订单有新的状态更新。',
      time_label: '昨天',
      unread: true,
      unread_label: '未读',
      icon: 'order',
      order_id: 'fixture-order-001',
      detail: {
        available: true,
        path: '/pages/notification/index?id=msg-002',
        message: '',
      },
      preview: true,
    },
    {
      message_id: 'msg-003',
      type: 'system',
      type_label: '系统通知',
      title: '账户安全提醒',
      summary: '请及时核对您的账户信息。',
      time_label: '12月08日',
      unread: false,
      unread_label: '',
      icon: 'bell',
      detail: {
        available: true,
        path: '/pages/notification/index?id=msg-003',
        message: '',
      },
      preview: true,
    },
  ]
}

let messageCenterState = null

export function resetMessageCenterFixtureState() {
  messageCenterState = clone(buildSeedItems())
  return messageCenterState
}

function ensureMessages() {
  if (!messageCenterState) resetMessageCenterFixtureState()
  return messageCenterState
}

function buildCategories(items) {
  const unreadByType = {
    system: items.some((item) => item.type === 'system' && item.unread),
    order: items.some((item) => item.type === 'order' && item.unread),
    chat: false,
  }
  return [
    {
      key: 'system',
      label: '系统通知',
      icon: 'bell',
      has_unread: unreadByType.system,
      action: 'filter',
    },
    {
      key: 'order',
      label: '订单消息',
      icon: 'order',
      has_unread: unreadByType.order,
      action: 'filter',
    },
    {
      key: 'chat',
      label: '私信',
      icon: 'chat',
      has_unread: unreadByType.chat,
      action: 'navigate',
      navigate: {
        available: false,
        path: '/pages/message-chats/index',
        message: '私信会话列表尚未接入（B11-03）',
      },
    },
  ]
}

/**
 * @param {{ page?: number, pageSize?: number, unreadOnly?: boolean, type?: string, unavailable?: boolean, empty?: boolean }} [options]
 */
export function buildMessageCenterList({
  page = 1,
  pageSize = 20,
  unreadOnly = false,
  type = '',
  unavailable = false,
  empty = false,
} = {}) {
  if (unavailable) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      categories: buildCategories([]),
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      unread_total: 0,
      has_more: false,
      filter: { unread_only: false, type: '' },
      section_label: '全部消息',
      unread_filter_label: '仅看未读',
      mark_all_read_supported: false,
      error: {
        title: '消息加载失败',
        description: '请检查网络连接后重试',
        retryable: true,
      },
      note: '静态设计示例 · 非真实消息',
    }
  }

  const all = ensureMessages()

  if (empty) {
    return {
      contract_ready: true,
      query_ok: true,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      categories: buildCategories([]),
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      unread_total: 0,
      has_more: false,
      filter: { unread_only: false, type: '' },
      section_label: '全部消息',
      unread_filter_label: '仅看未读',
      mark_all_read_supported: true,
      empty: {
        title: '暂无消息',
        description: '新的通知将在这里显示',
      },
      note: '静态设计示例 · 非真实消息',
    }
  }

  let filtered = all.slice()
  const safeType = String(type || '').trim()
  if (safeType && safeType !== 'all') {
    filtered = filtered.filter((item) => item.type === safeType)
  }
  if (unreadOnly) {
    filtered = filtered.filter((item) => item.unread)
  }

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 20))
  const offset = (safePage - 1) * safeSize
  const slice = filtered.slice(offset, offset + safeSize)
  const unreadTotal = all.filter((item) => item.unread).length

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    categories: buildCategories(all),
    items: slice.map((item) => clone(item)),
    page: safePage,
    page_size: safeSize,
    total: filtered.length,
    unread_total: unreadTotal,
    has_more: offset + slice.length < filtered.length,
    filter: {
      unread_only: Boolean(unreadOnly),
      type: safeType || '',
    },
    section_label: unreadOnly ? '未读消息' : '全部消息',
    unread_filter_label: unreadOnly ? '查看全部' : '仅看未读',
    mark_all_read_supported: true,
    empty: filtered.length === 0
      ? {
          title: unreadOnly ? '暂无未读消息' : '暂无消息',
          description: unreadOnly ? '当前没有未读消息' : '新的通知将在这里显示',
        }
      : null,
    note: '静态设计示例 · 非真实消息',
    end_label: '— 已显示全部示例消息 —',
  }
}

/**
 * 全部已读：仅更新消息已读状态，查询失败场景禁止调用。
 */
export function markAllMessagesRead(payload = {}) {
  const scope = String(payload?.scope || 'all')
  const all = ensureMessages()
  const targets = all.filter((item) => {
    if (!item.unread) return false
    if (scope === 'all') return true
    return item.type === scope
  })

  if (!targets.length) {
    return {
      accepted: true,
      confirmed: true,
      marked_ids: [],
      failed_ids: [],
      results: [],
      message: '当前没有未读消息',
      source: 'ui_fixture',
      preview: true,
      policy_confirmed: false,
    }
  }

  const results = []
  const marked = []
  for (const item of targets) {
    item.unread = false
    item.unread_label = ''
    marked.push(item.message_id)
    results.push({
      message_id: item.message_id,
      read: true,
      message: '已标记已读',
    })
  }

  return {
    accepted: true,
    confirmed: true,
    marked_ids: marked,
    failed_ids: [],
    results,
    message: `已将 ${marked.length} 条消息标为已读`,
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
  }
}
