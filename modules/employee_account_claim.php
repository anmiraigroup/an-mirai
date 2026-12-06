<?php
/** @esco-module - Claim a pre-authorized employee member account. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();
require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/hrm_registration.php';
require_once __DIR__.'/../lib/member_accounts.php';
require_once __DIR__.'/../lib/employee_account_claims.php';
if(user())go_module('public','member');

$pdo=db();employee_account_claims_ensure_schema();member_ensure_schema();cms_oauth_schema();
$ja=lang()==='ja';$error='';$employee=null;$step='lookup';$publicId='';$birthDigits='';
if(!isset($_SESSION['employee_claim_verified'])||!is_array($_SESSION['employee_claim_verified']))$_SESSION['employee_claim_verified']=[];
foreach($_SESSION['employee_claim_verified'] as $key=>$item){if(!is_array($item)||(int)($item['expires']??0)<time())unset($_SESSION['employee_claim_verified'][$key]);}

$inactive="LOWER(TRIM(COALESCE(e.work_status,''))) IN ('không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false')";
$noMatch=$ja?'このIDと生年月日の組み合わせは確認できません。入力内容を確認してください。':'Mã chờ và ngày sinh không khớp hoặc tài khoản không còn trong danh sách chờ. Vui lòng kiểm tra lại.';
$claimUnavailable=$ja?'このIDでは登録できません。もう一度確認してください。':'Không thể tiếp tục với mã này. Vui lòng xác minh lại.';

/* A birth date stored in DATE/string form is compared as a real calendar date. */
$canonicalDate=static function(string $value):string {
    $value=trim($value);if($value==='')return '';
    if(preg_match('/^(\d{4})[-\/.年](\d{1,2})[-\/.月](\d{1,2})日?$/u',$value,$m)){$y=(int)$m[1];$mo=(int)$m[2];$d=(int)$m[3];}
    else {$digits=preg_replace('/\D/','',$value);if(strlen($digits)!==8)return ''; $y=(int)substr($digits,0,4);$mo=(int)substr($digits,4,2);$d=(int)substr($digits,6,2);}
    return checkdate($mo,$d,$y)?sprintf('%04d%02d%02d',$y,$mo,$d):'';
};
$verifiedEmployee=static function(int $id,string $birth)use($pdo,$inactive,$canonicalDate):?array {
    if($id<1)return null;
    $q=$pdo->prepare("SELECT e.id,e.full_name,e.employee_code,e.date_of_birth,co.name AS company_name FROM mg_employee_account_claims a JOIN mg_employees e ON e.id=a.employee_id LEFT JOIN mg_companies co ON co.id=e.company_id LEFT JOIN mg_users u ON u.employee_id=e.id WHERE a.employee_id=? AND a.is_enabled=1 AND a.claimed_at IS NULL AND u.id IS NULL AND NOT ($inactive) LIMIT 1");
    $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)return null;
    $stored=$canonicalDate((string)($row['date_of_birth']??''));if($stored===''||!hash_equals($stored,$birth))return null;
    return $row;
};

$completionEmail=(string)($_SESSION['employee_claim_complete_email']??'');
if(isset($_GET['complete'])){
    unset($_SESSION['employee_claim_complete_email']);
    if($completionEmail!=='')$step='complete';else go('modules/employee_account_claim.php');
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();$action=(string)($_POST['action']??'');$publicId=(string)($_POST['employee_id']??'');$id=employee_account_claim_parse_id($publicId);
    try{
        if(!employee_account_claim_rate_limit($id))throw new RuntimeException($ja?'時間をおいて再度お試しください。':'Đã có quá nhiều lượt thử. Vui lòng chờ 15 phút rồi thử lại.');
        if($action==='lookup'){
            $birthDigits=trim((string)($_POST['birth_date']??''));
            if(!preg_match('/^\d{8}$/D',$birthDigits)||$canonicalDate($birthDigits)!==$birthDigits)throw new RuntimeException($ja?'生年月日はYYYYMMDDの8桁で入力してください。':'Ngày sinh cần gồm đúng 8 chữ số theo dạng YYYYMMDD; tháng hoặc ngày có một chữ số thì thêm số 0 phía trước.');
            $employee=$verifiedEmployee($id,$birthDigits);
            if(!$employee)throw new RuntimeException($noMatch);
            $token=bin2hex(random_bytes(32));$_SESSION['employee_claim_verified'][hash('sha256',$token)]=['employee_id'=>$id,'birth'=>$birthDigits,'expires'=>time()+600];
            $_SESSION['employee_claim_current_token']=$token;$step='claim';
        }elseif($action==='claim'){
            $token=(string)($_POST['verification_token']??'');$tokenKey=hash('sha256',$token);$record=$_SESSION['employee_claim_verified'][$tokenKey]??null;
            if(!is_string($token)||strlen($token)!==64||!is_array($record)||(int)($record['expires']??0)<time()||(int)($record['employee_id']??0)!==$id)throw new RuntimeException($claimUnavailable);
            $employee=employee_account_claim_preview($id);if(!$employee)throw new RuntimeException($claimUnavailable);
            $email=strtolower(trim((string)($_POST['email']??'')));$password=(string)($_POST['password']??'');$passwordConfirm=(string)($_POST['password_confirm']??'');
            if(!reg_email($email))throw new RuntimeException($ja?'有効なメールアドレスを入力してください。':'Email không hợp lệ.');
            if(char_len($password)<8||strlen($password)>72)throw new RuntimeException($ja?'新しいパスワードは8文字以上で入力してください。':'Mật khẩu mới cần có ít nhất 8 ký tự và tối đa 72 byte.');
            if(!hash_equals($password,$passwordConfirm))throw new RuntimeException($ja?'2つのパスワードが一致しません。':'Hai lần nhập mật khẩu chưa khớp.');
            if(member_is_default_password($password))throw new RuntimeException($ja?'初期パスワード以外を設定してください。':'Hãy chọn mật khẩu khác mật khẩu mặc định.');

            $pdo->beginTransaction();
            $lock=$pdo->prepare("SELECT a.employee_id FROM mg_employee_account_claims a JOIN mg_employees e ON e.id=a.employee_id WHERE a.employee_id=? AND a.is_enabled=1 AND a.claimed_at IS NULL AND NOT ($inactive) FOR UPDATE");$lock->execute([$id]);
            if(!$lock->fetchColumn())throw new RuntimeException($claimUnavailable);
            $emp=$pdo->prepare('SELECT e.id,e.full_name,e.work_status,e.date_of_birth FROM mg_employees e WHERE e.id=? FOR UPDATE');$emp->execute([$id]);$person=$emp->fetch(PDO::FETCH_ASSOC);
            /* Recheck the same birth date while holding the employee row lock. */
            if(!$person||$canonicalDate((string)($person['date_of_birth']??''))!==($record['birth']??''))throw new RuntimeException($claimUnavailable);
            if(in_array(strtolower(trim((string)$person['work_status'])),['không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false'],true))throw new RuntimeException($claimUnavailable);
            $dup=$pdo->prepare('SELECT id FROM mg_users WHERE employee_id=? OR LOWER(username)=? OR LOWER(email)=? LIMIT 1 FOR UPDATE');$dup->execute([$id,$email,$email]);if($dup->fetchColumn())throw new RuntimeException($ja?'すでに登録済みか、このメールは使用されています。':'Hồ sơ đã có tài khoản hoặc email này đang được sử dụng.');
            $google=$pdo->prepare('SELECT user_id FROM mg_google_login_emails WHERE email=? LIMIT 1 FOR UPDATE');$google->execute([$email]);if($google->fetchColumn())throw new RuntimeException($ja?'このメールは別のアカウントで使用されています。':'Email này đang được liên kết với thành viên khác.');
            $create=$pdo->prepare("INSERT INTO mg_users(username,email,password_hash,display_name,role,employee_id,is_active) VALUES(?,?,?,?,'user',?,1)");$create->execute([$email,$email,password_hash($password,PASSWORD_DEFAULT),(string)$person['full_name'],$id]);$userId=(int)$pdo->lastInsertId();
            member_audit($pdo,$userId,null,'employee_account_claimed','Self-claimed employee account');
            $update=$pdo->prepare('UPDATE mg_employee_account_claims SET claimed_user_id=?,claimed_at=NOW(),is_enabled=0 WHERE employee_id=? AND claimed_at IS NULL AND is_enabled=1');$update->execute([$userId,$id]);if($update->rowCount()!==1)throw new RuntimeException($claimUnavailable);
            $pdo->commit();unset($_SESSION['employee_claim_verified'][$tokenKey],$_SESSION['employee_claim_current_token']);$_SESSION['employee_claim_complete_email']=$email;header('Location: '.url('modules/employee_account_claim.php?complete=1'));exit;
        }else throw new RuntimeException(t('invalid_data'));
    }catch(Throwable $ex){
        if($pdo->inTransaction())$pdo->rollBack();error_log('Employee account claim failed: '.$ex->getMessage());
        $error=$ex instanceof PDOException?($ja?'登録できません。メールアドレスが使用済みでないか確認してください。':'Không thể tạo tài khoản. Hãy kiểm tra email hoặc liên hệ quản lý.'):$ex->getMessage();
        if($action==='claim'){$token=(string)($_POST['verification_token']??'');$tokenKey=hash('sha256',$token);$record=$_SESSION['employee_claim_verified'][$tokenKey]??null;if(is_array($record)&&(int)($record['expires']??0)>=time()&&(int)($record['employee_id']??0)===$id){$employee=employee_account_claim_preview($id);if($employee){$step='claim';$_SESSION['employee_claim_current_token']=$token;}}}
    }
}

if($step==='claim'&&!$employee){$token=(string)($_SESSION['employee_claim_current_token']??'');$record=$_SESSION['employee_claim_verified'][hash('sha256',$token)]??null;if(is_array($record)&&(int)($record['expires']??0)>=time()){$employee=employee_account_claim_preview((int)$record['employee_id']);$publicId=employee_account_claim_public_id((int)$record['employee_id']);}if(!$employee)$step='lookup';}
$currentToken=(string)($_SESSION['employee_claim_current_token']??'');

v094_site_head($ja?'アカウント有効化':'Kích hoạt tài khoản');v0922_site_nav();?>
<link rel="stylesheet" href="<?=e(url('assets/employee-account-claim.css?v=1021'))?>">
<main class="wrap narrow employee-claim-page"><section class="panel employee-claim-card"><span class="employee-claim-kicker">AnMirai</span>
<?php if($step==='complete'):?>
<div class="employee-claim-success"><span class="employee-claim-success-icon" aria-hidden="true">✓</span><h1><?=e($ja?'登録が完了しました':'Kích hoạt thành công')?></h1><p><?=e($ja?'メールアドレスと新しいパスワードでログインしてください。':'Tài khoản đã được kích hoạt. Thành viên hãy đăng nhập bằng email và mật khẩu mới.')?></p><strong><?=e($completionEmail)?></strong><a class="btn" href="<?=e(url('modules/user_login.php'))?>"><?=e($ja?'ログインへ':'Chuyển tới trang đăng nhập')?></a></div>
<?php else:?>
<h1><?=e($ja?'アカウント有効化':'Kích hoạt tài khoản')?></h1>
<p class="muted"><?=e($step==='claim'?($ja?'確認できました。ログインに使うメールアドレスと新しいパスワードを設定してください。':'Đã xác nhận đúng hồ sơ. Hãy nhập email và tạo mật khẩu mới để đăng nhập.') : ($ja?'ステップ1：労働者IDと生年月日を確認します。':'Bước 1: nhập mã chờ và ngày sinh để xác minh hồ sơ.'))?></p>
<?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($step==='lookup'||!$employee):?><form method="post" class="employee-claim-form" novalidate><?=csrf_field()?><input type="hidden" name="action" value="lookup"><label><?=e($ja?'ステップ1 — 労働者ID':'Bước 1 — Mã số chờ kích hoạt')?><input name="employee_id" inputmode="text" pattern="ESCO-[0-9]{4,10}" maxlength="15" placeholder="ESCO-0010" value="<?=e($publicId)?>" required autocomplete="off" autocapitalize="characters"></label><label><?=e($ja?'生年月日（YYYYMMDD、8桁）':'Ngày sinh (8 chữ số: YYYYMMDD)')?><input name="birth_date" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" placeholder="19980104" value="<?=e($birthDigits)?>" required autocomplete="bday" aria-describedby="birthDateHelp"></label><small id="birthDateHelp"><?=e($ja?'月または日が1桁の場合は、先頭に0を付けて8桁にしてください。':'Nếu tháng hoặc ngày có một chữ số, thêm số 0 ở đầu để đủ 8 số. Ví dụ: 1998/1/4 → 19980104.')?></small><button class="btn" type="submit"><?=e($ja?'確認':'Xác nhận')?></button></form>
<?php else:?><div class="employee-claim-identity"><small><?=e($ja?'確認済みの労働者':'Hồ sơ đã xác minh')?></small><strong><?=e($employee['full_name'])?></strong><span><?=e($ja?'労働者ID':'Mã hồ sơ')?>: <?=e(employee_account_claim_public_id((int)$employee['id']))?><?php if(!empty($employee['company_name'])):?> · <?=e($employee['company_name'])?><?php endif;?></span></div><form method="post" class="employee-claim-form"><?=csrf_field()?><input type="hidden" name="action" value="claim"><input type="hidden" name="employee_id" value="<?=e(employee_account_claim_public_id((int)$employee['id']))?>"><input type="hidden" name="verification_token" value="<?=e($currentToken)?>"><label>Email<input type="email" name="email" maxlength="190" autocomplete="email" required></label><label><?=e($ja?'新しいパスワード（8文字以上）':'Mật khẩu mới (ít nhất 8 ký tự)')?><input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label><label><?=e($ja?'新しいパスワード（確認）':'Nhập lại mật khẩu mới')?><input type="password" name="password_confirm" minlength="8" maxlength="72" autocomplete="new-password" required></label><button class="btn" type="submit"><?=e($ja?'アカウントを有効化':'Xác nhận và kích hoạt tài khoản')?></button></form><a class="employee-claim-back" href="<?=e(url('modules/employee_account_claim.php'))?>"><?=e($ja?'別のIDを確認':'Quay lại xác minh mã khác')?></a><?php endif;?>
<?php endif;?></section></main><?php site_end(); ?>

