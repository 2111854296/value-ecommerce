<template>
  <AppPageLayout
    class="ad-page"
    :show-tab-bar="false"
    :footer-visible="loggedIn"
    @reach-bottom="loadMore"
  >
    <template #nav>
      <AppNavBar
        :title="navTitle"
        manual-back
        :back-icon="assetUrl('static/addresses/back.svg')"
        @back="back"
      >
        <template #right>
          <HomeButton class="ad-nav-btn" aria-label="首页" @click="home">
            <image class="ad-nav-icon" :src="assetUrl('static/addresses/home.svg')" mode="aspectFit" />
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <view class="ad-body">
        <text v-if="selectMode && loggedIn" class="ad-hint">请选择本次订单的收货地址</text>

        <AppListState
          v-if="!loggedIn"
          kind="unauthorized"
          title="登录后管理收货地址"
          action-label="注册 / 登录"
          @action="goAccount"
        />

        <AppListState
          v-else-if="bootLoading && !addresses.length"
          kind="loading"
          title="正在读取收货地址…"
        />

        <AppListState
          v-else-if="error && !addresses.length"
          kind="error"
          :title="error.title"
          :description="error.description"
          :action-label="error.retryable !== false ? '重试' : ''"
          @action="reload"
        />

        <AppListState
          v-else-if="!addresses.length"
          kind="empty"
          title="暂无收货地址"
          description="请先新增收货地址"
          :icon-src="assetUrl('static/addresses/pin.svg')"
        />

        <template v-else>
          <text v-if="totalCount > 0" class="ad-summary">共 {{ totalCount }} 条地址</text>

          <view
            v-for="item in addresses"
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

          <AppListState v-if="loadingMore" kind="more" title="正在加载更多…" />
          <HomeButton
            v-else-if="hasMore"
            class="ad-load-more"
            @click="loadMore"
          >
            加载更多
          </HomeButton>
          <AppListState
            v-else-if="addresses.length"
            kind="end"
            title="没有更多地址了"
          />
        </template>

    </view>

    <template #footer>
    <view v-if="loggedIn" class="ad-footer">
      <HomeButton class="ad-add" aria-label="新增收货地址" @click="startCreate">
        <image class="ad-add-icon" :src="assetUrl('static/addresses/plus.svg')" mode="aspectFit" />
        <text>新增收货地址</text>
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'
import { classifyApiError } from '../utils/global-state.js'

/**
 * B9-01 收货地址列表：管理模式 / 订单选择模式 / 空态。
 * C03：GET /addresses 真实服务端分页；新增/编辑跳转 B9-02；选择订单地址不改变默认地址。
 */
const PAGE_SIZE = 20
const selectMode = ref(false)
const bootLoading = ref(false)
const loadingMore = ref(false)
const busyId = ref('')
const error = ref(null)
const addresses = ref([])
const selectedId = ref('')
const page = ref(1)
const totalCount = ref(0)
const truncated = ref(false)
let requestSeq = 0

const authTick = ref(0)
const loggedIn = computed(() => {
  authTick.value
  return Boolean(getConsumerToken())
})
const navTitle = computed(() => (selectMode.value ? '选择收货地址' : '收货地址'))
const hasMore = computed(() => {
  if (truncated.value) return true
  return page.value * PAGE_SIZE < totalCount.value
})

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

function normalizeItem(row) {
  if (!row || typeof row !== 'object') return null
  const id = row.id == null ? '' : String(row.id)
  if (!id) return null
  return {
    ...row,
    id,
    recipient_name: row.recipient_name == null ? '' : String(row.recipient_name),
    recipient_phone: row.recipient_phone == null ? '' : String(row.recipient_phone),
    province_name: row.province_name == null ? '' : String(row.province_name),
    city_name: row.city_name == null ? '' : String(row.city_name),
    district_name: row.district_name == null ? '' : String(row.district_name),
    street_address: row.street_address == null ? '' : String(row.street_address),
    address_label: row.address_label == null || row.address_label === '' ? '' : String(row.address_label),
    is_default: Boolean(row.is_default),
  }
}

function mapApiError(err) {
  if (err?.status === 422 || err?.code === 'INVALID_REQUEST' || err?.code === 'HTTP_422') {
    return {
      title: '请求参数不正确',
      description: err?.message || '请调整后重试',
      retryable: true,
    }
  }
  if (err?.status === 404 || err?.code === 'HTTP_404' || err?.code === 'NOT_FOUND') {
    return {
      title: '地址接口尚未开放',
      description: err?.message || '生产环境可能尚未发布该接口；隔离联调需配置 CONSUMER_API_ORIGIN',
      retryable: true,
    }
  }
  const mapped = classifyApiError(err)
  if (mapped) {
    return {
      title: mapped.title,
      description: mapped.description,
      retryable: mapped.primaryAction === 'retry' || mapped.kind === 'session',
    }
  }
  return {
    title: '暂时无法读取收货地址',
    description: err?.message || '请检查网络后重试',
    retryable: true,
  }
}

function syncDebug() {
  if (typeof window === 'undefined') return
  window.__addressListRuntime = {
    count: addresses.value.length,
    total: totalCount.value,
    page: page.value,
    truncated: truncated.value,
    hasMore: hasMore.value,
    selectMode: selectMode.value,
  }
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

async function fetchPage(nextPage, { append = false } = {}) {
  refreshAuthFlag()
  if (!getConsumerToken()) {
    addresses.value = []
    totalCount.value = 0
    truncated.value = false
    page.value = 1
    error.value = null
    bootLoading.value = false
    loadingMore.value = false
    try { uni.stopPullDownRefresh() } catch { /* */ }
    return
  }

  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else bootLoading.value = true
  if (!append) error.value = null

  try {
    const result = await consumerApi.addresses.list({
      page: nextPage,
      page_size: PAGE_SIZE,
    })
    if (seq !== requestSeq) return
    if (!result || !Array.isArray(result.items)) throw new Error('地址列表响应格式无法识别。')

    const list = result.items.map(normalizeItem).filter(Boolean)
    addresses.value = append ? addresses.value.concat(list) : list
    page.value = Number(result.page) || nextPage
    totalCount.value = Number.isFinite(Number(result.total)) ? Number(result.total) : addresses.value.length
    truncated.value = Boolean(result.truncated)
    readSelectedId()
    syncDebug()
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      addresses.value = []
      totalCount.value = 0
      truncated.value = false
      error.value = mapApiError(err)
    } else {
      toast(mapApiError(err).description)
    }
  } finally {
    if (seq === requestSeq) {
      bootLoading.value = false
      loadingMore.value = false
      try { uni.stopPullDownRefresh() } catch { /* */ }
    }
  }
}

function reload() {
  page.value = 1
  return fetchPage(1, { append: false })
}

function loadMore() {
  if (!hasMore.value || loadingMore.value || bootLoading.value || !loggedIn.value) return
  fetchPage(page.value + 1, { append: true })
}

async function makeDefault(item) {
  if (item.is_default) return
  busyId.value = String(item.id)
  try {
    await consumerApi.addresses.makeDefault(item.id)
    toast('已设为默认地址')
    await reload()
  } catch (err) {
    toast(mapApiError(err).description || '设置默认地址失败')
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
    await reload()
  } catch (err) {
    toast(mapApiError(err).description || '删除地址失败')
  } finally {
    busyId.value = ''
  }
}

onShow(() => {
  reload()
})

onPullDownRefresh(() => {
  reload()
})

// 仅本地 H5 视觉验收：允许测试脚本注入列表态，不进入生产构建逻辑。
if (import.meta.env.DEV && typeof window !== 'undefined') {
  window.__addressListDebug = {
    setList(items = [], options = {}) {
      refreshAuthFlag()
      addresses.value = Array.isArray(items) ? items : []
      totalCount.value = addresses.value.length
      truncated.value = false
      page.value = 1
      bootLoading.value = false
      error.value = null
      if (options.selectMode != null) selectMode.value = Boolean(options.selectMode)
      if (options.selectedId != null) selectedId.value = String(options.selectedId)
      syncDebug()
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
