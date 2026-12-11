/**
 * 私信会话列表 UI 预览。
 * 会话字段由本接口显式下发；列表读取不写入已读；preview=true。
 * 非真实私信；禁止跨账户数据；正式契约未确认前不得当生产数据。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function buildSeedSessions() {
  return [
    {
      session_id: 'chat-sess-001',
      peer_type: 'store',
      peer_name: '示例优选店铺',
      avatar_url: '',
      avatar_fallback: 'store',
      last_message_type: 'text',
      last_message_summary: '您好，商品咨询请留言。',
      time_label: '10:30',
      unread_count: 2,
      chat: {
        available: true,
        path: '/pages/message-chat/index?id=chat-sess-001',
        message: '',
      },
      preview: true,
    },
    {
      session_id: 'chat-sess-002',
      peer_type: 'user',
      peer_name: '示例会话 A',
      avatar_url: '',
      avatar_fallback: 'user',
      last_message_type: 'text',
      last_message_summary: '收到，谢谢。',
      time_label: '昨天',
      unread_count: 1,
      chat: {
        available: true,
        path: '/pages/message-chat/index?id=chat-sess-002',
        message: '',
      },
      preview: true,
    },
    {
      session_id: 'chat-sess-003',
      peer_type: 'store',
      peer_name: '示例生活店铺',
      avatar_url: '',
      avatar_fallback: 'store',
      last_message_type: 'image',
      last_message_summary: '[图片]',
      time_label: '12月08日',
      unread_count: 0,
      chat: {
        available: true,
        path: '/pages/message-chat/index?id=chat-sess-003',
        message: '',
      },
      preview: true,
    },
    {
      session_id: 'chat-sess-004',
      peer_type: 'user',
      peer_name: '示例会话 B',
      avatar_url: '',
      avatar_fallback: 'user',
      last_message_type: 'text',
      last_message_summary: '好的，了解了。',
      time_label: '12月06日',
      unread_count: 0,
      chat: {
        available: true,
        path: '/pages/message-chat/index?id=chat-sess-004',
        message: '',
      },
      preview: true,
    },
  ]
}

let chatSessionsState = null

export function resetChatSessionsFixtureState() {
  chatSessionsState = clone(buildSeedSessions())
  return chatSessionsState
}

function ensureSessions() {
  if (!chatSessionsState) resetChatSessionsFixtureState()
  return chatSessionsState
}

function summarizeMessage(item) {
  if (!item) return ''
  if (item.last_message_type === 'image') {
    // 图片消息仅展示类型摘要，不渲染图片内容或未校验 HTML
    return item.last_message_summary || '[图片]'
  }
  const raw = String(item.last_message_summary || '')
  return raw.replace(/<\/?[^>]+>/g, '')
}

function projectSession(item) {
  const unread = Math.max(0, Number(item.unread_count) || 0)
  return {
    session_id: item.session_id,
    peer_type: item.peer_type,
    peer_name: item.peer_name,
    avatar_url: item.avatar_url || '',
    avatar_fallback: item.avatar_fallback || (item.peer_type === 'store' ? 'store' : 'user'),
    last_message_type: item.last_message_type || 'text',
    last_message_summary: summarizeMessage(item),
    time_label: item.time_label || '',
    unread_count: unread,
    unread_label: unread > 0 ? `未读 ${unread}` : '',
    chat: clone(item.chat || { available: false, message: '私信聊天详情尚未接入（B11-04）' }),
    preview: true,
  }
}

/**
 * @param {{
 *   page?: number,
 *   pageSize?: number,
 *   unreadOnly?: boolean,
 *   unavailable?: boolean,
 *   queryFailed?: boolean,
 *   empty?: boolean,
 *   unauthorized?: boolean,
 * }} [options]
 */
export function buildChatSessionsList({
  page = 1,
  pageSize = 20,
  unreadOnly = false,
  unavailable = false,
  queryFailed = false,
  empty = false,
  unauthorized = false,
} = {}) {
  if (unauthorized) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      unread_session_total: 0,
      unread_message_total: 0,
      has_more: false,
      filter: { unread_only: false },
      mark_read_on_list: false,
      error: {
        title: '请先登录',
        description: '登录后可查看本人私信会话。',
        retryable: false,
        code: 'UNAUTHENTICATED',
      },
      note: '静态设计示例 · 非真实私信',
    }
  }

  if (unavailable) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      unread_session_total: 0,
      unread_message_total: 0,
      has_more: false,
      filter: { unread_only: false },
      mark_read_on_list: false,
      error: {
        title: '私信服务尚未接入',
        description: '会话列表接口未开放，暂不可查询私信。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
      note: '静态设计示例 · 非真实私信',
    }
  }

  if (queryFailed) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      unread_session_total: 0,
      unread_message_total: 0,
      has_more: false,
      filter: { unread_only: false },
      mark_read_on_list: false,
      error: {
        title: '会话加载失败',
        description: '请检查网络连接后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
      note: '静态设计示例 · 非真实私信',
    }
  }

  const all = ensureSessions()

  if (empty) {
    return {
      contract_ready: true,
      query_ok: true,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      items: [],
      page: 1,
      page_size: pageSize,
      total: 0,
      unread_session_total: 0,
      unread_message_total: 0,
      has_more: false,
      filter: { unread_only: Boolean(unreadOnly) },
      mark_read_on_list: false,
      empty: {
        title: unreadOnly ? '暂无未读会话' : '暂无私信',
        description: unreadOnly ? '当前没有未读会话' : '新的会话将在这里显示',
      },
      note: '静态设计示例 · 非真实私信',
    }
  }

  // 列表读取不得改写未读；仅过滤投影
  let filtered = all.slice()
  if (unreadOnly) {
    filtered = filtered.filter((item) => Number(item.unread_count) > 0)
  }

  const safePage = Math.max(1, Number(page) || 1)
  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 20))
  const offset = (safePage - 1) * safeSize
  const slice = filtered.slice(offset, offset + safeSize)

  const unreadSessions = all.filter((item) => Number(item.unread_count) > 0)
  const unreadMessageTotal = all.reduce((sum, item) => sum + Math.max(0, Number(item.unread_count) || 0), 0)

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    items: slice.map((item) => projectSession(item)),
    page: safePage,
    page_size: safeSize,
    total: filtered.length,
    unread_session_total: unreadSessions.length,
    unread_message_total: unreadMessageTotal,
    has_more: offset + slice.length < filtered.length,
    filter: {
      unread_only: Boolean(unreadOnly),
    },
    mark_read_on_list: false,
    empty: filtered.length === 0
      ? {
          title: unreadOnly ? '暂无未读会话' : '暂无私信',
          description: unreadOnly ? '当前没有未读会话' : '新的会话将在这里显示',
        }
      : null,
    note: '静态设计示例 · 非真实私信',
    end_label: '— 已显示全部示例会话 —',
  }
}
