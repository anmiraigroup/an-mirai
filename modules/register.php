<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();
require_once __DIR__.'/../lib/v094_compat.php';require_once __DIR__.'/../lib/public_registration.php';
if(user())go_module('public','member');header('Referrer-Policy: no-referrer');
$error='';$notice='';$complete=false;$name='';$email='';
if(is_string($_SESSION['signup_notice']??null)){$notice=$_SESSION['signup_notice'];$complete=true;unset($_SESSION['signup_notice']);}
try{
 public_reg_schema();
 if(isset($_GET['verify'])){
  $token=is_string($_GET['verify'])?$_GET['verify']:'';
  if(public_reg_activate($token)||reg_activate($token)){$complete=true;$notice=lang()==='ja'?'有効化しました。ログインしてください。':'Đã kích hoạt tài khoản. Anh/chị có thể đăng nhập.';}else $error=lang()==='ja'?'リンクが無効・期限切れ、または使用済みです。管理者に再送を依頼してください。':'Link không hợp lệ, hết hạn hoặc đã dùng. Hãy liên hệ Admin để gửi lại.';
 }elseif($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();if(!public_reg_enabled())throw new RuntimeException(lang()==='ja'?'現在、新規会員登録を受け付けていません。':'Hiện đang tắt chức năng đăng ký thành viên mới.');if(!reg_rate_limit())throw new RuntimeException(lang()==='ja'?'時間をおいて再度お試しください。':'Đã thử đăng ký nhiều lần. Vui lòng thử lại sau.');
  $name=trim((string)($_POST['full_name']??''));$email=trim((string)($_POST['email']??''));
  [$id,$registered,$token]=public_reg_create($name,$email,(string)($_POST['password']??''));$complete=true;
  $notice=public_reg_send($registered,$token,$name)?(lang()==='ja'?'確認メールを送信しました。24時間以内にリンクを開いてください。':'Đã gửi email kích hoạt. Vui lòng mở link trong email trong vòng 24 giờ.'):(lang()==='ja'?'承認待ちアカウントを作成しました。メール送信できないため管理者にお問い合わせください。':'Đã tạo tài khoản chờ kích hoạt nhưng chưa gửi được email. Vui lòng liên hệ Admin để gửi lại hoặc kích hoạt.');
  $_SESSION['signup_notice']=$notice;go('modules/register.php?sent=1');
 }
}catch(Throwable $ex){error_log('Public signup failed: '.$ex->getMessage());$error=$ex instanceof PDOException?t('reg_generic_error'):$ex->getMessage();}
v094_site_head(t('reg_title'));v0922_site_nav();$registrationEnabled=public_reg_enabled(); ?>
<link rel="stylesheet" href="<?=e(url('assets/registration.css'))?>"><main class="wrap narrow"><section class="panel reg-panel"><h1><?=e(lang()==='ja'?'会員登録':'Đăng ký thành viên')?></h1><p><?=e(lang()==='ja'?'氏名・メール・パスワードを入力してください。メールのリンク、または管理者の承認で有効になります。':'Nhập họ tên, email và mật khẩu. Tài khoản chỉ hoạt động sau khi bấm link kích hoạt trong email hoặc được Admin kích hoạt.')?></p>
<?php if($error):?><div class="alert" role="alert"><?=e($error)?></div><?php endif;?><?php if($notice):?><p class="reg-notice" role="status"><?=e($notice)?></p><?php endif;?>
<?php if(!$registrationEnabled&&!isset($_GET['verify'])):?><div class="alert" role="status"><?=e(lang()==='ja'?'現在、新規会員登録を停止しています。':'Hiện chưa mở đăng ký thành viên mới. Vui lòng liên hệ quản lý nếu cần hỗ trợ.')?></div><?php elseif(!$complete&&!isset($_GET['verify'])):?><form method="post"><?=csrf_field()?>
<label><?=e(lang()==='ja'?'氏名（表示名）':'Họ và tên (Tên hiển thị)')?><input name="full_name" maxlength="150" autocomplete="name" value="<?=e($name)?>" required></label>
<label><?=e(lang()==='ja'?'ログインに使用するメールアドレス':'Email dùng để đăng nhập')?><input name="email" type="email" maxlength="190" autocomplete="email" value="<?=e($email)?>" required></label>
<label><?=e(lang()==='ja'?'パスワード（8文字以上）':'Mật khẩu (từ 8 ký tự)')?><input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
<button type="submit" class="btn"><?=e(lang()==='ja'?'登録する':'Đăng ký')?></button></form><?php endif;?>
<p><a href="<?=e(url('modules/user_login.php'))?>"><?=e(t('login'))?></a></p></section></main><?php site_end(); ?>
