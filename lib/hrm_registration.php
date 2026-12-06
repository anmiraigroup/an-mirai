<?php
declare(strict_types=1);
/** Enrollment with employer confirmation code + email challenge, never public identity enumeration. */
function reg_db():PDO {return db();}
function reg_email(string $email):bool{return strlen($email)<=190 && (bool)filter_var($email,FILTER_VALIDATE_EMAIL);}
function reg_name(string $name):string {
    $name=strtoupper(trim(preg_replace('/\s+/u',' ', $name)));
    return $name;
}
function reg_name_valid(string $name):bool{return strlen($name)>=4 && strlen($name)<=120 && (bool)preg_match('/^[A-Z][A-Z .\'-]*[A-Z]$/D',$name);}
function reg_rate_limit():bool {
    global $config;
    $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
    $key=hash_hmac('sha256',$ip,(string)($config['app_password']??$config['db_name']??'ESCO-HRM'));
    $s=reg_db()->prepare('INSERT INTO mg_signup_limits(ip_hash,window_start,attempts) VALUES(?,NOW(),1) ON DUPLICATE KEY UPDATE attempts=IF(window_start < NOW() - INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start < NOW() - INTERVAL 15 MINUTE,NOW(),window_start)');
    $s->execute([$key]);$s=reg_db()->prepare('SELECT attempts FROM mg_signup_limits WHERE ip_hash=?');$s->execute([$key]);
    return (int)$s->fetchColumn()<=7;
}
function reg_verified_employee(int $companyId,string $name,string $dob,string $code):?int {
    if($companyId<1||!reg_name_valid($name)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$dob)||strlen($code)<12) return null;
    $q=reg_db()->prepare('SELECT id,full_name FROM mg_employees WHERE company_id=? AND date_of_birth=? LIMIT 5');
    $q->execute([$companyId,$dob]);$candidates=[];
    foreach($q->fetchAll() as $row)if(reg_name((string)$row['full_name'])===$name)$candidates[]=(int)$row['id'];
    if(count($candidates)!==1)return null;
    $id=$candidates[0];
    $q=reg_db()->prepare('SELECT code_hash,used_at FROM mg_account_invites WHERE employee_id=? AND expires_at>NOW()');$q->execute([$id]);$invite=$q->fetch();
    if(!$invite||$invite['used_at']!==null||!password_verify($code,(string)$invite['code_hash']))return null;
    $q=reg_db()->prepare('SELECT COUNT(*) FROM mg_users WHERE employee_id=?');$q->execute([$id]);if((int)$q->fetchColumn()>0)return null;
    return $id;
}
function reg_prepare(int $employeeId,string $email,string $password):array {
    $pdo=reg_db();$email=strtolower(trim($email));
    if(!reg_email($email)||strlen($password)<8||strlen($password)>512)throw new RuntimeException('registration_invalid');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT id,full_name FROM mg_employees WHERE id=? FOR UPDATE');$q->execute([$employeeId]);$employee=$q->fetch();
        if(!$employee)throw new RuntimeException('registration_invalid');
        $q=$pdo->prepare('SELECT used_at FROM mg_account_invites WHERE employee_id=? AND expires_at>NOW() FOR UPDATE');$q->execute([$employeeId]);$inv=$q->fetch();
        if(!$inv||$inv['used_at']!==null)throw new RuntimeException('registration_invalid');
        $q=$pdo->prepare('SELECT COUNT(*) FROM mg_users WHERE employee_id=? OR username=? OR email=?');$q->execute([$employeeId,$email,$email]);
        if((int)$q->fetchColumn()!==0)throw new RuntimeException('registration_invalid');
        $q=$pdo->prepare('SELECT COUNT(*) FROM mg_member_registration WHERE employee_id=? OR email=?');$q->execute([$employeeId,$email]);
        if((int)$q->fetchColumn()!==0)throw new RuntimeException('registration_invalid');
        $token=bin2hex(random_bytes(32));
        $pdo->prepare("INSERT INTO mg_users(username,email,password_hash,display_name,role,employee_id,is_active) VALUES (?,?,?,?,'user',?,0)")
            ->execute([$email,$email,password_hash($password,PASSWORD_DEFAULT),$employee['full_name'],$employeeId]);
        $userId=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO mg_member_registration(user_id,employee_id,email,verify_token_hash,verify_expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))')
            ->execute([$userId,$employeeId,$email,hash('sha256',$token)]);
        $pdo->prepare('UPDATE mg_account_invites SET used_at=NOW() WHERE employee_id=?')->execute([$employeeId]);
        $pdo->commit();return [$email,$token];
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function reg_send_email(string $email,string $token):bool {
    require_once __DIR__.'/account_mail.php';
    $server=strtolower((string)($_SERVER['SERVER_NAME']??''));
    if(!preg_match('/^[a-z0-9.-]+$/D',$server))return false;
    $https=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off');
    if(!$https)return false;
    $link='https://'.$server.url('modules/register.php').'?verify='.rawurlencode($token);
    $body="AnMirai - Email verification\n\nOpen this link within 24 hours:\n".$link."\n\nIf you did not register, ignore this email.\n";
    return esco_send_account_mail($email,'AnMirai - Verify your email',$body);
}
function reg_activate(string $token):bool {
    if(!preg_match('/^[a-f0-9]{64}$/D',$token))return false;
    $pdo=reg_db();$pdo->beginTransaction();
    try{
        $s=$pdo->prepare('SELECT user_id FROM mg_member_registration WHERE verify_token_hash=? AND verified_at IS NULL AND verify_expires_at>NOW() FOR UPDATE');
        $s->execute([hash('sha256',$token)]);$id=(int)$s->fetchColumn();
        if(!$id){$pdo->rollBack();return false;}
        $pdo->prepare('UPDATE mg_member_registration SET verified_at=NOW(),verify_token_hash=NULL WHERE user_id=?')->execute([$id]);
        $pdo->prepare("UPDATE mg_users SET is_active=1 WHERE id=? AND role='user'")->execute([$id]);$pdo->commit();return true;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

