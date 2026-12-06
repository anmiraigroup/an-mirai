<?php
/** Comments moderation: Admin may edit/delete all, Mod only their own. */
require __DIR__.'/_init.php';require_once __DIR__.'/../lib/management_records.php';
$error='';$authId=(int)$admin['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $action=(string)($_POST['action']??'');$id=(int)($_POST['id']??0);if($id<1)throw new RuntimeException(mr_t('bad_id'));
  $q=$pdo->prepare('SELECT id,user_id,record_id FROM mg_management_comments WHERE id=?');$q->execute([$id]);$found=$q->fetch();if(!$found)throw new RuntimeException(mr_t('comment_not_found'));
  if(!mr_admin() && (int)$found['user_id']!==$authId)throw new RuntimeException(mr_t('comment_own'));
  if($action==='edit'){
   $msg=trim((string)($_POST['comment_text']??''));if($msg===''||char_len($msg)>3000)throw new RuntimeException(mr_t('comment_limit'));
   $pdo->prepare('UPDATE mg_management_comments SET comment_text=? WHERE id=?')->execute([$msg,$id]);
  }elseif($action==='delete'){$pdo->prepare('DELETE FROM mg_management_comments WHERE id=?')->execute([$id]);}
  else throw new RuntimeException(mr_t('invalid_action'));
  go_module('admin','management_comments',['record'=>(int)$found['record_id'],'ok'=>1]);
 }catch(Throwable $e){error_log('ESCO comment management: '.$e->getMessage());$error=$e instanceof PDOException?mr_t('db_comment_error'):$e->getMessage();}
}
$record=max(0,(int)($_GET['record']??0));$q=trim((string)($_GET['q']??''));$page=max(1,(int)($_GET['p']??1));
$conditions=[];$params=[];if($record>0){$conditions[]='x.record_id=?';$params[]=$record;}
if($q!==''){$conditions[]='(x.comment_text LIKE ? OR u.display_name LIKE ? OR r.subject_name LIKE ?)';$like='%'.(function_exists('mb_substr')?mb_substr($q,0,80):substr($q,0,80)).'%';array_push($params,$like,$like,$like);}
$where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
$from=' FROM mg_management_comments x JOIN mg_management_records r ON r.id=x.record_id LEFT JOIN mg_users u ON u.id=x.user_id';
$s=$pdo->prepare('SELECT COUNT(*)'.$from.$where);$s->execute($params);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/40));$page=min($page,$pages);
$s=$pdo->prepare('SELECT x.id,x.record_id,x.user_id,x.comment_text,x.created_at,x.updated_at,r.subject_name,u.display_name,u.username'.$from.$where.' ORDER BY x.created_at DESC,x.id DESC LIMIT 40 OFFSET '.(($page-1)*40));$s->execute($params);$rows=$s->fetchAll();
require __DIR__.'/_layout.php';admin_begin('management_comments','management_comments');
?>
<link rel="stylesheet" href="<?=e(url('assets/management-records.css'))?>?v=0930">
<div class="admin-content mr-page"><section class="admin-card"><div class="mr-head"><div><h1><?=e(mr_t('comments'))?></h1><p class="muted"><?=e(mr_t('comments_intro'))?></p></div><span class="mr-pill"><?=number_format($total)?> <?=e(mr_t('comment_count'))?></span></div>
<?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?><?php result_message('saved'); ?>
<form class="mr-filter" method="get"><label><?=e(mr_t('search'))?><input name="q" type="search" value="<?=e($q)?>" placeholder="<?=e(mr_t('search_placeholder'))?>"></label><label><?=e(mr_t('record_id'))?><input type="number" min="0" name="record" value="<?=$record?:''?>" placeholder="<?=e(mr_t('all'))?>"></label><button class="button-main"><?=e(mr_t('search'))?></button><a class="button-plain" href="<?=e(module_url('admin','management_comments'))?>"><?=e(mr_t('reset'))?></a></form>
<div class="table-scroll"><table class="hrm-table"><thead><tr><th><?=e(mr_t('comment_date'))?></th><th><?=e(mr_t('record'))?></th><th><?=e(mr_t('comment_author'))?></th><th><?=e(mr_t('comment_text'))?></th><th><?=e(mr_t('action'))?></th></tr></thead><tbody>
<?php foreach($rows as $x):$may=mr_admin()||(int)$x['user_id']===$authId;?><tr><td><?=e($x['created_at'])?></td><td><a href="<?=e(module_url('admin','management_records',['view'=>$x['record_id']],'comments'))?>">#<?=(int)$x['record_id']?> <?=e($x['subject_name'])?></a></td><td><?=e($x['display_name']?:$x['username']?:mr_t('legacy_user'))?></td><td style="max-width:440px;white-space:pre-wrap;overflow-wrap:anywhere"><?=e($x['comment_text'])?></td><td><?php if($may):?><div class="mr-row-actions"><button type="button" class="button-plain" data-comment-edit="<?=(int)$x['id']?>"><?=e(mr_t('edit'))?></button><form method="post" onsubmit="return confirm(<?=e(json_encode(mr_t('confirm_delete_comment'),JSON_UNESCAPED_UNICODE|JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$x['id']?>"><button class="button-danger"><?=e(mr_t('delete'))?></button></form></div><?php else:?>—<?php endif;?></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="5"><?=e(mr_t('empty'))?></td></tr><?php endif;?></tbody></table></div>
<p class="muted"><?=e(mr_t('page'))?> <?=$page?> / <?=$pages?> <?php if($page>1):?><a href="<?=e(module_url('admin','management_comments',['q'=>$q,'record'=>$record,'p'=>$page-1]))?>">← <?=e(mr_t('previous'))?></a><?php endif;?> <?php if($page<$pages):?><a href="<?=e(module_url('admin','management_comments',['q'=>$q,'record'=>$record,'p'=>$page+1]))?>"><?=e(mr_t('next'))?> →</a><?php endif;?></p>
</section></div>
<dialog class="mr-dialog" id="mr-comment-dialog" aria-label="<?=e(mr_t('comment_edit'))?>"><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="0"><header><h2><?=e(mr_t('comment_edit'))?></h2><button type="button" data-close class="button-plain" aria-label="<?=e(mr_t('cancel'))?>">✕</button></header><div class="mr-body"><textarea name="comment_text" rows="7" maxlength="3000" required style="width:100%;box-sizing:border-box"></textarea></div><footer><button type="button" class="button-plain" data-close><?=e(mr_t('cancel'))?></button><button class="button-main"><?=e(mr_t('comment_save'))?></button></footer></form></dialog>
<script type="application/json" id="mr-comment-data"><?=json_encode(array_column($rows,'comment_text','id'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>(()=>{const dialog=document.getElementById('mr-comment-dialog');const form=dialog.querySelector('form');const data=JSON.parse(document.getElementById('mr-comment-data').textContent);document.querySelectorAll('[data-comment-edit]').forEach(btn=>btn.addEventListener('click',()=>{form.elements.namedItem('id').value=btn.dataset.commentEdit;form.elements.namedItem('comment_text').value=data[btn.dataset.commentEdit]||'';dialog.showModal()}));dialog.querySelectorAll('[data-close]').forEach(btn=>btn.addEventListener('click',()=>dialog.close()))})()</script>
<?php admin_end();
