<?php
declare(strict_types=1);

function windows_api_reply(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function windows_api_json_body(): array {
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 65536) windows_api_reply(['error' => 'request_too_large'], 413);
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') return [];
    try { $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
    catch (Throwable $error) { windows_api_reply(['error' => 'invalid_json'], 400); }
    if (!is_array($data) || array_is_list($data)) windows_api_reply(['error' => 'invalid_json'], 400);
    return $data;
}

function windows_api_ensure_schema(): void {
    static $ready = false;
    if ($ready) return;
    db()->exec("CREATE TABLE IF NOT EXISTS mg_windows_api_tokens (
        token_hash CHAR(64) NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        device_name VARCHAR(100) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        revoked_at DATETIME NULL,
        last_used_at DATETIME NULL,
        PRIMARY KEY(token_hash),
        KEY idx_windows_api_user(user_id,revoked_at,expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

function windows_api_bearer(): string {
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer ([A-Za-z0-9_-]{40,100})$/D', $header, $match)) return '';
    return $match[1];
}

function windows_api_user(): array {
    windows_api_ensure_schema();
    $token = windows_api_bearer();
    if ($token === '') windows_api_reply(['error' => 'unauthorized'], 401);
    $pdo = db();
    $q = $pdo->prepare('SELECT t.user_id,u.username,u.display_name,u.role,u.employee_id,u.is_active FROM mg_windows_api_tokens t JOIN mg_users u ON u.id=t.user_id WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>NOW() LIMIT 1');
    $q->execute([hash('sha256', $token)]);
    $user = $q->fetch(PDO::FETCH_ASSOC);
    if (!$user || (int)$user['is_active'] !== 1) windows_api_reply(['error' => 'unauthorized'], 401);
    unset($user['is_active']);
    $pdo->prepare('UPDATE mg_windows_api_tokens SET last_used_at=NOW() WHERE token_hash=?')->execute([hash('sha256', $token)]);
    return $user;
}

function windows_api_manager(array $user): bool {
    return in_array((string)($user['role'] ?? ''), ['admin','super_mod','mod','staff'], true);
}

function windows_api_login(array $input): never {
    require_once __DIR__.'/login_rate_limit.php';
    $username = trim((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');
    if ($username === '' || strlen($username) > 190 || $password === '' || strlen($password) > 512) {
        windows_api_reply(['error' => 'invalid_credentials'], 400);
    }
    try {
        $wait = hrm_login_rate_limit_remaining($username);
        if ($wait > 0) windows_api_reply(['error' => 'too_many_attempts','retry_after' => $wait], 429);
        $q = db()->prepare('SELECT id,username,password_hash,display_name,role,employee_id,is_active FROM mg_users WHERE username=? LIMIT 1');
        $q->execute([$username]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['is_active'] !== 1 || !password_verify($password, (string)$row['password_hash'])) {
            hrm_login_rate_limit_failure($username);
            usleep(200000);
            windows_api_reply(['error' => 'invalid_credentials'], 401);
        }
        hrm_login_rate_limit_success($username);
        windows_api_ensure_schema();
        $pdo = db();
        $pdo->prepare('DELETE FROM mg_windows_api_tokens WHERE expires_at<NOW() OR revoked_at<NOW()-INTERVAL 30 DAY')->execute();
        $rawToken = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $device = trim((string)($input['device_name'] ?? 'AnMirai Windows'));
        if (function_exists('mb_substr')) $device = mb_substr($device, 0, 100, 'UTF-8'); else $device = substr($device, 0, 100);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO mg_windows_api_tokens(token_hash,user_id,device_name,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 8 HOUR))')
            ->execute([hash('sha256', $rawToken), (int)$row['id'], $device]);
        $active = $pdo->prepare('SELECT token_hash FROM mg_windows_api_tokens WHERE user_id=? AND revoked_at IS NULL AND expires_at>NOW() ORDER BY (token_hash=?) DESC,created_at DESC,token_hash DESC');
        $active->execute([(int)$row['id'],hash('sha256', $rawToken)]);
        $activeHashes = $active->fetchAll(PDO::FETCH_COLUMN);
        if (count($activeHashes) > 10) {
            $revoke = $pdo->prepare('UPDATE mg_windows_api_tokens SET revoked_at=NOW() WHERE token_hash=?');
            foreach (array_slice($activeHashes, 10) as $oldHash) $revoke->execute([(string)$oldHash]);
        }
        $pdo->commit();
        unset($row['password_hash'], $row['is_active']);
        windows_api_reply(['access_token' => $rawToken,'token_type' => 'Bearer','expires_in' => 28800,'user' => $row]);
    } catch (Throwable $error) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        error_log('ESCO Windows API login failed: '.$error->getMessage());
        windows_api_reply(['error' => 'server_error'], 500);
    }
}

function windows_api_employees(array $user, array $query): never {
    require_once __DIR__.'/../lib/employee_directory.php';
    employee_directory_ensure_schema();
    $page = max(1, min(100000, (int)($query['page'] ?? 1)));
    $perPage = max(1, min(100, (int)($query['per_page'] ?? 30)));
    $search = trim((string)($query['q'] ?? ''));
    if (strlen($search) > 120) windows_api_reply(['error' => 'invalid_query'], 400);
    $where = [];
    $params = [];
    if (!windows_api_manager($user)) {
        $employeeId = (int)($user['employee_id'] ?? 0);
        if ($employeeId < 1) windows_api_reply(['items' => [],'page' => 1,'per_page' => $perPage,'total' => 0]);
        $where[] = 'e.id=?'; $params[] = $employeeId;
    }
    if ($search !== '') {
        $where[] = '(e.full_name LIKE ? OR e.employee_code LIKE ? OR c.name LIKE ?)';
        $needle = '%'.$search.'%'; array_push($params, $needle, $needle, $needle);
    }
    $clause = $where ? ' WHERE '.implode(' AND ', $where) : '';
    $count = db()->prepare('SELECT COUNT(*) FROM mg_employees e LEFT JOIN mg_companies c ON c.id=e.company_id'.$clause);
    $count->execute($params); $total = (int)$count->fetchColumn();
    $sql = 'SELECT e.id,e.employee_code,e.full_name,e.company_id,c.name company_name,e.visa_type,e.date_of_birth,e.visa_expiry,e.work_status,e.phone,p.arrival_date,p.expected_expiry,p.address_text FROM mg_employees e LEFT JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_employee_profile p ON p.employee_id=e.id'.$clause.' ORDER BY e.id DESC LIMIT '.$perPage.' OFFSET '.(($page-1)*$perPage);
    $stmt = db()->prepare($sql); $stmt->execute($params);
    windows_api_reply(['items' => $stmt->fetchAll(PDO::FETCH_ASSOC),'page' => $page,'per_page' => $perPage,'total' => $total]);
}

function windows_api_employee_detail(array $user, array $query): never {
    $id = filter_var($query['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) windows_api_reply(['error'=>'invalid_id'],400);
    if (!windows_api_manager($user) && (int)($user['employee_id'] ?? 0) !== $id) windows_api_reply(['error'=>'forbidden'],403);
    require_once __DIR__.'/../lib/employee_directory.php';
    employee_directory_ensure_schema();
    $q = db()->prepare('SELECT e.id,e.employee_code,e.full_name,e.company_id,c.name company_name,e.visa_type,e.date_of_birth,e.visa_expiry,e.work_status,e.phone,e.gender,p.katakana,p.arrival_date,p.expected_expiry,p.address_text,p.group_number,p.sbi_number,p.jlpt_level,p.note FROM mg_employees e LEFT JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_employee_profile p ON p.employee_id=e.id WHERE e.id=? LIMIT 1');
    $q->execute([$id]); $row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) windows_api_reply(['error'=>'not_found'],404);
    windows_api_reply(['item'=>$row]);
}

function windows_api_add_employee(array $user, array $input): never {
    if (!windows_api_manager($user)) windows_api_reply(['error' => 'forbidden'], 403);
    require_once __DIR__.'/../lib/employee_directory.php';
    employee_directory_ensure_schema();
    $name = trim((string)($input['full_name'] ?? ''));
    $companyId = filter_var($input['company_id'] ?? null, FILTER_VALIDATE_INT);
    $visa = trim((string)($input['visa_type'] ?? ''));
    $arrival = trim((string)($input['arrival_date'] ?? ''));
    $status = trim((string)($input['work_status'] ?? 'Có'));
    $birth = trim((string)($input['date_of_birth'] ?? ''));
    $expiry = trim((string)($input['visa_expiry'] ?? ''));
    $phone = trim((string)($input['phone'] ?? ''));
    $dateOk = static function(string $value): bool {
        if ($value === '') return true;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
    };
    if ($name === '' || char_len($name) > 120 || preg_match('/[<>\x00-\x1f]/u', $name)
        || !$companyId || $companyId < 1 || $visa === '' || char_len($visa) > 60
        || !$dateOk($arrival) || $arrival === '' || !$dateOk($birth) || !$dateOk($expiry)
        || !in_array($status, ['Có','Không','Chờ về công ty'], true) || char_len($phone) > 50) {
        windows_api_reply(['error' => 'invalid_employee_data'], 422);
    }
    $exists = db()->prepare("SELECT id FROM mg_companies WHERE id=?
        AND LOWER(COALESCE(status,'')) NOT LIKE '%ngừng%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%không hoạt động%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%inactive%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%closed%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%suspended%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%停止%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%終了%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%休止%' LIMIT 1"); $exists->execute([$companyId]);
    if (!$exists->fetchColumn()) windows_api_reply(['error' => 'company_not_found'], 422);
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO mg_employees(full_name,company_id,visa_type,visa_expiry,date_of_birth,work_status,phone) VALUES(?,?,?,?,?,?,?)')
            ->execute([$name,$companyId,$visa,$expiry?:null,$birth?:null,$status,$phone]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO mg_employee_profile(employee_id,arrival_date) VALUES(?,?)')->execute([$id,$arrival]);
        $code = sprintf('ESCO-%04d',$id);
        $pdo->prepare('UPDATE mg_employees SET employee_code=?,staff_code=? WHERE id=?')->execute([$code,sprintf('TTS-%04d',$id),$id]);
        $pdo->commit();
        windows_api_reply(['ok' => true,'id' => $id,'employee_code' => $code], 201);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('ESCO Windows API employee creation failed: '.$error->getMessage());
        windows_api_reply(['error' => 'save_failed'], 500);
    }
}

function windows_api_update_employee(array $user, array $input): never {
    if (!windows_api_manager($user)) windows_api_reply(['error'=>'forbidden'],403);
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) windows_api_reply(['error'=>'invalid_id'],400);
    require_once __DIR__.'/../lib/employee_directory.php';
    employee_directory_ensure_schema();
    $name = trim((string)($input['full_name'] ?? ''));
    $visa = trim((string)($input['visa_type'] ?? ''));
    $status = trim((string)($input['work_status'] ?? ''));
    $birth = trim((string)($input['date_of_birth'] ?? ''));
    $expiry = trim((string)($input['visa_expiry'] ?? ''));
    $arrival = trim((string)($input['arrival_date'] ?? ''));
    $phone = trim((string)($input['phone'] ?? ''));
    $dateOk = static function(string $value): bool {
        if ($value === '') return true;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
    };
    $limits = [
        'katakana'=>180, 'address_text'=>500, 'group_number'=>40, 'sbi_number'=>80,
        'jlpt_level'=>2, 'note'=>4000,
    ];
    foreach ($limits as $key=>$limit) {
        $value = trim((string)($input[$key] ?? ''));
        if (char_len($value) > $limit || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', $value)) {
            windows_api_reply(['error'=>'invalid_employee_data'],422);
        }
    }
    if ($name === '' || char_len($name) > 120 || preg_match('/[<>\x00-\x1f]/u', $name)
        || $visa === '' || char_len($visa) > 60
        || !in_array($status,['Có','Không','Chờ về công ty'],true)
        || !$dateOk($birth) || !$dateOk($expiry) || !$dateOk($arrival) || char_len($phone) > 50) {
        windows_api_reply(['error'=>'invalid_employee_data'],422);
    }
    $exists = db()->prepare('SELECT id FROM mg_employees WHERE id=? LIMIT 1');
    $exists->execute([$id]);
    if (!$exists->fetchColumn()) windows_api_reply(['error'=>'not_found'],404);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE mg_employees SET full_name=?,visa_type=?,date_of_birth=?,visa_expiry=?,work_status=?,phone=? WHERE id=?')
            ->execute([$name,$visa,$birth?:null,$expiry?:null,$status,$phone,$id]);
        $profile = [
            'arrival_date'=>$arrival?:null,
            'katakana'=>trim((string)($input['katakana'] ?? '')),
            'address_text'=>trim((string)($input['address_text'] ?? '')),
            'group_number'=>trim((string)($input['group_number'] ?? '')),
            'sbi_number'=>trim((string)($input['sbi_number'] ?? '')),
            'jlpt_level'=>trim((string)($input['jlpt_level'] ?? '')),
            'note'=>trim((string)($input['note'] ?? '')),
        ];
        $pdo->prepare('INSERT INTO mg_employee_profile(employee_id,arrival_date,katakana,address_text,group_number,sbi_number,jlpt_level,note) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE arrival_date=VALUES(arrival_date),katakana=VALUES(katakana),address_text=VALUES(address_text),group_number=VALUES(group_number),sbi_number=VALUES(sbi_number),jlpt_level=VALUES(jlpt_level),note=VALUES(note)')
            ->execute([$id,$profile['arrival_date'],$profile['katakana'],$profile['address_text'],$profile['group_number'],$profile['sbi_number'],$profile['jlpt_level'],$profile['note']]);
        $pdo->commit();
        windows_api_reply(['ok'=>true,'id'=>$id]);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('ESCO Windows API employee update failed: '.$error->getMessage());
        windows_api_reply(['error'=>'save_failed'],500);
    }
}

function windows_api_companies(array $user): never {
    if (!windows_api_manager($user)) windows_api_reply(['error' => 'forbidden'], 403);
    $sql = "SELECT id,name FROM mg_companies WHERE
        LOWER(COALESCE(status,'')) NOT LIKE '%ngừng%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%không hoạt động%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%inactive%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%closed%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%suspended%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%停止%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%終了%'
        AND LOWER(COALESCE(status,'')) NOT LIKE '%休止%'
        ORDER BY display_order,id";
    windows_api_reply(['items' => db()->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
}

function windows_api_dashboard(array $user): never {
    if (!windows_api_manager($user)) windows_api_reply(['error'=>'forbidden'],403);
    $pdo = db();
    $total = (int)$pdo->query('SELECT COUNT(*) FROM mg_employees')->fetchColumn();
    $waiting = (int)$pdo->query("SELECT COUNT(*) FROM mg_employees WHERE LOWER(TRIM(COALESCE(work_status,''))) IN ('chờ về công ty','waiting_return_company','会社への帰任待ち')")->fetchColumn();
    $inactive = (int)$pdo->query("SELECT COUNT(*) FROM mg_employees WHERE LOWER(TRIM(COALESCE(work_status,''))) IN ('không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false')")->fetchColumn();
    $expiredVisa = (int)$pdo->query('SELECT COUNT(*) FROM mg_employees WHERE visa_expiry IS NOT NULL AND visa_expiry<CURDATE()')->fetchColumn();
    $working = max(0,$total-$waiting-$inactive);
    $companies = (int)$pdo->query("SELECT COUNT(*) FROM mg_companies WHERE LOWER(COALESCE(status,'')) NOT LIKE '%ngừng%' AND LOWER(COALESCE(status,'')) NOT LIKE '%không hoạt động%' AND LOWER(COALESCE(status,'')) NOT LIKE '%inactive%' AND LOWER(COALESCE(status,'')) NOT LIKE '%closed%' AND LOWER(COALESCE(status,'')) NOT LIKE '%suspended%' AND LOWER(COALESCE(status,'')) NOT LIKE '%停止%' AND LOWER(COALESCE(status,'')) NOT LIKE '%終了%' AND LOWER(COALESCE(status,'')) NOT LIKE '%休止%'")->fetchColumn();
    windows_api_reply(['stats'=>['employees_total'=>$total,'employees_working'=>$working,'employees_waiting'=>$waiting,'employees_inactive'=>$inactive,'visas_expired'=>$expiredVisa,'companies_managed'=>$companies]]);
}

function windows_api_notifications(array $user): never {
    $pdo = db();
    $audience = windows_api_manager($user) ? 'admin' : 'member';
    $uid = (int)$user['id'];
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_notification_cursors (user_id INT UNSIGNED NOT NULL,audience ENUM('member','admin') NOT NULL,seen_at DATETIME NOT NULL,PRIMARY KEY(user_id,audience)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $baseline = date('Y-m-d H:i:s');
    try { $installed = $pdo->query("SELECT updated_at FROM mg_app_settings WHERE setting_key='app_version' LIMIT 1")->fetchColumn(); if (is_string($installed) && $installed !== '') $baseline = $installed; } catch (Throwable $ignored) {}
    $pdo->prepare('INSERT IGNORE INTO mg_notification_cursors(user_id,audience,seen_at) VALUES(?,?,?)')->execute([$uid,$audience,$baseline]);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $input = windows_api_json_body();
        if (($input['action'] ?? '') !== 'mark_read') windows_api_reply(['error' => 'invalid_action'], 400);
        $pdo->prepare('UPDATE mg_notification_cursors SET seen_at=NOW() WHERE user_id=? AND audience=?')->execute([$uid,$audience]);
        windows_api_reply(['ok' => true]);
    }
    $q = $pdo->prepare('SELECT seen_at FROM mg_notification_cursors WHERE user_id=? AND audience=?'); $q->execute([$uid,$audience]); $since=(string)$q->fetchColumn();
    $items=[]; $vi=lang()!=='ja';
    $push=static function(string $key,string $titleVi,string $titleJa,string $detail,string $created)use(&$items,$vi):void{$items[]=['key'=>$key,'title'=>$vi?$titleVi:$titleJa,'detail'=>$detail,'created_at'=>$created];};
    $run=static function(string $sql,array $params,callable $consume):void{try{$s=db()->prepare($sql);$s->execute($params);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$consume($row);}catch(Throwable $error){error_log('ESCO Windows API notification source skipped: '.$error->getMessage());}};
    if($audience!=='member'){
        $run("SELECT t.id,t.subject,t.created_at,u.display_name FROM mg_contact_tickets t JOIN mg_users u ON u.id=t.user_id WHERE u.role IN ('user','member') AND t.created_at>? ORDER BY t.created_at DESC,t.id DESC LIMIT 30",[$since],static function(array $r)use($push,$vi):void{$push('contact:'.$r['id'],$vi?'Có yêu cầu liên lạc mới':'新しいお問い合わせ',(string)$r['subject'],(string)$r['display_name'],(string)$r['created_at']);});
        $run("SELECT d.id,d.created_at,u.display_name FROM mg_fuyou_documents d JOIN mg_users u ON u.id=d.uploaded_by WHERE u.role IN ('user','member') AND d.created_at>? ORDER BY d.created_at DESC,d.id DESC LIMIT 30",[$since],static function(array $r)use($push,$vi):void{$push('fuyou:'.$r['id'],$vi?'Có tài liệu phụng dưỡng mới':'新しい扶養書類',$vi?'Thành viên tải tài liệu':'メンバーが書類を送信',(string)$r['display_name'],(string)$r['created_at']);});
    }
    $run("SELECT id,title_vi,title_ja,category_type,created_at FROM mg_announcements WHERE is_published=1 AND created_at>? ORDER BY created_at DESC,id DESC LIMIT 20",[$since],static function(array $r)use($push,$vi):void{
        $title=trim((string)($vi?$r['title_vi']:$r['title_ja']));
        if($title==='')$title=trim((string)($r['title_vi']?:$r['title_ja']));
        $category=(string)$r['category_type'];
        $detail=$category==='union'?($vi?'Thông báo nghiệp đoàn':'組合からのお知らせ'):($vi?'Thông báo hệ thống':'システムのお知らせ');
        $push('announcement:'.$r['id'],$title,$detail,'',(string)$r['created_at']);
    });
    usort($items,static fn(array $a,array $b):int=>strcmp($b['created_at'],$a['created_at'])?:strcmp($b['key'],$a['key']));
    windows_api_reply(['items'=>array_slice($items,0,30),'unread_count'=>min(count($items),30)]);
}

