import test from 'node:test';
import assert from 'node:assert/strict';
import {cleanFilters,catalogQuery,priceRange,stockValue,validExpandedRow} from '../src/product-list-model.mjs';
test('filters preserve literal search and exact identifiers',()=>{
 const filters=cleanFilters({keyword:' %_ ',status:'0',brand_id:'18446744073709551615',unknown:'x',category_id:''});
 assert.deepEqual(filters,{keyword:'%_',brand_id:'18446744073709551615',status:'0'});
 const q=new URLSearchParams(catalogQuery(2,20,filters));
 assert.equal(q.get('keyword'),'%_');assert.equal(q.get('status'),'0');assert.equal(q.get('brand_id'),'18446744073709551615');assert.equal(q.get('page'),'2');assert.equal(q.get('page_size'),'20');
});
test('exact money and unknown stock are distinct from zero',()=>{
 assert.equal(priceRange('0.01','999999999999.99'),'0.01 – 999999999999.99');assert.equal(priceRange('12.50','12.50'),'12.50');assert.equal(priceRange(null,null),'无SKU价格');
 assert.equal(stockValue(null),'未登记');assert.equal(stockValue('0'),'0');
 const row={id:'101',sku_count:'2',catalog_price_min:'0.01',catalog_price_max:'999999999999.99',inventory_row_count:'1',inventory_sku_count:'1',recorded_stock_quantity:'0',recorded_reserved_quantity:'0'};
 assert.equal(validExpandedRow(row),true);assert.equal(validExpandedRow({...row,recorded_stock_quantity:0}),false);assert.equal(validExpandedRow({...row,catalog_price_max:999999999999.99}),false);
 assert.equal(validExpandedRow({...row,sku_count:'0',catalog_price_min:null,catalog_price_max:null,inventory_row_count:'0',inventory_sku_count:'0',recorded_stock_quantity:null,recorded_reserved_quantity:null}),true);
});
