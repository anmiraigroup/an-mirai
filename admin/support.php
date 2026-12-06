<?php
/* AnMirai v0.9.51: Support history module retired from navigation.
 * Database support_records deliberately retained for old audit data. */
require __DIR__.'/_init.php';
http_response_code(404);
require __DIR__.'/_layout.php';admin_begin('dashboard','dashboard');
echo '<div class="admin-content"><section class="admin-card"><p>'.e(lang()==='ja'?'この機能は終了しました。':'Module Lịch sử hỗ trợ đã được ngừng sử dụng.').'</p><p><a href="'.e(module_url('admin','dashboard')).'">'.e(lang()==='ja'?'管理画面へ戻る':'Về trang quản trị').'</a></p></section></div>';
admin_end();

