/**
 * 店铺信息详情 UI 预览。
 * preview=true；仅公开字段；不伪造执照号/实名/评分/经营数据/隐私联系方式。
 */

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

const OWNED_STORES = new Set(['fixture-store-life', 'fixture-store-fresh'])

const INFO_BY_STORE = {
  'fixture-store-life': {
    store_id: 'fixture-store-life',
    name: '生活优选旗舰店',
    summary: '店铺资料 · 设计示例',
    logo_url: '',
    logo_fallback: 'store',
    intro: '精选日常生活用品，提供便捷的购物体验。此处为设计示例，正式简介以店铺资料为准。',
    category_name: '家居日用（示例）',
    notice: '资料以平台实际公开信息为准',
    contact: {
      available: true,
      label: '联系店铺',
      path: '/pages/message-chat/index?id=chat-sess-001',
      message: '',
    },
    public_qualifications: {
      available: true,
      entry_label: '查看公开资质',
      empty_label: '暂无公开资质',
      // 仅公开摘要，不含证件号码、法人身份证、私密附件路径
      items: [
        {
          id: 'pq-life-1',
          title: '经营主体公示',
          summary: '平台已核验该店铺经营主体公开信息（不含证件号码）。',
        },
      ],
    },
  },
  'fixture-store-fresh': {
    store_id: 'fixture-store-fresh',
    name: '四季生鲜店',
    summary: '店铺资料 · 设计示例',
    logo_url: '',
    logo_fallback: 'store',
    intro: '生鲜果蔬与粮油干货优选。正式简介与类目以平台公开资料为准。',
    category_name: '食品生鲜（示例）',
    notice: '资料以平台实际公开信息为准',
    contact: {
      available: true,
      label: '联系店铺',
      path: '/pages/message-chat/index?id=chat-sess-003',
      message: '',
    },
    public_qualifications: {
      available: true,
      entry_label: '查看公开资质',
      empty_label: '暂无公开资质',
      items: [
        {
          id: 'pq-fresh-1',
          title: '经营主体公示',
          summary: '平台已核验该店铺经营主体公开信息（不含证件号码）。',
        },
      ],
    },
  },
}

/**
 * @param {string} storeId
 * @param {{
 *   partial?: boolean,
 *   queryFailed?: boolean,
 *   unavailable?: boolean,
 *   unauthorized?: boolean,
 * }} [options]
 */
export function buildStoreInfo(storeId, {
  partial = false,
  queryFailed = false,
  unavailable = false,
  unauthorized = false,
} = {}) {
  const id = String(storeId || '').trim()
  const baseMeta = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    store_id: id,
    note: '静态设计示例 · 非真实店铺资质',
  }

  if (unauthorized) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      store: null,
      error: {
        title: '请先登录',
        description: '登录后可查看店铺信息。',
        retryable: false,
        code: 'UNAUTHENTICATED',
      },
    }
  }

  if (unavailable) {
    return {
      ...baseMeta,
      contract_ready: false,
      query_ok: false,
      store: null,
      error: {
        title: '店铺信息服务尚未接入',
        description: '资料接口未开放，暂不可查看。',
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
      store: null,
      error: {
        title: '店铺信息加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }

  if (!id || !OWNED_STORES.has(id)) {
    return {
      ...baseMeta,
      contract_ready: true,
      query_ok: false,
      store: null,
      error: {
        title: '无权查看该店铺信息',
        description: '请从授权店铺入口进入。',
        retryable: false,
        code: 'FORBIDDEN',
      },
    }
  }

  const raw = clone(INFO_BY_STORE[id])
  if (partial) {
    raw.intro = ''
    raw.category_name = ''
    raw.public_qualifications = {
      available: false,
      entry_label: '查看公开资质',
      empty_label: '暂无公开资质',
      items: [],
    }
  }

  return {
    ...baseMeta,
    contract_ready: true,
    query_ok: true,
    store: {
      store_id: raw.store_id,
      name: raw.name || '',
      summary: raw.summary || '',
      logo_url: raw.logo_url || '',
      logo_fallback: raw.logo_fallback || 'store',
      intro: raw.intro || '',
      category_name: raw.category_name || '',
      notice: raw.notice || '资料以平台实际公开信息为准',
      contact: clone(raw.contact),
      public_qualifications: clone(raw.public_qualifications),
      // 明确不返回：执照号、法人证件、评分、销量、隐私电话/地址
      preview: true,
    },
  }
}
