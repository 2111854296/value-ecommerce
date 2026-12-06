<template>
  <view class="notice">
    <text class="title">{{ title }}</text>
    <text v-if="keyword" class="description">搜索词：{{ keyword }}</text>
    <text class="description">{{ description }}</text>
    <HomeButton class="back" @click="goHome">返回首页</HomeButton>
  </view>
</template>

<script setup>
import HomeButton from '../../components/HomeButton.vue'
import { ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'

const title = ref('功能预览')
const keyword = ref('')
const description = ref('该功能尚未接入。')

function readQuery(value, limit) {
  return typeof value === 'string' ? value.slice(0, limit) : ''
}

onLoad((query) => {
  title.value = readQuery(query?.title, 48) || title.value
  keyword.value = readQuery(query?.keyword, 80)
  if (query?.kind === 'account') description.value = '账户服务尚未接入，暂无法查询。'
})

function goHome() {
  if (getCurrentPages().length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: '/pages/home/index' })
}
</script>

<style scoped>
.notice { max-width: 460px; margin: 32px auto; padding: 0 20px; }
.title, .description { display: block; }
.title { font-size: 24px; font-weight: 700; }
.description { margin-top: 12px; color: var(--secondary); overflow-wrap: anywhere; }
.back { display: flex; align-items: center; justify-content: center; min-height: 48px; margin-top: 24px; border-radius: 8px; color: white; background: var(--brand); }
</style>
