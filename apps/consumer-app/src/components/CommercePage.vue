<template>
  <view class="commerce">
    <view class="bar">
      <HomeButton class="bar-action" aria-label="返回" @click="back"><HomeIcon name="next" /></HomeButton>
      <view v-if="mode==='search'" class="search"><HomeIcon name="search" /><input v-model="query" placeholder="搜索商品、品牌、店铺" confirm-type="search" /><HomeButton @click="searched=query.trim()">搜索</HomeButton></view>
      <text v-else class="bar-title">{{ titles[mode] }}</text>
      <HomeButton v-if="mode==='detail'" class="bar-action" aria-label="购物车" @click="go('cart')"><HomeIcon name="cart" /></HomeButton>
      <HomeButton v-else class="bar-action" aria-label="首页" @click="home"><HomeIcon name="home" /></HomeButton>
    </view>
    <scroll-view scroll-y class="content">
      <template v-if="mode==='category'">
        <view class="category-layout">
          <scroll-view scroll-y class="side">
            <HomeButton v-for="c in cats" :key="c" :class="{active:cat===c}" @click="cat=c">{{ c }}</HomeButton>
          </scroll-view>
          <view class="category-items">
            <text class="category-heading">{{ cat }}</text>
            <view class="category-grid">
              <HomeButton v-for="c in categoryTiles" :key="c" class="category-tile" @click="go('search',c)">
                <HomeIcon :name="c==='数码家电'?'grid':'bag'" /><text>{{ c }}</text>
              </HomeButton>
            </view>
            <view class="heading">精选商品</view>
            <ProductRows :items="products" @choose="detail" />
          </view>
        </view>
      </template>
      <template v-else-if="mode==='search'">
        <view class="searched">“{{ searched || query || '推荐商品' }}” · 示例结果</view>
        <view class="sort"><HomeButton v-for="s in ['综合','销量','价格']" :key="s" :class="{active:sort===s}" @click="sort=s">{{s}}</HomeButton><HomeButton class="filter" @click="sort='筛选'">筛选</HomeButton></view>
        <ProductRows :items="products" @choose="detail" @cart="addCart" />
      </template>
      <template v-else-if="mode==='detail'">
        <view class="gallery"><image :src="product.image" mode="aspectFill" /><text>商品图片示意 · 1/3</text></view>
        <view class="panel price-panel"><text class="price">¥{{product.price}}</text><text class="sample">演示价格</text><text class="product-name">{{product.name}}</text><text class="muted">{{product.description}}</text></view>
        <view class="panel"><view class="info-row"><text>商品规格</text><HomeButton class="muted" @click="sku='标准装'">{{sku}}　›</HomeButton></view><view class="info-row"><text>配送说明</text><text class="muted">实际信息以商品服务为准</text></view></view>
        <view class="panel"><text class="heading">商品详情</text><text class="muted">商品图文介绍待接入。此页面为交互预览，不代表实际库存、资质或配送承诺。</text></view>
        <view class="bottom-actions"><HomeButton class="secondary-button" @click="addCart()">加入购物车</HomeButton><HomeButton class="primary-button" @click="toast('下单服务尚未接入')">立即购买</HomeButton></view>
      </template>
      <template v-else>
        <view class="sample-banner">购物车商品为本地演示内容</view>
        <view v-if="cartItems.length" class="panel">
          <view class="shop"><HomeButton class="check" :aria-label="allSelected?'取消全选':'全选'" @click="allSelected=!allSelected">{{allSelected?'✓':'○'}}</HomeButton><text>优选示例店铺</text><text class="muted">店铺信息示意</text></view>
          <view v-for="p in cartItems" :key="p.name" class="cart-row">
            <HomeButton class="check" :aria-label="'选择'+p.name" @click="p.selected=!p.selected">{{p.selected?'✓':'○'}}</HomeButton>
            <image :src="p.image" mode="aspectFill" />
            <view class="cart-copy"><text class="product-name">{{p.name}}</text><text class="muted">{{p.description}}</text><text class="price">¥{{p.price}}</text></view>
            <view class="qty"><HomeButton aria-label="减少数量" @click="p.qty=Math.max(1,p.qty-1)">−</HomeButton><text>{{p.qty}}</text><HomeButton aria-label="增加数量" @click="p.qty++">＋</HomeButton></view>
          </view>
        </view>
        <view v-else class="empty"><HomeIcon name="cart" /><text>购物车还是空的</text><HomeButton class="primary-button" @click="go('search','苹果')">去逛逛</HomeButton></view>
        <view class="cart-footer"><HomeButton class="check" @click="allSelected=!allSelected">{{allSelected?'✓':'○'}}</HomeButton><text>全选</text><view class="total">合计 <text>演示金额</text></view><HomeButton class="primary-button" @click="go('confirm')">提交订单</HomeButton></view>
      </template>
    </scroll-view>
  </view>
</template>
<script setup>
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import HomeButton from './HomeButton.vue'
import HomeIcon from './HomeIcon.vue'
import ProductRows from './ProductRows.vue'
import { assetUrl } from '../utils/assets.js'
const props=defineProps({mode:{type:String,required:true}})
const titles={category:'商品分类',search:'搜索结果',detail:'商品详情',cart:'购物车'}
const products=[
{name:'红富士苹果',description:'新鲜脆甜 · 5 斤装',price:'29.90',image:assetUrl('static/demo/apple.jpg')},
{name:'舒适睡眠枕',description:'居家用品 · 单只装',price:'39.90',image:assetUrl('static/demo/pillow.jpg')},
{name:'便携无线鼠标',description:'日常办公 · 单只装',price:'49.90',image:assetUrl('static/demo/mouse.jpg')},
]
const cats=['推荐分类','食品生鲜','日用清洁','数码产品','家居家纺','服饰鞋包','运动户外','母婴用品','更多分类']
const categoryTiles=['水果生鲜','蔬菜菌菇','肉禽蛋品','粮油调味','日用百货','数码家电','家居家纺','服饰鞋包']
const cat=ref(cats[0]),query=ref(''),searched=ref(''),sort=ref('综合'),sku=ref('标准装')
const productName=ref('红富士苹果')
const product=computed(()=>products.find(p=>p.name===productName.value)||products[0])
const cartItems=ref([{...products[0],qty:1,selected:true},{...products[1],qty:1,selected:true}])
const allSelected=ref(true)
onLoad(q=>{if(q?.q){query.value=q.q;searched.value=q.q}if(q?.name)productName.value=q.name})
function go(key,value=''){uni.navigateTo({url:'/pages/'+key+'/index'+(value?'?q='+encodeURIComponent(value):'')})}
function detail(p){productName.value=p.name;uni.navigateTo({url:'/pages/detail/index?name='+encodeURIComponent(p.name)})}
function addCart(){uni.showToast({title:'已加入演示购物车',icon:'none'})}
function back(){uni.navigateBack({fail:home})}
function home(){uni.reLaunch({url:'/pages/home/index'})}
function toast(t){uni.showToast({title:t,icon:'none'})}
</script>
<style scoped>
.commerce{height:100vh;background:#f7f6f5}.bar{height:56px;background:var(--brand);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 8px}.bar-action{width:48px;height:48px;display:grid;place-items:center}.bar-title{font-weight:700;font-size:18px}.search{height:42px;flex:1;border-radius:24px;background:white;color:#222;display:flex;align-items:center;gap:6px;padding-left:10px}.search input{min-width:0;flex:1;font-size:16px}.search button{height:40px;border-radius:24px;background:var(--brand);color:white;padding:0 12px}.content{height:calc(100vh - 56px);padding:12px;box-sizing:border-box}.panel,.sample-banner{background:white;border-radius:10px;padding:12px;margin-bottom:10px}.sample-banner{color:#8b3c27;background:#fff4ed}.category-layout{display:grid;grid-template-columns:minmax(84px,28%) 1fr;gap:10px;min-height:calc(100vh - 80px)}.side{background:#f0efed}.side button{display:flex;align-items:center;min-height:48px;width:100%;padding:6px;font-size:14px}.side .active{background:#fff;color:var(--brand);border-left:3px solid var(--brand);font-weight:700}.category-items{background:#fff;border-radius:10px;padding:10px;min-width:0}.category-heading,.heading{font-size:17px;font-weight:700}.category-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:12px 0}.category-tile{min-height:78px;background:#fff8f3;border-radius:8px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;font-size:13px}.searched{padding:8px 2px;color:#595959}.sort{display:flex;justify-content:space-around;background:#fff;border-radius:8px;margin-bottom:10px}.sort button{min-height:48px;padding:0 8px}.sort .active{color:var(--brand);border-bottom:2px solid var(--brand)}.sort .filter{margin-left:auto}.gallery{position:relative;background:white;border-radius:10px;overflow:hidden}.gallery image{display:block;width:100%;aspect-ratio:1}.gallery text{position:absolute;bottom:10px;right:10px;color:white;background:#2229;padding:5px 8px;border-radius:12px}.price-panel{display:flex;flex-direction:column;gap:7px}.price{color:var(--brand);font-size:22px;font-weight:750}.sample,.muted{font-size:13px;color:#595959}.product-name{font-size:16px;font-weight:700}.info-row{display:flex;justify-content:space-between;align-items:center;min-height:48px;gap:8px}.bottom-actions{position:fixed;bottom:0;left:0;right:0;display:flex;gap:8px;padding:8px 12px calc(8px + env(safe-area-inset-bottom,0px));background:white}.secondary-button,.primary-button{display:flex;align-items:center;justify-content:center;min-height:48px;border-radius:24px;padding:0 16px}.secondary-button{border:1px solid var(--brand);color:var(--brand)}.primary-button{background:var(--brand);color:white}.bottom-actions>*{flex:1}.cart-row{display:flex;align-items:center;gap:7px;padding:10px 0;border-bottom:1px solid #eee}.check{width:42px;height:48px;color:var(--brand);font-size:19px}.cart-row image{width:72px;height:72px;border-radius:6px;flex:none}.cart-copy{flex:1;min-width:0}.qty{display:flex;align-items:center;gap:4px}.qty button{width:32px;height:40px;background:#f7f6f5}.shop{display:flex;align-items:center;gap:6px;min-height:48px}.shop .muted{margin-left:auto}.empty{min-height:55vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;color:#595959}.cart-footer{position:fixed;bottom:0;left:0;right:0;background:white;display:flex;align-items:center;gap:6px;padding:6px 10px calc(6px + env(safe-area-inset-bottom,0px))}.total{margin-left:auto;font-size:13px}.total text{display:block;color:var(--brand);font-weight:700}.cart-footer .primary-button{padding:0 10px}
</style>
