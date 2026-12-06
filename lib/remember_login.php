<?php
declare(strict_types=1);

function remember_login_cookie_name():string{return 'esco_member_remember';}
function remember_login_secure():bool{return (!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off')||strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))==='https';}
function remember_login_ensure_schema():void {
 static $ready=false;if($ready)return;
 db()->exec("CREATE TABLE IF NOT EXISTS mg_remember_tokens (selector CHAR(32) NOT NULL PRIMARY KEY,user_id INT UNSIGNED NOT NULL,validator_hash CHAR(64) NOT NULL,session_version INT UNSIGNED NOT NULL DEFAULT 1,expires_at BIGINT UNSIGNED NOT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,last_used_at TIMESTAMP NULL DEFAULT NULL,KEY idx_remember_user(user_id),KEY idx_remember_expiry(expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$ready=true;
}
function remember_login_set_cookie(string $value,int $expires):void {
 setcookie(remember_login_cookie_name(),$value,['expires'=>$expires,'path'=>app_base(),'secure'=>remember_login_secure(),'httponly'=>true,'samesite'=>'Lax']);$_COOKIE[remember_login_cookie_name()]=$value;
}
function remember_login_clear_cookie():void {
 $name=remember_login_cookie_name();setcookie($name,'',['expires'=>time()-3600,'path'=>app_base(),'secure'=>remember_login_secure(),'httponly'=>true,'samesite'=>'Lax']);unset($_COOKIE[$name]);
}
function remember_login_expiry(int $months):DateTimeImmutable {
 $now=new DateTimeImmutable('now');$day=(int)$now->format('j');$first=$now->modify('first day of this month')->modify('+'.$months.' months');$day=min($day,(int)$first->format('t'));return $first->setDate((int)$first->format('Y'),(int)$first->format('n'),$day)->setTime((int)$now->format('H'),(int)$now->format('i'),(int)$now->format('s'));
}
function remember_login_forget_current():void {
 $raw=(string)($_COOKIE[remember_login_cookie_name()]??'');if(preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$raw,$m)){try{remember_login_ensure_schema();db()->prepare('DELETE FROM mg_remember_tokens WHERE selector=?')->execute([$m[1]]);}catch(Throwable $e){error_log('Remember-login token cleanup failed');}}
 remember_login_clear_cookie();
}
function remember_login_revoke_user(int $userId):void {
 if($userId<1)return;try{db()->prepare('DELETE FROM mg_remember_tokens WHERE user_id=?')->execute([$userId]);}catch(PDOException $error){if((string)$error->getCode()!=='42S02')throw $error;}
}
function remember_login_issue(int $userId,int $sessionVersion):void {
 $account=user();if(!$account||$userId<1||!in_array((string)($account['role']??''),['user','member','admin','super_mod','mod','staff'],true)){remember_login_forget_current();return;}
 $months=(int)site_setting('member_remember_months','3');if(!in_array($months,[1,3,6,12],true))$months=3;$expires=remember_login_expiry($months)->getTimestamp();$selector=bin2hex(random_bytes(16));$validator=bin2hex(random_bytes(32));
 remember_login_ensure_schema();$raw=(string)($_COOKIE[remember_login_cookie_name()]??'');if(preg_match('/^([a-f0-9]{32})\./',$raw,$m))db()->prepare('DELETE FROM mg_remember_tokens WHERE selector=?')->execute([$m[1]]);
 db()->prepare('DELETE FROM mg_remember_tokens WHERE expires_at<=?')->execute([time()]);
 db()->prepare('INSERT INTO mg_remember_tokens(selector,user_id,validator_hash,session_version,expires_at) VALUES(?,?,?,?,?)')->execute([$selector,$userId,hash('sha256',$validator),max(1,$sessionVersion),$expires]);
 remember_login_set_cookie($selector.'.'.$validator,$expires);
}
function remember_login_restore():void {
 if(user())return;$raw=(string)($_COOKIE[remember_login_cookie_name()]??'');if($raw==='')return;
 if(!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$raw,$m)){remember_login_clear_cookie();return;}
 try{
  remember_login_ensure_schema();$q=db()->prepare('SELECT t.validator_hash,t.session_version,t.expires_at,u.id,u.username,u.display_name,u.role,u.employee_id,u.is_active FROM mg_remember_tokens t JOIN mg_users u ON u.id=t.user_id WHERE t.selector=? LIMIT 1');$q->execute([$m[1]]);$row=$q->fetch(PDO::FETCH_ASSOC);
  if(!$row||(int)$row['expires_at']<=time()||!(int)$row['is_active']||!in_array((string)$row['role'],['user','member','admin','super_mod','mod','staff'],true)){db()->prepare('DELETE FROM mg_remember_tokens WHERE selector=?')->execute([$m[1]]);remember_login_clear_cookie();return;}
  if(!hash_equals((string)$row['validator_hash'],hash('sha256',$m[2]))){remember_login_clear_cookie();return;}
  require_once __DIR__.'/member_accounts.php';$version=member_session_version((int)$row['id']);if($version!==(int)$row['session_version']){db()->prepare('DELETE FROM mg_remember_tokens WHERE selector=?')->execute([$m[1]]);remember_login_clear_cookie();return;}
  require_once __DIR__.'/login_2fa.php';$twoFactor=login_2fa_prepare((int)$row['id'],true,null);
  if($twoFactor['status']==='challenge'){remember_login_forget_current();go('modules/login_verify.php');}
  if($twoFactor['status']==='error'){remember_login_forget_current();$_SESSION['login_2fa_error']=(string)$twoFactor['message'];go('modules/user_login.php');}
  $nextSelector=bin2hex(random_bytes(16));$nextValidator=bin2hex(random_bytes(32));$update=db()->prepare('UPDATE mg_remember_tokens SET selector=?,validator_hash=?,last_used_at=NOW() WHERE selector=? AND validator_hash=? AND expires_at>?');$update->execute([$nextSelector,hash('sha256',$nextValidator),$m[1],hash('sha256',$m[2]),time()]);if($update->rowCount()!==1){remember_login_clear_cookie();return;}
  session_regenerate_id(true);$_SESSION['user']=['id'=>(int)$row['id'],'username'=>(string)$row['username'],'display_name'=>(string)$row['display_name'],'role'=>(string)$row['role'],'employee_id'=>$row['employee_id']!==null?(int)$row['employee_id']:null];$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['member_session_version']=$version;unset($_SESSION['hrm_login_history_user']);
  remember_login_set_cookie($nextSelector.'.'.$nextValidator,(int)$row['expires_at']);
 }catch(Throwable $e){error_log('Remember-login restore failed: '.$e->getMessage());}
}
