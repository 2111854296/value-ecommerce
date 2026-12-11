<template>
  <AppPageLayout class="sf-page" :show-tab-bar="false" adapt-keyboard footer-visible>
    <template #nav>
      <AppNavBar title="修改密码" :back-icon="icon('back')" manual-back @back="goBack" />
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
        <text class="sf-lead">{{ meta.lead || '验证当前密码后设置新密码。修改结果以真实接口为准，禁止伪造成功。' }}</text>
        <view class="sf-field">
          <text class="sf-label">当前密码</text>
          <view class="sf-input-row">
            <input class="sf-input" :password="true" maxlength="32" :value="oldPassword" :disabled="!writesEnabled" placeholder="请输入当前密码" @input="onOld" />
          </view>
        </view>
        <view class="sf-field">
          <text class="sf-label">新密码</text>
          <view class="sf-input-row">
            <input class="sf-input" :password="true" maxlength="32" :value="newPassword" :disabled="!writesEnabled" placeholder="请输入新密码" @input="onNew" />
          </view>
        </view>
        <view class="sf-field">
          <text class="sf-label">确认新密码</text>
          <view class="sf-input-row">
            <input class="sf-input" :password="true" maxlength="32" :value="confirmPassword" :disabled="!writesEnabled" placeholder="请再次输入新密码" @input="onConfirm" />
          </view>
        </view>
        <text class="sf-hint">{{ meta.hint || '密码不会在页面、Toast 或调试日志中明文展示。' }}</text>
      </view>
    </view>

    <template #footer>
      <view class="sf-footer">
        <HomeButton class="sf-submit" :class="{ 'is-disabled': !canSubmit }" :disabled="!canSubmit" @click="submit">
          {{ submitting ? '提交中…' : '确认修改' }}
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
const oldPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const submitting = ref(false)
const forceFail = ref(false)

const fatalError = computed(() => {
  if (meta.value?.query_ok === false) {
    return { title: meta.value?.error?.title || '页面加载失败', description: meta.value?.error?.description || '请稍后重试' }
  }
  return null
})

const canSubmit = computed(() => (
  writesEnabled.value
  && !submitting.value
  && oldPassword.value.length >= 6
  && newPassword.value.length >= 6
  && confirmPassword.value === newPassword.value
))

function icon(name) {
  return assetUrl(`static/change-password/${String(name || 'back').replace(/[^a-z0-9_-]/gi, '') || 'back'}.svg`)
}
function onOld(e) { oldPassword.value = String(e?.detail?.value || '').slice(0, 32) }
function onNew(e) { newPassword.value = String(e?.detail?.value || '').slice(0, 32) }
function onConfirm(e) { confirmPassword.value = String(e?.detail?.value || '').slice(0, 32) }
function clearSecrets() { oldPassword.value = ''; newPassword.value = ''; confirmPassword.value = '' }

async function reload() {
  bootLoading.value = true
  try {
    const data = await consumerApi.accountSecurity.changePasswordMeta({ query_failed: forceFail.value ? 1 : undefined })
    meta.value = data || {}
    writesEnabled.value = data?.writes_enabled === true
  } catch (err) {
    meta.value = { query_ok: false, error: { title: '页面加载失败', description: err?.message || '请稍后重试', retryable: true } }
  } finally {
    bootLoading.value = false
  }
}

async function submit() {
  if (!canSubmit.value) {
    toast(writesEnabled.value ? (newPassword.value !== confirmPassword.value ? '两次新密码不一致' : '请完整填写表单') : (meta.value?.note || '密码修改尚未开通'))
    return
  }
  submitting.value = true
  try {
    const res = await consumerApi.accountSecurity.changePassword({
      old_password: oldPassword.value,
      new_password: newPassword.value,
    })
    clearSecrets()
    if (res?.ok) {
      toast('密码已修改')
      setTimeout(() => goBack(), 500)
    } else {
      toast(res?.error?.description || res?.message || '修改失败')
    }
  } catch (err) {
    clearSecrets()
    toast(err?.message || '修改失败')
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
onUnmounted(() => clearSecrets())
</script>

<style scoped src="./security-form-page.css"></style>
