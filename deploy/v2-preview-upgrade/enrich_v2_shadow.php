<?php
// Only the dedicated origin runner's independent synthetic V2 candidate. Never the live schema.
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('RUNNER_NAME')!=='value-ecommerce-linux'||getenv('VALUE_DB_NAME')!=='value_ecommerce_preview_v2_candidate'||getenv('VALUE_DB_USER')!=='ve_v2_candidate_seed'||getenv('VALUE_DB_PORT')!=='18766')exit(1);
$catalog=json_decode((string)file_get_contents(__DIR__.'/fixtures/demo_catalog_v2.json'),true,512,JSON_THROW_ON_ERROR);
$assets=json_decode((string)file_get_contents($argv[1].'/SOURCES.json'),true,512,JSON_THROW_ON_ERROR);
function must(bool $v):void{if(!$v)throw new RuntimeException('Synthetic fixture verification failed');}
function q(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
must(count($catalog['groups'])===12&&count($assets)===10&&$assets===$catalog['photos']);
foreach($assets as $asset){$file=$argv[1].'/'.$asset['file'];$size=getimagesize($file);must($size!==false&&$size[0]===800&&$size[1]===800&&$size[2]===IMAGETYPE_JPEG&&hash_file('sha256',$file)===$asset['sha256']);}
$db=new PDO('mysql:host=127.0.0.1;port='.getenv('VALUE_DB_PORT').';dbname=value_ecommerce_preview_v2_candidate;charset=utf8mb4','ve_v2_candidate_seed',(string)getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
must($db->query('SELECT DATABASE()')->fetchColumn()==='value_ecommerce_preview_v2_candidate');
try{$db->query('SELECT COUNT(*) FROM value_ecommerce_preview.users');throw new RuntimeException('Candidate account can read live schema');}catch(PDOException $e){must(in_array($e->errorInfo[1]??0,[1044,1142],true));}
echo "Candidate account live schema access denied\n";
must((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()===143);
must((int)$db->query("SELECT COUNT(*) FROM users WHERE id BETWEEN 600001 AND 600240 AND public_id LIKE 'DEMO-U-%' AND display_name IS NULL")->fetchColumn()===240);
must((int)$db->query('SELECT COUNT(*) FROM platform_catalog_categories')->fetchColumn()===0);
$surnames=['林','陈','张','李','王','刘','周','吴','郑','孙','徐','何','罗','许','梁','宋','沈','谢','唐','韩','顾','叶','陆','邓'];
$given=['晓雯','明远','思涵','佳宁','泽宇','静怡','雨桐','文博','若琳','嘉诚'];
try{
$db->beginTransaction();
for($i=1;$i<=240;$i++){
 $name=$surnames[($i-1)%24].$given[intdiv($i-1,24)];
 must(q($db,'UPDATE users SET nickname=?,display_name=? WHERE id=? AND public_id=? AND display_name IS NULL',[$name,$name,600000+$i,sprintf('DEMO-U-%04d',$i)])->rowCount()===1);
}
$platform=function(array $node,?int $parent)use($db):int{
 q($db,"INSERT INTO platform_catalog_categories(parent_id,category_code,category_name,status) VALUES(?,?,?,'draft')",[$parent,$node['code'],$node['name']]);return (int)$db->lastInsertId();
};
$local=function(int $merchant,int $parent,string $name,string $code)use($db):int{
 q($db,'INSERT INTO product_categories(merchant_id,parent_id,name,category_code) VALUES(?,?,?,?)',[$merchant,$parent,$name,$code]);return (int)$db->lastInsertId();
};
foreach($catalog['groups'] as $g=>$group){
 $root=$platform($group,null);$leaves=[];
 foreach($group['children'] as $sub){
  $subId=$platform($sub,$root);
  foreach($sub['children'] as $leaf)$leaves[]=['node'=>$leaf,'id'=>$platform($leaf,$subId),'sub'=>$sub];
 }
 must(count($leaves)===5);
 foreach($group['shops'] as $shopIndex=>$shop){
  $i=$g*2+$shopIndex+1;$mid=600000+$i;
  must(q($db,'UPDATE merchants SET name=?,brand_name=? WHERE id=? AND public_id=?',[$shop,$shop,$mid,sprintf('DEMO-M-%04d',$i)])->rowCount()===1);
  for($j=1;$j<=2;$j++)must(q($db,'UPDATE stores SET name=? WHERE merchant_id=? AND id=?',[$shop.($j===1?'·中心店':'·社区店'),$mid,600000+($i-1)*2+$j])->rowCount()===1);
  $catId=(int)q($db,'SELECT id FROM product_categories WHERE merchant_id=? AND parent_id IS NULL',[$mid])->fetchColumn();
  must($catId>0);
  q($db,'UPDATE product_categories SET name=?,category_code=? WHERE merchant_id=? AND id=?',[$group['name'],$group['code'],$mid,$catId]);
  $subs=[];
  foreach($leaves as $j=>$leaf){
   $s=$leaf['sub'];$n=$leaf['node'];
   if(!isset($subs[$s['code']]))$subs[$s['code']]=$local($mid,$catId,$s['name'],$s['code']);
   $leafId=$local($mid,$subs[$s['code']],$n['name'],$n['code']);
   $pid=600000+($i-1)*5+$j+1;$title=$n['products'][$shopIndex];
   must(q($db,"UPDATE products SET name=?,summary=?,category_id=?,product_kind='physical' WHERE merchant_id=? AND id=?",[$title,$title.'（合成演示商品）',$leafId,$mid,$pid])->rowCount()===1);
   q($db,'INSERT INTO product_catalog_links(merchant_id,product_id,platform_category_id) VALUES(?,?,?)',[$mid,$pid,$leaf['id']]);
  }
 }
}
foreach($assets as $asset){
 $pid=(int)$asset['product_id'];$mid=(int)$asset['merchant_id'];$object='demo-products/'.$asset['file'];must($asset['source']==='AI-generated'&&$asset['object_key']===$object);
 must(q($db,'UPDATE products SET cover_key=? WHERE merchant_id=? AND id=? AND name=? AND cover_key IS NULL',[$object,$mid,$pid,$asset['title']])->rowCount()===1);
 q($db,"INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text) VALUES(?,?,'image',?,?)",[$mid,$pid,$object,$asset['title']]);
 must(q($db,'UPDATE product_skus SET image_key=? WHERE merchant_id=? AND product_id=? AND image_key IS NULL',[$object,$mid,$pid])->rowCount()===2);
}
must((int)$db->query('SELECT COUNT(*) FROM platform_catalog_categories')->fetchColumn()===96);
must((int)$db->query('SELECT COUNT(*) FROM platform_catalog_categories WHERE parent_id IS NULL')->fetchColumn()===12);
must((int)$db->query('SELECT COUNT(*) FROM platform_catalog_categories p JOIN platform_catalog_categories r ON p.parent_id=r.id WHERE r.parent_id IS NULL')->fetchColumn()===24);
must((int)$db->query('SELECT COUNT(*) FROM platform_catalog_categories p JOIN platform_catalog_categories s ON p.parent_id=s.id JOIN platform_catalog_categories r ON s.parent_id=r.id WHERE r.parent_id IS NULL')->fetchColumn()===60);
must((int)$db->query('SELECT COUNT(*) FROM product_catalog_links')->fetchColumn()===120);
must((int)$db->query('SELECT COUNT(*) FROM (SELECT platform_category_id,COUNT(*) n FROM product_catalog_links GROUP BY platform_category_id HAVING n=2) x')->fetchColumn()===60);
must((int)$db->query('SELECT COUNT(DISTINCT display_name) FROM users WHERE id BETWEEN 600001 AND 600240')->fetchColumn()===240);
must((int)$db->query('SELECT COUNT(*) FROM product_media')->fetchColumn()===10);
must((int)$db->query('SELECT COUNT(*) FROM product_skus WHERE image_key IS NOT NULL')->fetchColumn()===20);
foreach($assets as $asset){
 $object=$asset['object_key'];$pid=(int)$asset['product_id'];$mid=(int)$asset['merchant_id'];
 must((int)q($db,"SELECT COUNT(*) FROM products p JOIN product_media pm ON pm.merchant_id=p.merchant_id AND pm.product_id=p.id WHERE p.id=? AND p.merchant_id=? AND p.name=? AND p.cover_key=? AND pm.object_key=? AND pm.media_kind='image'",[$pid,$mid,$asset['title'],$object,$object])->fetchColumn()===1);
 must((int)q($db,'SELECT COUNT(*) FROM product_skus WHERE merchant_id=? AND product_id=? AND image_key=?',[$mid,$pid,$object])->fetchColumn()===2);
}
$db->commit();
echo "Demo catalog: 12 primary, 24 secondary, 60 leaf categories; all 60 leaves covered by 120 products; 240 fictional names, 24 merchants, 48 stores, 10 generated photo bindings, 20 SKU images\n";
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"Synthetic enrichment failed: ".$e->getMessage()."\n");exit(1);}
