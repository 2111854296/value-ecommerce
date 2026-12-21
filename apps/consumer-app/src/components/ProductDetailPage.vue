<template>
  <AppPageLayout class="detail-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar title="商品详情" manual-back @back="back">
        <template #right>
          <HomeButton class="detail-nav-btn" aria-label="分享" @click="share">
            <view class="detail-nav-icon"><HomeIcon name="share-white" inherit-size /></view>
          </HomeButton>
        </template>
      </AppNavBar>
    </template>

    <view class="detail-scroll">
      <view v-if="loading" class="detail-state">正在读取商品详情…</view>
      <view v-else-if="error || !product" class="detail-state">
        <text>{{ error || '商品详情暂不可用。' }}</text>
        <HomeButton class="detail-retry" @click="loadProduct">重试</HomeButton>
      </view>

      <template v-else>
        <view class="detail-hero-wrap">
          <view class="detail-hero">
            <swiper
              v-if="gallery.length"
              class="detail-swiper"
              circular
              :current="slide"
              @change="onSlide"
            >
              <swiper-item v-for="(img, index) in gallery" :key="index">
                <image class="detail-hero-img" :src="resolveCover(img)" mode="aspectFill" />
              </swiper-item>
            </swiper>
            <view v-else class="detail-hero-fallback"><HomeIcon name="bag" /></view>
            <text v-if="gallery.length" class="detail-counter">{{ slide + 1 }}/{{ gallery.length }}</text>
          </view>
        </view>

        <view class="detail-info">
          <view class="detail-price-row">
            <view class="detail-price-main">
              <text class="detail-price">
                <text class="detail-price-symbol">{{ priceParts.symbol }}</text>
                <text class="detail-price-amount">{{ priceParts.amount }}</text>
              </text>
              <text v-if="originalPrice" class="detail-price-origin">{{ originalPrice }}</text>
            </view>
            <text v-if="salesText" class="detail-sales">{{ salesText }}</text>
          </view>

          <view class="detail-title-row">
            <text v-if="badge" class="detail-badge">{{ badge }}</text>
            <text class="detail-title">{{ product.name }}</text>
          </view>
          <text v-if="subtitle" class="detail-subtitle">{{ subtitle }}</text>
        </view>

        <view v-if="services.length" class="detail-services">
          <view v-for="item in services" :key="item.label" class="detail-service">
            <image
              class="detail-service-icon"
              :src="assetUrl('static/icons/service-check.svg')"
              mode="aspectFit"
            />
            <text class="detail-service-label">{{ item.label }}</text>
          </view>
        </view>

        <view class="detail-options">
          <HomeButton class="detail-option" @click="openSku">
            <view class="detail-option-main">
              <text class="detail-option-key">选择</text>
              <text class="detail-option-value">{{ skuLabel }}</text>
            </view>
            <image
              class="detail-option-chevron"
              :src="assetUrl('static/icons/next.svg')"
              mode="aspectFit"
            />
          </HomeButton>
          <HomeButton class="detail-option" @click="openDelivery">
            <view class="detail-option-main">
              <text class="detail-option-key">配送</text>
              <text class="detail-option-value">{{ deliveryRegion }}</text>
              <text v-if="deliveryEta" class="detail-option-extra">{{ deliveryEta }}</text>
            </view>
            <image
              class="detail-option-chevron"
              :src="assetUrl('static/icons/next.svg')"
              mode="aspectFit"
            />
          </HomeButton>
          <HomeButton class="detail-option" @click="openReviews">
            <view class="detail-option-main">
              <text class="detail-option-key">评价</text>
              <text class="detail-option-value">{{ reviewEntryLabel }}</text>
            </view>
            <image
              class="detail-option-chevron"
              :src="assetUrl('static/icons/next.svg')"
              mode="aspectFit"
            />
          </HomeButton>
        </view>

        <view class="detail-intro">
          <text class="detail-intro-title">商品介绍</text>
          <text class="detail-intro-text">
            {{ product.summary || product.category_name || '商品说明待接口提供' }}
            <text v-if="product.preview">（UI 预览样例，非正式可售目录）</text>
          </text>
        </view>
      </template>
    </view>

    <template #footer>
    <view v-if="product" class="detail-footer">
      <HomeButton class="detail-foot-icon" aria-label="客服" @click="openSupport">
        <view class="detail-foot-glyph"><HomeIcon name="headset-ink" inherit-size /></view>
        <text class="detail-foot-label">客服</text>
      </HomeButton>
      <HomeButton
        class="detail-foot-icon"
        :aria-label="favorited ? '已收藏' : '收藏'"
        :disabled="favoriteBusy"
        @click="toggleFavorite"
      >
        <view class="detail-foot-glyph"><HomeIcon name="heart" inherit-size /></view>
        <text class="detail-foot-label">{{ favorited ? '已收藏' : '收藏' }}</text>
      </HomeButton>
      <HomeButton class="detail-foot-icon" aria-label="购物车" @click="goCart">
        <CartBadge :count="cartCount" icon="cart-ink" />
        <text class="detail-foot-label">购物车</text>
      </HomeButton>
      <HomeButton class="detail-action detail-add" @click="addCart">加入购物车</HomeButton>
      <HomeButton class="detail-action detail-buy" @click="buyNow">立即购买</HomeButton>
    </view>
    </template>
  </AppPageLayout>

  <SkuSelectorSheet
      :open="skuOpen"
      :product="product"
      :intent="skuIntent"
      @close="closeSku"
      @confirm="onSkuConfirm"
      @update:selection="onSkuSelection"
    />
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import CartBadge from './CartBadge.vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import SkuSelectorSheet from './SkuSelectorSheet.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { buildProductFixtureDetail } from '../api/product-fixtures.js'
import { assetUrl } from '../utils/assets.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { catalogDisplayPrice } from '../utils/cart-snapshot-map.js'

const productId = ref('')
const product = ref(null)
const loading = ref(false)
const error = ref('')
const slide = ref(0)
const skuOpen = ref(false)
const skuIntent = ref('select')
const selectedSku = ref('')
const selectedVariantId = ref('')
const cartCount = ref(0)
const favorited = ref(false)
const favoriteBusy = ref(false)

const gallery = computed(() => {
  const images = product.value?.gallery_images
  if (Array.isArray(images) && images.length) return images.filter(Boolean)
  if (product.value?.cover_url) return [product.value.cover_url]
  return []
})

const displayPrice = computed(() => catalogDisplayPrice(product.value))

const priceParts = computed(() => {
  const raw = displayPrice.value || '¥ —'
  const matched = String(raw).match(/^([¥￥$€£]?)\s*(.*)$/)
  if (!matched) return { symbol: '¥', amount: raw }
  return {
    symbol: matched[1] || '¥',
    amount: (matched[2] || '').trim() || '—',
  }
})

const originalPrice = computed(() => {
  const value = product.value?.original_price || product.value?.list_price || ''
  return typeof value === 'string' && value.trim() ? value.trim() : ''
})

const salesText = computed(() => {
  const value = product.value?.sales_text || product.value?.sold_text || ''
  return typeof value === 'string' ? value.trim() : ''
})

const badge = computed(() => {
  const value = product.value?.badge || product.value?.tag || ''
  return typeof value === 'string' ? value.trim() : ''
})

const subtitle = computed(() => {
  const value = product.value?.subtitle || product.value?.selling_points || product.value?.summary || ''
  return typeof value === 'string' ? value.trim() : ''
})

const services = computed(() => {
  const list = product.value?.services
  if (!Array.isArray(list)) return []
  return list
    .map((item) => {
      if (typeof item === 'string') return { label: item }
      if (item && typeof item.label === 'string') return { label: item.label }
      return null
    })
    .filter(Boolean)
})

const skuLabel = computed(() => {
  if (selectedSku.value) return `规格：${selectedSku.value}`
  const value = product.value?.sku_label || product.value?.spec_label || ''
  return typeof value === 'string' && value.trim() ? value.trim() : '请选择规格'
})

const hasSkuContract = computed(() => {
  const selector = product.value?.sku_selector
  if (!selector || typeof selector !== 'object') return false
  if (selector.contract_ready === false) return false
  return Array.isArray(selector.groups)
    && selector.groups.length > 0
    && Array.isArray(selector.variants)
    && selector.variants.length > 0
})

const deliveryRegion = computed(() => {
  const value = product.value?.delivery_region || product.value?.ship_from || ''
  return typeof value === 'string' && value.trim() ? value.trim() : '配送信息待接口提供'
})

const deliveryEta = computed(() => {
  const value = product.value?.delivery_eta || ''
  return typeof value === 'string' ? value.trim() : ''
})

const reviewEntryLabel = computed(() => {
  const summary = product.value?.review_summary
  if (!summary || typeof summary !== 'object') return '查看评价'
  if (typeof summary.summary === 'string' && summary.summary.trim()) return summary.summary.trim()
  if (summary.has_reviews && summary.score) return `${summary.score}分`
  return '暂无评价'
})

function resolveCover(url) {
  if (!url) return ''
  if (/^https?:\/\//i.test(url) || url.startsWith('data:')) return url
  return assetUrl(String(url).replace(/^\/+/, ''))
}

function normalizeProduct(item) {
  if (!item || typeof item.name !== 'string') return null
  const id = item.id == null ? '' : String(item.id).trim()
  if (!id) return null
  const skus = Array.isArray(item.skus) ? item.skus : []
  return { ...item, id, skus, display_price: catalogDisplayPrice(item) }
}

function realCartSku() {
  const skus = Array.isArray(product.value?.skus) ? product.value.skus : []
  if (selectedVariantId.value) {
    return skus.find((sku) => String(sku.id) === String(selectedVariantId.value)) || null
  }
  return skus.length === 1 ? skus[0] : null
}

async function putRealCartItem() {
  const sku = realCartSku()
  if (!sku?.id || !sku.store_id) {
    toast(Array.isArray(product.value?.skus) && product.value.skus.length > 1
      ? '请先选择可售规格'
      : '当前商品缺少可售规格或门店')
    return false
  }
  await consumerApi.cart.putItem({
    sku_id: String(sku.id),
    store_id: String(sku.store_id),
    quantity: 1,
    selected: true,
  })
  return true
}

function applyProduct(record) {
  const normalized = normalizeProduct(record)
  if (!normalized) return false
  product.value = normalized
  selectedSku.value = ''
  selectedVariantId.value = ''
  slide.value = 0
  error.value = ''
  return true
}

async function syncFavoriteState() {
  if (!hasRealConsumerApi() || !product.value?.id || !getConsumerToken()) {
    favorited.value = false
    return
  }
  try {
    const data = await consumerApi.favorites.list({ page: 1, page_size: 100 })
    const list = Array.isArray(data?.items) ? data.items : []
    favorited.value = list.some((row) => String(row.product_id) === String(product.value.id))
  } catch {
    favorited.value = false
  }
}

function catalogErrorMessage(err) {
  if (err?.status === 401) return err?.message || '登录状态已失效，请重新登录。'
  if (err?.status === 403) return err?.message || '当前账号没有访问权限。'
  if (err?.status === 404) return '商品不存在或目录接口尚未开放。'
  if (err?.status === 422) return err?.message || '请求参数不正确。'
  if (err?.status === 503) return err?.message || '商品目录服务暂不可用。'
  return err?.message || '商品详情服务暂不可用。'
}

async function loadProduct() {
  if (!productId.value) {
    error.value = '缺少商品编号。'
    product.value = null
    return
  }
  loading.value = true
  error.value = ''
  favorited.value = false
  if (!hasRealConsumerApi()) {
    const demo = buildProductFixtureDetail(productId.value) || buildProductFixtureDetail('fixture-apple')
    if (demo && applyProduct(demo)) {
      loading.value = false
      return
    }
  }
  try {
    const result = await consumerApi.products.detail(productId.value)
    const record = result?.record && typeof result.record === 'object' ? result.record : result
    if (!applyProduct(record)) throw new Error('商品详情响应格式待确认。')
    await syncFavoriteState()
    const merchantId = record?.merchant_id ?? record?.merchantId
    if (merchantId != null && getConsumerToken()) {
      consumerApi.browsingHistory.record({
        merchant_id: String(merchantId),
        product_id: String(productId.value),
      }).catch(() => { /* browse record is best-effort when gate off */ })
    }
  } catch (err) {
    product.value = null
    error.value = catalogErrorMessage(err)
  } finally {
    loading.value = false
  }
}

function onSlide(event) {
  slide.value = Number(event?.detail?.current || 0)
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/home/index' }) })
}

function share() {
  toast('分享服务尚未接入')
}

function openSupport() {
  uni.navigateTo({
    url: '/pages/support/index',
    fail: () => toast('客服入口尚未接通'),
  })
}

function goCart() {
  uni.navigateTo({ url: '/pages/cart/index' })
}

async function toggleFavorite() {
  if (!product.value?.id || favoriteBusy.value) return
  if (!getConsumerToken()) {
    toast('请先登录后再收藏')
    return
  }
  if (favorited.value) {
    uni.navigateTo({ url: '/pages/favorites/index' })
    return
  }
  favoriteBusy.value = true
  try {
    const data = await consumerApi.favorites.add(product.value.id)
    if (data?.product_id || data?.created_at) {
      favorited.value = true
      toast(data?.preview ? '演示收藏已记录（非正式）' : '已收藏')
    } else {
      toast('收藏结果待确认')
    }
  } catch (err) {
    if (err?.status === 503) toast(err?.message || '收藏写入暂未开放')
    else if (err?.status === 404) toast(err?.message || '商品不可收藏或不存在')
    else if (err?.status === 401) toast(err?.message || '登录状态已失效')
    else toast(err?.message || '收藏失败')
  } finally {
    favoriteBusy.value = false
  }
}

function openSku(intent = 'select') {
  skuIntent.value = intent
  skuOpen.value = true
}

function closeSku() {
  skuOpen.value = false
}

function onSkuSelection(payload) {
  if (!payload || typeof payload !== 'object') return
  if (typeof window !== 'undefined') {
    window.__skuSelectorDebug = {
      complete: !!payload.complete,
      sellable: !!payload.sellable,
      labels: Array.isArray(payload.labels) ? payload.labels : [],
      quantity: payload.quantity,
      variantId: payload.variant?.id || null,
      intent: skuIntent.value,
    }
  }
}

function onSkuConfirm(payload) {
  if (!payload?.variant?.id) {
    toast('请选择完整可售规格')
    return
  }
  selectedSku.value = payload.labelText || ''
  selectedVariantId.value = String(payload.variant.id)
  closeSku()

  if (payload.intent === 'select') {
    toast('已选择规格')
    return
  }

  if (product.value?.preview || payload.preview) {
    toast(payload.intent === 'buy' ? '预览样例，不可下单' : '预览样例，不可加入购物车')
    return
  }

  if (!requireLogin()) return

  if (payload.intent === 'cart') {
    if (hasRealConsumerApi()) {
      putRealCartItem().then((ok) => { if (ok) toast('已加入购物车') }).catch((err) => toast(err?.message || '加入购物车失败'))
      return
    }
    toast('购物车写入接口尚未接入')
    return
  }
  if (payload.intent === 'buy') {
    toast('下单接口尚未接入')
  }
}

function openDelivery() {
  const text = [deliveryRegion.value, deliveryEta.value].filter(Boolean).join(' · ')
  toast(text || '配送说明待接口提供')
}

function openReviews() {
  if (!product.value?.id) return
  const summary = product.value?.review_summary
  if (summary && summary.available === false) {
    toast(summary.summary || '评价暂不可用')
    return
  }
  uni.navigateTo({
    url: `/pages/reviews/index?product_id=${encodeURIComponent(product.value.id)}`,
    fail: () => toast('评价列表页尚未接通'),
  })
}

function requireLogin() {
  if (getConsumerToken()) return true
  uni.navigateTo({ url: '/pages/account/index' })
  return false
}

async function addCart() {
  if (hasRealConsumerApi()) {
    if (product.value?.preview) {
      toast('预览样例，不可加入购物车')
      return
    }
    if (!requireLogin()) return
    try {
      const ok = await putRealCartItem()
      if (ok) toast('已加入购物车')
    } catch (err) {
      toast(err?.message || '加入购物车失败')
    }
    return
  }
  if (!hasSkuContract.value) {
    openSku('cart')
    return
  }
  if (!selectedVariantId.value) {
    openSku('cart')
    return
  }
  if (product.value?.preview) {
    toast('预览样例，不可加入购物车')
    return
  }
  if (!requireLogin()) return
  toast('购物车写入接口尚未接入')
}

async function buyNow() {
  if (hasRealConsumerApi()) {
    if (!requireLogin()) return
    try {
      const ok = await putRealCartItem()
      if (!ok) return
      uni.navigateTo({ url: '/pages/cart/index' })
    } catch (err) {
      toast(err?.message || '暂时无法进入结算')
    }
    return
  }
  if (!hasSkuContract.value) {
    openSku('buy')
    return
  }
  if (!selectedVariantId.value) {
    openSku('buy')
    return
  }
  if (product.value?.preview) {
    toast('预览样例，不可下单')
    return
  }
  if (!requireLogin()) return
  toast('下单接口尚未接入')
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

onLoad((query) => {
  if (query?.id != null) productId.value = String(query.id)
  loadProduct()
})
</script>

<style scoped src="./detail-page.css"></style>
