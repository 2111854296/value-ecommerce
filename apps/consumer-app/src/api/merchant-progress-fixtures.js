/**
 * 商家入驻申请进度 UI 预览（B14-06）。
 * preview=true；审核事件仅服务端字段；不推断期限/结果；不泄露身份资料。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function formatTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return String(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

const APPLICATIONS = {
  'app-001': {
    id: 'app-001',
    application_no: 'MJ20260321001',
    shop_name_masked: '某某生活馆',
    status: 'processing',
    status_label: '审核中',
    status_tone: 'processing',
    submitted_at: '2026-03-21T09:00:00+08:00',
    notice: '审核进度以服务端事件为准，不推断完成时间或结果。',
    materials_summary: [
      { label: '主体类型', value: '已提交（摘要）' },
      { label: '经营类目', value: '已提交（摘要）' },
      { label: '证照材料', value: '已提交（不展示原文）' },
    ],
    timeline: [
      {
        id: 'e1',
        title: '已提交申请',
        time: '2026-03-21 09:00',
        description: '申请已受理编号。',
        done: true,
      },
      {
        id: 'e2',
        title: '资料核验中',
        time: '2026-03-21 11:20',
        description: '平台正在核验提交资料。',
        done: true,
      },
      {
        id: 'e3',
        title: '等待审核结论',
        time: '',
        description: '正式结论尚未下发。',
        done: false,
      },
    ],
    action: {
      enabled: true,
      label: '返回入驻说明',
      path: '/pages/merchant-join/index',
    },
  },
  'app-partial': {
    id: 'app-partial',
    application_no: 'MJ20260315002',
    shop_name_masked: '某品牌门店',
    status: 'partial',
    status_label: '待补充资料',
    status_tone: 'partial',
    submitted_at: '2026-03-15T14:30:00+08:00',
    notice: '如需补件，仅展示服务端授权提示，不推断具体证照要求，不展示身份原件。',
    materials_summary: [
      { label: '主体类型', value: '已提交（摘要）' },
      { label: '经营类目', value: '待补充（服务端提示）' },
      { label: '证照材料', value: '部分待补充（不展示原文）' },
    ],
    timeline: [
      {
        id: 'e1',
        title: '已提交申请',
        time: '2026-03-15 14:30',
        description: '申请已受理。',
        done: true,
      },
      {
        id: 'e2',
        title: '需补充资料',
        time: '2026-03-16 10:00',
        description: '服务端提示：请按入驻说明补充授权资料（预览示例，非正式结论）。',
        done: true,
      },
      {
        id: 'e3',
        title: '等待重新提交',
        time: '',
        description: '补件结果以再次核验为准。',
        done: false,
      },
    ],
    action: {
      enabled: true,
      label: '查看入驻说明',
      path: '/pages/merchant-join/index',
    },
  },
}

export function buildMerchantProgress(id, {
  queryFailed = false,
  unavailable = false,
  demo = '',
} = {}) {
  const appId = String(id || demo || 'app-001').trim() || 'app-001'
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 非正式审核结果；不泄露身份资料',
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '入驻进度服务尚未接入',
        description: '进度接口未开放，暂不可查看。',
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
        title: '入驻进度加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  const key = demo === 'partial' ? 'app-partial' : (APPLICATIONS[appId] ? appId : 'app-001')
  const row = clone(APPLICATIONS[key])

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    item: {
      ...row,
      submitted_at_label: formatTime(row.submitted_at),
      /** 明确不返回身份证号/执照全文等敏感原文 */
      identity_redacted: true,
      preview: true,
    },
  }
}
