<?php
/** @esco-module : 外泊届 admin review, company-linked contacts and bulk processing (v0.9.24). */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/overnight_common.php';
require_once __DIR__.'/../lib/overnight_form.php';
$error='';$stamps=[];$bulkReviewRestore=null;
$notice='';
try {
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $action=(string)($_POST['action']??'');$id=(int)($_POST['id']??0);
  if($action==='save'){
   $values=ov_form_values(true,0,$id);$linkedUser=(int)($_POST['user_id']??0);
   if($id){if(!ov_request($id))throw new RuntimeException(t('ov_not_found'));ov_save_request($values,$linkedUser?: (int)$admin['id'],$id,true);}
   else{if($linkedUser<1)throw new RuntimeException(t('ov_choose_member'));ov_save_request($values,$linkedUser,0,true);}
  }elseif($action==='save_and_status'){
   if($id<1||!ov_request($id))throw new RuntimeException(t('ov_not_found'));
   [$status,$note]=ov_review_payload();$values=ov_form_values(true,0,$id);$linkedUser=(int)($_POST['user_id']??0);
   $pdo->beginTransaction();
   try {
    ov_save_request($values,$linkedUser?: (int)$admin['id'],$id,true);
    $update=$pdo->prepare('UPDATE mg_overnight_requests SET status=?,review_note=?,reviewed_by=?,reviewed_at=NOW(),updated_at=NOW() WHERE id=?');
    $update->execute([$status,$note,(int)$admin['id'],$id]);$pdo->commit();
   }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
  }elseif($action==='status'||$action==='bulk_status'){
   [$status,$note]=ov_review_payload();
   $ids=$action==='status'?[$id]:ov_valid_selection_ids((array)($_POST['ids']??[]));
   if(!$ids)throw new RuntimeException(t('ov_bulk_need_selection'));
   $placeholders=implode(',',array_fill(0,count($ids),'?'));
   $pdo->beginTransaction();
   try {
    // Do not silently ignore nonexistent or duplicate selections.
    $check=$pdo->prepare('SELECT COUNT(*) FROM mg_overnight_requests WHERE id IN ('.$placeholders.')');
    $check->execute($ids);
    if((int)$check->fetchColumn()!==count($ids))throw new RuntimeException(t('invalid_data'));
    $update=$pdo->prepare('UPDATE mg_overnight_requests SET status=?,review_note=?,reviewed_by=?,reviewed_at=NOW(),updated_at=NOW() WHERE id IN ('.$placeholders.')');
    $update->execute([$status,$note,(int)$admin['id'],...$ids]);
    $pdo->commit();
   }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
  }elseif($action==='delete'){
   if($id<1)throw new RuntimeException(t('invalid_data'));
   $pdo->prepare('DELETE FROM mg_overnight_requests WHERE id=?')->execute([$id]);
  }else throw new RuntimeException(t('invalid_data'));
  $redirectQuery=['ok'=>1];
  if($action==='save_and_status'){
   $redirectQuery=['ok'=>1,'status'=>'pending','open_next'=>1,'exclude'=>$id,'p'=>1];
   foreach(['q','person','company','sort','dir'] as $key)if(isset($_GET[$key]))$redirectQuery[$key]=$_GET[$key];
  }
  go_module('admin','overnight',$redirectQuery);
 }
}catch(Throwable $ex){
 error_log('OV admin v0924: '.$ex->getMessage());$error=$ex->getMessage();
 if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['action']??'')==='bulk_status'){
  $postedIds=(array)($_POST['ids']??[]);$restoredIds=[];
  foreach($postedIds as $value)if(is_scalar($value)&&ctype_digit((string)$value)&&(int)$value>0)$restoredIds[]=(int)$value;
  $bulkReviewRestore=['ids'=>array_values(array_unique($restoredIds)),
   'status'=>(string)($_POST['status']??'pending'),'note'=>(string)($_POST['review_note']??''),'error'=>$error];
  $error='';
 }
}

// A linked contact starts with their own company list, but can explicitly choose "all".
$myContact=0;
try {
 $myContactStmt=$pdo->prepare('SELECT p.id FROM mg_company_contacts p WHERE p.user_id=? LIMIT 1');
 $myContactStmt->execute([(int)$admin['id']]);$myContact=(int)$myContactStmt->fetchColumn();
 $people=$pdo->query('SELECT p.id,p.name FROM mg_company_contacts p WHERE EXISTS(SELECT 1 FROM mg_companies c WHERE c.contact_person_id=p.id) ORDER BY p.name,p.id')->fetchAll(PDO::FETCH_ASSOC);
 $companies=ov_company_choices();
}catch(Throwable $ex){error_log('OV company contact lookup: '.$ex->getMessage());http_response_code(503);exit(e(t('ov_setup_needed')));}

$personRaw=(string)($_GET['person']??($myContact>0?(string)$myContact:'all'));
$person=ctype_digit($personRaw) && (int)$personRaw>0?(int)$personRaw:0;
$filter=(string)($_GET['status']??'pending');if(!in_array($filter,['all',...ov_allowed_statuses()],true))$filter='pending';
$search=trim((string)($_GET['q']??''));
$companyRaw=(string)($_GET['company']??'all');$companyFilter=ctype_digit($companyRaw)&&(int)$companyRaw>0?(int)$companyRaw:0;
$sort=(string)($_GET['sort']??'date');if(!in_array($sort,['date','company','manager','status'],true))$sort='date';
$dir=strtolower((string)($_GET['dir']??'desc'));if(!in_array($dir,['asc','desc'],true))$dir='desc';
$orderSql=match($sort){
 'company'=>'r.company_name '.$dir.',r.id DESC',
 'manager'=>'COALESCE(op.name,r.manager_name) '.$dir.',r.id DESC',
 'status'=>"CASE r.status WHEN 'pending' THEN 1 WHEN 'invalid' THEN 2 WHEN 'done' THEN 3 WHEN 'archived' THEN 4 ELSE 5 END ".$dir.',r.id DESC',
 default=>'r.created_at '.$dir.',r.id '.$dir
};
$commonWhere=[];$commonParams=[];
if($person>0){$commonWhere[]='oc.contact_person_id=?';$commonParams[]=$person;}
if($companyFilter>0){$commonWhere[]='oc.id=?';$commonParams[]=$companyFilter;}
if($search!==''){
 $commonWhere[]='(r.employee_name LIKE ? OR r.company_name LIKE ? OR r.stay_address LIKE ? OR op.name LIKE ? OR r.manager_name LIKE ?)';
 array_push($commonParams,...array_fill(0,5,'%'.$search.'%'));
}
$join=ov_company_join_sql('r');
$where=$commonWhere;$params=$commonParams;
if($filter!=='all'){$where[]='r.status=?';$params[]=$filter;}
$sortLink=static function(string $column)use($sort,$dir,$filter,$search,$person,$companyFilter):string {
 $next=($sort===$column&&$dir==='asc')?'desc':'asc';
 return module_url('admin','overnight',['status'=>$filter,'q'=>$search,'person'=>$person?:'all','company'=>$companyFilter?:'all','sort'=>$column,'dir'=>$next]);
};
$sortGlyph=static fn(string $column)=>$sort===$column?($dir==='asc'?' ▲':' ▼'):' ⇅';
$statusCounts=array_fill_keys(ov_allowed_statuses(),0);
try{
 $base=' FROM mg_overnight_requests r'.$join;
 $cSql='SELECT r.status,COUNT(*) AS n'.$base.($commonWhere?' WHERE '.implode(' AND ',$commonWhere):'').' GROUP BY r.status';
 $c=$pdo->prepare($cSql);$c->execute($commonParams);
 foreach($c as $v)if(array_key_exists((string)$v['status'],$statusCounts))$statusCounts[$v['status']]=(int)$v['n'];
 $statusCounts['all']=array_sum($statusCounts);
 $condition=$where?' WHERE '.implode(' AND ',$where):'';
 $count=$pdo->prepare('SELECT COUNT(*)'.$base.$condition);$count->execute($params);$total=(int)$count->fetchColumn();
 $page=max(1,(int)($_GET['p']??1));$limit=30;$pages=max(1,(int)ceil($total/$limit));$page=min($page,$pages);
 $listSql='SELECT r.*,u.username,u.display_name AS submitter_name,COALESCE(r.company_id,oc.id) AS resolved_company_id,op.name AS assigned_manager'.$base.' LEFT JOIN mg_users u ON r.user_id=u.id'.$condition.' ORDER BY '.$orderSql.' LIMIT '.$limit.' OFFSET '.(($page-1)*$limit);
 $stmt=$pdo->prepare($listSql);$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
 foreach($rows as &$row){$row['company_id']=$row['resolved_company_id'];}unset($row);
 $reasons=ov_options('reason');$places=ov_options('place');$managers=[];
 $members=$pdo->query('SELECT u.id,u.username,u.display_name,u.employee_id,e.full_name,e.company_id,c.name AS company_name,cc.name AS manager_name,p.arrival_date FROM mg_users u JOIN mg_employees e ON e.id=u.employee_id LEFT JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_company_contacts cc ON cc.id=c.contact_person_id LEFT JOIN mg_employee_profile p ON p.employee_id=e.id WHERE u.is_active=1 ORDER BY u.display_name,u.id LIMIT 1000')->fetchAll(PDO::FETCH_ASSOC);
 $stamps=$pdo->query('SELECT s.id,s.kind,s.person_name,s.company_id,s.company_name,s.is_active,c.name AS linked_company_name FROM mg_overnight_stamps s LEFT JOIN mg_companies c ON c.id=s.company_id WHERE s.is_active=1 ORDER BY s.kind,COALESCE(c.name,s.company_name),s.person_name')->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $ex){error_log('OV admin listing v0924: '.$ex->getMessage());http_response_code(503);exit(e(t('ov_setup_needed')));}
require __DIR__.'/_layout.php';admin_begin('ov_title','overnight'); ?>
<link rel="stylesheet" href="<?=e(url('assets/overnight.css').'?v=1000')?>">
<div class="admin-content ov-page"><section class="admin-card">
<div class="admin-actions"><div><h1><?=e(t('ov_admin_title'))?></h1><p class="muted"><?=e(t('ov_admin_desc'))?></p></div></div>
<?php if($error):?><p class="ov-error"><?=e($error)?></p><?php endif;?><?php result_message('saved'); ?>
<nav class="ov-status-tabs" aria-label="<?=e(t('status'))?>">
<?php foreach(['pending','invalid','done','archived','all'] as $st):$active=$filter===$st;$label=$st==='all'?t('ov_all'):ov_status_label($st);?>
<a href="<?=e(module_url('admin','overnight',['status'=>$st,'q'=>$search,'person'=>$person?:'all','company'=>$companyFilter?:'all','sort'=>$sort,'dir'=>$dir]))?>" class="ov-status-tab <?=$active?'is-active':''?>" <?=$active?'aria-current="page"':''?>><span><?=e($label)?></span><strong class="ov-status-count"><?=(int)$statusCounts[$st]?></strong></a>
<?php endforeach;?></nav>
<form method="get" class="ov-filters" action="<?=e(module_url('admin','overnight'))?>">
<input type="hidden" name="status" value="<?=e($filter)?>"><input type="hidden" name="sort" value="<?=e($sort)?>"><input type="hidden" name="dir" value="<?=e($dir)?>">
<input type="search" name="q" value="<?=e($search)?>" placeholder="<?=e(t('search'))?>" aria-label="<?=e(t('search'))?>">
<label><?=e(t('ov_person_filter'))?> <select name="person" class="ov-person-filter"><option value="all" <?=$person===0?'selected':''?>><?=e(t('ov_all_people'))?></option>
<?php foreach($people as $personRow):?><option value="<?=(int)$personRow['id']?>" <?=$person===(int)$personRow['id']?'selected':''?>><?=e($personRow['name'])?></option><?php endforeach;?></select></label>
<label><?=e(t('ov_company'))?> <select name="company"><option value="all" <?=$companyFilter===0?'selected':''?>><?=e(t('ov_all_companies'))?></option><?php foreach($companies as $companyRow):?><option value="<?=(int)$companyRow['id']?>" <?=$companyFilter===(int)$companyRow['id']?'selected':''?>><?=e($companyRow['name'])?></option><?php endforeach;?></select></label>
<button class="button-plain" type="submit"><?=e(t('search'))?></button><span class="muted"><?=e(t('count_items',['count'=>$total]))?></span></form>
<form id="ovExportForm" method="post"><?=csrf_field()?><input type="hidden" name="format" value="pdf">
<details class="ov-stamps-details"><summary><?=e(t('ov_stamp_title'))?></summary><div class="ov-stamp-config"><div class="ov-stamp-line">
<label class="ov-stamp-picker"><?=e(t('ov_stamp_company'))?><select name="company_stamp_id" id="ovCompanyStamp"><option value="0"><?=e(t('ov_no_stamp'))?></option><?php foreach($stamps as $stamp):if($stamp['kind']!=='company')continue;$stampCompany=trim((string)($stamp['linked_company_name']?:$stamp['company_name']));?><option value="<?=(int)$stamp['id']?>"><?=e($stamp['person_name'].($stampCompany!==''?' · '.$stampCompany:''))?></option><?php endforeach;?></select></label><label class="ov-stamp-date-group" id="ovCompanyDateWrap" hidden><?=e(t('ov_company_stamp_date'))?><input type="date" name="company_stamp_date" id="ovCompanyDate" value="<?=date('Y-m-d')?>" disabled></label></div>
<div class="ov-stamp-line"><label class="ov-stamp-picker"><?=e(t('ov_stamp_union'))?><select name="union_stamp_id" id="ovUnionStamp"><option value="0"><?=e(t('ov_no_stamp'))?></option><?php foreach($stamps as $stamp):if($stamp['kind']!=='union')continue;?><option value="<?=(int)$stamp['id']?>"><?=e($stamp['person_name'])?></option><?php endforeach;?></select></label><label class="ov-stamp-date-group" id="ovUnionDateWrap" hidden><?=e(t('ov_union_stamp_date'))?><input type="date" name="union_stamp_date" id="ovUnionDate" value="<?=date('Y-m-d')?>" disabled></label></div></div><p class="muted"><?=e(t('ov_stamp_warning'))?></p></details>
<div class="ov-export-selection-summary"><strong id="ovExportSelectedCount"><?=e(t('ov_selected_count',['count'=>0]))?></strong><span class="muted"><?=e(t('ov_export_result_count',['shown'=>count($rows),'total'=>$total]))?></span></div>
<div class="ov-preview-actions"><div class="ov-preview-primary"><button class="ov-button" id="ovPdfPreview" type="button">⌕ <?=e(lang()==='ja'?'PDFを表示／出力':'Xem/Xuất PDF')?></button><button class="ov-button" id="ovBulkReview" type="button" disabled><?=e(t('ov_bulk_process'))?></button></div><strong class="muted" id="ovSelectedCount" aria-live="polite"><?=e(t('ov_selected_count',['count'=>0]))?></strong><span id="ovExportProgress" aria-live="polite" class="muted"><?=e(lang()==='ja'?'申請を選択してください。':'Chọn đơn để xem hoặc xử lý.')?></span><button class="button-main ov-add-button" type="button" id="ovAdd">＋ <?=e(t('ov_new'))?></button></div>
<div class="table-scroll"><table class="hrm-table ov-table ov-admin-table"><colgroup><col class="ov-select-col-col"><col><col><col><col><col><col><col><col></colgroup><thead><tr>
<th class="ov-select-col"><input type="checkbox" id="ovSelectAll" aria-label="<?=e(t('ov_all'))?>"></th><th>ID</th><th><?=e(t('ov_employee'))?></th>
<th scope="col" aria-sort="<?= $sort==='company'?($dir==='asc'?'ascending':'descending'):'none' ?>"><a class="ov-sort-link" href="<?=e($sortLink('company'))?>"><?=e(t('ov_company'))?><span aria-hidden="true"><?=e($sortGlyph('company'))?></span></a></th>
<th scope="col" aria-sort="<?= $sort==='manager'?($dir==='asc'?'ascending':'descending'):'none' ?>"><a class="ov-sort-link" href="<?=e($sortLink('manager'))?>"><?=e(t('ov_person_filter'))?><span aria-hidden="true"><?=e($sortGlyph('manager'))?></span></a></th><th><?=e(t('ov_start'))?> → <?=e(t('ov_end'))?></th><th><?=e(t('ov_reason'))?></th>
<th><?=e(t('status'))?></th><th><?=e(lang()==='ja'?'提出日時':'Ngày giờ nộp')?></th></tr></thead><tbody>
<?php foreach($rows as $row):?><tr class="ov-request-row"><td class="ov-select-col"><input class="ov-row-select" type="checkbox" name="ids[]" value="<?=(int)$row['id']?>" aria-label="<?=e(t('ov_employee').' '.(string)$row['employee_name'])?>"></td><td>#<?=(int)$row['id']?></td><td><button type="button" class="ov-name-preview" data-id="<?=(int)$row['id']?>"><?=e($row['employee_name'])?></button></td><td><?=e($row['company_name'])?></td><td><?=e($row['assigned_manager']?:$row['manager_name'])?></td><td><?=e($row['start_date'])?> → <?=e($row['end_date'])?></td><td><?=e($row['reason_label'])?></td><td><button type="button" class="ov-status-button ov-review" data-id="<?=(int)$row['id']?>"><span class="ov-status ov-<?=e($row['status'])?>"><?=e(ov_status_label($row['status']))?></span></button></td><td><time datetime="<?=e($row['created_at'])?>"><?=e($row['created_at'])?></time></td></tr>
<?php endforeach;?><?php if(!$rows):?><tr><td colspan="9"><?=e(t('ov_no_requests'))?></td></tr><?php endif;?></tbody></table></div></form>
<div class="ov-pagination"><?php if($page>1):?><a href="<?=e(module_url('admin','overnight',['status'=>$filter,'q'=>$search,'person'=>$person?:'all','company'=>$companyFilter?:'all','p'=>$page-1,'sort'=>$sort,'dir'=>$dir]))?>">← <?=e(t('back'))?></a><?php endif;?><span><?=$page?> / <?=$pages?></span><?php if($page<$pages):?><a href="<?=e(module_url('admin','overnight',['status'=>$filter,'q'=>$search,'person'=>$person?:'all','company'=>$companyFilter?:'all','p'=>$page+1,'sort'=>$sort,'dir'=>$dir]))?>"><?=e(t('next_page'))?> →</a><?php endif;?></div>
</section></div>
<dialog class="ov-dialog ov-detail-dialog" id="ovDetailDialog"><header class="ov-detail-heading"><div><h2><?=e(t('ov_member_desc'))?></h2><small id="ovDetailId"></small></div><div class="ov-detail-heading-actions"><button type="button" class="ov-button" id="ovDetailEditButton"><?=e(t('edit'))?></button><button type="button" class="ov-dialog-close" data-close="ovDetailDialog" aria-label="<?=e(t('cancel'))?>">×</button></div></header><form method="post" id="ovDetailEditForm" class="ov-detail-update-form" data-mode="view"><?=csrf_field()?><input type="hidden" name="action" value="save_and_status"><input type="hidden" name="id" id="ovDetailEditId"><input type="hidden" name="user_id" id="ovDetailEditUserId"><div class="ov-detail-layout"><section class="ov-request-document ov-detail-edit-form"><div class="ov-document-title"><strong>外　泊　届</strong><span><?=e(lang()==='ja'?'外泊申請内容':'Giấy phép ngủ bên ngoài · Nội dung đơn đã gửi')?></span></div><div class="ov-detail-table-wrap"><table><tbody>
<tr><th><?=e(t('ov_company'))?></th><td><span id="ovDetailCompany"></span></td><th><?=e(t('ov_employee'))?></th><td><span id="ovDetailEmployee"></span></td></tr>
<tr><th><?=e(t('ov_arrival'))?></th><td><span id="ovDetailArrival"></span></td><th><?=e(t('ov_person_filter'))?></th><td><span id="ovDetailManager"></span></td></tr>
<tr><th><?=e(t('ov_reason'))?></th><td colspan="3"><span data-read-control id="ovDetailReason"></span><select data-edit-control name="reason_id" required><option value="" disabled><?=e(t('ov_reason'))?></option><?php foreach($reasons as $option):?><option value="<?=(int)$option['id']?>" data-other="<?=trim((string)$option['label_ja'])==='その他'?'1':'0'?>"><?=e($option[lang()==='ja'?'label_ja':'label_vi'])?></option><?php endforeach;?></select><span class="ov-detail-other-control" data-detail-other="reason_id" hidden><input data-edit-control name="reason_other" maxlength="300" disabled placeholder="<?=e(t('ov_reason_other'))?>"></span></td></tr>
<tr><th><?=e(t('ov_place'))?></th><td colspan="3"><span data-read-control id="ovDetailPlace"></span><select data-edit-control name="place_id" required><option value="" disabled><?=e(t('ov_place'))?></option><?php foreach($places as $option):?><option value="<?=(int)$option['id']?>" data-other="<?=trim((string)$option['label_ja'])==='その他'?'1':'0'?>"><?=e($option[lang()==='ja'?'label_ja':'label_vi'])?></option><?php endforeach;?></select><span class="ov-detail-other-control" data-detail-other="place_id" hidden><input data-edit-control name="place_other" maxlength="300" disabled placeholder="<?=e(t('ov_place_other'))?>"></span></td></tr>
<tr><th><?=e(t('ov_address'))?></th><td colspan="3"><span data-read-control id="ovDetailAddress"></span><textarea data-edit-control name="stay_address" maxlength="500" rows="3" required></textarea></td></tr><tr><th><?=e(t('ov_contact'))?></th><td colspan="3"><span data-read-control id="ovDetailContact"></span><input data-edit-control type="text" name="contact" maxlength="200" required></td></tr>
<tr><th><?=e(t('ov_start'))?> → <?=e(t('ov_end'))?></th><td colspan="3"><span data-read-control id="ovDetailPeriod"></span><div class="ov-detail-date-fields"><input data-edit-control type="date" name="start_date" required><span data-edit-control>～</span><input data-edit-control type="date" name="end_date" required></div></td></tr><tr><th><?=e(t('ov_emergency'))?></th><td colspan="3"><span data-read-control id="ovDetailEmergency"></span><textarea data-edit-control name="emergency_contact" maxlength="500" rows="2" required></textarea></td></tr>
<tr data-view-only-row><th><?=e(lang()==='ja'?'申請アカウント':'Tài khoản gửi')?></th><td colspan="3"><span data-read-control id="ovDetailSubmitter"></span></td></tr><tr data-view-only-row><th><?=e(lang()==='ja'?'提出日時':'Ngày giờ nộp')?></th><td colspan="3"><span data-read-control id="ovDetailSubmitted"></span></td></tr>
</tbody></table></div><div class="ov-toolbar ov-detail-edit-actions" data-edit-actions hidden><button class="ov-button ov-secondary" type="button" id="ovDetailCancelEdit"><?=e(t('cancel'))?></button></div></section>
<aside class="ov-detail-status-panel"><h3><?=e(t('status'))?></h3><fieldset class="ov-review-fieldset"><legend><?=e(lang()==='ja'?'申請状態':'Trạng thái đơn')?></legend><div class="ov-review-choices ov-detail-status-options"><?php foreach(ov_allowed_statuses() as $st):?><label><input type="radio" name="status" value="<?=e($st)?>" required><span><?=e(ov_status_label($st))?></span></label><?php endforeach;?></div></fieldset><label id="ovDetailNoteLabel" for="ovDetailStatusNote" hidden><?=e(t('ov_review_note'))?> *</label><textarea form="ovDetailEditForm" name="review_note" id="ovDetailStatusNote" maxlength="800" rows="4" hidden disabled></textarea><button form="ovDetailEditForm" type="submit" class="ov-button"><?=e(t('save'))?></button><div class="ov-pending-counter" aria-live="polite"><span><?=e(lang()==='ja'?'未処理の申請残数':'Số đơn còn lại chưa được xử lý')?></span><strong><?= (int)$statusCounts['pending'] ?></strong></div></aside></div></form></dialog>
<dialog class="ov-dialog" id="ovEditor"><form method="post" id="ovEditForm"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0" id="ovId"><h2 id="ovDialogTitle"><?=e(t('ov_new'))?></h2>
<label><?=e(t('ov_user_account'))?><select id="ovUserId" name="user_id" required><option value=""><?=e(t('ov_choose_member'))?></option><?php foreach($members as $u):?><option value="<?=(int)$u['id']?>" data-employee="<?=e($u['full_name']??'')?>" data-company-id="<?=(int)($u['company_id']??0)?>" data-company="<?=e($u['company_name']??'')?>" data-manager="<?=e($u['manager_name']??'')?>" data-arrival="<?=e($u['arrival_date']??'')?>"><?=e($u['display_name'].' ('.$u['username'].')')?></option><?php endforeach;?></select></label>
<?php ov_render_form([], $reasons, $places, $companies, $managers,true,'ovAdmin',[]);?><div class="ov-toolbar"><button class="ov-button" type="submit"><?=e(t('save'))?></button><button class="ov-button ov-secondary" type="button" data-close="ovEditor"><?=e(t('cancel'))?></button></div></form></dialog>
<dialog class="ov-dialog ov-small ov-review-dialog" id="ovReviewDialog"><form method="post" id="ovReviewForm"><?=csrf_field()?><input type="hidden" name="action" id="ovReviewAction" value="status"><input type="hidden" name="id" id="ovReviewId"><div id="ovReviewIds"></div><h2 id="ovReviewTitle"><?=e(t('ov_review'))?></h2><p class="ov-error" id="ovReviewError" role="alert" hidden></p>
<fieldset class="ov-review-fieldset"><legend><?=e(t('status'))?></legend><div class="ov-review-choices">
<?php foreach(ov_allowed_statuses() as $st):?><label><input type="radio" name="status" value="<?=e($st)?>" <?=$st==='pending'?'checked':''?> required><span><?=e(ov_status_label($st))?></span></label><?php endforeach;?></div></fieldset>
<label class="ov-review-note-wrap" id="ovReviewNoteWrap" hidden><?=e(t('ov_review_note'))?> *<textarea name="review_note" id="ovReviewNote" maxlength="800" rows="4" disabled></textarea></label>
<div class="ov-toolbar"><button class="ov-button" type="submit"><?=e(t('save'))?></button><button type="button" class="ov-button ov-secondary" data-close="ovReviewDialog"><?=e(t('cancel'))?></button></div></form>
<form method="post" id="ovDeleteForm" onsubmit="return confirm(<?=e(json_encode(t('ov_delete_confirm'),JSON_UNESCAPED_UNICODE))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" id="ovDeleteId"><button class="ov-danger" type="submit" id="ovDeleteButton"><?=e(t('delete'))?></button></form></dialog>
<script type="application/json" id="ovRecords"><?=json_encode(array_column($rows,null,'id'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script type="application/json" id="ovExportRows"><?=json_encode(array_column($rows,null,'id'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script><script type="application/json" id="ovExportStamps"><?=json_encode(array_column($stamps,null,'id'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>window.OV_REVIEW_UI=<?=json_encode(['review'=>t('ov_review'),'bulk'=>t('ov_bulk_process'),'count'=>t('ov_selected_count',['count'=>'__COUNT__']),'status'=>array_combine(ov_allowed_statuses(),array_map('ov_status_label',ov_allowed_statuses()))],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;window.OV_BULK_REVIEW_RESTORE=<?=json_encode($bulkReviewRestore,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS)?>;window.OV_EXPORT_SELECTED_TEMPLATE=<?=json_encode(t('ov_selected_count',['count'=>'__COUNT__']),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;window.OV_EXPORT_LOG_URL=<?=json_encode(url('admin/overnight_export_log.php'))?>;window.OV_EXPORT_TEXT=<?=json_encode(['select'=>t('ov_select_one'),'error'=>t('ov_pdf_error'),'previewing'=>lang()==='ja'?'プレビューPDFを作成中…':'Đang tạo PDF…'],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;window.OV_BULK_EDIT_OPTIONS=<?=json_encode(['reasons'=>array_map(static fn($o)=>['id'=>(int)$o['id'],'label'=>$o[lang()==='ja'?'label_ja':'label_vi'],'other'=>trim((string)$o['label_ja'])==='その他'],$reasons),'places'=>array_map(static fn($o)=>['id'=>(int)$o['id'],'label'=>$o[lang()==='ja'?'label_ja':'label_vi'],'other'=>trim((string)$o['label_ja'])==='その他'],$places)],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS)?>;window.OV_BULK_EDIT_TEXT=<?=json_encode(['select'=>lang()==='ja'?'申請を選択してください。':'Hãy chọn đơn trong danh sách trước.','confirm'=>lang()==='ja'?'選択した申請内容を更新しますか？':'Xác nhận lưu nội dung của các đơn đã chọn?','discard'=>lang()==='ja'?'変更を破棄して閉じますか？':'Đóng và hủy các chỉnh sửa chưa lưu?','invalid'=>lang()==='ja'?'必須項目または日付を確認してください。':'Hãy kiểm tra các trường bắt buộc và khoảng ngày.','row'=>lang()==='ja'?'行':'Dòng','undo'=>lang()==='ja'?'元に戻しました。':'Đã hoàn tác.','open'=>lang()==='ja'?'一括編集':'Sửa hàng loạt','shrink'=>lang()==='ja'?'縮小':'Thu nhỏ','expand'=>lang()==='ja'?'拡大':'Phóng to'],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;</script>
<script src="<?=e(url('assets/overnight-admin.js').'?v=0935')?>"></script><script src="<?=e(url('assets/overnight-form.js').'?v=0925')?>"></script><script src="<?=e(url('assets/overnight-export.js').'?v=0932')?>"></script>
<?php admin_end(); ?>
