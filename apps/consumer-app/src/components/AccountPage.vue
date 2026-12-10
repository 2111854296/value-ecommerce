<template>
  <view class="ac-page" :style="pageStyle">
    <view class="ac-chrome">
      <view class="ac-nav">
        <HomeButton class="ac-nav-btn" aria-label="返回" @click="back">
          <image class="ac-nav-icon" :src="assetUrl('static/account/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="ac-nav-title">{{ navTitle }}</text>
        <view class="ac-nav-spacer" />
      </view>
    </view>

    <scroll-view
      scroll-y
      class="ac-scroll"
      :show-scrollbar="false"
      :scroll-into-view="scrollIntoView"
      :keyboard-avoid="true"
    >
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

          <view
            class="ac-agreement"
            role="checkbox"
            :aria-checked="false"
            aria-disabled="true"
            :aria-label="agreementLabel"
          >
            <image
              class="ac-checkbox"
              :src="assetUrl('static/account/checkbox-default.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
            <text class="ac-agreement-text">服务协议与隐私政策待配置</text>
          </view>

          <HomeButton
            class="ac-submit"
            :class="{ 'is-disabled': !canSubmit || busy }"
            :disabled="busy || !canSubmit"
            :aria-disabled="busy || !canSubmit ? 'true' : 'false'"
            @click="submitAccount"
          >
            {{ submitLabel }}
          </HomeButton>

          <text class="ac-notice" aria-live="polite">{{ accountMessage }}</text>
        </view>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { isConsumerApiConfigured } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B8-01 注册登录：二级页，无底部 TabBar。
 * 登录走既有消费者 API；注册因服务协议/隐私政策未发布保持不可提交，不伪造协议或成功。
 */
const accountMode = ref('register')
const account = ref('')
const password = ref('')
const confirmPassword = ref('')
const busy = ref(false)
const keyboardHeight = ref(0)
const scrollIntoView = ref('')
const accountMessage = ref('注册服务待接入，当前不可提交')

const navTitle = computed(() => (accountMode.value === 'login' ? '登录' : '注册账号'))
const agreementLabel = '服务协议与隐私政策待配置，当前不可勾选'
const submitLabel = computed(() => {
  if (busy.value) return '正在连接…'
  return accountMode.value === 'register' ? '注册账号' : '登录'
})

/** 登录可用；注册因协议未发布不可提交（不降级已接通的登录）。 */
const canSubmit = computed(() => (
  accountMode.value === 'login'
  && !busy.value
  && account.value.trim().length > 0
  && password.value.length > 0
))

const pageStyle = computed(() => ({
  paddingBottom: `calc(${keyboardHeight.value}px + env(safe-area-inset-bottom, 0px))`,
}))

watch(accountMode, (mode) => {
  accountMessage.value = mode === 'login'
    ? '登录将通过独立消费者 API 验证。'
    : '注册服务待接入，当前不可提交'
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
  setTimeout(() => {
    scrollIntoView.value = id
  }, 16)
}

function onKeyboardHeightChange(res) {
  keyboardHeight.value = Math.max(0, Number(res?.height) || 0)
}

if (typeof uni !== 'undefined' && typeof uni.onKeyboardHeightChange === 'function') {
  uni.onKeyboardHeightChange(onKeyboardHeightChange)
}

onUnmounted(() => {
  if (typeof uni !== 'undefined' && typeof uni.offKeyboardHeightChange === 'function') {
    uni.offKeyboardHeightChange(onKeyboardHeightChange)
  }
})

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
</script>

<style scoped src="./account-page.css"></style>
