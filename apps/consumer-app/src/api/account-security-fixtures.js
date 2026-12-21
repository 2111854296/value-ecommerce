/**
 * B15 账户与安全 UI 预览。
 * 写操作（验证码/改密/换绑/注销）正式契约未确认 → contract_ready=false，禁止伪造成功。
 * 协议/隐私必须正式审核版本；未发布时不返回正文。
 */

function clone(v) {
  return JSON.parse(JSON.stringify(v))
}

export function buildSecurityCenter({
  queryFailed = false,
  unavailable = false,
} = {}) {
  const base = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '静态设计示例 · 安全状态非正式绑定结论',
  }
  if (unavailable) {
    return {
      ...base,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '账户安全服务尚未接入',
        description: '安全状态接口未开放，暂不可查看。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      ...base,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: '安全中心加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }
  return {
    ...base,
    contract_ready: true,
    query_ok: true,
    item: {
      password: {
        label: '登录密码',
        status_label: '状态待服务端确认',
        status_tone: 'unknown',
        path: '/pages/change-password/index',
        available: true,
      },
      phone: {
        label: '绑定手机号',
        status_label: '绑定状态待服务端确认',
        status_tone: 'unknown',
        masked: '',
        path: '/pages/change-phone/index',
        available: true,
      },
      delete_account: {
        label: '账号注销',
        status_label: '注销规则待确认，不可提交',
        status_tone: 'blocked',
        path: '/pages/delete-account/index',
        available: true,
      },
      preview: true,
    },
  }
}

/** 写操作能力探测：当前一律未开放，前端不得伪造成功 */
export function buildSecurityWriteMeta(kind, { unavailable = false, queryFailed = false } = {}) {
  const titles = {
    'forgot-password': '忘记密码',
    'change-password': '修改登录密码',
    'change-phone': '更换绑定手机号',
    'delete-account': '账号注销',
    'send-code': '发送验证码',
  }
  const title = titles[kind] || '安全操作'
  if (unavailable) {
    return {
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      kind,
      contract_ready: false,
      write_enabled: false,
      writes_enabled: false,
      query_ok: false,
      note: `${title}能力未开放`,
      error: {
        title: `${title}服务尚未接入`,
        description: '正式认证契约未确认前不可提交，不会发送验证码或改写账户。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      preview: true,
      policy_confirmed: false,
      source: 'ui_fixture',
      kind,
      contract_ready: true,
      write_enabled: false,
      writes_enabled: false,
      query_ok: false,
      note: `${title}加载失败`,
      error: {
        title: `${title}加载失败`,
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }
  const leadMap = {
    'forgot-password': '通过已绑定手机号验证后重置登录密码。验证码发送与重置需真实接口，当前不可伪造成功。',
    'change-password': '验证当前密码后设置新密码。修改结果以真实接口为准，禁止伪造成功。',
    'change-phone': '更换绑定手机号需完成双重验证。发送验证码与换绑结果以真实接口为准。',
    'delete-account': '账号注销不可恢复。须完成身份验证并通过正式注销接口，禁止伪造成功。',
  }
  return {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    kind,
    contract_ready: false,
    write_enabled: false,
    writes_enabled: false,
    query_ok: true,
    note: `${title}正式接口待 C 线确认；当前不可提交，不伪造成功`,
    lead: leadMap[kind] || `${title}需真实接口，当前不可伪造成功。`,
    hint: '密码、验证码与完整手机号不会在页面、Toast 或调试日志中明文展示。',
    masked_phone: kind === 'change-phone' ? '138****0000' : '',
    risks: kind === 'delete-account'
      ? ['注销后无法登录', '订单与售后记录将按平台规则处理', '未完成交易需先处理完毕']
      : [],
    fields: {
      account_max: 64,
      code_max: 8,
      password_max: 72,
    },
    tip: '不会在本页发送真实验证码，也不会修改密码、手机号或注销账号。',
    submit_label: '功能待接入',
    send_code_label: '发送验证码（未开放）',
  }
}

/**
 * 法律文档：未发布时绝不返回正文。
 * published=false / body 为空 → 页面展示不可用，禁止编造条款。
 */
export function buildLegalDocument(docType, {
  queryFailed = false,
  unavailable = false,
  published = false,
} = {}) {
  const labels = {
    agreement: '用户协议',
    privacy: '隐私政策',
  }
  const title = labels[docType] || '法律文档'
  const base = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    doc_type: docType,
    note: '仅展示正式审核版本；未发布不返回正文',
  }
  if (unavailable) {
    return {
      ...base,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: `${title}服务尚未接入`,
        description: '文档接口未开放。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      ...base,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: `${title}加载失败`,
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }
  // 正式审核版本尚未发布：返回空正文，页面显示不可用占位
  if (!published) {
    return {
      ...base,
      contract_ready: true,
      query_ok: true,
      item: {
        title,
        version: '',
        published: false,
        published_at: '',
        body: '',
        paragraphs: [],
        unavailable_reason: '正式审核版本尚未发布，暂不可展示正文。禁止自行编造条款。',
        empty_message: '正式审核版本尚未发布，暂不可展示正文。禁止自行编造条款。',
      },
    }
  }
  // 仅当显式 published=true（正式接入后）才允许返回正文；预览默认不走此分支
  return {
    ...base,
    contract_ready: true,
    query_ok: true,
    item: {
      title,
      version: '',
      published: true,
      published_at: '',
      body: '',
      paragraphs: [],
    },
  }
}

export function buildAboutInfo({
  queryFailed = false,
  unavailable = false,
} = {}) {
  const base = {
    preview: true,
    policy_confirmed: false,
    source: 'ui_fixture',
    note: '版本取自应用构建信息；主体与联系方式须正式资料，未确认不编造',
  }
  if (unavailable) {
    return {
      ...base,
      contract_ready: false,
      query_ok: false,
      item: null,
      error: {
        title: '关于页服务尚未接入',
        description: '关于信息接口未开放。',
        retryable: true,
        code: 'UNAVAILABLE',
      },
    }
  }
  if (queryFailed) {
    return {
      ...base,
      contract_ready: true,
      query_ok: false,
      item: null,
      error: {
        title: '关于信息加载失败',
        description: '请检查网络后重试',
        retryable: true,
        code: 'QUERY_FAILED',
      },
    }
  }
  return {
    ...base,
    contract_ready: true,
    query_ok: true,
    item: {
      app_name: '价值电商',
      /** 与 manifest.versionName 对齐的构建信息，非营销文案 */
      version_name: '0.1.0',
      version: '0.1.0',
      version_code: '100',
      build: '100',
      description: '本地生活与到店消费服务。',
      copyright: '',
      /** 正式主体/联系方式未确认前留空，页面显示待配置 */
      legal_entity: '',
      contact: '',
      icp: '',
      links: [
        {
          id: 'agreement',
          label: '用户协议',
          path: '/pages/agreement/index',
          available: true,
        },
        {
          id: 'privacy',
          label: '隐私政策',
          path: '/pages/privacy/index',
          available: true,
        },
      ],
      notice: '主体名称、联系方式与备案信息以正式资料为准；当前未配置，不编造。',
      preview: true,
    },
  }
}

/** 任何写尝试均拒绝，防止 UI 层伪造成功 */
export function rejectSecurityWrite(kind) {
  return {
    ok: false,
    confirmed: false,
    preview: true,
    kind,
    error: {
      title: '操作未开放',
      description: '正式安全接口未确认前不会发送验证码、修改密码/手机号或注销账号。',
      code: 'WRITE_DISABLED',
    },
  }
}
