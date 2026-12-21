/**
 * UI 预览我的代金券 / 详情。金额/门槛/有效期/范围/限制/状态由接口下发；
 * 不定义兑换、抵扣、叠加规则；preview=true 仅为界面验收。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const TABS = [
  { id: 'available', label: '可用' },
  { id: 'used', label: '已使用' },
  { id: 'expired', label: '已失效' },
]

const PREVIEW_FOOTER = '以上信息为代金券示例，具体以平台实际规则为准。'

function detailFields({
  scopeText,
  validityText,
  restrictionBullets,
  amountLabel = '代金券（示例）',
  detailTitle,
  detailCondition,
}) {
  return {
    detail_amount_label: amountLabel,
    detail_title: detailTitle,
    detail_condition_label: detailCondition || '',
    scope: {
      id: 'scope',
      title: '使用范围',
      icon: 'scope',
      text: scopeText,
    },
    validity: {
      id: 'validity',
      title: '有效期',
      icon: 'calendar',
      text: validityText,
    },
    restrictions: {
      id: 'restrictions',
      title: '使用限制',
      icon: 'shield',
      bullets: restrictionBullets,
    },
    footer_note: PREVIEW_FOOTER,
    policy_confirmed: false,
  }
}

function buildSeedVouchers() {
  return [
    {
      public_id: 'fixture-voucher-available-01',
      status: 'available',
      title: '全场通用券',
      amount: '20.00',
      display_amount: '20',
      amount_label: '代金券',
      condition_label: '满¥200可用',
      expires_at: '2026-12-31',
      expiry_label: '有效期至：2026-12-31',
      action: {
        id: 'use',
        label: '去使用',
        style: 'primary',
        // 正式核销资格以后端为准；预览仅跳转详情
        path: '/pages/coupon/index?id=fixture-voucher-available-01',
        can_use: false,
        blocked_reason: '正式核销/抵扣规则未确认，未发起使用。',
      },
      ...detailFields({
        detailTitle: '全场通用券（示例）',
        detailCondition: '满200元可用',
        scopeText: '平台全场商品可用（部分特殊商品除外，以结算页为准）',
        validityText: '2026-12-01 至 2026-12-31',
        restrictionBullets: [
          '满200元可用，每单限用1张。',
          '不可与部分优惠叠加使用。',
          '具体使用规则以平台实际规则为准。',
        ],
      }),
      preview: true,
    },
    {
      public_id: 'fixture-voucher-available-02',
      status: 'available',
      title: '指定商品券',
      amount: '50.00',
      display_amount: '50',
      amount_label: '代金券',
      condition_label: '满¥500可用',
      expires_at: '2026-12-31',
      expiry_label: '有效期至：2026-12-31',
      action: {
        id: 'use',
        label: '去使用',
        style: 'primary',
        path: '/pages/coupon/index?id=fixture-voucher-available-02',
        can_use: false,
        blocked_reason: '正式核销/抵扣规则未确认，未发起使用。',
      },
      ...detailFields({
        detailTitle: '指定商品券（示例）',
        scopeText: '指定商品可用（具体商品范围以结算页为准）',
        validityText: '2026-12-01 至 2026-12-31',
        restrictionBullets: [
          '满500元可用，每单限用1张。',
          '具体使用规则以平台实际规则为准。',
        ],
      }),
      preview: true,
    },
    {
      public_id: 'fixture-voucher-available-03',
      status: 'available',
      title: '本地生活券',
      amount: '10.00',
      display_amount: '10',
      amount_label: '代金券',
      condition_label: '满¥100可用',
      expires_at: '2026-12-20',
      expiry_label: '有效期至：2026-12-20',
      action: {
        id: 'use',
        label: '去使用',
        style: 'primary',
        path: '/pages/coupon/index?id=fixture-voucher-available-03',
        can_use: false,
        blocked_reason: '正式核销/抵扣规则未确认，未发起使用。',
      },
      ...detailFields({
        detailTitle: '本地生活券（示例）',
        scopeText: '本地生活指定门店可用（以结算页为准）',
        validityText: '2026-12-01 至 2026-12-20',
        restrictionBullets: [
          '满100元可用，每单限用1张。',
          '具体使用规则以平台实际规则为准。',
        ],
      }),
      preview: true,
    },
    {
      public_id: 'fixture-voucher-used-01',
      status: 'used',
      title: '全场通用券',
      amount: '20.00',
      display_amount: '20',
      amount_label: '代金券',
      condition_label: '满¥200可用',
      expires_at: '2026-12-31',
      expiry_label: '已于 2026-12-05 使用',
      action: null,
      ...detailFields({
        detailTitle: '全场通用券（示例）',
        scopeText: '平台全场商品可用（部分特殊商品除外，以结算页为准）',
        validityText: '2026-12-01 至 2026-12-31',
        restrictionBullets: [
          '该券已使用。',
          '具体使用规则以平台实际规则为准。',
        ],
      }),
      preview: true,
    },
    {
      public_id: 'fixture-voucher-used-02',
      status: 'used',
      title: '指定商品券',
      amount: '30.00',
      display_amount: '30',
      amount_label: '代金券',
      condition_label: '满¥300可用',
      expires_at: '2026-12-31',
      expiry_label: '已于 2026-12-03 使用',
      action: null,
      ...detailFields({
        detailTitle: '指定商品券（示例）',
        scopeText: '指定商品可用（具体商品范围以结算页为准）',
        validityText: '2026-12-01 至 2026-12-31',
        restrictionBullets: [
          '该券已使用。',
          '具体使用规则以平台实际规则为准。',
        ],
      }),
      preview: true,
    },
    {
      public_id: 'fixture-voucher-expired-01',
      status: 'expired',
      title: '本地生活券',
      amount: '10.00',
      display_amount: '10',
      amount_label: '代金券',
      condition_label: '满¥100可用',
      expires_at: '2026-11-30',
      expiry_label: '已于 2026-11-30 失效',
      action: null,
      ...detailFields({
        detailTitle: '本地生活券（示例）',
        scopeText: '本地生活指定门店可用（以结算页为准）',
        validityText: '2026-11-01 至 2026-11-30',
        restrictionBullets: [
          '该券已失效。',
          '具体使用规则以平台实际规则为准。',
        ],
      }),
      preview: true,
    },
  ]
}

function toListItem(item) {
  return {
    public_id: item.public_id,
    status: item.status,
    title: item.title,
    amount: item.amount,
    display_amount: item.display_amount,
    amount_label: item.amount_label,
    condition_label: item.condition_label,
    expires_at: item.expires_at,
    expiry_label: item.expiry_label,
    action: item.action,
    preview: item.preview,
  }
}

let vouchersState = null

export function resetVoucherFixtureState() {
  vouchersState = clone(buildSeedVouchers())
  return vouchersState
}

function ensureVouchers() {
  if (!vouchersState) resetVoucherFixtureState()
  return vouchersState
}

function buildTabs(all) {
  return TABS.map((tab) => ({
    ...tab,
    count: all.filter((item) => item.status === tab.id).length,
    label_with_count: `${tab.label}(${all.filter((item) => item.status === tab.id).length})`,
  }))
}

export function buildVoucherList({
  status = 'available',
  page = 1,
  pageSize = 20,
} = {}) {
  const all = ensureVouchers()
  const tab = String(status || 'available')
  const filtered = all.filter((item) => item.status === tab)
  const safePage = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(50, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (safePage - 1) * size
  const slice = filtered.slice(start, start + size).map((item) => clone(toListItem(item)))

  return {
    items: slice,
    tabs: buildTabs(all),
    status: tab,
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated: filtered.length > start + size,
    footer_note: '以上代金券金额及使用条件仅为示例，具体以平台实际规则为准。',
    source: 'ui_fixture',
    preview: true,
    note: '代金券为 UI 预览样例；金额/门槛/状态以服务端为准，不定义抵扣或叠加规则。',
  }
}

export function buildVoucherDetail(publicId) {
  const id = String(publicId || '').trim()
  if (!id) return null
  const item = ensureVouchers().find((row) => row.public_id === id)
  if (!item) return null

  const detailAction = item.status === 'available'
    ? {
        id: 'use_now',
        label: '立即使用',
        style: 'primary',
        // 正式核销资格以后端为准；预览不伪造成功
        path: '',
        can_use: false,
        blocked_reason: '正式核销/抵扣规则未确认，未发起使用。',
      }
    : item.status === 'used'
      ? {
          id: 'used',
          label: '已使用',
          style: 'disabled',
          path: '',
          can_use: false,
          blocked_reason: '该代金券已使用。',
        }
      : {
          id: 'expired',
          label: '已失效',
          style: 'disabled',
          path: '',
          can_use: false,
          blocked_reason: '该代金券已失效。',
        }

  return {
    public_id: item.public_id,
    status: item.status,
    title: item.detail_title || item.title,
    amount: item.amount,
    display_amount: item.display_amount,
    amount_label: item.detail_amount_label || item.amount_label || '代金券',
    condition_label: item.detail_condition_label || item.condition_label,
    expires_at: item.expires_at,
    expiry_label: item.expiry_label,
    scope: clone(item.scope || null),
    validity: clone(item.validity || null),
    restrictions: clone(item.restrictions || null),
    action: clone(detailAction),
    footer_note: item.footer_note || PREVIEW_FOOTER,
    policy_confirmed: item.policy_confirmed === true,
    source: 'ui_fixture',
    preview: true,
    note: '代金券详情为 UI 预览样例；金额/门槛/范围/限制以服务端为准，不定义抵扣、叠加或兑换规则。',
  }
}

const USAGE_TABS = [
  { id: 'all', label: '全部' },
  { id: 'used', label: '已使用' },
  { id: 'expired', label: '已过期' },
]

const USAGE_FOOTER = '以上记录为示例，具体以平台实际数据为准。'

function buildSeedUsageRecords() {
  return [
    {
      public_id: 'fixture-voucher-usage-01',
      status: 'used',
      status_label: '已使用',
      title: '全场通用券（示例）',
      amount: '20.00',
      display_amount: '20',
      order_no: 'DD202612050001',
      order_label: '订单号：DD202612050001',
      time_label: '使用时间：2026-12-05 10:24',
      icon: 'voucher',
      preview: true,
    },
    {
      public_id: 'fixture-voucher-usage-02',
      status: 'used',
      status_label: '已使用',
      title: '指定商品券（示例）',
      amount: '50.00',
      display_amount: '50',
      order_no: 'DD202612040086',
      order_label: '订单号：DD202612040086',
      time_label: '使用时间：2026-12-04 18:06',
      icon: 'voucher',
      preview: true,
    },
    {
      public_id: 'fixture-voucher-usage-03',
      status: 'expired',
      status_label: '已过期',
      title: '本地生活券（示例）',
      amount: '10.00',
      display_amount: '10',
      // 过期未使用：不下发订单号，不将过期时间称为使用时间
      order_no: '',
      order_label: '',
      time_label: '过期时间：2026-12-02 23:59',
      icon: 'voucher',
      preview: true,
    },
  ]
}

let usageState = null

export function resetVoucherUsageFixtureState() {
  usageState = clone(buildSeedUsageRecords())
  return usageState
}

function ensureUsageRecords() {
  if (!usageState) resetVoucherUsageFixtureState()
  return usageState
}

function buildUsageTabs() {
  return USAGE_TABS.map((tab) => ({ ...tab }))
}

export function buildVoucherUsageList({
  status = 'all',
  page = 1,
  pageSize = 20,
} = {}) {
  const all = ensureUsageRecords()
  const tab = String(status || 'all')
  const filtered = tab === 'all'
    ? all.slice()
    : all.filter((item) => item.status === tab)
  const safePage = Math.max(1, Math.trunc(Number(page) || 1))
  const size = Math.min(50, Math.max(1, Math.trunc(Number(pageSize) || 20)))
  const start = (safePage - 1) * size
  const slice = clone(filtered.slice(start, start + size))

  return {
    items: slice,
    tabs: buildUsageTabs(),
    status: tab,
    page: safePage,
    page_size: size,
    total: filtered.length,
    truncated: filtered.length > start + size,
    footer_note: USAGE_FOOTER,
    source: 'ui_fixture',
    preview: true,
    policy_confirmed: false,
    note: '代金券使用记录为 UI 预览样例；名称/金额/订单/时间/状态以服务端为准，不定义抵扣、过期或兑换规则。',
  }
}
