/**
 * UI 预览贡献值总览/明细。余额/流水/时间/核验状态由接口下发；
 * 不计算兑换比例或收益公式。preview=true 仅为界面验收。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

function formatInteger(value) {
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  return num.toLocaleString('en-US')
}

function formatDelta(value) {
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  if (num > 0) return `+${num}`
  if (num < 0) return `−${Math.abs(num)}`
  return '0'
}

const LEDGER_TABS = [
  { id: 'all', label: '全部' },
  { id: 'earn', label: '获得' },
  { id: 'use', label: '使用' },
  { id: 'adjust', label: '调整' },
]

function buildSeedEntries() {
  // 示例仅用于隔离 UI fixture；核验状态由字段下发，不默认生产核验
  return [
    {
      id: 'fixture-entry-1',
      title: '购物消费',
      occurred_at: '2026-12-05 10:24',
      delta: 120,
      display_delta: '+120',
      icon: 'cart',
      category: 'earn',
      verified: true,
      verified_label: '已核验',
      preview: true,
    },
    {
      id: 'fixture-entry-2',
      title: '完成任务',
      occurred_at: '2026-12-04 20:18',
      delta: 50,
      display_delta: '+50',
      icon: 'calendar',
      category: 'earn',
      verified: true,
      verified_label: '已核验',
      preview: true,
    },
    {
      id: 'fixture-entry-3',
      title: '观看视频',
      occurred_at: '2026-12-04 09:36',
      delta: 20,
      display_delta: '+20',
      icon: 'play',
      category: 'earn',
      verified: true,
      verified_label: '已核验',
      preview: true,
    },
    {
      id: 'fixture-entry-4',
      title: '参与活动',
      occurred_at: '2026-12-03 15:21',
      delta: 200,
      display_delta: '+200',
      icon: 'gift',
      category: 'earn',
      verified: true,
      verified_label: '已核验',
      preview: true,
    },
    {
      id: 'fixture-entry-5',
      title: '购物消费',
      occurred_at: '2026-12-02 11:08',
      delta: -100,
      display_delta: '−100',
      icon: 'cart',
      category: 'use',
      verified: true,
      verified_label: '已核验',
      preview: true,
    },
    {
      id: 'fixture-entry-6',
      title: '系统调整',
      occurred_at: '2026-12-01 18:30',
      delta: 80,
      display_delta: '+80',
      icon: 'ledger',
      category: 'adjust',
      verified: true,
      verified_label: '已核验',
      preview: true,
    },
  ]
}

function buildSeedAccount() {
  return {
    balance: 12560,
    display_balance: '12,560',
    balance_label: '我的贡献值',
    balance_note: '数据仅为演示，不承诺收益',
    unit: 'point',
    policy_confirmed: false,
    entries: buildSeedEntries(),
    shortcuts: [
      { id: 'ledger', label: '明细记录', icon: 'ledger', path: '/pages/ledger/index' },
      { id: 'rules', label: '规则说明', icon: 'rules', path: '/pages/rules/index' },
      { id: 'coupons', label: '代金券', icon: 'voucher', path: '/pages/coupons/index' },
      { id: 'help', label: '常见问题', icon: 'help', path: '/pages/support/index' },
    ],
    benefit: {
      available: true,
      title: '贡献价值 · 享更多权益',
      subtitle: '参与平台活动，获取更多贡献值',
      path: '/pages/gifts/index',
      blocked: true,
      blocked_reason: '权益活动入口待正式规则确认，未开放领取。',
      preview: true,
    },
    footer_note: '以上数据为界面示例，具体以平台实际记录为准。',
    ledger_footer_note: '以上为示例记录，具体以平台实际数据为准。',
    source: 'ui_fixture',
    preview: true,
    note: '贡献值规则未确认；余额与流水为 UI 预览样例，不构成收益或兑换承诺。',
  }
}

let accountState = null

export function resetContributionFixtureState() {
  accountState = clone(buildSeedAccount())
  return accountState
}

function ensureAccount() {
  if (!accountState) resetContributionFixtureState()
  return accountState
}

function normalizeEntry(entry) {
  return {
    ...entry,
    display_delta: entry.display_delta || formatDelta(entry.delta),
    verified: Boolean(entry.verified),
    verified_label: entry.verified ? (entry.verified_label || '已核验') : (entry.verified_label || ''),
  }
}

export function buildContributionAccount() {
  const account = ensureAccount()
  return {
    balance: account.balance,
    display_balance: account.display_balance || formatInteger(account.balance),
    balance_label: account.balance_label || '我的贡献值',
    balance_note: account.balance_note || '',
    unit: account.unit || 'point',
    policy_confirmed: Boolean(account.policy_confirmed),
    shortcuts: clone(account.shortcuts || []),
    benefit: account.benefit ? clone(account.benefit) : null,
    footer_note: account.footer_note || '',
    source: 'ui_fixture',
    preview: true,
    note: account.note || '',
  }
}

export function buildContributionEntries({
  category = 'all',
  page = 1,
  pageSize = 20,
} = {}) {
  const account = ensureAccount()
  const tab = String(category || 'all')
  let filtered = clone(account.entries || [])
  if (tab !== 'all') {
    filtered = filtered.filter((entry) => entry.category === tab)
  }

  const safePage = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(50, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (safePage - 1) * size
  const slice = filtered.slice(start, start + size).map(normalizeEntry)

  return {
    items: slice,
    tabs: LEDGER_TABS.map((item) => ({ ...item })),
    category: tab,
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated: filtered.length > start + size,
    footer_note: account.ledger_footer_note || account.footer_note || '',
    source: 'ui_fixture',
    preview: true,
    note: '贡献值明细为 UI 预览样例；类别/金额/核验状态以服务端为准，不构成收益承诺。',
  }
}

export function buildContributionOverview() {
  const account = buildContributionAccount()
  const entries = buildContributionEntries({ category: 'all', page: 1, pageSize: 3 })
  return {
    account,
    recent_entries: entries.items,
    entries_truncated: entries.truncated || entries.total > entries.items.length,
    source: 'ui_fixture',
    preview: true,
    note: account.note,
  }
}

/**
 * 规则说明预览：文案为设计参考隔离样例，policy_confirmed=false。
 * 不包含计算/兑换公式；可跳转入口仅返回已确认路由。
 */
export function buildContributionRules() {
  return {
    policy_confirmed: false,
    hero: {
      title: '关于贡献值',
      subtitle: '了解获取、核验与查询等相关说明',
      illustration: 'clipboard',
    },
    sections: [
      {
        id: 'source',
        icon: 'layers',
        title: '贡献值来源',
        description: '通过购物消费、完成任务、观看视频、参与平台活动等获得。',
        // 无已确认详情路由，不返回 path，前端不展示箭头
      },
      {
        id: 'verify',
        icon: 'shield',
        title: '核验与生效',
        description: '贡献值会根据平台规则进行核验，核验通过后计入账户。',
      },
      {
        id: 'records',
        icon: 'record',
        title: '记录查询',
        description: '可在“贡献值明细”中查看获得、使用、调整等记录。',
        path: '/pages/ledger/index',
      },
    ],
    notice: {
      id: 'notice',
      icon: 'info',
      title: '温馨提示',
      bullets: [
        '本页为功能说明，不展示具体计算或兑换公式。',
        '贡献值的获取、使用及相关规则，以平台正式发布的规则为准。',
        '页面数据仅为演示，不承诺收益。',
      ],
    },
    source: 'ui_fixture',
    preview: true,
    note: '贡献值正式规则未确认；本页为 UI 预览说明，不含计算/兑换公式，不构成收益承诺。',
  }
}
