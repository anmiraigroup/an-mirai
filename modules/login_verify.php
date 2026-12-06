<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/site_runtime.php';
require_once __DIR__.'/../lib/login_2fa.php';
$error='';$notice='';$ja=lang()==='ja';
if(user()){
    if(in_array((string)(user()['role']??''),['admin','super_mod','mod','staff'],true))go_module('admin','dashboard');
    go_module('public','member');
}
$challenge=$_SESSION['login_2fa_challenge']??null;
if(!is_array($challenge)||!is_numeric($challenge['user_id']??null))go('modules/user_login.php');
if(in_array((string)($challenge['locale']??''),['vi','ja'],true))$_SESSION['language_public']=(string)$challenge['locale'];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();$action=(string)($_POST['action']??'verify');
    if($action==='resend'){
        $result=login_2fa_resend_current();
        if($result['status']==='challenge')$notice=$ja?'新しい確認コードをメールで送信しました。':'Đã gửi mã xác nhận mới qua email.';
        else $error=(string)($result['message']??'Không gửi được mã xác nhận.');
    }else{
        try{$result=login_2fa_verify_current(trim((string)($_POST['code']??'')));
            if($result['status']==='success'){
                if(in_array($result['role'],['admin','super_mod','mod','staff'],true))go_module('admin','dashboard');
                go_module('public','member');
            }
            $error=match($result['status']){
                'invalid'=>$ja?'コードが正しくありません。残り'.$result['remaining'].'回です。':'Mã chưa đúng. Anh còn '.$result['remaining'].' lần thử.',
                'locked'=>$ja?'試行回数の上限に達しました。ログインからやり直してください。':'Anh đã nhập sai quá 5 lần. Vui lòng đăng nhập lại để nhận mã mới.',
                'expired'=>$ja?'コードの有効期限が切れました。ログインからやり直してください。':'Mã đã hết hạn. Vui lòng đăng nhập lại để nhận mã mới.',
                default=>$ja?'認証セッションがありません。ログインしてください。':'Phiên xác minh không còn hợp lệ. Vui lòng đăng nhập lại.'
            };
            if(in_array($result['status'],['locked','expired','missing'],true))unset($_SESSION['login_2fa_challenge']);
        }catch(Throwable $exception){error_log('Login email verification failed: '.$exception->getMessage());$error=$ja?'認証を完了できませんでした。ログインからやり直してください。':'Không thể hoàn tất xác minh. Vui lòng đăng nhập lại.';}
    }
}
v094_site_head($ja?'メール認証':'Xác minh đăng nhập');v0922_site_nav();
?>
<link rel="stylesheet" href="<?=e(url('assets/registration.css?v=1181'))?>">
<main class="wrap narrow"><section class="panel reg-panel">
<h1><?=e($ja?'ログインを確認':'Xác minh đăng nhập')?></h1>
<p><?=e($ja?'新しい端末からのログインです。登録メールに送信した6桁のコードを入力してください。コードの有効期限は10分です。':'Đây là thiết bị mới hoặc lần đăng nhập đầu tiên. Nhập mã 6 số đã gửi tới email đăng ký. Mã có hiệu lực trong 10 phút.')?></p>
<p class="muted"><?=e($ja?'認証済みの端末は30日間信頼されます。':'Sau khi xác minh, thiết bị này được ghi nhớ trong 30 ngày.')?></p>
<?php if($error!==''):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($notice!==''):?><p class="alert" role="status"><?=e($notice)?></p><?php endif;?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="verify"><label><?=e($ja?'6桁の確認コード':'Mã xác nhận 6 số')?><input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus></label><button type="submit" class="btn"><?=e($ja?'確認してログイン':'Xác nhận và đăng nhập')?></button></form>
<form method="post" class="mt-3"><?=csrf_field()?><input type="hidden" name="action" value="resend"><button type="submit" class="btn secondary"><?=e($ja?'確認コードを再送':'Gửi lại mã xác nhận')?></button></form>
<p class="mt-3"><a href="<?=e(url('modules/user_login.php'))?>">← <?=e(t('login'))?></a></p>
</section></main><?php site_end(); ?>
