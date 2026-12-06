<?php
require __DIR__.'/_init.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit(e(t('access_denied')));}
verify_csrf();
$position=(string)($_POST['position']??'');
if(!in_array($position,['left','top'],true)){http_response_code(422);exit(e(t('invalid_data')));}
try{hrm_set_setting('admin_menu_position',$position);}
catch(Throwable $error){error_log('ESCO admin menu preference: '.$error->getMessage());http_response_code(500);exit(e(t('save_failed')));}
$slug=(string)($_POST['return_slug']??'dashboard');
if(!preg_match('/^[a-z][a-z0-9_]*$/D',$slug)||!module_exists('admin',$slug))$slug='dashboard';
go_module('admin',$slug);
