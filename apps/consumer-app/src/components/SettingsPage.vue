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

        <view
          v-if="showPreferencePanel"
          class="st-card st-pref-card"
          role="list"
          aria-label="通知偏好明细"
        >
          <text class="st-pref-heading">应用内通知</text>
          <HomeButton
            v-for="pref in preferenceItems"
            :key="`${pref.channel_kind}:${pref.topic_code}`"
            class="st-row"
            role="listitem"
            :disabled="prefSaving"
            :aria-label="`${pref.label}，${pref.enabled ? '已开启' : '已关闭'}`"
            @click="togglePreference(pref)"
          >
            <view class="st-copy">
              <text class="st-title">{{ pref.label }}</text>
              <text class="st-subtitle">{{ pref.channel_kind }} / {{ pref.topic_code }}</text>
            </view>
            <text class="st-pref-state" :class="{ 'is-on': pref.enabled }">
              {{ prefSavingKey === prefKey(pref) ? '保存中…' : (pref.enabled ? '开' : '关') }}
            </text>
          </HomeButton>
          <text v-if="!preferenceItems.length" class="st-pref-empty">暂无偏好记录，可点上方「通知偏好」开启订单通知</text>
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
const preferenceItems = ref([])
const prefSaving = ref(false)
const prefSavingKey = ref('')
const prefsCapability = ref(true)

const TOPIC_LABELS = {
  order: '订单通知',
  promo: '活动通知',
  system: '系统通知',
  chat: '私信通知',
}

const showPreferencePanel = computed(() => (
  hasRealConsumerApi() && authenticated.value && prefsCapability.value
))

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

function prefKey(pref) {
  return `${pref?.channel_kind || ''}:${pref?.topic_code || ''}`
}

function mapPreference(row) {
  const topic = String(row?.topic_code || '').trim()
  const channel = String(row?.channel_kind || 'in_app').trim() || 'in_app'
  return {
    channel_kind: channel,
    topic_code: topic,
    enabled: row?.enabled === true,
    label: TOPIC_LABELS[topic] || (topic ? `主题 ${topic}` : '通知项'),
  }
}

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
    if (!prefsCapability.value) {
      toast('通知偏好接口未启用')
      return
    }
    if (preferenceItems.value.some((row) => row.topic_code === 'order')) {
      toast('可在下方明细开关各主题')
      return
    }
    try {
      await consumerApi.notificationPreferences.update({
        channel_kind: 'in_app',
        topic_code: 'order',
        enabled: true,
      })
      toast('已开启订单通知')
      await refreshNotificationHint()
    } catch (err) {
      if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
        prefsCapability.value = false
        notificationStatus.value = '接口未启用'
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

async function togglePreference(pref) {
  if (!pref?.topic_code || prefSaving.value) return
  prefSaving.value = true
  prefSavingKey.value = prefKey(pref)
  try {
    const data = await consumerApi.notificationPreferences.update({
      channel_kind: pref.channel_kind || 'in_app',
      topic_code: pref.topic_code,
      enabled: !pref.enabled,
    })
    const next = mapPreference(data?.record || data || {
      ...pref,
      enabled: !pref.enabled,
    })
    preferenceItems.value = preferenceItems.value.map((row) => (
      prefKey(row) === prefKey(pref) ? next : row
    ))
    const enabled = preferenceItems.value.filter((row) => row.enabled).length
    notificationStatus.value = `已配置 ${preferenceItems.value.length} 项（${enabled} 项开启）`
    toast(next.enabled ? '已开启' : '已关闭')
  } catch (err) {
    if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
      prefsCapability.value = false
      notificationStatus.value = '接口未启用'
      toast('通知偏好接口未启用')
    } else {
      toast(err?.message || '保存失败')
    }
  } finally {
    prefSaving.value = false
    prefSavingKey.value = ''
  }
}

async function refreshNotificationHint() {
  notificationStatus.value = '设置项待配置'
  preferenceItems.value = []
  prefsCapability.value = true
  if (!hasRealConsumerApi() || !getConsumerToken()) return
  try {
    const data = await consumerApi.notificationPreferences.list()
    const items = Array.isArray(data?.items) ? data.items.map(mapPreference).filter((row) => row.topic_code) : []
    preferenceItems.value = items
    const enabled = items.filter((row) => row.enabled === true).length
    notificationStatus.value = items.length
      ? `已配置 ${items.length} 项（${enabled} 项开启）`
      : '暂无偏好记录，点击开启订单通知'
  } catch (err) {
    if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
      prefsCapability.value = false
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
