<?php
require __DIR__.'/_init.php';
$accountId=(int)$admin['id'];$error='';$ja=lang()==='ja';
$label=static fn(string $vi,string $jp):string=>$ja?$jp:$vi;
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        verify_csrf();$action=(string)($_POST['action']??'');
        if($action==='profile'){
            $name=trim((string)($_POST['display_name']??''));
            if($name===''||char_len($name)>150)throw new RuntimeException($label('Họ tên không hợp lệ.','表示名を確認してください。'));
            db()->prepare('UPDATE mg_users SET display_name=? WHERE id=?')->execute([$name,$accountId]);
            $_SESSION['user']['display_name']=$name;go('admin/my_account.php?saved=profile');
        }
        if($action==='password'){
            $current=(string)($_POST['current_password']??'');$password=(string)($_POST['password']??'');$confirm=(string)($_POST['password_confirm']??'');
            $query=db()->prepare('SELECT password_hash FROM mg_users WHERE id=? AND is_active=1 LIMIT 1');$query->execute([$accountId]);$hash=(string)$query->fetchColumn();
            if($hash===''||!password_verify($current,$hash))throw new RuntimeException($label('Mật khẩu hiện tại không đúng.','現在のパスワードが違います。'));
            if(char_len($password)<8||strlen($password)>72)throw new RuntimeException($label('Mật khẩu mới cần ít nhất 8 ký tự và tối đa 72 byte.','新しいパスワードは8文字以上、72バイト以下にしてください。'));
            if(!hash_equals($password,$confirm))throw new RuntimeException(t('password_mismatch'));
            db()->prepare('UPDATE mg_users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$accountId]);
            session_regenerate_id(true);go('admin/my_account.php?saved=password');
        }
        throw new RuntimeException(t('invalid_data'));
    }catch(Throwable $exception){$error=$exception instanceof PDOException?t('save_failed'):$exception->getMessage();}
}
$query=db()->prepare('SELECT username,display_name,email,role,employee_id FROM mg_users WHERE id=? LIMIT 1');$query->execute([$accountId]);$profile=$query->fetch(PDO::FETCH_ASSOC)?:[];
$employee=null;if(!empty($profile['employee_id'])){$query=db()->prepare('SELECT employee_code,full_name FROM mg_employees WHERE id=? LIMIT 1');$query->execute([(int)$profile['employee_id']]);$employee=$query->fetch(PDO::FETCH_ASSOC)?:null;}
$role=(string)($profile['role']??$admin['role']);
require __DIR__.'/_layout.php';admin_begin('my_details','dashboard');
?>
<div class="admin-content" style="max-width:900px"><div class="admin-actions"><div><h1><?=e($label('Thông tin của tôi','マイアカウント'))?></h1><p class="muted"><?=e($label('Quản lý tên hiển thị và mật khẩu đăng nhập của bạn.','表示名とログインパスワードを管理します。'))?></p></div></div>
<?php if($error!==''):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?><?php if(isset($_GET['saved'])):?><p class="msg-ok" role="status"><?=e($label('Đã lưu thay đổi.','変更を保存しました。'))?></p><?php endif;?>
<section class="admin-card"><h2><?=e($label('Thông tin tài khoản','アカウント情報'))?></h2><form method="post" class="admin-form" style="grid-template-columns:1fr 1fr"><?=csrf_field()?><input type="hidden" name="action" value="profile"><label><?=e($label('Tên đăng nhập','ログイン名'))?><input value="<?=e($profile['username']??'')?>" readonly></label><label><?=e($label('Quyền','権限'))?><input value="<?=e(t('role_'.hrm_normalize_role($role)))?>" readonly></label><label><?=e($label('Email','メールアドレス'))?><input value="<?=e($profile['email']??'—')?>" readonly></label><label><?=e($label('Họ và tên hiển thị','表示名'))?><input name="display_name" maxlength="150" value="<?=e($profile['display_name']??'')?>" required></label><?php if($employee):?><label><?=e($label('Hồ sơ lao động liên kết','連携中の労働者プロフィール'))?><input value="<?=e($employee['full_name'].' · '.$employee['employee_code'])?>" readonly></label><?php endif;?><button class="button-main" type="submit"><?=e(t('save'))?></button></form></section>
<section class="admin-card" id="password"><h2><?=e($label('Đổi mật khẩu','パスワード変更'))?></h2><form method="post" class="admin-form" style="grid-template-columns:1fr 1fr"><?=csrf_field()?><input type="hidden" name="action" value="password"><label class="wide"><?=e($label('Mật khẩu hiện tại','現在のパスワード'))?><input type="password" name="current_password" autocomplete="current-password" required></label><label><?=e($label('Mật khẩu mới (từ 8 ký tự)','新しいパスワード（8文字以上）'))?><input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label><label><?=e($label('Nhập lại mật khẩu mới','新しいパスワード（確認）'))?><input type="password" name="password_confirm" minlength="8" maxlength="72" autocomplete="new-password" required></label><button class="button-main" type="submit"><?=e(t('save'))?></button></form></section></div>
<?php admin_end(); ?>
