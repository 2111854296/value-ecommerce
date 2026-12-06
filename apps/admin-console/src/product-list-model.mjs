// Keep identifiers, exact decimals and integer counts as strings.
export const filterFields=[['keyword','商品关键词',200,'商品编号 / SPU / 名称'],['merchant_public_id','商家公开编号',36,'精确编号'],['category_id','商家分类编号',20,'精确编号'],['platform_category_id','平台分类编号',20,'精确编号'],['brand_id','品牌编号',20,'精确编号'],['status','商品状态',3,'原始状态数字 0–255'],['review_status','审核原状态',24,'精确状态代码']];
export const cleanFilters=values=>Object.fromEntries(filterFields.flatMap(([key])=>{const v=String(values[key]??'').trim();return v===''?[]:[[key,v]];}));
export function catalogQuery(page,size,filters){return new URLSearchParams({page:String(page),page_size:String(size),...cleanFilters(filters)}).toString();}
export const displayValue=v=>v===null||v===undefined||v===''?'—':String(v);
export const priceRange=(min,max)=>min==null||max==null?'无SKU价格':min===max?min:min+' – '+max;
export const stockValue=v=>v==null?'未登记':String(v);
const digits=v=>typeof v==='string'&&/^[0-9]+$/.test(v);
const price=v=>typeof v==='string'&&/^[0-9]+\.[0-9]{2}$/.test(v);
export function validExpandedRow(r){
 if(!r||typeof r.id!=='string'||!digits(r.sku_count)||!digits(r.inventory_row_count)||!digits(r.inventory_sku_count))return false;
 if(r.sku_count==='0'?(r.catalog_price_min!==null||r.catalog_price_max!==null):(!price(r.catalog_price_min)||!price(r.catalog_price_max)))return false;
 return r.inventory_row_count==='0'?r.recorded_stock_quantity===null&&r.recorded_reserved_quantity===null:digits(r.recorded_stock_quantity)&&digits(r.recorded_reserved_quantity);
}
