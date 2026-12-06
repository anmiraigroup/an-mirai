<?php
/** Master list of residence status categories, not the old standalone visa-management module. */
require __DIR__.'/_init.php';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $action=(string)($_POST['action']??'');$id=(int)($_POST['id']??0);
  if($action==='save'){
   $name=trim((string)($_POST['name']??''));$active=isset($_POST['is_active'])?1:0;
   if($name===''||char_len($name)>60)throw new RuntimeException(t('invalid_data'));
   if($id>0){
    $old=$pdo->prepare('SELECT name FROM mg_visa_types WHERE id=?');$old->execute([$id]);$before=$old->fetchColumn();if($before===false)throw new RuntimeException(t('not_found'));
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE mg_visa_types SET name=?,is_active=? WHERE id=?')->execute([$name,$active,$id]);
    if($name!==$before)$pdo->prepare('UPDATE mg_employees SET visa_type=? WHERE visa_type=?')->execute([$name,$before]);
    $pdo->commit();
   }else {
    $next=(int)$pdo->query('SELECT COALESCE(MAX(sort_order),0)+10 FROM mg_visa_types')->fetchColumn();
    $pdo->prepare('INSERT INTO mg_visa_types(name,sort_order,is_active) VALUES(?,?,?)')->execute([$name,$next,$active]);
   }
  }elseif($action==='reorder'){
   $position=(int)($_POST['position']??0);
   $pdo->beginTransaction();
   $ids=array_map('intval',$pdo->query('SELECT id FROM mg_visa_types ORDER BY sort_order,id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
   $oldPosition=array_search($id,$ids,true);
   if($oldPosition===false||$position<1||$position>count($ids))throw new RuntimeException(t('invalid_data'));
   array_splice($ids,$oldPosition,1);array_splice($ids,$position-1,0,[$id]);
   $update=$pdo->prepare('UPDATE mg_visa_types SET sort_order=? WHERE id=?');
   foreach($ids as $i=>$itemId)$update->execute([($i+1)*10,$itemId]);
   $pdo->commit();
  }elseif($action==='delete'){
   if($id<1)throw new RuntimeException(t('invalid_data'));
   $s=$pdo->prepare('SELECT name FROM mg_visa_types WHERE id=?');$s->execute([$id]);$name=$s->fetchColumn();if($name===false)throw new RuntimeException(t('not_found'));
   $s=$pdo->prepare('SELECT COUNT(*) FROM mg_employees WHERE visa_type=?');$s->execute([$name]);if((int)$s->fetchColumn())throw new RuntimeException(t('visa_type_in_use'));
   $pdo->prepare('DELETE FROM mg_visa_types WHERE id=?')->execute([$id]);
  }else throw new RuntimeException(t('invalid_data'));
  go_module('admin','visa_types',['ok'=>1]);
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();error_log('Visa statuses: '.$ex->getMessage());$error=$ex instanceof PDOException?t('save_failed'):$ex->getMessage();}
}
$rows=$pdo->query('SELECT v.*, (SELECT COUNT(*) FROM mg_employees e WHERE e.visa_type=v.name) AS employee_count FROM mg_visa_types v ORDER BY v.sort_order,v.id')->fetchAll(PDO::FETCH_ASSOC);$data=[];$visaPositions=[];foreach($rows as $index=>$r){$data[(string)$r['id']]=$r;$visaPositions[(int)$r['id']]=$index+1;}
require __DIR__.'/_layout.php';admin_begin('visa_types_manage','visa_types');?>
<div class="admin-content"><section class="admin-card quiz-manager"><div class="admin-actions"><div><h1><?=e(t('visa_types_manage'))?></h1><p class="muted"><?=e(t('visa_type_manage_note'))?></p></div><button type="button" class="button-main" id="newVisaType">+ <?=e(t('add'))?></button></div>
<?php if($error):?><div class="msg-err"><?=e($error)?></div><?php endif;?><?php result_message('saved');?>
<div class="table-scroll"><table class="hrm-table"><thead><tr><th>ID</th><th><?=e(t('visa_type'))?></th><th><?=e(t('display_order'))?></th><th><?=e(t('status'))?></th><th><?=e(t('employee_count'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=$r['id']?></td><td><?=e($r['name'])?></td><td><form id="visaOrder<?=(int)$r['id']?>" method="post"><?=csrf_field()?><input type="hidden" name="action" value="reorder"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><select name="position" aria-label="<?=e(t('display_order'))?>" onchange="this.form.requestSubmit()" style="width:72px;min-width:72px"><?php for($n=1;$n<=count($rows);$n++):?><option value="<?=$n?>" <?=$n===$visaPositions[(int)$r['id']]?'selected':''?>><?=$n?></option><?php endfor;?></select></form></td><td><?=e(t($r['is_active']?'enabled':'disabled'))?></td><td><?=$r['employee_count']?></td><td class="hrm-actions-cell"><div class="hrm-row-actions"><button type="button" class="button-plain visa-edit" data-id="<?=$r['id']?>"><?=e(t('edit'))?></button><form method="post" onsubmit="return confirm(<?=e(json_encode(t('confirm_delete'),JSON_UNESCAPED_UNICODE))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="button-danger" <?=$r['employee_count']?'disabled':''?>><?=e(t('delete'))?></button></form></div></td></tr><?php endforeach;?></tbody></table></div></section></div>
<dialog class="quiz-dialog quiz-dialog-small" id="visaDialog"><form class="quiz-dialog-form" id="visaForm" method="post"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="visaId" value="0"><div class="quiz-dialog-heading"><h2><?=e(t('visa_types_manage'))?></h2><button type="button" class="quiz-icon-close" id="visaX">×</button></div><div class="quiz-dialog-body"><label><?=e(t('visa_type'))?><input name="name" id="visaName" maxlength="60" required></label><label><input type="checkbox" name="is_active" id="visaActive" value="1" checked> <?=e(t('enabled'))?></label></div><div class="quiz-dialog-footer"><button class="button-plain" type="button" id="visaCancel"><?=e(t('cancel'))?></button><button class="button-main"><?=e(t('save'))?></button></div></form></dialog>
<script type="application/json" id="visaData"><?=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?></script><script>
(()=>{'use strict';const d=document.getElementById('visaDialog'),f=document.getElementById('visaForm'),data=JSON.parse(document.getElementById('visaData').textContent);function open(id){let v=data[id]||null;f.reset();document.getElementById('visaId').value=v?v.id:0;document.getElementById('visaName').value=v?v.name:'';document.getElementById('visaActive').checked=v?Number(v.is_active)===1:true;d.showModal()}document.getElementById('newVisaType').addEventListener('click',()=>open(0));document.querySelectorAll('.visa-edit').forEach(b=>b.addEventListener('click',()=>open(b.dataset.id)));['visaX','visaCancel'].forEach(id=>document.getElementById(id).addEventListener('click',()=>d.close()));})();
</script>
<?php admin_end(); ?>
