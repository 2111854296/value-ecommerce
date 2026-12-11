<template>
  <AppPageLayout class="sf-page" :show-tab-bar="false" adapt-keyboard footer-visible>
    <template #nav>
      <AppNavBar title="更换手机号" :back-icon="icon('back')" manual-back @back="goBack" />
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
        <text class="sf-lead">{{ meta.lead || '更换绑定手机号需完成双重验证。发送验证码与换绑结果以真实接口为准。' }}</text>
        <view class="sf-field">
          <text class="sf-label">当前手机号</text>
          <view class="sf-input-row">
            <text class="sf-input">{{ maskedPhone || '未绑定' }}</text>
          </view>
        </view>
        <view class="sf-field">
          <text class="sf-label">当前手机验证码</text>
          <view class="sf-input-row">
            <input class="sf-input" type="number" maxlength="6" :value="oldCode" :disabled="!writesEnabled" placeholder="请输入验证码" @input="onOldCode" />
            <HomeButton class="sf-code-btn" :class="{ 'is-disabled': !canSendOld }" :disabled="!canSendOld" @click="sendOld">
              {{ oldCountdown > 0 ? `${oldCountdown}s` : '获取验证码' }}
            </HomeButton>
          </view>
        </view>
        <view class="sf-field">
          <text class="sf-label">新手机号</text>
          <view class="sf-input-row">
            <input class="sf-input" type="number" maxlength="11" :value="newPhone" :disabled="!writesEnabled" placeholder="请输入新手机号" @input="onNewPhone" />
          </view>
        </view>
        <view class="sf-field">
          <text class="sf-label">新手机验证码</text>
          <view class="sf-input-row">
            <input class="sf-input" type="number" maxlength="6" :value="newCode" :disabled="!writesEnabled" placeholder="请输入验证码" @input="onNewCode" />
            <HomeButton class="sf-code-btn" :class="{ 'is-disabled': !canSendNew }" :disabled="!canSendNew" @click="sendNew">
              {{ newCountdown > 0 ? `${newCountdown}s` : '获取验证码' }}
            </HomeButton>
          </view>
        </view>
        <text class="sf-hint">{{ meta.hint || '完整手机号与验证码不会写入页面文案或调试输出。' }}</text>
      </view>
    </view>

    <template #footer>
      <view class="sf-footer">
        <HomeButton class="sf-submit" :class="{ 'is-disabled': !canSubmit }" :disabled="!canSubmit" @click="submit">
          {{ submitting ? '提交中…' : '确认更换' }}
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
const maskedPhone = ref('')
const oldCode = ref('')
const newPhone = ref('')
const newCode = ref('')
const submitting = ref(false)
const oldCountdown = ref(0)
const newCountdown = ref(0)
const forceFail = ref(false)
let oldTimer = null
let newTimer = null

const fatalError = computed(() => {
  if (meta.value?.query_ok === false) {
    return { title: meta.value?.error?.title || '页面加载失败', description: meta.value?.error?.description || '请稍后重试' }
  }
  return null
})
const canSendOld = computed(() => writesEnabled.value && !submitting.value && oldCountdown.value <= 0 && !!maskedPhone.value)
const canSendNew = computed(() => writesEnabled.value && !submitting.value && newCountdown.value <= 0 && /^1\d{10}$/.test(newPhone.value))
const canSubmit = computed(() => (
  writesEnabled.value
  && !submitting.value
  && oldCode.value.length >= 4
  && /^1\d{10}$/.test(newPhone.value)
  && newCode.value.length >= 4
))

function icon(name) {
  return assetUrl(`static/change-phone/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}
function onOldCode(e) { oldCode.value = String(e?.detail?.value || '').replace(/\D/g, '').slice(0, 6) }
function onNewPhone(e) { newPhone.value = String(e?.detail?.value || '').replace(/\D/g, '').slice(0, 11) }
function onNewCode(e) { newCode.value = String(e?.detail?.value || '').replace(/\D/g, '').slice(0, 6) }
function clearSecrets() { oldCode.value = ''; newCode.value = ''; newPhone.value = '' }

function startCount(kind, sec = 60) {
  if (kind === 'old') {
    oldCountdown.value = sec
    if (oldTimer) clearInterval(oldTimer)
    oldTimer = setInterval(() => {
      oldCountdown.value -= 1
      if (oldCountdown.value <= 0) { clearInterval(oldTimer); oldTimer = null; oldCountdown.value = 0 }
    }, 1000)
  } else {
    newCountdown.value = sec
    if (newTimer) clearInterval(newTimer)
    newTimer = setInterval(() => {
      newCountdown.value -= 1
      if (newCountdown.value <= 0) { clearInterval(newTimer); newTimer = null; newCountdown.value = 0 }
    }, 1000)
  }
}

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.accountSecurity.changePhoneMeta({ query_failed: forceFail.value ? 1 : undefined })
    meta.value = data || {}
    writesEnabled.value = data?.writes_enabled === true
    maskedPhone.value = data?.masked_phone || ''
  } catch (err) {
    meta.value = { query_ok: false, error: { title: '页面加载失败', description: err?.message || '请稍后重试', retryable: true } }
  } finally {
    bootLoading.value = false
  }
}

async function sendOld() {
  if (!canSendOld.value) {
    toast(writesEnabled.value ? '暂无法发送' : (meta.value?.note || '验证码发送尚未开通'))
    return
  }
  try {
    const res = await consumerApi.accountSecurity.sendCode({ scene: 'change_phone_old' })
    if (res?.ok) { startCount('old'); toast('验证码已发送') }
    else toast(res?.error?.description || res?.message || '验证码发送失败')
  } catch (err) {
    toast(err?.message || '验证码发送失败')
  }
}

async function sendNew() {
  if (!canSendNew.value) {
    toast(writesEnabled.value ? '请填写正确新手机号' : (meta.value?.note || '验证码发送尚未开通'))
    return
  }
  try {
    const res = await consumerApi.accountSecurity.sendCode({ scene: 'change_phone_new', phone: newPhone.value })
    if (res?.ok) { startCount('new'); toast('验证码已发送') }
    else toast(res?.error?.description || res?.message || '验证码发送失败')
  } catch (err) {
    toast(err?.message || '验证码发送失败')
  }
}

async function submit() {
  if (!canSubmit.value) {
    toast(writesEnabled.value ? '请完整填写表单' : (meta.value?.note || '手机号更换尚未开通'))
    return
  }
  submitting.value = true
  try {
    const res = await consumerApi.accountSecurity.changePhone({
      old_code: oldCode.value,
      new_phone: newPhone.value,
      new_code: newCode.value,
    })
    clearSecrets()
    if (res?.ok) {
      toast('手机号已更换')
      setTimeout(() => goBack(), 500)
    } else {
      toast(res?.error?.description || res?.message || '更换失败')
    }
  } catch (err) {
    clearSecrets()
    toast(err?.message || '更换失败')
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
  if (oldTimer) clearInterval(oldTimer)
  if (newTimer) clearInterval(newTimer)
  clearSecrets()
})
</script>

<style scoped src="./security-form-page.css"></style>
