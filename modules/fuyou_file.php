<?php
/** Authorized self-service download only for own employee-linked profile. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/fuyou_common.php';
$who=must_login();
if(!in_array((string)$who['role'],['user','member'],true)){http_response_code(403);exit(e(t('access_denied')));}
$employeeId=(int)($who['employee_id']??0);$id=(int)($_GET['id']??0);
if(!$employeeId||!$id){http_response_code(404);exit;}
$s=db()->prepare('SELECT d.storage_key,d.original_filename FROM mg_fuyou_documents d JOIN mg_fuyou_profiles p ON p.id=d.profile_id WHERE d.id=? AND p.employee_id=? LIMIT 1');
$s->execute([$id,$employeeId]);$row=$s->fetch(PDO::FETCH_ASSOC);
if(!$row||!fy_valid_storage_key((string)$row['storage_key'])){http_response_code(404);exit;}
$path=fy_storage_root().'/'.$row['storage_key'];if(!is_file($path)){http_response_code(404);exit;}
header('Content-Type: application/pdf');
header('Content-Length: '.filesize($path));
header('Content-Disposition: inline; filename="document.pdf"; filename*=UTF-8\'\''.rawurlencode((string)$row['original_filename']));
header('X-Content-Type-Options: nosniff');header('Content-Security-Policy: sandbox');header('Cache-Control: private,no-store');
readfile($path);
