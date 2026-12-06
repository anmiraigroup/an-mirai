<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();require_once __DIR__.'/../lib/v094_compat.php';require_once __DIR__.'/../lib/site_runtime.php';require_once __DIR__.'/../lib/member_accounts.php';member_ensure_schema();
require_once __DIR__.'/../lib/account_mail.php';
$error='';$notice='';$ja=lang()==='ja';$enabled=site_setting('member_password_reset_enabled','0')==='1';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$email=strtolower(trim((string)($_POST['email']??'')));
 $notice=member_ui('Nếu email có tài khoản thành viên đang hoạt động, hệ thống sẽ gửi hướng dẫn reset.','有効な会員アカウントのメールであれば、再設定方法を送信します。');
 if($enabled&&filter_var($email,FILTER_VALIDATE_EMAIL)&&strlen($email)<=190){
  try{
   require_once __DIR__.'/../lib/public_registration.php';public_reg_schema();if(reg_rate_limit()){
    $q=db()->prepare("SELECT DISTINCT u.id,u.email FROM mg_users u LEFT JOIN mg_google_login_emails g ON g.user_id=u.id WHERE u.role='user' AND u.is_active=1 AND LEFT(u.username,9)<>'~deleted~' AND (LOWER(u.email)=? OR LOWER(u.username)=? OR g.email=?) LIMIT 2");$q->execute([$email,$email,$email]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($matches)===1&&esco_mail_cooldown_allows('password_reset',$email,60)){$token=bin2hex(random_bytes(32));$pdo=db();$pdo->beginTransaction();$pdo->prepare('DELETE FROM mg_member_password_resets WHERE user_id=?')->execute([(int)$matches[0]['id']]);$pdo->prepare('INSERT INTO mg_member_password_resets(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))')->execute([(int)$matches[0]['id'],hash('sha256',$token)]);$pdo->commit();member_send_reset_email($email,$token,(int)$matches[0]['id']);}
   }
  }catch(Throwable $e){if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();error_log('Member password reset request failed');}
 }
}
v094_site_head(member_ui('Quên mật khẩu','パスワード再設定'));v0922_site_nav();?>
<link rel="stylesheet" href="<?=e(url('assets/registration.css?v=1181'))?>"><main class="wrap narrow"><section class="panel reg-panel"><h1><?=e(member_ui('Quên mật khẩu','パスワード再設定'))?></h1>
<?php if(!$enabled):?><p class="alert"><?=e(member_ui('Chức năng tự reset mật khẩu hiện đang tắt. Hãy liên hệ Admin.','会員によるパスワード再設定は現在無効です。管理者にお問い合わせください。'))?></p>
<?php else:?><p><?=e(member_ui('Nhập email thành viên đã đăng ký. Nếu tài khoản hợp lệ, email reset sẽ được gửi. Liên kết có hiệu lực 30 phút.','登録済みメールアドレスを入力してください。有効な場合、30分間有効な再設定リンクを送信します。'))?></p>
<?php if($notice):?><p class="alert" role="status"><?=e($notice)?></p><?php endif;?><?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?>
<form method="post"><?=csrf_field()?><label><?=e(member_ui('Email dùng để đăng nhập','ログイン用メールアドレス'))?><input type="email" name="email" maxlength="190" autocomplete="email" required></label><button type="submit" class="btn"><?=e(member_ui('Gửi liên kết đặt lại mật khẩu','再設定リンクを送信'))?></button></form><?php endif;?>
<p><a href="<?=e(url('modules/user_login.php'))?>">← <?=e(t('login'))?></a></p></section></main><?php site_end(); ?>
