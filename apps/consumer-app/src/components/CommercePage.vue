<template>
  <view class="commerce">
    <view class="bar">
      <HomeButton class="bar-action" aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <view v-if="mode==='search'" class="search"><HomeIcon name="search"/><input v-model="query" placeholder="搜索商品、品牌、店铺" confirm-type="search" @confirm="loadProducts"/><HomeButton @click="loadProducts">搜索</HomeButton></view>
      <text v-else class="bar-title">{{titles[mode]}}</text>
      <view class="bar-action" />
    </view>
    <scroll-view scroll-y class="content">
      <template v-if="mode==='category'">
        <view class="category-layout"><scroll-view scroll-y class="side"><HomeButton v-for="c in cats" :key="c" :class="{active:cat===c}" @click="cat=c">{{c}}</HomeButton></scroll-view>
          <view class="category-items"><text class="category-heading">{{cat}}</text>
            <view v-if="catalogLoading" class="catalog-state">正在读取正式商品目录…</view>
            <view v-else-if="catalogError" class="catalog-state"><text>{{catalogError}}</text><HomeButton class="primary-button" @click="loadProducts">重试</HomeButton></view>
            <view v-else-if="!products.length" class="catalog-state">当前没有可展示的正式商品。</view>
            <ProductRows v-else :items="products" @choose="detail" />
          </view>
        </view>
      </template>
      <template v-else-if="mode==='search'">
        <view class="searched">{{searched?'“'+searched+'” 的商品':'商品目录'}}</view>
        <view v-if="catalogLoading" class="catalog-state">正在搜索正式商品目录…</view>
        <view v-else-if="catalogError" class="catalog-state"><text>{{catalogError}}</text><HomeButton class="primary-button" @click="loadProducts">重试</HomeButton></view>
        <view v-else-if="!products.length" class="catalog-state">没有找到可展示的正式商品。</view>
        <ProductRows v-else :items="products" @choose="detail" />
      </template>
      <template v-else-if="mode==='detail'">
        <view v-if="catalogLoading" class="catalog-state">正在读取商品详情…</view>
        <view v-else-if="catalogError || !product" class="catalog-state"><text>{{catalogError||'商品详情暂不可用。'}}</text><HomeButton class="primary-button" @click="loadProduct">重试</HomeButton></view>
        <template v-else><view class="gallery"><image v-if="product.cover_url" :src="product.cover_url" mode="aspectFill"/><view v-else class="detail-placeholder"><HomeIcon name="bag"/></view></view>
          <view class="panel price-panel"><text v-if="product.display_price" class="price">{{product.display_price}}</text><text class="product-name">{{product.name}}</text><text class="muted">{{product.summary||product.category_name||'商品说明待接口提供'}}</text></view>
          <view class="panel"><text class="heading">商品信息</text><text class="muted">仅展示商品目录服务返回的信息。</text></view>
        </template>
      </template>
      <view v-else class="empty"><HomeIcon name="cart"/><text>购物车服务尚未接入</text><text class="muted">接入正式商品目录和购物车 API 后可在此查看。</text><HomeButton class="primary-button" @click="home">返回首页</HomeButton></view>
    </scroll-view>
  </view>
</template>
<script setup>
import { ref, watch } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import ProductRows from './ProductRows.vue'
import { consumerApi } from '../api/consumer.js'

const props=defineProps({mode:{type:String,required:true}})
const titles={category:'商品分类',search:'搜索结果',detail:'商品详情',cart:'购物车'}
const cats=['推荐分类','食品生鲜','日用清洁','数码产品','家居家纺','服饰鞋包','运动户外','母婴用品','更多分类']
const cat=ref(cats[0]),query=ref(''),searched=ref(''),products=ref([]),product=ref(null),productId=ref(''),catalogLoading=ref(false),catalogError=ref('')
function errorMessage(error){return error?.status===404?'正式商品目录接口尚未开放，等待 A 线确认公开规则。':error?.message||'商品服务暂不可用。'}
function normalizeProduct(item){if(!item||typeof item.name!=='string')return null;const id=item.id==null?'':String(item.id).trim();return id?{...item,id}:null}
async function loadProducts(){catalogLoading.value=true;catalogError.value='';try{const result=await consumerApi.products.list({page:1,page_size:20,...(query.value.trim()?{keyword:query.value.trim()}:{}),...(props.mode==='category'&&cat.value!==cats[0]?{category:cat.value}:{})});if(!Array.isArray(result?.items))throw new Error('目录响应格式待确认。');products.value=result.items.map(normalizeProduct).filter(Boolean);searched.value=query.value.trim()}catch(error){products.value=[];catalogError.value=errorMessage(error)}finally{catalogLoading.value=false}}
async function loadProduct(){if(!productId.value){catalogError.value='缺少商品编号。';return}catalogLoading.value=true;catalogError.value='';try{const result=await consumerApi.products.detail(productId.value);const record=result?.record&&typeof result.record==='object'?result.record:result;const normalized=normalizeProduct(record);if(!normalized)throw new Error('商品详情响应格式待确认。');product.value=normalized}catch(error){product.value=null;catalogError.value=errorMessage(error)}finally{catalogLoading.value=false}}
onLoad(q=>{if(q?.q)query.value=q.q;if(q?.id!=null)productId.value=String(q.id);if(props.mode==='detail')loadProduct();else if(['category','search'].includes(props.mode))loadProducts()})
watch(cat,()=>{if(props.mode==='category')loadProducts()})
function detail(item){const id=item?.id==null?'':String(item.id).trim();if(id)uni.navigateTo({url:'/pages/detail/index?id='+encodeURIComponent(id)})}
function back(){uni.navigateBack({fail:home})}
function home(){uni.reLaunch({url:'/pages/home/index'})}
</script>
<style scoped>
.commerce{height:100vh;background:#f7f6f5}.bar{height:56px;background:var(--brand);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 8px}.bar-action{width:48px;height:48px;display:grid;place-items:center;flex:none}.bar-title{font-weight:700;font-size:18px}.search{height:42px;flex:1;border-radius:24px;background:white;color:#222;display:flex;align-items:center;gap:6px;padding-left:10px}.search input{min-width:0;flex:1;font-size:16px}.search button{height:40px;border-radius:24px;background:var(--brand);color:white;padding:0 12px}.content{height:calc(100vh - 56px);padding:12px;box-sizing:border-box}.category-layout{display:grid;grid-template-columns:minmax(84px,28%) 1fr;gap:10px;min-height:calc(100vh - 80px)}.side{background:#f0efed}.side button{display:flex;align-items:center;min-height:48px;width:100%;padding:6px;font-size:14px}.side .active{background:#fff;color:var(--brand);border-left:3px solid var(--brand);font-weight:700}.category-items{background:#fff;border-radius:10px;padding:10px;min-width:0}.category-heading,.heading{font-size:17px;font-weight:700}.searched{padding:8px 2px;color:#595959}.catalog-state{min-height:160px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:16px;text-align:center;color:#595959;background:#fff;border-radius:10px}.gallery{overflow:hidden;background:white;border-radius:10px}.gallery image,.detail-placeholder{display:block;width:100%;aspect-ratio:1}.detail-placeholder{display:grid;place-items:center;color:#c5221f;background:#fff2ed}.panel{background:white;border-radius:10px;padding:12px;margin:10px 0}.price-panel{display:flex;flex-direction:column;gap:7px}.price{color:var(--brand);font-size:22px;font-weight:750}.muted{font-size:13px;color:#595959}.product-name{font-size:16px;font-weight:700}.empty{min-height:55vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;color:#595959}.primary-button{display:flex;align-items:center;justify-content:center;min-height:48px;border-radius:24px;padding:0 16px;background:var(--brand);color:white}
</style>
