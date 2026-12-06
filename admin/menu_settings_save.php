<?php
require __DIR__.'/_init.php';
must_superadmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
if($_SERVER['REQUEST_METHOD']!=='POST'){
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);
    exit;
}
try{
    verify_csrf();
    $action=(string)($_POST['action']??'');
    if($action==='order'){
        $area=(string)($_POST['area']??'');
        $slug=(string)($_POST['slug']??'');
        if(!in_array($area,['admin','public'],true)||!module_exists($area,$slug)||($area==='admin'&&in_array($slug,['site_config','general_settings','theme_settings','support'],true)))throw new RuntimeException(t('invalid_data'));
        menu_move_to($area,$slug,(int)($_POST['position']??0));
    }elseif($action==='permission_single'){
        $raw=(string)($_POST['permissions_payload']??'');
        if(strlen($raw)>12000)throw new RuntimeException(t('invalid_data'));
        $changes=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($changes)||count($changes)!==1)throw new RuntimeException(t('invalid_data'));
        menu_save_permissions($changes);
    }else throw new RuntimeException(t('invalid_data'));
    echo json_encode(['ok'=>true],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(Throwable $ex){
    error_log('Menu settings async save: '.$ex->getMessage());
    http_response_code(422);
    $message=$ex instanceof PDOException?t('save_failed'):$ex->getMessage();
    echo json_encode(['ok'=>false,'error'=>$message],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}
