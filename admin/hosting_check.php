<?php
/** @esco-module - Hosting compatibility checks for administrators. */
require __DIR__.'/_init.php';
must_superadmin();
require_once __DIR__.'/../lib/account_mail.php';

$ja=lang()==='ja';
$tr=static fn(string $vi,string $jp):string=>$ja?$jp:$vi;
$rows=[];
$add=static function(string $name,?bool $pass,string $detail)use(&$rows):void{
    $rows[]=[$name,$pass,$detail];
};
$add('PHP',version_compare(PHP_VERSION,'8.1.0','>='),PHP_VERSION.' · '.$tr('Yêu cầu PHP 8.1 trở lên','PHP 8.1 以上が必要'));
try{
    $pdo->query('SELECT id FROM mg_users LIMIT 1')->closeCursor();
    $add('MySQL / PDO',true,$tr('Đã kết nối và đọc được bảng tài khoản.','接続とユーザーテーブルの読み取りに成功しました。'));
}catch(Throwable $error){
    $add('MySQL / PDO',false,$tr('Không đọc được bảng tài khoản.','ユーザーテーブルを読み取れません。'));
}
$features=[
    ['cURL',['curl_init','curl_exec'],$tr('Google OAuth và một số API HTTPS','Google OAuth と HTTPS API')],
    ['OpenSSL',['openssl_encrypt','openssl_decrypt','stream_socket_enable_crypto'],$tr('Mã hóa cấu hình và kết nối TLS tới Gmail SMTP','設定の暗号化と Gmail SMTP の TLS 接続')],
    ['Zlib',['deflate_init','gzopen'],$tr('Nén dữ liệu sao lưu','バックアップの圧縮')],
    ['GD',['imagecreatetruecolor','imagejpeg'],$tr('Xử lý ảnh hồ sơ','プロフィール画像の処理')],
    ['Multibyte',['mb_strlen','mb_substr'],$tr('Xử lý văn bản tiếng Việt và tiếng Nhật','ベトナム語・日本語の処理')],
    ['Fileinfo',['finfo_open'],$tr('Xác định định dạng tệp tải lên','アップロードファイル形式の判定')],
];
foreach($features as [$name,$functions,$detail]){
    $missing=array_values(array_filter($functions,static fn(string $fn):bool=>!function_exists($fn)));
    $add($name,$missing===[],$detail.($missing?' · '.$tr('Thiếu','未対応').' '.implode(', ',$missing):''));
}
$phar=class_exists('PharData');
$add('PharData',$phar,$tr('Đọc gói cập nhật ZIP của ESCO','ESCO の更新 ZIP を読み取る'));
$add('ZipArchive',class_exists('ZipArchive'),$tr('Các tác vụ xuất hoặc nhập ZIP','ZIP の出力・取り込み'));
$testResult=null;
$smtpConfigured=esco_gmail_smtp_configured();
$add($tr('Cấu hình Gmail SMTP','Gmail SMTP 設定'),$smtpConfigured?null:false,
    $smtpConfigured?$tr('Đã có tài khoản Gmail và App Password. Chưa kiểm tra kết nối.','Gmail アカウントとアプリパスワードがあります。接続は未検証です。'):$tr('Thiếu email Gmail hoặc App Password.','Gmail メールアドレスまたはアプリパスワードが未設定です。'));
$process=function_exists('proc_open');
$add('proc_open',$process,$tr('Tiến trình riêng, ví dụ engine Pikafish hoặc Fairy-Stockfish','Pikafish や Fairy-Stockfish などの外部プロセス'));
$add('PHP uploads',filter_var(ini_get('file_uploads'),FILTER_VALIDATE_BOOLEAN),
    'upload_max_filesize: '.ini_get('upload_max_filesize').' · post_max_size: '.ini_get('post_max_size'));
$add($tr('Thư mục tạm PHP','PHP 一時ディレクトリ'),is_writable(sys_get_temp_dir()),$tr('Quyền ghi dùng khi xử lý tệp tạm.','一時ファイル処理の書き込み権限。'));

$action='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verify_csrf();
    $action=$_POST['action']??'';
}
if($action==='smtp_test'){
    if(!$smtpConfigured){
        $testResult=[false,$tr('Hãy lưu tài khoản Gmail và App Password trong Cấu hình chung trước khi thử.','一般設定で Gmail アカウントとアプリパスワードを保存してからお試しください。')];
    }elseif(time()-(int)($_SESSION['hosting_smtp_test_at']??0)<15){
        $testResult=[false,$tr('Vui lòng chờ 15 giây giữa hai lần kiểm tra.','再確認するまで15秒お待ちください。')];
    }else{
        $_SESSION['hosting_smtp_test_at']=time();
        try{esco_gmail_smtp_check();$testResult=[true,$tr('Đã kết nối và xác thực Gmail SMTP thành công. Phép thử này không gửi email.','Gmail SMTP の接続と認証に成功しました。このテストではメールを送信していません。')];}
        catch(Throwable $error){error_log('ESCO Gmail SMTP connection test failed: '.$error->getMessage());$testResult=[false,$tr('Không kết nối hoặc xác thực được với Gmail SMTP. Kiểm tra App Password và quyền kết nối cổng 587. Chi tiết: ','Gmail SMTP に接続または認証できません。アプリパスワードと587番ポートを確認してください。詳細: ').$error->getMessage()];}
    }
}
require __DIR__.'/_layout.php';
admin_begin('hosting_check','hosting_check');
?>
<div class="admin-content"><section class="admin-card">
  <h1><?=e(t('hosting_check'))?></h1>
  <p class="muted"><?=e($tr('Kiểm tra kết nối và xác thực Gmail SMTP. Phép kiểm tra này không gửi email.','Gmail SMTPの接続と認証のみを確認します。メールは送信しません。'))?></p>
  <form method="post"><?=csrf_field()?>
    <button class="btn btn-primary" type="submit" name="action" value="smtp_test"><?=e($tr('Kiểm tra kết nối Gmail SMTP','Gmail SMTP 接続を確認'))?></button>
  </form>
  <?php if($testResult!==null): ?>
    <div class="alert mt-3 <?= $testResult[0]?'alert-success':'alert-warning' ?>" role="status"><?=e($testResult[1])?></div>
  <?php endif; ?>
  <div class="table-responsive mt-3"><table class="table table-vcenter">
    <thead><tr><th><?=e($tr('Hạng mục','項目'))?></th><th><?=e($tr('Kết quả','結果'))?></th><th><?=e($tr('Chi tiết','詳細'))?></th></tr></thead>
    <tbody><?php foreach($rows as [$name,$pass,$detail]): ?>
    <tr><th scope="row"><?=e($name)?></th><td><span class="badge <?= $pass===null?'bg-secondary-lt':($pass?'bg-success-lt':'bg-warning-lt') ?>">
      <?=e($pass===null?$tr('Chưa xác minh','未検証'):($pass?$tr('Sẵn sàng','利用可能'):$tr('Cần kiểm tra','要確認')))?>
    </span></td><td><?=e($detail)?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section></div>
<?php admin_end(); ?>
