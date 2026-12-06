<?php
require_once __DIR__.'/../core.php';
http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
exit(lang()==='ja'?'プロフィール変更機能は廃止されました。':'Chức năng thay đổi thông tin hồ sơ đã được gỡ bỏ.');
