<?php
declare(strict_types=1);
require __DIR__.'/_init.php';
must_superadmin();
require_once __DIR__.'/../lib/redelivery.php';

$pdo=db();
$section=(string)($redelivery_admin_section??'config');
if(!in_array($section,['config','stats','feedback'],true))$section='config';
$activeSlug=basename((string)($_SERVER['SCRIPT_NAME']??''),'.php');
if(!in_array($activeSlug,['redelivery_admin','redelivery_stats','redelivery_feedback'],true))$activeSlug='redelivery_admin';
$sectionTitle=t(match($section){'stats'=>'redelivery_stats_title','feedback'=>'redelivery_feedback_title',default=>'redelivery_config_title'});
$cfg=rd_config();$notice='';$error='';$ja=lang()==='ja';$apiQuota=[];

if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$action=(string)($_POST['action']??'');
 try{
  if($action==='settings'){
   $days=(int)($_POST['retention_days']??90);
   if(!in_array($days,[30,90,180,365],true))throw new RuntimeException('invalid_config');
   $pdo->prepare('UPDATE mg_redelivery_settings SET enabled=?,history_enabled=?,retention_days=? WHERE id=1')->execute([isset($_POST['enabled'])?1:0,isset($_POST['history_enabled'])?1:0,$days]);
   $notice='saved_admin';$cfg=rd_config();
  }elseif($action==='trackingapi'){
   if(isset($_POST['clear_trackingapi'])){$pdo->prepare('DELETE FROM mg_redelivery_integrations WHERE provider=?')->execute(['trackingapi_jp']);$notice='api_credentials_cleared';}
   else{$apiKey=trim((string)($_POST['trackingapi_key']??''));$secretKey=trim((string)($_POST['trackingapi_secret']??''));if($apiKey!==''||$secretKey!==''){if($apiKey===''||$secretKey===''||strlen($apiKey)>512||strlen($secretKey)>512)throw new RuntimeException('invalid_config');$encrypted=rd_encrypt(json_encode(['api_key'=>$apiKey,'secret_key'=>$secretKey],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),'TRACKINGAPIJP');$pdo->prepare('INSERT INTO mg_redelivery_integrations(provider,api_key_encrypted) VALUES(?,?) ON DUPLICATE KEY UPDATE api_key_encrypted=VALUES(api_key_encrypted)')->execute(['trackingapi_jp',$encrypted]);$notice='api_credentials_saved';}
    if(isset($_POST['test_api'])){$apiQuota=rd_trackingapi_test();$notice='api_test_ok';}}
  }elseif($action==='carrier'){
   $key=(string)($_POST['carrier_key']??'');$current=rd_carrier($key);if(!$current)throw new RuntimeException('invalid_config');
   $nv=trim((string)($_POST['name_vi']??''));$nj=trim((string)($_POST['name_ja']??''));$logo=trim((string)($_POST['logo_text']??''));$color=strtolower(trim((string)($_POST['brand_color']??'')));
   $official=trim((string)($_POST['official_url']??''));$tracking=trim((string)($_POST['tracking_url']??''));$gv=trim((string)($_POST['guide_vi']??''));$gj=trim((string)($_POST['guide_ja']??''));
   if(char_len($nv)<2||char_len($nv)>100||char_len($nj)<2||char_len($nj)>100||char_len($logo)<1||char_len($logo)>24||!preg_match('/^#[0-9a-f]{6}$/D',$color)||!rd_valid_official_url($key,$official)||!rd_valid_official_url($key,$tracking)||char_len($gv)>2000||char_len($gj)>2000)throw new RuntimeException('invalid_url');
   $pdo->prepare('UPDATE mg_redelivery_carriers SET name_vi=?,name_ja=?,logo_text=?,brand_color=?,official_url=?,tracking_url=?,branch_required=?,guide_vi=?,guide_ja=?,is_active=? WHERE carrier_key=?')->execute([$nv,$nj,$logo,$color,$official,$tracking,isset($_POST['branch_required'])?1:0,$gv,$gj,isset($_POST['is_active'])?1:0,$key]);$notice='saved_admin';
  }else throw new RuntimeException('invalid_config');
 }catch(Throwable $ex){
  if($ex instanceof PDOException)error_log('Redelivery admin: '.$ex->getMessage());
  $error=match($ex->getMessage()){'invalid_url'=>'invalid_url','api_auth_failed'=>'api_auth_failed','api_unavailable'=>'api_unavailable','api_not_configured'=>'api_not_configured','api_failed'=>'api_test_failed',default=>'invalid_config'};
 }
}

$cfg=rd_config();
$carriers=rd_carriers();
$stats=[];$byKey=[];$feedback=[];
if($section==='stats'){
 $stats=$pdo->query("SELECT carrier_key,COUNT(*) AS total,SUM(is_archived=0 AND LOWER(shipment_status) NOT IN ('delivered','completed','finished')) AS tracking,SUM(LOWER(shipment_status) IN ('delivered','completed','finished')) AS delivered FROM mg_redelivery_items GROUP BY carrier_key")->fetchAll(PDO::FETCH_ASSOC);
 foreach($stats as $row)$byKey[$row['carrier_key']]=$row;
}
if($section==='feedback')$feedback=$pdo->query('SELECT f.id,f.carrier_key,f.category,f.message,f.created_at,c.name_vi,c.name_ja FROM mg_redelivery_feedback f LEFT JOIN mg_redelivery_carriers c ON c.carrier_key=f.carrier_key ORDER BY f.created_at DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);

require __DIR__.'/_layout.php';
admin_begin($sectionTitle,$activeSlug);
?>

<div class="container-xl rd-admin">
 <section class="card mb-3"><div class="card-body">
 <header class="page-header"><div><h1 class="page-title"><?=e($sectionTitle)?></h1><p class="text-secondary"><?=e(rd_t('admin_desc'))?></p></div></header>
 <?php if($notice):?><div class="alert alert-success" role="status"><?=e(rd_t($notice))?></div><?php endif;?>
 <?php if($error):?><div class="alert alert-danger" role="alert"><?=e(rd_t($error))?></div><?php endif;?>
 <?php if($apiQuota):$quota=is_array($apiQuota['quota']??null)?$apiQuota['quota']:[];?><div class="alert alert-info" role="status"><?=e(rd_t('api_plan'))?>: <?=e((string)($apiQuota['planName']??$apiQuota['plan']??'—'))?><?php if($quota):?> · <?=e(rd_t('api_quota_used'))?> <?=e((string)($quota['used']??'—'))?> / <?=e((string)($quota['limit']??'—'))?> · <?=e(rd_t('api_quota_remaining'))?> <?=e((string)($quota['remaining']??'—'))?><?php if(!empty($quota['resetAt'])):?> · <?=e(rd_t('api_quota_reset'))?> <?=e((string)$quota['resetAt'])?><?php endif;?><?php endif;?></div><?php endif;?>
 <div class="alert alert-info"><?=e(rd_t('privacy_admin'))?></div>

 <?php if($section==='config'):?>
  <section class="card mb-3"><div class="card-header"><h2 class="card-title"><?=e(rd_t('trackingapi_settings'))?></h2></div><div class="card-body">
   <p><?=e(rd_t(rd_trackingapi_configured()?'api_credentials_configured':'api_credentials_missing'))?></p>
   <form method="post" class="row g-3 align-items-end"><?=csrf_field()?>
    <input type="hidden" name="action" value="trackingapi">
    <div class="col-12 col-lg-5"><label class="form-label" for="rdTrackingApiKey"><?=e(rd_t('trackingapi_key'))?></label><input class="form-control" id="rdTrackingApiKey" name="trackingapi_key" type="password" autocomplete="new-password" maxlength="512"><small class="form-hint"><?=e(rd_t('trackingapi_key_help'))?></small></div>
    <div class="col-12 col-lg-5"><label class="form-label" for="rdTrackingApiSecret"><?=e(rd_t('trackingapi_secret'))?></label><input class="form-control" id="rdTrackingApiSecret" name="trackingapi_secret" type="password" autocomplete="new-password" maxlength="512"><small class="form-hint"><?=e(rd_t('trackingapi_secret_help'))?></small></div>
    <div class="col-12 col-lg-2 d-flex flex-wrap gap-2"><button class="btn btn-primary" name="test_api" value="1" type="submit"><?=e(rd_t('save_test_api'))?></button><button class="btn btn-outline-danger" name="clear_trackingapi" value="1" type="submit" onclick="return confirm(<?=json_encode(rd_t('clear_api_confirm'),JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>)"><?=e(rd_t('clear_api_key'))?></button></div>
   </form>
  </div></section>
  <section class="card mb-3"><div class="card-header"><h2 class="card-title"><?=e(rd_t('module_enabled'))?></h2></div><div class="card-body"><form method="post" class="row g-3 align-items-center"><?=csrf_field()?>
   <input type="hidden" name="action" value="settings">
   <div class="col-12 col-md-4"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enabled" value="1" <?=$cfg['enabled']?'checked':''?>><span class="form-check-label"><?=e(rd_t('module_enabled'))?></span></label></div>
   <div class="col-12 col-md-4"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="history_enabled" value="1" <?=$cfg['history_enabled']?'checked':''?>><span class="form-check-label"><?=e(rd_t('history_enabled'))?></span></label></div>
   <div class="col-12 col-md-3"><label class="form-label" for="rdRetention"><?=e(rd_t('retention_days'))?></label><select id="rdRetention" name="retention_days" class="form-select"><?php foreach([30,90,180,365] as $day):?><option value="<?=$day?>" <?=(int)$cfg['retention_days']===$day?'selected':''?>><?=$day?></option><?php endforeach;?></select></div>
   <div class="col-12"><button class="btn btn-primary" type="submit"><?=e(rd_t('save'))?></button></div>
  </form></div></section>
  <?php foreach($carriers as $c):?><section class="card mb-3"><div class="card-header"><h2 class="card-title"><?=e($ja?$c['name_ja']:$c['name_vi'])?></h2></div><div class="card-body"><form method="post" class="row g-3"><?=csrf_field()?>
   <input type="hidden" name="action" value="carrier"><input type="hidden" name="carrier_key" value="<?=e($c['carrier_key'])?>">
   <div class="col-12"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?=$c['is_active']?'checked':''?>><span class="form-check-label"><?=e(rd_t('active'))?></span></label></div>
   <div class="col-12 col-md-4"><label class="form-label"><?=e(rd_t('name_vi'))?></label><input class="form-control" name="name_vi" maxlength="100" required value="<?=e($c['name_vi'])?>"></div>
   <div class="col-12 col-md-4"><label class="form-label"><?=e(rd_t('name_ja'))?></label><input class="form-control" name="name_ja" maxlength="100" required value="<?=e($c['name_ja'])?>"></div>
   <div class="col-8 col-md-2"><label class="form-label"><?=e(rd_t('logo_text'))?></label><input class="form-control" name="logo_text" maxlength="24" required value="<?=e($c['logo_text'])?>"></div>
   <div class="col-4 col-md-2"><label class="form-label"><?=e(rd_t('color'))?></label><input class="form-control form-control-color" type="color" name="brand_color" value="<?=e($c['brand_color'])?>"></div>
   <div class="col-12 col-md-6"><label class="form-label"><?=e(rd_t('official_url'))?></label><input class="form-control" type="url" name="official_url" maxlength="500" value="<?=e($c['official_url'])?>" required></div>
   <div class="col-12 col-md-6"><label class="form-label"><?=e(rd_t('tracking_url'))?></label><input class="form-control" type="url" name="tracking_url" maxlength="500" value="<?=e($c['tracking_url'])?>" required></div>
   <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="branch_required" value="1" <?=$c['branch_required']?'checked':''?>><span class="form-check-label"><?=e(rd_t('branch_required'))?></span></label></div>
   <div class="col-12 col-lg-6"><label class="form-label"><?=e(rd_t('guide_vi'))?></label><textarea class="form-control" name="guide_vi" rows="4" maxlength="2000"><?=e($c['guide_vi'])?></textarea></div>
   <div class="col-12 col-lg-6"><label class="form-label"><?=e(rd_t('guide_ja'))?></label><textarea class="form-control" name="guide_ja" rows="4" maxlength="2000"><?=e($c['guide_ja'])?></textarea></div>
   <div class="col-12"><button class="btn btn-primary" type="submit"><?=e(rd_t('save'))?></button></div>
  </form></div></section><?php endforeach;?>
 <?php elseif($section==='stats'):?>
  <section class="card mb-3"><div class="card-header"><h2 class="card-title"><?=e(rd_t('stats'))?></h2></div><div class="table-responsive"><table class="table table-vcenter"><thead><tr><th><?=e(rd_t('carrier'))?></th><th><?=e(rd_t('items_total'))?></th><th><?=e(rd_t('tracking_count'))?></th><th><?=e(rd_t('delivered_count'))?></th></tr></thead><tbody>
   <?php foreach($carriers as $c):$s=$byKey[$c['carrier_key']]??['total'=>0,'tracking'=>0,'delivered'=>0];?><tr><td><?=e($ja?$c['name_ja']:$c['name_vi'])?></td><td><?=e($s['total'])?></td><td><?=e($s['tracking'])?></td><td><?=e($s['delivered'])?></td></tr><?php endforeach;?>
  </tbody></table></div></section>
 <?php else:?>
  <section class="card mb-3"><div class="card-header"><h2 class="card-title"><?=e(rd_t('feedback'))?></h2></div><div class="table-responsive"><table class="table table-vcenter"><thead><tr><th><?=e(rd_t('carrier'))?></th><th><?=e($ja?'内容':'Nội dung')?></th><th><?=e($ja?'受付日時':'Thời gian')?></th></tr></thead><tbody>
   <?php foreach($feedback as $f):?><tr><td><?=e($ja?($f['name_ja']??'—'):($f['name_vi']??'—'))?></td><td class="text-wrap"><?=nl2br(e($f['message']))?></td><td><?=e($f['created_at'])?></td></tr><?php endforeach;?>
   <?php if(!$feedback):?><tr><td colspan="3" class="text-center text-secondary py-4"><?=e(rd_t('no_feedback'))?></td></tr><?php endif;?>
  </tbody></table></div></section>
 <?php endif;?>
 </div></section>
</div>
<?php admin_end(); ?>
