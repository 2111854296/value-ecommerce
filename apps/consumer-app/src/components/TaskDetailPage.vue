<template>
  <AppPageLayout
    class="td-page"
    :show-tab-bar="false"
    :footer-visible="!bootLoading && !fatalError"
  >
    <template #nav>
      <AppNavBar
        title="任务详情"
        :back-icon="icon('back')"
        fallback-tab="/pages/tasks/index"
        manual-back
        @back="goBack"
      />
    </template>

    <view class="td-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载任务…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('error')"
        :action-label="fatalError.retryable !== false ? '重新加载' : '返回'"
        @action="fatalError.retryable !== false ? reload() : goBack()"
      />
      <template v-else-if="item">
        <view class="td-card">
          <view class="td-head">
            <image class="td-icon" :src="icon('task')" mode="aspectFit" aria-hidden="true" />
            <view class="td-head-copy">
              <text class="td-title">{{ item.title }}</text>
              <text class="td-status">{{ item.status_label }}</text>
            </view>
          </view>
          <text class="td-summary">{{ item.summary }}</text>
          <view class="td-reward-row">
            <text class="td-label">奖励说明</text>
            <text class="td-value">{{ item.reward_display }}</text>
          </view>
          <text v-if="!item.reward_confirmed" class="td-hint">奖励以服务端核验为准，不在本页推断到账。</text>
        </view>

        <view class="td-card">
          <text class="td-heading">完成规则</text>
          <text v-for="(rule, i) in item.rules || []" :key="'r'+i" class="td-line">{{ rule }}</text>
        </view>

        <view class="td-card">
          <text class="td-heading">操作说明</text>
          <text v-for="(line, i) in item.instructions || []" :key="'i'+i" class="td-line">{{ line }}</text>
        </view>

        <HomeButton class="td-card td-link" @click="openRecords">
          <text class="td-link-title">{{ recordsLabel }}</text>
          <image class="td-chevron" :src="icon('chevron')" mode="aspectFit" aria-hidden="true" />
        </HomeButton>

        <text v-if="previewNote" class="td-note">{{ previewNote }}</text>
      </template>
    </view>

    <template #footer>
      <view class="td-footer">
        <HomeButton
          class="td-action"
          :class="{ 'is-disabled': !actionEnabled || submitting }"
          :disabled="!actionEnabled || submitting"
          :aria-disabled="actionEnabled && !submitting ? 'false' : 'true'"
          @click="doAction"
        >
          {{ submitting ? '提交中…' : actionLabel }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const taskId = ref('')
const bootLoading = ref(true)
const payload = ref(null)
const submitting = ref(false)
const submitSupported = ref(false)

const item = computed(() => payload.value?.item || null)
const previewNote = computed(() => (payload.value?.preview ? (payload.value.note || '') : ''))
const recordsLabel = computed(() => payload.value?.records_label || '完成记录')
const actionEnabled = computed(() => item.value?.action?.enabled === true && submitSupported.value)
const actionLabel = computed(() => item.value?.action?.label || '暂不可用')
const fatalError = computed(() => {
  if (payload.value?.query_ok === true && item.value) return null
  const err = payload.value?.error
  if (!err && !payload.value) return null
  return {
    title: err?.title || '任务详情加载失败',
    description: err?.description || '请检查网络后重试',
    retryable: err?.retryable !== false,
  }
})

function icon(name) {
  const key = String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'
  return assetUrl(`static/task-detail/${key}.svg`)
}

function statusLabel(own) {
  if (!own) return '未提交'
  if (own.state === 'unverified') return '已提交（未核验）'
  if (own.state === 'verified') return '已核验'
  if (own.state === 'evidence_accepted') return '证据已通过（无奖励）'
  if (own.state === 'evidence_rejected') return '证据未通过'
  return String(own.state)
}

function mapFormalDetail(data) {
  const own = data?.own_submission || null
  return {
    query_ok: true,
    preview: false,
    note: '',
    records_label: '我的提交记录',
    records_path: '/pages/task-records/index',
    item: {
      title: data?.title || '任务',
      status_label: statusLabel(own),
      summary: data?.kind ? `类型：${data.kind}` : '任务详情',
      reward_display: '奖励未开放',
      reward_confirmed: false,
      rules: ['提交仅保存未核验证据摘要，不代表任务完成或奖励到账。'],
      instructions: own
        ? [
            `最近提交状态：${own.state}`,
            own.created_at ? `提交时间：${own.created_at}` : '',
            '证据哈希与奖励字段不在详情中返回。',
          ].filter(Boolean)
        : ['可查看已发布任务；证据采集通道确认前不伪造成功提交。'],
      // Evidence capture UI is not confirmed; keep CTA off even when API gate may be on.
      action: {
        enabled: false,
        label: '证据提交待确认',
        message: '正式证据采集入口未确认前不开放提交；后端提交接口默认关闭且不含奖励。',
      },
      own_submission: own,
    },
  }
}

async function probeSubmitCapability() {
  if (!/^[1-9][0-9]{0,19}$/.test(String(taskId.value || ''))) {
    submitSupported.value = false
    return
  }
  try {
    // Intentionally invalid evidence_hash: probe gate only; never write a submission.
    await consumerApi.tasks.submit(taskId.value, {
      idempotency_key: `probe-${Date.now()}`,
      evidence_hash: 'invalid',
    })
    submitSupported.value = false
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    if (status === 503 || code === 'CAPABILITY_DISABLED') {
      submitSupported.value = false
      return
    }
    // Gate on → validation/not-found before insert.
    submitSupported.value = status === 422 || status === 404
      || code === 'INVALID_REQUEST' || code === 'NOT_FOUND'
  }
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.tasks.detail(taskId.value)
    // Formal contract: {id,kind,title,own_submission}; fixture packs may still return query_ok wrappers.
    if (data && data.query_ok === true && data.item) {
      payload.value = data
    } else if (data && (data.id != null || data.title != null)) {
      payload.value = mapFormalDetail(data)
    } else {
      throw new Error('任务详情响应无法识别')
    }
    await probeSubmitCapability()
    if (typeof window !== 'undefined') {
      window.__taskDetailDebug = {
        id: taskId.value,
        queryOk: payload.value?.query_ok === true,
        ownSubmission: payload.value?.item?.own_submission?.state || null,
        submitSupported: submitSupported.value,
        rewardConfirmed: payload.value?.item?.reward_confirmed === true,
      }
    }
  } catch (err) {
    const status = Number(err?.status || 0)
    const code = err?.code || err?.data?.code || ''
    payload.value = {
      query_ok: false,
      preview: false,
      error: {
        title: status === 503 || code === 'CAPABILITY_DISABLED' ? '任务能力尚未开放' : '任务详情加载失败',
        description: err?.message || '请检查网络后重试',
        retryable: status !== 404,
      },
    }
    submitSupported.value = false
  } finally {
    bootLoading.value = false
  }
}

async function doAction() {
  const action = item.value?.action
  if (!action?.enabled || !submitSupported.value) {
    toast(action?.message || '任务通道尚未开放')
    return
  }
  // Formal submit requires confirmed evidence capture; never invent a success hash here.
  toast('证据采集入口尚未确认')
}

function openRecords() {
  uni.navigateTo({
    url: payload.value?.records_path || '/pages/task-records/index',
    fail: () => toast('完成记录尚未接通'),
  })
}

function goBack() {
  uni.navigateBack({ fail: () => uni.switchTab({ url: '/pages/tasks/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  taskId.value = String(query?.id || '').trim()
  if (!taskId.value) {
    payload.value = {
      query_ok: false,
      error: { title: '缺少任务编号', description: '请从任务列表重新进入', retryable: false },
    }
    bootLoading.value = false
    return
  }
  reload()
})
</script>

<style scoped src="./task-detail-page.css"></style>
