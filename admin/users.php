<?php
/** @esco-module: account management — Admin only. */
require __DIR__.'/_init.php';must_superadmin();require_once __DIR__.'/../lib/hrm_registration.php';require_once __DIR__.'/../lib/employee_account_claims.php';
require_once __DIR__.'/../lib/google_oauth.php';cms_oauth_schema();require_once __DIR__.'/../lib/public_registration.php';public_reg_schema();require_once __DIR__.'/../lib/member_accounts.php';require_once __DIR__.'/../lib/login_2fa.php';member_ensure_schema();
$error='';$validRoles=['admin','super_mod','mod','user'];
$employeeIdFromInput=static function($value):?int { $value=trim((string)$value);if($value==='')return null;$id=employee_account_claim_parse_id($value);if($id<1)throw new RuntimeException(t('invalid_data'));return $id; };
$rolesReady=hrm_roles_ready();
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        if(!$rolesReady)throw new RuntimeException(t('account_role_upgrade'));
        $action=(string)($_POST['action']??'');
        if($action==='edit_account'){
            $id=(int)($_POST['id']??0);$username=trim((string)($_POST['username']??''));$display=trim((string)($_POST['display_name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$employee=$employeeIdFromInput($_POST['employee_id']??'');
            if($id<1||!(preg_match('/^[A-Za-z0-9_.-]{4,40}$/D',$username)||reg_email($username))||$display===''||char_len($display)>150||($email!==''&&!reg_email($email))||($employee!==null&&$employee<1))throw new RuntimeException(t('invalid_data'));
            if(reg_email($username))$username=strtolower($username);
            $pdo->beginTransaction();$get=$pdo->prepare("SELECT id,username,email,display_name,role,employee_id FROM mg_users WHERE id=? AND LEFT(username,9)<>'~deleted~' FOR UPDATE");$get->execute([$id]);$old=$get->fetch(PDO::FETCH_ASSOC);if(!$old)throw new RuntimeException(t('not_found'));
            if((string)$old['role']==='user'){if($email!=='')$username=$email;elseif(reg_email($username))$email=strtolower($username);}
            $dup=$pdo->prepare("SELECT id FROM mg_users WHERE id<>? AND (LOWER(username)=? OR (?<>'' AND LOWER(email)=?)) FOR UPDATE");$dup->execute([$id,strtolower($username),$email,$email]);if($dup->fetchColumn())throw new RuntimeException(lang()==='ja'?'ユーザー名またはメールアドレスはすでに使われています。':'Tên đăng nhập hoặc email đã được tài khoản khác sử dụng.');
            if($email!==''){
                foreach(['hrm_public_signups','hrm_member_registration'] as $table){$check=$pdo->prepare("SELECT user_id FROM $table WHERE LOWER(email)=? AND user_id<>? FOR UPDATE");$check->execute([$email,$id]);if($check->fetchColumn())throw new RuntimeException(lang()==='ja'?'このメールアドレスは別の会員に登録されています。':'Email này đã được thành viên khác sử dụng.');}
                $check=$pdo->prepare('SELECT user_id FROM mg_google_login_emails WHERE email=? AND user_id<>? FOR UPDATE');$check->execute([$email,$id]);if($check->fetchColumn())throw new RuntimeException(lang()==='ja'?'このメールアドレスは別のGoogleログインに登録されています。':'Email này đang được dùng làm Gmail đăng nhập cho thành viên khác.');
            }
            if((string)$old['role']!=='user'){if($employee!==null)throw new RuntimeException(t('invalid_data'));$employee=$old['employee_id']!==null?(int)$old['employee_id']:null;}
            if($employee!==null){$check=$pdo->prepare('SELECT id FROM mg_employees WHERE id=? FOR UPDATE');$check->execute([$employee]);if(!$check->fetchColumn())throw new RuntimeException(t('invalid_data'));$check=$pdo->prepare('SELECT id FROM mg_users WHERE employee_id=? AND id<>? FOR UPDATE');$check->execute([$employee,$id]);if($check->fetchColumn())throw new RuntimeException(t('reg_already_linked'));}
            $hasPublic=$pdo->prepare('SELECT activated_at FROM mg_public_signups WHERE user_id=? FOR UPDATE');$hasPublic->execute([$id]);$public=$hasPublic->fetch(PDO::FETCH_ASSOC);
            $hasLegacy=$pdo->prepare('SELECT verified_at FROM mg_member_registration WHERE user_id=? FOR UPDATE');$hasLegacy->execute([$id]);$legacy=$hasLegacy->fetch(PDO::FETCH_ASSOC);
            if(($public||$legacy)&&$email==='')throw new RuntimeException(lang()==='ja'?'登録済み会員のメールアドレスは空欄にできません。':'Thành viên đã đăng ký cần có email.');
            $emailChanged=strtolower((string)($old['email']??''))!==$email;$identityChanged=$old['username']!==$username||$emailChanged;
            $pdo->prepare('UPDATE mg_users SET username=?,email=?,display_name=?,employee_id=? WHERE id=?')->execute([$username,$email!==''?$email:null,$display,$employee,$id]);
            if($public){$pending=$public['activated_at']===null;if($pending&&$emailChanged)$pdo->prepare('UPDATE mg_public_signups SET email=?,token_hash=NULL,expires_at=NULL WHERE user_id=?')->execute([$email,$id]);else $pdo->prepare('UPDATE mg_public_signups SET email=? WHERE user_id=?')->execute([$email,$id]);}
            if($legacy){$pending=$legacy['verified_at']===null;if($pending&&$emailChanged)$pdo->prepare('UPDATE mg_member_registration SET email=?,verify_token_hash=NULL,verify_expires_at=NULL WHERE user_id=?')->execute([$email,$id]);else $pdo->prepare('UPDATE mg_member_registration SET email=? WHERE user_id=?')->execute([$email,$id]);}
            if((string)$old['role']==='user'){
                if($identityChanged)member_revoke_sessions($pdo,$id);
                if($identityChanged||$old['display_name']!==$display||(string)($old['employee_id']??'')!==(string)($employee??''))member_audit($pdo,$id,(int)$admin['id'],'account_updated','Admin updated member account information');
            }
            if($identityChanged)login_2fa_revoke_user($id);
            $pdo->commit();
        }elseif($action==='google_email'){
            $id=(int)($_POST['id']??0);$email=strtolower(trim((string)($_POST['google_email']??'')));
            if($email!==''&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||!str_ends_with($email,'@gmail.com')))throw new RuntimeException(lang()==='ja'?'Gmailアドレスを入力してください。':'Nhập địa chỉ @gmail.com hợp lệ.');
            $pdo->beginTransaction();$q=$pdo->prepare("SELECT id FROM mg_users WHERE id=? AND LEFT(username,9)<>'~deleted~' FOR UPDATE");$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException(t('not_found'));
            if($email!==''){$q=$pdo->prepare('SELECT id FROM mg_users WHERE id<>? AND (LOWER(email)=? OR LOWER(username)=?) FOR UPDATE');$q->execute([$id,$email,$email]);if($q->fetchColumn())throw new RuntimeException(lang()==='ja'?'このGmailは別のアカウントに登録されています。':'Gmail này đã được gắn với tài khoản khác.');$q=$pdo->prepare('SELECT user_id FROM mg_google_login_emails WHERE email=? AND user_id<>? FOR UPDATE');$q->execute([$email,$id]);if($q->fetchColumn())throw new RuntimeException(t('invalid_data'));$pdo->prepare('INSERT INTO mg_google_login_emails(user_id,email) VALUES(?,?) ON DUPLICATE KEY UPDATE email=VALUES(email)')->execute([$id,$email]);}
            else $pdo->prepare('DELETE FROM mg_google_login_emails WHERE user_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM mg_google_identities WHERE user_id=?')->execute([$id]);$pdo->commit();go_module('admin','users',['ok'=>1]);
        }elseif($action==='resend_verification'){
            $id=(int)($_POST['id']??0);
            if(!public_reg_pending($pdo,$id)||!public_reg_resend($id))throw new RuntimeException(t('reg_email_unavailable'));
            go_module('admin','users',['ok'=>1]);
        }elseif($action==='issue_invite'){
            $id=$employeeIdFromInput($_POST['employee_id_invite']??'')??0;
            $exists=$pdo->prepare('SELECT id FROM mg_employees WHERE id=?');$exists->execute([$id]);
            if(!$exists->fetchColumn())throw new RuntimeException(t('invalid_data'));
            $q=$pdo->prepare('SELECT COUNT(*) FROM mg_users WHERE employee_id=?');$q->execute([$id]);
            if((int)$q->fetchColumn()>0)throw new RuntimeException(t('reg_already_linked'));
            $invite=strtoupper(bin2hex(random_bytes(10)));
            $pdo->prepare('INSERT INTO mg_account_invites(employee_id,code_hash,expires_at,issued_by,used_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 7 DAY),?,NULL) ON DUPLICATE KEY UPDATE code_hash=VALUES(code_hash),expires_at=VALUES(expires_at),issued_by=VALUES(issued_by),used_at=NULL')
                ->execute([$id,password_hash($invite,PASSWORD_DEFAULT),(int)$admin['id']]);
            $_SESSION['new_invite']=['employee'=>$id,'code'=>$invite];
            go_module('admin','users',['issued'=>1]);
        }elseif($action==='bulk'){
            $rows=$_POST['rows']??[];
            if(!is_array($rows)||count($rows)>40)throw new RuntimeException(t('invalid_data'));
            $pdo->beginTransaction();
            $get=$pdo->prepare('SELECT role,is_active,username,email FROM mg_users WHERE id=? FOR UPDATE');
            $update=$pdo->prepare('UPDATE mg_users SET username=?,display_name=?,role=?,employee_id=?,is_active=? WHERE id=?');
            foreach($rows as $id=>$x){
                if(!is_array($x))throw new RuntimeException(t('invalid_data'));
                $id=(int)$id;
                $name=trim((string)($x['username']??''));
                $display=trim((string)($x['display_name']??''));
                $role=(string)($x['role']??'user');
                $active=isset($x['is_active'])?1:0;
                $employee=$employeeIdFromInput($x['employee_id']??'');
                if(!(preg_match('/^[A-Za-z0-9_.-]{4,40}$/D',$name)||reg_email($name))||$display===''||char_len($display)>150||!in_array($role,$validRoles,true)||($employee!==null&&$employee<1))throw new RuntimeException(t('invalid_data'));
                $get->execute([$id]);$old=$get->fetch();if(!$old)throw new RuntimeException(t('not_found'));
                if($active && !$old['is_active']){
                  $newReg=$pdo->prepare('SELECT activated_at FROM mg_public_signups WHERE user_id=?');$newReg->execute([$id]);$pendingSignup=$newReg->fetch();if($pendingSignup&&$pendingSignup['activated_at']===null)throw new RuntimeException(lang()==='ja'?'承認待ち一覧から有効化してください。':'Hãy kích hoạt tại danh sách Chờ kích hoạt.');
                  $reg=$pdo->prepare('SELECT verified_at FROM mg_member_registration WHERE user_id=?');$reg->execute([$id]);$verification=$reg->fetch();
                  if($verification && $verification['verified_at']===null)throw new RuntimeException(t('reg_generic_error'));
                }
                if(!empty($old['email'])&&$old['username']===$old['email']&&$name!==$old['username'])throw new RuntimeException(t('reg_generic_error'));
                if($id===(int)$admin['id']&&($role!=='admin'||!$active))throw new RuntimeException(t('no_self_lock'));
                $isManagerRole=in_array($role,['mod','super_mod'],true);$wasManagerRole=in_array(hrm_normalize_role((string)$old['role']),['mod','super_mod'],true);
                if(($wasManagerRole&&!$isManagerRole)||(!$isManagerRole&&$role!==hrm_normalize_role((string)$old['role']))||($isManagerRole&&!$active)){
                    $linked=$pdo->prepare('SELECT COUNT(*) FROM mg_company_contacts WHERE user_id=?');$linked->execute([$id]);
                    if((int)$linked->fetchColumn()>0)throw new RuntimeException(t('contact_unlink_before_role_change'));
                }
                if($role!=='user')$employee=null;
                if($employee){$dup=$pdo->prepare('SELECT COUNT(*) FROM mg_users WHERE employee_id=? AND id<>?');$dup->execute([$employee,$id]);if((int)$dup->fetchColumn()>0)throw new RuntimeException(t('reg_already_linked'));}
                $update->execute([$name,$display,$role,$employee,$active,$id]);if(!$active)$pdo->prepare('DELETE FROM mg_member_password_resets WHERE user_id=?')->execute([$id]);if((int)$old['is_active']!==$active||hrm_normalize_role((string)$old['role'])!==$role){remember_login_revoke_user($id);login_2fa_revoke_user($id);}if($old['role']==='user'&&((int)$old['is_active']!==$active||hrm_normalize_role((string)$old['role'])!==$role))member_revoke_sessions($pdo,$id);if($old['role']==='user'&&((int)$old['is_active']!==$active||hrm_normalize_role((string)$old['role'])!==$role))member_audit($pdo,$id,(int)$admin['id'],'account_updated',((int)$old['is_active']!==$active?'active='.$active.'; ':'').'role='.$role);
            }
            $admins=(int)$pdo->query("SELECT COUNT(*) FROM mg_users WHERE role='admin' AND is_active=1")->fetchColumn();
            if($admins<1)throw new RuntimeException(t('keep_admin'));
            $pdo->commit();
        }elseif($action==='create'){
            $name=trim((string)($_POST['username']??''));$display=trim((string)($_POST['display_name']??''));
            $role=(string)($_POST['role']??'user');$pass=(string)($_POST['password']??'');$confirm=(string)($_POST['password_confirm']??'');
            $employee=$employeeIdFromInput($_POST['employee_id']??'');
            $loginEmail=$role==='user'&&reg_email($name)?strtolower($name):null;
            if(!(preg_match('/^[A-Za-z0-9_.-]{4,40}$/D',$name)||reg_email($name))||$display===''||char_len($display)>150||char_len($pass)<8||!in_array($role,$validRoles,true)||($employee!==null&&$employee<1))throw new RuntimeException(t('invalid_data'));
            if(!hash_equals($pass,$confirm))throw new RuntimeException(t('password_mismatch'));
            if($role!=='user')$employee=null;
            if($role==='user'){$name=$loginEmail??$name;$dup=$pdo->prepare("SELECT id FROM mg_users WHERE LOWER(username)=? OR (?<>'' AND LOWER(email)=?) LIMIT 1");$dup->execute([strtolower($name),$loginEmail??'',$loginEmail??'']);if($dup->fetchColumn())throw new RuntimeException(lang()==='ja'?'このメールアドレスまたはユーザー名はすでに使われています。':'Email hoặc tên đăng nhập này đã được sử dụng.');if($loginEmail!==null){$dup=$pdo->prepare('SELECT user_id FROM mg_google_login_emails WHERE LOWER(email)=? LIMIT 1');$dup->execute([$loginEmail]);if($dup->fetchColumn())throw new RuntimeException(lang()==='ja'?'このメールアドレスはGoogleログインに使用されています。':'Email này đang được dùng cho đăng nhập Google.');}}
            if($employee){$dup=$pdo->prepare('SELECT COUNT(*) FROM mg_users WHERE employee_id=?');$dup->execute([$employee]);if((int)$dup->fetchColumn()>0)throw new RuntimeException(t('reg_already_linked'));}
            $pdo->prepare('INSERT INTO mg_users(username,email,password_hash,display_name,role,employee_id,is_active) VALUES(?,?,?,?,?,?,1)')->execute([$name,$loginEmail,password_hash($pass,PASSWORD_DEFAULT),$display,$role,$employee]);$newId=(int)$pdo->lastInsertId();if($role==='user'){if(member_is_default_password($pass))member_set_force_change($pdo,$newId,true);member_audit($pdo,$newId,(int)$admin['id'],'account_created','Member account created');}
        }elseif($action==='password'){
            $id=(int)($_POST['id']??0);$pass=(string)($_POST['password']??'');$confirm=(string)($_POST['password_confirm']??'');
            if($id<1||char_len($pass)<8)throw new RuntimeException(t('invalid_data'));
            if(!hash_equals($pass,$confirm))throw new RuntimeException(t('password_mismatch'));
            $exists=$pdo->prepare('SELECT id,role FROM mg_users WHERE id=?');$exists->execute([$id]);$target=$exists->fetch(PDO::FETCH_ASSOC);
            if(!$target)throw new RuntimeException(t('not_found'));
            $pdo->prepare('UPDATE mg_users SET password_hash=? WHERE id=?')->execute([password_hash($pass,PASSWORD_DEFAULT),$id]);remember_login_revoke_user($id);login_2fa_revoke_user($id);if($target['role']==='user'){member_set_force_change($pdo,$id,false);member_revoke_sessions($pdo,$id);member_audit($pdo,$id,(int)$admin['id'],'password_reset_by_admin','Admin reset the password');}
        }elseif($action==='set_default_password'){
            $id=(int)($_POST['id']??0);$q=$pdo->prepare("SELECT role,is_active FROM mg_users WHERE id=? AND LEFT(username,9)<>'~deleted~'");$q->execute([$id]);$target=$q->fetch(PDO::FETCH_ASSOC);
            if(!$target||$target['role']!=='user'||!(int)$target['is_active'])throw new RuntimeException(t('invalid_data'));
            $pdo->beginTransaction();$pdo->prepare('UPDATE mg_users SET password_hash=? WHERE id=?')->execute([password_hash(member_default_password(),PASSWORD_DEFAULT),$id]);member_set_force_change($pdo,$id,false);member_revoke_sessions($pdo,$id);login_2fa_revoke_user($id);member_audit($pdo,$id,(int)$admin['id'],'default_password_set','Admin reset the password; member may log in directly');$pdo->prepare('DELETE FROM mg_member_password_resets WHERE user_id=?')->execute([$id]);$pdo->commit();
        }elseif($action==='offboarding'){
            $id=(int)($_POST['id']??0);$decision=(string)($_POST['decision']??'');if(!in_array($decision,['keep','lock'],true))throw new RuntimeException(t('invalid_data'));
            $pdo->beginTransaction();$q=$pdo->prepare("SELECT u.role,u.employee_id,hp.resignation_date FROM mg_users u LEFT JOIN mg_employee_profile hp ON hp.employee_id=u.employee_id WHERE u.id=? AND LEFT(u.username,9)<>'~deleted~' FOR UPDATE");$q->execute([$id]);$target=$q->fetch(PDO::FETCH_ASSOC);
            if(!$target||$target['role']!=='user'||empty($target['resignation_date'])||$target['resignation_date']>date('Y-m-d'))throw new RuntimeException(member_ui('Chỉ xử lý được tài khoản có hồ sơ đã nghỉ việc.','退職日を過ぎた会員のみ確認できます。'));
            if($decision==='lock'){$pdo->prepare('UPDATE mg_users SET is_active=0 WHERE id=?')->execute([$id]);member_revoke_sessions($pdo,$id);}
            $pdo->prepare('INSERT INTO mg_member_security(user_id,offboarding_decision,offboarding_reviewed_by,offboarding_reviewed_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE offboarding_decision=VALUES(offboarding_decision),offboarding_reviewed_by=VALUES(offboarding_reviewed_by),offboarding_reviewed_at=NOW()')->execute([$id,$decision==='keep'?'retained':'locked',(int)$admin['id']]);member_audit($pdo,$id,(int)$admin['id'],'offboarding_reviewed',$decision==='keep'?'Admin approved continued access':'Admin locked account after resignation');$pdo->commit();
        }elseif($action==='delete'){
            // Logical deletion: references from exam attempts, approval history, ESCO
            // assignments and stamp logs continue to reference this immutable user ID.
            // Hide the account and revoke all login access, do not disable FK checks.
            $id=(int)($_POST['id']??0);
            if($id<1||$id===(int)$admin['id'])throw new RuntimeException(t('no_self_lock'));
            $pdo->beginTransaction();
            $old=$pdo->prepare('SELECT id,role,is_active,employee_id FROM mg_users WHERE id=? FOR UPDATE');
            $old->execute([$id]);$v=$old->fetch(PDO::FETCH_ASSOC);
            if(!$v)throw new RuntimeException(t('not_found'));
            if($v['role']==='admin'&&(int)$v['is_active']===1){
                $n=(int)$pdo->query("SELECT COUNT(*) FROM mg_users WHERE role='admin' AND is_active=1")->fetchColumn();
                if($n<=1)throw new RuntimeException(t('keep_admin'));
            }
            $pdo->prepare('DELETE FROM mg_google_identities WHERE user_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM mg_google_login_emails WHERE user_id=?')->execute([$id]);
            // Sever verification linkage so an employee can be registered again.
            $pdo->prepare('DELETE FROM mg_member_registration WHERE user_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM mg_public_signups WHERE user_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM mg_member_password_resets WHERE user_id=?')->execute([$id]);
            remember_login_revoke_user($id);
            login_2fa_revoke_user($id);
            // Keep old responsibility history but detach the deleted Mod from the live contact.
            $pdo->prepare('UPDATE mg_company_contacts SET user_id=NULL WHERE user_id=?')->execute([$id]);
            $pdo->prepare('UPDATE mg_company_esco_assignments SET ended_at=NOW(),is_primary=0 WHERE user_id=? AND ended_at IS NULL')->execute([$id]);
            $pdo->prepare('UPDATE mg_users SET is_active=0,username=?,email=NULL,employee_id=NULL,display_name=?,role=? WHERE id=?')
                ->execute(['~deleted~'.$id,'Tài khoản đã xóa #'.$id,'user',$id]);
            if($v['role']==='user')member_audit($pdo,$id,(int)$admin['id'],'account_deleted','Member account logically deleted');
            $pdo->commit();
        }else throw new RuntimeException(t('invalid_data'));
        go_module('admin','users',['ok'=>1]);
    }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();if($ex->getMessage()!=='mail_cooldown')error_log('ESCO users: '.$ex->getMessage());$error=$ex instanceof PDOException?t('save_failed'):($ex->getMessage()==='mail_cooldown'?t('reg_email_cooldown'):$ex->getMessage());}
}
$q=trim((string)($_GET['q']??''));$status=(string)($_GET['status']??'all');if(!in_array($status,['all','pending','active','inactive','unlinked','departed'],true))$status='all';$page=max(1,(int)($_GET['p']??1));$limit=30;
$pendingSql="(u.role='user' AND u.is_active=0 AND (EXISTS (SELECT 1 FROM mg_public_signups ps WHERE ps.user_id=u.id AND ps.activated_at IS NULL) OR EXISTS (SELECT 1 FROM mg_member_registration rs WHERE rs.user_id=u.id AND rs.verified_at IS NULL)))";
$baseWhere=" WHERE LEFT(u.username,9)<>'~deleted~'";
$statusSummary=$pdo->query("SELECT COUNT(*) total,SUM($pendingSql) pending,SUM(u.is_active=1) active,SUM(u.is_active=0 AND NOT $pendingSql) inactive,SUM(u.role='user' AND u.employee_id IS NULL AND NOT $pendingSql) unlinked,SUM(u.role='user' AND u.is_active=1 AND hp.resignation_date IS NOT NULL AND hp.resignation_date<=CURDATE()) departed FROM mg_users u LEFT JOIN mg_employee_profile hp ON hp.employee_id=u.employee_id".$baseWhere)->fetch(PDO::FETCH_ASSOC);
$where=$baseWhere;$par=[];if($status==='pending')$where.=' AND '.$pendingSql;elseif($status==='active')$where.=' AND u.is_active=1';elseif($status==='inactive')$where.=' AND u.is_active=0 AND NOT '.$pendingSql;elseif($status==='unlinked')$where.=" AND u.role='user' AND u.employee_id IS NULL AND NOT $pendingSql";elseif($status==='departed')$where.=' AND u.role=\'user\' AND u.is_active=1 AND hp.resignation_date IS NOT NULL AND hp.resignation_date<=CURDATE()';
if($q!==''){$where.=' AND (u.username LIKE :u OR u.email LIKE :e OR u.display_name LIKE :d)';$par=['u'=>'%'.$q.'%','e'=>'%'.$q.'%','d'=>'%'.$q.'%'];}
$joins=' FROM mg_users u LEFT JOIN mg_employee_profile hp ON hp.employee_id=u.employee_id LEFT JOIN mg_member_registration r ON r.user_id=u.id LEFT JOIN mg_public_signups ps ON ps.user_id=u.id LEFT JOIN (SELECT user_id,MAX(id) id FROM mg_company_contacts WHERE user_id IS NOT NULL GROUP BY user_id) cc ON cc.user_id=u.id LEFT JOIN mg_company_contacts c ON c.id=cc.id LEFT JOIN (SELECT user_id,MAX(logged_at) last_login FROM mg_login_history GROUP BY user_id) lh ON lh.user_id=u.id LEFT JOIN mg_member_security ms ON ms.user_id=u.id';
$s=$pdo->prepare('SELECT COUNT(DISTINCT u.id)'.$joins.$where);$s->execute($par);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/$limit));$page=min($page,$pages);
$s=$pdo->prepare('SELECT u.id,u.username,u.display_name,u.role,u.employee_id,u.is_active,u.email,r.user_id AS reg_id,r.verified_at,ps.user_id AS public_reg_id,ps.activated_at AS public_activated_at,c.name AS contact_name,c.id AS contact_id,hp.resignation_date,lh.last_login,COALESCE(ms.force_password_change,0) force_password_change,ms.offboarding_decision,ms.offboarding_reviewed_at'.$joins.$where.' ORDER BY u.id DESC LIMIT '.$limit.' OFFSET '.(($page-1)*$limit));$s->execute($par);$users=$s->fetchAll(PDO::FETCH_ASSOC);
$googleEmails=$pdo->query('SELECT user_id,email FROM mg_google_login_emails')->fetchAll(PDO::FETCH_KEY_PAIR);
$employeeOptions=$pdo->query('SELECT id,employee_code,full_name FROM mg_employees ORDER BY full_name,id')->fetchAll(PDO::FETCH_ASSOC);

require __DIR__.'/_layout.php';admin_begin('users','users'); ?>
<link rel="stylesheet" href="<?=e(url('assets/member-admin.css?v=0986'))?>"><div class="admin-content member-admin"><section class="admin-card member-list-card"><div class="member-page-heading"><div><span class="member-eyebrow"><?=e(lang()==='ja'?'アカウント管理':'TÀI KHOẢN VÀ TRẠNG THÁI')?></span><h1><?=e(t('users'))?></h1><p class="muted"><?=e(lang()==='ja'?'有効・未連携・退職済みの会員を管理します。':'Theo dõi trạng thái, liên kết lao động và thời điểm đăng nhập gần nhất.')?></p></div><div class="member-shortcuts"><?php if(module_exists('admin','employee_accounts')):?><a class="button-plain" href="<?=e(module_url('admin','employee_accounts'))?>"><?=e(t('employee_account_claims'))?></a><?php endif;?><?php if(module_exists('admin','member_settings')):?><a class="button-plain" href="<?=e(module_url('admin','member_settings'))?>">⚙ <?=e(lang()==='ja'?'会員設定':'Cài đặt thành viên')?></a><?php endif;?><?php if(module_exists('admin','member_activity')):?><a class="button-plain" href="<?=e(module_url('admin','member_activity'))?>"><?=e(lang()==='ja'?'操作履歴':'Lịch sử hoạt động')?></a><?php endif;?><?php if(module_exists('admin','login_history')):?><a class="button-plain" href="<?=e(module_url('admin','login_history'))?>"><?=e(lang()==='ja'?'ログイン履歴':'Lịch sử đăng nhập')?></a><?php endif;?></div></div><p class="muted"><?=e(lang()==='ja'?'Googleログインは有効なアカウントに登録されたGmailを使用します。':'Đăng nhập Google dùng Gmail đã đăng ký với tài khoản đang hoạt động.')?> <?php if(module_exists('admin','site_configuration')):?><a href="<?=e(module_url('admin','site_configuration'))?>">Google / Gmail ⚙</a><?php endif;?></p>
<?php if(!$rolesReady):?><p class="msg-err"><?=e(t('account_role_upgrade'))?> <a href="<?=e(url('admin/migrate_v094.php'))?>"><?=e(t('run_role_upgrade'))?></a></p><?php endif;?>
<?php if(isset($_GET['issued'])&&isset($_SESSION['new_invite'])):$newInvite=$_SESSION['new_invite'];unset($_SESSION['new_invite']);?>
<div class="msg-ok"><b><?=e(t('reg_invite_code'))?> — ID <?=e(employee_account_claim_public_id((int)$newInvite['employee']))?>:</b> <code><?=e($newInvite['code'])?></code> — <?=e(t('reg_invite_notice'))?></div><?php endif;?>
<?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;result_message('saved'); ?>
<div class="member-status-cards"><a href="<?=e(module_url('admin','users',['status'=>'all']))?>" class="<?= $status==='all'?'selected':''?>"><small><?=e(lang()==='ja'?'全件':'Tất cả')?></small><strong><?=(int)($statusSummary['total']??0)?></strong></a><a href="<?=e(module_url('admin','users',['status'=>'pending']))?>" class="<?= $status==='pending'?'selected':''?>"><small><?=e(lang()==='ja'?'有効化待ち':'Chờ kích hoạt')?></small><strong><?=(int)($statusSummary['pending']??0)?></strong></a><a href="<?=e(module_url('admin','users',['status'=>'active']))?>" class="<?= $status==='active'?'selected':''?>"><small><?=e(lang()==='ja'?'有効':'Đang hoạt động')?></small><strong><?=(int)($statusSummary['active']??0)?></strong></a><a href="<?=e(module_url('admin','users',['status'=>'inactive']))?>" class="<?= $status==='inactive'?'selected':''?>"><small><?=e(lang()==='ja'?'停止中':'Đã khóa')?></small><strong><?=(int)($statusSummary['inactive']??0)?></strong></a><a href="<?=e(module_url('admin','users',['status'=>'unlinked']))?>" class="<?= $status==='unlinked'?'selected':''?>"><small><?=e(lang()==='ja'?'未連携':'Chưa liên kết')?></small><strong><?=(int)($statusSummary['unlinked']??0)?></strong></a><a href="<?=e(module_url('admin','users',['status'=>'departed']))?>" class="<?= $status==='departed'?'selected':''?>"><small><?=e(lang()==='ja'?'退職済み':'Đã nghỉ việc')?></small><strong><?=(int)($statusSummary['departed']??0)?></strong></a></div>
<form class="member-filter" method="get"><input name="q" value="<?=e($q)?>" type="search" placeholder="<?=e(lang()==='ja'?'氏名・ユーザー名・メール':'Tìm tên, email hoặc tài khoản')?>"><select name="status"><option value="all" <?=$status==='all'?'selected':''?>><?=e(lang()==='ja'?'全ステータス':'Tất cả trạng thái')?></option><option value="pending" <?=$status==='pending'?'selected':''?>><?=e(lang()==='ja'?'有効化待ち':'Chờ kích hoạt')?></option><option value="active" <?=$status==='active'?'selected':''?>><?=e(lang()==='ja'?'有効':'Đang hoạt động')?></option><option value="inactive" <?=$status==='inactive'?'selected':''?>><?=e(lang()==='ja'?'停止中':'Đã khóa')?></option><option value="unlinked" <?=$status==='unlinked'?'selected':''?>><?=e(lang()==='ja'?'未連携':'Chưa liên kết hồ sơ')?></option><option value="departed" <?=$status==='departed'?'selected':''?>><?=e(lang()==='ja'?'退職済み':'Hồ sơ đã nghỉ việc')?></option></select><button class="button-main"><?=e(t('search'))?></button></form>
<div class="inline-edit" id="userEditor">
<div class="admin-actions"><strong><?=e(t('count_items',['count'=>$total]))?></strong><div class="button-group">
<button type="button" class="button-plain start-action" onclick="editTable('userEditor',true)" <?=$rolesReady?'':'disabled'?>><?=e(t('quick_edit'))?></button>
<button type="submit" form="userBulk" class="button-main editing-action"><?=e(t('save_all'))?></button>
<button type="button" class="button-plain editing-action" onclick="editTable('userEditor',false)"><?=e(t('cancel'))?></button>
<button type="button" class="button-main" onclick="document.getElementById('newUserDialog').showModal()" <?=$rolesReady?'':'disabled'?>>+ <?=e(t('add_user'))?></button>

</div></div>
<form id="userBulk" method="post"><?=csrf_field()?><input name="action" type="hidden" value="bulk"></form>
<div class="table-scroll member-table-scroll"><table class="hrm-table member-table"><thead><tr><th>ID</th><th><?=e(lang()==='ja'?'メール / ユーザー名':'Email / Tên đăng nhập')?></th><th><?=e(t('display_name'))?></th><th><?=e(t('role'))?></th><th><?=e(t('employee_id'))?></th><th><?=e(t('contact_linked_person'))?></th><th><?=e(lang()==='ja'?'最終ログイン':'Đăng nhập gần nhất')?></th><th><?=e(lang()==='ja'?'アカウント状況':'Trạng thái tài khoản')?></th></tr></thead><tbody>
<?php foreach($users as $u):$id=(int)$u['id'];$role=hrm_normalize_role((string)$u['role']);$isDeparted=!empty($u['resignation_date'])&&$u['resignation_date']<=date('Y-m-d');if($isDeparted&&(int)$u['is_active']===1)$accountLabel=($u['offboarding_decision']??'')==='retained'?(lang()==='ja'?'退職後も利用を承認済み':'Đã duyệt tiếp tục truy cập sau nghỉ việc'):(lang()==='ja'?'退職済み・要確認':'Đã nghỉ việc · cần xác nhận');elseif((int)$u['is_active']===1)$accountLabel=lang()==='ja'?'有効':'Đang hoạt động';else $accountLabel=lang()==='ja'?'停止':'Đã khóa'; ?>
<tr class="<?=$isDeparted&&(int)$u['is_active']===1?'member-row-departed':''?>"><td>#<?=$id?></td>
<td><strong class="read-value"><?=e($u['email']?:$u['username'])?></strong><input form="userBulk" class="edit-input" data-original="<?=e($u['username'])?>" name="rows[<?=$id?>][username]" value="<?=e($u['username'])?>" <?=$role==='user'?'readonly':''?> required></td>
<td><span class="read-value"><?=e($u['display_name'])?></span><input form="userBulk" class="edit-input" data-original="<?=e($u['display_name'])?>" name="rows[<?=$id?>][display_name]" value="<?=e($u['display_name'])?>" required></td>
<td><span class="read-value"><?=e(t('role_'.$role))?></span><select form="userBulk" class="edit-input" data-original="<?=e($role)?>" name="rows[<?=$id?>][role]">
<?php foreach($validRoles as $v):?><option value="<?=$v?>" <?=$role===$v?'selected':''?>><?=e(t('role_'.$v))?></option><?php endforeach;?></select></td>
<td><span class="read-value"><?=e($u['employee_id']!==null?employee_account_claim_public_id((int)$u['employee_id']):'—')?></span><input form="userBulk" type="text" class="edit-input small-input" data-original="<?=e($u['employee_id']!==null?employee_account_claim_public_id((int)$u['employee_id']):'')?>" name="rows[<?=$id?>][employee_id]" pattern="ESCO-[0-9]{4,10}" maxlength="15" placeholder="ESCO-0010" value="<?=e($u['employee_id']!==null?employee_account_claim_public_id((int)$u['employee_id']):'')?>"></td>
<td><?php if($u['contact_id']&&module_exists('admin','company_contacts')):?><a href="<?=e(module_url('admin','company_contacts',['q'=>(string)$u['contact_name']]))?>"><?=e($u['contact_name'])?></a><?php elseif($u['contact_id']):?><?=e($u['contact_name'])?><?php else:?>—<?php endif;?></td>
<td><?php if($u['last_login']):?><?php if(module_exists('admin','login_history')):?><a class="member-last-login" href="<?=e(module_url('admin','login_history',['q'=>$u['username']]))?>"><?=e($u['last_login'])?></a><?php else:?><span class="member-last-login"><?=e($u['last_login'])?></span><?php endif;?><?php else:?><span class="muted">—</span><?php endif;?></td>
<td class="member-status-cell"><details class="member-status-menu"><summary class="member-status-trigger"><span class="member-status-badge <?=$isDeparted&&(int)$u['is_active']===1&&($u['offboarding_decision']??'')!=='retained'?'departed':($u['is_active']?'active':'inactive')?>"><?=e($accountLabel)?></span></summary><div class="member-status-menu-panel">
<div class="member-status-meta"><?php if($isDeparted):?><small class="member-cell-sub"><?=e(lang()==='ja'?'退職日':'Ngày nghỉ việc')?>: <?=e($u['resignation_date'])?></small><?php endif;?><?php if($u['force_password_change']):?><small class="member-cell-sub"><?=e(lang()==='ja'?'初期パスワード変更待ち':'Chờ đổi mật khẩu mặc định')?></small><?php endif;?><?php if($u['employee_id']===null&&(string)$u['role']==='user'):?><small class="member-cell-sub"><?=e(lang()==='ja'?'プロフィール未連携':'Chưa liên kết hồ sơ')?></small><?php endif;?><label class="edit-input member-active-toggle"><input form="userBulk" type="checkbox" data-original="<?=$u['is_active']?'1':'0'?>" name="rows[<?=$id?>][is_active]" value="1" <?=$u['is_active']?'checked':''?>><?=e(t('enabled'))?></label>
<?php if($isDeparted&&(int)$u['is_active']===1&&($u['offboarding_decision']??'')!=='retained'):?><div class="member-offboarding-actions"><form method="post" onsubmit="return confirm(<?=e(json_encode(lang()==='ja'?'この会員のアクセスを停止しますか？':'Khóa quyền truy cập của thành viên đã nghỉ việc?',JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><?=csrf_field()?><input type="hidden" name="action" value="offboarding"><input type="hidden" name="decision" value="lock"><input type="hidden" name="id" value="<?=$id?>"><button class="button-danger" type="submit"><?=e(lang()==='ja'?'アクセスを停止':'Khóa tài khoản')?></button></form><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="offboarding"><input type="hidden" name="decision" value="keep"><input type="hidden" name="id" value="<?=$id?>"><button class="button-plain" type="submit"><?=e(lang()==='ja'?'利用継続を承認':'Xác nhận giữ quyền truy cập')?></button></form></div><?php elseif(($u['offboarding_decision']??'')==='retained'):?><small class="member-cell-sub"><?=e(lang()==='ja'?'管理者が継続を承認':'Admin đã xác nhận giữ quyền')?></small><?php endif;?></div>
<div class="account-row-actions"><button type="button" class="button-plain member-edit-button" data-id="<?=$id?>" data-role="<?=e($role)?>" data-username="<?=e($u['username'])?>" data-email="<?=e($u['email']??'')?>" data-display-name="<?=e($u['display_name'])?>" data-employee-id="<?=e($u['employee_id']!==null?employee_account_claim_public_id((int)$u['employee_id']):'')?>" <?=$rolesReady?'':'disabled'?>><?=e(t('member_edit_info'))?></button><?php if(module_exists('admin','member_activity')):?><a class="button-plain" href="<?=e(module_url('admin','member_activity',['user_id'=>$id]))?>"><?=e(lang()==='ja'?'履歴':'Hoạt động')?></a><?php endif;?><details><summary>Gmail</summary><form method="post" style="min-width:260px;padding:10px;white-space:normal"><?=csrf_field()?><input type="hidden" name="action" value="google_email"><input type="hidden" name="id" value="<?=$id?>"><label><?=e(lang()==='ja'?'Googleログイン用Gmail':'Gmail dùng để đăng nhập')?><input type="email" name="google_email" maxlength="190" value="<?=e($googleEmails[$id]??'')?>" placeholder="name@gmail.com"></label><p class="muted"><?=e(lang()==='ja'?'空欄の場合は登録済みのメールを使用します。':'Để trống để dùng email đăng ký hiện có.')?></p><button type="submit" class="button-main"><?=e(t('save'))?></button></form></details>
<button type="button" class="button-plain password-modal-button" data-id="<?=$id?>" data-name="<?=e($u['email']?:$u['username'])?>" <?=$rolesReady?'':'disabled'?>><?=e(t('reset_password'))?></button>
<?php if((string)$u['role']==='user'&&(int)$u['is_active']===1):?><form method="post" onsubmit="return confirm(<?=e(json_encode(lang()==='ja'?'初期パスワードに戻し、次回ログイン時に変更を必須にしますか？':'Đặt lại về mật khẩu mặc định và bắt buộc đổi khi đăng nhập tiếp theo?',JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><?=csrf_field()?><input type="hidden" name="action" value="set_default_password"><input type="hidden" name="id" value="<?=$id?>"><button class="button-plain" type="submit"><?=e(lang()==='ja'?'初期パスワードを設定':'Đặt mật khẩu mặc định')?></button></form><?php endif;?>

<?php if((($u['reg_id']!==null&&$u['verified_at']===null)||($u['public_reg_id']!==null&&$u['public_activated_at']===null))&&!(int)$u['is_active']):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="resend_verification"><input type="hidden" name="id" value="<?=$id?>"><button class="button-plain" type="submit"><?=e(t('reg_resend_email'))?></button></form><?php endif;?>
<?php if($id!==(int)$admin['id']):?><form method="post" onsubmit="return confirmDelete(<?=e(json_encode(t('confirm_delete'),JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><?=csrf_field()?><input name="action" type="hidden" value="delete"><input name="id" type="hidden" value="<?=$id?>"><button class="button-danger" <?=$rolesReady?'':'disabled'?>><?=e(t('delete'))?></button></form><?php endif;?></div></div></details></td></tr>
<?php endforeach;?></tbody></table></div></div>
<div class="admin-actions"><span><?=$page?> / <?=$pages?></span><div class="button-group"><?php if($page>1):?><a href="<?=e(module_url('admin','users',['q'=>$q,'p'=>$page-1]))?>">← <?=e(t('back'))?></a><?php endif;?><?php if($page<$pages):?><a href="<?=e(module_url('admin','users',['q'=>$q,'p'=>$page+1]))?>"><?=e(t('next_page'))?> →</a><?php endif;?></div></div>
</section></div>
<dialog class="quiz-dialog quiz-dialog-small account-dialog" id="editMemberDialog" aria-labelledby="editMemberTitle"><form class="quiz-dialog-form" method="post"><?=csrf_field()?><input name="action" type="hidden" value="edit_account"><input type="hidden" id="editMemberId" name="id">
<div class="quiz-dialog-heading"><div><h2 id="editMemberTitle"><?=e(t('member_edit_account_title'))?></h2></div><button type="button" class="quiz-icon-close" aria-label="<?=e(t('close_popup'))?>" onclick="document.getElementById('editMemberDialog').close()">×</button></div>
<div class="quiz-dialog-body"><label id="editMemberUsernameRow"><?=e(t('username'))?><input id="editMemberUsername" name="username" minlength="4" maxlength="190" required></label><label><?=e(t('display_name'))?><input id="editMemberDisplayName" name="display_name" maxlength="150" required></label><label><span id="editMemberEmailLabel" data-member-label="<?=e(lang()==='ja'?'ログインに使用するメールアドレス':'Email dùng để đăng nhập')?>" data-other-label="<?=e(lang()==='ja'?'メールアドレス':'Email')?>"><?=e(t('member_email'))?></span><input id="editMemberEmail" type="email" name="email" maxlength="190"></label><label><?=e(t('member_link_employee'))?><select id="editMemberEmployee" name="employee_id"><option value=""><?=e(t('member_no_employee_link'))?></option><?php foreach($employeeOptions as $employeeOption):?><option value="<?=e(employee_account_claim_public_id((int)$employeeOption['id']))?>"><?=e(employee_account_claim_public_id((int)$employeeOption['id']).' · '.$employeeOption['full_name'].' · '.$employeeOption['employee_code'])?></option><?php endforeach;?></select></label><p class="muted"><?=e(t('member_edit_email_notice'))?></p></div>
<div class="quiz-dialog-footer"><button type="button" class="button-plain" onclick="document.getElementById('editMemberDialog').close()"> <?=e(t('cancel'))?></button><button class="button-main" type="submit"><?=e(t('save'))?></button></div></form></dialog>
<dialog class="quiz-dialog quiz-dialog-small account-dialog" id="newUserDialog" aria-labelledby="newUserTitle">
<form class="quiz-dialog-form" method="post"><?=csrf_field()?><input name="action" type="hidden" value="create">
<div class="quiz-dialog-heading"><div><h2 id="newUserTitle"><?=e(t('account_create_title'))?></h2></div><button type="button" class="quiz-icon-close" aria-label="<?=e(t('close_popup'))?>" onclick="document.getElementById('newUserDialog').close()">×</button></div>
<div class="quiz-dialog-body"><label><span id="newUserLoginLabel" data-member-label="<?=e(lang()==='ja'?'メールアドレスまたはユーザー名':'Email hoặc tên đăng nhập')?>" data-other-label="<?=e(lang()==='ja'?'ユーザー名':'Tên đăng nhập')?>"><?=e(lang()==='ja'?'メールアドレスまたはユーザー名':'Email hoặc tên đăng nhập')?></span><input id="newUserLogin" name="username" type="text" autocomplete="username" minlength="4" maxlength="190" required></label><label><?=e(lang()==='ja'?'氏名（表示名）':'Họ và tên (Tên hiển thị)')?><input name="display_name" maxlength="150" required></label>
<label><?=e(t('role'))?><select id="newUserRole" name="role"><?php foreach(['user','mod','super_mod','admin'] as $v):?><option value="<?=$v?>"><?=e(t('role_'.$v))?></option><?php endforeach;?></select></label>
<label><?=e(t('employee_id'))?><input type="text" name="employee_id" pattern="ESCO-[0-9]{4,10}" maxlength="15" placeholder="ESCO-0010"></label>
<label><?=e(t('password_min8'))?><input type="password" name="password" minlength="8" autocomplete="new-password" required></label><label><?=e(t('confirm_password'))?><input type="password" name="password_confirm" minlength="8" autocomplete="new-password" required></label></div>
<div class="quiz-dialog-footer"><button type="button" class="button-plain" onclick="document.getElementById('newUserDialog').close()"><?=e(t('cancel'))?></button><button class="button-main" type="submit"><?=e(t('add'))?></button></div></form></dialog>
<dialog class="quiz-dialog quiz-dialog-small account-dialog" id="passwordDialog" aria-labelledby="passwordTitle"><form class="quiz-dialog-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="password"><input type="hidden" id="passwordUserId" name="id">
<div class="quiz-dialog-heading"><div><h2 id="passwordTitle"><?=e(t('password_change_title'))?></h2><p id="passwordUserName" class="muted"></p></div><button type="button" class="quiz-icon-close" aria-label="<?=e(t('close_popup'))?>" onclick="document.getElementById('passwordDialog').close()">×</button></div>
<div class="quiz-dialog-body"><label><?=e(t('password_min8'))?><input type="password" name="password" minlength="8" autocomplete="new-password" required></label><label><?=e(t('confirm_password'))?><input type="password" name="password_confirm" minlength="8" autocomplete="new-password" required></label></div>
<div class="quiz-dialog-footer"><button type="button" class="button-plain" onclick="document.getElementById('passwordDialog').close()"><?=e(t('cancel'))?></button><button class="button-main"><?=e(t('save'))?></button></div></form></dialog>

<script>
let activeMemberStatusMenu=null;
const positionMemberStatusMenu=menu=>{
 const trigger=menu?.querySelector('.member-status-trigger'),panel=menu?.querySelector('.member-status-menu-panel');
 if(!trigger||!panel||!menu.open)return;
 const rect=trigger.getBoundingClientRect(),box=panel.getBoundingClientRect(),gap=8,edge=10;
 const left=Math.max(edge,Math.min(rect.right-box.width,window.innerWidth-box.width-edge));
 const below=window.innerHeight-rect.bottom-gap-edge,above=rect.top-gap-edge;
 let top=below>=Math.min(box.height,window.innerHeight*.65)?rect.bottom+gap:rect.top-box.height-gap;
 if(above<box.height&&below>above)top=rect.bottom+gap;
 top=Math.max(edge,Math.min(top,window.innerHeight-box.height-edge));
 panel.style.left=left+'px';panel.style.top=top+'px';panel.style.maxHeight=Math.max(120,Math.min(window.innerHeight*.65,window.innerHeight-edge*2))+'px';
};
const closeMemberStatusMenu=menu=>{const panel=menu?.querySelector('.member-status-menu-panel');if(panel){panel.style.removeProperty('left');panel.style.removeProperty('top');panel.style.removeProperty('max-height');}if(activeMemberStatusMenu===menu)activeMemberStatusMenu=null;};
document.querySelectorAll('.member-status-menu').forEach(menu=>menu.addEventListener('toggle',()=>{
 if(!menu.open){closeMemberStatusMenu(menu);return;}
 document.querySelectorAll('.member-status-menu[open]').forEach(other=>{if(other!==menu)other.open=false;});
 activeMemberStatusMenu=menu;requestAnimationFrame(()=>positionMemberStatusMenu(menu));
}));
window.addEventListener('resize',()=>positionMemberStatusMenu(activeMemberStatusMenu));
window.addEventListener('scroll',()=>positionMemberStatusMenu(activeMemberStatusMenu),true);
document.querySelectorAll('.member-edit-button').forEach(b=>b.addEventListener('click',()=>{
 const d=document.getElementById('editMemberDialog');d.querySelector('form').reset();
 document.getElementById('editMemberId').value=b.dataset.id;
 const isMember=b.dataset.role==='user';
 document.getElementById('editMemberUsername').value=(isMember?(b.dataset.email||b.dataset.username):b.dataset.username)||'';
 document.getElementById('editMemberDisplayName').value=b.dataset.displayName||'';
 document.getElementById('editMemberEmail').value=b.dataset.email||'';
 document.getElementById('editMemberUsernameRow').hidden=isMember;
 const emailLabel=document.getElementById('editMemberEmailLabel');emailLabel.textContent=isMember?emailLabel.dataset.memberLabel:emailLabel.dataset.otherLabel;
 const employee=document.getElementById('editMemberEmployee');employee.value=b.dataset.employeeId||'';employee.disabled=b.dataset.role!=='user';
 d.showModal();
}));
const newUserRole=document.getElementById('newUserRole');
if(newUserRole){const login=document.getElementById('newUserLogin');const label=document.getElementById('newUserLoginLabel');const updateLoginLabel=()=>{const member=newUserRole.value==='user';login.type='text';login.placeholder=member?'name@example.com hoặc username':'';login.pattern=member?'':'[A-Za-z0-9_.-]{4,40}';login.maxLength=member?190:40;label.textContent=member?label.dataset.memberLabel:label.dataset.otherLabel;};newUserRole.addEventListener('change',updateLoginLabel);updateLoginLabel();}
document.querySelectorAll('.password-modal-button').forEach(b=>b.addEventListener('click',()=>{
 const d=document.getElementById('passwordDialog');d.querySelector('form').reset();
 document.getElementById('passwordUserId').value=b.dataset.id;
 document.getElementById('passwordUserName').textContent=b.dataset.name;
 d.showModal();
}));
</script>
<?php admin_end(); ?>
