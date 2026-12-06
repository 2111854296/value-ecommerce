<template>
 <view class="page">
  <view class="nav"><HomeButton aria-label="返回" @click="back"><HomeIcon name="next"/></HomeButton><text>{{titles[mode]}}</text><HomeButton aria-label="首页" @click="home"><HomeIcon name="home"/></HomeButton></view>
  <scroll-view scroll-y class="body">
   <view class="demo-note">界面演示 · 订单信息及金额均为示例</view>
   <template v-if="mode==='confirm'">
    <view class="card address"><text class="strong">收货信息</text><text>请添加收货地址</text><HomeButton @click="message('地址服务尚未接入')">选择地址　›</HomeButton></view>
    <view class="card"><text class="strong">商品信息</text><view class="item"><image :src="demoApple" mode="aspectFill"/><view><text class="strong">红富士苹果</text><text>示例规格：5 斤装</text><text class="price">¥29.90</text></view></view></view>
    <view class="card"><view class="line"><text>配送方式</text><text>待接入　›</text></view><view class="line"><text>运费</text><text>待服务端核验</text></view><view class="line"><text>代金券</text><text>待接入　›</text></view><view class="line"><text>备注</text><input placeholder="选填" maxlength="100"/></view></view>
    <view class="bottom"><text>演示金额　¥29.90</text><HomeButton class="primary" @click="go('pay')">提交预览订单</HomeButton></view>
   </template>
   <template v-else-if="mode==='pay'">
    <view class="card center"><text>待支付金额（示例）</text><text class="price big">¥29.90</text><text>真实支付尚未接入</text></view>
    <view class="card"><view v-for="x in ['微信支付','支付宝支付','银行卡支付']" :key="x" class="line"><text>{{x}}</text><HomeButton aria-label="选择支付方式" @click="message('支付渠道尚未接入')">○</HomeButton></view></view>
    <view class="bottom"><HomeButton class="outline" @click="go('result')">查看状态示意</HomeButton><HomeButton class="primary" @click="message('支付未接入，未发起交易')">确认支付</HomeButton></view>
   </template>
   <template v-else-if="mode==='result'">
    <view class="card center result"><text class="result-icon">!</text><text class="strong">支付状态待核验</text><text>预览未发起真实支付，也未创建订单</text><HomeButton class="outline" @click="go('orders')">查看订单示例</HomeButton><HomeButton class="primary" @click="home">返回首页</HomeButton></view>
   </template>
   <template v-else-if="mode==='orders'">
    <scroll-view scroll-x class="filters"><HomeButton v-for="f in filters" :key="f" :class="{active:filter===f}" @click="filter=f">{{f}}</HomeButton></scroll-view>
    <HomeButton v-for="(o,i) in visibleOrders" :key="o" class="card order-card" @click="go('order')"><view class="line"><text>优选示例店铺</text><text class="price">{{['待付款','待发货','待收货'][i%3]}}</text></view><view class="item"><image :src="demoApple" mode="aspectFill"/><view><text class="strong">{{o}}</text><text>示意商品 · 1 件</text><text class="price">¥29.90</text></view></view><view class="order-actions"><HomeButton class="outline" @click.stop="go('after')">申请售后</HomeButton><HomeButton class="primary" @click.stop="message('订单操作尚未接入')">订单操作</HomeButton></view></HomeButton>
   </template>
   <template v-else-if="mode==='order'">
    <view class="status"><text class="strong">订单状态待核验</text><text>此为订单详情布局示意</text></view>
    <view class="card"><text class="strong">物流信息</text><text>实际订单及物流信息尚未接入</text></view>
    <view class="card"><text class="strong">收货信息</text><text>登录并授权后显示</text></view>
    <view class="card"><text class="strong">商品信息</text><view class="item"><image :src="demoApple" mode="aspectFill"/><view><text class="strong">红富士苹果</text><text>示例规格</text><text class="price">¥29.90 × 1</text></view></view><view class="line"><text>订单编号</text><text>示例编号</text></view><view class="line"><text>支付方式</text><text>待核验</text></view></view>
    <view class="bottom"><HomeButton class="outline" @click="go('after')">申请售后</HomeButton><HomeButton class="primary" @click="message('订单状态尚未接入')">订单操作</HomeButton></view>
   </template>
   <template v-else>
    <view class="card"><view class="item"><image :src="demoApple" mode="aspectFill"/><view><text class="strong">红富士苹果</text><text>示例商品，非真实订单</text></view></view></view>
    <view class="card"><text class="strong">售后类型</text><view class="choices"><HomeButton v-for="t in ['仅退款','退货退款','换货']" :key="t" :class="{selected:type===t}" @click="type=t">{{type===t?'●':'○'}}　{{t}}</HomeButton></view><text class="strong">问题原因</text><HomeButton class="line" @click="message('售后规则尚未接入')">{{reason||'请选择原因'}}　›</HomeButton><textarea v-model="description" maxlength="200" placeholder="填写问题描述（选填）"/><text>{{description.length}} / 200</text></view>
    <view class="bottom"><HomeButton class="primary" @click="message('售后服务尚未接入，申请未提交')">提交预览</HomeButton></view>
   </template>
  </scroll-view>
 </view>
</template>
<script setup>
import {computed,ref} from 'vue'
import {onLoad} from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { assetUrl } from '../utils/assets.js'
const props=defineProps({mode:{type:String,required:true}})
const demoApple=assetUrl('static/demo/apple.jpg')
const titles={confirm:'确认订单',pay:'支付订单',result:'支付结果',orders:'我的订单',order:'订单详情',after:'申请售后'}
const filters=['全部','待付款','待发货','待收货','待评价','退款/售后'],filter=ref('全部'),type=ref('仅退款'),reason=ref(''),description=ref('')
const allOrders=['红富士苹果','柔软睡眠枕','日常办公鼠标']
const visibleOrders=computed(()=>filter.value==='全部'?allOrders:filter.value==='退款/售后'?allOrders.slice(0,1):allOrders.slice(0,2))
onLoad(q=>{if(q?.from==='cart'){} })
function go(k){uni.navigateTo({url:'/pages/'+k+'/index'})}
function back(){uni.navigateBack({fail:home})}
function home(){uni.reLaunch({url:'/pages/home/index'})}
function message(title){uni.showToast({title,icon:'none'})}
</script>
<style scoped>
.page{height:100vh;background:#f7f6f5}.nav{height:56px;background:var(--brand);color:white;display:flex;align-items:center;justify-content:space-between;padding:0 8px;font-size:18px;font-weight:700}.nav button{width:48px;height:48px;display:grid;place-items:center}.body{height:calc(100vh - 56px);padding:12px;box-sizing:border-box}.demo-note{padding:10px;border-radius:8px;background:#fff4ed;color:#8b3c27;font-size:13px;margin-bottom:10px}.card{padding:12px;background:white;border-radius:10px;margin-bottom:10px}.strong{font-weight:700}.card>text{display:block;margin:5px 0;color:#595959}.item{display:flex;align-items:center;gap:10px;padding:10px 0}.item image{width:80px;height:80px;border-radius:7px}.item view{display:flex;flex-direction:column;gap:5px}.price{color:var(--brand);font-size:17px;font-weight:700}.line{display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:48px;border-bottom:1px solid #eee}.line input{flex:1;text-align:right;min-height:44px}.bottom{position:fixed;bottom:0;left:0;right:0;background:white;padding:8px 12px calc(8px + env(safe-area-inset-bottom,0px));display:flex;align-items:center;justify-content:space-between;gap:8px}.primary,.outline{min-height:48px;padding:0 16px;border-radius:24px;display:flex;align-items:center;justify-content:center}.primary{background:var(--brand);color:white}.outline{border:1px solid var(--brand);color:var(--brand)}.center{min-height:50vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;text-align:center}.big{font-size:30px}.result-icon{display:grid;place-items:center;width:64px;height:64px;border-radius:50%;background:#fff0d6;color:#935c00;font-size:36px}.filters{white-space:nowrap;background:white;margin-bottom:10px}.filters button{min-height:48px;padding:0 10px}.filters .active{color:var(--brand);border-bottom:2px solid var(--brand)}.order-card{width:100%;text-align:left}.order-actions,.choices{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}.status{padding:20px;color:white;background:linear-gradient(120deg,#a71916,#e95039);border-radius:10px;margin-bottom:10px;display:flex;flex-direction:column;gap:8px}.choices{justify-content:flex-start;margin:8px 0}.choices button{min-height:48px;padding:0 10px;border-radius:20px;background:#f7f6f5}.choices .selected{color:var(--brand);background:#fff0ea}textarea{width:100%;min-height:100px;padding:10px;background:#f7f6f5;box-sizing:border-box}.order-card .item view{flex:1;min-width:0}
</style>
