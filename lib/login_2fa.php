<?php
declare(strict_types=1);

function login_2fa_enabled():bool { return site_setting('member_email_2fa_enabled','0')==='1'; }

function login_2fa_ensure_schema():void {
    static $ready=false;if($ready)return;
    $pdo=db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_login_2fa_challenges (challenge_hash CHAR(64) NOT NULL PRIMARY KEY,user_id INT UNSIGNED NOT NULL,code_hash CHAR(64) NOT NULL,expires_at BIGINT UNSIGNED NOT NULL,attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,remember_me TINYINT(1) NOT NULL DEFAULT 0,language_code VARCHAR(24) NOT NULL,created_at BIGINT UNSIGNED NOT NULL,used_at BIGINT UNSIGNED NULL,KEY idx_login_2fa_user(user_id,expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_login_2fa_trusted_devices (selector CHAR(32) NOT NULL PRIMARY KEY,user_id INT UNSIGNED NOT NULL,validator_hash CHAR(64) NOT NULL,expires_at BIGINT UNSIGNED NOT NULL,created_at BIGINT UNSIGNED NOT NULL,last_used_at BIGINT UNSIGNED NULL,KEY idx_login_2fa_device_user(user_id),KEY idx_login_2fa_device_expiry(expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_login_2fa_mail_limits (rate_hash CHAR(64) NOT NULL PRIMARY KEY,sent_at BIGINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}

function login_2fa_key():string { require_once __DIR__.'/google_oauth.php';return cms_google_key(); }
function login_2fa_cookie_name():string { return 'esco_login_device'; }
function login_2fa_cookie_secure():bool { require_once __DIR__.'/remember_login.php';return remember_login_secure(); }
function login_2fa_clear_cookie():void {
    setcookie(login_2fa_cookie_name(),'',['expires'=>time()-3600,'path'=>app_base(),'secure'=>login_2fa_cookie_secure(),'httponly'=>true,'samesite'=>'Lax']);unset($_COOKIE[login_2fa_cookie_name()]);
}
function login_2fa_device_raw():string { return (string)($_COOKIE[login_2fa_cookie_name()]??''); }
function login_2fa_device_set_cookie(string $value,int $expires):void {
    setcookie(login_2fa_cookie_name(),$value,['expires'=>$expires,'path'=>app_base(),'secure'=>login_2fa_cookie_secure(),'httponly'=>true,'samesite'=>'Lax']);$_COOKIE[login_2fa_cookie_name()]=$value;
}
function login_2fa_trusted_device_lifetime():int { return 30*86400; }

function login_2fa_device_is_trusted(int $userId):bool {
    $raw=login_2fa_device_raw();if($raw==='')return false;
    if(!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$raw,$m)){login_2fa_clear_cookie();return false;}
    login_2fa_ensure_schema();$q=db()->prepare('SELECT validator_hash,expires_at FROM mg_login_2fa_trusted_devices WHERE selector=? AND user_id=? LIMIT 1');$q->execute([$m[1],$userId]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row||(int)$row['expires_at']<=time()){if($row)db()->prepare('DELETE FROM mg_login_2fa_trusted_devices WHERE selector=?')->execute([$m[1]]);login_2fa_clear_cookie();return false;}
    if(!hash_equals((string)$row['validator_hash'],hash('sha256',$m[2]))){login_2fa_clear_cookie();return false;}
    $validator=bin2hex(random_bytes(32));$update=db()->prepare('UPDATE mg_login_2fa_trusted_devices SET validator_hash=?,last_used_at=? WHERE selector=? AND user_id=? AND validator_hash=? AND expires_at>?');$update->execute([hash('sha256',$validator),time(),$m[1],$userId,hash('sha256',$m[2]),time()]);
    if($update->rowCount()!==1){login_2fa_clear_cookie();return false;}
    login_2fa_device_set_cookie($m[1].'.'.$validator,(int)$row['expires_at']);return true;
}

function login_2fa_trust_current_device(int $userId):void {
    if($userId<1)return;login_2fa_ensure_schema();$old=login_2fa_device_raw();if(preg_match('/^([a-f0-9]{32})\./D',$old,$m))db()->prepare('DELETE FROM mg_login_2fa_trusted_devices WHERE selector=?')->execute([$m[1]]);
    $selector=bin2hex(random_bytes(16));$validator=bin2hex(random_bytes(32));$expires=time()+login_2fa_trusted_device_lifetime();
    db()->prepare('DELETE FROM mg_login_2fa_trusted_devices WHERE expires_at<=?')->execute([time()]);
    db()->prepare('INSERT INTO mg_login_2fa_trusted_devices(selector,user_id,validator_hash,expires_at,created_at) VALUES(?,?,?,?,?)')->execute([$selector,$userId,hash('sha256',$validator),$expires,time()]);
    login_2fa_device_set_cookie($selector.'.'.$validator,$expires);
}

function login_2fa_revoke_user(int $userId):void {
    if($userId<1)return;
    foreach(['mg_login_2fa_trusted_devices','mg_login_2fa_challenges'] as $table){try{db()->prepare('DELETE FROM '.$table.' WHERE user_id=?')->execute([$userId]);}catch(PDOException $error){if((string)$error->getCode()!=='42S02')throw $error;}}
}

function login_2fa_role_area(string $role):string { return in_array($role,['admin','super_mod','mod','staff'],true)?'admin':'public'; }

function login_2fa_locale(int $userId,string $role,?string $requested=null):string {
    $enabled=language_all_languages(false);$area=login_2fa_role_area($role);
    if($userId>0&&language_table_exists('mg_language_preferences')){try{$q=db()->prepare('SELECT language_code FROM mg_language_preferences WHERE user_id=? AND area=? LIMIT 1');$q->execute([$userId,$area]);$saved=(string)$q->fetchColumn();if(isset($enabled[$saved]))return $saved;}catch(Throwable $e){}}
    if($requested!==null&&isset($enabled[$requested]))return $requested;
    return language_default_code();
}

function login_2fa_send_slot(int $userId,string $email):bool {
    $key=hash_hmac('sha256','login-2fa-email:'.$userId.':'.strtolower(trim($email)),login_2fa_key());$pdo=db();
    $pdo->prepare('INSERT IGNORE INTO mg_login_2fa_mail_limits(rate_hash,sent_at) VALUES(?,0)')->execute([$key]);
    $update=$pdo->prepare('UPDATE mg_login_2fa_mail_limits SET sent_at=? WHERE rate_hash=? AND sent_at<=?');$now=time();$update->execute([$now,$key,$now-60]);
    if($update->rowCount()!==1)return false;
    if(random_int(1,100)===1)$pdo->exec('DELETE FROM mg_login_2fa_mail_limits WHERE sent_at<'.($now-2592000).' LIMIT 1000');
    return true;
}

function login_2fa_send_code_email(string $email,string $code,string $locale):bool {
    require_once __DIR__.'/account_mail.php';
    $values=['site_name'=>site_name(),'code'=>$code,'minutes'=>'10'];$replace=[];foreach($values as $key=>$value)$replace['{{'.$key.'}}']=$value;
    $subject=language_translate('email','login_2fa_subject','{{site_name}} - Mã xác minh đăng nhập',$locale,$values);
    $body=language_translate('email','login_2fa_body',"Mã xác minh đăng nhập AnMirai của bạn là: {{code}}\n\nMã có hiệu lực {{minutes}} phút. Không chia sẻ mã này với bất kỳ ai. Nếu bạn không thực hiện đăng nhập, hãy bỏ qua email này.",$locale,$values);
    return esco_send_account_mail($email,strtr($subject,$replace),strtr($body,$replace));
}

function login_2fa_recipient_email(int $userId,array $account):string {
    $candidates=[(string)($account['email']??'')];
    foreach(['mg_public_signups','mg_member_registration','mg_google_login_emails'] as $table){
        try{$q=db()->prepare('SELECT email FROM '.$table.' WHERE user_id=? LIMIT 1');$q->execute([$userId]);$value=$q->fetchColumn();if(is_string($value)&&$value!=='')$candidates[]=$value;}catch(Throwable $ignored){}
    }
    $candidates[]=(string)($account['username']??'');
    foreach($candidates as $candidate){$candidate=strtolower(trim($candidate));if(filter_var($candidate,FILTER_VALIDATE_EMAIL))return $candidate;}
    return '';
}

function login_2fa_create_challenge(int $userId,bool $remember,string $locale,?string $oldToken=null):array {
    if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);
    login_2fa_ensure_schema();$q=db()->prepare('SELECT email,username,display_name,role,is_active FROM mg_users WHERE id=? LIMIT 1');$q->execute([$userId]);$account=$q->fetch(PDO::FETCH_ASSOC);
    if(!$account||(int)$account['is_active']!==1)return ['status'=>'error','message'=>lang()==='ja'?'このアカウントは現在利用できません。':'Tài khoản hiện không hoạt động.'];
    $email=login_2fa_recipient_email($userId,$account);
    if($email==='')return ['status'=>'error','message'=>lang()==='ja'?'このアカウントに有効なメールアドレスがありません。管理者に連絡してください。':'Tài khoản chưa có email hợp lệ để nhận mã. Hãy liên hệ Admin.'];
    require_once __DIR__.'/account_mail.php';if(!esco_gmail_smtp_configured())return ['status'=>'error','message'=>lang()==='ja'?'管理者がGmail SMTPを設定していません。':'Admin chưa cấu hình Gmail SMTP để gửi mã xác nhận.'];
    if(!login_2fa_send_slot($userId,$email))return ['status'=>'error','message'=>lang()==='ja'?'確認コードは最近送信されました。60秒待ってからお試しください。':'Mã vừa được gửi gần đây. Vui lòng chờ 60 giây rồi thử lại.'];
    $pdo=db();if($oldToken!==null&&preg_match('/^[a-f0-9]{64}$/D',$oldToken))$pdo->prepare('UPDATE mg_login_2fa_challenges SET used_at=? WHERE challenge_hash=? AND used_at IS NULL')->execute([time(),hash('sha256',$oldToken)]);
    $pdo->exec('DELETE FROM mg_login_2fa_challenges WHERE (expires_at<'.time().' OR used_at IS NOT NULL) LIMIT 300');
    $rawToken=bin2hex(random_bytes(32));$tokenHash=hash('sha256',$rawToken);$code=(string)random_int(100000,999999);$codeHash=hash_hmac('sha256',$tokenHash.':'.$code,login_2fa_key());$expires=time()+600;
    $pdo->prepare('INSERT INTO mg_login_2fa_challenges(challenge_hash,user_id,code_hash,expires_at,remember_me,language_code,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$tokenHash,$userId,$codeHash,$expires,$remember?1:0,$locale,time()]);
    $_SESSION['login_2fa_challenge']=['token'=>$rawToken,'user_id'=>$userId,'remember'=>$remember,'locale'=>$locale,'expires'=>$expires];
    if(!login_2fa_send_code_email($email,$code,$locale)){$pdo->prepare('DELETE FROM mg_login_2fa_challenges WHERE challenge_hash=?')->execute([$tokenHash]);unset($_SESSION['login_2fa_challenge']);return ['status'=>'error','message'=>lang()==='ja'?'メールを送信できませんでした。Gmail SMTPの設定を確認してください。':'Không gửi được email xác minh. Hãy kiểm tra cấu hình Gmail SMTP.'];}
    return ['status'=>'challenge','message'=>''];
}

/** Returns status=ok, challenge, or error after a password/Google/remember login. */
function login_2fa_prepare(int $userId,bool $remember,?string $locale=null):array {
    if(!login_2fa_enabled())return ['status'=>'ok','message'=>''];login_2fa_ensure_schema();
    if(login_2fa_device_is_trusted($userId))return ['status'=>'ok','message'=>''];
    $q=db()->prepare('SELECT role FROM mg_users WHERE id=?');$q->execute([$userId]);$role=(string)$q->fetchColumn();if($role==='')return ['status'=>'error','message'=>lang()==='ja'?'アカウントが見つかりません。':'Không tìm thấy tài khoản.'];
    $locale=login_2fa_locale($userId,$role,$locale);$old=$_SESSION['login_2fa_challenge']['token']??null;
    return login_2fa_create_challenge($userId,$remember,$locale,is_string($old)?$old:null);
}

function login_2fa_resend_current():array {
    $state=$_SESSION['login_2fa_challenge']??null;if(!is_array($state)||!is_numeric($state['user_id']??null))return ['status'=>'error','message'=>lang()==='ja'?'認証セッションがありません。もう一度ログインしてください。':'Phiên xác minh đã hết. Vui lòng đăng nhập lại.'];
    $old=$state['token']??null;return login_2fa_create_challenge((int)$state['user_id'],!empty($state['remember']),(string)($state['locale']??language_default_code()),is_string($old)?$old:null);
}

function login_2fa_complete_session(int $userId,string $locale,bool $remember):bool {
    $q=db()->prepare('SELECT id,username,display_name,role,employee_id,is_active FROM mg_users WHERE id=? LIMIT 1');$q->execute([$userId]);$account=$q->fetch(PDO::FETCH_ASSOC);
    if(!$account||(int)$account['is_active']!==1)return false;
    session_regenerate_id(true);$_SESSION['user']=['id'=>(int)$account['id'],'username'=>(string)$account['username'],'display_name'=>(string)$account['display_name'],'role'=>(string)$account['role'],'employee_id'=>$account['employee_id']!==null?(int)$account['employee_id']:null];$_SESSION['csrf']=bin2hex(random_bytes(32));
    require_once __DIR__.'/member_accounts.php';$version=member_session_version($userId);$_SESSION['member_session_version']=$version;unset($_SESSION['hrm_login_history_user']);
    $area=login_2fa_role_area((string)$account['role']);if(language_code_valid($locale)&&isset(language_all_languages(false)[$locale])){$_SESSION['language_'.$area]=$locale;$_SESSION['language_owner_'.$area]=$userId;language_store_preference($userId,$area,$locale);}
    login_2fa_trust_current_device($userId);
    if($remember){require_once __DIR__.'/remember_login.php';remember_login_issue($userId,$version);}
    return true;
}

/** Result contains status=success, invalid, expired, locked, or missing. */
function login_2fa_verify_current(string $code):array {
    $state=$_SESSION['login_2fa_challenge']??null;if(!is_array($state)||!preg_match('/^[a-f0-9]{64}$/D',(string)($state['token']??'')))return ['status'=>'missing'];
    login_2fa_ensure_schema();$hash=hash('sha256',(string)$state['token']);$pdo=db();$pdo->beginTransaction();
    try{$q=$pdo->prepare('SELECT user_id,code_hash,expires_at,attempts,remember_me,language_code,used_at FROM mg_login_2fa_challenges WHERE challenge_hash=? FOR UPDATE');$q->execute([$hash]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['used_at']!==null||(int)$row['expires_at']<=time()){$pdo->prepare('UPDATE mg_login_2fa_challenges SET used_at=? WHERE challenge_hash=? AND used_at IS NULL')->execute([time(),$hash]);$pdo->commit();unset($_SESSION['login_2fa_challenge']);return ['status'=>'expired'];}
        if((int)$row['attempts']>=5){$pdo->commit();unset($_SESSION['login_2fa_challenge']);return ['status'=>'locked'];}
        $expected=hash_hmac('sha256',$hash.':'.$code,login_2fa_key());
        if(!hash_equals((string)$row['code_hash'],$expected)){$attempts=(int)$row['attempts']+1;$pdo->prepare('UPDATE mg_login_2fa_challenges SET attempts=?,used_at=? WHERE challenge_hash=?')->execute([$attempts,$attempts>=5?time():null,$hash]);$pdo->commit();if($attempts>=5)unset($_SESSION['login_2fa_challenge']);return ['status'=>$attempts>=5?'locked':'invalid','remaining'=>max(0,5-$attempts)];}
        $pdo->prepare('UPDATE mg_login_2fa_challenges SET used_at=? WHERE challenge_hash=?')->execute([time(),$hash]);$pdo->commit();
        if(!login_2fa_complete_session((int)$row['user_id'],(string)$row['language_code'],(bool)$row['remember_me'])){unset($_SESSION['login_2fa_challenge']);return ['status'=>'expired'];}
        unset($_SESSION['login_2fa_challenge']);return ['status'=>'success','role'=>(string)user()['role']];
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}

