<template>
  <view class="screen">
    <view class="top">
      <HomeButton class="top-icon" aria-label="返回首页" @click="goHome"><HomeIcon name="next" /></HomeButton>
      <text class="top-title">{{ title }}</text>
      <HomeButton v-if="mode === 'mall'" class="top-icon" aria-label="购物车" @click="go('cart')"><HomeIcon name="cart" /></HomeButton>
      <view v-else class="top-icon" />
    </view>
    <scroll-view scroll-y class="page-scroll">
      <template v-if="mode === 'mall'">
        <view class="search"><HomeIcon name="search" /><input v-model="keyword" placeholder="搜索商品、品牌、店铺" confirm-type="search" @confirm="go('search',keyword)" /><HomeButton class="search-button" @click="go('search',keyword)">搜索</HomeButton></view>
        <scroll-view scroll-x class="categories"><HomeButton v-for="c in cats" :key="c" :class="{ chosen: category === c }" @click="selectCategory(c)">{{ c }}</HomeButton></scroll-view>
        <view class="hero"><text class="hero-title">品质好物 优选商城</text><text>商品信息以正式目录为准</text><HomeButton @click="go('search')">搜索商品 ›</HomeButton></view>
        <HomeButton class="category-link" @click="go('category')">全部分类 ›</HomeButton><view class="heading"><text>热门推荐</text><text class="muted">服务端商品目录</text></view>
        <view v-if="catalogLoading" class="empty-state">正在读取正式商品目录…</view>
        <view v-else-if="catalogError" class="empty-state"><text>{{catalogError}}</text><HomeButton class="outline" @click="refreshCatalog">重试</HomeButton></view>
        <view v-else-if="!mallProducts.length" class="empty-state">当前暂无可展示的正式商品。</view>
        <ProductRows v-else :items="mallProducts" @choose="openProduct" />
      </template>
      <template v-else-if="mode === 'video'">
        <scroll-view scroll-x class="categories"><HomeButton v-for="c in ['推荐','好物带货','生活妙招','美食探店','更多']" :key="c" :class="{ chosen: category === c }" @click="category = c">{{ c }}</HomeButton></scroll-view>
        <view class="empty-state"><HomeIcon name="video"/><text>视频服务尚未接入</text><text class="muted">正式视频与商品关联数据接入后会显示在这里。</text></view>
      </template>
      <template v-else-if="mode === 'tasks'">
        <view class="task-hero"><text class="hero-title">每日任务</text><text>完成任务获得贡献值</text><text class="muted">任务和奖励状态以服务端核验为准</text></view>
        <view class="segmented"><HomeButton :class="{chosen: taskTab==='待完成'}" @click="taskTab='待完成'">待完成</HomeButton><HomeButton :class="{chosen: taskTab==='已完成'}" @click="taskTab='已完成'">已完成</HomeButton></view>
        <view v-for="(t,i) in taskList" :key="t" class="task-row"><view class="task-icon">{{ ['✓','▶','⌕','♡'][i] }}</view><view class="task-copy"><text class="pname">{{ t }}</text><text class="muted">{{ ['登录后完成每日签到','观看指定视频内容','浏览推荐商品页面','关注感兴趣的店铺'][i] }}</text></view><HomeButton class="red-button" @click="toast('任务服务尚未接入')">{{ taskTab==='待完成'?'去完成':'查看' }}</HomeButton></view>
      </template>
      <template v-else>
        <view class="profile"><view class="avatar"><HomeIcon name="user-white" /></view><view class="profile-copy"><text class="pname">{{ authLoggedIn ? '消费者账号已登录' : '登录后享受更多服务' }}</text><text>{{ authMessage }}</text></view><HomeButton class="outline" @click="authLoggedIn ? logout() : goAccount()">{{ authLoggedIn ? '退出登录' : '注册 / 登录' }}</HomeButton></view>
        <view class="account-cards"><HomeButton @click="openAccountFeature('我的贡献值')"><HomeIcon name="coin" /><text>我的贡献值</text><text class="muted">服务尚未接入</text></HomeButton><HomeButton @click="openAccountFeature('可用代金券')"><HomeIcon name="ticket" /><text>可用代金券</text><text class="muted">服务尚未接入</text></HomeButton></view>
        <view class="panel"><view class="heading"><text>我的订单</text></view><view class="orders"><HomeButton class="orders-link" @click="goOrders"><HomeIcon name="bag" /><text>{{ authLoggedIn ? '查看本人订单' : '登录后查看本人订单' }}</text><HomeIcon name="next" /></HomeButton></view></view>
        <view class="panel"><HomeButton v-for="o in ['个人资料','设置','我的收藏','浏览记录','收货地址','客服中心','帮助与反馈']" :key="o" class="list-row" @click="openMineItem(o)"><text>{{ o }}</text><HomeIcon name="next" /></HomeButton></view>
      </template>
    </scroll-view>
    <view class="tab-region"><view class="tabs"><HomeButton v-for="tab in tabs" :key="tab.label" :class="['tab',{current:tab.key===mode}]" @click="select(tab)"><HomeIcon :name="tab.icon" /><text>{{ tab.label }}</text></HomeButton></view></view>
  </view>
</template>
<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import ProductRows from './ProductRows.vue'
import { consumerApi } from '../api/consumer.js'
import { clearConsumerToken, getConsumerToken, isConsumerApiConfigured } from '../api/client.js'
const props=defineProps({mode:{type:String,required:true}})
const titles={mall:'商城',video:'视频',tasks:'任务',mine:'我的'}
const title=computed(()=>titles[props.mode])
const cats=['全部分类','食品生鲜','日用百货','数码家电','服饰鞋包']
const category=ref(props.mode==='video'?'推荐':cats[0]),keyword=ref(''),taskTab=ref('待完成')
const authLoggedIn=ref(false)
const authMessage=ref('账户、订单和收藏需登录查看。')
const mallProducts=ref([]),catalogLoading=ref(false),catalogError=ref('')
const taskList=computed(()=>taskTab.value==='待完成'?['每日签到','观看短视频','浏览商品','关注店铺']:['暂无已完成任务'])
const tabs=[{label:'首页',key:'home',icon:'home'},{label:'商城',key:'mall',icon:'bag-muted'},{label:'视频',key:'video',icon:'video-muted'},{label:'任务',key:'tasks',icon:'task-muted'},{label:'我的',key:'mine',icon:'user-muted'}]
function goHome(){uni.reLaunch({url:'/pages/home/index'})}
function go(target,value=''){
  const routes={search:'/pages/search/index',category:'/pages/category/index',detail:'/pages/detail/index',cart:'/pages/cart/index'}
  const url=routes[target]
  if(!url){uni.navigateTo({url:'/pages/unavailable/index?title='+encodeURIComponent(value||'功能预览')});return}
  const param=target==='detail'?'id':'q'
  uni.navigateTo({url:url+(value?'?'+param+'='+encodeURIComponent(value):'')})
}
async function refreshCatalog(){
  catalogLoading.value=true;catalogError.value=''
  try{
    const result=await consumerApi.products.list({page:1,page_size:12,...(category.value!==cats[0]?{category:category.value}:{})})
    if(!Array.isArray(result?.items))throw new Error('目录响应格式待确认。')
    mallProducts.value=result.items.map(item=>{
      if(!item||typeof item.name!=='string')return null
      const id=item.id==null?'':String(item.id).trim()
      return id?{...item,id}:null
    }).filter(Boolean)
  }catch(error){catalogError.value=error?.status===404?'正式商品目录接口尚未开放，等待 A 线确认公开规则。':error?.message||'商品服务暂不可用。';mallProducts.value=[]}
  finally{catalogLoading.value=false}
}
function selectCategory(value){category.value=value;if(props.mode==='mall')refreshCatalog()}
function openProduct(item){const id=item?.id==null?'':String(item.id).trim();if(id)go('detail',id)}
function select(tab){if(tab.key==='home'){goHome();return}uni.redirectTo({url:'/pages/'+tab.key+'/index'})}
function goAccount(){uni.navigateTo({url:'/pages/account/index'})}
function goOrders(){if(!authLoggedIn.value){goAccount();return}uni.navigateTo({url:'/pages/orders/index'})}
function openAccountFeature(label){if(!authLoggedIn.value){goAccount();return}toast(label+'服务尚未接入')}
async function refreshAuth(){
  if(!getConsumerToken()){
    authLoggedIn.value=false
    authMessage.value=isConsumerApiConfigured()?'账户、订单和收藏需登录查看。':'消费者 API 地址尚未配置。'
    return
  }
  try{
    await consumerApi.auth.me()
    authLoggedIn.value=true
    authMessage.value='身份已由消费者服务确认。'
  }catch(error){
    authLoggedIn.value=false
    authMessage.value=error?.message||'登录状态无法确认，请重新登录。'
  }
}
async function logout(){
  try{
    await consumerApi.auth.logout()
    authMessage.value='已退出登录。'
  }catch(error){
    authMessage.value='本机登录状态已清除；服务器未确认退出，请留意服务状态。'
  }finally{
    clearConsumerToken()
    authLoggedIn.value=false
  }
}
function openMineItem(label){
  if((label==='个人资料'||label==='收货地址')&&!authLoggedIn.value){goAccount();return}
  const routes={'个人资料':'/pages/profile/index','设置':'/pages/settings/index','客服中心':'/pages/support/index','收货地址':'/pages/addresses/index'}
  if(routes[label]){uni.navigateTo({url:routes[label]});return}
  toast(label+'服务尚未接入')
}
function toast(message){uni.showToast({title:message,icon:'none'})}
onLoad((query)=>{if(query?.q) keyword.value=query.q})
onShow(() => { if (props.mode === 'mine') refreshAuth();if(props.mode==='mall')refreshCatalog() })
</script>
<style scoped>
.screen{min-height:100vh;background:#f7f6f5;padding-bottom:calc(64px + env(safe-area-inset-bottom,0px))}
.top{height:56px;display:flex;align-items:center;justify-content:space-between;padding:0 10px;color:#fff;background:var(--brand)}
.top-title{font-size:18px;font-weight:700}.top-icon{width:48px;height:48px;display:grid;place-items:center}
.page-scroll{height:calc(100vh - 120px);padding:12px;box-sizing:border-box}
.search{display:flex;align-items:center;gap:8px;background:#fff;border-radius:28px;padding-left:12px;margin-bottom:12px}
.search input{flex:1;min-width:0;min-height:48px;font-size:16px}.search-button,.red-button{min-height:48px;padding:0 14px;border-radius:24px;color:#fff;background:var(--brand);display:flex;align-items:center}
.categories{white-space:nowrap;margin:4px 0 12px}.categories button{display:inline-flex;min-height:48px;align-items:center;padding:0 12px;color:#595959}.categories .chosen,.segmented .chosen{color:var(--brand);font-weight:700;border-bottom:2px solid var(--brand)}
.hero,.task-hero{padding:20px;border-radius:14px;color:#fff;background:linear-gradient(120deg,#a71916,#ed7548);display:flex;flex-direction:column;gap:8px}
.hero-title{font-size:24px;font-weight:750}.hero button{align-self:flex-start;padding:8px 14px;background:#fff0bd;color:#8d271b;border-radius:24px}
.heading{display:flex;align-items:center;justify-content:space-between;padding:16px 2px;font-size:18px;font-weight:700}
.muted{color:#595959;font-size:13px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.product{background:#fff;border-radius:10px;overflow:hidden;text-align:left;padding-bottom:8px}
.product image{width:100%;aspect-ratio:1;display:block}.pname{font-size:15px;font-weight:650;display:block;padding:6px}.product .muted,.product .price{display:block;padding:2px 6px}.price{color:var(--brand);font-size:18px;font-weight:750}
.video-card,.panel,.task-row,.account-cards{background:#fff;border-radius:12px;margin-bottom:12px;overflow:hidden}
.empty-state{min-height:45vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:18px;text-align:center;color:#595959;background:#fff;border-radius:12px}
.video-poster{height:auto;aspect-ratio:16/9;display:grid;place-content:center;justify-items:center;color:#fff;background:linear-gradient(140deg,#8d281e,#f0ad80);position:relative}.poster-1{background:linear-gradient(140deg,#876445,#d9ab72)}.poster-2{background:linear-gradient(140deg,#8b697e,#e7c5cd)}.duration{position:absolute;right:10px;bottom:8px}
.video-info{display:flex;align-items:center;gap:8px;padding:8px}.video-info image{width:44px;height:44px;border-radius:6px}.video-info>view{flex:1;min-width:0}.outline{border:1px solid var(--brand);border-radius:22px;color:var(--brand);padding:8px 10px;min-height:40px}
.task-hero{min-height:130px;justify-content:center}.task-hero .muted{color:#fff}.segmented{display:grid;grid-template-columns:1fr 1fr;background:#fff;margin:12px 0;border-radius:24px}.segmented button{min-height:48px}.task-row{display:flex;align-items:center;gap:10px;padding:10px}.task-icon{width:40px;height:40px;display:grid;place-items:center;border-radius:10px;background:#fff0e8;color:var(--brand);font-size:22px}.task-copy{flex:1;min-width:0}.task-copy .muted{display:block}.profile{display:flex;align-items:center;gap:10px;padding:18px 12px;color:#fff;background:linear-gradient(120deg,#a71916,#e95039);border-radius:12px}.avatar{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;background:#ffffff44}.profile-copy{flex:1;min-width:0}.profile-copy text{display:block}.account-cards{display:grid;grid-template-columns:1fr 1fr;padding:12px}.account-cards button{display:grid;grid-template-columns:28px 1fr;align-items:center;text-align:left;gap:4px;min-height:60px}.account-cards .muted{grid-column:2}
.panel{padding:4px 12px}.orders{display:block}.orders-link{display:flex;width:100%;min-height:54px;align-items:center;gap:10px;text-align:left}.orders-link .home-icon:last-child{width:14px;height:14px;margin-left:auto}.list-row{display:flex;width:100%;min-height:52px;align-items:center;justify-content:space-between;border-bottom:1px solid #eee}
.tab-region{position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid #e4e0de;padding-bottom:env(safe-area-inset-bottom,0px)}.tabs{display:grid;max-width:600px;margin:auto;grid-template-columns:repeat(5,1fr)}.tab{min-height:56px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;font-size:12px;color:#595959}.tab.current{color:var(--brand);font-weight:700}
@media(max-width:360px){.page-scroll{padding:10px}.product .muted{font-size:12px}}
</style>
