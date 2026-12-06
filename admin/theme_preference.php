<?php
require __DIR__.'/_init.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit(e(t('access_denied')));}
verify_csrf();
$theme=(string)($_POST['theme']??'system');
if(!in_array($theme,['system','light','dark','wood','sky','pink','classic','sunset','anmirai'],true)){http_response_code(422);exit(e(t('invalid_data')));}
try{
    hrm_ensure_theme_schema();
    $stmt=db()->prepare('INSERT INTO mg_user_preferences(user_id,theme) VALUES(?,?) ON DUPLICATE KEY UPDATE theme=VALUES(theme)');
    $stmt->execute([(int)$admin['id'],$theme]);
}catch(Throwable $e){error_log('ESCO theme preference: '.$e->getMessage());http_response_code(500);exit(e(t('save_failed')));}
$slug=(string)($_POST['return_slug']??'dashboard');
if(!preg_match('/^[a-z][a-z0-9_]*$/D',$slug) || !module_exists('admin',$slug))$slug='dashboard';
go_module('admin',$slug);
