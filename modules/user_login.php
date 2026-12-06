<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/login_2fa.php';require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();require_once __DIR__.'/../lib/v094_compat.php';require_once __DIR__.'/../lib/site_runtime.php';
require_once __DIR__.'/../lib/login_rate_limit.php';
if(user()){if(in_array((string)(user()['role']??''),['admin','super_mod','mod','staff'],true))go_module('admin','dashboard');cms_maintenance_guard();go_module('public','member');}
$error=(string)($_SESSION['google_login_error']??'');unset($_SESSION['google_login_error']);if(isset($_GET['session'])&&(string)$_GET['session']==='revoked')$error=lang()==='ja'?'セキュリティ上の理由で再ログインが必要です。':'Phiên đăng nhập đã bị thu hồi. Vui lòng đăng nhập lại.';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$email=strtolower(trim((string)($_POST['email']??$_POST['username']??'')));$password=(string)($_POST['password']??'');
 try{
  $q=db()->prepare('SELECT id,username,password_hash,display_name,role,employee_id,is_active FROM mg_users WHERE LOWER(email)=? LIMIT 2');$q->execute([$email]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);$account=count($matches)===1?$matches[0]:null;
  if(!$account&&count($matches)===0){$q=db()->prepare("SELECT id,username,password_hash,display_name,role,employee_id,is_active FROM mg_users WHERE (email IS NULL OR email='') AND LOWER(username)=? LIMIT 2");$q->execute([$email]);$legacyMatches=$q->fetchAll(PDO::FETCH_ASSOC);$account=count($legacyMatches)===1?$legacyMatches[0]:null;}
  $defaultPasswordPending=$account&&(int)$account['is_active']===1&&in_array((string)$account['role'],['user','member'],true)&&member_force_change_required((int)$account['id'])&&password_verify(member_default_password(),(string)$account['password_hash']);
  $retryAfter=hrm_login_rate_limit_remaining($email,(bool)$defaultPasswordPending);
  if($retryAfter>0){http_response_code(429);header('Retry-After: '.$retryAfter);$error=hrm_login_rate_limit_message();}
  else{
   if($account&&(int)$account['is_active']===1&&strlen($password)<=512&&password_verify($password,$account['password_hash'])){
    hrm_login_rate_limit_success($email);
    $remember=isset($_POST['remember_me'])&&in_array((string)$account['role'],['user','member','admin','super_mod','mod','staff'],true);
    $twoFactor=login_2fa_prepare((int)$account['id'],$remember,lang());
    if($twoFactor['status']==='challenge'){remember_login_forget_current();go('modules/login_verify.php');}
    if($twoFactor['status']==='error'){$error=(string)$twoFactor['message'];}
    else{
     session_regenerate_id(true);unset($account['password_hash'],$account['is_active']);$_SESSION['user']=$account;$_SESSION['csrf']=bin2hex(random_bytes(32));if(in_array((string)$account['role'],['user','member'],true))$_SESSION['member_session_version']=member_session_version((int)$account['id']);if($remember){try{$version=member_session_version((int)$account['id']);$_SESSION['member_session_version']=$version;remember_login_issue((int)$account['id'],$version);}catch(Throwable $rememberError){error_log('Remember-login token could not be issued');}}else remember_login_forget_current();unset($_SESSION['hrm_login_history_user']);
     if(in_array((string)($account['role']??''),['admin','super_mod','mod','staff'],true))go_module('admin','dashboard');cms_maintenance_guard();go_module('public','member');
    }
   }
   if(($twoFactor['status']??'')!=='error'){hrm_login_rate_limit_failure($email,(bool)$defaultPasswordPending);$retryAfter=hrm_login_rate_limit_remaining($email,(bool)$defaultPasswordPending);
    if($retryAfter>0){http_response_code(429);header('Retry-After: '.$retryAfter);$error=hrm_login_rate_limit_message();}else{usleep(200000);$error=t('login_failed');}}
  }
 }catch(Throwable $ex){error_log('CMS login failed');$error=t('server_error');}
}
v094_site_head(t('login'));v0922_site_nav(); ?>
<link rel="stylesheet" href="<?=e(url('assets/registration.css?v=1180'))?>"><link rel="stylesheet" href="<?=e(url('assets/member-remember.css?v=1180'))?>">
<main class="wrap narrow"><section class="panel reg-panel"><h1><?=e(t('login_title',['site'=>site_name()]))?></h1><?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?>
<?php if(cms_is_maintenance()):?><p class="alert"><?=e(lang()==='ja'?'メンテナンス中です。管理者のみログインできます。':'Website đang bảo trì. Trang đăng nhập vẫn mở để Admin vào quản trị.')?></p><?php endif;?>
<form method="post"><?=csrf_field()?><label><?=e(lang()==='ja'?'メールアドレスまたはユーザー名':'Email hoặc tên đăng nhập')?><input type="text" name="email" autocomplete="username" maxlength="190" required></label><label><?=e(t('password'))?><input type="password" name="password" autocomplete="current-password" maxlength="512" required></label><label class="remember-login-option"><input type="checkbox" name="remember_me" value="1"> <span><?=e(lang()==='ja'?'この端末でログイン状態を保持する':'Ghi nhớ đăng nhập trên thiết bị này')?></span></label><p class="remember-login-hint"><?=e(lang()==='ja'?'パスワード自体は保存せず、安全なトークンで自動ログインします。':'Không lưu mật khẩu dạng đọc được; dùng token bảo mật để tự đăng nhập lại. Thời hạn tối đa do Admin cấu hình.')?></p><button type="submit" class="btn"><?=e(t('login'))?></button></form>
<?php if(site_setting('member_password_reset_enabled','0')==='1'):?><p class="member-forgot-link"><a href="<?=e(url('modules/forgot_password.php'))?>"><?=e(lang()==='ja'?'パスワードを忘れた場合':'Quên mật khẩu?')?></a></p><?php endif;?>
<?php if(site_setting('google_login_enabled','0')==='1'):?><form class="cms-google-login" method="post" action="<?=e(url('modules/google_login.php'))?>"><?=csrf_field()?><button type="submit" class="btn secondary"><strong aria-hidden="true">G</strong> <?=e(lang()==='ja'?'Google / Gmailでログイン':'Đăng nhập bằng Google/Gmail')?></button></form><?php endif;?></section></main><?php site_end(); ?>
