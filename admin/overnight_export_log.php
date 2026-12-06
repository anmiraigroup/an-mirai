<?php
/** Internal CSRF-protected audit endpoint for browser-created PDF. Not a menu module. */
require __DIR__.'/_init.php';require_once __DIR__.'/../lib/overnight_common.php';
header('Content-Type: application/json; charset=utf-8');
try {
 if($_SERVER['REQUEST_METHOD']!=='POST')throw new RuntimeException('Method not allowed');
 verify_csrf();$ids=ov_valid_selection_ids((array)($_POST['ids']??[]));$rows=ov_get_selected($ids);
 if(!$rows||count($rows)!==count($ids))throw new RuntimeException(t('ov_select_one'));
 $c=(int)($_POST['company_stamp_id']??0);$u=(int)($_POST['union_stamp_id']??0);
 $companyDate=$c?ov_date((string)($_POST['company_stamp_date']??'')):null;
 $unionDate=$u?ov_date((string)($_POST['union_stamp_date']??'')):null;
 if($c||$u){
   $stamps=$pdo->prepare('SELECT id,kind FROM mg_overnight_stamps WHERE id IN (?,?) AND is_active=1');
   $stamps->execute([$c,$u]);$check=[];
   foreach($stamps as $stamp)$check[$stamp['kind']]=$stamp;
   if(($c&&(int)($check['company']['id']??0)!==$c)||($u&&(int)($check['union']['id']??0)!==$u))throw new RuntimeException(t('invalid_data'));
 }
 $stmt=$pdo->prepare('INSERT INTO mg_overnight_export_logs(admin_user_id,format,file_count,company_stamp_id,union_stamp_id,stamp_date,company_stamp_date,union_stamp_date,request_ids) VALUES(?,?,?,?,?,?,?,?,?)');
 $stmt->execute([(int)$admin['id'],'pdf',count($ids),$c?:null,$u?:null,$companyDate??$unionDate,$companyDate,$unionDate,implode(',',$ids)]);
 echo json_encode(['ok'=>true]);
}catch(Throwable $ex){error_log('Overnight PDF audit: '.$ex->getMessage());http_response_code(400);echo json_encode(['ok'=>false,'error'=>$ex->getMessage()],JSON_UNESCAPED_UNICODE);}
