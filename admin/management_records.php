<?php
/** 管理記録: internal Admin/Mod page only. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/management_records.php';
$error='';$options=mr_opts();$authId=(int)$admin['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $action=(string)($_POST['action']??'');
  $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($id===false)throw new RuntimeException(mr_t('bad_id'));
  if($action==='save'){
   $date=trim((string)($_POST['consultation_date']??''));$end=trim((string)($_POST['completed_date']??''));
   $company=(int)($_POST['company_id']??0);$contact=(int)($_POST['person_in_charge_id']??0);
   $subject=trim((string)($_POST['subject_name']??''));
   $who=(string)($_POST['who_category']??'');$category=(string)($_POST['consult_category']??'');
   $state=(string)($_POST['status']??'');$urgency=(string)($_POST['urgency']??'');
   if(!mr_valid_date($date)||!mr_valid_date($end,true)||!$subject||char_len($subject)>160||
    !array_key_exists($who,$options['who'])||!array_key_exists($category,$options['category'])||
    !array_key_exists($state,$options['status'])||!array_key_exists($urgency,$options['urgency'])||
    $company<0||$contact<0)throw new RuntimeException(mr_t('invalid_data'));
   if(!mr_link_exists($pdo,'mg_companies',$company)||!mr_link_exists($pdo,'mg_company_contacts',$contact))throw new RuntimeException(mr_t('missing_relation'));
   if($state==='done' && $end==='')throw new RuntimeException(mr_t('missing_done_date'));
   if($state!=='done')$end='';
   $content=mr_clean_html((string)($_POST['response_content']??''));
   $result=mr_clean_html((string)($_POST['response_result']??''));
   $followup=mr_clean_html((string)($_POST['followup_content']??''));
   if($id>0){
    $q=$pdo->prepare('UPDATE mg_management_records SET consultation_date=?,company_id=?,person_in_charge_id=?,subject_name=?,who_category=?,consult_category=?,response_content=?,response_result=?,followup_content=?,status=?,urgency=?,completed_date=?,updated_by=? WHERE id=?');
    $q->execute([$date,$company?:null,$contact?:null,$subject,$who,$category,$content,$result,$followup,$state,$urgency,$end?:null,$authId,$id]);
    if(!$q->rowCount()){
     $exists=$pdo->prepare('SELECT id FROM mg_management_records WHERE id=?');$exists->execute([$id]);if(!$exists->fetchColumn())throw new RuntimeException(mr_t('record_not_found'));
    }
   }else{
    $q=$pdo->prepare('INSERT INTO mg_management_records(consultation_date,company_id,person_in_charge_id,subject_name,who_category,consult_category,response_content,response_result,followup_content,status,urgency,completed_date,created_by,updated_by,is_demo) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)');
    $q->execute([$date,$company?:null,$contact?:null,$subject,$who,$category,$content,$result,$followup,$state,$urgency,$end?:null,$authId,$authId]);
   }
   go_module('admin','management_records',['ok'=>1]);
  }
  if($action==='delete'){
   if(!mr_admin())throw new RuntimeException(mr_t('only_admin_delete'));
   if($id<1)throw new RuntimeException(mr_t('bad_id'));
   $pdo->beginTransaction();
   try {
    $pdo->prepare('DELETE FROM mg_management_comments WHERE record_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM mg_management_records WHERE id=?')->execute([$id]);
    $pdo->commit();
   } catch(Throwable $ex) {if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
   go_module('admin','management_records',['ok'=>1]);
  }
  if($action==='comment'){
   if($id<1)throw new RuntimeException(mr_t('bad_id'));
   $text=trim((string)($_POST['comment']??''));
   if($text===''||char_len($text)>3000)throw new RuntimeException(mr_t('comment_limit'));
   $q=$pdo->prepare('SELECT id FROM mg_management_records WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException(mr_t('record_not_found'));
   $q=$pdo->prepare('INSERT INTO mg_management_comments(record_id,user_id,comment_text) VALUES(?,?,?)');$q->execute([$id,$authId,$text]);
   go_module('admin','management_records',['view'=>$id,'ok'=>1],'comments');
  }
  throw new RuntimeException(mr_t('invalid_action'));
 }catch(Throwable $ex){error_log('ESCO management: '.$ex->getMessage());$error=$ex instanceof PDOException?mr_t('db_save_error'):$ex->getMessage();}
}
$view=(int)($_GET['view']??0);
if($view>0){
 $s=$pdo->prepare('SELECT r.*,c.name company_name,p.name person_name,u.display_name creator_name FROM mg_management_records r LEFT JOIN mg_companies c ON c.id=r.company_id LEFT JOIN mg_company_contacts p ON p.id=r.person_in_charge_id LEFT JOIN mg_users u ON u.id=r.created_by WHERE r.id=?');$s->execute([$view]);$record=$s->fetch();
 if(!$record){http_response_code(404);exit(e(mr_t('record_not_found')));}
 $s=$pdo->prepare('SELECT x.id,x.comment_text,x.created_at,x.updated_at,u.display_name,u.username FROM mg_management_comments x LEFT JOIN mg_users u ON u.id=x.user_id WHERE x.record_id=? ORDER BY x.created_at ASC,x.id ASC LIMIT 500');$s->execute([$view]);$comments=$s->fetchAll();
 require __DIR__.'/_layout.php';admin_begin('management_records','management_records');
 echo '<link rel="stylesheet" href="'.e(url('assets/management-records.css')).'?v=0931">';
 ?>
 <div class="admin-content mr-page">
 <section class="admin-card">
  <div class="mr-head"><div><h1><?=e(mr_t('record'))?> #<?=(int)$record['id']?> <?=((int)$record['is_demo']===1)?'<span class="mr-pill demo">'.e(mr_t('sample')).'</span>':''?></h1><span class="muted"><?=e(mr_t('date'))?>: <?=e($record['consultation_date'])?></span></div>
  <a href="<?=e(module_url('admin','management_records'))?>" class="button-plain">← <?=e(mr_t('back'))?></a></div>
  <?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?>
  <div class="mr-detail-grid">
   <?php foreach([mr_t('company')=>$record['company_name']??'—',mr_t('person')=>$record['person_name']??'—',mr_t('subject')=>$record['subject_name'],mr_t('who')=>mr_label('who',$record['who_category']),mr_t('category')=>mr_label('category',$record['consult_category']),mr_t('status')=>mr_label('status',$record['status']),mr_t('urgency')=>mr_label('urgency',$record['urgency']),mr_t('completion')=>$record['completed_date']?:'—',mr_t('author')=>$record['creator_name']?:'—'] as $label=>$value):?><div><small><?=e($label)?></small><strong><?=e($value)?></strong></div><?php endforeach;?></div>
  <div class="mr-detail-blocks" style="margin-top:18px">
   <?php foreach(['content'=>'response_content','result'=>'response_result','followup'=>'followup_content'] as $label=>$field):?><section><h3><?=e(mr_t($label))?></h3><div class="mr-display"><?=$record[$field]?:'—'?></div></section><?php endforeach;?>
  </div>
 </section>
 <section class="admin-card" id="comments"><h2><?=e(mr_t('comment_count'))?> (<?=count($comments)?>)</h2>
 <div class="mr-comments">
  <?php foreach($comments as $x):?><article class="mr-comment"><header><strong><?=e($x['display_name']?:$x['username']?:mr_t('legacy_user'))?></strong><small class="muted"><?=e($x['created_at'])?></small></header><div style="white-space:pre-wrap;overflow-wrap:anywhere"><?=e($x['comment_text'])?></div></article><?php endforeach;?>
  <?php if(!$comments):?><p class="muted"><?=e(mr_t('no_comments'))?></p><?php endif;?>
 </div>
 <form method="post" style="margin-top:18px;display:grid;gap:10px;max-width:900px"><?=csrf_field()?><input type="hidden" name="action" value="comment"><input type="hidden" name="id" value="<?=$view?>"><label for="mr-comment-input"><?=e(mr_t('write_comment'))?></label><textarea id="mr-comment-input" name="comment" rows="3" maxlength="3000" required placeholder="<?=e(mr_t('comment_placeholder'))?>"></textarea><div><button class="button-main"><?=e(mr_t('send'))?></button> <a class="button-plain" href="<?=e(module_url('admin','management_comments',['record'=>$view]))?>"><?=e(mr_t('comments'))?></a></div></form>
 </section></div>
 <?php admin_end();exit;
}
$q=trim((string)($_GET['q']??''));$company=max(0,(int)($_GET['company']??0));$contact=max(0,(int)($_GET['contact']??0));$state=(string)($_GET['state']??'all');$limit=30;
$sort=(string)($_GET['sort']??'date');$dir=strtolower((string)($_GET['dir']??'desc'));
if(!in_array($dir,['asc','desc'],true))$dir='desc';
$sortColumns=[
 'date'=>'r.consultation_date',
 'company'=>"COALESCE(c.name,'')",
 'person'=>"COALESCE(p.name,'')",
 'category'=>"CASE r.consult_category WHEN 'work' THEN 1 WHEN 'health' THEN 2 WHEN 'life' THEN 3 WHEN 'other' THEN 4 ELSE 5 END",
 'status'=>"CASE r.status WHEN 'new' THEN 1 WHEN 'progress' THEN 2 WHEN 'done' THEN 3 ELSE 4 END",
 'urgency'=>"CASE r.urgency WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END"
];
if(!isset($sortColumns[$sort]))$sort='date';
$page=max(1,(int)($_GET['p']??1));$where=[];$args=[];
if($q!==''){$where[]='(r.subject_name LIKE ? OR c.name LIKE ? OR p.name LIKE ? OR r.response_content LIKE ?)';$like='%'.(function_exists('mb_substr')?mb_substr($q,0,100):substr($q,0,100)).'%';array_push($args,$like,$like,$like,$like);}
if($company){$where[]='r.company_id=?';$args[]=$company;}
if($contact){$where[]='r.person_in_charge_id=?';$args[]=$contact;}
if($state!=='all' && array_key_exists($state,$options['status'])){$where[]='r.status=?';$args[]=$state;}
$condition=$where?' WHERE '.implode(' AND ',$where):'';
$join=' FROM mg_management_records r LEFT JOIN mg_companies c ON c.id=r.company_id LEFT JOIN mg_company_contacts p ON p.id=r.person_in_charge_id';
$count=$pdo->prepare('SELECT COUNT(*)'.$join.$condition);$count->execute($args);$total=(int)$count->fetchColumn();
$pages=max(1,(int)ceil($total/$limit));$page=min($page,$pages);
$sorting=$sortColumns[$sort].' '.strtoupper($dir).',r.consultation_date DESC,r.id DESC';
$s=$pdo->prepare('SELECT r.*,c.name company_name,p.name person_name'.$join.$condition.' ORDER BY '.$sorting.' LIMIT '.$limit.' OFFSET '.(($page-1)*$limit));$s->execute($args);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
$companyOptions=mr_company_list($pdo);$contactOptions=mr_contact_list($pdo);
$editData=[];foreach($rows as $row)$editData[(string)$row['id']]=$row;
$filterParams=['q'=>$q,'company'=>$company,'contact'=>$contact,'state'=>$state,'sort'=>$sort,'dir'=>$dir];
function mr_header_sort(string $field,string $label,string $active,string $dir,array $base):string {
 $newDir=$field===$active && $dir==='asc'?'desc':'asc';
 $url=module_url('admin','management_records',array_merge($base,['sort'=>$field,'dir'=>$newDir,'p'=>1]));
 $indicator=$field===$active?($dir==='asc'?' ▲':' ▼'):' ↕';
 return '<a class="mr-sort-link" href="'.e($url).'" title="'.e(mr_t($newDir==='asc'?'sort_asc':'sort_desc')).'">'.e($label).'<span class="mr-sort-arrow" aria-hidden="true">'.e($indicator).'</span></a>';
}
require __DIR__.'/_layout.php';admin_begin('management_records','management_records');
?>
<link rel="stylesheet" href="<?=e(url('assets/management-records.css'))?>?v=0931">
<div class="admin-content mr-page"><section class="admin-card">
 <div class="mr-head"><div><h1><?=e(mr_t('list'))?></h1><p class="muted"><?=e(mr_t('list_intro'))?></p></div><button type="button" id="mr-new-record" class="button-main">＋ <?=e(mr_t('new_record'))?></button></div>
 <?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?><?php result_message('saved'); ?>
 <form class="mr-filter" method="get" action="<?=e(module_url('admin','management_records'))?>">
  <input type="hidden" name="sort" value="<?=e($sort)?>"><input type="hidden" name="dir" value="<?=e($dir)?>">
  <label><?=e(mr_t('search'))?><input name="q" type="search" value="<?=e($q)?>" placeholder="<?=e(mr_t('search_placeholder'))?>"></label>
  <label><?=e(mr_t('company'))?><select name="company"><option value="0"><?=e(mr_t('all_companies'))?></option><?php foreach($companyOptions as $x):?><option value="<?=(int)$x['id']?>" <?=$company===(int)$x['id']?'selected':''?>><?=e($x['name'])?></option><?php endforeach;?></select></label>
  <label><?=e(mr_t('person'))?><select name="contact"><option value="0"><?=e(mr_t('all_people'))?></option><?php foreach($contactOptions as $x):?><option value="<?=(int)$x['id']?>" <?=$contact===(int)$x['id']?'selected':''?>><?=e($x['name'])?></option><?php endforeach;?></select></label>
  <label><?=e(mr_t('status'))?><select name="state"><option value="all"><?=e(mr_t('all_states'))?></option><?php foreach($options['status'] as $k=>$v):?><option value="<?=e($k)?>" <?=$state===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?></select></label>
  <button class="button-main"><?=e(mr_t('search'))?></button><a class="button-plain" href="<?=e(module_url('admin','management_records'))?>"><?=e(mr_t('reset'))?></a>
 </form>
 <p class="muted"><?=e(mr_t('total_records'))?>: <?=number_format($total)?> · <span class="mr-pill demo"><?=e(mr_t('sample'))?></span> <?=e(mr_t('sample_note'))?></p>
 <div class="table-scroll"><table class="hrm-table mr-table"><thead><tr>
  <?php foreach(['date'=>'date','company'=>'company','person'=>'person'] as $column=>$label):?><th <?= $sort===$column?'aria-sort="'.($dir==='asc'?'ascending':'descending').'"':'' ?>><?=mr_header_sort($column,mr_t($label),$sort,$dir,$filterParams)?></th><?php endforeach;?>
  <th><?=e(mr_t('subject'))?></th>
  <?php foreach(['category'=>'category','status'=>'status','urgency'=>'urgency'] as $column=>$label):?><th <?=$sort===$column?'aria-sort="'.($dir==='asc'?'ascending':'descending').'"':''?>><?=mr_header_sort($column,mr_t($label),$sort,$dir,$filterParams)?></th><?php endforeach;?>
  <th><?=e(mr_t('action'))?></th></tr></thead><tbody>
 <?php foreach($rows as $r):?><tr><td><?=e($r['consultation_date'])?> <?=((int)$r['is_demo']===1)?'<span class="mr-pill demo">'.e(mr_t('sample')).'</span>':''?></td><td><?=e($r['company_name']?:'—')?></td><td><?=e($r['person_name']?:'—')?></td><td><?=e($r['subject_name'])?></td><td><?=e(mr_label('category',$r['consult_category']))?></td><td><span class="mr-pill <?=e(mr_status_class($r['status']))?>"><?=e(mr_label('status',$r['status']))?></span></td><td><span class="mr-pill <?=e($r['urgency'])?>"><?=e(mr_label('urgency',$r['urgency']))?></span></td><td><div class="mr-row-actions"><a class="button-plain" href="<?=e(module_url('admin','management_records',['view'=>$r['id']]))?>"><?=e(mr_t('view'))?></a><button class="button-plain" type="button" data-mr-edit="<?=(int)$r['id']?>"><?=e(mr_t('edit'))?></button><?php if(mr_admin()):?><form method="post" onsubmit="return confirm(<?=e(json_encode(mr_t('confirm_delete_record'),JSON_UNESCAPED_UNICODE|JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="button-danger"><?=e(mr_t('delete'))?></button></form><?php endif;?></div></td></tr><?php endforeach;?>
 <?php if(!$rows):?><tr><td colspan="8"><?=e(mr_t('empty'))?></td></tr><?php endif;?></tbody></table></div>
 <div class="mr-head" style="margin-top:15px"><small><?=e(mr_t('page'))?> <?=$page?> / <?=$pages?></small><div class="mr-row-actions"><?php foreach([max(1,$page-1),min($pages,$page+1)] as $i=>$target): if(($i===0 && $page<=1)||($i===1 && $page>=$pages))continue;?><a class="button-plain" href="<?=e(module_url('admin','management_records',array_merge($filterParams,['p'=>$target])))?>"><?=$i===0?'← '.e(mr_t('previous')):e(mr_t('next')).' →'?></a><?php endforeach;?></div></div>
</section></div>
<dialog id="mr-edit-dialog" class="mr-dialog" aria-labelledby="mr-form-title" data-title-new="<?=e(mr_t('new_record'))?>" data-title-edit="<?=e(mr_t('edit_record'))?>"><form method="post" id="mr-edit-form"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
<header><h2 id="mr-form-title" data-form-title><?=e(mr_t('new_record'))?></h2><button type="button" class="button-plain" data-mr-close aria-label="<?=e(mr_t('cancel'))?>">✕</button></header>
<div class="mr-body"><div class="mr-fields">
<label><?=e(mr_t('date'))?><input type="date" name="consultation_date" required></label>
<label><?=e(mr_t('company'))?><select name="company_id"><option value="0"><?=e(mr_t('not_selected'))?></option><?php foreach($companyOptions as $x):?><option value="<?=(int)$x['id']?>"><?=e($x['name'])?></option><?php endforeach;?></select></label>
<label><?=e(mr_t('person'))?><select name="person_in_charge_id"><option value="0"><?=e(mr_t('not_selected'))?></option><?php foreach($contactOptions as $x):?><option value="<?=(int)$x['id']?>"><?=e($x['name'])?></option><?php endforeach;?></select></label>
<label><?=e(mr_t('subject'))?><input name="subject_name" maxlength="160" required placeholder="<?=e(mr_t('example'))?>"></label>
<label><?=e(mr_t('who'))?><select name="who_category" required><?php foreach($options['who'] as $k=>$v):?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach;?></select></label>
<label><?=e(mr_t('category'))?><select name="consult_category" required><?php foreach($options['category'] as $k=>$v):?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach;?></select></label>
<label><?=e(mr_t('status'))?><select name="status" required><?php foreach($options['status'] as $k=>$v):?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach;?></select></label>
<label><?=e(mr_t('urgency'))?><select name="urgency" required><?php foreach($options['urgency'] as $k=>$v):?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach;?></select></label>
<label><?=e(mr_t('completion'))?><input type="date" name="completed_date"><small class="muted"><?=e(mr_t('note_completed'))?></small></label>
</div>
<?php foreach(['response_content'=>'content','response_result'=>'result','followup_content'=>'followup'] as $key=>$label):?><div><label><strong><?=e(mr_t($label))?></strong></label><div class="mr-rich"><div class="mr-tools" role="toolbar" aria-label="<?=e(mr_t($label))?>"><button type="button" data-mr-command="bold" title="<?=e(mr_t('bold'))?>">B</button><button type="button" data-mr-command="italic" title="<?=e(mr_t('italic'))?>"><em>I</em></button><button type="button" data-mr-command="underline" title="<?=e(mr_t('underline'))?>"><u>U</u></button><button type="button" data-mr-command="insertUnorderedList" title="<?=e(mr_t('bullets'))?>">☷</button><button type="button" data-mr-command="insertOrderedList" title="<?=e(mr_t('numbers'))?>">1.</button></div><div data-editor="<?=e($key)?>" class="mr-editor" contenteditable="true" role="textbox" aria-multiline="true" data-placeholder="<?=e(mr_t('input_hint'))?>"></div></div><input type="hidden" name="<?=e($key)?>"></div><?php endforeach;?></div>
<footer><button type="button" class="button-plain" data-mr-close><?=e(mr_t('cancel'))?></button><button type="submit" class="button-main"><?=e(mr_t('save_record'))?></button></footer></form></dialog>
<script type="application/json" id="mr-edit-data"><?=json_encode($editData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script src="<?=e(url('assets/management-records.js'))?>?v=0931"></script>
<?php admin_end();
