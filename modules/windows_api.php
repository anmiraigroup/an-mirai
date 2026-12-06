<?php
declare(strict_types=1);
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/windows_api.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
header('Vary: Authorization');
$https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
if (!$https) windows_api_reply(['error'=>'https_required'],426);

function windows_api_route(): string {
    $route = trim((string)($_GET['route'] ?? ''), '/');
    if (!preg_match('~^[a-z_]+(?:/[a-z_]+)?$~D', $route)) windows_api_reply(['error'=>'not_found'],404);
    return $route;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$route = windows_api_route();
try {
    if ($route === 'auth/login' && $method === 'POST') windows_api_login(windows_api_json_body());
    if ($route === 'auth/logout' && $method === 'POST') {
        $token = windows_api_bearer();
        if ($token === '') windows_api_reply(['error'=>'unauthorized'],401);
        windows_api_ensure_schema();
        db()->prepare('UPDATE mg_windows_api_tokens SET revoked_at=NOW() WHERE token_hash=? AND revoked_at IS NULL')->execute([hash('sha256',$token)]);
        windows_api_reply(['ok'=>true]);
    }
    $user = windows_api_user();
    if ($route === 'auth/me' && $method === 'GET') windows_api_reply(['user'=>$user]);
    if ($route === 'employees' && $method === 'GET') windows_api_employees($user,$_GET);
    if ($route === 'employees' && $method === 'POST') windows_api_add_employee($user,windows_api_json_body());
    if ($route === 'employee' && $method === 'GET') windows_api_employee_detail($user,$_GET);
    if ($route === 'employee' && $method === 'POST') windows_api_update_employee($user,windows_api_json_body());
    if ($route === 'companies' && $method === 'GET') windows_api_companies($user);
    if ($route === 'dashboard' && $method === 'GET') windows_api_dashboard($user);
    if ($route === 'notifications' && in_array($method,['GET','POST'],true)) windows_api_notifications($user);
    windows_api_reply(['error'=>'not_found'],404);
} catch (Throwable $error) {
    error_log('ESCO Windows API error: '.$error->getMessage());
    windows_api_reply(['error'=>'server_error'],500);
}
