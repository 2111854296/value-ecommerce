<template>
  <view class="page">
    <view class="nav">
      <HomeButton aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <text>收货地址</text>
      <HomeButton aria-label="首页" @click="home"><HomeIcon name="home" /></HomeButton>
    </view>

    <scroll-view scroll-y class="body">
      <view v-if="!getConsumerToken()" class="state">
        <text>登录后管理收货地址。</text>
        <HomeButton class="primary" @click="goAccount">注册 / 登录</HomeButton>
      </view>
      <view v-else-if="loading" class="state" role="status">正在读取收货地址…</view>
      <view v-else-if="error" class="state" role="status">
        <text>{{ error }}</text>
        <HomeButton class="outline" @click="loadAddresses">重试</HomeButton>
      </view>
      <view v-else-if="!addresses.length" class="state">暂无收货地址，请先新增。</view>

      <HomeButton
        v-for="item in addresses"
        :key="item.id"
        class="card"
        @click="selectAddress(item)"
      >
        <view class="line">
          <text class="strong">{{ item.recipient_name }} {{ item.recipient_phone }}</text>
          <text v-if="item.is_default" class="tag">默认</text>
        </view>
        <text class="muted">{{ formatAddress(item) }}</text>
        <view class="actions" @click.stop>
          <HomeButton v-if="!item.is_default" class="outline" @click="makeDefault(item)">设为默认</HomeButton>
          <HomeButton class="outline danger" @click="archiveAddress(item)">删除</HomeButton>
        </view>
      </HomeButton>

      <view v-if="getConsumerToken()" class="form card">
        <text class="strong">新增地址</text>
        <input v-model="form.recipient_name" placeholder="收件人" maxlength="32" />
        <input v-model="form.recipient_phone" placeholder="手机号" maxlength="20" />
        <input v-model="form.province_name" placeholder="省" maxlength="32" />
        <input v-model="form.city_name" placeholder="市" maxlength="32" />
        <input v-model="form.district_name" placeholder="区/县" maxlength="32" />
        <input v-model="form.street_address" placeholder="详细地址" maxlength="200" />
        <input v-model="form.address_label" placeholder="标签（家/公司，选填）" maxlength="32" />
        <HomeButton class="primary" :disabled="saving" @click="createAddress">
          {{ saving ? '保存中…' : '保存地址' }}
        </HomeButton>
      </view>
    </scroll-view>
  </view>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from '../../components/HomeButton.vue'
import HomeIcon from '../../components/HomeIcon.vue'
import { consumerApi } from '../../api/consumer.js'
import { getConsumerToken } from '../../api/client.js'

const selectMode = ref(false)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const addresses = ref([])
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
  is_default: false,
})

onLoad((query) => {
  selectMode.value = query?.select === '1' || query?.select === 'true'
})

function formatAddress(item) {
  return `${item.province_name || ''}${item.city_name || ''}${item.district_name || ''}${item.street_address || ''}`
}

function back() {
  uni.navigateBack({ fail: home })
}

function home() {
  uni.reLaunch({ url: '/pages/home/index' })
}

function goAccount() {
  uni.navigateTo({ url: '/pages/account/index' })
}

function toast(title) {
  uni.showToast({ title, icon: 'none' })
}

async function loadAddresses() {
  if (!getConsumerToken()) {
    addresses.value = []
    error.value = ''
    return
  }
  loading.value = true
  error.value = ''
  try {
    const result = await consumerApi.addresses.list()
    if (!Array.isArray(result?.items)) throw new Error('地址列表响应格式无法识别。')
    addresses.value = result.items
  } catch (err) {
    addresses.value = []
    error.value = err?.message || '暂时无法读取收货地址。'
  } finally {
    loading.value = false
  }
}

function selectAddress(item) {
  if (!selectMode.value) return
  try {
    uni.setStorageSync('consumer_selected_address', item)
  } catch {
    toast('无法保存所选地址')
    return
  }
  uni.navigateBack({ fail: home })
}

async function makeDefault(item) {
  try {
    await consumerApi.addresses.makeDefault(item.id)
    toast('已设为默认地址')
    await loadAddresses()
  } catch (err) {
    toast(err?.message || '设置默认地址失败')
  }
}

async function archiveAddress(item) {
  try {
    await consumerApi.addresses.archive(item.id)
    toast('地址已删除')
    await loadAddresses()
  } catch (err) {
    toast(err?.message || '删除地址失败')
  }
}

async function createAddress() {
  const payload = {
    recipient_name: form.recipient_name.trim(),
    recipient_phone: form.recipient_phone.trim(),
    province_name: form.province_name.trim(),
    city_name: form.city_name.trim(),
    district_name: form.district_name.trim(),
    street_address: form.street_address.trim(),
    address_label: form.address_label.trim() || null,
    country_code: 'CN',
    postal_code: form.postal_code?.trim?.() || null,
    is_default: addresses.value.length === 0,
  }
  if (!payload.recipient_name || !payload.recipient_phone || !payload.province_name || !payload.city_name || !payload.district_name || !payload.street_address) {
    toast('请填写完整收货信息')
    return
  }
  saving.value = true
  try {
    await consumerApi.addresses.create(payload)
    Object.assign(form, {
      recipient_name: '',
      recipient_phone: '',
      province_name: '',
      city_name: '',
      district_name: '',
      street_address: '',
      address_label: '',
    })
    toast('地址已保存')
    await loadAddresses()
  } catch (err) {
    toast(err?.message || '保存地址失败')
  } finally {
    saving.value = false
  }
}

onShow(loadAddresses)
</script>

<style scoped>
.page { height: 100vh; background: #f7f6f5; }
.nav {
  height: 56px;
  background: var(--brand);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 8px;
  font-size: 18px;
  font-weight: 700;
}
.nav button { width: 48px; height: 48px; display: grid; place-items: center; }
.body { height: calc(100vh - 56px); padding: 12px; box-sizing: border-box; }
.state {
  min-height: 120px;
  margin-bottom: 10px;
  padding: 16px;
  border-radius: 10px;
  background: #fff;
  color: #595959;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.card {
  width: 100%;
  text-align: left;
  margin-bottom: 10px;
  padding: 12px;
  border-radius: 10px;
  background: #fff;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.line { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.strong { font-weight: 700; color: #222; }
.muted { color: #595959; line-height: 1.4; }
.tag {
  padding: 2px 8px;
  border-radius: 12px;
  background: #fff0ea;
  color: var(--brand);
  font-size: 12px;
}
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.form input {
  width: 100%;
  min-height: 44px;
  padding: 0 10px;
  border-radius: 8px;
  background: #f7f6f5;
  box-sizing: border-box;
}
.primary, .outline {
  min-height: 44px;
  padding: 0 14px;
  border-radius: 22px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.primary { background: var(--brand); color: #fff; }
.outline { border: 1px solid var(--brand); color: var(--brand); background: transparent; }
.outline.danger { border-color: #b42318; color: #b42318; }
</style>
