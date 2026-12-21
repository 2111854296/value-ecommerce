/**
 * 私信聊天详情 UI 预览。
 * before_id 向上游标分页；发送幂等靠 client_msg_id；preview=true。
 * 非真实私信；禁止跨账户；不伪造在线/已读；正式契约未确认前不得当生产数据。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function stripHtml(text) {
  return String(text || '').replace(/<\/?[^>]+>/g, '')
}

const OWNED_SESSIONS = new Set([
  'chat-sess-001',
  'chat-sess-002',
  'chat-sess-003',
  'chat-sess-004',
])

const PEERS = {
  'chat-sess-001': {
    peer_type: 'store',
    peer_name: '店铺客服',
    avatar_url: '',
    avatar_fallback: 'store',
  },
  'chat-sess-002': {
    peer_type: 'user',
    peer_name: '示例会话 A',
    avatar_url: '',
    avatar_fallback: 'user',
  },
  'chat-sess-003': {
    peer_type: 'store',
    peer_name: '示例生活店铺',
    avatar_url: '',
    avatar_fallback: 'store',
  },
  'chat-sess-004': {
    peer_type: 'user',
    peer_name: '示例会话 B',
    avatar_url: '',
    avatar_fallback: 'user',
  },
}

/** 按时间升序（旧 → 新）；分页取 before 之前的更旧一页 */
function buildSeedMessages(sessionId) {
  if (sessionId === 'chat-sess-001') {
    const rows = []
    const older = [
      ['m-001-01', 'in', '欢迎咨询示例店铺。', '12月09日 18:02'],
      ['m-001-02', 'out', '想了解一下活动规则。', '12月09日 18:02'],
      ['m-001-03', 'in', '活动以商品页说明为准。', '12月09日 18:02'],
      ['m-001-04', 'out', '好的，我再看看。', '12月09日 18:02'],
      ['m-001-05', 'in', '有问题随时留言。', '12月09日 18:10'],
      ['m-001-06', 'out', '收到。', '12月09日 18:10'],
      ['m-001-07', 'in', '昨晚的咨询记录可供参考。', '12月09日 21:20'],
      ['m-001-08', 'out', '谢谢提醒。', '12月09日 21:20'],
      ['m-001-09', 'in', '今日可继续咨询库存与发货。', '12月10日 09:05'],
      ['m-001-10', 'out', '好的。', '12月10日 09:05'],
      ['m-001-11', 'in', '您好，请问有什么可以帮您？', '12月10日 10:30'],
      ['m-001-12', 'out', '请问这个商品还有货吗？', '12月10日 10:30'],
      ['m-001-13', 'in', '您好，请以商品页面为准。', '12月10日 10:30'],
      ['m-001-14', 'out', '好的，谢谢。', '12月10日 10:30'],
    ]
    older.forEach(([id, direction, content, timeLabel], index) => {
      rows.push({
        message_id: id,
        session_id: sessionId,
        direction,
        content_type: 'text',
        content,
        time_label: timeLabel,
        sent_at: `2026-12-09T10:${String(index).padStart(2, '0')}:00+08:00`,
        status: 'sent',
        sender_avatar_fallback: direction === 'in' ? 'store' : 'user',
        client_msg_id: null,
      })
    })
    return rows
  }

  if (sessionId === 'chat-sess-002') {
    return [
      {
        message_id: 'm-002-01',
        session_id: sessionId,
        direction: 'in',
        content_type: 'text',
        content: '你好，方便聊一下吗？',
        time_label: '昨天 15:20',
        sent_at: '2026-12-09T15:20:00+08:00',
        status: 'sent',
        sender_avatar_fallback: 'user',
        client_msg_id: null,
      },
      {
        message_id: 'm-002-02',
        session_id: sessionId,
        direction: 'out',
        content_type: 'text',
        content: '收到，谢谢。',
        time_label: '昨天 15:22',
        sent_at: '2026-12-09T15:22:00+08:00',
        status: 'sent',
        sender_avatar_fallback: 'user',
        client_msg_id: null,
      },
    ]
  }

  if (sessionId === 'chat-sess-003') {
    return [
      {
        message_id: 'm-003-01',
        session_id: sessionId,
        direction: 'in',
        content_type: 'text',
        content: '门店服务可在本地生活频道查看。',
        time_label: '12月08日 11:00',
        sent_at: '2026-12-08T11:00:00+08:00',
        status: 'sent',
        sender_avatar_fallback: 'store',
        client_msg_id: null,
      },
    ]
  }

  if (sessionId === 'chat-sess-004') {
    return [
      {
        message_id: 'm-004-01',
        session_id: sessionId,
        direction: 'out',
        content_type: 'text',
        content: '好的，了解了。',
        time_label: '12月06日 16:40',
        sent_at: '2026-12-06T16:40:00+08:00',
        status: 'sent',
        sender_avatar_fallback: 'user',
        client_msg_id: null,
      },
    ]
  }

  return []
}

let chatDetailState = null
let messageSeq = 1000

function ensureState() {
  if (!chatDetailState) resetChatDetailFixtureState()
  return chatDetailState
}

export function resetChatDetailFixtureState() {
  messageSeq = 1000
  chatDetailState = {
    sessions: {},
    idempotency: {},
  }
  for (const id of OWNED_SESSIONS) {
    chatDetailState.sessions[id] = {
      peer: clone(PEERS[id]),
      messages: buildSeedMessages(id),
    }
  }
  return chatDetailState
}

function projectMessage(row) {
  return {
    message_id: row.message_id,
    session_id: row.session_id,
    direction: row.direction === 'out' ? 'out' : 'in',
    content_type: row.content_type || 'text',
    content: stripHtml(row.content),
    time_label: row.time_label || '',
    sent_at: row.sent_at || '',
    status: row.status || 'sent',
    sender_avatar_fallback: row.sender_avatar_fallback || (row.direction === 'in' ? 'store' : 'user'),
    client_msg_id: row.client_msg_id || null,
    preview: true,
  }
}

function baseMeta(sessionId, extra = {}) {
  const peer = PEERS[sessionId] || {
    peer_type: 'store',
    peer_name: '私信',
    avatar_url: '',
    avatar_fallback: 'store',
  }
  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    session_id: sessionId,
    peer: clone(peer),
    send_supported: true,
    attachment_supported: false,
    mark_read_on_view: false,
    online_status_available: false,
    read_receipt_available: false,
    note: '静态设计示例 · 非真实私信',
    ...extra,
  }
}

function deny(sessionId, error) {
  return {
    ...baseMeta(sessionId, {
      contract_ready: error.code !== 'UNAVAILABLE',
      query_ok: false,
      send_supported: false,
      items: [],
      has_more: false,
      next_before_id: '',
      page_size: 10,
      error,
    }),
  }
}

/**
 * @param {string} sessionId
 * @param {{
 *   before?: string,
 *   pageSize?: number,
 *   empty?: boolean,
 *   queryFailed?: boolean,
 *   unauthorized?: boolean,
 *   unavailable?: boolean,
 *   foreign?: boolean,
 *   failedDemo?: boolean,
 * }} [options]
 */
export function buildChatMessages(sessionId, {
  before = '',
  pageSize = 10,
  empty = false,
  queryFailed = false,
  unauthorized = false,
  unavailable = false,
  foreign = false,
  failedDemo = false,
} = {}) {
  const id = String(sessionId || '').trim()

  if (unauthorized) {
    return deny(id || 'unknown', {
      title: '请先登录',
      description: '登录后可查看本人私信。',
      retryable: false,
      code: 'UNAUTHENTICATED',
    })
  }

  if (unavailable) {
    return deny(id || 'unknown', {
      title: '私信服务尚未接入',
      description: '聊天详情接口未开放，暂不可查看。',
      retryable: true,
      code: 'UNAVAILABLE',
    })
  }

  if (queryFailed) {
    return deny(id || 'unknown', {
      title: '消息加载失败',
      description: '请检查网络后重新加载',
      retryable: true,
      code: 'QUERY_FAILED',
    })
  }

  if (!id || foreign || !OWNED_SESSIONS.has(id)) {
    return deny(id || 'unknown', {
      title: '无权查看该会话',
      description: '仅可查看本人参与的私信会话。',
      retryable: false,
      code: 'FORBIDDEN',
    })
  }

  const state = ensureState()
  const bucket = state.sessions[id]
  if (!bucket) {
    return deny(id, {
      title: '会话不存在',
      description: '该私信会话不可用。',
      retryable: false,
      code: 'NOT_FOUND',
    })
  }

  if (empty) {
    return {
      ...baseMeta(id),
      items: [],
      has_more: false,
      next_before_id: '',
      page_size: pageSize,
      empty: {
        title: '暂无聊天消息',
        description: '可以发送一条消息开始交流',
      },
    }
  }

  let all = bucket.messages.slice()

  if (failedDemo && !before) {
    // 仅首屏末条演示发送失败（不改写历史种子以外的幂等缓存）
    const last = all[all.length - 1]
    if (last && last.direction === 'out') {
      all = all.slice()
      all[all.length - 1] = {
        ...last,
        status: 'failed',
        content: last.content || '好的，谢谢。',
      }
    }
  }

  const safeSize = Math.min(50, Math.max(1, Number(pageSize) || 10))
  const beforeId = String(before || '').trim()

  let endExclusive = all.length
  if (beforeId) {
    const idx = all.findIndex((row) => row.message_id === beforeId)
    if (idx < 0) {
      return {
        ...baseMeta(id),
        items: [],
        has_more: false,
        next_before_id: beforeId,
        page_size: safeSize,
        error: {
          title: '历史消息游标无效',
          description: '请下拉重试或返回会话列表重新进入。',
          retryable: true,
          code: 'INVALID_CURSOR',
        },
        query_ok: false,
        send_supported: true,
      }
    }
    endExclusive = idx
  }

  const start = Math.max(0, endExclusive - safeSize)
  const slice = all.slice(start, endExclusive)
  const hasMore = start > 0
  const nextBefore = slice.length ? slice[0].message_id : beforeId

  return {
    ...baseMeta(id),
    items: slice.map(projectMessage),
    has_more: hasMore,
    next_before_id: hasMore ? nextBefore : '',
    page_size: safeSize,
    empty: null,
  }
}

/**
 * @param {string} sessionId
 * @param {{
 *   content?: string,
 *   clientMsgId?: string,
 *   forceFail?: boolean,
 *   unauthorized?: boolean,
 *   unavailable?: boolean,
 *   foreign?: boolean,
 * }} [options]
 */
export function sendChatMessage(sessionId, {
  content = '',
  clientMsgId = '',
  forceFail = false,
  unauthorized = false,
  unavailable = false,
  foreign = false,
} = {}) {
  const id = String(sessionId || '').trim()
  const text = stripHtml(String(content || '').trim())
  const clientId = String(clientMsgId || '').trim()

  if (unauthorized) {
    const err = new Error('请先登录后再发送')
    err.status = 401
    err.code = 'UNAUTHENTICATED'
    throw err
  }

  if (unavailable) {
    const err = new Error('私信发送接口尚未接入')
    err.status = 503
    err.code = 'UNAVAILABLE'
    throw err
  }

  if (!id || foreign || !OWNED_SESSIONS.has(id)) {
    const err = new Error('无权向该会话发送消息')
    err.status = 403
    err.code = 'FORBIDDEN'
    throw err
  }

  if (!text) {
    const err = new Error('消息内容不能为空')
    err.status = 400
    err.code = 'VALIDATION_ERROR'
    throw err
  }

  const state = ensureState()
  const bucket = state.sessions[id]
  if (!bucket) {
    const err = new Error('会话不存在')
    err.status = 404
    err.code = 'NOT_FOUND'
    throw err
  }

  if (clientId && state.idempotency[clientId]) {
    const cached = state.idempotency[clientId]
    return {
      confirmed: cached.status === 'sent',
      preview: true,
      policy_confirmed: false,
      message: projectMessage(cached),
      note: '幂等重放 · 非真实私信',
    }
  }

  const shouldFail = forceFail || text.includes('__FAIL__')
  messageSeq += 1
  const now = new Date()
  const hh = String(now.getHours()).padStart(2, '0')
  const mm = String(now.getMinutes()).padStart(2, '0')
  const row = {
    message_id: `m-local-${messageSeq}`,
    session_id: id,
    direction: 'out',
    content_type: 'text',
    content: text.replace(/__FAIL__/g, '').trim() || text,
    time_label: `${hh}:${mm}`,
    sent_at: now.toISOString(),
    status: shouldFail ? 'failed' : 'sent',
    sender_avatar_fallback: 'user',
    client_msg_id: clientId || null,
  }

  if (shouldFail) {
    // 失败不写入会话历史；仅返回失败投影供客户端保留原文重试
    const err = new Error('发送失败')
    err.status = 502
    err.code = 'SEND_FAILED'
    err.payload = {
      confirmed: false,
      preview: true,
      policy_confirmed: false,
      message: projectMessage(row),
      note: '静态设计示例 · 发送未成功',
    }
    throw err
  }

  bucket.messages.push(row)
  if (clientId) state.idempotency[clientId] = row

  return {
    confirmed: true,
    preview: true,
    policy_confirmed: false,
    message: projectMessage(row),
    note: '静态设计示例 · 非真实私信',
  }
}
