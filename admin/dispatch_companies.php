<?php
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/employee_directory.php';employee_directory_ensure_schema();
$adminRole=(string)($admin['role']??'');$error='';$isJa=lang()==='ja';$tr=static fn(string $vi,string $ja):string=>$isJa?$ja:$vi;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();try{$action=(string)($_POST['action']??'');$id=max(0,(int)($_POST['id']??0));
  if($action==='delete'){$pdo->beginTransaction();$pdo->prepare('UPDATE mg_employee_profile SET dispatch_company_id=NULL WHERE dispatch_company_id=?')->execute([$id]);$s=$pdo->prepare('DELETE FROM mg_dispatch_companies WHERE id=?');$s->execute([$id]);$pdo->commit();go_module('admin','dispatch_companies',['ok'=>1]);}
  $name=trim((string)($_POST['name']??''));if($name===''||char_len($name)>180)throw new RuntimeException($tr('Tên công ty không hợp lệ.','会社名が正しくありません。'));
  if($action==='add')$pdo->prepare('INSERT INTO mg_dispatch_companies(name) VALUES(?)')->execute([$name]);
  elseif($action==='edit'&&$id>0)$pdo->prepare('UPDATE mg_dispatch_companies SET name=? WHERE id=?')->execute([$name,$id]);
  else throw new RuntimeException(t('invalid_data'));
  go_module('admin','dispatch_companies',['ok'=>1]);
 }catch(Throwable $ex){error_log('dispatch companies: '.$ex->getMessage());$error=$ex->getMessage();}}
$rows=$pdo->query('SELECT d.id,d.name,d.updated_at,COUNT(p.employee_id) AS employee_count FROM mg_dispatch_companies d LEFT JOIN mg_employee_profile p ON p.dispatch_company_id=d.id GROUP BY d.id ORDER BY d.name')->fetchAll();
require __DIR__.'/_layout.php';admin_begin('employees','dispatch_companies');?>
<div class="admin-content"><section class="admin-card"><h1><?=e($tr('Quản lý công ty phái cử','送り出し機関の管理'))?></h1><p><?=e($tr('Danh mục dùng chung trong hồ sơ lao động.','労働者プロフィールで共通使用する一覧です。'))?></p><?php if($error):?><p class="msg-err"><?=e($error)?></p><?php endif;?><?php if(isset($_GET['ok'])):?><p class="msg-ok"><?=e($tr('Đã lưu thay đổi.','変更を保存しました。'))?></p><?php endif;?>
<form method="post" class="admin-actions"><?=csrf_field()?><input type="hidden" name="action" value="add"><label><?=e($tr('Tên công ty phái cử','送り出し機関名'))?><input name="name" maxlength="180" required></label><button class="button-main" type="submit"><?=e($tr('Thêm công ty','会社を追加'))?></button></form>
<div class="table-scroll"><table class="hrm-table"><thead><tr><th><?=e($tr('Tên công ty','会社名'))?></th><th><?=e($tr('Đang liên kết','利用人数'))?></th><th><?=e($tr('Cập nhật','更新日時'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><form method="post" class="dispatch-edit"><?=csrf_field()?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input name="name" maxlength="180" required value="<?=e($r['name'])?>"><button class="button-plain" type="submit"><?=e(t('save'))?></button></form></td><td><?=(int)$r['employee_count']?></td><td><?=e($r['updated_at'])?></td><td><form method="post" onsubmit="return confirm('<?=e($tr('Xóa công ty phái cử này? Hồ sơ liên quan sẽ bỏ liên kết.','この機関を削除しますか？プロフィールの関連付けは解除されます。'))?>')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="button-plain" type="submit"><?=e(t('delete'))?></button></form></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="4"><?=e($tr('Chưa có công ty phái cử.','送り出し機関はまだ登録されていません。'))?></td></tr><?php endif;?></tbody></table></div></section></div>
<style>.dispatch-edit{display:flex;gap:8px}.dispatch-edit input{min-width:220px}.admin-actions label{display:grid;gap:4px}</style><?php admin_end(); ?>
