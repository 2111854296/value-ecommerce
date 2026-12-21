<template>
  <AppPageLayout class="sf-page" :show-tab-bar="false" adapt-keyboard footer-visible>
    <template #nav>
      <AppNavBar title="账号注销" :back-icon="icon('back')" manual-back @back="goBack" />
    </template>

    <view class="sf-body">
      <AppListState v-if="bootLoading" kind="loading" title="正在加载…" />
      <AppListState
        v-else-if="fatalError"
        kind="error"
        :title="fatalError.title"
        :description="fatalError.description"
        :icon-src="icon('info')"
        action-label="重新加载"
        @action="reload"
      />
      <view v-else class="sf-card">
        <text class="sf-lead">{{ meta.lead || '账号注销不可恢复。须完成身份验证并通过正式注销接口，禁止伪造成功。' }}</text>
        <view v-for="(risk, idx) in risks" :key="idx" class="sf-field">
          <text class="sf-hint">• {{ risk }}</text>
        </view>
        <view class="sf-field">
          <text class="sf-label">验证码确认</text>
          <view class="sf-input-row">
            <input
              class="sf-input"
              type="number"
              maxlength="6"
              :value="code"
              :disabled="!writesEnabled"
              placeholder="请输入验证码"
              @input="onCode"
            />
            <HomeButton
              class="sf-code-btn"
              :class="{ 'is-disabled': !canSendCode }"
              :disabled="!canSendCode"
              @click="sendCode"
            >
              {{ countdown > 0 ? `${countdown}s` : '获取验证码' }}
            </HomeButton>
          </view>
        </view>
        <text class="sf-hint">{{ meta.hint || meta.note || '当前注销写接口未开通，确认按钮保持不可用。' }}</text>
      </view>
    </view>

    <template #footer>
      <view class="sf-footer">
        <HomeButton class="sf-submit" :class="{ 'is-disabled': !canSubmit }" :disabled="!canSubmit" @click="submit">
          {{ submitting ? '提交中…' : '确认注销' }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, onUnmounted, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const bootLoading = ref(true)
const meta = ref({})
const writesEnabled = ref(false)
const code = ref('')
const submitting = ref(false)
const countdown = ref(0)
const forceFail = ref(false)
let timer = null

const risks = computed(() => Array.isArray(meta.value?.risks) && meta.value.risks.length
  ? meta.value.risks
  : ['注销后无法登录', '订单与售后记录将按平台规则处理', '未完成交易需先处理完毕'])

const fatalError = computed(() => {
  if (meta.value?.query_ok === false) {
    return { title: meta.value?.error?.title || '页面加载失败', description: meta.value?.error?.description || '请稍后重试' }
  }
  return null
})
const canSendCode = computed(() => writesEnabled.value && !submitting.value && countdown.value <= 0)
const canSubmit = computed(() => writesEnabled.value && !submitting.value && code.value.length >= 4)

function icon(name) {
  return assetUrl(`static/delete-account/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}
function onCode(e) { code.value = String(e?.detail?.value || '').replace(/\D/g, '').slice(0, 6) }
function clearSecrets() { code.value = '' }

function startCountdown(sec = 60) {
  countdown.value = sec
  if (timer) clearInterval(timer)
  timer = setInterval(() => {
    countdown.value -= 1
    if (countdown.value <= 0) { clearInterval(timer); timer = null; countdown.value = 0 }
  }, 1000)
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.accountSecurity.deleteAccountMeta({ query_failed: forceFail.value ? 1 : undefined })
    meta.value = data || {}
    writesEnabled.value = data?.writes_enabled === true
  } catch (err) {
    meta.value = { query_ok: false, error: { title: '页面加载失败', description: err?.message || '请稍后重试', retryable: true } }
  } finally {
    bootLoading.value = false
  }
}

async function sendCode() {
  if (!canSendCode.value) {
    toast(meta.value?.note || '验证码发送尚未开通')
    return
  }
  try {
    const res = await consumerApi.accountSecurity.sendCode({ scene: 'delete_account' })
    if (res?.ok) { startCountdown(60); toast('验证码已发送') }
    else toast(res?.error?.description || res?.message || '验证码发送失败')
  } catch (err) {
    toast(err?.message || '验证码发送失败')
  }
}

async function submit() {
  if (!canSubmit.value) {
    toast(meta.value?.note || '账号注销尚未开通')
    return
  }
  submitting.value = true
  try {
    const res = await consumerApi.accountSecurity.deleteAccount({ code: code.value })
    clearSecrets()
    if (res?.ok) {
      toast('账号已注销')
      setTimeout(() => uni.reLaunch({ url: '/pages/account/index' }), 500)
    } else {
      toast(res?.error?.description || res?.message || '注销失败')
    }
  } catch (err) {
    clearSecrets()
    toast(err?.message || '注销失败')
  } finally {
    submitting.value = false
  }
}

function goBack() {
  uni.navigateBack({ fail: () => uni.redirectTo({ url: '/pages/security/index' }) })
}
function toast(title) { uni.showToast({ title, icon: 'none' }) }

onLoad((query) => {
  try { if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false }) } catch { /* */ }
  forceFail.value = query?.demo === 'error' || query?.query_failed === '1'
  reload()
})
onUnmounted(() => {
  if (timer) clearInterval(timer)
  clearSecrets()
})
</script>

<style scoped src="./security-form-page.css"></style>
