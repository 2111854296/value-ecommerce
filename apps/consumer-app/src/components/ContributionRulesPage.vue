<template>
  <AppPageLayout class="cr-page" :show-tab-bar="false">
    <template #nav>
      <AppNavBar
        title="贡献值规则说明"
        manual-back
        :back-icon="assetUrl('static/rules/back.svg')"
        @back="back"
      />
    </template>

    <view class="cr-top">
      <view class="cr-hero">
          <view class="cr-hero-copy">
            <text class="cr-hero-title">{{ heroTitle }}</text>
            <text class="cr-hero-desc">{{ heroSubtitle }}</text>
          </view>
          <image
            class="cr-hero-art"
            :src="assetUrl('static/rules/clipboard.svg')"
            mode="aspectFit"
          />
        </view>
      </view>

      <view class="cr-cards">
        <view v-if="loading" class="cr-state">正在读取规则说明…</view>
        <view v-else-if="error" class="cr-state">
          <text>{{ error }}</text>
          <HomeButton class="cr-retry" @click="loadRules">重试</HomeButton>
        </view>
        <template v-else>
          <template v-for="section in sections" :key="section.id">
            <HomeButton
              v-if="section.path"
              class="cr-card is-link"
              @click="openSection(section)"
            >
              <image
                class="cr-card-icon"
                :src="sectionIcon(section.icon)"
                mode="aspectFit"
              />
              <view class="cr-card-main">
                <text class="cr-card-title">{{ section.title }}</text>
                <text class="cr-card-desc">{{ section.description }}</text>
              </view>
              <image
                class="cr-chevron"
                :src="assetUrl('static/rules/chevron.svg')"
                mode="aspectFit"
              />
            </HomeButton>
            <view v-else class="cr-card">
              <image
                class="cr-card-icon"
                :src="sectionIcon(section.icon)"
                mode="aspectFit"
              />
              <view class="cr-card-main">
                <text class="cr-card-title">{{ section.title }}</text>
                <text class="cr-card-desc">{{ section.description }}</text>
              </view>
            </view>
          </template>

          <view v-if="notice" class="cr-card cr-notice">
            <view class="cr-notice-heading">
              <image
                class="cr-card-icon"
                :src="sectionIcon(notice.icon || 'info')"
                mode="aspectFit"
              />
              <text class="cr-card-title">{{ notice.title }}</text>
            </view>
            <view class="cr-notice-list">
              <text
                v-for="(line, index) in noticeBullets"
                :key="`${notice.id}-${index}`"
                class="cr-notice-item"
              >
                • {{ line }}
              </text>
            </view>
          </view>

          <view v-if="previewNote" class="cr-preview-note">{{ previewNote }}</view>
        </template>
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
import { assetUrl } from '../utils/assets.js'

const loading = ref(false)
const error = ref('')
const rules = ref(null)

const heroTitle = computed(() => rules.value?.hero?.title || '关于贡献值')
const heroSubtitle = computed(() => rules.value?.hero?.subtitle || '')
const sections = computed(() => (Array.isArray(rules.value?.sections) ? rules.value.sections : []))
const notice = computed(() => rules.value?.notice || null)
const noticeBullets = computed(() => (
  Array.isArray(notice.value?.bullets) ? notice.value.bullets : []
))
const previewNote = computed(() => {
  if (!rules.value?.preview) return ''
  return rules.value.note || ''
})

onShow(() => {
  loadRules()
})

function sectionIcon(name) {
  const allowed = new Set(['layers', 'shield', 'record', 'info'])
  const key = allowed.has(String(name)) ? String(name) : 'info'
  return assetUrl(`static/rules/${key}.svg`)
}

async function loadRules() {
  loading.value = true
  error.value = ''
  try {
    const data = await consumerApi.contribution.rules()
    if (!data || typeof data !== 'object') {
      throw new Error('规则说明响应格式无法识别。')
    }
    rules.value = data
  } catch (err) {
    if (err?.status === 503 || err?.code === 'CAPABILITY_DISABLED') {
      rules.value = {
        hero: {
          title: '关于贡献值',
          subtitle: '正式规则尚未确认，当前不展示兑换或收益说明。',
        },
        sections: [],
        notice: {
          id: 'pending',
          icon: 'info',
          title: '规则待确认',
          bullets: [
            '发放、兑换与单位换算规则尚未开放',
            '本人账本余额与明细可在贡献值页查看',
            '不构成收益或兑换承诺',
          ],
        },
        preview: true,
        note: 'GET /contribution/rules 默认不可用（CAPABILITY_DISABLED）。',
      }
      error.value = ''
    } else {
      rules.value = null
      error.value = err?.status === 404
        ? '规则说明接口尚未开放。'
        : (err?.message || '暂时无法读取规则说明。')
    }
  } finally {
    loading.value = false
  }
}

function openSection(section) {
  if (!section?.path) return
  uni.navigateTo({
    url: section.path,
    fail: () => toast('页面尚未接通'),
  })
}

function back() {
  uni.navigateBack({ fail: () => uni.reLaunch({ url: '/pages/contribution/index' }) })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}
</script>

<style scoped src="./contribution-rules-page.css"></style>
