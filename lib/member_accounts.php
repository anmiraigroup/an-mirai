<?php
declare(strict_types=1);
require_once __DIR__.'/google_oauth.php';
function member_ui(string $vi,string $ja):string{return lang()==='ja'?$ja:$vi;}
function member_text_limit(string $value,int $limit):string{return function_exists('mb_substr')?mb_substr($value,0,$limit,'UTF-8'):substr($value,0,$limit);}
function member_ensure_schema():void {
    static $ready=false;if($ready)return;$pdo=db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_member_security (user_id INT UNSIGNED NOT NULL PRIMARY KEY,force_password_change TINYINT(1) NOT NULL DEFAULT 0,session_version INT UNSIGNED NOT NULL DEFAULT 1,offboarding_decision VARCHAR(12) NULL,offboarding_reviewed_by INT UNSIGNED NULL,offboarding_reviewed_at DATETIME NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_member_password_resets (user_id INT UNSIGNED NOT NULL PRIMARY KEY,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_member_reset_expiry(expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_member_activity (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,member_user_id INT UNSIGNED NOT NULL,actor_user_id INT UNSIGNED NULL,event_type VARCHAR(48) NOT NULL,detail VARCHAR(500) NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_member_activity_user(member_user_id,id),KEY idx_member_activity_actor(actor_user_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}
function member_default_password():string {
    $encrypted=site_setting('member_default_password_encrypted','');
    if($encrypted==='')return 'esco2026';
    try{return cms_decrypt_secret($encrypted,cms_google_key(),'ESCO-CMS-MEMBER-DEFAULT');}catch(Throwable $e){error_log('Member default password cannot be decrypted; using initial default until Admin replaces it');return 'esco2026';}
}
function member_default_password_encrypted(string $password):string {
    if(!function_exists('openssl_encrypt'))throw new RuntimeException('PHP OpenSSL is required');
    return cms_encrypt_secret($password,cms_google_key(),'ESCO-CMS-MEMBER-DEFAULT');
}
function member_is_default_password(string $password):bool {
    try{return hash_equals(member_default_password(),$password);}catch(Throwable $e){error_log('Member default password configuration unavailable');return false;}
}
function member_set_force_change(PDO $pdo,int $userId,bool $required):void {
    member_ensure_schema();
    $pdo->prepare('INSERT INTO mg_member_security(user_id,force_password_change) VALUES(?,?) ON DUPLICATE KEY UPDATE force_password_change=VALUES(force_password_change)')->execute([$userId,$required?1:0]);
}
function member_session_version(int $userId):int {
    member_ensure_schema();$pdo=db();$pdo->prepare('INSERT IGNORE INTO mg_member_security(user_id) VALUES(?)')->execute([$userId]);$q=$pdo->prepare('SELECT session_version FROM mg_member_security WHERE user_id=?');$q->execute([$userId]);return max(1,(int)$q->fetchColumn());
}
function member_validate_session(int $userId):bool {
    $version=$_SESSION['member_session_version']??null;return is_numeric($version)&&(int)$version===member_session_version($userId);
}
function member_revoke_sessions(PDO $pdo,int $userId):int {
    member_ensure_schema();$pdo->prepare('INSERT IGNORE INTO mg_member_security(user_id) VALUES(?)')->execute([$userId]);$pdo->prepare('UPDATE mg_member_security SET session_version=session_version+1 WHERE user_id=?')->execute([$userId]);foreach(['mg_remember_tokens','mg_login_2fa_trusted_devices','mg_login_2fa_challenges'] as $table){try{$pdo->prepare('DELETE FROM '.$table.' WHERE user_id=?')->execute([$userId]);}catch(Throwable $e){}}return member_session_version($userId);
}
function member_force_change_required(int $userId):bool {
    member_ensure_schema();
    $q=db()->prepare('SELECT force_password_change FROM mg_member_security WHERE user_id=?');$q->execute([$userId]);return (bool)$q->fetchColumn();
}
function member_audit(PDO $pdo,int $memberId,?int $actorId,string $event,string $detail=''):void {
    if($memberId<1||!preg_match('/^[a-z][a-z0-9_]{1,47}$/D',$event))return;member_ensure_schema();
    try{$pdo->prepare('INSERT INTO mg_member_activity(member_user_id,actor_user_id,event_type,detail) VALUES(?,?,?,?)')->execute([$memberId,$actorId&&$actorId>0?$actorId:null,$event,member_text_limit($detail,500)]);}catch(Throwable $e){error_log('Member activity write failed');}
}
function member_send_reset_email(string $email,string $token,?int $userId=null):bool {
    try{
        require_once __DIR__.'/public_registration.php';
        require_once __DIR__.'/account_mail.php';
        $link=public_reg_base_url().'/modules/reset_password.php?token='.rawurlencode($token);$locale=$userId?language_preferred_code($userId,'public'):lang();
        $subject=language_translate('email','reset_subject','{{site_name}} - Đặt lại mật khẩu',$locale,['site_name'=>site_name()]);
        $body=language_translate('email','reset_body','Mở liên kết sau trong {{minutes}} phút để đặt mật khẩu mới:\n{{reset_url}}\n\nNếu bạn không yêu cầu, hãy bỏ qua email này.',$locale,['site_name'=>site_name(),'minutes'=>'30','reset_url'=>$link]);
        return esco_send_account_mail($email,$subject,$body);
    }catch(Throwable $e){error_log('Member password reset email transport unavailable');return false;}
}
