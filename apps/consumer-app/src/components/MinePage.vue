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
        <view class="mine-avatar" @click="goAccount">
          <image :src="avatarSrc" mode="aspectFill" />
        </view>
        <HomeButton class="mine-user-meta" @click="goAccount">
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
            <text class="mine-asset-value">—</text>
          </view>
          <view class="mine-asset-chevron"><HomeIcon name="next" inherit-size /></view>
        </HomeButton>
        <HomeButton class="mine-asset-item" @click="openAccount('可用代金券')">
          <view class="mine-asset-icon"><HomeIcon name="ticket" inherit-size /></view>
          <view class="mine-asset-copy">
            <text class="mine-asset-label">可用代金券</text>
            <text class="mine-asset-value">—</text>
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

const orderEntries = [
  { label: '待付款', icon: 'order-pay' },
  { label: '待发货', icon: 'order-ship' },
  { label: '待收货', icon: 'order-receive' },
  { label: '待评价', icon: 'order-review' },
  { label: '退款/售后', icon: 'order-after', path: '/pages/after-sales-records/index', afterSales: true },
]

const menu = [
  { label: '我的收藏', icon: 'heart', path: '/pages/favorites/index', needAuth: true },
  { label: '浏览记录', icon: 'history', path: '/pages/browsing-history/index', needAuth: true },
  {
    label: '收货地址',
    icon: 'location',
    path: '/pages/addresses/index',
    needAuth: true,
  },
  { label: '交易记录', icon: 'order-pay', path: '/pages/transaction-records/index', needAuth: true },
  { label: '客服中心', icon: 'headset', path: '/pages/support/index' },
  { label: '帮助与反馈', icon: 'help', path: '/pages/faq/index' },
]

const displayName = computed(() => (authLoggedIn.value ? '消费者账号已登录' : '待登录'))
const displayHint = computed(() => authMessage.value)
const avatarSrc = computed(() => assetUrl('static/mine/avatar-guest.png'))

function go(url) {
  uni.navigateTo({ url })
}

function goAccount() {
  go('/pages/account/index')
}

function goOrders() {
  if (!authLoggedIn.value) {
    go('/pages/account/index')
    return
  }
  go('/pages/orders/index')
}

function openOrderEntry(item) {
  if (!authLoggedIn.value) {
    go('/pages/account/index')
    return
  }
  if (item?.afterSales) {
    go(item.path || '/pages/after-sales-records/index')
    return
  }
  goOrders()
}

function openAccount(label) {
  if (!authLoggedIn.value) {
    go('/pages/account/index')
    return
  }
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
  if (item.needAuth && !authLoggedIn.value) {
    go('/pages/account/index')
    return
  }
  if (item.path) {
    go(item.path)
    return
  }
  toast(item.label + '服务尚未接入')
}

async function refreshAuth() {
  if (!getConsumerToken()) {
    authLoggedIn.value = false
    authMessage.value = isConsumerApiConfigured()
      ? '登录后享受更多服务 ›'
      : '消费者 API 地址尚未配置'
    return
  }
  try {
    await consumerApi.auth.me()
    authLoggedIn.value = true
    authMessage.value = '身份已由消费者服务确认'
  } catch (error) {
    authLoggedIn.value = false
    authMessage.value = error?.message || '登录状态无法确认，请重新登录'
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
  }
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onShow(refreshAuth)
</script>

<style scoped src="./mine-page.css"></style>
