<?php
require __DIR__.'/_init.php';
header('Content-Type: application/json; charset=utf-8');
$id=max(0,(int)($_GET['id']??0));
if($id<1){http_response_code(400);echo json_encode(['error'=>'invalid_id']);exit;}
try{
    require_once __DIR__.'/../lib/announcements.php';
    $readers=announcement_readers($pdo,$id);
    $out=[];
    foreach($readers as $row){$out[]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];}
    echo json_encode(['readers'=>$out],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(Throwable $ex){
    error_log('announcement readers: '.$ex->getMessage());
    http_response_code(500);
    echo json_encode(['error'=>'load_failed']);
}
