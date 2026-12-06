<?php
/** @esco-module: approval stamps by company and union. Admin/Mod edit; only Admin delete. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/overnight_common.php';
$error='';
try {
    if(($_SERVER['REQUEST_METHOD']??'')==='POST') {
        verify_csrf();
        $action=(string)($_POST['action']??'');
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
        if($action==='save') {
            $kind=ov_input('kind',16);$person=ov_input('person_name',120);
            $companyId=(int)($_POST['company_id']??0);
            if(!in_array($kind,['company','union'],true)||$person==='')throw new RuntimeException(t('ov_required'));
            $companyName='';$companyLink=null;
            if($kind==='company') {
                if($companyId<1)throw new RuntimeException(t('ov_select_stamp_company'));
                $q=$pdo->prepare('SELECT name FROM mg_companies WHERE id=?');$q->execute([$companyId]);
                $companyName=(string)($q->fetchColumn()?:'');
                if($companyName==='')throw new RuntimeException(t('ov_select_stamp_company'));
                $companyLink=$companyId;
            }
            $enabled=isset($_POST['is_active'])?1:0;
            if($id) {
                $q=$pdo->prepare('UPDATE mg_overnight_stamps SET kind=?,person_name=?,company_name=?,company_id=?,is_active=? WHERE id=?');
                $q->execute([$kind,$person,$companyName,$companyLink,$enabled,$id]);
                if(!$q->rowCount()){$check=$pdo->prepare('SELECT id FROM mg_overnight_stamps WHERE id=?');$check->execute([$id]);if(!$check->fetchColumn())throw new RuntimeException(t('not_found'));}
            }else{
                $q=$pdo->prepare('INSERT INTO mg_overnight_stamps(kind,person_name,company_name,company_id,is_active) VALUES(?,?,?,?,?)');
                $q->execute([$kind,$person,$companyName,$companyLink,$enabled]);
            }
        }elseif($action==='delete') {
            if(($admin['role']??'')!=='admin')throw new RuntimeException(t('access_denied'));
            if(!$id)throw new RuntimeException(t('invalid_data'));
            $q=$pdo->prepare('DELETE FROM mg_overnight_stamps WHERE id=?');$q->execute([$id]);
        }else throw new RuntimeException(t('invalid_data'));
        go_module('admin','overnight_stamps',['ok'=>1]);
    }
}catch(Throwable $ex){error_log('OV stamps: '.$ex->getMessage());$error=$ex instanceof PDOException?t('invalid_data'):$ex->getMessage();}
try {
    $companies=$pdo->query('SELECT id,name FROM mg_companies ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
    $stamps=$pdo->query('SELECT s.id,s.kind,s.person_name,s.company_name,s.company_id,s.is_active,c.name AS linked_company_name FROM mg_overnight_stamps s LEFT JOIN mg_companies c ON c.id=s.company_id ORDER BY FIELD(s.kind,\'company\',\'union\'),COALESCE(c.name,s.company_name),s.person_name,s.id')->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $ex){error_log('OV stamp tables: '.$ex->getMessage());http_response_code(503);exit(e(t('ov_setup_needed')));}
require __DIR__.'/_layout.php';admin_begin('ov_stamp_title','overnight_stamps');
?>
<link rel="stylesheet" href="<?=e(url('assets/overnight.css').'?v=0932')?>">
<div class="admin-content ov-page">
<?php if($error):?><div class="ov-error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if(isset($_GET['ok'])):?><div class="ov-ok" role="status"><?=e(t('ov_saved'))?></div><?php endif;?>
<?php foreach(['company','union'] as $kind):?>
<section class="admin-card ov-stamp-section">
 <div class="admin-actions"><div><h1><?=e(t('ov_stamp_'.$kind))?></h1><p class="muted"><?=e($kind==='company'?t('ov_stamp_company_tip'):t('ov_stamp_union_tip'))?></p></div>
 <button type="button" class="button-main ov-stamp-add" data-kind="<?=e($kind)?>">＋ <?=e(t('ov_new'))?></button></div>
 <div class="table-scroll"><table class="hrm-table"><thead><tr><?php if($kind==='company'):?><th><?=e(t('ov_company'))?></th><?php endif;?><th><?=e(t('ov_stamp_name'))?></th><th><?=e(t('status'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody>
 <?php $count=0;foreach($stamps as $s):if($s['kind']!==$kind)continue;$count++;?>
 <tr><?php if($kind==='company'):?><td><?=e($s['linked_company_name']?:$s['company_name'])?><?php if(!$s['company_id']):?><small class="ov-link-warning"><?=e(t('ov_legacy_stamp_unlinked'))?></small><?php endif;?></td><?php endif;?><td><?=e($s['person_name'])?></td><td><?=e((int)$s['is_active']?t('enabled'):t('disabled'))?></td><td><button class="ov-edit-stamp" type="button" data-id="<?=(int)$s['id']?>"><?=e(t('edit'))?></button></td></tr>
 <?php endforeach;if(!$count):?><tr><td colspan="<?=$kind==='company'?4:3?>" class="muted"><?=e(t('ov_no_requests'))?></td></tr><?php endif;?></tbody></table></div>
</section>
<?php endforeach;?></div>
<dialog class="ov-dialog ov-small" id="ovStampDialog" aria-labelledby="ovStampTitle">
<form id="ovStampForm" method="post" action="<?=e(module_url('admin','overnight_stamps'))?>">
 <?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0"><input type="hidden" name="kind" value="company">
 <h2 id="ovStampTitle"><?=e(t('ov_stamp_title'))?></h2>
 <label><?=e(t('ov_stamp_name'))?><input name="person_name" maxlength="120" required placeholder="太郎 / ザップ"></label>
 <label id="ovStampCompanyWrap"><?=e(t('ov_company'))?>
   <select id="ovStampCompanyId" name="company_id"><option value="0"><?=e(t('ov_select_stamp_company'))?></option>
   <?php foreach($companies as $c):?><option value="<?=(int)$c['id']?>"><?=e($c['name'])?></option><?php endforeach;?></select>
 </label>
 <label class="ov-inline"><input type="checkbox" name="is_active" value="1" checked> <?=e(t('enabled'))?></label>
 <div class="ov-toolbar"><button class="ov-button" type="submit"><?=e(t('save'))?></button><button class="ov-button ov-secondary" type="button" id="ovCancelStamp"><?=e(t('cancel'))?></button></div>
</form>
<?php if(($admin['role']??'')==='admin'):?>
<form id="ovDeleteStamp" method="post" action="<?=e(module_url('admin','overnight_stamps'))?>" hidden>
 <?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="0"><button class="ov-danger" type="submit"><?=e(t('delete'))?></button>
</form>
<?php endif;?></dialog>
<script type="application/json" id="ovStampData"><?=json_encode(array_column($stamps,null,'id'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>window.OV_STAMPS_UI={company:<?=json_encode(t('ov_stamp_company'),JSON_UNESCAPED_UNICODE)?>,union:<?=json_encode(t('ov_stamp_union'),JSON_UNESCAPED_UNICODE)?>,confirm:<?=json_encode(t('ov_delete_confirm'),JSON_UNESCAPED_UNICODE)?>};</script>
<script src="<?=e(url('assets/overnight-stamps.js').'?v=0919')?>" defer></script>
<?php admin_end(); ?>
