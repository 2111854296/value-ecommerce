<template>
  <view class="pf-page">
    <view class="pf-chrome">
      <view class="pf-nav">
        <HomeButton class="pf-nav-btn" aria-label="返回" @click="back">
          <image class="pf-nav-icon" :src="assetUrl('static/profile/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="pf-nav-title">个人资料</text>
        <view class="pf-nav-spacer" />
      </view>
    </view>

    <scroll-view scroll-y class="pf-scroll" :show-scrollbar="false">
      <view class="pf-body">
        <view class="pf-hero">
          <image
            class="pf-hero-bg"
            :src="assetUrl('static/profile/hero-landscape.svg')"
            mode="aspectFill"
            aria-hidden="true"
          />
          <view class="pf-hero-shade" aria-hidden="true" />
          <view class="pf-avatar-wrap">
            <image
              class="pf-avatar"
              :src="avatarSrc"
              mode="aspectFill"
              :aria-label="authenticated ? '用户头像' : '默认头像'"
            />
          </view>
          <text class="pf-caption">{{ heroCaption }}</text>
          <text v-if="authenticated && publicId" class="pf-public-id">账号编号：{{ publicId }}</text>
        </view>

        <view class="pf-card" role="list">
          <HomeButton
            v-for="row in profileRows"
            :key="row.id"
            class="pf-row"
            role="listitem"
            :aria-label="`${row.label}，${row.value}`"
            @click="onRowClick(row)"
          >
            <view class="pf-icon-box">
              <image class="pf-icon" :src="assetUrl(row.icon)" mode="aspectFit" />
            </view>
            <text class="pf-label">{{ row.label }}</text>
            <text class="pf-value">{{ row.value }}</text>
            <image
              class="pf-chevron"
              :src="assetUrl('static/profile/chevron.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
          </HomeButton>
        </view>

        <view class="pf-notice" role="status" aria-live="polite">
          <image
            class="pf-notice-icon"
            :src="assetUrl('static/profile/info.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
          <text class="pf-notice-text">{{ noticeText }}</text>
        </view>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B8-02 个人资料：二级页，无底部 TabBar。
 * 仅展示 auth/me 返回的真实字段；头像/昵称/联系方式编辑接口未提供时不伪造、不降级已接通鉴权。
 */
const loading = ref(false)
const authenticated = ref(false)
const publicId = ref('')
const avatarUrl = ref('')
const nickname = ref('')
const contact = ref('')
const statusMessage = ref('登录后可查看个人资料。')

const placeholderAvatar = assetUrl('static/profile/avatar-placeholder.svg')

const avatarSrc = computed(() => {
  const url = String(avatarUrl.value || '').trim()
  return url || placeholderAvatar
})

const heroCaption = computed(() => {
  if (loading.value) return '正在验证登录状态…'
  if (authenticated.value) return '消费者账号已登录'
  return '当前为未登录状态'
})

const noticeText = computed(() => statusMessage.value)

const profileRows = computed(() => {
  const loggedIn = authenticated.value
  return [
    {
      id: 'avatar',
      label: '头像',
      icon: 'static/profile/user.svg',
      value: loggedIn
        ? (avatarUrl.value ? '已授权头像' : '资料接口尚未提供')
        : '登录后查看',
      editable: false,
    },
    {
      id: 'nickname',
      label: '昵称',
      icon: 'static/profile/edit.svg',
      value: loggedIn
        ? (nickname.value || '资料接口尚未提供')
        : '登录后查看',
      editable: false,
    },
    {
      id: 'contact',
      label: '联系方式',
      icon: 'static/profile/phone.svg',
      value: loggedIn
        ? (contact.value || '资料接口尚未提供')
        : '登录后查看',
      editable: false,
    },
  ]
})

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/mine/index') })
}

function goAccount() {
  uni.navigateTo({ url: '/pages/account/index' })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function onRowClick(row) {
  if (!authenticated.value) {
    goAccount()
    return
  }
  // 无已确认头像上传 / 昵称 / 联系方式编辑接口，不新增未授权流程。
  toast(row.value === '资料接口尚未提供'
    ? '个人资料编辑接口尚未提供'
    : '当前仅支持查看已授权资料')
}

function applyIdentity(identity = {}) {
  publicId.value = String(identity.public_id || '').trim()
  avatarUrl.value = String(
    identity.avatar_url
    || identity.avatar
    || identity.avatarUrl
    || '',
  ).trim()
  nickname.value = String(
    identity.nickname
    || identity.display_name
    || identity.displayName
    || '',
  ).trim()
  contact.value = String(
    identity.phone_masked
    || identity.mobile_masked
    || identity.contact
    || identity.phone
    || identity.mobile
    || '',
  ).trim()
}

async function refreshProfile() {
  loading.value = true
  authenticated.value = false
  publicId.value = ''
  avatarUrl.value = ''
  nickname.value = ''
  contact.value = ''

  if (!getConsumerToken()) {
    statusMessage.value = '账户信息待授权'
    loading.value = false
    return
  }

  try {
    const identity = await consumerApi.auth.me()
    authenticated.value = true
    applyIdentity(identity || {})
    const hasProfileFields = Boolean(avatarUrl.value || nickname.value || contact.value)
    statusMessage.value = hasProfileFields
      ? '已展示授权账户资料。'
      : '账户信息待授权'
  } catch (error) {
    authenticated.value = false
    statusMessage.value = error?.message || '消费者服务当前无法验证登录状态。'
  } finally {
    loading.value = false
  }
}

onShow(() => {
  refreshProfile()
})
</script>

<style scoped src="./profile-page.css"></style>
