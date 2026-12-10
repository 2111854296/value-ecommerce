<template>
  <view class="ad-page">
    <view class="ad-chrome">
      <view class="ad-nav">
        <HomeButton class="ad-nav-btn" aria-label="返回" @click="back">
          <image class="ad-nav-icon" :src="assetUrl('static/addresses/back.svg')" mode="aspectFit" />
        </HomeButton>
        <text class="ad-nav-title">{{ navTitle }}</text>
        <HomeButton class="ad-nav-btn" aria-label="首页" @click="home">
          <image class="ad-nav-icon" :src="assetUrl('static/addresses/home.svg')" mode="aspectFit" />
        </HomeButton>
      </view>
    </view>

    <scroll-view scroll-y class="ad-scroll" :show-scrollbar="false">
      <view class="ad-body">
        <text v-if="selectMode && loggedIn" class="ad-hint">请选择本次订单的收货地址</text>

        <view v-if="!loggedIn" class="ad-state">
          <text class="ad-state-title">登录后管理收货地址</text>
          <HomeButton class="ad-state-btn" @click="goAccount">注册 / 登录</HomeButton>
        </view>

        <view v-else-if="loading" class="ad-state" role="status">正在读取收货地址…</view>

        <view v-else-if="error" class="ad-state" role="status">
          <text class="ad-state-title">{{ error }}</text>
          <HomeButton class="ad-state-outline" @click="loadAddresses">重试</HomeButton>
        </view>

        <view v-else-if="!addresses.length" class="ad-empty">
          <image
            class="ad-empty-icon"
            :src="assetUrl('static/addresses/pin.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
          <text class="ad-empty-title">暂无收货地址</text>
          <text class="ad-empty-sub">请先新增收货地址</text>
        </view>

        <view
          v-for="item in (loggedIn && !loading && !error ? addresses : [])"
          :key="item.id"
          class="ad-card"
          :class="{ 'is-selected': selectMode && String(item.id) === String(selectedId) }"
        >
          <HomeButton
            class="ad-card-main"
            :aria-label="selectMode ? `选择地址：${item.recipient_name}` : `地址：${item.recipient_name}`"
            @click="onCardActivate(item)"
          >
            <view class="ad-select-row">
              <image
                v-if="selectMode"
                class="ad-select-icon"
                :src="assetUrl(String(item.id) === String(selectedId)
                  ? 'static/addresses/radio-on.svg'
                  : 'static/addresses/radio-off.svg')"
                mode="aspectFit"
                aria-hidden="true"
              />
              <view class="ad-card-copy">
                <view class="ad-line">
                  <text class="ad-name">{{ item.recipient_name }}</text>
                  <text class="ad-phone">{{ item.recipient_phone }}</text>
                </view>
                <view class="ad-region-row">
                  <text v-if="item.is_default" class="ad-tag">默认</text>
                  <text v-if="item.address_label" class="ad-label">{{ item.address_label }}</text>
                  <text class="ad-region">{{ formatRegion(item) }}</text>
                </view>
                <text class="ad-address">{{ item.street_address }}</text>
              </view>
            </view>
          </HomeButton>

          <view class="ad-actions">
            <HomeButton
              class="ad-action"
              :class="{ 'is-active': item.is_default }"
              :aria-label="item.is_default ? '默认地址' : '设为默认'"
              :disabled="item.is_default || busyId === item.id"
              @click="makeDefault(item)"
            >
              <image
                class="ad-action-icon"
                :src="assetUrl(item.is_default
                  ? 'static/addresses/radio-on.svg'
                  : 'static/addresses/radio-off.svg')"
                mode="aspectFit"
                aria-hidden="true"
              />
              <text>{{ item.is_default ? '默认地址' : '设为默认' }}</text>
            </HomeButton>

            <view class="ad-action-right">
              <HomeButton
                class="ad-action"
                aria-label="编辑地址"
                @click="startEdit(item)"
              >
                <image
                  class="ad-action-icon"
                  :src="assetUrl('static/addresses/edit.svg')"
                  mode="aspectFit"
                  aria-hidden="true"
                />
                <text>编辑</text>
              </HomeButton>
              <HomeButton
                class="ad-action"
                aria-label="删除地址"
                :disabled="busyId === item.id"
                @click="archiveAddress(item)"
              >
                <image
                  class="ad-action-icon"
                  :src="assetUrl('static/addresses/delete.svg')"
                  mode="aspectFit"
                  aria-hidden="true"
                />
                <text>删除</text>
              </HomeButton>
            </view>
          </view>
        </view>

      </view>
    </scroll-view>

    <view v-if="loggedIn" class="ad-footer">
      <HomeButton class="ad-add" aria-label="新增收货地址" @click="startCreate">
        <image class="ad-add-icon" :src="assetUrl('static/addresses/plus.svg')" mode="aspectFit" />
        <text>新增收货地址</text>
      </HomeButton>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B9-01 收货地址列表：管理模式 / 订单选择模式 / 空态。
 * 新增/编辑跳转 B9-02 独立页；选择订单地址不改变默认地址。
 */
const selectMode = ref(false)
const loading = ref(false)
const busyId = ref('')
const error = ref('')
const addresses = ref([])
const selectedId = ref('')

const authTick = ref(0)
const loggedIn = computed(() => {
  authTick.value
  return Boolean(getConsumerToken())
})
const navTitle = computed(() => (selectMode.value ? '选择收货地址' : '收货地址'))

function refreshAuthFlag() {
  authTick.value += 1
}

onLoad((query) => {
  selectMode.value = query?.select === '1' || query?.select === 'true'
  readSelectedId()
})

function readSelectedId() {
  try {
    const raw = typeof uni.getStorageSync === 'function'
      ? uni.getStorageSync('consumer_selected_address')
      : null
    const item = typeof raw === 'string' && raw ? JSON.parse(raw) : raw
    selectedId.value = item?.id != null ? String(item.id) : ''
  } catch {
    selectedId.value = ''
  }
}

function formatRegion(item) {
  return [item.province_name, item.city_name, item.district_name]
    .filter(Boolean)
    .join(' · ')
}

function back() {
  uni.navigateBack({ fail: home })
}

function home() {
  openTabPage('/pages/home/index')
}

function goAccount() {
  uni.navigateTo({ url: '/pages/account/index' })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function editQuery() {
  return selectMode.value ? '&from=select' : ''
}

function startCreate() {
  uni.navigateTo({
    url: selectMode.value
      ? '/pages/addresses/edit?from=select'
      : '/pages/addresses/edit',
  })
}

function startEdit(item) {
  const id = item?.id == null ? '' : String(item.id)
  if (!id) return
  uni.navigateTo({
    url: `/pages/addresses/edit?id=${encodeURIComponent(id)}${editQuery()}`,
  })
}

function onCardActivate(item) {
  if (!selectMode.value) return
  selectAddress(item)
}

function selectAddress(item) {
  // 仅回传本次订单所选地址，不调用 makeDefault。
  try {
    uni.setStorageSync('consumer_selected_address', item)
    selectedId.value = String(item.id)
  } catch {
    toast('无法保存所选地址')
    return
  }
  uni.navigateBack({ fail: home })
}

async function loadAddresses() {
  refreshAuthFlag()
  if (!getConsumerToken()) {
    addresses.value = []
    error.value = ''
    loading.value = false
    return
  }
  loading.value = true
  error.value = ''
  try {
    const result = await consumerApi.addresses.list()
    if (!Array.isArray(result?.items)) throw new Error('地址列表响应格式无法识别。')
    addresses.value = result.items
    readSelectedId()
  } catch (err) {
    addresses.value = []
    error.value = err?.message || '暂时无法读取收货地址。'
  } finally {
    loading.value = false
  }
}

async function makeDefault(item) {
  if (item.is_default) return
  busyId.value = String(item.id)
  try {
    await consumerApi.addresses.makeDefault(item.id)
    toast('已设为默认地址')
    await loadAddresses()
  } catch (err) {
    toast(err?.message || '设置默认地址失败')
  } finally {
    busyId.value = ''
  }
}

async function archiveAddress(item) {
  const confirmed = await new Promise((resolve) => {
    uni.showModal({
      title: '删除地址',
      content: `确认删除「${item.recipient_name || '该地址'}」？`,
      confirmText: '删除',
      cancelText: '取消',
      success: (res) => resolve(Boolean(res?.confirm)),
      fail: () => resolve(false),
    })
  })
  if (!confirmed) return

  busyId.value = String(item.id)
  try {
    await consumerApi.addresses.archive(item.id)
    toast('地址已删除')
    if (String(selectedId.value) === String(item.id)) {
      try { uni.removeStorageSync('consumer_selected_address') } catch { /* ignore */ }
      selectedId.value = ''
    }
    await loadAddresses()
  } catch (err) {
    toast(err?.message || '删除地址失败')
  } finally {
    busyId.value = ''
  }
}

onShow(() => {
  loadAddresses()
})

// 仅本地 H5 视觉验收：允许测试脚本注入列表态，不进入生产构建逻辑。
if (import.meta.env.DEV && typeof window !== 'undefined') {
  window.__addressListDebug = {
    setList(items = [], options = {}) {
      refreshAuthFlag()
      addresses.value = Array.isArray(items) ? items : []
      loading.value = false
      error.value = ''
      if (options.selectMode != null) selectMode.value = Boolean(options.selectMode)
      if (options.selectedId != null) selectedId.value = String(options.selectedId)
    },
    setEmpty() {
      this.setList([])
    },
    markAuthed() {
      const token = 'a'.repeat(64)
      try { sessionStorage.setItem('consumer_app_session_token', token) } catch {}
      try {
        if (typeof uni?.setStorageSync === 'function') uni.setStorageSync('consumer_app_session_token', token)
      } catch {}
      refreshAuthFlag()
    },
  }
}
</script>

<style scoped src="./address-list-page.css"></style>
