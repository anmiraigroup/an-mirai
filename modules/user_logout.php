<?php
require_once __DIR__.'/../core.php';require_once __DIR__.'/../lib/remember_login.php';remember_login_forget_current();
$_SESSION=[];if(ini_get('session.use_cookies')){$p=session_get_cookie_params();setcookie(session_name(),'',time()-3600,$p['path'],$p['domain'],$p['secure'],$p['httponly']);}session_destroy();go_module('public','home');
