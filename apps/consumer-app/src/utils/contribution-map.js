/**
 * C09-1 贡献值投影：仅展示契约字段，不编造兑换/收益/类别。
 * 兼容本地 overview fixture（含 display_balance / title / category）。
 */

function formatInteger(value) {
  const text = value == null ? '' : String(value).trim()
  if (/^-?[0-9]+$/.test(text)) {
    const neg = text.startsWith('-')
    const digits = neg ? text.slice(1) : text
    const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
    return neg ? `-${grouped}` : grouped
  }
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  return num.toLocaleString('en-US')
}

function formatDelta(value) {
  const text = value == null ? '' : String(value).trim()
  if (/^-?[0-9]+$/.test(text)) {
    if (text === '0') return '0'
    if (text.startsWith('-')) return `−${formatInteger(text.slice(1))}`
    return `+${formatInteger(text)}`
  }
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  if (num > 0) return `+${num}`
  if (num < 0) return `−${Math.abs(num)}`
  return '0'
}

function formatOccurredAt(value) {
  if (value == null || value === '') return ''
  const raw = String(value)
  const d = new Date(raw)
  if (!Number.isNaN(d.getTime())) {
    const pad = (n) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
  }
  return raw
}

const DEFAULT_SHORTCUTS = [
  { id: 'ledger', label: '明细记录', icon: 'ledger', path: '/pages/ledger/index' },
  { id: 'rules', label: '规则说明', icon: 'rules', path: '/pages/rules/index' },
  { id: 'coupons', label: '代金券', icon: 'voucher', path: '/pages/coupons/index' },
  { id: 'help', label: '常见问题', icon: 'help', path: '/pages/faq/index' },
]

export function mapContributionEntry(item) {
  if (!item || typeof item !== 'object') return null
  const delta = item.delta_units != null ? item.delta_units : item.delta
  const id = item.revision != null
    ? String(item.revision)
    : (item.id != null ? String(item.id) : `${item.created_at || ''}-${delta}`)
  const deltaNum = Number(delta)
  let category = item.category
  if (!category && Number.isFinite(deltaNum)) {
    category = deltaNum < 0 ? 'use' : (deltaNum > 0 ? 'earn' : 'adjust')
  }
  return {
    id,
    title: item.title || '贡献值变动',
    occurred_at: formatOccurredAt(item.created_at || item.occurred_at),
    delta: Number.isFinite(deltaNum) ? deltaNum : delta,
    display_delta: item.display_delta || formatDelta(delta),
    icon: item.icon || 'ledger',
    category: category || 'all',
    revision: item.revision != null ? String(item.revision) : '',
    before_units: item.before_units != null ? String(item.before_units) : '',
    after_units: item.after_units != null ? String(item.after_units) : '',
  }
}

export function mapContributionAccount(account) {
  if (!account || typeof account !== 'object') return null
  const balance = account.balance_units != null ? account.balance_units : account.balance
  const shortcuts = Array.isArray(account.shortcuts) && account.shortcuts.length
    ? account.shortcuts
    : DEFAULT_SHORTCUTS
  return {
    balance,
    display_balance: account.display_balance || formatInteger(balance),
    balance_label: account.balance_label || '我的贡献值',
    balance_note: account.balance_note
      || (account.preview ? '' : '账本整数单位，不含兑换或收益说明'),
    revision: account.revision != null ? String(account.revision) : '',
    created_at: account.created_at || '',
    shortcuts,
    benefit: account.benefit && account.benefit.available !== false ? account.benefit : null,
    footer_note: account.footer_note || '',
    preview: Boolean(account.preview),
    note: account.note || '',
  }
}

export function buildContributionOverviewFromC09(accountRaw, entriesRaw) {
  const account = mapContributionAccount(accountRaw)
  if (!account) return null
  const items = Array.isArray(entriesRaw?.items)
    ? entriesRaw.items.map(mapContributionEntry).filter(Boolean)
    : []
  return {
    account,
    recent_entries: items.slice(0, 5),
    entries_truncated: entriesRaw?.total != null
      ? Number(entriesRaw.total) > items.length
      : Boolean(entriesRaw?.truncated),
    preview: Boolean(account.preview),
    note: account.note || '',
  }
}

export function emptyContributionOverview(message = '') {
  return {
    account: {
      balance: null,
      display_balance: '—',
      balance_label: '我的贡献值',
      balance_note: message || '暂无可用贡献值账户',
      shortcuts: DEFAULT_SHORTCUTS,
      benefit: null,
      footer_note: '',
      preview: true,
      note: message || '贡献值仅展示已确认账本记录；缺账户时不虚构余额。',
    },
    recent_entries: [],
    preview: true,
    note: message || '',
  }
}

export { formatDelta, formatInteger, DEFAULT_SHORTCUTS }
