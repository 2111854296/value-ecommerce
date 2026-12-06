<template>
 <view class="page"><view class="nav"><HomeButton aria-label="返回" @click="back"><HomeIcon name="next"/></HomeButton><text>{{titles[mode]}}</text><HomeButton aria-label="首页" @click="home"><HomeIcon name="home"/></HomeButton></view>
 <scroll-view scroll-y class="body"><view class="note">页面示意 · 账户与权益数据待授权服务端提供</view>
  <template v-if="mode==='contribution'">
   <view class="hero"><text>当前贡献值（示例）</text><text class="amount">—</text><HomeButton @click="go('rules')">查看规则说明 ›</HomeButton></view>
   <view class="card actions"><HomeButton @click="go('ledger')"><HomeIcon name="coin"/>贡献值明细 ›</HomeButton><HomeButton @click="go('coupons')"><HomeIcon name="ticket"/>我的代金券 ›</HomeButton></view>
   <view class="card"><text class="heading">贡献值说明</text><text class="muted">数值、来源、有效期与使用规则由正式服务确认后展示。</text></view>
  </template>
  <template v-else-if="mode==='ledger'">
   <view class="balance"><text>贡献值余额（示例）</text><text class="amount">—</text></view>
   <view class="card"><view v-for="r in ledger" :key="r.title" class="row"><view><text class="strong">{{r.title}}</text><text class="muted">{{r.date}} · 示例记录</text></view><text class="delta">待核验</text></view></view>
  </template>
  <template v-else-if="mode==='rules'">
   <view class="card"><text class="heading">贡献值规则说明</text><text class="muted">具体来源、计算方式、有效期、使用范围和调整条件均待项目确认，并由服务端返回。此预览不表达收益或奖励承诺。</text></view>
   <view v-for="r in ruleSections" :key="r" class="card"><text class="strong">{{r}}</text><text class="muted">正式规则待确认</text></view>
  </template>
  <template v-else-if="mode==='coupons'">
   <view class="tabs"><HomeButton v-for="t in couponTabs" :key="t" :class="{active:tab===t}" @click="tab=t">{{t}}</HomeButton></view>
   <view v-for="c in visibleCoupons" :key="c.name" class="coupon"><view class="coupon-value">示意券</view><view class="coupon-copy"><text class="strong">{{c.name}}</text><text class="muted">门槛及适用范围待核验</text><text class="muted">有效期以服务端为准</text></view><HomeButton class="outline" @click="go('coupon')">查看详情</HomeButton></view>
   <HomeButton class="all-usage" @click="go('usage')">查看使用记录 ›</HomeButton>
  </template>
  <template v-else-if="mode==='coupon'">
   <view class="coupon detail"><view class="coupon-value">示意券</view><view class="coupon-copy"><text class="strong">代金券详情</text><text>面额未配置</text><text>使用门槛：待核验</text></view></view>
   <view class="card"><view class="row"><text>适用范围</text><text class="muted">待服务端核验</text></view><view class="row"><text>有效期限</text><text class="muted">待服务端核验</text></view><view class="row"><text>使用说明</text><text class="muted">规则尚未接入</text></view></view>
   <HomeButton class="primary" @click="message('券服务尚未接入')">暂不可使用</HomeButton>
   <HomeButton class="all-usage" @click="go('usage')">查看使用记录 ›</HomeButton>
  </template>
  <template v-else>
   <view v-if="usage.length" class="card"><view v-for="r in usage" :key="r" class="row"><view><text class="strong">{{r}}</text><text class="muted">示意记录 · 状态待核验</text></view><text class="muted">—</text></view></view>
   <view v-else class="empty">暂无可显示的使用记录</view>
  </template>
 </scroll-view></view>
</template>
<script setup>
import {computed,ref} from 'vue'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
const props=defineProps({mode:{type:String,required:true}})
const titles={contribution:'我的贡献值',ledger:'贡献值明细',rules:'规则说明',coupons:'我的代金券',coupon:'代金券详情',usage:'使用记录'}
const couponTabs=['未使用','已使用','已过期'],tab=ref('未使用')
const ledger=[{title:'完成任务',date:'日期待核验'},{title:'消费记录',date:'日期待核验'},{title:'活动记录',date:'日期待核验'}]
const ruleSections=['获取条件','计算方式','有效期','使用范围']
const couponRows=[{name:'优惠券示例 A',state:'未使用'},{name:'优惠券示例 B',state:'已使用'},{name:'优惠券示例 C',state:'已过期'}]
const visibleCoupons=computed(()=>couponRows.filter(x=>x.state===tab.value))
const usage=['示例订单使用记录','示例活动记录']
function go(k){uni.navigateTo({url:'/pages/'+k+'/index'})}
function home(){uni.reLaunch({url:'/pages/home/index'})}
function back(){uni.navigateBack({fail:home})}
function message(s){uni.showToast({title:s,icon:'none'})}
</script>
<style scoped>
.page{height:100vh;background:#f7f6f5}.nav{height:56px;background:var(--brand);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 8px;font-size:18px;font-weight:700}.nav button{width:48px;height:48px;display:grid;place-items:center}.body{height:calc(100vh - 56px);padding:12px;box-sizing:border-box}.note{padding:10px;margin-bottom:10px;background:#fff4ed;color:#8b3c27;border-radius:8px;font-size:13px}.hero{padding:22px 16px;border-radius:12px;color:#fff;background:linear-gradient(120deg,#ad201a,#ed784d);display:flex;flex-direction:column;gap:12px}.amount{font-size:32px;font-weight:750}.hero button{align-self:flex-start;min-height:44px}.card{margin-top:10px;padding:14px;background:white;border-radius:10px}.actions{display:grid;grid-template-columns:1fr 1fr;gap:8px}.actions button{min-height:64px;display:flex;align-items:center;gap:6px;color:var(--brand)}.heading{font-size:18px;font-weight:700;display:block;margin-bottom:8px}.muted{display:block;color:#595959;font-size:13px;line-height:1.6}.balance{padding:18px;background:#fff0e8;border-radius:10px;color:#7e291b}.row{min-height:60px;display:flex;align-items:center;justify-content:space-between;gap:8px;border-bottom:1px solid #eee}.row view{min-width:0}.strong{display:block;font-weight:700}.delta{color:#595959}.tabs{display:grid;grid-template-columns:repeat(3,1fr);background:#fff;border-radius:8px}.tabs button{min-height:48px}.tabs .active{color:var(--brand);border-bottom:2px solid var(--brand)}.coupon{display:flex;align-items:center;gap:10px;margin-top:10px;padding:12px;background:white;border-radius:10px}.coupon-value{width:76px;min-height:64px;display:grid;place-items:center;background:#fff1e6;color:#8b3c27;font-weight:700;border-radius:6px}.coupon-copy{flex:1;min-width:0}.outline,.primary{min-height:46px;padding:0 10px;border-radius:22px;display:flex;align-items:center;justify-content:center}.outline{border:1px solid var(--brand);color:var(--brand)}.primary{margin:12px auto;background:var(--brand);color:white}.all-usage{display:block;margin:10px auto;padding:14px;color:var(--brand)}.detail{min-height:110px}.empty{text-align:center;padding:48px 12px;color:#595959}
</style>
