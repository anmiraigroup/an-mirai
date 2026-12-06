<?php
/** Private avatar endpoint for a signed-in member's own linked employee profile. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/employee_directory.php';
$account=must_login();
if(!in_array(hrm_normalize_role((string)($account['role']??'')),['user','admin','super_mod','mod'],true)){http_response_code(404);exit;}
$default=dirname(__DIR__).'/assets/member-avatar-default.svg';
$sendDefault=static function()use($default):never{
    if(!is_file($default)){http_response_code(404);exit;}
    header('Content-Type: image/svg+xml; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');header('Content-Length',(string)filesize($default));readfile($default);exit;
};
$employeeId=(int)($account['employee_id']??0);
if($employeeId<1)$sendDefault();
try{
    $query=db()->prepare('SELECT portrait_key FROM mg_employee_profile WHERE employee_id=? LIMIT 1');
    $query->execute([$employeeId]);$key=$query->fetchColumn();
    if(!is_string($key)||!preg_match('/^[a-f0-9]{40}\.jpg$/D',$key))$sendDefault();
    $path=employee_profile_upload_dir().'/'.$key;
    if(!is_file($path))$sendDefault();
    header('Content-Type: image/jpeg');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');header('Content-Length',(string)filesize($path));readfile($path);exit;
}catch(Throwable $exception){error_log('Member avatar: '.$exception->getMessage());$sendDefault();}
