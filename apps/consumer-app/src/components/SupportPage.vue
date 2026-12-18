<template>
  <AppPageLayout class="su-page" :show-tab-bar="false">
    <template #nav>
    <view class="su-chrome">
      <AppNavBar
        title="客服中心"
        manual-back
        :back-icon="assetUrl('static/support/back.svg')"
        @back="back"
      />

      <view class="su-banner">
        <view class="su-banner-copy">
          <text class="su-banner-title">客服中心</text>
          <text class="su-banner-sub">为您提供服务支持</text>
        </view>
        <image
          class="su-art"
          :src="assetUrl('static/support/support-illustration.svg')"
          mode="aspectFit"
          aria-hidden="true"
        />
      </view>
    </view>
    </template>

    <view class="su-main">
        <HomeButton
          v-for="item in supportItems"
          :key="item.id"
          class="su-card"
          :class="{ 'is-disabled': !item.available }"
          :aria-disabled="!item.available"
          :disabled="!item.available"
          @click="openItem(item)"
        >
          <view class="su-icon-bg">
            <image class="su-icon" :src="assetUrl(item.icon)" mode="aspectFit" />
          </view>
          <view class="su-copy">
            <text class="su-title">{{ item.title }}</text>
            <text class="su-sub">{{ item.subtitle }}</text>
          </view>
          <image
            class="su-chevron"
            :src="assetUrl('static/support/chevron.svg')"
            mode="aspectFit"
            aria-hidden="true"
          />
        </HomeButton>

        <view v-if="useRealTickets" class="su-ticket-block">
          <text class="su-ticket-heading">提交工单</text>
          <input class="su-input" :value="ticketForm.order_public_id" placeholder="订单号（public_id）" @input="e => ticketForm.order_public_id = e.detail.value.trim()" />
          <input class="su-input" :value="ticketForm.subject" placeholder="主题（必填）" @input="e => ticketForm.subject = e.detail.value" />
          <input class="su-input" :value="ticketForm.category_code" placeholder="分类码（如 order_issue）" @input="e => ticketForm.category_code = e.detail.value.trim()" />
          <HomeButton class="su-card su-ticket-card" :disabled="ticketSubmitting" @click="createTicket">
            <text class="su-title">{{ ticketSubmitting ? '提交中…' : '创建客服工单' }}</text>
            <text class="su-sub">需关联本人订单；幂等键自动生成</text>
          </HomeButton>
          <text v-if="ticketFormError" class="su-ticket-meta">{{ ticketFormError }}</text>

          <text class="su-ticket-heading">我的工单</text>
          <text v-if="ticketError" class="su-ticket-meta">{{ ticketError }}</text>
          <text v-else-if="ticketLoading" class="su-ticket-meta">工单加载中…</text>
          <text v-else-if="!tickets.length" class="su-ticket-meta">暂无工单记录</text>
          <HomeButton
            v-for="ticket in tickets"
            :key="ticket.public_id || ticket.ticket_id"
            class="su-card su-ticket-card"
            @click="openTicket(ticket)"
          >
            <view class="su-copy" style="margin-left: 0">
              <text class="su-title">{{ ticket.subject || '工单' }}</text>
              <text class="su-sub">状态 {{ ticket.state || '—' }} · {{ ticket.category_code || '—' }}</text>
            </view>
            <image
              class="su-chevron"
              :src="assetUrl('static/support/chevron.svg')"
              mode="aspectFit"
              aria-hidden="true"
            />
          </HomeButton>
        </view>

        <text class="su-demo-note">{{ footerNote }}</text>
    </view>
  </AppPageLayout>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import AppNavBar from './AppNavBar.vue'
import AppPageLayout from './AppPageLayout.vue'
import HomeButton from './HomeButton.vue'
import { getConsumerToken } from '../api/client.js'
import { consumerApi } from '../api/consumer.js'
import { assetUrl } from '../utils/assets.js'
import { hasRealConsumerApi } from '../utils/consumer-api-mode.js'
import { openTabPage } from '../utils/tab.js'

/**
 * B7-03 客服中心：二级页，无底部 TabBar。
 * 真实 API 时加载本人工单列表；帮助入口仍走 FAQ。
 */
const useRealTickets = computed(() => hasRealConsumerApi() && Boolean(getConsumerToken()))
const tickets = ref([])
const ticketLoading = ref(false)
const ticketError = ref('')
const ticketSubmitting = ref(false)
const ticketFormError = ref('')
const ticketForm = ref({
  order_public_id: '',
  subject: '',
  category_code: 'order_issue',
})

const supportItems = computed(() => [
  {
    id: 'online',
    title: '在线客服',
    subtitle: useRealTickets.value ? '进入会话列表' : '演示会话入口',
    icon: 'static/support/headset.svg',
    available: true,
    path: '/pages/message-chats/index',
    message: '',
  },
  {
    id: 'ticket',
    title: '售后进度',
    subtitle: useRealTickets.value ? '查看售后申请' : '查看演示售后记录',
    icon: 'static/support/work-order.svg',
    available: true,
    path: '/pages/after-sales-records/index',
    message: '',
  },
  {
    id: 'help',
    title: '常见问题',
    subtitle: '帮助中心',
    icon: 'static/support/help.svg',
    available: true,
    path: '/pages/faq/index',
    message: '',
  },
  {
    id: 'feedback',
    title: '意见反馈',
    subtitle: '提交建议与问题',
    icon: 'static/support/work-order.svg',
    available: true,
    path: '/pages/feedback/index',
    message: '',
  },
])

const footerNote = computed(() => (
  useRealTickets.value
    ? '工单状态以服务端为准；客服回复记录在工单详情中查看，不伪造即时在线。'
    : '在线会话为演示入口，不代表正式客服在线；正式渠道接入前不承诺即时回复。'
))

async function loadTickets() {
  if (!useRealTickets.value) return
  ticketLoading.value = true
  ticketError.value = ''
  try {
    const data = await consumerApi.support.listTickets({ page: 1, page_size: 20 })
    tickets.value = Array.isArray(data?.items) ? data.items : []
  } catch (error) {
    const code = error?.code || error?.message || ''
    if (code === 'CAPABILITY_DISABLED' || String(error?.status) === '503') {
      ticketError.value = '工单能力暂未开放'
      tickets.value = []
    } else if (code === 'UNAUTHENTICATED' || String(error?.status) === '401') {
      ticketError.value = '请先登录后查看工单'
      tickets.value = []
    } else {
      ticketError.value = '工单加载失败，请稍后重试'
      tickets.value = []
    }
  } finally {
    ticketLoading.value = false
  }
}

async function createTicket() {
  if (!useRealTickets.value || ticketSubmitting.value) return
  const order = String(ticketForm.value.order_public_id || '').trim().toLowerCase()
  const subject = String(ticketForm.value.subject || '').trim()
  const category = String(ticketForm.value.category_code || '').trim() || 'order_issue'
  if (!order || !subject) {
    ticketFormError.value = '请填写订单号与主题'
    return
  }
  ticketSubmitting.value = true
  ticketFormError.value = ''
  try {
    const data = await consumerApi.support.createTicket({
      order_public_id: order,
      ticket_key: `ui-${Date.now()}`,
      category_code: category,
      subject,
    })
    uni.showToast({
      title: data?.replayed ? '工单已存在（幂等）' : '工单已提交',
      icon: 'none',
    })
    ticketForm.value.subject = ''
    await loadTickets()
  } catch (error) {
    ticketFormError.value = error?.message || error?.code || '提交失败'
  } finally {
    ticketSubmitting.value = false
  }
}

async function openTicket(ticket) {
  if (!ticket?.public_id) return
  try {
    const [detail, posts] = await Promise.all([
      consumerApi.support.ticketDetail(ticket.public_id),
      consumerApi.support.ticketPosts(ticket.public_id),
    ])
    const replyCount = Array.isArray(posts?.items) ? posts.items.length : 0
    uni.showModal({
      title: detail?.subject || ticket.subject || '工单详情',
      content: `状态：${detail?.state || ticket.state || '—'}\n分类：${detail?.category_code || ticket.category_code || '—'}\n处理记录：${replyCount} 条`,
      showCancel: false,
    })
  } catch {
    uni.showToast({ title: '工单详情暂不可用', icon: 'none' })
  }
}

function openItem(item) {
  if (!item?.available || !item?.path) {
    uni.showToast({ title: item?.message || '服务渠道待接入', icon: 'none' })
    return
  }
  uni.navigateTo({
    url: item.path,
    fail: () => uni.showToast({ title: item.message || '入口尚未接通', icon: 'none' }),
  })
}

function back() {
  uni.navigateBack({ fail: () => openTabPage('/pages/home/index') })
}

onMounted(() => {
  loadTickets()
})
</script>

<style scoped src="./support-page.css"></style>
