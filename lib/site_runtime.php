<?php
require_once __DIR__.'/member_accounts.php';
function cms_theme_options():array{return ['system'=>['Theo thiết bị','システム'],'light'=>['Sáng','ライト'],'dark'=>['Tối','ダーク'],'wood'=>['Màu gỗ','木目'],'sky'=>['Xanh da trời','スカイブルー'],'pink'=>['Hồng pastel','ピンク'],'classic'=>['Classic','クラシック'],'sunset'=>['Đỏ hoàng hôn','夕焼けレッド'],'anmirai'=>['AnMirai Nhật Bản','AnMirai 日本スタイル']];}
function cms_is_maintenance():bool{return site_setting('maintenance_enabled','0')==='1';}
function cms_admin_can_bypass():bool {
 $account=user();if(!$account||empty($account['id']))return false;
 $q=db()->prepare('SELECT role,is_active FROM mg_users WHERE id=?');$q->execute([(int)$account['id']]);$fresh=$q->fetch(PDO::FETCH_ASSOC);
 return $fresh&&(int)$fresh['is_active']===1&&$fresh['role']==='admin';
}
function cms_maintenance_guard():void {
 $account=user();
 if($account&&in_array((string)($account['role']??''),['user','member'],true)){
  $uid=(int)$account['id'];
  if(!member_validate_session($uid)){unset($_SESSION['user'],$_SESSION['member_session_version']);session_regenerate_id(true);go('modules/user_login.php?session=revoked');}
  if(basename((string)($_SERVER['SCRIPT_NAME']??''))!=='change_password.php'&&member_force_change_required($uid))go('modules/change_password.php');
 }
 if(!cms_is_maintenance()||cms_admin_can_bypass())return;
 http_response_code(503);header('Retry-After: 3600');header('Cache-Control: no-store, private');
 $ja=lang()==='ja';$message=site_setting('maintenance_message', $ja?'ただいまメンテナンス中です。しばらくしてから再度アクセスしてください。':'Website đang bảo trì. Vui lòng quay lại sau.');
 echo '<!doctype html><html lang="'.e(lang()).'"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e(site_name()).'</title><body style="margin:0;background:#f0f5fb;color:#24344d;font:16px/1.6 system-ui"><main style="max-width:600px;margin:12vh auto;padding:32px;background:white;border-radius:18px;box-shadow:0 12px 40px #14233d18"><h1>'.e($ja?'メンテナンス中':'Website đang bảo trì').'</h1><p style="white-space:pre-wrap">'.e($message).'</p><a href="'.e(url('modules/user_login.php')).'">'.e($ja?'管理者ログイン':'Đăng nhập quản trị').'</a></main></body></html>';exit;
}
