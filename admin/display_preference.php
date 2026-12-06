<?php
require __DIR__.'/_init.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit(e(t('access_denied')));}
verify_csrf();
$mode=(string)($_POST['display_mode']??'system');
if(!in_array($mode,['system','mobile','tablet','desktop'],true)){http_response_code(422);exit(e(t('invalid_data')));}
try{
    hrm_ensure_theme_schema();
    $stmt=db()->prepare("INSERT INTO mg_user_preferences(user_id,theme,display_mode) VALUES(?,?,?) ON DUPLICATE KEY UPDATE display_mode=VALUES(display_mode)");
    $stmt->execute([(int)$admin['id'],hrm_theme_preference(),$mode]);
}catch(Throwable $error){error_log('ESCO display preference: '.$error->getMessage());http_response_code(500);exit(e(t('save_failed')));}
$slug=(string)($_POST['return_slug']??'dashboard');
if(!preg_match('/^[a-z][a-z0-9_]*$/D',$slug)||!module_exists('admin',$slug))$slug='dashboard';
go_module('admin',$slug);
