<?php
declare(strict_types=1);

function employee_account_claims_ensure_schema():void {
    static $ready=false;if($ready)return;$pdo=db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_employee_account_claims (
      employee_id INT UNSIGNED NOT NULL PRIMARY KEY,
      is_enabled TINYINT(1) NOT NULL DEFAULT 1,
      issued_by INT UNSIGNED NULL,
      issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      claimed_user_id INT UNSIGNED NULL,
      claimed_at DATETIME NULL,
      KEY idx_employee_claim_status(is_enabled,claimed_at),
      UNIQUE KEY uq_employee_claim_user(claimed_user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_employee_claim_limits (
      rate_key CHAR(64) NOT NULL PRIMARY KEY,
      window_start DATETIME NOT NULL,
      attempts INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}

function employee_account_claim_public_id(int $employeeId):string {
    return 'ESCO-'.str_pad((string)max(0,$employeeId),4,'0',STR_PAD_LEFT);
}
function employee_account_claim_parse_id(string $value):int {
    $value=strtoupper(trim($value));if(!preg_match('/^ESCO-(\d{4,10})$/D',$value,$m))return 0;
    $id=(int)$m[1];return $id>0&&employee_account_claim_public_id($id)===$value?$id:0;
}

function employee_account_claim_rate_limit(int $employeeId=0):bool {
    global $config;$pdo=db();$ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');$secret=(string)($config['app_password']??$config['db_name']??'ESCO-HRM');
    $keys=[hash_hmac('sha256','ip|'.$ip,$secret)=>120];
    if($employeeId>0)$keys[hash_hmac('sha256','employee|'.$employeeId.'|'.$ip,$secret)]=5;
    $q=$pdo->prepare('INSERT INTO mg_employee_claim_limits(rate_key,window_start,attempts) VALUES(?,NOW(),1) ON DUPLICATE KEY UPDATE attempts=IF(window_start<NOW()-INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start<NOW()-INTERVAL 15 MINUTE,NOW(),window_start)');
    $get=$pdo->prepare('SELECT attempts FROM mg_employee_claim_limits WHERE rate_key=?');$allowed=true;
    foreach($keys as $key=>$limit){$q->execute([$key]);$get->execute([$key]);if((int)$get->fetchColumn()>$limit)$allowed=false;}
    return $allowed;
}

function employee_account_claim_prepare_all(int $actorId):int {
    employee_account_claims_ensure_schema();$pdo=db();$pdo->beginTransaction();
    try{
        $inactive="LOWER(TRIM(COALESCE(e.work_status,''))) IN ('không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false')";
        $pdo->exec("UPDATE mg_employee_account_claims a JOIN mg_employees e ON e.id=a.employee_id SET a.is_enabled=0 WHERE a.claimed_at IS NULL AND a.is_enabled=1 AND ($inactive)");
        $sql="SELECT e.id FROM mg_employees e LEFT JOIN mg_users u ON u.employee_id=e.id LEFT JOIN mg_employee_account_claims a ON a.employee_id=e.id WHERE u.id IS NULL AND (a.employee_id IS NULL OR (a.claimed_at IS NULL AND a.is_enabled=0)) AND NOT ($inactive) ORDER BY e.id";
        $ids=$pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);$insert=$pdo->prepare('INSERT INTO mg_employee_account_claims(employee_id,is_enabled,issued_by,issued_at) VALUES(?,1,?,NOW()) ON DUPLICATE KEY UPDATE is_enabled=IF(claimed_at IS NULL,1,is_enabled),issued_by=IF(claimed_at IS NULL,VALUES(issued_by),issued_by),issued_at=IF(claimed_at IS NULL,NOW(),issued_at)');
        foreach($ids as $id)$insert->execute([(int)$id,$actorId>0?$actorId:null]);
        $count=count($ids);$pdo->commit();return $count;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Create waiting IDs only for the active employees the admin checked in the preview. */
function employee_account_claim_prepare_selected(array $employeeIds,int $actorId):int {
    employee_account_claims_ensure_schema();$pdo=db();
    $ids=array_values(array_unique(array_filter(array_map('intval',$employeeIds),static fn(int $id):bool=>$id>0)));
    if(!$ids||count($ids)>5000)return 0;
    $active="LOWER(TRIM(COALESCE(e.work_status,''))) IN ('đang làm việc','có','chờ về công ty','waiting_return_company','会社への帰任待ち','working','active','yes','true','1','就業中','在職','在職中')";
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $check=$pdo->prepare("SELECT e.id FROM mg_employees e LEFT JOIN mg_users u ON u.employee_id=e.id LEFT JOIN mg_employee_account_claims a ON a.employee_id=e.id WHERE e.id IN ($marks) AND u.id IS NULL AND (a.employee_id IS NULL OR (a.claimed_at IS NULL AND a.is_enabled=0)) AND $active");
    $check->execute($ids);$eligible=array_map('intval',$check->fetchAll(PDO::FETCH_COLUMN));
    if(!$eligible)return 0;
    $pdo->beginTransaction();
    try{$insert=$pdo->prepare('INSERT INTO mg_employee_account_claims(employee_id,is_enabled,issued_by,issued_at) VALUES(?,1,?,NOW()) ON DUPLICATE KEY UPDATE is_enabled=IF(claimed_at IS NULL,1,is_enabled),issued_by=IF(claimed_at IS NULL,VALUES(issued_by),issued_by),issued_at=IF(claimed_at IS NULL,NOW(),issued_at)');foreach($eligible as $id)$insert->execute([$id,$actorId>0?$actorId:null]);$pdo->commit();return count($eligible);}catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
}

function employee_account_claim_preview(int $employeeId):?array {
    if($employeeId<1)return null;employee_account_claims_ensure_schema();
    $inactive="LOWER(TRIM(COALESCE(e.work_status,''))) IN ('không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false')";
    $q=db()->prepare("SELECT e.id,e.full_name,e.employee_code,co.name AS company_name FROM mg_employee_account_claims a JOIN mg_employees e ON e.id=a.employee_id LEFT JOIN mg_companies co ON co.id=e.company_id LEFT JOIN mg_users u ON u.employee_id=e.id WHERE a.employee_id=? AND a.is_enabled=1 AND a.claimed_at IS NULL AND u.id IS NULL AND NOT ($inactive) LIMIT 1");
    $q->execute([$employeeId]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
