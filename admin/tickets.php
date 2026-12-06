<?php
/** ESCO contact requests – Admin/Mod management. */
require __DIR__.'/_init.php';
$role=(string)($admin['role']??'');$isAdmin=$role==='admin';$error='';
function ct_trunc(string $v,int $n):string{return function_exists('mb_substr')?mb_substr($v,0,$n,'UTF-8'):substr($v,0,$n);}
function ct_text(string $vi,string $ja):string{return lang()==='ja'?$ja:$vi;}
function ct_state(string $status):string{return match($status){'new'=>ct_text('Mới gửi','新規受付'),'in_progress'=>ct_text('Đang xử lý','対応中'),'closed'=>ct_text('Hoàn thành','完了'),default=>$status};}
function ct_class(string $status):string{return match($status){'new'=>'ct-new','in_progress'=>'ct-progress','closed'=>'ct-done',default=>''};}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $action=(string)($_POST['action']??'save');$id=max(0,(int)($_POST['id']??0));
  if($id<1)throw new RuntimeException(ct_text('Không tìm thấy yêu cầu.','依頼が見つかりません。'));
  if($action==='delete'){
   if(!$isAdmin)throw new RuntimeException(ct_text('Chỉ Admin có thể xóa.','削除はAdminのみ可能です。'));
   $stmt=$pdo->prepare('DELETE FROM mg_contact_tickets WHERE id=?');$stmt->execute([$id]);
   if($stmt->rowCount()!==1)throw new RuntimeException(ct_text('Yêu cầu không tồn tại.','依頼が存在しません。'));
   go_module('admin','tickets',['ok'=>1]);
  }
  if($action!=='save')throw new RuntimeException(t('invalid_data'));
  $reply=trim((string)($_POST['reply']??''));$status=(string)($_POST['status']??'');
  if(!in_array($status,['new','in_progress','closed'],true)||char_len($reply)>5000)throw new RuntimeException(t('invalid_data'));
  if($isAdmin){
   $subject=trim((string)($_POST['subject']??''));$message=trim((string)($_POST['message']??''));
   if($subject===''||char_len($subject)>180||char_len($message)<3||char_len($message)>5000)throw new RuntimeException(t('invalid_data'));
   $stmt=$pdo->prepare('UPDATE mg_contact_tickets SET subject=?,message=?,admin_reply=?,status=? WHERE id=?');
   $stmt->execute([$subject,$message,$reply,$status,$id]);
  }else{
   $stmt=$pdo->prepare('UPDATE mg_contact_tickets SET admin_reply=?,status=? WHERE id=?');
   $stmt->execute([$reply,$status,$id]);
  }
  go_module('admin','tickets',['ok'=>1]);
 }catch(Throwable $ex){error_log('ESCO ticket manage: '.$ex->getMessage());$error=$ex->getMessage();}
}
$q=trim((string)($_GET['q']??''));if(char_len($q)>120)$q=ct_trunc($q,120);
$status=(string)($_GET['status']??'');if(!in_array($status,['new','in_progress','closed'],true))$status='';
$page=min(10000,max(1,(int)($_GET['page']??1)));$where=' WHERE 1=1';$args=[];
if($status!==''){$where.=' AND t.status=?';$args[]=$status;}
if($q!==''){$where.=' AND (t.subject LIKE ? OR t.message LIKE ? OR u.display_name LIKE ? OR c.name LIKE ?)';for($k=0;$k<4;$k++)$args[]='%'.$q.'%';}
$join=' FROM mg_contact_tickets t JOIN mg_users u ON u.id=t.user_id LEFT JOIN mg_employees e ON e.id=u.employee_id LEFT JOIN mg_companies c ON c.id=e.company_id';
$counter=$pdo->prepare('SELECT COUNT(*)'.$join.$where);$counter->execute($args);$total=(int)$counter->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
$stmt=$pdo->prepare('SELECT t.*,u.display_name,u.username,c.name company_name'.$join.$where.' ORDER BY t.created_at DESC,t.id DESC LIMIT 20 OFFSET '.(($page-1)*20));$stmt->execute($args);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
$totals=$pdo->query("SELECT status,COUNT(*) n FROM mg_contact_tickets GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
function ct_page_url(int $page,string $q,string $status):string{return module_url('admin','tickets',array_filter(['q'=>$q,'status'=>$status,'page'=>$page],static fn($v)=>$v!==''));}
require __DIR__.'/_layout.php';admin_begin('tickets','tickets');
?>
<link rel="stylesheet" href="<?=e(url('assets/contact-esco.css'))?>?v=0952">
<div class="admin-content ct-page">
 <header class="ct-head"><div><h1><?=e(t('tickets'))?></h1><p><?=e(ct_text('Tiếp nhận và xử lý yêu cầu từ người lao động.','労働者からの連絡依頼を管理します。'))?></p></div><a class="button-main" href="<?=e(module_url('admin','ticket_stats'))?>"><?=e(ct_text('Xem thống kê','統計を見る'))?></a></header>
 <?php if($error):?><div class="ct-alert ct-error" role="alert"><?=e($error)?></div><?php endif;?>
 <?php if(isset($_GET['ok'])):?><div class="ct-alert ct-success"><?=e(ct_text('Đã cập nhật yêu cầu.','依頼を更新しました。'))?></div><?php endif;?>
 <div class="ct-metrics">
 <?php foreach(['new','in_progress','closed'] as $st):?><div class="ct-metric"><small><?=e(ct_state($st))?></small><strong><?=number_format((int)($totals[$st]??0))?></strong></div><?php endforeach;?></div>
 <section class="ct-card"><form method="get" class="ct-filters"><label><?=e(ct_text('Tìm tên / công ty / nội dung','氏名・会社・内容を検索'))?><input name="q" value="<?=e($q)?>" maxlength="120" placeholder="<?=e(ct_text('Nhập từ khóa','キーワード'))?>"></label><label><?=e(ct_text('Trạng thái','対応状況'))?><select name="status"><option value=""><?=e(ct_text('Tất cả','すべて'))?></option><?php foreach(['new','in_progress','closed'] as $st):?><option value="<?=e($st)?>" <?=$st===$status?'selected':''?>><?=e(ct_state($st))?></option><?php endforeach;?></select></label><button class="ct-btn ct-primary" type="submit"><?=e(ct_text('Tìm kiếm','検索'))?></button><a class="ct-btn" href="<?=e(module_url('admin','tickets'))?>"><?=e(ct_text('Xóa lọc','解除'))?></a></form>
 <div class="ct-table-wrap"><table class="ct-table"><thead><tr><th>ID</th><th><?=e(ct_text('Người lao động','労働者'))?></th><th><?=e(ct_text('Tiêu đề và nội dung','件名・内容'))?></th><th><?=e(ct_text('Ngày gửi','申請日時'))?></th><th><?=e(ct_text('Trạng thái','対応状況'))?></th><th><?=e(ct_text('Thao tác','操作'))?></th></tr></thead><tbody>
 <?php foreach($rows as $r):?><tr><td>#<?=(int)$r['id']?></td><td><strong><?=e($r['display_name'])?></strong><small><?=e($r['company_name']?:$r['username'])?></small></td><td class="ct-summary"><strong><?=e($r['subject'])?></strong><p><?=e(ct_trunc((string)$r['message'],110))?><?=char_len((string)$r['message'])>110?'…':''?></p></td><td class="ct-nowrap"><?=e($r['created_at'])?></td><td><span class="ct-badge <?=e(ct_class($r['status']))?>"><?=e(ct_state($r['status']))?></span></td><td><button type="button" class="ct-btn ct-small" data-ct-toggle="ct-edit-<?=(int)$r['id']?>" aria-expanded="false"><?=e(ct_text('Chi tiết / Sửa','詳細・編集'))?></button></td></tr>
 <tr id="ct-edit-<?=(int)$r['id']?>" class="ct-edit-row" hidden><td colspan="6"><div class="ct-edit-panel"><form method="post" class="ct-form"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
 <div class="ct-form-grid"><label><?=e(ct_text('Tiêu đề','件名'))?><input name="subject" maxlength="180" required value="<?=e($r['subject'])?>" <?=$isAdmin?'':'readonly'?>></label><label><?=e(ct_text('Trạng thái','対応状況'))?><select name="status"><?php foreach(['new','in_progress','closed'] as $st):?><option value="<?=e($st)?>" <?=$st===$r['status']?'selected':''?>><?=e(ct_state($st))?></option><?php endforeach;?></select></label></div>
 <label><?=e(ct_text('Nội dung yêu cầu','依頼内容'))?><textarea name="message" rows="4" maxlength="5000" required <?=$isAdmin?'':'readonly'?>><?=e($r['message'])?></textarea></label>
 <label><?=e(ct_text('Phản hồi của ESCO','ESCOからの返信'))?><textarea name="reply" rows="4" maxlength="5000"><?=e($r['admin_reply']??'')?></textarea></label>
 <div class="ct-actions"><button type="submit" class="ct-btn ct-primary"><?=e(ct_text('Lưu thay đổi','変更を保存'))?></button></div></form>
 <?php if($isAdmin):?><form class="ct-delete-form" method="post" data-ct-confirm="<?=e(ct_text('Xóa vĩnh viễn yêu cầu này?','この依頼を完全に削除しますか？'))?>"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="ct-btn ct-danger" type="submit"><?=e(ct_text('Xóa yêu cầu','依頼を削除'))?></button></form><?php endif;?></div></td></tr>
 <?php endforeach;?><?php if(!$rows):?><tr><td colspan="6"><?=e(ct_text('Không có yêu cầu phù hợp.','該当する依頼はありません。'))?></td></tr><?php endif;?></tbody></table></div>
 <div class="ct-pager"><small><?=e(ct_text('Tổng số: ','合計：')).$total?> · <?=$page?>/<?=$pages?></small><div><?php if($page>1):?><a class="ct-btn ct-small" href="<?=e(ct_page_url($page-1,$q,$status))?>">←</a><?php endif;?><?php if($page<$pages):?><a class="ct-btn ct-small" href="<?=e(ct_page_url($page+1,$q,$status))?>">→</a><?php endif;?></div></div></section>
</div><script src="<?=e(url('assets/contact-esco.js'))?>?v=0951" defer></script>
<?php admin_end(); ?>
