<?php
require __DIR__.'/_init.php';
header('Content-Type: application/json; charset=utf-8');
$id=max(0,(int)($_GET['id']??0));
if($id<1){http_response_code(400);echo json_encode(['error'=>'invalid_id']);exit;}
try{require_once __DIR__.'/../lib/announcements.php';announcement_ensure_reads_schema($pdo);$stmt=$pdo->prepare("SELECT r.user_id reader_id,COALESCE(NULLIF(u.display_name,''),u.username,'') reader_name FROM mg_announcement_reads r LEFT JOIN mg_users u ON u.id=r.user_id WHERE r.announcement_id=? ORDER BY r.user_id");$stmt->execute([$id]);$out=[];foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row)$out[]=['id'=>(int)$row['reader_id'],'name'=>(string)$row['reader_name']];echo json_encode(['readers'=>$out],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}catch(Throwable $ex){error_log('announcement readers: '.$ex->getMessage());http_response_code(500);echo json_encode(['error'=>'load_failed']);}
