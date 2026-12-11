<template>
  <AppPageLayout
    class="ae-page"
    :style="pageStyle"
    :show-tab-bar="false"
    :scroll-into-view="scrollIntoView"
  >
    <template #nav>
      <AppNavBar
        :title="navTitle"
        manual-back
        :back-icon="assetUrl('static/address-edit/back.svg')"
        @back="back"
      />
    </template>

    <view class="ae-body">
        <AppListState
          v-if="bootLoading"
          kind="loading"
          title="正在读取地址…"
        />
        <AppListState
          v-else-if="bootError"
          kind="error"
          :title="bootError"
          action-label="返回列表"
          @action="back"
        />

        <template v-else>
          <view class="ae-section-head">
            <text class="ae-section-title">收货信息</text>
            <text class="ae-section-note">* 为必填项</text>
          </view>

          <view class="ae-card">
            <label class="ae-field" id="ae-f-name">
              <text class="ae-label"><text class="ae-req">*</text>收货人</text>
              <input
                class="ae-input"
                v-model="form.recipient_name"
                maxlength="32"
                placeholder="请输入收货人"
                placeholder-class="ae-placeholder"
                @focus="focusField('ae-f-name')"
              />
            </label>

            <label class="ae-field" id="ae-f-phone">
              <text class="ae-label"><text class="ae-req">*</text>联系电话</text>
              <input
                class="ae-input"
                v-model="form.recipient_phone"
                maxlength="20"
                type="number"
                placeholder="请输入手机号"
                placeholder-class="ae-placeholder"
                @focus="focusField('ae-f-phone')"
              />
            </label>

            <label class="ae-field" id="ae-f-province">
              <text class="ae-label"><text class="ae-req">*</text>省份</text>
              <input
                class="ae-input"
                v-model="form.province_name"
                maxlength="32"
                placeholder="请输入省份"
                placeholder-class="ae-placeholder"
                @focus="focusField('ae-f-province')"
              />
            </label>

            <label class="ae-field" id="ae-f-city">
              <text class="ae-label"><text class="ae-req">*</text>城市</text>
              <input
                class="ae-input"
                v-model="form.city_name"
                maxlength="32"
                placeholder="请输入城市"
                placeholder-class="ae-placeholder"
                @focus="focusField('ae-f-city')"
              />
            </label>

            <label class="ae-field" id="ae-f-district">
              <text class="ae-label"><text class="ae-req">*</text>区 / 县</text>
              <input
                class="ae-input"
                v-model="form.district_name"
                maxlength="32"
                placeholder="请输入区县"
                placeholder-class="ae-placeholder"
                @focus="focusField('ae-f-district')"
              />
            </label>

            <label class="ae-field ae-detail" id="ae-f-street">
              <text class="ae-label"><text class="ae-req">*</text>详细地址</text>
              <view class="ae-detail-wrap">
                <textarea
                  class="ae-textarea"
                  v-model="form.street_address"
                  maxlength="200"
                  auto-height
                  placeholder="街道、门牌号、楼栋及房间"
                  placeholder-class="ae-placeholder"
                  @focus="focusField('ae-f-street')"
                />
                <text class="ae-counter">{{ streetCount }} / 200</text>
              </view>
            </label>

            <label class="ae-field ae-field-last" id="ae-f-label">
              <text class="ae-label">地址标签</text>
              <input
                class="ae-input"
                v-model="form.address_label"
                maxlength="32"
                placeholder="家 / 公司（选填）"
                placeholder-class="ae-placeholder"
                @focus="focusField('ae-f-label')"
              />
            </label>
          </view>

          <view class="ae-default-card">
            <view class="ae-default-copy">
              <text class="ae-default-title">设为默认地址</text>
              <text class="ae-default-sub">{{ defaultHint }}</text>
            </view>
            <switch
              class="ae-switch"
              :checked="wantDefault"
              :disabled="defaultSwitchLocked"
              color="#C5221F"
              :aria-label="wantDefault ? '已设为默认地址' : '设为默认地址'"
              @change="onDefaultChange"
            />
          </view>

          <view v-if="saveError" class="ae-error" role="alert" id="ae-error">
            <image
              class="ae-error-icon"
              :src="assetUrl('static/address-edit/warning.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
            <view class="ae-error-copy">
              <text class="ae-error-title">保存失败，请重试</text>
              <text class="ae-error-sub">已保留输入内容</text>
            </view>
          </view>
        </template>
    </view>

    <template #footer v-if="!bootLoading && !bootError">
    <view class="ae-footer">
      <HomeButton
        class="ae-save"
        :disabled="saving"
        :aria-disabled="saving ? 'true' : 'false'"
        @click="save"
      >
        {{ saveLabel }}
      </HomeButton>
    </view>
    </template>
  </AppPageLayout>
</template>

<script setup>
import { computed, onUnmounted, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import AppListState from './AppListState.vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
import { assetUrl } from '../utils/assets.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B9-02 新增／编辑收货地址：共用表单。
 * 复用 list/create/update/makeDefault；不改后端契约。
 * PATCH 不含 is_default：打开默认开关时另调 makeDefault；已默认地址不可在此取消。
 */
const addressId = ref('')
const fromSelect = ref(false)
const bootLoading = ref(false)
const bootError = ref('')
const saving = ref(false)
const saveError = ref(false)
const wantDefault = ref(false)
const wasDefault = ref(false)
const listCount = ref(0)
const keyboardHeight = ref(0)
const scrollIntoView = ref('')

const form = reactive({
  recipient_name: '',
  recipient_phone: '',
  province_name: '',
  city_name: '',
  district_name: '',
  street_address: '',
  address_label: '',
  country_code: 'CN',
  postal_code: '',
})

const isEdit = computed(() => Boolean(addressId.value))
const navTitle = computed(() => (isEdit.value ? '编辑收货地址' : '新增收货地址'))
const streetCount = computed(() => String(form.street_address || '').length)
const defaultSwitchLocked = computed(() => wasDefault.value === true)
const defaultHint = computed(() => {
  if (wasDefault.value) return '当前为默认地址；更换请在其他地址上设为默认'
  return '用于后续订单优先选择'
})
const saveLabel = computed(() => {
  if (saving.value) return '保存中…'
  if (saveError.value) return '重新保存'
  return '保存收货地址'
})
const pageStyle = computed(() => ({
  paddingBottom: `calc(${keyboardHeight.value}px + env(safe-area-inset-bottom, 0px))`,
}))

onLoad((query) => {
  addressId.value = query?.id != null ? String(query.id).trim() : ''
  fromSelect.value = query?.from === 'select' || query?.from === '1'
  bootstrap()
})

function onKeyboardHeightChange(res) {
  keyboardHeight.value = Math.max(0, Number(res?.height) || 0)
}

if (typeof uni !== 'undefined' && typeof uni.onKeyboardHeightChange === 'function') {
  uni.onKeyboardHeightChange(onKeyboardHeightChange)
}

onUnmounted(() => {
  if (typeof uni !== 'undefined' && typeof uni.offKeyboardHeightChange === 'function') {
    uni.offKeyboardHeightChange(onKeyboardHeightChange)
  }
})

function back() {
  uni.navigateBack({
    fail: () => {
      const q = fromSelect.value ? '?select=1' : ''
      uni.redirectTo({
        url: `/pages/addresses/index${q}`,
        fail: () => openTabPage('/pages/mine/index'),
      })
    },
  })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

function focusField(id) {
  scrollIntoView.value = ''
  setTimeout(() => {
    scrollIntoView.value = id
  }, 16)
}

function onDefaultChange(event) {
  if (defaultSwitchLocked.value) {
    wantDefault.value = true
    toast('如需更换默认地址，请在其他地址上设为默认')
    return
  }
  wantDefault.value = Boolean(event?.detail?.value)
}

function fillForm(item) {
  Object.assign(form, {
    recipient_name: item.recipient_name || '',
    recipient_phone: item.recipient_phone || '',
    province_name: item.province_name || '',
    city_name: item.city_name || '',
    district_name: item.district_name || '',
    street_address: item.street_address || '',
    address_label: item.address_label || '',
    country_code: item.country_code || 'CN',
    postal_code: item.postal_code || '',
  })
  wasDefault.value = Boolean(item.is_default)
  wantDefault.value = Boolean(item.is_default)
}

async function loadOwnedAddresses() {
  const pageSize = 100
  let page = 1
  let total = 0
  let found = null
  let truncated = true
  while (truncated) {
    const result = await consumerApi.addresses.list({ page, page_size: pageSize })
    if (!result || !Array.isArray(result.items)) throw new Error('地址列表响应格式无法识别。')
    total = Number.isFinite(Number(result.total)) ? Number(result.total) : total
    if (addressId.value) {
      const hit = result.items.find((row) => String(row.id) === String(addressId.value))
      if (hit) {
        found = hit
        break
      }
    }
    truncated = Boolean(result.truncated)
    if (!truncated) break
    page += 1
  }
  return { total, found }
}

async function bootstrap() {
  if (!getConsumerToken()) {
    bootError.value = '请先登录后再管理收货地址。'
    return
  }

  bootLoading.value = true
  bootError.value = ''
  try {
    const { total, found } = await loadOwnedAddresses()
    listCount.value = total

    if (!addressId.value) {
      // 首条地址按现有契约自动默认（以服务端 total 为准）
      wantDefault.value = listCount.value === 0
      wasDefault.value = false
      return
    }

    if (!found) {
      bootError.value = '未找到该地址，或无权编辑。'
      return
    }
    fillForm(found)
  } catch (err) {
    bootError.value = err?.message || '暂时无法读取地址信息。'
  } finally {
    bootLoading.value = false
  }
}

function buildPayload() {
  return {
    recipient_name: form.recipient_name.trim(),
    recipient_phone: form.recipient_phone.trim(),
    province_name: form.province_name.trim(),
    city_name: form.city_name.trim(),
    district_name: form.district_name.trim(),
    street_address: form.street_address.trim(),
    address_label: form.address_label.trim() || null,
    country_code: 'CN',
    postal_code: form.postal_code?.trim?.() || null,
  }
}

function validate(payload) {
  if (
    !payload.recipient_name
    || !payload.recipient_phone
    || !payload.province_name
    || !payload.city_name
    || !payload.district_name
    || !payload.street_address
  ) {
    toast('请填写完整收货信息')
    return false
  }
  return true
}

async function save() {
  if (saving.value) return
  const payload = buildPayload()
  if (!validate(payload)) return

  saving.value = true
  saveError.value = false
  try {
    if (isEdit.value) {
      await consumerApi.addresses.update(addressId.value, payload)
      // PATCH 不含 is_default；仅在用户主动打开默认开关时另调 makeDefault
      if (wantDefault.value && !wasDefault.value) {
        await consumerApi.addresses.makeDefault(addressId.value)
      }
    } else {
      await consumerApi.addresses.create({
        ...payload,
        is_default: wantDefault.value || listCount.value === 0,
      })
    }

    toast(isEdit.value ? '地址已更新' : '地址已保存')
    uni.navigateBack({
      fail: () => {
        const q = fromSelect.value ? '?select=1' : ''
        uni.redirectTo({ url: `/pages/addresses/index${q}` })
      },
    })
  } catch (err) {
    saveError.value = true
    scrollIntoView.value = ''
    setTimeout(() => {
      scrollIntoView.value = 'ae-error'
    }, 16)
    toast(err?.message || '保存失败，请重试')
  } finally {
    saving.value = false
  }
}

if (import.meta.env.DEV && typeof window !== 'undefined') {
  window.__addressEditDebug = {
    fill(sample = {}, options = {}) {
      Object.assign(form, {
        recipient_name: '',
        recipient_phone: '',
        province_name: '',
        city_name: '',
        district_name: '',
        street_address: '',
        address_label: '',
        ...sample,
      })
      bootLoading.value = false
      bootError.value = ''
      if (options.isEdit) addressId.value = options.id || 'vis-edit'
      if (options.wantDefault != null) wantDefault.value = Boolean(options.wantDefault)
      if (options.wasDefault != null) wasDefault.value = Boolean(options.wasDefault)
      if (options.saveError != null) saveError.value = Boolean(options.saveError)
    },
  }
}
</script>

<style scoped src="./address-edit-page.css"></style>
