<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();require_once __DIR__.'/../lib/google_oauth.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit('Method not allowed');}verify_csrf();remember_login_forget_current();
try{
 $cfg=cms_google_config();if(!$cfg['enabled']||$cfg['client_id']===''||$cfg['secret']===''||!cms_google_redirect_valid($cfg['redirect_uri']))throw new RuntimeException('Google login is not configured');
 $attempts=$_SESSION['google_start_attempts']??['time'=>time(),'count'=>0];if(time()-(int)$attempts['time']>600)$attempts=['time'=>time(),'count'=>0];$attempts['count']++;$_SESSION['google_start_attempts']=$attempts;if($attempts['count']>10)throw new RuntimeException('Google login rate limit');
 $pending=['state'=>bin2hex(random_bytes(32)),'nonce'=>bin2hex(random_bytes(32)),'verifier'=>rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'='),'time'=>time()];$_SESSION['google_pending']=$pending;
 $params=['client_id'=>$cfg['client_id'],'redirect_uri'=>$cfg['redirect_uri'],'response_type'=>'code','scope'=>'openid email profile','state'=>$pending['state'],'nonce'=>$pending['nonce'],'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$pending['verifier'],true)),'+/','-_'),'='),'code_challenge_method'=>'S256','prompt'=>'select_account'];
 header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params,'','&',PHP_QUERY_RFC3986),true,303);exit;
}catch(Throwable $error){error_log('Google login start failed');$_SESSION['google_login_error']=lang()==='ja'?'Googleログインを開始できません。管理者にお問い合わせください。':'Chưa thể đăng nhập Google. Vui lòng liên hệ quản trị.';go('modules/user_login.php');}
