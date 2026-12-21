<template>
  <AppPageLayout class="co-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="贡献值"
        manual-back
        :back-icon="assetUrl('static/contribution/back.svg')"
        @back="back"
      />
    </template>

    <view class="co-hero">
        <view class="co-balance">
          <view class="co-balance-copy">
            <view class="co-balance-label-row">
              <text class="co-balance-label">{{ balanceLabel }}</text>
              <HomeButton class="co-info-btn" aria-label="贡献值说明" @click="goRules">
                <image
                  class="co-info-icon"
                  :src="assetUrl('static/contribution/info-white.svg')"
                  mode="aspectFit"
                />
              </HomeButton>
            </view>
            <view v-if="loading" class="co-balance-number">…</view>
            <view v-else-if="error" class="co-balance-number is-muted">—</view>
            <text v-else class="co-balance-number">{{ displayBalance }}</text>
            <text v-if="balanceNote" class="co-balance-note">{{ balanceNote }}</text>
          </view>
          <image
            class="co-medal"
            :src="assetUrl('static/contribution/medal-illustration.svg')"
            mode="aspectFit"
          />
        </view>
      </view>

      <view class="co-main">
        <AppListState
          v-if="error"
          kind="error"
          :title="error"
          action-label="重试"
          @action="loadOverview"
        />
        <template v-else>
          <view class="co-quick">
            <HomeButton
              v-for="item in shortcuts"
              :key="item.id"
              class="co-quick-item"
              @click="openShortcut(item)"
            >
              <image
                class="co-quick-icon"
                :src="shortcutIcon(item.icon)"
                mode="aspectFit"
              />
              <text class="co-quick-label">{{ item.label }}</text>
            </HomeButton>
          </view>

          <HomeButton
            v-if="benefit"
            class="co-benefit"
            aria-label="权益活动"
            @click="openBenefit"
          >
            <view class="co-benefit-copy">
              <text class="co-benefit-title">{{ benefit.title }}</text>
              <text class="co-benefit-sub">{{ benefit.subtitle }}</text>
            </view>
            <image
              class="co-benefit-arrow"
              :src="assetUrl('static/contribution/circle-arrow.svg')"
              mode="aspectFit"
            />
            <image
              class="co-gift"
              :src="assetUrl('static/contribution/gift-illustration.svg')"
              mode="aspectFit"
            />
          </HomeButton>

          <view class="co-activity">
            <view class="co-activity-head">
              <text class="co-activity-title">近期动态</text>
              <HomeButton class="co-more" @click="goLedger">
                <text>查看更多</text>
                <image
                  class="co-more-chevron"
                  :src="assetUrl('static/contribution/chevron.svg')"
                  mode="aspectFit"
                />
              </HomeButton>
            </view>

            <AppListState
              v-if="loading && !entries.length"
              kind="loading"
              title="正在读取动态…"
            />
            <AppListState
              v-else-if="!entries.length"
              kind="empty"
              title="暂无贡献值动态"
            />
            <view
              v-for="entry in entries"
              :key="entry.id"
              class="co-row"
            >
              <view class="co-row-icon">
                <image
                  class="co-row-glyph"
                  :src="entryIcon(entry.icon)"
                  mode="aspectFit"
                />
              </view>
              <view class="co-row-text">
                <text class="co-row-title">{{ entry.title }}</text>
                <text class="co-row-time">{{ entry.occurred_at }}</text>
              </view>
              <text class="co-delta" :class="{ 'is-negative': Number(entry.delta) < 0 }">
                {{ entry.display_delta || formatDelta(entry.delta) }}
              </text>
            </view>
          </view>

          <view v-if="footerNote" class="co-footer-note">
            <image
              class="co-footer-info"
              :src="assetUrl('static/contribution/info.svg')"
              mode="aspectFit"
            />
            <text class="co-footer-text">{{ footerNote }}</text>
          </view>

          <view v-if="previewNote" class="co-preview-note">{{ previewNote }}</view>
        </template>
      </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import {
  buildContributionOverviewFromC09,
  emptyContributionOverview,
  mapContributionAccount,
  mapContributionEntry,
} from '../utils/contribution-map.js'
import { openTabPage } from '../utils/tab.js'

const loading = ref(false)
const error = ref('')
const overview = ref(null)

const account = computed(() => overview.value?.account || null)
const shortcuts = computed(() => (
  Array.isArray(account.value?.shortcuts) && account.value.shortcuts.length
    ? account.value.shortcuts
    : [
        { id: 'ledger', label: '明细记录', icon: 'ledger', path: '/pages/ledger/index' },
        { id: 'rules', label: '规则说明', icon: 'rules', path: '/pages/rules/index' },
        { id: 'coupons', label: '代金券', icon: 'voucher', path: '/pages/coupons/index' },
        { id: 'help', label: '常见问题', icon: 'help', path: '/pages/support/index' },
      ]
))
const benefit = computed(() => {
  const item = account.value?.benefit
  if (!item || item.available === false) return null
  return item
})
const entries = computed(() => (
  Array.isArray(overview.value?.recent_entries) ? overview.value.recent_entries : []
))
const balanceLabel = computed(() => account.value?.balance_label || '我的贡献值')
const displayBalance = computed(() => account.value?.display_balance || formatInteger(account.value?.balance))
const balanceNote = computed(() => account.value?.balance_note || '')
const footerNote = computed(() => account.value?.footer_note || '')
const previewNote = computed(() => {
  if (!overview.value?.preview && !account.value?.preview) return ''
  return overview.value?.note || account.value?.note || ''
})

onShow(() => {
  loadOverview()
})

function formatInteger(value) {
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  return num.toLocaleString('en-US')
}

function formatDelta(value) {
  const num = Math.trunc(Number(value))
  if (!Number.isFinite(num)) return '—'
  if (num > 0) return `+${num}`
  return String(num)
}

function shortcutIcon(name) {
  const key = String(name || 'ledger')
  return assetUrl(`static/contribution/${key}.svg`)
}

function entryIcon(name) {
  const allowed = new Set(['cart', 'calendar', 'play', 'ledger', 'voucher'])
  const key = allowed.has(String(name)) ? String(name) : 'ledger'
  return assetUrl(`static/contribution/${key}.svg`)
}

async function loadOverview() {
  loading.value = true
  error.value = ''
  try {
    // C09-1：正式契约为 account + entries；本地无后端时再回退 overview fixture
    try {
      const [accountRaw, entriesRaw] = await Promise.all([
        consumerApi.contribution.account(),
        consumerApi.contribution.entries({ page: 1, page_size: 5, sort: 'newest' }),
      ])
      const mapped = buildContributionOverviewFromC09(accountRaw, entriesRaw)
      if (!mapped?.account) throw new Error('贡献值响应格式无法识别。')
      overview.value = mapped
      return
    } catch (primaryErr) {
      if (primaryErr?.status === 404) {
        overview.value = emptyContributionOverview('暂无本人贡献值账户，不虚构余额。')
        return
      }
      if (primaryErr?.status === 401) {
        overview.value = emptyContributionOverview('登录后可查看本人贡献值账户。')
        return
      }
      try {
        const data = await consumerApi.contribution.overview()
        if (data?.account) {
          overview.value = {
            ...data,
            account: mapContributionAccount(data.account) || data.account,
            recent_entries: Array.isArray(data.recent_entries)
              ? data.recent_entries.map(mapContributionEntry).filter(Boolean)
              : [],
          }
          return
        }
      } catch { /* overview 仅本地预览 */ }
      if (primaryErr?.status === 503) {
        overview.value = emptyContributionOverview('贡献值服务暂不可用，可先浏览明细与规则入口。')
        return
      }
      throw primaryErr
    }
  } catch (err) {
    overview.value = emptyContributionOverview(err?.message || '暂时无法读取贡献值。')
    error.value = ''
  } finally {
    loading.value = false
  }
}

function openShortcut(item) {
  const path = item?.path
  if (!path) {
    toast('入口尚未开放')
    return
  }
  uni.navigateTo({
    url: path,
    fail: () => toast('页面尚未接通'),
  })
}

function openBenefit() {
  if (!benefit.value) return
  if (benefit.value.blocked || !benefit.value.path) {
    toast(benefit.value.blocked_reason || '权益活动尚未开放')
    return
  }
  uni.navigateTo({
    url: benefit.value.path,
    fail: () => toast('活动入口尚未接通'),
  })
}

function goLedger() {
  uni.navigateTo({
    url: '/pages/ledger/index',
    fail: () => toast('明细页尚未接通'),
  })
}

function goRules() {
  uni.navigateTo({
    url: '/pages/rules/index',
    fail: () => toast('规则页尚未接通'),
  })
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/mine/index') })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./contribution-page.css"></style>
