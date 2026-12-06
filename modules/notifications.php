<?php
declare(strict_types=1);
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
$who=must_login();
$role=hrm_normalize_role((string)($who['role']??''));
$audience=in_array($role,['admin','super_mod','mod'],true)?'admin':'member';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function notification_json(array $data,int $status=200):never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
try {
    $pdo=db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_notification_cursors (user_id INT UNSIGNED NOT NULL,audience ENUM('member','admin') NOT NULL,seen_at DATETIME NOT NULL,PRIMARY KEY(user_id,audience)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Use this release's installation time for accounts that have not opened the site yet.
    $baseline=date('Y-m-d H:i:s');
    try{$installed=$pdo->query("SELECT updated_at FROM mg_app_settings WHERE setting_key='app_version' LIMIT 1")->fetchColumn();if(is_string($installed)&&$installed!=='')$baseline=$installed;}catch(Throwable $ignored){}
    $uid=(int)$who['id'];
    $pdo->prepare('INSERT IGNORE INTO mg_notification_cursors(user_id,audience,seen_at) VALUES(?,?,?)')->execute([$uid,$audience,$baseline]);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        if((string)($_POST['action']??'')!=='mark_read')notification_json(['error'=>'invalid_action'],400);
        $pdo->prepare('UPDATE mg_notification_cursors SET seen_at=NOW() WHERE user_id=? AND audience=?')->execute([$uid,$audience]);
        notification_json(['ok'=>true]);
    }
    $s=$pdo->prepare('SELECT seen_at FROM mg_notification_cursors WHERE user_id=? AND audience=?');$s->execute([$uid,$audience]);$since=(string)$s->fetchColumn();
    $items=[];$vi=lang()!=='ja';
    $push=static function(string $key,string $titleVi,string $titleJa,string $detail,string $href,string $created)use(&$items,$vi):void {
        $items[]=['key'=>$key,'title'=>$vi?$titleVi:$titleJa,'detail'=>$detail,'href'=>$href,'created_at'=>$created];
    };
    $run=static function(string $sql,array $params,callable $consume):void {try{$q=db()->prepare($sql);$q->execute($params);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$consume($row);}catch(Throwable $e){error_log('notification source skipped: '.$e->getMessage());}};
    if($audience!=='member'){
        $run("SELECT t.id,t.subject,t.created_at,u.display_name FROM mg_contact_tickets t JOIN mg_users u ON u.id=t.user_id WHERE u.role IN ('user','member') AND t.created_at>? ORDER BY t.created_at DESC,t.id DESC LIMIT 30",[$since],static function(array $r)use($push,$vi):void{$push('contact:'.$r['id'],$vi?'Yêu cầu liên lạc mới':'新しいお問い合わせ',(string)$r['subject'],(string)$r['display_name'],module_url('admin','tickets'),(string)$r['created_at']);});
        $run("SELECT d.id,d.created_at,u.display_name FROM mg_fuyou_documents d JOIN mg_users u ON u.id=d.uploaded_by WHERE u.role IN ('user','member') AND d.created_at>? ORDER BY d.created_at DESC,d.id DESC LIMIT 30",[$since],static function(array $r)use($push,$vi):void{$push('fuyou:'.$r['id'],$vi?'Tài liệu phụng dưỡng mới':'新しい扶養書類',$vi?'Tài liệu phụng dưỡng':'扶養書類',(string)$r['display_name'],module_url('admin','fuyou'),(string)$r['created_at']);});
    }
    usort($items,static fn(array $a,array $b):int=>strcmp($b['created_at'],$a['created_at'])?:strcmp($b['key'],$a['key']));
    $items=array_slice($items,0,20);
    notification_json(['items'=>$items,'unread_count'=>count($items),'csrf'=>(string)($_SESSION['csrf']??'')]);
}catch(Throwable $e){error_log('notifications endpoint: '.$e->getMessage());notification_json(['error'=>lang()==='ja'?'通知を読み込めません。':'Không tải được thông báo.'],500);}
