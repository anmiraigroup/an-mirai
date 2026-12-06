<?php
require __DIR__.'/core.php';
require_once __DIR__.'/lib/login_2fa.php';require_once __DIR__.'/lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/lib/login_rate_limit.php';
if(user()) { if(can_manage_data()) go_module('admin','dashboard'); go_module('public','member'); }
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $username=trim((string)($_POST['username']??''));$password=(string)($_POST['password']??'');
    try {
        $retryAfter=hrm_login_rate_limit_remaining($username);
        if($retryAfter>0){http_response_code(429);header('Retry-After: '.$retryAfter);$error=hrm_login_rate_limit_message();}
        else{
            $s=db()->prepare('SELECT id,username,password_hash,display_name,role,employee_id,is_active FROM mg_users WHERE username=? LIMIT 1');$s->execute([$username]);$u=$s->fetch();
            if($u && (int)$u['is_active']===1 && strlen($password)<=512 && password_verify($password,$u['password_hash'])){
                hrm_login_rate_limit_success($username);
                $remember=isset($_POST['remember_me'])&&in_array((string)$u['role'],['user','member','admin','super_mod','mod','staff'],true);
                $twoFactor=login_2fa_prepare((int)$u['id'],$remember,lang());
                if($twoFactor['status']==='challenge'){remember_login_forget_current();go('modules/login_verify.php');}
                if($twoFactor['status']==='error')$error=(string)$twoFactor['message'];
                else{
                    session_regenerate_id(true);unset($u['password_hash']);$_SESSION['user']=$u;
                    $_SESSION['csrf']=bin2hex(random_bytes(32));
                    if($remember){try{require_once __DIR__.'/lib/member_accounts.php';$version=member_session_version((int)$u['id']);$_SESSION['member_session_version']=$version;remember_login_issue((int)$u['id'],$version);}catch(Throwable $rememberError){error_log('Remember-login token could not be issued');}}
                    else remember_login_forget_current();
                    if (in_array($u['role'],['admin','super_mod','mod','staff'],true)) go_module('admin','dashboard'); go_module('public','member');
                }
            }
            if(($twoFactor['status']??'')!=='error'){
                hrm_login_rate_limit_failure($username);$retryAfter=hrm_login_rate_limit_remaining($username);
                if($retryAfter>0){http_response_code(429);header('Retry-After: '.$retryAfter);$error=hrm_login_rate_limit_message();}
                else{usleep(200000);$error=t('login_failed');}
            }
        }
    }catch(Throwable $ex){error_log('HRM login: '.$ex->getMessage());$error=t('server_error');}
}
site_head(t('login'));site_nav(); ?>
<link rel="stylesheet" href="<?=e(url('assets/member-remember.css?v=1181'))?>"><main class="wrap narrow"><section class="panel"><h1><?=e(t('login_title',['site'=>site_name()]))?></h1><?php if($error):?><p class="alert"><?=e($error)?></p><?php endif;?><form method="post" action="<?=e(url('login.php'))?>"><?=csrf_field()?>
<label><?=e(t('username'))?><input name="username" autocomplete="username" required maxlength="80"></label>
<label><?=e(t('password'))?><input type="password" name="password" autocomplete="current-password" required></label>
<label class="remember-login-option"><input type="checkbox" name="remember_me" value="1"> <span><?=e(lang()==='ja'?'この端末でログイン状態を保持する':'Ghi nhớ đăng nhập trên thiết bị này')?></span></label><p class="remember-login-hint"><?=e(lang()==='ja'?'パスワードは保存せず、安全なトークンで自動ログインします。':'Không lưu mật khẩu; dùng token bảo mật để tự đăng nhập lại trên thiết bị này.')?></p>
<button class="btn" type="submit"><?=e(t('login'))?></button></form></section></main><?php site_end(); ?>
