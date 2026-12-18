<template>
  <AppPageLayout class="mine-page" show-tab-bar tab-current="mine">
    <template #nav>
    <view class="mine-hero">
      <view class="mine-top">
        <view class="mine-brand">
          <image
            class="mine-brand-logo"
            :src="assetUrl('static/home/brand-logo.png')"
            mode="aspectFit"
            aria-hidden="true"
          />
          <view class="mine-brand-copy">
            <text class="mine-brand-title">价值电商</text>
            <text class="mine-brand-sub">消费创造价值·让生活更美好</text>
          </view>
        </view>
        <view class="mine-top-actions">
          <HomeButton class="mine-icon-btn" aria-label="设置" @click="go('/pages/settings/index')">
            <view class="mine-top-glyph"><HomeIcon name="settings-white" inherit-size /></view>
          </HomeButton>
          <HomeButton class="mine-icon-btn" aria-label="消息" @click="go('/pages/messages/index')">
            <view class="mine-top-glyph"><HomeIcon name="bell-white" inherit-size /></view>
          </HomeButton>
        </view>
      </view>

      <view class="mine-user-row">
        <view class="mine-avatar" @click="goProfileOrAccount">
          <image :src="avatarSrc" mode="aspectFill" />
        </view>
        <HomeButton class="mine-user-meta" @click="goProfileOrAccount">
          <text class="mine-user-name">{{ displayName }}</text>
          <text class="mine-user-hint">{{ displayHint }}</text>
        </HomeButton>
        <HomeButton
          v-if="!authLoggedIn"
          class="mine-login-btn"
          @click="go('/pages/account/index')"
        >
          立即登录
        </HomeButton>
        <HomeButton v-else class="mine-login-btn" @click="logout">退出</HomeButton>
      </view>
    </view>
    </template>

    <view class="mine-main">
      <view class="mine-asset-card">
        <HomeButton class="mine-asset-item" @click="openAccount('我的贡献值')">
          <view class="mine-asset-icon"><HomeIcon name="coin" inherit-size /></view>
          <view class="mine-asset-copy">
            <text class="mine-asset-label">我的贡献值</text>
            <text class="mine-asset-value">{{ contributionLabel }}</text>
          </view>
          <view class="mine-asset-chevron"><HomeIcon name="next" inherit-size /></view>
        </HomeButton>
        <HomeButton class="mine-asset-item" @click="openAccount('可用代金券')">
          <view class="mine-asset-icon"><HomeIcon name="ticket" inherit-size /></view>
          <view class="mine-asset-copy">
            <text class="mine-asset-label">可用代金券</text>
            <text class="mine-asset-value">{{ voucherLabel }}</text>
          </view>
          <view class="mine-asset-chevron"><HomeIcon name="next" inherit-size /></view>
        </HomeButton>
      </view>

      <view class="mine-order-card">
        <view class="mine-order-head">
          <text class="mine-order-title">我的订单</text>
          <HomeButton class="mine-order-all" @click="goOrders">全部订单 ›</HomeButton>
        </view>
        <view class="mine-order-grid">
          <HomeButton
            v-for="item in orderEntries"
            :key="item.label"
            class="mine-order-item"
            @click="openOrderEntry(item)"
          >
            <view class="mine-order-icon"><HomeIcon :name="item.icon" inherit-size /></view>
            <text class="mine-order-label">{{ item.label }}</text>
          </HomeButton>
        </view>
      </view>

      <view class="mine-menu-card">
        <HomeButton
          v-for="item in menu"
          :key="item.label"
          class="mine-menu-row"
          @click="openMenu(item)"
        >
          <view class="mine-menu-icon"><HomeIcon :name="item.icon" inherit-size /></view>
          <text class="mine-menu-label">{{ item.label }}</text>
          <view class="mine-menu-chevron"><HomeIcon name="next" inherit-size /></view>
        </HomeButton>
      </view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { consumerApi } from '../api/consumer.js'
import { clearConsumerToken, getConsumerToken, isConsumerApiConfigured } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'

const authLoggedIn = ref(false)
const authMessage = ref('登录后享受更多服务 ›')
const profileNickname = ref('')
const profilePublicId = ref('')
const contributionLabel = ref('查看')
const voucherLabel = ref('查看')

const orderEntries = [
  { label: '待付款', icon: 'order-pay', status: 'pending_payment' },
  { label: '待发货', icon: 'order-ship', status: 'pending_shipment' },
  { label: '待收货', icon: 'order-receive', status: 'pending_receipt' },
  { label: '待评价', icon: 'order-review', status: 'pending_review' },
  { label: '退款/售后', icon: 'order-after', path: '/pages/after-sales-records/index', afterSales: true },
]

const menu = [
  { label: '我的收藏', icon: 'heart', path: '/pages/favorites/index' },
  { label: '浏览记录', icon: 'history', path: '/pages/browsing-history/index' },
  { label: '收货地址', icon: 'location', path: '/pages/addresses/index' },
  { label: '会员记录', icon: 'user', path: '/pages/membership/index' },
  { label: '发票申请', icon: 'clip', path: '/pages/invoices/index' },
  { label: '支付记录', icon: 'order-pay', path: '/pages/payment-observations/index' },
  { label: '交易记录', icon: 'order-pay', path: '/pages/transaction-records/index' },
  { label: '商家入驻', icon: 'store', path: '/pages/merchant-join/index' },
  { label: '客服中心', icon: 'headset', path: '/pages/support/index' },
  { label: '帮助与反馈', icon: 'help', path: '/pages/faq/index' },
]

const displayName = computed(() => {
  if (!authLoggedIn.value) return '待登录'
  if (profileNickname.value) return profileNickname.value
  return '消费者账号已登录'
})
const displayHint = computed(() => {
  if (!authLoggedIn.value) return authMessage.value
  if (profilePublicId.value) return `账号编号：${profilePublicId.value}`
  return authMessage.value
})
const avatarSrc = computed(() => assetUrl('static/mine/avatar-guest.png'))

function go(url) {
  uni.navigateTo({ url })
}

function goAccount() {
  go('/pages/account/index')
}

function goProfileOrAccount() {
  if (authLoggedIn.value) {
    go('/pages/profile/index')
    return
  }
  goAccount()
}

function goOrders(status) {
  const q = status ? `?status=${encodeURIComponent(status)}` : ''
  go(`/pages/orders/index${q}`)
}

function openOrderEntry(item) {
  if (item?.afterSales) {
    go(item.path || '/pages/after-sales-records/index')
    return
  }
  goOrders(item?.status)
}

function openAccount(label) {
  if (label === '我的贡献值') {
    go('/pages/contribution/index')
    return
  }
  if (label === '可用代金券') {
    go('/pages/coupons/index')
    return
  }
  toast(label + '服务尚未接入')
}

function openMenu(item) {
  if (item.path) {
    go(item.path)
    return
  }
  toast(item.label + '服务尚未接入')
}

async function refreshAssets() {
  if (!authLoggedIn.value) {
    contributionLabel.value = '登录后查看'
    voucherLabel.value = '登录后查看'
    return
  }
  contributionLabel.value = '加载中'
  voucherLabel.value = '加载中'
  try {
    const account = await consumerApi.contribution.account()
    const raw =
      account?.balance_units ??
      account?.display_balance ??
      account?.balance
    const balance = raw == null || raw === '' ? '' : String(raw)
    contributionLabel.value = balance || '暂无'
  } catch (err) {
    contributionLabel.value = err?.status === 404 ? '暂无账户' : '查看明细'
  }
  try {
    // Formal path: technical account only. balance_units ≠ redeemable coupon count.
    await consumerApi.vouchers.account()
    const intents = await consumerApi.vouchers.intents({ page: 1, page_size: 1 })
    const draftTotal = Number(intents?.total)
    voucherLabel.value = Number.isFinite(draftTotal) && draftTotal > 0
      ? `规划 ${draftTotal}`
      : '暂无可兑付券'
  } catch (err) {
    const status = Number(err?.status || 0)
    voucherLabel.value = status === 503 || status === 404 ? '暂未开放' : '查看'
  }
}

async function refreshAuth() {
  profileNickname.value = ''
  profilePublicId.value = ''
  if (!getConsumerToken()) {
    authLoggedIn.value = false
    authMessage.value = isConsumerApiConfigured()
      ? '登录后享受更多服务 ›'
      : '消费者 API 地址尚未配置'
    await refreshAssets()
    return
  }
  try {
    // C05-1：优先本人资料；失败再回退 auth/me 确认会话，不伪造昵称/头像
    try {
      const profile = await consumerApi.profile.get()
      authLoggedIn.value = true
      profileNickname.value = profile?.nickname == null ? '' : String(profile.nickname)
      profilePublicId.value = profile?.public_id == null ? '' : String(profile.public_id)
      authMessage.value = profileNickname.value
        ? '点击头像可编辑昵称'
        : '身份已由消费者服务确认'
      await refreshAssets()
      return
    } catch (profileError) {
      if (profileError?.status === 401) throw profileError
    }
    await consumerApi.auth.me()
    authLoggedIn.value = true
    authMessage.value = '身份已由消费者服务确认'
    await refreshAssets()
  } catch (error) {
    authLoggedIn.value = false
    authMessage.value = error?.message || '登录状态无法确认，请重新登录'
    await refreshAssets()
  }
}

async function logout() {
  try {
    await consumerApi.auth.logout()
  } catch (_) {
    /* local clear still required */
  } finally {
    clearConsumerToken()
    authLoggedIn.value = false
    authMessage.value = '已退出登录'
    contributionLabel.value = '登录后查看'
    voucherLabel.value = '登录后查看'
  }
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onShow(refreshAuth)
</script>

<style scoped src="./mine-page.css"></style>
