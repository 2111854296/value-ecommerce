<?php
declare(strict_types=1);
require_once __DIR__.'/../src/app/CatalogDraftInput.php';
use app\CatalogDraftInput;

$count=0;
function check(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('catalog draft assertion failed');
    ++$count;
}
function parse(array $input): array {
    return CatalogDraftInput::parse(json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
function reject(array $input): void {
    rejectRaw(json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
function rejectRaw(string $input): void {
    try { CatalogDraftInput::parse($input); }
    catch (InvalidArgumentException $e) { check(str_starts_with($e->getMessage(), 'INVALID_CATALOG_DRAFT:')); return; }
    throw new RuntimeException('unexpected accepted catalog draft');
}
$base=[
    'merchant_public_id'=>'ci-shop-a','category_id'=>'101','platform_category_id'=>'703',
    'name'=>'测试商品','subtitle'=>'合成数据','unit_name'=>'件',
    'idempotency_key'=>'ci-catalog-draft-001',
    'skus'=>[
        ['sku_code'=>'DRAFT-A','spec_label'=>'红色 / 500g','price'=>'0.01','list_price'=>'999999999999.99'],
        ['sku_code'=>'DRAFT-B','spec_label'=>'蓝色 / 500g','price'=>'12.50'],
    ],
];
$p=parse($base);
check($p['name']==='测试商品');
check($p['skus'][0]['price']==='0.01' && $p['skus'][0]['list_price']==='999999999999.99');
check($p['skus'][1]['price']==='12.50' && $p['skus'][1]['list_price']===null);
check($p['product_id']===null && $p['expected_version']===null && $p['brand_id']===null);
$edit=$base+['product_id'=>'18446744073709551615','expected_version'=>'1','draft_id'=>'12','brand_id'=>'51'];
$edit['skus'][0]['id']='201';
check(parse($edit)['skus'][0]['id']==='201');
check(parse($edit)['product_id']==='18446744073709551615');
foreach (['status','review_status','merchant_id','role','inventory','cost_price','cover_key','published_at','payment_status'] as $key) reject($base+[$key=>1]);
foreach ([12.5,12,'12','12.5','12.500','1e2','-0.01','+1.00','01.00','1000000000000.00',' 1.00','1.00 ',null] as $value) {
    $bad=$base; $bad['skus'][0]['price']=$value; reject($bad);
}
foreach (['0','01','-1','18446744073709551616',101,[],null] as $value) {
    $bad=$base; $bad['category_id']=$value; reject($bad);
}
foreach (['',str_repeat('字',201),'   ','<script>','bad'."\0",' 商品'] as $name) {
    $bad=$base; $bad['name']=$name; reject($bad);
}
foreach (['merchant_public_id','category_id','platform_category_id','name','idempotency_key','skus'] as $key) {
    $bad=$base; unset($bad[$key]); reject($bad);
}
foreach (['status','cost_price','inventory','merchant_id','image_key'] as $key) {
    $bad=$base; $bad['skus'][0][$key]=1; reject($bad);
}
$bad=$base; $bad['skus'][1]['sku_code']='draft-a'; reject($bad);
$bad=$base; $bad['skus'][0]['id']='201'; reject($bad);
$bad=$edit; $bad['skus'][1]['id']='201'; reject($bad);
$bad=$base; $bad['skus']=[]; reject($bad);
$bad=$base; $bad['skus']=array_fill(0,101,$base['skus'][0]); reject($bad);
check(parse($base+['product_id'=>'101'])['product_id']==='101');
reject($base+['draft_id'=>'1']);
reject($base+['draft_id'=>null]);
check(parse($base+['draft_id'=>'1','expected_version'=>'1'])['draft_id']==='1');
reject($base+['expected_version'=>'1']);
reject($base+['product_id'=>null,'expected_version'=>null]);
rejectRaw('[]'); rejectRaw('null'); rejectRaw('{'); rejectRaw(str_repeat(' ',65537));
$max=$base; $max['name']=str_repeat('字',200); check(parse($max)['name']===$max['name']);
// Extension is opt-in; old request hashes and normalized shape are unchanged.
check(!array_key_exists('attributes',parse($base)));
$attrs=['spu_code'=>'SPU-001','barcode'=>'0012345678905','search_keywords'=>'苹果 水果','manufacturer_name'=>'合成生产商','origin_country_code'=>'CN','warranty_summary'=>'合成保障摘要','parameters'=>[['parameter_name'=>'净含量','parameter_value'=>'500g'],['parameter_name'=>'储存方式','parameter_value'=>'阴凉处']]];
$normalized=parse($base+['attributes'=>$attrs])['attributes'];
// PHP strict array equality includes key order. Check every value/type and
// separately require stable normalized order for the idempotency hash.
check(count($normalized)===count($attrs));
foreach ($attrs as $key=>$value) check(array_key_exists($key,$normalized)&&$normalized[$key]===$value);
check(array_keys($normalized)===['spu_code','barcode','search_keywords','manufacturer_name','warranty_summary','origin_country_code','parameters']);
check(parse($base+['attributes'=>array_reverse($attrs,true)])['attributes']===$normalized);
foreach ([null,[],1,'bad'] as $v) reject($base+['attributes'=>$v]);
foreach (['cost_price','status','review_status','cover_key','merchant_id','inventory','description_html'] as $key) reject($base+['attributes'=>[$key=>'x']]);
foreach (['cn','CHN','1A',' CN',1] as $v) reject($base+['attributes'=>['origin_country_code'=>$v]]);
foreach (['spu_code'=>65,'barcode'=>65,'search_keywords'=>501,'manufacturer_name'=>161,'warranty_summary'=>501] as $key=>$n) {
    reject($base+['attributes'=>[$key=>str_repeat('字',$n)]]);
    reject($base+['attributes'=>[$key=>'<script>']]);
}
foreach ([null,1,'bad',array_fill(0,51,['parameter_name'=>'x','parameter_value'=>'y']),[['parameter_name'=>'x']], [['parameter_name'=>'x','parameter_value'=>'y','id'=>1]], [['parameter_name'=>'x','parameter_value'=>1]], [['parameter_name'=>'x','parameter_value'=>'y'],['parameter_name'=>'X','parameter_value'=>'z']], [['parameter_name'=>'净含量','parameter_value'=>'a'],['parameter_name'=>'净含量','parameter_value'=>'b']], [['parameter_name'=>str_repeat('字',121),'parameter_value'=>'x']], [['parameter_name'=>'x','parameter_value'=>str_repeat('字',501)]]] as $v) reject($base+['attributes'=>['parameters'=>$v]]);
$empty=parse($base+['attributes'=>(object)[]]);check($empty['attributes']['parameters']===[]&&$empty['attributes']['spu_code']===null);
// Draft-local specifications, full SKU coverage and exact unsigned integer strings.
check(!array_key_exists('specifications',parse($base)));
$spec=['options'=>[
    ['option_name'=>'颜色','values'=>['红','蓝']],
    ['option_name'=>'容量','values'=>['500g','1kg']],
], 'sku_details'=>[
    ['sku_code'=>'DRAFT-A','barcode'=>'00123','weight_grams'=>'500','length_mm'=>'4294967295','width_mm'=>'0','height_mm'=>null,'selections'=>[['option_name'=>'颜色','value_label'=>'红'],['option_name'=>'容量','value_label'=>'500g']]],
    ['sku_code'=>'DRAFT-B','selections'=>[['option_name'=>'颜色','value_label'=>'蓝'],['option_name'=>'容量','value_label'=>'500g']]],
]];
$parsed=parse($base+['specifications'=>$spec])['specifications'];
check($parsed['options']===$spec['options']);
check($parsed['sku_details'][0]===$spec['sku_details'][0]);
check($parsed['sku_details'][1]['barcode']===null&&$parsed['sku_details'][1]['weight_grams']===null);
$reverse=$spec;$reverse['sku_details']=array_reverse($reverse['sku_details']);$reverse['sku_details'][1]['selections']=array_reverse($reverse['sku_details'][1]['selections']);
check(parse($base+['specifications'=>$reverse])['specifications']===$parsed);
foreach ([null,[],1,'bad'] as $v) reject($base+['specifications'=>$v]);
foreach (['weight_grams','length_mm','width_mm','height_mm'] as $field) {
    foreach ([0,1.5,'-1','01','4294967296','1e3','1.0',' 1'] as $v) {
        $bad=$spec;$bad['sku_details'][0][$field]=$v;reject($base+['specifications'=>$bad]);
    }
}
$bad=$spec;$bad['sku_details'][0]['barcode']=123;reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][0]['barcode']=str_repeat('x',65);reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][0]['image_key']='fake.jpg';reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][0]['selections'][0]['option_value_id']='1';reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][0]['selections'][0]['value_label']='绿';reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][0]['selections'][1]=$bad['sku_details'][0]['selections'][0];reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][1]['selections']=$bad['sku_details'][0]['selections'];reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][1]['sku_code']='OTHER-SKU';reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['sku_details'][1]['sku_code']='DRAFT-A';reject($base+['specifications'=>$bad]);
$bad=$spec;array_pop($bad['sku_details']);reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options'][1]['option_name']='颜色';reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options'][0]['values']=['Red','red'];reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options'][0]['values']=[];reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options'][0]['values']=array_fill(0,51,'x');reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options']=array_fill(0,9,$spec['options'][0]);reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options'][0]['option_name']=str_repeat('字',101);reject($base+['specifications'=>$bad]);
$bad=$spec;$bad['options'][0]['values'][0]=str_repeat('字',121);reject($base+['specifications'=>$bad]);
$plain=['options'=>[],'sku_details'=>[['sku_code'=>'DRAFT-A','selections'=>[]],['sku_code'=>'DRAFT-B','selections'=>[]]]];
check(parse($base+['specifications'=>$plain])['specifications']['options']===[]);
// Catalog media is optional, but once provided all four sections are explicit.
check(!array_key_exists('media',parse($base)));
$media=['cover_key'=>'demo-products/apple.jpg','gallery'=>[['object_key'=>'demo-products/orange.jpg','alt_text'=>'正面'],['object_key'=>'demo-products/apple.jpg','alt_text'=>null]],'detail'=>[['object_key'=>'demo-products/apple.jpg','alt_text'=>'细节']],'sku_images'=>[['sku_code'=>'DRAFT-A','object_key'=>'demo-products/apple.jpg'],['sku_code'=>'DRAFT-B','object_key'=>'demo-products/orange.jpg']]];
check(parse($base+['media'=>$media])['media']===$media);
$reverse=$media;$reverse['sku_images']=array_reverse($reverse['sku_images']);check(parse($base+['media'=>$reverse])['media']===$media);
$reverse=$media;$reverse['gallery']=array_reverse($reverse['gallery']);check(parse($base+['media'=>$reverse])['media']['gallery']===$reverse['gallery']);
$empty=['cover_key'=>null,'gallery'=>[],'detail'=>[],'sku_images'=>[]];check(parse($base+['media'=>$empty])['media']===$empty);
foreach ([null,[],1,'bad'] as $v) reject($base+['media'=>$v]);
foreach (array_keys($media) as $field) {$bad=$media;unset($bad[$field]);reject($base+['media'=>$bad]);}
foreach (['https://evil.example/a.jpg','/demo-products/apple.jpg','demo-products/../apple.jpg','demo-products/%2e%2e.jpg','demo-products/apple.jpg?x=1','demo-products/APPLE.jpg','demo-products/apple.svg','data:image/jpeg;base64,x','demo-products/'.str_repeat('a',81).'.jpg',1] as $key) {
    $bad=$media;$bad['cover_key']=$key;reject($base+['media'=>$bad]);
}
$bad=$media;$bad['gallery'][]=$bad['gallery'][0];reject($base+['media'=>$bad]);
$bad=$media;$bad['gallery']=array_fill(0,21,$media['gallery'][0]);reject($base+['media'=>$bad]);
$bad=$media;$bad['detail']=array_fill(0,51,$media['detail'][0]);reject($base+['media'=>$bad]);
$bad=$media;$bad['gallery'][0]['alt_text']='<img>';reject($base+['media'=>$bad]);
$bad=$media;$bad['gallery'][0]['alt_text']=str_repeat('字',256);reject($base+['media'=>$bad]);
$bad=$media;$bad['gallery'][0]['id']='1';reject($base+['media'=>$bad]);
$bad=$media;$bad['sku_images'][0]['sku_code']='OTHER';reject($base+['media'=>$bad]);
$bad=$media;$bad['sku_images'][0]['sku_code']='DRAFT-B';reject($base+['media'=>$bad]);
$bad=$media;$bad['sku_images'][0]['object_key']=null;reject($base+['media'=>$bad]);
$bad=$media;$bad['upload_url']='https://example.com';reject($base+['media'=>$bad]);
$uploaded='catalog-images/'.str_repeat('a',32).'.png';
$next=$media;$next['cover_key']=$uploaded;$next['gallery'][0]['object_key']=$uploaded;
check(parse($base+['media'=>$next])['media']===$next);
foreach (['catalog-images/../x.png','catalog-images/'.str_repeat('a',31).'.png','catalog-images/'.str_repeat('A',32).'.png','catalog-images/'.str_repeat('a',32).'.svg','catalog-images/'.str_repeat('a',32).'.jpg?x=1'] as $key) {
    $bad=$media;$bad['cover_key']=$key;reject($base+['media'=>$bad]);
}
echo "Catalog draft input: $count assertions passed (validation only)\n";
