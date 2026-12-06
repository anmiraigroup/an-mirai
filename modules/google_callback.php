<?php
require_once __DIR__.'/../core.php';require_once __DIR__.'/../lib/login_2fa.php';require_once __DIR__.'/../lib/google_oauth.php';require_once __DIR__.'/../lib/site_runtime.php';
try{
 $pending=cms_google_take_state($_GET['state']??null);
 if(isset($_GET['error']))throw new RuntimeException('Google login cancelled');$code=$_GET['code']??null;if(!is_string($code)||$code===''||strlen($code)>4096)throw new RuntimeException('Missing Google authorization code');
 $cfg=cms_google_config();if(!$cfg['enabled']||!cms_google_redirect_valid($cfg['redirect_uri']))throw new RuntimeException('Google login disabled');
 $token=cms_google_http('https://oauth2.googleapis.com/token',['code'=>$code,'client_id'=>$cfg['client_id'],'client_secret'=>$cfg['secret'],'redirect_uri'=>$cfg['redirect_uri'],'grant_type'=>'authorization_code','code_verifier'=>$pending['verifier']]);
 if(!is_string($token['id_token']??null))throw new RuntimeException('Missing Google identity token');
 $certs=cms_google_http('https://www.googleapis.com/oauth2/v1/certs');$claims=cms_google_verify_token($token['id_token'],$cfg['client_id'],$pending['nonce'],$certs);unset($token,$certs);
 $account=cms_google_account($claims);
 if(cms_is_maintenance()&&!in_array((string)$account['role'],['admin','super_mod','mod','staff'],true))throw new RuntimeException('Public website maintenance');
 $twoFactor=login_2fa_prepare((int)$account['id'],false,lang());if($twoFactor['status']==='challenge')go('modules/login_verify.php');if($twoFactor['status']==='error')throw new RuntimeException('Email verification could not be started');
 session_regenerate_id(true);$_SESSION['user']=$account;$_SESSION['csrf']=bin2hex(random_bytes(32));if(in_array((string)$account['role'],['user','member'],true))$_SESSION['member_session_version']=member_session_version((int)$account['id']);unset($_SESSION['hrm_login_history_user']);
 if(in_array((string)($account['role']??''),['admin','super_mod','mod','staff'],true))go_module('admin','dashboard');go_module('public','member');
}catch(Throwable $error){error_log('Google callback: '.$error->getMessage());$_SESSION['google_login_error']=lang()==='ja'?'Googleログインが完了しませんでした。有効なアカウントに登録されたGmailをご利用ください。':'Chưa đăng nhập được. Hãy dùng Gmail đã đăng ký với tài khoản đang hoạt động; website có thể đang bảo trì.';go('modules/user_login.php');}
