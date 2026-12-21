<template>
  <AppPageLayout
    class="pf-page"
    :show-tab-bar="false"
    :footer-visible="editingNickname"
    adapt-keyboard
  >
    <template #nav>
      <AppNavBar
        title="个人资料"
        manual-back
        :back-icon="assetUrl('static/profile/back.svg')"
        @back="back"
      />
    </template>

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

        <view v-if="editingNickname" class="pf-edit-card" role="form" aria-label="修改昵称">
          <text class="pf-edit-title">修改昵称</text>
          <input
            class="pf-edit-input"
            v-model="nicknameDraft"
            maxlength="80"
            :disabled="savingNickname"
            aria-label="昵称"
            placeholder="请输入昵称（1–80 字）"
          />
          <text class="pf-edit-hint">仅支持昵称修改；头像、手机号与邮箱尚未开放。</text>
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

    <template #footer>
      <view class="pf-footer">
        <HomeButton
          class="pf-footer-cancel"
          :disabled="savingNickname"
          @click="cancelNicknameEdit"
        >
          取消
        </HomeButton>
        <HomeButton
          class="pf-footer-save"
          :class="{ 'is-disabled': !canSaveNickname || savingNickname }"
          :disabled="!canSaveNickname || savingNickname"
          @click="saveNickname"
        >
          {{ savingNickname ? '保存中…' : '保存昵称' }}
        </HomeButton>
      </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'
import { beginWriteGuard, endWriteGuard } from '../utils/global-state.js'

/**
 * B8-02 / C05-1：个人资料二级页。
 * GET /profile 读取本人公开编号与昵称；PATCH 仅改昵称。
 * 头像上传、手机/邮箱修改未开放，不得模拟成功。
 */
const loading = ref(false)
const authenticated = ref(false)
const publicId = ref('')
const nickname = ref('')
const createdAt = ref('')
const updatedAt = ref('')
const statusMessage = ref('登录后可查看个人资料。')
const editingNickname = ref(false)
const nicknameDraft = ref('')
const savingNickname = ref(false)

const placeholderAvatar = assetUrl('static/profile/avatar-placeholder.svg')
const avatarSrc = computed(() => placeholderAvatar)

const heroCaption = computed(() => {
  if (loading.value) return '正在加载个人资料…'
  if (authenticated.value) {
    return nickname.value ? nickname.value : '消费者账号已登录'
  }
  return '当前为未登录状态'
})

const noticeText = computed(() => statusMessage.value)

const canSaveNickname = computed(() => {
  const trimmed = String(nicknameDraft.value || '').trim()
  if (!trimmed || trimmed.length > 80) return false
  if (/[\u0000-\u001F\u007F]/.test(trimmed)) return false
  return trimmed !== String(nickname.value || '').trim()
})

const profileRows = computed(() => {
  const loggedIn = authenticated.value
  return [
    {
      id: 'avatar',
      label: '头像',
      icon: 'static/profile/user.svg',
      value: loggedIn ? '头像上传尚未开放' : '登录后查看',
      editable: false,
    },
    {
      id: 'nickname',
      label: '昵称',
      icon: 'static/profile/edit.svg',
      value: loggedIn
        ? (nickname.value || '未设置昵称')
        : '登录后查看',
      editable: loggedIn,
    },
    {
      id: 'contact',
      label: '联系方式',
      icon: 'static/profile/phone.svg',
      value: loggedIn ? '手机与邮箱修改尚未开放' : '登录后查看',
      editable: false,
    },
  ]
})

function back() {
  if (editingNickname.value) {
    cancelNicknameEdit()
    return
  }
  uni.navigateBack({ fail: () => openTabPage('/pages/mine/index') })
}

function goAccount() {
  uni.navigateTo({ url: '/pages/account/index' })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function applyProfile(data = {}) {
  publicId.value = data.public_id == null ? '' : String(data.public_id)
  nickname.value = data.nickname == null ? '' : String(data.nickname)
  createdAt.value = data.created_at == null ? '' : String(data.created_at)
  updatedAt.value = data.updated_at == null ? '' : String(data.updated_at)
}

function onRowClick(row) {
  if (!authenticated.value) {
    goAccount()
    return
  }
  if (row.id === 'nickname' && row.editable) {
    editingNickname.value = true
    nicknameDraft.value = nickname.value
    statusMessage.value = '昵称须为 1–80 个字符，去除首尾空白，不可含控制字符。'
    return
  }
  if (row.id === 'avatar') {
    toast('头像上传尚未开放')
    return
  }
  if (row.id === 'contact') {
    toast('手机号与邮箱修改尚未开放')
    return
  }
}

function cancelNicknameEdit() {
  editingNickname.value = false
  nicknameDraft.value = nickname.value
  statusMessage.value = nickname.value
    ? '已展示授权账户资料。'
    : '可设置昵称；头像与联系方式尚未开放。'
}

async function saveNickname() {
  if (!canSaveNickname.value || savingNickname.value) return
  const next = String(nicknameDraft.value || '').trim()
  if (!beginWriteGuard('profile-nickname')) {
    toast('正在保存，请稍候')
    return
  }
  savingNickname.value = true
  try {
    const data = await consumerApi.profile.updateNickname(next)
    applyProfile(data || {})
    editingNickname.value = false
    statusMessage.value = '昵称已更新。'
    toast('昵称已保存')
  } catch (error) {
    if (error?.status === 422) {
      statusMessage.value = error?.message || '昵称不符合要求，请修改后重试。'
    } else if (error?.status === 401) {
      authenticated.value = false
      statusMessage.value = error?.message || '登录状态已失效，请重新登录。'
      editingNickname.value = false
    } else {
      statusMessage.value = error?.message || '昵称保存失败，请稍后重试。'
    }
    toast(statusMessage.value)
  } finally {
    savingNickname.value = false
    endWriteGuard('profile-nickname')
  }
}

async function refreshProfile() {
  loading.value = true
  authenticated.value = false
  publicId.value = ''
  nickname.value = ''
  createdAt.value = ''
  updatedAt.value = ''

  if (!getConsumerToken()) {
    statusMessage.value = '账户信息待授权'
    editingNickname.value = false
    loading.value = false
    return
  }

  try {
    const data = await consumerApi.profile.get()
    authenticated.value = true
    applyProfile(data || {})
    statusMessage.value = nickname.value
      ? '已展示授权账户资料。'
      : '可设置昵称；头像与联系方式尚未开放。'
  } catch (error) {
    authenticated.value = false
    editingNickname.value = false
    if (error?.status === 404 || error?.status === 503) {
      statusMessage.value = error?.message || '个人资料接口尚未可用。'
    } else {
      statusMessage.value = error?.message || '消费者服务当前无法验证登录状态。'
    }
  } finally {
    loading.value = false
  }
}

onShow(() => {
  refreshProfile()
})
</script>

<style scoped src="./profile-page.css"></style>
