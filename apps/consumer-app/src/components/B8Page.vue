<template>
  <view class="screen">
    <view class="top safe-top">
      <HomeButton class="top-icon" aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <text class="top-title">{{ titles[mode] }}</text>
      <view class="top-icon" />
    </view>

    <scroll-view scroll-y class="page-scroll">
      <template v-if="mode === 'account'">
        <view class="account-card">
          <view class="mode-switch">
            <HomeButton :class="{ selected: accountMode === 'register' }" @click="accountMode = 'register'">注册账号</HomeButton>
            <HomeButton :class="{ selected: accountMode === 'login' }" @click="accountMode = 'login'">登录</HomeButton>
          </view>
          <view class="account-icon"><HomeIcon name="bag" /></view>
          <text class="form-heading">{{ accountMode === 'register' ? '创建账号' : '账号登录' }}</text>
          <label class="field"><text>账号</text><input v-model="account" maxlength="100" autocomplete="username" placeholder="请输入账号" aria-label="账号" /></label>
          <label class="field"><text>{{ accountMode === 'register' ? '设置密码' : '登录密码' }}</text><input v-model="password" password maxlength="72" :autocomplete="accountMode === 'register' ? 'new-password' : 'current-password'" :placeholder="accountMode === 'register' ? '请输入密码' : '请输入登录密码'" aria-label="密码" /></label>
          <label v-if="accountMode === 'register'" class="field"><text>确认密码</text><input v-model="confirmPassword" password maxlength="128" autocomplete="new-password" placeholder="请再次输入密码" aria-label="确认密码" /></label>
          <view class="agreement" aria-disabled="true"><view class="unchecked" aria-hidden="true" /><text>服务协议与隐私政策待配置</text></view>
          <HomeButton class="submit" :disabled="busy || !canSubmit" @click="submitAccount">{{ busy ? '正在连接…' : accountMode === 'register' ? '注册账号' : '登录' }}</HomeButton>
          <text class="form-note" aria-live="polite">{{ accountMessage }}</text>
        </view>
      </template>

      <template v-else-if="mode === 'profile'">
        <view class="profile-hero">
          <view class="avatar"><HomeIcon name="user-muted" /></view>
          <text>{{ profileLoading ? '正在验证登录状态…' : profileAuthenticated ? '消费者账号已登录' : '当前为未登录状态' }}</text>
          <text v-if="profileAuthenticated" class="public-id">账号编号：{{ profilePublicId }}</text>
          <HomeButton v-if="!profileLoading && !profileAuthenticated" class="profile-login" @click="goAccount">注册 / 登录</HomeButton>
        </view>
        <view v-if="profileAuthenticated" class="list-card">
          <HomeButton class="list-row order-link" @click="goOrders"><view class="row-icon"><HomeIcon name="bag" /></view><text class="row-title">我的订单</text><text class="row-value">查看本人订单</text><HomeIcon class="chevron" name="next" /></HomeButton>
        </view>
        <view class="hint"><HomeIcon name="bell" /><text>{{ profileMessage }}</text></view>
      </template>

      <template v-else>
        <view class="list-card settings-card">
          <view v-for="item in settingItems" :key="item.title" class="list-row">
            <view class="row-icon"><HomeIcon :name="item.icon" /></view>
            <view class="setting-copy"><text class="row-title">{{ item.title }}</text><text class="setting-status">{{ item.status }}</text></view>
            <HomeIcon class="chevron" name="next" />
          </view>
          <view class="list-row logout disabled-row">
            <view class="row-icon"><HomeIcon name="user-muted" /></view>
            <view class="setting-copy"><text class="row-title">退出登录</text><text class="setting-status">登录后可用</text></view>
            <HomeIcon class="chevron" name="next" />
          </view>
        </view>
      </template>
    </scroll-view>

    <view class="tab-region">
      <view class="tabs">
        <HomeButton v-for="tab in tabs" :key="tab.label" :aria-current="tab.label === '我的' ? 'page' : undefined" :class="['tab', { current: tab.label === '我的' }]" @click="selectTab(tab)">
          <HomeIcon :name="tab.icon" /><text>{{ tab.label }}</text>
        </HomeButton>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken, isConsumerApiConfigured } from '../api/client.js'

const props = defineProps({ mode: { type: String, required: true } })
const titles = { account: '注册账号', profile: '个人资料', settings: '设置' }
const accountMode = ref('register')
const account = ref('')
const password = ref('')
const confirmPassword = ref('')
const busy = ref(false)
const accountMessage = ref('登录通过消费者 API 验证。注册需先配置并发布服务协议与隐私政策。')
const canSubmit = computed(() => accountMode.value === 'login'
  && !busy.value
  && account.value.trim().length > 0
  && password.value.length > 0)
watch(accountMode, mode => {
  accountMessage.value = mode === 'login'
    ? '登录将通过独立消费者 API 验证。'
    : '服务协议与隐私政策尚未配置，注册暂不可提交。'
})
const profileLoading = ref(false)
const profileAuthenticated = ref(false)
const profilePublicId = ref('')
const profileMessage = ref('登录后可查看个人资料和本人订单。')
const settingItems = [
  { title: '账号与安全', status: '认证服务待接入', icon: 'user' },
  { title: '通知偏好', status: '设置项待配置', icon: 'bell' },
  { title: '隐私政策', status: '文案待发布', icon: 'clip' },
  { title: '关于我们', status: '信息待配置', icon: 'grid' },
]
const tabs = [
  { label: '首页', icon: 'home', path: 'home' },
  { label: '商城', icon: 'bag-muted', path: 'mall' },
  { label: '视频', icon: 'video-muted', path: 'video' },
  { label: '任务', icon: 'task-muted', path: 'tasks' },
  { label: '我的', icon: 'user-muted', path: 'mine' },
]

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/mine/index' }) })
}

async function refreshProfile() {
  profileLoading.value = true
  profileAuthenticated.value = false
  profilePublicId.value = ''
  if (!getConsumerToken()) {
    profileMessage.value = '登录后可查看个人资料和本人订单。'
    profileLoading.value = false
    return
  }
  try {
    const identity = await consumerApi.auth.me()
    profilePublicId.value = identity.public_id
    profileAuthenticated.value = true
    profileMessage.value = '个人姓名、头像等资料接口尚未提供。'
  } catch (error) {
    profileMessage.value = error?.message || '消费者服务当前无法验证登录状态。'
  } finally {
    profileLoading.value = false
  }
}

function goAccount() { uni.navigateTo({ url: '/pages/account/index' }) }
function goOrders() { uni.navigateTo({ url: '/pages/orders/index' }) }

async function submitAccount() {
  if (!canSubmit.value) {
    if (accountMode.value === 'register') accountMessage.value = '服务协议与隐私政策尚未配置，注册暂不可提交。'
    return
  }
  busy.value = true
  accountMessage.value = isConsumerApiConfigured() ? '正在连接消费者服务…' : '消费者 API 地址尚未配置。'
  try {
    await consumerApi.auth.login({ account: account.value.trim(), password: password.value })
    await consumerApi.auth.me()
    accountMessage.value = '登录成功。'
    uni.showToast({ title: '登录成功', icon: 'success' })
    uni.reLaunch({ url: '/pages/mine/index' })
  } catch (error) {
    accountMessage.value = error?.message || '登录失败，请稍后重试。'
  } finally {
    busy.value = false
  }
}

function selectTab(tab) {
  if (tab.path === 'home') return uni.reLaunch({ url: '/pages/home/index' })
  uni.redirectTo({ url: '/pages/' + tab.path + '/index' })
}

onShow(() => { if (props.mode === 'profile') refreshProfile() })
</script>

<style scoped>
.screen { height: 100vh; max-width: 600px; margin: 0 auto; padding-bottom: calc(56px + env(safe-area-inset-bottom, 0px)); box-sizing: border-box; background: #f7f6f5; }
.safe-top { padding-top: env(safe-area-inset-top, 0px); }
.top { height: calc(56px + env(safe-area-inset-top, 0px)); display: flex; align-items: center; justify-content: space-between; padding: 0 8px; color: #fff; background: var(--brand); box-sizing: border-box; }
.top-icon { width: 48px; height: 48px; display: grid; place-items: center; }
.top-title { font-size: 18px; font-weight: 700; }
.page-scroll { height: calc(100vh - 112px - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px)); padding: 12px; box-sizing: border-box; }
.account-card { padding: 14px; border-radius: 14px; background: #fff; }
.mode-switch { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; border-radius: 28px; background: #f2f1f0; }
.mode-switch button { min-height: 48px; border-radius: 24px; color: #595959; font-weight: 650; }
.mode-switch .selected { color: #fff; background: var(--brand); }
.account-icon { width: 58px; height: 58px; display: grid; place-items: center; margin: 18px auto 7px; border-radius: 50%; background: #fff0ed; }
.account-icon .home-icon { width: 30px; height: 30px; }
.form-heading { display: block; margin-bottom: 10px; text-align: center; font-size: 18px; font-weight: 700; }
.field { min-height: 56px; display: flex; align-items: center; gap: 10px; margin-top: 10px; padding: 0 12px; border-radius: 9px; color: #222; background: #f7f6f5; }
.field text { width: 72px; flex: none; font-size: 14px; font-weight: 600; }
.field input { min-width: 0; flex: 1; min-height: 48px; color: #222; font-size: 15px; }
.agreement { display: flex; min-height: 48px; align-items: center; gap: 8px; color: #595959; font-size: 13px; }
.unchecked { width: 18px; height: 18px; flex: none; border: 1px solid #777; border-radius: 4px; background: #fff; }
.submit { display: flex; width: 100%; min-height: 52px; align-items: center; justify-content: center; border-radius: 26px; color: #fff; background: var(--brand); font-size: 16px; font-weight: 700; }
.submit[disabled] { opacity: .58; }
.form-note { display: block; margin-top: 10px; color: #595959; text-align: center; font-size: 13px; }
.profile-hero { min-height: 196px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; border-radius: 14px; color: #fff; background: linear-gradient(145deg, #f4ad91, #ea7057); font-size: 16px; font-weight: 700; }
.profile-hero .public-id { font-size: 12px; font-weight: 400; overflow-wrap: anywhere; }
.profile-login { min-height: 48px; padding: 0 18px; border-radius: 24px; color: var(--brand); background: #fff; }
.order-link { width: 100%; text-align: left; }
.avatar { width: 80px; height: 80px; display: grid; place-items: center; border: 4px solid #fff; border-radius: 50%; background: #fff; }
.avatar .home-icon { width: 48px; height: 48px; }
.list-card { overflow: hidden; margin-top: 12px; padding: 0 12px; border-radius: 12px; background: #fff; }
.list-row { min-height: 66px; display: flex; align-items: center; gap: 10px; border-bottom: 1px solid #eee9e6; }
.list-row:last-child { border-bottom: 0; }
.row-icon { width: 40px; height: 40px; display: grid; flex: none; place-items: center; border-radius: 10px; background: #fff0ed; }
.row-icon .home-icon { width: 23px; height: 23px; }
.row-title { color: #222; font-size: 15px; font-weight: 650; }
.row-value { margin-left: auto; color: #595959; font-size: 13px; text-align: right; }
.chevron { width: 14px; height: 14px; margin-left: 2px; transform: rotate(180deg); }
.hint { display: flex; align-items: center; gap: 7px; margin: 12px 3px; color: #595959; font-size: 13px; line-height: 1.45; }
.hint .home-icon { width: 18px; height: 18px; }
.setting-copy { min-width: 0; flex: 1; }
.setting-copy text { display: block; }
.setting-status { margin-top: 4px; color: #595959; font-size: 13px; }
.logout { margin-top: 10px; border-bottom: 0; border-radius: 10px; background: #f1f0ef; }
.disabled-row .row-title, .disabled-row .setting-status { color: #777; }
.tab-region { position: fixed; z-index: 3; right: 0; bottom: 0; left: 0; padding-bottom: env(safe-area-inset-bottom, 0px); border-top: 1px solid #e4e0de; background: #fff; }
.tabs { display: grid; max-width: 600px; margin: 0 auto; grid-template-columns: repeat(5, minmax(0, 1fr)); }
.tab { min-width: 0; min-height: 56px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; padding: 4px 0; color: #595959; font-size: 12px; }
.tab.current { color: var(--brand); font-weight: 700; }
@media (max-width: 360px) {
  .page-scroll { padding: 10px; }
  .account-card { padding: 10px; }
  .field { gap: 6px; padding: 0 8px; }
  .field text { width: 68px; font-size: 13px; }
  .row-icon { width: 36px; height: 36px; }
  .row-value { font-size: 12px; }
}
</style>
