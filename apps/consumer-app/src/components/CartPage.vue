<template>
  <AppPageLayout class="cart-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        :title="`购物车(${itemCount})`"
        manual-back
        @back="back"
      >
        <template #right>
          <HomeButton class="cart-nav-manage" @click="toggleManage">
            {{ managing ? '完成' : '管理' }}
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <view class="cart-scroll-inner">
        <AppListState
          v-if="loading"
          kind="loading"
          title="正在读取购物车…"
        />
        <AppListState
          v-else-if="error"
          kind="error"
          :title="error"
          action-label="重试"
          @action="loadCart"
        />
        <AppListState
          v-else-if="!groups.length"
          kind="empty"
          title="购物车还是空的"
          action-label="去逛逛"
          @action="goMall"
        />
        <template v-else>
          <view v-for="group in groups" :key="group.store_id" class="cart-store">
            <view class="cart-store-head">
              <HomeButton
                class="cart-check"
                :aria-label="(group.store_selected ? '取消选择' : '选择') + group.store_name"
                @click="toggleStore(group)"
              >
                <view class="cart-check-icon">
                  <HomeIcon :name="group.store_selected ? 'check-on' : 'check-off'" inherit-size />
                </view>
              </HomeButton>
              <text class="cart-store-name">{{ group.store_name }}</text>
            </view>

            <view v-for="item in group.items" :key="item.id" class="cart-row">
              <HomeButton
                class="cart-check"
                :aria-label="(item.selected ? '取消选择' : '选择') + item.name"
                @click="toggleItem(item)"
              >
                <view class="cart-check-icon">
                  <HomeIcon :name="item.selected ? 'check-on' : 'check-off'" inherit-size />
                </view>
              </HomeButton>
              <HomeButton class="cart-cover" :aria-label="item.name" @click="openDetail(item)">
                <image
                  v-if="item.cover_url"
                  :src="resolveCover(item.cover_url)"
                  mode="aspectFill"
                />
                <view v-else class="cart-cover-fallback"><HomeIcon name="bag" /></view>
              </HomeButton>
              <view class="cart-info">
                <text class="cart-title">{{ item.name }}</text>
                <text v-if="item.spec_label" class="cart-spec">{{ item.spec_label }}</text>
                <view class="cart-actions">
                  <text class="cart-price">{{ item.display_price || '¥ —' }}</text>
                  <view v-if="!managing" class="cart-stepper">
                    <HomeButton
                      class="cart-step-btn"
                      :class="{ 'is-disabled': item.quantity <= 1 }"
                      aria-label="减少数量"
                      @click="changeQty(item, -1)"
                    >
                      −
                    </HomeButton>
                    <text class="cart-step-qty">{{ item.quantity }}</text>
                    <HomeButton
                      class="cart-step-btn"
                      :class="{ 'is-disabled': item.quantity >= item.stock }"
                      aria-label="增加数量"
                      @click="changeQty(item, 1)"
                    >
                      +
                    </HomeButton>
                  </view>
                  <HomeButton
                    v-else
                    class="cart-delete"
                    aria-label="删除商品"
                    @click="removeItem(item)"
                  >
                    删除
                  </HomeButton>
                </view>
              </view>
            </view>
          </view>
          <text v-if="preview" class="cart-preview-note">UI 预览样例；合计由服务端按单价×数量核验，非正式结算</text>
        </template>
    </view>

    <template #footer>
    <view v-if="groups.length" class="cart-bar">
      <view class="cart-bar-left">
        <HomeButton
          class="cart-check"
          :aria-label="allSelected ? '取消全选' : '全选'"
          @click="toggleSelectAll"
        >
          <view class="cart-check-icon">
            <HomeIcon :name="allSelected ? 'check-on' : 'check-off'" inherit-size />
          </view>
        </HomeButton>
        <text class="cart-bar-all">全选</text>
      </view>

      <template v-if="!managing">
        <view class="cart-bar-mid">
          <text class="cart-bar-label">合计:</text>
          <text class="cart-bar-total">{{ displayTotal }}</text>
        </view>
        <HomeButton
          class="cart-checkout"
          :class="{ 'is-disabled': selectedCount < 1 || busy }"
          @click="checkout"
        >
          去结算({{ selectedCount }})
        </HomeButton>
      </template>
      <HomeButton
        v-else
        class="cart-manage-delete"
        :class="{ 'is-disabled': selectedCount < 1 || busy }"
        @click="removeSelected"
      >
        删除所选
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { adaptCartSnapshot } from '../utils/cart-snapshot-map.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

const loading = ref(false)
const busy = ref(false)
const error = ref('')
const managing = ref(false)
const groups = ref([])
const summary = ref(null)
const preview = ref(false)

const itemCount = computed(() => Number(summary.value?.item_count) || groups.value.reduce((n, g) => n + g.items.length, 0))
const selectedCount = computed(() => Number(summary.value?.selected_count) || 0)
const allSelected = computed(() => Boolean(summary.value?.all_selected))
const displayTotal = computed(() => {
  if (typeof summary.value?.display_total === 'string' && summary.value.display_total.trim()) {
    return summary.value.display_total.trim()
  }
  return '¥ —'
})

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function applySnapshot(data) {
  const list = Array.isArray(data?.groups) ? data.groups : []
  groups.value = list.map((group) => ({
    store_id: String(group.store_id || ''),
    store_name: String(group.store_name || '店铺'),
    store_selected: Boolean(group.store_selected),
    items: Array.isArray(group.items)
      ? group.items.map((item) => ({
          id: String(item.id || ''),
          product_id: item.product_id == null ? '' : String(item.product_id),
          name: String(item.name || '商品名称待确认'),
          spec_label: typeof item.spec_label === 'string' ? item.spec_label : '',
          cover_url: typeof item.cover_url === 'string' ? item.cover_url : '',
          display_price: typeof item.display_price === 'string' ? item.display_price : '',
          unit_price: Number(item.unit_price),
          quantity: Math.max(0, Number(item.quantity) || 0),
          stock: Math.max(0, Number(item.stock) || 0),
          selected: Boolean(item.selected),
          preview: Boolean(item.preview),
        })).filter((item) => item.id && item.name)
      : [],
  })).filter((group) => group.store_id && group.items.length)
  summary.value = data?.summary && typeof data.summary === 'object' ? data.summary : null
  preview.value = Boolean(data?.preview || data?.source === 'ui_fixture')
}

async function loadCart({ silent = false } = {}) {
  if (!silent) loading.value = true
  error.value = ''
  try {
    if (hasRealConsumerApi() && !getConsumerToken()) {
      groups.value = []
      summary.value = null
      error.value = '请先登录后再查看购物车。'
      return
    }
    const payload = hasRealConsumerApi()
      ? await consumerApi.cart.get({ page: 1, page_size: 100 })
      : await consumerApi.cart.get({ reset: 1 })
    const snapshot = adaptCartSnapshot(payload)
    if (!snapshot || !Array.isArray(snapshot.groups)) throw new Error('购物车响应格式待确认。')
    applySnapshot(snapshot)
  } catch (err) {
    groups.value = []
    summary.value = null
    error.value = err?.status === 404
      ? '购物车接口尚未开放。'
      : (err?.message || '购物车服务暂不可用。')
  } finally {
    if (!silent) loading.value = false
  }
}

async function mutate(task) {
  if (busy.value) return
  busy.value = true
  try {
    const data = await task()
    if (hasRealConsumerApi()) {
      await loadCart({ silent: true })
      return
    }
    applySnapshot(data)
  } catch (err) {
    toast(err?.message || '操作失败')
  } finally {
    busy.value = false
  }
}

function toggleManage() {
  managing.value = !managing.value
}

function toggleStore(group) {
  return mutate(() => consumerApi.cart.selectStore(group.store_id, !group.store_selected))
}

function toggleItem(item) {
  return mutate(() => consumerApi.cart.updateItem(item.id, { selected: !item.selected }))
}

function toggleSelectAll() {
  return mutate(() => consumerApi.cart.selectAll(!allSelected.value))
}

function changeQty(item, delta) {
  const next = item.quantity + delta
  if (next < 1) return
  if (delta > 0 && next > item.stock) {
    toast('已达库存上限')
    return
  }
  return mutate(() => consumerApi.cart.updateItem(item.id, { quantity: next }))
}

function removeItem(item) {
  return mutate(() => consumerApi.cart.removeItem(item.id))
}

function removeSelected() {
  if (selectedCount.value < 1) {
    toast('请先选择商品')
    return
  }
  return mutate(() => consumerApi.cart.removeSelected())
}

async function checkout() {
  if (selectedCount.value < 1 || busy.value) return
  if (hasRealConsumerApi()) {
    if (!getConsumerToken()) {
      uni.navigateTo({ url: '/pages/account/index' })
      return
    }
    uni.navigateTo({
      url: '/pages/confirm/index',
      fail: () => toast('结算页尚未接通'),
    })
    return
  }
  busy.value = true
  try {
    const itemIds = groups.value.flatMap((group) => group.items.filter((item) => item.selected).map((item) => item.id))
    const previewResult = await consumerApi.cart.checkoutPreview(itemIds)
    const total = previewResult?.summary?.display_total
    if (!total) throw new Error('结算金额核验失败')
    const ids = Array.isArray(previewResult?.item_ids) && previewResult.item_ids.length
      ? previewResult.item_ids.map(String)
      : itemIds.map(String)
    // item id 仅字母数字与连字符；勿对整串二次 encode，避免 uni 路由把 %2C 再编码成 %252C
    uni.navigateTo({
      url: `/pages/confirm/index?item_ids=${ids.map(encodeURIComponent).join(',')}`,
      fail: () => toast('结算页尚未接通'),
    })
  } catch (err) {
    toast(err?.message || '结算预览失败')
  } finally {
    busy.value = false
  }
}

function openDetail(item) {
  const id = item?.product_id || item?.id
  if (!id) return
  uni.navigateTo({ url: `/pages/detail/index?id=${encodeURIComponent(id)}` })
}

function goMall() {
  openTabPage('/pages/mall/index')
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onShow(() => {
  loadCart()
})
</script>

<style scoped src="./cart-page.css"></style>
