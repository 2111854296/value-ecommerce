/**
 * 通知详情 UI 预览。
 * 标题/分类/时间/正文由本接口显式下发；纯文本，不执行 HTML；
 * 详情查询失败不标已读；仅授权关联订单可跳转；preview=true。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const NOTICES = {
  'msg-001': {
    message_id: 'msg-001',
    type: 'system',
    type_label: '系统通知',
    icon: 'bell',
    title: '平台服务通知',
    published_at: '2026-12-09 10:30',
    time_label: '2026-12-09 10:30',
    body: '亲爱的用户：\n感谢您使用价值电商。\n平台服务说明已更新，请留意后续发布的正式通知及相关服务说明。\n感谢您的理解与支持。',
    signature: '价值电商平台',
    unread: true,
    mark_read_on_view: true,
    mark_read_supported: true,
    order: null,
    info_hint: '通知内容以实际服务端发布为准',
    preview: true,
  },
  'msg-002': {
    message_id: 'msg-002',
    type: 'order',
    type_label: '订单消息',
    icon: 'order',
    title: '订单状态更新',
    published_at: '2026-12-09 10:30',
    time_label: '2026-12-09 10:30',
    body: '您好，您的订单状态有新的更新。请前往订单详情查看最新信息。具体订单状态以订单详情为准。',
    signature: '',
    unread: true,
    mark_read_on_view: true,
    mark_read_supported: true,
    order: {
      available: true,
      order_id: 'fixture-order-001',
      label: '查看订单详情',
      path: '/pages/order/index?id=fixture-order-001',
      authorized: true,
    },
    info_hint: '通知内容以实际服务端发布为准',
    preview: true,
  },
  'msg-003': {
    message_id: 'msg-003',
    type: 'system',
    type_label: '系统通知',
    icon: 'bell',
    title: '账户安全提醒',
    published_at: '2026-12-08 18:20',
    time_label: '2026-12-08 18:20',
    body: '请及时核对您的账户信息。如发现异常登录或敏感操作，请尽快修改密码并联系客服。',
    signature: '价值电商平台',
    unread: false,
    mark_read_on_view: true,
    mark_read_supported: true,
    order: null,
    info_hint: '通知内容以实际服务端发布为准',
    preview: true,
  },
}

const readMarks = new Set()

export function resetNotificationDetailFixtureState() {
  readMarks.clear()
  return true
}

/**
 * @param {{ id?: string, unavailable?: boolean, unauthorized?: boolean, notFound?: boolean }} [options]
 */
export function buildNotificationDetail({
  id = '',
  unavailable = false,
  unauthorized = false,
  notFound = false,
} = {}) {
  if (unavailable) {
    return {
      contract_ready: false,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      notice: null,
      error: {
        title: '通知加载失败',
        description: '请检查网络连接后重试',
        retryable: true,
        code: 'UNAVAILABLE',
      },
      note: '静态设计示例 · 非真实通知',
    }
  }

  const messageId = String(id || '').trim()
  if (!messageId || notFound || !NOTICES[messageId]) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      notice: null,
      error: {
        title: '通知不存在或已失效',
        description: '请返回消息中心后重试',
        retryable: false,
        code: 'NOT_FOUND',
      },
      note: '静态设计示例 · 非真实通知',
    }
  }

  if (unauthorized) {
    return {
      contract_ready: true,
      query_ok: false,
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      notice: null,
      error: {
        title: '无权查看该通知',
        description: '请确认登录账号后重试',
        retryable: false,
        code: 'FORBIDDEN',
      },
      note: '静态设计示例 · 非真实通知',
    }
  }

  const notice = clone(NOTICES[messageId])
  if (readMarks.has(messageId)) {
    notice.unread = false
  }

  return {
    contract_ready: true,
    query_ok: true,
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    notice,
    error: null,
    note: '静态设计示例 · 非真实通知',
  }
}

/**
 * 详情读取成功后的已读标记；查询失败场景禁止调用。
 * @param {{ message_id?: string }} payload
 */
export function markNotificationRead(payload = {}) {
  const messageId = String(payload?.message_id || '').trim()
  if (!messageId || !NOTICES[messageId]) {
    const error = new Error('通知不存在，无法标记已读')
    error.status = 404
    error.code = 'NOT_FOUND'
    throw error
  }
  readMarks.add(messageId)
  return {
    accepted: true,
    confirmed: true,
    message_id: messageId,
    read: true,
    message: '已标记已读',
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
  }
}
