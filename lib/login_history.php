<?php
declare(strict_types=1);
/**
 * AnMirai: successful-login audit. Each active PHP session is counted once.
 * Called only AFTER must_login()/must_admin() has validated account status.
 * No password, CSRF token, session ID, cookie or registration token is stored.
 */
function hrm_login_history_ensure_schema():void {
    static $ready=false;if($ready)return;
    db()->exec("CREATE TABLE IF NOT EXISTS mg_login_history (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,username_at_login VARCHAR(190) NOT NULL,role_at_login VARCHAR(20) NOT NULL,ip_address VARCHAR(45) NULL,user_agent VARCHAR(250) NOT NULL DEFAULT '',logged_at DATETIME NOT NULL,KEY idx_login_history_date(logged_at,id),KEY idx_login_history_user(user_id,logged_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}
function hrm_login_history_record_once(array $account):void {
    $uid=(int)($account['id']??0);
    if ($uid < 1) return;
    if ((int)($_SESSION['hrm_login_history_user']??0)===$uid) return;
    try{hrm_login_history_ensure_schema();}catch(Throwable $ex){error_log('HRM login-history schema unavailable');return;}
    // Use the server-observed IP rather than untrusted X-Forwarded-For.
    $ip=(string)($_SERVER['REMOTE_ADDR']??'');
    if (!filter_var($ip,FILTER_VALIDATE_IP)) $ip=null;
    $ua=preg_replace('/[\x00-\x1F\x7F]/',' ',(string)($_SERVER['HTTP_USER_AGENT']??''));
    $ua=function_exists('mb_substr')?mb_substr($ua,0,250,'UTF-8'):substr($ua,0,250);
    try {
        $stmt=db()->prepare('INSERT INTO mg_login_history(user_id,username_at_login,role_at_login,ip_address,user_agent,logged_at) VALUES(?,?,?,?,?,?)');
        $stmt->execute([
            $uid,
            (string)($account['username']??''),
            (string)($account['role']??'user'),
            $ip,
            $ua,
            date('Y-m-d H:i:s'),
        ]);
        $_SESSION['hrm_login_history_user']=$uid;
    } catch (Throwable $ex) {
        // Audit failures must not prevent people from accessing the HRM.
        error_log('HRM login-history write failed: '.$ex->getMessage());
    }
}
function hrm_login_history_label(string $key):string {
    return language_translate('login_history',$key,$key);
}

