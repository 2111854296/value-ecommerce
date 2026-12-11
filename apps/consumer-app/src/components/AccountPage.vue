<template>
  <AppPageLayout
    class="ac-page"
    :show-tab-bar="false"
    adapt-keyboard
    :footer-visible="true"
    :scroll-into-view="scrollIntoView"
  >
    <template #nav>
      <AppNavBar
        :title="navTitle"
        manual-back
        :back-icon="assetUrl('static/account/back.svg')"
        @back="back"
      />
    </template>

    <view class="ac-body">
      <view class="ac-card">
        <view class="ac-switch" role="tablist" aria-label="注册或登录">
          <HomeButton
            class="ac-switch-item"
            :class="{ active: accountMode === 'register' }"
            role="tab"
            :aria-selected="accountMode === 'register'"
            @click="setMode('register')"
          >
            注册账号
          </HomeButton>
          <HomeButton
            class="ac-switch-item"
            :class="{ active: accountMode === 'login' }"
            role="tab"
            :aria-selected="accountMode === 'login'"
            @click="setMode('login')"
          >
            登录
          </HomeButton>
        </view>

        <label class="ac-field" id="ac-field-account">
          <text class="ac-field-label">账号</text>
          <input
            class="ac-input"
            v-model="account"
            maxlength="100"
            autocomplete="username"
            placeholder="请输入账号"
            aria-label="账号"
            @focus="focusField('ac-field-account')"
          />
        </label>

        <label class="ac-field" id="ac-field-password">
          <text class="ac-field-label">{{ accountMode === 'register' ? '设置密码' : '登录密码' }}</text>
          <input
            class="ac-input"
            v-model="password"
            password
            maxlength="72"
            :autocomplete="accountMode === 'register' ? 'new-password' : 'current-password'"
            :placeholder="accountMode === 'register' ? '请输入密码' : '请输入登录密码'"
            aria-label="密码"
            @focus="focusField('ac-field-password')"
          />
        </label>

        <label
          v-if="accountMode === 'register'"
          class="ac-field"
          id="ac-field-confirm"
        >
          <text class="ac-field-label">确认密码</text>
          <input
            class="ac-input"
            v-model="confirmPassword"
            password
            maxlength="128"
            autocomplete="new-password"
            placeholder="请再次输入密码"
            aria-label="确认密码"
            @focus="focusField('ac-field-confirm')"
          />
        </label>

        <view class="ac-links">
          <HomeButton
            v-if="accountMode === 'login'"
            class="ac-link"
            @click="goForgot"
          >
            忘记密码
          </HomeButton>
          <view v-else class="ac-link-spacer" />
        </view>

        <view class="ac-agreement" role="group" aria-label="协议">
          <image
            class="ac-checkbox"
            :src="assetUrl('static/account/checkbox-default.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
          <view class="ac-agreement-copy">
            <text class="ac-agreement-text">请阅读</text>
            <HomeButton class="ac-doc-link" @click="goDoc('agreement')">《用户协议》</HomeButton>
            <text class="ac-agreement-text">与</text>
            <HomeButton class="ac-doc-link" @click="goDoc('privacy')">《隐私政策》</HomeButton>
            <text class="ac-agreement-text">（正式版本未发布前不可勾选同意、不可注册）</text>
          </view>
        </view>

        <text class="ac-notice" aria-live="polite">{{ accountMessage }}</text>
      </view>
    </view>

    <template #footer>
      <view class="ac-footer">
        <HomeButton
          class="ac-submit"
          :class="{ 'is-disabled': !canSubmit || busy }"
          :disabled="busy || !canSubmit"
          :aria-disabled="busy || !canSubmit ? 'true' : 'false'"
          @click="submitAccount"
        >
          {{ submitLabel }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { isConsumerApiConfigured } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B8-01 / B15-01：注册登录共用页，无 TabBar。
 * 登录走真实消费者 API；注册因正式协议未发布不可提交；不默认勾选协议、不记明文密码。
 */
const accountMode = ref('login')
const account = ref('')
const password = ref('')
const confirmPassword = ref('')
const busy = ref(false)
const scrollIntoView = ref('')
const accountMessage = ref('登录将通过独立消费者 API 验证。')

const navTitle = computed(() => (accountMode.value === 'login' ? '登录' : '注册账号'))
const submitLabel = computed(() => {
  if (busy.value) return '正在连接…'
  return accountMode.value === 'register' ? '注册账号' : '登录'
})

const canSubmit = computed(() => (
  accountMode.value === 'login'
  && !busy.value
  && account.value.trim().length > 0
  && password.value.length > 0
))

watch(accountMode, (mode) => {
  accountMessage.value = mode === 'login'
    ? '登录将通过独立消费者 API 验证。'
    : '服务协议与隐私政策正式版本未发布，注册暂不可提交。'
  confirmPassword.value = ''
})

function setMode(mode) {
  if (busy.value) return
  accountMode.value = mode
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/mine/index') })
}

function focusField(id) {
  scrollIntoView.value = ''
  setTimeout(() => { scrollIntoView.value = id }, 16)
}

function goForgot() {
  uni.navigateTo({
    url: '/pages/forgot-password/index',
    fail: () => toast('忘记密码页尚未接通'),
  })
}

function goDoc(kind) {
  const path = kind === 'privacy' ? '/pages/privacy/index' : '/pages/agreement/index'
  uni.navigateTo({
    url: path,
    fail: () => toast('文档页尚未接通'),
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

async function submitAccount() {
  if (!canSubmit.value) {
    if (accountMode.value === 'register') {
      accountMessage.value = '服务协议与隐私政策尚未配置，注册暂不可提交。'
    }
    return
  }

  busy.value = true
  accountMessage.value = isConsumerApiConfigured()
    ? '正在连接消费者服务…'
    : '消费者 API 地址尚未配置。'

  try {
    await consumerApi.auth.login({
      account: account.value.trim(),
      password: password.value,
    })
    // 不把密码写入消息或日志
    password.value = ''
    await consumerApi.auth.me()
    accountMessage.value = '登录成功。'
    uni.showToast({ title: '登录成功', icon: 'success' })
    openTabPage('/pages/mine/index')
  } catch (error) {
    accountMessage.value = error?.message || '登录失败，请稍后重试。'
  } finally {
    busy.value = false
  }
}

onLoad((query) => {
  try {
    if (typeof uni.hideTabBar === 'function') uni.hideTabBar({ animation: false })
  } catch { /* */ }
  if (query?.mode === 'register') accountMode.value = 'register'
  if (query?.mode === 'login') accountMode.value = 'login'
})
</script>

<style scoped src="./account-page.css"></style>
