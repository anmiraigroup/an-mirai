<?php
declare(strict_types=1);
/** Persistent, per-IP and per-IP/account throttling shared by both login routes. */
function hrm_login_rate_limit_ensure_schema():void {
    static $ready=false;if($ready)return;
    db()->exec("CREATE TABLE IF NOT EXISTS mg_login_rate_limits (
      rate_key CHAR(64) NOT NULL PRIMARY KEY,
      window_start DATETIME NOT NULL,
      attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
      KEY idx_login_rate_window(window_start)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}

function hrm_login_rate_limit_keys(string $username):array {
    global $config;
    $remote=(string)($_SERVER['REMOTE_ADDR']??'');
    $ip=filter_var($remote,FILTER_VALIDATE_IP)?$remote:'unknown';
    $account=strtolower(trim($username));
    if(strlen($account)>190)$account=substr($account,0,190);
    $secret=(string)($config['app_password']??'');
    if($secret==='')$secret=(string)($config['db_pass']??$config['db_name']??'ESCO-CMS');
    $ipKey=hash_hmac('sha256','login-ip|'.$ip,$secret);
    $pairKey=hash_hmac('sha256','login-account-ip|'.$account.'|'.$ip,$secret);
    return ['ip'=>$ipKey,'pair'=>$pairKey,'has_ip'=>$ip!=='unknown'];
}

function hrm_login_rate_limit_remaining(string $username,bool $skipAccountLimit=false):int {
    hrm_login_rate_limit_ensure_schema();$keys=hrm_login_rate_limit_keys($username);$pdo=db();
    $q=$pdo->prepare("SELECT attempts,GREATEST(1,TIMESTAMPDIFF(SECOND,NOW(),DATE_ADD(window_start,INTERVAL 15 MINUTE))) AS retry_after FROM mg_login_rate_limits WHERE rate_key=? AND window_start>=NOW()-INTERVAL 15 MINUTE");
    $limits=$skipAccountLimit?[]:[['pair',$keys['pair'],5]];
    if($keys['has_ip'])$limits[]=['ip',$keys['ip'],100];
    $remaining=0;
    foreach($limits as [$type,$key,$max]){$q->execute([$key]);$row=$q->fetch(PDO::FETCH_ASSOC);if($row&&(int)$row['attempts'] >= $max)$remaining=max($remaining,(int)$row['retry_after']);}
    return $remaining;
}

function hrm_login_rate_limit_failure(string $username,bool $skipAccountLimit=false):void {
    hrm_login_rate_limit_ensure_schema();$keys=hrm_login_rate_limit_keys($username);$pdo=db();
    $upsert=$pdo->prepare("INSERT INTO mg_login_rate_limits(rate_key,window_start,attempts) VALUES(?,NOW(),1) ON DUPLICATE KEY UPDATE attempts=IF(window_start<NOW()-INTERVAL 15 MINUTE,1,LEAST(attempts+1,65535)),window_start=IF(window_start<NOW()-INTERVAL 15 MINUTE,NOW(),window_start)");
    if(!$skipAccountLimit)$upsert->execute([$keys['pair']]);if($keys['has_ip'])$upsert->execute([$keys['ip']]);
    // Opportunistically prune stale keys so rotating usernames/IPs do not grow this table indefinitely.
    if(random_int(1,100)===1)$pdo->exec('DELETE FROM mg_login_rate_limits WHERE window_start<NOW()-INTERVAL 2 DAY LIMIT 2000');
}

function hrm_login_rate_limit_success(string $username):void {
    hrm_login_rate_limit_ensure_schema();$keys=hrm_login_rate_limit_keys($username);
    db()->prepare('DELETE FROM mg_login_rate_limits WHERE rate_key=?')->execute([$keys['pair']]);
}

function hrm_login_rate_limit_message():string {
    return lang()==='ja'?'ログインの試行回数が多すぎます。15分後にもう一度お試しください。':'Bạn đã thử đăng nhập sai quá nhiều lần. Vui lòng chờ tối đa 15 phút rồi thử lại.';
}
