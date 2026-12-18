<template>
  <AppPageLayout class="st-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="设置"
        manual-back
        :back-icon="assetUrl('static/settings/back.svg')"
        @back="back"
      />
    </template>

    <view class="st-body">
        <view class="st-card" role="list">
          <HomeButton
            v-for="item in settingItems"
            :key="item.id"
            class="st-row"
            role="listitem"
            :aria-label="`${item.title}，${item.status}`"
            @click="onSettingClick(item)"
          >
            <view class="st-icon-wrap">
              <image class="st-icon" :src="assetUrl(item.icon)" mode="aspectFit" />
            </view>
            <view class="st-copy">
              <text class="st-title">{{ item.title }}</text>
              <text class="st-subtitle">{{ item.status }}</text>
            </view>
            <image
              class="st-chevron"
              :src="assetUrl('static/settings/chevron.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
          </HomeButton>
        </view>

        <HomeButton
          class="st-logout"
          :class="{ 'is-disabled': !canLogout }"
          :disabled="!canLogout || loggingOut"
          :aria-disabled="!canLogout || loggingOut ? 'true' : 'false'"
          :aria-label="logoutLabel"
          @click="onLogout"
        >
          <view class="st-icon-wrap">
            <image class="st-icon" :src="assetUrl('static/settings/logout.svg')" mode="aspectFit" />
          </view>
          <view class="st-copy">
            <text class="st-title">退出登录</text>
            <text class="st-subtitle">{{ logoutSubtitle }}</text>
          </view>
          <image
            class="st-chevron"
            :src="assetUrl('static/settings/chevron.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
        </HomeButton>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { clearConsumerToken, getConsumerToken } from '../api/client.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B8-03 设置：二级页，无底部 TabBar。
 * 四项入口保持真实待接入状态；退出登录按会话状态启用，走既有 auth.logout，不伪造成功。
 */
const authenticated = ref(false)
const authChecking = ref(false)
const loggingOut = ref(false)

const notificationStatus = ref('设置项待配置')

const settingItems = computed(() => [
  {
    id: 'security',
    title: '账号与安全',
    status: '查看安全入口',
    icon: 'static/settings/shield.svg',
    path: '/pages/security/index',
  },
  {
    id: 'notifications',
    title: '通知偏好',
    status: notificationStatus.value,
    icon: 'static/settings/bell.svg',
  },
  {
    id: 'privacy',
    title: '隐私政策',
    status: '正式文本未发布',
    icon: 'static/settings/lock.svg',
    path: '/pages/privacy/index',
  },
  {
    id: 'about',
    title: '关于我们',
    status: '版本与协议入口',
    icon: 'static/settings/info.svg',
    path: '/pages/about/index',
  },
])

const canLogout = computed(() => authenticated.value && !authChecking.value && !loggingOut.value)
const logoutSubtitle = computed(() => {
  if (authChecking.value) return '正在确认登录状态…'
  if (loggingOut.value) return '正在退出…'
  if (authenticated.value) return '退出当前消费者账号'
  return '登录后可用'
})
const logoutLabel = computed(() => `退出登录，${logoutSubtitle.value}`)

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/mine/index') })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

async function onSettingClick(item) {
  if (item?.id === 'notifications' && hasRealConsumerApi() && authenticated.value) {
    try {
      await consumerApi.notificationPreferences.update({
        channel_kind: 'in_app',
        topic_code: 'order',
        enabled: true,
      })
      notificationStatus.value = '订单通知已开启（in_app/order）'
      toast('已保存通知偏好')
    } catch (err) {
      if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
        toast('通知偏好接口未启用')
      } else {
        toast(err?.message || '保存失败')
      }
    }
    return
  }
  if (item?.path) {
    uni.navigateTo({
      url: item.path,
      fail: () => toast(item.status || '页面尚未接通'),
    })
    return
  }
  toast(item.status)
}

async function refreshNotificationHint() {
  notificationStatus.value = '设置项待配置'
  if (!hasRealConsumerApi() || !getConsumerToken()) return
  try {
    const data = await consumerApi.notificationPreferences.list()
    const items = Array.isArray(data?.items) ? data.items : []
    const enabled = items.filter((row) => row.enabled === true).length
    notificationStatus.value = items.length
      ? `已配置 ${items.length} 项（${enabled} 项开启）`
      : '暂无偏好记录，点击开启订单通知'
  } catch (err) {
    if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
      notificationStatus.value = '接口未启用'
    }
  }
}

async function refreshAuth() {
  authChecking.value = true
  authenticated.value = false
  if (!getConsumerToken()) {
    authChecking.value = false
    await refreshNotificationHint()
    return
  }
  try {
    await consumerApi.auth.me()
    authenticated.value = true
    await refreshNotificationHint()
  } catch {
    authenticated.value = false
  } finally {
    authChecking.value = false
  }
}

async function onLogout() {
  if (!canLogout.value) return

  const confirmed = await new Promise((resolve) => {
    uni.showModal({
      title: '退出登录',
      content: '确认退出当前消费者账号？',
      confirmText: '退出',
      cancelText: '取消',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
  if (!confirmed) return

  loggingOut.value = true
  try {
    await consumerApi.auth.logout()
  } catch (_) {
    /* 与我的页一致：无论远端是否成功都清理本地会话 */
  } finally {
    clearConsumerToken()
    authenticated.value = false
    loggingOut.value = false
    toast('已退出登录')
    openTabPage('/pages/mine/index')
  }
}

onShow(() => {
  refreshAuth()
})
</script>

<style scoped src="./settings-page.css"></style>
