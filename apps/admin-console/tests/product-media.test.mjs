import test from 'node:test';
import assert from 'node:assert/strict';
import {hydrateMedia,serializeMedia,moveImage,emptyMedia} from '../src/product-media.mjs';
const a='catalog-images/'+'a'.repeat(32)+'.png',b='catalog-images/'+'b'.repeat(32)+'.jpg';
const skus=[{sku_code:'A'},{sku_code:'B'}];
const media={cover_key:a,gallery:[{object_key:a,alt_text:'Front'},{object_key:b,alt_text:null}],detail:[],sku_images:[{sku_code:'B',object_key:b}]};
test('legacy omit and explicit empty are distinct',()=>{
 assert.deepEqual(serializeMedia(hydrateMedia({},skus)),{});
 assert.deepEqual(serializeMedia({mediaForm:emptyMedia(),skus}),{media:{cover_key:null,gallery:[],detail:[],sku_images:[]}});
});
test('roundtrip, reorder and SKU rename retain correct key',()=>{
 const f=hydrateMedia({media},skus);
 assert.deepEqual(serializeMedia(f),{media});
 f.skus[1].sku_code='NEW-B';f.mediaForm.gallery=moveImage(f.mediaForm.gallery,1,-1);
 const out=serializeMedia(f).media;assert.equal(out.sku_images[0].sku_code,'NEW-B');assert.equal(out.gallery[0].object_key,b);
});
test('invalid and duplicate media fail closed',()=>{
 assert.throws(()=>hydrateMedia({media:{...media,sku_images:[{sku_code:'UNKNOWN',object_key:b}]}},skus),/关联不完整/);
 const f=hydrateMedia({media},skus);f.mediaForm.gallery.push({object_key:a,alt_text:''});
 assert.throws(()=>serializeMedia(f),/重复/);
 f.mediaForm.gallery=[];f.mediaForm.cover_key='https://example.org/a.jpg';assert.throws(()=>serializeMedia(f),/主图/);
});
