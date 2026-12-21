<template>
  <AppPageLayout class="ll-page" :show-tab-bar="false" @reach-bottom="loadMore">
    <template #nav>
    <view class="ll-header">
      <AppNavBar
        title="本地生活"
        manual-back
        :back-icon="assetUrl('static/local-life/back.svg')"
        @back="back"
      />

      <view class="ll-location">
        <image class="ll-location-icon" :src="assetUrl('static/local-life/location.svg')" mode="aspectFit" />
        <view class="ll-location-copy">
          <text class="ll-location-title">{{ location.title || '定位服务未开启' }}</text>
          <text class="ll-location-note">{{ location.note || '开启定位后，可为您展示附近的服务与商家' }}</text>
        </view>
        <HomeButton class="ll-location-btn" @click="requestLocation">
          {{ location.action_label || '开启定位' }}
        </HomeButton>
      </view>

      <view class="ll-search">
        <image class="ll-search-icon" :src="assetUrl('static/local-life/search.svg')" mode="aspectFit" />
        <input
          v-model="keyword"
          class="ll-search-input"
          type="text"
          confirm-type="search"
          placeholder="搜索服务/商家"
          aria-label="搜索服务/商家"
          @confirm="runSearch"
        >
        <HomeButton class="ll-search-btn" @click="runSearch">搜索</HomeButton>
      </view>
    </view>
    </template>

    <view class="ll-body">
        <view class="ll-categories">
          <HomeButton
            v-for="cat in categories"
            :key="cat.id"
            class="ll-category"
            :class="{ active: activeCategory === cat.id }"
            @click="switchCategory(cat.id)"
          >
            <image
              class="ll-category-icon"
              :src="categoryIcon(cat)"
              mode="aspectFit"
            />
            <text>{{ cat.label }}</text>
          </HomeButton>
        </view>

        <view v-if="loading && !services.length" class="ll-state">正在读取本地服务…</view>
        <view v-else-if="error" class="ll-state">
          <text>{{ error }}</text>
          <HomeButton class="ll-retry" @click="reload">重试</HomeButton>
        </view>
        <view v-else-if="!services.length" class="ll-state">当前分类暂无服务</view>
        <view v-else class="ll-list">
          <view
            v-for="item in services"
            :key="item.public_id"
            class="ll-card"
          >
            <view class="ll-photo-wrap">
              <image
                v-if="item.cover_url"
                class="ll-photo"
                :src="resolveMedia(item.cover_url)"
                mode="aspectFill"
              />
              <view v-else class="ll-photo ll-photo-fallback">
                <image
                  class="ll-photo-icon"
                  :src="categoryIcon({ icon: item.category_id === 'food' ? 'cutlery' : (item.category_id || 'life') })"
                  mode="aspectFit"
                />
              </view>
            </view>

            <view class="ll-card-main">
              <view class="ll-card-top">
                <view class="ll-card-copy">
                  <text class="ll-card-title">{{ item.title }}</text>
                  <text class="ll-card-desc">{{ item.description || '' }}</text>
                  <text class="ll-card-note">{{ item.note || '服务范围与价格以页面展示为准' }}</text>
                </view>
                <HomeButton class="ll-service-btn" @click="openService(item)">
                  {{ item.action?.label || '查看服务' }}
                  <image
                    class="ll-chevron"
                    :src="assetUrl('static/local-life/chevron.svg')"
                    mode="aspectFit"
                  />
                </HomeButton>
              </view>
            </view>
          </view>
        </view>

        <view v-if="loadingMore" class="ll-foot">加载中…</view>
        <view v-else-if="!truncated && services.length" class="ll-foot">没有更多了</view>

        <view v-if="mediaNote" class="ll-media-note">{{ mediaNote }}</view>
        <view v-if="previewNote" class="ll-preview-note">{{ previewNote }}</view>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'

const DEFAULT_CATEGORIES = [
  { id: 'food', label: '美食', icon: 'cutlery' },
  { id: 'store', label: '到店服务', icon: 'store' },
  { id: 'entertainment', label: '休闲娱乐', icon: 'entertainment' },
  { id: 'life', label: '生活服务', icon: 'life' },
]

const keyword = ref('')
const activeCategory = ref('')
const categories = ref(DEFAULT_CATEGORIES.map((item) => ({ ...item })))
const services = ref([])
const location = ref({
  authorized: false,
  title: '定位服务未开启',
  note: '开启定位后，可为您展示附近的服务与商家',
  action_label: '开启定位',
  capability: false,
  blocked_reason: '定位服务尚未接入，未请求系统权限。',
})
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')
const page = ref(1)
const truncated = ref(false)
const previewNote = ref('')
const mediaPending = ref(null)
const pageSize = 20
let requestSeq = 0

const mediaNote = computed(() => {
  if (!mediaPending.value) return ''
  return mediaPending.value.reason || ''
})

onLoad((query) => {
  if (typeof query?.q === 'string') keyword.value = query.q.slice(0, 80)
  if (typeof query?.category === 'string') activeCategory.value = String(query.category)
})

onShow(() => {
  reload()
})

function categoryIcon(cat) {
  const allowed = new Set([
    'cutlery', 'store', 'entertainment', 'life', 'location', 'search', 'back', 'chevron',
  ])
  let key = String(cat?.icon || cat?.id || 'life')
  if (key === 'food') key = 'cutlery'
  const safe = allowed.has(key) ? key : 'life'
  return assetUrl(`static/local-life/${safe}.svg`)
}

function resolveMedia(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

async function fetchPage(nextPage, { append = false } = {}) {
  const seq = ++requestSeq
  if (append) loadingMore.value = true
  else loading.value = true
  if (!append) error.value = ''

  try {
    const data = await consumerApi.localLife.services({
      category: activeCategory.value,
      q: keyword.value.trim(),
      page: nextPage,
      page_size: pageSize,
    })
    if (seq !== requestSeq) return
    if (!data || !Array.isArray(data.items)) {
      throw new Error('本地服务响应格式无法识别。')
    }
    if (Array.isArray(data.categories) && data.categories.length) {
      categories.value = data.categories.map((cat) => ({
        id: cat.id || cat.category_code,
        label: cat.label || cat.id || cat.category_code,
        icon: cat.icon || cat.icon_code || 'life',
      }))
    }
    if (data.location && typeof data.location === 'object') {
      location.value = {
        ...location.value,
        ...data.location,
        capability: false,
        blocked_reason: data.location.note
          || '定位规则未确认；不计算距离、不伪造公里数。',
      }
    } else if (data.distance_policy_confirmed === false) {
      location.value = {
        ...location.value,
        authorized: false,
        capability: false,
        blocked_reason: '定位规则未确认；不计算距离、不伪造公里数。',
      }
    }
    const mapped = (data.items || []).map((row) => ({
      ...row,
      title: row.title || row.title_display,
      distance_m: row.distance_m ?? null,
      distance_label: row.distance_m == null ? '距离未计算' : undefined,
    }))
    services.value = append ? services.value.concat(mapped) : mapped
    page.value = Number(data.page) || nextPage
    truncated.value = Boolean(data.truncated) || (Number(data.total) || 0) > services.value.length
    previewNote.value = data.preview
      ? (data.note || '')
      : (data.distance_policy_confirmed === false ? '定位规则未确认；距离保持为空。' : '')
    mediaPending.value = data.media_pending || null
  } catch (err) {
    if (seq !== requestSeq) return
    if (!append) {
      services.value = []
      error.value = err?.status === 404
        ? '本地生活接口尚未开放。'
        : (err?.message || '暂时无法读取本地服务。')
    } else {
      toast(err?.message || '加载更多失败')
    }
  } finally {
    if (seq === requestSeq) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function reload() {
  page.value = 1
  truncated.value = false
  return fetchPage(1, { append: false })
}

function switchCategory(id) {
  // 再次点击同一分类则回到全部
  if (activeCategory.value === id) {
    activeCategory.value = ''
  } else {
    activeCategory.value = id
  }
  reload()
}

function runSearch() {
  reload()
}

function loadMore() {
  if (loading.value || loadingMore.value || !truncated.value) return
  fetchPage(page.value + 1, { append: true })
}

function requestLocation() {
  // 仅主动点击；无真实定位能力时不请求系统权限、不伪造坐标
  if (location.value?.capability === true && typeof uni.getLocation === 'function') {
    uni.getLocation({
      type: 'gcj02',
      success: () => {
        toast('定位结果待服务端校验后展示')
        reload()
      },
      fail: () => toast(location.value.blocked_reason || '定位失败，仍可浏览非定位内容'),
    })
    return
  }
  toast(location.value.blocked_reason || '定位服务尚未接入，未请求系统权限')
}

function openService(item) {
  const id = item?.public_id
  if (!id) {
    toast('服务标识缺失')
    return
  }
  const action = item?.action
  // 公开投影为服务 public_id；交易/预约仍禁用，不伪造距离
  const path = action?.path || `/pages/local-service/index?id=${encodeURIComponent(id)}`
  if (action && action.available === false && action.path) {
    toast(action.blocked_reason || '本地服务尚未接入')
    return
  }
  uni.navigateTo({
    url: path,
    fail: () => toast('服务详情尚未接通'),
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./local-life-page.css"></style>
