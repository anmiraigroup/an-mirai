<?php
/** Authorized PDF download/view. Never exposes storage path. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/fuyou_common.php';
$id=(int)($_GET['id']??0);if($id<=0){http_response_code(404);exit;}
$stmt=$pdo->prepare('SELECT storage_key,original_filename,file_bytes FROM mg_fuyou_documents WHERE id=?');$stmt->execute([$id]);$doc=$stmt->fetch();
if(!$doc||!fy_valid_storage_key((string)$doc['storage_key'])){http_response_code(404);exit;}
$path=fy_storage_root().'/'.$doc['storage_key'];if(!is_file($path)){http_response_code(404);exit;}
header('Content-Type: application/pdf');header('Content-Length: '.filesize($path));
header('Content-Disposition: inline; filename="document.pdf"; filename*=UTF-8\'\''.rawurlencode((string)$doc['original_filename']));
header('X-Content-Type-Options: nosniff');header('Content-Security-Policy: sandbox');
readfile($path);
