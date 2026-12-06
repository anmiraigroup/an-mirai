<?php
/** @esco-module : 外泊届 member submissions. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/overnight_common.php';
require_once __DIR__.'/../lib/overnight_form.php';
menu_require_role('public');$who=ov_public_guard();$pdo=ov_db();$error='';
$requested=(int)($_GET['edit']??0);$editing=$requested>0?ov_request($requested):null;
if($editing && (int)$editing['user_id']!==(int)$who['id']){http_response_code(403);exit(e(t('access_denied')));}
if($editing && !ov_can_edit($editing,false)){$editing=null;$error=t('ov_locked');}
$employee=ov_employee((int)($who['employee_id']??0));
$draft=$editing?:['company_name'=>$employee['company_name']??'','employee_name'=>$employee['full_name']??($who['display_name']??$who['username']),
    'company_id'=>$employee['company_id']??0,'manager_name'=>$employee['manager_name']??'','arrival_japan'=>$employee['arrival_date']??'','reason_id'=>0,'place_id'=>0,'start_date'=>'','end_date'=>''];
if(isset($_GET['new'])&&!$editing&&(!$employee||(int)($employee['company_id']??0)<1||trim((string)($employee['full_name']??''))===''))$error=t('ov_profile_required');
try {
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$action=(string)($_POST['action']??'');$id=(int)($_POST['id']??0);
        if($action==='save'){
            if($id){$record=ov_request($id);if(!$record||(int)$record['user_id']!==(int)$who['id']||!ov_can_edit($record,false))throw new RuntimeException(t('ov_locked'));}
            $data=ov_form_values(false,(int)($who['employee_id']??0),$id);
            ov_save_request($data,(int)$who['id'],$id,false);go_module('public','overnight',['ok'=>1]);
        }
        if($action==='delete'){
            $record=ov_request($id);if(!$record||(int)$record['user_id']!==(int)$who['id']||!ov_can_edit($record,false))throw new RuntimeException(t('ov_locked'));
            $pdo->prepare('DELETE FROM mg_overnight_requests WHERE id=?')->execute([$id]);go_module('public','overnight',['ok'=>1]);
        }
        throw new RuntimeException(t('invalid_data'));
    }
}catch(Throwable $ex){error_log('Overnight member: '.$ex->getMessage());$error=$ex->getMessage();$draft=array_merge($draft,$_POST);$identity=$employee?:$editing;if($identity){$draft['company_id']=$identity['company_id']??0;$draft['company_name']=$identity['company_name']??'';$draft['manager_name']=$identity['manager_name']??'';$draft['employee_name']=$identity['full_name']??$identity['employee_name']??'';$draft['arrival_japan']=$identity['arrival_date']??$identity['arrival_japan']??'';}}
try{$reasons=ov_options('reason');$places=ov_options('place');$managers=ov_options('manager');$companies=ov_company_choices();
  if($editing && empty($editing['company_id'])){
    $back=$pdo->prepare('SELECT MIN(id) FROM mg_companies WHERE name=?');$back->execute([$editing['company_name']]);
    $editing['company_id']=(int)$back->fetchColumn();$draft=$editing;
  }
  $list=$pdo->prepare('SELECT r.*,COALESCE(r.company_id,(SELECT MIN(c2.id) FROM mg_companies c2 WHERE c2.name=r.company_name)) AS resolved_company_id FROM mg_overnight_requests r WHERE user_id=? ORDER BY id DESC LIMIT 100');$list->execute([(int)$who['id']]);$rows=$list->fetchAll();}
catch(Throwable $ex){error_log('Overnight data: '.$ex->getMessage());http_response_code(503);exit(e(t('ov_setup_needed')));}
v094_site_head(t('ov_title'));v0922_site_nav(); ?>
<main class="wrap ov-page"><link rel="stylesheet" href="<?=e(url('assets/overnight.css').'?v=0934')?>">
<div class="ov-head"><div><h1><?=e(t('ov_title'))?></h1><p class="muted"><?=e(t('ov_member_desc'))?></p></div><a class="ov-button" href="<?=e(module_url('public','overnight',['new'=>1]))?>">＋ <?=e(t('ov_new'))?></a></div>
<?php if($error):?><p class="ov-error"><?=e($error)?></p><?php endif;?><?php if(isset($_GET['ok'])):?><p class="ov-ok"><?=e(t('ov_saved'))?></p><?php endif;?>
<?php if(isset($_GET['new'])||$editing):?>
<section class="ov-card"><h2><?=e($editing?t('ov_edit'):t('ov_new'))?></h2><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>">
<?php ov_render_form($draft,$reasons,$places,$companies,$managers,false,'',$employee??[]);?>
<div class="ov-toolbar"><button class="ov-button" type="submit"><?=e(t('save'))?></button><a class="ov-button ov-secondary" href="<?=e(module_url('public','overnight'))?>"><?=e(t('cancel'))?></a></div></form></section>
<?php endif;?>
<section class="ov-card"><h2><?=e(t('ov_my_requests'))?></h2><div class="table-scroll"><table class="hrm-table ov-table"><thead><tr><th>ID</th><th><?=e(t('ov_start'))?></th><th><?=e(t('ov_end'))?></th><th><?=e(t('ov_reason'))?></th><th><?=e(t('status'))?></th><th><?=e(t('ov_review_note'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td>#<?=(int)$r['id']?></td><td><?=e($r['start_date'])?></td><td><?=e($r['end_date'])?></td><td><?=e($r['reason_label'])?><?=e($r['reason_other']?' '.$r['reason_other']:'')?></td><td><span class="ov-status ov-<?=e($r['status'])?>"><?=e(ov_status_label($r['status']))?></span></td><td><?=e($r['review_note']??'')?></td><td><details class="ov-details"><summary><?=e(t('ov_view_details'))?></summary>
<div><b><?=e(t('ov_company'))?>:</b> <?=e($r['company_name'])?></div><div><b><?=e(t('ov_manager'))?>:</b> <?=e($r['manager_name'])?></div>
<div><b><?=e(t('ov_employee'))?>:</b> <?=e($r['employee_name'])?></div><div><b><?=e(t('ov_arrival'))?>:</b> <?=e($r['arrival_japan']??'—')?></div>
<div><b><?=e(t('ov_place'))?>:</b> <?=e($r['place_label'])?> <?=e($r['place_other']??'')?></div>
<div><b><?=e(t('ov_address'))?>:</b> <?=e($r['stay_address'])?></div><div><b><?=e(t('ov_contact'))?>:</b> <?=e($r['contact'])?></div><div><b><?=e(t('ov_emergency'))?>:</b> <?=e($r['emergency_contact'])?></div>
</details><?php if(ov_can_edit($r,false)):?><a href="<?=e(module_url('public','overnight',['edit'=>(int)$r['id']]))?>"><?=e(t('edit'))?></a><?php else:?><span class="muted"><?=e(t('ov_locked_short'))?></span><?php endif;?></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="7"><?=e(t('ov_no_requests'))?></td></tr><?php endif;?></tbody></table></div><p class="muted"><?=e(t('ov_locked'))?></p></section></main>
<script src="<?=e(url('assets/overnight-form.js').'?v=0925')?>"></script>
<?php site_end(); ?>
