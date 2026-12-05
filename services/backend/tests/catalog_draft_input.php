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
echo "Catalog draft input: $count assertions passed (validation only)\n";
