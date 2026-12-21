<template>
 <view class="page">
  <view class="nav"><HomeButton aria-label="返回" @click="back"><HomeIcon name="next"/></HomeButton><text>{{titles[mode]}}</text><HomeButton aria-label="首页" @click="home"><HomeIcon name="home"/></HomeButton></view>
  <scroll-view scroll-y class="body">
   <view v-if="!['orders','order'].includes(mode)" class="demo-note">界面演示 · 订单信息及金额均为示例</view>
   <template v-if="mode==='confirm'">
    <view class="card address"><text class="strong">收货信息</text><text>{{selectedAddressLabel}}</text><HomeButton @click="goAddresses">选择地址　›</HomeButton></view>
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
    <view v-if="!getConsumerToken()" class="card state-card"><text>登录后查看本人订单。</text><HomeButton class="primary" @click="goAccount">注册 / 登录</HomeButton></view>
    <view v-else-if="orderLoading" class="card state-card" role="status">正在读取本人订单…</view>
    <view v-else-if="orderError" class="card state-card" role="status"><text>{{orderError}}</text><HomeButton class="outline" @click="loadOrders">重试</HomeButton></view>
    <view v-else-if="!orders.length" class="card state-card">当前账号暂无订单。</view>
    <HomeButton v-else v-for="o in orders" :key="o.public_id" class="card order-card" @click="go('order',o.public_id)">
     <view class="line"><text>{{o.merchant_name}} · {{o.store_name}}</text><text class="order-status">{{o.status}}</text></view>
     <view class="line"><text>订单号</text><text>{{o.public_id}}</text></view>
     <view class="line"><text>{{o.item_count}} 件商品</text><text class="price">¥{{o.total_amount}}</text></view>
     <view class="line"><text>创建时间</text><text>{{o.created_at}}</text></view>
    </HomeButton>
   </template>
   <template v-else-if="mode==='order'">
    <view v-if="!getConsumerToken()" class="card state-card"><text>登录后查看本人订单。</text><HomeButton class="primary" @click="goAccount">注册 / 登录</HomeButton></view>
    <view v-else-if="orderLoading" class="card state-card" role="status">正在读取订单详情…</view>
    <view v-else-if="orderError" class="card state-card" role="status"><text>{{orderError}}</text><HomeButton class="outline" @click="loadOrder">重试</HomeButton></view>
    <template v-else-if="orderRecord">
     <view class="status"><text class="strong">{{orderRecord.status}}</text><text>订单号：{{orderRecord.public_id}}</text><text>{{orderRecord.merchant_name}} · {{orderRecord.store_name}}</text></view>
     <view class="card"><text class="strong">订单商品</text><view v-if="!orderItems.length" class="empty-items">订单暂无商品明细。</view><view v-for="(item,index) in orderItems" :key="index" class="order-item"><text class="strong">{{item.sku_name_snapshot}}</text><text>数量：{{item.quantity}}</text><text>下单单价：¥{{item.unit_price}}</text></view><view class="line"><text>订单金额</text><text class="price">¥{{orderRecord.total_amount}}</text></view><view class="line"><text>创建时间</text><text>{{orderRecord.created_at}}</text></view></view>
    </template>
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
import {onLoad,onShow} from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import { assetUrl } from '../utils/assets.js'
import { consumerApi } from '../api/consumer.js'
import { getConsumerToken } from '../api/client.js'
const props=defineProps({mode:{type:String,required:true}})
const demoApple=assetUrl('static/demo/apple.jpg')
const titles={confirm:'确认订单',pay:'支付订单',result:'支付结果',orders:'我的订单',order:'订单详情',after:'申请售后'}
const type=ref('仅退款'),reason=ref(''),description=ref('')
const orders=ref([]),orderRecord=ref(null),orderId=ref(''),orderLoading=ref(false),orderError=ref('')
const selectedAddress=ref(null)
const orderItems=computed(()=>Array.isArray(orderRecord.value?.items)?orderRecord.value.items:[])
const selectedAddressLabel=computed(()=>{
  const a=selectedAddress.value
  if(!a) return '请添加收货地址'
  return `${a.recipient_name} ${a.recipient_phone} · ${a.province_name}${a.city_name}${a.district_name}${a.street_address}`
})
onLoad(q=>{orderId.value=q?.id==null?'':String(q.id)})
function go(k,id=''){uni.navigateTo({url:'/pages/'+k+'/index'+(id?'?id='+encodeURIComponent(id):'')})}
function back(){uni.navigateBack({fail:home})}
function home(){uni.reLaunch({url:'/pages/home/index'})}
function message(title){uni.showToast({title,icon:'none'})}
function goAccount(){uni.navigateTo({url:'/pages/account/index'})}
function goAddresses(){
  if(!getConsumerToken()){goAccount();return}
  uni.navigateTo({url:'/pages/addresses/index?select=1'})
}
function readSelectedAddress(){
  try{
    const raw=typeof uni.getStorageSync==='function'?uni.getStorageSync('consumer_selected_address'):''
    if(!raw) return
    selectedAddress.value=typeof raw==='string'?JSON.parse(raw):raw
  }catch{ /* ignore malformed cache */ }
}
async function loadOrders(){
 if(!getConsumerToken()){orders.value=[];orderError.value='';return}
 orderLoading.value=true;orderError.value=''
 try{const result=await consumerApi.orders.list();if(!Array.isArray(result?.items))throw new Error('订单列表响应格式无法识别。');orders.value=result.items}
 catch(error){orders.value=[];orderError.value=error?.message||'暂时无法读取本人订单。'}
 finally{orderLoading.value=false}
}
async function loadOrder(){
 if(!getConsumerToken()){orderRecord.value=null;orderError.value='';return}
 if(!orderId.value){orderRecord.value=null;orderError.value='订单编号无效。';return}
 orderLoading.value=true;orderError.value=''
 try{const result=await consumerApi.orders.detail(orderId.value);if(!result?.record)throw new Error('订单详情响应格式无法识别。');orderRecord.value=result.record}
 catch(error){orderRecord.value=null;orderError.value=error?.message||'暂时无法读取订单详情。'}
 finally{orderLoading.value=false}
}
onShow(()=>{
 if(props.mode==='confirm') readSelectedAddress()
 if(props.mode==='orders')loadOrders()
 if(props.mode==='order')loadOrder()
})
</script>
<style scoped>
.page{height:100vh;background:#f7f6f5}.nav{height:56px;background:var(--brand);color:white;display:flex;align-items:center;justify-content:space-between;padding:0 8px;font-size:18px;font-weight:700}.nav button{width:48px;height:48px;display:grid;place-items:center}.body{height:calc(100vh - 56px);padding:12px;box-sizing:border-box}.demo-note{padding:10px;border-radius:8px;background:#fff4ed;color:#8b3c27;font-size:13px;margin-bottom:10px}.card{padding:12px;background:white;border-radius:10px;margin-bottom:10px}.strong{font-weight:700}.card>text{display:block;margin:5px 0;color:#595959}.item{display:flex;align-items:center;gap:10px;padding:10px 0}.item image{width:80px;height:80px;border-radius:7px}.item view{display:flex;flex-direction:column;gap:5px}.price{color:var(--brand);font-size:17px;font-weight:700}.line{display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:48px;border-bottom:1px solid #eee}.line input{flex:1;text-align:right;min-height:44px}.bottom{position:fixed;bottom:0;left:0;right:0;background:white;padding:8px 12px calc(8px + env(safe-area-inset-bottom,0px));display:flex;align-items:center;justify-content:space-between;gap:8px}.primary,.outline{min-height:48px;padding:0 16px;border-radius:24px;display:flex;align-items:center;justify-content:center}.primary{background:var(--brand);color:white}.outline{border:1px solid var(--brand);color:var(--brand)}.center{min-height:50vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;text-align:center}.big{font-size:30px}.result-icon{display:grid;place-items:center;width:64px;height:64px;border-radius:50%;background:#fff0d6;color:#935c00;font-size:36px}.filters{white-space:nowrap;background:white;margin-bottom:10px}.filters button{min-height:48px;padding:0 10px}.filters .active{color:var(--brand);border-bottom:2px solid var(--brand)}.order-card{width:100%;text-align:left}.order-actions,.choices{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}.status{padding:20px;color:white;background:linear-gradient(120deg,#a71916,#e95039);border-radius:10px;margin-bottom:10px;display:flex;flex-direction:column;gap:8px}.choices{justify-content:flex-start;margin:8px 0}.choices button{min-height:48px;padding:0 10px;border-radius:20px;background:#f7f6f5}.choices .selected{color:var(--brand);background:#fff0ea}textarea{width:100%;min-height:100px;padding:10px;background:#f7f6f5;box-sizing:border-box}.order-card .item view{flex:1;min-width:0}.state-card{display:flex;flex-direction:column;align-items:flex-start;gap:12px;min-height:104px;justify-content:center}.state-card button{align-self:flex-start}.order-card{padding:12px 14px}.order-status{padding:3px 8px;border-radius:14px;background:#fff0ea;color:var(--brand);font-size:12px}.order-item{display:flex;flex-direction:column;gap:6px;padding:10px 0;border-bottom:1px solid #eee;color:#595959}.empty-items{padding:14px 0;color:#777}
</style>
